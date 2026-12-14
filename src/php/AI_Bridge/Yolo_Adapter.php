<?php

namespace Code_Snippets\AI_Bridge;

use Throwable;

/**
 * Reads YOLO's state for the AI Bridge filters, for YOLO releases that do not
 * implement those filters themselves.
 *
 * Each callback runs before the default filter priority, so a YOLO release
 * that implements a filter replaces what is read here.
 *
 * Trust model: only local state is read, through YOLO's own classes. Nothing
 * is requested remotely, and connection keys are never read or exposed. Undo
 * goes through YOLO's own admin action, which YOLO checks for its nonce and
 * capability.
 *
 * @package Code_Snippets
 */
class Yolo_Adapter {

	/**
	 * Priority the adapter filters on, ahead of the bridge plugin's own callbacks.
	 */
	private const PRIORITY = 5;

	/**
	 * How recently a client must have called the site to count as working now, in seconds.
	 */
	private const LIVE_WINDOW = 15 * MINUTE_IN_SECONDS;

	/**
	 * YOLO's admin action that undoes the site's last change.
	 */
	private const UNDO_ACTION = 'yolop_undo';

	/**
	 * Audit rows read when looking for recent changes.
	 */
	private const AUDIT_SCAN = 300;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'code_snippets/ai_bridge/status', [ $this, 'filter_status' ], self::PRIORITY );
		add_filter( 'code_snippets/ai_bridge/agents', [ $this, 'filter_agents' ], self::PRIORITY );
		add_filter( 'code_snippets/ai_bridge/mcp_url', [ $this, 'filter_mcp_url' ], self::PRIORITY );
		add_filter( 'code_snippets/ai_bridge/activity', [ $this, 'filter_activity' ], self::PRIORITY, 2 );
		add_filter( 'code_snippets/ai_bridge/undo', [ $this, 'filter_undo' ], self::PRIORITY );
	}

	/**
	 * Whether YOLO's own classes are loaded.
	 *
	 * @return bool
	 */
	private function is_available(): bool {
		return class_exists( '\Yolop_Tokens' );
	}

	/**
	 * Report an AI client as connected once any YOLO connection has been used.
	 *
	 * @param mixed $status Connection status.
	 *
	 * @return mixed
	 */
	public function filter_status( $status ) {
		if ( ! is_array( $status ) || ! $this->is_available() ) {
			return $status;
		}

		$agents = $this->read_agents();

		if ( $agents ) {
			$status['connected'] = true;
			$status['agent_label'] = $agents[0]['label'];
		}

		return $status;
	}

	/**
	 * List the AI clients that have called this site through YOLO.
	 *
	 * @param mixed $agents Clients reported so far.
	 *
	 * @return mixed
	 */
	public function filter_agents( $agents ) {
		return is_array( $agents ) && ! $agents && $this->is_available() ? $this->read_agents() : $agents;
	}

	/**
	 * Use the MCP address YOLO builds itself, when it offers one.
	 *
	 * @param mixed $url MCP address so far.
	 *
	 * @return mixed
	 */
	public function filter_mcp_url( $url ) {
		if ( ! is_callable( [ '\Yolop_OAuth_Support', 'mcp_url' ] ) ) {
			return $url;
		}

		try {
			$built = \Yolop_OAuth_Support::mcp_url( rest_url( AI_Bridge::REST_NAMESPACE ) );
		} catch ( Throwable $error ) {
			return $url;
		}

		return is_string( $built ) && '' !== $built ? $built : $url;
	}

	/**
	 * List the most recent changes AI clients made through YOLO.
	 *
	 * Mirrors YOLO's own Activity screen: successful writes only, without the
	 * notes an agent keeps for itself, and only those made by a connection rather
	 * than by a person in wp-admin.
	 *
	 * @param mixed $activity Changes reported so far.
	 * @param int   $limit    Most changes to list.
	 *
	 * @return mixed
	 */
	public function filter_activity( $activity, int $limit = 3 ) {
		if ( ! is_array( $activity ) || $activity || ! is_callable( [ '\Yolop_Audit', 'recent' ] ) ) {
			return $activity;
		}

		$changes = [];

		try {
			foreach ( (array) \Yolop_Audit::recent( self::AUDIT_SCAN ) as $row ) {
				$row = (array) $row;
				$method = strtoupper( (string) ( $row['method'] ?? '' ) );
				$route = (string) ( $row['route'] ?? '' );

				if ( 'GET' === $method || 'ok' !== ( $row['result'] ?? '' ) || empty( $row['token_id'] ) || 0 === strpos( $route, '/log' ) ) {
					continue;
				}

				$changes[] = [
					'summary' => self::describe_change( $method, $route ),
					'area'    => self::get_area( $route ),
					'agent'   => sanitize_text_field( (string) ( ! empty( $row['agent'] ) ? $row['agent'] : ( $row['token_label'] ?? '' ) ) ),
					'time'    => self::local_to_timestamp( (string) ( $row['created_at'] ?? '' ) ),
				];

				if ( count( $changes ) >= $limit ) {
					break;
				}
			}
		} catch ( Throwable $error ) {
			return [];
		}

		return $changes;
	}

	/**
	 * Offer YOLO's own undo of the site's last change, when there is one to undo.
	 *
	 * @param mixed $undo Undo details so far.
	 *
	 * @return mixed
	 */
	public function filter_undo( $undo ) {
		if ( ! is_array( $undo ) || ! is_callable( [ '\Yolop_Snapshots', 'recent' ] ) || ! has_action( 'admin_post_' . self::UNDO_ACTION ) ) {
			return $undo;
		}

		try {
			$available = false;

			foreach ( (array) \Yolop_Snapshots::recent( 50 ) as $snapshot ) {
				if ( 0 === (int) ( ( (array) $snapshot )['undone'] ?? 1 ) ) {
					$available = true;
					break;
				}
			}
		} catch ( Throwable $error ) {
			return $undo;
		}

		$undo['available'] = $available;
		// Built with add_query_arg() rather than wp_nonce_url(), which escapes the URL for HTML output.
		$undo['url'] = $available
			? add_query_arg(
				[
					'action'   => self::UNDO_ACTION,
					'_wpnonce' => wp_create_nonce( self::UNDO_ACTION ),
				],
				admin_url( 'admin-post.php' )
			)
			: '';

		return $undo;
	}

	/**
	 * Read the AI clients that have used a YOLO connection, most recent first.
	 *
	 * @return array<int, array{label: string, last_seen: int, live: bool}>
	 */
	private function read_agents(): array {
		$seen = [];

		try {
			if ( is_callable( [ '\Yolop_Presence', 'rows' ] ) ) {
				foreach ( (array) \Yolop_Presence::rows() as $row ) {
					$row = (array) $row;
					$this->remember_agent( $seen, $row['agent'] ?? '', $row['label'] ?? '', (int) ( $row['last_seen'] ?? 0 ) );
				}
			}

			$connections = (array) \Yolop_Tokens::all();

			if ( is_callable( [ '\Yolop_OAuth', 'grants' ] ) ) {
				foreach ( (array) \Yolop_OAuth::grants() as $grant ) {
					$grant = (array) $grant;
					$grant['label'] = ! empty( $grant['client_name'] ) ? $grant['client_name'] : ( $grant['label'] ?? '' );
					$connections[] = $grant;
				}
			} elseif ( is_callable( [ '\Yolop_Tokens', 'all_oauth' ] ) ) {
				$connections = array_merge( $connections, (array) \Yolop_Tokens::all_oauth() );
			}

			foreach ( $connections as $connection ) {
				$connection = (array) $connection;
				$last_used = self::local_to_timestamp( (string) ( $connection['last_used_at'] ?? '' ) );
				$this->remember_agent( $seen, '', $connection['label'] ?? '', $last_used );
			}
		} catch ( Throwable $error ) {
			return [];
		}

		usort( $seen, static fn( array $a, array $b ): int => $b['last_seen'] <=> $a['last_seen'] );

		return array_values( $seen );
	}

	/**
	 * Add a client to the list, keeping the most recent sighting of each.
	 *
	 * @param array<string, array{label: string, last_seen: int, live: bool}> $seen       Clients found so far, keyed by label.
	 * @param mixed                                                           $agent      Name the client gave itself.
	 * @param mixed                                                           $connection Label of the connection it used.
	 * @param int                                                             $last_seen  When it last called the site, as a Unix timestamp.
	 *
	 * @return void
	 */
	private function remember_agent( array &$seen, $agent, $connection, int $last_seen ): void {
		$label = sanitize_text_field( (string) ( $agent ? $agent : $connection ) );

		if ( '' === $label || $last_seen <= 0 ) {
			return;
		}

		$key = strtolower( $label );

		if ( isset( $seen[ $key ] ) && $seen[ $key ]['last_seen'] >= $last_seen ) {
			return;
		}

		$seen[ $key ] = [
			'label'     => $label,
			'last_seen' => $last_seen,
			'live'      => time() - $last_seen <= self::LIVE_WINDOW,
		];
	}

	/**
	 * Convert a time YOLO stored in the site's timezone to a Unix timestamp.
	 *
	 * @param string $local MySQL datetime in the site's timezone.
	 *
	 * @return int Unix timestamp, or 0 when the value is empty or unreadable.
	 */
	public static function local_to_timestamp( string $local ): int {
		if ( '' === $local || 0 === strpos( $local, '0000-00-00' ) ) {
			return 0;
		}

		$timestamp = strtotime( get_gmt_from_date( $local ) . ' UTC' );

		return false === $timestamp ? 0 : $timestamp;
	}

	/**
	 * A plain-English line for a change, as YOLO words it.
	 *
	 * @param string $method HTTP method of the change.
	 * @param string $route  YOLO route that was called.
	 *
	 * @return string
	 */
	private static function describe_change( string $method, string $route ): string {
		if ( is_callable( [ '\Yolop_Support', 'journal_line' ] ) ) {
			$line = \Yolop_Support::journal_line( $method, $route );

			if ( is_string( $line ) && '' !== $line ) {
				return sanitize_text_field( $line );
			}
		}

		return sanitize_text_field( trim( $method . ' ' . $route ) );
	}

	/**
	 * Which part of the site a change touched, to colour it in the activity list.
	 *
	 * @param string $route YOLO route that was called.
	 *
	 * @return string One of 'snippets', 'code', 'settings', 'content', 'plugins' or 'other'.
	 */
	public static function get_area( string $route ): string {
		$areas = [
			'snippets' => [ '/snippets', '/code-snippets' ],
			'code'     => [ '/extensions', '/files' ],
			'settings' => [ '/settings', '/global-styles', '/options' ],
			'content'  => [ '/posts', '/media', '/menus', '/navigation', '/terms', '/templates', '/template-parts' ],
			'plugins'  => [ '/plugins', '/themes' ],
		];

		foreach ( $areas as $area => $prefixes ) {
			foreach ( $prefixes as $prefix ) {
				if ( 0 === strpos( $route, $prefix ) ) {
					return $area;
				}
			}
		}

		return 'other';
	}
}
