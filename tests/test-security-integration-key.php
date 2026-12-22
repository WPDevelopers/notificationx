<?php
/**
 * Tests for the Zapier / IFTTT webhook key.
 *
 * `POST /notificationx/v1/notification/{id}` accepts only the random key from
 * Integration::get_api_key(). The old `md5( home_url() )` key is refused in
 * every case, and checking a key never writes anything. Sites whose Zapier or
 * IFTTT notifications were set up with the old key get one admin notice,
 * decided by Integration::maybe_seed_from_upgrade().
 *
 * @package Notificationx
 */

use NotificationX\Core\Database;
use NotificationX\Core\Rest\Integration;

class Test_Security_Integration_Key extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		foreach ( $this->options() as $option ) {
			delete_option( $option );
		}
	}

	public function tearDown(): void {
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	protected function options() {
		return array( Integration::OPT_API_KEY, Integration::OPT_SEEDED_VERSION, Integration::OPT_KEY_NOTICE, Integration::OPT_GRACE_STARTED_AT, Integration::OPT_LEGACY_KEY_LAST_USED, Integration::OPT_GRACE_FIRST_SEED );
	}

	protected function legacy_keys() {
		return array( md5( home_url( '', 'http' ) ), md5( home_url( '', 'https' ) ) );
	}

	protected function option_snapshot() {
		$out = array();
		foreach ( $this->options() as $option ) {
			$out[ $option ] = get_option( $option );
		}
		return $out;
	}

	protected function notice_html() {
		ob_start();
		Integration::get_instance()->legacy_api_key_notice();
		return ob_get_clean();
	}

	protected function settings_editor() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'edit_notificationx_settings' );
		wp_set_current_user( $user->ID );
		return $user;
	}

	protected function legacy_key() {
		return md5( home_url( '', 'http' ) );
	}

	/**
	 * A Zapier notification row. Inserted directly so the test does not need
	 * NotificationX Pro, which owns the Zapier source.
	 */
	protected function create_zapier_notification() {
		global $wpdb;
		$wpdb->insert(
			Database::$table_posts,
			array(
				'title'      => 'Zapier sales',
				'type'       => 'conversions',
				'source'     => 'zapier_conversions',
				'theme'      => 'conversions_theme-one',
				'enabled'    => 1,
				'data'       => '',
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_only_the_random_key_is_accepted() {
		Integration::maybe_seed_from_upgrade();
		$key = Integration::get_api_key();

		$this->assertTrue( Integration::is_valid_api_key( $key ) );
		foreach ( array_merge( $this->legacy_keys(), array( '', 'wrong', strtoupper( $key ) ) ) as $other ) {
			$this->assertFalse( Integration::is_valid_api_key( $other ), $other );
		}
	}

	public function test_old_key_is_refused_even_with_the_old_window_options() {
		// What an earlier version left behind on a site inside its 14-day window.
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, NOTIFICATIONX_VERSION, false );
		Integration::get_api_key();
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - DAY_IN_SECONDS, false );
		update_option( Integration::OPT_GRACE_FIRST_SEED, 1, false );

		foreach ( $this->legacy_keys() as $key ) {
			$this->assertFalse( Integration::is_valid_api_key( $key ), $key );
		}
	}

	public function test_refused_key_writes_nothing() {
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, NOTIFICATIONX_VERSION, false );
		Integration::get_api_key();
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - DAY_IN_SECONDS, false );
		update_option( Integration::OPT_GRACE_FIRST_SEED, 1, false );
		$before = $this->option_snapshot();

		foreach ( array_merge( $this->legacy_keys(), array( '', 'wrong' ) ) as $key ) {
			Integration::is_valid_api_key( $key );
		}

		$this->assertSame( $before, $this->option_snapshot() );
	}

	public function test_fresh_install_gets_a_key_and_no_notice() {
		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_API_KEY ) );
		$this->assertEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->settings_editor();
		$this->assertSame( '', $this->notice_html() );
	}

	public function test_first_seeding_on_site_with_zapier_notification_sets_the_notice() {
		// Before the random key existed: no seed marker, no key, a Zapier notification.
		$this->create_zapier_notification();

		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertEmpty( get_option( Integration::OPT_GRACE_STARTED_AT ), 'no window any more' );
		foreach ( $this->legacy_keys() as $key ) {
			$this->assertFalse( Integration::is_valid_api_key( $key ), $key );
		}
		$this->assertTrue( Integration::is_valid_api_key( Integration::get_api_key() ) );
	}

	public function test_first_seeding_on_site_with_ifttt_notification_sets_the_notice() {
		global $wpdb;
		$id = $this->create_zapier_notification();
		$wpdb->update( Database::$table_posts, array( 'source' => 'ifttt' ), array( 'nx_id' => $id ) );

		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
	}

	public function test_later_update_with_new_zapier_notification_sets_no_notice() {
		// The site already had the random key; a Zapier notification is added later.
		update_option( Integration::OPT_SEEDED_VERSION, '3.3.4', false );
		$key = Integration::get_api_key();
		$this->create_zapier_notification();

		Integration::maybe_seed_from_upgrade();

		$this->assertEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertTrue( Integration::is_valid_api_key( $key ) );
	}

	public function test_open_window_from_an_earlier_version_ends_with_a_notice() {
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, '3.4.0', false );
		Integration::get_api_key();
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - 3 * DAY_IN_SECONDS, false );
		update_option( Integration::OPT_GRACE_FIRST_SEED, 1, false );

		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertFalse( get_option( Integration::OPT_GRACE_STARTED_AT ) );
		$this->assertFalse( get_option( Integration::OPT_GRACE_FIRST_SEED ) );
		$this->assertFalse( get_option( Integration::OPT_LEGACY_KEY_LAST_USED ) );
	}

	public function test_old_key_used_during_an_earlier_window_keeps_the_notice() {
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, '3.4.0', false );
		Integration::get_api_key();
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - 30 * DAY_IN_SECONDS, false );
		update_option( Integration::OPT_GRACE_FIRST_SEED, 1, false );
		update_option( Integration::OPT_LEGACY_KEY_LAST_USED, time() - 20 * DAY_IN_SECONDS, false );

		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
	}

	public function test_old_key_use_recorded_without_the_first_seed_mark_keeps_the_notice() {
		// Versions before the first-seed mark recorded uses without it.
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, '3.3.0', false );
		Integration::get_api_key();
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - 30 * DAY_IN_SECONDS, false );
		update_option( Integration::OPT_LEGACY_KEY_LAST_USED, time() - 20 * DAY_IN_SECONDS, false );

		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertFalse( get_option( Integration::OPT_LEGACY_KEY_LAST_USED ) );
	}

	public function test_expired_unused_window_or_untrusted_window_gives_no_notice() {
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, '3.4.0', false );
		Integration::get_api_key();
		// Expired window opened at first seeding, old key never used.
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - 30 * DAY_IN_SECONDS, false );
		update_option( Integration::OPT_GRACE_FIRST_SEED, 1, false );
		Integration::maybe_seed_from_upgrade();
		$this->assertEmpty( get_option( Integration::OPT_KEY_NOTICE ) );

		// A window without the first-seed mark (opened on a site that already had the key).
		update_option( Integration::OPT_SEEDED_VERSION, '3.4.0', false );
		update_option( Integration::OPT_GRACE_STARTED_AT, time() - DAY_IN_SECONDS, false );
		Integration::maybe_seed_from_upgrade();
		$this->assertEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertFalse( get_option( Integration::OPT_GRACE_STARTED_AT ) );
	}

	public function test_notice_shows_only_to_settings_editors_and_only_when_set() {
		$this->create_zapier_notification();
		Integration::maybe_seed_from_upgrade();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->notice_html(), 'not for users without the settings right' );

		$this->settings_editor();
		$html = $this->notice_html();
		$this->assertStringContainsString( 'Those calls are now being rejected', $html );
		$this->assertStringContainsString( 'page=nx-settings', $html );
		$this->assertStringContainsString( 'nx_legacy_key_notice=dismiss', $html );

		delete_option( Integration::OPT_KEY_NOTICE );
		$this->assertSame( '', $this->notice_html() );
	}

	public function test_dismiss_link_needs_the_right_and_a_valid_nonce() {
		$this->create_zapier_notification();
		Integration::maybe_seed_from_upgrade();
		$redirects = array();
		$stop      = function ( $location ) use ( &$redirects ) {
			$redirects[] = $location;
			throw new Exception( 'redirect' );
		};
		add_filter( 'wp_redirect', $stop );

		// Wrong nonce: nothing changes.
		$this->settings_editor();
		$_GET = array( 'nx_legacy_key_notice' => 'dismiss', '_wpnonce' => 'wrong' );
		Integration::get_instance()->maybe_dismiss_legacy_api_key_notice();
		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );

		// Valid nonce but no settings right: nothing changes.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET['_wpnonce'] = wp_create_nonce( 'nx_legacy_key_notice' );
		Integration::get_instance()->maybe_dismiss_legacy_api_key_notice();
		$this->assertNotEmpty( get_option( Integration::OPT_KEY_NOTICE ) );

		// Settings editor with a valid nonce: dismissed.
		$this->settings_editor();
		$_GET['_wpnonce'] = wp_create_nonce( 'nx_legacy_key_notice' );
		try {
			Integration::get_instance()->maybe_dismiss_legacy_api_key_notice();
		} catch ( Exception $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		}
		remove_filter( 'wp_redirect', $stop );
		$_GET = array();

		$this->assertFalse( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertCount( 1, $redirects );
	}

	public function test_missing_key_on_seeded_site_sets_no_notice() {
		// The seed marker exists but the key option was removed: the key is regenerated.
		$this->create_zapier_notification();
		update_option( Integration::OPT_SEEDED_VERSION, '3.3.4', false );

		Integration::maybe_seed_from_upgrade();

		$this->assertNotEmpty( get_option( Integration::OPT_API_KEY ) );
		$this->assertEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
		$this->assertFalse( Integration::is_valid_api_key( $this->legacy_keys()[0] ) );
	}

	public function test_same_version_is_a_no_op() {
		update_option( Integration::OPT_SEEDED_VERSION, NOTIFICATIONX_VERSION, false );
		$this->create_zapier_notification();

		Integration::maybe_seed_from_upgrade();

		$this->assertEmpty( get_option( Integration::OPT_API_KEY ) );
		$this->assertEmpty( get_option( Integration::OPT_KEY_NOTICE ) );
	}
}
