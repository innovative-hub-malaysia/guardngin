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
		$again   = 0;
		foreach ( $list as $at => $l ) {
			$no = 'failed (login refused)' === $l['result'];
			if ( $no && $at < $sent ) {
				$over[] = $l['time'];
				$again  = 0;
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
			$out[] = $t::item( 'maillog-login', 'info', 'The mailbox refused the login for some time, emails that did not go out: ' . count( $over ), ( $first === $last ? 'On ' . $first : 'Between ' . $first . ' and ' . $last ) . '. Emails go out again since ' . wp_date( 'Y-m-d H:i', $again ) . '. Enquiries of that time did not arrive by email: look for them where the form keeps them.' );
		}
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
