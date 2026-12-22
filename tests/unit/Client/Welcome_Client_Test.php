<?php

namespace Code_Snippets\Client;

use Code_Snippets\UnitTestCase;
use ReflectionClass;
use ReflectionException;

/**
 * Tests for reading the welcome screen data.
 *
 * @group welcome
 */
class Welcome_Client_Test extends UnitTestCase {

	/**
	 * All remote news items remain available to the welcome screen.
	 *
	 * @return void
	 * @throws ReflectionException If the reflected class or member does not exist.
	 */
	public function test_preserves_all_hero_items() {
		$items = [
			[
				'name' => 'First',
				'follow_url' => 'https://example.com/first',
				'image_url' => 'https://example.com/first.png',
			],
			[
				'name' => 'Second',
				'follow_url' => 'https://example.com/second',
				'image_url' => 'https://example.com/second.png',
			],
		];
		$reflection = new ReflectionClass( Welcome_Client::class );
		$client = $reflection->newInstanceWithoutConstructor();
		$parser = $reflection->getMethod( 'parse_hero_item' );

		if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
			$parser->setAccessible( true );
		}

		$data = $reflection->getProperty( 'welcome_data' );

		if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
			$data->setAccessible( true );
		}

		$data->setValue( $client, [ 'hero-item' => $parser->invoke( $client, $items ) ] );

		$this->assertSame( $items, $client->get_hero_items() );
		$this->assertSame( $items[0], $client->get_hero_item() );
	}

	/**
	 * Previously cached single items remain readable.
	 *
	 * @return void
	 *
	 * @throws ReflectionException If the reflected class or property does not exist.
	 */
	public function test_reads_legacy_cached_hero_item() {
		$item = [
			'name'       => 'Cached',
			'follow_url' => '',
			'image_url'  => '',
		];
		$reflection = new ReflectionClass( Welcome_Client::class );
		$client = $reflection->newInstanceWithoutConstructor();

		$data = $reflection->getProperty( 'welcome_data' );

		if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
			$data->setAccessible( true );
		}

		$data->setValue( $client, [ 'hero-item' => $item ] );

		$this->assertSame( [ $item ], $client->get_hero_items() );
	}

	/**
	 * A release heading with a status label in place of a date is read with that label.
	 *
	 * @return void
	 */
	public function test_release_without_a_date_keeps_its_label(): void {
		update_option( 'date_format', 'Y-m-d' );

		$changelog = Welcome_Client::parse_changelog_contents(
			"# Changelog\n\n## [9.1.0] (UPCOMING)\n\n### Fixed\n* Second fix.\n\n## [9.0.0] (2026-11-05)\n\n### Added\n* First feature.\n"
		);

		$this->assertSame( [ '9.1.0', '9.0.0' ], array_column( $changelog, 'version' ) );
		$this->assertSame( [ 'UPCOMING', '2026-11-05' ], array_column( $changelog, 'date' ) );
	}

	/**
	 * A partial feed is read without padding: a missing banner date is read as no limit rather than the current
	 * time, a value that is not a string is read as empty, and short or missing lists hold only the items the feed
	 * provides.
	 *
	 * @return void
	 */
	public function test_banner_reads_promotion_fields_and_missing_dates(): void {
		delete_transient( 'code_snippets_welcome_data' );

		$feed = [
			'banner' => [
				'key'          => 'BF 2026',
				'end_datetime' => '2026-12-01T00:00',
				'text_free'    => '40% off Pro yearly and lifetime plans',
				'text_pro'     => [ 'not', 'a', 'string' ],
				'label'        => 'Black Friday',
				'headline_free' => 'Short headline',
			],
			'features' => [
				[ 'title' => 'Only feature' ],
			],
		];

		$respond = static function () use ( $feed ) {
			return [
				'headers'  => [],
				'body'     => wp_json_encode( $feed ),
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
				'cookies'  => [],
			];
		};

		add_filter( 'pre_http_request', $respond );
		$client = new Welcome_Client();
		$banner = $client->get_banner();
		remove_filter( 'pre_http_request', $respond );
		delete_transient( 'code_snippets_welcome_data' );

		$this->assertSame( 'bf2026', $banner['key'] );
		$this->assertSame( '40% off Pro yearly and lifetime plans', $banner['text_free'] );
		$this->assertSame( '', $banner['text_pro'] );
		$this->assertSame( 'Black Friday', $banner['label'] );
		$this->assertSame( 'Short headline', $banner['headline_free'] );
		$this->assertSame( '', $banner['secondary_free'] );
		$this->assertNull( $banner['start_datetime'] );
		$this->assertSame( '2026-12-01 00:00', $banner['end_datetime']->format( 'Y-m-d H:i' ) );
		$this->assertSame( [ 'Only feature' ], array_column( $client->get_features(), 'title' ) );
		$this->assertSame( [], $client->get_partners() );
	}

	/**
	 * A news list from the feed with an entry that is not a list keeps only the readable entries.
	 *
	 * @return void
	 */
	public function test_damaged_news_entries_from_the_feed_are_skipped(): void {
		delete_transient( 'code_snippets_welcome_data' );

		$feed = [ 'hero-item' => [ 'damaged', [ 'name' => 'Kept' ] ] ];

		$respond = static function () use ( $feed ) {
			return [
				'headers'  => [],
				'body'     => wp_json_encode( $feed ),
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
				'cookies'  => [],
			];
		};

		add_filter( 'pre_http_request', $respond );
		$client = new Welcome_Client();
		remove_filter( 'pre_http_request', $respond );
		delete_transient( 'code_snippets_welcome_data' );

		$this->assertSame( [ 'Kept' ], array_column( $client->get_hero_items(), 'name' ) );
	}

	/**
	 * Stored welcome data with a banner that is not a list is read as having no banner.
	 *
	 * @return void
	 */
	public function test_damaged_stored_banner_is_read_as_no_banner(): void {
		set_transient( 'code_snippets_welcome_data', [ 'banner' => 'damaged' ] );

		$banner = ( new Welcome_Client() )->get_banner();
		delete_transient( 'code_snippets_welcome_data' );

		$this->assertSame( [], $banner );
	}

	/**
	 * Damaged parts of the stored welcome data are read as empty, and damaged banner fields as empty values.
	 *
	 * @return void
	 */
	public function test_damaged_stored_welcome_data_is_read_as_empty(): void {
		set_transient(
			'code_snippets_welcome_data',
			[
				'hero-item' => 'damaged',
				'features'  => 'damaged',
				'partners'  => 3,
				'changelog' => 'damaged',
				'banner'    => [
					'key'            => [ 'not', 'a', 'key' ],
					'headline_free'  => [ 'not text' ],
					'text_free'      => 'Shown text',
					'start_datetime' => 'not a date',
				],
			]
		);

		$client = new Welcome_Client();
		$banner = $client->get_banner();
		delete_transient( 'code_snippets_welcome_data' );

		$this->assertSame( [], $client->get_hero_item() );
		$this->assertSame( [], $client->get_features() );
		$this->assertSame( [], $client->get_partners() );
		$this->assertSame( [], $client->get_changelog() );
		$this->assertSame( '', $banner['key'] );
		$this->assertSame( '', $banner['headline_free'] );
		$this->assertSame( 'Shown text', $banner['text_free'] );
		$this->assertNull( $banner['start_datetime'] );
	}

	/**
	 * The Power up settings are read from the fetched feed, and settings of the wrong type are read as not set.
	 *
	 * @return void
	 */
	public function test_reads_power_up_settings_from_the_feed(): void {
		delete_transient( 'code_snippets_welcome_data' );

		$feed = [
			'power_up' => [
				'enabled' => 'no',
				'label'   => 'Boost',
				'items'   => [
					[
						'id'           => 'Pro',
						'title'        => 'Go Pro',
						'hidden'       => false,
						'button_label' => 'Upgrade',
						'button_url'   => 'https://codesnippets.pro/pricing/',
						'offer_text'   => '30% off this week',
						'offer_note'   => 'Ends Sunday.',
						'offer_ends'   => '2026-12-31T23:59',
					],
					[ 'title' => 'No ID' ],
					'not an item',
					[
						'id'     => 'translatewp',
						'title'  => [ 'not', 'a', 'string' ],
						'hidden' => true,
					],
				],
			],
		];

		$respond = static function () use ( $feed ) {
			return [
				'headers'  => [],
				'body'     => wp_json_encode( $feed ),
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
				'cookies'  => [],
			];
		};

		add_filter( 'pre_http_request', $respond );
		new Welcome_Client();
		remove_filter( 'pre_http_request', $respond );

		$settings = Welcome_Client::get_power_up();
		delete_transient( 'code_snippets_welcome_data' );

		$this->assertNull( $settings['enabled'] );
		$this->assertSame( 'Boost', $settings['label'] );
		$this->assertSame(
			[
				[
					'id'           => 'pro',
					'title'        => 'Go Pro',
					'hidden'       => false,
					'button_label' => 'Upgrade',
					'button_url'   => 'https://codesnippets.pro/pricing/',
					'offer_text'   => '30% off this week',
					'offer_note'   => 'Ends Sunday.',
					'offer_ends'   => '2026-12-31T23:59',
				],
				[
					'id'           => 'translatewp',
					'title'        => '',
					'hidden'       => true,
					'button_label' => '',
					'button_url'   => '',
					'offer_text'   => '',
					'offer_note'   => '',
					'offer_ends'   => '',
				],
			],
			$settings['items']
		);
	}

	/**
	 * Without a cached feed, the Power up panel has no settings from the cloud and nothing is fetched.
	 *
	 * @return void
	 */
	public function test_power_up_settings_are_empty_without_a_cached_feed(): void {
		delete_transient( 'code_snippets_welcome_data' );

		$fetched = false;
		$track = static function ( $response ) use ( &$fetched ) {
			$fetched = true;
			return $response;
		};

		add_filter( 'pre_http_request', $track );
		$settings = Welcome_Client::get_power_up();
		remove_filter( 'pre_http_request', $track );

		$this->assertFalse( $fetched );
		$this->assertSame(
			[
				'enabled' => null,
				'label'   => '',
				'items'   => [],
			],
			$settings
		);
	}
}
