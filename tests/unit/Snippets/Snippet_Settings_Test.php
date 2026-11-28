<?php

namespace Code_Snippets\Snippets;

use Code_Snippets\Controller\Cloud_Search_Controller;
use Code_Snippets\Core\Uninstaller;
use Code_Snippets\Model\Basic_Cloud_Connection;
use Code_Snippets\Model\Cloud_Snippet;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_UnitTest_Factory;
use function Code_Snippets\delete_snippet;
use function Code_Snippets\get_snippet;
use function Code_Snippets\get_snippets;
use function Code_Snippets\save_snippet;
use function Code_Snippets\store_snippet_settings;
use function Code_Snippets\update_snippet_fields;

/**
 * Tests for storing the per-snippet settings that only snippet managers choose.
 *
 * @group snippet-settings
 */
class Snippet_Settings_Test extends UnitTestCase {

	/**
	 * Administrator user ID; a super admin on multisite.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	protected static int $editor_id;

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );
		self::$editor_id = $factory->user->create( [ 'role' => 'editor' ] );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Save a snippet as an administrator.
	 *
	 * @param array<string, mixed> $fields Snippet fields.
	 *
	 * @return Snippet
	 */
	private function create_snippet( array $fields = [] ): Snippet {
		wp_set_current_user( self::$admin_id );
		return save_snippet( new Snippet( array_merge( [ 'name' => 'Fixture' ], $fields ) ) );
	}

	/**
	 * Settings are saved with the snippet and read back by every way of loading it.
	 *
	 * @return void
	 */
	public function test_settings_are_saved_and_loaded(): void {
		$snippet = $this->create_snippet(
			[
				'scope'              => 'content',
				'public_source'      => true,
				'run_php'            => true,
				'process_shortcodes' => false,
			]
		);

		$expected = [
			'public_source'      => true,
			'run_php'            => true,
			'process_shortcodes' => false,
		];

		$this->assertSame( $expected, get_snippet( $snippet->id )->get_settings() );
		$this->assertSame( $expected, get_snippets( [ $snippet->id ] )[0]->get_settings() );

		$snippet->run_php = false;
		save_snippet( $snippet );

		$this->assertFalse( get_snippet( $snippet->id )->run_php );
		$this->assertTrue( get_snippet( $snippet->id )->public_source );
	}

	/**
	 * Deleting a snippet clears its settings, and a new snippet never takes over values left for its ID.
	 *
	 * @return void
	 */
	public function test_settings_do_not_outlive_their_snippet(): void {
		$snippet = $this->create_snippet( [ 'public_source' => true ] );

		$this->assertTrue( delete_snippet( $snippet->id ) );
		$this->assertArrayNotHasKey( $snippet->id, get_option( 'code_snippets_public_source', [] ) );

		// Values left behind for the ID the next snippet will get, as after a restore or a rebuilt table.
		$next_id = $snippet->id + 1;
		store_snippet_settings(
			$next_id,
			[
				'public_source'      => true,
				'run_php'            => true,
				'process_shortcodes' => true,
			]
		);

		$created = $this->create_snippet();

		$this->assertSame( $next_id, $created->id );
		$this->assertSame(
			[
				'public_source'      => false,
				'run_php'            => false,
				'process_shortcodes' => false,
			],
			get_snippet( $created->id )->get_settings()
		);
	}

	/**
	 * Updating single fields changes only the settings given.
	 *
	 * @return void
	 */
	public function test_field_updates_keep_other_settings(): void {
		$snippet = $this->create_snippet(
			[
				'scope'   => 'content',
				'run_php' => true,
			]
		);

		update_snippet_fields( $snippet->id, [ 'public_source' => true ] );

		$this->assertTrue( get_snippet( $snippet->id )->public_source );
		$this->assertTrue( get_snippet( $snippet->id )->run_php );
	}

	/**
	 * The REST API changes settings for snippet managers only, and keeps them when a request leaves them out.
	 *
	 * @return void
	 */
	public function test_rest_api_settings_need_the_snippet_capability(): void {
		$snippet = $this->create_snippet( [ 'scope' => 'content' ] );

		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', "/code-snippets/v1/snippets/$snippet->id" );
		$request->set_param( 'public_source', true );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertFalse( get_snippet( $snippet->id )->public_source );

		wp_set_current_user( self::$admin_id );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['public_source'] );

		$request = new WP_REST_Request( 'POST', "/code-snippets/v1/snippets/$snippet->id" );
		$request->set_param( 'name', 'Renamed' );
		rest_do_request( $request );
		$this->assertTrue( get_snippet( $snippet->id )->public_source );
	}

	/**
	 * Imported snippets never arrive with their code public; content settings come from the code when not given.
	 *
	 * @return void
	 */
	public function test_imported_snippets_settings(): void {
		wp_set_current_user( self::$admin_id );

		$request = new WP_REST_Request( 'POST', '/code-snippets/v1/import/file-upload/import' );
		$request->set_param(
			'snippets',
			[
				[
					'name'          => 'Imported PHP content',
					'scope'         => 'content',
					'code'          => '<p><?php echo 1; ?> [gallery]</p>',
					'public_source' => true,
				],
				[
					'name'    => 'Imported with settings',
					'scope'   => 'content',
					'code'    => '<p><?php echo 1; ?></p>',
					'run_php' => false,
				],
			]
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$imported = [];
		foreach ( get_snippets() as $snippet ) {
			$imported[ $snippet->name ] = $snippet->get_settings();
		}

		$this->assertSame(
			[
				'public_source'      => false,
				'run_php'            => true,
				'process_shortcodes' => true,
			],
			$imported['Imported PHP content']
		);
		$this->assertFalse( $imported['Imported with settings']['run_php'] );
	}

	/**
	 * Snippets downloaded from the cloud never arrive with their code public.
	 *
	 * @return void
	 */
	public function test_downloaded_snippets_settings(): void {
		wp_set_current_user( self::$admin_id );

		$cloud_snippet = new Cloud_Snippet(
			[
				'id'    => 77,
				'name'  => 'Cloud content',
				'code'  => '<p><?php echo 1; ?></p>',
				'scope' => 'content',
			]
		);
		$downloaded = ( new Cloud_Search_Controller( new Basic_Cloud_Connection() ) )->download_snippet_from_cloud( $cloud_snippet );

		$this->assertFalse( get_snippet( $downloaded->id )->public_source );
		$this->assertTrue( get_snippet( $downloaded->id )->run_php );
	}

	/**
	 * A network snippet's settings are kept apart from a site snippet with the same ID.
	 *
	 * @return void
	 */
	public function test_network_settings_are_separate(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$network = $this->create_snippet(
			[
				'network'       => true,
				'public_source' => true,
			]
		);

		$this->assertTrue( get_snippet( $network->id, true )->public_source );
		$this->assertArrayHasKey( $network->id, get_site_option( 'code_snippets_public_source', [] ) );
		$this->assertArrayNotHasKey( $network->id, (array) get_option( 'code_snippets_public_source', [] ) );
	}

	/**
	 * A site administrator cannot change the settings of a network snippet.
	 *
	 * @return void
	 */
	public function test_site_administrator_cannot_change_network_settings(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$network = $this->create_snippet( [ 'network' => true ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$request = new WP_REST_Request( 'POST', "/code-snippets/v1/snippets/$network->id" );
		$request->set_param( 'network', true );
		$request->set_param( 'public_source', true );

		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertFalse( get_snippet( $network->id, true )->public_source );
	}

	/**
	 * Complete uninstall removes the stored settings.
	 *
	 * @return void
	 */
	public function test_complete_uninstall_removes_the_settings(): void {
		$this->create_snippet( [ 'public_source' => true ] );
		$settings = [ 'general' => [ 'complete_uninstall' => true ] ];
		update_option( 'code_snippets_settings', $settings );
		update_site_option( 'code_snippets_settings', $settings );

		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_option( 'code_snippets_public_source' ) );
		$this->assertFalse( get_site_option( 'code_snippets_public_source' ) );
	}
}
