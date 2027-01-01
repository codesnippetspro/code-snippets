import React from 'react'
import type { SVGProps } from 'react'

export const AwardIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12ZM8 14l-2 8 6-3 6 3-2-8" />
	</svg>
