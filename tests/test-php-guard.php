<?php
/**
 * PHP version guard at the top of notificationx.php (#197).
 *
 * On a PHP older than NOTIFICATIONX_MIN_PHP the main file must load nothing
 * (no Composer, no plugin class, no Pro), add only the admin notice and
 * return, so the plugin pauses instead of stopping the site with a critical
 * error, and runs again by itself after a PHP upgrade.
 *
 * The suite runs on a supported PHP, so the older PHP is simulated: the main
 * file is loaded in a separate PHP process (tests/php-guard/runner.php) with
 * NOTIFICATIONX_TEST_PHP_VERSION set and a few stub WordPress functions.
 *
 * @package NotificationX
 */

class Test_Php_Guard extends WP_UnitTestCase {

	protected function main_file() {
		return dirname( __DIR__ ) . '/notificationx.php';
	}

	protected function pro_main_file() {
		return dirname( dirname( __DIR__ ) ) . '/notificationx-pro/notificationx-pro.php';
	}

	/**
	 * Load plugin main files in a separate PHP process on a simulated PHP.
	 *
	 * @param array $cfg files, php, active, plugins, caps, network.
	 * @return array Runner output. The plugin files must raise no PHP warning,
	 *               notice or deprecation.
	 */
	protected function run_guard( $cfg ) {
		$cfg += array(
			'active'  => array( 'notificationx/notificationx.php' ),
			'plugins' => array(),
			'caps'    => array( 'activate_plugins' ),
			'network' => false,
		);
		if ( ! function_exists( 'proc_open' ) || 'cli' !== PHP_SAPI || false !== stripos( basename( PHP_BINARY ), 'phpdbg' ) ) {
			$this->fail( 'The PHP guard tests run the main file in a separate PHP process: they need proc_open and the PHP command-line binary (PHP_BINARY). Without them the guard is not tested.' );
		}
		$cmd  = array( PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', '-d', 'auto_prepend_file=', __DIR__ . '/php-guard/runner.php', base64_encode( wp_json_encode( $cfg ) ) );
		$cmd  = implode( ' ', array_map( 'escapeshellarg', $cmd ) );
		$proc = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- separate process on purpose.
		$out  = stream_get_contents( $pipes[1] );
		$err  = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $proc );
		$result = json_decode( (string) $out, true );
		$this->assertIsArray( $result, 'Runner output: ' . $out . ' ' . $err );
		$this->assertSame( array(), $result['errors'], 'No PHP warning, notice or deprecation while paused.' );
		return $result;
	}

	public function test_versions_below_the_minimum_are_not_supported() {
		foreach ( array( '5.3.29', '5.6.40', '7.0.33', '7.2.34', '7.2.99' ) as $version ) {
			$this->assertFalse( notificationx_php_is_supported( $version ), $version );
		}
		foreach ( array( '7.3', '7.3.0', '7.4.33', '8.2.30', PHP_VERSION ) as $version ) {
			$this->assertTrue( notificationx_php_is_supported( $version ), $version );
		}
		$this->assertTrue( notificationx_php_is_supported(), 'The suite runs on a supported PHP.' );
	}

	public function test_the_plugin_runs_on_a_supported_php() {
		$this->assertTrue( class_exists( 'NotificationX\NotificationX', false ) );
		$this->assertFalse( has_action( 'admin_notices', 'notificationx_php_version_notice' ) );
		$this->assertFalse( has_action( 'network_admin_notices', 'notificationx_php_version_notice' ) );
	}

	public function test_the_notice_is_for_users_who_can_manage_plugins_only() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		ob_start();
		notificationx_php_version_notice();
		$this->assertSame( '', ob_get_clean() );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		ob_start();
		notificationx_php_version_notice();
		$html = ob_get_clean();
		$this->assertStringStartsWith( '<div class="notice notice-error"><p>NotificationX is not running: this site uses PHP ' . PHP_VERSION, $html );
		$this->assertStringContainsString( 'needs PHP ' . NOTIFICATIONX_MIN_PHP . ' or newer. It will work again by itself once PHP is upgraded.</p></div>', $html );
	}

	/**
	 * Free alone on PHP 7.2 and 5.6: nothing loads, only the notice is added.
	 */
	public function test_on_an_older_php_the_main_file_loads_nothing_and_adds_only_the_notice() {
		foreach ( array( '7.2.34', '5.6.40' ) as $php ) {
			$r = $this->run_guard( array( 'files' => array( $this->main_file() ), 'php' => $php ) );

			$this->assertSame( array( realpath( $this->main_file() ) ), array_map( 'realpath', $r['loaded'] ), "$php: no other file (no Composer)" );
			$this->assertSame( array(), $r['classes'], "$php: no plugin class" );
			$this->assertSame( array( 'NOTIFICATIONX_MIN_PHP', 'NOTIFICATIONX_TEST_PHP_VERSION' ), $r['constants'], "$php: no plugin constants" );
			$this->assertSame( array( 'admin_notices:notificationx_php_version_notice', 'network_admin_notices:notificationx_php_version_notice' ), $r['hooks'], "$php: only the notice" );
			$this->assertSame( array( 'add_shortcode:notificationx_inline:__return_empty_string' ), $r['calls'], "$php: the shortcode prints nothing; no activation hook, never deactivate_plugins" );
			$this->assertSame(
				'<div class="notice notice-error"><p>NotificationX is not running: this site uses PHP ' . $php . ', and NotificationX needs PHP ' . NOTIFICATIONX_MIN_PHP . ' or newer. It will work again by itself once PHP is upgraded.</p></div>',
				$r['notices'],
				"$php: notice"
			);
		}
	}

	public function test_on_an_older_php_the_notice_is_hidden_from_other_users_and_escaped() {
		$r = $this->run_guard( array( 'files' => array( $this->main_file() ), 'php' => '7.2.34', 'caps' => array( 'read' ) ) );
		$this->assertSame( '', $r['notices'], 'No notice without the capability.' );

		$r = $this->run_guard( array( 'files' => array( $this->main_file() ), 'php' => '7.2.34', 'network' => true, 'caps' => array( 'manage_network_plugins' ) ) );
		$this->assertStringContainsString( 'notice-error', $r['notices'], 'Network admin sees it with manage_network_plugins.' );

		$r = $this->run_guard( array( 'files' => array( $this->main_file() ), 'php' => '7.2.34', 'multisite' => true, 'caps' => array( 'activate_plugins' ) ) );
		$this->assertSame( '', $r['notices'], 'On multisite a site admin does not see it: PHP is the network\'s.' );

		$r = $this->run_guard( array( 'files' => array( $this->main_file() ), 'php' => '7.2<b>x</b>' ) );
		$this->assertStringContainsString( 'PHP 7.2&lt;b&gt;x&lt;/b&gt;,', $r['notices'] );
	}

	/**
	 * With Pro active, Free on an older PHP returns before the code that loads
	 * Pro's main file (free loads it itself on a supported PHP): only its own
	 * notice and shortcode are added. Runs with or without a Pro checkout;
	 * with one, it also shows that Pro's file is not loaded.
	 */
	public function test_on_an_older_php_free_with_pro_active_adds_only_its_notice() {
		$r = $this->run_guard(
			array(
				'files'  => array( $this->main_file() ),
				'php'    => '7.0.33',
				'active' => array( 'notificationx-pro/notificationx-pro.php', 'notificationx/notificationx.php' ),
			)
		);
		$this->assertSame( array(), $r['classes'] );
		$this->assertSame( array( 'admin_notices:notificationx_php_version_notice', 'network_admin_notices:notificationx_php_version_notice' ), $r['hooks'] );
		$this->assertSame( array( 'add_shortcode:notificationx_inline:__return_empty_string' ), $r['calls'] );
		if ( file_exists( $this->pro_main_file() ) ) {
			$this->assertSame( array( realpath( $this->main_file() ) ), array_map( 'realpath', $r['loaded'] ), 'Pro\'s main file is not loaded.' );
		}
	}

	/**
	 * Newer constructs that must not appear in the main file, so that it parses
	 * on an old PHP and its guard can run there. A short text check on the code
	 * without comments, not a parser: the real check is php -l on PHP 5.6, 7.0
	 * and 7.2 in the Docker run of the guard cases.
	 *
	 * @return array Name => pattern.
	 */
	public static function forbidden_constructs() {
		return array(
			'namespace'                => '/^\s*namespace\s/m',
			'short array'              => '/(=|=>|\(|,|return|\[)\s*\[/',
			'?? (null coalescing)'     => '/\?\?/',
			'return type'              => '/\bfunction\b[^{;]*\)\s*:/',
			'arrow function'           => '/\bfn\s*\(/',
			'trailing comma before )'  => '/,\s*\)/',
			'catch without a variable' => '/\bcatch\s*\([^$)]*\)/',
		);
	}

	/**
	 * @param string $code PHP code.
	 * @return string[] "name" for each forbidden construct found.
	 */
	public static function find_forbidden( $code ) {
		$plain = '';
		foreach ( token_get_all( $code ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$plain .= is_array( $token ) ? $token[1] : $token;
		}
		$found = array();
		foreach ( self::forbidden_constructs() as $name => $pattern ) {
			if ( preg_match( $pattern, $plain ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	public function test_the_main_file_has_none_of_the_forbidden_constructs() {
		$code = file_get_contents( $this->main_file() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
		$this->assertSame( array(), self::find_forbidden( $code ) );
	}

	public function test_each_forbidden_construct_is_found() {
		$samples = array(
			'namespace'                => 'namespace Foo;',
			'short array'              => '$a = [ 1 ];',
			'?? (null coalescing)'     => '$a = $b ?? 1;',
			'return type'              => 'function f( $a ): bool { return true; }',
			'arrow function'           => '$f = fn( $x ) => $x;',
			'trailing comma before )'  => 'f( $a, );',
			'catch without a variable' => 'try { f(); } catch ( Exception ) { g(); }',
		);
		foreach ( $samples as $name => $code ) {
			$this->assertSame( array( $name ), self::find_forbidden( "<?php\n" . $code ), $name );
		}
		$this->assertSame( array(), self::find_forbidden( "<?php\n" . '$a = array( 1 ); $b = $a[0]; $c = $b ? f() : g(); try { f(); } catch ( Exception $e ) { g(); } // ?? [ ] fn(' ) );
	}
}
