<?php
/**
 * "Verified by NotificationX" credit off by default (#242, G-11): the Verified
 * Card switch defaults to off, and a notification saved without the key reads
 * as off; an explicit "on" is kept.
 *
 * @package Notificationx
 */

use NotificationX\NotificationX;

class Test_Vc_Credit_Default extends WP_UnitTestCase {

	public function test_a_notification_without_the_key_reads_as_off() {
		$post = NotificationX::get_instance()->normalize_post( array( 'source' => 'woocommerce', 'type' => 'conversions' ) );

		$this->assertArrayHasKey( 'vc_show_credit', $post );
		$this->assertFalse( $post['vc_show_credit'] );
	}

	public function test_the_builder_preview_fills_the_default_too() {
		$preview = \NotificationX\FrontEnd\Preview::get_instance()->preview_settings( array( 'source' => 'woocommerce', 'type' => 'conversions' ) );
		$this->assertArrayHasKey( 'vc_show_credit', $preview );
		$this->assertFalse( $preview['vc_show_credit'] );

		$preview = \NotificationX\FrontEnd\Preview::get_instance()->preview_settings( array( 'source' => 'woocommerce', 'type' => 'conversions', 'vc_show_credit' => null ) );
		$this->assertFalse( $preview['vc_show_credit'] );

		$preview = \NotificationX\FrontEnd\Preview::get_instance()->preview_settings( array( 'source' => 'woocommerce', 'type' => 'conversions', 'vc_show_credit' => true ) );
		$this->assertTrue( $preview['vc_show_credit'] );
	}

	public function test_an_explicit_on_is_kept() {
		$post = NotificationX::get_instance()->normalize_post( array( 'source' => 'woocommerce', 'vc_show_credit' => true ) );

		$this->assertTrue( $post['vc_show_credit'] );
	}
}
