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
		foreach ( GuardNgin_Maillog::all() as $l ) {
			$kind = strtok( $l['result'], ' ' );
			if ( $l['time'] > time() - 30 * DAY_IN_SECONDS && isset( $n[ $kind ] ) ) {
				++$n[ $kind ];
				$e = 'failed' === $kind ? wp_date( 'Y-m-d H:i', $l['time'] ) . ', to ' . $l['to'] . ': ' . $l['result'] : $e;
			}
		}
		if ( $n['failed'] ) {
			return array( $t::item( 'maillog', 'ask', 'Emails that could not be sent: ' . $n['failed'], 'Last one ' . $e . '. Sent: ' . $n['sent'] . '.' ) );
		}
		if ( ! array_sum( $n ) ) {
			return array( $t::item( 'maillog', 'info', 'No emails in the log yet', 'The log starts when GuardNgin is switched on.' ) );
		}
		return array( $t::item( 'maillog', 'ok', 'Emails sent in 30 days: ' . $n['sent'], ( $n['held'] ? 'Form tests held back: ' . $n['held'] . '. ' : '' ) . '"Sent" means that the server took it. It can still land in Spam.' ) );
	}
}
