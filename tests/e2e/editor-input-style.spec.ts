import { devices, expect, test } from '@playwright/test'
import { URLS } from './helpers/constants'

// CodeMirror's textarea input sits off screen, so a tap on it does not open the
// on-screen keyboard. Touch devices get the contenteditable input instead.
test.use({ ...devices['iPhone 13'], defaultBrowserType: 'chromium' })

test.describe('Code editor input style', () => {
	test('the snippet editor is editable on a touch device', async ({ page }) => {
		await page.goto(URLS.ADD_SNIPPET_ADMIN)
		await page.waitForSelector('.snippet-editor .CodeMirror')

		const input = page.locator('.snippet-editor .CodeMirror-code')

		await expect(input).toBeEditable()
		await expect(input).toHaveAttribute('aria-label', 'Snippet code')
	})

	test('the settings preview editor is editable on a touch device', async ({ page }) => {
		await page.goto(`${URLS.SETTINGS_ADMIN}&section=editing`)
		await page.waitForSelector('.CodeMirror')

		await expect(page.getByLabel('Code editor preview')).toBeEditable()
	})
})
