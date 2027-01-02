<?php
/**
 * The look of 1.5.1: the pop-up of GuardNgin itself, all areas in a table, the card of the pictures, and History in places.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
// This part alone: only the helpers of the other part, not its tests.
if ( ! function_exists( 'gn_board' ) ) {
	preg_match_all( '~^function gn_(?:board|good|titles)\(.*?^}~ms', file_get_contents( __DIR__ . '/test-look.php' ), $guardngin_m );
	eval( implode( "\n", $guardngin_m[0] ) ); // phpcs:ignore Squiz.PHP.Eval -- functions of our own tests.
}

group( 'pop-up: every fix says what happens', static function () {
	$W   = 'GuardNgin_Words';
	$all = GuardNgin_Fixes::all();
	$say = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['asks'];
	require_once __DIR__ . '/make-words.php';
	same( 'asks: words.json has them as they are written', json_encode( GN_ASKS ), json_encode( $say ) );
	// Every fix has words, and the table has no fix that is gone.
	$key = static function ( $fix ) use ( $say ) {
		if ( 0 === strpos( $fix, GuardNgin_Goes::FIX ) ) {
			return 'goes-keep-*'; // lane 156
		}
		$slug = GuardNgin_Clean_List::slug( $fix );
		return isset( $say[ $fix ] ) || '' === $slug ? $fix : ( GuardNgin_Clean_Moved::is( $slug ) ? 'clean-* (moved)' : 'clean-*' );
	};
	same( 'asks: every fix is in the table', array(), array_values( array_diff( array_map( $key, array_keys( $all ) ), array_keys( $say ) ) ) );
	// lane 156: a fix that is called "whole" is there only while there is such a plugin or theme, see test-goes.php.
	same( 'asks: nothing else is', array(), array_values( array_diff( array_keys( $say ), array_map( $key, array_keys( $all ) ), array( 'clean-* (whole)' ) ) ) );
	$bad = array();
	foreach ( $all as $fix => $f ) {
		foreach ( array( $W::ask( $fix ), $W::ask( $fix, 'Something about this website. Go on?' ), $W::ask( $fix, '', 'Of these: 3' ), $W::back( $fix ) ) as $n => $a ) {
			$text = $a['ask'] . ' ' . $a['text'];
			$bad += array_filter(
				array(
					"$fix $n: no question, or a long one"      => ! preg_match( '~^[A-Z][^?]{5,90}\?$~', $a['ask'] ),
					"$fix $n: no text"                         => strlen( $a['text'] ) < 10 || '.' !== substr( $a['text'], -1 ),
					"$fix $n: more than four short sentences"  => strlen( $a['text'] ) > 190,
					"$fix $n: a button that says nothing"      => ! preg_match( '~^[A-Z]~', $a['yes'] ) || preg_match( '~^(OK|Ok|Go on|Continue)$~', $a['yes'] ),
					"$fix $n: a word of the old one"           => preg_match( '~Go on\?|\{|\}|\xE2\x80\x94|  ~', $text . $a['yes'] ),
					"$fix $n: Undo that is not there"          => 3 > $n && empty( $f['undo'] ) && preg_match( '~\bUndo\b~', $text ),
					"$fix $n: does not say that Undo is there" => ! empty( $f['undo'] ) && 3 > $n && ! preg_match( '~\bUndo\b~', $text ),
					"$fix $n: red, and there is Undo"          => ! empty( $a['red'] ) && ( ! empty( $f['undo'] ) || ! preg_match( '~cannot be undone\.$~', $a['text'] ) || 0 !== strpos( $a['ask'], 'Delete ' ) ),
					"$fix $n: cannot be undone, and not red"   => empty( $a['red'] ) && false !== strpos( $text, 'cannot be undone' ),
				)
			);
		}
	}
	same( 'asks: all of them are right', array(), array_keys( $bad ) );
	$undo = array_filter( array_keys( $all ), static function ( $fix ) use ( $all, $say, $key ) {
		return ! empty( $all[ $fix ]['undo'] ) !== isset( $say[ $key( $fix ) ]['back'] );
	} );
	same( 'asks: what comes back has words for that too, and only that', array(), array_values( $undo ) );

	// What the point says about this website stands in the text, without what the title asks already.
	same( 'asks: with the number', array( 'Fix the gallery on 1 page?', 'Fix the gallery on 12 pages?', 'Fix the gallery?' ), array( $W::ask( 'gallery-defer', '', 'Pages with a gallery that can stand still: 1' )['ask'], $W::ask( 'gallery-defer', '', 'Pages with a gallery that can stand still: 12' )['ask'], $W::ask( 'gallery-defer' )['ask'] ) );
	same( 'asks: as the owner saw it', 'The page loads its gallery at once, so that it always moves. Nothing else changes. Undo is in History.', $W::ask( 'gallery-defer', '', 'x: 1' )['text'] );
	same( 'asks: what the point knows', array( 'Send the small images to visitors?', str_replace( ' Go on?', '', GuardNgin_Parents::CONFIRM ) . ' Undo is in History.' ), array_values( array_slice( $W::ask( 'webp-rule', GuardNgin_Parents::CONFIRM ), 0, 2 ) ) );
	$old = 'Delete the old enquiries of ' . GuardNgin_Clean_Moved::all()[ GuardNgin_Clean_Moved::CF7 ]['name'] . '?';
	$own = ' They stay in Form Vault. A person confirmed 2. A copy stays for 30 days.';
	same( 'asks: old enquiries', array( 'ask' => $old, 'text' => trim( $own ) . ' Undo is in History.', 'yes' => 'Delete them', 'care' => 1 ), $W::ask( 'clean-' . GuardNgin_Clean_Moved::CF7, $old . $own ) );
	same( 'asks: a plugin by its name', 'Delete what Wordfence left behind?', $W::ask( 'clean-wordfence', 'Delete what Wordfence left behind? A copy stays for 30 days.' )['ask'] );
	same( 'asks: only a question, so the table says it', 1, preg_match( '~^The images themselves~', $W::ask( 'webp-rule', 'Really?' )['text'] ) );
	same( 'asks: a fix that nobody knows', array( 'Do this now?', 'Yes' ), array( $W::ask( 'no-such-fix' )['ask'], $W::ask( 'no-such-fix' )['yes'] ) );
} );

group( 'pop-up: nowhere the one of the browser', static function () {
	$found = array();
	$old   = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$name = str_replace( array( '\\', GUARDNGIN_DIR ), array( '/', '' ), $file->getPathname() );
		if ( preg_match( '~^(admin|assets|includes)/.+\.(php|js)$~', $name ) ) {
			$code = file_get_contents( $file->getPathname() );
			preg_match( '~\b(window\.)?(confirm|prompt|alert)\(\s*[\'"a-z]~', preg_replace( '~function (confirm|prompt|alert)\(|(->|::)\s*(confirm|prompt|alert)\(~', '', $code ) ) && preg_match( '~\.js$|onclick=|window\.~', $name . $code ) && $found[] = $name;
			0 === strpos( $name, 'admin/' ) && false !== strpos( $code, 'data-confirm' ) && $old[] = $name;
		}
	}
	same( 'no window of the browser', array(), $found );
	same( 'no question in one line on our pages', array(), $old );
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/pop.js' );
	same( 'a real dialog, and the keyboard begins at Cancel when it has to', array( 1, 1, 1 ), array( substr_count( $js, '.showModal()' ), substr_count( $js, "( q.why ? field : ( q.red || q.care ? no : yes ) ).focus()" ), substr_count( $js, "'Cancel'" ) ) );
	same( 'both pages have it', array( 1, 1 ), array( preg_match( "~is_ours\( .hook \).*'guardngin-pop'.*'toplevel_page_'~s", file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ) ), preg_match( "~assets/admin\.js', array\( 'guardngin-pop' \)~", file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ) ) ) );
	same( 'less motion for who wants that', 1, preg_match( '~prefers-reduced-motion: no-preference\) \{\s*\.gn-pop\[open\] \{ animation~', file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' ) ) );
} );

group( 'areas: each one has its state', static function () {
	$t    = 'GuardNgin_Tools';
	$is   = static function ( $module, ...$items ) {
		return preg_match( '~data-key="area-' . $module . '"><summary><svg class="gn-ic".*?</svg><b>[^<]+</b><span class="gn-is gn-is-(\w+)"><svg.*?</svg><span>(.*?)</span></span></summary>~s', gn_board( ...$items ), $m ) ? $m[1] . ': ' . $m[2] : '';
	};
	$all  = array_keys( GuardNgin_Runner::modules() );
	same( 'areas: a drawing for each of them', array(), array_diff( $all, array_keys( GuardNgin_UI::ICONS ) ) );
	same( 'areas: no drawing twice', GuardNgin_UI::ICONS, array_unique( GuardNgin_UI::ICONS ) );
	same( 'areas: one without a drawing does not break the page', GuardNgin_UI::ic( 'all' ), GuardNgin_UI::ic( 'tomorrow' ) );
	$html = gn_board();
	same( 'areas: one row for each, closed, with its panel behind it', array( count( $all ), count( $all ), 0 ), array( preg_match_all( '~<details class="gn-area" data-key="area-\w+"><summary>~', $html ), preg_match_all( '~</summary><div class="gn-in" data-module="\w+"><p class="gn-about-area">.*?data-do="check">Check this area<~', $html ), substr_count( $html, 'area-vault" open' ) ) );
	$links = $t::item( 'content-links', 'ask', 'Broken pages or links: 11' );
	$old   = $t::item( 'php-version', 'ask', 'PHP 7.4 is too old' );
	$gap   = array( 'unknown' => 'try', 'since' => time() - 60 ) + $t::item( 'php-values', 'info', 'The limits could not be read' );
	foreach ( array(
		'good: Good'                => array( 'content' ),
		'todo: To do'               => array( 'content', $links ),
		'now: Urgent'               => array( 'files', $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ),
		'note: Notice'              => array( 'php', $old ),
		'idea: Recommendation'      => array( 'settings', $t::item( 'settings-waiting-comments', 'ask', 'Comments that wait for a yes: 3' ) ),
		'idea: Recommendation '     => array( 'speed', $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' ) ),
		'open: Partly checked'      => array( 'php', $gap ),
		'good: GuardNgin is on it'  => array( 'housekeeping', $t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' ) ),
		'good: Good, 1 not checked' => array( 'files', array( 'unknown' => 'never' ) + $t::item( 'files-plugins-unknown', 'info', 'Plugins that cannot be compared: 4' ) ),
	) as $want => $case ) {
		same( "areas: $want", trim( $want ), $is( ...$case ) );
	}
	GuardNgin_Settings::save( array( 'ignored' => array( 'content-links', 'files-uploads-php' ) ) );
	same( 'areas: good with something ignored', 'good: Good, 1 ignored', $is( 'content', $links ) );
	same( 'areas: an ignored sign of a break-in is never good', 'now: Urgent, 1 ignored', $is( 'files', $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	// What a person does stands also in the panel: the words of the page, what the check says, and the button.
	$html = gn_board( $t::item( 'security-registration', 'fix', 'Anyone can register', 'Detail.', 'registration-off' ) );
	same( 'areas: the panel has the words and the button too', 1, preg_match( '~data-key="area-security".*?<li class="gn-line-fix"><span class="gn-is gn-is-todo">.*?<p class="gn-strong">Strangers can make an account here</p>.*?<dt>Found</dt><dd><span>Anyone can register</span></dd>.*?data-fix="registration-off".*?data-do="check"~s', $html ) );
	// The drawing of the area where the row had an empty place.
	$html = gn_board( $old, $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' ) );
	same( 'areas: rows about one area have its drawing', array( 1, 1 ), array( substr_count( $html, '<span class="gn-pic">' . GuardNgin_UI::ic( 'php' ) . '</span><span class="gn-who"><b>The server version is too old</b>' ), substr_count( GuardNgin_Board::board( 'recommendations' ), '<span class="gn-pic">' . GuardNgin_UI::ic( 'speed' ) . '</span><span class="gn-who"><b>Animation</b>' ) ) );
	same( 'areas: no section without rows', 0, substr_count( gn_board(), '<h2>Notice</h2>' ) );
	// The page shows a copy on top, and renews it. Without JavaScript the row opens in the whole width.
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'areas: the panel', array( 1, 1, 1 ), array( substr_count( $js, "closest( '.gn-area > summary' )" ), substr_count( $js, 'guardnginPop.sheet(' ), substr_count( file_get_contents( GUARDNGIN_DIR . 'assets/admin.css' ), '.gn-area[open] { grid-column: 1 / -1; }' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'notice: no screen says that work is open at our team', static function () {
	$t     = 'GuardNgin_Tools';
	$items = array(
		$t::item( 'php-version', 'ask', 'PHP 7.4 is too old', 'Ask the hosting company.' ),
		$t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 3' ),
		$t::item( 'errors-php', 'ask', 'Errors in the PHP log: 3' ),
		$t::item( 'settings-waiting-comments', 'ask', 'Comments that wait for a yes: 3' ),
		$t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' ),
	);
	$html  = gn_board( ...$items );
	$team  = '<b>Need help?</b>'; // A step: the button in the corner has no <b>.
	same( 'notice: the whole page', 0, substr_count( $html, $team ) );
	same( 'notice: each panel', 0, array_sum( array_map( static function ( $id ) use ( $team ) {
		return substr_count( GuardNgin_Admin::card( $id ), $team );
	}, array_keys( GuardNgin_Runner::modules() ) ) ) );
	$who = array();
	foreach ( GuardNgin_Runner::problems( GuardNgin_Runner::results() ) as $i ) {
		$who[ $i['id'] ] = $t::who( $i );
	}
	ksort( $who );
	same( 'notice: the data keep who can solve it', array( 'errors-php' => 'team', 'php-version' => 'team', 'settings-waiting-comments' => 'client', 'updates-old' => 'team' ), array_diff_key( $who, array( 'house-transients' => 1 ) ) );
	same( 'notice: one group for all of them, and one for what only the client can say', array( 1, 3, 1, 1 ), array( substr_count( $html, '<h2>Notice</h2>' ), count( gn_titles( $html, 'note' ) ), count( gn_titles( GuardNgin_Board::board( 'recommendations' ), 'idea' ) ), substr_count( $html, 'GuardNgin is on it</b>' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'nothing to do: a friendly face only when everything was looked at', static function () {
	$t    = 'GuardNgin_Tools';
	$h1   = static function ( $html ) {
		return preg_match( '~<div class="gn-ring".*?</svg><span>(?:<svg class="gn-(\w+)"|(\d+)).*?<h1[^>]*>(.*?)</h1>~s', $html, $m ) ? array( $m[1] . $m[2], $m[3] ) : array();
	};
	$gap  = static function ( $days ) use ( $t ) {
		return array( 'unknown' => 'try', 'since' => time() - $days * DAY_IN_SECONDS - 60 ) + $t::item( 'files-core', 'info', 'WordPress files could not be compared' );
	};
	same( 'face: all is good', array( 'face', 'All caught up!' ), $h1( gn_board() ) );
	same( 'face: notices are nothing to do', array( 'face', 'All caught up!' ), $h1( gn_board( $t::item( 'php-version', 'ask', 'PHP 7.4 is too old' ) ) ) );
	same( 'face: a part that could not be checked, since today', array( 'ic', 'Nothing to do' ), $h1( gn_board( $gap( 0 ) ) ) );
	same( 'face: and since many days', array( 'ic', 'Nothing to do' ), $h1( gn_board( $gap( 9 ) ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-core' ) ) );
	same( 'face: also when somebody ignores that', array( 'ic', 'Nothing to do' ), $h1( gn_board( $gap( 9 ) ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	gn_board();
	$all = get_option( GuardNgin_Runner::RESULTS );
	$old = $all;
	foreach ( $old as $id => $r ) {
		$old[ $id ]['time'] = time() - 30 * DAY_IN_SECONDS;
	}
	update_option( GuardNgin_Runner::RESULTS, $old );
	same( 'face: the last check is old', array( '1', '1 thing to do' ), $h1( GuardNgin_Board::board() ) );
	unset( $all['vault'] );
	update_option( GuardNgin_Runner::RESULTS, $all );
	same( 'face: an area that nobody looked at', false, 'face' === ( $h1( GuardNgin_Board::board() )[0] ?? '' ) );
	delete_option( GuardNgin_Runner::RESULTS );
	same( 'face: never checked', false, 'face' === ( $h1( GuardNgin_Board::board() )[0] ?? '' ) );
	same( 'face: no number 0 in the circle', 0, preg_match( '~<span>0</span></div>~', GuardNgin_UI::ring( '' ) . GuardNgin_UI::ring( '0' ) ) );
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'face: it goes when the browser knows better', 1, substr_count( $js, "! /\\d/.test( ring.textContent )" ) );
} );

group( 'details: short facts and short sentences', static function () {
	$F = 'GuardNgin_Facts';
	$s = $F::split( 'PHP writes errors into the folders of WordPress: 3', 'wp-admin/error_log, wp-admin/includes/error_log, wp-includes/widgets/error_log. The last one: During class fetch: Uncaught in wp-content/plugins/page-cache/inc/Subscriber.php on line 24 (2026-12-31). Visitors cannot read the file.' );
	same( 'facts: each file in its own line', array( 'Files', array( 'wp-admin/error_log', 'wp-admin/includes/error_log', 'wp-includes/widgets/error_log' ), true ), $s['facts'][0] );
	same( 'facts: a label of the check stays', 'The last one', $s['facts'][1][0] );
	same( 'facts: the sentences stay sentences', array( 'Visitors cannot read the file.' ), array_values( $s['more'] ) );
	$html = $F::html( $s['facts'], $s['more'] );
	same( 'facts: as a list with names', array( 1, 2, 3 ), array( substr_count( $html, '<dl class="gn-facts">' ), substr_count( $html, '<dt>' ), substr_count( explode( '</div>', $html )[0], '<code>' ) ) );
	$s = $F::split( 'x', '<img src=x onerror=1>, uploads/<b>.php. <script>y</script>' );
	same( 'facts: nothing from outside is HTML', 0, preg_match( '~<(img|script|b)\b~', $F::html( $s['facts'], $s['more'] ) ) );
	$s = $F::split( 'Broken pages or links: 3', 'https://www.example.com/a (404), a link on https://www.example.com/, https://www.example.com/shut (no answer), https://b.example/x (500), a link on https://www.example.com/c/. 12 of 12 pages opened, 30 other links tested.' );
	same( 'facts: a broken link and its page are one line', array( 'Addresses', 3, 'https://www.example.com/a (404), a link on https://www.example.com/', array( '12 of 12 pages opened, 30 other links tested.' ) ), array( $s['facts'][0][0], count( $s['facts'][0][1] ), $s['facts'][0][1][0], array_values( $s['more'] ) ) );
	same( 'facts: nothing to say, nothing to see', '', $F::html( array(), array() ) );
	$name = 'wp-content/uploads/some-builder/thumbs/a-very-deep/folder/index.php';
	$html = $F::html( $F::split( 'x', "$name, a.php." )['facts'], array() );
	same( 'facts: a long name breaks behind a slash, and is the same when somebody copies it', array( 6, 1 ), array( substr_count( $html, '/<wbr>' ), substr_count( strip_tags( $html ), $name ) ) );
	// Nothing of what the check says gets lost.
	$long = 'In uploads/2026/a.php, uploads/2026/b.php and 3 more. Look at them. Version 7.2.1 is out.';
	$s    = $F::split( 'PHP files in uploads: 5', $long );
	$flat = strip_tags( $F::html( $s['facts'], $s['more'] ) );
	same( 'facts: all names are there', array( 1, 1, 1, 1 ), array( substr_count( $flat, 'uploads/2026/a.php' ), substr_count( $flat, 'uploads/2026/b.php' ), substr_count( $flat, '3 more' ), substr_count( $flat, 'Version 7.2.1 is out.' ) ) );
} );

group( 'details: one surface, no second arrow for a few lines', static function () {
	$t     = 'GuardNgin_Tools';
	$short = gn_above( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 2', 'https://example.com/a, https://example.com/b. Look at them.' ) ) );
	same( 'short: at once', array( 0, 1 ), array( substr_count( $short, 'class="gn-more"' ), substr_count( $short, '<code>https://example.com/a</code>' ) ) );
	$many  = implode( ', ', array_map( static function ( $n ) {
		return "https://example.com/page-$n";
	}, range( 1, 30 ) ) );
	$long  = gn_above( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 30', $many . '.' ) ) );
	same( 'long: behind Details', array( 1, 30 ), array( substr_count( $long, 'class="gn-more"' ), substr_count( $long, '<code>https://example.com/page-' ) ) );
	// "Ignore" is a button like the others, beside the one that matters, and it asks first.
	$is   = '~<button type="button" class="gn-btn[^"]*"[^>]*data-do="ignore"[^>]*data-ask="Ignore this\?"[^>]*>Ignore<~';
	same( 'ignore: a button with a question', array( 1, 1, 1 ), array( preg_match_all( $is, $short ), preg_match_all( $is, $long ), substr_count( $short, 'data-do="ignore"' ) ) );
	$fix  = gn_above( gn_board( $t::item( 'security-registration', 'fix', 'Anyone can register', 'Detail.', 'registration-off' ) ) );
	same( 'ignore: beside the fix, once', array( 1, 1 ), array( preg_match_all( $is, $fix ), preg_match( '~data-fix="registration-off"[^>]*>Turn off.*?</button>\s*<button[^>]*gn-later[^>]*data-do="ignore"~s', $fix ) ) );
	$sign = gn_above( gn_board( $t::item( 'security-admins', 'ask', 'Unknown administrators: 1', 'ada.' ) ) );
	same( 'ignore: never for a person that nobody knows', 0, substr_count( $sign, 'data-do="ignore"' ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'content-links' ) ) );
	$html = gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 2' ) );
	same( 'ignore: back again without a question', array( 1, 0 ), array( substr_count( $html, 'data-to="look"' ), preg_match( '~data-to="look"[^>]*data-ask~', $html ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

// lane 156.
group( 'a list of things that go: "Keep" is the answer', static function () {
	$t     = 'GuardNgin_Tools';
	$title = 'Plugins that are switched off, and that GuardNgin deletes on 3 January 2027: 2';
	$item  = static function ( $id, $title ) use ( $t ) {
		return $t::item( $id, 'ask', $title, 'Autoptimize 3.1, Query Monitor 4.2.' ) + array( 'who' => 'team', 'fixes' => array( 'goes-keep-plugins' ) );
	};
	$see   = static function ( $id, $title ) use ( $item ) {
		$html = gn_above( gn_board( $item( $id, $title ) ) );
		return array( substr_count( $html, 'data-do="ignore"' ), substr_count( $html, '<dt>Found</dt>' ), substr_count( $html, 'data-fix="goes-keep-plugins"' ) );
	};
	foreach ( GuardNgin_Goes::GROUPS as $group ) {
		same( "go: $group is such a list", true, GuardNgin_Goes::is_list( GuardNgin_Goes::ID . $group ) );
	}
	same( 'go: only Keep', array( 0, 0, 1 ), $see( 'updates-goes-plugins', $title ) );
	same( 'go: every other point has both', array( 1, 1, 1 ), $see( 'updates-inactive', 'Plugins that are switched off: 2' ) );
	same( 'go: one that only looks like it', array( false, false, false ), array( GuardNgin_Goes::is_list( 'updates-goes-plugin-plugins' ), GuardNgin_Goes::is_list( 'updates-goes-backup' ), GuardNgin_Goes::is_list( 'plugins' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'updates-goes-plugins' ) ) );
	$html = gn_board( $item( 'updates-goes-plugins', $title ) );
	same( 'go: one that was ignored can be looked at again', array( 1, 0 ), array( substr_count( $html, 'data-to="look"' ), substr_count( $html, 'data-to="ignore"' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	delete_option( GuardNgin_Runner::RESULTS );
	$say = static function ( $n ) {
		return GuardNgin_Words::look( 'updates-goes-unneeded', "Plugins that nobody needs here, and that GuardNgin deletes with the next check: $n" );
	};
	same( 'go: one plugin is "it"', array( '1 plugin is not needed here. GuardNgin deletes it with the next check', 0 ), array( $say( 1 )['text'], strpos( $say( 1 )['means'], 'The website works without it.' ) ) );
	same( 'go: more are "them"', array( '11 plugins are not needed here. GuardNgin deletes them with the next check', 0 ), array( $say( 11 )['text'], strpos( $say( 11 )['means'], 'The website works without them.' ) ) );
} );

group( 'days: one way to write them', static function () {
	foreach ( array(
		'A copy stays until 2027-01-31, and Undo puts everything back.' => 'A copy stays until 31 January 2027, and Undo puts everything back.',
		'There is a new complete backup, from 2027-01-01 14:40.'        => 'There is a new complete backup, from 1 January 2027, 14:40.',
		'2026-12-09 to 2026-12-10 (2026-12-11)'                         => '9 December 2026 to 10 December 2026 (11 December 2026)',
		'on 2027-02-30'                                                 => 'on 2027-02-30',
		'logs/2027-01-31/a.log, error-2027-01-31.log, 2027-01-31.log'   => 'logs/2027-01-31/a.log, error-2027-01-31.log, 2027-01-31.log',
		'backup_2026-12-31-0300_Site, /?day=2027-01-31'                 => 'backup_2026-12-31-0300_Site, /?day=2027-01-31',
		'https://www.example.com/2027-01-31'                            => 'https://www.example.com/2027-01-31',
	) as $was => $is ) {
		same( "days: $was", $is, GuardNgin_Words::plain( $was ) );
	}
	same( 'days: also in the words of the list', 'The old plugin Redirection goes by itself on 31 January 2027', GuardNgin_Words::look( 'updates-goes-redirection', 'Redirection is switched off and goes by itself on 2027-01-31' )['text'] );
	same( 'days: and without a day, as most of the time', 'The old plugin Redirection goes by itself', GuardNgin_Words::look( 'updates-goes-redirection', 'Redirection is switched off and goes by itself' )['text'] ); // lane 156
} );

group( 'hosting: its message is not in the plugin', static function () {
	$words = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true );
	$found = array();
	array_walk_recursive( $words, static function ( $text, $key ) use ( &$found ) {
		if ( 'letter' === $key || ( 'do' === $key && 'letter' === $text ) || preg_match( '~Message for the hosting|Copy message~', (string) $text ) ) {
			$found[] = "$key: $text";
		}
	} );
	same( 'hosting: no words of it', array(), $found );
	same( 'hosting: nothing on the page', 0, preg_match( '~hosting company</b>|Message for the hosting~', file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-board.php' ) . file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ) ) );
	$say = GuardNgin_Words::look( 'php-version', 'PHP 7.4 is too old' );
	same( 'hosting: whom to ask stays', array( false, 1 ), array( isset( $say['letter'] ), preg_match( '~\*\*Need help\?\*\*~', implode( ' ', array_column( $say['steps'], 'text' ) ) ) ) );
} );

group( 'pictures: each state says what is true', static function () {
	$t    = 'GuardNgin_Tools';
	$mb   = 1048576;
	$n    = array( 'all' => 128, 'done' => 13, 'copies' => 13, 'left' => 0, 'before' => 233 * $mb, 'after' => 31 * $mb, 'disk' => 31 * $mb );
	$none = array( 'done' => 0, 'copies' => 0, 'before' => 0, 'after' => 0, 'disk' => 0 );
	$s    = array( 'stop' => '', 'last' => time() - HOUR_IN_SECONDS, 'seen' => time() - HOUR_IN_SECONDS, 'wait' => 0, 'used' => false, 'nights' => array() );
	$late = time() - 12 * DAY_IN_SECONDS;
	$ok   = $t::item( 'pictures-rule', 'ok', 'Browsers get the WebP copies' );
	$say  = static function ( ...$items ) {
		return preg_match( '~<div class="gn-card gn-pics"[^>]*>(.*)$~s', gn_place( 'pictures', ...$items ), $m ) ? trim( preg_replace( '~\s+~', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', $m[1] ) ) ) ) ) : '';
	};
	$job  = static function ( $n, $s ) {
		return GuardNgin_Check_Pictures::judge_progress( $n, $s );
	};
	$big  = '87% smaller images for visitors 31 MB now 233 MB before ';
	$half = '13 of 128 images have a small copy.';
	same( 'pictures: not started', '0 of 128 images have a small copy Starts by itself at night.', $say( $ok, ...$job( $none + $n, $s ) ) );
	same( 'pictures: half way', $big . $half . ' Goes on by itself every night.', $say( $ok, ...$job( $n, $s ) ) );
	same( 'pictures: nobody came at night', $big . $half . ' Goes on by itself, a few at a time.', $say( $ok, ...$job( $n, array( 'last' => time() - 60 ) + $s ) ) );
	same( 'pictures: all done', $big . 'All 128 images are done.', $say( $ok, ...$job( array( 'done' => 128, 'copies' => 128 ) + $n, $s ) ) );
	same( 'pictures: all done, some without a copy', $big . 'All 128 images are done. 121 have a small copy, the others stay as they are.', $say( $ok, ...$job( array( 'done' => 128, 'copies' => 121 ) + $n, $s ) ) );
	same( 'pictures: no space', $big . $half . ' Stopped: The space of this website is nearly full.', $say( $ok, ...$job( $n, array( 'stop' => 'space', 'wait' => time() + DAY_IN_SECONDS ) + $s ) ) );
	same( 'pictures: the job did not run', $big . $half . ' Stopped: the job did not run since ' . wp_date( 'j M Y', $late ) . '.', $say( $ok, ...$job( $n, array( 'last' => $late, 'seen' => $late ) + $s ) ) );
	same( 'pictures: nothing sends them', '87% smaller images 31 MB now 233 MB before ' . $half . ' Visitors still get the big images.', $say( $t::item( 'pictures-rule', 'ask', 'WebP copies exist, but nothing sends them to browsers' ), ...$job( $n, $s ) ) );
	same( 'pictures: no pictures', 'No images yet. GuardNgin looks at them when there are some.', $say( ...$job( $none + array( 'all' => 0 ) + $n, $s ) ) );
	same( 'pictures: the database gave no answer', 'The images could not be counted. GuardNgin tries again.', $say( ...$job( array( 'all' => null ) + $n, $s ) ) );
	same( 'pictures: the server cannot make them', 'No small copies are made here now. New images cannot be made smaller.', $say( $t::item( 'pictures-new', 'ask', 'This server cannot make WebP copies' ) ) );
	same( 'pictures: another plugin does it', 'GuardNgin makes no small copies here. New images are made smaller by Some Press.', $say( $t::item( 'pictures-new', 'info', 'New pictures are made smaller by Some Press' ) ) );
	same( 'pictures: the check says nothing', array( '', 1 ), array( $say(), substr_count( gn_place( 'pictures' ), '>No numbers yet. They come with the next check.</p>' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'places: the menu at the side', static function () {
	$t    = 'GuardNgin_Tools';
	$tip  = $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' );
	$menu = static function ( $html ) {
		preg_match_all( '~<a href="([^"]*)"( aria-current="(?:page|true)")?>(?:(?!</a>).)*?<span(?: class="gn-long")?>(.*?)</span>(?:<span class="gn-short">[^<]*</span>)?(?:<em class="gn-new">(.*?)</em>)?</a>~s', explode( '<div class="gn-parts">', $html )[0], $m, PREG_SET_ORDER );
		return array_map( static function ( $x ) {
			return array( $x[3], preg_replace( '~^.*admin\.php~', '', html_entity_decode( $x[1] ) ), '' !== $x[2], isset( $x[4] ) ? $x[4] : '' );
		}, $m );
	};
	$want = static function ( $on, $n = '', $r = '' ) {
		return array( array( 'Overview', '?page=guardngin', 'overview' === $on, '' ), array( 'Recommendations', '?page=guardngin&place=recommendations', 'recommendations' === $on, $n ), array( 'Images', '?page=guardngin&place=pictures', 'pictures' === $on, '' ), array( 'Redirects', '?page=guardngin-redirects', 'redirects' === $on, $r ) );
	};
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-redirect-page.php';
	$pages = new ReflectionProperty( 'GuardNgin_UI', 'pages' );
	PHP_VERSION_ID < 80100 && $pages->setAccessible( true );
	$keep = array( $pages->getValue(), $GLOBALS['stub_user'] );
	GuardNgin_Redirect_Page::init();
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( GuardNgin_Settings::cap() ) );
	foreach ( array( 'overview', 'recommendations', 'pictures' ) as $place ) {
		same( "places: $place", $want( $place ), $menu( gn_place( $place ) ) );
		same( "places: $place has one title, and a line for the progress", array( 1, 1, 1 ), array( substr_count( gn_place( $place ), '<h1' ), substr_count( gn_place( $place ), 'id="gn-progress"' ), substr_count( gn_place( $place ), 'data-place="' . $place . '"' ) ) );
	}
	same( 'places: the number of the recommendations', $want( 'pictures', '1' ), $menu( gn_place( 'pictures', $tip ) ) );
	same( 'places: an address that nobody knows is the overview', array( $want( 'overview' ), 0 ), array( $menu( gn_place( '"><script>' ) ), substr_count( gn_place( '"><script>' ), '<script' ) ) );
	// Redirects: a page of its own in the same menu. Its number is for something to do there, and for nothing else.
	$dead   = $t::item( 'redirect-dead', 'ask', 'Redirects whose new address does not open: 1', '/a/ > /b/.' );
	$circle = $t::item( 'redirect-circle', 'ask', 'Redirects that go in a circle: 1', '/c/ > /d/.' );
	same( 'redirects: two things to do there', $want( 'overview', '', '2' ), $menu( gn_place( 'overview', $dead, $circle ) ) );
	same( 'redirects: an urgent one counts too', $want( 'overview', '', '1' ), $menu( gn_place( 'overview', $t::item( 'redirect-other', 'ask', 'Redirects to another website that nobody confirmed: 1', '/a/ > https://x.example/.' ) ) ) );
	same( 'redirects: a notice and a good one do not, and other things to do neither', $want( 'overview' ), $menu( gn_place( 'overview', $t::item( 'redirect-page', 'info', 'Pages that exist, but visitors are sent on: 1', 'x' ), $t::item( 'redirect-list', 'ok', 'Redirects: 4', 'x' ), $t::item( 'content-404', 'ask', 'Addresses that visitors do not find: 2', 'x' ), $t::item( 'content-404-page', 'ask', 'Missing on pages of this website: 2', 'x' ), $t::item( 'forms-sender', 'ask', 'x', 'y' ) ) ) );
	same( 'redirects: the page has the same menu', $want( 'redirects', '', '1' ), $menu( gn_place( 'overview', $dead ) ? GuardNgin_Board::side( 'redirects' ) : '' ) );
	$GLOBALS['stub_user']['caps'] = array( 'read' );
	same( 'redirects: who may not see the page has no way to it', array_slice( $want( 'overview' ), 0, 3 ), $menu( gn_place( 'overview' ) ) );
	$GLOBALS['stub_user']['caps'] = array( GuardNgin_Settings::cap() );
	same( 'redirects: a drawing of its own', true, GuardNgin_UI::ic( 'redirects' ) !== GuardNgin_UI::ic( 'all' ) );
	same( 'redirects: on a phone only the longest name is a short one', array( 1, 1, 1 ), array( substr_count( gn_place( 'overview' ), 'class="gn-short"' ), substr_count( gn_place( 'overview' ), '<span class="gn-long">Recommendations</span><span class="gn-short">Ideas</span>' ), substr_count( gn_place( 'overview' ), 'class="gn-long"' ) ) );
	// What is urgent or to do about pictures is never only in their place.
	$full = $t::item( 'pictures-space', 'ask', 'The space of this website is nearly full, so copies of pictures wait' );
	same( 'places: a point about pictures stays in the overview', array( 1, 0 ), array( count( gn_titles( gn_board( $full ), 'To do' ) ) + count( gn_titles( gn_board( $full ), 'note' ) ) + count( gn_titles( gn_board( $full ), 'Needs you now' ) ), substr_count( gn_board( $full ), 'gn-pics' ) ) );
	same( 'places: the area leads to them', 1, preg_match( '~data-key="area-pictures".*?<a class="gn-btn" href="[^"]*place=pictures">See all numbers</a>~s', gn_board() ) );
	// The page and the script.
	$tab = static function ( $place ) {
		$_GET['place'] = $place;
		ob_start();
		include GUARDNGIN_DIR . 'admin/tab-dashboard.php';
		unset( $_GET['place'] );
		return ob_get_clean();
	};
	same( 'places: the address keeps the place', array( $want( 'pictures' ), $want( 'overview' ) ), array( $menu( $tab( 'pictures' ) ), $menu( $tab( array( 'pictures' ) ) ) ) );
	$pages->setValue( null, $keep[0] );
	$GLOBALS['stub_user'] = $keep[1];
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'places: an answer is for the place where somebody is', array( 1, 1 ), array( substr_count( $js, "body.append( 'place', board.querySelector( '[data-place]' ).getAttribute( 'data-place' ) )" ), substr_count( file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ), "GuardNgin_Board::board( sanitize_key( self::post( 'place' ) ) )" ) ) );
	// Lines that said nothing new.
	$html = gn_board( $tip, $t::item( 'php-version', 'ask', 'PHP 7.4 is too old' ), $t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' ) );
	same( 'places: fewer words', 0, preg_match( '~Good to know|do not have to do anything|by itself every night|Nothing for you to do~', $html ) );
	// Nothing was checked yet.
	delete_option( GuardNgin_Runner::RESULTS );
	same( 'places: before the first check', array( 1, 1 ), array( substr_count( GuardNgin_Board::board( 'recommendations' ), 'Not checked yet.' ), substr_count( GuardNgin_Board::board( 'pictures' ), 'Not checked yet.' ) ) );
} );

group( 'places: "Make the rest now"', static function () {
	$t     = 'GuardNgin_Tools';
	$N     = 'GuardNgin_Pictures_Now';
	$card  = static function () {
		$html = gn_place( 'pictures', ...GuardNgin_Check_Pictures::judge_progress( array( 'all' => 128, 'done' => 13, 'copies' => 13, 'left' => 0, 'before' => 0, 'after' => 0, 'disk' => 0 ), GuardNgin_Old_Pictures::state() ) );
		return array( preg_match( '~data-do="pictures"[^>]*>(.*?)<~', $html, $m ) ? $m[1] : '', preg_match( '~data-do="pictures" data-to="(\w+)"~', $html, $m ) ? $m[1] : '', substr_count( $html, 'data-live="1"' ), preg_match( '~<div class="gn-go"><p>(.*?)</p>~', $html, $m ) ? strip_tags( $m[1] ) : '' );
	};
	$can = (bool) GuardNgin_Pictures::engine();
	GuardNgin_Rules::set_sending( 'yes' );
	unset( $GLOBALS['options'][ $N::OPTION ], $GLOBALS['options'][ GuardNgin_Old_Pictures::STATE ] );
	same( 'now: a button while pictures wait', $can ? array( 'Make the rest now', 'start', 0 ) : array( '', '', 0 ), array_slice( $card(), 0, 3 ) );
	GuardNgin_Rules::set_sending( 'no' );
	same( 'now: no button when browsers do not get them', array( '', '', 0 ), array_slice( $card(), 0, 3 ) );
	GuardNgin_Rules::set_sending( 'yes' );
	$GLOBALS['options'][ $N::OPTION ] = array( 'on' => 0, 'end' => time() - 2 * DAY_IN_SECONDS, 'why' => 'site' );
	same( 'now: the reason of two days ago is not said', false, strpos( $card()[3], 'Stopped' ) );
	same( 'now: nobody else may press it, and only with POST and the key', 2, preg_match_all( '~public static function ajax_(?:pictures|progress)\(\) \{\s+self::allowed\(\);~', file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-admin.php' ) ) );
	unset( $GLOBALS['options'][ $N::OPTION ] );
	delete_option( GuardNgin_Runner::RESULTS );
} );

/** A database that gives no answer at this moment. */
class Look2_Db extends Fake_Db {
	public function get_results( $q = null ) {
		$this->last_error = 'gone away';
		return array();
	}
}

group( 'places: who may press "Make the rest now", and "Stop"', static function () {
	$N                        = 'GuardNgin_Pictures_Now';
	$night                    = GuardNgin_Pictures::NIGHT;
	$keep                     = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
	$GLOBALS['wpdb']          = new Look2_Db();
	$GLOBALS['cron']          = array();
	gn_board(); // Everything was checked once.
	GuardNgin_Rules::set_sending( 'yes' );
	$press = static function ( $action, $post = array(), $how = '' ) {
		return gn_press( array( 'GuardNgin_Admin', $action ), GuardNgin_Admin::NONCE, $post, $how );
	};
	$no    = array( false, 'Not allowed. Load the page again.', 403 );
	$start = array( 'to' => 'start', 'place' => 'pictures' );
	$stop  = array( 'to' => 'stop', 'place' => 'pictures' );
	foreach ( array( 'key' => 'without the key', 'wrong' => 'the key of another page', 'right' => 'without the right', 'get' => 'an address' ) as $how => $say ) {
		unset( $GLOBALS['options'][ $N::OPTION ] );
		same( "press: $say starts nothing", array( $no, false, false ), array( $press( 'ajax_pictures', $start, $how ), $N::is_on(), wp_next_scheduled( $night ) ) );
		$GLOBALS['options'][ $N::OPTION ] = array( 'on' => time() - 5 );
		$GLOBALS['spawned']               = 0;
		same( "press: $say stops nothing, and learns nothing", array( $no, true, $no, 0 ), array( $press( 'ajax_pictures', $stop, $how ), $N::is_on(), $press( 'ajax_progress', array(), $how ), $GLOBALS['spawned'] ) );
	}
	unset( $GLOBALS['options'][ $N::OPTION ] );

	// Nobody can count them, but the work is on: the button is there, and the page asks again.
	$card = static function ( $html ) {
		return array( substr_count( $html, 'data-live="1"' ), substr_count( $html, 'data-do="pictures" data-to="stop"' ), substr_count( $html, 'The images could not be counted.' ) );
	};
	$GLOBALS['options'][ $N::OPTION ] = array( 'on' => time() - 5 );
	same( 'press: the numbers are not there, and it can be stopped', array( 1, 1, 1 ), $card( GuardNgin_Board::pictures( array() ) ) );
	$r = $press( 'ajax_progress' );
	same( 'press: how far it is, and the next part begins when nobody has started it', array( true, array( 1, 1, 1 ), true, true ), array( $r[0], $card( $r[1]['card'] ), wp_next_scheduled( $night ) <= time(), $GLOBALS['spawned'] > 0 ) );
	$GLOBALS['options'][ $N::OPTION ] = array( 'on' => 0, 'end' => time() - 5, 'why' => 'hand' );
	$GLOBALS['cron']                  = array();
	$r                                = $press( 'ajax_progress' );
	same( 'press: how far it is, when it is over', array( true, array( 0, 0, 1 ), false ), array( $r[0], $card( $r[1]['card'] ), wp_next_scheduled( $night ) ) );

	// "Stop" waits for nobody.
	$GLOBALS['options'][ $N::OPTION ] = array( 'on' => time() - 5 );
	$GLOBALS['cron']                  = array( $night => time() + 5 );
	$lock                             = GuardNgin_Lock::take();
	$r                                = $press( 'ajax_pictures', $stop );
	same( 'press: stop, also while something works', array( true, 'Stopped. The rest comes by itself at night.', false, 'hand', false ), array( $r[0], $r[1]['message'], $N::is_on(), $GLOBALS['options'][ $N::OPTION ]['why'], wp_next_scheduled( $night ) ) );
	if ( GuardNgin_Pictures::engine() ) {
		unset( $GLOBALS['options'][ $N::OPTION ] );
		same( 'press: start, while something works: the page tries again', array( array( true, array( 'busy' => true ), 200 ), false, false ), array( $press( 'ajax_pictures', $start ), $N::is_on(), wp_next_scheduled( $night ) ) );
		GuardNgin_Lock::give( $lock );
		$GLOBALS['spawned'] = 0;
		$r                  = $press( 'ajax_pictures', $start );
		same( 'press: start', array( true, true, true, 1, array( 1, 1, 1 ) ), array( $r[0], $N::is_on(), wp_next_scheduled( $night ) <= time(), $GLOBALS['spawned'], $card( $r[1]['html'] ) ) );
		$began                                  = time() - 100;
		$GLOBALS['options'][ $N::OPTION ]['on'] = $began;
		$press( 'ajax_pictures', $start );
		same( 'press: two times is one time', $began, $GLOBALS['options'][ $N::OPTION ]['on'] );
		unset( $GLOBALS['options'][ $N::OPTION ] );
		GuardNgin_Rules::set_sending( 'no' );
		same( 'press: not where nobody gets the copies', array( array( false, 'Not possible here at the moment. Check the area Images again.', 200 ), false ), array( $press( 'ajax_pictures', $start ), $N::is_on() ) );
		GuardNgin_Rules::set_sending( 'yes' );
		$lock = GuardNgin_Lock::take();
		same( 'press: every answer gives the lock back', true, (bool) $lock );
	}
	GuardNgin_Lock::give( $lock );
	unset( $GLOBALS['options'][ $N::OPTION ] );
	delete_option( GuardNgin_Runner::RESULTS );
	$GLOBALS['cron'] = array();
	$GLOBALS['wpdb'] = $keep;
} );

group( 'places: an odd name in the address stops nothing', static function () {
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'name: what cannot be read is no name, and the page still starts', array( 1, 1, 1 ), array( substr_count( $js, 'decodeURIComponent(' ), preg_match( '~try \{\s+key = decodeURIComponent\( window\.location\.hash\.slice\( 1 \) \);\s+\} catch \( e \) \{\s+key = \'\';~', $js ), preg_match( '~\n\tnamed\(\);\n\tlive\(\);~', $js ) ) );
} );

require_once GUARDNGIN_DIR . 'admin/class-guardngin-history.php';

/** An empty History, and the noon of yesterday: everything there is on one day, whenever the test runs. */
function look2_empty() {
	foreach ( array( GuardNgin_Events::OPTION, GuardNgin_Fixes::LOG, GuardNgin_Runner::HISTORY, GuardNgin_Maillog::OPTION ) as $name ) {
		$GLOBALS['options'][ $name ] = array();
	}
	return strtotime( gmdate( 'Y-m-d' ) . ' 12:00 UTC' ) - DAY_IN_SECONDS;
}

/** An event, as it is kept. */
function look2_event( $time, $type, $id, $title, $data = array(), $user = '', $status = 'info' ) {
	$list   = $GLOBALS['options'][ GuardNgin_Events::OPTION ];
	$list[] = compact( 'time', 'type', 'id', 'status', 'title', 'user', 'data' );
	usort( $list, static function ( $a, $b ) {
		return $a['time'] - $b['time'];
	} );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = $list;
}

/** A round of checks, as it is kept. */
function look2_round( $time, $problems = array(), $new = array(), $solved = array(), $left = array() ) {
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ][] = array( 'time' => $time, 'kind' => '', 'left' => $left, 'counts' => array(), 'fixed' => 0, 'log' => '', 'problems' => $problems, 'new' => $new, 'solved' => $solved );
}

/** The page. */
function look2_page( $get = array() ) {
	$keep = $_GET;
	$_GET = $get;
	ob_start();
	GuardNgin_History::show();
	$html = ob_get_clean();
	$_GET = $keep;
	return str_replace( '&amp;tab=', '&tab=', preg_replace( '~&(?:amp;)?(place|kind|time|show)=~', '&$1=', $html ) );
}

/** What a person reads in the lines: "12:00 title | note | line | line". */
function look2_lines( $html ) {
	$out = array();
	preg_match_all( '~<details class="gn-fold".*?</details>|<div class="gn-row">.*?</div>~s', $html, $m );
	foreach ( $m[0] as $row ) {
		$row   = preg_replace( array( '~<span class="screen-reader-text">.*?</span>~', '~</time><svg~', '~</b> <span>|<li>~', '~</time><span>~', '~<button.*?</button>~' ), array( '', '</time> <svg', ' | ', '</time> ', ' [Undo]' ), $row );
		$out[] = trim( html_entity_decode( strip_tags( str_replace( '&ensp;', ' ', $row ) ), ENT_QUOTES ) );
	}
	return $out;
}

group( 'History: places, filters and time are in the address', static function () {
	$noon = look2_empty();
	$url  = 'https://www.example.com/wp-admin/admin.php?page=guardngin&tab=history';
	$html = look2_page();
	same( 'places: all six, with their number', array( 'Everything' => '0', 'Fixes' => '0', 'Website changes' => '0', /* lane activity */ 'Activity log' => '0', 'Checks' => '0', 'Emails' => '0' ), preg_match_all( '~<a href="[^"]*"[^>]*><svg.*?</svg><span(?: class="gn-long")?>(.*?)</span>(?:<span class="gn-short">[^<]*</span>)?<em>(\d+)</em></a>~s', $html, $m ) ? array_combine( $m[1], $m[2] ) : 0 );
	same( 'places: on a phone only the long names are short ones', array( 2, 2, 1 ), array( substr_count( $html, 'class="gn-short"' ), substr_count( $html, 'class="gn-long"' ), preg_match( '~<a href="[^"]*place=changes[^"]*"[^>]*><svg.*?</svg><span class="gn-long">Website changes</span><span class="gn-short">Changes</span>~s', $html ) ) );
	$css = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' ); // The page Redirects has the menu too, and not the other file.
	same( 'places: one of the two names is never there, also not for a screen reader', array( 1, 1, 1 ), array( substr_count( $css, '.gn-side .gn-short { display: none; }' ), substr_count( $css, '.gn-side .gn-long { display: none; }' ), substr_count( $css, '.gn-side .gn-short { display: inline; }' ) ) );
	same( 'places: plain links, so the back button works and no script is needed', array( $url, "$url&place=fixes", "$url&place=changes", /* lane activity */ "$url&place=activity", "$url&place=checks", "$url&place=emails" ), preg_match_all( '~<a href="([^"]*)"[^>]*><svg~', $html, $m ) ? $m[1] : 0 );
	same( 'places: one of them is where we are', array( 1, 1 ), array( substr_count( $html, ' aria-current="page"' ), substr_count( $html, $url . '" aria-current="page"' ) ) );
	$chips = static function ( $get ) {
		return preg_match_all( '~<a class="gn-chip" href="[^"]*history([^"]*)"( aria-current="true")?>(.*?)</a>~', look2_page( $get ), $m, PREG_SET_ORDER ) ? array_map( static function ( $x ) {
			return $x[3] . ( $x[2] ? ' (here)' : '' ) . ' ' . html_entity_decode( $x[1] );
		}, $m ) : array();
	};
	same( 'filters: none for everything', array(), $chips( array() ) );
	same( 'filters: they keep the place and the time', array( 'All &place=fixes&time=30', 'Done &place=fixes&kind=done&time=30', 'Did not work (here) &place=fixes&kind=failed&time=30', 'Taken back &place=fixes&kind=undone&time=30' ), $chips( array( 'place' => 'fixes', 'kind' => 'failed', 'time' => '30' ) ) );
	same( 'filters: what fits the place', array( 5, 3, 3 ), array( count( $chips( array( 'place' => 'changes' ) ) ), count( $chips( array( 'place' => 'checks' ) ) ), count( $chips( array( 'place' => 'emails' ) ) ) ) );
	same( 'address: nonsense is like nothing', array( $html, $html, $html ), array( look2_page( array( 'place' => '"><script>', 'time' => '8', 'show' => '-5' ) ), look2_page( array( 'place' => array( 'fixes' ), 'kind' => 'done' ) ), look2_page( array( 'show' => 'many', 'time' => array() ) ) ) );
	same( 'time: a form with a button for a browser without script', array( 1, 1, 1, 0 ), array( substr_count( $html, 'method="get" action="https://www.example.com/wp-admin/admin.php"' ), substr_count( $html, '<noscript><button type="submit"' ), substr_count( $html, '<option value="7" selected>' ), substr_count( $html, 'name="place"' ) ) );
	$html = look2_page( array( 'place' => 'changes', 'kind' => 'people', 'time' => 'all' ) );
	same( 'time: the form keeps the place and the filter', array( 1, 1, 1 ), array( substr_count( $html, 'name="place" value="changes"' ), substr_count( $html, 'name="kind" value="people"' ), substr_count( $html, '<option value="all" selected>' ) ) );
	same( 'empty: it says for which time', array( 'Nothing here in the last 7 days.', 'Nothing here.' ), array( strip_tags( strstr( strstr( look2_page(), '<div class="gn-card gn-empty">' ), '</p>', true ) ), strip_tags( strstr( strstr( $html, '<div class="gn-card gn-empty">' ), '</p>', true ) ) ) );

	// Only what is in the time counts, and "Show older" goes further back.
	look2_event( $noon - 20 * DAY_IN_SECONDS, 'user', 'x-1', 'Long ago' );
	look2_event( $noon - 80 * DAY_IN_SECONDS, 'user', 'x-2', 'Very long ago' );
	look2_event( $noon, 'user', 'x-3', 'Yesterday' );
	$older = static function ( $get ) {
		$html = look2_page( $get );
		return array( count( look2_lines( $html ) ), preg_match( '~<div class="gn-older"><a class="gn-btn" href="[^"]*history([^"]*)">~', $html, $m ) ? html_entity_decode( $m[1] ) : '' );
	};
	same( 'older: further back, step by step', array( array( 1, '&time=30#gn-older' ), array( 2, '&time=all#gn-older' ), array( 3, '' ) ), array( $older( array() ), $older( array( 'time' => '30' ) ), $older( array( 'time' => 'all' ) ) ) );
	same( 'older: not where nothing older is', array( 0, '' ), $older( array( 'place' => 'checks' ) ) );
	$html = look2_page( array( 'time' => 'all' ) );
	same( 'days: each has its name', array( 'Yesterday, ' . gmdate( 'j M', $noon ), gmdate( 'l, j M', $noon - 20 * DAY_IN_SECONDS ), gmdate( 'l, j M', $noon - 80 * DAY_IN_SECONDS ) ), preg_match_all( '~<section class="gn-day"><h3>(.*?)</h3>~', $html, $m ) ? $m[1] : 0 );
	look2_empty();
	look2_event( time(), 'user', 'x', 'Now' );
	same( 'days: today', 1, substr_count( look2_page(), '<h3>Today</h3>' ) );
} );

group( 'History: no Undo where nothing can go back', static function () {
	look2_empty();
	$line = static function ( $old, $new ) {
		return array( 'key' => 'k1', 'time' => time(), 'fix' => 'default-role', 'by' => 'automatic', 'ok' => true, 'message' => 'Done.', 'old' => $old, 'new' => $new, 'undone' => 0, 'part' => '' );
	};
	$is = static function ( $old, $new ) use ( $line ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( $line( $old, $new ) );
		$button = false !== strpos( look2_page( array( 'time' => 'all' ) ), 'data-do="undo"' );
		$r      = GuardNgin_Fixes::undo( 'k1' );
		return array( $button, $r['ok'], $r['message'] );
	};
	same( 'undo: the state from before is not known', array( false, false, 'This line cannot be undone.' ), $is( null, null ) );
	same( 'undo: nothing was changed, and nobody says that the old value is back', array( false, 'Nothing was changed by this, so there is nothing to take back.' ), array_slice( $is( array(), array() ), 1 ) );
	$GLOBALS['options']['default_role'] = 'subscriber';
	same( 'undo: with the state from before', array( true, true ), array_slice( $is( array( 'default_role' => 'editor' ), array( 'default_role' => 'subscriber' ) ), 0, 2 ) );
	look2_empty();
} );

group( 'History: 20 lines, and no work for the others', static function () {
	$noon = look2_empty();
	for ( $i = 0; $i < 300; $i++ ) {
		look2_event( $noon - 60 * $i, 'update', "plugin:p$i/p.php", "Updated: P$i 1 > 2", array( 'name' => "P$i", 'from' => '1', 'to' => '2', 'now' => '2', 'ok' => true, 'how' => 'auto' ) );
	}
	$html = look2_page();
	same( 'long: 20 lines, and the number of all', array( 20, 1, 1 ), array( count( look2_lines( $html ) ), substr_count( $html, '<span class="gn-long">Website changes</span><span class="gn-short">Changes</span><em>300</em>' ), substr_count( $html, 'history&show=40#gn-older">Show older</a>' ) ) );
	same( 'long: the first of the new ones can be jumped to', array( array(), '<time id="gn-older" datetime="' . gmdate( 'c', $noon - 1200 ) . '">' ), array( preg_match( '~id="gn-older"~', $html ) ? 1 : array(), preg_match( '~<time id="gn-older"[^>]*>~', look2_page( array( 'show' => '40' ) ), $m ) ? $m[0] : 0 ) );
	same( 'long: all of them, and never more than the most', array( 300, 1000 ), array( count( look2_lines( look2_page( array( 'show' => '99999' ) ) ) ), GuardNgin_History::MOST ) );
	same( 'long: a page of 20 is small', true, strlen( $html ) < 20000 );
} );

group( 'History: what changed on the website', static function () {
	$noon  = look2_empty();
	$see   = static function ( $kind = '' ) {
		return look2_lines( look2_page( array( 'place' => 'changes', 'kind' => $kind ) ) );
	};
	$up    = static function ( $time, $from, $to, $more = array(), $user = '' ) {
		look2_event( $time, 'update', 'plugin:some/some.php', 'Updated', $more + array( 'name' => 'Some Plugin', 'from' => $from, 'to' => $to, 'now' => $to, 'ok' => true, 'why' => '', 'how' => 'user' ), $user );
	};
	$gone  = static function ( $time, $file, $name = '', $user = 'ada' ) {
		look2_event( $time, 'plugin', 'watch-plugin-deleted', 'A plugin was deleted', array( 'plugin' => $file, 'name' => $name ), $user );
	};
	$up( $noon, '1.0', '1.1', array(), 'ada' );
	same( 'update: from and to, and by whom', array( '12:00 Some Plugin updated | 1.0 to 1.1, by ada' ), $see() );
	$up( $noon + 3600, '1.1', '1.2', array( 'how' => 'guardngin' ) );
	$up( $noon + 7200, '1.2', '1.10', array( 'how' => 'auto' ) );
	same( 'update: several in a day are one line', array( '14:00 Some Plugin updated, 3 times | 1.0 to 1.10 | 14:00 1.2 to 1.10, by WordPress itself | 13:00 1.1 to 1.2, by GuardNgin | 12:00 1.0 to 1.1, by ada' ), $see( 'updates' ) );
	look2_empty();
	$up( $noon, '5.1', '5.2', array( 'now' => '5.1', 'ok' => false, 'why' => 'No licence.' ), 'ada' );
	$up( $noon - 60, '5.1', '5.1' );
	$up( $noon - 120, '5.2', '5.1', array( 'how' => 'outside' ) );
	look2_event( $noon - 180, 'update', 'core', 'WordPress was updated' );
	same( 'update: no, again, back, and an old event', array( '12:00 Some Plugin was not updated Did not work | It stays at 5.1, not 5.2, by ada. No licence.', '11:59 Some Plugin was installed again | Version 5.1', '11:58 Some Plugin went back to an older version | 5.2 to 5.1, from outside WordPress', '11:57 WordPress was updated' ), $see() );
	// join 1.7.0: one that GuardNgin took back. Its reason is the end of a sentence.
	look2_empty();
	$up( $noon, '5.1', '5.2', array( 'now' => '5.1', 'ok' => false, 'how' => 'guardngin', 'why' => 'the home page ends with a PHP error: Uncaught Error: x in plugins/some/some.php:2' ) );
	same( 'update: taken back by GuardNgin', array( '12:00 Some Plugin was not updated Did not work | GuardNgin tried 5.2 and kept 5.1. The home page ends with a PHP error: Uncaught Error: x in plugins/some/some.php:2.' ), $see() );

	look2_empty();
	$gone( $noon, 'one/one.php', 'Number One' );
	same( 'plugin: what and which', array( '12:00 Plugin deleted: Number One | By ada.' ), $see( 'plugins' ) );
	look2_event( $noon - 86400, 'plugin', 'watch-plugin-on', 'A plugin was switched on', array( 'plugin' => 'two/two.php', 'name' => 'Number Two' ) );
	$gone( $noon - 100, 'two/two.php' );
	$gone( $noon - 200, 'three/three.php' );
	same( 'plugin: several in a few minutes are one line', '12:00 3 plugins deleted | Number One, Number Two, three. By ada. | 12:00 Number One | 11:58 Number Two | 11:56 three', $see()[0] );
	$gone( $noon - 1000, 'four/four.php' );
	$gone( $noon - 1010, '', '', 'bob' );
	look2_event( $noon - 2000, 'plugin', 'watch-plugin-on', 'A plugin was switched on, not through WordPress', array( 'found' => 'check', 'count' => 2, 'what' => array( 'two/two.php', 'five/five.php' ) ) );
	same( 'plugin: what nobody knows is said', array( '11:43 Plugin deleted: four | Only the name of its folder is known. By ada.', '11:43 A plugin was deleted | Which one is not known. By bob.', '11:26 2 plugins switched on | Number Two, five. Not through WordPress.' ), array_slice( $see(), 1, 3 ) );

	look2_empty();
	look2_event( $noon, 'user', 'watch-admin-new', 'New administrator', array( 'login' => '<b>eve', 'user_id' => 9 ), '', 'urgent' );
	look2_event( $noon - 60, 'problem', 'watch-address', 'The address of the website was changed', array( 'from' => 'http://a.example', 'to' => 'https://a.example' ), 'ada', 'urgent' );
	look2_event( $noon - 120, 'file', 'watch-file-odd', 'A new file, not through WordPress', array( 'found' => 'check', 'count' => 1, 'what' => array( 'x.php' ) ) );
	same( 'others: with the words of the dashboard', array( '12:00 Somebody who is not in your list can manage this website Urgent | <b>eve', '11:59 Somebody changed the address of the website Urgent | http://a.example to https://a.example, by ada', 3, 1, 1 ), array( $see()[0], $see()[1], count( $see() ), count( $see( 'people' ) ), count( $see( 'files' ) ) ) );
	same( 'others: an address is no point of a check', array( 0, 3 ), array( count( look2_lines( look2_page( array( 'place' => 'checks' ) ) ) ), count( look2_lines( look2_page() ) ) ) );
	same( 'others: escaped', 0, substr_count( look2_page(), '<b>eve' ) );
} );

group( 'History: a plugin that is deleted keeps its name', static function () {
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-watch.php' );
	same( 'deleted: GuardNgin looks before it goes, and cannot stop it', 1, preg_match( "~add_action\( 'delete_plugin', GuardNgin_Quiet::hook\( array\( __CLASS__, 'plugin_goes' \) \) \);~", $code ) );
	look2_empty();
	$dir = WP_PLUGIN_DIR . '/look2-gone';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( "$dir/gone.php", "<?php\n/*\nPlugin Name: Gone Tomorrow\nVersion: 1.0\n*/\n" );
	GuardNgin_Watch::plugin_goes( 'look2-gone/gone.php' );
	unlink( "$dir/gone.php" );
	rmdir( $dir );
	GuardNgin_Watch::plugin_deleted( 'look2-gone/gone.php', true );
	GuardNgin_Watch::plugin_deleted( 'look2-other/other.php', true );
	same( 'deleted: the event has the name', array( '', 'Gone Tomorrow' ), array_map( static function ( $e ) {
		return $e['data']['name'];
	}, GuardNgin_Events::all() ) );
} );

group( 'History: each point of a check is there once', static function () {
	$noon = look2_empty();
	$see  = static function ( $kind = '' ) {
		return look2_lines( look2_page( array( 'place' => 'checks', 'kind' => $kind ) ) );
	};
	$p    = array( 'content-links' => 'Broken pages or links: 11', 'house-tomorrow' => 'Old downloads: 4', 'files-uploads-php' => 'PHP files in uploads: 2' );
	look2_round( $noon - 10800, $p, array_keys( $p ) );
	same( 'check: the very first one', array( '09:00 First check: 3 new | New: 11 links lead nowhere | New: Old downloads: 4 | New: 2 files that do not belong in the image folder' ), $see() );
	// The events say the same, and one more that is between two rounds.
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ] = array();
	look2_round( $noon - 10800 );
	look2_event( $noon + 1, 'problem', 'content-links', $p['content-links'], array(), '', 'todo' );
	look2_event( $noon + 1, 'problem', 'files-uploads-php', $p['files-uploads-php'], array(), '', 'urgent' );
	look2_event( $noon + 2, 'solved', 'email-odd', 'Something with emails' );
	look2_event( $noon - 3600, 'problem', 'house-tomorrow', $p['house-tomorrow'], array(), '', 'todo' );
	look2_round( $noon, $p, array_keys( $p ), array( 'Something with emails' ) );
	same( 'check: once, the urgent one first', array( '12:00 Check: 2 new, 1 solved | New: 2 files that do not belong in the image folder Urgent | New: 11 links lead nowhere | Solved: Something with emails', '11:00 Check: 1 new | New: Old downloads: 4', '09:00 First check: nothing found' ), $see() );
	$kept = $GLOBALS['options'];
	// Two checks within five minutes: what the second one found is its own, and the first one does not take it.
	look2_round( $noon + 1000 );
	look2_event( $noon + 1000, 'solved', 'house-files-log', 'PHP writes errors' );
	look2_round( $noon + 1263, $p, array( 'content-links' ) );
	look2_event( $noon + 1263, 'problem', 'content-links', $p['content-links'], array(), '', 'todo' );
	look2_event( $noon + 1100, 'problem', 'house-tomorrow', $p['house-tomorrow'], array(), '', 'todo' );
	same( 'check: two checks within minutes, each with its own', array( '12:21 Check: 1 new | New: 11 links lead nowhere', '12:16 Check: 1 new, 1 solved | New: Old downloads: 4 | Solved: A part of the website makes errors' ), array_slice( $see(), 0, 2 ) );
	$GLOBALS['options'] = $kept;
	look2_round( $noon + 3600, $p );
	look2_round( $noon + 7200, $p );
	look2_round( $noon + 7300, $p, array(), array(), array( 'forms', 'email' ) );
	look2_round( $noon + 7400, $p, array(), array( 'Something else' ) );
	same( 'check: quiet ones are one line, what did not finish is said', array( '14:03 Check: 1 solved | Solved: Something else', '14:01 Check: nothing new | Did not finish: Forms, Email records.', '14:00 3 checks: nothing new | 14:00 Nothing new | 13:00 Nothing new | 09:00 Nothing new' ), array_slice( $see(), 0, 3 ) );
	same( 'check: the filters', array( 2, 1 ), array( count( $see( 'found' ) ), count( $see( 'solved' ) ) ) );
	same( 'check: nowhere a second time', 1, substr_count( look2_page(), 'Old downloads: 4' ) );
} );

group( 'History: fixes, with Undo as before', static function () {
	$noon = look2_empty();
	$line = static function ( $time, $fix, $ok, $message, $more = array() ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ][] = $more + array( 'key' => 'k' . $time, 'time' => $time, 'fix' => $fix, 'by' => 'automatic', 'ok' => $ok, 'message' => $message, 'old' => array(), 'new' => array(), 'undone' => 0 );
	};
	$see  = static function ( $kind = '' ) {
		return look2_lines( look2_page( array( 'place' => 'fixes', 'kind' => $kind ) ) );
	};
	$all  = GuardNgin_Fixes::all();
	$line( $noon, 'registration-off', true, 'Registration is off. Tested on the website.', array( 'by' => 'ada' ) );
	$line( $noon + 60, 'registration-off', false, 'The setting could not be saved.' );
	$line( $noon + 120, 'expired-transients', true, 'Deleted 12 expired entries.' );
	$line( $noon + 180, 'registration-off', true, 'Registration is off.', array( 'undone' => $noon + 600 ) );
	$line( $noon + 240, 'registration-off', false, 'The test comes.', array( 'open' => 1 ) );
	$line( $noon + 300, 'registration-off', false, 'Once more the same.', array( 'again' => 1 ) );
	$own = $all['registration-off']['title'];
	same( 'fixes: what is different now is the title', array( "12:04 $own Not finished | The test comes.", '12:03 Registration is off Taken back | Taken back at 12:10.', '12:02 Deleted 12 expired entries', "12:01 $own Did not work | The setting could not be saved.", '12:00 Registration is off | Tested on the website. By ada. [Undo]' ), $see() );
	// join 1517: the tick only beside one that worked.
	$pic  = static function ( $icon, $flag ) {
		return preg_match( '~' . preg_quote( GuardNgin_UI::ic( $icon ), '~' ) . '<span class="gn-who"><b>(?:(?!</b>).)*' . $flag . '<~s', look2_page( array( 'place' => 'fixes' ) ) );
	};
	same( 'fixes: one that did not work has a cross and no tick', array( 1, 0 ), array( $pic( 'close', 'Did not work' ), $pic( 'fixes', 'Did not work' ) ) );
	same( 'fixes: one that is not finished has a clock and no tick', array( 1, 0 ), array( $pic( 'checks', 'Not finished' ), $pic( 'fixes', 'Not finished' ) ) );
	same( 'fixes: the control, one that worked has the tick', 1, preg_match( '~' . preg_quote( GuardNgin_UI::ic( 'fixes' ), '~' ) . '<span class="gn-who"><b>Deleted 12 expired~', look2_page( array( 'place' => 'fixes' ) ) ) );
	same( 'fixes: the filters', array( 2, 1, 1 ), array( count( $see( 'done' ) ), count( $see( 'failed' ) ), count( $see( 'undone' ) ) ) );
	same( 'fixes: Undo asks as on the dashboard', 1, substr_count( look2_page(), 'data-do="undo" data-key="k' . $noon . '" data-ask="Undo this?"' ) );
	// The events about them say nothing new. Who took it back is only there.
	look2_event( $noon + 1, 'fix', 'registration-off', $own, array( 'ok' => true, 'by' => 'ada', 'message' => 'Registration is off. Tested on the website.' ) );
	look2_event( $noon + 61, 'fix', 'registration-off', $own . '. This did not work', array( 'ok' => false, 'message' => 'The setting could not be saved.' ) );
	look2_event( $noon + 600, 'fix', 'registration-off', 'Taken back: ' . $own, array( 'by' => 'bob' ), 'bob' );
	same( 'fixes: an event is no second line', array( 5, '12:03 Registration is off Taken back | Taken back at 12:10 by bob.' ), array( count( $see() ), $see()[1] ) );
	// Only an event: a copy that was deleted later.
	look2_event( $noon + 700, 'fix', 'expired-transients', 'A copy was deleted after 30 days', array( 'message' => '3 files.' ) );
	same( 'fixes: what only an event says is a line', '12:11 A copy was deleted after 30 days | 3 files.', $see()[0] );
	// lane 156: the timer came to the end of a fix, and its message is longer than a title may be.
	look2_empty();
	$long = 'Old Slider 1.2 is deleted. ' . str_repeat( 'With it went a folder. ', 12 );
	$line( $noon, 'expired-transients', true, $long );
	GuardNgin_Events::add( 'fix', 'expired-transients', 'info', $long, array( 'ok' => true ) );
	same( 'fixes: a long message is no second line', array( true, 1 ), array( strlen( GuardNgin_Events::all()[0]['title'] ) < strlen( $long ), count( $see() ) ) );
	GuardNgin_Events::add( 'fix', 'expired-transients', 'info', 'Another ' . $long, array( 'ok' => true ) );
	same( 'fixes: another long message is one', 2, count( $see() ) );
	// lane 156: the name of a point that only GuardNgin knows.
	$gone = static function ( $what ) use ( $noon ) {
		look2_empty();
		look2_event( $noon, 'guard', 'ignored-gone', 'A warning that was ignored is gone', array( 'what' => $what ) );
		return look2_lines( look2_page() );
	};
	same( 'ignored and gone: no inner name of an older version', array( '12:00 A warning that was ignored is gone' ), $gone( 'security-mu-plugins' ) );
	same( 'ignored and gone: the title of the point', array( '12:00 A warning that was ignored is gone | PHP files in uploads: 1' ), $gone( 'PHP files in uploads: 1' ) );
	// An old fix, taken back now.
	look2_empty();
	$line( $noon - 20 * DAY_IN_SECONDS, 'registration-off', true, 'Registration is off.', array( 'undone' => $noon ) );
	look2_event( $noon, 'fix', 'registration-off', 'Taken back: ' . $own, array( 'by' => 'ada' ), 'ada' );
	same( 'fixes: taken back later than the time that is shown', array( array( "12:00 Taken back: $own | By ada." ), 1 ), array( $see( 'undone' ), count( look2_lines( look2_page( array( 'place' => 'fixes', 'time' => '30' ) ) ) ) ) );
} );

// lane 161-clear.
group( 'History: one change is there once, and so is what fails again and again', static function () {
	$noon = look2_empty();
	$line = static function ( $time, $fix, $ok, $message, $more = array() ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ][] = $more + array( 'key' => 'k' . $time, 'time' => $time, 'fix' => $fix, 'by' => 'automatic', 'ok' => $ok, 'message' => $message, 'old' => array(), 'new' => array(), 'undone' => 0 );
	};
	$turn = static function ( $time, $id, $name, $data = array( 'own' => true ), $user = '' ) {
		look2_event( $time, 'plugin', $id, 'A plugin changed', $data + array( 'plugin' => strtolower( $name ) . '/x.php', 'name' => $name ), $user );
	};
	$see  = static function ( $place ) {
		return look2_lines( look2_page( array( 'place' => $place ) ) );
	};
	$line( $noon, 'registration-off', true, 'Newguard has the place of Oldguard now.', array( 'undone' => $noon + 7200 ) );
	$turn( $noon + 600, 'watch-plugin-on', 'Newguard' );
	$turn( $noon + 900, 'watch-plugin-off', 'Oldguard' );
	$turn( $noon + 7800, 'watch-plugin-on', 'Oldguard' );
	same( 'own work: only the line of the fix', array( 1, 0, 1 ), array( count( $see( 'fixes' ) ), count( $see( 'changes' ) ), count( $see( 'all' ) ) ) );
	$line( $noon + 60, 'registration-off', true, 'All-In-One Security has the place of Wordfence now.' );
	look2_event( $noon + 70, 'plugin', 'watch-plugin-off', 'x', array( 'own' => true, 'plugin' => 'wordfence/wordfence.php', 'name' => 'Wordfence Security' ) );
	look2_event( $noon + 80, 'plugin', 'watch-plugin-on', 'x', array( 'own' => true, 'plugin' => 'all-in-one-wp-security-and-firewall/wp-security.php', 'name' => 'All-In-One Security (AIOS) \xE2\x80\x93 Security and Firewall' ) );
	same( 'own work: also when the plugin calls itself something longer', 0, count( $see( 'changes' ) ) );
	$turn( $noon + 1000, 'watch-plugin-on', 'Newguard', array(), 'ada' );
	$turn( $noon + 1100, 'watch-plugin-off', 'Helper' );
	$turn( $noon - 13 * HOUR_IN_SECONDS, 'watch-plugin-off', 'Oldguard' );
	same( 'a person, a plugin that no fix names, and another day: each one stays', array( 'Plugin switched off: Helper | By GuardNgin.', 'Plugin switched on: Newguard | By ada.', 'Plugin switched off: Oldguard | By GuardNgin.' ), array_map( static function ( $l ) {
		return substr( $l, 6 );
	}, $see( 'changes' ) ) );

	look2_empty();
	$no = 'Form Vault was not installed: GitHub gave no complete answer.';
	foreach ( array( 4, 3, 2 ) as $days ) {
		$line( $noon - $days * DAY_IN_SECONDS, 'registration-off', false, $no );
	}
	$line( $noon - DAY_IN_SECONDS, 'registration-off', false, 'Something else.' );
	$line( $noon - 3600, 'registration-off', false, $no );
	$line( $noon, 'registration-off', false, $no );
	$all = $see( 'fixes' );
	same( 'the same again and again is one line, at its last time', array( 3, 1, 0, 1 ), array( count( $all ), preg_match( '~^12:00 .* \\| ' . preg_quote( $no . ' Tried 2 times since ' . GuardNgin_UI::date( $noon - 3600 ) . '.', '~' ) . '$~', $all[0] ), substr_count( $all[1], 'Tried' ), substr_count( $all[2], 'Tried 3 times since ' . GuardNgin_UI::date( $noon - 4 * DAY_IN_SECONDS ) ) ) );
	$line( $noon + 60, 'registration-off', true, 'Registration is off.' );
	$line( $noon + 120, 'registration-off', false, $no );
	same( 'after one that worked it is a new line', array( 5, 0 ), array( count( $see( 'fixes' ) ), substr_count( $see( 'fixes' )[0], 'Tried' ) ) );
} );
// end of lane 161-clear.

group( 'History: emails, without what is private', static function () {
	$noon = look2_empty();
	$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array(
		array( 'time' => $noon, 'result' => 'sent', 'to' => 'o***@example.com', 'subject' => '' ),
		array( 'time' => $noon + 60, 'result' => 'failed (login refused)', 'to' => 'o***@example.com', 'subject' => '' ),
		array( 'time' => $noon + 120, 'result' => 'held', 'to' => 'o***@example.com', 'subject' => '[Test] <i>Form' ),
	);
	$see = static function ( $kind = '' ) {
		return look2_lines( look2_page( array( 'place' => 'emails', 'kind' => $kind ) ) );
	};
	same( 'emails: sent, held, not sent', array( '12:02 [Test] <i>Form Held back for a test | o***@example.com', '12:01 An email of this website Not sent | o***@example.com. Login refused.', '12:00 An email of this website | o***@example.com' ), $see() );
	same( 'emails: the filters', array( 1, 2 ), array( count( $see( 'sent' ) ), count( $see( 'bad' ) ) ) );
	same( 'emails: not under Everything', array( 0, 1 ), array( count( look2_lines( look2_page() ) ), substr_count( look2_page(), '<span>Everything</span><em>0</em>' ) ) );
	same( 'emails: escaped, and it says what is not kept', array( 0, 1 ), array( substr_count( look2_page( array( 'place' => 'emails' ) ), '<i>' ), substr_count( look2_page( array( 'place' => 'emails' ) ), 'never the text' ) ) );
	look2_empty();
} );

group( 'nobody knows: no good news while something was not looked at', static function () {
	$t    = 'GuardNgin_Tools';
	$cron = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : array();
	unset( $GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] ); // So the next check has no day.
	$list = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'];
	$top  = static function ( $html ) {
		return array( 1 === preg_match( '~<svg class="gn-face"~', $html ), preg_match( '~<h1[^>]*>(.*?)</h1><p>(.*?) ?Last check~', $html, $m ) ? $m[1] : '', isset( $m[2] ) ? $m[2] : '' );
	};
	$area = static function ( $html, $module ) {
		return preg_match( '~data-key="area-' . $module . '".*?<span class="gn-is gn-is-(\w+)"><svg.*?</svg><span>(.*?)</span>~s', $html, $m ) ? $m[1] . ': ' . $m[2] : '';
	};
	// As somebody saw it: PHP died twice in one part, and everything else is fine.
	$html = gn_board( $t::item( 'files-not-finished-1', 'ask', 'A part of this check did not finish', 'PHP stopped this part two times.' ) );
	same( 'dark: a check that did not finish', array( array( false, 'Nothing to do', 'Not everything is checked in Files.' ), 'open: Not finished', 'good: Good', 0 ), array( $top( $html ), $area( $html, 'files' ), $area( $html, 'speed' ), substr_count( $html, 'All caught up!' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-not-finished-1' ) ) );
	$html = GuardNgin_Board::board();
	same( 'dark: also when somebody ignores that', array( array( false, 'Nothing to do' ), 'open: 1 ignored' ), array( array_slice( $top( $html ), 0, 2 ), $area( $html, 'files' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	$html = gn_board( $t::item( 'files-not-finished-1', 'ask', 'x' ), array( 'unknown' => 'try', 'since' => time() ) + $t::item( 'files-core', 'info', 'y' ), $t::item( 'email-way', 'ask', 'An SMTP plugin was added: Post SMTP' ) + array( 'who' => 'team' ) );
	same( 'dark: each part once', array( false, 'Nothing to do', '1 part could not be checked. GuardNgin tries again with the next check. Not everything is checked in Email records.' ), $top( $html ) );
	$html = gn_board( $t::item( 'files-not-finished-1', 'ask', 'x' ), $t::item( 'content-links', 'ask', 'Broken pages or links: 2' ) );
	same( 'dark: a thing to do comes first', array( false, '1 thing to do', '' ), $top( $html ) );

	// Every row of the list that says something like this. What is not meant has its reason here.
	$says = '~\bnobody (?:knows|can say|has checked)\b|\bnot known\b|could not be (?:checked|read|tested|compared|looked)|cannot (?:see (?:if|what|why)|look|say)|\bnot (?:tested|checked) yet|did not (?:finish|run)|does not know if|wait for their first|gave no clear answer~i';
	$not  = array(
		'files-cache-php'         => 'Files that nobody knows: they were looked at.',
		'watch-again'             => 'A line of History.',
		'vault-unsent (maybe)'    => 'The enquiries are known. They are work for a person.',
		'vault-maybe'             => 'The same, of the time before GuardNgin: never work.',
		'house-files-unsure'      => 'Files that stay: no harm.',
		'house-gone-* (unread)'   => 'Something that stays: no harm.',
		'house-gone-* (stays)'    => 'The same.',
		'house-tables-unread'     => 'The same, and the check says itself if it can look another time.',
		'settings-admin-email'    => 'A question to a person, with a button.',
		'email-way'               => 'The test was read.',
		'vault-limit (late)'      => 'What is not known is the next enquiry. The point itself is always "To do", see GuardNgin_Mail_Why.', // lane 155
		'vault-mailbox (late)'    => 'The same, with a button.', // lane 155
		'settings-sells (no product)' => 'It was looked at. What nobody can say is what comes one day.', // join 160
		'backup-plugin (unsure)'  => 'A question to a person, with a button. It is known that there are no backups.', // join 160
		'standard-rocket-look'    => 'GuardNgin has tested the website. The look of a person comes on top of that.', // join 160
		'updates-auto (no night)' => 'The setting was read. It only says why GuardNgin installs nothing by itself.', // lane 170
		'security-ad-links (unread)' => 'Only our team can solve it, so it is a fact for the team and no notice: GuardNgin_Tools::OURS.', // lane true-points
		'pictures-timer'          => 'The timer was looked at. What is wrong is known, and it is work for a person.',
	);
	$bad  = array();
	$n    = 0;
	$calm = 0;
	$seen = array();
	foreach ( $list as $row ) {
		$id = $row['ids'][0];
		if ( empty( $row['dark'] ) && ! preg_match( $says, $row['text'] . ' ' . $row['means'] . ' ' . implode( ' ', $row['titles'] ) ) ) {
			continue;
		}
		if ( isset( $not[ $id ] ) ) {
			$seen[] = $id;
			continue;
		}
		++$n;
		foreach ( $row['titles'] as $title ) {
			// The hardest case: it is work for our team only, so it is a notice and not counted.
			$item = array( 'who' => 'team' ) + $t::item( str_replace( '*', '1', explode( ' ', $id )[0] ), 'ask', preg_replace( '~\{\w+\}~', '3', $title ) );
			$is   = $top( gn_board( $item ) );
			$calm += 'Nothing to do' === $is[1] ? 1 : 0;
			// A few are urgent whoever solves them, and count as a thing then.
			( $is[0] || ( '1 thing to do' !== $is[1] && ( 'Nothing to do' !== $is[1] || 0 !== strpos( $is[2], 'Not everything is checked in ' ) ) ) ) && $bad[] = $id . ': ' . $title . ' => ' . implode( ', ', $is );
		}
	}
	same( 'dark: no row of the list lets the face smile', array(), $bad );
	same( 'dark: these rows were read', true, $n > 30 );
	same( 'dark: most of them are no thing to do', true, $calm > 30 );
	same( 'dark: no exception without its row', array(), array_values( array_diff( array_keys( $not ), $seen, array( 'vault-maybe', 'email-way', 'house-files-unsure' ) ) ) );
	// What nobody can ever check here is said in its area, and is no reason to worry.
	$html = gn_board( array( 'unknown' => 'never' ) + $t::item( 'updates-unknown', 'info', 'No update information: 2' ) );
	same( 'dark: not what nobody can check', array( array( true, 'All caught up!', '' ), 'good: Good, 1 not checked' ), array( $top( $html ), $area( $html, 'updates' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
	$GLOBALS['cron'] = $cron;
} );

group( 'notice: nothing there asks the reader to do something', static function () {
	$t     = 'GuardNgin_Tools';
	$items = array(
		$t::item( 'house-files-log', 'ask', 'PHP writes errors into the folders of WordPress: 1', 'wp-content/error_log. The last one: Call to undefined function x(). Update the plugin or theme that is named there, or ask who made it. Visitors cannot read the file. GuardNgin deletes it by itself when it has no new line for 7 days.' ),
		$t::item( 'updates-old', 'ask', 'Plugins without an update for two years: 1', 'Old One 1.2. Look for a plugin that somebody still looks after.' ),
		$t::item( 'cache-works', 'ask', 'Divi CSS files: 210 MB', '9 folders belong to pages that are gone. Clear it in Divi > Theme Options > Builder > Advanced, then clear WP Rocket. Never delete the folder of a page that exists.' ),
		$t::item( 'php-version', 'ask', 'PHP 7.4 is too old', 'It gets no security updates. Ask the hosting company for PHP 8.3.' ),
		$t::item( 'house-files-backup', 'ask', 'Database: 900 MB', 'It was 200 MB on 2026-12-01. Find out what grows.' ),
	);
	$task  = '~\b(?:Update the plugin|Look for a plugin|Clear it in|Ask the hosting|Find out|then clear)\b|<dt>Needs</dt>|<b>Need help\?</b>|\b(?:our|the) team\b~';
	$html  = gn_board( ...$items );
	same( 'calm: all of them are notices', array( 5, 0 ), array( count( gn_titles( $html, 'note' ) ), count( gn_titles( $html, 'To do' ) ) ) );
	same( 'calm: no task on the page', 0, preg_match_all( $task, $html ) );
	$panel = implode( '', array_map( array( 'GuardNgin_Admin', 'card' ), array( 'housekeeping', 'updates', 'cache', 'php' ) ) );
	same( 'calm: and none in the areas', 0, preg_match_all( $task, $panel ) );
	$has = array( 'Visitors cannot read the file.', 'GuardNgin deletes it by itself when it has no new line for 7 days.', 'Never delete the folder of a page that exists.', 'It gets no security updates.', '9 folders belong to pages that are gone.', 'It was 200 MB on 1 December 2026.' );
	same( 'calm: what it is stays', array(), array_values( array_filter( $has, static function ( $text ) use ( $html, $panel ) {
		return false === strpos( $html, $text ) || false === strpos( $panel, $text );
	} ) ) );
	$data = implode( ' ', array_column( array_merge( ...array_values( array_column( GuardNgin_Runner::results(), 'items' ) ) ), 'detail' ) );
	same( 'calm: the data keep every task, for the command line and the report', array( 1, 1, 1, 1, 1 ), array( substr_count( $data, 'Update the plugin or theme' ), substr_count( $data, 'Look for a plugin' ), substr_count( $data, 'Clear it in Divi' ), substr_count( $data, 'Ask the hosting company for PHP 8.3.' ), substr_count( $data, 'Find out what grows.' ) ) );
	// The same words in a point that a person can solve: all of it is there.
	$html = gn_board( array( 'who' => 'you' ) + $items[1] );
	same( 'calm: a thing to do keeps its task', array( 1, true ), array( count( gn_titles( $html, 'To do' ) ), false !== strpos( $html, 'Look for a plugin that somebody still looks after.' ) ) );
	foreach ( array(
		'Nobody has the password: ask the hosting company.'           => 'Nobody has the password.',
		'The table stays: ' . GuardNgin_Clean::LARGE . '.'            => 'The table stays: too large for an own copy.',
		'Never delete these copies.'                                  => 'Never delete these copies.',
		'Do not delete it: two pages use it.'                         => 'Do not delete it: two pages use it.',
		'Open Settings > General.'                                    => '',
		'Free plugin: delete.'                                        => '',
		'After that, press Check again.'                              => '',
		'Is there a backup?'                                          => '',
		'A person must look at the page.'                             => '',
		'Ask the hosting company. Then test again. It works as before.' => 'It works as before.',
		'Opening hours are on 3 pages.'                               => 'Opening hours are on 3 pages.',
	) as $text => $want ) {
		same( 'calm: ' . $text, $want, implode( ' ', GuardNgin_Facts::calm( GuardNgin_Facts::sentences( $text ) ) ) );
	}
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'the reader may be the client', static function () {
	$t    = 'GuardNgin_Tools';
	$W    = 'GuardNgin_Words';
	$list = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true );
	$bad  = array_filter( $list['rows'], static function ( $row ) {
		return preg_match( '~\bthe client\b~i', $row['text'] . $row['means'] . ( isset( $row['one'] ) ? $row['one'] : '' ) . implode( ' ', array_column( isset( $row['steps'] ) ? $row['steps'] : array(), 'text' ) ) );
	} );
	same( 'reader: no row speaks about the client', array(), array_column( array_column( $bad, 'ids' ), 0 ) );
	$bad = array_filter( array_keys( GuardNgin_Fixes::all() ), static function ( $fix ) use ( $W ) {
		return preg_match( '~\bthe client\b~i', implode( ' ', $W::ask( $fix ) + $W::back( $fix ) ) . $W::plain( GuardNgin_Fixes::all()[ $fix ]['title'] ) );
	} );
	same( 'reader: no question does', array(), array_values( $bad ) );
	$html = gn_board( $t::item( 'forms-test-1', 'ask', 'Contact: the test failed', 'The client is losing enquiries. Nobody got the email.' ) + array( 'who' => 'you' ) );
	same( 'reader: also not in what a check says itself', array( 0, true ), array( preg_match_all( '~\bthe client\b~i', $html ), false !== strpos( $html, 'You are losing enquiries.' ) ) );
	same( 'reader: the data stay', 'The client is losing enquiries. Nobody got the email.', GuardNgin_Runner::results()['forms']['items'][0]['detail'] );
	same( 'reader: the recommendations do not either', 0, preg_match_all( '~\bthe client\b~i', gn_place( 'recommendations', $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' ) ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'pop-up: where the keyboard begins', static function () {
	$bad = array();
	foreach ( GuardNgin_Fixes::all() as $id => $fix ) {
		$ask = GuardNgin_Words::ask( $id );
		if ( ( empty( $fix['undo'] ) || preg_match( '~^(?:Delete|Remove)\b~', $ask['ask'] ) ) === empty( $ask['care'] ) ) {
			$bad[] = $id;
		}
	}
	same( 'begin: at Cancel when something is deleted or there is no Undo, and only then', array(), $bad );
	same( 'begin: a fix with Undo', array( false, true ), array( isset( GuardNgin_Words::ask( 'registration-off' )['care'] ), isset( GuardNgin_Words::ask( 'expired-transients' )['care'] ) ) );
	$html = gn_board( GuardNgin_Tools::item( 'pictures-resmushit', 'fix', 'reSmush.it is still on', '', 'resmushit-off' ), GuardNgin_Tools::item( 'security-registration', 'fix', 'Anyone can register', '', 'registration-off' ) );
	same( 'begin: the button says it', array( 1, 0 ), array( preg_match( '~<button[^>]*data-fix="resmushit-off"[^>]*data-care="1"~', $html ), preg_match( '~<button[^>]*data-fix="registration-off"[^>]*data-care~', $html ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'small things of the page', static function () {
	$t    = 'GuardNgin_Tools';
	$html = gn_board( $t::item( 'security-registration', 'fix', 'Anyone can register', 'Detail.', 'registration-off' ) );
	same( 'row: the arrow is the last thing in the line, as everywhere', array( 1, 0 ), array( preg_match( '~<summary class="gn-who"><b>.*?</b> <span>[^<]*</span><svg class="gn-arrow[^>]*>.*?</svg></summary>~s', $html ), preg_match( '~gn-arrow.*?</b>~s', explode( '</summary>', explode( '<summary class="gn-who">', $html )[1] )[0] ) ) );
	$list = array();
	foreach ( range( 1, 8 ) as $n ) {
		$list[] = "https://example.com/p$n/?a=1&b=2";
	}
	$html = gn_board( $t::item( 'speed-phones', 'ask', 'Pages that can be too narrow on a phone: 8', $t::join( $list, 5 ) . '. WP Rocket shows a page first with a short list of design rules, and this list does not fit a phone. After the fix, pages can take a moment longer to appear.', 'rocket-phones' ) + array( 'who' => 'you', 'parts' => array( 'https://example.com/: 48% (.x)' ) ) );
	$html = explode( '</p>', strstr( $html, '<dl class="gn-facts">' ) )[0]; // The point stands in the list and in its area.
	same( 'facts: pages to open are links under Found, 5 and the rest', array( 1, 5, 1, 0 ), array( preg_match( '~<dt>Found</dt><dd><span><a href="https://example\.com/p1/\?a=1&(?:amp|#0?38);b=2" target="_blank" rel="noopener noreferrer">~', $html ), preg_match_all( '~<a href="https://example\.com/p\d~', $html ), substr_count( $html, 'and 3 more' ), preg_match( '~Address|<dd><span>Pages that can|\.x\)|javascript~', $html ) ) );
	same( 'facts: what stands above is not said twice', array( 0, 1 ), array( substr_count( $html, 'this list does not fit a phone' ), substr_count( $html, 'a moment longer to appear' ) ) );
	$say = GuardNgin_Facts::split( 'Advertisement links with | or ~ are refused', 'The home page opens, but https://www.example.com/?utm_campaign=a|b gets error 403. Google Ads and others put the names of campaigns there.' );
	same( 'facts: the sign in the address of an advertisement stays', true, false !== strpos( (string) wp_json_encode( $say ), 'utm_campaign=a|b gets error 403' ) );
	same( 'facts: something else is no link', 0, substr_count( GuardNgin_Facts::html( array( array( 'Found', array( 'javascript:alert(1)', 'https://a.b/ "x' ), true, true ) ), array() ), '<a ' ) );
	same( 'facts: no line begins with the full stop behind a file', array( 1, 0 ), array( substr_count( GuardNgin_Facts::html( array( array( 'Error', array( 'Broken in wp-content/plugins/a/b.php:214. 2 times.' ), false ) ), array() ), 'b.php:214</code> 2 times.' ), substr_count( GuardNgin_Facts::html( array( array( 'Found', array( 'In wp-content/a/b.php. One.', 'Two.' ), false ) ), array() ), '</code> One.' ) ) );
	// A person, a file, an address, a plugin: the plug is only for the last one.
	foreach ( array( 'person' => array( 'user', 'watch-password' ), 'files' => array( 'file', 'watch-file-odd' ), 'content' => array( 'guard', 'watch-address:home' ), 'changes' => array( 'plugin', 'watch-plugin-on' ), 'updates' => array( 'core', 'watch-core' ) ) as $want => $is ) {
		$line = array( 'place' => 'changes', 'data' => array( array( 'type' => $is[0], 'id' => $is[1] ) ) );
		$draw = new ReflectionMethod( 'GuardNgin_History', 'drawing' );
		PHP_VERSION_ID < 80100 && $draw->setAccessible( true );
		same( "drawing: $want", true, false !== strpos( $draw->invoke( null, $line ), GuardNgin_UI::ICONS[ $want ] ) );
	}
	same( 'drawing: each one exists', array(), array_diff( GuardNgin_History::DRAWINGS, array_keys( GuardNgin_UI::ICONS ) ) );
	// The line of the menu.
	$keep                 = $_GET;
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options' ) );
	GuardNgin_Admin::init();
	$is = static function ( $get ) {
		$_GET = $get;
		return GuardNgin_UI::marked( 'guardngin' );
	};
	same( 'menu: History is marked on its page, and nothing else changes', array( 'admin.php?page=guardngin&tab=history', 'guardngin', 'guardngin', 'guardngin', 'guardngin' ), array( $is( array( 'page' => 'guardngin', 'tab' => 'history' ) ), $is( array( 'page' => 'guardngin' ) ), $is( array( 'page' => 'guardngin', 'tab' => 'dashboard' ) ), $is( array( 'page' => 'guardngin', 'tab' => array( 'history' ) ) ), $is( array( 'page' => 'other', 'tab' => 'history' ) ) ) );
	$_GET = $keep;
} );

group( 'History: small clean-ups of a day are one line', static function () {
	$noon = look2_empty();
	$fix  = static function ( $time, $fix, $message, $more = array() ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ][] = $more + array( 'key' => 'k' . $time, 'time' => $time, 'fix' => $fix, 'by' => 'automatic', 'ok' => true, 'message' => $message, 'old' => array(), 'new' => array(), 'undone' => 0 );
	};
	$see  = static function () {
		return look2_lines( look2_page( array( 'place' => 'fixes', 'kind' => '' ) ) );
	};
	$old  = ' in the home folder, 1 MB. It was an old copy of a plugin or of WordPress.';
	$fix( $noon - 7200, 'old-downloads', 'Deleted 1 old downloads' . $old );
	same( 'one alone is as it was', array( '10:00 Deleted 1 old downloads in the home folder, 1 MB | It was an old copy of a plugin or of WordPress.' ), $see() );
	$fix( $noon - 3600, 'old-downloads', 'Deleted 6 old downloads in the home folder, 7 MB. They were old copies of plugins and WordPress.' );
	same( 'two: one line with the sum, and each of them in it', array( '11:00 Cleaned up: 7 old downloads, 8 MB | GuardNgin did this by itself, 2 times. | 11:00 Deleted 6 old downloads in the home folder, 7 MB. They were old copies of plugins and WordPress. | 10:00 Deleted 1 old downloads' . $old ), $see() );
	$fix( $noon, 'expired-transients', 'Deleted 210 expired entries.' );
	$fix( $noon + 60, 'empty-temp-files', 'Deleted 1 empty files: a.tmp' );
	$fix( $noon + 120, 'rocket-bloat', 'The cache is cleared. It fills again by itself.' );
	same( 'all kinds', '12:02 Cleaned up: 7 old downloads, 8 MB, 210 expired entries, 1 empty file, the cache | GuardNgin did this by itself, 5 times.', strstr( $see()[0], ' | 12:02', true ) );
	$fix( $noon + 180, 'old-downloads', 'Deleted 2 old downloads in the home folder, 2 MB. They were old copies of plugins and WordPress.', array( 'by' => 'ada' ) );
	$fix( $noon + 240, 'old-downloads', 'No file could be deleted. Another user of the server may own them.', array( 'ok' => false ) );
	$fix( $noon + 300, 'comments-off', 'New posts do not accept comments.' );
	same( 'a person, what did not work, and what has Undo: a line of its own', 4, count( $see() ) );
	$fix( $noon - DAY_IN_SECONDS, 'old-downloads', 'Deleted 1 old downloads' . $old );
	$fix( $noon - DAY_IN_SECONDS - 60, 'old-downloads', 'Deleted 1 old downloads' . $old );
	same( 'the day before has its own', array( 5, 1 ), array( count( $see() ), substr_count( implode( "\n", $see() ), 'Cleaned up: 2 old downloads, 2 MB' ) ) );
	same( 'the log has all of them', 10, count( GuardNgin_Fixes::log() ) );
	look2_empty();
	look2_event( $noon, 'fix', 'old-downloads', 'Deleted 1 old downloads' . $old );
	look2_event( $noon - 60, 'fix', 'old-downloads', 'Delete old downloads in the home folder', array( 'ok' => true, 'by' => 'automatic', 'message' => 'Deleted 2 old downloads in the home folder, 300 KB. x' ) );
	same( 'what the log has no more', '12:00 Cleaned up: 3 old downloads, 1 MB', strstr( implode( '', $see() ), ' | ', true ) );
	look2_empty();
} );
