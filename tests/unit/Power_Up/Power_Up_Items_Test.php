<?php

namespace Code_Snippets\Tests\Power_Up;

use Code_Snippets\AI_Bridge\AI_Bridge;
use Code_Snippets\Power_Up\AI_Item;
use Code_Snippets\Power_Up\Pro_Item;
use Code_Snippets\Power_Up\TranslateWP_Item;
use Code_Snippets\Settings\Package_Installer;
use Code_Snippets\UnitTestCase;
use WP_Error;
use WP_UnitTest_Factory;
use function Code_Snippets\Settings\update_setting;

/**
 * Tests for the status, data and actions of the products the Power up panel ships with.
 *
 * @group power-up
 */
class Power_Up_Items_Test extends UnitTestCase {

	/**
	 * Administrator user ID; a super admin on multisite.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );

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
	}

	/**
	 * Remove filters and settings a test added.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'code_snippets/power_up/pro_offer' );
		remove_all_filters( 'code_snippets/power_up/pro_campaign' );
		remove_all_filters( 'code_snippets/power_up/translatewp_plugin_state' );
		update_setting( 'general', 'hide_upgrade_menu', false );
		parent::tear_down();
	}

	/**
	 * The AI item's status follows the AI bridge's connection state.
	 *
	 * @return void
	 */
	public function test_ai_status_labels(): void {
		$this->assertSame( 'Not installed', AI_Item::get_status_label( AI_Bridge::STATE_NOT_INSTALLED ) );
		$this->assertSame( 'Installed, not connected', AI_Item::get_status_label( AI_Bridge::STATE_INACTIVE ) );
		$this->assertSame( 'Installed, not connected', AI_Item::get_status_label( AI_Bridge::STATE_NEEDS_UPDATE ) );
		$this->assertSame( 'Installed, not connected', AI_Item::get_status_label( AI_Bridge::STATE_NOT_CONNECTED ) );
		$this->assertSame( 'Connected', AI_Item::get_status_label( AI_Bridge::STATE_CONNECTED ) );
	}

	/**
	 * The free plan is never shown as set up.
	 *
	 * @return void
	 */
	public function test_pro_status_is_the_free_plan(): void {
		$this->assertSame(
			[
				'label' => 'Free plan',
				'state' => 'free',
				'ready' => false,
			],
			( new Pro_Item() )->get_status()
		);
	}

	/**
	 * Turning off the plugin's upgrade prompts also hides the Pro item.
	 *
	 * @return void
	 */
	public function test_pro_item_respects_the_hidden_upgrade_setting(): void {
		$item = new Pro_Item();
		$this->assertTrue( $item->is_visible() );

		update_setting( 'general', 'hide_upgrade_menu', true );
		$this->assertFalse( $item->is_visible() );
	}

	/**
	 * Links to codesnippets.pro say where they came from.
	 *
	 * @return void
	 */
	public function test_pro_links_carry_utm_parameters(): void {
		add_filter( 'code_snippets/power_up/pro_campaign', static fn(): string => 'winter-sale' );

		$item    = new Pro_Item();
		$upgrade = $item->get_button()['url'];
		$this->assertSame( '/upgrade-offer/', wp_parse_url( $upgrade, PHP_URL_PATH ) );
		$this->assertStringStartsWith( Pro_Item::FEATURES_URL, $item->get_data()['urls']['learn'] );
		wp_parse_str( (string) wp_parse_url( $upgrade, PHP_URL_QUERY ), $query );

		$this->assertStringStartsWith( Pro_Item::UPGRADE_URL, $upgrade );
		$this->assertSame( 'plugin', $query['utm_source'] );
		$this->assertSame( 'power-up', $query['utm_medium'] );
		$this->assertSame( 'winter-sale', $query['utm_campaign'] );
	}

	/**
	 * An offer shows until its end date, then hides itself.
	 *
	 * @return void
	 */
	public function test_pro_offer_hides_after_its_end_date(): void {
		$item = new Pro_Item();
		$this->assertSame( '', $item->get_data()['offer'] );

		$ends = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		add_filter(
			'code_snippets/power_up/pro_offer',
			static fn(): array => [
				'text' => '30% off',
				'ends' => $ends,
			]
		);
		$this->assertSame( '30% off', $item->get_data()['offer'] );

		remove_all_filters( 'code_snippets/power_up/pro_offer' );
		$ended = gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS );
		add_filter(
			'code_snippets/power_up/pro_offer',
			static fn(): array => [
				'text' => '30% off',
				'ends' => $ended,
			]
		);
		$this->assertSame( '', $item->get_data()['offer'] );

		remove_all_filters( 'code_snippets/power_up/pro_offer' );
		add_filter( 'code_snippets/power_up/pro_offer', static fn(): array => [ 'text' => 'No end date' ] );
		$this->assertSame( '', $item->get_data()['offer'], 'An offer without an end date is not shown.' );
	}

	/**
	 * Pretend TranslateWP is in the given state, which can change during the test.
	 *
	 * @param array{installed: bool, active: bool} $state Plugin state, by reference so a test can change it.
	 *
	 * @return void
	 */
	private function fake_translatewp( array &$state ): void {
		add_filter(
			'code_snippets/power_up/translatewp_plugin_state',
			static function () use ( &$state ): array {
				return $state + [ 'basename' => TranslateWP_Item::PLUGIN_BASENAME ];
			}
		);
	}

	/**
	 * An item that installs with the given installer, from a fixed package address.
	 *
	 * @param Package_Installer $installer Installer.
	 * @param string            $package   Package address, or empty.
	 *
	 * @return TranslateWP_Item
	 */
	private function make_translatewp( Package_Installer $installer, string $package = 'https://downloads.wordpress.org/plugin/translate.zip' ): TranslateWP_Item {
		return new class( $installer, $package ) extends TranslateWP_Item {

			/**
			 * Package address.
			 *
			 * @var string
			 */
			private string $package;

			/**
			 * Class constructor.
			 *
			 * @param Package_Installer $installer Installer.
			 * @param string            $package   Package address.
			 */
			public function __construct( Package_Installer $installer, string $package ) {
				parent::__construct( $installer );
				$this->package = $package;
			}

			/**
			 * Package address.
			 *
			 * @return string
			 */
			protected function get_package_url() {
				return $this->package;
			}
		};
	}

	/**
	 * An installer that records what it was asked to install, and runs a callback.
	 *
	 * @param callable $on_install Called with the package; returns the install result.
	 *
	 * @return Package_Installer
	 */
	private function make_installer( callable $on_install ): Package_Installer {
		return new class( $on_install ) implements Package_Installer {

			/**
			 * Install callback.
			 *
			 * @var callable
			 */
			private $on_install;

			/**
			 * Class constructor.
			 *
			 * @param callable $on_install Install callback.
			 */
			public function __construct( callable $on_install ) {
				$this->on_install = $on_install;
			}

			/**
			 * Install a package.
			 *
			 * @param string $package Package address.
			 *
			 * @return array{version: string}|WP_Error
			 */
			public function install( string $package ) {
				return ( $this->on_install )( $package );
			}
		};
	}

	/**
	 * TranslateWP's status follows whether it is installed and active.
	 *
	 * @return void
	 */
	public function test_translatewp_status(): void {
		$state = [
			'installed' => false,
			'active'    => false,
		];
		$this->fake_translatewp( $state );
		$item = new TranslateWP_Item();

		$this->assertSame( 'not_installed', $item->get_status()['state'] );
		$this->assertSame( 'Not installed', $item->get_status()['label'] );
		$this->assertFalse( $item->get_status()['ready'] );
		$this->assertSame( '', $item->get_data()['urls']['admin'] );

		$state['installed'] = true;
		$item = new TranslateWP_Item();
		$this->assertSame( 'installed', $item->get_status()['state'] );
		$this->assertSame( 'Installed', $item->get_status()['label'] );
		$this->assertFalse( $item->get_status()['ready'], 'Installed but switched off is not set up yet.' );

		$state['active'] = true;
		$item = new TranslateWP_Item();
		$this->assertSame( 'active', $item->get_status()['state'] );
		$this->assertSame( 'Active', $item->get_status()['label'] );
		$this->assertTrue( $item->get_status()['ready'] );
		$this->assertStringContainsString( 'page=translatewp', $item->get_data()['urls']['admin'] );
	}

	/**
	 * Installing downloads WordPress.org's package, then activates what was installed.
	 *
	 * @return void
	 */
	public function test_translatewp_install_installs_the_wordpress_org_package(): void {
		$state = [
			'installed' => false,
			'active'    => false,
		];
		$this->fake_translatewp( $state );
		$installed = [];

		$installer = $this->make_installer(
			static function ( string $package ) use ( &$installed, &$state ): array {
				$installed[] = $package;
				$state = [
					'installed' => true,
					'active'    => true,
				];
				return [ 'version' => '' ];
			}
		);

		$this->assertTrue( $this->make_translatewp( $installer )->install_plugin() );
		$this->assertSame( [ 'https://downloads.wordpress.org/plugin/translate.zip' ], $installed );
	}

	/**
	 * A failed install says why, and nothing is activated.
	 *
	 * @return void
	 */
	public function test_translatewp_install_reports_a_failed_install(): void {
		$state = [
			'installed' => false,
			'active'    => false,
		];
		$this->fake_translatewp( $state );

		$installer = $this->make_installer( static fn(): WP_Error => new WP_Error( 'disk', 'Disk full' ) );
		$result = $this->make_translatewp( $installer )->install_plugin();

		$this->assertWPError( $result );
		$this->assertSame( 'code_snippets_power_up_translatewp_install_failed', $result->get_error_code() );
		$this->assertStringContainsString( 'Disk full', $result->get_error_message() );
	}

	/**
	 * Without a package from WordPress.org, nothing is installed.
	 *
	 * @return void
	 */
	public function test_translatewp_install_needs_a_package(): void {
		$state = [
			'installed' => false,
			'active'    => false,
		];
		$this->fake_translatewp( $state );
		$called = false;

		$installer = $this->make_installer(
			static function () use ( &$called ): array {
				$called = true;
				return [ 'version' => '' ];
			}
		);

		$this->assertWPError( $this->make_translatewp( $installer, '' )->install_plugin() );
		$this->assertFalse( $called );
	}

	/**
	 * An installed TranslateWP is activated without downloading it again.
	 *
	 * @return void
	 */
	public function test_translatewp_install_skips_the_download_when_installed(): void {
		$state = [
			'installed' => true,
			'active'    => true,
		];
		$this->fake_translatewp( $state );
		$called = false;

		$installer = $this->make_installer(
			static function () use ( &$called ): array {
				$called = true;
				return [ 'version' => '' ];
			}
		);

		$this->assertTrue( $this->make_translatewp( $installer )->install_plugin() );
		$this->assertFalse( $called );
	}
}
