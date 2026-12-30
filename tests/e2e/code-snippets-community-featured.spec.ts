import { expect, test } from '@playwright/test'
import { TIMEOUTS, URLS } from './helpers/constants'
import { wpCli } from './helpers/wpCli'
import type { Page } from '@playwright/test'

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

const closePreviewIfOpen = async (page: Page) => {
	const closeButton = page.getByRole('button', { name: 'Close' })

	if (await closeButton.isVisible()) {
		await closeButton.click()
	}
}

const openCommunityCloud = async (page: Page) => {
	await page.goto(URLS.CLOUD_COMMUNITY_ADMIN)
	await page.waitForLoadState('domcontentloaded')
}

const isFeaturedRequest = (url: URL): boolean =>
	url.pathname.includes('/cloud/snippets/featured') ||
	true === url.searchParams.get('rest_route')?.includes('/cloud/snippets/featured')

const isSearchRequest = (url: URL): boolean =>
	url.pathname.endsWith('/cloud/snippets') ||
	true === url.searchParams.get('rest_route')?.endsWith('/cloud/snippets')

const isSnippetDownloadRequest = (url: URL): boolean =>
	url.pathname.includes('/cloud/snippets/501/download') ||
	true === url.searchParams.get('rest_route')?.includes('/cloud/snippets/501/download')

const makeCloudSnippet = (id: number, name: string, localId: number | null = null) => ({
	id,
	slug: `mock-cloud-snippet-${id}`,
	name,
	description: 'Mock description',
	code: '<?php echo "mock";',
	tags: [],
	scope: 'global',
	codevault: 'MockVault',
	total_votes: 0,
	vote_count: 0,
	wp_tested: '',
	status: 4,
	created: '2026-01-01 00:00:00',
	updated: '2026-01-01 00:00:00',
	revision: 1,
	is_owner: false,
	local_id: localId,
	update_available: false
})

const makeFeaturedResponse = (snippets = [makeCloudSnippet(501, 'Mock Cloud Snippet')]) => ({
	snippets,
	page: 1,
	total_pages: 1,
	total_snippets: snippets.length,
	available_filters: {}
})

test.describe('Community Cloud Featured Snippets', () => {
	const jsErrors: string[] = []

	test.beforeEach(({ page }) => {
		jsErrors.length = 0

		page.on('pageerror', error => {
			jsErrors.push(error.message)
		})
	})

	// Restore the stored view rather than clicking the toolbar back: a failed
	// request removes the results, and the view toggle along with them.
	test.afterEach(async () => {
		await wpCli(['eval', "delete_option( 'code_snippets_snippet_view' );"])
	})

	test('Page loads without JavaScript errors', async ({ page }) => {
		await openCommunityCloud(page)

		// Wait for the cloud search form to render, confirming the React app mounted.
		await expect(page.locator('.cloud-search')).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

		expect(jsErrors).toHaveLength(0)
	})

	test('Featured heading appears or graceful empty state', async ({ page }) => {
		await openCommunityCloud(page)

		// Wait for the search form — this confirms the page rendered.
		await expect(page.locator('.cloud-search')).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

		// Wait for the loading spinner to disappear, indicating the featured request completed.
		await page.locator('.cloud-search .components-spinner')
			.waitFor({ state: 'hidden', timeout: TIMEOUTS.DEFAULT })
			.catch(() => undefined)

		const featuredHeading = page.locator('.cloud-snippets-heading', { hasText: 'Featured Snippets' })
		const headingVisible = await featuredHeading
			.waitFor({ state: 'visible', timeout: TIMEOUTS.SHORT })
			.then(() => true)
			.catch(() => false)

		if (headingVisible) {
			await expect(featuredHeading).toContainText('Featured Snippets')
		} else {
			// Cloud API unreachable — verify no crash: the search form is still functional.
			await expect(page.locator('.cloud-search')).toBeVisible()
			await expect(page.locator('#cloud-search-query')).toBeVisible()
		}
	})

	test('Keeps all Cloud filters and pagination on one desktop row and wraps filters on phones', async ({ page }) => {
		await page.route(isFeaturedRequest, route => route.fulfill({
			json: {
				...makeFeaturedResponse(),
				available_filters: {
					types: [{ id: 2, name: 'PHP' }],
					categories: [{ id: 7, name: 'Administration' }],
					statuses: [{ id: 4, name: 'Published' }]
				}
			}
		}))
		await page.setViewportSize({ width: 1500, height: 900 })
		await openCommunityCloud(page)
		await switchSnippetView(page, 'Card view')

		const toolbar = page.locator('.cloud-search .tablenav.top')
		const pagination = toolbar.getByRole('navigation', { name: 'Pagination, before the table' })
		await expect(pagination).toBeVisible()
		await expect(toolbar.getByRole('combobox')).toHaveCount(4)
		const firstRowEnd = await toolbar.getByRole('combobox', { name: 'Select bulk action' })
			.evaluate(element => element.getBoundingClientRect().bottom)
		const paginationStart = await pagination.evaluate(element => element.getBoundingClientRect().top)
		expect(paginationStart).toBeLessThan(firstRowEnd)

		await page.setViewportSize({ width: 390, height: 844 })
		await expect(toolbar.getByText('All Types', { exact: true })).toBeVisible()
		const overflow = await toolbar.evaluate(element => element.scrollWidth - element.clientWidth)
		expect(overflow).toBeLessThanOrEqual(0)
	})

	test('Filters by available Cloud type IDs and clears the type without losing the category', async ({ page }) => {
		const requests: URLSearchParams[] = []
		await page.route(isFeaturedRequest, route => {
			requests.push(new URL(route.request().url()).searchParams)
			return route.fulfill({
				json: {
					...makeFeaturedResponse(),
					available_filters: {
						categories: [{ id: 7, name: 'Admin' }],
						types: [{ id: 42, name: 'Javascript' }, { id: 2, name: 'PHP' }]
					}
				}
			})
		})

		await page.goto(`${URLS.CLOUD_COMMUNITY_ADMIN}&category=7&paged=2`)
		const picker = page.getByRole('combobox', { name: 'Snippet Type' })
		await picker.press('ArrowDown')
		await expect(page.getByRole('listbox').getByRole('option')).toHaveText([
			'All Types', /php.*Functions/i, /js.*Scripts.*Pro/i
		])
		await page.getByRole('option', { name: /JS Scripts Pro/i }).click()
		await expect.poll(() => requests.at(-1)?.get('type')).toBe('42')
		await expect(page).toHaveURL(/[?&]type=42(?:&|$)/)
		expect(requests.at(-1)?.get('page')).toBe('1')

		await picker.press('ArrowDown')
		await page.getByRole('option', { name: 'All Types' }).click()
		await expect.poll(() => requests.at(-1)?.get('type')).toBeNull()
		await expect(page).not.toHaveURL(/[?&]type=/)
		expect(requests.at(-1)?.get('category')).toBe('7')
	})

	test('Selects and clears Cloud category and status badges independently', async ({ page }) => {
		await page.route(isFeaturedRequest, route => route.fulfill({
			json: {
				...makeFeaturedResponse(),
				available_filters: {
					categories: [{ id: 7, name: 'Administration' }, { id: 9, name: 'Commerce' }],
					statuses: [{ id: 4, name: 'Published' }, { id: 8, name: 'Pro Verified' }]
				}
			}
		}))
		await openCommunityCloud(page)

		const category = page.getByRole('combobox', { name: 'Snippet Category' })
		const status = page.getByRole('combobox', { name: 'Snippet Status' })
		const menu = page.getByRole('listbox')
		await category.press('ArrowDown')
		await expect(menu.locator('.neutral-badge')).toHaveText(['Administration', 'Commerce'])
		await menu.getByRole('option', { name: 'Administration' }).click()
		await expect(page).toHaveURL(/[?&]category=7(?:&|$)/)

		await status.press('ArrowDown')
		await expect(menu.locator('.public-badge')).toHaveText('Published')
		await expect(menu.locator('.success-badge')).toHaveText('Pro Verified')
		await status.press('Escape')
		await expect(menu).toBeHidden()
		await status.press('ArrowDown')
		await menu.getByRole('option', { name: 'Pro Verified' }).click()
		await expect(page).toHaveURL(/[?&]status=8(?:&|$)/)

		await category.press('ArrowDown')
		await menu.getByRole('option', { name: 'All Categories' }).click()
		await expect(page).not.toHaveURL(/[?&]category=/)
		await expect(page).toHaveURL(/[?&]status=8(?:&|$)/)
		await status.press('ArrowDown')
		await menu.getByRole('option', { name: 'All Statuses' }).click()
		await expect(page).not.toHaveURL(/[?&]status=/)
	})

	test('Search overrides featured heading', async ({ page }) => {
		await openCommunityCloud(page)

		// Wait for the page to be ready.
		await expect(page.locator('.cloud-search')).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

		// Type a search term.
		const searchInput = page.locator('#cloud-search-query')
		await expect(searchInput).toBeVisible({ timeout: TIMEOUTS.DEFAULT })
		await searchInput.fill('disable comments')

		// Submit the search form.
		await page.locator('.cloud-search-form').getByRole('button', { name: /Search Cloud Library/i }).click()

		// Wait for the search to complete (spinner appears then disappears).
		await page.locator('.cloud-search .components-spinner')
			.waitFor({ state: 'hidden', timeout: TIMEOUTS.DEFAULT })
			.catch(() => undefined)

		// The "Featured Snippets" heading should no longer be visible (search-mode heading replaces it).
		await expect(page.locator('.cloud-snippets-heading', { hasText: 'Featured Snippets' })).not.toBeVisible()
	})

	test('Searches with AI and keeps the method after a reload', async ({ page }) => {
		const searchMethods: (string | null)[] = []

		await page.route(isFeaturedRequest, route => route.fulfill({
			contentType: 'application/json',
			body: JSON.stringify(makeFeaturedResponse())
		}))
		await page.route(isSearchRequest, route => {
			searchMethods.push(new URL(route.request().url()).searchParams.get('searchMethod'))
			return route.fulfill({
				contentType: 'application/json',
				body: JSON.stringify(makeFeaturedResponse())
			})
		})
		await openCommunityCloud(page)

		const searchMethod = page.getByLabel('Search method')
		await searchMethod.selectOption({ label: 'Search with AI' })
		await page.locator('#cloud-search-query').fill('disable comments')
		await page.locator('.cloud-search-form').getByRole('button', { name: /Search Cloud Library/i }).click()

		await expect.poll(() => searchMethods).toEqual(['ai'])
		await expect(page).toHaveURL(/[?&]by=ai(?:&|$)/)

		await page.reload()
		await expect(searchMethod).toHaveValue('ai')
		await expect.poll(() => searchMethods).toEqual(['ai', 'ai'])
	})

	test('Announces loading and error states while featured snippets resolve', async ({ page }) => {
		let releaseRequest: VoidFunction = () => undefined
		const requestPending = new Promise<void>(resolve => {
			releaseRequest = () => resolve()
		})

		await page.route(isFeaturedRequest, async route => {
			await requestPending
			return route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: JSON.stringify({ message: 'Cloud unavailable' })
			})
		})
		await openCommunityCloud(page)

		const loadingNotice = page.getByRole('status', { name: 'Community snippets status' })
		await expect(loadingNotice).toHaveClass(/code-snippets-notice/)
		await expect(loadingNotice).toContainText('Loading snippets from cloud…')

		releaseRequest()

		const errorNotice = page.getByRole('alert', { name: 'Community snippets status' })
		await expect(errorNotice).toHaveClass(/code-snippets-notice/)
		await expect(errorNotice)
			.toContainText('An error occurred while fetching search results. Please try again.')
	})

	test('Shares download state between the card and its preview', async ({ page }) => {
		let releaseDownload: VoidFunction = () => undefined
		const downloadPending = new Promise<void>(resolve => {
			releaseDownload = () => resolve()
		})
		let featuredRequests = 0

		// Every search result reports the snippet as not downloaded, including the
		// refresh that follows the download, so only the state shared between the two
		// mounts can show it as downloaded.
		await page.route(isFeaturedRequest, async route => {
			featuredRequests += 1

			// Hold the refresh back so the card can be checked before it arrives.
			if (1 < featuredRequests) {
				await new Promise(resolve => setTimeout(resolve, TIMEOUTS.SHORT))
			}

			return route.fulfill({
				contentType: 'application/json',
				body: JSON.stringify(makeFeaturedResponse([
					makeCloudSnippet(501, 'Downloadable Cloud Snippet'),
					makeCloudSnippet(502, 'Installed Cloud Snippet', 42)
				]))
			})
		})
		await page.route(isSnippetDownloadRequest, async route => {
			await downloadPending
			return route.fulfill({
				contentType: 'application/json',
				body: JSON.stringify({ success: true, snippet_id: 42, link_id: 501 })
			})
		})
		await openCommunityCloud(page)

		await switchSnippetView(page, 'Card view')

		try {
			const preview = page.locator('.code-snippets-preview-modal')

			// A snippet that is already installed offers editing rather than downloading.
			await page.getByRole('button', { name: 'Installed Cloud Snippet' }).click()
			await expect(preview.getByRole('link', { name: 'Edit' })).toBeVisible()
			await page.getByRole('button', { name: 'Close' }).click()

			const card = page.locator('.cloud-search-result', { hasText: 'Downloadable Cloud Snippet' })
			const cardActions = card.locator('.snippet-card-footer-actions')
			await card.getByRole('button', { name: 'Downloadable Cloud Snippet' }).click()
			await preview.getByRole('button', { name: 'Download' }).click()

			// Both mounts show the download as pending before the request resolves.
			await expect(preview.getByRole('button', { name: 'Download' })).toBeDisabled()
			await expect(cardActions.getByRole(
				'button',
				{ name: 'Download', exact: true, includeHidden: true }
			)).toBeDisabled()

			const downloaded = page.waitForResponse(response => isSnippetDownloadRequest(new URL(response.url())))
			releaseDownload()
			await downloaded

			// The card offers editing as soon as the download resolves, before the
			// refresh that follows it has returned.
			await expect(cardActions.getByRole(
				'link',
				{ name: 'Edit', exact: true, includeHidden: true }
			)).toHaveCount(1)
			expect(featuredRequests).toBeLessThan(3)

			// The refresh still reports the snippet as not downloaded, and the card
			// keeps offering editing regardless.
			await expect.poll(() => featuredRequests).toBeGreaterThan(1)
			await expect(cardActions.getByRole(
				'link',
				{ name: 'Edit', exact: true, includeHidden: true }
			)).toHaveCount(1)
		} finally {
			releaseDownload()
			await closePreviewIfOpen(page)
		}
	})

	test('Table checkboxes share the cloud selection state', async ({ page }) => {
		await page.route(isFeaturedRequest, route => route.fulfill({
			contentType: 'application/json',
			body: JSON.stringify(makeFeaturedResponse())
		}))
		await openCommunityCloud(page)
		await switchSnippetView(page, 'Table view')

		const table = page.locator('.cloud-snippets-table')
		await expect(table).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

		const headerCheckbox = table.locator('thead').getByRole('checkbox', { name: 'Select all downloadable snippets' })
		const rowCheckbox = table.locator('tbody').getByRole('checkbox', { name: 'Select Mock Cloud Snippet' })

		// The table owns the only select-all control; the toolbar checkbox is
		// reserved for the card view.
		await expect(page.getByRole('checkbox', { name: 'Select all items' })).toHaveCount(0)

		await rowCheckbox.check()
		await expect(rowCheckbox).toBeChecked()
		await expect(headerCheckbox).toBeChecked()

		await headerCheckbox.uncheck()
		await expect(rowCheckbox).not.toBeChecked()
	})
})
