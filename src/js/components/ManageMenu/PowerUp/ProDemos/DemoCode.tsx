import React from 'react'

export type TokenKind = 'selector' | 'property' | 'value' | 'string' | 'keyword' | 'function' | 'comment' | 'variable'

/** A piece of a demo snippet's code: plain text, or text coloured as one kind of token. */
export type CodePiece = string | [TokenKind, string]

export interface DemoCodeProps {
	language: string
	code: CodePiece[]

	/** Whether the code has just been applied, which lights the window up. */
	applied?: boolean
}

/**
 * A demo snippet's code in a small editor window. Code reads left to right in every language.
 */
export const DemoCode: React.FC<DemoCodeProps> = ({ language, code, applied = false }) =>
	<div className={`cs-pro-demo__code${applied ? ' cs-pro-demo__code--applied' : ''}`} dir="ltr">
		<div className="cs-pro-demo__code-bar" aria-hidden="true">
			<span className="cs-pro-demo__code-dots"><i /><i /><i /></span>
			<span className="cs-pro-demo__code-language">{language}</span>
		</div>
		<pre>
			<code>
				{code.map((piece, index) => 'string' === typeof piece
					? piece
					: <span key={index} className={`cs-pro-demo__token cs-pro-demo__token--${piece[0]}`}>{piece[1]}</span>)}
			</code>
		</pre>
	</div>

export const prefersReducedMotion = (): boolean =>
	window.matchMedia('(prefers-reduced-motion: reduce)').matches

export interface DemoStageProps {

	/** Whether the person has run the demo snippet. */
	ran: boolean
}
