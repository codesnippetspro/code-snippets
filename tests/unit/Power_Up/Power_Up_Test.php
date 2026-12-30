<?php

namespace Code_Snippets\Tests\Power_Up;

use Code_Snippets\Power_Up\Power_Up;
use Code_Snippets\Power_Up\Power_Up_Item;
use Code_Snippets\Power_Up\Pro_Item;
use Code_Snippets\Power_Up\TranslateWP_Item;
use Code_Snippets\UnitTestCase;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;

/**
 * Tests for which products the Power up panel offers, in what order, and whether they are new to the user.
 *
 * @group power-up
 */
class Power_Up_Test extends UnitTestCase {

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
	 * Sign in as the administrator.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin_id );
		delete_user_option( self::$admin_id, Power_Up::SEEN_OPTION );
		delete_user_option( self::$admin_id, Power_Up::STILL_OPTION );
	}

	/**
	 * Remove filters a test added.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'code_snippets/power_up/items' );
		remove_all_filters( 'code_snippets/power_up/enabled' );
		remove_all_filters( 'code_snippets/ai_bridge/show_button' );
		delete_transient( 'code_snippets_welcome_data' );
		parent::tear_down();
	}

	/**
	 * A minimal item.
	 *
	 * @param string $id       Item ID.
	 * @param int    $priority Sort order.
	 * @param bool   $visible  Whether it is shown.
	 *
	 * @return Power_Up_Item
	 */
	private function make_item( string $id, int $priority, bool $visible = true ): Power_Up_Item {
		return new class( $id, $priority, $visible ) extends Power_Up_Item {

			/**
			 * Item ID.
			 *
			 * @var string
			 */
			private string $id;

			/**
			 * Sort order.
			 *
			 * @var int
			 */
			private int $priority;

			/**
			 * Whether it is shown.
			 *
			 * @var bool
			 */
			private bool $visible;

			/**
			 * Class constructor.
			 *
			 * @param string $id       Item ID.
			 * @param int    $priority Sort order.
			 * @param bool   $visible  Whether it is shown.
			 */
			public function __construct( string $id, int $priority, bool $visible ) {
				$this->id = $id;
				$this->priority = $priority;
				$this->visible = $visible;
			}

			/**
			 * Item ID.
			 *
			 * @return string
			 */
			public function get_id(): string {
				return $this->id;
			}

			/**
			 * Heading text.
			 *
			 * @return string
			 */
			public function get_title(): string {
				return ucfirst( $this->id );
			}

			/**
			 * Sort order.
			 *
			 * @return int
			 */
			public function get_priority(): int {
				return $this->priority;
			}

			/**
			 * Whether it is shown.
			 *
			 * @return bool
			 */
			public function is_visible(): bool {
				return $this->visible;
			}

			/**
			 * Status.
			 *
			 * @return array{label: string, state: string, ready: bool}
			 */
			public function get_status(): array {
				return [
					'label' => 'Ready',
					'state' => 'ready',
					'ready' => true,
				];
			}

			/**
			 * Body markup.
			 *
			 * @return string
			 */
			public function get_body_html(): string {
				return '<p>Body</p><script>alert(1)</script>';
			}
		};
	}

	/**
	 * Store settings for the panel as the Code Snippets cloud sends them in the welcome data.
	 *
	 * @param array<string, mixed> $settings The `power_up` section.
	 *
	 * @return void
	 */
	private function set_cloud_settings( array $settings ): void {
		set_transient( 'code_snippets_welcome_data', [ 'power_up' => $settings ] );
	}

	/**
	 * The script's data for each item, by item ID.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_screen_items(): array {
		return array_column( code_snippets()->power_up->get_screen_data()['items'], null, 'id' );
	}

	/**
	 * IDs of the items shown to the current user.
	 *
	 * @param Power_Up|null $power_up Panel to read, or the plugin's own.
	 *
	 * @return string[]
	 */
	private function get_item_ids( ?Power_Up $power_up = null ): array {
		$items = ( $power_up ?? code_snippets()->power_up )->get_items();
		return array_map( static fn( Power_Up_Item $item ): string => $item->get_id(), $items );
	}

	/**
	 * The free edition offers Pro, the AI connection and TranslateWP, in that order.
	 *
	 * @return void
	 */
	public function test_offers_the_initial_items_in_registry_order(): void {
		add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );

		$this->assertSame( [ 'pro', 'ai', 'translatewp' ], $this->get_item_ids() );
	}

	/**
	 * Nothing of the panel appears in the Pro edition.
	 *
	 * @return void
	 */
	public function test_shows_nothing_in_the_pro_edition(): void {
		$power_up = new class( code_snippets()->ai_bridge ) extends Power_Up {

			/**
			 * Whether this is the Pro edition.
			 *
			 * @return bool
			 */
			protected function is_pro_edition(): bool {
				return true;
			}
		};

		$this->assertSame( [], $this->get_item_ids( $power_up ) );
		$this->assertFalse( $power_up->is_visible() );
	}

	/**
	 * The panel is for people who can manage snippets.
	 *
	 * @return void
	 */
	public function test_shows_nothing_without_the_code_snippets_capability(): void {
		wp_set_current_user( self::$editor_id );

		$this->assertFalse( code_snippets()->power_up->is_visible() );
	}

	/**
	 * Items added through the filter are sorted by priority; hidden items, duplicates and other values are left out.
	 *
	 * @return void
	 */
	public function test_items_filter_adds_sorted_items(): void {
		add_filter(
			'code_snippets/power_up/items',
			fn( array $items ): array => array_merge(
				$items,
				[
					$this->make_item( 'first', 1 ),
					$this->make_item( 'between', 25 ),
					$this->make_item( 'hidden', 5, false ),
					$this->make_item( 'first', 99 ),
					'not an item',
				]
			)
		);

		$this->assertSame( [ 'first', 'pro', 'between', 'translatewp' ], array_values( array_diff( $this->get_item_ids(), [ 'ai' ] ) ) );
	}

	/**
	 * An added item's body is sanitised before it reaches the page.
	 *
	 * @return void
	 */
	public function test_item_body_markup_is_sanitised(): void {
		$data = $this->make_item( 'extra', 50 )->to_array();

		// WordPress versions differ on whether the text inside a removed script tag is kept.
		$this->assertStringStartsWith( '<p>Body</p>', $data['bodyHtml'] );
		$this->assertStringNotContainsString( '<script', $data['bodyHtml'] );
	}

	/**
	 * The button marks the panel as new until the user opens it, and again when an item is added.
	 *
	 * @return void
	 */
	public function test_unseen_until_opened_and_again_when_an_item_is_added(): void {
		$power_up = code_snippets()->power_up;
		$this->assertTrue( $power_up->has_unseen() );

		$power_up->mark_seen();
		$this->assertFalse( $power_up->has_unseen() );

		$extra = fn( array $items ): array => array_merge( $items, [ $this->make_item( 'extra', 50 ) ] );
		add_filter( 'code_snippets/power_up/items', $extra );
		$this->assertTrue( $power_up->has_unseen() );

		$power_up->mark_seen();
		remove_filter( 'code_snippets/power_up/items', $extra );
		$this->assertFalse( $power_up->has_unseen(), 'Removing an item does not mark the panel as new.' );
	}

	/**
	 * What one user has seen does not count for another.
	 *
	 * @return void
	 */
	public function test_seen_is_kept_per_user(): void {
		code_snippets()->power_up->mark_seen();

		$other_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( $other_admin );
		}

		wp_set_current_user( $other_admin );
		$this->assertTrue( code_snippets()->power_up->has_unseen() );
	}

	/**
	 * The cloud can turn the button off, and a local filter still has the final say.
	 *
	 * @return void
	 */
	public function test_cloud_can_turn_the_button_off(): void {
		$this->set_cloud_settings( [ 'enabled' => false ] );
		$this->assertFalse( code_snippets()->power_up->is_visible() );

		add_filter( 'code_snippets/power_up/enabled', '__return_true' );
		$this->assertTrue( code_snippets()->power_up->is_visible() );
	}

	/**
	 * The cloud cannot turn the button on in the Pro edition.
	 *
	 * @return void
	 */
	public function test_cloud_cannot_show_the_button_in_the_pro_edition(): void {
		$this->set_cloud_settings( [ 'enabled' => true ] );

		$power_up = new class( code_snippets()->ai_bridge ) extends Power_Up {

			/**
			 * Act as the Pro edition.
			 *
			 * @return bool
			 */
			protected function is_pro_edition(): bool {
				return true;
			}
		};

		$this->assertFalse( $power_up->is_visible() );
	}

	/**
	 * The cloud sets the button's text as plain text, and an empty value keeps the default.
	 *
	 * @return void
	 */
	public function test_cloud_sets_the_button_label(): void {
		$this->assertSame( 'Power up', code_snippets()->power_up->get_screen_data()['label'] );

		$this->set_cloud_settings( [ 'label' => '<b>Boost</b> your site' ] );
		$this->assertSame( 'Boost your site', code_snippets()->power_up->get_screen_data()['label'] );

		$this->set_cloud_settings( [ 'label' => '   ' ] );
		$this->assertSame( 'Power up', code_snippets()->power_up->get_label() );
	}

	/**
	 * Items the cloud names come first in its order, the rest follow by priority, and the cloud can hide an item.
	 *
	 * @return void
	 */
	public function test_cloud_orders_and_hides_items(): void {
		add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );
		add_filter( 'code_snippets/power_up/items', fn( array $items ): array => array_merge( $items, [ $this->make_item( 'extra', 5 ) ] ) );

		$this->set_cloud_settings(
			[
				'items' => [
					[ 'id' => 'translatewp' ],
					[ 'id' => 'unknown' ],
					[ 'id' => 'ai' ],
				],
			]
		);
		$this->assertSame( [ 'translatewp', 'ai', 'extra', 'pro' ], $this->get_item_ids() );

		$this->set_cloud_settings(
			[
				'items' => [
					[
						'id'     => 'pro',
						'hidden' => true,
					],
					[
						'id'     => 'ai',
						'hidden' => 'yes',
					],
				],
			]
		);
		$this->assertSame( [ 'ai', 'extra', 'translatewp' ], $this->get_item_ids(), 'Only a true value hides an item.' );
	}

	/**
	 * The cloud sets an item's title and main button, as plain text.
	 *
	 * @return void
	 */
	public function test_cloud_sets_titles_and_buttons(): void {
		$this->set_cloud_settings(
			[
				'items' => [
					[
						'id'           => 'pro',
						'title'        => 'Go <em>Pro</em>',
						'button_label' => 'See the winter sale',
						'button_url'   => 'https://codesnippets.pro/winter/?utm_source=plugin',
					],
					[
						'id'    => 'translatewp',
						'title' => '',
					],
				],
			]
		);

		$items = $this->get_screen_items();

		$this->assertSame( 'Go Pro', $items['pro']['title'] );
		$this->assertSame(
			[
				'label' => 'See the winter sale',
				'url'   => 'https://codesnippets.pro/winter/?utm_source=plugin',
			],
			$items['pro']['button']
		);
		$this->assertSame( 'TranslateWP', $items['translatewp']['title'], 'An empty title keeps the default.' );
		$this->assertSame( TranslateWP_Item::HOMEPAGE_URL, $items['translatewp']['button']['url'] );
	}

	/**
	 * A button address from the cloud that is not on an allowed host is ignored, and its text still applies.
	 *
	 * @return void
	 */
	public function test_cloud_button_address_must_be_allowed(): void {
		$this->set_cloud_settings(
			[
				'items' => [
					[
						'id'           => 'pro',
						'button_label' => 'Upgrade now',
						'button_url'   => 'https://example.com/pricing/',
					],
				],
			]
		);

		$button = $this->get_screen_items()['pro']['button'];

		$this->assertSame( 'Upgrade now', $button['label'] );
		$this->assertStringStartsWith( Pro_Item::UPGRADE_URL, $button['url'] );
	}

	/**
	 * The cloud changes a button an item has, but does not add one to an item without.
	 *
	 * @return void
	 */
	public function test_cloud_does_not_add_a_button(): void {
		add_filter( 'code_snippets/ai_bridge/show_button', '__return_true' );
		$this->set_cloud_settings(
			[
				'items' => [
					[
						'id'           => 'ai',
						'button_label' => 'Click me',
						'button_url'   => 'https://codesnippets.pro/',
					],
				],
			]
		);

		$this->assertNull( $this->get_screen_items()['ai']['button'] );
	}

	/**
	 * Which addresses the cloud may point a button to.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function allowed_url_provider(): array {
		return [
			'own domain'           => [ 'https://codesnippets.pro/pricing/', true ],
			'subdomain'            => [ 'https://docs.translatewp.ai/start/', true ],
			'mixed case host'      => [ 'https://CodeSnippets.Cloud/', true ],
			'plain http'           => [ 'http://codesnippets.pro/pricing/', false ],
			'other domain'         => [ 'https://example.com/', false ],
			'lookalike suffix'     => [ 'https://evilcodesnippets.pro/', false ],
			'lookalike prefix'     => [ 'https://codesnippets.pro.example.com/', false ],
			'credentials'          => [ 'https://codesnippets.pro@example.com/', false ],
			'script'               => [ 'javascript:alert(1)', false ],
			'protocol relative'    => [ '//codesnippets.pro/', false ],
			'not an address'       => [ 'Upgrade', false ],
		];
	}

	/**
	 * Only https addresses on our own domains are allowed.
	 *
	 * @dataProvider allowed_url_provider
	 *
	 * @param string $url     Address.
	 * @param bool   $allowed Whether it is allowed.
	 *
	 * @return void
	 */
	public function test_allowed_button_addresses( string $url, bool $allowed ): void {
		$this->assertSame( $allowed, Power_Up::is_allowed_url( $url ) );
	}

	/**
	 * An address in this site's admin is allowed.
	 *
	 * @return void
	 */
	public function test_admin_addresses_are_allowed(): void {
		$this->assertTrue( Power_Up::is_allowed_url( admin_url( 'plugin-install.php' ) ) );
	}

	/**
	 * The Pro item's offer data, as the panel's script receives it.
	 *
	 * @return array<string, mixed>
	 */
	private function get_pro_data(): array {
		return (array) $this->get_screen_items()['pro']['data'];
	}

	/**
	 * Set the cloud's offer for the Pro item.
	 *
	 * @param string $ends When it ends, in UTC, or empty for no end.
	 *
	 * @return void
	 */
	private function set_cloud_offer( string $ends ): void {
		$this->set_cloud_settings(
			[
				'items' => [
					[
						'id'         => 'pro',
						'offer_text' => '30% off <b>this week</b>',
						'offer_note' => 'Ends Sunday.',
						'offer_ends' => $ends,
					],
				],
			]
		);
	}

	/**
	 * The cloud sets the Pro offer and the line under it as plain text, with or without an end date.
	 *
	 * @return void
	 */
	public function test_cloud_sets_the_pro_offer(): void {
		$this->assertSame( '', $this->get_pro_data()['offer'] );
		$this->assertSame( '', $this->get_pro_data()['offerNote'] );

		$this->set_cloud_offer( gmdate( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS ) );
		$this->assertSame( '30% off this week', $this->get_pro_data()['offer'] );
		$this->assertSame( 'Ends Sunday.', $this->get_pro_data()['offerNote'] );

		$this->set_cloud_offer( '' );
		$this->assertSame( '30% off this week', $this->get_pro_data()['offer'], 'An offer without an end date runs until it is changed.' );
	}

	/**
	 * Once the cloud's offer ends, or its end date cannot be read, the standard offer shows again.
	 *
	 * @return void
	 */
	public function test_cloud_pro_offer_ends(): void {
		$this->set_cloud_offer( gmdate( 'Y-m-d\TH:i', time() - MINUTE_IN_SECONDS ) );
		$this->assertSame( '', $this->get_pro_data()['offer'] );
		$this->assertSame( '', $this->get_pro_data()['offerNote'] );

		$this->set_cloud_offer( 'not a date' );
		$this->assertSame( '', $this->get_pro_data()['offer'] );
	}

	/**
	 * A site's own offer, from the local filter, comes before the cloud's.
	 *
	 * @return void
	 */
	public function test_site_offer_comes_before_the_cloud_offer(): void {
		$this->set_cloud_offer( '' );
		add_filter(
			'code_snippets/power_up/pro_offer',
			static fn(): array => [
				'text' => 'Local offer',
				'ends' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			]
		);

		$this->assertSame( 'Local offer', $this->get_pro_data()['offer'] );
		$this->assertSame( '', $this->get_pro_data()['offerNote'] );
		remove_all_filters( 'code_snippets/power_up/pro_offer' );
	}

	/**
	 * Offer settings on an item without an offer change nothing.
	 *
	 * @return void
	 */
	public function test_cloud_offer_applies_to_pro_only(): void {
		$this->set_cloud_settings(
			[
				'items' => [
					[
						'id'         => 'translatewp',
						'offer_text' => '50% off',
					],
				],
			]
		);

		$this->assertArrayNotHasKey( 'offer', (array) $this->get_screen_items()['translatewp']['data'] );
	}

	/**
	 * The toolbar button is animated until the user turns it off, and only for that user.
	 *
	 * @return void
	 */
	public function test_button_animation_is_kept_per_user(): void {
		$power_up = code_snippets()->power_up;
		$this->assertTrue( $power_up->get_screen_data()['animated'] );

		$power_up->set_animated( false );
		$this->assertFalse( $power_up->get_screen_data()['animated'] );

		$other_admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( $other_admin );
		}

		wp_set_current_user( $other_admin );
		$this->assertTrue( $power_up->is_animated() );

		wp_set_current_user( self::$admin_id );
		$power_up->set_animated( true );
		$this->assertTrue( $power_up->is_animated() );
		$this->assertFalse( get_user_option( Power_Up::STILL_OPTION ) );
	}
}
