<?php
/**
 * An anonymous product review shows no account name, email or avatar of its author.
 *
 * @package NotificationX
 */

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
}
