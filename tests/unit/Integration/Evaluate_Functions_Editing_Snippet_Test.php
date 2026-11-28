<?php

namespace Code_Snippets\Integration;

use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_Application_Passwords;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;
use function Code_Snippets\save_snippet;

/**
 * Tests for which snippet is held back while it is being edited.
 *
 * @group evaluate
 */
class Evaluate_Functions_Editing_Snippet_Test extends UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	protected static int $subscriber_id;

	/**
	 * IDs of the snippets executed during a test.
	 *
	 * @var int[]
	 */
	private array $executed = [];

	/**
	 * Server variables to restore after each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_server = [];

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );
		self::$subscriber_id = $factory->user->create( [ 'role' => 'subscriber' ] );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		foreach ( [ 'REQUEST_URI', 'HTTP_ACCEPT', 'HTTP_X_WP_NONCE', 'PHP_AUTH_USER', 'PHP_AUTH_PW' ] as $key ) {
			$this->saved_server[ $key ] = $_SERVER[ $key ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- saved verbatim to be restored after the test.
		}

		$this->executed = [];
		add_action( 'code_snippets/after_execute_snippet', [ $this, 'record_execution' ], 10, 2 );
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_action( 'code_snippets/after_execute_snippet', [ $this, 'record_execution' ] );
		remove_filter( 'wp_is_application_passwords_available', '__return_true' );

		foreach ( $this->saved_server as $key => $value ) {
			if ( null === $value ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}

		parent::tear_down();
	}

	/**
	 * Record the ID of an executed snippet.
	 *
	 * @param string $code Snippet code.
	 * @param int    $id   Snippet ID.
	 *
	 * @return void
	 */
	public function record_execution( string $code, int $id ): void {
		$this->executed[] = $id;
	}

	/**
	 * Save an active global PHP snippet.
	 *
	 * @return int Snippet ID.
	 */
	private function create_active_snippet(): int {
		$snippet = new Snippet(
			[
				'name'   => 'Active snippet',
				'code'   => 'return 1;',
				'scope'  => 'global',
				'active' => true,
			]
		);

		return save_snippet( $snippet )->id;
	}

	/**
	 * Simulate a JSON request to the given URI.
	 *
	 * @param string  $uri   Request URI.
	 * @param ?string $nonce Value of the X-WP-Nonce header, if any.
	 *
	 * @return void
	 */
	private function simulate_json_request( string $uri, ?string $nonce = null ): void {
		$_SERVER['REQUEST_URI'] = $uri;
		$_SERVER['HTTP_ACCEPT'] = 'application/json';

		if ( null === $nonce ) {
			unset( $_SERVER['HTTP_X_WP_NONCE'] );
		} else {
			$_SERVER['HTTP_X_WP_NONCE'] = $nonce;
		}
	}

	/**
	 * Evaluate active snippets and report whether the given snippet ran.
	 *
	 * @param int $id Snippet ID.
	 *
	 * @return bool
	 */
	private function snippet_runs( int $id ): bool {
		$this->executed = [];
		( new Evaluate_Functions( code_snippets()->db ) )->evaluate_db_snippets();
		return in_array( $id, $this->executed, true );
	}

	/**
	 * Path of the snippet's own REST route on this site.
	 *
	 * @param int $id Snippet ID.
	 *
	 * @return string
	 */
	private function snippet_route( int $id ): string {
		return '/' . rest_get_url_prefix() . '/code-snippets/v1/snippets/' . $id;
	}

	/**
	 * An editor's save request holds back the snippet being saved.
	 *
	 * @return void
	 */
	public function test_snippet_is_held_back_while_a_manager_saves_it(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( self::$admin_id );

		$this->simulate_json_request( $this->snippet_route( $id ), wp_create_nonce( 'wp_rest' ) );

		$this->assertFalse( $this->snippet_runs( $id ) );
	}

	/**
	 * The same request through the rest_route query var holds the snippet back too.
	 *
	 * @return void
	 */
	public function test_snippet_is_held_back_for_rest_route_query_var(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( self::$admin_id );

		$this->simulate_json_request( '/index.php?rest_route=/code-snippets/v1/snippets/' . $id, wp_create_nonce( 'wp_rest' ) );

		$this->assertFalse( $this->snippet_runs( $id ) );
	}

	/**
	 * Sites whose permalinks keep index.php in the path send the same request below it.
	 *
	 * @return void
	 */
	public function test_snippet_is_held_back_for_index_php_permalinks(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( self::$admin_id );

		$this->simulate_json_request( '/index.php' . $this->snippet_route( $id ), wp_create_nonce( 'wp_rest' ) );

		$this->assertFalse( $this->snippet_runs( $id ) );
	}

	/**
	 * On a site in a subdirectory, only the route below that subdirectory holds the snippet back.
	 *
	 * @return void
	 */
	public function test_snippet_route_is_anchored_to_the_site_path(): void {
		$id = $this->create_active_snippet();
		update_option( 'home', 'http://example.org/sub' );
		wp_set_current_user( self::$admin_id );
		$nonce = wp_create_nonce( 'wp_rest' );

		$this->simulate_json_request( '/sub' . $this->snippet_route( $id ), $nonce );
		$this->assertFalse( $this->snippet_runs( $id ), 'Route below the site path' );

		$this->simulate_json_request( $this->snippet_route( $id ), $nonce );
		$this->assertTrue( $this->snippet_runs( $id ), 'Route outside the site path' );
	}

	/**
	 * Send the next request with an application password for the given user.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $valid   Whether to send the right password.
	 *
	 * @return void
	 */
	private function authenticate_with_application_password( int $user_id, bool $valid = true ): void {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		[ $password ] = WP_Application_Passwords::create_new_application_password( $user_id, [ 'name' => 'Test client' ] );

		$_SERVER['PHP_AUTH_USER'] = get_userdata( $user_id )->user_login;
		$_SERVER['PHP_AUTH_PW'] = $valid ? $password : 'wrong-password';
		wp_set_current_user( 0 );
	}

	/**
	 * A REST client signed in with an application password holds back the snippet it saves.
	 *
	 * @return void
	 */
	public function test_snippet_is_held_back_for_application_password_requests(): void {
		$id = $this->create_active_snippet();
		$this->authenticate_with_application_password( self::$admin_id );

		$this->simulate_json_request( $this->snippet_route( $id ) );

		$this->assertFalse( $this->snippet_runs( $id ) );
		$this->assertFalse( has_filter( 'application_password_is_api_request' ), 'Application passwords stay limited to API requests afterwards' );
	}

	/**
	 * An application password counts even when the client also sends a REST nonce that is not valid.
	 *
	 * @return void
	 */
	public function test_application_password_counts_alongside_an_invalid_nonce(): void {
		$id = $this->create_active_snippet();
		$this->authenticate_with_application_password( self::$admin_id );

		$this->simulate_json_request( $this->snippet_route( $id ), 'invalid' );

		$this->assertFalse( $this->snippet_runs( $id ) );
	}

	/**
	 * A wrong application password, or one for a user who cannot manage snippets, holds nothing back.
	 *
	 * @return void
	 */
	public function test_snippet_runs_for_rejected_application_passwords(): void {
		$id = $this->create_active_snippet();

		$this->authenticate_with_application_password( self::$admin_id, false );
		$this->simulate_json_request( $this->snippet_route( $id ) );
		$this->assertTrue( $this->snippet_runs( $id ), 'Wrong password' );

		$this->authenticate_with_application_password( self::$subscriber_id );
		$this->simulate_json_request( $this->snippet_route( $id ) );
		$this->assertTrue( $this->snippet_runs( $id ), 'Subscriber' );
	}

	/**
	 * Logged-out requests to the snippet route still run the snippet.
	 *
	 * @return void
	 */
	public function test_snippet_runs_for_logged_out_request(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( 0 );

		$this->simulate_json_request( $this->snippet_route( $id ) );

		$this->assertTrue( $this->snippet_runs( $id ) );
	}

	/**
	 * A request served as another route or page still runs the snippet.
	 *
	 * @return void
	 */
	public function test_snippet_runs_when_another_route_is_dispatched(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( self::$admin_id );
		$nonce = wp_create_nonce( 'wp_rest' );

		$this->simulate_json_request( $this->snippet_route( $id ) . '?rest_route=&s=x', $nonce );
		$this->assertTrue( $this->snippet_runs( $id ), 'Empty rest_route query var' );

		$this->simulate_json_request( $this->snippet_route( $id ) . '?rest_route=/wp/v2/users', $nonce );
		$this->assertTrue( $this->snippet_runs( $id ), 'Other rest_route query var' );

		$this->simulate_json_request( '/wp-login.php' . $this->snippet_route( $id ), $nonce );
		$this->assertTrue( $this->snippet_runs( $id ), 'Route below another script' );

		$this->simulate_json_request( $this->snippet_route( $id ) . '/extra', $nonce );
		$this->assertTrue( $this->snippet_runs( $id ), 'Longer route' );
	}

	/**
	 * A manager's request without a REST nonce still runs the snippet.
	 *
	 * @return void
	 */
	public function test_snippet_runs_without_rest_nonce(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( self::$admin_id );

		$this->simulate_json_request( $this->snippet_route( $id ) );
		$this->assertTrue( $this->snippet_runs( $id ), 'No nonce' );

		$this->simulate_json_request( $this->snippet_route( $id ), 'invalid' );
		$this->assertTrue( $this->snippet_runs( $id ), 'Invalid nonce' );
	}

	/**
	 * A user who cannot manage snippets does not hold the snippet back.
	 *
	 * @return void
	 */
	public function test_snippet_runs_for_user_without_capability(): void {
		$id = $this->create_active_snippet();
		wp_set_current_user( self::$subscriber_id );

		$this->simulate_json_request( $this->snippet_route( $id ), wp_create_nonce( 'wp_rest' ) );

		$this->assertTrue( $this->snippet_runs( $id ) );
	}

	/**
	 * A site administrator cannot hold back a network snippet.
	 *
	 * @group multisite
	 *
	 * @return void
	 */
	public function test_network_flag_requires_network_capability(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$site_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$id = save_snippet(
			new Snippet(
				[
					'name'    => 'Network snippet',
					'code'    => 'return 1;',
					'scope'   => 'global',
					'active'  => true,
					'network' => true,
				]
			)
		)->id;

		wp_set_current_user( $site_admin );
		$this->simulate_json_request( $this->snippet_route( $id ) . '?network=true', wp_create_nonce( 'wp_rest' ) );
		$this->assertTrue( $this->snippet_runs( $id ), 'Site administrator' );

		wp_set_current_user( self::$admin_id );
		$this->simulate_json_request( $this->snippet_route( $id ) . '?network=true', wp_create_nonce( 'wp_rest' ) );
		$this->assertFalse( $this->snippet_runs( $id ), 'Super admin' );
	}
}
