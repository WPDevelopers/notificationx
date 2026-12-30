<?php
/**
 * A review that is trashed, deleted or unapproved while the WooCommerce module
 * is off is removed from the stored reviews (issue #142).
 *
 * The stored reviews are shown again once the module is switched on.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Admin\Settings;
use NotificationX\Extensions\WooCommerce\WooCommerceSalesReviews;
use NotificationX\Extensions\WooCommerce\WooReviews;

class Test_Review_Removed_While_Module_Off extends WP_UnitTestCase {

	private $settings;

	public function set_up() {
		parent::set_up();
		$this->settings = Settings::get_instance()->get( 'settings' );
		$settings       = is_array( $this->settings ) ? $this->settings : array();

		$settings['modules']['modules_woocommerce'] = false;
		Settings::get_instance()->set( 'settings', $settings );

		// Only the objects built here, as in a request with the module off.
		foreach ( array( 'comment_post', 'trash_comment', 'deleted_comment', 'transition_comment_status' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}

	public function tear_down() {
		Settings::get_instance()->set( 'settings', $this->settings );
		parent::tear_down();
	}

	private function store( $source, $comment_id ) {
		Entries::get_instance()->insert_entry(
			array(
				'nx_id'     => 951,
				'source'    => $source,
				'entry_key' => (string) $comment_id,
				'data'      => array( 'title' => 'Mug', 'timestamp' => time() ),
			)
		);
	}

	private function keys() {
		$keys = array_map( 'intval', wp_list_pluck( Entries::get_instance()->get_entries( array( 'nx_id' => 951 ) ), 'entry_key' ) );
		sort( $keys );
		return $keys;
	}

	public function removals() {
		$out = array();
		foreach ( array( WooReviews::class => 'woo_reviews', WooCommerceSalesReviews::class => 'woocommerce_sales_reviews' ) as $class => $source ) {
			foreach ( array( 'trash', 'delete', 'hold' ) as $how ) {
				$out[ "$source $how" ] = array( $class, $source, $how );
			}
		}
		return $out;
	}

	/**
	 * @dataProvider removals
	 */
	public function test_a_removed_review_does_not_stay_stored( $class, $source, $how ) {
		new $class();
		$gone = self::factory()->comment->create( array( 'comment_approved' => 1, 'comment_type' => 'review' ) );
		$kept = self::factory()->comment->create( array( 'comment_approved' => 1, 'comment_type' => 'review' ) );
		$this->store( $source, $gone );
		$this->store( $source, $kept );

		if ( 'trash' === $how ) {
			wp_trash_comment( $gone );
		} elseif ( 'delete' === $how ) {
			wp_delete_comment( $gone, true );
		} else {
			wp_set_comment_status( $gone, 'hold' );
		}

		$this->assertSame( array( $kept ), $this->keys() );
	}

	public function test_no_review_is_collected_while_the_module_is_off() {
		new WooReviews();

		$this->assertFalse( has_action( 'comment_post' ) );
	}
}
