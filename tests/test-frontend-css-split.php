<?php
/**
 * The split frontend stylesheets: frontend-base.css plus one stylesheet per
 * type family (Verified Cards, bar, popup, Exit Intent), loaded only when the
 * page's notifications use them, with the full frontend.css whenever the page
 * is not fully known.
 *
 * The runtime side (a family a notification needs is added before it renders)
 * is covered by tests/js/frontend/css-split.test.js.
 *
 * @package Notificationx
 */

use NotificationX\Core\PostType;
use NotificationX\FrontEnd\FrontEnd;
use NotificationX\FrontEnd\Preview;

class Test_Frontend_Css_Split extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_styles'] = null;
		$this->set_settings( [] );
	}

	public function tear_down() {
		remove_all_filters( 'notificationx_frontend_css_split' );
		remove_all_filters( 'nx_is_preview' );
		remove_all_filters( 'get_notifications_ids' );
		$this->set_settings( [] );
		$GLOBALS['wp_styles'] = null;
		parent::tear_down();
	}

	protected function set_settings( $settings ) {
		$prop = new ReflectionProperty( FrontEnd::class, 'css_split_settings' );
		$prop->setAccessible( true );
		$prop->setValue( FrontEnd::get_instance(), $settings );
		$urls = new ReflectionProperty( FrontEnd::class, 'css_split_urls' );
		$urls->setAccessible( true );
		$urls->setValue( FrontEnd::get_instance(), [] );
	}

	protected function ids( $groups ) {
		return array_merge(
			[ 'global' => [], 'active' => [], 'pressbar' => [], 'gdpr' => [], 'popup' => [], 'exit_intent' => [] ],
			$groups,
			[ 'total' => 1 ]
		);
	}

	protected function known( $id, $type, $source, $themes ) {
		return [ $id => [ 'type' => $type, 'source' => $source, 'themes' => $themes ] ];
	}

	// css_families_for(): one notification.

	public function test_a_classic_design_needs_no_family() {
		$this->assertSame( [], FrontEnd::css_families_for( [ 'type' => 'conversions', 'source' => 'woocommerce', 'themes' => 'conversions_theme-one' ] ) );
		$this->assertSame( [], FrontEnd::css_families_for( [ 'type' => 'gdpr', 'source' => 'gdpr_notification', 'themes' => 'gdpr_theme-light-one' ] ) );
	}

	public function test_each_family() {
		$this->assertSame( [ 'bar' ], FrontEnd::css_families_for( [ 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one' ] ) );
		$this->assertSame( [ 'popup' ], FrontEnd::css_families_for( [ 'type' => 'popup', 'source' => 'popup_notification', 'themes' => 'popup_notification_theme-one' ] ) );
		$this->assertSame( [ 'exit-intent' ], FrontEnd::css_families_for( [ 'type' => 'exit_intent', 'source' => 'exit_intent_custom', 'themes' => 'exit_intent_custom_theme-one' ] ) );
		$this->assertSame( [ 'vc' ], FrontEnd::css_families_for( [ 'type' => 'reviews', 'source' => 'wp_reviews', 'themes' => 'reviews_vc-scorecard' ] ) );
		$this->assertSame( [ 'vc' ], FrontEnd::css_families_for( [ 'type' => 'woocommerce_sales', 'source' => 'woocommerce_sales', 'themes' => 'vc-pulse' ] ) );
	}

	public function test_a_type_not_in_the_map_needs_the_full_stylesheet() {
		foreach ( [ 'inline', 'offer_announcement', 'woocommerce_cart_peek', 'flashing_tab', 'my_addon_type', '' ] as $type ) {
			$this->assertNull( FrontEnd::css_families_for( [ 'type' => $type, 'source' => 'x', 'themes' => 'x' ] ), $type );
		}
		$this->assertNull( FrontEnd::css_families_for( [] ) );
		$this->assertNull( FrontEnd::css_families_for( [ 'type' => [ 'popup' ] ] ) );
	}

	public function test_every_free_type_is_in_the_map() {
		$types = array_keys( \NotificationX\Types\TypeFactory::get_instance()->get_all() );
		$this->assertNotEmpty( $types );
		$not_rendered = [ 'flashing_tab' ];
		foreach ( array_diff( $types, $not_rendered, \NotificationX\NotificationX::PRO_RENDERED_TYPES ) as $type ) {
			$this->assertContains( $type, FrontEnd::CSS_SPLIT_TYPES, $type );
		}
	}

	// css_split_families(): the page.

	public function test_the_page_gets_the_families_its_notifications_use_in_load_order() {
		$this->set_settings(
			$this->known( 1, 'popup', 'popup_notification', 'popup_notification_theme-one' )
			+ $this->known( 2, 'reviews', 'wp_reviews', 'reviews_vc-scorecard' )
			+ $this->known( 3, 'conversions', 'woocommerce', 'conversions_theme-one' )
		);
		$families = FrontEnd::get_instance()->css_split_families( $this->ids( [ 'popup' => [ 1 ], 'active' => [ 3, 2 ] ] ) );
		$this->assertSame( [ 'vc', 'popup' ], $families );
	}

	public function test_a_page_of_classic_designs_gets_the_base_only() {
		$this->set_settings( $this->known( 3, 'conversions', 'woocommerce', 'conversions_theme-one' ) );
		$this->assertSame( [], FrontEnd::get_instance()->css_split_families( $this->ids( [ 'active' => [ 3 ] ] ) ) );
	}

	public function test_an_unknown_type_or_an_id_added_later_keeps_the_full_stylesheet() {
		$this->set_settings(
			$this->known( 1, 'popup', 'popup_notification', 'popup_notification_theme-one' )
			+ $this->known( 4, 'inline', 'woo_inline', 'woo_inline_theme-one' )
		);
		$fe = FrontEnd::get_instance();
		$this->assertNull( $fe->css_split_families( $this->ids( [ 'popup' => [ 1 ], 'active' => [ 4 ] ] ) ), 'unknown type' );
		$this->assertNull( $fe->css_split_families( $this->ids( [ 'popup' => [ 1 ], 'active' => [ 99 ] ] ) ), 'ID nobody checked' );
		$this->assertNull( $fe->css_split_families( $this->ids( [ 'popup' => [ 1 ], 'extra' => 'not a list' ] ) ), 'group that is not a list' );
		$this->assertNull( $fe->css_split_families( 'not ids' ) );
	}

	public function test_posts_instead_of_ids_are_read_directly() {
		$post = [ 'nx_id' => 7, 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one' ];
		$this->assertSame( [ 'bar' ], FrontEnd::get_instance()->css_split_families( $this->ids( [ 'pressbar' => [ $post ] ] ) ) );
	}

	public function test_the_filter_turns_the_split_off() {
		$this->set_settings( $this->known( 3, 'conversions', 'woocommerce', 'conversions_theme-one' ) );
		add_filter( 'notificationx_frontend_css_split', '__return_false' );
		$this->assertNull( FrontEnd::get_instance()->css_split_families( $this->ids( [ 'active' => [ 3 ] ] ) ) );
	}

	public function test_the_builder_preview_keeps_the_full_stylesheet() {
		$this->set_settings( $this->known( 3, 'conversions', 'woocommerce', 'conversions_theme-one' ) );
		add_filter( 'nx_is_preview', '__return_true' );
		$this->assertTrue( Preview::get_instance()->is_preview() );
		$this->assertNull( FrontEnd::get_instance()->css_split_families( $this->ids( [ 'active' => [ 3 ] ] ) ) );
	}

	public function test_the_built_files_exist_in_load_order() {
		$this->assertSame( [ 'vc', 'bar', 'popup', 'exit-intent' ], array_keys( FrontEnd::CSS_FAMILIES ) );
		$this->assertFileExists( NOTIFICATIONX_ASSETS_PATH . 'public/css/frontend-base.css' );
		foreach ( FrontEnd::CSS_FAMILIES as $file ) {
			$this->assertFileExists( NOTIFICATIONX_ASSETS_PATH . $file );
			$this->assertStringContainsString( '.nx-style-probe{--nx-css-', file_get_contents( NOTIFICATIONX_ASSETS_PATH . $file ) );
		}
		// The base keeps the probe the runtime waits for before its first render.
		$base = file_get_contents( NOTIFICATIONX_ASSETS_PATH . 'public/css/frontend-base.css' );
		$this->assertStringContainsString( '--nx-frontend:1', $base );
		// The corner spacing of every notification container (legacy spacing)
		// starts _popup.scss but is not popup-only: it stays in the base.
		$this->assertStringContainsString( '.nx-container{margin-bottom:30px;margin-left:30px}', $base );
		$this->assertStringNotContainsString( '.nx-container{margin-bottom:30px;margin-left:30px}', file_get_contents( NOTIFICATIONX_ASSETS_PATH . 'public/css/frontend-popup.css' ) );
	}

	// The page itself.

	protected function notification( $data ) {
		$saved = PostType::get_instance()->save_post( array_merge( [ 'enabled' => true, 'title' => 'css split', 'position' => 'bottom_left', 'show_on' => 'everywhere' ], $data ) );
		$this->assertNotEmpty( $saved['nx_id'] );
		return (int) $saved['nx_id'];
	}

	protected function enqueue() {
		$this->go_to( home_url( '/' ) );
		FrontEnd::get_instance()->enqueue_scripts();
		return wp_styles();
	}

	public function test_a_page_with_a_bar_loads_the_base_and_the_bar() {
		$this->notification( [ 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one' ] );
		$styles = $this->enqueue();

		$this->assertStringEndsWith( 'public/css/frontend-base.css', $styles->registered['notificationx-public']->src );
		$this->assertTrue( wp_style_is( 'notificationx-public', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'notificationx-public-bar', 'enqueued' ) );
		$this->assertSame( [ 'notificationx-public' ], $styles->registered['notificationx-public-bar']->deps );
		foreach ( [ 'vc', 'popup', 'exit-intent' ] as $family ) {
			$this->assertFalse( wp_style_is( 'notificationx-public-' . $family, 'enqueued' ), $family );
		}

		// The runtime gets every family's URL.
		$data = FrontEnd::get_instance()->get_localize_data( [] );
		$this->assertSame( [ 'vc', 'bar', 'popup', 'exit-intent' ], array_keys( $data['css_split'] ) );
		$this->assertStringContainsString( 'frontend-popup.css', $data['css_split']['popup'] );

		// Kept out of CSS optimizers and deferred, like notificationx-public (#179).
		$tag = FrontEnd::get_instance()->non_blocking_style_tag( "<link rel='stylesheet' id='notificationx-public-bar-css' href='x.css' media='all' />\n", 'notificationx-public-bar' );
		$this->assertStringContainsString( 'data-no-optimize="1"', $tag );
		$this->assertStringContainsString( "media='print'", $tag );
	}

	public function test_the_custom_css_field_goes_after_the_last_family() {
		$this->notification( [ 'type' => 'popup', 'source' => 'popup_notification', 'themes' => 'popup_notification_theme-one', 'add_custom_css' => '.nx-qa-custom{color:red}' ] );
		$this->notification( [ 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one' ] );
		$styles = $this->enqueue();
		$this->assertTrue( wp_style_is( 'notificationx-public-popup', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'notificationx-public-bar', 'enqueued' ) );
		$this->assertStringContainsString( '.nx-qa-custom', implode( '', (array) $styles->get_data( 'notificationx-public-popup', 'after' ) ), 'popup is the last family in load order' );
		$this->assertEmpty( $styles->get_data( 'notificationx-public', 'after' ) );
	}

	public function test_without_the_split_the_page_loads_frontend_css_as_before() {
		add_filter( 'notificationx_frontend_css_split', '__return_false' );
		$this->notification( [ 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one', 'add_custom_css' => '.nx-qa-custom{color:red}' ] );
		$styles = $this->enqueue();
		$this->assertStringEndsWith( 'public/css/frontend.css', $styles->registered['notificationx-public']->src );
		$this->assertFalse( wp_style_is( 'notificationx-public-bar', 'registered' ) );
		$this->assertArrayNotHasKey( 'css_split', FrontEnd::get_instance()->get_localize_data( [] ) );
		$this->assertStringContainsString( '.nx-qa-custom', implode( '', (array) $styles->get_data( 'notificationx-public', 'after' ) ) );
	}

	public function test_an_id_a_filter_adds_keeps_frontend_css() {
		$this->notification( [ 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one' ] );
		add_filter(
			'get_notifications_ids',
			function ( $ids ) {
				$ids['active'][] = 987654;
				$ids['total']++;
				return $ids;
			}
		);
		$styles = $this->enqueue();
		$this->assertStringEndsWith( 'public/css/frontend.css', $styles->registered['notificationx-public']->src );
	}
}
