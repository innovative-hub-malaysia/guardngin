<?php
/**
 * Sign a release: php bin/sign-release.php build/guardngin-1.0.1.zip [--urgent]
 *
 * Reads the private key only from the environment variable GUARDNGIN_SIGNING_KEY and never prints it.
 * Writes <zip>.sig next to the zip, and <zip>.info with the time of the release: the websites install it within 48 hours
 * after that. --urgent = all of them at once. Version and public key come from the zip itself, so a zip that the sites would
 * refuse cannot be signed by mistake.
 *
 * @package GuardNgin
 */

/**
 * Stop with a reason.
 *
 * @param string $why Reason.
 */
function stop( $why ) {
	fwrite( STDERR, "Not signed: $why\n" );
	exit( 1 );
}

$secret = base64_decode( trim( (string) getenv( 'GUARDNGIN_SIGNING_KEY' ) ), true );
putenv( 'GUARDNGIN_SIGNING_KEY' );
if ( ! is_string( $secret ) || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen( $secret ) ) {
	stop( 'GUARDNGIN_SIGNING_KEY is not set, or it is not a private key.' );
}
$zip  = isset( $argv[1] ) ? $argv[1] : '';
$open = new ZipArchive();
if ( ! is_file( $zip ) || true !== $open->open( $zip ) ) {
	stop( 'the zip cannot be opened.' );
}
$main = (string) $open->getFromName( 'guardngin/guardngin.php' );
$code = (string) $open->getFromName( 'guardngin/includes/class-guardngin-updates.php' );
$made = $open->statName( 'guardngin/guardngin.php' );
$open->close();
if ( ! preg_match( '~^ \* Version:\s*([\d.]+)\s*$~m', $main, $m ) || basename( $zip ) !== 'guardngin-' . $m[1] . '.zip' ) {
	stop( 'the version in the zip and its file name are not the same.' );
}
$version = $m[1];
$public  = base64_encode( sodium_crypto_sign_publickey_from_secretkey( $secret ) );
if ( ! preg_match( "~const PUBLIC_KEY = '([^']*)';~", $code, $m ) || ! hash_equals( $m[1], $public ) ) {
	stop( 'PUBLIC_KEY in the zip does not belong to this private key.' );
}
// The websites refuse a release that is older than one that they have seen, so its time must be right.
if ( ! $made || time() < $made['mtime'] - 86400 ) {
	stop( 'the clock of this computer is behind the files in the zip.' );
}
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/class-guardngin-updates.php';
$signature = sodium_crypto_sign_detached( GuardNgin_Updates::message( $zip, $version ), $secret );
$time      = time();
$urgent    = in_array( '--urgent', $argv, true ) ? 1 : 0;
$info      = sodium_crypto_sign_detached( GuardNgin_Updates::info_message( $version, $time, $urgent ), $secret );
sodium_memzero( $secret );
file_put_contents( $zip . '.sig', base64_encode( $signature ) . "\n" );
file_put_contents( $zip . '.info', "$time\n$urgent\n" . base64_encode( $info ) . "\n" );
fwrite( STDOUT, "signed $zip, version $version" . ( $urgent ? ', URGENT: all websites at once' : '' ) . "\n" );
