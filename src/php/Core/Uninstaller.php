<?php
/**
 * Functions for cleaning data when the plugin is uninstalled.
 *
 * @package Code_Snippets
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 */

namespace Code_Snippets\Core;

use Code_Snippets\Admin\Feedback_Panel;
use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Client\Docs_Client;
use Code_Snippets\Client\Feedback_Client;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\Model\Feedback_Connection;
use Code_Snippets\Power_Up\Power_Up;
use Code_Snippets\Search\Universal_Search;
use Code_Snippets\Settings\Version_Switch;
use function Code_Snippets\flush_versioned_cache_groups;

/**
 * Uninstaller class.
 *
 * This class handles the uninstallation of the Code Snippets plugin, including
 * cleaning up data created by the plugin on both single sites and multisite installations.
 *
 * @package Code_Snippets\Core
 */
class Uninstaller {

	/**
	 * Options holding per-snippet settings, for each site and for the network.
	 */
	private const SNIPPET_SETTING_OPTIONS = [
		'code_snippets_locked',
		'code_snippets_public_source',
		'code_snippets_run_php',
		'code_snippets_process_shortcodes',
		'code_snippets_hidden_source',
		'code_snippets_content_use',
		Upgrader::SETTINGS_MIGRATED_OPTION,
		Upgrader::SETTINGS_NOTICE_OPTION,
	];

	/**
	 * Uninstall the Code Snippets plugin.
	 *
	 * @return void
	 */
	public function uninstall_plugin() {
		if ( ! $this->is_complete_uninstall_enabled() ) {
			return;
		}

		if ( is_multisite() ) {
			$this->uninstall_multisite();
		} else {
			$this->uninstall_current_site();
		}

		$this->delete_flat_files_directory();
	}

	/**
	 * Determine whether the option for allowing a complete uninstallation is enabled.
	 *
	 * @return bool
	 */
	public function is_complete_uninstall_enabled(): bool {
		$unified = false;

		if ( is_multisite() ) {
			$menu_perms = get_site_option( 'menu_items', array() );
			$unified = empty( $menu_perms['snippets_settings'] );
		}

		$settings = $unified ? get_site_option( 'code_snippets_settings' ) : get_option( 'code_snippets_settings' );

		return isset( $settings['general']['complete_uninstall'] ) && $settings['general']['complete_uninstall'];
	}

	/**
	 * Clean up data created by this plugin for a single site
	 *
	 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
	 */
	private function uninstall_current_site() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Removes the plugin's own table on uninstall.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}snippets" );

		delete_option( 'code_snippets_version' );

		// Shed cached snippet objects before dropping the recorded cache version,
		// otherwise a same-version reinstall can read data this uninstall removed.
		flush_versioned_cache_groups( (string) get_option( 'code_snippets_cache_version', '' ) );
		delete_option( 'code_snippets_cache_version' );
		delete_option( 'recently_active_snippets' );
		delete_option( 'recently_activated_snippets' );
		delete_option( 'code_snippets_settings' );

		foreach ( self::SNIPPET_SETTING_OPTIONS as $option ) {
			delete_option( $option );
		}
		delete_option( 'code_snippets_stats' );
		delete_option( Crash_Recorder::OPTION );
		delete_option( 'code_snippets_demos_seen' );
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'snippets_cloud_hidden_columns', '', true );
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . Power_Up::SEEN_OPTION, '', true );
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . Power_Up::STILL_OPTION, '', true );
		delete_option( Snippet_Files::DIR_NAMES_OPTION );

		delete_option( 'code_snippets_cloud_settings' );
		delete_transient( 'code_snippets_cloud_links' );
		delete_transient( 'cs_codevault_snippets' );
		delete_transient( 'cs_local_to_cloud_map' );

		Docs_Client::clear_cache();
		Universal_Search::clear_caches();

		delete_option( Feedback_Connection::CREDENTIALS_OPTION );
		delete_transient( Feedback_Panel::SUMMARY_TRANSIENT );
		delete_transient( Feedback_Client::REGISTRATION_FAILURE_TRANSIENT );

		// The switcher caches under a key belonging to whichever source is in
		// force, so it has to do its own clearing rather than name the keys here.
		Version_Switch::clear_version_caches();
	}

	/**
	 * Clean up data created by this plugin on multisite.
	 *
	 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
	 */
	private function uninstall_multisite() {
		global $wpdb;

		// Loop through sites.
		$blog_ids = get_sites( [ 'fields' => 'ids' ] );

		foreach ( $blog_ids as $site_id ) {
			switch_to_blog( $site_id );
			$this->uninstall_current_site();
		}

		restore_current_blog();

		// Remove network snippets table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Removes the plugin's own table on uninstall.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ms_snippets" );

		// Remove saved options.
		delete_site_option( 'code_snippets_version' );
		delete_site_option( 'code_snippets_settings' );
		delete_site_option( 'recently_active_snippets' );
		delete_site_option( 'recently_activated_snippets' );
		delete_site_option( Snippet_Files::DIR_NAMES_OPTION );
		delete_site_transient( Upgrader::TABLE_UPGRADE_WAIT );

		foreach ( self::SNIPPET_SETTING_OPTIONS as $option ) {
			delete_site_option( $option );
		}
	}

	/**
	 * Clean up directory used to store snippet flat files.
	 *
	 * @return void
	 */
	private function delete_flat_files_directory() {
		$flat_files_dir = WP_CONTENT_DIR . '/code-snippets';

		if ( ! is_dir( $flat_files_dir ) ) {
			return;
		}

		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;
		WP_Filesystem();

		if ( $wp_filesystem && $wp_filesystem->is_dir( $flat_files_dir ) ) {
			$wp_filesystem->delete( $flat_files_dir, true );
		}
	}
}
