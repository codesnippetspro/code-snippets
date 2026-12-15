<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\AI_Bridge\Yolo_Release;
use Code_Snippets\UnitTestCase;
use WP_Error;
use ZipArchive;
use const Code_Snippets\PLUGIN_VERSION;

/**
 * Tests for verifying a YOLO release before it is installed.
 *
 * @group ai-bridge
 */
class Yolo_Release_Test extends UnitTestCase {

	/**
	 * Signed fields of YOLO 1.0.1, as published in YOLO's release manifest.
	 */
	private const RELEASE = [
		'version'      => '1.0.1',
		'download_url' => 'https://yolo-plugin.cloud/download/yolo/1.0.1',
		'sha256'       => 'b921a5f31671d2d62f84118be4f01113bf784d3ab9ae2addb35a0c2e7bf509bb',
		'signature'    => 'XS1r9ANAQp+xtu80xBd3ouKCISk5o2JYbbxjYmuqXqutdkNuufNQcc5DWTcHS9aQ9OesZESZkI28aT82VoH2AQ==',
		'key_id'       => '7185e06a7fe0efd5',
	];

	/**
	 * Signed fields of YOLO 0.99.38, a genuine release older than Code Snippets installs.
	 */
	private const OLD_RELEASE = [
		'version'      => '0.99.38',
		'download_url' => 'https://yolo-plugin.cloud/download/yolo/0.99.38',
		'sha256'       => '90b2e035b4c66be4cefbdf15c5e557fe3dc86094e4c661dee2a39b85f9fb637f',
		'signature'    => '5QnYxb35umkcwaiIN7964MFPFEVwN8LH2XqhIpIW9SBdg2q45oZ8S8x/J+2Xj6Xj0Q74NPfzSILC3nYXi/NKCw==',
		'key_id'       => '7185e06a7fe0efd5',
	];

	/**
	 * Temporary files made by a test.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Remove temporary files and HTTP fakes.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'pre_http_request' );

		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}

		parent::tear_down();
	}

	/**
	 * Build a plugin zip.
	 *
	 * @param array<string, string> $files Contents by path inside the zip.
	 *
	 * @return string Path of the zip.
	 */
	private function make_zip( array $files ): string {
		$path = wp_tempnam( 'yolo-release-test.zip' );
		$this->files[] = $path;

		$zip = new ZipArchive();
		$zip->open( $path, ZipArchive::OVERWRITE );

		foreach ( $files as $name => $contents ) {
			$zip->addFromString( $name, $contents );
		}

		$zip->close();
		return $path;
	}

	/**
	 * Header of a main plugin file.
	 *
	 * @param string $version Version in the header.
	 *
	 * @return string
	 */
	private static function plugin_file( string $version ): string {
		return "<?php\n/**\n * Plugin Name: YOLO\n * Version: $version\n */\n";
	}

	/**
	 * Answer HTTP requests with a fake, recording each request's URL and arguments.
	 *
	 * @param callable $respond Called with the URL and arguments; returns the response.
	 *
	 * @return \ArrayObject<int, array{url: string, args: array<string, mixed>}> Requests made, filled in as they happen.
	 */
	private function fake_http( callable $respond ): \ArrayObject {
		$requests = new \ArrayObject();

		add_filter(
			'pre_http_request',
			static function ( $preempt, array $args, string $url ) use ( $respond, $requests ) {
				$requests[] = [
					'url'  => $url,
					'args' => $args,
				];

				return $respond( $url, $args );
			},
			10,
			3
		);

		return $requests;
	}

	/**
	 * HTTP response.
	 *
	 * @param int                   $code    Status code.
	 * @param string                $body    Body.
	 * @param array<string, string> $headers Headers.
	 *
	 * @return array<string, mixed>
	 */
	private static function response( int $code, string $body = '', array $headers = [] ): array {
		return [
			'headers'  => $headers,
			'body'     => $body,
			'response' => [
				'code'    => $code,
				'message' => '',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * A genuine release verifies.
	 *
	 * @return void
	 */
	public function test_accepts_a_genuine_release(): void {
		$this->assertTrue( Yolo_Release::is_signature_valid( self::RELEASE ) );
	}

	/**
	 * A release whose version, hash or key was changed does not verify.
	 *
	 * @return void
	 */
	public function test_rejects_a_tampered_release(): void {
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'sha256' => str_repeat( '0', 64 ) ] ) ) );
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'version' => '1.0.2' ] ) ) );
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'key_id' => '63fee247d59e0898' ] ) ) );
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'key_id' => '0000000000000000' ] ) ) );
	}

	/**
	 * A genuine release older than Code Snippets installs is refused before its package is downloaded.
	 *
	 * @return void
	 */
	public function test_refuses_an_older_genuine_release(): void {
		$this->assertTrue( Yolo_Release::is_signature_valid( self::OLD_RELEASE ) );

		$requests = $this->fake_http( static fn() => self::response( 200, (string) wp_json_encode( self::OLD_RELEASE ) ) );

		$result = ( new Yolo_Release() )->download();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'code_snippets_yolo_release_too_old', $result->get_error_code() );
		$this->assertCount( 1, $requests );
		$this->assertSame( Yolo_Release::MANIFEST_URL, $requests[0]['url'] );
	}

	/**
	 * Only well-formed manifests are read; anything else is refused before downloading.
	 *
	 * @return void
	 */
	public function test_parses_only_well_formed_manifests(): void {
		$manifest = array_merge( self::RELEASE, [ 'name' => 'YOLO' ] );

		$this->assertSame( self::RELEASE, Yolo_Release::parse_manifest( $manifest ) );
		$this->assertNull( Yolo_Release::parse_manifest( null ) );
		$this->assertNull( Yolo_Release::parse_manifest( array_merge( self::RELEASE, [ 'version' => '1.0; rm -rf' ] ) ) );
		$this->assertNull( Yolo_Release::parse_manifest( array_merge( self::RELEASE, [ 'sha256' => 'abc' ] ) ) );

		$missing = self::RELEASE;
		unset( $missing['signature'] );
		$this->assertNull( Yolo_Release::parse_manifest( $missing ) );
	}

	/**
	 * A package is only fetched from YOLO's own address for the signed version.
	 *
	 * @return void
	 */
	public function test_refuses_a_package_anywhere_else(): void {
		$this->assertNull( Yolo_Release::parse_manifest( array_merge( self::RELEASE, [ 'download_url' => 'https://example.org/download/yolo/1.0.1' ] ) ) );
		$this->assertNull( Yolo_Release::parse_manifest( array_merge( self::RELEASE, [ 'download_url' => 'https://yolo-plugin.cloud/download/yolo/1.0.0' ] ) ) );
		$this->assertNull( Yolo_Release::parse_manifest( array_merge( self::RELEASE, [ 'download_url' => 'http://yolo-plugin.cloud/download/yolo/1.0.1' ] ) ) );

		$missing = self::RELEASE;
		unset( $missing['download_url'] );
		$this->assertNull( Yolo_Release::parse_manifest( $missing ) );
	}

	/**
	 * The version is read from the main plugin file, at the root or in the package's one top-level folder.
	 *
	 * @return void
	 */
	public function test_reads_the_package_version(): void {
		$this->assertSame( '1.2.3', Yolo_Release::read_package_version( $this->make_zip( [ 'yolop/yolop.php' => self::plugin_file( '1.2.3' ) ] ) ) );
		$this->assertSame( '1.2.3', Yolo_Release::read_package_version( $this->make_zip( [ 'yolop.php' => self::plugin_file( '1.2.3' ) ] ) ) );
		$this->assertNull( Yolo_Release::read_package_version( $this->make_zip( [ 'yolop/includes/yolop.php' => self::plugin_file( '1.2.3' ) ] ) ) );
		$this->assertNull( Yolo_Release::read_package_version( $this->make_zip( [ 'yolop/readme.txt' => 'Version: 1.2.3' ] ) ) );
	}

	/**
	 * A package passes only with the signed hash and the signed version inside.
	 *
	 * @return void
	 */
	public function test_checks_the_package_hash_and_version(): void {
		$path = $this->make_zip( [ 'yolop/yolop.php' => self::plugin_file( '1.2.3' ) ] );
		$signed = [
			'version' => '1.2.3',
			'sha256'  => hash_file( 'sha256', $path ),
		];

		$this->assertNull( Yolo_Release::check_package( $path, $signed ) );

		$error = Yolo_Release::check_package( $path, array_merge( $signed, [ 'sha256' => str_repeat( '0', 64 ) ] ) );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'code_snippets_yolo_hash_mismatch', $error->get_error_code() );

		$error = Yolo_Release::check_package( $path, array_merge( $signed, [ 'version' => '1.2.4' ] ) );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'code_snippets_yolo_version_mismatch', $error->get_error_code() );
	}

	/**
	 * The manifest is read with Code Snippets' own user agent, which does not name the site, and without redirects.
	 *
	 * @return void
	 */
	public function test_reads_the_manifest_without_naming_the_site(): void {
		$requests = $this->fake_http( static fn() => self::response( 200, (string) wp_json_encode( self::RELEASE ) ) );

		$this->assertSame( self::RELEASE, ( new Yolo_Release() )->fetch_manifest() );
		$this->assertCount( 1, $requests );
		$this->assertSame( Yolo_Release::MANIFEST_URL, $requests[0]['url'] );
		$this->assertSame( 'CodeSnippets/' . PLUGIN_VERSION, $requests[0]['args']['user-agent'] );
		$this->assertSame( 0, $requests[0]['args']['redirection'] );
	}

	/**
	 * When YOLO's rate limit is reached, the person is told how long to wait.
	 *
	 * @return void
	 */
	public function test_explains_a_rate_limit(): void {
		$this->fake_http( static fn() => self::response( 429, '', [ 'retry-after' => '90' ] ) );

		$error = ( new Yolo_Release() )->fetch_manifest();

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'code_snippets_yolo_rate_limited', $error->get_error_code() );
		$this->assertStringContainsString( '2 minutes', $error->get_error_message() );
	}

	/**
	 * A swapped package is downloaded from the signed address, refused, and deleted.
	 *
	 * @return void
	 */
	public function test_refuses_and_deletes_a_swapped_package(): void {
		$requests = $this->fake_http(
			static function ( string $url, array $args ) {
				if ( Yolo_Release::MANIFEST_URL === $url ) {
					return self::response( 200, (string) wp_json_encode( self::RELEASE ) );
				}

				file_put_contents( $args['filename'], 'not the signed release' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return self::response( 200 );
			}
		);

		$result = ( new Yolo_Release() )->download();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'code_snippets_yolo_hash_mismatch', $result->get_error_code() );
		$this->assertCount( 2, $requests );
		$this->assertSame( self::RELEASE['download_url'], $requests[1]['url'] );
		$this->assertSame( 'CodeSnippets/' . PLUGIN_VERSION, $requests[1]['args']['user-agent'] );
		$this->assertFileDoesNotExist( $requests[1]['args']['filename'] );
	}
}
