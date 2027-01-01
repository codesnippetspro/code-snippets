import { readFileSync } from 'fs'
import { expect, test } from '@playwright/test'
import { DEFAULT_E2E_SNIPPET_BASE_NAME, SnippetsTestHelper } from './helpers/SnippetsTestHelper'
import { SELECTORS, TIMEOUTS, URLS } from './helpers/constants'
import type { Page, Route } from '@playwright/test'

// The view preference saves through an optimistic background request, so wait
// for it to persist before navigating or ending the test.
const switchSnippetView = async (page: Page, view: 'Card view' | 'Table view') => {
	const saved = page
		.waitForResponse(
			response => response.url().includes('/snippet-view') && 'GET' !== response.request().method(),
			{ timeout: TIMEOUTS.SHORT }
		)
		.catch(() => undefined)
	await page.getByRole('button', { name: view }).click()
	await saved
}

const MAXIMUM_COLUMN_ALIGNMENT_OFFSET = 0.5

const snippetRowByName = (page: Page, snippetName: string) =>
	page.locator(SELECTORS.SNIPPET_ROW).filter({ hasText: snippetName }).first()

const clickRowAction = async (row: ReturnType<typeof snippetRowByName>, selector: string) => {
	await expect(row).toBeVisible()
	await row.hover()

	const action = row.locator(selector).first()
	await expect(action).toBeVisible()
	await action.click()
}

const expectEmptyPagination = async (page: Page) => {
	const pagination = page.getByRole('navigation', { name: 'Pagination, before the table' })
	await expect(pagination.getByText('0 items')).toBeVisible()
	const currentPage = pagination.getByRole('textbox', { name: 'Current Page' })
	await expect(currentPage).toBeVisible()
	await expect(currentPage).toBeDisabled()
	await expect(currentPage).toHaveValue('0')
	await expect(page.getByRole('navigation', { name: 'Pagination, after the table' })).toHaveCount(0)
}

test.describe('Code Snippets List Page Actions', () => {
	let helper: SnippetsTestHelper
	let snippetName: string
	test.beforeEach(async ({ page }) => {
		helper = new SnippetsTestHelper(page)
		snippetName = SnippetsTestHelper.makeUniqueSnippetName()
		await SnippetsTestHelper.cleanupSnippetsByPrefix(DEFAULT_E2E_SNIPPET_BASE_NAME)
		await helper.navigateToSnippetsAdmin()

		await helper.createAndActivateSnippet({
			name: snippetName,
			code: "add_filter('show_admin_bar', '__return_false');"
		})
		await helper.navigateToSnippetsAdmin()
	})

	test.afterEach(async () => {
		await helper.cleanupSnippet(snippetName)
	})

	test('Filters snippets as the search query changes without a submit control', async ({ page }) => {
		const search = page.getByRole('search')
		const searchInput = search.getByRole('searchbox', { name: 'Search Snippets:' })
		const snippetRow = page.getByRole('row', { name: new RegExp(snippetName) })

		await searchInput.fill(snippetName)

		await expect(snippetRow).toBeVisible()
		await searchInput.fill(`${snippetName}-does-not-exist`)
		await expect(snippetRow).toBeHidden()
		await expect(searchInput).toBeEnabled()

		const tags = page.getByRole('combobox', { name: 'Filter snippets by tag' })
		const bulkActions = page.getByRole('combobox', { name: 'Select bulk action' })
		await expect(tags).toBeVisible()
		await expect(tags).toBeDisabled()
		await expect(bulkActions).toHaveCount(1)
		await expect(bulkActions).toBeVisible()
		await expect(bulkActions).toBeDisabled()
		await expectEmptyPagination(page)

		await searchInput.fill(snippetName)
		await expect(snippetRow).toBeVisible()
		await expect(bulkActions.first()).toBeEnabled()
		await expect(search.getByRole('button', { name: 'Search' })).toHaveCount(0)
	})

	test('Shows the toolbar Select all checkbox only in card view', async ({ page }) => {
		const selectAll = page.getByRole('checkbox', { name: 'Select all items', exact: true })
		await expect(selectAll).toHaveCount(0)

		try {
			await switchSnippetView(page, 'Card view')
			await expect(selectAll).toBeVisible()
		} finally {
			await switchSnippetView(page, 'Table view')
		}

		await expect(selectAll).toHaveCount(0)
	})

	test('Displays the filtered snippets list for Pro type URLs', async ({ page }) => {
		const cssName = SnippetsTestHelper.makeUniqueSnippetName()
		await SnippetsTestHelper.createSnippetViaCli({ name: cssName, active: false, type: 'css' })

		try {
			for (const type of ['css', 'js', 'cond']) {
				await page.goto(`${URLS.SNIPPETS_ADMIN}&subpage=snippets&type=${type}`)
				await expect(page.getByRole('heading', { level: 1, name: 'Local Snippets', exact: true })).toBeVisible()
				await expect(page.getByRole('combobox', { name: 'Filter snippets by type' })).toBeVisible()
				await expect(page.getByRole('searchbox', { name: 'Search Snippets:' })).toBeVisible()
				await expect(snippetRowByName(page, snippetName)).toBeHidden()
				await expect(snippetRowByName(page, cssName)).toBeVisible({ visible: 'css' === type })
			}
		} finally {
			await helper.cleanupSnippet(cssName)
		}
	})

	test('Filters by type from the dropdown while preserving the search query', async ({ page }) => {
		const filter = page.getByRole('combobox', { name: 'Filter snippets by type' })
		await expect(page.locator('.snippet-type-nav-wrapper')).toHaveCount(0)
		const search = page.getByRole('searchbox', { name: 'Search Snippets:' })
		const row = page.getByRole('row', { name: new RegExp(snippetName) })

		await search.fill(snippetName)
		await expect(row).toBeVisible()
		await filter.press('ArrowDown')
		await expect(page.getByRole('option', { name: /CSS Styles Pro/i })).toBeVisible()
		await page.getByRole('option', { name: /HTML Content/i }).click()
		await expect(page).toHaveURL(/[?&]type=html(?:&|$)/)
		await expect(page.getByRole('heading', { level: 1, name: 'Local Snippets', exact: true })).toBeVisible()
		await expect(row).toBeHidden()
		const tags = page.getByRole('combobox', { name: 'Filter snippets by tag' })
		const bulkActions = page.getByRole('combobox', { name: 'Select bulk action' })
		await expect(tags).toBeVisible()
		await expect(tags).toBeDisabled()
		await expect(bulkActions).toHaveCount(1)
		await expect(bulkActions).toBeDisabled()
		await expect(page.getByRole('checkbox', { name: 'Select all items' })).toHaveCount(0)
		await expectEmptyPagination(page)
		await expect(filter).toBeEnabled()

		await filter.press('ArrowDown')
		await page.getByRole('option', { name: /PHP Functions/i }).click()
		await expect(page.locator(SELECTORS.SNIPPET_TYPE_SELECT)).toHaveText(/php/i)
		await expect(page.getByRole('heading', { level: 1, name: 'Local Snippets', exact: true })).toBeVisible()
		await expect(search).toHaveValue(snippetName)
		await expect(row).toBeVisible()
		await expect(bulkActions.first()).toBeEnabled()

		await filter.press('ArrowDown')
		await page.getByRole('option', { name: 'All Types' }).click()
		await expect(page).not.toHaveURL(/[?&]type=/)
		await expect(page.getByRole('heading', { level: 1, name: 'Local Snippets', exact: true })).toBeVisible()
	})

	test('Card view keeps the selected tag visible when a type has no matches', async ({ page }) => {
		const name = SnippetsTestHelper.makeUniqueSnippetName()
		const tag = `filter-${Date.now()}`
		await SnippetsTestHelper.createSnippetViaCli({ name, active: false, type: 'php', tags: [tag] })

		try {
			await helper.navigateToSnippetsAdmin()
			await switchSnippetView(page, 'Card view')
			const filter = page.getByRole('combobox', { name: 'Filter snippets by type' })
			const tags = page.getByRole('combobox', { name: 'Filter snippets by tag' })
			const bulk = page.getByRole('combobox', { name: 'Select bulk action' }).first()
			const search = page.getByRole('searchbox', { name: 'Search Snippets:' })
			const selectedTag = page.locator('.tablenav.top .neutral-badge').filter({ hasText: tag })
			await tags.press('ArrowDown')
			await page.getByRole('option', { name: tag }).click()
			await expect(page).toHaveURL(new RegExp(`[?&]tag=${tag}(?:&|$)`))
			await filter.press('ArrowDown')
			await page.getByRole('option', { name: /HTML Content/i }).click()
			await expect(tags).toBeVisible()
			await expect(tags).toBeDisabled()
			await expect(selectedTag).toBeVisible()
			await expect(bulk).toBeDisabled()
			await expect(search).toBeVisible()
			await expect(search).toBeDisabled()
			await expectEmptyPagination(page)

			await filter.press('ArrowDown')
			await page.getByRole('option', { name: /PHP Functions/i }).click()
			await expect(tags).toBeEnabled()
			await expect(selectedTag).toBeVisible()
			await expect(bulk).toBeEnabled()
			await expect(search).toBeEnabled()

			await tags.press('ArrowDown')
			await page.getByRole('option', { name: 'All Tags' }).click()
			await expect(page).not.toHaveURL(/[?&]tag=/)
			await expect(selectedTag).toBeHidden()
		} finally {
			await switchSnippetView(page, 'Table view')
			await helper.cleanupSnippet(name)
		}
	})

	test('Card action popovers let keyboard focus continue through the document', async ({ page }) => {
		await switchSnippetView(page, 'Card view')

		try {
			const card = page.locator('.snippets-card-grid .code-snippets-card').filter({ hasText: snippetName })
			const trigger = card.getByRole('button', { name: `Actions for ${snippetName}` })
			const popover = card.locator('.kebab-menu-popover')

			await expect(card).toBeVisible()
			await trigger.click()
			await expect(popover).toBeVisible()
			await popover.getByRole('button').last().focus()
			await page.keyboard.press('Tab')

			await expect(page.locator('#bulk-action-selector-bottom')).toBeFocused()
			await expect(popover).toHaveCount(0)

			await trigger.click()
			await expect(popover).toBeVisible()
			await popover.getByRole('button').first().focus()
			await page.keyboard.press('Shift+Tab')

			await expect(trigger).toBeFocused()
			await expect(popover).toBeVisible()
			await page.keyboard.press('Shift+Tab')

			await expect(card.getByRole('link', { name: 'Edit' })).toBeFocused()
			await expect(popover).toHaveCount(0)
		} finally {
			await switchSnippetView(page, 'Table view').catch(() => undefined)
		}
	})

	test('Card view surfaces snippet insights in the card corner', async ({ page }) => {
		test.skip(!await SnippetsTestHelper.isProLicensed(), 'Snippet insights are available with a Pro licence.')

		await switchSnippetView(page, 'Card view')

		try {
			const card = page.locator('.snippets-card-grid .code-snippets-card').filter({ hasText: snippetName })
			const secureStatus = card.locator('.snippet-card-meta .snippet-secure-status')

			await expect(card).toBeVisible()
			await expect(secureStatus).toBeVisible()
			await expect(secureStatus.locator('.tooltip-trigger')).toHaveAccessibleName('Secure snippet')

			// A clean PHP snippet exposes security in the metadata row. Performance
			// or finding data remains beside it when available.
			const trigger = card.locator('.snippet-card-meta .cs-insights-trigger')

			// The snippet name must survive alongside the status elements rather than
			// being truncated away to nothing by a reserved gutter.
			const nameWidth = await card.locator('.snippet-card-header h3').evaluate(el => el.clientWidth)
			expect(nameWidth).toBeGreaterThan(100)

			if (await trigger.count()) {
				// The corner insights control opens the same modal as the table's
				// Insights column.
				const modal = page.locator('.cs-insights-modal')
				await trigger.click()
				await expect(modal).toBeVisible()

				// Dismiss before cleanup: the modal's screen overlay swallows pointer
				// events, so leaving it open makes the view switch below hang.
				await page.keyboard.press('Escape')
				await expect(modal).toHaveCount(0)
			}
		} finally {
			await switchSnippetView(page, 'Table view').catch(() => undefined)
		}
	})

	test('Card view omits the insights corner when a snippet has no data', async ({ page }) => {
		const cssSnippetName = SnippetsTestHelper.makeUniqueSnippetName()

		await SnippetsTestHelper.createSnippetViaCli({
			name: cssSnippetName,
			active: false,
			type: 'css'
		})
		await helper.navigateToSnippetsAdmin()
		await switchSnippetView(page, 'Card view')

		try {
			const card = page.locator('.snippets-card-grid .code-snippets-card').filter({ hasText: cssSnippetName })

			await expect(card).toBeVisible()

			// The scanner only covers PHP, so there is nothing to show — and unlike
			// the table column, the card renders no em-dash placeholder.
			await expect(card.locator('.cs-insights-trigger')).toHaveCount(0)
		} finally {
			await switchSnippetView(page, 'Table view').catch(() => undefined)
			await helper.cleanupSnippet(cssSnippetName)
		}
	})

	test('Can toggle snippet activation from list page', async ({ page }) => {
		const snippetRow = snippetRowByName(page, snippetName)

		const toggleCell = snippetRow.locator('td').first()
		const toggleSwitch = toggleCell.getByRole('switch').first()
		await expect(toggleSwitch).toBeVisible()

		// Active rows draw an accent border on the checkbox cell, so the same width
		// is reserved on every other row: without it, rows jump as they are toggled.
		const rowCheckbox = snippetRow.locator('.check-column input[type="checkbox"]')
		const checkboxInlineStart = async () => (await rowCheckbox.boundingBox())?.x ?? 0
		const initialInlineStart = await checkboxInlineStart()

		const initialChecked = await toggleSwitch.isChecked()
		await expect(toggleSwitch).toHaveAccessibleName(initialChecked ? /Deactivate/i : /Activate/i)

		await toggleSwitch.click({ force: true })
		if (initialChecked) {
			await expect(toggleSwitch).not.toBeChecked()
		} else {
			await expect(toggleSwitch).toBeChecked()
		}
		await expect(toggleSwitch).toHaveAccessibleName(!initialChecked ? /Deactivate/i : /Activate/i)
		expect(Math.abs(await checkboxInlineStart() - initialInlineStart))
			.toBeLessThanOrEqual(MAXIMUM_COLUMN_ALIGNMENT_OFFSET)

		await toggleSwitch.click({ force: true })
		if (initialChecked) {
			await expect(toggleSwitch).toBeChecked()
		} else {
			await expect(toggleSwitch).not.toBeChecked()
		}
		await expect(toggleSwitch).toHaveAccessibleName(initialChecked ? /Deactivate/i : /Activate/i)
	})

	test('Can access edit from list page', async ({ page }) => {
		const snippetRow = snippetRowByName(page, snippetName)

		await expect(snippetRow).toBeVisible()
		await snippetRow.locator(SELECTORS.SNIPPET_NAME_LINK).first().click()

		await expect(page).toHaveURL(/page=edit-snippet/)
		await expect(page.locator('#title')).toHaveValue(snippetName)
	})

	test('Can clone snippet from list page', async ({ page }) => {
		const snippetRow = snippetRowByName(page, snippetName)

		await clickRowAction(snippetRow, SELECTORS.CLONE_ACTION)

		await expect(page).toHaveURL(/page=snippets/)
		await expect(page.locator(SELECTORS.SNIPPETS_TABLE)).toBeVisible()

		// Verify that a cloned snippet exists in the table (use table-scoped check to avoid admin bar matches)
		const clonedRow = snippetRowByName(page, `${snippetName} [CLONE]`)
		await expect(clonedRow).toBeVisible()

		// Clean up the clone by trashing it
		await clickRowAction(clonedRow, SELECTORS.DELETE_ACTION)
		await expect(page.locator(SELECTORS.SNIPPETS_TABLE)).toBeVisible()
	})

	test('Can clone a snippet once from the preview modal', async ({ page }) => {
		let createRequests = 0

		const trackCreateRequest = async (route: Route) => {
			const request = route.request()
			const requestUrl = new URL(request.url())
			const restRoute = requestUrl.searchParams.get('rest_route')
			const isCreateRequest = 'POST' === request.method() && (
				requestUrl.pathname.endsWith('/code-snippets/v1/snippets') ||
				'/code-snippets/v1/snippets' === restRoute
			)

			if (isCreateRequest) {
				createRequests += 1
				await new Promise(resolve => setTimeout(resolve, TIMEOUTS.VERY_SHORT))
			}

			await route.continue()
		}

		await page.route('**/wp-json/code-snippets/v1/snippets*', trackCreateRequest)
		await page.route(/\/index\.php\?rest_route=/, trackCreateRequest)

		const snippetRow = snippetRowByName(page, snippetName)
		await clickRowAction(snippetRow, SELECTORS.PREVIEW_ACTION)

		const previewModal = page.getByRole('dialog', { name: snippetName })
		const cloneButton = previewModal.getByRole('button', { name: 'Clone' })
		await cloneButton.click()
		await expect(cloneButton).toBeDisabled()
		await cloneButton.click({ force: true })

		await expect(previewModal).toBeHidden()
		expect(createRequests).toBe(1)
		await helper.cleanupSnippet(`${snippetName} [CLONE]`)
	})

	test('Can trash a snippet from the preview modal', async ({ page }) => {
		const snippetRow = snippetRowByName(page, snippetName)
		await clickRowAction(snippetRow, SELECTORS.PREVIEW_ACTION)

		const previewModal = page.getByRole('dialog', { name: snippetName })
		await previewModal.getByRole('button', { name: 'Trash' }).click()

		const confirmDialog = page.getByRole('dialog', { name: 'Are you sure?' })
		await confirmDialog.getByRole('button', { name: 'Trash' }).click()
		await expect(previewModal).toBeHidden()

		await page.locator('a[href*="status=trashed"]').first().click()
		await expect(page).toHaveURL(/status=trashed/)
		await expect(page.locator(`${SELECTORS.SNIPPET_ROW}:has-text("${snippetName}")`).first()).toBeVisible()
	})

	test('Can delete snippet from list page', async ({ page }) => {
		const snippetRow = snippetRowByName(page, snippetName)

		// Click "Trash" in row actions — in the new React UI, this moves to trash immediately (no dialog)
		await clickRowAction(snippetRow, SELECTORS.DELETE_ACTION)

		// Some implementations show a confirmation modal that must be dismissed.
		const confirmDialog = page.locator('[role="dialog"]').filter({ hasText: /Are you sure\\?/i })
		const dialogVisible = await confirmDialog
			.waitFor({ state: 'visible', timeout: TIMEOUTS.VERY_SHORT })
			.then(() => true)
			.catch(() => false)

		if (dialogVisible) {
			await confirmDialog.locator('button:has-text("Trash"), button:has-text("Delete")').first().click()
			await confirmDialog.waitFor({ state: 'hidden', timeout: TIMEOUTS.DEFAULT }).catch(() => undefined)
		}

		await expect(page).toHaveURL(/page=snippets/)
		await expect(page.locator(SELECTORS.SNIPPETS_TABLE)).toBeVisible()

		// Navigate to the trash view using the new filter link format
		const trashedLink = page.locator('a[href*="status=trashed"]').first()
		await expect(trashedLink).toBeVisible()
		await trashedLink.click()

		await expect(page).toHaveURL(/status=trashed/, { timeout: TIMEOUTS.DEFAULT })
		await expect(page.locator(SELECTORS.SNIPPETS_TABLE)).toBeVisible()

		const trashedRow = page.locator(`${SELECTORS.SNIPPET_ROW}:has-text("${snippetName}")`).first()
		await expect(trashedRow).toBeVisible({ timeout: TIMEOUTS.DEFAULT })
		await expect(trashedRow).toContainText(/Restore/i)
	})

	test('Can export snippet from list page', async ({ page }) => {
		test.setTimeout(TIMEOUTS.LONG)
		const snippetRow = snippetRowByName(page, snippetName)
		await expect(snippetRow).toBeVisible()
		await snippetRow.hover()
		await expect(snippetRow.locator(SELECTORS.EXPORT_ACTION).first()).toBeVisible()

		const download = await Promise.all([
			page.waitForEvent('download'),
			snippetRow.locator(SELECTORS.EXPORT_ACTION).first().click()
		]).then(([downloadEvent]) => downloadEvent)

		expect(download.suggestedFilename()).toMatch(/\.json$/)
	})

	test('Can export multiple snippets from bulk actions', async ({ page }) => {
		test.setTimeout(TIMEOUTS.LONG)
		const secondSnippetName = SnippetsTestHelper.makeUniqueSnippetName()

		await helper.createAndActivateSnippet({
			name: secondSnippetName,
			code: "add_filter('show_admin_bar', '__return_false');"
		})
		await helper.navigateToSnippetsAdmin()

		const firstRow = snippetRowByName(page, snippetName)
		const secondRow = snippetRowByName(page, secondSnippetName)

		await expect(firstRow).toBeVisible()
		await expect(secondRow).toBeVisible()

		await firstRow.locator('input[name="checked[]"]').check({ force: true })
		await secondRow.locator('input[name="checked[]"]').check({ force: true })
		await page.locator('select[name="action"]').first().selectOption({ label: 'Export' })

		const download = await Promise.all([
			page.waitForEvent('download'),
			page.locator('#doaction').click()
		]).then(([downloadEvent]) => downloadEvent)

		expect(download.suggestedFilename()).toBe('snippets.code-snippets.json')

		await helper.cleanupSnippet(secondSnippetName)
	})

	test('Can download a single snippet from bulk actions', async ({ page }) => {
		test.setTimeout(TIMEOUTS.LONG)
		await helper.filterSnippetsByName(snippetName)
		const snippetRow = snippetRowByName(page, snippetName)
		await expect(snippetRow).toBeVisible()

		await snippetRow.locator('input[name="checked[]"]').check({ force: true })
		await page.locator('select[name="action"]').first().selectOption({ label: 'Download' })

		const download = await Promise.all([
			page.waitForEvent('download'),
			page.locator('#doaction').click()
		]).then(([downloadEvent]) => downloadEvent)

		expect(download.suggestedFilename()).toMatch(/\.code-snippets\.php$/)
	})

	test('Can download multiple snippets from bulk actions as a zip archive', async ({ page }) => {
		test.setTimeout(TIMEOUTS.LONG)
		const secondSnippetName = SnippetsTestHelper.makeUniqueSnippetName('E2E Download CSS')

		await SnippetsTestHelper.createSnippetViaCli({
			name: secondSnippetName,
			active: false,
			type: 'css'
		})
		await helper.navigateToSnippetsAdmin()

		const firstRow = snippetRowByName(page, snippetName)
		const secondRow = snippetRowByName(page, secondSnippetName)

		await expect(firstRow).toBeVisible()
		await expect(secondRow).toBeVisible()

		await firstRow.locator('input[name="checked[]"]').check({ force: true })
		await secondRow.locator('input[name="checked[]"]').check({ force: true })
		await page.locator('select[name="action"]').first().selectOption({ label: 'Download' })

		const download = await Promise.all([
			page.waitForEvent('download'),
			page.locator('#doaction').click()
		]).then(([downloadEvent]) => downloadEvent)

		expect(download.suggestedFilename()).toMatch(/^code-snippets-\d+\.zip$/)

		await helper.cleanupSnippet(secondSnippetName)
	})

	test('Bulk download stays scoped to the current page selection', async ({ page }) => {
		test.setTimeout(TIMEOUTS.LONG)
		const bulkScopeBaseName = 'E2E Bulk Scope'
		const firstScopedSnippetName = SnippetsTestHelper.makeUniqueSnippetName(bulkScopeBaseName)
		const secondScopedSnippetName = SnippetsTestHelper.makeUniqueSnippetName(bulkScopeBaseName)

		await SnippetsTestHelper.setSnippetsPerPage(1)

		try {
			await helper.createAndActivateSnippet({
				name: firstScopedSnippetName,
				code: "add_filter('show_admin_bar', '__return_false');"
			})
			await helper.createAndActivateSnippet({
				name: secondScopedSnippetName,
				code: "add_filter('show_admin_bar', '__return_false');"
			})
			await helper.navigateToSnippetsAdmin()

			await page.locator('#snippets_search').fill(bulkScopeBaseName)

			const firstPageRow = page.locator(SELECTORS.SNIPPET_ROW).first()
			await expect(firstPageRow).toBeVisible()
			await firstPageRow.locator('input[name="checked[]"]').check({ force: true })

			await page.locator('.next-page').first().click()

			const secondPageRow = page.locator(SELECTORS.SNIPPET_ROW).first()
			await expect(secondPageRow).toBeVisible()
			await secondPageRow.locator('input[name="checked[]"]').check({ force: true })
			await page.locator('select[name="action"]').first().selectOption({ label: 'Download' })

			const download = await Promise.all([
				page.waitForEvent('download'),
				page.locator('#doaction').click()
			]).then(([downloadEvent]) => downloadEvent)

			expect(download.suggestedFilename()).toMatch(/\.code-snippets\.php$/)
		} finally {
			await SnippetsTestHelper.resetSnippetsPerPage()
			await helper.cleanupSnippet(firstScopedSnippetName)
			await helper.cleanupSnippet(secondScopedSnippetName)
		}
	})

	test('Bulk export stays scoped to the current page selection', async ({ page }) => {
		test.setTimeout(TIMEOUTS.LONG)
		const bulkScopeBaseName = 'E2E Bulk Scope Export'
		const firstScopedSnippetName = SnippetsTestHelper.makeUniqueSnippetName(bulkScopeBaseName)
		const secondScopedSnippetName = SnippetsTestHelper.makeUniqueSnippetName(bulkScopeBaseName)

		await SnippetsTestHelper.setSnippetsPerPage(1)

		try {
			await helper.createAndActivateSnippet({
				name: firstScopedSnippetName,
				code: "add_filter('show_admin_bar', '__return_false');"
			})
			await helper.createAndActivateSnippet({
				name: secondScopedSnippetName,
				code: "add_filter('show_admin_bar', '__return_false');"
			})
			await helper.navigateToSnippetsAdmin()

			await page.locator('#snippets_search').fill(bulkScopeBaseName)

			// Select a row on page 1.
			const firstPageRow = page.locator(SELECTORS.SNIPPET_ROW).first()
			await expect(firstPageRow).toBeVisible()
			await firstPageRow.locator('input[name="checked[]"]').check({ force: true })

			// Navigate to page 2 - the page-1 selection should be cleared.
			await page.locator('.next-page').first().click()

			// Select the row on page 2 and export.
			const secondPageRow = page.locator(SELECTORS.SNIPPET_ROW).first()
			await expect(secondPageRow).toBeVisible()
			await secondPageRow.locator('input[name="checked[]"]').check({ force: true })
			await page.locator('select[name="action"]').first().selectOption({ label: 'Export' })

			const download = await Promise.all([
				page.waitForEvent('download'),
				page.locator('#doaction').click()
			]).then(([downloadEvent]) => downloadEvent)

			// A single-snippet export (not a multi-snippet archive) confirms only the page-2
			// snippet — not both — was included in the selection.
			expect(download.suggestedFilename()).toMatch(/\.code-snippets\.json$/)
			const downloadPath = await download.path()
			if (!downloadPath) {
				throw new Error('Download did not produce a local file path')
			}
			const parsed = <{ snippets: { name: string }[] }><unknown>JSON.parse(readFileSync(downloadPath, 'utf-8'))
			expect(parsed.snippets).toHaveLength(1)
		} finally {
			await SnippetsTestHelper.resetSnippetsPerPage()
			await helper.cleanupSnippet(firstScopedSnippetName)
			await helper.cleanupSnippet(secondScopedSnippetName)
		}
	})
})

test.describe('Snippet run location', () => {
	const PREFIX = 'E2E Run Location'

	interface LocatedSnippet {
		type: 'php' | 'html' | 'css' | 'js'
		scope: string
		label: string
	}

	const locatedSnippets: LocatedSnippet[] = [
		{ type: 'php', scope: 'global', label: 'Run everywhere' },
		{ type: 'php', scope: 'admin', label: 'Only run in administration area' },
		{ type: 'php', scope: 'front-end', label: 'Only run on site front-end' },
		{ type: 'php', scope: 'single-use', label: 'Only run once' },
		{ type: 'html', scope: 'content', label: 'Where inserted in editor' },
		{ type: 'css', scope: 'site-css', label: 'Site front-end' },
		{ type: 'js', scope: 'site-head-js', label: 'In site header (<head> section)' }
	]

	const snippetNames: Record<string, string> = {}
	let conditionSnippetName = ''
	let helper: SnippetsTestHelper

	test.beforeAll(async () => {
		await SnippetsTestHelper.cleanupSnippetsByPrefix(PREFIX)

		for (const { type, scope } of locatedSnippets) {
			snippetNames[scope] = SnippetsTestHelper.makeUniqueSnippetName(`${PREFIX} ${scope}`)
			await SnippetsTestHelper.createSnippetViaCli({
				name: snippetNames[scope],
				active: false,
				type,
				scope
			})
		}

		conditionSnippetName = SnippetsTestHelper.makeUniqueSnippetName(`${PREFIX} condition`)
		await SnippetsTestHelper.createSnippetViaCli({
			name: conditionSnippetName,
			active: false,
			type: 'cond'
		})
	})

	test.afterAll(async () => {
		await SnippetsTestHelper.cleanupSnippetsByPrefix(PREFIX)
	})

	test.beforeEach(async ({ page }) => {
		helper = new SnippetsTestHelper(page)
		await helper.navigateToSnippetsAdmin()
	})

	test('Table rows show the same location label the editor offers', async ({ page }) => {
		for (const { scope, label } of locatedSnippets) {
			const cell = snippetRowByName(page, snippetNames[scope]).locator('.column-location')
			await expect(cell).toHaveText(label)

			// The icon hides from assistive tech, so the label carries the meaning.
			const icon = cell.locator('.dashicons')
			await expect(icon).toHaveCount(1)
			await expect(icon).toHaveAttribute('aria-hidden', 'true')
		}
	})

	test('Table rows show no location for conditional snippets', async ({ page }) => {
		const cell = snippetRowByName(page, conditionSnippetName).locator('.column-location')
		await expect(cell).toHaveText('—')
	})

	test('Cards show the same location label as the table', async ({ page }) => {
		await switchSnippetView(page, 'Card view')

		try {
			for (const { scope, label } of locatedSnippets) {
				const card = page.locator('.snippets-card-grid .code-snippets-card').filter({ hasText: snippetNames[scope] })
				await expect(card).toBeVisible()
				await expect(card.locator('.snippet-card-location .snippet-location')).toHaveText(label)
			}
		} finally {
			await switchSnippetView(page, 'Table view').catch(() => undefined)
		}
	})

	test('Cards show no location for conditional snippets', async ({ page }) => {
		await switchSnippetView(page, 'Card view')

		try {
			const card = page.locator('.snippets-card-grid .code-snippets-card').filter({ hasText: conditionSnippetName })
			await expect(card).toBeVisible()
			await expect(card.locator('.snippet-card-location')).toHaveCount(0)
		} finally {
			await switchSnippetView(page, 'Table view').catch(() => undefined)
		}
	})
})

test.describe('Manage table Screen Options', () => {
	let helper: SnippetsTestHelper
	let snippetName: string
	let unrelatedSnippetName: string | undefined

	test.beforeEach(async ({ page }) => {
		helper = new SnippetsTestHelper(page)
		snippetName = SnippetsTestHelper.makeUniqueSnippetName('E2E Screen Options')
		unrelatedSnippetName = undefined
		await SnippetsTestHelper.cleanupSnippetsByPrefix(DEFAULT_E2E_SNIPPET_BASE_NAME)
		await helper.createAndActivateSnippet({
			name: snippetName,
			code: "add_filter('show_admin_bar', '__return_false');"
		})
		await helper.navigateToSnippetsAdmin()
	})

	test.afterEach(async () => {
		await helper.cleanupSnippet(snippetName)
		if (unrelatedSnippetName) {
			await helper.cleanupSnippet(unrelatedSnippetName)
		}
	})

	const openScreenOptions = async (page: Page) => {
		const panel = page.locator('#adv-settings')
		const isVisible = await panel.isVisible().catch(() => false)

		if (!isVisible) {
			await page.locator('#show-settings-link').click()
			await expect(panel).toBeVisible()
		}
	}

	test('Column visibility toggle hides and shows columns in real time', async ({ page }) => {
		await openScreenOptions(page)

		const descToggle = page.locator('#adv-settings input.hide-column-tog[value="desc"]')
		await expect(descToggle).toBeVisible()

		// Ensure Description column is initially visible.
		await descToggle.check()
		await expect(page.locator('.wp-list-table th.column-desc').first()).not.toHaveClass(/\bhidden\b/)

		// Uncheck — column should disappear in real time.
		await descToggle.uncheck()
		await expect(page.locator('.wp-list-table th.column-desc').first()).toHaveClass(/\bhidden\b/)

		// Re-check — column should reappear in real time.
		await descToggle.check()
		await expect(page.locator('.wp-list-table th.column-desc').first()).not.toHaveClass(/\bhidden\b/)
	})

	test('ID column visibility persists when enabled and supports ID search', async ({ page }) => {
		const snippetRow = snippetRowByName(page, snippetName)
		const editUrl = await snippetRow.locator('.snippet-name').getAttribute('href')
		const snippetId = new URL(editUrl ?? '', page.url()).searchParams.get('id')

		if (!snippetId) {
			throw new Error('Created snippet does not have an edit URL with an ID')
		}

		unrelatedSnippetName = SnippetsTestHelper.makeUniqueSnippetName('E2E ID Search')
		const unrelatedSnippetId = await SnippetsTestHelper.createSnippetViaCli({
			name: unrelatedSnippetName,
			active: false
		})
		expect(unrelatedSnippetId).not.toBe(Number(snippetId))

		await openScreenOptions(page)

		const idToggle = page.locator('#adv-settings input.hide-column-tog[value="id"]')
		await expect(idToggle).toBeVisible()
		await idToggle.uncheck()
		await expect(page.locator('.wp-list-table th.column-id').first()).toHaveClass(/\bhidden\b/)

		await idToggle.check()
		await page.locator('#screen-options-apply').click()
		await page.waitForLoadState('networkidle')

		await helper.navigateToSnippetsAdmin()
		await openScreenOptions(page)
		await expect(idToggle).toBeChecked()
		await expect(page.locator('.wp-list-table th.column-id').first()).not.toHaveClass(/\bhidden\b/)
		await expect(snippetRowByName(page, snippetName).locator('.column-id')).toHaveText(snippetId)
		await expect(snippetRowByName(page, unrelatedSnippetName)).toBeVisible()

		await page.getByRole('searchbox', { name: 'Search Snippets:' }).fill(snippetId)
		await expect(snippetRowByName(page, snippetName)).toBeVisible()
		await expect(snippetRowByName(page, unrelatedSnippetName)).toBeHidden()

		await idToggle.uncheck()
		await page.locator('#screen-options-apply').click()
		await page.waitForLoadState('networkidle')
	})

	test('Location column visibility toggle hides and shows columns in real time', async ({ page }) => {
		await openScreenOptions(page)

		const locationToggle = page.locator('#adv-settings input.hide-column-tog[value="location"]')
		await expect(locationToggle).toBeVisible()

		// Ensure Location column is initially visible.
		await locationToggle.check()
		await expect(page.locator('.wp-list-table th.column-location').first()).not.toHaveClass(/\bhidden\b/)

		// Uncheck — column should disappear in real time.
		await locationToggle.uncheck()
		await expect(page.locator('.wp-list-table th.column-location').first()).toHaveClass(/\bhidden\b/)

		// Re-check — column should reappear in real time.
		await locationToggle.check()
		await expect(page.locator('.wp-list-table th.column-location').first()).not.toHaveClass(/\bhidden\b/)
	})

	test('Truncation toggle applies and removes the truncation class in real time', async ({ page }) => {
		await openScreenOptions(page)

		const truncationToggle = page.locator('#snippets-table-truncate-row-values')
		await expect(truncationToggle).toBeVisible()

		// Enable truncation and verify the CSS class is applied.
		await truncationToggle.check()
		await expect(page.locator('.wp-list-table.truncate-row-values')).toBeVisible()

		// Disable truncation and verify the CSS class is removed.
		await truncationToggle.uncheck()
		await expect(page.locator('.wp-list-table.truncate-row-values')).toBeHidden()

		// Re-enable and verify restoration.
		await truncationToggle.check()
		await expect(page.locator('.wp-list-table.truncate-row-values')).toBeVisible()
	})

	test('Descriptions are only clamped while truncation is enabled', async ({ page }) => {
		const longDescription =
			'This description is deliberately long enough to wrap well past the two lines ' +
			'that the table clamps it to while the truncation option is enabled, so that ' +
			'switching the option off has something visible to reveal. '

		unrelatedSnippetName = SnippetsTestHelper.makeUniqueSnippetName('E2E Long Description')
		await SnippetsTestHelper.createSnippetViaCli({
			name: unrelatedSnippetName,
			active: false,
			desc: longDescription.repeat(3)
		})

		await helper.navigateToSnippetsAdmin()

		await openScreenOptions(page)
		await page.locator('#adv-settings input.hide-column-tog[value="desc"]').check()

		const description = snippetRowByName(page, unrelatedSnippetName).locator('.snippet-description-content')
		await expect(description).toBeVisible()

		const truncationToggle = page.locator('#snippets-table-truncate-row-values')

		await truncationToggle.check()
		await expect(description).toHaveCSS('-webkit-line-clamp', '2')

		await truncationToggle.uncheck()
		await expect(description).toHaveCSS('-webkit-line-clamp', 'none')

		// The clamp is what hid the rest of the description, so without it the
		// element has to be tall enough for all of its own content. One pixel of
		// tolerance covers sub-pixel rounding in the browser's layout.
		const hiddenOverflow = await description.evaluate(el => el.scrollHeight - el.clientHeight)
		expect(hiddenOverflow).toBeLessThanOrEqual(1)

		// Restore the default so later tests and the dev site are unaffected.
		await truncationToggle.check()
	})

	test('Truncation preference survives Apply and a page reload', async ({ page }) => {
		await openScreenOptions(page)
		await page.locator('#snippets-table-truncate-row-values').uncheck()

		await page.locator('#screen-options-apply').click()
		await page.waitForLoadState('networkidle')

		await helper.navigateToSnippetsAdmin()
		await openScreenOptions(page)

		await expect(page.locator('#snippets-table-truncate-row-values')).not.toBeChecked()
		await expect(page.locator('.wp-list-table.truncate-row-values')).toBeHidden()

		// Restore the default so later tests and the dev site are unaffected.
		await page.locator('#snippets-table-truncate-row-values').check()
		await page.locator('#screen-options-apply').click()
		await page.waitForLoadState('networkidle')
	})
})

test.describe('Snippets list order setting', () => {
	const PREFIX = 'E2E Order Test'
	const names = ['E2E Order Test Alpha', 'E2E Order Test Zulu']

	test.beforeAll(async () => {
		await SnippetsTestHelper.cleanupSnippetsByPrefix(PREFIX)
		for (const name of names) {
			await SnippetsTestHelper.createSnippetViaCli({ name, active: false, type: 'php' })
		}
	})

	test.afterAll(async () => {
		await SnippetsTestHelper.cleanupSnippetsByPrefix(PREFIX)
		await SnippetsTestHelper.setListOrder('priority-asc')
	})

	const firstMatchingName = async (page: Page): Promise<string> => {
		const rows = page.locator(`${SELECTORS.SNIPPET_ROW}:has(a${SELECTORS.SNIPPET_NAME_LINK})`)
		await rows.first().waitFor()
		const all = await rows.locator(`a${SELECTORS.SNIPPET_NAME_LINK}`).allInnerTexts()
		return all.find(name => name.startsWith(PREFIX)) ?? ''
	}

	// The setting describes itself as the default order for this screen, so it
	// decides how the table opens. Sorting moved to the column headings during
	// the admin rewrite and the setting was left reading nothing at all.
	test('Snippets List Order decides the order the table opens in', async ({ page }) => {
		const helper = new SnippetsTestHelper(page)

		await SnippetsTestHelper.setListOrder('name-asc')
		await helper.navigateToSnippetsAdmin()
		expect(await firstMatchingName(page)).toBe('E2E Order Test Alpha')

		await SnippetsTestHelper.setListOrder('name-desc')
		await helper.navigateToSnippetsAdmin()
		expect(await firstMatchingName(page)).toBe('E2E Order Test Zulu')
	})
})
