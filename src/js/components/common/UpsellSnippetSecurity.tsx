import { ExternalLink } from '@wordpress/components'
import { createInterpolateElement } from '@wordpress/element'
import { __, sprintf } from '@wordpress/i18n'
import React, { useState } from 'react'
import { shouldShowSecurityUpsell } from '../../utils/screen'
import { CloseIcon } from './icons/CloseIcon'
import { Badge } from './Badge'
import { Button } from './Button'
import { SecureIcon } from './icons/SecureIcon'

export const UpsellSnippetSecurity = () => {
	const [isDismissed, setIsDismissed] = useState(false)

	if (isDismissed || !shouldShowSecurityUpsell()) {
		return null
	}

	return <section aria-labelledby="snippet-security-heading">
		<div className="code-snippets-security-heading">
			<h2 id="snippet-security-heading">{__('Security Scan', 'code-snippets')}</h2>
			<Badge name="pro" small>{__('Pro', 'code-snippets')}</Badge>
		</div>
		<div className="code-snippets-upsell-banner code-snippets-security-upsell">
			<SecureIcon color="var(--cs-color-success-text)" />
			<p>{createInterpolateElement(
				sprintf(
					// translators: %1$s and %2$s mark the start and end of bold text.
					__('Unlock %1$sautomatic security scans%2$s. Check for %1$spotential security risks%2$s every time you save your snippets.', 'code-snippets'),
					'<strong>',
					'</strong>'
				),
				{ strong: <strong /> }
			)}</p>
			<ExternalLink className="button" href="https://codesnippets.pro/pricing/" rel="noopener noreferrer">
				{__('Get Started', 'code-snippets')}
			</ExternalLink>
			<Button small link onClick={() => setIsDismissed(true)} aria-label={__('Dismiss security scan upsell', 'code-snippets')}>
				<CloseIcon aria-hidden="true" />
			</Button>
		</div>
	</section>
}
