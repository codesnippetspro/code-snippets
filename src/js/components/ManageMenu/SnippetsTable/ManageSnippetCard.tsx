import classnames from 'classnames'
import { humanTimeDiff } from '@wordpress/date'
import { __, sprintf } from '@wordpress/i18n'
import React, { useState } from 'react'
import { CopyIcon } from '../../common/icons/CopyIcon'
import { FlagIcon } from '../../common/icons/FlagIcon'
import { RestoreIcon } from '../../common/icons/RestoreIcon'
import { TrashIcon } from '../../common/icons/TrashIcon'
import { UploadIcon } from '../../common/icons/UploadIcon'
import { ConfirmDeleteDialog, useDeleteSnippet } from '../../common/snippets/ConfirmDeleteDialog'
import { useSnippetsAPI } from '../../../hooks/useSnippetsAPI'
import { useSnippetsList } from '../../../hooks/useSnippetsList'
import { handleUnknownError } from '../../../utils/errors'
import { downloadSnippetExportFile } from '../../../utils/files'
import { canModifySnippet, cloneSnippetObject, getSnippetDisplayName, getSnippetEditUrl, getSnippetKey, getSnippetType, isNetworkOnlySnippet, isSnippetActive } from '../../../utils/snippets/snippets'
import { Button } from '../../common/Button'
import { KebabMenu, KebabMenuDivider, KebabMenuItem, KebabMenuRow } from '../../common/KebabMenu'
import { SnippetCard } from '../../common/snippets/SnippetCard'
import { SnippetPreviewModal } from '../../common/snippets/SnippetPreviewModal'
import { useFilteredSnippets } from './WithFilteredSnippetsContext'
import { ActivateColumn, PriorityColumn, SnippetDescription, SnippetExtraIcons, SnippetName, TagsColumn, TypeColumn } from './TableColumns'
import type { Snippet } from '../../../types/Snippet'

interface SnippetCardActionsProps {
	snippet: Snippet
}

interface SnippetCardActionsProps {
	snippet: Snippet
}

const CardPreviewButton: React.FC<SnippetCardActionsProps> = ({ snippet }) => {
	const [isPreviewOpen, setIsPreviewOpen] = useState(false)

	return (
		<>
			<Button secondary onClick={() => setIsPreviewOpen(true)}>
				{__('Preview', 'code-snippets')}
			</Button>

			{isPreviewOpen && (
				<SnippetPreviewModal
					snippet={snippet}
					setIsOpen={setIsPreviewOpen}
				/>)}
		</>
	)
}

const CloneExportMenuItems: React.FC<SnippetCardActionsProps> = ({ snippet }) => {
	const api = useSnippetsAPI()
	const { refreshSnippetsList } = useSnippetsList()

	return (
		<>
			<KebabMenuItem
				onSelect={() => {
					api.create(cloneSnippetObject(snippet))
						.then(refreshSnippetsList)
						.catch(handleUnknownError)
				}}
			>
				<CopyIcon width="20" height="20" stroke="currentColor" aria-hidden="true" />
				{__('Clone', 'code-snippets')}
			</KebabMenuItem>

			<KebabMenuItem
				onSelect={() => {
					api.export(snippet)
						.then(response => downloadSnippetExportFile(response, snippet))
						.catch(handleUnknownError)
				}}
			>
				<UploadIcon aria-hidden="true" />
				{__('Export', 'code-snippets')}
			</KebabMenuItem>

			<KebabMenuDivider />
		</>
	)
}

interface RestoreDeleteMenuItemsProps extends SnippetCardActionsProps {
	requestDelete: VoidFunction
}

const RestoreDeleteMenuItems: React.FC<RestoreDeleteMenuItemsProps> = ({
	snippet,
	requestDelete
}) => {
	const api = useSnippetsAPI()
	const { refreshSnippetsList } = useSnippetsList()

	return (
		<>
			<KebabMenuDivider />

			{snippet.trashed
				? <KebabMenuItem
					onSelect={() => {
						api.restore(snippet)
							.then(refreshSnippetsList)
							.catch(handleUnknownError)
					}}
				>
					<RestoreIcon aria-hidden="true" />
					{__('Restore', 'code-snippets')}
				</KebabMenuItem>
				: null}

			<KebabMenuItem destructive onSelect={requestDelete}>
				<TrashIcon aria-hidden="true" />
				{snippet.trashed ? __('Delete Permanently', 'code-snippets') : __('Trash', 'code-snippets')}
			</KebabMenuItem>
		</>
	)
}

const CardActionsMenu: React.FC<SnippetCardActionsProps> = ({ snippet }) => {
	const { refreshSnippetsList } = useSnippetsList()

	const { requestDelete, deleteDialogProps } = useDeleteSnippet({
		snippet,
		onSuccess: refreshSnippetsList,
		onError: handleUnknownError
	})

	return (
		<>
			<KebabMenu
				label={sprintf(
					/* translators: %s: name of the snippet. */
					__('Actions for %s', 'code-snippets'),
					getSnippetDisplayName(snippet)
				)}
			>
				{!snippet.trashed ? <CloneExportMenuItems snippet={snippet} /> : null}

				<KebabMenuRow className="kebab-menu-priority">
					<label htmlFor={`snippet-${getSnippetKey(snippet)}-priority`}>
						<FlagIcon aria-hidden="true" />
						{__('Priority', 'code-snippets')}
					</label>
					<PriorityColumn snippet={snippet} />
				</KebabMenuRow>

				{canModifySnippet(snippet) && (snippet.trashed || !snippet.locked) && (
					<RestoreDeleteMenuItems snippet={snippet} requestDelete={() => void requestDelete()} />)}
			</KebabMenu>

			<ConfirmDeleteDialog {...deleteDialogProps} />
		</>
	)
}

const CardFooterActions: React.FC<SnippetCardActionsProps> = ({ snippet }) =>
	<>
		{isNetworkOnlySnippet(snippet)
			? snippet.active
				? <span className="network-active">{__('Network Active', 'code-snippets')}</span>
				: <span className="network-only">{__('Network Only', 'code-snippets')}</span>
			: null}

		{!snippet.trashed ? <CardPreviewButton snippet={snippet} /> : null}

		{!snippet.trashed && canModifySnippet(snippet)
			? <a className="button button-primary" href={getSnippetEditUrl(snippet)}>
				{snippet.locked ? __('View', 'code-snippets') : __('Edit', 'code-snippets')}
			</a>
			: null}

		{canModifySnippet(snippet) ? <CardActionsMenu snippet={snippet} /> : null}
	</>

const CardModifiedDate: React.FC<SnippetCardActionsProps> = ({ snippet }) =>
	snippet.modified
		? <time className="snippet-card-modified" dateTime={snippet.modified} title={snippet.modified}>
			{sprintf(
				/* translators: %s: human-readable time difference, including "ago" suffix. */
				__('Modified %s', 'code-snippets'),
				humanTimeDiff(snippet.modified, undefined)
			)}
		</time>
		: null

const CardHeader: React.FC<SnippetCardActionsProps> = ({ snippet }) =>
	<div className="snippet-card-header">
		<ActivateColumn snippet={snippet} />
		<TypeColumn snippet={snippet} />
		<h3><SnippetName snippet={snippet} /></h3>
		<SnippetExtraIcons snippet={snippet} />
	</div>

export interface ManageSnippetCardProps {
	snippet: Snippet
	isSelected: boolean
	onSelectedChange: (isSelected: boolean) => void
}

export const ManageSnippetCard: React.FC<ManageSnippetCardProps> = ({
	snippet,
	isSelected,
	onSelectedChange
}) => {
	const { activeByCondition } = useFilteredSnippets()

	return (
		<SnippetCard
			className={classnames(
				'snippet',
				`${isSnippetActive(snippet, activeByCondition) ? 'active' : 'inactive'}-snippet`,
				`${getSnippetType(snippet)}-snippet`,
				`${snippet.scope}-snippet`
			)}
			isSelected={isSelected}
			onSelectedChange={onSelectedChange}
			selectionLabel={sprintf(
				/* translators: %s: name of the snippet. */
				__('Select %s', 'code-snippets'),
				getSnippetDisplayName(snippet)
			)}
			footer={<CardFooterActions snippet={snippet} />}
		>
			<div className="card-inner">
				<CardHeader snippet={snippet} />

				{(0 < snippet.tags.length || !!snippet.modified) && (
					<div className={classnames('snippet-card-meta', { 'has-tags': 0 < snippet.tags.length })}>
						{0 < snippet.tags.length && (
							<span className="snippet-card-tags">
								<span className="snippet-card-tags-label">
									{__('Tags:', 'code-snippets')}
								</span> <TagsColumn snippet={snippet} />
							</span>)}

						<CardModifiedDate snippet={snippet} />
					</div>)}

				{snippet.desc && (
					<SnippetDescription snippet={snippet} />)}
			</div>
		</SnippetCard>
	)
}
