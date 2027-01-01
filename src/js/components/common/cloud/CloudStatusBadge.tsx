import React from 'react'
import { __ } from '@wordpress/i18n'
import { CloudStatus } from '../../../types/schema/CloudSnippetSchema'
import { DotIcon } from '../icons/DotIcon'

interface StatusConfig {
	label: () => string
	badge: string
	color: string
}

const STATUS_CONFIG: Record<CloudStatus, StatusConfig | undefined> = {
	[CloudStatus.Public]: {
		label: () => __('Public', 'code-snippets'),
		badge: 'public',
		color: '#64baba'
	},
	[CloudStatus.Private]: {
		label: () => __('Private', 'code-snippets'),
		badge: 'private',
		color: '#cc96fb'
	},
	[CloudStatus.Unverified]: {
		label: () => __('Unverified', 'code-snippets'),
		badge: 'failure',
		color: '#ea835e'
	},
	[CloudStatus.AI_Verified]: {
		label: () => __('AI Verified', 'code-snippets'),
		badge: 'info',
		color: '#1cabcf'
	},
	[CloudStatus.Pro_Verified]: {
		label: () => __('Pro Verified', 'code-snippets'),
		badge: 'success',
		color: '#41a269'
	}
}

export const getCloudStatusLabel = (status: CloudStatus): string =>
	STATUS_CONFIG[status]?.label() ?? __('Unknown', 'code-snippets')

export interface CloudStatusBadgeProps {
	status: CloudStatus
}

export const CloudStatusIndicator: React.FC<CloudStatusBadgeProps> = ({ status }) =>
	<span className="cloud-snippet-status">
		<DotIcon fill={STATUS_CONFIG[status]?.color ?? 'currentColor'} aria-hidden="true" />
		{getCloudStatusLabel(status)}
	</span>

export const CloudStatusBadge: React.FC<CloudStatusBadgeProps & { label?: string }> = ({ status, label }) =>
	<span className={`badge ${STATUS_CONFIG[status]?.badge ?? 'neutral'}-badge`}>
		{label ?? getCloudStatusLabel(status)}
	</span>
