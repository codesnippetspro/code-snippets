import React from 'react'
import type { SVGProps } from 'react'

export const SecureIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M11.46 20.846A12 12 0 0 1 3.5 6A12 12 0 0 0 12 3a12 12 0 0 0 8.5 3a12 12 0 0 1-.09 7.06M15 19l2 2l4-4" />
	</svg>
