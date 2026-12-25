import { __ } from '@wordpress/i18n'
import React, { useState } from 'react'
import { DemoCode } from './DemoCode'
import type { DemoStageProps } from './DemoCode'

const RADII = [
	{ value: '0', label: __('Square', 'code-snippets') },
	{ value: '8px', label: __('Rounded', 'code-snippets') },
	{ value: '999px', label: __('Pill', 'code-snippets') }
]

/**
 * A CSS snippet that rounds a button. Once it has run, picking another value restyles the button straight away.
 */
export const CssStage: React.FC<DemoStageProps> = ({ ran }) => {
	const [radius, setRadius] = useState('999px')

	return (
		<>
			<DemoCode
				language="css"
				applied={ran}
				code={[['selector', '.wp-block-button__link'], ' {\n  ', ['property', 'border-radius'], ': ', ['value', radius], ';\n}']}
			/>

			<div className="cs-pro-demo__choices" role="group" aria-label={__('Corner style', 'code-snippets')}>
				{RADII.map(({ value, label }) =>
					<button key={value} type="button" aria-pressed={value === radius} onClick={() => setRadius(value)}>
						{label}
					</button>)}
			</div>

			<div className="cs-pro-demo__compare">
				<span>{__('Before', 'code-snippets')}</span>
				<span className="cs-pro-demo__sample">{__('Buy now', 'code-snippets')}</span>
				<span className="cs-pro-demo__compare-arrow" aria-hidden="true">→</span>
				<span className="cs-pro-demo__sample cs-pro-demo__sample--after" style={ran ? { borderRadius: radius } : undefined}>
					{__('Buy now', 'code-snippets')}
				</span>
				<span>{__('After', 'code-snippets')}</span>
			</div>
		</>
	)
}
