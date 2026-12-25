<?php

namespace Code_Snippets\Core;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\REST_API\Preferences\Stats_View_Rest_Controller;
use Code_Snippets\REST_API\Preferences\Snippet_View_REST_Controller;
use Code_Snippets\Settings\Version_Switch;
use Code_Snippets\UnitTestCase;
use function Code_Snippets\code_snippets;

/**
 * Tests for complete plugin uninstallation.
 */
class Uninstaller_Test extends UnitTestCase {

	/**
	 * Restore the snippets table after testing complete uninstallation.
	 *
	 * @return void
	 */
	public function tear_down() {
		code_snippets()->db->create_or_upgrade_tables();
		Version_Switch::clear_version_caches();
		delete_option( Snippet_View_REST_Controller::OPTION_NAME );
		delete_option( Stats_View_Rest_Controller::OPTION_NAME );
		delete_option( 'code_snippets_settings' );
		delete_site_option( 'code_snippets_settings' );
		delete_site_transient( Upgrader::TABLE_UPGRADE_WAIT );

		parent::tear_down();
	}

	/**
	 * Complete uninstall removes saved Stats chart view preferences.
	 *
	 * @return void
	 */
	public function test_complete_uninstall_removes_stats_chart_view_preferences(): void {
		update_option(
			'code_snippets_settings',
			[
				'general' => [ 'complete_uninstall' => true ],
			]
		);

		update_option(
			Stats_View_Rest_Controller::OPTION_NAME,
			[
				'type'       => 'pie',
				'activation' => 'bar',
				'location'   => 'pie',
			]
		);

		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_option( Stats_View_Rest_Controller::OPTION_NAME ) );
	}

	/**
	 * Complete uninstall removes the stored names of the snippet file directories.
	 *
	 * @return void
	 */
	public function test_complete_uninstall_removes_flat_file_directory_names(): void {
		update_option(
			'code_snippets_settings',
			[
				'general' => [ 'complete_uninstall' => true ],
			]
		);

		update_option( Snippet_Files::DIR_NAMES_OPTION, [ code_snippets()->db->table => 'directory' ] );

		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_option( Snippet_Files::DIR_NAMES_OPTION ) );
	}

	/**
	 * Complete uninstall removes the record of the last snippet error.
	 *
	 * @return void
	 */
	public function test_complete_uninstall_removes_the_last_crash(): void {
		update_site_option(
			'code_snippets_settings',
			[
				'general' => [ 'complete_uninstall' => true ],
			]
		);

		Crash_Recorder::record_error( 5, new \RuntimeException( 'Failed' ) );
		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_option( Crash_Recorder::OPTION ) );
	}

	/**
	 * Complete uninstall takes the version switcher's transients with it, whichever
	 * source cached them.
	 *
	 * @return void
	 */
	public function test_complete_uninstall_removes_version_switcher_transients(): void {
		update_option(
			'code_snippets_settings',
			[
				'general' => [ 'complete_uninstall' => true ],
			]
		);

		$cache_key = Version_Switch::get_source()->get_cache_key();

		set_transient(
			$cache_key,
			[
				'versions' => [],
				'floor'    => '',
			],
			HOUR_IN_SECONDS
		);
		set_transient( 'code_snippets_version_switch_progress', '3.9.2', HOUR_IN_SECONDS );
		set_transient( 'code_snippets_version_switch_error', 'version_source_request_error', HOUR_IN_SECONDS );

		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_transient( $cache_key ) );
		$this->assertFalse( get_transient( 'code_snippets_version_switch_progress' ) );
		$this->assertFalse( get_transient( 'code_snippets_version_switch_error' ) );
	}

	/**
	 * Complete uninstall on a network removes the network settings and the wait before a table upgrade is retried.
	 *
	 * @return void
	 */
	public function test_complete_uninstall_removes_network_options(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network options only exist on multisite installs.' );
		}

		update_site_option(
			'code_snippets_settings',
			[
				'general' => [ 'complete_uninstall' => true ],
			]
		);

		set_site_transient( Upgrader::TABLE_UPGRADE_WAIT, true, 300 );

		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_site_option( 'code_snippets_settings' ) );
		$this->assertFalse( get_site_transient( Upgrader::TABLE_UPGRADE_WAIT ) );
	}

	/**
	 * Uninstalling from a network without complete uninstall leaves the network options in place.
	 *
	 * @return void
	 */
	public function test_network_options_are_kept_without_complete_uninstall(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network options only exist on multisite installs.' );
		}

		$settings = [
			'general' => [ 'complete_uninstall' => false ],
		];

		update_site_option( 'code_snippets_settings', $settings );
		set_site_transient( Upgrader::TABLE_UPGRADE_WAIT, true, 300 );

		( new Uninstaller() )->uninstall_plugin();

		$this->assertSame( $settings, get_site_option( 'code_snippets_settings' ) );
		$this->assertTrue( (bool) get_site_transient( Upgrader::TABLE_UPGRADE_WAIT ) );
	}
}
