<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\AI_Bridge\Yolo_Release;
use Code_Snippets\UnitTestCase;

/**
 * Tests for verifying a YOLO release before it is installed.
 *
 * @group ai-bridge
 */
class Yolo_Release_Test extends UnitTestCase {

	/**
	 * Signed fields of YOLO 0.99.38, as published in YOLO's release manifest.
	 */
	private const RELEASE = [
		'version'   => '0.99.38',
		'sha256'    => '90b2e035b4c66be4cefbdf15c5e557fe3dc86094e4c661dee2a39b85f9fb637f',
		'signature' => '5QnYxb35umkcwaiIN7964MFPFEVwN8LH2XqhIpIW9SBdg2q45oZ8S8x/J+2Xj6Xj0Q74NPfzSILC3nYXi/NKCw==',
		'key_id'    => '7185e06a7fe0efd5',
	];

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
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'version' => '0.99.39' ] ) ) );
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'key_id' => '63fee247d59e0898' ] ) ) );
		$this->assertFalse( Yolo_Release::is_signature_valid( array_merge( self::RELEASE, [ 'key_id' => '0000000000000000' ] ) ) );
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
}
