import React, { useId } from 'react'
import { CheckboxControl } from '@wordpress/components'
import { __ } from '@wordpress/i18n'
import { useSnippetForm } from '../../SnippetForm/WithSnippetFormContext'
import type { Snippet } from '../../../../types/Snippet'

type DisplaySetting = 'public_source' | 'run_php' | 'process_shortcodes'

interface DisplaySettingControlProps {
	setting: DisplaySetting
	label: string
	help: string
}

const DisplaySettingControl: React.FC<DisplaySettingControlProps> = ({ setting, label, help }) => {
	const { snippet, setSnippet, isReadOnly, isWorking } = useSnippetForm()

	return (
		<CheckboxControl
			__nextHasNoMarginBottom
			label={label}
			help={help}
			checked={snippet[setting]}
			disabled={isReadOnly || isWorking}
			onChange={value => setSnippet((previous: Snippet) => ({ ...previous, [setting]: value }))}
		/>
	)
}

export const SnippetDisplaySettings: React.FC = () => {
	const { snippet } = useSnippetForm()
	const headingId = useId()

	return (
		<div className="snippet-display-settings" role="group" aria-labelledby={headingId}>
			<strong id={headingId} className="snippet-display-settings-heading">{__('Display', 'code-snippets')}</strong>

			<DisplaySettingControl
				setting="public_source"
				label={__('Show this code publicly', 'code-snippets')}
				help={__('Allows this snippet\'s code to be displayed on your site with the source shortcode or block. Keep it off for snippets that contain keys or passwords.', 'code-snippets')}
			/>

			{'content' === snippet.scope && <>
				<DisplaySettingControl
					setting="run_php"
					label={__('Run PHP', 'code-snippets')}
					help={__('Runs the PHP in this snippet when it is shown. When off, PHP is left out of the output.', 'code-snippets')}
				/>
				<DisplaySettingControl
					setting="process_shortcodes"
					label={__('Process shortcodes in the output', 'code-snippets')}
					help={__('Processes shortcodes written inside this snippet.', 'code-snippets')}
				/>
			</>}
		</div>
	)
}
