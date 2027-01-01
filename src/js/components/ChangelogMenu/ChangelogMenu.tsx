import { __, _x, sprintf } from '@wordpress/i18n'
import React, { useEffect } from 'react'
import { useHiddenSections } from '../../hooks/useHiddenSections'
import { AwardIcon } from '../common/icons/AwardIcon'
import { ChevronDownIcon } from '../common/icons/ChevronDownIcon'
import { revealLocationHash } from '../../utils/urls'
import { ScreenMetaSlot } from '../common/ScreenMetaSlot'
import { Toolbar } from '../common/Toolbar'
import type { ReactNode } from 'react'
import type { ChangelogSchema, ChangelogSectionTitle } from '../../types/schema/ChangelogSchema'

const CHANGELOG_LABELS: Record<ChangelogSectionTitle, string> = {
	Added: __('New features', 'code-snippets'),
	Changed: __('Improvements', 'code-snippets'),
	Deprecated: __('Deprecated features', 'code-snippets'),
	Removed: __('Removed features', 'code-snippets'),
	Fixed: __('Bug fixes', 'code-snippets'),
	Security: __('Security', 'code-snippets'),
	Other: __('Other', 'code-snippets')
}

// Order the sections are shown in, which differs from the order they have in the changelog file.
const SECTION_ORDER: ChangelogSectionTitle[] = ['Added', 'Changed', 'Security', 'Fixed', 'Deprecated', 'Removed', 'Other']

// Inline code between backticks, or a link written as [text](address) with a web address.
const INLINE_MARKUP = /`(?<code>[^`]+)`|\[(?<text>[^\]]+)\]\((?<url>https?:\/\/[^)\s]+)\)/gu

// The sentence that credits the person who reported an issue.
const CREDIT = /(?<before>Thanks to )(?<name>.+?)(?<after> for responsibly disclosing (?:this issue|these issues)\.)/u

const CHANGELOG_DATA = window.CODE_SNIPPETS_CHANGELOG?.changelog

/**
 * Turn inline code and links in a piece of changelog text into elements. The text itself is rendered as text.
 */
const formatInline = (text: string, keyPrefix: string): ReactNode[] => {
	const nodes: ReactNode[] = []
	let position = 0

	for (const match of text.matchAll(INLINE_MARKUP)) {
		const { code, text: linkText, url } = match.groups ?? {}
		const key = `${keyPrefix}-${match.index}`

		if (match.index > position) {
			nodes.push(text.slice(position, match.index))
		}

		nodes.push(code
			? <code key={key}>{code}</code>
			: <a key={key} href={url} target="_blank" rel="noopener noreferrer">{linkText}</a>)

		position = match.index + match[0].length
	}

	if (position < text.length) {
		nodes.push(text.slice(position))
	}

	return nodes
}

const formatEntry = (entry: string): ReactNode[] => {
	const credit = CREDIT.exec(entry)

	if (!credit?.groups) {
		return formatInline(entry, 'text')
	}

	const { before, name, after } = credit.groups

	return [
		...formatInline(entry.slice(0, credit.index), 'before'),
		<span key="credit" className="code-snippets-changelog-credit">
			<AwardIcon
				width="16"
				height="16"
				color="var(--cs-color-warning)"
				style={{ verticalAlign: -3, marginInline: '2px 3px' }}
				aria-hidden="true"
			/>
			{before}<strong>{name}</strong>{after}
		</span>,
		...formatInline(entry.slice(credit.index + credit[0].length), 'after')
	]
}

interface ChangelogSection {
	title: ChangelogSectionTitle
	count: number
	entries: Record<string, string[]>
}

const getSections = (entries: ChangelogSchema['entries']): ChangelogSection[] =>
	SECTION_ORDER.flatMap(title => {
		const sectionEntries: Record<string, string[]> | undefined = entries[title]
		const count = Object.values(sectionEntries ?? {}).reduce((total, changes) => total + changes.length, 0)

		return sectionEntries && 0 < count ? [{ title, count, entries: sectionEntries }] : []
	})

const ChangelogSectionRows: React.FC<{ section: ChangelogSection }> = ({ section: { title, count, entries } }) =>
	<div className={`code-snippets-changelog-section changelog-section-${title.toLowerCase()}`}>
		<h3>
			<span className="code-snippets-changelog-count">{count}</span>
			{CHANGELOG_LABELS[title]}
		</h3>
		<ul>
			{Object.entries(entries).map(([pluginType, changes]) =>
				changes.map(change =>
					<li key={change}>
						{'pro' === pluginType && <span className="badge pro-badge">{__('Pro', 'code-snippets')}</span>}
						<span>{formatEntry(change)}</span>
					</li>)
			)}
		</ul>
	</div>

interface ChangelogVersionProps extends Pick<ChangelogSchema, 'version' | 'date'> {
	sections: ChangelogSection[]
	isLatest: boolean
}

const ChangelogVersion: React.FC<ChangelogVersionProps> = ({ version, date, sections, isLatest }) => {
	const headingId = `changelog-version-${version}`

	return (
		<details className="code-snippets-card code-snippets-changelog-version" open={isLatest || window.location.hash === `#${headingId}`}>
			<summary className="code-snippets-changelog-header">
				<h2 id={headingId}>
					{sprintf(
						/* translators: %s: version number. */
						__('Version %s', 'code-snippets'),
						version
					)}
				</h2>
				<span className="code-snippets-changelog-summary">
					{sections
						.map(({ title, count }) => sprintf(
							/* translators: 1: kind of change, such as "Bug fixes", 2: number of changes. */
							_x('%1$s: %2$d', 'changelog summary', 'code-snippets'),
							CHANGELOG_LABELS[title],
							count
						))
						.join(' · ')}
				</span>
				<span className="code-snippets-changelog-date">{date}</span>
				<ChevronDownIcon
					color="var(--cs-color-text-muted)"
					style={{ transform: 'var(--cs-chevron-transform)', transition: 'var(--cs-chevron-transition)' }}
					aria-hidden="true"
				/>
			</summary>
			{sections.map(section => <ChangelogSectionRows key={section.title} section={section} />)}
		</details>
	)
}

export const ChangelogMenu = () => {
	const hidden = useHiddenSections()
	useEffect(revealLocationHash, [])

	const releases = CHANGELOG_DATA?.flatMap(({ version, date, entries }) => {
		const sections = getSections(entries).filter(({ title }) => !hidden.has(title))

		return sections.length ? [{ version, date, sections }] : []
	})

	return (
		<>
			<Toolbar />
			<ScreenMetaSlot />

			<div className="snippets-page-header">
				<h1>{__('Changelog', 'code-snippets')}</h1>
			</div>

			<hr className="wp-header-end" />

			<div id="latest-changes" className="code-snippets-changelog">
				{releases?.map((release, index) =>
					<ChangelogVersion key={release.version} isLatest={0 === index} {...release} />)}
				<a
					href="https://wordpress.org/plugins/code-snippets/changelog"
					className="button button-primary button-large"
					target="_blank" rel="noopener noreferrer"
				>
					{__('View changelog', 'code-snippets')}
					<span className="screen-reader-text">
						{__('(opens in a new tab)', 'code-snippets')}
					</span>
				</a>
			</div>
		</>
	)
}
