<?php
/**
 * The single gate for features moved to Pro by issue #242:
 * Admin::pro_supports( $feature ) is true only when Pro is active and answers
 * `nx_pro_supports` with true for that feature key.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Admin;

class Test_Pro_Supports extends WP_UnitTestCase {

	public function tearDown(): void {
		remove_all_filters( 'nx_pro_supports' );
		parent::tearDown();
	}

	public function test_false_without_pro_even_when_something_answers_yes() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		add_filter( 'nx_pro_supports', '__return_true' );

		$this->assertFalse( Admin::pro_supports( 'bar_schedule' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_it_follows_the_answer_for_that_key_only() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}

		$this->assertFalse( Admin::pro_supports( 'bar_schedule' ), 'A Pro that does not answer.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'bar_schedule' === $feature ? true : $supported;
			},
			10,
			2
		);

		$this->assertTrue( Admin::pro_supports( 'bar_schedule' ) );
		$this->assertFalse( Admin::pro_supports( 'product_filter' ) );
	}
}
