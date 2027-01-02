<?php
/**
 * Tests of version 1.3.4: small points that said too much, too little, or two things at once.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'watch' ) as $gn_file ) {
	require_once $gn_file;
}

$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';

/**
 * Items as id => status, title and detail in one line.
 *
 * @param array $items Items.
 * @return array
 */
function in_words( $items ) {
	$out = array();
	foreach ( $items as $i ) {
		$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ( $i['detail'] ? ' | ' . $i['detail'] : '' );
	}
	return $out;
}

/**
 * A step in as many requests as it needs.
 *
 * @param callable   $step Step.
 * @param float|null $time Work time of one request in seconds. Null = no limit.
 * @return array Items as in_words().
 */
function in_pieces( $step, $time = null ) {
	$job = new GuardNgin_Job();
	for ( $n = 1; $n < 200; $n++ ) {
		rested();
		GuardNgin_Job::clock( $time );
		$out = $step( $job );
		GuardNgin_Job::clock( null );
		if ( null !== $out ) {
			$GLOBALS['pieces'] = $n;
			return in_words( $out );
		}
	}
	return array( 'never ends' );
}

/**
 * Is this folder in use, when one plugin has this text in a PHP file?
 *
 * @param string $folder Path in wp-content.
 * @param string $text   PHP.
 * @return bool
 */
function folder_in_use( $folder, $text ) {
	foreach ( array( WP_PLUGIN_DIR, WP_CONTENT_DIR . '/' . $folder ) as $dir ) {
		is_dir( $dir ) && wipe( $dir );
		mkdir( $dir, 0777, true );
	}
	mkdir( WP_PLUGIN_DIR . '/other' );
	file_put_contents( WP_PLUGIN_DIR . '/other/a.php', "<?php\n" . $text );
	$say = in_pieces( array( 'GuardNgin_Check_Housekeeping', 'leftovers_left' ) );
	wipe( WP_PLUGIN_DIR );
	wipe( WP_CONTENT_DIR . '/' . $folder );
	return 0 === strpos( $say['house-leftovers'], 'info No leftovers that nothing uses' );
}

group( 'leftovers: the plugin or its folder', static function () {
	$plugins = array( 'cache/autoptimize', 'uploads/wp-optimize', 'uploads/wp-file-manager', 'uploads/wp-file-manager-pro', 'uploads/really-simple-ssl' );
	foreach ( $plugins as $path ) {
		$name = basename( $path );
		// As WP Rocket, UpdraftPlus and others write it: this is the plugin.
		foreach ( array(
			"if ( is_plugin_active( '$name/$name.php' ) ) {",
			"add_action( 'activate_$name/$name.php', 'x' );",
			"is_plugin_active( \"$name/main-file.php\" );",
			"require PATH . 'plugins/$name.php';",
			"file_exists( WP_PLUGIN_DIR . '/$name/$name.php' );",
			"file_exists( \"{\$plugins}/$name/$name.php\" );",
			"if ( '$name.php' === \$file ) {",
			"\$link = 'https://wordpress.org/plugins/$name/';",
			"\$logo = URL . '/images/$name.png';",
			"\$all = array( '$name' => Vendor\\Plugins\\Some_Class::class );\n\$more = array( '$name' => [ 'options' ] );",
		) as $text ) {
			same( "leftovers: $path, only the plugin is named: $text", false, folder_in_use( $path, $text ) );
		}
		// The folder, or nobody can say it.
		foreach ( array(
			"\$dir = WP_CONTENT_DIR . '/$path';",
			"\$dir = '$path/x';",
			"\$dir = '/$path/$name.php';",
			"\$dir = \$parent . '/$name/';",
			"\$dir = \$parent . '$name';",
			"\$dir = \"{\$parent}$name\";",
			"file_put_contents( \$parent . '$name/index.php', '' );",
			"file_put_contents( \$parent . '/$name/data.php', '' );",
			"\$dirs = array( '$name' => array( 'keep' => 1 ) );",
			"is_plugin_active( '$name/$name.php' ) && wipe( '/$name' );",
			"\$all = array( '$name' => Some_Class::class ); \$dir = \$parent . '$name';",
		) as $text ) {
			same( "leftovers: $path, in use: $text", true, folder_in_use( $path, $text ) );
		}
	}
	// Names that no plugin folder has: only a file with the name is something else.
	same( 'leftovers: another list', array( true, true, true, false, false ), array( folder_in_use( 'wflogs', "'wflogs/rules.php'" ), folder_in_use( 'uploads/smush', "'smush'" ), folder_in_use( 'litespeed', "'plugins/litespeed/'" ), folder_in_use( 'litespeed', "'hosting/litespeed.php'" ), folder_in_use( 'litespeed', "get_option( 'litespeed.conf.cache-rest' )" ) ) );
	same( 'leftovers: every folder of the list that has the name of a plugin is tested here', array(), array_values( array_diff( array_filter( array_keys( GuardNgin_Check_Housekeeping::leftovers() ), static function ( $path ) {
		return in_array( basename( $path ), array_merge( ...array_values( GuardNgin_Check_Housekeeping::leftovers() ) ), true );
	} ), $plugins ) ) );
} );

group( 'email log: a login that works again', static function () {
	GuardNgin_Runner::load( 'maillog' );
	$at  = strtotime( '-3 days 08:00' );
	$log = static function ( ...$list ) use ( $at ) {
		$GLOBALS['options']['guardngin_mail_log'] = array();
		foreach ( $list as $n => $one ) {
			$GLOBALS['options']['guardngin_mail_log'][] = array( 'time' => $at + 3600 * $n, 'result' => $one, 'to' => "a$n***@example.com", 'subject' => '' );
		}
		return in_words( GuardNgin_Check_Maillog::run() );
	};
	$when = static function ( $n ) use ( $at ) {
		return wp_date( 'Y-m-d H:i', $at + 3600 * $n );
	};
	$no    = 'failed (login refused)';
	$other = 'failed (no connection)';
	$all   = $log( 'sent', $no, $no, 'sent', 'sent' );
	same( 'refused before: no question, the good point and one line', array( 'maillog', 'maillog-login' ), array_keys( $all ) );
	same( 'refused before: the good point', 0, strpos( $all['maillog'], 'ok Emails sent in 30 days: 3' ) );
	same( 'refused before: an info line, with the time and since when it works', array( 0, 1 ), array( strpos( $all['maillog-login'], 'info ' ), preg_match( '~: 2 \| .*' . $when( 1 ) . '.*' . $when( 2 ) . '.* again since ' . $when( 3 ) . '~', $all['maillog-login'] ) ) );
	$all = $log( $no, $other, 'sent', $no, 'held', 'sent' );
	same( 'another failure stays a question, with the right number and the right last one', 'ask Emails that could not be sent: 1 | Last one ' . $when( 1 ) . ', to a1***@example.com: ' . $other . '. Sent: 2.', $all['maillog'] );
	same( 'and the refused ones are a line of their own', array( 0, 1 ), array( strpos( $all['maillog-login'], 'info ' ), preg_match( '~: 2 \|.* again since ' . $when( 5 ) . '~', $all['maillog-login'] ) ) );
	same( 'refused after the last email that went out: all is still a question', array( 'maillog-login' ), array_keys( $log( 'sent', $no ) ) );
	same( 'the same, and it was refused earlier too', 1, preg_match( '~^ask .* Since ' . $when( 2 ) . ', emails that did not go out: 1\.~', $log( $no, 'sent', $no )['maillog-login'] ) );
	same( 'refused, then another failure, and nothing went out: both count', array( 'maillog' => 'ask Emails that could not be sent: 2 | Last one ' . $when( 1 ) . ', to a1***@example.com: ' . $other . '. Sent: 0.' ), $log( $no, $other ) );
	same( 'a held test proves nothing', array( 'maillog-login' ), array_keys( $log( $no, 'held' ) ) );
	$all = $log( $no, 'sent', $other );
	same( 'refused, works, and then another failure', array( 'maillog', 'maillog-login', 0, 0 ), array( array_keys( $all )[0], array_keys( $all )[1], strpos( $all['maillog'], 'ask Emails that could not be sent: 1 ' ), strpos( $all['maillog-login'], 'info ' ) ) );
	same( 'nothing refused: no such line', array( 'maillog' ), array_keys( $log( 'sent', $other, 'sent' ) ) );
} );

group( 'an option that another process has changed', static function () {
	$start = static function ( $options, $at_start ) {
		$GLOBALS['options']  = $options;
		$GLOBALS['at_start'] = $at_start;
		$GLOBALS['cache']    = array();
	};
	foreach ( array( 'loaded at the start' => array( 'x' ), 'loaded alone' => array() ) as $what => $list ) {
		$start( array( 'x' => 'old', 'y' => 'y' ), $list );
		get_option( 'x' );
		$GLOBALS['options']['x'] = 'new';
		same( "fresh, $what: WordPress does not see it", 'old', get_option( 'x' ) );
		same( "fresh, $what: changed", 'new', GuardNgin_Lock::fresh( 'x' ) );
		same( "fresh, $what: from then on", 'new', get_option( 'x' ) );
		unset( $GLOBALS['options']['x'] );
		same( "fresh, $what: deleted", 'none', GuardNgin_Lock::fresh( 'x', 'none' ) );
		$GLOBALS['options']['x'] = 'again';
		same( "fresh, $what: there again", 'again', GuardNgin_Lock::fresh( 'x', 'none' ) );
	}
	// All others that load at the start are not loaded again for nothing.
	$start( array( 'x' => 'old', 'y' => 'y' ), array( 'y' ) );
	get_option( 'y' );
	$GLOBALS['options']['y'] = 'other';
	GuardNgin_Lock::fresh( 'x' );
	same( 'fresh: an option that loads alone leaves the others as they are', 'y', get_option( 'y' ) );
	$GLOBALS['cache'] = null;
} );

/** Enquiries with their time: 'vault' in the table of Form Vault, 'flamingo' in the posts of Flamingo. All in UTC, as both keep them. */
class Small_Enquiries extends Fake_Db {
	public $vault    = array();
	public $flamingo = array();
	public function get_var( $q ) {
		if ( ! is_array( $q ) || ! preg_match( '~wp_dfv_submissions|flamingo_inbound~', $q[0], $m ) ) {
			return parent::get_var( $q );
		}
		$own              = 'flamingo_inbound' === $m[0] ? $this->flamingo : $this->vault;
		$this->last_error = null === $own ? 'no such table' : '';
		if ( null === $own ) {
			return null;
		}
		$should = 'flamingo_inbound' === $m[0] ? "~post_status = 'publish' AND post_date_gmt BETWEEN %s AND %s$~" : '~is_spam = 0 AND submitted_at BETWEEN %s AND %s$~';
		same( 'enquiries: no spam and no test, in a time', 1, preg_match( $should, $q[0] ) );
		return (string) count( array_filter( $own, static function ( $time ) use ( $q ) {
			return gmdate( 'Y-m-d H:i:s', $time ) >= $q[1][0] && gmdate( 'Y-m-d H:i:s', $time ) <= $q[1][1];
		} ) );
	}
}
// form_vault_status() says what is in $GLOBALS['fv']['status'].
require_once __DIR__ . '/vault-stubs.php';

group( 'email log: a refused login between two rounds', static function () {
	$at    = strtotime( '-3 days 08:00' );
	$no    = 'failed (login refused)';
	$db    = null;
	$fresh = static function () use ( &$db, $at ) {
		$db                    = new Small_Enquiries();
		$GLOBALS['wpdb']       = $db;
		$GLOBALS['zone']       = '+08:00';
		$GLOBALS['options']    = array();
		$GLOBALS['fv']['status'] = array( 'healthy' => false, 'saves_since' => $at - 9, 'unsent' => array( 'open' => 0, 'first' => 0, 'last' => 0 ) );
	};
	$look = static function ( $list, $form = array() ) use ( $at ) {
		$GLOBALS['options']['guardngin_mail_log'] = array();
		foreach ( $list as $n => $one ) {
			$GLOBALS['options']['guardngin_mail_log'][] = array( 'time' => $at + 3600 * $n, 'result' => $one, 'to' => 'a***@example.com', 'subject' => '' ) + ( isset( $form[ $n ] ) ? array( 'form' => $form[ $n ] ) : array() );
		}
		return array_column( GuardNgin_Check_Maillog::run(), null, 'id' );
	};
	$news = static function () {
		return array_map( static function ( $e ) {
			return array( $e['type'], $e['id'], $e['status'] );
		}, GuardNgin_Events::all() );
	};

	// Nobody knows of an enquiry: one line, and one event.
	$fresh();
	$db->vault    = array( $at - 9000, $at + 3 * 3600 );
	$db->flamingo = null;
	$all          = $look( array( 'sent', $no, $no, 'sent' ) );
	same( 'between: one line of information', array( array( 'maillog', 'maillog-login' ), 'info' ), array( array_keys( $all ), $all['maillog-login']['status'] ) );
	same( 'between: an event', array( array( 'solved', 'maillog-login', 'info' ) ), $news() );
	$e = GuardNgin_Events::all()[0];
	same( 'between: the event has no name in its title, and says when', array( 0, 1 ), array( preg_match( '~@|\d{4}-~', $e['title'] ), preg_match( '~' . wp_date( 'Y-m-d H:i', $at + 3600 ) . '~', GuardNgin_Events::more( $e ) ) ) );
	$look( array( 'sent', $no, $no, 'sent' ) );
	$look( array( 'sent', $no, $no, 'sent', 'sent' ) );
	same( 'between: the event comes once', 1, count( $news() ) );
	// This event is from now, and the log is from days ago: give it its real age.
	$GLOBALS['options'][ GuardNgin_Events::OPTION ][0]['time'] = $at + 4 * 3600;
	$look( array( 'sent', $no, $no, 'sent', 'sent', $no, 'sent' ) );
	same( 'between: again for a later time', 2, count( $news() ) );
	// A round has seen it while it lasted: its own events say it all.
	$fresh();
	GuardNgin_Events::add( 'problem', 'maillog-login', 'urgent', 'x' );
	$look( array( 'sent', $no, 'sent' ) );
	same( 'between: known already', array( array( 'problem', 'maillog-login', 'urgent' ) ), $news() );
	$fresh();
	$look( array( 'sent', $no, $no ) );
	same( 'between: not while it lasts', array(), $news() );

	// Enquiries came in that time.
	foreach ( array( 'vault' => 'Form Vault', 'flamingo' => 'Flamingo' ) as $where => $name ) {
		$fresh();
		$db->$where = array( $at, $at + 3600 - 5, $at + 5400, $at + 7200 + 20, $at + 3 * 3600 );
		$all        = $look( array( 'sent', $no, $no, 'sent' ) );
		same( "enquiries in $name: a question, and no second line", array( array( 'maillog', 'maillog-enquiries' ), 'ask', 'Enquiries that did not arrive by email: 3' ), array( array_keys( $all ), $all['maillog-enquiries']['status'], $all['maillog-enquiries']['title'] ) );
		same( "enquiries in $name: says when, why and where", 1, preg_match( '~' . wp_date( 'Y-m-d H:i', $at + 3600 ) . '.*' . wp_date( 'Y-m-d H:i', $at + 7200 ) . " the mailbox refused the login.*$name~", $all['maillog-enquiries']['detail'] ) );
		same( "enquiries in $name: the round writes the event", array(), $news() );
	}
	$fresh();
	$all = $look( array( 'sent', $no, $no, $no, 'failed (no connection)', 'sent' ), array( 1 => 'a', 2 => 'a', 3 => 'b', 4 => 'c' ) );
	same( 'enquiries: the form itself, with two emails for one', 'Enquiries that did not arrive by email: 2', isset( $all['maillog-enquiries'] ) ? $all['maillog-enquiries']['title'] : '' );
	$fresh();
	$db->vault = array( $at + 3600, $at + 7200 );
	$all       = $look( array( 'sent', $no, $no, 'sent' ), array( 1 => 'a', 2 => 'b' ) );
	same( 'enquiries: the same ones are not counted twice', 'Enquiries that did not arrive by email: 2', $all['maillog-enquiries']['title'] );
	$db->vault = array( $at + 3600 );
	$all       = $look( array( 'sent', $no, $no, 'sent' ), array( 1 => 'a', 2 => 'b' ) );
	same( 'enquiries: the larger number counts', array( 'Enquiries that did not arrive by email: 2', 0 ), array( $all['maillog-enquiries']['title'], preg_match( '~Form Vault~', $all['maillog-enquiries']['detail'] ) ) );
	// Two times with a good one between them: only what fell into the bad ones.
	$db->vault = array( $at + 3600, $at + 7200 + 1800, $at + 5 * 3600 );
	$all       = $look( array( 'sent', $no, 'sent', 'sent', 'sent', $no, 'sent' ) );
	same( 'enquiries: not the ones between two times', 'Enquiries that did not arrive by email: 2', $all['maillog-enquiries']['title'] );
	// The new Form Vault knows for which ones somebody said "done".
	$GLOBALS['fv']['status']['healthy'] = true;
	same( 'enquiries: all are done in Form Vault', array( 'maillog', 'maillog-login' ), array_keys( $look( array( 'sent', $no, 'sent' ), array( 1 => 'a' ) ) ) );
	$GLOBALS['fv']['status']['saves_since'] = $at + 9000;
	same( 'enquiries: but it was not there yet at that time', true, isset( $look( array( 'sent', $no, 'sent' ), array( 1 => 'a' ) )['maillog-enquiries'] ) );
	$GLOBALS['fv']['status']['saves_since'] = $at - 9;
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 1, 'first' => $at + 3600, 'last' => $at + 3600 );
	same( 'enquiries: one is open', true, isset( $look( array( 'sent', $no, 'sent' ) )['maillog-enquiries'] ) );
	$GLOBALS['fv']['status']['unsent'] = array( 'open' => 1, 'first' => $at - 90000, 'last' => $at - 80000 );
	same( 'enquiries: an open one from another time', false, isset( $look( array( 'sent', $no, 'sent' ) )['maillog-enquiries'] ) );
	// Form Vault 2.0 has no word about unsent ones, and a later one could name them in another way. Then they are counted.
	$db->vault = array( $at + 3600 );
	foreach ( array( 'none' => null, 'empty' => array(), 'only the number' => array( 'open' => 0 ), 'no last one' => array( 'open' => 0, 'first' => 0 ), 'no list' => 0 ) as $what => $unsent ) {
		$GLOBALS['fv']['status'] = array( 'version' => '2.0.0', 'sources' => array( 'cf7' ), 'healthy' => true, 'saves_since' => $at - 9, 'leads_30_days' => 5, 'last_lead' => $at, 'oldest_lead' => $at - 9 ) + ( null === $unsent ? array() : array( 'unsent' => $unsent ) );
		$all                   = $look( array( 'sent', $no, 'sent' ) );
		same( "enquiries: Form Vault does not say it, $what", array( 'ask', 'Enquiries that did not arrive by email: 1' ), isset( $all['maillog-enquiries'] ) ? array( $all['maillog-enquiries']['status'], $all['maillog-enquiries']['title'] ) : array_keys( $all ) );
	}
	$GLOBALS['fv']['status'] = array( 'version' => '9.0.0' );
	same( 'enquiries: Form Vault says nothing that GuardNgin knows', true, isset( $look( array( 'sent', $no, 'sent' ) )['maillog-enquiries'] ) );
	$GLOBALS['wpdb'] = new Fake_Db();
	$GLOBALS['zone'] = 'UTC';
} );

group( 'email log: an email of a form', static function () {
	$GLOBALS['options'] = array();
	$fail               = static function ( $post = array(), $fields = null ) {
		$_POST                  = $post;
		WPCF7_Submission::$data = $fields;
		GuardNgin_Maillog::failed( new WP_Error( 'wp_mail_failed', '535 Incorrect authentication data', array( 'to' => 'x@example.com' ) ) );
		$_POST                  = array();
		WPCF7_Submission::$data = null;
		$log                    = GuardNgin_Maillog::all();
		return isset( end( $log )['form'] ) ? end( $log )['form'] : null;
	};
	same( 'form: an email of WordPress is none', null, $fail( array( 'log' => 'x' ) ) );
	$one = $fail( array( 'your-name' => 'Ann' ), array( 'your-name' => 'Ann' ) );
	same( 'form: Contact Form 7', true, is_string( $one ) && 6 === strlen( $one ) );
	same( 'form: Divi, and one request is one enquiry', $one, $fail( array( 'et_pb_contactform_submit_0' => 'et_contact_proccess', 'et_pb_contact_name_0' => 'Ann' ) ) );
	same( 'form: our own test is none', null, $fail( array(), array( 'your-name' => GuardNgin_Formtest::WORD ) ) );
	same( 'form: nothing of the visitor is kept', 0, preg_match( '~Ann~', serialize( GuardNgin_Maillog::all() ) ) );
} );

/**
 * A website that answers these paths: text = 200, number = that code. Everything else is 404.
 *
 * @param array $web Path => answer.
 */
function small_web( $web ) {
	$GLOBALS['asked']  = array();
	$GLOBALS['sizes']  = array();
	$GLOBALS['server'] = static function ( $url, $args = array() ) use ( $web ) {
		$path = substr( $url, strlen( home_url() ) );
		$is   = 0 === strpos( $url, home_url() ) && isset( $web[ $path ] ) ? $web[ $path ] : 404;
		usleep( 3000 );
		$body = is_string( $is ) ? $is : '';
		if ( ! empty( $args['limit_response_size'] ) ) {
			// As WordPress: the rest is not loaded, and nobody says so. 0 = no limit.
			$body = substr( $body, 0, $args['limit_response_size'] );
		}
		$GLOBALS['sizes'][ $path ] = strlen( $body );
		return is_array( $is ) ? array( 'code' => $is[0], 'headers' => array( 'location' => $is[1] ), 'body' => '' ) : array( 'code' => is_int( $is ) ? $is : 200, 'headers' => array(), 'body' => $body );
	};
}

/** A sitemap with these paths or addresses. @return string */
function sitemap( $list, $kind = 'urlset' ) {
	$out = '<?xml version="1.0" encoding="UTF-8"?><' . $kind . ' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
	foreach ( $list as $one ) {
		$out .= '<url><loc>' . ( '/' === $one[0] ? home_url( $one ) : $one ) . '</loc><image:image><image:loc>https://cdn.example.net/a.jpg</image:loc></image:image></url>';
	}
	return $out . "</$kind>";
}

group( 'hacked: a very large robots.txt or sitemap', static function () {
	$h                  = home_url();
	$GLOBALS['wpdb']    = new Watch_Db();
	$GLOBALS['options'] = array();
	GuardNgin_Runner::load( 'hacked' );
	$look   = static function ( $web ) {
		small_web( $web );
		return GuardNgin_Check_Hacked::sitemap( new GuardNgin_Job() )[0];
	};
	$robots = "User-agent: *\nSitemap: $h/map.xml\n";
	$i      = $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array_fill( 0, 50000, '/a-page/' ) ) ) );
	same( 'large sitemap: the first 5 MB, and it says so', array( GuardNgin_Tools::SITEMAP, 'ok', 1 ), array( $GLOBALS['sizes']['/map.xml'], $i['status'], preg_match( '~^More than (\d+) addresses looked at\. GuardNgin read only the first 5 MB of a very large file\.$~', $i['detail'], $m ) ) );
	same( 'large sitemap: so many', true, (int) $m[1] > 30000 );
	// The end is in the middle of an address: that is not another website.
	foreach ( array( 4, 9, 12, 20, strlen( "$h/abc/</loc>" ) - 1, strlen( "$h/abc/</loc>" ) ) as $n ) {
		$text = '<urlset><url><loc>' . "$h/a/</loc></url>";
		$text = $text . str_repeat( ' ', GuardNgin_Tools::SITEMAP - strlen( $text ) - $n - strlen( '<url><loc>' ) ) . "<url><loc>$h/abc/</loc></url></urlset>" . str_repeat( ' ', 99 );
		same( "large sitemap: $n letters of the last address", 'ok', $look( array( '/robots.txt' => $robots, '/map.xml' => $text ) )['status'] );
	}
	foreach ( array( 9, 12, 20, 22 ) as $n ) {
		$text = $robots . str_repeat( '#', GuardNgin_Tools::ROBOTS - strlen( $robots ) - strlen( "\nSitemap: " ) - $n ) . "\nSitemap: $h/other.xml\n";
		$i    = $look( array( '/robots.txt' => $text, '/map.xml' => sitemap( array( '/a/' ) ) ) );
		same( "large robots.txt: $n letters of the last address", array( GuardNgin_Tools::ROBOTS, 'ok', '1 address looked at.' ), array( $GLOBALS['sizes']['/robots.txt'], $i['status'], $i['detail'] ) );
	}
	// What is in the part that was read still counts.
	$i = $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array_merge( array( 'https://evil.example.net/x/' ), array_fill( 0, 50000, '/a-page/' ) ) ) ) );
	same( 'large sitemap: another website in it', array( 'ask', 1 ), array( $i['status'], preg_match( '~addresses of evil\.example\.net~', $i['detail'] ) ) );
} );

group( 'robots.txt: only robots.txt', static function () {
	$GLOBALS['options'] = array( 'blog_public' => '1' );
	$look               = static function ( $web ) {
		small_web( $web );
		return in_words( GuardNgin_Check_Content::robots() );
	};
	$open = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
	$shut = "User-agent: *\nDisallow: /\n";
	same( 'robots: there, and it lets search engines in', 'ok', strtok( $look( array( '/robots.txt' => $open ) )['content-robots'], ' ' ) );
	same( 'robots: no word about the sitemap', array( 1, 0 ), array( count( $look( array( '/robots.txt' => $open ) ) ), preg_match( '~sitemap~i', implode( $look( array( '/robots.txt' => $open . 'Sitemap: https://other.example.net/x.xml' ) ) ) ) ) );
	same( 'robots: none is no problem', 'info', strtok( $look( array() )['content-robots'], ' ' ) );
	same( 'robots: it keeps everybody away', 'ask', strtok( $look( array( '/robots.txt' => $shut ) )['content-robots'], ' ' ) );
	$GLOBALS['options']['blog_public'] = '0';
	$say                               = $look( array( '/robots.txt' => $shut ) )['content-robots'];
	same( 'robots: on purpose, calm words', array( 'info', 1 ), array( strtok( $say, ' ' ), preg_match( '~on purpose~', $say ) ) );
	unset( $GLOBALS['server'] );
} );

group( 'sitemap: a point of its own', static function () {
	$GLOBALS['options'] = array( 'blog_public' => '1' );
	$h                  = home_url();
	same( 'sitemap: a step of its own, after robots.txt', 1, array_search( 'sitemap', GuardNgin_Check_Content::steps(), true ) - array_search( 'robots', GuardNgin_Check_Content::steps(), true ) );
	$look = static function ( $web, $time = null ) {
		small_web( $web );
		$out = in_pieces( array( 'GuardNgin_Check_Content', 'sitemap' ), $time );
		same( 'sitemap: one point, never more than 10 requests, never another website', array( array( 'content-sitemap' ), true, array() ), array( array_keys( $out ), count( $GLOBALS['asked'] ) <= 10, array_values( array_filter( $GLOBALS['asked'], static function ( $url ) {
			return ! GuardNgin_Tools::same_site( $url );
		} ) ) ) );
		return $out['content-sitemap'];
	};
	$robots = "User-agent: *\nSitemap: $h/map.xml\n";
	$pages  = array( '/a/' => 'x', '/b/' => 'x', '/c/' => 'x' );

	$say = $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array_keys( $pages ) ) ) + $pages );
	same( 'sitemap: works, with its address, the number and what was opened', array( 'ok', 1 ), array( strtok( $say, ' ' ), preg_match( "~$h/map\.xml\b.*\b3 addresses\. Looked at 3 of them: they open\.~", $say ) ) );
	$say = $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array( '/a/', '/gone/', '/c/' ) ), '/gone/' => 410 ) + $pages );
	same( 'sitemap: a page that is gone', array( 'ask', 1 ), array( strtok( $say, ' ' ), preg_match( "~do not open: 1 \| $h/gone/ \(410\)~", $say ) ) );
	$say = $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array( '/a/', '/shut/', '/busy/' ) ), '/shut/' => 403, '/busy/' => 429 ) + $pages );
	same( 'sitemap: a page that refuses robots is no broken page, but it was not opened either', array( 'ok', 1 ), array( strtok( $say, ' ' ), preg_match( '~3 addresses\. Looked at 1 of them~', $say ) ) );
	$say = $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array( '/a/', '/moved/' ) ), '/moved/' => array( 301, "$h/b/" ) ) + $pages );
	same( 'sitemap: a page that moved on this website opens', 'ok', strtok( $say, ' ' ) );

	// The parts of a large website.
	$parts = array();
	$web   = array( '/robots.txt' => $robots ) + $pages;
	foreach ( range( 1, 8 ) as $n ) {
		$parts[]            = "/part$n.xml";
		$web[ "/part$n.xml" ] = sitemap( array( '/a/', '/b/', '/c/' ) );
	}
	$web['/map.xml'] = sitemap( $parts, 'sitemapindex' );
	$say             = $look( $web );
	same( 'sitemap: many parts, it says how many it read', array( 'ok', 1 ), array( strtok( $say, ' ' ), preg_match( '~\b9 addresses in 3 of its 8 parts\. Looked at 3 of them~', $say ) ) );
	$web['/map.xml'] = sitemap( array( '/part1.xml', '/part2.xml' ), 'sitemapindex' );
	same( 'sitemap: all parts', 1, preg_match( '~\b6 addresses in 2 parts~', $look( $web ) ) );
	$web['/part2.xml'] = 500;
	$say               = $look( $web );
	same( 'sitemap: a part that does not open', array( 'ask', 1 ), array( strtok( $say, ' ' ), preg_match( "~$h/part2\.xml \(500\)~", $say ) ) );
	// One request each: it goes on where it was, and the end is the same.
	$say = $look( $web, 0.002 );
	same( 'sitemap: in pieces', array( true, 'ask', count( $GLOBALS['asked'] ) ), array( $GLOBALS['pieces'] >= 5, strtok( $say, ' ' ), count( array_unique( $GLOBALS['asked'] ) ) ) );

	// The most that can come together: three names to try, three parts, five pages. The last two stay for another day.
	$web                 = array_diff_key( $web, array( '/map.xml' => 1 ) );
	$web['/robots.txt']  = "User-agent: *\n";
	$web['/part2.xml']   = $web['/part1.xml'];
	$web['/sitemap.xml'] = sitemap( $parts, 'sitemapindex' );
	foreach ( range( 1, 8 ) as $n ) {
		$web[ "/part$n.xml" ] = sitemap( array( "/a$n/", "/b$n/" ) );
		$web                 += array( "/a$n/" => 'x', "/b$n/" => 'x' );
	}
	$say = $look( $web );
	same( 'sitemap: 10 requests, and it says how many pages it opened', array( 10, 'ok', 1 ), array( count( $GLOBALS['asked'] ), strtok( $say, ' ' ), preg_match( '~\b6 addresses in 3 of its 8 parts\. Looked at 3 of them~', $say ) ) );

	// A very large file, and a very large page.
	$many = array();
	for ( $n = 0; $n < 50000; $n++ ) {
		$many[] = "/a/?$n";
	}
	$big   = sitemap( $many );
	$web   = array( '/robots.txt' => $robots, '/map.xml' => $big );
	$limit = GuardNgin_Tools::SITEMAP;
	foreach ( $many as $path ) {
		$web[ $path ] = 'x';
	}
	$say = $look( $web );
	same( 'sitemap: the test file is larger than the limit', true, strlen( $big ) > $limit );
	same( 'sitemap: only the first part is loaded', $limit, $GLOBALS['sizes']['/map.xml'] );
	same( 'sitemap: cut, and it says so', array( 'ok', 1, 1 ), array( strtok( $say, ' ' ), preg_match( '~more than (\d+) addresses\b~', $say, $m ), preg_match( '~first 5 MB~', $say ) ) );
	same( 'sitemap: it counts what it has read', substr_count( substr( $big, 0, $limit ), '</loc>' ), (int) $m[1] );
	// The file ends in the middle of an address: that half one is no page of the website.
	foreach ( array( 'x/', '/', 'a/', 'c>', 'oc>', 'loc>', '/loc>', '</loc>' ) as $rest ) {
		$file = '<urlset><url><loc>' . "$h/a/</loc></url><url><loc>$h/abc/xx/</loc></url></urlset>";
		$end  = strpos( $file, 'xx/</loc>' ) + strlen( 'xx/</loc>' ) - strlen( $rest );
		$say  = $look( array( '/robots.txt' => $robots, '/map.xml' => '<urlset>' . str_repeat( ' ', $limit - $end ) . substr( $file, 8 ), '/abc/xx/' => 404 ) + $pages );
		same( "sitemap: cut before $rest", array( 'ok', 1 ), array( strtok( $say, ' ' ), preg_match( '~more than 1 address\b~', $say ) ) );
	}
	$say = $look( array( '/robots.txt' => $robots . str_repeat( '# x', 400000 ), '/map.xml' => sitemap( array( '/a/' ) ), '/a/' => str_repeat( 'x', 3 * MB_IN_BYTES ) ) );
	same( 'sitemap: a very large page and robots.txt are not loaded completely', array( 'ok', 2048, 512 * KB_IN_BYTES ), array( strtok( $say, ' ' ), $GLOBALS['sizes']['/a/'], $GLOBALS['sizes']['/robots.txt'] ) );

	// Without a line in robots.txt.
	$say = $look( array( '/robots.txt' => "User-agent: *\n", '/wp-sitemap.xml' => sitemap( array( '/a/' ) ) ) + $pages );
	same( 'sitemap: found, but robots.txt does not name it', array( 'ok', 1 ), array( strtok( $say, ' ' ), preg_match( '~robots\.txt does not name it~', $say ) ) );
	$say = $look( $pages );
	same( 'sitemap: none, calm words', array( 'info', 1 ), array( strtok( $say, ' ' ), preg_match( '~^info No sitemap~', $say ) ) );
	$GLOBALS['options']['blog_public'] = '0';
	same( 'sitemap: none on purpose', array( 1, 1 ), array( preg_match( '~^info No sitemap~', $look( $pages ) ), preg_match( '~on purpose~', $look( $pages ) ) ) );
	$GLOBALS['options']['blog_public'] = '1';

	// The address itself.
	$say = $look( array( '/robots.txt' => $robots ) + $pages );
	same( 'sitemap: named, but not there', array( 'ask', 1 ), array( strtok( $say, ' ' ), preg_match( "~$h/map\.xml answers 404~", $say ) ) );
	$say = $look( array( '/robots.txt' => $robots, '/map.xml' => '<html>Hello</html>' ) );
	same( 'sitemap: a page in its place', array( 'ask', 1 ), array( strtok( $say, ' ' ), preg_match( '~is not a sitemap~', $say ) ) );
	same( 'sitemap: empty', 1, preg_match( '~^info The sitemap is empty~', $look( array( '/robots.txt' => $robots, '/map.xml' => sitemap( array() ) ) ) ) );
	$say = $look( array( '/robots.txt' => 'Sitemap: ' . str_replace( 'https://', 'http://', $h ) . "/map.xml\n", '/map.xml' => sitemap( array( '/a/' ) ) ) + $pages );
	same( 'sitemap: only http instead of https is a matter of another point', array( 'ok', 0 ), array( strtok( $say, ' ' ), preg_match( '~another address~', $say ) ) );
	$other = str_replace( '//www.', '//', $h );
	$say   = $look( array( '/robots.txt' => "Sitemap: $other/map.xml\n", '/wp-sitemap.xml' => sitemap( array( '/a/' ) ) ) + $pages );
	same( 'sitemap: the old address of the website', array( 'ask', 1 ), array( strtok( $say, ' ' ), preg_match( "~another address.*$other/map\.xml~", $say ) ) );
	// Another website: the part about a hack says that. Here it is only not opened.
	$say = $look( array( '/robots.txt' => "Sitemap: https://evil.example.net/x.xml\n", '/wp-sitemap.xml' => sitemap( array( '/a/', 'https://evil.example.net/y/' ) ) ) + $pages );
	same( 'sitemap: another website is not opened', array( 'ok', 0 ), array( strtok( $say, ' ' ), preg_match( '~evil~', $say ) ) );
	same( 'sitemap: packed files are not read, and no problem', 'info', strtok( $look( array( '/robots.txt' => "Sitemap: $h/map.xml.gz\n", '/map.xml.gz' => "\x1f\x8b" ) ), ' ' ) );
	unset( $GLOBALS['server'] );
} );

// lane missing: a real database in memory, because it counts visitors and days itself.
require_once __DIR__ . '/redirect-db.php';

/**
 * The table of the Redirection plugin: url, referrer, how often, the last time. The visits are of real browsers, from five visitors, on
 * three days. Tests about who asks are in tests/test-missing.php.
 */
class Small_404 extends Redirect_Db {
	public $rows = array();
	private $has = null;
	public function get_results( $sql ) {
		if ( $this->has !== $this->rows ) {
			$this->has = $this->rows;
			missing_table( $this );
			foreach ( $this->rows as $r ) {
				missing_add( $this, $r[0], $r[2], array( 'referrer' => $r[1], 'last' => isset( $r[3] ) ? $r[3] : gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
			}
		}
		return parent::get_results( $sql );
	}
}

group( 'not found: robots that guess', static function () {
	$h    = home_url();
	$look = static function ( ...$rows ) {
		$GLOBALS['wpdb']       = new Small_404();
		// lane redirect: this is about the table of Redirection. Without that plugin GuardNgin has its own list.
		redirection_is_on(); // lane redirect
		$GLOBALS['wpdb']->rows = $rows;
		$is = in_words( GuardNgin_Check_Content::not_found() );
		same( 'not found: one of the two points says it', 1, count( $is ) );
		return current( $is );
	};
	$fine = 'ok No address is asked for often and not found | Last 30 days, without robots.';
	// lane missing: sitemaps under any name, and addresses made of a phone link. Never, also not when a page here is named as the one before.
	foreach ( array( '/sitemap.txt', '/news-sitemap.xml', '/news_sitemap.xml', '/sitemap-index.xml', '/sitemap.html', '/blog/sitemap1.xml', '/tel:+12025550123', '/about/mailto:x@example.com', '/tel%3A2025550123' ) as $url ) {
		same( "not found: $url is a guess", $fine, $look( array( $url, '', 19 ), array( $url, 'https://www.google.com/', 11 ), array( $url, "$h/contact/", 13 ) ) );
	}
	same( 'not found: only signs, a robot also when it names a page of this website', $fine, $look( array( '/-/-/-/', "$h/contact/", 19 ), array( '/-/-/-/-/', '', 19 ), array( '/-/-/-/', 'https://www.google.com/', 19 ) ) );
	// The address names itself: no page has such a link.
	same( 'not found: the address comes from itself', $fine, $look( array( '/old-page/', "$h/old-page/", 19 ), array( '/old-page/', '', 2 ) ) );
	same( 'not found: also without the slash, with a question or www', $fine, $look( array( '/old-page/', 'http://example.com/old-page', 15 ), array( '/old-page/?x=1', "$h/old-page/?x=1", 15 ) ) );
	same( 'not found: a name with other letters', $fine, $look( array( '/%E8%81%94/', "$h/%e8%81%94/", 19 ) ) );
	same( 'not found: the rest still counts, without these', 1, preg_match( '~^ask Addresses that visitors do not find: 1 \| /old-page/ \(14\)\.~', $look( array( '/old-page/', "$h/old-page/", 19 ), array( '/old-page/', '', 14 ) ) ) );
	same( 'not found: one real link counts, and still not the visits that name themselves', 1, preg_match( '~^ask .*: 1 \| .* /old-page/, .*\(11 times~', $look( array( '/old-page/', "$h/old-page/", 19 ), array( '/old-page/', "$h/blog/", 11 ) ) ) );
	// As before.
	same( 'not found: an old address without a referrer', 1, preg_match( '~^ask .*: 2 \| /promo/ \(17\), /shop/x \(13\)\.~', $look( array( '/promo/', '', 17 ), array( '/shop/x', 'https://other.example.net/', 13 ), array( '/rare/', '', 2 ) ) ) );
	same( 'not found: robots that look for holes stay out', $fine, $look( array( '/wp-login.php', "$h/", 19 ), array( '/.env', '', 19 ) ) );
	same( 'not found: a sitemap page is a page', 1, preg_match( '~^ask ~', $look( array( '/sitemap/', '', 14 ) ) ) );
	same( 'not found: no address, no second question', 1, count( ( static function () use ( $look ) {
		$look();
		return preg_grep( '~GROUP BY u~', $GLOBALS['wpdb']->asked );
	} )() ) );
} );

group( 'not found: something is broken on a page of this website', static function () {
	$h    = home_url();
	$up   = wp_get_upload_dir();
	$all  = static function ( ...$rows ) {
		$GLOBALS['wpdb']       = new Small_404();
		$GLOBALS['wpdb']->rows = $rows;
		redirection_is_on(); // lane redirect
		return in_words( GuardNgin_Check_Content::not_found() );
	};
	$look = static function ( ...$rows ) use ( $all ) {
		$is = $all( ...$rows );
		return isset( $is['content-404-page'] ) ? $is['content-404-page'] : 'none: ' . implode( ' ', array_keys( $is ) );
	};
	// lane quiet: every page still names all of them, and nothing is there. What is over: tests/test-named.php.
	$GLOBALS['server'] = static function ( $url ) {
		$rows = array_column( $GLOBALS['wpdb']->rows, 0 );
		$gone = in_array( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), array_map( 'rawurldecode', array_map( static function ( $u ) {
			return explode( '?', $u )[0];
		}, $rows ) ), true );
		return array( 'code' => $gone ? 404 : 200, 'headers' => array(), 'body' => $gone ? '' : '"' . implode( '" "', $rows ) . '"' );
	};
	$say = $look( array( '/wp-content/uploads/2026/team photo.jpg', "$h/our-team/", 22, gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) . ' 09:30:00' ), array( '/wp-content/uploads/2026/team photo.jpg', '', 2 ) );
	same( 'broken: a picture, with the page and the date', 'ask Missing on pages of this website: 1 | An image on the page /our-team/ is missing: team photo.jpg (24 times, last on ' . gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) . '). Open the page, and put the right image or link there. A redirect does not help a missing image. GuardNgin looks at the page again every hour, and also when you open this page here. When it is right, this point goes away.', $say );
	same( 'broken: no word about an old address', array( 'content-404-page' ), array_keys( $all( array( '/a.png', "$h/our-team/", 13 ) ) ) );
	same( 'broken: both kinds', array( 'content-404', 'content-404-page' ), array_keys( $all( array( '/a.png', "$h/our-team/", 13 ), array( '/promo/', '', 17 ) ) ) );
	foreach ( array(
		'the home page'        => array( '/x/a.webp', "$h/", '~An image on the home page is missing: a\.webp~' ),
		'the page with most'   => array( '/x/a.webp', "$h/b/", '~on the page /a/ is missing~', array( '/x/a.webp', "$h/a/", 19 ), array( '/x/a.webp', "$h/c/", 14 ) ),
		'old letters'          => array( '/caf%E9.jpg', "$h/men%FC/", '~on the page /men%FC/ is missing: caf%E9\.jpg \(~u' ),
		'a style sheet'        => array( '/x/a.svg', "$h/wp-content/themes/club/style.css", '~The styles of the website \(style\.css\) ask for an image that is missing: a\.svg~' ),
		'another file'         => array( '/x/price list.pdf', "$h/prices/", '~A file on the page /prices/ is missing: price list\.pdf~' ),
		'a link'               => array( '/old-page/', "$h/blog/", '~Visitors came from the page /blog/ to /old-page/, and nothing is there \(13 times~' ),
		'an email address'     => array( '/gone/', "$h/u/anna%40example.com/", '~from the page /u/\(address\)/ to /gone/~' ),
		'a question in it'     => array( '/gone/?token=abc', "$h/blog/?key=secret", '~from the page /blog/ to /gone/,~' ),
		'the same page, www'   => array( '/a.jpg', 'http://example.com/b/', '~on the page /b/~' ),
		'letters of the world' => array( '/%E8%81%94.jpg', "$h/%E8%81%94/", '~on the page /联/ is missing: 联\.jpg~u' ),
	) as $what => $r ) {
		same( "broken: $what", 1, preg_match( $r[2], $look( array( $r[0], $r[1], 13 ), ...array_slice( $r, 3 ) ) ) );
	}
	same( 'broken: nothing secret', 0, preg_match( '~secret|abc|anna~', $look( array( '/gone/?token=abc', "$h/blog/?key=secret", 13 ), array( '/gone2/', "$h/u/anna%40example.com/", 13 ) ) ) );
	// An old address that search engines and old links still have: one visit from a page here changes nothing.
	same( 'broken: mostly from outside', array( 'content-404' ), array_keys( $all( array( '/old-page/', "$h/blog/", 1 ), array( '/old-page/', 'https://www.google.com/', 30 ) ) ) );
	same( 'broken: enough from a page here too', array( 'content-404-page' ), array_keys( $all( array( '/old-page/', "$h/blog/", 13 ), array( '/old-page/', 'https://www.google.com/', 30 ) ) ) );
	// Somebody works in the dashboard: no visitor has seen that.
	same( 'broken: in the dashboard', 'ok', strtok( $all( array( '/x/a.webp', "$h/wp-admin/upload.php", 40 ), array( '/x/a.webp', '', 2 ) )['content-404'], ' ' ) );
	// The file is there again.
	is_dir( $up['basedir'] . '/2026' ) || mkdir( $up['basedir'] . '/2026', 0777, true );
	file_put_contents( $up['basedir'] . '/2026/new name.jpg', 'x' );
	same( 'broken: uploaded again', 'none: content-404', $look( array( '/wp-content/uploads/2026/new%20name.jpg', "$h/our-team/", 22 ) ) );
	same( 'broken: uploaded again, without a page before', 'ok', strtok( $all( array( '/wp-content/uploads/2026/new%20name.jpg', '', 22 ) )['content-404'], ' ' ) );
	unlink( $up['basedir'] . '/2026/new name.jpg' );
	same( 'broken: many', 1, preg_match( '~^ask Missing on pages of this website: 9 \| (?:An image on the page /our-team/ is missing: \d\.png \(15 times, last on [\d-]+\)\. ){6}And 3 more\. Open~', $look( ...array_map( static function ( $n ) use ( $h ) {
		return array( "/x/$n.png", "$h/our-team/", 15 );
	}, range( 1, 9 ) ) ) ) );
	$GLOBALS['server'] = null;
} );

/** The media library: names of the originals. */
class Small_Media extends Fake_Db {
	public $names = array();
	public function get_results( $q = null ) {
		$out = array();
		foreach ( $this->names as $id => $name ) {
			$id > $q[1][0] && count( $out ) < 500 && $out[] = (object) array( 'meta_id' => $id, 'meta_value' => $name );
		}
		return $out;
	}
}

group( 'pictures that are no pictures', static function () {
	$up = $GLOBALS['uploads'];
	is_dir( $up ) && wipe( $up );
	mkdir( "$up/2024/05", 0777, true );
	$look = static function ( $files, $time = null ) use ( $up ) {
		$GLOBALS['wpdb'] = new Small_Media();
		foreach ( $files as $name => $text ) {
			$GLOBALS['wpdb']->names[ count( $GLOBALS['wpdb']->names ) + 1 ] = $name;
			null === $text || file_put_contents( "$up/$name", $text );
		}
		return in_pieces( array( 'GuardNgin_Check_Content', 'no_pictures' ), $time );
	};
	$page = '<!DOCTYPE html><html><title>503 Service Unavailable</title></html>';
	$jpg  = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01";
	$png  = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR";
	$webp = "RIFF\x24\x00\x00\x00WEBPVP8 ";
	$good = array(
		'a.jpg'           => $jpg,
		'b.JPEG'          => $jpg,
		'c.png'           => $png,
		'd.gif'           => 'GIF89a' . str_repeat( "\x01", 10 ),
		'e.gif'           => 'GIF87a' . str_repeat( "\x01", 10 ),
		'f.webp'          => $webp,
		'webp-as-jpg.jpg' => $webp,
		'png-as-jpg.jpg'  => $png,
		'phone.jpg'       => "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00",
		'avif.png'        => "\x00\x00\x00\x1cftypavif\x00\x00\x00\x00",
		'old.jpg'         => "BM\x36\x00\x00\x00\x00\x00\x00\x00\x36\x00\x00\x00\x28\x00",
		'photoshop.jpg'   => "8BPS\x00\x01\x00\x00\x00\x00\x00\x00\x00\x03\x00\x00",
		'scan.jpg'        => "II*\x00\x08\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00",
		'scan2.jpg'       => "MM\x00*\x00\x00\x00\x08\x00\x00\x00\x00\x00\x00\x00\x00",
	);
	$more = array(
		// Not our business: other kinds, files that are gone, files somewhere else.
		'x.svg'                         => '<svg xmlns="http://www.w3.org/2000/svg">',
		'y.avif'                        => $page,
		'z.heic'                        => $page,
		'form.pdf'                      => '%PDF-1.7',
		'gone.png'                      => null,
		'https://cdn.example.net/a.png' => null,
	);
	same( 'no picture: all are fine', array( 'content-no-picture' => 'ok The pictures in the media library are pictures' ), $look( $good + $more ) );
	$bad = array( '2024/05/logo.png' => $page, 'empty.jpg' => '', 'text.webp' => 'RIFF is a word', 'e1.gif' => 'GIF is one', 'e2.JPG' => "\n" . $jpg, '2024/05/last.jpeg' => '<?php echo 1;' );
	$say = $look( $good + $bad + $more )['content-no-picture'];
	same( 'no picture: how many, and five names without their folder', array( 'ask', 1, 0, 1 ), array( strtok( $say, ' ' ), preg_match( '~: 6 \| logo\.png, empty\.jpg, text\.webp, e1\.gif, e2\.JPG\b~', $say ), preg_match( '~2024|last\.jpeg~', $say ), preg_match( '~\b1 more\b~', $say ) ) );
	same( 'no picture: nothing is changed', array( $page, '' ), array( file_get_contents( "$up/2024/05/logo.png" ), file_get_contents( "$up/empty.jpg" ) ) );
	// A large library, in pieces.
	$many = array();
	for ( $n = 0; $n < 1200; $n++ ) {
		$many[ "2024/05/p$n.jpg" ] = 1100 === $n ? $page : $jpg;
	}
	$say = $look( $many, 0 )['content-no-picture'];
	same( 'no picture: in pieces', array( true, 1 ), array( $GLOBALS['pieces'] > 5, preg_match( '~: 1 \| p1100\.jpg\b~', $say ) ) );
	if ( 0 !== posix_getuid() ) {
		chmod( "$up/2024/05/p1.jpg", 0 );
		same( 'no picture: a file that cannot be read is not called broken', 'ok', strtok( $look( array( '2024/05/p1.jpg' => null, 'a.jpg' => $jpg ) )['content-no-picture'], ' ' ) );
		chmod( "$up/2024/05/p1.jpg", 0644 );
	}
	$GLOBALS['uploads'] = 's3://bucket/uploads';
	same( 'no picture: files on another server are not read', array(), $look( array( 'a.jpg' => null ) ) );
	$GLOBALS['uploads'] = $up;
	same( 'no picture: a library without pictures', array(), $look( array( 'form.pdf' => null ) ) );
	same( 'no picture: it is a step of the check', true, in_array( 'no_pictures', GuardNgin_Check_Content::steps(), true ) );
	wipe( $up );
	$GLOBALS['wpdb'] = new Fake_Db();
} );

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
}

group( 'plugins that cannot be compared', static function () {
	wipe( WP_PLUGIN_DIR );
	mkdir( WP_PLUGIN_DIR, 0777, true );
	$look = static function ( ...$files ) {
		$GLOBALS['plugins'] = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ) );
		foreach ( $files as $file => $name ) {
			$GLOBALS['plugins'][ $name[0] ] = array( 'Name' => $name[1], 'Version' => '1.2' );
		}
		small_web( array() );
		$out = in_pieces( array( 'GuardNgin_Check_Files', 'plugins' ) );
		unset( $GLOBALS['server'] );
		return $out['files-plugins-unknown'];
	};
	$rocket = array( 'wp-rocket/wp-rocket.php', 'WP Rocket' );
	$schema = array( 'wp-schema-pro/wp-schema-pro.php', 'Schema Pro' );
	$vault  = array( 'form-vault/form-vault.php', 'Form Vault' );
	$old    = array( 'divi-form-vault/divi-form-vault.php', 'Divi Form Vault' );
	$say    = $look( $rocket, $schema, $vault, $old );
	same( 'compared: only known ones, an ok line with the number and without names', array( 0, 1, 0 ), array( strpos( $say, 'ok ' ), preg_match( '~\b5 plugins\b~', $say ), preg_match( '~Rocket|Schema|Vault~', $say ) ) );
	same( 'compared: nobody is asked for a list that does not exist', array(), array_values( preg_grep( '~plugin-checksums~', $GLOBALS['asked'] ) ) );
	$say = $look( $rocket, array( 'paid/paid.php', 'Paid Thing' ) );
	same( 'compared: another one is named, the known ones are a number', array( 0, 1 ), array( strpos( $say, 'info Plugins that cannot be compared: 1 | Paid Thing. ' ), preg_match( '~\b2 plugins that GuardNgin knows\b~', $say ) ) );
	$say = $look( array( 'evil/evil.php', 'WP Rocket' ), array( 'wp-rocket/evil.php', 'WP Rocket' ) );
	same( 'compared: the name alone proves nothing, nor the folder alone', 0, strpos( $say, 'info Plugins that cannot be compared: 2 | WP Rocket, WP Rocket. ' ) );
	same( 'compared: only GuardNgin itself', 1, preg_match( '~^ok .*\b1 plugin\b~', $look() ) );
} );

group( 'PHP errors: only those of the website', static function () {
	$now  = time();
	$at   = static function ( $ago ) use ( $now ) {
		return '[' . gmdate( 'd-M-Y H:i:s', $now - $ago ) . ' UTC] PHP ';
	};
	$read = static function ( ...$lines ) use ( $now ) {
		$r = GuardNgin_Check_Errors::read( implode( "\n", $lines ) . "\n", $now );
		return array( $r['week'], $r['other'], $r['last'] ? $now - $r['last'] : null );
	};
	$in   = ABSPATH . 'wp-content/plugins/club/a.php';
	$cli  = 'phar:///usr/local/bin/wp-cli.phar/vendor/wp-cli/eval-command/src/Eval_Command.php';
	$trace = static function ( $file ) {
		return 'Fatal error:  Uncaught Error: Call to undefined function foo() in ' . ABSPATH . "$file:12\nStack trace:\n#0 " . ABSPATH . "wp-settings.php(545): include_once()\n#1 " . ABSPATH . "index.php(17): require('/home/user/publ...')\n#2 {main}\n  thrown in " . ABSPATH . "$file on line 12";
	};
	$page = $at( 7000 ) . "Fatal error:  Uncaught Error: Call to undefined function x() in $in:12\nStack trace:\n#0 " . ABSPATH . "wp-settings.php(560): include_once()\n#1 {main}\n  thrown in $in on line 12";
	same( 'errors: a page', array( 1, 0, 7000 ), $read( $page ) );
	// WP-CLI as plain files, as the WP Toolkit of cPanel has it. The lines are from the real program, only the folder is another.
	$kit    = '/usr/local/cpanel/3rdparty/wp-toolkit/plib/vendor/wp-cli/vendor/wp-cli';
	$runner = "#3 $kit/wp-cli/php/WP_CLI/Dispatcher/CommandFactory.php(123): call_user_func(Array, Array, Array)\n#7 $kit/wp-cli/php/WP_CLI/Runner.php(493): WP_CLI\\Runner->run_command(Array, Array)\n#12 $kit/wp-cli/php/wp-cli.php(35): WP_CLI\\bootstrap()\n#13 $kit/wp-cli/php/boot-fs.php(17): require_once('/usr/local/cpan...')\n";
	$typed  = "Fatal error:  Uncaught Error: Object of class stdClass could not be converted to string in $kit/eval-command/src/Eval_Command.php(44) : eval()'d code:3\nStack trace:\n#0 $kit/eval-command/src/Eval_Command.php(44): eval()\n#2 [internal function]: Eval_Command->__invoke(Array, Array)\n";
	$inner  = "Fatal error:  Uncaught Error: Class \"Club_Tools\" not found in $in:89\nStack trace:\n#0 [internal function]: Club->look(Object(Club_Job))\n#1 $kit/eval-command/src/Eval_Command.php(44) : eval()'d code(1): call_user_func(Array)\n#2 $kit/eval-command/src/Eval_Command.php(44): eval()\n";
	$event  = static function ( $first, $dir ) use ( $runner ) {
		return "Fatal error:  Uncaught Error: Call to undefined function x() in $first:12\nStack trace:\n#0 " . ABSPATH . "wp-includes/class-wp-hook.php(324): club_send()\n#1 " . ABSPATH . "wp-includes/plugin.php(565): WP_Hook->do_action(Array)\n#2 $dir/cron-command/src/Cron_Event_Command.php(357): do_action_ref_array('club_send', Array)\n#3 $dir/cron-command/src/Cron_Event_Command.php(269): Cron_Event_Command::run_event(Object(stdClass))\n$runner#14 {main}\n  thrown in $first on line 12";
	};
	foreach ( array(
		'cPanel, typed code'             => "$typed$runner#14 {main}\n  thrown in $kit/eval-command/src/Eval_Command.php(44) : eval()'d code on line 3",
		'cPanel, started by a file'      => "$typed$runner#14 /usr/local/cpanel/3rdparty/wp-toolkit/bin/run.php(8): include('/usr/local/cpan...')\n#15 {main}\n  thrown in $kit/eval-command/src/Eval_Command.php(44) : eval()'d code on line 3",
		// Older PHP writes only the first 1024 letters.
		'cPanel, cut off'                => $typed . substr( $runner, 0, 150 ),
		'cPanel, in a plugin'            => "$inner$runner#14 {main}\n  thrown in $in on line 89",
		'cPanel, in a plugin, by a file' => "$inner$runner#14 /usr/local/cpanel/3rdparty/wp-toolkit/bin/run.php(8): include('/usr/local/cpan...')\n#15 {main}\n  thrown in $in on line 89",
		'cPanel, in a plugin, cut off'   => $inner . substr( $runner, 0, 150 ),
		'cPanel, cut off very early'     => $inner,
		'the list of timed jobs'         => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 $kit/cron-command/src/Cron_Event_Command.php(100): club_list()\n$runner",
		'a command inside wp-content'    => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 " . ABSPATH . "wp-content/tools/vendor/wp-cli/wp-cli/php/boot-fs.php(17): include()\n#1 {main}\n  thrown in $in on line 12",
		'cPanel, one line'               => "Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes) in $kit/wp-cli/php/utils.php on line 900",
		'a project with its own program' => "$inner#3 " . dirname( ABSPATH ) . "/vendor/wp-cli/wp-cli/php/WP_CLI/Runner.php(493): x()\n",
		'the plugin stops at the start'  => 'Fatal error:  Uncaught Error: x in ' . "$in:12\nStack trace:\n#0 " . ABSPATH . "wp-settings.php(560): include_once()\n#1 $kit/cron-command/src/x.php(3): x()\n$runner",
		'code typed in a command'        => "Fatal error:  Uncaught Error: Call to undefined function x() in $cli(39) : eval()'d code:1\nStack trace:\n#0 $cli(39): eval()\n#1 {main}\n  thrown in $cli(39) : eval()'d code on line 1",
		'parse error in such a command'  => "Parse error:  syntax error, unexpected end of file in $cli(39) : eval()'d code on line 1",
		'a plugin stops during a command' => "Fatal error:  Uncaught Error: Call to undefined function x() in $in:12\nStack trace:\n#0 " . ABSPATH . "wp-settings.php(560): include_once()\n#1 phar:///usr/local/bin/wp-cli.phar/vendor/wp-cli/wp-cli/php/WP_CLI/Runner.php(1): require()\n#2 {main}\n  thrown in $in on line 12",
		'an installed command'           => 'Fatal error:  Uncaught Error: x in /usr/share/php/wp-cli/php/commands/eval.php:3',
		'php with code on the line'      => "Fatal error:  Uncaught Error: Call to undefined function x() in Command line code:1\nStack trace:\n#0 {main}\n  thrown in Command line code on line 1",
		'a packed program'               => 'Fatal error:  Uncaught Error: x in phar:///usr/local/bin/tool.phar/wp-content/a.php:3',
		// As the program really writes it, in a file with another name.
		'a command with another name'    => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 phar:///opt/tools/bin/wp/vendor/wp-cli/wp-cli/php/WP_CLI/Runner.php(2243): WP_CLI\\Runner->do_early_invoke()\n#1 phar:///opt/tools/bin/wp/php/boot-phar.php(30): include('phar:///opt/too...')\n#2 /opt/tools/bin/wp(4): include('phar:///opt/too...')\n#3 {main}\n  thrown in $in on line 12",
		'a command by its short name'    => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 phar://wp-cli.phar/php/boot-phar.php(20): include()\n#1 {main}\n  thrown in $in on line 12",
		'a command that is not packed'   => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 /home/user/tools/vendor/wp-cli/wp-cli/php/WP_CLI/Runner.php(9): require()\n#1 /home/user/tools/vendor/wp-cli/wp-cli/php/boot-fs.php(17): include()\n#2 {main}\n  thrown in $in on line 12",
		'a command in the public folder' => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 phar://" . ABSPATH . "wp-cli.phar/php/boot-phar.php(20): include()\n#1 " . ABSPATH . "wp-cli.phar(4): include()\n#2 {main}\n  thrown in $in on line 12",
		'php with code, in a plugin'     => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 Command line code(1): include('/home/user/publ...')\n#1 {main}\n  thrown in $in on line 12",
		'php with code from a pipe'      => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 Standard input code(1): include('/home/user/publ...')\n#1 {main}\n  thrown in $in on line 12",
		'one line from a pipe'           => 'Parse error:  syntax error, unexpected end of file in Standard input code on line 1',
		'a script somewhere else'        => 'Fatal error:  Uncaught Error: x in /home/user/check.php:3',
		'memory of a script'             => 'Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes) in /opt/scripts/count.php on line 9',
		'a message with more lines'      => "Fatal error:  Uncaught Exception: first\nsecond in /home/user/check.php:3\nStack trace:\n#0 {main}\n  thrown in /home/user/check.php on line 3",
	) as $name => $text ) {
		same( "errors: not a page, $name", array( 1, 1, 7000 ), $read( $page, $at( 60 ) . $text ) );
	}
	foreach ( array(
		// A timed job of the website. Some hosting companies start these with WP-CLI, and nobody typed anything.
		'a timed job through WP-CLI'       => $event( $in, $kit ),
		'the same, packed'                 => $event( $in, 'phar:///usr/local/bin/wp/vendor/wp-cli' ),
		'the same, cut off'                => substr( $event( $in, $kit ), 0, 600 ),
		'the queue of WooCommerce'         => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 " . ABSPATH . "wp-content/plugins/woocommerce/packages/action-scheduler/classes/WP_CLI/ActionScheduler_WPCLI_QueueRunner.php(105): ActionScheduler_Abstract_QueueRunner->process_action(12, 'WP CLI')\n$runner#14 {main}\n  thrown in $in on line 12",
		'a plugin with parts of WP-CLI'    => "Fatal error:  Uncaught Error: x in $in:12\nStack trace:\n#0 " . ABSPATH . "wp-content/plugins/tool/vendor/wp-cli/wp-cli/php/utils.php(20): x()\n#1 " . ABSPATH . "index.php(17): require()\n#2 {main}\n  thrown in $in on line 12",
		'the same under another path'      => "Fatal error:  Uncaught Error: x in /home2/user/www/wp-content/plugins/club/a.php:12\nStack trace:\n#0 /home2/user/www/wp-content/plugins/tool/vendor/wp-cli/search-replace-command/src/x.php(20): x()\n#1 {main}\n  thrown in /home2/user/www/wp-content/plugins/club/a.php on line 12",
		'a text that names the program'    => "Fatal error:  Uncaught Exception: see $kit/wp-cli/php/WP_CLI/Runner.php(3): in $in:12\nStack trace:\n#0 " . ABSPATH . "index.php(17): x('$kit/wp-cli/php...')\n#1 {main}\n  thrown in $in on line 12",
		'a server path with another start' => 'Fatal error:  Uncaught Error: x in /home2/user/www/wp-content/plugins/club/a.php:12',
		'WordPress itself'                 => 'Fatal error:  Uncaught Error: x in /home2/user/www/wp-includes/class-wpdb.php:12',
		'a packed library of a plugin'     => 'Fatal error:  Uncaught Error: x in phar://' . ABSPATH . 'wp-content/plugins/club/lib.phar/a.php:3',
		'no place at all'                  => 'Fatal error:  Maximum execution time of 30 seconds exceeded',
		'code of a plugin for snippets'    => "Parse error:  syntax error, unexpected end of file in $in(39) : eval()'d code on line 1",
		'words that look like it'          => "Fatal error:  Uncaught Error: no eval()'d code here in $in:12",
		// Only the place counts, never a word in a name or in the text.
		'plugin wp-client-reports'         => $trace( 'wp-content/plugins/wp-client-reports/wp-client-reports.php' ),
		'plugin wp-clicky, one line'       => 'Fatal error:  Cannot redeclare bar() in ' . ABSPATH . 'wp-content/plugins/wp-clicky/inc.php on line 9',
		'a file class-wp-cli.php'          => 'Parse error:  syntax error, unexpected token "}" in ' . ABSPATH . 'wp-content/plugins/club/includes/class-wp-cli.php on line 40',
		'a part of WP-CLI in a plugin'     => 'Fatal error:  Uncaught Exception: wp-config.php is not writable. in ' . ABSPATH . "wp-content/plugins/tool/vendor/wp-cli/wp-config-transformer/src/WPConfigTransformer.php:60\nStack trace:\n#0 " . ABSPATH . "wp-content/plugins/tool/tool.php(20): WPConfigTransformer->__construct()\n#1 " . ABSPATH . "index.php(17): require()\n#2 {main}\n  thrown in " . ABSPATH . 'wp-content/plugins/tool/vendor/wp-cli/wp-config-transformer/src/WPConfigTransformer.php on line 60',
		'a text that names it'             => "Fatal error:  Uncaught Exception: Please run this with wp-cli, not in Command line code in $in:12\nStack trace:\n#0 {main}\n  thrown in $in on line 12",
		'a text that names a packed file'  => "Fatal error:  Uncaught Exception: cannot open phar:///usr/local/bin/wp-cli.phar/x.php in $in:12\nStack trace:\n#0 " . ABSPATH . "index.php(17): fopen('phar:///usr/loc...')\n#1 {main}\n  thrown in $in on line 12",
		'a library of the server'          => "Fatal error:  Uncaught Error: x in /usr/share/php/Mail.php:12\nStack trace:\n#0 $in(3): Mail->send()\n#1 {main}\n  thrown in /usr/share/php/Mail.php on line 12",
		'a packed WP-CLI in a plugin'      => "Fatal error:  Uncaught Error: x in phar://" . ABSPATH . "wp-content/plugins/tool/wp-cli.phar/php/utils.php:12\nStack trace:\n#0 " . ABSPATH . "wp-content/plugins/tool/tool.php(20): WP_CLI\\Utils\\x()\n#1 " . ABSPATH . "index.php(17): require()\n#2 {main}\n  thrown in phar://" . ABSPATH . 'wp-content/plugins/tool/wp-cli.phar/php/utils.php on line 12',
		'a packed library of the server'   => "Fatal error:  Uncaught Error: x in phar:///usr/share/php/aws.phar/a.php:12\nStack trace:\n#0 $in(3): Aws->send()\n#1 {main}\n  thrown in phar:///usr/share/php/aws.phar/a.php on line 12",
		'another path, WordPress itself'   => 'Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes) in /alias/site/wp-load.php on line 3',
		'another path, the first file'     => 'Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes) in /alias/site/wp-blog-header.php on line 3',
	) as $name => $text ) {
		same( "errors: the website, $name", array( 1, 0, 60 ), $read( $at( 60 ) . $text ) );
	}
	// Folders that are only linked here: PHP names the real place.
	wipe( WP_PLUGIN_DIR );
	mkdir( WP_PLUGIN_DIR, 0777, true );
	$up  = dirname( untrailingslashit( ABSPATH ) );
	$far = $up . '/guardngin-wp-cli-far-' . getmypid(); // The name of a website can have these letters too.
	is_dir( $far ) || mkdir( $far );
	file_put_contents( "$far/a.php", '<?php' );
	symlink( $far, WP_PLUGIN_DIR . '/linked' );
	same( 'errors: a linked plugin is a part of the website', array( 1, 0, 60 ), $read( $at( 60 ) . "Fatal error:  Uncaught Error: x in $far/a.php:12" ) );
	unlink( WP_PLUGIN_DIR . '/linked' );
	same( 'errors: the same file without the link is not', array( 0, 1, null ), $read( $at( 60 ) . "Fatal error:  Uncaught Error: x in $far/a.php:12" ) );
	// WordPress allows wp-config.php one folder higher, and a website can keep its libraries there.
	$higher = $at( 60 ) . "Parse error:  syntax error, unexpected identifier \"define\" in $up/wp-config.php on line 31";
	same( 'errors: wp-config.php one folder higher', array( 1, 0, 60 ), $read( $higher ) );
	// All runs of these tests on this computer have the same folder one level higher.
	$lock = fopen( "$up/guardngin-tests.lock", 'c' );
	flock( $lock, LOCK_EX );
	// A path that does not exist here can be another name of the website, so this one has to exist.
	file_put_contents( "$up/wp-config.php", '<?php' );
	same( 'errors: wp-config.php one folder higher, and it is there', array( 1, 0, 60 ), $read( $higher ) );
	file_put_contents( ABSPATH . 'wp-config.php', '<?php' );
	same( 'errors: wp-config.php of another website', array( 0, 1, null ), $read( $higher ) );
	unlink( "$up/wp-config.php" );
	fclose( $lock );
	unlink( ABSPATH . 'wp-config.php' );
	$broken = $at( 60 ) . "Parse error:  syntax error, unexpected token \"}\" in $far/vendor/lib/a.php on line 3";
	mkdir( "$far/vendor/lib", 0777, true );
	mkdir( "$far/vendor/composer" );
	file_put_contents( "$far/vendor/lib/a.php", '<?php }' );
	file_put_contents( "$far/vendor/composer/autoload_real.php", '<?php' );
	same( 'errors: a library that this website does not load', array( 0, 1, null ), $read( $broken ) );
	include "$far/vendor/composer/autoload_real.php";
	same( 'errors: a library outside that it loads, one line', array( 1, 0, 60 ), $read( $broken ) );
	wipe( "$far/vendor" );
	// The program that runs this check has libraries too, and they are no part of the website.
	mkdir( "$far/cli/vendor/composer", 0777, true );
	mkdir( "$far/cli/vendor/wp-cli/wp-cli", 0777, true );
	mkdir( "$far/cli/vendor/mustache" );
	file_put_contents( "$far/cli/vendor/mustache/a.php", '<?php' );
	file_put_contents( "$far/cli/vendor/composer/autoload_real.php", '<?php' );
	include "$far/cli/vendor/composer/autoload_real.php";
	$library = $at( 60 ) . "Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes) in $far/cli/vendor/mustache/a.php on line 3";
	same( 'errors: the libraries of WP-CLI, which runs this check', array( 0, 1, null ), $read( $library ) );
	wipe( "$far/cli" );
	// A project that has WP-CLI among its own libraries: these belong to the website.
	$own = $up . '/guardngin-vendor-' . getmypid();
	mkdir( "$own/composer", 0777, true );
	mkdir( "$own/wp-cli/wp-cli", 0777, true );
	mkdir( "$own/mustache" );
	file_put_contents( "$own/mustache/a.php", '<?php' );
	file_put_contents( "$own/composer/autoload_real.php", '<?php' );
	include "$own/composer/autoload_real.php";
	same( 'errors: a project with WP-CLI beside its libraries', array( 1, 0, 60 ), $read( str_replace( "$far/cli/vendor", $own, $library ) ) );
	wipe( "$own" );
	same( 'errors: a library one folder higher, for a plugin', array( 1, 0, 60 ), $read( $at( 60 ) . "Fatal error:  Uncaught Error: x in $far/a.php:3\nStack trace:\n#0 $in(3): a()\n#1 {main}\n  thrown in $far/a.php on line 3" ) );
	mkdir( "$far/wp-content" );
	rename( "$far/a.php", "$far/wp-content/a.php" );
	same( 'errors: another website on the same server is not', array( 0, 1, null ), $read( $at( 60 ) . "Fatal error:  Uncaught Error: x in $far/wp-content/a.php:12" ) );
	wipe( $far );

	// The point.
	$log  = ABSPATH . 'error_log';
	$look = static function ( ...$lines ) use ( $log ) {
		file_put_contents( $log, implode( "\n", $lines ) . "\n" );
		unset( $GLOBALS['options'][ GuardNgin_Over::OPTION ] ); // Another website each time.
		return in_words( GuardNgin_Check_Errors::logs() )['errors-php'];
	};
	$command = $at( 60 ) . "Fatal error:  Uncaught Error: x in $cli(39) : eval()'d code:1";
	$say     = $look( $page, $command, $command );
	same( 'errors: the point counts the website, and says when that was', array( 0, 1, 1 ), array( strpos( $say, 'ask The website stopped 1 time, last on ' ), preg_match( '~Once, ' . wp_date( 'Y-m-d H:i', $now - 7000 ) . '~', $say ), preg_match( '~not counted: 2\. They look like maintenance work on the server\.~', $say ) ) );
	same( 'errors: it never says what nobody can know', 0, preg_match( '~No visitor~', $say ) );
	$say = $look( $command );
	same( 'errors: only others, no problem', array( 0, 1 ), array( strpos( $say, 'ok No serious PHP errors in 7 days' ), preg_match( '~not counted: 1\b~', $say ) ) );

	// In the minutes of an update.
	$update = static function ( $from, $to, $data = array() ) use ( $now ) {
		$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array( array( 'time' => $now - $to, 'type' => 'update', 'id' => 'plugin club', 'status' => 'info', 'title' => 'x', 'by' => '', 'data' => $data + array( 'time' => $now - $from ) ) );
	};
	$words = '~minutes of the update of~';
	same( 'errors: no update known, no such words', 0, preg_match( $words, $look( $page ) ) );
	$update( 7030, 6990 );
	$say = $look( $page );
	same( 'errors: during an update, but nobody could look at the pages: not over', array( 0, 1, 1 ), array( strpos( $say, 'ask The website stopped 1 time, last on ' ), preg_match( $words, $say ), preg_match( '~These could not be looked at: home page, REST API, admin-ajax\.~', $say ) ) );
	same( 'errors: it came again later', 0, preg_match( $words, $look( $page, str_replace( $at( 7000 ), $at( 500 ), $page ) ) ) );
	$update( 9000, 8900 );
	same( 'errors: another time', 0, preg_match( $words, $look( $page ) ) );
	$update( 7030, 6990, array( 'how' => 'outside' ) );
	same( 'errors: an update whose time nobody knows', 0, preg_match( $words, $look( $page ) ) );
	unlink( $log );
} );

group( 'PHP logs in the folders of WordPress', static function () {
	foreach ( array( 'get_core_checksums' => 'return $GLOBALS["sums"];', 'get_locale' => 'return "en_US";', 'get_bloginfo' => 'return "7.2";' ) as $name => $code ) {
		function_exists( $name ) || eval( "function $name() { $code }" );
	}
	is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
	is_dir( ABSPATH . 'wp-includes' ) || mkdir( ABSPATH . 'wp-includes', 0777, true );
	$put = static function ( $name, $text ) {
		file_put_contents( ABSPATH . $name, $text );
	};
	is_file( ABSPATH . 'wp-admin/includes/update.php' ) || $put( 'wp-admin/includes/update.php', '<?php' );
	$put( 'wp-admin/a-very-long-name.php', '' );
	$GLOBALS['sums'] = array();
	$all             = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( rtrim( ABSPATH, '/' ), FilesystemIterator::SKIP_DOTS ) );
	foreach ( $all as $f ) {
		$name = substr( $f->getPathname(), strlen( ABSPATH ) );
		if ( $f->isFile() && ! $f->isLink() && 0 !== strpos( $name, 'wp-content/' ) ) {
			$GLOBALS['sums'][ $name ] = md5_file( $f->getPathname() );
		}
	}
	$look = static function () {
		return in_pieces( array( 'GuardNgin_Check_Files', 'core' ) );
	};
	same( 'log: all files are official', array( 'files-core' ), array_keys( $look() ) );
	$old  = "[03-Feb-2024 10:00:00 UTC] PHP Warning:  x in /a.php on line 1\n[04-Mar-2025 23:30:00 UTC] PHP Fatal error:  y in /b.php:3\nStack trace:\n#0 {main}\n";
	$fine = $look();
	// "Housekeeping" says all about these files, whatever is in them. Two cards about one file would not agree one day.
	foreach ( array( 'an old one' => $old, 'one of today' => $old . '[' . gmdate( 'd-M-Y H:i:s' ) . " UTC] PHP Warning:  z in /c.php on line 1\n", 'code' => '<?php echo 1;', 'code in the log' => "$old<?php echo 1;", 'empty' => '', 'something else' => "hello\n" ) as $what => $text ) {
		$put( 'wp-admin/error_log', $text );
		same( "log: Files says nothing about it, $what", $fine, $look() );
	}
	$put( 'wp-includes/evil.php', '<?php' );
	same( 'log: beside a real question', array( array( 'files-core-extra' ), 'ask Files that do not belong to WordPress: 1 | wp-includes/evil.php.' ), array( array_keys( $look() ), substr( $look()['files-core-extra'], 0, 68 ) ) );
	unlink( ABSPATH . 'wp-includes/evil.php' );
	unlink( ABSPATH . 'wp-admin/error_log' );
	$put( 'wp-includes/notes.txt', $old );
	same( 'log: only the text, under another name', array( 'files-core-extra' ), array_keys( $look() ) );
	unlink( ABSPATH . 'wp-includes/notes.txt' );

	// A folder full of rubbish, and behind it, in the order of the names, what somebody wants to hide.
	$say = static function () {
		$job = new GuardNgin_Job();
		return array_column( GuardNgin_Check_Files::core( $job ), null, 'id' ) + array( 'd' => $job->data );
	};
	mkdir( ABSPATH . 'wp-admin/a' );
	for ( $i = 0; $i < 2100; $i++ ) {
		$put( "wp-admin/a/$i.txt", '' );
	}
	$r = $say();
	same( 'rubbish: all are counted, some are named', array( 'Files that do not belong to WordPress: 2100', 1 ), array( $r['files-core-extra']['title'], preg_match( '~^wp-admin/a/0\.txt, (\S+, ){6}\S+ and 2092 more\. Ask~', $r['files-core-extra']['detail'] ) ) );
	same( 'rubbish: only some names are kept', array( 8, 0 ), array( count( $r['d']['other'] ), count( $r['d']['extra'] ) ) );
	mkdir( ABSPATH . 'wp-includes/z' );
	$hide = array( 'wp-includes/z/.htaccess', 'wp-includes/z/.user.ini', 'wp-includes/z/a.PHP', 'wp-includes/z/b.phtml', 'wp-includes/z/c' );
	foreach ( array_slice( $hide, 0, 4 ) as $name ) {
		$put( $name, 'x' );
	}
	symlink( ABSPATH . 'wp-admin/a', ABSPATH . $hide[4] );
	$put( 'xmas.php', '<?php' );
	$r = $say();
	same( 'rubbish: what can run, a rule and a link come first', array( 'Files that do not belong to WordPress: 2106', 'Look at these first, they can be PHP files, links or rules for the server: ' . implode( ', ', $hide ) . ', xmas.php. The others: wp-admin/a/0.txt, wp-admin/a/1.txt, wp-admin/a/10.txt and 2097 more. Ask the hosting company for a copy and look inside. Only then let them delete it.' ), array( $r['files-core-extra']['title'], $r['files-core-extra']['detail'] ) );
	unlink( ABSPATH . 'xmas.php' );
	array_map( 'unlink', array_map( static function ( $name ) {
		return ABSPATH . $name;
	}, $hide ) );
	foreach ( array(
		'extra' => array( 'x.php', 'x.php5', 'x.php56', 'x.php.jpg', 'x.PHP7.bak', 'x.phtml', 'x.phtml.txt', 'x.phar', 'x.phar.gz', 'x.pht', 'x.pht.png', 'x.phps', 'x.inc', 'x.inc.php', 'x.shtml', 'x.php.suspected', 'x.suspected', '.htaccess', '.htaccess.bak', '.htaccess.old.1', '.user.ini' ),
		'other' => array( 'x.txt', 'php', 'php.txt', 'xphp', 'x.phpx', 'x.incl', 'x.html', 'htaccess.txt' ),
	) as $list => $names ) {
		foreach ( $names as $name ) {
			$put( "wp-includes/z/$name", 'x' );
			$d = $say()['d'];
			same( "rubbish: $name is in the list $list", array( "wp-includes/z/$name", 1 ), array( 'extra' === $list ? implode( $d['extra'] ) : 'wp-includes/z/' . $name, count( $d['extra'] ) + $d['others'] - 2100 + ( 'other' === $list ? count( $d['extra'] ) : 0 ) ) );
			unlink( ABSPATH . "wp-includes/z/$name" );
		}
	}
	mkdir( ABSPATH . 'wp-includes/z/a.php.d' );
	$put( 'wp-includes/z/a.php.d/x.txt', '' );
	same( 'rubbish: only the name of the file counts, not of its folder', array(), $say()['d']['extra'] );
	unlink( ABSPATH . 'wp-includes/z/a.php.d/x.txt' );
	rmdir( ABSPATH . 'wp-includes/z/a.php.d' );
	rmdir( ABSPATH . 'wp-includes/z' );
	// More of them than names are kept.
	for ( $i = 0; $i < 2100; $i++ ) {
		rename( ABSPATH . "wp-admin/a/$i.txt", ABSPATH . "wp-admin/a/$i.php" );
	}
	$put( 'wp-admin/a/x.txt', '' );
	$r = $say();
	same( 'rubbish: thousands of PHP files', array( 'Files that do not belong to WordPress: 2101', 2000, 100, 1 ), array( $r['files-core-extra']['title'], count( $r['d']['extra'] ), $r['d']['more'], preg_match( '~ and 2092 more\. The others: wp-admin/a/x\.txt\. Ask~', $r['files-core-extra']['detail'] ) ) );
	array_map( 'unlink', glob( ABSPATH . 'wp-admin/a/*' ) );
	rmdir( ABSPATH . 'wp-admin/a' );
	// The rest of a reinstall, beside the folder of rubbish.
	$put( 'wp-admin/a-very-long-na', '' );
	symlink( ABSPATH . 'wp-admin/a-very-long-name.php', ABSPATH . 'wp-admin/a-very-long-nam' );
	$r = $say();
	same( 'rubbish: a cut-off name has a point of its own, but not a link', array( 'WordPress files with a cut-off name: 1', 'wp-admin/a-very-long-nam. ' ), array( $r['files-core-cut']['title'], substr( $r['files-core-extra']['detail'], 0, 26 ) ) );
	unlink( ABSPATH . 'wp-admin/a-very-long-na' );
	unlink( ABSPATH . 'wp-admin/a-very-long-nam' );
	same( 'rubbish: and all is as before', $fine, $look() );
	unlink( ABSPATH . 'wp-admin/a-very-long-name.php' );
} );

group( 'uploads: known PHP files are counted', static function () {
	$up = $GLOBALS['uploads'];
	is_dir( $up ) && wipe( $up );
	mkdir( $up, 0777, true );
	$look = static function ( $files, $time = null ) use ( $up ) {
		wipe( $up );
		foreach ( $files as $name => $text ) {
			is_dir( dirname( "$up/$name" ) ) || mkdir( dirname( "$up/$name" ), 0777, true );
			file_put_contents( "$up/$name", $text );
		}
		is_dir( $up ) || mkdir( $up );
		return in_pieces( array( 'GuardNgin_Check_Files', 'uploads' ), $time )['files-uploads-php'];
	};
	$data  = '<?php __halt_compiler();{"a":1}';
	$empty = '<?php // Silence is golden.';
	$aios  = array( 'aios/firewall-rules/settings.php' => $data, 'aios/sessions_x1/index.php' => $empty );
	same( 'known: none at all', 'ok No PHP files in uploads', $look( array( '2026/a.jpg' => 'x' ) ) );
	$say = $look( $aios );
	same( 'known: two of All-In-One Security', 'ok Only known PHP files in uploads: 2 (All-In-One Security)', trim( strtok( $say, '|' ) ) );
	same( 'known: their names, and why they are no danger', 1, preg_match( '~\| They do nothing when somebody opens them: empty index\.php files, or data after a stop\. .*aios/firewall-rules/settings\.php~', $say ) );
	same( 'known: in many requests', $say, $look( $aios, 0 ) );
	$say = $look( $aios + array( 'forms/index.php' => $empty ) );
	same( 'known: others too, so no single name', 'ok Only known PHP files in uploads: 3', trim( strtok( $say, '|' ) ) );
	$say = $look( $aios + array( 'forms/x.php' => '<?php echo 1;' ) );
	same( 'known: one that nobody knows is the question, and only that one', array( 'ask PHP files in uploads: 1', 0 ), array( trim( strtok( $say, '|' ) ), preg_match( '~aios~', $say ) ) );
	same( 'known: a real program in that folder is no known one', 'ask PHP files in uploads: 1', trim( strtok( $look( array( 'aios/a.php' => '<?php echo 1;' ) ), '|' ) ) );
	wipe( $up );
} );

group( 'email: another mail server', static function () {
	$O    = 'guardngin_mail_servers';
	$look = static function ( $mx, $host = 'example.com' ) {
		$job            = new GuardNgin_Job();
		$job->data      = array( 'dns' => array( "MX $host" => $mx, "TXT $host" => array(), "TXT _dmarc.$host" => array() ) );
		foreach ( array( 'google', 'selector1', 'selector2', 'default' ) as $k ) {
			$job->data['dns'][ "TXT $k._domainkey.$host" ]   = array( 'p=x' );
			$job->data['dns'][ "CNAME $k._domainkey.$host" ] = array();
		}
		$GLOBALS['home'] = "https://www.$host/";
		return in_words( GuardNgin_Check_Email::run( $job ) );
	};
	$back = static function ( $days ) use ( $O ) {
		array_walk_recursive( $GLOBALS['options'][ $O ], static function ( &$v ) use ( $days ) {
			$v = is_int( $v ) ? $v - $days * DAY_IN_SECONDS : $v;
		} );
	};
	$day                = static function ( $days ) {
		return wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	};
	$GLOBALS['options'] = array();
	same( 'mail: the first time', 'info Email of example.com: the mail server of the hosting, or another company | mx1.example.com, mx2.example.com.', $look( array( 'mx1.example.com', 'mx2.example.com' ) )['email-mx'] );
	$back( 7 );
	$say = $look( array( 'MX2.example.com', 'mx1.example.com.' ) );
	same( 'mail: the same, in another order and other letters', array( 'info Email of example.com: the mail server of the hosting, or another company | mx1.example.com, mx2.example.com. No change since ' . $day( 7 ) . '.', false ), array( $say['email-mx'], isset( $say['email-mx-changed'] ) ) );
	same( 'mail: nobody is asked what GuardNgin knows', 0, preg_match( '~\?~', $say['email-mx'] ) );
	same( 'mail: no answer is no change', array( 'email-mx' ), array_keys( $look( array() ) ) );
	same( 'mail: and it does not forget', false, isset( $look( array( 'mx1.example.com', 'mx2.example.com' ) )['email-mx-changed'] ) );
	$back( 1 );
	$say = $look( array( 'mx.evil.example.net' ) );
	same( 'mail: changed', 'ask The mail server of the domain has changed | example.com: before mx1.example.com, mx2.example.com (seen until ' . $day( 1 ) . '), now mx.evil.example.net (since ' . $day( 0 ) . '). Did somebody of you change the email provider? Then all is well. If nobody did: ask the company that manages the domain example.com at once, because another person could read your email.', $say['email-mx-changed'] );
	$back( 7 );
	same( 'mail: still a question a week later, with the same dates', 1, preg_match( '~seen until ' . $day( 8 ) . '\), now mx\.evil\.example\.net \(since ' . $day( 7 ) . '\)~', $look( array( 'mx.evil.example.net' ) )['email-mx-changed'] ) );
	$back( 24 );
	same( 'mail: after a month it is the usual one', array( false, 1 ), array( isset( $look( array( 'mx.evil.example.net' ) )['email-mx-changed'] ), preg_match( '~No change since ' . $day( 31 ) . '\.~', $look( array( 'mx.evil.example.net' ) )['email-mx'] ) ) );
	$look( array( 'mx1.example.com' ) );
	same( 'mail: back again within a day', false, isset( $look( array( 'mx.evil.example.net' ) )['email-mx-changed'] ) );
	// Another domain is another question.
	$look( array( 'mx.other.example.org' ), 'other.example.org' );
	same( 'mail: another address of the website', false, isset( $look( array( 'mx.other.example.org' ), 'other.example.org' )['email-mx-changed'] ) );
	same( 'mail: one note for each domain, and only one step back', array( array( 'other.example.org', 'example.com' ), false, true ), array( array_keys( get_option( $O ) ), isset( get_option( $O )['example.com']['before']['before'] ), isset( get_option( $O )['example.com'] ) ) );
	foreach ( array( 'a', 'b', 'c' ) as $n ) {
		$look( array( 'mx1.example.net' ), "$n.example.net" );
		$look( array( 'mx2.example.net' ), "$n.example.net" );
		$look( array( 'mx3.example.net' ), "$n.example.net" );
	}
	same( 'mail: not more than three, and they stay small', array( 3, false ), array( count( get_option( $O ) ), isset( get_option( $O )['c.example.net']['before']['before'] ) ) );
	unset( $GLOBALS['options'][ $O ], $GLOBALS['home'] );
} );

group( 'lock: the request in which GuardNgin updates itself', static function () {
	// The lock of 1.7.4 is loaded, and it has no alone(). These four files are loaded after it, and they are new.
	if ( ! class_exists( 'Small_Lock_Before', false ) ) {
		eval( 'class Small_Lock_Before {} class Small_Lock_Now { public static function alone( $do, $busy ) { return "alone " . $do(); } public static function __callStatic( $name, $args ) { return array(); } }' ); // phpcs:ignore Squiz.PHP.Eval
	}
	$all = array( 'tidy' => array( 'ask_again', 'close', 'finish_folders', 'open' ), 'cache-rule' => array( 'close', 'open' ), 'aios-copies' => array( 'close', 'finish', 'open' ), 'leftovers' => array( 'delete', 'undo' ) );
	foreach ( $all as $file => $methods ) {
		$code = file_get_contents( GUARDNGIN_DIR . "includes/class-guardngin-$file.php" );
		same( "lock: $file, every one that takes it", count( $methods ), substr_count( $code, 'return GuardNgin_Lock::alone(' ) );
		foreach ( array( 'Before', 'Now' ) as $lock ) {
			$class = 'Small_' . str_replace( '-', '_', $file ) . '_' . $lock;
			// The same code with another lock. What it does with the lock gives back only its name.
			$text = preg_replace( array( '~^<\?php~', '~\b__DIR__\b~', '~^class \w+ \{~m', '~private static function (\w+_alone)\(~', '~\bGuardNgin_Lock\b~' ), array( '', var_export( GUARDNGIN_DIR . 'includes', true ), "class $class { public static function __callStatic( \$name, \$args ) { return \$name; }", 'private static function real_$1(', "Small_Lock_$lock" ), $code );
			class_exists( $class, false ) || eval( $text ); // phpcs:ignore Squiz.PHP.Eval
			$is = array();
			foreach ( $methods as $name ) {
				try {
					$is[] = $class::$name( ...( 'delete' === $name || 'close' === $name ? array() : ( 0 === strpos( $name, 'finish' ) ? array( array(), array(), false ) : array( 'ask_again' === $name ? 'x' : array() ) ) ) );
				} catch ( Error $e ) {
					$is[] = $e->getMessage();
				}
			}
			same( "lock: $file, " . ( 'Now' === $lock ? 'with the lock' : 'without it the work is done all the same' ), array_map( static function ( $name ) use ( $lock ) {
				return ( 'Now' === $lock ? 'alone ' : '' ) . $name . '_alone';
			}, $methods ), $is );
		}
	}
} );
