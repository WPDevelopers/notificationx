<?php
/**
 * The "NotificationX render" block's blockId (#199).
 *
 * The render callback put the blockId attribute into the wrapper's class
 * without checking that it is set and without escaping it. A block without
 * one logged an "undefined array key" warning. It now renders an empty class
 * part for a missing blockId and escapes a given one; a normal blockId comes
 * out as before.
 *
 * @package NotificationX
 */

use NotificationX\Blocks\Blocks;

class Test_Block_Render_Block_Id extends WP_UnitTestCase {

	protected function render( $attributes ) {
		return Blocks::get_instance()->gutenberg_examples_dynamic_render_callback( $attributes, '' );
	}

	public function test_without_a_block_id_there_is_no_warning() {
		$html = $this->render( array() );
		$this->assertStringContainsString( '<div class=" notificationx-block-wrapper">', $html );
	}

	public function test_a_normal_block_id_is_kept() {
		$html = $this->render( array( 'blockId' => 'nx-block-1a2b3c' ) );
		$this->assertStringContainsString( '<div class="nx-block-1a2b3c notificationx-block-wrapper">', $html );
	}

	public function test_the_block_id_is_escaped_in_the_class_attribute() {
		$html = $this->render( array( 'blockId' => 'a" data-x="1' ) );
		$this->assertStringContainsString( '<div class="a&quot; data-x=&quot;1 notificationx-block-wrapper">', $html );
		$this->assertStringNotContainsString( 'data-x="1"', $html );
	}
}
