import { Button, Modal } from '@wordpress/components'
import { __, sprintf } from '@wordpress/i18n'
import React from 'react'
import type { AiBridgeScreenData } from '../../../types/AiBridge'

export interface InstallConsentDialogProps {
	urls: AiBridgeScreenData['urls'] | undefined
	onConfirm: VoidFunction
	onCancel: VoidFunction
}

/**
 * Everything a person should know before YOLO is installed, shown before anything is downloaded.
 */
export const InstallConsentDialog: React.FC<InstallConsentDialogProps> = ({ urls, onConfirm, onCancel }) =>
	<Modal
		title={__('Install the YOLO plugin?', 'code-snippets')}
		onRequestClose={onCancel}
		closeButtonLabel={__('Close dialog', 'code-snippets')}
		className="cs-connect-ai-consent"
	>
		<p>
			{sprintf(
				// translators: %s: website YOLO is downloaded from, such as yolo-plugin.cloud.
				__('This will download the free YOLO plugin from %s, then install and activate it on this site.', 'code-snippets'),
				urls?.downloadHost ?? 'yolo-plugin.cloud'
			)}
		</p>

		<ul className="cs-connect-ai-consent__facts">
			<li>
				<strong>{__('What YOLO is.', 'code-snippets')}</strong>{' '}
				{__('A separate plugin from the Code Snippets team. It connects an AI app you choose, such as Claude, Cursor or ChatGPT, to this site so it can work with your snippets and manage your settings and content.', 'code-snippets')}
			</li>
			<li>
				<strong>{__('Where it comes from.', 'code-snippets')}</strong>{' '}
				{__('YOLO is not in the WordPress.org plugin directory. It is downloaded from YOLO’s own servers, and its updates come from there too. Before installing, Code Snippets checks the download against YOLO’s signed release.', 'code-snippets')}
			</li>
			<li>
				<strong>{__('What it can do.', 'code-snippets')}</strong>{' '}
				{__('Your AI can’t do anything on this site until you connect it and approve it. After that, it can make the changes you ask for. Every change is logged, and most can be undone.', 'code-snippets')}
			</li>
			<li>
				<strong>{__('What it costs.', 'code-snippets')}</strong>{' '}
				{__('The plugin is free. YOLO Cloud is an optional service, and you do not need it.', 'code-snippets')}
			</li>
			<li>
				<strong>{__('How to remove it.', 'code-snippets')}</strong>{' '}
				{__('You can deactivate or delete YOLO at any time from the Plugins screen.', 'code-snippets')}
			</li>
		</ul>

		{urls?.homepage &&
			<p>
				<a href={urls.homepage} target="_blank" rel="noopener noreferrer">
					{__('Read more about YOLO', 'code-snippets')}
					<span className="screen-reader-text">{__('(opens in a new tab)', 'code-snippets')}</span>
				</a>
			</p>}

		<div className="cs-connect-ai-consent__actions">
			<Button variant="tertiary" onClick={onCancel}>
				{__('Cancel', 'code-snippets')}
			</Button>
			<Button variant="primary" onClick={onConfirm}>
				{__('Install and activate YOLO', 'code-snippets')}
			</Button>
		</div>
	</Modal>
