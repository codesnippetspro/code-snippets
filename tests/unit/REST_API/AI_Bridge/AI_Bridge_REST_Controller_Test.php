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
		remove_all_filters( 'code_snippets/ai_bridge/install_package' );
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
	 * Installing and activating need the matching plugin capabilities.
	 *
	 * @return void
	 */
	public function test_install_and_activate_require_plugin_capabilities(): void {
		wp_set_current_user( self::$editor_id );

		$this->assertSame( 403, $this->dispatch( 'POST', '/install' )->get_status() );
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
		$this->assertFalse( $data['undo']['available'] );
		$this->assertSame( '', $data['urls']['setup'] );
		$this->assertSame( 'yolo-plugin.cloud', $data['urls']['downloadHost'] );
	}

	/**
	 * Each stage of setup is reported as its own state.
	 *
	 * @return void
	 */
	public function test_status_reports_each_setup_state(): void {
		wp_set_current_user( self::$admin_id );

		$this->fake_plugin_state( false );
		$this->assertSame( 'inactive', $this->dispatch( 'GET', '/status' )->get_data()['state'] );

		$this->fake_plugin_state( true );
		$data = $this->dispatch( 'GET', '/status' )->get_data();
		$this->assertSame( 'not_connected', $data['state'] );
		$this->assertStringEndsWith( 'yolop/v1/mcp', $data['mcpUrl'] );

		$connected = static fn(): array => [
			'connected'   => true,
			'agent_label' => 'Claude',
		];

		add_filter( 'code_snippets/ai_bridge/status', $connected, 20 );
		$data = $this->dispatch( 'GET', '/status' )->get_data();
		remove_filter( 'code_snippets/ai_bridge/status', $connected, 20 );

		$this->assertSame( 'connected', $data['state'] );
		$this->assertSame( 'Claude', $data['agentLabel'] );
	}

	/**
	 * An undo address that points away from this site's admin is never offered.
	 *
	 * @return void
	 */
	public function test_undo_only_offers_this_sites_admin(): void {
		wp_set_current_user( self::$admin_id );
		$this->fake_plugin_state( true );

		$elsewhere = static fn(): array => [
			'available' => true,
			'url'       => 'https://example.org/undo',
		];

		add_filter( 'code_snippets/ai_bridge/undo', $elsewhere, 20 );
		$undo = $this->dispatch( 'GET', '/status' )->get_data()['undo'];
		remove_filter( 'code_snippets/ai_bridge/undo', $elsewhere, 20 );

		$this->assertFalse( $undo['available'] );
		$this->assertSame( '', $undo['url'] );
	}

	/**
	 * When installing is switched off, the install route explains how to install YOLO by hand.
	 *
	 * @return void
	 */
	public function test_install_can_be_disabled(): void {
		wp_set_current_user( self::$admin_id );
		add_filter( 'code_snippets/ai_bridge/install_package', '__return_empty_string' );

		$response = $this->dispatch( 'POST', '/install' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'code_snippets_ai_bridge_install_unavailable', $response->get_data()['code'] );
		$this->assertFalse( $this->dispatch( 'GET', '/status' )->get_data()['canInstall'] );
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
