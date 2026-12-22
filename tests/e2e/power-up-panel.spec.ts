import { expect, test } from '@playwright/test'
import { URLS } from './helpers/constants'
import { wpCli } from './helpers/wpCli'
import type { Page } from '@playwright/test'

const ENABLE_MU_PLUGIN = 'wp-content/mu-plugins/code-snippets-e2e-show-power-up.php'

const trigger = (page: Page) =>
	page.getByRole('button', { name: 'Power up', exact: true })

const panel = (page: Page) =>
	page.getByRole('dialog', { name: 'Power up this site' })

const itemButton = (page: Page, title: string) =>
	panel(page).getByRole('button', { name: new RegExp(`^${title}`) })

const forgetPanelState = () =>
	wpCli([
		'eval',
		"foreach ( get_users( [ 'fields' => 'ID' ] ) as $id ) { " +
		"delete_user_option( (int) $id, 'code_snippets_power_up_seen' ); " +
		"delete_user_option( (int) $id, 'code_snippets_power_up_still' ); }"
	])

const animationSaved = (page: Page) =>
	page.waitForResponse(response =>
		decodeURIComponent(response.url()).includes('/power-up/animation') && 'POST' === response.request().method())

test.describe.configure({ mode: 'serial' })

// The panel is hidden by default in the Pro edition, so these tests show it whichever edition runs them.
test.beforeAll(async () => {
	await wpCli([
		'eval',
		`
			$path = ABSPATH . ${JSON.stringify(ENABLE_MU_PLUGIN)};
			wp_mkdir_p( dirname( $path ) );
			file_put_contents(
				$path,
				"<?php\\n" .
				"add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );\\n" .
				"add_filter( 'code_snippets/power_up/enabled', '__return_true' );\\n"
			);
		`
	])
	await forgetPanelState()
})

test.afterAll(async () => {
	await wpCli(['eval', `@unlink( ABSPATH . ${JSON.stringify(ENABLE_MU_PLUGIN)} );`])
	await forgetPanelState()
})

test.describe('Power up panel', () => {
	test('opens on Connect your AI with the other items stacked in registry order', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()

		await expect(panel(page)).toBeVisible()
		await expect(page.getByRole('button', { name: 'Power up', exact: true, includeHidden: true }))
			.toHaveAttribute('aria-expanded', 'true')

		const expanded = panel(page).locator('button[aria-expanded="true"]')
		await expect(expanded).toHaveCount(1)
		await expect(expanded).toContainText('Connect your AI')

		const collapsed = panel(page).locator('button[aria-expanded="false"]')
		await expect(collapsed).toHaveText([/^Code Snippets Pro/, /^TranslateWP/])
	})

	test('opens a collapsed item, keeps the stack in registry order and focuses the new heading', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()

		await itemButton(page, 'TranslateWP').click()

		const expanded = panel(page).locator('button[aria-expanded="true"]')
		await expect(expanded).toContainText('TranslateWP')
		await expect(expanded).toBeFocused()
		await expect(panel(page).getByRole('region', { name: /^TranslateWP/ })).toContainText('Translate this page')
		await expect(panel(page).locator('button[aria-expanded="false"]')).toHaveText([/^Connect your AI/, /^Code Snippets Pro/])

		await itemButton(page, 'Code Snippets Pro').click()
		await expect(panel(page).getByRole('link', { name: /Upgrade to Pro/ })).toHaveAttribute('href', /utm_medium=power-up/)
		await expect(panel(page).locator('button[aria-expanded="false"]')).toHaveText([/^Connect your AI/, /^TranslateWP/])
	})

	test('turns the button animation off and on, and remembers it', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()
		const animate = panel(page).getByRole('switch', { name: 'Button animation' })

		await expect(animate).toBeChecked()
		const turnedOff = animationSaved(page)
		await animate.click()
		await expect(animate).not.toBeChecked()
		await expect(page.locator('.cs-power-up-trigger')).toHaveClass(/cs-power-up-trigger--still/)
		await turnedOff

		await page.reload()
		await expect(page.locator('.cs-power-up-trigger')).toHaveClass(/cs-power-up-trigger--still/)
		await trigger(page).click()
		const turnedOn = animationSaved(page)
		await panel(page).getByRole('switch', { name: 'Button animation' }).click()
		await expect(page.locator('.cs-power-up-trigger')).not.toHaveClass(/cs-power-up-trigger--still/)
		await turnedOn
	})

	test('collapsing the open item opens the next, or the one above for the last item', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()
		const expanded = panel(page).locator('button[aria-expanded="true"]')

		await itemButton(page, 'Connect your AI').click()
		await expect(expanded).toContainText('Code Snippets Pro')

		await itemButton(page, 'TranslateWP').click()
		await itemButton(page, 'TranslateWP').click()
		await expect(expanded).toContainText('Code Snippets Pro')
	})

	test('links the Pro grid to existing plugin screens without sidebar demos', async ({ page }) => {
		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=pro`)
		const grid = panel(page).getByRole('navigation', { name: 'Pro features' })
		await expect(grid.locator(':scope > *')).toHaveCount(9)
		await expect.poll(() => grid.evaluate(element => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(3)
		const destinations = [
			['Cloud Library', 'subpage=cloud-library'],
			['Backup & Sync', 'subpage=cloud-library'],
			['Unified Snippets', 'subpage=unified-snippets'],
			['AI Agent', 'subpage=ai-agent'],
			['Blueprints', 'subpage=blueprints'],
			['Conditions', 'type=cond'],
			['All snippet types', 'type=css']
		]
		for (const [name, query] of destinations) {
			await expect(grid.getByRole('link', { name, exact: true })).toHaveAttribute('href', new RegExp(`page=snippets&${query}$`))
		}
		await expect(grid.getByRole('link', { name: /Bundles/ })).toHaveAttribute('href', 'https://codesnippets.pro/doc/cloud-bundles/')
		await expect(grid.getByRole('link', { name: /Revision History/ }))
			.toHaveAttribute('href', 'https://codesnippets.pro/doc/snippet-revisions/')
		await expect(panel(page).getByRole('region', { name: /^Code Snippets Pro/ }).getByRole('switch')).toHaveCount(0)
		await expect(panel(page).getByText(/Local demo only|Plan and licence details|Learn more about Code Snippets Pro/)).toHaveCount(0)
		await grid.getByRole('link', { name: 'Cloud Library' }).click()
		await expect(page).toHaveURL(/subpage=cloud-library/)
		await expect(panel(page)).toHaveCount(0)
	})

	test('shows the existing user offer and both external links', async ({ page }) => {
		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=pro`)
		const pro = panel(page).getByRole('region', { name: /^Code Snippets Pro/ })
		const offer = pro.getByText('25% off for existing users')
		await expect(offer).toBeVisible()
		const offerBox = pro.locator('.cs-pro__offer')
		await expect.poll(() => offerBox.evaluate(box => box.clientWidth)).toBe(await pro.evaluate(region => region.clientWidth))
		await expect(pro.getByText('Renews annually at the regular price.')).toBeVisible()
		await expect(pro.getByRole('link', { name: /Upgrade to Pro/ }))
			.toHaveAttribute('href', /^https:\/\/codesnippets\.pro\/upgrade-offer\/\?/)
		await expect(pro.getByRole('link', { name: /Learn more/ }))
			.toHaveAttribute('href', /^https:\/\/codesnippets\.pro\/\?/)
	})

	test('previews local translations and restores the original snippets', async ({ page }) => {
		const description = 'Turns off the WordPress admin bar for everyone except administrators.'
		await page.route(url => (url.searchParams.get('rest_route') ?? url.pathname).endsWith('/code-snippets/v1/snippets'),
			route => route.fulfill({ json: [
				{ id: 1, name: 'Disable admin bar', desc: description, tags: ['sample'] },
				{ id: 2, name: 'Custom snippet', desc: 'Custom description' }
			] }))

		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=translatewp`)
		const language = panel(page).getByRole('combobox', { name: 'Translate to' })
		const translate = panel(page).getByRole('button', { name: 'Translate this page' })
		const restore = panel(page).getByRole('button', { name: 'Switch back to English' })
		const heading = page.getByRole('heading', { level: 1, includeHidden: true }).filter({ hasText: /Local|Fragmentos|Extraits|Lokale/ })

		await expect(panel(page).getByRole('link', { name: /Learn more about TranslateWP/ }))
			.toHaveAttribute('href', 'https://translatewp.ai/')
		await expect(page.getByText(description, { exact: true })).toBeVisible()
		await language.selectOption('es')
		await translate.click()
		await expect(panel(page).getByText('Año actual', { exact: true })).toBeVisible()
		await expect(heading).toHaveText('Fragmentos locales')
		await expect(page.getByRole('combobox', { name: 'Filter snippets by type' }).locator('..')).toContainText('Todos los tipos')
		await expect(page.getByText('Ocultar la barra de administración', { exact: true })).toBeVisible()
		await expect(page.getByText('Oculta la barra de WordPress para todos excepto los administradores.')).toBeVisible()
		await expect(page.getByText('Custom description')).toBeVisible()

		await language.selectOption('fr')
		await translate.click()
		await expect(page.getByText('Masquer la barre d’administration', { exact: true })).toBeVisible()
		await language.selectOption('en')
		await restore.click()
		await expect(language).toHaveValue('en')
		await expect(panel(page).getByRole('button', { name: 'English selected' })).toBeDisabled()
		await expect(heading).toHaveText('Local Snippets')
		await expect(page.getByText(description, { exact: true })).toBeVisible()

		await language.selectOption('de')
		await translate.click()
		await expect(page.getByText('Adminleiste ausblenden', { exact: true })).toBeVisible()
		await itemButton(page, 'Code Snippets Pro').click()
		await expect(heading).toHaveText('Local Snippets')
		await itemButton(page, 'TranslateWP').click()
		await translate.click()
		await expect(restore).toBeVisible()
		await page.keyboard.press('Escape')
		await expect(page.getByText('Disable admin bar', { exact: true })).toBeVisible()
		await expect(page.getByText(description, { exact: true })).toBeVisible()
	})

	test('closes with Escape, the close button or a click outside it, returning focus to the trigger', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)

		await trigger(page).click()
		await page.keyboard.press('Escape')
		await expect(panel(page)).toHaveCount(0)
		await expect(trigger(page)).toBeFocused()

		await trigger(page).click()
		await panel(page).getByRole('button', { name: 'Close', exact: true }).click()
		await expect(panel(page)).toHaveCount(0)
		await expect(trigger(page)).toBeFocused()

		await trigger(page).click()
		await page.mouse.click(300, 500)
		await expect(panel(page)).toHaveCount(0)
	})

	test('runs the full height of the screen over the plugin header', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()

		const header = await page.locator('.code-snippets-toolbar-upper').boundingBox()
		const frame = await panel(page).boundingBox()
		const viewport = page.viewportSize()

		// Allows for sub-pixel rounding between the boxes.
		expect(frame?.y ?? Infinity).toBeLessThanOrEqual((header?.y ?? 0) + 1)
		expect((frame?.y ?? 0) + (frame?.height ?? 0)).toBeGreaterThanOrEqual((viewport?.height ?? 0) - 1)
	})

	test('dots each item orange until it is set up', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()

		await expect(panel(page).locator('.cs-power-up-heading__dot')).toHaveCount(3)
		await expect(itemButton(page, 'Code Snippets Pro').locator('.cs-power-up-heading__dot--ready')).toHaveCount(0)
	})

	test('opens on the item a deep link names', async ({ page }) => {
		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=translatewp`)

		await expect(panel(page)).toBeVisible()
		await expect(panel(page).locator('button[aria-expanded="true"]')).toContainText('TranslateWP')
		await expect(page).not.toHaveURL(/cs_power_up=/)
	})

	test('marks the trigger until the panel has been opened', async ({ page }) => {
		await forgetPanelState()
		const dot = page.locator('.cs-power-up-trigger__dot')

		await page.goto(URLS.SNIPPETS_ADMIN)
		await expect(dot).toHaveCount(1)

		const seen = page.waitForResponse(response => /power-up(?:%2F|\/)seen/.test(response.url()))
		await trigger(page).click()
		await seen
		await expect(dot).toHaveCount(0)

		await page.reload()
		await expect(trigger(page)).toBeVisible()
		await expect(dot).toHaveCount(0)
	})
})
