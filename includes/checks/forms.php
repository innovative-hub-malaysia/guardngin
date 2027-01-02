<?php
/**
 * Module: contact forms and the WhatsApp button
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Check_Forms
 */
class GuardNgin_Check_Forms {

	const LAST = 'guardngin_form_tests';

	/** Forms with an add-on that a person allowed for the automatic test, and why GuardNgin stopped one. DIVI = all forms of Divi. */
	const AUTO = 'guardngin_form_auto';
	const DIVI = 'divi';

	/** Days between two automatic tests, and how long a result is shown. */
	const EVERY = 25;
	const SHOW  = 35;

	/** Hooks that run when a form of Contact Form 7 is sent. */
	const HOOKS = array( 'wpcf7_before_send_mail', 'wpcf7_mail_sent', 'wpcf7_mail_failed', 'wpcf7_submit' );

	/** A form whose test failed is tested again after this time: nobody has to come back and press a button. */
	const AFTER_FAILURE = DAY_IN_SECONDS;

	/** lane 155. What could not be looked at comes again in the nights after it, see GuardNgin_Runner::missed(). */
	const AGAIN = ' GuardNgin tries again in the next nights.';

	/** Our own add-on under both of its names. Its settings are looked at all the same, see vault_does(). */
	const OURS = array( 'form-vault', 'divi-form-vault' );

	/** Field names of login and password forms. Another plugin could take the test for a login. */
	const LOGIN = array( 'log', 'pwd', 'user_login', 'user_pass', 'pass1', 'pass2' );

	/**
	 * Add-ons that may have the automatic test, when their own settings for the form are quiet too. Only add-ons whose
	 * source was read, each with the function that looks at its settings. All others never: code of a stranger cannot be judged.
	 */
	const QUIET = array(
		'wpcf7-redirect'  => 'redirect_does',
		// The same plugin: websites that had it before keep the old folder.
		'form-vault'      => 'vault_does',
		'divi-form-vault' => 'vault_does',
	);

	/** "Redirection for Contact Form 7": actions that happen in the browser of the visitor, a redirect or a thank-you popup. */
	const REDIRECT = array( 'redirect', 'popup' );

	/** The same for its versions 1.x, which keep the settings on the form itself. All of these only describe the redirect. */
	const REDIRECT_OLD = array( 'page_id', 'external_url', 'use_external_url', 'open_in_new_tab', 'http_build_query', 'http_build_query_selectively', 'http_build_query_selectively_fields', 'delay_redirect', 'redirect_type', 'blocks' );

	/** Its versions with these two layouts. */
	const REDIRECT_VERSIONS = array( 1, 2, 3 );

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'cf7', 'divi', 'others', 'whatsapp' );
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
			if ( ! GuardNgin_Places::ready( $job ) ) {
				return null;
			}
			$pages     = self::cf7_pages();
			$job->data = array( 'todo' => array(), 'out' => array(), 'free' => array(), 'page' => false, 'look' => array() );
			foreach ( WPCF7_ContactForm::find( array( 'posts_per_page' => 50 ) ) as $form ) {
				if ( isset( $pages[ $form->id() ] ) ) {
					$job->data['todo'][] = array( $form->id(), $pages[ $form->id() ] );
				} else {
					$job->data['free'][] = $form->title();
				}
			}
			// Those with a known page first: nothing that happens in the search for the others takes their result away.
			$known             = array_filter(
				$job->data['todo'],
				static function ( $one ) {
					return $one[1] > 0;
				}
			);
			$job->data['todo'] = array_merge( $known, array_diff_key( $job->data['todo'], $known ) );
		}
		while ( $job->data['todo'] ) {
			list( $id, $page ) = $job->data['todo'][0];
			$form              = wpcf7_contact_form( $id );
			if ( $form && $page < 0 ) {
				// It is in a part that is shown by conditions, and so are all behind it.
				$things = array();
				foreach ( $job->data['todo'] as $one ) {
					$things[ 'cf7-' . $one[0] ] = array(
						static function ( $html ) use ( $one ) {
							return false !== strpos( $html, 'wpcf7-f' . $one[0] . '-' );
						},
						GuardNgin_Places::first( -$one[1] ),
					);
				}
				if ( ! GuardNgin_Places::search( $things, $job->data['look'], $job->tries > 1 ) ) {
					return null;
				}
				foreach ( $job->data['todo'] as $n => $one ) {
					$job->data['todo'][ $n ][1] = isset( $job->data['look']['seen'][ 'cf7-' . $one[0] ] ) ? $job->data['look']['seen'][ 'cf7-' . $one[0] ] : null;
				}
				$page = $job->data['todo'][0][1];
				if ( ! GuardNgin_Job::more() ) {
					return null;
				}
			}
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
	 * Contact forms of Divi: the same test. Forms that GuardNgin cannot send for the same reason are one point.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function divi( $job ) {
		$t = 'GuardNgin_Tools';
		if ( ! isset( $job->data['todo'] ) ) {
			if ( ! GuardNgin_Places::ready( $job ) ) {
				return null;
			}
			$all       = GuardNgin_Divitest::all( true );
			$parts     = array_filter(
				$all,
				static function ( $form ) {
					return $form->thing();
				}
			);
			$job->data = array( 'todo' => array_keys( array_diff_key( $all, $parts ) + $parts ), 'out' => array(), 'robots' => 0, 'look' => array(), 'over' => false );
		}
		while ( $job->data['todo'] ) {
			$form = GuardNgin_Divitest::all();
			$form = isset( $form[ $job->data['todo'][0] ] ) ? $form[ $job->data['todo'][0] ] : null;
			if ( $form && $form->thing() ) {
				if ( ! $job->data['over'] ) {
					$things = array();
					foreach ( array_intersect_key( GuardNgin_Divitest::all(), array_flip( $job->data['todo'] ) ) as $one ) {
						$things += array( $one->thing()[0] => array_slice( $one->thing(), 1 ) );
					}
					if ( ! GuardNgin_Places::search( $things, $job->data['look'], $job->tries > 1 ) ) {
						return null;
					}
					$job->data['over'] = true;
					if ( ! GuardNgin_Job::more( 8 ) ) {
						return null;
					}
				}
				$key = $form->thing()[0];
				$form->at( isset( $job->data['look']['seen'][ $key ] ) ? $job->data['look']['seen'][ $key ] : null );
			}
			$why = $form ? self::refuse( $form ) : null;
			if ( $why && 'robots' === $why[3] ) {
				$job->data['robots'] += $form->pages();
			} elseif ( $form ) {
				$job->data['out'][] = self::test( $form, $form->page() );
			}
			array_shift( $job->data['todo'] );
			if ( $job->data['todo'] && ! GuardNgin_Job::more( 8 ) ) {
				return null;
			}
		}
		$n = $job->data['robots'];
		if ( $n ) {
			$job->data['out'][] = $t::item( 'forms-other-robots', 'info', 'Divi contact form with a check against robots on ' . $n . ( 1 === $n ? ' page' : ' pages' ) . ': not tested yet by GuardNgin', 'The form asks a service such as reCAPTCHA whether the visitor is a person. GuardNgin is a program, so it cannot send this form. Please test it yourself: the email of that test comes to your mailbox for real questions.' ) + array( 'unknown' => 'never' );
		}
		return $job->data['out'];
	}

	/**
	 * A form and its page.
	 *
	 * @param int $id Number.
	 * @return array Form and page, or null twice.
	 */
	private static function find( $id ) {
		if ( $id >= GuardNgin_Divitest::FIRST ) {
			$all = GuardNgin_Divitest::all();
			return isset( $all[ $id ] ) ? array( $all[ $id ], $all[ $id ]->page() ) : array( null, null );
		}
		$pages = class_exists( 'WPCF7_ContactForm' ) ? self::cf7_pages() : array();
		$form  = isset( $pages[ $id ] ) ? wpcf7_contact_form( $id ) : null;
		return $form ? array( $form, $pages[ $id ] < 0 ? GuardNgin_Places::known( 'cf7-' . $id ) : $pages[ $id ] ) : array( null, null );
	}

	/**
	 * Settings of the form, and the form on its page.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int|null          $page Page with the form, 0 = the home page, null = not known.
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
			$bad = array();
			foreach ( $v->count_errors() ? (array) $v->collect_error_messages() : array() as $part => $errors ) {
				$bad[] = $errors ? $part : '';
				foreach ( (array) $errors as $e ) {
					$say[] = $part . ': ' . rtrim( wp_strip_all_tags( is_array( $e ) && isset( $e['message'] ) ? $e['message'] : '' ), '. ' );
				}
			}
			// Who gets the messages, and from whom: with a mistake there each of them can get lost. The second email is for the visitor.
			$lost  = array_intersect( $bad, array( 'mail.recipient', 'mail.sender' ) );
			// A receiver that a visitor can type in is a gift for spam, but the address is right.
			$lost  = is_callable( array( $v, 'has_error' ) ) && $v->has_error( 'mail.recipient', 'unsafe_email_without_protection' ) ? array_diff( $lost, array( 'mail.recipient' ) ) : $lost;
			$out[] = $t::item( 'forms-config-' . $id, $say ? 'ask' : 'ok', $name . ( $lost ? ': the receiver or the sender is wrong' : ( $say ? ': settings with a mistake' : ': settings' ) ), $t::join( $say, 5 ) ) + ( $lost ? array( 'now' => true ) + GuardNgin_Ignored::exact( array_merge( $say, array_intersect_key( (array) $form->prop( 'mail' ), array( 'recipient' => 1, 'sender' => 1 ) ) ) ) : array() );
		}
		if ( null === $page && GuardNgin_Places::is_dark( 'cf7-' . $id ) ) { // lane 155
			$out[] = $t::item( 'forms-where-' . $id, 'info', $name . ': GuardNgin does not know its page', 'It is in a part that a page builder shows by conditions, for example a footer. GuardNgin did not see it yet, and a page where it can be did not open.' . self::AGAIN ) + array( 'unknown' => 'try' );
			return $out;
		}
		if ( null === $page ) {
			$out[] = $t::item( 'forms-where-' . $id, 'info', $name . ': GuardNgin does not know its page', 'It is in a part that a page builder shows by conditions, for example a footer. GuardNgin did not see it on the pages that it opened, such as the home page. So nobody has checked whether the form is on its page.' ) + array( 'unknown' => 'never' );
			return $out;
		}
		$url = GuardNgin_Places::url( $page );
		$r   = $t::get( $url );
		$r   = $r['code'] >= 500 && GuardNgin_Job::more( 8 ) ? $t::get( $url ) : $r; // lane 155: it can have been a single moment.
		if ( ! $r['code'] ) {
			$out[] = $t::item( 'forms-page-' . $id, 'info', $name . ': its page could not be read', $url . ' ' . $t::answer( $r ) . '.' . self::AGAIN ) + array( 'unknown' => 'try' );
			return $out;
		}
		$bad   = 200 === $r['code'] ? self::page_problem( $r['body'] ) : 'the page ' . $t::answer( $r );
		$out[] = $t::item( 'forms-page-' . $id, $bad ? 'ask' : 'ok', $name . ( $bad ? ': ' . $bad : ' is on the page, with its script' ), $url );
		return $out;
	}

	/**
	 * Which published page shows which form?
	 *
	 * @return array Form id => page id. Below zero = the number of a part that is shown by conditions, and no text says on which page.
	 *               -1 = a widget.
	 */
	private static function cf7_pages() {
		global $wpdb;
		$out  = array();
		$rows = (array) $wpdb->get_results( "SELECT ID, post_type, post_content FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN (" . GuardNgin_Tools::sql_types( false, true ) . ") AND ( post_content LIKE '%[contact-form-7 %' OR post_content LIKE '%wp:contact-form-7/%' ) ORDER BY post_type = 'page' DESC LIMIT 200" );
		foreach ( GuardNgin_Places::widgets() as $text ) {
			$rows[] = (object) array( 'ID' => 1, 'post_type' => '', 'post_content' => $text );
		}
		foreach ( array_filter( $rows, array( 'GuardNgin_Tools', 'is_ours' ) ) as $p ) {
			preg_match_all( '~\[contact-form-7[^\]]*?\bid=["\']?([0-9a-f]+)|wp:contact-form-7/[^{]*\{[^}]*"(?:id|hash)":"?([0-9a-f]+)~i', $p->post_content, $m );
			foreach ( array_filter( array_merge( $m[1], $m[2] ) ) as $id ) {
				$form = function_exists( 'wpcf7_get_contact_form_by_hash' ) ? wpcf7_get_contact_form_by_hash( $id ) : null;
				$form = $form ? $form : ( ctype_digit( $id ) ? wpcf7_contact_form( (int) $id ) : null );
				if ( $form && ( ! isset( $out[ $form->id() ] ) || $out[ $form->id() ] < 0 ) ) {
					// lane pictures-late: nobody can open the library of a page builder. Only what is saved there and named nowhere is on no
					// page. The other parts are shown by conditions, and in doubt the page is looked for.
					$page = in_array( $p->post_type, GuardNgin_Tools::NAMED, true ) ? GuardNgin_Places::used( (int) $p->ID ) : ( $p->post_type && GuardNgin_Tools::is_seen( $p->post_type ) ? (int) $p->ID : 0 );
					if ( $page || ( null !== $page && ! isset( $out[ $form->id() ] ) ) ) {
						$out[ $form->id() ] = $page ? $page : -1 * (int) $p->ID;
					}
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
		if ( ! preg_match( '~\bclass\s*=\s*(?:["\'][^"\']*)?wpcf7-form~i', $html ) ) {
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
	 * @param bool       $failed       Did the last test fail? Then it does not wait for a month.
	 * @return bool
	 */
	public static function due( $timed, $on, $integrations, $last, $now, $failed = false ) {
		return $timed && $on && ! $integrations && ( empty( $last['time'] ) || $last['time'] < $now - ( $failed ? self::AFTER_FAILURE : self::EVERY * DAY_IN_SECONDS ) );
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
		$list = $also ? 'The entry also goes to: ' . $t::join( self::titles( $also ) ) . '.' : '';
		if ( GuardNgin_Site::readonly() ) {
			return $t::item( $id, 'info', $name . ': not tested', trim( 'This is a read-only run. ' . $list ) ) + array( 'unknown' => 'never' );
		}
		$why = self::refuse( $form );
		if ( $why ) {
			return $t::item( $id, $why[0], $name . ': not tested', $why[1] . ( 'try' === $why[2] ? self::AGAIN : '' ) ) + array( 'unknown' => $why[2] ); // lane 155
		}
		$last   = self::last( $form->id() );
		$state  = self::state( $form, $also );
		$failed = $last && 'ask' === $last['item']['status'];
		$waits  = self::waits( $form, $also );
		$auto   = GuardNgin_Settings::get( 'form_test' ) && ( ! $also || $state['on'] ) && ! $waits;
		// After a failed test also the hourly look of the timer sends one, so the point goes away by itself soon after the repair.
		if ( ! $waits && ! ( self::is_plain( $form, $also ) && ! empty( $state['off'] ) ) && self::due( GuardNgin_Runner::$timed || ( $failed && GuardNgin_Again::$now && wp_doing_cron() ), (bool) GuardNgin_Settings::get( 'form_test' ), $state['on'] ? array() : $also, $last, time(), $failed ) ) {
			return self::submit( $form, $page ) + self::buttons( $form, $also );
		}
		$button = self::buttons( $form, $also );
		if ( $state['why'] && ( ! $last || $last['time'] < $state['time'] ) ) {
			return $t::item( $id, 'ask', $name . ': the automatic test was switched off', $state['why'] . ' Send a test by hand. When it works, it can be switched on again if the add-on allows it.' ) + $button;
		}
		$next = self::forwarding( $also, $form->id() ) ? ' So it is never sent by itself. Click only when a test entry there is no problem.' : ' So it is not sent by itself. Send one by hand first. When it works, a switch for the automatic test appears here.';
		// A good test says nothing about an add-on that came later, and the timer does not test this form any more.
		if ( $last && 'ask' !== $last['item']['status'] && isset( $last['also'] ) && array_diff( $also, $last['also'] ) && ! $state['on'] && GuardNgin_Settings::get( 'form_test' ) ) {
			return $t::item( $id, 'ask', $name . ': the automatic test stopped and waits for a click', 'New since the test of ' . wp_date( 'Y-m-d H:i', $last['time'] ) . '. ' . $list . $next ) + $button;
		}
		if ( $last && $last['time'] > time() - self::SHOW * DAY_IN_SECONDS ) {
			$item           = $last['item'];
			$item['detail'] = 'Test of ' . wp_date( 'Y-m-d H:i', $last['time'] ) . '. ' . $item['detail'] . ( $failed && $auto ? ' GuardNgin tests this form again every day until it works.' : '' );
			return $item + $button;
		}
		if ( ! empty( $state['off'] ) ) {
			return $t::item( $id, 'info', $name . ': not tested', 'A person switched off the automatic test of this form.' ) + array( 'unknown' => 'never' ) + $button;
		}
		if ( $also && ! $state['on'] ) {
			return $t::item( $id, 'ask', $name . ': the test waits for a click', $list . $next ) + $button;
		}
		if ( $waits ) {
			// Our team knows whom to tell before the first one. Nobody else has to do anything.
			return $t::item( $id, 'ask', $name . ': the automatic test waits for one click', 'After one click at one form GuardNgin tests all forms of Divi on this website once a month by itself. The email of a test never goes to your mailbox for real questions.' ) + array( 'who' => 'team' ) + $button;
		}
		return $t::item( $id, 'info', $name . ': not tested yet', GuardNgin_Settings::get( 'form_test' ) ? 'The next automatic check sends a test. Or send it now.' : 'The automatic test is off.' ) + array( 'unknown' => 'never' ) + $button;
	}

	/**
	 * Is this a form of Divi that has no add-on of a stranger? One with such an add-on has its own click, like every form.
	 *
	 * @param WPCF7_ContactForm|GuardNgin_Divitest $form Form.
	 * @param array                                $also Its add-ons.
	 * @return bool
	 */
	private static function is_plain( $form, $also ) {
		return $form instanceof GuardNgin_Divitest && ( ! $also || self::only_ours( $also, $form->id() ) );
	}

	/**
	 * Does the automatic test of this form wait for the first click on this website? The test of Divi forms is new, so a person
	 * is there when it runs on a website for the first time. One click is enough for all forms of Divi.
	 *
	 * @param WPCF7_ContactForm|GuardNgin_Divitest $form Form.
	 * @param array                                $also Its add-ons.
	 * @return bool
	 */
	private static function waits( $form, $also ) {
		$all = (array) GuardNgin_Lock::fresh( self::AUTO, array() );
		return GuardNgin_Settings::get( 'form_test' ) && empty( $all[ self::DIVI ] ) && self::is_plain( $form, $also );
	}

	/**
	 * What the dashboard may offer: a test by hand, and the switch for the automatic test.
	 *
	 * The switch exists only for a form with an add-on, after a test of this same form worked, and only when all its
	 * add-ons are known to be quiet. For a form of Divi it is there from the first click on, see waits().
	 *
	 * @param WPCF7_ContactForm|GuardNgin_Divitest $form Form.
	 * @param array                                $also Its add-ons.
	 * @return array form, auto (on or off, missing = no switch), every (one more button, which tests it now and allows the automatic test).
	 */
	private static function buttons( $form, $also ) {
		$out = array( 'form' => $form->id() );
		if ( self::waits( $form, $also ) ) {
			return $out + array( 'every' => true );
		}
		if ( self::is_plain( $form, $also ) ) {
			return $out + ( GuardNgin_Settings::get( 'form_test' ) ? array( 'auto' => empty( self::state( $form, $also )['off'] ) ? 'on' : 'off' ) : array() );
		}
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
	 * What a person must know before a test by hand.
	 *
	 * @param array $also Add-ons of the form.
	 * @return string
	 */
	private static function question( $also ) {
		$text = 'This sends one test entry. ' . ( GuardNgin_Settings::get( 'test_email' ) ? 'The email goes to the address for tests, not to your mailbox for real questions.' : 'Its email is not sent to anybody.' );
		$who  = array();
		foreach ( $also as $name ) {
			$who[] = 'theme' === $name ? 'the code of the theme' : ( 'other code' === $name ? 'other code on this website' : 'the add-on ' . self::title( $name ) );
		}
		if ( $who ) {
			$last  = array_pop( $who );
			$text .= ' ' . ucfirst( $who ? implode( ', ', $who ) . ' and ' . $last : $last ) . ' may still save it or send ' . ( $who ? 'their' : 'its' ) . ' own email.';
		}
		return $text;
	}

	/**
	 * The question before a test by hand of this form, with its add-ons of this moment.
	 *
	 * @param int  $id    Form.
	 * @param bool $every Is it also the click for the automatic test?
	 * @return string
	 */
	public static function warning( $id, $every = false ) {
		if ( $id >= GuardNgin_Divitest::FIRST ) {
			$form = self::find( $id )[0];
		} else {
			$form = class_exists( 'WPCF7_ContactForm' ) ? wpcf7_contact_form( $id ) : null;
		}
		$also = $form ? self::integrations( $form ) : array();
		return $form ? self::question( $also ) . ( $every && self::waits( $form, $also ) ? ' From now on GuardNgin tests all forms of Divi on this website once a month by itself.' : '' ) : '';
	}

	/**
	 * Main file of an active plugin.
	 *
	 * @param string $name Folder, or the file of a plugin without one.
	 * @return string Path, empty when it is not active.
	 */
	private static function main_file( $name ) {
		foreach ( self::active() as $file ) {
			if ( strtok( (string) $file, '/' ) === $name ) {
				return WP_PLUGIN_DIR . '/' . $file;
			}
		}
		return '';
	}

	/**
	 * Name of an add-on as the dashboard of WordPress shows it.
	 *
	 * @param string $name Folder.
	 * @return string
	 */
	private static function title( $name ) {
		if ( 'form-vault' === $name && GuardNgin_Vault_Link::inside() ) {
			return 'Form Vault'; // Then it is not in the list of plugins.
		}
		$file = self::main_file( $name );
		$head = GuardNgin_Sight::data( $file, array( 'name' => 'Plugin Name' ) );
		return empty( $head['name'] ) ? $name : wp_strip_all_tags( $head['name'] );
	}

	/**
	 * Names of several add-ons.
	 *
	 * @param array $names Folders.
	 * @return array
	 */
	private static function titles( $names ) {
		return array_map( array( __CLASS__, 'title' ), array_values( $names ) );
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
		if ( ! empty( $one['off'] ) ) {
			return array( 'on' => false, 'why' => '', 'time' => $one['time'], 'off' => true );
		}
		if ( self::only_ours( $also, $form->id() ) ) {
			return array( 'on' => true, 'why' => '', 'time' => 0 );
		}
		if ( ! $one || ! empty( $one['why'] ) || ! $also ) {
			return array( 'on' => false, 'why' => $one && $also && ! empty( $one['why'] ) ? $one['why'] : '', 'time' => $one ? $one['time'] : 0 );
		}
		// Some add-ons connect only on some pages, so a missing one is gone only when its plugin is not active any more.
		$new  = array_diff( $also, $one['also'] );
		$gone = array_diff( $one['also'], $also, array_map( 'dirname', self::active() ) );
		$away = self::forwarding( $also, $form->id() );
		$why  = '';
		if ( $away ) {
			$why = 'It is not certain that the add-on keeps quiet: ' . implode( ', ', self::titles( $away ) ) . '.';
		} elseif ( $new || $gone ) {
			$why = 'The add-ons of the form changed.' . ( $new ? ' New: ' . implode( ', ', self::titles( $new ) ) . '.' : '' ) . ( $gone ? ' Gone: ' . implode( ', ', self::titles( $gone ) ) . '.' : '' );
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
	 * Is Form Vault the only add-on of this form, and is it quiet? It is ours and marks a test as one, so nobody has to allow it.
	 *
	 * @param array $also Add-ons.
	 * @param int   $id   Form.
	 * @return bool
	 */
	private static function only_ours( $also, $id ) {
		return $also && ! array_diff( $also, self::OURS ) && ! self::forwarding( $also, $id );
	}

	/**
	 * Switch the automatic test of a form with add-ons on or off, after a click.
	 *
	 * @param int  $id Form.
	 * @param bool $on On or off.
	 * @return array|null Item, null when this form has no such switch.
	 */
	public static function automate( $id, $on ) {
		list( $form, $page ) = self::find( $id );
		if ( ! $form || GuardNgin_Site::readonly() ) {
			return null;
		}
		$also = self::integrations( $form );
		if ( ! array_intersect_key( self::buttons( $form, $also ), array( 'auto' => 1, 'every' => 1 ) ) ) {
			return null;
		}
		$all  = (array) GuardNgin_Lock::fresh( self::AUTO, array() );
		$seen = isset( $all[ $id ]['seen'] ) ? $all[ $id ]['seen'] : array();
		unset( $all[ $id ] );
		if ( self::is_plain( $form, $also ) || self::only_ours( $also, $id ) ) {
			// On without a click, so only "off" has to be remembered. And the first click for the forms of Divi.
			$all += $on ? ( self::is_plain( $form, $also ) ? array( self::DIVI => array( 'time' => time() ) ) : array() ) : array( $id => array( 'off' => true, 'time' => time() ) );
		} elseif ( $on ) {
			// Also what the timer saw and this page does not see. The person has read about it.
			$all[ $id ] = array( 'sum' => self::sum( $form ), 'also' => array_values( array_unique( array_merge( $also, $seen ) ) ), 'time' => time() );
		}
		update_option( self::AUTO, $all, false );
		return self::test( $form, $page );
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
		list( $form, $page ) = self::find( $id );
		if ( ! $form || GuardNgin_Site::readonly() ) {
			return null;
		}
		$why = self::refuse( $form );
		if ( $why ) {
			return GuardNgin_Tools::item( 'forms-test-' . $id, $why[0], 'Form "' . $form->title() . '": not tested', $why[1] ) + array( 'unknown' => $why[2] );
		}
		return self::submit( $form, $page ) + self::buttons( $form, self::integrations( $form ) );
	}

	/**
	 * The address in the fields of a test. Without a test address one that cannot exist: the email is held anyway.
	 *
	 * @return string
	 */
	private static function address() {
		$ours = GuardNgin_Settings::get( 'test_email' );
		return $ours ? $ours : GuardNgin_Formtest::NOWHERE;
	}

	/**
	 * Reasons why this form cannot be tested at all.
	 *
	 * @param WPCF7_ContactForm|GuardNgin_Divitest $form Form.
	 * @return array|null Status, reason, unknown ("try" = a later look can answer it), and a word for reasons that many forms share.
	 */
	private static function refuse( $form ) {
		$safe = self::safe();
		if ( $safe ) {
			return array( 'ask', $safe, 'never', '' );
		}
		if ( $form instanceof GuardNgin_Divitest ) {
			$why = $form->refuse();
			if ( $why ) {
				return $why;
			}
		} else {
			$fields = self::fields( $form->scan_form_tags(), self::address() );
			if ( is_string( $fields ) ) {
				return array( 'info', $fields . ' A person must test it.', 'never', '' );
			}
		}
		$late = self::mails_later( $form );
		return $late ? array( 'info', implode( ', ', self::titles( $late ) ) . ' can send an email of its own later, when the test is over: its code has a timer and an email, or cannot be read. GuardNgin cannot stop that email, so you could get it. Please test this form yourself: fill it in once, and look if the email arrives.', 'never', '' ) : null;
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
	 * Send one test through the form, as a visitor. The email goes to the test address only. Without that address it is
	 * made and then held.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int               $page Page with the form.
	 * @return array
	 */
	private static function submit( $form, $page ) {
		$t    = 'GuardNgin_Tools';
		$id   = 'forms-test-' . $form->id();
		$name = 'Form "' . $form->title() . '"';
		$divi = $form instanceof GuardNgin_Divitest;
		$sum  = self::sum( $form );
		$also = self::integrations( $form );
		// Written before the test: when PHP stops half-way, the form is not sent a second time.
		self::keep( $form->id(), $t::item( $id, 'ask', $name . ': the test did not finish', 'The server did not answer in time. Send the test again.' ) );
		$start = time();
		$was   = self::mails( $start ); // The email of the form before can be of the same second.
		$sent  = $divi ? $form->send( $also, self::address() ) : self::send_cf7( $form, $page );
		$state = $sent['state'];
		// What was really connected in the page of a visitor counts more than what this request sees.
		$also  = isset( $sent['seen'] ) ? $sent['seen'] : $also;
		if ( 'mail_sent' === $state ) {
			$n = self::mails( $start );
			foreach ( $n as $kind => $count ) {
				$n[ $kind ] = max( 0, $count - $was[ $kind ] );
			}
			// Divi says "thank you" also when the server could not send the email.
			$state = $divi && $n['failed'] && ! $n['sent'] && ! $n['held'] ? 'mail_failed' : $state;
		}
		if ( 'mail_sent' === $state ) {
			if ( $n['held'] && ! GuardNgin_Settings::get( 'test_email' ) ) {
				$item = $t::item( $id, 'info', $name . ': works up to its email, sending was not tested', 'The form took the test and made its email. GuardNgin did not send it, because there is no address for tests. So nobody knows yet whether the server can send. To test that too, put GUARDNGIN_TEST_EMAIL in wp-config.php.' ) + array( 'unknown' => 'never' );
			} elseif ( $n['held'] ) {
				$item = $t::item( $id, 'ask', $name . ': GuardNgin stopped the email of the test', 'Another plugin changed the receiver again, so you could have got it. Visitors are not affected. Please test this form yourself.' );
			} elseif ( $n['sent'] ) {
				$item = $t::item( $id, 'ok', $name . ': test sent', 'Emails: ' . $n['sent'] . ', to the test address. Check that it arrives, and not in Spam.' . ( $divi ? ( $form->pages() > 1 ? ' The same form is on ' . $form->pages() . ' pages.' : '' ) : ' The check against spam was skipped for this test, so that check itself was not tested.' ) );
			} else {
				$item = $t::item( $id, 'ask', $name . ': says "sent", but WordPress sent no email', 'Another plugin may send or stop the email. You may be losing enquiries.' );
			}
		} elseif ( 'validation_failed' === $state ) {
			$item = $t::item( $id, 'info', $name . ': the test was refused by a field', rtrim( $t::join( $sent['more'] ), '.' ) . '. The form itself answers. It needs a value that GuardNgin does not know.' );
		} elseif ( 'others' === $state ) {
			// Seen only in the page of a visitor. It is remembered, so the timer does not try again.
			$also = array_values( array_unique( array_merge( $also, $sent['more'] ) ) );
			$item = $t::item( $id, 'ask', $name . ': the test waits for a click', 'The entry also goes to: ' . $t::join( self::titles( $sent['more'] ) ) . '. So nothing was sent. Click only when a test entry there is no problem.' );
		} elseif ( 'unknown' === $state ) {
			$item = $t::item( $id, 'info', $name . ': not tested', 'The website did not take the test. Nothing was sent to anybody. ' . implode( ' ', $sent['more'] ) ) + array( 'unknown' => 'try' );
		} else {
			$why  = array( 'spam' => 'Another plugin saw the test as spam.', 'mail_failed' => 'The server could not send the email. You are losing enquiries.', 'aborted' => 'Another plugin stopped it.', 'old key' => 'The page has an old key for its form, so the form refuses everybody. A page cache keeps the page for too long. Clear the page cache.' );
			// lane 155: the mailbox for tests can be full as well, and that says nothing about the enquiries.
			$full = 'mail_failed' === $state && self::said( 'mailbox full', $start );
			// lane 155: an error of the website itself is no firewall.
			$url  = $divi ? $form->url() : rest_url( 'contact-form-7/v1/contact-forms/' . $form->id() . '/feedback' );
			$why  = '' === $state && GuardNgin_Breaks::is_itself( (int) $sent['code'], $url ) ? array( '' => 'The website itself broke off when it got the form. That happens to enquiries of visitors too, and then they get lost.' ) : $why;
			$why  = ( $full ? array( 'mail_failed' => 'The mailbox for tests is full, so it did not take the email. That says nothing about the enquiries: they go to another mailbox. Delete old emails in the mailbox for tests, then send the test again.' ) : array() ) + $why;
			$item = $t::item( $id, 'ask', $name . ': the test failed (' . ( $state ? $state : $sent['code'] ) . ')', isset( $why[ $state ] ) ? $why[ $state ] : 'The server did not accept the form. A firewall may block it for visitors too.' );
		}
		return self::keep( $form->id(), GuardNgin_Vault_Work::tested( $item, $divi ? $sent['vault'] : $form->id(), $start, $state, ! empty( $n['held'] ) ), $sum, $also );
	}

	/**
	 * lane 155. Is this the reason why the email of the test was refused?
	 *
	 * @param string $why   See GuardNgin_Maillog::why().
	 * @param int    $start From this second on.
	 * @return bool
	 */
	private static function said( $why, $start ) {
		foreach ( (array) GuardNgin_Lock::fresh( GuardNgin_Maillog::OPTION, array() ) as $l ) {
			if ( $l['time'] >= $start && "failed ($why)" === $l['result'] && 0 === strpos( $l['subject'], '[' . GuardNgin_Formtest::WORD ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The emails of tests in the log.
	 *
	 * @param int $start From this second on.
	 * @return array sent, held and failed => how many.
	 */
	private static function mails( $start ) {
		$n = array( 'sent' => 0, 'held' => 0, 'failed' => 0 );
		foreach ( (array) GuardNgin_Lock::fresh( GuardNgin_Maillog::OPTION, array() ) as $l ) {
			$kind = strtok( (string) $l['result'], ' ' );
			if ( $l['time'] >= $start && isset( $n[ $kind ] ) && 0 === strpos( $l['subject'], '[' . GuardNgin_Formtest::WORD ) ) {
				++$n[ $kind ];
			}
		}
		return $n;
	}

	/**
	 * Send the test through a form of Contact Form 7.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @param int|null          $page Page with the form, 0 = the home page, null = not known.
	 * @return array state, code, more (fields that refused it).
	 */
	private static function send_cf7( $form, $page ) {
		$fields = self::fields( $form->scan_form_tags(), self::address() ) + array(
			'_wpcf7'                => $form->id(),
			'_wpcf7_version'        => defined( 'WPCF7_VERSION' ) ? WPCF7_VERSION : '',
			'_wpcf7_locale'         => $form->locale(),
			'_wpcf7_unit_tag'       => 'wpcf7-f' . $form->id() . ( $page ? '-p' . $page : '' ) . '-o1',
			'_wpcf7_container_post' => (int) $page,
			// The form may have no text field. When the secret cannot be read, the word still marks the test.
			GuardNgin_Formtest::SPARE => GuardNgin_Formtest::WORD,
			GuardNgin_Formtest::FIELD => GuardNgin_Formtest::open(),
		);
		$r = self::post( rest_url( 'contact-form-7/v1/contact-forms/' . $form->id() . '/feedback' ), $fields, GuardNgin_Places::url( $page ) );
		if ( ! is_wp_error( $r ) ) {
			GuardNgin_Formtest::close();
		}
		$a = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		return array(
			'state' => isset( $a['status'] ) ? (string) $a['status'] : '',
			'code'  => is_wp_error( $r ) ? 'no answer' : wp_remote_retrieve_response_code( $r ),
			'more'  => wp_list_pluck( isset( $a['invalid_fields'] ) ? (array) $a['invalid_fields'] : array(), 'field' ),
		);
	}

	/**
	 * Everything besides the email that gets the entry of a form: a database, a CRM, a webhook.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @return array Names.
	 */
	private static function integrations( $form ) {
		$out  = array_map( 'strval', array_keys( self::places( $form ) ) );
		$last = $form instanceof GuardNgin_Divitest ? self::last( $form->id() ) : null;
		foreach ( isset( $last['also'] ) ? $last['also'] : array() as $name ) {
			// Seen in the page of a visitor, and not from here.
			if ( ! in_array( $name, $out, true ) && ( in_array( $name, array( 'theme', 'other code' ), true ) || self::main_file( $name ) ) ) {
				$out[] = $name;
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * Names of everything that is connected to these hooks at this moment.
	 *
	 * @param array $hooks Hooks.
	 * @return array
	 */
	public static function connected( $hooks ) {
		return array_map( 'strval', array_keys( self::hooked( $hooks ) ) );
	}

	/**
	 * The same, with the place of the code.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @return array Name => folders and files. Without one: a service of Contact Form 7 itself.
	 */
	private static function places( $form ) {
		if ( $form instanceof GuardNgin_Divitest ) {
			return self::hooked( GuardNgin_Divitest::HOOKS );
		}
		$out   = self::hooked( self::HOOKS );
		$names = self::storing( self::active() );
		// It connects its hook only on some pages.
		if ( self::main_file( 'wpcf7-redirect' ) ) {
			$names[] = 'wpcf7-redirect';
		}
		if ( class_exists( 'Flamingo_Inbound_Message' ) ) {
			$names[] = 'flamingo';
		}
		foreach ( $names as $name ) {
			$out[ $name ][] = WP_PLUGIN_DIR . '/' . $name;
		}
		foreach ( array( 'sendinblue', 'constant_contact' ) as $service ) {
			$set = $form->prop( $service );
			if ( ! empty( $set['enable_contact_list'] ) || ! empty( $set['enable_transactional_email'] ) ) {
				$out[ $service ] = array();
			}
		}
		return array_map( 'array_unique', $out );
	}

	/**
	 * Everything that is connected to these hooks, with the place of its code.
	 *
	 * @param array $hooks Hooks.
	 * @return array Name => folders and files.
	 */
	private static function hooked( $hooks ) {
		$out = array();
		foreach ( $hooks as $hook ) {
			foreach ( isset( $GLOBALS['wp_filter'][ $hook ] ) ? $GLOBALS['wp_filter'][ $hook ]->callbacks : array() as $list ) {
				foreach ( $list as $one ) {
					$file = wp_normalize_path( self::file_of( $one['function'] ) );
					$name = self::owner( $file );
					if ( '' === $name ) {
						continue;
					}
					if ( ! in_array( $name, array( 'theme', 'other code' ), true ) ) {
						$out[ $name ][] = GuardNgin_Vault_Link::holds( $file ) ? GuardNgin_Vault_Link::inside() : WP_PLUGIN_DIR . '/' . $name;
					}
					if ( 'theme' === $name && preg_match( '~^.*?/themes/[^/]+(?=/)~', $file, $m ) ) {
						$out[ $name ][] = $m[0];
					}
					if ( 'other code' === $name || false !== strpos( $file, "eval()'d code" ) ) {
						$out[ $name ][] = $file;
					}
				}
			}
		}
		return array_map( 'array_unique', $out );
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
	 * Which of these add-ons are not known to be quiet for this form?
	 *
	 * @param array $also Names from integrations().
	 * @param int   $id   Form.
	 * @return array Names, with the reason when there is one.
	 */
	private static function forwarding( $also, $id ) {
		$out = array();
		foreach ( $also as $name ) {
			$why = isset( self::QUIET[ $name ] ) ? call_user_func( array( __CLASS__, self::QUIET[ $name ] ), $id, $name ) : null;
			if ( '' !== $why ) {
				$out[] = $name . ( $why ? ' (' . $why . ')' : '' );
			}
		}
		return $out;
	}

	/**
	 * Does "Redirection for Contact Form 7" do anything else after this form than a redirect or a thank-you popup?
	 *
	 * Versions 1.x keep the settings on the form (_wpcf7_redirect_*), with one script field. Since 2.x every action is a
	 * post (wpcf7r_action) with wpcf7_id and action_type. After an update both can be there, so both are read. An action
	 * that is switched off counts too: one click brings it back.
	 *
	 * @param int $id Form.
	 * @return string What else, or why it cannot be read. Empty = quiet.
	 */
	private static function redirect_does( $id ) {
		global $wpdb;
		$file = self::main_file( 'wpcf7-redirect' );
		$head = GuardNgin_Sight::data( $file, array( 'version' => 'Version' ) );
		if ( ! isset( $head['version'] ) || ! in_array( (int) $head['version'], self::REDIRECT_VERSIONS, true ) ) {
			return 'unknown version';
		}
		$kinds = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT COALESCE( k.meta_value, '' ) FROM $wpdb->posts p JOIN $wpdb->postmeta f ON f.post_id = p.ID AND f.meta_key = 'wpcf7_id' AND f.meta_value = %s LEFT JOIN $wpdb->postmeta k ON k.post_id = p.ID AND k.meta_key = 'action_type' WHERE p.post_type = 'wpcf7r_action' AND p.post_status <> 'trash'", (string) $id ) );
		$error = $wpdb->last_error;
		$old   = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key LIKE %s", $id, $wpdb->esc_like( '_wpcf7_redirect_' ) . '%' ) );
		if ( $error || $wpdb->last_error || ! is_array( $kinds ) || ! is_array( $old ) ) {
			return 'its settings cannot be read';
		}
		$known = false;
		$else  = array();
		foreach ( $kinds as $kind ) {
			if ( in_array( strtolower( $kind ), self::REDIRECT, true ) ) {
				$known = true;
			} else {
				$else[] = $kind ? $kind : 'unknown action';
			}
		}
		foreach ( $old as $row ) {
			$field = substr( $row->meta_key, strlen( '_wpcf7_redirect_' ) );
			if ( in_array( trim( (string) $row->meta_value ), array( '', '0' ), true ) ) {
				continue;
			}
			if ( ! in_array( $field, self::REDIRECT_OLD, true ) ) {
				$else[] = $field;
			} elseif ( in_array( $field, array( 'page_id', 'external_url' ), true ) ) {
				$known = true;
			}
		}
		return $else ? implode( ', ', array_unique( $else ) ) : ( $known ? '' : 'no redirect found for this form' );
	}

	/**
	 * Does Form Vault do anything else with a test than keep it in its own list? Version 2 marks it as a test: no lead, no
	 * event for Google, no email, and it is deleted by itself. Only its hook for tests is left, for code of others.
	 *
	 * @param int    $id   Form. Not used: it does the same with every form.
	 * @param string $name Folder.
	 * @return string What else, or why it cannot be read. Empty = quiet.
	 */
	private static function vault_does( $id, $name ) {
		if ( 2 !== (int) GuardNgin_Vault_Link::version( self::main_file( $name ) ) ) {
			return 'unknown version';
		}
		return GuardNgin_Vault_Link::shares_tests() ? 'other code does something with its tests' : '';
	}

	/**
	 * Add-ons of this form that can send an email later, in another request. There GuardNgin does not see any more that
	 * it was a test, so it could not stop the email.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 * @return array Names.
	 */
	private static function mails_later( $form ) {
		$out = array();
		foreach ( self::places( $form ) as $name => $paths ) {
			if ( self::timer_and_mail( $paths ) ) {
				$out[] = (string) $name;
			}
		}
		return $out;
	}

	/**
	 * Does this code have both, a job for later and an email? Code that cannot be read counts as yes.
	 *
	 * @param array $paths Folders and files.
	 * @return bool
	 */
	public static function timer_and_mail( $paths ) {
		static $known = array();
		$key = implode( '|', $paths );
		if ( isset( $known[ $key ] ) ) {
			return $known[ $key ];
		}
		$known[ $key ] = true;
		$timer         = false;
		$mail          = false;
		$n             = 0;
		foreach ( $paths as $path ) {
			if ( GuardNgin_Sight::is_dir( $path ) && GuardNgin_Sight::readable( $path ) ) {
				$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) );
			} elseif ( GuardNgin_Sight::is_file( $path ) ) {
				$files = array( new SplFileInfo( $path ) );
			} elseif ( 0 === strpos( $path, WP_PLUGIN_DIR . '/' ) && GuardNgin_Sight::gone( $path ) && false === strpos( $path, "eval()'d code" ) ) {
				continue; // Still in the list of active plugins, but deleted: it does nothing.
			} else {
				return true;
			}
			try {
				foreach ( $files as $f ) {
					if ( ! preg_match( '~\.(php|inc|phtml)$~i', $f->getFilename() ) ) {
						continue;
					}
					$code = ++$n <= 5000 && GuardNgin_Sight::readable( $f->getPathname() ) ? GuardNgin_Sight::text( $f->getPathname() ) : false;
					if ( false === $code ) {
						return true;
					}
					$timer = $timer || preg_match( '~wp_schedule_|as_enqueue_|as_schedule_~i', $code );
					$mail  = $mail || preg_match( '~wp_mail|PHPMailer|(?<![\w>:$-])mail\s*\(~i', self::without_filters( $code ) );
					if ( $timer && $mail ) {
						return true;
					}
				}
			} catch ( UnexpectedValueException $e ) {
				return true; // A folder inside that cannot be opened.
			}
		}
		$known[ $key ] = false;
		return false;
	}

	/**
	 * lane vault-files. Code without the name of the filter wp_mail. It changes an email that somebody else sends, and sends none.
	 *
	 * Only as PHP reads it: 'wp_mail' is all of the first argument, and the function is the one of WordPress, not a method with its name.
	 * The name at every other place stays, also in a comment.
	 *
	 * @param string $code PHP file.
	 * @return string The same code when it is very large, or when PHP cannot read it here: then the name counts.
	 */
	private static function without_filters( $code ) {
		if ( ! preg_match( '~([\'"])wp_mail\1~', $code ) || strlen( $code ) > MB_IN_BYTES || ! function_exists( 'token_get_all' ) ) {
			return $code;
		}
		$out  = array();
		$real = array( array( 0, '', 0 ), array( 0, '', 0 ), array( 0, '', 0 ), array( 0, '', 0 ) ); // Kind, word and place, without spaces and comments.
		foreach ( token_get_all( $code ) as $n => $one ) {
			$out[ $n ] = is_array( $one ) ? $one[1] : $one;
			if ( ! is_array( $one ) || ! in_array( $one[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$real[] = array( is_array( $one ) ? $one[0] : 0, $out[ $n ], $n );
			}
		}
		for ( $k = count( $real ) - 2; $k > 5; $k-- ) {
			if ( ! in_array( $real[ $k ][1], array( "'wp_mail'", '"wp_mail"' ), true ) || ! in_array( $real[ $k + 1 ][1], array( ',', ')' ), true ) || '(' !== $real[ $k - 1 ][1] ) {
				continue;
			}
			$from = $real[ $k - 3 ];
			// Below PHP 8 a name such as \add_filter or Mine\add_filter comes in parts.
			$own = in_array( $from[1], array( '->', '?->', '::' ), true ) || T_NEW === $from[0] || ( '\\' === $from[1] && in_array( $real[ $k - 4 ][0], array( T_STRING, T_NAMESPACE ), true ) );
			if ( ! $own && preg_match( '~^\\\\?(?:(?:add|remove|has)_filter|apply_filters(?:_ref_array)?)$~iD', $real[ $k - 2 ][1] ) ) {
				$out[ $real[ $k ][2] ] = "''";
			}
		}
		return implode( '', $out );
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
		if ( GuardNgin_Vault_Link::holds( $file ) ) {
			return 'form-vault'; // The same add-on, also when it is a part of GuardNgin.
		}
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
			return 'GuardNgin is not active as a plugin, so you would get the email of the test.';
		}
		$f = new ReflectionFunction( 'wp_mail' );
		if ( wp_normalize_path( (string) $f->getFileName() ) !== wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' ) ) {
			return 'Another plugin sends the email in its own way (' . basename( dirname( (string) $f->getFileName() ) ) . '), so you could get the test.';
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
		return GuardNgin_Pace::ask(
			static function ( $seconds ) use ( $url, $b, $body, $from ) {
				return wp_remote_post(
					$url,
					array(
						'timeout'     => $seconds,
						'redirection' => 0,
						'user-agent'  => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
						'headers'     => array( 'Content-Type' => 'multipart/form-data; boundary=' . $b, 'Referer' => $from, 'Accept' => 'application/json, */*;q=0.1' ),
						'body'        => $body . "--$b--\r\n",
					)
				);
			},
			GuardNgin_Job::cap( 30 )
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
		// As a shortcode, and as a block.
		$codes = array(
			'Divi 5 contact form' => array( '<!-- wp:divi/contact-form ' ),
			'WPForms'             => array( '[wpforms ', '<!-- wp:wpforms/form-selector ' ),
			'Gravity Forms'       => array( '[gravityform ', '<!-- wp:gravityforms/form ' ),
			'Ninja Forms'         => array( '[ninja_form ', '[ninja_forms ' ),
			'Fluent Forms'        => array( '[fluentform ', '<!-- wp:fluentfom/guten-block ' ),
			'Forminator'          => array( '[forminator_form ', '<!-- wp:forminator/forms ' ),
			'Formidable'          => array( '[formidable ' ),
		);
		// Elementor keeps its pages in another table. Only its paid version has a form.
		$codes += $t::active( 'elementor-pro/elementor-pro.php' ) ? array( 'Elementor' => array( '"widgetType":"form"' ) ) : array();
		foreach ( $codes as $name => $list ) {
			$like = array_map( static function ( $code ) use ( $wpdb ) {
				return '%' . $wpdb->esc_like( $code ) . '%';
			}, $list );
			$in   = "post_status = 'publish' AND post_type IN (" . $t::sql_types( false, true ) . ')';
			$n    = (int) $wpdb->get_var( $wpdb->prepare( 'Elementor' === $name ? "SELECT COUNT(DISTINCT ID) FROM $wpdb->posts JOIN $wpdb->postmeta ON post_id = ID WHERE $in AND meta_key = '_elementor_data' AND meta_value LIKE %s" : "SELECT COUNT(*) FROM $wpdb->posts WHERE $in AND ( " . implode( ' OR ', array_fill( 0, count( $like ), 'post_content LIKE %s' ) ) . ' )', ...$like ) ); // phpcs:ignore WordPress.DB
			if ( $n ) {
				$out[] = $t::item( 'forms-other-' . sanitize_key( $name ), 'info', $name . ' on ' . $n . ( 1 === $n ? ' page' : ' pages' ) . ': not tested yet by GuardNgin', 'The form test works for Contact Form 7 and for forms of Divi 4. Please test this one yourself: the email of the test comes to your mailbox for real questions.' ) + array( 'unknown' => 'never' );
			}
		}
		if ( ! $out && ! GuardNgin_Divitest::all() && ! ( class_exists( 'WPCF7_ContactForm' ) && WPCF7_ContactForm::find( array( 'posts_per_page' => 1 ) ) ) ) {
			$out[] = $t::item( 'forms-none', 'info', 'No contact form found', 'GuardNgin knows the forms of Contact Form 7, Divi, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Forminator, Formidable and Elementor.' );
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
			return array( $t::item( 'forms-whatsapp', 'info', 'WhatsApp: the home page could not be read' ) + array( 'unknown' => 'try' ) );
		}
		$numbers = self::numbers( $r['body'] );
		$plugin  = $t::active( 'click-to-chat-for-whatsapp/click-to-chat.php' );
		if ( ! $numbers && ! $plugin ) {
			return array( $t::item( 'forms-whatsapp', 'info', 'No WhatsApp button on the home page' ) );
		}
		if ( count( $numbers ) > 1 ) {
			return array( $t::item( 'forms-whatsapp', 'info', 'WhatsApp: ' . count( $numbers ) . ' different numbers', $t::join( $numbers ) . '. Correct when you have several.' ) );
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
