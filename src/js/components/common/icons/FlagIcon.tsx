import React from 'react'
import type { SVGProps } from 'react'

export const FlagIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M5 21V4c5-5 9 4 15 0v10c-6 4-10-5-15 0" />
	</svg>
