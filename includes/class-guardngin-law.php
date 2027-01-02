<?php
/**
 * What GuardNgin remembers for the check of what the law asks for: the country of this website, what a person has looked at, and the
 * pages of a look that is not complete yet.
 *
 * No settings page. The country is set at its point on the dashboard or on the command line.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Law
 */
class GuardNgin_Law {

	const OPTION = 'guardngin_law';

	/** Point that asks for the country. */
	const ASK = 'law-country';

	/** Point for pages that do not look like the website itself. */
	const DOOR = 'law-door';

	/** Countries that GuardNgin has rules for: code => class in includes/checks/law-<code>.php. */
	const RULES = array( 'MY' => 'GuardNgin_Law_My' );

	/** A person said "another country", and nobody knows which one. */
	const OTHER = 'ZZ';

	/** Signs of other countries in a footer. Only strong ones. For one with rules its class knows it better. */
	const SIGNS = array(
		'SG' => '~\bpte\.? ?ltd\b|\+ ?65[ -]?[3689]\d{3}[ -]?\d{4}\b|\bsingapore \d{6}\b|\bs\(\d{6}\)~i',
		'BN' => '~\+ ?673\b|\bbrunei\b~i',
		'ID' => '~\bPT\.? [A-Z]\w+[^\n]{0,60}\bindonesia\b|\+ ?62[ -]?\d~',
		'AU' => '~\bpty\.? ?ltd\b|\babn:? ?\d~i',
		'HK' => '~\+ ?852[ -]?\d{4}~',
		'CN' => '~ICP备|ICP證|ICP证~u',
		'TH' => '~\+ ?66[ -]?\d{1,2}[ -]?\d{3}~',
	);

	/** Endings with two letters that stand for no country, because everybody uses them. */
	const NO_COUNTRY = array( 'co', 'io', 'me', 'tv', 'ai', 'cc', 'ws', 'fm', 'to', 'ly', 'gg', 'so', 'la', 'vc', 'app', 'eu', 'sh', 'ac', 'gl', 'st', 'im', 'is', 'it', 'us' );

	/**
	 * What is saved.
	 *
	 * @return array country (empty = guess), ok (point => sum, why, time; for DOOR also pages), week (see GuardNgin_Check_Law).
	 */
	public static function all() {
		$all = GuardNgin_Lock::fresh( self::OPTION, array() );
		return ( is_array( $all ) ? $all : array() ) + array( 'country' => '', 'ok' => array(), 'week' => array() );
	}

	/**
	 * Save some of it.
	 *
	 * @param array $new country, ok or week.
	 */
	public static function save( $new ) {
		if ( ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, $new + self::all(), false );
		}
	}

	/**
	 * Which country does this website belong to? What a person said wins. Else the domain, the footer and the shop have to agree.
	 *
	 * @param string $foot Text of the footer of the home page.
	 * @return string Two letters. Empty = nobody knows.
	 */
	public static function country( $foot ) {
		$set = self::all()['country'];
		if ( $set ) {
			return $set;
		}
		$votes = array();
		$host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( preg_match( '~\.([a-z]{2})$~', $host, $m ) && ! in_array( $m[1], self::NO_COUNTRY, true ) ) {
			$votes[] = 'uk' === $m[1] ? 'GB' : strtoupper( $m[1] );
		}
		$seen = array();
		foreach ( self::RULES as $code => $class ) {
			if ( $class::is_here( $foot ) ) {
				$seen[] = $code;
			}
		}
		foreach ( self::SIGNS as $code => $look ) {
			if ( preg_match( $look, $foot ) ) {
				$seen[] = $code;
			}
		}
		if ( 1 === count( $seen ) ) {
			$votes[] = $seen[0]; // An address in two countries says nothing.
		}
		$shop = GuardNgin_Tools::active( 'woocommerce/woocommerce.php' ) ? (string) get_option( 'woocommerce_default_country', '' ) : '';
		if ( preg_match( '~^([A-Z]{2})(?::|$)~', $shop, $m ) && ! preg_match( '~^US(?::CA)?$~', $shop ) ) {
			$votes[] = $m[1]; // US:CA is what WooCommerce has before anybody sets it.
		}
		$votes = array_values( array_unique( $votes ) );
		return 1 === count( $votes ) ? $votes[0] : '';
	}

	/**
	 * A person says which country it is.
	 *
	 * @param string $code Two letters, or "auto" to guess again.
	 * @return array ok, message.
	 */
	public static function set_country( $code ) {
		$code = strtoupper( trim( $code ) );
		if ( 'AUTO' !== $code && ! preg_match( '~^[A-Z]{2}$~D', $code ) ) {
			return array( 'ok' => false, 'message' => 'A country has two letters, such as MY for Malaysia. "auto" = GuardNgin guesses.' );
		}
		if ( GuardNgin_Site::readonly() ) {
			return array( 'ok' => false, 'message' => 'GuardNgin may not change anything at the moment.' );
		}
		self::save( array( 'country' => 'AUTO' === $code ? '' : $code, 'week' => array() ) );
		GuardNgin_Events::add( 'guard', self::ASK, 'info', 'The country of this website was set', array( 'what' => self::name( $code ) ) );
		return array( 'ok' => true, 'message' => 'Saved: ' . self::name( $code ) . '.' );
	}

	/**
	 * Name of a country, as far as a person needs it here.
	 *
	 * @param string $code Two letters.
	 * @return string
	 */
	public static function name( $code ) {
		$names = array( 'MY' => 'Malaysia', 'SG' => 'Singapore', 'BN' => 'Brunei', 'ID' => 'Indonesia', 'AU' => 'Australia', 'HK' => 'Hong Kong', 'CN' => 'China', 'TH' => 'Thailand', self::OTHER => 'another country', 'AUTO' => 'GuardNgin guesses' );
		return isset( $names[ $code ] ) ? $names[ $code ] : $code;
	}

	/**
	 * Points that a person has looked at are no work any more, as long as nothing has changed.
	 *
	 * @param array $items Items. One that a person can answer has sum.
	 * @return array
	 */
	public static function settle( $items ) {
		$ok = self::all()['ok'];
		foreach ( $items as $n => $i ) {
			if ( empty( $i['sum'] ) || ! isset( $ok[ $i['id'] ] ) ) {
				continue;
			}
			$is = $ok[ $i['id'] ];
			if ( hash_equals( $is['sum'], $i['sum'] ) ) {
				$items[ $n ] = self::looked_at( $i, $is );
			} else {
				$items[ $n ]['detail'] = 'Somebody said on ' . wp_date( 'j M Y', $is['time'] ) . ' that it is all right (' . $is['why'] . '). Something has changed since then, so please look again. ' . $i['detail'];
			}
		}
		return $items;
	}

	/**
	 * The point after a person has looked.
	 *
	 * @param array $i  Item.
	 * @param array $is sum, why, time.
	 * @return array Item.
	 */
	private static function looked_at( $i, $is ) {
		return GuardNgin_Tools::item( $i['id'], 'info', 'Looked at, all right: ' . $i['title'], 'Said on ' . wp_date( 'j M Y', $is['time'] ) . ': ' . $is['why'] . '. This ends when the text of the page changes. ' . $i['detail'] ) + array( 'sum' => $i['sum'], 'looked' => $is['time'] );
	}

	/**
	 * A person has looked at a point and says that it is all right.
	 *
	 * @param string $id  Point.
	 * @param string $sum What the person has seen. Empty = as it is now.
	 * @param string $why Reason.
	 * @return array ok, message.
	 */
	public static function confirm( $id, $sum, $why ) {
		// No email address, no phone number and no web address of anybody is kept.
		$why = trim( (string) preg_replace( array( '~\S+@\S+|https?://\S+|\+?\d[\d -]{6,}\d~', '~\s+~' ), array( '...', ' ' ), wp_strip_all_tags( $why ) ), ' .' );
		if ( ! preg_match( '~\p{L}[^\n]*\p{L}[^\n]*\p{L}~u', $why ) ) {
			return array( 'ok' => false, 'message' => 'Write the reason in a few words. The next person has to understand it.' );
		}
		$why = preg_match( '~^.{0,200}~us', $why, $m ) ? $m[0] : '';
		$i   = self::point( $id );
		if ( ! $i || 'info' === $i['status'] || ( '' !== $sum && ! hash_equals( $i['sum'], $sum ) ) ) {
			return array( 'ok' => false, 'message' => 'This point is different now. Load the page again and look once more.' );
		}
		if ( GuardNgin_Site::readonly() ) {
			return array( 'ok' => false, 'message' => 'GuardNgin may not change anything at the moment.' );
		}
		$is = array( 'sum' => $i['sum'], 'why' => $why, 'time' => time() );
		self::save( array( 'ok' => array( $id => $is ) + self::all()['ok'] ) );
		GuardNgin_Results::replace( 'law', self::looked_at( $i, $is ) );
		GuardNgin_Events::add( 'guard', $id, 'info', 'Somebody looked at a point and said that it is all right', array( 'what' => $i['title'] . ' Reason: ' . $why ) );
		return array( 'ok' => true, 'message' => 'Saved. The point comes back when the text of the page changes.' );
	}

	/**
	 * The mark of a page that does not look like the website itself. Numbers do not count, such as the year.
	 *
	 * @param string $url  Address.
	 * @param string $text Its text.
	 * @return string
	 */
	public static function mark( $url, $text ) {
		return md5( $url . '|' . preg_replace( '~[\d\s]+~', ' ', $text ) );
	}

	/**
	 * Has a person said "Look at it anyway" about this page, as it is now?
	 *
	 * @param string $mark See mark().
	 * @return bool
	 */
	public static function is_anyway( $mark ) {
		$ok = self::all()['ok'];
		return isset( $ok[ self::DOOR ]['pages'] ) && in_array( $mark, $ok[ self::DOOR ]['pages'], true );
	}

	/**
	 * A person says that visitors see the website on the pages of the point DOOR.
	 *
	 * @param string $key What the person has seen. Empty = as it is now.
	 * @return array ok, message.
	 */
	private static function anyway( $key ) {
		$i = self::point( self::DOOR, 'doors' );
		if ( ! $i || ( '' !== $key && ! hash_equals( md5( implode( ',', $i['doors'] ) ), $key ) ) ) {
			return array( 'ok' => false, 'message' => 'This point is different now. Load the page again and look once more.' );
		}
		if ( GuardNgin_Site::readonly() ) {
			return array( 'ok' => false, 'message' => 'GuardNgin may not change anything at the moment.' );
		}
		$ok    = self::all()['ok'];
		$pages = isset( $ok[ self::DOOR ]['pages'] ) ? array_diff( $ok[ self::DOOR ]['pages'], $i['doors'] ) : array();
		$is    = array( 'sum' => '', 'why' => 'Visitors see the website there', 'time' => time(), 'pages' => array_slice( array_merge( $pages, $i['doors'] ), -20 ) );
		self::save( array( 'ok' => array( self::DOOR => $is ) + $ok ) );
		GuardNgin_Events::add( 'guard', self::DOOR, 'info', 'Somebody said: look at this page anyway', array( 'what' => $i['title'] ) );
		return array( 'ok' => true, 'message' => 'Saved. This counts until the page changes.' );
	}

	/**
	 * Forget what a person said. The next check says the point again.
	 *
	 * @param string $id Point.
	 * @return array ok, message.
	 */
	public static function again( $id ) {
		$ok = self::all()['ok'];
		if ( ! isset( $ok[ $id ] ) || GuardNgin_Site::readonly() ) {
			return array( 'ok' => false, 'message' => 'Nobody has said about this point that it is all right.' );
		}
		unset( $ok[ $id ] );
		self::save( array( 'ok' => $ok ) );
		GuardNgin_Events::add( 'guard', $id, 'info', 'A point is looked at again', array( 'what' => $id ) );
		return array( 'ok' => true, 'message' => 'GuardNgin looks at this again.' );
	}

	/**
	 * A point of the last check that a person can answer.
	 *
	 * @param string $id   Id.
	 * @param string $need What it has when a person can answer it.
	 * @return array|null Item.
	 */
	private static function point( $id, $need = 'sum' ) {
		$all = GuardNgin_Lock::fresh( GuardNgin_Results::RESULTS, array() );
		foreach ( isset( $all['law']['items'] ) ? $all['law']['items'] : array() as $i ) {
			if ( $i['id'] === $id && ! empty( $i[ $need ] ) ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * One door for the dashboard and the command line.
	 *
	 * @param string $what country, ok or again.
	 * @param string $item Code of a country, or the point.
	 * @param string $sum  What the person has seen.
	 * @param string $why  Reason.
	 * @return array ok, message.
	 */
	public static function answer( $what, $item, $sum = '', $why = '' ) {
		if ( 'country' === $what ) {
			return self::set_country( $item );
		}
		if ( 'ok' === $what && self::DOOR === $item ) {
			return self::anyway( $sum );
		}
		return 'ok' === $what ? self::confirm( $item, $sum, $why ) : self::again( $item );
	}
}
