<?php
/**
 * Tests of what GuardNgin says when it does not know something: a check that could not look is never "All caught up!".
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'holes', 'join', 'house', 'look' ) as $gn_file ) {
	require_once $gn_file;
}

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

/**
 * Every call of GuardNgin_Tools::item() in the code, with the text of its title and with what is added behind it.
 *
 * @return array file, id, status (as it is written in the code), title, added.
 */
function gn_calls() {
	$out = array();
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ) ) as $file ) {
		$all = token_get_all( file_get_contents( $file ) );
		$say = static function ( $token ) {
			return is_array( $token ) ? ( in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : $token[1] ) : $token;
		};
		foreach ( $all as $n => $token ) {
			if ( ! is_array( $token ) || T_STRING !== $token[0] || 'item' !== $token[1] || '(' !== $all[ $n + 1 ] || ! is_array( $all[ $n - 1 ] ) || T_DOUBLE_COLON !== $all[ $n - 1 ][0] ) {
				continue;
			}
			$args  = array( '', '', '', '', '', '' );
			$added = '';
			$arg   = 0;
			$deep  = 0;
			for ( $i = $n + 1, $max = count( $all ); $i < $max; $i++ ) {
				$text  = $say( $all[ $i ] );
				$deep += in_array( $text, array( '(', '[', '{' ), true ) ? 1 : ( in_array( $text, array( ')', ']', '}' ), true ) ? -1 : 0 );
				if ( $arg < 9 && 0 === $deep ) {
					$arg = 9; // Behind the call.
				} elseif ( $deep < 0 || ( 9 === $arg && 0 === $deep && in_array( $text, array( ',', ';' ), true ) ) ) {
					break;
				} elseif ( 9 === $arg ) {
					$added .= $text;
				} elseif ( 1 === $deep && ',' === $text ) {
					++$arg;
				} elseif ( $arg < 6 ) {
					$args[ $arg ] .= $text;
				}
			}
			preg_match_all( "~'((?:[^'\\\\]|\\\\.)*)'~", $args[2], $m );
			$out[] = array( 'file' => basename( $file ), 'id' => trim( $args[0], " \n\t('" ), 'status' => trim( ltrim( trim( $args[1] ), ',' ) ), 'title' => $m[1], 'added' => $added );
		}
	}
	return $out;
}

/** Words of a check that could not look. */
const GN_UNKNOWN = '~could not|cannot|not checked|not read\b|not tested|not known|not compared|no update information|no php error log~i';

/** These say that something is wrong here. They were found, so they are no gap in what GuardNgin knows. Beginnings of titles. */
const GN_FOUND = array(
	'GuardNgin has not checked this website since ', // lane at-once: that is the finding.
	'GuardNgin cannot install updates here', // lane 157
	'GuardNgin cannot close known security holes by itself here', // lane 157
	'GuardNgin could not update itself',
	'GuardNgin cannot update itself',
	'GuardNgin cannot look for new versions',
	'GuardNgin cannot write the page that visitors see during an update', // lane maintenance
	'uploads/.htaccess could not be put back after a test',
	'The file .htaccess could not be put back after a test',
	'HSTS could not be switched on',
	'This server cannot make WebP copies',
	// lane back.
	' could not be brought back',
	'WP Rocket is switched off, and GuardNgin cannot switch it on',
	'Old browsers get a WebP picture too, and cannot show it',
	'GuardNgin took its rule for WebP out: browsers that cannot show WebP got it too',
	'Emails that could not be sent: ',
	'The website cannot send email. The test of ',
	'Form Vault does not work: it cannot save enquiries',
	'Form Vault could not be installed: ',
	/* lane standard */ ' could not be installed: ',
	'Old enquiries that could not be moved into Form Vault: ',
);

/**
 * Every item of a check whose id can be a sign of a break-in: id, status, title, and what is behind it (calm, unknown). As it is
 * written in the code, sorted.
 *
 * When an id or a status changes here, a sign that a website keeps from the version before finds no answer under its name any
 * more. Then it would end without anybody having looked. So before you change this list: make GuardNgin_Runner::gaps() know the
 * old name too, and tell who reads the reports of the websites. A new title needs its row in words.md, and the old row stays.
 */
const GN_SIGNS = <<<'LIST'
files-cache-php | 'ask' | PHP files in the cache folders that nobody knows:
files-core-changed | 'ask' | WordPress files were changed:
files-core-extra | 'ask' | Files that do not belong to WordPress:
files-plugin-folders | 'ask' | In the plugins folder, but not a plugin:
files-plugins | $bad ? 'ask' : 'ok' | Plugins with changed or extra files:
files-plugins | 'info' | No plugin could be compared with its original | unknown
files-uploads-opened | 'ask' | Rules in uploads that let files run as programs:
files-uploads-php | $php ? 'ask' : 'ok' | PHP files in uploads:
files-uploads-php | 'ok' | Only known PHP files in uploads:
hacked-changed | 'ask' | Changes made outside WordPress:
hacked-changed | 'info' | First look at administrators, plugins and files
hacked-changed | 'ok' | No changes made outside WordPress
hacked-google | $name ? 'info' : 'ask' | It could not be checked whether Google gets the same page | unknown
hacked-google | 'ask' | The page that Google or its visitors get is not the normal one
hacked-google | 'ask' | The website broke off, so it is not known whether Google gets the same page | unknown
hacked-google | 'info' | The security plugin blocks this check, so it is not known whether Google gets the same page | unknown
hacked-google | 'ok' | Google gets the same page as a visitor:
hacked-scripts | 'ask' | Doubtful scripts or hidden frames:
hacked-scripts | 'info' | Scripts and frames of servers that GuardNgin does not know:
hacked-sitemap | 'ask' | robots.txt or the sitemap could not be read | unknown
hacked-sitemap | 'ask' | robots.txt or the sitemap leads Google to other pages
hacked-sitemap | 'info' | No sitemap found
hacked-sitemap | 'info' | The sitemap has some pages about a subject that spam likes
hacked-sitemap | 'ok' | robots.txt and the sitemap name only this website
hacked-spam | 'ask' | Spam links on this website:
hacked-timers | $bad ? 'ask' : 'ok' | Doubtful timed jobs:
hacked-timers | 'ask' | The timed jobs could not be read | unknown
house-files-false | 'ask' | Files that are not what their name says:
php-prepend | 'ask' | A file is loaded before every page
php-prepend | 'ok' | The firewall of
redirect-other | 'ask' | Redirects to another website that nobody confirmed:
security-admins | 'ask' | Administrators could not be read | calm unknown
security-admins | 'ask' | Administrators: | calm
security-admins | 'ask' | Confirm every administrator again:
security-admins | 'ask' | Confirm the administrators once more: | calm
security-admins | 'ask' | Unknown administrators:
security-admins | 'ok' | All administrators are known:
security-aios-firewall | 'ask' | The firewall file of All-In-One Security is not as the plugin writes it
security-aios-firewall | 'ask' | The firewall of All-In-One Security is not set up
security-aios-firewall | 'info' | The firewall of All-In-One Security starts together with WordPress, not before it
security-aios-firewall | 'ok' | The firewall of All-In-One Security runs before every page
security-dropins | $odd ? 'ask' : 'ok' | Loader files to check:
security-hidden-admin | 'ask' | Administrators that wp-admin does not show:
security-mu-plugins | $unknown ? 'ask' : 'ok' | Files in mu-plugins:
security-odd-content | 'ask' | Pages with hidden code:
security-odd-options | 'ask' | Settings with a random name or hidden code:
security-odd-options | 'ok' | No settings with a random name or hidden code
security-php-opened | 'ask' | Settings files of PHP that open closed functions:
security-suspect | 'ask' | Somebody reported a break-in on
LIST;

/** Of these the ones that ask a person, and are no sign: something else has the name of a sign. */
const GN_SIGNS_NOT = array(
	'hacked-google | It could not be checked whether Google gets the same page',
	'hacked-google | The website broke off, so it is not known whether Google gets the same page',
	'hacked-sitemap | robots.txt or the sitemap could not be read',
	'hacked-timers | The timed jobs could not be read',
	'security-admins | Administrators could not be read',
	'security-admins | Administrators:',
	'security-admins | Confirm the administrators once more:',
	'security-aios-firewall | The firewall of All-In-One Security is not set up',
);

/** News that is a sign, with its state. */
const GN_SIGNS_NEWS = array(
	'watch-address problem urgent',
	'watch-admin-double user urgent',
	'watch-admin-new user urgent',
	'watch-approved user urgent',
	'watch-file-loader file todo',
	'watch-file-mu file todo',
	'watch-file-uploads file todo',
	'watch-ignored guard todo',
	'watch-picture problem urgent',
);

group( 'truth: the signs of a break-in have the same names in every version', static function () {
	$t     = 'GuardNgin_Tools';
	$table = array();
	foreach ( json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'] as $row ) {
		$table += empty( $row['sign'] ) ? array() : array_fill_keys( array_map( static function ( $id ) {
			return strtok( $id, ' ' );
		}, $row['ids'] ), true );
	}
	$have = array();
	foreach ( gn_calls() as $c ) {
		if ( isset( $table[ $c['id'] ] ) ) {
			preg_match_all( "~'(calm|unknown)' =>~", $c['added'], $m );
			$have[] = $c['id'] . ' | ' . $c['status'] . ' | ' . trim( $c['title'][0] ) . ( $m[1] ? ' | ' . implode( ' ', $m[1] ) : '' );
		}
	}
	sort( $have );
	same( 'signs: id, state and title of each one', GN_SIGNS, implode( "\n", $have ) );
	$ids = array();
	$bad = array();
	$not = array();
	foreach ( explode( "\n", GN_SIGNS ) as $line ) {
		list( $id, $status, $title ) = explode( ' | ', $line );
		$ids[ $id ] = true;
		if ( false === strpos( $status, "'ask'" ) ) {
			continue;
		}
		$i = $t::item( $id, 'ask', $title . ( ':' === substr( $title, -1 ) ? ' ' . ( 'security-dropins' === $id ? 'db.php (unknown)' : 2 ) : '' ) );
		$more = explode( ' | ', $line . ' | ' )[3];
		$i   += $more ? array_fill_keys( explode( ' ', $more ), 'try' ) : array();
		if ( in_array( "$id | $title", GN_SIGNS_NOT, true ) ) {
			$not[] = "$id | $title";
			$bad   = array_merge( $bad, GuardNgin_Runner::is_sign( $i ) ? array( $line ) : array() );
		} elseif ( ! GuardNgin_Runner::is_sign( $i ) ) {
			$bad[] = $line;
		}
	}
	same( 'signs: each one is a sign, and the others are none', array( array(), GN_SIGNS_NOT ), array( $bad, $not ) );
	$news = array();
	foreach ( GuardNgin_Watch::EVENTS as $id => $e ) {
		if ( isset( $table[ $id ] ) ) {
			$news[] = "$id $e[0] $e[1]";
			$ids[ $id ] = true;
		}
	}
	sort( $news );
	same( 'signs: the news', GN_SIGNS_NEWS, $news );
	// Written down when a person presses a button.
	$ids += array( 'known-admin' => true, 'watch-known' => true, 'watch-repaired' => true );
	same( 'signs: the table has no other one', array( array(), array() ), array( array_keys( array_diff_key( $table, $ids ) ), array_keys( array_diff_key( $ids, $table ) ) ) );
	same( 'signs: a loader file of a plugin that is gone is none', false, GuardNgin_Runner::is_sign( $t::item( 'security-dropins', 'ask', 'Loader files to check: db.php (Redis, but that plugin is gone)' ) ) );
} );

group( 'truth: every check says that it could not look', static function () {
	$calls = gn_calls();
	$none  = array();
	$marks = array();
	$found = array();
	foreach ( $calls as $c ) {
		foreach ( $c['title'] as $title ) {
			if ( in_array( $title, GN_FOUND, true ) ) {
				$found[] = $title;
			} elseif ( preg_match( GN_UNKNOWN, $title ) && ! preg_match( "~'unknown' =>~", $c['added'] ) ) {
				$none[] = $c['file'] . ': ' . $title;
			}
		}
		if ( preg_match( "~'unknown' => .*?'(\w+)'~s", $c['added'], $m ) ) {
			$marks[] = $m[1];
		}
	}
	same( 'truth: the calls were found', true, count( $calls ) > 200 );
	// A new title like this: "+ array( 'unknown' => 'try' )" when it can work the next time, "never" when nobody can look here.
	same( 'truth: a title without a mark', array(), $none );
	same( 'truth: only two kinds', array( 'never', 'try' ), array_values( array_unique( array_merge( array( 'never' ), $marks ) ) ) );
	same( 'truth: the list of found problems is not older than the code', array(), array_values( array_diff( GN_FOUND, $found ) ) );
} );

group( 'truth: no answer is not "nothing found"', static function () {
	// DNS: false is no answer, an empty list is no record.
	$dns = static function ( $answers ) {
		$job              = new GuardNgin_Job();
		$job->data['dns'] = $answers + array( 'MX example.com' => array( 'mx.example.com' ), 'TXT example.com' => array(), 'TXT _dmarc.example.com' => array(), 'TXT default._domainkey.example.com' => array(), 'CNAME default._domainkey.example.com' => array() );
		$out              = array();
		foreach ( GuardNgin_Check_Email::run( $job ) as $i ) {
			$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ( isset( $i['unknown'] ) ? ' ' . $i['unknown'] : '' );
		}
		return $out;
	};
	same( 'dns: no record is a finding', array( 'email-mx' => 'info Email of example.com: the mail server of the hosting, or another company', 'email-spf' => 'ask SPF: no record', 'email-dkim' => 'info DKIM: no key found', 'email-dmarc' => 'ask DMARC: no record' ), $dns( array() ) );
	same( 'dns: no answer is none', array( 'email-spf' => 'info SPF could not be read try', 'email-dkim' => 'info DKIM could not be read try', 'email-dmarc' => 'info DMARC could not be read try' ), array_slice( $dns( array( 'TXT example.com' => false, 'TXT _dmarc.example.com' => false, 'TXT default._domainkey.example.com' => false ) ), 1, null, true ) );
	same( 'dns: nobody knows the mail server', array( 'email-mx' => 'info The mail server of example.com could not be read try', 'email-spf' => 'info SPF could not be read try', 'email-dkim' => 'info DKIM could not be read try', 'email-dmarc' => 'info DMARC could not be read try' ), $dns( array( 'MX example.com' => false ) ) );
	same( 'dns: a domain without email', array( 'email-mx' => 'info No mail server found for example.com' ), $dns( array( 'MX example.com' => array() ) ) );

	// WordPress writes these three lists only after an answer of wordpress.org.
	file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	$GLOBALS['plugins'] = array( 'other/other.php' => array( 'Name' => 'Other', 'Version' => '1' ) );
	$GLOBALS['themes']  = array( 'look' => new Fake_Theme( 'My Look', '1.0' ) ); // As "holes" leaves it.
	$new                = static function ( $core, $plugins, $themes ) {
		$GLOBALS['site_options'] = array( '_site_transient_update_core' => $core, '_site_transient_update_plugins' => $plugins, '_site_transient_update_themes' => $themes );
		$out                     = array();
		foreach ( GuardNgin_Check_Updates::compare() as $i ) {
			$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ( isset( $i['unknown'] ) ? ' ' . $i['unknown'] : '' );
		}
		return array_intersect_key( $out, array( 'updates-core' => 1, 'updates-plugins' => 1, 'updates-themes' => 1, 'updates-unknown' => 1 ) );
	};
	$asked              = (object) array( 'last_checked' => time() );
	$none               = (object) array( 'last_checked' => time(), 'response' => array(), 'no_update' => array( 'other/other.php' => (object) array() ) );
	$core               = 'WordPress ' . get_bloginfo();
	same( 'updates: all have an answer', array( 'updates-core' => 'ok ' . $core, 'updates-plugins' => 'ok 1 plugin is up to date', 'updates-themes' => 'ok Themes are up to date' ), $new( (object) array( 'updates' => array( (object) array( 'response' => 'latest', 'current' => get_bloginfo() ) ) ), $none, $none ) );
	$dark = array( 'updates-core' => 'info It could not be checked whether ' . $core . ' is the newest version try', 'updates-plugins' => 'info It could not be checked whether plugins have a new version try', 'updates-themes' => 'info It could not be checked whether themes have a new version try' );
	same( 'updates: nobody answered', $dark, $new( (object) array( 'updates' => array() ), $asked, $asked ) );
	same( 'updates: nobody was asked', $dark, $new( false, false, false ) );

	// The website does not answer itself.
	$say = static function ( $i ) {
		return $i['id'] . ' ' . $i['status'] . ' ' . $i['title'] . ( isset( $i['unknown'] ) ? ' ' . $i['unknown'] : '' );
	};
	$was = isset( $GLOBALS['http'] ) ? $GLOBALS['http'] : array();
	$GLOBALS['http'] = array();
	same( 'website: no answer', array( 'content-robots info robots.txt could not be read try', 'speed-answer info The speed of the home page could not be read try', 'forms-whatsapp info WhatsApp: the home page could not be read try' ), array_map( $say, array( GuardNgin_Check_Content::robots()[0], GuardNgin_Check_Speed::home()[0], GuardNgin_Check_Forms::whatsapp()[0] ) ) );
	$GLOBALS['http'] = $was;

	GuardNgin_Runner::load( 'settings' );
	$say = static function ( $i ) {
		return $i['status'] . ' ' . $i['title'] . ( isset( $i['unknown'] ) ? ' ' . $i['unknown'] : '' );
	};
	$C   = 'GuardNgin_Check_Settings';
	same( 'settings: Google', array( 'ok Google may show this site', 'ask This site is hidden from Google', 'fix This site is hidden from Google', 'info It could not be checked whether Google may show this site try' ), array( $say( $C::judge_search( true, true, false ) ), $say( $C::judge_search( true, true, true ) ), $say( $C::judge_search( false, false, false ) ), $say( $C::judge_search( true, false, false ) ) ) );
	$two = static function ( $home, $site ) use ( $C ) {
		$GLOBALS['options'] = array( 'home' => $home, 'siteurl' => $site ) + $GLOBALS['options'];
		$i                  = $C::address();
		return $i['status'] . ' ' . $i['detail'];
	};
	$was = $GLOBALS['options'];
	// What there is to do about https is said by "Security" alone.
	same( 'settings: the two addresses', array( 'ok ', 'ok Still with http. "Security" says what happens with https.', 'ask WordPress address: https://a.test/wp. Both should be the same.' ), array( $two( 'https://a.test', 'https://a.test' ), $two( 'http://a.test', 'http://a.test' ), $two( 'https://a.test', 'https://a.test/wp' ) ) );
	$GLOBALS['options'] = $was;
} );

/** A check whose steps say what the test wants. */
class GuardNgin_Check_Gap {
	/**
	 * Step => items.
	 *
	 * @var array
	 */
	public static $say = array();
	public static function steps() {
		return array( 'one', 'two' );
	}
	public static function one() {
		return self::say( 'one' );
	}
	public static function two() {
		return self::say( 'two' );
	}
	private static function say( $step ) {
		if ( self::$say[ $step ] instanceof Exception ) {
			throw self::$say[ $step ];
		}
		return self::$say[ $step ];
	}
}

group( 'truth: since when nobody could look', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$dark = $t::item( 'files-core', 'info', 'WordPress files could not be compared' ) + array( 'unknown' => 'try' );
	$fine = $t::item( 'files-core', 'ok', 'WordPress files are the official ones' );
	$kept = static function () {
		return array_column( get_option( GuardNgin_Runner::RESULTS )['gap']['items'], null, 'id' );
	};
	$look = static function ( $one, $two = array(), $part = 'gap' ) use ( $R ) {
		GuardNgin_Check_Gap::$say = array( 'one' => $one, 'two' => $two );
		$R::slice( $part );
	};
	// The kept result gets older.
	$age = static function ( $days ) {
		$all = get_option( GuardNgin_Runner::RESULTS );
		foreach ( $all['gap']['items'] as $n => $i ) {
			$all['gap']['items'][ $n ] = array_merge( $i, array( 'time' => $i['time'] - $days * DAY_IN_SECONDS ), isset( $i['since'] ) ? array( 'since' => $i['since'] - $days * DAY_IN_SECONDS ) : array() );
		}
		update_option( GuardNgin_Runner::RESULTS, $all );
	};
	$look( array( $fine ) );
	same( 'since: a good answer has none', false, isset( $kept()['files-core']['since'] ) );
	$look( array( $dark ) );
	same( 'since: the first day', true, abs( time() - $kept()['files-core']['since'] ) < 3 );
	$age( 5 );
	$look( array( $dark ), array( $fine ), 'gap:one' );
	$age( 4 );
	$look( array( $dark ) );
	same( 'since: it stays the first day', 9, (int) round( ( time() - $kept()['files-core']['since'] ) / DAY_IN_SECONDS ) );
	same( 'since: long enough for a person', array( true, false ), array( $R::is_stuck( $kept()['files-core'] ), $R::is_stuck( array( 'since' => time() - 6 * DAY_IN_SECONDS ) + $dark ) ) );
	$look( array( $fine ) );
	$look( array( $dark ) );
	same( 'since: a good answer between them starts it again', true, abs( time() - $kept()['files-core']['since'] ) < 3 );
	same( 'since: an old result without it', false, $R::is_stuck( $dark ) );

	// The step did not come to its end in between: that is no good answer, so the days go on.
	$age( 3 );
	$look( new Exception( 'x' ) );
	same( 'since: a step that stopped counts too', array( 'gap-not-finished-0' => 3 ), array_map( static function ( $i ) {
		return isset( $i['since'] ) ? (int) round( ( time() - $i['since'] ) / DAY_IN_SECONDS ) : null;
	}, $kept() ) );
	$age( 1 );
	$look( array( array( 'id' => 'files-other' ) + $dark ) );
	same( 'since: and the next gap of the step goes on, also with another name', array( 'files-other' => 4 ), array_map( static function ( $i ) {
		return (int) round( ( time() - $i['since'] ) / DAY_IN_SECONDS );
	}, $kept() ) );
	$look( array( $fine ), array( $dark ) );
	same( 'since: another step has its own days', true, abs( time() - $kept()['files-core']['since'] ) < 3 );
	// Two points of one step, not since the same day. The step is as old as the older one.
	$look( array( $dark, array( 'id' => 'files-other' ) + $dark ) );
	$all = get_option( $R::RESULTS );
	foreach ( $all['gap']['items'] as $n => $i ) {
		$all['gap']['items'][ $n ]['since'] = time() - ( 'files-core' === $i['id'] ? 5 : 2 ) * DAY_IN_SECONDS;
	}
	update_option( $R::RESULTS, $all );
	$look( array( array( 'id' => 'files-other' ) + $dark ) );
	same( 'since: the longer time of two points', 5, (int) round( ( time() - $kept()['files-other']['since'] ) / DAY_IN_SECONDS ) );
	$hack = $t::item( 'hacked-not-compared', 'ask', 'x' ) + array( 'unknown' => 'try' );
	same( 'since: signs of a break-in wait two days, the others a week', array( false, true, false ), array( $R::is_stuck( array( 'since' => time() - DAY_IN_SECONDS ) + $hack ), $R::is_stuck( array( 'since' => time() - 2 * DAY_IN_SECONDS - 60 ) + $hack ), $R::is_stuck( array( 'since' => time() - 3 * DAY_IN_SECONDS ) + $dark ) ) );
	delete_option( $R::RESULTS );
} );

group( 'truth: a sign of a break-in stays until an answer', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$dark = $t::item( 'gap-list', 'info', 'The list could not be read' ) + array( 'unknown' => 'try' );
	$sign = $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'a.php, b.php' );
	$good = $t::item( 'files-core-changed', 'ok', 'WordPress files are the official ones' );
	$kept = static function () {
		return array_column( get_option( GuardNgin_Runner::RESULTS )['gap']['items'], null, 'id' );
	};
	$look = static function ( $one, $two = array(), $part = 'gap' ) use ( $R ) {
		GuardNgin_Check_Gap::$say = array( 'one' => $one, 'two' => $two );
		$R::slice( $part );
	};
	$old  = static function ( $days = 3 ) {
		$all = get_option( GuardNgin_Runner::RESULTS );
		foreach ( $all['gap']['items'] as $n => $i ) {
			$all['gap']['items'][ $n ]['time'] = time() - $days * DAY_IN_SECONDS;
		}
		update_option( GuardNgin_Runner::RESULTS, $all );
	};
	// Every way in which a step can fail to give an answer.
	$never = array( 'unknown' => 'never' );
	$ways  = array(
		'a list that could not be read'         => array( $dark ),
		'only a part of it was read'            => array( $dark, $t::item( 'files-core', 'ok', 'WordPress files are the official ones' ) ),
		'the check stopped with an error'       => new Exception( 'x' ),
		'it says ok, but could not see it all'  => array( $good, $dark ),
		'the same point could not be read'      => array( array( 'title' => 'x', 'unknown' => 'try' ) + $sign ),
		'nobody can look at this point here'    => array( array( 'status' => 'info' ) + $sign + $never ),
		'a harmless question with its name'     => array( array( 'calm' => true, 'title' => 'Look at the files once' ) + $sign ),
	);
	foreach ( $ways as $why => $say ) {
		delete_option( $R::RESULTS );
		$look( array( $sign, $t::item( 'gap-other', 'ask', 'x' ) ) );
		$old();
		$look( $say );
		$i = isset( $kept()['files-core-changed'] ) ? $kept()['files-core-changed'] : array();
		same( "sign: $why", array( 'WordPress files were changed: 2', 3, false ), array( $i['title'], (int) round( ( time() - $i['time'] ) / DAY_IN_SECONDS ), isset( $kept()['gap-other'] ) ) );
		$look( $say );
		same( "sign: $why, again", array( 1, 3 ), array( count( wp_list_filter( $kept(), array( 'title' => 'WordPress files were changed: 2' ) ) ), (int) round( ( time() - $kept()['files-core-changed']['time'] ) / DAY_IN_SECONDS ) ) );
	}
	// What the row can say about it.
	delete_option( $R::RESULTS );
	$look( array( $sign ) );
	$look( array( $dark ) );
	same( 'sign: nobody could look again since', array( true, false ), array( isset( $kept()['files-core-changed']['unseen'] ), isset( $kept()['files-core-changed']['other'] ) ) );
	$look( $ways['a harmless question with its name'] );
	same( 'sign: somebody looked, and it says something else now', array( false, 'Look at the files once' ), array( isset( $kept()['files-core-changed']['unseen'] ), $kept()['files-core-changed']['other'] ) );
	$look( array( array( 'title' => 'WordPress files were changed: 5' ) + $sign, $dark ) );
	same( 'sign: found again, with its new number', array( 'WordPress files were changed: 5', false, false ), array( $kept()['files-core-changed']['title'], isset( $kept()['files-core-changed']['unseen'] ), isset( $kept()['files-core-changed']['other'] ) ) );

	// The answers.
	$ends = array(
		'it is not there any more'                 => array( $t::item( 'gap-other', 'ask', 'x' ) ),
		'nothing at all to say'                    => array(),
		'it is fine'                               => array( $good ),
		'other plugins that nobody can look into'  => array( $t::item( 'files-plugins-unknown', 'info', 'Plugins that cannot be compared: 2' ) + $never ),
	);
	foreach ( $ends as $why => $say ) {
		foreach ( array( array( $sign ), array( $dark ) ) as $before ) {
			$look( array( $sign ) );
			$look( $before );
			$look( $say );
			same( "sign: gone, $why", 0, count( wp_list_filter( $kept(), array( 'title' => 'WordPress files were changed: 2' ) ) ) );
		}
	}
	// Another step says nothing about it, and a part of a check does not touch the others.
	$look( array( $sign ), array() );
	$look( array(), array( $dark ) );
	same( 'sign: another step that is blind does not hold it', array( 'gap-list' ), array_keys( $kept() ) );
	$look( array( $sign ), array() );
	$look( array(), array( $dark ), 'gap:two' );
	same( 'sign: a check of another step leaves it as it is', false, isset( $kept()['files-core-changed']['unseen'] ) );
	// A result of an old version does not know its step.
	update_option( $R::RESULTS, array( 'gap' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $sign ) ) ) );
	$look( array(), array( $dark ) );
	same( 'sign: without a step every blind one holds it', true, isset( $kept()['files-core-changed'] ) );

	// PHP that dies in the check, or a check that never ends.
	foreach ( array( 'tries' => GuardNgin_Job::TRIES, 'slices' => GuardNgin_Job::SLICES ) as $what => $n ) {
		$look( array( $sign ) );
		$job        = new GuardNgin_Job();
		$job->$what = $n;
		$job->started = time();
		$job->save( 'gap' );
		$look( array() );
		same( "sign: $what", true, isset( $kept()['files-core-changed']['unseen'] ) );
		$look( array() );
	}
	// One point that is checked again alone.
	$look( array( $sign ) );
	$R::replace( 'gap', array( 'title' => 'x' ) + $sign + array( 'unknown' => 'try' ) );
	same( 'sign: one point alone that could not be read', 'WordPress files were changed: 2', $kept()['files-core-changed']['title'] );
	$R::replace( 'gap', $good );
	same( 'sign: one point alone with an answer', 'ok', $kept()['files-core-changed']['status'] );
	delete_option( $R::RESULTS );
} );

group( 'truth: a loader file that is gone ends its sign by itself', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$left = 'advanced-cache.php (WP Rocket, but that plugin is gone)';
	$say  = static function ( $files ) use ( $t ) {
		return $t::item( 'security-dropins', $files ? 'ask' : 'ok', $files ? 'Loader files to check: ' . implode( ', ', $files ) : 'Loader files in wp-content' );
	};
	$look = static function ( ...$items ) use ( $R ) {
		GuardNgin_Check_Gap::$say = array( 'one' => $items, 'two' => array() );
		$R::slice( 'gap' );
		$i = array_column( get_option( $R::RESULTS )['gap']['items'], null, 'id' )['security-dropins'];
		return array( substr( $i['title'], 23 ), $R::is_sign( $i ), isset( $i['unseen'] ) ? 'unseen' : ( isset( $i['other'] ) ? 'other' : '' ) );
	};
	$dark = $t::item( 'gap-list', 'info', 'x' ) + array( 'unknown' => 'try' );
	delete_option( $R::RESULTS );
	same( 'loader: a file of nobody', array( 'db.php (unknown)', true, '' ), $look( $say( array( 'db.php (unknown)' ) ) ) );
	same( 'loader: it is gone, and a harmless rest stays', array( $left, false, '' ), $look( $say( array( $left ) ) ) );
	$look( $say( array( 'db.php (unknown)', $left ) ) );
	same( 'loader: gone, but the step could not look at everything', array( 'db.php (unknown), ' . $left, true, 'unseen' ), $look( $say( array( $left ) ), $dark ) );
	same( 'loader: and now it could', array( $left, false, '' ), $look( $say( array( $left ) ) ) );
	$look( $say( array( 'db.php (unknown)' ) ) );
	same( 'loader: still there, only with another text in it', array( 'db.php (unknown)', true, 'other' ), $look( $say( array( 'db.php (Redis, but that plugin is gone)' ) ) ) );
	same( 'loader: then it goes too', array( $left, false, '' ), $look( $say( array( $left ) ) ) );
	$look( $say( array( 'db.php (unknown)', 'install.php (unknown)' ) ) );
	same( 'loader: one of two is still there', array( 'db.php (unknown), install.php (unknown)', true, 'other' ), $look( $say( array( 'install.php (Redis, but that plugin is gone)' ) ) ) );
	same( 'loader: another one of nobody is a sign of its own', array( 'sunrise.php (unknown)', true, '' ), $look( $say( array( 'sunrise.php (unknown)' ) ) ) );
	delete_option( $R::RESULTS );
} );

group( 'truth: a person closes a sign that nobody can look at any more', static function () {
	$t      = 'GuardNgin_Tools';
	$R      = 'GuardNgin_Runner';
	$F      = 'GuardNgin_Fixes';
	$google = $t::item( 'hacked-google', 'ask', 'Google sees another page than you', 'pills' );
	$never  = $t::item( 'hacked-google', 'info', 'Not checked: only the real Google may look', 'x' ) + array( 'unknown' => 'never' );
	$round  = static function ( ...$items ) use ( $R ) {
		GuardNgin_Check_Gap::$say = array( 'one' => $items, 'two' => array() );
		$R::slice( 'gap' );
		// Only the modules that exist count in a round.
		$all           = get_option( $R::RESULTS );
		$all['hacked'] = $all['gap'];
		update_option( $R::RESULTS, $all );
		$R::finish( 'daily' );
		$h = $R::history();
		return array( end( $h )['new'], end( $h )['solved'] );
	};
	$back   = static function () use ( $R ) {
		$all        = get_option( $R::RESULTS );
		$all['gap'] = $all['hacked'];
		update_option( $R::RESULTS, $all );
	};
	$now    = static function () use ( $R ) {
		return $R::results()['hacked']['items'][0];
	};
	$news   = static function ( $id ) {
		$out = array();
		foreach ( GuardNgin_Events::all( 0, 0 ) as $e ) {
			if ( $id === $e['id'] ) {
				$out[] = $e['type'] . ' ' . $e['status'];
			}
		}
		return $out;
	};
	$later  = static function ( $days = 1 ) use ( $R ) {
		// As if all of this was some days ago.
		$all = get_option( $R::RESULTS );
		foreach ( array( 'gap', 'hacked' ) as $id ) {
			foreach ( isset( $all[ $id ]['items'] ) ? $all[ $id ]['items'] : array() as $n => $i ) {
				$all[ $id ]['items'][ $n ]['time'] -= $days * DAY_IN_SECONDS;
			}
			if ( isset( $all[ $id ]['closed'] ) ) {
				$all[ $id ]['closed'] = array_map( static function ( $time ) use ( $days ) {
					return $time - $days * DAY_IN_SECONDS;
				}, $all[ $id ]['closed'] );
			}
		}
		update_option( $R::RESULTS, $all );
		foreach ( array( $R::HISTORY, GuardNgin_Events::OPTION ) as $name ) {
			$list = (array) get_option( $name, array() );
			foreach ( $list as $n => $one ) {
				$list[ $n ]['time'] -= $days * DAY_IN_SECONDS;
			}
			update_option( $name, $list );
		}
	};
	old_site( array( 1 => 'user1' ), array( 'user1' ) );
	confirm( 'user1' );
	round_of_night();
	foreach ( array( $R::RESULTS, $R::HISTORY, GuardNgin_Events::OPTION ) as $name ) {
		delete_option( $name );
	}
	login_as( 1 );
	$round( $google );
	same( 'close: found, urgent', array( true, array( 'problem urgent' ) ), array( $R::is_sign( $now() ), $news( 'hacked-google' ) ) );
	same( 'close: not while the check still finds it', array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' ), $F::repaired( 'hacked', 'hacked-google', $F::mark( $now() ) ) );
	$later();
	$round( $never );
	$later();
	same( 'close: a check that never can look keeps it', array( true, true ), array( $R::is_sign( $now() ), isset( $now()['unseen'] ) ) );
	$mark = $F::mark( $now() );
	same( 'close: another sign than on the page', array( false, false, false ), array( $F::repaired( 'hacked', 'hacked-google', md5( 'x' ) )['ok'], $F::repaired( 'hacked', 'hacked-spam', $mark )['ok'], $F::repaired( 'files', 'hacked-google', $mark )['ok'] ) );
	$GLOBALS['stub_user'] = array( 'id' => 3, 'caps' => array() );
	same( 'close: needs the right', array( false, true ), array( $F::repaired( 'hacked', 'hacked-google', $mark )['ok'], $R::is_sign( $now() ) ) );
	login_as( 1 );
	GuardNgin_Settings::save( array( 'ignored' => array( 'hacked-google', 'files-core' ) ) );
	same( 'close: done', array( true, false, 'info', 'try', array( 'files-core' ) ), array( $F::repaired( 'hacked', 'hacked-google', $mark )['ok'], $R::is_sign( $now() ), $now()['status'], $now()['unknown'], GuardNgin_Settings::get( 'ignored' ) ) );
	$e = GuardNgin_Events::all( 0, 1 )[0];
	same( 'close: History says who, what and when', array( 'guard', 'watch-repaired', 'info', 'user1', 'hacked-google', 'Google sees another page than you', true ), array( $e['type'], $e['id'], $e['status'], $e['data']['by'], $e['data']['point'], GuardNgin_Events::more( $e ), abs( time() - $e['time'] ) < 3 ) );
	same( 'close: once', false, $F::repaired( 'hacked', 'hacked-google', $mark )['ok'] );
	$back();
	$later();
	same( 'close: a round after it, neither new nor solved, and "never" keeps nothing', array( array( array(), array() ), 'info', 'never', false ), array( $round( $never ), $now()['status'], $now()['unknown'], isset( $now()['unseen'] ) ) );
	$later();
	$round( $never );
	same( 'close: also in the next one', array( 'info', array( 'problem urgent' ) ), array( $now()['status'], $news( 'hacked-google' ) ) );
	// The step says with another point that it could not look: then nobody has looked again, and that is still said.
	$dark = $t::item( 'hacked-not-seen-google', 'info', 'Could not be read: scandir()' ) + array( 'unknown' => 'try' );
	$list = static function () use ( $R ) {
		return array_column( $R::results()['hacked']['items'], 'title', 'id' );
	};
	$back();
	$round( $google );
	$round( $dark );
	$sign = array_values( array_filter( $R::results()['hacked']['items'], array( $R, 'is_sign' ) ) )[0];
	$F::repaired( 'hacked', 'hacked-google', $F::mark( $sign ) );
	$back();
	$both  = array( 'hacked-not-seen-google' => 'Could not be read: scandir()', 'hacked-google' => 'Marked as repaired, and not looked at again yet' );
	$after = array();
	foreach ( array( 1, 2, 3 ) as $n ) {
		$later();
		$after[] = array( $round( $dark ), $list() );
	}
	same( 'close: as long as the step is blind the line stays, and is no news', array_fill( 0, 3, array( array( array(), array() ), $both ) ), $after );
	$later();
	same( 'close: a look that sees everything ends the line', array( array( array(), array() ), array( 'hacked-google' => 'Google sees the same page' ) ), array( $round( $t::item( 'hacked-google', 'ok', 'Google sees the same page' ) ), $list() ) );
	$round( $google );
	$round( $dark );
	$F::repaired( 'hacked', 'hacked-google', $F::mark( array_values( array_filter( $R::results()['hacked']['items'], array( $R, 'is_sign' ) ) )[0] ) );
	$back();
	$later();
	$round( $dark );
	$later();
	same( 'close: also when it has nothing to say then', array(), array( $round(), $list() )[1] );
	foreach ( array( $R::RESULTS, $R::HISTORY, GuardNgin_Events::OPTION ) as $name ) {
		delete_option( $name );
	}
	$round( $google );
	$round( $never );
	$F::repaired( 'hacked', 'hacked-google', $F::mark( $now() ) );
	$back();
	$later();
	$round( $never );
	// So many logins that the line about the button is not in the list any more.
	for ( $n = 0; $n < GuardNgin_Events::MAX_CHANGES['info'] + 10; $n++ ) {
		GuardNgin_Events::add( 'login', 'l' . $n, 'info', 'x' );
	}
	same( 'close: a flood of small news', array(), $news( 'watch-repaired' ) );
	$later();
	same( 'close: found again: it is new, and urgent', array( array( array( 'hacked-google' ), array() ), true, array( 'problem urgent', 'problem urgent' ) ), array( $round( $google ), $R::is_sign( $now() ), $news( 'hacked-google' ) ) );
	$later();
	$round( $google );
	same( 'close: and that is said once', array( 'problem urgent', 'problem urgent' ), $news( 'hacked-google' ) );
	$later();
	$round( $never );
	same( 'close: it stays again, and the old button does nothing', array( true, false ), array( isset( $now()['unseen'] ), $F::repaired( 'hacked', 'hacked-google', $mark )['ok'] ) );

	// In the same round as the button it was found again.
	$F::repaired( 'hacked', 'hacked-google', $F::mark( $now() ) );
	$back();
	$later();
	same( 'close: found again in the very next look', array( array( array( 'hacked-google' ), array() ), 3 ), array( $round( $google ), count( $news( 'hacked-google' ) ) ) );

	// Something else has its name now.
	$later();
	$round( array( 'title' => 'It could not be asked' ) + $google + array( 'calm' => true ) );
	same( 'close: a sign with something else under its name', array( true, true, false ), array( isset( $now()['other'] ), $F::repaired( 'hacked', 'hacked-google', $F::mark( $now() ) )['ok'], $R::is_sign( $now() ) ) );

	// By an administrator that nobody knows.
	$back();
	$round( $google );
	$round( $never );
	login_as( 5 );
	same( 'close: by a stranger it is urgent', array( true, 'urgent' ), array( $F::repaired( 'hacked', 'hacked-google', $F::mark( $now() ) )['ok'], GuardNgin_Events::all( 0, 1 )[0]['status'] ) );
	login_as( 0 );
	foreach ( array( $R::RESULTS, $R::HISTORY, GuardNgin_Events::OPTION, 'guardngin_settings' ) as $name ) {
		delete_option( $name );
	}
} );

group( 'truth: not solved, only not seen', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$at   = array( 'step' => 'logs', 'time' => time() );
	$todo = array( $t::item( 'errors-php', 'ask', 'Something to do' ) + $at );
	$keep = new ReflectionMethod( $R, 'keep' );
	PHP_VERSION_ID < 80100 && $keep->setAccessible( true );
	// Two parts of one module in a round, as in the night.
	$look = static function ( $items ) use ( $R, $keep ) {
		foreach ( array( 1, 2 ) as $part ) {
			$keep->invoke( null, 'errors', array( 'time' => time(), 'seconds' => 1, 'items' => $items ) );
		}
		$R::finish( 'daily' );
		$all = get_option( $R::HISTORY );
		return end( $all )['solved'];
	};
	delete_option( $R::RESULTS );
	delete_option( $R::HISTORY );
	$look( $todo );
	same( 'solved: not when the check stopped', array(), $look( array( $t::item( 'errors-not-finished-0', 'ask', 'x' ) + $at ) ) );
	same( 'solved: said once', false, isset( get_option( $R::RESULTS )['errors']['lost'] ) );
	$look( $todo );
	same( 'solved: after a look', array( 'Something to do' ), $look( array() ) );
	// Since 1.4.0 some points are only information. Nothing was solved then.
	$look( $todo );
	same( 'solved: not when the same words are only information now', array(), $look( array( $t::item( 'errors-php', 'info', 'Something to do' ) + $at ) ) );
	$look( $todo );
	same( 'solved: other words are an answer', array( 'Something to do' ), $look( array( $t::item( 'errors-php', 'info', 'Nothing in the log' ) + $at ) ) );
	delete_option( $R::RESULTS );
	delete_option( $R::HISTORY );
} );

group( 'truth: the next night tries again', static function () {
	$R    = 'GuardNgin_Runner';
	$t    = 'GuardNgin_Tools';
	$list = $R::parts( 'daily' );
	$item = static function ( $id, $step, $more = array() ) use ( $t ) {
		return $more + $t::item( $id, 'info', 'x could not be read' ) + array( 'unknown' => 'try', 'step' => $step, 'time' => time(), 'since' => time() );
	};
	$have = static function ( ...$items ) use ( $R ) {
		$all = array();
		foreach ( $items as $i ) {
			$all[ explode( '-', $i['id'] )[0] ][] = $i;
		}
		update_option( $R::RESULTS, array_map( static function ( $list ) {
			return array( 'time' => time(), 'seconds' => 1, 'items' => $list );
		}, $all ) );
		return $R::parts( 'daily' );
	};
	same( 'again: the step of the complete round, at the end', array_merge( $list, array( 'security:website', 'files:core' ) ), $have( $item( 'files-core', 'core' ), $item( 'security-ssl', 'website' ), $item( 'security-admins', 'users' ) ) );
	same( 'again: not what nobody can look at', $list, $have( $item( 'files-plugins-unknown', 'plugins', array( 'unknown' => 'never' ) ) ) );
	same( 'again: after a week a person knows it', $list, $have( $item( 'files-core', 'core', array( 'since' => time() - 8 * DAY_IN_SECONDS ) ) ) );
	$hack = array( 'id' => 'hacked-database', 'since' => time() - 3 * DAY_IN_SECONDS ) + $item( 'hacked-database', 'database' );
	same( 'again: a sign of a break-in is for a person after two days, but the nights go on', array_merge( $list, array( 'hacked:database' ) ), $have( $hack ) );
	same( 'again: a sign that nobody could look at', array_merge( $list, array( 'files:core' ) ), $have( array( 'unseen' => time() ) + $t::item( 'files-core-changed', 'ask', 'x' ) + array( 'step' => 'core' ) ) );
	same( 'again: the complete round stays as it is', array_keys( $R::modules() ), $R::parts( 'weekly' ) );
	delete_option( $R::RESULTS );
} );

/**
 * Title and line at the top, the number in the ring, how many areas are good, and what stands beside "All areas".
 *
 * @param string $html Dashboard.
 * @return array
 */
function gn_top( $html ) {
	preg_match( '~<div class="gn-ring".*?</svg><span>(.*?)</span></div>.*?<h1[^>]*>(.*?)</h1><p>(.*?)</p>~s', $html, $m );
	// When the next check is, depends on the timer of the test. test-look.php looks at that.
	$m[3] = preg_replace( '~ (?:Next check: [^.]*|The next check [^.]*?(?:\. Load this page again)?)\.(?= |$)~', '', $m[3] );
	$good = preg_match_all( '~<span>Good</span></span></summary>~', $html );
	$was  = preg_match_all( '~<span>Was good</span></span></summary>~', $html );
	$note = preg_match( '~<h2>All areas</h2><p class="gn-note">(.*?)</p>~', $html, $a ) ? $a[1] : '';
	return array( 'title' => html_entity_decode( $m[2] ), 'line' => html_entity_decode( preg_replace( '~ at \d\d:\d\d~', '', $m[3] ) ), 'ring' => preg_match( '~<svg class="gn-(\w+)"~', $m[1], $is ) ? $is[1] : $m[1], 'areas' => $good . ' of ' . substr_count( $html, 'class="gn-area"' ) . ( $was ? ', ' . $was . ' before' : '' ), 'note' => $note );
}

/**
 * Kind and word of an area in the table.
 *
 * @param string $html   Dashboard.
 * @param string $module Module.
 * @return array
 */
function gn_area( $html, $module ) {
	return preg_match( '~data-key="area-' . $module . '".*?<span class="gn-is gn-is-(\w+)"><svg.*?</svg><span>(.*?)</span>~s', $html, $m ) ? array( $m[1], $m[2] ) : array();
}

/**
 * An item that could not be checked.
 *
 * @param string $id     Id.
 * @param string $title  Title.
 * @param int    $days   For how many days.
 * @param string $status Status.
 * @param string $kind   try or never.
 * @return array
 */
function gn_gap( $id, $title, $days = 0, $status = 'info', $kind = 'try' ) {
	return GuardNgin_Tools::item( $id, $status, $title, 'The reason.' ) + array( 'unknown' => $kind ) + ( 'try' === $kind ? array( 'since' => time() - $days * DAY_IN_SECONDS - 60 ) : array() );
}

group( 'truth: a part could not be checked', static function () {
	$keep = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : array();
	unset( $GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] );
	$core = gn_gap( 'files-core', 'WordPress files could not be compared' );
	$html = gn_board( $core );
	same( 'gap: nothing to do is not "All caught up!"', array( 'title' => 'Nothing to do', 'line' => '1 part could not be checked. GuardNgin tries again with the next check. Last check today.', 'ring' => 'ic', 'areas' => ( GN_N - 1 ) . ' of ' . GN_N ), array_diff_key( gn_top( $html ), array( 'note' => 1 ) ) );
	same( 'gap: the part says why', array( array( 'open', 'Partly checked' ), 1, 0 ), array( gn_area( $html, 'files' ), substr_count( $html, '<span>Not checked</span>' ), substr_count( $html, 'All caught up!' ) ) );
	$GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] = strtotime( gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS ) . ' 04:00 UTC' );
	same( 'gap: when it tries again', 1, preg_match( '~<p>1 part could not be checked\. GuardNgin tries again with the next check\. Last check today at \d\d:\d\d\. Next check: on ' . gmdate( 'l', $GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] ) . ' at 04:00\.</p>~', gn_board( $core ) ) );
	unset( $GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] );
	same( 'gap: two points in one part are one part', 0, strpos( gn_top( gn_board( gn_gap( 'email-spf', 'SPF could not be read' ), gn_gap( 'email-dkim', 'DKIM could not be read' ) ) )['line'], '1 part could not' ) );
	same( 'gap: two parts', 0, strpos( gn_top( gn_board( $core, gn_gap( 'email-dkim', 'DKIM could not be read' ) ) )['line'], '2 parts could not be checked.' ) );
	$who = gn_gap( 'security-admins', 'Administrators could not be read', 0, 'ask' ) + array( 'calm' => true );
	same( 'gap: no work for a person at first, whatever the check calls it', array( 'Nothing to do', array( 'open', 'Partly checked' ) ), array( gn_top( gn_board( $who ) )['title'], gn_area( gn_board( $who ), 'security' ) ) );
	same( 'gap: no sign of a break-in', array( 'good', 'Good' ), gn_area( gn_board( gn_gap( 'hacked-timers', 'x' ), $who ), 'files' ) );

	// Too long: now it is for a person.
	$html = gn_board( gn_gap( 'files-core', 'WordPress files could not be compared', 9 ) );
	same( 'stuck: work for somebody else, and never "All caught up!"', array( 'Nothing to do', array( 'This could not be checked for 9 days' ), array(), array() ), array( gn_top( $html )['title'], gn_titles( $html, 'note' ), gn_titles( $html, 'To do' ), gn_titles( $html, 'Needs you now' ) ) );
	same( 'stuck: it says what, and for whom it is', array( 1, 1, 1 ), array( substr_count( $html, 'WordPress files could not be compared. GuardNgin tried it again' ), substr_count( gn_top( $html )['line'], '1 part could not be checked.' ), substr_count( gn_above( $html ), 'data-item="files-core"' ) ) );
	$html = gn_board( gn_gap( 'files-core', 'x', 9 ), gn_gap( 'security-ssl', 'y', 20 ), gn_gap( 'php-values', 'z', 1 ) );
	same( 'stuck: several are one line', array( 'Nothing to do', array( '2 points could not be checked for more than a week' ), 1 ), array( gn_top( $html )['title'], gn_titles( $html, 'note' ), substr_count( $html, '<p>Security and Files. ' ) ) );
	// The break-in check is never a quiet line, and the other points stay one.
	$html = gn_board( gn_gap( 'files-core', 'x', 9 ), gn_gap( 'hacked-timers', 'y', 3 ) );
	same( 'stuck: a break-in check that cannot look is a thing to do', array( '1 thing to do', array( 'This could not be checked for 3 days' ), array( 'This could not be checked for 9 days' ), 1 ), array( gn_top( $html )['title'], gn_titles( $html, 'To do' ), gn_titles( $html, 'note' ), substr_count( $html, 'Press <b>Need help?</b> and write' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-core' ) ) );
	$html = gn_board( gn_gap( 'files-core', 'x', 9 ) );
	same( 'stuck: ignored is said', array( 'Nothing to do', 1, array( 'open', '1 ignored' ), 1 ), array( gn_top( $html )['title'], substr_count( gn_top( $html )['line'], '1 point in Files is ignored.' ), gn_area( $html, 'files' ), substr_count( $html, 'Look at this again' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );

	// Nobody can check it here.
	$n    = static function ( ...$x ) {
		return gn_gap( $x[0], $x[1], 0, 'info', 'never' );
	};
	$html = gn_board( $n( 'files-plugins-unknown', 'Plugins that cannot be compared: 4' ) );
	same( 'never: all fine, and it is said openly', array( 'title' => 'All caught up!', 'line' => 'Last check today.', 'ring' => 'face', 'areas' => ( GN_N - 1 ) . ' of ' . GN_N, 'note' => '' ), gn_top( $html ) );
	same( 'never: also in its part', array( array( 'good', 'Good, 1 not checked' ), 1, 1 ), array( gn_area( $html, 'files' ), substr_count( $html, '<span>Not checked</span>' ), preg_match( '~<p class="gn-about-area">Checked [^<]* 4 plugins cannot be compared with the original\.</p>~', $html ) ) );
	$html = gn_board( $n( 'files-plugins-unknown', 'Plugins that cannot be compared: 1' ), $n( 'files-a', 'A is not known' ), $n( 'files-b', 'B is not known' ), $n( 'files-c', 'C is not known' ), $n( 'updates-unknown', 'No update information: 2' ) );
	same( 'never: not a long list', array( array( 'good', 'Good, 4 not checked' ), array( 'good', 'Good, 1 not checked' ), 1 ), array( gn_area( $html, 'files' ), gn_area( $html, 'updates' ), preg_match( '~ 1 plugin cannot be compared with the original\. A is not known\. 2 more points cannot be checked here\.</p>~', $html ) ) );
	$html = gn_board( gn_gap( 'hacked-google', 'It could not be checked whether Google gets the same page', 0, 'ask', 'never' ) );
	same( 'never: a question stays a question', array( '1 thing to do', array( 'GuardNgin cannot see what Google sees' ) ), array( gn_top( $html )['title'], gn_titles( $html, 'To do' ) ) );
	$GLOBALS['cron'] = $keep;
} );

group( 'truth: an old sign in its row', static function () {
	$t    = 'GuardNgin_Tools';
	$time = strtotime( wp_date( 'Y-m-d', time() - 20 * DAY_IN_SECONDS ) . ' 12:00 UTC' );
	$sign = array( 'time' => $time ) + $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2', 'a.php, b.php' );
	$row  = static function ( ...$items ) {
		return preg_match( '~Needs you now: </span>.*?</b>\s*<span>(.*?)</span>~s', gn_board( ...$items ), $m ) ? html_entity_decode( $m[1] ) : '';
	};
	$old  = 'Seen on ' . wp_date( 'j F', $time ) . '. GuardNgin could not look again since.';
	same( 'old sign: a fresh one says nothing of that', false, strpos( $row( $sign ), 'Seen on' ) );
	same( 'old sign: since when', 0, strpos( $row( $sign + array( 'unseen' => $time + 9 ) ), $old . ' ' ) );
	$html = gn_board( $sign + array( 'unseen' => $time + 9 ) );
	same( 'old sign: said once, still urgent, and it has "Ignore" as before', array( 1, '1 thing to do', substr_count( gn_board( $sign ), 'data-do="ignore"' ) ), array( substr_count( gn_above( $html ), 'could not look again since' ), gn_top( $html )['title'], substr_count( $html, 'data-do="ignore"' ) ) );
	same( 'old sign: a day of another year has its year', 0, strpos( $row( array( 'time' => $time - 400 * DAY_IN_SECONDS ) + $sign + array( 'unseen' => $time ) ), 'Seen on ' . wp_date( 'j F Y', $time - 400 * DAY_IN_SECONDS ) . '. ' ) );
	same( 'old sign: something else has its name now', 0, strpos( $row( $sign + array( 'other' => 'Look at the files once' ) ), 'Seen on ' . wp_date( 'j F', $time ) . '. The last check found something else here: Look at the files once. ' ) );
	// Two of them under one title: each one for itself.
	$two = array( array( 'time' => $time, 'unseen' => $time ) + $t::item( 'security-admins', 'ask', 'Unknown administrators: 1' ), $t::item( 'watch-admin-new', 'ask', 'New administrator: x' ) );
	same( 'old sign: only for the one that is old', array( 1, 1, false ), array( substr_count( gn_above( gn_board( ...$two ) ), '<p>' . $old . '</p>' ), count( gn_titles( gn_board( ...$two ), 'Needs you now' ) ), strpos( $row( ...$two ), 'Seen on' ) ) );
	// An ignored sign stays ignored, and is never forgotten.
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-core-changed' ) ) );
	same( 'old sign: ignored', '1 sign of a break-in was ignored', gn_top( gn_board( $sign + array( 'unseen' => $time ) ) )['title'] );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	// The signs wait two days, and then the row says two days.
	$n = static function ( ...$items ) {
		return gn_titles( gn_board( ...$items ), 'To do' );
	};
	same( 'old sign: nobody could look for two days', array( 'This could not be checked for 3 days' ), $n( gn_gap( 'hacked-not-compared', 'x', 3 ) ) );
	same( 'old sign: two of them', array( '2 points could not be checked for 2 days or more' ), $n( gn_gap( 'hacked-not-compared', 'x', 3 ), gn_gap( 'hacked-timers', 'y', 9 ) ) );
	same( 'old sign: other points wait a week', array(), $n( gn_gap( 'files-core', 'x', 3 ) ) );
} );

group( 'truth: the button "It is repaired"', static function () {
	$t    = 'GuardNgin_Tools';
	$F    = 'GuardNgin_Fixes';
	$time = time() - 20 * DAY_IN_SECONDS;
	$sign = array( 'time' => $time ) + $t::item( 'hacked-google', 'ask', 'Google sees another page than you' );
	$old  = $sign + array( 'unseen' => $time );
	$say  = 'data-do="repaired" data-item="' . $F::mark( $sign ) . '" data-key="hacked-google" data-module="hacked" data-ask="Did somebody look at this?"';
	$n    = static function ( $html ) use ( $say ) {
		return array( substr_count( $html, 'data-do="repaired"' ), substr_count( $html, $say ), substr_count( $html, 'It is repaired' ) );
	};
	same( 'button: not for a sign that is there now', array( 0, 0, 0 ), $n( gn_board( $sign ) ) );
	same( 'button: for one that nobody could look at again', array( 1, 1, 1 ), $n( gn_above( gn_board( $old ) ) ) );
	same( 'button: also when something else has its name', array( 1, 1, 1 ), $n( gn_above( gn_board( $sign + array( 'other' => 'x' ) ) ) ) );
	same( 'button: it is open to see, not under Details', 0, preg_match( '~<details class="gn-more".*It is repaired~s', gn_above( gn_board( $old ) ) ) );
	$two = gn_board( $old, array( 'time' => $time, 'unseen' => $time ) + $t::item( 'security-admins', 'ask', 'Unknown administrators: 1' ), array( 'time' => $time, 'unseen' => $time ) + $t::item( 'watch-admin-new', 'ask', 'New administrator: x' ) );
	same( 'button: one for each sign', array( 3, 1, 3 ), $n( gn_above( $two ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'hacked-google' ) ) );
	same( 'button: an ignored sign can be closed too', array( 1, 1, 1 ), $n( gn_board( $old ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'button: the page looks again after it, also when the point says it already (lane kill)', 2, substr_count( $js, "'repaired' === what" ) );
	same( 'button: the server knows it', true, method_exists( 'GuardNgin_Admin', 'ajax_repaired' ) );
} );

group( 'truth: after an update of GuardNgin', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$S    = 'GuardNgin_Schedule';
	$keep = isset( $GLOBALS['cron'] ) ? $GLOBALS['cron'] : array();
	unset( $GLOBALS['cron'][ $S::HOOK ] );
	$was = static function ( ...$versions ) use ( $R ) {
		$all = get_option( $R::RESULTS );
		foreach ( array_keys( $all ) as $n => $id ) {
			unset( $all[ $id ]['version'] );
			if ( isset( $versions[ $n ] ) ) {
				$all[ $id ]['version'] = $versions[ $n ];
			}
		}
		update_option( $R::RESULTS, $all );
		return GuardNgin_Board::board();
	};
	$say = 'GuardNgin was updated. The complete check comes with the next check. ';
	update_option( $S::LAST, array( 'weekly' => 5, 'again' => 1 ) );
	gn_board();
	$html = $was();
	same( 'update: not "All caught up!"', array( 'Nothing to do', $say . 'Last check today.', 'ic', 0 ), array( gn_top( $html )['title'], gn_top( $html )['line'], gn_top( $html )['ring'], substr_count( $html, 'All caught up!' ) + substr_count( $html, '<span>Good</span></span></summary>' ) ) );
	same( 'update: the table says it too', array( '0 of ' . GN_N . ', ' . GN_N . ' before', 'From before the update of GuardNgin.' ), array( gn_top( $html )['areas'], gn_top( $html )['note'] ) );
	same( 'update: one part is new already, the others not', 'Nothing to do', gn_top( $was( GUARDNGIN_VERSION ) )['title'] );
	same( 'update: another version', 'Nothing to do', gn_top( $was( ...array_fill( 0, GN_N, '1.0.0' ) ) )['title'] );
	$less = static function ( $version ) use ( $R ) {
		$all = get_option( $R::RESULTS );
		unset( $all['vault'] );
		foreach ( array_keys( $all ) as $id ) {
			$all[ $id ]['version'] = $version;
		}
		update_option( $R::RESULTS, $all );
		$html = GuardNgin_Board::board();
		return array( gn_top( $html )['title'], gn_top( $html )['areas'], gn_titles( $html, 'To do' ) );
	};
	same( 'update: a new part has no result yet, and that is no thing to do', array( 'Nothing to do', '0 of ' . GN_N . ', ' . ( GN_N - 1 ) . ' before', array() ), $less( '1.0.0' ) );
	same( 'update: the others are new, this one is still to come', array( 'Nothing to do', ( GN_N - 1 ) . ' of ' . GN_N, array() ), $less( GUARDNGIN_VERSION ) );
	same( 'update: and that is said', $say . 'Last check today.', gn_top( GuardNgin_Board::board() )['line'] );
	gn_board();
	same( 'update: all are new', array( 'All caught up!', 'Last check today.' ), array_values( array_intersect_key( gn_top( $was( ...array_fill( 0, GN_N, GUARDNGIN_VERSION ) ) ), array( 'title' => 1, 'line' => 1 ) ) ) );
	gn_board( $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: 2' ) );
	same( 'update: urgent is said first', 'It is urgent. ' . $say . 'Last check today.', gn_top( $was() )['line'] );
	gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) );
	same( 'update: something to do stays the first thing, and the page says that more can come', array( '1 thing to do', $say . 'Last check today.' ), array( gn_top( $was() )['title'], gn_top( $was() )['line'] ) );
	$GLOBALS['cron'][ $S::HOOK ] = time() + 7 * MINUTE_IN_SECONDS;
	same( 'update: soon', 'GuardNgin was updated. The complete check comes in some minutes. Last check today.', gn_top( $was() )['line'] );
	// lane look156: while it works, the card says where it is, see test-card.php. These are about one that rests for some minutes.
	$rest = static function () use ( $R ) {
		update_option( $R::ROUND, array( 'on' => time() - $R::MOVES - 5 ) + get_option( $R::ROUND ) );
	};
	$R::begin( 'weekly' );
	$rest();
	same( 'update: while it runs', 'GuardNgin was updated. The complete check is still going on. Last check today.', gn_top( $was() )['line'] );
	delete_option( $R::ROUND );
	$R::begin( 'daily' );
	$rest();
	same( 'update: a short one is not the complete one', 'GuardNgin was updated. The complete check comes in some minutes. Last check today.', gn_top( $was() )['line'] );
	delete_option( $R::ROUND );
	unset( $GLOBALS['cron'][ $S::HOOK ] );
	// The complete round is over. A part that it did not do is not hidden behind the update.
	$S::ended( 'weekly' );
	gn_board();
	same( 'update: over, and one part was not done', array( '1 thing to do', ( GN_N - 1 ) . ' of ' . GN_N . ', 1 before', array( '1 check did not run' ) ), array( gn_top( $was( ...array_fill( 0, GN_N - 1, GUARDNGIN_VERSION ) ) )['title'], gn_top( GuardNgin_Board::board() )['areas'], gn_titles( GuardNgin_Board::board(), 'To do' ) ) );
	same( 'update: over, and no word of a check that is to come', 0, substr_count( GuardNgin_Board::board(), 'is updated. The complete check' ) + substr_count( GuardNgin_Board::board(), 'was updated. The complete check' ) );
	gn_board();
	same( 'update: without an update it did not run', array( '1 thing to do', ( GN_N - 1 ) . ' of ' . GN_N, array( '1 check did not run' ) ), $less( GUARDNGIN_VERSION ) );
	// The first complete round of a new website: no word of an update.
	$R::begin( 'weekly' );
	$rest();
	same( 'first round: the rest is still to come', array( 'Nothing to do', ( GN_N - 1 ) . ' of ' . GN_N, array() ), $less( GUARDNGIN_VERSION ) );
	same( 'first round: and that is said', 'The complete check is still going on. Last check today.', gn_top( GuardNgin_Board::board() )['line'] );
	update_option( $R::ROUND, array( 'started' => time() - 2 * DAY_IN_SECONDS ) + get_option( $R::ROUND ) );
	same( 'first round: one that stands still for a day hides nothing', array( '1 check did not run' ), gn_titles( GuardNgin_Board::board(), 'To do' ) );
	delete_option( $R::ROUND );
	delete_option( $S::LAST );
	// Only a complete check of a part makes its result new.
	update_option( $R::RESULTS, array( 'gap' => array( 'time' => time(), 'seconds' => 1, 'items' => array( $t::item( 'gap-list', 'ok', 'x' ) + array( 'step' => 'one' ) ) ) ) );
	GuardNgin_Check_Gap::$say = array( 'one' => array(), 'two' => array() );
	$R::slice( 'gap:two' );
	same( 'update: a part of a check is not enough', false, isset( get_option( $R::RESULTS )['gap']['version'] ) );
	$R::slice( 'gap' );
	same( 'update: a complete one is', GUARDNGIN_VERSION, get_option( $R::RESULTS )['gap']['version'] );
	$R::slice( 'gap:two' );
	same( 'update: and stays so', GUARDNGIN_VERSION, get_option( $R::RESULTS )['gap']['version'] );
	delete_option( $R::RESULTS );
	$R::slice( 'gap:two' );
	same( 'update: a part without a result before is not enough either', false, isset( get_option( $R::RESULTS )['gap']['version'] ) );
	delete_option( $R::RESULTS );
	$GLOBALS['cron'] = $keep;
} );

group( 'truth: an ignored urgent point', static function () {
	$t      = 'GuardNgin_Tools';
	$urgent = array(
		$t::item( 'updates-hole-plugin-some-gallery-2-1', 'ask', 'Known security hole: Some Gallery 2.0' ),
		$t::item( 'files-open-copies', 'ask', 'Old backups that anybody can download: 1' ),
		$t::item( 'forms-test-9', 'ask', 'Form "Contact": the test failed (mail_failed)' ),
		$t::item( 'security-home-page', 'ask', 'The home page does not open' ),
	);
	foreach ( $urgent as $i ) {
		GuardNgin_Settings::save( array( 'ignored' => array( $i['id'], 'content-links' ) ) );
		$top = gn_top( gn_board( $i ) );
		same( 'ignored: ' . $i['id'], array( '1 urgent point was ignored', '1' ), array( $top['title'], $top['ring'] ) );
	}
	GuardNgin_Settings::save( array( 'ignored' => array_merge( array_column( $urgent, 'id' ), array( 'files-uploads-php', 'content-links' ) ) ) );
	same( 'ignored: several', '4 urgent points were ignored', gn_top( gn_board( ...$urgent ) )['title'] );
	$top = gn_top( gn_board( $urgent[0], $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) ) );
	same( 'ignored: a sign first, and the other one is said', array( '1 sign of a break-in was ignored', '1 more urgent point was ignored. Last check today.', '2' ), array( $top['title'], $top['line'], $top['ring'] ) );
	same( 'ignored: a calm one is said without alarm', array( 'All caught up!', 'Last check today. 1 point in Content is ignored.', 'face' ), array_values( array_intersect_key( gn_top( gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ) ), array( 'title' => 1, 'line' => 1, 'ring' => 1 ) ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
} );

group( 'truth: old results', static function () {
	$old = static function ( $days, $only = null, $part = 0 ) {
		gn_board();
		$all = get_option( GuardNgin_Runner::RESULTS );
		foreach ( $all as $id => $r ) {
			if ( ! $only || in_array( $id, $only, true ) ) {
				$all[ $id ]['time'] = time() - $days * DAY_IN_SECONDS - 60;
				if ( $part ) {
					$all[ $id ]['part'] = time() - $part * DAY_IN_SECONDS;
				}
			}
		}
		update_option( GuardNgin_Runner::RESULTS, $all );
		return GuardNgin_Board::board();
	};
	$html = $old( 90 );
	same( 'old: one thing to do', array( '1 thing to do', array( 'GuardNgin has not checked this website for 90 days' ), '0 of ' . GN_N ), array( gn_top( $html )['title'], gn_titles( $html, 'To do' ), gn_top( $html )['areas'] ) );
	same( 'old: no check mark in the table', array( GN_N, 0 ), array( substr_count( $html, 'class="gn-is gn-is-open"' ), preg_match( '~<summary>(?:(?!</summary>).)*gn-is-good~s', $html ) ) );
	same( 'old: "Last check" once', 1, substr_count( $html, 'Last check' ) );
	same( 'old: each part says it', array( 'open', 'Not checked for 90 days' ), gn_area( $html, 'php' ) );
	same( 'old: a week is normal', 'All caught up!', gn_top( $old( 7 ) )['title'] );
	$html = $old( 12, array( 'content', 'speed' ) );
	same( 'old: only some parts', array( array( '2 parts were not checked for more than a week' ), ( GN_N - 2 ) . ' of ' . GN_N, 1 ), array( gn_titles( $html, 'To do' ), gn_top( $html )['areas'], substr_count( $html, 'Last check' ) ) );
	same( 'old: only the important points every night', array( 'All 17 parts' => false, 'titles' => array( GN_N . ' parts were not checked for more than a week' ) ), array( 'All 17 parts' => strpos( $old( 12, null, 1 ), 'has not checked this website' ), 'titles' => gn_titles( $old( 12, null, 1 ), 'To do' ) ) );
} );

group( 'truth: a round that did not finish', static function () {
	$R = 'GuardNgin_Runner';
	update_option( $R::HISTORY, array() );
	gn_board();
	$all = get_option( $R::RESULTS );
	$all['email']['time'] = $all['forms']['time'] = time() - 3 * DAY_IN_SECONDS;
	update_option( $R::RESULTS, $all );
	$R::finish( '', array( 'email', 'forms' ) );
	$html = GuardNgin_Board::board();
	same( 'stopped: it stays, with the names', array( array( '2 checks did not finish' ), 1, ( GN_N - 2 ) . ' of ' . GN_N, array( 'open', 'Not finished' ) ), array( gn_titles( $html, 'To do' ), substr_count( $html, '<span>Email records and Forms. ' ), gn_top( $html )['areas'], gn_area( $html, 'forms' ) ) );
	same( 'stopped: the page knows which round it is', 1, substr_count( $html, 'data-round="' . $R::history()[0]['time'] . '"' ) );
	$R::finish( 'daily' );
	same( 'stopped: the short round of the night does not end it', array( '2 checks did not finish' ), gn_titles( GuardNgin_Board::board(), 'To do' ) );
	$all['email']['time'] = time() + 1;
	update_option( $R::RESULTS, $all );
	same( 'stopped: a check of its own does', array( '1 check did not finish' ), gn_titles( GuardNgin_Board::board(), 'To do' ) );
	$R::finish( '' );
	same( 'stopped: the next round ends it', 'All caught up!', gn_top( GuardNgin_Board::board() )['title'] );
	unset( $all['forms'] );
	update_option( $R::RESULTS, $all );
	$R::finish( '', array( 'forms' ) );
	$html = GuardNgin_Board::board();
	same( 'stopped: never checked is said once, with its name', array( array( '1 check did not run' ), 1 ), array( gn_titles( $html, 'To do' ), substr_count( $html, '<span>Forms. ' ) ) );
	ob_start();
	include GUARDNGIN_DIR . 'admin/tab-history.php';
	same( 'stopped: History says it too', 1, substr_count( ob_get_clean(), '<b><span class="screen-reader-text">Checks: </span>Check: nothing found</b> <span>Did not finish: Forms.</span>' ) );
	update_option( $R::HISTORY, array() );
	delete_option( $R::RESULTS );
} );

group( 'truth: words on every line, names on every button', static function () {
	$t = 'GuardNgin_Tools';
	GuardNgin_Settings::save( array( 'ignored' => array( 'content-old' ) ) );
	$html = gn_board(
		$t::item( 'content-links', 'ask', 'Broken pages or links: 11' ),
		$t::item( 'content-old', 'ask', 'Old things: 1' ),
		$t::item( 'php-version', 'info', 'PHP 8.3' ),
		$t::item( 'php-modules', 'ok', 'All there' ),
		$t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ),
		$t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' ),
		gn_gap( 'files-core', 'WordPress files could not be compared' )
	);
	$areas = explode( '<h2>All areas</h2>', $html )[1];
	preg_match_all( '~<li class="gn-line-\w+"><span class="gn-is[^>]*>(?:<svg.*?</svg>)?<span>(.*?)</span>~', $areas, $m );
	$tags = $m[1];
	sort( $tags );
	same( 'words: every line has one', array( array( 'Good', 'GuardNgin is on it', 'Ignored', 'Info', 'Needs you now', 'Not checked', 'To do' ), substr_count( $areas, '<li class="gn-line-' ) ), array( $tags, count( $tags ) ) );
	// What a screen reader says for each button of the page.
	$page = gn_board(
		$t::item( 'content-links', 'ask', 'Broken pages or links: 11' ),
		$t::item( 'content-shown', 'ask', 'Visitors see a missing file: 3' ),
		$t::item( 'files-htaccess', 'ask', 'uploads/.htaccess could not be put back after a test' ),
		$t::item( 'files-owner', 'ask', 'Files with another owner: 3' ),
		$t::item( 'forms-test-9', 'ask', 'Form "Contact": the test failed (mail_failed)' ) + array( 'form' => 9 ),
		$t::item( 'forms-test-8', 'ask', 'Form "Order": the test failed (mail_failed)' ) + array( 'form' => 8 )
	);
	// A point has its buttons above and in the panel of its area. A closed row is for nobody, so in each of the two they are once.
	foreach ( array( gn_above( $page ), substr( $page, strlen( gn_above( $page ) ) ) ) as $where => $part ) {
		preg_match_all( '~<button[^>]*>(.*?)</button>~s', $part, $m );
		$names = array_map( 'strip_tags', $m[1] );
		same( "words: no two buttons with the same name, $where", array(), array_keys( array_filter( array_count_values( $names ), static function ( $n ) {
			return $n > 1;
		} ) ) );
		same( "words: the name of the part behind it, $where", array( $where, 1 ), array( count( array_keys( $names, 'Check this area: PHP', true ) ), count( preg_grep( '~^Send test: Form (&quot;|")Order~', $names ) ) ) );
	}
	same( 'words: the progress is a live region', 1, substr_count( $html, '<p id="gn-progress" role="status" aria-live="polite"></p>' ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
} );

group( 'truth: administrators', static function () {
	$t = 'GuardNgin_Tools';
	$html = gn_board( $t::item( 'security-admins', 'ask', 'Administrators: 2, not confirmed yet', 'ada, bob.' ) + array( 'calm' => true ) );
	$step = explode( '</ol>', explode( '<ol class="gn-steps">', $html )[1] )[0];
	same( 'admins: the steps say what to do', array( 1, 1, 1 ), array( substr_count( $step, 'Look at each name below.' ), substr_count( $step, '<b>I know this person</b>' ), substr_count( $step, 'Do not press that name. Press <b>Need help?</b> and tell us.' ) ) );
	same( 'admins: the buttons are there at once, and only once', array( count( GuardNgin_Fixes::strangers() ), count( GuardNgin_Fixes::strangers() ), 0 ), array( substr_count( $step, 'data-do="know"' ), substr_count( gn_above( $html ), 'data-do="know"' ), substr_count( $html, 'data-do="ignore"' ) ) );
	$html = gn_board( $t::item( 'security-admins', 'ask', 'Confirm every administrator again: 2', 'ada, bob.' ) );
	same( 'admins: again', array( array( 'Say again who may manage this website' ), 1 ), array( gn_titles( $html, 'Needs you now' ), substr_count( $html, 'Change nothing and delete nothing.' ) ) );
} );

group( 'truth: words that say no more than the check', static function () {
	$t    = 'GuardNgin_Tools';
	$rows = array(
		array( 'settings-address', 'Site address: http://a.test', 'Both addresses are the same, but they do not start with https.', 'The website has no lock in the browser', false, 'To do' ),
		array( 'settings-address', 'Site address: https://a.test', 'WordPress address: https://a.test/wp. Both should be the same and start with https.', 'The two addresses of the website do not match', false, 'To do' ),
		array( 'updates-itself', 'GuardNgin could not update itself', '', 'GuardNgin is not the newest version', false ),
		array( 'updates-itself', 'GuardNgin cannot update itself', '', 'GuardNgin cannot update itself here', false ),
		array( 'updates-itself', 'GuardNgin did not update itself', '', 'GuardNgin did not update itself', false ),
		array( 'updates-itself', 'GuardNgin cannot look for new versions', '', 'GuardNgin cannot see if there is a new version', false ),
		array( 'cache-works', 'WP Rocket is not active', '', 'GuardNgin does not see a cache on this website', false ),
		array( 'cache-works', 'WP Rocket is active, but its cache does not work', '', 'The website is slower than it should be', false ),
		array( 'security-plugin', 'This website has no security plugin', '', 'This website has no security plugin', false, 'To do' ), // lane standard: other words.
		array( 'security-plugin', 'Another security plugin is on: Wordfence', '', 'Another security plugin is on', false, 'To do' ),
		array( 'pictures-rule', 'The rule for WebP copies needs its newer lines', '', 'The rule for the small images can be better', false ),
		array( 'forms-page-9', 'Form "Contact": the form is not on the page', '', 'A contact form is not on its page', false, 'To do' ),
		array( 'forms-page-9', 'Form "Contact": the page answers 500', '', 'The page with a contact form does not open', false, 'To do' ),
		array( 'forms-page-9', 'Form "Contact": its script is missing on the page', '', 'A contact form may not work on its page', false, 'To do' ),
		array( 'updates-itself', 'WordPress took the new version of GuardNgin back', '', 'GuardNgin is not the newest version', false ),
		array( 'email-spf', 'SPF: no record', '', 'The domain does not say correctly who may send its emails', false, 'To do' ),
		array( 'email-dkim', 'DKIM: no key found', '', 'GuardNgin does not see a signature for your emails', false ),
		array( 'email-dmarc', 'DMARC: no record', '', 'The domain does not say what to do with false emails', false ),
		array( 'settings-admin-email', 'The administration email has the domain of this website, and the address for the form tests too', '', 'Nobody has checked who gets the messages of WordPress', false, 'To do' ),
		array( 'pictures-cdn', 'New pictures get no WebP copy: a cache or CDN in front could mix up the two kinds', '', 'New images get no small copy', false ),
		array( 'security-ssl', 'SSL is valid for -3 days', '', 'The certificate of the website has ended', true ),
		array( 'security-ssl', 'SSL is valid for 0 days', '', 'The certificate of the website ends today', true ),
		array( 'security-ssl', 'SSL is valid for 9 days', '', 'The lock in the browser ends in 9 days', false ),
		array( 'security-ssl', 'SSL is valid for 1 days', '', 'The lock in the browser ends in 1 day', false ),
	);
	foreach ( $rows as $x ) {
		same( "exact: $x[1] $x[2]", array( $x[3] ), gn_titles( gn_board( $t::item( $x[0], 'ask', $x[1], $x[2] ) ), $x[4] ? 'Needs you now' : ( $x[5] ?? 'note' ) ) );
	}
	// Something with which nobody can do anything is no thing to do.
	$html = gn_board( $t::item( 'settings-permalinks', 'info', 'Permalinks: /%year%/%postname%/' ), $t::item( 'php-version', 'info', 'PHP 8.6.1 is newer than the recommended version' ) );
	same( 'exact: information is no work', array( 'All caught up!', 1, 1 ), array( gn_top( $html )['title'], substr_count( $html, 'Permalinks: /%year%/%postname%/' ), substr_count( $html, 'PHP 8.6.1 is newer than the recommended version' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'settings-permalinks', 'php-version' ) ) );
	same( 'exact: information that was ignored before is not said', array( 'All caught up!', 'Last check today.' ), array_slice( array_values( gn_top( gn_board( $t::item( 'settings-permalinks', 'info', 'Permalinks: plain' ), $t::item( 'php-version', 'info', 'x' ) ) ) ), 0, 2 ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	foreach ( array( array( '/%postname%/', 'ok' ), array( '/%year%/%postname%/', 'info' ), array( '', 'info' ) ) as list( $form, $status ) ) {
		same( "exact: page addresses $form", $status, GuardNgin_Check_Settings::judge_form( $form )['status'] );
	}
	same( 'exact: no https in two places is one point', array( 'The website has no lock in the browser' ), gn_titles( gn_board( $t::item( 'settings-address', 'ask', $rows[0][1], $rows[0][2] ), $t::item( 'security-ssl', 'ask', 'The site address is not https' ) ), 'To do' ) );
} );

group( 'truth: odd things in the results', static function () {
	$seen = array();
	set_error_handler( static function ( $no, $text ) use ( &$seen ) {
		$seen[] = $text;
		return true;
	} );
	$t    = 'GuardNgin_Tools';
	$html = gn_board(
		$t::item( 'content-links', 'fix', 'Broken pages or links: 11', '', 'fix-of-tomorrow' ),
		array( 'fixes' => array( 'other-fix' ) ) + $t::item( 'house-emoji', 'fix', 'Emoji script: on', '', 'comments-off' ),
		$t::item( 'php-version', 'odd', 'PHP 9' ),
		$t::item( 'files-x', '', 'x', '', 'gone-fix' )
	);
	gn_board( $t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'gone-fix' ) );
	restore_error_handler();
	same( 'odd: no PHP warning', array(), $seen );
	same( 'odd: a fix that nobody knows has no button', array( 0, 1 ), array( preg_match( '~fix-of-tomorrow|other-fix~', $html ), count( array_keys( gn_titles( $html, 'To do' ), '11 links lead nowhere', true ) ) ) );
	same( 'odd: a status that nobody knows is not fine', array( array( 'open', 'Partly checked' ), array( 'open', 'Partly checked' ) ), array( gn_area( $html, 'php' ), gn_area( $html, 'files' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'truth: the page tells what did not finish, and only a click counts', static function () {
	$R = 'GuardNgin_Runner';
	update_option( $R::HISTORY, array() );
	gn_board();
	page_asks( 'finish', array( 'left' => 'forms,<b>,email,nothing' ) );
	same( 'finish: only modules that exist', array( 'email', 'forms' ), $R::history()[0]['left'] );
	page_asks( 'finish' );
	same( 'finish: everything finished', array( 2, array() ), array( count( $R::history() ), $R::history()[1]['left'] ) );
	$was = $_SERVER['REQUEST_METHOD'];
	foreach ( array( 'GET', 'HEAD', 'post', null ) as $method ) {
		$_SERVER['REQUEST_METHOD'] = $method;
		same( 'post: not with ' . var_export( $method, true ), array( false, 2 ), array( page_asks( 'finish' )[0], count( $R::history() ) ) );
	}
	unset( $_SERVER['REQUEST_METHOD'] );
	same( 'post: not without a method', false, page_asks( 'finish' )[0] );
	$_SERVER['REQUEST_METHOD'] = $was;
	same( 'post: works', array( true, 3 ), array( page_asks( 'finish' )[0], count( $R::history() ) ) );
	isset( GuardNgin_UI::pages()['dashboard'] ) || GuardNgin_Admin::init();
	ob_start();
	GuardNgin_Admin::page();
	same( 'page: a sentence without JavaScript', 1, preg_match( '~<noscript><div class="gn-card gn-empty"><p>The buttons on this page need JavaScript\.~', ob_get_clean() ) );
	// The server could not write the end down: the browser says it, and the title is no "All caught up!".
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'page: a lost end is no good news', array( 1, 1, 1 ), array( preg_match( '~remember\( true \);\s+recall\(\);~', $js ), preg_match( "~classList\.toggle\( 'gn-doubt', is \)~", $js ), preg_match( "~ring\.innerHTML = gn\.clock;\s+board\.querySelector\( 'h1' \)\.textContent = 'Please check again'~", $js ) ) );
	same( 'page: in short words, without the answer of the server', array( 1, 0 ), array( substr_count( $js, "say( 'The last check stopped early. What you see is from the check before.' )" ), preg_match( '~remember\( text|did not come to its end\. ~', $js ) ) );
	same( 'page: nothing to do: the areas are still there, as they were', array( 1, 0, 1 ), array( substr_count( gn_board(), '<section class="gn-part' ), substr_count( gn_board(), '<section class="gn-part gn-well"' ), preg_match( "~/\^Good/\.test\( state\.textContent \) \) \{\s+state\.outerHTML = gn\.was;~", $js ) ) );
	same( 'page: something to do: this part stays', 2, substr_count( gn_board( GuardNgin_Tools::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ), '<section class="gn-part' ) );
	$own = GuardNgin_Tools::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' );
	same( 'page: and no good news stands beside it', array( 1, 1 ), array( substr_count( file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' ), '.gn-doubt .gn-well { display: none; }' ), preg_match( '~<section class="gn-part[^"]* gn-well"><div class="gn-part-head"><h2>Notice</h2></div><div class="gn-card gn-list"><div class="gn-well">~', gn_board( $own ) ) ) );
	update_option( $R::HISTORY, array() );
	delete_option( $R::RESULTS );
} );
