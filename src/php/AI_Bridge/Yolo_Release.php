<?php

namespace Code_Snippets\AI_Bridge;

use WP_Error;

/**
 * Downloads the current YOLO release and proves it is genuine before it is installed.
 *
 * YOLO is published on YOLO's own site rather than in the WordPress.org
 * directory. A release is trusted only when its bytes hash to the value in
 * YOLO's release manifest, and that hash is signed with one of YOLO's release
 * keys pinned below: the same check YOLO's own updater makes. A tampered
 * manifest, a swapped zip or a compromised download host therefore cannot
 * get code installed through Code Snippets.
 *
 * @package Code_Snippets
 */
class Yolo_Release {

	/**
	 * Manifest describing the current release: version, SHA-256 and signature.
	 */
	public const MANIFEST_URL = 'https://cloud.yolo.rocks/api/plugin/latest.json';

	/**
	 * Where each release is downloaded from, followed by its version.
	 */
	public const DOWNLOAD_BASE = 'https://cloud.yolo.rocks/download/yolo/';

	/**
	 * Prefix of the signed message, which binds the signature to a version and a hash.
	 */
	private const MESSAGE_PREFIX = 'yolop-release:v1';

	/**
	 * Public halves of YOLO's Ed25519 release keys: key ID => base64 of the raw 32-byte key.
	 *
	 * Copied from YOLO's own updater. More than one key allows a rotation.
	 */
	private const RELEASE_KEYS = [
		'7185e06a7fe0efd5' => '8VJi1TGjl+Q0c3whUDMpw/sSjncKWyg62M1atG2ZwN0=',
		'63fee247d59e0898' => 'CgDw+ccqvYwByt9x6M0zO6xlDB4tVz+KxUBTwBgKrKk=',
	];

	/**
	 * Largest manifest accepted, in bytes.
	 */
	private const MAX_MANIFEST_BYTES = 524288;

	/**
	 * Read the current release from YOLO's manifest.
	 *
	 * @return array{version: string, sha256: string, signature: string, key_id: string}|WP_Error
	 */
	public function fetch_manifest() {
		$response = wp_safe_remote_get(
			self::MANIFEST_URL,
			[
				'timeout'             => 15,
				'limit_response_size' => self::MAX_MANIFEST_BYTES,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error(
				'code_snippets_yolo_manifest_unavailable',
				__( 'The YOLO release information could not be read. Please try again in a moment.', 'code-snippets' )
			);
		}

		$manifest = self::parse_manifest( json_decode( wp_remote_retrieve_body( $response ), true ) );

		return $manifest ?? new WP_Error(
			'code_snippets_yolo_manifest_invalid',
			__( 'The YOLO release information was incomplete, so nothing was downloaded.', 'code-snippets' )
		);
	}

	/**
	 * Take the signed fields from a decoded manifest.
	 *
	 * @param mixed $manifest Decoded manifest.
	 *
	 * @return array{version: string, sha256: string, signature: string, key_id: string}|null Null when a field is missing or malformed.
	 */
	public static function parse_manifest( $manifest ): ?array {
		if ( ! is_array( $manifest ) ) {
			return null;
		}

		$fields = [
			'version'   => '/^\d{1,4}(\.\d{1,4}){0,3}$/',
			'sha256'    => '/^[0-9a-f]{64}$/',
			'signature' => '#^[A-Za-z0-9+/]{86}==$#',
			'key_id'    => '/^[0-9a-f]{16}$/',
		];

		$parsed = [];

		foreach ( $fields as $field => $pattern ) {
			if ( ! isset( $manifest[ $field ] ) || ! is_string( $manifest[ $field ] ) || ! preg_match( $pattern, $manifest[ $field ] ) ) {
				return null;
			}

			$parsed[ $field ] = $manifest[ $field ];
		}

		return $parsed;
	}

	/**
	 * Whether a release's signature is valid for its version and hash.
	 *
	 * @param array{version: string, sha256: string, signature: string, key_id: string} $manifest Signed release fields.
	 *
	 * @return bool
	 */
	public static function is_signature_valid( array $manifest ): bool {
		$public_key = self::RELEASE_KEYS[ $manifest['key_id'] ] ?? null;

		if ( null === $public_key || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}

		$message = self::MESSAGE_PREFIX . "\n" . $manifest['version'] . "\n" . $manifest['sha256'];

		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding a signature and key, not hiding code.
			return sodium_crypto_sign_verify_detached( base64_decode( $manifest['signature'], true ), $message, base64_decode( $public_key, true ) );
		} catch ( \Throwable $error ) {
			return false;
		}
	}

	/**
	 * Download the current release and verify it.
	 *
	 * @return array{path: string, version: string}|WP_Error Local path of the verified zip, which the caller must delete.
	 */
	public function download() {
		$manifest = $this->fetch_manifest();

		if ( is_wp_error( $manifest ) ) {
			return $manifest;
		}

		if ( ! self::is_signature_valid( $manifest ) ) {
			return new WP_Error(
				'code_snippets_yolo_signature_invalid',
				__( 'The YOLO release could not be verified as genuine, so it was not installed.', 'code-snippets' )
			);
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$path = download_url( self::DOWNLOAD_BASE . rawurlencode( $manifest['version'] ), 120 );

		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$hash = hash_file( 'sha256', $path );

		if ( ! is_string( $hash ) || ! hash_equals( $manifest['sha256'], $hash ) ) {
			wp_delete_file( $path );

			return new WP_Error(
				'code_snippets_yolo_hash_mismatch',
				__( 'The downloaded YOLO package did not match its signed release, so it was not installed.', 'code-snippets' )
			);
		}

		return [
			'path'    => $path,
			'version' => $manifest['version'],
		];
	}
}
