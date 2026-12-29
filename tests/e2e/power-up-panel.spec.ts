import { expect, test } from '@playwright/test'
import { URLS } from './helpers/constants'
import { wpCli } from './helpers/wpCli'
import type { Page } from '@playwright/test'

const ENABLE_MU_PLUGIN = 'wp-content/mu-plugins/code-snippets-e2e-show-power-up.php'

const trigger = (page: Page) =>
	page.getByRole('button', { name: 'Power up', exact: true })

const panel = (page: Page) =>
	page.getByRole('dialog', { name: 'Power-ups' })

const PRO_TITLE = 'Do more with snippets'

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
	test('opens on the Pro demos with the other items stacked in registry order', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()

		await expect(panel(page)).toBeVisible()
		await expect(page.getByRole('button', { name: 'Power up', exact: true, includeHidden: true }))
			.toHaveAttribute('aria-expanded', 'true')

		const expanded = panel(page).locator('h3 > button[aria-expanded="true"]')
		await expect(expanded).toHaveCount(1)
		await expect(expanded).toContainText(PRO_TITLE)

		const collapsed = panel(page).locator('h3 > button[aria-expanded="false"]')
		await expect(collapsed).toHaveText([/^Connect your AI/, /^TranslateWP/])
	})

	test('opens a collapsed item, keeps the stack in registry order and focuses the new heading', async ({ page }) => {
		await page.goto(URLS.SNIPPETS_ADMIN)
		await trigger(page).click()

		await itemButton(page, 'TranslateWP').click()

		const expanded = panel(page).locator('h3 > button[aria-expanded="true"]')
		await expect(expanded).toContainText('TranslateWP')
		await expect(expanded).toBeFocused()
		await expect(panel(page).getByRole('region', { name: /^TranslateWP/ })).toContainText('Translate this page')
		await expect(panel(page).locator('h3 > button[aria-expanded="false"]')).toHaveText([new RegExp(`^${PRO_TITLE}`), /^Connect your AI/])

		await itemButton(page, PRO_TITLE).click()
		await expect(panel(page).getByRole('link', { name: /Upgrade to Pro/ })).toHaveAttribute('href', /utm_medium=power-up/)
		await expect(panel(page).locator('h3 > button[aria-expanded="false"]')).toHaveText([/^Connect your AI/, /^TranslateWP/])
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
		const expanded = panel(page).locator('h3 > button[aria-expanded="true"]')

		await itemButton(page, PRO_TITLE).click()
		await expect(expanded).toContainText('Connect your AI')

		await itemButton(page, 'TranslateWP').click()
		await itemButton(page, 'TranslateWP').click()
		await expect(expanded).toContainText('Connect your AI')
	})

	test('tries each Pro feature in its own tab without leaving the panel', async ({ page }) => {
		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=pro`)
		const pro = panel(page).getByRole('region', { name: new RegExp(`^${PRO_TITLE}`) })
		const tabs = pro.getByRole('tablist', { name: 'Pro features' }).getByRole('tab')
		const demo = pro.getByRole('tabpanel')

		await expect(tabs).toHaveText(['AI Agent', 'CSS', 'JavaScript', 'Conditions', 'Blueprints'])
		await expect(tabs.first()).toHaveAttribute('aria-selected', 'true')
		await expect(pro.getByText('Demo snippet only. Nothing changes on your site.')).toBeVisible()

		await demo.getByRole('button', { name: 'Ask the AI Agent' }).click()
		await expect(demo.getByText('Dismissible welcome banner')).toBeVisible()
		await expect(demo.getByRole('listitem')).toHaveCount(2)
		await expect(demo.getByRole('link', { name: 'See the full AI Agent demo' }))
			.toHaveAttribute('href', /page=snippets&subpage=ai-agent$/)
		await demo.getByRole('button', { name: 'Start again' }).click()
		await expect(demo.getByRole('button', { name: 'Ask the AI Agent' })).toBeVisible()

		await tabs.first().focus()
		await page.keyboard.press('rtl' === await page.evaluate(() => document.dir) ? 'ArrowLeft' : 'ArrowRight')
		await expect(tabs.nth(1)).toBeFocused()
		await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true')
		const sample = demo.locator('.cs-pro-demo__sample--after')
		await expect(sample).toHaveCSS('border-radius', '0px')
		await demo.getByRole('button', { name: 'Try a CSS snippet' }).click()
		await expect(sample).not.toHaveCSS('border-radius', '0px')
		await demo.getByRole('button', { name: 'Square' }).click()
		await expect(sample).toHaveCSS('border-radius', '0px')

		await tabs.nth(2).click()
		await demo.getByRole('button', { name: 'Copy code' }).click()
		await expect(demo.getByRole('status')).toHaveText('Nothing happened. Run the snippet first.')
		await demo.getByRole('button', { name: 'Try a JavaScript snippet' }).click()
		await demo.getByRole('button', { name: 'Copy code' }).click()
		await expect(demo.getByRole('button', { name: 'Copied!' })).toBeVisible()

		await tabs.nth(3).click()
		await expect(demo.getByRole('status')).toHaveText('No condition yet, so every visitor sees the banner.')
		await demo.getByRole('button', { name: 'Try a condition' }).click()
		await expect(demo.getByRole('status')).toHaveText('This visitor sees the banner.')
		await demo.getByRole('switch', { name: 'Logged in' }).click()
		await expect(demo.getByRole('status')).toHaveText('The banner is hidden for this visitor.')

		await tabs.nth(4).click()
		await expect(tabs.nth(4)).toBeInViewport()
		await demo.getByRole('button', { name: 'Generate from the blueprint' }).click()
		await demo.getByRole('textbox', { name: 'Message' }).fill('It\'s on')
		await demo.getByRole('radio', { name: 'Orange' }).click()
		await expect(demo.locator('code')).toContainText("esc_html( 'It\\'s on' )")
		await expect(demo.locator('code')).toContainText("'#d46f4d'")
		await expect(demo.getByRole('link', { name: 'See the full Blueprints demo' }))
			.toHaveAttribute('href', /page=snippets&subpage=blueprints$/)
	})

	test('shows the existing user offer, the upgrade button and the other Pro features', async ({ page }) => {
		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=pro`)
		const pro = panel(page).getByRole('region', { name: new RegExp(`^${PRO_TITLE}`) })

		await expect(pro.getByText('25% off for existing users')).toBeVisible()
		await expect(pro.getByText('Renews annually at the regular price.')).toBeVisible()
		await expect(pro.getByRole('link', { name: /Upgrade to Pro/ }))
			.toHaveAttribute('href', /^https:\/\/codesnippets\.pro\/upgrade-offer\/\?/)
		const more = /^\+5 more in Pro Cloud Library, Backup & Sync, Unified Snippets, Bundles and Revision History/
		await expect(pro.getByRole('link', { name: more }))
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
		const heading = page.getByRole('heading', { level: 1, includeHidden: true })
			.filter({ hasText: /local|fragmentos|extraits|lokalen/i })

		await expect(panel(page).getByRole('link', { name: /Learn more about TranslateWP/ }))
			.toHaveAttribute('href', 'https://translatewp.ai/')
		await expect(page.getByText(description, { exact: true })).toBeVisible()
		await language.selectOption('es')
		await translate.click()
		await expect(panel(page).getByText('Año actual', { exact: true })).toBeVisible()
		await expect(heading).toHaveText('Mis fragmentos locales')
		await expect(page.getByText('Todos los tipos', { exact: true })).toBeVisible()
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
		await expect(heading).toHaveText('My Local Snippets')
		await expect(page.getByText(description, { exact: true })).toBeVisible()

		await language.selectOption('de')
		await translate.click()
		await expect(page.getByText('Adminleiste ausblenden', { exact: true })).toBeVisible()
		await itemButton(page, 'Code Snippets Pro').click()
		await expect(heading).toHaveText('My Local Snippets')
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
		await expect(itemButton(page, PRO_TITLE).locator('.cs-power-up-heading__dot--ready')).toHaveCount(0)
	})

	test('opens on the item a deep link names', async ({ page }) => {
		await page.goto(`${URLS.SNIPPETS_ADMIN}&cs_power_up=translatewp`)

		await expect(panel(page)).toBeVisible()
		await expect(panel(page).locator('h3 > button[aria-expanded="true"]')).toContainText('TranslateWP')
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
