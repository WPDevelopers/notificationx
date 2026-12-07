<?php
/**
 * Core installer (`/core-install` and the admin-ajax installer): install and
 * activate permissions are checked on the server, and only the plugins the
 * admin screens use can be installed or activated.
 *
 * Nothing is downloaded: `plugins_api` is stubbed. Activation uses a
 * throw-away, header-only plugin that is removed after each test.
 *
 * @package NotificationX
 */

use NotificationX\Core\REST;
use NotificationX\CoreInstaller;

class Test_Core_Install_Permission extends WP_UnitTestCase {

	const ROUTE   = '/notificationx/v1/core-install';
	const DUMMY   = 'nx-test-core-install';
	const MISSING = 'nx-test-core-missing';

	protected $api_calls = 0;
	protected $active;
	protected $dummy_dir;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();

		$this->active    = get_option( 'active_plugins', array() );
		$this->api_calls = 0;
		add_filter( 'nx_core_install_plugins', array( $this, 'allow_test_plugins' ) );
		add_filter( 'plugins_api', array( $this, 'no_download' ), 10, 3 );

		// A header-only plugin, so activation has a real file to load.
		$this->dummy_dir = WP_PLUGIN_DIR . '/' . self::DUMMY;
		wp_mkdir_p( $this->dummy_dir );
		file_put_contents( $this->dummy_dir . '/' . self::DUMMY . '.php', "<?php\n/*\n * Plugin Name: NX test core install\n */\n" );
		wp_cache_delete( 'plugins', 'plugins' );
	}

	public function tear_down() {
		update_option( 'active_plugins', $this->active );
		$file = $this->dummy_dir . '/' . self::DUMMY . '.php';
		if ( is_file( $file ) ) {
			unlink( $file );
		}
		if ( is_dir( $this->dummy_dir ) ) {
			rmdir( $this->dummy_dir );
		}
		wp_cache_delete( 'plugins', 'plugins' );
		remove_filter( 'nx_core_install_plugins', array( $this, 'allow_test_plugins' ) );
		remove_filter( 'plugins_api', array( $this, 'no_download' ), 10 );
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	public function allow_test_plugins( $plugins ) {
		$plugins[ self::DUMMY ]   = self::DUMMY . '.php';
		$plugins[ self::MISSING ] = self::MISSING . '.php';
		return $plugins;
	}

	public function no_download( $result, $action, $args ) {
		++$this->api_calls;
		return new WP_Error( 'nx_test_no_download', 'No download in tests.' );
	}

	// ------------------------------------------------------------------ helpers

	protected function installed( $extra = array() ) {
		return array_merge( array( 'slug' => self::DUMMY, 'file' => self::DUMMY . '.php' ), $extra );
	}

	protected function missing( $extra = array() ) {
		return array_merge( array( 'slug' => self::MISSING, 'file' => self::MISSING . '.php' ), $extra );
	}

	protected function post( $params ) {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	protected function is_active() {
		return in_array( self::DUMMY . '/' . self::DUMMY . '.php', (array) get_option( 'active_plugins', array() ), true );
	}

	protected function deactivate() {
		update_option( 'active_plugins', $this->active );
	}

	/** A user with one role and, optionally, single extra capabilities. */
	protected function login( $role, $caps = array() ) {
		$user = new WP_User( self::factory()->user->create( array( 'role' => $role ) ) );
		foreach ( $caps as $cap ) {
			$user->add_cap( $cap );
		}
		wp_set_current_user( $user->ID );
		return $user;
	}

	/** Every way the screens (or anyone) might send `is_installed`. */
	protected function is_installed_values() {
		return array( 'missing', 0, 1, '0', '1', true, false );
	}

	protected function with_is_installed( $params, $value ) {
		if ( 'missing' !== $value ) {
			$params['is_installed'] = $value;
		}
		return $params;
	}

	protected function assert_nothing_happened( $response, $status, $label ) {
		$this->assertSame( $status, $response->get_status(), $label );
		$this->assertFalse( $this->is_active(), $label . ': not activated' );
		$this->assertSame( 0, $this->api_calls, $label . ': nothing downloaded' );
	}

	// ------------------------------------------------------------------ refused

	public function test_roles_below_administrator_are_refused() {
		foreach ( array( 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
			$this->login( $role );
			foreach ( $this->is_installed_values() as $value ) {
				$this->assert_nothing_happened( $this->post( $this->with_is_installed( $this->installed(), $value ) ), 403, "$role installed" );
				$this->assert_nothing_happened( $this->post( $this->with_is_installed( $this->missing(), $value ) ), 403, "$role missing" );
			}
		}

		$this->login( 'subscriber', array( 'read_notificationx', 'edit_notificationx' ) );
		$this->assert_nothing_happened( $this->post( $this->installed( array( 'is_installed' => true ) ) ), 403, 'NotificationX-only user' );

		wp_set_current_user( 0 );
		$this->assert_nothing_happened( $this->post( $this->installed( array( 'is_installed' => true ) ) ), 401, 'logged out' );
	}

	public function test_a_user_who_can_only_activate_cannot_install() {
		$this->login( 'subscriber', array( 'activate_plugins' ) );
		foreach ( $this->is_installed_values() as $value ) {
			$response = $this->post( $this->with_is_installed( $this->missing(), $value ) );
			$this->assert_nothing_happened( $response, 403, 'activate-only, missing, is_installed=' . wp_json_encode( $value ) );
			$this->assertSame( 'nx_plugin_no_permission', $response->as_error()->get_error_code() );
		}
	}

	public function test_a_user_who_can_only_install_cannot_install_or_activate() {
		$this->login( 'subscriber', array( 'install_plugins' ) );
		foreach ( $this->is_installed_values() as $value ) {
			$this->assert_nothing_happened( $this->post( $this->with_is_installed( $this->installed(), $value ) ), 403, 'install-only, installed, ' . wp_json_encode( $value ) );
			$this->assert_nothing_happened( $this->post( $this->with_is_installed( $this->missing(), $value ) ), 403, 'install-only, missing, ' . wp_json_encode( $value ) );
		}
	}

	public function test_nothing_is_installed_when_file_changes_are_switched_off() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'file_mod_allowed', '__return_false' );
		foreach ( $this->is_installed_values() as $value ) {
			$response = $this->post( $this->with_is_installed( $this->missing(), $value ) );
			$this->assert_nothing_happened( $response, 403, 'file changes off, ' . wp_json_encode( $value ) );
		}
		remove_filter( 'file_mod_allowed', '__return_false' );
	}

	public function test_only_the_allowed_plugins_can_be_installed_or_activated() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		remove_filter( 'nx_core_install_plugins', array( $this, 'allow_test_plugins' ) );

		$this->assertSame(
			array(
				'elementor'        => 'elementor.php',
				'essential-blocks' => 'essential-blocks.php',
			),
			CoreInstaller::allowed_plugins()
		);

		// The test plugin is installed, but not on the list.
		$response = $this->post( $this->installed( array( 'is_installed' => true ) ) );
		$this->assert_nothing_happened( $response, 400, 'not on the list' );
		$this->assertSame( 'nx_plugin_not_allowed', $response->as_error()->get_error_code() );

		add_filter( 'nx_core_install_plugins', array( $this, 'allow_test_plugins' ) );
		$bad = array(
			'file of another plugin' => array( 'slug' => self::DUMMY, 'file' => 'other.php' ),
			'parent folder in slug'  => array( 'slug' => '../' . self::DUMMY, 'file' => self::DUMMY . '.php' ),
			'folder in file'         => array( 'slug' => self::DUMMY, 'file' => '../' . self::DUMMY . '.php' ),
			'upper-case slug'        => array( 'slug' => strtoupper( self::DUMMY ), 'file' => self::DUMMY . '.php' ),
			'no slug or file'        => array(),
			'arrays'                 => array( 'slug' => array( self::DUMMY ), 'file' => array( 'x' ) ),
		);
		foreach ( $bad as $label => $params ) {
			$this->assert_nothing_happened( $this->post( array_merge( $params, array( 'is_installed' => true ) ) ), 400, $label );
		}
	}

	public function test_the_shared_permission_check_ignores_is_installed() {
		$rest  = REST::get_instance();
		$check = function () use ( $rest ) {
			$results = array();
			foreach ( $this->is_installed_values() as $value ) {
				$request = new WP_REST_Request( 'POST', '/notificationx/v1/anything' );
				if ( 'missing' !== $value ) {
					$request->set_param( 'is_installed', $value );
				}
				$results[] = $rest->activate_plugin_permission( $request );
			}
			return array_unique( $results );
		};

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( true ), $check() );
		$this->login( 'subscriber', array( 'activate_plugins' ) );
		$this->assertSame( array( false ), $check() );
		$this->login( 'subscriber', array( 'install_plugins' ) );
		$this->assertSame( array( false ), $check() );
	}

	// ------------------------------------------------------------------ allowed

	public function test_an_administrator_activates_an_installed_plugin() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( $this->is_installed_values() as $value ) {
			$response = $this->post( $this->with_is_installed( $this->installed(), $value ) );
			$this->assertSame( 200, $response->get_status() );
			$this->assertTrue( $response->get_data(), 'The route answers true once the plugin is active.' );
			$this->assertTrue( $this->is_active() );
			// Already active: still true.
			$this->assertTrue( $this->post( $this->installed() )->get_data() );
			$this->deactivate();
		}
		$this->assertSame( 0, $this->api_calls );
	}

	public function test_an_administrator_reaches_the_download_for_a_missing_plugin() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->post( $this->missing( array( 'is_installed' => false ) ) );

		$this->assertSame( 1, $this->api_calls, 'The download was attempted.' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data(), 'A failed install answers false, as before.' );
	}

	public function test_a_user_who_can_only_activate_can_still_activate_an_installed_plugin() {
		$this->login( 'subscriber', array( 'activate_plugins' ) );
		foreach ( $this->is_installed_values() as $value ) {
			$response = $this->post( $this->with_is_installed( $this->installed(), $value ) );
			$this->assertTrue( $response->get_data(), 'is_installed=' . wp_json_encode( $value ) );
			$this->assertTrue( $this->is_active() );
			$this->deactivate();
		}
		$this->assertSame( 0, $this->api_calls );
	}

	public function test_activating_is_allowed_when_file_changes_are_switched_off() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'file_mod_allowed', '__return_false' );
		$this->assertTrue( $this->post( $this->installed( array( 'is_installed' => true ) ) )->get_data() );
		$this->assertTrue( $this->is_active() );
		remove_filter( 'file_mod_allowed', '__return_false' );
	}

	public function test_the_admin_ajax_installer_uses_the_same_checks() {
		$installer = CoreInstaller::get_instance();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		remove_filter( 'nx_core_install_plugins', array( $this, 'allow_test_plugins' ) );
		$this->assertSame( 'nx_plugin_not_allowed', $installer->install_allowed_plugin( self::DUMMY, self::DUMMY . '.php' )->get_error_code() );
		add_filter( 'nx_core_install_plugins', array( $this, 'allow_test_plugins' ) );

		add_filter( 'file_mod_allowed', '__return_false' );
		$this->assertSame( 'nx_plugin_no_permission', $installer->install_allowed_plugin( self::MISSING, self::MISSING . '.php' )->get_error_code() );
		remove_filter( 'file_mod_allowed', '__return_false' );
		$this->assertSame( 0, $this->api_calls );
		$this->assertFalse( $this->is_active() );

		$this->assertTrue( $installer->install_allowed_plugin( self::DUMMY, self::DUMMY . '.php' ) );
		$this->assertTrue( $this->is_active() );
	}
}
