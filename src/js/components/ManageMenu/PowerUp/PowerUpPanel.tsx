import { Modal } from '@wordpress/components'
import { __ } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useId, useRef } from 'react'
import { ConnectAiBody } from '../ConnectAi/ConnectAiBody'
import { PowerUpMarks } from './PowerUpMarks'
import { ProItemBody } from './ProItemBody'
import { TranslateWpItemBody } from './TranslateWpItemBody'
import type { PowerUpItem, PowerUpProData, PowerUpScreenData, PowerUpTranslateWpData } from '../../../types/PowerUp'
import type { ConnectAiController } from '../ConnectAi/useConnectAi'

interface ItemHeaderProps {
	item: PowerUpItem
}

const ItemHeader: React.FC<ItemHeaderProps> = ({ item }) =>
	<>
		<PowerUpMarks items={[item]} />
		<span className="cs-power-up-heading__text">
			<span className="cs-power-up-heading__title">{item.title}</span>
			<span className="cs-power-up-heading__status">
				<span
					className={classnames('cs-power-up-heading__dot', { 'cs-power-up-heading__dot--ready': item.status.ready })}
					aria-hidden="true"
				/>
				{item.status.label}
			</span>
		</span>
	</>

export interface PowerUpPanelProps {
	items: PowerUpItem[]
	openId: string
	aiController: ConnectAiController

	/** Whether the toolbar button is animated. */
	animated: boolean
	onAnimatedChange: (animated: boolean) => void
	onOpenItem: (id: string) => void
	onItemsChange: (received: PowerUpScreenData) => void
	onClose: VoidFunction
}

interface ItemBodyProps {
	item: PowerUpItem
	aiController: ConnectAiController
	onItemsChange: (received: PowerUpScreenData) => void
}

const ItemBody: React.FC<ItemBodyProps> = ({ item, aiController, onItemsChange }) => {
	switch (item.id) {
		case 'ai':
			return <ConnectAiBody controller={aiController} />
		case 'pro':
			return <ProItemBody data={item.data as unknown as PowerUpProData} button={item.button} />
		case 'translatewp':
			return (
				<TranslateWpItemBody
					state={item.status.state}
					data={item.data as unknown as PowerUpTranslateWpData}
					button={item.button}
					onChange={onItemsChange}
				/>
			)
		default:
			// Sanitised on the server with wp_kses_post().
			return <div className="cs-connect-ai" dangerouslySetInnerHTML={{ __html: item.bodyHtml }} />
	}
}

interface AccordionItemProps extends ItemBodyProps {
	isOpen: boolean

	/** Called when the heading is clicked: opens a collapsed item, or collapses the open one into its neighbour. */
	onToggle: VoidFunction
}

/**
 * One item: its heading, and its body, which slides open to fill the panel while the item is open.
 */
const AccordionItem: React.FC<AccordionItemProps> = ({ item, isOpen, onToggle, aiController, onItemsChange }) => {
	const headingId = useId()
	const bodyId = useId()
	const bodyRef = useRef<HTMLDivElement>(null)

	return (
		<>
			<h3 id={headingId} className={classnames('cs-power-up-heading', { 'cs-power-up-heading--open': isOpen })}>
				<button
					type="button"
					className="cs-power-up-heading__button"
					aria-expanded={isOpen}
					aria-controls={bodyId}
					onClick={() => {
						// A body opens at its top.
						bodyRef.current?.scrollTo({ top: 0 })
						onToggle()
					}}
				>
					<ItemHeader item={item} />
					<span
						className={classnames(
							'cs-power-up-heading__indicator',
							'dashicons',
							isOpen ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2'
						)}
						aria-hidden="true"
					/>
				</button>
			</h3>

			<div
				ref={bodyRef}
				id={bodyId}
				className={classnames('cs-power-up__body', `cs-power-up__body--${item.id}`, { 'cs-power-up__body--open': isOpen })}
				role="region"
				aria-labelledby={headingId}
			>
				<ItemBody item={item} aiController={aiController} onItemsChange={onItemsChange} />
			</div>
		</>
	)
}

/**
 * The item that opens when the open item is collapsed: the next one, or the one above it for the last item. One item
 * is always open, so a panel with a single item keeps it open.
 */
const getNeighbourId = (items: PowerUpItem[], index: number): string =>
	items[index + 1 < items.length ? index + 1 : Math.max(index - 1, 0)].id

/**
 * The Power up panel: a vertical accordion with one item open at a time. Opening an item slides the open one shut and
 * the new one open, with every heading kept in registry order.
 */
export const PowerUpPanel: React.FC<PowerUpPanelProps> = ({
	items,
	openId,
	aiController,
	animated,
	onAnimatedChange,
	onOpenItem,
	onItemsChange,
	onClose
}) => {
	const titleId = useId()
	const openItemId = items.some(item => item.id === openId) || !items.length ? openId : items[0].id

	return (
		<Modal
			className="cs-power-up-panel"
			overlayClassName="cs-power-up-overlay"
			onRequestClose={onClose}
			__experimentalHideHeader
			aria={{ labelledby: titleId }}
		>
			<div className="cs-power-up">
				<div className="cs-power-up__header">
					<h2 id={titleId} className="cs-power-up__title">{__('Power up this site', 'code-snippets')}</h2>
					<label className="cs-power-up__animate">
						<input
							type="checkbox"
							role="switch"
							className="switch"
							checked={animated}
							onChange={event => onAnimatedChange(event.target.checked)}
						/>
						{__('Button animation', 'code-snippets')}
					</label>
					<button type="button" className="cs-power-up__close" onClick={onClose} aria-label={__('Close', 'code-snippets')}>
						<span className="dashicons dashicons-no-alt" aria-hidden="true" />
					</button>
				</div>

				<div className="cs-power-up__items">
					{items.map((item, index) =>
						<AccordionItem
							key={item.id}
							item={item}
							isOpen={item.id === openItemId}
							onToggle={() => onOpenItem(item.id === openItemId ? getNeighbourId(items, index) : item.id)}
							aiController={aiController}
							onItemsChange={onItemsChange}
						/>
					)}
				</div>
			</div>
		</Modal>
	)
}
