<?php
/**
 * WP Consent API support (FrontEnd\Consent): the consent category the frontend
 * asks for, and the cookie information given to the API.
 *
 * @package Notificationx
 */

use NotificationX\FrontEnd\Consent;
use NotificationX\FrontEnd\FrontEnd;

class Test_Consent extends WP_UnitTestCase {

	public function tearDown(): void {
		remove_all_filters( 'nx_consent_category' );
		wp_dequeue_script( 'notificationx-countdown-frontend' );
		parent::tearDown();
	}

	public function test_category_is_preferences_by_default() {
		$this->assertSame( 'preferences', Consent::category() );
	}

	public function test_a_site_can_change_the_category() {
		add_filter(
			'nx_consent_category',
			function () {
				return 'functional';
			}
		);
		$this->assertSame( 'functional', Consent::category() );
	}

	/**
	 * @dataProvider unknown_categories
	 */
	public function test_an_unknown_category_falls_back_to_preferences( $value ) {
		add_filter(
			'nx_consent_category',
			function () use ( $value ) {
				return $value;
			}
		);
		$this->assertSame( 'preferences', Consent::category() );
	}

	public function unknown_categories() {
		return array(
			'unknown name' => array( 'necessary' ),
			'empty'        => array( '' ),
			'array'        => array( array( 'functional' ) ),
			'number'       => array( 1 ),
			'null'         => array( null ),
		);
	}

	public function test_frontend_script_gets_the_category() {
		add_filter(
			'nx_consent_category',
			function () {
				return 'marketing';
			}
		);
		FrontEnd::get_instance()->enqueue_scripts();
		$data = wp_scripts()->get_data( 'notificationx-public', 'data' );
		$this->assertStringContainsString( '"consent_category":"marketing"', $data );
	}

	public function test_notificationx_stays_registered_with_the_consent_api() {
		$this->assertNotFalse( has_filter( 'wp_consent_api_registered_' . NOTIFICATIONX_BASENAME, '__return_true' ) );
	}

	public function test_hooks() {
		$consent = Consent::get_instance();
		$this->assertNotFalse( has_action( 'init', array( $consent, 'register_cookie_info' ) ) );
		$this->assertSame( 1, has_action( 'wp_footer', array( $consent, 'countdown_category' ) ) );
	}

	public function test_cookie_list() {
		add_filter(
			'nx_consent_category',
			function () {
				return 'marketing';
			}
		);
		$cookies = array();
		foreach ( Consent::cookies() as $cookie ) {
			$cookies[ $cookie['name'] ] = $cookie;
			$this->assertNotEmpty( $cookie['expires'], $cookie['name'] );
			$this->assertNotEmpty( $cookie['function'], $cookie['name'] );
		}
		$this->assertSame(
			array(
				'notificationx_*',
				'notificationx_exit_intent_*',
				'nx_exit_intent_*',
				'pressbar-evergreen-*',
				'nx_countdown_evergreen_*',
				'notificationx_submitted_*',
				'nx_cookie_manager',
			),
			array_keys( $cookies )
		);
		foreach ( $cookies as $name => $cookie ) {
			// The cookie notice's consent record is needed to keep the choice itself.
			$this->assertSame( 'nx_cookie_manager' === $name ? 'functional' : 'marketing', $cookie['category'], $name );
		}
		$this->assertSame( 'LOCALSTORAGE', $cookies['notificationx_submitted_*']['type'] );
		$this->assertSame( 'LOCALSTORAGE', $cookies['nx_countdown_evergreen_*']['type'] );
		$this->assertSame( 'HTTP', $cookies['notificationx_*']['type'] );
	}

	public function test_nothing_is_registered_without_the_consent_api() {
		$this->assertFalse( function_exists( 'wp_add_cookie_info' ) );
		Consent::get_instance()->register_cookie_info();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Defines the WP Consent API function, which cannot be undone, so this runs
	 * in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_cookie_info_is_registered_with_the_consent_api() {
		$GLOBALS['nx_test_cookie_info'] = array();
		if ( ! function_exists( 'wp_add_cookie_info' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the WP Consent API function.
			eval( 'function wp_add_cookie_info( ...$args ) { $GLOBALS["nx_test_cookie_info"][] = $args; }' );
		}
		Consent::get_instance()->register_cookie_info();

		$calls = $GLOBALS['nx_test_cookie_info'];
		$this->assertCount( count( Consent::cookies() ), $calls );
		foreach ( $calls as $index => $args ) {
			$cookie = Consent::cookies()[ $index ];
			$this->assertSame(
				array( $cookie['name'], 'NotificationX', $cookie['category'], $cookie['expires'], $cookie['function'], '', false, false, $cookie['type'] ),
				$args
			);
		}
	}

	public function test_countdown_scripts_get_nothing_with_the_default_category() {
		wp_enqueue_script( 'notificationx-countdown-frontend' );
		Consent::get_instance()->countdown_category();
		$this->assertFalse( wp_scripts()->get_data( 'notificationx-countdown-frontend', 'before' ) );
	}

	public function test_countdown_scripts_get_a_changed_category() {
		add_filter(
			'nx_consent_category',
			function () {
				return 'functional';
			}
		);
		wp_enqueue_script( 'notificationx-countdown-frontend' );
		Consent::get_instance()->countdown_category();
		$before = wp_scripts()->get_data( 'notificationx-countdown-frontend', 'before' );
		$this->assertSame( array( 'window.nxConsentCategory = "functional";' ), array_values( array_filter( (array) $before ) ) );
	}
}
