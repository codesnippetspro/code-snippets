<?php

namespace Code_Snippets\REST_API;

use Code_Snippets\Model\Snippet;
use Code_Snippets\REST_API\Snippets\Snippets_REST_Controller;
use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTest_Factory;
use function Code_Snippets\activate_snippet;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;
use function Code_Snippets\save_snippet;

/**
 * Tests for permission checks on the Snippets REST API endpoint.
 *
 * These tests verify that the `network` parameter in the request payload is
 * explicitly validated against the `manage_network_options` capability, so
 * that a subsite administrator cannot escalate to network-scoped operations
 * by forging `network=true`.
 *
 * @group rest-api
 * @group permissions
 */
class REST_API_Snippets_Permissions_Test extends UnitTestCase {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected string $namespace = 'code-snippets/v1';

	/**
	 * REST API base route.
	 *
	 * @var string
	 */
	protected string $base_route = 'snippets';

	/**
	 * Super administrator user ID (multisite) or administrator (single site).
	 *
	 * @var int
	 */
	protected static int $super_admin_id;

	/**
	 * Subsite administrator user ID.
	 *
	 * @var int
	 */
	protected static int $subsite_admin_id;

	/**
	 * Editor user ID (no snippet capabilities).
	 *
	 * @var int
	 */
	protected static int $editor_id;

	/**
	 * Shared fixture snippet id (site-scoped).
	 *
	 * @var int
	 */
	protected int $site_snippet_id;

	/**
	 * Shared fixture snippet id (network-scoped). 0 on single site installs.
	 *
	 * @var int
	 */
	protected int $network_snippet_id = 0;

	/**
	 * Set up fixture users before any tests run.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$super_admin_id = $factory->user->create( [ 'role' => 'administrator' ] );
		self::$subsite_admin_id = $factory->user->create( [ 'role' => 'administrator' ] );
		self::$editor_id = $factory->user->create( [ 'role' => 'editor' ] );

		if ( is_multisite() ) {
			grant_super_admin( self::$super_admin_id );
		}
	}

	/**
	 * Set up before each test.
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::$super_admin_id );

		$site_snippet = new Snippet(
			[
				'name'   => 'Site Snippet Fixture',
				'desc'   => 'Fixture snippet for permission tests.',
				'code'   => "// site fixture\n",
				'scope'  => 'global',
				'active' => false,
			]
		);

		$saved_site = save_snippet( $site_snippet );
		$this->assertInstanceOf( Snippet::class, $saved_site );
		$this->site_snippet_id = $saved_site->id;

		if ( is_multisite() ) {
			$network_snippet = new Snippet(
				[
					'name'    => 'Network Snippet Fixture',
					'desc'    => 'Fixture snippet for permission tests (network).',
					'code'    => "// network fixture\n",
					'scope'   => 'global',
					'active'  => false,
					'network' => true,
				]
			);

			$saved_network = save_snippet( $network_snippet );
			$this->assertInstanceOf( Snippet::class, $saved_network );
			$this->network_snippet_id = $saved_network->id;
		}
	}

	/**
	 * Dispatch a REST request and return the raw response object.
	 *
	 * @param string               $method   HTTP method.
	 * @param string               $endpoint Endpoint path.
	 * @param array<string, mixed> $params   Request parameters.
	 *
	 * @return WP_REST_Response
	 */
	protected function dispatch( string $method, string $endpoint, array $params = [] ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $endpoint );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * Test that an editor (no snippets cap) is blocked on every endpoint, regardless of network flag.
	 */
	public function test_editor_is_always_blocked() {
		wp_set_current_user( self::$editor_id );

		$response = $this->dispatch( 'GET', "/$this->namespace/$this->base_route" );
		$this->assert_forbidden_or_unauthorised( $response );

		$response = $this->dispatch( 'GET', "/$this->namespace/$this->base_route", [ 'network' => true ] );
		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that the schema route remains publicly accessible.
	 */
	public function test_schema_route_is_public() {
		wp_set_current_user( 0 );

		$response = $this->dispatch( 'GET', "/$this->namespace/$this->base_route/schema" );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Test that a site administrator can list site-scoped snippets.
	 */
	public function test_site_admin_can_list_site_snippets() {
		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route",
			[ 'network' => false ]
		);

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Test that an omitted `network` param defaults to site-scoped and is allowed.
	 */
	public function test_site_admin_can_list_with_omitted_network_param() {
		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch( 'GET', "/$this->namespace/$this->base_route" );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Test that a site administrator without the network cap is blocked when `network=true`.
	 *
	 * This is the core vulnerability: forging `network=true` in the payload must not
	 * escalate a subsite admin to network-scoped operations.
	 */
	public function test_site_admin_is_blocked_from_network_scoped_list() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot read a specific network-scoped snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_network_scoped_get_item() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route/$this->network_snippet_id",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot create a network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_creating_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'POST',
			"/$this->namespace/$this->base_route",
			[
				'name'    => 'Forged Network Snippet',
				'code'    => "// forged\n",
				'scope'   => 'global',
				'active'  => false,
				'network' => true,
			]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot update a network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_updating_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'POST',
			"/$this->namespace/$this->base_route/$this->network_snippet_id",
			[
				'name'    => 'Hijacked',
				'network' => true,
			]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot delete a network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_deleting_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'DELETE',
			"/$this->namespace/$this->base_route/$this->network_snippet_id",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot activate a network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_activating_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'POST',
			"/$this->namespace/$this->base_route/$this->network_snippet_id/activate",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot deactivate a network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_deactivating_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'POST',
			"/$this->namespace/$this->base_route/$this->network_snippet_id/deactivate",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot export a network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_exporting_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route/$this->network_snippet_id/export",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that a site admin cannot restore a trashed network snippet via forged network=true.
	 */
	public function test_site_admin_is_blocked_from_restoring_network_snippet() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'POST',
			"/$this->namespace/$this->base_route/$this->network_snippet_id/restore",
			[ 'network' => true ]
		);

		$this->assert_forbidden_or_unauthorised( $response );
	}

	/**
	 * Test that stringly-typed truthy values are refused: by the network capability check, or as an invalid value
	 * when they are not a boolean at all.
	 *
	 * @dataProvider provide_truthy_network_values
	 *
	 * @param mixed $value Payload value for `network`.
	 */
	public function test_forged_truthy_string_values_are_blocked( $value ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route",
			[ 'network' => $value ]
		);

		$this->assertContains( $response->get_status(), [ 400, 401, 403 ], "Expected network=$value to be refused." );
		$this->assertStringNotContainsString( 'Network Snippet Fixture', (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Data provider for truthy `network` variants a client might send.
	 *
	 * @return array<string, array{mixed}>
	 */
	public function provide_truthy_network_values(): array {
		return [
			'boolean true'      => [ true ],
			'string "true"'     => [ 'true' ],
			'string "1"'        => [ '1' ],
			'integer 1'         => [ 1 ],
			'string "yes"'      => [ 'yes' ],
			'string "on"'       => [ 'on' ],
			'string "anything"' => [ 'anything' ],
		];
	}

	/**
	 * Test that falsy network values remain site-scoped and are allowed for site admins.
	 *
	 * @dataProvider provide_falsy_network_values
	 *
	 * @param mixed $value Payload value for `network`.
	 */
	public function test_site_admin_allowed_for_falsy_network_values( $value ) {
		wp_set_current_user( self::$subsite_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route",
			[ 'network' => $value ]
		);

		$this->assertSame(
			200,
			$response->get_status(),
			"Expected network=$value to be treated as site-scoped and allowed."
		);
	}

	/**
	 * Data provider for falsy `network` variants.
	 *
	 * @return array<string, array{mixed}>
	 */
	public function provide_falsy_network_values(): array {
		return [
			'boolean false'  => [ false ],
			'string "false"' => [ 'false' ],
			'string "0"'     => [ '0' ],
			'integer 0'      => [ 0 ],
		];
	}

	/**
	 * Test that a super administrator with manage_network_options can perform network-scoped operations.
	 */
	public function test_super_admin_can_perform_network_scoped_operations() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$super_admin_id );

		$response = $this->dispatch(
			'GET',
			"/$this->namespace/$this->base_route",
			[ 'network' => true ]
		);

		$this->assertSame( 200, $response->get_status() );

		$item = "/$this->namespace/$this->base_route/$this->network_snippet_id";
		$response = $this->dispatch( 'GET', $item, [ 'network' => true ] );

		$this->assertSame( 200, $response->get_status() );

		$export = $this->dispatch( 'GET', "$item/export", [ 'network' => true ] );
		$this->assertSame( 200, $export->get_status() );
		$this->assertStringContainsString( 'Network Snippet Fixture', (string) wp_json_encode( $export->get_data() ) );

		$export_code = $this->dispatch( 'GET', "$item/export-code", [ 'network' => true ] );
		$this->assertSame( 200, $export_code->get_status() );
		$this->assertStringContainsString( 'network fixture', (string) wp_json_encode( $export_code->get_data() ) );

		$updated = $this->dispatch(
			'POST',
			$item,
			[
				'network' => true,
				'desc'    => 'Updated by a network manager.',
			]
		);
		$this->assertSame( 200, $updated->get_status() );
		$this->assertSame( 'Updated by a network manager.', get_snippet( $this->network_snippet_id, true )->desc );

		$this->assertContains( $this->dispatch( 'DELETE', $item, [ 'network' => true ] )->get_status(), [ 200, 204 ] );
		$this->assertTrue( get_snippet( $this->network_snippet_id, true )->trashed, 'Moved to the trash' );

		$this->assertContains( $this->dispatch( 'POST', "$item/restore", [ 'network' => true ] )->get_status(), [ 200, 204 ] );
		$this->assertFalse( get_snippet( $this->network_snippet_id, true )->trashed, 'Restored' );
	}

	/**
	 * Assert that a REST response indicates an auth failure.
	 *
	 * WordPress returns 401 if no user is logged in, otherwise 403.
	 *
	 * @param WP_REST_Response $response Response under test.
	 * @param string           $message  Optional failure message.
	 */
	protected function assert_forbidden_or_unauthorised( WP_REST_Response $response, string $message = '' ) {
		$status = $response->get_status();

		$this->assertContains(
			$status,
			[ 401, 403 ],
			$message
				? $message
				: sprintf( 'Expected 401 or 403, got %d', $status )
		);
	}

	/**
	 * A site value of `network`, in any spelling, only ever reaches site snippets.
	 *
	 * @dataProvider provide_site_network_spellings
	 *
	 * @param mixed $value Value of `network`.
	 */
	public function test_site_network_values_only_reach_site_snippets( $value ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		activate_snippet( $this->network_snippet_id, true );
		wp_set_current_user( self::$subsite_admin_id );

		$collection = "/$this->namespace/$this->base_route";
		$item = "$collection/$this->network_snippet_id";
		$requests = [
			[ 'GET', $collection ],
			[ 'GET', $item ],
			[ 'GET', "$item/export" ],
			[ 'GET', "$item/export-code" ],
			[ 'POST', "$item/deactivate" ],
			[ 'POST', "$item/activate" ],
			[ 'POST', "$item/restore" ],
			[ 'DELETE', $item ],
		];

		foreach ( $requests as [ $method, $endpoint ] ) {
			$body = (string) wp_json_encode( $this->dispatch( $method, $endpoint, [ 'network' => $value ] )->get_data() );

			$this->assertStringNotContainsString( 'Network Snippet Fixture', $body, "$method $endpoint" );
			$this->assertStringNotContainsString( 'network fixture', $body, "$method $endpoint" );
		}

		$network = get_snippet( $this->network_snippet_id, true );

		$this->assertSame( $this->network_snippet_id, $network->id, 'Network snippet still exists' );
		$this->assertTrue( $network->active, 'Network snippet still active' );
		$this->assertFalse( $network->trashed, 'Network snippet not in the trash' );
	}

	/**
	 * Data provider for spellings of a site value of `network`.
	 *
	 * @return array<string, array{mixed}>
	 */
	public function provide_site_network_spellings(): array {
		return [
			'string "false"' => [ 'false' ],
			'string "FALSE"' => [ 'FALSE' ],
			'string "no"'    => [ 'no' ],
			'string "0"'     => [ '0' ],
			'boolean false'  => [ false ],
		];
	}

	/**
	 * The handlers read the scope the same way as the permission checks, also for a value no route has sanitised.
	 *
	 * @dataProvider provide_site_network_spellings
	 *
	 * @param mixed $value Value of `network`.
	 */
	public function test_handlers_read_the_scope_like_the_permission_checks( $value ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		activate_snippet( $this->network_snippet_id, true );
		$this->create_site_snippet_with_id( $this->network_snippet_id );
		$controller = new Snippets_REST_Controller();

		$handlers = [ 'get_item', 'export_item', 'export_item_code', 'deactivate_item', 'update_item', 'delete_item', 'restore_item', 'get_items' ];

		foreach ( $handlers as $handler ) {
			$request = new WP_REST_Request( 'POST', "/$this->namespace/$this->base_route/$this->network_snippet_id" );
			$request->set_url_params( [ 'id' => $this->network_snippet_id ] );
			$request->set_query_params(
				[
					'network' => $value,
					'desc'    => 'Changed through the site scope.',
				]
			);

			$response = $controller->$handler( $request );
			$body = (string) wp_json_encode( is_wp_error( $response ) ? $response->get_error_message() : $response->get_data() );

			$this->assertStringNotContainsString( 'Network Snippet Fixture', $body, $handler );
			$this->assertStringNotContainsString( 'network fixture', $body, $handler );
		}

		$network = get_snippet( $this->network_snippet_id, true );
		$site_twin = get_snippet( $this->network_snippet_id, false );

		$this->assertTrue( $network->active, 'Network snippet still active' );
		$this->assertFalse( $network->trashed, 'Network snippet not in the trash' );
		$this->assertNotSame( 'Changed through the site scope.', $network->desc, 'Network snippet unchanged' );
		$this->assertStringNotContainsString( 'network fixture', $site_twin->code, 'Site snippet keeps its own code' );
	}

	/**
	 * Store a site snippet under a given ID, as the separately numbered site and network tables allow.
	 *
	 * @param int $id Snippet ID.
	 *
	 * @return void
	 */
	private function create_site_snippet_with_id( int $id ): void {
		global $wpdb;

		$table = code_snippets()->db->table;

		if ( ! get_snippet( $id, false )->id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The test needs a row with a chosen ID.
			$wpdb->insert(
				$table,
				[
					'id'          => $id,
					'name'        => 'Site twin',
					'description' => '',
					'code'        => '// site twin',
					'tags'        => '',
					'scope'       => 'global',
					'active'      => 0,
				]
			);
			clean_snippets_cache( $table );
		}
	}
}
