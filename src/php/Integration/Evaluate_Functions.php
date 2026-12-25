<?php

namespace Code_Snippets\Integration;

use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\Core\DB;
use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\REST_API\Snippets\Snippets_REST_Controller;
use Throwable;
use WP_User;
use function Code_Snippets\clean_active_snippets_cache;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\code_snippets;
use function Code_Snippets\execute_snippet;
use function Code_Snippets\execute_snippet_from_flat_file;

/**
 * Class for evaluating functions snippets.
 *
 * @package Code_Snippets
 */
class Evaluate_Functions {

	/**
	 * Database class.
	 *
	 * @var DB
	 */
	private DB $db;

	/**
	 * Class constructor.
	 *
	 * @param DB $db Database class instance.
	 */
	public function __construct( DB $db ) {
		$this->db = $db;
		add_action( 'plugins_loaded', [ $this, 'evaluate_early' ], 1 );
		add_filter( 'code_snippets/execute_snippets', [ $this, 'disable_snippet_execution' ], 5 );

		// Only the query var is inspected here. This constructor runs while
		// plugins are still being included, which is before WordPress loads
		// pluggable.php, so a capability check at this point would call an
		// undefined wp_get_current_user() and take the whole request down.
		// Site URLs are left alone: callers append paths to them, REST URLs
		// among them, and a query var in the middle breaks the result.
		if ( self::is_safe_mode_query_var_set() ) {
			add_filter( 'admin_url', [ $this, 'add_safe_mode_query_var' ] );
		}
	}

	/**
	 * Check whether the safe mode query var is present on this request.
	 *
	 * Safe to call at any point, as it reads nothing but the request.
	 *
	 * @return bool
	 */
	public static function is_safe_mode_query_var_set(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return ! empty( $_REQUEST['snippets-safe-mode'] );
	}

	/**
	 * Check if safe mode has been requested via query var.
	 *
	 * Performs a capability check, so must not be called before pluggable
	 * functions are available.
	 *
	 * @return bool
	 */
	public function is_safe_mode_requested(): bool {
		return self::is_safe_mode_query_var_set() && code_snippets()->current_user_can();
	}

	/**
	 * Inject the safe mode query var into URLs
	 *
	 * @param mixed $url Original URL, from an unknown earlier callback.
	 *
	 * @return string Modified URL.
	 */
	public function add_safe_mode_query_var( $url ): string {
		$url = is_string( $url ) ? $url : '';

		// No capability is checked here: doing so resolves the current user,
		// and a plugin that builds a URL while that is under way would arrive
		// back here and restart it. Snippets are only skipped for a user with
		// the capability, which is checked where they are evaluated.
		return add_query_arg( 'snippets-safe-mode', true, $url );
	}

	/**
	 * Retrieve the ID of the snippet addressed by this request's REST route, if any.
	 *
	 * Follows the order WordPress itself uses to pick the route: the rest_route query var
	 * when present, otherwise the path below this site's REST prefix, which permalinks that
	 * keep index.php in the path place after it. Runs before the rewrite rules exist, so the
	 * site's own home path is used to anchor the match.
	 *
	 * @param array<string, string> $url        Parsed request URL.
	 * @param array<string, mixed>  $url_params Parsed query vars.
	 *
	 * @return int Snippet ID, or 0 if the request is not for a single snippet.
	 */
	private function get_requested_snippet_id( array $url, array $url_params ): int {
		if ( isset( $url_params['rest_route'] ) ) {
			$route = is_string( $url_params['rest_route'] ) ? $url_params['rest_route'] : '';
			$route_pattern = preg_quote( '/' . Snippets_REST_Controller::get_base_route(), '#' );
		} else {
			$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			$route = $url['path'] ?? '';
			$route_pattern = preg_quote( $home_path, '#' ) . '(?:/index\.php)?' .
			                 preg_quote( Snippets_REST_Controller::get_prefixed_base_route(), '#' );
		}

		return preg_match( '#^' . $route_pattern . '/(\d+)/?$#', $route, $matches ) ? (int) $matches[1] : 0;
	}

	/**
	 * Identify the user making a REST request, as the REST API will once it runs.
	 *
	 * Login cookies only count together with a valid REST nonce, as the REST API requires.
	 * Application passwords are checked here directly, as WordPress only accepts them once it
	 * has marked the request as a REST request, which happens after snippets are evaluated.
	 *
	 * @return int User ID, or 0 if the request is not authenticated.
	 */
	private function get_rest_user_id(): int {
		$nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : '';
		$user_id = $nonce && wp_verify_nonce( $nonce, 'wp_rest' ) ? get_current_user_id() : 0;

		// Application passwords exist from WordPress 5.6.
		if ( $user_id || ! isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ||
		     ! function_exists( 'wp_authenticate_application_password' ) ) {
			return $user_id;
		}

		$is_api_request = static function () {
			return true;
		};

		add_filter( 'application_password_is_api_request', $is_api_request );

		try {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- credentials are passed to WordPress unchanged, as its own REST authentication does.
			$user = wp_authenticate_application_password( null, $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );
		} finally {
			remove_filter( 'application_password_is_api_request', $is_api_request );
		}

		return $user instanceof WP_User ? $user->ID : 0;
	}

	/**
	 * Retrieve details about the currently edited snippet, if any.
	 *
	 * A snippet only counts as being edited when the request is an authenticated REST call
	 * to that snippet's own route, made by a user who can manage snippets in that table.
	 *
	 * @return ?array{id: int, table: string}
	 */
	private function get_currently_editing_snippet(): ?array {
		if ( ! wp_is_json_request() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return null;
		}

		$url = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		$url = is_array( $url ) ? $url : [];
		$url_params = [];

		if ( ! empty( $url['query'] ) ) {
			wp_parse_str( $url['query'], $url_params );
		}

		$edit_id = $this->get_requested_snippet_id( $url, $url_params );

		if ( ! $edit_id ) {
			return null;
		}

		// The route matches, so it is now worth resolving the user making the request.
		$user_id = $this->get_rest_user_id();
		$network = isset( $url_params['network'] ) && rest_sanitize_boolean( $url_params['network'] );

		if ( ! $user_id || ! code_snippets()->user_can_manage_snippets( $user_id, $network ) ) {
			return null;
		}

		return [
			'id'    => $edit_id,
			'table' => $network ? $this->db->ms_table : $this->db->table,
		];
	}

	/**
	 * Check if the plugin is running in safe mode.
	 *
	 * @return bool
	 *
	 * @noinspection PhpUndefinedConstantInspection
	 */
	public static function is_safe_mode_active(): bool {
		return ( defined( 'CODE_SNIPPETS_SAFE_MODE' ) && CODE_SNIPPETS_SAFE_MODE ) ||
		       ! apply_filters( 'code_snippets/execute_snippets', true );
	}

	/**
	 * Disable snippet execution if the necessary query var is set.
	 *
	 * @param mixed $execute_snippets Current filter value, from an unknown
	 *                                earlier callback.
	 *
	 * @return bool New filter value.
	 */
	public function disable_snippet_execution( $execute_snippets ): bool {
		return $execute_snippets && ! $this->is_safe_mode_requested();
	}

	/**
	 * Quickly deactivate a snippet with minimal overhead.
	 *
	 * @param int    $snippet_id ID of the snippet to deactivate.
	 * @param string $table_name Name of the table where the snippet is stored.
	 *
	 * @return void
	 */
	private function quick_deactivate_snippet( int $snippet_id, string $table_name ) {
		global $wpdb;

		$active_shared_ids = get_option( 'active_shared_network_snippets', [] );
		$active_shared_ids = is_array( $active_shared_ids )
			? array_map( 'intval', $active_shared_ids )
			: [];

		if ( $table_name === $this->db->ms_table && in_array( $snippet_id, $active_shared_ids, true ) ) {
			unset( $active_shared_ids[ array_search( $snippet_id, $active_shared_ids, true ) ] );
			$active_shared_ids = array_values( $active_shared_ids );
			update_option( 'active_shared_network_snippets', $active_shared_ids );
			clean_active_snippets_cache( $table_name );
		} else {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
			$wpdb->update(
				$table_name,
				[ 'active' => '0' ],
				[ 'id' => $snippet_id ],
				[ '%d' ],
				[ '%d' ]
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			clean_snippets_cache( $table_name );

			$network = $table_name === $this->db->ms_table;
			do_action( 'code_snippets/deactivate_snippet', $snippet_id, $network );
		}
	}

	/**
	 * Evaluate a snippet.
	 *
	 * @param array       $snippet      Snippet data.
	 * @param string|null $file_path    Path to the snippet file, or null if executing from the database.
	 * @param array|null  $edit_snippet Data of snippet currently being edited, if applicable.
	 *
	 * @return void
	 */
	private function evaluate_snippet( array $snippet, ?string $file_path, ?array $edit_snippet ) {
		$snippet_id = $snippet['id'];
		$code = $snippet['code'];
		$table_name = $snippet['table'];

		// If the snippet is a single-use snippet, deactivate it before execution to ensure that the process always happens.
		if ( 'single-use' === $snippet['scope'] ) {
			$this->quick_deactivate_snippet( $snippet_id, $table_name );
		}

		if ( ! is_null( $edit_snippet ) && $edit_snippet['id'] === $snippet_id && $edit_snippet['table'] === $table_name ) {
			return;
		}

		if ( apply_filters( 'code_snippets/allow_execute_snippet', true, $snippet_id, $table_name ) ) {
			$is_site_snippet = $this->db->table === $table_name;
			Crash_Recorder::start( $is_site_snippet ? (int) $snippet_id : null );

			$result = is_null( $file_path )
				? execute_snippet( $code, $snippet_id )
				: execute_snippet_from_flat_file( $code, $file_path, $snippet_id );

			Crash_Recorder::finish();

			if ( $is_site_snippet && $result instanceof Throwable ) {
				Crash_Recorder::record_error( (int) $snippet_id, $result );
			}
		}
	}

	/**
	 * Evaluate applicable active snippets as early as possible.
	 *
	 * @return bool True if snippets were evaluated, false if safe mode is active.
	 */
	public function evaluate_early(): bool {
		if ( self::is_safe_mode_active() ) {
			return false;
		}

		if ( Snippet_Files::is_active() ) {
			return $this->evaluate_file_snippets();
		}

		return $this->evaluate_db_snippets();
	}

	/**
	 * Evaluate active snippets stored in the database.
	 *
	 * @return bool True on completion.
	 */
	public function evaluate_db_snippets(): bool {
		$scopes = [ 'global', 'single-use', is_admin() ? 'admin' : 'front-end' ];
		$active_snippets = $this->db->fetch_active_snippets( $scopes );
		$edit_snippet = $this->get_currently_editing_snippet();

		foreach ( $active_snippets as $snippet ) {
			if ( 'condition' !== $snippet['scope'] ) {
				$this->evaluate_snippet( $snippet, null, $edit_snippet );
			}
		}

		return true;
	}

	/**
	 * Evaluate active snippets stored in flat files.
	 *
	 * @return bool True on completion.
	 */
	private function evaluate_file_snippets(): bool {
		$type = 'php';
		$scopes = [ 'global', 'single-use', is_admin() ? 'admin' : 'front-end' ];
		$snippets = Snippet_Files::get_active_snippets_from_flat_files( $scopes, $type );
		$edit_snippet = $this->get_currently_editing_snippet();

		foreach ( $snippets as $snippet ) {
			if ( 'condition' !== $snippet['scope'] ) {
				$table_name = Snippet_Files::get_hashed_table_name( $snippet['table'] );
				$base_path = Snippet_Files::get_base_dir( $table_name, $type );
				$file = $base_path . '/' . $snippet['id'] . '.' . $type;

				$this->evaluate_snippet( $snippet, $file, $edit_snippet );
			}
		}

		return true;
	}
}
