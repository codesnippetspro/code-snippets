import { expect, test } from '@playwright/test'
import { SnippetsTestHelper } from './helpers/SnippetsTestHelper'
import { SELECTORS, URLS } from './helpers/constants'
import { wpCli } from './helpers/wpCli'
import type { Page } from '@playwright/test'

// The manage screen resolves an absent or unrecognised `subpage` to the first
// subpage, so the toolbar must highlight whichever subpage actually rendered.
// Each case names a landmark of the body it expects, so a highlight that
// disagrees with the rendered page fails rather than passing on the query alone.
const CASES = [
	{ name: 'no subpage parameter', query: '', active: 'snippets', body: '.wp-list-table' },
	{ name: 'an unrecognised subpage', query: '&subpage=not-a-subpage', active: 'snippets', body: '.wp-list-table' },
	{ name: 'community snippets', query: '&subpage=cloud-community', active: 'snippets', body: '.cloud-search' },
	{ name: 'my cloud snippets', query: '&subpage=cloud-library', active: 'snippets', body: '.cloud-library-snippets' }
]

const activeSubpageLinks = (page: Page) =>
	page.locator('.code-snippets-toolbar-lower a.active-link')

test.describe('Toolbar active subpage', () => {
	for (const { name, query, active, body } of CASES) {
		test(`the highlighted tab matches the rendered page with ${name}`, async ({ page }) => {
			await page.goto(`${URLS.SNIPPETS_ADMIN}${query}`)
			await expect(page.locator(body)).toBeVisible()

			await expect(activeSubpageLinks(page)).toHaveCount(1)
			await expect(activeSubpageLinks(page)).toHaveClass(new RegExp(`(^|\\s)${active}-link(\\s|$)`))
		})
	}

	test('Snippets stays highlighted when adding and editing a snippet', async ({ page }) => {
		const name = SnippetsTestHelper.makeUniqueSnippetName('Toolbar')
		const id = await SnippetsTestHelper.createSnippetViaCli({ name, active: false, type: 'php' })

		try {
			await page.goto(URLS.ADD_SNIPPET_ADMIN)
			await expect(page.locator(SELECTORS.TITLE_INPUT)).toBeVisible()
			await expect(activeSubpageLinks(page)).toHaveText('Snippets')

			await page.goto(`/wp-admin/admin.php?page=edit-snippet&id=${id}`)
			await expect(page.locator(SELECTORS.TITLE_INPUT)).toHaveValue(name)
			await expect(activeSubpageLinks(page)).toHaveText('Snippets')
		} finally {
			await wpCli(['eval', `\\Code_Snippets\\delete_snippet( ${id} );`])
		}
	})

	test('no subpage is highlighted on Settings', async ({ page }) => {
		await page.goto(URLS.SETTINGS_ADMIN)

		await expect(page.locator('.code-snippets-toolbar-lower')).toBeVisible()
		await expect(activeSubpageLinks(page)).toHaveCount(0)
	})
})

test.describe('Snippets dropdown', () => {
	test('opens on hover and keeps the three destinations reachable', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		const nav = page.getByRole('navigation', { name: 'Main features' })
		const trigger = nav.getByRole('link', { name: 'Snippets', exact: true })
		const menu = nav.getByRole('list', { name: 'Snippets' })

		await expect(trigger).toHaveAttribute('aria-expanded', 'false')
		await expect(nav.getByRole('link', { name: /^Cloud (?:Community|Library)/ })).toHaveCount(0)
		await trigger.hover()
		await expect(menu.getByRole('link')).toHaveCount(3)
		await expect(menu.getByRole('link').nth(0)).toHaveAccessibleName('My Local Snippets')
		await expect(menu.getByRole('link').nth(1)).toHaveAccessibleName(/My Cloud Snippets Pro/i)
		await expect(menu.getByRole('link').nth(2)).toHaveAccessibleName('Community Cloud Snippets')
		await expect(menu.getByText('Pro', { exact: true })).toBeVisible()

		for (const [index, subpage] of ['snippets', 'cloud-library', 'cloud-community'].entries()) {
			const link = menu.getByRole('link').nth(index)
			await link.hover()
			await expect(link).toHaveAttribute('href', new URL(`${URLS.SNIPPETS_ADMIN}&subpage=${subpage}`, page.url()).href)
		}

		await nav.getByRole('link', { name: 'Bundles', exact: true }).hover()
		await expect(menu).toBeHidden()
	})

	test('keeps links accessible outside the scrolling toolbar on narrow screens', async ({ page }) => {
		await page.setViewportSize({ width: 375, height: 812 })
		await page.goto(URLS.SNIPPETS_ADMIN)
		const nav = page.getByRole('navigation', { name: 'Main features' })
		await nav.getByRole('link', { name: 'Snippets', exact: true }).focus()

		const menu = nav.getByRole('list', { name: 'Snippets' })
		await expect(menu.getByRole('link')).toHaveCount(3)
		for (const link of await menu.getByRole('link').all()) {
			await page.keyboard.press('Tab')
			await expect(link).toBeFocused()
			await expect(link).toBeInViewport({ ratio: 1 })
		}

		await page.keyboard.press('Tab')
		await expect(nav.getByRole('link', { name: 'Bundles', exact: true })).toBeFocused()
		await expect(menu).toBeHidden()
	})

	test('opens on focus, supports Tab and returns focus on Escape', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		const nav = page.getByRole('navigation', { name: 'Main features' })
		const trigger = nav.getByRole('link', { name: 'Snippets', exact: true })

		await trigger.focus()
		await expect(trigger).toHaveAttribute('aria-expanded', 'true')
		await page.keyboard.press('Tab')
		await expect(nav.getByRole('link', { name: 'My Local Snippets' })).toBeFocused()
		await page.keyboard.press('Escape')
		await expect(trigger).toBeFocused()
		await expect(trigger).toHaveAttribute('aria-expanded', 'false')
		await page.keyboard.press('Tab')
		await expect(nav.getByRole('link', { name: 'Bundles', exact: true })).toBeFocused()
	})
})

test.describe('Bundles dropdown', () => {
	for (const [label, subpage] of [
		['My Cloud Bundles', 'cloud-library'],
		['Community Cloud Bundles', 'cloud-community']
	]) {
		test(`opens ${label} and highlights Bundles`, async ({ page }) => {
			await page.setViewportSize({ width: 375, height: 812 })
			await page.goto(URLS.SNIPPETS_ADMIN)
			const nav = page.getByRole('navigation', { name: 'Main features' })
			const trigger = nav.getByRole('link', { name: 'Bundles', exact: true })
			const menu = nav.getByRole('list', { name: 'Bundles' })
			const destination = menu.getByRole('link', { name: label })

			await trigger.hover()
			await expect(menu.getByRole('link')).toHaveCount(2)
			await expect(destination).toBeInViewport({ ratio: 1 })
			await expect(destination.getByText('Pro', { exact: true })).toBeInViewport({ ratio: 1 })
			await destination.click()
			await expect(page).toHaveURL(`${URLS.SNIPPETS_ADMIN}&subpage=${subpage}&tab=bundles`)
			await expect(activeSubpageLinks(page)).toHaveText('Bundles')
			await expect(page.getByRole('heading', { name: /Unlock all cloud sync features/ })).toBeVisible()

			await trigger.focus()
			await expect(destination).toHaveAttribute('aria-current', 'page')
			await page.keyboard.press('Tab')
			await expect(menu.getByRole('link', { name: 'My Cloud Bundles' })).toBeFocused()
			await page.keyboard.press('Tab')
			await expect(menu.getByRole('link', { name: 'Community Cloud Bundles' })).toBeFocused()
			await page.keyboard.press('Tab')
			await expect(menu).toBeHidden()
		})
	}
})
