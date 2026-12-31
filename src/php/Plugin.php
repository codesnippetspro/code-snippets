<?php

namespace Code_Snippets;

use Code_Snippets\Admin\Bootstrap_Admin;
use Code_Snippets\Admin\Feedback_Error_Capture;
use Code_Snippets\Admin\Feedback_Panel;
use Code_Snippets\Admin\Menus\Manage\Manage_Menu;
use Code_Snippets\AI_Bridge\AI_Bridge;
use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Client\Docs_Client;
use Code_Snippets\Client\Feedback_Client;
use Code_Snippets\Controller\Cloud_Search_Controller;
use Code_Snippets\Core\DB;
use Code_Snippets\Core\Licensing;
use Code_Snippets\Core\Upgrader;
use Code_Snippets\Integration\Admin_Bar;
use Code_Snippets\Integration\Classic_Editor\MCE_Plugin;
use Code_Snippets\Integration\Evaluate_Content;
use Code_Snippets\Integration\Evaluate_Functions;
use Code_Snippets\Integration\Promotions\Promotion_Manager;
use Code_Snippets\Integration\Shortcodes;
use Code_Snippets\Model\Basic_Cloud_Connection;
use Code_Snippets\Model\Feedback_Connection;
use Code_Snippets\REST_API\Cloud\Cloud_Snippets_REST_Controller;
use Code_Snippets\REST_API\Feedback\Feedback_REST_Controller;
use Code_Snippets\REST_API\Import\File_Import_REST_Controller;
use Code_Snippets\REST_API\Import\Plugins_Import_REST_Controller;
use Code_Snippets\REST_API\Preferences\Demos_Seen_REST_Controller;
use Code_Snippets\REST_API\Preferences\Stats_View_Rest_Controller;
use Code_Snippets\REST_API\Preferences\Snippet_View_REST_Controller;
use Code_Snippets\REST_API\AI_Bridge\AI_Bridge_REST_Controller;
use Code_Snippets\REST_API\Power_Up\Power_Up_REST_Controller;
use Code_Snippets\REST_API\REST_Cache_Bypass;
use Code_Snippets\REST_API\Search\Search_REST_Controller;
use Code_Snippets\REST_API\Snippets\Recently_Active_REST_Controller;
use Code_Snippets\REST_API\Snippets\Snippets_REST_Controller;
use Code_Snippets\Search\Universal_Search;
use Code_Snippets\Power_Up\Power_Up;
use function Code_Snippets\Settings\are_settings_unified;

/**
 * The main plugin class
 *
 * @package Code_Snippets
 */
class Plugin {

	/**
	 * Current plugin version number
	 *
	 * @deprecated Use the PLUGIN_VERSION constant instead.
	 *
	 * @var string
	 */
	public string $version = PLUGIN_VERSION;

	/**
	 * Filesystem path to the main plugin file
	 *
	 * @deprecated Use the PLUGIN_FILE constant instead.
	 *
	 * @var string
	 */
	public string $file = PLUGIN_FILE;

	/**
	 * Database class
	 *
	 * @var DB
	 */
	public DB $db;

	/**
	 * Class for managing shortcodes.
	 *
	 * @var Shortcodes
	 */
	public Shortcodes $shortcodes;

	/**
	 * Administration area class
	 *
	 * @var Bootstrap_Admin
	 */
	public Bootstrap_Admin $admin;

	/**
	 * Handles licensing and plugin updates.
	 *
	 * @var Licensing
	 */
	public Licensing $licensing;

	/**
	 * Handles snippet handler registration.
	 *
	 * @var Flat_Files\Handler_Registry
	 */
	public Flat_Files\Handler_Registry $snippet_handler_registry;

	/**
	 * Instance of connection to Code Snippets Cloud.
	 *
	 * @var Basic_Cloud_Connection
	 */
	public Basic_Cloud_Connection $cloud_connection;

	/**
	 * Connection to a person's own AI app through the YOLO plugin.
	 *
	 * @var AI_Bridge
	 */
	public AI_Bridge $ai_bridge;

	/**
	 * The Power up panel on the Snippets screen.
	 *
	 * @var Power_Up
	 */
	public Power_Up $power_up;

	/**
	 * Class constructor
	 */
	public function __construct() {
		wp_cache_add_global_groups( CACHE_GROUP );
		add_action( 'allowed_redirect_hosts', [ $this, 'allow_code_snippets_redirect' ] );
	}

	/**
	 * Load the plugin utilities.
	 */
	private function load_utilities() {
		require_once __DIR__ . '/Utils/editor.php';
		require_once __DIR__ . '/Utils/options.php';
		require_once __DIR__ . '/Utils/requests.php';
		require_once __DIR__ . '/Settings/settings.php';
		require_once __DIR__ . '/snippet-ops.php';
		require_once __DIR__ . '/API/functions.php';
	}

	/**
	 * Load only what removing the plugin's data needs, without running snippets or upgrades.
	 *
	 * @return void
	 */
	public function load_for_uninstall() {
		$this->load_utilities();
		$this->db = new DB();
	}

	/**
	 * Initialize the plugin and load all necessary classes.
	 */
	public function load_plugin() {
		$this->load_utilities();

		$this->db = new DB();
		$this->licensing = new Licensing();

		$this->cloud_connection = new Basic_Cloud_Connection();
		$this->ai_bridge = new AI_Bridge();
		$this->power_up = new Power_Up( $this->ai_bridge );

		Crash_Recorder::register();
		new Evaluate_Content( $this->db );
		new Evaluate_Functions( $this->db );

		$this->shortcodes = new Shortcodes();

		if ( is_admin() ) {
			$this->admin = new Bootstrap_Admin();
			new Promotion_Manager();
			new Feedback_Error_Capture( new Feedback_Panel() );
		}

		new MCE_Plugin();
		new Upgrader( PLUGIN_VERSION, $this->db );
		new Admin_Bar();

		$this->init_snippet_files();

		add_action( 'rest_api_init', [ $this, 'init_rest_api' ], 1 );
	}

	/**
	 * Load REST API controller classes when serving REST API requests.
	 *
	 * @return void
	 */
	public function init_rest_api() {
		$cloud_search = new Cloud_Search_Controller( $this->cloud_connection );

		new REST_Cache_Bypass();

		new Snippets_REST_Controller();
		new Recently_Active_REST_Controller();

		new Snippet_View_REST_Controller();
		new Stats_View_Rest_Controller();
		new Demos_Seen_REST_Controller();

		new Plugins_Import_REST_Controller();
		new File_Import_REST_Controller();

		new Cloud_Snippets_REST_Controller( $cloud_search );

		new Feedback_REST_Controller( new Feedback_Client( new Feedback_Connection() ) );

		new Search_REST_Controller( new Universal_Search( $cloud_search, new Docs_Client() ) );

		new AI_Bridge_REST_Controller( $this->ai_bridge );
		new Power_Up_REST_Controller( $this->power_up );
	}

	/**
	 * Initializes the snippet files component.
	 *
	 * @return void
	 */
	private function init_snippet_files() {
		$this->snippet_handler_registry = new Flat_Files\Handler_Registry(
			[
				'php'  => new Flat_Files\Handlers\Functions_Snippet_Handler(),
				'html' => new Flat_Files\Handlers\Content_Snippet_Handler(),
			]
		);

		$fs = new Flat_Files\WP_Filesystem_Adapter();
		$config_repo = new Flat_Files\Flat_File_Config_Repository( $fs );

		$snippet_files = new Flat_Files\Snippet_Files( $this->snippet_handler_registry, $fs, $config_repo );
		$snippet_files->register_hooks();
	}

	/**
	 * Determine whether the menu is full or compact.
	 *
	 * @return bool
	 */
	public function is_compact_menu(): bool {
		return ! is_network_admin() && apply_filters( 'code_snippets_compact_menu', false );
	}

	/**
	 * Fetch the admin menu slug for a menu.
	 *
	 * @param string $menu Name of menu to retrieve the slug for.
	 *
	 * @return string The menu's slug.
	 */
	public function get_menu_slug( string $menu = '' ): string {
		$add = [ 'single', 'add', 'add-new', 'add-snippet', 'new-snippet', 'add-new-snippet' ];
		$edit = [ 'edit', 'edit-snippet' ];
		$import = [ 'import', 'import-snippets', 'import-code-snippets' ];
		$settings = [ 'settings', 'snippets-settings' ];
		$cloud = [ 'cloud', 'cloud-snippets' ];
		$stats = [ 'stats', 'code-snippets-stats' ];
		$welcome = [ 'welcome', 'code-snippets-welcome', 'getting-started', 'code-snippets' ];

		if ( in_array( $menu, $edit, true ) ) {
			return 'edit-snippet';
		} elseif ( in_array( $menu, $add, true ) ) {
			return 'add-snippet';
		} elseif ( in_array( $menu, $import, true ) ) {
			return 'import-code-snippets';
		} elseif ( in_array( $menu, $settings, true ) ) {
			return 'snippets-settings';
		} elseif ( in_array( $menu, $cloud, true ) ) {
			return 'snippets&subpage=cloud-community';
		} elseif ( in_array( $menu, $stats, true ) ) {
			return 'code-snippets-stats';
		} elseif ( in_array( $menu, [ 'changelog', 'code-snippets-changelog' ], true ) ) {
			return 'code-snippets-changelog';
		} elseif ( in_array( $menu, $welcome, true ) ) {
			return 'code-snippets-welcome';
		} else {
			return 'snippets';
		}
	}

	/**
	 * Fetch the URL to a snippets admin menu.
	 *
	 * @param string $menu    Name of menu to retrieve the URL to.
	 * @param string $context URL scheme to use.
	 *
	 * @return string The menu's URL.
	 */
	public function get_menu_url( string $menu = '', string $context = 'self' ): string {
		$slug = $this->get_menu_slug( $menu );

		if ( $this->is_compact_menu() && 'network' !== $context ) {
			$base_slug = $this->get_menu_slug();
			$url = 'tools.php?page=' . $base_slug;

			if ( $slug !== $base_slug ) {
				$url .= '&sub=' . $slug;
			}
		} else {
			$url = 'admin.php?page=' . $slug;
		}

		if ( 'snippets-settings' === $slug && are_settings_unified() ) {
			return network_admin_url( $url );
		}

		switch ( $context ) {
			case 'network':
				return network_admin_url( $url );

			case 'admin':
				return admin_url( $url );

			default:
				return self_admin_url( $url );
		}
	}

	/**
	 * Allow redirecting to the Code Snippets site.
	 *
	 * @param string[] $hosts Allowed hosts.
	 *
	 * @return array Modified allowed hosts.
	 */
	public function allow_code_snippets_redirect( array $hosts ): array {
		$hosts[] = 'codesnippets.pro';
		$hosts[] = 'snipco.de';
		return $hosts;
	}

	/**
	 * Determine whether the current user can perform actions on snippets.
	 *
	 * @return bool Whether the current user has the required capability.
	 *
	 * @since 2.8.6
	 */
	public function current_user_can(): bool {
		return current_user_can( $this->get_cap() );
	}

	/**
	 * Retrieve the name of the capability required to manage sub-site snippets.
	 *
	 * @return string
	 */
	public function get_cap_name(): string {
		return apply_filters( 'code_snippets_cap', 'manage_options' );
	}

	/**
	 * Retrieve the name of the capability required to manage network snippets.
	 *
	 * @return string
	 */
	public function get_network_cap_name(): string {
		return apply_filters( 'code_snippets_network_cap', 'manage_network_options' );
	}

	/**
	 * Determine if a subsite user menu is enabled via *Network Settings > Enable administration menus*.
	 *
	 * @return bool
	 */
	public function is_subsite_menu_enabled(): bool {
		if ( ! is_multisite() ) {
			return true;
		}

		$menu_perms = get_site_option( 'menu_items', array() );
		return ! empty( $menu_perms['snippets'] );
	}

	/**
	 * Determine if the current user should have the network snippets capability.
	 *
	 * @return bool
	 */
	public function user_can_manage_network_snippets(): bool {
		return is_super_admin() || current_user_can( $this->get_network_cap_name() );
	}

	/**
	 * Determine if a given user has the capability to manage snippets at the given scope.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $network Whether to check for network snippets.
	 *
	 * @return bool
	 */
	public function user_can_manage_snippets( int $user_id, bool $network = false ): bool {
		if ( $network || ( is_multisite() && ! $this->is_subsite_menu_enabled() ) ) {
			return is_super_admin( $user_id ) || user_can( $user_id, $this->get_network_cap_name() );
		}

		return user_can( $user_id, $this->get_cap_name() );
	}

	/**
	 * Get the required capability to perform a certain action on snippets.
	 * Does not check if the user has this capability or not.
	 *
	 * If multisite, adjusts the capability based on whether the user is viewing
	 * the network dashboard or a subsite and whether the menu is enabled for subsites.
	 *
	 * @return string The capability required to manage snippets.
	 *
	 * @since 2.0
	 */
	public function get_cap(): string {
		return is_multisite() && ( is_network_admin() || ! $this->is_subsite_menu_enabled() )
			? $this->get_network_cap_name()
			: $this->get_cap_name();
	}

	/**
	 * Localize a plugin script to provide the CODE_SNIPPETS object.
	 *
	 * @param string $handle Script handle.
	 *
	 * @return void
	 */
	public function localize_script( string $handle ) {
		wp_localize_script(
			$handle,
			'CODE_SNIPPETS',
			[
				'debug'              => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'isLicensed'         => $this->licensing->is_licensed(),
				'safeModeRequested'  => Evaluate_Functions::is_safe_mode_query_var_set() && $this->current_user_can(),
				'isCloudConnected'   => $this->cloud_connection->is_authenticated(),
				'hideUpsell'         => Settings\get_setting( 'general', 'hide_upgrade_menu' ),
				'snippetView'        => Snippet_View_REST_Controller::get_snippet_view(),
				'statsChartViews'    => Stats_View_Rest_Controller::get_stats_chart_views(),
				'demosSeen'          => Demos_Seen_REST_Controller::get_demos_seen(),
				'restAPI'            => [
					'base'           => esc_url_raw( rest_url() ),
					'snippets'       => esc_url_raw( rest_url( Snippets_REST_Controller::get_base_route() ) ),
					'recentlyActive' => esc_url_raw( rest_url( Recently_Active_REST_Controller::get_base_route() ) ),
					'snippetView'    => esc_url_raw( rest_url( Snippet_View_REST_Controller::get_base_route() ) ),
					'statsView'      => esc_url_raw( rest_url( Stats_View_Rest_Controller::get_base_route() ) ),
					'demosSeen'      => esc_url_raw( rest_url( Demos_Seen_REST_Controller::get_base_route() ) ),
					'importPlugins'  => esc_url_raw( rest_url( Plugins_Import_REST_Controller::get_base_route() ) ),
					'importFiles'    => esc_url_raw( rest_url( File_Import_REST_Controller::get_base_route() ) ),
					'nonce'          => wp_create_nonce( 'wp_rest' ),
					'cloud'          => [
						'token'    => $this->cloud_connection->get_local_token(),
						'snippets' => esc_url_raw( rest_url( Cloud_Snippets_REST_Controller::get_base_route() ) ),
					],
					'search'         => esc_url_raw( rest_url( Search_REST_Controller::get_base_route() ) ),
					'aiBridge'       => esc_url_raw( rest_url( AI_Bridge_REST_Controller::get_base_route() ) ),
					'powerUp'        => esc_url_raw( rest_url( Power_Up_REST_Controller::get_base_route() ) ),
				],
				'urls'               => [
					'plugin'    => esc_url_raw( plugins_url( '', PLUGIN_FILE ) ),
					'manage'    => esc_url_raw( $this->get_menu_url() ),
					'edit'      => esc_url_raw( $this->get_menu_url( 'edit' ) ),
					'addNew'    => esc_url_raw( $this->get_menu_url( 'add' ) ),
					'stats'     => esc_url_raw( $this->get_menu_url( 'stats' ) ),
					'changelog' => esc_url_raw( $this->get_menu_url( 'changelog' ) ),
					'welcome'   => esc_url_raw( $this->get_menu_url( 'welcome' ) ),
					'import'    => esc_url_raw( $this->get_menu_url( 'import' ) ),
					'cloud'     => esc_url_raw( $this->cloud_connection->get_base_url() ),
					'demoReset' => esc_url_raw( Manage_Menu::get_demo_reset_url() ),
					'settings'  => ! are_settings_unified() || is_super_admin()
						? esc_url_raw( $this->get_menu_url( 'settings' ) )
						: null,
				],
			]
		);
	}
}
