<?php

namespace Code_Snippets\Integration;

use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use WP_UnitTest_Factory;
use function Code_Snippets\get_snippet;
use function Code_Snippets\save_snippet;

/**
 * Shortcode text that reaches a page in ways the post's author or last saver does not control.
 *
 * Wherever the text comes from, a snippet's code is shown only when the snippet allows it, and is then shown wherever
 * the shortcode is placed.
 *
 * @group shortcodes
 */
class Shortcode_Placements_Test extends UnitTestCase {

	/**
	 * Fixture users by role.
	 *
	 * @var array<string, int>
	 */
	protected static array $users = [];

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		foreach ( [ 'administrator', 'editor', 'author', 'contributor' ] as $role ) {
			self::$users[ $role ] = $factory->user->create( [ 'role' => $role ] );
		}

		if ( is_multisite() ) {
			grant_super_admin( self::$users['administrator'] );
		}
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		unset( $GLOBALS['post'] );
		parent::tear_down();
	}

	/**
	 * Save an inactive PHP snippet whose code holds a marker.
	 *
	 * @param string $marker Marker text.
	 *
	 * @return Snippet
	 */
	private function create_snippet( string $marker ): Snippet {
		wp_set_current_user( self::$users['administrator'] );

		return save_snippet(
			new Snippet(
				[
					'name' => 'Private snippet',
					'code' => "// $marker",
				]
			)
		);
	}

	/**
	 * Turn the snippet's public source setting on or off, as a snippet manager would.
	 *
	 * @param Snippet $snippet Snippet.
	 * @param bool    $value   Setting value.
	 *
	 * @return void
	 */
	private function set_public_source( Snippet $snippet, bool $value ): void {
		wp_set_current_user( self::$users['administrator'] );
		$current = get_snippet( $snippet->id );
		$current->public_source = $value;
		save_snippet( $current );
	}

	/**
	 * Create a post as a given user.
	 *
	 * @param string               $role   Role of the user saving it.
	 * @param array<string, mixed> $fields Post fields.
	 *
	 * @return int Post ID.
	 */
	private function create_post_as( string $role, array $fields ): int {
		wp_set_current_user( self::$users[ $role ] );

		return wp_insert_post(
			array_merge(
				[
					'post_author' => self::$users[ $role ],
					'post_title'  => 'Fixture',
					'post_status' => 'publish',
				],
				$fields
			)
		);
	}

	/**
	 * Render a post's content as a visitor.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string
	 */
	private function view_as_visitor( int $post_id ): string {
		wp_set_current_user( 0 );
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );

		return apply_filters( 'the_content', $GLOBALS['post']->post_content );
	}

	/**
	 * Check that a placement shows the code exactly when the snippet allows it.
	 *
	 * @param Snippet  $snippet Snippet the placement refers to.
	 * @param string   $marker  Marker in the snippet's code.
	 * @param callable $render  Renders the placement as a visitor would see it.
	 *
	 * @return void
	 */
	private function assert_snippet_decides( Snippet $snippet, string $marker, callable $render ): void {
		$this->assertStringNotContainsString( $marker, $render(), 'Shown although the snippet does not allow it' );

		$this->set_public_source( $snippet, true );
		$this->assertStringContainsString( $marker, $render(), 'Hidden although the snippet allows it' );

		$this->set_public_source( $snippet, false );
	}

	/**
	 * Add an approved visitor comment to a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $text    Comment text.
	 *
	 * @return void
	 */
	private function add_visitor_comment( int $post_id, string $text ): void {
		wp_insert_comment(
			[
				'comment_post_ID'      => $post_id,
				'comment_author'       => 'Visitor',
				'comment_author_email' => 'visitor@example.org',
				'comment_content'      => $text,
				'comment_approved'     => 1,
				'user_id'              => 0,
			]
		);
	}

	/**
	 * D5: an editor swaps an administrator's post content for a synced pattern the editor wrote.
	 *
	 * @return void
	 */
	public function test_synced_pattern_swapped_into_an_administrator_post(): void {
		$snippet = $this->create_snippet( 'MARK-D5' );
		$post_id = $this->create_post_as( 'administrator', [ 'post_content' => "[code_snippet_source id=$snippet->id]" ] );
		$pattern = $this->create_post_as(
			'editor',
			[
				'post_type'    => 'wp_block',
				'post_content' => "<!-- wp:shortcode -->[code_snippet_source id=$snippet->id]<!-- /wp:shortcode -->",
			]
		);
		wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => "<!-- wp:block {\"ref\":$pattern} /-->",
			]
		);

		$this->assert_snippet_decides( $snippet, 'MARK-D5', fn() => $this->view_as_visitor( $post_id ) );
	}

	/**
	 * E2: an administrator's post that never held the shortcode embeds a pattern an editor changes later.
	 *
	 * @return void
	 */
	public function test_synced_pattern_edited_after_an_administrator_embedded_it(): void {
		$snippet = $this->create_snippet( 'MARK-E2' );
		$pattern = $this->create_post_as(
			'editor',
			[
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph --><p>Harmless</p><!-- /wp:paragraph -->',
			]
		);
		$post_id = $this->create_post_as( 'administrator', [ 'post_content' => "<!-- wp:block {\"ref\":$pattern} /-->" ] );

		wp_set_current_user( self::$users['editor'] );
		wp_update_post(
			[
				'ID'           => $pattern,
				'post_content' => "<!-- wp:shortcode -->[code_snippet_source id=$snippet->id]<!-- /wp:shortcode -->",
			]
		);

		$this->assert_snippet_decides( $snippet, 'MARK-E2', fn() => $this->view_as_visitor( $post_id ) );
	}

	/**
	 * D6 and D6b: a contributor's pending post is published by an administrator.
	 *
	 * @return void
	 */
	public function test_contributor_post_published_by_an_administrator(): void {
		$snippet = $this->create_snippet( 'MARK-D6' );
		$first = $this->create_post_as(
			'contributor',
			[
				'post_status'  => 'pending',
				'post_content' => "[code_snippet_source id=$snippet->id]",
			]
		);
		$second = $this->create_post_as(
			'contributor',
			[
				'post_status'  => 'pending',
				'post_content' => "[code_snippet_source id=$snippet->id]",
			]
		);

		wp_set_current_user( self::$users['administrator'] );
		wp_publish_post( $first );
		wp_update_post(
			[
				'ID'          => $second,
				'post_status' => 'publish',
			]
		);

		$this->assert_snippet_decides( $snippet, 'MARK-D6', fn() => $this->view_as_visitor( $first ) );
		$this->assert_snippet_decides( $snippet, 'MARK-D6', fn() => $this->view_as_visitor( $second ) );
	}

	/**
	 * D8: an administrator's scheduled post is published by WordPress itself, with no user.
	 *
	 * @return void
	 */
	public function test_scheduled_post_published_without_a_user(): void {
		$snippet = $this->create_snippet( 'MARK-D8' );
		$post_id = $this->create_post_as(
			'administrator',
			[
				'post_status'   => 'future',
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'post_content'  => "[code_snippet_source id=$snippet->id]",
			]
		);

		wp_set_current_user( 0 );
		wp_publish_post( $post_id );

		$this->assert_snippet_decides( $snippet, 'MARK-D8', fn() => $this->view_as_visitor( $post_id ) );
	}

	/**
	 * D10: an author changes only the title of an administrator's post.
	 *
	 * @return void
	 */
	public function test_administrator_post_resaved_by_an_author(): void {
		$snippet = $this->create_snippet( 'MARK-D10' );
		$post_id = $this->create_post_as( 'administrator', [ 'post_content' => "[code_snippet_source id=$snippet->id]" ] );

		wp_set_current_user( self::$users['author'] );
		wp_update_post(
			[
				'ID'         => $post_id,
				'post_title' => 'Renamed',
			]
		);

		$this->assert_snippet_decides( $snippet, 'MARK-D10', fn() => $this->view_as_visitor( $post_id ) );
	}

	/**
	 * E3b: an author's post excerpt holds the shortcode and an administrator's page lists excerpts.
	 *
	 * @return void
	 */
	public function test_author_excerpt_in_a_latest_posts_block(): void {
		$snippet = $this->create_snippet( 'MARK-E3B' );
		$this->create_post_as(
			'author',
			[
				'post_content' => 'Body',
				'post_excerpt' => "[code_snippet_source id=$snippet->id]",
			]
		);
		$page_id = $this->create_post_as(
			'administrator',
			[
				'post_type'    => 'page',
				'post_content' => '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"excerpt"} /-->',
			]
		);

		$this->assert_snippet_decides( $snippet, 'MARK-E3B', fn() => $this->view_as_visitor( $page_id ) );
	}

	/**
	 * E4 and triage case 5: a visitor's approved comment shown by a Latest Comments block on an administrator's page.
	 *
	 * @return void
	 */
	public function test_visitor_comment_in_a_latest_comments_block(): void {
		$snippet = $this->create_snippet( 'MARK-E4' );
		$page_id = $this->create_post_as(
			'administrator',
			[
				'post_type'    => 'page',
				'post_content' => '<!-- wp:latest-comments {"displayExcerpt":true} /-->',
			]
		);
		$this->add_visitor_comment( $page_id, "[code_snippet_source id=$snippet->id]" );

		$this->assert_snippet_decides( $snippet, 'MARK-E4', fn() => $this->view_as_visitor( $page_id ) );
	}

	/**
	 * E7: an editor sets a custom field that a theme prints through shortcodes.
	 *
	 * @return void
	 */
	public function test_custom_field_printed_through_shortcodes(): void {
		$snippet = $this->create_snippet( 'MARK-E7' );
		$post_id = $this->create_post_as( 'administrator', [ 'post_content' => 'Body' ] );

		wp_set_current_user( self::$users['editor'] );
		update_post_meta( $post_id, 'subtitle', "[code_snippet_source id=$snippet->id]" );

		$render = function () use ( $post_id ) {
			wp_set_current_user( 0 );
			$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return do_shortcode( get_post_meta( $post_id, 'subtitle', true ) );
		};

		$this->assert_snippet_decides( $snippet, 'MARK-E7', $render );
	}

	/**
	 * E13 and E14: an administrator restores and publishes an author's post, or changes only its category.
	 *
	 * @return void
	 */
	public function test_author_post_handled_by_an_administrator(): void {
		$snippet = $this->create_snippet( 'MARK-E13' );
		$restored = $this->create_post_as( 'author', [ 'post_content' => "[code_snippet_source id=$snippet->id]" ] );
		$recategorised = $this->create_post_as( 'author', [ 'post_content' => "[code_snippet_source id=$snippet->id]" ] );

		wp_set_current_user( self::$users['administrator'] );
		wp_trash_post( $restored );
		wp_untrash_post( $restored );
		wp_publish_post( $restored );
		wp_set_post_categories( $recategorised, [ self::factory()->category->create() ] );
		wp_update_post( [ 'ID' => $recategorised ] );

		$this->assert_snippet_decides( $snippet, 'MARK-E13', fn() => $this->view_as_visitor( $restored ) );
		$this->assert_snippet_decides( $snippet, 'MARK-E13', fn() => $this->view_as_visitor( $recategorised ) );
	}

	/**
	 * W1: a visitor's comment shown by the Latest Comments block widget in a sidebar.
	 *
	 * @return void
	 */
	public function test_visitor_comment_in_a_sidebar_block_widget(): void {
		$snippet = $this->create_snippet( 'MARK-W1' );
		$post_id = $this->create_post_as( 'administrator', [ 'post_content' => 'Body' ] );
		$this->add_visitor_comment( $post_id, "[code_snippet_source id=$snippet->id]" );

		$render = function () use ( $post_id ) {
			wp_set_current_user( 0 );
			$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return apply_filters( 'widget_block_content', '<!-- wp:latest-comments /-->', [], null );
		};

		$this->assert_snippet_decides( $snippet, 'MARK-W1', $render );
	}

	/**
	 * W2 and triage cases 2 to 4: a visitor's comment asks a content snippet to run its PHP, with chosen values.
	 *
	 * @return void
	 */
	public function test_visitor_comment_cannot_run_or_reveal_content_snippet_php(): void {
		wp_set_current_user( self::$users['administrator'] );
		$snippet = save_snippet(
			new Snippet(
				[
					'name'   => 'Greeting',
					'scope'  => 'content',
					'active' => true,
					'code'   => "<p>Hello <?php echo isset( \$who ) ? \$who : 'guest'; ?></p><?php \$key = 'SECRET-W2'; ?>",
				]
			)
		);
		$page_id = $this->create_post_as(
			'administrator',
			[
				'post_type'    => 'page',
				'post_content' => '<!-- wp:latest-comments {"displayExcerpt":true} /-->',
			]
		);
		$this->add_visitor_comment( $page_id, "[code_snippet id=$snippet->id]" );
		$this->add_visitor_comment( $page_id, "[code_snippet id=$snippet->id php=true who=attacker]" );
		$this->add_visitor_comment( $page_id, "[code_snippet id=$snippet->id php=true shortcodes=true who=\"\\x5bcode_snippet_source id=$snippet->id\\x5d\"]" );

		$output = $this->view_as_visitor( $page_id );

		$this->assertStringNotContainsString( 'SECRET-W2', $output, 'Raw PHP printed' );
		$this->assertStringNotContainsString( '<?php', $output, 'Raw PHP printed' );
		$this->assertStringNotContainsString( 'Hello attacker', $output, 'PHP ran with a chosen value' );
		$this->assertStringContainsString( '<p>Hello </p>', $output, 'The snippet\'s HTML is still shown' );
	}
}
