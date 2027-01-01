<?php

namespace Code_Snippets\Admin\Menus;

use Code_Snippets\Admin\Contextual_Help;
use Code_Snippets\Client\Welcome_Client;
use function Code_Snippets\code_snippets;
use const Code_Snippets\PLUGIN_FILE;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * Release history is accessible from the toolbar only.
 */
class Changelog_Menu extends Admin_Menu {

	/**
	 * Client instance.
	 *
	 * @var Welcome_Client
	 */
	private Welcome_Client $client;

	/**
	 * Class constructor
	 *
	 * @param Welcome_Client $client Client instance.
	 */
	public function __construct( Welcome_Client $client ) {
		$this->client = $client;
		$label = __( 'Changelog', 'code-snippets' );
		parent::__construct( 'changelog', $label, $label );
	}

	/**
	 * Keep the registered page out of the WordPress sidebar.
	 */
	public function register() {
		parent::register();

		// WordPress needs the submenu to resolve the parent during its access check.
		add_action(
			'admin_head',
			function () {
				remove_submenu_page( $this->base_slug, $this->slug );
			}
		);
	}

	/**
	 * Load the changelog menu.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div id="code-snippets-changelog-container" class="wrap"></div>';
	}

	/**
	 * Load the contextual help tabs.
	 *
	 * @return void
	 */
	public function load() {
		parent::load();

		$available = [];
		foreach ( $this->client->get_changelog() as $release ) {
			foreach ( $release['entries'] as $title => $groups ) {
				if ( array_filter( $groups ) ) {
					$available[ $title ] = true;
				}
			}
		}

		$labels = [
			'Added'      => esc_html__( 'New features', 'code-snippets' ),
			'Changed'    => esc_html__( 'Improvements', 'code-snippets' ),
			'Security'   => esc_html__( 'Security', 'code-snippets' ),
			'Fixed'      => esc_html__( 'Bug fixes', 'code-snippets' ),
			'Deprecated' => esc_html__( 'Deprecated features', 'code-snippets' ),
			'Removed'    => esc_html__( 'Removed features', 'code-snippets' ),
			'Other'      => esc_html__( 'Other', 'code-snippets' ),
		];
		$this->register_section_columns( array_intersect_key( $labels, $available ) );

		$contextual_help = new Contextual_Help( $this->name );
		$contextual_help->load();
	}

	/**
	 * Enqueue assets necessary for the changelog menu.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$handle = 'code-snippets-changelog';

		wp_enqueue_style(
			$handle,
			plugins_url( 'dist/changelog.css', PLUGIN_FILE ),
			self::$style_deps,
			PLUGIN_VERSION
		);

		wp_enqueue_script(
			$handle,
			plugins_url( 'dist/changelog.js', PLUGIN_FILE ),
			self::$script_deps,
			PLUGIN_VERSION,
			true
		);

		code_snippets()->localize_script( $handle );

		wp_localize_script(
			$handle,
			'CODE_SNIPPETS_CHANGELOG',
			[ 'changelog' => $this->client->get_changelog() ]
		);
	}
}
