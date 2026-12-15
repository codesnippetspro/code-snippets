<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\Admin\Bootstrap_Admin;
use Code_Snippets\UnitTestCase;
use WP_Screen;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;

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
		parent::tear_down();
	}

	/**
	 * Administrators see the button; a filter can hide it.
	 *
	 * @return void
	 */
	public function test_shows_the_button_to_administrators(): void {
		wp_set_current_user( self::$admin_id );
		$this->assertTrue( code_snippets()->ai_bridge->is_visible() );

		add_filter( 'code_snippets/ai_bridge/show_button', '__return_false' );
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

		$bridge = code_snippets()->ai_bridge;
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
}
