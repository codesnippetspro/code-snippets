import React from 'react'
import type { SVGProps } from 'react'

export const ToolsIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M14 4a6 6 0 0 0-3 7l-8 8 2 2 8-8a6 6 0 0 0 8-7l-4 4-3-3 4-4q-2-1-4 1Z" />
	</svg>
