import React from 'react'
import type { SVGProps } from 'react'

export const ExpandIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="18" height="18" viewBox="0 0 18 18" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path
			d="M12 3H15M15 3V6M15 3L10.5 7.5M6 15H3M3 15V12M3 15L7.5 10.5M12 15H15M15 15V12M15 15L10.5 10.5M6 3H3M3 3V6M3 3L7.5 7.5"
		/>
	</svg>
