<?php
/**
 * The button "Check and fix", the card at the top after it, and who can solve a point. lane 155.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'house' ) as $gn_file ) {
	require_once $gn_file;
}
defined( 'GN_CHECK' ) || require_once __DIR__ . '/make-words.php';

/** The sentence of the card about repairs, and where its link leads. Empty = there is none. */
function did_say( $html ) {
	return preg_match( '~<p class="gn-did">(.*?)(?: <a class="gn-go" href="([^"]*)">([^<]*)<svg class="gn-arrow"[^>]*>.*?</svg></a>)?</p>~', $html, $m ) ? html_entity_decode( $m[1] ) . ( isset( $m[2] ) ? ' | ' . preg_replace( '~^.*\?~', '', html_entity_decode( $m[2] ) ) . ' | ' . $m[3] : '' ) : '';
}

/** A website that had a round with so many repairs, and with these points now. */
function did_site( $did, $items = array(), $breaks = array() ) {
	$GLOBALS['options'] = array( 'guardngin_breaks' => $breaks, GuardNgin_Runner::HISTORY => array( array( 'time' => time(), 'problems' => array(), 'log' => '', 'fixed' => 9, 'did' => $did ) ) );
	return gn_board( ...$items );
}

group( 'did: the card at the top', static function () {
	$t     = 'GuardNgin_Tools';
	$role  = $t::item( 'security-default-role', 'fix', 'Role', 'Detail.', 'default-role' );
	$hide  = $t::item( 'security-php-version', 'fix', 'PHP is shown', 'Detail.', 'hide-php' );
	$hsts  = $t::item( 'security-hsts', 'fix', 'No HSTS', 'Detail.', 'hsts' );
	$keys  = $t::item( 'security-aios-keys', 'fix', 'Keys', 'Detail.', 'aios-keys' );
	$waits = static function ( $low ) {
		$w = array( time() - 3600, 1, time() - 3600, time() );
		return array( 'seen' => time(), 'code' => 500, 'low' => $low, 'held' => array( 'hide-php' => $w, 'hsts' => $w ) );
	};
	$link  = ' | page=guardngin&tab=history&place=fixes | See what it did';
	same( 'nothing repaired, nothing waits: no sentence', '', did_say( did_site( 0 ) ) );
	same( 'one', 'GuardNgin fixed 1 thing.' . $link, did_say( did_site( 1 ) ) );
	same( 'eight, and two wait for the memory', 'GuardNgin fixed 8 things. 2 wait, because the website has too little memory.' . $link, did_say( did_site( 8, array( $role, $hide, $hsts ), $waits( 1 ) ) ) );
	same( 'another reason, one waits', 'GuardNgin fixed 8 things. 1 waits, because the website breaks off by itself now and then.' . $link, did_say( did_site( 8, array( $hide ), $waits( 0 ) ) ) );
	same( 'nothing was repaired, and something waits: no link', '2 repairs wait, because the website has too little memory.', did_say( did_site( 0, array( $hide, $hsts ), $waits( 1 ) ) ) );
	same( 'the night does it', 'GuardNgin fixed 2 things. 1 comes in the next night.' . $link, did_say( did_site( 2, array( $keys ) ) ) );
	// After the update some wait for the night. A time zone in which it is day now.
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	for ( $h = -11; $h <= 12; $h++ ) {
		$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
		if ( ! GuardNgin_Schedule::is_night() ) {
			break;
		}
	}
	$html = did_site( 2, array( $hide, $role ), array( 'night' => array( 'hide-php' => time() ) ) );
	same( 'what waits for the night after the update comes at night, and the website does not break off', 'GuardNgin fixed 2 things. 1 comes in the next night.' . $link, did_say( $html ) );
	$card = GuardNgin_Admin::card( 'security' );
	same( 'its point: no button, why, and no promise for the next check', array( 1, 1, 1 ), array( substr_count( $card, 'No button needed.</p>' ), substr_count( $card, 'GuardNgin waits with this until the next night, because' ), substr_count( $card, 'after the next check' ) ) );
	$GLOBALS['zone'] = $zone;
	same( 'a round of an older version', '', did_say( did_site( null ) ) );
	$css = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' );
	same( 'the link: bold, and no line below it, also not under the mouse', 1, substr_count( $css, '.gn a.gn-go, .gn a.gn-go:hover, .gn a.gn-go:focus { font-weight: 600; text-decoration: none;' ) );
	$GLOBALS['options'] = array();
	same( 'never checked: no sentence', '', did_say( GuardNgin_Board::board() ) );
} );

group( 'did: what is counted', static function () {
	$line = static function ( $fix, $more = array() ) {
		static $n = 0;
		return $more + array( 'key' => 'k' . ++$n, 'time' => time(), 'fix' => $fix, 'by' => 'automatic', 'ok' => true, 'message' => 'x', 'undone' => false );
	};
	$GLOBALS['options'] = array(
		GuardNgin_Fixes::LOG => array(
			$line( 'hsts' ), $line( 'hsts' ), $line( 'hide-php' ), $line( 'default-role', array( 'ok' => false ) ), $line( 'innodb', array( 'quiet' => true ) ),
			$line( 'close-includes', array( 'undone' => true ) ), $line( 'webp-rule', array( 'by' => 'anna' ) ),
		),
	);
	same( 'each thing once, only what worked, and only what GuardNgin did by itself', 2, GuardNgin_Fixes::did() );
	GuardNgin_Runner::finish();
	same( 'the end of the round keeps it', 2, GuardNgin_Runner::history()[0]['did'] );
	same( 'the next round begins at 0', 0, GuardNgin_Fixes::did() );
	$GLOBALS['options'] = array();
} );

group( 'did: the button has one name', static function () {
	same( 'the list of words makes the same', GuardNgin_Board::CHECK, GN_CHECK );
	$html = gn_board();
	same( 'on the page', 1, substr_count( $html, 'data-do="all">' . GuardNgin_Board::CHECK . '</button>' ) );
	$old = array();
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.{php,json}', GLOB_BRACE ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ), glob( GUARDNGIN_DIR . 'assets/*.js' ), array( GUARDNGIN_DIR . 'readme.txt' ) ) as $file ) {
		false === strpos( file_get_contents( $file ), 'Check now' ) || $old[] = basename( $file );
	}
	same( 'its old name is nowhere', array(), $old );
	same( 'the progress has both numbers, and the repairs theirs', array( 1, 1, 1 ), array( substr_count( GuardNgin_Board::GOING, '{n}' ), substr_count( GuardNgin_Board::GOING, '{all}' ), substr_count( GuardNgin_Board::FIXING, '{done}' ) ) );
} );

group( 'did: a point says who can solve it', static function () {
	$t   = 'GuardNgin_Tools';
	$GLOBALS['options'] = array();
	$can = static function ( ...$items ) {
		preg_match_all( '~<span class="gn-can">([^<]*)</span>~', gn_board( ...$items ), $m );
		return $m[1];
	};
	same( 'the hosting', array( 'For the hosting' ), $can( array( 'where' => 'hosting' ) + $t::item( 'php-memory', 'ask', 'Too little memory', 'Detail.' ) ) );
	same( 'the domain', array( 'For the domain' ), $can( array( 'where' => 'dns' ) + $t::item( 'email-spf', 'ask', 'No SPF', 'Detail.' ) ) );
	same( 'a person: it says nothing', array(), $can( $t::item( 'content-links', 'ask', 'Broken pages or links: 11', 'Detail.' ) ) );
	same( 'a place that nobody knows', array(), $can( array( 'where' => 'moon', 'who' => 'you' ) + $t::item( 'content-links', 'ask', 'Broken pages or links: 11', 'Detail.' ) ) );
	same( 'a button here does it', array(), $can( $t::item( 'security-registration', 'fix', 'Anyone', 'Detail.', 'registration-off' ) ) );
	same( 'a notice says nothing of it', array(), $can( $t::item( 'speed-rocket', 'ask', 'WP Rocket', 'Detail.' ) ) );
	same( 'GuardNgin does it', array(), $can( $t::item( 'security-default-role', 'fix', 'Role', 'Detail.', 'default-role' ) ) );
	$GLOBALS['options'] = array();
} );

group( 'did: a point that GuardNgin does by itself', static function () {
	$t    = 'GuardNgin_Tools';
	$card = static function ( $fix, $breaks = array() ) use ( $t ) {
		$GLOBALS['options'] = array( 'guardngin_breaks' => $breaks );
		$GLOBALS['row'] = preg_match_all( '~GuardNgin (?:is on it|waits)(?=<)~', gn_board( $t::item( 'security-x', 'fix', 'X', 'Detail.', $fix ) ), $m ) ? $m[0] : array();
		$html = GuardNgin_Admin::card( 'security' );
		return array( substr_count( $html, 'No button needed' ), substr_count( $html, 'after the next check' ), substr_count( $html, 'GuardNgin waits with this' ), substr_count( $html, 'data-do="fix"' ), preg_match( '~GuardNgin (?:is on it|waits)(?=<)~', $html, $m ) ? $m[0] : '' );
	};
	same( 'no button, and when it comes', array( 1, 1, 0, 0, 'GuardNgin is on it' ), $card( 'hide-php' ) );
	same( 'the row and the area say it', array( 'GuardNgin is on it' ), array_values( array_unique( $GLOBALS['row'] ) ) );
	same( 'it waits: why, and no promise for the next check', array( 1, 0, 1, 0, 'GuardNgin waits' ), $card( 'hide-php', array( 'held' => array( 'hide-php' => array( time(), 0, 0, time() ) ) ) ) );
	same( 'the row and the area say that too', array( 'GuardNgin waits' ), array_values( array_unique( $GLOBALS['row'] ) ) );
	$GLOBALS['options'] = array();
} );
