<?php
/**
 * Tests of the kind: a point that is quiet in wp-admin must have a bad case that is not.
 *
 * Version 1.4.1 took points out of "To do" that a person in wp-admin cannot solve. The question for each of them: can an enquiry,
 * an order, money or the backup get lost while this is quiet? Then another point says that harm, and it stands under "To do" or
 * "Needs you now". The table says which one, and the cases are made by the real checks where that is possible.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

defined( 'OVER_FAR' ) || define( 'OVER_FAR', '/srv/site/wp-content/plugins/club/a.php' );
// This part alone: only the helpers of the other parts.
foreach ( array( 'look' => array( 'gn_board', 'gn_titles' ), 'where' => array( 'points', 'placed' ), 'over' => array( 'over_look', 'over_error' ) ) as $guardngin_part => $guardngin_names ) {
	foreach ( $guardngin_names as $guardngin_name ) {
		if ( ! function_exists( $guardngin_name ) && preg_match( '~^function ' . $guardngin_name . '\(.*?^}~ms', file_get_contents( __DIR__ . "/test-$guardngin_part.php" ), $guardngin_m ) ) {
			eval( $guardngin_m[0] ); // phpcs:ignore Squiz.PHP.Eval -- a function of our own tests.
		}
	}
}

/**
 * Every point that is quiet => the bad case that is not, see loud_cases(). "none: reason" = nothing can get lost by it.
 * A new quiet point needs a line here.
 */
const GN_LOUD = array(
	// The website stops, or a part of it.
	'php-version'              => 'visitors get an error',
	'php-values'               => 'a backup without all parts',
	'php-display-errors'       => 'visitors get an error',
	'php-log-errors'           => 'visitors get an error',
	'php-modules'              => 'visitors get an error',
	'php-xdebug'               => 'pages without an answer',
	'updates-need-php'         => 'a known hole',
	'updates-need-wordpress'   => 'a known hole',
	'updates-core'             => 'a known hole',
	'updates-themes'           => 'a known hole',
	'updates-itself'           => 'visitors get an error',
	'updates-unknown'          => 'a known hole',
	'updates-old'              => 'a known hole',
	'updates-old-unasked'      => 'a known hole',
	'updates-closed-*'         => 'a known hole',
	'updates-holes-unasked'    => 'a known hole',
	'updates-inactive'         => 'a known hole',
	'updates-goes-*'           => 'a known hole', // lane 156
	'updates-goes-weekly'      => 'a backup without all parts', // lane 156
	'updates-goes-backup'      => 'a backup without all parts', // lane 156
	'updates-not-needed'       => 'a known hole',
	'updates-extra-themes'     => 'a known hole',
	'errors-php'               => 'members get an error',
	'errors-php-now'           => 'visitors get an error',
	'errors-debug-log'         => 'members get an error',
	'errors-timer-lost'        => 'the timer is late',
	'files-core-missing'       => 'visitors get an error',
	'files-core-cut'           => 'none: a second file with a cut-off name, nothing loads it',
	'files-owner'              => 'a known hole',
	'house-files-log'          => 'members get an error',
	'house-files-open'         => 'members get an error',
	'cache-works'              => 'pages without an answer',
	'cache-divi'               => 'the space is used up',
	'cache-rocket-real'        => 'a sign of a break-in',
	'cache-gallery-template'   => 'none: the pictures are there, they only stand still',
	'speed-compressed'         => 'pages without an answer',
	'speed-autoload'           => 'pages without an answer',
	'speed-rocket'             => 'pages without an answer',
	'speed-divi'               => 'pages without an answer',
	'speed-rocket-combine'     => 'the space is used up', // lane rocket-own
	'speed-rocket-sizes'       => 'none: the page only jumps a little while it loads', // lane rocket-own
	'speed-used-css'           => 'pages without an answer',
	'speed-answer'             => 'pages without an answer',
	// A stranger comes in: the signs of it need somebody now, everywhere.
	'php-prepend'              => 'a sign of a break-in',
	'security-hidden-admin'    => 'itself',
	'security-file-mods'       => 'a known hole',
	'security-debug'           => 'visitors get an error',
	'security-mu-plugins'      => 'a sign of a break-in',
	'security-php-opened'      => 'a sign of a break-in', // lane 155
	'files-uploads-opened'     => 'a sign of a break-in', // lane 155
	'security-dropins'         => 'a sign of a break-in',
	'security-headers'         => 'a sign of a break-in',
	'security-php-version'     => 'a sign of a break-in',
	'security-hsts'            => 'the certificate',
	'security-https-redirect'  => 'the certificate',
	'security-https-address'   => 'the certificate',
	'security-ssl'             => 'the certificate',
	'security-includes'        => 'a sign of a break-in',
	'security-odd-options'     => 'itself',
	'security-config-copy'     => 'a sign of a break-in',
	'security-config-mode'     => 'a sign of a break-in',
	'security-user-admin'      => 'a sign of a break-in',
	'security-subscribers'     => 'a sign of a break-in',
	'security-default-role'    => 'a sign of a break-in',
	'security-updraftcentral'  => 'a sign of a break-in',
	'security-file-edit'       => 'a sign of a break-in',
	'security-aios-on'         => 'a sign of a break-in',
	'security-aios-firewall'   => 'a sign of a break-in',
	'security-odd-content'     => 'itself',
	'security-php-look'        => 'none: one file with an empty line, and nothing else that is odd. With more it is a sign', // lane 155
	'email-sender'             => 'none: the emails go out as before. Without it they only show less well that they come from the own domain', // lane sender
	'hacked-no-keys'           => 'a sign of a break-in',
	'hacked-changed'           => 'itself',
	'hacked-spam'              => 'itself',
	'hacked-scripts'           => 'itself',
	'hacked-timers'            => 'itself',
	'hacked-google'            => 'itself',
	'hacked-sitemap'           => 'itself',
	'files-core-changed'       => 'itself',
	'files-core-extra'         => 'itself',
	'files-plugin-folders'     => 'itself',
	'files-plugins'            => 'itself',
	'files-parents'            => 'a sign of a break-in',
	'files-uploads-php'        => 'itself',
	'files-uploads-rule'       => 'a sign of a break-in',
	'files-cache-rule'         => 'a sign of a break-in',
	'files-cache-php'          => 'itself',
	'files-open-copies'        => 'itself',
	'files-rights'             => 'a sign of a break-in',
	'house-files-false'        => 'itself',
	// Pictures, old files and tables: they only take space.
	'pictures-new'             => 'none: visitors get the normal pictures',
	'pictures-rule'            => 'none: visitors get the normal pictures',
	'pictures-cdn'             => 'none: visitors get the normal pictures',
	'pictures-late'            => 'the timer is late',
	'pictures-timer'           => 'none: visitors get the normal pictures',
	'pictures-remade'          => 'none: visitors get the same pictures, only some pages are slower',
	'house-leftovers'          => 'the space is used up',
	'house-bk-pictures'        => 'the space is used up',
	'house-temp-backup'        => 'the space is used up',
	'house-home'               => 'the space is used up',
	'house-client-tables'      => 'none: GuardNgin deletes no table with data of visitors',
	'house-old-tables'         => 'the space is used up',
	'house-rows'               => 'the space is used up',
	'house-db-size'            => 'the space is used up',
	'house-files-backup'       => 'the space is used up',
	'house-visitor-files'      => 'none: the files stay, and GuardNgin deletes no file of a visitor',
	// Emails and enquiries.
	'email-dkim'               => 'emails land in Spam',
	'email-dmarc'              => 'emails land in Spam',
	'maillog-login'            => 'itself',
	'maillog-nobody'           => 'the email of a visitor without a receiver',
	'forms-test-*'             => 'a form gets an error', // Only the first test of Divi forms, see waits().
	'vault-old'                => 'none: they stay in the old plugin, and GuardNgin deletes none of them',
	// What pages say.
	'content-media'            => 'visitors see a missing file',
	'content-http'             => 'visitors see a missing file',
	'content-404'              => 'a link that leads nowhere',
	// lane missing
	'content-404-page'         => 'none: a picture or a link is missing on a page that opens. Enquiries have points of their own',
	'redirect-suggest'         => 'none: these addresses were not found before either, and a person can choose the page',
	'redirect-many'            => 'none: GuardNgin changed none of them, so visitors go the same way as before',
	'content-sitemap'          => 'hidden from Google',
	// 1.6.0: standard settings, cache plugins, and what the law asks for.
	'security-plugin'          => 'a sign of a break-in',
	'security-other'           => 'none: the other plugin protects the website, and it stays until the new one is on and tested', // lane security-switch.
	'security-ad-links'        => 'none: an enquiry can get lost, but only our team can change a campaign or the rule. So it is a point under "For Innovative Hub" (decided on 2027-01-01)',
	'standard-aios-list'       => 'a sign of a break-in',
	'standard-aios-apps'       => 'a sign of a break-in',
	'standard-aios-unlock'     => 'none: GuardNgin takes its own lock off at once, and until then only the login page can wait',
	'standard-aios-lock'       => 'none: all pages open, only the login page waits for some time',
	'standard-aios-ended'      => 'none: GuardNgin switches them off by itself', // lane score.
	'standard-aios-waiting'    => 'none: these accounts came although nobody can register, so mostly robots, and the team looks at them', // lane score.
	'standard-login-list'      => 'none: the login address works, only two plugins hide it',
	'standard-login-anyway'    => 'none: the login address works, only two plugins hide it',
	'standard-firewall-list'   => 'a sign of a break-in',
	'standard-firewall-files'  => 'a sign of a break-in',
	'standard-rocket-list'     => 'pages without an answer',
	'standard-rocket-css'      => 'pages without an answer',
	'standard-rocket-js'       => 'pages without an answer',
	'standard-rocket-look'     => 'visitors see a missing file',
	'law-number'               => 'none: it is about what the pages say',
	'law-company'              => 'none: it is about what the pages say',
	'law-policy'               => 'none: it is about what the pages say',
	'law-policy-language'      => 'none: it is about what the pages say',
	'law-policy-name'          => 'none: it is about what the pages say',
	'law-policy-parts'         => 'none: it is about what the pages say',
	'law-forms'                => 'none: it is about what the pages say',
	'law-tracking'             => 'none: it is about what the pages say',
	'law-shop'                 => 'none: it is about what the pages say',
	'law-shop-language'        => 'none: it is about what the pages say',
	// Only the owner can say it.
	'settings-waiting-comments' => 'none: WordPress keeps them, and shows the number in its menu',
	'settings-admin-email-waiting' => 'nobody confirms the new address',
	// lane redirect
	// lane backup
	'backup-damaged'           => 'a damaged backup', // lane whole: quiet when files are missing in it, as long as GuardNgin makes a new one.
	'backup-room'              => 'the last backup is too old',
	'backup-account'           => 'the last backup is too old',
	'backup-complete'          => 'the last backup is too old',
	'backup-incomplete'        => 'the last backup is too old',
	'backup-old-files'         => 'none: they only take space. When the backups do not fit because of it, backup-room says so',
	'redirect-list'            => 'none: the list could not be read once. The redirects themselves go on, and a page that is missing is content-404-page',
	'redirect-two'             => 'none: Redirection answers too, so every old address still leads to its page',
);

/**
 * The bad cases, as the real checks say them.
 *
 * @return array Name => array( item, group ).
 */
function loud_cases() {
	$t     = 'GuardNgin_Tools';
	$now   = 'Needs you now';
	$todo  = 'To do';
	$out   = array();
	$one   = static function ( $items, $id ) {
		$i = array_column( $items, null, 'id' );
		return isset( $i[ $id ] ) ? $i[ $id ] : null;
	};
	$raw   = static function ( $log, $pages = array() ) {
		over_look( $log, $pages );
		return $GLOBALS['over_items'];
	};
	$many  = '';
	for ( $n = 6; $n; $n-- ) {
		$many .= over_error( $n * 9 );
	}
	$out['visitors get an error']     = array( $one( $raw( over_error( 60 ), array( '' => 500 ) ), 'errors-php-now' ), $now );
	$out['a form gets an error']      = array( $one( $raw( over_error( 60 ), array( 'admin-ajax' => 500 ) ), 'errors-php-now' ), $now );
	$out['every member gets an error'] = array( $one( $raw( $many ), 'errors-php-now' ), $now );
	$out['members get an error']      = array( $one( $raw( over_error( 700 ) . over_error( 60 ) ), 'errors-php' ), $todo );
	$out['it comes back every day']   = array( $one( $raw( over_error( 52 * HOUR_IN_SECONDS ) . over_error( 28 * HOUR_IN_SECONDS ) ), 'errors-php' ), $todo );
	$out['it comes back every week']  = array( $one( $raw( over_error( 24 * DAY_IN_SECONDS ) . over_error( 17 * DAY_IN_SECONDS ) . over_error( 10 * DAY_IN_SECONDS ) ), 'errors-php' ), $todo );
	$out['a form of a visitor broke once'] = array( $one( $raw( over_error( 5 * DAY_IN_SECONDS, OVER_FAR, 'wp-admin/admin-ajax.php' ) ), 'errors-php' ), $todo );
	$out['the backup job stops']      = array( $one( $raw( over_error( 700, OVER_FAR, 'wp-cron.php' ) ), 'errors-php' ), $todo );

	// The old mailbox can be gone.
	GuardNgin_Runner::load( 'settings' );
	$GLOBALS['options']['new_admin_email'] = 'anna@example.org';
	loud_private( 'GuardNgin_Check_Settings', 'waiting' );
	$GLOBALS['options']['guardngin_waiting']['since'] -= 3 * DAY_IN_SECONDS;
	$out['nobody confirms the new address'] = array( loud_private( 'GuardNgin_Check_Settings', 'waiting' ), $todo );
	unset( $GLOBALS['options']['new_admin_email'], $GLOBALS['options']['guardngin_waiting'] );

	// The timer.
	$out['the timer is late'] = array( $one( array( $t::item( 'errors-timer', 'ask', 'The timer of WordPress is late: 3 days' ) ), 'errors-timer' ), $todo );

	// The backup.
	GuardNgin_Runner::load( 'backup' );
	$active                               = get_option( 'active_plugins' );
	$GLOBALS['options']['active_plugins'] = array();
	// GuardNgin installs UpdraftPlus by itself, but not when somebody has switched it off.
	$GLOBALS['options'][ GuardNgin_Standard_Timer::TIMES ] = array( 'updraftplus/updraftplus.php' => time() - DAY_IN_SECONDS );
	$out['no backup at all']              = array( $one( GuardNgin_Check_Backup::run(), 'backup-plugin' ), $todo );
	unset( $GLOBALS['options'][ GuardNgin_Standard_Timer::TIMES ] );
	$GLOBALS['options']['active_plugins'] = array( 'updraftplus/updraftplus.php' );
	$b                                    = GuardNgin_Check_Backup::run();
	$out['a backup without all parts']    = array( $one( $b, 'backup-complete' ), $todo );
	$out['nobody starts the backup']      = array( $one( $b, 'backup-schedule-database' ), $todo );
	// lane backup: GuardNgin has tried it for a week, and our team knows it since 8 days.
	$set                                  = array( 'nonce' => 'abcdef123456' );
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		$set[ $part ] = 'loud-' . $part . '.zip';
		is_dir( GuardNgin_Tools::updraft_dir() ) || mkdir( GuardNgin_Tools::updraft_dir(), 0777, true );
		file_put_contents( GuardNgin_Tools::updraft_dir() . '/' . $set[ $part ], 'x' );
	}
	$GLOBALS['options']['updraft_backup_history'] = array( time() - 16 * DAY_IN_SECONDS => $set );
	$out['the last backup is too old']    = array( $one( GuardNgin_Check_Backup::run(), 'backup-complete' ), $todo );
	array_map( 'unlink', glob( GuardNgin_Tools::updraft_dir() . '/loud-*' ) );
	unset( $GLOBALS['options']['updraft_backup_history'] );
	$GLOBALS['options']['active_plugins'] = $active;

	// The space.
	$n                              = array( 'left' => 0, 'done' => 2, 'all' => 4, 'copies' => 1, 'before' => 1000, 'after' => 400, 'disk' => 500 );
	$out['the space is nearly full'] = array( $one( GuardNgin_Check_Pictures::judge_progress( $n, array( 'stop' => 'space' ) ), 'pictures-space' ), $todo );
	$out['no new file can be saved'] = array( $one( GuardNgin_Check_Pictures::judge_progress( $n, array( 'stop' => 'folder' ) ), 'pictures-space' ), $todo );
	$out['the space is used up']     = array( $one( GuardNgin_Check_Pictures::judge_progress( array( 'all' => 2 ) + $n, array( 'stop' => '', 'used' => true ) ), 'pictures-space' ), $now );

	// A form without a receiver.
	foreach ( array( 'the receiver of a form is wrong' => array( 'mail.recipient', $now ), 'the sender of a form is wrong' => array( 'mail.sender', $now ), 'another mistake in a form' => array( 'mail.subject', $todo ), 'the second email of a form' => array( 'mail_2.recipient', $todo ) ) as $name => $row ) {
		Loud_Validator::$errors = array( $row[0] => array( array( 'message' => 'Invalid mailbox syntax is used.' ) ) );
		$out[ $name ]           = array( $one( loud_private( 'GuardNgin_Check_Forms', 'on_page', new WPCF7_ContactForm( 9, array( 'text a' ) ), 7 ), 'forms-config-9' ), $row[1] );
	}
	unset( WPCF7_ContactForm::$all[9] );

	// Email.
	GuardNgin_Runner::load( 'vault' );
	GuardNgin_Runner::load( 'maillog' );
	$fv            = isset( $GLOBALS['fv'] ) ? $GLOBALS['fv'] : null;
	$GLOBALS['fv'] = array( 'status' => array() );
	$s   = array( 'way' => 'website', 'since' => 1, 'tested' => time() - 3600, 'accepted' => 1, 'said' => '', 'said_at' => time() - 1800, 'free' => 0 );
	$way = static function ( $more, $may = null ) use ( $s ) {
		return loud_private( 'GuardNgin_Check_Vault', 'item', $more + $s, array( 'place' => 'Google Workspace', 'may' => $may ), false );
	};
	$out['the server refuses emails']        = array( $way( array( 'accepted' => 0 ) ), $now );
	$out['emails get lost']                  = array( $way( array( 'said' => 'nothing' ) ), $now );
	$out['the mail plugin cannot send']      = array( $way( array( 'way' => 'WP Mail SMTP', 'accepted' => 0 ) ), $now );
	$out['a plugin was added, and it fails'] = array( $way( array( 'way' => 'WP Mail SMTP', 'accepted' => 0, 'free' => time() - 9000 ) ), $now );
	$out['emails land in Spam']              = array( $way( array( 'said' => 'spam' ) ), $todo );
	$out['this server may not send']         = array( $way( array( 'tested' => 0 ), false ), $todo );
	$out['who may send is not said']         = array( $one( loud_dns( array( 'v=spf1 a mx' ) ), 'email-spf' ), $todo );
	$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array( array( 'time' => time() - 60, 'result' => 'failed (address refused)', 'to' => 'nobody', 'subject' => '' ) );
	$out['the email of a visitor without a receiver'] = array( $one( GuardNgin_Check_Maillog::run(), 'maillog' ), $todo );
	unset( $GLOBALS['options'][ GuardNgin_Maillog::OPTION ], $GLOBALS['fv'] );
	$fv ? $GLOBALS['fv'] = $fv : null;

	// These are tested in their own parts. Here only: where they stand.
	$out += array(
		'the emails go to another place' => array( $t::item( 'email-mx-changed', 'ask', 'The mail server of the domain has changed' ), $todo ),
		'the certificate'             => array( $t::item( 'security-ssl', 'ask', 'SSL is valid for 6 days' ) + array( 'now' => true ), $now ),
		'a damaged backup'            => array( $t::item( 'backup-damaged', 'ask', 'Damaged files in the newest backup: 2' ), $todo ),
		'a backup that cannot be opened' => array( $t::item( 'backup-opens', 'ask', 'Damaged files in the newest backup: 2' ), $todo ),
		'a backup with less in it'    => array( $t::item( 'backup-smaller', 'ask', 'The newest backup is much smaller than the one before' ), $todo ),
		'no schedule for the backup'  => array( $t::item( 'standard-updraft-list', 'ask', 'Settings of UpdraftPlus that are not as in the standard: 2', '', 'standard-updraft' ), $todo ),
		'customers wait for an approval' => array( $t::item( 'standard-aios-approval', 'ask', 'New customers must wait for an approval before they can log in', '', 'standard-aios-approval' ) + array( 'now' => true ), $now ),
		'a known hole'                => array( $t::item( 'updates-hole-plugin-some-gallery-2-1', 'ask', 'Known security hole: Some Gallery 2.0' ), $now ),
		'a sign of a break-in'        => array( $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ), $now ),
		'pages without an answer'     => array( $t::item( 'content-slow', 'ask', 'Pages that give no answer within 12 seconds: 2' ), $todo ),
		'visitors see a missing file' => array( $t::item( 'content-shown', 'ask', 'Visitors see a missing file: 2' ), $todo ),
		'a link that leads nowhere'   => array( $t::item( 'content-links', 'ask', 'Broken pages or links: 2' ), $todo ),
		'hidden from Google'          => array( $t::item( 'content-robots', 'ask', 'robots.txt closes the whole site for Google' ), $todo ),
		'forms stop with old keys'    => array( $t::item( 'security-aios-keys', 'ask', 'All-In-One Security makes new login keys every week, together with a page cache' ), $todo ),
		'a protection blocks forms'   => array( $t::item( 'security-aios-off', 'ask', 'All-In-One Security, better off: 2' ), $todo ),
		'two addresses'               => array( $t::item( 'settings-address', 'ask', 'Site address: https://a.test', 'WordPress address: https://a.test/wp. Both should be the same.' ), $todo ),
		'orders go to a wrong person' => array( $t::item( 'settings-admin-email', 'ask', 'The administration email has the same domain as the address for the form tests' ), $todo ),
		'the rules of the server are damaged' => array( $t::item( 'security-htaccess', 'ask', 'The file .htaccess could not be put back after a test' ), $todo ),
		'the rules of the pictures are damaged' => array( $t::item( 'files-htaccess', 'ask', 'uploads/.htaccess could not be put back after a test' ), $todo ),
		'the server looks for a file that is gone' => array( $t::item( 'php-prepend-missing', 'ask', 'PHP must load a file that does not exist' ), $todo ),
	);
	return $out;
}

/**
 * Call a function of a check that only the check itself calls.
 *
 * @param string $class  Class.
 * @param string $name   Function.
 * @param mixed  ...$with What it gets.
 * @return mixed
 */
function loud_private( $class, $name, ...$with ) {
	$f = new ReflectionMethod( $class, $name );
	PHP_VERSION_ID < 80100 ? $f->setAccessible( true ) : null;
	return $f->invoke( null, ...$with );
}

/**
 * The check of the email records, with these answers of the domain.
 *
 * @param array $spf TXT records.
 * @return array Items.
 */
function loud_dns( $spf ) {
	GuardNgin_Runner::load( 'email' );
	$job       = new GuardNgin_Job();
	$d         = preg_replace( '~^www\.~', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$job->data = array( 'dns' => array( "MX $d" => array( 'mail.' . $d ), "TXT $d" => $spf, "TXT _dmarc.$d" => array( 'v=DMARC1; p=none' ), "TXT default._domainkey.$d" => array( 'p=abc' ) ) );
	$seen      = get_option( GuardNgin_Check_Email::SEEN );
	$out       = GuardNgin_Check_Email::run( $job );
	$seen ? update_option( GuardNgin_Check_Email::SEEN, $seen ) : delete_option( GuardNgin_Check_Email::SEEN );
	return $out;
}

class_exists( 'WPCF7_ConfigValidator', false ) || class_alias( 'Loud_Validator', 'WPCF7_ConfigValidator' );

group( 'loud: every quiet point has a bad case that is not quiet', static function () {
	$quiet = array_merge( array_keys( GuardNgin_Tools::WHERE['ask'] ), ...array_values( GuardNgin_Tools::WHO ) );
	// A check can say it in its item too.
	foreach ( points() as $id => $calls ) {
		if ( preg_match( "~'who' => '(?:team|client)'~", $calls ) ) {
			$quiet[] = $id;
		}
	}
	$quiet[] = 'forms-test-*'; // Its id is made of pieces, so points() does not see it.
	$quiet = array_values( array_diff( array_unique( $quiet ), GuardNgin_Tools::LOUD, array( 'email-way' ) ) );
	same( 'loud: a quiet point without a line in GN_LOUD', array(), array_values( array_diff( $quiet, array_keys( GN_LOUD ) ) ) );
	same( 'loud: a line in GN_LOUD for a point that is not quiet', array(), array_values( array_diff( array_keys( GN_LOUD ), $quiet ) ) );
	same( 'loud: every one of LOUD is in WHERE', array(), array_values( array_diff( GuardNgin_Tools::LOUD, array_keys( GuardNgin_Tools::WHERE['ask'] ) ) ) );

	$cases = loud_cases();
	$rows  = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'];
	foreach ( GN_LOUD as $id => $case ) {
		if ( 'itself' === $case ) {
			// The words of the point itself: the first title that is a sign or urgent.
			$name  = rtrim( $id, '*' ) . ( '*' === substr( $id, -1 ) ? 'x' : '' );
			$title = '';
			foreach ( $rows as $row ) {
				$title = $title ? $title : ( in_array( $id, $row['ids'], true ) ? str_replace( array( '{n}', '{names}', '{name}' ), '2', $row['titles'][0] ) : '' );
			}
			$html = gn_board( GuardNgin_Tools::item( $name, 'ask', $title ) );
			same( "loud: $id itself", 1, count( gn_titles( $html, 'Needs you now' ) ) );
		} elseif ( 0 !== strpos( $case, 'none: ' ) ) {
			same( "loud: $id has a case that exists", true, isset( $cases[ $case ][0] ) );
		}
	}
	foreach ( $cases as $name => $case ) {
		list( $item, $group ) = $case;
		if ( ! $item ) {
			same( "loud: $name", 'a point', 'the check said nothing' );
			continue;
		}
		$html = gn_board( $item );
		same( "loud: $name", array( 'ask', 'you' === GuardNgin_Tools::who( $item ) || 'Needs you now' === $group, 1, 0 ), array( $item['status'], true, count( gn_titles( $html, $group ) ), count( gn_titles( $html, 'note' ) ) ) );
		// History, the command line and the portal see the same.
		same( "loud: $name, the event", 'Needs you now' === $group && 0 !== strpos( $item['id'], 'updates-hole' ), loud_private( 'GuardNgin_Runner', 'urgent', $item ) );
	}
} );

group( 'loud: and the good case is quiet', static function () {
	$t = 'GuardNgin_Tools';
	$w = static function ( $i ) {
		return array( $i['status'], $t = GuardNgin_Tools::who( $i ), ! empty( $i['now'] ) );
	};
	// A person saw that the emails arrive: a mistake in the record of the domain loses no enquiry.
	$i = array_column( loud_dns( array( 'v=spf1 a mx' ) ), null, 'id' )['email-spf'];
	same( 'spf: nobody knows if emails arrive', array( 'ask', 'you', false ), $w( $i ) );
	$GLOBALS['options'][ GuardNgin_Way::OPTION ] = array( 'way' => GuardNgin_Way::now(), 'since' => 1, 'tested' => time() - 900, 'accepted' => 1, 'said' => 'inbox', 'said_at' => time() - 600, 'free' => 0 );
	$i = array_column( loud_dns( array( 'v=spf1 a mx' ) ), null, 'id' )['email-spf'];
	same( 'spf: somebody saw them arrive', array( 'ask', 'team', false ), $w( $i ) );
	unset( $GLOBALS['options'][ GuardNgin_Way::OPTION ] );

	// The test was refused, and after it the email of a form went out.
	$s    = array( 'way' => 'website', 'since' => 1, 'tested' => time() - 3600, 'accepted' => 0, 'said' => '', 'said_at' => 0, 'free' => 0 );
	$dns  = array( 'place' => '', 'may' => null );
	$line = array( 'time' => time() - 60, 'result' => 'sent', 'to' => 'a***@example.com', 'subject' => '', 'form' => 'abc' );
	$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array( $line );
	same( 'email: refused, but it works again: not now', array( 'ask', 'you', false ), $w( loud_private( 'GuardNgin_Check_Vault', 'item', $s, $dns, false ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Maillog::OPTION ] );
	$added = loud_private( 'GuardNgin_Check_Vault', 'item', array( 'way' => 'WP Mail SMTP', 'tested' => 0, 'free' => time() - 9000 ) + $s, $dns, false );
	same( 'email: a plugin was added, nothing failed', array( 'ask', 'team', false ), $w( $added ) );
	same( 'email: the refused login has its own point', false, ! empty( loud_private( 'GuardNgin_Check_Vault', 'item', $s, $dns, true )['now'] ) );

	Loud_Validator::$errors = array( 'mail.recipient' => array( array( 'message' => 'Unsafe email config is used without sufficient protection.' ) ) );
	Loud_Validator::$codes  = array( 'mail.recipient unsafe_email_without_protection' );
	same( 'form: a receiver that a visitor types in is to do, not now', array( 'ask', 'you', false ), $w( array_column( loud_private( 'GuardNgin_Check_Forms', 'on_page', new WPCF7_ContactForm( 9, array( 'text a' ) ), 7 ), null, 'id' )['forms-config-9'] ) );
	Loud_Validator::$codes  = array();
	Loud_Validator::$errors = array();
	$i                      = array_column( loud_private( 'GuardNgin_Check_Forms', 'on_page', new WPCF7_ContactForm( 9, array( 'text a' ) ), 7 ), null, 'id' )['forms-config-9'];
	unset( WPCF7_ContactForm::$all[9] );
	same( 'form: settings are right', array( 'ok', '', false ), $w( $i ) );

	// A new address waits: some days are normal. Whose mailbox it is, stays unknown.
	$wait = static function () {
		return loud_private( 'GuardNgin_Check_Settings', 'waiting' );
	};
	same( 'address: none is waiting', null, $wait() );
	$GLOBALS['options']['new_admin_email'] = 'anna@example.org';
	$GLOBALS['options']['adminhash']       = array( 'hash' => 'abc', 'newemail' => 'anna@example.org' );
	same( 'address: it waits since now', array( 'ask', 'client', false ), $w( $wait() ) );
	$seen = $GLOBALS['options']['guardngin_waiting'];
	same( 'address: it is not kept', 0, substr_count( serialize( $seen ), 'anna' ) );
	$GLOBALS['options']['guardngin_waiting']['since'] = time() - 3 * DAY_IN_SECONDS + 60;
	same( 'address: almost three days', array( 'ask', 'client', false ), $w( $wait() ) );
	$GLOBALS['options']['guardngin_waiting']['since'] = time() - 5 * DAY_IN_SECONDS;
	$i = $wait();
	same( 'address: five days, and who has to do it', array( 'ask', 'you', false, 'Nobody has confirmed the new administration email for 5 days', 1 ), array_merge( $w( $i ), array( $i['title'], preg_match( '~^Whoever reads the emails of a\*\*\*@example\.org has the email of WordPress with the link\.~', $i['detail'] ) ) ) );
	$GLOBALS['options']['adminhash']['hash'] = 'def';
	same( 'address: typed in again, so the days start again', array( 'ask', 'client', false ), $w( $wait() ) );
	$GLOBALS['options']['guardngin_waiting']['since'] = time() + DAY_IN_SECONDS;
	$wait();
	same( 'address: a clock that was wrong', true, $GLOBALS['options']['guardngin_waiting']['since'] <= time() );
	$GLOBALS['options']['admin_email_was'] = get_option( 'admin_email' );
	$GLOBALS['options']['admin_email']     = 'anna@example.org';
	same( 'address: confirmed', array( null, false ), array( $wait(), isset( $GLOBALS['options']['guardngin_waiting'] ) ) );
	$GLOBALS['options']['admin_email'] = $GLOBALS['options']['admin_email_was'];
	unset( $GLOBALS['options']['admin_email_was'], $GLOBALS['options']['new_admin_email'], $GLOBALS['options']['adminhash'] );

	// now is not stronger than calm, and an unknown answer is no alarm.
	$now = array( 'now' => true );
	same( 'now: a point like any other', array( 1, 0 ), array( count( gn_titles( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 2' ) + $now ), 'Needs you now' ) ), count( gn_titles( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 2' ) + $now + array( 'calm' => true ) ), 'Needs you now' ) ) ) );
	// The days themselves are in test-https.php, with the real check.
	same( 'certificate: some weeks are for our team, the last one is not', array( array( 0, 1 ), array( 1, 0 ) ), array_map( static function ( $more ) use ( $t ) {
		$html = gn_board( $t::item( 'security-ssl', 'ask', 'SSL is valid for 6 days' ) + $more );
		return array( count( gn_titles( $html, 'Needs you now' ) ), count( gn_titles( $html, 'note' ) ) );
	}, array( array(), $now ) ) );
} );
