<?php
/**
 * May the website send its emails as its own domain? The check, the test and the switch. lane sender.
 *
 * What it does at each email is in GuardNgin_Sender.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Sender_Look
 */
class GuardNgin_Sender_Look {

	const FIX   = 'sender-own';

	/** So often an email can fail with it. Then GuardNgin does not try it again by itself. */
	const BROKE = 3;

	/** What it is, for the page. */
	const WHAT = 'Every email also has a sender that nobody sees. ';

	/**
	 * The address that WordPress takes when a form names none, after everything that changes it.
	 *
	 * @return string
	 */
	public static function from() {
		$host = preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) ) );
		return (string) apply_filters( 'wp_mail_from', 'wordpress@' . $host ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- of WordPress.
	}

	/**
	 * Which address of this domain takes emails? First the receivers of the forms, the one of most forms before the others, then the
	 * administration email of WordPress. Never one only because it stands in "From".
	 *
	 * @param string $domain Domain.
	 * @param array  $old    The choice of before. It stays when the database does not answer.
	 * @return array See GuardNgin_Sender::box(). Empty = none.
	 */
	public static function choose( $domain, $old = array() ) {
		global $wpdb;
		$wpdb->last_error = '';
		$ids              = (array) $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND ( post_type = 'wpcf7_contact_form' OR post_content LIKE '%[et\\_pb\\_contact\\_form %' OR post_content LIKE '%wp:divi/contact-form %' ) ORDER BY ID LIMIT 200" ); // phpcs:ignore WordPress.DB
		if ( '' !== (string) $wpdb->last_error ) {
			return $old;
		}
		$n  = array();
		$at = array();
		foreach ( $ids as $id ) {
			foreach ( GuardNgin_Sender::receivers( (int) $id ) as $one ) {
				$n[ $one ]  = ( isset( $n[ $one ] ) ? $n[ $one ] : 0 ) + 1;
				$at[ $one ] = isset( $at[ $one ] ) ? $at[ $one ] : (int) $id;
			}
		}
		$all = array_keys( $n );
		usort(
			$all,
			static function ( $a, $b ) use ( $n, $at ) {
				return $n[ $a ] === $n[ $b ] ? $at[ $a ] - $at[ $b ] : $n[ $b ] - $n[ $a ];
			}
		);
		$admin = GuardNgin_Sender::receivers( 0 )[0];
		if ( ! isset( $at[ $admin ] ) ) {
			$all[]        = $admin;
			$at[ $admin ] = 0;
		}
		try {
			$full = GuardNgin_Mail_Why::full();
		} catch ( RuntimeException $e ) {
			$full = null;
		}
		foreach ( $all as $one ) {
			if ( preg_match( GuardNgin_Sender::SAFE, $one, $m ) && $m[1] === $domain && is_email( $one ) && ! self::refuses( $one, $full, isset( $n[ $one ] ) ) ) {
				return array( 'id' => $at[ $one ], 'sum' => md5( $one ) );
			}
		}
		return array();
	}

	/**
	 * Did the mail server say that this mailbox is full or does not exist, and did no email go out to it since?
	 *
	 * @param string     $one  Address.
	 * @param array|null $full See GuardNgin_Mail_Why::full().
	 * @param bool       $form Does a form send to it? Then it can be the full one that nobody has named.
	 * @return bool
	 */
	private static function refuses( $one, $full, $form ) {
		$mask = GuardNgin_Maillog::mask( $one );
		if ( $full && ( '' === $full['to'] ? $form : in_array( $mask, explode( ', ', $full['to'] ), true ) ) ) {
			return true;
		}
		$no = false;
		foreach ( GuardNgin_Maillog::all() as $l ) {
			if ( in_array( $mask, explode( ', ', $l['to'] ), true ) ) {
				$bad = 'failed (address refused)' === $l['result'] || ( 'failed (mailbox full)' === $l['result'] && $l['time'] > (int) GuardNgin_Vault::state( 'space' ) );
				$no  = $bad || ( $no && 'sent' !== $l['result'] );
			}
		}
		return $no;
	}

	/**
	 * Every public address of this server that is known. The email can leave from each of them.
	 *
	 * @param callable $ask  Name and type of record => list.
	 * @param string   $ip   Address that the web server says. Empty = not known, as for a timer without a web server. Then its name has to do.
	 * @param string   $name Name of the server.
	 * @return string[] Empty = not known.
	 */
	public static function addresses( $ask, $ip, $name ) {
		$public = static function ( $a ) {
			return false !== filter_var( $a, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		};
		$more   = preg_match( '~^[a-z0-9-]+(?:\.[a-z0-9-]+)+$~i', $name ) ? array_merge( $ask( $name, 'A' ), $ask( $name, 'AAAA' ) ) : array();
		return array_values( array_unique( array_filter( array_merge( array( $ip ), $more ), $public ) ) );
	}

	/**
	 * Does the SPF record of exactly this domain allow all these addresses? It does not count for a subdomain.
	 *
	 * @param callable $ask    See addresses().
	 * @param string   $domain Domain.
	 * @param string[] $ours   Addresses.
	 * @param bool     $dark   Set to true by $ask when DNS gave no answer.
	 * @return bool|null Null = not known.
	 */
	public static function allowed( $ask, $domain, $ours, &$dark ) {
		$spf = array_values( preg_grep( '~^v=spf1\b~i', $ask( $domain, 'TXT' ) ) );
		if ( ! $ours || ! $spf ) {
			return $ours && ! $dark ? false : null;
		}
		if ( 1 !== count( $spf ) || 0 === strpos( GuardNgin_Runner::load( 'email' )::judge_spf( $spf, '' ), 'more than' ) ) {
			return false; // Then SPF fails for everybody.
		}
		foreach ( $ours as $ip ) {
			$r = GuardNgin_Way::allows( $ask, $domain, $spf[0], $ip );
			if ( ! $r ) {
				return $dark ? null : $r;
			}
		}
		return true;
	}

	/**
	 * Is this address of the new kind in the part of an SPF record?
	 *
	 * @param string $ip   Address.
	 * @param string $part ip6:address, or ip6:address/bits. One with ip4 never fits.
	 * @return bool
	 */
	public static function in_six( $ip, $part ) {
		if ( ! preg_match( '~^ip6:([0-9a-f:.]+)(?:/(\d{1,3}))?$~', $part, $m ) ) {
			return false;
		}
		$a = (string) @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- it warns about a wrong one.
		$b = (string) @inet_pton( $m[1] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- as above.
		if ( 16 !== strlen( $a ) || 16 !== strlen( $b ) ) {
			return false;
		}
		$bits = isset( $m[2] ) ? min( 128, (int) $m[2] ) : 128;
		$all  = (int) floor( $bits / 8 );
		$rest = $bits % 8;
		return substr( $a, 0, $all ) === substr( $b, 0, $all ) && ( ! $rest || ord( $a[ $all ] ) >> ( 8 - $rest ) === ord( $b[ $all ] ) >> ( 8 - $rest ) );
	}

	/**
	 * Is this address in the list? One address can be written in several ways.
	 *
	 * @param string   $ip   Address.
	 * @param string[] $list Addresses.
	 * @return bool
	 */
	public static function same_six( $ip, $list ) {
		foreach ( $list as $one ) {
			if ( self::in_six( $ip, 'ip6:' . strtolower( $one ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The step of the check: look at the SPF records, keep what they say, and make the point.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null Null = it goes on in the next request.
	 */
	public static function step( $job ) {
		if ( 'website' !== GuardNgin_Way::now() ) {
			return array(); // A plugin sends the emails, and sets this itself.
		}
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array( self::item( GuardNgin_Sender::state(), null ) );
		}
		$job->data += array( 'asked' => array() );
		$late       = false;
		$dark       = false;
		$ask        = static function ( $name, $type ) use ( $job, &$late, &$dark ) {
			$key = $type . ' ' . $name;
			if ( ! isset( $job->data['asked'][ $key ] ) ) {
				if ( $late || ( $job->data['asked'] && ! GuardNgin_Job::more( 3 ) ) ) {
					$late = true; // One question can take long. The next request goes on with the answers so far.
					return array();
				}
				$job->data['asked'][ $key ] = GuardNgin_Sight::aside(
					static function () use ( $name, $type ) {
						return GuardNgin_Sight::dns( $name, $type, array( 'MX' => 'target', 'TXT' => 'txt', 'A' => 'ip', 'AAAA' => 'ipv6' )[ $type ] );
					}
				);
			}
			$dark = $dark || false === $job->data['asked'][ $key ];
			return (array) ( $job->data['asked'][ $key ] ? $job->data['asked'][ $key ] : array() );
		};
		$found = self::look( $ask, isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '', $dark );
		if ( $late ) {
			return null;
		}
		if ( ! $found ) {
			return array(); // An address without a domain, such as localhost.
		}
		$s = self::keep( $found );
		return array( self::item( $s, in_array( true, $found, true ) ? true : ( in_array( null, $found, true ) ? null : false ) ) );
	}

	/**
	 * What do the SPF records of the domains of this website say? The website itself, and the domains above it.
	 *
	 * @param callable $ask  See addresses().
	 * @param string   $ip   Address that the web server says.
	 * @param bool     $dark See allowed().
	 * @return array Domain => true, false or null (not known).
	 */
	public static function look( $ask, $ip, &$dark ) {
		$ours = self::addresses( $ask, $ip, function_exists( 'gethostname' ) ? (string) gethostname() : '' );
		$out  = array();
		foreach ( array( home_url(), network_home_url() ) as $url ) {
			$domain = preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
			while ( preg_match( '~\.[a-z][a-z0-9-]+$~', $domain ) && count( $out ) < 4 ) {
				if ( ! array_key_exists( $domain, $out ) ) {
					$dark           = false;
					$out[ $domain ] = self::allowed( $ask, $domain, $ours, $dark );
				}
				$domain = substr_count( $domain, '.' ) > 1 ? substr( $domain, strpos( $domain, '.' ) + 1 ) : '';
			}
		}
		return $out;
	}

	/**
	 * Keep it: a yes with its day, a no takes the old yes away, and without an answer everything stays. And which address is the hidden sender.
	 *
	 * @param array $found See look().
	 * @return array State.
	 */
	public static function keep( $found ) {
		$old  = GuardNgin_Sender::state();
		$s    = $old;
		$host = GuardNgin_Sender::host();
		if ( $s['host'] !== $host ) {
			// Another server: nothing of what was known or tested counts here.
			$s = array( 'on' => 0, 'domains' => array(), 'host' => $host, 'box' => array(), 'broke' => 0, 'no' => '', 'no_at' => 0 );
		}
		foreach ( $found as $domain => $may ) {
			if ( $may ) {
				$s['domains'][ $domain ] = time();
			} elseif ( false === $may ) {
				unset( $s['domains'][ $domain ] );
			}
		}
		$s['box'] = self::choose( strtolower( substr( (string) strrchr( self::from(), '@' ), 1 ) ), $s['box'] );
		if ( $s !== $old && ! GuardNgin_Site::readonly() ) {
			update_option( GuardNgin_Sender::OPTION, $s, false );
		}
		return $s;
	}

	/**
	 * The point.
	 *
	 * @param array     $s   State.
	 * @param bool|null $may Does one of the domains allow this server? Null = not known.
	 * @return array Item.
	 */
	public static function item( $s, $may ) {
		$t    = 'GuardNgin_Tools';
		$stop = GuardNgin_Sender::hindered();
		if ( 'host' === $stop ) {
			return $t::item( 'email-sender', 'ok', 'The hosting company sets the hidden sender of the emails', self::WHAT . 'This server has its own rule for it, so GuardNgin does not touch it.' );
		}
		if ( 'functions' === $stop ) {
			return $t::item( 'email-sender', 'info', 'The emails leave with the name of the server as their hidden sender', self::WHAT . 'The hosting company has switched off a function of PHP that is needed to change it. The emails go out as before.' );
		}
		$fits   = GuardNgin_Sender::may( self::from(), $s );
		$hidden = GuardNgin_Sender::hidden( self::from(), $s );
		if ( $fits && '' === $hidden ) {
			return $t::item( 'email-sender', 'info', 'The emails leave with the name of the server as their hidden sender', self::WHAT . 'GuardNgin can set it to an address of your domain, but this has to be a mailbox that takes emails: one that gets the emails of a form, or the administration email of WordPress. GuardNgin found none that it can use. The emails go out as before.' );
		}
		if ( $s['on'] && $fits ) {
			return $t::item( 'email-sender', 'ok', 'The website sends its emails as its own domain', self::WHAT . 'GuardNgin sets it to ' . GuardNgin_Maillog::mask( $hidden ) . ', an address of your domain that takes emails. So other mail servers can see that your domain allows this server. When an email cannot be delivered, the message about it comes to this mailbox. All this helps, but no one can promise that an email never lands in Spam.' );
		}
		if ( 'server' === $s['no'] || $s['broke'] >= self::BROKE ) {
			return $t::item( 'email-sender', 'info', 'This server does not take your domain as the hidden sender of an email', self::WHAT . 'GuardNgin tried to set it to your domain, and the server refused. So it stays the name of the server. The emails go out as before.' );
		}
		if ( $fits && '' === (string) GuardNgin_Settings::get( 'test_email' ) ) {
			return $t::item( 'email-sender', 'info', 'The website can send its emails as its own domain, after a test', self::WHAT . 'Now it is the name of the server. GuardNgin changes it to your domain by itself, but it sends one test email before. For that it needs an address: type one in under GuardNgin > Settings.' );
		}
		if ( $fits ) {
			return $t::item( 'email-sender', 'fix', 'The emails leave with the name of the server as their hidden sender', self::WHAT . 'Other mail servers look at it, and then they do not see that your domain allows this server. GuardNgin sends one test email to its own test address, and then sets it to ' . GuardNgin_Maillog::mask( $hidden ) . '. When an email cannot be delivered, the message about it comes to this mailbox. What people read in an email stays the same.', self::FIX );
		}
		if ( null === $may ) {
			return $t::item( 'email-sender', 'info', 'It is not known if the emails can leave as your own domain', self::WHAT . 'DNS or the server did not say if your domain allows this server. The emails go out as before.' ) + array( 'unknown' => 'try' );
		}
		return $t::item( 'email-sender', 'info', 'The emails leave with the name of the server as their hidden sender', self::WHAT . ( $may ? 'The emails come from an address of another domain, so GuardNgin does not change it.' : 'The SPF record of your domain does not name every address of this server, so GuardNgin does not change it. The company that manages the domain can add them.' ) );
	}

	/**
	 * Send one test email to the test address of GuardNgin, without any plugin and without a hook: no other plugin counts it or saves it.
	 *
	 * @param string $from   Sender that everybody sees.
	 * @param string $hidden Sender that nobody sees. Empty = the one of the server.
	 * @return bool Did the server take it?
	 */
	public static function send( $from, $hidden ) {
		if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer', false ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		try {
			$m = new PHPMailer\PHPMailer\PHPMailer( true );
			$m->isMail();
			$m->CharSet = 'UTF-8';
			$m->setFrom( $from, 'GuardNgin', false );
			$m->addAddress( (string) GuardNgin_Settings::get( 'test_email' ) );
			$m->Subject = '[' . GuardNgin_Formtest::WORD . '] ' . $host . ': test email of GuardNgin';
			$m->Body    = "This is a test of GuardNgin on $host. It shows that the server takes emails of this website. You can delete it.";
			$m->Sender  = $hidden;
			return (bool) $m->send();
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * The fix: test it, and switch it on only when the server takes it. Nothing is changed before, so PHP can stop at any moment.
	 *
	 * @return array ok, message, old, new, later.
	 */
	public static function go() {
		$s      = GuardNgin_Sender::state();
		$from   = self::from();
		$hidden = GuardNgin_Sender::hidden( $from, $s );
		if ( '' === $hidden || 'website' !== GuardNgin_Way::now() || '' === (string) GuardNgin_Settings::get( 'test_email' ) ) {
			return array( 'ok' => false, 'message' => 'It does not fit any more. Nothing was changed. The next check looks again.', 'later' => true );
		}
		if ( self::send( $from, $hidden ) ) {
			// For "How the website sends its email": a person can say there if it arrived.
			GuardNgin_Maillog::$own = true;
			GuardNgin_Maillog::ok( array( 'to' => GuardNgin_Settings::get( 'test_email' ), 'subject' => '[' . GuardNgin_Formtest::WORD . '] test email of GuardNgin' ) );
			GuardNgin_Maillog::$own = false;
			update_option( GuardNgin_Sender::OPTION, array( 'on' => time(), 'no' => '', 'no_at' => 0 ) + $s, false );
			return array( 'ok' => true, 'message' => 'The website sends its emails as its own domain now. A test email was sent before, and the server took it. When an email cannot be delivered, the message about it comes to a mailbox of your domain now. What people read in an email stays the same.', 'old' => array(), 'new' => array( 'on' => 1 ) );
		}
		if ( self::send( $from, '' ) ) {
			update_option( GuardNgin_Sender::OPTION, array( 'on' => 0, 'no' => 'server', 'no_at' => time() ) + $s, false );
			return array( 'ok' => false, 'message' => 'The server does not take your domain as the hidden sender. So nothing was changed, and the emails go out as before.', 'later' => true ); // On another server the point comes back.
		}
		return array( 'ok' => false, 'message' => 'The server took no test email, also not one as before. So this was not the reason, and nothing was changed. GuardNgin tries it again in some days.', 'later' => true );
	}

	/**
	 * Undo.
	 *
	 * @return array ok, message.
	 */
	public static function undo() {
		update_option( GuardNgin_Sender::OPTION, array( 'on' => 0 ) + GuardNgin_Sender::state(), false );
		return array( 'ok' => true, 'message' => 'The server sets the hidden sender of the emails again, as before. GuardNgin does not change it by itself any more.' );
	}
}
