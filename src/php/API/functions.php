<?php
/**
 * Functions other plugins can rely on to manage this site's snippets.
 *
 * Their names, arguments, results and errors are a contract, versioned by `CODE_SNIPPETS_API_VERSION`: check it before
 * calling them, as `\Code_Snippets\API\save_snippet()` and so on. Each function checks the Code Snippets capability
 * itself, returns a `WP_Error` with an HTTP status on any failure, changes only this site's own snippets (network-wide
 * ones can be listed, by people who manage them), and refuses to change a locked snippet. A snippet in the trash can
 * only be restored. Saving never runs code: new snippets are saved switched off, and a PHP snippet's code is checked
 * when it is switched on.
 *
 * @package Code_Snippets
 */

namespace Code_Snippets\API;

use Code_Snippets\Model\Snippet;
use WP_Error;
use function Code_Snippets\activate_snippet as activate_snippet_in_database;
use function Code_Snippets\code_snippets;
use function Code_Snippets\deactivate_snippet as deactivate_snippet_in_database;
use function Code_Snippets\get_snippets as get_snippets_from_database;
use function Code_Snippets\restore_snippet as restore_snippet_in_database;
use function Code_Snippets\save_snippet as save_snippet_to_database;
use function Code_Snippets\trash_snippet as trash_snippet_in_database;

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'CODE_SNIPPETS_API_VERSION' ) ) {
	define( 'CODE_SNIPPETS_API_VERSION', '1.0' );
}

/**
 * Retrieve a snippet.
 *
 * @param int $id Snippet ID.
 *
 * @return array{id: int, name: string, description: string, code: string, tags: string[], scope: string,
 *               condition_id: int, type: string, priority: int, active: bool, locked: bool, trashed: bool,
 *               network: bool, shared_network: bool, modified: string|null}|WP_Error The snippet. `condition_id` is the
 *               condition snippet it runs under, or 0; `shared_network` is whether a network snippet is shared with
 *               every site; `modified` is in ISO 8601 UTC.
 */
function get_snippet( int $id ) {
	$snippet = Snippets_Contract::find( $id );
	return is_wp_error( $snippet ) ? $snippet : Snippets_Contract::to_data( $snippet );
}

/**
 * List snippets, oldest first, a page at a time.
 *
 * @param array<string, mixed> $args {
 *     What to list. Only these are accepted.
 *
 *     @type string          $status          `all` (default), `active` or `inactive`.
 *     @type string|string[] $scope           Only snippets with this scope, or one of these.
 *     @type bool            $network         List the network's snippets instead of this site's. Only on a WordPress
 *                                            network, for people who manage network snippets. Default false.
 *     @type bool            $include_trashed Include snippets in the trash. Default false.
 *     @type bool            $include_code    Include each snippet's code. Default false.
 *     @type int             $limit           Most snippets to return, from 1 to 500. Default 100.
 *     @type int             $offset          How many matching snippets to skip. Default 0.
 * }
 *
 * @return array{total: int, snippets: array<int, array<string, mixed>>}|WP_Error The number of snippets that match,
 *                                                                              and this page of them, each as
 *                                                                              get_snippet() gives it, without
 *                                                                              `code` unless asked for.
 */
function list_snippets( array $args = [] ) {
	$defaults = [
		'status'          => 'all',
		'scope'           => [],
		'network'         => false,
		'include_trashed' => false,
		'include_code'    => false,
		'limit'           => Snippets_Contract::DEFAULT_LIST_LIMIT,
		'offset'          => 0,
	];

	$unknown = array_diff( array_keys( $args ), array_keys( $defaults ) );

	if ( $unknown ) {
		return Snippets_Contract::error(
			'code_snippets_api_invalid',
			// translators: %s: comma-separated argument names.
			sprintf( __( 'Snippets cannot be listed by: %s.', 'code-snippets' ), implode( ', ', $unknown ) ),
			400
		);
	}

	$args = array_merge( $defaults, $args );
	$forbidden = Snippets_Contract::check_user();

	if ( $forbidden ) {
		return $forbidden;
	}

	$network = (bool) $args['network'];

	if ( $network && ! is_multisite() ) {
		return Snippets_Contract::error( 'code_snippets_api_invalid', __( 'Network snippets exist only on a WordPress network.', 'code-snippets' ), 400 );
	}

	if ( $network && ! code_snippets()->user_can_manage_network_snippets() ) {
		return Snippets_Contract::error( 'code_snippets_api_forbidden', __( 'You are not allowed to manage network snippets.', 'code-snippets' ), 403 );
	}

	$invalid = Snippets_Contract::check_list_args( $args );

	if ( $invalid ) {
		return $invalid;
	}

	$scopes = array_map( 'strval', (array) $args['scope'] );
	$status = (string) $args['status'];

	$matches = array_filter(
		get_snippets_from_database( [], $network ),
		static function ( Snippet $snippet ) use ( $args, $scopes, $status ): bool {
			return ( $args['include_trashed'] || ! $snippet->trashed ) &&
				( ! $scopes || in_array( $snippet->scope, $scopes, true ) ) &&
				( 'all' === $status || ( 'active' === $status ) === $snippet->active );
		}
	);

	usort(
		$matches,
		static function ( Snippet $a, Snippet $b ): int {
			return $a->id <=> $b->id;
		}
	);

	$page = array_slice( $matches, (int) $args['offset'], (int) $args['limit'] );

	return [
		'total'    => count( $matches ),
		'snippets' => array_map(
			static function ( Snippet $snippet ) use ( $args ): array {
				$data = Snippets_Contract::to_data( $snippet );

				if ( ! $args['include_code'] ) {
					unset( $data['code'] );
				}

				return $data;
			},
			$page
		),
	];
}

/**
 * Create a snippet, or change one.
 *
 * A new snippet is saved switched off. The code or scope of a snippet that is switched on cannot be changed: switch
 * it off first, then switch it on again, so its new code is checked before it runs.
 *
 * @param array<string, mixed> $fields {
 *     Fields to save. Only these are accepted.
 *
 *     @type int             $id          ID of the snippet to change; leave out to create one.
 *     @type string          $name        Title. Required when creating.
 *     @type string          $description Description, as HTML.
 *     @type string          $code        Code, without an opening `<?php` tag.
 *     @type string[]|string $tags        Tags, as a list or comma-separated.
 *     @type string          $scope       Where the code runs, such as `global`, `admin`, `front-end`, `content` or
 *                                        `site-css`. Defaults to `global` when creating.
 *     @type int             $priority    Order the snippet runs in, lowest first. Defaults to 10.
 * }
 *
 * @return array<string, mixed>|WP_Error The saved snippet, as get_snippet() gives it.
 */
function save_snippet( array $fields ) {
	$unknown = array_diff( array_keys( $fields ), Snippets_Contract::SAVABLE_FIELDS );

	if ( $unknown ) {
		return Snippets_Contract::error(
			'code_snippets_api_invalid',
			// translators: %s: comma-separated field names.
			sprintf( __( 'These fields cannot be saved: %s.', 'code-snippets' ), implode( ', ', $unknown ) ),
			400
		);
	}

	$is_new = empty( $fields['id'] );
	$forbidden = Snippets_Contract::check_user();
	$snippet = $is_new ? ( $forbidden ?? new Snippet() ) : Snippets_Contract::find_changeable( (int) $fields['id'] );

	if ( is_wp_error( $snippet ) ) {
		return $snippet;
	}

	if ( $is_new && ( ! isset( $fields['name'] ) || '' === trim( (string) $fields['name'] ) ) ) {
		return Snippets_Contract::error( 'code_snippets_api_invalid', __( 'A new snippet needs a name.', 'code-snippets' ), 400 );
	}

	$scope = isset( $fields['scope'] ) ? (string) $fields['scope'] : $snippet->scope;
	$scope_error = Snippets_Contract::check_scope( $scope );

	if ( $scope_error ) {
		return $scope_error;
	}

	$changes_code = ( isset( $fields['code'] ) && (string) $fields['code'] !== $snippet->code ) || $scope !== $snippet->scope;

	if ( $snippet->active && $changes_code ) {
		return Snippets_Contract::error(
			'code_snippets_api_active',
			__( 'This snippet is switched on. Switch it off before changing its code or scope, then switch it on again.', 'code-snippets' ),
			409
		);
	}

	foreach ( [ 'name', 'description', 'code' ] as $field ) {
		if ( isset( $fields[ $field ] ) ) {
			$snippet->$field = (string) $fields[ $field ];
		}
	}

	if ( isset( $fields['tags'] ) ) {
		$snippet->tags = $fields['tags'];
	}

	if ( isset( $fields['priority'] ) ) {
		$snippet->priority = (int) $fields['priority'];
	}

	$snippet->scope = $scope;
	$snippet->network = false;

	if ( $is_new ) {
		$snippet->active = false;
	}

	$saved = save_snippet_to_database( $snippet );

	return $saved && $saved->id
		? Snippets_Contract::to_data( $saved )
		: Snippets_Contract::error( 'code_snippets_api_failed', __( 'The snippet could not be saved.', 'code-snippets' ), 500 );
}

/**
 * Switch a snippet on. A PHP snippet's code is checked first, and the snippet stays off if the check fails.
 *
 * Switching on does not run the code in this request: it runs from the next page load. Clear the last crash, switch
 * the snippet on, load the site, then read get_last_crash() to see whether it broke anything.
 *
 * @param int $id Snippet ID.
 *
 * @return array<string, mixed>|WP_Error The snippet, as get_snippet() gives it.
 */
function activate_snippet( int $id ) {
	$snippet = Snippets_Contract::find_changeable( $id );

	if ( is_wp_error( $snippet ) ) {
		return $snippet;
	}

	$scope_error = Snippets_Contract::check_scope( $snippet->scope );

	if ( $scope_error ) {
		return $scope_error;
	}

	if ( $snippet->active ) {
		return Snippets_Contract::to_data( $snippet );
	}

	$syntax_error = Snippets_Contract::check_syntax( $snippet );

	if ( $syntax_error ) {
		return $syntax_error;
	}

	$result = activate_snippet_in_database( $id, false );

	return is_string( $result )
		? Snippets_Contract::error( 'code_snippets_api_code_error', $result, 400 )
		: Snippets_Contract::to_data( $result );
}

/**
 * Switch a snippet off.
 *
 * @param int $id Snippet ID.
 *
 * @return array<string, mixed>|WP_Error The snippet, as get_snippet() gives it.
 */
function deactivate_snippet( int $id ) {
	$snippet = Snippets_Contract::find_changeable( $id );

	if ( is_wp_error( $snippet ) ) {
		return $snippet;
	}

	if ( ! $snippet->active ) {
		return Snippets_Contract::to_data( $snippet );
	}

	$result = deactivate_snippet_in_database( $id, false );

	return $result
		? Snippets_Contract::to_data( $result )
		: Snippets_Contract::error( 'code_snippets_api_failed', __( 'The snippet could not be switched off.', 'code-snippets' ), 500 );
}

/**
 * Move a snippet to the trash, switching it off. restore_snippet() takes it out again.
 *
 * @param int $id Snippet ID.
 *
 * @return true|WP_Error
 */
function trash_snippet( int $id ) {
	$snippet = Snippets_Contract::find_changeable( $id );

	if ( is_wp_error( $snippet ) ) {
		return $snippet;
	}

	return trash_snippet_in_database( $id, false )
		? true
		: Snippets_Contract::error( 'code_snippets_api_failed', __( 'The snippet could not be moved to the trash.', 'code-snippets' ), 500 );
}

/**
 * Take a snippet out of the trash. It comes back switched off. A snippet that is not in the trash is returned as it is.
 *
 * @param int $id Snippet ID.
 *
 * @return array<string, mixed>|WP_Error The snippet, as get_snippet() gives it.
 */
function restore_snippet( int $id ) {
	$snippet = Snippets_Contract::find( $id );

	if ( is_wp_error( $snippet ) ) {
		return $snippet;
	}

	$locked = Snippets_Contract::check_unlocked( $snippet );

	if ( $locked ) {
		return $locked;
	}

	if ( ! $snippet->trashed ) {
		return Snippets_Contract::to_data( $snippet );
	}

	return restore_snippet_in_database( $id, false )
		? get_snippet( $id )
		: Snippets_Contract::error( 'code_snippets_api_failed', __( 'The snippet could not be restored from the trash.', 'code-snippets' ), 500 );
}

/**
 * Retrieve the last error a site snippet caused.
 *
 * An error is `fatal` when it stopped the page loading, rather than only the snippet's own code. `snippet_id` is null
 * when a snippet caused the error but it is not known which: an error in a hook the snippet added, after its own code
 * ran, can only be traced to a snippet when snippets run from files.
 *
 * @return array{snippet_id: int|null, message: string, line: int, fatal: bool, time: string}|null|WP_Error The error,
 *         with its time in ISO 8601 UTC; null when there is none.
 */
function get_last_crash() {
	return Snippets_Contract::check_user() ?? Crash_Recorder::get();
}

/**
 * Forget the last error a site snippet caused, such as before switching a snippet on and checking the site.
 *
 * @return true|WP_Error
 */
function clear_last_crash() {
	$forbidden = Snippets_Contract::check_user();

	if ( $forbidden ) {
		return $forbidden;
	}

	Crash_Recorder::clear();
	return true;
}
