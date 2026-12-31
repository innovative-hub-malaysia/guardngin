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
		foreach ( GuardNgin_Maillog::all() as $l ) {
			$l['kind'] = strtok( $l['result'], ' ' );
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
			$e = 'failed' === $l['kind'] ? wp_date( 'Y-m-d H:i', $l['time'] ) . ', to ' . $l['to'] . ': ' . $l['result'] : $e;
		}
		if ( $refused ) {
			// Nothing was sent since: this is no single email, but all of them.
			return array( $t::item( 'maillog-login', 'ask', 'This website sends no email at all, also no enquiries: the mailbox refuses the login', 'Since ' . wp_date( 'Y-m-d H:i', $since ) . ', emails that did not go out: ' . $refused . '. Usually the password of the mailbox was changed. Set the new one in ' . self::sender() . ', and send its test email. Nobody has the password: ask the hosting company, or whoever manages the mailboxes. Enquiries of this time did not arrive by email: look for them where the form keeps them.' ) );
		}
		if ( ! array_sum( $n ) ) {
			return array( $t::item( 'maillog', 'info', 'No emails in the log yet', 'The log starts when GuardNgin is switched on.' ) );
		}
		if ( $n['failed'] ) {
			$out = array( $t::item( 'maillog', 'ask', 'Emails that could not be sent: ' . $n['failed'], 'Last one ' . $e . '. Sent: ' . $n['sent'] . '.' ) );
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
				$out[] = $t::item( 'maillog-enquiries', 'ask', 'Enquiries that did not arrive by email: ' . $lost, $when . ' the mailbox refused the login of this website.' . $works . ' Nobody got these enquiries by email. ' . $where . ' Then answer them.' );
			} else {
				$out[] = $t::item( 'maillog-login', 'info', 'The mailbox refused the login for some time, emails that did not go out: ' . count( $over ), $when . '.' . $works . ' Enquiries of that time did not arrive by email: look for them where the form keeps them.' );
				self::tell( end( $times )[0], $when . '.' . $works . ' Emails that did not go out: ' . count( $over ) . '.' );
			}
		}
		return $out;
	}

	/**
	 * It began and ended between two rounds, so no round had a problem to report. One event for the history.
	 *
	 * @param int    $since When it began, the last time.
	 * @param string $what  Text.
	 */
	private static function tell( $since, $what ) {
		if ( ! in_array( 'maillog-login', array_column( GuardNgin_Events::all( $since, 0 ), 'id' ), true ) ) {
			GuardNgin_Events::add( 'solved', 'maillog-login', 'info', 'The mailbox refused the login for some time. Emails go out again', array( 'what' => $what ) );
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
		if ( function_exists( 'form_vault_status' ) ) {
			$is = form_vault_status();
			// Form Vault says something about unsent ones since version 2.1. Before that, they are counted below.
			if ( isset( $is['unsent']['open'], $is['unsent']['first'], $is['unsent']['last'] ) && ! empty( $is['healthy'] ) && ! empty( $is['saves_since'] ) && $is['saves_since'] <= $times[0][0] && ( ! $is['unsent']['open'] || $is['unsent']['last'] < $times[0][0] - MINUTE_IN_SECONDS || $is['unsent']['first'] > end( $times )[1] + MINUTE_IN_SECONDS ) ) {
				// It has all of them, and somebody said "done" for each one.
				return array( 0, '' );
			}
		}
		$out  = array( $forms, 'Look for them where the form keeps them.' );
		$loud = $wpdb->suppress_errors( true );
		foreach ( array(
			'Open them in Form Vault.'                  => "SELECT COUNT(*) FROM {$wpdb->prefix}dfv_submissions WHERE is_spam = 0 AND submitted_at BETWEEN %s AND %s",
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
