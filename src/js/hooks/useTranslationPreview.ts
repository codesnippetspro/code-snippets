import { createContext, useContext } from 'react'
import type messages from '../components/ManageMenu/PowerUp/preview-messages.json'

export type PreviewLanguage = 'en' | 'es' | 'fr' | 'de'

interface TranslationPreview {
	language: PreviewLanguage
	setLanguage: (language: PreviewLanguage) => void
	messages?: typeof messages
}

export const TranslationPreviewContext = createContext<TranslationPreview>({
	language: 'en',
	setLanguage: () => undefined
})

export const useTranslationPreview = (group: keyof typeof messages = 'labels') => {
	const { language, setLanguage, messages: catalog } = useContext(TranslationPreviewContext)
	const entries: Record<string, Record<Exclude<PreviewLanguage, 'en'>, string>> | undefined = catalog?.[group]

	const translate = (text: string, target = language): string =>
		'en' === target ? text : entries?.[text]?.[target] ?? text

	return { language, setLanguage, translate }
}
