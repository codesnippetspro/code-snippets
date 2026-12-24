import { __ } from '@wordpress/i18n'

export type OpenInAppId =
	| 'claude-web'
	| 'claude-desktop'
	| 'claude-cowork'
	| 'claude-code'
	| 'codex'
	| 'cursor'

export interface OpenInApp {
	id: OpenInAppId

	/** Short name, shown as "Open in <name>", which must fit on one line on the narrowest prompt card. */
	name: string

	/** Whether the link opens a web page, rather than an app installed on the computer. */
	isWeb: boolean

	/** Link that opens the app with the prompt typed in, waiting to be sent. */
	getUrl: (prompt: string) => string
}

const link = (base: string) => (prompt: string): string => `${base}${encodeURIComponent(prompt)}`

/**
 * The apps a prompt can be opened in. None of these links sends the prompt: the user reviews it and sends it.
 * ChatGPT on the web is left out, as its link sends the prompt as soon as the page opens.
 */
export const getOpenInApps = (): OpenInApp[] => [
	{ id: 'claude-web', name: __('Claude.ai', 'code-snippets'), isWeb: true, getUrl: link('https://claude.ai/new?q=') },
	{ id: 'claude-desktop', name: __('Claude app', 'code-snippets'), isWeb: false, getUrl: link('claude://claude.ai/new?q=') },
	{ id: 'claude-cowork', name: __('Cowork', 'code-snippets'), isWeb: false, getUrl: link('claude://cowork/new?q=') },
	{ id: 'claude-code', name: __('Claude Code', 'code-snippets'), isWeb: false, getUrl: link('claude://code/new?q=') },
	{ id: 'codex', name: __('Codex', 'code-snippets'), isWeb: false, getUrl: link('codex://new?prompt=') },
	{ id: 'cursor', name: __('Cursor', 'code-snippets'), isWeb: false, getUrl: link('cursor://anysphere.cursor-deeplink/prompt?text=') }
]

/**
 * YOLO's slugs for the apps connected to the site, and the app each opens prompts in. ChatGPT is null: no ChatGPT link
 * leaves the prompt unsent, and the Codex app's AI is not the one connected.
 */
const YOLO_APPS: Record<string, OpenInAppId | null> = {
	'claude-web': 'claude-web',
	'claude-desktop': 'claude-desktop',
	'claude-code': 'claude-code',
	'codex': 'codex',
	'cursor': 'cursor',
	'chatgpt': null
}

/**
 * The app to offer first for an AI client connected through YOLO: from YOLO's slug for the app, else from the name
 * the connection has. Web versions are offered for a name, as they work without anything installed.
 *
 * @returns The app's ID; null for a known app with no link that leaves the prompt unsent (ChatGPT); undefined for an
 * app not recognised.
 */
export const findConnectedApp = (yoloApp: string, label: string): OpenInAppId | null | undefined => {
	if (yoloApp in YOLO_APPS) {
		return YOLO_APPS[yoloApp]
	}

	const name = label.toLowerCase()

	switch (true) {
		case name.includes('codex'):
			return 'codex'
		case name.includes('chatgpt') || name.includes('openai'):
			return null
		case name.includes('cursor'):
			return 'cursor'
		case name.includes('claude'):
			return 'claude-web'
		default:
			return undefined
	}
}
