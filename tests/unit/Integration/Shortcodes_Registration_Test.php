<?php

namespace Code_Snippets\Integration;

use Code_Snippets\Flat_Files\Flat_File_Config_Repository;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\Flat_Files\WP_Filesystem_Adapter;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use function Code_Snippets\code_snippets;
use function Code_Snippets\save_snippet;

/**
 * Tests for the content shortcodes as the plugin registers them when it loads.
 *
 * Each test runs in a process of its own, so the shortcodes are registered by the plugin itself and not by an earlier
 * test.
 *
 * @group flat-files
 */
class Shortcodes_Registration_Test extends UnitTestCase {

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
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->had_base_dir = is_dir( Snippet_Files::get_base_dir() );
		$this->was_active = Snippet_Files::is_active();
	}

	/**
	 * Restore the flat-files directory after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( ! $this->was_active ) {
			$this->snippet_files()->create_all_flat_files( [ 'general' => [ 'enable_flat_files' => false ] ] );
		}

		if ( ! $this->had_base_dir ) {
			( new WP_Filesystem_Adapter() )->rmdir( Snippet_Files::get_base_dir(), true );
		}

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
	 * The content shortcodes are registered to the plugin's own Shortcodes object, the one its cache clearing reaches.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_shortcodes_are_registered_to_the_plugins_own_object(): void {
		global $shortcode_tags;

		$this->assertSame( [ code_snippets()->shortcodes, 'render_content_shortcode' ], $shortcode_tags[ Shortcodes::CONTENT_SHORTCODE ] );
		$this->assertSame( [ code_snippets()->shortcodes, 'render_source_shortcode' ], $shortcode_tags[ Shortcodes::SOURCE_SHORTCODE ] );
	}

	/**
	 * With file-based execution, a content shortcode shows the new copy once the plugin rewrites the files in the same
	 * request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_shortcode_shows_files_rewritten_in_the_same_request(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}

		$snippet = save_snippet(
			new Snippet(
				[
					'name'   => 'Registration fixture',
					'code'   => 'FIRST-FILE',
					'scope'  => 'content',
					'active' => true,
				]
			)
		);
		$shortcode = sprintf( '[%s id=%d]', Shortcodes::CONTENT_SHORTCODE, $snippet->id );
		$this->snippet_files()->create_all_flat_files( [ 'general' => [ 'enable_flat_files' => true ] ] );

		$this->assertSame( 'FIRST-FILE', do_shortcode( $shortcode ) );

		$snippet->code = 'SECOND-FILE';
		save_snippet( $snippet );
		$this->snippet_files()->create_all_flat_files( [ 'general' => [ 'enable_flat_files' => true ] ] );

		$this->assertSame( 'SECOND-FILE', do_shortcode( $shortcode ) );
	}
}
