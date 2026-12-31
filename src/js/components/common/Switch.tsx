import React from 'react'

type SwitchProps = Pick<React.InputHTMLAttributes<HTMLInputElement>, 'id' | 'title' | 'aria-label' | 'disabled'> & {
	checked: boolean
	onChange: React.ChangeEventHandler<HTMLInputElement>
}

export const Switch = (props: SwitchProps) =>
	<input
		type="checkbox"
		{...{ switch: '' }}
		role="switch"
		className="switch"
		{...props}
	/>
