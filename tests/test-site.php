<?php
/**
 * Tests of what the first round on a real website got wrong: the update cache of paid plugins, posts of a plugin that is
 * gone, new login keys together with a page cache, and a mailbox that refuses the login.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';

/** Posts and options as the checks ask for them. */
class Site_Db extends Fake_Db {
	public $all   = array(); // Published posts: id => type, title, content.
	public $table = array();
	public function get_results( $q = null ) {
		$sql  = is_array( $q ) ? $q[0] : $q;
		$args = is_array( $q ) ? $q[1] : array();
		$out  = array();
		if ( false !== strpos( $sql, 'AS size' ) ) {
			foreach ( false !== strpos( $sql, 'FROM wp_options' ) ? $this->table : array() as $id => $row ) {
				if ( $id > $args[1] && $id <= $args[2] ) {
					$out[] = (object) array( 'id' => $id, 'name' => $row[0], 'size' => strlen( $row[1] ), 'text' => substr( $row[1], 0, $args[0] ) );
				}
			}
			return $out;
		}
		foreach ( $this->all as $id => $p ) {
			$in = preg_match( '~post_type IN \(([^)]*)\)~', $sql, $m ) ? false !== strpos( $m[1], "'$p[0]'" ) : true;
			if ( $in && ( false === strpos( $sql, 'ID > %d' ) || $id > $args[0] ) ) {
				$out[] = (object) array( 'ID' => $id, 'post_type' => $p[0], 'post_title' => $p[1], 'post_content' => $p[2] );
			}
		}
		$max = preg_match( '~LIMIT (\d+)~', $sql, $m ) ? (int) $m[1] : 1000;
		return array_slice( $out, 0, $max );
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'MAX( id )' ) ) {
			$ids = false !== strpos( $q[0], 'FROM wp_options' ) ? array_filter( array_keys( $this->table ), static function ( $id ) use ( $q ) {
				return $id > $q[1][0];
			} ) : array();
			return $ids ? max( $ids ) : null;
		}
		if ( is_array( $q ) && false !== strpos( $q[0], 'SUBSTRING' ) ) {
			return substr( $this->table[ $q[1][2] ][1], $q[1][0] - 1, $q[1][1] );
		}
		if ( is_array( $q ) && preg_match( '~SELECT option_value FROM \S+ WHERE option_id~', $q[0] ) ) {
			return $this->table[ $q[1][0] ][1];
		}
		if ( is_array( $q ) && preg_match( '~^SELECT post_title FROM wp_posts .*post_type <> \'(\w+)\'~', $q[0], $m ) ) {
			// Which page has one of these texts in it?
			foreach ( $this->all as $p ) {
				foreach ( $q[1] as $text ) {
					if ( $m[1] !== $p[0] && false !== strpos( $p[2], stripslashes( trim( $text, '%' ) ) ) ) {
						return $p[1];
					}
				}
			}
			return null;
		}
		if ( is_array( $q ) && false !== strpos( $q[0], 'SELECT COUNT(*) FROM wp_posts' ) ) {
			$n = 0;
			foreach ( $this->get_results( $q[0] ) as $p ) {
				$n += false !== strpos( $p->post_content, trim( stripslashes( $q[1][0] ), '%' ) ) ? 1 : 0;
			}
			return $n;
		}
		return parent::get_var( $q );
	}
	public function get_col( $q ) {
		return array();
	}
}

group( 'site: update cache of paid plugins', static function () {
	$c     = 'GuardNgin_Check_Hacked';
	$own   = array( 'example.com' );
	$name  = md5( 'a paid plugin' );
	$long  = base64_encode( str_repeat( '1735600000:' . md5( 'k' ) . ':12:', 8 ) ); // Letters and numbers, as in a real link.
	$cache = static function ( $value, $more = array() ) {
		return serialize( array( 'timeout' => 1735600000, 'value' => $value ) + $more );
	};
	$json  = static function ( $more = array() ) use ( $long ) {
		return json_encode( $more + array( 'new_version' => '3.1', 'slug' => 'a-paid-plugin', 'package' => 'https://shop.example.net/edd-sl/package_download/' . $long, 'download_link' => 'https://shop.example.net/edd-sl/package_download/' . $long ) );
	};
	$is    = static function ( $name, $value ) use ( $c, $own ) {
		return finds_site( $c::judge_option( $name, $value, $own ) );
	};
	same( 'edd: the answer with its download link', '', $is( $name, $cache( $json() ) ) );
	same( 'edd: no answer', '', $is( $name, $cache( 'false' ) ) );
	$ev = 'ev' . 'al(base64_' . "decode('eA=='))";
	foreach ( array(
		'another name'       => array( 'a8f3k2x9q1', $cache( $json() ) ),
		'coded third field'  => array( $name, $cache( $json(), array( 'x' => $long ) ) ),
		'timeout is text'    => array( $name, serialize( array( 'timeout' => 'x', 'value' => $json() ) ) ),
		'no version'         => array( $name, $cache( json_encode( array( 'slug' => 'x', 'package' => 'https://shop.example.net/' . $long . $long ) ) ) ),
		'no slug'            => array( $name, $cache( json_encode( array( 'new_version' => '1', 'package' => 'https://shop.example.net/x' ) ) ) ),
		'something else'     => array( $name, 'x' ),
		'endless address'    => array( $name, $cache( $json( array( 'x' => 'https://shop.example.net/' . str_repeat( $long, 9 ) ) ) ) ),
		'coded piece'        => array( $name, $cache( $json( array( 'x' => $long . $long . $long ) ) ) ),
		'code'               => array( $name, $cache( $json( array( 'x' => $ev ) ) ) ),
		'no array'           => array( $name, $long ),
		'broken'             => array( $name, substr( $cache( $json() ), 0, -9 ) ),
	) as $what => $one ) {
		same( "edd: still a point, $what", true, '' !== $is( $one[0], $one[1] ) );
	}
	same( 'edd: PHP in it', true, '' !== $is( $name, $cache( $json( array( 'x' => '<?' . 'php echo 1;' ) ) ) ) );

	// A long one comes in pieces.
	$db              = new Site_Db();
	$GLOBALS['wpdb'] = $db;
	$run             = static function ( $value ) use ( $db, $name ) {
		$db->table = array( 5 => array( $name, $value ) );
		$job       = new GuardNgin_Job();
		$job->data = array( 'about' => 'Example' );
		return array_column( GuardNgin_Check_Hacked::database( $job ), 'status', 'id' )['security-odd-options'];
	};
	$changes = array( 'sections' => str_repeat( '<li>Fix for the slider</li>', 14000 ) );
	same( 'edd: a long one', 'ok', $run( $cache( $json( $changes ) ) ) );
	same( 'edd: too long to look at', 'ask', $run( $cache( $json( array( 'sections' => str_repeat( '<li>Fix for the slider</li>', 140000 ) ) ) ) ) );
	same( 'edd: a long one with a coded piece', 'ask', $run( $cache( $json( array( 'z' => str_repeat( $long, 1200 ) ) ) ) ) );
} );

/**
 * What judge_option() found.
 *
 * @param array $r Result.
 * @return string
 */
function finds_site( $r ) {
	return implode( ' ', array_keys( array_filter( array( 'code' => $r['code'], 'odd' => $r['odd'], 'spam' => $r['spam'], 'script' => $r['script'] ) ) ) );
}

group( 'site: posts of a plugin that is gone', static function () {
	$db                 = new Site_Db();
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['types']   = array( 'post' => true, 'page' => true, 'attachment' => true, 'et_layout' => false, 'secret' => false );
	$img                = static function ( $n ) {
		return '<img src="https://www.example.com/wp-content/uploads/' . $n . '.jpg">';
	};
	for ( $i = 1; $i < 70; $i++ ) {
		$db->all[ $i ] = array( 'product', "Test product $i", $img( "p$i" ) . '[wpforms id="1"]' );
	}
	$db->all[80] = array( 'et_layout', 'Test layout', $img( 'l' ) );
	$in          = static function () {
		return GuardNgin_Check_Content::in_pages( new GuardNgin_Job() )[0];
	};
	same( 'gone type: no missing pictures', 'ok', $in()['status'] );
	$db->all[90] = array( 'page', 'Our work', $img( 'x' ) );
	same( 'gone type: a page still counts', array( 'Pages that show a missing file: 1', 'x.jpg (Our work)' ), array( $in()['title'], $in()['detail'] ) );
	$GLOBALS['types']['product'] = true;
	same( 'gone type: the shop is back', 'Pages that show a missing file: 70', $in()['title'] );
	unset( $GLOBALS['types']['product'] );

	// A layout in the library of Divi: a visitor sees it only when a page uses it.
	$GLOBALS['types']['et_pb_layout'] = true;
	unset( $db->all[90] );
	$db->all[85] = array( 'et_pb_layout', 'Header of 2019', $img( 'h1' ) . $img( 'h2' ) );
	$db->all[86] = array( 'et_pb_layout', 'Another layout', '[et_pb_section global_module="85"]' );
	same( 'layout: nobody uses it', array( 'ok', '' ), array( $in()['status'], $in()['detail'] ) );
	foreach ( array( 'Divi 4' => '[et_pb_section global_module="85" saved_tabs="all"][/et_pb_section]', 'Divi 5' => '<!-- wp:divi/global-layout {"globalModule":"85"} /-->', 'by its number' => '[showmodule id="85"]', 'single quotes' => "[showmodule id='85']", 'no quotes' => '[showmodule id=85]', 'no quotes, more behind it' => '[showmodule id=85 a=1]', 'no quotes, closed' => '[showmodule id=85/]' ) as $what => $text ) {
		$db->all[91] = array( 'page', 'Prices', $text );
		same( "layout, $what: a page uses it, and is named", array( 'Pages that show a missing file: 2', 'h1.jpg (Prices), h2.jpg (Prices)' ), array( $in()['title'], $in()['detail'] ) );
	}
	$db->all[91] = array( 'page', 'Prices', '[et_pb_section global_module="850"] id="185" [x id=185] [x id=850] [x id=\'850\']' );
	same( 'layout: another number is another layout', 'ok', $in()['status'] );
	$GLOBALS['types'] = array_diff_key( $GLOBALS['types'], array( 'et_pb_layout' => 1 ) );
	unset( $db->all[85], $db->all[86], $db->all[91] );
	$db->all[90] = array( 'page', 'Our work', $img( 'x' ) );

	same( 'gone type: no test pages', 'ok', GuardNgin_Check_Content::tests()[0]['status'] );
	for ( $i = 100; $i < 250; $i++ ) {
		$db->all[ $i ] = array( 'product', 'Test product', '' );
	}
	$db->all[300] = array( 'page', 'Test page', '' );
	same( 'gone type: they do not hide a real test page', 'Test pages that visitors can see: 1', GuardNgin_Check_Content::tests()[0]['title'] );
	same( 'gone type: forms of others', 'forms-none', GuardNgin_Check_Forms::others()[0]['id'] );
	$db->all[301] = array( 'page', 'Contact', '[wpforms id="1"]' );
	same( 'gone type: a form on a page', 'WPForms on 1 page: not tested yet by GuardNgin', GuardNgin_Check_Forms::others()[0]['title'] );
	// Public, but without an address of its own: every address of it answers 404.
	$GLOBALS['types'] = array( 'post' => true, 'page' => true, 'attachment' => true, 'slide' => false );
	same( 'gone type: the pages to open', array( 'post', 'page' ), GuardNgin_Tools::seen_types( true ) );
	unset( $GLOBALS['types'] );
} );

group( 'site: All-In-One Security changes the login keys', static function () {
	$c                  = 'GuardNgin_Check_Security';
	$GLOBALS['options'] = array( 'active_plugins' => array( $c::AIOS ), 'aio_wp_security_configs' => array( 'aiowps_enable_salt_postfix' => '1' ) );
	$ids                = static function () use ( $c ) {
		return array_column( $c::aios(), 'status', 'id' );
	};
	same( 'keys: not in the list of what must be on', false, isset( $c::aios_on()['enable_salt_postfix'] ) );
	same( 'keys: without a page cache nothing to say', false, isset( $ids()['security-aios-keys'] ) );
	$GLOBALS['options']['active_plugins'][] = 'wp-rocket/wp-rocket.php';
	$GLOBALS['options']['gmt_offset']       = 8;
	$GLOBALS['main_site']                   = true;
	$GLOBALS['zone']                        = '+08:00';
	defined( 'WP_CACHE' ) || define( 'WP_CACHE', true );
	file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', "<?php // WP Rocket.\n" );
	$item                                   = array_column( $c::aios(), null, 'id' );
	same( 'keys: with one it is a point', 'fix', isset( $item['security-aios-keys'] ) ? $item['security-aios-keys']['status'] : '' );
	same( 'keys: with the reason and the click path', 1, preg_match( '~WP Rocket.*refresh the page.*WP Security > User Security > Salt~s', $item['security-aios-keys']['detail'] ) );
	$GLOBALS['options']['aio_wp_security_configs'] = array( 'aiowps_enable_salt_postfix' => '' );
	same( 'keys: off is right', false, isset( $ids()['security-aios-keys'] ) );
	unlink( WP_CONTENT_DIR . '/advanced-cache.php' );
	$GLOBALS['zone'] = 'UTC';
} );

group( 'site: new keys clear the page cache', static function () {
	$S               = 'GuardNgin_Schedule';
	$GLOBALS['wpdb'] = new Fake_Db();
	$GLOBALS['cron'] = array();
	$visit           = static function () {
		request();
		GuardNgin_Schedule::init();
		do_action( 'init' );
	};
	$job = static function () use ( $S ) {
		if ( ! isset( $GLOBALS['cron'][ $S::KEYS ] ) ) {
			return 'not planned';
		}
		unset( $GLOBALS['cron'][ $S::KEYS ] );
		$GLOBALS['steps'] = array();
		do_action( $S::KEYS );
		return implode( ' ', $GLOBALS['steps'] );
	};
	$GLOBALS['options'] = array( 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ) );
	$GLOBALS['steps']   = array();
	$GLOBALS['salt']    = '';
	$visit();
	same( 'new keys: the first time they are only noted', 'not planned', $job() );
	same( 'new keys: the keys themselves are not kept', false, strpos( (string) get_option( $S::KEYS ), 'wp_salt' ) );
	$visit();
	same( 'new keys: nothing changed', 'not planned', $job() );
	$GLOBALS['salt'] = 'week 2';
	$visit();
	same( 'new keys: the visitor clears nothing', array(), $GLOBALS['steps'] );
	$GLOBALS['cron'][ $S::KEYS ] = 7;
	$visit();
	same( 'new keys: planned once, not moved by every visitor', 7, $GLOBALS['cron'][ $S::KEYS ] );
	same( 'new keys: the timer does, once', array( 'pages', 'not planned' ), array( $job(), ( $visit() ?: $job() ) ) );
	$log = GuardNgin_Fixes::log();
	same( 'new keys: in the log of fixes, by itself', array( 'cache-keys', 'automatic', true ), array( $log[0]['fix'], $log[0]['by'], $log[0]['ok'] ) );
	same( 'new keys: in History, calm', array( 'fix', 'cache-keys', 'info' ), array( GuardNgin_Events::all()[0]['type'], GuardNgin_Events::all()[0]['id'], GuardNgin_Events::all()[0]['status'] ) );
	same( 'new keys: no mark stays', array( false, null ), array( get_option( $S::CLEARING ), $GLOBALS['wpdb']->get_var( array( '', array( GuardNgin_Lock::NAME ) ) ) ) );

	// Somebody is checking: later.
	$GLOBALS['salt'] = 'week 3';
	$visit();
	$lock = GuardNgin_Lock::take();
	same( 'new keys: waits for a running check', array( '', true ), array( $job(), isset( $GLOBALS['cron'][ $S::KEYS ] ) ) );
	GuardNgin_Lock::give( $lock );
	same( 'new keys: then it works', 'pages', $job() );

	// A plugin that gives other keys every time must not keep the cache empty.
	foreach ( array( 'a', 'b', 'c' ) as $n ) {
		$GLOBALS['salt'] = $n;
		$visit();
		$last = $job();
	}
	same( 'new keys: three times a day at most, then later', array( '', true ), array( $last, isset( $GLOBALS['cron'][ $S::KEYS ] ) && $GLOBALS['cron'][ $S::KEYS ] > time() + 20 * HOUR_IN_SECONDS ) );

	// PHP or WP Rocket stops: the timer does it again, never a visitor.
	$GLOBALS['options'] = array( 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ), $S::KEYS => 'old' );
	$GLOBALS['cron']    = array();
	$visit();
	$GLOBALS['stop_at'] = 1;
	$job();
	$GLOBALS['stop_at'] = 0;
	same( 'new keys: stopped half-way, no mark for the next visitor', false, get_option( $S::CLEARING ) );
	unset( $GLOBALS['cron'][ $S::KEYS ] );
	$visit();
	same( 'new keys: the timer is planned again', true, isset( $GLOBALS['cron'][ $S::KEYS ] ) );

	// Without WP Rocket.
	$GLOBALS['options'] = array( 'active_plugins' => array(), $S::KEYS => 'old' );
	$GLOBALS['cron']    = array();
	$visit();
	same( 'new keys: no page cache, nothing to do and nothing to say', array( '', array() ), array( $job(), GuardNgin_Events::all() ) );
	$GLOBALS['options'] = array( 'active_plugins' => array( 'litespeed-cache/litespeed-cache.php' ), $S::KEYS => 'old' );
	$visit();
	same( 'new keys: another page cache, a person is told', array( '', 'todo' ), array( $job(), GuardNgin_Events::all() ? GuardNgin_Events::all()[0]['status'] : '' ) );
	$visit();
	same( 'new keys: told once', 'not planned', $job() );
	$GLOBALS['salt'] = '';

	// The database cannot be written: not again and again.
	$GLOBALS['options']    = array( 'active_plugins' => array( 'wp-rocket/wp-rocket.php' ), $S::KEYS => 'old' );
	$GLOBALS['cron']       = array( $S::KEYS => 1 );
	$GLOBALS['refuse']     = $S::KEYS;
	same( 'new keys: when that cannot be noted, nothing is cleared', '', $job() );
	unset( $GLOBALS['refuse'] );

	$GLOBALS['cron'] = array( $S::KEYS => 1 );
	GuardNgin_Schedule::deactivate();
	same( 'new keys: switched off, no timer stays', false, isset( $GLOBALS['cron'][ $S::KEYS ] ) );
	same( 'new keys: deleted with the plugin', 2, preg_match_all( "~'keys'|'guardngin_keys'~", file_get_contents( GUARDNGIN_DIR . 'uninstall.php' ) ) );
} );

group( 'site: old advice goes with the update', static function () {
	$t = 'GuardNgin_Tools';
	update_option( 'guardngin_results', array(
		'security' => array( 'items' => array( $t::item( 'security-aios-on', 'ask', 'x' ), $t::item( 'security-odd-options', 'ask', 'x' ) ) ),
		'content'  => array( 'items' => array( $t::item( 'content-pictures', 'ask', 'x' ), $t::item( 'content-media', 'ask', 'x' ) ) ),
	) );
	GuardNgin_Schedule::forget_leftovers();
	$all = get_option( 'guardngin_results' );
	same( 'old advice: only what was wrong goes, a sign of a hack stays', array( array( 'security-odd-options' ), array( 'content-media' ) ), array( array_column( $all['security']['items'], 'id' ), array_column( $all['content']['items'], 'id' ) ) );
} );

group( 'site: the mailbox refuses the login', static function () {
	GuardNgin_Runner::load( 'maillog' );
	$log  = static function ( ...$list ) {
		$GLOBALS['options']['guardngin_mail_log'] = array();
		foreach ( $list as $n => $one ) {
			$GLOBALS['options']['guardngin_mail_log'][] = array( 'time' => time() - 100000 + 3600 * $n, 'result' => $one, 'to' => 'a***@example.com', 'subject' => '' );
		}
		return GuardNgin_Check_Maillog::run();
	};
	$no   = 'failed (login refused)';
	$item = $log( 'sent', $no, $no, 'held' );
	same( 'mail login: one point, about everything', array( 1, 'maillog-login', 'ask' ), array( count( $item ), $item[0]['id'], $item[0]['status'] ) );
	same( 'mail login: the title says it', 'This website sends no email at all, also no enquiries: the mailbox refuses the login', $item[0]['title'] );
	same( 'mail login: what to do', 1, preg_match( '~password of the mailbox.*mail plugin.*hosting company~s', $item[0]['detail'] ) );
	same( 'mail login: since when, and how many', 1, preg_match( '~Since ' . wp_date( 'Y-m-d H:i', time() - 96400 ) . '.*: 2\b~', $item[0]['detail'] ) );
	same( 'mail login: urgent', true, in_array( 'maillog-login', GuardNgin_Events::URGENT, true ) );
	same( 'mail login: it works again', array( 'maillog', 'ok' ), array( $log( $no, 'sent' )[0]['id'], $log( $no, 'sent' )[0]['status'] ) );
	same( 'mail login: another reason since', 'maillog', $log( $no, 'failed (no connection)' )[0]['id'] );
	foreach ( array( 'easy-wp-smtp/easy-wp-smtp.php' => 'Easy WP SMTP', 'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP', 'wp-mail-smtp-pro/wp_mail_smtp.php' => 'WP Mail SMTP', 'fluent-smtp/fluent-smtp.php' => 'FluentSMTP', 'post-smtp/postman-smtp.php' => 'Post SMTP' ) as $file => $name ) {
		$GLOBALS['options']['active_plugins'] = array( 'other/other.php', $file );
		same( "mail login: names $name", true, false !== strpos( $log( $no )[0]['detail'], "in $name" ) );
	}

	// Which errors are a refused login?
	foreach ( array(
		'SMTP Error: Could not authenticate.'                                                  => $no,
		'535 5.7.8 Username and Password not accepted.'                                        => $no,
		'535 Incorrect authentication data'                                                    => $no,
		'550-5.7.26 Unauthenticated email from example.com is not accepted due to DMARC policy' => 'failed (sender not trusted)',
		'550 SPF authentication failed'                                                        => 'failed (sender not trusted)',
		'SMTP connect() failed.'                                                               => 'failed (no connection)',
	) as $text => $want ) {
		$GLOBALS['options'] = array();
		GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', $text, array( 'to' => 'x@example.com' ) ) );
		same( "mail login: $text", $want, GuardNgin_Maillog::all()[0]['result'] );
	}

	// It gets worse: the old point is not solved.
	$GLOBALS['options'] = array(
		'guardngin_history' => array( array( 'problems' => array( 'maillog' => 'Emails that could not be sent: 3' ), 'log' => '' ) ),
		'guardngin_results' => array( 'maillog' => array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'maillog-login', 'ask', 'x' ) ) ) ),
	);
	GuardNgin_Runner::finish();
	same( 'mail login: only the news, urgent', array( array( 'maillog-login', 'urgent' ) ), array_map( static function ( $e ) {
		return array( $e['id'], $e['status'] );
	}, GuardNgin_Events::all() ) );
	same( 'mail login: nothing solved in the history of rounds', array(), GuardNgin_Runner::history()[1]['solved'] );
	$GLOBALS['options']['guardngin_results']['maillog']['items'] = array( GuardNgin_Tools::item( 'maillog', 'ok', 'Emails sent' ) );
	GuardNgin_Runner::finish();
	same( 'mail login: solved later', 'solved', GuardNgin_Events::all()[0]['type'] );
} );
