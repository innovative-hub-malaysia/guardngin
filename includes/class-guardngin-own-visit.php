<?php
/**
 * Is this request one of our own? Then it is no visit, and no list shows it.
 *
 * Ours is a request of GuardNgin or of our tools, one that comes from the server itself, and one of a person who is logged in and may
 * edit pages.
 *
 * ONLY FOR NUMBERS THAT A PERSON READS: addresses that are not found, visits of a redirect. Anybody can write the word into his
 * request. It gives no right, and it hides nothing but this one visit from the statistics. So whatever looks for an attack (logins,
 * changed files, new administrators, the break-in check) must never ask here. tests/test-missing.php has the list of who may.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Own_Visit
 */
class GuardNgin_Own_Visit {

	/** This word is in the user agent, or this header is there, whatever it says: X-GuardNgin-Test. */
	const WORD   = 'GuardNgin';
	const HEADER = 'HTTP_X_GUARDNGIN_TEST';

	/**
	 * What a program in front of the website says about a visitor. With one of these, the address of the server is only the address of that
	 * program (nginx, Varnish, a tunnel): every visitor has it then, and it says nothing.
	 */
	const FRONT = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_CLIENT_IP', 'HTTP_FORWARDED', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_VARNISH', 'HTTP_VIA' );

	/**
	 * This request.
	 *
	 * @return bool
	 */
	public static function is() {
		if ( isset( $_SERVER[ self::HEADER ] ) || false !== stripos( self::value( 'HTTP_USER_AGENT' ), self::WORD ) ) {
			return true;
		}
		if ( in_array( self::ip( self::value( 'REMOTE_ADDR' ) ), self::server(), true ) && ! array_intersect_key( array_flip( self::FRONT ), $_SERVER ) ) {
			return true;
		}
		return function_exists( 'wp_get_current_user' ) && is_user_logged_in() && current_user_can( 'edit_posts' );
	}

	/**
	 * The same for the list of the plugin Redirection, as a condition of MySQL: lines that are not ours. Who was logged in is not in that
	 * list. There is no percent sign in it, so it can stand in a question with values.
	 *
	 * @param string $table Its table, with the columns agent, ip and created.
	 * @return string
	 */
	public static function none_in( $table ) {
		$no = "( agent IS NULL OR LOCATE( '" . strtolower( self::WORD ) . "', LOWER(agent) ) = 0 )";
		return self::tells( $table ) ? "$no AND ( ip IS NULL OR ip NOT IN ( " . self::listed() . ' ) )' : $no;
	}

	/**
	 * Does that list tell one visitor from another? Not when all lines have the address of the server: that is a program in front of the
	 * website then, and every visitor comes through it. And not when nobody keeps addresses.
	 *
	 * @param string $table See none_in().
	 * @return bool
	 */
	public static function tells( $table ) {
		global $wpdb;
		return (bool) $wpdb->get_var( "SELECT 1 FROM `$table` WHERE ip <> '' AND ip NOT IN ( " . self::listed() . ' ) LIMIT 1' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The addresses of this server for a question to the database: only what filter_var() has taken as an address.
	 *
	 * @return string
	 */
	private static function listed() {
		return "'" . implode( "', '", self::server() ) . "'";
	}

	/**
	 * Addresses of this server.
	 *
	 * @return array
	 */
	private static function server() {
		return array_values( array_unique( array_filter( array( '127.0.0.1', '::1', self::ip( self::value( 'SERVER_ADDR' ) ) ) ) ) );
	}

	/**
	 * An address in one way of writing. ::ffff:192.0.2.1 is 192.0.2.1.
	 *
	 * @param string $ip Address.
	 * @return string Empty when it is none.
	 */
	private static function ip( $ip ) {
		return (string) filter_var( strtolower( preg_replace( '~^::ffff:(?=\d+\.)~i', '', trim( $ip, ' []' ) ) ), FILTER_VALIDATE_IP );
	}

	/**
	 * A value of this request. It is only compared, and never kept.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function value( $name ) {
		return isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ? $_SERVER[ $name ] : ''; // phpcs:ignore WordPress.Security
	}
}
