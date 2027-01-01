import React from 'react'
import type { SVGProps } from 'react'

export const CheckIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M4 12l5 5L20 6" />
	</svg>
