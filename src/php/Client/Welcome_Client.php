<?php

namespace Code_Snippets\Client;

use DateTimeImmutable;
use WP_Filesystem_Direct;
use const Code_Snippets\PLUGIN_FILE;

/**
 * Class for loading data from the Code Snippets website.
 *
 * @package Code_Snippets
 */
class Welcome_Client {

	/**
	 *  URL for the welcome page data.
	 *
	 * @var string
	 */
	protected const WELCOME_JSON_URL = 'https://codesnippets.cloud/plugin/welcome-content.json';

	/**
	 * Limit of number of items to display when loading lists of items.
	 *
	 * @var int
	 */
	protected const ITEM_LIMIT = 4;

	/**
	 * Limit of number of items of historic versions to display in the changelog.
	 *
	 * @var int
	 */
	protected const MAX_CHANGELOG_ENTRIES = 4;

	/**
	 * Key used for caching welcome page data.
	 *
	 * @var string
	 */
	protected const CACHE_KEY = 'code_snippets_welcome_data';

	/**
	 * Seconds to wait for the remote welcome document.
	 *
	 * This is fetched while an admin screen is rendering, and nothing on the
	 * screen depends on it, so it gives up sooner than a request the reader is
	 * actually waiting on.
	 *
	 * @var int
	 */
	protected const REQUEST_TIMEOUT = 3;

	/**
	 * Data fetched from the remote API.
	 *
	 * @var array{
	 *     banner: ?array,
	 *     hero-item: ?array,
	 *     features: ?array,
	 *     partners: ?array,
	 *     power_up: ?array,
	 *     changelog: ?array
	 * }
	 */
	private array $welcome_data;

	/**
	 * Populate the $welcome_data variable when the class is loaded.
	 *
	 * @return void
	 */
	public function __construct() {
		$stored_data = get_transient( self::CACHE_KEY );

		if ( is_array( $stored_data ) ) {
			$this->welcome_data = $stored_data;
		} else {
			$this->welcome_data = [];
			$this->fetch_remote_welcome_data();
			$this->build_changelog_data();
			set_transient( self::CACHE_KEY, $this->welcome_data, DAY_IN_SECONDS * 2 );
		}
	}

	/**
	 * Retrieve the welcome page data that is already cached, without fetching it.
	 *
	 * @return array<string, mixed> Cached data, or an empty array when nothing is cached.
	 */
	public static function get_cached_data(): array {
		$stored_data = get_transient( self::CACHE_KEY );
		return is_array( $stored_data ) ? $stored_data : [];
	}

	/**
	 * Purge the welcome data cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Safely retrieve an array from an object, ensuring it exists and is valid, returning a default value if not.
	 *
	 * @param array<string, mixed> $items Associative array containing array to extract.
	 * @param string               $key   Array key.
	 *
	 * @return array Extracted array, or empty array if array is missing.
	 */
	private static function safe_get_array( array $items, string $key ): array {
		return isset( $items[ $key ] ) && is_array( $items[ $key ] ) ? $items[ $key ] : [];
	}

	/**
	 * Safely retrieve a string from an array, returning an empty string if it is missing or not a string.
	 *
	 * @param array<string, mixed> $items Associative array containing the string.
	 * @param string               $key   Array key.
	 *
	 * @return string
	 */
	private static function safe_get_string( array $items, string $key ): string {
		return isset( $items[ $key ] ) && is_string( $items[ $key ] ) ? $items[ $key ] : '';
	}

	/**
	 * Parse DateTime value from a string without triggering an error.
	 *
	 * @param string $datetime String representation of DateTime value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function safe_parse_datetime( string $datetime ): ?DateTimeImmutable {
		if ( '' === $datetime ) {
			return null;
		}

		$parsed = date_create_immutable( $datetime );

		return $parsed ? $parsed : null;
	}

	/**
	 * Parse remote hero item data.
	 *
	 * @param array $remote Remote hero item data.
	 *
	 * @return array
	 */
	private function parse_hero_item( array $remote ): array {
		$items = [];

		foreach ( $remote as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$items[] = [
				'name'       => $item['name'] ?? '',
				'follow_url' => $item['follow_url'] ?? '',
				'image_url'  => $item['image_url'] ?? '',
			];
		}

		return $items;
	}

	/**
	 * Parse remote banner data.
	 *
	 * @param array $remote Remote hero item data.
	 *
	 * @return array
	 */
	private function parse_banner( array $remote ): array {
		return [
			'key'               => sanitize_key( self::safe_get_string( $remote, 'key' ) ),
			'label'             => self::safe_get_string( $remote, 'label' ),
			'start_datetime'    => self::safe_parse_datetime( self::safe_get_string( $remote, 'start_datetime' ) ),
			'end_datetime'      => self::safe_parse_datetime( self::safe_get_string( $remote, 'end_datetime' ) ),
			'text_free'         => self::safe_get_string( $remote, 'text_free' ),
			'headline_free'     => self::safe_get_string( $remote, 'headline_free' ),
			'secondary_free'    => self::safe_get_string( $remote, 'secondary_free' ),
			'action_url_free'   => self::safe_get_string( $remote, 'action_url_free' ),
			'action_label_free' => self::safe_get_string( $remote, 'action_label_free' ),
			'text_pro'          => self::safe_get_string( $remote, 'text_pro' ),
			'action_url_pro'    => self::safe_get_string( $remote, 'action_url_pro' ),
			'action_label_pro'  => self::safe_get_string( $remote, 'action_label_pro' ),
		];
	}

	/**
	 * Parse a list of features from a remote dataset.
	 *
	 * @param array $remote Remote data.
	 *
	 * @return array[] Parsed feature data.
	 */
	private function parse_features( array $remote ): array {
		$features = [];

		foreach ( $remote as $feature ) {
			if ( ! is_array( $feature ) ) {
				continue;
			}

			$features[] = [
				'title'       => $feature['title'] ?? '',
				'follow_url'  => $feature['follow_url'] ?? '',
				'image_url'   => $feature['image_url'] ?? '',
				'category'    => $feature['category'] ?? '',
				'description' => $feature['description'] ?? '',
			];
		}

		return $features;
	}

	/**
	 * Parse a list of partners from a remote dataset.
	 *
	 * @param array $remote Remote data.
	 *
	 * @return array[] Parsed partner data.
	 */
	private function parse_partners( array $remote ): array {
		$partners = [];

		foreach ( $remote as $partner ) {
			if ( ! is_array( $partner ) ) {
				continue;
			}

			$partners[] = [
				'title'      => $partner['title'] ?? '',
				'follow_url' => $partner['follow_url'] ?? '',
				'image_url'  => $partner['image_url'] ?? '',
			];
		}

		return $partners;
	}

	/**
	 * Parse the settings of the Power up button and panel.
	 *
	 * Each setting is optional: one that is missing or of the wrong type is read as not set, so the plugin's own default
	 * applies.
	 *
	 * @param array $remote Remote settings.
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
	private static function parse_power_up( array $remote ): array {
		$items = [];

		foreach ( self::safe_get_array( $remote, 'items' ) as $item ) {
			$id = is_array( $item ) ? sanitize_key( self::safe_get_string( $item, 'id' ) ) : '';

			if ( '' === $id ) {
				continue;
			}

			$items[] = [
				'id'           => $id,
				'title'        => self::safe_get_string( $item, 'title' ),
				'hidden'       => true === ( $item['hidden'] ?? false ),
				'button_label' => self::safe_get_string( $item, 'button_label' ),
				'button_url'   => self::safe_get_string( $item, 'button_url' ),
				'offer_text'   => self::safe_get_string( $item, 'offer_text' ),
				'offer_note'   => self::safe_get_string( $item, 'offer_note' ),
				'offer_ends'   => self::safe_get_string( $item, 'offer_ends' ),
			];
		}

		return [
			'enabled' => isset( $remote['enabled'] ) && is_bool( $remote['enabled'] ) ? $remote['enabled'] : null,
			'label'   => self::safe_get_string( $remote, 'label' ),
			'items'   => $items,
		];
	}

	/**
	 * Retrieve the cached settings of the Power up button and panel, without fetching them.
	 *
	 * They arrive with the rest of the welcome data, which the admin fetches when its cache is empty.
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
	public static function get_power_up(): array {
		return self::parse_power_up( self::safe_get_array( self::get_cached_data(), 'power_up' ) );
	}

	/**
	 * Fetch remote welcome data from the remote server and add it to the stored data.
	 *
	 * @return void
	 */
	protected function fetch_remote_welcome_data() {
		$remote_welcome_data = wp_remote_get(
			self::WELCOME_JSON_URL,
			[ 'timeout' => self::REQUEST_TIMEOUT ]
		);

		if ( is_wp_error( $remote_welcome_data ) ) {
			return;
		}

		$remote_welcome_data = json_decode( wp_remote_retrieve_body( $remote_welcome_data ), true );

		if ( ! is_array( $remote_welcome_data ) ) {
			return;
		}

		$this->welcome_data['banner'] = $this->parse_banner( self::safe_get_array( $remote_welcome_data, 'banner' ) );
		$this->welcome_data['hero-item'] = $this->parse_hero_item( self::safe_get_array( $remote_welcome_data, 'hero-item' ) );
		$this->welcome_data['features'] = $this->parse_features( self::safe_get_array( $remote_welcome_data, 'features' ) );
		$this->welcome_data['partners'] = $this->parse_partners( self::safe_get_array( $remote_welcome_data, 'partners' ) );
		$this->welcome_data['power_up'] = self::parse_power_up( self::safe_get_array( $remote_welcome_data, 'power_up' ) );
	}

	/**
	 * Build the full list of changelog for caching.
	 *
	 * @return void
	 */
	protected function build_changelog_data() {
		$this->welcome_data['changelog'] = self::read_changelog();
	}

	/**
	 * Read the latest releases from the plugin's changelog file.
	 *
	 * The file ships with the plugin, so this never makes a remote request.
	 *
	 * @return array<int, array{version: string, date: string, entries: array<string, array<string, string[]>>}>
	 */
	public static function read_changelog(): array {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$filesystem = new WP_Filesystem_Direct( null );

		$changelog_filename = 'CHANGELOG.md';
		$changelog_dir = plugin_dir_path( PLUGIN_FILE );

		while ( plugin_dir_path( $changelog_dir ) !== $changelog_dir && ! $filesystem->exists( $changelog_dir . $changelog_filename ) ) {
			$changelog_dir = plugin_dir_path( $changelog_dir );
		}

		if ( ! $filesystem->exists( $changelog_dir . $changelog_filename ) ) {
			return [];
		}

		$changelog_contents = $filesystem->get_contents( $changelog_dir . $changelog_filename );
		return self::parse_changelog_contents( $changelog_contents );
	}


	/**
	 * Parse the contents of a changelog file into an array of releases.
	 *
	 * @param string $changelog_contents Raw contents of the changelog file.
	 *
	 * @return array<int, array{version: string, date: string, entries: array<string, array<string, string[]>>}>
	 */
	public static function parse_changelog_contents( string $changelog_contents ): array {
		$changelog = [];
		$section_titles = [ 'Added', 'Changed', 'Deprecated', 'Removed', 'Fixed', 'Security', 'Other' ];

		$changelog_releases = explode( "\n## ", $changelog_contents );

		foreach ( array_slice( $changelog_releases, 1, self::MAX_CHANGELOG_ENTRIES ) as $changelog_release ) {
			$sections = explode( "\n### ", $changelog_release );

			if ( count( $sections ) < 2 ) {
				continue;
			}

			$entries = array_fill_keys( $section_titles, [] );

			foreach ( array_slice( $sections, 1 ) as $section_contents ) {
				$lines = array_filter( array_map( 'trim', explode( "\n", $section_contents ) ) );
				$section_type = $lines[0];

				if ( ! isset( $entries[ $section_type ] ) ) {
					$section_type = 'Other';
				}

				// Long entries are wrapped: a line that does not start a new list item continues the entry before it.
				$entry_lines = [];

				foreach ( array_slice( $lines, 1 ) as $line ) {
					if ( $entry_lines && ! preg_match( '/^[*-]\s/', $line ) ) {
						$entry_lines[ count( $entry_lines ) - 1 ] .= ' ' . $line;
					} else {
						$entry_lines[] = $line;
					}
				}

				foreach ( $entry_lines as $line ) {
					$entry = trim( str_replace( '(PRO)', '', str_replace( '*', '', $line ) ) );
					$core_or_pro = false === strpos( $line, '(PRO)' ) ? 'core' : 'pro';

					if ( ! isset( $entries[ $section_type ][ $core_or_pro ] ) ) {
						$entries[ $section_type ][ $core_or_pro ] = [ $entry ];
					} else {
						$entries[ $section_type ][ $core_or_pro ][] = $entry;
					}
				}
			}

			$header_parts = explode( '(', $sections[0], 2 );
			$version = trim( trim( $header_parts[0] ), '[]' );
			$date = trim( trim( $header_parts[1] ?? '' ), '()' );

			$datetime = self::safe_parse_datetime( $date );
			$parsed_date = $datetime ? $datetime->format( get_option( 'date_format' ) ) : $date;

			$changelog[] = [
				'version' => $version,
				'date'    => $parsed_date,
				'entries' => array_filter(
					$entries,
					function ( $section ) {
						return ! empty( $section );
					}
				),
			];
		}

		return $changelog;
	}

	/**
	 * Retrieve banner information.
	 *
	 * @return array{
	 *      key: string,
	 *      start_datetime: ?DateTimeImmutable,
	 *      end_datetime: ?DateTimeImmutable,
	 *      label: string,
	 *      text_free: string,
	 *      headline_free: string,
	 *      secondary_free: string,
	 *      action_url_free: string,
	 *      action_label_free: string,
	 *      text_pro: string,
	 *      action_url_pro: string,
	 *      action_label_pro: string
	 *  }
	 */
	public function get_banner(): array {
		$banner = $this->get_stored_list( 'banner' );

		foreach ( [ 'key', 'label', 'text_free', 'headline_free', 'secondary_free', 'action_url_free', 'action_label_free', 'text_pro', 'action_url_pro', 'action_label_pro' ] as $field ) {
			if ( isset( $banner[ $field ] ) ) {
				$banner[ $field ] = is_scalar( $banner[ $field ] ) ? (string) $banner[ $field ] : '';
			}
		}

		foreach ( [ 'start_datetime', 'end_datetime' ] as $field ) {
			if ( isset( $banner[ $field ] ) && ! $banner[ $field ] instanceof DateTimeImmutable ) {
				$banner[ $field ] = null;
			}
		}

		return $banner;
	}

	/**
	 * Retrieve a part of the stored welcome data that should be a list, or an empty list if it is not one.
	 *
	 * The data is stored in a transient, which another plugin or a damaged cache can change.
	 *
	 * @param string $key Part of the welcome data.
	 *
	 * @return array<string|int, mixed>
	 */
	private function get_stored_list( string $key ): array {
		$value = $this->welcome_data[ $key ] ?? [];
		return is_array( $value ) ? $value : [];
	}

	/**
	 * Retrieve hero information.
	 *
	 * @return array{
	 *     name: string,
	 *     follow_url: string,
	 *     image_url: string
	 * }
	 */
	public function get_hero_item(): array {
		return $this->get_hero_items()[0] ?? [];
	}

	/**
	 * Retrieve the list of news items, including previously cached single items.
	 *
	 * @return array<array{name: string, follow_url: string, image_url: string}>
	 */
	public function get_hero_items(): array {
		$items = $this->get_stored_list( 'hero-item' );
		return isset( $items['name'] ) ? [ $items ] : $items;
	}

	/**
	 * Retrieve the list of features retrieved from the remote API.
	 *
	 * @return array{
	 *     title: string,
	 *     follow_url: string,
	 *     image_url: string,
	 *     category: string,
	 *     description: string
	 * }[] Feature details.
	 */
	public function get_features(): array {
		return $this->get_stored_list( 'features' );
	}

	/**
	 * Retrieve the list of partners retrieved from the remote API.
	 *
	 * @return array{
	 *     title: string,
	 *     follow_url: string,
	 *     image_url: string
	 * }[] Partner details.
	 */
	public function get_partners(): array {
		return $this->get_stored_list( 'partners' );
	}

	/**
	 * Retrieve a list of latest changes for display.
	 *
	 * @return array<string, array{
	 *     'Added': ?array<'core' | 'pro', string>,
	 *     'Fixed': ?array<'core' | 'pro', string>,
	 *     'Improved': ?array<'core' | 'pro', string>,
	 *     'Other': ?array<'core' | 'pro', string>
	 * }>
	 */
	public function get_changelog(): array {
		return $this->get_stored_list( 'changelog' );
	}
}
