import { __ } from '@wordpress/i18n'
import React, { useId, useState } from 'react'
import { DemoCode } from './DemoCode'
import type { CodePiece, DemoStageProps } from './DemoCode'

const COLOURS = [
	{ value: '#006b70', label: __('Green', 'code-snippets') },
	{ value: '#d46f4d', label: __('Orange', 'code-snippets') },
	{ value: '#12293f', label: __('Navy', 'code-snippets') }
]

const escapePhpString = (value: string): string =>
	value.replace(/\\/g, '\\\\').replace(/'/g, "\\'")

const PLACEHOLDER = __('Fill in the blueprint, then generate the snippet.', 'code-snippets')

const buildCode = (message: string, colour: string): CodePiece[] => [
	['function', 'add_action'], '( ', ['string', "'wp_body_open'"], ', ', ['keyword', 'function'], ' () {\n  ',
	['function', 'printf'], '(\n    ', ['string', '\'<div style="background:%s">%s</div>\''], ',\n    ',
	['string', `'${colour}'`], ',\n    ', ['function', 'esc_html'], '( ', ['string', `'${escapePhpString(message)}'`], ' )\n  );\n} );'
]

/**
 * An "Announcement bar" blueprint: two fields that write a PHP snippet. Once it has run, the code follows every change.
 */
export const BlueprintStage: React.FC<DemoStageProps> = ({ ran }) => {
	const messageId = useId()
	const [message, setMessage] = useState(() => __('Summer sale ends Sunday', 'code-snippets'))
	const [colour, setColour] = useState(COLOURS[0].value)

	return (
		<>
			<div className="cs-pro-demo__form">
				<span className="cs-pro-demo__form-title">{__('Blueprint: Announcement bar', 'code-snippets')}</span>
				<label htmlFor={messageId}>{__('Message', 'code-snippets')}</label>
				<input id={messageId} type="text" value={message} maxLength={60} onChange={event => setMessage(event.target.value)} />
				<div className="cs-pro-demo__swatches" role="radiogroup" aria-label={__('Colour', 'code-snippets')}>
					{COLOURS.map(({ value, label }) =>
						<button
							key={value}
							type="button"
							role="radio"
							aria-checked={value === colour}
							aria-label={label}
							style={{ background: value }}
							onClick={() => setColour(value)}
						/>)}
				</div>
			</div>

			{ran
				? <>
					<DemoCode language="php" applied code={buildCode(message, colour)} />
					<div className="cs-pro-demo__bar" style={{ background: colour }}>{message}</div>
				</>
				: <DemoCode language="php" code={[['comment', `// ${PLACEHOLDER}`]]} />}
		</>
	)
}
