<?php
/**
 * Module: contact forms and the WhatsApp button
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Forms
 */
class GuardNgin_Check_Forms {

	const LAST = 'guardngin_form_tests';

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t   = 'GuardNgin_Tools';
		$out = class_exists( 'WPCF7_ContactForm' ) ? self::cf7() : array();
		foreach ( self::others() as $name => $n ) {
			$out[] = $t::item( 'forms-other-' . sanitize_key( $name ), 'info', $name . ': ' . $n, 'This kind of form is not tested by itself yet. Submit it once with the name IHTEST.' );
		}
		if ( ! $out ) {
			$out[] = $t::item( 'forms-none', 'info', 'No contact form found' );
		}
		$out[] = self::whatsapp();
		return $out;
	}

	/**
	 * Contact Form 7.
	 *
	 * @return array
	 */
	private static function cf7() {
		$t     = 'GuardNgin_Tools';
		$out   = array();
		$pages = self::cf7_pages();
		$free  = array();
		foreach ( WPCF7_ContactForm::find( array( 'posts_per_page' => 50 ) ) as $form ) {
			$id = $form->id();
			if ( ! isset( $pages[ $id ] ) ) {
				$free[] = $form->title();
				continue;
			}
			$name = 'Form "' . $form->title() . '"';
			if ( class_exists( 'WPCF7_ConfigValidator' ) ) {
				$v = new WPCF7_ConfigValidator( $form );
				$v->validate();
				$say = array();
				foreach ( $v->count_errors() ? (array) $v->collect_error_messages() : array() as $part => $errors ) {
					foreach ( (array) $errors as $e ) {
						$say[] = $part . ': ' . wp_strip_all_tags( is_array( $e ) && isset( $e['message'] ) ? $e['message'] : '' );
					}
				}
				$out[] = $t::item( 'forms-config-' . $id, $say ? 'ask' : 'ok', $name . ( $say ? ': settings with a mistake' : ': settings' ), $t::join( $say, 5 ) );
			}
			$page = get_permalink( $pages[ $id ] );
			$r    = $t::get( $page );
			$bad  = 200 === $r['code'] ? self::page_problem( $r['body'] ) : 'the page answers ' . ( $r['code'] ? $r['code'] : $r['error'] );
			$out[] = $t::item( 'forms-page-' . $id, $bad ? 'ask' : 'ok', $name . ( $bad ? ': ' . $bad : ' is on the page, with its script' ), $page );
			$out[] = self::submit( $form, $pages[ $id ], $name );
		}
		if ( $free ) {
			$out[] = $t::item( 'forms-unused', 'info', 'Forms that are on no page: ' . count( $free ), $t::join( $free ) );
		}
		return $out;
	}

	/**
	 * Which published page shows which form?
	 *
	 * @return array Form id => page id.
	 */
	private static function cf7_pages() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( "SELECT ID, post_type, post_content FROM $wpdb->posts WHERE post_status = 'publish' AND post_type <> 'revision' AND ( post_content LIKE '%[contact-form-7 %' OR post_content LIKE '%wp:contact-form-7/%' ) ORDER BY post_type = 'page' DESC LIMIT 200" ) as $p ) {
			if ( ! is_post_type_viewable( $p->post_type ) ) {
				continue;
			}
			preg_match_all( '~\[contact-form-7[^\]]*?\bid=["\']?([0-9a-f]+)|wp:contact-form-7/[^{]*\{[^}]*"(?:id|hash)":"?([0-9a-f]+)~i', $p->post_content, $m );
			foreach ( array_filter( array_merge( $m[1], $m[2] ) ) as $id ) {
				$form = function_exists( 'wpcf7_get_contact_form_by_hash' ) ? wpcf7_get_contact_form_by_hash( $id ) : null;
				$form = $form ? $form : ( ctype_digit( $id ) ? wpcf7_contact_form( (int) $id ) : null );
				if ( $form && ! isset( $out[ $form->id() ] ) ) {
					$out[ $form->id() ] = (int) $p->ID;
				}
			}
		}
		return $out;
	}

	/**
	 * Will the script of the form start?
	 *
	 * @param string $html Page.
	 * @return string Problem, or empty.
	 */
	public static function page_problem( $html ) {
		if ( ! preg_match( '~class=["\'][^"\']*wpcf7-form~', $html ) ) {
			return 'the form is not on the page';
		}
		if ( ! preg_match( '~contact-form-7/includes/js/index(\.min)?\.js~', $html ) ) {
			return false !== strpos( $html, '/cache/min/' ) ? 'its script is combined with others and may not start. Turn off "combine JavaScript"' : 'its script is missing on the page';
		}
		$hooks = strpos( $html, '/dist/hooks' );
		$i18n  = strpos( $html, '/dist/i18n' );
		if ( false === $hooks || false === $i18n || $hooks > $i18n ) {
			return 'the scripts load in the wrong order, so the form script stops';
		}
		return '';
	}

	/**
	 * Send one test through the form, as a visitor. The email goes to our test address only.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int               $page Page with the form.
	 * @param string            $name Name for the result.
	 * @return array
	 */
	private static function submit( $form, $page, $name ) {
		$t  = 'GuardNgin_Tools';
		$id = 'forms-test-' . $form->id();
		if ( GuardNgin_Runner::readonly() || ! GuardNgin_Settings::get( 'form_test' ) ) {
			return $t::item( $id, 'info', $name . ': not tested', 'The form test is off.' );
		}
		if ( ! GuardNgin_Settings::get( 'test_email' ) ) {
			return $t::item( $id, 'info', $name . ': not tested', 'Fill in the test address in the GuardNgin settings. Then every round tests the form by itself, and the client does not get the email.' );
		}
		$safe = self::safe();
		if ( $safe ) {
			return $t::item( $id, 'ask', $name . ': not tested', $safe );
		}
		$last = (array) get_option( self::LAST, array() );
		if ( isset( $last[ $form->id() ] ) && $last[ $form->id() ]['time'] > time() - 20 * HOUR_IN_SECONDS && 'ok' === $last[ $form->id() ]['item']['status'] ) {
			return $last[ $form->id() ]['item'];
		}
		$fields = self::fields( $form->scan_form_tags(), GuardNgin_Settings::get( 'test_email' ) );
		if ( is_string( $fields ) ) {
			return $t::item( $id, 'info', $name . ': cannot be tested by itself', $fields );
		}
		$fields += array(
			'_wpcf7'                => $form->id(),
			'_wpcf7_version'        => defined( 'WPCF7_VERSION' ) ? WPCF7_VERSION : '',
			'_wpcf7_locale'         => $form->locale(),
			'_wpcf7_unit_tag'       => 'wpcf7-f' . $form->id() . '-p' . $page . '-o1',
			'_wpcf7_container_post' => $page,
			'guardngin_test'        => GuardNgin_Formtest::WORD,
		);
		$start = time();
		$r     = self::post( rest_url( 'contact-form-7/v1/contact-forms/' . $form->id() . '/feedback' ), $fields, get_permalink( $page ) );
		$a     = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		$code  = is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_response_code( $r );
		$state = isset( $a['status'] ) ? $a['status'] : '';
		if ( 'mail_sent' === $state ) {
			wp_cache_delete( GuardNgin_Maillog::OPTION, 'options' );
			$sent = 0;
			foreach ( GuardNgin_Maillog::all() as $l ) {
				$sent += $l['time'] >= $start && 'sent' === $l['result'] ? 1 : 0;
			}
			$item = $sent
				? $t::item( $id, 'ok', $name . ': test sent', 'Emails: ' . $sent . ', to our test address. Check that it arrives, and not in Spam.' )
				: $t::item( $id, 'ask', $name . ': says "sent", but WordPress sent no email', 'Another plugin may send or stop the email. The client may be losing enquiries.' );
		} elseif ( 'validation_failed' === $state ) {
			$item = $t::item( $id, 'info', $name . ': the test was refused by a field', $t::join( wp_list_pluck( isset( $a['invalid_fields'] ) ? (array) $a['invalid_fields'] : array(), 'field' ) ) . '. The form itself answers. It needs a value that GuardNgin does not know.' );
		} else {
			$why  = array( 'spam' => 'The test was seen as spam.', 'mail_failed' => 'The server could not send the email. The client is losing enquiries.', 'aborted' => 'Another plugin stopped it.' );
			$item = $t::item( $id, 'ask', $name . ': the test failed (' . ( $state ? $state : $code ) . ')', isset( $why[ $state ] ) ? $why[ $state ] : 'The server did not accept the form. A firewall may block it for visitors too.' );
		}
		$last[ $form->id() ] = array( 'time' => time(), 'item' => $item );
		update_option( self::LAST, $last, false );
		return $item;
	}

	/**
	 * Is it certain that the client does not get the test?
	 *
	 * @return string Reason why not, or empty.
	 */
	private static function safe() {
		if ( ! GuardNgin_Tools::active( GUARDNGIN_BASENAME ) ) {
			return 'GuardNgin is not active as a plugin, so the client would get the email.';
		}
		$f = new ReflectionFunction( 'wp_mail' );
		if ( wp_normalize_path( (string) $f->getFileName() ) !== wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' ) ) {
			return 'Another plugin sends the email in its own way (' . basename( dirname( (string) $f->getFileName() ) ) . '), so the client could get the test.';
		}
		return '';
	}

	/**
	 * Values for all fields of a form.
	 *
	 * @param array  $tags  Form tags.
	 * @param string $email Our test address.
	 * @return array|string Fields, or the reason why it cannot be done.
	 */
	public static function fields( $tags, $email ) {
		$out = array();
		foreach ( $tags as $tag ) {
			$name = (string) $tag->name;
			$type = (string) $tag->basetype;
			$must = '*' === substr( (string) $tag->type, -1 );
			if ( in_array( $type, array( 'quiz', 'captchar', 'recaptcha', 'turnstile', 'hcaptcha' ), true ) ) {
				return 'The form has a question or captcha against robots.';
			}
			if ( 'file' === $type && $must ) {
				return 'The form needs a file.';
			}
			if ( '' === $name || in_array( $type, array( 'submit', 'file', 'honeypot', 'hidden' ), true ) ) {
				continue;
			}
			switch ( $type ) {
				case 'email':
					$v = $email;
					break;
				case 'tel':
					$v = '0123456789';
					break;
				case 'url':
					$v = 'https://example.com/';
					break;
				case 'number':
				case 'range':
					$min = $tag->get_option( 'min', 'signed_int', true );
					$v   = $min ? $min : '1';
					break;
				case 'date':
					$v = gmdate( 'Y-m-d', time() + 7 * DAY_IN_SECONDS );
					break;
				case 'acceptance':
					$v = '1';
					break;
				case 'select':
				case 'radio':
				case 'checkbox':
					$list = array_values( array_filter( (array) $tag->values, 'strlen' ) );
					$v    = $list ? ( 'radio' === $type ? $list[0] : array( end( $list ) ) ) : '';
					break;
				default:
					$v = false !== stripos( $type . $name, 'country' ) ? 'Malaysia' : ( false !== stripos( $type, 'phone' ) ? '+60123456789' : 'IHTEST' );
			}
			$out[ $name ] = $v;
		}
		return $out ? $out : 'The form has no fields.';
	}

	/**
	 * Send as multipart, like a browser.
	 *
	 * @param string $url    Address.
	 * @param array  $fields Fields.
	 * @param string $from   Page.
	 * @return array|WP_Error
	 */
	private static function post( $url, $fields, $from ) {
		$b    = 'guardngin' . wp_generate_password( 20, false );
		$body = '';
		foreach ( $fields as $k => $v ) {
			foreach ( (array) $v as $one ) {
				$body .= "--$b\r\nContent-Disposition: form-data; name=\"" . str_replace( '"', '', $k ) . ( is_array( $v ) ? '[]' : '' ) . "\"\r\n\r\n$one\r\n";
			}
		}
		return wp_remote_post(
			$url,
			array(
				'timeout'    => 30,
				'user-agent' => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
				'headers'    => array( 'Content-Type' => 'multipart/form-data; boundary=' . $b, 'Referer' => $from, 'Accept' => 'application/json, */*;q=0.1' ),
				'body'       => $body . "--$b--\r\n",
			)
		);
	}

	/**
	 * Forms of other plugins on published pages.
	 *
	 * @return array Name => number of pages.
	 */
	private static function others() {
		global $wpdb;
		$out = array();
		foreach ( array( 'Divi contact form' => '[et_pb_contact_form ', 'WPForms' => '[wpforms ', 'Gravity Forms' => '[gravityform ', 'Ninja Forms' => '[ninja_form ', 'Fluent Forms' => '[fluentform ', 'Forminator' => '[forminator_form ', 'Formidable' => '[formidable ' ) as $name => $code ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'publish' AND post_type <> 'revision' AND post_content LIKE %s", '%' . $wpdb->esc_like( $code ) . '%' ) );
			if ( $n ) {
				$out[ $name ] = $n;
			}
		}
		return $out;
	}

	/**
	 * WhatsApp on the home page.
	 *
	 * @return array
	 */
	private static function whatsapp() {
		$t = 'GuardNgin_Tools';
		$r = $t::get( home_url( '/' ) );
		if ( 200 !== $r['code'] ) {
			return $t::item( 'forms-whatsapp', 'info', 'WhatsApp: the home page could not be read' );
		}
		$numbers = self::numbers( $r['body'] );
		$plugin  = $t::active( 'click-to-chat-for-whatsapp/click-to-chat.php' );
		if ( ! $numbers && ! $plugin ) {
			return $t::item( 'forms-whatsapp', 'info', 'No WhatsApp button on the home page' );
		}
		if ( count( $numbers ) > 1 ) {
			return $t::item( 'forms-whatsapp', 'info', 'WhatsApp: ' . count( $numbers ) . ' different numbers', $t::join( $numbers ) . '. Correct when the client has several.' );
		}
		return $t::item( 'forms-whatsapp', $numbers ? 'ok' : 'ask', $numbers ? 'WhatsApp button: ' . $numbers[0] : 'The WhatsApp plugin is on, but the home page has no number', $numbers ? '' : 'Look at the settings of the button.' );
	}

	/**
	 * WhatsApp numbers in a page.
	 *
	 * @param string $html Page.
	 * @return array
	 */
	public static function numbers( $html ) {
		$html = str_replace( array( '\/', '&amp;', '&quot;', '&#038;' ), array( '/', '&', '"', '&' ), $html );
		preg_match_all( '~(?:wa\.me/|whatsapp\.com/send/?\?(?:[^"\'\s]*&)?phone=|"number":")\+?(\d{8,15})~i', $html, $m );
		return array_values( array_unique( $m[1] ) );
	}
}
