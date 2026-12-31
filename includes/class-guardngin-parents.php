<?php
/**
 * The .htaccess files above uploads. As soon as uploads has a rewrite rule of its own, Apache does not follow the
 * rewrite rules of the folders above it for uploads any more. This looks for the ones that would be missed there.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Parents
 */
class GuardNgin_Parents {

	/** What WordPress writes itself, also in a network, with or without a folder. */
	const WORDPRESS = '~^RewriteRule (\.\* - \[E=HTTP_AUTHORIZATION:%\{HTTP:Authorization\}\]|\^index\\\\\.php\$ - \[L\]|\^ - \[L\]|\. \S*index\.php \[L\]|\^\S*wp-admin\$ \S*wp-admin/ \[R=301,L\]|\^\S*\(wp-\(content\|admin\|includes\)\.\*\) \S+ \[L\]|\^\S*\(\.\*\\\\\.php\)\$ \S+ \[L\])$~';

	/** Conditions that only ask for the name of the website or for https. */
	const ADDRESS = '~^RewriteCond "?%\{(HTTPS|HTTP_HOST|SERVER_PORT|REQUEST_SCHEME|HTTP:X-Forwarded-Proto|HTTP:X-Forwarded-SSL|HTTP:CF-Visitor)\}~i';

	/** The exception for certificates, which hosting panels add to every rule. */
	const CERTIFICATE = '~^RewriteCond "?%\{REQUEST_URI\}"? "?!\S*(acme-challenge|cpanel-dcv|pki-validation|\.well-known)~i';

	/** Question before the button does it. */
	const CONFIRM = 'The rules above uploads that are named here will not work for uploads any more, and neither will the 5G and 6G firewall rules of All-In-One Security. Go on?';

	/**
	 * What a person must know before the button.
	 *
	 * @param array $lost Rules.
	 * @return string
	 */
	public static function warning( $lost ) {
		return 'Read this first: with a rule in uploads the server does not follow these rules from the folders above for uploads any more: ' . GuardNgin_Tools::join( $lost, 5 ) . '. When uploads needs them, such as against hotlinks or for private files, do not use the button.';
	}

	/**
	 * Rules above uploads that would not work for uploads any more.
	 *
	 * @return array One text per block or group of rules. Empty = nothing is missed.
	 */
	public static function lost() {
		$dir = wp_normalize_path( wp_get_upload_dir()['basedir'] );
		$out = array();
		// Other lines in uploads itself have switched them off already.
		if ( self::cuts( GuardNgin_Rules::others() ) ) {
			return $out;
		}
		while ( dirname( $dir ) !== $dir ) {
			$dir  = dirname( $dir );
			$file = rtrim( $dir, '/' ) . '/.htaccess';
			// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- folders above the website can be closed for PHP.
			if ( ! @file_exists( $file ) ) {
				continue;
			}
			$text = @is_readable( $file ) ? @file_get_contents( $file ) : false;
			// phpcs:enable
			if ( false === $text ) {
				$out[] = self::name( $file ) . ': cannot be read';
				continue;
			}
			foreach ( self::judge( $text ) as $what ) {
				$out[] = self::name( $file ) . ': ' . $what;
			}
			if ( self::cuts( $text ) ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Do rewrite rules in this content switch off the ones above it for certain?
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	private static function cuts( $text ) {
		$text = preg_replace( '~<IfModule\s+"?(mod_rewrite\.c|rewrite_module)"?\s*>~i', '', (string) $text );
		return 1 === preg_match( '~^\s*RewriteEngine\s+on\b~mi', $text ) && ! preg_match( '~^\s*<(If|Files|Limit)|^\s*RewriteOptions\b~mi', $text );
	}

	/**
	 * Name of a file for a person.
	 *
	 * @param string $file Path.
	 * @return string
	 */
	private static function name( $file ) {
		$root = wp_normalize_path( ABSPATH );
		return 0 === strpos( $file, $root ) ? substr( $file, strlen( $root ) ) : '.htaccess in the folder ' . basename( dirname( $file ) ) . ' above the website';
	}

	/**
	 * The rewrite rules in one file that matter for uploads.
	 *
	 * @param string $text Content.
	 * @return array Name of a block, or the first lines.
	 */
	public static function judge( $text ) {
		$out     = array();
		$block   = '';
		$if      = array();
		$referer = 1 === preg_match( '~# BEGIN All In One WP Security(?:(?!# END All In One).)*HTTP_REFERER~is', $text );
		$lines   = array_map(
			static function ( $line ) {
				return trim( preg_replace( '~\s+~', ' ', $line ) );
			},
			explode( "\n", preg_replace( '~\\\\\r?\n~', ' ', $text ) )
		);
		foreach ( $lines as $n => $line ) {
			if ( preg_match( '~^# ?(BEGIN|END) (.+)$~', $line, $m ) ) {
				$block = 'BEGIN' === $m[1] && self::closed( array_slice( $lines, $n + 1 ), $m[2] ) ? $m[2] : '';
				$if    = array();
			} elseif ( preg_match( '~^RewriteCond ~i', $line ) ) {
				$if[] = $line;
			} elseif ( preg_match( '~^RewriteRule ~i', $line ) ) {
				if ( ! self::harmless( $line, $if, $block, $referer ) ) {
					$own   = '' === $block || 'WordPress' === $block;
					$out[] = $own ? substr( implode( ' | ', array_merge( $if, array( $line ) ) ), 0, 200 ) : 'block "' . substr( $block, 0, 60 ) . '"';
				}
				$if = array();
			}
		}
		$out = array_values( array_unique( $out ) );
		return count( $out ) > 4 ? array_merge( array_slice( $out, 0, 4 ), array( 'and ' . ( count( $out ) - 4 ) . ' more' ) ) : $out;
	}

	/**
	 * Does a block have its own end? Without it nobody knows which of the lines after it belong to it.
	 *
	 * @param array  $lines Lines after its first one.
	 * @param string $name  Name. The last line can leave out a version: "BEGIN WP Rocket v3.20", "END WP Rocket".
	 * @return bool
	 */
	private static function closed( $lines, $name ) {
		foreach ( $lines as $line ) {
			if ( preg_match( '~^# ?(BEGIN|END) (.+)$~', $line, $m ) ) {
				return 'END' === $m[1] && 0 === strpos( $name . ' ', $m[2] . ' ' );
			}
		}
		return false;
	}

	/**
	 * Does uploads not need this rule?
	 *
	 * @param string $line    The rule.
	 * @param array  $if      Its conditions.
	 * @param string $block   Name of the block around it.
	 * @param bool   $referer All-In-One Security has a rule about the page that a visitor comes from.
	 * @return bool
	 */
	private static function harmless( $line, $if, $block, $referer ) {
		if ( preg_match( self::WORDPRESS, $line ) || 0 === strpos( $block, GuardNgin_Rules::MARK ) ) {
			return true;
		}
		if ( preg_match( '~^WP Rocket\b~', $block ) ) {
			return ! preg_match( '~\[[^\]]*\bF\b[^\]]*\]$~', $line );
		}
		if ( 'All In One WP Security' === $block ) {
			return ! $referer;
		}
		// A redirect to https or to the right name of the website: pictures are asked for with the right address anyway.
		if ( preg_match( '~^RewriteRule \S*uploads~i', $line ) ) {
			return false;
		}
		$address = preg_grep( self::ADDRESS, $if );
		return $address && count( $address ) + count( preg_grep( self::CERTIFICATE, $if ) ) === count( $if ) && preg_match( '~^RewriteRule \S+ "?(https?:|%\{)\S* \[([^\]]*,)?R(=30\d)?(,[^\]]*)?\]$~i', $line );
	}
}
