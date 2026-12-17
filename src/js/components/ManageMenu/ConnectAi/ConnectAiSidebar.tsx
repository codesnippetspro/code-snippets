import { Modal, Spinner } from '@wordpress/components'
import { __, sprintf } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useId } from 'react'
import { AskYourAi } from './AskYourAi'
import { ConnectedOverview } from './ConnectedOverview'
import { LastErrorCard } from './LastErrorCard'
import { PromptCards } from './PromptCards'
import { ExternalLink, SetupSteps } from './SetupSteps'
import { useOpenInApp } from './useOpenInApp'
import type { AiBridgeState } from '../../../types/AiBridge'
import type { ConnectAiController } from './useConnectAi'

export type ConnectAiTone = 'alert' | 'progress' | 'success'

export const getTone = (state: AiBridgeState): ConnectAiTone => {
	switch (state) {
		case 'connected':
			return 'success'
		case 'not_connected':
			return 'progress'
		default:
			return 'alert'
	}
}

export const getAssetUrl = (file: string): string =>
	`${window.CODE_SNIPPETS?.urls.plugin ?? ''}/assets/yolo/${file}`

const PILL_LABELS: Record<ConnectAiTone, string> = {
	alert: __('Not connected', 'code-snippets'),
	progress: __('Setup in progress', 'code-snippets'),
	success: __('Connected', 'code-snippets')
}

// Until YOLO saves snippets through Code Snippets (1.0.1), the AI can read snippets but not change them.
const getConnectedText = (agentLabel: string, canChangeSnippets: boolean): string => {
	if (canChangeSnippets) {
		return agentLabel
			// translators: %s: AI app name, such as Claude.
			? sprintf(__('%s can manage your snippets, settings and content.', 'code-snippets'), agentLabel)
			: __('Your AI can manage your snippets, settings and content.', 'code-snippets')
	}

	return agentLabel
		// translators: %s: AI app name, such as Claude.
		? sprintf(__('%s can read your snippets and manage your settings and content.', 'code-snippets'), agentLabel)
		: __('Your AI can read your snippets and manage your settings and content.', 'code-snippets')
}

const Banner: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const { state, data } = controller
	const tone = getTone(state)

	const getText = (): [string, string] => {
		switch (state) {
			case 'connected':
				return [
					__('Connected', 'code-snippets'),
					getConnectedText(data?.agentLabel ?? '', data?.yoloChangesSnippets ?? false)
				]
			case 'not_connected':
				return [
					__('Almost there', 'code-snippets'),
					__('YOLO is active. Connect your AI to finish.', 'code-snippets')
				]
			case 'needs_update':
				return [
					__('Update YOLO to connect your AI', 'code-snippets'),
					__('YOLO is active, but this version is older than 1.0, so Code Snippets can’t see your AI connection or its changes.', 'code-snippets')
				]
			case 'inactive':
				return [
					__('Your AI isn’t connected yet', 'code-snippets'),
					__('YOLO is installed but switched off. Activate it, then connect Claude, Cursor or ChatGPT. It takes about a minute.', 'code-snippets')
				]
			default:
				return [
					__('Your AI isn’t connected yet', 'code-snippets'),
					__('Install YOLO and connect Claude, Cursor or ChatGPT to start managing this site with your AI. It takes about a minute.', 'code-snippets')
				]
		}
	}

	const [title, text] = getText()

	return (
		<div className={classnames('cs-connect-ai-banner', `cs-connect-ai-banner--${tone}`)} role="status">
			<p className="cs-connect-ai-banner__title">{title}</p>
			<p className="cs-connect-ai-banner__text">{text}</p>
		</div>
	)
}

export interface ConnectAiSidebarProps {
	controller: ConnectAiController
	onClose: VoidFunction
}

/**
 * The "Connect your AI" sidebar: what YOLO is, how far setup has got, and what to ask first.
 */
export const ConnectAiSidebar: React.FC<ConnectAiSidebarProps> = ({ controller, onClose }) => {
	const headingId = useId()
	const descriptionId = useId()
	const { state, data, isLoading, errorMessage } = controller
	const tone = getTone(state)
	const openIn = useOpenInApp(data?.connectedApp ?? '', data?.agentLabel ?? '')

	return (
		<Modal
			className="cs-connect-ai-sidebar"
			overlayClassName="cs-connect-ai-overlay"
			onRequestClose={onClose}
			__experimentalHideHeader
			aria={{ labelledby: headingId, describedby: descriptionId }}
		>
			<div className="cs-connect-ai">
				<div className="cs-connect-ai__top">
					<img className="cs-connect-ai__logo" src={getAssetUrl('yolo-rocks-logo.webp')} alt={__('YOLO', 'code-snippets')} width="150" height="32" />

					<span className={classnames('cs-connect-ai-pill', `cs-connect-ai-pill--${tone}`)}>
						<span className="cs-connect-ai-pill__dot" aria-hidden="true" />
						{PILL_LABELS[tone]}
					</span>

					<button type="button" className="cs-connect-ai__close" onClick={onClose} aria-label={__('Close', 'code-snippets')}>
						<span className="dashicons dashicons-no-alt" aria-hidden="true" />
					</button>
				</div>

				<div className="cs-connect-ai__hero">
					<div>
						<p className="cs-connect-ai-eyebrow cs-connect-ai-eyebrow--plain">{__('From the makers of Code Snippets', 'code-snippets')}</p>
						<h2 id={headingId} className="cs-connect-ai__headline">
							{data?.yoloChangesSnippets
								? __('Fully control your snippets, your site and more with YOLO', 'code-snippets')
								: __('Fully control your site and more with YOLO', 'code-snippets')}
						</h2>
						<p id={descriptionId} className="cs-connect-ai__description">
							{__('A free plugin from the Code Snippets team that connects your AI to this site. Every change is logged, and most can be undone with one click.', 'code-snippets')}
						</p>
					</div>
					<img className="cs-connect-ai__robot" src={getAssetUrl('yolo-robot-point.webp')} alt="" width="96" height="91" />
				</div>

				<Banner controller={controller} />

				{data?.yoloError &&
					<div className="cs-connect-ai-inline-notice cs-connect-ai-inline-notice--error" role="alert">
						<p>
							{sprintf(
								// translators: %s: error message from YOLO.
								__('YOLO couldn’t be read just now: %s', 'code-snippets'),
								data.yoloError
							)}
						</p>
					</div>}

				{isLoading && !data &&
					<p className="cs-connect-ai-loading">
						<Spinner />
						<span className="screen-reader-text">{__('Loading…', 'code-snippets')}</span>
					</p>}

				{!data && errorMessage &&
					<div className="cs-connect-ai-inline-notice cs-connect-ai-inline-notice--error" role="alert">
						<p>{errorMessage}</p>
					</div>}

				{/* Once connected, what to ask comes first, opened straight in the AI app; during setup, the steps do. */}
				{data && 'connected' === state
					? <>
						{data.lastCrash &&
							<LastErrorCard
								crash={data.lastCrash}
								siteUrl={data.siteUrl}
								openIn={openIn}
								canChangeSnippets={data.yoloChangesSnippets}
								onDismiss={controller.dismissLastCrash}
							/>}
						<AskYourAi siteUrl={data.siteUrl} openIn={openIn} />
						<PromptCards siteUrl={data.siteUrl} openIn={openIn} />
						<ConnectedOverview controller={controller} />
					</>
					: <>
						{data && <SetupSteps controller={controller} />}
						<PromptCards siteUrl={data?.siteUrl ?? window.location.origin} />
					</>}

				<footer className="cs-connect-ai__footer">
					<span>{__('A product of Code Snippets', 'code-snippets')}</span>
					<ExternalLink className="cs-connect-ai-link" url={data?.urls.homepage ?? 'https://yolo.rocks/'}>
						{__('Docs and extensions', 'code-snippets')}
					</ExternalLink>
				</footer>
			</div>
		</Modal>
	)
}
