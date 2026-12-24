import { useCallback, useState } from 'react'

const STORAGE_KEY = 'code_snippets_yolo_downloaded'

// Storage can be turned off or full; the step then lasts while the sidebar is open.
const readRemembered = (): boolean => {
	try {
		return '1' === window.localStorage.getItem(STORAGE_KEY)
	} catch {
		return false
	}
}

/** Forget that the download was started, so the next YOLO to be set up starts from its download. */
export const forgetYoloDownload = (): void => {
	try {
		window.localStorage.removeItem(STORAGE_KEY)
	} catch {
		// Nothing was remembered.
	}
}

export interface YoloDownload {

	/** Whether the download was started in this browser. Whether it finished cannot be known. */
	isStarted: boolean
	start: VoidFunction
}

/**
 * Whether the person has already clicked to download YOLO, kept so the next step is still offered after a reload.
 */
export const useYoloDownload = (): YoloDownload => {
	const [isStarted, setIsStarted] = useState(readRemembered)

	const start = useCallback(() => {
		setIsStarted(true)

		try {
			window.localStorage.setItem(STORAGE_KEY, '1')
		} catch {
			// Not remembered.
		}
	}, [])

	return { isStarted, start }
}
