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

	/** Forms with an add-on that a person allowed for the automatic test, and why GuardNgin stopped one. */
	const AUTO = 'guardngin_form_auto';

	/** Days between two automatic tests, and how long a result is shown. */
	const EVERY = 25;
	const SHOW  = 35;

	/** Hooks that run when a form of Contact Form 7 is sent. */
	const HOOKS = array( 'wpcf7_before_send_mail', 'wpcf7_mail_sent', 'wpcf7_mail_failed', 'wpcf7_submit' );

	/** Field names of login and password forms. Another plugin could take the test for a login. */
	const LOGIN = array( 'log', 'pwd', 'user_login', 'user_pass', 'pass1', 'pass2' );

	/** What "Redirection for Contact Form 7" may do in an automatic test. The rest saves the entry or sends it away. */
	const REDIRECT = array( 'redirect', 'sendmail', 'send_mail', 'firescript', 'fire_script', 'honeypot' );

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'cf7', 'others', 'whatsapp' );
	}

	/**
	 * Contact Form 7: every form in two pieces, first its page and then the test.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function cf7( $job ) {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			return array();
		}
		$t = 'GuardNgin_Tools';
		if ( ! isset( $job->data['todo'] ) ) {
			$pages     = self::cf7_pages();
			$job->data = array( 'todo' => array(), 'out' => array(), 'free' => array(), 'page' => false );
			foreach ( WPCF7_ContactForm::find( array( 'posts_per_page' => 50 ) ) as $form ) {
				if ( isset( $pages[ $form->id() ] ) ) {
					$job->data['todo'][] = array( $form->id(), $pages[ $form->id() ] );
				} else {
					$job->data['free'][] = $form->title();
				}
			}
		}
		while ( $job->data['todo'] ) {
			list( $id, $page ) = $job->data['todo'][0];
			$form              = wpcf7_contact_form( $id );
			if ( $form && ! $job->data['page'] ) {
				$job->data['out']  = array_merge( $job->data['out'], self::on_page( $form, $page ) );
				$job->data['page'] = true;
				if ( ! GuardNgin_Job::more( 4 ) ) {
					return null;
				}
			}
			if ( $form ) {
				$job->data['out'][] = self::test( $form, $page );
			}
			array_shift( $job->data['todo'] );
			$job->data['page'] = false;
			if ( $job->data['todo'] && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		if ( $job->data['free'] ) {
			$job->data['out'][] = $t::item( 'forms-unused', 'info', 'Forms that are on no page: ' . count( $job->data['free'] ), $t::join( $job->data['free'] ) );
		}
		return $job->data['out'];
	}

	/**
	 * Settings of the form, and the form on its page.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int               $page Page with the form.
	 * @return array
	 */
	private static function on_page( $form, $page ) {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$id   = $form->id();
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
		$url   = get_permalink( $page );
		$r     = $t::get( $url );
		$bad   = 200 === $r['code'] ? self::page_problem( $r['body'] ) : 'the page answers ' . ( $r['code'] ? $r['code'] : 'nothing' );
		$out[] = $t::item( 'forms-page-' . $id, $bad ? 'ask' : 'ok', $name . ( $bad ? ': ' . $bad : ' is on the page, with its script' ), $url );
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
	 * Is it time for an automatic test? Only in the round of the timer, once a month per form, and never when a
	 * test entry could also reach another place than the email.
	 *
	 * @param bool       $timed        Round of the timer.
	 * @param bool       $on           Setting.
	 * @param array      $integrations Plugins that also get the entry.
	 * @param array|null $last         Last test of this form.
	 * @param int        $now          Time.
	 * @return bool
	 */
	public static function due( $timed, $on, $integrations, $last, $now ) {
		return $timed && $on && ! $integrations && ( empty( $last['time'] ) || $last['time'] < $now - self::EVERY * DAY_IN_SECONDS );
	}

	/**
	 * The form test: do it when it is time, else show the last result.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int               $page Page with the form.
	 * @return array
	 */
	private static function test( $form, $page ) {
		$t    = 'GuardNgin_Tools';
		$id   = 'forms-test-' . $form->id();
		$name = 'Form "' . $form->title() . '"';
		$also = self::integrations( $form );
		$list = $also ? 'The entry also goes to: ' . $t::join( $also ) . '.' : '';
		if ( GuardNgin_Runner::readonly() ) {
			return $t::item( $id, 'info', $name . ': not tested', trim( 'This is a read-only run. ' . $list ) );
		}
		$why = self::refuse( $form );
		if ( $why ) {
			return $t::item( $id, $why[0], $name . ': not tested', $why[1] );
		}
		$last  = self::last( $form->id() );
		$state = self::state( $form, $also );
		if ( self::due( GuardNgin_Runner::$timed, (bool) GuardNgin_Settings::get( 'form_test' ), $state['on'] ? array() : $also, $last, time() ) ) {
			return self::submit( $form, $page ) + self::buttons( $form, $also );
		}
		$button = self::buttons( $form, $also );
		if ( $state['why'] && ( ! $last || $last['time'] < $state['time'] ) ) {
			return $t::item( $id, 'ask', $name . ': the automatic test was switched off', $state['why'] . ' Send a test by hand. When it works, it can be switched on again if the add-on allows it.' ) + $button;
		}
		if ( $last && $last['time'] > time() - self::SHOW * DAY_IN_SECONDS ) {
			$item           = $last['item'];
			$item['detail'] = 'Test of ' . wp_date( 'Y-m-d H:i', $last['time'] ) . '. ' . $item['detail'];
			return $item + $button;
		}
		if ( $also && ! $state['on'] ) {
			$next = self::forwarding( $also, $form->id() ) ? ' So it is never sent by itself. Click only when a test entry there is no problem.' : ' So it is not sent by itself. Send one by hand first. When it works, a switch for the automatic test appears here.';
			return $t::item( $id, 'ask', $name . ': the test waits for a click', $list . $next ) + $button;
		}
		return $t::item( $id, 'info', $name . ': not tested yet', GuardNgin_Settings::get( 'form_test' ) ? 'The next automatic check sends a test. Or send it now.' : 'The automatic test is off.' ) + $button;
	}

	/**
	 * What the dashboard may offer: a test by hand, and the switch for the automatic test.
	 *
	 * The switch exists only for a form with an add-on, after a test of this same form worked, and never when an add-on
	 * keeps or passes on the entries.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param array             $also Its add-ons.
	 * @return array form, auto (on or off, missing = no switch).
	 */
	private static function buttons( $form, $also ) {
		$out = array( 'form' => $form->id() );
		if ( ! $also || self::forwarding( $also, $form->id() ) ) {
			return $out;
		}
		$last = self::last( $form->id() );
		if ( self::state( $form, $also )['on'] ) {
			$out['auto'] = 'on';
		} elseif ( $last && 'ok' === $last['item']['status'] && isset( $last['sum'], $last['also'] ) && $last['sum'] === self::sum( $form ) && ! array_diff( $also, $last['also'] ) ) {
			$out['auto'] = 'off';
		}
		return $out;
	}

	/**
	 * May this form with add-ons be tested by itself? Goes off here when the form or its add-ons are not the same any more.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param array             $also Its add-ons.
	 * @return array on, why (the reason when GuardNgin switched it off), time.
	 */
	private static function state( $form, $also ) {
		$all = (array) GuardNgin_Lock::fresh( self::AUTO, array() );
		$one = isset( $all[ $form->id() ] ) ? $all[ $form->id() ] : array();
		if ( ! $one || ! empty( $one['why'] ) || ! $also ) {
			return array( 'on' => false, 'why' => $one && $also && ! empty( $one['why'] ) ? $one['why'] : '', 'time' => $one ? $one['time'] : 0 );
		}
		// Some add-ons connect only on some pages, so a missing one is gone only when its plugin is not active any more.
		$new  = array_diff( $also, $one['also'] );
		$gone = array_diff( $one['also'], $also, array_map( 'dirname', self::active() ) );
		$away = self::forwarding( $also, $form->id() );
		$why  = '';
		if ( $away ) {
			$why = 'This add-on may keep the entries or pass them on: ' . implode( ', ', $away ) . '.';
		} elseif ( $new || $gone ) {
			$why = 'The add-ons of the form changed.' . ( $new ? ' New: ' . implode( ', ', $new ) . '.' : '' ) . ( $gone ? ' Gone: ' . implode( ', ', $gone ) . '.' : '' );
		} elseif ( $one['sum'] !== self::sum( $form ) ) {
			$why = 'The form or its email was changed.';
		}
		if ( $why ) {
			$one                = array( 'why' => $why, 'time' => time(), 'seen' => array_diff( $also, $gone ) );
			$all[ $form->id() ] = $one;
			update_option( self::AUTO, $all, false );
		}
		return array( 'on' => ! $why, 'why' => $why, 'time' => $one['time'] );
	}

	/**
	 * Switch the automatic test of a form with add-ons on or off, after a click.
	 *
	 * @param int  $id Form.
	 * @param bool $on On or off.
	 * @return array|null Item, null when this form has no such switch.
	 */
	public static function automate( $id, $on ) {
		$pages = class_exists( 'WPCF7_ContactForm' ) ? self::cf7_pages() : array();
		$form  = isset( $pages[ $id ] ) ? wpcf7_contact_form( $id ) : null;
		if ( ! $form || GuardNgin_Runner::readonly() ) {
			return null;
		}
		$also = self::integrations( $form );
		if ( ! isset( self::buttons( $form, $also )['auto'] ) ) {
			return null;
		}
		$all  = (array) GuardNgin_Lock::fresh( self::AUTO, array() );
		$seen = isset( $all[ $id ]['seen'] ) ? $all[ $id ]['seen'] : array();
		unset( $all[ $id ] );
		if ( $on ) {
			// Also what the timer saw and this page does not see. The person has read about it.
			$all[ $id ] = array( 'sum' => self::sum( $form ), 'also' => array_values( array_unique( array_merge( $also, $seen ) ) ), 'time' => time() );
		}
		update_option( self::AUTO, $all, false );
		return self::test( $form, $pages[ $id ] );
	}

	/**
	 * Fingerprint of a form: its fields, its emails and its extra settings.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @return string
	 */
	private static function sum( $form ) {
		return md5( (string) wp_json_encode( array( $form->prop( 'form' ), $form->prop( 'mail' ), $form->prop( 'mail_2' ), $form->prop( 'additional_settings' ) ) ) );
	}

	/**
	 * Send the test of one form now, after a click.
	 *
	 * @param int $id Form.
	 * @return array|null Item, null when there is no such form on a page.
	 */
	public static function send( $id ) {
		$pages = class_exists( 'WPCF7_ContactForm' ) ? self::cf7_pages() : array();
		$form  = isset( $pages[ $id ] ) ? wpcf7_contact_form( $id ) : null;
		if ( ! $form || GuardNgin_Runner::readonly() ) {
			return null;
		}
		$why = self::refuse( $form );
		if ( $why ) {
			return GuardNgin_Tools::item( 'forms-test-' . $id, $why[0], 'Form "' . $form->title() . '": not tested', $why[1] );
		}
		return self::submit( $form, $pages[ $id ] ) + self::buttons( $form, self::integrations( $form ) );
	}

	/**
	 * Reasons why this form cannot be tested at all.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @return array|null Status and reason.
	 */
	private static function refuse( $form ) {
		if ( ! GuardNgin_Settings::get( 'test_email' ) ) {
			return array( 'info', 'Fill in the test address in the GuardNgin settings. Then the form is tested once a month, and the client does not get the email.' );
		}
		$safe = self::safe();
		if ( $safe ) {
			return array( 'ask', $safe );
		}
		$fields = self::fields( $form->scan_form_tags(), GuardNgin_Settings::get( 'test_email' ) );
		return is_string( $fields ) ? array( 'info', $fields . ' A person must test it.' ) : null;
	}

	/**
	 * Last test of a form.
	 *
	 * @param int $id Form.
	 * @return array|null time, item.
	 */
	private static function last( $id ) {
		$all = (array) GuardNgin_Lock::fresh( self::LAST, array() );
		return isset( $all[ $id ]['item'] ) ? $all[ $id ] : null;
	}

	/**
	 * Keep the last test of a form.
	 *
	 * @param int    $id   Form.
	 * @param array  $item Item.
	 * @param string $sum  Fingerprint of the tested form.
	 * @param array  $also Its add-ons at that time.
	 * @return array The item.
	 */
	private static function keep( $id, $item, $sum = '', $also = array() ) {
		$all        = (array) GuardNgin_Lock::fresh( self::LAST, array() );
		$all[ $id ] = array( 'time' => time(), 'item' => $item, 'sum' => $sum, 'also' => $also );
		update_option( self::LAST, $all, false );
		return $item;
	}

	/**
	 * Send one test through the form, as a visitor. The email goes to the test address only.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int               $page Page with the form.
	 * @return array
	 */
	private static function submit( $form, $page ) {
		$t      = 'GuardNgin_Tools';
		$id     = 'forms-test-' . $form->id();
		$name   = 'Form "' . $form->title() . '"';
		$fields = self::fields( $form->scan_form_tags(), GuardNgin_Settings::get( 'test_email' ) ) + array(
			'_wpcf7'                => $form->id(),
			'_wpcf7_version'        => defined( 'WPCF7_VERSION' ) ? WPCF7_VERSION : '',
			'_wpcf7_locale'         => $form->locale(),
			'_wpcf7_unit_tag'       => 'wpcf7-f' . $form->id() . '-p' . $page . '-o1',
			'_wpcf7_container_post' => $page,
			GuardNgin_Formtest::FIELD => GuardNgin_Formtest::open(),
		);
		$sum    = self::sum( $form );
		$also   = self::integrations( $form );
		// Written before the test: when PHP stops half-way, the form is not sent a second time.
		self::keep( $form->id(), $t::item( $id, 'ask', $name . ': the test did not finish', 'The server did not answer in time. Send the test again.' ) );
		$start = time();
		$r     = self::post( rest_url( 'contact-form-7/v1/contact-forms/' . $form->id() . '/feedback' ), $fields, get_permalink( $page ) );
		if ( ! is_wp_error( $r ) ) {
			GuardNgin_Formtest::close();
		}
		$a     = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		$code  = is_wp_error( $r ) ? 'no answer' : wp_remote_retrieve_response_code( $r );
		$state = isset( $a['status'] ) ? $a['status'] : '';
		if ( 'mail_sent' === $state ) {
			$n = array( 'sent' => 0, 'held' => 0 );
			foreach ( (array) GuardNgin_Lock::fresh( GuardNgin_Maillog::OPTION, array() ) as $l ) {
				if ( $l['time'] >= $start && isset( $n[ $l['result'] ] ) && 0 === strpos( $l['subject'], '[' . GuardNgin_Formtest::WORD ) ) {
					++$n[ $l['result'] ];
				}
			}
			if ( $n['held'] ) {
				$item = $t::item( $id, 'ask', $name . ': GuardNgin stopped the email of the test', 'Another plugin changed the receiver again, so the client could have got it. Visitors are not affected. A person must test this form.' );
			} elseif ( $n['sent'] ) {
				$item = $t::item( $id, 'ok', $name . ': test sent', 'Emails: ' . $n['sent'] . ', to the test address. Check that it arrives, and not in Spam. The check against spam was skipped for this test, so that check itself was not tested.' );
			} else {
				$item = $t::item( $id, 'ask', $name . ': says "sent", but WordPress sent no email', 'Another plugin may send or stop the email. The client may be losing enquiries.' );
			}
		} elseif ( 'validation_failed' === $state ) {
			$item = $t::item( $id, 'info', $name . ': the test was refused by a field', $t::join( wp_list_pluck( isset( $a['invalid_fields'] ) ? (array) $a['invalid_fields'] : array(), 'field' ) ) . '. The form itself answers. It needs a value that GuardNgin does not know. A phone number and a country can be set in the settings.' );
		} else {
			$why  = array( 'spam' => 'Another plugin saw the test as spam.', 'mail_failed' => 'The server could not send the email. The client is losing enquiries.', 'aborted' => 'Another plugin stopped it.' );
			$item = $t::item( $id, 'ask', $name . ': the test failed (' . ( $state ? $state : $code ) . ')', isset( $why[ $state ] ) ? $why[ $state ] : 'The server did not accept the form. A firewall may block it for visitors too.' );
		}
		return self::keep( $form->id(), $item, $sum, $also );
	}

	/**
	 * Everything besides the email that gets the entry of a form: a database, a CRM, a webhook.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @return array Names.
	 */
	private static function integrations( $form ) {
		$out = self::storing( self::active() );
		// It connects its hook only on some pages.
		if ( in_array( 'wpcf7-redirect', array_map( 'dirname', self::active() ), true ) ) {
			$out[] = 'wpcf7-redirect';
		}
		if ( class_exists( 'Flamingo_Inbound_Message' ) ) {
			$out[] = 'flamingo';
		}
		foreach ( self::HOOKS as $hook ) {
			foreach ( isset( $GLOBALS['wp_filter'][ $hook ] ) ? $GLOBALS['wp_filter'][ $hook ]->callbacks : array() as $list ) {
				foreach ( $list as $one ) {
					$out[] = self::owner( self::file_of( $one['function'] ) );
				}
			}
		}
		foreach ( array( 'sendinblue', 'constant_contact' ) as $service ) {
			$set = $form->prop( $service );
			if ( ! empty( $set['enable_contact_list'] ) || ! empty( $set['enable_transactional_email'] ) ) {
				$out[] = $service;
			}
		}
		$out = array_unique( array_filter( $out ) );
		sort( $out );
		return $out;
	}

	/**
	 * Active plugins of this site and of its network.
	 *
	 * @return array Plugin files.
	 */
	private static function active() {
		return array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
	}

	/**
	 * Active plugins that are known to keep or pass on entries of Contact Form 7. Some connect their hook late.
	 *
	 * @param array $active Plugin files.
	 * @return array Folders.
	 */
	public static function storing( $active ) {
		$out = array();
		foreach ( $active as $file ) {
			$name = strtok( (string) $file, '/' );
			if ( preg_match( '~^flamingo$|cfdb7|^contact-form-entries|^contact-form-submissions~i', $name ) || ( 'contact-form-7' !== $name && preg_match( '~cf7|contact-form-7|wpcf7~i', $name ) && preg_match( '~sheet|zap|hook|hubspot|crm|mailchimp|salesforce|zoho|pipedrive|sendinblue|brevo|activecampaign|telegram|slack|twilio|sms|whatsapp|airtable|notion|database|\bdb\b|storage|submission|entries|api|integration|connector~i', $name ) ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Which of these add-ons keep the entry or pass it on, or could do so without GuardNgin seeing it?
	 *
	 * @param array $also Names from integrations().
	 * @param int   $id   Form.
	 * @return array Names.
	 */
	private static function forwarding( $also, $id ) {
		$out = array();
		foreach ( $also as $name ) {
			if ( 'wpcf7-redirect' === $name ) {
				$away = array_diff( self::redirect_actions( $id ), self::REDIRECT );
				if ( $away ) {
					$out[] = $name . ' (' . implode( ', ', $away ) . ')';
				}
			} elseif ( in_array( $name, array( 'theme', 'other code', 'sendinblue', 'constant_contact' ), true ) || self::storing( array( $name . '/x.php' ) ) || self::reaches_out( WP_PLUGIN_DIR . '/' . $name ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * What "Redirection for Contact Form 7" does after this form. Every action is a post of its own.
	 *
	 * @param int $id Form.
	 * @return array Kinds, small letters.
	 */
	private static function redirect_actions( $id ) {
		global $wpdb;
		return array_values( array_unique( array_map( 'strtolower', $wpdb->get_col( $wpdb->prepare( "SELECT k.meta_value FROM $wpdb->posts p JOIN $wpdb->postmeta f ON f.post_id = p.ID AND f.meta_key = 'wpcf7_id' AND f.meta_value = %s JOIN $wpdb->postmeta k ON k.post_id = p.ID AND k.meta_key = 'action_type' LEFT JOIN $wpdb->postmeta s ON s.post_id = p.ID AND s.meta_key = 'action_status' WHERE p.post_type = 'wpcf7r_action' AND p.post_status <> 'trash' AND COALESCE( s.meta_value, 'on' ) <> 'off'", (string) $id ) ) ) ) );
	}

	/**
	 * Can the code of a plugin send something away or save it? When it is not certain, the answer is yes.
	 *
	 * @param string $path Folder, or the file of a plugin without one.
	 * @return bool
	 */
	public static function reaches_out( $path ) {
		static $known = array();
		if ( isset( $known[ $path ] ) ) {
			return $known[ $path ];
		}
		$known[ $path ] = true;
		if ( ! is_readable( $path ) ) {
			return true;
		}
		if ( is_file( $path ) ) {
			$files = array( new SplFileInfo( $path ) );
		} elseif ( is_dir( $path ) ) {
			$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
		} else {
			return true;
		}
		$n = 0;
		foreach ( $files as $f ) {
			if ( ! preg_match( '~\.(php|inc|phtml)$~i', $f->getFilename() ) ) {
				continue;
			}
			$code = ++$n > 500 ? false : @file_get_contents( $f->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			if ( false === $code || preg_match( '~wp_(?:safe_)?remote_|curl_|sockopen|stream_socket|SoapClient|Guzzle|WP_Http|https?://[^\s"\']*(?:api|hook)|(?<![\w>:])mail\s*\(|file_put_contents|fputcsv|fwrite|put_contents|wp_insert_|->\s*(?:insert|replace|query)\s*\(|wp_schedule_|as_(?:enqueue|schedule)_~i', $code ) ) {
				return true;
			}
		}
		$known[ $path ] = 0 === $n;
		return $known[ $path ];
	}

	/**
	 * File with the code of a hook.
	 *
	 * @param callable $call Function.
	 * @return string
	 */
	private static function file_of( $call ) {
		try {
			if ( is_string( $call ) && strpos( $call, '::' ) ) {
				$call = explode( '::', $call );
			}
			if ( is_object( $call ) && ! $call instanceof Closure ) {
				$call = array( $call, '__invoke' );
			}
			$r = is_array( $call ) ? new ReflectionMethod( $call[0], $call[1] ) : new ReflectionFunction( $call );
			return (string) $r->getFileName();
		} catch ( ReflectionException $e ) {
			return 'unknown';
		}
	}

	/**
	 * Which plugin does this file belong to?
	 *
	 * @param string $file File.
	 * @return string Plugin folder, "theme", "other code", or empty for Contact Form 7 and GuardNgin.
	 */
	public static function owner( $file ) {
		$file = wp_normalize_path( $file );
		$dir  = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		if ( 0 === strpos( $file, $dir ) ) {
			$name = strtok( substr( $file, strlen( $dir ) ), '/' );
			return in_array( $name, array( 'contact-form-7', 'guardngin' ), true ) ? '' : $name;
		}
		return false !== strpos( $file, '/themes/' ) ? 'theme' : 'other code';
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
	 * @param string $email Test address.
	 * @return array|string Fields, or the reason why it cannot be done.
	 */
	public static function fields( $tags, $email ) {
		$out = array();
		foreach ( $tags as $tag ) {
			$name = (string) $tag->name;
			$type = (string) $tag->basetype;
			$must = '*' === substr( (string) $tag->type, -1 );
			if ( in_array( strtolower( $name ), self::LOGIN, true ) ) {
				return 'The form has a field with the name of a login field (' . $name . ').';
			}
			// reCAPTCHA and Turnstile are part of the check against spam, and that is skipped for our own test.
			if ( in_array( $type, array( 'quiz', 'captchar', 'hcaptcha' ), true ) ) {
				return 'The form has a question or captcha against robots.';
			}
			if ( 'file' === $type && $must ) {
				return 'The form needs a file.';
			}
			if ( '' === $name || in_array( $type, array( 'submit', 'file', 'honeypot', 'hidden', 'recaptcha', 'turnstile' ), true ) ) {
				continue;
			}
			switch ( $type ) {
				case 'email':
					$v = $email;
					break;
				case 'tel':
					$v = GuardNgin_Settings::get( 'test_phone' );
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
					$v = 'IHTEST';
					if ( false !== stripos( $type . $name, 'country' ) && GuardNgin_Settings::get( 'test_country' ) ) {
						$v = GuardNgin_Settings::get( 'test_country' );
					} elseif ( false !== stripos( $type, 'phone' ) ) {
						$v = GuardNgin_Settings::get( 'test_phone' );
					}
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
				'timeout'     => GuardNgin_Job::cap( 30 ),
				'redirection' => 0,
				'user-agent' => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
				'headers'    => array( 'Content-Type' => 'multipart/form-data; boundary=' . $b, 'Referer' => $from, 'Accept' => 'application/json, */*;q=0.1' ),
				'body'       => $body . "--$b--\r\n",
			)
		);
	}

	/**
	 * Forms of other plugins on published pages.
	 *
	 * @return array
	 */
	public static function others() {
		global $wpdb;
		$t   = 'GuardNgin_Tools';
		$out = array();
		foreach ( array( 'Divi contact form' => '[et_pb_contact_form ', 'WPForms' => '[wpforms ', 'Gravity Forms' => '[gravityform ', 'Ninja Forms' => '[ninja_form ', 'Fluent Forms' => '[fluentform ', 'Forminator' => '[forminator_form ', 'Formidable' => '[formidable ' ) as $name => $code ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'publish' AND post_type <> 'revision' AND post_content LIKE %s", '%' . $wpdb->esc_like( $code ) . '%' ) );
			if ( $n ) {
				$out[] = $t::item( 'forms-other-' . sanitize_key( $name ), 'info', $name . ': not tested yet by GuardNgin (' . $n . ')', 'The form test works for Contact Form 7 only. A person must test this one. Do not count on the word IHTEST here: the client gets the email.' );
			}
		}
		if ( ! $out && ! ( class_exists( 'WPCF7_ContactForm' ) && WPCF7_ContactForm::find( array( 'posts_per_page' => 1 ) ) ) ) {
			$out[] = $t::item( 'forms-none', 'info', 'No contact form found' );
		}
		return $out;
	}

	/**
	 * WhatsApp on the home page.
	 *
	 * @return array
	 */
	public static function whatsapp() {
		$t = 'GuardNgin_Tools';
		$r = $t::get( home_url( '/' ) );
		if ( 200 !== $r['code'] ) {
			return array( $t::item( 'forms-whatsapp', 'info', 'WhatsApp: the home page could not be read' ) );
		}
		$numbers = self::numbers( $r['body'] );
		$plugin  = $t::active( 'click-to-chat-for-whatsapp/click-to-chat.php' );
		if ( ! $numbers && ! $plugin ) {
			return array( $t::item( 'forms-whatsapp', 'info', 'No WhatsApp button on the home page' ) );
		}
		if ( count( $numbers ) > 1 ) {
			return array( $t::item( 'forms-whatsapp', 'info', 'WhatsApp: ' . count( $numbers ) . ' different numbers', $t::join( $numbers ) . '. Correct when the client has several.' ) );
		}
		return array( $t::item( 'forms-whatsapp', $numbers ? 'ok' : 'ask', $numbers ? 'WhatsApp button: ' . $numbers[0] : 'The WhatsApp plugin is on, but the home page has no number', $numbers ? '' : 'Look at the settings of the button.' ) );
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
