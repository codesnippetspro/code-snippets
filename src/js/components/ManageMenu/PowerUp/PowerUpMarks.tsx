import classnames from 'classnames'
import React from 'react'
import { ChatGptLogo } from '../../common/icons/ChatGptLogo'
import { ClaudeLogo } from '../../common/icons/ClaudeLogo'
import { YoloLogo } from '../../common/icons/YoloLogo'
import type { PowerUpItem } from '../../../types/PowerUp'
import type { ReactElement } from 'react'

const pluginAsset = (file: string): string =>
	`${window.CODE_SNIPPETS?.urls.plugin ?? ''}/assets/${file}`

interface Mark {
	key: string
	element: ReactElement

	/** Whether the mark is a square image that fills its circle, rather than a symbol drawn inside it. */
	fills?: boolean
}

/**
 * An item's marks. The "Connect your AI" item shows the AI apps it connects, with YOLO, which connects them, second.
 * The trigger shows only those.
 */
const getMarks = (item: PowerUpItem, isTrigger: boolean): Mark[] => {
	if (isTrigger && 'ai' !== item.id) {
		return []
	}

	switch (item.id) {
		case 'ai':
			return [
				{ key: 'claude', element: <ClaudeLogo width="16" height="16" /> },
				{ key: 'yolo', element: <YoloLogo width="16" height="16" /> },
				{ key: 'chatgpt', element: <ChatGptLogo width="16" height="16" /> }
			]

		case 'pro':
			return [{ key: 'pro', element: <img src={pluginAsset('icon.svg')} alt="" /> }]

		case 'translatewp':
			return [{ key: 'translatewp', element: <img src={pluginAsset('translatewp/icon.png')} alt="" />, fills: true }]

		default:
			return item.iconUrl ? [{ key: item.id, element: <img src={item.iconUrl} alt="" />, fills: true }] : []
	}
}

export interface PowerUpMarksProps {
	items: PowerUpItem[]

	/** Whether the marks are on the toolbar trigger, rather than an item's heading. */
	isTrigger?: boolean
}

/**
 * Overlapping round marks of one or more items, the first on top.
 */
export const PowerUpMarks: React.FC<PowerUpMarksProps> = ({ items, isTrigger = false }) => {
	const marks = items.flatMap(item => getMarks(item, isTrigger))

	return marks.length
		? <span className="cs-power-up-marks" aria-hidden="true">
			{marks.map(({ key, element, fills }, index) =>
				<span
					key={key}
					className={classnames('cs-power-up-mark', { 'cs-power-up-mark--fill': fills })}
					style={{ zIndex: marks.length - index }}
				>
					{element}
				</span>
			)}
		</span>
		: null
}
