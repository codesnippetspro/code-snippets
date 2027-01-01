import React from 'react'
import type { SVGProps } from 'react'

export const CodeIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M7 7l-5 5 5 5M17 7l5 5-5 5M14 4l-4 16" />
	</svg>
