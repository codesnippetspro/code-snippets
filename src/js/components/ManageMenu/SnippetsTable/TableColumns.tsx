import { humanTimeDiff } from '@wordpress/date'
import { RawHTML } from '@wordpress/element'
import { __, sprintf } from '@wordpress/i18n'
import React, { Fragment } from 'react'
import { useSnippetsAPI } from '../../../hooks/useSnippetsAPI'
import { useSnippetsList } from '../../../hooks/useSnippetsList'
import { useTranslationPreview } from '../../../hooks/useTranslationPreview'
import { handleUnknownError } from '../../../utils/errors'
import { isNetworkAdmin } from '../../../utils/screen'
import { SNIPPET_SCOPE_ICONS, getSnippetDisplayName, getSnippetEditUrl, getSnippetKey, getSnippetLocation, getSnippetType } from '../../../utils/snippets/snippets'
import { getRunOnceNonce } from '../../../utils/restAPI'
import { buildUrl } from '../../../utils/urls'
import { Badge } from '../../common/Badge'
import { SnippetPriorityInput } from '../../common/snippets/SnippetPriorityInput'
import { Tooltip } from '../../common/Tooltip'
import { RowActions } from './RowActions'
import { useFilteredSnippets } from './WithFilteredSnippetsContext'
import { useSnippetsFilters } from './WithSnippetsTableFilters'
import type { Key } from 'react'
import type { Snippet, SnippetCodeScope } from '../../../types/Snippet'
import type { ListTableColumn } from '../../common/ListTable'

interface ColumnProps {
	snippet: Snippet
}

const runOnceUrl = (snippet: Snippet, nonce: string): string =>
	buildUrl(window.location.href, {
		action: 'run-once',
		snippet: snippet.id,
		network: snippet.network ? 'true' : 'false',
		_wpnonce: nonce
	})

// The rendered link carries the nonce from page load. Before any navigation
// starts, whether a click, a middle-click or "open in new tab", the href is
// rebuilt from the nonce the Heartbeat has refreshed since, so a page left open
// still works.
const RunOnceButton: React.FC<ColumnProps> = ({ snippet }) =>
	<a
		className="snippet-execution-button"
		title={__('Run Once', 'code-snippets')}
		href={runOnceUrl(snippet, window.CODE_SNIPPETS_MANAGE?.runOnceNonce ?? '')}
		onMouseDown={event => {
			event.currentTarget.href = runOnceUrl(snippet, getRunOnceNonce())
		}}
		onClick={event => {
			event.preventDefault()
			window.location.assign(runOnceUrl(snippet, getRunOnceNonce()))
		}}
	>
		<span className="screen-reader-text">{__('Run Once', 'code-snippets')}</span>
		<span aria-hidden="true">&nbsp;</span>
	</a>

const ActivationSwitch: React.FC<ColumnProps> = ({ snippet }) => {
	const { activate, deactivate } = useSnippetsAPI()
	const { refreshSnippetsList } = useSnippetsList()

	const actionText = snippet.network && !snippet.shared_network
		? snippet.active ? __('Network Deactivate', 'code-snippets') : __('Network Activate', 'code-snippets')
		: snippet.active ? __('Deactivate', 'code-snippets') : __('Activate', 'code-snippets')

	return (
		<input
			id={`snippet-${getSnippetKey(snippet)}-switch`}
			type="checkbox"
			role="switch"
			checked={snippet.active}
			aria-checked={snippet.active}
			className="switch"
			title={actionText}
			aria-label={actionText}
			onChange={() => {
				(snippet.active ? deactivate(snippet) : activate(snippet))
					.then(refreshSnippetsList)
					.catch(handleUnknownError)
			}}
		/>
	)
}

export const ActivateColumn: React.FC<ColumnProps> = ({ snippet }) => {
	const { activeByCondition } = useFilteredSnippets()

	if (snippet.trashed) {
		return ''
	}

	switch (snippet.scope) {
		case 'single-use':
			return <RunOnceButton snippet={snippet} />

		case 'condition':
			return (
				<a className="snippet-condition-count" href={getSnippetEditUrl(snippet)}>
					{activeByCondition.get(snippet.id)?.length ?? 0}
				</a>
			)

		default:
			return <ActivationSwitch snippet={snippet} />
	}
}

export const SnippetExtraIcons: React.FC<ColumnProps> = ({ snippet }) =>
	<div className="extra-icons">
		{snippet.locked && (
			<Tooltip
				inline
				end
				label={__('About snippet lock', 'code-snippets')}
				icon={<span className="dashicons dashicons-lock" aria-hidden="true"></span>}
			>
				{__('This snippet is locked and cannot be modified.', 'code-snippets')}
			</Tooltip>)}
	</div>

export const SnippetName: React.FC<ColumnProps> = ({ snippet }) => {
	const { translate } = useTranslationPreview('names')
	const name = translate(getSnippetDisplayName(snippet))

	return (
		<span className="snippet-name-group">
			{!snippet.trashed && (isNetworkAdmin() || !snippet.network || window.CODE_SNIPPETS_MANAGE?.hasNetworkCap)
				? <a
					href={getSnippetEditUrl(snippet)}
					className="snippet-name"
					title={name}
				>
					{name}
				</a>
				: <span className="snippet-name" title={name}>
					{name}
				</span>}

			{snippet.shared_network && <span className="badge">{__('Shared on Network', 'code-snippets')}</span>}
		</span>
	)
}

export const SnippetDescription: React.FC<ColumnProps> = ({ snippet }) => {
	const { language, translate } = useTranslationPreview('descriptions')
	const description = snippet.desc

	if ('en' !== language && description) {
		const paragraphs = description.replace(/<\/?p>/gu, '\n').trim().split(/\n+/u)
		// Older sample snippets have two periods at the end of the shortcode description.
		const originals = paragraphs.map(text => text.replace(/page\.\.$/u, 'page.'))
		const translated = originals.map(text => translate(text))

		if (translated.every((text, index) => text !== originals[index])) {
			return <div className="snippet-description-content" lang={language}>{translated.join(' ')}</div>
		}
	}

	return <div className="snippet-description-content"><RawHTML>{description}</RawHTML></div>
}

const ColumnTitle: React.FC<{ label: string }> = ({ label }) => {
	const { translate } = useTranslationPreview()
	return <>{translate(label)}</>
}

const NameColumn: React.FC<ColumnProps> = ({ snippet }) =>
	<>
		<SnippetExtraIcons snippet={snippet} />
		<SnippetName snippet={snippet} />
		<RowActions snippet={snippet} />
	</>

export const TypeColumn: React.FC<ColumnProps> = ({ snippet }) => {
	const { setCurrentType } = useSnippetsFilters()
	const type = getSnippetType(snippet)

	return (
		<a
			href={buildUrl(window.location.href, { type })}
			onClick={event => {
				event.preventDefault()
				setCurrentType(type)
			}}
		>
			<Badge name={type} />
		</a>
	)
}

export const LocationColumn: React.FC<ColumnProps> = ({ snippet }) => {
	const location = getSnippetLocation(snippet)
	if (!location) {
		return <>&#8212;</>
	}

	return (
		<span className="snippet-location">
			<span className={`dashicons dashicons-${SNIPPET_SCOPE_ICONS[snippet.scope as SnippetCodeScope]}`} aria-hidden="true"></span>
			{location}
		</span>
	)
}

export const TagsColumn: React.FC<ColumnProps> = ({ snippet }) =>
	snippet.tags.map((tag, index) =>
		<Fragment key={tag}>
			<a key={tag} href={buildUrl(window.location.href, { tag })}>
				{tag}
			</a>
			{index < snippet.tags.length - 1 ? ', ' : ''}
		</Fragment>)

export const DateColumn: React.FC<ColumnProps> = ({ snippet }) =>
	snippet.modified
		? <span className="modified-column-content" title={snippet.modified}>
			<time dateTime={snippet.modified}>
				{humanTimeDiff(snippet.modified, undefined)}
			</time>
		</span>
		: <>&#8212;</>

export const PriorityColumn: React.FC<ColumnProps> = ({ snippet }) =>
	<SnippetPriorityInput snippet={snippet} />

export const getAuthorDisplayName = (snippet: Snippet): string =>
	(snippet.updatedBy ?? snippet.createdBy)?.displayName ?? ''

const AuthorColumn: React.FC<ColumnProps> = ({ snippet }) => {
	const creator = snippet.createdBy
	const updater = snippet.updatedBy
	const primary = updater ?? creator

	if (!primary) {
		return <span className="snippet-author is-unknown">&#8212;</span>
	}

	const tooltip = creator && updater && creator.id !== updater.id
		? sprintf(__('Created by %1$s · Last edited by %2$s', 'code-snippets'), creator.displayName, updater.displayName)
		: creator
			? sprintf(__('Created by %s', 'code-snippets'), creator.displayName)
			: sprintf(__('Last edited by %s', 'code-snippets'), primary.displayName)

	return (
		<span className="snippet-author" title={tooltip}>
			{primary.avatarUrl &&
				<img className="snippet-author__avatar" src={primary.avatarUrl} alt="" width={20} height={20} />}
			<span className="snippet-author__name">{primary.displayName}</span>
		</span>
	)
}

const baseTableColumns: ListTableColumn<Snippet>[] = [
	{
		id: 'activate',
		title: <span className="screen-reader-text">{__('Activate', 'code-snippets')}</span>,
		render: snippet => <ActivateColumn snippet={snippet} />
	},
	{
		id: 'id',
		title: <ColumnTitle label={__('ID', 'code-snippets')} />,
		sortedValue: snippet => snippet.id,
		render: snippet => snippet.id
	},
	{
		id: 'name',
		title: <ColumnTitle label={__('Name', 'code-snippets')} />,
		isPrimary: true,
		sortedValue: snippet => getSnippetDisplayName(snippet).toLowerCase(),
		render: snippet => <NameColumn snippet={snippet} />
	},
	{
		id: 'type',
		title: <ColumnTitle label={__('Type', 'code-snippets')} />,
		sortedValue: snippet => getSnippetType(snippet),
		render: snippet => <TypeColumn snippet={snippet} />
	},
	{
		id: 'location',
		title: __('Location', 'code-snippets'),
		sortedValue: snippet => getSnippetLocation(snippet) ?? '',
		render: snippet => <LocationColumn snippet={snippet} />
	},
	{
		id: 'desc',
		title: <ColumnTitle label={__('Description', 'code-snippets')} />,
		render: snippet => <SnippetDescription snippet={snippet} />
	},
	{
		id: 'tags',
		title: <ColumnTitle label={__('Tags', 'code-snippets')} />,
		render: snippet => <TagsColumn snippet={snippet} />
	},
	{
		id: 'date',
		title: <ColumnTitle label={__('Modified', 'code-snippets')} />,
		sortedValue: snippet => snippet.modified ? new Date(snippet.modified).toISOString() : '',
		render: snippet => <DateColumn snippet={snippet} />
	},
	{
		id: 'priority',
		title: <ColumnTitle label={__('Priority', 'code-snippets')} />,
		sortedValue: snippet => snippet.priority,
		render: snippet => <SnippetPriorityInput snippet={snippet} />
	},
	{
		id: 'author',
		title: <ColumnTitle label={__('Author', 'code-snippets')} />,
		sortedValue: snippet => getAuthorDisplayName(snippet).toLowerCase(),
		render: snippet => <AuthorColumn snippet={snippet} />
	}
]

export const getTableColumns = (hiddenColumns: Set<Key>): ListTableColumn<Snippet>[] =>
	baseTableColumns.map(column => ({ ...column, isHidden: hiddenColumns.has(column.id) }))
