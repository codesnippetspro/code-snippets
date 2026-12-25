import { __ } from '@wordpress/i18n'
import React, { useEffect, useState } from 'react'
import { DemoCode } from './DemoCode'
import type { CodePiece, DemoStageProps } from './DemoCode'

const COPIED_FOR = 1800

const CODE: CodePiece[] = [
	['variable', 'document'], '.', ['function', 'querySelector'], '(', ['string', "'.coupon button'"], ')\n  .',
	['function', 'addEventListener'], '(', ['string', "'click'"], ', ', ['variable', 'event'], ' => {\n    ',
	['variable', 'event'], '.target.textContent = ', ['string', "'Copied!'"], '\n  })'
]

/**
 * A JavaScript snippet that makes a coupon's button respond. Until it has run, the button does nothing.
 */
export const JsStage: React.FC<DemoStageProps> = ({ ran }) => {
	const [status, setStatus] = useState<'waiting' | 'idle' | 'nothing' | 'copied'>('waiting')

	useEffect(() => {
		setStatus(ran ? 'idle' : 'waiting')
	}, [ran])

	useEffect(() => {
		if ('copied' !== status && 'nothing' !== status) {
			return undefined
		}

		const timer = window.setTimeout(() => setStatus(ran ? 'idle' : 'waiting'), COPIED_FOR)
		return () => window.clearTimeout(timer)
	}, [status, ran])

	return (
		<>
			<DemoCode language="js" applied={ran} code={CODE} />

			<div className="cs-pro-demo__coupon">
				<span className="cs-pro-demo__coupon-code">SAVE25</span>
				<button
					type="button"
					className={'copied' === status ? 'cs-pro-demo__coupon-button--done' : undefined}
					onClick={() => setStatus(ran ? 'copied' : 'nothing')}
				>
					{'copied' === status ? __('Copied!', 'code-snippets') : __('Copy code', 'code-snippets')}
				</button>
			</div>

			<p className="cs-pro-demo__hint" role="status">
				{'waiting' === status && __('Click Copy code: nothing happens until the snippet runs.', 'code-snippets')}
				{'nothing' === status && __('Nothing happened. Run the snippet first.', 'code-snippets')}
				{'idle' === status && __('The snippet is running. Click Copy code now.', 'code-snippets')}
				{'copied' === status && __('The snippet answered the click.', 'code-snippets')}
			</p>
		</>
	)
}
