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
		$t = 'GuardNgin_Tools';
		$n = array( 'sent' => 0, 'failed' => 0, 'held' => 0 );
		$e = '';
		// Refused logins since the last email that went out.
		$refused = 0;
		$since   = 0;
		foreach ( GuardNgin_Maillog::all() as $l ) {
			$kind = strtok( $l['result'], ' ' );
			if ( $l['time'] > time() - 30 * DAY_IN_SECONDS && isset( $n[ $kind ] ) ) {
				++$n[ $kind ];
				if ( 'failed (login refused)' === $l['result'] ) {
					$since = $refused ? $since : $l['time'];
					++$refused;
				} elseif ( 'held' !== $kind ) {
					$refused = 0;
				}
				$e = 'failed' === $kind ? wp_date( 'Y-m-d H:i', $l['time'] ) . ', to ' . $l['to'] . ': ' . $l['result'] : $e;
			}
		}
		if ( $refused ) {
			// Nothing was sent since: this is no single email, but all of them.
			return array( $t::item( 'maillog-login', 'ask', 'This website sends no email at all, also no enquiries: the mailbox refuses the login', 'Since ' . wp_date( 'Y-m-d H:i', $since ) . ', emails that did not go out: ' . $refused . '. Usually the password of the mailbox was changed. Set the new one in ' . self::sender() . ', and send its test email. Nobody has the password: ask the hosting company, or whoever manages the mailboxes. Enquiries of this time did not arrive by email: look for them where the form keeps them.' ) );
		}
		if ( $n['failed'] ) {
			return array( $t::item( 'maillog', 'ask', 'Emails that could not be sent: ' . $n['failed'], 'Last one ' . $e . '. Sent: ' . $n['sent'] . '.' ) );
		}
		if ( ! array_sum( $n ) ) {
			return array( $t::item( 'maillog', 'info', 'No emails in the log yet', 'The log starts when GuardNgin is switched on.' ) );
		}
		return array( $t::item( 'maillog', 'ok', 'Emails sent in 30 days: ' . $n['sent'], ( $n['held'] ? 'Form tests held back: ' . $n['held'] . '. ' : '' ) . '"Sent" means that the server took it. It can still land in Spam.' ) );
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
