<?php
/**
 * Tests for what the front end loads only when a notification on the page uses
 * it: FontAwesome (FrontEnd::uses_fontawesome()) and the type scripts.
 *
 * @package Notificationx
 */

use NotificationX\FrontEnd\FrontEnd;

class Test_FrontEnd_Loads_What_Is_Used extends WP_UnitTestCase {

	private function settings( $extra = array() ) {
		return array_merge(
			array(
				'nx_id'  => 1,
				'type'   => 'conversions',
				'source' => 'edd',
				'themes' => 'conversions_theme-one',
			),
			$extra
		);
	}

	public function tearDown(): void {
		wp_dequeue_style( 'notificationx-fontawesome-4' );
		remove_all_filters( 'notificationx_load_fontawesome' );
		parent::tearDown();
	}

	public function test_a_design_without_an_icon_does_not_use_fontawesome() {
		$this->assertFalse( FrontEnd::uses_fontawesome( $this->settings() ) );
		$this->assertFalse( FrontEnd::uses_fontawesome( $this->settings( array( 'type' => 'notification_bar', 'source' => 'press_bar', 'themes' => 'press_bar_theme-one' ) ) ) );
		// The mobile design counts only while the mobile layout is on.
		$this->assertFalse( FrontEnd::uses_fontawesome( $this->settings( array( 'is_mobile_responsive' => false, 'responsive_themes' => 'conversions_res-theme-nine' ) ) ) );
	}

	/**
	 * Every selector that draws a FontAwesome glyph must be covered.
	 */
	public function test_every_theme_with_a_fontawesome_rule_uses_it() {
		$css = file_get_contents( NOTIFICATIONX_PATH . 'assets/public/css/frontend.css' );
		$this->assertGreaterThan( 5, preg_match_all( '/([^{}]+)\{[^{}]*FontAwesome[^{}]*\}/', $css, $rules ) );
		foreach ( explode( ',', implode( ',', $rules[1] ) ) as $selector ) {
			$this->assertSame( 1, preg_match( '/\.themes-([\w-]+)/', $selector, $theme ), $selector );
			$settings = false !== strpos( $theme[1], 'res-theme' )
				? array( 'is_mobile_responsive' => true, 'responsive_themes' => $theme[1] )
				: array( 'themes' => $theme[1] );
			$this->assertTrue( FrontEnd::uses_fontawesome( $this->settings( $settings ) ), $theme[1] );
		}
	}

	public function data_uses() {
		return array(
			'class in the content'   => array( array( 'press_content' => '<i class="fa fa-bell"></i> Sale' ) ),
			'custom css'             => array( array( 'add_custom_css' => '.x:before { font-family: FontAwesome; }' ) ),
			'pro design'             => array( array( 'themes' => 'woocommerce_sales_conv-theme-six' ) ),
			'elementor design'       => array( array( 'elementor_id' => 12 ) ),
			'block editor design'    => array( array( 'gutenberg_id' => 12 ) ),
			'a type not known here'  => array( array( 'type' => 'some_addon' ) ),
		);
	}

	/**
	 * @dataProvider data_uses
	 */
	public function test_uses_fontawesome( $extra ) {
		$this->assertTrue( FrontEnd::uses_fontawesome( $this->settings( $extra ) ) );
	}

	public function test_the_filter_gets_the_result_and_decides() {
		$front = FrontEnd::get_instance();
		$this->assertArrayNotHasKey( 'notificationx-fontawesome-4', $front->get_external_styles( false, false ) );
		$this->assertArrayHasKey( 'notificationx-open-sans', $front->get_external_styles( false, false ) );
		// Callers that do not know the page's notifications, and embeds.
		$this->assertArrayHasKey( 'notificationx-fontawesome-4', $front->get_external_styles() );
		$this->assertArrayHasKey( 'notificationx-fontawesome-4', $front->get_external_styles( true ) );
		add_filter( 'notificationx_load_fontawesome', '__return_true' );
		$this->assertArrayHasKey( 'notificationx-fontawesome-4', $front->get_external_styles( false, false ) );
	}

	public function test_the_runtime_gets_the_url_only_when_the_page_has_no_fontawesome() {
		$front = FrontEnd::get_instance();
		$data  = $front->get_localize_data( array() );
		$this->assertStringContainsString( 'font-awesome.min.css?ver=', $data['fontawesome'] );
		$this->assertArrayNotHasKey( 'fontawesome', $front->get_localize_data( array( 'cross' => true ) ) );

		$front->enqueue_external_styles();
		$this->assertArrayNotHasKey( 'fontawesome', $front->get_localize_data( array() ) );
		wp_dequeue_style( 'notificationx-fontawesome-4' );

		add_filter( 'notificationx_load_fontawesome', '__return_false' );
		$this->assertArrayNotHasKey( 'fontawesome', $front->get_localize_data( array() ) );
	}

	public function test_type_scripts_are_built() {
		$runtime = file_get_contents( NOTIFICATIONX_PATH . 'assets/public/js/frontend.js' );
		foreach ( FrontEnd::TYPE_SCRIPTS as $file ) {
			$this->assertFileExists( NOTIFICATIONX_PATH . 'assets/' . $file );
			$this->assertStringContainsString( $file . '?ver=', $runtime );
		}
	}

	public function test_translations_of_the_type_scripts_reach_the_runtime() {
		$json = function ( $messages ) {
			return wp_json_encode( array( 'domain' => 'messages', 'locale_data' => array( 'messages' => array( '' => array( 'lang' => 'xx' ) ) + $messages ) ) );
		};
		$files = array(
			'notificationx-public'       => $json( array( 'Close' => array( 'Main' ) ) ),
			'notificationx-public-gdpr'  => $json( array( 'Close' => array( 'Other' ), 'Always active' => array( 'GDPR' ) ) ),
			'notificationx-public-popup' => $json( array( 'Send' => array( 'Popup' ) ) ),
		);
		$pre   = function ( $value, $file, $handle ) use ( $files ) {
			return isset( $files[ $handle ] ) ? $files[ $handle ] : false;
		};
		if ( ! wp_script_is( 'notificationx-public', 'registered' ) ) {
			wp_register_script( 'notificationx-public', NOTIFICATIONX_ASSETS . 'public/js/frontend.js', array(), '1', true );
		}
		add_filter( 'pre_load_script_translations', $pre, 10, 3 );
		$data     = FrontEnd::get_instance()->get_localize_data( array() );
		$messages = json_decode( $data['localeData'], true )['locale_data']['messages'];
		$this->assertSame( array( 'Main' ), $messages['Close'] );
		$this->assertSame( array( 'GDPR' ), $messages['Always active'] );
		$this->assertSame( array( 'Popup' ), $messages['Send'] );

		// The runtime's own file has none.
		unset( $files['notificationx-public'] );
		remove_filter( 'pre_load_script_translations', $pre, 10 );
		$pre = function ( $value, $file, $handle ) use ( $files ) {
			return isset( $files[ $handle ] ) ? $files[ $handle ] : false;
		};
		add_filter( 'pre_load_script_translations', $pre, 10, 3 );
		$data = FrontEnd::get_instance()->get_localize_data( array() );
		remove_filter( 'pre_load_script_translations', $pre, 10 );
		$this->assertArrayHasKey( 'Send', json_decode( $data['localeData'], true )['locale_data']['messages'] );
	}
}
