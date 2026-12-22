<?php

namespace Code_Snippets\Core;

use Code_Snippets\Client\Welcome_Client;
use Code_Snippets\Model\Snippet;
use WP_User;
use function Code_Snippets\clean_snippets_cache;
use function Code_Snippets\flush_versioned_cache_groups;
use function Code_Snippets\code_snippets;
use function Code_Snippets\get_snippets;
use function Code_Snippets\save_snippet;
use function Code_Snippets\snippet_code_has_php;
use function Code_Snippets\snippet_code_has_shortcode;
use function Code_Snippets\Utils\get_self_option;
use function Code_Snippets\Utils\update_self_option;
use const Code_Snippets\SNIPPET_SETTING_OPTIONS;

/**
 * Manages upgrade tasks such as deleting and updating options
 */
class Upgrader {

	/**
	 * Transient set while a failed table upgrade waits to be tried again.
	 */
	public const TABLE_UPGRADE_WAIT = 'code_snippets_table_upgrade_wait';

	/**
	 * Seconds to wait before trying a failed table upgrade again, so a table that cannot be changed is not retried on
	 * every request.
	 */
	private const TABLE_UPGRADE_RETRY_DELAY = 300;


	/**
	 * Option recording the plugin version that last wrote to the cache.
	 */
	private const CACHE_VERSION_OPTION = 'code_snippets_cache_version';

	/**
	 * Instance of database class
	 *
	 * @var DB
	 */
	private DB $db;

	/**
	 * The current plugin version number
	 *
	 * @var string
	 */
	private string $current_version;

	/**
	 * Option recording that the per-snippet settings were set up for the snippets that already existed.
	 */
	public const SETTINGS_MIGRATED_OPTION = 'code_snippets_snippet_settings_migrated';

	/**
	 * Option holding what that set-up changed, for the notice shown to snippet managers afterwards.
	 */
	public const SETTINGS_NOTICE_OPTION = 'code_snippets_snippet_settings_notice';

	/**
	 * Class constructor
	 *
	 * @param string $version Current plugin version.
	 * @param DB     $db      Instance of database class.
	 */
	public function __construct( string $version, DB $db ) {
		$this->db = $db;
		$this->current_version = $version;

		add_action( 'plugins_loaded', [ $this, 'run' ], 0 );
	}

	/**
	 * Run the upgrade functions
	 */
	public function run() {
		$this->handle_version_change();

		// Always run multisite upgrades, even if not on the main site, as sub-sites depend on the network snippet table.
		if ( is_multisite() ) {
			$this->do_multisite_upgrades();
			$this->migrate_snippet_settings( true );
		}

		$this->do_site_upgrades();
		$this->migrate_snippet_settings( false );
	}

	/**
	 * Choose the per-snippet settings of the snippets that existed before those settings did, once.
	 *
	 * Content snippets keep working as their code needs: PHP runs where the code contains PHP, and shortcodes are
	 * processed where it contains shortcodes. No snippet has its source shown publicly until a snippet manager allows it.
	 *
	 * @param bool $network Whether to set up the network-wide snippets.
	 *
	 * @return void
	 */
	private function migrate_snippet_settings( bool $network ): void {
		if ( get_self_option( $network, self::SETTINGS_MIGRATED_OPTION ) ) {
			return;
		}

		$lists = [];

		foreach ( SNIPPET_SETTING_OPTIONS as $setting => $option ) {
			$stored = get_self_option( $network, $option, [] );
			$lists[ $setting ] = is_array( $stored ) ? $stored : [];
		}

		$changes = [
			'snippets'           => 0,
			'run_php'            => [],
			'process_shortcodes' => [],
			'unchanged'          => [],
		];

		foreach ( get_snippets( [], $network ) as $snippet ) {
			++$changes['snippets'];

			if ( 'content' !== $snippet->scope ) {
				continue;
			}

			$settings = [
				'public_source'      => false,
				'run_php'            => snippet_code_has_php( $snippet->code ),
				'process_shortcodes' => snippet_code_has_shortcode( $snippet->code ),
			];

			foreach ( $settings as $setting => $value ) {
				if ( $value ) {
					$lists[ $setting ][ $snippet->id ] = true;
				} else {
					unset( $lists[ $setting ][ $snippet->id ] );
				}
			}

			foreach ( [ 'run_php', 'process_shortcodes' ] as $setting ) {
				if ( $settings[ $setting ] ) {
					$changes[ $setting ][] = $snippet->id;
				}
			}

			if ( ! $settings['run_php'] && ! $settings['process_shortcodes'] ) {
				$changes['unchanged'][] = $snippet->id;
			}
		}

		foreach ( SNIPPET_SETTING_OPTIONS as $setting => $option ) {
			update_self_option( $network, $option, $lists[ $setting ] );
		}

		if ( $changes['snippets'] ) {
			update_self_option( $network, self::SETTINGS_NOTICE_OPTION, $changes );
		}

		clean_snippets_cache( code_snippets()->db->get_table_name( $network ) );

		// Set last, so a run that stops part-way is repeated in full on the next request.
		update_self_option( $network, self::SETTINGS_MIGRATED_OPTION, true );
	}

	/**
	 * Discard cached data belonging to a different version of the plugin.
	 *
	 * The do_site_upgrades() method only acts when the version has gone up, so
	 * it never fires on a rollback. Cached data has to be dealt with in both
	 * directions, so it is tracked separately here.
	 *
	 * A dedicated option is used rather than the one that method maintains,
	 * because that option is left untouched on a downgrade, which would leave
	 * this flushing on every request for as long as the older version ran.
	 *
	 * @return void
	 */
	private function handle_version_change(): void {
		$previous_version = (string) get_option( self::CACHE_VERSION_OPTION, '' );

		if ( $previous_version === $this->current_version ) {
			return;
		}

		// Recorded before flushing so that a cache backend which cannot flush
		// groups does not leave this repeating on every request.
		update_option( self::CACHE_VERSION_OPTION, $this->current_version, false );

		flush_versioned_cache_groups( $previous_version );
	}

	/**
	 * Perform upgrades for the current site
	 */
	private function do_site_upgrades() {
		$table_name = $this->db->table;
		$prev_version = get_option( 'code_snippets_version' );

		// Do nothing if the plugin has not just been updated or installed.
		if ( ! version_compare( $prev_version, $this->current_version, '<' ) ) {
			return;
		}

		// The version is recorded only once the table is up to date, so a failed upgrade is tried again a little later.
		if ( get_transient( self::TABLE_UPGRADE_WAIT ) ) {
			return;
		}

		if ( ! $this->db->create_table( $table_name ) ) {
			set_transient( self::TABLE_UPGRADE_WAIT, true, self::TABLE_UPGRADE_RETRY_DELAY );
			return;
		}

		// Update the plugin version stored in the database.
		$updated = update_option( 'code_snippets_version', $this->current_version );

		if ( ! $updated ) {
			return; // Bail if the data was not successfully saved to prevent this process from repeating.
		}

		// Remove outdated user meta.
		if ( version_compare( $prev_version, '2.14.1', '<' ) ) {
			global $wpdb;

			$prefix = $wpdb->get_blog_prefix();
			$menu_slug = code_snippets()->get_menu_slug();
			$option_name = "{$prefix}managetoplevel_page_{$menu_slug}columnshidden";

			// Loop through each user ID and remove all matching user meta.
			foreach ( get_users( array( 'fields' => 'ID' ) ) as $user_id ) {
				delete_metadata( 'user', $user_id, $option_name, '', true );
			}
		}

		// Update the scope column of the database.
		if ( version_compare( $prev_version, '2.10.0', '<' ) ) {
			$this->migrate_scope_data( $table_name );
		}

		// Custom capabilities were removed after version 2.9.5.
		if ( version_compare( $prev_version, '2.9.5', '<=' ) ) {
			$role = get_role( apply_filters( 'code_snippets_role', 'administrator' ) );

			if ( $role ) {
				$role->remove_cap( apply_filters( 'code_snippets_cap', 'manage_snippets' ) );
			}
		}

		// The version switcher caches its catalogue under a key belonging to the
		// source that produced it. A site whose source changed across this upgrade
		// would otherwise keep serving the previous source's list until it expired.
		if ( version_compare( $prev_version, '4.0.0', '<' ) ) {
			delete_transient( 'code_snippets_available_versions' );
		}

		if ( false === $prev_version ) {
			add_action( 'init', [ $this, 'create_sample_content' ] );
		}

		clean_snippets_cache( $table_name );
		Welcome_Client::clear_cache();
	}

	/**
	 * Create example snippets.
	 *
	 * As this uses translation functions, this should not be called earlier than 'init'.
	 *
	 * @return void
	 */
	public function create_sample_content() {
		if ( apply_filters( 'code_snippets/create_sample_content', true ) ) {
			$sample_snippets = $this->get_sample_content();
			foreach ( $sample_snippets as $sample_snippet ) {
				save_snippet( $sample_snippet );
			}
		}
	}

	/**
	 * Perform multisite-only upgrades
	 */
	private function do_multisite_upgrades() {
		$table_name = $this->db->ms_table;
		$prev_version = get_site_option( 'code_snippets_version' );

		// Do nothing if the plugin has not been updated or installed.
		if ( ! version_compare( $prev_version, $this->current_version, '<' ) ) {
			return;
		}

		// The version is recorded only once the table is up to date, so a failed upgrade is tried again a little later.
		if ( get_site_transient( self::TABLE_UPGRADE_WAIT ) ) {
			return;
		}

		if ( ! $this->db->create_table( $table_name ) ) {
			set_site_transient( self::TABLE_UPGRADE_WAIT, true, self::TABLE_UPGRADE_RETRY_DELAY );
			return;
		}

		// Update the plugin version stored in the database.
		update_site_option( 'code_snippets_version', $this->current_version );

		// Update the scope column of the database.
		if ( version_compare( $prev_version, '2.10.0', '<' ) ) {
			$this->migrate_scope_data( $table_name );
		}

		// Custom capabilities were removed after version 2.9.5.
		if ( version_compare( $prev_version, '2.9.5', '<=' ) ) {
			$network_cap = apply_filters( 'code_snippets_network_cap', 'manage_network_snippets' );

			foreach ( get_super_admins() as $admin ) {
				$user = new WP_User( 0, $admin );
				$user->remove_cap( $network_cap );
			}
		}

		clean_snippets_cache( $table_name );
	}

	/**
	 * Migrate data from the old integer method of storing scopes to the new string method
	 *
	 * @param string $table_name Name of database table.
	 */
	private function migrate_scope_data( string $table_name ) {
		global $wpdb;

		$scopes = array(
			0 => 'global',
			1 => 'admin',
			2 => 'front-end',
		);

		foreach ( $scopes as $scope_number => $scope_name ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching, will flush at end of process.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table, named from $wpdb->prefix; any values are prepared.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE $table_name SET scope = %s WHERE scope = %d",
					$scope_name,
					$scope_number
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
	}

	/**
	 * Build a collection of sample snippets for new users to try out.
	 *
	 * @return Snippet[] List of Snippet objects.
	 */
	private function get_sample_content(): array {
		$tag = "\n\n" . esc_html__( 'This is a sample snippet. Feel free to use it, edit it, or remove it.', 'code-snippets' );

		$snippets_data = array(
			array(
				'name' => esc_html__( 'Make upload filenames lowercase', 'code-snippets' ),
				'code' => "add_filter( 'sanitize_file_name', 'mb_strtolower' );",
				'desc' => esc_html__( 'Makes sure that image and file uploads have lowercase filenames.', 'code-snippets' ) . $tag,
				'tags' => array( 'sample', 'media' ),
			),
			array(
				'name'  => esc_html__( 'Disable admin bar', 'code-snippets' ),
				'code'  => "add_action( 'wp', function () {\n\tif ( ! current_user_can( 'manage_options' ) ) {\n\t\tshow_admin_bar( false );\n\t}\n} );",
				'desc'  => esc_html__( 'Turns off the WordPress admin bar for everyone except administrators.', 'code-snippets' ) . $tag,
				'tags'  => array( 'sample', 'admin-bar' ),
				'scope' => 'front-end',
			),
			array(
				'name' => esc_html__( 'Allow smilies', 'code-snippets' ),
				'code' => "add_filter( 'widget_text', 'convert_smilies' );\nadd_filter( 'the_title', 'convert_smilies' );\nadd_filter( 'wp_title', 'convert_smilies' );\nadd_filter( 'get_bloginfo', 'convert_smilies' );",
				'desc' => esc_html__( 'Allows smiley conversion in obscure places.', 'code-snippets' ) . $tag,
				'tags' => array( 'sample' ),
			),
			array(
				'name'  => esc_html__( 'Current year', 'code-snippets' ),
				'code'    => "<?php echo date( 'Y' ); ?>",
				'desc'    => esc_html__( 'Shortcode for inserting the current year into a post or page..', 'code-snippets' ) . $tag,
				'tags'    => array( 'sample', 'dates' ),
				'scope'   => 'content',
				'run_php' => true,
			),
		);

		return array_map(
			function ( $snippet_data ) {
				return new Snippet( $snippet_data );
			},
			$snippets_data
		);
	}
}
