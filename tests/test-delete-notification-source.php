<?php
/**
 * Extension::delete_notification() (issue #142).
 *
 * An entry_key is only unique within one source, so a delete by key is limited
 * to the calling extension's own source. A delete by nx_id alone still clears
 * every row of that notification, whatever source wrote it, because
 * saved_post() clears a notification through its new source after a source
 * change.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Extensions\WooCommerce\WooReviews;
use NotificationX\Extensions\WordPress\WPComments;

class Test_Delete_Notification_Source extends WP_UnitTestCase {

	/**
	 * Inserts one entry row.
	 */
	protected function add_row( $nx_id, $source, $entry_key ) {
		Entries::get_instance()->insert_entry(
			array(
				'nx_id'     => $nx_id,
				'source'    => $source,
				'entry_key' => $entry_key,
				'data'      => array(
					'name'      => 'Ann',
					'title'     => 'Hello',
					'timestamp' => time(),
				),
			)
		);
	}

	/**
	 * The sources of the rows left for an entry_key, sorted, as "source:nx_id".
	 */
	protected function rows_for_key( $entry_key ) {
		$rows = array();
		foreach ( Entries::get_instance()->get_entries( array( 'entry_key' => $entry_key ) ) as $row ) {
			$rows[] = $row['source'] . ':' . $row['nx_id'];
		}
		sort( $rows );
		return $rows;
	}

	/**
	 * The sources of the rows left for a notification, sorted.
	 */
	protected function sources_for_nx_id( $nx_id ) {
		$sources = array();
		foreach ( Entries::get_instance()->get_entries( array( 'nx_id' => $nx_id ) ) as $row ) {
			$sources[] = $row['source'];
		}
		sort( $sources );
		return $sources;
	}

	public function test_delete_by_key_keeps_other_sources_rows() {
		$this->add_row( 901, 'wp_comments', '9142' );
		$this->add_row( 902, 'woo_reviews', '9142' );

		WPComments::get_instance()->delete_notification( '9142' );

		$this->assertSame( array( 'woo_reviews:902' ), $this->rows_for_key( '9142' ) );
	}

	public function test_delete_by_key_follows_the_calling_class() {
		$this->add_row( 901, 'wp_comments', '9143' );
		$this->add_row( 902, 'woo_reviews', '9143' );

		WooReviews::get_instance()->delete_notification( '9143' );

		$this->assertSame( array( 'wp_comments:901' ), $this->rows_for_key( '9143' ) );
	}

	public function test_delete_by_key_and_nx_id_keeps_other_sources_and_notifications() {
		$this->add_row( 911, 'wp_comments', '9144' );
		$this->add_row( 911, 'woo_reviews', '9144' );
		$this->add_row( 912, 'wp_comments', '9144' );

		WPComments::get_instance()->delete_notification( '9144', 911 );

		$this->assertSame( array( 'woo_reviews:911', 'wp_comments:912' ), $this->rows_for_key( '9144' ) );
	}

	public function test_unapproved_comment_removes_only_the_callers_row() {
		$comment_id = self::factory()->comment->create( array( 'comment_approved' => 1 ) );
		$key        = (string) $comment_id;
		$this->add_row( 921, 'wp_comments', $key );
		$this->add_row( 922, 'woo_reviews', $key );

		WPComments::get_instance()->transition_comment_status( 'unapproved', 'approved', get_comment( $comment_id ) );

		$this->assertSame( array( 'woo_reviews:922' ), $this->rows_for_key( $key ) );
	}

	public function test_delete_by_nx_id_clears_every_source_of_that_notification() {
		$this->add_row( 931, 'wp_comments', '9145' );
		$this->add_row( 931, 'woo_reviews', '9146' );
		$this->add_row( 932, 'wp_comments', '9147' );

		WPComments::get_instance()->delete_notification( null, 931 );

		$this->assertSame( array(), $this->sources_for_nx_id( 931 ) );
		$this->assertSame( array( 'wp_comments' ), $this->sources_for_nx_id( 932 ) );
	}

	public function test_delete_without_arguments_deletes_nothing() {
		$this->add_row( 941, 'wp_comments', '9148' );

		$this->assertFalse( WPComments::get_instance()->delete_notification() );
		$this->assertSame( array( 'wp_comments' ), $this->sources_for_nx_id( 941 ) );
	}
}
