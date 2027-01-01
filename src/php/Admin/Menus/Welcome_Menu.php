<?php

namespace Code_Snippets\Admin\Menus;

use Code_Snippets\Admin\Contextual_Help;
use Code_Snippets\Client\Welcome_Client;
use function Code_Snippets\code_snippets;
use const Code_Snippets\PLUGIN_FILE;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * This class handles the welcome menu.
 *
 * @since   3.7.0
 * @package Code_Snippets
 */
class Welcome_Menu extends Admin_Menu {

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
		parent::__construct(
			'welcome',
			_x( "What's New", 'menu label', 'code-snippets' ),
			__( "What's new", 'code-snippets' )
		);
	}

	/**
	 * Load the welcome menu.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div id="code-snippets-welcome-container" class="wrap"></div>';
	}

	/**
	 * Load the contextual help tabs.
	 *
	 * @return void
	 */
	public function load() {
		if ( isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ) {
			$tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
			if ( in_array( $tab, [ 'whats-new', 'changelog' ], true ) ) {
				wp_safe_redirect( code_snippets()->get_menu_url( 'changelog' === $tab ? 'changelog' : 'welcome' ) );
				exit;
			}
		}

		parent::load();

		$this->register_section_columns(
			[
				'updates'  => esc_html__( 'Updates', 'code-snippets' ),
				'articles' => esc_html__( 'Helpful articles', 'code-snippets' ),
				'deals'    => esc_html__( 'Exclusive deals', 'code-snippets' ),
			]
		);

		$contextual_help = new Contextual_Help( $this->name );
		$contextual_help->load();
	}

	/**
	 * Enqueue assets necessary for the welcome menu.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$handle = 'code-snippets-welcome';

		wp_enqueue_style(
			$handle,
			plugins_url( 'dist/welcome.css', PLUGIN_FILE ),
			self::$style_deps,
			PLUGIN_VERSION
		);

		wp_enqueue_script(
			$handle,
			plugins_url( 'dist/welcome.js', PLUGIN_FILE ),
			self::$script_deps,
			PLUGIN_VERSION,
			true
		);

		code_snippets()->localize_script( $handle );

		wp_localize_script(
			$handle,
			'CODE_SNIPPETS_WELCOME',
			[
				'banner'   => $this->client->get_banner(),
				'hero'     => $this->client->get_hero_items(),
				'features' => $this->client->get_features(),
				'partners' => $this->client->get_partners(),
			]
		);
	}
}
