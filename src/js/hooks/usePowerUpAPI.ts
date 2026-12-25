import { useMemo } from 'react'
import { REST_BASES } from '../utils/restAPI'
import { useRestAPI } from './useRestAPI'
import type { PowerUpScreenData } from '../types/PowerUp'

export interface PowerUpAPI {
	markSeen: () => Promise<PowerUpScreenData>
	setAnimated: (animated: boolean) => Promise<PowerUpScreenData>
	installTranslateWp: () => Promise<PowerUpScreenData>
	activateTranslateWp: () => Promise<PowerUpScreenData>
}

export const usePowerUpAPI = (): PowerUpAPI => {
	const { api } = useRestAPI()

	return useMemo(() => ({
		markSeen: () => api.post<PowerUpScreenData>(`${REST_BASES.powerUp}/seen`),
		setAnimated: (animated: boolean) =>
			api.post<PowerUpScreenData, { animated: boolean }>(`${REST_BASES.powerUp}/animation`, { animated }),
		installTranslateWp: () => api.post<PowerUpScreenData>(`${REST_BASES.powerUp}/translatewp/install`),
		activateTranslateWp: () => api.post<PowerUpScreenData>(`${REST_BASES.powerUp}/translatewp/activate`)
	}), [api])
}
