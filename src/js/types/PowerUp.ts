export interface PowerUpStatus {
	/** Short status for the item's heading, such as 'Not installed'. */
	label: string

	/** The item's own state key, such as 'connected'. */
	state: string

	/** Whether the product is installed and set up, shown as a green dot rather than an orange one. */
	ready: boolean
}

export interface PowerUpProData {
	/** A time-limited offer overrides the standard existing user discount. */
	offer: string

	/** The line under the offer, from the Code Snippets cloud, or empty for the standard one. */
	offerNote: string
	urls: {
		learn: string
	}
}

export interface PowerUpTranslateWpData {
	canInstall: boolean
	canActivate: boolean
	urls: {
		/** TranslateWP's own screen, once it is active, or empty. */
		admin: string
	}
}

export interface PowerUpButton {
	label: string
	url: string
}

export interface PowerUpItem {
	/** Unique slug, such as 'ai', 'pro' or 'translatewp'. */
	id: string
	title: string

	/** One line under the title that says what the item does, or empty. */
	tagline: string
	status: PowerUpStatus

	/** The item's main link button, which the Code Snippets cloud can change, or null for none. */
	button: PowerUpButton | null

	/** Mark of an item the panel has none of its own for, or empty. */
	iconUrl: string

	/** Body of an item the panel cannot draw itself, already sanitised, or empty. */
	bodyHtml: string
	data: Record<string, unknown>
}

export interface PowerUpScreenData {

	/** Text of the toolbar button. */
	label: string

	/** Items to show, in panel order. */
	items: PowerUpItem[]

	/** Whether the panel has an item this user has not seen yet. */
	unseen: boolean

	/** Whether the toolbar button is animated; each user can turn it off from the panel. */
	animated: boolean
}
