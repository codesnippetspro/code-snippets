<?php

namespace Code_Snippets\Tests\API;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_Error;
use WP_UnitTest_Factory;
use function Code_Snippets\API\activate_snippet;
use function Code_Snippets\API\clear_last_crash;
use function Code_Snippets\API\deactivate_snippet;
use function Code_Snippets\API\get_last_crash;
use function Code_Snippets\API\get_snippet;
use function Code_Snippets\API\list_snippets;
use function Code_Snippets\API\restore_snippet;
use function Code_Snippets\API\save_snippet;
use function Code_Snippets\API\trash_snippet;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet as get_snippet_from_database;
use function Code_Snippets\save_snippet as save_snippet_to_database;
use function Code_Snippets\set_snippet_locked;

/**
 * Tests for the functions other plugins use to manage this site's snippets.
 *
 * @group api
 */
class Snippets_API_Test extends UnitTestCase {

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
	 * Act as an administrator.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Save a snippet through the API and return it, failing the test on an error.
	 *
	 * @param array<string, mixed> $fields Fields to save.
	 *
	 * @return array<string, mixed>
	 */
	private function save( array $fields ): array {
		$snippet = save_snippet( $fields );
		$this->assertIsArray( $snippet, is_wp_error( $snippet ) ? $snippet->get_error_message() : '' );
		return $snippet;
	}

	/**
	 * Assert that a result is an error with a code and HTTP status.
	 *
	 * @param string $code   Expected error code.
	 * @param int    $status Expected HTTP status.
	 * @param mixed  $result Result.
	 *
	 * @return void
	 */
	private function assertApiError( string $code, int $status, $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( [ 'status' => $status ], $result->get_error_data() );
	}

	/**
	 * The contract has a version to check.
	 *
	 * @return void
	 */
	public function test_has_a_version(): void {
		$this->assertTrue( defined( 'CODE_SNIPPETS_API_VERSION' ) );
		$this->assertTrue( version_compare( CODE_SNIPPETS_API_VERSION, '1.0', '>=' ) );
	}

	/**
	 * A new snippet is saved switched off, with exactly the contract's fields.
	 *
	 * @return void
	 */
	public function test_saves_a_new_snippet_switched_off(): void {
		$snippet = $this->save(
			[
				'name'        => 'Hide the admin bar',
				'description' => 'For visitors only.',
				'code'        => 'add_filter( "show_admin_bar", "__return_false" );',
				'tags'        => 'admin, bar',
				'scope'       => 'front-end',
				'priority'    => 5,
			]
		);

		$this->assertSame(
			[ 'id', 'name', 'description', 'code', 'tags', 'scope', 'condition_id', 'type', 'priority', 'active', 'locked', 'trashed', 'network', 'shared_network', 'modified' ],
			array_keys( $snippet )
		);
		$this->assertGreaterThan( 0, $snippet['id'] );
		$this->assertSame( 'Hide the admin bar', $snippet['name'] );
		$this->assertSame( [ 'admin', 'bar' ], $snippet['tags'] );
		$this->assertSame( 'php', $snippet['type'] );
		$this->assertSame( 5, $snippet['priority'] );
		$this->assertFalse( $snippet['active'] );
		$this->assertFalse( $snippet['network'] );
		$this->assertSame( 0, $snippet['condition_id'] );
		$this->assertFalse( $snippet['shared_network'] );
		$this->assertSame( $snippet, get_snippet( $snippet['id'] ) );
	}

	/**
	 * A snippet tied to a condition names it, and saving through the API keeps it tied.
	 *
	 * @return void
	 */
	public function test_names_the_condition_a_snippet_runs_under(): void {
		$condition = save_snippet_to_database(
			new Snippet(
				[
					'name'  => 'Only on Mondays',
					'scope' => 'condition',
				]
			)
		);
		$id = $this->save( [ 'name' => 'Conditional' ] )['id'];

		$snippet = get_snippet_from_database( $id, false );
		$snippet->condition_id = $condition->id;
		save_snippet_to_database( $snippet );

		$this->assertSame( $condition->id, get_snippet( $id )['condition_id'] );
		$this->assertSame(
			$condition->id,
			$this->save(
				[
					'id'   => $id,
					'name' => 'Renamed',
				]
			)['condition_id']
		);
	}

	/**
	 * Saving refuses unknown fields, a missing name and scopes this edition cannot run.
	 *
	 * @return void
	 */
	public function test_refuses_what_cannot_be_saved(): void {
		$this->assertApiError(
			'code_snippets_api_invalid',
			400,
			save_snippet(
				[
					'name' => 'Live',
					'active' => true,
				]
			)
		);
		$this->assertApiError( 'code_snippets_api_invalid', 400, save_snippet( [ 'code' => 'echo 1;' ] ) );
		$this->assertApiError(
			'code_snippets_api_invalid',
			400,
			save_snippet(
				[
					'name' => 'Condition',
					'scope' => 'condition',
				]
			)
		);
		$this->assertApiError(
			'code_snippets_api_invalid',
			400,
			save_snippet(
				[
					'name' => 'Nowhere',
					'scope' => 'everywhere',
				]
			)
		);
		$this->assertApiError(
			'code_snippets_api_needs_pro',
			403,
			save_snippet(
				[
					'name' => 'Styles',
					'scope' => 'site-css',
				]
			)
		);
		$this->assertApiError(
			'code_snippets_api_not_found',
			404,
			save_snippet(
				[
					'id' => 999999,
					'name' => 'Missing',
				]
			)
		);
	}

	/**
	 * A snippet is switched on and off, and switching twice changes nothing.
	 *
	 * @return void
	 */
	public function test_switches_a_snippet_on_and_off(): void {
		$id = $this->save(
			[
				'name' => 'Switch',
				'code' => 'function cs_api_test_switch() {}',
			]
		)['id'];

		$this->assertTrue( activate_snippet( $id )['active'] );
		$this->assertTrue( activate_snippet( $id )['active'] );
		$this->assertFalse( deactivate_snippet( $id )['active'] );
		$this->assertFalse( deactivate_snippet( $id )['active'] );
	}

	/**
	 * PHP code that would break the site is not switched on.
	 *
	 * @return void
	 */
	public function test_does_not_switch_on_code_that_fails_its_check(): void {
		$id = $this->save(
			[
				'name' => 'Clash',
				'code' => 'function wp_die() {}',
			]
		)['id'];

		$this->assertApiError( 'code_snippets_api_code_error', 400, activate_snippet( $id ) );
		$this->assertFalse( get_snippet( $id )['active'] );
	}

	/**
	 * Code PHP cannot parse is not switched on, and checking it does not run it.
	 *
	 * @return void
	 */
	public function test_does_not_switch_on_code_with_a_syntax_error(): void {
		foreach ( [ 'if (', '$a = ;', 'foo(', 'echo "x' ] as $code ) {
			$id = $this->save(
				[
					'name' => 'Broken',
					'code' => $code,
				]
			)['id'];

			$this->assertApiError( 'code_snippets_api_code_error', 400, activate_snippet( $id ) );
			$this->assertFalse( get_snippet( $id )['active'] );
		}

		$id = $this->save(
			[
				'name' => 'Valid',
				'code' => 'update_option( "cs_api_test_ran", 1 );',
			]
		)['id'];

		$this->assertTrue( activate_snippet( $id )['active'] );
		$this->assertFalse( get_option( 'cs_api_test_ran' ) );
	}

	/**
	 * HTML content is not checked as PHP.
	 *
	 * @return void
	 */
	public function test_switches_on_content_that_is_not_php(): void {
		$id = $this->save(
			[
				'name'  => 'Content',
				'code'  => '<p>if ( this, then "that</p>',
				'scope' => 'content',
			]
		)['id'];

		$this->assertTrue( activate_snippet( $id )['active'] );
	}

	/**
	 * The code of a snippet that is switched on is only changed after switching it off; its name can change any time.
	 *
	 * @return void
	 */
	public function test_changes_live_code_only_after_switching_off(): void {
		$id = $this->save(
			[
				'name' => 'Live',
				'code' => 'function cs_api_test_live() {}',
			]
		)['id'];
		activate_snippet( $id );

		$this->assertSame(
			'Renamed',
			$this->save(
				[
					'id' => $id,
					'name' => 'Renamed',
				]
			)['name']
		);
		$this->assertApiError(
			'code_snippets_api_active',
			409,
			save_snippet(
				[
					'id' => $id,
					'code' => 'function cs_api_test_live_2() {}',
				]
			)
		);
		$this->assertApiError(
			'code_snippets_api_active',
			409,
			save_snippet(
				[
					'id' => $id,
					'scope' => 'admin',
				]
			)
		);

		deactivate_snippet( $id );
		$this->assertSame(
			'function cs_api_test_live_2() {}',
			$this->save(
				[
					'id' => $id,
					'code' => 'function cs_api_test_live_2() {}',
				]
			)['code']
		);
	}

	/**
	 * A locked snippet cannot be changed, switched or trashed, only read.
	 *
	 * @return void
	 */
	public function test_leaves_locked_snippets_alone(): void {
		$id = $this->save( [ 'name' => 'Locked' ] )['id'];
		set_snippet_locked( $id, true, false );

		$this->assertTrue( get_snippet( $id )['locked'] );
		$this->assertApiError(
			'code_snippets_api_locked',
			409,
			save_snippet(
				[
					'id' => $id,
					'name' => 'Changed',
				]
			)
		);
		$this->assertApiError( 'code_snippets_api_locked', 409, activate_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_locked', 409, deactivate_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_locked', 409, trash_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_locked', 409, restore_snippet( $id ) );
	}

	/**
	 * A trashed snippet can be read but not changed.
	 *
	 * @return void
	 */
	public function test_moves_snippets_to_the_trash(): void {
		$id = $this->save( [ 'name' => 'Trash me' ] )['id'];

		$this->assertTrue( trash_snippet( $id ) );
		$this->assertTrue( get_snippet( $id )['trashed'] );
		$this->assertApiError( 'code_snippets_api_not_found', 404, activate_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_not_found', 404, trash_snippet( $id ) );
	}

	/**
	 * A snippet is taken out of the trash switched off; one not in the trash is returned as it is.
	 *
	 * @return void
	 */
	public function test_restores_snippets_from_the_trash(): void {
		$id = $this->save( [ 'name' => 'Restore me' ] )['id'];
		activate_snippet( $id );
		trash_snippet( $id );

		$restored = restore_snippet( $id );

		$this->assertIsArray( $restored );
		$this->assertFalse( $restored['trashed'] );
		$this->assertFalse( $restored['active'] );
		$this->assertSame( $restored, get_snippet( $id ) );
		$this->assertSame( $restored, restore_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_not_found', 404, restore_snippet( 0 ) );
	}

	/**
	 * A locked snippet stays in the trash.
	 *
	 * @return void
	 */
	public function test_leaves_locked_snippets_in_the_trash(): void {
		$id = $this->save( [ 'name' => 'Locked in the trash' ] )['id'];
		trash_snippet( $id );
		set_snippet_locked( $id, true, false );

		$this->assertApiError( 'code_snippets_api_locked', 409, restore_snippet( $id ) );
		$this->assertTrue( get_snippet( $id )['trashed'] );
	}

	/**
	 * Every function refuses a user who cannot manage snippets.
	 *
	 * @return void
	 */
	public function test_refuses_users_who_cannot_manage_snippets(): void {
		$id = $this->save( [ 'name' => 'Admin only' ] )['id'];
		wp_set_current_user( self::$editor_id );

		$this->assertApiError( 'code_snippets_api_forbidden', 403, get_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, list_snippets() );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, save_snippet( [ 'name' => 'New' ] ) );
		$this->assertApiError(
			'code_snippets_api_forbidden',
			403,
			save_snippet(
				[
					'id' => $id,
					'name' => 'Changed',
				]
			)
		);
		$this->assertApiError( 'code_snippets_api_forbidden', 403, activate_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, deactivate_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, trash_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, restore_snippet( $id ) );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, get_last_crash() );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, clear_last_crash() );
	}

	/**
	 * The last crash is read and cleared through the API.
	 *
	 * @return void
	 */
	public function test_reads_and_clears_the_last_crash(): void {
		Crash_Recorder::record_error( 12, new \RuntimeException( 'Broke' ) );

		$crash = get_last_crash();
		$this->assertSame( 12, $crash['snippet_id'] );
		$this->assertSame( 'Broke', $crash['message'] );
		$this->assertFalse( $crash['fatal'] );

		$this->assertTrue( clear_last_crash() );
		$this->assertNull( get_last_crash() );
	}

	/**
	 * Start a list test with no site snippets, inside the test's transaction so it is undone afterwards.
	 *
	 * @return void
	 */
	private function empty_snippets_table(): void {
		global $wpdb;
		$table_name = code_snippets()->db->get_table_name( false );
		$wpdb->query( "DELETE FROM $table_name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table, in a test.
		clean_snippets_cache( $table_name );
	}

	/**
	 * IDs of the snippets in a list, failing the test on an error.
	 *
	 * @param array<string, mixed> $args Arguments for list_snippets().
	 *
	 * @return int[]
	 */
	private function list_ids( array $args = [] ): array {
		$list = list_snippets( $args );
		$this->assertIsArray( $list, is_wp_error( $list ) ? $list->get_error_message() : '' );
		return array_column( $list['snippets'], 'id' );
	}

	/**
	 * Snippets are listed oldest first, a page at a time, with the total of every match.
	 *
	 * @return void
	 */
	public function test_lists_snippets_a_page_at_a_time(): void {
		$this->empty_snippets_table();
		$first = $this->save( [ 'name' => 'First' ] )['id'];
		$second = $this->save( [ 'name' => 'Second' ] )['id'];
		$third = $this->save( [ 'name' => 'Third' ] )['id'];

		$page = list_snippets( [ 'limit' => 2 ] );

		$this->assertSame( 3, $page['total'] );
		$this->assertSame( [ $first, $second ], array_column( $page['snippets'], 'id' ) );
		$this->assertSame(
			[ $third ],
			$this->list_ids(
				[
					'limit' => 2,
					'offset' => 2,
				]
			)
		);
		$this->assertSame( [], $this->list_ids( [ 'offset' => 3 ] ) );
	}

	/**
	 * A listed snippet has the same fields as get_snippet() gives, without its code unless asked for.
	 *
	 * @return void
	 */
	public function test_lists_code_only_when_asked(): void {
		$this->empty_snippets_table();
		$snippet = $this->save(
			[
				'name' => 'Listed',
				'code' => 'echo 1;',
			]
		);

		$listed = list_snippets()['snippets'][0];
		$expected = $snippet;
		unset( $expected['code'] );

		$this->assertSame( $expected, $listed );
		$this->assertSame( $snippet, list_snippets( [ 'include_code' => true ] )['snippets'][0] );
	}

	/**
	 * Trashed snippets are left out unless asked for, and are not counted.
	 *
	 * @return void
	 */
	public function test_leaves_out_trashed_snippets_unless_asked(): void {
		$this->empty_snippets_table();
		$kept = $this->save( [ 'name' => 'Kept' ] )['id'];
		$trashed = $this->save( [ 'name' => 'Trashed' ] )['id'];
		trash_snippet( $trashed );

		$this->assertSame( [ $kept ], $this->list_ids() );
		$this->assertSame( 1, list_snippets()['total'] );
		$this->assertSame( [ $kept, $trashed ], $this->list_ids( [ 'include_trashed' => true ] ) );
	}

	/**
	 * Snippets can be listed by whether they are switched on, and by scope.
	 *
	 * @return void
	 */
	public function test_filters_by_status_and_scope(): void {
		$this->empty_snippets_table();
		$on = $this->save( [ 'name' => 'On' ] )['id'];
		activate_snippet( $on );
		$off = $this->save( [ 'name' => 'Off' ] )['id'];
		$content = $this->save(
			[
				'name'  => 'Content',
				'scope' => 'content',
			]
		)['id'];

		$this->assertSame( [ $on ], $this->list_ids( [ 'status' => 'active' ] ) );
		$this->assertSame( [ $off, $content ], $this->list_ids( [ 'status' => 'inactive' ] ) );
		$this->assertSame( [ $content ], $this->list_ids( [ 'scope' => 'content' ] ) );
		$this->assertSame(
			[ $off, $content ],
			$this->list_ids(
				[
					'scope'  => [ 'global', 'content' ],
					'status' => 'inactive',
				]
			)
		);
	}

	/**
	 * Listing refuses arguments it does not know and values out of range.
	 *
	 * @return void
	 */
	public function test_refuses_what_cannot_be_listed(): void {
		$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'order' => 'name' ] ) );
		$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'status' => 'paused' ] ) );
		$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'scope' => 'everywhere' ] ) );
		$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'limit' => 0 ] ) );
		$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'limit' => 501 ] ) );
		$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'offset' => -1 ] ) );
	}

	/**
	 * Network snippets exist only on a network, and only people who manage them can list them.
	 *
	 * @return void
	 */
	public function test_lists_network_snippets_only_for_network_managers(): void {
		if ( ! is_multisite() ) {
			$this->assertApiError( 'code_snippets_api_invalid', 400, list_snippets( [ 'network' => true ] ) );
			return;
		}

		$shared = save_snippet_to_database(
			new Snippet(
				[
					'name'           => 'Shared with every site',
					'network'        => true,
					'shared_network' => true,
				]
			)
		);
		$network_only = save_snippet_to_database(
			new Snippet(
				[
					'name'    => 'Network only',
					'network' => true,
				]
			)
		);

		$site_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $site_admin );
		$this->assertApiError( 'code_snippets_api_forbidden', 403, list_snippets( [ 'network' => true ] ) );

		wp_set_current_user( self::$admin_id );
		$list = list_snippets( [ 'network' => true ] );
		$this->assertIsArray( $list );

		foreach ( $list['snippets'] as $snippet ) {
			$this->assertTrue( $snippet['network'] );
		}

		$shared_by_id = array_column(
			list_snippets(
				[
					'network' => true,
					'limit'   => 500,
				]
			)['snippets'],
			'shared_network',
			'id'
		);
		$this->assertTrue( $shared_by_id[ $shared->id ] );
		$this->assertFalse( $shared_by_id[ $network_only->id ] );
	}
}
