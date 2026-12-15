import { Spinner } from '@wordpress/components'
import { __, _n, sprintf } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useId } from 'react'
import type { AiBridgeChange } from '../../../types/AiBridge'
import type { ConnectAiController } from './useConnectAi'

const MS_PER_SECOND = 1000
const MINUTE = 60
const HOUR = 3600
const DAY = 86400

/**
 * A short, relative description of when something happened, such as "9 min ago".
 */
export const formatRelative = (iso: string): string => {
	const time = Date.parse(iso)

	if (Number.isNaN(time)) {
		return ''
	}

	const seconds = Math.max(0, Math.round((Date.now() - time) / MS_PER_SECOND))

	if (seconds < MINUTE) {
		return __('just now', 'code-snippets')
	}

	if (seconds < HOUR) {
		const minutes = Math.round(seconds / MINUTE)
		// translators: %d: number of minutes.
		return sprintf(_n('%d min ago', '%d min ago', minutes, 'code-snippets'), minutes)
	}

	if (seconds < DAY) {
		const hours = Math.round(seconds / HOUR)
		// translators: %d: number of hours.
		return sprintf(_n('%d hour ago', '%d hours ago', hours, 'code-snippets'), hours)
	}

	return new Date(time).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}

/**
 * When a connection was last used, such as "today, 12:23".
 */
const formatLastUsed = (iso: string): string => {
	const date = new Date(iso)

	if (Number.isNaN(date.getTime())) {
		return ''
	}

	const time = date.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })

	return date.toDateString() === new Date().toDateString()
		// translators: %s: time of day.
		? sprintf(__('today, %s', 'code-snippets'), time)
		: date.toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' })
}

const SectionHeader: React.FC<{ headingId: string, title: string, linkUrl: string, linkLabel: string, linkDescription: string }> =
	({ headingId, title, linkUrl, linkLabel, linkDescription }) =>
		<div className="cs-connect-ai-section__header">
			<h3 id={headingId} className="cs-connect-ai-section__heading">{title}</h3>
			{linkUrl &&
				<a className="cs-connect-ai-link" href={linkUrl}>
					{linkLabel}
					<span className="screen-reader-text"> {linkDescription}</span>
				</a>}
		</div>

const LatestConnection: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const headingId = useId()
	const { data } = controller
	const latest = data?.connections.latest

	if (!data || !latest) {
		return null
	}

	return (
		<section className="cs-connect-ai-section" aria-labelledby={headingId}>
			<SectionHeader
				headingId={headingId}
				title={__('AI connections', 'code-snippets')}
				linkUrl={data.urls.setup}
				linkDescription={__('in YOLO', 'code-snippets')}
				linkLabel={sprintf(
					// translators: %d: number of AI connections.
					__('View all (%d)', 'code-snippets'),
					data.connections.total
				)}
			/>

			<div className="cs-connect-ai-card cs-connect-ai-connection">
				<div className="cs-connect-ai-connection__art" aria-hidden="true">
					{latest.logo
						? <img className="cs-connect-ai-connection__logo" src={latest.logo} alt="" width="56" height="56" />
						: <span className="cs-connect-ai-connection__terminal">
							<span className="cs-connect-ai-connection__prompt">&gt;_</span>
							<span>{'{ }'}</span>
						</span>}
				</div>

				<div className="cs-connect-ai-connection__details">
					<p className="cs-connect-ai-eyebrow">
						{latest.live ? __('Working now', 'code-snippets') : __('Most recent', 'code-snippets')}
					</p>
					<p className="cs-connect-ai-connection__name">{latest.label}</p>
					{latest.last_seen &&
						<p className="cs-connect-ai-connection__meta">
							{sprintf(
								// translators: %s: when the connection was last used, such as "today, 12:23".
								__('Last used: %s', 'code-snippets'),
								formatLastUsed(latest.last_seen)
							)}
						</p>}
					{data.urls.setup &&
						<a className="cs-connect-ai-link" href={data.urls.setup}>
							{__('Details', 'code-snippets')}
							<span className="screen-reader-text">
								{sprintf(
									// translators: %s: connection name.
									__('about %s, in YOLO', 'code-snippets'),
									latest.label
								)}
							</span>
						</a>}
				</div>
			</div>
		</section>
	)
}

const UndoAction: React.FC<{ change: AiBridgeChange, controller: ConnectAiController }> = ({ change, controller }) => {
	const { undoingId, undoChange } = controller

	if (change.undone) {
		return <span className="cs-connect-ai-activity__status">{__('Undone', 'code-snippets')}</span>
	}

	if (!change.canUndo) {
		return null
	}

	return (
		<button
			type="button"
			className="cs-connect-ai-link cs-connect-ai-activity__undo"
			disabled={undefined !== undoingId}
			onClick={() => undoChange(change.opId)}
		>
			{change.opId === undoingId ? <Spinner /> : __('Undo', 'code-snippets')}
			<span className="screen-reader-text">
				{' '}
				{sprintf(
					// translators: %s: description of the change, such as "Changed site settings".
					__('the change: %s', 'code-snippets'),
					change.summary
				)}
			</span>
		</button>
	)
}

const ActivityItem: React.FC<{ change: AiBridgeChange, controller: ConnectAiController }> = ({ change, controller }) =>
	<li className={classnames('cs-connect-ai-activity__item', { 'cs-connect-ai-activity__item--undone': change.undone })}>
		<span className="cs-connect-ai-activity__dot" aria-hidden="true" />
		<div className="cs-connect-ai-activity__text">
			<p className="cs-connect-ai-activity__summary">{change.summary}</p>
			<p className="cs-connect-ai-activity__meta">
				{[change.agent, formatRelative(change.time)].filter(Boolean).join(' · ')}
			</p>
			{change.reason &&
				<p className="cs-connect-ai-activity__reason">
					{sprintf(
						// translators: %s: why the change cannot be undone.
						__('Can’t undo here: %s', 'code-snippets'),
						change.reason
					)}
				</p>}
		</div>
		<UndoAction change={change} controller={controller} />
	</li>

const Activity: React.FC<{ controller: ConnectAiController }> = ({ controller }) => {
	const headingId = useId()
	const { data, undoNotice } = controller

	if (!data) {
		return null
	}

	return (
		<section className="cs-connect-ai-section" aria-labelledby={headingId}>
			<SectionHeader
				headingId={headingId}
				title={__('Activity', 'code-snippets')}
				linkUrl={data.urls.activity}
				linkLabel={__('View all', 'code-snippets')}
				linkDescription={__('activity in YOLO', 'code-snippets')}
			/>

			{data.activity.length
				? <ul className="cs-connect-ai-card cs-connect-ai-activity">
					{data.activity.map(change =>
						<ActivityItem key={change.opId} change={change} controller={controller} />)}
				</ul>
				: <p className="cs-connect-ai-card cs-connect-ai-empty">
					{__('No changes yet. When your AI changes something, it shows up here with an undo.', 'code-snippets')}
				</p>}

			{undoNotice &&
				<div
					className={classnames('cs-connect-ai-inline-notice', `cs-connect-ai-inline-notice--${undoNotice.type}`)}
					role={'error' === undoNotice.type ? 'alert' : 'status'}
				>
					<p>{undoNotice.message}</p>
					{undoNotice.notes?.map(note => <p key={note}>{note}</p>)}
				</div>}
		</section>
	)
}

/**
 * What a connected site shows in place of the setup steps.
 */
export const ConnectedOverview: React.FC<{ controller: ConnectAiController }> = ({ controller }) =>
	<>
		<LatestConnection controller={controller} />
		<Activity controller={controller} />
	</>
