<?php
/**
 * Tests of small points that were a warning without a reason: folders of the hosting company, proofs of a domain, the privacy page.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/checks/housekeeping.php';
require_once GUARDNGIN_DIR . 'includes/checks/files.php';
require_once GUARDNGIN_DIR . 'includes/checks/settings.php';

if ( ! function_exists( 'get_post_status' ) ) {
	/** Pages that are published. */
	function get_post_status( $id ) {
		return isset( $GLOBALS['proofs_pages'][ $id ] ) ? 'publish' : false;
	}
}

group( 'calm: folders of the hosting company', static function () {
	$up = dirname( untrailingslashit( ABSPATH ) );
	same( 'home: these tests stand in no public_html', '', GuardNgin_Tidy::home() );
	$names = GuardNgin_Check_Housekeeping::HOSTING;
	same( 'home: the known ones', array( true, true, false ), array( in_array( 'lscmData', $names, true ), in_array( 'softaculous_backups', $names, true ), in_array( 'site-old', $names, true ) ) );
	unset( $up );
} );

group( 'calm: how many backups', static function () {
	require_once GUARDNGIN_DIR . 'includes/checks/backup.php';
	$was  = $GLOBALS['options'];
	$list = array();
	foreach ( array( '2026-12-31', '2026-12-24', '2026-12-17' ) as $day ) {
		$list[ strtotime( "$day 12:00:00 UTC" ) ] = array( 'db' => 'x', 'plugins' => 'x', 'themes' => 'x', 'uploads' => 'x', 'others' => 'x', 'service' => array( 'googledrive' ) );
	}
	$look = static function ( $list ) {
		$GLOBALS['options'] = array( 'active_plugins' => array( 'updraftplus/updraftplus.php' ), 'updraft_backup_history' => $list, 'updraft_retain' => 4, 'updraft_retain_db' => 4, 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly' );
		return array_column( GuardNgin_Check_Backup::run(), null, 'id' )['backup-number'];
	};
	$dir = GuardNgin_Tools::updraft_dir(); // Their files are here. In Google Drive alone nobody has seen them, see test-true.php.
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( "$dir/x", 'x' );
	$i = $look( $list );
	unlink( "$dir/x" );
	same( 'backups: one number, and the days', array( 'ok', 'Complete backups: 3', 'Of 31 December 2026, 24 December 2026, 17 December 2026.' ), array( $i['status'], $i['title'], $i['detail'] ) );
	same( 'backups: the setting is for our team', 'UpdraftPlus is set to keep 4 of the files and 4 of the database.', $i['team'] );
	same( 'backups: not one of them', array( 'info', 'Complete backups: 0', '' ), array( ( $i = $look( array() ) )['status'], $i['title'], $i['detail'] ) );
	$GLOBALS['options'] = $was;
} );

group( 'calm: proofs of a domain', static function () {
	$look = static function () {
		$out = array();
		foreach ( GuardNgin_Check_Files::open_files( new GuardNgin_Job() ) as $i ) {
			$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ' | ' . $i['detail'];
		}
		return $out;
	};
	$files = array(
		'ms12345678.txt'                               => 'ms12345678',
		'google0123456789abcdef.html'                  => 'google-site-verification: google0123456789abcdef.html',
		'BingSiteAuth.xml'                             => '<?xml version="1.0"?><users><user>ABC</user></users>',
		'yandex_0123456789abcdef.html'                 => '<html>Verification: 0123456789abcdef</html>',
		'apple-developer-merchantid-domain-association' => str_repeat( '7B22', 2200 ),
		'0123456789abcdef0123456789abcdef.txt'         => '0123456789abcdef0123456789abcdef',
	);
	$put   = static function ( $files ) {
		foreach ( $files as $name => $text ) {
			null === $text ? unlink( ABSPATH . $name ) : file_put_contents( ABSPATH . $name, $text );
		}
	};
	$was = $look();
	$put( $files );
	$is = $look();
	same( 'proof: named, and good', array( 0, 1, 1 ), array( strpos( $is['files-public-proof'], 'ok Proofs that the domain is yours: 6' ), preg_match( '~ms12345678\.txt \(Microsoft 365\)~', $is['files-public-proof'] ), preg_match( '~BingSiteAuth\.xml \(Bing\)~', $is['files-public-proof'] ) ) );
	same( 'proof: not among the unknown ones', isset( $was['files-public-other'] ) ? $was['files-public-other'] : null, isset( $is['files-public-other'] ) ? $is['files-public-other'] : null );
	// The name alone proves nothing.
	$put( array( 'google0123456789abcdef.html' => '<html>Buy pills', 'ms12345678.txt' => '<?php eval( 1 );', 'yandex_0123456789abcdef.html' => str_repeat( 'x', 30000 ), '0123456789abcdef0123456789abcdef.txt' => 'other' ) );
	$is = $look();
	same( 'proof: another text under such a name', array( 0, 1, 1, 1, 1 ), array( strpos( $is['files-public-proof'], 'ok Proofs that the domain is yours: 2' ), preg_match( '~google0123~', $is['files-public-other'] ), preg_match( '~ms12345678~', $is['files-public-other'] ), preg_match( '~yandex_~', $is['files-public-other'] ), preg_match( '~0123456789abcdef0123456789abcdef\.txt~', $is['files-public-other'] ) ) );
	$put( array_fill_keys( array_keys( $files ), null ) );
	same( 'proof: nothing there, no line', false, isset( $look()['files-public-proof'] ) );
} );

group( 'calm: is this the privacy page', static function () {
	foreach ( array(
		array( 'Privacy Policy', 'privacy-policy' ), array( 'PRIVACY POLICY', 'x' ), array( 'Our Privacy Notice', 'x' ), array( 'Privacy', 'x' ), array( 'Privacy &amp; Cookie Policy', 'x' ), array( 'Privacy Policy | Example Clinic', 'x' ), array( 'Privacy Policy - Example Clinic', 'x' ),
		array( 'Personal Data Protection Notice', 'x' ), array( 'Personal Data Protection Act (PDPA) Notice', 'x' ), array( 'PDPA Notice', 'x' ), array( 'Dasar Privasi', 'x' ), array( 'Notis Perlindungan Data Peribadi', 'x' ),
		array( '隐私政策', 'x' ), array( '隱私權政策', 'x' ), array( '私隱政策', 'x' ), array( '个人资料保护声明', 'x' ), array( 'Legal', 'privacy-policy' ), array( 'Legal', 'privacy-policy-2' ),
	) as $p ) {
		same( "privacy: $p[0] ($p[1])", true, GuardNgin_Privacy::is_it( $p[0], $p[1] ) );
	}
	foreach ( array(
		array( 'Privacy screens for your office', 'privacy-screens' ), array( 'Private rooms', 'x' ), array( 'Why privacy matters', 'x' ), array( 'Terms and Conditions', 'privacy-policy' ), array( 'Refund Policy', 'refund-policy' ), array( 'Data Protection Services', 'x' ), array( 'Cookie Policy', 'cookie-policy' ), array( '服务条款', 'x' ), array( '隐私保护玻璃', 'x' ), array( '', 'x' ),
	) as $p ) {
		same( "not privacy: $p[0] ($p[1])", false, GuardNgin_Privacy::is_it( $p[0], $p[1] ) );
	}
} );

/** The published pages of these tests. */
class Proofs_Db {
	public $posts = 'wp_posts';
	public $rows  = array();
	public function prepare( $q ) {
		return $q;
	}
	public function get_results() {
		return $this->rows;
	}
}

/** A website with these pages, the first one has the number 40. */
function proofs_site( ...$pages ) {
	$GLOBALS['wpdb']       = new Proofs_Db();
	$GLOBALS['proofs_pages'] = array();
	foreach ( $pages as $n => $title ) {
		$GLOBALS['wpdb']->rows[]                     = (object) array( 'ID' => 40 + $n, 'post_title' => $title, 'post_name' => 'p' . $n );
		$GLOBALS['proofs_pages'][ 40 + $n ]            = 1;
		$GLOBALS['http'][ get_permalink( 40 + $n ) ] = array( 200, '' );
	}
}

group( 'calm: the privacy page is chosen', static function () {
	$F    = 'GuardNgin_Fixes';
	$db   = $GLOBALS['wpdb'];
	$rows = 'proofs_site';

	$GLOBALS['server'] = null; // Here $GLOBALS['http'] answers.
	$log  = get_option( $F::LOG );
	delete_option( $F::LOG );
	delete_option( $F::OFF );
	$rows( 'About us', 'Contact' );
	same( 'choose: none there', null, GuardNgin_Privacy::item() );
	$rows( 'About us', 'Privacy Policy', 'Dasar Privasi' );
	$i = GuardNgin_Privacy::item();
	same( 'choose: two, nobody chooses, and it is only information', array( 'info', '', 'Privacy policy pages, and none is chosen in the settings: 2' ), array( $i['status'], $i['fix'], $i['title'] ) );
	same( 'choose: two, also not by the button', array( false, false ), array( $F::apply( 'privacy-page', 'automatic' )['ok'], get_option( 'wp_page_for_privacy_policy' ) ) );
	delete_option( $F::OFF );
	$rows( 'About us', 'Privacy Policy' );
	$i = GuardNgin_Privacy::item();
	same( 'choose: one', array( 'fix', 'privacy-page' ), array( $i['status'], $i['fix'] ) );
	$GLOBALS['http'][ get_permalink( 41 ) ] = array( 404, '' );
	same( 'choose: the page does not open', array( false, false ), array( $F::apply( 'privacy-page', 'automatic' )['ok'], get_option( 'wp_page_for_privacy_policy' ) ) );
	delete_option( $F::OFF );
	$GLOBALS['http'][ get_permalink( 41 ) ] = array( 200, '' );
	$r = $F::apply( 'privacy-page', 'automatic' );
	same( 'choose: done, and what it means is said', array( true, '41', 1, 1 ), array( $r['ok'], (string) get_option( 'wp_page_for_privacy_policy' ), preg_match( '~"Privacy Policy" is the privacy policy page~', $r['message'] ), preg_match( '~only administrators~', $r['message'] ) ) );
	same( 'choose: a published page is chosen, nothing is changed', false, $F::apply( 'privacy-page', 'automatic' )['ok'] );
	delete_option( $F::OFF );
	$all = $F::log();
	foreach ( $all as $l ) {
		$r = $l['ok'] ? $F::undo( $l['key'] ) : $r;
	}
	same( 'choose: undone', array( true, '' ), array( $r['ok'], (string) get_option( 'wp_page_for_privacy_policy' ) ) );
	$i = GuardNgin_Privacy::item();
	same( 'choose: taken back is no question any more', array( 'info', '' ), array( $i['status'], $i['fix'] ) );
	foreach ( array( $F::OFF, $F::LOG, 'wp_page_for_privacy_policy' ) as $name ) {
		delete_option( $name );
	}
	$log ? update_option( $F::LOG, $log ) : null;
	unset( $GLOBALS['proofs_pages'] );
	$GLOBALS['wpdb'] = $db;
} );
