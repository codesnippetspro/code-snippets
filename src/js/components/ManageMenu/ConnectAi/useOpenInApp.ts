import { useCallback, useMemo, useState } from 'react'
import { findConnectedApp, getOpenInApps } from './openInApps'
import type { OpenInApp, OpenInAppId } from './openInApps'

const STORAGE_KEY = 'code_snippets_open_in_app'

const DEFAULT_APP: OpenInAppId = 'claude-web'

// Storage can be turned off or full; the choice then lasts while the sidebar is open.
const readRemembered = (): string | null => {
	try {
		return window.localStorage.getItem(STORAGE_KEY)
	} catch {
		return null
	}
}

const remember = (id: OpenInAppId): void => {
	try {
		window.localStorage.setItem(STORAGE_KEY, id)
	} catch {
		// Not remembered.
	}
}

export interface OpenInAppController {

	/** The app prompts open in, or undefined when the user is to choose one first. */
	app: OpenInApp | undefined
	apps: OpenInApp[]
	chooseApp: (id: OpenInAppId) => void
}

/**
 * Which app prompts open in: the one last chosen, else the one connected to the site (by YOLO's slug for it, else its
 * name), else Claude on the web.
 * When the connected app has no suitable link, as with ChatGPT, nothing is chosen until the user picks an app.
 */
export const useOpenInApp = (connectedApp: string, agentLabel: string): OpenInAppController => {
	const apps = useMemo(getOpenInApps, [])
	const [chosen, setChosen] = useState<string | null>(readRemembered)

	const app = useMemo(() => {
		const isListed = (id: string | null | undefined): id is OpenInAppId => apps.some(listed => listed.id === id)
		const connected = findConnectedApp(connectedApp, agentLabel)

		if (isListed(chosen)) {
			return apps.find(listed => listed.id === chosen)
		}

		if (null === connected) {
			return undefined
		}

		const id = isListed(connected) ? connected : DEFAULT_APP
		return apps.find(listed => listed.id === id)
	}, [apps, chosen, connectedApp, agentLabel])

	const chooseApp = useCallback((id: OpenInAppId) => {
		setChosen(id)
		remember(id)
	}, [])

	return { app, apps, chooseApp }
}
