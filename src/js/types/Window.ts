import type { SnippetSchema } from './schema/SnippetSchema'
import type { ChangelogSchema } from './schema/ChangelogSchema'
import type { ImageLinkSchema } from './schema/WelcomeSchema'
import type Prism from 'prismjs'
import type tinymce from 'tinymce'
import type { AiBridgeState } from './AiBridge'
import type { FeedbackConfig } from './Feedback'
import type { PowerUpScreenData } from './PowerUp'
import type { StatsChartViews, StatsSummary } from './Stats'
import type { Snippet } from './Snippet'
import type { SnippetView } from './SnippetView'
import type { CodeEditorInstance, EditorOption, WordPressCodeEditor } from './vendor/WordPressCodeEditor'
import type { WordPressEditor } from './vendor/WordPressEditor'

declare global {
	interface Window {
		columns?: { useCheckboxesForHidden: VoidFunction }
		readonly wp: {
			readonly editor?: WordPressEditor
			readonly codeEditor?: WordPressCodeEditor
			readonly hooks?: {
				addAction: (
					hookName: string,
					namespace: string,
					callback: (data: { rest_nonce?: string }) => void
				) => void
			}
		}
		codeSnippetsErrors?: string[]
		readonly pagenow?: string
		readonly ajaxurl: string
		readonly tinymce?: tinymce.EditorManager
		readonly wpActiveEditor?: string
		code_snippets_editor_preview?: CodeEditorInstance
		readonly code_snippets_editor_settings: EditorOption[]
		CODE_SNIPPETS_PRISM?: typeof Prism
		readonly CODE_SNIPPETS?: {
			debug: boolean
			isLicensed: boolean
			safeModeRequested: boolean
			hideUpsell: boolean
			isCloudConnected: boolean
			snippetView: SnippetView
			statsChartViews: StatsChartViews
			demosSeen?: string[]
			restAPI: {
				base: string
				snippets: string
				recentlyActive: string
				snippetView: string
				statsView: string
				demosSeen: string
				importPlugins: string
				importFiles: string
				nonce: string
				cloud: {
					token: string
					snippets: string
				}
				search: string
				aiBridge: string
				powerUp: string
			}
			urls: {
				plugin: string
				manage: string
				addNew: string
				edit: string
				stats: string
				changelog: string
				welcome: string
				import: string
				settings: string | null
				cloud: string
				connectCloud?: string
				demoReset: string
			}
			banner: {
				key: string
				start_datetime: { date: string, timezone_type: number, timezone: string }
				end_datetime: { date: string, timezone_type: number, timezone: string }
				text_free: string
				action_url_free: string
				action_label_free: string
				text_pro: string
				action_url_pro: string
				action_label_pro: string
			}
		}
		readonly CODE_SNIPPETS_MANAGE?: {
			snippetsList?: Snippet[]
			hasNetworkCap: boolean
			hiddenColumns: string[]
			listOrder?: string
			truncateRowValues: number | string
			snippetsPerPage: number
			typeCounts?: Record<string, number>
			cloudSearchPerPage: number
			isSafeModeActive: boolean
			bulkDownloadNonce: string
			runOnceNonce?: string
			supportsZipDownloads: boolean
			editorTheme: string
			aiDemo?: {
				siteName: string
			}
			aiBridge?: {
				state: AiBridgeState
			}
			powerUp?: PowerUpScreenData
			previewDemo?: {
				siteName: string
				homeUrl: string
			}
			promoBanner?: {
				key: string
				label: string
				text: string
				secondary: string
				actionUrl: string
				actionLabel: string
				endsAt: string | null
				dismissUrl: string
				dismissArgs: Record<string, string>
			}
		}
		readonly CODE_SNIPPETS_EDIT?: {
			snippet: SnippetSchema
			pageTitleActions: Record<string, string>
			isLicensed: boolean
			enableDownloads: boolean
			activateByDefault: boolean
			enableDescription: boolean
			editorTheme: string
			tagOptions: {
				enabled: boolean
				allowSpaces: boolean
				availableTags: string[]
			}
			descEditorOptions: {
				rows: number
				mediaButtons: boolean
			}
		}
		readonly CODE_SNIPPETS_WELCOME?: {
			hero: {
				name: string
				follow_url: string
				image_url: string
			}[]
			features: ImageLinkSchema[]
			partners: ImageLinkSchema[]
		}
		readonly CODE_SNIPPETS_CHANGELOG?: { changelog: ChangelogSchema[] }
		readonly CODE_SNIPPETS_STATS?: StatsSummary
		readonly CODE_SNIPPETS_FEEDBACK?: FeedbackConfig
	}
}
