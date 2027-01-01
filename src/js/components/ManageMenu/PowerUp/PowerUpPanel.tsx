import { Modal } from '@wordpress/components'
import { __ } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useId, useRef } from 'react'
import { CloseIcon } from '../../common/icons/CloseIcon'
import { SnippetsIcon } from '../../common/icons/SnippetsIcon'
import { Switch } from '../../common/Switch'
import { ConnectAiBody } from '../ConnectAi/ConnectAiBody'
import { PowerUpMarks } from './PowerUpMarks'
import { ProItemBody } from './ProItemBody'
import { TranslateWpItemBody } from './TranslateWpItemBody'
import type { PowerUpItem, PowerUpProData, PowerUpScreenData, PowerUpTranslateWpData } from '../../../types/PowerUp'
import type { ConnectAiController } from '../ConnectAi/useConnectAi'

const BoltIcon = () =>
	<svg width="30" height="30" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
		<path d="M13.5 2 4.5 13.5h6L9.5 22l9-11.5h-6L13.5 2Z" fill="currentColor" stroke="currentColor" strokeWidth="1.4" strokeLinejoin="round" />
	</svg>

const ChevronIcon = () =>
	<svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
		<path d="m4 6 4 4 4-4" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
	</svg>

/**
 * The mark beside an open item's title.
 */
const ItemIcon: React.FC<{ item: PowerUpItem }> = ({ item }) =>
	'pro' === item.id
		? <span className="cs-power-up-heading__icon cs-power-up-heading__icon--pro" aria-hidden="true">
			<SnippetsIcon width="22" height="22" />
		</span>
		: <span className="cs-power-up-heading__icon" aria-hidden="true"><PowerUpMarks items={[item]} /></span>

/**
 * The picture at the end of a collapsed item's heading.
 */
const ItemArt: React.FC<{ item: PowerUpItem }> = ({ item }) => {
	switch (item.id) {
		case 'pro':
			return (
				<span className="cs-power-up-art cs-power-up-art--pro" aria-hidden="true">
					<span className="cs-power-up-art__tile cs-power-up-art__tile--code"><SnippetsIcon width="22" height="22" /></span>
					<span className="cs-power-up-art__tile cs-power-up-art__tile--css">CSS</span>
				</span>
			)

		case 'translatewp':
			return (
				<span className="cs-power-up-art cs-power-up-art--translatewp" aria-hidden="true">
					<span className="cs-power-up-art__tile">EN</span>
					<span className="cs-power-up-art__arrow">→</span>
					<span className="cs-power-up-art__tile cs-power-up-art__tile--target">ES</span>
				</span>
			)

		default:
			return (
				<span className={classnames('cs-power-up-art', `cs-power-up-art--${item.id}`)} aria-hidden="true">
					<span className="cs-power-up-art__card"><PowerUpMarks items={[item]} /></span>
				</span>
			)
	}
}

const ItemHeader: React.FC<{ item: PowerUpItem }> = ({ item }) =>
	<>
		<ItemIcon item={item} />
		<span className="cs-power-up-heading__text">
			<span className="cs-power-up-heading__title-row">
				<span className="cs-power-up-heading__title">{item.title}</span>
				<span className="cs-power-up-heading__status">
					<span
						className={classnames('cs-power-up-heading__dot', { 'cs-power-up-heading__dot--ready': item.status.ready })}
						aria-hidden="true"
					/>
					{item.status.label}
				</span>
			</span>
			{item.tagline && <span className="cs-power-up-heading__tagline">{item.tagline}</span>}
		</span>
		<ItemArt item={item} />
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
 * One item, as a card: its heading, and its body, which fills the card while the item is open.
 */
const AccordionItem: React.FC<AccordionItemProps> = ({ item, isOpen, onToggle, aiController, onItemsChange }) => {
	const headingId = useId()
	const bodyId = useId()
	const bodyRef = useRef<HTMLDivElement>(null)

	return (
		<div className={classnames('cs-power-up-card', `cs-power-up-card--${item.id}`, { 'cs-power-up-card--open': isOpen })}>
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
					<span className="cs-power-up-heading__indicator" aria-hidden="true"><ChevronIcon /></span>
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
		</div>
	)
}

/**
 * The item that opens when the open item is collapsed: the next one, or the one above it for the last item. One item
 * is always open, so a panel with a single item keeps it open.
 */
const getNeighbourId = (items: PowerUpItem[], index: number): string =>
	items[index + 1 < items.length ? index + 1 : Math.max(index - 1, 0)].id

/**
 * The Power up panel: a stack of cards with one item open at a time. Opening an item closes the open one, with every
 * card kept in registry order.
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
					<span className="cs-power-up__bolt"><BoltIcon /></span>
					<div className="cs-power-up__heading">
						<h2 id={titleId} className="cs-power-up__title">{__('Power-ups', 'code-snippets')}</h2>
						<p className="cs-power-up__subtitle">{__('Try a power-up on this page.', 'code-snippets')}</p>
					</div>
					<button type="button" className="cs-power-up__icon-button" onClick={onClose} aria-label={__('Close', 'code-snippets')}>
						<CloseIcon aria-hidden="true" />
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

				<div className="cs-power-up__footer">
					<label className="cs-power-up__animate">
						<Switch
							checked={animated}
							onChange={event => onAnimatedChange(event.target.checked)}
						/>
						{__('Button animation', 'code-snippets')}
					</label>
				</div>
			</div>
		</Modal>
	)
}
