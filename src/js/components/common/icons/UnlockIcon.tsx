import React from 'react'
import type { SVGProps } from 'react'

export const UnlockIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0M12 14v3" />
	</svg>
