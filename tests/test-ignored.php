<?php
/**
 * Points that a person ignores: what was seen counts, and nothing that comes later.
 *
 * With real files in the pretend uploads folder and the real check, and with points that are put into the results by hand.
 *
 * @package GuardNgin
 */

/**
 * A website with these files in uploads, and a person who may change it.
 *
 * @param array $files Name => text.
 */
function ignored_site( $files = array() ) {
	wipe( WP_CONTENT_DIR );
	mkdir( WP_CONTENT_DIR . '/uploads', 0777, true );
	$GLOBALS['uploads']   = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['options']   = array( 'home' => 'https://example.com', 'active_plugins' => array() );
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options', 'manage_network_options' ) );
	ignored_files( $files );
}

/**
 * Write or delete files in uploads.
 *
 * @param array $files Name => text, null = delete it.
 */
function ignored_files( $files ) {
	foreach ( $files as $name => $text ) {
		$file = WP_CONTENT_DIR . '/uploads/' . $name;
		null === $text ? unlink( $file ) : file_put_contents( $file, $text );
	}
	clearstatcache();
}

/** The look of the night into uploads. Gives the new lines of History, the oldest first. */
function ignored_night() {
	// The night before was not in this second.
	foreach ( array( GuardNgin_Events::OPTION, GuardNgin_Runner::HISTORY ) as $name ) {
		foreach ( get_option( $name, array() ) as $n => $one ) {
			$GLOBALS['options'][ $name ][ $n ]['time'] -= 100;
		}
	}
	foreach ( get_option( GuardNgin_Runner::RESULTS, array() ) as $id => $r ) {
		foreach ( isset( $r['closed'] ) ? $r['closed'] : array() as $name => $time ) {
			$GLOBALS['options'][ GuardNgin_Runner::RESULTS ][ $id ]['closed'][ $name ] = $time - 100;
		}
	}
	$n = count( GuardNgin_Events::all() );
	GuardNgin_Runner::run( 'files:uploads' );
	GuardNgin_Runner::finish( 'daily' );
	$new = array_reverse( array_slice( GuardNgin_Events::all(), 0, count( GuardNgin_Events::all() ) - $n ) );
	return array_map(
		static function ( $e ) {
			return "$e[type] $e[id] $e[status]";
		},
		$new
	);
}

/** Put points into the results the way a check does it. */
function ignored_keep( $module, $items ) {
	$keep = new ReflectionMethod( 'GuardNgin_Runner', 'keep' );
	PHP_VERSION_ID < 80100 && $keep->setAccessible( true );
	$keep->invoke( null, $module, array( 'time' => time(), 'version' => '1', 'seconds' => 1, 'items' => $items ) );
}

/**
 * A point of the results.
 *
 * @param string $id     Id.
 * @param string $module Module.
 */
function ignored_item( $id = 'files-uploads-php', $module = 'files' ) {
	return array_column( GuardNgin_Runner::results()[ $module ]['items'], null, 'id' )[ $id ];
}

/** A person clicks "Ignore" at a point as the page shows it. */
function ignored_click( $id = 'files-uploads-php', $module = 'files', $to = 'ignore' ) {
	return GuardNgin_Ignored::press( $module, $id, GuardNgin_Ignored::shown( ignored_item( $id, $module ) ), $to );
}

/** The list and what is known about it. */
function ignored_list() {
	return array( GuardNgin_Settings::get( 'ignored' ), array_keys( get_option( GuardNgin_Ignored::OPTION, array() ) ) );
}

const IGNORED_EVIL = '<?php eval( $_POST["x"] );';

group( 'ignored: a PHP file in uploads', static function () {
	$I = 'GuardNgin_Ignored';
	$R = 'GuardNgin_Runner';
	ignored_site( array( 'old.php' => '<?php echo 1;' ) );
	same( 'php: found', array( 'problem files-uploads-php urgent' ), array_values( preg_grep( '~files-uploads~', ignored_night() ) ) );
	same( 'php: ignored', array( true, array( array( 'files-uploads-php' ), array( 'files-uploads-php' ) ) ), array( ignored_click()['ok'], ignored_list() ) );
	same( 'php: the next nights are quiet', array( array(), array(), array() ), array( ignored_night(), ignored_night(), array_keys( $R::problems( $R::results() ) ) ) );
	$row = $I::report();
	same( 'php: the report has it', array( 'files-uploads-php', true, 1, 'files' ), array( $row[0]['id'], abs( $row[0]['time'] - time() ) < 5, $row[0]['count'], $row[0]['module'] ) );

	// The danger that this is all about: somebody puts a second one there.
	ignored_files( array( 'new.php' => IGNORED_EVIL ) );
	same( 'php: a second file is news at once, and urgent', array( 'guard ignored-back info', 'problem files-uploads-php urgent' ), ignored_night() );
	same( 'php: and it is not ignored any more', array( array(), array( 'files-uploads-php' ) ), array( GuardNgin_Settings::get( 'ignored' ), array_keys( $R::problems( $R::results() ) ) ) );
	same( 'php: the page says why', 'Somebody ignored this before. It has changed since then, so it is here again.', $I::why( 'files-uploads-php' ) );
	same( 'php: said once', array(), ignored_night() );

	same( 'php: ignored again, now for both', array( true, '' ), array( ignored_click()['ok'], $I::why( 'files-uploads-php' ) ) );
	same( 'php: quiet', array(), ignored_night() );

	// The same number of files and the same names.
	ignored_files( array( 'old.php' => IGNORED_EVIL ) );
	same( 'php: other content under the same name', array( 'guard ignored-back info', 'problem files-uploads-php urgent' ), ignored_night() );
	ignored_click();
	ignored_files( array( 'old.php' => null, 'other.php' => IGNORED_EVIL ) );
	same( 'php: another name with the same content', array( 'guard ignored-back info', 'problem files-uploads-php urgent' ), ignored_night() );
	ignored_click();
	ignored_files( array( 'other.php' => null ) );
	same( 'php: also one file less is not what was seen', 'guard ignored-back info', ignored_night()[0] );

	// Gone: ignoring is over too, so a file that comes later is not hidden.
	ignored_click();
	ignored_files( array( 'new.php' => null ) );
	same( 'php: all are gone', array( 'guard ignored-gone info', 'solved files-uploads-php info' ), ignored_night() );
	$all = wp_list_filter( GuardNgin_Events::all(), array( 'id' => 'ignored-gone' ) );
	same( 'php: History has the title of the point, and not its inner name', 1, preg_match( '~^PHP files in uploads: \d+$~D', end( $all )['data']['what'] ) );
	same( 'php: nothing is ignored any more', array( array(), array() ), ignored_list() );
	ignored_files( array( 'new.php' => IGNORED_EVIL ) );
	same( 'php: exactly the same file comes back', true, in_array( 'problem files-uploads-php urgent', ignored_night(), true ) );

	// More files than the text names.
	$many = array();
	for ( $i = 10; $i < 40; $i++ ) {
		$many[ "f$i.php" ] = "<?php echo $i;";
	}
	ignored_site( $many );
	ignored_night();
	ignored_click();
	same( 'php: 30 files, quiet', array(), ignored_night() );
	ignored_files( array( 'f39.php' => IGNORED_EVIL ) );
	$text = ignored_item()['detail'];
	same( 'php: one that the text does not name has changed', array( false, 'guard ignored-back info' ), array( strpos( $text, 'f39' ), ignored_night()[0] ) );
} );

group( 'ignored: the step could not look', static function () {
	$t    = 'GuardNgin_Tools';
	$sign = $t::item( 'hacked-spam', 'ask', 'Spam links on this website: 2', 'a, b' ) + array( 'step' => 'x', 'sum' => 'one' );
	ignored_site();
	ignored_keep( 'hacked', array( $sign ) );
	ignored_click( 'hacked-spam', 'hacked' );
	// Nobody could look: the sign stays in the results, so it is not over.
	ignored_keep( 'hacked', array( $t::item( 'hacked-not-seen', 'info', 'Could not be read' ) + array( 'unknown' => 'try', 'step' => 'x' ) ) );
	same( 'blind: still ignored', array( 'hacked-spam' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'hacked', array( $sign ) );
	same( 'blind: seen again, the same', array( 'hacked-spam' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'files', array( $t::item( 'files-core', 'ok', 'Fine' ) ) );
	same( 'blind: another group says nothing about it', array( 'hacked-spam' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'hacked', array( $t::item( 'hacked-spam', 'ok', 'No spam links' ) + array( 'step' => 'x' ) ) );
	same( 'blind: a good answer ends it', array(), GuardNgin_Settings::get( 'ignored' ) );
} );

group( 'ignored: other points', static function () {
	$t   = 'GuardNgin_Tools';
	$say = static function ( $was, $now ) {
		ignored_site();
		ignored_keep( 'content', array( $was ) );
		$ok = ignored_click( $was['id'], 'content' )['ok'];
		ignored_keep( 'content', array( $now ) );
		return $ok ? ( GuardNgin_Settings::get( 'ignored' ) ? 'quiet' : 'here again' ) : 'refused';
	};
	$links = static function ( $n, $detail = 'x', $more = array() ) use ( $t ) {
		return $t::item( 'content-links', 'ask', "Broken pages or links: $n", $detail ) + $more;
	};
	same( 'other: the same', 'quiet', $say( $links( 11 ), $links( 11 ) ) );
	same( 'other: fewer', 'quiet', $say( $links( 11 ), $links( 3 ) ) );
	same( 'other: only the text under it is new, a date for example', 'quiet', $say( $links( 11, 'Seen on 1 May' ), $links( 11, 'Seen on 2 May' ) ) );
	same( 'other: more', 'here again', $say( $links( 11 ), $links( 12 ) ) );
	same( 'other: another list, when the check gives a sum', 'here again', $say( $links( 11, 'x', array( 'sum' => 'a' ) ), $links( 11, 'x', array( 'sum' => 'b' ) ) ) );
	same( 'other: another sentence', 'here again', $say( $links( 11 ), $t::item( 'content-links', 'ask', 'The home page is broken' ) ) );
	same( 'other: a day in the title', 'quiet', $say( $t::item( 'email-way', 'ask', 'Logins until 2027-05-03' ), $t::item( 'email-way', 'ask', 'Logins until 2027-06-09' ) ) );
	same( 'other: a version in the title', 'quiet', $say( $t::item( 'php-version', 'ask', 'PHP 8.1.2 is old' ), $t::item( 'php-version', 'ask', 'PHP 8.1.33 is old' ) ) );
	same( 'other: an idea for the client', 'quiet', $say( $t::item( 'content-robots', 'tip', 'Idea: 2' ), $t::item( 'content-robots', 'tip', 'Idea: 2' ) ) );
	same( 'other: it is a sign of a break-in now', 'here again', $say( $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'x' ) + array( 'calm' => true ), $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'x' ) ) );
	same( 'sign: the text under it counts too when there is no sum', 'here again', $say( $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'a, b' ), $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'a, c' ) ) );
	same( 'sign: fewer is not what was seen', 'here again', $say( $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'a, b' ), $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 1', 'a' ) ) );

	// Solved and there again later: a person has said that it does not matter.
	ignored_site();
	ignored_keep( 'content', array( $links( 11 ) ) );
	ignored_click( 'content-links', 'content' );
	ignored_keep( 'content', array( $t::item( 'content-links', 'ok', 'No broken links' ) ) );
	ignored_keep( 'content', array( $links( 9 ) ) );
	same( 'other: gone for a while', array( 'content-links' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'content', array( $links( 12 ) ) );
	same( 'other: and then more than was seen', array(), GuardNgin_Settings::get( 'ignored' ) );

	foreach ( array( 'PHP files in uploads: 3' => 3, '3 pictures are left out' => 3, 'Last complete backup: 2026-12-31 10:20' => null, 'PHP 8.1 is old' => null, 'Errors: 2 in 24 hours' => 2, 'Memory: 64 MB' => null, 'wp-config.php rights: 644' => 644, 'No number' => null, 'Speed: 1.5 s' => null ) as $title => $n ) {
		same( "count: $title", $n, GuardNgin_Ignored::count( $title ) );
	}
} );

group( 'ignored: from an older version', static function () {
	$t = 'GuardNgin_Tools';
	$E = 'GuardNgin_Events';
	ignored_site();
	$sign  = $t::item( 'hacked-spam', 'ask', 'Spam links on this website: 2', 'a, b' );
	$links = $t::item( 'content-links', 'ask', 'Broken pages or links: 11' );
	update_option( GuardNgin_Settings::OPTION, array( 'ignored' => array( 'hacked-spam', 'content-links', 'not-there' ) ) );
	same( 'old: before the first check', array( array( 'id' => 'hacked-spam', 'time' => null, 'count' => null, 'module' => null ), 3 ), array( GuardNgin_Ignored::report()[0], count( GuardNgin_Ignored::report() ) ) );
	ignored_keep( 'content', array( $links ) );
	same( 'old: an ordinary one stays, since when is not known', array( 'id' => 'content-links', 'time' => null, 'count' => 11, 'module' => 'content' ), GuardNgin_Ignored::report()[1] );
	ignored_keep( 'content', array( $t::item( 'content-links', 'ask', 'Broken pages or links: 12' ) ) );
	same( 'old: and is over when there is more', array( 'hacked-spam', 'not-there' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'hacked', array( $sign ) );
	same( 'old: a sign is shown once more, nobody knows what was seen', array( array( 'not-there' ), 'ignored-back', 'A point that was ignored is here again, because nobody knows what was seen then' ), array( GuardNgin_Settings::get( 'ignored' ), $E::all( 0, 1 )[0]['id'], $E::all( 0, 1 )[0]['title'] ) );
	same( 'old: the page says it', 0, strpos( GuardNgin_Ignored::why( 'hacked-spam' ), 'Somebody ignored this before, but nobody knows' ) );
	ignored_click( 'hacked-spam', 'hacked' );
	ignored_keep( 'hacked', array( $sign ) );
	same( 'old: and then it is as with all others', array( array( 'not-there', 'hacked-spam' ), '' ), array( GuardNgin_Settings::get( 'ignored' ), GuardNgin_Ignored::why( 'hacked-spam' ) ) );
	// A result from before 1.4.1 has no sum, and somebody ignored it on the page before the next check. What was behind it nobody knows.
	ignored_keep( 'hacked', array( $sign + array( 'sum' => 'one' ) ) );
	same( 'old: a sign without a sum is shown once more', array( array( 'not-there' ), 0 ), array( GuardNgin_Settings::get( 'ignored' ), strpos( GuardNgin_Ignored::why( 'hacked-spam' ), 'Somebody ignored this before, but nobody knows' ) ) );
	ignored_click( 'hacked-spam', 'hacked' );
	ignored_keep( 'hacked', array( $sign + array( 'sum' => 'one' ) ) );
	same( 'old: and then never again', array( 'not-there', 'hacked-spam' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'hacked', array( $sign + array( 'sum' => 'two' ) ) );
	same( 'old: until it changes', array( 'not-there' ), GuardNgin_Settings::get( 'ignored' ) );
	// Another point only gets its sum.
	ignored_keep( 'content', array( $links ) );
	ignored_click( 'content-links', 'content' );
	ignored_keep( 'content', array( $links + array( 'sum' => 'one' ) ) );
	same( 'old: the first sum of another point', array( 'not-there', 'content-links' ), GuardNgin_Settings::get( 'ignored' ) );
	ignored_keep( 'content', array( $links + array( 'sum' => 'two' ) ) );
	same( 'old: from then on it counts', array( 'not-there' ), GuardNgin_Settings::get( 'ignored' ) );
	// Somebody wrote into the database: rows that are none.
	foreach ( array( 'x', array( 'content-links' => 'x' ), array( 'content-links' => array() ), 5 ) as $n => $odd ) {
		ignored_site();
		update_option( GuardNgin_Settings::OPTION, array( 'ignored' => array( 'content-links' ) ) );
		update_option( GuardNgin_Ignored::OPTION, $odd );
		ignored_keep( 'content', array( $links ) );
		same( "old: odd rows $n", array( array( 'content-links' ), 11, '' ), array( GuardNgin_Settings::get( 'ignored' ), GuardNgin_Ignored::report()[0]['count'], GuardNgin_Ignored::why( 'content-links' ) ) );
	}
} );

group( 'ignored: the click', static function () {
	$I = 'GuardNgin_Ignored';
	ignored_site( array( 'old.php' => '<?php echo 1;' ) );
	ignored_night();
	$seen = $I::shown( ignored_item() );
	// Between the page and the click a check has found another file.
	ignored_files( array( 'new.php' => IGNORED_EVIL ) );
	ignored_night();
	same( 'click: only what the person saw', array( array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' ), array() ), array( $I::press( 'files', 'files-uploads-php', $seen, 'ignore' ), GuardNgin_Settings::get( 'ignored' ) ) );
	$now = $I::shown( ignored_item() );
	foreach ( array( array( 'files', 'files-uploads-php', $now, '' ), array( 'files', 'files-uploads-php', '', 'ignore' ), array( 'hacked', 'files-uploads-php', $now, 'ignore' ), array( 'files', 'x', $now, 'ignore' ) ) as $n => $bad ) {
		same( "click: odd request $n", array( false, array() ), array( $I::press( ...$bad )['ok'], GuardNgin_Settings::get( 'ignored' ) ) );
	}
	$GLOBALS['stub_user'] = array( 'id' => 3, 'caps' => array() );
	same( 'click: needs the right', array( false, false, array() ), array( $I::press( 'files', 'files-uploads-php', $now, 'ignore' )['ok'], $I::press( 'files', 'files-uploads-php', $now, 'look' )['ok'], GuardNgin_Settings::get( 'ignored' ) ) );
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options', 'manage_network_options' ) );
	$I::press( 'files', 'files-uploads-php', $now, 'ignore' );
	$rows                              = get_option( $I::OPTION );
	$rows['files-uploads-php']['time'] = 1000;
	update_option( $I::OPTION, $rows );
	same( 'click: the same click twice is one', array( true, array( 'files-uploads-php' ), 1000 ), array( $I::press( 'files', 'files-uploads-php', $now, 'ignore' )['ok'], GuardNgin_Settings::get( 'ignored' ), $I::report()[0]['time'] ) );
	same( 'click: look again, twice', array( true, true, array( array(), array() ) ), array( $I::press( 'files', 'files-uploads-php', '', 'look' )['ok'], $I::press( 'files', 'files-uploads-php', '', 'look' )['ok'], ignored_list() ) );

	// These two can never be ignored, whatever the request says.
	ignored_keep( 'security', array( GuardNgin_Tools::item( 'security-admins', 'ask', 'Unknown administrators: 1' ) ) );
	same( 'click: not for an administrator that nobody knows', false, ignored_click( 'security-admins', 'security' )['ok'] );

	// Nothing about people.
	ignored_click();
	same( 'kept: only these fields', array( 'time', 'module', 'kind', 'words', 'count', 'sum', 'plain' ), array_keys( get_option( $I::OPTION )['files-uploads-php'] ) );
	$rows = get_option( $I::OPTION );
	update_option( $I::OPTION, array( 'x' => array( 'back' => time() - 31 * DAY_IN_SECONDS, 'why' => 'changed' ) ) + $rows );
	same( 'kept: the sentence is gone after 30 days', '', $I::why( 'x' ) );
	ignored_click( 'files-uploads-php', 'files', 'look' );
	same( 'kept: and the row with the next change', array( array(), array() ), ignored_list() );
} );

// PHP is killed between two writings. Whatever is saved then: shown again is fine, hidden without knowing what is not.
group( 'ignored: killed in between', static function () {
	$I    = 'GuardNgin_Ignored';
	$R    = 'GuardNgin_Runner';
	$names = array( GuardNgin_Settings::OPTION, $I::OPTION, $R::RESULTS );
	$steps = static function ( $do ) use ( $names ) {
		// Every state of the database that a kill can leave behind.
		$states = array();
		$last   = array_intersect_key( $GLOBALS['options'], array_flip( $names ) );
		foreach ( $names as $name ) {
			add_action( "update_option_$name", static function () use ( &$states, $names ) {
				$states[] = array_intersect_key( $GLOBALS['options'], array_flip( $names ) );
			} );
			add_action( "add_option_$name", static function () use ( &$states, $names ) {
				$states[] = array_intersect_key( $GLOBALS['options'], array_flip( $names ) );
			} );
		}
		$do();
		$GLOBALS['hooks'] = array();
		return array_merge( array( $last ), $states );
	};
	$hidden = static function () use ( $R ) {
		return ! isset( $R::problems( $R::results() )['files-uploads-php'] );
	};

	ignored_site( array( 'old.php' => '<?php echo 1;' ) );
	ignored_night();
	$states = $steps( 'ignored_click' );
	$out    = array();
	foreach ( $states as $state ) {
		ignored_files( array( 'old.php' => '<?php echo 1;' ) );
		$GLOBALS['options'] = $state + $GLOBALS['options'];
		$one                = array( $hidden() );
		// Whatever the click left: a new file is news.
		ignored_files( array( 'new.php' => IGNORED_EVIL ) );
		ignored_night();
		$one[] = $hidden();
		ignored_files( array( 'new.php' => null ) );
		$out[] = $one;
	}
	same( 'killed: while it is written, a click never hides a new file', array( true, array( false ), true ), array( count( $out ) > 2, array_values( array_unique( array_column( $out, 1 ) ) ), in_array( true, array_column( $out, 0 ), true ) && in_array( false, array_column( $out, 0 ), true ) ) );

	ignored_site( array( 'old.php' => '<?php echo 1;' ) );
	ignored_night();
	ignored_click();
	ignored_files( array( 'new.php' => IGNORED_EVIL ) );
	$states = $steps( static function () use ( $R ) {
		$R::run( 'files:uploads' );
	} );
	$bad = array();
	foreach ( $states as $n => $state ) {
		$GLOBALS['options'] = $state + $GLOBALS['options'];
		$new                = 'PHP files in uploads: 2' === ignored_item()['title'];
		if ( $new && $hidden() ) {
			$bad[] = $n;
		}
		ignored_night();
		$hidden() && $bad[] = "$n after the next night";
	}
	same( 'killed: while a check ends it, the new file is never hidden', array( true, array() ), array( count( $states ) > 3, $bad ) );
} );

group( 'ignored: one point is looked at alone', static function () {
	$t = 'GuardNgin_Tools';
	$R = 'GuardNgin_Runner';
	ignored_site();
	ignored_keep( 'forms', array( $t::item( 'forms-test-3', 'ask', 'Form "x": the test failed', 'a' ) ) );
	ignored_click( 'forms-test-3', 'forms' );
	$R::replace( 'forms', $t::item( 'forms-test-3', 'ask', 'Form "x": the test failed', 'b' ) );
	same( 'alone: the same', array( 'forms-test-3' ), GuardNgin_Settings::get( 'ignored' ) );
	$R::replace( 'forms', $t::item( 'forms-test-3', 'ask', 'Form "x": says "sent", but WordPress sent no email', 'b' ) );
	same( 'alone: something else', array( array(), true ), array( GuardNgin_Settings::get( 'ignored' ), isset( get_option( $R::RESULTS )['forms']['closed']['forms-test-3'] ) ) );
} );

group( 'ignored: the page', static function () {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-ui.php';
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
	ignored_site( array( 'old.php' => '<?php echo 1;' ) );
	ignored_night();
	$key  = GuardNgin_Ignored::shown( ignored_item() );
	$html = GuardNgin_Board::board();
	same( 'page: "all right" is only for the points about the company and its privacy policy', 0, substr_count( $html, 'Looked at, all right' ) );
	same( 'page: the button says what it is about', 1, preg_match( '~data-do="ignore"[^>]*data-item="files-uploads-php"[^>]*data-key="' . $key . '" data-to="ignore"~', $html ) );
	ignored_click();
	$html = GuardNgin_Board::board();
	same( 'page: and back', array( 1, 0 ), array( preg_match( '~data-do="ignore"[^>]*data-item="files-uploads-php"[^>]*data-to="look"~', $html ), substr_count( $html, 'Somebody ignored this before' ) ) );
	// Every button of a page with all kinds of points does what it says.
	$t = 'GuardNgin_Tools';
	ignored_keep( 'hacked', array( $t::item( 'hacked-spam', 'ask', 'Spam links on this website: 2', 'a, b' ) + array( 'sum' => 'x' ), array( 'time' => time() - 9 * DAY_IN_SECONDS ) + $t::item( 'hacked-google', 'ask', 'Google sees another page than you' ) + array( 'unseen' => time() - DAY_IN_SECONDS ), $t::item( 'hacked-not-compared', 'info', 'Could not be read' ) + array( 'unknown' => 'try', 'since' => time() - 9 * DAY_IN_SECONDS ) ) );
	ignored_keep( 'content', array( $t::item( 'content-links', 'ask', 'Broken pages or links: 11', 'x' ), $t::tip( 'content-videos', 'Videos over 10 MB: 2', 'x', 'May we?' ) ) );
	ignored_keep( 'php', array( $t::item( 'php-version', 'ask', 'PHP 8.1 is old' ), $t::item( 'php-values', 'fix', 'PHP values' ) ) );
	preg_match_all( '~data-do="ignore" data-item="([^"]*)" data-module="([^"]*)" data-key="([^"]*)" data-to="([^"]*)"~', GuardNgin_Board::board() . GuardNgin_Board::board( 'recommendations' ), $all, PREG_SET_ORDER );
	$did = array();
	foreach ( $all as $one ) {
		$did[ $one[1] ] = array( $one[4], GuardNgin_Ignored::press( $one[2], $one[1], $one[3], $one[4] )['ok'] );
	}
	ksort( $did );
	same( 'page: every button', array( 'content-links' => array( 'ignore', true ), 'content-videos' => array( 'ignore', true ), 'files-uploads-php' => array( 'look', true ), 'hacked-google' => array( 'ignore', true ), 'hacked-not-compared' => array( 'ignore', true ), 'hacked-spam' => array( 'ignore', true ), 'php-values' => array( 'ignore', true ), 'php-version' => array( 'ignore', true ) ), $did );
	same( 'page: all of them are ignored now', array( 7, 7 ), array( count( GuardNgin_Settings::get( 'ignored' ) ), count( array_filter( array_column( get_option( GuardNgin_Ignored::OPTION ), 'words' ) ) ) ) );
	ignored_keep( 'hacked', array( $t::item( 'hacked-not-compared', 'ask', 'Files that were added: 1' ) ) );
	same( 'page: one that nobody could check says something now', false, in_array( 'hacked-not-compared', GuardNgin_Settings::get( 'ignored' ), true ) );
	ignored_click();
	ignored_files( array( 'new.php' => IGNORED_EVIL ) );
	ignored_night();
	$html = GuardNgin_Board::board();
	same( 'page: both are here again, and why', array( 2, 1 ), array( substr_count( gn_above( $html ), 'Somebody ignored this before. It has changed since then, so it is here again.' ), preg_match( '~<h2>Needs you now</h2>~', $html ) ) );
	wipe( WP_CONTENT_DIR );
} );

group( 'vault files: the folder of Form Vault is no alarm, a program in it is', static function () {
	ignored_site();
	$own = WP_CONTENT_DIR . '/uploads/form-vault-files';
	mkdir( $own . '/new', 0755, true );
	$is = array(
		'form-vault-files/.htaccess'     => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n",
		'form-vault-files/index.php'     => "<?php\n// Files of visitors. Closed.\n",
		'form-vault-files/new/index.php' => "<?php\n// Files of visitors. Closed.\n",
		'form-vault-files/fv-' . str_repeat( '0a', 16 ) . '.jpg'  => 'a photo',
		'form-vault-files/new/' . str_repeat( '1b', 32 ) . '.pdf' => 'a letter',
	);
	ignored_files( $is );
	$look = static function () {
		$job = new GuardNgin_Job();
		GuardNgin_Runner::load( 'hacked' );
		GuardNgin_Check_Hacked::uploads( $job );
		return array_keys( $job->data['php'] );
	};
	$night = preg_grep( '~files-uploads~', ignored_night() );
	$i     = ignored_item();
	same( 'vault files: nothing to do', array( array(), 'ok', 'Only known PHP files in uploads: 2', array(), array() ), array( $night, $i['status'], $i['title'], preg_grep( '~opened~', array_column( GuardNgin_Runner::results()['files']['items'], 'id' ) ), $look() ) );
	same( 'vault files: no name of a file of a visitor in it', 0, preg_match( '~0a0a|1b1b~', serialize( GuardNgin_Runner::results() ) ) );
	$open = array();
	GuardNgin_Rules::folders( $open );
	same( 'vault files: its rules are seen and left alone', array( array( 'form-vault-files/.htaccess' ), array() ), array( $open, GuardNgin_Rules::open_folders( $open ) ) );
	same( 'vault files: everything is as before', array_values( $is ), array_map( static function ( $name ) {
		return file_get_contents( WP_CONTENT_DIR . '/uploads/' . $name );
	}, array_keys( $is ) ) );
	foreach ( array( 'form-vault-files/fv-' . str_repeat( '0c', 16 ) . '.php', 'form-vault-files/new/x.phtml', 'form-vault-files/new/index.php' ) as $name ) {
		ignored_files( array( $name => IGNORED_EVIL ) );
		ignored_night();
		$i = ignored_item();
		same( "vault files: a program is an alarm, $name", array( 'ask', 'PHP files in uploads: 1', true, array( $name ) ), array( $i['status'], $i['title'], GuardNgin_Runner::is_sign( $i ), $look() ) );
		ignored_files( array( $name => isset( $is[ $name ] ) ? $is[ $name ] : null ) );
	}
	ignored_files( array( 'form-vault-files/new/.htaccess' => "AddType application/x-httpd-php .jpg\n" ) );
	ignored_night();
	same( 'vault files: a rule that runs images is an alarm', 'ask', ignored_item( 'files-uploads-opened' )['status'] );
	wipe( WP_CONTENT_DIR );
} );
