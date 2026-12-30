<?php
/**
 * Only reviews count toward the stored review list (issue #144).
 *
 * A reply to a review is an ordinary comment: it is not stored, so it must not
 * make room for itself by removing the oldest stored review.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Admin\Settings;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Extensions\ExtensionFactory;

class Test_Review_List_Ignores_Comments extends WP_UnitTestCase {

	private $settings;
	private $product;

	public function set_up() {
		parent::set_up();
		if ( ! post_type_exists( 'product' ) ) {
			register_post_type( 'product', array( 'public' => true ) );
		}
		$this->settings = Settings::get_instance()->get( 'settings' );
		$settings       = is_array( $this->settings ) ? $this->settings : array();

		$settings['cache_limit'] = 2;
		Settings::get_instance()->set( 'settings', $settings );
		$this->product = self::factory()->post->create( array( 'post_type' => 'product' ) );
	}

	public function tear_down() {
		Settings::get_instance()->set( 'settings', $this->settings );
		PostType::get_instance()->enabled_source = null;
		parent::tear_down();
	}

	private function notification( $source, $type ) {
		$nx_id = Database::get_instance()->insert_post(
			Database::$table_posts,
			array(
				'type'    => $type,
				'source'  => $source,
				'theme'   => $source . '_reviewed',
				'enabled' => 1,
				'title'   => 'Reviews',
				'data'    => array( 'themes' => $source . '_reviewed' ),
			)
		);
		PostType::get_instance()->enabled_source = null;
		return (int) $nx_id;
	}

	private function comment( $type, $minutes_ago ) {
		$time = time() - $minutes_ago * MINUTE_IN_SECONDS;
		$id   = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->product,
				'comment_type'     => $type,
				'comment_approved' => 1,
				'comment_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ) ),
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
			)
		);
		add_comment_meta( $id, 'rating', '5' );
		return $id;
	}

	private function keys( $nx_id ) {
		$keys = array_map( 'intval', wp_list_pluck( Entries::get_instance()->get_entries( array( 'nx_id' => $nx_id ) ), 'entry_key' ) );
		sort( $keys );
		return $keys;
	}

	public function sources() {
		return array( array( 'woo_reviews', 'reviews' ), array( 'woocommerce_sales_reviews', 'woocommerce_sales' ) );
	}

	/**
	 * @dataProvider sources
	 */
	public function test_a_reply_keeps_a_full_review_list( $source, $type ) {
		$extension = ExtensionFactory::get_instance()->get( $source );
		$nx_id     = $this->notification( $source, $type );
		$first     = $this->comment( 'review', 30 );
		$second    = $this->comment( 'review', 20 );
		$extension->post_comment( $first, 1 );
		$extension->post_comment( $second, 1 );
		$this->assertSame( array( $first, $second ), $this->keys( $nx_id ) );

		$extension->post_comment( $this->comment( 'comment', 10 ), 1 );
		$this->assertSame( array( $first, $second ), $this->keys( $nx_id ), 'A reply changes nothing.' );

		$third = $this->comment( 'review', 5 );
		$extension->post_comment( $third, 1 );
		$this->assertSame( array( $second, $third ), $this->keys( $nx_id ), 'A review replaces the oldest one.' );
	}

	/**
	 * @dataProvider sources
	 */
	public function test_replies_do_not_use_up_the_number_of_reviews( $source ) {
		$first  = $this->comment( 'review', 30 );
		$second = $this->comment( 'review', 20 );
		$this->comment( 'comment', 10 );
		$this->comment( 'comment', 5 );

		$reviews = ExtensionFactory::get_instance()->get( $source )->get_comments( array( 'display_last' => 2, 'display_from' => 30 ) );

		$this->assertSame( array( $second, $first ), array_keys( (array) $reviews ) );
	}
}
