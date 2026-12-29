<?php
/**
 * A refunded or cancelled order is removed from switched-off WooCommerce
 * notifications too (issue #142).
 *
 * They keep their stored orders and show them again once switched on. Each
 * notification loses only its own row, by its own order statuses.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Extensions\ExtensionFactory;

class Test_WooCommerce_Disabled_Order_Cleanup extends WP_UnitTestCase {

	const KEY = '7001-31';

	/**
	 * A switched-off notification with one stored order.
	 */
	private function disabled_notification( $source, $order_status = null, $key = self::KEY ) {
		$data = array( 'themes' => 'conversions_theme-one' );
		if ( null !== $order_status ) {
			$data['order_status'] = $order_status;
		}
		$nx_id = Database::get_instance()->insert_post(
			Database::$table_posts,
			array(
				'type'    => 'conversions',
				'source'  => $source,
				'theme'   => 'theme-one',
				'enabled' => 0,
				'title'   => 'Switched off',
				'data'    => $data,
			)
		);
		$this->assertNotEmpty( $nx_id );
		Entries::get_instance()->insert_entry(
			array(
				'nx_id'     => $nx_id,
				'source'    => $source,
				'entry_key' => $key,
				'data'      => array( 'title' => 'Hoodie', 'status' => 'wc-processing', 'timestamp' => time() ),
			)
		);
		$this->assertSame( 1, $this->rows( $nx_id ) );
		return (int) $nx_id;
	}

	private function rows( $nx_id ) {
		return count( Entries::get_instance()->get_entries( array( 'nx_id' => $nx_id ) ) );
	}

	/**
	 * Order 7001 with one item, 31.
	 */
	private function change_status( $source, $from, $to ) {
		$item  = new class() {
			public function get_id() {
				return 31;
			}
			public function get_product_id() {
				return 10;
			}
		};
		$order = new class( $item ) {
			private $item;
			public function __construct( $item ) {
				$this->item = $item;
			}
			public function get_items() {
				return array( 31 => $this->item );
			}
		};
		ExtensionFactory::get_instance()->get( $source )->status_transition( 7001, $from, $to, $order );
	}

	/**
	 * @dataProvider lost_statuses
	 */
	public function test_an_order_that_is_no_longer_shown_is_removed( $to ) {
		$nx_id = $this->disabled_notification( 'woocommerce' );
		$other = $this->disabled_notification( 'woocommerce', null, '7002-32' );

		$this->change_status( 'woocommerce', 'processing', $to );

		$this->assertSame( 0, $this->rows( $nx_id ) );
		$this->assertSame( 1, $this->rows( $other ), 'Another order stays.' );
	}

	public function lost_statuses() {
		return array( array( 'refunded' ), array( 'cancelled' ), array( 'failed' ) );
	}

	public function test_an_order_that_is_still_shown_stays() {
		$nx_id = $this->disabled_notification( 'woocommerce' );

		$this->change_status( 'woocommerce', 'processing', 'completed' );

		$this->assertSame( 1, $this->rows( $nx_id ) );
	}

	public function test_each_notification_uses_its_own_order_statuses() {
		$default  = $this->disabled_notification( 'woocommerce' );
		$refunded = $this->disabled_notification( 'woocommerce', array( 'wc-processing', 'wc-refunded' ) );

		$this->change_status( 'woocommerce', 'processing', 'refunded' );

		$this->assertSame( 0, $this->rows( $default ) );
		$this->assertSame( 1, $this->rows( $refunded ) );
	}

	public function test_each_source_removes_only_its_own_rows() {
		$woo   = $this->disabled_notification( 'woocommerce' );
		$sales = $this->disabled_notification( 'woocommerce_sales' );

		$this->change_status( 'woocommerce_sales', 'processing', 'refunded' );

		$this->assertSame( 1, $this->rows( $woo ) );
		$this->assertSame( 0, $this->rows( $sales ) );
	}
}
