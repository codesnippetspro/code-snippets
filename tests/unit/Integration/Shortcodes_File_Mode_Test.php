<?php

namespace Code_Snippets\Integration;

use Code_Snippets\Flat_Files\Flat_File_Config_Repository;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\Flat_Files\WP_Filesystem_Adapter;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_UnitTest_Factory;
use function Code_Snippets\clean_active_snippets_cache;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\code_snippets;
use function Code_Snippets\save_snippet;

/**
 * Tests for the content shortcodes with file-based execution: the files are the live copy, the database the fallback.
 *
 * @group flat-files
 */
class Shortcodes_File_Mode_Test extends UnitTestCase {

	/**
	 * Administrator user ID; a super admin on multisite.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Whether the flat-files directory existed before the test.
	 *
	 * @var bool
	 */
	private bool $had_base_dir;

	/**
	 * Whether file-based execution was enabled before the test.
	 *
	 * @var bool
	 */
	private bool $was_active;

	/**
	 * Create the fixture user.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );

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

		$this->had_base_dir = is_dir( Snippet_Files::get_base_dir() );
		$this->was_active = Snippet_Files::is_active();

		// The plugin's own listeners would rewrite the files on every save, so the files could never differ.
		remove_all_actions( 'code_snippets/create_snippet' );
		remove_all_actions( 'code_snippets/update_snippet' );

		add_shortcode(
			'cs_fixture_tag',
			static function (): string {
				return 'TAG-RAN';
			}
		);
	}

	/**
	 * Restore the flat-files directory after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		// A test can build a second set of shortcodes, as the next request does; give the shortcodes back to the plugin.
		add_shortcode( Shortcodes::CONTENT_SHORTCODE, [ code_snippets()->shortcodes, 'render_content_shortcode' ] );
		add_shortcode( Shortcodes::SOURCE_SHORTCODE, [ code_snippets()->shortcodes, 'render_source_shortcode' ] );

		if ( ! $this->was_active ) {
			$this->snippet_files()->create_all_flat_files( [ 'general' => [ 'enable_flat_files' => false ] ] );
		}

		if ( ! $this->had_base_dir ) {
			( new WP_Filesystem_Adapter() )->rmdir( Snippet_Files::get_base_dir(), true );
		}

		remove_shortcode( 'cs_fixture_tag' );
		parent::tear_down();
	}

	/**
	 * Build a Snippet_Files instance writing to the real filesystem.
	 *
	 * @return Snippet_Files
	 */
	private function snippet_files(): Snippet_Files {
		$fs = new WP_Filesystem_Adapter();

		return new Snippet_Files( code_snippets()->snippet_handler_registry, $fs, new Flat_File_Config_Repository( $fs ) );
	}

	/**
	 * Switch file-based execution on, writing the files from the database.
	 *
	 * @return void
	 */
	private function enable_file_mode(): void {
		$this->snippet_files()->create_all_flat_files( [ 'general' => [ 'enable_flat_files' => true ] ] );
	}

	/**
	 * Save an active content snippet as an administrator.
	 *
	 * @param string $code Snippet code.
	 *
	 * @return Snippet
	 */
	private function content_snippet( string $code ): Snippet {
		wp_set_current_user( self::$admin_id );

		return save_snippet(
			new Snippet(
				[
					'name'   => 'File mode fixture',
					'code'   => $code,
					'scope'  => 'content',
					'active' => true,
				]
			)
		);
	}

	/**
	 * Change a snippet's code in the database only, as restoring the table or editing it outside the plugin does.
	 *
	 * @param int    $snippet_id Snippet ID.
	 * @param string $code       New code.
	 *
	 * @return void
	 */
	private function change_in_database( int $snippet_id, string $code ): void {
		global $wpdb;
		$table_name = code_snippets()->db->get_table_name( false );

		$wpdb->update( $table_name, [ 'code' => $code ], [ 'id' => $snippet_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Changes the row behind the plugin's back.
		clean_snippets_cache( $table_name );
	}

	/**
	 * Directory holding the file index of the content snippets for a table.
	 *
	 * @param bool $network Whether the network-wide (true) or site-wide (false) table is meant.
	 *
	 * @return string
	 */
	private function content_dir( bool $network = false ): string {
		$table_name = code_snippets()->db->get_table_name( $network );
		$handler = code_snippets()->snippet_handler_registry->get_handler( 'html' );

		return Snippet_Files::get_base_dir( Snippet_Files::get_hashed_table_name( $table_name ), $handler->get_dir_name() );
	}

	/**
	 * Change entries in the file index of the content snippets, as a deployment or another tool can, without telling the
	 * plugin.
	 *
	 * @param array<int, mixed> $entries Entries to write, by snippet ID.
	 * @param bool              $network Whether the network-wide (true) or site-wide (false) index is meant.
	 *
	 * @return void
	 */
	private function change_file_index( array $entries, bool $network = false ): void {
		$repo = new Flat_File_Config_Repository( new WP_Filesystem_Adapter() );
		$dir = $this->content_dir( $network );

		wp_mkdir_p( $dir );
		$repo->save( $dir, array_replace( $repo->load( $dir ), $entries ) );
	}

	/**
	 * Write setting values into a snippet's entry in the file index of the content snippets.
	 *
	 * @param int  $snippet_id Snippet ID.
	 * @param bool $value      Value for all three settings.
	 *
	 * @return void
	 */
	private function set_file_copy_settings( int $snippet_id, bool $value ): void {
		$table_name = code_snippets()->db->get_table_name( false );
		$handler = code_snippets()->snippet_handler_registry->get_handler( 'html' );
		$dir = Snippet_Files::get_base_dir( Snippet_Files::get_hashed_table_name( $table_name ), $handler->get_dir_name() );
		$repo = new Flat_File_Config_Repository( new WP_Filesystem_Adapter() );

		$index = $repo->load( $dir );
		$index[ $snippet_id ] = array_merge(
			$index[ $snippet_id ],
			[
				'public_source'      => $value,
				'run_php'            => $value,
				'process_shortcodes' => $value,
			]
		);
		$repo->save( $dir, $index );
		clean_active_snippets_cache( $table_name );
	}

	/**
	 * Every content shortcode on a page shows the copy in the files, not only the first one.
	 *
	 * @return void
	 */
	public function test_every_shortcode_on_a_page_takes_the_file_copy(): void {
		$snippet = $this->content_snippet( '<p>File copy</p>' );
		$this->enable_file_mode();
		$this->change_in_database( $snippet->id, '<p>Database copy</p>' );

		wp_set_current_user( 0 );
		$page = do_shortcode( "[code_snippet id=$snippet->id] [code_snippet id=$snippet->id] [code_snippet id=$snippet->id]" );

		$this->assertSame( 3, substr_count( $page, 'File copy' ) );
		$this->assertStringNotContainsString( 'Database copy', $page );
	}

	/**
	 * When the plugin writes the files again, the next shortcode takes the new copy from the files.
	 *
	 * @return void
	 */
	public function test_rewritten_files_are_read_again(): void {
		$snippet = $this->content_snippet( '<p>First copy</p>' );
		$this->enable_file_mode();

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'First copy', do_shortcode( "[code_snippet id=$snippet->id]" ) );

		$this->change_in_database( $snippet->id, '<p>Second copy</p>' );
		$this->enable_file_mode();
		$this->change_in_database( $snippet->id, '<p>Database copy</p>' );

		wp_set_current_user( 0 );
		$page = do_shortcode( "[code_snippet id=$snippet->id]" );
		$this->assertStringContainsString( 'Second copy', $page );
		$this->assertStringNotContainsString( 'Database copy', $page );
	}

	/**
	 * The copy read from the files is kept for one request only: the next request reads the files again, also where a
	 * persistent object cache keeps its data between requests.
	 *
	 * @return void
	 */
	public function test_next_request_reads_the_files_again(): void {
		$snippet = $this->content_snippet( '<p>First copy</p>' );
		$this->enable_file_mode();

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'First copy', do_shortcode( "[code_snippet id=$snippet->id]" ) );

		$this->change_file_index( [ $snippet->id => array_merge( $snippet->get_fields(), [ 'code' => '<p>Deployed copy</p>' ] ) ] );
		$this->assertStringContainsString( 'First copy', do_shortcode( "[code_snippet id=$snippet->id]" ), 'Same request: the same copy' );

		// The object cache keeps its data, as a persistent cache does; the next request builds the plugin's objects anew.
		new Shortcodes();
		$this->assertStringContainsString( 'Deployed copy', do_shortcode( "[code_snippet id=$snippet->id]" ) );
	}

	/**
	 * A damaged file index, or a damaged entry in it, falls back to the database copy.
	 *
	 * @return void
	 */
	public function test_damaged_file_index_falls_back_to_the_database(): void {
		$damaged = $this->content_snippet( '<p>Database copy</p>' );
		$valid = $this->content_snippet( '<p>Valid database copy</p>' );
		$this->enable_file_mode();
		$this->change_file_index(
			[
				$damaged->id => 'not an entry',
				$valid->id   => array_merge( $valid->get_fields(), [ 'code' => '<p>Valid file copy</p>' ] ),
			]
		);
		clean_active_snippets_cache( code_snippets()->db->get_table_name( false ) );

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'Database copy', do_shortcode( "[code_snippet id=$damaged->id]" ), 'Damaged entry' );
		$this->assertStringContainsString( 'Valid file copy', do_shortcode( "[code_snippet id=$valid->id]" ), 'Other entries still read' );

		file_put_contents( $this->content_dir() . '/index.php', "<?php\nreturn 'not an index';\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Damages the file on purpose.
		clean_active_snippets_cache( code_snippets()->db->get_table_name( false ) );

		$this->assertStringContainsString( 'Valid database copy', do_shortcode( "[code_snippet id=$valid->id]" ), 'Damaged index' );
	}

	/**
	 * A network snippet is read from the network files with the network settings, also when a site snippet has the same
	 * ID, the same code and the opposite settings.
	 *
	 * @return void
	 */
	public function test_network_and_site_snippets_with_the_same_id_stay_apart(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network snippets only exist on multisite installs.' );
		}

		wp_set_current_user( self::$admin_id );
		$network = save_snippet(
			new Snippet(
				[
					'name'          => 'Network fixture',
					'code'          => '<p>Shared code [network-marker]</p>',
					'scope'         => 'content',
					'active'        => true,
					'network'       => true,
					'public_source' => true,
				]
			)
		);
		$this->enable_file_mode();

		$site_entry = array_merge( $network->get_fields(), [ 'network' => false ] );
		$this->change_file_index( [ $network->id => $site_entry ] );
		clean_active_snippets_cache( code_snippets()->db->get_table_name( false ) );

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'network-marker', do_shortcode( "[code_snippet_source id=$network->id network=true]" ), 'Network setting: public' );
		$this->assertStringNotContainsString( 'network-marker', do_shortcode( "[code_snippet_source id=$network->id]" ), 'Site setting for the same ID: hidden' );

		$this->change_file_index( [ $network->id => array_merge( $site_entry, [ 'code' => '<p>Site file copy</p>' ] ) ] );
		clean_active_snippets_cache( code_snippets()->db->get_table_name( false ) );
		$this->change_file_index( [ $network->id => array_merge( $network->get_fields(), [ 'code' => '<p>Network file copy</p>' ] ) ], true );
		clean_active_snippets_cache( code_snippets()->db->get_table_name( true ) );

		$this->assertStringContainsString( 'Site file copy', do_shortcode( "[code_snippet id=$network->id]" ) );
		$this->assertStringContainsString( 'Network file copy', do_shortcode( "[code_snippet id=$network->id network=true]" ) );
	}

	/**
	 * A content snippet the file index does not hold is taken from the database.
	 *
	 * @return void
	 */
	public function test_snippet_missing_from_the_files_comes_from_the_database(): void {
		$this->enable_file_mode();
		$later = $this->content_snippet( '<p>Saved after the files were written</p>' );

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'Saved after the files were written', do_shortcode( "[code_snippet id=$later->id]" ) );
	}

	/**
	 * The three per-snippet settings come from the stored settings, never from the copy in the files.
	 *
	 * @return void
	 */
	public function test_settings_come_from_the_stored_settings_not_the_file_copy(): void {
		$snippet = $this->content_snippet( '<p><?php echo "PHP-" . "RAN"; ?> [cs_fixture_tag]</p>' );
		$this->enable_file_mode();

		$this->set_file_copy_settings( $snippet->id, true );
		wp_set_current_user( 0 );
		$content = do_shortcode( "[code_snippet id=$snippet->id]" );
		$source = do_shortcode( "[code_snippet_source id=$snippet->id]" );

		$this->assertStringNotContainsString( 'PHP-RAN', $content, 'Stored "Evaluate PHP code" is off' );
		$this->assertStringNotContainsString( 'TAG-RAN', $content, 'Stored "Evaluate additional shortcode tags" is off' );
		$this->assertStringNotContainsString( 'cs_fixture_tag', $source, 'Stored "Show this code publicly" is off' );

		wp_set_current_user( self::$admin_id );
		$snippet->public_source = true;
		$snippet->run_php = true;
		$snippet->process_shortcodes = true;
		save_snippet( $snippet );
		$this->set_file_copy_settings( $snippet->id, false );

		wp_set_current_user( 0 );
		$content = do_shortcode( "[code_snippet id=$snippet->id]" );
		$source = do_shortcode( "[code_snippet_source id=$snippet->id]" );

		$this->assertStringContainsString( 'PHP-RAN', $content, 'Stored "Evaluate PHP code" is on' );
		$this->assertStringContainsString( 'TAG-RAN', $content, 'Stored "Evaluate additional shortcode tags" is on' );
		$this->assertStringContainsString( 'cs_fixture_tag', $source, 'Stored "Show this code publicly" is on' );
	}
}
