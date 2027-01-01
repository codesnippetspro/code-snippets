import React from 'react'
import type { SVGProps } from 'react'

export const GlobeIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3 12h18M12 3q-8 9 0 18 8-9 0-18Z" />
	</svg>
