<?php
/**
 * Entries Mail Receiver: who the mail is from and how the subject is sent,
 * for the entry mail and for the "Send Test Email" button.
 *
 * Mail goes to the test suite's mock mailer, which records it and sends
 * nothing.
 *
 * @package Notificationx
 */

use NotificationX\Admin\EntriesMailReceiver;
use NotificationX\Admin\Settings;

class Test_Entries_Mail_Headers extends WP_UnitTestCase {

	const SITE_NAME = 'Tom & Jerry Shop';

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Arguments wp_mail() was called with (after the wp_mail filter).
	 *
	 * @var array
	 */
	protected $calls = array();

	/**
	 * Settings before the test.
	 *
	 * @var mixed
	 */
	protected $settings_before;

	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		reset_phpmailer_instance();
		$this->calls = array();
		add_filter(
			'wp_mail',
			function ( $atts ) {
				$this->calls[] = $atts;
				return $atts;
			}
		);

		update_option( 'blogname', self::SITE_NAME );
		$this->settings_before = Settings::get_instance()->get( 'settings' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tearDown(): void {
		Settings::get_instance()->set( 'settings', $this->settings_before );
		reset_phpmailer_instance();
		parent::tearDown();
	}

	/**
	 * Save the module settings with this subject (null leaves it unset).
	 *
	 * @param string|null $subject Subject.
	 */
	protected function save_subject( $subject ) {
		$settings = array(
			'enable_entries_mail' => true,
			'entries_mail_email'  => array( array( 'title' => 'receiver@example.org' ) ),
		);
		if ( null !== $subject ) {
			$settings['entries_mail_subject'] = $subject;
		}
		Settings::get_instance()->set( 'settings', $settings );
	}

	/**
	 * Send the entry mail with this saved subject.
	 *
	 * @param string|null $subject Saved subject.
	 * @return array{subject: string, from: string, from_name: string, headers: array}
	 */
	protected function entry_mail( $subject ) {
		$this->save_subject( $subject );
		return $this->capture(
			function () {
				EntriesMailReceiver::get_instance()->notify_on_entry(
					array(
						'source' => 'test',
						'data'   => array( 'name' => 'Visitor' ),
					)
				);
			}
		);
	}

	/**
	 * Press "Send Test Email" with this subject in the form.
	 *
	 * @param mixed $subject Subject in the request (null: not sent).
	 * @return array{subject: string, from: string, from_name: string, headers: array, status: int}
	 */
	protected function test_mail( $subject ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/entries-mail-test' );
		$params  = array( 'entries_mail_email' => array( array( 'title' => 'receiver@example.org' ) ) );
		if ( null !== $subject ) {
			$params['entries_mail_subject'] = $subject;
		}
		$request->set_body_params( $params );
		$status = 0;
		$mail   = $this->capture(
			function () use ( $request, &$status ) {
				$status = $this->server->dispatch( $request )->get_status();
			}
		);
		$mail['status'] = $status;
		return $mail;
	}

	/**
	 * Run a send and return what reached wp_mail() and the mailer.
	 *
	 * @param callable $send Sends one mail.
	 * @return array
	 */
	protected function capture( $send ) {
		reset_phpmailer_instance();
		$this->calls = array();
		$send();
		$this->assertCount( 1, $this->calls, 'Exactly one mail is sent.' );
		$mailer = tests_retrieve_phpmailer_instance();
		return array(
			'subject'   => $this->calls[0]['subject'],
			'headers'   => (array) $this->calls[0]['headers'],
			'from'      => $mailer->From,
			'from_name' => $mailer->FromName,
		);
	}

	public function test_sender_is_the_site_name_at_the_wordpress_address() {
		$mail = $this->entry_mail( 'Hello' );
		$this->assertSame( self::SITE_NAME, $mail['from_name'] );
		$this->assertSame( 'wordpress@' . wp_parse_url( home_url(), PHP_URL_HOST ), $mail['from'] );
		$this->assertStringNotContainsString( 'wpdeveloper.com', implode( "\n", $mail['headers'] ) );
	}

	public function test_sender_address_drops_www() {
		update_option( 'home', 'http://www.shop.example' );
		$mail = $this->entry_mail( 'Hello' );
		$this->assertSame( 'wordpress@shop.example', $mail['from'] );
	}

	public function test_core_from_filters_still_win() {
		add_filter(
			'wp_mail_from',
			function () {
				return 'mailer@shop.example';
			}
		);
		add_filter(
			'wp_mail_from_name',
			function () {
				return 'Shop Mailer';
			}
		);
		$mail = $this->entry_mail( 'Hello' );
		$this->assertSame( 'mailer@shop.example', $mail['from'] );
		$this->assertSame( 'Shop Mailer', $mail['from_name'] );
	}

	public function test_site_name_with_angle_brackets_keeps_a_valid_sender() {
		update_option( 'blogname', 'Shop <Main> "Store"' );
		$mail = $this->entry_mail( 'Hello' );
		$this->assertSame( 'Shop Main Store', $mail['from_name'] );
		$this->assertSame( 'wordpress@' . wp_parse_url( home_url(), PHP_URL_HOST ), $mail['from'] );
	}

	public function test_site_name_with_a_line_break_gives_a_one_line_sender() {
		update_option( 'blogname', "Shop\r\nTwo\tThree" );
		$this->assertSame( 'Shop Two Three', $this->entry_mail( 'Hello' )['from_name'] );
	}

	public function test_non_breaking_space_is_kept() {
		$subject = "Nouveau message\xC2\xA0: merci";
		$this->assertSame( $subject, $this->entry_mail( $subject )['subject'] );
	}

	public function test_plain_subject_is_sent_as_typed() {
		$this->assertSame( 'New order received', $this->entry_mail( 'New order received' )['subject'] );
	}

	public function test_backslashes_are_sent_as_typed() {
		$this->assertSame( 'Path C:\\new\\table', $this->entry_mail( 'Path C:\\new\\table' )['subject'] );
	}

	public function test_line_breaks_and_tabs_become_one_space() {
		$this->assertSame( 'One Two Three Four', $this->entry_mail( "One\r\n\tTwo   Three\x0bFour\n" )['subject'] );
	}

	public function test_quotes_ampersand_angle_bracket_and_percent_are_kept() {
		$subject = 'Save 100%AB on "Tom\'s" & <b>Jerry</b> < 10';
		$this->assertSame( $subject, $this->entry_mail( $subject )['subject'] );
	}

	public function test_long_subject_is_cut_to_200_characters() {
		$sent = $this->entry_mail( str_repeat( 'é', 300 ) )['subject'];
		$this->assertSame( 200, mb_strlen( $sent, 'UTF-8' ) );
		$this->assertSame( str_repeat( 'é', 200 ), $sent );
	}

	public function test_empty_subject_uses_the_default_with_the_plain_site_name() {
		$default = 'New Entry Received on "' . self::SITE_NAME . '"';
		$this->assertSame( $default, $this->entry_mail( null )['subject'] );
		$this->assertSame( $default, $this->entry_mail( '' )['subject'] );
		$this->assertSame( $default, $this->entry_mail( " \r\n " )['subject'] );
	}

	public function test_saved_default_with_escaped_site_name_is_sent_plain() {
		$mail = $this->entry_mail( 'New Entry Received on "' . get_bloginfo( 'name' ) . '"' );
		$this->assertSame( 'New Entry Received on "' . self::SITE_NAME . '"', $mail['subject'] );
	}

	public function test_typed_html_entity_is_kept() {
		$this->assertSame( 'Fish &amp; chips', $this->entry_mail( 'Fish &amp; chips' )['subject'] );
	}

	public function test_settings_default_subject_shows_the_plain_site_name() {
		$fields = Settings::get_instance()->settings_form();
		$found  = null;
		array_walk_recursive(
			$fields,
			function ( $value, $key ) use ( &$found ) {
				if ( 'default' === $key && is_string( $value ) && 0 === strpos( $value, 'New Entry Received on' ) ) {
					$found = $value;
				}
			}
		);
		$this->assertSame( 'New Entry Received on "' . self::SITE_NAME . '"', $found );
	}

	public function test_test_email_matches_the_entry_mail() {
		foreach ( array( 'Path C:\\new\\table', "One\r\nTwo", 'Save 100%AB & <b>x</b>', str_repeat( 'x', 300 ), 'New Entry Received on "' . get_bloginfo( 'name' ) . '"' ) as $subject ) {
			$real = $this->entry_mail( $subject );
			$test = $this->test_mail( $subject );
			$this->assertSame( 200, $test['status'] );
			$this->assertSame( $real['subject'], $test['subject'] );
			$this->assertSame( $real['from'], $test['from'] );
			$this->assertSame( $real['from_name'], $test['from_name'] );
		}
	}

	public function test_test_email_without_a_subject_uses_the_saved_one() {
		$this->save_subject( 'Saved subject' );
		$this->assertSame( 'Saved subject', $this->test_mail( null )['subject'] );
		$this->save_subject( 'Saved subject' );
		$this->assertSame( 'Saved subject', $this->test_mail( '' )['subject'] );
	}
}
