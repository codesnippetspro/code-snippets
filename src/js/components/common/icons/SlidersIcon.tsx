import React from 'react'
import type { SVGProps } from 'react'

export const SlidersIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M3 7h5m4 0h9M3 17h9m4 0h5M8 4h4v6H8zM12 14h4v6h-4z" />
	</svg>
