import { useMemo } from 'react'
import { REST_BASES } from '../utils/restAPI'
import { useRestAPI } from './useRestAPI'
import type { AiBridgeScreenData } from '../types/AiBridge'

export interface AiBridgeUndoResult {
	/** What YOLO says about the undo, such as what it could not put back. */
	notes: string[]
	status: AiBridgeScreenData
}

export interface AiBridgeAPI {
	fetchStatus: () => Promise<AiBridgeScreenData>
	installPlugin: () => Promise<AiBridgeScreenData>
	activatePlugin: () => Promise<AiBridgeScreenData>
	undoChange: (opId: string) => Promise<AiBridgeUndoResult>
	dismissLastCrash: () => Promise<AiBridgeScreenData>
}

export const useAiBridgeAPI = (): AiBridgeAPI => {
	const { api } = useRestAPI()

	return useMemo(() => ({
		fetchStatus: () => api.get<AiBridgeScreenData>(`${REST_BASES.aiBridge}/status`),
		installPlugin: () => api.post<AiBridgeScreenData>(`${REST_BASES.aiBridge}/install`),
		activatePlugin: () => api.post<AiBridgeScreenData>(`${REST_BASES.aiBridge}/activate`),
		undoChange: (opId: string) => api.post<AiBridgeUndoResult, { opId: string }>(`${REST_BASES.aiBridge}/undo`, { opId }),
		dismissLastCrash: () => api.del<AiBridgeScreenData>(`${REST_BASES.aiBridge}/last-crash`)
	}), [api])
}
