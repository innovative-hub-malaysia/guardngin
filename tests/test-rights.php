<?php
/**
 * Tests: who on the server may change the files. With real files and real rights, on a website that lies in a folder of
 * the tests. Only the user number of PHP is sometimes a pretended one: a test cannot be two users.
 *
 * @package GuardNgin
 */

foreach ( array(
	'content_url'    => 'return "https://www.example.com/wp-content/" . ltrim( $a, "/" );',
	'set_url_scheme' => 'return $a;',
) as $rights_name => $rights_code ) {
	if ( ! function_exists( $rights_name ) ) {
		eval( "function $rights_name( \$a = '', \$b = null ) { $rights_code }" );
	}
}

// The other tests have files of WordPress there. They wait beside it.
rename( rtrim( ABSPATH, '/' ), rtrim( ABSPATH, '/' ) . '-others' );

/**
 * A healthy website, as on a usual hosting account, and what is different on this one.
 *
 * @param array $modes Path => rights. With "/" at the end = a folder. More files, or other rights for these here.
 * @param array $more  What the answer about PHP says else, see rights_php().
 */
function rights_site( $modes = array(), $more = array() ) {
	rights_free( rtrim( ABSPATH, '/' ) );
	wipe( rtrim( ABSPATH, '/' ) );
	mkdir( rtrim( ABSPATH, '/' ), 0777, true );
	$all = $modes + array(
		'./'                                       => 0755,
		'wp-config.php'                            => 0640,
		'index.php'                                => 0644,
		'wp-load.php'                              => 0644,
		'.htaccess'                                => 0644,
		'.user.ini'                                => 0644,
		'wp-admin/'                                => 0755,
		'wp-admin/index.php'                       => 0644,
		'wp-admin/includes/'                       => 0755,
		'wp-admin/includes/plugin.php'             => 0644,
		'wp-includes/'                             => 0755,
		'wp-includes/version.php'                  => 0644,
		'wp-content/'                              => 0755,
		'wp-content/index.php'                     => 0644,
		'wp-content/plugins/'                      => 0755,
		'wp-content/plugins/hello/'                => 0755,
		'wp-content/plugins/hello/hello.php'       => 0644,
		'wp-content/themes/'                       => 0755,
		'wp-content/themes/child/'                 => 0755,
		'wp-content/themes/child/style.css'        => 0644,
		'wp-content/uploads/'                      => 0755,
		'wp-content/uploads/2026/'                 => 0755,
		'wp-content/uploads/2026/a.jpg'            => 0644,
		'wp-content/uploads/2026/only-me.jpg'      => 0400,
		'wp-content/uploads/private/'              => 0750,
		'wp-content/uploads/private/b.pdf'         => 0600,
	);
	// First everything is there, then the rights: without the right to write nothing can be put into a folder.
	foreach ( $all as $path => $mode ) {
		$dir = '/' === substr( $path, -1 ) ? $path : dirname( $path );
		is_dir( ABSPATH . $dir ) || mkdir( ABSPATH . $dir, 0755, true );
		$dir === $path || file_put_contents( ABSPATH . $path, '<?php // ' . $path );
	}
	foreach ( $all as $path => $mode ) {
		chmod( ABSPATH . $path, $mode );
	}
	clearstatcache();
	$GLOBALS['main_site'] = true;
	$GLOBALS['options']   = array( GuardNgin_Schedule::VERSION => GUARDNGIN_VERSION );
	rights_php( $more );
}

/** Everything can be deleted again. */
function rights_free( $dir ) {
	if ( ! is_dir( $dir ) || is_link( $dir ) ) {
		return;
	}
	chmod( $dir, 0755 );
	foreach ( array_diff( scandir( $dir ), array( '.', '..' ) ) as $f ) {
		rights_free( "$dir/$f" );
	}
}

/**
 * How the website answers when it is asked about its PHP.
 *
 * @param array         $more   Other values than the real ones, such as uid.
 * @param callable|null $before Runs before each answer, with the number of the question. false = no answer.
 */
function rights_php( $more = array(), $before = null ) {
	$GLOBALS['questions'] = 0;
	$GLOBALS['ajax']      = static function () use ( $more, $before ) {
		++$GLOBALS['questions'];
		if ( $before && false === $before( $GLOBALS['questions'] ) ) {
			return new WP_Error( 'x', 'timeout' );
		}
		return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( GuardNgin_Check_Php::values() + array( 'rights' => $more + GuardNgin_Rights::me() ) ) );
	};
}

/** Rights of these paths, as a person writes them. */
function rights_of( ...$paths ) {
	clearstatcache();
	return array_map( static function ( $p ) {
		return decoct( fileperms( ABSPATH . $p ) & 07777 );
	}, $paths );
}

/** Path => rights and content of the whole website. */
function rights_all( $dir = '' ) {
	clearstatcache();
	$out = '' === $dir ? array( '.' => rights_of( '' )[0] ) : array();
	foreach ( array_diff( scandir( ABSPATH . $dir ), array( '.', '..' ) ) as $f ) {
		$path         = $dir . $f;
		$is           = is_dir( ABSPATH . $path ) && ! is_link( ABSPATH . $path );
		$out[ $path ] = rights_of( $path )[0] . ( $is ? '' : ' ' . md5( (string) @file_get_contents( ABSPATH . $path ) ) );
		$out         += $is ? rights_all( "$path/" ) : array();
	}
	return $out;
}

/** The point of the check, in as many requests as it wants: status, fix, and the texts. As a person sees it. */
function rights_point() {
	$job = new GuardNgin_Job();
	for ( $n = 1; $n < 3000; $n++ ) {
		$out = GuardNgin_Check_Files::rights( $job );
		// Between two requests everything goes through the database.
		$job->data = unserialize( serialize( $job->data ) );
		if ( null !== $out ) {
			$GLOBALS['rights_pieces'] = $n;
			return $out ? GuardNgin_Fixes::judge( $out[0] ) + array( 'confirm' => '' ) : null;
		}
	}
	return array( 'status' => 'never ends', 'fix' => '', 'detail' => '', 'title' => '', 'confirm' => '' );
}

/** The point about wp-config.php. */
function rights_config() {
	foreach ( GuardNgin_Check_Security::settings() as $i ) {
		if ( 'security-config-mode' === $i['id'] ) {
			return GuardNgin_Fixes::judge( $i );
		}
	}
	return null;
}

/** Look, and run the fix as the timer does. */
function rights_night() {
	rights_point();
	return GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
}

/** Undo the newest line in History. */
function rights_undo() {
	$log = GuardNgin_Fixes::log();
	return GuardNgin_Fixes::undo( end( $log )['key'] );
}

/** Lines of the log about open files. */
function rights_events() {
	return array_values( array_filter( get_option( GuardNgin_Events::OPTION, array() ), static function ( $e ) {
		return 'rights-open' === $e['id'];
	} ) );
}

/** Does a text have this in it? */
function rights_says( $text, $what ) {
	return false !== strpos( $text, $what );
}

group( 'rights: a healthy website', static function () {
	rights_site();
	$was = rights_all();
	$i   = rights_point();
	same( 'healthy: ok', array( 'ok', '' ), array( $i['status'], $i['fix'] ) );
	same( 'healthy: the website is not even asked', 0, $GLOBALS['questions'] );
	same( 'healthy: no line in the log', array(), rights_events() );
	same( 'healthy: the point says how many', 1, preg_match( '~looked at: (\d+)\.~', $i['detail'], $m ) );
	same( 'healthy: each one once', count( $was ), (int) $m[1] );
	$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'healthy: nothing to do', array( true, 'These files have the right rights already.', $was ), array( $r['ok'], $r['message'], rights_all() ) );
	$GLOBALS['questions'] = 0;
	same( 'healthy: wp-config.php, also without a question', array( 'ok', '', 0 ), array( rights_config()['status'], rights_config()['fix'], $GLOBALS['questions'] ) );
	$r = GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
	same( 'healthy: nothing to do for wp-config.php', array( true, $was ), array( $r['ok'], rights_all() ) );

	$GLOBALS['stub_multisite'] = true;
	$GLOBALS['main_site']      = false;
	same( 'healthy: another website of a network does not look', null, rights_point() );
	$GLOBALS['main_site'] = true;
	same( 'healthy: the main one does', 'ok', rights_point()['status'] );
} );

group( 'rights: never more than before', static function () {
	rights_site( array( 'wp-content/aiowps_backups/x.wp-config.php' => 0600 ) );
	$bad   = array();
	$owner = array();
	foreach ( array( 'wp-config.php', 'index.php', '.', 'wp-content/uploads', 'wp-content/cache/min/a.css', 'wp-content/aiowps_backups/x.wp-config.php' ) as $path ) {
		foreach ( array( false, true ) as $wanted ) {
			for ( $mode = 0; $mode <= 07777; $mode++ ) {
				$new = GuardNgin_Rights::less( $path, $mode, $wanted );
				if ( $new & ~$mode ) {
					$bad[] = "$path $mode";
				}
				// The owner can still read and write.
				if ( ( $new & 0600 ) !== ( $mode & 0600 ) ) {
					$owner[] = "$path $mode";
				}
			}
		}
	}
	same( 'less: never a right that was not there', array(), $bad );
	same( 'less: the owner reads and writes as before', array(), $owner );
	$less = static function ( $path, $wanted = false ) {
		return static function ( $mode ) use ( $path, $wanted ) {
			return decoct( GuardNgin_Rights::less( $path, $mode, $wanted ) );
		};
	};
	$modes = array( 0777, 0775, 0755, 0750, 0666, 0664, 0644, 0640, 0600, 0444, 0400, 01777, 02775 );
	same( 'less: a file or folder', array( '755', '755', '755', '750', '644', '644', '644', '640', '600', '444', '400', '1755', '2755' ), array_map( $less( 'index.php' ), $modes ) );
	same( 'less: the group writes here on purpose', array( '775', '775', '755', '750', '664', '664', '644', '640', '600', '444', '400', '1775', '2775' ), array_map( $less( 'index.php', true ), $modes ) );
	same( 'less: in a cache only when everybody may', array( '755', '775', '755', '750', '644', '664', '644', '640', '600', '444', '400', '1755', '2775' ), array_map( $less( 'wp-content/cache/min/a.css' ), $modes ) );
	same( 'less: a folder whose name only begins like a cache', '755', decoct( GuardNgin_Rights::less( 'wp-content/cache-of-somebody', 0775 ) ) );
	same( 'less: wp-config.php', array( '640', '640', '640', '640', '640', '640', '640', '640', '600', '440', '400', '640', '640' ), array_map( $less( 'wp-config.php' ), $modes ) );
	same( 'less: a copy of it', array( '600', '600', '600', '600', '600', '600', '600', '600', '600', '400', '400', '600', '600' ), array_map( $less( 'wp-content/aiowps_backups/x.wp-config.php' ), $modes ) );

	$list = array( '.' => 0777, '12' => 0666, 'wp-config.php' => 0644, '../wp-config.php' => 0644, 'wp-content/图片/照片 1.jpg' => 0664, 'wp-content/图片' => 0775, 'wp-content/a/12' => 0664, 'wp-content/a/b' => 0664, 'wp-content/a>b/c' => 0666, 'wp-content/12/x' => 0666 );
	$back = GuardNgin_Rights::unpack( unserialize( serialize( GuardNgin_Rights::pack( $list ) ) ) );
	ksort( $list );
	ksort( $back );
	same( 'short list: the same comes out', $list, $back );
	$two = array( 'wp-content/a/12' => array( 0664, 0644 ), '.' => array( 0777, 0755 ) );
	same( 'short list: with two values', $two, GuardNgin_Rights::unpack( GuardNgin_Rights::pack( $two ) ) );
	same( 'short list: nothing', array( array(), array() ), array( GuardNgin_Rights::pack( array() ), GuardNgin_Rights::unpack( null ) ) );
} );

const RIGHTS_OPEN = array(
	'./'                              => 0777,
	'.htaccess'                       => 0666,
	'wp-includes/version.php'         => 0664,
	'wp-content/uploads/'             => 0777,
	'wp-content/uploads/2026/a.jpg'   => 0666,
	'wp-content/uploads/2026/b.jpg'   => 0664,
	'wp-content/图片/'                 => 0775,
	'wp-content/图片/12'               => 0664,
);

group( 'rights: open files are closed', static function () {
	rights_site( RIGHTS_OPEN );
	$was = rights_all();
	$i   = rights_point();
	same( 'open: a point that repairs itself', array( 'fix', 'file-rights', '' ), array( $i['status'], $i['fix'], $i['confirm'] ) );
	same( 'open: how many', array( 1, 1 ), array( preg_match( '~everybody on the server may change: 4\.~', $i['detail'] ), preg_match( '~the group of the account may change: 4\.~', $i['detail'] ) ) );
	preg_match( '~For example: (.*?)\. GuardNgin~', $i['detail'], $m );
	same( 'open: three names', array( 'the main folder', 3 ), array( explode( ', ', $m[1] )[0], count( explode( ', ', $m[1] ) ) ) );
	same( 'open: the check changes nothing', $was, rights_all() );
	$e = rights_events();
	same( 'open: one line in History, with the number and three names', array( 1, 'Files and folders that everybody on the server could change: 4', 3 ), array( count( $e ), $e[0]['title'], count( $e[0]['data']['what'] ) ) );
	rights_point();
	same( 'open: no second line for the same', 1, count( rights_events() ) );

	$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'open: done', array( true, 1, 1 ), array( $r['ok'], preg_match( '~cannot change any more: 8, such as the main folder, ~', $r['message'] ), preg_match( '~The website was tested after it\.~', $r['message'] ) ) );
	$want = array();
	foreach ( $was as $path => $is ) {
		$want[ $path ] = strtr( $is, array( '777' => '755', '775' => '755', '666' => '644', '664' => '644' ) );
	}
	// md5 sums have such numbers too: only the start counts.
	$rights = static function ( $all ) {
		return array_map( static function ( $v ) {
			return explode( ' ', $v )[0];
		}, $all );
	};
	$texts  = static function ( $all ) {
		return array_map( static function ( $v ) {
			return substr( $v, -32 );
		}, array_filter( $all, static function ( $v ) {
			return strpos( $v, ' ' );
		} ) );
	};
	same( 'open: exactly these rights now', $rights( $want ), $rights( rights_all() ) );
	same( 'open: no file has another content', $texts( $was ), $texts( rights_all() ) );
	same( 'open: ok now', 'ok', rights_point()['status'] );

	// Somebody changed one of them since then, and one is gone.
	chmod( ABSPATH . '.htaccess', 0600 );
	unlink( ABSPATH . 'wp-content/uploads/2026/b.jpg' );
	$r = rights_undo();
	same( 'Undo: old rights', array( true, 1 ), array( $r['ok'], preg_match( '~again: 6\. Changed again since then, or gone, so they were left: 2\.~', $r['message'] ) ) );
	same( 'Undo: all but the one that somebody changed', array( '777', '600', '664', '777', '666', '775', '664' ), rights_of( '', '.htaccess', 'wp-includes/version.php', 'wp-content/uploads', 'wp-content/uploads/2026/a.jpg', 'wp-content/图片', 'wp-content/图片/12' ) );
	$i = rights_point();
	same( 'Undo: now a person decides', array( 'ask', 'file-rights', true ), array( $i['status'], $i['fix'], rights_says( $i['detail'], 'took this fix back' ) ) );

	// After a repair everything can come back, for example with an upload from a computer.
	rights_site( array( 'index.php' => 0666 ) );
	rights_night();
	chmod( ABSPATH . 'index.php', 0666 );
	touch( ABSPATH . 'new.php' );
	chmod( ABSPATH . 'new.php', 0666 );
	$i = rights_point();
	same( 'again: files that everybody may change are closed each time', array( 'fix', true, array( '644', '644' ) ), array( $i['status'], GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_of( 'index.php', 'new.php' ) ) );

	// The list is from yesterday: one file is gone, one has other rights, one is a link now.
	rights_site( array( 'a.php' => 0666, 'b.php' => 0666, 'c.php' => 0666, 'd.php' => 0666 ) );
	rights_point();
	unlink( ABSPATH . 'a.php' );
	chmod( ABSPATH . 'b.php', 0606 );
	unlink( ABSPATH . 'c.php' );
	$beside = rtrim( ABSPATH, '/' ) . '-beside.txt';
	file_put_contents( $beside, 'x' );
	chmod( $beside, 0666 );
	symlink( $beside, ABSPATH . 'c.php' );
	$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'old list: what is there now counts', array( true, array( '604', '644' ), '666', 1 ), array( $r['ok'], rights_of( 'b.php', 'd.php' ), decoct( fileperms( $beside ) & 0777 ), preg_match( '~any more: 2, such as~', $r['message'] ) ) );
	unlink( $beside );
	chmod( ABSPATH . 'b.php', 0600 );
	unlink( ABSPATH . 'd.php' );
	$r = rights_undo();
	same( 'Undo: nothing is as GuardNgin left it', array( false, true, '600' ), array( $r['ok'], rights_says( $r['message'], 'Nothing was put back.' ), rights_of( 'b.php' )[0] ) );
} );

group( 'rights: as which user does PHP run', static function () {
	$open = array( 'index.php' => 0666, 'wp-content/uploads/' => 0775, 'wp-config.php' => 0644 );
	foreach ( array(
		'somebody else'                    => array( array( 'uid' => 1 + getmyuid() ), null, 'another user than the owner' ),
		'silent'                           => array( array(), static function () {
			return false;
		}, 'not known as which user' ),
		'the user number is not known'     => array( array( 'uid' => null ), null, 'not known as which user' ),
		'it cannot even open wp-config.php' => array( array( 'config' => false ), null, 'not known as which user' ),
	) as $who => list( $more, $before, $says ) ) {
		rights_site( $open );
		rights_php( $more, $before );
		$was = rights_all();
		$i   = rights_point();
		same( "$who: a person is asked", array( 'ask', '', true, true ), array( $i['status'], $i['fix'], rights_says( $i['detail'], $says ), rights_says( $i['detail'], 'hosting company' ) ) );
		$c = rights_config();
		same( "$who: also for wp-config.php", array( 'ask', '', true, true ), array( $c['status'], $c['fix'], rights_says( $c['detail'], $says ), rights_says( $c['detail'], 'hosting company' ) ) );
		foreach ( array( 'file-rights', 'config-rights' ) as $id ) {
			$r = GuardNgin_Fixes::apply( $id, 'anna' );
			same( "$who: $id changes nothing, also with a click", array( false, true, $was ), array( $r['ok'], rights_says( $r['message'], 'Nothing was changed.' ), rights_all() ) );
		}
		// Only the group may write: where the website needs that, it is no point for anybody.
		rights_site( array( 'wp-content/uploads/' => 0775 ) );
		rights_php( $more, $before );
		same( "$who: only the group", 'ok', rights_point()['status'] );
		rights_site( array( 'wp-content/updraft/' => 0777 ) );
		rights_php( $more, $before );
		same( "$who: only a folder that is left alone", array( 'ask', true ), array( rights_point()['status'], rights_says( rights_point()['detail'], $says ) ) );
	}
	// The answer was lost before the change. The timer tries it again after some days, and History gets one line only.
	rights_site( $open );
	rights_point();
	rights_php( array(), static function () {
		return false;
	} );
	GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	$off = get_option( GuardNgin_Fixes::OFF );
	same( 'silent for one night: again in the next night', true, abs( $off['file-rights']['until'] - time() - 6 * HOUR_IN_SECONDS ) < 5 );
	$n = count( get_option( GuardNgin_Events::OPTION ) );
	GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'silent for one night: the second time without a line in History', $n, count( get_option( GuardNgin_Events::OPTION ) ) );

	rights_site();
	same( 'me: the real answer of this PHP', array( 'uid' => getmyuid(), 'config' => true ), GuardNgin_Rights::me() );
	chmod( ABSPATH . 'wp-config.php', 0000 );
	posix_geteuid() && same( 'me: it cannot open wp-config.php', false, GuardNgin_Rights::me()['config'] );
	chmod( ABSPATH . 'wp-config.php', 0640 );
	file_put_contents( ABSPATH . 'wp-config.php', '' );
	same( 'me: wp-config.php is empty', false, GuardNgin_Rights::me()['config'] );
	unlink( ABSPATH . 'wp-config.php' );
	same( 'me: there is no wp-config.php', array( false, '' ), array( GuardNgin_Rights::me()['config'], GuardNgin_Rights::by( array( 'uid' => getmyuid(), 'config' => true ) ) ) );
} );

group( 'rights: what is left alone', static function () {
	$beside = rtrim( ABSPATH, '/' ) . '-beside';
	is_dir( $beside ) || mkdir( $beside );
	file_put_contents( "$beside/x.php", 'x' );
	chmod( "$beside/x.php", 0666 );
	chmod( $beside, 0777 );
	rights_site(
		array(
			'wp-content/updraft/'                     => 0777,
			'wp-content/updraft/db.gz'                => 0666,
			'wp-content/uploads/my-backups/'          => 0777,
			'wp-content/uploads/my-backups/old/a.zip' => 0666,
			'wp-content/elsewhere/'                   => 0755,
			'wp-content/elsewhere/keep.zip'           => 0666,
			'wp-content/other/wp-config.php'          => 0666,
			'wp-content/other/index.php'              => 0666,
			'wp-content/uploads/shop/wp-load.php'     => 0666,
			'shop/'                                   => 0777,
			'shop/index.php'                          => 0666,
			'mail/letter.txt'                         => 0666,
			// Only the group: that is not worth a word.
			'wp-content/uploads/snapshots/'           => 0775,
		)
	);
	$GLOBALS['options']['updraft_dir'] = 'elsewhere';
	symlink( $beside, ABSPATH . 'wp-content/uploads/link' );
	symlink( "$beside/x.php", ABSPATH . 'wp-content/link.php' );
	symlink( "$beside/x.php", ABSPATH . 'link.php' );
	$was = rights_all();
	$i   = rights_point();
	// updraft and my-backups themselves. Nobody looks into them, or into another website, or behind a link.
	same( 'left: a person hears how many', array( 'ask', '', true, true ), array( $i['status'], $i['fix'], rights_says( $i['detail'], 'to a backup or to another website, or that hand on their group to new files: 2. GuardNgin leaves them alone, with everything in them.' ), rights_says( $i['detail'], 'For example: wp-content/' ) ) );
	same( 'left: nothing is changed', array( 'Everybody on the server may change some files and folders that belong to another user, to a backup or to another website, or that hand on their group to new files: 2. GuardNgin leaves them alone, so nothing was changed.', $was ), array( GuardNgin_Fixes::apply( 'file-rights', 'anna' )['message'], rights_all() ) );
	same( 'left: files behind a link', array( '777', '666' ), array( decoct( fileperms( $beside ) & 0777 ), decoct( fileperms( "$beside/x.php" ) & 0777 ) ) );
	// Beside such a folder, with a name that begins like it. And wp-content itself, also with a file of that name in it.
	rights_site( array( 'wp-content/updraft/' => 0755, 'wp-content/updraft-notes.txt' => 0666, 'wp-content/updraft.txt' => 0666, 'wp-content/wp-config.php' => 0644 ) );
	rights_night();
	same( 'left: but not what lies beside it', array( '644', '644' ), rights_of( 'wp-content/updraft-notes.txt', 'wp-content/updraft.txt' ) );
	// A plugin that makes backups is code like the others.
	rights_site( array( 'wp-content/plugins/my-backup/my-backup.php' => 0666, 'wp-content/themes/duplicator/style.css' => 0666, 'wp-includes/backup/a.php' => 0666 ) );
	rights_night();
	same( 'left: but not the code of a backup plugin', array( '644', '644', '644' ), rights_of( 'wp-content/plugins/my-backup/my-backup.php', 'wp-content/themes/duplicator/style.css', 'wp-includes/backup/a.php' ) );
	// Together with files that are repaired the others are still named.
	rights_site( array( 'index.php' => 0666, 'wp-content/updraft/' => 0777 ) );
	$i = rights_point();
	same( 'left: together with others', array( 'fix', true ), array( $i['status'], rights_says( $i['detail'], 'to new files: 1. GuardNgin leaves them alone, with everything in them. GuardNgin takes' ) ) );
	same( 'left: together with others, and then', array( true, array( '644', '777' ), 'ask' ), array( GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_of( 'index.php', 'wp-content/updraft' ), rights_point()['status'] ) );

	// A folder that hands on its group to new files. When PHP is not in this group, the server takes this away together with
	// the right, and nobody but the server can give it back.
	$shared = array( 'index.php' => 0666, 'wp-content/uploads/shared/' => 02777, 'wp-content/uploads/team/' => 02775 );
	$mode   = static function ( $dir ) {
		clearstatcache();
		return decoct( fileperms( ABSPATH . $dir ) & 07777 );
	};
	rights_site( $shared );
	if ( '2777' === $mode( 'wp-content/uploads/shared' ) ) {
		rights_night();
		same( 'group is handed on, PHP is in this group: only the right to write goes', array( '2755', '2755', '644' ), array( $mode( 'wp-content/uploads/shared' ), $mode( 'wp-content/uploads/team' ), $mode( 'index.php' ) ) );
		GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
		same( 'group is handed on, PHP is in this group: Undo', array( '2777', '2775', '666' ), array( $mode( 'wp-content/uploads/shared' ), $mode( 'wp-content/uploads/team' ), $mode( 'index.php' ) ) );
		foreach ( array( 'another group' => array( 999999 ), 'nobody knows' => array() ) as $what => $groups ) {
			GuardNgin_Rights::$groups = $groups;
			rights_site( $shared );
			$i = rights_point();
			same( "group is handed on, $what: counted, the others are repaired", array( 'fix', true ), array( $i['status'], rights_says( $i['detail'], 'to new files: 1. GuardNgin leaves them alone' ) ) );
			// Also when an older version has put it on the list.
			$GLOBALS['options'][ GuardNgin_Rights::STATE ]['all'] = GuardNgin_Rights::pack( array( 'index.php' => 0666, 'wp-content/uploads/shared' => 02777 ) );
			$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
			same( "group is handed on, $what: the folder stays as it is", array( true, '2777', '2775', '644' ), array( $r['ok'], $mode( 'wp-content/uploads/shared' ), $mode( 'wp-content/uploads/team' ), $mode( 'index.php' ) ) );
		}
		// The server takes it away all the same: the rights did change, so there is an Undo, and nobody says "as before".
		GuardNgin_Rights::$groups = null;
		rights_site( $shared );
		rights_point();
		$inner           = $GLOBALS['ajax'];
		$GLOBALS['ajax'] = static function ( $url, $args ) use ( $inner, $mode ) {
			if ( '2755' === $mode( 'wp-content/uploads/shared' ) ) {
				chmod( ABSPATH . 'wp-content/uploads/shared', 0755 );
			}
			return $inner( $url, $args );
		};
		$r               = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
		$GLOBALS['ajax'] = $inner;
		$line            = GuardNgin_Fixes::log()[0];
		GuardNgin_Fixes::undo( $line['key'] );
		same( 'group is handed on, and lost: Undo gives the right to write back', array( true, true, '777' ), array( $r['ok'], null !== $line['old'], substr( $mode( 'wp-content/uploads/shared' ), -3 ) ) );
		// The same after PHP was killed: the folder has its new rights already, only the sign is gone.
		rights_site( $shared );
		chmod( ABSPATH . 'wp-content/uploads/shared', 0755 );
		$r = GuardNgin_Rights::finish( GuardNgin_Rights::pack( array( 'wp-content/uploads/shared' => array( 02777, 02755 ) ) ), null, false );
		same( 'group is handed on, and lost before a kill: it counts as changed, with Undo', array( true, false ), array( $r['ok'], empty( $r['old'] ) ) );
	}
	GuardNgin_Rights::$groups = null;

	// The folders of WordPress themselves are links.
	rights_site( array( 'index.php' => 0666 ) );
	rights_free( ABSPATH . 'wp-admin' );
	wipe( ABSPATH . 'wp-admin' );
	symlink( $beside, ABSPATH . 'wp-admin' );
	rights_night();
	same( 'left: wp-admin is a link', array( '644', '777', '666' ), array( rights_of( 'index.php' )[0], decoct( fileperms( $beside ) & 0777 ), decoct( fileperms( "$beside/x.php" ) & 0777 ) ) );
	unlink( ABSPATH . 'wp-admin' );
	wipe( $beside );

	if ( posix_geteuid() ) {
		// A folder of another user, a real one: the folder for temporary files of the server.
		rights_site( array( 'index.php' => 0666 ) );
		$tmp  = str_repeat( '../', substr_count( ABSPATH, '/' ) - 1 ) . ltrim( realpath( '/tmp' ), '/' );
		$data = array( 'skip' => '', 'n' => 0, 'all' => array(), 'group' => array(), 'many' => array( 'all' => 0, 'group' => 0 ), 'left' => 0, 'open' => 0, 'names' => array(), 'wanted' => false, 'owner' => getmyuid() );
		$see  = Closure::bind( static function ( $path, &$d ) {
			GuardNgin_Rights::see( $path, $d );
		}, null, 'GuardNgin_Rights' );
		$see( $tmp, $data );
		same( 'left: a folder of another user', array( 1, 1, array(), array() ), array( $data['open'], $data['left'], $data['all'], $data['group'] ) );
		rights_point();
		$GLOBALS['options'][ GuardNgin_Rights::STATE ]['all'] = GuardNgin_Rights::pack( array( $tmp => 01777 ) );
		$was = fileperms( realpath( '/tmp' ) );
		same( 'left: such a folder in an old list, so all are looked at again', array( 1, '644' ), array( preg_match( '~: 1, such as index\.php\.~', GuardNgin_Fixes::apply( 'file-rights', 'anna' )['message'] ), rights_of( 'index.php' )[0] ) );
		clearstatcache();
		same( 'left: the folder of the server stays as it is', $was, fileperms( realpath( '/tmp' ) ) );
	}
	if ( 'Darwin' === PHP_OS_FAMILY ) {
		// The server does not allow it. On a Mac a file can have such a lock.
		rights_site( array( 'index.php' => 0666 ) );
		rights_point();
		exec( 'chflags uchg ' . escapeshellarg( ABSPATH . 'index.php' ) );
		$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
		same( 'left: the server does not allow it', array( false, 'The server did not let GuardNgin change the rights. Everything is as before.', '666' ), array( $r['ok'], $r['message'], rights_of( 'index.php' )[0] ) );
		chmod( ABSPATH . '.htaccess', 0666 );
		$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array();
		rights_point();
		$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
		exec( 'chflags nouchg ' . escapeshellarg( ABSPATH . 'index.php' ) );
		same( 'left: one of two', array( true, true, array( '666', '644' ), true ), array( $r['ok'], rights_says( $r['message'], 'did not allow it or they changed in the meantime: 1.' ), rights_of( 'index.php', '.htaccess' ), rights_says( $r['message'], 'any more: 1, such as .htaccess.' ) ) );
		same( 'left: Undo knows only that one', array( 'Files and folders that have their old rights again: 1.', array( '666', '666' ) ), array( rights_undo()['message'], rights_of( 'index.php', '.htaccess' ) ) );
	}
} );

/** So many files that the group may change, in one folder. */
function rights_many( $n, $mode = 0664, $dir = 'wp-content/uploads/2026' ) {
	for ( $i = 1; $i <= $n; $i++ ) {
		$f = ABSPATH . sprintf( '%s/f%04d.jpg', $dir, $i );
		touch( $f );
		chmod( $f, $mode );
	}
}

/** How many files in that folder have these rights? */
function rights_count( $mode, $dir = 'wp-content/uploads/2026' ) {
	clearstatcache();
	return count( array_filter( glob( ABSPATH . "$dir/f*.jpg" ), static function ( $f ) use ( $mode ) {
		return $mode === ( fileperms( $f ) & 0777 );
	} ) );
}

group( 'rights: many files', static function () {
	$max = GuardNgin_Rights::MAX;
	rights_site();
	rights_many( $max );
	same( 'many: the most that is done by itself', array( 'fix', true, $max ), array( rights_point()['status'], GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_count( 0644 ) ) );
	same( 'many: the lists are short', true, strlen( serialize( get_option( GuardNgin_Rights::STATE ) ) ) < 7000 && strlen( serialize( GuardNgin_Fixes::log() ) ) < 7000 );
	rights_undo();
	same( 'many: Undo for all of them', $max, rights_count( 0664 ) );

	// More than that, and three that everybody may change.
	rights_site( array( '.htaccess' => 0666, 'index.php' => 0666, 'wp-content/index.php' => 0666 ) );
	rights_many( 2 * $max + 20 );
	$i = rights_point();
	same( 'many: how many there are', array( 'fix', true ), array( $i['status'], rights_says( $i['detail'], 'the group of the account may change: 1020.' ) ) );
	same( 'many: by itself only the three', array( true, array( '644', '644', '644' ), 1020 ), array( GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_of( '.htaccess', 'index.php', 'wp-content/index.php' ), rights_count( 0664 ) ) );
	$i = rights_point();
	same( 'many: a person decides', array( 'ask', 'file-rights', true, true ), array( $i['status'], $i['fix'], rights_says( $i['confirm'], 'at most 500' ), rights_says( $i['detail'], 'hosting company' ) ) );
	GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'many: never by itself', 1020, rights_count( 0664 ) );
	GuardNgin_Fixes::apply( 'file-rights', 'anna' );
	same( 'many: one click', 520, rights_count( 0664 ) );
	$i = rights_point();
	same( 'many: the next click', array( 'ask', 'file-rights', true ), array( $i['status'], $i['fix'], rights_says( $i['detail'], ': 520.' ) ) );
	GuardNgin_Fixes::apply( 'file-rights', 'anna' );
	same( 'many: the rest needs nobody', array( 20, 'fix', true, 0 ), array( rights_count( 0664 ), rights_point()['status'], GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_count( 0664 ) ) );
	same( 'many: ok at the end', 'ok', rights_point()['status'] );
	rights_undo();
	same( 'many: each click has its own Undo', 20, rights_count( 0664 ) );

	rights_site();
	rights_many( $max + 1, 0666 );
	$i = rights_point();
	GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'many: also when everybody may change them a person decides', array( 'ask', true, 501, 'Files and folders that everybody on the server could change: 501' ), array( $i['status'], '' !== $i['confirm'], rights_count( 0666 ), rights_events()[0]['title'] ) );
	$job = new GuardNgin_Job();
	GuardNgin_Check_Files::rights( $job );
	same( 'many: nothing long is kept between two requests', array( $max, 3 ), array( count( $job->data['all'] ), count( $job->data['names'] ) ) );
	// And one for the group, that has lost this right before.
	chmod( ABSPATH . 'index.php', 0664 );
	$GLOBALS['options'][ GuardNgin_Rights::STATE ]['taken'] = time() - DAY_IN_SECONDS;
	$i = rights_point();
	same( 'many: nothing here is done by itself', array( 'ask', true ), array( $i['status'], '' !== $i['confirm'] ) );

	// Together they are too many, but neither of the two is.
	rights_site( array( 'index.php' => 0666, '.htaccess' => 0666 ) );
	rights_many( $max );
	rights_night();
	same( 'many: at most 500 at once', array( array( '644', '644' ), 2 ), array( rights_of( 'index.php', '.htaccess' ), rights_count( 0664 ) ) );
	same( 'many: the last two come the next time', array( 'fix', true, 0 ), array( rights_point()['status'], GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_count( 0664 ) ) );
	chmod( ABSPATH . 'index.php', 0664 );
	same( 'many: only then it counts as done', 'info', rights_point()['status'] );
} );

group( 'rights: the group', static function () {
	rights_site( array( 'index.php' => 0664 ) );
	rights_night();
	same( 'group: closed', '644', rights_of( 'index.php' )[0] );
	chmod( ABSPATH . 'index.php', 0664 );
	$i = rights_point();
	same( 'group: comes back, so the server does it: only said', array( 'info', '', true ), array( $i['status'], $i['fix'], rights_says( $i['detail'], wp_date( 'Y-m-d' ) ) ) );
	GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'group: not again and again', '664', rights_of( 'index.php' )[0] );
	chmod( ABSPATH . '.htaccess', 0666 );
	rights_night();
	same( 'group: a file that everybody may change is closed all the same', array( '664', '644' ), rights_of( 'index.php', '.htaccess' ) );
	$GLOBALS['options'][ GuardNgin_Rights::STATE ]['taken'] -= 61 * DAY_IN_SECONDS;
	same( 'group: after two months once more', array( 'fix', true, '644' ), array( rights_point()['status'], GuardNgin_Fixes::apply( 'file-rights', 'automatic' )['ok'], rights_of( 'index.php' )[0] ) );
	// It was not the group that lost its right: then nothing is known about the group.
	rights_site( array( 'index.php' => 0646 ) );
	rights_night();
	chmod( ABSPATH . 'index.php', 0664 );
	same( 'group: it was somebody else before', 'fix', rights_point()['status'] );

	// A person gave the folder to a group. New files in it belong to that group.
	foreach ( array( './', 'wp-content/' ) as $dir ) {
		rights_site( array( $dir => 02775, 'index.php' => 0664, '.htaccess' => 0666 ) );
		same( "group: $dir really has this mark", '2775', rights_of( $dir )[0] );
		rights_night();
		same( "group: the group works here ($dir)", array( '2775', '664', '664', 'ok' ), array_merge( rights_of( $dir, 'index.php', '.htaccess' ), array( rights_point()['status'] ) ) );
	}
	rights_site( array( './' => 02755, 'index.php' => 0664 ) );
	rights_night();
	same( 'group: the mark alone, and the group may not write there', array( '2755', '644' ), rights_of( '', 'index.php' ) );
	rights_site( array( 'wp-content/uploads/' => 02775 ) );
	rights_night();
	same( 'group: the mark on another folder does not say that', '2755', rights_of( 'wp-content/uploads' )[0] );
} );

group( 'rights: wp-config.php', static function () {
	foreach ( array( 0644 => '640', 0666 => '640', 0664 => '640', 0755 => '640', 0444 => '440', 0604 => '600' ) as $mode => $want ) {
		rights_site( array( 'wp-config.php' => $mode ) );
		$was = file_get_contents( ABSPATH . 'wp-config.php' );
		$i   = rights_config();
		$r   = GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
		same( 'config: ' . decoct( $mode ), array( 'fix', 'config-rights', true, $want, $was, 'ok' ), array( $i['status'], $i['fix'], $r['ok'], rights_of( 'wp-config.php' )[0], file_get_contents( ABSPATH . 'wp-config.php' ), rights_config()['status'] ) );
		same( 'config: ' . decoct( $mode ) . ', the message', 'wp-config.php had the rights ' . decoct( $mode ) . ' and has ' . $want . ' now. The website was tested after it.', $r['message'] );
		same( 'config: ' . decoct( $mode ) . ', Undo', array( true, decoct( $mode ), 'ask' ), array( rights_undo()['ok'], rights_of( 'wp-config.php' )[0], rights_config()['status'] ) );
	}
	foreach ( array( 0640, 0600, 0440, 0400 ) as $mode ) {
		rights_site( array( 'wp-config.php' => $mode ) );
		GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
		same( 'config: ' . decoct( $mode ) . ' stays, and nobody is asked', array( 'ok', decoct( $mode ) ), array( rights_config()['status'], rights_of( 'wp-config.php' )[0] ) );
	}
	rights_site( array( 'wp-config.php' => 0666 ) );
	rights_night();
	same( 'config: it is not in the other point', array( 'ok', '666' ), array( rights_point()['status'], rights_of( 'wp-config.php' )[0] ) );
	same( 'config: but a line in History says it', 1, count( rights_events() ) );

	// A link: the file is somewhere else, perhaps for several websites.
	rights_site();
	$beside = rtrim( ABSPATH, '/' ) . '-config.php';
	rename( ABSPATH . 'wp-config.php', $beside );
	chmod( $beside, 0644 );
	symlink( $beside, ABSPATH . 'wp-config.php' );
	$i = rights_config();
	same( 'config: a link, a person is asked', array( 'ask', 'wp-config.php rights: 644', false, 0644 ), array( $i['status'], $i['title'], GuardNgin_Fixes::apply( 'config-rights', 'anna' )['ok'], fileperms( $beside ) & 0777 ) );
	$say = array( 1, 0 );
	$has = static function ( $text ) {
		return array( preg_match( '~wp-config\.php is only a link to another file here, so GuardNgin leaves the rights of the files alone\. Ask the hosting company to~', $text ), preg_match( '~It is not known as which user~', $text ) );
	};
	same( 'config: a link, and that is the reason', $say, $has( $i['detail'] ) );
	chmod( ABSPATH . 'index.php', 0666 );
	same( 'config: a link, the same reason for the other files', array( 'ask', '', $say ), array( rights_point()['status'], rights_point()['fix'], $has( rights_point()['detail'] ) ) );
	unlink( $beside );

	// One folder higher, as WordPress looks for it.
	rights_site();
	$home = ABSPATH . 'home/';
	mkdir( $home . 'web', 0755, true );
	same( 'config: none', '', GuardNgin_Rights::config( $home . 'web/' ) );
	touch( $home . 'wp-config.php' );
	same( 'config: one folder higher', '../wp-config.php', GuardNgin_Rights::config( $home . 'web/' ) );
	touch( $home . 'wp-settings.php' );
	same( 'config: it belongs to another WordPress there', '', GuardNgin_Rights::config( $home . 'web/' ) );
	touch( $home . 'web/wp-config.php' );
	same( 'config: the own one comes first', 'wp-config.php', GuardNgin_Rights::config( $home . 'web/' ) );
} );

group( 'rights: copies of wp-config.php', static function () {
	$copy = 'wp-content/aiowps_backups/x.wp-config.php';
	$url  = 'https://www.example.com/wp-content/aiowps_backups/index.html';
	$look = static function ( $code ) use ( $url ) {
		$GLOBALS['http'] = array( $url => array( $code, '' ), 'https://www.example.com/' => array( 200, '' ) );
		unset( $GLOBALS['server'] );
		return GuardNgin_Fixes::judge( GuardNgin_Check_Security::config_copy()[0] );
	};
	rights_site( array( $copy => 0644, 'wp-content/aiowps_backups/.htaccess.bak' => 0644, 'wp-content/aiowps_backups/index.html' => 0644 ) );
	$i = $look( 403 );
	$r = GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
	same( 'copy: closed for others', array( 'fix', 'config-rights', true, array( '600', '640', '644', '644' ), 'ok' ), array( $i['status'], $i['fix'], $r['ok'], rights_of( $copy, 'wp-config.php', 'wp-content/aiowps_backups/.htaccess.bak', 'wp-content/aiowps_backups/index.html' ), $look( 403 )['status'] ) );
	same( 'copy: the message', 'The copies of wp-config.php in wp-content/aiowps_backups can only be read by the owner now. The website was tested after it.', $r['message'] );
	rights_undo();
	same( 'copy: Undo', '644', rights_of( $copy )[0] );
	// Both at once: one test, one Undo.
	rights_site( array( $copy => 0664, 'wp-config.php' => 0644 ) );
	GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
	same( 'copy: together with wp-config.php', array( array( '600', '640' ), 1 ), array( rights_of( $copy, 'wp-config.php' ), count( GuardNgin_Fixes::log() ) ) );
	rights_undo();
	same( 'copy: Undo for both', array( '664', '644' ), rights_of( $copy, 'wp-config.php' ) );
	// Visitors can open the folder: rights do not help there, so the point stays.
	rights_site( array( $copy => 0644, 'wp-content/aiowps_backups/index.html' => 0644 ) );
	$i = $look( 200 );
	GuardNgin_Fixes::apply( 'config-rights', 'automatic' );
	same( 'copy: the folder is open', array( 'fix', '600', 'ask', '', true ), array( $i['status'], rights_of( $copy )[0], $look( 200 )['status'], $look( 200 )['fix'], rights_says( $look( 200 )['detail'], 'open for visitors' ) ) );
	rights_site( array( $copy => 0644, 'wp-content/aiowps_backups/index.html' => 0644 ), array( 'uid' => 1 + getmyuid() ) );
	same( 'copy: PHP is another user', array( 'ask', '' ), array( $look( 403 )['status'], $look( 403 )['fix'] ) );
	unset( $GLOBALS['http'] );
} );

/**
 * PHP is killed at the so-manieth question to the website: the files and the options stay as they are at this moment.
 *
 * @param string $id Fix.
 * @param int    $at Question.
 */
function rights_killed( $id, $at = 2 ) {
	$state = null;
	rights_php( array(), static function ( $n ) use ( $at, &$state ) {
		if ( null === $state && $n < $at ) {
			return true;
		}
		$state = null === $state ? array( $GLOBALS['options'], $GLOBALS['cron'], rights_all() ) : $state;
		throw new Error( 'killed' );
	} );
	GuardNgin_Fixes::apply( $id, 'automatic' );
	list( $GLOBALS['options'], $GLOBALS['cron'], $files ) = $state;
	foreach ( $files as $path => $is ) {
		chmod( ABSPATH . ( '.' === $path ? '' : $path ), octdec( explode( ' ', $is )[0] ) );
	}
	unset( $GLOBALS['options'][ '_transient_' . GuardNgin_Check_Php::TOKEN ] );
	rights_php();
}

/** The timer some minutes later. */
function rights_later() {
	GuardNgin_Schedule::finish_fix();
	return get_option( GuardNgin_Schedule::FIX_OPEN );
}

group( 'rights: the website does not go on', static function () {
	$open = array( 'index.php' => 0666, '.htaccess' => 0666, 'wp-content/uploads/' => 0775 );
	foreach ( array( 'file-rights' => array( 'index.php' => '666', '.htaccess' => '666' ), 'config-rights' => array( 'wp-config.php' => '644' ) ) as $id => $were ) {
		$paths = array_keys( $were );
		$now   = array_fill_keys( $paths, 'config-rights' === $id ? '640' : '644' );
		$is    = static function () use ( $paths ) {
			return array_combine( $paths, rights_of( ...$paths ) );
		};
		$start = static function () use ( $open ) {
			rights_site( $open + array( 'wp-config.php' => 0644 ) );
			rights_point();
		};

		// It cannot answer any more, as with a wrong group.
		$start();
		rights_php( array(), static function ( $n ) {
			return 1 === $n;
		} );
		$was = rights_all();
		$r   = GuardNgin_Fixes::apply( $id, 'automatic' );
		same( "$id, dead after it: back", array( false, 'The website did not answer after the change. So the old rights are back.', $was, 3 ), array( $r['ok'], $r['message'], rights_all(), $GLOBALS['questions'] ) );
		$off = get_option( GuardNgin_Fixes::OFF );
		same( "$id, dead after it: again in the next night", true, abs( $off[ $id ]['until'] - time() - 6 * HOUR_IN_SECONDS ) < 5 );
		same( "$id, dead after it: nothing is open", false, get_option( GuardNgin_Schedule::FIX_OPEN ) );

		// It answers, but cannot open wp-config.php any more.
		$start();
		$GLOBALS['ajax'] = static function () use ( $is, $were ) {
			return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( GuardNgin_Check_Php::values() + array( 'rights' => array( 'config' => $were === $is() ) + GuardNgin_Rights::me() ) ) );
		};
		same( "$id, it cannot read wp-config.php after it: back", array( false, $were ), array( GuardNgin_Fixes::apply( $id, 'automatic' )['ok'], $is() ) );

		// One answer is lost.
		$start();
		rights_php( array(), static function ( $n ) {
			return 2 !== $n;
		} );
		same( "$id, one answer is lost: done", array( true, $now ), array( GuardNgin_Fixes::apply( $id, 'automatic' )['ok'], $is() ) );

		// Killed after the change.
		$start();
		rights_killed( $id );
		$log = GuardNgin_Fixes::log();
		same( "$id, killed: the old rights are written down", array( $now, true, 0 ), array( $is(), is_array( $log[0]['old'] ), $log[0]['open'] ) );
		same( "$id, killed: tested later", array( false, $now ), array( rights_later(), $is() ) );
		$log = GuardNgin_Fixes::log();
		same( "$id, killed: one line, with Undo", array( 1, true, true, $were ), array( count( $log ), $log[0]['ok'], rights_undo()['ok'], $is() ) );

		// Killed after the first file of two.
		$start();
		rights_killed( $id );
		chmod( ABSPATH . $paths[0], octdec( $were[ $paths[0] ] ) );
		rights_later();
		same( "$id, killed half-way: the rest is done later", $now, $is() );
		rights_undo();
		same( "$id, killed half-way: Undo for all", $were, $is() );

		// Killed, and the website is dead now.
		$start();
		rights_killed( $id );
		rights_php( array(), static function () {
			return false;
		} );
		rights_later();
		$log = GuardNgin_Fixes::log();
		same( "$id, killed and dead: back", array( false, $were, false ), array( $log[0]['ok'], $is(), isset( $log[0]['open'] ) ) );

		// Killed in every test: the old rights come back without a question.
		$start();
		rights_killed( $id );
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ][0]['open'] = GuardNgin_Fixes::TRIES;
		rights_later();
		$log = GuardNgin_Fixes::log();
		same( "$id, killed every time: back without a test", array( $were, 0, false, 1 ), array( $is(), $GLOBALS['questions'], $log[0]['ok'], preg_match( '~The test broke off every time\. So the old rights are back\.~', $log[0]['message'] ) ) );

		// "exit" or a fatal error of another plugin: PHP runs this at the end.
		$start();
		rights_php( array(), static function ( $n ) {
			if ( 1 < $n ) {
				throw new Error( 'fatal' );
			}
			return true;
		} );
		GuardNgin_Fixes::apply( $id, 'automatic' );
		$half = $is();
		GuardNgin_Rights::stopped();
		same( "$id, an error in the test: back at the end of the request", array( $now, $were ), array( $half, $is() ) );
		GuardNgin_Rights::stopped();
		rights_php();
		rights_later();
		same( "$id, an error in the test: done later", array( $now, true, 1 ), array( $is(), GuardNgin_Fixes::log()[0]['ok'], count( GuardNgin_Fixes::log() ) ) );
		GuardNgin_Rights::stopped();
		same( "$id, a good end: nothing comes back at the end of the request", $now, $is() );

		// The old rights cannot be written down.
		$start();
		$was                = rights_all();
		$GLOBALS['refuse'] = GuardNgin_Fixes::LOG;
		$r                 = GuardNgin_Fixes::apply( $id, 'automatic' );
		unset( $GLOBALS['refuse'] );
		same( "$id, the old rights cannot be written down: nothing is changed", array( false, 'The old rights could not be written down, so nothing was changed.', $was ), array( $r['ok'], $r['message'], rights_all() ) );
	}
} );

group( 'rights: a fix that must look first, with little memory', static function () {
	rights_site( RIGHTS_OPEN );
	$was = ini_get( 'memory_limit' );
	ini_set( 'memory_limit', '96M' );
	$asked               = 0;
	GuardNgin_Job::$use = static function () use ( &$asked ) {
		return ( 60 + 10 * $asked++ ) * MB_IN_BYTES;
	};
	GuardNgin_Job::clock( 60 );
	$r = GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'little memory: the look before the fix never asks about it, because nobody keeps its place', array( true, 0 ), array( $r['ok'], $asked ) );
	GuardNgin_Job::more();
	same( 'little memory: after it the memory counts again', 1, $asked );
	GuardNgin_Job::clock( null );
	GuardNgin_Job::$use = null;
	ini_set( 'memory_limit', $was );
} );

group( 'rights: in small pieces', static function () {
	$open = RIGHTS_OPEN + array( 'wp-content/updraft/' => 0777, 'wp-content/updraft/a/b.zip' => 0666, 'wp-content/uploads/z.jpg' => 0666, 'wp-content/themes/child/style.css' => 0664 );
	$run  = static function ( $clock ) use ( $open ) {
		rights_site( $open );
		GuardNgin_Job::clock( $clock );
		$i = rights_point();
		GuardNgin_Job::clock( null );
		$k = get_option( GuardNgin_Rights::STATE );
		unset( $k['time'] );
		return array( $i, $k, count( rights_events() ) );
	};
	$one  = $run( null );
	same( 'pieces: all at once', 1, $GLOBALS['rights_pieces'] );
	same( 'pieces: something to compare', array( 'fix', 5, 5 ), array( $one[0]['status'], $one[1]['many']['all'], $one[1]['many']['group'] ) );
	$many = $run( 0 );
	same( 'pieces: one file for each request', true, $GLOBALS['rights_pieces'] > 15 );
	same( 'pieces: the same comes out', $one, $many );
	GuardNgin_Fixes::apply( 'file-rights', 'automatic' );
	same( 'pieces: and the same is done', 0, count( array_intersect( rights_of( '', '.htaccess', 'wp-includes/version.php', 'wp-content/uploads', 'wp-content/uploads/2026/a.jpg', 'wp-content/uploads/2026/b.jpg', 'wp-content/图片', 'wp-content/图片/12', 'wp-content/uploads/z.jpg', 'wp-content/themes/child/style.css' ), array( '777', '775', '666', '664' ) ) ) );
} );

group( 'rights: a name that no database keeps', static function () {
	// Letters that are no text. A Mac refuses such a name, so this is only tested on a server.
	rights_site( array( 'index.php' => 0666 ) );
	$bad = ABSPATH . "wp-content/uploads/\xff.jpg";
	if ( @touch( $bad ) ) {
		chmod( $bad, 0666 );
		$i = rights_point();
		same( 'broken name: left alone, and counted', array( true, true ), array( rights_says( $i['detail'], 'change: 1.' ), rights_says( $i['detail'], 'to new files: 1.' ) ) );
	}
} );

group( 'rights: after the update', static function () {
	$S                     = 'GuardNgin_Schedule';
	$t                     = 'GuardNgin_Tools';
	$GLOBALS['stub_admin'] = true;
	$start                 = static function ( $version, $id, $status = 'ask', $module = 'security' ) use ( $S, $t ) {
		$GLOBALS['options'] = array( $S::VERSION => $version, 'guardngin_results' => array( $module => array( 'time' => time(), 'items' => array( $t::item( $id, $status, 'x' ) ) ) ) );
		$GLOBALS['cron']    = array();
		$S::ended( 'weekly' );
		$S::upgrade();
		return $S::kind();
	};
	// Since 1.4.0 every update with results is one complete round, so an old question is always asked again.
	same( 'update: an old question is looked at the next night', array( 'weekly', 'weekly' ), array( $start( '1.3.4', 'security-config-mode' ), $start( '1.3.5', 'security-config-copy' ) ) );
	same( 'update: so is everything else, but not without an update', array( 'weekly', 'weekly', 'weekly', 'daily' ), array( $start( '1.3.4', 'security-config-mode', 'ok' ), $start( '1.3.4', 'security-admins' ), $start( '1.3.6', 'security-config-mode' ), $start( GUARDNGIN_VERSION, 'security-config-mode' ) ) );
	foreach ( array( 'files' => array( 'files-uploads-rule', 'files-core-extra' ), 'pictures' => array( 'pictures-rule' ), 'content' => array( 'content-404', 'content-pictures' ), 'housekeeping' => array( 'house-db-size' ) ) as $module => $ids ) {
		foreach ( $ids as $id ) {
			same( "update to 1.3.8: $id", array( 'weekly', 'weekly', 'daily' ), array( $start( '1.3.6', $id, 'ask', $module ), $start( '1.3.7', $id, 'ask', $module ), $start( GUARDNGIN_VERSION, $id, 'ask', $module ) ) );
		}
	}
	$GLOBALS['stub_admin'] = false;
} );

rights_free( rtrim( ABSPATH, '/' ) );
wipe( rtrim( ABSPATH, '/' ) );
rename( rtrim( ABSPATH, '/' ) . '-others', rtrim( ABSPATH, '/' ) );
unset( $GLOBALS['ajax'], $GLOBALS['questions'] );
$GLOBALS['main_site'] = null;
