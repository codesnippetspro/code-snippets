<?php

namespace Code_Snippets\AI_Bridge;

use Throwable;
use WP_Error;

/**
 * YOLO's public PHP API, from YOLO 1.0: `yolop_get_connection_status()`, `yolop_get_recent_activity()`,
 * `yolop_undo_change()` and `yolop_get_setup_steps()`.
 *
 * YOLO checks that the current user is a signed-in administrator, and refuses requests made by an AI. Callers check
 * their own nonce. Every method answers an array or a WP_Error, and never throws.
 *
 * @package Code_Snippets
 */
class Yolo_Api {

	/**
	 * The major version of YOLO's PHP API this class is written for. YOLO raises it when something a caller relies on
	 * changes or goes.
	 */
	public const SUPPORTED_MAJOR = 1;

	/**
	 * Whether YOLO's PHP API is loaded, in a version this class understands.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		if ( ! defined( 'YOLOP_PHP_API_VERSION' ) || ! function_exists( 'yolop_get_connection_status' ) ) {
			return false;
		}

		return self::SUPPORTED_MAJOR === (int) strtok( (string) constant( 'YOLOP_PHP_API_VERSION' ), '.' );
	}

	/**
	 * Whether an AI app is connected, how many are, and the latest one.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_connection_status() {
		return $this->call( 'yolop_get_connection_status' );
	}

	/**
	 * The site's latest changes made through YOLO, newest first.
	 *
	 * @param int $limit Most changes to list, from 1 to 20.
	 *
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function get_recent_activity( int $limit ) {
		return $this->call( 'yolop_get_recent_activity', $limit );
	}

	/**
	 * Undo one change made through YOLO.
	 *
	 * @param string $op_id ID of the change, from `get_recent_activity()`.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function undo_change( string $op_id ) {
		return $this->call( 'yolop_undo_change', $op_id );
	}

	/**
	 * How to connect each AI app, and whether app sign-in works on this site.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_setup_steps() {
		return $this->call( 'yolop_get_setup_steps' );
	}

	/**
	 * Call one of YOLO's functions.
	 *
	 * @param string $function_name Function to call.
	 * @param mixed  ...$args       Arguments.
	 *
	 * @return array<mixed>|WP_Error
	 */
	private function call( string $function_name, ...$args ) {
		if ( ! $this->is_available() || ! function_exists( $function_name ) ) {
			return new WP_Error( 'code_snippets_yolo_api_unavailable', __( 'This version of YOLO cannot be read by Code Snippets. Update YOLO.', 'code-snippets' ) );
		}

		try {
			$result = $function_name( ...$args );
		} catch ( Throwable $error ) {
			return new WP_Error( 'code_snippets_yolo_api_failed', __( 'YOLO could not answer. Reload the page to try again.', 'code-snippets' ) );
		}

		if ( is_wp_error( $result ) || is_array( $result ) ) {
			return $result;
		}

		return new WP_Error( 'code_snippets_yolo_api_failed', __( 'YOLO could not answer. Reload the page to try again.', 'code-snippets' ) );
	}
}
