<?php
/**
 * "Rate NotificationX" private feedback (#242, G-10).
 *
 * Only an explicit "Send feedback" with a written message emails
 * WPDeveloper. The email carries the rating, the message, a contact address
 * only if the user typed one, and the WordPress and NotificationX versions:
 * no admin email, user name, site name or site URL. "Hide" only stores the
 * local flag that hides the box.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Rating\RatingEmail;

class Test_Rating_Feedback extends WP_UnitTestCase {

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * @var array
	 */
	protected $mails = array();

	public function setUp(): void {
		parent::setUp();
		RatingEmail::get_instance();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
		delete_option( 'nx_feedback_shared' );
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
		delete_transient( 'nx_feedback_sent_' . get_current_user_id() );

		update_option( 'blogname', 'NXQA242 Site Name' );
		update_option( 'admin_email', 'nxqa242-admin@example.invalid' );
		$user_id = self::factory()->user->create( array(
			'role'         => 'administrator',
			'first_name'   => 'Nxqa',
			'last_name'    => 'Owner',
			'display_name' => 'Nxqa Owner',
		) );
		wp_set_current_user( $user_id );
		// Changing admin_email above makes WordPress send its own notice.
		$this->mails = array();
	}

	public function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	public function capture_mail( $return, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	protected function send( $params ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/send-rating' );
		$request->set_body_params( $params );
		return $this->server->dispatch( $request );
	}

	public function test_mail_carries_only_rating_message_and_versions() {
		$response = $this->send( array( 'rating' => 3, 'review' => 'NXQA242 marker message' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertCount( 1, $this->mails );
		$body = $this->mails[0]['message'];
		$this->assertStringContainsString( 'NXQA242 marker message', $body );
		$this->assertStringContainsString( get_bloginfo( 'version' ), $body );
		$this->assertStringContainsString( NOTIFICATIONX_VERSION, $body );

		$this->assertStringNotContainsString( 'nxqa242-admin@example.invalid', $body );
		$this->assertStringNotContainsString( 'NXQA242 Site Name', $body );
		$this->assertStringNotContainsString( home_url(), $body );
		$this->assertStringNotContainsString( 'Nxqa Owner', $body );
		$user1 = get_userdata( 1 );
		if ( $user1 && $user1->display_name ) {
			$this->assertStringNotContainsString( '>' . $user1->display_name . '<', $body );
		}
		$this->assertTrue( (bool) get_option( 'nx_feedback_shared' ) );
	}

	public function test_contact_address_is_sent_only_when_typed() {
		$this->send( array( 'rating' => 2, 'review' => 'NXQA242 marker', 'contact' => 'nxqa242-reply@example.invalid' ) );

		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'nxqa242-reply@example.invalid', $this->mails[0]['message'] );
		$headers = implode( "\n", (array) $this->mails[0]['headers'] );
		$this->assertStringContainsString( 'Reply-To: nxqa242-reply@example.invalid', $headers );
	}

	public function test_invalid_contact_address_is_dropped() {
		$this->send( array( 'rating' => 2, 'review' => 'NXQA242 marker', 'contact' => 'not an address' ) );

		$this->assertCount( 1, $this->mails );
		$this->assertStringNotContainsString( 'not an address', $this->mails[0]['message'] );
		$this->assertStringNotContainsString( 'Reply-To', implode( "\n", (array) $this->mails[0]['headers'] ) );
	}

	public function test_message_keeps_its_line_breaks_as_text() {
		$this->send( array( 'rating' => 4, 'review' => "Line one\nLine two <b>bold</b>" ) );

		$body = $this->mails[0]['message'];
		$this->assertStringContainsString( 'Line one<br />', $body );
		$this->assertStringNotContainsString( '<b>bold</b>', $body );
	}

	/**
	 * Characters that survive the input cleaning are escaped in the email.
	 */
	public function test_message_is_escaped_in_the_email() {
		$this->send( array( 'rating' => 4, 'review' => 'NXQA242 a < b & "c"' ) );

		$body = $this->mails[0]['message'];
		$this->assertStringContainsString( 'NXQA242 a &lt; b &amp; &quot;c&quot;', $body );
	}

	public function test_long_message_is_cut() {
		$this->send( array( 'rating' => 4, 'review' => str_repeat( 'x', RatingEmail::MAX_MESSAGE_LENGTH + 500 ) ) );

		$this->assertStringContainsString( str_repeat( 'x', RatingEmail::MAX_MESSAGE_LENGTH ), $this->mails[0]['message'] );
		$this->assertStringNotContainsString( str_repeat( 'x', RatingEmail::MAX_MESSAGE_LENGTH + 1 ), $this->mails[0]['message'] );
	}

	public function test_a_second_send_within_minutes_is_refused() {
		$this->assertSame( 200, $this->send( array( 'rating' => 4, 'review' => 'NXQA242 first' ) )->get_status() );
		$this->assertSame( 429, $this->send( array( 'rating' => 4, 'review' => 'NXQA242 second' ) )->get_status() );
		$this->assertCount( 1, $this->mails );
	}

	public function test_an_array_rating_is_refused() {
		$response = $this->send( array( 'rating' => array( 'x' ), 'review' => 'NXQA242 marker' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertCount( 0, $this->mails );
	}

	public function test_hide_stores_the_flag_and_sends_nothing() {
		$response = $this->send( array( 'dismiss' => '1' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertCount( 0, $this->mails );
		$this->assertTrue( (bool) get_option( 'nx_feedback_shared' ) );
	}

	public function test_hide_needs_notificationx_access() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$response = $this->send( array( 'dismiss' => '1' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( get_option( 'nx_feedback_shared' ) );
	}

	public function test_blank_message_sends_nothing() {
		$response = $this->send( array( 'rating' => 1, 'review' => "   \n " ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertCount( 0, $this->mails );
	}
}
