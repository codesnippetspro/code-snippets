import React from 'react'
import type { SVGProps } from 'react'

export const DotIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor" {...props}>
		<circle cx="5" cy="5" r="5" />
	</svg>
