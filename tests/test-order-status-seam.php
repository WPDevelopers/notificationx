<?php
/**
 * Order Status moved to Pro (#242, G-5.2).
 *
 * Free counts only its default order statuses. The locked "Order Status"
 * field (WooCommerce, SureCart, FluentCart) is NotificationX Pro's: free asks
 * Pro for the chosen statuses through the `nx_tracked_order_statuses` filter.
 * Without Pro a saved value is kept but not used.
 *
 * @package NotificationX
 */

use NotificationX\Extensions\WooCommerce\WooCommerce;

class Test_Order_Status_Seam extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'nx_tracked_order_statuses' );
		parent::tear_down();
	}

	/** What NotificationX Pro does on the filter. */
	public function pro_stand_in( $statuses, $settings, $field ) {
		return ! empty( $settings[ $field ] ) && is_array( $settings[ $field ] ) ? $settings[ $field ] : $statuses;
	}

	protected function entry( $key, $status ) {
		return array( 'data' => array( $key => $status ) );
	}

	public function test_woocommerce_counts_its_default_statuses_without_pro() {
		$woo      = WooCommerce::get_instance();
		$settings = array( 'source' => 'woocommerce', 'order_status' => array( 'wc-on-hold' ) );

		$this->assertTrue( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-completed' ), $settings ) );
		$this->assertTrue( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-processing' ), $settings ) );
		$this->assertFalse( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-on-hold' ), $settings ), 'The saved Pro-only value is not used without Pro.' );
	}

	public function test_woocommerce_follows_the_statuses_pro_returns() {
		add_filter( 'nx_tracked_order_statuses', array( $this, 'pro_stand_in' ), 10, 3 );
		$woo      = WooCommerce::get_instance();
		$settings = array( 'source' => 'woocommerce', 'order_status' => array( 'wc-on-hold' ) );

		$this->assertTrue( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-on-hold' ), $settings ) );
		$this->assertFalse( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-completed' ), $settings ) );
	}

	public function test_the_filter_gets_the_default_settings_and_field() {
		$seen = array();
		add_filter(
			'nx_tracked_order_statuses',
			function ( $statuses, $settings, $field ) use ( &$seen ) {
				$seen[] = array( $statuses, $settings['source'] ?? null, $field );
				return $statuses;
			},
			10,
			3
		);
		WooCommerce::get_instance()->check_order_status( true, $this->entry( 'status', 'wc-completed' ), array( 'source' => 'woocommerce' ) );

		$this->assertSame( array( array( WooCommerce::DEFAULT_ORDER_STATUSES, 'woocommerce', 'order_status' ) ), $seen );
	}

	public function test_a_filter_returning_no_list_keeps_the_default() {
		add_filter( 'nx_tracked_order_statuses', '__return_false' );
		$woo = WooCommerce::get_instance();

		$this->assertTrue( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-processing' ), array() ) );
	}

	public function test_an_empty_list_from_the_filter_keeps_the_default() {
		add_filter( 'nx_tracked_order_statuses', '__return_empty_array' );
		$woo = WooCommerce::get_instance();

		$this->assertTrue( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-completed' ), array() ) );
		$this->assertFalse( (bool) $woo->check_order_status( true, $this->entry( 'status', 'wc-cancelled' ), array() ), 'Not every status.' );
	}

	/**
	 * The WooCommerce order query asks for free's default statuses without
	 * Pro and for Pro's answer with it (wc_get_orders() stand-in).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_order_query_uses_the_tracked_statuses() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			eval( 'function wc_get_orders( $args ) { $GLOBALS["nxqa242_wc_get_orders"][] = $args; return array(); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- WooCommerce stand-in.
		}
		$GLOBALS['nxqa242_wc_get_orders'] = array();
		$woo  = WooCommerce::get_instance();
		$data = array( 'source' => 'woocommerce', 'order_status' => array( 'wc-on-hold' ), 'display_from' => 2, 'display_last' => 5 );

		$woo->get_orders( $data );
		add_filter( 'nx_tracked_order_statuses', array( $this, 'pro_stand_in' ), 10, 3 );
		$woo->get_orders( $data );

		$this->assertSame( WooCommerce::DEFAULT_ORDER_STATUSES, $GLOBALS['nxqa242_wc_get_orders'][0]['status'], 'Free alone.' );
		$this->assertSame( array( 'wc-on-hold' ), $GLOBALS['nxqa242_wc_get_orders'][1]['status'], 'With Pro.' );
	}

	public function test_surecart_counts_its_default_statuses_without_pro() {
		$surecart = \NotificationX\Extensions\SureCart\SureCart::get_instance();
		$settings = array( 'source' => 'surecart', 'surecart_order_status' => array( 'paid' ) );

		$this->assertTrue( (bool) $surecart->check_order_status( true, $this->entry( 'status', 'processing' ), $settings ) );
		$this->assertTrue( (bool) $surecart->check_order_status( true, $this->entry( 'fulfillment_status', 'fulfilled' ), $settings ), 'Fulfilled is in the field default, which free alone applied before.' );
		$this->assertFalse( (bool) $surecart->check_order_status( true, $this->entry( 'status', 'paid' ), $settings ), 'The saved Pro-only value is not used without Pro.' );

		add_filter( 'nx_tracked_order_statuses', array( $this, 'pro_stand_in' ), 10, 3 );
		$this->assertTrue( (bool) $surecart->check_order_status( true, $this->entry( 'status', 'paid' ), $settings ) );
		$this->assertFalse( (bool) $surecart->check_order_status( true, $this->entry( 'status', 'processing' ), $settings ) );
	}

	public function test_fluentcart_counts_its_default_statuses_without_pro() {
		$fluentcart = \NotificationX\Extensions\FluentCart\FluentCart::get_instance();
		$settings   = array( 'source' => 'fluentcart', 'fluentcart_order_status' => array( 'paid' ) );

		$this->assertTrue( (bool) $fluentcart->nx_can_entry( true, $this->entry( 'status', 'completed' ), $settings ) );
		$this->assertTrue( (bool) $fluentcart->nx_can_entry( true, $this->entry( 'status', 'on-hold' ), $settings ) );
		$this->assertFalse( (bool) $fluentcart->nx_can_entry( true, $this->entry( 'payment_status', 'paid' ), $settings ), 'The saved Pro-only value is not used without Pro.' );

		add_filter( 'nx_tracked_order_statuses', array( $this, 'pro_stand_in' ), 10, 3 );
		$this->assertTrue( (bool) $fluentcart->nx_can_entry( true, $this->entry( 'payment_status', 'paid' ), $settings ) );
		$this->assertFalse( (bool) $fluentcart->nx_can_entry( true, $this->entry( 'status', 'completed' ), $settings ) );
	}

	/**
	 * Free alone applied the field defaults (NotificationX::normalize_post()
	 * fills them on read), so free's defaults are the field defaults.
	 */
	public function test_free_defaults_equal_the_field_defaults() {
		$fields = \NotificationX\NotificationX::get_instance()->get_field_names();
		$this->assertSame( WooCommerce::DEFAULT_ORDER_STATUSES, $fields['order_status']['default'] );
		$this->assertSame( \NotificationX\Extensions\SureCart\SureCart::DEFAULT_ORDER_STATUSES, $fields['surecart_order_status']['default'] );
		$this->assertSame( \NotificationX\Extensions\FluentCart\FluentCart::DEFAULT_ORDER_STATUSES, $fields['fluentcart_order_status']['default'] );
	}

	public function test_surecart_and_fluentcart_no_longer_read_the_saved_statuses() {
		foreach ( array( 'SureCart/SureCart.php' => 'surecart_order_status', 'FluentCart/FluentCart.php' => 'fluentcart_order_status' ) as $file => $key ) {
			$code = file_get_contents( dirname( __DIR__ ) . '/includes/Extensions/' . $file );
			$this->assertSame( 0, preg_match( "/\\[\\s*'" . $key . "'\\s*\\]/", $code ), $file );
		}
	}

	/**
	 * Field definitions by name, from the builder tabs.
	 *
	 * @return array[]
	 */
	protected function fields_by_name() {
		$tabs  = json_decode( wp_json_encode( \NotificationX\Extensions\GlobalFields::get_instance()->tabs()['tabs'] ), true );
		$found = array();
		$walk  = function ( $node ) use ( &$walk, &$found ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( isset( $node['name'], $node['type'] ) && is_string( $node['name'] ) && 'section' !== $node['type'] ) {
				$found[ $node['name'] ] = $node;
			}
			foreach ( $node as $child ) {
				$walk( $child );
			}
		};
		$walk( $tabs );
		return $found;
	}

	public function test_free_alone_shows_the_fields_locked() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		$fields = $this->fields_by_name();
		foreach ( array( 'order_status', 'surecart_order_status', 'fluentcart_order_status' ) as $name ) {
			$this->assertArrayHasKey( $name, $fields, $name . ' is still offered (locked).' );
			$this->assertTrue( ! empty( $fields[ $name ]['is_pro'] ), $name . ' is locked' );
		}
	}

	public function test_free_alone_help_says_a_saved_choice_is_not_used() {
		$fields   = $this->fields_by_name();
		$defaults = array(
			'order_status'            => 'Processing & Completed',
			'surecart_order_status'   => 'Processing & Fulfilled',
			'fluentcart_order_status' => 'On Hold, Completed & Processing',
		);
		foreach ( $defaults as $name => $statuses ) {
			$help = $fields[ $name ]['help'];
			$this->assertStringStartsWith( 'Order Status needs NotificationX Pro, so a saved choice is not used until Pro is active.', $help, $name );
			$this->assertStringEndsWith( 'By default it will show ' . $statuses . ' status.', $help, $name );
		}
	}

	public function test_help_names_the_default_statuses_free_counts() {
		$labels = array(
			'wc-completed'  => 'Completed',
			'wc-processing' => 'Processing',
			'processing'    => 'Processing',
			'fulfilled'     => 'Fulfilled',
			'on-hold'       => 'On Hold',
			'completed'     => 'Completed',
		);
		$fields = $this->fields_by_name();
		foreach ( array(
			'order_status'            => \NotificationX\Extensions\WooCommerce\WooCommerce::DEFAULT_ORDER_STATUSES,
			'surecart_order_status'   => \NotificationX\Extensions\SureCart\SureCart::DEFAULT_ORDER_STATUSES,
			'fluentcart_order_status' => \NotificationX\Extensions\FluentCart\FluentCart::DEFAULT_ORDER_STATUSES,
		) as $name => $statuses ) {
			foreach ( $statuses as $status ) {
				$this->assertStringContainsString( $labels[ $status ], $fields[ $name ]['help'], $name . ' names ' . $status );
			}
		}
	}

	/**
	 * With a Pro that applies Order Status the help has no "needs Pro" note.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_help_has_no_note() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'order_status' === $feature ? true : $supported;
			},
			10,
			2
		);
		$fields = $this->fields_by_name();
		foreach ( array( 'order_status', 'surecart_order_status', 'fluentcart_order_status' ) as $name ) {
			$this->assertStringStartsWith( 'By default it will show', $fields[ $name ]['help'], $name );
		}
	}

	/**
	 * A Pro that does not answer `order_status` (an older Pro) gets no Order
	 * Status fields; a Pro that answers gets them.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_fields_follow_its_answer() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		$names = array( 'order_status', 'surecart_order_status', 'fluentcart_order_status' );

		$fields = $this->fields_by_name();
		foreach ( $names as $name ) {
			$this->assertArrayNotHasKey( $name, $fields, 'Older Pro: ' . $name . ' hidden.' );
		}
		$this->assertArrayHasKey( 'combine_multiorder', $fields, 'Only the Order Status fields are hidden.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'order_status' === $feature ? true : $supported;
			},
			10,
			2
		);
		$fields = $this->fields_by_name();
		foreach ( $names as $name ) {
			$this->assertArrayHasKey( $name, $fields, 'Pro that applies it: ' . $name . ' shown.' );
		}
	}

	/**
	 * The order query and the status-change clean-up need WooCommerce; check
	 * that no reader of the saved value is left in free's WooCommerce source.
	 */
	public function test_free_woocommerce_no_longer_reads_the_saved_statuses() {
		$code = file_get_contents( dirname( __DIR__ ) . '/includes/Extensions/WooCommerce/WooCommerce.php' );

		$this->assertSame( 0, preg_match( "/\\[\\s*'order_status'\\s*\\]/", $code ) );
		$this->assertSame( 3, substr_count( $code, "tracked_order_statuses( self::DEFAULT_ORDER_STATUSES" ) );
	}
}
