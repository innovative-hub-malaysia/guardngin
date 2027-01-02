<?php
/**
 * Tests: All-In-One Security takes the place of another security plugin.
 *
 * The website here has three processes of PHP, and each of them reads .user.ini at its own time. Between two steps visitors come to all of
 * them. At every visit one firewall has to be there, and no page may ask for a file that is gone. The real plugins were tried on a real
 * WordPress, see QA-CHECKLIST.md.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'standard-install', 'standard-firewall', 'standard-aios', 'goes' ) as $gn_file ) { // wordpress.org. The files of All-In-One Security. Its settings. A backup, and the night.
	require_once $gn_file;
}

const SSW_WF   = 'wordfence/wordfence.php';
const SSW_AIOS = 'all-in-one-wp-security-and-firewall/wp-security.php';

/** The database: what the other plugins keep in it. */
class Ssw_Db extends Sai_Db {
	public $usermeta = 'wp_usermeta';
	public function get_var( $q ) {
		$text = is_array( $q ) ? $q[0] : (string) $q;
		$with = is_array( $q ) ? (array) $q[1] : array();
		if ( 0 === strpos( $text, 'SHOW TABLES LIKE' ) ) {
			$name = stripslashes( (string) $with[0] );
			return isset( $GLOBALS['ssw_tables'][ $name ] ) ? $name : null;
		}
		if ( false !== strpos( $text, "name = 'isPaid'" ) ) {
			return $GLOBALS['ssw_tables']['wp_wfconfig'];
		}
		if ( preg_match( '~^SELECT id FROM `(wp_(?:wfls|itsec_webauthn)\w+)`~', $text, $m ) ) {
			return $GLOBALS['ssw_tables'][ $m[1] ];
		}
		if ( 0 === strpos( $text, 'SELECT ID FROM' ) ) {
			return $GLOBALS['ssw_form'];
		}
		if ( 0 === strpos( $text, 'SELECT umeta_id' ) ) {
			return in_array( $with[0], $GLOBALS['ssw_meta'], true ) ? '7' : null;
		}
		return parent::get_var( $q );
	}
}

/** The file of Wordfence that runs before every page. */
function ssw_waf() {
	$d = ABSPATH . 'wp-content';
	return "<?php\n// Before removing this file, please verify the PHP ini setting `auto_prepend_file` does not point to this.\n\nif (file_exists('$d/plugins/wordfence/waf/bootstrap.php')) {\n\tdefine(\"WFWAF_LOG_PATH\", '$d/wflogs/');\n\tinclude_once '$d/plugins/wordfence/waf/bootstrap.php';\n}\n";
}
const SSW_DENY = "# Wordfence WAF\n<Files \".user.ini\">\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n</Files>\n\n# END Wordfence WAF\n";

/**
 * A website with Wordfence, its firewall before every page, and without All-In-One Security.
 *
 * @param bool  $early Does its firewall run before every page?
 * @param array $on    More plugins.
 */
function ssw_site( $early = true, $on = array( SSW_WF ) ) {
	sai_site();
	sin_site();
	$org = $GLOBALS['server'];
	sfi_site( 'fpm-fcgi', false );
	wipe( WP_PLUGIN_DIR . '/' . dirname( SSW_AIOS ) );
	wipe( ABSPATH . 'wp-content/uploads/aios' );
	$GLOBALS['options'] = array( 'active_plugins' => array_merge( array( 'guardngin/guardngin.php' ), $on ), 'home' => 'https://www.example.com', 'siteurl' => 'https://www.example.com' );
	foreach ( $on as $file ) {
		is_dir( dirname( WP_PLUGIN_DIR . "/$file" ) ) || mkdir( dirname( WP_PLUGIN_DIR . "/$file" ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/$file", '<?php' );
	}
	wipe( WP_PLUGIN_DIR . '/wordfence/waf' );
	if ( in_array( SSW_WF, $on, true ) ) {
		mkdir( WP_PLUGIN_DIR . '/wordfence/waf', 0777, true );
		file_put_contents( WP_PLUGIN_DIR . '/wordfence/waf/bootstrap.php', '<?php' );
	}
	is_file( ABSPATH . 'wp-admin/includes/admin.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/admin.php', '<?php' );
	file_put_contents( ABSPATH . '.htaccess', "# BEGIN WordPress\n# END WordPress\n" . ( $early ? "\n" . SSW_DENY : '' ) );
	file_put_contents( ABSPATH . '.user.ini', "memory_limit = 256M\n" . ( $early ? "\n; Wordfence WAF\nauto_prepend_file = '" . ABSPATH . "wordfence-waf.php'\n; END Wordfence WAF\n" : '' ) );
	@unlink( ABSPATH . 'wordfence-waf.php' );
	$early && file_put_contents( ABSPATH . 'wordfence-waf.php', ssw_waf() );
	$_SERVER['SERVER_SOFTWARE'] = 'nothing';
	$GLOBALS['wpdb']            = new Ssw_Db();
	$GLOBALS['site_options']    = array( GuardNgin_Standard_Install::FILES => array( '.said' => array() ) );
	$GLOBALS['ssw_tables']      = array( 'wp_wfconfig' => '', 'wp_wfls_2fa_secrets' => null );
	$GLOBALS['ssw_meta']        = array();
	$GLOBALS['ssw_form']        = '77'; // A page with a form.
	$GLOBALS['ssw_tame']        = false; // All-In-One Security does not refuse the bad robot of the change.
	$GLOBALS['ssw_lost']        = null; // Function: is the form gone from its page now?
	$GLOBALS['ssw_workers']     = array( array(), array(), array() ); // Each: when it read .user.ini, and what stood there.
	$GLOBALS['ssw_next']        = 0;
	$GLOBALS['ssw_bad']         = array();
	$GLOBALS['ssw_early']       = $early;
	$GLOBALS['ssw_worse']       = null; // Function: is the website broken now?
	$GLOBALS['cron']            = array();
	$GLOBALS['hooks']           = array();
	$GLOBALS['uploads']         = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['ssw_trial']       = $GLOBALS['server'];
	$GLOBALS['ssw_org']         = $org;
	$GLOBALS['on_activate']     = static function ( $file ) {
		// What the real one does when it is switched on.
		if ( SSW_AIOS === $file ) {
			foreach ( array( 'wp-content/uploads/aios/firewall-rules', 'wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall' ) as $dir ) {
				is_dir( ABSPATH . $dir ) || mkdir( ABSPATH . $dir, 0777, true );
			}
			file_put_contents( ABSPATH . 'wp-content/plugins/all-in-one-wp-security-and-firewall/classes/firewall/wp-security-firewall.php', '<?php' );
			is_file( (string) new Sai_Rules() ) || file_put_contents( (string) new Sai_Rules(), Sai_Rules::get_file_content_prefix() . '{"aiowps_6g_block_query":false}' );
			get_option( 'aio_wp_security_configs' ) || update_option( 'aio_wp_security_configs', array( 'aiowps_enable_login_lockdown' => '' ) );
		}
	};
	$GLOBALS['server']          = 'ssw_web';
	$GLOBALS['ajax']            = static function () {
		$is = ssw_visit();
		return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'version' => '8.3', 'modules' => array(), 'prepend' => $is['first'], 'every' => '300' ) ) );
	};
	$GLOBALS['aiowps_firewall_config'] = new Sai_Rules();
	goes_hour( true );
	goes_backup();
	for ( $n = 0; $n < 3; $n++ ) {
		ssw_visit();
	}
}

/**
 * One visitor comes, to the next process. What runs before the page, and in it?
 *
 * @return array first (file that PHP loads first), early (firewalls before the page), on (all of them), stop (the page stopped).
 */
function ssw_visit() {
	$now  = microtime( true ) + $GLOBALS['slept'];
	$n    = $GLOBALS['ssw_next']++ % 3;
	$w    = &$GLOBALS['ssw_workers'][ $n ];
	if ( ! $w || $w[0] < $now - 300 ) {
		$text = is_file( ABSPATH . '.user.ini' ) ? (string) file_get_contents( ABSPATH . '.user.ini' ) : '';
		preg_match_all( "~^auto_prepend_file *= *'([^']+)'~m", $text, $m );
		$w = array( $now - 40 * $n, (string) end( $m[1] ) ); // The last line counts.
	}
	$early = array();
	$stop  = '' !== $w[1] && ! is_file( $w[1] );
	$load  = static function ( $file ) use ( &$load, &$early ) {
		$text = is_file( $file ) ? (string) file_get_contents( $file ) : '';
		if ( false !== strpos( $text, 'wordfence/waf/bootstrap.php' ) && is_file( WP_PLUGIN_DIR . '/wordfence/waf/bootstrap.php' ) ) {
			$early[] = 'wordfence';
		}
		if ( preg_match( "~include_once\\('([^']+wordfence-waf\\.php)'\\)~", $text, $m ) ) {
			$load( $m[1] );
		}
		if ( false !== strpos( $text, 'wp-security-firewall.php' ) ) {
			$early[] = 'aios';
		}
	};
	$w[1] && $load( $w[1] );
	$on = $early;
	foreach ( array( SSW_WF => 'wordfence', SSW_AIOS => 'aios' ) as $file => $name ) {
		in_array( $file, (array) get_option( 'active_plugins' ), true ) && $on[] = $name;
	}
	return array( 'first' => $w[1], 'early' => $early, 'on' => array_values( array_unique( $on ) ), 'stop' => $stop );
}

/** The website for a visitor, and wordpress.org. */
function ssw_web( $url, $args = array() ) {
	if ( false !== strpos( $url, 'wordpress.org' ) ) {
		return $GLOBALS['ssw_org']( $url, $args );
	}
	if ( false !== strpos( $url, '/guardngin-try-' ) ) {
		return $GLOBALS['ssw_trial']( $url, $args );
	}
	$is  = ssw_visit();
	$own = is_file( (string) new Sai_Rules() ) ? json_decode( substr( file_get_contents( (string) new Sai_Rules() ), strlen( Sai_Rules::get_file_content_prefix() ) ), true ) : array();
	$no  = in_array( 'aios', $is['on'], true ) && ! empty( $own['aiowps_6g_block_agents'] ) && isset( $args['user-agent'] ) && preg_match( $GLOBALS['ssw_tame'] ? '~sqlmap~' : '~sqlmap|xxxyy~', $args['user-agent'] );
	$no  = $no || ( in_array( 'aios', $is['on'], true ) && ! empty( $own['aiowps_6g_block_query'] ) && preg_match( '~[|<>\~]~', rawurldecode( $url ) ) );
	$bad = $is['stop'] || ( $GLOBALS['ssw_worse'] && $GLOBALS['ssw_worse']() );
	$form = $GLOBALS['ssw_lost'] && false !== strpos( $url, 'p=77' ) && $GLOBALS['ssw_lost']() ? '' : '<form action="/"></form>';
	return array( 'code' => $bad ? 500 : ( $no ? 403 : 200 ), 'headers' => array(), 'body' => $bad || $no ? '' : '<html><title>' . ( empty( $GLOBALS['ssw_title'] ) ? 'Shop' : $GLOBALS['ssw_title'] ) . "</title>$form</html>" );
}

/** Visitors come to every process, and each of them has a firewall. */
function ssw_visitors( $when ) {
	for ( $n = 0; $n < 3; $n++ ) {
		$is = ssw_visit();
		$is['stop'] && $GLOBALS['ssw_bad'][] = "$when: the page stops";
		$is['on'] || $GLOBALS['ssw_bad'][] = "$when: no firewall";
		! $GLOBALS['ssw_early'] || $is['early'] || $GLOBALS['ssw_bad'][] = "$when: no firewall before the page";
	}
}

/** Everything that PHP leaves behind when it is killed. */
function ssw_keep() {
	$out = array( $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['site_options'] );
	foreach ( array( '.user.ini', '.htaccess', 'aios-bootstrap.php', 'wordfence-waf.php', 'wp-content/uploads/aios/firewall-rules/settings.php' ) as $file ) {
		$out['files'][ $file ] = is_file( ABSPATH . $file ) ? file_get_contents( ABSPATH . $file ) : null;
	}
	return $out;
}
function ssw_put( $was ) {
	list( $GLOBALS['options'], $GLOBALS['cron'], $GLOBALS['site_options'] ) = $was;
	foreach ( $was['files'] as $file => $text ) {
		if ( null === $text ) {
			is_file( ABSPATH . $file ) && unlink( ABSPATH . $file );
		} else {
			file_put_contents( ABSPATH . $file, $text );
		}
	}
}

/**
 * The timers, one request after the other, until the change is over.
 *
 * @param string $kill  Place in which PHP is killed. See GuardNgin_Security_Swap::here().
 * @param int    $times How often.
 * @return string[] Steps.
 */
function ssw_run( $kill = '', $times = 1 ) {
	$out  = array();
	$hook = GuardNgin_Security_Swap::HOOK;
	for ( $n = 0; $n < 200; $n++ ) {
		$s = GuardNgin_Security_Swap::state( true );
		if ( ! $s || $s['end'] ) {
			break;
		}
		if ( end( $out ) !== $s['stage'] ) {
			$out[]                                = $s['stage'];
			$GLOBALS['ssw_times'][ $s['stage'] ] = $GLOBALS['slept'];
		}
		$due = array_intersect_key( array_map( static function ( $t ) {
			return is_array( $t ) ? min( array_map( 'intval', $t ) ) : (int) $t;
		}, $GLOBALS['cron'] ), array( $hook => 1, GuardNgin_Standard_Timer::OPEN => 1 ) );
		if ( ! isset( $due[ $hook ] ) ) {
			$out[] = 'NO TIMER';
			break;
		}
		asort( $due );
		$next = key( $due );
		// Visitors come while the time passes.
		$wait = max( 0, $due[ $next ] - time() );
		for ( $i = 0; $i < 4; $i++ ) {
			$GLOBALS['slept'] += $wait / 4;
			ssw_visitors( $s['stage'] );
		}
		// The lock and the plan know only time(), so the time that passed goes off from what is planned.
		foreach ( $GLOBALS['cron'] as $name => $t ) {
			is_numeric( $t ) && $GLOBALS['cron'][ $name ] = $t - $wait;
		}
		unset( $GLOBALS['cron'][ $next ] );
		$GLOBALS['hooks'] = array();
		sfi_new();
		$dead = null;
		GuardNgin_Security_Swap::$here = static function ( $name ) use ( &$dead, &$kill, &$times ) {
			ssw_visitors( "right after $name" );
			if ( $kill === $name ) {
				$kill = --$times > 0 ? $kill : '';
				$dead = ssw_keep();
			}
		};
		if ( $next === $hook ) {
			GuardNgin_Security_Swap::go_on();
		} else {
			GuardNgin_Standard_Timer::go_on();
		}
		if ( $dead ) {
			ssw_put( $dead );
			delete_option( 'guardngin_lock' );
			$out[] = 'KILLED';
		}
		ssw_visitors( 'after ' . $s['stage'] );
	}
	GuardNgin_Security_Swap::$here = null;
	return $out;
}

/** What is on, what runs first in the files, and is the old file there? */
function ssw_is() {
	$ini = is_file( ABSPATH . '.user.ini' ) ? file_get_contents( ABSPATH . '.user.ini' ) : '';
	preg_match_all( "~^auto_prepend_file *= *'[^']*/([^'/]+)'~m", $ini, $m );
	return array( array_values( array_intersect( array( SSW_AIOS, SSW_WF ), (array) get_option( 'active_plugins' ) ) ), (string) end( $m[1] ), is_file( ABSPATH . 'wordfence-waf.php' ) );
}
const SSW_NEW = array( array( SSW_AIOS ), 'aios-bootstrap.php', false );
const SSW_OLD = array( array( SSW_WF ), 'wordfence-waf.php', true );

/** The line of the change in History. */
function ssw_line( $fix = 'security-swap' ) {
	$all = array_values( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => $fix ) ) );
	return $all ? end( $all ) : array( 'ok' => null, 'message' => '', 'key' => '' );
}

// lane cache-only. The folder of a plugin can be there before its tables and settings are.
group( 'security swap: Undo waits until the whole copy is back', static function () {
	$S = 'GuardNgin_Security_Swap';
	ssw_site();
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	GuardNgin_Fixes::undo( ssw_line()['key'] );
	$is = array();
	foreach ( array( array( 'verify', 1 ), array( 'swap', 1 ), array( 'swap', 3 ) ) as $x ) {
		update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'abc', 'step' => $x[0], 'n' => 1, 'part' => 7, 'tries' => $x[1], 'time' => time() ) );
		GuardNgin_Schedule::at( GuardNgin_Clean_Timer::HOOK, time() + 30 * DAY_IN_SECONDS );
		$S::go_on();
		$is[] = array( $S::state( true )['stage'], $S::holds(), wp_next_scheduled( GuardNgin_Clean_Timer::HOOK ) < time() + 60 );
	}
	// join 1.7.0: with the real Undo. at_work() is silent for the clean-up, an update and the emergency button wait.
	$open = static function () {
		return array( GuardNgin_Standard::at_work(), GuardNgin_Standard::half_done(), GuardNgin_Suspect::waits() );
	};
	same( 'half done: while the files come', array( '', 'GuardNgin is still bringing a plugin back.', 'GuardNgin is still bringing a plugin back.' ), $open() );
	same( 'it waits, and the clean-up has its turn', array( array( 'files', false, true ), array( 'files', false, true ), array( 'files', false, false ) ), $is ); // The last one waits longer and longer by itself.
	wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
	delete_option( GuardNgin_Clean_Timer::AT );
	$steps = ssw_run();
	same( 'then to its end', array( 'back', true, array( SSW_WF ) ), array( $steps[1], $S::state()['ok'], array_values( array_intersect( get_option( 'active_plugins' ), array( SSW_WF ) ) ) ) );
	same( 'half done: not after the end', array( '', '', '' ), $open() );
} );

// join 160, from the kill trial.
group( 'security swap: two kills in the last step, and an Undo that puts nothing back', static function () {
	$S = 'GuardNgin_Security_Swap';
	foreach ( array( 'done' => 2, 'over' => 1 ) as $place => $kills ) { // After "over" the line in History is there, so it does not come to that place again.
		ssw_site();
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		$steps = ssw_run( $place, $kills );
		same( "$place: killed, and it comes to its end", array( $kills, true ), array( count( array_keys( $steps, 'KILLED', true ) ), $S::state( true )['ok'] ) );
		GuardNgin_Fixes::undo( ssw_line()['key'] );
		same( "$place: Undo begins to count at 0", array( 0, 0 ), array( $S::state( true )['at'], $S::state( true )['tries'] ) );
		ssw_run();
		same( "$place: Undo brings it back", array( SSW_OLD, true, true ), array( ssw_is(), $S::state( true )['ok'], ssw_line()['undone'] > 0 ) );
	}
	ssw_site();
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	GuardNgin_Fixes::undo( ssw_line()['key'] );
	same( 'while the files come, no other long change begins', array( '', true ), array( GuardNgin_Standard::at_work(), '' !== GuardNgin_Standard::others_work() ) );
	// The clean-up does not come to its end for 7 hours.
	update_option( GuardNgin_Clean_Timer::AT, array( 'key' => 'abc', 'step' => 'swap', 'n' => 1, 'part' => 7, 'tries' => 1, 'time' => time() ) );
	GuardNgin_Sealed::put( 'guardngin_security_swap', array( 'time' => time() - 7 * HOUR_IN_SECONDS ) + $S::state( true ), true );
	ssw_run();
	delete_option( GuardNgin_Clean_Timer::AT );
	wp_clear_scheduled_hook( GuardNgin_Clean_Timer::HOOK );
	$said = count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return false !== strpos( $e['title'], 'Wordfence did not come back' );
	} ) );
	same( 'it did not come back: that is in History, and the button is there again', array( false, 1, true, 0, false ), array( $S::state( true )['ok'], $said, ssw_line()['ok'], ssw_line()['undone'], GuardNgin_Fixes::is_over( ssw_line() ) ) );
	same( 'a second Undo may begin', true, GuardNgin_Fixes::undo( ssw_line()['key'] )['ok'] );
	ssw_run();
	same( '... and brings it back', array( SSW_OLD, true ), array( ssw_is(), ssw_line()['undone'] > 0 ) );
} );

group( 'security swap: Wordfence before every page', static function () {
	ssw_site();
	$before = ssw_keep()['files'];
	$i      = GuardNgin_Check_Security::aios();
	same( 'the point: it goes by itself', array( array( 'security-other', 'fix', 'security-swap', 'team' ) ), array_map( static function ( $i ) {
		return array( $i['id'], $i['status'], $i['fix'], $i['who'] );
	}, $i ) );
	$r = GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	same( 'it begins', true, $r['ok'] );
	same( 'nothing else changes the website now', array( true, true ), array( '' !== GuardNgin_Standard::at_work(), null === GuardNgin_Fixes::next() ) );
	$steps = ssw_run();
	same( 'the steps', array( 'look', 'install', 'set', 'fire', 'line', 'wait', 'alone', 'off', 'test', 'file', 'done' ), $steps );
	same( 'every process of PHP has read .user.ini again before the next step', true, $GLOBALS['ssw_times']['alone'] - $GLOBALS['ssw_times']['line'] >= 300 );
	same( 'at every visit a firewall before the page, and no page stopped', array(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) );
	same( 'All-In-One Security alone', SSW_NEW, ssw_is() );
	$l = ssw_line();
	same( 'History says it', array( true, 1 ), array( $l['ok'], preg_match( '~^All-In-One Security has the place of Wordfence now\. Its firewall is on and tested, and it runs before every page\.~', $l['message'] ) ) );
	same( 'the other lines stay, and nobody can read .user.ini', array( 0, 1, 0 ), array( strpos( file_get_contents( ABSPATH . '.user.ini' ), "memory_limit = 256M\n" ), substr_count( file_get_contents( ABSPATH . '.htaccess' ), '<Files ".user.ini">' ), substr_count( file_get_contents( ABSPATH . '.htaccess' ) . file_get_contents( ABSPATH . 'aios-bootstrap.php' ), 'ordfence' ) ) );
	same( 'the plugin may go now', true, GuardNgin_Security_Swap::handed( 'wordfence' ) );
	same( 'the installation alone has no Undo: nothing would protect the website', true, GuardNgin_Fixes::is_over( array( 'fix' => 'standard-aios-install', 'time' => time() ) ) );
	same( 'the same for an older line of its firewall, not for a newer one', array( true, false ), array( GuardNgin_Fixes::is_over( array( 'fix' => 'standard-firewall', 'time' => time() - DAY_IN_SECONDS ) ), GuardNgin_Fixes::is_over( array( 'fix' => 'standard-firewall', 'time' => time() + DAY_IN_SECONDS ) ) ) );

	$r = GuardNgin_Fixes::undo( $l['key'] );
	same( 'Undo begins', array( true, '' ), array( $r['ok'], $r['ok'] ? '' : $r['message'] ) );
	$steps = ssw_run();
	same( 'Undo: the steps', array( 'files', 'back', 'back_on', 'back_line', 'back_wait', 'back_aios', 'back_test', 'back_end' ), $steps );
	same( 'Undo: a firewall at every visit too', array(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) );
	same( 'Undo: Wordfence alone, with its firewall', SSW_OLD, ssw_is() );
	$now = ssw_keep()['files'];
	same( 'Undo: the files of before', array( $before['.htaccess'], $before['wordfence-waf.php'] ), array( $now['.htaccess'], $now['wordfence-waf.php'] ) );
	same( 'Undo: .user.ini too', preg_replace( '~\s+~', ' ', $before['.user.ini'] ), preg_replace( '~\s+~', ' ', $now['.user.ini'] ) );
	$i = GuardNgin_Check_Security::aios()[0];
	same( 'GuardNgin does not do it again by itself, and a person can', array( 'info', 'security-swap-yes', 1 ), array( $i['status'], $i['fix'], preg_match( '~Somebody brought Wordfence back~', $i['detail'] ) ) );
	same( 'and All-In-One Security does not come back by itself', 2, GuardNgin_Return::state( 'aios' )['asked'] );
} );

group( 'security swap: the watch hears each switch before', static function () {
	ssw_site();
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	delete_option( GuardNgin_Watch::NOTES );
	same( 'the new one comes, the old one goes', array( array( 'on', SSW_AIOS, 'on' ), array( 'off', SSW_WF, 'off' ) ), sin_told( 'ssw_run' ) );
	GuardNgin_Fixes::undo( ssw_line()['key'] );
	same( 'Undo: the same the other way round', array( array( 'on', SSW_WF, 'on' ), array( 'off', SSW_AIOS, 'off' ) ), sin_told( 'ssw_run' ) );
} );

// lane 161-clear.
group( 'security swap: Undo while the login address comes from All-In-One Security', static function () {
	$S    = 'GuardNgin_Security_Swap';
	$door = static function ( $on ) {
		$is = array( 'aiowps_enable_rename_login_page' => $on ? '1' : '', 'aiowps_login_page_slug' => $on ? 'our-door' : '' );
		update_option( 'aio_wp_security_configs', $is + (array) get_option( 'aio_wp_security_configs' ) );
	};
	$said = static function () {
		$e = array_values( wp_list_filter( GuardNgin_Events::all(), array( 'id' => 'security-swap' ) ) )[0];
		return trim( $e['title'] . ' ' . GuardNgin_Events::more( $e ) );
	};
	$both = array( SSW_AIOS, SSW_WF );
	$go   = static function ( $line = true ) use ( $door ) {
		ssw_site();
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		ssw_run();
		$door( true );
		$key = ssw_line()['key'];
		if ( $line ) {
			$log   = GuardNgin_Fixes::log();
			$log[] = array( 'fix' => 'standard-login', 'key' => 'door', 'old' => array( 'enable_rename_login_page' => '' ), 'new' => array( 'enable_rename_login_page' => '1' ) ) + ssw_line();
			update_option( GuardNgin_Fixes::LOG, $log, false );
		}
		$first  = GuardNgin_Fixes::undo( $key );
		$second = GuardNgin_Fixes::undo( $key );
		same( 'the first press begins, the second one says that it is at work', array( true, false, 'Undo is still at work. It goes on by itself, and the result comes in History.' ), array( $first['ok'], $second['ok'], $second['message'] ) );
		ssw_run();
	};
	$go();
	$title = GuardNgin_Fixes::all()['standard-login']['title'];
	same( 'both are on, and a firewall at every visit', array( $both, 'wordfence-waf.php', array() ), array( ssw_is()[0], ssw_is()[1], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	same( 'History says what came back and what to do next', 'Wordfence is back and switched on, with its firewall. All-In-One Security is still on, because the address of the login page comes from it. To finish: press Undo at "' . $title . '" in History. Then GuardNgin switches All-In-One Security off by itself.', $said() );
	$i = $S::points()[0];
	same( 'the point says it too, and nothing begins', array( true, false ), array( false !== strpos( $i['detail'], 'press Undo at "' . $title . '"' ), $S::is_open() ) );
	same( 'a third press, when all is over', 'This line cannot be undone.', GuardNgin_Fixes::undo( ssw_line()['key'] )['message'] );

	$door( false );
	$was = ssw_keep();
	update_option( GuardNgin_Calm::APPS, time() ); // join 1.7.0: the emergency is on.
	$S::points();
	same( 'in an emergency nothing begins by itself', array( true, false ), array( GuardNgin_Suspect::since() > 0, $S::is_open() ) );
	ssw_put( $was );
	$S::state( true );
	$i = $S::points()[0];
	same( 'after Undo of the login page GuardNgin finishes it', array( 'GuardNgin is switching All-In-One Security off', true ), array( $i['title'], $S::is_open() ) );
	same( '... in these steps', array( 'back_rest', 'back_aios', 'back_test', 'back_end' ), ssw_run() );
	same( 'Wordfence alone, and a firewall at every visit', array( SSW_OLD, array() ), array( ssw_is(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	same( 'History says it', 'All-In-One Security is off again. Wordfence protects the website.', $said() );
	$S::points();
	same( 'and that was all', false, $S::is_open() );

	foreach ( array( 'back_aios', 'over' ) as $place ) {
		ssw_put( $was );
		$S::state( true );
		$S::points();
		$steps = ssw_run( $place );
		same( "killed at $place: it comes to its end", array( true, SSW_OLD, true ), array( in_array( 'KILLED', $steps, true ), ssw_is(), $S::state( true )['ok'] ) );
	}

	ssw_put( $was );
	$S::state( true );
	$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( SSW_AIOS ) ) );
	$S::points();
	$GLOBALS['options']['active_plugins'][] = SSW_AIOS;
	$i = $S::points()[0];
	same( 'somebody switched it off and on again: it stays, and the point says that both are on', array( false, true ), array( $S::is_open(), false !== strpos( $i['detail'], 'one security plugin is enough: switch one of them off under Plugins' ) ) );

	$go( false );
	same( 'the address is not from GuardNgin: how a person does it', true, false !== strpos( $said(), 'switch "Rename login page" off in All-In-One Security' ) );
	$door( false );
	$GLOBALS['ssw_worse'] = static function () {
		return true;
	};
	$S::points();
	ssw_run();
	$GLOBALS['ssw_worse'] = null;
	same( 'the home page is not good at that time: nothing changes, and a person reads it', array( $both, 1, false ), array( ssw_is()[0], preg_match( '~^All-In-One Security and Wordfence are both on\. One is enough~', $said() ), $S::state( true )['ok'] ) );
	$S::points();
	same( 'it is tried once', false, $S::is_open() );
	$door( false );
} );
// end of lane 161-clear.

// lane quiet-wait
group( 'security swap: its end wakes the round of the night', static function () {
	ssw_site();
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	update_option( GuardNgin_Runner::ROUND, array( 'started' => time(), 'on' => time(), 'kind' => 'daily', 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array(), 'waits' => time() ) );
	$GLOBALS['cron'][ GuardNgin_Schedule::PART ] = time() + 9000;
	same( 'security swap, wake: it is at work', true, '' !== GuardNgin_Standard::at_work() );
	ssw_run();
	same( 'security swap, wake: the round goes on right after it', array( '', true ), array( GuardNgin_Standard::at_work(), $GLOBALS['cron'][ GuardNgin_Schedule::PART ] <= time() ) );
	delete_option( GuardNgin_Runner::ROUND );
	unset( $GLOBALS['cron'][ GuardNgin_Schedule::PART ] );
} );

group( 'security swap: PHP is killed', static function () {
	foreach ( array( 'installed', 'set', 'fire', 'line', 'alone', 'off', 'file', 'done' ) as $place ) {
		ssw_site();
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		$steps = ssw_run( $place );
		same( "at $place: it comes to its end, with a firewall at every visit", array( true, SSW_NEW, array() ), array( in_array( 'KILLED', $steps, true ), ssw_is(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	}
	foreach ( array( 'back', 'back_on', 'back_both', 'back_line', 'back_aios' ) as $place ) {
		ssw_site();
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		ssw_run();
		GuardNgin_Fixes::undo( ssw_line()['key'] );
		$steps = ssw_run( $place );
		same( "Undo, at $place: the same", array( true, SSW_OLD, array() ), array( in_array( 'KILLED', $steps, true ), ssw_is(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	}
} );

group( 'security swap: it does not work', static function () {
	$try = static function ( $worse, $prepare = null ) {
		ssw_site();
		$prepare && $prepare();
		$GLOBALS['ssw_worse'] = $worse;
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		ssw_run();
		return array( ssw_is(), ssw_line()['ok'], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) );
	};
	$off = static function () {
		return ! in_array( SSW_WF, (array) get_option( 'active_plugins' ), true );
	};
	same( 'the website is not as before without Wordfence: it comes back', array( SSW_OLD, false, array() ), $try( $off ) );
	same( 'History says why', 1, preg_match( '~^Wordfence stays: .*Wordfence is on, and the website is as before\.$~', ssw_line()['message'] ) );
	same( 'the point says it too, without a button', array( 'info', '' ), array( GuardNgin_Check_Security::aios()[0]['status'], GuardNgin_Check_Security::aios()[0]['fix'] ) );
	$with = static function () {
		return in_array( SSW_AIOS, (array) get_option( 'active_plugins' ), true );
	};
	same( 'the website is not as before with All-In-One Security', array( SSW_OLD, false, array() ), $try( $with ) );
	ssw_site();
	$GLOBALS['ssw_tame'] = true;
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	$stages = ssw_run();
	same( 'the new firewall does not refuse a bad robot: the line of Wordfence is not taken out', array( SSW_OLD, false, true, false, array() ), array( ssw_is(), ssw_line()['ok'], in_array( 'fire', $stages, true ), in_array( 'line', $stages, true ), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	$GLOBALS['ssw_tame'] = false;
	same( 'the form is gone without Wordfence', array( SSW_OLD, false, array() ), $try( null, static function () use ( $off ) {
		$GLOBALS['ssw_lost'] = $off;
	} ) );
	same( 'the form is gone with All-In-One Security', array( SSW_OLD, false, array() ), $try( null, static function () use ( $with ) {
		$GLOBALS['ssw_lost'] = $with;
	} ) );
	same( 'History names it', 1, preg_match( '~The page with the form~', ssw_line()['message'] ) );
	ssw_site();
	$GLOBALS['ssw_lost'] = $with;
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	same( 'and nothing of Wordfence was touched before that', array( 'look', 'install', 'set', 'fire', 'back' ), array_slice( ssw_run(), 0, 5 ) );
	same( 'the server does not read .user.ini in a trial: the old firewall stays', array( SSW_OLD, false, array() ), $try( null, static function () {
		$GLOBALS['sfi_name'] = '';
	} ) );
	ssw_site();
	$GLOBALS['ssw_worse'] = $with;
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	$GLOBALS['ssw_worse'] = null;
	delete_option( GuardNgin_Fixes::OFF ); // Some days later.
	$r = GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	same( 'the next try some days later works', array( true, SSW_NEW, true, array() ), array( $r['ok'], ssw_is(), ssw_line()['ok'], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	same( 'a PHP file of somebody else in the public folder: nothing is even installed', array( SSW_OLD, false, array(), false ), array_merge( $try( null, static function () {
		file_put_contents( ABSPATH . 'pay.php', '<?php' );
	} ), array( is_dir( WP_PLUGIN_DIR . '/' . dirname( SSW_AIOS ) ) ) ) );
	unlink( ABSPATH . 'pay.php' );
	same( 'the line stands in a file that GuardNgin cannot write', array( SSW_OLD, false, array() ), $try( null, static function () {
		file_put_contents( ABSPATH . '.user.ini', "auto_prepend_file = '" . ABSPATH . "wordfence-waf.php'\n" );
	} ) );
} );

// lane fire-back.
group( 'swap: the early firewall goes back, and PHP still asks for its file', static function () {
	$boot  = ABSPATH . 'aios-bootstrap.php';
	$place = GuardNgin_Standard_Firewall::NONE . "if (file_exists('" . ABSPATH . "wordfence-waf.php')) {\n\tinclude_once('" . ABSPATH . "wordfence-waf.php');\n}\n";
	$is    = static function () use ( $boot ) {
		return array( GuardNgin_Check_Security::firewall_of( $boot ), GuardNgin_Standard_Firewall::there(), GuardNgin_Standard_Firewall::has( ABSPATH . 'wordfence-waf.php' ) );
	};
	ssw_site();
	// The website stops when the first process of PHP has read the new line. Then that one asks for the file for 5 more minutes.
	$GLOBALS['ssw_worse'] = static function () {
		return preg_grep( '~aios-bootstrap~', array_column( $GLOBALS['ssw_workers'], 1 ) ) && is_file( ABSPATH . '.user.ini' ) && false !== strpos( file_get_contents( ABSPATH . '.user.ini' ), 'aios-bootstrap.php' );
	};
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	$steps = ssw_run();
	same( 'the change goes back from there', array( 'look', 'install', 'set', 'fire', 'back' ), array_slice( $steps, 0, 5 ) );
	same( 'Wordfence is on and runs first, as before', array( array( SSW_WF ), 'wordfence-waf.php', true ), ssw_is() );
	same( 'every visitor had a firewall before the page, in every process', array(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) );
	same( 'the file that PHP can still ask for loads Wordfence', $place, file_get_contents( $boot ) );
	update_option( 'active_plugins', array( SSW_AIOS, SSW_WF ) );
	same( 'nobody takes it for a hack, and it is not the new firewall', array( 'All-In-One Security', false, false ), $is() );
	same( 'the same with code behind it is', '', GuardNgin_Check_Security::firewall_of( sfi_put( $boot, $place . 'eval( $x );' ) ) );
	same( 'and with another file in it', '', GuardNgin_Check_Security::firewall_of( sfi_put( $boot, str_replace( 'wordfence-waf.php', 'x.php', $place ) ) ) );
	sfi_put( ABSPATH . 'other.php', $place );
	same( 'and in another place', '', GuardNgin_Check_Security::firewall_of( ABSPATH . 'other.php' ) );
	unlink( ABSPATH . 'other.php' );
	sfi_put( $boot, $place );
	GuardNgin_Standard_Firewall::write( array( 'early' => '' ) );
	same( 'taken back once more: it stays, PHP can still ask for it', $place, file_get_contents( $boot ) );
	// The next try.
	$old = file_get_contents( ABSPATH . 'wordfence-waf.php' );
	ssw_site();
	sfi_put( $boot, $place );
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	$steps = ssw_run();
	same( 'the next try comes to its end', array( 'done', array( SSW_AIOS ), 'aios-bootstrap.php', array() ), array( end( $steps ), ssw_is()[0], ssw_is()[1], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	same( 'and nothing of Wordfence is in the file any more', false, strpos( file_get_contents( $boot ), 'wordfence' ) );
} );
// end of lane fire-back.

group( 'security swap: without an early firewall', static function () {
	ssw_site( false );
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	$steps = ssw_run();
	same( 'no wait for PHP', array( 'look', 'install', 'set', 'fire', 'off', 'test', 'file', 'done' ), $steps );
	same( 'All-In-One Security alone, and a firewall at every visit', array( array( SSW_AIOS ), array() ), array( ssw_is()[0], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	GuardNgin_Fixes::undo( ssw_line()['key'] );
	ssw_run();
	same( 'Undo', array( array( SSW_WF ), array() ), array( ssw_is()[0], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );

	// All-In-One Security was on beside Wordfence already.
	ssw_site();
	mkdir( WP_PLUGIN_DIR . '/' . dirname( SSW_AIOS ), 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . SSW_AIOS, '<?php' );
	$GLOBALS['on_activate']( SSW_AIOS );
	$GLOBALS['options']['active_plugins'][] = SSW_AIOS;
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	same( 'both were on: only Wordfence goes', array( SSW_NEW, true, array() ), array( ssw_is(), ssw_line()['ok'], array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );
	GuardNgin_Fixes::undo( ssw_line()['key'] );
	ssw_run();
	same( 'Undo: both are on, and Wordfence runs before every page', array( array( array( SSW_AIOS, SSW_WF ), 'wordfence-waf.php', true ), array() ), array( ssw_is(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) ) );

	// History says only what was really looked at.
	$said = static function ( $form, $early = false ) {
		ssw_site( $early );
		$GLOBALS['ssw_form'] = $form;
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		ssw_run();
		return preg_match( '~(Opened before and after.*?) The files and the data~', ssw_line()['message'], $m ) ? $m[1] : ssw_line()['message'];
	};
	same( 'History: with a form', 'Opened before and after, and the same: the home page, the login page, a page with a form. The form itself was not sent.', $said( '77' ) );
	same( 'History: no page with a form', 'Opened before and after, and the same: the home page, the login page. No page with a form was found, so no form was tested.', $said( null ) );

	$file = 'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php';
	ssw_site( false, array( $file ) );
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	same( 'another one', array( false, true ), array( in_array( $file, get_option( 'active_plugins' ), true ), ssw_line()['ok'] ) );
} );

group( 'security swap: when a person decides, and when it waits', static function () {
	$point = static function () {
		$i = array_column( GuardNgin_Check_Security::aios(), null, 'id' );
		$i = isset( $i['security-other'] ) ? $i['security-other'] : reset( $i );
		return array( $i['status'], $i['fix'] );
	};
	$stays = static function () {
		return array( GuardNgin_Fixes::apply( 'security-swap', 'automatic' )['ok'], GuardNgin_Security_Swap::is_open() );
	};
	ssw_site();
	$GLOBALS['ssw_tables']['wp_wfconfig'] = '1';
	same( 'somebody pays for it: a question', array( array( 'ask', 'security-swap-yes' ), array( false, false ) ), array( $point(), $stays() ) );
	same( 'the question is for a person in WordPress, with the reason', array( 'you', 'May GuardNgin put All-In-One Security in the place of Wordfence?', 1 ), array( GuardNgin_Check_Security::aios()[0]['who'], GuardNgin_Check_Security::aios()[0]['title'], preg_match( '~^Somebody pays for Wordfence~', GuardNgin_Check_Security::aios()[0]['confirm'] ) ) );
	same( 'after the click it goes', array( true, 'wordfence' ), array( GuardNgin_Fixes::apply( 'security-swap-yes', 'Ana' )['ok'], GuardNgin_Security_Swap::state()['slug'] ) );
	ssw_site();
	$GLOBALS['ssw_tables']['wp_wfls_2fa_secrets'] = '3';
	same( 'a second code: a question', array( array( 'ask', 'security-swap-yes' ), array( false, false ) ), array( $point(), $stays() ) );
	ssw_site( false, array( 'defender-security/wp-defender.php' ) );
	$GLOBALS['site_options']['wd_masking_login_settings'] = json_encode( array( 'enabled' => true, 'mask_url' => 'door' ) );
	same( 'the login address comes from it: it stays, and nobody is asked', array( array( 'info', '' ), array( false, false ), false ), array( $point(), $stays(), GuardNgin_Fixes::apply( 'security-swap-yes', 'Ana' )['ok'] ) );
	$GLOBALS['site_options']['wd_masking_login_settings'] = json_encode( array( 'enabled' => false, 'mask_url' => 'door' ) );
	delete_option( GuardNgin_Fixes::OFF ); // Of the try above.
	same( 'that is switched off: it goes', array( 'fix', 'security-swap' ), $point() );
	ssw_site();
	goes_hour( false );
	same( 'by day it waits', array( false, false ), $stays() );
	ssw_site();
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'without a backup it waits, and says so', array( array( 'info', '' ), array( false, false ), 'there is no complete backup yet' ), array( $point(), $stays(), GuardNgin_Security_Swap::needs() ) );
	ssw_site();
	sin_plugin( 'ninjafirewall/ninjafirewall.php', 'NinjaFirewall' );
	same( 'another one that GuardNgin does not know as well', array( array( 'info', '' ), array( false, false ) ), array( $point(), $stays() ) );
	ssw_site( false, array( 'ninjafirewall/ninjafirewall.php' ) );
	same( 'only that one: the older point', 'security-plugin', GuardNgin_Check_Security::aios()[0]['id'] );
	ssw_site();
	$GLOBALS['stub_multisite'] = true;
	same( 'a network', array( array( 'info', '' ), array( false, false ) ), array( $point(), $stays() ) );
	$GLOBALS['stub_multisite'] = false;
	ssw_site( true, array( SSW_WF, 'loginizer/loginizer.php' ) );
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	ssw_run();
	same( 'two of them: one after the other', array( true, 'security-swap', 'loginizer' ), array( ssw_line()['ok'], $point()[1], GuardNgin_Security_Swap::active()[0] ) );
} );

// lane https-only: two plugins that GuardNgin changes, and Really Simple Security beside them.
group( 'security swap: Really Simple Security beside it', static function () {
	$ssl   = 'really-simple-ssl/rlrsssl-really-simple-ssl.php';
	$imu   = 'imunify-security/imunify-security.php';
	$https = array( 'site_has_ssl' => true, 'ssl_enabled' => true, 'mixed_content_fixer' => 1, 'redirect' => 'htaccess' );
	$site  = static function ( $row ) use ( $ssl, $imu ) {
		ssw_site( true, array( SSW_WF, $imu, $ssl ) );
		sin_plugin( $ssl, 'Really Simple Security' );
		$GLOBALS['options']['rsssl_options'] = $row;
	};
	$on = static function () use ( $ssl, $imu ) {
		return array_values( array_intersect( array( SSW_AIOS, SSW_WF, $imu, $ssl ), get_option( 'active_plugins' ) ) );
	};
	$site( array( 'enable_firewall' => 1 ) + $https );
	same( 'it has a firewall: nothing is changed, and the point says why', array( false, 'info', 1 ), array( GuardNgin_Fixes::apply( 'security-swap', 'automatic' )['ok'], GuardNgin_Security_Swap::points()[0]['status'], preg_match( '~does not change that one: Really Simple Security\.~', GuardNgin_Security_Swap::points()[0]['detail'] ) ) );
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( '... and no backup is made for it', array( '', false ), array( GuardNgin_Security_Swap::needs(), isset( GuardNgin_Security_Swap::points()[0]['waits'] ) ) );
	$GLOBALS['options']['rsssl_options'] = $https;
	same( 'only for https: the backup is what is missing', array( 'there is no complete backup yet', true ), array( GuardNgin_Security_Swap::needs(), isset( GuardNgin_Security_Swap::points()[0]['waits'] ) ) );
	$site( $https );
	$row = $GLOBALS['options']['rsssl_options'];
	same( 'the first change begins', true, GuardNgin_Fixes::apply( 'security-swap', 'automatic' )['ok'] );
	ssw_run();
	same( 'Wordfence went, the others are on', array( true, array( SSW_AIOS, $imu, $ssl ) ), array( ssw_line()['ok'], $on() ) );
	same( 'the second change', true, GuardNgin_Fixes::apply( 'security-swap', 'automatic' )['ok'] );
	ssw_run();
	same( 'Imunify Security went, and Really Simple Security is on as it was', array( true, array( SSW_AIOS, $ssl ), $row ), array( ssw_line()['ok'], $on(), get_option( 'rsssl_options' ) ) );
	same( 'no page without a firewall', array(), array_values( array_unique( $GLOBALS['ssw_bad'] ) ) );
} );

group( 'security swap: it waited for a backup, and begins in the night after it', static function () {
	$R    = 'GuardNgin_Runner';
	$keep = static function () use ( $R ) {
		delete_option( $R::RESULTS );
		delete_option( GuardNgin_Again::OPTION );
		$R::slice( 'security:aios' );
		$all = get_option( $R::RESULTS );
		foreach ( $all['security']['items'] as $n => $i ) {
			$all['security']['items'][ $n ]['time'] = time() - 2 * HOUR_IN_SECONDS;
		}
		update_option( $R::RESULTS, $all );
		return array_column( $R::results()['security']['items'], null, 'id' )['security-other'];
	};
	// Only what belongs to this point, from the real list of the night.
	$night = static function () use ( $R ) {
		$has = preg_grep( '~^security:(.*,)?aios(,|$)~', $R::parts( 'daily' ) );
		update_option( $R::ROUND, array( 'started' => time(), 'kind' => 'daily', 'used' => 0, 'todo' => $has ? array( 'security:aios' ) : array(), 'stage' => 'check', 'again' => array(), 'left' => array(), 'goes' => 1 ) );
		for ( $n = 0; $n < 5 && ! GuardNgin_Security_Swap::is_open() && is_array( get_option( $R::ROUND ) ); $n++ ) {
			$R::work();
		}
		delete_option( $R::ROUND );
		$R::$timed = false;
		return GuardNgin_Security_Swap::is_open();
	};
	ssw_site();
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'the first look: calm, and it waits', array( 'info', true ), array_values( array_intersect_key( $keep(), array( 'status' => 1, 'waits' => 1 ) ) ) );
	same( 'a night without a backup: nothing begins', false, $night() );
	$keep();
	goes_backup();
	same( 'the backup is there: the same night looks and begins', true, $night() );
	same( 'as long as it goes on, the point is looked at too', array( 'info', true ), array_values( array_intersect_key( GuardNgin_Security_Swap::points()[0], array( 'status' => 1, 'waits' => 1 ) ) ) );

	ssw_site();
	$GLOBALS['options']['updraft_backup_history'] = array();
	$keep();
	goes_backup();
	goes_hour( false );
	same( 'by day the hourly look takes it', array( 'security:aios' ), array_keys( GuardNgin_Again::open( GuardNgin_Again::EVERY ) ) );
	GuardNgin_Again::timer();
	same( '... the point says that it goes in the next night, and nothing begins', array( 'fix', false, false ), array( array_column( $R::results()['security']['items'], null, 'id' )['security-other']['status'], GuardNgin_Security_Swap::is_open(), $night() ) );

	// lane https-only: one night for an update, another one for this.
	$log = static function ( $line ) use ( $night, $keep ) {
		ssw_site();
		$keep();
		$GLOBALS['options'][ GuardNgin_Window::LOG ] = array( 'u1' => $line + array( 'kind' => 'plugin', 'name' => 'a/a.php', 'title' => 'A', 'start' => time() - 3 * HOUR_IN_SECONDS, 'end' => time() - 3 * HOUR_IN_SECONDS, 'by' => 'night', 'result' => 'updated', 'hole' => true ) );
		return $night();
	};
	same( 'an update in this night: the next one does it', array( false, false ), array( $log( array() ), $log( array( 'result' => 'back' ) ) ) );
	same( 'yesterday, by a person, or one that never began: it goes', array( true, true, true ), array( $log( array( 'end' => time() - 20 * HOUR_IN_SECONDS, 'start' => time() - 20 * HOUR_IN_SECONDS ) ), $log( array( 'by' => 'Ana' ) ), $log( array( 'result' => 'failed' ) ) ) );

	// The last try did not work, and the next one has its day. A person who was asked has no day.
	$off = static function ( $until ) {
		ssw_site();
		$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'security-swap' => array( 'why' => 'failed', 'time' => time() - DAY_IN_SECONDS, 'message' => 'x.', 'until' => $until ) );
		$i = GuardNgin_Security_Swap::points()[0];
		return array( $i['status'], isset( $i['waits'] ) ? $i['waits'] : null );
	};
	$day = time() + 6 * HOUR_IN_SECONDS;
	same( 'a try that did not work: from the day of the next one on', array( array( 'info', array( 'until' => $day ) ), array( 'info', null ) ), array( $off( $day ), $off( 0 ) ) );
	ssw_site();
	$GLOBALS['ssw_tables']['wp_wfconfig']         = '1';
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'a question that waits for the backup', true, ! empty( GuardNgin_Security_Swap::points()[0]['waits'] ) );
	goes_backup();
	same( '... and then it is a question, not a wait', false, isset( GuardNgin_Security_Swap::points()[0]['waits'] ) );
	ssw_site();
	$GLOBALS['options']['updraft_backup_history'] = array();
	$GLOBALS['stub_multisite']                    = true;
	same( 'a network: no backup changes that, so it does not wait', false, isset( GuardNgin_Security_Swap::points()[0]['waits'] ) );
	$GLOBALS['stub_multisite'] = false;
	ssw_site( false, array() );
	$i = GuardNgin_Check_Security::aios()[0];
	same( 'no security plugin at all: something to do from the first look on, it never waits', array( 'fix', 'standard-aios-install' ), array( $i['status'], $i['fix'] ) );
	foreach ( array( $R::RESULTS, $R::HISTORY, GuardNgin_Again::OPTION, GuardNgin_Job::OPTION ) as $name ) {
		delete_option( $name );
	}
} );

group( 'security swap: lines of the others in .htaccess', static function () {
	$list = GuardNgin_Security_Swap::PLUGINS;
	$own  = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";
	foreach ( array(
		'solid-security' => "# BEGIN Kadence Security - Do not modify or remove this line\n# Kadence Security Config Details: 2\nOptions -Indexes\n# END Kadence Security - Do not modify or remove this line\n",
		'defender'       => "## WP Defender - Prevent information disclosure ##\nRequire all denied\n## WP Defender - End ##\n",
	) as $slug => $text ) {
		same( "$slug: only its own lines", $own, preg_replace( $list[ $slug ]['lines'], '', $text . $own ) );
		same( "$slug: after the others", $own, preg_replace( $list[ $slug ]['lines'], '', $own . $text ) );
	}
	same( 'nothing of WordPress', $own, preg_replace( array_filter( array_column( $list, 'lines' ) ), '', $own ) );
} );

group( 'security swap: what somebody writes into the database does nothing', static function () {
	$S    = 'GuardNgin_Security_Swap';
	$mu   = WPMU_PLUGIN_DIR . '/x.php';
	$evil = '<?php // wordfence/waf/bootstrap.php evil';
	$all  = static function () use ( $mu ) {
		clearstatcache();
		return array( ssw_keep()['files'], is_file( $mu ), ssw_is()[0] );
	};
	$base = array( 'time' => time(), 'slug' => 'wordfence', 'end' => 0, 'undo' => true, 'seen' => true, 'on' => true, 'done' => time(), 'back' => 0, 'asked' => 0 );
	$bad  = array(
		'a file in mu-plugins'  => array( 'stage' => 'back', 'early' => $mu, 'waf' => $evil ),
		'the file that is known' => array( 'stage' => 'back', 'early' => '', 'waf' => $evil ),
		'a settings file'       => array( 'stage' => 'back_line', 'pairs' => array( $mu => array( $evil, '' ) ) ),
		'lines in .htaccess'    => array( 'stage' => 'back_on', 'lines' => "AddHandler php .jpg\n" ),
		'aios-bootstrap.php'    => array( 'stage' => 'back_aios', 'first' => true, 'boot' => $evil ),
		'a quote in the path'   => array( 'stage' => 'back_line', 'early' => "/x'.evil().'/wordfence-waf.php", 'pairs' => array( ABSPATH . '.user.ini' => array( "x\n", '' ) ) ),
	);
	foreach ( array( 'no seal', 'a seal of another note' ) as $kind ) {
		foreach ( $bad as $what => $s ) {
			ssw_site();
			unlink( ABSPATH . 'wordfence-waf.php' ); // So that a file could come.
			is_dir( WPMU_PLUGIN_DIR ) || mkdir( WPMU_PLUGIN_DIR, 0777, true );
			$was = $all();
			$s  += $base;
			update_option( $S::STATE, 'no seal' === $kind ? $s : GuardNgin_Sealed::sealed( $S::OLD, $s ) );
			$S::watch();
			$S::go_on();
			same( "$what, $kind: nothing is written, and no timer", array( $was, false, false, '' ), array( $all(), $S::is_open(), wp_next_scheduled( $S::HOOK ), $S::chain() ) );
		}
	}
	$i = wp_list_filter( GuardNgin_Check_Security::aios(), array( 'id' => 'security-note-changed' ) );
	same( 'a calm point for our team', array( array( 'info', 'team' ) ), array_values( array_map( static function ( $i ) {
		return array( $i['status'], $i['who'] );
	}, $i ) ) );
	GuardNgin_Check_Security::aios();
	same( 'one line in History', 1, count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return false !== strpos( $e['title'], 'did nothing with it' );
	} ) ) );
	file_put_contents( ABSPATH . 'wordfence-waf.php', ssw_waf() );
	same( 'the plugin is changed all the same', true, GuardNgin_Fixes::apply( 'security-swap', 'automatic' )['ok'] );
	ssw_run();
	same( 'to its end', array( SSW_NEW, true ), array( ssw_is(), ssw_line()['ok'] ) );

	// The note for Undo.
	$note = get_option( $S::OLD );
	foreach ( array( 'waf' => $evil, 'early' => $mu, 'pairs' => array( $mu => array( $evil, '' ) ) ) as $name => $value ) {
		$new                       = $note;
		$new['wordfence'][ $name ] = $value;
		update_option( $S::OLD, $new );
		same( "the note for Undo with another $name: no Undo, and nothing is deleted because of it", array( false, false, false ), array( $S::handed( 'wordfence' ), $S::can_undo( $note['wordfence']['time'] ), $S::undo( $note['wordfence']['time'] )['ok'] ) );
	}
	update_option( $S::OLD, $note );
	same( 'the real one works', array( true, true ), array( $S::handed( 'wordfence' ), $S::can_undo( $note['wordfence']['time'] ) ) );

	// A narrow rule at the place of use too, also with a good seal.
	foreach ( array( $mu, "/a'b/wordfence-waf.php", '/a\\b/wordfence-waf.php', '/a/../wordfence-waf.php', "/a/wordfence-waf.php\n", 'wordfence-waf.php' ) as $path ) {
		same( 'no path for the firewall: ' . rtrim( $path ), array( false, false ), array( $S::is_early( $path ), GuardNgin_Standard_Firewall::with( $path ) ) );
	}
	same( 'the path of every website', true, $S::is_early( ABSPATH . 'wordfence-waf.php' ) );
	foreach ( array_diff_key( $bad, array( 'the file that is known' => 1, 'aios-bootstrap.php' => 1 ) ) as $what => $s ) {
		ssw_site();
		is_dir( WPMU_PLUGIN_DIR ) || mkdir( WPMU_PLUGIN_DIR, 0777, true );
		$was = $all();
		GuardNgin_Sealed::put( $S::STATE, $s + $base, true );
		$S::go_on();
		$now = $all();
		same( "$what, with a good seal: still no such file and no such line", array( false, $was[0]['.htaccess'], $was[0]['.user.ini'], $was[0]['aios-bootstrap.php'] ), array( $now[1], $now[0]['.htaccess'], $now[0]['.user.ini'], $now[0]['aios-bootstrap.php'] ) );
	}
} );

group( 'security swap: Undo that does not work, and old pages', static function () {
	$S    = 'GuardNgin_Security_Swap';
	$undo = static function ( $prepare ) {
		ssw_site();
		GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
		ssw_run();
		$prepare();
		GuardNgin_Fixes::undo( ssw_line()['key'] );
		ssw_run();
	};
	$undo( static function () {
		$GLOBALS['ssw_activate']  = $GLOBALS['on_activate'];
		$GLOBALS['on_activate'] = static function ( $file ) {
			if ( SSW_WF === $file ) {
				throw new RuntimeException( 'it does not start' );
			}
		};
	} );
	same( 'the old plugin cannot be switched on: it is not deleted in the next night, and All-In-One Security stays', array( array( SSW_AIOS ), false, true ), array( ssw_is()[0], $S::handed( 'wordfence' ), $S::instead() ) );
	$undo( static function () {
		// Somebody has changed the home page since then.
		$GLOBALS['ssw_title'] = 'Another shop';
	} );
	same( 'the home page was changed after the change: Undo compares with the one of now', array( SSW_OLD, 0 ), array( ssw_is(), count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return false !== strpos( $e['title'], 'After the way back' );
	} ) ) ) );
	$undo( static function () {
		$GLOBALS['ssw_title'] = 'Another shop';
		$GLOBALS['ssw_worse'] = static function () {
			return in_array( SSW_WF, (array) get_option( 'active_plugins' ), true );
		};
	} );
	same( 'the website is not as right before Undo: a person reads it', 1, count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return false !== strpos( $e['title'], 'After the way back' );
	} ) ) );
	$GLOBALS['ssw_title'] = null;

	$count = static function ( $text ) {
		return count( array_filter( GuardNgin_Events::all(), static function ( $e ) use ( $text ) {
			return 0 === strpos( $e['title'], $text );
		} ) );
	};
	ssw_site();
	GuardNgin_Fixes::apply( 'security-swap', 'automatic' );
	$steps = ssw_run( 'over' );
	same( 'killed after the line in History: there is one', array( true, 1, true ), array( in_array( 'KILLED', $steps, true ), $count( 'All-In-One Security has the place of Wordfence now' ), ssw_line()['ok'] ) );
	GuardNgin_Fixes::undo( ssw_line()['key'] );
	$steps = ssw_run( 'over' );
	same( 'Undo: the same', array( true, 1 ), array( in_array( 'KILLED', $steps, true ), $count( 'Wordfence is back and switched on' ) ) );

	ssw_site( false, array( 'better-wp-security/better-wp-security.php' ) );
	same( 'Solid Security without a key of a device: it goes by itself', array(), $S::asks( 'solid-security' ) );
	$GLOBALS['ssw_tables']['wp_itsec_webauthn_credentials'] = 'abc';
	same( 'somebody logs in with one: a question', 'codes', $S::asks( 'solid-security' )[0] );
} );

ssw_site( false, array() );
foreach ( array( '.user.ini', 'wordfence-waf.php', 'aios-bootstrap.php', '.htaccess' ) as $file ) {
	is_file( ABSPATH . $file ) && unlink( ABSPATH . $file );
}
wipe( WP_PLUGIN_DIR . '/wordfence' );
wipe( WPMU_PLUGIN_DIR );
$GLOBALS['server'] = null;
$GLOBALS['ajax']   = null;
unset( $GLOBALS['aio_wp_security'], $GLOBALS['aiowps_firewall_config'] );

group( 'swap: a block goes, and the line above and the line below stay two lines', static function () {
	$swap = GuardNgin_Security_Swap::LINES;
	$ini  = "; Wordfence WAF\nauto_prepend_file = '/home/x/wordfence-waf.php'\n; END Wordfence WAF\n";
	$is   = static function ( $rule, $text ) {
		return preg_replace( $rule, '', $text );
	};
	foreach ( array( '.user.ini', 'php.ini' ) as $name ) {
		same( "$name: no empty line around it", array( 'memory_limit' => '128M', 'upload_max_filesize' => '64M' ), parse_ini_string( $is( $swap[ $name ], "memory_limit = 128M\n{$ini}upload_max_filesize = 64M\n" ) ) );
		same( "$name: an empty line above goes with it", "memory_limit = 128M\nupload_max_filesize = 64M\n", $is( $swap[ $name ], "memory_limit = 128M\n\n{$ini}upload_max_filesize = 64M\n" ) );
	}
	same( '.htaccess: with the line ends of Windows too', "</IfModule>\r\n<IfModule mod_rewrite.c>\r\n", $is( $swap['.htaccess'], "</IfModule>\r\n" . str_replace( "\n", "\r\n", SSW_DENY ) . "<IfModule mod_rewrite.c>\r\n" ) );
	$own = "# Begin AIOWPSEC Firewall\nphp_value auto_prepend_file '/home/x/aios-bootstrap.php'\n# End AIOWPSEC Firewall\n";
	same( 'the block of All-In-One Security', array( "# END WordPress\n<Files x>\n", "# END WordPress\n<Files x>\n" ), array( $is( GuardNgin_Standard_Firewall::BLOCK, "# END WordPress\n$own<Files x>\n" ), $is( GuardNgin_Standard_Firewall::BLOCK, "# END WordPress\n\n$own<Files x>\n" ) ) );
} );
