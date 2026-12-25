<?php

namespace Code_Snippets\REST_API\Power_Up;

use Code_Snippets\Power_Up\Power_Up;
use Code_Snippets\Power_Up\TranslateWP_Item;
use Code_Snippets\REST_API\REST_Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST routes behind the Power up panel: its items, recording that the panel was seen, turning the toolbar button's
 * animation on or off, and installing and activating TranslateWP. The "Connect your AI" item has its own routes, under the AI bridge.
 *
 * Every route requires a logged-in user who can see the panel, and installing or activating also needs the matching
 * plugin capabilities. Requests authenticated by cookie also carry the `wp_rest` nonce, which WordPress verifies before
 * these callbacks run.
 *
 * @package Code_Snippets
 */
final class Power_Up_REST_Controller extends REST_Controller {

	/**
	 * Current API version.
	 */
	public const VERSION = 1;

	/**
	 * The base of this controller's route.
	 */
	public const BASE_ROUTE = 'power-up';

	/**
	 * Power up panel.
	 *
	 * @var Power_Up
	 */
	private Power_Up $power_up;

	/**
	 * Class constructor.
	 *
	 * @param Power_Up $power_up Power up panel.
	 */
	public function __construct( Power_Up $power_up ) {
		$this->power_up = $power_up;
		parent::__construct();
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/items',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_items' ],
				'permission_callback' => [ $this, 'permission_callback' ],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/seen',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_seen' ],
				'permission_callback' => [ $this, 'permission_callback' ],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/animation',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'set_animation' ],
				'permission_callback' => [ $this, 'permission_callback' ],
				'args'                => [
					'animated' => [
						'description' => __( 'Whether the toolbar button is animated.', 'code-snippets' ),
						'type'        => 'boolean',
						'required'    => true,
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/translatewp/install',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'install_translatewp' ],
				'permission_callback' => fn( WP_REST_Request $request ): bool => $this->permission_callback( $request ) &&
					current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ),
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/translatewp/activate',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'activate_translatewp' ],
				'permission_callback' => fn( WP_REST_Request $request ): bool => $this->permission_callback( $request ) &&
					current_user_can( 'activate_plugins' ),
			]
		);
	}

	/**
	 * Only people who see the panel use its routes.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 *
	 * @return bool
	 */
	public function permission_callback( WP_REST_Request $request ): bool {
		return $this->power_up->is_visible();
	}

	/**
	 * The panel's items, with their current status.
	 *
	 * @return WP_REST_Response
	 */
	public function get_items(): WP_REST_Response {
		return new WP_REST_Response( $this->power_up->get_screen_data() );
	}

	/**
	 * Record that the current user has opened the panel.
	 *
	 * @return WP_REST_Response
	 */
	public function mark_seen(): WP_REST_Response {
		$this->power_up->mark_seen();
		return $this->get_items();
	}

	/**
	 * Turn the toolbar button's animation on or off for the current user.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 *
	 * @return WP_REST_Response
	 */
	public function set_animation( WP_REST_Request $request ): WP_REST_Response {
		$this->power_up->set_animated( (bool) $request->get_param( 'animated' ) );
		return $this->get_items();
	}

	/**
	 * The TranslateWP item, while the panel shows it.
	 *
	 * @return TranslateWP_Item|WP_Error
	 */
	private function get_translatewp() {
		$item = $this->power_up->get_item( 'translatewp' );

		return $item instanceof TranslateWP_Item
			? $item
			: new WP_Error( 'code_snippets_power_up_no_item', __( 'TranslateWP is not offered on this site.', 'code-snippets' ), [ 'status' => 404 ] );
	}

	/**
	 * Install and activate TranslateWP.
	 *
	 * @return WP_REST_Response|WP_Error The panel's items after the install.
	 */
	public function install_translatewp() {
		$item = $this->get_translatewp();
		$result = is_wp_error( $item ) ? $item : $item->install_plugin();
		return is_wp_error( $result ) ? self::with_status( $result ) : $this->get_items();
	}

	/**
	 * Activate the installed TranslateWP plugin.
	 *
	 * @return WP_REST_Response|WP_Error The panel's items after activating.
	 */
	public function activate_translatewp() {
		$item = $this->get_translatewp();
		$result = is_wp_error( $item ) ? $item : $item->activate_plugin();
		return is_wp_error( $result ) ? self::with_status( $result ) : $this->get_items();
	}

	/**
	 * Give an error a status, so the REST server does not answer it with a 500.
	 *
	 * @param WP_Error $error Error to return.
	 *
	 * @return WP_Error
	 */
	private static function with_status( WP_Error $error ): WP_Error {
		$data = $error->get_error_data();

		if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
			$error->add_data( [ 'status' => 400 ] );
		}

		return $error;
	}
}
