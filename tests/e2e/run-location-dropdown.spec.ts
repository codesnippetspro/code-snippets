import { expect, test } from '@playwright/test'
import { SELECTORS, SNIPPET_LOCATIONS, TIMEOUTS, URLS } from './helpers/constants'

// The sidebar clips its contents, so the location menu is rendered outside of
// it. These checks fail if the menu ends up back inside the sidebar box.
const LAST_PHP_LOCATION = SNIPPET_LOCATIONS.SINGLE_USE

test.describe('Run location dropdown', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(URLS.ADD_SNIPPET_ADMIN)
		await page.waitForSelector('.CodeMirror')
	})

	test('opens the menu outside of the clipped sidebar', async ({ page }) => {
		await page.locator(SELECTORS.LOCATION_SELECT).click()

		const listbox = page.getByRole('listbox').first()
		await expect(listbox).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

		const insideSidebar = await listbox.evaluate((element, sidebar) => null !== element.closest(sidebar), SELECTORS.SIDEBAR)
		expect(insideSidebar).toBe(false)

		const lastOption = listbox.getByRole('option').last()
		const hitText = await lastOption.evaluate(element => {
			const { x, y, width, height } = element.getBoundingClientRect()

			return document.elementFromPoint(x + width / 2, y + height / 2)?.textContent
		})

		expect(hitText ?? '').toContain(LAST_PHP_LOCATION)
	})

	test('selects the last location from the keyboard', async ({ page }) => {
		await page.getByRole('combobox', { name: 'Location' }).focus()
		await page.keyboard.press('ArrowDown')

		const listbox = page.getByRole('listbox').first()
		await expect(listbox).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

		await page.keyboard.press('End')
		await page.keyboard.press('Enter')

		await expect(listbox).not.toBeVisible()
		await expect(page.locator(SELECTORS.LOCATION_SELECT)).toContainText(LAST_PHP_LOCATION)
	})
})
