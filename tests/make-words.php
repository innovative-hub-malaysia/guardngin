<?php
/**
 * Make includes/words.json, the words of all points, from the word list of the brand (words.md):
 *
 *   php tests/make-words.php <words.md>
 *
 * The list is the truth, and it is not in this repository. Change a text there and run this again, never the JSON by hand.
 * tests/test-look.php makes the table once more and compares: GUARDNGIN_WORDS=<words.md> php tests/run.php look
 *
 * The list is also for people who are not in WordPress, where a point can be handed over. In the plugin nobody can do that, and the reader is
 * in WordPress already. So a few sentences of the steps are said in another way here. All of that is in the tables below, and
 * the script stops when one of them does not fit any more.
 *
 * @package GuardNgin
 */

/** Rows for what a website cannot say about itself. The plugin never makes these ids. */
const GN_NOT_HERE = array( 'down', 'title', 'blocked', 'updating', 'maintenance_on', 'maintenance_over', 'one_failed', 'not_looked', 'off', 'no_report', 'no_guard', 'late', 'events_left', 'events_stuck', 'first_report', 'not_connected', 'two_copies', 'ignored_unknown', 'clock', 'unread', 'ignored:* (gone)', 'ignored:*' );

/** Events and the endings of fixes: only a line in History, so they have no steps here. */
const GN_EVENTS = '~^(watch-|known-admin$|(hide-php|hsts|hsts-end|close-includes|end-old-logins|aios-keys|cache-keys|cache-no-php|config-rights|file-rights|https-address|force-https|known-files) \(|rights-open$|left$|left-includes$|left-https$|https$|point-kept$|others$|maillog-login \(over\)$)~';

/** From "Points that move to Needs you now": the plugin calls them "to do", on the page they need somebody now. */
const GN_NOW = array( 'forms-test-* (failed)', 'updates-hole-*', 'files-open-copies', 'security-ssl (ended)', 'security-ssl (today)', 'security-ssl (bad)', 'maillog-enquiries',
	// lane quiet
	'errors-php-now', 'errors-php-now (forms)', 'errors-php-now (saved)', 'errors-php-now (again and again)', 'forms-config-* (address)', 'pictures-space (used up)',
);

/** "Senior, at once", and still no sign of a break-in. Every other one is a sign. */
const GN_NO_SIGN = array( 'watch-security-off', 'files-open-copies' );

/** "The same as above" says nothing where nothing is above. */
const GN_MEANS = array(
	'watch-admin-new'    => 'This account was made just now. An administrator can change and delete everything. It may be a colleague of the client, or a stranger who broke in.',
	'watch-confirm'      => 'GuardNgin asks once. After that it warns only about new people.',
	'watch-file-uploads' => 'It was found just now. This folder is for pictures. A file like this can run a program, and that is how many break-ins work.',
	'updates-themes'     => 'Old designs are a way in for strangers. A new version can change how the website looks.',
	'backup-complete'    => 'If something breaks, everything since then is lost.',
);

/** Titles that the plugin really writes, where the number of the list is in another place. Id in the list => title | detail. */
const GN_TITLES = array(
	'backup-complete'             => array( 'Last complete backup: {date} | {n} days old. {more}' ),
	'forms-test-* (failed)'       => array( '{form}: the test failed ({why})' ),
	'settings-address (no https)' => array( 'Site address: {url} | Both addresses are the same, but they do not start with https.' ),
	'security-ssl (bad and not used)' => array( 'The SSL certificate is not valid | {why} After that GuardNgin changes the website to https.' ),
	'security-https-redirect (elsewhere)' => array( 'http does not lead to https | It leads to another address: {url}. {more}' ),
);

/** Ids of the plugin with a part that the list does not show. Id in the list => more ids. */
const GN_IDS = array(
	'*-not-finished'       => array( '*-not-finished-*' ),
	'hacked-not-compared'  => array( 'hacked-not-compared-uploads' ),
);

/** What a button does, behind the meaning of the point. From its first step in the list, or from the drawing. */
const GN_LINE = array(
	'security-registration' => 'The button turns it off.',
	'security-default-role' => 'The button corrects it.',
	'cache-bloat'           => 'Pages are slower for some minutes, then normal.',
	'files-uploads-rule'    => 'The button tests the website and goes back when something does not work.',
	'files-cache-rule'      => 'The button tests the website and goes back when something does not work.',
	'files-rights'          => 'The button tests the website and goes back when something does not work.',
	'security-config-mode'  => 'The button tests the website and goes back when something does not work.',
	'pictures-rule'         => 'The button tests the website and goes back when something does not work.',
	'security-php-version'  => 'The button tests the website and goes back when something does not work.',
	'security-hsts'         => 'The button tests the website and goes back when something does not work.',
	'security-includes'     => 'The button tests the website and goes back when something does not work.',
	'security-https-address' => 'The button tests the website and goes back when something does not work.',
	'security-https-redirect (rule)' => 'The button tests the website and goes back when something does not work.',
	'security-https-redirect (home)' => 'The button tests the website and goes back when something does not work.',
	'security-https-redirect (some)' => 'The button tests the website and goes back when something does not work.',
	'house-files'           => 'The button tests the website and goes back when something does not work.',
	'security-old-logins'   => 'These people must log in again.',
	'vault'                 => 'The button installs Form Vault, which keeps one.',
	'vault (failed)'        => 'The button tries it once more.',
	'vault-old'             => 'The button copies them and deletes nothing.',
	'vault-old (half)'      => 'The button goes on with it and deletes nothing.',
);

/** Words on the buttons: what happens. The other ones keep the title of their fix. */
const GN_BUTTONS = array(
	'registration-off'   => 'Turn off',
	'comments-off'       => 'Turn off',
	'resmushit-off'      => 'Turn off',
	'rocket-bloat'       => 'Clear',
	'empty-temp-files'   => 'Clean up',
	'expired-transients' => 'Clean up',
	'old-downloads'      => 'Clean up',
	'visitor-files'      => 'Fix',
	'innodb'             => 'Fix',
	'default-role'       => 'Fix',
	'webp-rule'          => 'Fix',
	'uploads-no-php'     => 'Fix',
	'vault-install'      => 'Fix',
	'vault-import'       => 'Fix',
	'vault-partly-told'  => 'Somebody looked at them',
	'hide-php'           => 'Fix',
	'hsts'               => 'Fix',
	'hsts-end'           => 'Fix',
	'close-includes'     => 'Fix',
	'https-address'      => 'Fix',
	'rocket-lists'       => 'Fix',
	'force-https'        => 'Fix',
	'known-files'        => 'Clean up',
	'end-old-logins'     => 'Fix',
	'aios-keys'          => 'Fix',
	'cache-no-php'       => 'Fix',
	'config-rights'      => 'Fix',
	'file-rights'        => 'Fix',
	// lane calm.
	'copies-close'       => 'Fix',
	'rocket-cdn-off'     => 'Fix',
	'gallery-defer'      => 'Fix',
	// lane quiet
	'privacy-page'       => 'Fix',
	'search-on'          => 'Let Google show it',
	'https-files'        => 'Fix',
	'still-start'        => 'Turn the animation off',
	'videos-later'       => 'Load videos later',
);

/** Names of the parts, as in the drawing. "hacked" and "vault" are not in it. */
const GN_AREAS = array(
	'backup'       => 'Backup',
	'php'          => 'PHP',
	'cache'        => 'Cache',
	'updates'      => 'Updates',
	'security'     => 'Security',
	'hacked'       => 'Break-in check',
	'files'        => 'Files',
	'speed'        => 'Speed',
	'pictures'     => 'Pictures',
	'settings'     => 'Settings',
	'housekeeping' => 'Cleaning up',
	'email'        => 'Email records',
	'forms'        => 'Forms',
	'content'      => 'Content',
	'errors'       => 'Errors',
	'maillog'      => 'Sent emails',
	'vault'        => 'Enquiries',
);

/** The ready message to the hosting company, by the first id of a row. {website} is its address. */
const GN_LETTERS = array(
	'files-uploads-rule' => 'Please make sure that no PHP file can run in the folder wp-content/uploads of {website}, also not with an address such as file.php/a. Please test it with a real PHP file and remove that file afterwards.',
	'files-cache-rule'   => 'Please make sure that no PHP file can run in the folders for saved pages in wp-content of {website}, such as wp-content/cache, also not with an address such as file.php/a. All other files in them must open as before. Please test it with a real PHP file and remove that file afterwards.',
	'files-rights'       => 'Other accounts on the server can change files of {website}. Please let PHP run as the owner of the files, and then take this right away: folders at most 755, files at most 644. What is stricter already must stay as it is. Please open the website after that.',
	'files-htaccess'     => 'WordPress cannot write the file wp-content/uploads/.htaccess of {website} any more. Please check two things: is the disk full, and may PHP write in this folder?',
	'files-owner'        => 'Some files of {website} belong to another user than the hosting account. Please correct the owner of all files of this website.',
	'security-ssl (ended)' => 'The SSL certificate of {website} has ended, and every visitor gets a warning. Please renew it today, and check that it renews by itself the next time.',
	'security-ssl (today)' => 'The SSL certificate of {website} ends today, and it did not renew by itself. Please renew it today, and check that it renews by itself the next time.',
	'security-ssl'       => 'The SSL certificate of {website} ends soon, and it did not renew by itself. Please renew it, and check that it renews by itself the next time.',
	'security-ssl (missing)' => 'The website {website} has no SSL certificate, so https does not open. Please install one for the name with and without www, and check that it renews by itself.',
	'security-ssl (bad and not used)' => 'Browsers refuse the SSL certificate of {website}. Please install one for the name with and without www, with its complete chain, and check that it renews by itself.',
	'security-ssl (bad)' => 'Browsers refuse the SSL certificate of {website}, and every visitor gets a warning. Please install one today for the name with and without www, with its complete chain, and check that it renews by itself.',
	'security-https-redirect (rule)' => 'Please lead every visit to {website} with http to the same page with https (301), but not the folder .well-known: the certificate needs it to renew.',
	'security-https-redirect (home)' => 'Please lead every visit to {website} with http to the same page with https (301), but not the folder .well-known: the certificate needs it to renew.',
	'security-https-redirect (some)' => 'Please lead every visit to {website} with http to the same page with https (301), but not the folder .well-known: the certificate needs it to renew.',
	'house-files-open'   => 'Everybody can read the log of PHP errors of {website}. Please refuse every address that ends with error_log.',
	'security-headers'   => "Please send these headers with every page of {website}, where they are missing:\n\nX-Frame-Options: SAMEORIGIN\nX-Content-Type-Options: nosniff\nReferrer-Policy: strict-origin-when-cross-origin",
	'security-php-version' => 'The server of {website} tells its PHP version to everybody. Please turn off expose_php in the PHP of this website.',
	'security-hsts (lost)' => 'The pages of {website} come without the header Strict-Transport-Security, although a line for it is in the file .htaccess in the public folder. Please check that the server still follows this file, and that the header arrives.',
	'security-hsts'      => "Please send this header with every page of {website}:\n\nStrict-Transport-Security: max-age=86400\n\nWhen there was no problem for some weeks, please change the number to 31536000.",
	'security-includes'  => 'Please refuse direct visits to the PHP files in the folder wp-includes of {website}, but not to wp-includes/js/tinymce/wp-tinymce.php. The editor of WordPress needs that one.',
	'security-htaccess'  => 'Please open the file .htaccess in the public folder of {website}. Everything from a line that begins with "# BEGIN GuardNgin" to the next line that begins with "# END GuardNgin" can go, with these two lines. There can be two such pairs. Please change nothing else: text directly behind an END line belongs to somebody else and needs a line of its own. Is one line of a pair missing? Then please change nothing and tell us.',
	'security-config-mode' => 'Please set the rights of the file wp-config.php of {website} to 640 or stricter, with the group that PHP runs in. The password of the database is in this file. Please open the website after that.',
	'security-debug'     => 'Please set WP_DEBUG to false in wp-config.php of {website}.',
	'security-file-mods' => 'Please remove the line with DISALLOW_FILE_MODS from wp-config.php of {website}. It stops all updates.',
	'security-home-page' => 'The website {website} cannot open its own home page. When the server asks for this address itself, it does not get the page. Please check that the server may open its own domain, and that no firewall stops it.',
	'content-slow'       => 'Some pages of {website} open very slowly, or give no answer within 12 seconds. Please look at the load of the server and at the slow requests in its log, and tell us what you find.',
	'speed-compressed'   => 'Please turn on compression (gzip or Brotli) for {website}. The pages arrive without it.',
	'speed-answer'       => 'The home page of {website} needs more than 2 seconds before it begins to answer. Please look at the load of the server and at the slow requests in its log, and tell us what you find.',
	'pictures-new'       => 'The PHP of {website} cannot make WebP pictures. Please turn on the PHP module imagick, or gd with WebP.',
	'pictures-space (folder)' => 'PHP may not write in the folder wp-content/uploads of {website}. Please correct the rights of this folder and of all folders in it.',
	'pictures-space (used up)' => 'The space of the hosting account of {website} is almost used up. Please give it more space today, and tell us what fills it.',
	'pictures-space'     => 'The space of the hosting account of {website} is nearly full. Please tell us what fills it, and what we can do to have more.',
	'vault (closed)'     => 'PHP cannot read the folder wp-content/plugins of {website}, or a file in it. Please correct the owner and the rights there, so that PHP can read every folder and every file. Please also check that the function file_get_contents is not switched off.',
	'email-way (refused)' => 'The server refuses the emails that WordPress sends from {website}. Please look in the mail log for the reason, and allow them.',
	'pictures-rule'      => 'The server of {website} should send WebP copies of the pictures to browsers that can show them. Please tell us: do you follow rules in wp-content/uploads/.htaccess, and does a cache or CDN in front keep two versions of one address (Vary: Accept)?',
	'pictures-late'      => 'The timer of WordPress does not run on {website}. Please make a cron job that opens wp-cron.php of this website every 15 minutes, and check that WordPress may delete files in wp-content/upgrade-temp-backup.',
	'php-values'         => "Please raise these PHP values for {website}, where they are lower. They must count for the PHP version that the website uses:\n\nmemory_limit = 256M\npost_max_size = 128M\nupload_max_filesize = 128M\nmax_execution_time = 300\nmax_input_time = 300\nmax_input_vars = 5000",
	'php-modules'        => 'Please turn on these PHP modules for {website}, where they are missing: imagick, opcache, igbinary, sodium.',
	'php-display-errors' => 'Please set display_errors to Off in the PHP of {website}. Visitors can see error messages.',
	'php-log-errors'     => 'Please set log_errors to On in the PHP of {website}, and tell us where we find the log.',
	'php-xdebug'         => 'Please turn off the PHP module xdebug for {website}. It is a tool for developers and makes the website slow.',
	'*-not-finished'     => 'PHP stopped during a check on {website}, probably because of the memory limit. Please raise memory_limit to 256M, and send us the last lines of the PHP error log.',
);

/** How a sentence of the list is said in the plugin, in this order. {who} is filled in by GuardNgin_Words. */
const GN_SAY = array(
	'~^Still here [^?]+\? Press ~'                            => 'Press ',
	'~^Open GuardNgin(?: in WordPress)? and press ~'          => 'Press ',
	'~^Open GuardNgin(?: in WordPress)? and look at the list~' => 'Open **Details** below and look at the list',
	'~^Open GuardNgin in WordPress and read ~'                => 'Open **Details** below and read ',
	'~^Open GuardNgin in WordPress and look at each name~'    => 'Look at each name below',
	'~^Open the list in GuardNgin~'                           => 'Open **Details** below and look at the list',
	'~from the list in GuardNgin~'                            => 'from the list under **Details**',
	'~\*\*Check now\*\*~'                                     => '**Check again**',
	'~(\*\*Check again\*\*) in GuardNgin~'                    => '$1',
	'~Press \*\*Copy message\*\* and send it to~'             => 'Send this message to',
	'~press \*\*Copy message\*\* and send it to~'             => 'send this message to',
	'~Press \*\*Hand it over\*\* and write how many ~'        => 'Tell {who} how many ',
	'~Press \*\*Hand it over\*\*~'                            => 'Ask {who}',
	'~press \*\*Hand it over\*\*~'                            => 'ask {who}',
	'~\*\*It is all right\*\*~'                               => '**Ignore**',
	'~Open WordPress > ~'                                     => 'Open ',
	'~\*\*Form Vault\*\* in WordPress~'                       => '**Form Vault**',
);

/**
 * The rows of the list: ids, present titles, new text, meaning, steps, who.
 *
 * @param string $text words.md.
 * @return array
 */
function gn_rows( $text ) {
	$rows = array();
	$in   = false;
	foreach ( explode( "\n", $text ) as $line ) {
		if ( '| Id | Present title | New text | What it means | What to do | Who |' === $line ) {
			$in = true;
		} elseif ( '|' !== substr( $line, 0, 1 ) ) {
			$in = false;
		} elseif ( $in && 0 !== strpos( $line, '|---' ) ) {
			$cells = array_map( 'trim', explode( '|', trim( $line, '|' ) ) );
			if ( 6 !== count( $cells ) ) {
				throw new RuntimeException( 'Not six cells: ' . substr( $line, 0, 80 ) );
			}
			$rows[] = $cells;
		}
	}
	return $rows;
}

/**
 * How a text with a number is said when the number is 1: the table "One of them" of the list.
 *
 * @param string $text words.md.
 * @return array Text => text for one, empty = the text is right for one as well.
 */
function gn_ones( $text ) {
	$out = array();
	$in  = false;
	foreach ( explode( "\n", $text ) as $line ) {
		if ( '| With a number | One of them |' === $line ) {
			$in = true;
		} elseif ( '|' !== substr( $line, 0, 1 ) ) {
			$in = false;
		} elseif ( $in && 0 !== strpos( $line, '|---' ) ) {
			list( $more, $one ) = array_map( 'trim', explode( '|', trim( $line, '|' ) ) );
			$out[ $more ]       = '(the same)' === $one ? '' : $one;
		}
	}
	return $out;
}

/**
 * The steps for everybody, without those of the senior: these are in the details that the plugin writes itself.
 *
 * @param string $text Cell of the list.
 * @param string $id   First id of the row.
 * @param bool   $once The senior, at once: nobody else does anything here.
 * @return array text, and what is under it: letter (the message), check, all, formtest, ignore, know (the names, each with its
 *               button), or fix (the button of the point). free =
 *               only when the point has no button.
 */
function gn_steps( $text, $id, $once ) {
	$out = array();
	foreach ( explode( '<br>', $text ) as $n => $step ) {
		if ( 0 !== strpos( $step, ( $n + 1 ) . '. ' ) ) {
			throw new RuntimeException( "Not step $n: $step" );
		}
		$step = ltrim( strstr( $step, ' ' ) );
		if ( 0 === strpos( $step, 'Senior: ' ) ) {
			break;
		}
		$fix  = preg_match( '~^(?:Still here [^?]+\? )?Press \*\*(Fix|Turn off|Clear|Clean up)\*\* in GuardNgin~', $step ) || preg_match( '~press \*\*Turn off\*\* in GuardNgin~', $step );
		$all  = 0 === strpos( $id, 'not_' ) && false !== strpos( $step, '**Check now**' );
		$step = $all ? 'Press **Check now**.' : str_replace( ' in GuardNgin.', '.', preg_replace( array_keys( GN_SAY ), array_values( GN_SAY ), $step ) );
		$one  = array( 'text' => ucfirst( $step ) );
		if ( $fix ) {
			$one['do'] = 'fix';
		} elseif ( $all ) {
			$one['do'] = 'all';
		} elseif ( false !== stripos( $step, 'send this message to' ) ) {
			$one['do'] = 'letter';
		} elseif ( false !== strpos( $step, '**Check again**' ) ) {
			$one['do'] = 'check';
		} elseif ( false !== strpos( $step, '**Send test**' ) && 0 === strpos( $id, 'forms-' ) ) {
			$one['do'] = 'formtest';
		} elseif ( false !== strpos( $step, '**Ignore**' ) ) {
			$one['do'] = 'ignore';
		} elseif ( false !== strpos( $step, 'at each name below' ) ) {
			$one['do'] = 'know';
		}
		if ( 0 === strpos( $one['text'], 'No button? ' ) ) {
			$one['text'] = substr( $one['text'], 11 );
			$one['free'] = true;
		}
		$out[] = $one;
	}
	if ( $once ) {
		$last = end( $out );
		if ( 'Ask {who}.' !== $last['text'] ) {
			throw new RuntimeException( "The last step of $id is not to hand it over." );
		}
		$out[ count( $out ) - 1 ]['text'] = 'Ask {who} now.';
	}
	return $out;
}

/**
 * The table.
 *
 * @param string $text words.md.
 * @return array rows, buttons, areas.
 */
function gn_make( $text ) {
	$rows = array();
	$seen = array();
	$ones = gn_ones( $text );
	$used = array();
	foreach ( gn_rows( $text ) as list( $ids, $titles, $new, $means, $todo, $who ) ) {
		$ids = explode( ', ', trim( $ids, '`' ) );
		$new = trim( $new, '*' );
		if ( false !== strpos( $new, '{n}' ) ) {
			if ( ! isset( $ones[ $new ] ) ) {
				throw new RuntimeException( 'No form for one: ' . $new );
			}
			$used[] = $new;
		}
		if ( in_array( $ids[0], GN_NOT_HERE, true ) ) {
			$seen = array_merge( $seen, $ids );
			continue;
		}
		$once = '**Senior, at once**' === $who;
		$row  = array(
			'ids'    => $ids,
			'titles' => explode( '; ', $titles ),
			'text'   => $new,
			'means'  => isset( GN_MEANS[ $ids[0] ] ) ? GN_MEANS[ $ids[0] ] : $means,
		);
		if ( ! empty( $ones[ $new ] ) ) {
			$row['one'] = $ones[ $new ];
		}
		$steps = preg_match( GN_EVENTS, $ids[0] ) ? array() : gn_steps( $todo, $ids[0], $once );
		if ( $steps ) {
			$row['steps'] = $steps;
		}
		$row += array_filter(
			array(
				'sign'   => $once && ! in_array( $ids[0], GN_NO_SIGN, true ),
				'now'    => in_array( $ids[0], GN_NOW, true ),
				'letter' => isset( GN_LETTERS[ $ids[0] ] ) ? GN_LETTERS[ $ids[0] ] : '',
				'line'   => isset( GN_LINE[ $ids[0] ] ) ? GN_LINE[ $ids[0] ] : '',
			)
		);
		foreach ( $ids as $id ) {
			$row['ids']    = array_merge( $row['ids'], isset( GN_IDS[ $id ] ) ? GN_IDS[ $id ] : array() );
			$row['titles'] = array_merge( $row['titles'], isset( GN_TITLES[ $id ] ) ? GN_TITLES[ $id ] : array() );
		}
		$all = gn_text( $row );
		if ( preg_match( '~\bsame (?:as above|steps)|the point with the same name|Hand it over|Copy message|Open GuardNgin|\*\* in GuardNgin~i', $all ) ) {
			throw new RuntimeException( $ids[0] . ' speaks about another row, or about a button that the plugin does not have: ' . $all );
		}
		$with = in_array( 'letter', array_column( $steps, 'do' ), true );
		if ( $with && empty( $row['letter'] ) ) {
			throw new RuntimeException( 'No message for ' . $ids[0] );
		}
		$seen   = array_merge( $seen, $ids );
		$rows[] = $row;
	}
	$tables = array( GN_NOW, GN_NO_SIGN, array_keys( GN_MEANS ), array_keys( GN_TITLES ), array_keys( GN_IDS ), array_keys( GN_LINE ), array_keys( GN_LETTERS ) );
	$gone   = array_merge( array_diff( array_unique( array_merge( ...$tables ) ), $seen ), array_diff( array_keys( $ones ), $used ) );
	if ( $gone || count( $seen ) !== count( array_unique( $seen ) ) ) {
		throw new RuntimeException( 'Not in the list any more, or twice: ' . implode( ', ', $gone ) );
	}
	return array( 'rows' => $rows, 'buttons' => GN_BUTTONS, 'areas' => GN_AREAS );
}

/**
 * Everything that a person reads of a row.
 *
 * @param array $row Row.
 * @return string
 */
function gn_text( $row ) {
	return implode( ' ', array_merge( array( $row['text'], $row['means'] ), array_column( isset( $row['steps'] ) ? $row['steps'] : array(), 'text' ) ) );
}

/**
 * The table as text, one row on each line, so that a change is easy to see.
 *
 * @param array $table Table.
 * @return string
 */
function gn_json( $table ) {
	$line = static function ( $x ) {
		return json_encode( $x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	};
	return "{\n\"made\": \"By tests/make-words.php from the word list of GuardNgin. Never change it by hand.\",\n\"rows\": [\n" . implode( ",\n", array_map( $line, $table['rows'] ) ) . "\n],\n\"buttons\": " . $line( $table['buttons'] ) . ",\n\"areas\": " . $line( $table['areas'] ) . "\n}\n";
}

if ( isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	if ( empty( $argv[1] ) || ! is_file( $argv[1] ) ) {
		fwrite( STDERR, "php tests/make-words.php <words.md>\n" );
		exit( 1 );
	}
	$table = gn_make( file_get_contents( $argv[1] ) );
	file_put_contents( dirname( __DIR__ ) . '/includes/words.json', gn_json( $table ) );
	echo count( $table['rows'] ) . " rows\n";
}
