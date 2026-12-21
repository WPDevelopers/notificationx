<?php
/**
 * A saved notification whose source no plugin registers now (NotificationX
 * Pro off, or a Pro branch without that feature: Order Soon, Free Shipping
 * Progress, live visitors, web push) loads quietly: no "Undefined array key"
 * warning or class_exists() null deprecation from ExtensionFactory::get(), and
 * the notification isn't sent to the page. It stays in the admin list.
 *
 * The test suite runs without NotificationX Pro, so the Pro sources below are
 * unregistered here.
 *
 * @package Notificationx
 */

use NotificationX\Core\PostType;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\FrontEnd\FrontEnd;

class Test_Missing_Pro_Source extends WP_UnitTestCase {

	const MISSING = array(
		array( 'web_push', 'push_message' ),
		array( 'web_push', 'push_woocommerce' ),
		array( 'order_soon', 'woo_order_soon' ),
		array( 'free_shipping_progress', 'woo_free_shipping' ),
		array( 'page_analytics', 'live_visitors' ),
	);

	/** @var string[] Warnings, notices and deprecations raised during a call. */
	protected $raised = array();

	public function set_up() {
		parent::set_up();
		PostType::get_instance()->enabled_source = null;
	}

	/**
	 * Runs $fn and records every PHP warning, notice and deprecation it raises.
	 */
	protected function quietly( callable $fn ) {
		$this->raised = array();
		set_error_handler(
			function ( $no, $str, $file, $line ) {
				$this->raised[] = basename( $file ) . ":$line $str";
				return true;
			}
		);
		try {
			return $fn();
		} finally {
			restore_error_handler();
		}
	}

	protected function save( $type, $source, $extra = array() ) {
		$saved = PostType::get_instance()->save_post(
			array_merge(
				array(
					'type'    => $type,
					'source'  => $source,
					'themes'  => $source . '_theme-one',
					'enabled' => true,
					'title'   => "missing source $source",
				),
				$extra
			)
		);
		PostType::get_instance()->enabled_source = null;
		return (int) $saved['nx_id'];
	}

	protected function all_ids( $ids ) {
		$all = array();
		foreach ( array( 'active', 'global', 'pressbar', 'popup', 'gdpr', 'exit_intent' ) as $list ) {
			foreach ( (array) ( $ids[ $list ] ?? array() ) as $id ) {
				$all[] = (int) $id;
			}
		}
		return $all;
	}

	public function test_the_pro_sources_are_unregistered_in_this_suite() {
		foreach ( self::MISSING as $row ) {
			$this->assertFalse( $this->quietly( fn() => ExtensionFactory::get_instance()->get( $row[1] ) ), $row[1] );
			$this->assertSame( array(), $this->raised, $row[1] );
		}
	}

	public function test_lookups_return_false_quietly() {
		$factory = ExtensionFactory::get_instance();
		foreach ( array( 'push_message', '', null, 0, array( 'x' ) ) as $key ) {
			$this->assertFalse( $this->quietly( fn() => $factory->get( $key ) ) );
			$this->assertSame( array(), $this->raised, wp_json_encode( $key ) );
		}
		$this->assertFalse( $factory->has_source( 'push_message' ) );
		$this->assertTrue( $factory->has_source( 'popup_notification' ) );
	}

	public function test_the_front_end_skips_them_without_warnings() {
		$missing = array();
		foreach ( self::MISSING as $row ) {
			$missing[] = $this->save( $row[0], $row[1] );
		}
		$popup = $this->save( 'popup', 'popup_notification', array( 'themes' => 'popup_notification_theme-one' ) );

		$ids = $this->quietly( fn() => FrontEnd::get_instance()->get_notifications_ids() );
		$this->assertSame( array(), $this->raised, 'get_notifications_ids()' );
		$this->assertContains( $popup, $this->all_ids( $ids ), 'A registered source still shows.' );
		foreach ( $missing as $nx_id ) {
			$this->assertNotContains( $nx_id, $this->all_ids( $ids ) );
		}

		// The notice request (a page cached before the source went away can still ask for them).
		$found = $this->quietly( fn() => FrontEnd::get_instance()->get_notifications( array_merge( $missing, array( $popup ) ) ) );
		$this->assertSame( array(), $this->raised, 'get_notifications()' );
		$this->assertSame( array( $popup ), array_map( 'intval', array_keys( $found ) ) );
	}

	public function test_the_notice_route_answers_without_warnings() {
		$nx_id   = $this->save( 'web_push', 'push_message' );
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/notice' );
		$request->set_body_params( array( 'active' => array( $nx_id ), 'global' => array(), 'pressbar' => array(), 'popup' => array() ) );
		$response = $this->quietly( fn() => rest_do_request( $request ) );
		$this->assertSame( array(), $this->raised );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringNotContainsString( 'missing source', wp_json_encode( $response->get_data() ) );
	}

	public function test_the_admin_list_keeps_them_without_warnings() {
		$nx_id = $this->save( 'web_push', 'push_message' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'GET', '/notificationx/v1/nx' );
		$request->set_param( 'status', 'all' );
		$request->set_param( 'page', 1 );
		$request->set_param( 'perPage', 20 );
		$response = $this->quietly( fn() => rest_do_request( $request ) );
		$this->assertSame( array(), $this->raised );
		$this->assertSame( 200, $response->get_status() );
		$rows = wp_list_pluck( (array) $response->get_data()['posts'], 'source_label', 'nx_id' );
		$this->assertArrayHasKey( $nx_id, $rows, 'Still listed, so it can be deleted.' );
		$this->assertSame( '', $rows[ $nx_id ] );
	}
}
