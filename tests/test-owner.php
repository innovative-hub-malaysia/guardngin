<?php
/**
 * Tests of the reader: who looks at a page of GuardNgin owns the website, so a text says "you" and "your enquiries". Nothing on it is
 * written for the people who look after many websites.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';

/** Words for another reader. */
const OWNER_NOT = '~\b(?:(?:the|a|our|ask|for|new) clients?|this company|(?:the|our) team|of the team|one of us|after a yes|may we|hand it over|intern|senior|maintenance (?:work from|company)|from maintenance work|(?:belongs?|comes?|goes) to us|(?:let|ask|for|of|by|not) the owner(?! (?:of the files?|now)\b)|owner of the website)\b~i';

/** Texts with a reason. */
const OWNER_MAY = array(
	// Takes a part out of sentences that older versions have saved.
	'~, the team [^,.;()]+~',
);

/**
 * Every text with more than one word in a file of PHP.
 *
 * @param string $file File.
 * @return array
 */
function owner_texts( $file ) {
	$out = array();
	foreach ( token_get_all( file_get_contents( $file ) ) as $t ) {
		if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && false !== strpos( $t[1], ' ' ) ) {
			$out[] = T_CONSTANT_ENCAPSED_STRING === $t[0] ? stripslashes( substr( $t[1], 1, -1 ) ) : $t[1];
		}
	}
	return $out;
}

group( 'owner: every text', static function () {
	$n    = 0;
	$left = array();
	foreach ( array( '', 'admin/', 'includes/', 'includes/checks/' ) as $dir ) {
		foreach ( (array) glob( GUARDNGIN_DIR . $dir . '*.php' ) as $file ) {
			foreach ( owner_texts( $file ) as $text ) {
				++$n;
				// The table with the older words has both, side by side.
				if ( 'class-guardngin-words.php' !== basename( $file ) && preg_match( OWNER_NOT, $text ) && ! in_array( $text, OWNER_MAY, true ) ) {
					$left[] = basename( $file ) . ': ' . $text;
				}
			}
		}
	}
	same( 'owner: the files were read', true, $n > 5000 );
	same( 'owner: no sentence for another reader', array(), $left );
	$list = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true );
	$bad  = array();
	array_walk_recursive( $list, static function ( $text, $key ) use ( &$bad ) {
		if ( is_string( $text ) && preg_match( OWNER_NOT, $text ) ) {
			$bad[] = $text;
		}
	} );
	same( 'owner: none in the words of the page', array(), $bad );
	foreach ( (array) glob( GUARDNGIN_DIR . 'assets/*.js' ) as $file ) {
		same( 'owner: ' . basename( $file ), 0, preg_match( OWNER_NOT, preg_replace( array( '~/\*.*?\*/~s', '~^\s*//.*$~m' ), '', file_get_contents( $file ) ) ) );
	}
	same( 'owner: "View details" of the plugin', array(), array_values( preg_grep( OWNER_NOT, file( GUARDNGIN_DIR . 'readme.txt' ) ) ) );
	same( 'owner: the test sees such a sentence', 4, count( preg_grep( OWNER_NOT, array( 'Give them to the client.', 'Tell the team.', 'Let the owner look first.', 'After a yes: press it.', 'PHP runs as the owner of the files.', 'Your enquiries' ) ) ) );
} );

group( 'owner: what older versions have saved', static function () {
	$w = 'GuardNgin_Words';
	foreach ( array(
		'Noted: the client knows about 3. GuardNgin counts from 0 again.' => 'Noted: you know about 3. GuardNgin counts from 0 again.',
		'The client has these enquiries now'                              => 'You have these enquiries now',
		'The client is losing enquiries.'                                 => 'You are losing enquiries.',
		'It says what is wrong. Then tell the team.'                      => 'It says what is wrong. Then press "Need help?" and tell us.',
		'the hosting company, somebody of the team, or a hacker.'         => 'the hosting company, a colleague, or a hacker.',
		'They stay until the owner of the website decides about them.'    => 'They stay until you decide about them.',
	) as $old => $new ) {
		same( "owner: saved: $old", $new, $w::plain( $old ) );
	}
} );
