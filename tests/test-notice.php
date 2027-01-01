<?php
/**
 * Tests of "who": every point says who can solve it, and in wp-admin only what a person there can do is a thing to do.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

// This part alone: only the helpers of the other parts, not their tests. With other parts it comes last.
foreach ( array( 'look' => array( 'gn_board', 'gn_titles' ), 'truth' => array( 'gn_top', 'gn_area', 'gn_gap' ), 'where' => array( 'points', 'placed' ) ) as $guardngin_part => $guardngin_names ) {
	foreach ( $guardngin_names as $guardngin_name ) {
		if ( ! function_exists( $guardngin_name ) && preg_match( '~^function ' . $guardngin_name . '\(.*?^}~ms', file_get_contents( __DIR__ . "/test-$guardngin_part.php" ), $guardngin_m ) ) {
			eval( $guardngin_m[0] ); // phpcs:ignore Squiz.PHP.Eval -- a function of our own tests.
		}
	}
}

/**
 * The block for our team.
 *
 * @param string $html Dashboard.
 * @return string
 */
function gn_team( $html ) {
	return preg_match( '~<section class="gn-part gn-team">.*?</section>~s', $html, $m ) ? $m[0] : '';
}

group( 'who: the answer of one point', static function () {
	$t = 'GuardNgin_Tools';
	$w = static function ( $item ) {
		$item = placed( $item );
		return isset( $item['who'] ) ? $item['who'] : '';
	};
	same( 'who: hosting is work for us', 'team', $w( $t::item( 'php-version', 'ask', 'x' ) ) );
	same( 'who: the domain too', 'team', $w( $t::item( 'email-dkim', 'ask', 'x' ) ) );
	same( 'who: the hosting, but emails and orders can get lost', array( 'you', '' ), array( $w( $t::item( 'pictures-space', 'ask', 'x' ) ), $w( $t::item( 'pictures-space', 'ok', 'x' ) ) ) );
	same( 'who: that keeps the place', 'hosting', placed( $t::item( 'pictures-space', 'ask', 'x' ) )['where'] );
	same( 'who: old plugins', 'team', $w( $t::item( 'updates-old', 'ask', 'x' ) ) );
	same( 'who: a name with a star', array( 'team', 'you' ), array( $w( $t::item( 'updates-closed-some-gallery', 'ask', 'x' ) ), $w( $t::item( 'forms-config-9', 'ask', 'x' ) ) ) );
	same( 'who: a link that a person can correct', 'you', $w( $t::item( 'content-links', 'ask', 'x' ) ) );
	same( 'who: a point that nobody has decided is never quiet', 'you', $w( $t::item( 'brand-new', 'ask', 'x' ) ) );
	same( 'who: a button is for a person here', 'you', $w( $t::item( 'vault-old', 'fix', 'x', '', 'vault-import' ) ) );
	same( 'who: an idea is for the client', 'client', $w( $t::tip( 'content-videos', 'x', 'y', 'z' ) ) );
	same( 'who: comments', 'client', $w( $t::item( 'settings-waiting-comments', 'ask', 'x' ) ) );
	same( 'who: nothing is asked', array( '', '' ), array( $w( $t::item( 'content-links', 'ok', 'x' ) ), $w( $t::item( 'updates-holes-private', 'info', 'x' ) ) ) );
	same( 'who: information about the hosting', 'team', $w( $t::item( 'php-zlib', 'info', 'x' ) ) );
	same( 'who: the check knows it better', array( 'client', 'team' ), array( $w( $t::item( 'content-links', 'ask', 'x' ) + array( 'who' => 'client' ) ), $w( $t::item( 'content-links', 'ask', 'x' ) + array( 'who' => 'team' ) ) ) );
	same( 'who: nonsense does not count', 'you', $w( $t::item( 'content-links', 'ask', 'x' ) + array( 'who' => '<b>' ) ) );
	same( 'who: a check that stops', array( 'team', 'team', 'you' ), array( $w( $t::item( 'files-not-finished', 'ask', 'x' ) ), $w( $t::item( 'speed-not-finished-2', 'ask', 'x' ) ), $w( $t::item( 'hacked-not-finished-1', 'ask', 'x' ) ) ) );
	same( 'who: a break-in check that could not look', 'you', $w( $t::item( 'hacked-google', 'ask', 'x' ) + array( 'unknown' => 'never' ) ) );
	same( 'who: the status and the place stay as they were', array( 'ask', 'hosting' ), array( placed( $t::item( 'php-version', 'ask', 'x' ) )['status'], placed( $t::item( 'php-version', 'ask', 'x' ) )['where'] ) );
} );

group( 'who: every point is decided', static function () {
	// A new point must be in GuardNgin_Tools::WHERE or WHO, or here: a person in wp-admin can solve it.
	$you = array(
		'backup-complete', 'backup-incomplete', 'backup-empty-files', 'cache-bloat',
		'updates-plugins', 'updates-hole-*',
		'security-admins', 'security-display-name', 'security-registration', 'security-home-page', 'security-old-logins', 'security-copies', 'security-plugin',
		'hacked-not-compared*', 'hacked-database',
		'speed-cache-life', 'cache-rocket-cdn', 'cache-gallery',
		'pictures-webp',
		'settings-comments', 'settings-home', 'settings-privacy', 'settings-search', 'content-404-page', 'house-files', 'settings-timezone',
		'house-myisam', 'house-empty-files', 'house-downloads', 'house-transients',
		'forms-page-*', 'forms-test-*', 'forms-whatsapp',
		'content-links', 'content-no-picture', 'content-pictures', 'content-shown',
		'maillog', 'maillog-enquiries',
		'vault', 'vault-unsent', 'vault-partly', 'vault-past',
		// lane redirect
		'redirect-suggest', 'redirect-dead', 'redirect-circle', 'redirect-other',
		// An enquiry, an order or the backup can get lost, see test-loud.php.
		'backup-plugin', 'backup-schedule-*', 'content-slow', 'content-robots', 'forms-config-*', 'security-aios-off', 'security-aios-keys', 'settings-address', 'settings-admin-email', 'email-way',
	);
	$not = array();
	foreach ( points() as $id => $calls ) {
		// Only good news, information or an idea: nobody has to do anything.
		if ( ! preg_match( "~'(?:ask|fix)'~", $calls ) ) {
			continue;
		}
		$known = isset( GuardNgin_Tools::WHERE['ask'][ $id ] );
		foreach ( array_merge( $you, ...array_values( GuardNgin_Tools::WHO ) ) as $name ) {
			$known = $known || rtrim( $name, '*' ) === $id || ( '*' === substr( $name, -1 ) && 0 === strpos( $id, substr( $name, 0, -1 ) ) );
		}
		if ( ! $known ) {
			$not[] = $id;
		}
	}
	same( 'who: decided', array(), $not );
	$all = array_merge( ...array_values( GuardNgin_Tools::WHO ) );
	same( 'who: in one list only', array(), array_values( array_merge( array_intersect( $all, $you ), array_intersect( $all, array_keys( GuardNgin_Tools::WHERE['ask'] ) ) ) ) );
	same( 'who: never twice', count( $all ), count( array_unique( $all ) ) );
} );

group( 'who: the dashboard', static function () {
	$t    = 'GuardNgin_Tools';
	$html = gn_board( $t::item( 'php-version', 'ask', 'PHP 7.4 is too old', 'Ask the hosting company.' ), $t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 3' ), $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) );
	same( 'board: only what a person can do is counted', array( '1 thing to do', array( '11 links lead nowhere' ), array( 'The server version is too old', '3 plugins are very old' ) ), array( gn_top( $html )['title'], gn_titles( $html, 'To do' ), gn_titles( $html, 'note' ) ) );
	// Nobody tells our team: the titles are there, below the things to do, and not counted.
	$team = strpos( $html, '<section class="gn-part gn-team">' );
	same( 'board: a calm block of its own', array( 1, 1, 0, true ), array( substr_count( $html, '<h2>For Innovative Hub: 2</h2><p class="gn-note">You do not have to do anything.</p>' ), substr_count( $html, 'gn-part gn-team' ), substr_count( $html, 'data-key="notes"' ), strpos( $html, '>To do</h2>' ) < $team && $team < strpos( $html, 'gn-part gn-well' ) ) );
	same( 'board: no sign, and nobody is told to ask', array( 0, 0, 0 ), array( preg_match( '~<svg[^>]*gn-sign~', gn_team( $html ) ), substr_count( gn_team( $html ), 'Ask Innovative Hub.' ), substr_count( gn_team( $html ), 'screen-reader-text">To do' ) ) );
	// It gets them by itself: one row, folded.
	GuardNgin_Board::$connected = true;
	$html                       = gn_board( $t::item( 'php-version', 'ask', 'PHP 7.4 is too old', 'Ask the hosting company.' ), $t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 3' ), $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) );
	same( 'board: one calm row', array( 0, 1, 1 ), array( substr_count( $html, 'gn-team' ), substr_count( $html, '<b>2 points are for Innovative Hub</b> <span>Nothing for you to do. Open this to read what it is about.</span>' ), substr_count( $html, 'data-key="notes"' ) ) );
	same( 'board: the same titles in it', array( 'The server version is too old', '3 plugins are very old' ), gn_titles( $html, 'note' ) );
	same( 'board: not open, and nobody is told to ask', array( 0, 0 ), array( preg_match( '~data-key="notes"[^>]* open~', $html ), substr_count( explode( 'data-key="areas"', explode( 'data-key="notes"', $html )[1] )[0], 'Ask Innovative Hub.' ) ) );
	GuardNgin_Board::$connected = null;
	same( 'board: the part has no sign for something to do', array( 1, 'good' ), array( preg_match( '~data-key="area-php"[^>]*><summary class="gn-row"><span class="gn-nosign"></span>.*?<span class="gn-note">1 point is for Innovative Hub</span>~s', $html ), gn_area( $html, 'backup' )[0] ) );
	same( 'board: a line in the part says it', 2, substr_count( $html, '<span class="gn-tag">For Innovative Hub</span>' ) );
	$html = gn_board( $t::item( 'settings-waiting-comments', 'ask', 'Comments that wait for a yes: 3' ) );
	same( 'board: only the owner can say it', array( 'Nothing to do', '1 question is for the owner of the website, not for you. Last check today.', 1 ), array( gn_top( $html )['title'], gn_top( $html )['line'], substr_count( $html, 'Only the owner of the website can say what is right here.' ) ) );
	$html = gn_board( $t::item( 'settings-waiting-comments', 'ask', 'Comments that wait for a yes: 3' ), $t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 3' ) );
	same( 'board: both', '1 point is for Innovative Hub, 1 question is for the owner of the website, not for you. Last check today.', gn_top( $html )['line'] );
	same( 'board: the question to the owner stays in its row', array( array( 'php' => 0, 'row' => 1 ), 1 ), array( array( 'php' => substr_count( gn_team( $html ), 'Only the owner' ), 'row' => substr_count( $html, '<b>1 question is for the owner of the website</b>' ) ), substr_count( $html, '<h2>For Innovative Hub: 1</h2>' ) ) );
	same( 'board: never all fine', array( 'Nothing to do', '0', 0 ), array( gn_top( $html )['title'], gn_top( $html )['ring'], substr_count( $html, 'All fine' ) ) );

	// These keep their group, whoever solves them.
	$rows = array(
		'a sign of a break-in'               => $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ),
		'enquiries reach nobody'             => $t::item( 'maillog-login', 'ask', 'This website sends no email at all, also no enquiries: the mailbox refuses the login' ),
		'enquiries that nobody got'          => $t::item( 'vault-unsent', 'ask', 'Enquiries that were saved, but nobody got the email: 2' ),
		'a form that does not send'          => $t::item( 'forms-test-9', 'ask', 'Form "Contact": the test failed (mail_failed)' ),
		'the certificate has ended'          => $t::item( 'security-ssl', 'ask', 'SSL is valid for -3 days' ),
		'a known hole'                       => $t::item( 'updates-hole-plugin-some-gallery-2-1', 'ask', 'Known security hole: Some Gallery 2.0' ),
		'copies that anybody can download'   => $t::item( 'files-open-copies', 'ask', 'Old copies in the public folder: 2' ),
		'the home page does not open'        => $t::item( 'security-home-page', 'ask', 'The home page answers 500' ),
		'visitors get an error page now'     => $t::item( 'errors-php-now', 'ask', 'Visitors get an error page now: 1' ),
	);
	foreach ( $rows as $name => $i ) {
		$html = gn_board( $i );
		same( "urgent stays urgent: $name", array( 1, 0, 1 ), array( count( gn_titles( $html, 'Needs you now' ) ), count( gn_titles( $html, 'note' ) ), substr_count( gn_top( $html )['title'], '1 thing to do' ) ) );
	}
	// The email works again: old enquiries are something to tell the client once.
	foreach ( array(
		'vault-unsent' => 'Old enquiries that nobody got by email: 160. The email works again since 31 December 2026',
		'vault-past'   => '160 enquiries since 20 March 2023 were saved but not sent by email. The email works again since 31 December 2026',
	) as $id => $title ) {
		$html = gn_board( array( 'calm' => true ) + $t::item( $id, 'ask', $title ) );
		same( "board: old enquiries, $id", array( array(), array( '160 old enquiries did not reach the client. The email works again since 31 December 2026' ) ), array( gn_titles( $html, 'Needs you now' ), gn_titles( $html, 'To do' ) ) );
	}
	$html = gn_board( $t::item( 'maillog-nobody', 'info', 'Emails without a receiver: 1', 'Last one 2027-01-01 03:42, from UpdraftPlus. ' ) );
	same( 'board: an email without a receiver', array( array(), array(), 'team', 1 ), array( gn_titles( $html, 'Needs you now' ), gn_titles( $html, 'To do' ), GuardNgin_Tools::who( $t::item( 'maillog-nobody', 'info', 'x' ) ), substr_count( $html, 'from UpdraftPlus' ) ) );
	// Two points with the same words, one of them for a person here.
	$html = gn_board( $t::item( 'content-pictures', 'ask', 'Pages that show a missing file: 2' ), $t::item( 'content-shown', 'ask', 'Pages that show a missing file: 2' ) + array( 'who' => 'team' ) );
	same( 'board: one of them is for you', array( 1, 0 ), array( count( gn_titles( $html, 'To do' ) ), count( gn_titles( $html, 'note' ) ) ) );
} );

group( 'who: the block for our team', static function () {
	$t     = 'GuardNgin_Tools';
	$first = array(
		$t::item( 'updates-core', 'ask', 'WordPress 6.8: version 7.0 is ready' ),
		$t::item( 'updates-closed-some-gallery', 'ask', 'Closed on wordpress.org: Some Gallery' ),
		$t::item( 'files-core-missing', 'ask', 'WordPress files are missing: 2' ),
		$t::item( 'house-files-open', 'ask', 'Visitors can read a log of PHP errors: 1' ),
		$t::item( 'security-ssl', 'ask', 'SSL is valid for 9 days' ),
	);
	$rest = array(
		$t::item( 'php-version', 'ask', 'PHP 7.4 is too old' ),
		$t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 3' ),
		$t::item( 'speed-answer', 'ask', 'The home page answers in 4 seconds' ),
		$t::item( 'updates-themes', 'ask', 'Theme updates: 2' ),
	);
	$html = gn_board( ...array_merge( $rest, $first ) );
	$say  = gn_titles( $html, 'note' );
	same( 'team: the ones that cannot wait for long are at the top', array( 9, array() ), array( count( $say ), array_diff( array( 'Some Gallery was closed on wordpress.org', '2 files of WordPress are missing', 'The lock in the browser ends in 9 days' ), array_slice( $say, 0, 5 ) ) ) );
	same( 'team: six, and the others in a row that opens', array( 1, 1, 'Nothing to do' ), array( substr_count( gn_team( $html ), '<b>3 more</b>' ), substr_count( $html, '<h2>For Innovative Hub: 9</h2>' ), gn_top( $html )['title'] ) );
	same( 'team: the message for the hosting company is there', true, substr_count( gn_team( $html ), 'Message for the hosting company' ) > 0 );
	same( 'team: nothing for them, no block', 0, substr_count( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ), 'gn-team' ) );
	// The class of the connection comes with another part of this version.
	if ( ! class_exists( 'GuardNgin_Portal', false ) ) {
		eval( 'class GuardNgin_Portal { public static $is; public static function status() { return self::$is; } }' ); // phpcs:ignore Squiz.PHP.Eval -- a class for this test.
		foreach ( array( 'no connection' => array( null, 1 ), 'connected, and nothing arrives' => array( array( 'ok' => false ), 1 ), 'connected' => array( array( 'ok' => true ), 0 ) ) as $name => $is ) {
			GuardNgin_Portal::$is = $is[0];
			same( "team: $name", $is[1], substr_count( gn_board( $rest[0] ), 'gn-part gn-team' ) );
		}
		GuardNgin_Portal::$is = null;
	}
} );

group( 'who: the command line says everything', static function () {
	$t                  = 'GuardNgin_Tools';
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'updates' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'updates-old', 'ask', 'old' ) ) ) );
	$i                  = GuardNgin_Runner::problems( GuardNgin_Runner::results() )['updates-old'];
	same( 'cli: still something to do, and for whom', array( 'ask', 'team' ), array( $i['status'], $i['who'] ) );
	same( 'cli: not saved', false, strpos( serialize( get_option( GuardNgin_Runner::RESULTS ) ), 'who' ) );
} );
