<?php
/**
 * ReviewX detection (CT37). ReviewX 1.x and 2.3.6 and later define
 * REVIEWX_VERSION, 2.0.0 to 2.3.5 define RVX_VERSION, and only 2.0.0 to
 * 2.1.5 define rvx_wpdrill_init(). Any of them means ReviewX is loaded. The source
 * also needs WooCommerce, as before.
 *
 * Each case runs in its own process, because a constant, function or class,
 * once defined, cannot be removed.
 *
 * @package Notificationx
 */

use NotificationX\Extensions\ReviewX\ReviewX;

class Test_ReviewX_Detection extends WP_UnitTestCase {

	/**
	 * Stand-in for an active WooCommerce (the test site has none).
	 */
	protected function woocommerce_active() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			eval( 'class WooCommerce {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the WooCommerce main class.
		}
	}

	/**
	 * The builder message for the ReviewX source, if any.
	 *
	 * @return array|null
	 */
	protected function install_message() {
		$messages = ReviewX::get_instance()->source_error_message( array() );
		return isset( $messages['reviewx'] ) ? $messages['reviewx'] : null;
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_without_reviewx_the_source_is_off_and_asks_for_the_plugin() {
		$this->woocommerce_active();
		$reviewx = ReviewX::get_instance();

		$this->assertFalse( $reviewx->class_exists() );
		$this->assertFalse( $reviewx->is_active( false ) );
		$this->assertNotNull( $this->install_message() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_current_reviewx_is_detected() {
		$this->woocommerce_active();
		define( 'REVIEWX_VERSION', '3.1.0' ); // What ReviewX 3.x (and 1.x, 2.3.6+) defines.
		$reviewx = ReviewX::get_instance();

		$this->assertTrue( $reviewx->class_exists() );
		$this->assertTrue( $reviewx->is_active( false ) );
		$this->assertNull( $this->install_message() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_reviewx_2_0_to_2_3_5_is_detected() {
		$this->woocommerce_active();
		define( 'RVX_VERSION', '2.2.0' );
		$reviewx = ReviewX::get_instance();

		$this->assertTrue( $reviewx->class_exists() );
		$this->assertTrue( $reviewx->is_active( false ) );
		$this->assertNull( $this->install_message() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_old_init_function_still_counts() {
		$this->woocommerce_active();
		eval( 'function rvx_wpdrill_init() {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- stand-in for ReviewX 2.0.0-2.1.5's function.
		$reviewx = ReviewX::get_instance();

		$this->assertTrue( $reviewx->class_exists() );
		$this->assertTrue( $reviewx->is_active( false ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_is_still_required() {
		define( 'REVIEWX_VERSION', '3.1.0' );
		$reviewx = ReviewX::get_instance();

		$this->assertFalse( $reviewx->class_exists() );
		$this->assertFalse( $reviewx->is_active( false ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_enabled_source_check_still_applies() {
		$this->woocommerce_active();
		define( 'REVIEWX_VERSION', '3.1.0' );

		// No enabled ReviewX notification: active only when not asked to check that.
		$this->assertFalse( ReviewX::get_instance()->is_active() );
		$this->assertTrue( ReviewX::get_instance()->is_active( false ) );
	}
}
