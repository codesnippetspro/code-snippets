import { __ } from '@wordpress/i18n'
import React, { useEffect, useState } from 'react'
import { AiAgentIcon } from '../../../common/icons/AiAgentIcon'
import { DEMO_PLAN, DEMO_PROMPT } from '../../AiAgentDemo/demoScript'
import { prefersReducedMotion } from './DemoCode'
import type { DemoStageProps } from './DemoCode'

/** How far the reply has got: the prompt sent, the agent thinking, its reply, then each part of its plan. */
type Phase = 'idle' | 'thinking' | 'reply' | 'plan'

const REPLY_AFTER = 1100

const PLAN_AFTER = 1900

const PHASE_DELAYS: [Phase, number][] = [['thinking', 0], ['reply', REPLY_AFTER], ['plan', PLAN_AFTER]]

/**
 * The AI Agent answering a ready-made prompt with a plan of two snippets, as the real agent does.
 */
export const AiAgentStage: React.FC<DemoStageProps> = ({ ran }) => {
	const [phase, setPhase] = useState<Phase>('idle')

	useEffect(() => {
		if (!ran) {
			setPhase('idle')
			return undefined
		}

		if (prefersReducedMotion()) {
			setPhase('plan')
			return undefined
		}

		const timers = PHASE_DELAYS.map(([next, delay]) => window.setTimeout(() => setPhase(next), delay))
		return () => timers.forEach(timer => window.clearTimeout(timer))
	}, [ran])

	return (
		<div className="cs-pro-demo__chat" aria-live="polite">
			{'idle' === phase
				? <div className="cs-pro-demo__prompt">
					<span className="cs-pro-demo__prompt-label">{__('Ask the AI Agent', 'code-snippets')}</span>
					<p>{DEMO_PROMPT}<span className="cs-pro-demo__caret" aria-hidden="true" /></p>
				</div>
				: <p className="cs-pro-demo__bubble cs-pro-demo__bubble--you">{DEMO_PROMPT}</p>}

			{'thinking' === phase &&
				<p className="cs-pro-demo__bubble cs-pro-demo__bubble--agent">
					<span className="screen-reader-text">{__('The AI Agent is thinking.', 'code-snippets')}</span>
					<span className="cs-pro-demo__typing" aria-hidden="true"><b /><b /><b /></span>
				</p>}

			{('reply' === phase || 'plan' === phase) &&
				<div className="cs-pro-demo__bubble cs-pro-demo__bubble--agent">
					<span className="cs-pro-demo__agent" aria-hidden="true"><AiAgentIcon width="16" height="16" /></span>
					<div>
						<strong>{DEMO_PLAN.title}</strong>
						<p>{__('Two snippets keep the markup and the styling apart, so you can restyle the banner later.', 'code-snippets')}</p>
						{'plan' === phase &&
							<ul className="cs-pro-demo__plan">
								{DEMO_PLAN.parts.map(part =>
									<li key={part.name}>
										<span className={`cs-pro-demo__badge cs-pro-demo__badge--${part.language}`}>
											{part.language.toUpperCase()}
										</span>
										{part.name}
									</li>)}
							</ul>}
					</div>
				</div>}
		</div>
	)
}
