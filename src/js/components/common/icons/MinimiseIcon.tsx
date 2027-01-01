import React from 'react'
import type { SVGProps } from 'react'

export const MinimiseIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="18" height="18" viewBox="0 0 18 18" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path
			d="M3.75 6.75H6.75M6.75 6.75V3.75M6.75 6.75L2.25 2.25M3.75 11.25H6.75M6.75 11.25V14.25M6.75 11.25L2.25 15.75M14.25 6.75H11.25M11.25 6.75V3.75M11.25 6.75L15.75 2.25M14.25 11.25H11.25M11.25 11.25V14.25M11.25 11.25L15.75 15.75"
		/>
	</svg>
