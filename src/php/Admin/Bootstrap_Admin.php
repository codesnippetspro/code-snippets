<?php

namespace Code_Snippets\Admin;

use Code_Snippets\Admin\Menus\Admin_Menu;
use Code_Snippets\Admin\Menus\Changelog_Menu;
use Code_Snippets\Admin\Menus\Edit_Menu;
use Code_Snippets\Admin\Menus\Stats\Stats_Menu;
use Code_Snippets\Admin\Menus\Import_Menu;
use Code_Snippets\Admin\Menus\Manage\Manage_Menu;
use Code_Snippets\Admin\Menus\Settings_Menu;
use Code_Snippets\Admin\Menus\Welcome_Menu;
use Code_Snippets\Client\Welcome_Client;
use Code_Snippets\Core\Upgrader;
use Code_Snippets\Model\Snippet;
use Code_Snippets\Utils\System_Info;
use DateTimeImmutable;
use DateTimeZone;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet_use_list;
use function Code_Snippets\get_snippets;
use function Code_Snippets\get_snippets_with_paused_public_source;
use function Code_Snippets\settle_paused_public_source;
use function Code_Snippets\Settings\are_settings_unified;
use function Code_Snippets\Utils\get_self_option;
use const Code_Snippets\CONTENT_USE_OPTION;
use const Code_Snippets\HIDDEN_SOURCE_OPTION;
use const Code_Snippets\PLUGIN_FILE;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * Functions which should only be run in the admin area.
 *
 * @package Code_Snippets
 */
class Bootstrap_Admin {

	/**
	 * User meta key listing the notices each user has dismissed.
	 *
	 * @var string
	 */
	private const DISMISSED_NOTICES_META_KEY = 'ignore_code_snippets_survey_message';

	/**
	 * Number of snippet names a notice lists before it gives a count instead.
	 */
	private const NOTICE_NAME_LIMIT = 5;

	/**
	 * Style handle carrying the colours of the notice about hidden code.
	 */
	private const HIDDEN_SOURCE_NOTICE_STYLE = 'code-snippets-hidden-source-notice';

	/**
	 * Action and nonce name of the form that settles paused display settings.
	 */
	public const PAUSED_SETTINGS_ACTION = 'code_snippets_paused_settings';

	/**
	 * Notice style that is rendered as the promotional banner above the plugin toolbar.
	 *
	 * @var string
	 */
	private const PROMO_BANNER_STYLE = 'promo';

	/**
	 * Admin_Menu class instances
	 *
	 * @var Admin_Menu[]
	 */
	public array $menus = [];

	/**
	 * Welcome_API class instance.
	 *
	 * @var Welcome_Client
	 */
	public Welcome_Client $welcome_client;

	/**
	 * Class constructor.
	 */
	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}

		$this->welcome_client = new Welcome_Client();
		new Notice_Filter();

		add_action( 'init', array( $this, 'load_classes' ), 11 );

		add_filter( 'mu_menu_items', array( $this, 'mu_menu_items' ) );
		add_filter( 'manage_sites_action_links', array( $this, 'add_sites_row_action' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( $this, 'plugin_action_links' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
		add_filter( 'debug_information', array( $this, 'debug_information' ) );
		add_action( 'admin_init', array( $this, 'handle_notice_dismissal' ) );
		add_action( 'code_snippets/admin/manage', array( $this, 'print_notices' ) );
		add_action( 'code_snippets/admin/manage', array( $this, 'print_snippet_settings_notice' ) );
		add_action( 'admin_notices', array( $this, 'print_snippet_settings_notice_elsewhere' ) );
		add_action( 'network_admin_notices', array( $this, 'print_snippet_settings_notice_elsewhere' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_hidden_source_notice_style' ) );
		add_action( 'code_snippets/admin/manage', array( $this, 'print_paused_settings_notice' ) );
		add_action( 'admin_notices', array( $this, 'print_paused_settings_notice_elsewhere' ) );
		add_action( 'network_admin_notices', array( $this, 'print_paused_settings_notice_elsewhere' ) );
		add_action( 'admin_post_' . self::PAUSED_SETTINGS_ACTION, array( $this, 'handle_paused_settings' ) );
	}

	/**
	 * Initialise classes
	 */
	public function load_classes() {
		$this->menus['manage'] = new Manage_Menu();
		$this->menus['edit'] = new Edit_Menu();
		$this->menus['stats'] = new Stats_Menu();
		$this->menus['import'] = new Import_Menu();

		if ( is_network_admin() === are_settings_unified() ) {
			$this->menus['settings'] = new Settings_Menu();
		}

		$this->menus['welcome'] = new Welcome_Menu( $this->welcome_client );
		$this->menus['changelog'] = new Changelog_Menu( $this->welcome_client );
	}

	/**
	 * Allow super admins to control site admin access to
	 * snippet admin menus
	 *
	 * Adds a checkbox to the *Settings > Network Settings*
	 * network admin menu
	 *
	 * @param array<string, string> $menu_items Current mu menu items.
	 *
	 * @return array<string, string> The modified mu menu items
	 *
	 * @since 1.7.1
	 */
	public function mu_menu_items( array $menu_items ): array {
		$menu_items['snippets'] = __( 'Snippets', 'code-snippets' );
		$menu_items['snippets_settings'] = __( 'Snippets &raquo; Settings', 'code-snippets' );

		return $menu_items;
	}

	/**
	 * Add a "Snippets" row action to the Network Sites table.
	 *
	 * @param array<string, string> $actions Existing row actions.
	 * @param int                   $site_id Current site ID.
	 *
	 * @return array<string, string>
	 */
	public function add_sites_row_action( array $actions, int $site_id ): array {
		if ( ! is_multisite() || ! current_user_can( code_snippets()->get_network_cap_name() ) ) {
			return $actions;
		}

		$menu_slug = code_snippets()->get_menu_slug();
		$actions['code_snippets'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( get_admin_url( $site_id, 'admin.php?page=' . $menu_slug ) ),
			esc_html__( 'Snippets', 'code-snippets' )
		);

		return $actions;
	}

	/**
	 * Modify the action links for this plugin.
	 *
	 * @param array<string> $actions     Existing plugin action links.
	 * @param string        $plugin_file The plugin the links are for.
	 *
	 * @return array<string> Modified plugin action links.
	 * @since 2.0.0
	 */
	public function plugin_action_links( array $actions, string $plugin_file ): array {
		if ( plugin_basename( PLUGIN_FILE ) !== $plugin_file ) {
			return $actions;
		}

		$format = '<a href="%1$s" title="%2$s">%3$s</a>';

		$actions = array_merge(
			[
				sprintf(
					$format,
					esc_url( code_snippets()->get_menu_url( 'settings' ) ),
					esc_attr__( 'Change plugin settings', 'code-snippets' ),
					esc_html__( 'Settings', 'code-snippets' )
				),
				sprintf(
					$format,
					esc_url( code_snippets()->get_menu_url() ),
					esc_attr__( 'Manage your existing snippets', 'code-snippets' ),
					esc_html__( 'Snippets', 'code-snippets' )
				),
			],
			$actions
		);

		if ( ! code_snippets()->licensing->is_licensed() ) {
			$actions[] = sprintf(
				'<a href="%1$s" title="%2$s" style="color: #d46f4d; font-weight: bold;" target="_blank">%3$s</a>',
				'https://snipco.de/JE2i',
				esc_attr__( 'Upgrade to Code Snippets Pro', 'code-snippets' ),
				esc_attr__( 'Upgrade to Pro', 'code-snippets' )
			);
		}
		return $actions;
	}

	/**
	 * Adds extra links related to the plugin
	 *
	 * @param array<string> $plugin_meta Existing plugin info links.
	 * @param string        $plugin_file The plugin the links are for.
	 *
	 * @return array<string> Modified plugin info links.
	 * @since 2.0.0
	 */
	public function plugin_row_meta( array $plugin_meta, string $plugin_file ): array {
		if ( plugin_basename( PLUGIN_FILE ) !== $plugin_file ) {
			return $plugin_meta;
		}

		$format = '<a href="%1$s" title="%2$s" target="_blank">%3$s</a>';

		return array_merge(
			$plugin_meta,
			array(
				sprintf(
					$format,
					'https://codesnippets.pro/support/',
					esc_attr__( 'Find out how to get support with Code Snippets', 'code-snippets' ),
					esc_html__( 'Docs and Support', 'code-snippets' )
				),
				sprintf(
					$format,
					'https://www.facebook.com/groups/codesnippetsplugin/',
					esc_attr__( 'Join our community on Facebook', 'code-snippets' ),
					esc_html__( 'Community', 'code-snippets' )
				),
			)
		);
	}

	/**
	 * Add Code Snippets information to Site Health information.
	 *
	 * @param array<string, array<string, mixed>> $info Current Site Health information.
	 *
	 * @return array<string, array<string, mixed>> Updated Site Health information.
	 * @author sc0ttkclark
	 */
	public function debug_information( array $info ): array {
		$fields = array();

		// build the debug information from snippet data.
		foreach ( get_snippets() as $snippet ) {
			$values = [ $snippet->scope_name ];
			$debug = [];

			if ( ! $snippet->active ) {
				continue;
			}

			if ( $snippet->name ) {
				$debug[] = 'name: ' . $snippet->name;
			}

			$debug[] = 'scope: ' . $snippet->scope;

			if ( $snippet->modified ) {
				/* translators: %s: formatted last modified date */
				$values[] = sprintf( __( 'Last modified %s', 'code-snippets' ), $snippet->format_modified( false ) );
				$debug[] = 'modified: ' . $snippet->modified;
			}

			if ( $snippet->tags ) {
				$values[] = $snippet->tags_list;
				$debug[] = 'tags: [' . $snippet->tags_list . ']';
			}

			$fields[ 'snippet-' . $snippet->id ] = [
				'label' => $snippet->display_name,
				'value' => implode( "\n | ", $values ),
				'debug' => implode( ', ', $debug ),
			];
		}

		$snippets_info = array(
			'label'      => __( 'Active Snippets', 'code-snippets' ),
			'show_count' => true,
			'fields'     => $fields,
		);

		// attempt to insert the new section right after the Inactive Plugins section.
		$index = array_search( 'wp-plugins-inactive', array_keys( $info ), true );

		if ( false === $index ) {
			$info['code-snippets'] = $snippets_info;
		} else {
			$info = array_merge(
				array_slice( $info, 0, $index + 1 ),
				[ 'code-snippets' => $snippets_info ],
				array_slice( $info, $index + 1 )
			);
		}

		return $info;
	}

	/**
	 * Record the dismissal of a notice for the current user, then return to the page without the dismissal parameters.
	 *
	 * @return void
	 */
	public function handle_notice_dismissal() {
		$meta_key = self::DISMISSED_NOTICES_META_KEY;

		if ( ! isset( $_GET[ $meta_key ], $_REQUEST['_wpnonce'] ) ||
		     ! wp_verify_nonce( sanitize_key( $_REQUEST['_wpnonce'] ), $meta_key ) ||
		     ! code_snippets()->current_user_can() ) {
			return;
		}

		add_user_meta( get_current_user_id(), $meta_key, sanitize_key( wp_unslash( $_GET[ $meta_key ] ) ) );

		wp_safe_redirect( remove_query_arg( [ $meta_key, '_wpnonce' ] ) );
		exit;
	}

	/**
	 * Build the query arguments that dismiss a notice for the current user.
	 *
	 * @param string $notice Notice key.
	 *
	 * @return array<string, string>
	 */
	private function get_notice_dismiss_args( string $notice ): array {
		return [
			self::DISMISSED_NOTICES_META_KEY => $notice,
			'_wpnonce'                       => wp_create_nonce( self::DISMISSED_NOTICES_META_KEY ),
		];
	}

	/**
	 * Build the URL that dismisses a notice for the current user.
	 *
	 * @param string $notice Notice key.
	 *
	 * @return string Unescaped URL.
	 */
	private function get_notice_dismiss_url( string $notice ): string {
		return add_query_arg( $this->get_notice_dismiss_args( $notice ) );
	}

	/**
	 * Determine whether banner text shows anything once its markup is removed.
	 *
	 * @param string $text Banner text.
	 *
	 * @return bool
	 */
	private static function has_visible_text( string $text ): bool {
		$plain = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );

		// A non-breaking space shows nothing, just like a regular one.
		return '' !== trim( str_replace( "\u{00A0}", ' ', $plain ) );
	}

	/**
	 * Determine which notice, if any, should be shown to the current user.
	 *
	 * A banner from the remote welcome feed is shown as the promotional banner while it is scheduled and has not been
	 * dismissed, using its short headline when the feed provides one and its full text otherwise. Otherwise, the
	 * survey notice is shown until it is dismissed.
	 *
	 * @param DateTimeImmutable|null $now Current time. Defaults to now.
	 *
	 * @return array{
	 *     key: string,
	 *     style: string,
	 *     label: string,
	 *     text: string,
	 *     secondary: string,
	 *     action_url: string,
	 *     action_label: string,
	 *     end_datetime: ?DateTimeImmutable
	 * }|null
	 */
	public function get_active_notice( ?DateTimeImmutable $now = null ): ?array {
		if ( apply_filters( 'code_snippets/hide_welcome_banner', false ) ) {
			return null;
		}

		$now = $now ?? new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$dismissed = get_user_meta( get_current_user_id(), self::DISMISSED_NOTICES_META_KEY, false );
		$welcome = $this->welcome_client->get_banner();
		$welcome_text = '' === ( $welcome['headline_free'] ?? '' ) ? ( $welcome['text_free'] ?? '' ) : $welcome['headline_free'];

		if ( ! empty( $welcome['key'] ) && ! in_array( $welcome['key'], $dismissed, true ) &&
		     self::has_visible_text( $welcome_text ) &&
		     ( empty( $welcome['start_datetime'] ) || $now >= $welcome['start_datetime'] ) &&
		     ( empty( $welcome['end_datetime'] ) || $now <= $welcome['end_datetime'] ) ) {
			return [
				'key'          => $welcome['key'],
				'style'        => self::PROMO_BANNER_STYLE,
				'label'        => $welcome['label'] ?? '',
				'text'         => $welcome_text,
				'secondary'    => $welcome['secondary_free'] ?? '',
				'action_url'   => $welcome['action_url_free'] ?? '',
				'action_label' => $welcome['action_label_free'] ?? '',
				'end_datetime' => $welcome['end_datetime'] ?? null,
			];
		}

		if ( ! in_array( 'survey', $dismissed, true ) && ! in_array( 'true', $dismissed, true ) ) {
			return [
				'key'          => 'survey',
				'style'        => '',
				'label'        => '',
				'text'         => __( "<strong>Have feedback on Code Snippets?</strong> Please take the time to answer a short survey on how you use this plugin and what you'd like to see changed or added in the future.", 'code-snippets' ),
				'secondary'    => '',
				'action_url'   => 'https://codesnippets.pro/survey/',
				'action_label' => __( 'Take the survey now', 'code-snippets' ),
				'end_datetime' => null,
			];
		}

		return null;
	}

	/**
	 * Add the details the store uses to tailor an offer to an action URL from the welcome feed.
	 *
	 * @param string $url Action URL from the feed.
	 *
	 * @return string Unescaped URL, or an empty string when the feed provides none.
	 */
	private function add_offer_query_args( string $url ): string {
		if ( '' === $url ) {
			return '';
		}

		return add_query_arg(
			[
				'cs_user' => code_snippets()->licensing->is_licensed() ? 'existing' : 'new',
				'plugin'  => 'pro' === System_Info::get_edition() ? 'cs_pro' : 'cs_core',
			],
			$url
		);
	}

	/**
	 * Limit remote banner HTML to links and basic emphasis, with links opening safely in a new tab.
	 *
	 * @param string $html Banner HTML from the welcome feed.
	 *
	 * @return string Sanitized HTML.
	 */
	private static function kses_promo_html( string $html ): string {
		$allowed_html = [
			'a'      => [ 'href' => true ],
			'strong' => [],
			'em'     => [],
			'br'     => [],
		];

		return preg_replace(
			'/<a href="([^"]*)">/',
			'<a href="$1" target="_blank" rel="noopener noreferrer">',
			wp_kses( $html, $allowed_html, [ 'https' ] )
		);
	}

	/**
	 * Retrieve the active promotional banner, prepared for the manage screen script.
	 *
	 * Only welcome feed banners are returned; the survey notice keeps the standard notice markup printed by
	 * print_notices().
	 *
	 * @param DateTimeImmutable|null $now Current time. Defaults to now.
	 *
	 * @return array{
	 *     key: string,
	 *     label: string,
	 *     text: string,
	 *     secondary: string,
	 *     actionUrl: string,
	 *     actionLabel: string,
	 *     endsAt: ?string,
	 *     dismissUrl: string,
	 *     dismissArgs: array<string, string>
	 * }|null
	 */
	public function get_promo_banner( ?DateTimeImmutable $now = null ): ?array {
		$notice = $this->get_active_notice( $now );

		if ( ! $notice || self::PROMO_BANNER_STYLE !== $notice['style'] ) {
			return null;
		}

		return [
			'key'         => $notice['key'],
			'label'       => sanitize_text_field( $notice['label'] ),
			'text'        => self::kses_promo_html( $notice['text'] ),
			'secondary'   => self::kses_promo_html( $notice['secondary'] ),
			'actionUrl'   => esc_url_raw( $this->add_offer_query_args( $notice['action_url'] ) ),
			'actionLabel' => sanitize_text_field( $notice['action_label'] ),
			'endsAt'      => $notice['end_datetime'] ? $notice['end_datetime']->format( DATE_ATOM ) : null,
			'dismissUrl'  => esc_url_raw( $this->get_notice_dismiss_url( $notice['key'] ) ),
			'dismissArgs' => $this->get_notice_dismiss_args( $notice['key'] ),
		];
	}

	/**
	 * Tell snippet managers about the changes that affect snippets their pages use.
	 *
	 * Nothing shows until pages use such snippets. The warning notice explains the changes; the danger notice below it
	 * names the snippets whose code pages tried to show while it was hidden. Each notice has its own dismissal, and comes
	 * back only when another snippet joins its list.
	 *
	 * @return void
	 */
	public function print_snippet_settings_notice() {
		$network = is_network_admin();

		if ( ! self::user_can_manage( $network ) ) {
			return;
		}

		$hidden = $this->get_still_hidden_snippets( $network );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		echo $this->get_settings_update_notice( $hidden, $network ), $this->get_hidden_source_notice( $hidden, $network );
	}

	/**
	 * Load the colours of the notice about hidden code on the screens where that notice prints.
	 *
	 * @param string $hook Hook name of the current admin screen.
	 *
	 * @return void
	 */
	public function enqueue_hidden_source_notice_style( string $hook ) {
		$network = is_network_admin();
		$manage_hooks = isset( $this->menus['manage'] ) ? $this->menus['manage']->get_hooknames() : [];

		if ( ! in_array( $hook, $manage_hooks, true ) && ! self::is_dashboard_or_plugins_screen() ) {
			return;
		}

		if ( ! self::user_can_manage( $network ) || '' === $this->get_hidden_source_notice( $this->get_still_hidden_snippets( $network ), $network ) ) {
			return;
		}

		wp_register_style( self::HIDDEN_SOURCE_NOTICE_STYLE, false, [], PLUGIN_VERSION );
		wp_enqueue_style( self::HIDDEN_SOURCE_NOTICE_STYLE );
		// WordPress colours links in notices with `div.notice a`, so the names need a more specific selector.
		wp_add_inline_style(
			self::HIDDEN_SOURCE_NOTICE_STYLE,
			'.code-snippets-hidden-source-notice p { color: #b32d2e; }' .
			' div.notice.code-snippets-hidden-source-notice .code-snippets-hidden-source-list a { color: #b32d2e; font-weight: 600; }'
		);
	}

	/**
	 * Build the start of the key under which a user's dismissal of one of these notices is kept.
	 *
	 * @param string $notice  Notice name.
	 * @param bool   $network Whether the network-wide snippets are meant.
	 *
	 * @return string
	 */
	private static function get_use_notice_key( string $notice, bool $network ): string {
		return sprintf( '%s-%s-', $notice, $network ? 'network-' . get_current_network_id() : get_current_blog_id() );
	}

	/**
	 * Determine whether the current user dismissed a notice.
	 *
	 * @param string $key Notice key.
	 *
	 * @return bool
	 */
	private static function is_notice_dismissed( string $key ): bool {
		return in_array( $key, get_user_meta( get_current_user_id(), self::DISMISSED_NOTICES_META_KEY, false ), true );
	}

	/**
	 * Load the listed snippets whose code is still hidden.
	 *
	 * @param bool $network Whether the network-wide snippets are meant.
	 *
	 * @return Snippet[]
	 */
	private function get_still_hidden_snippets( bool $network ): array {
		$ids = get_snippet_use_list( HIDDEN_SOURCE_OPTION, $network )['ids'];

		return array_filter(
			$ids ? get_snippets( $ids, $network ) : [],
			static function ( Snippet $snippet ): bool {
				return $snippet->id > 0 && ! $snippet->public_source && ! $snippet->trashed;
			}
		);
	}

	/**
	 * Build the warning notice: what changed for snippets that pages use.
	 *
	 * @param Snippet[] $hidden  Listed snippets whose code is still hidden.
	 * @param bool      $network Whether the network-wide snippets are meant.
	 *
	 * @return string Escaped markup, or an empty string when the notice has nothing to tell or was dismissed.
	 */
	private function get_settings_update_notice( array $hidden, bool $network ): string {
		$key = self::get_use_notice_key( 'content-use', $network ) . get_snippet_use_list( CONTENT_USE_OPTION, $network )['added'];

		if ( self::is_notice_dismissed( $key ) ) {
			return '';
		}

		$lead = $hidden ? sprintf(
			'<p>%s<br>%s<br>%s</p>',
			esc_html__( 'Snippet code is now only shown on your site when "Show this code publicly" is on.', 'code-snippets' ),
			esc_html__( 'It starts off for every snippet.', 'code-snippets' ),
			esc_html__( 'Turn it on for the ones you show with the source shortcode or block.', 'code-snippets' )
		) : '';
		$update = $this->get_settings_update_text( $network );

		if ( '' === $lead && '' === $update ) {
			return '';
		}

		return sprintf(
			'<div class="notice notice-warning code-snippets-notice code-snippets-snippet-settings-notice is-dismissible"><p><strong>%s</strong></p>%s%s<a href="%s" class="notice-dismiss"><span class="screen-reader-text">%s</span></a></div>',
			esc_html__( 'Important changes in Code Snippets: snippets shown with shortcodes or blocks', 'code-snippets' ),
			$lead,
			$update,
			esc_url( $this->get_notice_dismiss_url( $key ) ),
			esc_html__( 'Dismiss', 'code-snippets' )
		);
	}

	/**
	 * Build the part of the warning notice that explains how the update set the settings of the content snippets pages
	 * have shown since.
	 *
	 * @param bool $network Whether the network-wide snippets are meant.
	 *
	 * @return string Escaped markup, or an empty string when no page has shown such a snippet.
	 */
	private function get_settings_update_text( bool $network ): string {
		$changes = get_self_option( $network, Upgrader::SETTINGS_NOTICE_OPTION );
		$shown = get_snippet_use_list( CONTENT_USE_OPTION, $network )['ids'];

		if ( ! is_array( $changes ) || ! $shown ) {
			return '';
		}

		$lists = [
			/* translators: %s: list of snippet names */
			'run_php'            => __( '"Evaluate PHP code" turned on: %s', 'code-snippets' ),
			/* translators: %s: list of snippet names */
			'process_shortcodes' => __( '"Evaluate additional shortcode tags" turned on: %s', 'code-snippets' ),
			/* translators: %s: list of snippet names */
			'unchanged'          => __( 'Both left off: %s', 'code-snippets' ),
		];

		$items = '';

		foreach ( $lists as $list => $list_text ) {
			$ids = isset( $changes[ $list ] ) && is_array( $changes[ $list ] ) ? array_map( 'intval', $changes[ $list ] ) : [];
			$ids = array_values( array_intersect( $ids, $shown ) );
			$names = $ids ? $this->get_snippet_name_list( $ids, $network ) : '';

			if ( '' !== $names ) {
				$items .= '<li>' . sprintf( esc_html( $list_text ), $names ) . '</li>';
			}
		}

		if ( '' === $items ) {
			return '';
		}

		return sprintf(
			'<p>%s<br>%s</p><ul class="ul-disc">%s</ul><p><a href="%s">%s</a></p>',
			esc_html__( '"Evaluate PHP code" and "Evaluate additional shortcode tags" are now set per content snippet.', 'code-snippets' ),
			esc_html__( 'Your pages use these content snippets, and we set them from each snippet\'s code:', 'code-snippets' ),
			$items,
			esc_url( add_query_arg( 'type', 'html', code_snippets()->get_menu_url( 'manage', $network ? 'network' : 'admin' ) ) ),
			esc_html__( 'Review your content snippets', 'code-snippets' )
		);
	}

	/**
	 * Build the danger notice: the snippets whose code pages tried to show while it was hidden.
	 *
	 * @param Snippet[] $hidden  Listed snippets whose code is still hidden.
	 * @param bool      $network Whether the network-wide snippets are meant.
	 *
	 * @return string Escaped markup, or an empty string when no listed snippet is still hidden or the notice was
	 *                dismissed.
	 */
	private function get_hidden_source_notice( array $hidden, bool $network ): string {
		$key = self::get_use_notice_key( 'hidden-source', $network ) . get_snippet_use_list( HIDDEN_SOURCE_OPTION, $network )['added'];

		if ( ! $hidden || self::is_notice_dismissed( $key ) ) {
			return '';
		}

		return sprintf(
			'<div class="notice notice-error notice-alt code-snippets-notice code-snippets-hidden-source-notice is-dismissible"><p class="code-snippets-hidden-source-list"><strong>%s</strong> %s<br>%s</p><a href="%s" class="notice-dismiss"><span class="screen-reader-text">%s</span></a></div>',
			/* translators: Label in front of the sentence about snippets whose code is hidden. */
			esc_html__( 'Code Snippets:', 'code-snippets' ),
			sprintf(
				/* translators: %s: list of snippet names. The sentence follows the bold "Code Snippets:" label. */
				esc_html__( 'your pages tried to show the code of these snippets, and it is now hidden: %s.', 'code-snippets' ),
				$this->format_snippet_name_list( $hidden, $network )
			),
			esc_html__( 'Turn on "Show this code publicly" for the ones you want to show.', 'code-snippets' ),
			esc_url( $this->get_notice_dismiss_url( $key ) ),
			esc_html__( 'Dismiss', 'code-snippets' )
		);
	}

	/**
	 * Print the notice about the per-snippet settings on the Dashboard and Plugins screens as well.
	 *
	 * @return void
	 */
	public function print_snippet_settings_notice_elsewhere() {
		if ( self::is_dashboard_or_plugins_screen() ) {
			$this->print_snippet_settings_notice();
		}
	}

	/**
	 * Print the notice about paused display settings on the Dashboard and Plugins screens as well.
	 *
	 * @return void
	 */
	public function print_paused_settings_notice_elsewhere() {
		if ( self::is_dashboard_or_plugins_screen() ) {
			$this->print_paused_settings_notice();
		}
	}

	/**
	 * Determine whether the current user manages the site or network snippets.
	 *
	 * @param bool $network Whether network snippets are meant.
	 *
	 * @return bool
	 */
	private static function user_can_manage( bool $network ): bool {
		return $network ? code_snippets()->user_can_manage_network_snippets() : code_snippets()->current_user_can();
	}

	/**
	 * Determine whether the current screen is the Dashboard or the Plugins screen, of a site or the network.
	 *
	 * @return bool
	 */
	private static function is_dashboard_or_plugins_screen(): bool {
		$screen = get_current_screen();

		// The network admin names these screens dashboard-network and plugins-network.
		return $screen && in_array( preg_replace( '/-network$/', '', $screen->base ), [ 'dashboard', 'plugins' ], true );
	}

	/**
	 * Build a short list of linked snippet names: the first few, then how many more there are.
	 *
	 * @param int[] $ids     Snippet IDs.
	 * @param bool  $network Whether the snippets are network-wide.
	 *
	 * @return string Escaped markup, or an empty string when none of the snippets exist any more.
	 */
	private function get_snippet_name_list( array $ids, bool $network ): string {
		return $this->format_snippet_name_list( get_snippets( $ids, $network ), $network );
	}

	/**
	 * Build a short list of linked names for the given snippets: the first few, then how many more there are.
	 *
	 * @param Snippet[] $snippets Snippets to name.
	 * @param bool      $network  Whether the snippets are network-wide.
	 *
	 * @return string Escaped markup, or an empty string when there are no snippets.
	 */
	private function format_snippet_name_list( array $snippets, bool $network ): string {
		$snippets = array_filter(
			$snippets,
			static function ( Snippet $snippet ): bool {
				return $snippet->id > 0;
			}
		);
		$links = [];

		foreach ( array_slice( $snippets, 0, self::NOTICE_NAME_LIMIT ) as $snippet ) {
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( add_query_arg( 'id', $snippet->id, code_snippets()->get_menu_url( 'edit', $network ? 'network' : 'admin' ) ) ),
				esc_html( $snippet->display_name )
			);
		}

		$more = count( $snippets ) - count( $links );

		if ( 0 < $more ) {
			/* translators: %d: number of further snippets */
			$links[] = esc_html( sprintf( _n( '%d more', '%d more', $more, 'code-snippets' ), $more ) );
		}

		return implode( ', ', $links );
	}

	/**
	 * Tell snippet managers which snippets have "Show this code publicly" paused, with a way to settle them.
	 *
	 * @return void
	 */
	public function print_paused_settings_notice() {
		$network = is_network_admin();
		$paused = self::user_can_manage( $network ) ? get_snippets_with_paused_public_source( $network ) : [];

		if ( ! $paused ) {
			return;
		}

		echo '<div class="notice notice-warning code-snippets-notice code-snippets-paused-settings-notice"><p>';
		esc_html_e( 'These snippets were changed outside Code Snippets, so "Show this code publicly" is paused for them until you confirm it. Check that each one is a snippet you want to show before you confirm.', 'code-snippets' );
		echo '</p><ul class="ul-disc">';

		foreach ( $paused as $snippet ) {
			printf(
				'<li><a href="%s">%s</a></li>',
				esc_url( add_query_arg( 'id', $snippet->id, code_snippets()->get_menu_url( 'edit', $network ? 'network' : 'admin' ) ) ),
				esc_html( $snippet->display_name )
			);
		}

		printf( '</ul><form method="post" action="%s"><p>', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( self::PAUSED_SETTINGS_ACTION );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( self::PAUSED_SETTINGS_ACTION ) );
		printf( '<input type="hidden" name="network" value="%d">', (int) $network );

		foreach ( $paused as $snippet ) {
			printf( '<input type="hidden" name="snippet_ids[]" value="%d">', (int) $snippet->id );
		}

		printf(
			'<button type="submit" name="decision" value="confirm" class="button button-primary">%s</button> <button type="submit" name="decision" value="off" class="button">%s</button></p></form></div>',
			esc_html__( 'Confirm and show their code', 'code-snippets' ),
			esc_html__( 'Turn "Show this code publicly" off', 'code-snippets' )
		);
	}

	/**
	 * Settle the paused display settings a snippet manager confirmed or turned off.
	 *
	 * @return void
	 */
	public function handle_paused_settings() {
		check_admin_referer( self::PAUSED_SETTINGS_ACTION );
		$network = is_multisite() && ! empty( $_POST['network'] );

		if ( ! self::user_can_manage( $network ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these snippets.', 'code-snippets' ), '', [ 'response' => 403 ] );
		}

		$ids = array_map( 'absint', (array) wp_unslash( $_POST['snippet_ids'] ?? [] ) );
		$confirm = isset( $_POST['decision'] ) && 'confirm' === sanitize_key( wp_unslash( $_POST['decision'] ) );
		settle_paused_public_source( $ids, $confirm, $network );

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : code_snippets()->get_menu_url( 'manage', $network ? 'network' : 'admin' ) );
		exit;
	}

	/**
	 * Print the active notice, unless it is a promotional banner, which the manage screen script renders instead.
	 *
	 * @return void
	 */
	public function print_notices() {
		$notice = $this->get_active_notice();

		if ( ! $notice || self::PROMO_BANNER_STYLE === $notice['style'] ) {
			return;
		}

		printf(
			'<div class="banner notice notice-info code-snippets-notice code-snippets-%s-notice is-dismissible"><p>',
			esc_attr( sanitize_key( $notice['key'] ) )
		);

		echo wp_kses_post( $notice['text'] );

		printf(
			'<a href="%s" class="button button-secondary" target="_blank" rel="noopener noreferrer" style="margin-block: auto; margin-inline: .5em;">%s</a>',
			esc_url( $notice['action_url'] ),
			esc_html( $notice['action_label'] )
		);

		printf(
			'<a href="%s" class="notice-dismiss"><span class="screen-reader-text">%s</span></a>',
			esc_url( $this->get_notice_dismiss_url( $notice['key'] ) ),
			esc_html__( 'Dismiss', 'code-snippets' )
		);

		echo '</p></div>';
	}
}
