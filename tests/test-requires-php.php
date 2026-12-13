<?php
/**
 * The declared minimum PHP version (#197).
 *
 * WordPress uses "Requires PHP" from the plugin header and the readme to refuse
 * activation on an older PHP with its own notice. The declared value must be
 * the same in both places, and no shipped PHP file may use syntax that needs a
 * newer PHP than declared, or activation ends in a parse error instead.
 *
 * @package NotificationX
 */

class Test_Requires_Php extends WP_UnitTestCase {

	/**
	 * Syntax checked by the scan, with the PHP version that introduced it.
	 * Only syntax newer than the version the plugin declares can break it.
	 */
	const SYNTAX = array(
		'arrow function'            => '7.4',
		'??= operator'              => '7.4',
		'typed property'            => '7.4',
		'numeric literal separator' => '7.4',
		'?-> operator'              => '8.0',
		'match expression'          => '8.0',
		'enum'                      => '8.1',
		'readonly'                  => '8.1',
	);

	protected function plugin_dir() {
		return dirname( __DIR__ );
	}

	protected function readme_requires_php() {
		$readme = file_get_contents( $this->plugin_dir() . '/README.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
		return preg_match( '/^Requires PHP:\s*(\S+)\s*$/mi', $readme, $m ) ? $m[1] : '';
	}

	protected function header_requires_php() {
		$data = get_file_data( $this->plugin_dir() . '/notificationx.php', array( 'RequiresPHP' => 'Requires PHP' ) );
		return $data['RequiresPHP'];
	}

	/**
	 * Shipped PHP files: the plugin folder without tests, tooling and sources
	 * that are not in the release.
	 */
	protected function shipped_php_files() {
		$dir   = $this->plugin_dir();
		$files = array();
		$skip  = '#^(tests|bin|node_modules|nxdev|docs|\.[^/]+)/#';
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

	/**
	 * Syntax in one file that needs a PHP newer than the given version.
	 *
	 * @param string $code    PHP source.
	 * @param string $version Declared minimum.
	 * @return string[] "feature (needs X) on line N".
	 */
	protected function newer_syntax( $code, $version ) {
		$found  = array();
		$tokens = token_get_all( $code );
		$count  = count( $tokens );
		$next   = function ( $i ) use ( $tokens, $count ) {
			for ( $j = $i; $j < $count; $j++ ) {
				if ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					continue;
				}
				return $j;
			}
			return $count;
		};
		$add    = function ( $feature, $line ) use ( &$found, $version ) {
			$needs = self::SYNTAX[ $feature ];
			if ( version_compare( $needs, $version, '>' ) ) {
				$found[] = "$feature (needs $needs) on line $line";
			}
		};
		$type_tokens = array( T_STRING, T_ARRAY, T_CALLABLE, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE );

		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) ) {
				continue;
			}
			list( $id, $text, $line ) = $tokens[ $i ];
			if ( T_FN === $id ) {
				$add( 'arrow function', $line );
			} elseif ( T_COALESCE_EQUAL === $id ) {
				$add( '??= operator', $line );
			} elseif ( T_NULLSAFE_OBJECT_OPERATOR === $id ) {
				$add( '?-> operator', $line );
			} elseif ( T_MATCH === $id ) {
				$add( 'match expression', $line );
			} elseif ( T_ENUM === $id ) {
				$add( 'enum', $line );
			} elseif ( T_READONLY === $id ) {
				$add( 'readonly', $line );
			} elseif ( ( T_LNUMBER === $id || T_DNUMBER === $id ) && false !== strpos( $text, '_' ) ) {
				$add( 'numeric literal separator', $line );
			} elseif ( in_array( $id, array( T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR ), true ) ) {
				// visibility [static] [?]Type $property
				$j = $next( $i + 1 );
				if ( $j < $count && is_array( $tokens[ $j ] ) && T_STATIC === $tokens[ $j ][0] ) {
					$j = $next( $j + 1 );
				}
				if ( $j < $count && '?' === $tokens[ $j ] ) {
					$j = $next( $j + 1 );
				}
				if ( $j < $count && is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], $type_tokens, true ) ) {
					$k = $next( $j + 1 );
					if ( $k < $count && is_array( $tokens[ $k ] ) && T_VARIABLE === $tokens[ $k ][0] ) {
						$add( 'typed property', $line );
					}
				}
			}
		}
		return $found;
	}

	public function test_readme_and_plugin_header_declare_the_same_minimum_php() {
		$readme = $this->readme_requires_php();
		$header = $this->header_requires_php();

		$this->assertNotSame( '', $header, 'The plugin header declares "Requires PHP".' );
		$this->assertSame( $readme, $header, 'README.txt and the plugin header declare the same minimum PHP.' );
	}

	/**
	 * The trailing comma in a function call (in ExitIntentNotification::doc())
	 * needs PHP 7.3, so the declared minimum can't be lower than that.
	 */
	public function test_the_declared_minimum_covers_syntax_already_in_the_code() {
		$this->assertTrue( version_compare( $this->header_requires_php(), '7.3', '>=' ), 'Declared: ' . $this->header_requires_php() );
	}

	public function test_no_shipped_php_file_needs_a_newer_php_than_declared() {
		$declared = $this->header_requires_php();
		$files    = $this->shipped_php_files();
		$this->assertGreaterThan( 100, count( $files ), 'The scan found the plugin files.' );

		$problems = array();
		foreach ( $files as $rel ) {
			foreach ( $this->newer_syntax( file_get_contents( $this->plugin_dir() . '/' . $rel ), $declared ) as $hit ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
				$problems[] = "$rel: $hit";
			}
		}
		$this->assertSame( array(), $problems );
	}

	/**
	 * The scan itself: it finds the syntax it is meant to find.
	 */
	public function test_the_scan_finds_newer_syntax() {
		$code = '<?php class A { private int $a = 1_000; public function b() { $c ??= fn() => 1; return $c?->d; } }';
		$hits = $this->newer_syntax( $code, '7.3' );
		$this->assertCount( 5, $hits, implode( '; ', $hits ) );
		$this->assertSame( array(), $this->newer_syntax( $code, '8.0' ) );
	}
}
