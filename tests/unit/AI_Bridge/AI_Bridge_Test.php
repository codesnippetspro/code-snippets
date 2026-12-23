<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\AI_Bridge\AI_Bridge;
use Code_Snippets\Admin\Bootstrap_Admin;
use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use RuntimeException;
use WP_Screen;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;
use function Code_Snippets\delete_snippet;
use function Code_Snippets\save_snippet;
use function Code_Snippets\trash_snippet;

/**
 * Tests for who sees the "Connect your AI" button, and where YOLO's own setup notice gives way to it.
 *
 * @group ai-bridge
 */
class AI_Bridge_Test extends UnitTestCase {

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
	 * Remove filters a test added.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'code_snippets/ai_bridge/show_button' );
		remove_all_filters( 'code_snippets_cap' );
		remove_all_filters( 'code_snippets_network_cap' );
		Crash_Recorder::clear();
		parent::tear_down();
	}

	/**
	 * A bridge that takes itself for the given edition of the plugin.
	 *
	 * @param bool $is_pro Whether it is the Pro edition.
	 *
	 * @return AI_Bridge
	 */
	private function bridge_for_edition( bool $is_pro ): AI_Bridge {
		return new class( $is_pro ) extends AI_Bridge {

			/**
			 * Whether this is the Pro edition.
			 *
			 * @var bool
			 */
			private bool $is_pro;

			/**
			 * Class constructor.
			 *
			 * @param bool $is_pro Whether this is the Pro edition.
			 */
			public function __construct( bool $is_pro ) {
				parent::__construct();
				$this->is_pro = $is_pro;
			}

			/**
			 * Whether this is the Pro edition of the plugin.
			 *
			 * @return bool
			 */
			protected function is_pro_edition(): bool {
				return $this->is_pro;
			}
		};
	}

	/**
	 * Administrators see the button; a filter can hide it.
	 *
	 * @return void
	 */
	public function test_shows_the_button_to_administrators(): void {
		$bridge = $this->bridge_for_edition( false );
		wp_set_current_user( self::$admin_id );
		$this->assertTrue( $bridge->is_visible() );

		add_filter( 'code_snippets/ai_bridge/show_button', '__return_false' );
		$this->assertFalse( $bridge->is_visible() );
	}

	/**
	 * In the Pro edition the button is hidden unless a filter shows it.
	 *
	 * @return void
	 */
	public function test_hides_the_button_in_the_pro_edition_unless_filtered(): void {
		$bridge = $this->bridge_for_edition( true );
		wp_set_current_user( self::$admin_id );
		$this->assertFalse( $bridge->is_visible() );

		add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );
		$this->assertTrue( $bridge->is_visible() );
	}

	/**
	 * The button is hidden from administrators a site does not let manage snippets.
	 *
	 * @return void
	 */
	public function test_hides_the_button_without_the_code_snippets_capability(): void {
		wp_set_current_user( self::$admin_id );
		add_filter( 'code_snippets_cap', static fn(): string => 'do_not_allow' );
		add_filter( 'code_snippets_network_cap', static fn(): string => 'do_not_allow' );
		add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );

		$this->assertFalse( code_snippets()->ai_bridge->is_visible() );
	}

	/**
	 * A filter cannot show the button to someone YOLO would refuse.
	 *
	 * @return void
	 */
	public function test_never_shows_the_button_below_administrator(): void {
		wp_set_current_user( self::$editor_id );
		add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );

		$this->assertFalse( code_snippets()->ai_bridge->is_visible() );
	}

	/**
	 * YOLO's first-run notice is hidden on the Snippets screen while the button offers setup, and nowhere else.
	 *
	 * @return void
	 */
	public function test_hides_yolos_notice_only_beside_the_button(): void {
		set_current_screen( 'dashboard' );
		code_snippets()->admin = new Bootstrap_Admin();
		code_snippets()->admin->load_classes();

		$bridge = $this->bridge_for_edition( false );
		$hookname = code_snippets()->admin->menus['manage']->get_hookname();
		$snippets_screen = WP_Screen::get( $hookname );
		$dashboard = WP_Screen::get( 'dashboard' );

		wp_set_current_user( self::$admin_id );
		$this->assertFalse( $bridge->filter_first_run_notice( true, $snippets_screen ) );
		$this->assertTrue( $bridge->filter_first_run_notice( true, $dashboard ) );
		$this->assertTrue( $bridge->filter_first_run_notice( true, null ) );

		add_filter( 'code_snippets/ai_bridge/show_button', '__return_false' );
		$this->assertTrue( $bridge->filter_first_run_notice( true, $snippets_screen ) );
	}

	/**
	 * Save a snippet on this site and record an error from it.
	 *
	 * @return Snippet The saved snippet.
	 */
	private function record_crash_from_new_snippet(): Snippet {
		$snippet = save_snippet(
			new Snippet(
				[
					'name' => 'Scroll to top',
					'code' => 'echo 1;',
				]
			)
		);

		Crash_Recorder::record_error( $snippet->id, new RuntimeException( 'Something broke' ) );

		return $snippet;
	}

	/**
	 * Move the recorded error back in time, as if it happened before the snippet was last saved.
	 *
	 * @return void
	 */
	private function age_recorded_crash(): void {
		$crash = Crash_Recorder::get();
		$crash['time'] = gmdate( 'c', time() - HOUR_IN_SECONDS );
		update_option( Crash_Recorder::OPTION, $crash, false );
	}

	/**
	 * The sidebar names the snippet behind the last error, with a link to edit it.
	 *
	 * @return void
	 */
	public function test_last_crash_names_the_snippet(): void {
		$snippet = $this->record_crash_from_new_snippet();
		$crash = code_snippets()->ai_bridge->get_last_crash();

		$this->assertIsArray( $crash );
		$this->assertSame( [ 'snippetId', 'name', 'message', 'time', 'editUrl' ], array_keys( $crash ) );
		$this->assertSame( $snippet->id, $crash['snippetId'] );
		$this->assertSame( 'Scroll to top', $crash['name'] );
		$this->assertSame( 'Something broke', $crash['message'] );
		$this->assertStringContainsString( 'id=' . $snippet->id, $crash['editUrl'] );
		$this->assertArrayHasKey( 'lastCrash', code_snippets()->ai_bridge->get_screen_data() );
	}

	/**
	 * With no error recorded there is nothing to show.
	 *
	 * @return void
	 */
	public function test_no_last_crash_without_record(): void {
		$this->assertNull( code_snippets()->ai_bridge->get_last_crash() );
		$this->assertNull( code_snippets()->ai_bridge->get_screen_data()['lastCrash'] );
	}

	/**
	 * An error from a snippet that is trashed or gone is not shown.
	 *
	 * @return void
	 */
	public function test_no_last_crash_for_trashed_or_missing_snippet(): void {
		$snippet = $this->record_crash_from_new_snippet();

		trash_snippet( $snippet->id );
		$this->assertNull( code_snippets()->ai_bridge->get_last_crash() );

		delete_snippet( $snippet->id );
		$this->assertNull( code_snippets()->ai_bridge->get_last_crash() );
	}

	/**
	 * An error not caused by a snippet on this site is not shown.
	 *
	 * @return void
	 */
	public function test_no_last_crash_when_not_a_snippet(): void {
		update_option(
			Crash_Recorder::OPTION,
			[
				'snippet_id' => null,
				'message'    => 'Something broke',
				'line'       => 3,
				'fatal'      => true,
				'time'       => gmdate( 'c' ),
			],
			false
		);

		$this->assertNull( code_snippets()->ai_bridge->get_last_crash() );
	}

	/**
	 * Once the snippet is saved after the error, the error is taken as dealt with.
	 *
	 * @return void
	 */
	public function test_no_last_crash_once_saved_again(): void {
		$this->record_crash_from_new_snippet();
		$this->age_recorded_crash();

		$this->assertNull( code_snippets()->ai_bridge->get_last_crash() );
	}

	/**
	 * When a saved fix does not work, the same error shows again, rather than being taken as a repeat of the old one.
	 *
	 * @return void
	 */
	public function test_last_crash_returns_when_error_recurs_after_save(): void {
		$snippet = save_snippet(
			new Snippet(
				[
					'name' => 'Scroll to top',
					'code' => 'echo 1;',
				]
			)
		);

		// The same error each time, as when the snippet fails in the same place again.
		$error = new RuntimeException( 'Something broke' );
		Crash_Recorder::record_error( $snippet->id, $error );

		// The error was recorded half an hour ago, inside the window where an identical error counts as a repeat.
		$crash = Crash_Recorder::get();
		$crash['time'] = gmdate( 'c', time() - 30 * MINUTE_IN_SECONDS );
		update_option( Crash_Recorder::OPTION, $crash, false );

		$snippet->code = 'echo 2;';
		save_snippet( $snippet );
		Crash_Recorder::record_error( $snippet->id, $error );

		$this->assertIsArray( code_snippets()->ai_bridge->get_last_crash() );
	}
}
