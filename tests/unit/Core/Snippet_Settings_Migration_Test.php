<?php

namespace Code_Snippets\Core;

use Code_Snippets\Admin\Bootstrap_Admin;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;
use function Code_Snippets\save_snippet;
use const Code_Snippets\CONTENT_USE_OPTION;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * Tests for setting up the per-snippet settings of snippets that existed before them.
 *
 * @group snippet-settings
 */
class Snippet_Settings_Migration_Test extends UnitTestCase {

	/**
	 * Options holding the per-snippet settings.
	 */
	private const SETTING_OPTIONS = [ 'code_snippets_public_source', 'code_snippets_run_php', 'code_snippets_process_shortcodes' ];

	/**
	 * Administrator user ID; a super admin on multisite.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Build the admin screens' notices with the plugin's own controllers, as the plugin does.
	 *
	 * @return Bootstrap_Admin
	 */
	private function admin(): Bootstrap_Admin {
		$controllers = property_exists( code_snippets(), 'cloud_auth' ) ? [ code_snippets()->cloud_auth ] : [];

		return new Bootstrap_Admin( ...$controllers );
	}

	/**
	 * Save snippets as they were stored before the per-snippet settings existed.
	 *
	 * @param array<string, array<string, mixed>> $snippets Snippet fields by name.
	 * @param bool                                $network  Whether to save them to the network table.
	 *
	 * @return array<string, int> Snippet IDs by name.
	 */
	private function create_old_snippets( array $snippets, bool $network = false ): array {
		wp_set_current_user( self::$admin_id );
		$ids = [];

		foreach ( $snippets as $name => $fields ) {
			$ids[ $name ] = save_snippet(
                new Snippet(
                    array_merge(
                        $fields,
                        [
							'name' => $name,
							'network' => $network,
						]
                    )
                )
            )->id;
		}

		foreach ( self::SETTING_OPTIONS as $option ) {
			$network ? delete_site_option( $option ) : delete_option( $option );
		}

		$network ? delete_site_option( Upgrader::SETTINGS_MIGRATED_OPTION ) : delete_option( Upgrader::SETTINGS_MIGRATED_OPTION );
		$network ? delete_site_option( Upgrader::SETTINGS_NOTICE_OPTION ) : delete_option( Upgrader::SETTINGS_NOTICE_OPTION );

		return $ids;
	}

	/**
	 * Run the upgrader as it runs on every request.
	 *
	 * @return void
	 */
	private function run_upgrader(): void {
		// Only the settings set-up runs; a table upgrade would end the transaction the test runs in.
		update_option( 'code_snippets_version', PLUGIN_VERSION );
		update_site_option( 'code_snippets_version', PLUGIN_VERSION );

		( new Upgrader( PLUGIN_VERSION, code_snippets()->db ) )->run();
	}

	/**
	 * Content snippets keep working as their code needs; no snippet's code becomes public.
	 *
	 * @return void
	 */
	public function test_existing_snippets_get_settings_from_their_code(): void {
		$ids = $this->create_old_snippets(
			[
				'PHP content'       => [
					'scope' => 'content',
					'code'  => '<p><?php echo date( "Y" ); ?></p>',
				],
				'Short echo'        => [
					'scope' => 'content',
					'code'  => '<p><?= 1 ?></p>',
				],
				'Shortcode content' => [
					'scope' => 'content',
					'code'  => '<p>[gallery ids="1"]</p>',
				],
				'Plain content'     => [
					'scope' => 'content',
					'code'  => '<p>Hello [not a shortcode</p>',
				],
				'Functions'         => [
					'scope' => 'global',
					'code'  => 'add_filter( "x", "__return_true" ); // [gallery]',
				],
			]
		);

		$this->run_upgrader();

		$settings = array_map(
			static function ( $id ) {
				return get_snippet( $id )->get_settings();
			},
			$ids
		);

		$this->assertSame( [ true, false ], [ $settings['PHP content']['run_php'], $settings['PHP content']['process_shortcodes'] ] );
		$this->assertTrue( $settings['Short echo']['run_php'] );
		$this->assertSame( [ false, true ], [ $settings['Shortcode content']['run_php'], $settings['Shortcode content']['process_shortcodes'] ] );
		$this->assertSame( [ false, false ], [ $settings['Plain content']['run_php'], $settings['Plain content']['process_shortcodes'] ] );
		$this->assertSame( [ false, false ], [ $settings['Functions']['run_php'], $settings['Functions']['process_shortcodes'] ] );
		$this->assertNotContains( true, array_column( $settings, 'public_source' ) );

		$changes = get_option( Upgrader::SETTINGS_NOTICE_OPTION );
		$this->assertGreaterThanOrEqual( 5, $changes['snippets'] );
		$this->assertContains( $ids['PHP content'], $changes['run_php'] );
		$this->assertContains( $ids['Short echo'], $changes['run_php'] );
		$this->assertContains( $ids['Shortcode content'], $changes['process_shortcodes'] );
		$this->assertContains( $ids['Plain content'], $changes['unchanged'] );
		$this->assertNotContains( $ids['Functions'], array_merge( $changes['run_php'], $changes['process_shortcodes'], $changes['unchanged'] ) );
	}

	/**
	 * The set-up runs once: later changes by snippet managers are kept.
	 *
	 * @return void
	 */
	public function test_set_up_runs_once(): void {
		$ids = $this->create_old_snippets(
			[
				'PHP content' => [
					'scope' => 'content',
					'code'  => '<p><?php echo 1; ?></p>',
				],
			]
		);
		$this->run_upgrader();

		$snippet = get_snippet( $ids['PHP content'] );
		$snippet->run_php = false;
		save_snippet( $snippet );
		$this->run_upgrader();

		$this->assertFalse( get_snippet( $ids['PHP content'] )->run_php );
	}

	/**
	 * A site with no snippets gets no notice.
	 *
	 * @return void
	 */
	public function test_site_without_snippets_gets_no_notice(): void {
		$this->create_old_snippets( [] );

		add_filter( 'code_snippets/get_snippets', '__return_empty_array' );
		$this->run_upgrader();
		remove_filter( 'code_snippets/get_snippets', '__return_empty_array' );

		$this->assertTrue( (bool) get_option( Upgrader::SETTINGS_MIGRATED_OPTION ) );
		$this->assertFalse( get_option( Upgrader::SETTINGS_NOTICE_OPTION ) );
	}

	/**
	 * Network snippets are set up from the network table.
	 *
	 * @return void
	 */
	public function test_network_snippets_are_set_up(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$ids = $this->create_old_snippets(
			[
				'Network PHP content' => [
					'scope' => 'content',
					'code'  => '<p><?php echo 1; ?></p>',
				],
			],
			true
		);
		$this->run_upgrader();

		$this->assertTrue( get_snippet( $ids['Network PHP content'], true )->run_php );
		$this->assertFalse( get_snippet( $ids['Network PHP content'], true )->public_source );
	}

	/**
	 * Once pages show the content snippets, the notice explains how their settings were set up to snippet managers,
	 * until they dismiss it.
	 *
	 * @return void
	 */
	public function test_notice_is_shown_to_snippet_managers_until_dismissed(): void {
		$php_ids = array_values(
			$this->create_old_snippets(
				array_fill_keys(
					[ 'PHP one', 'PHP two', 'PHP three', 'PHP four', 'PHP five', 'PHP six', 'PHP seven' ],
					[
						'scope' => 'content',
						'code'  => '<?php echo 1; ?>',
					]
				)
			)
		);
		$other_ids = $this->create_old_snippets(
			[
				'Gallery content' => [ 'scope' => 'content' ],
				'Plain content'   => [ 'scope' => 'content' ],
			]
		);

		set_current_screen( 'dashboard' );
		update_option(
			Upgrader::SETTINGS_NOTICE_OPTION,
			[
				'snippets'           => 9,
				'run_php'            => $php_ids,
				'process_shortcodes' => [ $other_ids['Gallery content'] ],
				'unchanged'          => [ $other_ids['Plain content'] ],
			]
		);
		update_option(
			CONTENT_USE_OPTION,
			[
				'ids'   => array_merge( $php_ids, array_values( $other_ids ) ),
				'added' => 9,
			]
		);
		$admin = $this->admin();

		$render = static function () use ( $admin ): string {
			ob_start();
			$admin->print_snippet_settings_notice();
			return (string) ob_get_clean();
		};

		wp_set_current_user( self::$admin_id );
		$notice = $render();
		$this->assertStringContainsString( 'are now set per content snippet', $notice );
		$this->assertStringContainsString( 'PHP five', $notice );
		$this->assertStringNotContainsString( 'PHP six', $notice, 'Long lists are cut short' );
		$this->assertStringContainsString( '2 more', $notice );
		$this->assertStringContainsString( 'Gallery content', $notice );
		$this->assertStringContainsString( 'Both left off', $notice );
		$this->assertStringContainsString( 'Plain content', $notice );
		$this->assertStringContainsString( 'type=html', $notice );

		add_user_meta( self::$admin_id, 'ignore_code_snippets_survey_message', 'content-use-' . get_current_blog_id() . '-9' );
		$this->assertSame( '', $render(), 'Dismissed' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame( '', $render(), 'Editor' );
	}

	/**
	 * The notice also shows on the Dashboard and Plugins screens, and nowhere else outside the plugin's screens.
	 *
	 * @return void
	 */
	public function test_notice_shows_on_the_dashboard_and_plugins_screens(): void {
		$notice_for = static function ( int $id ): array {
			return [
				[
					'snippets'           => 1,
					'run_php'            => [ $id ],
					'process_shortcodes' => [],
					'unchanged'          => [],
				],
				[
					'ids'   => [ $id ],
					'added' => 1,
				],
			];
		};

		[ $changes, $use ] = $notice_for( $this->create_old_snippets( [ 'Shown content' => [ 'scope' => 'content' ] ] )['Shown content'] );
		update_option( Upgrader::SETTINGS_NOTICE_OPTION, $changes );
		update_option( CONTENT_USE_OPTION, $use );
		wp_set_current_user( self::$admin_id );
		$admin = $this->admin();

		$screens = [
			'dashboard' => true,
			'plugins'   => true,
			'edit-post' => false,
		];

		if ( is_multisite() ) {
			[ $changes, $use ] = $notice_for( $this->create_old_snippets( [ 'Network content' => [ 'scope' => 'content' ] ], true )['Network content'] );
			update_site_option( Upgrader::SETTINGS_NOTICE_OPTION, $changes );
			update_site_option( CONTENT_USE_OPTION, $use );
			$screens['dashboard-network'] = true;
			$screens['plugins-network'] = true;
		}

		foreach ( $screens as $screen => $shown ) {
			set_current_screen( $screen );
			ob_start();
			$admin->print_snippet_settings_notice_elsewhere();
			$notice = (string) ob_get_clean();

			$this->assertSame( $shown, str_contains( $notice, 'are now set per content snippet' ), $screen );
		}
	}


	/**
	 * A set-up that stops part-way is repeated in full on the next request.
	 *
	 * @return void
	 */
	public function test_set_up_is_repeated_after_a_run_that_stops(): void {
		$ids = $this->create_old_snippets(
			[
				'First PHP content'  => [
					'scope' => 'content',
					'code'  => '<p><?php echo 1; ?></p>',
				],
				'Second PHP content' => [
					'scope' => 'content',
					'code'  => '<p><?php echo 2; ?></p>',
				],
			]
		);

		$stop = static function () {
			throw new \RuntimeException( 'Stopped part-way' );
		};

		add_filter( 'code_snippets/get_snippets', $stop );

		try {
			$this->run_upgrader();
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'Stopped part-way', $error->getMessage() );
		} finally {
			remove_filter( 'code_snippets/get_snippets', $stop );
		}

		$this->assertFalse( get_option( Upgrader::SETTINGS_MIGRATED_OPTION ), 'Not marked as done' );

		$this->run_upgrader();

		$this->assertTrue( get_snippet( $ids['First PHP content'] )->run_php );
		$this->assertTrue( get_snippet( $ids['Second PHP content'] )->run_php );
		$this->assertGreaterThanOrEqual( 2, get_option( Upgrader::SETTINGS_NOTICE_OPTION )['run_php'] );
	}
}
