import { __ } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useState } from 'react'
import type { DemoStageProps } from './DemoCode'

/**
 * A sale banner with a condition: logged-out visitors on mobile. Switching the visitor shows the banner come and go once
 * the condition is applied; before that, everyone sees it.
 */
export const ConditionsStage: React.FC<DemoStageProps> = ({ ran }) => {
	const [loggedIn, setLoggedIn] = useState(false)
	const [mobile, setMobile] = useState(true)
	const isShown = !ran || !loggedIn && mobile

	return (
		<>
			<div className="cs-pro-demo__rule">
				<span>{__('Show the sale banner when', 'code-snippets')}</span>
				<span className={classnames('cs-pro-demo__condition', { 'cs-pro-demo__condition--met': ran && !loggedIn })}>
					{__('Visitor is logged out', 'code-snippets')}
				</span>
				<span className="cs-pro-demo__and">{__('and', 'code-snippets')}</span>
				<span className={classnames('cs-pro-demo__condition', { 'cs-pro-demo__condition--met': ran && mobile })}>
					{__('Device is mobile', 'code-snippets')}
				</span>
			</div>

			<div className="cs-pro-demo__visitor">
				<label>
					<input
						type="checkbox"
						role="switch"
						className="switch"
						checked={loggedIn}
						onChange={event => setLoggedIn(event.target.checked)}
					/>
					{__('Logged in', 'code-snippets')}
				</label>
				<label>
					<input
						type="checkbox"
						role="switch"
						className="switch"
						checked={mobile}
						onChange={event => setMobile(event.target.checked)}
					/>
					{__('On mobile', 'code-snippets')}
				</label>
			</div>

			<div className={classnames('cs-pro-demo__page', { 'cs-pro-demo__page--mobile': mobile })} aria-hidden="true">
				<div className={classnames('cs-pro-demo__banner', { 'cs-pro-demo__banner--hidden': !isShown })}>
					{__('Summer sale: 20% off', 'code-snippets')}
				</div>
				<span /><span /><span />
			</div>

			<p className="cs-pro-demo__hint" role="status">
				{!ran && __('No condition yet, so every visitor sees the banner.', 'code-snippets')}
				{ran && isShown && __('This visitor sees the banner.', 'code-snippets')}
				{ran && !isShown && __('The banner is hidden for this visitor.', 'code-snippets')}
			</p>
		</>
	)
}
