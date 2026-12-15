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
 * Code Snippets owns the "Connect your AI" button and sidebar. YOLO reports
 * its connection state through the filters documented on each method below,
 * which `Yolo_Adapter` answers for YOLO releases that do not implement them.
 * When YOLO is missing or inactive, every filter falls back to a disconnected
 * default and the sidebar offers setup instead.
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
	 * REST namespace of YOLO.
	 */
	public const REST_NAMESPACE = 'yolop/v1';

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
	 * Connection states, from least to most connected.
	 */
	public const STATE_NOT_INSTALLED = 'not_installed';
	public const STATE_INACTIVE = 'inactive';
	public const STATE_NOT_CONNECTED = 'not_connected';
	public const STATE_CONNECTED = 'connected';

	/**
	 * Most recent changes shown in the sidebar.
	 */
	private const ACTIVITY_LIMIT = 3;

	/**
	 * Memoised plugin state for this request.
	 *
	 * @var array{installed: bool, active: bool, basename: string|null}|null
	 */
	private ?array $plugin_state = null;

	/**
	 * Release downloader.
	 *
	 * @var Yolo_Release
	 */
	private Yolo_Release $release;

	/**
	 * Class constructor.
	 *
	 * @param Yolo_Release|null $release Release downloader.
	 */
	public function __construct( ?Yolo_Release $release = null ) {
		$this->release = $release ?? new Yolo_Release();
		( new Yolo_Adapter() )->register_hooks();
		add_filter( 'yolop_show_first_run_notice', [ $this, 'filter_first_run_notice' ], 10, 2 );
	}

	/**
	 * Locate YOLO and whether it is active.
	 *
	 * @return array{installed: bool, active: bool, basename: string|null}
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
		];

		/**
		 * Filters where YOLO was found and whether it is active.
		 *
		 * @param array{installed: bool, active: bool, basename: string|null} $state Detected plugin state.
		 */
		$filtered = apply_filters( 'code_snippets/ai_bridge/plugin_state', $state );

		if ( is_array( $filtered ) ) {
			$state = [
				'installed' => ! empty( $filtered['installed'] ),
				'active'    => ! empty( $filtered['installed'] ) && ! empty( $filtered['active'] ),
				'basename'  => isset( $filtered['basename'] ) && is_string( $filtered['basename'] ) ? $filtered['basename'] : $basename,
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
		$visible = current_user_can( 'manage_options' ) && ! is_network_admin();

		/**
		 * Filters whether the "Connect your AI" button is shown on the Snippets screen.
		 *
		 * The button can be hidden, but never shown to a user without `manage_options`, whom YOLO would refuse.
		 *
		 * @param bool $visible Whether the button is shown.
		 */
		return $visible && apply_filters( 'code_snippets/ai_bridge/show_button', $visible );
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
	 * Retrieve whether a person's own AI app is connected through YOLO.
	 *
	 * @return array{connected: bool, agent_label: string}
	 */
	public function get_status(): array {
		$default = [
			'connected'   => false,
			'agent_label' => '',
		];

		if ( ! $this->get_plugin_state()['active'] ) {
			return $default;
		}

		/**
		 * Filters whether an AI app is connected through YOLO.
		 *
		 * @param array{connected: bool, agent_label: string} $status {
		 *     Connection status.
		 *
		 *     @type bool   $connected   Whether an AI app has made an authenticated call to this site.
		 *     @type string $agent_label Name of the most recent app, such as 'Claude'.
		 * }
		 */
		$status = apply_filters( 'code_snippets/ai_bridge/status', $default );
		$status = is_array( $status ) ? $status : [];

		return [
			'connected'   => ! empty( $status['connected'] ),
			'agent_label' => isset( $status['agent_label'] ) ? sanitize_text_field( (string) $status['agent_label'] ) : '',
		];
	}

	/**
	 * Retrieve the AI apps that have called this site through YOLO, most recent first.
	 *
	 * @return array<int, array{label: string, last_seen: string, live: bool}>
	 */
	public function get_agents(): array {
		if ( ! $this->get_plugin_state()['active'] ) {
			return [];
		}

		/**
		 * Filters the AI apps that have called this site through YOLO, most recent first.
		 *
		 * @param array<int, array{label: string, last_seen: int, live?: bool}> $agents {
		 *     One entry per app.
		 *
		 *     @type string $label     App or connection name, such as 'Claude'.
		 *     @type int    $last_seen When the app last called the site, as a Unix timestamp.
		 *     @type bool   $live      Whether the app is working on the site now.
		 * }
		 */
		$agents = apply_filters( 'code_snippets/ai_bridge/agents', [] );
		$sanitized = [];

		foreach ( is_array( $agents ) ? $agents : [] as $agent ) {
			if ( ! is_array( $agent ) || empty( $agent['label'] ) ) {
				continue;
			}

			$sanitized[] = [
				'label'     => sanitize_text_field( (string) $agent['label'] ),
				'last_seen' => gmdate( 'c', (int) ( $agent['last_seen'] ?? 0 ) ),
				'live'      => ! empty( $agent['live'] ),
			];
		}

		return $sanitized;
	}

	/**
	 * Address an AI app connects to.
	 *
	 * @return string
	 */
	public function get_mcp_url(): string {
		if ( ! $this->get_plugin_state()['active'] ) {
			return '';
		}

		/**
		 * Filters the MCP address an AI app connects to.
		 *
		 * @param string $url MCP address.
		 */
		$url = apply_filters( 'code_snippets/ai_bridge/mcp_url', rest_url( self::REST_NAMESPACE . '/mcp' ) );

		return is_string( $url ) ? esc_url_raw( $url, [ 'http', 'https' ] ) : '';
	}

	/**
	 * Retrieve the most recent changes AI apps made through YOLO.
	 *
	 * @return array<int, array{summary: string, area: string, agent: string, time: string}>
	 */
	public function get_activity(): array {
		if ( ! $this->get_plugin_state()['active'] ) {
			return [];
		}

		/**
		 * Filters the most recent changes AI apps made through YOLO, newest first.
		 *
		 * @param array<int, array{summary: string, area?: string, agent?: string, time?: int}> $activity {
		 *     One entry per change.
		 *
		 *     @type string $summary Plain-English description, such as 'Changed site settings'.
		 *     @type string $area    Part of the site: snippets, code, settings, content, plugins or other.
		 *     @type string $agent   App or connection that made the change.
		 *     @type int    $time    When the change was made, as a Unix timestamp.
		 * }
		 * @param int $limit Most changes to list.
		 */
		$activity = apply_filters( 'code_snippets/ai_bridge/activity', [], self::ACTIVITY_LIMIT );
		$sanitized = [];
		$areas = [ 'snippets', 'code', 'settings', 'content', 'plugins', 'other' ];

		foreach ( is_array( $activity ) ? array_slice( $activity, 0, self::ACTIVITY_LIMIT ) : [] as $change ) {
			if ( ! is_array( $change ) || empty( $change['summary'] ) ) {
				continue;
			}

			$sanitized[] = [
				'summary' => sanitize_text_field( (string) $change['summary'] ),
				'area'    => in_array( $change['area'] ?? '', $areas, true ) ? $change['area'] : 'other',
				'agent'   => isset( $change['agent'] ) ? sanitize_text_field( (string) $change['agent'] ) : '',
				'time'    => empty( $change['time'] ) ? '' : gmdate( 'c', (int) $change['time'] ),
			];
		}

		return $sanitized;
	}

	/**
	 * Retrieve whether the site's last change can be undone, and where to undo it.
	 *
	 * @return array{available: bool, url: string}
	 */
	public function get_undo(): array {
		$default = [
			'available' => false,
			'url'       => '',
		];

		if ( ! $this->get_plugin_state()['active'] ) {
			return $default;
		}

		/**
		 * Filters whether the site's last change can be undone from the sidebar.
		 *
		 * @param array{available: bool, url: string} $undo {
		 *     Undo details.
		 *
		 *     @type bool   $available Whether there is a change to undo.
		 *     @type string $url       Admin URL, on this site, that undoes it.
		 * }
		 */
		$undo = apply_filters( 'code_snippets/ai_bridge/undo', $default );
		$undo = is_array( $undo ) ? $undo : [];
		$url = isset( $undo['url'] ) && is_string( $undo['url'] ) ? $undo['url'] : '';

		// Only an address on this site's admin is followed, since the sidebar requests it in the background.
		if ( '' === $url || 0 !== strpos( $url, admin_url() ) ) {
			return $default;
		}

		return [
			'available' => ! empty( $undo['available'] ),
			'url'       => esc_url_raw( $url ),
		];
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
	 * Everything the "Connect your AI" button and sidebar show.
	 *
	 * @return array<string, mixed>
	 */
	public function get_screen_data(): array {
		$state = $this->get_state();
		$active = $this->get_plugin_state()['active'];
		$agents = $this->get_agents();

		return [
			'state'       => $state,
			'agentLabel'  => $this->get_status()['agent_label'],
			'connections' => [
				'total'  => count( $agents ),
				'latest' => $agents[0] ?? null,
			],
			'activity'    => $this->get_activity(),
			'undo'        => $this->get_undo(),
			'lastCrash'   => $this->get_last_crash(),
			'mcpUrl'      => $this->get_mcp_url(),
			'siteUrl'     => home_url( '/' ),
			'canInstall'  => $this->is_install_enabled() && current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ),
			'canActivate' => current_user_can( 'activate_plugins' ),
			'urls'        => [
				'setup'        => $active ? esc_url_raw( admin_url( 'admin.php?page=yolop' ) ) : '',
				'activity'     => $active ? esc_url_raw( admin_url( 'admin.php?page=yolop-activity' ) ) : '',
				'homepage'     => self::HOMEPAGE_URL,
				'download'     => self::DOWNLOAD_URL,
				'downloadHost' => self::DOWNLOAD_HOST,
				'upload'       => current_user_can( 'install_plugins' ) ? esc_url_raw( self_admin_url( 'plugin-install.php?tab=upload' ) ) : '',
			],
		];
	}
}
