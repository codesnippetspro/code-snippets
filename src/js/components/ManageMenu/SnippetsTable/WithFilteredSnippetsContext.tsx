import React, { useMemo } from 'react'
import { createContextHook } from '../../../utils/bootstrap'
import { parseSnippetObject } from '../../../utils/snippets/objects'
import { getSnippetType, isSnippetActive } from '../../../utils/snippets/snippets'
import { useSnippetsList } from '../../../hooks/useSnippetsList'
import { useSnippetsFilters } from './WithSnippetsTableFilters'
import type { SnippetStatus } from './WithSnippetsTableFilters'
import type { PropsWithChildren } from 'react'
import type { Snippet } from '../../../types/Snippet'

const pushToMapArray = <K, V>(map: Map<K, V[]>, key: K, value: V) => {
	if (!map.get(key)?.push(value)) {
		map.set(key, [value])
	}
}

const partitionSnippetsByStatus = (snippets: Snippet[], activeByCondition: Map<Snippet['id'], Snippet[]>): Map<SnippetStatus, Snippet[]> =>
	snippets.reduce((acc, snippet) => {
		if (snippet.trashed) {
			pushToMapArray(acc, 'trashed', snippet)
		} else {
			pushToMapArray(acc, 'all', snippet)
			pushToMapArray(acc, isSnippetActive(snippet, activeByCondition) ? 'active' : 'inactive', snippet)
			pushToMapArray(acc, snippet.locked ? 'locked' : 'unlocked', snippet)

			if (snippet.lastActive) {
				pushToMapArray(acc, 'recently_active', snippet)
			}
		}

		return acc
	}, new Map<SnippetStatus, Snippet[]>())

const partitionActiveSnippetsByCondition = (snippets: readonly Snippet[]): Map<Snippet['conditionId'], Snippet[]> =>
	snippets.reduce((acc, snippet) => {
		if (snippet.active) {
			pushToMapArray(acc, snippet.conditionId, snippet)
		}

		return acc
	}, new Map<Snippet['conditionId'], Snippet[]>())

export interface FilteredSnippetsContext {
	hasSearchableSnippets: boolean
	snippetsByStatus: Map<SnippetStatus, Snippet[]>
	activeByCondition: Map<Snippet['conditionId'], Snippet[]>
}

const [Context, useFilteredSnippets] = createContextHook<FilteredSnippetsContext>('useFilteredSnippets')

export const WithFilteredSnippetsContext: React.FC<PropsWithChildren> = ({ children }) => {
	const { snippetsList } = useSnippetsList()
	const { currentType, currentTag, searchLineNumber, searchQueryText } = useSnippetsFilters()

	const snippets = useMemo(
		() => snippetsList ?? window.CODE_SNIPPETS_MANAGE?.snippetsList?.map(parseSnippetObject) ?? [],
		[snippetsList])

	const searchableSnippets = useMemo(
		() => snippets.filter(snippet =>
			(!currentType || getSnippetType(snippet) === currentType) &&
			(!currentTag || snippet.tags.includes(currentTag))),
		[snippets, currentType, currentTag])

	const visibleSnippets = useMemo(() => {
		const query = searchQueryText?.toLowerCase().trim()
		if (!query) {
			return searchableSnippets
		}

		const searchFields = ['name', 'desc', 'code', 'tags'] as const
		return searchableSnippets.filter(snippet => {
			if (searchLineNumber !== undefined) {
				return (snippet.code.split('\n')[searchLineNumber] ?? '').includes(query)
			}

			const matchesField = searchFields.some(field =>
				('tags' === field ? snippet.tags.join(' ') : snippet[field])
					.toLowerCase().includes(query))
			return String(snippet.id) === query || matchesField || [snippet.updatedBy, snippet.createdBy]
				.some(author => Boolean(author?.displayName.toLowerCase().includes(query)))
		})
	}, [searchableSnippets, searchQueryText, searchLineNumber])

	const activeByCondition = useMemo(
		() => partitionActiveSnippetsByCondition(snippets),
		[snippets])

	const snippetsByStatus = useMemo(
		() => partitionSnippetsByStatus(visibleSnippets, activeByCondition),
		[visibleSnippets, activeByCondition])

	const value: FilteredSnippetsContext = {
		hasSearchableSnippets: 0 < searchableSnippets.length,
		snippetsByStatus,
		activeByCondition
	}

	return <Context.Provider value={value}>{children}</Context.Provider>
}

export { useFilteredSnippets }
