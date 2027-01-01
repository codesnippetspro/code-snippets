import React from 'react'
import type { SVGProps } from 'react'

export const DashboardIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M3 18a10 10 0 1 1 18 0ZM12 14l5-6" />
	</svg>
