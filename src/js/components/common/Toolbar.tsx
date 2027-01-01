import { __, _x } from '@wordpress/i18n'
import classnames from 'classnames'
import React, { useRef, useState } from 'react'
import { useTranslationPreview } from '../../hooks/useTranslationPreview'
import { isLicensed, shouldShowUpsell } from '../../utils/screen'
import { installTooltipPositioning } from '../../utils/tooltips'
import { buildUrl, fetchConstQueryParam } from '../../utils/urls'
import { SUBPAGES, SUBPAGE_ENTRIES, type SubpageName } from '../ManageMenu/subpages'
import { hasSeenDemo } from './demo/useDemoSeen'
import { AiAgentIcon } from './icons/AiAgentIcon'
import { BlueprintIcon } from './icons/BlueprintIcon'
import { BundlesIcon } from './icons/BundlesIcon'
import { ChangelogIcon } from './icons/ChangelogIcon'
import { CloudIcon } from './icons/CloudIcon'
import { CommunityIcon } from './icons/CommunityIcon'
import { HelpIcon } from './icons/HelpIcon'
import { ImportIcon } from './icons/ImportIcon'
import { LibraryIcon } from './icons/LibraryIcon'
import { SearchIcon } from './icons/SearchIcon'
import { SettingsIcon } from './icons/SettingsIcon'
import { SnippetsIcon } from './icons/SnippetsIcon'
import { StatsIcon } from './icons/StatsIcon'
import { UnifiedSnippetsIcon } from './icons/UnifiedSnippetsIcon'
import { UpgradeIcon } from './icons/UpgradeIcon'
import { WhatsNewIcon } from './icons/WhatsNewIcon'
import { KebabMenu, KebabMenuLink } from './KebabMenu'
import { PromoBanner } from './PromoBanner'
import { UniversalSearch } from './UniversalSearch/UniversalSearch'
import { UpsellDialog } from './UpsellDialog'
import type { AnchorHTMLAttributes, HTMLAttributes, PropsWithChildren, ReactNode, SVGProps } from 'react'

installTooltipPositioning()

const searchParams = new URLSearchParams(window.location.search)

const managePageSlug = window.CODE_SNIPPETS?.urls.manage
	? new URL(window.CODE_SNIPPETS.urls.manage).searchParams.get('page')
	: null

const getActiveSubpage = (): SubpageName | null => {
	const page = searchParams.get('sub') ?? searchParams.get('page')

	if ('add-snippet' === page || 'edit-snippet' === page) {
		return 'snippets'
	}

	// The manage screen falls back to the first subpage for missing or unknown values.
	return page === managePageSlug
		? fetchConstQueryParam('subpage', SUBPAGES) ?? SUBPAGES[0]
		: null
}

const activeSubpage = getActiveSubpage()

const isCurrentPage = (url: string): boolean => {
	const params = new URL(url).searchParams
	const pageSlug = params.get('page')
	if (params.has('sub')) {
		return searchParams.get('page') === pageSlug && searchParams.get('sub') === params.get('sub')
	}
	return null !== pageSlug && !searchParams.get('subpage') && searchParams.get('page') === pageSlug
}

interface ToolbarIconItemProps {
	tooltip: string
}

// The trigger inside already carries this text as its accessible name, so the
// tooltip is a visual hint only and stays hidden from assistive technology.
const ToolbarIconItem: React.FC<PropsWithChildren<ToolbarIconItemProps>> = ({ tooltip, children }) =>
	<li className="tooltip tooltip-block tooltip-end toolbar-icon-item">
		{children}
		<span className="tooltip-content" aria-hidden="true">{tooltip}</span>
	</li>

const DocsLink = () =>
	<ToolbarIconItem tooltip={__('Docs', 'code-snippets')}>
		<a
			href="https://codesnippets.pro/docs"
			className="toolbar-icon-link"
			aria-label={__('Docs (opens in a new tab)', 'code-snippets')}
			target="_blank"
			rel="noopener noreferrer"
		>
			<HelpIcon width="20" height="20" aria-hidden="true" />
		</a>
	</ToolbarIconItem>

const SettingsLink = () => {
	const settingsUrl = window.CODE_SNIPPETS?.urls.settings

	return settingsUrl
		? <ToolbarIconItem tooltip={__('Settings', 'code-snippets')}>
			<a
				href={settingsUrl}
				className={classnames('toolbar-icon-link', { 'active-link': isCurrentPage(settingsUrl) })}
				aria-label={__('Settings', 'code-snippets')}
				aria-current={isCurrentPage(settingsUrl) ? 'page' : undefined}
			>
				<SettingsIcon width="20" height="20" aria-hidden="true" />
			</a>
		</ToolbarIconItem>
		: null
}

const menuIconProps = {
	width: 20,
	height: 20,
	color: 'var(--cs-menu-icon-color)',
	style: { flex: 'none' }
}

const MoreMenu = () => {
	const {
		cloud: cloudUrl,
		import: importUrl,
		stats: statsUrl,
		changelog: changelogUrl,
		welcome: welcomeUrl
	} = window.CODE_SNIPPETS?.urls ?? {}
	const isActive = [importUrl, statsUrl, welcomeUrl, changelogUrl].some(url => url && isCurrentPage(url))

	return (
		<ToolbarIconItem tooltip={__('More', 'code-snippets')}>
			<KebabMenu
				label={__('More', 'code-snippets')}
				className={classnames('toolbar-icon-menu', { 'active-link': isActive })}
			>
				{statsUrl &&
					<KebabMenuLink href={statsUrl} isCurrent={isCurrentPage(statsUrl)}>
						<StatsIcon {...menuIconProps} aria-hidden="true" />
						{__('Stats', 'code-snippets')}
					</KebabMenuLink>}

				{importUrl &&
					<KebabMenuLink href={importUrl} isCurrent={isCurrentPage(importUrl)}>
						<ImportIcon {...menuIconProps} aria-hidden="true" />
						{_x('Import', 'snippets', 'code-snippets')}
					</KebabMenuLink>}

				{welcomeUrl &&
					<KebabMenuLink href={welcomeUrl} isCurrent={isCurrentPage(welcomeUrl)}>
						<WhatsNewIcon {...menuIconProps} aria-hidden="true" />
						{__('What\'s new', 'code-snippets')}
					</KebabMenuLink>}

				{changelogUrl &&
					<KebabMenuLink href={changelogUrl} isCurrent={isCurrentPage(changelogUrl)}>
						<ChangelogIcon {...menuIconProps} aria-hidden="true" />
						{__('Changelog', 'code-snippets')}
					</KebabMenuLink>}

				<KebabMenuLink href={cloudUrl ?? 'https://codesnippets.cloud'} external>
					<CloudIcon {...menuIconProps} aria-hidden="true" />
					{__('Cloud Dashboard', 'code-snippets')}
				</KebabMenuLink>
			</KebabMenu>
		</ToolbarIconItem>
	)
}

interface UpgradeButtonProps {
	onClick: VoidFunction
}

const UpgradeButton: React.FC<UpgradeButtonProps> = ({ onClick }) =>
	<li>
		<button type="button" className="toolbar-upgrade-button" onClick={onClick}>
			<UpgradeIcon width="18" height="18" aria-hidden="true" />
			<span className="toolbar-upgrade-label">{__('Upgrade', 'code-snippets')}</span>
		</button>
	</li>

interface ToolbarProps {
	/** Controls shown at the inline-end edge of the upper row, for the current screen only. */
	actions?: ReactNode
}

const UpperNav: React.FC<ToolbarProps> = ({ actions }) => {
	const [isUpsellDialogOpen, setIsUpsellDialogOpen] = useState(false)

	return (
		<div className="code-snippets-toolbar-upper">
			<div className="toolbar-brand">
				<img
					src={`${window.CODE_SNIPPETS?.urls.plugin}/assets/icon.svg`}
					alt={__('Code Snippets logo', 'code-snippets')}
					aria-hidden="true"
				/>

				<span className="toolbar-brand-name">{__('Code Snippets', 'code-snippets')}</span>
			</div>

			<UniversalSearch />

			<nav className="toolbar-actions" aria-label={__('Main links', 'code-snippets')}>
				<ul className="toolbar-actions-list">
					{/* Screen actions take the upgrade button's place, so the two do not crowd the upper row. */}
					{shouldShowUpsell() && !actions && <UpgradeButton onClick={() => setIsUpsellDialogOpen(true)} />}
					<DocsLink />
					<SettingsLink />
					<MoreMenu />
				</ul>
			</nav>

			{actions && <div className="code-snippets-toolbar-actions">{actions}</div>}

			<UpsellDialog isOpen={isUpsellDialogOpen} setIsOpen={setIsUpsellDialogOpen} />
		</div>
	)
}

const subpageUrl = (subpage: SubpageName, tab?: 'bundles') =>
	buildUrl(window.CODE_SNIPPETS?.urls.manage, { subpage, tab })

const getActiveFeature = () => {
	if ('cloud-library' === activeSubpage || 'cloud-community' === activeSubpage) {
		return 'bundles' === searchParams.get('tab') ? 'bundles' : 'snippets'
	}

	return activeSubpage
}

const activeFeature = getActiveFeature()

const featureMenuIconProps = {
	...menuIconProps,
	width: 'var(--cs-nav-icon-size)',
	height: 'var(--cs-nav-icon-size)'
}

const CloudLinks = ({ bundles = false }: { bundles?: boolean }) => {
	const tab = bundles ? 'bundles' : undefined
	const feature = bundles ? 'bundles' : 'snippets'
	const current = activeFeature === feature ? activeSubpage : null

	return (
		<>
			<KebabMenuLink href={subpageUrl('cloud-library', tab)} isCurrent={'cloud-library' === current}>
				<LibraryIcon {...featureMenuIconProps} aria-hidden="true" />
				{bundles ? __('My Cloud Bundles', 'code-snippets') : __('My Cloud Snippets', 'code-snippets')}
				<span className="pro-chip">{_x('Pro', 'Upgrade to Pro', 'code-snippets')}</span>
			</KebabMenuLink>
			<KebabMenuLink href={subpageUrl('cloud-community', tab)} isCurrent={'cloud-community' === current}>
				<CommunityIcon {...featureMenuIconProps} aria-hidden="true" />
				{bundles ? __('Community Cloud Bundles', 'code-snippets') : __('Community Cloud Snippets', 'code-snippets')}
				{bundles && <span className="pro-chip">{_x('Pro', 'Upgrade to Pro', 'code-snippets')}</span>}
			</KebabMenuLink>
		</>
	)
}

type Feature = SubpageName | 'bundles'

interface SubpageItemProps {
	subpage: Feature
	label: string
	Icon: React.FC<SVGProps<SVGSVGElement>>
	openFeature?: Feature
	setOpenFeature?: (feature?: Feature) => void
}

const useFeatureMenu = ({ subpage, openFeature, setOpenFeature }: SubpageItemProps) => {
	const isOpen = openFeature === subpage
	const link = useRef<HTMLAnchorElement>(null)
	const firstTap = useRef(false)
	const open = () => setOpenFeature?.(subpage)
	const close = () => setOpenFeature?.()

	const itemProps: HTMLAttributes<HTMLLIElement> = {
		onPointerEnter: event => {
			if ('mouse' === event.pointerType) {
				open()
			}
		},
		onPointerLeave: event => {
			if (isOpen && 'mouse' === event.pointerType && !event.currentTarget.contains(document.activeElement)) {
				close()
			}
		},
		onBlur: event => {
			if (isOpen && !event.currentTarget.contains(event.relatedTarget)) {
				close()
			}
		},
		onKeyDownCapture: event => {
			if (isOpen && 'Escape' === event.key) {
				link.current?.focus()
				close()
			}
		}
	}

	const linkProps: AnchorHTMLAttributes<HTMLAnchorElement> = {
		onFocus: open,
		onPointerDown: event => {
			// Touch focus can open the row before the click arrives.
			firstTap.current = 'touch' === event.pointerType && !isOpen
		},
		onClick: event => {
			if (firstTap.current && event.detail) {
				event.preventDefault()
				open()
			}
			firstTap.current = false
		}
	}

	return { isOpen, link, itemProps, linkProps }
}

const SubpageItem: React.FC<PropsWithChildren<SubpageItemProps>> = props => {
	const { translate } = useTranslationPreview()
	const { subpage, Icon, children } = props
	const label = translate(props.label)
	const { isOpen, link, itemProps, linkProps } = useFeatureMenu(props)
	const bundles = 'bundles' === subpage
	const { demo, isPro } = bundles ? {} : SUBPAGE_ENTRIES[subpage]
	const href = bundles ? subpageUrl('cloud-library', 'bundles') : subpageUrl(subpage)
	const isNew = !bundles && 'announce' === demo && shouldShowUpsell() && !hasSeenDemo(subpage)

	return (
		<li {...children && itemProps}>
			<a
				ref={link}
				{...children && linkProps}
				aria-expanded={children ? isOpen : undefined}
				href={href}
				className={classnames(`${subpage}-link`, { 'active-link': subpage === activeFeature })}
			>
				<Icon
					width="var(--cs-nav-icon-size)"
					height="var(--cs-nav-icon-size)"
					color={subpage === activeFeature ? 'var(--cs-color-accent)' : 'var(--cs-color-text-subtle)'}
					style={{ flex: 'none', transition: 'color 120ms ease-out' }}
					aria-hidden="true"
				/>
				<span className="toolbar-nav-label">{label}</span>
				{demo && (isNew
					? <span className="new-chip">{__('New', 'code-snippets')}</span>
					: <span className="demo-chip">{__('Demo', 'code-snippets')}</span>)}
				{isPro && !isLicensed() && <span className="pro-chip">{__('Pro', 'code-snippets')}</span>}
			</a>
			{isOpen && (
				<ul
					className="kebab-menu-popover"
					aria-label={label}
					onFocus={event => {
						if (event.target.matches(':focus-visible')) {
							event.target.scrollIntoView({ block: 'nearest', inline: 'center' })
						}
					}}
				>
					{children}
				</ul>)}
		</li>
	)
}

const FeatureMenus = () => {
	const { translate } = useTranslationPreview()
	const [openFeature, setOpenFeature] = useState<Feature>()
	const menu = { openFeature, setOpenFeature }

	return (
		<>
			<SubpageItem subpage="snippets" label={__('Snippets', 'code-snippets')} Icon={SnippetsIcon} {...menu}>
				<KebabMenuLink href={subpageUrl('snippets')} isCurrent={'snippets' === activeSubpage}>
					<SnippetsIcon {...featureMenuIconProps} aria-hidden="true" />
					{translate(__('My Local Snippets', 'code-snippets'))}
				</KebabMenuLink>
				<CloudLinks />
			</SubpageItem>

			<SubpageItem subpage="bundles" label={__('Bundles', 'code-snippets')} Icon={BundlesIcon} {...menu}>
				<CloudLinks bundles />
			</SubpageItem>
		</>
	)
}

const LowerNav = () =>
	<div className="code-snippets-toolbar-lower">
		<nav aria-label={__('Main features', 'code-snippets')}>
			<ul>
				{/* Search is reached from the search bar, so its tab only appears while it is open. */}
				{'search' === activeSubpage && (
					<SubpageItem
						subpage="search"
						label={__('Search', 'code-snippets')}
						Icon={SearchIcon}
					/>)}

				<FeatureMenus />

				<SubpageItem
					subpage="blueprints"
					label={__('Blueprints', 'code-snippets')}
					Icon={BlueprintIcon}
				/>

				<SubpageItem
					subpage="ai-agent"
					label={__('AI Agent', 'code-snippets')}
					Icon={AiAgentIcon}
				/>

				<SubpageItem
					subpage="unified-snippets"
					label={__('Unified Snippets', 'code-snippets')}
					Icon={UnifiedSnippetsIcon}
				/>
			</ul>
		</nav>
	</div>

export const Toolbar: React.FC<ToolbarProps> = ({ actions }) =>
	<div className="code-snippets-toolbar">
		<PromoBanner />
		<UpperNav actions={actions} />
		<LowerNav />
	</div>
