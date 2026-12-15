import { __ } from '@wordpress/i18n'
import { useCallback, useEffect, useRef, useState } from 'react'
import { useAiBridgeAPI } from '../../../hooks/useAiBridgeAPI'
import { unpackErrorResponse } from '../../../utils/errors'
import type { AiBridgeScreenData, AiBridgeState } from '../../../types/AiBridge'

/** How often the sidebar re-reads the connection while it is open, in milliseconds. */
const REFRESH_INTERVAL = 10_000

export interface ConnectAiNotice {
	type: 'success' | 'error'
	message: string
}

export interface ConnectAiController {
	state: AiBridgeState

	/** Everything the sidebar shows, once read. */
	data: AiBridgeScreenData | undefined
	isLoading: boolean
	isWorking: boolean
	isChecking: boolean

	/** Whether the last connection check found no AI app yet. */
	notConnectedYet: boolean
	errorMessage: string | undefined
	installFailed: boolean
	undoNotice: ConnectAiNotice | undefined
	refresh: () => Promise<void>
	checkConnection: VoidFunction
	installPlugin: VoidFunction
	activatePlugin: VoidFunction
	undoLastChange: VoidFunction
	dismissLastCrash: VoidFunction
}

/**
 * Read how YOLO's undo went from the address it redirected to.
 */
const readUndoResult = (url: string): ConnectAiNotice => {
	const result = new URL(url, window.location.href).searchParams

	switch (result.get('undone')) {
		case '1':
			return { type: 'success', message: __('Undone. The last change was put back.', 'code-snippets') }
		case 'conflict':
			return { type: 'error', message: result.get('msg') ?? __('That change could not be undone, because it has changed since.', 'code-snippets') }
		default:
			return { type: 'error', message: __('There was no change to undo.', 'code-snippets') }
	}
}

export const useConnectAi = (isOpen: boolean): ConnectAiController => {
	const { fetchStatus, installPlugin, activatePlugin, dismissLastCrash } = useAiBridgeAPI()
	const [data, setData] = useState<AiBridgeScreenData>()
	const [state, setState] = useState<AiBridgeState>(() => window.CODE_SNIPPETS_MANAGE?.aiBridge?.state ?? 'not_installed')
	const [isLoading, setIsLoading] = useState(false)
	const [isWorking, setIsWorking] = useState(false)
	const [isChecking, setIsChecking] = useState(false)
	const [notConnectedYet, setNotConnectedYet] = useState(false)
	const [errorMessage, setErrorMessage] = useState<string>()
	const [installFailed, setInstallFailed] = useState(false)
	const [undoNotice, setUndoNotice] = useState<ConnectAiNotice>()
	const hasLoaded = useRef(false)

	const receive = useCallback((received: AiBridgeScreenData) => {
		setData(received)
		setState(received.state)
	}, [])

	const refresh = useCallback(() => fetchStatus().then(receive), [fetchStatus, receive])

	// The sidebar is read when it first opens, and kept current while it is open, since the AI connects from elsewhere.
	useEffect(() => {
		if (!isOpen) {
			return undefined
		}

		if (!hasLoaded.current) {
			hasLoaded.current = true
			setIsLoading(true)
			refresh()
				.catch((error: unknown) => setErrorMessage(unpackErrorResponse(error)))
				.finally(() => setIsLoading(false))
		}

		const timer = window.setInterval(() => {
			if (!document.hidden) {
				refresh().catch(() => undefined)
			}
		}, REFRESH_INTERVAL)

		return () => window.clearInterval(timer)
	}, [isOpen, refresh])

	const setUpPlugin = (request: () => Promise<AiBridgeScreenData>, isInstall: boolean) => {
		setIsWorking(true)
		setErrorMessage(undefined)
		setInstallFailed(false)

		request()
			.then(receive)
			.catch((error: unknown) => {
				setErrorMessage(unpackErrorResponse(error))
				setInstallFailed(isInstall)
			})
			.finally(() => setIsWorking(false))
	}

	const checkConnection = () => {
		setIsChecking(true)
		setNotConnectedYet(false)
		setErrorMessage(undefined)

		fetchStatus()
			.then(received => {
				receive(received)
				setNotConnectedYet('connected' !== received.state)
			})
			.catch((error: unknown) => setErrorMessage(unpackErrorResponse(error)))
			.finally(() => setIsChecking(false))
	}

	const undoLastChange = () => {
		if (!data?.undo.url) {
			return
		}

		setIsWorking(true)
		setUndoNotice(undefined)

		// YOLO's own undo action answers by redirecting to its Activity screen, with the result in the address.
		fetch(data.undo.url, { credentials: 'same-origin' })
			.then(response => setUndoNotice(readUndoResult(response.url)))
			.catch(() => setUndoNotice({ type: 'error', message: __('The change could not be undone. Please try again.', 'code-snippets') }))
			.then(refresh)
			.catch(() => undefined)
			.finally(() => setIsWorking(false))
	}

	// The card goes at once; if the server keeps the error, the next read brings it back.
	const dismissCrash = () => {
		setData(current => current && { ...current, lastCrash: null })

		dismissLastCrash()
			.then(receive)
			.catch(() => refresh())
			.catch(() => undefined)
	}

	return {
		state,
		data,
		isLoading,
		isWorking,
		isChecking,
		notConnectedYet,
		errorMessage,
		installFailed,
		undoNotice,
		refresh,
		checkConnection,
		installPlugin: () => setUpPlugin(installPlugin, true),
		activatePlugin: () => setUpPlugin(activatePlugin, false),
		undoLastChange,
		dismissLastCrash: dismissCrash
	}
}
