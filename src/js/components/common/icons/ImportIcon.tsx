import React from 'react'
import type { SVGProps } from 'react'

export const ImportIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" {...props}>
		<path
			d="M12 4v11M7 10.5l5 5 5-5M4 20h16"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
	</svg>
