import { Spinner } from '@wordpress/components'
import { __, sprintf } from '@wordpress/i18n'
import React, { useState } from 'react'
import { ExternalLinkIcon } from '../../common/icons/ExternalLinkIcon'
import { usePowerUpAPI } from '../../../hooks/usePowerUpAPI'
import { type PreviewLanguage, useTranslationPreview } from '../../../hooks/useTranslationPreview'
import { unpackErrorResponse } from '../../../utils/errors'
import { ExternalLink } from '../ConnectAi/SetupSteps'
import type { PowerUpButton, PowerUpScreenData, PowerUpTranslateWpData } from '../../../types/PowerUp'

export interface TranslateWpItemBodyProps {
	state: string
	data: PowerUpTranslateWpData

	/** "Learn more about TranslateWP", or what the Code Snippets cloud puts in its place. */
	button: PowerUpButton | null
	onChange: (received: PowerUpScreenData) => void
}

const getStatusText = (state: string): string => {
	switch (state) {
		case 'active':
			return __('TranslateWP is active on this site.', 'code-snippets')
		case 'installed':
			return __('TranslateWP is installed but switched off.', 'code-snippets')
		default:
			return __('TranslateWP is not installed.', 'code-snippets')
	}
}

const languages: Record<PreviewLanguage, string> = {
	en: __('English', 'code-snippets'),
	es: __('Español (Spanish)', 'code-snippets'),
	fr: __('Français (French)', 'code-snippets'),
	de: __('Deutsch (German)', 'code-snippets')
}

const ExampleSnippet = () => {
	const { language, translate: name } = useTranslationPreview('names')
	const { translate: description } = useTranslationPreview('descriptions')

	return (
		<div className="cs-twp__example" lang={language}>
			<strong>{name(__('Current year', 'code-snippets'))}</strong>
			<p>{description(__('Shortcode for inserting the current year into a post or page.', 'code-snippets'))}</p>
		</div>
	)
}

const TranslationControls = () => {
	const { language, setLanguage, translate } = useTranslationPreview()
	const [target, setTarget] = useState<PreviewLanguage>('es')
	const original = __('All Snippets', 'code-snippets')
	const isEnglish = 'en' === language
	const restore = !isEnglish && ('en' === target || target === language)
	const unchanged = isEnglish && 'en' === target
	const reset = () => {
		setTarget('en')
		setLanguage('en')
	}

	return (
		<div className="cs-twp__card">
			<label>
				{__('Translate to', 'code-snippets')}
				<select value={target} onChange={event => setTarget(event.target.value as PreviewLanguage)}>
					{Object.entries(languages).map(([code, label]) =>
						<option key={code} value={code}>{label}</option>)}
				</select>
			</label>
			{isEnglish && !unchanged &&
				<div className="cs-twp__example">
					{original}
					<span aria-hidden="true">→</span>
					<strong lang={target}>{translate(original, target)}</strong>
				</div>}
			{!isEnglish && <ExampleSnippet />}
			<button type="button" disabled={unchanged} onClick={restore ? reset : () => setLanguage(target)}>
				{unchanged && __('English selected', 'code-snippets')}
				{restore && __('Switch back to English', 'code-snippets')}
				{!unchanged && !restore && __('Translate this page', 'code-snippets')}
			</button>
			{!isEnglish && !restore &&
				<button type="button" className="cs-twp__secondary" onClick={reset}>
					{__('Switch back to English', 'code-snippets')}
				</button>}
		</div>
	)
}

const TranslationPreview = () => {
	const { language } = useTranslationPreview()

	return (
		<>
			<div className="cs-twp__heading">
				<div>
					<span>{__('Language preview', 'code-snippets')}</span>
					<h4>{__('Translate this page', 'code-snippets')}</h4>
				</div>
				<img src={`${window.CODE_SNIPPETS?.urls.plugin ?? ''}/assets/translatewp/preview.svg`} alt="" />
			</div>
			<p role="status">
				{'en' === language
					? __('Try another language for the interface and sample snippets. Custom text and code stay unchanged.', 'code-snippets')
					: sprintf(
						// translators: %s: selected preview language.
						__('Previewing Code Snippets in %s. Your code stays unchanged.', 'code-snippets'),
						languages[language]
					)}
			</p>
			<TranslationControls />
		</>
	)
}

/**
 * TranslateWP's status, the button that sets it up or opens it, and the link to learn more, in one box.
 */
const TranslateWpSetup: React.FC<TranslateWpItemBodyProps> = ({ state, data, button, onChange }) => {
	const { installTranslateWp, activateTranslateWp } = usePowerUpAPI()
	const [isWorking, setIsWorking] = useState(false)
	const [errorMessage, setErrorMessage] = useState<string>()
	const isInstalled = 'not_installed' !== state
	const canAct = isInstalled ? data.canActivate : data.canInstall

	const setUp = () => {
		setIsWorking(true)
		setErrorMessage(undefined)

		const request = isInstalled ? activateTranslateWp : installTranslateWp

		request()
			.then(onChange)
			.catch((error: unknown) => setErrorMessage(unpackErrorResponse(error)))
			.finally(() => setIsWorking(false))
	}

	return (
		<div className="cs-twp__setup">
			<p className="cs-twp__status" role="status">{getStatusText(state)}</p>

			{'active' === state && data.urls.admin &&
				<a className="cs-twp__button" href={data.urls.admin}>
					{__('Open TranslateWP', 'code-snippets')}
				</a>}

			{'active' !== state && canAct &&
				<button type="button" className="cs-twp__button" onClick={setUp} disabled={isWorking}>
					{isInstalled ? __('Activate', 'code-snippets') : __('One click install', 'code-snippets')}
					{isWorking && <Spinner />}
				</button>}

			{button &&
				<ExternalLink className="cs-twp__button cs-twp__secondary" url={button.url}>
					{button.label}
					<ExternalLinkIcon aria-hidden="true" />
				</ExternalLink>}

			{'active' !== state && canAct && !isInstalled &&
				<p className="cs-twp__note">
					{__('Installs and activates the free TranslateWP plugin from WordPress.org.', 'code-snippets')}
				</p>}

			{'active' !== state && !canAct &&
				<p className="cs-twp__note">
					{isInstalled
						? __('An administrator needs to activate TranslateWP on this site.', 'code-snippets')
						: __('An administrator needs to install TranslateWP on this site.', 'code-snippets')}
				</p>}

			{errorMessage &&
				<div className="cs-connect-ai-inline-notice cs-connect-ai-inline-notice--error" role="alert">
					<p>{errorMessage}</p>
				</div>}
		</div>
	)
}

export const TranslateWpItemBody: React.FC<TranslateWpItemBodyProps> = props =>
	<div className="cs-connect-ai cs-twp">
		<TranslationPreview />
		<p className="cs-twp__note">
			{__('This preview runs locally. Nothing is saved or sent for translation.', 'code-snippets')}
		</p>
		<TranslateWpSetup {...props} />
	</div>
