<?php

namespace Code_Snippets\Tests\AI_Bridge;

use Code_Snippets\AI_Bridge\Yolo_Api;
use WP_Error;

/**
 * YOLO's PHP API with set answers, for tests.
 */
class Fake_Yolo_Api extends Yolo_Api {

	/**
	 * Whether the API counts as loaded.
	 *
	 * @var bool
	 */
	public bool $available = true;

	/**
	 * Answer of `get_connection_status()`.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	public $status = [
		'connected'   => false,
		'connections' => 0,
		'waiting'     => 0,
		'by_type'     => [],
		'latest'      => null,
	];

	/**
	 * Answer of `get_recent_activity()`.
	 *
	 * @var array<int, array<string, mixed>>|WP_Error
	 */
	public $activity = [];

	/**
	 * Answer of `get_setup_steps()`.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	public $steps = [
		'apps'   => [],
		'signin' => [
			'available' => true,
			'reason'    => '',
		],
	];

	/**
	 * Answer of `undo_change()`.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	public $undo = [];

	/**
	 * IDs passed to `undo_change()`.
	 *
	 * @var string[]
	 */
	public array $undone = [];

	/**
	 * Whether the API counts as loaded.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return $this->available;
	}

	/**
	 * Set answer.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_connection_status() {
		return $this->status;
	}

	/**
	 * Set answer.
	 *
	 * @param int $limit Most changes to list.
	 *
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function get_recent_activity( int $limit ) {
		return is_array( $this->activity ) ? array_slice( $this->activity, 0, $limit ) : $this->activity;
	}

	/**
	 * Set answer, keeping the ID asked for.
	 *
	 * @param string $op_id ID of the change.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function undo_change( string $op_id ) {
		$this->undone[] = $op_id;
		return $this->undo;
	}

	/**
	 * Set answer.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_setup_steps() {
		return $this->steps;
	}
}
