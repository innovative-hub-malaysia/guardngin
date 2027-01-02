<?php
/**
 * Tests of the rules in the checks.
 *
 * @package GuardNgin
 */

// Backup: the list alone proves nothing.
$dir = sys_get_temp_dir() . '/guardngin-tests-backup-' . getmypid();
@mkdir( $dir );
file_put_contents( "$dir/db.gz", '12345' );
file_put_contents( "$dir/up.zip", '1' );
file_put_contents( "$dir/up2.zip", '22' );
$b = array( 'db' => 'db.gz', 'db-size' => 5, 'uploads' => array( 'up.zip', 'up2.zip' ), 'uploads-size' => 1, 'uploads1-size' => 2 );
same( 'backup complete', true, GuardNgin_Check_Backup::one( $b, array( 'db', 'uploads' ), $dir )['complete'] );
same( 'backup part not made', 'themes missing', GuardNgin_Check_Backup::one( $b, array( 'db', 'themes' ), $dir )['why'] );
same( 'backup wrong size', false, GuardNgin_Check_Backup::one( array( 'uploads1-size' => 9 ) + $b, array( 'uploads' ), $dir )['complete'] );
same( 'backup file gone', 'db file not on the server', GuardNgin_Check_Backup::one( array( 'db' => 'gone.gz' ), array( 'db' ), $dir )['why'] );
same( 'backup only in the cloud', true, GuardNgin_Check_Backup::one( array( 'db' => 'gone.gz', 'service' => array( 'googledrive' ) ), array( 'db' ), $dir )['complete'] );
same( 'backup path cannot leave the folder', false, GuardNgin_Check_Backup::one( array( 'db' => '../../etc/hosts' ), array( 'db' ), $dir )['complete'] );
array_map( 'unlink', glob( "$dir/*" ) );
rmdir( $dir );

// PHP.
$good = array( 'version' => '8.3.14', 'memory_limit' => '256M', 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_execution_time' => '300', 'max_input_time' => '300', 'max_input_vars' => '5000', 'display_errors' => '', 'log_errors' => '1', 'zlib.output_compression' => '', 'modules' => array( 'imagick', 'opcache', 'igbinary', 'sodium' ), 'prepend' => '' );
$bad  = static function ( $change ) use ( $good ) {
	return implode( ',', array_column( array_filter( GuardNgin_Check_Php::judge( $change + $good ), static function ( $i ) {
		return 'ask' === $i['status'];
	} ), 'id' ) );
};
same( 'php good', '', $bad( array() ) );
same( 'php old', 'php-version', $bad( array( 'version' => '8.2.30' ) ) );
same( 'php newer than recommended: only information', array( '', 'info', 'PHP 8.5.0 is newer than the recommended version' ), array( $bad( array( 'version' => '8.5.0' ) ), GuardNgin_Check_Php::judge( array( 'version' => '8.5.0' ) + $good )[0]['status'], GuardNgin_Check_Php::judge( array( 'version' => '8.5.0' ) + $good )[0]['title'] ) );
same( 'php 8.4 fine', '', $bad( array( 'version' => '8.4.2' ) ) );
same( 'php no limit is fine', '', $bad( array( 'memory_limit' => '-1', 'max_execution_time' => '0', 'max_input_time' => '-1' ) ) );
same( 'php low: a notice, or GuardNgin raises it, see test-values.php', array( '', 'info' ), array( $bad( array( 'upload_max_filesize' => '64M' ) ), array_column( GuardNgin_Check_Php::judge( array( 'upload_max_filesize' => '64M' ) + $good ), 'status', 'id' )['php-values'] ) ); // lane memory: memory_limit is a point of its own, see test-memory.php.
same( 'php errors shown', 'php-display-errors', $bad( array( 'display_errors' => 'On' ) ) );
// The hosting company has switched off a function that asks for it: then nobody knows, and the check itself says nothing.
$off = static function ( $change ) use ( $good ) {
	return implode( ',', array_column( GuardNgin_Check_Php::judge( $change + $good ), 'id' ) );
};
$none = array_fill_keys( array( 'memory_limit', 'post_max_size', 'upload_max_filesize', 'max_execution_time', 'max_input_time', 'max_input_vars', 'display_errors', 'log_errors', 'zlib.output_compression', 'prepend' ), null );
same( 'php without ini_get: nothing is fine, nothing is wrong', 'php-version', $off( $none + array( 'modules' => array( 'imagick', 'igbinary', 'sodium' ), 'opcache' => null ) ) );
same( 'php without ini_get: a module that is missing is still missing', array( 'php-version,php-modules', 'PHP modules missing: imagick' ), array( $off( $none + array( 'modules' => array( 'igbinary', 'sodium' ), 'opcache' => null ) ), GuardNgin_Check_Php::judge( $none + array( 'modules' => array( 'igbinary', 'sodium' ), 'opcache' => null ) + $good )[1]['title'] ) );
same( 'php without the list of modules', 'php-version,php-values,php-display-errors,php-log-errors', $off( array( 'modules' => null, 'opcache' => null ) ) );
same( 'php: one value nobody knows, another one is too low', array( 'php-version,php-values,php-display-errors,php-log-errors,php-modules', 'php-version,php-display-errors,php-log-errors,php-modules' ), array( $off( array( 'post_max_size' => null, 'max_input_vars' => '1000' ) ), $off( array( 'post_max_size' => null ) ) ) );
same( 'php with opcache off', 'php-modules', $bad( array( 'modules' => array( 'imagick', 'igbinary', 'sodium' ), 'opcache' => '0' ) ) );
same( 'php module and prepend', 'php-modules,php-prepend', $bad( array( 'modules' => array( 'opcache' ), 'prepend' => '/x/waf.php' ) ) );

// Files.
$sums = array( 'wp-login.php' => 'a', 'wp-includes/class-wp-query.php' => 'b', 'readme.html' => 'c', 'wp-content/index.php' => 'd', 'wp-admin/admin.php' => 'e' );
$disk = array( 'wp-login.php' => 'a', 'wp-includes/class-wp-query.php' => 'X', 'wp-includes/class-wp-que' => 'z', 'wp-config.php' => 'q', 'wp-includes/evil.php' => 'v' );
$r    = array();
foreach ( $sums as $n => $sum ) {
	$r[ $n ] = GuardNgin_Check_Files::judge( $n, isset( $disk[ $n ] ) ? $disk[ $n ] : false, $sum );
}
same( 'files compare', array( 'wp-includes/class-wp-query.php' => 'changed', 'wp-content/index.php' => 'missing', 'wp-admin/admin.php' => 'missing' ), array_filter( $r ) );
same( 'files cut name', array( true, false, false ), array( GuardNgin_Check_Files::is_cut( 'wp-includes/class-wp-que', array_keys( $sums ) ), GuardNgin_Check_Files::is_cut( 'wp-includes/evil.php', array_keys( $sums ) ), GuardNgin_Check_Files::is_cut( 'wp-admin/class-wp-que', array_keys( $sums ) ) ) );
$tmp = sys_get_temp_dir() . '/guardngin-tests-index-' . getmypid();
@mkdir( $tmp );
// Harmless code only: the virus scanner of a hosting company cleans files with real hack code, also this one.
foreach ( array( '<?php // Silence is golden.' => true, "<?php\n/* x */\nexit;" => true, "<?php defined( 'ABSPATH' ) || exit;" => true, '<?php echo 1;' => false, '<?php /* */ include "x.ico";' => false, '' => true, "<?php\n// Silence.\n?>\n" => true, '<?php exit; ?>' => true, "<?php\nheader( 'HTTP/1.0 403 Forbidden' );\nexit;" => true, "<?php header( \$_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found', true, 404 );" => true, '<?php // ?><?php echo 1;' => false, "<?php // a\recho 1;" => false, "<?php // /*\necho 1; // */" => false, '/* <?php echo 1; ?> */' => false, '<?php #[A] fn() => 1; echo 1;' => false, '<?php header( a( 1 ) . " 404" );' => false, '<?php header( include "a" . 404 );' => false, /* join 1517 */ '<?php header( "HTTP/1.1 404 $a->b" );' => false, '<?php header( "$a[b] 404" );' => false, "<?php header( 'a' . __CLASS__ . ' 404' );" => false, '<?php header( "__a 404" );' => false, '<?php header( $_SERVER["SERVER_PROTOCOL"] . " 404 Not Found" );' => true, '<?php header( $a . " 404" );' => false, '<?php header( $a[0] . " 404" );' => false, '<?php header( $_SERVER["HTTP_X"] . " 404" );' => false, '<?php header( $_SERVER["SERVER_PROTOCOL"] . $a . " 404" );' => false, '<?php header( " 404" . $_SERVER["SERVER_PROTOCOL"] . $a );' => false, '<?php header( "HTTP/1.1 404 $a" );' => false, '<?php header( "HTTP/1.1 404", true, $a );' => false, '<?php header( $_SERVER[$a] . " 404" );' => false, "<?php header( 'Status: 404 Not Found' ); exit;" => true ) as $code => $want ) {
	file_put_contents( "$tmp/index.php", $code );
	same( "files silent: $code", $want, GuardNgin_Check_Files::silent( "$tmp/index.php" ) );
}
foreach ( array( '<?php __halt_compiler();{"a":1}' => true, '<?php echo 1; __halt_compiler();' => false, ' <?php __halt_compiler();' => false, /* lane security-switch: Sucuri */ "<?php exit(0); ?>\n{\"a\":1}" => true, "<?php\n// datastore=auditqueue;\n// created_on=1;\nexit(0);\n?>\n1:\"x\"" => true, "<?php\n// a ?><?php echo 1;\nexit(0);" => false, "<?php\n// a\necho 1; exit(0);" => false, "<?php /* a */ exit(0);" => false, "<?php exit( f() );" => false, "<?php exit(0) . f();" => false ) as $code => $want ) {
	file_put_contents( "$tmp/index.php", $code );
	same( "files inert: $code", $want, GuardNgin_Check_Files::inert( "$tmp/index.php" ) );
}
unlink( "$tmp/index.php" );
rmdir( $tmp );
foreach ( array( 'site.zip' => true, 'db.sql.gz' => true, 'wp-config.php.bak' => true, 'wp-config-old.txt' => true, 'wp-config.php' => false, 'wp-config-sample.php' => false, '.htaccess' => false, '.htaccess.bk' => true, 'info.php' => true, 'index.php' => false, 'robots.txt' => false, 'logo.png' => false ) as $name => $want ) {
	same( "files open copy $name", $want, GuardNgin_Check_Files::is_open_copy( $name ) );
}

// Security plugin.
$on = array();
foreach ( array_keys( GuardNgin_Check_Security::aios_on() ) as $k ) {
	$on[ 'aiowps_' . $k ] = '1';
}
same( 'aios all right', array( 'off' => array(), 'on' => array() ), GuardNgin_Check_Security::compare_aios( $on ) );
same( 'aios nothing set', count( GuardNgin_Check_Security::aios_on() ), count( GuardNgin_Check_Security::compare_aios( array() )['off'] ) );
// lane score: a plugin that GuardNgin does not know can make accounts, and then every customer waits.
same( 'aios: nobody is asked to let new accounts wait for an approval', false, isset( GuardNgin_Check_Security::aios_on()['enable_manual_registration_approval'] ) );
$k = key( GuardNgin_Check_Security::aios_off() );
same( 'aios one too many', 1, count( GuardNgin_Check_Security::compare_aios( $on + array( 'aiowps_' . $k => '1' ) )['on'] ) );

// Speed.
$rocket = array_map( static function ( $r ) {
	return $r[0];
}, GuardNgin_Check_Speed::rocket_rules() );
same( 'rocket right', array(), GuardNgin_Check_Speed::rocket_wrong( $rocket ) );
same( 'rocket combine', 1, count( GuardNgin_Check_Speed::rocket_wrong( array( 'minify_concatenate_js' => '1' ) + $rocket ) ) );
same( 'rocket unknown setting', array(), GuardNgin_Check_Speed::rocket_wrong( array() ) );
same( 'divi not saved = default on', 4, count( GuardNgin_Check_Speed::divi_on( array() ) ) );
same( 'divi off', array(), GuardNgin_Check_Speed::divi_on( array( 'divi_dynamic_css' => 'false', 'divi_critical_css' => 'false', 'divi_disable_emojis' => 'false', 'divi_google_fonts_inline' => 'false', 'divi_enable_jquery_body' => 'false' ) ) );

// Tables.
$t = GuardNgin_Check_Housekeeping::old_tables( array( 'ab_posts', 'ab_wfconfig', 'ab_cf7_vdata', 'ab_litespeed_url', 'ab_yoast_seo_links' ), 'ab_', array( 'wordpress-seo' ) );
same( 'old tables', array( 'ab_wfconfig' => array( 'rest', 'wordfence' ), 'ab_cf7_vdata' => array( 'data', 'advanced-cf7-db' ), 'ab_litespeed_url' => array( 'rest', 'litespeed-cache' ) ), $t );

// Email.
$g = '_spf.google.com';
foreach ( array( 'v=spf1 include:_spf.google.com ~all' => '', 'v=spf1 a mx include:_spf.google.com -all' => '', 'v=spf1 include:_spf.google.com ?all' => 'everybody', 'v=spf1 include:_spf.google.com +all' => 'everybody', 'v=spf1 include:_spf.google.com' => 'the end', 'v=spf1 +a +mx ~all' => 'the mailbox' ) as $spf => $want ) {
	$is = GuardNgin_Check_Email::judge_spf( array( $spf ), $g );
	same( "spf $spf", $want, $want ? substr( $is, 0, strlen( $want ) ) : $is );
}
same( 'spf none', 'no record', GuardNgin_Check_Email::judge_spf( array(), $g ) );
same( 'spf two', '2 records', substr( GuardNgin_Check_Email::judge_spf( array( 'v=spf1 ~all', 'v=spf1 -all' ), '' ), 0, 9 ) );
same( 'spf lookups', 'more than 10 lookups', GuardNgin_Check_Email::judge_spf( array( 'v=spf1 a mx ' . str_repeat( 'include:x.com ', 9 ) . '~all' ), '' ) );
same( 'mail provider', 'Google Workspace', GuardNgin_Check_Email::provider( array( 'aspmx.l.google.com' ) )['name'] );

// Forms.
$html = '<script src="/wp-includes/js/dist/hooks.min.js"></script><script src="/wp-includes/js/dist/i18n.min.js"></script><form class="wpcf7-form init"></form><script src="/wp-content/plugins/contact-form-7/includes/js/index.js"></script>';
same( 'form page right', '', GuardNgin_Check_Forms::page_problem( $html ) );
same( 'form missing', 'the form is not on the page', GuardNgin_Check_Forms::page_problem( '<p>[contact-form-7 id="1"]</p>' ) );
same( 'form scripts order', 'the scripts load in the wrong order', substr( GuardNgin_Check_Forms::page_problem( str_replace( array( 'dist/hooks', 'dist/i18n', 'dist/@' ), array( 'dist/@', 'dist/hooks', 'dist/i18n' ), $html ) ), 0, 35 ) );
same( 'form script combined', 'its script is combined', substr( GuardNgin_Check_Forms::page_problem( '<form class="wpcf7-form"></form><script src="/wp-content/cache/min/1/a.js">' ), 0, 22 ) );
same( 'whatsapp', array( '60123456789' ), GuardNgin_Check_Forms::numbers( '<a href="https://wa.me/60123456789?text=x"></a><a href="https://api.whatsapp.com/send?phone=60123456789"></a>' ) );
$tag = static function ( $type, $name, $values = array() ) {
	return new class( $type, $name, $values ) {
		public $type;
		public $basetype;
		public $name;
		public $values;
		public function __construct( $t, $n, $v ) {
			$this->type     = $t;
			$this->basetype = rtrim( $t, '*' );
			$this->name     = $n;
			$this->values   = $v;
		}
		public function get_option( $a, $b, $c ) {
			return false;
		}
	};
};
same( 'form fields', array( 'n' => 'IHTEST', 'e' => 'a@b.co', 's' => array( 'B' ), 'c' => 'IHTEST' ), GuardNgin_Check_Forms::fields( array( $tag( 'text*', 'n' ), $tag( 'email*', 'e' ), $tag( 'select*', 's', array( '', 'A', 'B' ) ), $tag( 'countrytext', 'c' ), $tag( 'submit', '' ), $tag( 'file', 'f' ) ), 'a@b.co' ) );
same( 'form needs a file', 'The form needs a file.', GuardNgin_Check_Forms::fields( array( $tag( 'file*', 'f' ) ), 'a@b.co' ) );

// Content.
same( 'files in a page', array( '2026/01/a b.jpg', 'x.png' ), GuardNgin_Check_Content::files_in( '[x src="https://www.example.com/wp-content/uploads/2026/01/a%20b.jpg"] url(/wp-content/uploads/x.png)', '/wp-content/uploads' ) );
$GLOBALS['uploads'] = ABSPATH . 'wp-content/uploads-copy';
$up = wp_get_upload_dir();
@mkdir( $up['basedir'] . '/2026', 0755, true );
foreach ( array( 'a b.jpg.webp', 'c.webp', 'd.pdf.webp' ) as $f ) {
	file_put_contents( $up['basedir'] . '/2026/' . $f, 'x' );
}
$gone = array( '2026/a b.jpg', '2026/c.png', '2026/d.pdf', '2026/e.jpg' );
$GLOBALS['http'][ $up['baseurl'] . '/2026/a%20b.jpg' ] = array( 200, '' );
same( 'only the WebP copy is left', array( '2026/a b.jpg', '2026/c.png' ), GuardNgin_Check_Content::only_copy( $gone ) );
same( 'asks like a browser', 'image/webp,*/*', $GLOBALS['last_args']['headers']['Accept'] );
$GLOBALS['http'][ $up['baseurl'] . '/2026/a%20b.jpg' ] = array( 404, '' );
same( 'the server does not send the copy: missing', array(), GuardNgin_Check_Content::only_copy( $gone ) );
$n = count( $GLOBALS['asked'] );
same( 'no copy: nothing asked', array( array(), $n ), array( GuardNgin_Check_Content::only_copy( array( '2026/e.jpg' ) ), count( $GLOBALS['asked'] ) ) );
unset( $GLOBALS['http'][ $up['baseurl'] . '/2026/a%20b.jpg' ] );
array_map( 'unlink', glob( $up['basedir'] . '/2026/*.webp' ) );
rmdir( $up['basedir'] . '/2026' );
rmdir( $up['basedir'] );
unset( $GLOBALS['uploads'] );
same( 'links', array( 'https://www.example.com/a/', 'https://www.example.com/b' ), GuardNgin_Check_Content::links_in( '<a href="/a/"></a><a href="https://www.example.com/b#x"></a><a href="https://other.com/"></a><a href="//cdn.com/x"></a><a href="tel:1"></a><a href="/wp-admin/x"></a>', 'www.example.com' ) );
foreach ( array( 'http://www.example.com/?p=1' => 'http://www.example.com', 'https://www.example.com/x/' => 'https://www.example.com', 'http://www.example.com:8080/x' => 'http://www.example.com:8080' ) as $from => $root ) {
	same( "links on $from", array( "$root/a/" ), GuardNgin_Check_Content::links_in( '<a href="/a/#respond"></a><a href="http://www.example.com:2083/panel"></a>', 'www.example.com', $from ) );
}
foreach ( array( '/wp-login.php' => true, '/.env' => true, '/old-product/' => false, '/about-us' => false, '/backup/' => true, '/403.shtml' => true, '/config.js' => true, '/apple-touch-icon.png' => true, '/images/banner4.jpg' => false, '/services/new-roof/' => false, '/wp-content/uploads/2026/a.jpg' => false, '/-/-/-/' => true, '/%20-%20/' => true, '//' => true, '/...' => true, '/' => false, '/2024/' => false, '/%E8%81%94/' => false, '/联/' => false ) as $u => $want ) {
	same( "scan $u", $want, GuardNgin_Redirects::is_scan( $u ) || GuardNgin_Redirects::is_guess( $u ) );
}
foreach ( array( 'Hello world!' => true, 'Test' => true, 'Test page 2' => true, 'Test for form' => true, 'Water Testing Services' => false, 'Latest news' => false, 'Test Equipment' => false ) as $title => $want ) {
	same( "test page $title", $want, GuardNgin_Check_Content::is_test( $title ) );
}

// Error log.
$now = strtotime( '2026-12-30 12:00:00 UTC' );
$log = "[30-Dec-2026 11:00:00 UTC] PHP Fatal error:  Allowed memory size of 1 bytes exhausted in " . ABSPATH . "x.php on line 1\n[30-Dec-2026 11:30:00 UTC] PHP Warning:  x\n[28-Dec-2026 11:00:00 Asia/Kuala_Lumpur] PHP Fatal error:  Uncaught Error in " . ABSPATH . "y.php\n[01-Dec-2026 11:00:00 UTC] PHP Fatal error:  old\n";
$r   = GuardNgin_Check_Errors::read( $log, $now );
same( 'error log', array( 1, 2, 1, 1798628400 ), array( $r['day'], $r['week'], $r['memory'], $r['last'] ) );
