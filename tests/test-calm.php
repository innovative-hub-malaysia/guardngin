<?php
/**
 * Tests: comments, the copies of All-In-One Security, WP Rocket (advert, RocketCDN, is it genuine), Divi galleries, and plugins for
 * which no page was found.
 *
 * @package GuardNgin
 */

/** A database that gives these answers: part of the question => answer. null = it does not answer. */
class Calm_Db extends Fake_Db {
	public $comments = 'wp_comments';
	public $term_taxonomy = 'wp_term_taxonomy';
	public $terms    = 'wp_terms';
	public $says     = array();
	public $asked    = array();
	private function say( $q, $none ) {
		$sql              = is_array( $q ) ? $q[0] . ' /*' . implode( '|', isset( $q[1][0] ) && is_array( $q[1][0] ) ? $q[1][0] : $q[1] ) . '*/' : (string) $q;
		$this->asked[]    = $sql;
		$this->last_error = '';
		foreach ( $this->says as $part => $answer ) {
			if ( false !== strpos( $sql, $part ) ) {
				$this->last_error = null === $answer ? 'server has gone away' : '';
				return null === $answer ? $none : ( $answer instanceof Closure ? $answer( $sql ) : $answer );
			}
		}
		return false;
	}
	public function delete( $table, $where ) {
		$this->asked[] = "DELETE $table " . json_encode( $where );
		return 1;
	}
	public function query( $q ) {
		if ( 0 === strpos( is_array( $q ) ? $q[0] : $q, 'UPDATE wp_usermeta' ) ) {
			$this->say( $q, null );
			return 1;
		}
		return parent::query( $q );
	}
	public function get_var( $q ) {
		$r = $this->say( $q, null );
		return false === $r ? parent::get_var( $q ) : $r;
	}
	public function get_results( $q = null ) {
		$r = $this->say( $q, array() );
		return false === $r ? parent::get_results( $q ) : $r;
	}
	public function get_row( $q, $how = '' ) {
		$r = $this->say( $q, null );
		return false === $r ? null : $r;
	}
	public function get_col( $q ) {
		$r = $this->say( $q, array() );
		return false === $r ? parent::get_col( $q ) : $r;
	}
}

/** Work with such a database, and put the one from before back. */
function calm_db( $says, $do ) {
	$was             = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = new Calm_Db();
	$GLOBALS['wpdb']->says = $says;
	try {
		return $do( $GLOBALS['wpdb'] );
	} finally {
		$GLOBALS['wpdb'] = $was;
	}
}

// --- Comments --------------------------------------------------------------------------------------------------------------

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
if ( ! function_exists( 'get_default_comment_status' ) ) {
	/** As WordPress does it: a page starts without comments. */
	function get_default_comment_status( $type = 'post', $kind = 'comment' ) {
		return 'page' === $type ? 'closed' : get_option( 'comment' === $kind ? 'default_comment_status' : 'default_ping_status' );
	}
}
/** The answer of the database: so many are used, so many wait. Null = no answer. */
function calm_n( $used, $waiting = 0 ) {
	return array( 'FROM wp_comments c' => null === $used ? null : array( 'used' => (string) $used, 'waiting' => (string) $waiting ) );
}

const CALM_OPEN = array( 'default_pingback_flag' => '1', 'default_ping_status' => 'open', 'default_comment_status' => 'open' );

group( 'calm: comments, the point', static function () {
	$is = static function ( $options, $used, $waiting = 0 ) {
		$GLOBALS['options'] = $options;
		return calm_db( calm_n( $used, $waiting ), static function () {
			$i = GuardNgin_Comments::point();
			return array( $i['status'], $i['fix'], isset( $i['unknown'] ), $i['detail'] );
		} );
	};
	$has  = static function ( $i, $word ) {
		return false !== strpos( $i[3], $word );
	};
	$only = array( 'default_comment_status' => 'open' );
	$i    = $is( CALM_OPEN, 0 );
	same( 'nobody: by itself', array( 'fix', 'comments-off', false, false ), array( $i[0], $i[1], $i[2], $has( $i, 'Waiting' ) ) );
	$i = $is( CALM_OPEN, 0, 5 );
	same( 'some wait: by itself, and it says how many', array( 'fix', 'comments-off', true ), array( $i[0], $i[1], $has( $i, 'Waiting for approval: 5.' ) ) );
	same( 'all off', array( 'ok', '' ), array_slice( $is( array( 'default_ping_status' => 'closed' ), 0 ), 0, 2 ) );
	$i = $is( $only, 3, 2 );
	same( 'people, only comments: a notice with a button', array( 'info', 'comments-off', false, true, true ), array( $i[0], $i[1], $i[2], $has( $i, 'people use them here. Comments, reviews and lessons: 3.' ), $has( $i, 'Waiting for approval: 2.' ) ) );
	same( 'people, and pingbacks: those go', array( 'fix', 'comments-off', false ), array_slice( $is( CALM_OPEN, 3 ), 0, 3 ) );
	same( 'the database does not answer: nothing is said', array( 'info', '', true ), array_slice( $is( CALM_OPEN, null ), 0, 3 ) );
	$i = $is( array( 'default_ping_status' => 'open' ), null );
	same( 'only pingbacks: nobody has to be asked, and it does not say that there is no comment', array( 'fix', 'comments-off', false, false ), array( $i[0], $i[1], $i[2], $has( $i, 'No comment' ) ) );
} );

group( 'calm: comments, the fix looks again', static function () {
	$do = static function ( $by, $used ) {
		$GLOBALS['options'] = CALM_OPEN;
		return calm_db( calm_n( $used ), static function () use ( $by ) {
			$r = GuardNgin_Fixes::apply( 'comments-off', $by );
			return array( $r['ok'], get_option( 'default_pingback_flag' ), get_option( 'default_ping_status' ), get_option( 'default_comment_status' ), $r['message'] );
		} );
	};
	$off = 'Comments and pingbacks are off for new posts.';
	$on  = 'Pingbacks are off for new posts. Comments stay on: ';
	same( 'by itself, nobody uses them', array( true, '0', 'closed', 'closed', $off ), $do( 'automatic', 0 ) );
	same( 'by itself, but people use them, from an old point: comments stay', array( true, '0', 'closed', 'open', $on . 'people use them here. Comments, reviews and lessons: 2.' ), $do( 'automatic', 2 ) );
	same( 'by itself, the database does not answer: comments stay', array( true, '0', 'closed', 'open', $on . 'GuardNgin could not read whether people use them here.' ), $do( 'automatic', null ) );
	same( 'a person clicks', array( true, '0', 'closed', 'closed', $off ), $do( '', 2 ) );
	$undo = static function ( $n ) {
		$log = GuardNgin_Fixes::log();
		return calm_db( array( 'FROM wp_posts' => $n ), static function ( $db ) use ( $log ) {
			$r = GuardNgin_Fixes::undo( end( $log )['key'] );
			return array( $r['ok'], $r['message'], implode( "\n", $db->asked ) );
		} );
	};
	$r = $undo( '3' );
	same( 'Undo', array( true, '1', 'open', 'open' ), array( $r[0], get_option( 'default_pingback_flag' ), get_option( 'default_ping_status' ), get_option( 'default_comment_status' ) ) );
	same( 'and it says that posts from in between stay as they are', array( true, true ), array( false !== strpos( $r[1], 'still have comments off: 3.' ), false !== strpos( $r[1], 'still have pingbacks off: 3.' ) ) );
	same( 'a page never starts with comments, so it is not counted', array( true, false ), array( false !== strpos( $r[2], "'post'" ), false !== strpos( $r[2], "'page'" ) ) );
	$do( '', 0 );
	same( 'no post from in between: nothing more to say', array( true, 'The old value is back.' ), array_slice( $undo( '0' ), 0, 2 ) );
	$do( 'automatic', 2 );
	$r = $undo( '4' )[1];
	same( 'comments were never off: only pingbacks are named', array( false, true ), array( strpos( $r, 'comments off' ), false !== strpos( $r, 'pingbacks off: 4.' ) ) );
	$do( '', 0 );
	same( 'the database does not answer: it says so', true, false !== strpos( $undo( null )[1], 'could not be counted' ) );
	same( 'it runs by itself', true, GuardNgin_Fixes::all()['comments-off']['auto'] );
} );

group( 'calm: comments, what counts', static function () {
	calm_db( calm_n( 0 ), static function ( $db ) {
		GuardNgin_Comments::count();
		$q = $db->asked[0];
		same( 'no pingbacks, not the one of WordPress, no reviews of products', array( true, true, true ), array( false !== strpos( $q, "'pingback'" ), false !== strpos( $q, 'wapuu@wordpress.example' ), false !== strpos( $q, "= 'product'" ) ) );
	} );
} );

group( 'calm: comments, a shop', static function () {
	$GLOBALS['options'] = CALM_OPEN + array( 'active_plugins' => array( 'woocommerce/woocommerce.php' ) );
	calm_db( calm_n( 0 ), static function () {
		same( 'the real reason, in the point and in History', array( true, 'Pingbacks are off for new posts. Comments stay on: this shop has reviews, and a new product would start without them.' ), array( false !== strpos( GuardNgin_Comments::point()['detail'], 'this shop has reviews' ), GuardNgin_Fixes::apply( 'comments-off', 'automatic' )['message'] ) );
		update_option( 'woocommerce_enable_reviews', 'no' );
		same( 'a shop without reviews', true, false !== strpos( GuardNgin_Comments::point()['detail'], 'No comment was approved here.' ) );
	} );
} );

// --- The copies of All-In-One Security ----------------------------------------------------------------------------------------

foreach ( GN_Share::brings( 'cacherule' ) as $gn_file ) {
	require_once $gn_file;
}

/** A website with these files in wp-content/aiowps_backups. */
function calm_copies( $files, $kind = 'good' ) {
	foreach ( GuardNgin_Aios_Copies::FOLDERS as $dir ) {
		wipe( WP_CONTENT_DIR . '/' . $dir );
	}
	$all = array();
	foreach ( $files as $name => $text ) {
		$all[ 'aiowps_backups/' . $name ] = $text;
	}
	cache_site( $all, $kind );
	is_dir( ABSPATH . 'wp-includes/css' ) || mkdir( ABSPATH . 'wp-includes/css', 0777, true );
}
function calm_copy_point() {
	$out = GuardNgin_Aios_Copies::copies();
	return $out ? array( $out[0]['status'], $out[0]['fix'], isset( $out[0]['unknown'] ) ) : array();
}

const CALM_COPY = array( 'index.html' => '', 'backup.wp-config.php' => '<?php echo "secret";', 'ab12_htaccess_backup.txt' => 'deny from all' );

group( 'calm: copies, the point', static function () {
	calm_copies( array( 'index.html' => '' ) );
	same( 'no copy there: nothing to say', array(), calm_copy_point() );
	calm_copies( CALM_COPY );
	$urls            = array();
	$real            = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url ) use ( $real, &$urls ) {
		$urls[] = basename( strtok( $url, '?' ) );
		return $real( $url );
	};
	same( 'open: closed by itself', array( 'fix', 'copies-close', false ), calm_copy_point() );
	same( 'it asked for a real file, never for the PHP file', array( true, false ), array( in_array( 'ab12_htaccess_backup.txt', $urls, true ), in_array( 'backup.wp-config.php', $urls, true ) ) );
	same( 'and leaves nothing behind', array( '.', '..', 'ab12_htaccess_backup.txt', 'backup.wp-config.php', 'index.html' ), scandir( WP_CONTENT_DIR . '/aiowps_backups' ) );
	calm_copies( array( '.htaccess' => "Require all denied\n<Files *>\ndenied\n</Files>" ) + CALM_COPY );
	same( 'closed', array( 'ok', '', false ), calm_copy_point() );
	calm_copies( array( '.htaccess' => 'deny from all' ) + CALM_COPY, 'deaf' );
	$i = GuardNgin_Aios_Copies::copies()[0];
	same( 'open although there is a file: the hosting company, and somebody here must ask it', array( 'ask', '', 'hosting', 'you' ), array( $i['status'], $i['fix'], $i['where'], $i['who'] ) );
	calm_copies( CALM_COPY, 'down' );
	same( 'no answer', array( 'info', '', true ), calm_copy_point() );
	calm_copies( CALM_COPY, 'wall' );
	same( 'a website that refuses the server is not a closed folder', array( 'info', '', true ), calm_copy_point() );
	calm_copies( CALM_COPY );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => 'hello' );
	};
	same( 'a website that says 200 to everything', array( 'info', '', true ), calm_copy_point() );
	// A server that refuses some endings and gives out others.
	$ask = static function ( $shut ) {
		calm_copies( array( 'a.sql' => 'x', 'b.sql' => 'x', 'c.20260101' => 'x', 'c.20260102' => 'x', 'z.zip' => 'x' ) );
		$GLOBALS['urls']   = array();
		$GLOBALS['server'] = static function ( $url ) use ( $shut ) {
			$name              = basename( strtok( $url, '?' ) );
			$GLOBALS['urls'][] = $name;
			$code              = 'dashicons.min.css' === $name || is_file( WP_CONTENT_DIR . "/aiowps_backups/$name" ) ? 200 : 404;
			foreach ( $shut as $end => $say ) {
				$code = preg_match( '~\.' . $end . '$~', $name ) ? $say : $code;
			}
			return array( 'code' => $code, 'headers' => array(), 'body' => 'x' );
		};
		return calm_copy_point();
	};
	same( '.sql is refused, .zip is given out: open', array( 'fix', 'copies-close', false ), $ask( array( 'sql' => 403 ) ) );
	same( 'all are refused: closed', array( 'ok', '', false ), $ask( array( 'sql' => 403, '\d+' => 403, 'zip' => 403 ) ) );
	same( 'one file of each ending, a date is one ending', array( 'a.sql', 'c.20260101', 'z.zip', 'dashicons.min.css' ), $GLOBALS['urls'] );
	same( 'one of them gives no clear answer: not closed', array( 'info', '', true ), $ask( array( 'sql' => 403, '\d+' => 500, 'zip' => 403 ) ) );
	calm_copies( array( 'backup.wp-config.php' => '<?php echo "secret";' ) );
	same( 'only PHP files: a file of its own is asked for', array( 'fix', 'copies-close', false ), calm_copy_point() );
	same( 'and is gone again', array( '.', '..', 'backup.wp-config.php' ), scandir( WP_CONTENT_DIR . '/aiowps_backups' ) );
	$dir = WP_CONTENT_DIR . '/aiowps_backups/guardngin-test-';
	foreach ( array( 'old' => 'test', 'new' => 'test', 'other' => 'a text of somebody else' ) as $n => $text ) {
		file_put_contents( "$dir$n.txt", $text );
		'new' === $n || touch( "$dir$n.txt", time() - 3600 );
	}
	calm_copy_point();
	file_put_contents( "{$dir}half.txt", substr( GuardNgin_Aios_Copies::RULE, 0, 40 ) );
	touch( "{$dir}half.txt", time() - 3600 );
	calm_copy_point();
	same( 'left from a killed request: goes. A new one can be in use, and another text is not ours', array( '.', '..', 'backup.wp-config.php', 'guardngin-test-new.txt', 'guardngin-test-other.txt' ), scandir( WP_CONTENT_DIR . '/aiowps_backups' ) );
} );

group( 'calm: copies, the fix', static function () {
	$file = WP_CONTENT_DIR . '/aiowps_backups/.htaccess';
	$do   = static function () {
		return GuardNgin_Fixes::apply( 'copies-close', 'automatic' );
	};
	// The pretend server of the cache rule reads only parts with a file name.
	$serve = static function ( $follows ) use ( $file ) {
		$GLOBALS['server'] = static function ( $url ) use ( $file, $follows ) {
			$at = ABSPATH . rawurldecode( ltrim( strtok( substr( $url, strlen( 'https://www.example.com' ) ), '?' ), '/' ) );
			$no = $follows && dirname( $at ) === dirname( $file ) && is_file( $file ) && false !== strpos( file_get_contents( $file ), 'denied' );
			return array( 'code' => $no ? 403 : ( is_file( $at ) || false !== strpos( $at, 'dashicons' ) ? 200 : 404 ), 'headers' => array(), 'body' => 'x' );
		};
	};
	calm_copies( CALM_COPY );
	$serve( true );
	$r = $do();
	same( 'closed and tested', array( true, GuardNgin_Aios_Copies::RULE ), array( $r['ok'], (string) @file_get_contents( $file ) ) );
	same( 'fine now', array( 'ok', '', false ), calm_copy_point() );
	$log = GuardNgin_Fixes::log();
	same( 'Undo', array( true, false ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], is_file( $file ) ) );
	calm_copies( CALM_COPY );
	$serve( false );
	$r = $do();
	same( 'a server that does not follow it: taken out again', array( false, false ), array( $r['ok'], is_file( $file ) ) );
	calm_copies( CALM_COPY );
	$serve( true );
	foreach ( array( '', GuardNgin_Aios_Copies::RULE ) as $text ) {
		$text && file_put_contents( $file, $text );
		same( 'PHP was killed ' . ( $text ? 'after' : 'before' ) . ' the file got its name: it goes on', array( true, GuardNgin_Aios_Copies::RULE ), array( GuardNgin_Aios_Copies::finish( array(), array( 'folders' => array( 'aiowps_backups' ) ), false )['ok'], file_get_contents( $file ) ) );
	}
	same( 'nothing else is left there', array( '.', '..', '.htaccess', 'ab12_htaccess_backup.txt', 'backup.wp-config.php', 'index.html' ), scandir( dirname( $file ) ) );
	same( 'the test breaks off every time: out again', array( false, false ), array( GuardNgin_Aios_Copies::finish( array(), array( 'folders' => array( 'aiowps_backups' ) ), true )['ok'], is_file( $file ) ) );
	foreach ( array( 'Deny from all', '', substr( GuardNgin_Aios_Copies::RULE, 0, 50 ) ) as $text ) {
		file_put_contents( $file, $text );
		same( 'the file of somebody else stays, with ' . strlen( $text ) . ' bytes', array( false, $text ), array( $do()['ok'], file_get_contents( $file ) ) );
		same( 'also when it came in between', array( false, $text ), array( GuardNgin_Aios_Copies::finish( array(), array( 'folders' => array( 'aiowps_backups' ) ), false )['ok'], file_get_contents( $file ) ) );
		same( 'and it says why', true, false !== strpos( GuardNgin_Aios_Copies::finish( array(), array( 'folders' => array( 'aiowps_backups' ) ), false )['message'], 'GuardNgin could not put its rule there.' ) );
		GuardNgin_Aios_Copies::open( array( 'aiowps_backups' ) );
		same( 'also with Undo', array( true, $text ), array( is_file( $file ), file_get_contents( $file ) ) );
	}
	calm_copies( array() );
} );

// --- WP Rocket ------------------------------------------------------------------------------------------------------------------

require_once __DIR__ . '/rocket.php';
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $id = 0 ) {
		return "Page $id";
	}
}
function update_rocket_option( $k, $v ) {
	$s = (array) get_option( 'wp_rocket_settings' );
	update_option( 'wp_rocket_settings', array( $k => $v ) + $s );
}
function rocket_clean_post( $id ) {
	$GLOBALS['cleaned'][] = $id;
}
/** WP Rocket with these settings, and a home page with this code. */
function calm_rocket( $settings, $code = 200, $more = array() ) {
	$GLOBALS['options'] = array( 'wp_rocket_settings' => $settings, 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ) ) + $more;
	$GLOBALS['active']  = array( 'wp-rocket/wp-rocket.php' );
	$GLOBALS['memory']  = array();
	$GLOBALS['server']  = static function () use ( $code ) {
		return array( 'code' => $code, 'headers' => array(), 'body' => '<html></html>' );
	};
}

group( 'calm: the advert for RocketCDN', static function () {
	$GLOBALS['stub_admin'] = false;
	GuardNgin_Calm::init();
	same( 'nothing for a visitor', false, isset( $GLOBALS['hooks']['rocket_hide_rocketcdn_notices'] ) );
	$GLOBALS['stub_admin'] = true;
	GuardNgin_Calm::init();
	same( 'three filters in wp-admin', array( true, true, true ), array( isset( $GLOBALS['hooks']['rocket_hide_rocketcdn_notices'] ), isset( $GLOBALS['hooks']['rocket_display_rocketcdn_cta'] ), isset( $GLOBALS['hooks']['get_user_metadata'] ) ) );
	same( 'the notice of old versions counts as closed', true, GuardNgin_Calm::closed( null, 1, 'rocketcdn_dismiss_notice' ) );
	same( 'all other values of a user stay', array( null, 'x' ), array( GuardNgin_Calm::closed( null, 1, 'session_tokens' ), GuardNgin_Calm::closed( 'x', 1, 'nickname' ) ) );
} );

const CALM_CDN = array( 'cdn' => 1, 'cdn_type' => 'rocketcdn', 'cdn_state' => 'rocketcdn_free', 'cdn_cnames' => array(), 'other' => 'stays' );

group( 'calm: RocketCDN, whose is it', static function () {
	$is = static function ( $s, $more = array() ) {
		calm_rocket( $s, 200, $more );
		return GuardNgin_Rocket_Look::cdn( $s );
	};
	$run = array( 'status_code' => 200, 'subscription_status' => 'running', 'is_active' => true );
	same( 'off', 'off', $is( array( 'cdn' => 0 ) + CALM_CDN ) );
	same( 'on by itself', 'alone', $is( CALM_CDN ) );
	same( 'an address of somebody', 'own', $is( array( 'cdn_cnames' => array( 'cdn.example.com' ) ) + CALM_CDN ) );
	same( 'an old version with an own CDN', 'own', $is( array( 'cdn' => 1, 'cdn_cnames' => array( 'cdn.example.com' ) ) ) );
	same( 'paid', 'account', $is( array( 'cdn_state' => 'rocketcdn_paid' ) + CALM_CDN ) );
	same( 'an account, and nobody knows its state', 'account', $is( CALM_CDN, array( 'rocketcdn_user_token' => 'x' ) ) );
	same( 'an account that runs', 'account', $is( CALM_CDN, array( 'rocketcdn_user_token' => 'x', '_transient_rocketcdn_status' => $run ) ) );
	same( 'an account that has ended', 'alone', $is( CALM_CDN, array( 'rocketcdn_user_token' => 'x', '_transient_rocketcdn_status' => array( 'status_code' => 200, 'subscription_status' => 'cancelled', 'is_active' => false ) ) ) );
	same( '"no answer" says cancelled too, and is not the end', 'account', $is( CALM_CDN, array( 'rocketcdn_user_token' => 'x', '_transient_rocketcdn_status' => array( 'status_code' => 500, 'subscription_status' => 'cancelled', 'is_active' => false ) ) ) );
	$is( CALM_CDN );
	$i = GuardNgin_Rocket_Look::rocket_cdn()[0];
	same( 'point: by itself', array( 'fix', 'rocket-cdn-off' ), array( $i['status'], $i['fix'] ) );
	$is( CALM_CDN, array( 'rocketcdn_user_token' => 'x' ) );
	$i = GuardNgin_Rocket_Look::rocket_cdn()[0];
	same( 'point: an account is only a notice, and stays as it is', array( 'info', '' ), array( $i['status'], $i['fix'] ) );
} );

group( 'calm: RocketCDN off', static function () {
	calm_rocket( CALM_CDN );
	$r = GuardNgin_Fixes::apply( 'rocket-cdn-off', 'automatic' );
	same( 'off, and nothing else', array( true, 0, 'stays' ), array( $r['ok'], get_option( 'wp_rocket_settings' )['cdn'], get_option( 'wp_rocket_settings' )['other'] ) );
	$log = GuardNgin_Fixes::log();
	same( 'Undo', array( true, 1 ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], get_option( 'wp_rocket_settings' )['cdn'] ) );
	calm_rocket( CALM_CDN, 500 );
	same( 'a home page that is broken already: not touched', array( false, 1 ), array( GuardNgin_Fixes::apply( 'rocket-cdn-off', 'automatic' )['ok'], get_option( 'wp_rocket_settings' )['cdn'] ) );
	calm_rocket( CALM_CDN );
	$GLOBALS['server'] = static function () {
		return array( 'code' => get_option( 'wp_rocket_settings' )['cdn'] ? 200 : 500, 'headers' => array(), 'body' => '' );
	};
	same( 'broken after it: back by itself', array( false, 1 ), array( GuardNgin_Fixes::apply( 'rocket-cdn-off', 'automatic' )['ok'], get_option( 'wp_rocket_settings' )['cdn'] ) );
	calm_rocket( CALM_CDN, 200, array( 'rocketcdn_user_token' => 'x' ) );
	same( 'an account came in between: not touched', array( false, 1 ), array( GuardNgin_Fixes::apply( 'rocket-cdn-off', 'automatic' )['ok'], get_option( 'wp_rocket_settings' )['cdn'] ) );
	calm_rocket( CALM_CDN );
	same( 'PHP was killed: it goes on', array( true, 0 ), array( GuardNgin_Rocket_Look::cdn_finish( array( 'cdn' => 1 ), array( 'cdn' => 0 ), false )['ok'], get_option( 'wp_rocket_settings' )['cdn'] ) );
	same( 'the test breaks off every time: the old value', array( false, 1 ), array( GuardNgin_Rocket_Look::cdn_finish( array( 'cdn' => 1 ), array( 'cdn' => 0 ), true )['ok'], get_option( 'wp_rocket_settings' )['cdn'] ) );
} );

// Also for a part that only brings this one, see share.php.
$GLOBALS['calm_key']   = true;
$GLOBALS['calm_asked'] = 0;
/** The pretend answer of WP Rocket about its licence. With "no" it leaves an error, as the real one does. */
function rocket_valid_key() {
	$is = $GLOBALS['calm_key'];
	++$GLOBALS['calm_asked'];
	if ( null === $is ) {
		throw new RuntimeException( 'broken' );
	}
	$is || set_transient( 'rocket_check_key_errors', array( 'no' ) );
	return $is;
}

/** A pretend WP Rocket on the disk, with only the words that GuardNgin looks for. $change: file => text in place of it. */
function calm_files( $change = array() ) {
	$dir = WP_PLUGIN_DIR . '/wp-rocket';
	wipe( $dir );
	$good = array(
		'wp-rocket.php'             => "<?php\n/**\n * Version: 9.9\n */\ndefine( 'WP_ROCKET_VERSION', '9.9' );\n",
		'inc/functions/options.php' => "<?php\nfunction rocket_valid_key() {\n}\nfunction rocket_check_key() {\n\t// WP_ROCKET_WEB_VALID\n}\n",
	);
	foreach ( $change + $good as $name => $text ) {
		is_dir( dirname( "$dir/$name" ) ) || mkdir( dirname( "$dir/$name" ), 0777, true );
		file_put_contents( "$dir/$name", $text );
	}
	return $dir;
}

group( 'calm: is WP Rocket genuine', static function () {
	$key  = 'pretend' . '-key';
	$mail = 'somebody' . '@example.net';
	$good = array( 'consumer_key' => $key, 'consumer_email' => $mail, 'secret_key' => 'x' );
	$is   = static function ( $s, $valid = true, $change = array(), $more = array() ) {
		calm_rocket( $s, 200, $more );
		calm_files( $change );
		$GLOBALS['calm_key']   = $valid;
		$GLOBALS['calm_asked'] = 0;
		$i                     = GuardNgin_Rocket_Look::rocket_real();
		return $i ? $i[0] : array( 'status' => '', 'title' => '', 'fix' => '' );
	};
	$opt = 'inc/functions/options.php';
	$web = "function rocket_check_key() {\n\t// WP_ROCKET_WEB_VALID\n}\n";
	$i   = $is( $good );
	same( 'genuine', array( 'ok', '' ), array( $i['status'], $i['fix'] ) );
	$texts = array( json_encode( $i ) );
	foreach ( array(
		'no licence'                 => array( array(), true, array(), array(), 'WP Rocket has no valid licence' ),
		'WP Rocket says no'          => array( $good, false, array(), array(), 'WP Rocket has no valid licence' ),
		'the maker said no'          => array( $good, true, array(), array( 'wp_rocket_no_licence' => 1 ), 'WP Rocket has no valid licence' ),
		'two version numbers'        => array( $good, true, array( 'wp-rocket.php' => "<?php\n/**\n * Version: 9.9\n */\ndefine( 'WP_ROCKET_VERSION', '9.1' );" ), array(), 'WP Rocket may not be a genuine copy' ),
		'the address is out'         => array( $good, true, array( $opt => "<?php\nfunction rocket_valid_key() {\n}\nfunction rocket_check_key() {\n}" ), array(), 'WP Rocket may not be a genuine copy' ),
		'it answers itself'          => array( $good, true, array( 'inc/main.php' => "<?php add_filter( 'pre_http_request', 'x' );" ), array(), 'WP Rocket may not be a genuine copy' ),
		'a name of such a website'   => array( $good, true, array( 'inc/main.php' => '<?php // from weadown' ), array(), 'WP Rocket may not be a genuine copy' ),
	) as $name => $c ) {
		$i       = $is( $c[0], $c[1], $c[2], $c[3] );
		$texts[] = json_encode( $i );
		same( "$name: work for the team, never red", array( 'ask', $c[4], 'team' ), array( $i['status'], $i['title'], isset( $i['who'] ) ? $i['who'] : '' ) );
	}
	same( 'neither the key nor the email is in any text', array( false, false ), array( strpos( implode( $texts ), $key ), strpos( implode( $texts ), $mail ) ) );
	$is( $good, false );
	same( 'the error that WP Rocket leaves with a no is gone again', array( 1, false ), array( $GLOBALS['calm_asked'], get_transient( 'rocket_check_key_errors' ) ) );
	set_transient( 'rocket_check_key_errors', array( 'from before' ) );
	GuardNgin_Rocket_Look::rocket_real();
	same( 'one from before stays', true, false !== get_transient( 'rocket_check_key_errors' ) );
	delete_transient( 'rocket_check_key_errors' );
	// Unknown = no point.
	same( 'a later version with the function in another file', '', $is( $good, true, array( $opt => "<?php\n$web" ) )['title'] );
	same( 'with both in another file', '', $is( $good, true, array( $opt => "<?php\nfunction get_rocket_option() {\n}\n" ) )['title'] );
	same( 'without this file', '', $is( $good, true, array( $opt => '' ) )['title'] );
	same( 'moved, and WP Rocket says no: that is known', 'WP Rocket has no valid licence', $is( $good, false, array( $opt => "<?php\n$web" ) )['title'] );
	same( 'WP Rocket gives no answer', '', $is( $good, null )['title'] );
	same( 'no answer, but a sign', 'WP Rocket may not be a genuine copy', $is( $good, null, array( 'inc/main.php' => '<?php // from weadown' ) )['title'] );
	$real = getenv( 'GUARDNGIN_ROCKET' );
	foreach ( $real ? explode( ':', $real ) : array() as $dir ) {
		same( 'a real copy has no sign: ' . basename( dirname( $dir ) ), array(), GuardNgin_Rocket_Look::signs( $dir ) );
	}
	wipe( WP_PLUGIN_DIR . '/wp-rocket' );
} );

// --- Divi galleries -------------------------------------------------------------------------------------------------------------

group( 'calm: galleries of Divi', static function () {
	$GLOBALS['template'] = 'Divi';
	$set                 = static function ( $answer, $broken = 0, $in = '0' ) {
		calm_rocket( array( 'defer_all_js' => 1 ) );
		$GLOBALS['cleaned']  = array();
		$GLOBALS['postmeta'] = array( 5 => array( '_rocket_exclude_defer_all_js' => '0' ) );
		$GLOBALS['server']   = static function ( $url ) use ( $broken, $answer ) {
			$id   = (int) substr( $url, strrpos( $url, '=' ) + 1 );
			$done = '1' === get_post_meta( $id, '_rocket_exclude_defer_all_js', true );
			return array( 'code' => $done && $id === $broken ? 500 : 200, 'headers' => array(), 'body' => $done && 'deaf' !== $answer ? '<script src="a.js">' : '<script src="a.js" data-rocket-defer defer>' );
		};
		return array(
			"post_type = 'et_pb_layout'" => array(),
			'SELECT DISTINCT p.ID'       => static function () {
				return array_values( array_filter( array( '4', '5', '6' ), static function ( $id ) {
					return '1' !== get_post_meta( (int) $id, '_rocket_exclude_defer_all_js', true );
				} ) );
			},
			"'et_header_layout'"         => $in,
		);
	};
	$meta = static function () {
		$out = array();
		foreach ( array( 4, 5, 6 ) as $id ) {
			$out[] = metadata_exists( 'post', $id, '_rocket_exclude_defer_all_js' ) ? get_post_meta( $id, '_rocket_exclude_defer_all_js', true ) : null;
		}
		return $out;
	};
	calm_db( $set( 'good' ), static function () use ( $meta ) {
		$i = GuardNgin_Rocket_Look::gallery();
		same( 'point: by itself', array( 1, 'fix', 'gallery-defer' ), array( count( $i ), $i[0]['status'], $i[0]['fix'] ) );
		$r = GuardNgin_Fixes::apply( 'gallery-defer', 'automatic' );
		same( 'set, cleared', array( true, array( '1', '1', '1' ), array( 4, 5, 6 ) ), array( $r['ok'], $meta(), $GLOBALS['cleaned'] ) );
		same( 'fine now', 'ok', GuardNgin_Rocket_Look::gallery()[0]['status'] );
		update_post_meta( 6, '_rocket_exclude_defer_all_js', '' ); // Somebody changed this one.
		$log = GuardNgin_Fixes::log();
		same( 'Undo: "none" is none again, "0" is "0", and the one of somebody else stays', array( true, array( null, '0', '' ) ), array( GuardNgin_Fixes::undo( end( $log )['key'] )['ok'], $meta() ) );
	} );
	calm_db( $set( 'good', 4 ), static function () use ( $meta ) {
		same( 'a page breaks: all back', array( false, array( null, '0', null ) ), array( GuardNgin_Fixes::apply( 'gallery-defer', 'automatic' )['ok'], $meta() ) );
	} );
	calm_db( $set( 'deaf' ), static function () use ( $meta ) {
		same( 'the scripts are still loaded later: all back', array( false, array( null, '0', null ) ), array( GuardNgin_Fixes::apply( 'gallery-defer', 'automatic' )['ok'], $meta() ) );
	} );
	calm_db( $set( 'good' ), static function () use ( $meta ) {
		$old = array( 'pages' => array( 4 => null, 5 => '0', 6 => null ) );
		$new = array( 'pages' => array( 4, 5, 6 ), 'see' => array( 4 ) );
		update_post_meta( 4, '_rocket_exclude_defer_all_js', '1' );
		same( 'PHP was killed after the first page: it goes on', array( true, array( '1', '1', '1' ) ), array( GuardNgin_Rocket_Look::gallery_finish( $old, $new, false )['ok'], $meta() ) );
		same( 'the test breaks off every time: all back', array( false, array( null, '0', null ) ), array( GuardNgin_Rocket_Look::gallery_finish( $old, $new, true )['ok'], $meta() ) );
	} );
	calm_db( $set( 'good', 0, '1' ), static function () {
		$i = GuardNgin_Rocket_Look::gallery();
		same( 'a template: a notice for the team', array( 'info', 'cache-gallery-template', 'team' ), array( $i[1]['status'], $i[1]['id'], $i[1]['who'] ) );
	} );
	calm_db( array( 'SELECT DISTINCT p.ID' => null ) + $set( 'good' ), static function () {
		same( 'the database does not answer: nothing is said', array(), GuardNgin_Rocket_Look::gallery() );
	} );
	calm_rocket( array( 'defer_all_js' => 0 ) );
	same( 'scripts are not deferred: no point', array(), GuardNgin_Rocket_Look::gallery() );
} );

// --- Plugins without a page -------------------------------------------------------------------------------------------------

if ( ! function_exists( 'get_stylesheet' ) ) {
	function get_stylesheet() {
		return get_template();
	}
}

group( 'calm: plugins for which no page was found', static function () {
	$GLOBALS['template'] = 'Divi';
	/** $where: part of the question => words that are there. */
	$is = static function ( $plugins, $where, $posts = 1, $slow = false ) {
		$GLOBALS['options'] = array( 'active_plugins' => array_map( static function ( $p ) {
			return "$p/$p.php";
		}, $plugins ) );
		$row = static function ( $sql ) use ( $where ) {
			$out  = array();
			$here = '';
			foreach ( $where as $part => $word ) {
				$here .= strpos( $sql, $part ) ? $word . ' ' : '';
			}
			preg_match_all( "~MAX\( \( (.*?) \)(?: AND p\.post_type NOT IN \((.*?)\))? \) AS (p\d+)~", $sql, $m, PREG_SET_ORDER );
			foreach ( $m as $one ) {
				preg_match_all( "~LIKE '%(.*?)%'~", $one[1], $words );
				$out[ $one[3] ] = '0';
				foreach ( $words[1] as $w ) {
					$out[ $one[3] ] = false !== strpos( $here, stripslashes( $w ) ) ? '1' : $out[ $one[3] ];
				}
			}
			return $out;
		};
		return calm_db( array(
			'SELECT MAX(x.ID)'      => static function ( $sql ) use ( $posts ) {
				return strpos( $sql, 'ID > 0 ' ) && $posts ? '7' : null;
			},
			'SELECT MAX(x.meta_id)' => static function ( $sql ) {
				return strpos( $sql, 'meta_id > 0 ' ) ? '9' : null;
			},
			'SELECT MAX( ('         => $row,
		), static function ( $db ) use ( $slow ) {
			$job = new GuardNgin_Job();
			$n   = 0;
			do {
				if ( $slow ) {
					GuardNgin_Job::clock( 0.0 );
				}
				$out = GuardNgin_Idle::idle( $job );
			} while ( null === $out && ++$n < 50 );
			return array( $out ? $out[0]['status'] : '', $out ? $out[0]['title'] : '', $n, $db->asked );
		} );
	};
	same( 'none of them is active: no point', '', $is( array( 'akismet' ), array() )[0] );
	same( 'on a page', 'ok', $is( array( 'wpforms-lite' ), array( 'wp_posts p WHERE' => 'x [wpforms id="3"] x' ) )[0] );
	same( 'in the data of a page builder', 'ok', $is( array( 'ml-slider' ), array( 'wp_postmeta m' => '"widgetType":"metaslider"' ) )[0] );
	same( 'in a widget', 'ok', $is( array( 'tablepress' ), array( 'wp_options o' => 'tablepress-table-widget' ) )[0] );
	$r = $is( array( 'wpforms-lite', 'tablepress' ), array( 'wp_posts p WHERE' => '[wpforms' ) );
	same( 'one is not found: a notice, no work', array( 'info', 'Active plugins for which GuardNgin found no page: 1' ), array( $r[0], $r[1] ) );
	same( 'the form of Divi is not Contact Form 7', 'info', $is( array( 'contact-form-7' ), array( 'wp_posts p WHERE' => '[et_pb_contact_form ] wp:divi/contact-form' ) )[0] );
	same( 'the own posts of a plugin do not count', true, (bool) preg_grep( "~AND p\.post_type NOT IN \('wpforms','wpforms-template','wpforms_log'\) \) AS p0~", $is( array( 'wpforms-lite' ), array() )[3] ) );
	$r = $is( array( 'wpforms-lite' ), array( 'wp_options o' => 'wpforms' ), 1, true );
	GuardNgin_Job::clock( null );
	same( 'a slow server: piece by piece, and the same result', array( 'ok', true ), array( $r[0], $r[2] > 2 ) );
	$dir = WPMU_PLUGIN_DIR;
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( $dir . '/calm.php', '<?php echo do_shortcode( "[MetaSlider id=3]" );' );
	same( 'in a file', 'ok', $is( array( 'ml-slider' ), array() )[0] );
	unlink( $dir . '/calm.php' );
	calm_db( array( 'SELECT MAX(x.ID)' => null ), static function () {
		$GLOBALS['options'] = array( 'active_plugins' => array( 'wpforms-lite/wpforms.php' ) );
		same( 'the database does not answer: nothing is said', array(), GuardNgin_Idle::idle( new GuardNgin_Job() ) );
	} );
} );

// --- Maintenance page -----------------------------------------------------------------------------------------------------------

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}
foreach ( array( 'is_robots', 'is_favicon' ) as $calm_name ) {
	if ( ! function_exists( $calm_name ) ) {
		eval( "function $calm_name() { return ! empty( \$GLOBALS['calm_$calm_name'] ); }" ); // phpcs:ignore Squiz.PHP.Eval
	}
}

group( 'calm: maintenance page, until when', static function () {
	$is  = array( 'GuardNgin_Maintenance', 'until' );
	$now = time();
	same( 'off', 0, $is() );
	same( 'on', $now + 3600, $is( array( 'from' => $now, 'until' => $now + 3600 ) ) );
	same( 'over: only the time counts, no timer has to come', 0, $is( array( 'from' => $now - 3700, 'until' => $now - 100 ) ) );
	same( 'never more than a day, whatever is saved', $now + 86400, $is( array( 'from' => $now, 'until' => $now + 9999999 ) ) );
	same( 'a start in the future is no start', 0, $is( array( 'from' => $now + 9000, 'until' => $now + 9900 ) ) );
	same( 'something else is saved there', array( 0, 0, 0 ), array( $is( 'yes' ), $is( array( 'until' => $now + 60 ) ), $is( 1 ) ) );
} );

group( 'calm: maintenance page, on and off', static function () {
	$GLOBALS['cron']   = array();
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => GuardNgin_Maintenance::MARK );
	};
	same( 'only the hours of the list', array( false, false, false ), array( GuardNgin_Maintenance::on( 0 )['ok'], GuardNgin_Maintenance::on( 25 )['ok'], get_option( 'guardngin_maintenance' ) ) );
	$r = GuardNgin_Maintenance::on( 2 );
	same( 'on and tested', array( true, true, true ), array( $r['ok'], false !== strpos( $r['message'], 'Tested on the website.' ), abs( GuardNgin_Maintenance::until() - time() - 7200 ) < 3 ) );
	GuardNgin_Maintenance::init();
	same( 'the page comes before everything else', true, isset( $GLOBALS['hooks']['template_redirect'][ PHP_INT_MIN ] ) );
	$GLOBALS['cron'] = array();
	do_action( 'guardngin_round' );
	same( 'a round of checks waits for the end', true, $GLOBALS['cron']['guardngin_round'] > time() + 7200 );
	same( 'a fix that was killed does not wait for the end', false, isset( $GLOBALS['hooks']['guardngin_fix_open'] ) );
	same( 'a request of GuardNgin has the word', true, isset( GuardNgin_Maintenance::pass( array( 'headers' => array() ), 'https://www.example.com/a/' )['headers']['X-GuardNgin-Pass'] ) );
	same( 'not to another website', array(), GuardNgin_Maintenance::pass( array( 'headers' => array() ), 'https://api.example.org/' )['headers'] );
	same( 'off', array( true, false ), array( GuardNgin_Maintenance::off()['ok'], get_option( 'guardngin_maintenance' ) ) );
	same( 'a second request at the same time writes no second line', array( false, 2 ), array( GuardNgin_Maintenance::over(), count( GuardNgin_Events::all() ) ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => 'old page' );
	};
	same( 'a cache in front of the website: it is said', true, false !== strpos( GuardNgin_Maintenance::on( 1 )['message'], 'a cache outside WordPress' ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 0, 'headers' => array(), 'body' => '' );
	};
	same( 'no answer: it is said', true, false !== strpos( GuardNgin_Maintenance::on( 1 )['message'], 'could not open the website' ) );
	update_option( 'guardngin_maintenance', array( 'from' => time() - 7200, 'until' => time() - 60 ) );
	$GLOBALS['hooks'] = array();
	GuardNgin_Maintenance::init();
	same( 'over: the website is open in the same request, and the option goes', array( false, true ), array( isset( $GLOBALS['hooks']['template_redirect'] ), isset( $GLOBALS['hooks']['init'] ) ) );
	do_action( 'init' );
	same( 'gone', false, get_option( 'guardngin_maintenance' ) );
} );

group( 'calm: maintenance page, who gets through', static function () {
	update_option( 'guardngin_maintenance', array( 'from' => time(), 'until' => time() + 600 ) );
	$may = array( 'GuardNgin_Maintenance', 'may_pass' );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_GET                      = array();
	same( 'a visitor does not', false, $may() );
	$GLOBALS['stub_user'] = array( 'id' => 3, 'caps' => array( 'edit_posts' ) );
	same( 'nor an editor', false, $may() );
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options' ) );
	same( 'an administrator does', true, $may() );
	$GLOBALS['stub_user']      = array( 'id' => 0, 'caps' => array() );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	same( 'what is sent does: an enquiry, a payment', true, $may() );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_GET                      = array( 'wc-ajax' => 'x' );
	same( 'the basket of a shop does, and without a shop it is no key', function_exists( 'WC' ), $may() );
	if ( ! function_exists( 'WC' ) ) {
		eval( 'function WC() { return null; }' ); // phpcs:ignore Squiz.PHP.Eval -- a shop comes.
	}
	same( 'the basket of a shop does', true, $may() );
	$_GET                               = array();
	$_SERVER['HTTP_X_GUARDNGIN_PASS'] = 'x';
	same( 'a wrong word does not', false, $may() );
	$_SERVER['HTTP_X_GUARDNGIN_PASS'] = GuardNgin_Maintenance::pass( array( 'headers' => array() ), 'https://www.example.com/' )['headers']['X-GuardNgin-Pass'];
	same( 'the word of GuardNgin does', true, $may() );
	unset( $_SERVER['HTTP_X_GUARDNGIN_PASS'] );
	$GLOBALS['calm_is_robots'] = true;
	same( 'robots.txt does', true, $may() );
	$GLOBALS['calm_is_robots'] = false;
} );

// --- I think this website was hacked --------------------------------------------------------------------------------------------

if ( ! class_exists( 'WP_Session_Tokens' ) ) {
	class WP_Session_Tokens {
		public static function destroy_all_for_all_users() {
			$GLOBALS['calm_logins'] = array();
		}
	}
}
if ( ! function_exists( 'wp_cache_delete_multiple' ) ) {
	function wp_cache_delete_multiple( $keys, $group = '' ) {
		$GLOBALS['calm_cache'] = array( $keys, $group );
	}
}
/** Logins in the database of a test: time of the login of each one. */
function calm_people( $logins ) {
	$GLOBALS['calm_logins'] = $logins;
	$GLOBALS['calm_kept']   = array();
	return array(
		'SELECT meta_value FROM wp_usermeta WHERE meta_key = \'session_tokens\'' => static function () {
			return array_map( static function ( $t ) {
				return serialize( array( 'x' => array( 'login' => $t, 'ip' => '10.0.0.1' ) ) );
			}, $GLOBALS['calm_logins'] );
		},
		'SELECT DISTINCT user_id'                => array( '1', '2' ),
		"meta_key = '_application_passwords'"    => array( (object) array( 'user_login' => 'anna', 'meta_value' => serialize( array( array( 'name' => 'Phone', 'password' => '$P$secretsum', 'created' => 1700000000, 'last_used' => null, 'last_ip' => '10.0.0.9' ) ) ) ) ),
		'u.user_registered >'                    => array( (object) array( 'user_login' => 'newboss', 'user_registered' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ) ),
	);
}

group( 'calm: hacked, one click', static function () {
	$GLOBALS['options'] = array( 'users_can_register' => '1' );
	GuardNgin_Events::add( 'plugin', 'watch-plugin-installed', 'todo', 'A plugin was installed', array( 'plugin' => 'bad-one' ) );
	GuardNgin_Events::add( 'plugin', 'watch-plugin-on', 'todo', 'A plugin was switched on', array( 'plugin' => 'own-one', 'own' => true ) );
	calm_db( calm_people( array( 1 => time() - 500, 2 => time() - 90000 ) ), static function ( $db ) {
		$r = GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'done', true, $r['ok'] );
		same( 'nobody is logged in, registration and application passwords are off', array( array(), '0', true ), array( $GLOBALS['calm_logins'], get_option( 'users_can_register' ), GuardNgin_Suspect::since() > 0 ) );
		same( 'the old logins stay as evidence under another name, for 90 days', array( 1, 90 ), array( count( preg_grep( '~UPDATE wp_usermeta SET meta_key = %s .*guardngin_old_sessions\|guardngin_ended_sessions~', $db->asked ) ), (int) round( ( $GLOBALS['cron']['guardngin_old_sessions'] - time() ) / DAY_IN_SECONDS ) ) );
		same( 'a cache of the hosting company forgets them too', array( array( 1, 2 ), 'user_meta' ), $GLOBALS['calm_cache'] );
		same( 'it says what comes next', true, false !== strpos( $r['message'], 'Every administrator needs a new password now' ) );
		$kept = json_encode( get_option( 'guardngin_suspect' ) );
		same( 'the list has the new administrator, the plugin and the application password', array( true, true, true ), array( false !== strpos( $kept, 'newboss' ), false !== strpos( $kept, 'bad-one' ), false !== strpos( $kept, 'anna, for \"Phone\"' ) ) );
		same( 'not the own work, no password, no address', array( false, false, false ), array( strpos( $kept, 'own-one' ), strpos( $kept, 'secretsum' ), strpos( $kept, '10.0.0' ) ) );
		GuardNgin_Calm::init();
		same( 'application passwords are off in every request', false, apply_filters( 'wp_is_application_passwords_available', true ) );
		same( 'the keys of the logins stay: with a new one a plugin that asks early would lock everybody out', false, isset( $GLOBALS['hooks']['salt'] ) );
		$i = GuardNgin_Suspect::suspect()[0];
		same( 'the dashboard has a point as long as it is so', array( 'security-suspect', 'ask' ), array( $i['id'], $i['status'] ) );
		// Not again and again: else nobody could work on the repair.
		$rest = static function ( $ago ) {
			$GLOBALS['cron']['guardngin_old_sessions'] = time() - $ago + 90 * DAY_IN_SECONDS;
			return GuardNgin_Suspect::rests();
		};
		same( 'a second click only after ten minutes', array( 600, 60, 0, 0 ), array( $rest( 0 ), $rest( 540 ), $rest( 600 ), $rest( 5000 ) ) );
		// Again: a second click.
		$GLOBALS['calm_logins'] = array( 1 => time() );
		$since                  = GuardNgin_Suspect::since();
		$r                      = GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'a second click logs out again, and has no Undo of its own', array( true, array(), $since, true ), array( $r['ok'], $GLOBALS['calm_logins'], GuardNgin_Suspect::since(), null === ( isset( GuardNgin_Fixes::log()[1]['new'] ) ? GuardNgin_Fixes::log()[1]['new'] : null ) ) );
		$u = GuardNgin_Fixes::undo( GuardNgin_Fixes::log()[0]['key'] );
		same( 'Undo: registration as before, application passwords on, logins stay ended', array( true, '1', 0, array(), array() ), array( $u['ok'], get_option( 'users_can_register' ), GuardNgin_Suspect::since(), $GLOBALS['calm_logins'], GuardNgin_Suspect::suspect() ) );
	} );
} );

group( 'calm: hacked, the first list and the old values stay', static function () {
	$GLOBALS['options'] = array( 'users_can_register' => '1' );
	$people             = calm_people( array( 1 => time() - 500 ) );
	$stuck              = true;
	// The logins cannot be ended the first time.
	$people['SELECT meta_value FROM wp_usermeta WHERE meta_key = \'session_tokens\''] = static function () use ( &$stuck ) {
		return $stuck ? array( serialize( array( 'x' => array( 'login' => time() - 500 ) ) ) ) : array();
	};
	GuardNgin_Events::add( 'plugin', 'watch-plugin-installed', 'todo', 'A plugin was installed', array( 'plugin' => 'bad-one' ) );
	calm_db( $people, static function () use ( &$stuck ) {
		$r = GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'not everything worked: it says so', array( false, true ), array( $r['ok'], false !== strpos( $r['message'], 'not every login could be ended' ) ) );
		same( 'after a click that did not work nobody waits', 0, GuardNgin_Suspect::rests() );
		$first = GuardNgin_Suspect::kept();
		$stuck = false;
		GuardNgin_Events::add( 'plugin', 'watch-plugin-installed', 'todo', 'A plugin was installed', array( 'plugin' => 'later-one' ) );
		$r = GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'the second try works, and writes nothing over the first list', array( true, $first, true ), array( $r['ok'], GuardNgin_Suspect::kept(), false !== strpos( $r['message'], 'stays as it was' ) ) );
		same( 'the old value is still known', array( '1', '0' ), $first['doors']['users_can_register'] );
		GuardNgin_Calm::forget();
		same( 'also after 30 days, as long as it is off', $first, GuardNgin_Suspect::kept() );
		$r = GuardNgin_Suspect::reopen();
		same( 'open again, without a line in History that has an Undo', array( true, '1', 0, array() ), array( $r['ok'], get_option( 'users_can_register' ), GuardNgin_Suspect::since(), GuardNgin_Suspect::kept()['doors'] ) );
		same( 'the list is still there', $first['lists'], GuardNgin_Suspect::kept()['lists'] );
		$all = GuardNgin_Events::all();
		same( 'History has it', true, false !== strpos( json_encode( $all ), 'Taken back: Everybody logged out' ) );
		// Open again, then a new click: a new list, and the first one stays beside it.
		$evidence = array( 'time' => $first['time'], 'lists' => $first['lists'] );
		GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		$first = GuardNgin_Suspect::kept();
		same( 'a new list with the later plugin, and the first list as it was', array( true, false, $evidence ), array( false !== strpos( json_encode( $first['lists'] ), 'later-one' ), strpos( json_encode( $first['first'] ), 'later-one' ), $first['first'] ) );
		// Twice without a failure, then the button of the page.
		GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'two clicks: the first list', $first, GuardNgin_Suspect::kept() );
		same( 'the button takes the line of the first click', array( true, '1' ), array( GuardNgin_Suspect::reopen()['ok'], get_option( 'users_can_register' ) ) );
		same( 'and that line has no Undo any more', array(), array_values( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return $l['ok'] && null !== $l['new'] && ! $l['undone'];
		} ) ) );
		GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'open and closed once more: still the very first one', $evidence, GuardNgin_Suspect::kept()['first'] );
		GuardNgin_Suspect::reopen();
		$old          = GuardNgin_Suspect::kept();
		$old['time']  = time() - 100 * DAY_IN_SECONDS;
		$old['first'] = array( 'time' => $old['time'] ) + $old['first'];
		update_option( 'guardngin_suspect', $old );
		// A person has opened registration in between, then closed it: nothing is written over that.
		GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'after 90 days it is another case', false, isset( GuardNgin_Suspect::kept()['first'] ) );
		update_option( 'users_can_register', '' );
		GuardNgin_Suspect::reopen();
		same( 'what a person has changed stays', '', get_option( 'users_can_register' ) );
	} );
} );

group( 'calm: hacked, PHP was killed', static function () {
	$GLOBALS['options'] = array( 'users_can_register' => '1' );
	$new                = array( 'since' => time(), 'doors' => array( 'users_can_register' => '0' ), 'again' => false, 'click' => 'one' );
	$old                = array( 'doors' => array( 'users_can_register' => '1' ) );
	calm_db( calm_people( array( 1 => time() - 500 ) ), static function () use ( $new, $old ) {
		$r = GuardNgin_Suspect::finish( $old, $new, true );
		same( 'after the old values were noted: it goes on until the end, also when it was tried often', array( true, array(), '0', true, true ), array( $r['ok'], $GLOBALS['calm_logins'], get_option( 'users_can_register' ), GuardNgin_Suspect::since() > 0, false !== strpos( $r['message'], 'GuardNgin wrote down' ) ) );
		$list = GuardNgin_Suspect::kept();
		// Killed after the list: the next request does not write another one.
		$GLOBALS['calm_logins'] = array( 1 => time() - 500 );
		$r                      = GuardNgin_Suspect::finish( $old, $new, false );
		same( 'the logins end again, and the list is the same', array( true, array(), $list, true ), array( $r['ok'], $GLOBALS['calm_logins'], GuardNgin_Suspect::kept(), false !== strpos( $r['message'], 'GuardNgin wrote down' ) ) );
	} );
} );

// join 1.7.0: found on the pictures of the new screens.
if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url( $to = '' ) {
		return 'https://www.example.com/wp-login.php?redirect_to=' . rawurlencode( $to );
	}
}
group( 'calm: hacked, how the list and the answer look', static function () {
	$GLOBALS['options'] = array( 'users_can_register' => '1' );
	$point              = static function ( $title, $detail, $step ) {
		return array( 'id' => 'x-' . $step, 'status' => 'ask', 'title' => $title, 'detail' => $detail, 'step' => $step );
	};
	update_option( GuardNgin_Runner::RESULTS, array(
		'security' => array( 'time' => time(), 'items' => array( $point( 'Security headers missing: Referrer-Policy', 'Ask the hosting company.', 'home_page' ) ) ),
		'hacked'   => array( 'time' => time(), 'items' => array( $point( 'A script in a page', 'It is <b>new</b>. Look at it.', 'database' ) ) ),
	) );
	calm_db( calm_people( array( 1 => time() - 500 ) ), static function () {
		$r = gn_press( array( 'GuardNgin_Admin', 'ajax_suspect' ), GuardNgin_Admin::NONCE );
		same( 'the answer stands in the page, and the message below has one sentence', array( true, 'Everybody is logged out.', true ), array( $r[0], $r[1]['message'], false !== strpos( $r[1]['part'], 'Every administrator needs a new password now' ) ) );
		$lists = GuardNgin_Suspect::kept()['lists'];
		same( 'missing headers are no script in the database', array( array( 'A script in a page. It is <b>new</b>. Look at it.' ), true ), array( array_column( $lists['scripts'], 1 ), in_array( 'Security headers missing: Referrer-Policy. Ask the hosting company.', array_column( $lists['other'], 1 ), true ) ) );
		$keep                      = get_option( 'guardngin_suspect' );
		$keep['lists']['files'][0] = array( 0, 'No day is known. And <i>more</i>.' );
		update_option( 'guardngin_suspect', $keep );
		ob_start();
		require GUARDNGIN_DIR . 'admin/tab-emergency.php';
		$html = ob_get_clean();
		same( 'only the title is bold, and the rest is under it, escaped', array( 1, 1, 1 ), array(
			substr_count( $html, '<b>A script in a page</b><span>It is &lt;b&gt;new&lt;/b&gt;. Look at it.</span>' ),
			substr_count( $html, '<b>No day is known</b><span>And &lt;i&gt;more&lt;/i&gt;.</span>' ),
			substr_count( $html, '<b>New account of an administrator: newboss</b></div>' ),
		) );
	} );
	$GLOBALS['cron'] = array();
} );

group( 'calm: hacked, a click that did not finish', static function () {
	$say  = 'The last click did not finish. Click again, nothing is done twice.';
	$page = static function ( $row ) {
		return calm_db( array( 'SELECT umeta_id FROM wp_usermeta' => $row ), static function ( $db ) {
			ob_start();
			require GUARDNGIN_DIR . 'admin/tab-emergency.php';
			return array( ob_get_clean(), implode( "\n", $db->asked ) );
		} );
	};
	$p = $page( '7' );
	same( 'the logins ended, and nothing was noted: the page says it, and has the button', array( 1, true, true ), array( substr_count( $p[0], $say ), false !== strpos( $p[0], 'I think this website was hacked</button>' ), false !== strpos( $p[1], 'guardngin_ended_sessions' ) ) );
	same( 'otherwise not', false, strpos( $page( 0 )[0], $say ) );
	update_option( 'guardngin_apps_off', time() );
	same( 'also when a second click did not finish', 1, substr_count( $page( '7' )[0], $say ) );
	delete_option( 'guardngin_apps_off' );
	// In which order: the first name before the note, the last one after it.
	$GLOBALS['options'] = array( 'users_can_register' => '1' );
	calm_db( calm_people( array( 1 => time() - 500 ) ), static function ( $db ) {
		$names = static function () use ( $db ) {
			return array_values( array_map( static function ( $q ) {
				return preg_replace( '~^.*/\*(.*)\*/$~s', '$1', $q );
			}, preg_grep( '~^UPDATE wp_usermeta~', $db->asked ) ) );
		};
		GuardNgin_Suspect::end_logins();
		same( 'killed here: they keep the name that the page looks for', array( 'guardngin_ended_sessions' ), $names() );
		GuardNgin_Fixes::apply( 'suspect', 'somebody' );
		same( 'the next click gives them the last name', 'guardngin_old_sessions|guardngin_ended_sessions', $names()[2] );
	} );
	$GLOBALS['cron'] = array();
	calm_db( array( 'SELECT umeta_id FROM wp_usermeta' => '7' ), static function () {
		delete_option( 'guardngin_suspect' );
		delete_option( 'guardngin_apps_off' );
		GuardNgin_Suspect::suspect();
		same( 'nobody clicks again: they go after 90 days all the same', 90, (int) round( ( $GLOBALS['cron']['guardngin_old_sessions'] - time() ) / DAY_IN_SECONDS ) );
	} );
} );
