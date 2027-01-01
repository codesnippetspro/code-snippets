import React from 'react'
import type { SVGProps } from 'react'

export const WarningIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M12 3 2 21h20ZM12 10v4m0 3v.25" />
	</svg>
