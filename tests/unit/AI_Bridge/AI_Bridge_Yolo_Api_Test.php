<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\AI_Bridge\AI_Bridge;
use Code_Snippets\UnitTestCase;
use WP_Error;
use WP_UnitTest_Factory;

require_once __DIR__ . '/Fake_Yolo_Api.php';

/**
 * Tests for what the "Connect your AI" sidebar reads from YOLO's PHP API.
 *
 * @group ai-bridge
 */
class AI_Bridge_Yolo_Api_Test extends UnitTestCase {

	/**
	 * ID of a change, in YOLO's format.
	 */
	private const OP_ID = '0123456789abcdef0123456789abcdef';

	/**
	 * Administrator user ID; a super admin on multisite.
	 *
	 * @var int
	 */
	protected static int $admin_id;

	/**
	 * YOLO's PHP API, with set answers.
	 *
	 * @var Fake_Yolo_Api
	 */
	private Fake_Yolo_Api $api;

	/**
	 * Bridge under test.
	 *
	 * @var AI_Bridge
	 */
	private AI_Bridge $bridge;

	/**
	 * Version of the pretend YOLO, from its plugin header.
	 *
	 * @var string
	 */
	private string $yolo_version = '1.0.0';

	/**
	 * Create the fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id = $factory->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Pretend YOLO is installed and active, with a fake PHP API.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin_id );

		add_filter(
			'code_snippets/ai_bridge/plugin_state',
			fn(): array => [
				'installed' => true,
				'active'    => true,
				'basename'  => 'yolop/yolop.php',
				'version'   => $this->yolo_version,
			]
		);

		$this->api = new Fake_Yolo_Api();
		$this->bridge = new AI_Bridge( null, $this->api );
	}

	/**
	 * Forget the faked plugin state.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'code_snippets/ai_bridge/plugin_state' );
		parent::tear_down();
	}

	/**
	 * A connection as YOLO's status gives it.
	 *
	 * @param string $last_used When it was last used, as an ISO 8601 date.
	 *
	 * @return array<string, mixed>
	 */
	private function connected_status( string $last_used ): array {
		return [
			'connected'   => true,
			'connections' => 2,
			'waiting'     => 1,
			'by_type'     => [ 'key' => 2 ],
			'latest'      => [
				'app'       => 'claude-desktop',
				'name'      => 'Work laptop',
				'type'      => 'key',
				'last_used' => $last_used,
				'logo'      => content_url( 'plugins/yolop/includes/admin/img/apps/claude-desktop.svg' ),
			],
			'mcp_url'      => rest_url( 'yolop/v1/mcp' ),
			'setup_url'    => admin_url( 'admin.php?page=yolop' ),
			'activity_url' => admin_url( 'admin.php?page=yolop-activity' ),
		];
	}

	/**
	 * The links to YOLO's setup and activity screens are the ones YOLO gives, and only when they are in this admin.
	 *
	 * @return void
	 */
	public function test_links_to_yolo_come_from_yolo(): void {
		$status = $this->connected_status( gmdate( 'Y-m-d\TH:i:s\Z' ) );
		$status['setup_url'] = admin_url( 'admin.php?page=yolo-setup-moved' );
		$status['activity_url'] = 'https://example.org/wp-admin/admin.php?page=yolop-activity';
		$this->api->status = $status;

		$urls = $this->bridge->get_screen_data()['urls'];

		$this->assertSame( admin_url( 'admin.php?page=yolo-setup-moved' ), $urls['setup'] );
		$this->assertSame( '', $urls['activity'] );
	}

	/**
	 * Without YOLO's PHP API there are no links into YOLO, as there is nothing to say where its screens are.
	 *
	 * @return void
	 */
	public function test_no_links_to_yolo_without_the_php_api(): void {
		$this->api->available = false;
		$urls = $this->bridge->get_screen_data()['urls'];

		$this->assertSame( '', $urls['setup'] );
		$this->assertSame( '', $urls['activity'] );
	}

	/**
	 * Connecting to YOLO Cloud starts at YOLO's own admin action, with the nonce YOLO checks, when YOLO handles it.
	 *
	 * @return void
	 */
	public function test_links_to_yolo_cloud_connect_when_yolo_handles_it(): void {
		$this->assertSame( '', $this->bridge->get_screen_data()['urls']['cloudConnect'] );

		add_action( 'admin_post_yolop_cloud_connect', '__return_null' );
		$url = $this->bridge->get_screen_data()['urls']['cloudConnect'];
		remove_all_actions( 'admin_post_yolop_cloud_connect' );

		$this->assertStringStartsWith( admin_url( 'admin-post.php?' ), $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( 'yolop_cloud_connect', $query['action'] );
		$this->assertSame( 1, wp_verify_nonce( $query['_wpnonce'], 'yolop_cloud_connect' ) );
	}

	/**
	 * There is no YOLO Cloud link without YOLO's PHP API, or for someone YOLO would turn away.
	 *
	 * @return void
	 */
	public function test_no_yolo_cloud_link_without_the_api_or_capability(): void {
		add_action( 'admin_post_yolop_cloud_connect', '__return_null' );

		$this->api->available = false;
		$without_api = $this->bridge->get_screen_data()['urls']['cloudConnect'];

		$this->api->available = true;
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$without_capability = $this->bridge->get_screen_data()['urls']['cloudConnect'];

		remove_all_actions( 'admin_post_yolop_cloud_connect' );

		$this->assertSame( '', $without_api );
		$this->assertSame( '', $without_capability );
	}

	/**
	 * YOLO changes snippets, through this plugin's API, from version 1.0.1; before that it only reads them.
	 *
	 * @return void
	 */
	public function test_says_whether_yolo_changes_snippets(): void {
		$this->api->status = $this->connected_status( gmdate( 'Y-m-d\TH:i:s\Z' ) );
		$this->assertFalse( $this->bridge->get_screen_data()['yoloChangesSnippets'] );

		$this->yolo_version = '1.0.1';
		$this->bridge->flush_plugin_state();
		$this->assertTrue( $this->bridge->get_screen_data()['yoloChangesSnippets'] );

		$this->api->available = false;
		$this->assertFalse( $this->bridge->get_screen_data()['yoloChangesSnippets'] );
	}

	/**
	 * A YOLO too old for its PHP API is reported as needing an update.
	 *
	 * @return void
	 */
	public function test_asks_for_an_update_without_the_php_api(): void {
		$this->api->available = false;
		$data = $this->bridge->get_screen_data();

		$this->assertSame( 'needs_update', $data['state'] );
		$this->assertSame( 'needs_update', $this->bridge->get_state() );
		$this->assertNull( $data['connections']['latest'] );
		$this->assertSame( [], $data['activity'] );
		$this->assertStringContainsString( 'plugins.php', $data['urls']['update'] );
	}

	/**
	 * The connection comes from YOLO's status: its app, name, logo and when it was last used.
	 *
	 * @return void
	 */
	public function test_reads_the_connection_from_yolo(): void {
		$this->api->status = $this->connected_status( gmdate( 'Y-m-d\TH:i:s\Z' ) );
		$data = $this->bridge->get_screen_data();

		$this->assertSame( 'connected', $data['state'] );
		$this->assertSame( 'Work laptop', $data['agentLabel'] );
		$this->assertSame( 'claude-desktop', $data['connectedApp'] );
		$this->assertSame( 2, $data['connections']['total'] );
		$this->assertSame( 1, $data['connections']['waiting'] );
		$this->assertSame( 'claude-desktop', $data['connections']['latest']['app'] );
		$this->assertSame( 'Work laptop', $data['connections']['latest']['label'] );
		$this->assertTrue( $data['connections']['latest']['live'] );
		$this->assertStringEndsWith( 'claude-desktop.svg', $data['connections']['latest']['logo'] );
		$this->assertStringEndsWith( 'yolop/v1/mcp', $data['mcpUrl'] );
		$this->assertSame( '', $data['yoloError'] );
	}

	/**
	 * A connection last used long ago is not working now, and a logo from elsewhere is dropped.
	 *
	 * @return void
	 */
	public function test_older_connection_is_not_live(): void {
		$status = $this->connected_status( '2026-01-01T10:00:00Z' );
		$status['latest']['logo'] = 'https://example.org/logo.svg';
		$this->api->status = $status;

		$latest = $this->bridge->get_screen_data()['connections']['latest'];

		$this->assertFalse( $latest['live'] );
		$this->assertSame( '2026-01-01T10:00:00+00:00', $latest['last_seen'] );
		$this->assertSame( '', $latest['logo'] );
	}

	/**
	 * Each change can be undone on its own, or says why it can't.
	 *
	 * @return void
	 */
	public function test_lists_changes_with_their_own_undo(): void {
		$this->api->status = $this->connected_status( gmdate( 'Y-m-d\TH:i:s\Z' ) );
		$this->api->activity = [
			[
				'op_id'       => self::OP_ID,
				'summary'     => 'Edited page “About”',
				'app'         => [
					'app' => 'claude-desktop',
					'name' => 'Work laptop',
				],
				'time'        => '2026-12-15T09:30:00Z',
				'undone'      => false,
				'can_undo'    => true,
				'reason'      => '',
				'reason_text' => '',
			],
			[
				'op_id'       => 'fedcba9876543210fedcba9876543210',
				'summary'     => 'Changed site settings',
				'app'         => [
					'app' => 'cursor',
					'name' => 'Cursor',
				],
				'time'        => '2026-12-15T09:00:00Z',
				'undone'      => false,
				'can_undo'    => false,
				'reason'      => 'protected',
				'reason_text' => 'Protect mode locks this.',
			],
			[
				'op_id'       => 'not an id',
				'summary'     => 'Skipped',
				'app'         => [],
				'time'        => null,
				'undone'      => false,
				'can_undo'    => true,
				'reason'      => '',
				'reason_text' => '',
			],
		];

		$activity = $this->bridge->get_screen_data()['activity'];

		$this->assertCount( 2, $activity );
		$this->assertSame( self::OP_ID, $activity[0]['opId'] );
		$this->assertSame( 'Edited page “About”', $activity[0]['summary'] );
		$this->assertSame( 'Work laptop', $activity[0]['agent'] );
		$this->assertSame( 'claude-desktop', $activity[0]['app'] );
		$this->assertTrue( $activity[0]['canUndo'] );
		$this->assertSame( '', $activity[0]['reason'] );
		$this->assertFalse( $activity[1]['canUndo'] );
		$this->assertStringContainsString( 'Protect', $activity[1]['reason'] );
	}

	/**
	 * Setup shows whether app sign-in works on this site, and where YOLO sets up each app.
	 *
	 * @return void
	 */
	public function test_reads_setup_from_yolo(): void {
		$this->api->steps = [
			'apps'   => [
				[
					'id'   => 'cursor',
					'ways' => [ [ 'url' => admin_url( 'admin.php?page=yolop&yolop_app=cursor' ) ] ],
				],
				[
					'id'   => 'evil',
					'ways' => [ [ 'url' => 'https://example.org/' ] ],
				],
			],
			'signin' => [
				'available'   => false,
				'reason'      => 'not_public',
				'reason_text' => 'This site isn’t on the public internet.',
				'fix_url'     => '',
			],
		];

		$data = $this->bridge->get_screen_data();

		$this->assertSame( 'not_connected', $data['state'] );
		$this->assertFalse( $data['signin']['available'] );
		$this->assertStringContainsString( 'public internet', $data['signin']['reason'] );
		$this->assertStringContainsString( 'yolop_app=cursor', $data['setupUrls']['cursor'] );
		$this->assertArrayNotHasKey( 'evil', $data['setupUrls'] );
	}

	/**
	 * When YOLO cannot answer, the sidebar says so instead of showing nothing.
	 *
	 * @return void
	 */
	public function test_reports_a_yolo_error(): void {
		$this->api->status = new WP_Error( 'yolop_api_not_ready', 'YOLO can’t read its own tables right now.' );
		$data = $this->bridge->get_screen_data();

		$this->assertSame( 'not_connected', $data['state'] );
		$this->assertStringContainsString( 'tables', $data['yoloError'] );
	}

	/**
	 * Undo passes one change's ID to YOLO, and hands back YOLO's notes.
	 *
	 * @return void
	 */
	public function test_undoes_one_change(): void {
		$this->api->undo = [
			'op_id'  => self::OP_ID,
			'undone' => true,
			'items'  => 1,
			'notes'  => [ 'No safety backup was taken first.' ],
		];

		$result = $this->bridge->undo_change( self::OP_ID );

		$this->assertSame( [ self::OP_ID ], $this->api->undone );
		$this->assertSame( [ 'No safety backup was taken first.' ], $result['notes'] );
	}

	/**
	 * An ID that is not one of YOLO's is refused without asking YOLO.
	 *
	 * @return void
	 */
	public function test_refuses_an_undo_with_a_bad_id(): void {
		$result = $this->bridge->undo_change( '../../etc' );

		$this->assertWPError( $result );
		$this->assertSame( [], $this->api->undone );
	}

	/**
	 * YOLO's refusals are passed on in words for the person.
	 *
	 * @return void
	 */
	public function test_explains_a_refused_undo(): void {
		$this->api->undo = new WP_Error( 'yolop_undo_conflict', 'Something this change touched was changed again later.', [ 'status' => 409 ] );
		$result = $this->bridge->undo_change( self::OP_ID );

		$this->assertWPError( $result );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertStringContainsString( 'changed again', $result->get_error_message() );
	}
}
