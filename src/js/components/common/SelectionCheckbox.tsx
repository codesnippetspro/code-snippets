import React from 'react'
import { CheckIcon } from './icons/CheckIcon'
import type { InputHTMLAttributes } from 'react'

export const SelectionCheckbox: React.FC<Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>> = props =>
	<span className="cs-selection-checkbox">
		<input type="checkbox" {...props} />
		<CheckIcon width="14" height="14" strokeWidth="3" aria-hidden="true" />
	</span>
