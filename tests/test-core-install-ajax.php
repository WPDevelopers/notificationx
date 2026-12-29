<?php
/**
 * The admin-ajax core installer goes through the same server-side checks as
 * `/core-install`: only the plugins the admin screens use, and installing
 * needs install rights with file changes allowed. Nothing is downloaded.
 *
 * @package NotificationX
 */

use NotificationX\CoreInstaller;

/**
 * @group ajax
 */
class Test_Core_Install_Ajax extends WP_Ajax_UnitTestCase {

	const ACTION  = 'wpdeveloper_upsale_core_install_notificationx';
	const MISSING = 'nx-test-core-missing';

	protected $api_calls = 0;

	public function set_up() {
		parent::set_up();
		$this->api_calls = 0;
		add_filter(
			'nx_core_install_plugins',
			function ( $plugins ) {
				$plugins[ self::MISSING ] = self::MISSING . '.php';
				return $plugins;
			}
		);
		add_filter(
			'plugins_api',
			function () {
				++$this->api_calls;
				return new WP_Error( 'nx_test_no_download', 'No download in tests.' );
			}
		);
		$this->_setRole( 'administrator' );
		CoreInstaller::get_instance()->init_hooks();
	}

	protected function call( $slug, $file ) {
		$_POST['_wpnonce'] = wp_create_nonce( self::ACTION );
		$_POST['slug']     = $slug;
		$_POST['file']     = $file;
		try {
			$this->_handleAjax( self::ACTION );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		$response              = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return $response;
	}

	public function test_a_plugin_that_is_not_on_the_list_is_refused() {
		$response = $this->call( 'hello-dolly', 'hello.php' );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'This plugin can\'t be installed from here.', $response['data'] );
		$this->assertSame( 0, $this->api_calls );
	}

	public function test_nothing_is_installed_when_file_changes_are_switched_off() {
		add_filter( 'file_mod_allowed', '__return_false' );
		$response = $this->call( self::MISSING, self::MISSING . '.php' );
		remove_filter( 'file_mod_allowed', '__return_false' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You don\'t have permission to install or activate this plugin.', $response['data'] );
		$this->assertSame( 0, $this->api_calls );
	}

	public function test_manage_options_alone_is_not_enough() {
		// Like a multisite site admin without the network Plugins menu.
		$remove = function ( $caps ) {
			$caps['activate_plugins'] = false;
			$caps['install_plugins']  = false;
			return $caps;
		};
		add_filter( 'user_has_cap', $remove );
		$this->assertTrue( current_user_can( 'manage_options' ) );
		$response = $this->call( self::MISSING, self::MISSING . '.php' );
		remove_filter( 'user_has_cap', $remove );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You don\'t have permission to install or activate this plugin.', $response['data'] );
		$this->assertSame( 0, $this->api_calls );
	}

	public function test_an_administrator_reaches_the_download_for_an_allowed_plugin() {
		$response = $this->call( self::MISSING, self::MISSING . '.php' );

		$this->assertFalse( $response['success'], 'The stubbed download fails.' );
		$this->assertSame( 1, $this->api_calls );
	}
}
