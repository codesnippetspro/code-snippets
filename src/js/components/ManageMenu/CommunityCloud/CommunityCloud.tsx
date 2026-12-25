import { __, sprintf } from '@wordpress/i18n'
import React from 'react'
import { WithRestAPIContext } from '../../../hooks/useRestAPI'
import { useSnippetView } from '../../../hooks/useSnippetView'
import { isLicensed } from '../../../utils/screen'
import { ScreenMetaSlot } from '../../common/ScreenMetaSlot'
import { getTabFromQuery } from '../../common/SubnavTabs'
import { WithCloudSnippetDownloadsContext } from '../../common/cloud/WithCloudSnippetDownloadsContext'
import { UpsellPage } from '../../common/UpsellDialog'
import { WithCloudSearchContext } from './WithCloudSearchContext'
import { CloudSearch } from './CloudSearch'
import type { SubnavTab } from '../../common/SubnavTabs'

const TAB_QUERY_PARAM = 'tab'

const TABS: SubnavTab<'snippets' | 'bundles'>[] = [
	{
		name: 'snippets',
		label: __('Snippets', 'code-snippets')
	},
	{
		name: 'bundles',
		label: __('Bundles', 'code-snippets'),
		pro: true
	}
]

const CommunityCloudInner = () => {
	const currentTab = getTabFromQuery(TABS, TAB_QUERY_PARAM)
	const { snippetView, setSnippetView } = useSnippetView()

	return (
		<>
			<ScreenMetaSlot hidden={'bundles' === currentTab.name} />

			{(!currentTab.pro || isLicensed()) && (
				<>
					<div className="snippets-page-header">
						<h1>{
							// translators: %s: label of the currently selected community cloud tab.
							sprintf(__('Community Cloud %s', 'code-snippets'), currentTab.label)}</h1>
					</div>

					<hr className="wp-header-end" />

					<p className="snippets-page-description">
						{__('Search the community cloud and download user-shared snippets directly to your site.', 'code-snippets')}
					</p>
				</>)}

			{(() => {
				switch (currentTab.name) {
					case 'snippets':
						return <CloudSearch snippetView={snippetView} setSnippetView={setSnippetView} />

					case 'bundles':
						return <UpsellPage />
				}
			})()}
		</>
	)
}

export const CommunityCloud = () =>
	<WithRestAPIContext>
		<WithCloudSnippetDownloadsContext>
			<WithCloudSearchContext>
				<CommunityCloudInner />
			</WithCloudSearchContext>
		</WithCloudSnippetDownloadsContext>
	</WithRestAPIContext>
