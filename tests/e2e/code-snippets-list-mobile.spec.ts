import { expect, test } from '@playwright/test'
import { DEFAULT_E2E_SNIPPET_BASE_NAME, SnippetsTestHelper } from './helpers/SnippetsTestHelper'
import type { Page } from '@playwright/test'

// On a phone the list table stacks: the summary line carries the name and the
// remaining columns open behind the row toggle. The issue was reported at
// 420x692, and 390x844 covers the narrower phones that came after it.
const PHONE_VIEWPORTS = [
	{ width: 390, height: 844 },
	{ width: 420, height: 692 }
]

const MOBILE_TOGGLE_MINIMUM = 44

// Browsers report fractional CSS pixel sizes, so allow the sub-pixel rounding
// before failing a touch-target check.
const GEOMETRY_TOLERANCE = 0.5

const snippetRow = (page: Page, snippetName: string) =>
	page.locator('.wp-list-table.expandable-rows tbody tr.expandable-row').filter({ hasText: snippetName })

const horizontalOverflow = (page: Page) =>
	page.evaluate(() => {
		const list = document.querySelector('.snippets-list-view')

		return list ? list.scrollWidth - list.clientWidth : 0
	})

test.describe('Snippets list view on a phone', () => {
	let helper: SnippetsTestHelper
	let snippetName: string

	test.beforeEach(async ({ page }) => {
		helper = new SnippetsTestHelper(page)
		snippetName = SnippetsTestHelper.makeUniqueSnippetName()

		await SnippetsTestHelper.cleanupSnippetsByPrefix(DEFAULT_E2E_SNIPPET_BASE_NAME)

		await SnippetsTestHelper.createSnippetViaCli({
			name: snippetName,
			code: '',
			active: false,
			desc: 'Only shown once the row is expanded.',
			tags: ['mobile']
		})
	})

	test.afterEach(async () => {
		await SnippetsTestHelper.cleanupSnippetsByPrefix(DEFAULT_E2E_SNIPPET_BASE_NAME)
	})

	for (const viewport of PHONE_VIEWPORTS) {
		test(`a row fits the screen and opens its details at ${viewport.width}x${viewport.height}`, async ({ page }) => {
			await page.setViewportSize(viewport)
			await helper.navigateToSnippetsAdmin()
			await helper.filterSnippetsByName(snippetName)

			const row = snippetRow(page, snippetName)
			await expect(row).toBeVisible()

			expect(await horizontalOverflow(page), 'the results region does not scroll sideways')
				.toBeLessThanOrEqual(0)

			const toggle = row.getByRole('button', { name: 'Show row details' })
			await expect(toggle).toHaveAttribute('aria-expanded', 'false')

			const target = await toggle.boundingBox()
			expect(target, 'the row toggle renders').not.toBeNull()
			expect(target?.width ?? 0, 'the row toggle is a full touch target')
				.toBeGreaterThanOrEqual(MOBILE_TOGGLE_MINIMUM - GEOMETRY_TOLERANCE)
			expect(target?.height ?? 0, 'the row toggle is a full touch target')
				.toBeGreaterThanOrEqual(MOBILE_TOGGLE_MINIMUM - GEOMETRY_TOLERANCE)

			// The summary keeps the name; the remaining columns wait behind the toggle.
			await expect(row.locator('td.column-name')).toBeVisible()
			await expect(row.locator('td.column-desc')).toBeHidden()

			await toggle.click()
			await expect(row).toHaveClass(/is-row-expanded/)

			const collapse = row.getByRole('button', { name: 'Hide row details' })
			await expect(collapse).toHaveAttribute('aria-expanded', 'true')
			await expect(row.locator('td.column-desc')).toBeVisible()
			await expect(row.locator('td.column-desc')).toContainText('Only shown once the row is expanded.')
			await expect(row.locator('td.column-tags')).toContainText('mobile')

			await collapse.click()
			await expect(row).not.toHaveClass(/is-row-expanded/)
			await expect(row.locator('td.column-desc')).toBeHidden()
		})
	}

	test('the view toggle keeps a touch sized target', async ({ page }) => {
		await page.setViewportSize({ width: 390, height: 844 })
		await helper.navigateToSnippetsAdmin()

		const tableToggle = page.getByRole('button', { name: 'Table view' })
		const target = await tableToggle.boundingBox()
		expect(target, 'the view toggle renders').not.toBeNull()
		expect(target?.width ?? 0, 'the view toggle is a full touch target')
			.toBeGreaterThanOrEqual(MOBILE_TOGGLE_MINIMUM - GEOMETRY_TOLERANCE)
		expect(target?.height ?? 0, 'the view toggle is a full touch target')
			.toBeGreaterThanOrEqual(MOBILE_TOGGLE_MINIMUM - GEOMETRY_TOLERANCE)
	})
})