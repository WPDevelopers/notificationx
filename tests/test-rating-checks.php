<?php
/**
 * `POST /notificationx/v1/send-rating`: the rating must be 1 to 5, and one
 * user sends at most one feedback email per day.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Rating\RatingEmail;

class Test_Rating_Checks extends WP_UnitTestCase {

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Emails wp_mail() was asked to send.
	 *
	 * @var array
	 */
	protected $mails = array();

	/**
	 * What the pre_wp_mail filter returns (true = sent, false = failed).
	 *
	 * @var bool
	 */
	protected $mail_result = true;

	public function setUp(): void {
		parent::setUp();

		RatingEmail::get_instance();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		delete_option( 'nx_feedback_shared' );
		$this->mails       = array();
		$this->mail_result = true;
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	public function capture_mail( $return, $atts ) {
		$this->mails[] = $atts;
		return $this->mail_result;
	}

	protected function send( $params ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/send-rating' );
		$request->set_body_params( $params );
		return $this->server->dispatch( $request );
	}

	protected function login() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_user_by( 'id', $user_id )->add_cap( 'read_notificationx' );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	public function test_ratings_outside_one_to_five_are_rejected() {
		$this->login();

		foreach ( array( -1, 6, 99, 'abc', '' ) as $rating ) {
			$response = $this->send( array( 'rating' => $rating ) );
			$this->assertSame( 400, $response->get_status(), var_export( $rating, true ) );
		}
		$response = $this->send( array( 'review' => 'no rating' ) );
		$this->assertSame( 400, $response->get_status() );

		$this->assertCount( 0, $this->mails );
		$this->assertFalse( get_option( 'nx_feedback_shared' ) );
	}

	public function test_one_and_five_are_accepted() {
		$this->login();
		$this->assertSame( 200, $this->send( array( 'rating' => 1 ) )->get_status() );

		$this->login();
		$this->assertSame( 200, $this->send( array( 'rating' => 5 ) )->get_status() );

		$this->assertCount( 2, $this->mails );
	}

	public function test_a_second_email_on_the_same_day_is_refused_and_changes_nothing() {
		$this->login();
		$this->assertSame( 200, $this->send( array( 'rating' => 4 ) )->get_status() );

		delete_option( 'nx_feedback_shared' );
		$response = $this->send( array( 'rating' => 3, 'review' => 'again' ) );

		$this->assertSame( 429, $response->get_status() );
		$this->assertCount( 1, $this->mails );
		$this->assertFalse( get_option( 'nx_feedback_shared' ) );
	}

	public function test_the_limit_is_per_user() {
		$this->login();
		$this->assertSame( 200, $this->send( array( 'rating' => 4 ) )->get_status() );

		$this->login();
		$this->assertSame( 200, $this->send( array( 'rating' => 2 ) )->get_status() );

		$this->assertCount( 2, $this->mails );
	}

	public function test_the_user_can_send_again_once_the_day_has_passed() {
		$user_id = $this->login();
		$this->assertSame( 200, $this->send( array( 'rating' => 4 ) )->get_status() );

		delete_transient( RatingEmail::sent_key( $user_id ) );

		$this->assertSame( 200, $this->send( array( 'rating' => 5 ) )->get_status() );
		$this->assertCount( 2, $this->mails );
	}

	public function test_a_failed_email_does_not_start_the_wait() {
		$user_id           = $this->login();
		$this->mail_result = false;
		$this->assertSame( 500, $this->send( array( 'rating' => 4 ) )->get_status() );
		$this->assertFalse( get_transient( RatingEmail::sent_key( $user_id ) ) );

		$this->mail_result = true;
		$this->assertSame( 200, $this->send( array( 'rating' => 4 ) )->get_status() );
		$this->assertCount( 2, $this->mails );
	}

	public function test_a_request_while_the_email_is_being_sent_is_refused() {
		$this->login();
		$inner = null;
		$send  = function ( $return ) use ( &$inner ) {
			if ( null === $inner ) {
				$inner = 'pending';
				$inner = $this->send( array( 'rating' => 5 ) )->get_status();
			}
			return $return;
		};
		add_filter( 'pre_wp_mail', $send, 5 );

		$outer = $this->send( array( 'rating' => 4 ) )->get_status();
		remove_filter( 'pre_wp_mail', $send, 5 );

		$this->assertSame( 200, $outer );
		$this->assertSame( 429, $inner );
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_refused_rating_does_not_start_the_wait() {
		$this->login();
		$this->assertSame( 400, $this->send( array( 'rating' => 9 ) )->get_status() );
		$this->assertSame( 200, $this->send( array( 'rating' => 3 ) )->get_status() );
		$this->assertCount( 1, $this->mails );
	}

	public function test_the_wait_lasts_one_day() {
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'Transient timeouts are not stored as options with an object cache.' );
		}
		$user_id = $this->login();
		$this->send( array( 'rating' => 4 ) );

		$timeout = (int) get_option( '_transient_timeout_' . RatingEmail::sent_key( $user_id ) );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, $timeout, 5 );
	}
}
