import React from 'react'
import type { SVGProps } from 'react'

export const BundlesIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="24" height="24" viewBox="0 0 24 24" fill="none" {...props}>
		<path
			d="m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
	</svg>
