<?php
/**
 * The connection with our own portal: a signed report about the state of this website, and nothing back.
 *
 * The website sends, the portal receives. Of its answer only the status number is read, so nothing that the portal says
 * can change or install something here. A website is connected once, with a code that a person made in the portal.
 *
 * Reports are sent by the timer only, never while somebody waits for a page. Two exceptions, both a click: connecting,
 * and switching GuardNgin off.
 *
 * As long as there is no portal, ADDRESS is empty, and then nothing in here does anything or can be seen.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Portal
 */
class GuardNgin_Portal {

	/**
	 * Address of the portal, without "/" at the end. The only place for it. Empty = there is no portal.
	 *
	 * For tests the constant GUARDNGIN_PORTAL in wp-config.php comes first. http only for localhost.
	 */
	const ADDRESS = '';

	/**
	 * Option: how far we are, see state(). Nothing secret. Loaded with every page anyway, so that it costs no query.
	 */
	const OPTION = 'guardngin_portal';

	/**
	 * Row in the options table with the private key. Only read and written by SQL: get_option() and update_option() would
	 * give it to an object cache outside the database, and to every plugin that writes down changed options.
	 */
	const KEY = 'guardngin_portal_key';

	/** Timed job: send a report. */
	const HOOK = 'guardngin_portal_report';

	/** Version of the format, and most events in one report. */
	const FORMAT = 1;
	const EVENTS = 300;

	/** Seconds to wait for the portal: from the timer or a click on "Connect", and when GuardNgin is switched off. */
	const WAIT  = 10;
	const SHORT = 3;

	/** Answers that another try in an hour does not change. Only the round of the night still tries. */
	const REFUSED = array( 400, 401, 403, 410 );

	/** The code of the portal. */
	const CODE = '~^GN(?:-[ABCDEFGHJKMNPQRSTVWXYZ23456789]{5}){4}$~D';

	/**
	 * What a person reads after a click on "Connect" or "Disconnect".
	 */
	const SAYS = array(
		'connected'    => 'Connected to GuardNgin Portal.',
		'disconnected' => 'Disconnected. This website sends nothing any more.',
		'code'         => 'This is not a code of GuardNgin Portal. Copy the whole code, it starts with GN-.',
		'address'      => 'The address of this website cannot be used. Look at Settings > General.',
		'config'       => 'wp-config.php (WP_HOME) has another address than the database. Make them the same first.',
		'key'          => 'This server could not make a key. Nothing was changed.',
		'lost'         => 'GuardNgin Portal said yes, but the key could not be saved here. Make a new code there and try again.',
		'refused'      => 'GuardNgin Portal did not accept this code: used, older than 24 hours, or made for another website. Make a new code.',
		'clock'        => 'The clock of this server is wrong. Ask the hosting company to correct it, then connect again.',
		'many'         => 'GuardNgin Portal got too many requests from this server. Try again in one hour.',
		'failed'       => 'GuardNgin Portal did not understand this website. Nothing was changed.',
		'silent'       => 'GuardNgin Portal did not answer. Try again. When it then does not accept the code, make a new one.',
		'none'         => 'This website is not connected.',
	);

	/**
	 * Seconds that this request has waited for the portal at the end of GuardNgin. For a network with many sites.
	 *
	 * @var float
	 */
	private static $waited = 0.0;

	/**
	 * Hooks. The first thing GuardNgin does, because the question "alive" is answered here, before other plugins load.
	 */
	public static function init() {
		if ( '' === self::address() ) {
			return;
		}
		if ( isset( $_GET['guardngin_alive'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- changes nothing.
			self::alive( $_GET['guardngin_alive'] ); // phpcs:ignore WordPress.Security -- only 32 letters 0-9a-f count.
		}
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'keep' ) ), 2, 0 );
		foreach ( array( 'add_option_', 'update_option_' ) as $when ) {
			// A new event, and the end of a round. WordPress has its own hook for the very first one.
			add_action( $when . GuardNgin_Events::OPTION, GuardNgin_Quiet::hook( array( __CLASS__, 'event' ) ), 10, 0 );
			add_action( $when . 'guardngin_history', GuardNgin_Quiet::hook( array( __CLASS__, 'round' ) ), 10, 0 );
		}
		if ( is_admin() ) {
			add_action( 'admin_post_guardngin_portal', array( __CLASS__, 'click' ) );
		}
	}

	/**
	 * Address of the portal.
	 *
	 * @return string Empty = there is none, or it is not one that we may use.
	 */
	public static function address() {
		$to = defined( 'GUARDNGIN_PORTAL' ) ? GUARDNGIN_PORTAL : self::ADDRESS;
		$to = is_string( $to ) ? rtrim( $to, '/' ) : '';
		return preg_match( '~^(?:https://[a-z0-9.-]+|http://(?:localhost|127\.0\.0\.1))(?::\d{1,5})?$~D', $to ) ? $to : '';
	}

	/**
	 * May this run write or send anything?
	 *
	 * @return bool
	 */
	private static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}

	/**
	 * The stored address and the key, past WordPress: one query, no object cache, no filter.
	 *
	 * The address is the stored one and not home_url(), to which a language plugin adds "/en". An address in wp-config.php
	 * wins: a copy for tests often has only that, and the address of the real website is still in its database.
	 *
	 * @return array home = stored address, name = site name of this website now, key = id, name, since, private (raw), or null.
	 */
	private static function row() {
		global $wpdb;
		require_once GUARDNGIN_DIR . 'includes/wire.php';
		$is = array( self::KEY => '', 'home' => '' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN ( %s, 'home' )", self::KEY ) ) as $r ) {
			$is[ $r->option_name ] = (string) $r->option_value;
		}
		$name = guardngin_site_name( $is['home'] );
		$set  = defined( 'WP_HOME' ) && ! is_multisite() ? guardngin_site_name( WP_HOME ) : '';
		$key  = json_decode( $is[ self::KEY ], true );
		$raw  = isset( $key['id'], $key['name'], $key['since'], $key['private'] ) ? guardngin_decode( $key['private'], 64 ) : false;
		return array(
			'home'   => rtrim( $is['home'], '/' ),
			'name'   => '' === $set ? $name : $set,
			'config' => '' !== $set && $set !== $name,
			'key'    => $raw ? array( 'private' => $raw ) + $key : null,
		);
	}

	/**
	 * Is there a key, and was it made for this address? A copy of the website and a moved one send nothing.
	 *
	 * @param array $row Of row().
	 * @return bool
	 */
	private static function usable( $row ) {
		return $row['key'] && '' !== $row['name'] && $row['name'] === $row['key']['name'];
	}

	/**
	 * Write SQL that has the key in it. It must not stay in an error text, in the log of PHP, or in a list of queries.
	 *
	 * @param string $sql Prepared SQL.
	 */
	private static function quietly( $sql ) {
		global $wpdb, $EZSQL_ERROR; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- name of WordPress.
		$errors = is_array( $EZSQL_ERROR ) ? count( $EZSQL_ERROR ) : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$before = isset( $wpdb->queries ) && is_array( $wpdb->queries ) ? count( $wpdb->queries ) : 0;
		$old    = $wpdb->suppress_errors( true );
		try {
			$wpdb->query( $sql );
		} finally {
			$wpdb->suppress_errors( $old );
			$wpdb->flush();
			if ( isset( $wpdb->queries ) && is_array( $wpdb->queries ) ) {
				array_splice( $wpdb->queries, $before );
			}
			if ( is_array( $EZSQL_ERROR ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				array_splice( $EZSQL_ERROR, $errors ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			}
		}
	}

	/**
	 * Save a new key in the place of the old one.
	 *
	 * @param string $id      Key id.
	 * @param string $name    Site name.
	 * @param string $private Private key, raw.
	 * @return bool Is it there now?
	 */
	private static function save( $id, $name, $private ) {
		global $wpdb;
		$text = (string) json_encode( array( 'id' => $id, 'name' => $name, 'since' => time(), 'private' => base64_encode( $private ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions
		self::quietly( $wpdb->prepare( "INSERT INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", self::KEY, $text ) );
		$row = self::row();
		return $row['key'] && $id === $row['key']['id'];
	}

	/**
	 * How far the reports of this key are.
	 *
	 * @param string $id Key id. Empty = of the key that is noted.
	 * @return array id, sent (of the last stored report), event (time of its newest event), at (last try), code (last answer,
	 *               0 = none, -1 = no report could be made), tries (without an answer), why (reason of the next report),
	 *               most (events in one report), php (version of the website, never that of the command line).
	 */
	private static function state( $id = '' ) {
		$new = array( 'id' => $id, 'sent' => 0, 'event' => 0, 'at' => 0, 'code' => 200, 'tries' => 0, 'why' => '', 'most' => self::EVENTS, 'php' => 'cli' === PHP_SAPI ? '' : PHP_VERSION );
		$is  = get_option( self::OPTION );
		return is_array( $is ) && isset( $is['id'] ) && ( '' === $id || $id === $is['id'] ) ? array_intersect_key( $is, $new ) + $new : $new;
	}

	/**
	 * Read it again from the database: other requests work on it while this one waits for the portal.
	 *
	 * @return string Key id in it now, empty = none.
	 */
	private static function fresh() {
		require_once GUARDNGIN_DIR . 'includes/class-guardngin-lock.php';
		// It is in this list, and the timers of WordPress are too.
		wp_cache_delete( 'alloptions', 'options' );
		GuardNgin_Lock::fresh( self::OPTION );
		return self::state()['id'];
	}

	/**
	 * Change something in it, unless another request has connected or disconnected meanwhile.
	 *
	 * @param string $id  Key id.
	 * @param array  $new New values.
	 * @return bool Is this still the key of this website?
	 */
	private static function note( $id, $new ) {
		if ( self::fresh() === $id ) {
			update_option( self::OPTION, array_merge( self::state( $id ), $new ), true );
			return true;
		}
		return false;
	}

	/**
	 * Connect this website, with the code of the portal. The connection of before stays when it does not work.
	 *
	 * @param mixed $code Code, as it was pasted.
	 * @return string One of SAYS.
	 */
	public static function connect( $code ) {
		$code = (string) preg_replace( '~[^A-Z0-9-]+~', '', strtoupper( is_scalar( $code ) ? (string) $code : '' ) );
		if ( '' === self::address() || self::readonly() || ! preg_match( self::CODE, $code ) ) {
			return 'code';
		}
		$row = self::row();
		if ( $row['config'] || '' === $row['name'] ) {
			return $row['config'] ? 'config' : 'address';
		}
		try {
			$pair    = sodium_crypto_sign_keypair();
			$private = sodium_crypto_sign_secretkey( $pair );
			$public  = base64_encode( sodium_crypto_sign_publickey( $pair ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$id      = guardngin_key_id( $public );
			$body    = self::json( array( 'format' => self::FORMAT, 'code' => $code, 'public_key' => $public, 'address' => $row['home'], 'guardngin' => GUARDNGIN_VERSION, 'sent' => time() ) );
			$answer  = self::post( 'connect', $body, $id, $private, self::WAIT );
		} catch ( Throwable $e ) {
			// Its text is not shown: it can have a part of the key in it.
			return 'key';
		}
		if ( 200 !== $answer ) {
			$words = array( 400 => 'failed', 401 => 'failed', 403 => 'refused', 413 => 'failed', 422 => 'clock', 429 => 'many' );
			return isset( $words[ $answer ] ) ? $words[ $answer ] : 'silent';
		}
		if ( ! self::save( $id, $row['name'], $private ) ) {
			return 'lost';
		}
		// The same website again: the portal has its events already.
		$same = $row['key'] && $row['key']['name'] === $row['name'];
		update_option( self::OPTION, array( 'event' => $same ? self::state()['event'] : 0, 'id' => $id ) + self::state( $id ), true );
		self::wake( time() );
		GuardNgin_Events::add( 'guard', 'portal-connected', 'info', 'Connected to GuardNgin Portal' );
		return 'connected';
	}

	/**
	 * End the connection from this side. The key is gone afterwards.
	 *
	 * @return string One of SAYS.
	 */
	public static function disconnect() {
		global $wpdb;
		$row = self::row();
		if ( ! $row['key'] || self::readonly() ) {
			return 'none';
		}
		// So that the portal does not have to wait for the silence.
		self::send( 'off', self::SHORT );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s", self::KEY ) );
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::HOOK );
		GuardNgin_Events::add( 'guard', 'portal-disconnected', 'info', 'Disconnected from GuardNgin Portal' );
		return 'disconnected';
	}

	/**
	 * Data as text, once. This text is signed and sent, never made a second time.
	 *
	 * @param array $data Data.
	 * @return string
	 * @throws RuntimeException When it is not possible.
	 */
	public static function json( $data ) {
		$text = json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_string( $text ) ) {
			throw new RuntimeException( 'json' );
		}
		return $text;
	}

	/**
	 * Send something signed. Only the number of the answer is read: no text, no header, no jump to another address.
	 *
	 * @param string $door    connect or report.
	 * @param string $body    Text.
	 * @param string $id      Key id.
	 * @param string $private Private key, raw.
	 * @param int    $wait    Seconds at most.
	 * @return int Number, 0 = no answer.
	 */
	private static function post( $door, $body, $id, $private, $wait ) {
		$args = array(
			'timeout'             => $wait,
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => 1024,
			// WordPress would put the address of the website in here.
			'user-agent'          => 'GuardNgin',
			'headers'             => array(
				'Content-Type'          => 'application/json',
				'X-GuardNgin-Key'       => $id,
				'X-GuardNgin-Signature' => guardngin_sign( $door, $body, $private ),
			),
			'body'                => $body,
		);
		add_filter( 'https_ssl_verify', array( __CLASS__, 'certificate' ), PHP_INT_MAX );
		try {
			$r = wp_remote_post( self::address() . '/in/v1/' . $door . '/', $args );
		} finally {
			remove_filter( 'https_ssl_verify', array( __CLASS__, 'certificate' ), PHP_INT_MAX );
		}
		return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
	}

	/**
	 * Other plugins switch the check of certificates off for all requests. Not for this one.
	 *
	 * @param bool|string $verify List of certificates, or false.
	 * @return bool|string
	 */
	public static function certificate( $verify ) {
		return $verify ? $verify : ABSPATH . WPINC . '/certificates/ca-bundle.crt';
	}

	/**
	 * The timer: send a report.
	 */
	public static function run() {
		self::send();
	}

	/**
	 * Make a report and send it.
	 *
	 * @param string $why  Reason, empty = the one that is noted.
	 * @param int    $wait Seconds to wait for the portal.
	 * @return int Number of the answer. 0 = no answer, or nothing was sent.
	 */
	public static function send( $why = '', $wait = self::WAIT ) {
		if ( '' === self::address() || self::readonly() ) {
			return 0;
		}
		// This one is on its way now, so what is planned is done.
		wp_clear_scheduled_hook( self::HOOK );
		$row = self::row();
		if ( ! $row['key'] ) {
			delete_option( self::OPTION );
			return 0;
		}
		if ( ! self::usable( $row ) ) {
			// Look again tomorrow: a backup can bring the right address back.
			self::wake( self::night() );
			return 0;
		}
		$id    = $row['key']['id'];
		$state = self::state( $id );
		if ( self::state()['id'] !== $id ) {
			// Lost, or of another key: a backup can bring back a part of the database.
			update_option( self::OPTION, $state, true );
		}
		$why   = $why ? $why : ( $state['sent'] ? $state['why'] : 'connect' );
		// Planned before the work starts: when PHP stops half-way, it is tried again.
		$again = time() + HOUR_IN_SECONDS;
		$plan  = array( 'again' => $again, 'was' => $state['why'], 'mark' => 0, 'more' => false );
		self::note( $id, array( 'at' => time() ) );
		self::wake( $again );
		// The portal takes only a report that is newer than the last one.
		$sent = $state['sent'] < time() + 600 ? max( time(), $state['sent'] + 1 ) : time();
		try {
			guardngin_load_checks();
			require_once GUARDNGIN_DIR . 'includes/class-guardngin-report.php';
			$report = GuardNgin_Report::make( array( 'website' => $id, 'sent' => $sent, 'address' => $row['home'], 'reason' => $why ? $why : 'round' ), $state );
			$code   = self::post( 'report', $report['body'], $id, $row['key']['private'], $wait );
			$plan   = array( 'mark' => $report['mark'], 'more' => $report['more'] ) + $plan;
		} catch ( Throwable $e ) {
			$code = -1;
		}
		self::answered( $id, $code, $sent, $plan );
		return $code;
	}

	/**
	 * Keep what the portal said, and plan the next report.
	 *
	 * @param string $id     Key id.
	 * @param int    $code   Number of the answer.
	 * @param int    $sent   Time in the report.
	 * @param array  $plan again = time of the next try that is planned, was = reason that was noted before, mark = time of
	 *                     the newest event in the report, more = more events wait.
	 */
	private static function answered( $id, $code, $sent, $plan ) {
		if ( self::fresh() !== $id ) {
			return;
		}
		$state = self::state( $id );
		$new   = array( 'code' => $code, 'tries' => 0 );
		$next  = self::night();
		$later = time() + HOUR_IN_SECONDS + GuardNgin_Schedule::share( 'portal', 600 );
		if ( 200 === $code ) {
			$new += array( 'sent' => max( $sent, $state['sent'] ), 'event' => max( $plan['mark'], $state['event'] ) );
			$new['why'] = $state['why'] === $plan['was'] ? '' : $state['why'];
			if ( $plan['more'] ) {
				$next = time() + MINUTE_IN_SECONDS;
			} else {
				$new['most'] = self::EVENTS;
			}
		} elseif ( 413 === $code && $state['most'] > 50 ) {
			$new['most'] = max( 50, intdiv( $state['most'], 2 ) );
			$next        = time() + MINUTE_IN_SECONDS;
		} elseif ( 422 === $code ) {
			// The times of the events since then can be wrong as well. The portal knows the ones it has.
			$new['event'] = min( $state['event'], time() - 2 * DAY_IN_SECONDS );
			$next         = $later;
		} elseif ( 409 === $code || 429 === $code ) {
			$next = $later;
		} elseif ( ! in_array( $code, self::REFUSED, true ) ) {
			// No answer: after 1, 2, 4, 4 hours and so on.
			$new['tries'] = min( 99, $state['tries'] + 1 );
			$next         = $later + ( 2 ** min( 2, $state['tries'] ) - 1 ) * HOUR_IN_SECONDS;
		}
		self::note( $id, $new );
		$planned = wp_next_scheduled( self::HOOK );
		// Something urgent happened while this report was on its way: that one stays.
		if ( ! $planned || $planned >= $plan['again'] ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
		self::wake( $next );
	}

	/**
	 * When the next report is due in any case: well after the round of the night, so also when that did not end.
	 *
	 * @return int
	 */
	private static function night() {
		return GuardNgin_Schedule::next() + 3 * HOUR_IN_SECONDS;
	}

	/**
	 * Send a report at this time, unless one is planned that comes earlier.
	 *
	 * @param int $at Time.
	 */
	private static function wake( $at ) {
		$next = wp_next_scheduled( self::HOOK );
		if ( ! $next || $next > $at ) {
			// WordPress refuses a second one within ten minutes, so the old one goes first.
			wp_clear_scheduled_hook( self::HOOK );
			wp_schedule_single_event( $at, self::HOOK );
		}
	}

	/**
	 * Something happened that the portal should know soon. This only plans the report, and at most one in a minute.
	 *
	 * @param string $why round, button or urgent.
	 */
	private static function soon( $why ) {
		$is = get_option( self::OPTION );
		if ( ! is_array( $is ) || self::readonly() ) {
			return;
		}
		$state = self::state();
		if ( 'round' !== $why && in_array( $state['code'], self::REFUSED, true ) ) {
			return;
		}
		if ( 'urgent' !== $state['why'] && $why !== $state['why'] ) {
			self::note( $state['id'], array( 'why' => $why ) );
		}
		// A portal that is down is not asked every minute. The last try is never in the future: the clock can be corrected.
		$at = max( time(), min( $state['at'], time() ) + ( $state['tries'] ? 10 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS ) );
		self::wake( $at );
		if ( 'urgent' === $why && $at <= time() && ! wp_doing_cron() && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) && ! ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) ) {
			// What WordPress does at the next page: start the timer in a request of its own. Not wait for that page.
			add_action( 'shutdown', 'spawn_cron', 100, 0 );
		}
	}

	/** A new event. Only an urgent one cannot wait for the night. */
	public static function event() {
		$new = GuardNgin_Events::all( 0, 1 );
		if ( $new && 'urgent' === $new[0]['status'] ) {
			self::soon( 'urgent' );
		}
	}

	/** The end of a round, of the timer or by hand. */
	public static function round() {
		$all  = get_option( 'guardngin_history', array() );
		$last = is_array( $all ) && $all ? end( $all ) : array();
		self::soon( empty( $last['kind'] ) ? 'button' : 'round' );
	}

	/**
	 * Is the timer still there, and in the next days? Never in the request of a visitor.
	 */
	public static function keep() {
		if ( ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) || ! is_array( get_option( self::OPTION ) ) || self::readonly() ) {
			return;
		}
		$state = self::state();
		if ( 'cli' !== PHP_SAPI && PHP_VERSION !== $state['php'] ) {
			self::note( $state['id'], array( 'php' => PHP_VERSION ) );
		}
		$next = wp_next_scheduled( self::HOOK );
		// Later than that is only possible when the clock of the server was wrong.
		if ( ! $next || $next > time() + 2 * DAY_IN_SECONDS ) {
			self::wake( time() + MINUTE_IN_SECONDS );
		}
	}

	/**
	 * GuardNgin is switched off: tell the portal, and leave no timer behind.
	 *
	 * @param bool $network Switched off for the whole network.
	 */
	public static function deactivate( $network = false ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			$start = microtime( true );
			if ( self::$waited < self::WAIT ) {
				self::send( 'off', self::SHORT );
			}
			self::$waited += microtime( true ) - $start;
			wp_clear_scheduled_hook( self::HOOK );
			$site && restore_current_blog();
		}
	}

	/**
	 * The portal asks if GuardNgin is alive. It answers with a sum of the number and the key id, so that a page cache
	 * cannot do it. Not connected, or a copy on another address: nothing, and the normal page comes.
	 *
	 * @param mixed $number From the request.
	 */
	private static function alive( $number ) {
		$text = self::answer( $number );
		if ( '' === $text ) {
			return;
		}
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		while ( ob_get_level() && @ob_end_clean() ) { // phpcs:ignore
			continue;
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- "guardngin:" and a sum.
		exit;
	}

	/**
	 * The answer to that question.
	 *
	 * @param mixed $number From the request.
	 * @return string Empty = no answer.
	 */
	public static function answer( $number ) {
		if ( ! is_string( $number ) || ! preg_match( '~^[0-9a-f]{32}$~D', $number ) || '' === self::address() ) {
			return '';
		}
		$row = self::row();
		return self::usable( $row ) ? guardngin_alive_answer( $number, $row['key']['id'] ) : '';
	}

	/**
	 * What a person should know about the connection.
	 *
	 * @return array|null ok, text, again (show the field for a code). Null when this website is not connected.
	 */
	public static function status() {
		$row = self::row();
		if ( ! $row['key'] ) {
			return null;
		}
		if ( ! self::usable( $row ) ) {
			return array( 'ok' => false, 'again' => true, 'text' => 'Connect again: this website was connected as ' . $row['key']['name'] . ', and now it has another address. Until then it sends nothing. On a copy for tests this is right.' );
		}
		$state = self::state( $row['key']['id'] );
		$last  = $state['sent'] ? wp_date( 'Y-m-d H:i', $state['sent'] ) : 'not yet';
		$text  = 'Connected to GuardNgin Portal since ' . wp_date( 'Y-m-d', (int) $row['key']['since'] ) . '. Last report: ' . $last . '.';
		$words = array(
			-1  => ' The last report could not be made. It is tried again by itself.',
			400 => ' GuardNgin Portal did not understand the last report. It is tried again every night.',
			401 => ' GuardNgin Portal does not know the key of this website. Connect again.',
			403 => ' GuardNgin Portal has another address for this website. Connect again.',
			409 => ' GuardNgin Portal has a newer report than this website. Is there a second copy of this website?',
			410 => ' The connection was ended there. Connect again when that was a mistake.',
			413 => ' The last report was too large. The next one is smaller.',
			422 => ' The clock of this server is wrong. Ask the hosting company to correct it.',
			429 => ' GuardNgin Portal got too many reports. It is tried again by itself.',
		);
		if ( 200 === $state['code'] ) {
			return array( 'ok' => true, 'again' => false, 'text' => $text );
		}
		$more = isset( $words[ $state['code'] ] ) ? $words[ $state['code'] ] : ' GuardNgin Portal does not answer. It is tried again by itself.';
		// One try that did not work is nothing to look at. A day without a report is.
		$fine = ! in_array( $state['code'], array_merge( self::REFUSED, array( 422 ) ), true ) && $state['sent'] > time() - 26 * HOUR_IN_SECONDS;
		return array( 'ok' => $fine, 'again' => in_array( $state['code'], array( 401, 403, 410 ), true ), 'text' => $text . $more );
	}

	/**
	 * The row on the dashboard: the field for the code, or how the connection is. Never red and never "To do": a client who reads
	 * this page has no code, and the portal itself shows a website that is silent.
	 *
	 * @return string HTML, escaped. Empty when there is no portal.
	 */
	public static function box() {
		if ( '' === self::address() ) {
			return '';
		}
		require_once GUARDNGIN_DIR . 'admin/class-guardngin-ui.php';
		$is   = self::status();
		$said = isset( $_GET['gn_portal'] ) && is_string( $_GET['gn_portal'] ) ? $_GET['gn_portal'] : ''; // phpcs:ignore WordPress.Security -- only a key of SAYS.
		$said = isset( self::SAYS[ $said ] ) ? '<p role="status"><b>' . esc_html( self::SAYS[ $said ] ) . '</b></p>' : '';
		$form = '<form method="post" action="' . esc_attr( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="guardngin_portal"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'guardngin_portal' ) ) . '">';
		$html = $said . ( $is ? '<p>' . esc_html( $is['text'] ) . '</p>' : '<p>Paste the code that GuardNgin Portal shows for this website.</p>' );
		if ( ! $is || $is['again'] ) {
			$html .= $form . '<div class="gn-btns"><label for="gn-code">' . ( $is ? 'New code' : 'Code' ) . '</label><input type="text" id="gn-code" name="code" size="32" maxlength="60" autocomplete="off" spellcheck="false" placeholder="GN-" required><button type="submit" class="gn-btn" name="do" value="connect">Connect</button></div></form>';
		}
		if ( $is ) {
			$html .= $form . '<div class="gn-btns"><button type="submit" class="gn-btn gn-plain" name="do" value="disconnect">Disconnect</button><span class="gn-note">This website then sends no reports any more.</span></div></form>';
		}
		if ( ! $is ) {
			$head = GuardNgin_UI::who( '', 'Not connected to GuardNgin Portal' );
		} else {
			$head = $is['ok'] ? GuardNgin_UI::who( 'fine', 'Connected to GuardNgin Portal' ) : GuardNgin_UI::who( '', 'GuardNgin Portal gets no reports at the moment', 'The website itself is not affected.' );
		}
		return '<div id="gn-portal" class="gn-card gn-list">' . GuardNgin_UI::fold( 'portal', $head, '<div class="gn-in">' . $html . '</div>', '' !== $said ) . '</div>';
	}

	/** A click on "Connect" or "Disconnect". */
	public static function click() {
		if ( ! GuardNgin_Settings::may_change() ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'guardngin_portal' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- connect() takes out everything that is not in a code.
		if ( isset( $_POST['do'] ) && 'disconnect' === $_POST['do'] ) {
			$said = self::disconnect();
		} else {
			$said = self::connect( isset( $_POST['code'] ) ? wp_unslash( $_POST['code'] ) : '' );
			if ( 'connected' === $said ) {
				self::send();
			}
		}
		// phpcs:enable
		wp_safe_redirect( add_query_arg( 'gn_portal', $said, admin_url( 'admin.php?page=guardngin' ) ) );
		exit;
	}

	/**
	 * Command line: "wp guardngin connect" and "disconnect". Only there when there is a portal.
	 */
	public static function commands() {
		if ( '' === self::address() ) {
			return;
		}
		WP_CLI::add_command( 'guardngin connect', array( __CLASS__, 'cli_connect' ) );
		WP_CLI::add_command( 'guardngin disconnect', array( __CLASS__, 'cli_disconnect' ) );
	}

	/**
	 * Connect this website with the portal, and send the first report.
	 *
	 * ## OPTIONS
	 *
	 * <code>
	 * : The code that the portal shows for this website.
	 *
	 * @param array $args Code.
	 */
	public static function cli_connect( $args ) {
		$said = self::connect( $args[0] );
		if ( 'connected' !== $said ) {
			WP_CLI::error( self::SAYS[ $said ] );
		}
		self::send();
		WP_CLI::success( self::status()['text'] );
	}

	/**
	 * End the connection with the portal.
	 */
	public static function cli_disconnect() {
		$said = self::disconnect();
		'disconnected' === $said ? WP_CLI::success( self::SAYS[ $said ] ) : WP_CLI::error( self::SAYS[ $said ] );
	}
}
