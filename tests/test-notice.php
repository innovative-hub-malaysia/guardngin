<?php
/**
 * Tests of "who": every point says who can solve it, and in wp-admin only what a person there can do is a thing to do.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

// This part alone: only the helpers of the other parts, not their tests. With other parts it comes last.
foreach ( array( 'look' => array( 'gn_board', 'gn_place', 'gn_titles' ), 'truth' => array( 'gn_top', 'gn_area', 'gn_gap' ), 'where' => array( 'points', 'placed' ) ) as $guardngin_part => $guardngin_names ) {
	foreach ( $guardngin_names as $guardngin_name ) {
		if ( ! function_exists( $guardngin_name ) && preg_match( '~^function ' . $guardngin_name . '\(.*?^}~ms', file_get_contents( __DIR__ . "/test-$guardngin_part.php" ), $guardngin_m ) ) {
			eval( $guardngin_m[0] ); // phpcs:ignore Squiz.PHP.Eval -- a function of our own tests.
		}
	}
}

/**
 * The group "Notice".
 *
 * @param string $html Dashboard.
 * @return string
 */
function gn_notice( $html ) {
	return preg_match( '~<section class="gn-part gn-notice( gn-well)?">.*?</section>~s', $html, $m ) ? $m[0] : '';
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
		'security-admins', 'security-display-name', 'security-registration', 'security-home-page', 'security-old-logins', 'security-copies', 'security-plugin', /* lane 170 */ 'security-suspect',
		'hacked-not-compared*', 'hacked-database',
		'speed-cache-life', 'cache-rocket-cdn', 'cache-gallery', /* lane rocket-own */ 'speed-phones',
		'pictures-webp',
		'settings-comments', 'settings-home', 'settings-privacy', 'settings-search', 'house-files', 'settings-timezone',
		'house-myisam', 'house-empty-files', 'house-downloads', 'house-transients',
		'forms-page-*', 'forms-test-*', 'forms-whatsapp',
		'content-links', /* lane copyright-year */ 'content-year', 'content-no-picture', 'content-pictures', 'content-parts', 'content-shown',
		'maillog', 'maillog-enquiries',
		'vault', 'vault-unsent', 'vault-partly', 'vault-past', /* lane 155 */ 'vault-mailbox', 'vault-limit',
		// lane redirect
		'redirect-dead', 'redirect-circle', 'redirect-other', /* lane 155 */ 'redirect-keys',
		// An enquiry, an order or the backup can get lost, see test-loud.php.
		'backup-plugin', 'backup-schedule-*', 'backup-damaged', 'backup-opens', 'backup-smaller', 'standard-updraft', 'standard-updraft-list', 'standard-aios-approval',
		// GuardNgin does these by itself, or with one click. And what a person writes on a page.
		'standard-aios', 'standard-firewall', 'standard-login', 'standard-rocket', 'cache-others', 'law-policy-closed', 'law-policy-link', 'law-policy-template',
		'standard-updraft-number', // lane backup.
		'content-slow', 'content-robots', 'forms-config-*', 'security-aios-off', 'security-aios-keys', 'settings-address', 'settings-admin-email', 'email-way',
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
	$note = strpos( $html, '<section class="gn-part gn-notice">' );
	same( 'board: one calm group below the things to do', array( 1, 1, true ), array( substr_count( $html, '<div class="gn-part-head"><h2>Notice</h2></div>' ), substr_count( $html, 'gn-part gn-notice' ), strpos( $html, '>To do</h2>' ) < $note && $note < strpos( $html, '<h2>All areas</h2>' ) ) );
	same( 'board: no sign, and nobody is told to ask', array( 0, 0, 0 ), array( preg_match( '~<svg[^>]*gn-sign~', gn_notice( $html ) ), substr_count( gn_notice( $html ), 'Need help?' ), substr_count( gn_notice( $html ), 'screen-reader-text">To do' ) ) );
	same( 'board: closed', array( 2, 0 ), array( substr_count( gn_notice( $html ), '<details class="gn-fold"' ), preg_match( '~<details[^>]* open~', gn_notice( $html ) ) ) );
	same( 'board: the part has no sign for something to do', array( array( 'note', 'Notice' ), 1, 'good' ), array( gn_area( $html, 'php' ), preg_match( '~data-key="area-php".*?<p class="gn-about-area">1 notice\. ~s', $html ), gn_area( $html, 'backup' )[0] ) );
	// The screen does not say that something is open at our team. The data still know who can solve a point.
	same( 'board: the screen does not say whose work it is', 0, preg_match( '~\b(?:our|the) team\b|Innovative Hub~', $html ) );
	same( 'board: the data do', array( 'team', 'team', 'you' ), array_map( static function ( $id ) use ( $t ) {
		return placed( $t::item( $id, 'ask', 'x' ) )['who'];
	}, array( 'php-version', 'updates-old', 'content-links' ) ) );
	$html = gn_board( $t::item( 'settings-waiting-comments', 'ask', 'Comments that wait for a yes: 3' ) );
	same( 'board: only the owner can say it', array( 'All caught up!', 'Last check today.', 1 ), array( gn_top( $html )['title'], gn_top( $html )['line'], substr_count( $html, '<em class="gn-new">1</em>' ) ) );
	$html = gn_board( $t::item( 'settings-waiting-comments', 'ask', 'Comments that wait for a yes: 3' ), $t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 3' ) );
	same( 'board: each in its own group', array( array( 'Comments that wait for a yes: 3' ), array( '3 plugins are very old' ), array() ), array( gn_titles( GuardNgin_Board::board( 'recommendations' ), 'idea' ), gn_titles( $html, 'note' ), gn_titles( $html, 'idea' ) ) );
	same( 'board: nothing for a person here, so it is a happy face and no number', array( 'All caught up!', 'Last check today.', 'face' ), array( gn_top( $html )['title'], gn_top( $html )['line'], gn_top( $html )['ring'] ) );

	// lane backup: the button of a point for our team is not among the notices, but once in its area.
	$old = $t::item( 'backup-old-files', 'ask', 'Old backup files that UpdraftPlus does not list any more: 4', 'They take 11 MB.', 'backup-old-files' ) + array( 'who' => 'team', 'confirm' => 'Delete these 4 old backup files for good?' );
	$own = array( gn_notice( gn_board( $old ) ) );
	$own[] = gn_board( $old );
	$own[] = gn_notice( gn_board( $t::item( 'backup-account', 'ask', 'Nobody knows how much space this hosting account has' ) + array( 'who' => 'team', 'space' => 1 ) ) );
	same( 'board: the button of a team point', array( 0, 1, 1 ), array( preg_match_all( '~data-do="fix"~', $own[0] ), preg_match_all( '~data-do="fix" data-fix="backup-old-files"~', $own[1] ), preg_match_all( '~data-do="space"[^>]*data-text="[^">]*&quot;Disk Usage&quot;~', $own[2] ) ) );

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
		same( "board: old enquiries, $id", array( array(), array( '160 old enquiries did not reach you. The email works again since 31 December 2026' ) ), array( gn_titles( $html, 'Needs you now' ), gn_titles( $html, 'To do' ) ) );
	}
	$html = gn_board( $t::item( 'maillog-nobody', 'info', 'Emails without a receiver: 1', 'Last one 2027-01-01 03:42, from UpdraftPlus. ' ) );
	same( 'board: an email without a receiver', array( array(), array(), 'team', 1 ), array( gn_titles( $html, 'Needs you now' ), gn_titles( $html, 'To do' ), GuardNgin_Tools::who( $t::item( 'maillog-nobody', 'info', 'x' ) ), substr_count( $html, 'from UpdraftPlus' ) ) );
	// Two points with the same words, one of them for a person here.
	$html = gn_board( $t::item( 'content-pictures', 'ask', 'Pages that show a missing file: 2' ), $t::item( 'content-shown', 'ask', 'Pages that show a missing file: 2' ) + array( 'who' => 'team' ) );
	same( 'board: one of them is for you', array( 1, 0 ), array( count( gn_titles( $html, 'To do' ) ), count( gn_titles( $html, 'note' ) ) ) );
} );

group( 'who: the group of the notices', static function () {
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
	same( 'team: six, and the others in a row that opens', array( 1, 1, 'All caught up!' ), array( substr_count( gn_notice( $html ), '<b>3 more</b>' ), substr_count( $html, '<h2>Notice</h2>' ), gn_top( $html )['title'] ) );
	same( 'team: no message for the hosting company', 0, preg_match( '~Message for the hosting|data-do="copy"~', $html ) );
	same( 'team: nothing for them, no group', 0, substr_count( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ), 'gn-notice' ) );
} );

group( 'who: the group of the recommendations', static function () {
	$t     = 'GuardNgin_Tools';
	$tip   = $t::tip( 'speed-animation', 'The top of the home page moves in', 'After a yes: press the button.', 'May we show it at once?', 'still-start' );
	$video = $t::tip( 'content-videos', 'A large video: 48 MB', 'After a yes: upload it to YouTube.', 'May we move it?' );
	$ask   = $t::item( 'settings-waiting-comments', 'ask', 'Comments waiting for approval: 3' );
	$old   = $t::item( 'php-version', 'ask', 'PHP 7.4 is too old' );
	// Title, line and rows of the place, without the menu.
	$part  = static function ( ...$items ) {
		return explode( '<div class="gn-parts">', gn_place( 'recommendations', ...$items ) )[1];
	};
	$heads = static function ( $html ) {
		preg_match_all( '~<h2>(.*?)</h2>~', $html, $m );
		return $m[1];
	};
	// The number in the menu, on every place.
	$label = static function ( $html ) {
		return preg_match( '~<span class="gn-long">Recommendations</span><span class="gn-short">Ideas</span>(?:<em class="gn-new">(\d+)</em>)?</a>~', $html, $m ) ? ( isset( $m[1] ) ? $m[1] : '' ) : 'no entry';
	};
	same( 'idea: none, one calm line and no number', array( 1, '', '' ), array( substr_count( $part(), '>Nothing to recommend at the moment.</p>' ), $label( gn_place( 'recommendations' ) ), $label( gn_board() ) ) );
	$html = gn_board( $tip );
	same( 'idea: one is not on the overview, only its number', array( array( 'All areas' ), array(), '1', '1' ), array( $heads( $html ), gn_titles( $html, 'idea' ), $label( $html ), $label( GuardNgin_Board::board( 'recommendations' ) ) ) );
	same( 'idea: nothing is open, so it is a happy face', array( 'All caught up!', 'Last check today.', 'face' ), array( gn_top( $html )['title'], gn_top( $html )['line'], gn_top( $html )['ring'] ) );
	$html = $part( $tip );
	same( 'idea: one', array( 'The top of the home page moves in' ), gn_titles( $html, 'idea' ) );
	same( 'idea: closed, why it is one, how to do it, and two buttons. Nothing to copy and send', array( 1, 0, 1, 1, array( 'fix', 'ignore' ) ), array( substr_count( $html, '<details class="gn-fold"' ), preg_match( '~<details[^>]* open~', $html ), substr_count( $html, '<p>May we show it at once?</p>' ), substr_count( $html, '<p>After a yes: press the button.</p>' ), preg_match_all( '~data-do="(\w+)"~', $html, $m ) ? $m[1] : array() ) );
	// A message can have the name of a page or of a file in it.
	$html = $part( $t::tip( 'content-videos', 'A video: <i>a</i>', 'After a yes: <i>b</i>', 'May we move "<img src=x onerror=alert(1)>"?' ) );
	same( 'idea: the message, the title and the rest are text', array( 1, 0, 0 ), array( substr_count( $html, '<p>May we move &quot;&lt;img src=x onerror=alert(1)&gt;&quot;?</p>' ), substr_count( $html, '<img' ), substr_count( $html, '<i>' ) ) );

	$all  = array( $old, $ask, $tip, $video, $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ), $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) );
	$html = gn_board( ...$all );
	same( 'idea: three, and the overview has the other groups', array( array( 'Needs you now', 'To do', 'Notice', 'All areas' ), '3', array( 'The server version is too old' ), 2 ), array( $heads( $html ), $label( $html ), gn_titles( $html, 'note' ), (int) gn_top( $html )['title'] ) );
	same( 'idea: three rows', 3, count( gn_titles( $part( ...$all ), 'idea' ) ) );
	same( 'idea: nothing of it is in the group of the notices', 0, preg_match( '~data-key="(?:idea-|tips)|the client~', gn_notice( $html ) ) );
	$html = $part( $ask, $old );
	same( 'idea: what only the owner can say is there too, with its button', array( array( '3 comments wait for a yes' ), array( 'ignore' ) ), array( gn_titles( $html, 'idea' ), preg_match_all( '~data-do="(\w+)"~', $html, $m ) ? $m[1] : array() ) );

	// An area with both of them.
	$html = gn_board( $tip, $t::item( 'speed-answer', 'ask', 'The home page answers in 4 seconds' ) );
	same( 'idea: the word of an area, before Notice', array( array( 'idea', 'Recommendation' ), 1, 'good' ), array( gn_area( $html, 'speed' ), preg_match( '~data-key="area-speed".*?<p class="gn-about-area">1 recommendation, 1 notice\. ~s', $html ), gn_area( $html, 'backup' )[0] ) );
	$panel = GuardNgin_Admin::card( 'speed' );
	same( 'idea: its area has one line with the way to it, and the message is not there twice', array( 1, 0, array( 'ignore', 'check' ) ), array( preg_match( '~<li class="gn-line-tip"><span class="gn-is gn-is-idea">.*?<span>Recommendation</span></span><p class="gn-strong">The top of the home page moves in</p><p><a href="[^"]*page=guardngin(?:&|&amp;|&#038;)place=recommendations\#idea-speed-animation">Open<span class="screen-reader-text">: The top of the home page moves in</span></a></p>~', $panel ), substr_count( $panel, 'gn-letter' ), preg_match_all( '~data-do="(\w+)"~', $panel, $m ) ? $m[1] : array() ) );
	same( 'idea: and the row has that name', 1, substr_count( $part( $tip ), 'data-key="idea-speed-animation"' ) );
	same( 'idea: a thing to do in the same area comes first', array( 'todo', 'To do' ), gn_area( gn_board( $video, $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ), 'content' ) );

	// Ignored: gone from its place, and no area speaks about it.
	GuardNgin_Settings::save( array( 'ignored' => array( 'speed-animation' ) ) );
	$html = gn_board( $tip );
	same( 'idea: ignored', array( '', array( 'good', 'Good' ), 1, 1 ), array( $label( $html ), gn_area( $html, 'speed' ), substr_count( GuardNgin_Admin::card( 'speed' ), 'Look at this again' ), substr_count( $part( $tip ), 'Nothing to recommend' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	// Urgent keeps its group, and two that say the same are two rows, each with its own message.
	$now = array( 'who' => 'client', 'now' => true ) + $ask;
	same( 'idea: not when it is urgent', array( 1, '', array() ), array( count( gn_titles( gn_board( $now ), 'Needs you now' ) ), $label( gn_board( $now ) ), gn_titles( $part( $now ), 'idea' ) ) );
	$html = $part( $video, $t::tip( 'content-tests', 'A large video: 48 MB', 'x', 'Another question?' ) );
	same( 'idea: never one cover for more of them', array( 2, 2 ), array( count( gn_titles( $html, 'idea' ) ), substr_count( $html, '<p>May we' ) + substr_count( $html, '<p>Another question?' ) ) );
	// The data and the command line stay as they are.
	same( 'idea: the data', array( 'tip', array( 'content-videos', 'content-tests' ), array() ), array( $video['status'], array_keys( GuardNgin_Runner::tips( GuardNgin_Runner::results() ) ), GuardNgin_Runner::problems( GuardNgin_Runner::results() ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'who: the command line says everything', static function () {
	$t                  = 'GuardNgin_Tools';
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'updates' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'updates-old', 'ask', 'old' ) ) ) );
	$i                  = GuardNgin_Runner::problems( GuardNgin_Runner::results() )['updates-old'];
	same( 'cli: still something to do, and for whom', array( 'ask', 'team' ), array( $i['status'], $i['who'] ) );
	same( 'cli: not saved', false, strpos( serialize( get_option( GuardNgin_Runner::RESULTS ) ), 'who' ) );
} );

group( 'area: a plugin that is away or that is changed is not "Good"', static function () {
	$t    = 'GuardNgin_Tools';
	$back = $t::item( 'backup-plugin', 'info', 'UpdraftPlus is switched off, and GuardNgin brings it back', 'It does that within an hour.', 'standard-updraft-return' );
	same( 'area: it comes back', array( 'good', 'GuardNgin is on it' ), gn_area( gn_board( $back + array( 'at_work' => true ) ), 'backup' ) );
	same( 'area: another line without work stays as it was', array( 'good', 'Good' ), gn_area( gn_board( $t::item( 'backup-number', 'info', 'Complete backups: 3' ) ), 'backup' ) );
	same( 'area: something to do comes first', array( 'todo', 'To do' ), gn_area( gn_board( $back + array( 'at_work' => true ), $t::item( 'backup-old', 'ask', 'The last complete backup is old' ) ), 'backup' ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'notice: old backup files have their button in the row too, and once in the area', static function () {
	$i    = GuardNgin_Tools::item( 'backup-old-files', 'ask', 'Old backup files that UpdraftPlus does not list any more: 15', 'They take 2,700 MB.', 'backup-old-files' ) + array( 'who' => 'team', 'fixes' => array( 'backup-old-files' ) );
	$html = gn_board( $i );
	same( 'notice: one button in the row, and it asks first', array( 1, 1 ), array( substr_count( gn_notice( $html ), 'data-fix="backup-old-files"' ), preg_match( '~data-fix="backup-old-files"[^>]*data-ask="[^"]+"~', gn_notice( $html ) ) ) );
	same( 'area: one button', 1, substr_count( GuardNgin_Admin::card( 'backup' ), 'data-fix="backup-old-files"' ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

// lane 161-clear.
group( 'notice: company details and privacy are one row', static function () {
	$t     = 'GuardNgin_Tools';
	$sum   = array( 'sum' => 'abc' );
	$name  = $t::item( 'law-company', 'ask', 'Company name and number: not found', 'A Sdn Bhd has to show both.' ) + $sum;
	$rule  = $t::item( 'law-policy', 'ask', 'Privacy policy: not found', 'Nothing was found at the usual places.' ) + $sum;
	$forms = $t::item( 'law-forms', 'ask', 'Forms where no word about privacy was found: 2', '/contact/, /offer/.' ) + $sum;
	$old   = $t::item( 'updates-old', 'ask', 'Plugins without an update for more than 2 years: 1', 'x' );
	$html  = gn_board( $name, $old, $rule, $forms );
	$note  = gn_notice( $html );
	same( 'law: one row, and the other notice stays', array( 2, 1 ), array( substr_count( $note, '<details class="gn-fold"' ), substr_count( $note, '<b>Company details and privacy: 3 things to look at</b>' ) ) );
	same( 'law: each of the three is in it, with its own button', array( 1, 1, 1, 3, 0 ), array( substr_count( $note, '<b>Company name and number: not found</b>' ), substr_count( $note, '<b>Privacy policy: not found</b>' ), substr_count( $note, '<b>Forms where no word about privacy was found: 2</b>' ), preg_match_all( '~data-do="law" data-to="ok" data-item="law-(?:company|policy|forms)"~', $note ), substr_count( $note, 'class="gn-more"' ) ) );
	same( 'law: its area still counts three', 1, substr_count( GuardNgin_Admin::card( 'law' ), '3 notices.' ) );
	same( 'law: one alone keeps its own words', array( 1, 0 ), array( substr_count( gn_notice( gn_board( $name, $old ) ), 'The company name and number were not found' ), substr_count( gn_notice( gn_board( $name, $old ) ), 'things to look at' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );
// end of lane 161-clear.
