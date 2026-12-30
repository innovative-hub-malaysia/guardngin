<?php
/**
 * Make a key pair for signing releases. Needed once.
 *
 * The private key goes to stdout only, so send it straight into a password store:
 *   php bin/make-key.php | <store the text>
 * The public key goes to stderr: put it in GuardNgin_Updates::PUBLIC_KEY.
 *
 * @package GuardNgin
 */

if ( stream_isatty( STDOUT ) ) {
	fwrite( STDERR, "The private key would be shown on the screen. Send the output into a password store with a pipe.\n" );
	exit( 1 );
}
$pair = sodium_crypto_sign_keypair();
fwrite( STDOUT, base64_encode( sodium_crypto_sign_secretkey( $pair ) ) );
fwrite( STDERR, 'Public key for GuardNgin_Updates::PUBLIC_KEY: ' . base64_encode( sodium_crypto_sign_publickey( $pair ) ) . "\n" );
