import { expect, test } from '@playwright/test'
import { DEFAULT_E2E_SNIPPET_BASE_NAME, SnippetsTestHelper } from './helpers/SnippetsTestHelper'
import { TIMEOUTS } from './helpers/constants'

// The fold arrow is drawn by the CodeMirror fold gutter addon, so there is no
// role or name to query. The gutter classes are the only handle on it.
const FOLD_ARROW = '.CodeMirror-foldgutter .CodeMirror-foldgutter-open'
const FOLDED_ARROW = '.CodeMirror-foldgutter .CodeMirror-foldgutter-folded'
const FOLDED_MARKER = '.CodeMirror-foldmarker'

const SNIPPET_CODE = `function code_snippets_folding_example() {
	$total = 1;

	return $total;
}
`

test.describe('Code editor folding', () => {
	let helper: SnippetsTestHelper

	test.beforeEach(async ({ page }) => {
		helper = new SnippetsTestHelper(page)
		await SnippetsTestHelper.cleanupSnippetsByPrefix(DEFAULT_E2E_SNIPPET_BASE_NAME)
	})

	test('a function collapses from the fold arrow', async ({ page }) => {
		const snippetName = SnippetsTestHelper.makeUniqueSnippetName()

		await helper.createSnippet({ name: snippetName, code: SNIPPET_CODE })
		await helper.openSnippet(snippetName)

		try {
			const arrow = page.locator(FOLD_ARROW).first()
			await expect(arrow).toBeVisible({ timeout: TIMEOUTS.DEFAULT })

			// The arrow belongs on the right of the line numbers.
			const numbers = await page.locator('.CodeMirror-linenumbers').first().boundingBox()
			const arrowBox = await arrow.boundingBox()

			if (!numbers || !arrowBox) {
				throw new Error('The line number gutter or the fold arrow is not laid out')
			}

			// One pixel of tolerance covers sub-pixel rounding in layout.
			expect(arrowBox.x).toBeGreaterThanOrEqual(numbers.x + numbers.width - 1)

			await arrow.click()

			// The folded function shows a marker in its place and the gutter
			// switches to the unfold arrow.
			await expect(page.locator(FOLDED_MARKER)).toBeVisible()
			await expect(page.locator(FOLDED_ARROW).first()).toBeVisible()

			await page.locator(FOLDED_MARKER).click()

			await expect(page.locator(FOLDED_MARKER)).toHaveCount(0)
			await expect(arrow).toBeVisible()
		} finally {
			await helper.cleanupSnippet(snippetName)
		}
	})
})
