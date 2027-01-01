import { __, sprintf } from '@wordpress/i18n'
import classnames from 'classnames'
import React from 'react'
import { BarChartIcon } from '../common/icons/BarChartIcon'
import { CloudIcon } from '../common/icons/CloudIcon'
import { PieChartIcon } from '../common/icons/PieChartIcon'
import type { StatsChartView } from '../../types/Stats'

interface ViewToggleButtonProps<View extends StatsChartView> extends Omit<StatsChartViewToggleProps<View>, 'views'> {
	icon: React.ReactElement
	label: string
	currentView: View
}

const ViewToggleButton = <View extends StatsChartView,>(
	{ icon, title, label, view, setView, currentView }: ViewToggleButtonProps<View>
) =>
	<button
		type="button"
		className={classnames('stats-chart-view-toggle-option', { 'active-view': currentView === view })}
		aria-pressed={currentView === view}
		title={title}
		onClick={() => setView(view)}
	>
		{icon}
		<span className="screen-reader-text">{label}</span>
	</button>

export interface StatsChartViewToggleProps<View extends StatsChartView> {
	title: string
	view: View
	setView: (view: View) => void
	views: readonly View[]
}

const VIEW_OPTIONS: Readonly<Record<StatsChartView, { icon: React.ReactElement, label: string, title: string }>> = {
	pie: {
		icon: <PieChartIcon width="18" height="18" aria-hidden="true" />,
		label: __('Chart view', 'code-snippets'),
		title: __('Switch to chart view', 'code-snippets')
	},
	bar: {
		icon: <BarChartIcon width="18" height="18" style={{ rotate: '90deg' }} aria-hidden="true" />,
		label: __('List view', 'code-snippets'),
		title: __('Switch to list view', 'code-snippets')
	},
	cloud: {
		icon: <CloudIcon width="18" height="18" aria-hidden="true" />,
		label: __('Tags cloud view', 'code-snippets'),
		title: __('Switch to tags cloud view', 'code-snippets')
	}
}

export const StatsChartViewToggle = <View extends StatsChartView,>(
	{ title, view, setView, views }: StatsChartViewToggleProps<View>
) =>
	<div
		className="stats-chart-view-toggle"
		role="group"
		aria-label={sprintf(__('%s chart view', 'code-snippets'), title)}
	>
		{views.map(option => <ViewToggleButton<View>
			key={option}
			view={option}
			{...VIEW_OPTIONS[option]}
			setView={setView}
			currentView={view}
		/>)}
	</div>
