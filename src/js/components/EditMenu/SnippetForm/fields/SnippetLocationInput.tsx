import { __ } from '@wordpress/i18n'
import React, { useId } from 'react'
import Select from 'react-select'
import { BrushIcon } from '../../../common/icons/BrushIcon'
import { ClockIcon } from '../../../common/icons/ClockIcon'
import { CodeIcon } from '../../../common/icons/CodeIcon'
import { DashboardIcon } from '../../../common/icons/DashboardIcon'
import { GlobeIcon } from '../../../common/icons/GlobeIcon'
import { ShortcodeIcon } from '../../../common/icons/ShortcodeIcon'
import { SlidersIcon } from '../../../common/icons/SlidersIcon'
import { ToolsIcon } from '../../../common/icons/ToolsIcon'
import { useSnippetForm } from '../WithSnippetFormContext'
import { SNIPPET_TYPE_SCOPES } from '../../../../types/Snippet'
import { SNIPPET_SCOPE_DESCRIPTIONS, getSnippetType, isCondition } from '../../../../utils/snippets/snippets'
import type { SnippetCodeScope } from '../../../../types/Snippet'
import type { SelectOption } from '../../../../types/SelectOption'

const scopeIcons: Record<SnippetCodeScope, React.ReactElement> = {
	'global': <GlobeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'admin': <ToolsIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'front-end': <BrushIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'single-use': <ClockIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'content': <ShortcodeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'head-content': <CodeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'body-content': <CodeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'footer-content': <CodeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'admin-css': <DashboardIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'site-css': <SlidersIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'site-head-js': <CodeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />,
	'site-footer-js': <CodeIcon width="20" height="20" style={{ verticalAlign: 'middle' }} aria-hidden="true" />
}

export const SnippetLocationInput: React.FC = () => {
	const { snippet, setSnippet, isReadOnly } = useSnippetForm()
	const locationId = useId()

	const options: SelectOption<SnippetCodeScope>[] = SNIPPET_TYPE_SCOPES[getSnippetType(snippet)]
		.filter(scope => 'condition' !== scope)
		.map(scope => ({
			key: scope,
			value: scope,
			label: SNIPPET_SCOPE_DESCRIPTIONS[scope]
		}))

	return isCondition(snippet)
		? null
		: <div className="block-form-field">
			<label htmlFor={locationId}>
				{__('Location', 'code-snippets')}
			</label>

			<Select
				inputId={locationId}
				className="code-snippets-select code-snippets-select-location"
				options={options}
				isSearchable={false}
				isDisabled={isReadOnly}
				styles={{
					menu: provided => ({ ...provided, zIndex: 9999 }),
					input: provided => ({ ...provided, ':focus': { boxShadow: 'none' } })
				}}
				value={options.find(option => option.value === snippet.scope)}
				formatOptionLabel={({ label, value }) =>
					<>
						{scopeIcons[value]}{` ${label}`}
					</>
				}
				onChange={option =>
					option?.value && setSnippet(previous => ({ ...previous, scope: option.value }))}
			/>
		</div>
}
