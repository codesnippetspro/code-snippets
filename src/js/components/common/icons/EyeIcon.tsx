import React from 'react'
import type { SVGProps } from 'react'

export const EyeIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M2 12Q12-4 22 12 12 28 2 12ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" />
	</svg>
