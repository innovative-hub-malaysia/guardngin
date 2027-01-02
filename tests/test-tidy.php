<?php
/**
 * Tests: folders with files of visitors are closed, old downloads go, MyISAM tables become InnoDB.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'house' ) as $gn_file ) {
	require_once $gn_file;
}
if ( ! function_exists( 'content_url' ) ) {
	function content_url( $p = '' ) {
		return 'https://www.example.com/wp-content/' . ltrim( $p, '/' );
	}
}

/** A database whose tables have a type. */
class Tidy_Db extends House_Db {
	public $type   = array(); // Name => MyISAM or InnoDB.
	public $size   = array();
	public $text   = array(); // With a full-text index.
	public $no     = array(); // Name => what the database says.
	public $inno   = 'DEFAULT';
	public $asked  = array();
	public $quiet  = false;
	public $slow   = 0;
	public $sees   = null;
	public $before = null;
	public function suppress_errors( $s = true ) {
		$was         = $this->quiet;
		$this->quiet = $s;
		return $was;
	}
	public function get_results( $q = null ) {
		$out = array();
		foreach ( $this->type as $name => $type ) {
			$out[] = (object) array( 'Name' => $name, 'Engine' => $type, 'Data_length' => isset( $this->size[ $name ] ) ? $this->size[ $name ] : 1000, 'Index_length' => 24, 'Data_free' => 0, 'Rows' => 1 );
		}
		return is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLE STATUS' ) ? $out : array();
	}
	public function get_row( $q ) {
		$name = stripslashes( $q[1][0] );
		return isset( $this->type[ $name ] ) ? (object) array( 'Name' => $name, 'Engine' => $this->type[ $name ] ) : null;
	}
	public function get_var( $q ) {
		return is_string( $q ) && false !== strpos( $q, 'information_schema.ENGINES' ) ? $this->inno : parent::get_var( $q );
	}
	public function get_col( $q ) {
		$this->last_error = '';
		return is_string( $q ) && false !== strpos( $q, 'FULLTEXT' ) ? $this->text : parent::get_col( $q );
	}
	public function query( $q ) {
		if ( ! is_string( $q ) ) {
			return parent::query( $q );
		}
		$this->asked[]    = $q;
		$this->last_error = '';
		if ( preg_match( '~^ALTER TABLE `((?:[^`]|``)+)` ENGINE = (InnoDB|MyISAM)$~', $q, $m ) ) {
			$name = str_replace( '``', '`', $m[1] );
			$this->before && call_user_func( $this->before );
			usleep( $this->slow );
			if ( isset( $this->no[ $name ] ) ) {
				$this->last_error = $this->no[ $name ];
				return false;
			}
			$this->type[ $name ] = $m[2];
		}
		return true;
	}
}

/** A web server that looks at the real files, with the nearest .htaccess. follows, deaf (ignores .htaccess), down, dies (an error with the rule), notfound (says 404 for forbidden), closed (forbids the folder without a file), refuses (forbids everything), elsewhere. */
function tidy_server( $kind ) {
	$GLOBALS['looked'] = 0;
	$GLOBALS['server'] = static function ( $url ) use ( $kind ) {
		$GLOBALS['looked']++;
		$path = ABSPATH . rawurldecode( ltrim( strtok( substr( $url, strlen( 'https://www.example.com' ) ), '?' ), '/' ) );
		$say  = static function ( $code, $body = '' ) {
			return array( 'code' => $code, 'headers' => array(), 'body' => $body );
		};
		if ( 'refuses' === $kind ) {
			return $say( 403, 'no robots' );
		}
		$rule = '';
		for ( $dir = dirname( $path ); strlen( $dir ) >= strlen( WP_CONTENT_DIR . '/uploads' ) && ! $rule; $dir = dirname( $dir ) ) {
			$rule = is_file( "$dir/.htaccess" ) ? file_get_contents( "$dir/.htaccess" ) : '';
		}
		$inside = WP_CONTENT_DIR . '/uploads' !== dirname( $path );
		if ( 'down' === $kind || 'dies' === $kind && $rule ) {
			return new WP_Error( 'x', 'no answer' );
		}
		if ( 'elsewhere' === $kind || ! is_file( $path ) ) {
			return $say( 404, 'not here' );
		}
		$closed = 'closed' === $kind && $inside || 'deaf' !== $kind && false !== strpos( $rule, 'denied' ) && ( 'slow' !== $kind || $GLOBALS['looked'] > 5 );
		return $closed ? $say( 'notfound' === $kind ? 404 : 403, 'no' ) : $say( 200, file_get_contents( $path ) );
	};
}

/** Files in uploads. */
function sent( $files, $plugins = array() ) {
	wipe( WP_CONTENT_DIR . '/uploads' );
	$all = array( 'plugins/hello/hello.php' => '<?php' );
	foreach ( $files as $f => $text ) {
		$all[ is_int( $f ) ? "uploads/$text" : "uploads/$f" ] = is_int( $f ) ? 'private' : $text;
	}
	foreach ( $plugins as $p ) {
		$all[ "plugins/$p/x.php" ] = '<?php';
	}
	house( $all, array() );
}
function visitor_point() {
	$job = new GuardNgin_Job();
	do {
		$out = GuardNgin_Check_Housekeeping::visitor_files( $job );
	} while ( null === $out );
	return $out ? $out[0] : null;
}

group( 'visitors: a folder is closed', static function () {
	$dir = WP_CONTENT_DIR . '/uploads/advanced-cf7-upload';
	foreach ( array( 'follows', 'slow', 'notfound' ) as $kind ) {
		$GLOBALS['options'] = array();
		sent( array( 'advanced-cf7-upload/a.pdf', 'advanced-cf7-upload/2/b.jpg', 'advanced-cf7-upload/index.html' ) );
		tidy_server( $kind );
		$p = visitor_point();
		same( "$kind: before", array( 'fix', 'visitor-files', 'Files sent by visitors, not closed yet: 2' ), array( $p['status'], $p['fix'], $p['title'] ) );
		$r = GuardNgin_Fixes::apply( 'visitor-files', 'automatic' );
		same( "$kind: closed", array( true, true, 1 ), array( $r['ok'], is_file( "$dir/.htaccess" ), preg_match( '~^Nobody can open the files of visitors from outside any more: uploads/advanced-cf7-upload\. Tested~', $r['message'] ) ) );
		same( "$kind: nothing else changed", array( 'private', array( '.htaccess', '2', 'a.pdf', 'index.html' ) ), array( file_get_contents( "$dir/a.pdf" ), array_values( array_diff( scandir( $dir ), array( '.', '..' ) ) ) ) );
		$p = visitor_point();
		same( "$kind: after", array( 'info', 'Files sent by visitors: 2, closed' ), array( $p['status'], $p['title'] ) );
		same( "$kind: once is enough", 'Nobody can open the files of visitors from outside: uploads/advanced-cf7-upload. Tested on the website just now. Nothing was changed.', GuardNgin_Tidy::close()['message'] );
	}
	// Somebody takes the file away or changes it: it is news again.
	file_put_contents( "$dir/.htaccess", 'Options -Indexes' );
	same( 'changed: open again', 'fix', visitor_point()['status'] );
	unlink( "$dir/.htaccess" );
	same( 'gone: open again', 'fix', visitor_point()['status'] );
	// No file of a visitor was ever asked for.
	tidy_server( 'follows' );
	$GLOBALS['asked'] = array();
	GuardNgin_Tidy::close();
	same( 'only the test file was asked for', count( $GLOBALS['asked'] ), count( preg_grep( '~/uploads/(advanced-cf7-upload/)?guardngin-test-[a-z0-9]+\.pdf\?~', $GLOBALS['asked'] ) ) );
} );

group( 'visitors: it does not work', static function () {
	$dir = WP_CONTENT_DIR . '/uploads/cfdb7_uploads';
	foreach ( array( 'deaf' => array( 'still gives the files out with the rule', false ), 'refuses' => array( 'no clear answer', true ), 'down' => array( 'no clear answer', true ), 'dies' => array( 'no clear answer, so it was taken out', true ), 'elsewhere' => array( 'no clear answer', true ) ) as $kind => $want ) {
		$GLOBALS['options'] = array();
		sent( array( 'cfdb7_uploads/a.pdf' ) );
		tidy_server( $kind );
		$r = GuardNgin_Tidy::close();
		same( "$kind: no", array( false, 1, $want[1], $want[1] ), array( $r['ok'], substr_count( $r['message'], $want[0] ), ! empty( $r['later'] ), ! empty( $r['unsure'] ) ) );
		same( "$kind: nothing beside the folder", array( '.', '..', 'cfdb7_uploads' ), scandir( WP_CONTENT_DIR . '/uploads' ) );
		same( "$kind: all as before", array( '.', '..', 'a.pdf' ), scandir( $dir ) );
		GuardNgin_Fixes::apply( 'visitor-files', 'automatic' );
		$p = GuardNgin_Fixes::judge( visitor_point() );
		same( "$kind: a person", array( 'ask', 1 ), array( $p['status'], substr_count( $p['detail'], 'It did not work: Not closed: uploads/cfdb7_uploads' ) ) );
	}
	// A .htaccess of somebody else.
	foreach ( array( 'Require all denied' => true, 'Options -Indexes' => false ) as $text => $good ) {
		$GLOBALS['options'] = array();
		sent( array( 'cfdb7_uploads/a.pdf' => 'private', 'cfdb7_uploads/.htaccess' => $text ) );
		tidy_server( 'follows' );
		$r = GuardNgin_Tidy::close();
		same( "foreign file: $text", array( $good, $text, $good ? 'info' : 'fix' ), array( $r['ok'], file_get_contents( "$dir/.htaccess" ), visitor_point()['status'] ) );
		same( "foreign file: no Undo of it, $text", false, isset( $r['new'] ) );
	}
	// The server closes it without any file.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	tidy_server( 'closed' );
	same( 'closed already', array( true, false, 'info' ), array( GuardNgin_Tidy::close()['ok'], is_file( "$dir/.htaccess" ), visitor_point()['status'] ) );
	// Left by an earlier test that stopped, never counted as a file of a visitor.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' => 'x', 'cfdb7_uploads/guardngin-test-old.pdf' => 'word' ) );
	tidy_server( 'follows' );
	same( 'old test file is not counted', 'Files sent by visitors, not closed yet: 1', visitor_point()['title'] );
	GuardNgin_Tidy::close();
	same( 'old test file is gone', array( '.', '..', '.htaccess', 'a.pdf' ), scandir( $dir ) );

	// PHP was killed while the .htaccess was written. The half file is not one of a visitor, and it goes when it is older than an hour.
	$GLOBALS['options'] = array();
	$half               = '.htaccess.0123456789ab.gn-tmp';
	sent( array( 'cfdb7_uploads/a.pdf' => 'x', "cfdb7_uploads/$half" => '# Guard', 'cfdb7_uploads/.htaccess.old' => 'x' ) );
	touch( "$dir/$half", time() - 2 * HOUR_IN_SECONDS );
	tidy_server( 'follows' );
	same( 'half file: not counted, one with another name is', 'Files sent by visitors, not closed yet: 2', visitor_point()['title'] );
	GuardNgin_Tidy::close();
	same( 'half file: gone', array( '.', '..', '.htaccess', '.htaccess.old', 'a.pdf' ), scandir( $dir ) );

	// Somebody else writes a .htaccess while the website is asked: it is not overwritten, and not taken away at the end.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	tidy_server( 'deaf' );
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url ) use ( $real, $dir ) {
		is_file( "$dir/.htaccess" ) || file_put_contents( "$dir/.htaccess", '# of somebody else' );
		return $real( $url );
	};
	$r = GuardNgin_Tidy::close();
	same( 'two at once: the other file stays', array( false, '# of somebody else', array( '.', '..', '.htaccess', 'a.pdf' ) ), array( $r['ok'], file_get_contents( "$dir/.htaccess" ), scandir( $dir ) ) );
	// The same with our own words: another request closes the folder at this moment.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	$GLOBALS['server'] = static function ( $url ) use ( $real, $dir ) {
		$r = $real( $url );
		is_file( "$dir/.htaccess" ) || file_put_contents( "$dir/.htaccess", GuardNgin_Tidy::DENY );
		return $r;
	};
	GuardNgin_Tidy::close();
	same( 'two at once: the rule of the other request stays', GuardNgin_Tidy::DENY, is_file( "$dir/.htaccess" ) ? file_get_contents( "$dir/.htaccess" ) : '' );
	// And after ours was written: it is changed by somebody while it is tested.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	$GLOBALS['server'] = static function ( $url ) use ( $real, $dir ) {
		is_file( "$dir/.htaccess" ) && file_put_contents( "$dir/.htaccess", '# of somebody else' );
		return $real( $url );
	};
	$r = GuardNgin_Tidy::close();
	same( 'changed in the test: the other file stays', array( false, '# of somebody else' ), array( $r['ok'], file_get_contents( "$dir/.htaccess" ) ) );

	// A link that leads nowhere, and a folder where nobody may write: nothing is written.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	tidy_server( 'deaf' );
	symlink( WP_CONTENT_DIR . '/nowhere', "$dir/.htaccess" );
	$r = GuardNgin_Tidy::close();
	same( 'link to nowhere: nothing is written behind it', array( false, false ), array( $r['ok'], file_exists( WP_CONTENT_DIR . '/nowhere' ) ) );
	@unlink( "$dir/.htaccess" );
} );

group( 'visitors: subfolders, a new server, the time', static function () {
	$dir = WP_CONTENT_DIR . '/uploads/cfdb7_uploads';
	// A subfolder can open what the folder closes.
	foreach ( array( 'Require all granted' => false, "# Require all denied\nRequire all denied" => true ) as $text => $good ) {
		$GLOBALS['options'] = array();
		sent( array( 'cfdb7_uploads/a.pdf' => 'x', 'cfdb7_uploads/my sub/b.pdf' => 'x', 'cfdb7_uploads/my sub/.htaccess' => $text ) );
		tidy_server( 'follows' );
		same( 'subfolder: ' . strtok( $text, "\n" ), array( $good, $good, array( '.', '..', '.htaccess', 'b.pdf' ) ), array( GuardNgin_Tidy::close()['ok'], is_file( "$dir/.htaccess" ), scandir( "$dir/my sub" ) ) );
	}
	$many = array( 'cfdb7_uploads/a.pdf' => 'x' );
	for ( $n = 0; $n < 7; $n++ ) {
		$many[ "cfdb7_uploads/$n/.htaccess" ] = 'x';
	}
	$GLOBALS['options'] = array();
	sent( $many );
	same( 'too many subfolders: a person', array( false, 1, false ), array( GuardNgin_Tidy::close()['ok'], substr_count( GuardNgin_Tidy::close()['message'], 'many of its subfolders' ), is_file( "$dir/.htaccess" ) ) );

	// Every week the website is asked again.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	tidy_server( 'follows' );
	GuardNgin_Tidy::close();
	$old = static function ( $days ) {
		$k = get_option( GuardNgin_Tidy::CLOSED );
		$k['cfdb7_uploads']['time'] = time() - $days * DAY_IN_SECONDS;
		update_option( GuardNgin_Tidy::CLOSED, $k );
	};
	$age = static function () {
		$k = get_option( GuardNgin_Tidy::CLOSED );
		return isset( $k['cfdb7_uploads'] ) ? (int) round( ( time() - $k['cfdb7_uploads']['time'] ) / DAY_IN_SECONDS ) : null;
	};
	tidy_server( 'deaf' );
	same( 'again: not on the same day', array( 'info', 0 ), array( visitor_point()['status'], $GLOBALS['looked'] ) );
	tidy_server( 'follows' );
	$old( 7 );
	same( 'again: still closed', array( 'info', 0 ), array( visitor_point()['status'], $age() ) );
	$old( 7 );
	tidy_server( 'refuses' );
	same( 'again: no clear answer, the old one counts', array( 'info', 7 ), array( visitor_point()['status'], $age() ) );
	$old( 31 );
	same( 'again: but not for ever', 'fix', visitor_point()['status'] );
	// Then the rule is tried again. A rule that worked stays as long as nobody knows that it does not.
	foreach ( array( 'refuses', 'down', 'elsewhere', 'dies' ) as $kind ) {
		$old( 31 );
		tidy_server( $kind );
		$r = GuardNgin_Tidy::close();
		same( "again, $kind: the rule stays", array( false, true, true, 1 ), array( $r['ok'], ! empty( $r['unsure'] ), is_file( "$dir/.htaccess" ), substr_count( $r['message'], 'the rule is there, but the website gave no clear answer' ) ) );
	}
	tidy_server( 'follows' );
	same( 'again: and counts as soon as the website answers', array( true, 'info', 0 ), array( GuardNgin_Tidy::close()['ok'], visitor_point()['status'], $age() ) );
	// A server that says "not found" for "forbidden" is asked again as well.
	foreach ( array( 6, 6, 6 ) as $days ) {
		$old( $days );
		tidy_server( 'notfound' );
		same( 'again: not found is closed', array( 'info', 0, true ), array( visitor_point()['status'], $age(), is_file( "$dir/.htaccess" ) ) );
	}
	$old( 7 );
	tidy_server( 'deaf' );
	same( 'again: a new server does not follow', array( 'fix', null ), array( visitor_point()['status'], $age() ) );
	GuardNgin_Fixes::apply( 'visitor-files', 'automatic' );
	same( 'again: a rule that does nothing goes', false, is_file( "$dir/.htaccess" ) );
	same( 'again: then a person', 'ask', GuardNgin_Fixes::judge( visitor_point() )['status'] );
	same( 'again: no test file stays', array( array( '.', '..', 'a.pdf' ), array( '.', '..', 'cfdb7_uploads' ) ), array( scandir( $dir ), scandir( WP_CONTENT_DIR . '/uploads' ) ) );

	// PHP stops in the middle: the shutdown function takes the untested files away.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf' ) );
	tidy_server( 'deaf' );
	$real              = $GLOBALS['server'];
	$left              = null;
	$GLOBALS['server'] = static function ( $url ) use ( $real, $dir, &$left ) {
		if ( is_file( "$dir/.htaccess" ) && null === $left ) {
			$was = count( scandir( $dir ) );
			GuardNgin_Tidy::clear();
			GuardNgin_Tidy::take_back();
			$left = array( $was, scandir( $dir ), scandir( WP_CONTENT_DIR . '/uploads' ) );
		}
		return $real( $url );
	};
	GuardNgin_Tidy::close();
	same( 'stopped: nothing stays', array( 5, array( '.', '..', 'a.pdf' ), array( '.', '..', 'cfdb7_uploads' ) ), $left );

	// A slow website: one folder, the next ones another night.
	$GLOBALS['options'] = array();
	sent( array( 'cfdb7_uploads/a.pdf', 'wpforms/b.pdf', 'gravity_forms/c.pdf' ) );
	tidy_server( 'follows' );
	$r = GuardNgin_Tidy::close( 0.000001 );
	same( 'slow: one at a time', array( true, array( 'cfdb7_uploads' ), 1 ), array( $r['ok'], $r['new']['folders'], substr_count( $r['message'], 'Folders for the next time: 2.' ) ) );
	same( 'slow: then the rest', array( 'gravity_forms', 'wpforms' ), GuardNgin_Tidy::close()['new']['folders'] );
} );

group( 'visitors: the plugin is still there', static function () {
	foreach ( array( 'gravity_forms' => 'gravityforms', 'wpforms' => 'wpforms-lite', 'elementor/forms' => 'elementor-pro', 'advanced-cf7-upload' => 'advanced-cf7-db' ) as $folder => $plugin ) {
		$GLOBALS['options'] = array();
		sent( array( "$folder/a.pdf" ), array( $plugin ) );
		tidy_server( 'follows' );
		$p = visitor_point();
		same( "$plugin: a person decides", array( 'ask', '', false, false ), array( $p['status'], $p['fix'], GuardNgin_Tidy::close()['ok'], is_file( WP_CONTENT_DIR . "/uploads/$folder/.htaccess" ) ) );
		same( "$plugin: nobody was asked", 0, $GLOBALS['looked'] );
	}
	// One of two: only that one is closed, and the other one stays a question.
	$GLOBALS['options'] = array();
	sent( array( 'wpforms/a.pdf', 'cfdb7_uploads/b.pdf' ), array( 'wpforms' ) );
	tidy_server( 'follows' );
	same( 'two: first', array( 'fix', true, 'ask' ), array( visitor_point()['status'], GuardNgin_Tidy::close()['ok'], visitor_point()['status'] ) );
	same( 'two: which', array( false, true ), array( is_file( WP_CONTENT_DIR . '/uploads/wpforms/.htaccess' ), is_file( WP_CONTENT_DIR . '/uploads/cfdb7_uploads/.htaccess' ) ) );
	sent( array( '2026/12/a.jpg' ) );
	same( 'nothing there', null, visitor_point() );
} );

group( 'visitors: Undo', static function () {
	$file = WP_CONTENT_DIR . '/uploads/wpforms/.htaccess';
	foreach ( array( 'own' => true, 'changed' => false ) as $kind => $good ) {
		$GLOBALS['options'] = array();
		sent( array( 'wpforms/a.pdf' ) );
		tidy_server( 'follows' );
		GuardNgin_Fixes::apply( 'visitor-files', 'automatic' );
		$good || file_put_contents( $file, "\n# mine", FILE_APPEND );
		$log = GuardNgin_Fixes::log();
		$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
		same( "undo $kind", array( $good, ! $good ), array( $r['ok'], is_file( $file ) ) );
	}
	$GLOBALS['options'] = array();
	sent( array( 'wpforms/a.pdf' ) );
	GuardNgin_Fixes::apply( 'visitor-files', 'automatic' );
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'undo: not again by itself', 'ask', GuardNgin_Fixes::judge( visitor_point() )['status'] );
	// Another program works with the file at this moment: it stays, and Undo says so. Then it works.
	file_put_contents( $file, GuardNgin_Tidy::DENY );
	$h = fopen( $file, 'rb' );
	flock( $h, LOCK_EX );
	$r = GuardNgin_Tidy::open( array( 'wpforms' ) );
	same( 'undo: locked, it stays and it is said', array( false, true, 1 ), array( $r['ok'], is_file( $file ), substr_count( $r['message'], 'uploads/wpforms' ) ) );
	flock( $h, LOCK_UN );
	fclose( $h );
	same( 'undo: then it goes', array( true, false ), array( GuardNgin_Tidy::open( array( 'wpforms' ) )['ok'], is_file( $file ) ) );
	same( 'undo: a name from nowhere does nothing', array( true, true ), array( GuardNgin_Tidy::open( array( '../../plugins/hello' ) )['ok'], is_file( WP_PLUGIN_DIR . '/hello/hello.php' ) ) );
} );
unset( $GLOBALS['server'] );

group( 'downloads in the home folder', static function () {
	$home = dirname( untrailingslashit( ABSPATH ) ) . '/gn-home-' . getmypid();
	wipe( $home );
	foreach ( array( '.wp-cli/cache/plugin/a.zip', '.wp-cli/cache/core/b.zip', '.wp-cli/cache/new.zip', '.wp-cli/config.yml', 'outside.zip', 'public_html/x' ) as $f ) {
		is_dir( dirname( "$home/$f" ) ) || mkdir( dirname( "$home/$f" ), 0777, true );
		file_put_contents( "$home/$f", 'x' );
		touch( "$home/$f", time() ); // At the hour of the tests, see clock/clock.php.
	}
	symlink( "$home/outside.zip", "$home/.wp-cli/cache/link.zip" );
	// The time of the last change of a file cannot be set back in a test, so the clock of the list is asked with a fake one.
	same( 'files of today stay', array(), old_downloads( $home, 0 ) );
	// lane less-notices: our own packages go after an hour, all at once.
	foreach ( array( 'guardngin-1.7.1.zip', 'guardngin-1.7.2.zip', 'form-vault-2.4.0.zip', 'divi-form-vault-1.2.0.zip', 'guardnginx-1.0.zip', 'form-vault-notes.txt' ) as $name ) {
		file_put_contents( "$home/.wp-cli/cache/plugin/$name", 'x' );
	}
	$ours = array( '/.wp-cli/cache/plugin/divi-form-vault-1.2.0.zip', '/.wp-cli/cache/plugin/form-vault-2.4.0.zip', '/.wp-cli/cache/plugin/guardngin-1.7.1.zip', '/.wp-cli/cache/plugin/guardngin-1.7.2.zip' );
	same( 'our packages: not in the first hour', array(), old_downloads( $home, HOUR_IN_SECONDS - 60 ) );
	same( 'our packages: after an hour, and nothing of others', $ours, old_downloads( $home, HOUR_IN_SECONDS + 60 ) );
	$r = GuardNgin_Tidy::drop_downloads( $home, time() + HOUR_IN_SECONDS + 60 );
	same( 'our packages: together', array( true, 1, array() ), array( $r['ok'], preg_match( '~^Deleted 4 old downloads in~', $r['message'] ), old_downloads( $home, HOUR_IN_SECONDS + 60 ) ) );
	file_put_contents( "$home/.wp-cli/cache/plugin/guardngin-1.7.3.zip", 'x' );
	same( 'one', 1, preg_match( '~^Deleted 1 old download in the home folder, .* It was an old copy of a plugin or of WordPress\.$~', GuardNgin_Tidy::drop_downloads( $home, time() + HOUR_IN_SECONDS + 60 )['message'] ) );
	unlink( "$home/.wp-cli/cache/plugin/guardnginx-1.0.zip" );
	unlink( "$home/.wp-cli/cache/plugin/form-vault-notes.txt" );
	same( 'only the files in the cache, no link', array( '/.wp-cli/cache/core/b.zip', '/.wp-cli/cache/new.zip', '/.wp-cli/cache/plugin/a.zip' ), old_downloads( $home, 2 * DAY_IN_SECONDS ) );
	rename( "$home/.wp-cli/cache", "$home/real" );
	symlink( "$home/real", "$home/.wp-cli/cache" );
	same( 'a cache that is a link is not touched', array(), old_downloads( $home, 2 * DAY_IN_SECONDS ) );
	same( 'no home folder', array(), GuardNgin_Tidy::downloads( '' ) );
	unlink( "$home/.wp-cli/cache" );
	rename( "$home/real", "$home/.wp-cli/cache" );
	$r = GuardNgin_Tidy::drop_downloads( $home, time() + 2 * DAY_IN_SECONDS );
	same( 'deleted', array( true, 1, array(), true, true, true ), array( $r['ok'], preg_match( '~^Deleted 3 old downloads~', $r['message'] ), old_downloads( $home, 2 * DAY_IN_SECONDS ), is_file( "$home/outside.zip" ), is_file( "$home/.wp-cli/config.yml" ), is_file( "$home/public_html/x" ) ) );
	same( 'nothing left to delete', false, GuardNgin_Tidy::drop_downloads( $home, time() + 2 * DAY_IN_SECONDS )['ok'] );
	unlink( "$home/.wp-cli/cache/link.zip" );
	wipe( $home );
} );
function old_downloads( $home, $later ) {
	$list = array_keys( GuardNgin_Tidy::downloads( $home, time() + $later ) );
	sort( $list );
	return array_map( static function ( $f ) use ( $home ) {
		return substr( $f, strlen( $home ) );
	}, $list );
}

function isam( $types, $more = array() ) {
	$GLOBALS['wpdb'] = new Tidy_Db();
	$GLOBALS['wpdb']->type = $types;
	foreach ( $more as $k => $v ) {
		$GLOBALS['wpdb']->$k = $v;
	}
	return $GLOBALS['wpdb'];
}

group( 'tables: which ones', static function () {
	$I = 'MyISAM';
	isam( array( 'ab_posts' => $I, 'ab_options' => $I, 'ab_big' => $I, 'ab_new' => 'InnoDB', 'ab_find' => $I, 'ab_bad' => $I, 'ab_view' => null ), array( 'size' => array( 'ab_posts' => 5000, 'ab_options' => 90, 'ab_big' => 60 * MB_IN_BYTES ), 'text' => array( 'ab_find' ) ) );
	update_option( GuardNgin_Tidy::STAYS, array( 'ab_bad' => array( 'time' => time() - DAY_IN_SECONDS, 'why' => 'the database said no: x' ) ) );
	$t = GuardNgin_Tidy::tables();
	same( 'small ones first', array( 'ab_options', 'ab_posts' ), $t['change'] );
	same( 'the others, with the reason', array( 'ab_find' => 'it has a full-text search, and that finds other things with InnoDB', 'ab_bad' => 'the database said no: x', 'ab_big' => 'it is large (60 MB)' ), array_replace( array_flip( array( 'ab_find', 'ab_bad', 'ab_big' ) ), $t['stay'] ) );
	update_option( GuardNgin_Tidy::STAYS, array( 'ab_bad' => array( 'time' => time() - 31 * DAY_IN_SECONDS, 'why' => 'x' ) ) );
	same( 'a month later it is tried again', true, in_array( 'ab_bad', GuardNgin_Tidy::tables()['change'], true ) );
	isam( array( 'ab_posts' => $I ), array( 'inno' => 'NO' ) );
	same( 'no InnoDB', array( array(), array( 'ab_posts' => 'this server has no InnoDB' ) ), array_values( GuardNgin_Tidy::tables() ) );
	// Two websites in one database: ab_ and ab_shop_. One table with a similar name is no website.
	isam( array( 'ab_users' => $I, 'ab_options' => $I, 'ab_usermeta' => $I, 'ab_shop_users' => $I, 'ab_shop_usermeta' => $I, 'ab_shop_options' => $I, 'ab_shop_posts' => $I, 'ab_bp_users' => $I, 'ab_bp_x' => $I ) );
	$t = GuardNgin_Tidy::tables();
	same( 'the other website is not touched', array( array( 'ab_users', 'ab_options', 'ab_usermeta', 'ab_bp_users', 'ab_bp_x' ), 4 ), array( $t['change'], count( $t['stay'] ) ) );
	isam( array( 'ab_posts' => 'InnoDB' ) );
	same( 'all are new', array( array(), array() ), array_values( GuardNgin_Tidy::tables() ) );
} );

group( 'tables: the change', static function () {
	$I  = 'MyISAM';
	$db = isam( array( 'ab_a' => $I, 'ab_b' => $I, 'ab_c' => $I, 'ab_od`d' => $I ), array( 'no' => array( 'ab_b' => 'Row size too large' ) ) );
	same( 'no backup, no change', array( false, true, array() ), array( GuardNgin_Tidy::to_innodb( 0 )['ok'], ! empty( GuardNgin_Tidy::to_innodb( time() - 41 * DAY_IN_SECONDS )['later'] ), $db->asked ) );
	$r = GuardNgin_Tidy::to_innodb( time() - DAY_IN_SECONDS );
	same( 'changed', array( true, array( 'ab_a', 'ab_c', 'ab_od`d' ), 'Tables changed to InnoDB: 3. Not possible: ab_b. They work as before.' ), array( $r['ok'], $r['new']['tables'], $r['message'] ) );
	same( 'one that failed keeps its type', $I, $db->type['ab_b'] );
	same( 'errors are not shown, and the setting is as before', false, $db->quiet );
	same( 'a table is not waited for a long time', array( 'SET SESSION lock_wait_timeout = 5', 'SET SESSION lock_wait_timeout = DEFAULT' ), array( $db->asked[0], end( $db->asked ) ) );
	$t = GuardNgin_Tidy::tables();
	same( 'the failed one is not tried every night', array( array(), 'the database said no: Row size too large' ), array( $t['change'], $t['stay']['ab_b'] ) );
	// Busy is no failure.
	$db = isam( array( 'ab_a' => $I, 'ab_c' => $I ), array( 'no' => array( 'ab_a' => 'Lock wait timeout exceeded; try restarting transaction' ) ) );
	delete_option( GuardNgin_Tidy::STAYS );
	$r = GuardNgin_Tidy::to_innodb( time() );
	same( 'busy: the next night', array( true, 'Tables changed to InnoDB: 1. The other 1 follow in the next nights.', array( 'ab_a' ) ), array( $r['ok'], $r['message'], GuardNgin_Tidy::tables()['change'] ) );
	$db = isam( array( 'ab_a' => $I ), array( 'no' => array( 'ab_a' => 'MySQL server has gone away' ) ) );
	$r  = GuardNgin_Tidy::to_innodb( time() );
	same( 'gone away: later', array( false, true, array( 'ab_a' ) ), array( $r['ok'], ! empty( $r['later'] ), GuardNgin_Tidy::tables()['change'] ) );
	// Undo.
	$db = isam( array( 'ab_a' => 'InnoDB', 'ab_b' => 'InnoDB', 'ab_c' => $I ) );
	same( 'undo: only the named ones that are there', array( true, array( 'ab_a' => $I, 'ab_b' => 'InnoDB', 'ab_c' => $I ) ), array( GuardNgin_Tidy::to_myisam( array( 'ab_a', 'ab_gone', 'ab_c' ) )['ok'], $db->type ) );
	$db = isam( array( 'ab_a' => 'InnoDB' ), array( 'no' => array( 'ab_a' => 'x' ) ) );
	same( 'undo: says when it did not work', false, GuardNgin_Tidy::to_myisam( array( 'ab_a' ) )['ok'] );
	// Tables that somebody has deleted since.
	isam( array( 'ab_a' => 'InnoDB', 'ab_c' => $I ) );
	same( 'undo: names the tables that are gone', array( 'ok' => true, 'message' => 'The tables have the old type again. Not there any more: ab_gone, ab_x.' ), GuardNgin_Tidy::to_myisam( array( 'ab_a', 'ab_gone', 'ab_c', 'ab_x' ) ) );
	isam( array( 'ab_a' => 'InnoDB', 'ab_b' => 'InnoDB' ), array( 'no' => array( 'ab_a' => 'x' ) ) );
	same( 'undo: also when another one did not work', 'Changed back: 1. Still InnoDB: 1. Try it again. The database said: x Not there any more: ab_gone.', GuardNgin_Tidy::to_myisam( array( 'ab_a', 'ab_b', 'ab_gone' ) )['message'] );
	isam( array() );
	same( 'undo: no list is not the same as gone', 'The database gave no list of its tables. Nothing was changed.', GuardNgin_Tidy::to_myisam( array( 'ab_a' ) )['message'] );
	$db = isam( array( 'ab_b' => 'InnoDB' ) );
	same( 'undo: all are gone, so it is no success', array( array( 'ok' => false, 'message' => 'Nothing was changed. Not there any more: ab_a, ab_gone.' ), array( 'ab_b' => 'InnoDB' ) ), array( GuardNgin_Tidy::to_myisam( array( 'ab_a', 'ab_gone' ) ), $db->type ) );
} );

group( 'tables: the point', static function () {
	$point = static function () {
		foreach ( GuardNgin_Runner::step( 'housekeeping', 'database', new GuardNgin_Job() ) as $i ) {
			if ( 'house-myisam' === $i['id'] ) {
				return $i;
			}
		}
		return null;
	};
	isam( array( 'ab_a' => 'MyISAM', 'ab_b' => 'InnoDB' ) );
	same( 'point: GuardNgin does it', array( 'fix', 'innodb', 'Tables of the old type MyISAM: 1' ), array( $point()['status'], $point()['fix'], $point()['title'] ) );
	isam( array( 'ab_a' => 'MyISAM' ), array( 'text' => array( 'ab_a' ) ) );
	same( 'point: they stay', array( 'info', 'Tables that stay MyISAM: 1' ), array( $point()['status'], $point()['title'] ) );
	isam( array( 'ab_b' => 'InnoDB' ) );
	same( 'point: none', null, $point() );
	// lane missing: the tables of GuardNgin itself. It changes them without a word, or they stay without a word.
	$own = array( 'ab_guardngin_redirects' => 'MyISAM', 'ab_guardngin_missed' => 'MyISAM', 'ab_guardngin_copy' => 'MyISAM', 'ab_2_guardngin_missed' => 'MyISAM' );
	$db  = isam( $own );
	GuardNgin_Check_Housekeeping::database();
	same( 'point: the check alone changes no table', $own, $db->type );
	same( 'point: not about the own tables', array( null, array_fill_keys( array_keys( $own ), 'InnoDB' ), null ), array( $point(), $db->type, $point() ) );
	$db = isam( $own + array( 'ab_a' => 'MyISAM', 'ab_x_guardngin_missed' => 'MyISAM' ) );
	same( 'point: only the others count', array( 'Tables of the old type MyISAM: 2', 'MyISAM', 'InnoDB' ), array( $point()['title'], $db->type['ab_a'], $db->type['ab_guardngin_missed'] ) );
	$db       = isam( $own );
	$db->inno = 'NO';
	same( 'point: no InnoDB, and no warning about the own tables', array( null, $own ), array( $point(), $db->type ) );
	$db = isam( $own, array( 'no' => array( 'ab_guardngin_missed' => 'x' ) ) );
	same( 'point: the database said no to one', array( null, 'MyISAM', 'InnoDB' ), array( $point(), $db->type['ab_guardngin_missed'], $db->type['ab_guardngin_copy'] ) );
	$db                   = isam( $own );
	GuardNgin_Again::$now = true;
	$point();
	GuardNgin_Again::$now = false;
	same( 'point: every hour nothing is changed', $own, $db->type );
	// Enquiries of a plugin that is gone are nobody's work now.
	house( array( 'plugins/hello/hello.php' => '<?php' ), array( 'ab_cf7_vdata' => 5, 'ab_cf7_vdata_entry' => 9, 'ab_gf_entry' => 2 ) );
	$say = tables();
	same( 'old enquiries', array( 1, 1 ), array( preg_match( '~^info Old enquiries of a plugin that is gone \| ab_cf7_vdata, ab_cf7_vdata_entry\. ~', $say['house-old-enquiries'] ), preg_match( '~: 1 \| ab_gf_entry\. ~', $say['house-client-tables'] ) ) );
	// Form Vault names these tables, because it takes the enquiries out of them. It does not use them.
	$rows  = array( 'ab_cf7_vdata' => 5, 'ab_cf7_vdata_entry' => 9 );
	$names = array( 'plugins/form-vault/form-vault.php' => "<?php if ( defined( 'DFV_VERSION' ) ) { return; }", 'plugins/form-vault/includes/import.php' => "<?php \$t = array( 'cf7_vdata', 'cf7_vdata_entry' );" );
	house( $names, $rows );
	same( 'old enquiries: only Form Vault names the tables', array( 'house-old-enquiries' => $say['house-old-enquiries'] ), tables() );
	house( array( 'plugins/divi-form-vault/divi-form-vault.php' => $names['plugins/form-vault/form-vault.php'], 'plugins/divi-form-vault/import.php' => "<?php \$t = array( 'cf7_vdata', 'cf7_vdata_entry' );" ), $rows );
	same( 'old enquiries: the same in its old folder', array( 'house-old-enquiries' => $say['house-old-enquiries'] ), tables() );
	house( $names + array( 'plugins/reports/reports.php' => "<?php \$t = array( 'cf7_vdata', 'cf7_vdata_entry' );" ), $rows );
	same( 'old enquiries: another plugin uses them', array(), tables() );
	house( array( 'plugins/form-vault/form-vault.php' => "<?php \$t = array( 'cf7_vdata', 'cf7_vdata_entry' );" ), $rows );
	same( 'old enquiries: a stranger with the name of Form Vault uses them', array(), tables() );
	house( array( 'plugins/form-vault/form-vault.php' => "<?php \$x = 'DFV_VERSION'; \$t = 'gf_entry';" ), array( 'ab_gf_entry' => 2 ) );
	same( 'any other table that Form Vault names stays off the list', array(), tables() );
} );
group( 'the size of the database after a change of the type', static function () {
	$S    = GuardNgin_Check_Housekeeping::SIZE;
	$MB   = MB_IN_BYTES;
	$look = static function () {
		$i = array_column( GuardNgin_Check_Housekeeping::database(), null, 'id' )['house-db-size'];
		return array( $i['status'], preg_match( '~^It was (\d+) MB on ~', $i['detail'], $m ) ? $m[1] : preg_match( '~the comparison starts again~', $i['detail'] ) );
	};
	$was  = static function ( $days, $size, $isam = null ) use ( $S ) {
		$GLOBALS['options'] = array( $S => array( 'time' => time() - $days * DAY_IN_SECONDS, 'size' => $size ) + ( null === $isam ? array() : array( 'isam' => $isam ) ) );
	};
	$size = array( 'size' => array( 'ab_a' => 20 * $MB, 'ab_b' => 11 * $MB ) );
	isam( array( 'ab_a' => 'InnoDB', 'ab_b' => 'MyISAM' ), $size );
	$was( 5, 20 * $MB, array( 'ab_b' ) );
	same( 'size: it grew', array( 'ask', '20' ), $look() );
	same( 'size: and it is still a question on the next day', array( 'ask', '20' ), $look() );
	$was( 5, 20 * $MB, array( 'ab_a', 'ab_b', 'ab_gone' ) );
	same( 'size: a table has the new type', array( 'ok', 1 ), $look() );
	same( 'size: compared with now from then on', array( 31, array( 'ab_b' ), array( 'ok', 0 ) ), array( (int) round( get_option( $S )['size'] / $MB ), get_option( $S )['isam'], $look() ) );
	$GLOBALS['wpdb']->size['ab_b'] = 40 * $MB;
	same( 'size: it grows after that', array( 'ask', '31' ), $look() );
	// lane mailbox-again: its own tables. They need space, but nobody has to find out why.
	$mine = static function ( $size ) use ( $was, $MB ) {
		isam( array_fill_keys( array_merge( array( 'ab_a' ), array_keys( $size ) ), 'InnoDB' ), array( 'size' => array( 'ab_a' => 22 * $MB ) + $size ) );
		$was( 5, 20 * $MB, array() );
		$i = array_column( GuardNgin_Check_Housekeeping::database(), null, 'id' )['house-db-size'];
		return array( $i['status'], $i['title'], preg_replace( '~^.*Free space inside: [^.]+[.]~', '', $i['detail'] ) );
	};
	same( 'size: the own copies do not count, and are named', array( 'ok', 'Database: 22 MB', ' Not counted: 31 MB of GuardNgin itself, most of it copies for Undo. They go after 30 days.' ), $mine( array( 'ab_guardngin_copy' => 30 * $MB, 'ab_2_guardngin_missed' => $MB ) ) );
	same( 'size: most of it is something else', ' Not counted: 9 MB of GuardNgin itself.', $mine( array( 'ab_guardngin_copy' => $MB, 'ab_guardngin_activity' => 8 * $MB ) )[2] );
	same( 'size: too small to be named', '', $mine( array( 'ab_guardngin_copy' => $MB / 2 ) )[2] );
	same( 'size: a table of others with such a name counts', array( 'ask', 'Database: 52 MB' ), array_slice( $mine( array( 'ab_x_guardngin_copy' => 30 * $MB ) ), 0, 2 ) );
	isam( array( 'ab_a' => 'InnoDB', 'ab_b' => 'MyISAM' ), $size );
	// Noted by a version before 1.3.8, which did not write the types down.
	$was( 5, 20 * $MB );
	same( 'size: older note, nothing was changed by GuardNgin', array( 'ask', '20' ), $look() );
	$line = static function ( $days, $ok = true ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'key' => 'k', 'time' => time() - $days * DAY_IN_SECONDS, 'fix' => 'innodb', 'by' => 'automatic', 'ok' => $ok, 'message' => 'x', 'old' => array(), 'new' => array( 'tables' => array( 'ab_a' ) ), 'undone' => 0 ) );
	};
	$line( 9 );
	same( 'size: older note, changed before it', array( 'ask', '20' ), $look() );
	$line( 2, false );
	same( 'size: older note, the change did not work', array( 'ask', '20' ), $look() );
	$line( 2 );
	same( 'size: older note, changed after it', array( 'ok', 1 ), $look() );
	same( 'size: only once', array( 'ok', 0 ), $look() );
	$GLOBALS['wpdb'] = new Fake_Db();
} );

group( 'an update looks again', static function () {
	$S     = 'GuardNgin_Schedule';
	$GLOBALS['stub_admin'] = true;
	$start = static function ( $version, $items, $module = 'housekeeping' ) use ( $S ) {
		$GLOBALS['options']      = array( $S::VERSION => $version, 'guardngin_results' => array( $module => array( 'time' => time(), 'items' => $items ) ) );
		$GLOBALS['cron']         = array();
		$S::ended( 'weekly' );
		$S::upgrade();
		return $S::kind();
	};
	$t = 'GuardNgin_Tools';
	same( 'old question: a complete round', 'weekly', $start( '1.3.1', array( $t::item( 'house-myisam', 'ask', 'x' ) ) ) );
	// The results of the version before do not say everything that this one shows, also without such a question.
	same( 'nothing asked: a complete round too', 'weekly', $start( '1.3.1', array( $t::item( 'house-myisam', 'info', 'x' ), $t::item( 'house-rows', 'ask', 'x' ) ) ) );
	same( 'every later update', 'weekly', $start( '1.3.2', array( $t::item( 'house-visitor-files', 'ask', 'x' ) ) ) );
	same( 'no update', 'daily', $start( GUARDNGIN_VERSION, array( $t::item( 'house-visitor-files', 'ask', 'x' ) ) ) );
	$GLOBALS['stub_admin'] = false;
} );
wipe( WP_CONTENT_DIR . '/uploads' );
$GLOBALS['wpdb'] = new Fake_Db();

/**
 * PHP is killed while GuardNgin changes something: the options and the files stay as they are at this moment.
 *
 * @param string   $fix Fix.
 * @param callable $now Is this the moment? Asked at every question to the website, or before every change of a table.
 * @param array    $files Files to keep.
 */
function tidy_killed( $fix, $now, $files = array() ) {
	$state = null;
	$inner = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$stop  = static function () use ( &$state, $now, $files ) {
		if ( ! $state && $now() ) {
			$state = array( $GLOBALS['options'], array() );
			foreach ( $files as $f ) {
				is_file( $f ) && $state[1][ $f ] = file_get_contents( $f );
			}
		}
		if ( $state ) {
			throw new Error( 'killed' );
		}
	};
	$GLOBALS['server'] = static function ( $url ) use ( $inner, $stop ) {
		$stop();
		return $inner( $url );
	};
	if ( $GLOBALS['wpdb'] instanceof Tidy_Db ) {
		$GLOBALS['wpdb']->before = $stop;
	}
	GuardNgin_Fixes::apply( $fix, 'automatic' );
	$GLOBALS['server'] = $inner;
	if ( $GLOBALS['wpdb'] instanceof Tidy_Db ) {
		$GLOBALS['wpdb']->before = null;
	}
	same( "$fix: PHP was really killed", true, (bool) $state );
	$GLOBALS['options'] = $state[0];
	foreach ( $state[1] as $f => $text ) {
		file_put_contents( $f, $text );
	}
}

group( 'PHP is killed while folders are closed', static function () {
	$up    = WP_CONTENT_DIR . '/uploads';
	$rule  = array( "$up/advanced-cf7-upload/.htaccess", "$up/wpforms/.htaccess" );
	$there = static function () use ( $rule ) {
		return array_map( 'is_file', $rule );
	};
	// At the first one, and at the second one, when the first is proven.
	foreach ( array( 0, 1 ) as $n ) {
		$GLOBALS['options'] = array();
		sent( array( 'advanced-cf7-upload/a.pdf', 'wpforms/b.pdf' ) );
		tidy_server( 'follows' );
		$both = $n ? array( 'advanced-cf7-upload', 'wpforms' ) : array( 'advanced-cf7-upload' );
		tidy_killed( 'visitor-files', static function () use ( $rule, $n ) {
			return is_file( $rule[ $n ] );
		}, $rule );
		$line = GuardNgin_Fixes::log()[0];
		same( "killed at folder $n: the rule stays, and the line knows it", array( true, array( 'folders' => $both ), false ), array( is_file( $rule[ $n ] ), $line['new'], $line['ok'] ) );
		GuardNgin_Schedule::finish_fix();
		$line = GuardNgin_Fixes::log()[0];
		same( "killed at folder $n: tested later, with Undo", array( true, array( 'folders' => $both ), 1, false, false ), array( $line['ok'], $line['new'], preg_match( '~^PHP stopped during this fix, so GuardNgin tested it again later\\. Nobody can open~', $line['message'] ), isset( $line['open'] ), get_option( GuardNgin_Schedule::FIX_OPEN ) ) );
		same( "killed at folder $n: Undo", array( true, array( false, false ) ), array( GuardNgin_Fixes::undo( $line['key'] )['ok'], $there() ) );
	}
	// The server does not follow the rule: only the proven one stays.
	$GLOBALS['options'] = array();
	sent( array( 'advanced-cf7-upload/a.pdf', 'wpforms/b.pdf' ) );
	tidy_server( 'follows' );
	tidy_killed( 'visitor-files', static function () use ( $rule ) {
		return is_file( $rule[1] );
	}, $rule );
	tidy_server( 'deaf' );
	GuardNgin_Schedule::finish_fix();
	$line = GuardNgin_Fixes::log()[0];
	same( 'killed, not proven: out again, and it says so', array( array( true, false ), array( 'folders' => array( 'advanced-cf7-upload' ) ), 1 ), array( $there(), $line['new'], preg_match( '~Not closed: uploads/wpforms\\..* taken out again~', $line['message'] ) ) );
	foreach ( array( 'down', 'never' ) as $kind ) {
		$GLOBALS['options'] = array();
		sent( array( 'advanced-cf7-upload/a.pdf' ) );
		tidy_server( 'follows' );
		tidy_killed( 'visitor-files', static function () use ( $rule ) {
			return is_file( $rule[0] );
		}, $rule );
		if ( 'never' === $kind ) {
			$log            = GuardNgin_Fixes::log();
			$log[0]['open'] = GuardNgin_Fixes::TRIES;
			update_option( GuardNgin_Fixes::LOG, $log );
			$GLOBALS['looked'] = 0;
		} else {
			tidy_server( $kind );
		}
		GuardNgin_Schedule::finish_fix();
		$line = GuardNgin_Fixes::log()[0];
		same( "killed, $kind: out again, tried again another day", array( false, false, null, true ), array( $there()[0], $line['ok'], $line['new'], GuardNgin_Fixes::off( 'visitor-files' )['until'] > time() ) );
		'never' === $kind && same( 'killed for ever: no question any more', 0, $GLOBALS['looked'] );
	}
	$GLOBALS['server'] = null;
} );

group( 'PHP is killed while tables are changed', static function () {
	$I = 'MyISAM';
	foreach ( array( 1 => 'the first', 2 => 'the second' ) as $at => $what ) {
		// A complete backup in another place.
		$GLOBALS['options'] = array( 'updraft_backup_history' => array( time() - DAY_IN_SECONDS => array_fill_keys( array( 'db', 'plugins', 'themes', 'uploads', 'others' ), 'x.zip' ) + array( 'service' => 'dropbox' ) ) );
		$db                 = isam( array( 'ab_a' => $I, 'ab_b' => $I, 'ab_c' => $I ), array( 'size' => array( 'ab_a' => 1, 'ab_b' => 2, 'ab_c' => 3 ) ) );
		tidy_killed( 'innodb', static function () use ( $at ) {
			static $n = 0;
			return ++$n === $at;
		} );
		$line = GuardNgin_Fixes::log()[0];
		same( "tables, before $what: the line knows it", array_slice( array( 'ab_a', 'ab_b' ), 0, $at ), $line['new']['tables'] );
		GuardNgin_Schedule::finish_fix();
		$line = GuardNgin_Fixes::log()[0];
		same( "tables, before $what: Undo for what was changed", 1 === $at ? array( false, null ) : array( true, array( 'tables' => array( 'ab_a' ) ) ), array( $line['ok'], $line['new'] ) );
	}
	same( 'tables: Undo', array( true, $I ), array( GuardNgin_Fixes::undo( $line['key'] )['ok'], $db->type['ab_a'] ) );
} );

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );

/** Another request is in alone(): the same file, opened a second time. */
function at_once_other() {
	wp_mkdir_p( WP_CONTENT_DIR . '/guardngin' );
	$h = fopen( WP_CONTENT_DIR . '/guardngin/repair.lock', 'c' );
	flock( $h, LOCK_EX | LOCK_NB );
	return $h;
}

group( 'at once: two repairs of a folder', static function () {
	$file  = WP_CONTENT_DIR . '/uploads/wpforms/.htaccess';
	$left  = static function () {
		return glob( WP_CONTENT_DIR . '/uploads/{,wpforms/}guardngin-test-*', GLOB_BRACE );
	};
	$begin = static function () {
		$GLOBALS['options'] = array();
		$GLOBALS['wpdb']    = new Fake_Db();
		sent( array( 'wpforms/a.pdf', 'wpforms/guardngin-test-other.pdf' ) );
		tidy_server( 'follows' );
		$GLOBALS['asked'] = array();
	};
	$busy  = array( 'ok' => false, 'message' => 'GuardNgin works on another repair at this moment. Nothing was changed. GuardNgin tries it again later.', 'later' => true, 'unsure' => true );
	$undo  = array( 'ok' => false, 'message' => 'GuardNgin works on another repair at this moment. Nothing was changed. Try again in a moment.' );
	$calls = array(
		'visitor-files'        => array( $busy, array( 'GuardNgin_Tidy', 'close' ), array() ),
		'visitor-files, Undo'  => array( $undo, array( 'GuardNgin_Tidy', 'open' ), array( array( 'wpforms' ) ) ),
		'uploads-no-php'       => array( $busy, array( 'GuardNgin_Rules', 'add_php' ), array() ),
		'uploads-https'        => array( $busy, array( 'GuardNgin_Rules', 'add_https' ), array() ),
		'webp-rule'            => array( $busy, array( 'GuardNgin_Rules', 'add_webp' ), array() ),
		'uploads-no-php, Undo' => array( $undo, array( 'GuardNgin_Rules', 'undo' ), array( 'php' ) ),
		'webp out, by itself'  => array( $busy, array( 'GuardNgin_Rules', 'undo' ), array( 'webp', 'cache' ) ),
		'cache-no-php'         => array( $busy, array( 'GuardNgin_Cache_Rule', 'close' ), array() ),
		'cache-no-php, Undo'   => array( $undo, array( 'GuardNgin_Cache_Rule', 'open' ), array( array( 'cache' ) ) ),
		'copies-close'         => array( $busy, array( 'GuardNgin_Aios_Copies', 'close' ), array() ),
		'copies-close, Undo'   => array( $undo, array( 'GuardNgin_Aios_Copies', 'open' ), array( array( 'aiowps_backups' ) ) ),
		'known-files'          => array( $busy, array( 'GuardNgin_Leftovers', 'delete' ), array() ),
		'known-files, Undo'    => array( $undo + array( 'open' => array( 'error_log' => array( 'x' ) ) ), array( 'GuardNgin_Leftovers', 'undo' ), array( array( 'error_log' => array( 'x' ) ) ) ),
	);
	$begin();
	file_put_contents( $file, GuardNgin_Tidy::DENY ); // The unproven rule of the other one.
	$h = at_once_other();
	foreach ( $calls as $what => $c ) {
		same( "$what: the other one is at work", $c[0], call_user_func_array( $c[1], $c[2] ) );
	}
	update_option( GuardNgin_Tidy::CLOSED, array( 'wpforms' => array( 'sum' => GuardNgin_Sight::sum( $file ), 'time' => time() - 6 * DAY_IN_SECONDS ) ) );
	$was = $GLOBALS['options'];
	GuardNgin_Tidy::ask_again( 'wpforms' );
	$waits = array( 'ok' => true, 'message' => 'GuardNgin works on another repair at this moment. The test of this change follows in some minutes.', 'waits' => 120 );
	same( 'the test after a kill waits', array( $waits, $waits ), array( GuardNgin_Tidy::finish_folders( array(), array( 'folders' => array( 'wpforms' ) ), false ), GuardNgin_Aios_Copies::finish( array(), array( 'folders' => array( 'aiowps_backups' ) ), true ) ) );
	same( 'nothing asked, nothing written, the test file of the other one is there', array( array(), $was, 1, GuardNgin_Tidy::DENY ), array( $GLOBALS['asked'], $GLOBALS['options'], count( $left() ), file_get_contents( $file ) ) );
	fclose( $h );

	// History: no line says closed, and it comes again.
	$begin();
	$h = at_once_other();
	$r = GuardNgin_Fixes::apply( 'visitor-files', 'automatic' );
	same( 'the fix says so, and is tried again', array( false, true, false ), array( $r['ok'], GuardNgin_Fixes::off( 'visitor-files' )['until'] > time(), is_file( $file ) ) );
	fclose( $h );
	$GLOBALS['options'] = array();
	same( 'then it works', array( true, true, array() ), array( GuardNgin_Fixes::apply( 'visitor-files', 'automatic' )['ok'], is_file( $file ), $left() ) );

	// While it works nobody else can begin, also not between its parts, and afterwards the lock is free.
	$begin();
	$free   = array();
	$inner  = $GLOBALS['server'];
	$look   = static function () {
		$h  = fopen( WP_CONTENT_DIR . '/guardngin/repair.lock', 'c' );
		$is = flock( $h, LOCK_EX | LOCK_NB );
		fclose( $h );
		return $is;
	};
	$GLOBALS['server'] = static function ( $url ) use ( $inner, &$free, $look ) {
		$free[] = $look();
		return $inner( $url );
	};
	same( 'works', true, GuardNgin_Tidy::close()['ok'] );
	same( 'held at each question, free afterwards', array( array( false ), true ), array( array_values( array_unique( $free ) ), $look() ) );
	$n = GuardNgin_Lock::alone( static function () use ( $look ) {
		return array( GuardNgin_Lock::alone( static function () {
			return 'inner';
		}, 'busy' ), $look() );
	}, 'busy' );
	same( 'one in another: the outer one keeps it', array( array( 'inner', false ), true ), array( $n, $look() ) );
	try {
		GuardNgin_Lock::alone( static function () {
			throw new RuntimeException( 'x' );
		}, 'busy' );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	same( 'after an error it is free', true, $look() );
	// No lock possible: as before.
	wipe( WP_CONTENT_DIR . '/guardngin' );
	file_put_contents( WP_CONTENT_DIR . '/guardngin', 'a file' );
	same( 'the folder cannot be made: the work is done', 'did', GuardNgin_Lock::alone( static function () {
		return 'did';
	}, 'busy' ) );
	unlink( WP_CONTENT_DIR . '/guardngin' );
	$GLOBALS['server'] = null;
} );

group( 'at once: the lock of GuardNgin gets new time while somebody works', static function () {
	$GLOBALS['options'] = array();
	$GLOBALS['wpdb']    = new Fake_Db();
	$rows               = &$GLOBALS['wpdb']->rows;
	$since              = new ReflectionProperty( 'GuardNgin_Lock', 'since' );
	$since->setAccessible( true );
	$later = static function ( $seconds ) use ( $since ) {
		$since->setValue( null, time() - $seconds );
	};
	$old   = static function ( $lock ) use ( &$rows ) { // As if it had been taken 60 seconds ago.
		$rows['guardngin_lock'] = ( time() + 30 ) . strstr( $lock, '|' );
		$p                      = new ReflectionProperty( 'GuardNgin_Lock', 'held' );
		$p->setAccessible( true );
		$p->setValue( null, $rows['guardngin_lock'] );
		$p = new ReflectionProperty( 'GuardNgin_Lock', 'now' );
		$p->setAccessible( true );
		$p->setValue( null, array( $lock => $rows['guardngin_lock'] ) );
	};
	GuardNgin_Job::clock( null );
	$lock = GuardNgin_Lock::take();
	$old( $lock );
	$later( 14 );
	GuardNgin_Job::more();
	same( 'not before 15 seconds', true, (int) $rows['guardngin_lock'] <= time() + 30 );
	$later( 15 );
	same( 'more() on the command line', true, GuardNgin_Job::more() );
	same( 'the same lock with its whole time', array( true, strstr( $lock, '|' ), false ), array( (int) $rows['guardngin_lock'] >= time() + 89, strstr( $rows['guardngin_lock'], '|' ), GuardNgin_Lock::other() ) );
	$old( $lock );
	$later( 20 );
	GuardNgin_Job::clock();
	GuardNgin_Job::more();
	same( 'more() in a request too', true, (int) $rows['guardngin_lock'] >= time() + 89 );
	GuardNgin_Lock::give( $lock );
	same( 'give() knows the new value', false, isset( $rows['guardngin_lock'] ) );
	$later( 20 );
	GuardNgin_Job::more();
	same( 'given back: nobody renews it', false, isset( $rows['guardngin_lock'] ) );
	$rows['guardngin_lock'] = ( time() + 50 ) . '|other';
	GuardNgin_Lock::give( $lock ); // At shutdown.
	same( 'the end of the request does not touch the lock of another one', ( time() + 50 ) . '|other', $rows['guardngin_lock'] );
	unset( $rows['guardngin_lock'] );
	// Taken over by another one in the meantime.
	$lock                   = GuardNgin_Lock::take();
	$rows['guardngin_lock'] = $is = ( time() + 80 ) . '|other';
	$later( 20 );
	GuardNgin_Job::more();
	GuardNgin_Lock::give( $lock );
	same( 'taken over: it stays with the other one', $is, $rows['guardngin_lock'] );
	unset( $rows['guardngin_lock'] );
} );

group( 'at once: the command line', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$t                  = 'GuardNgin_Tools';
	$GLOBALS['options'] = array();
	$GLOBALS['cron']    = array();
	sent( array( 'wpforms/a.pdf' ) );
	$GLOBALS['wpdb'] = new class() extends Tidy_Db {
		public $locks = array();
		public function query( $q ) {
			$r = parent::query( $q );
			if ( is_array( $q ) && isset( $q[1][0] ) && 'guardngin_lock' === $q[1][0] && 1 === $r ) {
				$this->locks[] = 0 === strpos( $q[0], 'INSERT' ) ? 'take' : 'give ' . count( GuardNgin_Fixes::log() );
			}
			return $r;
		}
	};
	tidy_server( 'follows' );
	$run = static function ( $do ) {
		WP_CLI::$out = '';
		try {
			$do();
			return 'went on';
		} catch ( Exception $e ) {
			return $e->getMessage();
		}
	};
	$items = array( $t::item( 'house-visitor-files', 'fix', 'x', '', 'visitor-files' ), $t::item( 'house-files', 'fix', 'x', '', 'known-files' ) );
	update_option( GuardNgin_Runner::RESULTS, array( 'housekeeping' => array( 'time' => time(), 'seconds' => 0, 'version' => GUARDNGIN_VERSION, 'items' => $items ) ) );
	$check = static function () {
		( new GuardNgin_CLI() )->check( array(), array( 'module' => 'errors', 'format' => 'json', 'finish' => true ) );
	};
	$said  = $run( $check );
	$gives = preg_grep( '~^give~', $GLOBALS['wpdb']->locks );
	same( 'check --finish: each repair has a lock of its own', array( 'went on', true, true, true ), array( $said, in_array( 'give 1', $gives, true ), in_array( 'give 2', $gives, true ), count( $gives ) === count( $GLOBALS['wpdb']->locks ) / 2 ) );
	// Another request has the lock and does not give it back.
	GuardNgin_Runner::$patience = 0;
	$GLOBALS['options']         = array();
	$no                         = 'A check is running. Try again in two minutes.';
	same( 'check --finish: without the lock it ends', $no, $run( static function () {
		( new GuardNgin_CLI() )->check( array(), array( 'module' => 'errors', 'format' => 'json', 'finish' => true ) );
	} ) );
	GuardNgin_Runner::$patience = 120;
	$GLOBALS['server']          = null;
} );
$GLOBALS['wpdb'] = new Fake_Db();
