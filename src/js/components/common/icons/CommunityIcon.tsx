import React from 'react'
import type { SVGProps } from 'react'

export const CommunityIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" {...props}>
		<circle cx="9" cy="7.5" r="3.5" />
		<path d="M2 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1M16 4.2a3.5 3.5 0 0 1 0 6.6M18 14.1a5 5 0 0 1 4 4.9v1" />
	</svg>
