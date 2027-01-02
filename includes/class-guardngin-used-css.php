<?php
/**
 * Reduced CSS of WP Rocket: pages whose job got lost are started again.
 *
 * WP Rocket makes the reduced CSS of a page on its own server and keeps one row per page. A row "in-progress" is only taken
 * further by one job of its queue. When that job is lost, nothing ever looks at the row again, and the page loads all CSS for
 * good. "Clear used CSS" in WP Rocket leaves such a row alone too.
 *
 * WP Rocket stays the owner: a page is started again through its own function, a few per run, three times at most. No row is
 * ever deleted. Runs only on the timer.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';

// Loaded late: in the request that updates GuardNgin itself, the version of before has started and does not know it.
require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Used_Css
 */
class GuardNgin_Used_Css {

	/**
	 * Option: pages (id of the row => url, mobile, n = tries, time = last try), good = pages that got their CSS and are not in
	 * History yet, since = the first of them, last = the last one.
	 */
	const STATE = 'guardngin_used_css';

	/** Name of the timer, as GuardNgin_Schedule::CSS. */
	const HOOK = 'guardngin_used_css';

	/** Tries for each page, one a day. */
	const TRIES = 3;

	/** Pages started again in one run. The next ones only come when one of so many got through. */
	const RUN = 10;

	/**
	 * Is this function of WP Rocket on, with a table that says how far a page is?
	 *
	 * @return array Columns of the table, empty when there is nothing to do.
	 */
	private static function columns() {
		global $wpdb;
		$c = (array) get_option( 'wp_rocket_settings', array() );
		if ( ! GuardNgin_Tools::active( 'wp-rocket/wp-rocket.php' ) || empty( $c['remove_unused_css'] ) || get_option( 'wp_rocket_no_licence' ) || get_transient( 'wp_rocket_no_licence' ) ) {
			return array();
		}
		// WP Rocket switches it off without changing the setting, such as after the end of the licence.
		if ( function_exists( 'get_rocket_option' ) && ! get_rocket_option( 'remove_unused_css' ) ) {
			return array();
		}
		$table = self::table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		$all = (array) $wpdb->get_col( "SHOW COLUMNS FROM `$table`" ); // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix.
		// Before 3.11 there was no queue.
		return array_diff( array( 'id', 'url', 'is_mobile', 'status', 'modified' ), $all ) ? array() : $all;
	}

	/**
	 * The table of WP Rocket.
	 *
	 * @return string
	 */
	private static function table() {
		return $GLOBALS['wpdb']->prefix . 'wpr_rucss_used_css';
	}

	/**
	 * Rows of the table.
	 *
	 * @param array      $columns See columns().
	 * @param array|null $ids     These rows, whatever their status is. Null = all that are not ready, the oldest first.
	 * @return array Id => row.
	 */
	private static function rows( $columns, $ids = null ) {
		global $wpdb;
		$table = self::table();
		$what  = 'id, url, is_mobile, status, modified' . ( in_array( 'next_retry_time', $columns, true ) ? ', next_retry_time' : '' );
		$which = null === $ids ? "status <> 'completed' ORDER BY modified, id LIMIT 500" : 'id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')';
		$out   = array();
		foreach ( array() === $ids ? array() : (array) $wpdb->get_results( "SELECT $what FROM `$table` WHERE $which" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix and numbers.
			$out[ (int) $r->id ] = $r;
		}
		return $out;
	}

	/**
	 * Seconds since a time in the table.
	 *
	 * @param string $time UTC. An empty date is very old.
	 * @return int Below zero = later.
	 */
	private static function ago( $time ) {
		return time() - (int) strtotime( $time . ' UTC' );
	}

	/**
	 * Does this page wait too long?
	 *
	 * @param object $row Row.
	 * @return bool
	 */
	private static function waits( $row ) {
		$age = self::ago( $row->modified );
		// The age first: the queue costs up to three questions to the database for each page.
		if ( $age <= HOUR_IN_SECONDS || ! in_array( $row->status, array( 'to-submit', 'pending', 'in-progress', 'failed' ), true ) || ( isset( $row->next_retry_time ) && self::ago( $row->next_retry_time ) < 0 ) ) {
			return false;
		}
		// WP Rocket still has these in its own queue, and a long queue takes hours.
		return $age > DAY_IN_SECONDS || ( 'to-submit' !== $row->status && ! self::is_owned( $row ) );
	}

	/**
	 * Has WP Rocket a job for this row that is planned or runs?
	 *
	 * @param object $row Row.
	 * @return bool
	 */
	private static function is_owned( $row ) {
		if ( ! function_exists( 'as_next_scheduled_action' ) || 'failed' === $row->status ) {
			return false;
		}
		// One run asks for the same rows several times.
		static $known = array();
		$key          = $row->id . '|' . $row->status . '|' . $row->modified;
		if ( ! isset( $known[ $key ] ) ) {
			$known[ $key ] = self::in_queue( $row );
		}
		return $known[ $key ];
	}

	/**
	 * Ask the queue. See is_owned().
	 *
	 * @param object $row Row.
	 * @return bool
	 */
	private static function in_queue( $row ) {
		foreach ( array( array( 'rocket_saas_job_check_status', array( $row->url, (bool) $row->is_mobile, 'rucss' ) ), array( 'rocket_saas_job_check_status', array( $row->url, (bool) $row->is_mobile, 'all' ) ), array( 'rocket_rucss_job_check_status', array( (int) $row->id ) ) ) as $job ) {
			if ( false !== as_next_scheduled_action( $job[0], $job[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What GuardNgin did so far.
	 *
	 * @return array
	 */
	private static function state() {
		$s = GuardNgin_Site::readonly() ? array() : GuardNgin_Lock::fresh( self::STATE, array() );
		return ( is_array( $s ) ? $s : array() ) + array( 'pages' => array(), 'good' => 0, 'since' => 0, 'last' => 0 );
	}

	/**
	 * Is this row still the one of that page? WP Rocket can empty its table, such as after a new address of the website. Then the numbers
	 * begin again, and a page that was never tried would have the tries of another one.
	 *
	 * @param array  $page Page in state().
	 * @param object $row  Row with the same number.
	 * @return bool
	 */
	private static function same( $page, $row ) {
		return $page['url'] === $row->url && (int) $page['mobile'] === (int) $row->is_mobile;
	}

	/**
	 * Did all tries end without the CSS?
	 *
	 * @param array       $page Page in state().
	 * @param object|null $row  Its row.
	 * @return bool
	 */
	private static function gave_up( $page, $row ) {
		return $page['n'] >= self::TRIES && ( $page['time'] < time() - DAY_IN_SECONDS || ( $row && 'failed' === $row->status ) );
	}

	/**
	 * Which pages wait, and which of them may be started again now?
	 *
	 * @param array $s    See state().
	 * @param array $rows Rows that are not ready.
	 * @return array wait, now, lost: id => row.
	 */
	private static function sort( $s, $rows ) {
		$out = array( 'wait' => array(), 'now' => array(), 'lost' => array() );
		// So many pages are started and none got through yet: more of them would only load the server of WP Rocket.
		$stop = count( $s['pages'] ) >= self::RUN && $s['last'] < time() - self::TRIES * DAY_IN_SECONDS;
		foreach ( $rows as $id => $row ) {
			$p = isset( $s['pages'][ $id ] ) && self::same( $s['pages'][ $id ], $row ) ? $s['pages'][ $id ] : null;
			if ( $p && self::gave_up( $p, $row ) ) {
				$out['lost'][ $id ] = $row;
			} elseif ( $p || self::waits( $row ) ) {
				$out['wait'][ $id ] = $row;
				if ( $p ? $p['n'] < self::TRIES && $p['time'] < time() - DAY_IN_SECONDS && self::waits( $row ) : ! $stop ) {
					$out['now'][ $id ] = $row;
				}
			}
		}
		return $out;
	}

	/**
	 * The point for the dashboard. Only reads, and plans the timer when a page waits.
	 *
	 * @return array Items.
	 */
	public static function point() {
		global $wpdb;
		$columns = self::columns();
		if ( ! $columns ) {
			return array();
		}
		$t     = 'GuardNgin_Tools';
		$s     = self::state();
		$sort  = self::sort( $s, self::rows( $columns ) );
		$table = self::table();
		$done  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE status = 'completed'" ); // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix.
		$wait  = count( $sort['wait'] );
		$lost  = count( $sort['lost'] );
		if ( $sort['now'] || array_diff_key( $s['pages'], $sort['lost'] ) ) {
			self::plan( MINUTE_IN_SECONDS );
		}
		$ready = 'Reduced CSS is ready for ' . self::pages( $done );
		$more  = $wait ? ' More pages that wait: ' . $wait . '.' : '';
		if ( ! $lost ) {
			return array( $t::item( 'speed-used-css', 'ok', $ready . ( $wait ? ', and GuardNgin is working on ' . $wait . ' more' : '' ), $wait ? 'WP Rocket did not finish them. GuardNgin starts them again by itself. Until then they load all CSS and work as before.' : '' ) );
		}
		$list = array();
		foreach ( $sort['lost'] as $row ) {
			$list[] = self::name( $row->url ) . ( $row->is_mobile ? ' (phone)' : '' );
		}
		$say = 'These load all CSS, and work as before: ' . $t::join( $list, 5 ) . '. GuardNgin started them again ' . self::TRIES . ' times, one day apart.';
		if ( ! $done || ( $lost >= 5 && ! $s['last'] ) ) {
			return array( array( 'where' => 'hosting' ) + $t::item( 'speed-used-css', 'ask', 'WP Rocket gets no reduced CSS for this website', $say . $more . ' Nothing got through. First look at the Dashboard of WP Rocket: is the licence valid? If it is, send this to the hosting company: "WP Rocket cannot make the reduced CSS (Remove Unused CSS) for ' . wp_parse_url( home_url(), PHP_URL_HOST ) . '. Please check whether a firewall, ModSecurity or a bot protection stops the server from reaching saas.wp-rocket.me, or stops the visits of WP Rocket to the pages of the website, and allow both."' ) );
		}
		return array( $t::item( 'speed-used-css', 'ask', self::pages( $lost ) . ( 1 === $lost ? ' does not get its reduced CSS' : ' do not get their reduced CSS' ), $ready . '. ' . $say . $more . ' Other pages get it, so WP Rocket itself works. Open these pages without a login: does each one show without an error? If yes, choose Ignore.' ) );
	}

	/**
	 * A number of pages in words.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function pages( $n ) {
		return $n . ( 1 === $n ? ' page' : ' pages' );
	}

	/**
	 * Short name of a page.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function name( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' === $path || '/' === $path ? 'the home page' : rawurldecode( $path );
	}

	/**
	 * Plan the next run.
	 *
	 * @param int $seconds From now.
	 */
	private static function plan( $seconds ) {
		if ( ! GuardNgin_Site::readonly() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $seconds, self::HOOK );
		}
	}

	/**
	 * One run of the timer.
	 */
	public static function run() {
		$columns = self::columns();
		if ( ! $columns || ! function_exists( 'rocket_clean_files' ) ) {
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::plan( 2 * MINUTE_IN_SECONDS );
			return;
		}
		try {
			self::work( $columns );
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Look what became of the last tries, and start a few pages again. The caller has the lock.
	 *
	 * @param array $columns See columns().
	 */
	private static function work( $columns ) {
		global $wpdb;
		$start = microtime( true );
		$s     = self::state();
		$was   = $s;
		$rows  = self::rows( $columns, array_keys( $s['pages'] ) );
		if ( $wpdb->last_error ) {
			return; // Not known is not "gone".
		}
		foreach ( $s['pages'] as $id => $p ) {
			$is = isset( $rows[ $id ] ) && self::same( $p, $rows[ $id ] );
			if ( $is && 'completed' !== $rows[ $id ]->status ) {
				continue;
			}
			if ( $is ) {
				// Its saved copy still has all CSS.
				self::clean( $p['url'] );
				++$s['good'];
				$s['last']  = time();
				$s['since'] = $s['since'] ? $s['since'] : time();
			}
			unset( $s['pages'][ $id ] );
		}
		// Kept at once: when PHP stops later, nothing is counted twice.
		if ( $s !== $was && ! update_option( self::STATE, $s, false ) ) {
			return;
		}
		$n = 0;
		foreach ( self::sort( $s, self::rows( $columns ) )['now'] as $id => $row ) {
			if ( ++$n > self::RUN || microtime( true ) - $start > GuardNgin_Job::SOFT ) {
				break;
			}
			$s['pages'][ $id ] = array( 'url' => $row->url, 'mobile' => (int) $row->is_mobile, 'n' => isset( $s['pages'][ $id ] ) && self::same( $s['pages'][ $id ], $row ) ? $s['pages'][ $id ]['n'] + 1 : 1, 'time' => time() );
			// Counted before it is done: else a page that stops PHP would be tried for ever.
			if ( ! update_option( self::STATE, $s, false ) ) {
				return;
			}
			if ( 'to-submit' !== $row->status && ! self::is_owned( $row ) ) {
				self::again( $row, $columns );
			}
		}
		$sort = self::sort( $s, self::rows( $columns ) );
		$busy = array_diff_key( $s['pages'], $sort['lost'] );
		if ( $s['good'] && ( ! $busy || $s['since'] < time() - DAY_IN_SECONDS ) ) {
			GuardNgin_Events::add( 'fix', 'used-css', 'info', self::pages( $s['good'] ) . ' got ' . ( 1 === $s['good'] ? 'its' : 'their' ) . ' reduced CSS again', array( 'by' => 'automatic' ) );
			$s['good']  = 0;
			$s['since'] = 0;
			update_option( self::STATE, $s, false );
		}
		if ( ! $s['pages'] && ! $sort['wait'] ) {
			delete_option( self::STATE );
		}
		$fresh = $sort['now'] || array_filter(
			$busy,
			static function ( $p ) {
				return $p['time'] > time() - HOUR_IN_SECONDS;
			}
		);
		if ( $fresh || $busy ) {
			self::plan( $fresh ? 10 * MINUTE_IN_SECONDS : 3 * HOUR_IN_SECONDS );
		}
		foreach ( GuardNgin_Tools::place( array( 'items' => self::point() ) )['items'] as $item ) {
			GuardNgin_Results::replace( 'speed', $item );
		}
	}

	/**
	 * Start one page again.
	 *
	 * @param object $row     Row.
	 * @param array  $columns Columns of the table.
	 */
	private static function again( $row, $columns ) {
		global $wpdb;
		try {
			$box = apply_filters( 'rocket_container', null );
			// Since WP Rocket 3.16. The same call that WP Rocket makes for a failed page after three days.
			$own = is_object( $box ) && method_exists( $box, 'has' ) && $box->has( 'rucss_manager' ) ? $box->get( 'rucss_manager' ) : null;
			if ( is_object( $own ) && method_exists( $own, 'add_url_to_the_queue' ) ) {
				$own->add_url_to_the_queue( $row->url, (bool) $row->is_mobile );
				return;
			}
		} catch ( Throwable $e ) {
			GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
			return;
		}
		// Older versions: the same change, only for this row, and only while nobody else has changed it. Before 3.15 there was no
		// "to-submit": then WP Rocket asks for the result of its job again.
		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = in_array( 'submitted_at', $columns, true ) ? array( 'status' => 'to-submit', 'job_id' => '', 'retries' => 0, 'modified' => $now, 'submitted_at' => $now ) : array( 'status' => 'pending', 'retries' => 0, 'modified' => $now );
		if ( in_array( 'error_code', $columns, true ) ) {
			$data += array( 'error_code' => '', 'error_message' => '' );
		}
		if ( $wpdb->update( self::table(), $data, array( 'id' => (int) $row->id, 'status' => $row->status ) ) ) {
			// WP Rocket keeps rows in the object cache.
			wp_cache_delete( (int) $row->id, 'wpr_used_css' );
			wp_cache_set( 'last_changed', microtime(), 'wpr_used_css' );
		}
	}

	/**
	 * Clear the saved copy of one page. WP Rocket clears the pages below this address too, as when a post is saved.
	 *
	 * @param string $url Address.
	 */
	private static function clean( $url ) {
		try {
			if ( untrailingslashit( $url ) === untrailingslashit( home_url() ) && function_exists( 'rocket_clean_home' ) ) {
				// The address of the home page is the folder of the whole website.
				rocket_clean_home();
				return;
			}
			rocket_clean_files( array( $url ) );
		} catch ( Throwable $e ) {
			GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
		}
	}
}
