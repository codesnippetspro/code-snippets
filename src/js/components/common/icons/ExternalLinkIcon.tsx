import React from 'react'
import type { SVGProps } from 'react'

export const ExternalLinkIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg
		width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"
		fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"
		{...props}
	>
		<path d="M14 4h6v6M20 4l-9 9M10 5H4v15h15v-6" />
	</svg>
