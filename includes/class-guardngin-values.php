<?php
/**
 * Raises PHP values that are too low: how large an upload can be, how long it may take, and how many fields a form may have.
 *
 * These values are fixed before WordPress starts, so only lines in the file .user.ini of the public folder can change them, and only
 * where the server reads that file. PHP reads it again after some minutes (user_ini.cache_ttl). So the change is written down, the line
 * in History stays open, and a later request asks the website what it really has. A value without effect goes out again. When a page is
 * worse, or a visitor can open the file, all of it goes. Before anything is written, the file must be closed: see GuardNgin_Ini_Rule.
 *
 * What somebody else wrote in that file stays, line by line. A value that is high enough is never touched.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

// uninstall.php loads this class without the others.
require_once __DIR__ . '/class-guardngin-memory.php';
require_once __DIR__ . '/class-guardngin-ini-rule.php';

/**
 * Class GuardNgin_Values
 */
class GuardNgin_Values {

	/** The fix. */
	const FIX = 'raise-values';

	/** What a website needs, and what GuardNgin writes, but for LEAVE. */
	const NEED = array(
		'post_max_size'       => '128M',
		'upload_max_filesize' => '128M',
		'max_execution_time'  => '300',
		'max_input_time'      => '300',
		'max_input_vars'      => '5000',
	);

	/** GuardNgin only says that this one is low. Higher, a page that hangs would keep a small server busy for much longer, for every visitor. */
	const LEAVE = 'max_execution_time';

	/** The first and the last line of GuardNgin in .user.ini. */
	const BEGIN = "; BEGIN GuardNgin values\n";
	const END   = "; END GuardNgin values\n";

	/** Option: file = its path, text and mode = its content and its rights before, and kept = value => when it had no effect here. */
	const COPY = 'guardngin_values_copy';

	/** A value without effect is tried again after so many days. */
	const DAYS = 30;

	/**
	 * The last answer of the website, or what it is after a change was taken back. For look().
	 *
	 * @var array|null
	 */
	private static $now = null;

	// ---------------------------------------------------------------- What is there.

	/**
	 * Does this mean "no limit"?
	 *
	 * @param string $k  Value.
	 * @param string $is What it is.
	 * @return bool
	 */
	private static function is_free( $k, $is ) {
		// For PHP 0 is no limit in all of them but the number of fields, and so is everything below it.
		return 'max_input_vars' !== $k && (bool) preg_match( '~^(?:-\d+|0+)[KMG]?$~i', trim( (string) $is ) );
	}

	/**
	 * Is this enough?
	 *
	 * @param string $k  Value.
	 * @param string $is What it is.
	 * @return bool
	 */
	private static function enough( $k, $is ) {
		return self::is_free( $k, $is ) || GuardNgin_Tools::bytes( $is ) >= GuardNgin_Tools::bytes( self::NEED[ $k ] );
	}

	/**
	 * Is the first one less than the second one?
	 *
	 * @param string $k   Value.
	 * @param string $is  What it is now.
	 * @param string $was What it was.
	 * @return bool
	 */
	private static function is_less( $k, $is, $was ) {
		$much = static function ( $x ) use ( $k ) {
			return self::is_free( $k, $x ) ? PHP_INT_MAX : GuardNgin_Tools::bytes( $x );
		};
		return $much( $is ) < $much( $was );
	}

	/**
	 * The values that are too low.
	 *
	 * @param array $v See GuardNgin_Check_Php::values().
	 * @return array Value => what it is.
	 */
	private static function low( $v ) {
		$out = array();
		foreach ( array_keys( self::NEED ) as $k ) {
			if ( isset( $v[ $k ] ) && ! self::enough( $k, $v[ $k ] ) ) {
				$out[ $k ] = 'M' === substr( self::NEED[ $k ], -1 ) ? (string) $v[ $k ] : (string) (int) $v[ $k ];
			}
		}
		return $out;
	}

	/**
	 * What PHP says about these values in this request. Only for the PHP of the website.
	 *
	 * @return array can = these may be set in the file of a folder. server = value => what the server itself gives, without that file.
	 *               ini = name of the file, and after how many seconds PHP reads it again. An empty list = this PHP reads none.
	 */
	public static function here() {
		return GuardNgin_Sight::aside(
			static function () {
				$all  = GuardNgin_Sight::ask( 'ini_get_all' );
				$name = basename( (string) GuardNgin_Sight::ask( 'ini_get', 'user_ini.filename' ) );
				$ini  = '' !== $name && in_array( PHP_SAPI, array( 'cgi-fcgi', 'fpm-fcgi', 'litespeed' ), true ) ? array( $name, max( 0, (int) GuardNgin_Sight::ask( 'ini_get', 'user_ini.cache_ttl' ) ) ) : array();
				$out  = array( 'can' => array(), 'server' => array(), 'ini' => $ini );
				foreach ( array_keys( self::NEED ) as $k ) {
					// When the server sets it with "admin" in the name of the setting, no website can change it. Nobody can ask: the test shows it.
					if ( $ini && ( isset( $all[ $k ]['access'] ) ? (int) $all[ $k ]['access'] : INI_ALL ) & INI_PERDIR ) {
						$out['can'][] = $k;
					}
					$out['server'][ $k ] = isset( $all[ $k ]['global_value'] ) ? (string) $all[ $k ]['global_value'] : null;
				}
				return $out;
			}
		);
	}

	/**
	 * The file with the settings of PHP in the public folder.
	 *
	 * @return string The one that GuardNgin has changed, else the one with the usual name.
	 */
	private static function file() {
		$copy = get_option( self::COPY );
		return is_array( $copy ) ? $copy['file'] : dirname( GuardNgin_Headers::file() ) . '/.user.ini';
	}

	/**
	 * The lines of GuardNgin in a text.
	 *
	 * @param string|null|false $text Text.
	 * @return string Empty = there are none, or somebody wrote something else between them.
	 */
	private static function block( $text ) {
		$any = implode( '|', array_diff( array_keys( self::NEED ), array( self::LEAVE ) ) );
		return preg_match( '~' . preg_quote( self::BEGIN, '~' ) . '(?:(?:' . $any . ') = \d+M?\n)+' . preg_quote( trim( self::END ), '~' ) . '\n?~', (string) $text, $m ) ? $m[0] : '';
	}

	/**
	 * The values that GuardNgin has set here.
	 *
	 * @param string|null $text Text, null = the file of now.
	 * @return string[]
	 */
	public static function keys( $text = null ) {
		preg_match_all( '~^(\w+) = ~m', self::block( null === $text ? GuardNgin_Htaccess::read( self::file() ) : $text ), $m );
		return $m[1];
	}

	/**
	 * A text with the lines of GuardNgin at its end: there the last value counts. Everything else stays as it is.
	 *
	 * @param string|null|false $text Text, null = there is no file, false = nobody can read it.
	 * @param string[]          $keys Values.
	 * @return string|null Null = it is not safe to add something.
	 */
	private static function added( $text, $keys ) {
		// After a line such as [PATH=...] the rest counts only for that folder.
		if ( false === $text || strlen( (string) $text ) > GuardNgin_Memory::SIZE || preg_match( '~^\s*\[\s*(?:PATH|HOST)\s*=~mi', (string) $text ) ) {
			return null;
		}
		$text = str_replace( self::block( $text ), '', (string) $text );
		$out  = $text . ( '' === $text || "\n" === substr( $text, -1 ) ? '' : "\n" ) . self::lines( $keys );
		// PHP stops reading at a mistake, and then it does not come to these lines.
		$is = GuardNgin_Sight::ask( 'parse_ini_string', $out, false, INI_SCANNER_NORMAL );
		return is_array( $is ) && array_intersect_key( $is, array_flip( $keys ) ) == array_intersect_key( self::NEED, array_flip( $keys ) ) ? $out : null; // phpcs:ignore Universal.Operators.StrictComparisons -- in any order.
	}

	/**
	 * The lines of GuardNgin.
	 *
	 * @param string[] $keys Values.
	 * @return string
	 */
	private static function lines( $keys ) {
		$out = '';
		foreach ( array_intersect_key( self::NEED, array_flip( $keys ) ) as $k => $much ) {
			$out .= $k . ' = ' . $much . "\n";
		}
		return '' === $out ? '' : self::BEGIN . $out . self::END;
	}

	/**
	 * Values that had no effect here, not long ago.
	 *
	 * @return array Value => time.
	 */
	private static function kept() {
		$copy = get_option( self::COPY );
		return array_filter(
			isset( $copy['kept'] ) ? $copy['kept'] : array(),
			static function ( $time ) {
				return $time > time() - self::DAYS * DAY_IN_SECONDS;
			}
		);
	}

	// ---------------------------------------------------------------- The point.

	/**
	 * What to say about these values. Nobody in WordPress can change what the hosting company keeps, and the website works with it: that is a
	 * notice, and no work for the person who reads it.
	 *
	 * @param array $v See GuardNgin_Check_Php::values(), and values = here().
	 * @return array|null Item. Null = nobody can ask for one of them, and no other one is too low.
	 */
	public static function point( $v ) {
		$t   = 'GuardNgin_Tools';
		$low = self::low( $v );
		if ( ! $low ) {
			return count( array_filter( array_intersect_key( $v, self::NEED ), 'is_string' ) ) < count( self::NEED ) ? null : $t::item( 'php-values', 'ok', 'PHP values', 'Upload ' . $v['upload_max_filesize'] . '.' );
		}
		$list = array();
		foreach ( $low as $k => $is ) {
			$list[ $k ] = $k . ' ' . $is . ' (needs ' . self::NEED[ $k ] . ')';
		}
		$own  = self::keys();
		$mine = array_diff( array_keys( $low ), array( self::LEAVE ) );
		$not  = isset( $low[ self::LEAVE ] ) ? 'GuardNgin does not raise ' . self::LEAVE . ', because a page that hangs would keep the server busy for longer.' : '';
		$can  = isset( $v['values']['can'] ) ? array_diff( array_intersect( $mine, $v['values']['can'] ), $own, array_keys( self::kept() ) ) : array();
		$off  = GuardNgin_Fix_Log::off( self::FIX );
		$soon = $off && ! empty( $off['first'] ) && $off['first'] > time() - WEEK_IN_SECONDS; // It is tried every night, and GuardNgin_Fixes::judge() says so.
		$day  = $off ? wp_date( 'Y-m-d', $off['time'] ) : '';
		$keep = 'The hosting company keeps ' . ( $not ? implode( ', ', $mine ) : ( 1 === count( $mine ) ? 'this value' : 'these values' ) ) . ', so GuardNgin cannot raise ' . ( 1 === count( $mine ) ? 'it.' : 'them.' );
		if ( ! $mine ) {
			$why = $not;
		} elseif ( GuardNgin_Fixes::is_open( self::FIX ) ) {
			$why = '';
		} elseif ( is_multisite() && ! is_main_site() ) {
			$why = 'GuardNgin raises them from the main website of this network, for all websites in it.';
		} elseif ( $off && 'undone' === $off['why'] ) {
			$why = 'Somebody took the higher values back on ' . $day . ', so GuardNgin does not raise them again by itself.';
		} elseif ( $off && ! $soon ) {
			$why = 'GuardNgin tried to raise them on ' . $day . ': ' . $off['message'];
		} else {
			$why = $can ? '' : $keep;
		}
		if ( '' !== $why ) {
			$why .= $mine && $not ? ' ' . $not : '';
			return $t::item( 'php-values', 'info', 'PHP values that stay lower than recommended: ' . count( $low ), implode( ', ', $list ) . '. ' . $why . ' The website works with them. When a large upload or a backup stops half-way, ask the hosting company to raise them, for the PHP version the website uses. Many hosting panels have a page for this.' ) + array( 'who' => 'team', 'where' => 'hosting' );
		}
		$rest = $can ? array_diff( $mine, $can ) : array();
		// GuardNgin_Fixes::PROMISES knows the first sentence.
		return $t::item( 'php-values', 'fix', 'PHP values are too low: ' . count( $mine ), implode( ', ', array_intersect_key( $list, array_flip( $mine ) ) ) . '. GuardNgin raises them by itself and tests the website.' . ( $rest ? ' The hosting company keeps ' . implode( ', ', $rest ) . '.' : '' ) . ( $not ? ' ' . $not : '' ), self::FIX );
	}

	/**
	 * The point says at once how it is now. Called when the line in the log is written, because the point looks at it.
	 */
	public static function look() {
		$item = self::$now ? self::point( self::$now ) : null;
		$item && GuardNgin_Results::replace( 'php', $item, true );
		self::$now = null;
	}

	/**
	 * The server itself gives enough now, so the line of GuardNgin is not needed any more. It could hold a value down that the hosting company
	 * raises later.
	 *
	 * @param array $v See point().
	 */
	public static function trim( $v ) {
		$keys = isset( $v['values']['server'] ) && ! GuardNgin_Site::readonly() && ! ( is_multisite() && ! is_main_site() ) && ! GuardNgin_Fixes::is_open( self::FIX ) ? self::keys() : array();
		$rest = array();
		foreach ( $keys as $k ) {
			$is = $v['values']['server'][ $k ];
			if ( null === $is || ! self::enough( $k, $is ) ) {
				$rest[] = $k;
			}
		}
		$rest === $keys || self::out( self::lines( $rest ) );
	}

	// ---------------------------------------------------------------- The change.

	/**
	 * Why can this file not be changed safely?
	 *
	 * @param string            $file Path.
	 * @param string|null|false $text Its text.
	 * @return string Empty = it can.
	 */
	private static function blocked( $file, $text ) {
		if ( false !== GuardNgin_Sight::ask( 'is_link', $file ) ) {
			return 'The file ' . basename( $file ) . ' is a link to another file.';
		}
		return false === $text || ! wp_is_writable( dirname( $file ) ) || ( null !== $text && ! wp_is_writable( $file ) ) ? 'WordPress may not change the file ' . basename( $file ) . '.' : '';
	}

	/**
	 * The rights of a file.
	 *
	 * @param string $file Path.
	 * @return int 0 = there is none.
	 */
	private static function mode( $file ) {
		clearstatcache( true, $file );
		return is_file( $file ) ? (int) GuardNgin_Sight::ask( 'fileperms', $file ) & 0777 : 0;
	}

	/**
	 * Raise them.
	 *
	 * @return array ok, message, old, new, later. waits = it is changed, and can be tested so many seconds later.
	 */
	public static function raise() {
		$r = self::write();
		if ( empty( $r['half'] ) && GuardNgin_Steps::going() === self::FIX ) {
			GuardNgin_Steps::cancel(); // The website gave another answer than in the request before, so the rule is not needed.
			GuardNgin_Ini_Rule::rest();
		}
		return $r;
	}

	/**
	 * See raise().
	 *
	 * @return array
	 */
	private static function write() {
		if ( is_multisite() && ! is_main_site() ) {
			return array( 'ok' => false, 'message' => 'The main website of this network does this for all websites in it. Press the button there.' );
		}
		return GuardNgin_Memory::timed(
			static function () {
				$v = self::ask();
				if ( ! isset( $v['values'] ) ) {
					return array( 'ok' => false, 'message' => 'The website did not say which PHP values a page has, so nothing was changed.', 'later' => 'night', 'unsure' => true );
				}
				self::$now = $v;
				$low       = array_diff_key( self::low( $v ), array( self::LEAVE => 1 ) );
				if ( ! $low ) {
					return array( 'ok' => true, 'message' => 'The PHP values of the website are high enough now, so GuardNgin changed nothing.' );
				}
				$h    = $v['values'];
				$was  = array( 'was' => array_intersect_key( $v, self::NEED ), 'here' => $h );
				$keys = array_diff( array_keys( $low ), array_diff( array_keys( $low ), $h['can'] ), array_keys( self::kept() ) );
				if ( ! $keys ) {
					return self::failed( 'The hosting company does not let a website change these values.', null, self::DAYS );
				}
				$file = dirname( GuardNgin_Headers::file() ) . '/' . $h['ini'][0];
				$text = GuardNgin_Htaccess::read( $file );
				$no   = self::blocked( $file, $text );
				if ( '' !== $no ) {
					return self::failed( $no, null, self::DAYS );
				}
				// What somebody else has written there and is high enough stays so. Perhaps the server has not read it yet.
				$set  = GuardNgin_Sight::ask( 'parse_ini_string', str_replace( self::block( $text ), '', (string) $text ), false, INI_SCANNER_NORMAL );
				$keys = array_values(
					array_filter(
						$keys,
						static function ( $k ) use ( $set ) {
							return ! isset( $set[ $k ] ) || ! self::enough( $k, $set[ $k ] );
						}
					)
				);
				if ( ! $keys ) {
					return self::failed( 'Higher values are in the file ' . basename( $file ) . ' already, and the server does not follow them.', null, true );
				}
				if ( null !== self::added( $text, array_merge( self::keys_of( self::block( $text ) ), $keys ) ) ) {
					// Nothing is written as long as a visitor could read it.
					$r = GuardNgin_Ini_Rule::ready( self::FIX, $file );
					if ( ! $r['ok'] ) {
						return empty( $r['half'] ) ? self::failed( $r['message'], null, $r['later'] ) : $r;
					}
					$text = GuardNgin_Htaccess::read( $file );
				}
				$own = self::block( $text );
				$new = self::added( $text, array_merge( self::keys_of( $own ), $keys ) );
				if ( null === $new ) {
					return self::failed( 'The file ' . basename( $file ) . ' has a line that PHP cannot read, or it counts only for one folder. So GuardNgin does not add anything to it.', null, self::DAYS );
				}
				$do = $was + array( 'keys' => $keys, 'block' => $own, 'time' => time() ) + GuardNgin_Memory::pages();
				if ( ! GuardNgin_Fixes::note( array(), $do ) ) {
					return self::failed( 'GuardNgin could not write down what it does.', null, true );
				}
				if ( ! self::keep( $file, $text, $own ) || ! GuardNgin_Htaccess::put( $file, $new, $text ) ) {
					return self::failed( 'WordPress could not change the file ' . basename( $file ) . '.', $do, true );
				}
				return self::tested( array( 'time' => time() ) + $do, true );
			}
		);
	}

	/**
	 * The values in a block.
	 *
	 * @param string $own See block().
	 * @return string[]
	 */
	private static function keys_of( $own ) {
		return '' === $own ? array() : self::keys( $own );
	}

	/**
	 * Keep the file as it is without the lines of GuardNgin.
	 *
	 * @param string      $file Path.
	 * @param string|null $text Text of now.
	 * @param string      $own  The lines of GuardNgin in it.
	 * @return bool Is it saved? Without this nothing may be changed.
	 */
	private static function keep( $file, $text, $own ) {
		$was  = get_option( self::COPY );
		$was  = is_array( $was ) && '' !== $own ? $was : array();
		$rest = null === $text ? null : str_replace( $own, '', $text );
		$copy = array(
			'file' => $file,
			'text' => '' === $rest && '' !== $own ? ( isset( $was['text'] ) ? $was['text'] : null ) : $rest,
			'mode' => empty( $was['mode'] ) ? self::mode( $file ) : $was['mode'],
			'kept' => self::kept(),
		);
		update_option( self::COPY, $copy, false );
		return GuardNgin_Lock::fresh( self::COPY ) === $copy;
	}

	/**
	 * Ask the website in new requests, until it says something.
	 *
	 * @return array See GuardNgin_Check_Php::ask(). Empty = no answer in the time of this request.
	 */
	private static function ask() {
		GuardNgin_Runner::load( 'php' ); // Only a round has loaded it already.
		for ( $n = 0, $v = array(); $n < GuardNgin_Memory::ASKS && ! $v && ( ! $n || GuardNgin_Htaccess::left() >= GuardNgin_Memory::ROOM ); $n++ ) {
			$n && GuardNgin_Rules::pause( 1 );
			$v = GuardNgin_Check_Php::ask( GuardNgin_Memory::ROOM );
		}
		return $v;
	}

	/**
	 * The change is there, or PHP was killed right before it. Test it, and keep it or take it back.
	 *
	 * @param array $old  Not used.
	 * @param array $new  was, here, keys, block, time, pages, shaky: see raise(). shut and round: see tested().
	 * @param bool  $back The test stops every time: only take it back.
	 * @return array As raise().
	 */
	public static function finish( $old, $new, $back ) {
		if ( $back ) {
			return self::failed( 'The test stopped every time.', $new, true );
		}
		return GuardNgin_Memory::timed(
			static function () use ( $new ) {
				return self::tested( $new, false );
			}
		);
	}

	// ---------------------------------------------------------------- The test.

	/**
	 * Can a visitor open the file? Most servers refuse it. Where one does not, only PHP itself may read it from now on.
	 *
	 * @param string $file Path.
	 * @return bool|null Null = no clear answer.
	 */
	private static function is_open( $file ) {
		$ask = static function () use ( $file ) {
			$r = GuardNgin_Htaccess::page(
				home_url( '/' . basename( $file ) ),
				static function ( $r ) {
					return false !== strpos( $r['body'], trim( self::BEGIN ) );
				},
				2
			);
			return ! $r['code'] || $r['code'] >= 500 ? null : (bool) $r['say'];
		};
		$is  = $ask();
		if ( $is && GuardNgin_Sight::can( 'chmod' ) && @chmod( $file, 0600 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- asked again.
			$is = $ask();
		}
		return $is;
	}

	/**
	 * Test the change in new requests, and keep what has an effect. First whether a visitor can open the file, and when PHP has read it
	 * again, what the website has and whether its pages are as before. On a slow website that needs more than one request of its own.
	 *
	 * @param array $new  See raise(). shut = no visitor can open the file. pages = those that are not tested yet. round = requests until now.
	 * @param bool  $busy Has this request asked the website something already? If not, its first question always comes.
	 * @return array
	 */
	private static function tested( $new, $busy ) {
		$file = self::file();
		if ( ! array_intersect( $new['keys'], self::keys() ) ) {
			return self::failed( 'The change was gone before its test.', $new, 'night' );
		}
		$may = static function () use ( &$busy ) {
			$is   = ! $busy || GuardNgin_Htaccess::left() >= GuardNgin_Memory::ROOM;
			$busy = true;
			return $is;
		};
		if ( empty( $new['shut'] ) ) {
			// PHP can have been killed before the time was written down.
			$new['time'] = max( $new['time'], (int) GuardNgin_Sight::ask( 'filemtime', $file ) );
			$is          = $may() ? self::is_open( $file ) : null;
			if ( $is ) {
				return self::failed( 'On this server a visitor could open the file ' . basename( $file ) . '.', $new, self::DAYS );
			}
			if ( null === $is ) {
				return self::later( $new );
			}
			$new['shut'] = true;
		}
		// Every process of PHP must have read the file again.
		$wait = $new['time'] + $new['here']['ini'][1] + MINUTE_IN_SECONDS - time();
		if ( $wait > 0 ) {
			return array( 'ok' => true, 'waits' => $wait, 'new' => $new, 'message' => 'The PHP values are raised. The server follows after some minutes, and GuardNgin tests it then.' );
		}
		if ( ! $may() ) {
			return self::later( $new );
		}
		$v = self::ask();
		if ( ! isset( $v['values'] ) ) {
			return self::failed( 'The website did not say which PHP values a page has with it.', $new, 'night' );
		}
		foreach ( $new['was'] as $k => $is ) {
			if ( isset( $v[ $k ] ) && self::is_less( $k, $v[ $k ], $is ) ) {
				return self::failed( 'This value is lower with it: ' . $k . '.', $new, false );
			}
		}
		$no   = array_values( array_intersect( $new['keys'], array_keys( self::low( $v ) ) ) );
		$good = array_values( array_diff( $new['keys'], $no ) );
		if ( ! $good ) {
			return self::failed( 'The server does not follow the file ' . basename( $file ) . '.', $new, self::DAYS );
		}
		foreach ( $new['pages'] as $url => $was ) {
			for ( $n = 0, $ok = false; $n < GuardNgin_Memory::ASKS && ! $ok; $n++ ) {
				if ( ! $may() ) {
					return self::later( $new );
				}
				$n && GuardNgin_Rules::pause( 1 );
				$is = GuardNgin_Memory::page( $url );
				$ok = $is[0] === $was[0] && ( $is[1] || ! $was[1] );
			}
			if ( ! $ok ) {
				$bad = ! $new['shaky'] && ( $is[0] >= 500 || $is[0] === $was[0] );
				return self::failed( $bad ? 'This page had an error with it: ' . $url . '.' : 'The website gave no clear answer.', $new, $bad ? false : 'night' );
			}
			unset( $new['pages'][ $url ] );
		}
		if ( $no ) {
			// Without effect, so these lines go, and GuardNgin does not write them again every night.
			$copy         = (array) get_option( self::COPY );
			$copy['kept'] = array_fill_keys( $no, time() ) + self::kept();
			update_option( self::COPY, $copy, false );
			self::out( self::lines( array_diff( self::keys(), $no ) ) );
		}
		self::$now = $v;
		$say       = array();
		foreach ( $good as $k ) {
			$say[] = $k . ' ' . $v[ $k ] . ' (before ' . $new['was'][ $k ] . ')';
		}
		return array(
			'ok'      => true,
			'message' => 'These PHP values are higher now: ' . implode( ', ', $say ) . '.' . ( $no ? ' The hosting company keeps ' . implode( ', ', $no ) . '.' : '' ) . ( GuardNgin_Ini_Rule::has( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) ) ? ' A rule in the file .htaccess closes the file ' . basename( $file ) . ' for visitors.' : '' ),
			'old'     => array(),
			'new'     => array_intersect_key( $new, array( 'was' => 1, 'here' => 1, 'keys' => 1 ) ),
			'quiet'   => true,
		);
	}

	/**
	 * The time of this request is up, or the website gave no answer: the test goes on in the next one.
	 *
	 * @param array $new See tested().
	 * @return array
	 */
	private static function later( $new ) {
		$round = isset( $new['round'] ) ? $new['round'] : 0;
		if ( $round >= GuardNgin_Memory::ROUNDS ) {
			return self::failed( 'The website was too slow for the test.', $new, true );
		}
		return array( 'ok' => true, 'waits' => 1, 'message' => 'The PHP values are raised. The website is slow, so GuardNgin goes on with the test in a new request.', 'new' => array( 'round' => $round + 1 ) + $new );
	}

	/**
	 * It did not work: take the change back.
	 *
	 * @param string          $why   One sentence.
	 * @param array|null      $new   See raise(). Null = nothing was changed yet.
	 * @param bool|int|string $later Is it tried again? See GuardNgin_Fixes::until(). night = the website gave no clear answer.
	 * @return array
	 */
	private static function failed( $why, $new, $later ) {
		$left = $new ? self::out( $new['block'] ) : array();
		if ( $new ) {
			self::$now = self::before( $new );
		}
		$shut = GuardNgin_Ini_Rule::rest();
		return array( 'ok' => false, 'message' => $why . ( $left ? ' WordPress could not take the change back: ' . implode( ', ', $left ) . '.' : ( $shut ? ' Everything else is as before, and visitors still cannot open the file ' . basename( self::file() ) . '.' : ' Everything is as before.' ) ) ) + ( $later ? array( 'later' => $later ) : array() ) + ( 'night' === $later ? array( 'unsure' => true ) : array() );
	}

	/**
	 * The values as they were. PHP says the higher ones for some minutes more.
	 *
	 * @param array $new See raise().
	 * @return array For point().
	 */
	private static function before( $new ) {
		return $new['was'] + array( 'values' => $new['here'] );
	}

	// ---------------------------------------------------------------- The way back.

	/**
	 * Undo.
	 *
	 * @param array $new See raise().
	 * @return array ok, message.
	 */
	public static function undo( $new ) {
		$left      = self::out();
		self::$now = $left ? null : self::before( $new );
		$shut      = ! $left && GuardNgin_Ini_Rule::rest();
		return $left ? array( 'ok' => false, 'message' => 'WordPress could not change this: ' . implode( ', ', $left ) . '.' ) : array( 'ok' => true, 'message' => 'GuardNgin took its lines back. In some minutes the website has the PHP values of the hosting company again.' . ( $shut ? ' Other settings are still there, so visitors still cannot open the file ' . basename( self::file() ) . '.' : '' ) );
	}

	/**
	 * Take the lines away, or put others in their place. Only what is between the own first and last line, and only when nobody else has
	 * written something there.
	 *
	 * @param string $block These come in their place.
	 * @return array Files where that was not possible.
	 */
	public static function out( $block = '' ) {
		$copy = get_option( self::COPY );
		$file = self::file();
		$text = GuardNgin_Htaccess::read( $file );
		$own  = self::block( $text );
		$left = array();
		if ( '' !== $own ) {
			$rest = str_replace( $own, $block, $text );
			if ( '' === $block && isset( $copy['text'] ) && self::added( $copy['text'], self::keys( $text ) ) === $text ) {
				$rest = $copy['text']; // Nobody else has changed it since, so it is exactly as before.
			} elseif ( '' === $rest ) {
				$rest = null; // A file that GuardNgin has made goes.
			}
			if ( ! GuardNgin_Htaccess::put( $file, $rest, $text ) ) {
				$left[] = $file;
			}
		} elseif ( false === $text && $copy || false !== strpos( (string) $text, trim( self::BEGIN ) ) ) {
			$left[] = $file;
		}
		if ( '' === $block && ! $left ) {
			if ( ! empty( $copy['mode'] ) && 0600 === self::mode( $file ) && 0600 !== $copy['mode'] ) {
				@chmod( $file, $copy['mode'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- see is_open().
			}
			delete_option( self::COPY );
		}
		return $left;
	}
}
