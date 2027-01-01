import React from 'react'
import classnames from 'classnames'
import { CloudIcon } from './icons/CloudIcon'
import { GridIcon } from './icons/GridIcon'
import { SearchIcon } from './icons/SearchIcon'
import { ShuffleIcon } from './icons/ShuffleIcon'
import type { ReactNode } from 'react'
import type { SnippetType } from '../../types/Snippet'

export type BadgeName = SnippetType | 'core' | 'pro' | 'ai' | 'cloud' | 'bundles' | 'cloud_search' | 'beta'
	| 'neutral'

const badgeIcons: Partial<Record<BadgeName, React.ReactElement>> = {
	cond: <ShuffleIcon width="18" height="18" aria-hidden="true" />,
	cloud: <CloudIcon width="18" height="18" aria-hidden="true" />,
	bundles: <GridIcon width="18" height="18" aria-hidden="true" />,
	cloud_search: <SearchIcon width="18" height="18" aria-hidden="true" />
}

export interface BadgeProps {
	name: BadgeName
	small?: boolean
	inverted?: boolean
	children?: ReactNode
}

export const Badge: React.FC<BadgeProps> = ({ name, small, inverted, children }) =>
	<span className={classnames('badge', `${name}-badge`, { 'small-badge': small, 'inverted-badge': inverted })}>
		{badgeIcons[name] ?? children ?? name}
	</span>
