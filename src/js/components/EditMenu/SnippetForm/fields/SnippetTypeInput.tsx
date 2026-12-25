import { __ } from '@wordpress/i18n'
import React, { useEffect } from 'react'
import { SNIPPET_TYPE_SCOPES } from '../../../../types/Snippet'
import { getCssAnnotations } from '../../../../utils/cssLint'
import { isLicensed } from '../../../../utils/screen'
import { getSnippetType, isProType } from '../../../../utils/snippets/snippets'
import { SnippetTypeSelect } from '../../../common/SnippetTypeSelect'
import { useSnippetForm } from '../WithSnippetFormContext'
import type { Editor, EditorConfiguration } from 'codemirror'
import type { Dispatch, SetStateAction } from 'react'
import type { SnippetCodeType, SnippetType } from '../../../../types/Snippet'

export interface SnippetTypeInputProps {
	setIsUpgradeDialogOpen: Dispatch<SetStateAction<boolean>>
}

const EDITOR_MODES: Record<SnippetCodeType, string> = {
	css: 'text/css',
	js: 'javascript',
	php: 'text/x-php',
	html: 'application/x-httpd-php'
}

const LINT_GUTTER = 'CodeMirror-lint-markers'

/**
 * Options for the editor's error checking for a snippet type, or false for a type that is not checked.
 *
 * CSS names its checker here: the one registered for the CSS mode can be replaced by the checker WordPress ships,
 * depending on the order the page's scripts load in, and that one reports modern CSS as errors.
 */
const getLintOptions = (snippetType: SnippetType): object | false => {
	switch (snippetType) {
		case 'css':
			return { getAnnotations: (text: string) => getCssAnnotations(text, {}) }
		case 'php':
			return {}
		default:
			return false
	}
}

/**
 * Set the editor's error checking for a snippet type.
 *
 * The option is given as an object: WordPress replaces a plain `true` with the options the editor was created with,
 * which turns checking off again when the editor started with a type that has none. WordPress removes the marker
 * gutter when checking is turned off, so it is put back here.
 */
const setEditorLinting = (codeEditor: Editor, snippetType: SnippetType) => {
	const lintOptions = getLintOptions(snippetType)
	const gutters = codeEditor.getOption('gutters') ?? []

	if (lintOptions && !gutters.includes(LINT_GUTTER)) {
		codeEditor.setOption('gutters', [LINT_GUTTER, ...gutters])
	}

	codeEditor.setOption('lint' as keyof EditorConfiguration, lintOptions)
}

export const SnippetTypeInput: React.FC<SnippetTypeInputProps> = ({ setIsUpgradeDialogOpen }) => {
	const { snippet, setSnippet, codeEditorInstance, isReadOnly, setCurrentNotice } = useSnippetForm()
	const snippetType = getSnippetType(snippet)

	useEffect(() => {
		if (codeEditorInstance) {
			const codeEditor = codeEditorInstance.codemirror

			if ('cond' !== snippetType && EDITOR_MODES[snippetType]) {
				codeEditor.setOption('mode', EDITOR_MODES[snippetType])
			}

			setEditorLinting(codeEditor, snippetType)
			codeEditor.refresh()
		}
	}, [codeEditorInstance, snippetType])

	return (
		<SnippetTypeSelect
			label={__('Snippet Type', 'code-snippets')}
			value={snippetType}
			isDisabled={isReadOnly || 0 !== snippet.id && 'cond' === snippetType}
			includeConditions={0 === snippet.id}
			onChange={type => {
				if (isProType(type) && !isLicensed()) {
					setIsUpgradeDialogOpen(true)
				} else {
					setSnippet(previous => ({
						...previous,
						scope: SNIPPET_TYPE_SCOPES[type][0]
					}))

					// A paste warning names the old type, so it no longer applies.
					setCurrentNotice(notice => 'warning' === notice?.[0] ? undefined : notice)
				}
			}}
		/>
	)
}
