<?php

namespace Code_Snippets\Admin\Menus\Manage;

use Code_Snippets\AdminUnitTestCase;
use function Code_Snippets\code_snippets;

/**
 * Tests for manage menu Screen Options.
 */
class Manage_Menu_Screen_Options_Test extends AdminUnitTestCase {

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		set_current_screen( 'toplevel_page_' . code_snippets()->get_menu_slug() );
		delete_user_option( $this->get_user_id(), 'snippets_table_truncate_row_values' );

		unset(
			$_POST['snippets_cloud_columns'],
			$_REQUEST['tab'],
			$_POST['wp_screen_options'],
			$_POST['screenoptionnonce'],
			$_POST['snippets_table_truncate_row_values'],
			$_REQUEST['page'],
			$_REQUEST['subpage']
		);
	}

	/**
	 * Screen columns retain existing values and add the snippet fields.
	 *
	 * @return void
	 */
	public function test_get_columns_adds_snippet_columns(): void {
		$options = new Manage_Menu_Screen_Options();

		$columns = $options->get_columns( [ 'existing' => 'Existing' ] );

		$this->assertSame( 'Existing', $columns['existing'] );
		$this->assertSame( 'Columns', $columns['_title'] );
		$this->assertSame( 'Description', $columns['desc'] );
		$this->assertSame( 'Modified', $columns['date'] );
	}

	/**
	 * The optional ID column stays hidden until a user enables it.
	 *
	 * @return void
	 */
	public function test_default_hidden_columns_include_id(): void {
		$options = new Manage_Menu_Screen_Options();
		$screen  = get_current_screen();

		$this->assertSame( [ 'id' ], $options->get_default_hidden_columns( [], $screen ) );
		$this->assertSame( [ 'type', 'id' ], $options->get_default_hidden_columns( [ 'type' ], $screen ) );
		$this->assertSame( [ 'type' ], $options->get_default_hidden_columns( [ 'type' ], \WP_Screen::get( 'dashboard' ) ) );
	}

	/**
	 * The manage screen renders a truncation toggle.
	 *
	 * @return void
	 */
	public function test_render_adds_truncation_toggle(): void {
		$options = new Manage_Menu_Screen_Options();

		$output = $options->render( '' );

		$this->assertStringContainsString( 'snippets-table-truncate-row-values', $output );
		$this->assertStringContainsString( 'Truncate long snippet names and descriptions', $output );
	}

	/**
	 * Community Cloud offers only its own optional columns.
	 *
	 * @return void
	 */
	public function test_render_skips_truncation_toggle_on_cloud_community_view(): void {
		$_REQUEST['subpage'] = 'cloud-community';
		$options = new Manage_Menu_Screen_Options();

		$output = $options->render( '' );
		foreach ( [ 'type', 'status', 'desc', 'actions' ] as $key ) {
			$this->assertStringContainsString( 'id="cloud-' . $key . '-hide"', $output );
		}
		$this->assertSame( 4, substr_count( $output, ' checked=' ) );
		$this->assertStringNotContainsString( 'snippets-table-truncate-row-values', $output );
		$this->assertTrue( $options->is_cloud_community_view() );
		$this->assertFalse( $options->is_manage_table_view() );
	}

	/**
	 * The explicit snippets subpage renders the Manage table.
	 *
	 * @return void
	 */
	public function test_explicit_snippets_subpage_is_the_manage_table_view(): void {
		$_REQUEST['subpage'] = 'snippets';
		$options = new Manage_Menu_Screen_Options();

		$this->assertTrue( $options->is_manage_table_view() );
		$this->assertFalse( $options->is_upsell_view() );
	}

	/**
	 * The AI Agent demo is detected as its own view, and keeps the upsell
	 * treatment that strips Screen Options and Help tabs from the page.
	 *
	 * @return void
	 */
	public function test_ai_agent_demo_view_detection(): void {
		$_REQUEST['subpage'] = 'ai-agent';
		$options = new Manage_Menu_Screen_Options();

		$this->assertTrue( $options->is_ai_agent_view() );
		$this->assertTrue( $options->is_upsell_view() );
		$this->assertFalse( $options->is_manage_table_view() );
		$this->assertFalse( $options->is_cloud_community_view() );
	}

	/**
	 * Other subpages are not mistaken for the AI Agent demo.
	 *
	 * @return void
	 */
	public function test_ai_agent_view_excludes_other_subpages(): void {
		$options = new Manage_Menu_Screen_Options();
		$this->assertFalse( $options->is_ai_agent_view() );

		$_REQUEST['subpage'] = 'cloud-community';
		$this->assertFalse( $options->is_ai_agent_view() );
	}

	/**
	 * An earlier `screen_settings` callback that returns null must not be fatal.
	 *
	 * A callback that forgets to return its value passes null down the chain.
	 * That used to raise a TypeError while the screen meta was rendering, which
	 * killed the page after the admin chrome but before the snippets table.
	 *
	 * @return void
	 */
	public function test_render_tolerates_a_null_value_from_an_earlier_callback(): void {
		$options = new Manage_Menu_Screen_Options();

		$output = $options->render( null );

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'snippets-table-truncate-row-values', $output );
	}

	/**
	 * The filter chain survives a callback that returns null.
	 *
	 * @return void
	 */
	public function test_screen_settings_filter_chain_survives_a_null_returning_callback(): void {
		$options = new Manage_Menu_Screen_Options();
		$options->load();

		add_filter( 'screen_settings', '__return_null', 5 );
		$output = apply_filters( 'screen_settings', '', get_current_screen() );
		remove_filter( 'screen_settings', '__return_null', 5 );

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'snippets-table-truncate-row-values', $output );
	}

	/**
	 * The truncation preference is saved from the Screen Options form.
	 *
	 * @return void
	 */
	public function test_save_truncation_preference_updates_user_option(): void {
		$_REQUEST['page'] = code_snippets()->get_menu_slug();
		$_POST['wp_screen_options'] = [
			'option' => 'snippets_per_page',
			'value'  => '20',
		];
		$_POST['screenoptionnonce'] = wp_create_nonce( 'screen-options-nonce' );
		$options = new Manage_Menu_Screen_Options();

		$options->save_table_preferences();
		$this->assertFalse( (bool) get_user_option( 'snippets_table_truncate_row_values', $this->get_user_id() ) );

		$_POST['snippets_table_truncate_row_values'] = '1';
		$options->save_table_preferences();
		$this->assertTrue( (bool) get_user_option( 'snippets_table_truncate_row_values', $this->get_user_id() ) );
	}

	/**
	 * The Community Cloud screen does not overwrite the truncation preference.
	 *
	 * @return void
	 */
	public function test_save_truncation_preference_ignores_cloud_community_view(): void {
		update_user_option( $this->get_user_id(), 'snippets_table_truncate_row_values', 1 );
		$_REQUEST['page'] = code_snippets()->get_menu_slug();
		$_REQUEST['subpage'] = 'cloud-community';
		$_POST['wp_screen_options'] = [
			'option' => 'snippets_per_page',
			'value'  => '20',
		];
		$_POST['screenoptionnonce'] = wp_create_nonce( 'screen-options-nonce' );

		( new Manage_Menu_Screen_Options() )->save_table_preferences();

		$this->assertTrue( (bool) get_user_option( 'snippets_table_truncate_row_values', $this->get_user_id() ) );
	}

	/**
	 * Only the snippets per-page option is saved by the filter.
	 *
	 * @return void
	 */
	public function test_save_per_page_option_limits_the_filter_to_snippets(): void {
		$options = new Manage_Menu_Screen_Options();

		$this->assertSame( '25', $options->save_per_page_option( false, 'snippets_per_page', '25' ) );
		$this->assertFalse( $options->save_per_page_option( false, 'other_option', '25' ) );
	}

	/**
	 * The manage screen renders a truncation toggle in Screen Options.
	 *
	 * @return void
	 */
	public function test_render_screen_settings_adds_truncation_toggle(): void {
		$options = new Manage_Menu_Screen_Options();

		$output = $options->render( '' );

		$this->assertStringContainsString( 'snippets-table-truncate-row-values', $output );
		$this->assertStringContainsString( 'Truncate long snippet names and descriptions', $output );
	}

	/**
	 * The Cloud screen saves only known columns after nonce verification.
	 *
	 * @return void
	 */
	public function test_cloud_column_preferences(): void {
		$_REQUEST['page'] = code_snippets()->get_menu_slug();
		$_REQUEST['subpage'] = 'cloud-community';
		$_POST['wp_screen_options'] = [
			'option' => 'snippets_per_page',
			'value' => '20',
		];
		$_POST['snippets_cloud_columns'] = [ 'status', 'unknown' ];
		$options = new Manage_Menu_Screen_Options();
		$options->load();
		$options->save_table_preferences();
		$this->assertFalse( get_user_option( 'snippets_cloud_hidden_columns' ) );

		$_POST['screenoptionnonce'] = wp_create_nonce( 'screen-options-nonce' );
		$options->save_table_preferences();
		$this->assertSame( [ 'type', 'desc', 'actions' ], get_user_option( 'snippets_cloud_hidden_columns' ) );
		$this->assertSame( 1, substr_count( apply_filters( 'screen_settings', '', get_current_screen() ), ' checked=' ) );

		unset( $_POST['snippets_cloud_columns'] );
		$options->save_table_preferences();
		$this->assertSame( 0, substr_count( $options->render( '' ), ' checked=' ) );
	}

	/**
	 * The Community Cloud view still registers the shared pagination Screen Option.
	 *
	 * @return void
	 */
	public function test_load_registers_per_page_screen_option_on_cloud_community_view(): void {
		$_REQUEST['subpage'] = 'cloud-community';

		$options = new Manage_Menu_Screen_Options();
		$options->load();

		$screen = get_current_screen();

		$this->assertSame( 'snippets_per_page', $screen->get_option( 'per_page', 'option' ) );
		$this->assertSame( 100, $screen->get_option( 'per_page', 'default' ) );
	}


	/**
	 * The Community Cloud view does not register snippet table columns in Screen Options.
	 *
	 * @return void
	 */
	public function test_load_skips_screen_option_columns_on_cloud_community_view(): void {
		$_REQUEST['subpage'] = 'cloud-community';

		$options = new Manage_Menu_Screen_Options();
		$options->load();

		$screen = get_current_screen();

		$this->assertFalse( has_filter( "manage_{$screen->id}_columns", array( $options, 'get_columns' ) ) );
		$this->assertSame( 10, has_filter( 'screen_settings', [ $options, 'render' ] ) );
	}
}
