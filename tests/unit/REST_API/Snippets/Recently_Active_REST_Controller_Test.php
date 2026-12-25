<?php

namespace Code_Snippets\REST_API\Snippets;

use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTest_Factory;

/**
 * Tests for the recently active snippets REST route.
 *
 * @group rest-api
 */
class Recently_Active_REST_Controller_Test extends UnitTestCase {

	/**
	 * Route under test.
	 */
	private const ROUTE = '/code-snippets/v1/recently-active';

	/**
	 * Option holding the recently active list.
	 */
	private const OPTION_NAME = 'recently_active_snippets';

	/**
	 * Administrator user ID; a super admin on multisite.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Site administrator user ID; not a super admin.
	 *
	 * @var int
	 */
	protected static int $site_admin_id;

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );
		self::$site_admin_id = $factory->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Dispatch a request to the route.
	 *
	 * @param string $method  HTTP method.
	 * @param bool   $network Value of the network parameter.
	 *
	 * @return WP_REST_Response
	 */
	private function dispatch( string $method, bool $network ): WP_REST_Response {
		$request = new WP_REST_Request( $method, self::ROUTE );
		$request->set_param( 'network', $network );

		return rest_do_request( $request );
	}

	/**
	 * A snippet manager can read and clear the site list.
	 *
	 * @return void
	 */
	public function test_site_list_can_be_read_and_cleared(): void {
		update_option( self::OPTION_NAME, [ 3 => 1700000000 ] );
		wp_set_current_user( self::$site_admin_id );

		$read = $this->dispatch( 'GET', false );
		$this->assertSame( 200, $read->get_status() );
		$this->assertSame( [ 3 => 1700000000 ], $read->get_data() );

		$this->assertSame( 200, $this->dispatch( 'DELETE', false )->get_status() );
		$this->assertFalse( get_option( self::OPTION_NAME ) );
	}

	/**
	 * A site administrator cannot read or clear the network list.
	 *
	 * @group multisite
	 *
	 * @return void
	 */
	public function test_site_admin_cannot_access_network_list(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		update_site_option( self::OPTION_NAME, [ 1 => 1700000000 ] );
		wp_set_current_user( self::$site_admin_id );

		$this->assertSame( 403, $this->dispatch( 'GET', true )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'DELETE', true )->get_status() );
		$this->assertSame( [ 1 => 1700000000 ], get_site_option( self::OPTION_NAME ) );
	}

	/**
	 * A network administrator can read and clear the network list.
	 *
	 * @group multisite
	 *
	 * @return void
	 */
	public function test_super_admin_can_access_network_list(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		update_site_option( self::OPTION_NAME, [ 1 => 1700000000 ] );
		wp_set_current_user( self::$admin_id );

		$read = $this->dispatch( 'GET', true );
		$this->assertSame( 200, $read->get_status() );
		$this->assertSame( [ 1 => 1700000000 ], $read->get_data() );

		$this->assertSame( 200, $this->dispatch( 'DELETE', true )->get_status() );
		$this->assertFalse( get_site_option( self::OPTION_NAME ) );
	}
}
