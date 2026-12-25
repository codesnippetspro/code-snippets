import React from 'react'
import type { SVGProps } from 'react'

export const HelpIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" {...props}>
		<circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="1.8" />
		<path
			d="M9.5 9.25a2.5 2.5 0 1 1 3.5 2.3c-.6.27-1 .87-1 1.53v.42"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
		<circle cx="12" cy="16.75" r="1.1" fill="currentColor" />
	</svg>
