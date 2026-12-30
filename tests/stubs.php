<?php
/**
 * The few WordPress functions that the tested code needs. As strict as the real ones, not kinder.
 *
 * @package GuardNgin
 */

$GLOBALS['options'] = array();
$GLOBALS['mails']   = array();
$GLOBALS['mail_ok'] = true;

function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['options'] ) ? $GLOBALS['options'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	// WordPress gives numbers back as text after a new page load.
	$GLOBALS['options'][ $k ] = is_scalar( $v ) ? (string) $v : $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['options'][ $k ] );
	return true;
}
function is_email( $e ) {
	return is_string( $e ) && filter_var( $e, FILTER_VALIDATE_EMAIL ) ? $e : false;
}
function sanitize_email( $e ) {
	return preg_replace( '/[^a-z0-9+_.@-]/i', '', $e );
}
function sanitize_user( $u ) {
	return trim( preg_replace( '~<[^>]*>|&.+?;~', '', $u ) );
}
function sanitize_key( $k ) {
	return is_scalar( $k ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ) : '';
}
function wp_strip_all_tags( $t ) {
	return trim( strip_tags( (string) $t ) );
}
function wp_parse_url( $u, $p = -1 ) {
	return parse_url( $u, $p );
}
function home_url( $p = '' ) {
	return 'https://www.example.com' . $p;
}
function admin_url( $p = '' ) {
	return 'https://www.example.com/wp-admin/' . $p;
}
function wp_normalize_path( $p ) {
	return str_replace( '\\', '/', $p );
}
function wp_list_pluck( $l, $f ) {
	return array_map(
		static function ( $i ) use ( $f ) {
			return $i[ $f ];
		},
		$l
	);
}
function wp_mail( $to, $subject, $body ) {
	$GLOBALS['mails'][] = compact( 'to', 'subject', 'body' );
	return $GLOBALS['mail_ok'];
}
function wp_generate_password( $n = 12, $s = true ) {
	return substr( bin2hex( random_bytes( $n ) ), 0, $n );
}
function is_user_logged_in() {
	return false;
}
function get_role( $r ) {
	return in_array( $r, array( 'subscriber', 'customer', 'administrator' ), true ) ? (object) array( 'name' => $r ) : null;
}
function wp_date( $f, $t = null ) {
	return gmdate( $f, $t ? $t : time() );
}
function trailingslashit( $p ) {
	return rtrim( $p, '/' ) . '/';
}
function wp_convert_hr_to_bytes( $value ) {
	$value = strtolower( trim( $value ) );
	$bytes = (int) $value;

	if ( str_contains( $value, 'g' ) ) {
		$bytes *= GB_IN_BYTES;
	} elseif ( str_contains( $value, 'm' ) ) {
		$bytes *= MB_IN_BYTES;
	} elseif ( str_contains( $value, 'k' ) ) {
		$bytes *= KB_IN_BYTES;
	}

	// Deal with large (float) values which run into the maximum integer size.
	return min( $bytes, PHP_INT_MAX );
}
