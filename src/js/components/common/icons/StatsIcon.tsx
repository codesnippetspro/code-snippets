import React from 'react'
import type { SVGProps } from 'react'

export const StatsIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" {...props}>
		<path
			d="M4 20V11M10 20V5M16 20v-8M21 20H3"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
	</svg>
