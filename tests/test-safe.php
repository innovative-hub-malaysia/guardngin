<?php
/**
 * Folders of removed plugins that go by themselves, and the list of folders that never go.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'clean' ) as $gn_file ) {
	require_once $gn_file;
}

GuardNgin_Clean_List::$points = true;
$GLOBALS['main_site']         = true;

/** WP-Optimize is gone for 40 days, and its saved pages and logs are still here. */
function safe_site( $files = array(), $options = array() ) {
	clean_wordfence();
	$days = 40;
	$all  = $files + array(
		'cache/wpo-cache/index.php'                             => '',
		'cache/wpo-cache/.htaccess'                             => 'Deny from all',
		'cache/wpo-cache/www.example.com/index.php'             => '',
		'cache/wpo-cache/www.example.com/page/index.html'       => '<html>Page</html>',
		'cache/wpo-cache/www.example.com/page/index.html.gz'    => "\x1f\x8b\x00binary",
		'cache/wpo-cache/www.example.com/feed/index.rss-xml'    => '<rss/>',
		'uploads/wpo/logs/index.php'                            => "<?php\n// Silence is golden.\n",
		'uploads/wpo/logs/cron-1.log'                           => 'one line',
	);
	clean_site( $all, array(), $options + array( GuardNgin_Clean::SEEN => array( 'wp-optimize' => time() - $days * DAY_IN_SECONDS ) ) );
	foreach ( array_keys( $all ) as $file ) {
		touch( WP_CONTENT_DIR . '/' . $file, time() - ( $days + 10 ) * DAY_IN_SECONDS );
	}
	$db              = new Clean_Jobs();
	$db->tables      = array( 'ab_options' => 1, 'ab_posts' => 1 );
	$GLOBALS['wpdb'] = $db;
	return $db;
}

/** What is there: path => content. */
function safe_left( $dirs = array( 'cache/wpo-cache', 'uploads/wpo' ) ) {
	$out = array();
	foreach ( $dirs as $dir ) {
		$all = GuardNgin_Clean_Files::paths( WP_CONTENT_DIR . '/' . $dir );
		foreach ( is_dir( WP_CONTENT_DIR . '/' . $dir ) && is_array( $all ) ? $all : array() as $path => $is_dir ) {
			$out[ $dir . '/' . $path ] = $is_dir ? '/' : md5_file( WP_CONTENT_DIR . '/' . $dir . '/' . $path );
		}
	}
	return $out;
}

/** The point about a plugin. */
function safe_point( $slug = 'wp-optimize' ) {
	foreach ( GuardNgin_Clean_Look::gone( (object) array( 'data' => array() ) ) as $i ) {
		if ( 'house-gone-' . $slug === $i['id'] ) {
			return $i;
		}
	}
	return array( 'status' => 'none', 'fix' => '', 'detail' => '', 'title' => '' );
}

group( 'safe: the list of folders that never go', static function () {
	$l    = 'GuardNgin_Clean_List';
	$hits = array();
	foreach ( $l::all() as $slug => $p ) {
		foreach ( array_keys( isset( $p['folders'] ) ? $p['folders'] : array() ) as $path ) {
			$l::is_visitors( $path ) && $hits[] = "$slug $path";
		}
	}
	same( 'no folder of the clean-up is in it', array(), $hits );
	$here = array();
	foreach ( $l::all() as $p ) {
		$here = array_merge( $here, array_keys( isset( $p['folders'] ) ? $p['folders'] : array() ) );
	}
	same( 'what goes by itself is in the clean-up list, with a reason', array(), array_filter( array_keys( $l::SAFE ), static function ( $path ) use ( $here ) {
		return ! in_array( $path, $here, true ) || strlen( GuardNgin_Clean_List::SAFE[ $path ] ) < 20;
	} ) );
	// join 1517: #[ is no comment from PHP 8 on, so code can stand behind it.
	$silent = new ReflectionMethod( 'GuardNgin_Clean', 'is_silent' );
	PHP_VERSION_ID < 80100 && $silent->setAccessible( true );
	$file = sys_get_temp_dir() . '/guardngin-silent-' . getmypid() . '.php';
	foreach ( array( "<?php\n# Silence is golden.\n" => true, "<?php\n// Silence.\n?>" => true, '<?php #[A] fn() => 1; echo 1;' => false, "<?php\n# A.\n#[A] echo 1;" => false, "<?php # [A]\n" => true ) as $code => $want ) {
		file_put_contents( $file, $code );
		clearstatcache();
		same( "an empty index.php: $code", $want, $silent->invoke( null, $file ) );
	}
	unlink( $file );
	same( 'what can be a proof, or a person made, waits for a click', array(), array_intersect( array( 'wflogs', 'uploads/sucuri', 'w3tc-config', 'cache/autoptimize', 'litespeed', 'wphb-cache' ), array_keys( $l::SAFE ) ) );
	$no = static function ( $paths ) use ( $l ) {
		return array_values( array_filter( $paths, static function ( $path ) use ( $l ) {
			return ! $l::is_visitors( $path );
		} ) );
	};
	$tidy = array_map( static function ( $n ) {
		return 'uploads/' . $n;
	}, array_keys( GuardNgin_Tidy::FOLDERS ) );
	same( 'every folder with files of visitors that GuardNgin knows', array( true, array() ), array( count( $tidy ) > 4, $no( $tidy ) ) );
	same( 'forms, shops, members, backups, and the copies of GuardNgin', array(), $no( array( 'uploads/wpcf7_uploads', 'uploads/wpcf7-submissions', 'uploads/wp_dndcf7_uploads', 'uploads/gravity_forms', 'uploads/formidable', 'uploads/ninja-forms', 'uploads/forminator', 'uploads/fluentform', 'uploads/form-vault-files', 'uploads/form-vault-files/new', 'uploads/everest_forms_uploads', 'uploads/woocommerce_uploads', 'uploads/ultimatemember', 'uploads/job-manager-uploads', 'ai1wm-backups', 'updraft', 'uploads/backwpup-1a2b', 'uploads/ithemes-security', 'guardngin' ) ) );
	same( 'what is below it, around it, in other letters, or a way out', array(), $no( array( 'uploads/wpforms/abc/cv', 'uploads/elementor', 'uploads/Elementor/Forms', 'uploads/WPForms', 'x/wpforms/y', 'uploads/', 'uploads', '', '..', 'uploads/../wpforms', 'cache/../x' ) ) );
	same( 'control: these can go', array( 'uploads/wpo', 'cache/wpo-cache', 'uploads/smush', 'wphb-logs', 'uploads/wpo/logs', 'uploads/my-wpforms-x' ), $no( array( 'uploads/wpo', 'cache/wpo-cache', 'uploads/smush', 'wphb-logs', 'uploads/wpo/logs', 'uploads/my-wpforms-x' ) ) );
} );

group( 'safe: that list wins against every rule', static function () {
	safe_site( array( 'uploads/wpo/wpforms/cv.log' => 'I am a visitor' ) );
	same( 'a folder of a form in a folder that may go: all of it stays', 'files that visitors sent, or a backup, can be in it', GuardNgin_Clean::folder_stays( 'wp-optimize', 'uploads/wpo' ) );
	same( 'control: the other one goes', '', GuardNgin_Clean::folder_stays( 'wp-optimize', 'cache/wpo-cache' ) );
	$r = GuardNgin_Clean::start( 'wp-optimize', true );
	same( 'and by itself only the other one goes', array( true, false, true ), array( $r['ok'], is_dir( WP_CONTENT_DIR . '/cache/wpo-cache' ), is_file( WP_CONTENT_DIR . '/uploads/wpo/wpforms/cv.log' ) ) );
	clean_end();
} );

group( 'safe: names of files', static function () {
	$fits = static function ( $slug, $path, $files ) {
		return array_values( array_filter( $files, static function ( $f ) use ( $slug, $path ) {
			return GuardNgin_Clean_List::fits( GuardNgin_Clean_List::one( $slug )['folders'][ $path ], $f );
		} ) );
	};
	$sum = str_repeat( 'ab12', 8 );
	$bad = array( 'shell.php', 'a/x.php', 'index.php/x', 'a.html.php', 'cv.pdf', 'a/photo.jpg', 'dump.sql', 'backup.zip', 'a.phtml' );
	same( 'saved pages', array( 'index.php', 'h/index.php', '.htaccess', 'h/p/index.html', 'h/p/index-mobile.html.gz', 'h/index.rss-xml' ), $fits( 'wp-optimize', 'cache/wpo-cache', array_merge( array( 'index.php', 'h/index.php', '.htaccess', 'h/p/index.html', 'h/p/index-mobile.html.gz', 'h/index.rss-xml' ), $bad ) ) );
	same( 'logs of Smush', array( 'index.php', 'smush-debug.log', 'x/index.php' ), $fits( 'smush', 'uploads/smush', array_merge( array( 'index.php', 'smush-debug.log', 'x/index.php', 'notes.txt' ), $bad ) ) );
	same( 'the list of holes', array( "$sum/manifest.json", "$sum/core.json", 'index.php' ), $fits( 'really-simple', 'uploads/really-simple-ssl', array_merge( array( "$sum/manifest.json", "$sum/core.json", "$sum/other.json", 'core.json', 'index.php' ), $bad ) ) );
} );

group( 'safe: it goes by itself, and Undo', static function () {
	safe_site();
	$was = safe_left();
	$i   = safe_point();
	same( 'by day it says when, and why there is no button', array( 'info', '', 1 ), array( $i['status'], $i['fix'], preg_match( '~GuardNgin deletes it by itself at night, the next time it looks~', $i['detail'] ) ) );
	same( '... and the next night looks', array( true, true ), array( isset( $i['waits']['until'] ), isset( $i['waits']['until'] ) && $i['waits']['until'] <= time() ) );
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	for ( $h = -11; $h <= 12 && ! GuardNgin_Schedule::is_night(); $h++ ) {
		$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
	}
	GuardNgin_Runner::$timed = true;
	$i                       = safe_point();
	same( 'at night it goes, and it says which folders and why', array( 'fix', 'clean-wp-optimize', 1, 1, 0 ), array( $i['status'], $i['fix'], preg_match( '~GuardNgin deletes the folders wp-content/uploads/wpo and wp-content/cache/wpo-cache now, with a copy for 30 days\.~', $i['detail'] ), substr_count( $i['detail'], 'That is safe for wp-content/cache/wpo-cache: only saved pages are in it' ), substr_count( $i['detail'], 'settings and timed jobs' ) ) );
	$r = GuardNgin_Clean::start( 'wp-optimize', true );
	same( 'gone', array( true, array(), 1 ), array( $r['ok'], safe_left(), preg_match( '~: 2 folders\. The website was tested\.~', $r['message'] ) ) );
	$r = GuardNgin_Clean::undo( array( 'fix' => 'clean-wp-optimize', 'key' => 'k', 'new' => $r['new'] ) );
	same( 'Undo brings every byte back', array( true, $was ), array( $r['ok'], safe_left() ) );
	// Less than 30 days, or written later.
	safe_site();
	$GLOBALS['options'][ GuardNgin_Clean::SEEN ] = array( 'wp-optimize' => time() - 29 * DAY_IN_SECONDS );
	same( '29 days: the night after the last day looks', true, isset( safe_point()['waits']['until'] ) && abs( safe_point()['waits']['until'] - time() - DAY_IN_SECONDS ) < 5 );
	same( '29 days: it stays', array( 'info', false, $was ), array( safe_point()['status'], GuardNgin_Clean::start( 'wp-optimize', true )['ok'], safe_left() ) );
	safe_site();
	touch( WP_CONTENT_DIR . '/uploads/wpo/logs/cron-1.log', time() - DAY_IN_SECONDS );
	same( 'somebody wrote later: a person is asked', array( 'ask', false, $was ), array( safe_point()['status'], GuardNgin_Clean::start( 'wp-optimize', true )['ok'], safe_left() ) );
	// "I know" on the point about folders.
	safe_site( array(), array( 'guardngin_settings' => array( 'ignored' => array( 'house-leftovers' ) ) ) );
	same( 'a person said that folders stay', array( 'info', true ), array( safe_point()['status'], safe_left() === $was ) );
	GuardNgin_Clean::start( 'wp-optimize', true );
	same( 'and they do', $was, safe_left() );
	// The folder that can be a proof still waits for a click.
	$db          = clean_wordfence();
	$db->written = array( 'ab_wfhits' => time() - 50 * DAY_IN_SECONDS, 'ab_wfconfig' => time() - 50 * DAY_IN_SECONDS );
	$r           = GuardNgin_Clean::start( 'wordfence', true );
	same( 'wflogs stays', array( true, array( 'ips.php', 'rules.php' ) ), array( $r['ok'], clean_left()['folder'] ) );
	GuardNgin_Runner::$timed = false;
	$GLOBALS['zone']         = $zone;
	clean_end();
} );

group( 'safe: what stops it', static function () {
	$stays = static function ( $files, $do = null ) {
		safe_site( $files );
		$do && $do();
		$was = safe_left( array( 'cache/wpo-cache' ) );
		$why = GuardNgin_Clean::folder_stays( 'wp-optimize', 'cache/wpo-cache' );
		GuardNgin_Clean::start( 'wp-optimize', true );
		return array( $why, is_file( WP_CONTENT_DIR . '/cache/wpo-cache/www.example.com/page/index.html' ), safe_left( array( 'cache/wpo-cache' ) ) === $was );
	};
	$php = 'there is a PHP file in it that does something';
	same( 'an index.php that does something', array( $php, true, true ), $stays( array( 'cache/wpo-cache/a/index.php' => '<?php eval( $_POST["x"] );' ) ) );
	same( 'also behind a comment', array( $php, true, true ), $stays( array( 'cache/wpo-cache/a/index.php' => "<?php // Silence is golden.\nsystem( 'x' );" ) ) );
	same( 'also behind the end of PHP', array( $php, true, true ), $stays( array( 'cache/wpo-cache/a/index.php' => '<?php // x ?><?php system( "x" );' ) ) );
	same( 'also after a comment that looks closed', array( $php, true, true ), $stays( array( 'cache/wpo-cache/a/index.php' => "<?php /* a */ system( 'x' ); /* b */" ) ) );
	same( 'control: one that is silent', array( '', false, false ), $stays( array( 'cache/wpo-cache/a/index.php' => "<?php\n/* Nothing. */\n// Silence is golden.\n" ) ) );
	same( 'a file that the plugin does not write', array( 'there is a file in it that this plugin does not write', true, true ), $stays( array( 'cache/wpo-cache/cv.pdf' => 'x' ) ) );
	$out = ABSPATH . 'not-in-wp-content';
	is_dir( $out ) || mkdir( $out );
	file_put_contents( $out . '/index.html', 'mine' );
	$r = $stays( array(), static function () use ( $out ) {
		symlink( $out, WP_CONTENT_DIR . '/cache/wpo-cache/link' );
	} );
	same( 'a link that leads out', array( 'there is a link to another place in it', true, 'mine' ), array( $r[0], $r[1], file_get_contents( $out . '/index.html' ) ) );
	unlink( WP_CONTENT_DIR . '/cache/wpo-cache/link' );
	wipe( $out );
	clean_end();
} );

group( 'safe: killed, and written meanwhile', static function () {
	safe_site();
	$was = safe_left();
	foreach ( array( 'proved', 'copy', 'copied', 'folder away', 'compared', 'test', 'drop' ) as $place ) {
		safe_site();
		clean_kill( $place );
		GuardNgin_Clean::start( 'wp-optimize', true );
		GuardNgin_Clean::$pause = null;
		for ( $n = 0; $n < 9 && isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ); $n++ ) {
			GuardNgin_Clean::go();
		}
		$left = safe_left();
		same( "killed at '$place': all of it or nothing", true, array() === $left || $was === $left );
		same( "killed at '$place': nothing is left beside it", array(), (array) glob( WP_CONTENT_DIR . '/guardngin/clean/old-*' ) );
	}
	safe_site();
	clean_at( 'copied', static function () {
		file_put_contents( WP_CONTENT_DIR . '/uploads/wpo/logs/cron-1.log', ' and more', FILE_APPEND );
	} );
	$r = GuardNgin_Clean::start( 'wp-optimize', true );
	same( 'somebody writes after the copy: nothing is lost', array( false, 'one line and more', true ), array( $r['ok'], file_get_contents( WP_CONTENT_DIR . '/uploads/wpo/logs/cron-1.log' ), is_dir( WP_CONTENT_DIR . '/cache/wpo-cache' ) ) );
	clean_end();
} );

clean_empty();
unset( $GLOBALS['main_site'] );
GuardNgin_Clean_List::$points = false;
