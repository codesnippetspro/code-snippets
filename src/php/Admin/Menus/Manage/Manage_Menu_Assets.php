<?php

namespace Code_Snippets\Admin\Menus\Manage;

use Code_Snippets\Integration\Evaluate_Functions;
use Code_Snippets\Model\Snippet;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet_author;
use function Code_Snippets\get_snippets;
use function Code_Snippets\Settings\get_setting;
use function Code_Snippets\Utils\enqueue_code_preview_editor;
use const Code_Snippets\PLUGIN_FILE;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * Enqueues assets and builds localized data for the manage menu.
 */
class Manage_Menu_Assets {

	/**
	 * Handle for JavaScript asset file.
	 */
	private const JS_HANDLE = 'code-snippets-manage-menu';

	/**
	 * Handle for CSS asset file.
	 */
	private const CSS_HANDLE = 'code-snippets-manage';

	/**
	 * Manage menu Screen Options.
	 *
	 * @var Manage_Menu_Screen_Options
	 */
	private Manage_Menu_Screen_Options $screen_options;

	/**
	 * Class constructor.
	 *
	 * @param Manage_Menu_Screen_Options $screen_options Manage menu Screen Options.
	 */
	public function __construct( Manage_Menu_Screen_Options $screen_options ) {
		$this->screen_options = $screen_options;
	}

	/**
	 * Count non-trashed snippets by type.
	 *
	 * @return array<string, int> Map of type name to snippet count, including 'all'.
	 */
	private function get_snippet_type_counts(): array {
		$counts = [ 'all' => 0 ];

		foreach ( get_snippets() as $snippet ) {
			if ( $snippet->trashed ) {
				continue;
			}

			$counts[ $snippet->type ] = ( $counts[ $snippet->type ] ?? 0 ) + 1;
			++$counts['all'];
		}

		return $counts;
	}

	/**
	 * Enqueue manage assets and localize their runtime data.
	 *
	 * @param string[] $script_dependencies JavaScript dependencies.
	 * @param string[] $style_dependencies  CSS dependencies.
	 *
	 * @return void
	 */
	public function enqueue( array $script_dependencies, array $style_dependencies ): void {
		wp_enqueue_style(
			self::CSS_HANDLE,
			plugins_url( 'dist/manage.css', PLUGIN_FILE ),
			$style_dependencies,
			PLUGIN_VERSION
		);

		wp_enqueue_script(
			self::JS_HANDLE,
			plugins_url( 'dist/manage.js', PLUGIN_FILE ),
			$script_dependencies,
			PLUGIN_VERSION,
			[ 'in_footer' => true ]
		);

		enqueue_code_preview_editor( 'php' );
		wp_set_script_translations( self::JS_HANDLE, 'code-snippets' );
		code_snippets()->localize_script( self::JS_HANDLE );

		$snippets_per_page = Manage_Menu::get_snippets_per_page();

		$localized = [
			'hasNetworkCap'        => current_user_can( code_snippets()->get_network_cap_name() ),
			'hiddenColumns'        => $this->screen_options->get_hidden_columns(),
			'truncateRowValues'    => (int) $this->screen_options->should_truncate_rows(),
			'snippetsPerPage'      => $snippets_per_page,
			'cloudSearchPerPage'   => Manage_Menu::get_cloud_search_per_page(),
			'isSafeModeActive'     => Evaluate_Functions::is_safe_mode_active(),
			'bulkDownloadNonce'    => wp_create_nonce( 'code_snippets_bulk_download' ),
			'runOnceNonce'         => wp_create_nonce( Manage_Menu::RUN_ONCE_NONCE ),
			'supportsZipDownloads' => class_exists( 'ZipArchive' ),
			'editorTheme'          => get_setting( 'editor', 'theme' ),
			'typeCounts'           => $this->get_snippet_type_counts(),
			'listOrder'            => get_setting( 'general', 'list_order' ),
		];

		if ( $this->screen_options->is_manage_table_view() ) {
			// Full code bodies make this payload grow with the size of the snippet library.
			$snippets = array_map(
				function ( Snippet $snippet ) {
					$fields = $snippet->get_fields();
					$fields['code'] = '';
					$fields['created_by'] = get_snippet_author( (int) ( $snippet->created_by ?? 0 ) );
					$fields['updated_by'] = get_snippet_author( (int) ( $snippet->updated_by ?? 0 ) );

					// Match the REST response: a UTC value with no offset is read
					// as local time by the browser.
					$fields['modified'] = $snippet->modified_iso;
					return $fields;
				},
				get_snippets()
			);

			$inline_limit = apply_filters( 'code_snippets/manage/inline_snippets_limit', min( $snippets_per_page, 100 ) );
			$inline_limit = max( 0, intval( $inline_limit ) );

			if ( $inline_limit > 0 ) {
				$localized['snippetsList'] = array_slice( $snippets, 0, $inline_limit );
			}
		}

		$promo_banner = isset( code_snippets()->admin ) ? code_snippets()->admin->get_promo_banner() : null;

		if ( $promo_banner ) {
			$localized['promoBanner'] = $promo_banner;

			// The banner is drawn by the script, so the page reserves its space from the first paint.
			add_filter(
				'admin_body_class',
				function ( $classes ) {
					return "$classes code-snippets-has-promo-banner";
				}
			);
		}

		if ( $this->screen_options->is_ai_agent_view() ) {
			// The AI Agent demo writes the site name into the snippet it builds,
			// so the walkthrough reads as though it were written for this site.
			$localized['aiDemo'] = [
				'siteName' => get_bloginfo( 'name' ),
			];
		}

		if ( $this->screen_options->is_preview_demo_view() ) {
			// The preview demo draws a mock of this site's front page, so it
			// carries the site's own name and address.
			$localized['previewDemo'] = [
				'siteName' => get_bloginfo( 'name' ),
				'homeUrl'  => home_url( '/' ),
			];
		}

		if ( isset( code_snippets()->power_up ) && code_snippets()->power_up->is_visible() ) {
			$localized['powerUp'] = code_snippets()->power_up->get_screen_data();

			if ( code_snippets()->power_up->get_item( 'ai' ) ) {
				// The "Connect your AI" item needs only the connection state; it reads the rest when the panel opens.
				$localized['aiBridge'] = [
					'state' => code_snippets()->ai_bridge->get_state(),
				];
			}

			wp_add_inline_style( self::CSS_HANDLE, $this->get_yolo_font_face() );
		}

		wp_localize_script( self::JS_HANDLE, 'CODE_SNIPPETS_MANAGE', $localized );
	}

	/**
	 * Declare the typeface the Power up panel shares with YOLO's own screens.
	 *
	 * The font is bundled with the plugin rather than loaded from a font service.
	 *
	 * @return string
	 */
	private function get_yolo_font_face(): string {
		$css = '';

		$subsets = [
			'latin-ext' => 'U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF',
			'latin'     => 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD',
		];

		foreach ( $subsets as $subset => $range ) {
			$url = plugins_url( "assets/yolo/fonts/plus-jakarta-sans-$subset-wght-normal.woff2", PLUGIN_FILE );

			$css .= sprintf(
				"@font-face{font-family:'Plus Jakarta Sans';font-style:normal;font-display:swap;font-weight:200 800;src:url(%s) format('woff2');unicode-range:%s;}",
				esc_url( $url ),
				$range
			);
		}

		return $css;
	}
}
