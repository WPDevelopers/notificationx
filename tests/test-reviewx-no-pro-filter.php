<?php
/**
 * ReviewX "Show Purchase Of" (#242, G-5.10): free no longer attaches the
 * product filter to ReviewX entries, even with Pro active. NotificationX
 * Pro attaches it itself.
 *
 * @package Notificationx
 */

use NotificationX\Extensions\ReviewX\ReviewX;

class Test_ReviewX_No_Pro_Filter extends WP_UnitTestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_free_does_not_attach_the_product_filter_with_pro_active() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		remove_all_filters( 'nx_can_entry_reviewx' );

		ReviewX::get_instance()->admin_actions();

		$this->assertFalse( has_filter( 'nx_can_entry_reviewx' ) );
	}
}
