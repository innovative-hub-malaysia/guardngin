<?php
/**
 * GuardNgin and Form Vault, the part for every request: which enquiries were saved while their email failed.
 *
 * Only numbers and times are kept. Nothing of an enquiry leaves Form Vault.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Vault
 */
class GuardNgin_Vault {

	/**
	 * Option, loaded with every request. seen: Form Vault was here, so when it is gone a person did that. trial: since
	 * when a new one waits for the look at the pages. import: the old enquiries are being moved. old: the plugins that were
	 * switched off after it, for Undo. later: numbers of enquiries that Form Vault could not mark yet, because its version is too old.
	 * space: when a person, or the mail server, said that the full mailbox has space again. asked: see GuardNgin_Mail_Ask::NOTHING.
	 */
	const OPTION = 'guardngin_vault';

	/**
	 * Option: enquiries that were saved, but not sent by email: "number|first|last|maybe". A text, so it is easy to compare.
	 * maybe: Contact Form 7 was stopped while it sent the email. They are not in the number.
	 */
	const UNSENT = 'guardngin_unsent';

	/** Option: enquiries of which one email failed and another one went out: n, first, last, ids (the newest ones). */
	const PARTLY = 'guardngin_unsent_partly';

	/** Option: result of the look back, see GuardNgin_Vault_Past::finish(). */
	const PAST = 'guardngin_unsent_past';

	/** Timed job that goes on with the import. */
	const TIMER = 'guardngin_vault';

	/**
	 * To whom the emails of this request went: could not be sent, sent. Never saved.
	 *
	 * @var array
	 */
	private static $mails = array( array(), array() );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'sent' ) );
		GuardNgin_Vault_Link::listen( GuardNgin_Quiet::hook( array( __CLASS__, 'captured' ) ), GuardNgin_Quiet::hook( array( __CLASS__, 'again' ) ) );
		add_action( self::TIMER, array( __CLASS__, 'go_on' ) );
		add_action( 'deactivated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'plugin_off' ) ) );
		if ( self::state( 'trial' ) && self::installer() ) {
			GuardNgin_Quiet::run( array( 'GuardNgin_Vault_Install', 'broken_off' ) );
		}
	}

	/**
	 * Its installation has a file of its own. A request of a visitor needs it only while a trial waits.
	 *
	 * @return bool Is it there? In the middle of an update it can be missing.
	 */
	private static function installer() {
		$file = GUARDNGIN_DIR . 'includes/class-guardngin-vault-install.php';
		return is_file( $file ) && require_once $file;
	}

	/**
	 * A plugin was switched off.
	 *
	 * @param string $file Folder/file.php.
	 */
	public static function plugin_off( $file ) {
		if ( self::installer() ) {
			GuardNgin_Vault_Install::by_a_person( $file );
		}
	}

	/**
	 * An email of this request could not be sent.
	 *
	 * @param WP_Error $error The error, with the mail data in it.
	 */
	public static function failed( $error ) {
		self::note( 0, is_wp_error( $error ) ? $error->get_error_data() : null );
	}

	/**
	 * An email of this request was sent.
	 *
	 * @param array $mail Mail data.
	 */
	public static function sent( $mail ) {
		self::note( 1, $mail );
	}

	/**
	 * Remember it until the enquiry is saved. A request that sends a newsletter does not fill the memory.
	 *
	 * @param int   $which 0 = could not be sent, 1 = sent.
	 * @param mixed $mail  Mail data.
	 */
	private static function note( $which, $mail ) {
		if ( count( self::$mails[ $which ] ) < 100 ) {
			self::$mails[ $which ][] = is_array( $mail ) && isset( $mail['to'] ) ? $mail['to'] : '';
		}
	}

	/**
	 * To whom did these emails go?
	 *
	 * @param array $mails See $mails.
	 * @param array $own   Addresses that the visitor filled in.
	 * @return array others: addresses that are not the one of the visitor. blank: is there an email without a known address?
	 */
	private static function whom( $mails, $own ) {
		$out = array( 'others' => array(), 'blank' => false );
		foreach ( $mails as $to ) {
			$to            = self::addresses( $to );
			$out['others'] = array_merge( $out['others'], array_diff( $to, $own ) );
			$out['blank']  = $out['blank'] || ! $to;
		}
		return $out;
	}

	/**
	 * The addresses in the settings of a form.
	 *
	 * @param string $text What is in the field.
	 * @return string[] In small letters. Empty = not known: a field of the visitor decides, or something else that is no address.
	 */
	public static function to( $text ) {
		$all = self::addresses( $text );
		foreach ( $all as $one ) {
			if ( ! preg_match( '~^[a-z0-9._+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+$~D', $one ) ) {
				return array();
			}
		}
		return false === strpos( $text, '[' ) ? array_values( array_unique( $all ) ) : array();
	}

	/**
	 * To whom do the Divi forms on this page send?
	 *
	 * @param string $content Content of the page.
	 * @return string[] See to(). Empty also when there is no form in it, or one of them does not say it.
	 */
	public static function receivers( $content ) {
		$out = array();
		if ( has_filter( 'et_contact_page_email_to' ) ) {
			return $out; // Other code decides.
		}
		preg_match_all( '~\[et_pb_contact_form\s([^\]]*)\]|<!--\s+wp:divi/contact-form\s(.*?)-->~s', (string) $content, $forms, PREG_SET_ORDER );
		foreach ( $forms as $f ) {
			if ( isset( $f[2] ) ) {
				$to = self::to( str_replace( '[', ' ', $f[2] ) );
			} else {
				$set = preg_match( '~(?:^|\s)email="([^"]*)"~', $f[1], $m ) ? trim( $m[1] ) : '';
				$to  = self::to( '' === $set ? (string) get_site_option( 'admin_email' ) : $set ); // As Divi does it.
			}
			if ( ! $to ) {
				return array();
			}
			$out = array_merge( $out, $to );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The email addresses in this.
	 *
	 * @param mixed $in    Text, list, or the objects of Post SMTP.
	 * @param bool  $whole Only texts that are nothing else than an address: one in the message of a visitor is not his own.
	 * @return array In small letters.
	 */
	private static function addresses( $in, $whole = false ) {
		if ( is_object( $in ) && is_callable( array( $in, 'getEmail' ) ) ) {
			$in = $in->getEmail();
		}
		if ( is_array( $in ) ) {
			$out = array();
			foreach ( $in as $one ) {
				$out = array_merge( $out, self::addresses( $one, $whole ) );
			}
			return $out;
		}
		$one = '[^\s<>,;"\'()@]+@[^\s<>,;"\'()@]+';
		return is_string( $in ) && preg_match_all( $whole ? "~^\s*$one\s*$~D" : "~$one~", strtolower( $in ), $m ) ? array_map( 'trim', $m[0] ) : array();
	}

	/** Form Vault has more old enquiries than before, and forgot what was compared: the next check looks back again. */
	public static function again() {
		$past = get_option( self::PAST );
		if ( is_array( $past ) ) {
			update_option( self::PAST, array( 'marked' => array() ) + $past, false );
		}
	}

	/**
	 * What is remembered.
	 *
	 * @param string|null $key One value.
	 * @return mixed
	 */
	public static function state( $key = null ) {
		$all = get_option( self::OPTION, array() );
		$all = ( is_array( $all ) ? $all : array() ) + array( 'seen' => 0, 'mine' => 0, 'trial' => 0, 'import' => 0, 'old' => array(), 'later' => array(), 'again' => 0, /* lane 155 */ 'space' => 0, /* lane mailbox-again */ 'asked' => array() );
		return null === $key ? $all : $all[ $key ];
	}

	/**
	 * Remember something.
	 *
	 * @param array $new New values.
	 */
	public static function keep( $new ) {
		$old = self::state();
		$all = array_merge( $old, $new );
		if ( $all !== $old ) {
			update_option( self::OPTION, $all, true );
		}
	}

	/**
	 * Form Vault saved an enquiry. Did its email go out?
	 *
	 * Contact Form 7 says it itself. Divi says nothing, but it sends its emails in the same request just before: one to the
	 * client, and maybe a copy to the visitor, which does not count. "failed" is said only when nobody else got one, and
	 * "sent" only when the email went to an address of the form.
	 *
	 * @param int   $id  Number of the enquiry.
	 * @param array $row The enquiry. Read are the mark about the email, the page with the form, and the address of the visitor
	 *                   to know his copy.
	 */
	public static function captured( $id, $row = array() ) {
		$mails       = self::$mails;
		self::$mails = array( array(), array() );
		if ( ! empty( $row['is_spam'] ) ) {
			return;
		}
		$mark = isset( $row['fields']['_mail'] ) ? $row['fields']['_mail'] : '';
		if ( '' === $mark ) {
			$own  = self::addresses( isset( $row['fields'] ) ? $row['fields'] : array(), true );
			$bad  = self::whom( $mails[0], $own );
			$good = self::whom( $mails[1], $own );
			if ( $bad['others'] ) {
				$mark = $good['others'] || $good['blank'] ? 'partly' : 'failed';
			} elseif ( $bad['blank'] ) {
				$mark = $mails[1] ? 'partly' : 'failed';
			} elseif ( $good['others'] && array_intersect( $good['others'], self::form_of( $row ) ) ) {
				$mark = 'sent';
			}
			if ( 'sent' === $mark ) {
				GuardNgin_Vault_Link::sent( array(), (int) $id );
			} elseif ( 'failed' === $mark && ! GuardNgin_Vault_Link::unsent( array(), (int) $id ) ) {
				self::keep( array( 'later' => array_slice( array_merge( self::state( 'later' ), array( (int) $id ) ), -200 ) ) );
			}
		}
		if ( 'failed' === $mark || 'unknown' === $mark ) {
			$u   = self::unsent();
			$new = 'failed' === $mark ? array( $u['n'] + 1, $u['maybe'] ) : array( $u['n'], $u['maybe'] + 1 );
			update_option( self::UNSENT, "$new[0]|" . ( $u['first'] ? $u['first'] : time() ) . '|' . time() . "|$new[1]", false );
		} elseif ( 'partly' === $mark ) {
			// Form Vault has no mark for this.
			$u = self::partly();
			update_option( self::PARTLY, array( 'n' => $u['n'] + 1, 'first' => $u['first'] ? $u['first'] : time(), 'last' => time(), 'ids' => array_slice( array_merge( $u['ids'], array( (int) $id ) ), -200 ) ), false );
		}
	}

	/**
	 * To whom does the form of this enquiry send?
	 *
	 * @param array $row The enquiry.
	 * @return string[] See receivers().
	 */
	private static function form_of( $row ) {
		return isset( $row['source'] ) && 'divi' === $row['source'] && ! empty( $row['page_id'] ) ? self::receivers( get_post_field( 'post_content', (int) $row['page_id'] ) ) : array();
	}

	/**
	 * Enquiries that were saved, but not sent by email, since a person last said that the client knows.
	 *
	 * @param string|null $text Saved text, null = as it is now.
	 * @return array n, first, last, maybe.
	 */
	public static function unsent( $text = null ) {
		$p = array_map( 'intval', explode( '|', (string) ( null === $text ? get_option( self::UNSENT, '' ) : $text ) ) ) + array( 0, 0, 0, 0 );
		return array( 'n' => $p[0], 'first' => $p[1], 'last' => $p[2], 'maybe' => $p[3] );
	}

	/**
	 * Enquiries of which one email failed and another one went out, since a person last looked at them.
	 *
	 * @return array n, first, last, ids.
	 */
	public static function partly() {
		$p = get_option( self::PARTLY );
		return ( is_array( $p ) ? $p : array() ) + array( 'n' => 0, 'first' => 0, 'last' => 0, 'ids' => array() );
	}

	/** The timer goes on with the import. */
	public static function go_on() {
		if ( GuardNgin_Quiet::over() || ! self::state( 'import' ) ) {
			return;
		}
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::TIMER );
			return;
		}
		try {
			GuardNgin_Job::clock();
			GuardNgin_Events::own(
				static function () {
					GuardNgin_Vault_Work::move( true );
				},
				'import'
			);
		} finally {
			GuardNgin_Job::clock( null );
			GuardNgin_Lock::give( $lock );
		}
	}
}
