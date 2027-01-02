<?php
/**
 * Module: SPF, DKIM and DMARC. Reads only: a wrong record can stop the email of the client
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Check_Email
 */
class GuardNgin_Check_Email {

	/** Option: the mail servers of the last round, for each domain. */
	const SEEN = 'guardngin_mail_servers';

	/** More names that a DKIM key often has: Zoho, Mailchimp, SendGrid, hosting companies. Asked only when no usual one is there. */
	const DKIM = array( 'zmail', 'zoho', 'k1', 's1', 'dkim', 'mail' );

	/**
	 * The check. One DNS question can take long and cannot be stopped, so every answer is kept, and a new
	 * question is asked only in the first seconds of a request.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function run( $job ) {
		$t = 'GuardNgin_Tools';
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array( $t::item( 'email-dns', 'info', 'This server cannot read DNS records', 'Ask the hosting company to allow the PHP function dns_get_record.' ) + array( 'unknown' => 'try' ) );
		}
		$host = preg_replace( '~^www\.~', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( ! preg_match( '~\.[a-z][a-z0-9-]+$~i', $host ) ) {
			return array( $t::item( 'email-mx', 'info', 'The address ' . $host . ' has no email domain', 'It is an IP address or a name without a dot, so there are no email records to check.' ) );
		}
		$job->data += array( 'dns' => array() );
		$domain     = $host;
		$mx         = self::dns( $job, $domain, 'MX', 'target' );
		// A site on a subdomain: the email normally belongs to the domain above it.
		while ( array() === $mx && substr_count( $domain, '.' ) > 1 ) {
			$domain = substr( $domain, strpos( $domain, '.' ) + 1 );
			$mx     = self::dns( $job, $domain, 'MX', 'target' );
		}
		if ( null === $mx ) {
			return null;
		}
		$dark = static function ( $id, $what ) use ( $t ) {
			return $t::item( $id, 'info', $what . ' could not be read', 'DNS did not answer.' ) + array( 'unknown' => 'try' );
		};
		if ( false === $mx ) {
			return array( $dark( 'email-mx', 'The mail server of ' . $domain ), $dark( 'email-spf', 'SPF' ), $dark( 'email-dkim', 'DKIM' ), $dark( 'email-dmarc', 'DMARC' ) );
		}
		if ( ! $mx ) {
			return array( $t::item( 'email-mx', 'info', 'No mail server found for ' . $host, 'The domain does not receive email.' ) );
		}
		$mx = array_values( array_unique( array_map( static function ( $name ) {
			return rtrim( strtolower( $name ), '.' );
		}, $mx ) ) );
		sort( $mx );
		$who   = self::provider( $mx );
		$txt   = self::dns( $job, $domain, 'TXT', 'txt' );
		$dmarc = self::dns( $job, '_dmarc.' . $domain, 'TXT', 'txt' );
		$found = array();
		$first = array_merge( $who['dkim'], array( 'default' ) );
		$late  = false; // A name without an answer: the key can be there.
		foreach ( array_merge( $first, self::DKIM ) as $name ) {
			if ( $found && ! in_array( $name, $first, true ) ) {
				break;
			}
			$key   = self::dns( $job, $name . '._domainkey.' . $domain, 'TXT', 'txt' );
			$alias = $key ? array() : self::dns( $job, $name . '._domainkey.' . $domain, 'CNAME', 'target' );
			if ( null === $key || null === $alias ) {
				return null;
			}
			$late = $late || false === $key || false === $alias;
			// The name can lead to another one, and a domain can do that with every name. Only a key there counts.
			foreach ( (array) $alias as $target ) {
				$more = $target ? self::dns( $job, rtrim( $target, '.' ), 'TXT', 'txt' ) : array();
				if ( null === $more ) {
					return null;
				}
				$late = $late || false === $more;
				$key  = array_merge( (array) $key, (array) $more );
			}
			if ( preg_grep( '~\bp=\w~i', (array) $key ) ) {
				$found[] = $name;
			}
		}
		if ( null === $txt || null === $dmarc ) {
			return null;
		}
		$is    = self::compare( $domain, $mx );
		$ask   = 'Ask the company that manages the domain ' . $domain . ' ';
		$out   = array( $t::item( 'email-mx', 'info', 'Email of ' . $domain . ': ' . $who['name'], $t::join( $mx, 3 ) . '.' . ( $is['since'] ? ' No change since ' . wp_date( 'Y-m-d', $is['since'] ) . '.' : '' ) ) );
		if ( $is['before'] ) {
			$out[] = $t::item( 'email-mx-changed', 'ask', 'The mail server of the domain has changed', $domain . ': before ' . $t::join( $is['before']['mx'], 3 ) . ' (seen until ' . wp_date( 'Y-m-d', $is['before']['last'] ) . '), now ' . $t::join( $mx, 3 ) . ' (since ' . wp_date( 'Y-m-d', $is['since'] ) . '). Did somebody of you change the email provider? Then all is well. If nobody did: ' . lcfirst( $ask ) . 'at once, because another person could read your email.' );
		}
		$spf   = array_values( preg_grep( '~^v=spf1\b~i', (array) $txt ) );
		$bad   = self::judge_spf( $spf, $who['spf'] );
		$out[] = false === $txt ? $dark( 'email-spf', 'SPF' ) : $t::item( 'email-spf', $bad ? 'ask' : 'ok', $bad ? 'SPF: ' . $bad : 'SPF', implode( ' | ', $spf ) . ( $bad ? ( $spf ? '. ' : '' ) . $ask . 'to correct this. There must be exactly one TXT record that starts with v=spf1. It names every service that sends email for the domain, and ends with ~all.' : '' ) )
			// Somebody saw that the emails of this website arrive: then no enquiry is lost by it.
			+ ( $bad && 'ok' === GuardNgin_Way::report()['result'] ? array( 'who' => 'team' ) : array() );
		$need  = $who['dkim'] && ! array_intersect( $who['dkim'], $found );
		$out[] = $late && ( $need || ! $found ) ? $dark( 'email-dkim', 'DKIM' ) : $t::item( 'email-dkim', ! $found ? 'info' : ( $need ? 'ask' : 'ok' ), $need ? 'DKIM: no key for ' . $who['name'] : ( $found ? 'DKIM' : 'DKIM: no key found' ), ( $found ? 'Found: ' . implode( ', ', $found ) . '. ' : '' ) . ( $need || ! $found ? 'It can have another name than the usual one, so look at the headers of a real email first. No DKIM there: the administrator of the mailboxes makes the key' . ( $need ? ' in ' . $who['name'] : '' ) . '. Then ' . lcfirst( $ask ) . 'to add it.' : '' ) ) + ( $found ? array() : array( 'where' => 'dns' ) ); // Nobody can ask for all names, so none found is no warning.
		$no    = false === $dmarc;
		$dmarc = array_values( preg_grep( '~^v=DMARC1~i', (array) $dmarc ) );
		$out[] = $no ? $dark( 'email-dmarc', 'DMARC' ) : $t::item( 'email-dmarc', 1 === count( $dmarc ) ? 'ok' : 'ask', count( $dmarc ) > 1 ? 'DMARC: more than one record' : ( $dmarc ? 'DMARC' : 'DMARC: no record' ), $dmarc ? implode( ' | ', $dmarc ) . ( count( $dmarc ) > 1 ? '. ' . $ask . 'to keep only one of them.' : '' ) : $ask . 'to add a TXT record with the name _dmarc and the text v=DMARC1; p=none. Look at it again after 4 weeks.' );
		return $out;
	}

	/**
	 * Compare the mail servers with those of the last round, and remember them. Only a real answer comes here.
	 *
	 * @param string $domain Domain.
	 * @param array  $mx     Mail servers, sorted.
	 * @return array since = time of the first look with this answer, 0 = this is the first look. before = mx and last of the
	 *               other answer, for a month after the change, else null.
	 */
	private static function compare( $domain, $mx ) {
		$all = get_option( self::SEEN );
		$all = is_array( $all ) ? $all : array();
		$now = time();
		$was = isset( $all[ $domain ] ) ? $all[ $domain ] : null;
		$is  = $was;
		if ( ! $was ) {
			$is = array( 'mx' => $mx, 'since' => $now, 'last' => $now, 'before' => null );
		} elseif ( $was['mx'] === $mx ) {
			$is['last'] = $now;
		} elseif ( $was['before'] && $was['before']['mx'] === $mx ) {
			$is = array( 'last' => $now, 'before' => null ) + $was['before']; // Back again.
		} else {
			$is = array( 'mx' => $mx, 'since' => $now, 'last' => $now, 'before' => array_diff_key( $was, array( 'before' => 1 ) ) );
		}
		if ( ! GuardNgin_Site::readonly() ) {
			unset( $all[ $domain ] );
			update_option( self::SEEN, array_slice( array( $domain => $is ) + $all, 0, 3, true ), false );
		}
		return array( 'since' => $was ? $is['since'] : 0, 'before' => $is['since'] > $now - 30 * DAY_IN_SECONDS ? $is['before'] : null );
	}

	/**
	 * Read one kind of record, once per job.
	 *
	 * @param GuardNgin_Job $job   Place.
	 * @param string        $name  Host.
	 * @param string        $type  MX, TXT or CNAME.
	 * @param string        $field Field of the answer.
	 * @return array|false|null False = DNS gave no answer. Null = no time left, ask in the next request.
	 */
	private static function dns( $job, $name, $type, $field ) {
		$key = $type . ' ' . $name;
		if ( ! isset( $job->data['dns'][ $key ] ) ) {
			if ( $job->data['dns'] && ! GuardNgin_Job::more( 3 ) ) {
				return null;
			}
			$job->data['dns'][ $key ] = GuardNgin_Sight::dns( $name, $type, $field );
		}
		return $job->data['dns'][ $key ];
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
