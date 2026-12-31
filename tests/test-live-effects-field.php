<?php
/**
 * The Live Effects toggle sits in Customize > Animation, not in Design, with
 * the same key, default and rules, so saved notifications keep their choice.
 *
 * @package Notificationx
 */

use NotificationX\Extensions\GlobalFields;

/**
 * Live Effects field test case.
 */
class Test_Live_Effects_Field extends WP_UnitTestCase {

	/**
	 * Paths of every field with this name.
	 *
	 * @param mixed  $node Builder tabs or a part of them.
	 * @param string $name Field name.
	 * @param string $path Path of $node.
	 * @return array
	 */
	private function paths( $node, $name, $path = '' ) {
		$found = array();
		foreach ( is_array( $node ) ? $node : array() as $key => $child ) {
			if ( is_array( $child ) ) {
				if ( isset( $child['name'], $child['type'] ) && $name === $child['name'] ) {
					$found[] = "$path/$key";
				}
				$found = array_merge( $found, $this->paths( $child, $name, "$path/$key" ) );
			}
		}
		return $found;
	}

	public function test_live_effects_is_only_in_customize_animation() {
		$tabs = json_decode( wp_json_encode( GlobalFields::get_instance()->tabs()['tabs'] ), true );
		$this->assertSame( array( '/customize_tab/fields/animation/fields/live_effects' ), $this->paths( $tabs, 'live_effects' ) );

		$fields = $tabs['customize_tab']['fields']['animation']['fields'];
		$field  = $fields['live_effects'];
		$this->assertSame( 'toggle', $field['type'] );
		$this->assertFalse( $field['default'] );
		$this->assertTrue( $field['is_pro'] );
		$this->assertGreaterThan( $fields['progressive_reveal']['priority'], $field['priority'], 'After Progressive reveal.' );

		// Shown only where it does something.
		$rules = wp_json_encode( $field['rules'] );
		foreach ( array( 'woocommerce_cart_peek', 'page_analytics_pa-theme-one', 'tag_realtime_siteview', 'conversions_conv-theme-seven', 'youtube_channel-2', 'is_mobile_responsive' ) as $needle ) {
			$this->assertStringContainsString( $needle, $rules );
		}
		$this->assertStringNotContainsString( 'conversions_theme-one"', $rules );
	}
}
