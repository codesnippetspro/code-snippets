import type { CodeEditorSettings, WordPressCodeEditor } from '../types/vendor/WordPressCodeEditor'

// CodeMirror's textarea input is off screen, so touch devices need the
// contenteditable input before the on-screen keyboard will open.
const getInputStyle = (): 'textarea' | 'contenteditable' =>
	window.matchMedia('(any-pointer: coarse)').matches ? 'contenteditable' : 'textarea'

// WordPress does not merge the codemirror settings on every version, so the
// codemirror defaults are passed back with them. Only a non-textarea input
// style is preserved; the plugin's own default follows the device instead.
export const getCodeEditorSettings = (codeEditor: WordPressCodeEditor): Partial<CodeEditorSettings> => {
	const codemirror = codeEditor.defaultSettings.codemirror ?? {}

	return {
		codemirror: {
			...codemirror,
			inputStyle: codemirror.inputStyle && 'textarea' !== codemirror.inputStyle ? codemirror.inputStyle : getInputStyle()
		}
	}
}
