import { join, resolve } from 'path'
import { DefinePlugin } from 'webpack'
import ESLintPlugin from 'eslint-webpack-plugin'
import RemoveEmptyScriptsPlugin from 'webpack-remove-empty-scripts'
import { toCamelCase } from '../../src/js/utils/text'
import { dependencies } from '../../package.json'
import type { Configuration, ExternalItemFunctionData } from 'webpack'

const SOURCE_DIR = './src/js/entries'
const DEST_DIR = './src/dist'

// The CodeMirror addons require the core with a path relative to their own
// folder. WordPress already loads it on window, so send those requests there
// instead of bundling a second copy of the library.
const codeMirrorAddonExternals = (
	{ context, request }: ExternalItemFunctionData,
	callback: (error?: null | Error, result?: string | string[]) => void
): void => {
	if (
		/[\\/]node_modules[\\/]codemirror[\\/]/.test(context) &&
		/(?:^|\/)lib\/codemirror(?:\.js)?$/.test(request)
	) {
		callback(null, ['wp', 'CodeMirror'])
		return
	}

	callback()
}

const babelConfig = {
	presets: [
		'@babel/preset-env',
		'@wordpress/babel-preset-default'
	],
	plugins: [
		['prismjs', {
			languages: ['php', 'php-extras'],
			plugins: ['line-highlight', 'line-numbers']
		}]
	]
}

export const jsWebpackConfig: Configuration = {
	entry: {
		'edit': { import: `${SOURCE_DIR}/edit.ts`, dependOn: 'editor' },
		'editor': `${SOURCE_DIR}/editor.ts`,
		'feedback': `${SOURCE_DIR}/feedback.ts`,
		'feedback-capture': `${SOURCE_DIR}/feedback-capture.ts`,
		'import': `${SOURCE_DIR}/import.ts`,
		'stats': `${SOURCE_DIR}/stats.ts`,
		'manage': `${SOURCE_DIR}/manage.ts`,
		'mce': `${SOURCE_DIR}/mce.ts`,
		'prism': `${SOURCE_DIR}/prism.ts`,
		'settings': { import: `${SOURCE_DIR}/settings.ts`, dependOn: 'editor' },
		'admin-bar': `${SOURCE_DIR}/admin-bar.ts`,
		'welcome': `${SOURCE_DIR}/welcome.ts`
	},
	output: {
		path: join(resolve(__dirname), '..', '..', DEST_DIR),
		filename: '[name].js',
		clean: true
	},
	externalsType: 'window',
	externals: [
		{
			'react': 'React',
			'react-dom': 'ReactDOM',
			'react-dom/client': 'ReactDOM',
			'react/jsx-runtime': 'ReactJSXRuntime',
			'jquery': 'jQuery',
			'tinymce': 'tinymce',
			'codemirror': ['wp', 'CodeMirror'],
			...Object.fromEntries(
				Object.keys(dependencies)
					.filter(name => name.startsWith('@wordpress/'))
					.map(packageName => [
						packageName,
						['wp', toCamelCase(packageName.replace('@wordpress/', ''))]
					])
			)
		},
		codeMirrorAddonExternals
	],
	resolve: {
		modules: [resolve(__dirname, '..', '..', 'node_modules')],
		extensions: ['.ts', '.tsx', '.js', '.jsx', '.json']
	},
	module: {
		rules: [
			{
				test: /\.[jt]sx?$/,
				exclude: /node_modules/,
				use: {
					loader: 'babel-loader',
					options: babelConfig
				}
			}
		]
	},
	plugins: [
		new DefinePlugin({
			'process.arch': JSON.stringify('x64')
		}),
		new ESLintPlugin(),
		new RemoveEmptyScriptsPlugin()
	]
}
