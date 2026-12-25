<?php

namespace Code_Snippets\REST_API\AI_Bridge;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTest_Factory;

/**
 * Tests for the REST routes behind the "Connect your AI" sidebar.
 *
 * @group rest-api
 * @group ai-bridge
 */
class AI_Bridge_REST_Controller_Test extends UnitTestCase {

	/**
	 * Base of the routes under test.
	 */
	private const ROUTE = '/code-snippets/v1/ai-bridge';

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
	 * Forget any plugin state a test faked.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'code_snippets/ai_bridge/plugin_state' );
		remove_all_filters( 'code_snippets_cap' );
		remove_all_filters( 'code_snippets_network_cap' );
		\Code_Snippets\code_snippets()->ai_bridge->flush_plugin_state();
		Crash_Recorder::clear();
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
	 * Pretend YOLO is installed, and possibly active.
	 *
	 * @param bool $active Whether YOLO is active.
	 *
	 * @return void
	 */
	private function fake_plugin_state( bool $active ): void {
		add_filter(
			'code_snippets/ai_bridge/plugin_state',
			static fn(): array => [
				'installed' => true,
				'active'    => $active,
				'basename'  => 'yolop/yolop.php',
			]
		);

		\Code_Snippets\code_snippets()->ai_bridge->flush_plugin_state();
	}

	/**
	 * Only site administrators can read the sidebar, which shows YOLO's connections and activity.
	 *
	 * @return void
	 */
	public function test_status_requires_an_administrator(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'GET', '/status' )->get_status() );

		wp_set_current_user( self::$editor_id );
		$this->assertSame( 403, $this->dispatch( 'GET', '/status' )->get_status() );

		wp_set_current_user( self::$admin_id );
		$this->assertSame( 200, $this->dispatch( 'GET', '/status' )->get_status() );
	}

	/**
	 * The sidebar routes also need the Code Snippets capability, where a site limits it further than administrators.
	 *
	 * @return void
	 */
	public function test_sidebar_routes_require_the_code_snippets_capability(): void {
		$this->record_crash();
		wp_set_current_user( self::$admin_id );
		add_filter( 'code_snippets_cap', static fn(): string => 'do_not_allow' );
		add_filter( 'code_snippets_network_cap', static fn(): string => 'do_not_allow' );

		$undo = new WP_REST_Request( 'POST', self::ROUTE . '/undo' );
		$undo->set_param( 'opId', str_repeat( 'a', 32 ) );

		$this->assertSame( 403, $this->dispatch( 'GET', '/status' )->get_status() );
		$this->assertSame( 403, rest_do_request( $undo )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'DELETE', '/last-crash' )->get_status() );
		$this->assertNotNull( Crash_Recorder::get() );
	}

	/**
	 * Activating needs the matching plugin capability.
	 *
	 * @return void
	 */
	public function test_activate_requires_the_plugin_capability(): void {
		wp_set_current_user( self::$editor_id );

		$this->assertSame( 403, $this->dispatch( 'POST', '/activate' )->get_status() );
	}

	/**
	 * Without YOLO, the sidebar offers setup and shows nothing from YOLO.
	 *
	 * @return void
	 */
	public function test_status_without_yolo(): void {
		wp_set_current_user( self::$admin_id );
		$data = $this->dispatch( 'GET', '/status' )->get_data();

		$this->assertSame( 'not_installed', $data['state'] );
		$this->assertSame( '', $data['mcpUrl'] );
		$this->assertSame( [], $data['activity'] );
		$this->assertNull( $data['connections']['latest'] );
		$this->assertSame( '', $data['urls']['setup'] );
		$this->assertSame( 'yolo-plugin.cloud', $data['urls']['downloadHost'] );
	}

	/**
	 * Each stage of setup is reported as its own state. A YOLO without its PHP API, as in these tests, needs an update.
	 *
	 * @return void
	 */
	public function test_status_reports_each_setup_state(): void {
		wp_set_current_user( self::$admin_id );

		$this->fake_plugin_state( false );
		$this->assertSame( 'inactive', $this->dispatch( 'GET', '/status' )->get_data()['state'] );

		$this->fake_plugin_state( true );
		$data = $this->dispatch( 'GET', '/status' )->get_data();
		$this->assertSame( 'needs_update', $data['state'] );
		$this->assertStringContainsString( 'plugins.php', $data['urls']['update'] );
	}

	/**
	 * Undoing a change needs a site administrator.
	 *
	 * @return void
	 */
	public function test_undo_requires_an_administrator(): void {
		wp_set_current_user( self::$editor_id );
		$request = new WP_REST_Request( 'POST', self::ROUTE . '/undo' );
		$request->set_param( 'opId', str_repeat( 'a', 32 ) );

		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	/**
	 * An undo request names a change in YOLO's format.
	 *
	 * @return void
	 */
	public function test_undo_refuses_a_bad_id(): void {
		wp_set_current_user( self::$admin_id );
		$request = new WP_REST_Request( 'POST', self::ROUTE . '/undo' );
		$request->set_param( 'opId', '../etc' );

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	/**
	 * YOLO is never installed from here: there is no route for it.
	 *
	 * @return void
	 */
	public function test_has_no_install_route(): void {
		wp_set_current_user( self::$admin_id );

		$this->assertSame( 404, $this->dispatch( 'POST', '/install' )->get_status() );
	}

	/**
	 * The upload screen is offered only to people who can upload plugins, in the network admin on a network.
	 *
	 * @return void
	 */
	public function test_links_to_the_upload_screen_only_for_people_who_can_upload(): void {
		wp_set_current_user( self::$admin_id );
		$expected = network_admin_url( 'plugin-install.php?tab=upload' );
		$this->assertSame( $expected, $this->dispatch( 'GET', '/status' )->get_data()['urls']['upload'] );

		$refuse = static fn( array $caps, string $cap ): array => 'upload_plugins' === $cap ? [ 'do_not_allow' ] : $caps;
		add_filter( 'map_meta_cap', $refuse, 10, 2 );
		$upload = $this->dispatch( 'GET', '/status' )->get_data()['urls']['upload'];
		remove_filter( 'map_meta_cap', $refuse );

		$this->assertSame( '', $upload );
	}

	/**
	 * Record an error from a snippet, as the sidebar would show it.
	 *
	 * @return void
	 */
	private function record_crash(): void {
		update_option(
			Crash_Recorder::OPTION,
			[
				'snippet_id' => 12,
				'message'    => 'Something broke',
				'line'       => 3,
				'fatal'      => true,
				'time'       => gmdate( 'c' ),
			],
			false
		);
	}

	/**
	 * Dismissing the error card clears the error record.
	 *
	 * @return void
	 */
	public function test_dismiss_last_crash_clears_it(): void {
		$this->record_crash();
		wp_set_current_user( self::$admin_id );

		$response = $this->dispatch( 'DELETE', '/last-crash' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( $response->get_data()['lastCrash'] );
		$this->assertNull( Crash_Recorder::get() );
	}

	/**
	 * Only site administrators can dismiss the error.
	 *
	 * @return void
	 */
	public function test_dismiss_last_crash_forbidden_for_editor(): void {
		$this->record_crash();
		wp_set_current_user( self::$editor_id );

		$this->assertSame( 403, $this->dispatch( 'DELETE', '/last-crash' )->get_status() );
		$this->assertNotNull( Crash_Recorder::get() );
	}
}
