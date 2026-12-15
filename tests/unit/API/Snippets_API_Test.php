<?php

namespace Code_Snippets\Tests\API;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\UnitTestCase;
use WP_Error;
use WP_UnitTest_Factory;
use function Code_Snippets\API\activate_snippet;
use function Code_Snippets\API\clear_last_crash;
use function Code_Snippets\API\deactivate_snippet;
use function Code_Snippets\API\get_last_crash;
use function Code_Snippets\API\get_snippet;
use function Code_Snippets\API\save_snippet;
use function Code_Snippets\API\trash_snippet;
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
			[ 'id', 'name', 'description', 'code', 'tags', 'scope', 'type', 'priority', 'active', 'locked', 'trashed', 'modified' ],
			array_keys( $snippet )
		);
		$this->assertGreaterThan( 0, $snippet['id'] );
		$this->assertSame( 'Hide the admin bar', $snippet['name'] );
		$this->assertSame( [ 'admin', 'bar' ], $snippet['tags'] );
		$this->assertSame( 'php', $snippet['type'] );
		$this->assertSame( 5, $snippet['priority'] );
		$this->assertFalse( $snippet['active'] );
		$this->assertSame( $snippet, get_snippet( $snippet['id'] ) );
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
	 * Every function refuses a user who cannot manage snippets.
	 *
	 * @return void
	 */
	public function test_refuses_users_who_cannot_manage_snippets(): void {
		$id = $this->save( [ 'name' => 'Admin only' ] )['id'];
		wp_set_current_user( self::$editor_id );

		$this->assertApiError( 'code_snippets_api_forbidden', 403, get_snippet( $id ) );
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
}
