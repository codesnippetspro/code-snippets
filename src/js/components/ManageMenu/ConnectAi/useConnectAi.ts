import { __ } from '@wordpress/i18n'
import { useCallback, useEffect, useRef, useState } from 'react'
import { useAiBridgeAPI } from '../../../hooks/useAiBridgeAPI'
import { unpackErrorResponse } from '../../../utils/errors'
import { forgetYoloDownload } from './useYoloDownload'
import type { AiBridgeScreenData, AiBridgeState } from '../../../types/AiBridge'

/** How often the sidebar re-reads the connection while it is open and setup is unfinished, in milliseconds. */
const REFRESH_INTERVAL = 10_000

export interface ConnectAiNotice {
	type: 'success' | 'error'
	message: string

	/** More about it, such as what YOLO could not put back. */
	notes?: string[]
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
	undoNotice: ConnectAiNotice | undefined

	/** The change being undone, by its ID. */
	undoingId: string | undefined
	refresh: () => Promise<void>
	checkConnection: VoidFunction
	activatePlugin: VoidFunction
	undoChange: (opId: string) => void
	dismissLastCrash: VoidFunction
}

export const useConnectAi = (isOpen: boolean): ConnectAiController => {
	const { fetchStatus, activatePlugin, undoChange, dismissLastCrash } = useAiBridgeAPI()
	const [data, setData] = useState<AiBridgeScreenData>()
	const [state, setState] = useState<AiBridgeState>(() => window.CODE_SNIPPETS_MANAGE?.aiBridge?.state ?? 'not_installed')
	const [isLoading, setIsLoading] = useState(false)
	const [isWorking, setIsWorking] = useState(false)
	const [isChecking, setIsChecking] = useState(false)
	const [notConnectedYet, setNotConnectedYet] = useState(false)
	const [errorMessage, setErrorMessage] = useState<string>()
	const [undoNotice, setUndoNotice] = useState<ConnectAiNotice>()
	const [undoingId, setUndoingId] = useState<string>()
	const hasLoaded = useRef(false)

	const receive = useCallback((received: AiBridgeScreenData) => {
		setData(received)
		setState(received.state)
	}, [])

	const refresh = useCallback(() => fetchStatus().then(receive), [fetchStatus, receive])

	// Once YOLO is installed the download step is done, so a YOLO deleted later starts again from Download YOLO.
	useEffect(() => {
		if ('not_installed' !== state) {
			forgetYoloDownload()
		}
	}, [state])

	// The sidebar is read each time it opens. The spinner shows only the first time, when there is nothing to show yet.
	useEffect(() => {
		if (!isOpen) {
			return
		}

		const isFirstRead = !hasLoaded.current
		hasLoaded.current = true
		setIsLoading(isFirstRead)

		refresh()
			.catch((error: unknown) => setErrorMessage(unpackErrorResponse(error)))
			.finally(() => setIsLoading(false))
	}, [isOpen, refresh])

	// Until an AI app connects, which happens elsewhere, the sidebar keeps checking. Once connected it does not, so YOLO's
	// activity is read only when the sidebar opens.
	useEffect(() => {
		if (!isOpen || 'connected' === state) {
			return undefined
		}

		const refreshIfVisible = () => {
			if (!document.hidden) {
				refresh().catch(() => undefined)
			}
		}

		// Coming back from another tab, such as the one YOLO was installed in, reads it straight away.
		const timer = window.setInterval(refreshIfVisible, REFRESH_INTERVAL)
		document.addEventListener('visibilitychange', refreshIfVisible)

		return () => {
			window.clearInterval(timer)
			document.removeEventListener('visibilitychange', refreshIfVisible)
		}
	}, [isOpen, state, refresh])

	const activate = () => {
		setIsWorking(true)
		setErrorMessage(undefined)

		activatePlugin()
			.then(receive)
			.catch((error: unknown) => setErrorMessage(unpackErrorResponse(error)))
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

	const undo = (opId: string) => {
		setUndoingId(opId)
		setUndoNotice(undefined)

		undoChange(opId)
			.then(({ notes, status }) => {
				receive(status)
				setUndoNotice({ type: 'success', message: __('Undone. The change was put back.', 'code-snippets'), notes })
			})
			.catch((error: unknown) => {
				setUndoNotice({ type: 'error', message: unpackErrorResponse(error) })
				return refresh()
			})
			.catch(() => undefined)
			.finally(() => setUndoingId(undefined))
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
		undoNotice,
		undoingId,
		refresh,
		checkConnection,
		activatePlugin: activate,
		undoChange: undo,
		dismissLastCrash: dismissCrash
	}
}
