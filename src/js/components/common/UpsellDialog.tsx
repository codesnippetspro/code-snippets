import { createInterpolateElement } from '@wordpress/element'
import React from 'react'
import { __ } from '@wordpress/i18n'
import { Modal } from '@wordpress/components'
import { CheckIcon } from './icons/CheckIcon'
import type { Dispatch, SetStateAction } from 'react'

export interface UpsellDialogProps {
	isOpen: boolean
	setIsOpen: Dispatch<SetStateAction<boolean>>
}

export const UpsellDialog: React.FC<UpsellDialogProps> = ({ isOpen, setIsOpen }) =>
	isOpen
		? <Modal
			aria-labelledby="code-snippets-upsell-dialog-title"
			className="code-snippets-upsell code-snippets-upsell-dialog"
			onRequestClose={() => {
				setIsOpen(false)
			}}
		>
			<img
				src={`${window.CODE_SNIPPETS?.urls.plugin}/assets/icon.svg`}
				alt={__('Code Snippets logo', 'code-snippets')}
			/>

			<UpsellContent />
		</Modal>
		: null

const UpsellContent = () =>
	<>
		<h1 id="code-snippets-upsell-dialog-title">
			{createInterpolateElement(
				__('Unlock all cloud sync features and many more, with <span>Code Snippets Pro</span>', 'code-snippets'),
				{ span: <span /> }
			)}
		</h1>

		<p>
			{createInterpolateElement(
				__('With Code Snippets Pro you can connect your WordPress sites to the code snippets cloud platform and be able to <strong>backup, synchronise, collaborate, and deploy</strong> your snippets from one central location.', 'code-snippets'),
				{ strong: <strong /> }
			)}
		</p>

		<a
			href="https://codesnippets.pro/pricing/"
			className="button button-primary button-large"
			rel="noreferrer" target="_blank"
		>
			{__('Explore Code Snippets Pro', 'code-snippets')}
		</a>

		<p>{__("Here's what else you get with Pro:", 'code-snippets')}</p>
		<ul>
			{[
				__('Create, explain and verify snippets with AI', 'code-snippets'),
				__('Control when snippets run with Conditions', 'code-snippets'),
				__('CSS stylesheet snippets', 'code-snippets'),
				__('Minified JavaScript snippets', 'code-snippets'),
				__('Editor blocks and Elementor widgets', 'code-snippets'),
				__('Cloud sync and backup', 'code-snippets'),
				__('Cloud share and deploy', 'code-snippets'),
				__('Cloud bundles and teams', 'code-snippets'),
				__('WP-CLI commands', 'code-snippets'),
				__('And much more!', 'code-snippets')
			].map(feature =>
				<li key={feature}>
					<CheckIcon aria-hidden="true" />
					{feature}
				</li>
			)}
		</ul>
	</>

export const UpsellPage = () =>
	<div className="code-snippets-upsell code-snippets-upsell-page">
		<UpsellContent />
	</div>
