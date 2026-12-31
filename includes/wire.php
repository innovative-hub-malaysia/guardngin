<?php
/**
 * What travels between a website and the portal, for the plugin. docs/CONTRACT.md is the text to this.
 *
 * The same rules as wire.py. PHP 7.4 to 8.4, sodium or the sodium_compat of WordPress. Copy it, change nothing.
 *
 * @package GuardNgin
 */

/**
 * Base64 of exactly this many bytes, written the one right way.
 *
 * @param mixed $text Base64.
 * @param int   $size Bytes.
 * @return string|false
 */
function guardngin_decode( $text, $size ) {
	$raw = is_string( $text ) ? base64_decode( $text, true ) : false;
	return is_string( $raw ) && strlen( $raw ) === $size && base64_encode( $raw ) === $text ? $raw : false;
}

/**
 * Short name of a public key.
 *
 * @param string $public_key Base64.
 * @return string Empty when it is not a key.
 */
function guardngin_key_id( $public_key ) {
	$raw = guardngin_decode( $public_key, 32 );
	return false === $raw ? '' : substr( hash( 'sha256', $raw ), 0, 32 );
}

/**
 * The bytes that are signed.
 *
 * @param string $door connect or report.
 * @param string $body Body, exactly as it is sent.
 * @return string
 */
function guardngin_signed_bytes( $door, $body ) {
	return 'guardngin portal 1 ' . $door . "\n" . $body;
}

/**
 * Sign a body.
 *
 * @param string $door        connect or report.
 * @param string $body        Body.
 * @param string $private_key Second half of sodium_crypto_sign_keypair(), 64 raw bytes.
 * @return string Base64.
 */
function guardngin_sign( $door, $body, $private_key ) {
	return base64_encode( sodium_crypto_sign_detached( guardngin_signed_bytes( $door, $body ), $private_key ) );
}

/**
 * Is the signature right? The plugin does not need this, the check does.
 *
 * @param string $door       connect or report.
 * @param string $body       Body.
 * @param string $public_key Base64.
 * @param string $signature  Base64.
 * @return bool
 */
function guardngin_signature_ok( $door, $body, $public_key, $signature ) {
	$key  = guardngin_decode( $public_key, 32 );
	$sign = guardngin_decode( $signature, 64 );
	if ( false === $key || false === $sign ) {
		return false;
	}
	try {
		return true === sodium_crypto_sign_verify_detached( $sign, guardngin_signed_bytes( $door, $body ), $key );
	} catch ( Throwable $e ) {
		return false;
	}
}

/**
 * Host without www, port when it is not the usual one, path.
 *
 * @param mixed $address Stored home address.
 * @return string Empty when it is not an address we accept.
 */
function guardngin_site_name( $address ) {
	if ( ! is_string( $address ) || '' === $address || strlen( $address ) > 200 || preg_match( '~[\s\\\\?#@\x00-\x1f\x7f]~', $address ) ) {
		return '';
	}
	if ( ! preg_match( '~^https?://([^/:\[\]]+)(?::(\d{1,5}))?((?:/[^/]+)*)/*$~i', $address, $m ) ) {
		return '';
	}
	$host = strtolower( $m[1] );
	$port = '' === $m[2] ? 80 : (int) $m[2];
	if ( $port < 1 || $port > 65535 || ! preg_match( '~^[a-z0-9_\x80-\xff](?:[a-z0-9_\x80-\xff-]*[a-z0-9_\x80-\xff])?(?:\.[a-z0-9_\x80-\xff](?:[a-z0-9_\x80-\xff-]*[a-z0-9_\x80-\xff])?)*$~D', $host ) ) {
		return '';
	}
	if ( 0 === strpos( $host, 'www.' ) && false !== strpos( substr( $host, 4 ), '.' ) ) {
		$host = substr( $host, 4 );
	}
	return $host . ( 80 === $port || 443 === $port ? '' : ':' . $port ) . $m[3];
}

/**
 * Answer to "alive".
 *
 * @param string $number Random number of the portal, 32 letters 0-9a-f.
 * @param string $key_id Key id, fresh from the database.
 * @return string
 */
function guardngin_alive_answer( $number, $key_id ) {
	return 'guardngin:' . hash( 'sha256', "guardngin alive\n" . $number . "\n" . $key_id );
}
