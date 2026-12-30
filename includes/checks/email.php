<?php
/**
 * Module: SPF, DKIM and DMARC. Reads only: a wrong record can stop the email of the client
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Email
 */
class GuardNgin_Check_Email {

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t = 'GuardNgin_Tools';
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array( $t::item( 'email-dns', 'info', 'This server cannot read DNS records' ) );
		}
		$host   = preg_replace( '~^www\.~', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$domain = $host;
		$mx     = self::dns( $domain, DNS_MX, 'target' );
		// A site on a subdomain: the email normally belongs to the domain above it.
		while ( ! $mx && substr_count( $domain, '.' ) > 1 ) {
			$domain = substr( $domain, strpos( $domain, '.' ) + 1 );
			$mx     = self::dns( $domain, DNS_MX, 'target' );
		}
		if ( ! $mx ) {
			return array( $t::item( 'email-mx', 'info', 'No mail server found for ' . $host, 'The domain does not receive email, or DNS did not answer.' ) );
		}
		sort( $mx );
		$who = self::provider( $mx );
		$out = array( $t::item( 'email-mx', 'info', 'Email of ' . $domain . ': ' . $who['name'], $t::join( $mx, 3 ) . '. Same as last round?' ) );
		$spf = array_values( preg_grep( '~^v=spf1\b~i', self::dns( $domain, DNS_TXT, 'txt' ) ) );
		$bad = self::judge_spf( $spf, $who['spf'] );
		$out[] = $t::item( 'email-spf', $bad ? 'ask' : 'ok', $bad ? 'SPF: ' . $bad : 'SPF', $spf ? implode( ' | ', $spf ) : '' );
		$found = array();
		foreach ( array_merge( $who['dkim'], array( 'default' ) ) as $name ) {
			$hostname = $name . '._domainkey.' . $domain;
			if ( preg_grep( '~\bp=\w~i', self::dns( $hostname, DNS_TXT, 'txt' ) ) || self::dns( $hostname, DNS_CNAME, 'target' ) ) {
				$found[] = $name;
			}
		}
		$need  = $who['dkim'] && ! array_intersect( $who['dkim'], $found );
		$out[] = $t::item( 'email-dkim', $need || ! $found ? 'ask' : 'ok', $need ? 'DKIM: no key for ' . $who['name'] : ( $found ? 'DKIM' : 'DKIM: no key found' ), ( $found ? 'Found: ' . implode( ', ', $found ) . '. ' : '' ) . ( $need ? 'The admin of the client makes this key in ' . $who['name'] . '. It can have another name than the usual one, so read the headers of a real email first.' : '' ) );
		$dmarc = array_values( preg_grep( '~^v=DMARC1~i', self::dns( '_dmarc.' . $domain, DNS_TXT, 'txt' ) ) );
		$out[] = $t::item( 'email-dmarc', 1 === count( $dmarc ) ? 'ok' : 'ask', count( $dmarc ) > 1 ? 'DMARC: more than one record' : ( $dmarc ? 'DMARC' : 'DMARC: no record' ), $dmarc ? implode( ' | ', $dmarc ) : 'Start with v=DMARC1; p=none, and watch for 4 weeks.' );
		return $out;
	}

	/**
	 * Read one kind of record.
	 *
	 * @param string $name  Host.
	 * @param int    $type  DNS_ constant.
	 * @param string $field Field of the answer.
	 * @return array
	 */
	private static function dns( $name, $type, $field ) {
		$r = @dns_get_record( $name, $type ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $r ? array_map( 'strval', array_column( $r, $field ) ) : array();
	}

	/**
	 * Who handles the mailboxes?
	 *
	 * @param array $mx Mail servers.
	 * @return array name, spf, dkim.
	 */
	public static function provider( $mx ) {
		$all = strtolower( implode( ' ', $mx ) );
		if ( false !== strpos( $all, 'google' ) ) {
			return array( 'name' => 'Google Workspace', 'spf' => '_spf.google.com', 'dkim' => array( 'google' ) );
		}
		if ( false !== strpos( $all, 'outlook.com' ) ) {
			return array( 'name' => 'Microsoft 365', 'spf' => 'spf.protection.outlook.com', 'dkim' => array( 'selector1', 'selector2' ) );
		}
		if ( false !== strpos( $all, 'zoho' ) ) {
			return array( 'name' => 'Zoho', 'spf' => 'zoho', 'dkim' => array() );
		}
		return array( 'name' => 'the mail server of the hosting, or another company', 'spf' => '', 'dkim' => array() );
	}

	/**
	 * What is wrong with SPF?
	 *
	 * @param array  $spf  SPF records.
	 * @param string $need Part that must be in it.
	 * @return string Empty = fine.
	 */
	public static function judge_spf( $spf, $need ) {
		if ( ! $spf ) {
			return 'no record';
		}
		if ( count( $spf ) > 1 ) {
			return count( $spf ) . ' records, only one is allowed. Email can fail for everybody';
		}
		$s = strtolower( $spf[0] );
		if ( $need && false === strpos( $s, $need ) ) {
			return 'the mailbox service is missing (' . $need . ')';
		}
		if ( preg_match( '~[+?]all\b| all\b~', $s ) ) {
			return 'everybody may send with this domain. End with ~all';
		}
		if ( ! preg_match( '~[\~-]all\b|redirect=~', $s ) ) {
			return 'the end (~all) is missing';
		}
		if ( preg_match_all( '~\b(include:|a[: /]|mx[: /]|exists:|redirect=|ptr\b)~', $s . ' ' ) > 10 ) {
			return 'more than 10 lookups';
		}
		return '';
	}
}
