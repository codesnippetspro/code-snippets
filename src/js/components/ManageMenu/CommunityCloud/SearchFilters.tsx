import { __ } from '@wordpress/i18n'
import React from 'react'
import { SNIPPET_TYPES } from '../../../types/Snippet'
import { SNIPPET_TYPE_LABELS } from '../../../utils/snippets/snippets'
import { SnippetTypeSelect } from '../../common/SnippetTypeSelect'
import { useCloudSearch } from './WithCloudSearchContext'
import type { SnippetType } from '../../../types/Snippet'
import type { SnippetTypeOption } from '../../common/SnippetTypeSelect'
import type { CloudFilterOption } from './WithCloudSearchContext'

const CLOUD_TYPE_ALIASES = new Map<string, SnippetType>([
	['javascript', 'js'],
	['condition', 'cond'],
	['conditions', 'cond']
])

const toTypeOption = ({ id, name }: CloudFilterOption): SnippetTypeOption => {
	const key = name.trim().toLowerCase()
	const type = CLOUD_TYPE_ALIASES.get(key) ?? SNIPPET_TYPES.find(candidate => candidate === key)

	return { value: String(id), type, label: type ? SNIPPET_TYPE_LABELS[type] : name }
}

const typeOrder = ({ type }: SnippetTypeOption) =>
	type ? SNIPPET_TYPES.indexOf(type) : SNIPPET_TYPES.length

interface CloudFilterProps {
	id: string
	label: string
	allLabel: string
	options?: CloudFilterOption[]
	value: string | number
	onChange: (value: string) => void
}

const CloudFilter = ({ id, label, allLabel, options, value, onChange }: CloudFilterProps) =>
	options?.length
		? <select
			id={id}
			aria-label={label}
			className="cloud-search-category-filter"
			value={value}
			onChange={event => onChange(event.target.value)}
		>
			<option value="">{allLabel}</option>
			{options.map(option => <option key={option.id} value={option.id}>{option.name}</option>)}
		</select>
		: null

export const SearchFilters = () => {
	const { availableFilters: { categories, types, statuses }, searchParams, doSearch } = useCloudSearch()

	if (!categories?.length && !types?.length && !statuses?.length) {
		return null
	}

	return (
		<div className="alignleft actions">
			{!!types?.length && <SnippetTypeSelect
				label={__('Snippet Type', 'code-snippets')}
				options={types.map(toTypeOption).sort((a, b) => typeOrder(a) - typeOrder(b))}
				value={searchParams.type}
				onChange={type => doSearch({ type })}
				onSelectAll={() => doSearch({ type: '' })}
			/>}
			<CloudFilter
				id="cloud-search-categories"
				label={__('Snippet Category', 'code-snippets')}
				allLabel={__('All Categories', 'code-snippets')}
				options={categories}
				value={searchParams.category}
				onChange={category => doSearch({ category })}
			/>
			<CloudFilter
				id="cloud-search-statuses"
				label={__('Snippet Status', 'code-snippets')}
				allLabel={__('All Statuses', 'code-snippets')}
				options={statuses}
				value={searchParams.status}
				onChange={status => doSearch({ status: Number(status) })}
			/>
		</div>
	)
}
