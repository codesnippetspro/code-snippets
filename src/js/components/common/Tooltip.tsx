import React, { useId } from 'react'
import classnames from 'classnames'
import { __ } from '@wordpress/i18n'
import { trimTrailingChar } from '../../utils/text'
import { installTooltipPositioning } from '../../utils/tooltips'
import { HelpIcon } from './icons/HelpIcon'
import { WarningIcon } from './icons/WarningIcon'
import type { ReactNode } from 'react'

installTooltipPositioning()

export interface TooltipProps {
	block?: boolean
	inline?: boolean
	start?: boolean
	end?: boolean
	icon?: ReactNode
	children: ReactNode
	className?: classnames.Argument
	label?: string
	id?: string
}

export const Tooltip: React.FC<TooltipProps> = ({
	block, inline, start, end,
	icon,
	className,
	children,
	label,
	id
}) => {
	const generatedId = useId()
	const tooltipId = id ?? generatedId
	return (
		<div className={classnames(
			'tooltip help-tooltip',
			{ 'tooltip-block': block, 'tooltip-inline': inline, 'tooltip-start': start, 'tooltip-end': end },
			className
		)}>
			<button
				type="button"
				className="tooltip-trigger"
				aria-label={label ?? __('More information', 'code-snippets')}
				aria-describedby={tooltipId}
			>
				{icon ?? <HelpIcon width="20" height="20" color="lightslategrey" aria-hidden="true" />}
			</button>
			<div role="tooltip" className="tooltip-content" id={tooltipId}>
				{children}
			</div>
		</div>
	)
}

export const ErrorTooltip: React.FC<{ message: string }> = ({ message }) =>
	<Tooltip
		block
		end
		label={__('Error', 'code-snippets')}
		icon={<WarningIcon width="20" height="20" color="lightslategrey" aria-hidden="true" />}
	>
		{`${trimTrailingChar(message, '.!?')}. ${__('Please try again.', 'code-snippets')}`}
	</Tooltip>
