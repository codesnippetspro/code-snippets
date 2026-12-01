<?php

namespace Code_Snippets\Snippets;

use Code_Snippets\Admin\Bootstrap_Admin;
use Code_Snippets\Core\Uninstaller;
use Code_Snippets\Core\Upgrader;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;
use function Code_Snippets\delete_snippet;
use function Code_Snippets\get_snippet;
use function Code_Snippets\get_snippet_use_list;
use function Code_Snippets\get_snippets;
use function Code_Snippets\record_content_use;
use function Code_Snippets\save_snippet;
use function Code_Snippets\trash_snippet;
use const Code_Snippets\CONTENT_USE_OPTION;
use const Code_Snippets\HIDDEN_SOURCE_OPTION;

/**
 * Tests for the list of content snippets named by the update notice that pages have shown, and the warning notice that
 * explains their settings.
 *
 * @group snippet-settings
 */
class Content_Use_List_Test extends UnitTestCase {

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
	 * Start every test without lists and without an update notice.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		foreach ( [ CONTENT_USE_OPTION, HIDDEN_SOURCE_OPTION, Upgrader::SETTINGS_NOTICE_OPTION ] as $option ) {
			delete_option( $option );
			delete_site_option( $option );
		}
	}

	/**
	 * Save an active content snippet as an administrator.
	 *
	 * @param array<string, mixed> $fields Snippet fields.
	 *
	 * @return Snippet
	 */
	private function create_snippet( array $fields = [] ): Snippet {
		wp_set_current_user( self::$admin_id );

		return save_snippet(
			new Snippet(
				array_merge(
					[
						'name'   => 'Fixture',
						'code'   => '<p>Hello</p>',
						'scope'  => 'content',
						'active' => true,
					],
					$fields
				)
			)
		);
	}

	/**
	 * Name snippets in the update notice, as the update does for the content snippets it set up.
	 *
	 * @param array<string, int[]> $lists   Snippet IDs by list.
	 * @param bool                 $network Whether to write the network-wide notice.
	 *
	 * @return void
	 */
	private function name_in_update( array $lists, bool $network = false ): void {
		$changes = array_merge(
			[
				'snippets'           => 1,
				'run_php'            => [],
				'process_shortcodes' => [],
				'unchanged'          => [],
			],
			$lists
		);

		if ( $network ) {
			update_site_option( Upgrader::SETTINGS_NOTICE_OPTION, $changes );
		} else {
			update_option( Upgrader::SETTINGS_NOTICE_OPTION, $changes );
		}
	}

	/**
	 * Show a page with the content shortcode to a visitor.
	 *
	 * @param string $attributes Shortcode attributes.
	 *
	 * @return string Page output.
	 */
	private function render_as_visitor( string $attributes ): string {
		wp_set_current_user( 0 );

		return do_shortcode( "[code_snippet $attributes]" );
	}

	/**
	 * Build the admin screens' notices with the plugin's own controllers, as the plugin does.
	 *
	 * @return Bootstrap_Admin
	 */
	private function admin(): Bootstrap_Admin {
		$controllers = property_exists( code_snippets(), 'cloud_auth' ) ? [ code_snippets()->cloud_auth ] : [];

		return new Bootstrap_Admin( ...$controllers );
	}

	/**
	 * Print the update notices on the Dashboard as the given user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $screen  Admin screen to print them on.
	 *
	 * @return string Notice markup.
	 */
	private function render_notice( int $user_id, string $screen = 'dashboard' ): string {
		wp_set_current_user( $user_id );
		set_current_screen( $screen );

		ob_start();
		$this->admin()->print_snippet_settings_notice_elsewhere();

		return (string) ob_get_clean();
	}

	/**
	 * A page showing a snippet the update named adds it to the list once; showing it again writes nothing.
	 *
	 * @return void
	 */
	public function test_named_snippet_is_listed_once(): void {
		$snippet = $this->create_snippet();
		$this->name_in_update( [ 'run_php' => [ $snippet->id ] ] );
		$writes = 0;

		add_filter(
			'pre_update_option_' . CONTENT_USE_OPTION,
			static function ( $value ) use ( &$writes ) {
				++$writes;
				return $value;
			}
		);

		$this->assertStringContainsString( 'Hello', $this->render_as_visitor( "id=$snippet->id" ), 'Visitors still see the content' );
		$this->assertSame(
			[
				'ids'   => [ $snippet->id ],
				'added' => 1,
			],
			get_option( CONTENT_USE_OPTION )
		);

		$this->render_as_visitor( "id=$snippet->id" );
		$this->assertSame( 1, $writes, 'Showing the page again writes nothing' );
	}

	/**
	 * Only active, existing snippets the update named are listed.
	 *
	 * @return void
	 */
	public function test_only_named_snippets_that_show_are_listed(): void {
		$named_later = $this->create_snippet();
		$this->render_as_visitor( "id=$named_later->id" );
		$this->assertFalse( get_option( CONTENT_USE_OPTION ), 'No update notice' );

		$inactive = $this->create_snippet( [ 'active' => false ] );
		$trashed = $this->create_snippet();
		trash_snippet( $trashed->id );
		$not_named = $this->create_snippet();
		$this->name_in_update(
			[
				'run_php'   => [ $inactive->id, $trashed->id ],
				'unchanged' => [ 999999 ],
			]
		);

		foreach ( [ $inactive->id, $trashed->id, $not_named->id, 999999, 0 ] as $id ) {
			$this->render_as_visitor( "id=$id" );
		}

		$this->assertFalse( get_option( CONTENT_USE_OPTION ) );
	}

	/**
	 * A snippet leaves the list when its settings are saved, or when it is deleted or trashed; once saved, the update
	 * notice no longer names it, so showing it again does not list it again.
	 *
	 * @return void
	 */
	public function test_snippets_leave_the_list(): void {
		$saved = $this->create_snippet();
		$deleted = $this->create_snippet();
		$trashed = $this->create_snippet();
		$kept = $this->create_snippet();
		$this->name_in_update(
			[
				'run_php'   => [ $saved->id, $deleted->id ],
				'unchanged' => [ $trashed->id, $kept->id ],
			]
		);

		foreach ( [ $saved, $deleted, $trashed, $kept ] as $snippet ) {
			$this->render_as_visitor( "id=$snippet->id" );
		}

		wp_set_current_user( self::$admin_id );
		save_snippet( $saved );
		delete_snippet( $deleted->id );
		trash_snippet( $trashed->id );

		$this->assertSame(
			[
				'ids'   => [ $kept->id ],
				'added' => 4,
			],
			get_snippet_use_list( CONTENT_USE_OPTION, false )
		);
		$this->assertSame( [], get_option( Upgrader::SETTINGS_NOTICE_OPTION )['run_php'], 'Saved and deleted snippets are no longer named' );

		$this->render_as_visitor( "id=$saved->id" );
		$this->assertSame( [ $kept->id ], get_snippet_use_list( CONTENT_USE_OPTION, false )['ids'], 'A saved snippet is not listed again' );

		$writes = 0;
		add_filter(
			'pre_update_option_' . Upgrader::SETTINGS_NOTICE_OPTION,
			static function ( $value ) use ( &$writes ) {
				++$writes;
				return $value;
			}
		);
		wp_set_current_user( self::$admin_id );
		save_snippet( $this->create_snippet() );
		$this->assertSame( 0, $writes, 'Saving a snippet the update did not name leaves the update notice as it is' );
	}

	/**
	 * The warning notice names only the content snippets pages showed, grouped as the update set them, for snippet
	 * managers only.
	 *
	 * @return void
	 */
	public function test_warning_notice_names_only_snippets_pages_showed(): void {
		$php_ids = [];

		foreach ( [ 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven' ] as $name ) {
			$php_ids[] = $this->create_snippet( [ 'name' => "PHP $name" ] )->id;
		}

		$gallery = $this->create_snippet( [ 'name' => 'Gallery content' ] );
		$plain = $this->create_snippet( [ 'name' => 'Plain content' ] );
		$not_shown = $this->create_snippet( [ 'name' => 'Not shown' ] );
		$this->name_in_update(
			[
				'run_php'            => array_merge( $php_ids, [ $not_shown->id ] ),
				'process_shortcodes' => [ $gallery->id ],
				'unchanged'          => [ $plain->id ],
			]
		);

		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Nothing until a page shows one of them' );

		foreach ( array_merge( $php_ids, [ $gallery->id, $plain->id ] ) as $id ) {
			$this->render_as_visitor( "id=$id" );
		}

		$notice = $this->render_notice( self::$admin_id );

		$this->assertSame( 1, substr_count( $notice, 'class="notice notice-warning ' ) );
		$this->assertStringNotContainsString( 'notice-error', $notice, 'No hidden code' );
		$this->assertStringNotContainsString( 'It starts off for every snippet.', $notice, 'No hidden code' );
		$this->assertStringContainsString( '<p><strong>Important changes in Code Snippets: snippets shown with shortcodes or blocks</strong></p>', $notice );
		$this->assertStringContainsString( 'are now set per content snippet.<br>Your pages use these content snippets, and we set them from each snippet&#039;s code:', $notice );
		$this->assertStringContainsString( 'PHP Five', $notice );
		$this->assertStringNotContainsString( 'PHP Six', $notice, 'Long lists are cut short' );
		$this->assertStringContainsString( '2 more', $notice );
		$this->assertStringContainsString( 'Gallery content', $notice );
		$this->assertStringContainsString( 'Both left off', $notice );
		$this->assertStringContainsString( 'Plain content', $notice );
		$this->assertStringNotContainsString( 'Not shown', $notice );
		$this->assertStringContainsString( 'type=html', $notice );

		$this->assertSame( '', $this->render_notice( self::$editor_id ), 'Editor' );
		$this->assertSame( '', $this->render_notice( 0 ), 'Visitor' );
	}

	/**
	 * After a dismissal, the warning notice comes back only when a page shows another snippet the update named.
	 *
	 * @return void
	 */
	public function test_warning_notice_comes_back_only_when_its_list_grows(): void {
		$first = $this->create_snippet( [ 'name' => 'First shown' ] );
		$second = $this->create_snippet( [ 'name' => 'Second shown' ] );
		$this->name_in_update( [ 'run_php' => [ $first->id, $second->id ] ] );

		$this->render_as_visitor( "id=$first->id" );
		$key = 'content-use-' . get_current_blog_id() . '-1';
		$this->assertStringContainsString( "ignore_code_snippets_survey_message=$key", $this->render_notice( self::$admin_id ) );

		add_user_meta( self::$admin_id, 'ignore_code_snippets_survey_message', $key );
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Dismissed' );

		$this->render_as_visitor( "id=$first->id" );
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Same snippet shown again: still dismissed' );

		$this->render_as_visitor( "id=$second->id" );
		$notice = $this->render_notice( self::$admin_id );

		$this->assertStringContainsString( 'First shown', $notice );
		$this->assertStringContainsString( 'Second shown', $notice );
	}

	/**
	 * With both kinds of use, the warning notice holds the hidden-code lead and then the settings part, and the danger
	 * notice follows it.
	 *
	 * @return void
	 */
	public function test_warning_notice_explains_both_changes_above_the_danger_notice(): void {
		$content = $this->create_snippet( [ 'name' => 'Shown content' ] );
		$this->name_in_update( [ 'run_php' => [ $content->id ] ] );
		$this->render_as_visitor( "id=$content->id" );

		$hidden = $this->create_snippet(
			[
				'name'   => 'Hidden source',
				'scope'  => 'global',
				'code'   => 'echo 1;',
				'active' => false,
			]
		);
		wp_set_current_user( 0 );
		do_shortcode( "[code_snippet_source id=$hidden->id]" );

		$notice = $this->render_notice( self::$admin_id );
		$lead = strpos( $notice, 'It starts off for every snippet.' );
		$settings = strpos( $notice, 'are now set per content snippet' );
		$danger = strpos( $notice, 'class="notice notice-error notice-alt ' );

		$this->assertIsInt( $lead );
		$this->assertIsInt( $settings );
		$this->assertIsInt( $danger );
		$this->assertLessThan( $settings, $lead );
		$this->assertLessThan( $danger, $settings );
		$this->assertSame( 1, substr_count( $notice, 'notice-warning' ) );
	}

	/**
	 * Network content snippets are listed for the network; an administrator of a single site never sees them.
	 *
	 * @return void
	 */
	public function test_network_list_is_kept_from_site_administrators(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$network = $this->create_snippet(
			[
				'name'    => 'Network content',
				'network' => true,
			]
		);
		$this->name_in_update( [ 'run_php' => [ $network->id ] ], true );
		$this->render_as_visitor( "id=$network->id network=true" );

		$this->assertSame( [ $network->id ], get_snippet_use_list( CONTENT_USE_OPTION, true )['ids'] );
		$this->assertSame( [], get_snippet_use_list( CONTENT_USE_OPTION, false )['ids'] );

		$site_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->assertStringNotContainsString( 'Network content', $this->render_notice( $site_admin ) );
		$this->assertStringNotContainsString( 'Network content', $this->render_notice( $site_admin, 'dashboard-network' ) );

		$notice = $this->render_notice( self::$admin_id, 'dashboard-network' );
		$this->assertStringContainsString( 'Network content', $notice );
		$this->assertStringContainsString( 'content-use-network-' . get_current_network_id() . '-1', $notice );

		update_option(
			CONTENT_USE_OPTION,
			[
				'ids'   => [ $network->id ],
				'added' => 1,
			]
		);
		wp_set_current_user( self::$admin_id );
		trash_snippet( $network->id, true );

		$this->assertSame( [], get_snippet_use_list( CONTENT_USE_OPTION, true )['ids'], 'Network list cleared' );
		$this->assertSame( [ $network->id ], get_snippet_use_list( CONTENT_USE_OPTION, false )['ids'], 'Site list with the same ID untouched' );
	}

	/**
	 * The list is not available through the REST API, and complete uninstall removes it.
	 *
	 * @return void
	 */
	public function test_list_stays_private_and_is_removed_on_uninstall(): void {
		$snippet = $this->create_snippet();
		$this->name_in_update( [ 'run_php' => [ $snippet->id ] ] );
		$this->render_as_visitor( "id=$snippet->id" );
		update_site_option( CONTENT_USE_OPTION, get_option( CONTENT_USE_OPTION ) );

		wp_set_current_user( self::$admin_id );
		$settings = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();
		$this->assertArrayNotHasKey( CONTENT_USE_OPTION, (array) $settings );

		$uninstall = [ 'general' => [ 'complete_uninstall' => true ] ];
		update_option( 'code_snippets_settings', $uninstall );
		update_site_option( 'code_snippets_settings', $uninstall );
		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_option( CONTENT_USE_OPTION ) );
		$this->assertFalse( get_site_option( CONTENT_USE_OPTION ) );
	}

	/**
	 * The list takes only content snippets that are not trashed and still have a row in the snippets table.
	 *
	 * @return void
	 */
	public function test_recorder_checks_the_snippet_it_is_given(): void {
		$not_content = $this->create_snippet(
			[
				'scope'  => 'global',
				'code'   => 'echo 1;',
				'active' => false,
			]
		);
		$trashed = $this->create_snippet();
		$gone = $this->create_snippet();
		$kept = $this->create_snippet();
		$this->name_in_update( [ 'run_php' => [ $not_content->id, $trashed->id, $gone->id, $kept->id ] ] );

		record_content_use( $not_content );
		$this->assertFalse( get_option( CONTENT_USE_OPTION ), 'Not a content snippet' );

		trash_snippet( $trashed->id );
		record_content_use( get_snippet( $trashed->id ) );
		$this->assertFalse( get_option( CONTENT_USE_OPTION ), 'Trashed' );

		get_snippets();

		global $wpdb;
		$wpdb->delete( code_snippets()->db->get_table_name( false ), [ 'id' => $gone->id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Removes the row behind the plugin's back, as a restored table can.
		record_content_use( $gone );
		$this->assertFalse( get_option( CONTENT_USE_OPTION ), 'No database row, even with the snippet still cached' );

		record_content_use( $kept );
		$this->assertSame( [ $kept->id ], get_snippet_use_list( CONTENT_USE_OPTION, false )['ids'] );
	}

	/**
	 * Damaged stored values are read as empty instead of breaking pages or the admin screens.
	 *
	 * @return void
	 */
	public function test_damaged_stored_values_are_ignored(): void {
		$snippet = $this->create_snippet( [ 'name' => 'Listed content' ] );
		update_option(
			CONTENT_USE_OPTION,
			[
				'ids'   => [ $snippet->id ],
				'added' => 1,
			]
		);

		update_option( Upgrader::SETTINGS_NOTICE_OPTION, 'yes' );
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Update notice value not a list' );
		$this->assertStringContainsString( 'Hello', $this->render_as_visitor( "id=$snippet->id" ) );

		update_option(
			Upgrader::SETTINGS_NOTICE_OPTION,
			[
				'run_php'   => 'x',
				'unchanged' => [ $snippet->id ],
			]
		);
		$notice = $this->render_notice( self::$admin_id );
		$this->assertStringContainsString( 'Both left off', $notice );
		$this->assertStringNotContainsString( 'Evaluate PHP code&quot; turned on', $notice );

		update_option( CONTENT_USE_OPTION, (object) [ 'ids' => [ $snippet->id ] ] );
		$this->assertSame( [], get_snippet_use_list( CONTENT_USE_OPTION, false )['ids'] );
	}

	/**
	 * A damaged update notice value neither breaks a page showing a content snippet nor saving a snippet; the valid
	 * lists in it still work, and the damaged parts are left as they are.
	 *
	 * @return void
	 */
	public function test_damaged_update_notice_breaks_neither_pages_nor_saving(): void {
		$listed = $this->create_snippet( [ 'name' => 'Still named' ] );
		$saved = $this->create_snippet( [ 'name' => 'Saved later' ] );
		update_option(
			Upgrader::SETTINGS_NOTICE_OPTION,
			[
				'run_php'   => 'x',
				'unchanged' => [ $listed->id, $saved->id ],
			]
		);

		$this->assertStringContainsString( 'Hello', $this->render_as_visitor( "id=$listed->id" ) );
		$this->assertSame( [ $listed->id ], get_snippet_use_list( CONTENT_USE_OPTION, false )['ids'], 'The valid list is still read' );

		wp_set_current_user( self::$admin_id );
		save_snippet( $saved );
		$this->assertSame(
			[
				'run_php'   => 'x',
				'unchanged' => [ $listed->id ],
			],
			get_option( Upgrader::SETTINGS_NOTICE_OPTION ),
			'The saved snippet leaves the valid list; the damaged one is left as it is'
		);

		$damaged = (object) [ 'unchanged' => [ $listed->id ] ];
		update_option( Upgrader::SETTINGS_NOTICE_OPTION, $damaged );
		wp_set_current_user( self::$admin_id );
		save_snippet( $listed );
		$this->assertEquals( $damaged, get_option( Upgrader::SETTINGS_NOTICE_OPTION ), 'An object value is left as it is' );
		$this->assertStringContainsString( 'Hello', $this->render_as_visitor( "id=$listed->id" ) );
	}

	/**
	 * Saving or trashing a network snippet changes only the network lists, also when the site lists hold the same ID
	 * for another snippet.
	 *
	 * @return void
	 */
	public function test_network_changes_touch_only_the_network_lists(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$saved = $this->create_snippet(
			[
				'name'    => 'Network saved',
				'network' => true,
			]
		);
		$trashed = $this->create_snippet(
			[
				'name'    => 'Network trashed',
				'network' => true,
			]
		);
		$this->name_in_update( [ 'run_php' => [ $saved->id, $trashed->id ] ], true );
		$this->name_in_update( [ 'run_php' => [ $saved->id, $trashed->id, 999002 ] ] );

		$network_list = [
			'ids'   => [ $saved->id, 999001, $trashed->id ],
			'added' => 3,
		];
		$site_list = [
			'ids'   => [ 999002, $saved->id, $trashed->id ],
			'added' => 3,
		];

		foreach ( [ CONTENT_USE_OPTION, HIDDEN_SOURCE_OPTION ] as $option ) {
			update_site_option( $option, $network_list );
			update_option( $option, $site_list );
		}

		wp_set_current_user( self::$admin_id );
		save_snippet( $saved );
		trash_snippet( $trashed->id, true );

		$this->assertSame(
			[
				'ids'   => [ 999001 ],
				'added' => 3,
			],
			get_site_option( CONTENT_USE_OPTION ),
			'Network content list'
		);
		$this->assertSame(
			[
				'ids'   => [ $saved->id, 999001 ],
				'added' => 3,
			],
			get_site_option( HIDDEN_SOURCE_OPTION ),
			'Network hidden list: the trashed snippet leaves it; a save keeps a hidden snippet listed'
		);
		$this->assertSame( $site_list, get_option( CONTENT_USE_OPTION ), 'Site content list untouched' );
		$this->assertSame( $site_list, get_option( HIDDEN_SOURCE_OPTION ), 'Site hidden list untouched' );
		$this->assertSame( [ $trashed->id ], get_site_option( Upgrader::SETTINGS_NOTICE_OPTION )['run_php'], 'Network update notice no longer names the saved snippet' );
		$this->assertSame( [ $saved->id, $trashed->id, 999002 ], get_option( Upgrader::SETTINGS_NOTICE_OPTION )['run_php'], 'Site update notice untouched' );

		$this->render_as_visitor( "id=$saved->id network=true" );
		$this->assertSame( [ 999001 ], get_snippet_use_list( CONTENT_USE_OPTION, true )['ids'], 'The saved network snippet is not listed again' );
	}

	/**
	 * The settings part leaves out snippets that no longer exist.
	 *
	 * @return void
	 */
	public function test_update_lists_leave_out_missing_snippets(): void {
		$snippet = $this->create_snippet( [ 'name' => 'Still here' ] );
		$this->name_in_update( [ 'run_php' => [ 999999, $snippet->id ] ] );
		update_option(
			CONTENT_USE_OPTION,
			[
				'ids'   => [ 999999 ],
				'added' => 1,
			]
		);

		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Only a missing snippet listed' );

		update_option(
			CONTENT_USE_OPTION,
			[
				'ids'   => [ 999999, $snippet->id ],
				'added' => 2,
			]
		);
		$notice = $this->render_notice( self::$admin_id );

		$this->assertStringContainsString( 'Still here', $notice );
		$this->assertStringNotContainsString( 'Snippet #0', $notice );
		$this->assertStringNotContainsString( 'id=0', $notice );
	}
}
