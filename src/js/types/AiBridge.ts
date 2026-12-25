/**
 * How far this site is from a connected AI app, from least to most connected. 'needs_update' is a YOLO release older
 * than 1.0, which has no PHP API for this plugin to read.
 */
export type AiBridgeState = 'not_installed' | 'inactive' | 'needs_update' | 'not_connected' | 'connected'

export interface AiBridgeConnection {
	/** Connection name, such as 'Claude' or the name given to a key. */
	label: string

	/** YOLO's slug for the app, such as 'claude-desktop', 'cursor' or 'chatgpt', or empty when unknown. */
	app: string

	/** Address of the app's logo on this site, or empty. */
	logo: string

	/** When the app last called the site, as an ISO 8601 date. */
	last_seen: string

	/** Whether the app is working on the site now. */
	live: boolean
}

export interface AiBridgeChange {
	/** YOLO's ID for the change, used to undo it. */
	opId: string

	/** Plain-English description, such as 'Changed site settings'. */
	summary: string

	/** YOLO's slug for the app that made the change, or empty. */
	app: string

	/** Name of the app or connection that made the change. */
	agent: string

	/** When the change was made, as an ISO 8601 date, or empty when unknown. */
	time: string
	undone: boolean
	canUndo: boolean

	/** Why the change cannot be undone, when it cannot and is not undone already. */
	reason: string
}

export interface AiBridgeSignin {
	/** Whether an AI app can sign in to this site with its address. */
	available: boolean

	/** Why it cannot, in words for the person. */
	reason: string

	/** Admin URL where that can be fixed, or empty. */
	fixUrl: string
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

	/** Name of the most recently used connection. */
	agentLabel: string

	/** YOLO's slug for the most recently used app, such as 'claude-desktop', or empty. */
	connectedApp: string
	connections: {
		total: number

		/** Connections set up but not used yet. */
		waiting: number
		latest: AiBridgeConnection | null
	}

	/** The site's recent AI changes, newest first. */
	activity: AiBridgeChange[]

	/** The last error a snippet on this site caused, until it is dismissed or the snippet is saved again. */
	lastCrash: AiBridgeCrash | null

	/** Address an AI app connects to, once YOLO is active. */
	mcpUrl: string
	siteUrl: string
	canActivate: boolean
	signin: AiBridgeSignin

	/** YOLO's own setup screen for each app it knows, by app ID, such as 'cursor'. */
	setupUrls: Partial<Record<string, string>>

	/** What went wrong reading YOLO, or empty. */
	yoloError: string

	/** Whether YOLO saves and switches on snippets (YOLO 1.0.1 and later); before that it only reads them. */
	yoloChangesSnippets: boolean
	urls: {
		setup: string
		activity: string
		homepage: string
		download: string
		downloadHost: string

		/** WordPress's own screen for uploading a plugin, or empty when the person cannot upload one. */
		upload: string

		/** The Plugins screen, where YOLO is updated, or empty without the capability to update it. */
		update: string

		/**
		 * Starts connecting the site to YOLO Cloud, as YOLO's own "Connect to YOLO Cloud" button does, or empty when the
		 * active YOLO has no such step or the person cannot take it.
		 */
		cloudConnect: string
	}
}
