/**
 * Keeps tooltips readable: a tooltip is placed over everything else, so a container that hides
 * its overflow cannot cut it off, and it stays inside the browser window.
 *
 * The stylesheet shows a tooltip while its `.tooltip` element is hovered or holds focus. This
 * places the tooltip for that moment: on the side the markup asks for when there is room, on the
 * opposite side when there is not, and moved inwards when it would cross an edge of the window.
 */

type TooltipSide = 'block-start' | 'block-end' | 'inline-start' | 'inline-end'

const EDGE_MARGIN = 8
const HALF = 2

// The arrow is a square box of two borders, with one border coloured.
const ARROW_SIZE = 6
const ARROW_BOX = 12
const ARROW_INSET = 18
const ARROW_GAP = 4
const TOOLTIP_GAP = ARROW_SIZE + ARROW_GAP

const POSITIONED_CLASS = 'tooltip-positioned'
const SIDE_ATTRIBUTE = 'data-tooltip-side'
const POSITION_PROPERTIES = ['--cs-tooltip-top', '--cs-tooltip-left', '--cs-tooltip-arrow-top', '--cs-tooltip-arrow-left']

let activeTooltip: HTMLElement | undefined
let isInstalled = false

const clamp = (value: number, min: number, max: number): number =>
	Math.max(min, Math.min(value, Math.max(min, max)))

const clearPosition = (tooltip: HTMLElement) => {
	tooltip.classList.remove(POSITIONED_CLASS)
	tooltip.removeAttribute(SIDE_ATTRIBUTE)
	POSITION_PROPERTIES.forEach(property => tooltip.style.removeProperty(property))
}

const getRequestedSide = (tooltip: HTMLElement): TooltipSide => {
	const isInline = tooltip.classList.contains('tooltip-inline')
	const isStart = tooltip.classList.contains('tooltip-start')

	if (isInline) {
		return isStart ? 'inline-start' : 'inline-end'
	}

	return isStart ? 'block-start' : 'block-end'
}

const OPPOSITE_SIDES: Record<TooltipSide, TooltipSide> = {
	'block-start': 'block-end',
	'block-end': 'block-start',
	'inline-start': 'inline-end',
	'inline-end': 'inline-start'
}

interface Placement {
	top: number
	left: number
	arrowTop: number
	arrowLeft: number
	fits: boolean
}

interface PlacementRequest {
	side: TooltipSide
	anchor: DOMRect
	width: number
	height: number
	isRtl: boolean
}

const getPlacement = ({ side, anchor, width, height, isRtl }: PlacementRequest): Placement => {
	const viewportWidth = document.documentElement.clientWidth
	const viewportHeight = document.documentElement.clientHeight
	const centerX = anchor.left + anchor.width / HALF
	const centerY = anchor.top + anchor.height / HALF

	if ('block-start' === side || 'block-end' === side) {
		const top = 'block-end' === side ? anchor.bottom + TOOLTIP_GAP : anchor.top - TOOLTIP_GAP - height
		const left = clamp(centerX - width / HALF, EDGE_MARGIN, viewportWidth - width - EDGE_MARGIN)

		return {
			top,
			left,
			arrowTop: 'block-end' === side ? top - ARROW_BOX : top + height,
			arrowLeft: clamp(centerX - ARROW_SIZE, left + ARROW_SIZE, left + width - ARROW_INSET),
			fits: EDGE_MARGIN <= top && top + height <= viewportHeight - EDGE_MARGIN
		}
	}

	// The inline end is the right-hand side, except in right-to-left languages.
	const isRightSide = 'inline-end' === side !== isRtl
	const left = isRightSide ? anchor.right + TOOLTIP_GAP : anchor.left - TOOLTIP_GAP - width
	const top = clamp(centerY - height / HALF, EDGE_MARGIN, viewportHeight - height - EDGE_MARGIN)

	return {
		top,
		left,
		arrowTop: clamp(centerY - ARROW_SIZE, top + ARROW_SIZE, top + height - ARROW_INSET),
		arrowLeft: isRightSide ? left - ARROW_BOX : left + width,
		fits: EDGE_MARGIN <= left && left + width <= viewportWidth - EDGE_MARGIN
	}
}

interface PlacedTooltip {
	tooltip: HTMLElement
	side: TooltipSide
	placement: Placement
}

const applyPlacement = ({ tooltip, side, placement: { top, left, arrowTop, arrowLeft } }: PlacedTooltip) => {
	tooltip.setAttribute(SIDE_ATTRIBUTE, side)
	tooltip.style.setProperty('--cs-tooltip-top', `${top}px`)
	tooltip.style.setProperty('--cs-tooltip-left', `${left}px`)
	tooltip.style.setProperty('--cs-tooltip-arrow-top', `${arrowTop}px`)
	tooltip.style.setProperty('--cs-tooltip-arrow-left', `${arrowLeft}px`)
}

const positionTooltip = (tooltip: HTMLElement) => {
	const content = tooltip.querySelector<HTMLElement>('.tooltip-content')

	if (!content) {
		return
	}

	clearPosition(tooltip)
	tooltip.classList.add(POSITIONED_CLASS)

	const anchor = (tooltip.querySelector<HTMLElement>('.tooltip-trigger') ?? tooltip).getBoundingClientRect()
	const { width, height } = content.getBoundingClientRect()
	const isRtl = 'rtl' === getComputedStyle(tooltip).direction

	const requestedSide = getRequestedSide(tooltip)
	const requested = getPlacement({ side: requestedSide, anchor, width, height, isRtl })
	const opposite = getPlacement({ side: OPPOSITE_SIDES[requestedSide], anchor, width, height, isRtl })
	const [side, placement] = !requested.fits && opposite.fits
		? [OPPOSITE_SIDES[requestedSide], opposite]
		: [requestedSide, requested]

	applyPlacement({ tooltip, side, placement })

	// An ancestor that is transformed or filtered becomes the reference for fixed positions in
	// place of the window. Measure where the tooltip ended up and take the difference off.
	const actual = content.getBoundingClientRect()
	const offsetTop = actual.top - placement.top
	const offsetLeft = actual.left - placement.left

	if (1 <= Math.abs(offsetTop) || 1 <= Math.abs(offsetLeft)) {
		applyPlacement({
			tooltip,
			side,
			placement: {
				...placement,
				top: placement.top - offsetTop,
				left: placement.left - offsetLeft,
				arrowTop: placement.arrowTop - offsetTop,
				arrowLeft: placement.arrowLeft - offsetLeft
			}
		})
	}
}

const handleShow = (event: Event) => {
	const tooltip = event.target instanceof Element ? event.target.closest<HTMLElement>('.tooltip') : null

	if (tooltip && tooltip !== activeTooltip) {
		if (activeTooltip) {
			clearPosition(activeTooltip)
		}

		activeTooltip = tooltip
		positionTooltip(tooltip)
	}
}

const handleMove = () => {
	if (activeTooltip?.isConnected) {
		positionTooltip(activeTooltip)
	} else {
		activeTooltip = undefined
	}
}

/**
 * Start placing the plugin's tooltips. Safe to call more than once.
 */
export const installTooltipPositioning = () => {
	if (isInstalled || 'undefined' === typeof document) {
		return
	}

	isInstalled = true
	document.addEventListener('mouseover', handleShow)
	document.addEventListener('focusin', handleShow)
	document.addEventListener('scroll', handleMove, { capture: true, passive: true })
	window.addEventListener('resize', handleMove, { passive: true })
}
