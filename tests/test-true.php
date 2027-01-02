<?php
/**
 * Tests: a point says nothing that is not true. Each of these sentences stood on a page and was wrong.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'holes', 'join', 'house', 'look' ) as $gn_file ) {
	require_once $gn_file;
}

/** Items by their id: status, title, detail, unknown, who. */
function true_say( $items ) {
	$out = array();
	foreach ( array_filter( (array) $items ) as $i ) {
		$out[ $i['id'] ] = array( $i['status'], $i['title'], $i['detail'], isset( $i['unknown'] ) ? $i['unknown'] : '' );
	}
	return $out;
}

group( 'true: only what WordPress has compared is up to date', static function () {
	is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
	file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	$GLOBALS['themes'] = array( 'look' => new Fake_Theme( 'My Look', '1.0' ) ); // As "holes" leaves it.
	$say               = static function ( $names, $same, $known = true ) {
		$GLOBALS['plugins'] = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ) );
		foreach ( $names as $name ) {
			$GLOBALS['plugins'][ "$name/$name.php" ] = array( 'Name' => ucfirst( $name ), 'Version' => '1' );
		}
		$offer = (object) array( 'last_checked' => time() );
		if ( $known ) {
			$offer->response  = array();
			$offer->no_update = array_fill_keys( array_map( static function ( $name ) {
				return "$name/$name.php";
			}, $same ), (object) array() );
		}
		$GLOBALS['site_options'] = array( '_site_transient_update_plugins' => $offer );
		$all                     = true_say( GuardNgin_Check_Updates::compare() );
		return isset( $all['updates-plugins'] ) ? array_slice( $all['updates-plugins'], 0, 3 ) : null;
	};
	same( 'plugins: one of four', array( 'ok', '1 plugin is up to date', 'WordPress knows nothing about 3 others.' ), $say( array( 'free', 'paid', 'slider', 'own' ), array( 'free' ) ) );
	same( 'plugins: two of three', array( 'ok', '2 plugins are up to date', 'WordPress knows nothing about 1 other.' ), $say( array( 'free', 'more', 'paid' ), array( 'free', 'more' ) ) );
	same( 'plugins: all of them, without GuardNgin, which has its own point', array( 'ok', 'All 2 plugins are up to date', '' ), $say( array( 'free', 'more' ), array( 'free', 'more' ) ) );
	same( 'plugins: none was compared, and the point "No update information" says it', null, $say( array( 'paid' ), array() ) );
	same( 'plugins: no answer', 'It could not be checked whether plugins have a new version', $say( array( 'free' ), array(), false )[1] );
} );

group( 'true: nobody has looked into the other place of a backup', static function () {
	$GLOBALS['options']['active_plugins'] = array( 'updraftplus/updraftplus.php' );
	$dir                                  = GuardNgin_Tools::updraft_dir();
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	$parts = array( 'db', 'plugins', 'themes', 'uploads' );
	$set   = static function ( $name, $services, $here ) use ( $dir, $parts ) {
		$b = array( 'nonce' => $name, 'service' => $services );
		foreach ( $parts as $part ) {
			$b[ $part ] = 'db' === $part ? "$name-db.gz" : array( "$name-$part.zip" );
			if ( in_array( $part, $here, true ) ) {
				file_put_contents( $dir . '/' . ( 'db' === $part ? "$name-db.gz" : "$name-$part.zip" ), 'x' );
			}
		}
		return $b;
	};
	$day   = time() - DAY_IN_SECONDS;
	$say   = static function ( $list ) {
		update_option( 'updraft_backup_history', $list );
		return array_intersect_key( true_say( GuardNgin_Check_Backup::run() ), array( 'backup-complete' => 1, 'backup-number' => 1 ) );
	};
	$date  = wp_date( 'Y-m-d H:i', $day );
	$far   = $say( array( $day => $set( 'far', array( 'googledrive' ), array() ) ) );
	same( 'backup: only in Google Drive', array( 'info', "Last backup: $date, in Google Drive", 'UpdraftPlus says that all parts are in Google Drive. GuardNgin cannot look there.', 'never' ), $far['backup-complete'] );
	same( 'backup: it is not counted as one that is complete', array( 'info', 'Backups in Google Drive: 1', 'UpdraftPlus says so. GuardNgin cannot look there.', 'never' ), $far['backup-number'] );
	same( 'backup: a part is there, the others are not', 'info', $say( array( $day => $set( 'some', 'dropbox', array( 'db' ) ) ) )['backup-complete'][0] );

	$here = $say( array( $day => $set( 'here', array( 'googledrive' ), $parts ) ) );
	same( 'backup: here too, so it was seen', array( 'ok', "Last complete backup: $date", 'Complete backups: 1' ), array( $here['backup-complete'][0], $here['backup-complete'][1], $here['backup-number'][1] ) );

	$old  = time() - 15 * DAY_IN_SECONDS;
	$both = $say( array( $day => $set( 'far', array( 's3', 'dropbox' ), array() ), $old => $set( 'here', array( 'none' ), $parts ) ) );
	same( 'backup: one here, one far away', array( "Last backup: $date, in Amazon S3 and Dropbox", 'Complete backups: 1', 'Of ' . wp_date( 'j F Y', $old ) . '. 1 more in Amazon S3 and Dropbox. GuardNgin cannot look there.' ), array( $both['backup-complete'][1], $both['backup-number'][1], $both['backup-number'][2] ) );

	$late = $say( array( time() - 25 * DAY_IN_SECONDS => $set( 'far', array( 'googledrive' ), array() ) ) );
	same( 'backup: one that is too old is work, wherever it is', 'ask', $late['backup-complete'][0] );

	// What others decide with stays as it was.
	$is = GuardNgin_Backup_Known::one( $set( 'far', array( 'googledrive', 'email' ), array() ), $parts, $dir );
	same( 'backup: complete and dark mean what they meant', array( true, false, array( 'Google Drive' ) ), array( $is['complete'], $is['dark'], $is['far'] ) );
	same( 'backup: a place without a name here', array( 'another place' ), GuardNgin_Backup_Known::one( $set( 'far', array( 'newcloud' ), array() ), $parts, $dir )['far'] );
	wipe( $dir );
} );

group( 'true: a file of another website is not missing here', static function () {
	$in = static function ( $text ) {
		return GuardNgin_Check_Content::files_in( $text, '/wp-content/uploads' );
	};
	$p  = '/wp-content/uploads/a.png';
	foreach ( array( "https://partner.example.org$p", "http://partner.example.org$p", "//partner.example.org$p", "https://partner.example.org/shop$p", "https://www.example.com.evil.test$p", "https:\\/\\/partner.example.org$p", "\\/\\/partner.example.org$p" ) as $url ) {
		same( "content: not ours $url", array( array(), array(), array() ), array( $in( "<img src=\"$url\">" ), $in( "url($url)" ), $in( "<img srcset=\"$url 300w, $url 600w\">" ) ) );
	}
	foreach ( array( $p, "https://www.example.com$p", "http://www.example.com$p", "https://example.com$p", "//example.com$p", "HTTPS://WWW.Example.com$p", "https:\\/\\/www.example.com$p" ) as $url ) {
		same( "content: ours $url", array( array( 'a.png' ), array( 'a.png' ) ), array( $in( "<img src=\"$url\">" ), $in( "url($url)" ) ) );
	}
	same( 'content: JSON', array(), $in( '{"u":"https:\/\/partner.example.org\/wp-content\/uploads\/a.png"}' ) );
	same( 'content: both in one list, without a space', array( 'b.png' ), $in( "https://partner.example.org$p,https://example.com/wp-content/uploads/b.png" ) );
	same( 'content: the same name at both', array( 'a.png' ), $in( "https://partner.example.org$p https://example.com$p" ) );
	same( 'content: an address in an address', array(), $in( "https://www.example.com/?u=https://partner.example.org$p" ) );
	$GLOBALS['home'] = 'https://example.com/blog';
	same( 'content: a website in a folder', array( 'a.png' ), GuardNgin_Check_Content::files_in( 'https://example.com/blog/wp-content/uploads/a.png https://partner.example.org/blog/wp-content/uploads/b.png', '/blog/wp-content/uploads' ) );
	unset( $GLOBALS['home'] );
} );

/** Pages for the questions about forms: the LIKE of the question against their text or their Elementor data. */
class True_Db extends Fake_Db {
	public $pages = array(); // Number => text, data of Elementor.
	public $asked = array();
	public function get_var( $q ) {
		if ( ! is_array( $q ) || false === strpos( $q[0], 'COUNT(' ) ) {
			return parent::get_var( $q );
		}
		$this->asked[] = $q[0];
		$n             = 0;
		foreach ( $this->pages as $page ) {
			$text = $page[ strpos( $q[0], '_elementor_data' ) ? 1 : 0 ];
			$n   += array_filter( $q[1], static function ( $like ) use ( $text ) {
				return false !== strpos( $text, stripslashes( trim( $like, '%' ) ) );
			} ) ? 1 : 0;
		}
		return $n;
	}
}

group( 'true: forms of other plugins', static function () {
	$was                = $GLOBALS['wpdb'];
	$db                 = new True_Db();
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['options'] = array( 'active_plugins' => array() );
	GuardNgin_Divitest::all( true );
	$say = static function ( $text, $data = '' ) use ( $db ) {
		$db->pages = array( 5 => array( $text, $data ) );
		$db->asked = array();
		return array_map( static function ( $i ) {
			return $i['id'] . ' ' . $i['title'];
		}, GuardNgin_Check_Forms::others() );
	};
	foreach ( array(
		'WPForms'       => array( '[wpforms id="1"]', '<!-- wp:wpforms/form-selector {"formId":"1"} /-->' ),
		'Gravity Forms' => array( '[gravityform id="1"]', '<!-- wp:gravityforms/form {"formId":"1"} /-->' ),
		'Ninja Forms'   => array( '[ninja_form id=1]', '[ninja_forms id=1]' ),
		'Fluent Forms'  => array( '[fluentform id="1"]', '<!-- wp:fluentfom/guten-block {"formId":"1"} /-->' ),
		'Forminator'    => array( '[forminator_form id="1"]', '<!-- wp:forminator/forms {"module_id":"1"} /-->' ),
	) as $name => $texts ) {
		foreach ( $texts as $text ) {
			same( "forms: $text", array( 'forms-other-' . sanitize_key( $name ) . " $name on 1 page: not tested yet by GuardNgin" ), $say( $text ) );
		}
	}
	same( 'forms: both ways on one page is one page', array( 'forms-other-wpforms WPForms on 1 page: not tested yet by GuardNgin' ), $say( '[wpforms id="1"] <!-- wp:wpforms/form-selector {"formId":"1"} /-->' ) );
	$data = '[{"elType":"widget","widgetType":"form","settings":{}}]';
	same( 'forms: Elementor is not on, so nobody sees its form, and nobody asks', array( array( 'forms-none No contact form found' ), 0 ), array( $say( '', $data ), count( preg_grep( '~_elementor_data~', $db->asked ) ) ) );
	same( 'forms: none says which ones GuardNgin knows', 'GuardNgin knows the forms of Contact Form 7, Divi, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Forminator, Formidable and Elementor.', GuardNgin_Check_Forms::others()[0]['detail'] );
	$GLOBALS['options']['active_plugins'] = array( 'elementor-pro/elementor-pro.php' );
	same( 'forms: a form of Elementor, with one question', array( array( 'forms-other-elementor Elementor on 1 page: not tested yet by GuardNgin' ), 1 ), array( $say( '', $data ), count( preg_grep( '~_elementor_data~', $db->asked ) ) ) );
	same( 'forms: a page of Elementor without a form', array( 'forms-none No contact form found' ), $say( '', '[{"widgetType":"heading"}]' ) );
	$GLOBALS['wpdb'] = $was;
} );

group( 'true: an old log while PHP writes nothing down', static function () {
	$log = ABSPATH . 'error_log';
	$say = static function ( $sapi, $on ) use ( $log ) {
		$GLOBALS['options'] = array();
		file_put_contents( $log, '' );
		$was                           = ini_set( 'log_errors', $on );
		GuardNgin_Check_Errors::$sapi = $sapi;
		$all                           = true_say( GuardNgin_Check_Errors::logs() );
		GuardNgin_Check_Errors::$sapi = PHP_SAPI;
		ini_set( 'log_errors', $was );
		unlink( $log );
		return $all['errors-php'];
	};
	same( 'log: off, so nobody knows', array( 'info', 'It is not known whether there are PHP errors', 'PHP does not write errors down now.', 'never' ), $say( 'fpm-fcgi', '0' ) );
	same( 'log: on', 'ok', $say( 'fpm-fcgi', '1' )[0] );
	same( 'log: the command line can have other settings', 'ok', $say( 'cli', '0' )[0] );
} );

group( 'true: a file that PHP does not read says nothing', static function () {
	file_put_contents( ABSPATH . '.user.ini', "display_errors = from the file\nlog_errors = from the file\n" );
	$is = static function ( $sapi ) {
		return array_values( array_intersect_key( GuardNgin_Check_Php::values( $sapi ), array( 'display_errors' => 1, 'log_errors' => 1 ) ) );
	};
	$real = array( (string) ini_get_all()['display_errors']['global_value'], (string) ini_get_all()['log_errors']['global_value'] );
	same( 'ini: PHP reads it', array( 'from the file', 'from the file' ), $is( 'fpm-fcgi' ) );
	same( 'ini: as a module of Apache it does not', $real, $is( 'apache2handler' ) );
	same( 'ini: nobody knows it', $real, $is( 'cli' ) );
	unlink( ABSPATH . '.user.ini' );
} );

group( 'true: the key that signs the emails', static function () {
	$say = static function ( $records, $mx = 'mail.example.com' ) {
		$GLOBALS['options']   = array();
		$GLOBALS['true_dns']  = array();
		GuardNgin_Sight::$dns = static function ( $name, $type ) use ( $records, $mx ) {
			$kind                    = DNS_CNAME === $type ? 'CNAME' : ( DNS_MX === $type ? 'MX' : 'TXT' );
			$GLOBALS['true_dns'][]   = "$kind $name";
			$records["MX example.com"] = $mx;
			foreach ( $records as $key => $value ) {
				if ( $key === "$kind $name" || ( 0 === strpos( $key, "$kind *" ) && substr( $name, -strlen( substr( $key, strlen( $kind ) + 2 ) ) ) === substr( $key, strlen( $kind ) + 2 ) ) ) {
					return null === $value ? false : array( array( 'TXT' === $kind ? 'txt' : 'target' => $value ) );
				}
			}
			return array();
		};
		$job = new GuardNgin_Job();
		do {
			$all = GuardNgin_Check_Email::run( $job );
		} while ( null === $all );
		GuardNgin_Sight::$dns = 'dns_get_record';
		return array_slice( true_say( $all )['email-dkim'], 0, 2 );
	};
	$GLOBALS['home'] = 'https://example.com';
	$none            = array( 'info', 'DKIM: no key found' );
	same( 'dkim: none is information', $none, $say( array() ) );
	same( 'dkim: every name leads to a parking page', $none, $say( array( 'CNAME *._domainkey.example.com' => 'parking.example.net.' ) ) );
	same( 'dkim: the target is asked once', 1, count( preg_grep( '~^TXT parking\.example\.net$~', $GLOBALS['true_dns'] ) ) );
	same( 'dkim: a text without a key', $none, $say( array( 'CNAME default._domainkey.example.com' => 'x.example.net', 'TXT x.example.net' => 'v=DKIM1; p=' ) ) );
	same( 'dkim: the target has the key', array( 'ok', 'DKIM' ), $say( array( 'CNAME default._domainkey.example.com' => 'key.example.net', 'TXT key.example.net' => 'v=DKIM1; k=rsa; p=MIGf' ) ) );
	same( 'dkim: the target does not answer', array( 'info', 'DKIM could not be read' ), $say( array( 'CNAME default._domainkey.example.com' => 'key.example.net', 'TXT key.example.net' => null ) ) );
	foreach ( array( 'zmail', 'zoho', 'k1', 's1', 'dkim', 'mail' ) as $name ) {
		same( "dkim: $name", array( 'ok', 'DKIM' ), $say( array( "TXT $name._domainkey.example.com" => 'v=DKIM1; p=MIGf' ), 'mx.zoho.com' ) );
	}
	$say( array( 'TXT default._domainkey.example.com' => 'v=DKIM1; p=MIGf' ) );
	same( 'dkim: found, so nobody asks for more names', array(), preg_grep( '~zmail~', $GLOBALS['true_dns'] ) );
	same( 'dkim: Microsoft has fixed names', array( 'ok', 'DKIM' ), $say( array( 'CNAME selector1._domainkey.example.com' => 'selector1-x.onmicrosoft.com', 'TXT selector1-x.onmicrosoft.com' => 'v=DKIM1; p=MIGf' ), 'x.mail.protection.outlook.com' ) );
	same( 'dkim: no key of the provider', array( 'info', 'DKIM: no key for Google Workspace' ), $say( array(), 'aspmx.l.google.com' ) );
	unset( $GLOBALS['home'] );
} );

group( 'true: a firewall refuses the name of Google', static function () {
	$say = static function ( $codes ) {
		$GLOBALS['options']      = array();
		GuardNgin_Tools::$errors = array();
		$GLOBALS['server']       = static function ( $url, $args ) use ( $codes ) {
			$who  = strpos( $args['user-agent'], 'Googlebot' ) ? 'google' : ( empty( $args['headers']['referer'] ) ? ( strpos( $args['user-agent'], 'Mobile' ) ? 'phone' : 'visitor' ) : 'search' );
			$code = isset( $codes[ $who ] ) ? $codes[ $who ] : 200;
			return $code ? array( 'code' => $code, 'headers' => array(), 'body' => '<title>Example</title><p>Hello</p>' ) : new WP_Error( 'x', 'timeout' );
		};
		$job                     = new GuardNgin_Job();
		$job->data               = array( 'pages' => array( 'home' => 'https://www.example.com/' ) );
		do {
			$all = GuardNgin_Check_Hacked::google( $job );
		} while ( null === $all );
		$GLOBALS['server'] = null;
		return array_values( array_intersect_key( true_say( $all )['hacked-google'], array( 0, 3 => 3 ) ) );
	};
	foreach ( array( 401, 403, 406, 429, 503 ) as $code ) {
		same( "google: refused with $code, the others not", array( 'info', 'never' ), $say( array( 'google' => $code ) ) );
	}
	same( 'google: gone only for Google is no firewall', array( 'ask', 'try' ), $say( array( 'google' => 404 ) ) );
	same( 'google: no answer', array( 'ask', 'try' ), $say( array( 'google' => 0 ) ) );
	same( 'google: a visitor from a search is refused too', array( 'ask', 'try' ), $say( array( 'google' => 403, 'search' => 403 ) ) );
	same( 'google: everybody is refused', array( 'ask', 'try' ), $say( array( 'google' => 403, 'search' => 403, 'phone' => 403, 'visitor' => 403 ) ) );
	same( 'google: the same page', array( 'ok', '' ), $say( array() ) );
} );

group( 'true: timed jobs', static function () {
	$job                  = array( 'k' => array( 'args' => array() ) );
	$GLOBALS['cron']      = array( 100 => array( 'wp_version_check' => $job, 'x_y' => $job ), 200 => array( 'x_y' => $job ), 300 => array( 'x_y' => $job ) );
	$GLOBALS['wp_filter'] = array( 'x_y' => (object) array( 'callbacks' => array( 10 => array( array( 'function' => array( 'GuardNgin_Tools' ) ), array( 'function' => array( 'a', 'b', 'c' ) ), array( 'function' => array() ), array( 'function' => array( 5, 'x' ) ), array( 'function' => null ) ) ) ) );
	same( 'timers: each name once, and an odd callback stops nothing', array( 'ok', 'No doubtful timed jobs: 2 looked at' ), array_slice( true_say( GuardNgin_Check_Hacked::timers() )['hacked-timers'], 0, 2 ) );
	$GLOBALS['cron'] = array();
	unset( $GLOBALS['wp_filter'] );
} );

group( 'true: files', static function () {
	is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
	is_dir( ABSPATH . 'wp-includes' ) || mkdir( ABSPATH . 'wp-includes', 0777, true );
	file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	function_exists( 'get_core_checksums' ) || eval( 'function get_core_checksums() { return $GLOBALS["sums"]; }' );
	function_exists( 'get_locale' ) || eval( 'function get_locale() { return "en_US"; }' );
	$all = static function ( $step ) {
		$job = new GuardNgin_Job();
		do {
			$items = GuardNgin_Check_Files::$step( $job );
		} while ( null === $items );
		return true_say( $items );
	};
	$GLOBALS['sums'] = array(); // All that other tests have put there.
	foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH . $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			$GLOBALS['sums'][ substr( $f->getPathname(), strlen( ABSPATH ) ) ] = md5_file( $f->getPathname() );
		}
	}
	foreach ( glob( ABSPATH . '*.php' ) as $f ) {
		$GLOBALS['sums'][ basename( $f ) ] = md5_file( $f );
	}
	$n                = count( $GLOBALS['sums'] );
	$GLOBALS['sums'] += array( 'readme.html' => 'x', 'wp-content/themes/twenty/style.css' => 'x', 'wp-content/index.php' => 'x' );
	same( 'core: only what was compared is counted', array( 'files-core' => array( 'ok', 'WordPress files are the official ones', $n . ( 1 === $n ? ' file' : ' files' ) . ' compared.', '' ) ), $all( 'core' ) );

	// None of them is on wordpress.org.
	$GLOBALS['plugins'] = array( 'paid/paid.php' => array( 'Name' => 'Paid', 'Version' => '1' ) );
	$GLOBALS['http']    = array( 'https://downloads.wordpress.org/plugin-checksums/paid/1.json' => array( 404, '' ) );
	is_dir( WP_PLUGIN_DIR . '/paid' ) || mkdir( WP_PLUGIN_DIR . '/paid', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/paid/paid.php', '<?php' );
	same( 'plugins: none was compared', array( 'info', 'No plugin could be compared with its original', '', 'never' ), $all( 'plugins' )['files-plugins'] );
	$GLOBALS['http'] = array( 'https://downloads.wordpress.org/plugin-checksums/paid/1.json' => array( 200, '', json_encode( array( 'files' => array( 'paid.php' => array( 'md5' => md5( '<?php' ) ) ) ) ) ) );
	same( 'plugins: one was', array( 'ok', 'Plugin files are the official ones: 1' ), array_slice( $all( 'plugins' )['files-plugins'], 0, 2 ) );
	$GLOBALS['http'] = array();

	same( 'owner: it says where it looked', array( 'ok', 'No files of another user found', 'Looked at: the public folder and the first two levels of wp-content.', '' ), true_say( GuardNgin_Check_Files::owners() )['files-owner'] );

	file_put_contents( ABSPATH . '.htaccess.bk', 'x' );
	file_put_contents( ABSPATH . '.htpasswd', 'x' );
	$was                        = isset( $_SERVER['SERVER_SOFTWARE'] ) ? $_SERVER['SERVER_SOFTWARE'] : null;
	$GLOBALS['options']         = array();
	foreach ( array( 'Apache/2.4', 'LiteSpeed' ) as $server ) {
		$_SERVER['SERVER_SOFTWARE'] = $server;
		$is                         = $all( 'open_files' );
		same( "copies: $server refuses .ht", array( 'ok', 'No old copies that anybody can download', 'Visitors cannot open these: .htaccess.bk.', '' ), $is['files-open-copies'] );
		same( "copies: $server, and a file with passwords is no rubbish", false, strpos( isset( $is['files-public-other'] ) ? $is['files-public-other'][2] : '', '.htpasswd' ) );
	}
	file_put_contents( ABSPATH . 'old.sql', 'x' );
	$is = $all( 'open_files' )['files-open-copies'];
	same( 'copies: one that is open', array( 'ask', 'Old copies in the public folder: 1', 0, 1 ), array( $is[0], $is[1], strpos( $is[2], 'old.sql. Anybody can download them.' ), substr_count( $is[2], 'Visitors cannot open these: .htaccess.bk.' ) ) );
	$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.2';
	same( 'copies: nginx sends them', 'Old copies in the public folder: 2', $all( 'open_files' )['files-open-copies'][1] );
	unset( $_SERVER['SERVER_SOFTWARE'] );
	same( 'copies: nobody knows the server', 'Old copies in the public folder: 2', $all( 'open_files' )['files-open-copies'][1] );
	null === $was || $_SERVER['SERVER_SOFTWARE'] = $was;
	array_map( 'unlink', array( ABSPATH . '.htaccess.bk', ABSPATH . '.htpasswd', ABSPATH . 'old.sql' ) );
} );

group( 'true: settings and security', static function () {
	foreach ( array( 'has_site_icon' => 'true', 'wp_timezone_string' => '"+00:00"', 'get_the_title' => '"Home"', 'get_post_status' => '"publish"' ) as $name => $is ) {
		function_exists( $name ) || eval( "function $name() { return $is; }" );
	}
	defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
	$GLOBALS['options'] = array( 'gmt_offset' => 0, 'timezone_string' => '' );
	$GLOBALS['http']    = array();
	$class              = GuardNgin_Runner::load( 'settings' );
	$zone               = array_column( array_filter( $class::run() ), null, 'id' )['settings-timezone'];
	same( 'time zone: where to change it', array( 'ask', 'Wrong time = wrong times for posts and backups. Choose your city in Settings > General.', array( 'options-general.php', 'Open the settings' ) ), array( $zone['status'], substr( $zone['detail'], -87 ), isset( $zone['go'] ) ? $zone['go'] : null ) );

	$key                = key( GuardNgin_Check_Security::aios_off() );
	$GLOBALS['options'] = array( 'active_plugins' => array( GuardNgin_Check_Security::AIOS ), 'aio_wp_security_configs' => array( "aiowps_$key" => '1' ) );
	$i                  = array_column( array_filter( GuardNgin_Check_Security::aios() ), null, 'id' );
	same( 'security: better off is for our team', 'team', isset( $i['security-aios-off'] ) ? GuardNgin_Tools::who( $i['security-aios-off'] ) : 'no point' );

	// The folder is closed. But a server that refuses every own question says nothing about it.
	$dir = WP_CONTENT_DIR . '/aiowps_backups';
	is_dir( $dir ) || mkdir( $dir, 0777, true );
	file_put_contents( "$dir/a.wp-config.php", '<?php' );
	file_put_contents( "$dir/index.html", '' );
	chmod( "$dir/a.wp-config.php", 0600 );
	$url = 'https://www.example.com/wp-content/aiowps_backups/index.html';
	$say = static function ( $folder, $home ) use ( $url ) {
		$GLOBALS['http'] = array( $url => array( $folder, '' ), 'https://www.example.com/' => array( $home, '' ) );
		return GuardNgin_Check_Security::config_copy()[0]['status'];
	};
	same( 'copy: closed, and the website opens', array( 'ok', 'ok' ), array( $say( 403, 200 ), $say( 401, 200 ) ) );
	same( 'copy: everything is refused', array( 'ask', 'ask' ), array( $say( 403, 403 ), $say( 401, 401 ) ) );
	wipe( $dir );
	$GLOBALS['http'] = array();
} );
