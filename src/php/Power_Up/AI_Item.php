<?php

namespace Code_Snippets\Power_Up;

use Code_Snippets\AI_Bridge\AI_Bridge;

/**
 * "Connect your AI": sets up YOLO, which connects the person's own AI app to this site.
 *
 * The body is the 4.2.1 "Connect your AI" sidebar, which reads what it shows from the AI bridge's own REST routes.
 *
 * @package Code_Snippets
 */
class AI_Item extends Power_Up_Item {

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
	}

	/**
	 * Unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'ai';
	}

	/**
	 * Heading text.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Connect your AI', 'code-snippets' );
	}

	/**
	 * One line under the heading's title.
	 *
	 * @return string
	 */
	public function get_tagline(): string {
		return __( 'Connect Claude or ChatGPT', 'code-snippets' );
	}

	/**
	 * Sort order in the panel.
	 *
	 * @return int
	 */
	public function get_priority(): int {
		return 20;
	}

	/**
	 * Shown to the people the AI bridge itself is shown to.
	 *
	 * @return bool
	 */
	public function is_visible(): bool {
		return $this->bridge->is_visible();
	}

	/**
	 * How far setup has got. The state key is the AI bridge's own connection state.
	 *
	 * @return array{label: string, state: string, ready: bool}
	 */
	public function get_status(): array {
		$state = $this->bridge->get_state();

		return [
			'label' => self::get_status_label( $state ),
			'state' => $state,
			'ready' => AI_Bridge::STATE_CONNECTED === $state,
		];
	}

	/**
	 * Status text for an AI bridge connection state.
	 *
	 * @param string $state Connection state, one of the `AI_Bridge::STATE_*` constants.
	 *
	 * @return string
	 */
	public static function get_status_label( string $state ): string {
		switch ( $state ) {
			case AI_Bridge::STATE_CONNECTED:
				return __( 'Connected', 'code-snippets' );
			case AI_Bridge::STATE_NOT_INSTALLED:
				return __( 'Not installed', 'code-snippets' );
			default:
				return __( 'Installed, not connected', 'code-snippets' );
		}
	}
}
