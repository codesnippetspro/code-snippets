import React from 'react'
import type { SVGProps } from 'react'

export const RestoreIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M8 4 3 9l5 5M3 9h12a5 5 0 0 1 0 10H9" />
	</svg>
