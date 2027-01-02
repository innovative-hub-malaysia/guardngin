<?php
/**
 * join 1.7.0: how does this server see its own requests? All-In-One Security asks an outside service for the public address of the
 * server when a request comes from 127.0.0.1 or ::1. It waits up to 8 seconds, for every such request. Then every round and every
 * update of GuardNgin is slower, and "slow" says nothing about the website.
 *
 * GuardNgin asks its own website once. The key works one time, and only the answer is kept, never an address.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Own_Address
 */
class GuardNgin_Own_Address {

	/** Option: local (1 = the server sees its own requests as 127.0.0.1 or ::1), time, and key, asked while a question is open. */
	const OPTION = 'guardngin_own_address';

	/** Header with the key. */
	const HEAD = 'X-GuardNgin-Own';

	/** The plugin, and its switch for wp-config.php. */
	const AIOS = 'all-in-one-wp-security-and-firewall/wp-security.php';
	const OFF  = 'AIOS_DISABLE_EXTERNAL_IP_ADDR';

	/** The addresses for which that plugin asks. It compares them in the same way. */
	const LOCAL = array( '127.0.0.1', '::1' );

	/** Seconds that a question may be open, and days for which an answer counts. */
	const OPEN = 600;
	const DAYS = 8;

	/** Seconds to wait for the answer. wp-cron.php says goodbye before it loads WordPress. */
	const WAIT = 4;

	/**
	 * Points that only say that a request of GuardNgin itself was slow. Id => what the text must have, the title then. What the brackets
	 * find comes behind it.
	 */
	const SLOW = array(
		'content-slow'       => array( '~^\D*\d+\D*: (\d+)~', 'Pages that were slow for the server itself: ' ),
		'speed-answer'       => array( '~^The home page answers in ([\d.]+ seconds)~', 'The home page was slow for the server itself: ' ),
		'security-home-page' => array( '~gives no answer within~', 'Not known whether the home page opens, it was too slow for the server itself' ),
		// Not when one of its addresses has another fault.
		'content-sitemap'    => array( '~^(?!.*(?:\(\d{3}\)|\(no sitemap\)|answers \d|is not a sitemap)).*(?:\(no answer\)|gives no answer within)~s', 'Not known whether the addresses in the sitemap open, they were too slow for the server itself' ),
	);

	/**
	 * The other end: this request has the header. Before all other plugins do something, and after it nothing else is done.
	 */
	public static function init() {
		add_action(
			'plugins_loaded',
			GuardNgin_Quiet::hook(
				static function () {
					if ( self::heard() ) {
						exit;
					}
				}
			),
			PHP_INT_MIN
		);
	}

	/**
	 * Write down from where this request comes, when it is the own question.
	 *
	 * @return bool Was it?
	 */
	public static function heard() {
		$key = isset( $_SERVER['HTTP_X_GUARDNGIN_OWN'] ) && is_string( $_SERVER['HTTP_X_GUARDNGIN_OWN'] ) ? $_SERVER['HTTP_X_GUARDNGIN_OWN'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		$x   = get_option( self::OPTION );
		if ( '' === $key || empty( $x['key'] ) || $x['asked'] < time() - self::OPEN || ! hash_equals( $x['key'], hash( 'sha256', $key ) ) ) {
			return false;
		}
		$from = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		update_option( self::OPTION, array( 'local' => in_array( $from, self::LOCAL, true ) ? 1 : 0, 'time' => time() ), false );
		return true;
	}

	/**
	 * Can it be that the plugin asks on this website?
	 *
	 * @return bool
	 */
	private static function may() {
		return GuardNgin_Tools::active( self::AIOS ) && ! ( defined( self::OFF ) && constant( self::OFF ) );
	}

	/**
	 * What is known.
	 *
	 * @return array Empty = nothing.
	 */
	private static function known() {
		$x = GuardNgin_Lock::fresh( self::OPTION, array() );
		return isset( $x['local'], $x['time'] ) && $x['time'] > time() - self::DAYS * DAY_IN_SECONDS ? $x : array();
	}

	/**
	 * Ask the own website. wp-cron.php, because All-In-One Security does not ask there, so the answer comes also when all its services
	 * are silent. An answer that comes later than WAIT is kept too, and counts the next time.
	 */
	private static function ask() {
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		$key = wp_generate_password( 40, false );
		$now = time();
		update_option( self::OPTION, array( 'key' => hash( 'sha256', $key ), 'asked' => $now ) + self::known(), false );
		GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), site_url( 'wp-cron.php' ) ), array( 'timeout' => 5, 'redirection' => 1, 'headers' => array( self::HEAD => $key ) ) );
		for ( $n = 0; $n < 4 * self::WAIT; $n++ ) {
			$x = self::known();
			if ( $x && empty( $x['key'] ) ) {
				return;
			}
			GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[1], 0.25 ) : usleep( 250000 ); // The clock of the tests.
		}
	}

	/**
	 * Does All-In-One Security make every own request of this server slower?
	 *
	 * @param bool $ask May it ask now, when the answer is older than a day? Not while an update is open.
	 * @return bool False also when nobody knows it.
	 */
	public static function slows( $ask = true ) {
		if ( ! self::may() ) {
			return false;
		}
		$x = GuardNgin_Lock::fresh( self::OPTION, array() );
		if ( $ask && ( empty( $x['time'] ) || $x['time'] < time() - DAY_IN_SECONDS ) && ( empty( $x['asked'] ) || $x['asked'] < time() - HOUR_IN_SECONDS ) ) {
			GuardNgin_Sight::aside( // No answer is no gap in the step that wants to know it.
				static function () {
					self::ask();
				}
			);
		}
		$x = self::known();
		return ! empty( $x['local'] );
	}

	/**
	 * Step of the module Speed: a point for our team. GuardNgin never writes into wp-config.php by itself for this.
	 *
	 * @return array
	 */
	public static function own_questions() {
		if ( ! self::may() ) {
			return array();
		}
		self::ask();
		if ( ! self::known() ) {
			// Such as a server that keeps wp-cron.php closed. GuardNgin asks again every day.
			return array( GuardNgin_Tools::item( 'speed-own-questions', 'info', 'Not known from which address the own requests of this server come', 'When it is 127.0.0.1, All-In-One Security makes each of them up to 8 seconds slower. The website gave no answer to this question of GuardNgin.' ) + array( 'who' => 'team', 'unknown' => 'never' ) );
		}
		return self::slows( false ) ? array( GuardNgin_Tools::item( 'speed-own-questions', 'info', 'All-In-One Security asks an outside service on every own request of this server', 'That can make the website up to 8 seconds slower. This server sees its own requests as 127.0.0.1, and the plugin then looks for the public address, again for every request. This line in wp-config.php, above "That\'s all, stop editing", ends it: define( \'' . self::OFF . '\', true ); It is a switch of the plugin itself. GuardNgin does not write it by itself.' ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * Points that only say that a request of GuardNgin was slow: on such a server that is no fault of the website, and nobody knows
	 * whether visitors wait too. So they are no work for a person in wp-admin, and they do not go away either.
	 *
	 * @param array $items Points of a step.
	 * @return array
	 */
	public static function calm( $items ) {
		foreach ( $items as $n => $i ) {
			if ( ! isset( $i['id'], self::SLOW[ $i['id'] ] ) || 'ask' !== $i['status'] || ! preg_match( self::SLOW[ $i['id'] ][0], $i['title'] . ' ' . $i['detail'], $m ) || ! self::slows() ) {
				continue;
			}
			$items[ $n ] = array( 'status' => 'info', 'who' => 'team', 'title' => self::SLOW[ $i['id'] ][1] . ( isset( $m[1] ) ? $m[1] : '' ), 'detail' => 'It is not known whether visitors wait too: All-In-One Security asks an outside service on every own request of this server. See the point about it, do that first. ' . $i['detail'] ) + $i;
			if ( in_array( $i['id'], array( 'security-home-page', 'content-sitemap' ), true ) ) {
				$items[ $n ]['unknown'] = 'try'; // Nobody could look.
			}
		}
		return $items;
	}
}
