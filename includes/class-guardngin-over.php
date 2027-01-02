<?php
/**
 * Does an error of PHP still happen, or is it over?
 *
 * A log only says what was. A person who reads "17 errors" wants to know whether something is wrong now. So GuardNgin looks again:
 * has the same error come back, was the file that stopped changed or deleted since, was it only the minute of an update, and do
 * the pages open now. What is over is a line with its date. What could not be looked at is never over.
 *
 * It reads and asks the website for some pages. It keeps the days of each error, and changes nothing else.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Over
 */
class GuardNgin_Over {

	/**
	 * How long nothing may come back before an error is over: after the minutes of an update, and in every other case. A file that was
	 * changed since makes it an hour, or longer when the error came more seldom than that.
	 *
	 * In every other case it is more than a day, also when the pages open: GuardNgin looks as a visitor who is not logged in and sends
	 * nothing. It does not see what stops for a member, in a cart or in a form. And many jobs of the timer run once a day.
	 */
	const SHORT = 10 * MINUTE_IN_SECONDS;
	const LONG  = 26 * HOUR_IN_SECONDS;

	/**
	 * Option: the last days of each error, for an error that comes once a week, or every 100 hours. A server often makes a new log
	 * every day. Sign of the error => file, way, sent and days. Never its text, and no name that a visitor can choose.
	 */
	const OPTION = 'guardngin_stops';
	const KEEP   = 90 * DAY_IN_SECONDS;
	const DAYS   = 5;
	const ERRORS = 50;

	/** After a longer pause it is another single error, and not one that comes back. */
	const PAUSE = 35 * DAY_IN_SECONDS;

	/** Something was changed: nothing may come back for this time. */
	const REPAIRED = HOUR_IN_SECONDS;

	/** A page that was working on something that a visitor sent: a form without script, the shop, or an email went out. */
	const SENT = '~^#\d+ [^\n]*?\(\d+\): (?:WPCF7_ContactForm->submit|WC_Form_Handler::\w+|WC_AJAX::\w+|WC_Checkout->process\w*|wp_mail)\(~m';

	/** So many errors in one hour are no single visitor with a strange address. */
	const MANY = 5;

	/** Addresses that are asked in one look, and seconds for each. */
	const PAGES = 7;
	const WAIT  = 8;

	/**
	 * The name of a plugin.
	 *
	 * @param string $folder Its folder.
	 * @return string
	 */
	public static function plugin( $folder ) {
		$part = self::part( WP_PLUGIN_DIR . '/' . $folder );
		return $part ? $part['name'] : 'plugin ' . $folder;
	}

	/**
	 * What one entry of the log says about its place.
	 *
	 * @param string $entry The error with the lines below it.
	 * @return array file (as in the log, empty = nobody knows), way (page, rest, ajax, admin, timer, login, or empty), kind (of
	 *               page, or empty), sent (it was something that a visitor sent. False = no, or nobody knows).
	 */
	public static function place( $entry ) {
		$entry = str_replace( '\\', '/', $entry );
		$file  = '';
		if ( preg_match( '~^\s+thrown in ((?:/|[a-z]:/)[^\n]+?)(?:\(\d+\) : eval\(\)\'d code)* on line \d+~mi', $entry, $m ) || preg_match( '~^\[[^\n]* in ((?:/|[a-z]:/)[^\n]+?)(?:\(\d+\) : eval\(\)\'d code)*(?::\d+| on line \d+)[ \r]*$~mi', $entry, $m ) ) {
			$file = $m[1];
		}
		preg_match_all( '~^#\d+ ((?:/|[a-z]:/)[^\n]+?)\(\d+\): ~mi', $entry, $m );
		$calls = $m[1];
		$way   = '';
		$sent  = false;
		// Without the last line the list was cut off, and nobody knows where it began.
		if ( preg_match( '~^#\d+ \{main\}~m', $entry ) ) {
			$start = $calls ? end( $calls ) : $file;
			$names = array(
				'~/wp-cron\.php$~'                          => 'timer',
				'~/wp-admin/admin-(?:ajax|post)\.php$~'     => 'ajax',
				'~/wp-admin/~'                              => 'admin',
				'~/wp-login\.php$~'                         => 'login',
				'~/index\.php$~'                            => preg_grep( '~/wp-includes/rest-api~', $calls ) ? 'rest' : 'page',
			);
			foreach ( $names as $name => $is ) {
				if ( preg_match( $name, $start ) ) {
					$way = $is;
					break;
				}
			}
			$sent = in_array( $way, array( 'ajax', 'rest' ), true ) || preg_match( '~/wp-comments-post\.php$~', $start ) || ( 'page' === $way && preg_match( self::SENT, $entry ) );
		}
		$kind = '';
		foreach ( 'page' === $way ? array_merge( array( $file ), $calls ) : array() as $one ) {
			if ( preg_match( '~/themes/.*/(?:content-)?(single-product|single|singular|page|archive|category|search)[^/]*\.php$|/(single-product)[^/]*\.php$~', $one, $m ) ) {
				$kind = end( $m );
				break;
			}
		}
		return array( 'file' => $file, 'way' => $way, 'kind' => $kind, 'sent' => $sent );
	}

	/**
	 * The addresses to ask: home and the doors that every website has, and the kind of page that stopped.
	 *
	 * @param array $list Errors, see GuardNgin_Check_Errors::read().
	 * @return array Name => address. The ones with a star are for visitors.
	 */
	private static function addresses( $list ) {
		$out   = array( '*home page' => home_url( '/' ) );
		$ways  = array_column( $list, 'way' );
		$types = array( 'single-product' => 'product', 'single' => 'post', 'singular' => 'post', 'page' => 'page' );
		foreach ( array_unique( array_filter( array_column( $list, 'kind' ) ) ) as $kind ) {
			if ( isset( $types[ $kind ] ) ) {
				$p = get_posts( array( 'post_type' => $types[ $kind ], 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'modified', 'has_password' => false, 'suppress_filters' => true ) );
				$p ? $out[ '*' . $types[ $kind ] ] = get_permalink( $p[0] ) : null;
			} elseif ( 'search' === $kind ) {
				$out['*search'] = add_query_arg( 's', 'a', home_url( '/' ) );
			} else {
				$p = get_terms( array( 'taxonomy' => 'category', 'number' => 1, 'hide_empty' => true ) );
				$p && ! is_wp_error( $p ) ? $out['*category'] = get_term_link( $p[0] ) : null;
			}
		}
		in_array( 'login', $ways, true ) ? $out['*login page'] = wp_login_url() : null;
		$out['REST API']   = rest_url( '/' );
		$out['admin-ajax'] = add_query_arg( 'action', 'guardngin_look', admin_url( 'admin-ajax.php' ) );
		if ( in_array( 'timer', $ways, true ) && ! wp_doing_cron() ) {
			$out['timer'] = site_url( 'wp-cron.php' );
		}
		return array_slice( array_filter( $out, 'is_string' ), 0, self::PAGES );
	}

	/**
	 * Do the pages open now? One after the other, past the page cache.
	 *
	 * @param array         $list Errors.
	 * @param GuardNgin_Job $job  Place.
	 * @return array|null Name => opens, error (a visitor gets an error page now), partly (only without the page cache), sometimes (now and
	 *                    then, lane 155), or unsure. Null = goes on in the next request.
	 */
	public static function pages( $list, $job ) {
		if ( ! isset( $job->data['pages'] ) ) {
			$job->data = array( 'pages' => self::addresses( $list ), 'is' => array() );
		}
		$did = false;
		foreach ( $job->data['pages'] as $name => $url ) {
			if ( isset( $job->data['is'][ $name ] ) ) {
				continue;
			}
			if ( $did && ! GuardNgin_Job::more( 6 ) ) {
				return null;
			}
			$did                      = true;
			$job->data['is'][ $name ] = self::page( $url );
		}
		// lane 155: an error past the page cache, and then the page opened. That is a saved page, or a website that breaks off now and then.
		foreach ( array_keys( $job->data['is'], 'partly', true ) as $name ) {
			if ( isset( $job->data['twice'][ $name ] ) ) {
				continue;
			}
			if ( $did && ! GuardNgin_Job::more( 6 ) ) {
				return null;
			}
			$did                         = true;
			$job->data['twice'][ $name ] = true;
			$job->data['is'][ $name ]    = self::once_more( $job->data['pages'][ $name ] );
		}
		return $job->data['is'];
	}

	/**
	 * One answer.
	 *
	 * @param string $url  Address.
	 * @param string $past A number that keeps a page cache away. Empty = what a visitor gets, the address itself.
	 * @return string opens, error or unsure.
	 */
	private static function answer( $url, $past = '' ) {
		$url = '' === $past ? $url : add_query_arg( 'guardngin', $past, $url );
		// No answer is an answer here: it is said below, and the check did not miss anything.
		$r = GuardNgin_Sight::aside(
			static function () use ( $url ) {
				return GuardNgin_Tools::get( $url, array( 'timeout' => self::WAIT, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			}
		);
		// The page of WordPress for "a critical error", also when the first half was sent before. The words in it are translated.
		if ( 500 === $r['code'] || ( $r['code'] && preg_match( '~<body[^>]* id="error-page"~', $r['body'] ) && $r['code'] < 400 ) ) {
			return 'error';
		}
		return $r['code'] && $r['code'] < 500 ? 'opens' : 'unsure';
	}

	/**
	 * One page.
	 *
	 * @param string $url Address.
	 * @return string See pages().
	 */
	private static function page( $url ) {
		$one = self::answer( $url, (string) time() );
		$two = 'error' === $one ? self::answer( $url ) : $one;
		return 'error' === $one && 'opens' === $two ? 'partly' : $two;
	}

	/**
	 * lane 155. Past the page cache there was an error, and then the page opened. A saved page opens every time, and without it there is an
	 * error every time. In this order, so that a website that breaks off at every second visit does not look like one.
	 *
	 * @param string $url Address.
	 * @return string partly, sometimes, or unsure: a slow website gives no answer, and that says nothing. See pages().
	 */
	private static function once_more( $url ) {
		$is = self::answer( $url );
		if ( 'opens' !== $is ) {
			return 'error' === $is ? 'sometimes' : $is;
		}
		$is = self::answer( $url, time() . '1' );
		return 'error' === $is ? 'partly' : ( 'opens' === $is ? 'sometimes' : $is );
	}

	/**
	 * lane 155. Does this website have a shop?
	 *
	 * @return bool
	 */
	private static function has_shop() {
		return class_exists( 'WooCommerce', false ) || GuardNgin_Tools::active( 'woocommerce/woocommerce.php' );
	}

	/**
	 * lane 155. Where errors can be that GuardNgin does not see, because it cannot open these by itself. Only what this website has: every one
	 * has people who log in, and not every one has a shop or a form.
	 *
	 * @return string Sentence.
	 */
	private static function unseen() {
		$all  = GuardNgin_Results::results();
		$none = in_array( 'forms-none', array_column( isset( $all['forms']['items'] ) ? $all['forms']['items'] : array(), 'id' ), true );
		$list = array_merge( array( 'a page for people who are logged in' ), self::has_shop() ? array( 'the cart' ) : array(), $none ? array() : array( 'a form that somebody sends' ) );
		$last = array_pop( $list );
		return 'It can be ' . ( $list ? implode( ', ', $list ) . ' or ' . $last : $last ) . '. GuardNgin cannot open ' . ( $list ? 'those' : 'that' ) . ' by itself.';
	}

	/**
	 * The point, and one more when visitors get an error page now.
	 *
	 * @param array  $sum   Errors: list, or groups, see recent().
	 * @param array  $pages See pages().
	 * @param string $blind Why nobody would see an error that comes back. Empty = it would be seen.
	 * @param string $more  Text for the end.
	 * @param int    $seen  Time of the look before this one, 0 = there was none.
	 * @return array Items.
	 */
	public static function items( $sum, $pages, $blind, $more = '', $seen = 0 ) {
		$t     = 'GuardNgin_Tools';
		$now   = time();
		$open  = array_keys( $pages, 'opens', true );
		$at_times = array_keys( $pages, 'sometimes', true ); // lane 155
		$bad   = array_merge( array_keys( $pages, 'error', true ), array_keys( $pages, 'partly', true ), $at_times );
		$names = static function ( $list ) {
			return implode( ', ', array_map( static function ( $name ) {
				return ltrim( $name, '*' );
			}, $list ) );
		};
		$still = array();
		$over  = array();
		foreach ( isset( $sum['groups'] ) ? $sum['groups'] : self::recent( self::groups( $sum['list'] ) ) as $g ) {
			$g += self::judge( $g, $now, $seen ? min( $seen, $now - HOUR_IN_SECONDS ) : $now - HOUR_IN_SECONDS, (bool) $blind );
			if ( ! empty( $g['raised'] ) && ! $bad && ! $open && $pages ) {
				continue; // lane slow: no page could be looked at. So nobody says "over", and it is no work for a person either.
			}
			// The second one: it was older than 7 days, and has got over since recent().
			// lane slow: the raise of the memory was tested with pages already. So only a page with an error speaks against it.
			if ( ( $g['over'] && ! $blind && ( count( $open ) === count( $pages ) || ( ! empty( $g['raised'] ) && ! $bad ) ) ) || ( ! $g['n'] && ! $g['goes'] ) ) {
				$over[] = $g;
			} else {
				$still[] = $g;
			}
		}
		$n    = static function ( $list ) {
			return array_sum( array_column( $list, 'n' ) );
		};
		$look = ' Looked at again ' . wp_date( 'Y-m-d H:i', $now ) . ': ' . ( $open ? 'these open: ' . $names( $open ) . '.' : '' );
		$look .= $bad ? ' These answer with an error: ' . $names( $bad ) . '.' : '';
		$saved = array_keys( $pages, 'partly', true );
		$look .= $saved ? ' Visitors still get the saved page of the page cache: ' . $names( $saved ) . '.' : '';
		$look .= $at_times ? ' But not every time: ' . $names( $at_times ) . '.' : '';
		$look .= count( $open ) + count( $bad ) < count( $pages ) ? ' These could not be looked at: ' . $names( array_diff( array_keys( $pages ), $open, $bad ) ) . '.' : '';
		$look .= $blind ? ' ' . $blind : '';
		$text  = static function ( $list ) {
			return implode( ' ', array_column( array_slice( $list, 0, 3 ), 'text' ) ) . ( count( $list ) > 3 ? ' And ' . ( count( $list ) - 3 ) . ' other errors.' : '' );
		};
		$red     = array();
		$now_bad = array_filter( array_keys( $pages, 'error', true ), static function ( $name ) {
			return '*' === $name[0];
		} );
		$doors   = array_intersect( array( 'REST API', 'admin-ajax' ), array_keys( $pages, 'error', true ) );
		$hour    = 0;
		foreach ( $still as $g ) {
			$hour += $g['update'] || $g['change'] || ! empty( $g['raised'] ) /* lane slow */ ? 0 : count( array_filter( $g['times'], static function ( $time ) use ( $now ) {
				return $time > $now - HOUR_IN_SECONDS;
			} ) );
		}
		$at   = 'Looked at ' . wp_date( 'Y-m-d H:i', $now );
		$code = ' The point about PHP errors names the code that stops.';
		if ( $now_bad ) {
			$red = array( $t::item( 'errors-php-now', 'ask', 'Visitors get an error page now: ' . count( $now_bad ), $at . ', with and without the page cache: ' . $names( $now_bad ) . '.' . $code ) );
		} elseif ( $doors ) {
			$red = array( $t::item( 'errors-php-now', 'ask', 'What visitors send may get lost now', $at . ': ' . implode( ', ', $doors ) . ( 1 === count( $doors ) ? ' answers' : ' answer' ) . ' with an error. ' . ( self::has_shop() ? 'Forms and the shop send' : 'Forms send' ) . ' through these.' . $code ) );
		} elseif ( preg_grep( '~^\*~', $saved ) ) {
			// A form that is sent, a member and a cart never get the saved page.
			$red = array( $t::item( 'errors-php-now', 'ask', 'Pages that open only from the page cache: ' . count( preg_grep( '~^\*~', $saved ) ), $at . ': ' . $names( preg_grep( '~^\*~', $saved ) ) . '. The page itself answers with an error. Who sends a form there or is logged in gets that error.' . $code ) );
		} elseif ( preg_grep( '~^\*~', $at_times ) ) {
			$red = array( $t::item( 'errors-php-now', 'ask', 'Pages that break off now and then: ' . count( preg_grep( '~^\*~', $at_times ) ), $at . ': ' . $names( preg_grep( '~^\*~', $at_times ) ) . '. Each was opened more than once: sometimes it worked, and sometimes there was an error.' . $code ) );
		} elseif ( $hour >= self::MANY ) {
			$red = array( $t::item( 'errors-php-now', 'ask', 'The website breaks off again and again', $at . ': ' . $hour . ' times in the last hour. ' . self::unseen() . $code ) );
		}
		if ( $red ) {
			// "Ignore" counts for these pages and this code. Another page or another error is here again, see GuardNgin_Ignored.
			$what = array_column( wp_list_filter( $still, array( 'goes' => true ) ), 'what' );
			sort( $bad );
			sort( $what );
			$red[0] += GuardNgin_Ignored::exact( array( 'pages' => $bad, 'code' => array_values( array_unique( $what ) ) ) );
		}
		if ( ! $still && ! $over ) {
			return $red; // lane slow
		}
		if ( ! $still ) {
			$last = max( array_column( $over, 'last' ) );
			return array( $t::item( 'errors-php', 'info', 'The website stopped ' . $n( $over ) . ( 1 === $n( $over ) ? ' time' : ' times' ) . ', last on ' . self::day( $last ) . ', and that is over', trim( $text( $over ) . $look . $more ) ) );
		}
		$day = 0;
		foreach ( $still as $g ) {
			$day += count( array_filter( $g['times'], static function ( $time ) use ( $now ) {
				return $time > $now - DAY_IN_SECONDS;
			} ) );
		}
		// Still there: it came again since the last look, it always comes back, a page needs its saved copy, or nobody would see it.
		$list = array_filter( $still, static function ( $g ) {
			return $g['goes'];
		} );
		$goes = $bad || $list;
		// A job of the timer or a page of wp-admin: visitors see nothing, but a backup or an order can wait for it.
		$back = ! $bad && ! array_diff( array_column( $list, 'way' ), array( 'timer', 'admin' ) );
		$who  = array( 'who' => $goes && ! $red ? 'you' : 'team' );
		$n7   = $n( $still );
		$lost = array_filter( $list, static function ( $g ) {
			return $g['lost'];
		} );
		$last = self::day( max( array_column( $still, 'last' ) ) );
		$stop = 'The website stopped ' . $n7 . ( 1 === $n7 ? ' time' : ' times' ) . ', last on ' . $last;
		// Every one of them was changed, and none came every day or every week before.
		$mend = ! array_filter( $still, static function ( $g ) {
			return ! $g['change'] || $g['need'] > self::REPAIRED;
		} );
		if ( $lost ) {
			$title = 'Something that a visitor sent broke off: ' . $n( $lost ) . ' in 7 days';
		} elseif ( $goes && ! $day && ! $bad && $n7 < 2 ) {
			$title = 'PHP errors that come back: last on ' . $last;
		} elseif ( $goes && ! $day ) {
			$title = 'PHP errors that come back: ' . $n7 . ' in 7 days, none in the last 24 hours';
		} elseif ( $goes && $back ) {
			$title = 'Serious PHP errors behind the website: ' . $day . ' in 24 hours, ' . $n7 . ' in 7 days';
		} elseif ( $goes || ! $day ) {
			$title = 'Serious PHP errors: ' . $day . ' in 24 hours, ' . $n7 . ' in 7 days';
		} else {
			$title = $stop . ( $mend ? ', and the file was changed after that' : ', and GuardNgin looks if it comes back' );
		}
		$memory = count( array_filter( array_column( $still, 'memory' ) ) );
		$say    = ( $memory ? 'The memory was full. ' : '' ) . $text( $still ) . ( $over ? ' Other errors that are over: ' . $n( $over ) . ', last on ' . self::day( max( array_column( $over, 'last' ) ) ) . '.' : '' );
		return array_merge( $red, array( $t::item( 'errors-php', $day || $goes ? 'ask' : 'info', $title, trim( $say . $look . $more ) ) + $who ) );
	}

	/**
	 * The same error is one, however often it came. With the days that GuardNgin remembers, also when the log is a new one.
	 *
	 * @param array $list Errors of the last 90 days.
	 * @return array Sign => group, the newest first: what, file, way, sent (time of the last one that a visitor sent, 0 = none), times,
	 *               n (in the last 7 days), first, last, memory, raised (lane slow: see raised()).
	 */
	public static function groups( $list ) {
		$now    = time();
		$out    = array();
		$raised = self::raised();
		foreach ( $list as $e ) {
			// Another number is the same error: how much memory was missing, or the line after a small change in the file.
			$key  = substr( hash( 'sha256', $e['way'] . '|' . self::near( $e['file'] ) . '|' . preg_replace( '~\d+~', '#', $e['text'] ) ), 0, 16 );
			$old  = $e['time'] <= $raised[0] && preg_match( '~^Allowed memory size of (\d+) bytes exhausted~', $e['text'], $m ) && (int) $m[1] < $raised[1];
			$key .= $old ? '+' : ''; // The same error after the raise is another one, and not over.
			$out += array( $key => array( 'what' => $e['text'], 'file' => $e['file'], 'way' => $e['way'], 'sent' => 0, 'times' => array(), 'memory' => 0 === strpos( $e['text'], 'Allowed memory size' ), 'raised' => $old ) );

			$out[ $key ]['times'][] = $e['time'];
			$out[ $key ]['sent']    = max( $out[ $key ]['sent'], empty( $e['sent'] ) ? 0 : $e['time'] );
		}
		foreach ( self::kept() as $key => $r ) {
			$from  = isset( $out[ $key . '+' ] ) ? $raised[0] : 0; // lane slow: those days are in the other group.
			$known = array_filter( $r['days'], static function ( $time ) use ( $now, $from ) {
				return $time > max( $from, $now - self::KEEP ) && $time <= $now;
			} );
			if ( ! $known ) {
				continue;
			}
			$name = '' === $r['file'] ? 'An error whose line is not in the log any more' : 'An error in ' . $r['file'] . ', its line is not in the log any more';
			$out += array( $key => array( 'what' => $name, 'file' => self::far( $r['file'] ), 'way' => $r['way'], 'sent' => 0, 'times' => array(), 'memory' => false ) );

			$out[ $key ]['times'] = array_merge( $out[ $key ]['times'], array_diff( $known, $out[ $key ]['times'] ) );
			$out[ $key ]['sent']  = max( $out[ $key ]['sent'], $r['sent'] );
		}
		foreach ( $out as $key => $g ) {
			sort( $g['times'] );
			$week        = array_filter( $g['times'], static function ( $time ) use ( $now ) {
				return $time > $now - WEEK_IN_SECONDS;
			} );
			$out[ $key ] = array( 'times' => $g['times'], 'n' => count( $week ), 'first' => $g['times'][0], 'last' => end( $g['times'] ) ) + $g;
		}
		uasort( $out, static function ( $a, $b ) {
			return $b['last'] - $a['last'];
		} );
		return $out;
	}

	/**
	 * lane slow. GuardNgin has given PHP more memory and has tested it: what stopped before that because a smaller memory was full is over at
	 * once. The point about the memory says the same.
	 *
	 * @return array Time until which an error is from before, 0 = nothing was raised, and bytes that a page has now.
	 */
	private static function raised() {
		$all = GuardNgin_Results::results();
		$is  = array_column( isset( $all['php']['items'] ) ? $all['php']['items'] : array(), null, 'id' );
		$is  = isset( $is['php-memory'] ) ? $is['php-memory'] : array();
		if ( empty( $is['own'] ) || empty( $is['fine'] ) || empty( $is['has'] ) ) {
			return array( 0, 0 );
		}
		// PHP reads a changed .user.ini again after 5 minutes. See GuardNgin_Check_Php::room().
		return array( $is['fine'] + 10 * MINUTE_IN_SECONDS, GuardNgin_Tools::bytes( $is['has'] ) );
	}

	/**
	 * Those that somebody must hear of: of the last 7 days, and older ones that come back after a longer pause than that.
	 *
	 * @param array $groups See groups().
	 * @return array
	 */
	public static function recent( $groups ) {
		$now = time();
		return array_filter( $groups, static function ( $g ) use ( $now ) {
			return $g['n'] || self::judge( $g, $now, $now, false )['goes'];
		} );
	}

	/**
	 * Remember the days of these errors. What came in the minutes of an update belongs to the update, and is no error that comes back.
	 *
	 * @param array $groups See groups().
	 */
	public static function remember( $groups ) {
		$rows = array();
		foreach ( wp_list_filter( $groups, array( 'raised' => true ), 'NOT' ) as $key => $g ) { // lane slow: what is over is not remembered.
			$days = array();
			foreach ( self::real( $g['times'] ) as $time ) {
				$days[ gmdate( 'Ymd', $time ) ] = $time;
			}
			if ( $days ) {
				$rows[ $key ] = array( 'file' => self::near( $g['file'] ), 'way' => $g['way'], 'sent' => $g['sent'], 'days' => array_slice( array_values( $days ), -self::DAYS ) );
			}
		}
		// A flood of errors with other words each time does not push out what a visitor sent, nor the ones that come back.
		uasort( $rows, static function ( $a, $b ) {
			$x = array( (int) (bool) $a['sent'], count( $a['days'] ), end( $a['days'] ) );
			$y = array( (int) (bool) $b['sent'], count( $b['days'] ), end( $b['days'] ) );
			return $x === $y ? 0 : ( $x < $y ? 1 : -1 );
		} );
		$rows = array_slice( $rows, 0, self::ERRORS, true );
		ksort( $rows, SORT_STRING );
		if ( self::kept() !== $rows && ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, $rows, false );
		}
	}

	/**
	 * What is remembered.
	 *
	 * @return array See OPTION.
	 */
	private static function kept() {
		$rows = get_option( self::OPTION, array() );
		return array_filter( is_array( $rows ) ? $rows : array(), static function ( $r ) {
			return isset( $r['file'], $r['way'], $r['sent'], $r['days'] ) && is_array( $r['days'] );
		} );
	}

	/**
	 * The name of a file to remember: from the folder of WordPress, and only of WordPress, a plugin or a theme.
	 *
	 * @param string $file As in the log.
	 * @return string Empty = a file of a visitor, or one that this server knows under another path.
	 */
	private static function near( $file ) {
		foreach ( array( 'wp-content/' => WP_CONTENT_DIR, '' => ABSPATH ) as $name => $dir ) {
			foreach ( array_filter( array( $dir, '' === $file ? '' : GuardNgin_Sight::ask( 'realpath', $dir ) ) ) as $root ) {
				$root = trailingslashit( wp_normalize_path( $root ) );
				if ( 0 === strpos( $file, $root ) ) {
					$file = $name . substr( $file, strlen( $root ) );
					return preg_match( '~^wp-(?:content/(?:plugins|mu-plugins|themes)|includes|admin)/~', $file ) ? $file : '';
				}
			}
		}
		return '';
	}

	/**
	 * The file with this name.
	 *
	 * @param string $name See near().
	 * @return string Path.
	 */
	private static function far( $name ) {
		return '' === $name ? '' : wp_normalize_path( 0 === strpos( $name, 'wp-content/' ) ? WP_CONTENT_DIR . substr( $name, 10 ) : ABSPATH . $name );
	}

	/**
	 * One error: did it stop?
	 *
	 * @param array $g     Group.
	 * @param int   $now   Time.
	 * @param int   $from  What came after this time is new.
	 * @param bool  $blind Would nobody see it when it comes back?
	 * @return array over, goes (it still happens, or it always comes back), update (only from the minutes of an update), change (what
	 *               was changed after the last one), need (seconds without it until it is over), lost (something that a visitor sent can
	 *               be lost), text (one or two sentences).
	 */
	private static function judge( $g, $now, $from, $blind ) {
		$update = self::update( array_slice( $g['times'], -max( 1, $g['n'] ) ) );
		$change = self::change( $g['file'], $g['last'] );
		$part   = self::part( $g['file'] );
		$pause  = 0;
		$was    = 0;
		// It came back after a day before: then one quiet day says nothing.
		foreach ( self::real( $g['times'] ) as $time ) {
			$pause = $was && $time - $was <= self::PAUSE ? max( $pause, $time - $was ) : $pause;
			$was   = $time;
		}
		$wait = (int) ( 1.5 * $pause );
		$need = max( self::LONG, $wait );
		// One enquiry can be lost already, and the next one with it.
		$raised = ! empty( $g['raised'] ); // lane slow
		$lost   = $g['sent'] > $now - WEEK_IN_SECONDS && ! $update && ! $change && ! $raised;
		if ( $raised ) {
			$need = 0;
		} elseif ( $update ) {
			$need = self::SHORT;
		} elseif ( $change ) {
			// A new file can have the same mistake: what came once a day is watched for more than a day all the same.
			$need = max( $wait, self::REPAIRED );
		}
		$quiet = $now - $g['last'];
		$over  = $quiet >= $need && ! $lost && ( 'timer' !== $g['way'] || self::timer_ran( $g['last'], $now ) );
		$goes  = ! $over && ! $update && ! $change && ! $raised && ( $lost || $g['last'] > $from || $pause > HOUR_IN_SECONDS || ( $blind && $quiet < DAY_IN_SECONDS ) );
		$all   = count( $g['times'] );
		$days  = count( array_unique( array_map( static function ( $time ) {
			return gmdate( 'Ymd', $time );
		}, $g['times'] ) ) );
		$say   = rtrim( $g['what'], '. ' ) . '. ' . ( 1 === $all ? 'Once, ' : ( $all > $g['n'] && $days > 1 ? 'On ' . $days . ' different days in the last 90 days, last ' : $all . ' times, last ' ) ) . wp_date( 'Y-m-d H:i', $g['last'] );
		$say  .= $part ? ' (' . $part['name'] . ').' : '.';
		if ( $raised ) {
			$say .= ' That was before GuardNgin gave PHP more memory.';
		} elseif ( $over ) {
			$say .= $update ? ' It came in the minutes of the update of ' . $update . ', and not after it.' : ( $change ? ' ' . $change['over'] : ' It has not come back since.' );
		} else {
			$last = $all > 1 ? ' It began ' . wp_date( 'Y-m-d H:i', $g['first'] ) . '.' : '';
			$just = $part ? self::updated( $part['key'], $g['first'] ) : 0;
			$say .= $last . ( $just ? ' ' . $part['name'] . ' was updated shortly before, ' . wp_date( 'Y-m-d H:i', $just ) . '.' : '' );
			$say .= $lost ? ' A visitor sent something then, such as a question or an order. It can be lost.' : '';
			if ( $change ) {
				$say .= ' ' . $change['open'] . ' GuardNgin looks for ' . self::span( $need ) . ' if it comes back.';
			} elseif ( $quiet > HOUR_IN_SECONDS ) {
				$say .= ' It has not come back for ' . self::span( $quiet, false ) . '. That is not long enough to say that it is over' . ( $wait > self::LONG ? ': the longest pause before was ' . self::span( $pause, false ) : '' ) . '.';
			}
		}
		return array( 'over' => $over, 'goes' => $goes, 'update' => (bool) $update, 'change' => (bool) $change, 'need' => $need, 'lost' => $lost && $goes, 'text' => $say );
	}

	/**
	 * A time in words.
	 *
	 * @param int  $seconds Time.
	 * @param bool $up      Round up.
	 * @return string Such as 28 hours or 7 days.
	 */
	private static function span( $seconds, $up = true ) {
		$unit = $seconds >= 3 * DAY_IN_SECONDS ? DAY_IN_SECONDS : HOUR_IN_SECONDS;
		$n    = max( 1, (int) ( $up ? ceil( $seconds / $unit ) : floor( $seconds / $unit ) ) );
		return HOUR_IN_SECONDS === $unit ? ( 1 === $n ? 'one hour' : $n . ' hours' ) : $n . ' days';
	}

	/**
	 * Are all these errors from the minutes of one or more updates that went through WordPress? Then the website was half old and
	 * half new for a moment.
	 *
	 * @param array $times Times.
	 * @return string Names of what was updated. Empty = no.
	 */
	private static function update( $times ) {
		$names = array();
		$spans = self::updates( min( $times ) );
		foreach ( $times as $time ) {
			$in = self::within( $time, $spans );
			if ( ! $in ) {
				return '';
			}
			$names += $in;
		}
		return GuardNgin_Tools::join( array_values( $names ), 3 );
	}

	/**
	 * These times without those in the minutes of an update.
	 *
	 * @param array $times Times.
	 * @return array
	 */
	private static function real( $times ) {
		$spans = self::updates( min( $times ) );
		return array_values( array_filter( $times, static function ( $time ) use ( $spans ) {
			return ! self::within( $time, $spans );
		} ) );
	}

	/**
	 * The updates of this minute.
	 *
	 * @param int   $time  Time.
	 * @param array $spans See updates().
	 * @return array Name => name.
	 */
	private static function within( $time, $spans ) {
		$names = array();
		foreach ( $spans as $s ) {
			if ( $time >= $s[0] && $time <= $s[1] ) {
				$names[ $s[2] ] = $s[2];
			}
		}
		return $names;
	}

	/**
	 * The minutes of the updates that went through WordPress.
	 *
	 * @param int $since Time of the first error.
	 * @return array Lists with from, to and name.
	 */
	private static function updates( $since ) {
		$spans = array();
		foreach ( GuardNgin_Events::all( $since - HOUR_IN_SECONDS, 0 ) as $e ) {
			// Of an update from outside only the day is known, and one that broke off is noted much later.
			if ( 'update' === $e['type'] && ! empty( $e['data']['time'] ) && ( ! isset( $e['data']['how'] ) || 'outside' !== $e['data']['how'] ) ) {
				$spans[] = array( $e['data']['time'] - MINUTE_IN_SECONDS, min( $e['time'], $e['data']['time'] + 15 * MINUTE_IN_SECONDS ) + 2 * MINUTE_IN_SECONDS, isset( $e['data']['name'] ) && is_string( $e['data']['name'] ) ? $e['data']['name'] : 'a plugin' );
			}
		}
		return $spans;
	}

	/**
	 * Was this plugin or theme updated in the day before?
	 *
	 * @param string $key    Folder of a plugin, or "theme:folder".
	 * @param int    $before Time of the first error.
	 * @return int Time, 0 = no.
	 */
	private static function updated( $key, $before ) {
		$at = 0;
		foreach ( GuardNgin_Events::all( $before - DAY_IN_SECONDS, 0 ) as $e ) {
			$time = 'update' === $e['type'] && ! empty( $e['data']['time'] ) ? (int) $e['data']['time'] : 0;
			$id   = preg_replace( '~^plugin:([^/]+).*~', '$1', (string) $e['id'] );
			if ( $time && $id === $key && $time <= $before + MINUTE_IN_SECONDS && $time > $before - DAY_IN_SECONDS ) {
				$at = max( $at, $time );
			}
		}
		return $at;
	}

	/**
	 * What happened to the file that stopped, after the last error?
	 *
	 * @param string $file As in the log.
	 * @param int    $last Time of the last error.
	 * @return array One sentence for each: over, and open (it is watched a while longer). Empty = nothing that we can see.
	 */
	private static function change( $file, $last ) {
		if ( '' === $file ) {
			return array();
		}
		$part = self::part( $file );
		$main = $part ? $part['main'] : '';
		if ( ! GuardNgin_Sight::ask( 'is_file', $file ) ) {
			// Only when we can see the folder above. The server may know the website under another path.
			$dir = $file;
			do {
				$dir = dirname( $dir );
			} while ( strlen( $dir ) > 3 && ! GuardNgin_Sight::ask( 'is_dir', $dir ) );
			$root = wp_normalize_path( WP_CONTENT_DIR );
			return 0 === strpos( $dir . '/', $root . '/' ) && GuardNgin_Sight::ask( 'is_readable', $dir ) ? array( 'over' => 'The file is not there any more.', 'open' => 'The file is not there any more.' ) : array();
		}
		if ( $part && 'plugin' === $part['kind'] && $main && ! GuardNgin_Tools::active( $main ) && ! is_multisite() ) {
			return array( 'over' => $part['name'] . ' is switched off now.', 'open' => $part['name'] . ' is switched off now.' );
		}
		foreach ( array_filter( array( $file, $part && $main && 'plugin' === $part['kind'] ? WP_PLUGIN_DIR . '/' . $main : '' ) ) as $one ) {
			// Not filectime: new rights for a file, or a move to another server, repair nothing.
			$at = (int) GuardNgin_Sight::ask( 'filemtime', $one );
			// In the same second nobody knows which was first: it can be the change that broke it.
			if ( $at > $last ) {
				return array( 'over' => ( $part ? $part['name'] : 'The file' ) . ' was changed after that (' . wp_date( 'Y-m-d H:i', $at ) . '), and it has not come back since.', 'open' => 'The file was changed after the last error.' );
			}
		}
		return array();
	}

	/**
	 * The plugin or theme of a file.
	 *
	 * @param string $file Path.
	 * @return array|null kind, key, name, main (file of the plugin, from the folder of all plugins).
	 */
	private static function part( $file ) {
		$file = wp_normalize_path( $file );
		foreach ( array( 'plugin' => WP_PLUGIN_DIR, 'theme' => WP_CONTENT_DIR . '/themes' ) as $kind => $dir ) {
			foreach ( array_filter( array( $dir, GuardNgin_Sight::ask( 'realpath', $dir ) ) ) as $root ) {
				$root = wp_normalize_path( $root ) . '/';
				if ( 0 !== strpos( $file, $root ) ) {
					continue;
				}
				$folder = explode( '/', substr( $file, strlen( $root ) ) )[0];
				if ( 'theme' === $kind ) {
					return array( 'kind' => $kind, 'key' => 'theme:' . $folder, 'name' => 'theme ' . $folder, 'main' => '' );
				}
				foreach ( GuardNgin_Sight::plugins() as $main => $p ) {
					if ( 0 === strpos( $main, $folder . '/' ) || $main === $folder ) {
						return array( 'kind' => $kind, 'key' => $folder, 'name' => wp_strip_all_tags( $p['Name'] ), 'main' => $main );
					}
				}
				return array( 'kind' => $kind, 'key' => $folder, 'name' => 'plugin ' . $folder, 'main' => '' );
			}
		}
		return null;
	}

	/**
	 * Has the timer worked since? Then no job from before that is still waiting.
	 *
	 * @param int $since Time of the error.
	 * @param int $now   Time.
	 * @return bool
	 */
	private static function timer_ran( $since, $now ) {
		$jobs = _get_cron_array();
		if ( ! $jobs ) {
			return false;
		}
		$first = min( array_keys( $jobs ) );
		return $first > $since && $first > $now - HOUR_IN_SECONDS;
	}

	/**
	 * A date as people write it, in the time of the website.
	 *
	 * @param int $time Time.
	 * @return string Such as 31 December 2026.
	 */
	public static function day( $time ) {
		return gmdate( 'j F Y', $time + (int) wp_date( 'Z', $time ) );
	}
}
