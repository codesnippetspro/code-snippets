<?php

namespace Code_Snippets\Snippets;

use Code_Snippets\Admin\Bootstrap_Admin;
use Code_Snippets\Admin\Menus\Manage\Manage_Menu;
use Code_Snippets\Core\Uninstaller;
use Code_Snippets\Core\Upgrader;
use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_REST_Request;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;
use function Code_Snippets\delete_snippet;
use function Code_Snippets\get_snippet_use_list;
use function Code_Snippets\get_snippets;
use function Code_Snippets\record_hidden_source_request;
use function Code_Snippets\save_snippet;
use function Code_Snippets\trash_snippet;
use const Code_Snippets\CONTENT_USE_OPTION;
use const Code_Snippets\HIDDEN_SOURCE_OPTION;
use const Code_Snippets\SNIPPET_USE_LIMIT;

/**
 * Tests for the list of snippets whose code pages tried to show while it was hidden, and the notices about it.
 *
 * @group snippet-settings
 */
class Hidden_Source_List_Test extends UnitTestCase {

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

		foreach ( [ HIDDEN_SOURCE_OPTION, CONTENT_USE_OPTION, Upgrader::SETTINGS_NOTICE_OPTION ] as $option ) {
			delete_option( $option );
			delete_site_option( $option );
		}
	}

	/**
	 * Save a snippet as an administrator.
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
						'name' => 'Fixture',
						'code' => 'echo 1;',
					],
					$fields
				)
			)
		);
	}

	/**
	 * Show a page with the source shortcode to a visitor.
	 *
	 * @param string $attributes Shortcode attributes.
	 *
	 * @return string Page output.
	 */
	private function render_as_visitor( string $attributes ): string {
		wp_set_current_user( 0 );

		return do_shortcode( "[code_snippet_source $attributes]" );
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
	 * A page showing hidden code adds the snippet to the list once; showing it again writes nothing.
	 *
	 * @return void
	 */
	public function test_hidden_code_is_listed_once(): void {
		$snippet = $this->create_snippet();
		$writes = 0;

		add_filter(
			'pre_update_option_' . HIDDEN_SOURCE_OPTION,
			static function ( $value ) use ( &$writes ) {
				++$writes;
				return $value;
			}
		);

		$this->assertSame( '', $this->render_as_visitor( "id=$snippet->id" ), 'Visitors still see nothing' );
		$this->assertSame(
			[
				'ids'   => [ $snippet->id ],
				'added' => 1,
			],
			get_option( HIDDEN_SOURCE_OPTION )
		);

		$this->render_as_visitor( "id=$snippet->id" );
		$this->assertSame( 1, $writes, 'Showing the page again writes nothing' );
	}

	/**
	 * Public, trashed and missing snippets are not listed.
	 *
	 * @return void
	 */
	public function test_only_hidden_snippets_that_exist_are_listed(): void {
		$public = $this->create_snippet( [ 'public_source' => true ] );
		$trashed = $this->create_snippet();
		trash_snippet( $trashed->id );

		$this->assertStringContainsString( 'echo 1;', $this->render_as_visitor( "id=$public->id" ) );
		$this->render_as_visitor( "id=$trashed->id" );
		$this->render_as_visitor( 'id=999999' );
		$this->render_as_visitor( 'id=0' );

		$this->assertFalse( get_option( HIDDEN_SOURCE_OPTION ) );
	}

	/**
	 * A snippet leaves the list when its code may be shown, or when it is deleted or trashed.
	 *
	 * @return void
	 */
	public function test_snippets_leave_the_list(): void {
		$made_public = $this->create_snippet();
		$deleted = $this->create_snippet();
		$trashed = $this->create_snippet();
		$kept = $this->create_snippet();

		foreach ( [ $made_public, $deleted, $trashed, $kept ] as $snippet ) {
			$this->render_as_visitor( "id=$snippet->id" );
		}

		wp_set_current_user( self::$admin_id );
		$made_public->public_source = true;
		save_snippet( $made_public );
		delete_snippet( $deleted->id );
		trash_snippet( $trashed->id );

		$this->assertSame(
			[
				'ids'   => [ $kept->id ],
				'added' => 4,
			],
			get_snippet_use_list( HIDDEN_SOURCE_OPTION, false )
		);
	}

	/**
	 * The list stops growing at its limit, and a damaged list is read back as valid IDs within the limit.
	 *
	 * @return void
	 */
	public function test_list_is_capped(): void {
		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => range( 100001, 100000 + SNIPPET_USE_LIMIT ),
				'added' => SNIPPET_USE_LIMIT,
			]
		);
		$snippet = $this->create_snippet();
		$this->render_as_visitor( "id=$snippet->id" );

		$this->assertNotContains( $snippet->id, get_option( HIDDEN_SOURCE_OPTION )['ids'] );

		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => array_merge( [ -1, 0, 'x', 5, 5 ], range( 6, 205 ) ),
				'added' => 'lots',
			]
		);
		$requests = get_snippet_use_list( HIDDEN_SOURCE_OPTION, false );

		$this->assertSame( range( 5, 4 + SNIPPET_USE_LIMIT ), $requests['ids'] );
		$this->assertSame( SNIPPET_USE_LIMIT, $requests['added'] );
	}

	/**
	 * Snippet managers see the listed snippets by name with links; nobody else does.
	 *
	 * @return void
	 */
	public function test_notice_names_the_listed_snippets_for_managers_only(): void {
		$ids = [];

		foreach ( [ 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven' ] as $name ) {
			$ids[ $name ] = $this->create_snippet( [ 'name' => "Hidden $name" ] )->id;
			$this->render_as_visitor( "id={$ids[ $name ]}" );
		}

		$notice = $this->render_notice( self::$admin_id );

		$this->assertStringContainsString( 'your pages tried to show the code of these snippets, and it is now hidden', $notice );
		$this->assertStringContainsString( "id={$ids['Five']}\">Hidden Five</a>", $notice );
		$this->assertStringNotContainsString( 'Hidden Six', $notice, 'Long lists are cut short' );
		$this->assertStringContainsString( '2 more', $notice );
		$this->assertStringNotContainsString( 'make', strtolower( wp_strip_all_tags( $notice ) ), 'No bulk action' );

		$this->assertSame( '', $this->render_notice( self::$editor_id ), 'Editor' );
		$this->assertSame( '', $this->render_notice( 0 ), 'Visitor' );
	}

	/**
	 * Hidden code brings the warning notice with the explanation and, below it, the danger notice naming the snippets.
	 * Each notice has its own dismissal, and only the danger notice comes back when another snippet joins its list.
	 *
	 * @return void
	 */
	public function test_hidden_code_shows_a_warning_and_a_danger_notice(): void {
		update_option(
			Upgrader::SETTINGS_NOTICE_OPTION,
			[
				'snippets'           => 1,
				'run_php'            => [],
				'process_shortcodes' => [],
				'unchanged'          => [],
			]
		);
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Nothing until a page uses a snippet' );

		$first = $this->create_snippet( [ 'name' => 'First hidden' ] );
		$this->render_as_visitor( "id=$first->id" );
		$notice = $this->render_notice( self::$admin_id );

		$warning = strpos( $notice, 'class="notice notice-warning ' );
		$danger = strpos( $notice, 'class="notice notice-error notice-alt ' );
		$this->assertIsInt( $warning );
		$this->assertIsInt( $danger );
		$this->assertLessThan( $danger, $warning, 'Danger notice below the warning notice' );
		$this->assertSame( 2, substr_count( $notice, 'class="notice ' ) );

		$warning_notice = substr( $notice, 0, $danger );
		$danger_notice = substr( $notice, $danger );
		$this->assertStringContainsString( '<p><strong>Important changes in Code Snippets: snippets shown with shortcodes or blocks</strong></p>', $warning_notice );
		$this->assertStringContainsString( 'is on.<br>It starts off for every snippet.<br>Turn it on for the ones you show with the source shortcode or block.', $warning_notice );
		$this->assertStringNotContainsString( 'are now set per content snippet', $notice, 'No content snippet shown' );
		$this->assertStringContainsString( '<strong>Code Snippets:</strong> your pages tried to show the code', $danger_notice );
		$this->assertStringContainsString( 'First hidden', $danger_notice );
		$this->assertStringContainsString( '.<br>Turn on &quot;Show this code publicly&quot; for the ones you want to show.', $danger_notice );

		$danger_key = 'hidden-source-' . get_current_blog_id() . '-1';
		$warning_key = 'content-use-' . get_current_blog_id() . '-0';
		$this->assertStringContainsString( "ignore_code_snippets_survey_message=$warning_key", $warning_notice );
		$this->assertStringContainsString( "ignore_code_snippets_survey_message=$danger_key", $danger_notice );

		add_user_meta( self::$admin_id, 'ignore_code_snippets_survey_message', $danger_key );
		$notice = $this->render_notice( self::$admin_id );
		$this->assertStringContainsString( 'It starts off for every snippet.', $notice, 'Warning notice stays' );
		$this->assertStringNotContainsString( 'notice-error', $notice, 'Danger notice dismissed' );

		add_user_meta( self::$admin_id, 'ignore_code_snippets_survey_message', $warning_key );
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Both dismissed' );

		$this->render_as_visitor( "id=$first->id" );
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Listed snippet shown again: still dismissed' );

		$second = $this->create_snippet( [ 'name' => 'Second hidden' ] );
		$this->render_as_visitor( "id=$second->id" );
		$notice = $this->render_notice( self::$admin_id );

		$this->assertStringNotContainsString( 'notice-warning', $notice, 'Warning notice stays dismissed' );
		$this->assertStringContainsString( 'notice-error', $notice, 'Danger notice comes back' );
		$this->assertStringContainsString( 'First hidden', $notice );
		$this->assertStringContainsString( 'Second hidden', $notice );
	}

	/**
	 * The danger notice's colours load through the admin screens' style hook on the Snippets, Dashboard and Plugins
	 * screens while it prints, and nowhere else.
	 *
	 * @return void
	 */
	public function test_danger_notice_style_loads_only_with_the_notice(): void {
		$handle = 'code-snippets-hidden-source-notice';

		// The admin screens' hooks are only added in the admin area.
		set_current_screen( 'dashboard' );
		$admin = $this->admin();
		$admin->menus['manage'] = new Manage_Menu();
		$manage_hook = $admin->menus['manage']->get_hooknames()[0];

		$printed_style = static function ( int $user_id, string $screen, string $hook ) use ( $handle ): string {
			wp_set_current_user( $user_id );
			set_current_screen( $screen );
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
			do_action( 'admin_enqueue_scripts', $hook );

			return wp_style_is( $handle, 'enqueued' ) ? (string) wp_styles()->print_inline_style( $handle, false ) : '';
		};

		$this->assertSame( '', $printed_style( self::$admin_id, 'dashboard', 'index.php' ), 'Nothing listed' );

		$snippet = $this->create_snippet();
		$this->render_as_visitor( "id=$snippet->id" );

		$screens = [
			$manage_hook => $manage_hook,
			'dashboard'  => 'index.php',
			'plugins'    => 'plugins.php',
		];

		foreach ( $screens as $screen => $hook ) {
			$style = $printed_style( self::$admin_id, $screen, $hook );
			$this->assertStringContainsString( '.code-snippets-hidden-source-notice p { color: #b32d2e; }', $style, $screen );
			$this->assertStringContainsString( 'div.notice.code-snippets-hidden-source-notice .code-snippets-hidden-source-list a { color: #b32d2e; font-weight: 600; }', $style, $screen );
		}

		$this->assertSame( '', $printed_style( self::$admin_id, 'edit-post', 'post.php' ), 'Other screens' );
		$this->assertSame( '', $printed_style( self::$editor_id, 'dashboard', 'index.php' ), 'Editor' );

		add_user_meta( self::$admin_id, 'ignore_code_snippets_survey_message', 'hidden-source-' . get_current_blog_id() . '-1' );
		$this->assertSame( '', $printed_style( self::$admin_id, 'dashboard', 'index.php' ), 'Dismissed' );
	}

	/**
	 * Network snippets are listed for the network; an administrator of a single site never sees them.
	 *
	 * @return void
	 */
	public function test_network_list_is_kept_from_site_administrators(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		$network = $this->create_snippet(
			[
				'name'    => 'Network hidden',
				'network' => true,
			]
		);
		$this->render_as_visitor( "id=$network->id network=true" );

		$this->assertSame( [ $network->id ], get_snippet_use_list( HIDDEN_SOURCE_OPTION, true )['ids'] );
		$this->assertSame( [], get_snippet_use_list( HIDDEN_SOURCE_OPTION, false )['ids'] );

		$site_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->assertStringNotContainsString( 'Network hidden', $this->render_notice( $site_admin ) );
		$this->assertStringNotContainsString( 'Network hidden', $this->render_notice( $site_admin, 'dashboard-network' ) );

		$notice = $this->render_notice( self::$admin_id, 'dashboard-network' );
		$this->assertStringContainsString( 'Network hidden', $notice );
		$this->assertStringContainsString( 'hidden-source-network-' . get_current_network_id() . '-1', $notice );

		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => [ $network->id ],
				'added' => 1,
			]
		);
		wp_set_current_user( self::$admin_id );
		trash_snippet( $network->id, true );

		$this->assertSame( [], get_snippet_use_list( HIDDEN_SOURCE_OPTION, true )['ids'], 'Network list cleared' );
		$this->assertSame( [ $network->id ], get_snippet_use_list( HIDDEN_SOURCE_OPTION, false )['ids'], 'Site list with the same ID untouched' );
	}

	/**
	 * The list is not available through the REST API, and complete uninstall removes it.
	 *
	 * @return void
	 */
	public function test_list_stays_private_and_is_removed_on_uninstall(): void {
		$snippet = $this->create_snippet();
		$this->render_as_visitor( "id=$snippet->id" );
		update_site_option( HIDDEN_SOURCE_OPTION, get_option( HIDDEN_SOURCE_OPTION ) );

		wp_set_current_user( self::$admin_id );
		$settings = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();
		$this->assertArrayNotHasKey( HIDDEN_SOURCE_OPTION, (array) $settings );

		$uninstall = [ 'general' => [ 'complete_uninstall' => true ] ];
		update_option( 'code_snippets_settings', $uninstall );
		update_site_option( 'code_snippets_settings', $uninstall );
		( new Uninstaller() )->uninstall_plugin();

		$this->assertFalse( get_option( HIDDEN_SOURCE_OPTION ) );
		$this->assertFalse( get_site_option( HIDDEN_SOURCE_OPTION ) );
	}

	/**
	 * The list takes only snippets whose code is hidden and that still have a row in the snippets table.
	 *
	 * @return void
	 */
	public function test_recorder_checks_the_snippet_it_is_given(): void {
		$public = $this->create_snippet( [ 'public_source' => true ] );
		record_hidden_source_request( $public );
		$this->assertFalse( get_option( HIDDEN_SOURCE_OPTION ), 'Public' );

		$gone = $this->create_snippet();
		get_snippets();

		global $wpdb;
		$wpdb->delete( code_snippets()->db->get_table_name( false ), [ 'id' => $gone->id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Removes the row behind the plugin's back, as a restored table can.
		record_hidden_source_request( $gone );
		$this->assertFalse( get_option( HIDDEN_SOURCE_OPTION ), 'No database row, even with the snippet still cached' );

		$hidden = $this->create_snippet();
		record_hidden_source_request( $hidden );
		$this->assertSame( [ $hidden->id ], get_snippet_use_list( HIDDEN_SOURCE_OPTION, false )['ids'] );
	}

	/**
	 * The notice names only listed snippets that still exist with their code hidden, and escapes their names.
	 *
	 * @return void
	 */
	public function test_notice_names_only_snippets_still_hidden(): void {
		$public = $this->create_snippet(
			[
				'name'          => 'Made public',
				'public_source' => true,
			]
		);
		$trashed = $this->create_snippet( [ 'name' => 'Trashed one' ] );
		$hidden = $this->create_snippet( [ 'name' => '<b>Bold</b> & "quoted"' ] );

		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => [ 999999 ],
				'added' => 1,
			]
		);
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Only a missing snippet listed' );

		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => [ $public->id ],
				'added' => 2,
			]
		);
		$this->assertSame( '', $this->render_notice( self::$admin_id ), 'Only a public snippet listed' );

		// Kept in the list as if housekeeping had been missed.
		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => [ 999999, $public->id, $trashed->id, $hidden->id ],
				'added' => 4,
			]
		);
		global $wpdb;
		$wpdb->update( code_snippets()->db->get_table_name( false ), [ 'active' => -1 ], [ 'id' => $trashed->id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Trashes without the housekeeping.
		\Code_Snippets\clean_snippets_cache( code_snippets()->db->get_table_name( false ) );

		$notice = $this->render_notice( self::$admin_id );

		$this->assertStringContainsString( '&lt;b&gt;Bold&lt;/b&gt; &amp; &quot;quoted&quot;', $notice );
		$this->assertStringNotContainsString( '<b>Bold</b>', $notice );
		$this->assertStringNotContainsString( 'Made public', $notice );
		$this->assertStringNotContainsString( 'Trashed one', $notice );
		$this->assertStringNotContainsString( 'id=0', $notice );
		$this->assertStringNotContainsString( 'more', $notice );
	}

	/**
	 * Damaged stored values are read as empty instead of breaking the admin screens.
	 *
	 * @return void
	 */
	public function test_damaged_stored_values_are_ignored(): void {
		update_option( HIDDEN_SOURCE_OPTION, (object) [ 'ids' => [ 1 ] ] );
		$this->assertSame( [], get_snippet_use_list( HIDDEN_SOURCE_OPTION, false )['ids'], 'Object' );

		update_option(
			HIDDEN_SOURCE_OPTION,
			[
				'ids'   => '1',
				'added' => 1,
			]
		);
		$this->assertSame( [], get_snippet_use_list( HIDDEN_SOURCE_OPTION, false )['ids'], 'IDs not a list' );
	}
}
