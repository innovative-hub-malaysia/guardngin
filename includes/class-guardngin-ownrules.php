<?php
/**
 * lane 155. A .htaccess in a folder of uploads: does it open what the rule above it closes?
 *
 * Apache does not hand the rewrite rules of a folder down to one that has rewrite rules of its own. And whoever can put a file there can
 * put a .htaccess beside it that makes a program of an image. Many plugins write such a file to close their folder: these are fine.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Ownrules
 */
class GuardNgin_Ownrules {

	/** What runs a file: the handler or the type, never the ending of a file. */
	const RUNS = '~php|cgi|fcgi|proxy:|server-parsed|perl|python|ruby|lsapi~i';

	/**
	 * The lines of a .htaccess that let a server run files, or that open PHP files again.
	 *
	 * @param string $text Content.
	 * @return array Lines.
	 */
	public static function runs( $text ) {
		$out  = array();
		$in   = array(); // The sections for files that we are in: does each one mean a PHP file? <If> and <Else> can, and they come after all others.
		$text = (string) $text;
		// Without the right to run programs the server refuses the file. That is an old way to close a folder.
		$closed = preg_match( '~^[ \t]*Options\b[^\n]*-ExecCGI~mi', $text );
		foreach ( self::lines( $text ) as $line ) {
			if ( preg_match( '~^<(/?)(Files|FilesMatch|If|ElseIf|Else)\b\s*(.*)>~i', $line, $m ) ) {
				if ( $m[1] ) {
					array_pop( $in );
				} else {
					$in[] = 0 !== stripos( $m[2], 'files' ) || self::means_php( 'filesmatch' === strtolower( $m[2] ), trim( $m[3] ) );
				}
				continue;
			}
			$word = preg_split( '~\s+~', $line, 3 );
			$name = strtolower( $word[0] );
			$what = isset( $word[1] ) ? trim( $word[1], '"\'' ) : '';
			$last = isset( $word[2] ) ? trim( $word[2], '"\'' ) : '';
			if ( in_array( $name, array( 'addhandler', 'sethandler', 'addtype', 'forcetype', 'action' ), true ) ) {
				$bad = preg_match( self::RUNS, $what ) && ! ( $closed && preg_match( '~^(cgi-script|fcgid-script|fastcgi-script)$~i', $what ) );
			} elseif ( in_array( $name, array( 'php_flag', 'php_admin_flag', 'php_value', 'php_admin_value' ), true ) ) {
				$bad = preg_match( '~^auto_(prepend|append)_file$~i', $what ) ? ! in_array( strtolower( $last ), array( '', 'none' ), true ) : 'engine' === strtolower( $what ) && preg_match( '~^(on|1|true|yes)$~i', $last );
			} elseif ( 'rewriterule' === $name ) {
				$bad = preg_match( '~\[[^\]]*\b(?:H|handler|T|type)=([^,\]]+)~i', $line, $m ) && preg_match( self::RUNS, $m[1] );
			} elseif ( ( 'require' === $name && preg_match( '~^all\s+granted~i', $what . ' ' . $last ) ) || ( 'allow' === $name && preg_match( '~^from\s+all~i', $what . ' ' . $last ) ) ) {
				// For the whole folder it opens nothing: the lines for files of the folder above come after it. For PHP files it does.
				$bad = $in && ! in_array( false, $in, true );
			} else {
				$bad = false;
			}
			if ( $bad ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Does this folder have rewrite rules of its own? Then the server does not look at the ones above.
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	public static function rewrites( $text ) {
		return (bool) preg_grep( '~^Rewrite(Engine|Rule|Cond|Base|Options)\b~i', self::lines( $text ) );
	}

	/**
	 * Lines without remarks. A line that ends with \ goes on in the next one.
	 *
	 * @param string $text Content.
	 * @return array
	 */
	private static function lines( $text ) {
		return array_values(
			array_filter(
				array_map( 'trim', explode( "\n", preg_replace( '~\\\\\r?\n~', ' ', (string) $text ) ) ),
				static function ( $line ) {
					return '' !== $line && '#' !== $line[0];
				}
			)
		);
	}

	/**
	 * Is a section for files also for PHP files?
	 *
	 * @param bool   $match Is it a pattern of <FilesMatch>?
	 * @param string $what  Name or pattern.
	 * @return bool Also when nobody can read the pattern.
	 */
	private static function means_php( $match, $what ) {
		if ( ! $match && '~' === substr( $what, 0, 1 ) ) {
			$match = true;
			$what  = trim( substr( $what, 1 ) );
		}
		$what = trim( $what, '"\'' );
		foreach ( array( 'x.php', 'x.phtml', 'index.php' ) as $file ) {
			$is = $match ? @preg_match( "\x01" . $what . "\x01", $file ) : preg_match( '~^' . strtr( preg_quote( $what, '~' ), array( '\*' => '.*', '\?' => '.' ) ) . '$~i', $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a pattern of somebody else.
			if ( 0 !== $is ) {
				return true;
			}
		}
		return false;
	}
}
