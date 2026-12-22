<?php
/**
 * The Built-in live visitors source with a NotificationX Pro that does not
 * count live visitors yet (no `nx_live_visitors_supported`).
 *
 * The source card opens an update prompt and must not become the selected
 * source, and the REST API refuses to save a notification as this source, so
 * no notification is saved enabled and then left off every page.
 *
 * An active Pro is simulated by defining its main class, which cannot be
 * undone, so every test here runs in its own process.
 *
 * @package Notificationx
 */

use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\Extensions\LiveVisitors\LiveVisitors;

class Test_Live_Visitors_Outdated_Pro extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		REST::get_instance();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		remove_all_filters( 'nx_live_visitors_supported' );
		parent::tear_down();
	}

	protected function config( $source, $extra = [] ) {
		return array_merge(
			[
				'type'    => 'page_analytics',
				'source'  => $source,
				'themes'  => 'page_analytics_pa-theme-three',
				'enabled' => true,
				'title'   => "live visitors {$source}",
			],
			$extra
		);
	}

	/**
	 * Store a notification directly, without the REST checks.
	 */
	protected function insert_row( $source ) {
		$saved = PostType::get_instance()->save_post( $this->config( $source ) );
		$this->assertNotEmpty( $saved['nx_id'] );
		return (int) $saved['nx_id'];
	}

	protected function saved_source( $nx_id ) {
		$row = Database::get_instance()->get_post( Database::$table_posts, $nx_id, 'source' );
		return $row['source'];
	}

	protected function request( $route, $body ) {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	protected function live_rows() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Database::$table_posts . ' WHERE source = %s', LiveVisitors::ID ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_source_card_shows_the_update_prompt_and_cannot_be_picked() {
		$this->assertFalse( LiveVisitors::is_supported() );
		$sources = LiveVisitors::get_instance()->__nx_sources( [] );
		$this->assertCount( 1, $sources );
		$this->assertTrue( $sources[0]['is_pro'] );

		// The builder shows this prompt and keeps the current source.
		$prompt = $sources[0]['nx_has_permission'];
		$this->assertIsArray( $prompt );
		$this->assertSame( 'NotificationX Pro needs an update.', $prompt['title'] );
		$this->assertTrue( $prompt['showConfirmButton'] );
		// The Pro alert's styling classes, not only the actions class.
		$this->assertSame( 'pro-video-popup', $prompt['customClass']['container'] );
		$this->assertSame( 'pro-video-confirm-button', $prompt['customClass']['confirmButton'] );
		$this->assertStringContainsString( 'plugins.php', $prompt['confirmButtonText'] );

		// A forced Pro alert would show the prompt but still select the source.
		$this->assertArrayNotHasKey( 'forced', (array) $sources[0]['popup'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_creating_a_built_in_notification_is_refused() {
		$response = $this->request( '/notificationx/v1/nx', $this->config( LiveVisitors::ID ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'nx_live_visitors_needs_pro_update', $response->get_data()['code'] );
		$this->assertStringContainsString( 'NotificationX Pro needs an update.', $response->get_data()['message'] );
		$this->assertSame( 0, $this->live_rows() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_switching_a_saved_notification_to_the_built_in_source_is_refused() {
		$nx_id = $this->insert_row( 'google' );

		$response = $this->request( "/notificationx/v1/nx/{$nx_id}", $this->config( LiveVisitors::ID, [ 'nx_id' => $nx_id ] ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'nx_live_visitors_needs_pro_update', $response->get_data()['code'] );
		$this->assertSame( 'google', $this->saved_source( $nx_id ) );
	}

	/**
	 * A notification saved while Pro counted visitors can still be edited,
	 * or moved to another source.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_saved_built_in_notification_can_still_be_saved() {
		$nx_id = $this->insert_row( LiveVisitors::ID );

		$response = $this->request( "/notificationx/v1/nx/{$nx_id}", $this->config( LiveVisitors::ID, [ 'nx_id' => $nx_id, 'title' => 'renamed' ] ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( LiveVisitors::ID, $this->saved_source( $nx_id ) );

		$response = $this->request( "/notificationx/v1/nx/{$nx_id}", $this->config( 'google', [ 'nx_id' => $nx_id ] ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'google', $this->saved_source( $nx_id ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_status_changes_are_not_refused() {
		$this->assertTrue( LiveVisitors::check_save( $this->config( LiveVisitors::ID, [ 'nx_id' => 7, 'update_status' => true ] ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_that_counts_visitors_can_create_one() {
		add_filter( 'nx_live_visitors_supported', '__return_true' );
		$sources = LiveVisitors::get_instance()->__nx_sources( [] );
		$this->assertArrayNotHasKey( 'nx_has_permission', $sources[0] );

		$response = $this->request( '/notificationx/v1/nx', $this->config( LiveVisitors::ID ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $this->live_rows() );
	}
}
