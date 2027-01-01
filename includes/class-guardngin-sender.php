<?php
/**
 * The website sends its emails as its own domain. lane sender.
 *
 * An email has a second sender that nobody sees, the envelope sender. It comes back as "Return-Path", and SPF looks only at this one.
 * WordPress sets none, so the server writes its own: user@name-of-the-server. Then SPF says nothing about the domain of the website,
 * although the domain allows this server.
 *
 * WordPress 6.9 set it for every website, and 6.9.1 took that back: some servers refused every email then. So here it is set only where
 * GuardNgin knows that it fits and has tested it, see GuardNgin_Sender_Look. An email that fails with it switches it off.
 *
 * That email is not sent a second time here. PHP says only "no", and never whether the mail program took it, so it could arrive twice.
 * And the form has its answer already: the visitor reads that it did not work, and sends it again.
 *
 * It is not simply the address in "From": that one is often only typed in, and has no mailbox (wordpress@...). Some mail servers ask back
 * for it, and refuse the email when there is none. So it is an address of the same domain that takes emails, see receivers().
 *
 * Loaded in every request, so it is small.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Sender
 */
class GuardNgin_Sender {

	/**
	 * Option. on: since when, 0 = off. domains: domain => when its SPF record last allowed this server. host: see host(), of the server
	 * that this is about. box: where the address for the hidden sender stands, see box(). broke: how often an email failed with it. no: why it is not used here, no_at: since when.
	 */
	const OPTION = 'guardngin_sender';

	/**
	 * It is asleep since 1.5.10: no hook, no point, no fix. On the first website the emails passed SPF and DMARC with it, and landed in Spam
	 * all the same, and without it they did not. The option stays, and so does the Undo of 1.5.9.
	 */
	const ASLEEP = true;

	/** Only for the tests: it works all the same. @var bool */
	public static $awake = false;

	/** So long a domain counts when DNS gives no answer any more. */
	const FRESH = 30 * DAY_IN_SECONDS;

	/** Only letters that are the same for every shell and every mail server. An email from another address keeps the sender of the server. */
	const SAFE = '~^[a-z0-9_]+(?:[._-][a-z0-9_]+)*@((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?)$~iD';

	/**
	 * What was set on the email that goes out now. Empty = nothing.
	 *
	 * @var string
	 */
	private static $set = '';

	/**
	 * Does all of this do nothing?
	 *
	 * @return bool
	 */
	public static function asleep() {
		return self::ASLEEP && ! self::$awake;
	}

	/** Hooks. */
	public static function init() {
		if ( self::asleep() ) {
			return;
		}
		// After every mail plugin.
		add_action( 'phpmailer_init', GuardNgin_Quiet::hook( array( __CLASS__, 'sender' ) ), PHP_INT_MAX - 1 );
		add_action( 'wp_mail_succeeded', GuardNgin_Quiet::hook( array( __CLASS__, 'clear' ) ), PHP_INT_MAX, 0 );
		add_action( 'wp_mail_failed', GuardNgin_Quiet::hook( array( __CLASS__, 'failed' ) ), PHP_INT_MAX );
	}

	/**
	 * What is known.
	 *
	 * @return array See OPTION.
	 */
	public static function state() {
		$s = get_option( self::OPTION );
		return ( is_array( $s ) ? $s : array() ) + array( 'on' => 0, 'domains' => array(), 'host' => '', 'box' => array(), 'broke' => 0, 'no' => '', 'no_at' => 0 );
	}

	/**
	 * Short sum of the name of this server. A copy of the website on another server must not go on with what was right here.
	 *
	 * @return string Empty = PHP does not say it.
	 */
	public static function host() {
		$name = function_exists( 'gethostname' ) ? (string) gethostname() : '';
		return '' === $name ? '' : substr( md5( $name ), 0, 12 );
	}

	/**
	 * Does something on this server speak against it? Asked at each email: PHP for visitors and PHP for the timer can have other settings.
	 *
	 * @return string host = the hosting company sets the sender itself. functions = PHP is not allowed to do it. Empty = nothing.
	 */
	public static function hindered() {
		foreach ( array( 'mail', 'ini_get', 'ini_set', 'escapeshellarg', 'escapeshellcmd' ) as $name ) {
			if ( ! function_exists( $name ) ) {
				return 'functions'; // With a sender PHPMailer calls ini_set(), and without that function PHP stops there.
			}
		}
		$own = preg_match( '~\s-f~', (string) ini_get( 'sendmail_path' ) ) || '' !== trim( (string) ini_get( 'mail.force_extra_parameters' ) ) || '' !== trim( (string) ini_get( 'sendmail_from' ) );
		return $own ? 'host' : '';
	}

	/**
	 * May an email with this address as "From" have an envelope sender of its domain?
	 *
	 * @param mixed $address Address.
	 * @param array $s       State.
	 * @return bool
	 */
	public static function may( $address, $s ) {
		if ( ! is_string( $address ) || strlen( $address ) > 190 || ! preg_match( self::SAFE, $address, $m ) || ! is_email( $address ) ) {
			return false;
		}
		$domain = strtolower( $m[1] );
		return isset( $s['domains'][ $domain ] ) && $s['domains'][ $domain ] > time() - self::FRESH && '' !== $s['host'] && self::host() === $s['host'] && '' === self::hindered();
	}

	/**
	 * Who gets the emails at this place? Read again at each email, so GuardNgin keeps no address of a person.
	 *
	 * @param int $id Number of a form of Contact Form 7, or of a page with a form of Divi. 0 = the administration email of WordPress.
	 * @return string[] In small letters.
	 */
	public static function receivers( $id ) {
		if ( ! $id ) {
			return array( strtolower( trim( (string) get_option( 'admin_email' ) ) ) );
		}
		if ( 'publish' !== get_post_field( 'post_status', $id ) ) {
			return array();
		}
		if ( 'wpcf7_contact_form' !== get_post_field( 'post_type', $id ) ) {
			return GuardNgin_Vault::receivers( get_post_field( 'post_content', $id ) );
		}
		$mail = get_post_meta( $id, '_mail', true );
		return GuardNgin_Vault::to( str_replace( '[_site_admin_email]', (string) get_option( 'admin_email' ), isset( $mail['recipient'] ) && is_string( $mail['recipient'] ) ? $mail['recipient'] : '' ) );
	}

	/**
	 * The address for the hidden sender. The check has chosen it, see GuardNgin_Sender_Look::choose().
	 *
	 * @param array $s State. box: id = see receivers(), sum = which one of them.
	 * @return string Empty = none, or somebody has changed it since.
	 */
	public static function box( $s ) {
		foreach ( isset( $s['box']['id'], $s['box']['sum'] ) ? self::receivers( (int) $s['box']['id'] ) : array() as $one ) {
			if ( md5( $one ) === $s['box']['sum'] && preg_match( self::SAFE, $one ) ) {
				return $one;
			}
		}
		return '';
	}

	/**
	 * The hidden sender for an email from this address. It has exactly the same domain.
	 *
	 * @param mixed $from Address in "From".
	 * @param array $s    State.
	 * @return string Empty = the server sets it, as before.
	 */
	public static function hidden( $from, $s ) {
		$box = self::may( $from, $s ) ? self::box( $s ) : '';
		return '' !== $box && strtolower( strrchr( $from, '@' ) ) === strrchr( $box, '@' ) ? $box : '';
	}

	/**
	 * Right before an email goes out: set the envelope sender. Nothing else of the email is touched.
	 *
	 * @param object $mailer PHPMailer.
	 */
	public static function sender( $mailer ) {
		self::clear();
		if ( self::asleep() || ! is_object( $mailer ) || ! isset( $mailer->Mailer, $mailer->From, $mailer->Sender ) || 'mail' !== $mailer->Mailer || '' !== trim( (string) $mailer->Sender ) ) {
			return;
		}
		$s      = self::state();
		$hidden = $s['on'] ? self::hidden( $mailer->From, $s ) : '';
		if ( '' !== $hidden ) {
			self::$set      = $hidden;
			$mailer->Sender = $hidden;
		}
	}

	/**
	 * WordPress uses the same PHPMailer for all emails of a request and never empties its sender. So GuardNgin takes its own away after
	 * each email: the next one can come from another domain.
	 */
	public static function clear() {
		$mailer = isset( $GLOBALS['phpmailer'] ) ? $GLOBALS['phpmailer'] : null;
		if ( '' !== self::$set && is_object( $mailer ) && isset( $mailer->Sender ) && self::$set === $mailer->Sender ) {
			$mailer->Sender = '';
		}
		self::$set = '';
	}

	/**
	 * An email failed. Our sender was on it, and PHP could not hand it over: then it is off at once. The next round tests it again.
	 *
	 * @param WP_Error $error Error, with the data of the email.
	 */
	public static function failed( $error ) {
		$mine = self::$set;
		self::clear();
		if ( '' === $mine || ! is_wp_error( $error ) || ! self::handed( $error->get_error_message() ) ) {
			return;
		}
		$s = self::state();
		update_option( self::OPTION, array( 'on' => 0, 'broke' => $s['broke'] + 1 ) + $s, false );
		GuardNgin_Events::add( 'fix', 'sender-own', 'info', 'The server did not take an email of this website. GuardNgin has switched off the sender with the own domain, and tests it again with the next check' );
	}

	/**
	 * Is this the error that PHP could not hand over the email? Every other one, such as a wrong address, has nothing to do with the sender.
	 *
	 * @param string $text Error, in the language of the website.
	 * @return bool
	 */
	private static function handed( $text ) {
		$mailer = isset( $GLOBALS['phpmailer'] ) ? $GLOBALS['phpmailer'] : null;
		$words  = is_callable( array( $mailer, 'getTranslations' ) ) ? $mailer->getTranslations() : array();
		return false !== stripos( $text, 'instantiate' ) || ( ! empty( $words['instantiate'] ) && false !== strpos( $text, $words['instantiate'] ) );
	}
}
