import { __, isRTL } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useCallback, useEffect, useId, useRef, useState } from 'react'
import { ExternalLinkIcon } from '../../common/icons/ExternalLinkIcon'
import { buildUrl } from '../../../utils/urls'
import { ExternalLink } from '../ConnectAi/SetupSteps'
import { AiAgentStage } from './ProDemos/AiAgentStage'
import { BlueprintStage } from './ProDemos/BlueprintStage'
import { ConditionsStage } from './ProDemos/ConditionsStage'
import { CssStage } from './ProDemos/CssStage'
import { JsStage } from './ProDemos/JsStage'
import type { DemoStageProps } from './ProDemos/DemoCode'
import type { PowerUpButton, PowerUpProData } from '../../../types/PowerUp'
import type { KeyboardEvent } from 'react'

interface ProDemo {
	id: string
	label: string

	/** Text of the button that runs the demo. */
	tryLabel: string
	Stage: React.FC<DemoStageProps>

	/** The Snippets screen's own walkthrough of the feature, if it has one. */
	demoPage?: { subpage: string, label: string }
}

const DEMOS: ProDemo[] = [
	{
		id: 'ai-agent',
		label: __('AI Agent', 'code-snippets'),
		tryLabel: __('Ask the AI Agent', 'code-snippets'),
		Stage: AiAgentStage,
		demoPage: { subpage: 'ai-agent', label: __('See the full AI Agent demo', 'code-snippets') }
	},
	{
		id: 'css',
		label: __('CSS', 'code-snippets'),
		tryLabel: __('Try a CSS snippet', 'code-snippets'),
		Stage: CssStage
	},
	{
		id: 'js',
		label: __('JavaScript', 'code-snippets'),
		tryLabel: __('Try a JavaScript snippet', 'code-snippets'),
		Stage: JsStage
	},
	{
		id: 'conditions',
		label: __('Conditions', 'code-snippets'),
		tryLabel: __('Try a condition', 'code-snippets'),
		Stage: ConditionsStage
	},
	{
		id: 'blueprints',
		label: __('Blueprints', 'code-snippets'),
		tryLabel: __('Generate from the blueprint', 'code-snippets'),
		Stage: BlueprintStage,
		demoPage: { subpage: 'blueprints', label: __('See the full Blueprints demo', 'code-snippets') }
	}
]

/** How far one click on an arrow slides the tabs. */
const SLIDE_BY = 160

const EDGE_TOLERANCE = 1

/** Room left beside a tab slid into view, so its neighbour shows it can slide further. */
const SCROLL_MARGIN = 8

/**
 * Whether the tabs can slide back or on. The distance is measured from the start edge, so it reads the same right to
 * left, where the scroll position counts down from zero.
 */
const useSlideEdges = () => {
	const scrollRef = useRef<HTMLDivElement>(null)
	const [edges, setEdges] = useState({ atStart: true, atEnd: true })

	const update = useCallback(() => {
		const element = scrollRef.current

		if (!element) {
			return
		}

		const scrolled = Math.abs(element.scrollLeft)
		const atStart = scrolled <= EDGE_TOLERANCE
		const atEnd = scrolled + element.clientWidth >= element.scrollWidth - EDGE_TOLERANCE

		setEdges(previous => previous.atStart === atStart && previous.atEnd === atEnd ? previous : { atStart, atEnd })
	}, [])

	useEffect(() => {
		const element = scrollRef.current

		if (!element) {
			return undefined
		}

		update()
		element.addEventListener('scroll', update, { passive: true })
		const observer = new ResizeObserver(update)
		observer.observe(element)

		return () => {
			element.removeEventListener('scroll', update)
			observer.disconnect()
		}
	}, [update])

	const slide = (forward: boolean) =>
		scrollRef.current?.scrollBy({ left: SLIDE_BY * (forward ? 1 : -1) * (isRTL() ? -1 : 1), behavior: 'smooth' })

	return { scrollRef, slide, ...edges }
}

interface DemoTabsProps {
	selected: number
	panelId: string
	tabIdPrefix: string
	onSelect: (index: number) => void
}

/**
 * The feature tabs, in a row that slides sideways when they do not all fit. Arrow keys, Home and End move between them.
 */
const DemoTabs: React.FC<DemoTabsProps> = ({ selected, panelId, tabIdPrefix, onSelect }) => {
	const { scrollRef, slide, atStart, atEnd } = useSlideEdges()
	const tabRefs = useRef<(HTMLButtonElement | null)[]>([])

	// Slides the row, not the panel, so the chosen tab is in view.
	useEffect(() => {
		const list = scrollRef.current
		const tab = tabRefs.current[selected]

		if (!list || !tab) {
			return
		}

		const listBox = list.getBoundingClientRect()
		const tabBox = tab.getBoundingClientRect()

		if (tabBox.left < listBox.left) {
			list.scrollBy({ left: tabBox.left - listBox.left - SCROLL_MARGIN, behavior: 'smooth' })
		} else if (tabBox.right > listBox.right) {
			list.scrollBy({ left: tabBox.right - listBox.right + SCROLL_MARGIN, behavior: 'smooth' })
		}
	}, [selected, scrollRef])

	const moveTo = (index: number) => {
		const next = (index + DEMOS.length) % DEMOS.length
		onSelect(next)
		tabRefs.current[next]?.focus()
	}

	const onKeyDown = (event: KeyboardEvent) => {
		const step = isRTL() ? -1 : 1

		switch (event.key) {
			case 'ArrowRight':
				moveTo(selected + step)
				break
			case 'ArrowLeft':
				moveTo(selected - step)
				break
			case 'Home':
				moveTo(0)
				break
			case 'End':
				moveTo(DEMOS.length - 1)
				break
			default:
				return
		}

		event.preventDefault()
	}

	return (
		<div className={classnames('cs-pro__tabs', { 'cs-pro__tabs--more-before': !atStart, 'cs-pro__tabs--more-after': !atEnd })}>
			<button
				type="button"
				className="cs-pro__slide cs-pro__slide--back"
				aria-label={__('Show earlier features', 'code-snippets')}
				tabIndex={-1}
				hidden={atStart}
				onClick={() => slide(false)}
			>
				<span className="cs-pro__slide-icon" aria-hidden="true">‹</span>
			</button>

			<div ref={scrollRef} className="cs-pro__tab-list" role="tablist" aria-label={__('Pro features', 'code-snippets')}>
				{DEMOS.map(({ id, label }, index) =>
					<button
						key={id}
						ref={element => {
							tabRefs.current[index] = element
						}}
						id={`${tabIdPrefix}-${id}`}
						type="button"
						role="tab"
						className="cs-pro__tab"
						aria-selected={index === selected}
						aria-controls={panelId}
						tabIndex={index === selected ? 0 : -1}
						onClick={() => onSelect(index)}
						onKeyDown={onKeyDown}
					>
						{label}
					</button>)}
			</div>

			<button
				type="button"
				className="cs-pro__slide cs-pro__slide--on"
				aria-label={__('Show more features', 'code-snippets')}
				tabIndex={-1}
				hidden={atEnd}
				onClick={() => slide(true)}
			>
				<span className="cs-pro__slide-icon" aria-hidden="true">›</span>
			</button>
		</div>
	)
}

const ShieldIcon = () =>
	<svg style={{ flex: 'none' }} width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
		<path d="M8 1.5 2.75 3.5v4c0 3.2 2.2 5.9 5.25 7 3.05-1.1 5.25-3.8 5.25-7v-4L8 1.5Z" fill="none" stroke="currentColor" strokeWidth="1.4" strokeLinejoin="round" />
	</svg>

/**
 * One feature's demo: its stage, the button that runs it and starts it again, and a link to its full walkthrough.
 */
const DemoPanel: React.FC<{ demo: ProDemo, id: string, tabId: string }> = ({ demo, id, tabId }) => {
	const [ran, setRan] = useState(false)
	const { Stage } = demo

	return (
		<div id={id} className={`cs-pro__demo cs-pro__demo--${demo.id}`} role="tabpanel" aria-labelledby={tabId}>
			<div className="cs-pro__stage">
				<Stage ran={ran} />
			</div>

			<button
				type="button"
				className={classnames('cs-pro__try', { 'cs-pro__try--again': ran })}
				onClick={() => setRan(current => !current)}
			>
				{ran ? __('Start again', 'code-snippets') : demo.tryLabel}
				<span className="cs-pro__try-icon" aria-hidden="true">{ran ? '↺' : '→'}</span>
			</button>

			<p className="cs-pro__note">
				<ShieldIcon />
				{__('Demo snippet only. Nothing changes on your site.', 'code-snippets')}
				{demo.demoPage &&
					<a href={buildUrl(window.CODE_SNIPPETS?.urls.manage, { subpage: demo.demoPage.subpage })}>
						{demo.demoPage.label}
					</a>}
			</p>
		</div>
	)
}

export interface ProItemBodyProps {
	data: PowerUpProData
	button: PowerUpButton | null
}

/**
 * Try-it demos of Code Snippets Pro's features, one tab each, above the upgrade offer.
 */
export const ProItemBody: React.FC<ProItemBodyProps> = ({ data, button }) => {
	const [selected, setSelected] = useState(0)
	const idPrefix = useId()
	const panelId = `${idPrefix}-panel`
	const demo = DEMOS[selected]

	return (
		<div className="cs-connect-ai cs-pro">
			<DemoTabs selected={selected} panelId={panelId} tabIdPrefix={idPrefix} onSelect={setSelected} />
			<DemoPanel key={demo.id} demo={demo} id={panelId} tabId={`${idPrefix}-${demo.id}`} />

			<div className="cs-pro__upgrade">
				<div className="cs-pro__upgrade-row">
					<span className="cs-pro__logo" aria-hidden="true">
						<img src={`${window.CODE_SNIPPETS?.urls.plugin ?? ''}/assets/icon.svg`} alt="" />
					</span>
					<span className="cs-pro__offer">
						<strong>{__('Code Snippets Pro', 'code-snippets')}</strong>
						<span>{data.offer || __('25% off for existing users', 'code-snippets')}</span>
						<small>{data.offerNote || __('Renews annually at the regular price.', 'code-snippets')}</small>
					</span>
					{button &&
						<ExternalLink className="cs-pro__button" url={button.url}>
							{button.label}
						</ExternalLink>}
				</div>
				<ExternalLink className="cs-pro__more" url={data.urls.learn}>
					<strong className="cs-pro__more-count">{__('+5 more in Pro', 'code-snippets')}</strong>
					<span className="cs-pro__more-names">
						{__('Cloud Library, Backup & Sync, Unified Snippets, Bundles and Revision History', 'code-snippets')}
					</span>
					<ExternalLinkIcon
						width="16"
						height="16"
						color="var(--cs-yolo-muted)"
						style={{ flex: 'none' }}
						aria-hidden="true"
					/>
				</ExternalLink>
			</div>
		</div>
	)
}
