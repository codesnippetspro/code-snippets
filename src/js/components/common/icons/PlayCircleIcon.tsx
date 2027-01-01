import React from 'react'
import type { SVGProps } from 'react'

export const PlayCircleIcon: React.FC<SVGProps<SVGSVGElement>> = props =>
	<svg width="28" height="28" viewBox="0 0 28 28" fill="currentColor" {...props}>
		<circle cx="14" cy="14" r="13" fill="none" stroke="currentColor" strokeWidth="1.8" />
		<path d="M10.5 5.5 20.5 14l-10 8.5z" />
	</svg>
