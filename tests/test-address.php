<?php
/**
 * Tests: the address of the website has changed, and WP Rocket must know it. The parts of WP Rocket are stand-ins with its names.
 *
 * @package GuardNgin
 */

// The namespace of WP Rocket: GuardNgin only counts listeners that are its own.
if ( ! class_exists( 'WP_Rocket\\StandIn\\Part', false ) ) {
	eval( 'namespace WP_Rocket\\StandIn; class Part { public function __call( $name, $args ) { return $GLOBALS["rocket_do"]( $name, $args ); } }' );
}
foreach ( array(
	'wp_die'          => 'throw new Exception( "died " . $c["response"] . " " . $a );',
	'nocache_headers' => '',
) as $name => $code ) {
	if ( ! function_exists( $name ) ) {
		eval( "function $name( \$a = null, \$b = null, \$c = array() ) { $code }" );
	}
}
// A plugin that keeps a sitemap until this is called. The one of Yoast SEO is in test-https.php.
if ( ! class_exists( 'RankMath\\Sitemap\\Cache', false ) ) {
	eval( 'namespace RankMath\\Sitemap; class Cache { public static function invalidate_storage() { $GLOBALS["did"][] = "sitemap"; } }' );
}
defined( 'COOKIEHASH' ) || define( 'COOKIEHASH', 'c00k1e' );

$address_before = array( isset( $GLOBALS['hooks'] ) ? $GLOBALS['hooks'] : array(), isset( $GLOBALS['wp_filter'] ) ? $GLOBALS['wp_filter'] : null, $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['stub_admin'], $_SERVER );

/**
 * A website whose address was http a moment ago, in a request of wp-admin that began after that.
 *
 * @param array $s without = names of parts that do not listen, file = does WP Rocket write its file, note = more for the note.
 */
function address_site( $s = array() ) {
	$s                     += array( 'without' => array(), 'file' => true, 'note' => array(), 'admin' => true );
	$GLOBALS['did']         = array();
	$GLOBALS['options']     = array( 'home' => 'https://www.example.com', 'siteurl' => 'https://www.example.com', 'wp_rocket_last_base_url' => base64_encode( 'http://www.example.com/' ) );
	$GLOBALS['memory']      = array();
	$GLOBALS['cron']        = array();
	$GLOBALS['hooks']       = array();
	$GLOBALS['wp_filter']   = array();
	$GLOBALS['stub_admin']  = $s['admin'];
	$GLOBALS['rocket_file'] = $s['file'];
	$GLOBALS['server']      = null;
	$GLOBALS['asked']       = array();
	foreach ( array( 'new.php' => false, 'www.example.com.php' => 'old', 'old.example.com.php' => "the one of before, '" . COOKIEHASH . "'" ) as $name => $text ) {
		false === $text ? ( is_file( WP_ROCKET_CONFIG_PATH . $name ) && unlink( WP_ROCKET_CONFIG_PATH . $name ) ) : file_put_contents( WP_ROCKET_CONFIG_PATH . $name, $text );
	}
	$GLOBALS['rocket_do'] = static function ( $name, $args ) {
		$GLOBALS['did'][] = $name;
		if ( 'regenerate_configs' === $name ) {
			is_dir( WP_ROCKET_CONFIG_PATH ) || mkdir( WP_ROCKET_CONFIG_PATH );
			array_map( 'unlink', glob( WP_ROCKET_CONFIG_PATH . '*.php' ) );
			$GLOBALS['rocket_file'] && file_put_contents( WP_ROCKET_CONFIG_PATH . 'www.example.com.php', "<?php\n\$rocket_cookie_hash = '" . COOKIEHASH . "';\n" );
		} elseif ( 'maybe_clean_cache_domain_change' === $name ) {
			$GLOBALS['did']['with'] = $args;
			do_action( 'rocket_domain_options_changed', array() );
		}
	};
	$part = new WP_Rocket\StandIn\Part();
	foreach ( array( 'rocket_domain_changed' => array( 'regenerate_configs', 'clear_cache', 'maybe_clean_cache_domain_change' ), 'rocket_domain_options_changed' => array( 'truncate_used_css', 'clear_and_preload' ) ) as $hook => $names ) {
		$GLOBALS['wp_filter'][ $hook ] = (object) array( 'callbacks' => array( 10 => array( array( 'function' => 'a_function_of_somebody' ), array( 'function' => array( 'AnyClass', 'clear_cache' ) ) ) ) );
		foreach ( array_diff( $names, $s['without'] ) as $name ) {
			add_action( $hook, array( $part, $name ), 10, 2 );
			$GLOBALS['wp_filter'][ $hook ]->callbacks[10][] = array( 'function' => array( $part, $name ) );
		}
	}
	foreach ( array( 'update_option_home' => array( 'saved', 2 ), 'set_transient_rocket_domain_changed' => array( 'told', 1 ), 'rocket_domain_changed' => array( 'pressed', 1 ) ) as $hook => $one ) {
		add_action( $hook, GuardNgin_Quiet::hook( array( 'GuardNgin_New_Address', $one[0] ) ), PHP_INT_MAX, $one[1] );
	}
	if ( false !== $s['note'] ) {
		GuardNgin_New_Address::changed( 'http://www.example.com', true );
		address_note( $s['note'] + array( 'time' => time() - 60 ) );
	}
	address_message( base64_encode( 'http://www.example.com/' ) );
	$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
}

/** The note, and more in it. */
function address_note( $more = array() ) {
	$note = $more + (array) get_option( 'guardngin_new_address', array() );
	$more && update_option( 'guardngin_new_address', $note );
	return $note;
}

/** WP Rocket shows its message. WordPress tells whoever listens. */
function address_message( $value ) {
	set_transient( 'rocket_domain_changed', $value );
	do_action( 'set_transient_rocket_domain_changed', $value, 14 * DAY_IN_SECONDS, 'rocket_domain_changed' );
}

/** What is left: done, tries, is the message of WP Rocket there, titles in History, timer. */
function address_is() {
	$note = address_note();
	return array( $note['done'], $note['tries'], (bool) get_transient( 'rocket_domain_changed' ), array_values( array_filter( array_column( GuardNgin_Events::all(), 'id' ), static function ( $id ) {
		return 0 === strpos( $id, 'new-address' );
	} ) ), isset( $GLOBALS['cron']['guardngin_new_address'] ) );
}

/** One test. What breaks in it does not stop the others. */
function address_test( $name, $do ) {
	try {
		$do( 'GuardNgin_New_Address' );
	} catch ( Throwable $e ) {
		same( "address: $name", 'no error', $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' );
	}
}

$address_dir = sys_get_temp_dir() . '/guardngin-address-' . getmypid() . '/';
mkdir( $address_dir );
if ( ! defined( 'WP_ROCKET_CONFIG_PATH' ) ) {
	define( 'WP_ROCKET_CONFIG_PATH', $address_dir );
}
is_dir( WP_ROCKET_CONFIG_PATH ) || mkdir( WP_ROCKET_CONFIG_PATH, 0755, true );

if ( ! defined( 'WP_ROCKET_VERSION' ) ) {
	address_test( 'without WP Rocket', static function ( $a ) {
		address_site();
		$a::run();
		same( 'address, without WP Rocket: only the sitemap, and nothing in History', array( array( 'sitemap' ), 'none', array(), false ), array( $GLOBALS['did'], address_is()[0], address_is()[3], address_is()[4] ) );
	} );
	define( 'WP_ROCKET_VERSION', '3.24.5' );
}

address_test( 'the step', static function ( $a ) {
	$all = array( 'sitemap', 'regenerate_configs', 'clear_cache', 'maybe_clean_cache_domain_change', 'truncate_used_css', 'clear_and_preload' );
	address_site();
	same( 'address: a note, and a timer in a minute', array( array( '', 0, true, array(), true ), true ), array( address_is(), abs( $GLOBALS['cron']['guardngin_new_address'] - time() - 60 ) < 3 ) );
	do_action( 'shutdown' );
	same( 'address: GuardNgin calls wp-admin at the end of this request, and does not wait for an answer', array( array( 'https://www.example.com/wp-admin/admin-post.php?action=guardngin_new_address' ), array( 'X-GuardNgin-Key' => address_note()['key'] ), false, 0 ), array( $GLOBALS['asked'], $GLOBALS['last_args']['headers'], $GLOBALS['last_args']['blocking'], address_note()['asked'] ) );
	$a::run();
	$with = $GLOBALS['did']['with'];
	unset( $GLOBALS['did']['with'] );
	same( 'address: first the sitemap, then every part of WP Rocket, once', $all, array_values( $GLOBALS['did'] ) );
	same( 'address: WP Rocket gets both, the new one first', array( 'https://www.example.com/', 'http://www.example.com/' ), $with );
	same( 'address: done, no message, one line in History, no timer', array( 'yes', 1, false, array( 'new-address' ), false ), address_is() );
	same( 'address: WP Rocket finds no change again', base64_encode( 'https://www.example.com/' ), get_option( 'wp_rocket_last_base_url' ) );
	$line = GuardNgin_Events::all()[0];
	same( 'address: the line is not one that needs a person', array( 'guard', 'info' ), array( $line['type'], $line['status'] ) );
	// Never again for the same change.
	$GLOBALS['did'] = array();
	$a::run();
	$a::timer();
	$a::look();
	$a::saved( 'https://www.example.com', 'https://www.example.com' );
	$a::changed( 'https://www.example.com/', true );
	same( 'address: not again', array( array(), false, 'yes' ), array( $GLOBALS['did'], address_is()[4], address_is()[0] ) );
	// The message comes only with the next page of wp-admin.
	address_message( base64_encode( 'http://www.example.com/' ) );
	same( 'address: a late message of the same change goes, and nothing runs', array( array(), array( 'yes', 1, false, array( 'new-address' ), false ) ), array( $GLOBALS['did'], address_is() ) );
	// Undo: the same way back, as a change of its own.
	update_option( 'home', 'http://www.example.com' );
	$a::saved( 'https://www.example.com', 'http://www.example.com' );
	$a::changed( 'https://www.example.com', true );
	same( 'address, Undo: a note of its own', array( 'http://www.example.com/', 'https://www.example.com/', true, '' ), array_values( array_intersect_key( address_note(), array_flip( array( 'home', 'old', 'own', 'done' ) ) ) ) );
	address_note( array( 'time' => time() - 5 ) );
	$a::run();
	same( 'address, Undo: WP Rocket gets both the other way round', array( array( 'http://www.example.com/', 'https://www.example.com/' ), 'yes' ), array( $GLOBALS['did']['with'], address_is()[0] ) );
} );

address_test( 'where it may run', static function ( $a ) {
	address_site( array( 'admin' => false ) );
	$a::run();
	same( 'address: not in a timed job, and nothing is lost', array( array(), array( '', 0, true, array(), true ) ), array( $GLOBALS['did'], address_is() ) );
	address_site( array( 'note' => array( 'time' => time() + 1 ) ) );
	$a::run();
	same( 'address: not in the request of the change', array( array(), '' ), array( $GLOBALS['did'], address_is()[0] ) );
	address_site();
	update_option( GuardNgin_Https::OPEN, array( 'home' => 'x' ) );
	$a::run();
	same( 'address: not while the new address is not proven', array( array(), 0 ), array( $GLOBALS['did'], address_is()[1] ) );
	address_site();
	$lock = GuardNgin_Lock::take();
	$a::run();
	$a::timer();
	same( 'address: not while GuardNgin changes something else, and no call is counted', array( array(), 0, 0, true ), array( $GLOBALS['did'], address_is()[1], address_note()['asked'], address_is()[4] ) );
	GuardNgin_Lock::give( $lock );
	$a::run();
	same( 'address: and after that', 'yes', address_is()[0] );
	// Each part that does not listen.
	foreach ( array( 'regenerate_configs', 'clear_cache', 'maybe_clean_cache_domain_change', 'truncate_used_css', 'clear_and_preload' ) as $name ) {
		address_site( array( 'without' => array( $name ) ) );
		$a::run();
		$a::look();
		$a::run();
		same( "address, other code without $name: nothing runs, its message stays, GuardNgin says nothing", array( array( 'sitemap' ), array( 'other', 1, true, array(), false ) ), array( $GLOBALS['did'], address_is() ) );
	}
} );

address_test( 'WP Rocket does not get there', static function ( $a ) {
	address_site( array( 'file' => false ) );
	$a::run();
	same( 'address, no file: the files of before are back, the message stays, and it comes again', array( array( '', 1, true, array(), true ), 'old', true ), array( address_is(), file_get_contents( WP_ROCKET_CONFIG_PATH . 'www.example.com.php' ), is_file( WP_ROCKET_CONFIG_PATH . 'old.example.com.php' ) ) );
	$a::run();
	$a::run();
	same( 'address, no file: three times, then it says so', array( 'no', 3, true, array( 'new-address-not' ), false ), address_is() );
	$GLOBALS['did'] = array();
	$a::look();
	$a::run();
	same( 'address, no file: and not again every night', array( array(), 'no', false ), array( $GLOBALS['did'], address_is()[0], address_is()[4] ) );
	// Nothing is emptied when the file cannot be written at all.
	address_site();
	chmod( WP_ROCKET_CONFIG_PATH, 0555 );
	$a::run();
	chmod( WP_ROCKET_CONFIG_PATH, 0755 );
	same( 'address, folder without rights: nothing is emptied', array( array( 'sitemap' ), '', true ), array( $GLOBALS['did'], address_is()[0], address_is()[2] ) );
	address_site();
	array_map( 'unlink', glob( WP_ROCKET_CONFIG_PATH . '*.php' ) );
	rmdir( WP_ROCKET_CONFIG_PATH );
	$a::run();
	same( 'address, no folder yet: WP Rocket makes it', 'yes', address_is()[0] );
	// Another plugin stops PHP, or a part of WP Rocket.
	address_site();
	$GLOBALS['rocket_do'] = static function () {
		throw new Error( 'broken' );
	};
	GuardNgin_Quiet::run( array( $a, 'run' ) );
	$lock = GuardNgin_Lock::take();
	same( 'address, an error inside: counted, the message stays, the lock is free', array( array( '', 1, true, array(), true ), true ), array( address_is(), '' !== $lock ) );
	GuardNgin_Lock::give( $lock );
	address_note( array( 'tries' => 3 ) );
	$a::run();
	same( 'address, killed three times: it ends', 'no', address_is()[0] );
	// The address changes once more while it runs.
	address_site();
	$do                   = $GLOBALS['rocket_do'];
	$GLOBALS['rocket_do'] = static function ( $name, $args ) use ( $do, $a ) {
		$do( $name, $args );
		if ( 'clear_cache' === $name ) {
			update_option( 'home', 'https://new.example.com' );
			$a::saved( 'https://www.example.com', 'https://new.example.com' );
		}
	};
	$a::run();
	same( 'address, changed once more in between: that one is still open', array( '', 'https://new.example.com/' ), array( address_is()[0], address_note()['home'] ) );
} );

address_test( 'somebody else changed the address', static function ( $a ) {
	$GLOBALS['pagenow']        = 'index.php';
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$user                      = $GLOBALS['stub_user'];
	$GLOBALS['stub_user']      = array( 'caps' => array( 'manage_options' ) ) + (array) $user;
	address_site( array( 'note' => false ) );
	same( 'address, told by WP Rocket: a note, and ten minutes', array( false, 'http://www.example.com/', true ), array( address_note()['own'], address_note()['old'], abs( $GLOBALS['cron']['guardngin_new_address'] - time() - 600 ) < 3 ) );
	$a::page();
	$a::timer();
	same( 'address, others: not before that', array( array(), 0, array() ), array( $GLOBALS['did'], address_note()['asked'], $GLOBALS['asked'] ) );
	address_note( array( 'time' => time() - 601 ) );
	foreach ( array( 'a form' => array( 'POST', 'index.php', 'manage_options' ), 'admin-post.php' => array( 'GET', 'admin-post.php', 'manage_options' ), 'an editor' => array( 'GET', 'index.php', 'edit_posts' ) ) as $what => $s ) {
		list( $_SERVER['REQUEST_METHOD'], $GLOBALS['pagenow'], $GLOBALS['stub_user']['caps'] ) = array( $s[0], $s[1], array( $s[2] ) );
		$a::page();
		same( "address, others: not with $what", array(), $GLOBALS['did'] );
	}
	list( $_SERVER['REQUEST_METHOD'], $GLOBALS['pagenow'], $GLOBALS['stub_user']['caps'] ) = array( 'GET', 'index.php', array( 'manage_options' ) );
	$a::page();
	same( 'address, others: the page of an administrator does it', array( 'yes', 1, false, array( 'new-address' ), false ), address_is() );
	$GLOBALS['stub_user'] = $user;
	// Back again before anything ran.
	address_site( array( 'note' => false ) );
	update_option( 'home', 'http://www.example.com' ); // join 160: its hook calls saved() with both values, as in WordPress.
	same( 'address, as it was before: nothing to do', array( 'back', 'http://www.example.com/' ), array( address_is()[0], address_note()['home'] ) );
	$a::changed( 'https://www.example.com', true );
	$a::timer();
	same( 'address, as it was before: also not when GuardNgin says it', array( 'back', array() ), array( address_is()[0], $GLOBALS['asked'] ) );
	// A person was faster.
	address_site();
	do_action( 'rocket_domain_changed', 'https://www.example.com/', 'http://www.example.com/' );
	same( 'address, the button: done, without a line of GuardNgin', array( 'yes', 0, array(), false ), array_values( array_diff_key( address_is(), array( 2 => 1 ) ) ) );
	// WP_HOME in wp-config.php: the one in the database counts for nobody.
	address_site( array( 'note' => array( 'done' => 'yes' ) ) );
	$a::saved( 'https://www.example.com', 'https://other.example.com' );
	same( 'address, saved and not used: nothing', 'yes', address_is()[0] );
	// Past WordPress.
	address_site( array( 'note' => array( 'done' => 'yes' ) ) );
	delete_transient( 'rocket_domain_changed' );
	$GLOBALS['options']['home'] = 'https://new.example.com';
	$a::look();
	same( 'address, changed in the database: seen in the night', array( '', 'https://www.example.com/', 'https://new.example.com/' ), array( address_is()[0], address_note()['old'], address_note()['home'] ) );
	$GLOBALS['cron'] = array();
	$a::look();
	same( 'address, a lost timer comes back', true, address_is()[4] );
	address_note( array( 'time' => time() - 15 * DAY_IN_SECONDS ) );
	$a::look();
	same( 'address, after two weeks nobody waits', 'late', address_is()[0] );
	// For the first time.
	address_site( array( 'note' => false ) );
	$GLOBALS['options'] = array( 'home' => 'https://www.example.com' );
	$GLOBALS['memory']  = array();
	$GLOBALS['cron']    = array();
	$a::look();
	same( 'address, the first look: it only remembers', array( 'first', 'https://www.example.com/', array() ), array( address_is()[0], address_note()['home'], $GLOBALS['cron'] ) );
	$GLOBALS['options'] = array( 'home' => 'https://www.example.com', '_transient_rocket_domain_changed' => base64_encode( 'http://www.example.com/' ) );
	$GLOBALS['memory']  = array();
	$a::look();
	same( 'address, the first look: a message that waits is work', array( '', 'http://www.example.com/' ), array( address_is()[0], address_note()['old'] ) );
	foreach ( array( 'no base64' => '%%%', 'no address' => base64_encode( 'hello' ), 'a list' => array( 'x' ), 'the present one' => base64_encode( 'https://www.example.com/' ) ) as $what => $value ) {
		$GLOBALS['options'] = array( 'home' => 'https://www.example.com', '_transient_rocket_domain_changed' => $value );
		$GLOBALS['memory']  = array();
		$a::look();
		same( "address, a message with $what: nothing", 'first', address_is()[0] );
	}
} );

address_test( 'the call', static function ( $a ) {
	$call = static function ( $key ) use ( $a ) {
		unset( $_SERVER['HTTP_X_GUARDNGIN_KEY'] );
		if ( null !== $key ) {
			$_SERVER['HTTP_X_GUARDNGIN_KEY'] = $key;
		}
		try {
			$a::called();
			return 'goes on';
		} catch ( Exception $e ) {
			return trim( $e->getMessage() );
		} finally {
			unset( $_SERVER['HTTP_X_GUARDNGIN_KEY'] );
		}
	};
	address_site();
	$key = address_note()['key'];
	foreach ( array( 'no key' => null, 'an empty key' => '', 'another key' => $key . 'x', 'a list' => array( $key ) ) as $what => $value ) {
		same( "address, the call with $what: no", array( 1, array() ), array( preg_match( '~^died 403$~', $call( $value ) ), $GLOBALS['did'] ) );
	}
	same( 'address, the call with the key: yes', array( 1, 'yes' ), array( preg_match( '~^died 200 guardngin_new_address$~', $call( $key ) ), address_is()[0] ) );
	$GLOBALS['did'] = array();
	$call( $key );
	same( 'address, the call once more: nothing', array(), $GLOBALS['did'] );
	// The first look has no key at all.
	address_site( array( 'note' => array( 'key' => '' ) ) );
	same( 'address, a note without a key: no', array( 1, array() ), array( preg_match( '~403~', $call( '' ) ), $GLOBALS['did'] ) );
	// The timer.
	address_site();
	$GLOBALS['server'] = static function ( $url ) {
		return array( 'code' => 403, 'headers' => array(), 'body' => 'closed' );
	};
	$a::timer();
	same( 'address, wp-admin is closed: both files were asked, and it comes again', array( array( 'admin-post.php', 'admin-ajax.php' ), 1, true ), array( array_map( static function ( $u ) {
		return basename( (string) parse_url( $u, PHP_URL_PATH ) );
	}, $GLOBALS['asked'] ), address_note()['asked'], abs( $GLOBALS['cron']['guardngin_new_address'] - time() - 600 ) < 3 ) );
	for ( $i = 0; $i < 9; $i++ ) {
		$a::timer();
	}
	same( 'address, wp-admin is closed: five times, then only an administrator', array( 10, 5, '' ), array( count( $GLOBALS['asked'] ), address_note()['asked'], address_is()[0] ) );
	address_site();
	$GLOBALS['server'] = static function () use ( $a ) {
		$a::run();
		return array( 'code' => 200, 'headers' => array(), 'body' => 'guardngin_new_address' );
	};
	$a::timer();
	same( 'address, the timer: one call, done, no timer', array( 1, array( 'yes', 1, false, array( 'new-address' ), false ) ), array( count( $GLOBALS['asked'] ), address_is() ) );
	// A network has an address for each website.
	address_site( array( 'note' => false ) );
	$GLOBALS['options'] = array( 'home' => 'https://www.example.com' );
	$GLOBALS['cron']    = array();
	$GLOBALS['stub_multisite'] = true;
	$a::changed( 'http://www.example.com', true );
	$a::look();
	$GLOBALS['stub_multisite'] = false;
	same( 'address, network: nothing', array( false, array() ), array( get_option( 'guardngin_new_address' ), $GLOBALS['cron'] ) );
} );

foreach ( array_unique( array( $address_dir, WP_ROCKET_CONFIG_PATH ) ) as $address_one ) {
	array_map( 'unlink', glob( $address_one . '*.php' ) );
	@rmdir( $address_one );
}
list( $GLOBALS['hooks'], $GLOBALS['wp_filter'], $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['stub_admin'], $_SERVER ) = $address_before;
unset( $GLOBALS['server'], $GLOBALS['rocket_do'], $GLOBALS['did'] );
$GLOBALS['memory'] = array();
