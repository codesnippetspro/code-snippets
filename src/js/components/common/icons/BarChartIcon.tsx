import React from 'react'
import type { SVGProps } from 'react'

export const BarChartIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M5 20V10h3v10zm6 0V4h3v16zm6 0v-7h3v7z" />
	</svg>
