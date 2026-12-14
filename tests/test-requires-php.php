<?php
/**
 * The declared minimum PHP version (#197).
 *
 * WordPress uses "Requires PHP" from the plugin header and the readme to refuse
 * activation on an older PHP with its own notice. The declared value must be
 * the same in both places, and equal to REQUIRES_PHP below: the minimum the
 * shipped code needs (a trailing comma in a function call in
 * ExitIntentNotification::doc() is a parse error on any older PHP).
 *
 * The lint below parses every shipped plugin file with the PHP running the
 * suite. It does not prove that the code parses on an older PHP.
 *
 * @package NotificationX
 */

class Test_Requires_Php extends WP_UnitTestCase {

	const REQUIRES_PHP = '7.3';

	protected function plugin_dir() {
		return dirname( __DIR__ );
	}

	/**
	 * Shipped PHP files of the plugin itself: without tests, tooling,
	 * sources that are not in the release, and bundled libraries (vendor).
	 */
	protected function shipped_php_files() {
		$dir   = $this->plugin_dir();
		$files = array();
		$skip  = '#^(tests|bin|node_modules|nxdev|docs|vendor|\.[^/]+)/#';
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$rel = substr( $file->getPathname(), strlen( $dir ) + 1 );
			if ( '.php' === substr( $rel, -4 ) && ! preg_match( $skip, $rel ) ) {
				$files[] = $rel;
			}
		}
		sort( $files );
		return $files;
	}

	public function test_readme_and_plugin_header_declare_the_minimum_php() {
		$readme = file_get_contents( $this->plugin_dir() . '/README.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
		$this->assertSame( 1, preg_match( '/^Requires PHP:\s*(\S+)\s*$/mi', $readme, $m ), 'README.txt declares "Requires PHP".' );

		$header = get_file_data( $this->plugin_dir() . '/notificationx.php', array( 'RequiresPHP' => 'Requires PHP' ) );

		$this->assertSame( self::REQUIRES_PHP, $m[1], 'README.txt' );
		$this->assertSame( self::REQUIRES_PHP, $header['RequiresPHP'], 'notificationx.php header' );
		$this->assertSame( self::REQUIRES_PHP, NOTIFICATIONX_MIN_PHP, 'NOTIFICATIONX_MIN_PHP, the value the guard in notificationx.php uses' );
	}

	/**
	 * Every shipped plugin file parses on the PHP running this test.
	 */
	public function test_every_shipped_php_file_parses() {
		$files = $this->shipped_php_files();
		$this->assertGreaterThan( 100, count( $files ), 'The plugin files were found.' );

		$errors = array();
		foreach ( $files as $rel ) {
			$code = file_get_contents( $this->plugin_dir() . '/' . $rel ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
			try {
				token_get_all( $code, TOKEN_PARSE );
			} catch ( \CompileError $e ) { // Includes ParseError.
				$errors[] = $rel . ':' . $e->getLine() . ' ' . $e->getMessage();
			}
		}
		$this->assertSame( array(), $errors, 'Parse errors on PHP ' . PHP_VERSION );
	}
}
