<?php
/**
 * Module: pictures. WebP copies, the rule that sends them, large originals, and other picture plugins.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Check_Pictures
 */
class GuardNgin_Check_Pictures {

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'plugins', 'uploads', 'progress', 'problems' );
	}

	/**
	 * Other picture plugins, and what this server can do.
	 *
	 * @return array
	 */
	public static function plugins() {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$all  = GuardNgin_Pictures::others();
		$list = array_diff( $all, GuardNgin_Pictures::WIDER );
		if ( $all && ! $list ) {
			// These do much more than pictures, so there is nothing to replace.
			$out[] = $t::item( 'pictures-new', 'info', 'New pictures are made smaller by ' . implode( ', ', $all ), 'So GuardNgin leaves them alone.' );
		} elseif ( $list ) {
			$out[] = $t::tip(
				'pictures-plugin',
				'GuardNgin can replace this: ' . implode( ', ', $list ),
				'While it is active, GuardNgin leaves new images alone, so that no image is compressed twice. First make sure that the WebP copies and the rule for them are there. A plugin that also sends the images from its own servers does more than GuardNgin.',
				'Your website uses the plugin ' . implode( ' and ', $list ) . ' to make images smaller. GuardNgin can do this now, so you can switch that plugin off. The images stay as they are.'
			);
		} elseif ( ! GuardNgin_Pictures::engine() ) {
			// With an engine, the walk through uploads says it: there it is known whether browsers get the copies.
			$out[] = $t::item( 'pictures-new', 'ask', 'This server cannot make WebP copies', 'It needs the PHP module imagick or gd with WebP. Ask the hosting company to turn it on.' );
		}
		return $out;
	}

	/**
	 * Walk through uploads: pictures without a copy, the biggest ones, and the copies of reSmush.it.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function uploads( $job ) {
		$t          = 'GuardNgin_Tools';
		$job->data += array( 'at' => '', 'n' => 0, 'no' => 0, 'big_no' => 0, 'size' => 0, 'pair' => '', 'big' => array(), 'old' => 0, 'old_size' => 0, 'tested' => false );
		$d          = &$job->data;
		if ( ! $d['tested'] ) {
			$all = $t::walk(
				wp_get_upload_dir()['basedir'],
				static function ( $f ) use ( &$d ) {
					$old = false !== stripos( $f->getFilename(), '-unsmushed.' );
					if ( ( ! $old && ! preg_match( '~\.(jpe?g|png)$~i', $f->getFilename() ) ) || ! $f->isFile() ) {
						return;
					}
					if ( $old ) {
						++$d['old'];
						$d['old_size'] += $f->getSize();
						return;
					}
					$p = $f->getPathname();
					if ( GuardNgin_Pictures::is_protected( $p ) ) {
						return;
					}
					++$d['n'];
					if ( $f->getSize() > MB_IN_BYTES ) {
						$d['big'][ GuardNgin_Tools::short( $p ) ] = $f->getSize();
						arsort( $d['big'] );
						$d['big'] = array_slice( $d['big'], 0, 10, true );
					}
					if ( GuardNgin_Sight::is_file( $p . '.webp' ) ) {
						$d['pair'] = $d['pair'] ? $d['pair'] : $p;
					} elseif ( ! GuardNgin_Sight::is_file( preg_replace( '~\.\w+$~', '.webp', $p ) ) ) {
						++$d['no'];
						if ( $f->getSize() > 100 * KB_IN_BYTES ) {
							++$d['big_no'];
							$d['size'] += $f->getSize();
						}
					}
				},
				$d['at']
			);
			$d['tested'] = $all;
			if ( ! $all || ! GuardNgin_Job::more( 4 ) ) {
				return null;
			}
		}
		// In the request that updates GuardNgin the class of the version before is still in memory.
		if ( $d['pair'] && ! isset( $d['served'] ) && class_exists( 'GuardNgin_Rules', false ) && method_exists( 'GuardNgin_Rules', 'settling' ) && GuardNgin_Rules::settling() ) {
			return null;
		}
		$ours   = GuardNgin_Pictures::engine() && ! GuardNgin_Pictures::others();
		$served = isset( $d['served'] ) ? $d['served'] : null;
		$older  = $ours && ! $served && $d['pair'] && class_exists( 'GuardNgin_Rules', false ) && method_exists( 'GuardNgin_Rules', 'older_fails' ) && GuardNgin_Rules::older_fails( $d['pair'] );
		if ( ! $served && ! $older && $d['pair'] ) {
			$served = self::served( $d['pair'] );
			if ( ! empty( $served['old'] ) && in_array( 'webp', GuardNgin_Rules::here(), true ) && ! GuardNgin_Rules::blocked() && ! GuardNgin_Lock::fresh( GuardNgin_Rules::OPEN ) ) {
				// Our own rule does harm here: out, without waiting for a person. The upkeep does it, and then this goes on.
				$d['served'] = $served;
				return null;
			}
		}
		$rule = array();
		if ( $older ) {
			$rule = $t::item( 'pictures-rule', 'fix', 'The rule for WebP copies needs its newer lines', 'This server mixes up the types of the images and their copies. GuardNgin writes the newer lines, tests them on the website, and puts the old ones back when they do not work.', 'webp-rule' );
		} elseif ( $ours ) {
			$rule = self::copies( $served, $d['n'] );
		}
		$out  = array();
		// After the test: now it is known whether browsers get the copies. When they do, progress() says how far it is.
		if ( ! GuardNgin_Old_Pictures::may() ) {
			$out[] = $t::item( 'pictures-webp', $d['big_no'] ? 'info' : 'ok', 'Pictures without a WebP copy: ' . $d['no'] . ' of ' . $d['n'], $d['big_no'] ? $d['big_no'] . ' of them are over 100 KB, together ' . $t::mb( $d['size'] ) . '. No copy is made when it would save less than 10%.' : '' );
		}
		if ( $rule ) {
			$out[] = $rule;
		} elseif ( $d['pair'] ) {
			$out[] = $served;
		} elseif ( ! self::rule() ) {
			$out[] = $t::item( 'pictures-rule', 'info', 'No rule for WebP copies in .htaccess', 'Not needed before there are copies.' );
		}
		if ( $d['big'] ) {
			$list = array();
			foreach ( array_slice( $d['big'], 0, 5, true ) as $name => $size ) {
				$list[] = $name . ' ' . $t::mb( $size );
			}
			$out[] = $t::item( 'pictures-big', 'info', 'Biggest picture: ' . $t::mb( reset( $d['big'] ) ), implode( ', ', $list ) );
		}
		$active = in_array( 'reSmush.it', GuardNgin_Pictures::others(), true );
		if ( $d['old'] || $active ) {
			// lane resmush: where GuardNgin deletes the plugin by itself, no button is needed that only switches it off.
			$button = $active && ( is_multisite() || ! wp_is_file_mod_allowed( 'guardngin_goes' ) );
			$out[] = $t::item( 'pictures-resmushit', 'info', 'reSmush.it is ' . ( $active ? 'active' : ( GuardNgin_Goes::here( 'resmushit' ) ? 'off' : 'gone' ) ) . ', its copies of old originals: ' . $d['old'], $t::mb( $d['old_size'] ) . ' in files with the name -unsmushed. They are the only good originals: ask the hosting company for a copy before anybody deletes them.' . ( $button ? ' The button only switches the plugin off. It deletes nothing.' : '' ), $button ? 'resmushit-off' : '' );
		}
		return $out;
	}

	/**
	 * Old pictures: every day, because the work goes on every night.
	 *
	 * @return array
	 */
	public static function progress() {
		$s    = GuardNgin_Old_Pictures::state();
		$used = GuardNgin_Old_Pictures::used( $s );
		if ( ! GuardNgin_Old_Pictures::may() ) {
			return $used ? array( self::used_up() ) : array(); // Emails and orders stop also on a website without copies.
		}
		return self::judge_progress( GuardNgin_Pictures::saved(), $s + array( 'used' => $used, 'stuck' => ! GuardNgin_Pictures::mend() ) );
	}

	/**
	 * The space of the website is almost used up.
	 *
	 * @return array Item.
	 */
	private static function used_up() {
		return GuardNgin_Tools::item( 'pictures-space', 'ask', 'The space of this website is almost used up', 'Less than 100 MB are left, or not even 10 MB could be written. Emails, orders, uploads and backups need this space too, and stop when it is used up. Ask the hosting company today for more space, or what fills it. After that press "Check again".' ) + array( 'now' => true );
	}

	/**
	 * How far the copies are, and what they save for visitors.
	 *
	 * @param array $n Numbers of GuardNgin_Pictures::saved().
	 * @param array $s State of the job at night.
	 * @return array
	 */
	public static function judge_progress( $n, $s ) {
		$t = 'GuardNgin_Tools';
		if ( null === $n['all'] ) {
			return array( $t::item( 'pictures-webp', 'ask', 'The pictures could not be counted', 'The database gave no answer. Check again.' ) + array( 'unknown' => 'try' ) );
		}
		$wait  = $n['all'] - $n['done'];
		$none  = $n['done'] - $n['copies'];
		$s    += array( 'last' => 0, 'seen' => 0, 'wait' => 0, 'used' => false );
		$again = $s['wait'] > time();
		$text  = $wait ? $wait . ' of ' . $n['all'] . ' images ' . ( 1 === $wait ? 'waits' : 'wait' ) . '. ' . self::progress_words( $s, $again, $wait ) : '';
		$text .= $none ? ' ' . $none . ' are done but have no copy: it would save less than 10%, or the image was left out.' : '';
		$out   = array();
		if ( $n['all'] || ! $n['left'] ) {
			$out[] = $t::item( 'pictures-webp', $wait ? 'info' : 'ok', $n['copies'] . ' of ' . $n['all'] . ' pictures in the media library have a WebP copy', trim( 'Each image counts once, with all its sizes. ' . $text ) );
		}
		if ( $n['left'] ) {
			$out[] = $t::item( 'pictures-nobody', 'info', $n['left'] . ( 1 === $n['left'] ? ' picture is' : ' pictures are' ) . ' left out: their author may not upload files', 'That can be a customer, or an account from before. So GuardNgin does not touch them. To take them in, give them another author in the media library.' );
		}
		if ( $wait && 'folder' === $s['stop'] ) {
			$out[] = $t::item( 'pictures-space', 'ask', 'Copies of pictures wait: PHP may not write in the uploads folder', 'New uploads may not work either. Ask the hosting company to correct the rights of that folder.' );
		} elseif ( $s['used'] ) {
			$out[] = self::used_up();
		} elseif ( $wait && ( 'space' === $s['stop'] || $again ) ) {
			$out[] = $t::item( 'pictures-space', 'ask', 'The space of this website is nearly full, so copies of pictures wait', 'Emails, orders, uploads and backups need this space too, and stop when it is used up. Ask the hosting company for more space, or what fills it. GuardNgin leaves the rest of it alone. ' . ( $again ? 'It tries again, but not before ' . wp_date( 'Y-m-d', $s['wait'] ) . '.' : 'It looks again every time before it makes copies.' ) );
		}
		$less = $n['before'] ? (int) round( 100 * ( 1 - $n['after'] / $n['before'] ) ) : 0;
		if ( $less > 0 ) {
			$out[] = $t::item( 'pictures-saved', 'ok', 'Pictures are ' . $less . '% smaller for visitors', 'All sizes of ' . $n['done'] . ' images together: ' . $t::mb( $n['before'] ) . ' before, ' . $t::mb( $n['after'] ) . ' now. The original images stay, so the copies use ' . $t::mb( $n['disk'] ) . ' more space on the server.' );
		}
		return $out;
	}

	/**
	 * When the pictures that wait get their turn.
	 *
	 * @param array $s     State of the job.
	 * @param bool  $again The disk was full, and the week is not over.
	 * @param int   $wait  Pictures that wait.
	 * @return string
	 */
	private static function progress_words( $s, $again, $wait ) {
		if ( $again || ! empty( $s['stuck'] ) || in_array( $s['stop'], array( 'space', 'folder' ), true ) ) {
			return 'GuardNgin cannot make their copies now, see below.';
		}
		if ( $s['last'] && $s['last'] < time() - GuardNgin_Old_Pictures::NIGHTS * DAY_IN_SECONDS ) {
			return 'The job for them did not run since ' . wp_date( 'Y-m-d', $s['last'] ) . '. WordPress starts it when somebody opens the website. A real cron job of the hosting company helps.';
		}
		$day  = $s['last'] > $s['seen'] && $s['seen'] && empty( $s['hand'] );
		$n    = GuardNgin_Old_Pictures::nights( $wait, $s );
		$text = $n ? 'About ' . $n . ' more ' . ( $day ? 'day' : 'night' ) . ( 1 === $n ? '' : 's' ) . '. ' : '';
		$text .= $day ? 'Nobody opened the website in the last nights, so GuardNgin works by day, a few at a time.' : 'GuardNgin makes their copies at night, a few at a time.';
		$why  = GuardNgin_Pictures_Now::WHY;
		return $text . ( isset( $why[ $s['stop'] ] ) ? ' The last time it stopped early, because ' . $why[ $s['stop'] ] . '.' : '' );
	}

	/**
	 * Do new pictures get a copy, and do browsers get it? Only for a website where GuardNgin makes the copies.
	 *
	 * @param array|null $served Result of the test with a picture that has a copy. Null = there is none.
	 * @param int        $n      Pictures in uploads.
	 * @return array
	 */
	public static function copies( $served, $n ) {
		$t   = 'GuardNgin_Tools';
		$ok  = $served ? 'ok' === $served['status'] : null;
		$bad = $served && 'ask' === $served['status'];
		if ( $ok || $bad ) {
			GuardNgin_Rules::set_sending( $ok ? 'yes' : ( in_array( GuardNgin_Rules::why_not( 'webp' ), array( 'server', 'undone', 'cdn', 'cache' ), true ) ? 'no' : null ) );
		}
		$dark = isset( $served['unknown'] );
		if ( $ok || ( ! $bad && ! $dark && 'yes' === GuardNgin_Rules::sending() ) ) {
			return $t::item( 'pictures-rule', 'ok', 'New pictures get a WebP copy, and browsers get it', $served && ! $ok ? $served['title'] . '.' : ( class_exists( 'GuardNgin_Rules', false ) && method_exists( 'GuardNgin_Rules', 'is_kept' ) && GuardNgin_Rules::is_kept() ? 'The server may call a copy jpeg. Browsers show it all the same. The newer lines against that do not work here.' : '' ) );
		}
		$why = GuardNgin_Rules::why_not( 'webp' );
		if ( $bad && ! empty( $served['old'] ) && 'cache' !== $why ) {
			// Old browsers get a picture that they cannot show, and not because of us. No copy may be added.
			GuardNgin_Rules::set_sending( 'no' );
			return $served;
		}
		if ( in_array( $why, array( 'cdn', 'cache' ), true ) ) {
			return $t::item( 'pictures-cdn', 'ask', 'cache' === $why ? 'GuardNgin took its rule for WebP out: browsers that cannot show WebP got it too' : 'New pictures get no WebP copy: a cache or CDN in front could mix up the two kinds', ( 'cache' === $why ? GuardNgin_Rules::MIXED . ' Clear that cache once. ' : '' ) . 'The images work as before. Ask the hosting company, or whoever looks after the CDN, whether it keeps two versions of one address (Vary: Accept), or let the CDN make WebP itself.' );
		}
		if ( GuardNgin_Lock::fresh( GuardNgin_Rules::OPEN ) ) {
			return $t::item( 'pictures-rule', 'info', 'The rule for WebP copies waits: uploads/.htaccess is not in order yet', 'See the part Files.' );
		}
		$lost = 'server' === $why || GuardNgin_Rules::here() ? array() : GuardNgin_Parents::lost();
		$look = $lost ? array( 'confirm' => GuardNgin_Parents::CONFIRM ) : array();
		if ( 'undone' === $why ) {
			return $look + $t::item( 'pictures-rule', 'info', 'New pictures get no WebP copy: the rule for browsers was taken out', 'Somebody used Undo. The button writes the rule again.' . ( $lost ? ' ' . GuardNgin_Parents::warning( $lost ) : '' ), 'webp-rule' );
		}
		if ( 'server' === $why ) {
			if ( GuardNgin_Rules::is_part() ) {
				return $t::item( 'pictures-rule', 'info', 'New pictures get no WebP copy until the main site of this network has the rule for it' );
			}
			return array_merge(
				$t::item( 'pictures-not-sent', 'info', 'New pictures get no WebP copy here, because this server does not send them', trim( GuardNgin_Rules::blocked() . ' The images work as before. For smaller images ask the hosting company for a rule in uploads: when a browser accepts WebP and photo.jpg.webp exists, send that file for photo.jpg, with Vary: Accept.' ) ),
				array( 'rule' => implode( "\n", GuardNgin_Rules::lines( array( 'webp' ) ) ) )
			);
		}
		if ( $dark ) {
			return $served; // The website did not answer now. What it did the last time is no answer.
		}
		if ( ! $n || 'picture' === $why ) {
			return $t::item( 'pictures-rule', 'info', 'The rule for WebP copies comes with the first picture that can be used for a test' );
		}
		if ( $lost ) {
			GuardNgin_Rules::set_sending( 'no' );
			return $look + $t::item( 'pictures-rule', 'ask', 'New pictures get no WebP copy yet: a person must look at the rules above uploads', 'GuardNgin can write a rule in uploads/.htaccess that sends the copies. ' . GuardNgin_Parents::warning( $lost ), 'webp-rule' );
		}
		return $t::item( 'pictures-rule', 'fix', 'Browsers do not get WebP copies of the pictures yet', 'GuardNgin writes a rule in uploads/.htaccess, tests it on the website with one image, and takes it out again when it does not work.', 'webp-rule' );
	}

	/**
	 * Does a browser really get the WebP copy, and an old browser the picture itself?
	 *
	 * @param string $file Picture with a copy.
	 * @return array
	 */
	private static function served( $file ) {
		$t   = 'GuardNgin_Tools';
		$up  = wp_get_upload_dir();
		$url = $up['baseurl'] . str_replace( '%2F', '/', rawurlencode( substr( wp_normalize_path( $file ), strlen( wp_normalize_path( $up['basedir'] ) ) ) ) );
		$is  = array();
		$old = 'image/png,image/jpeg';
		// The newer lines do not work here, and with the older ones the server may call a copy jpeg.
		$kept = class_exists( 'GuardNgin_Rules', false ) && method_exists( 'GuardNgin_Rules', 'is_kept' ) && GuardNgin_Rules::is_kept();
		foreach ( array( 'image/webp,*/*', $old, $old ) as $n => $accept ) {
			if ( 2 === $n && 'webp' !== $is[1] ) {
				break; // Asked twice only when the answer is bad.
			}
			$r    = $t::get( $url, array( 'timeout' => 6, 'headers' => array( 'Accept' => $accept ), 'limit_response_size' => 2048 ) );
			$type = isset( $r['headers']['content-type'] ) ? $r['headers']['content-type'] : '';
			$webp = false !== strpos( is_array( $type ) ? end( $type ) : $type, 'webp' );
			if ( ( $n || $kept ) && '' !== $r['body'] ) {
				// What the browser gets counts here, not how the server calls it.
				$webp = 1 === preg_match( '~^RIFF....WEBP~s', $r['body'] );
			}
			$is[ min( 1, $n ) ] = 200 === $r['code'] ? ( $webp ? 'webp' : 'other' ) : 'error';
		}
		return self::judge_served( $is[0], $is[1], self::rule() );
	}

	/**
	 * Result of the two requests.
	 *
	 * @param string $new  Answer for a new browser: webp, other or error.
	 * @param string $old  Answer for an old browser.
	 * @param bool   $rule A rule is in .htaccess.
	 * @return array
	 */
	public static function judge_served( $new, $old, $rule ) {
		$t = 'GuardNgin_Tools';
		if ( 'webp' === $old ) {
			return array( 'old' => true ) + $t::item( 'pictures-rule', 'ask', 'Old browsers get a WebP picture too, and cannot show it', 'Ask the hosting company to correct the rule: it must look at the Accept header of the browser, and a CDN or cache must keep the two apart (Vary: Accept).' );
		}
		if ( 'webp' === $new ) {
			return $t::item( 'pictures-rule', 'ok', 'Browsers get the WebP copies' );
		}
		if ( 'error' === $new ) {
			return $t::item( 'pictures-rule', 'info', 'It could not be tested whether browsers get the WebP copies' ) + array( 'unknown' => 'try' );
		}
		return $t::item( 'pictures-rule', 'ask', $rule ? 'The rule for WebP is there, but browsers do not get the copies' : 'WebP copies exist, but nothing sends them to browsers', $rule ? 'Clear the cache or CDN first. If that does not help, ask the hosting company to add the rule to the web server: Nginx does not read .htaccess.' : 'Ask the hosting company for a rule in uploads: when a browser accepts WebP and photo.jpg.webp exists, send that file for photo.jpg, with Vary: Accept.' );
	}

	/**
	 * Is there a rule for WebP copies in .htaccess?
	 *
	 * @return bool
	 */
	private static function rule() {
		foreach ( array( wp_get_upload_dir()['basedir'], WP_CONTENT_DIR, untrailingslashit( ABSPATH ) ) as $dir ) {
			$text = GuardNgin_Sight::text( $dir . '/.htaccess' );
			if ( preg_match( '~^\s*RewriteRule\s.*\.webp~mi', $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Pictures that failed, were left out, or wait too long.
	 *
	 * @return array
	 */
	public static function problems() {
		global $wpdb;
		$t   = 'GuardNgin_Tools';
		$out = array();
		foreach ( array( GuardNgin_Pictures::FAILED => array( 'pictures-failed', 'ask', 'Pictures that failed', 'An image that cannot be read is broken: upload it again.' ), GuardNgin_Pictures::LEFT => array( 'pictures-left', 'info', 'Pictures that were left out', 'They work, but have no copy.' ) ) as $key => $say ) {
			$list = array();
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = %s ORDER BY meta_id DESC LIMIT 100", $key ) ) as $value ) {
				$list = array_merge( $list, (array) maybe_unserialize( $value ) );
			}
			if ( $list ) {
				$out[] = $t::item( $say[0], $say[1], $say[2] . ': ' . count( $list ), $t::join( $list, 8 ) . '. ' . $say[3] );
			}
		}
		$out = array_merge( $out, self::remade() );
		// A timer that was lost is planned again here.
		if ( ! GuardNgin_Pictures::mend() ) {
			$out[] = $t::item( 'pictures-timer', 'ask', 'WordPress does not take the timer of GuardNgin for new pictures', 'New images get no WebP copy, and work all the same. Something on this website refuses this timer. Look for a plugin that changes the timers of WordPress.' );
			return $out;
		}
		$next = wp_next_scheduled( GuardNgin_Pictures::HOOK );
		$day  = time() - DAY_IN_SECONDS;
		if ( wp_doing_cron() ) {
			// The timer works now, but perhaps nobody opened the website for days, and the others come after this one. A timer that
			// was due before the last round had its chance.
			$day = min( $day, max( GuardNgin_Clock::last( 'daily' ), GuardNgin_Clock::last( 'weekly' ) ) - HOUR_IN_SECONDS );
		}
		// On a full disk they wait for space, and progress() says so.
		if ( ! $next || $next > $day || GuardNgin_Old_Pictures::state()['wait'] >= time() ) {
			return $out;
		}
		$late = 0;
		foreach ( GuardNgin_Pictures::rows( GuardNgin_Pictures::QUEUE, 200 ) as $row ) {
			$late += ! empty( $row['time'] ) && $row['time'] < time() - DAY_IN_SECONDS ? 1 : 0;
		}
		if ( $late && self::others_late( $day ) ) {
			$out[] = $t::item( 'pictures-late', 'ask', 'New pictures that wait for more than a day: ' . $late, 'The timer of WordPress may not work. Ask the hosting company whether wp-cron.php of this website runs.' );
		} elseif ( $late ) {
			$out[] = $t::item( 'pictures-timer', 'ask', 'The timer of GuardNgin for new pictures did not run for a day', 'Images that wait: ' . $late . '. The other timers of WordPress run, so the hosting company has nothing to do here. Look for a plugin that stops this one.' );
		}
		return $out;
	}

	/**
	 * Are timers of others late too?
	 *
	 * @param int $day They should have run before this time.
	 * @return bool
	 */
	private static function others_late( $day ) {
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			if ( $time < $day && preg_grep( '~guardngin~', array_keys( (array) $hooks ), PREG_GREP_INVERT ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Pictures whose sizes a plugin makes again in every page, proven in the last week. See GuardNgin_Pictures::uploaded().
	 *
	 * @return array
	 */
	private static function remade() {
		$files = array();
		$by    = array();
		foreach ( GuardNgin_Pictures::rows( GuardNgin_Pictures::REMADE, 200 ) as $id => $row ) {
			if ( $row && $row['n'] >= GuardNgin_Pictures::PROVEN && $row['last'] > time() - WEEK_IN_SECONDS ) {
				$files[] = wp_basename( (string) get_attached_file( $id ) );
				$by[]    = $row['by'] ? GuardNgin_Over::plugin( $row['by'] ) : '';
			}
		}
		if ( ! $files ) {
			return array();
		}
		$t     = 'GuardNgin_Tools';
		$what  = 1 === count( $files ) ? 'one picture' : count( $files ) . ' pictures';
		$title = in_array( '', $by, true ) ? 'The sizes of ' . $what . ' are made again and again' : 'A plugin makes the sizes of ' . $what . ' again and again';
		$by    = array_unique( array_filter( $by ) );
		return array( $t::item( 'pictures-remade', 'info', $title, $t::join( $files, 5 ) . '. That makes uncached pages slower. The new files are always the same as the old ones.' . ( $by ? ' It comes from: ' . $t::join( $by, 5 ) . '.' : '' ) ) + array( 'who' => 'team' ) );
	}
}
