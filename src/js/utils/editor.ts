import type { CodeEditorSettings, WordPressCodeEditor } from '../types/vendor/WordPressCodeEditor'

// CodeMirror's textarea input is off screen, so touch devices need the
// contenteditable input before the on-screen keyboard will open.
const getInputStyle = (): 'textarea' | 'contenteditable' =>
	window.matchMedia('(any-pointer: coarse)').matches ? 'contenteditable' : 'textarea'

// WordPress does not merge the codemirror settings on every version, so the
// defaults are passed back with them. An input style set on the site is left
// alone; the plugin's own default follows the device instead.
export const getCodeEditorSettings = (codeEditor: WordPressCodeEditor): Partial<CodeEditorSettings> => {
	const defaults = codeEditor.defaultSettings
	const { inputStyle } = defaults.codemirror

	return {
		...defaults,
		codemirror: {
			...defaults.codemirror,
			inputStyle: inputStyle && 'textarea' !== inputStyle ? inputStyle : getInputStyle()
		}
	}
}
