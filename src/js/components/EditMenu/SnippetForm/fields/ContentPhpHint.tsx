import React from 'react'
import { __ } from '@wordpress/i18n'
import { useSnippetForm } from '../WithSnippetFormContext'

// Open tags PHP recognises on every server: short open tags depend on the server's settings and are left out.
const PHP_OPEN_TAG = /<\?(?:php(?:\s|$)|=)/i

export const ContentPhpHint: React.FC = () => {
	const { snippet, isReadOnly } = useSnippetForm()

	return 'content' === snippet.scope && snippet.id && !snippet.run_php && PHP_OPEN_TAG.test(snippet.code)
		? <div className="notice notice-warning inline code-snippets-notice snippet-content-php-hint" role="status">
			<p>
				{__('This snippet contains PHP, but "Evaluate PHP code" is turned off, so the PHP is left out when the snippet is shown.', 'code-snippets')}
				{isReadOnly
					? null
					: <>
						<br />
						{__('Turn it on in Shortcode: See options.', 'code-snippets')}
					</>}
			</p>
		</div>
		: null
}
