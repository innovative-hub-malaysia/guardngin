<?php
/**
 * Reduced CSS of WP Rocket: pages that its queue has lost are started again.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';

if ( ! function_exists( 'get_transient' ) ) {
	/** Kept with the options. */
	function get_transient( $name ) {
		return get_option( '_transient_' . $name );
	}
}

/** The table of WP Rocket. */
class Css_Db extends Fake_Db {
	public $prefix  = 'wp_';
	public $css     = array(); // Id => row, null = no table.
	public $columns = array( 'id', 'url', 'css', 'is_mobile', 'job_id', 'retries', 'status', 'error_code', 'error_message', 'modified', 'submitted_at', 'next_retry_time' );
	public $updates = array();
	public function get_var( $q ) {
		if ( is_array( $q ) && 'SHOW TABLES LIKE %s' === $q[0] ) {
			return null === $this->css ? null : $q[1][0];
		}
		if ( is_string( $q ) && strpos( $q, "status = 'completed'" ) ) {
			return count( array_filter( $this->css, static function ( $r ) {
				return 'completed' === $r['status'];
			} ) );
		}
		return parent::get_var( $q );
	}
	public function get_col( $q ) {
		return is_string( $q ) && 0 === strpos( $q, 'SHOW COLUMNS' ) ? $this->columns : parent::get_col( $q );
	}
	public function get_results( $q = null ) {
		preg_match( '~^SELECT (.+?) FROM `wp_wpr_rucss_used_css` WHERE (.+)$~', $q, $m );
		$ids  = preg_match( '~^id IN \(([\d,]+)\)$~', $m[2], $in ) ? explode( ',', $in[1] ) : null;
		$rows = $this->css;
		uasort( $rows, static function ( $a, $b ) {
			return strcmp( $a['modified'], $b['modified'] );
		} );
		$out = array();
		foreach ( $rows as $id => $r ) {
			if ( $ids ? in_array( (string) $id, $ids, true ) : 'completed' !== $r['status'] ) {
				$out[] = (object) array_intersect_key( array( 'id' => (string) $id ) + $r, array_flip( explode( ', ', $m[1] ) ) );
			}
		}
		return $out;
	}
	public function update( $table, $data, $where ) {
		if ( array_diff( array_keys( $data ), $this->columns ) ) {
			throw new RuntimeException( 'Unknown column' );
		}
		if ( ! isset( $this->css[ $where['id'] ] ) || $this->css[ $where['id'] ]['status'] !== $where['status'] ) {
			return 0;
		}
		$this->updates[]           = $where['id'];
		$this->css[ $where['id'] ] = $data + $this->css[ $where['id'] ];
		return 1;
	}
}

/** One row, so many hours old. */
function css_row( $id, $status, $hours, $more = array() ) {
	$GLOBALS['wpdb']->css[ $id ] = $more + array( 'url' => "https://www.example.com/page-$id", 'is_mobile' => '0', 'status' => $status, 'job_id' => 'j', 'retries' => '0', 'modified' => gmdate( 'Y-m-d H:i:s', time() - 3600 * $hours ), 'next_retry_time' => '0000-00-00 00:00:00' );
}

/** So many hours go by. */
function css_later( $hours ) {
	foreach ( $GLOBALS['wpdb']->css as $id => $r ) {
		$GLOBALS['wpdb']->css[ $id ]['modified'] = gmdate( 'Y-m-d H:i:s', strtotime( $r['modified'] . ' UTC' ) - 3600 * $hours );
	}
	$s = get_option( GuardNgin_Used_Css::STATE );
	if ( $s ) {
		foreach ( $s['pages'] as $id => $p ) {
			$s['pages'][ $id ]['time'] -= 3600 * $hours;
		}
		$s['last']  -= $s['last'] ? 3600 * $hours : 0;
		$s['since'] -= $s['since'] ? 3600 * $hours : 0;
		update_option( GuardNgin_Used_Css::STATE, $s );
	}
}

/** One run of the timer. @return array Pages that were started again in it. */
function css_run() {
	$GLOBALS['wpdb']->updates = array();
	unset( $GLOBALS['cron'][ GuardNgin_Used_Css::HOOK ] );
	GuardNgin_Schedule::used_css();
	return $GLOBALS['wpdb']->updates;
}

/** The point: status, title and detail. @return array */
function css_point() {
	$i = GuardNgin_Check_Speed::unused_css();
	return $i ? array( $i[0]['status'], $i[0]['title'], $i[0]['detail'] ) : array();
}

if ( ! function_exists( 'rocket_clean_files' ) ) {
	/** Saved copies of these pages. */
	function rocket_clean_files( $urls ) {
		$GLOBALS['cleaned'] = array_merge( $GLOBALS['cleaned'], $urls );
	}
	/** Saved copies of the home page. */
	function rocket_clean_home() {
		$GLOBALS['cleaned'][] = 'home';
	}
	/** Has the queue this job? */
	function as_next_scheduled_action( $hook, $args = null ) {
		$GLOBALS['queue_asked'] = 1 + ( isset( $GLOBALS['queue_asked'] ) ? $GLOBALS['queue_asked'] : 0 );
		return in_array( json_encode( array( $hook, $args ) ), $GLOBALS['queue'], true ) ? true : false;
	}
}

/** A group with WP Rocket. */
function used_css( $name, $run ) {
	$old                 = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']     = new Css_Db();
	$GLOBALS['cleaned']  = array();
	$GLOBALS['queue']    = array();
	$GLOBALS['cron']     = array();
	group(
		"used css $name",
		static function () use ( $run ) {
			update_option( 'active_plugins', array( 'wp-rocket/wp-rocket.php' ) );
			update_option( 'wp_rocket_settings', array( 'remove_unused_css' => 1 ) );
			$run();
		}
	);
	$GLOBALS['wpdb'] = $old;
}

used_css( 'two lost pages', static function () {
	for ( $i = 1; $i <= 248; $i++ ) {
		css_row( $i, 'completed', 30 );
	}
	css_row( 300, 'in-progress', 28 );
	css_row( 301, 'in-progress', 28, array( 'is_mobile' => '1', 'url' => 'https://www.example.com' ) );
	css_row( 302, 'in-progress', 0 );
	css_row( 303, 'failed', 5 );
	$was = $GLOBALS['wpdb']->css;
	$p   = css_point();
	same( 'css: on it, not red', array( 'ok', 'Reduced CSS is ready for 248 pages, and GuardNgin is working on 3 more' ), array_slice( $p, 0, 2 ) );
	same( 'css: the check only looks, and plans the timer', array( $was, true ), array( $GLOBALS['wpdb']->css, (bool) wp_next_scheduled( GuardNgin_Used_Css::HOOK ) ) );
	update_option( 'guardngin_results', array( 'speed' => array( 'time' => 1, 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( 'speed-used-css', 'ask', 'old' ) ) ) ) );
	same( 'css: only the lost and the failed ones', array( 300, 301, 303 ), css_run() );
	$r = $GLOBALS['wpdb']->css[300];
	same( 'css: as WP Rocket starts a page', array( 'to-submit', '', 0, '' ), array( $r['status'], $r['job_id'], $r['retries'], $r['error_code'] ) );
	same( 'css: the others are untouched, no row is gone', array( array_slice( $was, 0, 248, true ), $was[302], 252 ), array( array_slice( $GLOBALS['wpdb']->css, 0, 248, true ), $GLOBALS['wpdb']->css[302], count( $GLOBALS['wpdb']->css ) ) );
	same( 'css: the point is new', 'ok', get_option( 'guardngin_results' )['speed']['items'][0]['status'] );
	same( 'css: looks again soon', true, wp_next_scheduled( GuardNgin_Used_Css::HOOK ) <= time() + 600 );
	same( 'css: not twice', array(), css_run() );
	// WP Rocket finishes two of them.
	$GLOBALS['wpdb']->css[300]['status'] = 'completed';
	$GLOBALS['wpdb']->css[301]['status'] = 'completed';
	css_run();
	same( 'css: their saved copies are cleared, only these', array( 'https://www.example.com/page-300', 'home' ), $GLOBALS['cleaned'] );
	same( 'css: not in History before the last one is done', array(), GuardNgin_Events::all() );
	$GLOBALS['wpdb']->css[303]['status'] = 'completed';
	$GLOBALS['wpdb']->css[302]['status'] = 'completed';
	css_run();
	$e = GuardNgin_Events::all();
	same( 'css: one line in History, no email', array( 1, 'info', '3 pages got their reduced CSS again', array() ), array( count( $e ), $e[0]['status'], $e[0]['title'], $GLOBALS['mails'] ) );
	same( 'css: nothing is kept, no timer', array( false, false ), array( get_option( GuardNgin_Used_Css::STATE ), wp_next_scheduled( GuardNgin_Used_Css::HOOK ) ) );
	same( 'css: all is well', array( 'ok', 'Reduced CSS is ready for 252 pages', '' ), css_point() );
} );

used_css( 'three tries', static function () {
	css_row( 1, 'completed', 30 );
	css_row( 2, 'failed', 5 );
	$n = 0;
	foreach ( array( 0, 2, 10, 13, 2, 23, 20 ) as $hours ) {
		css_later( $hours );
		$n += count( css_run() );
		same( "css tries: not red after $n", 'ok', css_point()[0] );
		$GLOBALS['wpdb']->css[2]['status'] = $n < 3 ? 'failed' : 'to-submit';
	}
	same( 'css tries: three, one day apart', 3, $n );
	css_later( 5 );
	same( 'css tries: the last one had its day too', 'ask', css_point()[0] );
	$GLOBALS['wpdb']->css[2]['status'] = 'failed';
	list( $status, $title, $detail ) = css_point();
	same( 'css tries: then a person looks', array( 'ask', '1 page does not get its reduced CSS', true, false ), array( $status, $title, false !== strpos( $detail, '/page-2. GuardNgin started them again 3 times' ), strpos( $detail, 'hosting company' ) ) );
	css_later( 100 );
	same( 'css tries: never a fourth one, and no timer', array( array(), false ), array( css_run(), wp_next_scheduled( GuardNgin_Used_Css::HOOK ) ) );
	// WP Rocket does it itself later.
	$GLOBALS['wpdb']->css[2]['status'] = 'completed';
	css_point();
	same( 'css tries: seen by the next check', true, (bool) wp_next_scheduled( GuardNgin_Used_Css::HOOK ) );
	css_run();
	same( 'css tries: solved', array( 'ok', '1 page got its reduced CSS again' ), array( css_point()[0], GuardNgin_Events::all()[0]['title'] ) );
} );

used_css( 'nothing gets through', static function () {
	for ( $i = 1; $i <= 40; $i++ ) {
		css_row( $i, 'failed', 5 );
	}
	same( 'css none: a few per run', 10, count( css_run() ) );
	$all = 10;
	for ( $i = 0; $i < 120; $i++ ) {
		foreach ( $GLOBALS['wpdb']->css as $id => $r ) {
			$GLOBALS['wpdb']->css[ $id ]['status'] = 'failed';
		}
		css_later( 1 );
		$all += count( css_run() );
	}
	same( 'css none: only these, three times', 30, $all );
	list( $status, , $detail ) = css_point();
	$i = GuardNgin_Check_Speed::unused_css()[0];
	same( 'css none: the others are named too', true, false !== strpos( $detail, 'More pages that wait: 30.' ) );
	same( 'css none: with the message for the hosting company', array( 'ask', 'hosting', true ), array( $status, $i['where'], false !== strpos( $detail, 'for www.example.com. Please check whether a firewall' ) ) );
} );

used_css( 'many pages', static function () {
	for ( $i = 1; $i <= 25; $i++ ) {
		css_row( $i, 'in-progress', 5 );
	}
	same( 'css many: ten, and no more before one got through', array( 10, 0 ), array( count( css_run() ), count( css_run() ) ) );
	$GLOBALS['wpdb']->css[1]['status'] = 'completed';
	same( 'css many: then the next ones', array( 10, 5, 0 ), array( count( css_run() ), count( css_run() ), count( css_run() ) ) );
} );

used_css( 'WP Rocket is the owner', static function () {
	css_row( 9, 'completed', 5 );
	css_row( 1, 'in-progress', 3 );
	css_row( 2, 'pending', 3, array( 'next_retry_time' => gmdate( 'Y-m-d H:i:s', time() + 600 ) ) );
	css_row( 3, 'to-submit', 5 );
	css_row( 4, 'in-progress', 3 );
	css_row( 5, 'pending', 3 );
	$GLOBALS['queue'] = array( json_encode( array( 'rocket_saas_job_check_status', array( 'https://www.example.com/page-1', false, 'rucss' ) ) ), json_encode( array( 'rocket_rucss_job_check_status', array( 4 ) ) ) );
	same( 'css owner: its own job, its own retry and its own queue are left alone', array( 5 ), css_run() );
	css_later( 26 );
	$GLOBALS['wpdb']->css[2]['status'] = 'completed';
	same( 'css owner: after a day they are counted, but never touched', array( array(), array( 1, 3, 4, 5 ) ), array( css_run(), ( static function () {
		$ids = array_keys( get_option( GuardNgin_Used_Css::STATE )['pages'] );
		sort( $ids );
		return $ids;
	} )() ) );
} );

used_css( 'the queue is asked last', static function () {
	for ( $i = 1; $i <= 300; $i++ ) {
		css_row( $i, $i % 2 ? 'pending' : 'in-progress', 0 );
	}
	css_row( 400, 'to-submit', 3 );
	css_row( 401, 'in-progress', 30 );
	$GLOBALS['queue_asked'] = 0;
	css_point();
	same( 'css: fresh pages and pages of days ago cost no question to the queue', 0, $GLOBALS['queue_asked'] );
	same( 'css: only the page that is started now does, once', array( array( 401 ), 3 ), array( css_run(), $GLOBALS['queue_asked'] ) );
	$GLOBALS['queue_asked'] = 0;
	css_row( 402, 'in-progress', 3 );
	css_point();
	same( 'css: a page between the two does', true, $GLOBALS['queue_asked'] > 0 && $GLOBALS['queue_asked'] <= 3 );
} );

/** Its own function. */
class Css_Manager {
	public $got = array();
	public function has( $name ) {
		return 'rucss_manager' === $name;
	}
	public function get() {
		return $this;
	}
	public function add_url_to_the_queue( $url, $mobile ) {
		$this->got[] = array( $url, $mobile );
		if ( isset( $GLOBALS['css_error'] ) ) {
			throw new Error( 'x' );
		}
	}
}

used_css( 'through WP Rocket', static function () {
	css_row( 1, 'failed', 5, array( 'is_mobile' => '1' ) );
	$own = new Css_Manager();
	add_filter( 'rocket_container', static function () use ( $own ) {
		return $own;
	} );
	same( 'css own: its function does it, no SQL', array( array(), array( array( 'https://www.example.com/page-1', true ) ) ), array( css_run(), $own->got ) );
	$GLOBALS['css_error'] = true;
	$log = ini_set( 'log_errors', '0' );
	css_later( 25 );
	same( 'css own: an error of WP Rocket is no error here, and counts as a try', array( array(), 2 ), array( css_run(), get_option( GuardNgin_Used_Css::STATE )['pages'][1]['n'] ) );
	unset( $GLOBALS['css_error'] );
	ini_set( 'log_errors', $log );
} );

used_css( 'after a new address of the website', static function () {
	// One page was given up, one is in its second try. Then WP Rocket empties its table, and the numbers begin again.
	$old = static function ( $n ) {
		return array( 'url' => "http://www.example.com/was-$n", 'mobile' => 0, 'n' => 3, 'time' => time() - 2 * DAY_IN_SECONDS );
	};
	$all = array( 'pages' => array( 1 => $old( 1 ), 2 => $old( 2 ), 3 => array( 'n' => 2 ) + $old( 3 ) ), 'good' => 0, 'since' => 0, 'last' => 0 );
	update_option( GuardNgin_Used_Css::STATE, $all );
	same( 'css address: the empty table is no fault', 'ok', css_point()[0] );
	css_row( 1, 'failed', 0 );
	css_row( 2, 'completed', 0 );
	css_row( 3, 'in-progress', 0 );
	same( 'css address: new pages do not have the tries of old ones', 'ok', css_point()[0] );
	same( 'css address: nothing is started in the first hour', array(), css_run() );
	same( 'css address: no line that says GuardNgin did it, and nothing is kept', array( array(), false ), array( GuardNgin_Events::all(), get_option( GuardNgin_Used_Css::STATE ) ) );
	css_later( 30 );
	same( 'css address: later each page has its three tries', array( array( 1, 3 ), 1 ), array( css_run(), get_option( GuardNgin_Used_Css::STATE )['pages'][1]['n'] ) );
	css_later( 30 );
	update_option( GuardNgin_Used_Css::STATE, $all );
	css_run();
	same( 'css address: also when the old ones are still in the list', 1, get_option( GuardNgin_Used_Css::STATE )['pages'][1]['n'] );
} );

used_css( 'quiet', static function () {
	$db   = $GLOBALS['wpdb'];
	$none = static function ( $name ) use ( $db ) {
		same( "css quiet: $name", array( array(), array(), false ), array( css_point(), css_run(), wp_next_scheduled( GuardNgin_Used_Css::HOOK ) ) );
	};
	css_row( 1, 'failed', 5 );
	update_option( 'active_plugins', array() );
	$none( 'no WP Rocket' );
	update_option( 'active_plugins', array( 'wp-rocket/wp-rocket.php' ) );
	update_option( 'wp_rocket_settings', array( 'remove_unused_css' => 0 ) );
	$none( 'switched off' );
	update_option( 'wp_rocket_settings', array( 'remove_unused_css' => 1 ) );
	update_option( 'wp_rocket_no_licence', 1 );
	$none( 'no licence' );
	delete_option( 'wp_rocket_no_licence' );
	$all         = $db->columns;
	$db->columns = array( 'id', 'url', 'css', 'unprocessedcss', 'retries', 'is_mobile', 'modified', 'last_accessed' );
	$none( 'version 3.10 without a status' );
	$db->columns = array_diff( $all, array( 'error_code', 'error_message', 'submitted_at', 'next_retry_time' ) );
	unset( $db->css[1]['next_retry_time'] );
	same( 'css quiet: version 3.11 asks for its job again', array( array( 1 ), 'pending', 'j' ), array( css_run(), $db->css[1]['status'], $db->css[1]['job_id'] ) );
	css_row( 2, 'something new', 50 );
	same( 'css quiet: a word nobody knows is left alone', array(), css_run() );
	$db->css = null;
	$none( 'no table' );
} );
