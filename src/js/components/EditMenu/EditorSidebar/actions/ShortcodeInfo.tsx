import  React, { useState } from 'react'
import { CheckboxControl, ExternalLink, Modal } from '@wordpress/components'
import { __ } from '@wordpress/i18n'
import { useSnippetForm } from '../../SnippetForm/WithSnippetFormContext'
import { SubmitSnippetAction } from '../../../../hooks/useSubmitSnippet'
import { Button } from '../../../common/Button'
import { CopyToClipboardButton } from '../../../common/CopyToClipboardButton'
import { SubmitButton } from '../../../common/SubmitButton'

type ShortcodeAtts = Record<string, unknown>

const buildShortcodeTag = (tag: string, atts: ShortcodeAtts): string =>
	`[${[
		tag,
		...Object.entries(atts)
			.filter(([, value]) => Boolean(value))
			.map(([att, value]) =>
				'boolean' === typeof value ? att : `${att}=${JSON.stringify(value)}`)
	].filter(Boolean).join(' ')}]`

const SHORTCODE_TAG = 'code_snippet'

const CLOSE_BUTTON_ID = 'code-snippets-shortcode-options-close'

interface ShortcodeOptions {
	format: boolean
}

type SnippetSettingOption = 'run_php' | 'process_shortcodes'

interface SnippetSettingCheckboxProps {
	setting: SnippetSettingOption
	label: string
	help: string
}

const SnippetSettingCheckbox: React.FC<SnippetSettingCheckboxProps> = ({ setting, label, help }) => {
	const { snippet, setSnippet, isReadOnly, isWorking } = useSnippetForm()

	return (
		<li>
			<CheckboxControl
				label={label}
				help={help}
				checked={snippet[setting]}
				disabled={isReadOnly || isWorking}
				onChange={value => setSnippet(previous => ({ ...previous, [setting]: value }))}
			/>
		</li>
	)
}

const ShortcodeDescription = () =>
	<p className="description">
		{__('Copy the below shortcode to insert this snippet into a post, page, or other content.', 'code-snippets')}{'\n'}
		{__('You can also use the Classic Editor button, Block editor (Pro) or Elementor widget (Pro).', 'code-snippets')}{'\n'}

		<ExternalLink
			href={__('https://codesnippets.pro/doc/inserting-content-snippets/', 'code-snippets')}
		>
			{__('Learn more', 'code-snippets')}
		</ExternalLink>
	</p>

const OPTION_LABELS: Record<keyof ShortcodeOptions, string> = {
	format: __('Add paragraphs and formatting', 'code-snippets')
}

const OPTION_DESCRIPTIONS: Record<keyof ShortcodeOptions, string> = {
	format: __('Wrap output in paragraphs and apply formatting.', 'code-snippets')
}

const ModalContent = () => {
	const { snippet, isReadOnly } = useSnippetForm()

	const [options, setOptions] = useState<ShortcodeOptions>(() => ({
		format: true
	}))

	const shortcodeAtts: ShortcodeAtts = {
		id: snippet.id,
		network: snippet.network,
		...options,
		name: snippet.name
	}

	const shortcodeTag = buildShortcodeTag(SHORTCODE_TAG, shortcodeAtts)

	return (
		<>
			<ShortcodeDescription />

			<p className="shortcode-tag-wrapper">
				<code className="shortcode-tag">{shortcodeTag}</code>
				<CopyToClipboardButton primary text={shortcodeTag} />
			</p>

			<h2>{__('Shortcode Options', 'code-snippets')}</h2>

			<hr className="wp-header-end" />

			<ul>
				<SnippetSettingCheckbox
					setting="run_php"
					label={__('Run PHP', 'code-snippets')}
					help={__('Runs the PHP in this snippet when it is shown. When off, PHP is left out of the output.', 'code-snippets')}
				/>
				<li>
					<CheckboxControl
						label={OPTION_LABELS.format}
						help={OPTION_DESCRIPTIONS.format}
						checked={options.format}
						disabled={isReadOnly}
						onChange={format => setOptions(previous => ({ ...previous, format }))}
					/>
				</li>
				<SnippetSettingCheckbox
					setting="process_shortcodes"
					label={__('Process shortcodes in the output', 'code-snippets')}
					help={__('Processes shortcodes written inside this snippet.', 'code-snippets')}
				/>
			</ul>

			<p className="description">
				{__('"Run PHP" and "Process shortcodes in the output" are saved with the snippet, not added to the shortcode.', 'code-snippets')}
			</p>
		</>
	)
}

/**
 * Save button for the popup, shown while a snippet setting in it differs from the saved snippet.
 * The popup is rendered outside the editor form, so the button submits that form by its ID.
 */
const PopupSaveButton: React.FC = () => {
	const { snippet, savedSnippet, isWorking, isReadOnly } = useSnippetForm()
	const settingsChanged = snippet.run_php !== savedSnippet.run_php ||
		snippet.process_shortcodes !== savedSnippet.process_shortcodes

	return settingsChanged
		? <SubmitButton
			primary
			large
			id="save_snippet_shortcode_options"
			form="snippet-form"
			name={SubmitSnippetAction.SAVE}
			text={__('Save Snippet', 'code-snippets')}
			disabled={isWorking || isReadOnly}
			onClick={() => {
				// This button goes away once the save is done; keep keyboard focus inside the popup. This happens before
				// the save starts, so a dialog the save opens, such as the incomplete snippet warning, still takes focus.
				document.getElementById(CLOSE_BUTTON_ID)?.focus()
			}}
		/>
		: null
}

/**
 * Show a failed save inside the popup; the page's own notice is hidden behind it.
 */
const PopupSaveError: React.FC = () => {
	const { currentNotice } = useSnippetForm()

	return 'error' === currentNotice?.[0]
		? <div className="notice notice-error inline" role="alert">
			<p>{currentNotice[1]}</p>
		</div>
		: null
}

export const ShortcodeInfo: React.FC = () => {
	const { snippet, isReadOnly } = useSnippetForm()
	const [isModalOpen, setIsModalOpen] = useState(false)

	return 'content' === snippet.scope && snippet.id
		? <div className="inline-form-field">
			<strong>{__('Shortcode', 'code-snippets')}</strong>

			<Button onClick={() => setIsModalOpen(true)} disabled={isReadOnly}>
				{__('See options', 'code-snippets')}
			</Button>

			{isModalOpen
				? <Modal
					size="medium"
					className="code-snippets-modal code-snippets-shortcode-modal"
					title={__('Embed Snippet with Shortcode', 'code-snippets')}
					onRequestClose={() => setIsModalOpen(false)}
				>
					<div className="modal-content">
						<ModalContent />
						<PopupSaveError />
					</div>

					<div className="modal-footer">
						<Button id={CLOSE_BUTTON_ID} link large onClick={() => setIsModalOpen(false)}>
							{__('Close Popup', 'code-snippets')}
						</Button>

						<PopupSaveButton />
					</div>
				</Modal>
				: null}
		</div>
		: null
}
