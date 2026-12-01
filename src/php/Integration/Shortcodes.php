<?php

namespace Code_Snippets\Integration;

use Throwable;
use WP_Post;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\Model\Snippet;
use Code_Snippets\Utils\Code_Highlighter;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;
use function Code_Snippets\load_snippet_settings;
use function Code_Snippets\record_content_use;
use function Code_Snippets\record_hidden_source_request;
use function Code_Snippets\split_snippet_code;
use function Code_Snippets\Settings\get_setting;
use function Code_Snippets\Utils\validate_network_param;

/**
 * This class manages the shortcodes included with the plugin,
 *
 * @package Code_Snippets
 */
class Shortcodes {

	/**
	 * Name of the shortcode tag for rendering the code source
	 */
	public const SOURCE_SHORTCODE = 'code_snippet_source';

	/**
	 * Name of the shortcode tag for rendering content snippets
	 */
	public const CONTENT_SHORTCODE = 'code_snippet';

	/**
	 * File index of the content snippets for each snippets table, read once per request.
	 *
	 * It is kept out of the object cache so that a persistent cache never serves an index the files no longer hold.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $content_file_index = [];

	/**
	 * Class constructor
	 */
	public function __construct() {
		add_action( 'the_posts', [ $this, 'enqueue_highlighting' ] );

		add_shortcode( self::CONTENT_SHORTCODE, [ $this, 'render_content_shortcode' ] );
		add_shortcode( self::SOURCE_SHORTCODE, [ $this, 'render_source_shortcode' ] );

		add_filter( 'code_snippets/render_content_shortcode', 'trim' );
	}

	/**
	 * Enqueue the syntax highlighting assets if they are required for the current posts
	 *
	 * @param array<WP_Post|int>|null|false $posts List of currently visible posts.
	 *
	 * @return array<WP_Post|int>|null|false Unchanged list of posts.
	 */
	public function enqueue_highlighting( $posts ) {
		if ( empty( $posts ) || get_setting( 'general', 'disable_prism' ) ) {
			return $posts;
		}

		// Loop through the posts, checking for an existing shortcode, short-circuiting if possible.
		$found_shortcode_content = null;

		foreach ( $posts as $post ) {
			if ( false !== stripos( $post->post_content, '[' . self::SOURCE_SHORTCODE ) ||
			     false !== strpos( $post->post_content, '<!-- wp:code-snippets/source ' ) ) {
				$found_shortcode_content = $post->post_content;
				break;
			}
		}

		// Load assets on the appropriate hook if a matching shortcode was found.
		if ( null !== $found_shortcode_content ) {
			Code_Highlighter::register_prism_assets();

			add_action(
				'wp_enqueue_scripts',
				function () {
					wp_enqueue_style( Code_Highlighter::PRISM_HANDLE );
					wp_enqueue_script( Code_Highlighter::PRISM_HANDLE );
				},
				100
			);
		}

		return $posts;
	}

	/**
	 * Print a message to the user if the snippet ID attribute is invalid.
	 *
	 * @param int $id Snippet ID.
	 *
	 * @return string Warning message.
	 */
	protected function invalid_id_warning( int $id ): string {
		// translators: %d: snippet ID.
		$text = esc_html__( 'Could not load snippet with an invalid ID: %d.', 'code-snippets' );
		return $this->viewer_can_manage_snippets( false ) ? sprintf( $text, $id ) : '';
	}

	/**
	 * Determine whether the person viewing the page can manage snippets in the given table.
	 *
	 * @param bool|null $network Whether the snippet is network-wide.
	 *
	 * @return bool
	 */
	private function viewer_can_manage_snippets( ?bool $network ): bool {
		$user_id = get_current_user_id();
		return $user_id && code_snippets()->user_can_manage_snippets( $user_id, validate_network_param( $network ) );
	}

	/**
	 * Build a note about a snippet that only people who can manage snippets get to see.
	 *
	 * @param Snippet $snippet Snippet the note is about.
	 * @param string  $text    Translated text, with %1$s for the snippet name and %2$s for its edit screen URL.
	 * @param string  ...$args Further values for the text, already escaped.
	 *
	 * @return string Note markup, or an empty string for anyone else.
	 */
	private function manager_note( Snippet $snippet, string $text, string ...$args ): string {
		if ( ! $this->viewer_can_manage_snippets( $snippet->network ) ) {
			return '';
		}

		$edit_url = add_query_arg( 'id', $snippet->id, code_snippets()->get_menu_url( 'edit', $snippet->network ? 'network' : 'admin' ) );
		$message = sprintf( $text, '<strong>' . esc_html( $snippet->display_name ) . '</strong>', esc_url( $edit_url ), ...$args );

		return sprintf(
			'<p class="code-snippets-note">%s</p><p class="code-snippets-note">%s</p>',
			wp_kses(
				$message,
				[
					'strong' => [],
					'a'      => [ 'href' => [] ],
				]
			),
			esc_html__( 'Only people who can manage snippets see this message.', 'code-snippets' )
		);
	}

	/**
	 * Determine whether a snippet's code may be shown on the site.
	 *
	 * Only the snippet's own setting decides, which only people who can manage snippets can change. Where the shortcode
	 * text came from, and who saved the post around it, cannot be known reliably.
	 *
	 * @param Snippet $snippet Snippet object, loaded from the table the shortcode asked for.
	 * @param bool    $network Whether the snippet was requested from the network table.
	 *
	 * @return bool
	 */
	protected function can_render_snippet_source( Snippet $snippet, bool $network ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- kept for callers that pass the requested scope.
		$allowed = $snippet->id && $snippet->public_source && ! $snippet->trashed;

		return (bool) apply_filters( 'code_snippets/shortcode_can_render_source', $allowed, $snippet, get_post() );
	}

	/**
	 * Explain to snippet managers why a snippet's code is not shown.
	 *
	 * @param Snippet $snippet Snippet whose code is hidden.
	 *
	 * @return string
	 */
	private function hidden_source_note( Snippet $snippet ): string {
		if ( $snippet->trashed ) {
			/* translators: 1: snippet name, 2: snippet edit link */
			$text = __( 'The code of %1$s is hidden because the snippet is in the trash. You can restore it on <a href="%2$s">the snippet\'s edit screen</a>.', 'code-snippets' );
			return $this->manager_note( $snippet, $text );
		}

		/* translators: 1: snippet name, 2: snippet edit link */
		$text = __( 'The code of %1$s is hidden. Turn on "Show this code publicly" on <a href="%2$s">the snippet\'s edit screen</a> to display it.', 'code-snippets' );
		return $this->manager_note( $snippet, $text );
	}

	/**
	 * Allow boolean attributes to be provided without a value, similar to how React works.
	 *
	 * @param array<string|number, mixed> $atts          Unfiltered shortcode attributes.
	 * @param array<string>               $boolean_flags List of attribute names with boolean values.
	 *
	 * @return array<string|number, mixed> Shortcode attributes with flags converted to attributes.
	 */
	protected function convert_boolean_attribute_flags( array $atts, array $boolean_flags ): array {
		foreach ( $atts as $key => $value ) {
			if ( in_array( $value, $boolean_flags, true ) && ! isset( $atts[ $value ] ) ) {
				$atts[ $value ] = true;
				unset( $atts[ $key ] );
			}
		}

		return $atts;
	}

	/**
	 * Build the file path for a snippet's flat file.
	 *
	 * @param string  $table_name Table name for the snippet.
	 * @param Snippet $snippet    Snippet object.
	 *
	 * @return string Full file path for the snippet.
	 */
	private function build_snippet_flat_file_path( string $table_name, Snippet $snippet ): string {
		$handler = code_snippets()->snippet_handler_registry->get_handler( $snippet->get_type() );

		return Snippet_Files::get_base_dir( $table_name, $handler->get_dir_name() ) . '/' . $snippet->id . '.' . $handler->get_file_extension();
	}

	/**
	 * Evaluate the code from a content shortcode.
	 *
	 * @param Snippet              $snippet Snippet.
	 * @param array<string, mixed> $atts    Shortcode attributes.
	 *
	 * @return string Evaluated shortcode content.
	 */
	protected function evaluate_shortcode_content( Snippet $snippet, array $atts ): string {
		if ( ! $snippet->run_php ) {
			return self::remove_php( $snippet->code );
		}

		$atts = self::prepare_variables( $atts );

		if ( ! Snippet_Files::is_active() ) {
			return $this->evaluate_shortcode_from_db( $snippet, $atts );
		}

		$network = validate_network_param( $snippet->network );
		$table_name = Snippet_Files::get_hashed_table_name( code_snippets()->db->get_table_name( $network ) );
		$filepath = $this->build_snippet_flat_file_path( $table_name, $snippet );

		return file_exists( $filepath )
			? $this->evaluate_shortcode_from_flat_file( $snippet, $filepath, $atts )
			: $this->evaluate_shortcode_from_db( $snippet, $atts );
	}

	/**
	 * Evaluate a snippet by evaluating its code as a string.
	 *
	 * @param Snippet $snippet Snippet to execute.
	 * @param array   $atts    Shortcode attributes.
	 *
	 * @return string Snippet output.
	 *
	 * phpcs:disable Squiz.PHP.Eval.Discouraged
	 */
	private function evaluate_shortcode_from_db( Snippet $snippet, array $atts ): string {
		/**
		 * Avoiding extract is typically recommended, however in this situation we want to make it easy for snippet
		 * authors to use custom attributes.
		 *
		 * phpcs:disable WordPress.PHP.DontExtract.extract_extract
		 */
		extract( $atts, EXTR_SKIP );

		ob_start();

		try {
			eval( "?>\n\n" . $snippet->code ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Running user-written snippets is the purpose of this plugin.
		} catch ( Throwable $error ) {
			ob_end_clean();
			return $this->error_note( $snippet, $error );
		}

		return ob_get_clean();
	}

	/**
	 * Check if being rendered within the block editor.
	 *
	 * @return bool True if in the block editor, false otherwise.
	 */
	private function is_block_editor(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
	}

	/**
	 * Evaluate a snippet by loading its code from the filesystem.
	 *
	 * @param Snippet $snippet  Snippet being evaluated.
	 * @param string  $filepath Path to file to evaluate.
	 * @param array   $atts     Shortcode attributes.
	 *
	 * @return string Snippet output.
	 */
	private function evaluate_shortcode_from_flat_file( Snippet $snippet, string $filepath, array $atts ): string {
		ob_start();

		try {
			$this->require_flat_file( $filepath, $atts );
		} catch ( Throwable $error ) {
			ob_end_clean();
			return $this->error_note( $snippet, $error );
		}

		return ob_get_clean();
	}

	/**
	 * Run a snippet's flat file with the shortcode attributes as variables.
	 *
	 * @param string $filepath Path to the snippet file.
	 * @param array  $atts     Shortcode attributes.
	 *
	 * @return void
	 */
	private function require_flat_file( string $filepath, array $atts ) {
		( function ( $atts ) use ( $filepath ) {
			/**
			 * Avoiding extract is typically recommended, however in this situation we want to make it easy for snippet
			 * authors to use custom attributes.
			 *
			 * phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			 */
			extract( $atts, EXTR_SKIP );
			require_once $filepath;
		} )( $atts );
	}

	/**
	 * Explain an error in a content snippet to snippet managers; show visitors nothing.
	 *
	 * @param Snippet   $snippet Snippet that failed.
	 * @param Throwable $error   Error thrown while running it.
	 *
	 * @return string
	 */
	private function error_note( Snippet $snippet, Throwable $error ): string {
		/* translators: 1: snippet name, 2: snippet edit link, 3: error message */
		$text = __( '%1$s could not be shown because its PHP code failed: %3$s. You can fix it on <a href="%2$s">the snippet\'s edit screen</a>.', 'code-snippets' );
		return $this->manager_note( $snippet, $text, esc_html( $error->getMessage() ) );
	}

	/**
	 * Remove the PHP code from a snippet, keeping everything around it.
	 *
	 * @param string $code Snippet code.
	 *
	 * @return string Code without its PHP blocks.
	 */
	private static function remove_php( string $code ): string {
		$output = '';

		foreach ( split_snippet_code( $code ) as $part ) {
			if ( ! $part['php'] ) {
				$output .= $part['text'];
			}
		}

		return $output;
	}

	/**
	 * Keep shortcode attribute values from being processed as shortcodes again.
	 *
	 * Square brackets in the values become HTML entities, which look the same in the page but are not shortcode syntax.
	 *
	 * @param array<string|int, mixed> $atts Shortcode attributes.
	 *
	 * @return array<string|int, mixed>
	 */
	private static function prepare_variables( array $atts ): array {
		return map_deep(
			$atts,
			static function ( $value ) {
				return is_string( $value ) ? str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], $value ) : $value;
			}
		);
	}

	/**
	 * Retrieve a content snippet from the filesystem or the database.
	 *
	 * @param int  $id      Snippet identifier.
	 * @param bool $network Whether the snippet is network-wide.
	 *
	 * @return Snippet|null
	 */
	private function get_snippet( int $id, bool $network ): ?Snippet {
		if ( ! Snippet_Files::is_active() ) {
			return get_snippet( $id, $network );
		}

		$validated_network = validate_network_param( $network );
		$snippet_data = $this->get_content_file_index( $validated_network )[ $id ] ?? null;

		if ( is_array( $snippet_data ) ) {
			$snippet = new Snippet( $snippet_data );
			$snippet->network = $validated_network;
			load_snippet_settings( $snippet );
			return apply_filters( 'code_snippets/get_snippet', $snippet, $id, $network );
		}

		return get_snippet( $id, $network );
	}

	/**
	 * Read the file index of the content snippets, once per request for each snippets table.
	 *
	 * Every shortcode on a page then takes its snippet from the same copy of the files.
	 *
	 * @param bool $network Whether to read the network-wide (true) or site-wide (false) index.
	 *
	 * @return array<int, mixed> Snippet fields by snippet ID, as the index holds them.
	 */
	private function get_content_file_index( bool $network ): array {
		$table_name = code_snippets()->db->get_table_name( $network );

		if ( ! isset( $this->content_file_index[ $table_name ] ) ) {
			$handler = code_snippets()->snippet_handler_registry->get_handler( 'html' );
			$index_path = Snippet_Files::get_base_dir( Snippet_Files::get_hashed_table_name( $table_name ), $handler->get_dir_name() ) . '/index.php';
			$index = file_exists( $index_path ) ? require $index_path : [];
			$this->content_file_index[ $table_name ] = is_array( $index ) ? $index : [];
		}

		return $this->content_file_index[ $table_name ];
	}

	/**
	 * Drop the copy of a table's content file index kept for this request, after the files were written again.
	 *
	 * @param string $table_name Snippets table name.
	 *
	 * @return void
	 */
	public function forget_content_file_index( string $table_name ) {
		unset( $this->content_file_index[ $table_name ] );
	}

	/**
	 * Render the value of a content shortcode
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 *
	 * @return string Shortcode content.
	 */
	public function render_content_shortcode( array $atts ): string {
		$atts = $this->convert_boolean_attribute_flags( $atts, [ 'network', 'php', 'format', 'shortcodes', 'debug' ] );
		$original_atts = $atts;

		$atts = shortcode_atts(
			[
				'id'         => 0,
				'snippet_id' => 0,
				'network'    => false,
				'php'        => false,
				'format'     => false,
				'shortcodes' => false,
				'debug'      => $this->is_block_editor(),
			],
			$atts,
			self::CONTENT_SHORTCODE
		);

		$id = 0 !== intval( $atts['snippet_id'] ) ? intval( $atts['snippet_id'] ) : intval( $atts['id'] );
		if ( ! $id ) {
			return $this->invalid_id_warning( $id );
		}

		$snippet = $this->get_snippet( $id, (bool) $atts['network'] );

		if ( ! $snippet->id ) {
			return $this->invalid_id_warning( $id );
		}

		if ( 'content' !== $snippet->scope ) {
			/* translators: 1: snippet name, 2: snippet edit link */
			$text = __( '%1$s is not a content snippet, so this shortcode shows nothing. To display its code, turn on "Show this code publicly" on <a href="%2$s">the snippet\'s edit screen</a> and use the source shortcode.', 'code-snippets' );
			return $this->manager_note( $snippet, $text );
		}

		// An inactive snippet renders nothing; snippet managers get a note while editing.
		if ( ! $snippet->active ) {
			/* translators: 1: snippet name, 2: snippet edit link */
			$text = __( '%1$s is currently inactive. You can <a href="%2$s">edit this snippet</a> to activate it and make it visible. This message will not appear in the published post.', 'code-snippets' );
			return $atts['debug'] ? $this->manager_note( $snippet, $text ) : '';
		}

		record_content_use( $snippet );
		$content = $this->evaluate_shortcode_content( $snippet, $original_atts );

		if ( $atts['format'] ) {
			$functions = [ 'wptexturize', 'convert_smilies', 'convert_chars', 'wpautop', 'capital_P_dangit' ];
			foreach ( $functions as $function ) {
				$content = call_user_func( $function, $content );
			}
		}

		if ( $snippet->process_shortcodes ) {
			// Temporarily remove this shortcode from the list to prevent recursion while executing do_shortcode.
			remove_shortcode( self::CONTENT_SHORTCODE );
			$content = do_shortcode( $atts['format'] ? shortcode_unautop( $content ) : $content );
			add_shortcode( self::CONTENT_SHORTCODE, [ $this, 'render_content_shortcode' ] );
		}

		return apply_filters( 'code_snippets/content_shortcode', $content, $snippet, $atts, $original_atts );
	}

	/**
	 * Converts a value and key into an HTML attribute pair.
	 *
	 * @param string $value Attribute value.
	 * @param string $key   Attribute name.
	 *
	 * @return void
	 */
	private static function create_attribute_pair( string &$value, string $key ) {
		$value = sprintf( '%s="%s"', sanitize_key( $key ), esc_attr( $value ) );
	}

	/**
	 * Render the source code of a given snippet
	 *
	 * @param Snippet              $snippet Snippet object.
	 * @param array<string, mixed> $atts    Shortcode attributes.
	 *
	 * @return string Shortcode content.
	 */
	private function render_snippet_source( Snippet $snippet, array $atts = [] ): string {
		$atts = array_merge(
			array(
				'line_numbers'    => false,
				'highlight_lines' => '',
			),
			$atts
		);

		$language = 'css' === $snippet->type ? 'css' : ( 'js' === $snippet->type ? 'js' : 'php' );

		$pre_attributes = array(
			'id'    => "code-snippet-source-$snippet->id",
			'class' => 'code-snippet-source',
		);

		$code_attributes = array(
			'class' => "language-$language",
		);

		if ( $atts['line_numbers'] ) {
			$code_attributes['class'] .= ' line-numbers';
			$pre_attributes['class'] .= ' linkable-line-numbers';
		}

		if ( $atts['highlight_lines'] ) {
			$pre_attributes['data-line'] = $atts['highlight_lines'];
		}

		$pre_attributes = apply_filters( 'code_snippets/prism_pre_attributes', $pre_attributes, $snippet, $atts );
		$code_attributes = apply_filters( 'code_snippets/prism_code_attributes', $code_attributes, $snippet, $atts );

		array_walk( $code_attributes, array( $this, 'create_attribute_pair' ) );
		array_walk( $pre_attributes, array( $this, 'create_attribute_pair' ) );

		$code = 'php' === $snippet->type ? "<?php\n\n$snippet->code" : $snippet->code;

		$output = sprintf(
			'<pre %s><code %s>%s</code></pre>',
			implode( ' ', $pre_attributes ),
			implode( ' ', $code_attributes ),
			esc_html( $code )
		);

		return apply_filters( 'code_snippets/render_source_shortcode', $output, $snippet, $atts );
	}

	/**
	 * Render the value of a source shortcode
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 *
	 * @return string Shortcode content.
	 */
	public function render_source_shortcode( array $atts ): string {
		$atts = $this->convert_boolean_attribute_flags( $atts, [ 'network', 'line_numbers' ] );

		$atts = shortcode_atts(
			array(
				'id'              => 0,
				'snippet_id'      => 0,
				'network'         => false,
				'line_numbers'    => false,
				'highlight_lines' => '',
			),
			$atts,
			self::SOURCE_SHORTCODE
		);

		$id = 0 !== intval( $atts['snippet_id'] ) ? intval( $atts['snippet_id'] ) : intval( $atts['id'] );
		if ( ! $id ) {
			return $this->invalid_id_warning( $id );
		}

		$snippet = $this->get_snippet( $id, (bool) $atts['network'] );

		if ( ! $snippet->id ) {
			return $this->invalid_id_warning( $id );
		}

		if ( ! $this->can_render_snippet_source( $snippet, (bool) $atts['network'] ) ) {
			record_hidden_source_request( $snippet );
			return $this->hidden_source_note( $snippet );
		}

		return $this->render_snippet_source( $snippet, $atts );
	}
}
