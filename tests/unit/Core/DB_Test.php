<?php

namespace Code_Snippets\Core;

use Code_Snippets\Model\Snippet;
use Code_Snippets\UnitTestCase;
use RuntimeException;
use WP_UnitTest_Factory;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippet;
use function Code_Snippets\save_snippet;
use const Code_Snippets\PLUGIN_VERSION;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- tests stand in and inspect the snippets table directly.

/**
 * Tests for the snippets table and writes to it.
 */
class DB_Test extends UnitTestCase {

	/**
	 * Snippet tables a test replaced with ones from before the authorship columns.
	 *
	 * @var string[]
	 */
	private array $shadowed = [];

	/**
	 * Plugin versions stored before a test changed them, by scope.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored_versions = [];

	/**
	 * Subsite that requests are made from in the network table tests.
	 *
	 * @var int
	 */
	private static int $subsite_id = 0;

	/**
	 * Unprefixed name of the network table a test registered with WordPress.
	 *
	 * @var string
	 */
	private string $network_table = '';

	/**
	 * Create the subsite shared by the network table tests.
	 *
	 * @param WP_UnitTest_Factory $factory Factory object.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		if ( is_multisite() ) {
			self::$subsite_id = $factory->blog->create();
		}
	}

	/**
	 * Remove the shared subsite.
	 *
	 * @return void
	 */
	public static function wpTearDownAfterClass() {
		global $wpdb;

		if ( ! self::$subsite_id ) {
			return;
		}

		// Plugins hooked to site deletion can still read the site's options after its tables are dropped.
		$suppressed = $wpdb->suppress_errors();
		wp_delete_site( self::$subsite_id );
		$wpdb->suppress_errors( $suppressed );

		self::$subsite_id = 0;
	}

	/**
	 * Remove the replacement table.
	 *
	 * @return void
	 */
	public function tear_down() {
		global $wpdb;

		foreach ( $this->shadowed as $table ) {
			$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS `$table`" );
			DB::table_exists( $table, true );
		}

		$this->shadowed = [];

		remove_all_filters( 'query' );
		parent::tear_down();
		$this->remove_network_table();
		$this->restore_versions();
	}

	/**
	 * Register a network table that does not exist yet, the same way as the real one.
	 *
	 * Tables are created and dropped for real while the test runs, so that SHOW TABLES sees them.
	 *
	 * @return string Prefixed table name.
	 */
	private function register_network_table(): string {
		global $wpdb;

		remove_filter( 'query', [ $this, '_create_temporary_tables' ] );
		remove_filter( 'query', [ $this, '_drop_temporary_tables' ] );

		$this->network_table      = 'ms_snippets_fixture';
		$wpdb->ms_global_tables[] = $this->network_table;
		$table                    = $wpdb->base_prefix . $this->network_table;

		$wpdb->query( "DROP TABLE IF EXISTS `$table`" );
		DB::table_exists( $table, true );

		return $table;
	}

	/**
	 * Drop and unregister the network table a test registered.
	 *
	 * Runs after the test's transaction is rolled back, as dropping a table commits whatever is still open.
	 *
	 * @return void
	 */
	private function remove_network_table(): void {
		global $wpdb;

		if ( ! $this->network_table ) {
			return;
		}

		$table = $wpdb->base_prefix . $this->network_table;
		$wpdb->query( "DROP TABLE IF EXISTS `$table`" );
		DB::table_exists( $table, true );

		$wpdb->ms_global_tables = array_values( array_diff( $wpdb->ms_global_tables, [ $this->network_table ] ) );
		$this->network_table    = '';
	}

	/**
	 * Put back the plugin versions a test changed.
	 *
	 * Changing a table ends the transaction a test runs in, so values written before the change are not rolled back.
	 *
	 * @return void
	 */
	private function restore_versions(): void {
		global $wpdb;

		if ( ! $this->stored_versions ) {
			return;
		}

		wp_cache_flush();

		foreach ( $this->stored_versions as $scope => $version ) {
			$network = 'network' === $scope;

			if ( false === $version ) {
				$network ? delete_site_option( 'code_snippets_version' ) : delete_option( 'code_snippets_version' );
			} else {
				$network ? update_site_option( 'code_snippets_version', $version ) : update_option( 'code_snippets_version', $version );
			}
		}

		$wpdb->query( 'COMMIT' );
		$this->stored_versions = [];
	}

	/**
	 * Stand in a snippets table that missed the upgrade adding the authorship columns.
	 *
	 * A temporary table hides the real one of the same name for this connection only.
	 *
	 * @param string $table Table to stand in for; the site snippets table when empty.
	 *
	 * @return void
	 */
	private function shadow_table_without_authorship( string $table = '' ): void {
		global $wpdb;

		$table = $table ? $table : code_snippets()->db->table;

		$wpdb->query(
			"CREATE TEMPORARY TABLE `$table` (
				id BIGINT(20) NOT NULL AUTO_INCREMENT,
				name TINYTEXT NOT NULL,
				description TEXT NOT NULL,
				code LONGTEXT NOT NULL,
				tags LONGTEXT NOT NULL,
				scope VARCHAR(15) NOT NULL DEFAULT 'global',
				condition_id BIGINT(20) NOT NULL DEFAULT 0,
				priority SMALLINT NOT NULL DEFAULT 10,
				active TINYINT(1) NOT NULL DEFAULT 0,
				modified DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
				revision BIGINT(20) NOT NULL DEFAULT 1,
				cloud_id VARCHAR(255) NULL,
				PRIMARY KEY (id)
			)"
		);

		$this->shadowed[] = $table;
		DB::table_exists( $table, true );
	}

	/**
	 * The names of the columns the current snippets table has.
	 *
	 * @param string $table Table to look at; the site snippets table when empty.
	 *
	 * @return string[]
	 */
	private function columns( string $table = '' ): array {
		global $wpdb;

		$table = $table ? $table : code_snippets()->db->table;

		return $wpdb->get_col( "SHOW COLUMNS FROM `$table`" );
	}

	/**
	 * A table that missed the authorship upgrade is upgraded by the first save, which then succeeds.
	 *
	 * @return void
	 */
	public function test_saving_upgrades_a_table_missing_a_column(): void {
		$this->shadow_table_without_authorship();
		$this->assertNotContains( 'updated_by', $this->columns() );

		$suppressed = $GLOBALS['wpdb']->suppress_errors();
		$created    = save_snippet(
			new Snippet(
				[
					'name' => 'Created on an old table',
					'code' => '// one',
				]
			)
		);
		$GLOBALS['wpdb']->suppress_errors( $suppressed );

		$this->assertNotNull( $created );
		$this->assertGreaterThan( 0, $created->id );
		$this->assertContains( 'created_by', $this->columns() );
		$this->assertContains( 'updated_by', $this->columns() );

		$created->code = '// two';
		$this->assertNotNull( save_snippet( $created ) );
		$this->assertSame( '// two', get_snippet( $created->id )->code );
	}

	/**
	 * An edit that cannot be written is reported as failed rather than returning the unchanged snippet.
	 *
	 * @return void
	 */
	public function test_failed_update_returns_null(): void {
		$snippet = save_snippet(
			new Snippet(
				[
					'name' => 'Cannot be updated',
					'code' => '// before',
				]
			)
		);
		$table   = code_snippets()->db->table;

		add_filter(
			'query',
			static fn( string $query ): string => 0 === strpos( $query, "UPDATE `$table`" ) ? 'UPDATE `cs_missing_table` SET id = 1' : $query
		);

		$snippet->code = '// after';

		$suppressed = $GLOBALS['wpdb']->suppress_errors();
		$saved      = save_snippet( $snippet );
		$GLOBALS['wpdb']->suppress_errors( $suppressed );

		$this->assertNull( $saved );

		remove_all_filters( 'query' );
		$this->assertSame( '// before', get_snippet( $snippet->id )->code );
	}

	/**
	 * Upgrading the tables reports success when they match the current schema.
	 *
	 * @return void
	 */
	public function test_create_or_upgrade_tables_reports_success(): void {
		$this->assertTrue( code_snippets()->db->create_or_upgrade_tables() );
	}

	/**
	 * A table upgrade that fails is not recorded as done, and is tried again once a short wait has passed.
	 *
	 * @return void
	 */
	public function test_failed_table_upgrade_is_tried_again(): void {
		$db     = code_snippets()->db;
		$tables = is_multisite() ? [ $db->table, $db->ms_table ] : [ $db->table ];

		foreach ( $tables as $table ) {
			$this->shadow_table_without_authorship( $table );
		}

		$this->stored_versions = [
			'site'    => get_option( 'code_snippets_version' ),
			'network' => get_site_option( 'code_snippets_version' ),
		];

		update_option( 'code_snippets_version', '4.0.0' );
		update_site_option( 'code_snippets_version', '4.0.0' );

		$block_changes = static function ( string $query ): string {
			return preg_match( '/^\s*ALTER TABLE/i', $query ) ? 'ALTER TABLE `cs_missing_table` ADD COLUMN x INT' : $query;
		};

		add_filter( 'query', $block_changes );
		$suppressed = $GLOBALS['wpdb']->suppress_errors();
		( new Upgrader( PLUGIN_VERSION, $db ) )->run();
		$GLOBALS['wpdb']->suppress_errors( $suppressed );
		remove_filter( 'query', $block_changes );

		$this->assertSame( '4.0.0', get_option( 'code_snippets_version' ), 'Site version not recorded' );
		$this->assertSame( '4.0.0', get_site_option( 'code_snippets_version' ), 'Network version not recorded' );

		// The next requests leave the table alone for a few minutes.
		$this->assertTrue( (bool) get_transient( Upgrader::TABLE_UPGRADE_WAIT ) );
		$this->assertLessThanOrEqual( time() + 300, (int) get_option( '_transient_timeout_' . Upgrader::TABLE_UPGRADE_WAIT ) );

		( new Upgrader( PLUGIN_VERSION, $db ) )->run();

		$this->assertSame( '4.0.0', get_option( 'code_snippets_version' ), 'Not tried again while waiting' );
		$this->assertNotContains( 'updated_by', $this->columns(), 'Table left alone while waiting' );

		if ( is_multisite() ) {
			$this->assertTrue( (bool) get_site_transient( Upgrader::TABLE_UPGRADE_WAIT ) );
			$this->assertSame( '4.0.0', get_site_option( 'code_snippets_version' ), 'Network not tried again while waiting' );
			$this->assertNotContains( 'updated_by', $this->columns( $db->ms_table ), 'Network table left alone while waiting' );
		}

		delete_transient( Upgrader::TABLE_UPGRADE_WAIT );
		delete_site_transient( Upgrader::TABLE_UPGRADE_WAIT );
		( new Upgrader( PLUGIN_VERSION, $db ) )->run();

		$this->assertSame( PLUGIN_VERSION, get_option( 'code_snippets_version' ) );

		foreach ( $tables as $table ) {
			$this->assertContains( 'updated_by', $this->columns( $table ), $table );
		}

		if ( is_multisite() ) {
			$this->assertSame( PLUGIN_VERSION, get_site_option( 'code_snippets_version' ) );
		}
	}

	/**
	 * On a new network whose first request is for a subsite, the network table is created by that request.
	 *
	 * @return void
	 */
	public function test_network_table_is_created_by_a_subsite_request(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network table only exists on multisite installs.' );
		}

		$db           = clone code_snippets()->db;
		$db->ms_table = $this->register_network_table();

		$this->stored_versions = [ 'network' => get_site_option( 'code_snippets_version' ) ];
		delete_site_option( 'code_snippets_version' );

		switch_to_blog( self::$subsite_id );
		$suppressed = $wpdb->suppress_errors();
		( new Upgrader( PLUGIN_VERSION, $db ) )->run();
		$columns = $this->columns( $db->ms_table );
		$wpdb->suppress_errors( $suppressed );
		restore_current_blog();

		$this->assertContains( 'updated_by', $columns, 'Network table created' );
		$this->assertSame( PLUGIN_VERSION, get_site_option( 'code_snippets_version' ) );
		$this->assertFalse( get_site_transient( Upgrader::TABLE_UPGRADE_WAIT ), 'No wait before the next request' );
	}

	/**
	 * A network table that exists but lacks a column is left for a request on the main site to upgrade.
	 *
	 * @return void
	 */
	public function test_existing_network_table_is_not_changed_from_a_subsite(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network table only exists on multisite installs.' );
		}

		$table = $this->register_network_table();
		$this->assertTrue( DB::create_table( $table ) );
		$wpdb->query( "ALTER TABLE `$table` DROP COLUMN updated_by" );

		switch_to_blog( self::$subsite_id );
		$upgraded = DB::create_table( $table );
		restore_current_blog();

		$this->assertFalse( $upgraded );
		$this->assertNotContains( 'updated_by', $this->columns( $table ) );
	}

	/**
	 * A network table removed since its existence was last checked is created again from a subsite.
	 *
	 * @return void
	 */
	public function test_network_table_removed_since_last_check_is_created_from_a_subsite(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network table only exists on multisite installs.' );
		}

		$table = $this->register_network_table();
		$this->assertTrue( DB::create_table( $table ) );
		$wpdb->query( "DROP TABLE `$table`" );

		switch_to_blog( self::$subsite_id );
		$created = DB::create_table( $table );
		restore_current_blog();

		$this->assertTrue( $created );
		$this->assertContains( 'updated_by', $this->columns( $table ) );
	}

	/**
	 * Creating the network table from a subsite undoes only its own change to the main-site rule for network tables.
	 *
	 * @return void
	 */
	public function test_creating_from_a_subsite_restores_the_global_table_rule(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network table only exists on multisite installs.' );
		}

		$table = $this->register_network_table();
		$other = static fn( $should_upgrade ) => $should_upgrade;
		add_filter( 'wp_should_upgrade_global_tables', $other );

		switch_to_blog( self::$subsite_id );
		$created        = DB::create_table( $table );
		$should_upgrade = wp_should_upgrade_global_tables();
		restore_current_blog();

		$this->assertTrue( $created );
		$this->assertFalse( $should_upgrade, 'Network tables left to the main site again' );
		$this->assertSame( 10, has_filter( 'wp_should_upgrade_global_tables', $other ), 'Other callback kept' );
	}

	/**
	 * A failure part way through creating the network table from a subsite still restores the main-site rule.
	 *
	 * @return void
	 */
	public function test_interrupted_creation_restores_the_global_table_rule(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network table only exists on multisite installs.' );
		}

		$table     = $this->register_network_table();
		$interrupt = static function ( string $query ) use ( $table ): string {
			if ( false !== strpos( $query, "CREATE TABLE $table" ) ) {
				throw new RuntimeException( 'Interrupted' );
			}

			return $query;
		};

		add_filter( 'query', $interrupt );
		switch_to_blog( self::$subsite_id );

		try {
			DB::create_table( $table );
			$interrupted = false;
		} catch ( RuntimeException $exception ) {
			$interrupted = true;
		}

		$should_upgrade = wp_should_upgrade_global_tables();
		restore_current_blog();
		remove_filter( 'query', $interrupt );

		$this->assertTrue( $interrupted, 'Creation interrupted' );
		$this->assertFalse( $should_upgrade, 'Network tables left to the main site again' );
	}

	/**
	 * A network table created from a subsite is known to exist for the rest of the request.
	 *
	 * @return void
	 */
	public function test_network_table_created_from_a_subsite_is_known_to_exist(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network table only exists on multisite installs.' );
		}

		$table = $this->register_network_table();

		switch_to_blog( self::$subsite_id );
		$this->assertTrue( DB::create_table( $table ) );
		restore_current_blog();

		$this->assertTrue( DB::table_exists( $table ) );
	}

	/**
	 * Creating a table reports failure when a column could not be added, even when a later query succeeded.
	 *
	 * @return void
	 */
	public function test_create_table_reports_a_missing_column(): void {
		$table = code_snippets()->db->table;
		$this->shadow_table_without_authorship();

		$block_one_column = static function ( string $query ): string {
			return preg_match( '/^\s*ALTER TABLE.*ADD COLUMN `?created_by/i', $query ) ? 'ALTER TABLE `cs_missing_table` ADD COLUMN x INT' : $query;
		};

		add_filter( 'query', $block_one_column );
		$suppressed = $GLOBALS['wpdb']->suppress_errors();
		$result     = DB::create_table( $table );
		$GLOBALS['wpdb']->suppress_errors( $suppressed );

		$this->assertNotContains( 'created_by', $this->columns() );
		$this->assertContains( 'updated_by', $this->columns() );
		$this->assertFalse( $result );
	}
}
