import { useCallback, useMemo, useState } from 'react'
import { findConnectedApp, getOpenInApps } from './openInApps'
import type { OpenInApp, OpenInAppId } from './openInApps'

const STORAGE_KEY = 'code_snippets_open_in_app'

const DEFAULT_APP: OpenInAppId = 'claude-web'

// Storage can be turned off or full; the choice then lasts until the page is left.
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
	app: OpenInApp
	apps: OpenInApp[]
	chooseApp: (id: OpenInAppId) => void
}

/**
 * Which app prompts open in: the one last chosen, else the one connected to the site, else Claude on the web.
 */
export const useOpenInApp = (agentLabel: string): OpenInAppController => {
	const apps = useMemo(getOpenInApps, [])
	const [chosen, setChosen] = useState<string | null>(readRemembered)

	const app = useMemo(() => {
		const isListed = (id: string | null | undefined): id is OpenInAppId => apps.some(listed => listed.id === id)
		const connected = findConnectedApp(agentLabel)

		const id = isListed(chosen) ? chosen
			: isListed(connected) ? connected
				: DEFAULT_APP

		return apps.find(listed => listed.id === id) ?? apps[0]
	}, [apps, chosen, agentLabel])

	const chooseApp = useCallback((id: OpenInAppId) => {
		setChosen(id)
		remember(id)
	}, [])

	return { app, apps, chooseApp }
}
