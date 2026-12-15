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
	{ id: 'claude-web', name: __('Claude (web)', 'code-snippets'), isWeb: true, getUrl: link('https://claude.ai/new?q=') },
	{ id: 'claude-desktop', name: __('Claude desktop app', 'code-snippets'), isWeb: false, getUrl: link('claude://claude.ai/new?q=') },
	{ id: 'claude-cowork', name: __('Claude Cowork', 'code-snippets'), isWeb: false, getUrl: link('claude://cowork/new?q=') },
	{ id: 'claude-code', name: __('Claude Code', 'code-snippets'), isWeb: false, getUrl: link('claude://code/new?q=') },
	{ id: 'codex', name: __('ChatGPT desktop app (Codex)', 'code-snippets'), isWeb: false, getUrl: link('codex://new?prompt=') },
	{ id: 'cursor', name: __('Cursor', 'code-snippets'), isWeb: false, getUrl: link('cursor://anysphere.cursor-deeplink/prompt?text=') }
]

/**
 * The app to offer first for an AI client connected through YOLO, from the name the client gave itself.
 * Web versions are offered where they exist, as they work without anything installed.
 *
 * @returns The app's ID; null for a known app with no link that leaves the prompt unsent (ChatGPT, whose AI is not the
 * one in the Codex app); undefined for an app not recognised.
 */
export const findConnectedApp = (label: string): OpenInAppId | null | undefined => {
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
