import { __, sprintf } from '@wordpress/i18n'
import React, { useEffect, useId, useState } from 'react'
import type { ReactNode } from 'react'

const COPIED_TIMEOUT = 2000

interface PromptCard {
	id: 'snippets' | 'settings' | 'content' | 'extensions'
	title: string
	prompt: string
	art: ReactNode
}

const SnippetsArt: React.FC = () =>
	<div className="cs-connect-ai-art__card">
		<div className="cs-connect-ai-art__row"><span className="cs-connect-ai-art__toggle is-on" />XML-RPC</div>
		<div className="cs-connect-ai-art__row"><span className="cs-connect-ai-art__toggle is-on" />{__('GA tag', 'code-snippets')}</div>
		<div className="cs-connect-ai-art__row">
			<span className="cs-connect-ai-art__toggle" />{__('Scroll', 'code-snippets')}
			<span className="cs-connect-ai-art__tag cs-connect-ai-art__tag--warning">{__('Unused', 'code-snippets')}</span>
		</div>
	</div>

const SettingsArt: React.FC = () =>
	<div className="cs-connect-ai-art__card">
		<div className="cs-connect-ai-art__row cs-connect-ai-art__row--split">{__('Timezone', 'code-snippets')}<span>{__('London', 'code-snippets')}</span></div>
		<div className="cs-connect-ai-art__row cs-connect-ai-art__row--split">{__('Comments', 'code-snippets')}<span className="cs-connect-ai-art__toggle" /></div>
		<span className="cs-connect-ai-art__tag cs-connect-ai-art__tag--success">{__('Saved', 'code-snippets')}</span>
	</div>

const ContentArt: React.FC = () =>
	<div className="cs-connect-ai-art__card">
		<div className="cs-connect-ai-art__row">{__('Contact', 'code-snippets')}</div>
		<span className="cs-connect-ai-art__line" />
		<span className="cs-connect-ai-art__line cs-connect-ai-art__line--short" />
		<span className="cs-connect-ai-art__tag cs-connect-ai-art__tag--info">{__('+ Main menu', 'code-snippets')}</span>
	</div>

const ExtensionsArt: React.FC = () =>
	<div className="cs-connect-ai-art__stack">
		<span className="cs-connect-ai-art__pill cs-connect-ai-art__pill--old">{__('Booking plugin', 'code-snippets')}</span>
		<span className="cs-connect-ai-art__pill cs-connect-ai-art__pill--new">✦ {__('YOLO extension', 'code-snippets')}</span>
	</div>

const getPromptCards = (): PromptCard[] => [
	{
		id: 'snippets',
		title: __('Audit your snippets', 'code-snippets'),
		prompt: __('Explain what my active snippets do and flag any that look unused.', 'code-snippets'),
		art: <SnippetsArt />
	},
	{
		id: 'settings',
		title: __('Change site settings', 'code-snippets'),
		prompt: __('Set the timezone to London and turn off comments on new posts.', 'code-snippets'),
		art: <SettingsArt />
	},
	{
		id: 'content',
		title: __('Build pages and content', 'code-snippets'),
		prompt: __('Create a Contact page and add it to the main menu.', 'code-snippets'),
		art: <ContentArt />
	},
	{
		id: 'extensions',
		title: __('Swap plugins for extensions', 'code-snippets'),
		prompt: __('Find a YOLO extension that can replace my booking plugin, and switch it over.', 'code-snippets'),
		art: <ExtensionsArt />
	}
]

/**
 * The prompt as copied: it names this site, since an AI app may be connected to more than one.
 */
const getPromptForSite = (prompt: string, siteUrl: string): string => {
	const host = siteUrl ? new URL(siteUrl).host : ''

	return host
		// translators: 1: site address, such as example.com, 2: request for the AI.
		? sprintf(__('On %1$s: %2$s', 'code-snippets'), host, prompt)
		: prompt
}

const PromptCardItem: React.FC<{ card: PromptCard, siteUrl: string }> = ({ card, siteUrl }) => {
	const titleId = useId()
	const [status, setStatus] = useState<'idle' | 'copied' | 'failed'>('idle')

	useEffect(() => {
		if ('idle' === status) {
			return undefined
		}

		const timer = window.setTimeout(() => setStatus('idle'), COPIED_TIMEOUT)
		return () => window.clearTimeout(timer)
	}, [status])

	const copy = () => {
		const clipboard = window.navigator.clipboard as Clipboard | undefined

		if (!clipboard) {
			setStatus('failed')
			return
		}

		clipboard.writeText(getPromptForSite(card.prompt, siteUrl))
			.then(() => setStatus('copied'))
			.catch(() => setStatus('failed'))
	}

	return (
		<li className={`cs-connect-ai-prompt cs-connect-ai-prompt--${card.id}`} aria-labelledby={titleId}>
			<div className="cs-connect-ai-prompt__art" aria-hidden="true">{card.art}</div>

			<div className="cs-connect-ai-prompt__body">
				<h4 id={titleId} className="cs-connect-ai-prompt__title">{card.title}</h4>
				<p className="cs-connect-ai-prompt__text">“{card.prompt}”</p>
				<button type="button" className="cs-connect-ai-prompt__copy" onClick={copy}>
					{'copied' === status ? __('Copied', 'code-snippets') : __('Copy prompt', 'code-snippets')}
					<span aria-hidden="true">{'copied' === status ? ' ✓' : ' →'}</span>
					<span className="screen-reader-text"> {card.title}</span>
				</button>
				<span className="screen-reader-text" role="status">
					{'copied' === status && __('Prompt copied to the clipboard.', 'code-snippets')}
					{'failed' === status && __('The prompt could not be copied. Select the text and copy it instead.', 'code-snippets')}
				</span>
			</div>
		</li>
	)
}

/**
 * Example requests to paste into an AI app: snippets, settings, content and extensions.
 */
export const PromptCards: React.FC<{ siteUrl: string }> = ({ siteUrl }) => {
	const headingId = useId()

	return (
		<section className="cs-connect-ai-section" aria-labelledby={headingId}>
			<h3 id={headingId} className="cs-connect-ai-section__heading">{__('Try asking your AI', 'code-snippets')}</h3>

			<ul className="cs-connect-ai-prompts">
				{getPromptCards().map(card => <PromptCardItem key={card.id} card={card} siteUrl={siteUrl} />)}
			</ul>
		</section>
	)
}
