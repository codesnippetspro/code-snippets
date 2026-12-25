<?php
/**
 * Functions to perform snippet operations
 *
 * @package Code_Snippets
 */

namespace Code_Snippets;

use Exception;
use Code_Snippets\Model\Snippet;
use Code_Snippets\Utils\Validator;
use Throwable;
use function Code_Snippets\Utils\get_self_option;
use function Code_Snippets\Utils\validate_network_param;
use function Code_Snippets\Utils\update_self_option;

defined( 'ABSPATH' ) || exit;

/**
 * Get the locked status for a snippet from wp_options.
 *
 * @param int       $snippet_id Snippet ID.
 * @param bool|null $network    Whether the snippet is network-wide (true) or site-wide (false).
 *
 * @return bool Whether the snippet is locked.
 */
function is_snippet_locked( int $snippet_id, ?bool $network = null ): bool {
	$network = validate_network_param( $network );
	$locked_snippets = get_self_option( $network, 'code_snippets_locked', [] );

	return isset( $locked_snippets[ $snippet_id ] ) && $locked_snippets[ $snippet_id ];
}

/**
 * Set the locked status for a snippet in wp_options.
 *
 * @param int       $snippet_id Snippet ID.
 * @param bool      $locked     Whether the snippet should be locked.
 * @param bool|null $network    Whether the snippet is network-wide (true) or site-wide (false).
 *
 * @return void
 */
function set_snippet_locked( int $snippet_id, bool $locked, ?bool $network = null ): void {
	$network = validate_network_param( $network );
	$locked_snippets = get_self_option( $network, 'code_snippets_locked', [] );

	if ( $locked ) {
		$locked_snippets[ $snippet_id ] = true;
	} else {
		unset( $locked_snippets[ $snippet_id ] );
	}

	update_self_option( $network, 'code_snippets_locked', $locked_snippets );
}

/**
 * Options holding the per-snippet settings that only snippet managers choose, keyed by setting name.
 *
 * Stored like the locked status, outside the snippets table.
 */
const SNIPPET_SETTING_OPTIONS = [
	'public_source'      => 'code_snippets_public_source',
	'run_php'            => 'code_snippets_run_php',
	'process_shortcodes' => 'code_snippets_process_shortcodes',
];

/**
 * Read a per-snippet setting.
 *
 * @param int       $snippet_id Snippet ID.
 * @param string    $setting    Setting name, a key of SNIPPET_SETTING_OPTIONS.
 * @param bool|null $network    Whether the snippet is network-wide (true) or site-wide (false).
 *
 * @return bool Whether the setting is on.
 */
function get_snippet_setting( int $snippet_id, string $setting, ?bool $network = null ): bool {
	$values = get_self_option( validate_network_param( $network ), SNIPPET_SETTING_OPTIONS[ $setting ], [] );

	return is_array( $values ) && ! empty( $values[ $snippet_id ] );
}

/**
 * Load the per-snippet settings into a snippet object.
 *
 * @param Snippet $snippet Snippet with an ID and network value.
 *
 * @return void
 */
function load_snippet_settings( Snippet $snippet ): void {
	foreach ( array_keys( SNIPPET_SETTING_OPTIONS ) as $setting ) {
		$snippet->$setting = $snippet->id > 0 && get_snippet_setting( $snippet->id, $setting, $snippet->network );
	}

	if ( $snippet->public_source ) {
		$stored = get_self_option( validate_network_param( $snippet->network ), SNIPPET_SETTING_OPTIONS['public_source'], [] );
		$fingerprint = $stored[ $snippet->id ] ?? null;
		$snippet->public_source = is_string( $fingerprint ) && hash_equals( $fingerprint, get_snippet_code_fingerprint( $snippet->code ) );
	}
}

/**
 * Build the fingerprint kept with "Show this code publicly", so the setting applies only to the code it was given for.
 *
 * The settings are stored apart from the snippets table, keyed by ID. When that table is replaced on its own, for
 * example by restoring only the table, another snippet can end up with the ID; its code then stays hidden.
 *
 * @param string $code Snippet code.
 *
 * @return string
 */
function get_snippet_code_fingerprint( string $code ): string {
	return substr( md5( $code ), 0, 12 );
}

/**
 * Find the snippets whose "Show this code publicly" setting no longer matches their code, so it counts as off.
 *
 * Only the snippets in that setting's list are checked.
 *
 * @param bool|null $network Whether to check network-wide (true) or site-wide (false) snippets.
 *
 * @return Snippet[]
 */
function get_snippets_with_paused_public_source( ?bool $network = null ): array {
	$network = validate_network_param( $network );
	$stored = get_self_option( $network, SNIPPET_SETTING_OPTIONS['public_source'], [] );

	if ( ! is_array( $stored ) || ! $stored ) {
		return [];
	}

	$snippets = get_snippets( array_map( 'intval', array_keys( $stored ) ), $network );

	return array_values(
		array_filter(
			$snippets,
			static function ( Snippet $snippet ): bool {
				return ! $snippet->public_source;
			}
		)
	);
}

/**
 * Settle paused "Show this code publicly" settings once a snippet manager has looked at the snippets.
 *
 * @param int[]     $ids     IDs of the snippets the manager was shown; others are left alone.
 * @param bool      $confirm Whether to turn the setting on for each snippet's current code, or off.
 * @param bool|null $network Whether the snippets are network-wide (true) or site-wide (false).
 *
 * @return void
 */
function settle_paused_public_source( array $ids, bool $confirm, ?bool $network = null ): void {
	foreach ( get_snippets_with_paused_public_source( $network ) as $snippet ) {
		if ( in_array( $snippet->id, $ids, true ) ) {
			$settings = $snippet->get_settings();
			$settings['public_source'] = $confirm;
			store_snippet_settings( $snippet->id, $settings, $snippet->network, $snippet->code );
		}
	}
}

/**
 * Store the per-snippet settings of a snippet, or clear them.
 *
 * Every value is written, so a snippet never takes over a value left behind by an earlier snippet with the same ID.
 *
 * @param int                      $snippet_id Snippet ID.
 * @param array<string, bool>|null $values     Setting values to store, or null to clear every setting.
 * @param bool|null                $network    Whether the snippet is network-wide (true) or site-wide (false).
 * @param string                   $code       Snippet code the settings are given for.
 *
 * @return void
 */
function store_snippet_settings( int $snippet_id, ?array $values, ?bool $network = null, string $code = '' ): void {
	$network = validate_network_param( $network );

	foreach ( SNIPPET_SETTING_OPTIONS as $setting => $option ) {
		$stored = get_self_option( $network, $option, [] );
		$stored = is_array( $stored ) ? $stored : [];

		if ( ! empty( $values[ $setting ] ) ) {
			$stored[ $snippet_id ] = 'public_source' === $setting ? get_snippet_code_fingerprint( $code ) : true;
		} else {
			unset( $stored[ $snippet_id ] );
		}

		update_self_option( $network, $option, $stored );
	}

	if ( null === $values || ! empty( $values['public_source'] ) ) {
		remove_from_snippet_use_list( HIDDEN_SOURCE_OPTION, $snippet_id, $network );
	}

	// Saving a snippet's settings replaces what the update set for it, so the update notice no longer names it.
	remove_from_snippet_use_list( CONTENT_USE_OPTION, $snippet_id, $network );
	forget_settings_update_snippet( $snippet_id, $network );

	// Cached snippet objects carry the settings they were loaded with.
	clean_snippets_cache( code_snippets()->db->get_table_name( $network ) );
}

/**
 * Option listing the snippets whose code a page tried to show while "Show this code publicly" was off.
 */
const HIDDEN_SOURCE_OPTION = 'code_snippets_hidden_source';

/**
 * Option listing the content snippets named by the update notice that a page has shown since the update.
 */
const CONTENT_USE_OPTION = 'code_snippets_content_use';

/**
 * Number of snippets each list of snippet use keeps.
 */
const SNIPPET_USE_LIMIT = 100;

/**
 * Lists in the update notice option that name content snippets.
 */
const SETTINGS_UPDATE_LISTS = [ 'run_php', 'process_shortcodes', 'unchanged' ];

/**
 * Read a list of snippets that pages used.
 *
 * Each list holds the snippet IDs in the order they were first listed, and how many IDs were ever added, so that a
 * dismissed notice about the list comes back only when a new snippet joins it.
 *
 * @param string    $option  HIDDEN_SOURCE_OPTION or CONTENT_USE_OPTION.
 * @param bool|null $network Whether to read the network-wide (true) or site-wide (false) list.
 *
 * @return array{ids: int[], added: int}
 */
function get_snippet_use_list( string $option, ?bool $network = null ): array {
	$stored = get_self_option( validate_network_param( $network ), $option, [] );
	$stored = is_array( $stored ) ? $stored : [];
	$ids = isset( $stored['ids'] ) && is_array( $stored['ids'] ) ? array_map( 'intval', $stored['ids'] ) : [];
	$ids = array_filter(
		$ids,
		static function ( int $id ): bool {
			return $id > 0;
		}
	);
	$ids = array_slice( array_values( array_unique( $ids ) ), 0, SNIPPET_USE_LIMIT );

	return [
		'ids'   => $ids,
		'added' => max( count( $ids ), isset( $stored['added'] ) ? (int) $stored['added'] : 0 ),
	];
}

/**
 * Add a snippet to a list of snippets that pages used.
 *
 * Writes only when the snippet is not listed yet, still exists and the list has room, so showing the same page again
 * costs a read. Two pages adding different snippets at the same moment can leave one of them out; it is added the next
 * time its page is shown.
 *
 * @param string  $option  HIDDEN_SOURCE_OPTION or CONTENT_USE_OPTION.
 * @param Snippet $snippet Snippet a page used.
 *
 * @return void
 */
function add_to_snippet_use_list( string $option, Snippet $snippet ): void {
	$network = validate_network_param( $snippet->network );
	$list = get_snippet_use_list( $option, $network );

	if ( in_array( $snippet->id, $list['ids'], true ) || count( $list['ids'] ) >= SNIPPET_USE_LIMIT ) {
		return;
	}

	if ( ! snippet_row_exists( $snippet->id, $network ) ) {
		return;
	}

	$list['ids'][] = $snippet->id;
	++$list['added'];
	update_self_option( $network, $option, $list );
}

/**
 * Take a snippet off a list of snippets that pages used.
 *
 * @param string    $option     HIDDEN_SOURCE_OPTION or CONTENT_USE_OPTION.
 * @param int       $snippet_id Snippet ID.
 * @param bool|null $network    Whether the snippet is network-wide (true) or site-wide (false).
 *
 * @return void
 */
function remove_from_snippet_use_list( string $option, int $snippet_id, ?bool $network = null ): void {
	$network = validate_network_param( $network );
	$list = get_snippet_use_list( $option, $network );
	$ids = array_values( array_diff( $list['ids'], [ $snippet_id ] ) );

	if ( count( $ids ) !== count( $list['ids'] ) ) {
		$list['ids'] = $ids;
		update_self_option( $network, $option, $list );
	}
}

/**
 * Remember that a page tried to show a snippet's code while "Show this code publicly" was off.
 *
 * @param Snippet $snippet Snippet whose code was hidden.
 *
 * @return void
 */
function record_hidden_source_request( Snippet $snippet ): void {
	if ( $snippet->id > 0 && ! $snippet->public_source && ! $snippet->trashed ) {
		add_to_snippet_use_list( HIDDEN_SOURCE_OPTION, $snippet );
	}
}

/**
 * Remember that a page showed a content snippet whose settings the update set up.
 *
 * @param Snippet $snippet Content snippet a page showed.
 *
 * @return void
 */
function record_content_use( Snippet $snippet ): void {
	if ( $snippet->id <= 0 || $snippet->trashed || 'content' !== $snippet->scope ) {
		return;
	}

	if ( in_array( $snippet->id, get_settings_update_snippet_ids( validate_network_param( $snippet->network ) ), true ) ) {
		add_to_snippet_use_list( CONTENT_USE_OPTION, $snippet );
	}
}

/**
 * Read the IDs of the content snippets whose settings the update set up and still names in its notice.
 *
 * @param bool $network Whether to read the network-wide (true) or site-wide (false) notice.
 *
 * @return int[]
 */
function get_settings_update_snippet_ids( bool $network ): array {
	$changes = get_self_option( $network, Core\Upgrader::SETTINGS_NOTICE_OPTION );
	$ids = [];

	foreach ( SETTINGS_UPDATE_LISTS as $list ) {
		if ( is_array( $changes ) && isset( $changes[ $list ] ) && is_array( $changes[ $list ] ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $changes[ $list ] ) );
		}
	}

	return $ids;
}

/**
 * Stop naming a snippet in the update notice.
 *
 * @param int  $snippet_id Snippet ID.
 * @param bool $network    Whether the snippet is network-wide (true) or site-wide (false).
 *
 * @return void
 */
function forget_settings_update_snippet( int $snippet_id, bool $network ): void {
	$changes = get_self_option( $network, Core\Upgrader::SETTINGS_NOTICE_OPTION );

	if ( ! is_array( $changes ) ) {
		return;
	}

	$changed = false;

	foreach ( SETTINGS_UPDATE_LISTS as $list ) {
		if ( isset( $changes[ $list ] ) && is_array( $changes[ $list ] ) ) {
			$ids = array_map( 'intval', $changes[ $list ] );
			$kept = array_values( array_diff( $ids, [ $snippet_id ] ) );

			if ( count( $kept ) !== count( $ids ) ) {
				$changes[ $list ] = $kept;
				$changed = true;
			}
		}
	}

	if ( $changed ) {
		update_self_option( $network, Core\Upgrader::SETTINGS_NOTICE_OPTION, $changes );
	}
}

/**
 * Determine whether the snippets table has a row for a snippet, without relying on cached snippet objects.
 *
 * A snippet can be loaded from a flat file or a cache after its row was removed, for example when the table was
 * changed outside the plugin.
 *
 * @param int  $snippet_id Snippet ID.
 * @param bool $network    Whether to look in the network-wide (true) or site-wide (false) table.
 *
 * @return bool
 */
function snippet_row_exists( int $snippet_id, bool $network ): bool {
	global $wpdb;
	$table_name = code_snippets()->db->get_table_name( $network );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; the ID is prepared.
	$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_name WHERE id = %d", $snippet_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching

	return (int) $count > 0;
}

/**
 * Determine whether snippet code contains PHP.
 *
 * @param string $code Snippet code.
 *
 * @return bool
 */
function snippet_code_has_php( string $code ): bool {
	// The same split decides which parts are left out when PHP does not run, so the two always agree.
	foreach ( split_snippet_code( $code ) as $part ) {
		if ( $part['php'] ) {
			return true;
		}
	}

	return false;
}

/**
 * Split snippet code into the parts that are PHP and the parts that are output as written.
 *
 * An XML declaration, as at the start of inline SVG, is output as written, also where short open tags are on.
 *
 * @param string $code Snippet code.
 *
 * @return array<array{php: bool, text: string}> Parts of the code, in order.
 */
function split_snippet_code( string $code ): array {
	$tokens = token_get_all( $code );
	$parts = [];
	$in_declaration = false;

	foreach ( $tokens as $index => $token ) {
		$type = is_array( $token ) ? $token[0] : null;
		$text = is_array( $token ) ? $token[1] : $token;

		if ( T_OPEN_TAG === $type && '<?' === $text ) {
			$next = $tokens[ $index + 1 ] ?? null;
			$in_declaration = is_array( $next ) && T_STRING === $next[0] && 'xml' === strtolower( $next[1] );
		}

		$parts[] = [
			'php'  => T_INLINE_HTML !== $type && ! $in_declaration,
			'text' => $text,
		];

		if ( T_CLOSE_TAG === $type ) {
			$in_declaration = false;
		}
	}

	return $parts;
}

/**
 * Determine whether snippet code contains shortcode text.
 *
 * @param string $code Snippet code.
 *
 * @return bool
 */
function snippet_code_has_shortcode( string $code ): bool {
	return 1 === preg_match( '/\[\/?[a-zA-Z][\w-]*(?:\s[^\[\]]*)?\/?\]/', $code );
}

/**
 * Choose the content settings of a snippet that arrives from outside the editor, such as an import or a download.
 *
 * Such a snippet never arrives with its source shown publicly. A content setting the incoming data does not give is
 * decided from the code, as on the update that introduced these settings.
 *
 * @param Snippet              $snippet  Snippet built from the incoming data.
 * @param array<string, mixed> $incoming Incoming data, for telling which settings it gives.
 *
 * @return void
 */
function apply_incoming_snippet_settings( Snippet $snippet, array $incoming = [] ): void {
	$snippet->public_source = false;
	set_content_settings_from_code( $snippet, $incoming );
}

/**
 * Set "Evaluate PHP code" and "Evaluate additional shortcode tags" of a snippet from its code, unless they were given.
 *
 * @param Snippet              $snippet Snippet to set up.
 * @param array<string, mixed> $given   Values that came with the snippet, keyed by field name.
 *
 * @return void
 */
function set_content_settings_from_code( Snippet $snippet, array $given = [] ): void {
	if ( ! array_key_exists( 'run_php', $given ) ) {
		$snippet->run_php = 'content' === $snippet->scope && snippet_code_has_php( $snippet->code );
	}

	if ( ! array_key_exists( 'process_shortcodes', $given ) ) {
		$snippet->process_shortcodes = 'content' === $snippet->scope && snippet_code_has_shortcode( $snippet->code );
	}
}

/**
 * Clean the cache where active snippets are stored.
 *
 * @param string              $table_name Snippets table name.
 * @param array<string>|false $scopes     List of scopes. Optional. If not provided, will flush the cache for all scopes.
 *
 * @return void
 */
function clean_active_snippets_cache( string $table_name, $scopes = false ) {
	$scope_groups = $scopes
		? [ $scopes ]
		: [
			// Content snippets.
			[ 'head-content', 'body-content', 'footer-content' ],

			// Function snippets.
			[ 'global', 'single-use', 'front-end' ],
			[ 'global', 'single-use', 'admin' ],
		];

	foreach ( $scope_groups as $scopes ) {
		wp_cache_delete( sprintf( 'active_snippets_%s_%s', sanitize_key( join( '_', $scopes ) ), $table_name ), CACHE_GROUP );
	}

	// The content shortcodes read the same files through their own copy of the index.
	if ( isset( code_snippets()->shortcodes ) ) {
		code_snippets()->shortcodes->forget_content_file_index( $table_name );
	}
}

/**
 * Flush all snippets caches for a given database table.
 *
 * @param string $table_name Snippets table name.
 *
 * @return void
 */
function clean_snippets_cache( string $table_name ) {
	wp_cache_delete( "all_snippet_tags_$table_name", CACHE_GROUP );
	wp_cache_delete( "all_snippets_$table_name", CACHE_GROUP );
	clean_active_snippets_cache( $table_name );
}

/**
 * Flush an entire cache group, where the object cache supports it.
 *
 * Not all persistent cache drop-ins implement group flushing, and the function
 * itself only exists from WordPress 6.1, so both are checked before use. A
 * failure is not important: cache groups are scoped to the plugin version, so
 * flushing is housekeeping rather than something correctness depends on, and
 * anything left behind is evicted by the cache in its own time.
 *
 * @param string $group Cache group to flush.
 *
 * @return bool Whether the group was flushed.
 */
function flush_cache_group( string $group ): bool {
	/**
	 * Short-circuits flushing a cache group.
	 *
	 * Returning a boolean skips the object cache entirely: false makes the
	 * caller fall back to deleting the known keys one by one, for a cache
	 * that reports group support it does not really have.
	 *
	 * @param bool|null $flushed Whether the group was flushed, or null to let the cache try.
	 * @param string    $group   Cache group.
	 */
	$flushed = apply_filters( 'code_snippets/pre_flush_cache_group', null, $group );

	if ( null !== $flushed ) {
		return (bool) $flushed;
	}

	if ( ! function_exists( 'wp_cache_flush_group' ) ||
	     ! function_exists( 'wp_cache_supports' ) ||
	     ! wp_cache_supports( 'flush_group' ) ) {
		return false;
	}

	return wp_cache_flush_group( $group );
}

/**
 * Flush the cache groups belonging to other versions of the plugin.
 *
 * @param string $previous_version Version the site was running beforehand.
 *
 * @return void
 */
function flush_versioned_cache_groups( string $previous_version ): void {
	if ( '' !== $previous_version && PLUGIN_VERSION !== $previous_version ) {
		flush_cache_group( CACHE_GROUP_BASE . '_' . $previous_version );
	}

	// Versions before the group was scoped wrote to the unscoped group, and no
	// version that scopes it ever writes there again. Clearing it means a site
	// upgrading from 3.10.0 or 3.10.1 sheds the objects that would otherwise
	// still be waiting to break its next rollback.
	flush_cache_group( CACHE_GROUP_BASE );

	// Where the cache cannot flush a whole group, the keys this plugin writes
	// are deleted one by one instead, so an uninstall followed by a reinstall
	// of the same version cannot read snippets that no longer exist.
	if ( ! flush_cache_group( CACHE_GROUP ) ) {
		flush_known_cache_keys();
	}
}

/**
 * Delete every key this plugin is known to write in its current cache group.
 *
 * @return void
 */
function flush_known_cache_keys(): void {
	// Both tables' keys go, whether this is a network: deleting a key
	// that was never written does not cost anything, and it keeps one path to test.
	$tables = [ code_snippets()->db->get_table_name( false ), code_snippets()->db->get_table_name( true ) ];

	foreach ( array_unique( $tables ) as $table ) {
		clean_snippets_cache( $table );
	}

	wp_cache_delete( Settings\CACHE_KEY, CACHE_GROUP );
}

/**
 * Retrieve a list of snippets from the database.
 * Read operation.
 *
 * @param array<string> $ids     The IDs of the snippets to fetch.
 * @param bool|null     $network Retrieve multisite-wide snippets (true) or site-wide snippets (false).
 *
 * @return Snippet[] List of Snippet objects.
 *
 * @since 2.0
 */
function get_snippets( array $ids = [], ?bool $network = null ): array {
	global $wpdb;

	// If only one ID has been passed in, defer to the get_snippet() function.
	$ids_count = count( $ids );
	if ( 1 === $ids_count ) {
		return [ get_snippet( $ids[0], $network ) ];
	}

	$network = validate_network_param( $network );
	$table_name = code_snippets()->db->get_table_name( $network );

	$snippets = wp_cache_get( "all_snippets_$table_name", CACHE_GROUP );

	// Fetch all snippets from the database if none are cached.
	if ( ! is_array( $snippets ) ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
		$results = $wpdb->get_results( "SELECT * FROM $table_name", ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$snippets = $results
			? array_map(
				function ( $snippet_data ) use ( $network ) {
					$snippet_data['network'] = $network;
					$snippet = new Snippet( $snippet_data );
					// Load locked from wp_options.
					if ( $snippet->id > 0 ) {
						$snippet->locked = is_snippet_locked( $snippet->id, $network );
					}
					load_snippet_settings( $snippet );
					return $snippet;
				},
				$results
			)
			: [];

		$snippets = apply_filters( 'code_snippets/get_snippets', $snippets, $network );

		if ( 0 === $ids_count ) {
			wp_cache_set( "all_snippets_$table_name", $snippets, CACHE_GROUP );
		}
	}

	// If a list of IDs are provided, narrow down the snippets list.
	if ( $ids_count > 0 ) {
		$ids = array_map( 'intval', $ids );
		return array_values(
			array_filter(
				$snippets,
				function ( Snippet $snippet ) use ( $ids ) {
					return in_array( $snippet->id, $ids, true );
				}
			)
		);
	}

	return $snippets;
}

/**
 * Gets all used tags from the database.
 * Read operation.
 *
 * @since 2.0
 */
function get_all_snippet_tags() {
	global $wpdb;
	$table_name = code_snippets()->db->get_table_name();
	$cache_key = "all_snippet_tags_$table_name";

	$tags = wp_cache_get( $cache_key, CACHE_GROUP );
	if ( $tags ) {
		return $tags;
	}

	// Grab all tags from the database.
	$tags = array();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
	$all_tags = $wpdb->get_col( "SELECT tags FROM $table_name" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

	// Merge all tags into a single array.
	foreach ( $all_tags as $snippet_tags ) {
		$snippet_tags = code_snippets_build_tags_array( $snippet_tags );
		$tags = array_merge( $snippet_tags, $tags );
	}

	// Remove duplicate tags.
	$tags = array_values( array_unique( $tags, SORT_REGULAR ) );
	wp_cache_set( $cache_key, $tags, CACHE_GROUP );
	return $tags;
}

/**
 * Make sure that the tags are a valid array.
 *
 * @param array|string $tags The tags to convert into an array.
 *
 * @return array<string> The converted tags.
 *
 * @since 2.0.0
 */
function code_snippets_build_tags_array( $tags ): array {

	/* If there are no tags set, return an empty array. */
	if ( empty( $tags ) ) {
		return array();
	}

	/* If the tags are set as a string, convert them into an array. */
	if ( is_string( $tags ) ) {
		$tags = wp_strip_all_tags( $tags );
		$tags = str_replace( ', ', ',', $tags );
		$tags = explode( ',', $tags );
	}

	/* If we still don't have an array, just convert whatever we do have into one. */
	return (array) $tags;
}

/**
 * Retrieve a single snippets from the database.
 * Will return empty snippet object if no snippet ID is specified.
 * Read operation.
 *
 * @param int       $id      The ID of the snippet to retrieve. 0 to build a new snippet.
 * @param bool|null $network Retrieve a multisite-wide snippet (true) or site-wide snippet (false).
 *
 * @return ?Snippet A single snippet object.
 *
 * @since 2.0.0
 */
function get_snippet( int $id = 0, ?bool $network = null ): ?Snippet {
	global $wpdb;

	$id = absint( $id );
	$network = validate_network_param( $network );
	$table_name = code_snippets()->db->get_table_name( $network );

	if ( 0 === $id ) {
		// If an invalid ID is provided, then return an empty snippet object.
		$snippet = new Snippet();

	} else {
		$cached_snippets = wp_cache_get( "all_snippets_$table_name", CACHE_GROUP );

		// Attempt to fetch snippet from the cached list, if it exists.
		if ( is_array( $cached_snippets ) ) {
			foreach ( $cached_snippets as $snippet ) {
				if ( $snippet->id === $id ) {
					return apply_filters( 'code_snippets/get_snippet', $snippet, $id, $network );
				}
			}
		}

		// Otherwise, retrieve the snippet from the database.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
		$snippet_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$snippet = new Snippet( $snippet_data );
	}

	$snippet->network = $network;

	// Load locked from wp_options if snippet has an ID.
	if ( $snippet->id > 0 ) {
		$snippet->locked = is_snippet_locked( $snippet->id, $network );
	}

	load_snippet_settings( $snippet );

	return apply_filters( 'code_snippets/get_snippet', $snippet, $id, $network );
}


/**
 * Ensure the list of shared network snippets is correct if one has been recently active or deactivated.
 * Write operation.
 *
 * @access private
 *
 * @param Snippet[] $snippets Snippets that was recently updated.
 *
 * @return bool Whether an update was performed.
 */
function update_shared_network_snippets( array $snippets ): bool {
	$shared_ids = [];
	$unshared_ids = [];

	if ( ! is_multisite() ) {
		return false;
	}

	foreach ( $snippets as $snippet ) {
		if ( $snippet->network ) {
			if ( $snippet->shared_network ) {
				$shared_ids[] = $snippet->id;
			} else {
				$unshared_ids[] = $snippet->id;
			}
		}
	}

	if ( ! $shared_ids && ! $unshared_ids ) {
		return false;
	}

	$existing_shared_ids = get_site_option( 'shared_network_snippets', [] );
	$updated_shared_ids = array_values( array_unique( array_diff( array_merge( $existing_shared_ids, $shared_ids ), $unshared_ids ) ) );

	if ( $existing_shared_ids === $updated_shared_ids ) {
		return false;
	}

	update_site_option( 'shared_network_snippets', $updated_shared_ids );

	// Deactivate the snippet on all sites if necessary.
	if ( $unshared_ids ) {
		// Every site, not the first hundred that get_sites() returns by default:
		// one left out would keep running a snippet that is no longer shared.
		$sites = get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			]
		);

		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$active_shared_ids = get_option( 'active_shared_network_snippets' );

			if ( is_array( $active_shared_ids ) ) {
				$active_shared_ids = array_values( array_diff( $active_shared_ids, $unshared_ids ) );
				update_option( 'active_shared_network_snippets', $active_shared_ids );
			}

			clean_active_snippets_cache( code_snippets()->db->ms_table );

			// Each switch is undone before the next, as one restore only steps
			// back a single switch and would leave the request on another site.
			restore_current_blog();
		}
	}

	return true;
}

/**
 * Activates a snippet.
 * Write operation.
 *
 * @param int       $id      ID of the snippet to activate.
 * @param bool|null $network Whether the snippets are multisite-wide (true) or site-wide (false).
 *
 * @return Snippet|string Snippet object on success, error message on failure.
 * @since 2.0.0
 */
function activate_snippet( int $id, ?bool $network = null ) {
	global $wpdb;
	$network = validate_network_param( $network );
	$table_name = code_snippets()->db->get_table_name( $network );

	// Retrieve the snippet code from the database for validation before activating.
	$snippet = get_snippet( $id, $network );

	if ( 0 === $snippet->id ) {
		// translators: %d: snippet identifier.
		return sprintf( __( 'Could not locate snippet with ID %d.', 'code-snippets' ), $id );
	}

	if ( 'php' === $snippet->type ) {
		$validator = new Validator( $snippet->code );
		if ( $validator->validate() ) {
			return __( 'Could not activate snippet: code did not pass validation.', 'code-snippets' );
		}
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
	$result = $wpdb->update(
		$table_name,
		array( 'active' => '1' ),
		array( 'id' => $id ),
		array( '%d' ),
		array( '%d' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

	if ( ! $result ) {
		return __( 'Could not activate snippet.', 'code-snippets' );
	}

	// Read back over a cleared cache, so what follows sees the snippet as
	// active rather than as it was fetched for validation above.
	clean_snippets_cache( $table_name );
	$snippet = get_snippet( $id, $network );

	update_shared_network_snippets( [ $snippet ] );
	do_action( 'code_snippets/activate_snippet', $snippet, $network );
	clean_snippets_cache( $table_name );
	return $snippet;
}

/**
 * Activates multiple snippets.
 * Write operation.
 *
 * @param array<int> $ids     The IDs of the snippets to activate.
 * @param bool|null  $network Whether the snippets are multisite-wide (true) or site-wide (false).
 *
 * @return Snippet[]|null Snippets which were successfully activated, or null on failure.
 *
 * @since 2.0.0
 */
function activate_snippets( array $ids, ?bool $network = null ): ?array {
	global $wpdb;
	$network = validate_network_param( $network );
	$table_name = code_snippets()->db->get_table_name( $network );

	$snippets = get_snippets( $ids, $network );

	if ( ! $snippets ) {
		return null;
	}

	// Loop through each snippet code and validate individually.
	$valid_ids = [];
	$valid_snippets = [];

	// Names claimed by snippets already accepted into this batch. A snippet is
	// otherwise validated only against what PHP has declared so far, which does
	// not include the other snippets about to be activated alongside it.
	$claimed_identifiers = [];

	foreach ( $snippets as $snippet ) {
		// Only PHP is validated. The validator looks for redeclarations of
		// existing PHP functions and classes, which says nothing meaningful
		// about CSS or JavaScript.
		if ( 'php' !== $snippet->type ) {
			$valid_ids[] = $snippet->id;
			$valid_snippets[] = $snippet;
			continue;
		}

		$validator = new Validator( $snippet->code, $claimed_identifiers );
		$code_error = $validator->validate();

		if ( ! $code_error ) {
			$claimed_identifiers = $validator->get_claimed_identifiers();
			$valid_ids[] = $snippet->id;
			$valid_snippets[] = $snippet;
		}
	}

	// If there are no valid snippets, then we're done.
	if ( ! $valid_ids ) {
		return null;
	}

	// Build a SQL query containing all IDs, as wpdb::update does not support OR conditionals.
	$ids_format = implode( ',', array_fill( 0, count( $valid_ids ), '%d' ) );

	// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
	$rows_updated = $wpdb->query( $wpdb->prepare( "UPDATE $table_name SET active = 1 WHERE id IN ($ids_format)", $valid_ids ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

	if ( ! $rows_updated ) {
		return null;
	}

	clean_snippets_cache( $table_name );

	update_shared_network_snippets( $valid_snippets );
	do_action( 'code_snippets/activate_snippets', $valid_snippets, $table_name );
	clean_snippets_cache( $table_name );
	return $valid_ids;
}

/**
 * Deactivate a snippet.
 * Write operation.
 *
 * @param int       $id      ID of the snippet to deactivate.
 * @param bool|null $network Whether the snippets are multisite-wide (true) or site-wide (false).
 *
 * @return Snippet|null Snippet that was deactivated on success, or null on failure.
 *
 * @since 2.0.0
 */
function deactivate_snippet( int $id, ?bool $network = null ): ?Snippet {
	global $wpdb;
	$network = validate_network_param( $network );
	$table = code_snippets()->db->get_table_name( $network );

	// Set the snippet to inactive.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
	$result = $wpdb->update(
		$table,
		array( 'active' => '0' ),
		array( 'id' => $id ),
		array( '%d' ),
		array( '%d' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

	if ( ! $result ) {
		return null;
	}

	// Read back over a cleared cache, so the snippet is seen as inactive by
	// everything below rather than as it stood before the write.
	clean_snippets_cache( $table );
	$snippet = get_snippet( $id, $network );

	// Update the recently active list.
	$recently_active = get_self_option( $network, 'recently_active_snippets', [] );
	$recently_active[ $id ] = time();
	update_self_option( $network, 'recently_active_snippets', $recently_active );

	update_shared_network_snippets( [ $snippet ] );
	do_action( 'code_snippets/deactivate_snippet', $id, $network );
	clean_snippets_cache( $table );

	return $snippet;
}

/**
 * Deletes a snippet from the database.
 * Write operation.
 *
 * @param int       $id      ID of the snippet to delete.
 * @param bool|null $network Delete from network-wide (true) or site-wide (false) table.
 *
 * @return bool Whether the snippet was deleted successfully.
 *
 * @since 2.0.0
 */
function delete_snippet( int $id, ?bool $network = null ): bool {
	global $wpdb;
	$network = validate_network_param( $network );
	$table = code_snippets()->db->get_table_name( $network );

	$snippet = get_snippet( $id, $network );

	// Prevent deletion of locked snippets.
	if ( $snippet->locked ) {
		return false;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
	$result = $wpdb->delete(
		$table,
		array( 'id' => $id ),
		array( '%d' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

	if ( $result ) {
		store_snippet_settings( $id, null, $network );
		clean_snippets_cache( $table );
		do_action( 'code_snippets/delete_snippet', $snippet, $network );

		$recently_active = get_self_option( $network, 'recently_active_snippets', [] );

		if ( isset( $recently_active[ $id ] ) ) {
			unset( $recently_active[ $id ] );
			update_self_option( $network, 'recently_active_snippets', $recently_active );
		}
	}

	return (bool) $result;
}

/**
 * Trashes a snippet from the database.
 * Write operation.
 *
 * @param int       $id      ID of the snippet to trash.
 * @param bool|null $network Trash from network-wide (true) or site-wide (false) table.
 *
 * @return bool Whether the snippet was trashed successfully.
 *
 * @since 3.8.0
 */
function trash_snippet( int $id, ?bool $network = null ): bool {
	global $wpdb;
	$network = validate_network_param( $network );
	$table = code_snippets()->db->get_table_name( $network );

	$snippet = get_snippet( $id, $network );

	// Prevent trashing of locked snippets.
	if ( $snippet->locked ) {
		return false;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
	$wpdb->update( $table, [ 'active' => '-1' ], [ 'id' => $id ], [ '%d' ] );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

	remove_from_snippet_use_list( HIDDEN_SOURCE_OPTION, $id, $network );
	remove_from_snippet_use_list( CONTENT_USE_OPTION, $id, $network );
	clean_snippets_cache( $table );
	do_action( 'code_snippets/trash_snippet', $snippet, $network );

	return true;
}

/**
 * Restore a trashed snippet by setting its active status back to 0 (inactive).
 * Write operation.
 *
 * @param int       $id      Snippet ID to restore.
 * @param bool|null $network Whether the snippet is multisite-wide (true) or site-wide (false).
 *
 * @return bool Whether the restore was successful.
 *
 * @since 3.8.0
 */
function restore_snippet( int $id, ?bool $network = null ): bool {
	global $wpdb;
	$network = validate_network_param( $network );
	$table = code_snippets()->db->get_table_name( $network );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
	$result = $wpdb->update( $table, [ 'active' => '0' ], [ 'id' => $id ], [ '%d' ] );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

	if ( $result ) {
		clean_snippets_cache( $table );
		do_action( 'code_snippets/restore_snippet', $id, $network );
	}

	return (bool) $result;
}

/**
 * Test snippet code for errors, augmenting the snippet object.
 *
 * @param Snippet $snippet Snippet object.
 */
function test_snippet_code( Snippet $snippet ) {
	$snippet->code_error = null;
	$snippet->code_error_trace = null;

	if ( 'php' !== $snippet->type ) {
		return;
	}

	$validator = new Validator( $snippet->code );
	$result = $validator->validate();

	if ( $result ) {
		$snippet->code_error = [ $result['message'], $result['line'] ];
		$snippet->code_error_trace = ( new Exception() )->getTraceAsString();
	}

	if ( ! $snippet->code_error && 'single-use' !== $snippet->scope ) {
		$result = execute_snippet( $snippet->code, $snippet->id, true );

		if ( $result instanceof Throwable ) {
			$snippet->code_error = [
				ucfirst( rtrim( $result->getMessage(), '.' ) ) . '.',
				$result->getLine(),
			];
			$snippet->code_error_trace = $result->getTraceAsString();
		}
	}
}

/**
 * Saves a snippet to the database.
 * Write operation.
 *
 * @param Snippet|array<string, mixed> $snippet The snippet to add/update to the database.
 *
 * @return Snippet|null Updated snippet.
 *
 * @since 2.0.0
 */
function save_snippet( $snippet ): ?Snippet {
	global $wpdb;
	$table = code_snippets()->db->get_table_name( $snippet->network );

	if ( ! $snippet instanceof Snippet ) {
		$snippet = new Snippet( $snippet );
	}

	// Prevent modification of locked snippets (allow unlocking itself).
	if ( 0 !== $snippet->id ) {
		$old_snippet = get_snippet( $snippet->id, $snippet->network );

		if ( $old_snippet->locked && $snippet->locked ) {
			// If it was locked and the new request still wants it locked,
			// prevent changes to sensitive fields (code and name).
			$snippet->code = $old_snippet->code;
			$snippet->name = $old_snippet->name;
		}
	}

	// Update the last modification date if necessary.
	$snippet->update_modified();

	// Strip any wrapper markup that came along with the pasted code.
	$snippet->code = normalize_snippet_code( $snippet->code, $snippet->type );

	if ( 'php' === $snippet->type ) {
		// Deactivate snippet if code contains errors.
		if ( $snippet->active && 'single-use' !== $snippet->scope ) {
			test_snippet_code( $snippet );

			if ( $snippet->code_error ) {
				$snippet->active = 0;
			}
		}
	}

	// Increment the revision number unless revision = 1 or revision is not set.
	if ( $snippet->revision && $snippet->revision > 1 ) {
		$snippet->increment_revision();
	}

	// Shared network snippets are always considered inactive.
	$snippet->active = $snippet->active && ! $snippet->shared_network;

	// Snippet authorship: track who created and who last edited each snippet.
	// `created_by` is fixed at insert time; `updated_by` reflects every save.
	$current_user_id = get_current_user_id();
	$author_id = $current_user_id > 0 ? $current_user_id : null;

	// Build the list of data to insert (excluding locked, which is stored in wp_options).
	$data = [
		'name'         => $snippet->name,
		'description'  => $snippet->desc,
		'code'         => $snippet->code,
		'tags'         => $snippet->tags_list,
		'scope'        => $snippet->scope,
		'condition_id' => intval( $snippet->condition_id ),
		'priority'     => $snippet->priority,
		'active'       => intval( $snippet->active ),
		'modified'     => $snippet->modified,
		'revision'     => $snippet->revision,
		'cloud_id'     => $snippet->cloud_id_owner ? $snippet->cloud_id_owner : null,
		'updated_by'   => $author_id,
	];

	// Create a new snippet if the ID is not set.
	if ( 0 === $snippet->id ) {
		$data['created_by'] = $author_id;
		$format = '%s';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
		$result = $wpdb->insert( $table, $data, $format );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

		if ( false === $result && Core\DB::upgrade_after_unknown_column( $table ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
			$result = $wpdb->insert( $table, $data, $format );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
		}

		if ( false === $result ) {
			return null;
		}

		$snippet->id = $wpdb->insert_id;
		store_snippet_settings( $snippet->id, $snippet->get_settings(), $snippet->network, $snippet->code );
		$updated = get_snippet( $snippet->id, $snippet->network );
		$updated->shared_network = $snippet->shared_network;
		$updated->code_error = $snippet->code_error;
		$updated->code_error_trace = $snippet->code_error_trace;
		do_action( 'code_snippets/create_snippet', $updated, $table );

		if ( $updated->id > 0 ) {
			set_snippet_locked( $updated->id, $updated->locked, $updated->network );
		}
	} else {
		// Otherwise, update the snippet data.
		$existing = get_snippet( $snippet->id, $snippet->network );

		$where = [ 'id' => $snippet->id ];
		$where_format = [ '%d' ];

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
		$result = $wpdb->update( $table, $data, $where, null, $where_format );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

		if ( false === $result && Core\DB::upgrade_after_unknown_column( $table ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
			$result = $wpdb->update( $table, $data, $where, null, $where_format );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
		}

		if ( false === $result ) {
			return null;
		}

		set_snippet_locked( $snippet->id, $snippet->locked, $snippet->network );
		store_snippet_settings( $snippet->id, $snippet->get_settings(), $snippet->network, $snippet->code );

		// The row has changed, so the cached list no longer describes it. It is
		// dropped before the snippet is read back, because everything below —
		// the value this returns and what its hooks are handed — has to be the
		// saved snippet rather than the one that was there beforehand.
		clean_snippets_cache( $table );

		$updated = get_snippet( $snippet->id, $snippet->network );
		$updated->shared_network = $snippet->shared_network;
		$updated->code_error = $snippet->code_error;
		$updated->code_error_trace = $snippet->code_error_trace;

		do_action( 'code_snippets/update_snippet', $updated, $table, $existing, $snippet );

		if ( ! $updated->active && $existing->active ) {
			$recently_active = get_self_option( $updated->network, 'recently_active_snippets', [] );
			$recently_active[ $updated->id ] = time();
			update_self_option( $updated->network, 'recently_active_snippets', $recently_active );
		} elseif ( ! $updated->active ) {
			$recently_active = get_self_option( $updated->network, 'recently_active_snippets', [] );

			if ( isset( $recently_active[ $updated->id ] ) ) {
				unset( $recently_active[ $updated->id ] );
				update_self_option( $updated->network, 'recently_active_snippets', $recently_active );
			}
		}
	}

	update_shared_network_snippets( [ $updated ] );
	clean_snippets_cache( $table );
	return $updated;
}

/**
 * Resolve a user ID to a compact author object for display.
 *
 * Returns the user's ID, display name, and avatar URL, or null when the ID is
 * empty or the user no longer exists. Results are cached per request, so a list
 * of snippets sharing authors only triggers one lookup per distinct user.
 *
 * @param int $user_id User ID to resolve.
 *
 * @return array{id: int, display_name: string, avatar_url: string}|null
 */
function get_snippet_author( int $user_id ): ?array {
	static $cache = [];

	if ( $user_id <= 0 ) {
		return null;
	}

	if ( ! array_key_exists( $user_id, $cache ) ) {
		$user = get_userdata( $user_id );
		$cache[ $user_id ] = $user ?
			[
				'id'           => $user_id,
				'display_name' => $user->display_name,
				'avatar_url'   => (string) get_avatar_url( $user_id, [ 'size' => 32 ] ),
			] :
			null;
	}

	return $cache[ $user_id ];
}

/**
 * Execute a snippet.
 * Execute operation.
 *
 * Code must NOT be escaped, as it will be executed directly.
 *
 * @param string $code  Snippet code to execute.
 * @param int    $id    Snippet ID.
 * @param bool   $force Force snippet execution, even if save mode is active.
 *
 * @return Throwable|mixed Code error if encountered during execution, or result of snippet execution otherwise.
 *
 * @since        2.0.0
 * @noinspection PhpUndefinedConstantInspection
 *
 * phpcs:disable Squiz.PHP.Eval.Discouraged
 */
function execute_snippet( string $code, int $id = 0, bool $force = false ) {
	/**
	 * Do not continue if safe mode is active.
	 *
	 * @noinspection PhpUndefinedConstantInspection
	 */
	if ( empty( $code ) || ( ! $force && defined( 'CODE_SNIPPETS_SAFE_MODE' ) && CODE_SNIPPETS_SAFE_MODE ) ) {
		return false;
	}

	ob_start();

	try {
		$result = eval( $code ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Running user-written snippets is the purpose of this plugin.
	} catch ( Throwable $throwable ) {
		$result = $throwable;
	}

	ob_end_clean();

	do_action( 'code_snippets/after_execute_snippet', $code, $id, $result );
	return $result;
}

/**
 * Retrieve a single snippets from the database using its cloud ID.
 *
 * Read operation.
 *
 * @param string    $cloud_id  The Cloud ID of the snippet to retrieve.
 * @param bool|null $multisite Retrieve a multisite-wide snippet (true) or site-wide snippet (false).
 *
 * @return Snippet|null A single snippet object or null if no snippet was found.
 *
 * @since 3.5.0
 */
function get_snippet_by_cloud_id( string $cloud_id, ?bool $multisite = null ): ?Snippet {
	global $wpdb;

	$multisite = validate_network_param( $multisite );
	$table_name = code_snippets()->db->get_table_name( $multisite );

	$cached_snippets = wp_cache_get( "all_snippets_$table_name", CACHE_GROUP );

	// Attempt to fetch snippet from the cached list, if it exists.
	if ( is_array( $cached_snippets ) ) {
		foreach ( $cached_snippets as $snippet ) {
			if ( $snippet->cloud_id === $cloud_id ) {
				return apply_filters( 'code_snippets/get_snippet_by_cloud_id', $snippet, $cloud_id, $multisite );
			}
		}
	}

	// Otherwise, search for the snippet from the database.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
	$snippet_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE cloud_id = %s", $cloud_id ) ); // cache pass, db call ok.
	$snippet = $snippet_data ? new Snippet( $snippet_data ) : null;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

	// Load locked from wp_options if snippet exists.
	if ( $snippet && $snippet->id > 0 ) {
		$snippet->network = $multisite;
		$snippet->locked = is_snippet_locked( $snippet->id, $multisite );
		load_snippet_settings( $snippet );
	}

	return apply_filters( 'code_snippets/get_snippet_by_cloud_id', $snippet, $cloud_id, $multisite );
}

/**
 * Remove the wrapper markup that a snippet's code does not need.
 *
 * Snippet code is stored bare: PHP is evaluated already inside PHP, and CSS and
 * JavaScript are wrapped in their own tags when printed. People increasingly
 * paste code generated by an AI assistant, which almost always arrives wrapped
 * in the tags for its language and sometimes in a markdown code fence as well.
 *
 * Leaving that markup in place fails differently depending on the type, and all
 * three ways are unhelpful. PHP raises a syntax error, so the snippet saves and
 * is then quietly deactivated. CSS and JavaScript have no syntax check at all,
 * so they save as active and emit doubled tags on the front end with nothing
 * reported anywhere.
 *
 * Only a wrapper around the whole snippet is removed. Tags appearing partway
 * through the code are left alone, since those are the author's own.
 *
 * @param string $code Snippet code as provided.
 * @param string $type Snippet type: php, css, js or html.
 *
 * @return string Code with any surrounding wrapper markup removed.
 */
function normalize_snippet_code( string $code, string $type ): string {
	// A markdown fence around the whole snippet, as copied from a chat window.
	// The closing fence only goes when an opening one was there: on its own it
	// is the author's content, as in an HTML snippet ending in backticks.
	$code = preg_replace( '/\A\s*```[a-z]*[ \t]*\R/i', '', $code, 1, $fenced );

	if ( $fenced ) {
		$code = preg_replace( '/\R\s*```\s*\z/', '', $code );
	}

	switch ( $type ) {
		case 'php':
			// `php` is matched as a whole word so that `<?phpinfo()` is not
			// mistaken for an opening tag followed by `info()`.
			$code = preg_replace( '/\A\s*<\?(?:php\b)?/i', '', $code );
			$code = preg_replace( '/\?>\s*\z/', '', $code );
			break;

		case 'css':
			$code = preg_replace( '/\A\s*<style\b[^>]*>/i', '', $code );
			$code = preg_replace( '/<\/style\s*>\s*\z/i', '', $code );
			break;

		case 'js':
			$code = preg_replace( '/\A\s*<script\b[^>]*>/i', '', $code );
			$code = preg_replace( '/<\/script\s*>\s*\z/i', '', $code );
			break;
	}

	// Drop the single line break left behind by an opening tag on its own line,
	// so the stored code does not gain a blank first line each time.
	return preg_replace( '/\A\R/', '', $code );
}

/**
 * Update a snippet entry given a list of fields.
 * Write operation.
 *
 * @param int                  $snippet_id ID of the snippet to update.
 * @param array<string, mixed> $fields     An array of fields mapped to their values.
 * @param bool|null            $network    Update in network-wide (true) or site-wide (false) table.
 */
function update_snippet_fields( int $snippet_id, array $fields, ?bool $network = null ) {
	global $wpdb;

	$network = validate_network_param( $network );
	$table = code_snippets()->db->get_table_name( $network );

	// Build a new snippet object for the validation.
	$snippet = new Snippet();
	$snippet->id = $snippet_id;

	// Validate fields through the snippet class and copy them into a clean array.
	$clean_fields = array();
	$locked_value = null;
	$settings = null;
	$current = get_snippet( $snippet_id, $network );

	foreach ( $fields as $field => $value ) {
		// Handle locked separately (stored in wp_options).
		if ( 'locked' === $field ) {
			if ( $snippet->set_field( $field, $value ) ) {
				$locked_value = $snippet->$field;
			}
			continue;
		}

		// The per-snippet settings are stored in wp_options as well.
		if ( isset( SNIPPET_SETTING_OPTIONS[ $field ] ) ) {
			$settings = $settings ?? $current->get_settings();

			if ( $snippet->set_field( $field, $value ) ) {
				$settings[ $field ] = $snippet->$field;
			}
			continue;
		}

		if ( $snippet->set_field( $field, $value ) ) {
			$clean_fields[ $field ] = $snippet->$field;
		}
	}

	// Update the snippet in the database (excluding locked).
	if ( ! empty( $clean_fields ) ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table has no WordPress API.
		$wpdb->update( $table, $clean_fields, array( 'id' => $snippet->id ), null, array( '%d' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	// Save locked to wp_options if it was provided.
	if ( null !== $locked_value ) {
		set_snippet_locked( $snippet->id, $locked_value, $network );
	}

	// New code needs a new fingerprint for the settings it keeps.
	if ( null !== $settings || isset( $clean_fields['code'] ) ) {
		store_snippet_settings( $snippet->id, $settings ?? $current->get_settings(), $network, $clean_fields['code'] ?? $current->code );
	}

	clean_snippets_cache( $table );
	$updated = get_snippet( $snippet->id, $network );
	if ( $updated->id ) {
		do_action( 'code_snippets/update_snippet', $updated, $table );
	}
}

/**
 *  Evaluate a snippet by loading it from the filesystem.
 *
 * @param string $code  Snippet code.
 * @param string $file  Snippet filename.
 * @param int    $id    Snippet ID.
 * @param bool   $force Force snippet execution, even if save mode is active.
 *
 * @return bool|Exception|Throwable|null Code error if encountered during execution, or result of snippet execution otherwise.
 */
function execute_snippet_from_flat_file( string $code, string $file, int $id = 0, bool $force = false ) {
	if ( ! is_file( $file ) ) {
		execute_snippet( $code, $id, $force );
		return true;
	}

	/* @noinspection PhpUndefinedConstantInspection */
	if ( ! $force && defined( 'CODE_SNIPPETS_SAFE_MODE' ) && CODE_SNIPPETS_SAFE_MODE ) {
		return false;
	}

	ob_start();

	try {
		require_once $file;
		$result = null;
	} catch ( Throwable $throwable ) {
		$result = $throwable;
	}

	ob_end_clean();

	do_action( 'code_snippets/after_execute_snippet_from_flat_file', $file, $id );

	return $result ?? null;
}
