import { expect, test } from '@playwright/test'
import { SnippetsTestHelper } from './helpers/SnippetsTestHelper'
import { URLS } from './helpers/constants'
import { wpCli } from './helpers/wpCli'
import type { Page } from '@playwright/test'

const editUrl = (id: number) => `/wp-admin/admin.php?page=edit-snippet&id=${id}`

const readSettings = async (id: number): Promise<Record<string, boolean>> =>
	<Record<string, boolean>> JSON.parse(await wpCli([
		'eval',
		`echo wp_json_encode( \\Code_Snippets\\get_snippet( ${id} )->get_settings() );`
	]))

const openShortcodePopup = async (page: Page) => {
	await page.getByRole('button', { name: 'See options' }).click()
	const popup = page.getByRole('dialog', { name: 'Embed Snippet with Shortcode' })
	await expect(popup).toBeVisible()
	return popup
}

test.describe('Snippet display settings on the edit screen', () => {
	let snippetId: number

	test.beforeEach(async () => {
		snippetId = await SnippetsTestHelper.createSnippetViaCli({
			name: SnippetsTestHelper.makeUniqueSnippetName('Display settings'),
			active: true,
			type: 'html'
		})
	})

	test.afterEach(async () => {
		await wpCli(['eval', `\\Code_Snippets\\delete_snippet( ${snippetId} );`])
	})

	test('the public setting is one sidebar row and the content settings are in the shortcode popup', async ({ page }) => {
		await page.goto(editUrl(snippetId))

		const sidebar = page.locator('.snippet-editor-sidebar')
		await expect(sidebar.getByRole('checkbox', { name: 'Show this code publicly' })).toBeVisible()
		await expect(sidebar.getByRole('checkbox', { name: 'Evaluate PHP code' })).toHaveCount(0)
		await expect(sidebar.getByText('Display', { exact: true })).toHaveCount(0)

		const popup = await openShortcodePopup(page)
		const labels = await popup.getByRole('checkbox').evaluateAll(boxes =>
			boxes.map(box => box.closest('.components-checkbox-control')?.querySelector('label')?.textContent?.trim()))

		expect(labels).toEqual(['Evaluate PHP code', 'Add paragraphs and formatting', 'Evaluate additional shortcode tags'])
	})

	test('the content settings are saved with the snippet and do not change the shortcode', async ({ page }) => {
		await page.goto(editUrl(snippetId))

		const popup = await openShortcodePopup(page)
		const shortcode = popup.locator('.shortcode-tag')
		const before = await shortcode.textContent()

		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await popup.getByRole('checkbox', { name: 'Evaluate additional shortcode tags' }).check()

		await expect(shortcode).toHaveText(before ?? '')
		expect(before).not.toMatch(/\b(?:php|shortcodes)\b/)

		await popup.getByRole('button', { name: 'Close Popup' }).click()
		await page.locator('.snippet-editor-sidebar').getByRole('checkbox', { name: 'Show this code publicly' }).check()
		await page.getByRole('button', { name: /^Save Snippet$/ }).click()

		await expect.poll(() => readSettings(snippetId)).toEqual({
			public_source: true,
			run_php: true,
			process_shortcodes: true
		})
	})

	test('the popup offers Save Snippet only while a snippet setting differs from the saved snippet', async ({ page }) => {
		await page.goto(editUrl(snippetId))

		let popup = await openShortcodePopup(page)
		const saveButton = () => popup.getByRole('button', { name: 'Save Snippet' })

		await popup.getByRole('checkbox', { name: 'Add paragraphs and formatting' }).uncheck()
		await expect(saveButton()).toHaveCount(0)

		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await expect(saveButton()).toBeVisible()

		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).uncheck()
		await expect(saveButton()).toHaveCount(0)

		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await saveButton().click()
		await expect(saveButton()).toHaveCount(0)
		await expect.poll(async () => (await readSettings(snippetId)).run_php).toBe(true)

		await page.reload()
		popup = await openShortcodePopup(page)
		await expect(popup.getByRole('checkbox', { name: 'Evaluate PHP code' })).toBeChecked()
		await expect(saveButton()).toHaveCount(0)
	})

	test('keyboard focus stays in the popup after saving from it', async ({ page }) => {
		await page.goto(editUrl(snippetId))

		const popup = await openShortcodePopup(page)
		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await popup.getByRole('button', { name: 'Save Snippet' }).focus()
		await page.keyboard.press('Enter')

		await expect(popup.getByRole('button', { name: 'Save Snippet' })).toHaveCount(0)
		await expect(popup.getByRole('button', { name: 'Close Popup' })).toBeFocused()

		await page.keyboard.press('Escape')
		await expect(popup).toHaveCount(0)
	})

	test('a failed save from the popup is shown inside it', async ({ page }) => {
		await page.goto(editUrl(snippetId))
		await page.route(
			url => new RegExp(`code-snippets/v1/snippets/${snippetId}\\b`).test(decodeURIComponent(url.href)),
			async route => 'GET' === route.request().method()
				? route.continue()
				: route.fulfill({ status: 500, json: { code: 'rest_cannot_update', message: 'Not saved' } })
		)

		const popup = await openShortcodePopup(page)
		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await popup.getByRole('button', { name: 'Save Snippet' }).click()

		await expect(popup.getByRole('alert')).toBeVisible()
		await expect(popup.getByRole('button', { name: 'Save Snippet' })).toBeVisible()
	})

	test('the incomplete snippet warning keeps focus after a save from the popup', async ({ page }) => {
		await page.goto(editUrl(snippetId))
		await page.getByRole('textbox', { name: 'Snippet Name' }).fill('')

		const popup = await openShortcodePopup(page)
		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await popup.getByRole('button', { name: 'Save Snippet' }).click()

		const warning = page.getByRole('dialog', { name: 'Snippet incomplete' })
		await expect(warning).toBeVisible()
		await page.keyboard.press('Escape')
		await expect(warning).toHaveCount(0)
	})
})

test.describe('Hint for PHP in a content snippet', () => {
	const hint = (page: Page) => page.locator('.snippet-content-php-hint')

	const setCode = (page: Page, code: string) =>
		page.evaluate(value => {
			const editor = document.querySelector<HTMLElement & { CodeMirror: { setValue: (text: string) => void } }>('.CodeMirror')
			editor?.CodeMirror.setValue(value)
		}, code)

	const createSnippet = async (type: 'html' | 'php', code: string): Promise<number> => {
		const id = await SnippetsTestHelper.createSnippetViaCli({
			name: SnippetsTestHelper.makeUniqueSnippetName('PHP hint'),
			active: true,
			type
		})

		await wpCli([
			'eval',
			`$s = \\Code_Snippets\\get_snippet( ${id} ); $s->code = ${JSON.stringify(code)}; $s->run_php = false;` +
			' \\Code_Snippets\\save_snippet( $s );'
		])

		return id
	}

	const cleanup = (id: number) => wpCli(['eval', `\\Code_Snippets\\delete_snippet( ${id} );`])

	test('shows while a saved content snippet has PHP that is not evaluated, and follows the code and the setting', async ({ page }) => {
		const id = await createSnippet('html', '<p>Plain</p>')
		await page.goto(editUrl(id))
		await expect(hint(page)).toHaveCount(0)

		await setCode(page, '<p><?php echo 1; ?></p>')
		await expect(hint(page)).toBeVisible()
		await expect(hint(page)).toContainText('Evaluate PHP code')
		await expect(hint(page)).toContainText('Turn it on in Shortcode: See options.')

		const popup = await openShortcodePopup(page)
		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).check()
		await expect(hint(page)).toHaveCount(0)

		await popup.getByRole('checkbox', { name: 'Evaluate PHP code' }).uncheck()
		await expect(hint(page)).toHaveCount(1)

		await cleanup(id)
	})

	test('is announced politely and leaves out the way to See options on a locked snippet', async ({ page }) => {
		const id = await createSnippet('html', '<p><?php echo 1; ?></p>')
		await wpCli(['eval', `\\Code_Snippets\\set_snippet_locked( ${id}, true );`])

		await page.goto(editUrl(id))
		await expect(hint(page)).toHaveAttribute('role', 'status')
		await expect(hint(page)).toContainText('Evaluate PHP code')
		await expect(hint(page)).not.toContainText('See options')

		await cleanup(id)
	})

	test('does not show for other snippet types', async ({ page }) => {
		const id = await createSnippet('php', 'echo 1;')
		await page.goto(editUrl(id))
		await setCode(page, '<?php echo 1; ?>')
		await expect(hint(page)).toHaveCount(0)

		await cleanup(id)
	})

	test('does not show before the first save, which turns the setting on from the code', async ({ page }) => {
		const helper = new SnippetsTestHelper(page)
		const name = SnippetsTestHelper.makeUniqueSnippetName('New content with PHP')

		await page.goto(URLS.ADD_SNIPPET_ADMIN)
		await helper.fillSnippetForm({ name, code: '<p><?php echo 1; ?></p>', type: 'HTML' })
		await expect(hint(page)).toHaveCount(0)

		await helper.saveSnippet()
		await expect(page).toHaveURL(/[?&]id=\d+/)
		await expect(hint(page)).toHaveCount(0)

		const id = Number(new URL(page.url()).searchParams.get('id'))
		expect((await readSettings(id)).run_php).toBe(true)

		await cleanup(id)
	})
})

