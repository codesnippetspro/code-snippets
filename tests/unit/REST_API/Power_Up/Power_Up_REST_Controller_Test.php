<?php

namespace Code_Snippets\REST_API\Power_Up;

use Code_Snippets\Power_Up\Power_Up;
use Code_Snippets\Power_Up\TranslateWP_Item;
use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTest_Factory;

/**
 * Tests for the REST routes behind the Power up panel.
 *
 * @group rest-api
 * @group power-up
 */
class Power_Up_REST_Controller_Test extends UnitTestCase {

	/**
	 * Base of the routes under test.
	 */
	private const ROUTE = '/code-snippets/v1/power-up';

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
	 * Forget what a test changed.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'code_snippets/power_up/translatewp_plugin_state' );
		remove_all_filters( 'code_snippets/power_up/items' );
		remove_all_filters( 'code_snippets_cap' );
		remove_all_filters( 'code_snippets_network_cap' );
		delete_user_option( self::$admin_id, Power_Up::SEEN_OPTION );
		delete_user_option( self::$admin_id, Power_Up::STILL_OPTION );
		parent::tear_down();
	}

	/**
	 * Dispatch a request to a route.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Route below the base.
	 *
	 * @return WP_REST_Response
	 */
	private function dispatch( string $method, string $path ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( $method, self::ROUTE . $path ) );
	}

	/**
	 * Pretend TranslateWP is installed and active.
	 *
	 * @return void
	 */
	private function fake_active_translatewp(): void {
		add_filter(
			'code_snippets/power_up/translatewp_plugin_state',
			static fn(): array => [
				'installed' => true,
				'active'    => true,
				'basename'  => TranslateWP_Item::PLUGIN_BASENAME,
			]
		);
	}

	/**
	 * Only people who see the panel can use its routes.
	 *
	 * @return void
	 */
	public function test_routes_require_someone_who_sees_the_panel(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'GET', '/items' )->get_status() );

		wp_set_current_user( self::$editor_id );
		$this->assertSame( 403, $this->dispatch( 'GET', '/items' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'POST', '/seen' )->get_status() );

		wp_set_current_user( self::$admin_id );
		$this->assertSame( 200, $this->dispatch( 'GET', '/items' )->get_status() );
	}

	/**
	 * The routes also need the Code Snippets capability, where a site limits it further than administrators.
	 *
	 * @return void
	 */
	public function test_routes_require_the_code_snippets_capability(): void {
		wp_set_current_user( self::$admin_id );
		add_filter( 'code_snippets_cap', static fn(): string => 'do_not_allow' );
		add_filter( 'code_snippets_network_cap', static fn(): string => 'do_not_allow' );

		$this->assertSame( 403, $this->dispatch( 'GET', '/items' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'POST', '/translatewp/install' )->get_status() );
	}

	/**
	 * Opening the panel records that the user has seen it.
	 *
	 * @return void
	 */
	public function test_seen_marks_the_panel_as_seen(): void {
		wp_set_current_user( self::$admin_id );
		$this->assertTrue( $this->dispatch( 'GET', '/items' )->get_data()['unseen'] );

		$response = $this->dispatch( 'POST', '/seen' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['unseen'] );
		$this->assertFalse( \Code_Snippets\code_snippets()->power_up->has_unseen() );
	}

	/**
	 * The animation route turns the toolbar button's animation off and on again for the current user.
	 *
	 * @return void
	 */
	public function test_animation_turns_the_button_animation_off_and_on(): void {
		wp_set_current_user( self::$admin_id );
		$this->assertTrue( $this->dispatch( 'GET', '/items' )->get_data()['animated'] );

		$request = new WP_REST_Request( 'POST', self::ROUTE . '/animation' );
		$request->set_param( 'animated', false );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['animated'] );

		$request->set_param( 'animated', 'true' );
		$this->assertTrue( rest_do_request( $request )->get_data()['animated'] );
	}

	/**
	 * The animation route needs a true or false value, and someone who sees the panel.
	 *
	 * @return void
	 */
	public function test_animation_needs_a_boolean_and_permission(): void {
		wp_set_current_user( self::$admin_id );
		$this->assertSame( 400, $this->dispatch( 'POST', '/animation' )->get_status() );

		$request = new WP_REST_Request( 'POST', self::ROUTE . '/animation' );
		$request->set_param( 'animated', 'sometimes' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::$editor_id );
		$request->set_param( 'animated', false );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	/**
	 * Installing TranslateWP needs the capabilities to install and activate plugins.
	 *
	 * @return void
	 */
	public function test_translatewp_install_requires_plugin_capabilities(): void {
		wp_set_current_user( self::$admin_id );
		$refuse = static fn( array $caps, string $cap ): array => 'install_plugins' === $cap ? [ 'do_not_allow' ] : $caps;
		add_filter( 'map_meta_cap', $refuse, 10, 2 );

		$this->assertSame( 403, $this->dispatch( 'POST', '/translatewp/install' )->get_status() );

		remove_filter( 'map_meta_cap', $refuse );
	}

	/**
	 * Activating an active TranslateWP changes nothing and returns the items with its status.
	 *
	 * @return void
	 */
	public function test_translatewp_activate_returns_the_items(): void {
		wp_set_current_user( self::$admin_id );
		$this->fake_active_translatewp();

		$response = $this->dispatch( 'POST', '/translatewp/activate' );
		$items = array_column( $response->get_data()['items'], null, 'id' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'active', $items['translatewp']['status']['state'] );
	}

	/**
	 * Where TranslateWP is not offered, it cannot be installed from the panel.
	 *
	 * @return void
	 */
	public function test_translatewp_routes_need_the_item(): void {
		wp_set_current_user( self::$admin_id );
		add_filter(
			'code_snippets/power_up/items',
			static fn( array $items ): array => array_values(
				array_filter( $items, static fn( $item ): bool => ! $item instanceof TranslateWP_Item )
			)
		);

		$this->assertSame( 404, $this->dispatch( 'POST', '/translatewp/activate' )->get_status() );
	}
}
