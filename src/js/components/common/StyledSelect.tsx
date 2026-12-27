import React, { useId } from 'react'
import Select from 'react-select'
import { Badge } from './Badge'
import type { Props } from 'react-select'
import type { SelectOption } from '../../types/SelectOption'

export const formatNeutralBadge = ({ value, label }: SelectOption<string>) =>
	value ? <Badge name="neutral">{label}</Badge> : label

export type StyledSelectProps<Option> = Pick<Props<Option, false>,
	'formatOptionLabel' | 'isDisabled' | 'name' | 'onChange' | 'options' | 'value'> & {
		label: string
		inputId?: string
		className: string
	}

export const StyledSelect = <Option,>({ label, inputId, className, ...props }: StyledSelectProps<Option>) => {
	const generatedId = useId()
	const id = inputId ?? generatedId

	return (
		<div className={className}>
			<label htmlFor={id} className="screen-reader-text">{label}</label>
			<Select<Option>
				{...props}
				inputId={id}
				className="code-snippets-select"
				isSearchable={false}
				styles={{
					menu: provided => ({
						...provided,
						zIndex: 9999,
						width: 'max-content',
						minWidth: '100%'
					}),
					input: provided => ({ ...provided, boxShadow: 'none' })
				}}
			/>
		</div>
	)
}
