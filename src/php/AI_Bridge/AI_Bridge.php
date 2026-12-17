<?php

namespace Code_Snippets\AI_Bridge;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Settings\Upgrader_Package_Installer;
use WP_Error;
use WP_Screen;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;

/**
 * Connects a person's own AI app to this site through the YOLO plugin.
 *
 * Code Snippets owns the "Connect your AI" button and sidebar. What they show
 * about YOLO comes from YOLO's public PHP API (YOLO 1.0 and later, see
 * `Yolo_Api`). When YOLO is missing, inactive or too old for that API, the
 * sidebar offers setup or an update instead.
 *
 * Trust model: the only remote requests are YOLO's release manifest and
 * package, fetched when a user with the `install_plugins` capability clicks
 * install and confirms. The package is verified against YOLO's signed release
 * before WordPress core's plugin upgrader installs it.
 *
 * @package Code_Snippets
 */
class AI_Bridge {

	/**
	 * Plugin file of YOLO, relative to the plugins directory.
	 */
	public const PLUGIN_BASENAME = 'yolop/yolop.php';

	/**
	 * Text domain of YOLO, used to find it under another folder name.
	 */
	private const PLUGIN_TEXT_DOMAIN = 'yolop';

	/**
	 * First YOLO release that saves and switches on snippets through this plugin's API, rather than only reading them.
	 */
	private const SNIPPET_WRITING_VERSION = '1.0.1';

	/**
	 * YOLO's website, home of its docs and extensions.
	 */
	public const HOMEPAGE_URL = 'https://yolo.rocks/';

	/**
	 * Where people can download the current YOLO release themselves.
	 */
	public const DOWNLOAD_URL = 'https://yolo-plugin.cloud/download/yolo';

	/**
	 * Host named when telling people where YOLO is downloaded from.
	 */
	public const DOWNLOAD_HOST = 'yolo-plugin.cloud';

	/**
	 * Admin action, and nonce action, of YOLO's own "Connect to YOLO Cloud" button, which sends the person to YOLO Cloud
	 * to approve the connection.
	 */
	private const CLOUD_CONNECT_ACTION = 'yolop_cloud_connect';

	/**
	 * Connection states, from least to most connected.
	 */
	public const STATE_NOT_INSTALLED = 'not_installed';
	public const STATE_INACTIVE = 'inactive';
	public const STATE_NEEDS_UPDATE = 'needs_update';
	public const STATE_NOT_CONNECTED = 'not_connected';
	public const STATE_CONNECTED = 'connected';

	/**
	 * Most recent changes shown in the sidebar.
	 */
	private const ACTIVITY_LIMIT = 3;

	/**
	 * How recently an app must have called the site to count as working now, in seconds.
	 */
	private const LIVE_WINDOW = 15 * MINUTE_IN_SECONDS;

	/**
	 * Format of the ID YOLO gives each change.
	 */
	private const OP_ID_PATTERN = '/^[a-f0-9]{32}$/';

	/**
	 * Memoised plugin state for this request.
	 *
	 * @var array{installed: bool, active: bool, basename: string|null}|null
	 */
	private ?array $plugin_state = null;

	/**
	 * Memoised answer of YOLO's connection status for this request.
	 *
	 * @var array<string, mixed>|WP_Error|null
	 */
	private $status = null;

	/**
	 * Release downloader.
	 *
	 * @var Yolo_Release
	 */
	private Yolo_Release $release;

	/**
	 * YOLO's public PHP API.
	 *
	 * @var Yolo_Api
	 */
	private Yolo_Api $api;

	/**
	 * Class constructor.
	 *
	 * @param Yolo_Release|null $release Release downloader.
	 * @param Yolo_Api|null     $api     YOLO's public PHP API.
	 */
	public function __construct( ?Yolo_Release $release = null, ?Yolo_Api $api = null ) {
		$this->release = $release ?? new Yolo_Release();
		$this->api = $api ?? new Yolo_Api();
		add_filter( 'yolop_show_first_run_notice', [ $this, 'filter_first_run_notice' ], 10, 2 );
	}

	/**
	 * Locate YOLO and whether it is active.
	 *
	 * @return array{installed: bool, active: bool, basename: string|null, version: string}
	 */
	public function get_plugin_state(): array {
		if ( null !== $this->plugin_state ) {
			return $this->plugin_state;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$basename = null;
		$plugins = get_plugins();

		if ( isset( $plugins[ self::PLUGIN_BASENAME ] ) ) {
			$basename = self::PLUGIN_BASENAME;
		} else {
			foreach ( $plugins as $plugin_file => $data ) {
				if ( isset( $data['TextDomain'] ) && self::PLUGIN_TEXT_DOMAIN === $data['TextDomain'] ) {
					$basename = $plugin_file;
					break;
				}
			}
		}

		$state = [
			'installed' => null !== $basename,
			'active'    => null !== $basename && is_plugin_active( $basename ),
			'basename'  => $basename,
			'version'   => null !== $basename ? (string) ( $plugins[ $basename ]['Version'] ?? '' ) : '',
		];

		/**
		 * Filters where YOLO was found, whether it is active and its version.
		 *
		 * @param array{installed: bool, active: bool, basename: string|null, version: string} $state Detected plugin state.
		 */
		$filtered = apply_filters( 'code_snippets/ai_bridge/plugin_state', $state );

		if ( is_array( $filtered ) ) {
			$state = [
				'installed' => ! empty( $filtered['installed'] ),
				'active'    => ! empty( $filtered['installed'] ) && ! empty( $filtered['active'] ),
				'basename'  => isset( $filtered['basename'] ) && is_string( $filtered['basename'] ) ? $filtered['basename'] : $basename,
				'version'   => isset( $filtered['version'] ) && is_string( $filtered['version'] ) ? $filtered['version'] : $state['version'],
			];
		}

		$this->plugin_state = $state;
		return $state;
	}

	/**
	 * Forget the memoised plugin state, after installing or activating YOLO.
	 *
	 * @return void
	 */
	public function flush_plugin_state(): void {
		$this->plugin_state = null;
		$this->status = null;
	}

	/**
	 * Whether the current user should see the "Connect your AI" button.
	 *
	 * YOLO is set up per site and its screens need `manage_options`, so the
	 * button is not shown in the network admin or to other users.
	 *
	 * @return bool
	 */
	public function is_visible(): bool {
		$allowed = current_user_can( 'manage_options' ) && code_snippets()->current_user_can() && ! is_network_admin();

		/**
		 * Filters whether the "Connect your AI" button is shown on the Snippets screen. It is shown by default, except
		 * when `CODE_SNIPPETS_PRO` is true; everything behind it stays loaded either way.
		 *
		 * The button is never shown to a user without `manage_options`, whom YOLO would refuse, or without the Code
		 * Snippets capability.
		 *
		 * @param bool $visible Whether the button is shown.
		 */
		return $allowed && apply_filters( 'code_snippets/ai_bridge/show_button', ! $this->is_pro_edition() );
	}

	/**
	 * Whether this is the Pro edition of the plugin.
	 *
	 * @return bool
	 */
	protected function is_pro_edition(): bool {
		return defined( 'CODE_SNIPPETS_PRO' ) && CODE_SNIPPETS_PRO;
	}

	/**
	 * Hide YOLO's own first-run notice where the "Connect your AI" button already offers setup.
	 *
	 * @param mixed $show   Whether YOLO shows its notice.
	 * @param mixed $screen Current admin screen.
	 *
	 * @return mixed
	 */
	public function filter_first_run_notice( $show, $screen ) {
		$manage_menu = code_snippets()->admin->menus['manage'] ?? null;

		if ( ! $screen instanceof WP_Screen || ! $manage_menu || ! $this->is_visible() ) {
			return $show;
		}

		return in_array( $screen->id, $manage_menu->get_hooknames(), true ) ? false : $show;
	}

	/**
	 * Whether YOLO is active, with a PHP API this plugin can read.
	 *
	 * @return bool
	 */
	private function has_api(): bool {
		return $this->get_plugin_state()['active'] && $this->api->is_available();
	}

	/**
	 * YOLO's connection status, read once per request.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function read_status() {
		if ( null === $this->status ) {
			$this->status = $this->has_api()
				? $this->api->get_connection_status()
				: new WP_Error( 'code_snippets_yolo_api_unavailable', '' );
		}

		return $this->status;
	}

	/**
	 * An address from YOLO that is safe to show: only one under this site's content folder, such as an app's logo.
	 *
	 * @param mixed $url Address from YOLO.
	 *
	 * @return string
	 */
	private static function local_content_url( $url ): string {
		return is_string( $url ) && 0 === strpos( $url, content_url() . '/' ) ? esc_url_raw( $url, [ 'http', 'https' ] ) : '';
	}

	/**
	 * An address from YOLO that is safe to link to: only one in this site's admin.
	 *
	 * @param mixed $url Address from YOLO.
	 *
	 * @return string
	 */
	private static function local_admin_url( $url ): string {
		return is_string( $url ) && 0 === strpos( $url, admin_url() ) ? esc_url_raw( $url, [ 'http', 'https' ] ) : '';
	}

	/**
	 * A time from YOLO as an ISO 8601 date, or an empty string.
	 *
	 * @param mixed $time Time from YOLO.
	 *
	 * @return string
	 */
	private static function to_iso( $time ): string {
		$timestamp = is_string( $time ) && '' !== $time ? strtotime( $time ) : false;
		return $timestamp ? gmdate( 'c', $timestamp ) : '';
	}

	/**
	 * Retrieve whether a person's own AI app is connected through YOLO, and which.
	 *
	 * @return array{connected: bool, agent_label: string, app: string}
	 */
	public function get_status(): array {
		$status = $this->read_status();

		if ( is_wp_error( $status ) ) {
			return [
				'connected'   => false,
				'agent_label' => '',
				'app'         => '',
			];
		}

		$latest = is_array( $status['latest'] ?? null ) ? $status['latest'] : [];

		return [
			'connected'   => ! empty( $status['connected'] ),
			'agent_label' => sanitize_text_field( (string) ( $latest['name'] ?? '' ) ),
			'app'         => sanitize_key( (string) ( $latest['app'] ?? '' ) ),
		];
	}

	/**
	 * The AI connections that work today: how many have been used, how many are waiting for their first use, and the
	 * one used last.
	 *
	 * @return array{total: int, waiting: int, latest: array{label: string, app: string, logo: string, last_seen: string, live: bool}|null}
	 */
	public function get_connections(): array {
		$status = $this->read_status();
		$connections = [
			'total'   => 0,
			'waiting' => 0,
			'latest'  => null,
		];

		if ( is_wp_error( $status ) ) {
			return $connections;
		}

		$connections['total'] = (int) ( $status['connections'] ?? 0 );
		$connections['waiting'] = (int) ( $status['waiting'] ?? 0 );
		$latest = is_array( $status['latest'] ?? null ) ? $status['latest'] : [];

		if ( ! empty( $latest['name'] ) ) {
			$last_seen = self::to_iso( $latest['last_used'] ?? '' );

			$connections['latest'] = [
				'label'     => sanitize_text_field( (string) $latest['name'] ),
				'app'       => sanitize_key( (string) ( $latest['app'] ?? '' ) ),
				'logo'      => self::local_content_url( $latest['logo'] ?? '' ),
				'last_seen' => $last_seen,
				'live'      => '' !== $last_seen && time() - strtotime( $last_seen ) <= self::LIVE_WINDOW,
			];
		}

		return $connections;
	}

	/**
	 * Address an AI app connects to.
	 *
	 * @return string
	 */
	public function get_mcp_url(): string {
		$status = $this->read_status();
		$url = is_array( $status ) ? ( $status['mcp_url'] ?? '' ) : '';

		return is_string( $url ) ? esc_url_raw( $url, [ 'http', 'https' ] ) : '';
	}

	/**
	 * Why YOLO won't undo a change from here, in words for the person.
	 *
	 * @param string $reason   YOLO's reason code.
	 * @param string $fallback YOLO's own words, for a reason this plugin does not know.
	 *
	 * @return string
	 */
	private static function describe_undo_refusal( string $reason, string $fallback ): string {
		$reasons = [
			'undone'         => __( 'This change has already been undone.', 'code-snippets' ),
			'changed_since'  => __( 'Something this change touched was changed again later. Undoing it would throw that away.', 'code-snippets' ),
			'network_admin'  => __( 'On a WordPress network, only a network admin can undo this change.', 'code-snippets' ),
			'big_table'      => __( 'Undoing this deletes a large database table. Ask your AI to undo it: YOLO takes a backup and asks for your approval first.', 'code-snippets' ),
			'network_shared' => __( 'This code runs on every site of the network. Undo it on the main site.', 'code-snippets' ),
			'protected'      => __( 'Protect mode locks this. To undo it, lift the lock in YOLO → Protect first.', 'code-snippets' ),
			'theme_in_use'   => __( 'This theme is in use. Switch to another theme first.', 'code-snippets' ),
			'theme_gone'     => __( 'The theme the site used before is no longer installed.', 'code-snippets' ),
			'not_found'      => __( 'YOLO has no saved copy of this change any more.', 'code-snippets' ),
		];

		return $reasons[ $reason ] ?? sanitize_text_field( $fallback );
	}

	/**
	 * Retrieve the most recent changes AI apps made through YOLO, newest first, each with whether it can be undone here.
	 *
	 * @return array<int, array{opId: string, summary: string, app: string, agent: string, time: string, undone: bool, canUndo: bool, reason: string}>
	 */
	public function get_activity(): array {
		$activity = $this->has_api() ? $this->api->get_recent_activity( self::ACTIVITY_LIMIT ) : [];
		$changes = [];

		foreach ( is_array( $activity ) ? $activity : [] as $change ) {
			$op_id = is_array( $change ) && isset( $change['op_id'] ) ? (string) $change['op_id'] : '';

			if ( ! preg_match( self::OP_ID_PATTERN, $op_id ) || empty( $change['summary'] ) ) {
				continue;
			}

			$app = is_array( $change['app'] ?? null ) ? $change['app'] : [];
			$can_undo = ! empty( $change['can_undo'] );
			$undone = ! empty( $change['undone'] );

			$changes[] = [
				'opId'    => $op_id,
				'summary' => sanitize_text_field( (string) $change['summary'] ),
				'app'     => sanitize_key( (string) ( $app['app'] ?? '' ) ),
				'agent'   => sanitize_text_field( (string) ( $app['name'] ?? '' ) ),
				'time'    => self::to_iso( $change['time'] ?? '' ),
				'undone'  => $undone,
				'canUndo' => $can_undo,
				'reason'  => $can_undo || $undone ? '' : self::describe_undo_refusal( (string) ( $change['reason'] ?? '' ), (string) ( $change['reason_text'] ?? '' ) ),
			];
		}

		return $changes;
	}

	/**
	 * Undo one change made through YOLO.
	 *
	 * Callers must verify the `manage_options` capability and their nonce; YOLO checks the user again.
	 *
	 * @param string $op_id ID of the change.
	 *
	 * @return array{notes: string[]}|WP_Error
	 */
	public function undo_change( string $op_id ) {
		if ( ! preg_match( self::OP_ID_PATTERN, $op_id ) ) {
			return new WP_Error( 'code_snippets_ai_bridge_unknown_change', __( 'YOLO has no saved copy of this change any more.', 'code-snippets' ), [ 'status' => 400 ] );
		}

		if ( ! $this->has_api() ) {
			return new WP_Error( 'code_snippets_yolo_api_unavailable', __( 'This version of YOLO cannot be read by Code Snippets. Update YOLO.', 'code-snippets' ), [ 'status' => 409 ] );
		}

		$result = $this->api->undo_change( $op_id );
		$this->status = null;

		if ( is_wp_error( $result ) ) {
			$reasons = [
				'yolop_undo_conflict'  => 'changed_since',
				'yolop_already_undone' => 'undone',
				'yolop_op_not_found'   => 'not_found',
			];

			$code = (string) $result->get_error_code();
			$data = $result->get_error_data();

			return new WP_Error(
				$code,
				self::describe_undo_refusal( $reasons[ $code ] ?? '', wp_strip_all_tags( $result->get_error_message() ) ),
				[ 'status' => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500 ]
			);
		}

		$notes = array_filter( (array) ( $result['notes'] ?? [] ), 'is_string' );

		return [ 'notes' => array_values( array_map( 'sanitize_text_field', $notes ) ) ];
	}

	/**
	 * Whether app sign-in works on this site, and where YOLO's own setup starts for each app.
	 *
	 * @return array{signin: array{available: bool, reason: string, fixUrl: string}, setupUrls: array<string, string>}
	 */
	public function get_setup(): array {
		$setup = [
			'signin'    => [
				'available' => true,
				'reason'    => '',
				'fixUrl'    => '',
			],
			'setupUrls' => [],
		];

		$steps = $this->has_api() ? $this->api->get_setup_steps() : null;

		if ( ! is_array( $steps ) ) {
			return $setup;
		}

		$signin = is_array( $steps['signin'] ?? null ) ? $steps['signin'] : [];
		$reasons = [
			'permalinks'   => __( 'Signing in from an AI app needs pretty permalinks. Change them in Settings → Permalinks.', 'code-snippets' ),
			'not_public'   => __( 'This site isn’t on the public internet, so an AI app can’t sign in to it. Use YOLO’s setup to connect with a key instead.', 'code-snippets' ),
			'switched_off' => __( 'Signing in from an AI app is switched off in YOLO’s settings.', 'code-snippets' ),
		];

		if ( isset( $signin['available'] ) && ! $signin['available'] ) {
			$reason = (string) ( $signin['reason'] ?? '' );

			$setup['signin'] = [
				'available' => false,
				'reason'    => $reasons[ $reason ] ?? sanitize_text_field( (string) ( $signin['reason_text'] ?? '' ) ),
				'fixUrl'    => self::local_admin_url( $signin['fix_url'] ?? '' ),
			];
		}

		foreach ( is_array( $steps['apps'] ?? null ) ? $steps['apps'] : [] as $app ) {
			$id = is_array( $app ) ? sanitize_key( (string) ( $app['id'] ?? '' ) ) : '';
			$way = is_array( $app ) && is_array( $app['ways'][0] ?? null ) ? $app['ways'][0] : [];
			$url = self::local_admin_url( $way['url'] ?? '' );

			if ( '' !== $id && '' !== $url ) {
				$setup['setupUrls'][ $id ] = $url;
			}
		}

		return $setup;
	}

	/**
	 * What went wrong reading YOLO, in words for the person, or an empty string.
	 *
	 * @return string
	 */
	public function get_yolo_error(): string {
		$status = $this->has_api() ? $this->read_status() : null;
		return is_wp_error( $status ) ? wp_strip_all_tags( $status->get_error_message() ) : '';
	}

	/**
	 * Overall connection state.
	 *
	 * @return string One of the STATE_* constants.
	 */
	public function get_state(): string {
		$plugin = $this->get_plugin_state();

		if ( ! $plugin['installed'] ) {
			return self::STATE_NOT_INSTALLED;
		}

		if ( ! $plugin['active'] ) {
			return self::STATE_INACTIVE;
		}

		if ( ! $this->api->is_available() ) {
			return self::STATE_NEEDS_UPDATE;
		}

		return $this->get_status()['connected'] ? self::STATE_CONNECTED : self::STATE_NOT_CONNECTED;
	}

	/**
	 * Package to install in place of the verified YOLO release.
	 *
	 * @return string|null HTTPS URL or local path of a plugin zip; an empty string when installing is disabled; null to
	 *                     install the verified release.
	 */
	private function get_package_override(): ?string {
		/**
		 * Filters the package YOLO is installed from.
		 *
		 * By default, the current release is downloaded from YOLO and verified against its signature. Return an HTTPS
		 * URL or a local path to install that package instead, or an empty string to disable installing from Code
		 * Snippets.
		 *
		 * @param string|null $package Package, or null for the verified release.
		 */
		$package = apply_filters( 'code_snippets/ai_bridge/install_package', null );

		if ( null === $package ) {
			return null;
		}

		$package = (string) $package;

		if ( '' === $package ) {
			return '';
		}

		$scheme = wp_parse_url( $package, PHP_URL_SCHEME );

		if ( null === $scheme || false === $scheme ) {
			return file_exists( $package ) ? $package : '';
		}

		return 'https' === $scheme ? esc_url_raw( $package, [ 'https' ] ) : '';
	}

	/**
	 * Whether YOLO can be installed from Code Snippets at all.
	 *
	 * @return bool
	 */
	public function is_install_enabled(): bool {
		return '' !== $this->get_package_override();
	}

	/**
	 * Download, verify, install and activate YOLO.
	 *
	 * Callers must verify the `install_plugins` and `activate_plugins` capabilities.
	 *
	 * @return true|WP_Error
	 */
	public function install_plugin() {
		if ( ! $this->get_plugin_state()['installed'] ) {
			$package = $this->get_package_override();

			if ( '' === $package ) {
				return new WP_Error(
					'code_snippets_ai_bridge_install_unavailable',
					__( 'YOLO cannot be installed from here. Download it from its website and upload it on the Plugins screen instead.', 'code-snippets' )
				);
			}

			$download = null;

			if ( null === $package ) {
				$download = $this->release->download();

				if ( is_wp_error( $download ) ) {
					return $download;
				}

				$package = $download['path'];
			}

			$installed = ( new Upgrader_Package_Installer() )->install( $package );

			if ( $download ) {
				wp_delete_file( $download['path'] );
			}

			$this->flush_plugin_state();

			if ( is_wp_error( $installed ) ) {
				return new WP_Error(
					'code_snippets_ai_bridge_install_failed',
					sprintf(
						// translators: %s: reason the install failed.
						__( 'WordPress could not install YOLO on this server: %s', 'code-snippets' ),
						wp_strip_all_tags( $installed->get_error_message() )
					)
				);
			}
		}

		return $this->activate_plugin();
	}

	/**
	 * Activate the installed YOLO plugin.
	 *
	 * Callers must verify the `activate_plugins` capability.
	 *
	 * @return true|WP_Error
	 */
	public function activate_plugin() {
		$plugin = $this->get_plugin_state();

		if ( ! $plugin['installed'] || ! $plugin['basename'] ) {
			return new WP_Error(
				'code_snippets_ai_bridge_not_installed',
				__( 'YOLO is not installed yet.', 'code-snippets' )
			);
		}

		if ( $plugin['active'] ) {
			return true;
		}

		$result = activate_plugin( $plugin['basename'] );
		$this->flush_plugin_state();

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The last error a snippet on this site caused, for the sidebar to offer to the AI to fix.
	 *
	 * Nothing is returned once the snippet is trashed or gone, or has been saved since the error, as that save is taken
	 * as the fix.
	 *
	 * @return array{snippetId: int, name: string, message: string, time: string, editUrl: string}|null
	 */
	public function get_last_crash(): ?array {
		$crash = Crash_Recorder::get();

		if ( ! $crash || empty( $crash['snippet_id'] ) ) {
			return null;
		}

		$snippet = get_snippet( (int) $crash['snippet_id'], false );
		$crash_time = strtotime( (string) ( $crash['time'] ?? '' ) );

		if ( ! $snippet || ! $snippet->id || $snippet->trashed || ! $crash_time || $snippet->modified_timestamp > $crash_time ) {
			return null;
		}

		return [
			'snippetId' => $snippet->id,
			'name'      => $snippet->display_name,
			'message'   => (string) ( $crash['message'] ?? '' ),
			'time'      => gmdate( 'c', $crash_time ),
			'editUrl'   => esc_url_raw( add_query_arg( 'id', $snippet->id, code_snippets()->get_menu_url( 'edit' ) ) ),
		];
	}

	/**
	 * Links to YOLO's own setup and activity screens, as YOLO gives them, when they are in this site's admin.
	 *
	 * @return array{setup: string, activity: string}
	 */
	private function get_yolo_links(): array {
		$status = $this->has_api() ? $this->read_status() : null;

		return [
			'setup'    => is_array( $status ) ? self::local_admin_url( $status['setup_url'] ?? '' ) : '',
			'activity' => is_array( $status ) ? self::local_admin_url( $status['activity_url'] ?? '' ) : '',
		];
	}

	/**
	 * Where connecting this site to YOLO Cloud starts, as YOLO's own "Connect to YOLO Cloud" button does, or an empty
	 * string when the active YOLO has no such step or the person cannot take it.
	 *
	 * @return string
	 */
	private function get_cloud_connect_url(): string {
		if ( ! $this->has_api() || ! has_action( 'admin_post_' . self::CLOUD_CONNECT_ACTION ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}

		return esc_url_raw(
			add_query_arg(
				[
					'action'   => self::CLOUD_CONNECT_ACTION,
					'_wpnonce' => wp_create_nonce( self::CLOUD_CONNECT_ACTION ),
				],
				admin_url( 'admin-post.php' )
			)
		);
	}

	/**
	 * Whether the active YOLO saves and switches on snippets through this plugin's API. Earlier releases only read
	 * snippets, so the sidebar does not promise more.
	 *
	 * @return bool
	 */
	public function yolo_changes_snippets(): bool {
		$version = $this->get_plugin_state()['version'];
		return $this->has_api() && '' !== $version && version_compare( $version, self::SNIPPET_WRITING_VERSION, '>=' );
	}

	/**
	 * Everything the "Connect your AI" button and sidebar show.
	 *
	 * @return array<string, mixed>
	 */
	public function get_screen_data(): array {
		$state = $this->get_state();
		$status = $this->get_status();
		$links = $this->get_yolo_links();
		$setup = self::STATE_NOT_CONNECTED === $state ? $this->get_setup() : null;

		return [
			'state'        => $state,
			'agentLabel'   => $status['agent_label'],
			'connectedApp' => $status['app'],
			'connections'  => $this->get_connections(),
			'activity'     => $this->get_activity(),
			'lastCrash'    => $this->get_last_crash(),
			'mcpUrl'       => $this->get_mcp_url(),
			'siteUrl'      => home_url( '/' ),
			'canInstall'   => $this->is_install_enabled() && current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ),
			'canActivate'  => current_user_can( 'activate_plugins' ),
			'signin'       => $setup['signin'] ?? [
				'available' => true,
				'reason'    => '',
				'fixUrl'    => '',
			],
			'setupUrls'    => $setup['setupUrls'] ?? [],
			'yoloError'           => $this->get_yolo_error(),
			'yoloChangesSnippets' => $this->yolo_changes_snippets(),
			'urls'         => [
				'setup'        => $links['setup'],
				'activity'     => $links['activity'],
				'homepage'     => self::HOMEPAGE_URL,
				'download'     => self::DOWNLOAD_URL,
				'downloadHost' => self::DOWNLOAD_HOST,
				'upload'       => current_user_can( 'install_plugins' ) ? esc_url_raw( self_admin_url( 'plugin-install.php?tab=upload' ) ) : '',
				'update'       => current_user_can( 'update_plugins' ) ? esc_url_raw( self_admin_url( 'plugins.php' ) ) : '',
				'cloudConnect' => $this->get_cloud_connect_url(),
			],
		];
	}
}
