<?php

namespace Code_Snippets\Tests\API;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\Integration\Evaluate_Functions;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use function Code_Snippets\activate_snippet;
use function Code_Snippets\code_snippets;
use function Code_Snippets\save_snippet;

/**
 * Tests for recording which snippet caused an error.
 *
 * @group api
 */
class Crash_Recorder_Test extends UnitTestCase {

	/**
	 * Start each test with nothing recorded and no snippet running.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		Crash_Recorder::clear();

		\Closure::bind(
			static function () {
				self::$running = [];
				self::$recorded_fatal = false;
			},
			null,
			Crash_Recorder::class
		)();
	}

	/**
	 * A fatal error.
	 *
	 * @param string $file File PHP reported it in.
	 *
	 * @return array<string, mixed>
	 */
	private static function fatal( string $file ): array {
		return [
			'type'    => E_ERROR,
			'message' => 'Call to undefined function nope()',
			'file'    => $file,
			'line'    => 3,
		];
	}

	/**
	 * A fatal error while a snippet's own code runs is blamed on that snippet.
	 *
	 * @return void
	 */
	public function test_blames_the_running_snippet(): void {
		Crash_Recorder::start( 7 );
		Crash_Recorder::record_fatal( self::fatal( '/var/www/wp-includes/plugin.php' ) );

		$crash = Crash_Recorder::get();
		$this->assertSame( 7, $crash['snippet_id'] );
		$this->assertSame( 'Call to undefined function nope()', $crash['message'] );
		$this->assertSame( 3, $crash['line'] );
		$this->assertTrue( $crash['fatal'] );
	}

	/**
	 * An error in a network-wide snippet's own code is not recorded for the site.
	 *
	 * @return void
	 */
	public function test_ignores_a_running_network_snippet(): void {
		Crash_Recorder::start( null );
		Crash_Recorder::record_fatal( self::fatal( '/var/www/wp-includes/plugin.php' ) );

		$this->assertNull( Crash_Recorder::get() );
	}

	/**
	 * A later error in a network-wide snippet run from a file is not recorded for the site.
	 *
	 * @return void
	 */
	public function test_ignores_a_network_snippet_file(): void {
		$network_dir = Snippet_Files::get_base_dir( code_snippets()->db->ms_table, 'php' );

		Crash_Recorder::record_fatal( self::fatal( "$network_dir/42.php" ) );

		$this->assertNull( Crash_Recorder::get() );
	}

	/**
	 * A later fatal error in a snippet stored in the database is recorded, but not blamed on any one snippet.
	 *
	 * @return void
	 */
	public function test_records_a_later_snippet_error_without_blame(): void {
		Crash_Recorder::record_fatal( self::fatal( "/var/www/wp-content/plugins/code-snippets/php/snippet-ops.php(1440) : eval()'d code" ) );

		$crash = Crash_Recorder::get();
		$this->assertNotNull( $crash );
		$this->assertNull( $crash['snippet_id'] );
	}

	/**
	 * A later fatal error in a snippet run from a file is blamed on the snippet the file belongs to.
	 *
	 * @return void
	 */
	public function test_blames_a_snippet_file(): void {
		$site_dir = Snippet_Files::get_base_dir( code_snippets()->db->get_table_name( false ), 'php' );

		Crash_Recorder::record_fatal( self::fatal( "$site_dir/42.php" ) );

		$this->assertSame( 42, Crash_Recorder::get()['snippet_id'] );
	}

	/**
	 * Errors from anywhere else are not recorded.
	 *
	 * @return void
	 */
	public function test_ignores_errors_from_elsewhere(): void {
		Crash_Recorder::record_fatal( self::fatal( WP_CONTENT_DIR . '/plugins/another-plugin/another-plugin.php' ) );

		$this->assertNull( Crash_Recorder::get() );
	}

	/**
	 * Only the first line of a message is kept, without the server path PHP adds to an uncaught error.
	 *
	 * @return void
	 */
	public function test_keeps_messages_free_of_server_paths(): void {
		Crash_Recorder::start( 3 );
		Crash_Recorder::record_fatal(
			[
				'type'    => E_ERROR,
				'message' => "Uncaught Error: Call to undefined function nope() in /var/www/wp-content/plugins/code-snippets/php/snippet-ops.php(1440) : eval()'d code:1\nStack trace:\n#0 /var/www/wp-includes/class-wp-hook.php(324): {closure}('')",
				'file'    => "/var/www/wp-content/plugins/code-snippets/php/snippet-ops.php(1440) : eval()'d code",
				'line'    => 1,
			]
		);

		$this->assertSame( 'Uncaught Error: Call to undefined function nope()', Crash_Recorder::get()['message'] );
	}

	/**
	 * The same error is not written again on every page load.
	 *
	 * @return void
	 */
	public function test_does_not_rewrite_a_repeated_error(): void {
		$error = new \RuntimeException( 'Again' );
		Crash_Recorder::record_error( 5, $error );

		$stored = get_option( Crash_Recorder::OPTION );
		$stored['time'] = gmdate( 'c', time() - 60 );
		update_option( Crash_Recorder::OPTION, $stored, false );

		Crash_Recorder::record_error( 5, $error );
		$this->assertSame( $stored['time'], Crash_Recorder::get()['time'] );

		Crash_Recorder::record_error( 6, $error );
		$this->assertSame( 6, Crash_Recorder::get()['snippet_id'] );
	}

	/**
	 * Count how often the record is written while errors are recorded.
	 *
	 * @param callable $record Records the errors.
	 *
	 * @return int
	 */
	private static function count_writes( callable $record ): int {
		$writes = 0;
		$count = static function () use ( &$writes ) {
			++$writes;
		};

		add_action( 'update_option_' . Crash_Recorder::OPTION, $count );
		add_action( 'add_option_' . Crash_Recorder::OPTION, $count );
		$record();
		remove_action( 'update_option_' . Crash_Recorder::OPTION, $count );
		remove_action( 'add_option_' . Crash_Recorder::OPTION, $count );

		return $writes;
	}

	/**
	 * Several failing snippets are each written once, not on every page load.
	 *
	 * @return void
	 */
	public function test_does_not_rewrite_errors_of_several_snippets(): void {
		$error = new \RuntimeException( 'Again' );
		$load_page = static function () use ( $error ) {
			Crash_Recorder::record_error( 5, $error );
			Crash_Recorder::record_error( 6, $error );
		};

		$this->assertSame( 2, self::count_writes( $load_page ) );
		$this->assertSame( 0, self::count_writes( $load_page ) );
		$this->assertSame( 6, Crash_Recorder::get()['snippet_id'] );
	}

	/**
	 * An error whose message changes each time is written once, not on every page load.
	 *
	 * @return void
	 */
	public function test_does_not_rewrite_an_error_with_a_changing_message(): void {
		$load_page = static function () {
			foreach ( [ 'Failed at 10:01', 'Failed at 10:02', 'Failed at 10:03' ] as $message ) {
				Crash_Recorder::record_error( 5, new \RuntimeException( $message ) );
			}
		};

		$this->assertSame( 1, self::count_writes( $load_page ) );
	}

	/**
	 * Saving a snippet lets its error be recorded again, even when another snippet's error was the last one.
	 *
	 * @return void
	 */
	public function test_records_an_error_again_after_its_snippet_is_saved(): void {
		$error = new \RuntimeException( 'Again' );
		Crash_Recorder::record_error( 5, $error );
		Crash_Recorder::record_error( 6, $error );

		Crash_Recorder::forget_saved_snippet( new Snippet( [ 'id' => 5 ] ), code_snippets()->db->table );
		$this->assertSame( 6, Crash_Recorder::get()['snippet_id'] );

		Crash_Recorder::record_error( 5, $error );
		$this->assertSame( 5, Crash_Recorder::get()['snippet_id'] );
	}

	/**
	 * Only the documented fields are given out.
	 *
	 * @return void
	 */
	public function test_gives_only_the_documented_fields(): void {
		Crash_Recorder::record_error( 5, new \RuntimeException( 'Failed' ) );

		$this->assertSame( [ 'snippet_id', 'message', 'line', 'fatal', 'time' ], array_keys( Crash_Recorder::get() ) );
	}

	/**
	 * An error a site snippet throws while the site loads is recorded against it, and the site carries on.
	 *
	 * @return void
	 */
	public function test_records_an_error_a_running_snippet_throws(): void {
		$snippet = save_snippet(
			new Snippet(
				[
					'name' => 'Throws',
					'code' => 'throw new \RuntimeException( "Snippet failed" );',
				]
			)
		);
		activate_snippet( $snippet->id, false );

		( new Evaluate_Functions( code_snippets()->db ) )->evaluate_early();

		$crash = Crash_Recorder::get();
		$this->assertSame( $snippet->id, $crash['snippet_id'] );
		$this->assertSame( 'Snippet failed', $crash['message'] );
		$this->assertFalse( $crash['fatal'] );
	}
}
