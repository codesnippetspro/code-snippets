import { expect, test } from '@playwright/test'
import { URLS } from './helpers/constants'

for (const { tab, label, url } of [
	{ tab: 'whats-new', label: "What's new", url: URLS.WELCOME_ADMIN },
	{ tab: 'changelog', label: 'Changelog', url: URLS.CHANGELOG_ADMIN }
]) {
	test(`opens ${label} from its old bookmark`, async ({ page }) => {
		await page.goto(`${URLS.WELCOME_ADMIN}&tab=${tab}`)
		await expect(page).toHaveURL(url)
		await expect(page.getByRole('heading', { level: 1 })).toHaveText([label])
		await expect(page.locator('.snippet-type-nav-wrapper')).toHaveCount(0)
		const screen = 'changelog' === tab ? 'changelog' : 'welcome'
		const other = 'changelog' === tab ? 'welcome' : 'changelog'
		await expect(page.locator(`.code-snippets-${screen}`)).toHaveCSS('max-inline-size', '1400px')
		await expect(page.locator(`script[src*="/dist/${screen}.js"], link[href*="/dist/${screen}.css"]`)).toHaveCount(2)
		await expect(page.locator(`script[src*="/dist/${other}.js"], link[href*="/dist/${other}.css"]`)).toHaveCount(0)
		await expect(page.locator('#adminmenu a[href*="code-snippets-changelog"]')).toHaveCount(0)
		await expect(page.locator('#contextual-help-wrap')).toContainText(
			'changelog' === tab ? 'Expand a version' : 'select Changelog from the More menu'
		)
	})
}

test('navigates between release pages through More', async ({ page }) => {
	await page.goto(URLS.WELCOME_ADMIN)
	const more = page.getByRole('button', { name: 'More', exact: true })
	await more.press('Enter')
	const links = page.getByRole('list', { name: 'More', exact: true }).getByRole('link')
	await expect(links).toHaveText(['Stats', 'Import', "What's new", 'Changelog', 'Cloud Dashboard'])
	await expect(links.nth(2)).toHaveAttribute('aria-current', 'page')
	await links.nth(3).press('Enter')
	await expect(page).toHaveURL(URLS.CHANGELOG_ADMIN)
	await more.press('Enter')
	await expect(links.nth(3)).toHaveAttribute('aria-current', 'page')
	await links.nth(2).press('Enter')
	await expect(page).toHaveURL(URLS.WELCOME_ADMIN)
})

test('renders each changelog version as a card with consecutive heading levels', async ({ page }) => {
	await page.addInitScript(() => {
		const changelog = [{
			version: '4.1.0',
			date: '2026-11-03',
			entries: {
				Added: { core: ['Adds a test feature.'] },
				Fixed: { core: ['Fixes a test bug.'] }
			}
		}]
		let welcomeData = window.CODE_SNIPPETS_CHANGELOG

		Object.defineProperty(window, 'CODE_SNIPPETS_CHANGELOG', {
			configurable: true,
			get: () => welcomeData,
			set: (value: typeof window.CODE_SNIPPETS_CHANGELOG) => {
				welcomeData = { ...value, changelog }
			}
		})
	})
	await page.goto(URLS.CHANGELOG_ADMIN)

	const changelog = page.locator('.code-snippets-changelog')
	const versions = changelog.locator(':scope > .code-snippets-changelog-version')
	const version = versions.first()
	const header = version.locator(':scope > .code-snippets-changelog-header')

	await expect(changelog.getByRole('heading', { name: 'Changelog' })).toHaveCount(0)
	await expect(changelog).toHaveCSS('border-top-style', 'none')
	await expect(changelog.locator(':scope > .code-snippets-changelog-entries')).toHaveCount(0)
	await expect(versions).toHaveCount(1)
	await expect(version).toHaveClass(/\bcode-snippets-card\b/)
	await expect(version).toHaveCSS('border-top-style', 'solid')
	await expect(header.locator(':scope > h2')).toHaveText(/^Version /)
	await expect(version.getByRole('heading', { level: 3 }).first()).toBeVisible()
	await expect(version.getByRole('heading', { level: 4 })).toHaveCount(0)
	await header.click()
	await expect(version.getByRole('heading', { level: 3 }).first()).toBeHidden()
	await header.press('Enter')
	await expect(version.getByRole('heading', { level: 3 }).first()).toBeVisible()
})


test('renders news items as separate cards in three columns', async ({ page }) => {
	await page.addInitScript(() => {
		let welcomeData = window.CODE_SNIPPETS_WELCOME
		Object.defineProperty(window, 'CODE_SNIPPETS_WELCOME', {
			configurable: true,
			get: () => welcomeData,
			set: (value: typeof window.CODE_SNIPPETS_WELCOME) => {
				if (value) {
					welcomeData = {
						...value,
						features: [{ title: 'Example guide', follow_url: 'https://example.com/guide', image_url: '/guide.png' }],
						partners: [{ title: 'Example partner', follow_url: 'https://example.com/partner', image_url: '/partner.png' }],
						hero: ['First', 'Second', 'Third'].map(name => ({
							name,
							follow_url: `https://example.com/${name}`,
							image_url: 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'
						}))
					}
				}
			}
		})
	})
	await page.goto(URLS.WELCOME_ADMIN)

	const cards = page.locator('.code-snippets-updates > .code-snippets-card')
	await expect(cards).toHaveCount(3)
	const panel = page.locator('.whats-new-panel')
	await expect(panel.getByRole('heading', { level: 2 })).toHaveText([
		'Updates', 'Helpful articles', 'Exclusive deals from our partners'
	])
	await expect(panel.getByRole('heading', { level: 3 })).toHaveText([
		'First', 'Second', 'Third', 'Example guide', 'Example partner'
	])

	const boxes = await cards.evaluateAll(elements => elements.map(element => {
		const { x, y, width } = element.getBoundingClientRect()
		return { x, y, width }
	}))

	// One CSS pixel covers unavoidable browser sub-pixel rounding.
	expect(Math.abs(boxes[0].y - boxes[1].y)).toBeLessThanOrEqual(1)
	expect(Math.abs(boxes[0].width - boxes[1].width)).toBeLessThanOrEqual(1)
	expect(boxes[1].x).toBeGreaterThan(boxes[0].x + boxes[0].width)
	expect(Math.abs(boxes[0].y - boxes[2].y)).toBeLessThanOrEqual(1)
	expect(Math.abs(boxes[0].width - boxes[2].width)).toBeLessThanOrEqual(1)
	expect(boxes[2].x).toBeGreaterThan(boxes[1].x + boxes[1].width)
})
