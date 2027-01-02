<?php
/**
 * Does All-In-One Security see the real address of a visitor?
 *
 * Its lock counts wrong passwords for each address. Behind a proxy all visitors can have the same one: the address of the proxy. Then a
 * robot that guesses passwords locks everybody out. So GuardNgin looks for signs of a proxy before it switches the lock on. No sign is
 * not the same as no proxy: it must have seen a person who manages the website in wp-admin, coming without any sign.
 *
 * Only names of headers and days are kept, never an address.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Standard_Proxy
 */
class GuardNgin_Standard_Proxy {

	/**
	 * Option. names = signs that were seen, see read(). time = when that was. clear = when a person who manages the website came without a
	 * sign. wait = since when the lock waits for such a person. head, bare = when somebody who works on the website came with a header of
	 * PASSED, and when such a person who manages it came without one. v = 2: the note is from 1.7.1.1 or later, see kept().
	 */
	const OPTION = 'guardngin_standard_proxy';

	/** After so many days without a sign it is over. */
	const DAYS = 7;

	/** Nothing was seen. */
	const NONE = array( 'names' => array(), 'time' => 0, 'clear' => 0, 'wait' => 0, 'head' => 0, 'bare' => 0, 'v' => 2 );

	/** So many days "clear" counts. A website can move behind a proxy, and nobody opens wp-admin for months. */
	const CLEAR = 30;

	/**
	 * Headers that a proxy sends, the ones that can be trusted most first. The number is the one of All-In-One Security in its setting
	 * "ip_retrieve_method". 0 = it cannot use this one.
	 */
	const HEADERS = array(
		'HTTP_CF_CONNECTING_IP'    => '1',
		'HTTP_X_REAL_IP'           => '5',
		'HTTP_X_FORWARDED_FOR'     => '2',
		'HTTP_X_CLUSTER_CLIENT_IP' => '6',
		'HTTP_X_FORWARDED'         => '3',
		'HTTP_CLIENT_IP'           => '4',
		'HTTP_TRUE_CLIENT_IP'      => '0',
		'HTTP_X_SUCURI_CLIENTIP'   => '0',
		'HTTP_INCAP_CLIENT_IP'     => '0',
		'HTTP_FASTLY_CLIENT_IP'    => '0',
		'HTTP_FORWARDED'           => '0',
	);

	/** With one of these All-In-One Security refuses a comment ("Forbid proxy comments"), also when the server has put the address right. */
	const PASSED = array( 'HTTP_VIA', 'HTTP_FORWARDED', 'HTTP_USERAGENT_VIA', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_PROXY_CONNECTION', 'HTTP_XPROXY_CONNECTION', 'HTTP_PC_REMOTE_ADDR', 'HTTP_CLIENT_IP' );

	/** Headers of one company each. Only its proxy sends them, and always with the address of the visitor. */
	const COMPANY = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_SUCURI_CLIENTIP', 'HTTP_INCAP_CLIENT_IP', 'HTTP_FASTLY_CLIENT_IP' );

	/** Headers with the whole way: the visitor stands first. In the others each proxy writes only what it sees itself. */
	const WAY = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED' );

	/**
	 * Signs of a proxy in a request. Only for people who work on the website, and for questions of GuardNgin: a robot can send any header.
	 *
	 * @param array $server Like $_SERVER.
	 * @param bool  $person A person is asking. The server asks itself from an address of its own.
	 * @return array Names of headers with another address than the one that PHP sees, and "private": no visitor can have this one.
	 */
	public static function read( $server, $person = true ) {
		$is    = self::from( $server );
		$out   = array();
		$right = false;
		foreach ( array_keys( self::HEADERS ) as $name ) {
			$own = in_array( $name, self::COMPANY, true );
			$all = isset( $server[ $name ] ) ? self::addresses( $server[ $name ] ) : array();
			// One from inside can be the computer of the visitor in an office. Not in a header of a company.
			$all = $own ? $all : array_values( array_filter( $all, static function ( $ip ) {
				return ! self::is_inside( $ip );
			} ) );
			if ( $all && $all[0] !== $is ) {
				$out[] = $name;
			} elseif ( $all && ( $own || in_array( $name, self::WAY, true ) ) ) {
				$right = true; // The server has put the address right.
			}
		}
		$out = $right && ! array_intersect( self::COMPANY, $out ) ? array() : $out;
		$in  = self::is_inside( $is ) || ( isset( $server['SERVER_ADDR'] ) && self::addresses( $server['SERVER_ADDR'] ) === array( $is ) );
		$person && '' !== $is && $in && ! self::is_here( $is ) && $out[] = 'private';
		return $out;
	}

	/**
	 * The address that PHP sees.
	 *
	 * @param array $server Like $_SERVER.
	 * @return string Empty = none.
	 */
	private static function from( $server ) {
		$is = isset( $server['REMOTE_ADDR'] ) ? self::addresses( $server['REMOTE_ADDR'] ) : array();
		return $is ? $is[0] : '';
	}

	/**
	 * Somebody who works on the website is in wp-admin.
	 *
	 * @param array $server  Like $_SERVER.
	 * @param bool  $manager This person may manage the website.
	 */
	public static function person( $server, $manager ) {
		// WordPress itself asks wp-admin with the login of a person, for example after a change in the plugin editor. GuardNgin does it too, before
		// and after an update. Both come from the address of the server, and no visitor does.
		$self = isset( $server['HTTP_X_GUARDNGIN_LOOK'] ) || self::is_program( isset( $server['HTTP_USER_AGENT'] ) ? $server['HTTP_USER_AGENT'] : '' );
		if ( ! $self && '' !== self::from( $server ) ) {
			// Everybody can send such a header. Only somebody who may switch the lock off himself is believed: a writer could take it away for all.
			$manager && self::keep( self::read( $server ), true );
			$head = (bool) array_filter( array_intersect_key( $server, array_flip( self::PASSED ) ) );
			$is   = self::kept();
			if ( ( $head || $manager ) && $is[ $head ? 'head' : 'bare' ] < time() - DAY_IN_SECONDS ) {
				self::save( array( $head ? 'head' : 'bare' => time() ) + $is );
			}
		}
	}

	/**
	 * Would All-In-One Security refuse only the comments of robots when it refuses what comes through a proxy?
	 *
	 * @return bool|null False = visitors come through a proxy. Null = not known.
	 */
	public static function comments() {
		$is = self::kept();
		if ( array_diff( $is['names'], array( 'same' ) ) || $is['head'] > time() - self::CLEAR * DAY_IN_SECONDS ) {
			return false;
		}
		return $is['bare'] > time() - self::CLEAR * DAY_IN_SECONDS ? true : null;
	}

	/**
	 * Addresses in a header, without ports.
	 *
	 * @param mixed $text Header.
	 * @return array
	 */
	private static function addresses( $text ) {
		$out = array();
		foreach ( is_string( $text ) ? preg_split( '~[,;\s]+~', substr( $text, 0, 500 ) ) : array() as $one ) {
			$one = trim( preg_replace( '~^for=~i', '', $one ), '"' );
			$one = preg_match( '~^\[([^\]]+)\]~', $one, $m ) ? $m[1] : preg_replace( '~^([\d.]+):\d+$~', '$1', $one );
			filter_var( $one, FILTER_VALIDATE_IP ) && $out[] = strtolower( $one );
		}
		return $out;
	}

	/**
	 * An address that no visitor can have: one inside a server or a hosting company.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	private static function is_inside( $ip ) {
		return ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) || preg_match( '~^100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.~', $ip );
	}

	/**
	 * A website on the computer of a developer: there everybody comes from this address.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	private static function is_here( $ip ) {
		return preg_match( '~^(?:127\.|::1$)~', $ip ) && preg_match( '~^(?:127\.[\d.]+|\[::1\]|localhost|.+\.(?:localhost|local|test))$~i', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Keep what was seen. One look without a sign proves nothing, so it counts only when the sign is old.
	 *
	 * @param array $names See read() and logins(). Empty = a person was here, and there was no sign.
	 * @param bool  $clear This person may manage the website: then no sign means that the lock can be used.
	 */
	public static function keep( $names, $clear = false ) {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$names = array_values( array_intersect( array_merge( array_keys( self::HEADERS ), array( 'private', 'same' ) ), (array) $names ) );
		$was   = self::kept();
		$day   = time() - DAY_IN_SECONDS;
		$new   = $was;
		if ( $names ) {
			$new = $names !== $was['names'] || $was['time'] < $day ? array( 'names' => $names, 'time' => time() ) + self::NONE : $was;
		} else {
			if ( $was['names'] && $was['time'] < time() - self::DAYS * DAY_IN_SECONDS ) {
				$new = array( 'names' => array(), 'time' => 0 ) + $new;
			}
			if ( $clear && ! $new['names'] && $was['clear'] < $day ) {
				$new = array( 'clear' => time(), 'wait' => 0 ) + $new;
			}
		}
		self::save( $new );
		if ( ( $names && ! $was['names'] ) || ( $was['wait'] && $new['clear'] > $was['clear'] ) ) {
			GuardNgin_Standard_Timer::soon( 'aios' ); // The lock goes off now, or it can come.
		}
	}

	/**
	 * Write it, when it is new.
	 *
	 * @param array $new See OPTION.
	 */
	private static function save( $new ) {
		if ( $new === self::kept() || ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) ) {
			return;
		}
		self::NONE === $new ? delete_option( self::OPTION ) : update_option( self::OPTION, $new, false );
	}

	/**
	 * So many nights the lock waits for a person who manages the website. It begins with the first question.
	 *
	 * @return int
	 */
	public static function nights() {
		$is = self::kept();
		if ( ! $is['wait'] ) {
			self::save( array( 'wait' => time() ) + $is );
			return 0;
		}
		return (int) floor( ( time() - $is['wait'] ) / DAY_IN_SECONDS + 0.5 ); // A round does not begin at the same minute each night.
	}

	/**
	 * What was seen.
	 *
	 * @return array See OPTION.
	 */
	private static function kept() {
		$is  = get_option( self::OPTION );
		$is  = is_array( $is ) ? $is : array();
		$out = self::NONE;
		foreach ( $out as $key => $none ) {
			$out[ $key ] = isset( $is[ $key ] ) && gettype( $is[ $key ] ) === gettype( $none ) ? $is[ $key ] : $none;
		}
		if ( isset( $is['v'] ) && 2 <= $is['v'] ) {
			return $out;
		}
		// 1.6.0 took a login of a command on the server for one of a person, and until 1.7.1 GuardNgin's own look at wp-admin counted as a person.
		// So "private" alone, and that somebody came without a sign, prove nothing in such a note. The next person in wp-admin shows it again.
		return array( 'clear' => 0, 'bare' => 0, 'v' => 2 ) + ( array( 'private' ) === $out['names'] ? array( 'names' => array(), 'time' => 0 ) : array() ) + $out;
	}

	/**
	 * Is it a program on the server, and no person with a browser?
	 *
	 * @param mixed $agent What it says about itself.
	 * @return bool
	 */
	private static function is_program( $agent ) {
		return is_string( $agent ) && preg_match( '~^(?:WP[ -]CLI|WordPress/|PHP\b)|\bGuardNgin/~i', trim( $agent ) );
	}

	/**
	 * Signs in the logins that WordPress remembers: the last one came from inside the server, or people who logged in lately all have one
	 * and the same address. Not the logins that a program made, such as WP-CLI on the server itself: it always has the address 127.0.0.1, and
	 * no person came with it.
	 *
	 * @return array Empty, or "private", or "same".
	 */
	private static function logins() {
		global $wpdb;
		$all = array();
		foreach ( (array) $wpdb->get_results( "SELECT user_id, meta_value FROM $wpdb->usermeta WHERE meta_key = 'session_tokens' ORDER BY umeta_id DESC LIMIT 200" ) as $row ) {
			$tokens = isset( $row->user_id ) ? maybe_unserialize( $row->meta_value ) : array();
			foreach ( is_array( $tokens ) ? $tokens : array() as $one ) {
				$who = isset( $one['ua'] ) && is_string( $one['ua'] ) ? trim( $one['ua'] ) : '';
				if ( '' === $who || self::is_program( $who ) ) {
					continue;
				}
				$ip = isset( $one['ip'], $one['login'] ) ? self::addresses( $one['ip'] ) : array();
				$ip && ! self::is_here( $ip[0] ) && $all[] = array( (int) $one['login'], $ip[0], (int) $row->user_id );
			}
		}
		rsort( $all );
		if ( $all && self::is_inside( $all[0][1] ) ) {
			return array( 'private' );
		}
		$all = array_slice( $all, 0, 20 );
		return count( array_unique( array_column( $all, 2 ) ) ) > 2 && 1 === count( array_unique( array_column( $all, 1 ) ) ) ? array( 'same' ) : array();
	}

	/**
	 * Signs of a proxy that All-In-One Security does not know about.
	 *
	 * @param mixed $method Its setting "ip_retrieve_method".
	 * @return array Names, see read() and logins(). Empty = no sign. That alone is not enough, see clear().
	 */
	public static function signs( $method ) {
		$names = self::kept()['names'];
		if ( in_array( (string) $method, array( '', '0' ), true ) ) {
			return $names ? $names : self::logins();
		}
		// Somebody has chosen a header: right when it is one of those that come. The logins of WordPress know nothing about that.
		return self::fits( $method ) || ! array_diff( $names, array( 'same' ) ) ? array() : $names;
	}

	/**
	 * Does All-In-One Security take the address from a header that comes, with the address of the visitor in it?
	 *
	 * @param mixed $method Its setting "ip_retrieve_method".
	 * @return bool
	 */
	private static function fits( $method ) {
		return ! in_array( (string) $method, array( '', '0' ), true ) && in_array( array_search( (string) $method, self::HEADERS, true ), self::kept()['names'], true );
	}

	/**
	 * Is it known that the lock locks only the one who guesses?
	 *
	 * @param mixed $method Its setting "ip_retrieve_method".
	 * @return bool
	 */
	public static function clear( $method ) {
		return ! self::signs( $method ) && ( self::fits( $method ) || self::kept()['clear'] > time() - self::CLEAR * DAY_IN_SECONDS );
	}

	/**
	 * What does All-In-One Security need?
	 *
	 * @param array $names See signs().
	 * @return string
	 */
	public static function needs( $names ) {
		foreach ( $names as $name ) {
			if ( ! empty( self::HEADERS[ $name ] ) ) {
				return 'All-In-One Security must take the address of a visitor from ' . $name . '. Open AIOS > Settings > Advanced settings, "IP address detection settings", and choose it. The address beside it must be your own one: search the web for "what is my IP".';
			}
		}
		return ( array( 'same' ) === $names ? 'The people who logged in lately all have the same address. When they sit in one office, that is normal. When not' : 'PHP gets the address of a proxy, not the one of a visitor' ) . ': ask the hosting company to pass the real address of visitors on to PHP (REMOTE_ADDR).';
	}
}
