<?php

namespace Code_Snippets\Utils;

use Code_Snippets\UnitTestCase;
use function Code_Snippets\Settings\update_setting;

/**
 * Tests for the code editor attributes passed to CodeMirror.
 */
class Editor_Test extends UnitTestCase {

	/**
	 * The fold gutter is only offered when code folding is enabled.
	 *
	 * @return void
	 */
	public function test_fold_gutter_follows_code_folding_setting(): void {
		$this->assertContains( 'CodeMirror-foldgutter', $this->get_editor_gutters(), 'folding is on by default' );

		update_setting( 'editor', 'code_folding', false );
		$this->assertNotContains( 'CodeMirror-foldgutter', $this->get_editor_gutters(), 'no gutter when folding is off' );

		update_setting( 'editor', 'code_folding', true );
		$this->assertContains( 'CodeMirror-foldgutter', $this->get_editor_gutters(), 'gutter comes back when folding is on' );
	}

	/**
	 * Retrieve the gutters passed to CodeMirror for a PHP editor.
	 *
	 * @return array<string>
	 */
	private function get_editor_gutters(): array {
		$gutters = [];

		$capture = static function ( array $atts ) use ( &$gutters ): array {
			$gutters = $atts['gutters'];
			return $atts;
		};

		add_filter( 'code_snippets_codemirror_atts', $capture );
		enqueue_code_editor( 'php' );
		remove_filter( 'code_snippets_codemirror_atts', $capture );

		return $gutters;
	}
}
