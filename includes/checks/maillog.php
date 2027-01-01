<?php
/**
 * Module: the email log
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Maillog
 */
class GuardNgin_Check_Maillog {

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t    = 'GuardNgin_Tools';
		$n    = array( 'sent' => 0, 'failed' => 0, 'held' => 0 );
		$e    = '';
		$list = array();
		$sent = -1;
		$none = array();
		foreach ( GuardNgin_Maillog::all() as $l ) {
			$l['kind'] = strtok( $l['result'], ' ' );
			// Without a receiver: not one of the emails that somebody waits for. A line from before 1.4.1 does not say why it has no address.
			if ( isset( $l['nobody'] ) || ( '' === $l['to'] . $l['subject'] && 'failed (address refused)' === $l['result'] && ! isset( $l['form'] ) ) ) {
				$l['time'] > time() - 7 * DAY_IN_SECONDS ? $none[] = $l : null;
				continue;
			}
			if ( $l['time'] > time() - 30 * DAY_IN_SECONDS && isset( $n[ $l['kind'] ] ) ) {
				$sent   = 'sent' === $l['kind'] ? count( $list ) : $sent;
				$list[] = $l;
			}
		}
		// Refused logins since the last email that went out, and the ones before it: that is over.
		$refused = 0;
		$since   = 0;
		$over    = array();
		$times   = array();
		$forms   = array();
		$again   = 0;
		$busy    = false;
		foreach ( $list as $at => $l ) {
			$no   = 'failed (login refused)' === $l['result'];
			$busy = $busy && 'sent' !== $l['kind'];
			if ( $no && $at < $sent ) {
				$over[] = $l['time'];
				$again  = 0;
				if ( ! $busy ) {
					$times[] = array( $l['time'], $l['time'] );
				}
				$busy                             = true;
				$times[ count( $times ) - 1 ][1] = $l['time'];
				if ( isset( $l['form'] ) ) {
					// One enquiry can have two emails: ours and the one for the visitor.
					$forms[ $l['form'] ] = true;
				}
				continue;
			}
			$again = $over && ! $again && 'sent' === $l['kind'] ? $l['time'] : $again;
			++$n[ $l['kind'] ];
			if ( $no ) {
				$since = $refused ? $since : $l['time'];
				++$refused;
			} elseif ( 'held' !== $l['kind'] ) {
				$refused = 0;
			}
			$e = 'failed' === $l['kind'] ? wp_date( 'Y-m-d H:i', $l['time'] ) . ', to ' . ( '' === $l['to'] ? 'an unknown address' : $l['to'] ) . ( isset( $l['by'] ) ? ', from ' . GuardNgin_Over::plugin( $l['by'] ) : '' ) . ': ' . $l['result'] : $e;
		}
		if ( $refused ) {
			// Nothing was sent since: this is no single email, but all of them.
			return array( $t::item( 'maillog-login', 'ask', 'This website sends no email at all, also no enquiries: the mailbox refuses the login', 'Since ' . wp_date( 'Y-m-d H:i', $since ) . ', emails that did not go out: ' . $refused . '. Usually the password of the mailbox was changed. Set the new one in ' . self::sender() . ', and send its test email. Nobody has the password: ask the hosting company, or whoever manages the mailboxes. Enquiries of this time did not arrive by email: look for them where the form keeps them.' ) + GuardNgin_Ignored::exact( array( $since ) ) );
		}
		$none = $none ? self::nobody( $none ) : array();
		if ( ! array_sum( $n ) ) {
			return $none ? $none : array( $t::item( 'maillog', 'info', 'No emails in the log yet', 'The log starts when GuardNgin is switched on.' ) );
		}
		if ( $n['failed'] ) {
			list( $last, $since, $maybe ) = self::over( $list );
			// These emails themselves are gone: that must be said, also when everything works.
			$works = $last ? ' ' . ( 1 === $n['failed'] ? 'This email' : 'These emails' ) . ' did not arrive, and nobody sends ' . ( 1 === $n['failed'] ? 'it' : 'them' ) . ' again. Emails work since ' . wp_date( 'Y-m-d H:i', $since ) . '. ' : '';
			$title = $last ? ': ' . $n['failed'] . '. Emails work again since ' . GuardNgin_Over::day( $since ) : '';
			if ( $last && $maybe ) {
				$out = array( $t::item( 'maillog', 'ask', 'Emails that did not arrive, perhaps with a question or an order' . $title, 'Last one ' . $e . '.' . $works . 'Look where the form or the shop keeps its messages: is there one of that time that nobody answered? Sent: ' . $n['sent'] . '.' ) );
			} elseif ( ! $last ) {
				$out = array( $t::item( 'maillog', 'ask', 'Emails that could not be sent: ' . $n['failed'], 'Last one ' . $e . '. Sent: ' . $n['sent'] . '.' ) );
			} elseif ( $last > time() - 7 * DAY_IN_SECONDS ) {
				$out = array( $t::item( 'maillog', 'info', 'Emails that did not arrive' . $title, 'Last one ' . $e . '.' . $works . 'Sent: ' . $n['sent'] . '.' ) );
			} else {
				$out = array( $t::item( 'maillog', 'ok', 'Emails sent in 30 days: ' . $n['sent'], 'Not sent: ' . $n['failed'] . ', the last one on ' . wp_date( 'Y-m-d', $last ) . '. After that, emails to the same address went out.' ) );
			}
		} else {
			$out = array( $t::item( 'maillog', 'ok', 'Emails sent in 30 days: ' . $n['sent'], ( $n['held'] ? 'Form tests held back: ' . $n['held'] . '. ' : '' ) . '"Sent" means that the server took it. It can still land in Spam.' ) );
		}
		if ( $over ) {
			$first = wp_date( 'Y-m-d H:i', $over[0] );
			$last  = wp_date( 'Y-m-d H:i', end( $over ) );
			$when  = ( $first === $last ? 'On ' . $first : 'Between ' . $first . ' and ' . $last );
			$works = ' Emails go out again since ' . wp_date( 'Y-m-d H:i', $again ) . '.';

			list( $lost, $where ) = self::enquiries( $times, count( $forms ) );
			if ( $lost ) {
				$out[] = $t::item( 'maillog-enquiries', 'ask', 'Enquiries that did not arrive by email: ' . $lost, $when . ' the mailbox refused the login of this website.' . $works . ' Nobody got these enquiries by email. ' . $where . ' Then answer them.' ) + GuardNgin_Ignored::exact( array( end( $times ) ) );
			} else {
				$out[] = $t::item( 'maillog-login', 'info', 'The mailbox refused the login for some time, emails that did not go out: ' . count( $over ), $when . '.' . $works . ' Enquiries of that time did not arrive by email: look for them where the form keeps them.' );
				self::tell( end( $times )[0], $when . '.' . $works . ' Emails that did not go out: ' . count( $over ) . '.' );
			}
		}
		return array_merge( $out, $none );
	}

	/**
	 * Emails without any receiver. A plugin has a field for an address, and nobody typed one in.
	 *
	 * @param array $list Lines of the log.
	 * @return array One point.
	 */
	private static function nobody( $list ) {
		$t    = 'GuardNgin_Tools';
		$from = array();
		foreach ( $list as $l ) {
			isset( $l['by'] ) ? $from[ $l['by'] ] = GuardNgin_Over::plugin( $l['by'] ) : null;
		}
		$last = wp_date( 'Y-m-d H:i', end( $list )['time'] );
		return array( $t::item( 'maillog-nobody', 'info', 'Emails without a receiver: ' . count( $list ), 'Last one ' . $last . ( $from ? ', from ' . $t::join( $from, 3 ) : '' ) . '. No address is typed in for this email, so it goes to nobody. ' . ( $from ? 'Type one in there, or switch the email off.' : 'GuardNgin writes down the name of the plugin the next time.' ) ) );
	}

	/**
	 * Are the emails that failed only something of the past? Only when every one of them was followed by an email to the same address
	 * that went out. The email of an enquiry is never over by that, because its text is lost: only Form Vault knows if it is, and has
	 * a point of its own for it. The refused logins have their own points too.
	 *
	 * @param array $list Lines of the log, the oldest first.
	 * @return array Time of the last one that failed (0 = not over), time of the first one that went out after it, and: can one of them
	 *               be the question or the order of a visitor?
	 */
	private static function over( $list ) {
		$is    = GuardNgin_Vault_Link::status();
		$keeps = ! empty( $is['healthy'] ) && ! empty( $is['saves_since'] ) ? (int) $is['saves_since'] : PHP_INT_MAX;
		$wait  = array();
		$last  = 0;
		$since = 0;
		$maybe = false;
		// Before 1.4.1 only Contact Form 7 and Divi were noted. Another plugin for forms, or a shop: nobody knows.
		$other = array_filter( (array) get_option( 'active_plugins', array() ), static function ( $file ) {
			return GuardNgin_Maillog::sells( dirname( $file ) ) && ! preg_match( '~^(contact-form-7|form-vault)|cf7~', $file );
		} );
		foreach ( $list as $l ) {
			if ( 'sent' === $l['kind'] ) {
				$since = $since ? $since : $l['time'];
				unset( $wait[ $l['to'] ] );
			} elseif ( 'failed' === $l['kind'] && 'failed (login refused)' !== $l['result'] ) {
				if ( '' === $l['to'] || ( isset( $l['form'] ) && $l['time'] < $keeps ) ) {
					return array( 0, 0, false );
				}
				$last  = $l['time'];
				$since = 0;
				$maybe = $maybe || ( ! isset( $l['form'] ) && ( isset( $l['visitor'] ) ? $l['visitor'] : $other ) );
				if ( ! isset( $l['form'] ) || ! GuardNgin_Way::again( $last, false ) ) {
					$wait[ $l['to'] ] = true;
				}
			}
		}
		return $wait || ! $since ? array( 0, 0, false ) : array( $last, $since, $maybe );
	}

	/**
	 * It began and ended between two rounds, so no round had a problem to report. One event for the history.
	 *
	 * @param int    $since When it began, the last time.
	 * @param string $what  Text.
	 */
	private static function tell( $since, $what ) {
		if ( ! in_array( 'maillog-login', array_column( GuardNgin_Events::all( $since, 0 ), 'id' ), true ) ) {
			GuardNgin_Events::add( 'solved', 'maillog-login', 'info', 'The mailbox refused the login for some time. Emails go out again', array( 'what' => $what, 'by' => GuardNgin_Solved::OTHER ) ); // lane solved
		}
	}

	/**
	 * How many enquiries came while the mailbox refused the login? Only counted, nothing of them is read.
	 *
	 * @param array $times When: pairs of the first and the last refused email.
	 * @param int   $forms So many the email log itself knows, see GuardNgin_Maillog.
	 * @return array Number, and where to find them. The largest number counts: the same enquiry can be in several places.
	 */
	private static function enquiries( $times, $forms ) {
		global $wpdb;
		$is = GuardNgin_Vault_Link::status();
		// Form Vault says something about unsent ones since version 2.1. Before that, they are counted below.
		if ( isset( $is['unsent']['open'], $is['unsent']['first'], $is['unsent']['last'] ) && ! empty( $is['healthy'] ) && ! empty( $is['saves_since'] ) && $is['saves_since'] <= $times[0][0] && ( ! $is['unsent']['open'] || $is['unsent']['last'] < $times[0][0] - MINUTE_IN_SECONDS || $is['unsent']['first'] > end( $times )[1] + MINUTE_IN_SECONDS ) ) {
			// It has all of them, and somebody said "done" for each one.
			return array( 0, '' );
		}
		$out  = array( $forms, 'Look for them where the form keeps them.' );
		$loud = $wpdb->suppress_errors( true );
		foreach ( array(
			'Open them in Form Vault.'                  => "SELECT COUNT(*) FROM {$wpdb->prefix}" . GuardNgin_Vault_Link::TABLE . " WHERE is_spam = 0 AND submitted_at BETWEEN %s AND %s",
			'Open them under Flamingo > Inbound Messages.' => "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'flamingo_inbound' AND post_status = 'publish' AND post_date_gmt BETWEEN %s AND %s",
		) as $where => $sql ) {
			$n = 0;
			foreach ( $times as $one ) {
				// The form saves the enquiry some seconds before or after its email.
				$n += (int) $wpdb->get_var( $wpdb->prepare( $sql, gmdate( 'Y-m-d H:i:s', $one[0] - MINUTE_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $one[1] + MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- two fixed texts.
			}
			if ( $n && $n >= $out[0] ) {
				$out = array( $n, $where );
			}
		}
		$wpdb->suppress_errors( $loud );
		return $out;
	}

	/**
	 * The plugin that has the login of the mailbox.
	 *
	 * @return string
	 */
	private static function sender() {
		foreach ( array( 'easy-wp-smtp/easy-wp-smtp.php' => 'Easy WP SMTP', 'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP', 'wp-mail-smtp-pro/wp_mail_smtp.php' => 'WP Mail SMTP', 'fluent-smtp/fluent-smtp.php' => 'FluentSMTP', 'post-smtp/postman-smtp.php' => 'Post SMTP' ) as $file => $name ) {
			if ( GuardNgin_Tools::active( $file ) ) {
				return $name;
			}
		}
		return 'the mail plugin';
	}
}
