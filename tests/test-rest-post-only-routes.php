<?php
/**
 * Routes that change data accept POST only, so a GET (a link or an image on
 * another site) can never trigger them.
 *
 * @package NotificationX
 */

/**
 * @group rest
 */
class Test_Rest_Post_Only_Routes extends WP_UnitTestCase {

	/**
	 * @var WP_REST_Server
	 */
	private $server;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	public function post_only_routes() {
		return array(
			'regenerate'     => array( '/notificationx/v1/regenerate/(?P<nx_id>[0-9]+)', '/notificationx/v1/regenerate/1' ),
			'reset'          => array( '/notificationx/v1/reset/(?P<nx_id>[0-9]+)', '/notificationx/v1/reset/1' ),
			'delete-cookies' => array( '/notificationx/v1/delete-cookies', '/notificationx/v1/delete-cookies' ),
		);
	}

	/**
	 * @dataProvider post_only_routes
	 */
	public function test_route_accepts_post_and_not_get( $pattern, $path ) {
		$routes = $this->server->get_routes();
		$this->assertArrayHasKey( $pattern, $routes );
		$methods = array();
		foreach ( $routes[ $pattern ] as $handler ) {
			$methods = array_merge( $methods, array_keys( array_filter( $handler['methods'] ) ) );
		}
		$this->assertContains( 'POST', $methods );
		$this->assertNotContains( 'GET', $methods );
	}

	/**
	 * @dataProvider post_only_routes
	 */
	public function test_get_is_refused_even_for_an_admin( $pattern, $path ) {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		$response = $this->server->dispatch( new WP_REST_Request( 'GET', $path ) );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
	}

	public function test_delete_cookies_still_works_over_post_for_visitors() {
		wp_set_current_user( 0 );
		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/notificationx/v1/delete-cookies' ) );
		$this->assertSame( 200, $response->get_status() );
	}

	public function test_regenerate_and_reset_still_need_edit_permission() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( array( '/notificationx/v1/regenerate/1', '/notificationx/v1/reset/1' ) as $path ) {
			$response = $this->server->dispatch( new WP_REST_Request( 'POST', $path ) );
			$this->assertContains( $response->get_status(), array( 401, 403 ), $path );
		}
	}
}
