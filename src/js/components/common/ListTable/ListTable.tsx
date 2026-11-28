import React, { useMemo, useState } from 'react'
import classnames from 'classnames'
import { fetchQueryParam } from '../../../utils/urls'
import { ColumnHeadings } from './ColumnHeadings'
import { TableRows } from './TableRows'
import { TableNavigation } from './TableNavigation'
import type { ColumnHeadingsProps } from './ColumnHeadings'
import type { Key, ReactNode } from 'react'

export interface ListTableColumn<T> {
	id: Key
	title?: ReactNode
	render: (item: T) => ReactNode
	isHidden?: boolean
	isPrimary?: boolean
	isHeading?: boolean

	/** Stays in the collapsed row when the table shows expandable rows. */
	isSummaryColumn?: boolean

	sortedValue?: (item: T) => Key
	defaultSortDirection?: ListTableSortDirection
}

export type ListTableSortDirection = 'asc' | 'desc'

export interface ListTableAction<A extends string> {
	key: A
	label: string
	group?: string
}

export interface ListTableNavProps<K extends Key, A extends string> {
	actions?: ListTableAction<A>[]
	doAction?: (action: A, selected: Set<K>) => Promise<void>
	disabled?: boolean
	extraTableNav?: (which: 'top' | 'bottom') => ReactNode
	endTableNav?: (which: 'top' | 'bottom') => ReactNode
}

export interface ListTableRowsProps<T, K extends Key> {
	getKey: (item: T) => K
	columns: ListTableColumn<T>[]
	noItems?: ReactNode
	rowClassName?: (item: T) => string

	/**
	 * Open the non-summary columns behind a per-row toggle on narrow screens.
	 * The layout itself is CSS, this only enables the control.
	 */
	expandableRows?: boolean
}

export interface ListTablePaginationProps {
	totalPages?: number
	pageSearchParam?: string
}

export interface ListTableBorderProps {
	fixed?: boolean
	striped?: boolean
	className?: string
}

export const sortTableItems = <T, >(
	items: T[],
	sortColumn: ListTableColumn<T> | undefined,
	sortDirection: ListTableSortDirection
): T[] =>
	items.toSorted((itemA, itemB) => {
		const valueA = sortColumn?.sortedValue?.(itemA)
		const valueB = sortColumn?.sortedValue?.(itemB)

		if (valueA === undefined || valueB === undefined) {
			return 0
		}

		if (valueA < valueB) {
			return 'asc' === sortDirection ? -1 : 1
		}

		if (valueA > valueB) {
			return 'asc' === sortDirection ? 1 : -1
		}

		return 0
	})

const pageItems = <T, >(
	items: T[],
	{ currentPage, totalPages }: { currentPage: number; totalPages?: number }
): T[] => {
	if (totalPages) {
		const itemsPerPage = Math.ceil(items.length / totalPages)
		const start = (currentPage - 1) * itemsPerPage
		const end = start + itemsPerPage
		return items.slice(start, end)
	} else {
		return items
	}
}

const getVisibleSelected = <T, K extends Key>(
	visibleItems: T[],
	getKey: (item: T) => K,
	selected: Set<K>
): Set<K> =>
	new Set(visibleItems.map(getKey).filter(key => selected.has(key)))

interface TableBorderProps<T, K extends Key>
	extends ListTableBorderProps, Omit<ColumnHeadingsProps<T, K>, 'which'> {
	children: ReactNode
}

const TableBorder = <T, K extends Key>({
	fixed,
	striped,
	children,
	className,
	...tableHeadingsProps
}: TableBorderProps<T, K>) => (
	<table className={classnames('wp-list-table widefat', { striped, fixed }, className)}>
		<thead>
			<ColumnHeadings which="head" {...tableHeadingsProps} />
		</thead>
		<tbody>
			{children}
		</tbody>
		<tfoot>
			<ColumnHeadings which="foot" {...tableHeadingsProps} />
		</tfoot>
	</table>
)

export interface ListTableProps<T, K extends Key, A extends string> extends ListTableBorderProps,
	ListTableNavProps<K, A>,
	ListTablePaginationProps,
	ListTableRowsProps<T, K> {
	items: T[]
	beforeTable?: ReactNode
	selectAllControl?: boolean

	/** Column and direction to sort by before the reader touches a heading. */
	initialSort?: { columnId: string, direction: ListTableSortDirection }
}

export const ListTable = <T, K extends Key, A extends string = never>({
	items,
	getKey,
	totalPages,
	pageSearchParam = 'paged',
	initialSort,
	...tableProps
}: ListTableProps<T, K, A>) => {
	const [sortColumn, setSortColumn] = useState<ListTableColumn<T> | undefined>(
		() => initialSort
			? tableProps.columns.find(column => column.id === initialSort.columnId && column.sortedValue)
			: undefined
	)
	const [currentPage, setCurrentPage] = useState(
		() => pageSearchParam && Number(fetchQueryParam(pageSearchParam)) || 1
	)
	const [sortDirection, setSortDirection] = useState<ListTableSortDirection>(
		() => initialSort?.direction ?? 'asc'
	)

	const visibleItems: T[] = useMemo(
		() => pageItems(sortTableItems(items, sortColumn, sortDirection), { currentPage, totalPages }),
		[items, sortColumn, sortDirection, currentPage, totalPages])

	return (
		<PartialDataListTable
			getKey={getKey}
			totalItems={items.length}
			totalPages={totalPages}
			visibleItems={visibleItems}
			pageSearchParam={pageSearchParam}
			{...{ sortColumn, sortDirection, currentPage, setSortColumn, setSortDirection, setCurrentPage }}
			{...tableProps}
		/>
	)
}

export interface PartialDataListTableProps<T, K extends Key, A extends string>
	extends ListTablePaginationProps,
	ListTableBorderProps,
	ListTableRowsProps<T, K>,
	ListTableNavProps<K, A> {
	sortColumn: ListTableColumn<T> | undefined
	totalItems: number
	currentPage: number
	visibleItems: T[]
	beforeTable?: ReactNode
	selectAllControl?: boolean
	setSortColumn: (column: ListTableColumn<T> | undefined) => void
	sortDirection?: ListTableSortDirection
	setCurrentPage: (page: number) => void
	setSortDirection: (direction: ListTableSortDirection) => void
}

export const PartialDataListTable = <T, K extends Key, A extends string>({
	getKey,
	actions,
	columns,
	noItems,
	doAction,
	disabled = false,
	expandableRows,
	className,
	totalItems,
	totalPages,
	currentPage,
	beforeTable,
	endTableNav,
	rowClassName,
	visibleItems,
	sortDirection = 'asc',
	extraTableNav,
	selectAllControl,
	setCurrentPage,
	pageSearchParam,
	...tableBorderProps
}: PartialDataListTableProps<T, K, A>) => {
	const [selected, setSelected] = useState(() => new Set<K>())

	return (
		<TableNavigation
			totalItems={totalItems}
			selected={getVisibleSelected(visibleItems, getKey, selected)}
			selectAllKeys={selectAllControl ? visibleItems.map(getKey) : undefined}
			{...{ actions, doAction, extraTableNav, endTableNav, disabled, currentPage, totalPages }}
			{...{ pageSearchParam, setSelected, setCurrentPage }}
		>
			{beforeTable}

			<TableBorder
				items={visibleItems}
				{...tableBorderProps}
				className={classnames(className, { 'expandable-rows': true === expandableRows })}
				{...{ getKey, columns, selected, setSelected, sortDirection }}
			>
				<TableRows
					items={visibleItems}
					{...{ getKey, columns, noItems, rowClassName, expandableRows, selected, setSelected }}
				/>
			</TableBorder>
		</TableNavigation>
	)
}
