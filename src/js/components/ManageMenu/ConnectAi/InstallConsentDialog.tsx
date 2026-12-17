import { Button, Modal } from '@wordpress/components'
import { __ } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useState } from 'react'
import type { ReactNode } from 'react'
import type { AiBridgeScreenData } from '../../../types/AiBridge'

type IconName = 'server' | 'shield' | 'site' | 'package' | 'sparkle' | 'plug' | 'check' | 'log' | 'tag'

const ICON_PATHS: Record<IconName, ReactNode> = {
	server: <>
		<rect x="3.5" y="4" width="17" height="7" rx="2" />
		<rect x="3.5" y="13" width="17" height="7" rx="2" />
		<path d="M7 7.5h.01M7 16.5h.01M11 7.5h6M11 16.5h6" />
	</>,
	shield: <>
		<path d="M12 3l7.5 2.8v5.4c0 4.6-3.1 8-7.5 9.8-4.4-1.8-7.5-5.2-7.5-9.8V5.8z" />
		<path d="M8.6 12l2.4 2.4 4.5-4.7" />
	</>,
	site: <>
		<rect x="3" y="4.5" width="18" height="15" rx="2.5" />
		<path d="M3 9h18M6 6.8h.01M8.5 6.8h.01M7 13h6M7 16h4" />
	</>,
	package: <path d="M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9" />,
	sparkle: <>
		<path d="M11 4l1.9 5.1L18 11l-5.1 1.9L11 18l-1.9-5.1L4 11l5.1-1.9z" />
		<path d="M18.5 16v4M16.5 18h4" />
	</>,
	plug: <path d="M9 3v5M15 3v5M6.5 8h11v3.5a5.5 5.5 0 0 1-11 0zM12 17v4" />,
	check: <path d="M5 12.5l4.5 4.5L19 7.5" />,
	log: <>
		<rect x="5" y="4" width="14" height="17" rx="2.5" />
		<path d="M9 4V3h6v1M8.5 10h7M8.5 13.5h7M8.5 17h4" />
	</>,
	tag: <>
		<path d="M3.5 12.2V4.5a1 1 0 0 1 1-1h7.7l8.3 8.3a1.5 1.5 0 0 1 0 2.1l-6.1 6.1a1.5 1.5 0 0 1-2.1 0z" />
		<path d="M8 8h.01" />
	</>
}

const LineIcon: React.FC<{ name: IconName }> = ({ name }) =>
	<svg
		className="cs-yolo-icon"
		viewBox="0 0 24 24"
		xmlns="http://www.w3.org/2000/svg"
		fill="none"
		stroke="currentColor"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
		focusable="false"
	>
		{ICON_PATHS[name]}
	</svg>

type FlowView = 'install' | 'connect'

/** What travels along the line into a step: the download, the person's approval, or requests and replies. */
type FlowLink = 'package' | 'approve' | 'traffic'

interface FlowStep {
	icon: IconName
	title: string
	text: string
	isFocus?: boolean
	link?: FlowLink
}

const getFlows = (downloadHost: string): Record<FlowView, FlowStep[]> => ({
	install: [
		{
			icon: 'server',
			title: downloadHost,
			text: __('YOLO downloads from its own servers.', 'code-snippets')
		},
		{
			icon: 'shield',
			title: __('Signature check', 'code-snippets'),
			text: __('Code Snippets checks it against YOLO’s signed release.', 'code-snippets'),
			isFocus: true,
			link: 'package'
		},
		{
			icon: 'site',
			title: __('Your site', 'code-snippets'),
			text: __('YOLO is installed and activated.', 'code-snippets'),
			link: 'package'
		}
	],
	connect: [
		{
			icon: 'sparkle',
			title: __('Your AI app', 'code-snippets'),
			text: __('One you choose, such as Claude, Cursor or ChatGPT.', 'code-snippets')
		},
		{
			icon: 'plug',
			title: __('YOLO', 'code-snippets'),
			text: __('Passes on what you ask for, and logs every change.', 'code-snippets'),
			isFocus: true,
			link: 'approve'
		},
		{
			icon: 'site',
			title: __('Your site', 'code-snippets'),
			text: __('Your snippets, settings and content get updated.', 'code-snippets'),
			link: 'traffic'
		}
	]
})

const FlowLinkLine: React.FC<{ kind: FlowLink }> = ({ kind }) =>
	<span className={`cs-yolo-flow__link cs-yolo-flow__link--${kind}`} aria-hidden="true">
		<span className="cs-yolo-flow__line" />
		{'package' === kind
			? <span className="cs-yolo-flow__parcel"><LineIcon name="package" /></span>
			: <>
				<span className="cs-yolo-flow__dot cs-yolo-flow__dot--out" />
				<span className="cs-yolo-flow__dot cs-yolo-flow__dot--back" />
			</>}
	</span>

const FlowDiagram: React.FC<{ steps: FlowStep[] }> = ({ steps }) =>
	<ol className="cs-yolo-flow">
		{steps.map(({ icon, title, text, isFocus, link }) =>
			<li key={title} className={classnames('cs-yolo-flow__step', isFocus && 'cs-yolo-flow__step--focus')}>
				{link && <FlowLinkLine kind={link} />}

				{'approve' === link &&
					<span className="cs-yolo-flow__badge">
						<LineIcon name="check" />
						{__('You approve', 'code-snippets')}
					</span>}

				<span className="cs-yolo-flow__node"><LineIcon name={icon} /></span>
				<span className="cs-yolo-flow__label">
					<strong className="cs-yolo-flow__title">{title}</strong>
					<span className="cs-yolo-flow__text">{text}</span>
				</span>
			</li>)}
	</ol>

interface ConsentFact {
	icon: IconName
	tone: 'orange' | 'blue' | 'purple'
	title: string
	text: string
}

const getFacts = (): ConsentFact[] => [
	{
		icon: 'shield',
		tone: 'orange',
		title: __('No AI access', 'code-snippets'),
		text: __('Your AI can’t do anything here until you connect and approve it.', 'code-snippets')
	},
	{
		icon: 'log',
		tone: 'blue',
		title: __('All logged', 'code-snippets'),
		text: __('Every change is recorded, and most can be undone.', 'code-snippets')
	},
	{
		icon: 'tag',
		tone: 'purple',
		title: __('Free', 'code-snippets'),
		text: __('YOLO Cloud is an optional extra. You do not need it.', 'code-snippets')
	}
]

interface ConsentFooterProps {
	homepage: string | undefined
	onConfirm: VoidFunction
	onCancel: VoidFunction
}

const ConsentFooter: React.FC<ConsentFooterProps> = ({ homepage, onConfirm, onCancel }) =>
	<div className="cs-connect-ai-consent__footer">
		<p className="cs-connect-ai-consent__remove">
			{__('Remove it any time from the Plugins screen.', 'code-snippets')}
			{homepage && <>
				{' '}
				<a href={homepage} target="_blank" rel="noopener noreferrer">
					{__('Read more about YOLO', 'code-snippets')}
					<span className="screen-reader-text">{__('(opens in a new tab)', 'code-snippets')}</span>
				</a>
			</>}
		</p>

		<div className="cs-connect-ai-consent__actions">
			<Button variant="tertiary" onClick={onCancel}>
				{__('Cancel', 'code-snippets')}
			</Button>
			<Button variant="primary" onClick={onConfirm}>
				{__('Install and activate YOLO', 'code-snippets')}
			</Button>
		</div>
	</div>

export interface InstallConsentDialogProps {
	urls: AiBridgeScreenData['urls'] | undefined
	onConfirm: VoidFunction
	onCancel: VoidFunction
}

/**
 * Everything a person should know before YOLO is installed, shown before anything is downloaded: where it comes from
 * and how it is checked, what happens once an AI app is connected, and how to remove it.
 */
export const InstallConsentDialog: React.FC<InstallConsentDialogProps> = ({ urls, onConfirm, onCancel }) => {
	const [view, setView] = useState<FlowView>('install')
	const flows = getFlows(urls?.downloadHost ?? 'yolo-plugin.cloud')

	const views: [FlowView, string][] = [
		['install', __('When you install', 'code-snippets')],
		['connect', __('After you connect', 'code-snippets')]
	]

	return (
		<Modal
			title={__('Install the YOLO plugin?', 'code-snippets')}
			onRequestClose={onCancel}
			closeButtonLabel={__('Close dialog', 'code-snippets')}
			className="cs-connect-ai-consent"
		>
			<div className="cs-connect-ai-consent__body">
				<p className="cs-connect-ai-consent__intro">
					{__('A free, separate plugin from the Code Snippets team. It lets the AI app you choose work on this site.', 'code-snippets')}
				</p>

				<div className="cs-connect-ai-consent__panel">
					<div className="cs-connect-ai-consent__views" role="group" aria-label={__('Choose which step to see', 'code-snippets')}>
						{views.map(([id, label]) =>
							<button
								key={id}
								type="button"
								className="cs-connect-ai-consent__view"
								aria-pressed={view === id}
								onClick={() => setView(id)}
							>
								{label}
							</button>)}
					</div>

					<FlowDiagram steps={flows[view]} />

					<p className="cs-connect-ai-consent__note">
						<strong>{__('YOLO is not in the WordPress.org plugin directory.', 'code-snippets')}</strong>{' '}
						{__('Updates come from YOLO’s servers too.', 'code-snippets')}
					</p>
				</div>

				<ul className="cs-connect-ai-consent__facts">
					{getFacts().map(({ icon, tone, title, text }) =>
						<li key={title} className={`cs-connect-ai-consent__fact cs-connect-ai-consent__fact--${tone}`}>
							<span className="cs-connect-ai-consent__fact-icon"><LineIcon name={icon} /></span>
							<strong className="cs-connect-ai-consent__fact-title">{title}</strong>
							<span className="cs-connect-ai-consent__fact-text">{text}</span>
						</li>)}
				</ul>

				<ConsentFooter homepage={urls?.homepage} onConfirm={onConfirm} onCancel={onCancel} />
			</div>
		</Modal>
	)
}
