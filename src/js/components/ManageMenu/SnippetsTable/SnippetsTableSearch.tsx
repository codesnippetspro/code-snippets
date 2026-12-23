import { __, sprintf } from '@wordpress/i18n'
import React from 'react'
import { useTranslationPreview } from '../../../hooks/useTranslationPreview'
import { Button } from '../../common/Button'
import { useFilteredSnippets } from './WithFilteredSnippetsContext'
import { useSnippetsFilters } from './WithSnippetsTableFilters'

export const SearchArea = () => {
	const { translate } = useTranslationPreview()
	const { hasSearchableSnippets } = useFilteredSnippets()
	const { searchQuery, setSearchQuery } = useSnippetsFilters()

	return (
		<search className="snippets-search-area">
			<form
				className="search-box"
				aria-label={__('Search Snippets', 'code-snippets')}
				onSubmit={event => {
					event.preventDefault()
				}}
			>
				<input
					type="search"
					id="snippets_search"
					name="s"
					disabled={!hasSearchableSnippets}
					value={searchQuery ?? ''}
					aria-label={__('Search Snippets:', 'code-snippets')}
					onChange={event => setSearchQuery(event.target.value)}
					placeholder={translate(__('Search snippets', 'code-snippets'))}
				/>
			</form>
		</search>
	)
}

export const SearchResultsIndicator = () => {
	const { searchQueryText, searchLineNumber, currentTag, setSearchQuery, setCurrentTag } = useSnippetsFilters()

	return searchQueryText || currentTag
		? <p className="snippets-search-subtitle">
			{__('Search results', 'code-snippets')}

			{/* translators: %s: search query. */}
			{searchQueryText && sprintf(__(' for “%s”', 'code-snippets'), searchQueryText)}

			{/* translators: %d: code line number. */}
			{searchLineNumber && sprintf(__(' on line “%d”', 'code-snippets'), searchLineNumber)}

			{/* translators: %s: tag name. */}
			{currentTag && sprintf(__(' in tag “%s”', 'code-snippets'), currentTag)}

			{' '}
			<Button small className="clear-filters" onClick={() => {
				setSearchQuery()
				setCurrentTag()
			}}>
				{__('Clear Filters', 'code-snippets')}
			</Button>
		</p>
		: null
}
