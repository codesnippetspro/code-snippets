import { __ } from '@wordpress/i18n'
import React, { useId, useState } from 'react'
import { PromptActions } from './PromptActions'
import { getPromptForSite } from './PromptCards'
import type { OpenInAppController } from './useOpenInApp'

const MAX_LENGTH = 2000

/**
 * A request of the user's own, to open in their AI app or copy.
 */
export const AskYourAi: React.FC<{ siteUrl: string, openIn: OpenInAppController }> = ({ siteUrl, openIn }) => {
	const headingId = useId()
	const fieldId = useId()
	const [request, setRequest] = useState('')
	const trimmed = request.trim()

	return (
		<section className="cs-connect-ai-section" aria-labelledby={headingId}>
			<h3 id={headingId} className="cs-connect-ai-section__heading">
				<label htmlFor={fieldId}>{__('Ask your AI', 'code-snippets')}</label>
			</h3>

			<div className="cs-connect-ai-card cs-connect-ai-ask">
				<textarea
					id={fieldId}
					aria-labelledby={headingId}
					className="cs-connect-ai-ask__field"
					rows={3}
					maxLength={MAX_LENGTH}
					placeholder={__('Ask your AI to…', 'code-snippets')}
					value={request}
					onChange={event => setRequest(event.target.value)}
				/>

				<PromptActions
					prompt={getPromptForSite(trimmed, siteUrl)}
					openIn={openIn}
					disabled={!trimmed}
					context={__('your request', 'code-snippets')}
				/>
			</div>
		</section>
	)
}
