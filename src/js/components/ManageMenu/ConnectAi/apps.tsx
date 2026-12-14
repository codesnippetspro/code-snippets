import { __ } from '@wordpress/i18n'
import React from 'react'
import { ChatGptLogo } from '../../common/icons/ChatGptLogo'
import { ClaudeLogo } from '../../common/icons/ClaudeLogo'
import { CursorLogo } from '../../common/icons/CursorLogo'
import type { ReactNode } from 'react'

export type AiAppId = 'claude' | 'cursor' | 'chatgpt'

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
 * The apps offered in the sidebar, with the steps YOLO's own setup gives for each (YOLO 0.99.38).
 */
export const getAiApps = (): AiApp[] => [
	{
		id: 'claude',
		name: __('Claude', 'code-snippets'),
		logo: <ClaudeLogo />,
		method: 'address',
		steps: [
			__('In Claude, click + by where you type, then Manage plugins › Add › Add custom connector.', 'code-snippets'),
			__('Name it, paste the address below, then click Add.', 'code-snippets'),
			__('Click Connect if Claude asks. This site opens: choose Allow.', 'code-snippets')
		]
	},
	{
		id: 'cursor',
		name: __('Cursor', 'code-snippets'),
		logo: <CursorLogo />,
		method: 'yolo-setup',
		steps: [
			__('Cursor connects with a key that YOLO creates for it.', 'code-snippets'),
			__('Open YOLO’s setup, choose Cursor, then click Add to Cursor and confirm in Cursor.', 'code-snippets')
		]
	},
	{
		id: 'chatgpt',
		name: __('ChatGPT', 'code-snippets'),
		logo: <ChatGptLogo />,
		method: 'address',
		steps: [
			__('In ChatGPT, open Plugins, click +, then Add custom MCP server.', 'code-snippets'),
			__('Paste the address below and choose OAuth.', 'code-snippets'),
			__('ChatGPT opens this site: choose Allow.', 'code-snippets')
		]
	}
]
