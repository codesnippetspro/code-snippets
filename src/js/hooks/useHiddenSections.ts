import { useEffect, useState } from 'react'

const readHiddenSections = () => new Set(Array.from(
	document.querySelectorAll<HTMLInputElement>('#adv-settings .hide-column-tog:not(:checked)'),
	toggle => toggle.value
))

export const useHiddenSections = () => {
	const [hidden, setHidden] = useState(readHiddenSections)

	useEffect(() => {
		// WordPress otherwise reads hidden table headers, which these screens lack.
		window.columns?.useCheckboxesForHidden()
		const form = document.getElementById('adv-settings')
		const update = () => setHidden(readHiddenSections())

		form?.addEventListener('change', update)
		return () => form?.removeEventListener('change', update)
	}, [])

	return hidden
}
