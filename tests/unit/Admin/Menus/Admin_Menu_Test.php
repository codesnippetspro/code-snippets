<?php

namespace Code_Snippets\Admin\Menus;

use Code_Snippets\Admin\Menus\Stats\Stats_Menu;
use Code_Snippets\AdminUnitTestCase;
use Code_Snippets\Client\Welcome_Client;

/**
 * Native Screen Options for section visibility.
 */
class Admin_Menu_Test extends AdminUnitTestCase {

	/**
	 * Each menu registers only its own sections, including categories from older releases.
	 *
	 * @return void
	 */
	public function test_section_columns(): void {
		$client = $this->createMock( Welcome_Client::class );
		$client->method( 'get_changelog' )->willReturn(
			[
				[ 'entries' => [ 'Fixed' => [ 'core' => [ 'Fix' ] ] ] ],
				[
					'entries' => [
						'Added' => [ 'core' => [ 'Feature' ] ],
						'Other' => [ 'core' => [] ],
					],
				],
			]
		);

		$menus = [
			'stats'     => [ new Stats_Menu(), [ 'total', 'type', 'activation', 'conditions', 'location', 'tags' ] ],
			'welcome'   => [ new Welcome_Menu( $client ), [ 'updates', 'articles', 'deals' ] ],
			'changelog' => [ new Changelog_Menu( $client ), [ 'Added', 'Fixed' ] ],
		];

		$previous = get_current_screen();
		try {
			foreach ( $menus as $name => [ $menu, $expected ] ) {
				set_current_screen( "snippets_page_code-snippets-$name" );
				$menu->load();
				$screen = get_current_screen();
				$this->assertSame( $expected, array_keys( apply_filters( "manage_{$screen->id}_columns", [] ) ) );
			}
		} finally {
			set_current_screen( $previous );
		}
	}
}
