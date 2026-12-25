import React, { useState } from 'react'
import classnames from 'classnames'
import { __ } from '@wordpress/i18n'
import type { Dispatch, Key, SetStateAction } from 'react'
import type { ListTableColumn, ListTableRowsProps } from './ListTable'

interface CheckboxCellProps<T, K extends Key> extends Pick<TableRowsProps<T, K>, 'getKey'> {
	item: T
	selected: Set<K>
	setSelected: Dispatch<SetStateAction<Set<K>>>
}

const CheckboxCell = <T, K extends Key>({ item, selected, setSelected, getKey }: CheckboxCellProps<T, K>) =>
	<th scope="row" className="check-column">
		<label className="check-column-target">
			<input
				id={`cb-select-${getKey(item)}`}
				type="checkbox"
				name="checked[]"
				aria-label={__('Select snippet', 'code-snippets')}
				checked={selected.has(getKey(item))}
				onChange={event => {
					setSelected(previous => {
						const updated = new Set(previous)

						if (event.target.checked) {
							updated.add(getKey(item))
						} else {
							updated.delete(getKey(item))
						}

						return updated
					})
				}}
			/>
		</label>
	</th>

interface RowToggleProps {
	expanded: boolean
	onToggle: VoidFunction
}

/**
 * Opens the remaining columns of a row on narrow screens. Above the mobile
 * breakpoint every cell is visible, so the control is hidden there by CSS.
 */
const RowToggle = ({ expanded, onToggle }: RowToggleProps) =>
	<button
		type="button"
		className="snippet-row-toggle"
		aria-expanded={expanded}
		onClick={onToggle}
	>
		<span className="screen-reader-text">
			{expanded ? __('Hide row details', 'code-snippets') : __('Show row details', 'code-snippets')}
		</span>

		<svg className="snippet-row-toggle-icon" viewBox="0 0 20 20" aria-hidden="true">
			<path
				d="M5.5 7.5 10 12l4.5-4.5"
				fill="none"
				stroke="currentColor"
				strokeWidth="1.75"
				strokeLinecap="round"
				strokeLinejoin="round"
			/>
		</svg>
	</button>

interface TableCellProps<T> {
	item: T
	column: ListTableColumn<T>
	rowToggle?: RowToggleProps
}

const TableCell = <T, >({ item, column, rowToggle }: TableCellProps<T>) => {
	const isRowSummary = undefined !== rowToggle && true === column.isSummaryColumn

	const className = classnames(`${column.id}-column`, `column-${column.id}`, {
		'hidden': column.isHidden,
		'is-row-summary': isRowSummary
	})

	const contents = <>
		{undefined !== rowToggle && !isRowSummary && undefined !== column.title &&
			<span className="list-table-mobile-label" aria-hidden="true">{column.title}</span>}

		{column.render(item)}

		{undefined !== rowToggle && column.isPrimary && <RowToggle {...rowToggle} />}
	</>

	return column.isHeading
		? <th className={className}>{contents}</th>
		: <td className={className}>{contents}</td>
}

export interface TableRowsProps<T, K extends Key>
	extends Pick<ListTableRowsProps<T, K>, 'getKey' | 'columns' | 'noItems' | 'rowClassName' | 'expandableRows'> {
	items: T[]
	selected: Set<K>
	setSelected: Dispatch<SetStateAction<Set<K>>>
}

export const TableRows = <T, K extends Key>({
	items,
	getKey,
	columns,
	noItems,
	selected,
	setSelected,
	rowClassName,
	expandableRows
}: TableRowsProps<T, K>) => {
	const [expandedKeys, setExpandedKeys] = useState(() => new Set<K>())

	const toggleRow = (key: K) => {
		setExpandedKeys(previous => {
			const updated = new Set(previous)

			if (updated.has(key)) {
				updated.delete(key)
			} else {
				updated.add(key)
			}

			return updated
		})
	}

	return 0 < items.length
		? items.map(item => {
			const key = getKey(item)
			const expandable = true === expandableRows
			const expanded = expandable && expandedKeys.has(key)
			const rowToggle = expandable
				? { expanded, onToggle: () => toggleRow(key) }
				: undefined

			return (
				<tr
					key={key}
					className={classnames(
						rowClassName?.(item),
						{ 'expandable-row': expandable, 'is-row-expanded': expanded }
					)}
				>
					<CheckboxCell {...{ item, selected, setSelected, getKey }} />

					{columns.map(column =>
						<TableCell key={column.id} item={item} column={column} rowToggle={rowToggle} />)}
				</tr>
			)
		})
		: <tr className="no-items">
			<td className="colspanchange" colSpan={columns.length}>{noItems}</td>
		</tr>
}
