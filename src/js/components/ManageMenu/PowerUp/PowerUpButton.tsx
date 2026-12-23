import { __ } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useEffect, useState } from 'react'
import { WithRestAPIContext } from '../../../hooks/useRestAPI'
import { usePowerUpAPI } from '../../../hooks/usePowerUpAPI'
import { useTranslationPreview } from '../../../hooks/useTranslationPreview'
import { fetchQueryParam, updateQueryParams } from '../../../utils/urls'
import { useConnectAi } from '../ConnectAi/useConnectAi'
import { PowerUpMarks } from './PowerUpMarks'
import { PowerUpPanel } from './PowerUpPanel'
import type { AiBridgeState } from '../../../types/AiBridge'
import type { PowerUpItem, PowerUpScreenData } from '../../../types/PowerUp'

/** Query parameter that opens the panel on one item, such as `?cs_power_up=translatewp`. */
const DEEP_LINK_PARAM = 'cs_power_up'

const AI_STATUS_LABELS: Record<AiBridgeState, string> = {
	not_installed: __('Not installed', 'code-snippets'),
	inactive: __('Installed, not connected', 'code-snippets'),
	needs_update: __('Installed, not connected', 'code-snippets'),
	not_connected: __('Installed, not connected', 'code-snippets'),
	connected: __('Connected', 'code-snippets')
}

const getFirstId = (items: PowerUpItem[]): string =>
	items.length ? items[0].id : ''

/**
 * The item a deep link names, once, taking the parameter out of the address so a reload does not open the panel again.
 */
const takeDeepLink = (items: PowerUpItem[]): string | undefined => {
	const id = fetchQueryParam(DEEP_LINK_PARAM)

	if (undefined === id) {
		return undefined
	}

	updateQueryParams({ [DEEP_LINK_PARAM]: undefined })
	return items.some(item => item.id === id) ? id : undefined
}

/**
 * The toolbar button that opens the Power up panel. A dot marks the panel until this user has seen every item in it.
 */
const PowerUpTrigger: React.FC = () => {
	const { setLanguage } = useTranslationPreview()
	const { markSeen, setAnimated } = usePowerUpAPI()
	const [screenData, setScreenData] = useState<PowerUpScreenData>(() =>
		window.CODE_SNIPPETS_MANAGE?.powerUp ?? { label: '', items: [], unseen: false, animated: true })
	const [deepLinkedId] = useState(() => takeDeepLink(screenData.items))
	const [isOpen, setIsOpen] = useState(undefined !== deepLinkedId)
	const [openId, setOpenId] = useState(() => deepLinkedId ?? getFirstId(screenData.items))

	const hasAiItem = screenData.items.some(item => 'ai' === item.id)
	const aiController = useConnectAi(isOpen && hasAiItem)

	// The AI item's status follows the connection as the panel re-reads it.
	const items = screenData.items.map(item => 'ai' === item.id
		? {
			...item,
			status: {
				label: AI_STATUS_LABELS[aiController.state],
				state: aiController.state,
				ready: 'connected' === aiController.state
			}
		}
		: item)

	const noteSeen = () => {
		if (screenData.unseen) {
			setScreenData(current => ({ ...current, unseen: false }))
			markSeen().catch(() => undefined)
		}
	}

	// A deep link opens the panel as the page loads, which counts as seeing it.
	useEffect(() => {
		if (deepLinkedId) {
			noteSeen()
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only on the first render, when a deep link opens the panel.
	}, [])

	const open = () => {
		noteSeen()
		setOpenId(getFirstId(screenData.items))
		setIsOpen(true)
	}

	// Applied at once, and undone if it cannot be saved.
	const changeAnimated = (animated: boolean) => {
		setScreenData(current => ({ ...current, animated }))
		setAnimated(animated).catch(() => setScreenData(current => ({ ...current, animated: !animated })))
	}

	const label = screenData.label || __('Power up', 'code-snippets')

	return (
		<>
			<button
				type="button"
				className={classnames('cs-power-up-trigger', { 'cs-power-up-trigger--still': !screenData.animated })}
				aria-label={label}
				aria-haspopup="dialog"
				aria-expanded={isOpen}
				onClick={open}
			>
				<span className="cs-power-up-trigger__label">{label}</span>
				{screenData.unseen && <span className="cs-power-up-trigger__dot" aria-hidden="true" />}
				<PowerUpMarks items={items} isTrigger />
			</button>

			{isOpen &&
				<PowerUpPanel
					items={items}
					openId={openId}
					aiController={aiController}
					animated={screenData.animated}
					onAnimatedChange={changeAnimated}
					onOpenItem={id => {
						if ('translatewp' !== id) {
							setLanguage('en')
						}
						setOpenId(id)
					}}
					onItemsChange={received =>
						setScreenData(current => ({ ...received, unseen: current.unseen, animated: current.animated }))}
					onClose={() => {
						setLanguage('en')
						setIsOpen(false)
					}}
				/>}
		</>
	)
}

/**
 * The button, with the REST API context it needs, since the toolbar sits outside each screen's own context.
 */
export const PowerUpButton: React.FC = () =>
	<WithRestAPIContext>
		<PowerUpTrigger />
	</WithRestAPIContext>

/**
 * Whether the panel has anything to show the current user, so the button is shown.
 */
export const canPowerUp = (): boolean =>
	!!window.CODE_SNIPPETS_MANAGE?.powerUp?.items.length
