<?php
/**
 * Tests for reading and saving the plugin settings.
 *
 * @package Code_Snippets
 */

namespace Code_Snippets\Settings;

use Code_Snippets\Admin\Menus\Settings_Menu;
use Code_Snippets\UnitTestCase;
use RuntimeException;

/**
 * Settings read back after a save show the values that were saved.
 *
 * @group settings
 */
class Settings_Test extends UnitTestCase {

	/**
	 * Where the Network Admin handler tried to redirect, captured instead of followed.
	 *
	 * @var string
	 */
	private string $redirected_to = '';

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->redirected_to = '';
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'wp_redirect', [ $this, 'capture_redirect' ] );
		unset( $_GET['update_site_option'], $_POST[ OPTION_NAME ], $_REQUEST['_wpnonce'], $_SERVER['HTTP_REFERER'] );
		parent::tear_down();
	}

	/**
	 * Record the redirect and stop the handler before it exits.
	 *
	 * @param string $location Redirect target.
	 *
	 * @return bool Never returns; the location is kept on the test, not in the message.
	 */
	public function capture_redirect( string $location ): bool {
		$this->redirected_to = $location;
		throw new RuntimeException( 'redirect captured' );
	}

	/**
	 * Save settings as the settings form submits them.
	 *
	 * @param array<string, array<string, string>> $input Posted settings.
	 *
	 * @return void
	 */
	private function submit( array $input ): void {
		register_setting( OPTION_GROUP, OPTION_NAME, [ 'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings' ] );
		update_option( OPTION_NAME, $input );
	}

	/**
	 * A checkbox reads back as saved, whichever way it was changed.
	 *
	 * @return void
	 */
	public function test_saved_checkbox_reads_back_as_saved(): void {
		add_option( OPTION_NAME, Settings_Fields::get_default_values() );
		get_settings_values();

		$this->submit( [ 'general' => [ 'activate_by_default' => 'on' ] ] );
		$this->assertTrue( get_setting( 'general', 'activate_by_default' ) );

		$this->submit( [ 'general' => [] ] );
		$this->assertFalse( get_setting( 'general', 'activate_by_default' ) );

		$this->submit( [ 'general' => [ 'activate_by_default' => 'on' ] ] );
		$this->assertTrue( get_setting( 'general', 'activate_by_default' ) );
	}

	/**
	 * Save settings through the Network Admin handler, which fills in for the
	 * Settings API the Network Admin does not run.
	 *
	 * @param array<string, array<string, string>> $input Posted settings.
	 *
	 * @return string The redirect the handler issued, or an empty string if it returned early.
	 */
	private function submit_network( array $input ): string {
		$_GET['update_site_option'] = 'true';
		$_POST[ OPTION_NAME ]       = $input;
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'code-snippets-options' );
		$_SERVER['HTTP_REFERER']    = admin_url( 'network/settings.php' );

		add_filter( 'wp_redirect', [ $this, 'capture_redirect' ] );

		try {
			( new Settings_Menu() )->update_network_options();
		} catch ( RuntimeException $e ) {
			return $this->redirected_to;
		}

		return '';
	}

	/**
	 * The Network Admin save path stores each value as the type its field declares.
	 *
	 * @return void
	 */
	public function test_network_save_stores_typed_values(): void {
		add_option( OPTION_NAME, Settings_Fields::get_default_values() );
		get_settings_values();

		$redirect = $this->submit_network(
			[
				'general' => [
					'disable_prism'      => 'on',
					'visual_editor_rows' => '7.9',
					'list_order'         => 'not-an-option',
				],
			]
		);

		$this->assertStringContainsString( 'settings-updated=true', $redirect, 'the handler redirects back to the settings screen' );
		$this->assertTrue( get_setting( 'general', 'disable_prism' ), 'a checkbox is stored as a boolean' );
		$this->assertSame( 7, get_setting( 'general', 'visual_editor_rows' ), 'a number is stored as an integer' );
		$this->assertSame( 'priority-asc', get_setting( 'general', 'list_order' ), 'a value outside the field options is rejected' );
	}
}
