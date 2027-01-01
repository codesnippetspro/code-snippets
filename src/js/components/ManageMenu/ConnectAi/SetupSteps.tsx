import { Spinner } from '@wordpress/components'
import { __, sprintf } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useEffect, useId, useRef, useState } from 'react'
import { CheckIcon } from '../../common/icons/CheckIcon'
import { CopyToClipboardButton } from '../../common/CopyToClipboardButton'
import { YoloLogo } from '../../common/icons/YoloLogo'
import { getAiApps } from './apps'
import { useYoloDownload } from './useYoloDownload'
import type { ReactNode } from 'react'
import type { AiBridgeScreenData } from '../../../types/AiBridge'
import type { AiAppId } from './apps'
import type { ConnectAiController } from './useConnectAi'

type StepStatus = 'done' | 'current' | 'upcoming'

/** Position of each step, from the first. */
const STEPS = { plugin: 0, app: 1, firstJob: 2 }

export interface ExternalLinkProps {
	url: string
	className?: string
	onClick?: VoidFunction
	children: ReactNode
}

export const ExternalLink: React.FC<ExternalLinkProps> = ({ url, className, onClick, children }) =>
	<a className={className} href={url} target="_blank" rel="noopener noreferrer" onClick={onClick}>
		{children}
		<span className="screen-reader-text">{__('(opens in a new tab)', 'code-snippets')}</span>
	</a>

interface StepCardProps {
	number: number
	title: string
	status: StepStatus
	children?: ReactNode
}

/**
 * One numbered step. Only the current step is open; the others show their title.
 */
const StepCard: React.FC<StepCardProps> = ({ number, title, status, children }) => {
	const titleId = useId()

	return (
		<li
			className={classnames('cs-connect-ai-step', `cs-connect-ai-step--${status}`)}
			aria-current={'current' === status ? 'step' : undefined}
			aria-labelledby={titleId}
		>
			<div className="cs-connect-ai-step__header">
				<span className="cs-connect-ai-step__marker" aria-hidden="true">
					{'done' === status ? <CheckIcon aria-hidden="true" /> : number}
				</span>
				<h5 id={titleId} className="cs-connect-ai-step__title">
					{title}
					{'done' === status && <span className="screen-reader-text"> {__('(completed)', 'code-snippets')}</span>}
				</h5>
			</div>

			{children && <div className="cs-connect-ai-step__body">{children}</div>}
		</li>
	)
}

const ErrorNotice: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const { errorMessage } = controller

	return errorMessage
		? <div className="cs-connect-ai-inline-notice cs-connect-ai-inline-notice--error" role="alert">
			<p>{errorMessage}</p>
		</div>
		: null
}

/** Safari unpacks a downloaded zip by default, and WordPress installs only a zip. */
const isSafari = (): boolean =>
	/^(?!.*(?:Chrome|Chromium|CriOS|FxiOS|EdgiOS|Android)).*Safari/.test(window.navigator.userAgent)

/**
 * Downloading YOLO, then installing it on WordPress's own upload screen. The browser saves the zip and WordPress installs
 * it: nothing here fetches it.
 */
const InstallPluginBody: React.FC<{ urls: AiBridgeScreenData['urls'] }> = ({ urls }) => {
	const { isStarted, start } = useYoloDownload()
	const actionsRef = useRef<HTMLDivElement>(null)
	const hasClickedDownload = useRef(false)

	// The clicked link is replaced by the next one, which takes over its focus.
	useEffect(() => {
		if (isStarted && hasClickedDownload.current) {
			hasClickedDownload.current = false
			actionsRef.current?.querySelector('a')?.focus()
		}
	}, [isStarted])

	const download = () => {
		hasClickedDownload.current = !isStarted
		start()
	}

	return (
		<>
			<p className="cs-connect-ai-step__text" aria-live="polite">
				{isStarted
					? __('On the next screen, choose the YOLO zip from your Downloads folder and click Install Now. Then come back to this tab.', 'code-snippets')
					: sprintf(
						// translators: %s: website YOLO is downloaded from, such as yolo-plugin.cloud.
						__('YOLO is a free, separate plugin that isn’t in the WordPress.org plugin directory. It and its updates come from %s.', 'code-snippets'),
						urls.downloadHost
					)}
			</p>

			{/* The keys keep these as separate links, so the clicked one still downloads after the other takes its place. */}
			<div ref={actionsRef} className="cs-connect-ai-step__actions">
				{isStarted
					? <ExternalLink key="install" url={urls.upload} className="cs-connect-ai-button cs-connect-ai-button--dark">
						{__('Install YOLO', 'code-snippets')}
					</ExternalLink>
					: <ExternalLink
						key="download"
						url={urls.download}
						className="cs-connect-ai-button cs-connect-ai-button--dark"
						onClick={download}
					>
						{__('Download YOLO', 'code-snippets')}
					</ExternalLink>}

				{isStarted &&
					<ExternalLink key="again" url={urls.download} className="cs-connect-ai-link" onClick={download}>
						{__('Download again', 'code-snippets')}
					</ExternalLink>}
			</div>

			{isStarted && isSafari() &&
				<p className="cs-connect-ai-step__hint">
					{__('If Safari saved a folder instead of a zip, right-click the folder and choose Compress, then use the zip that makes.', 'code-snippets')}
				</p>}
		</>
	)
}

const PluginStepBody: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const { state, data, isWorking, activatePlugin } = controller
	const isInstalled = 'inactive' === state

	if (!data) {
		return null
	}

	if ('needs_update' === state) {
		return (
			<>
				<p className="cs-connect-ai-step__text">
					{data.urls.update
						? __('This version of YOLO is too old for Code Snippets to read. Update YOLO to version 1.0 or later, then come back here.', 'code-snippets')
						: __('This version of YOLO is too old for Code Snippets to read. Ask a site administrator to update YOLO to version 1.0 or later.', 'code-snippets')}
				</p>

				{data.urls.update &&
					<div className="cs-connect-ai-step__actions">
						<a className="cs-connect-ai-button cs-connect-ai-button--dark" href={data.urls.update}>
							{__('Update YOLO', 'code-snippets')}
						</a>
					</div>}
			</>
		)
	}

	if (isInstalled ? !data.canActivate : !data.urls.upload) {
		return (
			<p className="cs-connect-ai-step__text">
				{isInstalled
					? __('YOLO is installed but switched off. Ask a site administrator to activate it.', 'code-snippets')
					: __('Plugins can’t be uploaded from your account on this site. Ask whoever manages the site to install the YOLO plugin.', 'code-snippets')}{' '}
				<ExternalLink url={data.urls.homepage}>{__('Learn about YOLO', 'code-snippets')}</ExternalLink>
			</p>
		)
	}

	if (!isInstalled) {
		return <InstallPluginBody urls={data.urls} />
	}

	return (
		<>
			<p className="cs-connect-ai-step__text">{__('YOLO is installed but switched off.', 'code-snippets')}</p>

			<div className="cs-connect-ai-step__actions">
				<button
					type="button"
					className="cs-connect-ai-button cs-connect-ai-button--dark"
					disabled={isWorking}
					onClick={activatePlugin}
				>
					{isWorking ? __('Activating YOLO…', 'code-snippets') : __('Activate YOLO', 'code-snippets')}
				</button>
				{isWorking && <Spinner />}
			</div>

			<ErrorNotice controller={controller} />
		</>
	)
}

const PickAppBody: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const { data, isChecking, notConnectedYet, checkConnection } = controller
	const apps = getAiApps()
	const [chosen, setChosen] = useState<AiAppId>('claude')
	const app = apps.find(({ id }) => id === chosen) ?? apps[0]
	const groupLabelId = useId()
	const addressId = useId()

	if (!data) {
		return null
	}

	// Without sign-in, an app that pastes the address cannot connect; YOLO's own setup connects it with a key instead.
	const usesAddress = 'address' === app.method && data.signin.available
	const setupUrl = data.setupUrls[app.id] ?? data.urls.setup

	const getHint = (): string => {
		if (0 < data.connections.waiting) {
			return __('Your AI app is set up. Ask it anything about this site, and this step completes once it makes its first call.', 'code-snippets')
		}

		return notConnectedYet
			? sprintf(
				// translators: %s: AI app name, such as Claude.
				__('Not connected yet. Finish the steps in %s, then check again.', 'code-snippets'),
				app.name
			)
			: __('This step also completes by itself once your AI makes its first call.', 'code-snippets')
	}

	return (
		<>
			<div className="cs-connect-ai-apps" role="group" aria-labelledby={groupLabelId}>
				<span id={groupLabelId} className="screen-reader-text">{__('Your AI app', 'code-snippets')}</span>
				{apps.map(({ id, name, logo }) =>
					<button
						key={id}
						type="button"
						className="cs-connect-ai-app"
						aria-pressed={chosen === id}
						onClick={() => setChosen(id)}
					>
						<span className={`cs-connect-ai-app__logo cs-connect-ai-app__logo--${id}`}>{logo}</span>
						<span className="cs-connect-ai-app__name">{name}</span>
					</button>)}

				{data.urls.cloudConnect &&
					<ExternalLink url={data.urls.cloudConnect} className="cs-connect-ai-app cs-connect-ai-app--link">
						<span className="cs-connect-ai-app__logo"><YoloLogo width="24" height="24" /></span>
						<span className="cs-connect-ai-app__name">{__('YOLO AI', 'code-snippets')}</span>
					</ExternalLink>}
			</div>

			{usesAddress || 'address' !== app.method
				? <ol className="cs-connect-ai-app-steps" aria-live="polite">
					{app.steps.map(step => <li key={step}>{step}</li>)}
				</ol>
				: <div className="cs-connect-ai-inline-notice cs-connect-ai-inline-notice--error" aria-live="polite">
					<p>{data.signin.reason || __('An AI app can’t sign in to this site right now.', 'code-snippets')}</p>
					<p>
						{sprintf(
							// translators: %s: AI app name, such as Claude.
							__('Open YOLO’s setup and choose %s to connect it another way.', 'code-snippets'),
							app.name
						)}
						{data.signin.fixUrl && <>
							{' '}
							<a href={data.signin.fixUrl}>{__('Fix sign-in', 'code-snippets')}</a>
						</>}
					</p>
				</div>}

			{usesAddress && data.mcpUrl &&
				<div className="cs-connect-ai-address">
					<label htmlFor={addressId} className="screen-reader-text">
						{__('Address to paste into your AI app', 'code-snippets')}
					</label>
					<input
						id={addressId}
						type="text"
						readOnly
						value={data.mcpUrl}
						className="cs-connect-ai-address__value"
						aria-label={__('Address to paste into your AI app', 'code-snippets')}
						onFocus={event => event.target.select()}
					/>
					<CopyToClipboardButton
						hideIcon
						text={data.mcpUrl}
						className="cs-connect-ai-address__copy"
						aria-label={__('Copy the address', 'code-snippets')}
					>
						{__('Copy', 'code-snippets')}
					</CopyToClipboardButton>
				</div>}

			<div className="cs-connect-ai-step__actions">
				{!usesAddress && setupUrl &&
					<a className="cs-connect-ai-button cs-connect-ai-button--dark" href={setupUrl}>
						{__('Open YOLO setup', 'code-snippets')}
					</a>}

				<button
					type="button"
					className={classnames(
						'cs-connect-ai-button',
						usesAddress ? 'cs-connect-ai-button--dark' : 'cs-connect-ai-button--outline'
					)}
					disabled={isChecking}
					onClick={checkConnection}
				>
					{isChecking ? __('Checking…', 'code-snippets') : __('Check connection', 'code-snippets')}
				</button>
				{isChecking && <Spinner />}
			</div>

			<p className="cs-connect-ai-step__hint" aria-live="polite">
				{getHint()}
			</p>

			<ErrorNotice controller={controller} />
		</>
	)
}

/**
 * The three steps to a connected AI app.
 */
export const SetupSteps: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const headingId = useId()
	const reached = ['not_installed', 'inactive', 'needs_update'].includes(controller.state) ? STEPS.plugin : STEPS.app

	const getStatus = (index: number): StepStatus => {
		if (index < reached) {
			return 'done'
		}

		return index === reached ? 'current' : 'upcoming'
	}

	return (
		<section className="cs-connect-ai-section" aria-labelledby={headingId}>
			<h4 id={headingId} className="cs-connect-ai-section__heading">{__('Connect your AI', 'code-snippets')}</h4>

			<ol className="cs-connect-ai-steps">
				<StepCard
					number={1}
					title={'needs_update' === controller.state ? __('Update YOLO', 'code-snippets') : __('Install and activate YOLO', 'code-snippets')}
					status={getStatus(STEPS.plugin)}
				>
					{'current' === getStatus(STEPS.plugin) && <PluginStepBody controller={controller} />}
				</StepCard>

				<StepCard number={2} title={__('Pick your AI app', 'code-snippets')} status={getStatus(STEPS.app)}>
					{'current' === getStatus(STEPS.app) && <PickAppBody controller={controller} />}
				</StepCard>

				<StepCard number={3} title={__('Give your AI its first job', 'code-snippets')} status={getStatus(STEPS.firstJob)}>
					<p className="cs-connect-ai-step__text">
						{__('Ask in plain English. It can look after your snippets, change settings, build pages and add extensions, and most changes can be undone. Start with a prompt below.', 'code-snippets')}
					</p>
				</StepCard>
			</ol>
		</section>
	)
}
