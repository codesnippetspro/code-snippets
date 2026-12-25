<?php

namespace Code_Snippets\Power_Up;

use Code_Snippets\Settings\Package_Installer;
use Code_Snippets\Settings\Upgrader_Package_Installer;
use WP_Error;

/**
 * "TranslateWP": installs and activates the TranslateWP plugin.
 *
 * Trust model: TranslateWP is installed from WordPress.org. Its package address comes from the WordPress.org plugin
 * API, read when a user with the `install_plugins` and `activate_plugins` capabilities clicks install, and WordPress
 * core's plugin upgrader downloads and installs it as it would from the Add Plugins screen.
 *
 * @package Code_Snippets
 */
class TranslateWP_Item extends Power_Up_Item {

	/**
	 * Slug of TranslateWP on WordPress.org.
	 */
	public const WPORG_SLUG = 'translate';

	/**
	 * Plugin file of TranslateWP, relative to the plugins directory.
	 */
	public const PLUGIN_BASENAME = 'translate/translatewp.php';

	/**
	 * Name in TranslateWP's plugin header, used to find it under another folder name.
	 */
	private const PLUGIN_NAME = 'TranslateWP';

	/**
	 * TranslateWP's website.
	 */
	public const HOMEPAGE_URL = 'https://translatewp.ai/';

	/**
	 * Install states.
	 */
	public const STATE_NOT_INSTALLED = 'not_installed';
	public const STATE_INSTALLED = 'installed';
	public const STATE_ACTIVE = 'active';

	/**
	 * Writes the downloaded package to disk.
	 *
	 * @var Package_Installer
	 */
	private Package_Installer $installer;

	/**
	 * Memoised plugin state for this request.
	 *
	 * @var array{installed: bool, active: bool, basename: string|null}|null
	 */
	private ?array $plugin_state = null;

	/**
	 * Class constructor.
	 *
	 * @param Package_Installer|null $installer Writes the downloaded package to disk.
	 */
	public function __construct( ?Package_Installer $installer = null ) {
		$this->installer = $installer ?? new Upgrader_Package_Installer();
	}

	/**
	 * Unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'translatewp';
	}

	/**
	 * Heading text.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'TranslateWP', 'code-snippets' );
	}

	/**
	 * One line under the heading's title.
	 *
	 * @return string
	 */
	public function get_tagline(): string {
		return __( 'See this page in another language', 'code-snippets' );
	}

	/**
	 * Sort order in the panel.
	 *
	 * @return int
	 */
	public function get_priority(): int {
		return 30;
	}

	/**
	 * Shown to everyone who sees the panel. People who cannot install plugins are told who can.
	 *
	 * @return bool
	 */
	public function is_visible(): bool {
		return true;
	}

	/**
	 * Locate TranslateWP and whether it is active.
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
				if ( isset( $data['Name'] ) && self::PLUGIN_NAME === $data['Name'] ) {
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
		 * Filters where TranslateWP was found and whether it is active.
		 *
		 * @param array{installed: bool, active: bool, basename: string|null} $state Detected plugin state.
		 */
		$filtered = apply_filters( 'code_snippets/power_up/translatewp_plugin_state', $state );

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
	 * Whether TranslateWP is missing, installed or active.
	 *
	 * @return string One of the `STATE_*` constants.
	 */
	public function get_state(): string {
		$plugin = $this->get_plugin_state();

		if ( $plugin['active'] ) {
			return self::STATE_ACTIVE;
		}

		return $plugin['installed'] ? self::STATE_INSTALLED : self::STATE_NOT_INSTALLED;
	}

	/**
	 * Whether TranslateWP is missing, installed or active.
	 *
	 * @return array{label: string, state: string, ready: bool}
	 */
	public function get_status(): array {
		$state = $this->get_state();

		switch ( $state ) {
			case self::STATE_ACTIVE:
				$label = __( 'Active', 'code-snippets' );
				break;
			case self::STATE_INSTALLED:
				$label = __( 'Installed', 'code-snippets' );
				break;
			default:
				$label = __( 'Not installed', 'code-snippets' );
		}

		return [
			'label' => $label,
			'state' => $state,
			'ready' => self::STATE_ACTIVE === $state,
		];
	}

	/**
	 * "Learn more about TranslateWP", to its website.
	 *
	 * @return array{label: string, url: string}
	 */
	public function get_button(): array {
		return [
			'label' => __( 'Learn more about TranslateWP', 'code-snippets' ),
			'url'   => self::HOMEPAGE_URL,
		];
	}

	/**
	 * What the current user may do, and where TranslateWP lives.
	 *
	 * @return array<string, mixed>
	 */
	public function get_data(): array {
		return [
			'canInstall'  => current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ),
			'canActivate' => current_user_can( 'activate_plugins' ),
			'urls'        => [
				'admin' => self::STATE_ACTIVE === $this->get_state() ? admin_url( 'admin.php?page=translatewp' ) : '',
			],
		];
	}

	/**
	 * The address of TranslateWP's current package on WordPress.org.
	 *
	 * @return string|WP_Error
	 */
	protected function get_package_url() {
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		$info = plugins_api(
			'plugin_information',
			[
				'slug'   => self::WPORG_SLUG,
				'fields' => [ 'sections' => false ],
			]
		);

		if ( is_wp_error( $info ) ) {
			return new WP_Error(
				'code_snippets_power_up_translatewp_unavailable',
				sprintf(
					// translators: %s: reason WordPress.org could not be reached.
					__( 'TranslateWP could not be found on WordPress.org: %s', 'code-snippets' ),
					wp_strip_all_tags( $info->get_error_message() )
				)
			);
		}

		return isset( $info->download_link ) ? (string) $info->download_link : '';
	}

	/**
	 * Download, install and activate TranslateWP from WordPress.org.
	 *
	 * Callers must verify the `install_plugins` and `activate_plugins` capabilities.
	 *
	 * @return true|WP_Error
	 */
	public function install_plugin() {
		if ( ! $this->get_plugin_state()['installed'] ) {
			$package = $this->get_package_url();

			if ( is_wp_error( $package ) ) {
				return $package;
			}

			if ( '' === $package ) {
				return new WP_Error(
					'code_snippets_power_up_translatewp_unavailable',
					__( 'WordPress.org did not give a download for TranslateWP.', 'code-snippets' )
				);
			}

			$installed = $this->installer->install( $package );
			$this->plugin_state = null;

			if ( is_wp_error( $installed ) ) {
				return new WP_Error(
					'code_snippets_power_up_translatewp_install_failed',
					sprintf(
						// translators: %s: reason the install failed.
						__( 'WordPress could not install TranslateWP on this server: %s', 'code-snippets' ),
						wp_strip_all_tags( $installed->get_error_message() )
					)
				);
			}
		}

		return $this->activate_plugin();
	}

	/**
	 * Activate the installed TranslateWP plugin.
	 *
	 * Callers must verify the `activate_plugins` capability.
	 *
	 * @return true|WP_Error
	 */
	public function activate_plugin() {
		$plugin = $this->get_plugin_state();

		if ( ! $plugin['installed'] || ! $plugin['basename'] ) {
			return new WP_Error(
				'code_snippets_power_up_translatewp_not_installed',
				__( 'TranslateWP is not installed yet.', 'code-snippets' )
			);
		}

		if ( $plugin['active'] ) {
			return true;
		}

		$result = activate_plugin( $plugin['basename'] );
		$this->plugin_state = null;

		return is_wp_error( $result ) ? $result : true;
	}
}
