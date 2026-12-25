<?php

namespace Code_Snippets\Power_Up;

use Code_Snippets\AI_Bridge\AI_Bridge;
use Code_Snippets\Client\Welcome_Client;
use function Code_Snippets\code_snippets;

/**
 * The Power up panel on the Snippets screen: the toolbar button and the products it offers.
 *
 * Each product is a `Power_Up_Item`, registered through the `code_snippets/power_up/items` filter and shown in
 * priority order. The panel ships in the free edition only.
 *
 * The Code Snippets cloud can adjust the panel through the `power_up` section of the welcome data: whether the button
 * shows, its label, the order of the items, hiding an item, and each item's title and main button. Anything it leaves
 * out keeps the plugin's own default.
 *
 * Trust model: the cloud's settings are read from the cached welcome data, never fetched here. Text is shown as plain
 * text, and a button address is used only when it is an https address on one of the hosts allowed by the
 * `code_snippets/power_up/allowed_hosts` filter, or an address in this site's admin.
 *
 * @package Code_Snippets
 */
class Power_Up {

	/**
	 * User option listing the items the user has seen in the panel, for this site.
	 */
	public const SEEN_OPTION = 'code_snippets_power_up_seen';

	/**
	 * User option set when the user has turned off the toolbar button's animation, for this site.
	 */
	public const STILL_OPTION = 'code_snippets_power_up_still';

	/**
	 * Query parameter that opens the panel on one item.
	 */
	public const QUERY_PARAM = 'cs_power_up';

	/**
	 * Hosts, with their subdomains, that the cloud may point the panel's buttons to.
	 */
	public const ALLOWED_HOSTS = [
		'codesnippets.pro',
		'codesnippets.cloud',
		'yolo.rocks',
		'yolo-plugin.cloud',
		'translatewp.ai',
		'wordpress.org',
	];

	/**
	 * AI Bridge integration.
	 *
	 * @var AI_Bridge
	 */
	private AI_Bridge $ai_bridge;

	/**
	 * Class constructor.
	 *
	 * @param AI_Bridge $ai_bridge AI Bridge integration.
	 */
	public function __construct( AI_Bridge $ai_bridge ) {
		$this->ai_bridge = $ai_bridge;
	}

	/**
	 * Whether this is the Pro edition of the plugin.
	 *
	 * @return bool
	 */
	protected function is_pro_edition(): bool {
		return defined( 'CODE_SNIPPETS_PRO' ) && CODE_SNIPPETS_PRO;
	}

	/**
	 * The cloud's settings for the panel.
	 *
	 * @return array{
	 *     enabled: ?bool,
	 *     label: string,
	 *     items: array<int, array{
	 *         id: string,
	 *         title: string,
	 *         hidden: bool,
	 *         button_label: string,
	 *         button_url: string,
	 *         offer_text: string,
	 *         offer_note: string,
	 *         offer_ends: string
	 *     }>
	 * }
	 */
	protected function get_cloud_settings(): array {
		return Welcome_Client::get_power_up();
	}

	/**
	 * The cloud's settings for each item it names, by item ID, in the cloud's order.
	 *
	 * @return array<string, array<string, string|bool>>
	 */
	private function get_cloud_items(): array {
		return array_column( $this->get_cloud_settings()['items'], null, 'id' );
	}

	/**
	 * Whether the panel may be shown to the current user at all, before looking at its items.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$allowed = code_snippets()->current_user_can() && ! is_network_admin();

		/**
		 * Filters whether the Power up button is shown on the Snippets screen. It is shown in the free edition only,
		 * unless the Code Snippets cloud turns it off.
		 *
		 * @param bool $enabled Whether the button is shown.
		 */
		return $allowed && apply_filters(
			'code_snippets/power_up/enabled',
			! $this->is_pro_edition() && false !== $this->get_cloud_settings()['enabled']
		);
	}

	/**
	 * The items to show the current user, in panel order.
	 *
	 * Items the cloud names come first, in its order; the rest follow by priority.
	 *
	 * @return Power_Up_Item[]
	 */
	public function get_items(): array {
		if ( ! $this->is_enabled() ) {
			return [];
		}

		$items = [
			new AI_Item( $this->ai_bridge ),
			new Pro_Item(),
			new TranslateWP_Item(),
		];

		/**
		 * Filters the products offered in the Power up panel.
		 *
		 * @param Power_Up_Item[] $items Items, in any order; the panel sorts them by priority.
		 */
		$items = apply_filters( 'code_snippets/power_up/items', $items );

		$cloud_items = $this->get_cloud_items();
		$visible = [];

		foreach ( is_array( $items ) ? $items : [] as $item ) {
			if (
				$item instanceof Power_Up_Item &&
				! isset( $visible[ $item->get_id() ] ) &&
				empty( $cloud_items[ $item->get_id() ]['hidden'] ) &&
				$item->is_visible()
			) {
				$visible[ $item->get_id() ] = $item;
			}
		}

		$cloud_order = array_flip( array_keys( $cloud_items ) );
		$registered_order = array_flip( array_keys( $visible ) );

		$sort_key = static fn( Power_Up_Item $item ): array => [
			$cloud_order[ $item->get_id() ] ?? PHP_INT_MAX,
			$item->get_priority(),
			$registered_order[ $item->get_id() ],
		];

		uasort( $visible, static fn( Power_Up_Item $a, Power_Up_Item $b ): int => $sort_key( $a ) <=> $sort_key( $b ) );

		return array_values( $visible );
	}

	/**
	 * Find a visible item.
	 *
	 * @param string $id Item ID.
	 *
	 * @return Power_Up_Item|null
	 */
	public function get_item( string $id ): ?Power_Up_Item {
		foreach ( $this->get_items() as $item ) {
			if ( $item->get_id() === $id ) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Whether the panel has anything to show the current user.
	 *
	 * @return bool
	 */
	public function is_visible(): bool {
		return [] !== $this->get_items();
	}

	/**
	 * Text of the toolbar button.
	 *
	 * @return string
	 */
	public function get_label(): string {
		$label = sanitize_text_field( $this->get_cloud_settings()['label'] );
		return '' === $label ? __( 'Power up', 'code-snippets' ) : $label;
	}

	/**
	 * Whether the cloud may point a button to an address.
	 *
	 * @param string $url Address.
	 *
	 * @return bool
	 */
	public static function is_allowed_url( string $url ): bool {
		if ( 0 === strpos( $url, admin_url() ) ) {
			return true;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || isset( $parts['user'] ) ) {
			return false;
		}

		/**
		 * Filters the hosts, with their subdomains, that the Code Snippets cloud may point the Power up panel's buttons to.
		 *
		 * @param string[] $hosts Host names.
		 */
		$hosts = (array) apply_filters( 'code_snippets/power_up/allowed_hosts', self::ALLOWED_HOSTS );
		$host = strtolower( $parts['host'] );

		foreach ( $hosts as $allowed ) {
			$allowed = strtolower( (string) $allowed );

			if ( $host === $allowed || substr( $host, -strlen( ".$allowed" ) ) === ".$allowed" ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * An item's data for the script, with the cloud's title and button in place of the item's own where it gives them.
	 *
	 * @param Power_Up_Item                   $item  Item.
	 * @param array<string, string|bool>|null $cloud The cloud's settings for the item, if any.
	 *
	 * @return array<string, mixed>
	 */
	private static function apply_cloud_item( Power_Up_Item $item, ?array $cloud ): array {
		$data = $item->to_array();

		if ( ! $cloud ) {
			return $data;
		}

		$title = sanitize_text_field( $cloud['title'] ?? '' );

		if ( '' !== $title ) {
			$data['title'] = $title;
		}

		// The cloud changes a button the item has; it does not add one.
		if ( is_array( $data['button'] ) ) {
			$label = sanitize_text_field( $cloud['button_label'] ?? '' );
			$url = $cloud['button_url'] ?? '';

			if ( '' !== $label ) {
				$data['button']['label'] = $label;
			}

			if ( '' !== $url && self::is_allowed_url( $url ) ) {
				$data['button']['url'] = esc_url_raw( $url );
			}
		}

		return $item->apply_cloud_settings( $data, $cloud );
	}

	/**
	 * IDs of the visible items.
	 *
	 * @return string[]
	 */
	private function get_item_ids(): array {
		return array_map( static fn( Power_Up_Item $item ): string => $item->get_id(), $this->get_items() );
	}

	/**
	 * The items the current user has seen in the panel.
	 *
	 * @return string[]
	 */
	public function get_seen_ids(): array {
		$seen = get_user_option( self::SEEN_OPTION );
		return is_array( $seen ) ? array_values( array_filter( $seen, 'is_string' ) ) : [];
	}

	/**
	 * Whether the panel has an item the current user has not seen yet, so the button marks it as new.
	 *
	 * Items that are removed later do not count, so only adding an item marks the panel as new again.
	 *
	 * @return bool
	 */
	public function has_unseen(): bool {
		return [] !== array_diff( $this->get_item_ids(), $this->get_seen_ids() );
	}

	/**
	 * Record that the current user has opened the panel and seen every item in it.
	 *
	 * @return void
	 */
	public function mark_seen(): void {
		$seen = array_values( array_unique( array_merge( $this->get_seen_ids(), $this->get_item_ids() ) ) );
		update_user_option( get_current_user_id(), self::SEEN_OPTION, $seen );
	}

	/**
	 * Whether the toolbar button is animated for the current user. It is until they turn it off.
	 *
	 * @return bool
	 */
	public function is_animated(): bool {
		return ! get_user_option( self::STILL_OPTION );
	}

	/**
	 * Turn the toolbar button's animation on or off for the current user.
	 *
	 * @param bool $animated Whether the button is animated.
	 *
	 * @return void
	 */
	public function set_animated( bool $animated ): void {
		if ( $animated ) {
			delete_user_option( get_current_user_id(), self::STILL_OPTION );
		} else {
			update_user_option( get_current_user_id(), self::STILL_OPTION, true );
		}
	}

	/**
	 * Everything the button and panel need on page load.
	 *
	 * @return array{label: string, items: array<int, array<string, mixed>>, unseen: bool, animated: bool}
	 */
	public function get_screen_data(): array {
		$cloud_items = $this->get_cloud_items();

		return [
			'label'    => $this->get_label(),
			'items'    => array_map(
				static fn( Power_Up_Item $item ): array => self::apply_cloud_item( $item, $cloud_items[ $item->get_id() ] ?? null ),
				$this->get_items()
			),
			'unseen'   => $this->has_unseen(),
			'animated' => $this->is_animated(),
		];
	}
}
