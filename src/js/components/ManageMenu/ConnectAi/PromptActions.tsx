import { MenuItemsChoice, NavigableMenu } from '@wordpress/components'
import { __, sprintf } from '@wordpress/i18n'
import React, { useEffect, useId, useRef, useState } from 'react'
import { ChevronDownIcon } from '../../common/icons/ChevronDownIcon'
import type { OpenInAppController } from './useOpenInApp'
import type { OpenInApp, OpenInAppId } from './openInApps'

const COPIED_TIMEOUT = 2000

const CopyPromptButton: React.FC<{ prompt: string, disabled?: boolean, context: string }> = ({ prompt, disabled, context }) => {
	const [status, setStatus] = useState<'idle' | 'copied' | 'failed'>('idle')

	useEffect(() => {
		if ('idle' === status) {
			return undefined
		}

		const timer = window.setTimeout(() => setStatus('idle'), COPIED_TIMEOUT)
		return () => window.clearTimeout(timer)
	}, [status])

	const copy = () => {
		const clipboard = window.navigator.clipboard as Clipboard | undefined

		if (!clipboard) {
			setStatus('failed')
			return
		}

		clipboard.writeText(prompt)
			.then(() => setStatus('copied'))
			.catch(() => setStatus('failed'))
	}

	return (
		<>
			<button type="button" className="cs-connect-ai-prompt__copy" onClick={copy} disabled={disabled}>
				{'copied' === status ? __('Copied', 'code-snippets') : __('Copy prompt', 'code-snippets')}
				<span aria-hidden="true">{'copied' === status ? ' ✓' : ' →'}</span>
				<span className="screen-reader-text"> {context}</span>
			</button>
			<span className="screen-reader-text" role="status">
				{'copied' === status && __('Prompt copied to the clipboard.', 'code-snippets')}
				{'failed' === status && __('The prompt could not be copied. Select the text and copy it instead.', 'code-snippets')}
			</span>
		</>
	)
}

interface AppMenuProps {
	menuId: string
	openIn: OpenInAppController
	onChoose: (id: string) => void
}

const AppMenu: React.FC<AppMenuProps> = ({ menuId, openIn, onChoose }) =>
	<NavigableMenu
		id={menuId}
		className="cs-connect-ai-open-menu"
		aria-label={__('Open prompts in', 'code-snippets')}
	>
		<MenuItemsChoice
			choices={openIn.apps.map(listed => ({ value: listed.id, label: listed.name }))}
			value={openIn.app?.id ?? ''}
			onSelect={onChoose}
			onHover={() => undefined}
		/>
	</NavigableMenu>

const OpenInLink: React.FC<{ prompt: string, app: OpenInApp, disabled?: boolean, context: string }> =
	({ prompt, app, disabled, context }) =>
		<a
			className="cs-connect-ai-open"
			href={disabled ? undefined : app.getUrl(prompt)}
			aria-disabled={disabled ? true : undefined}
			{...app.isWeb ? { target: '_blank', rel: 'noopener noreferrer' } : {}}
		>
			{sprintf(
				// translators: %s: short AI app name, such as Claude.ai. Keep this short: it must fit on one line on a small card.
				__('Open in %s', 'code-snippets'),
				app.name
			)}
			<span className="screen-reader-text">
				{' '}{context}
				{app.isWeb && ` ${__('(opens in a new tab)', 'code-snippets')}`}
			</span>
		</a>

const OpenInButton: React.FC<{ prompt: string, openIn: OpenInAppController, disabled?: boolean, context: string }> =
	({ prompt, openIn, disabled, context }) => {
		const { app, chooseApp } = openIn
		const menuId = useId()
		const [isChoosing, setIsChoosing] = useState(false)
		const toggleRef = useRef<HTMLButtonElement>(null)
		const groupRef = useRef<HTMLDivElement>(null)

		// The list floats over the card, so a click anywhere else closes it. Escape closes the list, not the whole sidebar,
		// wherever focus is in the group.
		useEffect(() => {
			const group = groupRef.current

			if (!isChoosing || !group) {
				return undefined
			}

			const closeOnOutsideClick = (event: MouseEvent) => {
				if (event.target instanceof Node && !group.contains(event.target)) {
					setIsChoosing(false)
				}
			}

			const closeOnEscape = (event: KeyboardEvent) => {
				if ('Escape' === event.key) {
					event.preventDefault()
					event.stopPropagation()
					setIsChoosing(false)
					window.requestAnimationFrame(() => toggleRef.current?.focus())
				}
			}

			document.addEventListener('mousedown', closeOnOutsideClick)
			group.addEventListener('keydown', closeOnEscape)

			return () => {
				document.removeEventListener('mousedown', closeOnOutsideClick)
				group.removeEventListener('keydown', closeOnEscape)
			}
		}, [isChoosing])

		// The list closes once a choice is made; focus goes back to the button that opened it, once it has rendered.
		const closeMenu = () => {
			setIsChoosing(false)
			window.requestAnimationFrame(() => toggleRef.current?.focus())
		}

		const choose = (id: string) => {
			chooseApp(id as OpenInAppId)
			closeMenu()
		}

		const toggleProps = {
			'ref': toggleRef,
			'type': 'button' as const,
			'aria-expanded': isChoosing,
			'aria-controls': menuId,
			'onClick': () => setIsChoosing(!isChoosing)
		}

		return (
			<div ref={groupRef} className="cs-connect-ai-open-group">
				{app
					? <div className="cs-connect-ai-open-split">
						<OpenInLink prompt={prompt} app={app} disabled={disabled} context={context} />
						<button {...toggleProps} className="cs-connect-ai-open-toggle" aria-label={__('Choose the AI app', 'code-snippets')}>
							<ChevronDownIcon width="16" height="16" aria-hidden="true" />
						</button>
					</div>

					// With no app chosen yet, the only button opens the list.
					: <button {...toggleProps} className="cs-connect-ai-open cs-connect-ai-open--choose">
						{__('Open in…', 'code-snippets')}
						<span className="screen-reader-text"> {context}</span>
					</button>}

				{isChoosing && <AppMenu menuId={menuId} openIn={openIn} onChoose={choose} />}
			</div>
		)
	}

export interface PromptActionsProps {

	/** The full prompt, including the site it is about. */
	prompt: string

	/** Where to open the prompt; without it, only copying is offered. */
	openIn?: OpenInAppController
	disabled?: boolean

	/** What the prompt is for, for screen readers, such as the card's title. */
	context: string
}

/**
 * Open a prompt in the chosen AI app, ready to send, or copy it.
 */
export const PromptActions: React.FC<PromptActionsProps> = ({ prompt, openIn, disabled, context }) =>
	<div className="cs-connect-ai-prompt-actions">
		{openIn && <OpenInButton prompt={prompt} openIn={openIn} disabled={disabled} context={context} />}
		<CopyPromptButton prompt={prompt} disabled={disabled} context={context} />
	</div>
