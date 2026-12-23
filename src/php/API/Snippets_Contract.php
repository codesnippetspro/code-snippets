<?php

namespace Code_Snippets\API;

use Code_Snippets\Model\Snippet;
use ParseError;
use WP_Error;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet as get_snippet_from_database;

/**
 * Checks and conversions shared by the functions in `functions.php`.
 *
 * @internal Not part of the contract: call the functions in the `Code_Snippets\API` namespace instead.
 *
 * @package Code_Snippets
 */
class Snippets_Contract {

	/**
	 * Fields a snippet can be saved with.
	 */
	public const SAVABLE_FIELDS = [ 'id', 'name', 'description', 'code', 'tags', 'scope', 'priority' ];

	/**
	 * How many snippets list_snippets() returns when no limit is given.
	 */
	public const DEFAULT_LIST_LIMIT = 100;

	/**
	 * Most snippets list_snippets() returns at once.
	 */
	public const MAX_LIST_LIMIT = 500;

	/**
	 * Snippet types that need a Pro licence.
	 */
	private const PRO_TYPES = [ 'css', 'js' ];

	/**
	 * Check that the current user may manage snippets.
	 *
	 * @return WP_Error|null Null when they may.
	 */
	public static function check_user(): ?WP_Error {
		return code_snippets()->current_user_can()
			? null
			: self::error( 'code_snippets_api_forbidden', __( 'You are not allowed to manage snippets.', 'code-snippets' ), 403 );
	}

	/**
	 * Find a site snippet the current user may manage.
	 *
	 * @param int $id Snippet ID.
	 *
	 * @return Snippet|WP_Error
	 */
	public static function find( int $id ) {
		$forbidden = self::check_user();

		if ( $forbidden ) {
			return $forbidden;
		}

		$snippet = $id > 0 ? get_snippet_from_database( $id, false ) : null;

		if ( ! $snippet || ! $snippet->id ) {
			return self::error( 'code_snippets_api_not_found', __( 'The snippet could not be found.', 'code-snippets' ), 404 );
		}

		return $snippet;
	}

	/**
	 * Find a site snippet the current user may change: one that is neither locked nor in the trash.
	 *
	 * @param int $id Snippet ID.
	 *
	 * @return Snippet|WP_Error
	 */
	public static function find_changeable( int $id ) {
		$snippet = self::find( $id );

		if ( is_wp_error( $snippet ) ) {
			return $snippet;
		}

		if ( $snippet->trashed ) {
			return self::error( 'code_snippets_api_not_found', __( 'The snippet is in the trash.', 'code-snippets' ), 404 );
		}

		return self::check_unlocked( $snippet ) ?? $snippet;
	}

	/**
	 * Check that a snippet is not locked.
	 *
	 * @param Snippet $snippet Snippet.
	 *
	 * @return WP_Error|null Null when it is not locked.
	 */
	public static function check_unlocked( Snippet $snippet ): ?WP_Error {
		return $snippet->locked
			? self::error(
				'code_snippets_api_locked',
				__( 'This snippet is locked. Only its owner can unlock it on the Snippets screen.', 'code-snippets' ),
				409
			)
			: null;
	}

	/**
	 * Check that a scope exists and this edition can run it.
	 *
	 * @param string $scope Scope name.
	 *
	 * @return WP_Error|null Null when the scope can be used.
	 */
	public static function check_scope( string $scope ): ?WP_Error {
		if ( 'condition' === $scope || ! in_array( $scope, Snippet::get_all_scopes(), true ) ) {
			return self::error(
				'code_snippets_api_invalid',
				// translators: %s: scope name.
				sprintf( __( 'Snippets cannot be saved with the scope "%s".', 'code-snippets' ), $scope ),
				400
			);
		}

		if ( in_array( Snippet::get_type_from_scope( $scope ), self::PRO_TYPES, true ) && ! code_snippets()->licensing->is_licensed() ) {
			return self::error( 'code_snippets_api_needs_pro', __( 'CSS and JavaScript snippets need Code Snippets Pro.', 'code-snippets' ), 403 );
		}

		return null;
	}

	/**
	 * Check that PHP can parse a PHP snippet's code, without running it.
	 *
	 * @param Snippet $snippet Snippet to check.
	 *
	 * @return WP_Error|null Null when the code can be parsed, or is not PHP.
	 */
	public static function check_syntax( Snippet $snippet ): ?WP_Error {
		if ( 'php' !== $snippet->type ) {
			return null;
		}

		try {
			token_get_all( '<?php ' . $snippet->code, TOKEN_PARSE );
			return null;
		} catch ( ParseError $error ) {
			return self::error(
				'code_snippets_api_code_error',
				sprintf(
					// translators: 1: PHP error message, 2: line number.
					__( 'The code could not be read: %1$s on line %2$d.', 'code-snippets' ),
					$error->getMessage(),
					$error->getLine()
				),
				400
			);
		}
	}

	/**
	 * Check the status, scopes, limit and offset given to list_snippets().
	 *
	 * @param array<string, mixed> $args Arguments, with their defaults filled in.
	 *
	 * @return WP_Error|null Null when they can be used.
	 */
	public static function check_list_args( array $args ): ?WP_Error {
		if ( ! in_array( $args['status'], [ 'all', 'active', 'inactive' ], true ) ) {
			return self::error( 'code_snippets_api_invalid', __( 'The status must be all, active or inactive.', 'code-snippets' ), 400 );
		}

		foreach ( (array) $args['scope'] as $scope ) {
			if ( ! in_array( $scope, Snippet::get_all_scopes(), true ) ) {
				return self::error(
					'code_snippets_api_invalid',
					// translators: %s: scope name.
					sprintf( __( 'There is no scope "%s".', 'code-snippets' ), is_scalar( $scope ) ? (string) $scope : '' ),
					400
				);
			}
		}

		$limit = is_numeric( $args['limit'] ) ? (int) $args['limit'] : 0;
		$offset = is_numeric( $args['offset'] ) ? (int) $args['offset'] : -1;

		if ( $limit < 1 || $limit > self::MAX_LIST_LIMIT || $offset < 0 ) {
			return self::error(
				'code_snippets_api_invalid',
				// translators: %d: largest number of snippets listed at once.
				sprintf( __( 'The limit must be from 1 to %d, and the offset 0 or more.', 'code-snippets' ), self::MAX_LIST_LIMIT ),
				400
			);
		}

		return null;
	}

	/**
	 * Build an error with an HTTP status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message that can be shown to the site owner.
	 * @param int    $status  HTTP status.
	 *
	 * @return WP_Error
	 */
	public static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => $status ] );
	}

	/**
	 * The fields of a snippet that make up the contract.
	 *
	 * @param Snippet $snippet Snippet.
	 *
	 * @return array{id: int, name: string, description: string, code: string, tags: string[], scope: string,
	 *               condition_id: int, type: string, priority: int, active: bool, locked: bool, trashed: bool,
	 *               network: bool, shared_network: bool, modified: string|null}
	 */
	public static function to_data( Snippet $snippet ): array {
		return [
			'id'             => (int) $snippet->id,
			'name'           => (string) $snippet->name,
			'description'    => (string) $snippet->desc,
			'code'           => (string) $snippet->code,
			'tags'           => array_values( (array) $snippet->tags ),
			'scope'          => (string) $snippet->scope,
			'condition_id'   => (int) $snippet->condition_id,
			'type'           => $snippet->get_type(),
			'priority'       => (int) $snippet->priority,
			'active'         => (bool) $snippet->active,
			'locked'         => (bool) $snippet->locked,
			'trashed'        => (bool) $snippet->trashed,
			'network'        => (bool) $snippet->network,
			'shared_network' => (bool) $snippet->shared_network,
			'modified'       => $snippet->modified_iso,
		];
	}
}
