<?php

namespace Code_Snippets;

use WP_UnitTestCase;

/**
 * Base test case for all Code Snippets tests.
 */
class UnitTestCase extends WP_UnitTestCase {

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( is_multisite() ) {
			$menu_items = get_site_option( 'menu_items', [] );
			$menu_items['snippets'] = 1;
			update_site_option( 'menu_items', $menu_items );
		}
	}

	/**
	 * Assert that kses removed a disallowed script element and kept the allowed markup before it.
	 *
	 * WordPress 7.2 moved wp_kses() to an HTML API parser that drops a disallowed script element together with its
	 * contents. Earlier versions strip only the tags and keep the script text. The plugin supports both, so either
	 * result is accepted, and the script tags themselves must be gone in both.
	 *
	 * @param string $allowed_markup Markup expected to survive sanitisation unchanged.
	 * @param string $script_text    Text that was inside the removed script element.
	 * @param string $actual         Sanitised output.
	 *
	 * @return void
	 */
	protected function assert_kses_removed_script( string $allowed_markup, string $script_text, string $actual ): void {
		$this->assertContains(
			$actual,
			[ $allowed_markup, $allowed_markup . $script_text ],
			'kses output must keep the allowed markup and drop the script element.'
		);
	}
}
