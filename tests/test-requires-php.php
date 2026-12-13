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
		'arrow function'                     => '7.4',
		'??= operator'                       => '7.4',
		'typed property'                     => '7.4',
		'numeric literal separator'          => '7.4',
		'?-> operator'                       => '8.0',
		'match expression'                   => '8.0',
		'named argument'                     => '8.0',
		'union type'                         => '8.0',
		'mixed or static type'               => '8.0',
		'constructor promotion'              => '8.0',
		'trailing comma in a parameter list' => '8.0',
		'attribute over several lines'       => '8.0',
		'enum'                               => '8.1',
		'readonly'                           => '8.1',
		'never type'                         => '8.1',
		'first-class callable'               => '8.1',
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
	 * A token id, or -1 when this PHP has no such token (older PHP).
	 *
	 * @param string $name Token constant name.
	 * @return int
	 */
	protected static function token( $name ) {
		return defined( $name ) ? constant( $name ) : -1;
	}

	/**
	 * Syntax in one file that needs a PHP newer than the given version.
	 *
	 * Run on the PHP the suite uses; syntax that this PHP itself does not
	 * know is not reported (it would not tokenize as that syntax).
	 *
	 * @param string $code    PHP source.
	 * @param string $version Declared minimum.
	 * @return string[] "feature (needs X) on line N".
	 */
	protected function newer_syntax( $code, $version ) {
		$found  = array();
		$tokens = token_get_all( $code );
		$count  = count( $tokens );
		$skip   = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$next   = function ( $i ) use ( $tokens, $count, $skip ) {
			for ( $j = $i; $j < $count; $j++ ) {
				if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], $skip, true ) ) {
					return $j;
				}
			}
			return $count;
		};
		$prev   = function ( $i ) use ( $tokens, $skip ) {
			for ( $j = $i; $j >= 0; $j-- ) {
				if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], $skip, true ) ) {
					return $j;
				}
			}
			return -1;
		};
		$is     = function ( $i, $ids ) use ( $tokens, $count ) {
			return $i >= 0 && $i < $count && is_array( $tokens[ $i ] ) && in_array( $tokens[ $i ][0], (array) $ids, true );
		};
		$line_of = function ( $i ) use ( $tokens ) {
			for ( $j = $i; $j >= 0; $j-- ) {
				if ( is_array( $tokens[ $j ] ) ) {
					return $tokens[ $j ][2];
				}
			}
			return 0;
		};
		$add    = function ( $feature, $line ) use ( &$found, $version ) {
			$needs = self::SYNTAX[ $feature ];
			if ( version_compare( $needs, $version, '>' ) ) {
				$found[] = "$feature (needs $needs) on line $line";
			}
		};

		$t_fn        = self::token( 'T_FN' );
		$t_coalesce  = self::token( 'T_COALESCE_EQUAL' );
		$t_nullsafe  = self::token( 'T_NULLSAFE_OBJECT_OPERATOR' );
		$t_match     = self::token( 'T_MATCH' );
		$t_enum      = self::token( 'T_ENUM' );
		$t_readonly  = self::token( 'T_READONLY' );
		$t_attribute = self::token( 'T_ATTRIBUTE' );
		$visibility  = array( T_PUBLIC, T_PROTECTED, T_PRIVATE );
		$type_tokens = array( T_STRING, T_ARRAY, T_CALLABLE, T_STATIC, self::token( 'T_NAME_QUALIFIED' ), self::token( 'T_NAME_FULLY_QUALIFIED' ), self::token( 'T_NAME_RELATIVE' ) );
		$type_words  = function ( $i ) use ( $tokens ) {
			return strtolower( $tokens[ $i ][1] );
		};

		for ( $i = 0; $i < $count; $i++ ) {
			$tok = $tokens[ $i ];
			if ( '(' === $tok ) {
				// foo(...) creates a closure (first-class callable).
				$j = $next( $i + 1 );
				if ( $is( $j, T_ELLIPSIS ) && ')' === $tokens[ $next( $j + 1 ) ] ) {
					$add( 'first-class callable', $line_of( $i ) );
				}
				continue;
			}
			if ( ! is_array( $tok ) ) {
				continue;
			}
			list( $id, $text, $line ) = $tok;

			if ( $t_fn === $id ) {
				$add( 'arrow function', $line );
			} elseif ( $t_coalesce === $id ) {
				$add( '??= operator', $line );
			} elseif ( $t_nullsafe === $id ) {
				$add( '?-> operator', $line );
			} elseif ( $t_match === $id ) {
				$add( 'match expression', $line );
			} elseif ( $t_enum === $id ) {
				$add( 'enum', $line );
			} elseif ( $t_readonly === $id && '(' !== $tokens[ $next( $i + 1 ) ] ) {
				// A call to a function named readonly() is not the modifier.
				$add( 'readonly', $line );
			} elseif ( ( T_LNUMBER === $id || T_DNUMBER === $id ) && false !== strpos( $text, '_' ) ) {
				$add( 'numeric literal separator', $line );
			} elseif ( $t_attribute === $id ) {
				// Before 8.0 "#[" starts a one-line comment, so an attribute
				// over several lines leaves the rest as code.
				$depth = 1;
				for ( $j = $i + 1; $j < $count && $depth > 0; $j++ ) {
					if ( '[' === $tokens[ $j ] || $t_attribute === ( is_array( $tokens[ $j ] ) ? $tokens[ $j ][0] : null ) ) {
						$depth++;
					} elseif ( ']' === $tokens[ $j ] ) {
						$depth--;
					}
				}
				if ( $line_of( $j - 1 ) !== $line ) {
					$add( 'attribute over several lines', $line );
				}
			} elseif ( in_array( $id, array_merge( $visibility, array( T_VAR ) ), true ) ) {
				// visibility [static|readonly] [?]Type $property, outside a parameter list.
				$j = $next( $i + 1 );
				while ( $is( $j, array( T_STATIC, $t_readonly ) ) ) {
					$j = $next( $j + 1 );
				}
				if ( '?' === ( $tokens[ $j ] ?? null ) ) {
					$j = $next( $j + 1 );
				}
				if ( $is( $j, $type_tokens ) && $is( $next( $j + 1 ), T_VARIABLE ) && ! $is( $j, T_STATIC ) ) {
					$add( 'typed property', $line );
				}
			} elseif ( T_STRING === $id && ':' === ( $tokens[ $next( $i + 1 ) ] ?? null ) ) {
				// name: value inside a call (named argument), not "::" or a ternary.
				$p = $prev( $i - 1 );
				$n = $next( $next( $i + 1 ) + 1 );
				if ( $p >= 0 && in_array( $tokens[ $p ], array( '(', ',' ), true ) && ':' !== ( $tokens[ $n ] ?? null ) ) {
					$add( 'named argument', $line );
				}
			} elseif ( T_FUNCTION === $id || $t_fn === $id ) {
				// Parameter list: union types, promotion, trailing comma; then the return type.
				$j = $i;
				while ( $j < $count && '(' !== $tokens[ $j ] ) {
					$j++;
				}
				$depth   = 0;
				$segment = array();
				for ( $k = $j; $k < $count; $k++ ) {
					$c = $tokens[ $k ];
					if ( '(' === $c || '[' === $c || '{' === $c ) {
						$depth++;
					} elseif ( ')' === $c || ']' === $c || '}' === $c ) {
						$depth--;
					}
					if ( 1 === $depth && ( ',' === $c || '(' === $c ) || 0 === $depth ) {
						// End of one parameter: check what came before its variable.
						foreach ( $segment as $s ) {
							if ( '|' === $tokens[ $s ] ) {
								$add( 'union type', $line_of( $s ) );
							} elseif ( $is( $s, $visibility ) ) {
								$add( 'constructor promotion', $line_of( $s ) );
							} elseif ( $is( $s, $type_tokens ) && in_array( $type_words( $s ), array( 'mixed' ), true ) ) {
								$add( 'mixed or static type', $line_of( $s ) );
							}
						}
						$segment = array();
						if ( 0 === $depth ) {
							break;
						}
						continue;
					}
					if ( 1 === $depth && ! $is( $k, $skip ) && ! array_filter( $segment, function ( $s ) use ( $is ) {
						return $is( $s, T_VARIABLE );
					} ) ) {
						$segment[] = $k;
					}
				}
				$before = $prev( $k - 1 );
				if ( $k < $count && ',' === $tokens[ $before ] ) {
					$add( 'trailing comma in a parameter list', $line_of( $before ) );
				}
				// Return type.
				$r = $next( $k + 1 );
				if ( ':' === ( $tokens[ $r ] ?? null ) ) {
					for ( $r = $next( $r + 1 ); $r < $count && ! in_array( $tokens[ $r ], array( '{', ';', '=>' ), true ) && ! $is( $r, T_DOUBLE_ARROW ); $r = $next( $r + 1 ) ) {
						if ( '|' === $tokens[ $r ] ) {
							$add( 'union type', $line_of( $r ) );
						} elseif ( $is( $r, $type_tokens ) && in_array( $type_words( $r ), array( 'mixed', 'static' ), true ) ) {
							$add( 'mixed or static type', $line_of( $r ) );
						} elseif ( $is( $r, $type_tokens ) && 'never' === $type_words( $r ) ) {
							$add( 'never type', $line_of( $r ) );
						}
					}
				}
			}
		}
		return array_values( array_unique( $found ) );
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
	 * The scan itself: it finds the syntax it is meant to find. The samples
	 * use syntax up to 8.1, so this check needs PHP 8.1 or later to tokenize
	 * them as that syntax.
	 */
	public function test_the_scan_finds_newer_syntax() {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			$this->markTestSkipped( 'The samples need PHP 8.1 or later to tokenize.' );
		}
		$samples = array(
			'arrow function'                     => '<?php $f = fn() => 1;',
			'??= operator'                       => '<?php $a ??= 1;',
			'typed property'                     => '<?php class A { private int $a; }',
			'numeric literal separator'          => '<?php $a = 1_000;',
			'?-> operator'                       => '<?php $a?->b;',
			'match expression'                   => '<?php echo match ( $a ) { 1 => 2 };',
			'named argument'                     => '<?php foo( name: 1 );',
			'union type'                         => '<?php function f( int|string $a ) {}',
			'mixed or static type'               => '<?php function f(): static {}',
			'constructor promotion'              => '<?php class A { function __construct( private $a ) {} }',
			'trailing comma in a parameter list' => '<?php function f( $a, ) {}',
			'attribute over several lines'       => "<?php #[A(\n1)]\nfunction f() {}",
			'enum'                               => '<?php enum E {}',
			'readonly'                           => '<?php class A { public readonly int $a; }',
			'never type'                         => '<?php function f(): never {}',
			'first-class callable'               => '<?php $f = strlen(...);',
		);
		$this->assertSame( array_keys( self::SYNTAX ), array_keys( $samples ), 'Every feature has a sample.' );
		foreach ( $samples as $feature => $code ) {
			$hits = $this->newer_syntax( $code, '7.3' );
			$this->assertNotEmpty( preg_grep( '/^' . preg_quote( $feature, '/' ) . ' /', $hits ), "$feature: " . implode( '; ', $hits ) );
			$this->assertSame( array(), $this->newer_syntax( $code, '8.1' ), "$feature is fine when 8.1 is declared." );
		}

		// Code that is fine on 7.3: nothing reported.
		$fine = '<?php class A { const B = 1; public $c = array(); public static $d; function e( int $f = A::B | 2, ?string $g = null, ...$h ): ?array { return $f ? A::B : array( "i" => 1 ); } }'
			. ' foo( 1, 2, ); $j = $k ?? 1; switch ( $j ) { case B: break; } readonly( true, true );';
		$this->assertSame( array(), $this->newer_syntax( $fine, '7.3' ) );
	}
}
