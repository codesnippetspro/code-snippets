const CHANGELOG_MARKER = '<!-- CHANGELOG ENTRIES -->'
const CHANGELOG_ENTRY_LIMIT = 5

export const buildReadme = (readme: string, changelog: string): string => {
	if (!readme.includes(CHANGELOG_MARKER)) {
		throw new Error('src/readme.txt is missing the changelog marker.')
	}

	const entries = changelog.replace(/\r\n/g, '\n').split(/(?=^## )/m)
		.filter(entry => entry.startsWith('## '))
		.slice(0, CHANGELOG_ENTRY_LIMIT)

	if (0 === entries.length) {
		throw new Error('CHANGELOG.md contains no release entries.')
	}

	const formatted = entries.join('').trim()
		.replace(/^## \[(?<version>[^\]]+)](?<date>.*)$/gm, '= $<version>$<date> =')
		.replace(/^## (?<heading>.+)$/gm, '= $<heading> =')
		.replace(/^### (?<heading>.+)\n*$/gm, '__$<heading>__\n')

	return readme.replace(CHANGELOG_MARKER, () => formatted)
}
