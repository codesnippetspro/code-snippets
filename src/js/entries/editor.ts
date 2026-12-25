// WordPress bundles CodeMirror without the fold addons, so nothing renders the
// fold arrows or collapses a block until they are loaded here.
import { defineMode, getMode, registerHelper } from 'codemirror'
import 'codemirror/addon/fold/brace-fold.js'
import 'codemirror/addon/fold/comment-fold.js'
import 'codemirror/addon/fold/foldcode.js'
import 'codemirror/addon/fold/foldgutter.js'
import 'codemirror/addon/fold/xml-fold.js'
import { Linter } from '../utils/Linter'
import { getCssAnnotations } from '../utils/cssLint'
import type { EditorConfiguration, ModeSpec } from 'codemirror'

interface ModeSpecOptions {
	startOpen: boolean
}

const mode: ModeSpec<ModeSpecOptions> = {
	name: 'application/x-httpd-php',
	startOpen: true
}

defineMode('php-snippet', (config: EditorConfiguration) => getMode(config, mode))

registerHelper('lint', 'php', (text: string) => {
	const linter = new Linter(text)
	linter.lint()

	return linter.annotations
})

// Replaces the CSS helper from the WordPress CodeMirror bundle, which reports the fr unit and custom properties as errors.
registerHelper('lint', 'css', getCssAnnotations)
