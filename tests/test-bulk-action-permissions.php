<?php
/**
 * Bulk actions (`/bulk-action/*`): every bulk route needs edit_notificationx,
 * Regenerate included, the same as the single-item `regenerate/{id}` route,
 * and the IDs are cast to integers.
 *
 * @package NotificationX
 */

class Test_Bulk_Action_Permissions extends WP_UnitTestCase {

	const BASE = '/notificationx/v1/bulk-action/';

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A user with the given NotificationX capabilities only.
	 *
	 * @param string[] $caps Capabilities to add.
	 */
	protected function as_user_with( array $caps ) {
		$user    = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$wp_user = get_user_by( 'id', $user );
		foreach ( $caps as $cap ) {
			$wp_user->add_cap( $cap );
		}
		wp_set_current_user( $user );
	}

	protected function post( $action, array $ids ) {
		$request = new WP_REST_Request( 'POST', self::BASE . $action );
		$request->set_body_params( array( 'ids' => $ids ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_regenerate_needs_edit_rights() {
		$this->as_user_with( array( 'read_notificationx' ) );

		$response = $this->post( 'regenerate', array( 999901 ) );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_regenerate_refuses_logged_out_requests() {
		wp_set_current_user( 0 );

		$response = $this->post( 'regenerate', array( 999901 ) );

		$this->assertSame( 401, $response->get_status() );
	}

	public function test_regenerate_works_for_editors() {
		$this->as_user_with( array( 'read_notificationx', 'edit_notificationx' ) );

		// No such notification, so nothing is regenerated; the route still answers.
		$response = $this->post( 'regenerate', array( 999901, '999902' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'success' => true, 'count' => 0 ), $response->get_data() );
	}

	public function test_route_uses_the_edit_permission_callback() {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( self::BASE . 'regenerate', $routes );

		foreach ( $routes[ self::BASE . 'regenerate' ] as $handler ) {
			$this->assertSame( 'edit_permission', $handler['permission_callback'][1] );
		}
	}

	/**
	 * @dataProvider other_actions
	 */
	public function test_other_bulk_routes_still_need_edit_rights( $action ) {
		$this->as_user_with( array( 'read_notificationx' ) );

		$response = $this->post( $action, array( 999901 ) );

		$this->assertSame( 403, $response->get_status() );
	}

	public function other_actions() {
		return array(
			'delete'  => array( 'delete' ),
			'enable'  => array( 'enable' ),
			'disable' => array( 'disable' ),
			'reset'   => array( 'reset' ),
		);
	}

	public function test_delete_casts_ids_to_integers() {
		$this->as_user_with( array( 'read_notificationx', 'edit_notificationx' ) );

		$response = $this->post( 'delete', array( '999903abc', 999904 ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 999903, 999904 ), array_keys( $response->get_data()['count'] ) );
	}
}
