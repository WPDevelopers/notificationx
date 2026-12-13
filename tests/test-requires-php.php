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
	 * The list covers the PHP 7.4, 8.0 and 8.1 syntax a plugin is likely to
	 * use; it is not every change in those versions.
	 */
	const SYNTAX = array(
		'arrow function'                              => '7.4',
		'??= operator'                                => '7.4',
		'typed property'                              => '7.4',
		'numeric literal separator'                   => '7.4',
		'array spread'                                => '7.4',
		'?-> operator'                                => '8.0',
		'match expression'                            => '8.0',
		'named argument'                              => '8.0',
		'union type'                                  => '8.0',
		'mixed or static type'                        => '8.0',
		'constructor promotion'                       => '8.0',
		'trailing comma in a parameter or use list'   => '8.0',
		'attribute over several lines'                => '8.0',
		'attribute followed by code on its line'      => '8.0',
		'throw expression'                            => '8.0',
		'catch without a variable'                    => '8.0',
		'::class on an object'                        => '8.0',
		'enum'                                        => '8.1',
		'readonly'                                    => '8.1',
		'never type'                                  => '8.1',
		'intersection type'                           => '8.1',
		'new in an initializer'                       => '8.1',
		'final class constant'                        => '8.1',
		'explicit octal number'                       => '8.1',
		'first-class callable'                        => '8.1',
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

	/** @var array Tokens of the file being scanned. */
	protected $t = array();

	/** @var int Number of tokens. */
	protected $n = 0;

	/** @var string[] Findings for the file being scanned. */
	protected $found = array();

	/** @var string Declared minimum PHP. */
	protected $declared = '';

	protected function id( $i ) {
		return ( $i >= 0 && $i < $this->n && is_array( $this->t[ $i ] ) ) ? $this->t[ $i ][0] : null;
	}

	protected function text( $i ) {
		if ( $i < 0 || $i >= $this->n ) {
			return null;
		}
		return is_array( $this->t[ $i ] ) ? $this->t[ $i ][1] : $this->t[ $i ];
	}

	/** Is token $i one of the given ids or one-character tokens? */
	protected function is( $i, $what ) {
		if ( $i < 0 || $i >= $this->n ) {
			return false;
		}
		$tok = $this->t[ $i ];
		foreach ( (array) $what as $w ) {
			if ( is_string( $w ) ? $tok === $w : ( is_array( $tok ) && $tok[0] === $w ) ) {
				return true;
			}
		}
		return false;
	}

	protected function skippable( $i ) {
		return $this->is( $i, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ) );
	}

	/** Next token that is not whitespace or a comment, from $i on. */
	protected function next( $i ) {
		while ( $i < $this->n && $this->skippable( $i ) ) {
			$i++;
		}
		return $i;
	}

	/** Previous token that is not whitespace or a comment, from $i back. */
	protected function prev( $i ) {
		while ( $i >= 0 && $this->skippable( $i ) ) {
			$i--;
		}
		return $i;
	}

	/** Line on which token $i starts. */
	protected function line( $i ) {
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			if ( is_array( $this->t[ $j ] ) ) {
				return $this->t[ $j ][2] + substr_count( $this->t[ $j ][1], "\n" );
			}
		}
		return 1;
	}

	/** Index of the bracket that closes the one at $i (or the end). */
	protected function closing( $i ) {
		$depth = 0;
		for ( $j = $i; $j < $this->n; $j++ ) {
			if ( $this->is( $j, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, self::token( 'T_ATTRIBUTE' ) ) ) ) {
				$depth++;
			} elseif ( $this->is( $j, array( ')', ']', '}' ) ) ) {
				$depth--;
				if ( 0 === $depth ) {
					return $j;
				}
			}
		}
		return $this->n;
	}

	protected function is_amp( $i ) {
		return $this->is( $i, array( '&', self::token( 'T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG' ), self::token( 'T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG' ) ) );
	}

	protected function is_name( $i ) {
		return $this->is( $i, array( T_STRING, T_NS_SEPARATOR, T_ARRAY, T_CALLABLE, T_STATIC, self::token( 'T_NAME_QUALIFIED' ), self::token( 'T_NAME_FULLY_QUALIFIED' ), self::token( 'T_NAME_RELATIVE' ) ) );
	}

	protected function add( $feature, $i ) {
		$needs = self::SYNTAX[ $feature ];
		if ( version_compare( $needs, $this->declared, '>' ) ) {
			$this->found[] = "$feature (needs $needs) on line " . $this->line( $i );
		}
	}

	/**
	 * Types written in tokens $from..$to (a parameter, property or return
	 * type): union, intersection and the newer type names.
	 */
	protected function check_type( $from, $to ) {
		for ( $k = $from; $k <= $to; $k++ ) {
			if ( $this->skippable( $k ) ) {
				continue;
			}
			if ( $this->is( $k, '|' ) ) {
				$this->add( 'union type', $k );
			} elseif ( $this->is_amp( $k ) && $this->is_name( $this->next( $k + 1 ) ) ) {
				$this->add( 'intersection type', $k );
			} elseif ( $this->is_name( $k ) ) {
				$word = strtolower( (string) $this->text( $k ) );
				if ( 'mixed' === $word || 'static' === $word ) {
					$this->add( 'mixed or static type', $k );
				} elseif ( 'never' === $word ) {
					$this->add( 'never type', $k );
				}
			}
		}
	}

	/**
	 * A parameter list or closure use list opening at $open: each entry's
	 * type and modifiers (before its variable), its default, and a trailing
	 * comma. Returns the index of the closing parenthesis.
	 */
	protected function check_list( $open, $params ) {
		$close = $this->closing( $open );
		$start = $open + 1;
		for ( $k = $open + 1; $k <= $close; $k++ ) {
			if ( $k < $close && $this->is( $k, array( '(', '[', '{' ) ) ) {
				$k = $this->closing( $k );
				continue;
			}
			if ( $k < $close && ! $this->is( $k, ',' ) ) {
				continue;
			}
			// One entry: $start .. $k - 1.
			if ( $params ) {
				$var = $start;
				while ( $var < $k && ! $this->is( $var, T_VARIABLE ) ) {
					$var++;
				}
				for ( $m = $start; $m < $var; $m++ ) {
					if ( $this->is( $m, array( T_PUBLIC, T_PROTECTED, T_PRIVATE, self::token( 'T_READONLY' ) ) ) ) {
						$this->add( 'constructor promotion', $m );
					}
				}
				$this->check_type( $start, $var - 1 );
				for ( $m = $var; $m < $k; $m++ ) {
					if ( $this->is( $m, T_NEW ) ) {
						$this->add( 'new in an initializer', $m );
					}
				}
			}
			$start = $k + 1;
		}
		$before = $this->prev( $close - 1 );
		if ( $before > $open && $this->is( $before, ',' ) ) {
			$this->add( 'trailing comma in a parameter or use list', $before );
		}
		return $close;
	}

	/** A function, method, closure or arrow function at $i. */
	protected function check_function( $i ) {
		$p = $this->prev( $i - 1 );
		// "use function a\b;" and a method named function() are not declarations.
		if ( $this->is( $p, array( T_USE, T_DOUBLE_COLON, T_OBJECT_OPERATOR, self::token( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) ) ) {
			return;
		}
		$j = $this->next( $i + 1 );
		if ( $this->is_amp( $j ) ) {
			$j = $this->next( $j + 1 );
		}
		if ( ! $this->is( $j, '(' ) && preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $this->text( $j ) ) ) {
			$j = $this->next( $j + 1 );
		}
		if ( ! $this->is( $j, '(' ) ) {
			return;
		}
		$k = $this->check_list( $j, true );
		$r = $this->next( $k + 1 );
		if ( $this->is( $r, T_USE ) ) {
			$u = $this->next( $r + 1 );
			if ( $this->is( $u, '(' ) ) {
				$r = $this->next( $this->check_list( $u, false ) + 1 );
			}
		}
		if ( $this->is( $r, ':' ) ) {
			$end = $r + 1;
			while ( $end < $this->n && ! $this->is( $end, array( '{', ';', T_DOUBLE_ARROW ) ) ) {
				$end++;
			}
			$this->check_type( $r + 1, $end - 1 );
		}
	}

	/** A property declaration starting at the modifier $i. */
	protected function check_property( $i ) {
		$p = $this->prev( $i - 1 );
		if ( $this->is( $p, ']' ) ) {
			// Skip attributes in front of it: "#[A] public $a".
			$depth = 0;
			for ( $o = $p; $o >= 0; $o-- ) {
				if ( $this->is( $o, ']' ) ) {
					$depth++;
				} elseif ( $this->is( $o, array( '[', self::token( 'T_ATTRIBUTE' ) ) ) ) {
					$depth--;
				}
				if ( 0 === $depth ) {
					break;
				}
			}
			if ( $this->is( $o, self::token( 'T_ATTRIBUTE' ) ) ) {
				$p = $this->prev( $o - 1 );
			}
		}
		if ( $this->is( $p, array( '(', ',' ) ) ) {
			return; // A parameter (promotion), checked with the parameter list.
		}
		$j = $this->next( $i + 1 );
		while ( $this->is( $j, array( T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR, self::token( 'T_READONLY' ) ) ) ) {
			$j = $this->next( $j + 1 );
		}
		$from = $j;
		while ( $j < $this->n && ( $this->is_name( $j ) || $this->is( $j, array( '?', '|', '(', ')' ) ) || $this->is_amp( $j ) || $this->skippable( $j ) ) ) {
			$j++;
		}
		$first = $this->next( $from );
		if ( $this->is( $first, '?' ) ) {
			$first = $this->next( $first + 1 );
		}
		if ( $j > $from && $this->is( $j, T_VARIABLE ) && $this->is_name( $first ) ) {
			$this->add( 'typed property', $from );
			$this->check_type( $from, $j - 1 );
		}
	}

	/**
	 * Is there code from $i to the end of the line? Before 8.0 the rest of
	 * an attribute's line is a comment, so only code there changes meaning.
	 * Comments that end on the line, another attribute (also a comment) and
	 * a closing tag (which ends a "#" comment) are fine.
	 */
	protected function code_after_on_line( $i ) {
		for ( ; $i < $this->n; $i++ ) {
			$text = (string) $this->text( $i );
			if ( $this->is( $i, T_WHITESPACE ) ) {
				if ( false !== strpos( $text, "\n" ) ) {
					return false;
				}
				continue;
			}
			if ( $this->is( $i, array( T_COMMENT, T_DOC_COMMENT ) ) ) {
				if ( preg_match( '~^(//|#)~', $text ) ) {
					return false; // A line comment runs to the end of the line.
				}
				if ( false !== strpos( $text, "\n" ) ) {
					return true; // A block comment that ends on a later line.
				}
				continue;
			}
			return ! $this->is( $i, array( self::token( 'T_ATTRIBUTE' ), T_CLOSE_TAG ) );
		}
		return false;
	}

	/** Index of the bracket that opens the one closing at $i (or -1). */
	protected function opening( $i ) {
		$depth = 0;
		for ( $j = $i; $j >= 0; $j-- ) {
			if ( $this->is( $j, array( ')', ']', '}' ) ) ) {
				$depth++;
			} elseif ( $this->is( $j, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, self::token( 'T_ATTRIBUTE' ) ) ) ) {
				$depth--;
				if ( 0 === $depth ) {
					return $j;
				}
			}
		}
		return -1;
	}

	/**
	 * Where a "{...}" that is part of an expression starts (the keyword of
	 * a closure, an anonymous class or match; the "{" of interpolation or a
	 * dynamic name), or -1 for a statement block (if, function declaration,
	 * class, ...).
	 */
	protected function expression_block( $close ) {
		$open = $this->opening( $close );
		if ( $open < 0 ) {
			return -1;
		}
		if ( $this->is( $open, array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
			return $open;
		}
		$k = $this->prev( $open - 1 );
		if ( $this->is( $k, array( '$', T_OBJECT_OPERATOR, T_DOUBLE_COLON, self::token( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) ) ) {
			return $open;
		}
		// Walk back over a signature or class header to its keyword.
		for ( ; $k >= 0; $k = $this->prev( $k - 1 ) ) {
			if ( $this->is( $k, array( ')', ']' ) ) ) {
				$k = $this->opening( $k );
				continue;
			}
			if ( $k < 0 || $this->is( $k, array( ';', '{', '}', T_OPEN_TAG, T_CLOSE_TAG ) ) ) {
				return -1;
			}
			if ( $this->is( $k, T_FUNCTION ) ) {
				$n = $this->next( $k + 1 );
				if ( $this->is_amp( $n ) ) {
					$n = $this->next( $n + 1 );
				}
				if ( ! $this->is( $n, '(' ) ) {
					return -1; // A named function: a declaration.
				}
				$p = $this->prev( $k - 1 );
				return $this->is( $p, T_STATIC ) ? $p : $k;
			}
			if ( $this->is( $k, array( self::token( 'T_FN' ), self::token( 'T_MATCH' ) ) ) ) {
				return $k;
			}
			if ( $this->is( $k, T_CLASS ) ) {
				$p = $this->prev( $k - 1 );
				return $this->is( $p, T_NEW ) ? $p : -1;
			}
			if ( $this->is( $k, array( T_IF, T_ELSEIF, T_ELSE, T_WHILE, T_DO, T_FOR, T_FOREACH, T_SWITCH, T_TRY, T_CATCH, T_FINALLY, T_DECLARE, T_INTERFACE, T_TRAIT, T_NAMESPACE, self::token( 'T_ENUM' ) ) ) ) {
				return -1;
			}
		}
		return -1;
	}

	/** Is the ":" at $i the second half of a ternary ("a ? b : c")? */
	protected function ternary_colon( $i ) {
		$pending = 0; // Colons of inner ternaries seen on the way back.
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			if ( $this->is( $j, '}' ) ) {
				$open = $this->expression_block( $j );
				if ( $open < 0 ) {
					return false; // The end of a block: the statement started after it.
				}
				$j = $open;
			} elseif ( $this->is( $j, array( ')', ']' ) ) ) {
				$j = $this->opening( $j );
				if ( $j < 0 ) {
					return false;
				}
			} elseif ( $this->is( $j, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
				return false; // The start of the enclosing group.
			} elseif ( $this->is( $j, array( ';', T_CASE, T_DEFAULT, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML ) ) ) {
				return false;
			} elseif ( $this->is( $j, ':' ) ) {
				$pending++;
			} elseif ( $this->is( $j, '?' ) ) {
				// "?int" in a signature is a nullable type, not a ternary.
				if ( $this->is( $this->prev( $j - 1 ), array( ':', '(', ',' ) ) && $this->is_name( $this->next( $j + 1 ) ) ) {
					continue;
				}
				if ( 0 === $pending ) {
					return true;
				}
				$pending--;
			}
		}
		return false;
	}

	/** Is the "..." at $i inside an array literal ([ ... ] or array( ... ))? */
	protected function in_array_literal( $i ) {
		$depth = 0;
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			if ( $this->is( $j, array( ')', ']', '}' ) ) ) {
				$depth++;
			} elseif ( $this->is( $j, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
				if ( $depth > 0 ) {
					$depth--;
					continue;
				}
				if ( $this->is( $j, '[' ) ) {
					return true;
				}
				return $this->is( $j, '(' ) && $this->is( $this->prev( $j - 1 ), T_ARRAY );
			}
		}
		return false;
	}

	/** "const A = ...;" or "static $a = ...;": new in the value needs 8.1. */
	protected function check_initializer( $i ) {
		$depth = 0;
		for ( $j = $i + 1; $j < $this->n; $j++ ) {
			if ( $this->is( $j, array( '(', '[', '{' ) ) ) {
				$depth++;
			} elseif ( $this->is( $j, array( ')', ']', '}' ) ) ) {
				if ( 0 === $depth ) {
					return;
				}
				$depth--;
			} elseif ( 0 === $depth && $this->is( $j, array( ';', T_CLOSE_TAG ) ) ) {
				return;
			} elseif ( $this->is( $j, T_NEW ) ) {
				$this->add( 'new in an initializer', $j );
			}
		}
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
		$this->found    = array();
		$this->declared = $version;
		// Newer PHP reports some old syntax (such as the (integer) cast) as
		// deprecated while parsing; that is not what this scan is about.
		$level = error_reporting( error_reporting() & ~E_DEPRECATED );
		try {
			// TOKEN_PARSE: keywords used as names (A::MATCH, a method named
			// list()) come back as plain names, not as the keyword.
			$this->t = token_get_all( $code, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			return array( 'not valid PHP on this PHP version: ' . $e->getMessage() . ' on line ' . $e->getLine() );
		} finally {
			error_reporting( $level );
		}
		$this->n = count( $this->t );

		for ( $i = 0; $i < $this->n; $i++ ) {
			$id = $this->id( $i );
			if ( $this->is( $i, '(' ) ) {
				// foo(...) creates a closure (first-class callable).
				$j = $this->next( $i + 1 );
				if ( $this->is( $j, T_ELLIPSIS ) && $this->is( $this->next( $j + 1 ), ')' ) ) {
					$this->add( 'first-class callable', $i );
				}
				continue;
			}
			if ( null === $id ) {
				continue;
			}
			$text = $this->text( $i );
			if ( self::token( 'T_FN' ) === $id ) {
				$this->add( 'arrow function', $i );
				$this->check_function( $i );
			} elseif ( T_FUNCTION === $id ) {
				$this->check_function( $i );
			} elseif ( self::token( 'T_COALESCE_EQUAL' ) === $id ) {
				$this->add( '??= operator', $i );
			} elseif ( self::token( 'T_NULLSAFE_OBJECT_OPERATOR' ) === $id ) {
				$this->add( '?-> operator', $i );
			} elseif ( self::token( 'T_MATCH' ) === $id ) {
				$this->add( 'match expression', $i );
			} elseif ( self::token( 'T_ENUM' ) === $id ) {
				$this->add( 'enum', $i );
			} elseif ( self::token( 'T_READONLY' ) === $id ) {
				// A call to a function named readonly() is not the modifier.
				if ( ! $this->is( $this->next( $i + 1 ), '(' ) ) {
					$this->add( 'readonly', $i );
				}
				$this->check_property( $i );
			} elseif ( T_LNUMBER === $id || T_DNUMBER === $id ) {
				if ( false !== strpos( $text, '_' ) ) {
					$this->add( 'numeric literal separator', $i );
				}
				if ( preg_match( '/^0[oO]/', $text ) ) {
					$this->add( 'explicit octal number', $i );
				}
			} elseif ( self::token( 'T_ATTRIBUTE' ) === $id ) {
				// Before 8.0 "#" starts a comment to the end of the line.
				$end = $this->closing( $i );
				if ( $this->line( $end ) !== $this->line( $i ) ) {
					$this->add( 'attribute over several lines', $i );
				} else {
					if ( $this->code_after_on_line( $end + 1 ) ) {
						$this->add( 'attribute followed by code on its line', $i );
					}
				}
			} elseif ( T_THROW === $id ) {
				$p = $this->prev( $i - 1 );
				if ( $p >= 0 && ( ! $this->is( $p, array( ';', '{', '}', ')', ':', T_ELSE, T_DO, T_OPEN_TAG ) ) || ( $this->is( $p, ':' ) && $this->ternary_colon( $p ) ) ) ) {
					$this->add( 'throw expression', $i );
				}
			} elseif ( T_CATCH === $id ) {
				$open  = $this->next( $i + 1 );
				$close = $this->closing( $open );
				$var   = false;
				for ( $k = $open; $k < $close; $k++ ) {
					$var = $var || $this->is( $k, T_VARIABLE );
				}
				if ( ! $var ) {
					$this->add( 'catch without a variable', $i );
				}
			} elseif ( ( T_CLASS === $id || ( T_STRING === $id && 'class' === strtolower( $text ) ) ) && $this->is( $this->prev( $i - 1 ), T_DOUBLE_COLON ) ) {
				$before = $this->prev( $this->prev( $i - 1 ) - 1 );
				$on_obj = $this->is( $before, array( T_VARIABLE, ')', ']' ) )
					|| ( $this->is( $before, T_STRING ) && $this->is( $this->prev( $before - 1 ), array( T_OBJECT_OPERATOR, self::token( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) ) );
				if ( $on_obj ) {
					$this->add( '::class on an object', $i );
				}
			} elseif ( in_array( $id, array( T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR ), true ) ) {
				$this->check_property( $i );
			} elseif ( T_STATIC === $id ) {
				if ( $this->is( $this->next( $i + 1 ), T_VARIABLE ) ) {
					$this->check_initializer( $i ); // static $a = ...;
				} else {
					$this->check_property( $i ); // static int $a;
				}
			} elseif ( T_CONST === $id ) {
				$this->check_initializer( $i );
			} elseif ( T_FINAL === $id ) {
				$j = $this->next( $i + 1 );
				while ( $this->is( $j, array( T_PUBLIC, T_PROTECTED, T_PRIVATE ) ) ) {
					$j = $this->next( $j + 1 );
				}
				if ( $this->is( $j, T_CONST ) ) {
					$this->add( 'final class constant', $i );
				}
			} elseif ( T_ELLIPSIS === $id && $this->in_array_literal( $i ) ) {
				$this->add( 'array spread', $i );
			}

			// name: value right after "(" or "," is a named argument (any
			// word, keywords included), but not "::", a ternary or a label.
			if ( preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $text ) && $this->is( $this->next( $i + 1 ), ':' ) ) {
				$colon = $this->next( $i + 1 );
				if ( $this->is( $this->prev( $i - 1 ), array( '(', ',' ) ) && ! $this->is( $this->next( $colon + 1 ), ':' ) ) {
					$this->add( 'named argument', $i );
				}
			}
		}
		return array_values( array_unique( $this->found ) );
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
	 * The scan itself: it finds the syntax it is meant to find, and reports
	 * nothing for code that is fine on PHP 7.3. The samples use syntax up to
	 * 8.1, so this check needs PHP 8.1 or later to tokenize them.
	 */
	public function test_the_scan_finds_newer_syntax() {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			$this->markTestSkipped( 'The samples need PHP 8.1 or later to tokenize.' );
		}
		$samples = array(
			'arrow function'                            => array( '<?php $f = fn() => 1;' ),
			'??= operator'                              => array( '<?php $a ??= 1;' ),
			'typed property'                            => array( '<?php class A { private int $a; }', '<?php class A { public \Foo\Bar $b; }', '<?php class A { public static ?Foo $c; }', '<?php class A { static int $d; }' ),
			'numeric literal separator'                 => array( '<?php $a = 1_000;' ),
			'array spread'                              => array( '<?php $a = [ 1, ...$b ];', '<?php $a = array( ...$b );' ),
			'?-> operator'                              => array( '<?php $a?->b;' ),
			'match expression'                          => array( '<?php echo match ( $a ) { 1 => 2 };' ),
			'named argument'                            => array( '<?php foo( name: 1 );', '<?php foo( 1, array: $x );', '<?php foo( default: 1 );' ),
			'union type'                                => array( '<?php function f( int|string $a ) {}', '<?php class A { public function list( int|string $a ) {} }', '<?php class A { public int|string $a; }', '<?php $f = fn( int|string $a ) => 1;', '<?php function f(): int|false {}' ),
			'mixed or static type'                      => array( '<?php function f(): static {}', '<?php function f( mixed $a ) {}', '<?php $f = function () use ( $a ): mixed {};' ),
			'constructor promotion'                     => array( '<?php class A { function __construct( private $a ) {} }' ),
			'trailing comma in a parameter or use list' => array( '<?php function f( $a, ) {}', '<?php $f = function () use ( $a, ) {};' ),
			'attribute over several lines'              => array( "<?php #[A(\n1)]\nfunction f() {}", "<?php #[A(\n)]\nfunction f() {}" ),
			'attribute followed by code on its line'    => array( '<?php #[A] function f() {}', "<?php #[A] /* x\n y */ function f() {}" ),
			'throw expression'                          => array( '<?php $a = $b ?? throw new E();', '<?php $f = fn() => throw new E();', '<?php $a = $b ? $c : throw new E();', '<?php $a = $b ? function (): ?int { return 1; } : throw new E();', '<?php $a = $b ? new class {} : throw new E();', '<?php $a = $b ? "{$c}" : throw new E();', '<?php $a = $b ? $o->{"c"} : throw new E();', '<?php $a = $b ? ( $c ? $d : $e ) : throw new E();', '<?php $a = $b ? $c ? $d : $e : throw new E();' ),
			'catch without a variable'                  => array( '<?php try {} catch ( E ) {}' ),
			'::class on an object'                      => array( '<?php echo $a::class;', '<?php echo $this->a::class;' ),
			'enum'                                      => array( '<?php enum E {}' ),
			'readonly'                                  => array( '<?php class A { public readonly int $a; }' ),
			'never type'                                => array( '<?php function f(): never {}' ),
			'intersection type'                         => array( '<?php function f( A&B $a ) {}', '<?php class A { private B&C $d; }' ),
			'new in an initializer'                     => array( '<?php function f( $a = new A() ) {}', '<?php function f() { static $a = new A(); }', '<?php const A = new B();' ),
			'final class constant'                      => array( '<?php class A { final public const X = 1; }' ),
			'explicit octal number'                     => array( '<?php $a = 0o17;' ),
			'first-class callable'                      => array( '<?php $f = strlen(...);' ),
		);
		$this->assertSame( array_keys( self::SYNTAX ), array_keys( $samples ), 'Every feature has a sample.' );
		foreach ( $samples as $feature => $codes ) {
			foreach ( $codes as $code ) {
				$hits = $this->newer_syntax( $code, '7.3' );
				$this->assertNotEmpty( preg_grep( '/^' . preg_quote( $feature, '/' ) . ' /', $hits ), "$feature in $code: " . implode( '; ', $hits ) );
				$this->assertSame( array(), $this->newer_syntax( $code, '8.1' ), "$code is fine when 8.1 is declared." );
			}
		}

		// Code that is fine on 7.3: nothing reported.
		$fine = array(
			'<?php class A { const B = 1; public $c = array(); public static $d; var $e; function f( int $g = A::B | 2, ?string $h = null, &$i = null, ...$j ): ?array { return $g ? A::B : array( "k" => 1 ); } }',
			'<?php foo( 1, 2, ); $j = $k ?? 1; switch ( $j ) { case B: break; default: break; } readonly( true, true );',
			'<?php use function Foo\bar; bar( A | B, $c, ); Foo::function( $a, );',
			'<?php $a = new static(); static::b(); $c = static function () use ( $d ) { return $d; }; echo static::class, A::class;',
			"<?php #[\\ReturnTypeWillChange]\nfunction f() {}\nlabel: goto label;",
			"<?php #[A] // note\nfunction f() {}\n#[B]\nfunction g() {}",
			"<?php\n#[A] /* why */\nfunction f() {}\n#[B] /** why */\nfunction g() {}\n#[C] #[D]\nfunction h() {}",
			"<?php echo \$a ? 'x' : 'y' ?>\n<p></p>\n<?php if ( \$b ) : throw new E(); endif; ?>",
			"<?php if ( \$a ) : ?>x<?php echo \$b ? 1 : 2 ?><?php else : throw new E(); endif; ?>",
			"<?php function f() { static \$c = 0 ?>x<?php \$o = new Foo(); }",
			"<?php\nfunction f(): ?int { return 1; }\nif ( \$a ) : throw new E(); endif;\nwhile ( \$a ) : throw new E(); endwhile;\nretry: throw new E();",
			'<?php switch ( $a ) { case $b ? 1 : 2: throw new E(); } if ( $c ) { $d = 1; } throw new F();',
			'<?php if ( $a ): echo 1; elseif ( $b ): echo 2; else: echo 3; endif; foo( $a ? B : C, $d ?: E );',
			"<?php \$a = <<<EOT\nx: y\nEOT;\n",
			'<?php trait T { function a() {} } class A { use T { a as protected; } }',
			'<?php if ( $a ) throw new E(); else throw new F(); try {} catch ( E | F $g ) { throw $g; }',
			'<?php declare( ticks = 1 ); function &g( array &$a, callable $b, self $c = null ) { return $a; }',
			'<?php class A { const MATCH = 1; const READONLY = 2; const FN = 3; public function match( $r ) { return self::MATCH + self::READONLY; } public function list() {} }',
			'<?php A::throw( $e ); P::catch( function () { return 1; } ); echo A::MATCH;',
			'<?php function f( ...$a ) { return g( ...$a ); } $b = $c[ $d ] ?? 1; list( $e, $f ) = array( 1, 2 ); [ $g, $h ] = [ 3, 4 ];',
			'<?php class A { static $a = 1; const B = 017; final public function c() { static $d = array(); } }',
			'<?php switch ( $a ) { case 1: throw new E(); default: throw new F(); } $b = $c ? $d : $e;',
		);
		foreach ( $fine as $code ) {
			$this->assertSame( array(), $this->newer_syntax( $code, '7.3' ), $code );
		}
	}
}
