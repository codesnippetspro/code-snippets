<?php

namespace Code_Snippets\Flat_Files;

use Code_Snippets\UnitTestCase;
use function Code_Snippets\code_snippets;

/**
 * Tests for WP_Filesystem_Adapter when WP_Filesystem fails to initialize.
 *
 * @group flat-files
 */
class WP_Filesystem_Adapter_Test extends UnitTestCase {

	/**
	 * An unconnected FTP filesystem leaves WP_Filesystem() false and must not fatal on startup checks.
	 *
	 * @return void
	 */
	public function test_unconnected_ftp_filesystem_returns_false_without_fatal(): void {
		global $wp_filesystem;

		$previous_filesystem = $wp_filesystem;
		$force_ftpext        = static function () {
			return 'ftpext';
		};
		add_filter( 'filesystem_method', $force_ftpext );

		try {
			$adapter       = new WP_Filesystem_Adapter();
			$config_repo   = new Flat_File_Config_Repository( $adapter );
			$snippet_files = new Snippet_Files( code_snippets()->snippet_handler_registry, $adapter, $config_repo );

			$this->assertFalse( $adapter->is_writable( WP_CONTENT_DIR ) );
			$this->assertFalse( $adapter->is_dir( WP_CONTENT_DIR ) );
			$this->assertFalse( $adapter->exists( WP_CONTENT_DIR ) );

			$snippet_files->register_hooks();
			$snippet_files->maybe_recreate_flat_files();
		} finally {
			remove_filter( 'filesystem_method', $force_ftpext );
			$wp_filesystem = $previous_filesystem;
			WP_Filesystem();
		}
	}
}
