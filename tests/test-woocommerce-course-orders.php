<?php
/**
 * Orders for products sold as Tutor LMS courses are hidden from WooCommerce
 * notifications by default while Tutor LMS is active (its source shows them
 * as enrolments), and shown when a notification opts in through
 * `nx_woocommerce_show_course_orders`. With Tutor LMS inactive nothing is
 * held back.
 *
 * WooCommerce and Tutor LMS are not loaded in this suite. A test double of
 * the WooCommerce source, built without its constructor, stands in for the
 * order item and status lookups, and a mocked Tutor LMS helper answers
 * `product_belongs_with_course()`. No global WooCommerce or Tutor LMS
 * function is defined.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\Extensions\WooCommerce\WooCommerce;

class Test_WooCommerce_Course_Orders extends WP_UnitTestCase {

	const FILTER = 'nx_woocommerce_show_course_orders';

	/** @var int Product with the "For Tutor" flag (`_tutor_product` meta) only, no course: not a course. */
	private $flagged;

	/** @var int Product linked to a course only (its flag was removed). */
	private $linked;

	/** @var int Product with both signals. */
	private $both;

	/** @var int A plain product. */
	private $plain;

	/** @var object Mocked Tutor LMS helper. */
	private $tutor;

	public function set_up() {
		parent::set_up();
		$this->flagged = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->linked  = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->both    = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->plain   = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $this->flagged, '_tutor_product', 'yes' );
		update_post_meta( $this->both, '_tutor_product', 'yes' );

		$this->tutor = new class() {
			/** @var array<int, int> Product ID => course ID. */
			public $courses = array();
			/** @var int[] Product IDs asked about. */
			public $asked = array();
			public function product_belongs_with_course( $product_id ) {
				$this->asked[] = $product_id;
				if ( ! isset( $this->courses[ $product_id ] ) ) {
					return null;
				}
				return (object) array(
					'post_id'    => $this->courses[ $product_id ],
					'meta_key'   => '_tutor_course_product_id',
					'meta_value' => (string) $product_id,
				);
			}
		};
		$this->tutor->courses = array(
			$this->linked => 501,
			$this->both   => 502,
		);
	}

	/**
	 * A WooCommerce source with Tutor LMS answered by $tutor (null: Tutor LMS
	 * inactive), order statuses and order items answered without WooCommerce.
	 */
	private function woo( $tutor = null, $source = 'woocommerce' ) {
		// The empty constructor registers no hooks.
		$woo = new class() extends WooCommerce {
			public $tutor;
			/** @var int[] Product IDs whose item gives no entry (deleted product). */
			public $deleted = array();
			public function __construct() {}
			protected function tutor_helper() {
				return $this->tutor;
			}
			protected function order_statuses() {
				return array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed' );
			}
			public function ordered_product( $item_id, $item, $order_id ) {
				if ( in_array( $item->get_product_id(), $this->deleted, true ) ) {
					return false;
				}
				return array(
					'status'     => 'wc-' . $order_id->status,
					'order_id'   => $order_id->get_id(),
					'product_id' => $item->get_product_id(),
					'title'      => 'Product ' . $item->get_product_id(),
					'timestamp'  => time(),
				);
			}
			public function entries_of( $orders ) {
				return $this->order_entries( $orders );
			}
		};
		$woo->id    = $source;
		$woo->tutor = $tutor;
		return $woo;
	}

	/** An order with one item per product ID; item IDs are 1, 2, 3 ... */
	private function order( $order_id, array $product_ids, $status = 'completed' ) {
		$items = array();
		foreach ( array_values( $product_ids ) as $i => $product_id ) {
			$items[] = new class( $i + 1, $product_id ) {
				private $id;
				private $product_id;
				public function __construct( $id, $product_id ) {
					$this->id         = $id;
					$this->product_id = $product_id;
				}
				public function get_id() {
					return $this->id;
				}
				public function get_product_id() {
					return $this->product_id;
				}
			};
		}
		return new class( $order_id, $items, $status ) {
			public $status;
			private $id;
			private $items;
			public function __construct( $id, $items, $status ) {
				$this->id     = $id;
				$this->items  = $items;
				$this->status = $status;
			}
			public function get_id() {
				return $this->id;
			}
			public function get_items() {
				return $this->items;
			}
		};
	}

	/** An order entry as ordered_product() builds it. */
	private function entry( $product_id, $status = 'wc-completed' ) {
		return array(
			'nx_id'     => 7,
			'source'    => 'woocommerce',
			'entry_key' => '50-1',
			'data'      => array(
				'status'     => $status,
				'order_id'   => 50,
				'product_id' => $product_id,
				'title'      => 'Product',
			),
		);
	}

	private function kept( $woo, $entry, $settings = array( 'nx_id' => 7 ) ) {
		return $woo->check_order_status( true, $entry, $settings );
	}

	/** An enabled WooCommerce notification. */
	private function notification( $title ) {
		$saved = PostType::get_instance()->save_post(
			array(
				'type'    => 'conversions',
				'source'  => 'woocommerce',
				'themes'  => 'theme-one',
				'enabled' => true,
				'title'   => $title,
			)
		);
		$this->assertNotEmpty( $saved['nx_id'] );
		return (int) $saved['nx_id'];
	}

	/** Entry keys stored for a notification and source, sorted. */
	private function stored( $nx_id, $source = 'woocommerce' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table name.
		$keys = $wpdb->get_col( $wpdb->prepare( 'SELECT entry_key FROM ' . Database::$table_entries . ' WHERE nx_id = %d AND source = %s', $nx_id, $source ) );
		sort( $keys );
		return $keys;
	}

	/** The way every save path checks an entry, wired to this double. */
	private function wire( $woo ) {
		add_filter( 'nx_can_entry_' . $woo->id, array( $woo, 'check_order_status' ), 10, 3 );
	}

	// ----- Default: course items are hidden ---------------------------------

	/**
	 * @dataProvider course_products
	 */
	public function test_course_items_are_hidden_by_default( $product ) {
		$woo = $this->woo( $this->tutor );
		$this->assertTrue( $woo->is_course_product( $this->$product ) );
		$this->assertFalse( $this->kept( $woo, $this->entry( $this->$product ) ) );
	}

	public function course_products() {
		return array(
			'linked course only' => array( 'linked' ),
			'both signals'       => array( 'both' ),
		);
	}

	/**
	 * The "For Tutor" box with no course linked is not a course: Tutor LMS
	 * enrols nobody, so the order is kept like any other, and the filter is
	 * not asked.
	 */
	public function test_a_flag_without_a_course_is_kept() {
		$woo   = $this->woo( $this->tutor );
		$asked = 0;
		add_filter(
			self::FILTER,
			function ( $show ) use ( &$asked ) {
				$asked++;
				return $show;
			}
		);
		$this->assertFalse( $woo->is_course_product( $this->flagged ) );
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->flagged ) ) );
		$this->assertSame( 0, $asked );
		$this->assertSame( array( $this->flagged ), array_values( array_unique( $this->tutor->asked ) ), 'Only the course link is looked up.' );
	}

	public function test_plain_items_are_kept() {
		$woo = $this->woo( $this->tutor );
		$this->assertFalse( $woo->is_course_product( $this->plain ) );
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->plain ) ) );
	}

	/**
	 * Every WooCommerce order source runs the same check: none of them
	 * replaces it. (Tutor LMS is not loaded in this suite, so the real
	 * sources are checked by class here and by behaviour with the double.)
	 *
	 * @dataProvider order_sources
	 */
	public function test_every_woocommerce_order_source_shares_the_check( $source ) {
		$real = ExtensionFactory::get_instance()->get( $source );
		if ( ! $real instanceof WooCommerce ) {
			$this->markTestSkipped( "$source is not registered in this build." );
		}
		foreach ( array( 'check_order_status', 'is_course_product', 'tutor_helper', 'show_course_order' ) as $method ) {
			$this->assertSame( WooCommerce::class, ( new ReflectionMethod( $real, $method ) )->getDeclaringClass()->getName(), "$source $method" );
		}

		$woo = $this->woo( $this->tutor, $source );
		$this->assertFalse( $this->kept( $woo, $this->entry( $this->linked ) ), $source );
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->flagged ) ), $source );
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->plain ) ), $source );
	}

	public function order_sources() {
		return array(
			'woocommerce'              => array( 'woocommerce' ),
			'woocommerce_sales'        => array( 'woocommerce_sales' ),
			'woo_inline'               => array( 'woo_inline' ),
			'woocommerce_sales_inline' => array( 'woocommerce_sales_inline' ),
		);
	}

	/** Cart Peek's cart entries are not orders (no order_id) and are never held back. */
	public function test_entries_without_an_order_are_not_held_back() {
		$woo   = $this->woo( $this->tutor );
		$entry = $this->entry( $this->both );
		unset( $entry['data']['order_id'] );
		$this->assertTrue( $this->kept( $woo, $entry ) );
	}

	/** An entry already refused by an earlier check costs no course lookup. */
	public function test_a_refused_entry_is_not_looked_up() {
		$woo = $this->woo( $this->tutor );
		$this->assertFalse( $woo->check_order_status( false, $this->entry( $this->plain ), array() ) );
		$this->assertFalse( $this->kept( $woo, $this->entry( $this->plain, 'wc-refunded' ) ) );
		$this->assertSame( array(), $this->tutor->asked );
	}

	public function test_order_status_check_is_unchanged() {
		$woo = $this->woo( $this->tutor );
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->plain, 'wc-processing' ) ) );
		$this->assertFalse( $this->kept( $woo, $this->entry( $this->plain, 'wc-on-hold' ) ) );
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->plain, 'wc-on-hold' ), array( 'order_status' => array( 'wc-on-hold' ) ) ) );
		$this->assertFalse( $this->kept( $woo, $this->entry( $this->plain, 'wc-completed' ), array( 'order_status' => array( 'wc-on-hold' ) ) ) );
	}

	// ----- The filter shows them ---------------------------------------------

	public function test_the_filter_shows_course_items() {
		$woo = $this->woo( $this->tutor );
		add_filter( self::FILTER, '__return_true' );
		foreach ( array( $this->linked, $this->both ) as $product ) {
			$this->assertTrue( $this->kept( $woo, $this->entry( $product ) ) );
		}
	}

	public function test_the_filter_gets_the_notification_product_and_source() {
		$woo  = $this->woo( $this->tutor, 'woocommerce_sales' );
		$seen = array();
		add_filter(
			self::FILTER,
			function ( $show, $settings, $product_id, $source ) use ( &$seen ) {
				$seen[] = array( $show, $settings['nx_id'], $product_id, $source );
				return $show;
			},
			10,
			4
		);
		$this->kept( $woo, $this->entry( $this->linked ), array( 'nx_id' => 9 ) );
		$this->kept( $woo, $this->entry( $this->plain ), array( 'nx_id' => 9 ) );

		$this->assertSame( array( array( false, 9, $this->linked, 'woocommerce_sales' ) ), $seen, 'Asked once, for the course item only.' );
	}

	public function test_the_filter_can_choose_per_notification() {
		$woo = $this->woo( $this->tutor );
		add_filter(
			self::FILTER,
			function ( $show, $settings ) {
				return ( isset( $settings['nx_id'] ) && 7 === (int) $settings['nx_id'] ) ? true : $show;
			},
			10,
			2
		);
		$this->assertTrue( $this->kept( $woo, $this->entry( $this->both ), array( 'nx_id' => 7 ) ) );
		$this->assertFalse( $this->kept( $woo, $this->entry( $this->both ), array( 'nx_id' => 8 ) ) );
	}

	// ----- Tutor LMS active vs inactive ---------------------------------------

	/**
	 * A linked course counts only while Tutor LMS is active; the "For Tutor"
	 * box alone never does. With Tutor LMS inactive nothing is a course, so
	 * nothing is held back.
	 *
	 * @dataProvider tutor_states
	 */
	public function test_course_check_with_tutor_active_or_inactive( $active, $product, $is_course ) {
		$woo = $this->woo( $active ? $this->tutor : null );
		$this->assertSame( $is_course, $woo->is_course_product( $this->$product ) );
		$this->assertSame( ! $is_course, $this->kept( $woo, $this->entry( $this->$product ) ) );
	}

	public function tutor_states() {
		return array(
			'active, flag only'    => array( true, 'flagged', false ),
			'active, link only'    => array( true, 'linked', true ),
			'active, both'         => array( true, 'both', true ),
			'active, plain'        => array( true, 'plain', false ),
			'inactive, flag only'  => array( false, 'flagged', false ),
			'inactive, link only'  => array( false, 'linked', false ),
			'inactive, both'       => array( false, 'both', false ),
			'inactive, plain'      => array( false, 'plain', false ),
		);
	}

	/** With Tutor LMS inactive, the filter is not even asked. */
	public function test_tutor_inactive_never_asks_the_filter() {
		$woo   = $this->woo( null );
		$asked = 0;
		add_filter(
			self::FILTER,
			function ( $show ) use ( &$asked ) {
				$asked++;
				return $show;
			}
		);
		foreach ( array( $this->flagged, $this->linked, $this->both ) as $product ) {
			$this->assertTrue( $this->kept( $woo, $this->entry( $product ) ) );
		}
		$this->assertSame( 0, $asked );
	}

	/** The real source in this suite, where Tutor LMS is not loaded: nothing is a course. */
	public function test_tutor_inactive_on_the_real_source() {
		if ( function_exists( 'tutor_utils' ) ) {
			$this->markTestSkipped( 'Tutor LMS is loaded.' );
		}
		$woo = ExtensionFactory::get_instance()->get( 'woocommerce' );
		foreach ( array( $this->flagged, $this->linked, $this->both, $this->plain ) as $product ) {
			$this->assertFalse( $woo->is_course_product( $product ) );
			$this->assertTrue( $woo->check_order_status( true, $this->entry( $product ), array() ) );
		}
	}

	/** A regenerate on a site without Tutor LMS stores flagged products' orders. */
	public function test_tutor_inactive_regenerate_stores_flagged_orders() {
		$nx_id = $this->notification( 'course orders: no tutor' );
		$woo   = $this->woo( null );
		$this->wire( $woo );
		$entries = array();
		foreach ( $woo->entries_of( array( $this->order( 55, array( $this->flagged, $this->plain ) ) ) ) as $key => $data ) {
			$entries[] = array(
				'nx_id'     => $nx_id,
				'source'    => 'woocommerce',
				'entry_key' => $key,
				'data'      => $data,
			);
		}
		$woo->update_notifications( $entries );
		$this->assertSame( array( '55-1', '55-2' ), $this->stored( $nx_id ) );
	}

	/**
	 * @dataProvider not_products
	 */
	public function test_no_product_is_no_course( $product_id ) {
		$woo = $this->woo( $this->tutor );
		$this->assertFalse( $woo->is_course_product( $product_id ) );
		$this->assertSame( array(), $this->tutor->asked );
	}

	public function not_products() {
		return array(
			'zero'     => array( 0 ),
			'negative' => array( -3 ),
			'empty'    => array( '' ),
			'text'     => array( 'abc' ),
			'null'     => array( null ),
			'array'    => array( array( 5 ) ),
		);
	}

	// ----- The warning no longer appears ---------------------------------------

	/**
	 * check_order_status() read $entry['data']['status'] without a check:
	 * "Trying to access array offset on false" for every item that gave no
	 * entry (a deleted product, or a course product without its flag).
	 *
	 * @dataProvider broken_entries
	 */
	public function test_missing_or_broken_data_gives_no_warning( $entry ) {
		$woo      = $this->woo( $this->tutor );
		$warnings = array();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- the test records warnings.
		set_error_handler(
			function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			}
		);
		try {
			$kept = $woo->check_order_status( true, $entry, array() );
		} finally {
			restore_error_handler();
		}
		$this->assertSame( array(), $warnings );
		$this->assertFalse( $kept );
	}

	public function broken_entries() {
		return array(
			'data false'     => array( array( 'data' => false ) ),
			'no data'        => array( array( 'entry_key' => '1-1' ) ),
			'data text'      => array( array( 'data' => 'x' ) ),
			'no status'      => array( array( 'data' => array( 'product_id' => 5 ) ) ),
			'status is null' => array( array( 'data' => array( 'status' => null ) ) ),
		);
	}

	/** Regenerate leaves out items that give no entry, so nothing reaches the check as false. */
	public function test_an_item_without_an_entry_is_left_out() {
		$woo          = $this->woo( $this->tutor );
		$woo->deleted = array( $this->plain );
		$entries      = $woo->entries_of( array( $this->order( 60, array( $this->plain, $this->both ) ) ) );
		$this->assertSame( array( '60-2' ), array_keys( $entries ) );
	}

	// ----- A mixed order -------------------------------------------------------

	/** Course items are no longer dropped while orders are collected; the check decides. */
	public function test_mixed_order_on_regenerate() {
		$nx_id = $this->notification( 'course orders: regenerate' );
		$woo   = $this->woo( $this->tutor );
		$this->wire( $woo );
		$order = $this->order( 50, array( $this->both, $this->plain, $this->linked, $this->flagged ) );

		$collected = $woo->entries_of( array( $order ) );
		$this->assertSame( array( '50-1', '50-2', '50-3', '50-4' ), array_keys( $collected ) );

		$entries = array();
		foreach ( $collected as $key => $data ) {
			$entries[] = array(
				'nx_id'     => $nx_id,
				'source'    => 'woocommerce',
				'entry_key' => $key,
				'data'      => $data,
			);
		}
		$woo->update_notifications( $entries );
		$this->assertSame( array( '50-2', '50-4' ), $this->stored( $nx_id ), 'Only the plain item and the flag-only item are stored.' );

		add_filter( self::FILTER, '__return_true' );
		$woo->delete_notification( null, $nx_id );
		$woo->update_notifications( $entries );
		$this->assertSame( array( '50-1', '50-2', '50-3', '50-4' ), $this->stored( $nx_id ) );
	}

	/**
	 * A status change handles each item on its own: the plain item after a
	 * course item in the same order is still stored.
	 */
	public function test_mixed_order_on_status_change() {
		$nx_id = $this->notification( 'course orders: status change' );
		$woo   = $this->woo( $this->tutor );
		$this->wire( $woo );

		$woo->status_transition( 51, 'pending', 'completed', $this->order( 51, array( $this->linked, $this->plain, $this->both, $this->plain ) ) );
		$this->assertSame( array( '51-2', '51-4' ), $this->stored( $nx_id ) );
	}

	/**
	 * A new order for a product with the "For Tutor" box but no course is
	 * stored, as before: no Tutor LMS notification would show it.
	 */
	public function test_flag_only_item_on_status_change() {
		$nx_id = $this->notification( 'course orders: flag only' );
		$woo   = $this->woo( $this->tutor );
		$this->wire( $woo );

		$woo->status_transition( 52, 'pending', 'completed', $this->order( 52, array( $this->flagged, $this->linked ) ) );
		$this->assertSame( array( '52-1' ), $this->stored( $nx_id ) );
	}

	public function test_status_change_with_the_filter_stores_course_items() {
		$nx_id = $this->notification( 'course orders: status change, shown' );
		$woo   = $this->woo( $this->tutor );
		$this->wire( $woo );
		add_filter( self::FILTER, '__return_true' );

		$woo->status_transition( 52, 'pending', 'completed', $this->order( 52, array( $this->linked, $this->plain ) ) );
		$this->assertSame( array( '52-1', '52-2' ), $this->stored( $nx_id ) );
	}

	/**
	 * The Tutor LMS source stores a course order under the same entry key.
	 * A refund seen by the WooCommerce source removes the notification's own
	 * entries (a course entry may be left from when it was shown) and never
	 * the Tutor LMS entry.
	 *
	 * @dataProvider shown_or_hidden
	 */
	public function test_refund_never_removes_the_tutor_entry( $shown ) {
		$nx_id = $this->notification( 'course orders: refund' );
		$woo   = $this->woo( $this->tutor );
		$this->wire( $woo );
		if ( $shown ) {
			add_filter( self::FILTER, '__return_true' );
		}
		$data = array(
			'title'     => 'Course',
			'timestamp' => time(),
		);
		Entries::get_instance()->insert_entry( array( 'nx_id' => 900, 'source' => 'tutor', 'entry_key' => '53-1', 'data' => $data ) );
		Entries::get_instance()->insert_entry( array( 'nx_id' => $nx_id, 'source' => 'woocommerce', 'entry_key' => '53-1', 'data' => $data ) );
		Entries::get_instance()->insert_entry( array( 'nx_id' => $nx_id, 'source' => 'woocommerce', 'entry_key' => '53-2', 'data' => $data ) );
		Entries::get_instance()->insert_entry( array( 'nx_id' => 901, 'source' => 'woocommerce_sales', 'entry_key' => '53-2', 'data' => $data ) );

		$woo->status_transition( 53, 'completed', 'refunded', $this->order( 53, array( $this->linked, $this->plain ), 'refunded' ) );

		$this->assertSame( array( '53-1' ), $this->stored( 900, 'tutor' ) );
		$this->assertSame( array(), $this->stored( $nx_id ) );
		$this->assertSame( array(), $this->stored( 901, 'woocommerce_sales' ), 'A plain item is still removed by key, as before.' );
	}

	public function shown_or_hidden() {
		return array(
			'hidden (default)' => array( false ),
			'shown'            => array( true ),
		);
	}

	/** Each product is asked about once per status change, not once per notification. */
	public function test_status_change_looks_up_each_item_once() {
		$this->notification( 'course orders: lookups one' );
		$this->notification( 'course orders: lookups two' );
		$woo = $this->woo( $this->tutor );
		$this->wire( $woo );

		$woo->status_transition( 54, 'completed', 'on-hold', $this->order( 54, array( $this->plain, $this->linked ), 'on-hold' ) );
		$this->assertSame( array( $this->plain, $this->linked ), $this->tutor->asked );
	}
}
