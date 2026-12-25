import { __, _x } from '@wordpress/i18n'
import React, { useId } from 'react'
import Select from 'react-select'
import { useTranslationPreview } from '../../hooks/useTranslationPreview'
import { SNIPPET_TYPES } from '../../types/Snippet'
import { isLicensed } from '../../utils/screen'
import { SNIPPET_TYPE_LABELS, isProType } from '../../utils/snippets/snippets'
import { Badge } from './Badge'
import type { StylesConfig } from 'react-select'
import type { SelectOption } from '../../types/SelectOption'
import type { SnippetType } from '../../types/Snippet'

export interface SnippetTypeOption extends SelectOption<string> {
	type?: SnippetType
}

const OPTIONS: SnippetTypeOption[] =
	SNIPPET_TYPES.map(type =>
		({ type, value: type, label: SNIPPET_TYPE_LABELS[type] }))

const SELECT_STYLES: StylesConfig<SnippetTypeOption> = {
	menu: provided => ({
		...provided,
		zIndex: 9999,
		width: 'max-content',
		minWidth: '100%'
	}),
	input: provided => ({ ...provided, boxShadow: 'none' })
}

export type SnippetTypeSelectProps = {
	label: string
	isDisabled?: boolean
	onSelectAll?: VoidFunction
} & ({
	options?: never
	value?: SnippetType
	includeConditions?: boolean
	onChange: (type: SnippetType) => void
} | {
	options: SnippetTypeOption[]
	value: string
	onChange: (value: string) => void
})

export const SnippetTypeSelect = (props: SnippetTypeSelectProps) => {
	const { label, value, isDisabled, onSelectAll } = props
	const inputId = useId()
	const { translate } = useTranslationPreview()
	const allTypes = { value: '', label: translate(__('All Types', 'code-snippets')) }
	const available = props.options ?? OPTIONS
	const options = !props.options && false === props.includeConditions
		? available.filter(option => 'cond' !== option.type)
		: available

	return (
		<div className="snippet-type-container">
			<label htmlFor={inputId} className="screen-reader-text">{label}</label>
			<Select<SnippetTypeOption>
				inputId={inputId}
				className="code-snippets-select"
				isSearchable={false}
				isDisabled={isDisabled}
				options={onSelectAll ? [allTypes, ...options] : options}
				styles={SELECT_STYLES}
				value={available.find(option => option.value === value) ?? allTypes}
				formatOptionLabel={({ type, label: name }, { context }) => {
					if (!type) {
						return translate(name)
					}

					const locked = isProType(type) && !isLicensed()
					const inMenu = 'menu' === context

					return (
						<div className="snippet-type-option">
							<span className="snippet-type-option-main">
								<Badge name={type} />
								{inMenu && translate(name)}
							</span>
							{inMenu && locked && <Badge name="pro" small>{_x('Pro', 'Upgrade to Pro', 'code-snippets')}</Badge>}
						</div>
					)
				}}
				onChange={option => {
					if (!option?.value) {
						onSelectAll?.()
					} else if (props.options) {
						props.onChange(option.value)
					} else if (option.type) {
						props.onChange(option.type)
					}
				}}
			/>
		</div>
	)
}
