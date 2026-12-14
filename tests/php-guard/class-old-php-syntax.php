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
 *   argument and return types (scalar or nullable), and trailing commas in
 *   calls.
 *
 * It is a guard rail for that list, not a full PHP 5.3 parser. The real check
 * is linting the main file on an old PHP; this keeps the obvious cases out
 * between those runs.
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
		$parens = array(); // Stack of '(' kinds: 'array', 'decl', 'call'.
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
				} else {
					$kind = 'call';
				}
				$parens[] = $kind;
			}
			if ( 'decl' === end( $parens ) ) {
				if ( '?' === $id ) {
					$found[] = "line $line: nullable type";
				}
				if ( T_STRING === $id && in_array( strtolower( $text ), array( 'int', 'float', 'string', 'bool', 'iterable', 'object', 'mixed' ), true )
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
			}
		}
		return $found;
	}
}
