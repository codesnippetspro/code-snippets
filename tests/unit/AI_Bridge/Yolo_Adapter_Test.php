<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\AI_Bridge\Yolo_Adapter;
use Code_Snippets\UnitTestCase;

/**
 * Tests for reading YOLO's state when YOLO is not loaded.
 *
 * @group ai-bridge
 */
class Yolo_Adapter_Test extends UnitTestCase {

	/**
	 * Without YOLO's classes, every filter passes its value through unchanged.
	 *
	 * @return void
	 */
	public function test_passes_values_through_without_yolo(): void {
		$adapter = new Yolo_Adapter();

		$status = [
			'connected'   => false,
			'agent_label' => '',
		];

		$undo = [
			'available' => false,
			'url'       => '',
		];

		$this->assertSame( $status, $adapter->filter_status( $status ) );
		$this->assertSame( [], $adapter->filter_agents( [] ) );
		$this->assertSame( [], $adapter->filter_activity( [] ) );
		$this->assertSame( $undo, $adapter->filter_undo( $undo ) );
		$this->assertSame( 'https://example.com/mcp', $adapter->filter_mcp_url( 'https://example.com/mcp' ) );
	}

	/**
	 * Values the bridge plugin has already replaced with something unusable are left alone.
	 *
	 * @return void
	 */
	public function test_leaves_unexpected_values_alone(): void {
		$adapter = new Yolo_Adapter();

		$this->assertNull( $adapter->filter_status( null ) );
		$this->assertSame( 'none', $adapter->filter_agents( 'none' ) );
		$this->assertNull( $adapter->filter_activity( null ) );
		$this->assertNull( $adapter->filter_undo( null ) );
	}

	/**
	 * Times YOLO stores in the site's timezone are read as that timezone, not as UTC.
	 *
	 * @return void
	 */
	public function test_reads_times_in_the_site_timezone(): void {
		update_option( 'timezone_string', 'Europe/Berlin' );

		$this->assertSame( strtotime( '2026-07-01 10:00:00 UTC' ), Yolo_Adapter::local_to_timestamp( '2026-07-01 12:00:00' ) );
		$this->assertSame( 0, Yolo_Adapter::local_to_timestamp( '' ) );
		$this->assertSame( 0, Yolo_Adapter::local_to_timestamp( '0000-00-00 00:00:00' ) );

		update_option( 'timezone_string', '' );
	}

	/**
	 * Each YOLO route is filed under the part of the site it changes.
	 *
	 * @return void
	 */
	public function test_files_changes_by_area(): void {
		$this->assertSame( 'code', Yolo_Adapter::get_area( '/extensions/my-extension' ) );
		$this->assertSame( 'settings', Yolo_Adapter::get_area( '/settings' ) );
		$this->assertSame( 'content', Yolo_Adapter::get_area( '/posts/12' ) );
		$this->assertSame( 'plugins', Yolo_Adapter::get_area( '/plugins/akismet/activate' ) );
		$this->assertSame( 'snippets', Yolo_Adapter::get_area( '/snippets/4' ) );
		$this->assertSame( 'other', Yolo_Adapter::get_area( '/backups' ) );
	}
}
