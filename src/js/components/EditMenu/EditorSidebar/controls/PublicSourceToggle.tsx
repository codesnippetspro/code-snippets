import React, { useId } from 'react'
import { __ } from '@wordpress/i18n'
import { useSnippetForm } from '../../SnippetForm/WithSnippetFormContext'
import { Tooltip } from '../../../common/Tooltip'

export const PublicSourceToggle: React.FC = () => {
	const { snippet, setSnippet, isReadOnly, isWorking } = useSnippetForm()
	const inputId = useId()
	const labelId = useId()
	const helpId = useId()

	return (
		<div className="snippet-public-source inline-form-field">
			<label htmlFor={inputId} id={labelId}>
				{__('Show this code publicly', 'code-snippets')}
			</label>

			<Tooltip inline end id={helpId} className="public-source-tooltip">
				{__('Allows this snippet\'s code to be displayed on your site with the source shortcode or block. Keep it off for snippets that contain keys or passwords.', 'code-snippets')}
			</Tooltip>

			<input
				id={inputId}
				type="checkbox"
				className="switch"
				checked={snippet.public_source}
				disabled={isReadOnly || isWorking}
				aria-labelledby={labelId}
				aria-describedby={helpId}
				onChange={event => {
					const { checked } = event.target
					setSnippet(previous => ({ ...previous, public_source: checked }))
				}}
			/>
		</div>
	)
}
