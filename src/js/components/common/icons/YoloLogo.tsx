import React, { useId } from 'react'
import type { SVGProps } from 'react'

/**
 * YOLO's Y mark, in its orange to purple gradient.
 */
export const YoloLogo: React.FC<SVGProps<SVGSVGElement>> = props => {
	// Colons from useId() are not safe in a url() reference.
	const gradientId = `cs-yolo-logo-${useId().replace(/:/g, '')}`

	return (
		<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" {...props}>
			<defs>
				<linearGradient id={gradientId} gradientUnits="userSpaceOnUse" x1="4" y1="12" x2="20" y2="12">
					<stop offset="0" stopColor="#fc7101" />
					<stop offset="0.4" stopColor="#fe6210" />
					<stop offset="0.55" stopColor="#ff4848" />
					<stop offset="0.67" stopColor="#e1049e" />
					<stop offset="0.82" stopColor="#9200ac" />
					<stop offset="1" stopColor="#5b01a6" />
				</linearGradient>
			</defs>
			<path
				d="M4.8 5.3L12.4 14.6M19.1 4.8L9.2 19.3"
				fill="none"
				stroke={`url(#${gradientId})`}
				strokeWidth="5"
				strokeLinecap="round"
			/>
		</svg>
	)
}
