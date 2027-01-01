import React from 'react'
import type { SVGProps } from 'react'

export const GridIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z" />
	</svg>
