<?php

namespace Code_Snippets\Admin;

use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use RuntimeException;
use WPDieException;
use WP_UnitTest_Factory;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;
use function Code_Snippets\save_snippet;
use function Code_Snippets\settle_paused_public_source;

/**
 * Tests for telling snippet managers about paused "Show this code publicly" settings, and settling them.
 *
 * @group snippet-settings
 */
class Paused_Settings_Test extends UnitTestCase {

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
	 * Remove the request data and redirect stop a test set.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST = [];
		$_REQUEST = [];
		remove_all_filters( 'wp_redirect' );
		parent::tear_down();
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
	 * Save a public snippet, then change its code in the table alone, as a table-only restore would.
	 *
	 * @param string $name    Snippet name.
	 * @param bool   $network Whether the snippet is network-wide.
	 *
	 * @return Snippet Snippet as saved, before the change.
	 */
	private function create_paused_snippet( string $name, bool $network = false ): Snippet {
		global $wpdb;

		wp_set_current_user( self::$admin_id );
		$snippet = save_snippet(
			new Snippet(
				[
					'name'          => $name,
					'code'          => '// shown code',
					'public_source' => true,
					'network'       => $network,
				]
			)
		);

		$table = code_snippets()->db->get_table_name( $network );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Stands in for a change made to the table alone.
		$wpdb->update( $table, [ 'code' => "// $name, changed outside the plugin" ], [ 'id' => $snippet->id ] );
		clean_snippets_cache( $table );

		return $snippet;
	}

	/**
	 * Render the notice as the given user.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string
	 */
	private function render_notice( int $user_id ): string {
		wp_set_current_user( $user_id );
		ob_start();
		$this->admin()->print_paused_settings_notice();

		return (string) ob_get_clean();
	}

	/**
	 * Post the settle form to its handler as the given user.
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $fields  Form fields.
	 *
	 * @return void
	 */
	private function post_settle_form( int $user_id, array $fields ): void {
		wp_set_current_user( $user_id );
		$_POST = array_merge( [ '_wpnonce' => wp_create_nonce( Bootstrap_Admin::PAUSED_SETTINGS_ACTION ) ], $fields );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test builds the request the form sends.

		add_filter(
			'wp_redirect',
			static function () {
				throw new RuntimeException( 'Redirected' );
			}
		);

		$this->admin()->handle_paused_settings();
	}

	/**
	 * Snippet managers are told which snippets are paused; others are not.
	 *
	 * @return void
	 */
	public function test_notice_lists_paused_snippets_for_managers(): void {
		$paused = $this->create_paused_snippet( 'Paused gateway settings' );

		$this->assertFalse( get_snippet( $paused->id )->public_source );

		$notice = $this->render_notice( self::$admin_id );
		$this->assertStringContainsString( 'Paused gateway settings', $notice );
		$this->assertStringContainsString( 'Confirm and show their code', $notice );
		$this->assertStringContainsString( "value=\"$paused->id\"", $notice );
		$this->assertStringNotContainsString( 'changed outside the plugin', $notice, 'No code in the notice' );

		$this->assertSame( '', $this->render_notice( self::$editor_id ), 'Editor' );
	}

	/**
	 * Confirming shows the code again; turning off removes the setting; snippets not shown are left alone.
	 *
	 * @return void
	 */
	public function test_settling_confirms_or_turns_off_only_the_listed_snippets(): void {
		$confirmed = $this->create_paused_snippet( 'Confirmed snippet' );
		$turned_off = $this->create_paused_snippet( 'Turned off snippet' );
		$not_listed = $this->create_paused_snippet( 'Snippet not listed' );

		settle_paused_public_source( [ $confirmed->id ], true );
		settle_paused_public_source( [ $turned_off->id ], false );

		$this->assertTrue( get_snippet( $confirmed->id )->public_source );
		$this->assertArrayNotHasKey( $turned_off->id, get_option( 'code_snippets_public_source', [] ) );
		$this->assertFalse( get_snippet( $not_listed->id )->public_source );
		$this->assertArrayHasKey( $not_listed->id, get_option( 'code_snippets_public_source', [] ), 'Still paused' );
		$this->assertStringContainsString( 'Snippet not listed', $this->render_notice( self::$admin_id ) );
	}

	/**
	 * The form handler settles the listed snippets for a snippet manager.
	 *
	 * @return void
	 */
	public function test_form_confirms_for_a_snippet_manager(): void {
		$paused = $this->create_paused_snippet( 'Confirmed through the form' );

		try {
			$this->post_settle_form(
				self::$admin_id,
				[
					'snippet_ids' => [ (string) $paused->id ],
					'decision'    => 'confirm',
				]
			);
		} catch ( RuntimeException $redirect ) {
			$this->assertSame( 'Redirected', $redirect->getMessage() );
		}

		$this->assertTrue( get_snippet( $paused->id )->public_source );
	}

	/**
	 * A site administrator cannot confirm paused network settings.
	 *
	 * @return void
	 */
	public function test_site_administrator_cannot_confirm_network_settings(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$paused = $this->create_paused_snippet( 'Paused network snippet', true );
		$site_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		try {
			$this->post_settle_form(
				$site_admin,
				[
					'network'     => '1',
					'snippet_ids' => [ (string) $paused->id ],
					'decision'    => 'confirm',
				]
			);
			$this->fail( 'Expected the request to be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertStringContainsString( 'not allowed', $refused->getMessage() );
		}

		$this->assertFalse( get_snippet( $paused->id, true )->public_source );
	}

	/**
	 * The form is refused without a valid nonce, and for users who do not manage snippets.
	 *
	 * @return void
	 */
	public function test_form_needs_a_valid_nonce_and_a_snippet_manager(): void {
		$paused = $this->create_paused_snippet( 'Guarded by the form checks' );
		$fields = [
			'snippet_ids' => [ (string) $paused->id ],
			'decision'    => 'confirm',
		];

		wp_set_current_user( self::$admin_id );
		$_POST = array_merge( [ '_wpnonce' => 'not-a-valid-nonce' ], $fields );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The test builds the request the form sends.

		try {
			$this->admin()->handle_paused_settings();
			$this->fail( 'Expected a request without a valid nonce to be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertFalse( get_snippet( $paused->id )->public_source, 'No valid nonce' );
		}

		try {
			$this->post_settle_form( self::$editor_id, $fields );
			$this->fail( 'Expected an editor to be refused.' );
		} catch ( WPDieException $refused ) {
			$this->assertStringContainsString( 'not allowed', $refused->getMessage() );
		}

		$this->assertFalse( get_snippet( $paused->id )->public_source, 'Editor' );
	}

	/**
	 * The notice also shows on the Dashboard and Plugins screens.
	 *
	 * @return void
	 */
	public function test_notice_shows_on_the_dashboard_and_plugins_screens(): void {
		$this->create_paused_snippet( 'Paused on the main screens' );
		wp_set_current_user( self::$admin_id );
		$admin = $this->admin();

		$screens = [
			'dashboard' => 'Paused on the main screens',
			'plugins'   => 'Paused on the main screens',
			'edit-post' => null,
		];

		if ( is_multisite() ) {
			$this->create_paused_snippet( 'Paused on the network screens', true );
			wp_set_current_user( self::$admin_id );
			$screens['dashboard-network'] = 'Paused on the network screens';
			$screens['plugins-network'] = 'Paused on the network screens';
		}

		foreach ( $screens as $screen => $expected ) {
			set_current_screen( $screen );
			ob_start();
			$admin->print_paused_settings_notice_elsewhere();
			$notice = (string) ob_get_clean();

			if ( null === $expected ) {
				$this->assertSame( '', $notice, $screen );
			} else {
				$this->assertStringContainsString( $expected, $notice, $screen );
			}
		}
	}

	/**
	 * A damaged entry in the setting's list counts as off, without a PHP warning.
	 *
	 * @return void
	 */
	public function test_damaged_entry_counts_as_off(): void {
		wp_set_current_user( self::$admin_id );
		$snippet = save_snippet(
			new Snippet(
				[
					'name'          => 'Damaged entry',
					'public_source' => true,
				]
			)
		);

		update_option( 'code_snippets_public_source', [ $snippet->id => [ 'not', 'a', 'fingerprint' ] ] );
		clean_snippets_cache( code_snippets()->db->table );

		$this->assertFalse( get_snippet( $snippet->id )->public_source );
	}
}
