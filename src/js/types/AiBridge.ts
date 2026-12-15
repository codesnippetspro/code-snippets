/**
 * How far this site is from a connected AI app, from least to most connected.
 */
export type AiBridgeState = 'not_installed' | 'inactive' | 'not_connected' | 'connected'

/**
 * Part of the site an AI change touched.
 */
export type AiBridgeArea = 'snippets' | 'code' | 'settings' | 'content' | 'plugins' | 'other'

export interface AiBridgeConnection {
	/** App or connection name, such as 'Claude'. */
	label: string

	/** When the app last called the site, as an ISO 8601 date. */
	last_seen: string

	/** Whether the app is working on the site now. */
	live: boolean
}

export interface AiBridgeChange {
	/** Plain-English description, such as 'Changed site settings'. */
	summary: string
	area: AiBridgeArea

	/** App or connection that made the change. */
	agent: string

	/** When the change was made, as an ISO 8601 date, or empty when unknown. */
	time: string
}

export interface AiBridgeCrash {
	snippetId: number

	/** Snippet name, or a placeholder such as 'Snippet #12'. */
	name: string

	/** First line of the error, without server paths. */
	message: string

	/** When the error happened, as an ISO 8601 date. */
	time: string

	/** Admin URL to edit the snippet. */
	editUrl: string
}

export interface AiBridgeScreenData {
	state: AiBridgeState

	/** Name of the most recently connected app. */
	agentLabel: string
	connections: {
		total: number
		latest: AiBridgeConnection | null
	}
	activity: AiBridgeChange[]
	undo: {
		available: boolean

		/** Admin URL that undoes the site's last change. */
		url: string
	}

	/** The last error a snippet on this site caused, until it is dismissed or the snippet is saved again. */
	lastCrash: AiBridgeCrash | null

	/** Address an AI app connects to, once YOLO is active. */
	mcpUrl: string
	siteUrl: string
	canInstall: boolean
	canActivate: boolean
	urls: {
		setup: string
		activity: string
		homepage: string
		download: string
		downloadHost: string
		upload: string
	}
}
