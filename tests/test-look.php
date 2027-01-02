<?php
/**
 * Tests of the look: the words of the points, the dashboard, history, the frame for more pages, the badge on the login page.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/make-words.php';
require_once __DIR__ . '/private-words.php';

// --- Words ---------------------------------------------------------------------------------------------------------------

group( 'words: the same as in the list', static function () {
	$file = (string) getenv( 'GUARDNGIN_WORDS' );
	if ( ! is_file( $file ) ) {
		echo "SKIPPED words: GUARDNGIN_WORDS does not name a words.md, so includes/words.json was not compared with it\n";
		return;
	}
	// Every text, every id and every step. After a change in the list: php tests/make-words.php <words.md>.
	same( 'words: words.json is made from this words.md', gn_json( gn_make( file_get_contents( $file ) ) ), file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ) );
} );

/**
 * Every id that can be a point with something to do, from the code.
 *
 * @return array
 */
function gn_ids() {
	// Built from a variable.
	$out = array( 'updates-itself', 'files-not-finished', 'files-not-finished-2', 'forms-test-9', 'pictures-failed' );
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ) ) as $f ) {
		preg_match_all( "~\bitem\( ?'([a-z0-9-]+)'((?: \. [^,]+)?), (.*)~", file_get_contents( $f ), $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$status = explode( ',', $m[3] )[0];
			if ( preg_match( "~'(ask|fix)'|^\\$~", $status ) ) {
				$out[] = $m[1] . ( '-' !== substr( $m[1], -1 ) ? '' : ( 'backup-schedule-' === $m[1] ? 'files' : '9' ) );
				// 'hacked-not-compared' . ( ... ? '-uploads' : '' )
				if ( preg_match( "~\? '(-[a-z]+)'~", $m[2], $more ) ) {
					$out[] = $m[1] . $more[1];
				}
			}
		}
	}
	return array_values( array_unique( $out ) );
}

group( 'words: every point', static function () {
	$ids = gn_ids();
	same( 'words: the ids were found', true, count( $ids ) > 110 && in_array( 'security-registration', $ids, true ) && in_array( 'hacked-not-compared-uploads', $ids, true ) );
	$none = array();
	foreach ( $ids as $id ) {
		// Four rows of the form test are each for one title.
		if ( ! GuardNgin_Words::look( $id, 'forms-test-9' === $id ? 'Form "Contact": the test failed (mail_failed)' : 'x' )['known'] ) {
			$none[] = $id;
		}
	}
	sort( $none );
	// "Nobody could look" is said for its own titles only, see GuardNgin_Words::look().
	$dark = array_merge( ...array_column( array_filter( json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'], static function ( $row ) {
		return ! empty( $row['dark'] );
	} ), 'titles' ) );
	$none = array_filter( $none, static function ( $id ) use ( $dark ) {
		return ! array_filter( $dark, static function ( $title ) use ( $id ) {
			return GuardNgin_Words::look( $id, preg_replace( '~\{\w+\}~', '3', explode( ' | ', $title )[0] ) )['dark'];
		} );
	} );
	// lane 157: these two come with the normal updates of 1.7.0, and their words too.
	$none = array_diff( $none, array( 'updates-paid', 'updates-others' ) );
	// A new one is shown with its own title until the list has words for it.
	same( 'words: without words', array(), array_values( $none ) );
	// Work that goes on at night is not "nobody could look".
	$say = GuardNgin_Words::look( 'pictures-webp', '13 of 129 pictures in the media library have a WebP copy' );
	same( 'words: a number is no gap', array( false, '13 of 129 images in the media library have a WebP copy', true ), array( $say['dark'], $say['text'], GuardNgin_Words::look( 'pictures-webp', 'The pictures could not be counted' )['dark'] ) );
	$none = array();
	foreach ( array_merge( array_keys( GuardNgin_Watch::EVENTS ), array( 'known-admin' ) ) as $id ) {
		if ( ! GuardNgin_Words::look( $id, 'x' )['known'] ) {
			$none[] = $id;
		}
	}
	same( 'words: events without words', array(), $none );
	// Lines that a button writes into History.
	preg_match_all( "~GuardNgin_Events::add\( 'guard', '(watch-[\w-]+)'~", implode( '', array_map( 'file_get_contents', array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ) ) ) ), $m );
	same( 'words: buttons without words', array( true, array() ), array( in_array( 'watch-repaired', $m[1], true ), array_values( array_filter( array_unique( $m[1] ), static function ( $id ) {
		return ! GuardNgin_Words::look( $id, 'x' )['known'];
	} ) ) ) );
	$say = GuardNgin_Words::look( 'watch-repaired', 'A sign of a break-in was marked as repaired' );
	same( 'words: "It is repaired"', array( 'A sign of a break-in was marked as repaired', true ), array( $say['text'], $say['sign'] ) );
} );

group( 'words: title and number', static function () {
	$say = static function ( $id, $title, $detail = '' ) {
		return GuardNgin_Words::look( $id, $title, $detail )['text'];
	};
	foreach ( array(
		array( 'security-admins', 'Unknown administrators: 1', '', 'Somebody who is not in your list can manage this website' ),
		array( 'security-admins', 'Administrators: 2, not confirmed yet', '', 'Say which administrators you know' ),
		array( 'security-admins', 'Confirm every administrator again: 2', '', 'Say again who may manage this website' ),
		array( 'files-uploads-php', 'PHP files in uploads: 2', '', '2 files that do not belong in the image folder' ),
		array( 'files-uploads-php', 'PHP files in uploads: 1', '', '1 file that does not belong in the image folder' ),
		array( 'content-links', 'Broken pages or links: 11', '', '11 links lead nowhere' ),
		array( 'backup-complete', 'Last complete backup: 2026-11-20 10:00', '41 days old. Make a new one.', 'The last backup is 41 days old' ),
		array( 'backup-complete', 'No complete backup', 'No set has all parts.', 'There is no backup of this website' ),
		array( 'cache-bloat', 'The cache keeps files nobody uses: 412 MB', '', '412 MB of old copies can go' ),
		// Not a number of MB: the title says it better.
		array( 'cache-bloat', 'The cache keeps files nobody uses: 1.2 GB', '', 'The cache keeps files nobody uses: 1.2 GB' ),
		array( 'updates-hole-plugin-some-gallery-2-1', 'Known security hole: Some Gallery 2.0', '', 'Some Gallery has a known hole' ),
		array( 'updates-closed-old-slider', 'Closed on wordpress.org: Old Slider', '', 'Old Slider was closed on wordpress.org' ),
		array( 'forms-test-9', 'Form "Contact": the test failed (mail_failed)', '', 'A contact form does not send its messages' ),
		array( 'forms-test-9', 'Form "Contact": says "sent", but WordPress sent no email', '', 'A contact form does not send its messages' ),
		array( 'forms-test-9', 'Form "Contact": the test did not finish', '', 'A contact form was not tested to the end' ),
		array( 'forms-test-9', 'Form "Contact": the test waits for a click', '', 'A contact form waits for its test' ),
		array( 'files-not-finished-2', 'A part of this check did not finish', '', 'One check did not finish' ),
		array( 'hacked-not-compared-uploads', 'Could not be compared with the last check: 1', '', 'A part of the website could not be checked' ),
		array( 'hacked-google', 'It could not be checked whether Google gets the same page', '', 'GuardNgin cannot see what Google sees' ),
		array( 'content-shown', 'Visitors see a missing file: 3', '', 'Visitors see a missing file: 3' ),
		array( 'security-admins', 'Administrators could not be read', '', 'GuardNgin cannot see who can manage this website' ),
		// The same id with three meanings.
		array( 'house-visitor-files', 'Files sent by visitors, not closed yet: 3', '', 'A folder with files from visitors is not closed yet' ),
		array( 'house-visitor-files', 'Files sent by visitors: 3', '', 'Files from visitors may be open to strangers' ),
		array( 'house-visitor-files', 'Files sent by visitors: 3, closed', '', 'Files from visitors are closed' ),
		array( 'house-myisam', 'Tables of the old type MyISAM: 2', '', 'A part of the database is of an old kind' ),
		array( 'house-myisam', 'Tables that stay MyISAM: 2', '', 'A part of the database stays of an old kind' ),
		array( 'house-downloads', 'Old downloads in the home folder: 1', '', '1 old download can go' ),
		array( 'speed-answer', 'The home page answers in 2.4 seconds', '', 'The home page starts slowly: 2.4 seconds' ),
		array( 'php-prepend-missing', 'PHP must load a file that GuardNgin may not look for', '', 'The server loads a file that GuardNgin cannot see' ),
		// A check from tomorrow, a form with an odd name.
		array( 'house-tomorrow', 'New things: 4', '', 'New things: 4' ),
		array( 'forms-test-9', 'Form "{n} (.*) | x": the test did not finish', '', 'A contact form was not tested to the end' ),
	) as $x ) {
		same( "words: $x[1]", $x[3], $say( $x[0], $x[1], $x[2] ) );
	}
	$new = GuardNgin_Words::look( 'house-tomorrow', 'New things: 4' );
	same( 'words: unknown = the title and one step', array( false, 'Open it to read more.', 'Press **Need help?** and tell us.', false ), array( $new['known'], $new['means'], $new['steps'][0]['text'], $new['sign'] ) );
	foreach ( array(
		'uploads/a.b (3), x. Personal data. Never.'     => 'uploads/a.b (3), x.',
		'Version 7.2.1 is out, e.g. for you! 2 more.'   => 'Version 7.2.1 is out, e.g. for you!',
		'No end'                                        => 'No end',
		"Two lines.\nNext."                             => 'Two lines.',
		str_repeat( 'wp-content/x/', 30 ) . 'a. Short.' => 'Open it to read more.',
	) as $detail => $first ) {
		same( 'words: first sentence of ' . substr( $detail, 0, 20 ), $first, GuardNgin_Words::look( 'house-tomorrow', 'x', $detail )['means'] );
	}
	same( 'words: older words of the checks', 'A plugin was switched off, from outside WordPress', GuardNgin_Words::plain( 'A plugin was switched off, not through WordPress' ) );
} );

group( 'words: a number of one', static function () {
	$list = "| Id | Present title | New text | What it means | What to do | Who |\n| `x-a` | Things: {n} | **{n} things wait** | Why. | 1. Look. | Intern |\n\n| With a number | One of them |\n|---|---|\n";
	same( 'one: from the table of the list', array( '{n} things wait' => '1 thing waits', '{n} MB can go' => '' ), gn_ones( $list . "| {n} things wait | 1 thing waits |\n| {n} MB can go | (the same) |\n" ) );
	$why = static function ( $text ) {
		try {
			gn_make( $text );
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	};
	same( 'one: a text with a number and without a form stops it', 'No form for one: {n} things wait', $why( $list ) );
	$text = (string) getenv( 'GUARDNGIN_WORDS' );
	if ( is_file( $text ) ) {
		$text = file_get_contents( $text );
		same( 'one: every text of the list has its form', '', $why( $text ) );
		same( 'one: a form that no text needs stops it too', 1, preg_match( '~^Not in the list any more, or twice: \{n\} things wait$~', $why( str_replace( "| With a number | One of them |\n|---|---|\n", "| With a number | One of them |\n|---|---|\n| {n} things wait | 1 thing waits |\n", $text ) ) ) );
	}
} );

group( 'words: two meanings of one id', static function () {
	foreach ( array(
		'http does not lead to https'               => 'The address without the lock does not lead to the safe one',
		'http leads to https only on the home page' => 'Only the home page leads to the safe address',
		'http does not lead to https everywhere'    => 'Not every address without the lock leads to the safe one',
	) as $title => $text ) {
		$say = GuardNgin_Words::look( 'security-https-redirect', $title, 'Visitors can still open the unsafe address of the rest.' );
		same( "words: $title", array( $text, array( 'fix', '' ), 'Press **Need help?** and tell us.' ), array( $say['text'], array_map( static function ( $step ) {
			return isset( $step['do'] ) ? $step['do'] : '';
		}, $say['steps'] ), end( $say['steps'] )['text'] ) );
	}
	$sign = array();
	foreach ( array(
		array( 'content-404', 'Addresses that visitors do not find: 1', 'Visitors ask again and again for 1 address that is not here', 'In the last 30 days browsers asked for each of them at least 10 times, on 3 days or more. Robots, programs, guessed names and tests by GuardNgin do not count.' ),
		array( 'content-404', 'Addresses that visitors do not find: 7', 'Visitors ask again and again for 7 addresses that are not here', 'In the last 30 days browsers asked for each of them at least 10 times, on 3 days or more. Robots, programs, guessed names and tests by GuardNgin do not count.' ),
		array( 'forms-page-9', 'Form "Contact": the page answers 404', 'The page with a contact form does not open', 'Visitors cannot send an enquiry there.' ),
		array( 'forms-page-9', 'Form "Contact": the form is not on the page', 'A contact form is not on its page', 'Visitors cannot send an enquiry there.' ),
		array( 'hacked-google', 'The security plugin blocks this check, so it is not known whether Google gets the same page', 'GuardNgin cannot see what Google sees', 'The security plugin blocks everybody who says to be Google, also this check. Look in Google Search Console.' ),
		array( 'hacked-google', 'It could not be checked whether Google gets the same page', 'GuardNgin cannot see what Google sees', 'Usually a firewall stops this check.' ),
		array( 'hacked-google', 'The website broke off, so it is not known whether Google gets the same page', 'GuardNgin cannot see what Google sees', 'The website itself gave an error when GuardNgin looked.' ),
		array( 'hacked-google', 'The page that Google or its visitors get is not the normal one', 'Google sees another page than you', '' ),
		array( 'security-dropins', 'Loader files to check: object-cache.php (Redis, but that plugin is gone)', 'GuardNgin cannot match a file that runs on every page', 'Usually an old file of a cache plugin.' ),
		array( 'security-dropins', 'Loader files to check: advanced-cache.php (WP Super Cache, but GuardNgin cannot match it)', 'GuardNgin cannot match a file that runs on every page', 'Usually an old file of a cache plugin.' ),
		array( 'security-dropins', 'Loader files to check: db.php (unknown)', 'Files that load by themselves need a look', 'Usually left by a plugin that is gone.' ),
		array( 'security-dropins', 'Loader files to check: db.php (unknown), object-cache.php (Redis, but that plugin is gone)', 'Files that load by themselves need a look', '' ),
		array( 'security-dropins', 'Loader files to check: advanced-cache.php (LiteSpeed, but that plugin is gone), db.php (unknown)', 'Files that load by themselves need a look', '' ),
		array( 'settings-admin-email', 'The administration email has the same domain as the address for the form tests', 'The main email address of the website is not yours', '' ),
		array( 'settings-admin-email', 'The administration email has the domain of this website, and the address for the form tests too', 'Nobody has checked who gets the messages of WordPress', '' ),
		array( 'watch-site-email', 'The administration email was changed', 'The messages of WordPress go to another address now', '' ),
		array( 'settings-admin-email-waiting', 'A new administration email waits for confirmation', 'A new main email address waits for a click', 'The old address stays until somebody presses the link in the email.' ),
		array( 'speed-used-css', 'WP Rocket gets no reduced CSS for this website', 'The pages could not be made lighter', 'WP Rocket gets no reduced CSS.' ),
		array( 'speed-used-css', '3 pages do not get their reduced CSS', 'Some pages could not be made lighter', 'Please look whether they show without an error.' ),
		array( 'updates-closed-x-security', 'Closed for a security reason: Old Slider', 'Old Slider was closed for a security reason', 'It gets no updates. Replace it.' ),
		array( 'updates-closed-x', 'Closed on wordpress.org: Old Slider', 'Old Slider was closed on wordpress.org', 'It gets no updates now.' ),
		array( 'updates-inactive', 'Plugins that are switched off: 1', '1 plugin is switched off and stays', 'GuardNgin deletes a plugin that is off as soon as there is a fresh backup. The details say why these stay.' ),
		array( 'updates-inactive', 'Plugins that are off and kept for Undo: 1', '1 plugin is off, and it stays for Undo', 'GuardNgin has switched it off. Until the day in GuardNgin it can bring it back.' ),
		array( 'updates-inactive', 'Plugins that are off and kept for Undo: 2', '2 plugins are off, and they stay for Undo', '' ),
		array( 'updates-not-needed', 'Plugins that are better removed: 2', '2 plugins can be removed', 'The website works without them.' ),
		array( 'security-config-copy', 'Is the copy of wp-config.php protected? It could not be checked', 'GuardNgin does not know if a copy of the password file is safe', '' ),
		array( 'security-config-copy', 'A copy of wp-config.php is not protected well enough', 'A copy of the password file is not safe', '' ),
		array( 'files-uploads-rule', 'The rule that stops PHP in uploads also refuses the pictures in some folders', 'Some images do not show', '' ),
		array( 'files-uploads-rule', 'PHP can run in uploads', 'The image folder could run programs', '' ),
		array( 'php-prepend-missing', 'PHP must load a file that does not exist', 'The server looks for a file that is gone', '' ),
		array( 'pictures-space', 'Copies of pictures wait: PHP may not write in the uploads folder', 'The website cannot save new images', '' ),
		array( 'pictures-space', 'The space of this website is nearly full, so copies of pictures wait', 'The space of this website is nearly full', '' ),
		array( 'email-way', 'The website cannot send email. The test of 1 Dec 2026 was refused', 'This website cannot send emails', '' ),
		array( 'email-way', 'The test email of 1 Dec 2026 did not arrive', 'Emails from this website get lost', '' ),
		array( 'email-way', 'The test email of 1 Dec 2026 landed in Spam', 'Emails from this website land in Spam', '' ),
		array( 'email-way', 'The email of this domain is at Google, and this server may not send for it', 'This server may not send emails for the domain', '' ),
		array( 'email-way', 'An SMTP plugin was added: WP Mail SMTP', 'Somebody added a plugin that sends the emails', '' ),
		array( 'email-way', 'The website sends its email with WP Mail SMTP', 'The last test email of this website failed', '' ),
		array( 'email-way', 'The website sends its email itself. Not tested yet', 'The emails of this website were not tested yet', '' ),
		array( 'vault', 'Nobody keeps a copy of the enquiries', 'Nobody keeps a copy of the enquiries', '' ),
		array( 'vault', 'Form Vault does not work: it cannot save enquiries', 'Nobody keeps a copy of the enquiries now', '' ),
		array( 'vault', 'Form Vault does not save the forms of Divi and Contact Form 7', 'Some enquiries are not kept', '' ),
		array( 'vault-old', 'Old enquiries that could not be moved into Form Vault: 1', '1 old enquiry could not be moved', '' ),
		array( 'vault-old', 'Old enquiries that are not in Form Vault yet: 40', '40 old enquiries are still in the old plugin', '' ),
	) as $x ) {
		$say = GuardNgin_Words::look( $x[0], $x[1] );
		same( "meaning: $x[1]", array( $x[2], $x[3] ), array( $say['text'], '' === $x[3] ? '' : $say['means'] ) );
		$sign += $say['sign'] ? array( $x[1] => true ) : array();
	}
	same(
		'meaning: only these are a sign of a break-in',
		array(
			'The page that Google or its visitors get is not the normal one',
			'Loader files to check: db.php (unknown)',
			'Loader files to check: db.php (unknown), object-cache.php (Redis, but that plugin is gone)',
			'Loader files to check: advanced-cache.php (LiteSpeed, but that plugin is gone), db.php (unknown)',
		),
		array_keys( $sign )
	);
	// What the security plugin closes is nothing to do, and the page says it openly.
	$html = gn_board( GuardNgin_Runner::load( 'hacked' )::judge_google( array(), array(), true, 3 ) );
	same( 'meaning: Google, closed by the security plugin', array( 1, 1 ), array( substr_count( $html, '>All caught up!</h1>' ), substr_count( $html, ' GuardNgin cannot see what Google sees.</p>' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );

	// Whose address is it? Only a domain that is not the one of the website itself says so.
	$keep = $GLOBALS['options'];
	$mail = new ReflectionMethod( GuardNgin_Runner::load( 'settings' ), 'admin_email' );
	PHP_VERSION_ID < 80100 && $mail->setAccessible( true );
	$home = preg_replace( '~^www\.~', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	foreach ( array(
		array( 'admin@agency.test', 'forms@agency.test', 'ask', 'The main email address of the website is not yours' ),
		array( "admin@$home", "forms@$home", 'ask', 'Nobody has checked who gets the messages of WordPress' ),
		array( "admin@$home", 'forms@agency.test', 'ok', '' ),
		array( 'owner@gmail.com', 'forms@gmail.com', 'info', '' ),
		array( 'owner@other.test', 'forms@agency.test', 'info', '' ),
	) as $x ) {
		update_option( 'admin_email', $x[0] );
		GuardNgin_Settings::save( array( 'test_email' => $x[1] ) );
		$i = $mail->invoke( null );
		same( "address: $x[0], tests go to $x[1]", array( $x[2], $x[3] ), array( $i['status'], $x[3] ? GuardNgin_Words::look( $i['id'], $i['title'] )['text'] : '' ) );
	}
	$GLOBALS['options'] = $keep;
} );

group( 'words: points of 1.3.3, 1.3.4 and 1.3.6', static function () {
	foreach ( array(
		array( 'security-php-version', 'The website shows its PHP version', 'The website tells everybody its server version', array( 'fix', '' ) ),
		array( 'security-hsts', 'HSTS is not on', 'Browsers may still try the address without the lock', array( 'fix', '' ) ),
		array( 'security-hsts', 'HSTS could not be switched on', 'Browsers may still try the address without the lock', array( 'fix', '' ) ),
		array( 'security-hsts', 'HSTS is not sent any more', 'Browsers are not told any more to use only the safe address', array( '' ) ),
		array( 'security-hsts', 'HSTS comes from two places', 'Two places tell browsers to use only the safe address', array( 'fix' ) ),
		array( 'security-hsts', 'HSTS is switched off', 'An old line about the safe address can go', array( 'fix' ) ),
		array( 'security-hsts', 'HSTS is on, for 30 days', 'Browsers can remember the safe address for longer', array( 'fix' ) ),
		array( 'security-includes', 'PHP files of WordPress can be opened directly', 'Strangers can open inner files of WordPress', array( 'fix', '' ) ),
		array( 'security-old-logins', 'Logins of administrators that are older than 7 days: 3', '3 old logins of administrators are still open', array( 'fix' ) ),
		array( 'security-old-logins', 'Logins of administrators that are older than 7 days: 1', '1 old login of an administrator is still open', array( 'fix' ) ),
		array( 'security-htaccess', 'The file .htaccess could not be put back after a test', 'Some lines in an important file are not in order', array( '', '' ) ),
		array( 'security-htaccess', 'The part of GuardNgin in the file .htaccess is damaged', 'Some lines in an important file are not in order', array( '', '' ) ),
		// The same point of an older version has no button.
		array( 'security-aios-keys', 'All-In-One Security changes the login keys, and that does not go together with a page cache', 'Forms can stop working from time to time', array( '', '', 'fix', '' ) ),
		array( 'security-aios-keys', 'All-In-One Security makes new login keys every week, together with a page cache', 'Forms can stop working once a week', array() ),
		array( 'content-sitemap', 'The sitemap does not open', 'The page list for Google does not open', array() ),
		array( 'content-sitemap', 'Addresses in the sitemap that do not open: 4', '4 addresses in the page list for Google do not open', array() ),
		array( 'content-sitemap', 'Addresses in the sitemap that do not open: 1', '1 address in the page list for Google does not open', array() ),
		array( 'content-sitemap', 'robots.txt names the sitemap with another address', 'Google gets an old address of the page list', array() ),
		array( 'content-no-picture', 'Picture files that are no pictures: 7', '7 files in the media library are no real images', array( '', '', '', '' ) ),
		array( 'content-no-picture', 'Picture files that are no pictures: 1', '1 file in the media library is no real image', array( '', '', '', '' ) ),
		array( 'files-cache-rule', 'PHP files can open in the cache folders', 'The folder for saved pages could run programs', array( 'fix', '' ) ),
		array( 'files-rights', 'Others on the server may change files of this website', 'Others on the server can change files of this website', array( 'fix', '' ) ),
		array( 'security-config-mode', 'wp-config.php rights: 644', 'The file with the password is open too wide', array( 'fix', '' ) ),
		array( 'security-config-copy', 'A copy of wp-config.php is not protected well enough', 'A copy of the password file is not safe', array( 'fix', '' ) ),
		array( 'maillog-enquiries', 'Enquiries that did not arrive by email: 2', '2 enquiries did not arrive by email', array( '', '', '' ) ),
		array( 'maillog-enquiries', 'Enquiries that did not arrive by email: 1', '1 enquiry did not arrive by email', array( '', '', '' ) ),
	) as $x ) {
		$say = GuardNgin_Words::look( $x[0], $x[1] );
		$do  = array_map( static function ( $step ) {
			return isset( $step['do'] ) ? $step['do'] : '';
		}, $say['steps'] );
		same( "new: $x[1]", array( $x[2], $x[3], false ), array( $say['text'], $do, $say['sign'] ) );
	}
	// What happened: a fix has three endings, and the same id can be another event.
	foreach ( array(
		array( 'hide-php', 'Do not show the version of PHP', 'The website does not tell its server version any more' ),
		array( 'hide-php', 'Do not show the version of PHP. This did not work', 'GuardNgin tried this, and it did not work: Do not show the version of PHP' ),
		array( 'hide-php', 'Taken back: Do not show the version of PHP', 'Somebody took this back: Do not show the version of PHP' ),
		array( 'hsts', 'Browsers open the website only with https (HSTS)', 'Browsers use only the safe address of this website' ),
		array( 'hsts', 'HSTS ended together with GuardNgin', 'Browsers still use only the safe address of this website' ),
		array( 'hsts-end', 'Take the line for HSTS out', 'An old line about the safe address is gone' ),
		array( 'close-includes', 'Close the PHP files of WordPress for direct visits', 'Strangers cannot open the inner files of WordPress any more' ),
		array( 'end-old-logins', 'End old logins of administrators', 'Old logins of administrators are closed' ),
		array( 'aios-keys', 'Stop All-In-One Security from changing the login keys', 'The security plugin does not change the login keys any more' ),
		array( 'cache-keys', 'Clear the page cache after a change of the login keys', 'The saved pages were made new' ),
		array( 'cache-keys', 'The login keys of WordPress changed: clear the page cache', 'Forms can stop working until the page cache is cleared' ),
		array( 'cache-no-php', 'Refuse PHP files in the cache folders', 'The folder for saved pages cannot run programs any more' ),
		array( 'config-rights', 'Set stricter rights for wp-config.php. This did not work', 'GuardNgin tried this, and it did not work: Set stricter rights for wp-config.php' ),
		array( 'file-rights', 'Taken back: Stop others on the server from changing files', 'Somebody took this back: Stop others on the server from changing files' ),
		array( 'rights-open', 'Files and folders that everybody on the server could change: 12', 'Others on the server could change 12 files' ),
		array( 'rights-open', 'Files and folders that everybody on the server could change: 1', 'Others on the server could change 1 file' ),
		array( 'left', 'Lines of GuardNgin are still in a file', 'GuardNgin was switched off, and some of its lines are still here' ),
		array( 'left-includes', 'A file of GuardNgin is still there', 'GuardNgin was switched off, and one small file is still here' ),
		array( 'others', 'Somebody else wrote lines between the lines of GuardNgin', 'Somebody else wrote something between the lines of GuardNgin' ),
		array( 'backup-new', 'Let UpdraftPlus make a new backup', 'UpdraftPlus made a new backup' ), // lane cache
		array( 'backup-new', 'Let UpdraftPlus make a new backup. This did not work', 'No good new backup was made' ),
		array( 'cache-swap', 'Put WP Rocket in the place of the other cache plugin', 'WP Rocket takes the place of the old cache plugin' ),
		array( 'cache-swap', 'Put WP Rocket in the place of the other cache plugin. This did not work', 'The old cache plugin stays' ),
		array( 'maillog-login', 'The mailbox refused the login for some time. Emails go out again', 'For some time this website could not send emails' ),
	) as $x ) {
		same( "happened: $x[1]", $x[2], GuardNgin_Words::look( $x[0], $x[1] )['text'] );
	}
	// Every ending of a fix with words of its own has them under the title that the plugin really writes.
	$none = array();
	foreach ( array( 'hide-php', 'hsts', 'hsts-end', 'close-includes', 'end-old-logins', 'aios-keys', 'cache-keys', 'cache-no-php', 'config-rights', 'file-rights', 'backup-new', 'cache-swap', 'cache-swap-shop' ) as $id ) {
		$fix  = GuardNgin_Fixes::all()[ $id ];
		$all  = array( $fix['title'], $fix['title'] . '. This did not work' );
		$all += empty( $fix['undo'] ) ? array() : array( 2 => 'Taken back: ' . $fix['title'] );
		foreach ( $all as $title ) {
			$say = GuardNgin_Words::look( $id, $title );
			if ( ! $say['known'] || $say['text'] === $title ) {
				$none[] = $title;
			}
		}
		if ( 'cache-keys' !== $id && 'Fix' !== GuardNgin_Words::button( $id ) ) {
			$none[] = 'the button of ' . $id;
		}
	}
	same( 'happened: every ending of a fix', array(), $none );
	$say = GuardNgin_Words::look( 'files-cache-php', 'PHP files in the cache folders that nobody knows: 1' );
	same( 'new: an unknown program in the cache is a sign of a break-in', array( '1 file that does not belong in the folder for saved pages', true ), array( $say['text'], $say['sign'] ) );
	// A customer waits for an answer. That the mailbox works again is only news.
	$t    = 'GuardNgin_Tools';
	$html = gn_board(
		$t::item( 'maillog-enquiries', 'ask', 'Enquiries that did not arrive by email: 2' ),
		$t::item( 'content-no-picture', 'ask', 'Picture files that are no pictures: 7' )
	);
	same( 'new: enquiries that nobody got need you now', array( array( '2 enquiries did not arrive by email' ), array( '7 files in the media library are no real images' ) ), array( gn_titles( $html, 'Needs you now' ), gn_titles( $html, 'To do' ) ) );
	same( 'new: it is urgent, but no sign of a break-in', array( true, false ), array( GuardNgin_Words::look( 'maillog-enquiries', 'Enquiries that did not arrive by email: 1' )['now'], GuardNgin_Words::look( 'maillog-enquiries', 'Enquiries that did not arrive by email: 1' )['sign'] ) );
	same( 'new: emails go out again is not urgent', false, GuardNgin_Words::look( 'maillog-login', 'The mailbox refused the login for some time. Emails go out again' )['now'] );
	// An ending that nobody knows is not called a success.
	same( 'happened: an unknown ending has its own title', array( false, 'Do not show the version of PHP: half' ), array_slice( array_values( GuardNgin_Words::look( 'hide-php', 'Do not show the version of PHP: half' ) ), 0, 2 ) );
} );

group( 'words: nothing private in a public repository', static function () {
	if ( ! gn_has_private( 'words: private words in all files' ) ) {
		return;
	}
	$bad = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveCallbackFilterIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR, FilesystemIterator::SKIP_DOTS ), static function ( $file ) {
		return ! in_array( $file->getFilename(), array( '.git', 'node_modules', 'vendor' ), true );
	} ) ) as $file ) {
		foreach ( gn_private( mb_convert_encoding( file_get_contents( $file->getPathname() ), 'UTF-8', 'UTF-8' ) ) as $word ) {
			$bad[] = $file->getFilename() . ': ' . $word;
		}
	}
	same( 'words: private words in all files', array(), $bad );
	same( 'words: the list is read', true, array() !== gn_private( implode( "\n", file( getenv( 'GUARDNGIN_PRIVATE_WORDS' ) ) ) ) );
} );

group( 'words: rules of the list', static function () {
	$table = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true );
	$bad   = array();
	foreach ( $table['rows'] as $row ) {
		$steps = isset( $row['steps'] ) ? $row['steps'] : array();
		if ( count( $steps ) > 5 || preg_match( '~\x{2014}|Senior~u', gn_text( $row ) ) || array_diff( gn_private( gn_text( $row ), true ), 0 === strpos( $row['ids'][0], 'law-' ) ? array( 'Malaysia' ) : array() ) ) { // lane law: the law of a country has to be named.
			$bad[] = $row['ids'][0];
		}
		// A sign of a break-in: change nothing, and ask. Nothing else.
		if ( ! empty( $row['sign'] ) && $steps && array( 'Change nothing and delete nothing.', GuardNgin_Words::US_NOW ) !== array_column( $steps, 'text' ) ) {
			$bad[] = $row['ids'][0];
		}
	}
	same( 'words: short, and nothing internal', array(), $bad );
	same( 'words: a name for every part', array(), array_diff( array_keys( GuardNgin_Runner::modules() ), array_keys( $table['areas'] ) ) );
	$has = array_keys( GuardNgin_Fixes::all() );
	// lane cache: these buttons come from the frame of the lane "standard".
	$has = class_exists( 'GuardNgin_Standard' ) ? $has : array_merge( $has, preg_grep( '~^standard-rocket~', array_keys( $table['buttons'] ) ) );
	same( 'words: only fixes that exist', array(), array_diff( array_keys( $table['buttons'] ), $has ) );
	same( 'words: a button and a part without words', array( 'Clear', 'Nothing arrived', 'Cleaning up', 'later' ), array( GuardNgin_Words::button( 'rocket-bloat' ), GuardNgin_Words::button( 'email-nothing' ), GuardNgin_Words::area( 'housekeeping' ), GuardNgin_Words::area( 'later' ) ) );
} );

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

group( 'look: what comes first', static function () {
	$t    = 'GuardNgin_Tools';
	$html = gn_board(
		$t::item( 'content-links', 'ask', 'Broken pages or links: 11' ),
		$t::item( 'updates-hole-plugin-some-gallery-2-1', 'ask', 'Known security hole: Some Gallery 2.0' ),
		$t::item( 'forms-test-9', 'ask', 'Form "Contact": the test failed (mail_failed)' ),
		$t::item( 'security-home-page', 'ask', 'Unknown addresses in the home page: 1' ),
		$t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ),
		$t::item( 'house-emoji', 'fix', 'Emoji script: on', '', 'comments-off' ),
		$t::item( 'security-old-backup', 'ask', 'Old backups that anybody can download: 1' )
	);
	$now = gn_titles( $html, 'Needs you now' );
	same( 'look: a sign of a break-in is first', '2 files that do not belong in the image folder', $now[0] );
	same( 'look: a form, a hole and an old backup need you now', array(), array_diff( array( 'A contact form does not send its messages', 'Some Gallery has a known hole' ), $now ) );
	same( 'look: links are not urgent', array( '11 links lead nowhere' ), array_values( array_intersect( gn_titles( $html, 'To do' ), array( '11 links lead nowhere' ) ) ) );
	same( 'look: only the first is open', 1, preg_match_all( '~<details class="gn-fold"[^>]* open>~', $html ) );
	same( 'look: no score', 0, preg_match( '~/ ?100|\bscore\b~i', $html ) );
	same( 'look: no private word', array(), gn_private( strip_tags( $html ), true ) );
	same( 'look: words that are gone', 0, preg_match( '~can wait|not urgent|>Fine: <|<h2>Fine~i', $html ) );
	same( 'look: the groups are in this order', 1, preg_match( '~<h2>Needs you now</h2>.*<h2>To do</h2>.*<h2>Notice</h2>.*<h2>All areas</h2>~s', $html ) );
} );

group( 'look: numbers', static function () {
	$t   = 'GuardNgin_Tools';
	$h1  = static function ( $html ) {
		preg_match( '~<h1[^>]*>(.*?)</h1><p>(.*?) ?Last check~', $html, $m );
		return array_slice( $m, 1 );
	};
	same( 'look: all is fine', array( 'All caught up!', '' ), $h1( gn_board() ) );
	same( 'look: short when all is fine', array( 0, 0, GN_N, 1 ), array( preg_match( '~Needs you now|Urgent~', gn_board() ), substr_count( gn_board(), 'To do' ), gn_good( gn_board() ), substr_count( gn_board(), '<section ' ) ) );
	same( 'look: one', array( '1 thing to do', '' ), $h1( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ) ) );
	same( 'look: only one, and it is urgent', array( '1 thing to do', 'It is urgent.' ), $h1( gn_board( $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ) ) );
	same( 'look: all are urgent', array( '2 things to do', '2 of them are urgent.' ), $h1( gn_board( $t::item( 'files-open-copies', 'ask', 'Old backups that anybody can download: 1' ), $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ) ) );
	same( 'look: both groups', array( '2 things to do', '1 of them is urgent.' ), $h1( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ), $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ) ) );
	// A check that did not come to its end is nothing to do, and no good news.
	same( 'look: two checks that did not finish', array( 'Nothing to do', 'Not everything is checked in Files and Speed.' ), $h1( gn_board( $t::item( 'files-not-finished', 'ask', 'A part of this check did not finish' ), $t::item( 'speed-not-finished-2', 'ask', 'A part of this check did not finish' ) ) ) );
	same( 'look: ideas and good news are nothing to do', array( 'All caught up!', '' ), $h1( gn_board( $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' ), $t::item( 'php-version', 'info', 'PHP 8.3' ), $t::item( 'php-modules', 'ok', 'All there' ) ) ) );
	$own = gn_board( $t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' ) );
	same( 'look: what happens by itself is nothing to do', array( 'All caught up!', 1, 0 ), array( $h1( $own )[0], substr_count( $own, 'GuardNgin is on it</b>' ), substr_count( $own, 'data-do="fix"' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'content-links' ) ) );
	$html = gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) );
	same( 'look: ignored is not forgotten', array( 'All caught up!', 1, 1 ), array( $h1( $html )[0], preg_match( '~1 point in Content is ignored\.~', $html ), substr_count( $html, 'Look at this again' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	// A part that nobody checked is not fine.
	$all = get_option( GuardNgin_Runner::RESULTS );
	unset( $all['security'], $all['content'] );
	update_option( GuardNgin_Runner::RESULTS, $all );
	$html = GuardNgin_Board::board();
	same( 'look: not checked is not fine', array( '1 thing to do', 1, GN_N - 2, 2 ), array( $h1( $html )[0], preg_match( '~2 checks did not run~', $html ), gn_good( $html ), substr_count( $html, '<span>Not checked yet</span></span></summary>' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
	$html = GuardNgin_Board::board();
	same( 'look: before the first check', array( 1, 0, 1 ), array( substr_count( $html, 'Not checked yet' ), substr_count( $html, 'fine' ), substr_count( $html, 'data-do="all"' ) ) );
} );

/** Results of real checks on a test website, each by that version of GuardNgin, as if they were from five minutes ago. */
function gn_samples() {
	$all = json_decode( file_get_contents( __DIR__ . '/samples/results.json' ), true );
	foreach ( $all as $v => $parts ) {
		$late = time() - 300 - max( array_column( $parts, 'time' ) );
		array_walk_recursive(
			$parts,
			static function ( &$x, $key ) use ( $late ) {
				$x = in_array( $key, array( 'time', 'since' ), true ) ? $x + $late : $x;
			}
		);
		$all[ $v ] = array_map(
			static function ( $r ) {
				return isset( $r['version'] ) ? array( 'version' => GUARDNGIN_VERSION ) + $r : $r;
			},
			$parts
		);
	}
	return $all;
}

// The rows are found in a list that is made once from the table. Another table in the same request has other words.
group( 'words: another table', static function () {
	$W   = 'GuardNgin_Words';
	$say = static function ( ...$ids ) use ( $W ) {
		return array_map( static function ( $id ) use ( $W ) {
			$w = $W::look( $id, 'A title' );
			return $w['known'] ? $w['text'] : null;
		}, $ids );
	};
	$get = static function ( $name ) use ( $W ) {
		$p = new ReflectionProperty( $W, $name );
		PHP_VERSION_ID < 80100 && $p->setAccessible( true );
		return $p;
	};
	$row = static function ( $text, ...$ids ) {
		return array( 'ids' => $ids, 'titles' => array(), 'text' => $text, 'means' => '' );
	};
	$old = $W::look( 'updates-hole-x', 'A title' ); // The list of the real table is there now.
	$was = $get( 'table' )->getValue();
	try {
		$get( 'table' )->setValue( null, array( 'rows' => array( $row( 'Short', 'a-*' ), $row( 'Long', 'a-b-*' ), $row( 'Exact', 'a-b-c', 'z' ), $row( 'Special', 'a-b-* (gone)', 'y (gone)' ) ) ) );
		same( 'another table: the exact row, then the longest star, a special case is not guessed', array( 'Exact', 'Long', 'Short', 'Exact', null, null, null ), $say( 'a-b-c', 'a-b-d', 'a-x', 'z', 'y', 'updates-hole-x', 'a-' ) );
		$get( 'table' )->setValue( null, array( 'rows' => array( $row( 'New', 'a-b-c', 'y' ) ) ) );
		same( 'another table: and a third one', array( 'New', 'New', null, null ), $say( 'a-b-c', 'y', 'z', 'a-x' ) );
		$get( 'table' )->setValue( null, array() );
		same( 'another table: none, in the middle of an update', array( null, null ), $say( 'a-b-c', 'updates-hole-x' ) );
	} finally {
		$get( 'table' )->setValue( null, $was );
	}
	same( 'another table: the real one again', array( true, $old ), array( $old['known'], $W::look( 'updates-hole-x', 'A title' ) ) );
	$big = serialize( $get( 'index' )->getValue() );
	for ( $n = 0; $n < 500; $n++ ) {
		$W::look( "updates-hole-$n", 'A title' );
		$W::look( "nothing-$n", 'A title' );
	}
	same( 'another table: the list does not grow with the points', true, serialize( $get( 'index' )->getValue() ) === $big );
} );

// A check that was cut off, an old version or a tool can leave a result without a field that this version always writes.
/** Everything that reads these results. @return string The page. */
function gn_read( $all ) {
	update_option( GuardNgin_Runner::RESULTS, $all );
	GuardNgin_Ignored::report(); // It reads the same option by itself.
	GuardNgin_Again::open(); // And what the hourly look asks: `seen` of each open point.
	return GuardNgin_Board::board() . implode( '', array_map( array( 'GuardNgin_Admin', 'card' ), array_keys( GuardNgin_Runner::modules() ) ) );
}

// Each version, and each kind of odd data, is a group of its own: half of the time of all tests is here, and several PHPs share it.
foreach ( array_keys( gn_samples() ) as $guardngin_v ) {
	group( "look: half results, $guardngin_v", static function () use ( $guardngin_v ) {
		$v    = $guardngin_v;
		$all  = gn_samples()[ $v ];
		$R    = 'GuardNgin_Runner';
		$fine = static function ( $html ) {
			return preg_match( '~(\d+) of \d+ areas|All (\d+) areas~', $html, $m ) ? (int) end( $m ) : 0;
		};
		$bad  = static function () {
			return $GLOBALS['failed'];
		};
		$seen  = array();
		$was   = $bad();
		$whole = gn_read( $all );
		$list  = $R::results();
		foreach ( $all as $id => $r ) {
			foreach ( $r['items'] as $n => $i ) {
				$seen[] = $i === array_intersect_key( $list[ $id ]['items'][ $n ], $i ) || 'fix' === $i['status'];
			}
		}
		same( "half, $v: complete results stay as they are, and give no warning", array( true, 0 ), array( ! in_array( false, $seen, true ), $bad() - $was ) );
		// One field away, in all results and in all points.
		foreach ( array( 'time', 'seconds', 'items', 'version', 'part' ) as $key ) {
			$was  = $bad();
			$html = gn_read(
				array_map(
					static function ( $r ) use ( $key ) {
						return array_diff_key( $r, array( $key => 1 ) );
					},
					$all
				)
			);
			same( "half, $v: results without $key", array( 0, true ), array( $bad() - $was, $fine( $html ) <= $fine( $whole ) ) );
		}
		foreach ( array( 'id', 'status', 'title', 'detail', 'fix', 'step', 'time', 'unknown', 'since', 'say', 'where', 'confirm' ) as $key ) {
			$was  = $bad();
			$half = $all;
			foreach ( $half as $id => $r ) {
				foreach ( array_keys( $r['items'] ) as $n ) {
					unset( $half[ $id ]['items'][ $n ][ $key ] );
				}
			}
			$html = gn_read( $half );
			same( "half, $v: points without $key", array( 0, true ), array( $bad() - $was, 'unknown' === $key || $fine( $html ) <= $fine( $whole ) ) );
		}
	} );
	// Something else in its place.
	foreach ( array( null, false, '', 'text', 7, array() ) as $guardngin_odd ) {
		group( "look: half results, $guardngin_v, " . wp_json_encode( $guardngin_odd ), static function () use ( $guardngin_v, $guardngin_odd ) {
			$v   = $guardngin_v;
			$odd = $guardngin_odd;
			$all = gn_samples()[ $v ];
			gn_read( $all ); // What was noted about good results is there.
			$was = $GLOBALS['failed'];
			gn_read( array_map( static function () use ( $odd ) {
				return $odd;
			}, $all ) );
			foreach ( array( 'time', 'seconds', 'part', 'items', 'lost', 'closed' ) as $key ) {
				gn_read( array_map( static function ( $r ) use ( $odd, $key ) {
					return array( $key => $odd ) + $r;
				}, $all ) );
			}
			foreach ( array( 'id', 'status', 'title', 'detail', 'fix', 'time', 'since', 'unseen', 'fixes', 'say', 'step', 'where', 'unknown', 'other', 'confirm', 'rule', 'who', 'sum', 'meant', 'seen', 'now', 'calm', 'team' ) as $key ) {
				$half = $all;
				foreach ( $half as $id => $r ) {
					foreach ( $r['items'] as $n => $i ) {
						$half[ $id ]['items'][ $n ] = array( $key => $odd ) + $i;
					}
				}
				gn_read( $half );
			}
			$half = $all;
			foreach ( $half as $id => $r ) {
				$half[ $id ]['items'][] = $odd;
			}
			gn_read( $half );
			same( "half, $v: " . wp_json_encode( $odd ) . ' in the place of anything', 0, $GLOBALS['failed'] - $was );
		} );
	}
}

group( 'look: old and half results', static function () {
	$R    = 'GuardNgin_Runner';
	$read = 'gn_read';
	$bad  = static function () {
		return $GLOBALS['failed'];
	};
	foreach ( array( null, false, '', 'text', 7 ) as $odd ) {
		$was = $bad();
		same( 'half: ' . wp_json_encode( $odd ) . ' in the place of everything', array( 1, 0 ), array( substr_count( $read( $odd ), '<h1 tabindex="-1">Not checked yet</h1><p>The first check takes some minutes. Keep the page open until it is finished.</p><div class="gn-btns"><button' ), $bad() - $was ) );
	}

	// What the page says then. Something that is missing is never good news.
	$t   = 'GuardNgin_Tools';
	$one = static function ( $r ) use ( $read ) {
		gn_board();
		$all          = get_option( GuardNgin_Runner::RESULTS );
		$all['files'] = $r;
		$html         = $read( $all );
		preg_match( '~<h1[^>]*>(.*?)</h1><p>(.*?)</p>~', $html, $m );
		return array( $m[1], $m[2], GuardNgin_Admin::card( 'files' ) );
	};
	$ok  = array( 'time' => time(), 'items' => array( $t::item( 'files-rights', 'ok', 'Rights' ) ), 'version' => GUARDNGIN_VERSION );
	same( 'half: without its seconds it is a check like the others, and no number is made up', array( 'All caught up!', 1 ), array( $one( $ok )[0], preg_match( '~Checked today at \d\d:\d\d\.<~', $one( $ok )[2] ) ) );
	same( 'half: with them they are said', 1, preg_match( '~Checked today at \d\d:\d\d, 2\.5 s\.<~', $one( $ok + array( 'seconds' => 2.5 ) )[2] ) );
	$r = $one( array( 'time' => null ) + $ok );
	same( 'half: nobody knows when it was checked', array( '1 thing to do', 1, 0 ), array( $r[0], preg_match( '~Nobody knows when this was checked\.~', $r[2] ), preg_match( '~19\d\d|\d{4,} days~', $r[1] . $r[2] ) ) );
	$r = $one( array( 'time' => null, 'items' => array( $ok['items'][0] + array( 'time' => time() - 60 ) ) ) + $ok );
	same( 'half: its points know it', array( 'All caught up!', 1 ), array( $r[0], preg_match( '~Checked today at~', $r[2] ) ) );
	$r = $one( array( 'items' => array( array( 'title' => 'x' ), $ok['items'][0] ) ) + $ok );
	same( 'half: a point without a name is one that could not be checked', array( 'Nothing to do', 1 ), array( $r[0], preg_match( '~1 part could not be checked~', $r[1] ) ) );
	$r = $one( array( 'items' => array( array( 'id' => 'files-uploads-php', 'status' => 'ask' ) ) ) + $ok );
	same( 'half: a sign of a break-in without its text is still there', array( '1 thing to do', 'It is urgent.' ), array( $r[0], substr( $r[1], 0, 13 ) ) );

	// The button of old enquiries has five parts. With one away, or another kind of data in it, there is no button.
	$meant = array( 'slug' => 'old-cf7', 'mark' => 'abc', 'n' => 2, 'label' => 'They need not be there', 'ask' => 'Why?' );
	$there = static function ( $meant ) use ( $one, $ok, $t, $bad ) {
		$was = $bad();
		return array( preg_match( '~data-do="meant"~', $one( array( 'items' => array( $t::item( 'files-rights', 'ask', 'Old' ) + array( 'meant' => $meant ) ) ) + $ok )[2] ), $bad() - $was );
	};
	same( 'half: the button of old enquiries', array( 1, 0 ), $there( $meant ) );
	foreach ( array_keys( $meant ) as $key ) {
		same( "half: the button of old enquiries without $key", array( array( 0, 0 ), array( 0, 0 ) ), array( $there( array_diff_key( $meant, array( $key => 1 ) ) ), $there( array( $key => array( 1 ) ) + $meant ) ) );
	}

	// Who writes: the next check, a new point, and the end of a round.
	foreach ( gn_samples() as $v => $all ) {
		$was = $bad();
		foreach ( array( 'time', 'seconds', 'items' ) as $key ) {
			update_option( $R::RESULTS, array_map( static function ( $r ) use ( $key ) {
				return array_diff_key( $r, array( $key => 1 ) );
			}, $all ) );
			$R::run( 'email' );
			$R::run( 'files:rights' );
			$R::replace( 'forms', $t::item( 'forms-list', 'ok', 'x' ), true );
			$R::close( 'files', 'files-uploads-php', 'x' );
		}
		foreach ( array( 'id', 'status', 'title' ) as $key ) {
			$half = $all;
			foreach ( $half as $id => $r ) {
				foreach ( array_keys( $r['items'] ) as $n ) {
					unset( $half[ $id ]['items'][ $n ][ $key ] );
				}
			}
			update_option( $R::RESULTS, $half );
			$R::run( 'email' );
			$R::run( 'files:rights' );
			$R::replace( 'forms', $t::item( 'forms-list', 'ok', 'x' ), true );
			$R::close( 'files', 'files-uploads-php', 'x' );
		}
		same( "half, $v: also for the next check", array( 0, true ), array( $bad() - $was, isset( $R::results()['email']['seconds'] ) ) );
	}
	delete_option( $R::RESULTS );
} );

group( 'look: steps and buttons', static function () {
	$t    = 'GuardNgin_Tools';
	$html = gn_board( $t::item( 'security-registration', 'fix', 'Anyone can register', 'Detail <b>.', 'registration-off' ) );
	same( 'look: one click stands in the row', array( 1, 0, 1 ), array( preg_match( '~gn-act.*data-fix="registration-off"[^>]*>Turn off<span class="screen-reader-text">: Strangers can make an account here</span></button>~s', $html ), substr_count( $html, 'gn-steps' ), substr_count( gn_above( $html ), 'Detail &lt;b&gt;.' ) ) );
	$html = gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11', 'https://example.com/old' ) );
	same( 'look: steps, and whom to ask', array( 1, 1, 1 ), array( substr_count( $html, 'gn-steps' ), substr_count( gn_above( $html ), ' Press <b>Need help?</b> and tell us.' ), substr_count( gn_above( $html ), '<dt>Found</dt><dd><span>Broken pages or links: 11</span></dd>' ) ) );
	$html = gn_board( $t::item( 'house-tomorrow', 'ask', 'New things: 4', 'In the root. Look there.' ) );
	same( 'look: a check that has no words yet', array( array( 'New things: 4' ), 1, 1, 1 ), array( gn_titles( $html, 'To do' ), substr_count( $html, '<span>In the root.</span>' ), substr_count( gn_above( $html ), 'Press <b>Need help?</b> and tell us.' ), substr_count( $html, 'Not sure?' ) ) );
	$html = gn_board( $t::item( 'house-x', 'ask', '<script>x</script>', '<img src=x onerror=1>', '' ) );
	same( 'look: nothing from outside is HTML', 0, preg_match( '~<script|<img~', $html ) );
	// Nobody can hide these two.
	$html = gn_board( $t::item( 'security-admins', 'ask', 'Unknown administrators: 1' ), $t::item( 'hacked-changed', 'ask', 'Changes from outside WordPress: 1' ) );
	same( 'look: no "Ignore" for these', 0, preg_match( '~data-item="(security-admins|hacked-changed)"~', $html ) );
	$html = gn_place( 'recommendations', $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' ) );
	same( 'look: an idea', array( array( 'Animation' ), 1, 0 ), array( gn_titles( $html, 'idea' ), substr_count( gn_above( $html ), 'May we turn it off?' ), substr_count( $html, 'data-do="fix"' ) ) );
	$html = gn_place( 'pictures', $t::item( 'pictures-saved', 'ok', 'Pictures are 67% smaller for visitors', '12.0 MB before, 4.0 MB now.' ) );
	same( 'look: the pictures have a bar', array( 1, 1 ), array( substr_count( $html, '<div class="gn-card gn-pics">' ), substr_count( $html, 'style="width:33%"' ) ) );
	$html = gn_place( 'pictures', $t::item( 'pictures-webp', 'info', '13 of 128 pictures have a WebP copy', '115 of 128 pictures wait. About 2 more nights. GuardNgin makes their copies at night, a few at a time.' ), $t::item( 'pictures-saved', 'ok', 'Pictures are 67% smaller for visitors', '12.0 MB before, 4.0 MB now.' ) );
	same( 'look: and how many wait', array( 1, 1 ), array( substr_count( $html, '<b>4.0 MB</b> now</span><span>12.0 MB before</span>' ), substr_count( $html, '<p><b>13 of 128 images</b> have a small copy. Goes on by itself every night.</p>' ) ) );
} );

group( 'look: pages from other code', static function () {
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options', 'read_letters' ) );
	GuardNgin_Admin::init();
	$GLOBALS['subs'] = array();
	GuardNgin_UI::menu();
	same( 'look: no more pages, no more entries', array(), $GLOBALS['subs'] );
	GuardNgin_UI::add( 'letters', array( 'title' => 'Letters <1>', 'cap' => 'read_letters', 'slug' => 'gn-letters', 'count' => static function () {
		return 3;
	}, 'show' => static function () {
		echo 'INSIDE';
	} ) );
	GuardNgin_UI::menu();
	same( 'look: the menu has every page', array( array( 'guardngin', 'Dashboard', 'manage_options', 'guardngin' ), array( 'guardngin', 'History', 'manage_options', 'admin.php?page=guardngin&tab=history' ), array( 'guardngin', 'Emergency', 'manage_options', 'admin.php?page=guardngin&tab=emergency' ) /* lane 170 */, array( 'guardngin', 'Letters &lt;1&gt; <span class="awaiting-mod">3</span>', 'read_letters', 'gn-letters' ) ), array_map( static function ( $s ) {
		return array( $s[0], $s[2], $s[3], $s[4] );
	}, $GLOBALS['subs'] ) );
	ob_start();
	call_user_func( $GLOBALS['subs'][3][5] );
	$html = ob_get_clean();
	same( 'look: the same frame', array( 1, 1, 1, 4 ), array( preg_match( '~^<div class="wrap"><hr class="wp-header-end"><div class="gn">~', $html ), substr_count( $html, 'INSIDE' . GuardNgin_Help::button() . '</div></div>' ), preg_match( '~page=gn-letters" aria-current="page">Letters &lt;1&gt; <span class="gn-new">3</span></a>~', $html ), substr_count( $html, 'class="gn-tab"' ) ) );
	same( 'look: gets the style', array( true, true, false ), array( GuardNgin_UI::is_ours( 'guardngin_page_gn-letters' ), GuardNgin_UI::is_ours( 'toplevel_page_guardngin' ), GuardNgin_UI::is_ours( 'plugins.php' ) ) );
	$GLOBALS['stub_user'] = array( 'id' => 2, 'caps' => array( 'read_letters' ) );
	same( 'look: only what this person may see', array( 'letters' ), array_keys( GuardNgin_UI::pages() ) );
	$pages = new ReflectionProperty( 'GuardNgin_UI', 'pages' );
	PHP_VERSION_ID < 80100 && $pages->setAccessible( true );
	$pages->setValue( null, array_diff_key( $pages->getValue(), array( 'letters' => 1 ) ) );
} );

group( 'look: contrast', static function () {
	preg_match_all( '~--gn-([a-z0-9-]+): (#[0-9A-F]{6});~', file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' ), $m );
	$c     = array_combine( $m[1], $m[2] );
	$light = static function ( $hex ) {
		$v = array_map( static function ( $x ) {
			$x = hexdec( $x ) / 255;
			return $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
		}, str_split( ltrim( $hex, '#' ), 2 ) );
		return 0.2126 * $v[0] + 0.7152 * $v[1] + 0.0722 * $v[2];
	};
	$low   = array();
	foreach ( array( array( 'text', 'ground' ), array( 'text', 'soft-hover' ), array( 'text-2', 'ground' ), array( 'text-2', 'surface' ), array( 'text-2', 'soft' ), array( 'on-accent', 'accent' ), array( 'on-accent', 'accent-hover' ), array( 'on-accent', 'urgent' ), array( 'good', 'surface' ) ) as $x ) {
		$a = $light( $c[ $x[0] ] );
		$b = $light( $c[ $x[1] ] );
		if ( ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 ) < 4.5 ) {
			$low[] = implode( ' on ', $x );
		}
	}
	same( 'look: every text can be read', array(), $low );
	$css = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' ) . file_get_contents( GUARDNGIN_DIR . 'assets/admin.css' );
	same( 'look: nothing from another server', 0, preg_match( '~https?://|@import|@font-face|url\(~', $css . file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ) ) );
} );

group( 'look: History', static function () {
	$page = static function () {
		ob_start();
		include GUARDNGIN_DIR . 'admin/tab-history.php';
		return ob_get_clean();
	};
	same( 'history: empty', 1, preg_match_all( '~gn-empty~', $page() ) );
	GuardNgin_Events::add( 'problem', 'content-links', 'todo', 'Broken pages or links: 11' );
	GuardNgin_Events::add( 'solved', 'house-tomorrow', 'info', 'Old downloads: 4' );
	GuardNgin_Events::add( 'plugin', 'watch-plugin-off', 'info', 'A plugin was switched off, not through WordPress', array( 'name' => 'Akismet' ) );
	$html = $page();
	same( 'history: the words of the dashboard, each point once', array( 1, 1, 1 ), array( substr_count( $html, '<li><span>New: 11 links lead nowhere</span></li>' ), substr_count( $html, '<li><span>Solved: Old downloads: 4</span></li>' ), substr_count( $html, 'Plugin switched off: Akismet' ) ) );
	for ( $i = 0; $i < 20; $i++ ) {
		GuardNgin_Events::add( 'plugin', 'x-' . $i, 'info', 'Something ' . $i );
	}
	same( 'history: a long list is short at first', array( 20, 1 ), array( preg_match_all( '~<(?:div|summary) class="gn-row"~', $page() ), substr_count( $page(), '>Show older</a>' ) ) );
	// A fix, with Undo, and after Undo.
	$GLOBALS['options']['users_can_register'] = 1;
	GuardNgin_Fixes::apply( 'registration-off', 'ada' );
	$key = GuardNgin_Fixes::log()[0]['key'];
	same( 'history: Undo', array( 1, 1 ), array( substr_count( $page(), 'data-do="undo" data-key="' . $key . '" data-ask="Undo this?"' ), substr_count( $page(), 'By ada.' ) ) );
	GuardNgin_Fixes::undo( $key );
	same( 'history: undone', array( 0, 1 ), array( substr_count( $page(), 'data-do="undo"' ), substr_count( $page(), '>Taken back</span></b>' ) ) );
	// lane cache: Undo of the cache plugin goes when the old plugin is deleted, or its note has ended.
	$old = 'wp-super-cache/wp-cache.php';
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ][] = array( 'key' => 'k-swap', 'fix' => 'cache-swap', 'time' => time(), 'by' => 'ada', 'ok' => true, 'message' => 'Done.', 'old' => array(), 'new' => array(), 'undone' => 0 );
	$GLOBALS['options']['guardngin_cache_old'] = GuardNgin_Sealed::sealed( 'guardngin_cache_old', array( 'time' => time(), 'fix' => 'cache-swap', 'old' => array( $old ) ) );
	@mkdir( WP_PLUGIN_DIR . '/' . dirname( $old ), 0777, true );
	touch( WP_PLUGIN_DIR . '/' . $old );
	$has = array( substr_count( $page(), 'data-key="k-swap"' ) );
	unlink( WP_PLUGIN_DIR . '/' . $old );
	$has[] = substr_count( $page(), 'data-key="k-swap"' );
	touch( WP_PLUGIN_DIR . '/' . $old );
	unset( $GLOBALS['options']['guardngin_cache_old'] );
	$has[] = substr_count( $page(), 'data-key="k-swap"' );
	unlink( WP_PLUGIN_DIR . '/' . $old );
	same( 'history: Undo of the cache plugin, only as long as it works', array( 1, 0, 0 ), $has );
	// end of lane cache.
} );

group( 'look: the badge on the login page', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-badge.php';
	$show = static function () {
		ob_start();
		GuardNgin_Badge::show();
		return ob_get_clean();
	};
	unset( $GLOBALS['interim_login'] );
	$html = $show();
	same( 'badge: mark and words', 'Protected by GuardNgin', trim( strip_tags( $html ) ) );
	same( 'badge: no version, no link, nothing from another server', 0, preg_match( '~\d+\.\d+\.\d+|<a |href|https?:|<img|<link|<script|url\((?!#gn-mark-)~', $html ) );
	same( 'badge: two marks on a page do not share a name', true, preg_replace( '~.*(gn-mark-\d+).*~s', '$1', $show() ) !== preg_replace( '~.*(gn-mark-\d+).*~s', '$1', $html ) );
	$GLOBALS['interim_login'] = true;
	same( 'badge: not in the small window', '', $show() );
	unset( $GLOBALS['interim_login'] );
	same( 'badge: its hook cannot stop the login page', 1, preg_match( "~add_action\( 'login_footer', GuardNgin_Quiet::hook\(~", file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ) ) );
} );

group( 'look: when a part is fine', static function () {
	$t    = 'GuardNgin_Tools';
	$note = static function ( $module, ...$items ) {
		// Kind and word in the table, and what the panel says first.
		return preg_match( '~data-key="area-' . $module . '".*?<span class="gn-is gn-is-(\w+)"><svg.*?</svg><span>(.*?)</span>.*?<p class="gn-about-area">(.*?) ?Checked ~s', gn_board( ...$items ), $m ) ? array_values( array_filter( array_slice( $m, 1 ) ) ) : array();
	};
	$n    = static function ( ...$items ) {
		return gn_good( gn_board( ...$items ) );
	};
	$stranger = $t::item( 'security-admins', 'ask', 'Unknown administrators: 1' );
	$links    = $t::item( 'content-links', 'ask', 'Broken pages or links: 11' );
	same( 'fine: a stranger is also against the break-in check', GN_N - 2, $n( $stranger ) );
	same( 'fine: and it says why', array( 'now', 'Urgent', 'Signs in Security.' ), $note( 'hacked', $stranger ) );
	same( 'fine: signs in two parts', array( 'now', 'Urgent', 'Signs in Security and Files.' ), $note( 'hacked', $stranger, $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ) );
	same( 'fine: nobody can read the administrators', array( GN_N - 1, 1 ), array( $n( $t::item( 'security-admins', 'ask', 'Administrators could not be read' ) + array( 'unknown' => 'try' ) ), substr_count( gn_board( $t::item( 'security-admins', 'ask', 'Administrators could not be read' ) + array( 'unknown' => 'try' ) ), '>Nothing to do</h1><p>1 part could not be checked.' ) ) );
	same( 'fine: a question about known people is no sign', GN_N - 1, $n( $t::item( 'security-admins', 'ask', 'Administrators: 2, not confirmed yet' ) + array( 'calm' => true ) ) );
	same( 'fine: links are no sign', array( GN_N - 1, array( 'good', 'Good' ), array( 'todo', 'To do', '1 thing to do.' ) ), array( $n( $links ), $note( 'hacked', $links ), $note( 'content', $links ) ) );
	$own = $t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' );
	same( 'fine: also when only GuardNgin has work', array( 1, GN_N - 1, array( 'good', 'GuardNgin is on it', 'GuardNgin is on it.' ) ), array( substr_count( gn_board( $own ), 'All caught up!' ), $n( $own ), $note( 'housekeeping', $own ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-uploads-php', 'content-links' ) ) );
	same( 'fine: ignored is not simply good', array( GN_N - 1, array( 'good', 'Good, 1 ignored', '1 ignored.' ), 1 ), array( $n( $links ), $note( 'content', $links ), substr_count( gn_board( $links ), 'All caught up!' ) ) );
	// At the top when there is nothing else. In the table always.
	same( 'fine: the top says why', array( 1, 1 ), array( substr_count( gn_board( $links ), '>All caught up!</h1><p>Last check' ), preg_match_all( '~ 1 point in Content is ignored\.</p>~', gn_board( $links ) ) ) );
	same( 'fine: what is to do is said first', array( 'todo', 'To do', '1 thing to do, 1 ignored.' ), $note( 'content', $links, $t::item( 'content-shown', 'ask', 'Visitors see a missing file: 3' ) ) );
	$file = $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' );
	same( 'fine: an ignored sign is never good', array( GN_N - 2, array( 'now', 'Urgent, 1 ignored', '1 ignored.' ), array( 'now', 'Urgent', 'Signs in Files.' ) ), array( $n( $file ), $note( 'files', $file ), $note( 'hacked', $file ) ) );
	same( 'fine: an ignored sign is never under "All caught up!"', array( 0, 1, 1 ), array( substr_count( gn_board( $file ), 'All caught up!' ), substr_count( gn_board( $file ), '>1 sign of a break-in was ignored</h1><p>Last check' ), substr_count( gn_board( $file ), '</svg><span>1</span>' ) ) );
	same( 'fine: with something to do, that comes first', 1, substr_count( gn_board( $file, $t::item( 'content-shown', 'ask', 'Visitors see a missing file: 3' ) ), '>1 thing to do</h1>' ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'look: when the next check is', static function () {
	$keep = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : array();
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null;
	$at   = static function ( $time ) {
		return ( new DateTimeImmutable( $time, wp_timezone() ) )->getTimestamp();
	};
	// Every time is fixed, the one that it is now too: these words must not depend on the hour at which the tests run.
	$say = static function ( $now, $next ) use ( $at ) {
		$GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] = $at( $next );
		return GuardNgin_Schedule::words( $at( $now ) );
	};
	foreach ( array( 'UTC', 'Asia/Kuala_Lumpur', 'America/New_York', '+05:30' ) as $name ) {
		$GLOBALS['zone'] = $name;
		foreach ( array(
			// The normal day of a website: the check is at 02:23.
			array( '2027-01-06 06:00', '2027-01-07 02:23', 'tonight' ),
			array( '2027-01-06 12:00', '2027-01-07 02:23', 'tonight' ),
			array( '2027-01-06 23:59', '2027-01-07 02:23', 'tonight' ),
			array( '2027-01-07 00:00', '2027-01-07 02:23', 'tonight' ),
			array( '2027-01-07 02:02', '2027-01-07 02:23', 'tonight' ),
			// Just after it, in the same night: "tonight at 02:23" would be over.
			array( '2027-01-07 02:24', '2027-01-08 02:23', 'tomorrow' ),
			array( '2027-01-07 05:59', '2027-01-08 02:23', 'tomorrow' ),
			array( '2027-01-07 06:00', '2027-01-08 02:23', 'tonight' ),
			// In the evening.
			array( '2027-01-06 17:00', '2027-01-06 18:00', 'tonight' ),
			array( '2027-01-06 01:00', '2027-01-06 23:30', 'tonight' ),
			array( '2027-01-06 23:31', '2027-01-07 23:30', 'tomorrow' ),
			array( '2027-01-06 23:30', '2027-01-07 00:00', 'tonight' ),
			// By day.
			array( '2027-01-06 01:00', '2027-01-06 12:29', 'today' ),
			array( '2027-01-06 00:00', '2027-01-06 17:59', 'today' ),
			array( '2027-01-06 12:30', '2027-01-07 12:29', 'tomorrow' ),
			array( '2027-01-06 23:59', '2027-01-07 06:00', 'tomorrow' ),
			// More than one day.
			array( '2027-01-07 00:00', '2027-01-08 02:23', 'tomorrow' ),
			array( '2027-01-06 23:59', '2027-01-08 02:23', 'on Friday' ),
			array( '2027-01-06 12:00', '2027-01-12 02:23', 'on Tuesday' ),
			array( '2027-01-06 12:00', '2027-01-13 02:23', 'on 13 Jan' ),
			// At the end of a year, and when the clock is changed in New York.
			array( '2026-12-31 12:00', '2027-01-01 02:23', 'tonight' ),
			array( '2027-03-13 12:00', '2027-03-14 04:23', 'tonight' ),
			array( '2027-11-07 00:10', '2027-11-08 00:09', 'tomorrow' ),
		) as $one ) {
			same( 'next: at ' . $one[0] . ' in ' . $name, 'Next check: ' . $one[2] . ' at ' . substr( $one[1], 11 ) . '.', $say( $one[0], $one[1] ) );
		}
	}
	same( 'next: late', 'The next check starts now.', $say( '2027-01-07 02:24', '2027-01-07 02:23' ) );
	same( 'next: in a minute', 'The next check starts now.', $say( '2027-01-07 02:22', '2027-01-07 02:23' ) );
	same( 'next: soon', array( 'The next check starts in some minutes.', 'in some minutes' ), array( $say( '2027-01-07 02:03', '2027-01-07 02:23' ), GuardNgin_Schedule::day( $at( '2027-01-07 02:03' ) ) ) );
	same( 'next: soon, over midnight', 'The next check starts in some minutes.', $say( '2027-01-06 23:50', '2027-01-07 00:05' ) );
	$GLOBALS['zone'] = $zone;
	if ( null === $zone ) {
		unset( $GLOBALS['zone'] );
	}
	// The dashboard itself goes by the clock: two days and more away, so that the day has its name at every hour.
	$far = time() + 3 * DAY_IN_SECONDS;
	$GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] = $far;
	$html = gn_board();
	same( 'next: it stands at the top, beside the last check, and nowhere else', array( 1, 1, 0 ), array( preg_match( '~<h1[^>]*>All caught up!</h1><p>Last check today at \d\d:\d\d\. Next check: on ' . gmdate( 'l \a\t H:i', $far ) . '\.</p>~', $html ), substr_count( $html, 'Next check' ), substr_count( $html, 'by itself every night' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
	$GLOBALS['cron'] = $keep;
} );

group( 'look: the timer does not run, so no check comes', static function () { // lane at-once
	$S     = 'GuardNgin_Schedule';
	$C     = 'GuardNgin_Clock';
	$keep  = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : array();
	$title = 'GuardNgin has not checked this website since ';
	$begin = static function ( $days, $last, $seen = 600 ) use ( $C ) {
		foreach ( array( GuardNgin_Runner::HISTORY, GuardNgin_Results::ROUND, $C::LAST ) as $name ) {
			delete_option( $name );
		}
		$GLOBALS['cron'] = array( $C::HOOK => time() - (int) ( $days * DAY_IN_SECONDS ) );
		update_option( $C::LAST, array_filter( array( 'daily' => $last ? time() - $last * DAY_IN_SECONDS : 0, 'late' => $seen ? time() - $seen : 0 ) ) );
	};
	$board = static function () {
		$t = 'GuardNgin_Tools';
		return gn_board( $t::item( 'errors-timer', 'ask', 'The timer of WordPress is late: 9 days' ) );
	};
	$begin( 3, 4 );
	$html = $board();
	$day  = wp_date( 'j F Y', time() - 4 * DAY_IN_SECONDS );
	same( 'late: one point, under "Needs you now", and errors-timer is not beside it', array( 1, 1, 0 ), array( preg_match( '~>Needs you now<.*' . $title . $day . '~s', $html ), substr_count( $html, '>1 thing to do</h1>' ), substr_count( $html, 'Jobs that should run by themselves' ) ) );
	same( 'late: what it means, and the step', array( true, true ), array( false !== strpos( $html, 'The timer of this website does not run, so nothing is checked, repaired or updated.' ), false !== strpos( $html, 'Need help?' ) ) );
	same( 'late: its row', array( true, true, 'Press **Need help?** and tell us.' ), array( GuardNgin_Words::look( 'errors-timer-late', $title . $day )['known'], GuardNgin_Words::look( 'errors-timer-late', $title . $day )['now'], GuardNgin_Words::look( 'errors-timer-late', $title . $day )['steps'][0]['text'] ) );
	same( 'late: nothing technical for the owner', 0, preg_match( '~DISABLE_WP_CRON|wp-cron~', $html ) );
	same( 'late: the line at the top', array( 1, 0 ), array( substr_count( $html, 'The next check is late: the timer of this website does not run.' ), substr_count( $html, 'starts now' ) ) );
	same( 'late: the technical part for the team', 'Ask the hosting company for a cron job that opens wp-cron.php of this website every 15 minutes.', $S::late()['team'] );
	same( 'late: it is not kept in the results', false, strpos( serialize( get_option( GuardNgin_Runner::RESULTS ) ), 'errors-timer-late' ) );
	$GLOBALS['cron'][ $C::HOOK ] = time() + 3600;
	same( 'late: the timer runs again, it is gone', 0, substr_count( $board(), $title ) );
	$begin( 1.9, 4 );
	same( 'late: not before two days', array( null, 'The next check starts now.' ), array( $S::late(), $S::words() ) );
	$begin( 3, 4, 0 );
	same( 'late: nobody visited the website, and this visit wakes the timer', array( null, 'The next check starts now.', true ), array( $S::late(), $S::words(), $C::last( 'late' ) >= time() - 5 ) );
	same( 'late: five minutes later it is true', $title . $day, $S::late( time() + 400 )['title'] );
	$begin( 3, 4, 20 * DAY_IN_SECONDS );
	same( 'late: the note of another time does not count', null, $S::late() );
	$begin( 3, 0 );
	same( 'late: there was never a check', $title . wp_date( 'j F Y', time() - 3 * DAY_IN_SECONDS ), $S::late()['title'] );
	$begin( 0, 0 );
	same( 'late: GuardNgin has just come', null, $S::late() );
	$begin( 3, 4 );
	update_option( GuardNgin_Runner::HISTORY, array( array( 'time' => time() - 3600, 'kind' => '', 'counts' => array(), 'problems' => array(), 'new' => array(), 'solved' => array() ) ) );
	same( 'late: a person has checked it, then only the line at the top says it', array( null, $S::DEAF ), array( $S::late(), $S::words() ) );
	$begin( 3, 4 );
	update_option( GuardNgin_Results::ROUND, array( 'kind' => 'weekly', 'started' => time() - 60, 'on' => time() - 10, 'stage' => 'check', 'todo' => array( 'php' ), 'again' => array() ) );
	same( 'late: a round is at work', null, $S::late() );
	delete_option( GuardNgin_Results::ROUND );
	delete_option( GuardNgin_Runner::HISTORY );
	delete_option( GuardNgin_Runner::RESULTS );
	delete_option( $C::LAST );
	$GLOBALS['cron'] = $keep;
} );

// lane law.
group( 'look: company details and privacy', static function () {
	$t    = 'GuardNgin_Tools';
	$say  = static function ( $html ) {
		preg_match( '~data-key="area-law".*?<span class="gn-is[^"]*">.*?<span>(.*?)</span>.*?<p class="gn-about-area">Checked [^.]*\. ?(.*?)</p>~s', $html, $m );
		return array( isset( $m[1] ) ? $m[1] : '', isset( $m[2] ) ? $m[2] : '', gn_good( $html ) ); // join 160
	};
	// A policy that is a PDF: nobody may read that there is none.
	$html = gn_board( $t::item( 'law-policy', 'info', 'The privacy policy is no page of this website', 'The link goes to a file.' ) + array( 'unknown' => 'never' ) );
	same( 'law: a policy that is a file', array( 'Good, 1 not checked', 'The privacy policy is a file or on another website, so GuardNgin has not read it.', GN_N - 1 ), $say( $html ) );
	same( 'law: nothing says that there is no policy', 0, preg_match( '~has no privacy policy|not found~', $html ) );
	// Another country: nothing was looked at, so it is not fine, and it is no work.
	$html = gn_board( $t::item( 'law-country', 'info', 'Company details and privacy: not looked at, GuardNgin knows only the rules of Malaysia', 'x' ) + array( 'unknown' => 'never', 'whole' => true, 'answer' => 'country' ) );
	same( 'law: another country', array( 'Not looked at', 'Company details and privacy were not looked at: GuardNgin knows only the rules of Malaysia.', GN_N - 1 ), $say( $html ) );
	same( 'law: another country is no work, and has no check mark', array( 0, 1 ), array( substr_count( $html, 'To do' ), preg_match( '~data-key="area-law"[^>]*><summary>(?:(?!</summary>).)*?<span class="gn-is gn-is-open">~', $html ) ) );
	// Not the website itself: a person can say that it is.
	$door = array( 'unknown' => 'try', 'answer' => 'anyway', 'doors' => array( 'a', 'b' ) );
	$html = gn_board( $t::item( 'law-door', 'info', 'Pages that do not look like the website itself: 2', 'x' ) + $door );
	same( 'law: look at it anyway', array( 1, 1, 0 ), array( preg_match( '~<button[^>]*data-do="law"[^>]*>Look at it anyway<~', $html ), substr_count( $html, 'data-key="' . md5( 'a,b' ) . '"' ), substr_count( $html, '1 thing to do' ) ) );
	$html = gn_board( $t::item( 'law-door', 'info', 'Pages that do not look like the website itself: 2', 'x' ) + $door + array( 'since' => time() - 9 * DAY_IN_SECONDS ) );
	same( 'law: after a week it is for a person, with the same button', array( true, 2 ), array( false !== strpos( $html, '1 thing to do' ), substr_count( $html, '>Look at it anyway<' ) ) );
	$html = gn_board( $t::item( 'law-door', 'info', 'Looked at anyway, although it does not look like the website itself: 1', 'x' ) + array( 'answer' => 'anyway', 'looked' => time() ) );
	same( 'law: and it can be taken back', array( 1, 1 ), array( preg_match( '~<button[^>]*data-to="again"[^>]*>Look at this again<~', $html ), substr_count( $html, 'All caught up!' ) ) );
	$html = gn_board( $t::item( 'law-forms', 'ask', 'Forms where no word about privacy was found: 2', 'x' ) + array( 'sum' => 'x' ) );
	same( 'law: the reason has no names', 1, preg_match( '~data-text="[^"]*No names of people~', $html ) );
	same( 'law: "all right" is there, and it takes the place of "Ignore"', array( 1, 0 ), array( preg_match( '~data-do="law"[^>]*>Looked at, all right<~', $html ), substr_count( $html, 'data-do="ignore"' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );
