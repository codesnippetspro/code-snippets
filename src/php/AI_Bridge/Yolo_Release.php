<?php

namespace Code_Snippets\AI_Bridge;

use PclZip;
use WP_Error;
use ZipArchive;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * Downloads the current YOLO release and proves it is genuine before it is installed.
 *
 * YOLO is published on YOLO's own site rather than in the WordPress.org
 * directory. A release is trusted only when its bytes hash to the value in
 * YOLO's release manifest, that hash is signed with one of YOLO's release
 * keys pinned below, and the plugin inside is the version that was signed:
 * the same checks YOLO's own updater makes. A tampered manifest, a swapped
 * zip or a compromised download host therefore cannot get code installed
 * through Code Snippets. A release older than the minimum below is refused
 * even when genuine, so an old signed release cannot be served instead.
 *
 * Both addresses are a stable contract YOLO keeps for Code Snippets. Neither
 * request sends WordPress's usual user agent, which names the site, so YOLO
 * does not count a site as running YOLO before it is installed.
 *
 * @package Code_Snippets
 */
class Yolo_Release {

	/**
	 * Manifest describing the current release: version, download address, SHA-256 and signature.
	 */
	public const MANIFEST_URL = 'https://yolo-plugin.cloud/api/plugin/latest.json';

	/**
	 * Where each release is downloaded from, followed by its version.
	 */
	public const DOWNLOAD_BASE = 'https://yolo-plugin.cloud/download/yolo/';

	/**
	 * Oldest release installed. A genuine but older release, which may have flaws fixed since, is refused.
	 */
	public const MINIMUM_VERSION = '1.0.1';

	/**
	 * Main plugin file inside the package, whose header carries the version.
	 */
	private const PLUGIN_FILE = 'yolop.php';

	/**
	 * Prefix of the signed message, which binds the signature to a version and a hash.
	 */
	private const MESSAGE_PREFIX = 'yolop-release:v1';

	/**
	 * Public halves of YOLO's Ed25519 release keys: key ID => base64 of the raw 32-byte key.
	 *
	 * YOLO signs every release with the first and keeps the second for an emergency rotation, so both are accepted.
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
	 * Largest package accepted, in bytes.
	 */
	private const MAX_PACKAGE_BYTES = 52428800;

	/**
	 * How much of the main plugin file is read to find its version, in bytes.
	 */
	private const HEADER_BYTES = 8192;

	/**
	 * Redirects followed for the package, which YOLO sends to a short-lived storage address.
	 */
	private const PACKAGE_REDIRECTS = 3;

	/**
	 * HTTP status YOLO answers with when its rate limit is reached.
	 */
	private const STATUS_TOO_MANY_REQUESTS = 429;

	/**
	 * User agent sent with both requests: Code Snippets and its version, without the site's address.
	 *
	 * @return string
	 */
	public static function get_user_agent(): string {
		return 'CodeSnippets/' . PLUGIN_VERSION;
	}

	/**
	 * Read the current release from YOLO's manifest.
	 *
	 * @return array{version: string, download_url: string, sha256: string, signature: string, key_id: string}|WP_Error
	 */
	public function fetch_manifest() {
		$response = wp_safe_remote_get(
			self::MANIFEST_URL,
			[
				'timeout'             => 15,
				'redirection'         => 0,
				'user-agent'          => self::get_user_agent(),
				'limit_response_size' => self::MAX_MANIFEST_BYTES,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( self::STATUS_TOO_MANY_REQUESTS === $status ) {
			return self::rate_limited( $response );
		}

		if ( 200 !== $status ) {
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
	 * @return array{version: string, download_url: string, sha256: string, signature: string, key_id: string}|null Null
	 *         when a field is missing or malformed, or the package is not at YOLO's own address for that version.
	 */
	public static function parse_manifest( $manifest ): ?array {
		if ( ! is_array( $manifest ) ) {
			return null;
		}

		$fields = [
			'version'      => '/^\d{1,4}(\.\d{1,4}){0,3}$/',
			'download_url' => '#^https://\S+$#',
			'sha256'       => '/^[0-9a-f]{64}$/',
			'signature'    => '#^[A-Za-z0-9+/]{86}==$#',
			'key_id'       => '/^[0-9a-f]{16}$/',
		];

		$parsed = [];

		foreach ( $fields as $field => $pattern ) {
			if ( ! isset( $manifest[ $field ] ) || ! is_string( $manifest[ $field ] ) || ! preg_match( $pattern, $manifest[ $field ] ) ) {
				return null;
			}

			$parsed[ $field ] = $manifest[ $field ];
		}

		return self::DOWNLOAD_BASE . $parsed['version'] === $parsed['download_url'] ? $parsed : null;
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
	 * Check a downloaded package against its signed release: its hash, and the version of the plugin inside.
	 *
	 * @param string                                 $path     Local path of the package.
	 * @param array{version: string, sha256: string} $manifest Signed release fields.
	 *
	 * @return WP_Error|null Null when the package is the signed release.
	 */
	public static function check_package( string $path, array $manifest ): ?WP_Error {
		$hash = hash_file( 'sha256', $path );

		if ( ! is_string( $hash ) || ! hash_equals( $manifest['sha256'], $hash ) ) {
			return new WP_Error(
				'code_snippets_yolo_hash_mismatch',
				__( 'The downloaded YOLO package did not match its signed release, so it was not installed.', 'code-snippets' )
			);
		}

		if ( self::read_package_version( $path ) !== $manifest['version'] ) {
			return new WP_Error(
				'code_snippets_yolo_version_mismatch',
				__( 'The downloaded YOLO package was not the version that was signed, so it was not installed.', 'code-snippets' )
			);
		}

		return null;
	}

	/**
	 * Read the version from the header of the main plugin file in a package.
	 *
	 * @param string $path Local path of the package.
	 *
	 * @return string|null Version, or null when the package has no readable main plugin file.
	 */
	public static function read_package_version( string $path ): ?string {
		$header = self::read_plugin_header( $path );

		if ( null === $header || ! preg_match( '/^[ \t\/*#@]*Version:(.*)$/mi', $header, $matches ) ) {
			return null;
		}

		return trim( _cleanup_header_comment( $matches[1] ) );
	}

	/**
	 * Read the start of the main plugin file, at the package root or in its one top-level folder.
	 *
	 * @param string $path Local path of the package.
	 *
	 * @return string|null Start of the file, or null when it is not in the package.
	 */
	private static function read_plugin_header( string $path ): ?string {
		$is_plugin_file = static fn( string $name ): bool =>
			self::PLUGIN_FILE === $name || 1 === preg_match( '#^[^/]+/' . preg_quote( self::PLUGIN_FILE, '#' ) . '$#', $name );

		if ( class_exists( ZipArchive::class ) ) {
			$zip = new ZipArchive();

			if ( true !== $zip->open( $path ) ) {
				return null;
			}

			for ( $index = 0, $count = $zip->count(); $index < $count; $index++ ) {
				$name = (string) $zip->getNameIndex( $index );

				if ( $is_plugin_file( $name ) ) {
					$contents = $zip->getFromIndex( $index, self::HEADER_BYTES );
					$zip->close();
					return is_string( $contents ) ? $contents : null;
				}
			}

			$zip->close();
			return null;
		}

		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$zip = new PclZip( $path );
		$entries = $zip->listContent();

		foreach ( is_array( $entries ) ? $entries : [] as $entry ) {
			if ( $is_plugin_file( (string) $entry['filename'] ) ) {
				$extracted = $zip->extractByIndex( $entry['index'], PCLZIP_OPT_EXTRACT_AS_STRING );
				return is_array( $extracted ) && isset( $extracted[0]['content'] ) ? substr( $extracted[0]['content'], 0, self::HEADER_BYTES ) : null;
			}
		}

		return null;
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

		if ( version_compare( $manifest['version'], self::MINIMUM_VERSION, '<' ) ) {
			return new WP_Error(
				'code_snippets_yolo_release_too_old',
				__( 'The YOLO release offered was older than Code Snippets installs, so it was not downloaded.', 'code-snippets' )
			);
		}

		$path = $this->fetch_package( $manifest['download_url'] );

		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$error = self::check_package( $path, $manifest );

		if ( $error ) {
			wp_delete_file( $path );
			return $error;
		}

		return [
			'path'    => $path,
			'version' => $manifest['version'],
		];
	}

	/**
	 * Download a package to a temporary file.
	 *
	 * @param string $url Package address, already checked against YOLO's own.
	 *
	 * @return string|WP_Error Local path of the package.
	 */
	private function fetch_package( string $url ) {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$path = wp_tempnam( 'yolop.zip' );

		if ( ! $path ) {
			return new WP_Error(
				'code_snippets_yolo_download_failed',
				__( 'WordPress could not save the YOLO download on this server.', 'code-snippets' )
			);
		}

		$response = wp_safe_remote_get(
			$url,
			[
				'timeout'             => 120,
				'redirection'         => self::PACKAGE_REDIRECTS,
				'user-agent'          => self::get_user_agent(),
				'stream'              => true,
				'filename'            => $path,
				'limit_response_size' => self::MAX_PACKAGE_BYTES,
			]
		);

		$status = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );

		if ( 200 === $status ) {
			return $path;
		}

		wp_delete_file( $path );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( self::STATUS_TOO_MANY_REQUESTS === $status ) {
			return self::rate_limited( $response );
		}

		return new WP_Error(
			'code_snippets_yolo_download_failed',
			__( 'YOLO could not be downloaded. Please try again in a moment.', 'code-snippets' )
		);
	}

	/**
	 * Explain that YOLO's rate limit was reached, and how long to wait.
	 *
	 * @param array<string, mixed> $response HTTP response.
	 *
	 * @return WP_Error
	 */
	private static function rate_limited( array $response ): WP_Error {
		$minutes = max( 1, (int) ceil( (int) wp_remote_retrieve_header( $response, 'retry-after' ) / MINUTE_IN_SECONDS ) );

		return new WP_Error(
			'code_snippets_yolo_rate_limited',
			sprintf(
				// translators: %d: number of minutes to wait.
				_n(
					'YOLO’s download server is busy. Please try again in %d minute.',
					'YOLO’s download server is busy. Please try again in %d minutes.',
					$minutes,
					'code-snippets'
				),
				$minutes
			)
		);
	}
}
