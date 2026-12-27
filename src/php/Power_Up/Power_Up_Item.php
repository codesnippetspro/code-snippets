<?php

namespace Code_Snippets\Power_Up;

/**
 * One product offered in the Power up panel.
 *
 * Items are registered through the `code_snippets/power_up/items` filter. The panel draws the bodies of the items this
 * plugin ships itself; an item added by another plugin gives its body as markup from `get_body_html()`, and its mark as
 * an image from `get_icon_url()`.
 *
 * @package Code_Snippets
 */
abstract class Power_Up_Item {

	/**
	 * Unique slug, such as 'ai'. Also the value of the `cs_power_up` query parameter that opens the item.
	 *
	 * @return string
	 */
	abstract public function get_id(): string;

	/**
	 * Heading text.
	 *
	 * @return string
	 */
	abstract public function get_title(): string;

	/**
	 * Sort order in the panel, lower first.
	 *
	 * @return int
	 */
	abstract public function get_priority(): int;

	/**
	 * Whether to show the item for this site and the current user.
	 *
	 * @return bool
	 */
	abstract public function is_visible(): bool;

	/**
	 * Short status for the item's heading, a state key for the script, and whether the product is installed and set up,
	 * which the heading's dot shows.
	 *
	 * @return array{label: string, state: string, ready: bool}
	 */
	abstract public function get_status(): array;

	/**
	 * One line under the heading's title that says what the item does, or empty for none.
	 *
	 * @return string
	 */
	public function get_tagline(): string {
		return '';
	}

	/**
	 * The item's main link button, whose text and address the Code Snippets cloud can change, or null for none.
	 *
	 * @return array{label: string, url: string}|null
	 */
	public function get_button(): ?array {
		return null;
	}

	/**
	 * Address of the item's mark, for an item the panel has no mark of its own for.
	 *
	 * @return string
	 */
	public function get_icon_url(): string {
		return '';
	}

	/**
	 * Markup of the item's body, for an item the panel cannot draw itself. Passed through `wp_kses_post()`.
	 *
	 * @return string
	 */
	public function get_body_html(): string {
		return '';
	}

	/**
	 * Anything else the panel's script needs to draw the item's body.
	 *
	 * @return array<string, mixed>
	 */
	public function get_data(): array {
		return [];
	}

	/**
	 * Apply the Code Snippets cloud's settings for the item beyond its title and main button, which the panel applies
	 * itself. The cloud's values are not sanitised yet.
	 *
	 * @param array<string, mixed> $item  The item's data for the script, from `to_array()`.
	 * @param array<string, mixed> $cloud The cloud's settings for the item.
	 *
	 * @return array<string, mixed>
	 */
	public function apply_cloud_settings( array $item, array $cloud ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- for items that override it.
		return $item;
	}

	/**
	 * Everything the panel's script needs about the item.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return [
			'id'       => $this->get_id(),
			'title'    => $this->get_title(),
			'tagline'  => $this->get_tagline(),
			'status'   => $this->get_status(),
			'button'   => $this->get_button(),
			'iconUrl'  => esc_url_raw( $this->get_icon_url() ),
			'bodyHtml' => wp_kses_post( $this->get_body_html() ),
			'data'     => (object) $this->get_data(),
		];
	}
}
