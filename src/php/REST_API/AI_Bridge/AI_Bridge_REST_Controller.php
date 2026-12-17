<?php

namespace Code_Snippets\REST_API\AI_Bridge;

use Code_Snippets\AI_Bridge\AI_Bridge;
use Code_Snippets\API\Crash_Recorder;
use Code_Snippets\REST_API\REST_Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use function Code_Snippets\code_snippets;

/**
 * REST routes behind the "Connect your AI" sidebar: its state, installing and activating YOLO, undoing a change made
 * through YOLO, and dismissing the last snippet error.
 *
 * Every route requires a logged-in user with the matching capability. Requests
 * authenticated by cookie also carry the `wp_rest` nonce, which WordPress
 * verifies before these callbacks run.
 *
 * @package Code_Snippets
 */
final class AI_Bridge_REST_Controller extends REST_Controller {

	/**
	 * Current API version.
	 */
	public const VERSION = 1;

	/**
	 * The base of this controller's route.
	 */
	public const BASE_ROUTE = 'ai-bridge';

	/**
	 * AI Bridge integration.
	 *
	 * @var AI_Bridge
	 */
	private AI_Bridge $bridge;

	/**
	 * Class constructor.
	 *
	 * @param AI_Bridge $bridge AI Bridge integration.
	 */
	public function __construct( AI_Bridge $bridge ) {
		$this->bridge = $bridge;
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
			'/' . self::BASE_ROUTE . '/status',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_status' ],
				'permission_callback' => [ $this, 'permission_callback' ],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/install',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'install_plugin' ],
				'permission_callback' => static fn(): bool => current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ),
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/activate',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'activate_plugin' ],
				'permission_callback' => static fn(): bool => current_user_can( 'activate_plugins' ),
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/undo',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'undo_change' ],
				'permission_callback' => [ $this, 'permission_callback' ],
				'args'                => [
					'opId' => [
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-f0-9]{32}$',
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . self::BASE_ROUTE . '/last-crash',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'dismiss_last_crash' ],
				'permission_callback' => [ $this, 'permission_callback' ],
			]
		);
	}

	/**
	 * The sidebar shows YOLO's connections and activity, which YOLO itself shows only to site administrators, and the
	 * last snippet error, so it also needs the Code Snippets capability.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 *
	 * @return bool
	 */
	public function permission_callback( WP_REST_Request $request ): bool {
		return current_user_can( 'manage_options' ) && code_snippets()->current_user_can();
	}

	/**
	 * Everything the sidebar shows.
	 *
	 * @return WP_REST_Response
	 */
	public function get_status(): WP_REST_Response {
		return new WP_REST_Response( $this->bridge->get_screen_data() );
	}

	/**
	 * Undo one change made through YOLO.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 *
	 * @return WP_REST_Response|WP_Error The sidebar's data after the undo, and YOLO's notes about it.
	 */
	public function undo_change( WP_REST_Request $request ) {
		$result = $this->bridge->undo_change( (string) $request->get_param( 'opId' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			[
				'notes'  => $result['notes'],
				'status' => $this->bridge->get_screen_data(),
			]
		);
	}

	/**
	 * Forget the last snippet error, so the sidebar stops offering to fix it.
	 *
	 * @return WP_REST_Response
	 */
	public function dismiss_last_crash(): WP_REST_Response {
		Crash_Recorder::clear();
		return $this->get_status();
	}

	/**
	 * Download, verify, install and activate YOLO.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function install_plugin() {
		$result = $this->bridge->install_plugin();
		return is_wp_error( $result ) ? self::with_status( $result ) : $this->get_status();
	}

	/**
	 * Activate the installed YOLO plugin.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function activate_plugin() {
		$result = $this->bridge->activate_plugin();
		return is_wp_error( $result ) ? self::with_status( $result ) : $this->get_status();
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
