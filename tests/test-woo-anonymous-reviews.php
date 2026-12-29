<?php
/**
 * An anonymous product review shows no account name, email or avatar of its author.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Extensions\WooCommerce\WooCommerceSalesReviews;
use NotificationX\Extensions\WooCommerce\WooReviews;
use NotificationX\FrontEnd\FrontEnd;

class Test_Woo_Anonymous_Reviews extends WP_UnitTestCase {

	const EMAIL = 'x123@example.com';

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		$this->user_id = self::factory()->user->create(
			array(
				'user_login'   => 'x123',
				'user_email'   => self::EMAIL,
				'display_name' => 'x123',
				'first_name'   => 'Xavier',
				'last_name'    => 'Brown',
			)
		);
	}

	/**
	 * Entry data of a review saved with the given author name.
	 *
	 * @param string $author  Author name of the review.
	 * @param bool   $account Whether the review carries the account.
	 * @param string $source  Class of the source.
	 */
	private function review( $author, $account = true, $source = WooReviews::class ) {
		$id = wp_insert_comment(
			array(
				'comment_post_ID'      => self::factory()->post->create(),
				'comment_author'       => $author,
				'comment_author_email' => self::EMAIL,
				'user_id'              => $account ? $this->user_id : 0,
				'comment_content'      => 'Good product',
				'comment_type'         => 'review',
				'comment_approved'     => 1,
				'comment_meta'         => array( 'rating' => 5 ),
			)
		);
		return $source::get_instance()->add( $id );
	}

	private function assert_anonymous( $data ) {
		$this->assertSame( 'Anonymous', $data['username'] );
		$this->assertSame( 'Anonymous', $data['name'] );
		$this->assertSame( 'Anonymous', $data['first_name'] );
		$this->assertSame( '', $data['last_name'] );
		$this->assertSame( '', $data['email'] );
		$this->assertArrayNotHasKey( 'user_id', $data );
		$this->assertStringNotContainsStringIgnoringCase( 'x123', wp_json_encode( $data ) );
		$this->assertSame( 'Good product', $data['content'] );
		$this->assertSame( '5', $data['rating'] );
	}

	public function sources() {
		return array(
			'WooCommerce'       => array( WooReviews::class ),
			'WooCommerce Sales' => array( WooCommerceSalesReviews::class ),
		);
	}

	/**
	 * @dataProvider sources
	 */
	public function test_anonymous_review_with_an_account( $source ) {
		$this->assert_anonymous( $this->review( 'Anonymous', true, $source ) );
	}

	public function test_anonymous_review_without_an_account() {
		$this->assert_anonymous( $this->review( 'Anonymous', false ) );
	}

	public function test_review_without_an_author_name() {
		$this->assert_anonymous( $this->review( '' ) );
	}

	public function test_label_translated_by_the_reviews_plugin() {
		$translate = function ( $text, $original ) {
			return 'Anonymous' === $original ? 'Анонімно' : $text;
		};
		add_filter( 'gettext_customer-reviews-woocommerce', $translate, 10, 2 );
		$data = $this->review( 'Анонімно' );
		remove_filter( 'gettext_customer-reviews-woocommerce', $translate, 10 );
		$this->assert_anonymous( $data );
	}

	public function test_avatar_is_not_the_one_of_the_author() {
		$settings = array(
			'source'                  => 'woo_reviews',
			'show_default_image'      => false,
			'show_notification_image' => 'gravatar',
		);
		$image    = FrontEnd::get_instance()->get_image_url( $this->review( 'Anonymous' ), $settings );
		$this->assertSame( get_avatar_url( '', array( 'size' => '100' ) ), $image['url'] );
		$this->assertNotSame( get_avatar_url( self::EMAIL, array( 'size' => '100' ) ), $image['url'] );
	}

	public function test_named_reviews_keep_their_name() {
		$data = $this->review( 'x123' );
		$this->assertSame( 'x123', $data['username'] );
		$this->assertSame( 'Xavier B', $data['name'] );
		$this->assertSame( self::EMAIL, $data['email'] );
		$this->assertEquals( $this->user_id, $data['user_id'] );

		$data = $this->review( 'Rita Guest', false );
		$this->assertSame( 'Rita Guest', $data['username'] );
		$this->assertSame( self::EMAIL, $data['email'] );
		$this->assertArrayNotHasKey( 'user_id', $data );
	}

	/**
	 * Store an entry of a named review for the given source and return the review ID.
	 */
	private function stored_review( $source, $author = 'Xavier Brown' ) {
		$data         = $this->review( $author, true, $source );
		$data['city'] = 'Austin'; // Added to the entry when it was stored, not part of the review.
		foreach ( array( 901, 902 ) as $nx_id ) {
			Entries::get_instance()->insert_entry(
				array(
					'nx_id'     => $nx_id,
					'source'    => $source::get_instance()->id,
					'entry_key' => $data['id'],
					'data'      => $data,
				)
			);
		}
		return (int) $data['id'];
	}

	private function stored_entries( $id ) {
		return Database::get_instance()->get_posts( Database::$table_entries, '*', array( 'entry_key' => (string) $id ) );
	}

	/**
	 * Edit a review the way WordPress and the reviews plugin do, with the source listening.
	 */
	private function edit_review( $source, $id, $fields ) {
		$listener = array( $source::get_instance(), 'update_review_author' );
		add_action( 'edit_comment', $listener );
		wp_update_comment( array( 'comment_ID' => $id ) + $fields );
		remove_action( 'edit_comment', $listener );
	}

	/**
	 * @dataProvider sources
	 */
	public function test_review_changed_to_anonymous_updates_its_entries( $source ) {
		$id     = $this->stored_review( $source );
		$other  = $this->stored_review( $source );
		$before = $this->stored_entries( $id );
		$this->assertSame( 'x123', $before[0]['data']['username'] );

		$this->edit_review( $source, $id, array( 'comment_author' => 'Anonymous' ) );

		$after = $this->stored_entries( $id );
		$this->assertCount( 2, $after );
		foreach ( $after as $i => $entry ) {
			$this->assert_anonymous( $entry['data'] );
			$this->assertSame( 'Austin', $entry['data']['city'] );
			foreach ( array( 'entry_id', 'nx_id', 'source', 'created_at' ) as $column ) {
				$this->assertSame( $before[ $i ][ $column ], $entry[ $column ] );
			}
		}
		$this->assertSame( 'x123', $this->stored_entries( $other )[0]['data']['username'], 'Other reviews stay as they are.' );
	}

	public function test_review_changed_back_to_a_name_updates_its_entries() {
		$id = $this->stored_review( WooReviews::class, 'Anonymous' );
		$this->assert_anonymous( $this->stored_entries( $id )[0]['data'] );
		$this->edit_review( WooReviews::class, $id, array( 'comment_author' => 'Xavier Brown' ) );
		$this->assertSame( 'x123', $this->stored_entries( $id )[0]['data']['username'] );
		$this->assertSame( self::EMAIL, $this->stored_entries( $id )[0]['data']['email'] );
	}

	public function test_editing_a_review_without_an_entry_adds_none() {
		$id = (int) $this->review( 'Xavier Brown' )['id'];
		$this->edit_review( WooReviews::class, $id, array( 'comment_author' => 'Anonymous' ) );
		$this->assertSame( array(), $this->stored_entries( $id ) );
	}

	public function test_source_listens_to_review_edits() {
		$woo = WooReviews::get_instance();
		$woo->init();
		$this->assertSame( 10, has_action( 'edit_comment', array( $woo, 'update_review_author' ) ) );
	}
}
