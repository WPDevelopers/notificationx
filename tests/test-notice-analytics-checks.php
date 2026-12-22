<?php
/**
 * The public `notice` and `analytics` routes check every requested
 * notification ID against the notification's own settings (Core\NoticeAccess):
 * it exists, is enabled, is published, can be rendered and matches the
 * visitor's country rules. On `notice`, a notification with page or login rules
 * also needs the request's signed ID list (Core\AudienceToken). IDs are only
 * ever removed, never added. `analytics` needs no token and counts at most
 * `nx_analytics_rate_limit` requests a minute per visitor and notification.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Settings;
use NotificationX\Core\Analytics;
use NotificationX\Core\AudienceToken;
use NotificationX\Core\Helper;
use NotificationX\Core\NoticeAccess;
use NotificationX\Core\PostType;
use NotificationX\FrontEnd\FrontEnd;

class Test_Notice_Analytics_Checks extends WP_UnitTestCase {

	protected $was_enabled;

	/** @var string|null Country the visitor appears to be in. */
	protected $country = null;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();
		$this->was_enabled = Settings::get_instance()->get( 'settings.enable_analytics', true );
		Settings::get_instance()->set( 'settings.enable_analytics', true );
		add_filter( 'nx_visitor_country_code', array( $this, 'country' ) );
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		global $wp_rest_server;
		remove_filter( 'nx_visitor_country_code', array( $this, 'country' ) );
		Settings::get_instance()->set( 'settings.enable_analytics', $this->was_enabled );
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function country( $code ) {
		return null === $this->country ? $code : $this->country;
	}

	protected function popup( $extra = array() ) {
		$saved = PostType::get_instance()->save_post(
			array_merge(
				array(
					'type'    => 'popup',
					'source'  => 'popup_notification',
					'themes'  => 'popup_notification_theme-one',
					'enabled' => true,
					'title'   => 'Check popup',
				),
				$extra
			)
		);
		PostType::get_instance()->enabled_source = null;
		return (int) $saved['nx_id'];
	}

	protected function notice( $params ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/notice' );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	protected function served_popups( $params ) {
		$response = $this->notice( $params );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		return array_map( 'intval', array_keys( (array) ( $data['popup'] ?? array() ) ) );
	}

	protected function hit( $nx_id, $type = 'views' ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/analytics' );
		$request->set_body_params( array( 'nx_id' => $nx_id, 'type' => $type ) );
		return rest_do_request( $request );
	}

	protected function stat( $nx_id, $type ) {
		return (int) Analytics::get_instance()->get_count( $nx_id, $type );
	}

	// ---- notice: every request

	public function test_plain_notification_is_served_without_a_token() {
		$id = $this->popup();
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ) ) ) );
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => '' ) ) );
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => 'not.valid' ) ) );
	}

	public function test_disabled_unknown_and_scheduled_ids_are_removed() {
		$plain     = $this->popup();
		$disabled  = $this->popup( array( 'enabled' => false ) );
		$scheduled = $this->popup( array( 'updated_at' => Helper::mysql_time( time() + DAY_IN_SECONDS ) ) );

		$served = $this->served_popups( array( 'popup' => array( $plain, $disabled, $scheduled, 999999 ) ) );

		$this->assertSame( array( $plain ), $served );
	}

	public function test_ids_are_never_added() {
		$this->popup();
		$this->assertSame( array(), $this->served_popups( array( 'popup' => array() ) ) );
		$this->assertSame( array(), $this->served_popups( array() ) );

		// A token that covers more IDs than the request names adds none of them.
		$asked = $this->popup();
		$other = $this->popup( array( 'show_on' => 'on_selected' ) );
		$token = AudienceToken::create( array( 'active' => array( $asked, $other ) ) );
		$this->assertSame( array( $asked ), $this->served_popups( array( 'popup' => array( $asked ), 'nx_token' => $token ) ) );
	}

	public function test_schedule_is_checked() {
		$outside = $this->popup(
			array(
				'schedule_type'   => 'custom',
				'custom_schedule' => array( 'startDate' => gmdate( 'Y-m-d', time() - 10 * DAY_IN_SECONDS ), 'endDate' => gmdate( 'Y-m-d', time() - 5 * DAY_IN_SECONDS ) ),
				'custom_from_time' => '00:00:00',
				'custom_to_time'   => '23:59:59',
			)
		);
		$inside  = $this->popup(
			array(
				'schedule_type'   => 'custom',
				'custom_schedule' => array( 'startDate' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), 'endDate' => gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) ),
				'custom_from_time' => '00:00:00',
				'custom_to_time'   => '23:59:59',
			)
		);

		$this->assertSame( array( $inside ), $this->served_popups( array( 'popup' => array( $outside, $inside ) ) ) );
	}

	public function test_token_made_before_a_rules_change_stops_covering_it() {
		$id    = $this->popup( array( 'show_on' => 'on_selected', 'all_locations' => array( 'is_front_page' ) ) );
		$token = AudienceToken::create( array( 'active' => array( $id ) ) );
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => $token ) ) );

		// Another edit that keeps the rules: the token still covers it.
		$post          = PostType::get_instance()->get_post( $id );
		$post['title'] = 'Renamed';
		PostType::get_instance()->save_post( $post );
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => $token ) ) );

		// The rules change: older tokens no longer cover it, newer ones do.
		sleep( 1 );
		$post                    = PostType::get_instance()->get_post( $id );
		$post['show_on_display'] = 'logged_in_user';
		PostType::get_instance()->save_post( $post );
		$this->assertSame( array(), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => $token ) ) );
		sleep( 1 );
		$fresh = AudienceToken::create( array( 'active' => array( $id ) ) );
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => $fresh ) ) );
	}

	public function test_country_rules_are_checked() {
		$id = $this->popup( array( 'country_targeting' => array( array( 'value' => 'US', 'label' => 'United States' ) ) ) );

		$this->country = 'DE';
		$this->assertSame( array(), $this->served_popups( array( 'popup' => array( $id ) ) ) );

		$this->country = 'US';
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ) ) ) );
	}

	// ---- notice: page and login rules need the token

	public function targeted_settings() {
		return array(
			'selected pages'    => array( array( 'show_on' => 'on_selected' ) ),
			'hidden on pages'   => array( array( 'show_on' => 'hide_on_selected' ) ),
			'shortcode only'    => array( array( 'show_on' => 'only_shortcode' ) ),
			'logged-in users'   => array( array( 'show_on_display' => 'logged_in_user' ) ),
			'logged-out users'  => array( array( 'show_on_display' => 'logged_out_user' ) ),
			'user roles'        => array( array( 'targeting_user_roles' => array( 'administrator' ) ) ),
		);
	}

	/**
	 * @dataProvider targeted_settings
	 */
	public function test_targeted_notification_needs_a_token_that_covers_it( $settings ) {
		$id    = $this->popup( $settings );
		$other = $this->popup();

		$this->assertTrue( NoticeAccess::is_targeted( PostType::get_instance()->get_post( $id ) ) );
		$this->assertSame( array(), $this->served_popups( array( 'popup' => array( $id ) ) ), 'no token' );
		$this->assertSame( array(), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => '' ) ), 'empty token' );
		$this->assertSame(
			array(),
			$this->served_popups( array( 'popup' => array( $id ), 'nx_token' => AudienceToken::create( array( 'active' => array( $other ) ) ) ) ),
			'token for another ID'
		);
		$token = AudienceToken::create( array( 'active' => array( $id ) ) );
		$this->assertSame(
			array(),
			$this->served_popups( array( 'popup' => array( $id ), 'nx_token' => substr( $token, 0, -2 ) . 'zz' ) ),
			'altered token'
		);
		$this->assertSame( array( $id ), $this->served_popups( array( 'popup' => array( $id ), 'nx_token' => $token ) ) );
	}

	public function test_plain_settings_are_not_targeted() {
		$post = PostType::get_instance()->get_post( $this->popup( array( 'targeting_user_roles' => array( 'all_users' ) ) ) );
		$this->assertFalse( NoticeAccess::is_targeted( $post ) );
	}

	public function test_old_request_keeps_its_plain_notifications() {
		// A cached page or snippet from before: no token, a mix of notifications.
		$plain    = $this->popup();
		$targeted = $this->popup( array( 'show_on' => 'on_selected' ) );

		$this->assertSame( array( $plain ), $this->served_popups( array( 'popup' => array( $plain, $targeted ) ) ) );
	}

	public function test_settings_snippet_gets_the_server_list() {
		$id = $this->popup();
		$this->assertContains( $id, $this->served_popups( array( 'all_active' => 'true', 'cross' => 'true' ) ) );
	}

	// ---- page data

	public function test_page_data_carries_a_token_for_its_ids() {
		$data = FrontEnd::get_instance()->sign_localize_data(
			array(
				'rest'   => array( 'root' => 'x' ),
				'active' => array( 4 ),
				'popup'  => array( 7 ),
			)
		);
		$this->assertSame( array( 4, 7 ), AudienceToken::allowed_ids( $data['rest']['nx_token'] ) );
	}

	public function test_data_without_ids_or_with_all_active_gets_no_token() {
		$plain = FrontEnd::get_instance()->sign_localize_data( array( 'rest' => array( 'root' => 'x' ) ) );
		$this->assertArrayNotHasKey( 'nx_token', $plain['rest'] );

		$all = FrontEnd::get_instance()->sign_localize_data(
			array(
				'rest'       => array( 'root' => 'x' ),
				'all_active' => true,
				'active'     => array( 4 ),
			)
		);
		$this->assertArrayNotHasKey( 'nx_token', $all['rest'] );
	}

	public function test_signing_runs_last_on_the_localize_filter() {
		$this->assertSame( PHP_INT_MAX, has_filter( 'nx_frontend_localize_data', array( FrontEnd::get_instance(), 'sign_localize_data' ) ) );
	}

	// ---- token route for copied snippets

	protected function token_request( $ids ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/notice-token' );
		$request->set_body_params( array( 'ids' => $ids ) );
		return rest_do_request( $request );
	}

	public function test_token_route_needs_the_edit_right() {
		$id = $this->popup();
		$this->assertContains( $this->token_request( array( $id ) )->get_status(), array( 401, 403 ) );

		$viewer = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $viewer )->add_cap( 'read_notificationx' );
		wp_set_current_user( $viewer );
		$this->assertSame( 403, $this->token_request( array( $id ) )->get_status() );
	}

	public function test_token_route_signs_exactly_the_existing_ids() {
		$a      = $this->popup( array( 'show_on' => 'on_selected' ) );
		$b      = $this->popup();
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $editor )->add_cap( 'edit_notificationx' );
		wp_set_current_user( $editor );

		$response = $this->token_request( array( $a, $b, 999999 ) );
		$this->assertSame( 200, $response->get_status() );
		$token = $response->get_data()['token'];
		$this->assertSame( array( min( $a, $b ), max( $a, $b ) ), AudienceToken::allowed_ids( $token ) );

		wp_set_current_user( 0 );
		$this->assertSame( array( $a ), $this->served_popups( array( 'popup' => array( $a ), 'nx_token' => $token ) ) );
	}

	// ---- analytics

	public function test_analytics_counts_plain_and_targeted_notifications_without_a_token() {
		$plain    = $this->popup();
		$targeted = $this->popup( array( 'show_on' => 'on_selected' ) );

		$this->assertSame( array( 'success' => true ), $this->hit( $plain, 'views' )->get_data() );
		$this->hit( $plain, 'clicks' );
		$this->hit( $targeted, 'clicks' );

		$this->assertSame( 1, $this->stat( $plain, 'views' ) );
		$this->assertSame( 1, $this->stat( $plain, 'clicks' ) );
		$this->assertSame( 1, $this->stat( $targeted, 'clicks' ) );
	}

	public function test_analytics_skips_ids_that_fail_the_check_with_the_same_reply() {
		$disabled = $this->popup( array( 'enabled' => false ) );
		$country  = $this->popup( array( 'country_targeting' => array( array( 'value' => 'US', 'label' => 'United States' ) ) ) );
		$this->country = 'DE';

		foreach ( array( $disabled, $country, 999999 ) as $id ) {
			$response = $this->hit( $id, 'clicks' );
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( array( 'success' => true ), $response->get_data() );
			$this->assertSame( 0, $this->stat( $id, 'clicks' ), (string) $id );
		}
	}

	public function test_analytics_counts_only_clicks_and_views() {
		$id = $this->popup();
		$this->hit( $id, 'ctr' );
		$this->hit( $id, 'anything' );
		$this->assertSame( 0, $this->stat( $id, 'clicks' ) );
		$this->assertSame( 0, $this->stat( $id, 'views' ) );

		$request = new WP_REST_Request( 'POST', '/notificationx/v1/analytics' );
		$request->set_body_params( array( 'nx_id' => $id ) );
		rest_do_request( $request );
		$this->assertSame( 1, $this->stat( $id, 'clicks' ), 'no type counts as a click, as before' );
	}

	public function test_analytics_limit_per_visitor_and_notification() {
		$a = $this->popup();
		$b = $this->popup();
		for ( $i = 0; $i < 25; $i++ ) {
			$this->assertSame( array( 'success' => true ), $this->hit( $a, 'clicks' )->get_data() );
		}
		$this->hit( $b, 'clicks' );

		$this->assertSame( 20, $this->stat( $a, 'clicks' ) );
		$this->assertSame( 1, $this->stat( $b, 'clicks' ), 'counted per notification' );
	}

	public function test_analytics_limit_uses_one_row_per_visitor_without_an_object_cache() {
		global $wpdb;
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'Persistent object cache in use.' );
		}
		$a = $this->popup();
		$b = $this->popup();
		$this->hit( $a );
		$this->hit( $b );
		$this->hit( $a );
		$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nx\\_analytics\\_rl\\_%'" );
		$this->assertSame( 1, $rows );
	}

	public function test_requests_that_are_not_counted_do_not_touch_the_limit() {
		global $wpdb;
		$id = $this->popup();
		Settings::get_instance()->set( 'settings.analytics_from', 'registered_users' );
		$this->hit( $id );
		Settings::get_instance()->set( 'settings.analytics_from', 'everyone' );
		$this->assertSame( 0, $this->stat( $id, 'views' ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%nx\\_analytics\\_rl\\_%'" ) );
	}

	public function test_analytics_limit_is_filterable() {
		$id    = $this->popup();
		$limit = function () {
			return 3;
		};
		add_filter( 'nx_analytics_rate_limit', $limit );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->hit( $id, 'views' );
		}
		remove_filter( 'nx_analytics_rate_limit', $limit );
		$this->assertSame( 3, $this->stat( $id, 'views' ) );
	}

	public function test_analytics_off_still_refuses_as_before() {
		Settings::get_instance()->set( 'settings.enable_analytics', false );
		$id = $this->popup();
		$this->assertNotSame( 200, $this->hit( $id, 'clicks' )->get_status() );
		$this->assertSame( 0, $this->stat( $id, 'clicks' ) );
	}
}
