<?php
/**
 * Finds constructs in PHP code that do not parse on PHP 5.3 (#197).
 *
 * Used only on the plugin main file, which must parse on PHP 5.3 and later so
 * that its PHP version guard can run there. It looks for a fixed list of newer
 * constructs, read from the tokens of the PHP running the tests:
 *   namespace declarations, short arrays and newer [] uses, ??, ::class, ...,
 *   **, <=>, yield, finally, fn and match expressions, nullsafe ->, attributes,
 *   anonymous classes, group use, use function/const, binary literals, <?=,
 *   argument and return types (scalar, callable or nullable), trailing commas
 *   in calls, named arguments, union types in catch, empty() on an expression,
 *   (new Foo)->bar() and new Foo()->bar().
 *
 * It is a guard rail for that list, not a full PHP 5.3 parser: for example it
 * does not look for static closures, dereferencing a class constant or a
 * closure call, or constant expressions. The real check is linting the main
 * file on an old PHP (WordPress 5.2 and later need PHP 5.6.20 anyway); this
 * keeps the common cases out between those runs.
 *
 * @package NotificationX
 */

// phpcs:disable -- Test tool.

class NX_Old_Php_Syntax {

	/**
	 * @param string $code PHP code.
	 * @return string[] "line N: construct" for each construct found.
	 */
	public static function find( $code ) {
		$found  = array();
		$tokens = array();
		foreach ( token_get_all( $code ) as $t ) {
			if ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				if ( T_COMMENT === $t[0] && 0 === strpos( $t[1], '#[' ) ) {
					$tokens[] = array( 'attr', '#[', $t[2] ); // Attribute, on a PHP that reads it as a comment.
				}
				continue;
			}
			$tokens[] = is_array( $t ) ? $t : array( $t, $t, null );
		}

		$named = array(
			'T_NAMESPACE'                 => 'namespace',
			'T_COALESCE'                  => '??',
			'T_COALESCE_EQUAL'            => '??=',
			'T_ELLIPSIS'                  => '...',
			'T_POW'                       => '**',
			'T_POW_EQUAL'                 => '**=',
			'T_SPACESHIP'                 => '<=>',
			'T_YIELD'                     => 'yield',
			'T_YIELD_FROM'                => 'yield from',
			'T_FINALLY'                   => 'finally',
			'T_FN'                        => 'fn',
			'T_MATCH'                     => 'match',
			'T_NULLSAFE_OBJECT_OPERATOR'  => '?->',
			'T_ATTRIBUTE'                 => 'attribute',
			'T_OPEN_TAG_WITH_ECHO'        => '<?=',
			'T_TRAIT'                     => 'trait',
			'T_NAME_QUALIFIED'            => null, // PHP 8 name tokens are fine.
		);
		$by_id = array();
		foreach ( $named as $const => $label ) {
			if ( null !== $label && defined( $const ) ) {
				$by_id[ constant( $const ) ] = $label;
			}
		}

		$line   = 1;
		$parens = array(); // Stack of '(' kinds: 'array', 'decl', 'catch', 'new', 'wrapnew', 'empty', 'call'.
		$count  = count( $tokens );
		for ( $i = 0; $i < $count; $i++ ) {
			list( $id, $text ) = $tokens[ $i ];
			if ( null !== $tokens[ $i ][2] ) {
				$line = $tokens[ $i ][2];
			}
			$prev  = $i > 0 ? $tokens[ $i - 1 ] : array( null, '', null );
			$prev2 = $i > 1 ? $tokens[ $i - 2 ] : array( null, '', null );
			$next  = $i + 1 < $count ? $tokens[ $i + 1 ] : array( null, '', null );

			if ( 'attr' === $id ) {
				$found[] = "line $line: attribute";
				continue;
			}
			if ( isset( $by_id[ $id ] ) ) {
				$found[] = "line $line: " . $by_id[ $id ];
				continue;
			}
			// fn / match on a PHP that reads them as names.
			if ( T_STRING === $id && in_array( strtolower( $text ), array( 'fn', 'match' ), true ) && '(' === $next[0]
				&& ! in_array( $prev[0], array( T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW ), true ) ) {
				$found[] = "line $line: " . strtolower( $text );
			}
			if ( T_CLASS === $id && T_DOUBLE_COLON === $prev[0] ) {
				$found[] = "line $line: ::class";
			}
			if ( T_CLASS === $id && T_NEW === $prev[0] ) {
				$found[] = "line $line: anonymous class";
			}
			if ( T_USE === $id && in_array( $next[0], array( T_FUNCTION, T_CONST ), true ) && 0 === count( $parens ) ) {
				$found[] = "line $line: use " . strtolower( $next[1] );
			}
			if ( T_NS_SEPARATOR === $id && '{' === $next[0] ) {
				$found[] = "line $line: group use";
			}
			if ( T_LNUMBER === $id && preg_match( '/^0b/i', $text ) ) {
				$found[] = "line $line: binary literal";
			}
			if ( '[' === $id ) {
				// PHP 5.3 allows [ only to read or write an element of a variable or property.
				$ok = in_array( $prev[0], array( T_VARIABLE, ']', '}' ), true )
					|| ( T_STRING === $prev[0] && in_array( $prev2[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON ), true ) );
				if ( ! $ok ) {
					$found[] = "line $line: short array or newer [] use";
				}
			}
			if ( '(' === $id ) {
				if ( in_array( $prev[0], array( T_ARRAY, T_LIST ), true ) ) {
					$kind = 'array';
				} elseif ( T_FUNCTION === $prev[0] || T_USE === $prev[0] || ( T_STRING === $prev[0] && T_FUNCTION === $prev2[0] ) ) {
					$kind = 'decl';
				} elseif ( T_CATCH === $prev[0] ) {
					$kind = 'catch';
				} elseif ( T_NEW === $prev2[0] ) {
					$kind = 'new';
				} elseif ( T_NEW === $next[0] ) {
					$kind = 'wrapnew';
				} elseif ( T_EMPTY === $prev[0] ) {
					$kind = 'empty';
					if ( T_VARIABLE !== $next[0] ) {
						$found[] = "line $line: empty() on an expression";
					}
				} else {
					$kind = 'call';
				}
				$parens[] = $kind;
			}
			if ( '|' === $id && 'catch' === end( $parens ) ) {
				$found[] = "line $line: union type in catch";
			}
			// Named argument: a name and a colon right after ( or , in a call.
			if ( T_STRING === $id && ':' === $next[0] && in_array( $prev[0], array( '(', ',' ), true )
				&& in_array( end( $parens ), array( 'call', 'new', 'wrapnew', 'empty' ), true ) ) {
				$found[] = "line $line: named argument";
			}
			if ( 'decl' === end( $parens ) ) {
				if ( '?' === $id ) {
					$found[] = "line $line: nullable type";
				}
				if ( ( T_CALLABLE === $id || ( T_STRING === $id && in_array( strtolower( $text ), array( 'int', 'float', 'string', 'bool', 'iterable', 'object', 'mixed' ), true ) ) )
					&& ( T_VARIABLE === $next[0] || '&' === $next[0] ) ) {
					$found[] = "line $line: scalar type";
				}
			}
			if ( ',' === $id && ')' === $next[0] && 'array' !== end( $parens ) ) {
				$found[] = "line $line: trailing comma";
			}
			if ( ')' === $id ) {
				$kind = array_pop( $parens );
				if ( 'decl' === $kind && ':' === $next[0] ) {
					$found[] = "line $line: return type";
				}
				if ( in_array( $kind, array( 'new', 'wrapnew' ), true ) && in_array( $next[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, '[' ), true ) ) {
					$found[] = "line $line: " . ( 'new' === $kind ? 'new Foo()->' : '(new Foo)->' );
				}
			}
		}
		return $found;
	}
}
