import { __ } from '@wordpress/i18n'
import React from 'react'
import { buildUrl } from '../../../utils/urls'
import { AiAgentIcon } from '../../common/icons/AiAgentIcon'
import { BlueprintIcon } from '../../common/icons/BlueprintIcon'
import { CloudIcon } from '../../common/icons/CloudIcon'
import { LibraryIcon } from '../../common/icons/LibraryIcon'
import { SnippetsIcon } from '../../common/icons/SnippetsIcon'
import { UnifiedSnippetsIcon } from '../../common/icons/UnifiedSnippetsIcon'
import { ExternalLink } from '../ConnectAi/SetupSteps'
import type { PowerUpButton, PowerUpProData } from '../../../types/PowerUp'

export interface ProItemBodyProps {
	data: PowerUpProData
	button: PowerUpButton | null
}

const features = [
	{ label: __('Cloud Library', 'code-snippets'), Icon: LibraryIcon, query: { subpage: 'cloud-library' } },
	{ label: __('Backup & Sync', 'code-snippets'), Icon: CloudIcon, query: { subpage: 'cloud-library' } },
	{ label: __('Unified Snippets', 'code-snippets'), Icon: UnifiedSnippetsIcon, query: { subpage: 'unified-snippets' } },
	{ label: __('AI Agent', 'code-snippets'), Icon: AiAgentIcon, query: { subpage: 'ai-agent' } },
	{ label: __('Blueprints', 'code-snippets'), Icon: BlueprintIcon, query: { subpage: 'blueprints' } },
	{ label: __('Conditions', 'code-snippets'), Icon: () => <span className="dashicons dashicons-randomize" />, query: { type: 'cond' } }
]

const ProFeatures = () => {
	const manage = window.CODE_SNIPPETS?.urls.manage

	return (
		<nav className="cs-pro__grid" aria-label={__('Pro features', 'code-snippets')}>
			{features.map(({ label, Icon, query }) =>
				<a key={label} className="cs-pro__tile" href={buildUrl(manage, query)}>
					<span aria-hidden="true"><Icon /></span>
					{label}
				</a>)}
			<ExternalLink className="cs-pro__tile" url="https://codesnippets.pro/doc/cloud-bundles/">
				<span aria-hidden="true"><span className="dashicons dashicons-archive" /></span>
				{__('Bundles', 'code-snippets')}
			</ExternalLink>
			<ExternalLink className="cs-pro__tile" url="https://codesnippets.pro/doc/snippet-revisions/">
				<span aria-hidden="true"><span className="dashicons dashicons-backup" /></span>
				{__('Revision History', 'code-snippets')}
			</ExternalLink>
			<a className="cs-pro__tile" href={buildUrl(manage, { type: 'css' })}>
				<span aria-hidden="true"><SnippetsIcon /></span>
				{__('All snippet types', 'code-snippets')}
			</a>
		</nav>
	)
}

export const ProItemBody: React.FC<ProItemBodyProps> = ({ data, button }) =>
	<div className="cs-connect-ai cs-pro">
		<ProFeatures />
		<div className="cs-pro__offer">
			<strong>{data.offer || __('25% off for existing users', 'code-snippets')}</strong>
			<p>{data.offerNote || __('Renews annually at the regular price.', 'code-snippets')}</p>
			{button &&
				<ExternalLink className="cs-pro__button" url={button.url}>
					{button.label}
					<span className="dashicons dashicons-external" aria-hidden="true" />
				</ExternalLink>}
			<ExternalLink className="cs-pro__button cs-pro__button--secondary" url={data.urls.learn}>
				{__('Learn more', 'code-snippets')}
				<span className="dashicons dashicons-external" aria-hidden="true" />
			</ExternalLink>
		</div>
	</div>
