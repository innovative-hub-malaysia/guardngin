<?php
/**
 * Why did nobody get the email of an enquiry? lane 155.
 *
 * The mail server says it, and the email log and the records of the mail plugins keep it: the mailbox is full, the address does not
 * exist, the login was refused, it looked like spam. GuardNgin never opens a mailbox and never sends an email to find out more.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Mail_Why
 */
class GuardNgin_Mail_Why {

	/** So far back it looks. */
	const BACK = 180 * DAY_IN_SECONDS;

	/** When nobody sent an enquiry for so long, the last answer of the mail server is not news any more. */
	const LATELY = 30 * DAY_IN_SECONDS;

	/** Seconds between two lines about the same email. */
	const NEAR = GuardNgin_Vault_Past::NEAR;

	/** What the mail server meant, and what helps. */
	const SAY = array(
		'mailbox full'           => array( 'the mailbox is full', 'A test email does not help, because it goes to another mailbox.' ),
		'sending limit'          => array( 'the service that sends the emails has reached its limit', 'Send a test email too, see below: does it work now?' ),
		'address refused'        => array( 'the mail server does not take emails for this address', 'Look at the address in the form: is it written right, and does this mailbox still exist?' ),
		'refused as spam'        => array( 'the mail server took the email for spam', 'Look at the points about SPF, DKIM and DMARC under "Email records". All good there: ask whoever manages the mailbox to let emails of this website through.' ),
		'sender not trusted'     => array( 'the mail server does not trust the sender', 'Look at the points about SPF, DKIM and DMARC under "Email records".' ),
		'login refused'          => array( 'the mailbox that sends the emails refused the login', 'Send a test email too, see below: does the login work now?' ),
		'no connection'          => array( 'the mail server did not answer', 'Send a test email too, see below: does it answer now?' ),
		'PHP mail does not work' => array( 'the server of this website cannot send emails itself', 'Send a test email too, see below: does it work now?' ),
	);

	/**
	 * All emails of forms that failed, each one once. The email log knows the address, the record of a mail plugin has the words of the
	 * mail server, so together they know more.
	 *
	 * @param int   $since Unix time.
	 * @param int[] $known Times of enquiries that nobody got.
	 * @return array[] The oldest first: time, why, to (as in the email log), form (can it be the email of a form?), theirs (is it proven that
	 *                 the owner of the form did not get it?), at (the server that refused the receiver, see GuardNgin_Mail_Ask::server().
	 *                 "record" = a mail plugin wrote it down, without the server. "other" = it refused somebody that the log does not name. Empty = not known).
	 */
	private static function failed( $since, $known ) {
		$log   = array();
		$masks = null;
		foreach ( GuardNgin_Maillog::all() as $l ) {
			if ( $l['time'] < $since || 0 !== strpos( $l['result'], 'failed' ) || empty( $l['form'] ) ) {
				continue;
			}
			$masks = null === $masks ? GuardNgin_Vault_Past::masks() : $masks;
			$log[] = array(
				'time' => $l['time'],
				'why'  => preg_match( '~\((.+)\)$~', $l['result'], $m ) ? $m[1] : '',
				'to'   => $l['to'],
				'form' => true,
				'theirs' => (bool) array_intersect( explode( ', ', $l['to'] ), $masks ),
				'at'   => isset( $l['at'] ) ? $l['at'] : '', // lane mailbox-again
			);
		}
		$out = array();
		foreach ( GuardNgin_Vault_Past::reasons( $since ) as $r ) {
			$one = array( 'time' => $r[0], 'why' => $r[1], 'to' => '', 'form' => $r[2] > 0, 'theirs' => 2 === $r[2], 'at' => $r[3] ? 'record' : '' );
			foreach ( $log as $n => $l ) {
				if ( abs( $l['time'] - $r[0] ) <= self::NEAR && ( '' === $r[1] || in_array( $l['why'], array( '', $r[1], 'address refused' ), true ) ) ) {
					// The log of an older GuardNgin calls a full mailbox "address refused".
					$one = array( 'why' => $r[1] ? $r[1] : $l['why'], 'theirs' => 2 === $r[2] || $l['theirs'], 'at' => $l['at'] ? $l['at'] : $one['at'] ) + $l;
					unset( $log[ $n ] );
					break;
				}
			}
			$out[] = $one;
		}
		$out = array_merge( $out, $log );
		foreach ( $out as $n => $l ) {
			foreach ( $known as $time ) {
				$out[ $n ]['theirs'] = $out[ $n ]['theirs'] || ( $l['form'] && abs( $time - $l['time'] ) <= self::NEAR );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['time'] - $b['time'];
			}
		);
		return $out;
	}

	/**
	 * Times of the newest enquiries that nobody got by email, as far as they are known.
	 *
	 * @return int[]
	 */
	private static function known() {
		$past   = get_option( GuardNgin_Vault::PAST );
		$counts = GuardNgin_Vault_Link::counts();
		return array_filter( array( GuardNgin_Vault::unsent()['last'], $counts ? (int) $counts['last'] : 0, isset( $past['last'] ) ? (int) $past['last'] : 0 ) );
	}

	/**
	 * Is the mailbox of the client full? Only when the newest email of a form that failed says so, and none went out to it since.
	 *
	 * @param array|null $all See lines(), when they were read already.
	 * @return array|null time (of the newest one), first, n (emails that it refused), to, at, late (nobody wrote for a long time). Null = no, or
	 *                    nobody knows.
	 */
	public static function full( $all = null ) {
		$last = self::newest( 'mailbox full', null === $all ? self::lines() : $all );
		return $last && $last['time'] > (int) GuardNgin_Vault::state( 'space' ) ? $last : null;
	}

	/**
	 * Has the service that sends the emails reached its limit? Then no email goes out, to whoever it is.
	 *
	 * @param array|null $all See lines(), when they were read already.
	 * @return array|null See full().
	 */
	public static function limit( $all = null ) {
		return self::newest( 'sending limit', null === $all ? self::lines() : $all );
	}

	/**
	 * What failed since BACK, for full() and limit().
	 *
	 * @return array[] See failed().
	 */
	private static function lines() {
		return self::failed( time() - self::BACK, self::known() );
	}

	/**
	 * Is this the reason of the newest email of a form that failed, and did none go out since?
	 *
	 * @param string $why See GuardNgin_Maillog::why().
	 * @param array  $all See lines().
	 * @return array|null See full().
	 */
	private static function newest( $why, $all ) {
		$all = array_values(
			array_filter(
				$all,
				static function ( $l ) use ( $why ) {
					// The limit counts for the copy of a visitor too.
					return $l['theirs'] || ( 'sending limit' === $why && $l['form'] );
				}
			)
		);
		$last = $all ? end( $all ) : array( 'why' => '' );
		if ( $last['why'] !== $why || self::since( $last ) ) {
			return null;
		}
		$all = wp_list_filter( $all, array( 'why' => $why ) );
		return array(
			'time'  => $last['time'],
			'first' => reset( $all )['time'],
			'n'     => count( $all ),
			'to'    => $last['to'],
			'at'    => $last['at'],
			'late'  => $last['time'] < time() - self::LATELY,
		);
	}

	/**
	 * The same as yes or no, for a point that must be there also when the database gives an error here.
	 *
	 * @return bool
	 */
	public static function is_full() {
		try {
			return (bool) self::full();
		} catch ( RuntimeException $e ) {
			return false;
		}
	}

	/**
	 * Did an email reach this mailbox after that one? A test does not say it, it goes to another mailbox. After a limit every email says
	 * it: then the service sends again.
	 *
	 * @param array $last Line of failed().
	 * @return bool
	 */
	private static function since( $last ) {
		$to = array_filter( explode( ', ', $last['to'] ) );
		foreach ( GuardNgin_Maillog::all() as $l ) {
			if ( 'sent' !== $l['result'] || $l['time'] <= $last['time'] ) {
				continue;
			}
			if ( 'sending limit' === $last['why'] ) {
				return true;
			}
			if ( '' !== $l['subject'] ) {
				continue;
			}
			if ( $to ? array_intersect( $to, explode( ', ', $l['to'] ) ) : ! empty( $l['form'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Step: the full mailbox, and the limit of the service that sends the emails.
	 *
	 * @return array Items.
	 */
	public static function mailbox() {
		$t   = 'GuardNgin_Tools';
		$all = self::lines();
		$out = array();
		$f   = self::limit( $all );
		if ( $f ) {
			$text  = 'The service that sends the emails of this website says that its limit is reached. ' . self::often( $f ) . ' Ask whoever manages that service: how many emails does the plan allow, and when does it start again? A bigger plan helps at once. No mailbox has to be emptied for this. Then send a test email, see below: this point goes as soon as an email goes out again.';
			$out[] = ( $f['late'] ? $t::item( 'vault-limit', 'ask', 'The service that sends the emails was at its limit when the last enquiry came', $text ) : $t::item( 'vault-limit', 'ask', 'New enquiries do not reach you, because the service that sends the emails has reached its limit', $text ) + array( 'now' => true ) ) + array( 'who' => 'you' );
		}
		$f = self::full( $all );
		if ( ! $f || GuardNgin_Mail_Ask::space( $f ) ) { // lane mailbox-again
			return $out;
		}
		$said = GuardNgin_Mail_Ask::said( $f['time'] );
		$day  = $said ? 'GuardNgin asked the mail server on ' . wp_date( 'j M Y', GuardNgin_Mail_Ask::last()['at'] ) . ', without sending an email: ' : '';
		$day  = 'full' === $said ? $day . 'the mailbox is still full. It asks again every day, and this point goes by itself when there is space. ' : ( $said ? $day . 'it takes emails for this mailbox now. This server did not say "full" to GuardNgin before, so that is no proof yet. Please look into the mailbox. Is it still full? ' : '' );
		$text = 'The mail server says "mailbox full". ' . self::often( $f ) . ( $f['to'] ? ' Mailbox: ' . $f['to'] . '.' : '' ) . ' ' . $day . 'Delete old emails there, also in Sent and in the trash, or ask whoever manages the mailboxes for more space. Then press "There is space again". GuardNgin does not look into a mailbox: the next enquiry shows if it works, and this point comes back when it does not.';
		$out[] = ( $f['late'] ? $t::item( 'vault-mailbox', 'ask', 'The mailbox was full when the last enquiry came', $text, 'mailbox-space' ) : $t::item( 'vault-mailbox', 'ask', 'New enquiries do not reach you, because your mailbox is full', $text, 'mailbox-space' ) + array( 'now' => true ) ) + array( 'who' => 'you' );
		return $out;
	}

	/**
	 * How often, and when?
	 *
	 * @param array $f n, first, time.
	 * @return string
	 */
	private static function often( $f ) {
		$last = wp_date( 'j M Y, H:i', $f['time'] );
		return 1 === $f['n'] ? 'It refused an email on ' . $last . '.' : 'It refused ' . $f['n'] . ' emails since ' . wp_date( 'j M Y', $f['first'] ) . ', the last one on ' . $last . '.';
	}

	/**
	 * Why did nobody get these enquiries?
	 *
	 * @param int $first Time of the first one.
	 * @param int $last  Time of the last one.
	 * @return string One or two sentences. Empty = the records do not say it.
	 */
	public static function text( $first, $last ) {
		try {
			$all = array_filter(
				self::failed( $first - self::NEAR, array( $first, $last ) ),
				static function ( $l ) use ( $last ) {
					return $l['why'] && $l['form'] && $l['time'] <= $last + self::NEAR;
				}
			);
			$back = self::lines();
		} catch ( RuntimeException $e ) {
			return ''; // The enquiries themselves are known, and that is what counts.
		}
		$sure = wp_list_filter( $all, array( 'theirs' => true ) );
		if ( ! $sure || ! isset( self::SAY[ end( $sure )['why'] ] ) ) {
			return '';
		}
		// The newest reason is the one that still counts.
		$why  = end( $sure )['why'];
		$all  = wp_list_filter( $all, array( 'why' => $why ) );
		$when = wp_date( 'j M Y', end( $all )['time'] );
		return 'The record of the emails says why: ' . self::SAY[ $why ][0] . ' (' . ( 1 === count( $all ) ? 'on ' : count( $all ) . ' times, the last time on ' ) . $when . '). ' . ( 'mailbox full' === $why && self::full( $back ) ? 'See the point about the full mailbox. ' : '' ) . ( 'sending limit' === $why && self::limit( $back ) ? 'See the point about the limit. ' : '' ) . self::SAY[ $why ][1];
	}

	/**
	 * A person says that there is space in the mailbox again.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function space() {
		$f = self::full();
		if ( ! $f ) {
			return array( 'ok' => false, 'message' => 'The mail server does not say any more that the mailbox is full. Nothing was changed.' );
		}
		$old = (int) GuardNgin_Vault::state( 'space' );
		GuardNgin_Vault::keep( array( 'space' => time() ) );
		return array( 'ok' => true, 'message' => 'Noted: there is space in the mailbox again. The next enquiry shows if its email arrives.', 'old' => array( 'space' => $old ), 'new' => array() );
	}

	/**
	 * Undo of space(): the point comes back.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		GuardNgin_Vault::keep( array( 'space' => (int) $line['old']['space'] ) );
		return array( 'ok' => true, 'message' => 'The point is back.' );
	}
}
