import React, { useEffect, useMemo, useState } from 'react'
import { __ } from '@wordpress/i18n'
import { createInterpolateElement } from '@wordpress/element'
import { type PreviewLanguage, TranslationPreviewContext } from '../../hooks/useTranslationPreview'
import { fetchConstQueryParam, fetchQueryParam, updateQueryParams } from '../../utils/urls'
import { DismissibleNotice, type NoticeType } from '../common/Notice'
import { ScreenMetaSlot } from '../common/ScreenMetaSlot'
import { Toolbar } from '../common/Toolbar'
import { UpsellPage } from '../common/UpsellDialog'
import { PowerUpButton, canPowerUp } from './PowerUp/PowerUpButton'
import messages from './PowerUp/preview-messages.json'
import { SUBPAGES, SUBPAGE_ENTRIES, type SubpageName } from './subpages'

const repositionTableOptionsSettings = (subpage: SubpageName) => {
	const screenOptionsForm = document.getElementById('adv-settings')
	if ('cloud-community' === subpage) {
		const columns = screenOptionsForm?.querySelector('input[name="snippets_cloud_columns[]"]')?.closest('fieldset')
		const pagination = screenOptionsForm?.querySelector('fieldset.screen-options')

		if (columns && pagination) {
			pagination.before(columns)
		}
		return
	}

	const tableOptions = screenOptionsForm?.querySelector<HTMLFieldSetElement>('fieldset.table-options-prefs')
	// Locate the first column-visibility fieldset that is NOT the table-options one.
	// This relies on WordPress core rendering #adv-settings with .metabox-prefs fieldsets.
	// Verified against WP 6.5+ (core/Screen_Options). If WP changes this structure the
	// reordering will silently no-op, which is acceptable — it is a cosmetic improvement only.
	const columns = Array.from(
		screenOptionsForm?.querySelectorAll<HTMLFieldSetElement>('fieldset.metabox-prefs') ?? []
	).find(fieldset => !fieldset.classList.contains('table-options-prefs'))

	if (screenOptionsForm && tableOptions && columns) {
		screenOptionsForm.insertBefore(tableOptions, columns)
	}
}

const getNotice = (result: string): { text: string, type: NoticeType } | undefined => {
	switch (result) {
		case 'deleted':
			return { text: __('Snippet <strong>deleted</strong>.', 'code-snippets'), type: 'success' }

		case 'executed':
			return { text: __('Snippet <strong>executed</strong>.', 'code-snippets'), type: 'success' }

		case 'run-once-failed':
			return {
				text: __('The snippet could not be run. Check that its code is valid and try again.', 'code-snippets'),
				type: 'error'
			}

		case 'run-once-safe-mode':
			return {
				text: __('Snippet execution is disabled on this site, so the snippet was not run.', 'code-snippets'),
				type: 'warning'
			}

		default:
			return undefined
	}
}

const PageNotices = () => {
	const [notice, setNotice] = useState(() => {
		const result = fetchQueryParam('result')
		updateQueryParams({ result: undefined })
		return result ? getNotice(result) : undefined
	})

	return notice
		? <DismissibleNotice
			className="code-snippets-notice"
			onDismiss={() => {
				setNotice(undefined)
			}}
			type={notice.type}>
			<p>{createInterpolateElement(notice.text, { strong: <strong /> })}</p>
		</DismissibleNotice>
		: null
}

interface PageContentParams {
	subpage: SubpageName
}

const PageContent: React.FC<PageContentParams> = ({ subpage }) => {
	if ('cloud-library' === subpage && 'bundles' === fetchQueryParam('tab')) {
		return <>
			<ScreenMetaSlot hidden />
			<UpsellPage />
		</>
	}

	const { Component } = SUBPAGE_ENTRIES[subpage]

	return <Component />
}

export const ManageMenu = () => {
	const [language, setLanguage] = useState<PreviewLanguage>('en')
	const subpage = useMemo(() =>
		fetchConstQueryParam('subpage', SUBPAGES) ?? SUBPAGES[0], [])

	useEffect(() => {
		if ('snippets' === subpage || 'cloud-community' === subpage) {
			repositionTableOptionsSettings(subpage)
		}
	}, [subpage])

	return (
		<TranslationPreviewContext.Provider value={{ language, setLanguage, messages }}>
			<Toolbar actions={canPowerUp() ? <PowerUpButton /> : undefined} />
			<PageNotices />
			<PageContent subpage={subpage} />
		</TranslationPreviewContext.Provider>
	)
}
