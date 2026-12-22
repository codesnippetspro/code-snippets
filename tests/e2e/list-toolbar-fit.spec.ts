import { expect, test } from '@playwright/test'
import { URLS } from './helpers/constants'

// Browser layout can round opposing edges to adjacent CSS pixels.
const ROUNDING_TOLERANCE = 1

test.describe('Snippets toolbar fit', () => {
	for (const view of ['Table view', 'Card view']) {
		test(`keeps toolbar controls visible and separated in ${view}`, async ({ page }) => {
			await page.route('**/snippet-view', route => route.fulfill({ json: {} }))
			await page.goto(URLS.SNIPPETS_ADMIN)
			await page.getByRole('button', { name: view }).click()

			const toolbar = page.locator('.snippets-list-view .tablenav.top')
			const label = toolbar.getByText('All Types', { exact: true })
			await expect(label).toBeVisible()

			for (const width of [390, 783, 1024, 1280, 1360, 1400, 1401, 1440, 1520, 1600]) {
				await page.setViewportSize({ width, height: 900 })
				const fit = await toolbar.evaluate(nav => {
					const groups = Array.from(nav.querySelectorAll('.alignleft.actions, .tablenav-end-group'))
					const bounds = nav.getBoundingClientRect()
					const controls = Array.from(nav.children, child => child.getBoundingClientRect())
						.filter(rect => 0 < rect.width)
					return {
						groupOverflow: Math.max(...groups.map(group => group.scrollWidth - group.clientWidth)),
						pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
						overflow: Math.max(...controls.map(rect => Math.max(bounds.left - rect.left, rect.right - bounds.right))),
						wrapped: controls.some(rect => rect.top >= controls[0].bottom)
					}
				})
				const type = await label.evaluate(element => {
					const control = element.closest('.snippet-type-container')
					if (!control) {
						throw new Error('Missing snippet type control')
					}
					const box = control.getBoundingClientRect()
					const text = element.getBoundingClientRect()
					return {
						clipped: element.scrollWidth > element.clientWidth,
						offset: Math.abs((text.top + text.bottom - box.top - box.bottom) / 2)
					}
				})

				expect(fit.groupOverflow, `Controls exceed their group at ${width}px`).toBeLessThanOrEqual(ROUNDING_TOLERANCE)
				expect(fit.pageOverflow, `Page overflow at ${width}px`).toBeLessThanOrEqual(0)
				expect(fit.overflow, `Toolbar overflow at ${width}px`).toBeLessThanOrEqual(ROUNDING_TOLERANCE)
				expect(type.clipped, `Type label clipped at ${width}px`).toBe(false)
				expect(type.offset, `Type label offset at ${width}px`).toBeLessThanOrEqual(ROUNDING_TOLERANCE)
				if (1400 >= width || 1600 === width) {
					expect(fit.wrapped, `Toolbar wrapping at ${width}px`).toBe(1400 >= width)
				}
			}
		})
	}
})
