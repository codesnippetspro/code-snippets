import { __ } from '@wordpress/i18n'
import React from 'react'
import { ChatGptLogo } from '../../common/icons/ChatGptLogo'
import { ClaudeLogo } from '../../common/icons/ClaudeLogo'
import { CursorLogo } from '../../common/icons/CursorLogo'
import type { ReactNode } from 'react'

/** The app's ID, the same as YOLO's own, so YOLO's setup link for it can be found. */
export type AiAppId = 'claude' | 'claude-code' | 'cursor' | 'codex' | 'chatgpt'

export interface AiApp {
	id: AiAppId
	name: string
	logo: ReactNode

	/**
	 * How the app connects: by pasting the MCP address and signing in, or with a key YOLO's own setup hands to the app.
	 */
	method: 'address' | 'yolo-setup'
	steps: string[]
}

/**
 * The apps offered in the sidebar, with the steps YOLO's own setup gives for each (YOLO 1.0), in words that can be
 * translated. Apps that connect with a key are sent to YOLO's own setup for that app.
 */
export const getAiApps = (): AiApp[] => [
	{
		id: 'claude',
		name: __('Claude', 'code-snippets'),
		logo: <ClaudeLogo width="24" height="24" />,
		method: 'address',
		steps: [
			__('In Claude, click + by where you type, then Manage plugins › Add › Add custom connector.', 'code-snippets'),
			__('Name it, paste the address below, then click Add.', 'code-snippets'),
			__('Click Connect if Claude asks. This site opens: choose Allow.', 'code-snippets')
		]
	},
	{
		id: 'claude-code',
		name: __('Claude Code', 'code-snippets'),
		logo: <ClaudeLogo width="24" height="24" />,
		method: 'yolo-setup',
		steps: [
			__('Claude Code connects with a key that YOLO creates for it.', 'code-snippets'),
			__('Open YOLO’s setup for Claude Code, then follow its steps to add the site to Claude Code.', 'code-snippets')
		]
	},
	{
		id: 'cursor',
		name: __('Cursor', 'code-snippets'),
		logo: <CursorLogo width="24" height="24" />,
		method: 'yolo-setup',
		steps: [
			__('Cursor connects with a key that YOLO creates for it.', 'code-snippets'),
			__('Open YOLO’s setup for Cursor, then click Add to Cursor and confirm in Cursor.', 'code-snippets')
		]
	},
	{
		id: 'codex',
		name: __('Codex', 'code-snippets'),
		logo: <ChatGptLogo width="24" height="24" />,
		method: 'yolo-setup',
		steps: [
			__('Codex connects with a key that YOLO creates for it.', 'code-snippets'),
			__('Open YOLO’s setup for Codex, then follow its steps to add the site to Codex.', 'code-snippets')
		]
	},
	{
		id: 'chatgpt',
		name: __('ChatGPT', 'code-snippets'),
		logo: <ChatGptLogo width="24" height="24" />,
		method: 'address',
		steps: [
			__('In ChatGPT, open Plugins, click +, then Add custom MCP server.', 'code-snippets'),
			__('Paste the address below and choose OAuth.', 'code-snippets'),
			__('ChatGPT opens this site: choose Allow.', 'code-snippets')
		]
	}
]
