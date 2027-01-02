import { createInterpolateElement } from '@wordpress/element'
import { __ } from '@wordpress/i18n'
import React from 'react'
import { WithRestAPIContext } from '../../../hooks/useRestAPI'
import { useSnippetView } from '../../../hooks/useSnippetView'
import { WithSnippetsAPIContext } from '../../../hooks/useSnippetsAPI'
import { WithSnippetsListContext } from '../../../hooks/useSnippetsList'
import { useTranslationPreview } from '../../../hooks/useTranslationPreview'
import { getSnippetAddNewUrl } from '../../../utils/snippets/snippets'
import { Notice } from '../../common/Notice'
import { ScreenMetaSlot } from '../../common/ScreenMetaSlot'
import { SnippetsListTable } from './SnippetsListTable'
import { WithFilteredSnippetsContext } from './WithFilteredSnippetsContext'
import { WithSnippetsTableFilters, useSnippetsFilters } from './WithSnippetsTableFilters'

const getUrlWithoutSafeMode = (): string => {
	const url = new URL(window.location.href)
	url.searchParams.delete('snippets-safe-mode')
	return url.toString()
}

const SafeModeNotice = () =>
	window.CODE_SNIPPETS_MANAGE?.isSafeModeActive
		? <Notice type="error">
			<p>
				<strong>{__('Warning:', 'code-snippets')}</strong>{'\n'}
				{__('Safe mode is active and snippets will not execute!', 'code-snippets')}{'\n'}

				{window.CODE_SNIPPETS?.safeModeRequested
					? createInterpolateElement(
						__('It was turned on for this visit with <code>snippets-safe-mode</code> in the address. <a>Leave safe mode</a>.', 'code-snippets'),
						{
							code: <code />,
							// eslint-disable-next-line jsx-a11y/anchor-has-content, jsx-a11y/control-has-associated-label
							a: <a href={getUrlWithoutSafeMode()} />
						}
					)
					: createInterpolateElement(
						__('Remove the <code>CODE_SNIPPETS_SAFE_MODE</code> constant from <code>wp-config.php</code> file to turn off safe mode.', 'code-snippets'),
						{
							code: <code />
						}
					)}{'\n'}

				<a href="https://codesnippets.pro/doc/safe-mode" target="_blank" rel="noreferrer">
					{__('Read more', 'code-snippets')}
				</a>
			</p>
		</Notice>
		: null

const SnippetsTableInner = () => {
	const { translate } = useTranslationPreview()
	const { snippetView, setSnippetView } = useSnippetView()
	const { currentType } = useSnippetsFilters()

	return (
		<>
			<ScreenMetaSlot />

			<div className="snippets-page-header">
				<h1>{translate(__('My Local Snippets', 'code-snippets'))}</h1>
				<a href={getSnippetAddNewUrl(currentType)} className="button button-primary">
					{translate(__('Add Snippet', 'code-snippets'))}
				</a>
			</div>

			<hr className="wp-header-end" />

			<SafeModeNotice />

			<WithFilteredSnippetsContext>
				<SnippetsListTable snippetView={snippetView} setSnippetView={setSnippetView} />
			</WithFilteredSnippetsContext>
		</>
	)
}

export const SnippetsTable: React.FC = () =>
	<WithRestAPIContext>
		<WithSnippetsAPIContext>
			<WithSnippetsListContext>
				<WithSnippetsTableFilters>
					<SnippetsTableInner />
				</WithSnippetsTableFilters>
			</WithSnippetsListContext>
		</WithSnippetsAPIContext>
	</WithRestAPIContext>
