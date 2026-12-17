import { __ } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useState } from 'react'
import { WithRestAPIContext } from '../../../hooks/useRestAPI'
import { ChatGptLogo } from '../../common/icons/ChatGptLogo'
import { ClaudeLogo } from '../../common/icons/ClaudeLogo'
import { CursorLogo } from '../../common/icons/CursorLogo'
import { ConnectAiSidebar, getTone } from './ConnectAiSidebar'
import { useConnectAi } from './useConnectAi'
import type { ConnectAiTone } from './ConnectAiSidebar'

const BUTTON_LABELS: Record<ConnectAiTone, string> = {
	alert: __('Connect your AI', 'code-snippets'),
	progress: __('Finish AI setup', 'code-snippets'),
	success: __('AI connected', 'code-snippets')
}

/**
 * The toolbar button that opens the "Connect your AI" sidebar. A coloured dot shows how far setup has got.
 */
const ConnectAiTrigger: React.FC = () => {
	const [isOpen, setIsOpen] = useState(false)
	const controller = useConnectAi(isOpen)
	const tone = getTone(controller.state)

	return (
		<>
			<button
				type="button"
				className={classnames('cs-connect-ai-trigger', `cs-connect-ai-trigger--${tone}`)}
				aria-label={BUTTON_LABELS[tone]}
				aria-haspopup="dialog"
				aria-expanded={isOpen}
				onClick={() => setIsOpen(true)}
			>
				<span className="cs-connect-ai-trigger__label">{BUTTON_LABELS[tone]}</span>
				<span className="cs-connect-ai-trigger__dot" aria-hidden="true" />
				<span className="cs-connect-ai-trigger__logos" aria-hidden="true">
					<span className="cs-connect-ai-trigger__logo"><ClaudeLogo /></span>
					<span className="cs-connect-ai-trigger__logo"><CursorLogo /></span>
					<span className="cs-connect-ai-trigger__logo"><ChatGptLogo /></span>
				</span>
			</button>

			{isOpen && <ConnectAiSidebar controller={controller} onClose={() => setIsOpen(false)} />}
		</>
	)
}

/**
 * The button, with the REST API context it needs, since the toolbar sits outside each screen's own context.
 */
export const ConnectAiButton: React.FC = () =>
	<WithRestAPIContext>
		<ConnectAiTrigger />
	</WithRestAPIContext>

/**
 * Whether the current user may connect an AI app to this site, so the button is shown.
 */
export const canConnectAi = (): boolean =>
	!!window.CODE_SNIPPETS_MANAGE?.aiBridge
