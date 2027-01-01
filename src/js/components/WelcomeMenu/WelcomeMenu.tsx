import { __, sprintf } from '@wordpress/i18n'
import React, { useEffect, useState } from 'react'
import { useHiddenSections } from '../../hooks/useHiddenSections'
import { revealLocationHash, webUrl } from '../../utils/urls'
import { ScreenMetaSlot } from '../common/ScreenMetaSlot'
import { Toolbar } from '../common/Toolbar'
import type { ImageLinkSchema } from '../../types/schema/WelcomeSchema'

const DATA = window.CODE_SNIPPETS_WELCOME
const NewsCards = () => {
	const [loadedImages, setLoadedImages] = useState<string[]>([])

	return (
		<div className="code-snippets-updates">
			{DATA?.hero.map(({ name, follow_url, image_url }) => (
				<div key={follow_url} className="code-snippets-card code-snippets-news-item">
					<figure>
						{!loadedImages.includes(image_url) && <div className="code-snippets-loading-spinner" aria-hidden="true"></div>}
						<img
							src={webUrl(image_url)}
							alt={__('Latest news image', 'code-snippets')}
							onLoad={() => setLoadedImages(images => [...images, image_url])}
						/>
					</figure>
					<div className="code-snippets-header-wrapper">
						<h3>{name}</h3>
						<a
							className="button button-primary button-large"
							href={webUrl(follow_url)}
							target="_blank"
							rel="noopener noreferrer"
						>
							{__('Read more', 'code-snippets')}
							<span className="screen-reader-text">
								{__('(opens in a new tab)', 'code-snippets')}
							</span>
						</a>
					</div>
				</div>
			))}
		</div>
	)
}

interface PartnersProps {
	partners: ImageLinkSchema[]
}

const Partners: React.FC<PartnersProps> = ({ partners }) =>
	<>
		<h2 id="partner-deals">{__('Exclusive deals from our partners', 'code-snippets')}</h2>
		<ul className="code-snippets-partners">
			{partners.map(({ title, follow_url, image_url }) =>
				<li key={title} className="code-snippets-card">
					<figure>
						<img src={webUrl(image_url)} alt={__('Partner image', 'code-snippets')} />
					</figure>
					<div className="code-snippets-header-wrapper">
						<h3>{title}</h3>
						<a
							href={webUrl(follow_url)}
							target="_blank"
							rel="noopener noreferrer"
							aria-label={sprintf(
								/* translators: %s: partner name. */
								__('Visit %s (opens in a new tab)', 'code-snippets'),
								title
							)}
						>
							{__('Visit', 'code-snippets')}
						</a>
					</div>
				</li>)}
		</ul>
	</>

interface ArticlesProps {
	articles: ImageLinkSchema[]
}

const Articles: React.FC<ArticlesProps> = ({ articles }) =>
	<>
		<h2 id="helpful-articles">{__('Helpful articles', 'code-snippets')}</h2>
		<ul className="code-snippets-articles">
			{articles.map(({ title, follow_url, image_url, description, category }) =>
				<li key={title} className="code-snippets-card">
					<figure>
						<img src={webUrl(image_url)} alt={__('Feature image', 'code-snippets')} />
					</figure>
					<div className="code-snippets-header-wrapper">
						<p className="item-category">{category}</p>
						<h3>{title}</h3>
						<p className="item-description">{description}</p>
						<a href={webUrl(follow_url)} className="button button-secondary" target="_blank" rel="noopener noreferrer">
							{__('Read more', 'code-snippets')}
							<span className="screen-reader-text">
								{__('(opens in a new tab)', 'code-snippets')}
							</span>
						</a>
					</div>
				</li>)}
		</ul>
	</>

export const WelcomeMenu = () => {
	const hidden = useHiddenSections()
	useEffect(revealLocationHash, [])

	return (
		<>
			<Toolbar />
			<ScreenMetaSlot />

			<div className="snippets-page-header">
				<h1>{__("What's new", 'code-snippets')}</h1>
			</div>

			<hr className="wp-header-end" />

			<div className="code-snippets-welcome">
				<div className="whats-new-panel">
					{!hidden.has('updates') && <>
						<h2>{__('Updates', 'code-snippets')}</h2>
						<NewsCards />
					</>}
					{!hidden.has('articles') && DATA?.features && <Articles articles={DATA.features} />}
					{!hidden.has('deals') && DATA?.partners && <Partners partners={DATA.partners} />}
				</div>
			</div>
		</>
	)
}
