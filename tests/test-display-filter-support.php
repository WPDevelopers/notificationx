<?php
/**
 * The marker for the `nx_frontend_should_display` JS filter
 * (core/displayFilter.ts): add-ons check FrontEnd::SUPPORTS_DISPLAY_FILTER on
 * the server and `supports.display_filter` in the browser before relying on
 * it, because older free never calls the filter.
 *
 * @package Notificationx
 */

use NotificationX\FrontEnd\FrontEnd;

/**
 * @group frontend
 */
class Test_Display_Filter_Support extends WP_UnitTestCase {

	public function test_the_constant_is_defined() {
		$this->assertTrue( defined( FrontEnd::class . '::SUPPORTS_DISPLAY_FILTER' ) );
		$this->assertSame( 1, FrontEnd::SUPPORTS_DISPLAY_FILTER );
	}

	public function test_the_browser_gets_the_flag() {
		$data = FrontEnd::get_instance()->get_localize_data( array( 'total' => 1 ) );
		$this->assertSame( array( 'display_filter' => true ), $data['supports'] );
	}

	public function test_a_cross_domain_config_gets_the_flag_too() {
		$data = FrontEnd::get_instance()->get_localize_data( array( 'total' => 1, 'cross' => true ) );
		$this->assertTrue( $data['supports']['display_filter'] );
	}

	public function test_the_flag_reaches_the_printed_config() {
		$json = wp_json_encode( FrontEnd::get_instance()->get_localize_data( array() ) );
		$this->assertStringContainsString( '"supports":{"display_filter":true}', $json );
	}
}
