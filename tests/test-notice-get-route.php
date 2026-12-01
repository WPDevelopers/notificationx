<?php
/**
 * The frontend `notice` route also answers a GET (issue #214).
 *
 * A page on another origin (Cross Domain Notice) sends the request as a GET
 * with the data in the query string, because that needs no CORS preflight.
 * The GET must return what the same POST returns, count views the same way,
 * and never be cached. The POST route must not change.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Settings;
use NotificationX\Core\Analytics;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;

class Test_Notice_Get_Route extends WP_UnitTestCase {

	const ROUTE = '/notificationx/v1/notice';

	/** @var WP_REST_Server */
	private $server;

	/** @var mixed The setting before the test. */
	private $was_enabled;

	/** @var array Parameters the handler passed to the `nx_filtered_post` filter. */
	private $seen_params = array();

	public function set_up() {
		parent::set_up();
		$this->was_enabled = Settings::get_instance()->get( 'settings.enable_analytics', true );
		Settings::get_instance()->set( 'settings.enable_analytics', true );
		// Inline notifications (Pro) switch counting off for the rest of a request.
		unset( $GLOBALS['wp_actions']['nx_ignore_analytics'] );

		REST::get_instance();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		Settings::get_instance()->set( 'settings.enable_analytics', $this->was_enabled );
		remove_all_filters( 'nx_rest_preflight_max_age' );
		parent::tear_down();
	}

	/** An enabled Notification Bar with content. */
	private function insert_bar( $content = 'Notice GET test bar' ) {
		$saved = PostType::get_instance()->save_post(
			array(
				'type'          => 'notification_bar',
				'source'        => 'press_bar',
				'themes'        => 'press_bar_theme-one',
				'enabled'       => true,
				'title'         => 'notice get test',
				'press_content' => $content,
			)
		);
		$this->assertNotEmpty( $saved['nx_id'] );
		return (int) $saved['nx_id'];
	}

	private function get( $query ) {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $query );
		return $this->server->dispatch( $request );
	}

	private function post( $body ) {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return $this->server->dispatch( $request );
	}

	/** The response as the client reads it: JSON, so integer and string keys compare equal. */
	private function body( $response ) {
		return json_decode( wp_json_encode( $this->server->response_to_data( $response, false ) ), true );
	}

	private function views( $nx_id ) {
		return (int) Analytics::get_instance()->get_count( $nx_id, 'views' );
	}

	public function capture_params( $post, $params = array() ) {
		$this->seen_params = $params;
		return $post;
	}

	public function test_route_accepts_get_and_still_accepts_post() {
		$routes  = $this->server->get_routes();
		$methods = array();
		foreach ( $routes[ self::ROUTE ] as $endpoint ) {
			$methods += array_filter( $endpoint['methods'] );
		}
		foreach ( array( 'GET', 'POST', 'PUT', 'PATCH' ) as $method ) {
			$this->assertArrayHasKey( $method, $methods, "The notice route must accept $method." );
		}
		$this->assertArrayNotHasKey( 'DELETE', $methods );
	}

	public function test_get_returns_what_the_same_post_returns() {
		$first  = $this->insert_bar( 'First bar' );
		$second = $this->insert_bar( 'Second bar' );

		$post = $this->post(
			array(
				'all_active'    => false,
				'global'        => array(),
				'active'        => array(),
				'pressbar'      => array( $first, $second ),
				'deviceType'    => 'desktop',
				'addon_scripts' => true,
				'extra'         => array( 'url' => '/pricing/', 'page_title' => 'Pricing' ),
			)
		);
		$get  = $this->get(
			array(
				'frontend'      => 'true',
				'pressbar'      => "$first,$second",
				'deviceType'    => 'desktop',
				'addon_scripts' => '1',
				'extra'         => array( 'url' => '/pricing/', 'page_title' => 'Pricing' ),
			)
		);

		$this->assertSame( 200, $post->get_status() );
		$this->assertSame( 200, $get->get_status() );
		$post_body = $this->body( $post );
		$this->assertArrayHasKey( $first, $post_body['pressbar'], 'The bars are not in the response, so the test proves nothing.' );
		$this->assertArrayHasKey( $second, $post_body['pressbar'] );
		$this->assertArrayHasKey( 'addon_scripts', $post_body );
		$this->assertSame( $post_body, $this->body( $get ) );
	}

	public function test_get_reads_one_id_and_a_list_of_ids() {
		$first  = $this->insert_bar( 'First bar' );
		$second = $this->insert_bar( 'Second bar' );

		$one = $this->body( $this->get( array( 'pressbar' => (string) $first ) ) );
		$this->assertSame( array( $first ), array_map( 'intval', array_keys( $one['pressbar'] ) ) );

		$both = $this->body( $this->get( array( 'pressbar' => "$first, $second" ) ) );
		$this->assertEqualsCanonicalizing( array( $first, $second ), array_map( 'intval', array_keys( $both['pressbar'] ) ) );

		$bracket = $this->body( $this->get( array( 'pressbar' => array( (string) $first, (string) $second ) ) ) );
		$this->assertEqualsCanonicalizing( array( $first, $second ), array_map( 'intval', array_keys( $bracket['pressbar'] ) ) );
	}

	public function test_get_all_active_false_is_not_all_active() {
		$nx_id = $this->insert_bar();

		foreach ( array( 'false', '0', '' ) as $value ) {
			$body = $this->body( $this->get( array( 'all_active' => $value ) ) );
			$this->assertSame( array(), $body['pressbar'], "all_active=$value must not load every notification." );
		}

		$body = $this->body( $this->get( array( 'all_active' => '1' ) ) );
		$this->assertArrayHasKey( $nx_id, $body['pressbar'] );
		$this->assertSame( $this->body( $this->post( array( 'all_active' => true ) ) ), $body );
	}

	public function test_get_gives_the_handler_typed_parameters() {
		$nx_id = $this->insert_bar();
		add_filter( 'nx_filtered_post', array( $this, 'capture_params' ), 10, 2 );

		$this->get(
			array(
				'pressbar'      => "$nx_id,0,abc",
				'all_active'    => 'false',
				'addon_scripts' => '1',
				'deviceType'    => 'desktop',
				'extra'         => array(
					'url'         => '/a-page/',
					'page_title'  => 'A "quoted" title',
					'is_singular' => '0',
					'queried_id'  => '12',
					'pid'         => 'x',
				),
			)
		);
		remove_filter( 'nx_filtered_post', array( $this, 'capture_params' ), 10 );

		$this->assertSame( array( $nx_id ), $this->seen_params['pressbar'] );
		$this->assertFalse( $this->seen_params['all_active'] );
		$this->assertTrue( $this->seen_params['addon_scripts'] );
		$this->assertSame( 'desktop', $this->seen_params['deviceType'] );
		$this->assertSame(
			array(
				'url'         => '/a-page/',
				'page_title'  => 'A "quoted" title',
				'is_singular' => false,
				'queried_id'  => 12,
				'pid'         => 0,
			),
			$this->seen_params['extra']
		);
	}

	public function test_get_params_survive_values_of_the_wrong_shape() {
		$rest = REST::get_instance();

		$this->assertSame( array(), $rest->notice_get_params( 'not an array' ) );

		$params = $rest->notice_get_params(
			array(
				'global'     => array( array( 'nested' ) ),
				'all_active' => array( '1' ),
				'extra'      => 'a string',
			)
		);
		$this->assertSame( array(), $params['global'] );
		$this->assertFalse( $params['all_active'] );
		$this->assertSame( array(), $params['extra'] );

		$this->assertSame( array( 'deviceType' => 'mobile' ), $rest->notice_get_params( array( 'deviceType' => 'mobile' ) ) );
	}

	public function test_post_parameters_are_not_retyped() {
		$nx_id = $this->insert_bar();
		add_filter( 'nx_filtered_post', array( $this, 'capture_params' ), 10, 2 );
		$this->post( array( 'pressbar' => array( (string) $nx_id ), 'extra' => array( 'pid' => '7' ) ) );
		remove_filter( 'nx_filtered_post', array( $this, 'capture_params' ), 10 );

		$this->assertSame( array( (string) $nx_id ), $this->seen_params['pressbar'], 'The POST body must reach the handler as it was sent.' );
		$this->assertSame( array( 'pid' => '7' ), $this->seen_params['extra'] );
	}

	public function test_get_counts_a_view_like_post() {
		$nx_id = $this->insert_bar();

		$this->post( array( 'pressbar' => array( $nx_id ) ) );
		$this->assertSame( 1, $this->views( $nx_id ) );

		$this->get( array( 'pressbar' => (string) $nx_id ) );
		$this->assertSame( 2, $this->views( $nx_id ) );
	}

	public function test_get_response_is_never_cached_and_post_headers_do_not_change() {
		$nx_id = $this->insert_bar();

		$get = $this->get( array( 'pressbar' => (string) $nx_id ) );
		$get = apply_filters( 'rest_post_dispatch', $get, $this->server, $this->request( 'GET', self::ROUTE ) );
		$this->assertStringContainsString( 'no-store', $get->get_headers()['Cache-Control'] );
		$this->assertStringContainsString( 'max-age=0', $get->get_headers()['Cache-Control'] );

		$post = $this->post( array( 'pressbar' => array( $nx_id ) ) );
		$post = apply_filters( 'rest_post_dispatch', $post, $this->server, $this->request( 'POST', self::ROUTE ) );
		$this->assertArrayNotHasKey( 'Cache-Control', $post->get_headers() );

		$other = apply_filters( 'rest_post_dispatch', new WP_REST_Response( array() ), $this->server, $this->request( 'GET', '/notificationx/v1/delete-cookies' ) );
		$this->assertArrayNotHasKey( 'Cache-Control', $other->get_headers(), 'Only the notice route gets the headers.' );
	}

	private function request( $method, $route ) {
		return new WP_REST_Request( $method, $route );
	}

	public function test_preflight_max_age_only_for_the_routes_a_browser_calls() {
		$rest = REST::get_instance();

		$this->assertSame( 600, $rest->preflight_max_age( $this->request( 'OPTIONS', self::ROUTE ) ) );
		$this->assertSame( 600, $rest->preflight_max_age( $this->request( 'OPTIONS', self::ROUTE . '/' ) ) );
		$this->assertSame( 600, $rest->preflight_max_age( $this->request( 'OPTIONS', '/notificationx/v1/analytics' ) ) );

		$this->assertNull( $rest->preflight_max_age( $this->request( 'POST', self::ROUTE ) ), 'Not a preflight.' );
		$this->assertNull( $rest->preflight_max_age( $this->request( 'OPTIONS', '/notificationx/v1/settings' ) ), 'An admin route.' );
		$this->assertNull( $rest->preflight_max_age( $this->request( 'OPTIONS', '/wp/v2/posts' ) ), 'Not a NotificationX route.' );
		$this->assertNull( $rest->preflight_max_age( null ) );
	}

	public function test_preflight_max_age_filter() {
		$rest    = REST::get_instance();
		$request = $this->request( 'OPTIONS', self::ROUTE );

		add_filter( 'nx_rest_preflight_max_age', function () {
			return 7200;
		} );
		$this->assertSame( 7200, $rest->preflight_max_age( $request ) );

		remove_all_filters( 'nx_rest_preflight_max_age' );
		add_filter( 'nx_rest_preflight_max_age', '__return_zero' );
		$this->assertNull( $rest->preflight_max_age( $request ), '0 sends no header.' );
	}

	public function test_serving_a_request_that_is_not_a_preflight_sends_nothing() {
		$rest = REST::get_instance();
		$this->assertTrue( $rest->send_preflight_max_age( true, null, $this->request( 'GET', self::ROUTE ), $this->server ) );
		$this->assertFalse( $rest->send_preflight_max_age( false, null, null, null ) );
	}
}
