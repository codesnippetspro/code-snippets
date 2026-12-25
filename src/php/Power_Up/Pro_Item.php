<?php

namespace Code_Snippets\Power_Up;

use DateTimeZone;

use function Code_Snippets\code_snippets;
use function Code_Snippets\Settings\get_setting;

/**
 * "Code Snippets Pro": what this site's free plan leaves locked, and the way to upgrade.
 *
 * @package Code_Snippets
 */
class Pro_Item extends Power_Up_Item {

	/**
	 * Upgrade offer for existing users.
	 */
	public const UPGRADE_URL = 'https://codesnippets.pro/upgrade-offer/';

	/**
	 * Overview of Pro features.
	 */
	public const FEATURES_URL = 'https://codesnippets.pro/';

	/**
	 * Unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'pro';
	}

	/**
	 * Heading text.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Do more with snippets', 'code-snippets' );
	}

	/**
	 * One line under the heading's title.
	 *
	 * @return string
	 */
	public function get_tagline(): string {
		return __( 'Try AI Agent, CSS, Conditions and more', 'code-snippets' );
	}

	/**
	 * Sort order in the panel.
	 *
	 * @return int
	 */
	public function get_priority(): int {
		return 10;
	}

	/**
	 * Shown on the free plan only, and not to people who have turned off the plugin's upgrade prompts.
	 *
	 * @return bool
	 */
	public function is_visible(): bool {
		return ! code_snippets()->licensing->is_licensed() && ! get_setting( 'general', 'hide_upgrade_menu' );
	}

	/**
	 * The plan in use.
	 *
	 * @return array{label: string, state: string, ready: bool}
	 */
	public function get_status(): array {
		return [
			'label' => __( 'Free plan', 'code-snippets' ),
			'state' => 'free',
			'ready' => false,
		];
	}

	/**
	 * Add the panel's UTM parameters to a codesnippets.pro address.
	 *
	 * @param string $url     Address to tag.
	 * @param string $content What on the panel the link is, for `utm_content`.
	 *
	 * @return string
	 */
	private static function tag_url( string $url, string $content ): string {

		/**
		 * Filters the UTM campaign of the Power up panel's links to codesnippets.pro.
		 *
		 * @param string $campaign Campaign slug.
		 */
		$campaign = (string) apply_filters( 'code_snippets/power_up/pro_campaign', 'power-up' );

		return add_query_arg(
			[
				'utm_source'   => 'plugin',
				'utm_medium'   => 'power-up',
				'utm_campaign' => rawurlencode( $campaign ),
				'utm_content'  => rawurlencode( $content ),
			],
			$url
		);
	}

	/**
	 * "Upgrade to Pro", to the existing user offer.
	 *
	 * @return array{label: string, url: string}
	 */
	public function get_button(): array {
		return [
			'label' => __( 'Upgrade to Pro', 'code-snippets' ),
			'url'   => self::tag_url( self::UPGRADE_URL, 'upgrade' ),
		];
	}

	/**
	 * The current offer, while it runs.
	 *
	 * @return string Offer text, or empty when there is none or it has ended.
	 */
	private function get_offer(): string {

		/**
		 * Filters the offer shown beside "Upgrade to Pro".
		 *
		 * @param array{text?: string, ends?: string} $offer Offer text, and when it ends as a date and time that
		 *                                                  `strtotime()` reads, in UTC. No offer by default.
		 */
		$offer = apply_filters( 'code_snippets/power_up/pro_offer', [] );

		if ( ! is_array( $offer ) || empty( $offer['text'] ) || ! is_string( $offer['text'] ) ) {
			return '';
		}

		$ends = isset( $offer['ends'] ) && is_string( $offer['ends'] ) ? strtotime( $offer['ends'] . ' UTC' ) : false;

		return false !== $ends && $ends > time() ? $offer['text'] : '';
	}

	/**
	 * Whether an offer with this end date is still running.
	 *
	 * @param string $ends End date and time in UTC, such as `2026-12-31T23:59`, or empty for no end.
	 *
	 * @return bool False for an end date that has passed or cannot be read.
	 */
	private static function is_running( string $ends ): bool {
		if ( '' === $ends ) {
			return true;
		}

		$end = date_create_immutable( $ends, new DateTimeZone( 'UTC' ) );

		return $end && $end->getTimestamp() > time();
	}

	/**
	 * The Code Snippets cloud's offer text and the line under it, in place of the standard existing user offer, until
	 * the offer ends. A site's own offer, from the `code_snippets/power_up/pro_offer` filter, comes first.
	 *
	 * @param array<string, mixed> $item  The item's data for the script.
	 * @param array<string, mixed> $cloud The cloud's settings for the item.
	 *
	 * @return array<string, mixed>
	 */
	public function apply_cloud_settings( array $item, array $cloud ): array {
		$data = (array) $item['data'];
		$ends = isset( $cloud['offer_ends'] ) && is_string( $cloud['offer_ends'] ) ? $cloud['offer_ends'] : '';

		if ( '' !== $data['offer'] || ! self::is_running( $ends ) ) {
			return $item;
		}

		$fields = [
			'offer'     => 'offer_text',
			'offerNote' => 'offer_note',
		];

		foreach ( $fields as $key => $field ) {
			$data[ $key ] = isset( $cloud[ $field ] ) && is_string( $cloud[ $field ] ) ? sanitize_text_field( $cloud[ $field ] ) : '';
		}

		$item['data'] = (object) $data;

		return $item;
	}

	/**
	 * The features link and any time-limited offer override.
	 *
	 * @return array<string, mixed>
	 */
	public function get_data(): array {
		return [
			'offer'     => $this->get_offer(),
			'offerNote' => '',
			'urls'      => [
				'learn' => self::tag_url( self::FEATURES_URL, 'learn-more' ),
			],
		];
	}
}
