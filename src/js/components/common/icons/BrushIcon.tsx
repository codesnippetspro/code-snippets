import React from 'react'
import type { SVGProps } from 'react'

export const BrushIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M9 13 19 3a2 2 0 0 1 3 3L12 16ZM9 13c-6 0-3 6-7 7 5 2 10 0 10-4" />
	</svg>
