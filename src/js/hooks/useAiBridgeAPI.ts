import { useMemo } from 'react'
import { REST_BASES } from '../utils/restAPI'
import { useRestAPI } from './useRestAPI'
import type { AiBridgeScreenData } from '../types/AiBridge'

export interface AiBridgeAPI {
	fetchStatus: () => Promise<AiBridgeScreenData>
	installPlugin: () => Promise<AiBridgeScreenData>
	activatePlugin: () => Promise<AiBridgeScreenData>
	dismissLastCrash: () => Promise<AiBridgeScreenData>
}

export const useAiBridgeAPI = (): AiBridgeAPI => {
	const { api } = useRestAPI()

	return useMemo(() => ({
		fetchStatus: () => api.get<AiBridgeScreenData>(`${REST_BASES.aiBridge}/status`),
		installPlugin: () => api.post<AiBridgeScreenData>(`${REST_BASES.aiBridge}/install`),
		activatePlugin: () => api.post<AiBridgeScreenData>(`${REST_BASES.aiBridge}/activate`),
		dismissLastCrash: () => api.del<AiBridgeScreenData>(`${REST_BASES.aiBridge}/last-crash`)
	}), [api])
}
