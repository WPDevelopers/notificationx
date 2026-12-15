<?php
/**
 * NotificationX's section in Settings > Privacy > Policy Guide.
 *
 * The section is registered on admin_init with wp_add_privacy_policy_content(). It has two
 * parts: a guidance note for the site owner (class "privacy-policy-tutorial", which WordPress
 * leaves out when the text is copied) and the suggested text itself. The suggested text uses
 * neutral words; the defaults and the admin-only services are named only in the guidance note.
 *
 * See docs/features/privacy-policy.md.
 *
 * @package Notificationx
 */

use NotificationX\Admin\PrivacyPolicy;

/**
 * @group privacy-policy
 */
class Test_Privacy_Policy extends WP_UnitTestCase {

	/**
	 * The section headings of the suggested text, in order.
	 */
	const HEADINGS = array(
		'Notifications about recent activity',
		'Forms in popups',
		'Statistics',
		'Cookies and browser storage',
		'Who we share data with',
		'How long we keep it',
		'Your rights',
	);

	/**
	 * Cookie names that must appear in the text, but never inside a translatable string.
	 */
	const COOKIE_NAMES = array( 'notificationx_', 'nx_exit_intent_', 'pressbar-evergreen-', 'nx_cookie_manager' );

	/**
	 * Cache Limit before the test (the settings object keeps values beyond the database rollback).
	 *
	 * @var mixed
	 */
	private $cache_limit;

	public function set_up() {
		parent::set_up();
		$this->cache_limit = \NotificationX\Admin\Settings::get_instance()->get( 'settings.cache_limit' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		$this->registered_sections( array() );
	}

	public function tear_down() {
		\NotificationX\Admin\Settings::get_instance()->set( 'settings.cache_limit', $this->cache_limit );
		$this->registered_sections( array() );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Reads (and, with an argument, replaces) WordPress's list of registered sections.
	 *
	 * @param array|null $set New list.
	 * @return array
	 */
	private function registered_sections( $set = null ) {
		$property = new ReflectionProperty( 'WP_Privacy_Policy_Content', 'policy_content' );
		$property->setAccessible( true );
		if ( null !== $set ) {
			$property->setValue( null, $set );
		}
		return $property->getValue();
	}

	/**
	 * Runs admin_init in wp-admin with only NotificationX's own callback, as the boot line hooked it.
	 *
	 * @return array Registered sections.
	 */
	private function run_admin_init() {
		$this->assertTrue( class_exists( PrivacyPolicy::class ), 'The PrivacyPolicy class exists.' );
		$callback = array( PrivacyPolicy::get_instance(), 'add_policy_content' );
		$priority = has_action( 'admin_init', $callback );
		$this->assertNotFalse( $priority, 'The plugin hooks its policy text to admin_init.' );
		$this->assertLessThan( 100, $priority, 'It runs before WordPress checks the texts for changes (priority 100).' );

		set_current_screen( 'dashboard' );
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', $callback, $priority );
		do_action( 'admin_init' );

		return $this->registered_sections();
	}

	/**
	 * The guidance note: every paragraph with the tutorial class.
	 *
	 * @param string $html Policy text.
	 * @return string
	 */
	private function note_of( $html ) {
		preg_match_all( '#<p class="privacy-policy-tutorial">(.*?)</p>#s', $html, $m );
		return implode( "\n", $m[1] );
	}

	/**
	 * The suggested text: everything after the "Suggested text:" label.
	 *
	 * @param string $html Policy text.
	 * @return string
	 */
	private function suggested_of( $html ) {
		$parts = explode( '<strong class="privacy-policy-tutorial">Suggested text:</strong>', $html, 2 );
		$this->assertCount( 2, $parts, 'The text has a "Suggested text:" label.' );
		return $parts[1];
	}

	public function test_registers_one_section_named_notificationx() {
		$sections = $this->run_admin_init();

		$ours = array_values( wp_list_filter( $sections, array( 'plugin_name' => 'NotificationX' ) ) );
		$this->assertCount( 1, $ours, 'Exactly one "NotificationX" section.' );
		$this->assertSame( PrivacyPolicy::policy_text(), $ours[0]['policy_text'] );
	}

	public function test_free_alone_registers_no_pro_section() {
		if ( class_exists( 'NotificationXPro\NotificationX' ) ) {
			$this->markTestSkipped( 'Free-alone check: NotificationX Pro is loaded.' );
		}
		$sections = $this->run_admin_init();

		$this->assertSame( array( 'NotificationX' ), wp_list_pluck( $sections, 'plugin_name' ) );
	}

	public function test_suggested_text_has_its_headings_and_no_pro_section() {
		$suggested = $this->suggested_of( PrivacyPolicy::policy_text() );

		preg_match_all( '#<h3>(.*?)</h3>#', $suggested, $m );
		$this->assertSame( self::HEADINGS, $m[1] );

		$this->assertDoesNotMatchRegularExpression( '/\bPro\b/', PrivacyPolicy::policy_text(), 'No Pro section or Pro wording in the Free text.' );
		foreach ( array( 'Country Targeting', 'country.is', 'Google Fonts', 'map' ) as $pro_only ) {
			$this->assertStringNotContainsStringIgnoringCase( $pro_only, $suggested );
		}
	}

	public function test_guidance_note_comes_first_and_holds_the_defaults() {
		$html = PrivacyPolicy::policy_text();
		$this->assertStringStartsWith( '<p class="privacy-policy-tutorial">', $html, 'The note comes before the suggested text.' );

		$note = $this->note_of( $html );
		$this->assertStringContainsString( number_format_i18n( 100 ), $note, 'Default number of entries kept.' );
		$this->assertStringContainsString( number_format_i18n( 30 ) . ' days', $note, 'Default cookie notice period.' );
		$this->assertSame( 100, PrivacyPolicy::DEFAULT_ENTRY_LIMIT );
		$this->assertSame( 30, PrivacyPolicy::DEFAULT_CONSENT_DAYS );
	}

	public function test_guidance_note_names_the_admin_only_services_and_the_export_gap() {
		$html = PrivacyPolicy::policy_text();
		$note = $this->note_of( $html );

		foreach ( array( 'usage data', 'cookie scanner', 'rating' ) as $service ) {
			$this->assertStringContainsStringIgnoringCase( $service, $note );
		}
		$this->assertStringContainsString( 'Export Personal Data', $note );
		$this->assertStringContainsString( 'Erase Personal Data', $note );
		$this->assertStringContainsString( 'do not include NotificationX', $note );
	}

	public function test_suggested_text_uses_neutral_words() {
		$suggested = $this->suggested_of( PrivacyPolicy::policy_text() );

		$this->assertStringContainsString( 'Only the latest entries per notification are kept.', $suggested );
		$this->assertStringContainsString( 'contact the site to ask about your data', $suggested );
		$this->assertStringContainsString( 'for the period set by this site', $suggested );
		foreach ( array( '100', '30', 'Export', 'Erase', 'usage data', 'cookie scanner', 'feedback message', 'MCP', 'legal', 'guarantee', 'GDPR', 'compliant', 'compliance' ) as $not_here ) {
			$this->assertStringNotContainsString( $not_here, $suggested, "The suggested text does not say \"$not_here\"." );
		}
	}

	public function test_suggested_text_says_what_may_be_shown_publicly() {
		$suggested = $this->suggested_of( PrivacyPolicy::policy_text() );

		$this->assertStringContainsString( 'the text and rating of a comment or review, and a profile picture may be shown publicly', $suggested );
		$this->assertStringContainsString( 'Your email address and IP address are not shown.', $suggested );
	}

	public function test_cookie_lifetimes_and_popup_forms_are_worded_as_the_code_behaves() {
		$suggested = $this->suggested_of( PrivacyPolicy::policy_text() );

		// Countdown and "close for good" cookies: 1 day or 365 days, fixed in the front end. "Don't show
		// again" and exit-intent cookies: the days saved in the notification, used as saved (no cap).
		$this->assertStringContainsString( 'are kept for one day, one year, or the number of days set by this site, depending on the notification\'s settings', $suggested );
		$this->assertStringNotContainsString( 'up to a year', $suggested, 'No cap is enforced on saved day settings.' );
		$this->assertStringNotContainsString( 'sent to the site owner by email', $suggested, 'Entry emails are covered by the guidance note.' );
	}

	public function test_suggested_text_names_the_visitor_facing_third_parties() {
		$suggested = $this->suggested_of( PrivacyPolicy::policy_text() );

		$this->assertStringContainsString( 'Gravatar', $suggested );
		$this->assertStringContainsString( 'WordPress.org', $suggested );
		$this->assertStringContainsString( 'embedded in notifications', $suggested );
	}

	public function test_cookie_names_are_shown_but_never_translated() {
		$strings = array();
		$collect = function ( $translation, $text, $domain ) use ( &$strings ) {
			if ( 'notificationx' === $domain ) {
				$strings[] = $text;
			}
			return $translation;
		};
		add_filter( 'gettext', $collect, 10, 3 );
		$html = PrivacyPolicy::policy_text();
		remove_filter( 'gettext', $collect, 10 );

		$this->assertNotEmpty( $strings );
		foreach ( self::COOKIE_NAMES as $name ) {
			$this->assertStringContainsString( '<code>' . $name, $html );
			foreach ( $strings as $string ) {
				$this->assertStringNotContainsString( $name, $string, 'Cookie names stay outside translatable strings.' );
			}
		}
	}

	public function test_text_is_fixed_safe_html() {
		$html = PrivacyPolicy::policy_text();

		$this->assertSame( wp_kses_post( $html ), $html, 'Nothing for wp_kses_post to remove.' );
		$this->assertStringNotContainsString( '<br', $html, 'No wpautop.' );
		$this->assertStringNotContainsString( '<script', $html );

		\NotificationX\Admin\Settings::get_instance()->set( 'settings.cache_limit', '5' );
		$this->assertSame( $html, PrivacyPolicy::policy_text(), 'The text does not follow settings.' );
	}
}
