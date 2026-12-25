<?php

namespace Code_Snippets\Integration;

use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use ReflectionMethod;
use WP_UnitTest_Factory;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;
use function Code_Snippets\save_snippet;
use function Code_Snippets\trash_snippet;
use function Code_Snippets\update_snippet_fields;

/**
 * Tests for the snippet shortcodes: the snippet's own settings decide what they show.
 *
 * @group shortcodes
 */
class Shortcodes_Test extends UnitTestCase {

	/**
	 * Marker string stored in the fixture snippet code.
	 */
	private const MARKER = 'MARKER-4f1c';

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
	 * Contributor user ID.
	 *
	 * @var int
	 */
	protected static int $contributor_id;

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
		self::$contributor_id = $factory->user->create( [ 'role' => 'contributor' ] );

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
		add_shortcode( 'cs_test_tag', [ $this, 'render_test_tag' ] );
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_shortcode( 'cs_test_tag' );
		unset( $GLOBALS['post'] );
		parent::tear_down();
	}

	/**
	 * Output of the test shortcode.
	 *
	 * @return string
	 */
	public function render_test_tag(): string {
		return 'TAGGED';
	}

	/**
	 * Save a snippet.
	 *
	 * @param array<string, mixed> $fields Snippet fields to set.
	 *
	 * @return Snippet Saved snippet.
	 */
	private function create_snippet( array $fields = [] ): Snippet {
		return save_snippet(
			new Snippet(
				array_merge(
					[
						'name'   => 'Fixture snippet',
						'code'   => '// ' . self::MARKER,
						'scope'  => 'global',
						'active' => false,
					],
					$fields
				)
			)
		);
	}

	/**
	 * Render shortcode text as the given viewer, inside a post written by the given author.
	 *
	 * @param string $content   Shortcode text.
	 * @param int    $viewer_id Viewing user ID, 0 for a visitor.
	 * @param int    $author_id Post author ID.
	 *
	 * @return string Rendered content.
	 */
	private function render( string $content, int $viewer_id = 0, int $author_id = 0 ): string {
		$post_id = self::factory()->post->create(
			[
				'post_author'  => $author_id ? $author_id : self::$admin_id,
				'post_content' => $content,
			]
		);

		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_set_current_user( $viewer_id );

		return do_shortcode( $content );
	}

	/**
	 * The source shortcode shows code only when the snippet allows it, whoever wrote the post.
	 *
	 * @return void
	 */
	public function test_source_shows_only_when_the_snippet_allows_it(): void {
		$hidden = $this->create_snippet();
		$shown = $this->create_snippet( [ 'public_source' => true ] );

		$this->assertSame( '', $this->render( "[code_snippet_source id=$hidden->id]", 0, self::$admin_id ), 'Admin post, setting off' );
		$this->assertStringContainsString( self::MARKER, $this->render( "[code_snippet_source id=$shown->id]", 0, self::$contributor_id ), 'Contributor post, setting on' );

		unset( $GLOBALS['post'] );
		$this->assertStringContainsString( self::MARKER, do_shortcode( "[code_snippet_source id=$shown->id]" ), 'Outside a post, setting on' );
	}

	/**
	 * Hidden code is replaced by a note for snippet managers only.
	 *
	 * @return void
	 */
	public function test_hidden_source_note_is_only_for_snippet_managers(): void {
		$snippet = $this->create_snippet();
		$text = "[code_snippet_source id=$snippet->id]";

		$note = $this->render( $text, self::$admin_id );

		$this->assertStringContainsString( 'Show this code publicly', $note );
		$this->assertStringContainsString( 'id=' . $snippet->id, $note );
		$this->assertStringNotContainsString( self::MARKER, $note );
		$this->assertSame( '', $this->render( $text, self::$editor_id ), 'Editor' );
		$this->assertSame( '', $this->render( $text ), 'Visitor' );
	}

	/**
	 * The content shortcode never shows the code of a snippet of another type.
	 *
	 * @return void
	 */
	public function test_content_shortcode_does_not_show_other_snippet_types(): void {
		$snippet = $this->create_snippet( [ 'public_source' => true ] );
		$text = "[code_snippet id=$snippet->id]";

		$this->assertSame( '', $this->render( $text, 0, self::$admin_id ), 'Visitor' );
		$this->assertSame( '', $this->render( $text, self::$editor_id, self::$admin_id ), 'Editor' );

		$note = $this->render( $text, self::$admin_id );
		$this->assertStringContainsString( 'is not a content snippet', $note );
		$this->assertStringNotContainsString( self::MARKER, $note );
	}

	/**
	 * PHP in a content snippet is left out unless the snippet runs it, whatever the shortcode asks.
	 *
	 * @return void
	 */
	public function test_php_is_left_out_unless_the_snippet_runs_it(): void {
		$code = "<p>Before</p><?php echo 'RAN'; ?><p>After</p><?php /* SECRET-KEY */ ?>";
		$off = $this->create_snippet(
			[
				'code'   => $code,
				'scope'  => 'content',
				'active' => true,
			]
		);
		$on = $this->create_snippet(
			[
				'code'    => $code,
				'scope'   => 'content',
				'active'  => true,
				'run_php' => true,
			]
		);

		foreach ( [ "[code_snippet id=$off->id]", "[code_snippet id=$off->id php=true]", "[code_snippet id=$off->id php]" ] as $text ) {
			$output = $this->render( $text );

			$this->assertStringContainsString( '<p>Before</p>', $output, $text );
			$this->assertStringContainsString( '<p>After</p>', $output, $text );
			$this->assertStringNotContainsString( 'RAN', $output, $text );
			$this->assertStringNotContainsString( 'SECRET-KEY', $output, $text );
			$this->assertStringNotContainsString( '<?php', $output, $text );
		}

		$this->assertStringContainsString( 'RAN', $this->render( "[code_snippet id=$on->id]" ) );
	}

	/**
	 * Shortcodes in a content snippet are processed only when the snippet allows it.
	 *
	 * @return void
	 */
	public function test_shortcodes_in_the_output_follow_the_snippet(): void {
		$off = $this->create_snippet(
			[
				'code'   => '<p>[cs_test_tag]</p>',
				'scope'  => 'content',
				'active' => true,
			]
		);
		$on = $this->create_snippet(
			[
				'code'               => '<p>[cs_test_tag]</p>',
				'scope'              => 'content',
				'active'             => true,
				'process_shortcodes' => true,
			]
		);

		$this->assertStringContainsString( '[cs_test_tag]', $this->render( "[code_snippet id=$off->id shortcodes=true]" ) );
		$this->assertStringContainsString( 'TAGGED', $this->render( "[code_snippet id=$on->id]" ) );
	}

	/**
	 * Values passed in the shortcode reach the snippet as variables, but are never run as shortcodes.
	 *
	 * @return void
	 */
	public function test_values_are_variables_but_never_shortcodes(): void {
		$snippet = $this->create_snippet(
			[
				'code'               => '<p><?php echo $who; ?> [cs_test_tag]</p>',
				'scope'              => 'content',
				'active'             => true,
				'run_php'            => true,
				'process_shortcodes' => true,
			]
		);

		$this->assertStringContainsString( 'Mallory', $this->render( "[code_snippet id=$snippet->id who=\"Mallory\"]" ) );

		$output = $this->render( "[code_snippet id=$snippet->id who=\"\\x5bcs_test_tag\\x5d\"]" );

		$this->assertSame( 1, substr_count( $output, 'TAGGED' ), 'Only the snippet\'s own shortcode ran' );
		$this->assertMatchesRegularExpression( '/&#0*91;cs_test_tag&#0*93;/', $output );
	}

	/**
	 * Values cannot replace the variables the shortcode itself provides.
	 *
	 * @return void
	 */
	public function test_values_do_not_replace_internal_variables(): void {
		$snippet = $this->create_snippet(
			[
				'code'    => '<?php echo get_class( $snippet ), "|", is_array( $atts ) ? "array" : "other"; ?>',
				'scope'   => 'content',
				'active'  => true,
				'run_php' => true,
			]
		);

		$output = $this->render( "[code_snippet id=$snippet->id snippet=\"x\" atts=\"y\"]" );

		$this->assertStringContainsString( Snippet::class . '|array', $output );
	}

	/**
	 * The note for an inactive content snippet is shown to snippet managers only.
	 *
	 * @return void
	 */
	public function test_inactive_note_is_only_for_snippet_managers(): void {
		$snippet = $this->create_snippet( [ 'scope' => 'content' ] );
		$text = "[code_snippet id=$snippet->id debug=true]";

		$this->assertStringContainsString( 'is currently inactive', $this->render( $text, self::$admin_id ) );
		$this->assertSame( '', $this->render( $text, self::$editor_id, self::$admin_id ), 'Editor' );
		$this->assertSame( '', $this->render( $text, 0, self::$admin_id ), 'Visitor' );
	}

	/**
	 * A failing content snippet does not break the page, and only snippet managers see the error.
	 *
	 * @return void
	 */
	public function test_php_errors_are_shown_only_to_snippet_managers(): void {
		$snippet = $this->create_snippet(
			[
				'code'    => "<p>Start</p><?php throw new \\RuntimeException( 'BROKE-123' ); ?>",
				'scope'   => 'content',
				'active'  => true,
				'run_php' => true,
			]
		);
		$text = "[code_snippet id=$snippet->id]";

		$this->assertSame( '', $this->render( $text ), 'Visitor' );
		$this->assertStringContainsString( 'BROKE-123', $this->render( $text, self::$admin_id ) );
	}

	/**
	 * The invalid ID warning is shown to snippet managers only.
	 *
	 * @return void
	 */
	public function test_invalid_id_warning_is_only_for_snippet_managers(): void {
		$this->assertStringContainsString( 'invalid ID', $this->render( '[code_snippet_source id=999999]', self::$admin_id ) );
		$this->assertSame( '', $this->render( '[code_snippet_source id=999999]', self::$editor_id ) );
	}

	/**
	 * A network snippet's code follows the network snippet's setting, not a site snippet with the same ID.
	 *
	 * @return void
	 */
	public function test_network_source_follows_the_network_setting(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network scope only exists on multisite installs.' );
		}

		wp_set_current_user( self::$admin_id );
		$network = $this->create_snippet( [ 'network' => true ] );
		update_option( 'code_snippets_public_source', [ $network->id => true ] );

		$this->assertSame( '', $this->render( "[code_snippet_source id=$network->id network=1]" ), 'Site setting does not count' );

		wp_set_current_user( self::$admin_id );
		save_snippet( new Snippet( array_merge( $network->get_fields(), [ 'public_source' => true ] ) ) );

		$this->assertStringContainsString( self::MARKER, $this->render( "[code_snippet_source id=$network->id network=1]" ) );
	}

	/**
	 * An error message is shown to snippet managers as text, whatever characters it contains.
	 *
	 * @return void
	 */
	public function test_error_messages_are_shown_as_text(): void {
		$snippet = $this->create_snippet(
			[
				'code'    => "<?php throw new \\RuntimeException( '50% off <b>now</b>' ); ?>",
				'scope'   => 'content',
				'active'  => true,
				'run_php' => true,
			]
		);
		$text = "[code_snippet id=$snippet->id]";

		$this->assertSame( '', $this->render( $text ), 'Visitor' );

		$note = $this->render( $text, self::$admin_id );
		$this->assertStringContainsString( '50% off &lt;b&gt;now&lt;/b&gt;', $note );
		$this->assertStringNotContainsString( '<b>now</b>', $note );
	}

	/**
	 * The code of a snippet in the trash is not shown, even when it was marked public.
	 *
	 * @return void
	 */
	public function test_trashed_snippet_code_is_hidden(): void {
		$snippet = $this->create_snippet( [ 'public_source' => true ] );
		$text = "[code_snippet_source id=$snippet->id]";

		$this->assertStringContainsString( self::MARKER, $this->render( $text ), 'Shown before it is trashed' );
		$this->assertTrue( trash_snippet( $snippet->id ) );

		$this->assertSame( '', $this->render( $text ), 'Visitor' );
		$note = $this->render( $text, self::$admin_id );
		$this->assertStringContainsString( 'in the trash', $note );
		$this->assertStringNotContainsString( self::MARKER, $note );
	}

	/**
	 * Values nested in lists, as a block or widget may pass them, are never shortcode text either.
	 *
	 * @return void
	 */
	public function test_nested_values_are_never_shortcodes(): void {
		$prepare = new ReflectionMethod( Shortcodes::class, 'prepare_variables' );
		$prepare->setAccessible( true );

		$this->assertSame(
			[
				'who'  => '&#91;cs_test_tag&#93;',
				'list' => [ '&#91;cs_test_tag&#93;', [ 'deep' => '&#91;b&#93;' ] ],
				'size' => 3,
			],
			$prepare->invoke(
				null,
				[
					'who'  => '[cs_test_tag]',
					'list' => [ '[cs_test_tag]', [ 'deep' => '[b]' ] ],
					'size' => 3,
				]
			)
		);
	}

	/**
	 * A snippet that ends up under the ID of a public snippet without going through the plugin, as after restoring
	 * only the snippets table, does not have its code shown.
	 *
	 * @return void
	 */
	public function test_public_setting_applies_only_to_the_code_it_was_given_for(): void {
		global $wpdb;

		$snippet = $this->create_snippet( [ 'public_source' => true ] );
		$text = "[code_snippet_source id=$snippet->id]";
		$this->assertStringContainsString( self::MARKER, $this->render( $text ), 'Shown while the code is the same' );

		$table = code_snippets()->db->table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Stands in for a change made to the table alone.
		$wpdb->update( $table, [ 'code' => '// OTHER-SNIPPET-CODE' ], [ 'id' => $snippet->id ] );
		clean_snippets_cache( $table );

		$this->assertFalse( get_snippet( $snippet->id )->public_source );
		$this->assertSame( '', $this->render( $text ), 'Visitor' );
		$note = $this->render( $text, self::$admin_id );
		$this->assertStringContainsString( 'Show this code publicly', $note );
		$this->assertStringNotContainsString( 'OTHER-SNIPPET-CODE', $note );
	}

	/**
	 * Editing a public snippet through the plugin keeps its code public.
	 *
	 * @return void
	 */
	public function test_editing_a_public_snippet_keeps_it_public(): void {
		$snippet = $this->create_snippet( [ 'public_source' => true ] );
		$text = "[code_snippet_source id=$snippet->id]";

		wp_set_current_user( self::$admin_id );
		$snippet->code = '// EDITED-CODE';
		save_snippet( $snippet );
		$this->assertStringContainsString( 'EDITED-CODE', $this->render( $text ), 'After saving' );

		wp_set_current_user( self::$admin_id );
		update_snippet_fields( $snippet->id, [ 'code' => '// FIELD-EDITED-CODE' ] );
		$this->assertStringContainsString( 'FIELD-EDITED-CODE', $this->render( $text ), 'After a field update' );

		wp_set_current_user( self::$admin_id );
		update_snippet_fields( $snippet->id, [ 'name' => 'Renamed' ] );
		$this->assertStringContainsString( 'FIELD-EDITED-CODE', $this->render( $text ), 'After a rename' );
	}
}
