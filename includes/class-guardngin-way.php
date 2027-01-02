<?php
/**
 * How does this website send its email: itself, or through an SMTP plugin? Is that plugin needed?
 *
 * So that the team sees that a website without an SMTP plugin is like that on purpose, and nobody adds one for nothing.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Way
 */
class GuardNgin_Way {

	/**
	 * Option. way, since; tested, accepted, said (inbox, spam, nothing), said_at: the last test email of this way; free:
	 * when a person said that an email without a plugin arrived.
	 */
	const OPTION = 'guardngin_email';

	/** SMTP plugins: folder => name. */
	const PLUGINS = array(
		'easy-wp-smtp'     => 'Easy WP SMTP',
		'easy-wp-smtp-pro' => 'Easy WP SMTP',
		'wp-mail-smtp'     => 'WP Mail SMTP',
		'wp-mail-smtp-pro' => 'WP Mail SMTP',
		'fluent-smtp'      => 'FluentSMTP',
		'post-smtp'        => 'Post SMTP',
		'smtp-mailer'      => 'SMTP Mailer',
		'gmail-smtp'       => 'Gmail SMTP',
		'wp-smtp'          => 'WP SMTP',
		'suremails'        => 'SureMail',
		'site-mailer'      => 'Site Mailer',
		'mailgun'          => 'Mailgun',
		'wp-ses'           => 'WP Offload SES',
	);

	/**
	 * What a person can say about the test email: fix => word.
	 */
	const SAYS = array( 'email-inbox' => 'inbox', 'email-spam' => 'spam', 'email-nothing' => 'nothing' );

	/** What the point always says when no plugin is needed. */
	const FREE = 'No SMTP plugin is needed, please do not add one.';

	/** GuardNgin sends no email itself. These two ways are always there. */
	const HOW = 'Send a test email: press "Send test" under "Forms and WhatsApp". No such button there: go to Users, and press "Send password reset" below your own name.';

	/**
	 * The way now.
	 *
	 * @return string "website", or the name of the active SMTP plugin.
	 */
	public static function now() {
		$all = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		foreach ( $all as $file ) {
			$folder = strtok( (string) $file, '/' );
			if ( isset( self::PLUGINS[ $folder ] ) ) {
				return self::PLUGINS[ $folder ];
			}
		}
		return 'website';
	}

	/**
	 * What is known, brought up to date: another way starts without a test, and the form tests count too.
	 *
	 * @return array See OPTION.
	 */
	public static function state() {
		$old = GuardNgin_Lock::fresh( self::OPTION, array() );
		$s   = ( is_array( $old ) ? $old : array() ) + array( 'way' => '', 'since' => 0, 'tested' => 0, 'accepted' => 0, 'said' => '', 'said_at' => 0, 'free' => 0 );
		$way = self::now();
		if ( $way !== $s['way'] ) {
			$s = array( 'way' => $way, 'since' => time(), 'tested' => 0, 'accepted' => 0, 'said' => '', 'said_at' => 0 ) + $s;
		}
		foreach ( (array) GuardNgin_Lock::fresh( GuardNgin_Maillog::OPTION, array() ) as $l ) {
			$ok = 'sent' === $l['result'];
			// In the same second as the change of the way: nobody knows which way it went.
			if ( $l['time'] > max( $s['since'], $s['tested'] ) && ( $ok || 0 === strpos( $l['result'], 'failed' ) ) && 0 === strpos( $l['subject'], '[' . GuardNgin_Formtest::WORD ) ) {
				if ( $ok && 'inbox' === $s['said'] ) {
					continue; // The date stays the one of the email that arrived.
				}
				$s = array( 'tested' => $l['time'], 'accepted' => $ok ? 1 : 0, 'said' => '', 'said_at' => 0, 'free' => $ok || 'website' !== $way ? $s['free'] : 0 ) + $s;
			}
		}
		if ( $s !== $old && ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, $s, false );
		}
		return $s;
	}

	/**
	 * Some enquiries were saved, and nobody got their email. Does the email work again since then?
	 *
	 * Only the email of a form and a test of a form can say it, and the newest one of them must have gone out. When the
	 * mailbox of the client refused it, a test says nothing: it goes to another address. The day is kept, because the log has only 200 lines.
	 *
	 * @param int  $last Time of the newest enquiry that nobody got.
	 * @param bool $keep Keep the day? Only for the points about the enquiries.
	 * @return int Since when. 0 = it does not work, or nobody knows.
	 */
	public static function again( $last, $keep = true ) {
		$since = 0;
		$broke = 0;
		$bad   = array();
		$ours  = true; // Can a test say it?
		foreach ( (array) GuardNgin_Lock::fresh( GuardNgin_Maillog::OPTION, array() ) as $l ) {
			$test = 0 === strpos( $l['subject'], '[' . GuardNgin_Formtest::WORD );
			$form = isset( $l['form'] ) ? $l['form'] : '';
			if ( ! $test && '' === $form ) {
				continue;
			}
			if ( 0 === strpos( $l['result'], 'failed' ) ) {
				$bad[ $form ] = true;
				$ours         = $test ? $ours : ! GuardNgin_Maillog::theirs( $l['result'] ); // lane 155
				$since        = 0;
				$broke        = $l['time'];
			} elseif ( 'sent' === $l['result'] && $l['time'] > $last && ( $test ? $ours : ! isset( $bad[ $form ] ) ) ) {
				// Not the copy for the visitor of an enquiry whose other email failed.
				$since = $since ? $since : $l['time'];
				$ours  = true;
			}
		}
		$kept  = (int) GuardNgin_Vault::state( 'again' );
		$since = $kept > max( $last, $broke ) ? $kept : $since;
		$since = 'nothing' === self::state()['said'] ? 0 : $since; // Somebody looked: the test did not arrive.
		if ( $keep && ! GuardNgin_Site::readonly() ) {
			GuardNgin_Vault::keep( array( 'again' => $since ) );
		}
		return $since;
	}

	/**
	 * How the website sends its email, for a report and for "wp guardngin check". No address, server or
	 * login name.
	 *
	 * @param array|null $s State, null = now.
	 * @return array id, way, needed (yes, no, unknown), tested_at (Unix time or null), result (ok = it arrived, failed, unknown).
	 */
	public static function report( $s = null ) {
		$s      = $s ? $s : self::state();
		$result = ! $s['tested'] ? 'unknown' : ( ! $s['accepted'] || 'nothing' === $s['said'] ? 'failed' : ( 'inbox' === $s['said'] ? 'ok' : 'unknown' ) );
		$needed = 'website' === $s['way'] ? array( 'ok' => 'no', 'failed' => 'yes', 'unknown' => 'unknown' )[ $result ] : ( $s['free'] ? 'no' : 'unknown' );
		return array(
			'id'        => 'email-way',
			'way'       => $s['way'],
			'needed'    => $needed,
			'tested_at' => $s['tested'] ? (int) $s['tested'] : null,
			'result'    => $result,
		);
	}

	/**
	 * A person says where the test email is.
	 *
	 * @param string $fix One of SAYS.
	 * @return array ok, message, old, new.
	 */
	public static function say( $fix ) {
		$old = self::state();
		if ( ! $old['tested'] || $old['said'] ) {
			// Not a form test: the newest email that WordPress sent, to this person.
			foreach ( GuardNgin_Maillog::all() as $l ) {
				if ( 'sent' === $l['result'] && $l['time'] > max( $old['since'], $old['tested'], time() - DAY_IN_SECONDS ) ) {
					$old = array( 'tested' => $l['time'], 'accepted' => 1 ) + $old;
				}
			}
		}
		if ( ! $old['tested'] || ! $old['accepted'] ) {
			return array( 'ok' => false, 'message' => 'The website sent no email that can have arrived. ' . self::HOW );
		}
		$said = self::SAYS[ $fix ];
		$new  = array( 'said' => $said, 'said_at' => time() ) + $old;
		if ( 'website' === $old['way'] ) {
			$new['free'] = 'inbox' === $said ? time() : 0;
		}
		update_option( self::OPTION, $new, false );
		$words = array( 'inbox' => 'in the Inbox', 'spam' => 'in Spam', 'nothing' => 'nowhere' );
		return array( 'ok' => true, 'message' => 'Noted: the test email of ' . wp_date( 'j M Y', $old['tested'] ) . ' was ' . $words[ $said ] . '.', 'old' => array( 'state' => $old ), 'new' => array( 'tested' => $old['tested'] ) );
	}

	/**
	 * Undo of say(): the answer from before.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		$s = self::state();
		if ( $s['tested'] !== $line['new']['tested'] ) {
			return array( 'ok' => false, 'message' => 'There was another test after it. Nothing was put back.' );
		}
		update_option( self::OPTION, array_intersect_key( $line['old']['state'], array( 'said' => 1, 'said_at' => 1, 'free' => 1 ) ) + $s, false );
		return array( 'ok' => true, 'message' => 'The answer from before is back.' );
	}

	/**
	 * Where are the mailboxes of this domain, and may this server send for it?
	 *
	 * @param callable $ask  Name and type (MX, TXT, A) => list of answers.
	 * @param string   $host Host of the website.
	 * @param string   $ip   Address of this server, empty = not known.
	 * @return array place, may.
	 */
	public static function dns( $ask, $host, $ip = '' ) {
		$domain = preg_replace( '~^www\.~', '', $host );
		$mx     = $ask( $domain, 'MX' );
		while ( ! $mx && substr_count( $domain, '.' ) > 1 ) {
			$domain = substr( $domain, strpos( $domain, '.' ) + 1 );
			$mx     = $ask( $domain, 'MX' );
		}
		if ( ! $mx ) {
			return array( 'place' => '', 'may' => null );
		}
		$ours = array_filter( array_unique( array_merge( array( $ip ), $ask( $host, 'A' ) ) ), static function ( $a ) {
			return false !== filter_var( $a, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		} );
		$who  = GuardNgin_Runner::load( 'email' )::provider( $mx );
		if ( ! $who['spf'] ) {
			$there = array();
			foreach ( array_slice( $mx, 0, 3 ) as $name ) {
				$there = array_merge( $there, $ask( $name, 'A' ) );
			}
			return array( 'place' => array_intersect( $ours, $there ) ? 'here' : '', 'may' => null );
		}
		$txt = $ask( $domain, 'TXT' );
		if ( ! $txt ) {
			// No answer looks the same as no record.
			return array( 'place' => $who['name'], 'may' => null );
		}
		$spf = array_values( preg_grep( '~^v=spf1\b~i', $txt ) );
		// Another program than PHP can send the email from another address, so "no" only when the address is known for sure.
		return array( 'place' => $who['name'], 'may' => $ip && in_array( $ip, $ours, true ) && 1 === count( $spf ) ? self::allows( $ask, $domain, $spf[0], $ip ) : ( $spf ? null : false ) );
	}

	/**
	 * Does this SPF record name the server?
	 *
	 * @param callable $ask    See dns().
	 * @param string   $domain Domain of the record.
	 * @param string   $spf    Record.
	 * @param string   $ip     Address of the server.
	 * @param int      $deep   Records inside records.
	 * @return bool|null Null = something in it could not be read.
	 */
	public static function allows( $ask, $domain, $spf, $ip, $deep = 0 ) {
		$sure = true;
		$six  = false !== strpos( $ip, ':' ); // lane sender.
		foreach ( preg_split( '~\s+~', strtolower( trim( $spf ) ) ) as $part ) {
			$part = ltrim( $part, '+' );
			if ( $six && 0 === strpos( $part, 'ip' ) ) { // lane sender.
				if ( GuardNgin_Sender_Look::in_six( $ip, $part ) ) {
					return true;
				}
			} elseif ( preg_match( '~^ip4:([\d.]+)(?:/(\d+))?$~', $part, $m ) ) {
				$bits = isset( $m[2] ) ? min( 32, (int) $m[2] ) : 32;
				if ( 0 === $bits || ( ip2long( $ip ) >> ( 32 - $bits ) ) === ( ip2long( $m[1] ) >> ( 32 - $bits ) ) ) {
					return true;
				}
			} elseif ( preg_match( '~^(a|mx)(?::([a-z0-9._-]+))?$~', $part, $m ) ) {
				$name = isset( $m[2] ) ? $m[2] : $domain;
				foreach ( 'a' === $m[1] ? array( $name ) : array_slice( $ask( $name, 'MX' ), 0, 5 ) as $one ) {
					if ( $six ? GuardNgin_Sender_Look::same_six( $ip, $ask( $one, 'AAAA' ) ) : in_array( $ip, $ask( $one, 'A' ), true ) ) {
						return true;
					}
				}
			} elseif ( preg_match( '~^(?:include:|redirect=)([a-z0-9._-]+)$~', $part, $m ) ) {
				$in = $deep < 4 ? array_values( preg_grep( '~^v=spf1\b~i', $ask( $m[1], 'TXT' ) ) ) : array();
				$r  = $in ? self::allows( $ask, $m[1], $in[0], $ip, $deep + 1 ) : null;
				if ( $r ) {
					return true;
				}
				$sure = $sure && false === $r;
			} elseif ( ! preg_match( '~^(v=spf1|[?\~-]?all|ip6:.*|exp=.*)$~', $part ) ) {
				$sure = false; // exists, ptr, or with a macro.
			}
		}
		return $sure ? false : null;
	}
}
