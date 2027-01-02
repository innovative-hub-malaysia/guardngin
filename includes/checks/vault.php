<?php
/**
 * Module: Form Vault keeps the enquiries, enquiries that nobody got by email, and how the website sends its email
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Check_Vault
 */
class GuardNgin_Check_Vault {

	/**
	 * The parts of the check, in order: compared first, then counted.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'here', 'past', 'unsent', /* lane 155 */ 'mailbox', 'old', 'way', /* lane sender */ 'sender' );
	}

	/**
	 * lane sender. Do the emails leave as the own domain of the website?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function sender( $job ) {
		// The request that updates GuardNgin can have the class of an older version, or none at all.
		return ! ( class_exists( 'GuardNgin_Sender', false ) && is_callable( array( 'GuardNgin_Sender', 'asleep' ) ) ) || GuardNgin_Sender::asleep() ? array() : GuardNgin_Sender_Look::step( $job );
	}

	/**
	 * lane 155. Is the mailbox full that gets the enquiries?
	 *
	 * @return array
	 */
	public static function mailbox() {
		return GuardNgin_Mail_Why::mailbox();
	}

	/**
	 * Is Form Vault there, and does it save the enquiries?
	 *
	 * @return array
	 */
	public static function here() {
		$t     = 'GuardNgin_Tools';
		$forms = GuardNgin_Vault_Work::forms();
		$need  = $forms['cf7'] || $forms['divi'];
		$away  = GuardNgin_Vault_Link::there() ? null : GuardNgin_Vault_Install::missing( $need );
		if ( null !== $away ) {
			return $away;
		}
		if ( ! GuardNgin_Vault::state( 'trial' ) && ! GuardNgin_Site::readonly() ) {
			// From now on it is the decision of a person when it is not there.
			GuardNgin_Vault::keep( array( 'seen' => 1 ) );
			GuardNgin_Return_Work::seen( 'vault' ); // lane back.
		}
		if ( ! GuardNgin_Vault_Link::answers() ) {
			return array( $t::item( 'vault', 'info', 'Form Vault is on, but its version is old', GuardNgin_Vault_Link::inside() ? GuardNgin_Vault_Link::INSIDE : 'It updates itself. Still the same in a week: update it under Plugins.' ) );
		}
		if ( ! GuardNgin_Vault_Link::loaded() ) {
			// Switched on in this same request.
			return array( $t::item( 'vault', 'ok', 'Form Vault is on', 'The numbers come with the next check.' ) );
		}
		$s     = GuardNgin_Vault_Link::status();
		$names = array( 'divi' => 'Divi', 'cf7' => 'Contact Form 7' );
		$saves = array_intersect_key( $names, array_flip( $s['sources'] ) );
		if ( ! $s['healthy'] ) {
			return array( $t::item( 'vault', 'ask', 'Form Vault does not work: it cannot save enquiries', 'Its table in the database is missing or cannot be read. Open Form Vault in the menu of WordPress: it says what is wrong. Then press "Need help?" and tell us.' ) );
		}
		$miss = array_diff_key( array_intersect_key( $names, array_filter( array( 'cf7' => $forms['cf7'], 'divi' => $forms['divi'] ) ) ), $saves );
		if ( $miss ) {
			return array( $t::item( 'vault', 'ask', 'Form Vault does not save the forms of ' . implode( ' and ', $miss ), 'Open Form Vault in the menu of WordPress: it says what is wrong. Then press "Need help?" and tell us.' ) );
		}
		if ( ! $need && ! $s['leads_30_days'] ) {
			return array( $t::item( 'vault', 'info', 'Form Vault is on, but there is no form that it can keep', 'It keeps the forms of Contact Form 7 and Divi.' ) );
		}
		return array( $t::item( 'vault', 'ok', 'Form Vault keeps the enquiries. In 30 days: ' . $s['leads_30_days'], ( $s['last_lead'] ? 'Last one: ' . wp_date( 'j M Y, H:i', $s['last_lead'] ) . '. ' : 'None yet. ' ) . 'Forms: ' . ( $saves ? implode( ', ', $saves ) : 'none that it knows' ) . '.' ) );
	}

	/**
	 * Enquiries whose email failed. Form Vault counts them, also those of the past. When its version is too old for that,
	 * GuardNgin counts them since both work together.
	 *
	 * @return array
	 */
	public static function unsent() {
		$t = 'GuardNgin_Tools';
		$u = GuardNgin_Vault::unsent();
		GuardNgin_Vault_Work::hand_over();
		$counts = GuardNgin_Vault_Link::counts();
		if ( $counts ) {
			if ( ( $u['n'] || $u['maybe'] ) && ! GuardNgin_Site::readonly() ) {
				update_option( GuardNgin_Vault::UNSENT, '0|0|0', false ); // Form Vault has them. Never two counts.
			}
			$u = array( 'n' => $counts['open'] - $counts['maybe'] ) + $counts;
		}
		$out = array();
		if ( $u['n'] || $u['maybe'] ) {
			$text = 'For ' . $u['maybe'] . ' more the server stopped while it was sending: maybe that email went out. ';
			$text = $u['maybe'] ? ( $u['n'] ? $text : 'The server stopped while it was sending. ' ) : '';
			$new  = $u['n'] ? self::again( $u['last'] ) : '';
			$name = $new ? 'Old enquiries that nobody got by email: ' . $u['n'] . '. ' . $new : 'Enquiries that were saved, but nobody got the email: ' . $u['n'];
			$item = $t::item( 'vault-unsent', 'ask', $u['n'] ? $name : 'Enquiries whose email maybe did not go out: ' . $u['maybe'], self::since( $u ) . $text . ( $counts ? 'Open Form Vault, choose the filter "Not sent by email", answer the people on the list, and press "Done" there.' : self::where( $u['first'] ) ) . ' ' . ( $new ? self::NEWER : self::refused( $u['first'], $u['last'] ) ) ) + GuardNgin_Ignored::exact( array( $u['n'], $u['maybe'], $u['first'], $u['last'] ) );
			$item = $u['n'] && ! $new ? $item : array( 'calm' => true ) + $item;
			$out[] = $counts ? $item : array( 'fix' => 'vault-told', 'confirm' => 'Do you have all of these enquiries now?' ) + $item;
		}
		$p = GuardNgin_Vault::partly();
		if ( $p['n'] ) {
			$out[] = $t::item( 'vault-partly', 'ask', 'An email of ' . $p['n'] . ( 1 === $p['n'] ? ' enquiry' : ' enquiries' ) . ' failed, another one went out', self::since( $p ) . 'One address did not get the email, and another one did. Look at the enquiries of this time in Form Vault, and see if you got them.', 'vault-partly-told' ) + array( 'confirm' => 'Did somebody look at these enquiries?' );
		}
		return $out;
	}

	/**
	 * The first and the last one.
	 *
	 * @param array $u first, last.
	 * @return string
	 */
	private static function since( $u ) {
		return 'Since ' . wp_date( 'j M Y, H:i', $u['first'] ) . ', the last one ' . wp_date( 'j M Y, H:i', $u['last'] ) . '. ';
	}

	/**
	 * The same for the time before GuardNgin. When Form Vault counts, only those that are not in it: the others are in its number.
	 *
	 * What the record of the emails cannot know has a sentence of its own, never one together with "nothing found".
	 *
	 * @param GuardNgin_Job|null $job Keeps the place.
	 * @return array|null Null = there is more to do.
	 */
	public static function past( $job = null ) {
		$t = 'GuardNgin_Tools';
		$p = GuardNgin_Vault_Work::past( $job );
		if ( null === $p ) {
			return null;
		}
		$out  = array_filter( array( self::lost( $p ) ) );
		$many = static function ( $n, $one, $more ) {
			return $n . ( 1 === $n ? " enquiry$one" : " enquiries$more" );
		};
		if ( $p['maybe'] ) {
			$out[] = $t::item( 'vault-maybe', 'info', 'Possibly not sent by email: ' . $p['maybe'], 'An email of this website failed at nearly the same time. The time fits, more is not known. ' . ( 1 === $p['maybe'] ? 'The enquiry is of ' : 'The first enquiry: ' . wp_date( 'j F Y', $p['maybe_first'] ) . '. The last one: ' ) . wp_date( 'j F Y', $p['maybe_last'] ) . '.' );
		}
		$text = 'Nobody can say today if an email of ' . ( 1 === $p['before'] + $p['other'] ? 'it' : 'them' ) . ' failed. There is nothing to do.';
		if ( $p['before'] ) {
			$out[] = $t::item( 'vault-unknown', 'info', 'Not known for ' . $many( $p['before'], '', '' ) . ' from before ' . wp_date( 'j F Y', $p['start'] ) . ': the record of emails starts there', $text ) + array( 'unknown' => 'never' );
		}
		if ( $p['other'] ) {
			$out[] = $t::item( 'vault-uncovered', 'info', 'Not known for ' . $many( $p['other'], '', '' ) . ': the record of emails does not cover their time', $text . self::periods( $p ) ) + array( 'unknown' => 'never' );
		}
		if ( GuardNgin_Vault_Work::unseen() ) {
			return $out;
		}
		$span = '';
		if ( 1 === count( $p['whole'] ) ) {
			$from = wp_date( 'j F Y', $p['whole'][0][0] );
			$to   = wp_date( 'j F Y', $p['whole'][0][1] );
			$span = $p['open'] ? "since $from" : ( $from === $to ? "on $from" : "from $from to $to" );
		}
		if ( $p['clean'] && ! $p['n'] && ! $p['maybe'] ) {
			array_unshift( $out, $t::item( 'vault-past', 'ok', 'No failed email found ' . ( $span ? $span : 'for ' . $many( $p['clean'], '', '' ) ), $many( $p['clean'], ' was', ' were' ) . ' compared with the record of emails.' . ( $span ? '' : self::periods( $p ) ) ) );
		} elseif ( $p['n'] && ! $p['out'] && GuardNgin_Vault_Link::counts() ) {
			array_unshift( $out, $t::item( 'vault-past', 'ok', ( $span ? "The enquiries $span were" : $many( $p['clean'] + $p['n'], ' was', ' were' ) ) . ' compared with the record of failed emails', 'Form Vault has a mark on each one whose email failed.' . ( $span ? '' : self::periods( $p ) ) ) );
		}
		return $out;
	}

	/**
	 * The time that the record of the emails covers.
	 *
	 * @param array $p See GuardNgin_Vault_Past::finish().
	 * @return string Empty = it covers nothing.
	 */
	private static function periods( $p ) {
		$out = array();
		foreach ( array_slice( $p['whole'], -5 ) as $w ) {
			$day   = array_unique( array( wp_date( 'j F Y', $w[0] ), wp_date( 'j F Y', $w[1] ) ) );
			$out[] = implode( ' to ', $day );
		}
		return $out ? ' The record covers' . ( count( $p['whole'] ) > 5 ? ' at last: ' : ': ' ) . implode( ', ', $out ) . '.' : '';
	}

	/**
	 * The ones from before GuardNgin whose email failed.
	 *
	 * @param array $p See GuardNgin_Vault_Past::finish().
	 * @return array|null
	 */
	private static function lost( $p ) {
		$t      = 'GuardNgin_Tools';
		$counts = GuardNgin_Vault_Link::counts();
		if ( ! $p['n'] || ( $counts && ! $p['out'] ) ) {
			return null;
		}
		if ( $counts ) {
			$p = array( 'n' => $p['out'], 'first' => $p['out_first'], 'last' => $p['out_last'] ) + $p;
		}
		$title = $p['n'] . ( 1 === $p['n'] ? ' enquiry of ' : ' enquiries since ' ) . wp_date( 'j F Y', $p['first'] ) . ( 1 === $p['n'] ? ' was' : ' were' ) . ' saved but not sent by email';
		if ( $p['told'] ) {
			return $t::item( 'vault-past', 'info', $title, 'Somebody noted on ' . wp_date( 'j M Y', $p['told'] ) . ' that you have them.' );
		}
		$new  = self::again( $p['last'] );
		$item = $t::item( 'vault-past', 'ask', $title . ( $new ? '. ' . $new : '' ), 'The last one: ' . wp_date( 'j F Y', $p['last'] ) . '. GuardNgin compared the saved enquiries with the record of failed emails. ' . ( $counts ? self::outside() : self::where( 0 ) ) . ' ' . ( $new ? self::NEWER : self::refused( $p['first'], $p['last'] ) ), 'vault-past-told' ) + GuardNgin_Ignored::exact( array( $p['n'], $p['first'], $p['last'] ) ) + array( 'confirm' => 'Do you have all of these enquiries now?' );
		return $new ? array( 'calm' => true ) + $item : $item;
	}

	/** Said when the email works again: these enquiries are something to tell once, and no alarm. */
	const NEWER = 'The newest email of a form went out, so the website can send now.';

	/**
	 * Does the email work again since the newest of these enquiries?
	 *
	 * @param int $last Its time.
	 * @return string For the title. Empty = no, or nobody knows.
	 */
	private static function again( $last ) {
		// lane 155: a test that went out says nothing about the mailbox of the client.
		$since = self::login() || GuardNgin_Mail_Why::is_full() ? 0 : GuardNgin_Way::again( (int) $last );
		return $since ? 'The email works again since ' . wp_date( 'j F Y', $since ) : '';
	}

	/**
	 * Where to read them.
	 *
	 * @param int $since Unix time, 0 = the past.
	 * @return string
	 */
	private static function where( $since ) {
		if ( GuardNgin_Vault_Link::marks_unsent() ) {
			return 'Open Form Vault, choose the filter "Not sent by email", and answer the people on the list.' . ( $since || ! self::waiting() ? '' : ' Move the old enquiries into Form Vault first, see below.' );
		}
		return 'Look for them where the form keeps them, and answer these people.';
	}

	/**
	 * Where to read those that are not in Form Vault.
	 *
	 * @return string
	 */
	private static function outside() {
		return self::waiting() ? 'They are not in Form Vault yet: move the old enquiries first, see below.' : 'They are not in Form Vault. Look for them where the form keeps them, and answer these people.';
	}

	/**
	 * Is it still like that, and why?
	 *
	 * @param int $first Time of the first one.
	 * @param int $last  Time of the last one.
	 * @return string
	 */
	private static function refused( $first, $last ) {
		if ( self::login() ) {
			return 'The email of this website is still refused now: see "Email log".';
		}
		$why = GuardNgin_Mail_Why::text( $first, $last ); // lane 155
		return $why ? $why : 'Send a test email too, see below: does the email work now?';
	}

	/**
	 * Does the mailbox refuse the login now?
	 *
	 * @return bool
	 */
	private static function login() {
		return 'maillog-login' === GuardNgin_Runner::load( 'maillog' )::run()[0]['id'];
	}

	/**
	 * The plugin that kept the enquiries before.
	 *
	 * @return array
	 */
	public static function old() {
		$t   = 'GuardNgin_Tools';
		$W   = 'GuardNgin_Vault_Work';
		$on  = $W::old_plugins();
		$fix = 'vault-import';
		$s   = GuardNgin_Vault_Link::loaded() ? GuardNgin_Vault_Link::import() : array();
		if ( ! $s ) {
			$needs = GuardNgin_Vault_Link::moves() ? 'The numbers come with the next check.' : ( GuardNgin_Vault_Link::there() ? 'Form Vault can take them over. ' . GuardNgin_Vault_Link::needs() : 'Form Vault can take them over when it is on.' );
			return $on ? array( $t::item( 'vault-old', 'info', 'The ' . $W::names( $on, ' keeps the enquiries', ' keep the enquiries' ), $needs ) ) : array();
		}
		$has = $W::old_plugins( $s['plugins'] ); // On, and with enquiries.
		if ( ! $s['readable'] || ( ! $s['found'] && ! $on ) ) {
			return array();
		}
		if ( GuardNgin_Vault::state( 'import' ) ) {
			if ( ! wp_next_scheduled( GuardNgin_Vault::TIMER ) && ! GuardNgin_Site::readonly() ) {
				// PHP died before it could plan the next piece.
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GuardNgin_Vault::TIMER );
			}
			return array( $t::item( 'vault-old', 'info', 'The old enquiries are being moved into Form Vault: ' . GuardNgin_Vault_Link::moved( $s ) . ' of ' . $s['found'], GuardNgin_Vault_Link::goes_on() . ' Nothing is deleted.' ) );
		}
		if ( $s['found'] && $s['done'] && $s['left'] ) {
			$where = $has ? 'These stay in the ' . $W::names( $s['plugins'], '. Press "Need help?" and tell us, and do not delete that plugin.', '. Press "Need help?" and tell us, and do not delete these plugins.' ) : 'These are only in what the ' . $W::names( $s['plugins'] ) . ' left in the database. Press "Need help?" and tell us, and do not delete that.';
			return array( $t::item( 'vault-old', $has ? 'ask' : 'info', 'Old enquiries that could not be moved into Form Vault: ' . $s['left'], 'Moved: ' . $s['moved'] . '. ' . $where, $fix ) );
		}
		if ( $s['running'] && $s['found'] ) {
			// It counts from 0 again when a person starts it a second time, also when all of them are there already.
			return array( $t::item( 'vault-old', 'ask', 'The import of old enquiries is not finished: ' . GuardNgin_Vault_Link::moved( $s ) . ' of ' . $s['found'], 'Somebody started it in Form Vault. When it is not the first time, nothing is missing. ' . self::button( $s['plugins'], $has ), $fix ) );
		}
		if ( ! $s['complete'] && $s['found'] ) {
			return array( $t::item( 'vault-old', 'ask', 'Old enquiries that are not in Form Vault yet: ' . max( 1, $s['found'] - $s['moved'] ), self::button( $s['plugins'], $has ), $fix ) );
		}
		if ( $on ) {
			$why = $has ? 'All ' . ( 1 === count( array_unique( $on ) ) ? 'its' : 'their' ) . ' enquiries are in Form Vault. ' : ( 1 === count( array_unique( $on ) ) ? 'It has no enquiries. ' : 'They have no enquiries. ' );
			return array( $t::item( 'vault-old', 'info', 'The old ' . $W::names( $on, ' is still on', ' are still on' ), $why . ( 1 === count( array_unique( $on ) ) ? 'It is not needed any more: you can switch it off under Plugins.' : 'They are not needed any more: you can switch them off under Plugins.' ) ) );
		}
		return array( $t::item( 'vault-old', 'ok', 'All old enquiries are in Form Vault: ' . $s['moved'], 'The ' . $W::names( $s['plugins'], ' is off.', ' are off.' ) ) );
	}

	/**
	 * What the button does with the old plugins.
	 *
	 * @param string[] $names Those with enquiries.
	 * @param string[] $on    Those of them that are on.
	 * @return string
	 */
	private static function button( $names, $on ) {
		$W = 'GuardNgin_Vault_Work';
		if ( ! $on ) {
			return 'They are from the ' . $W::names( $names, ', which is not on any more.', ', which are not on any more.' ) . ' The button copies them. Nothing is deleted.';
		}
		$one = 1 === count( array_unique( $on ) );
		$off = array_diff( $names, $on ) ? 'the ' . $W::names( $on ) : ( $one ? 'the old plugin' : 'the old plugins' );
		return 'They are in the ' . $W::names( $names ) . '. The button copies them and then switches ' . $off . ' off. Nothing is deleted, and Undo switches ' . ( $one ? 'it' : 'them' ) . ' on again.';
	}

	/**
	 * Are there old enquiries that the button can still move?
	 *
	 * @return bool
	 */
	private static function waiting() {
		$s = GuardNgin_Vault_Link::loaded() ? GuardNgin_Vault_Link::import() : array();
		return $s ? $s['found'] && ! $s['complete'] : (bool) GuardNgin_Vault_Work::old_plugins();
	}

	/**
	 * The point.
	 *
	 * @param array $s     State.
	 * @param array $dns   place: where the mailboxes are ("here", a name, or empty = not known). may: may this server send for
	 *                     the domain (true, false, null = not known)?
	 * @param bool  $login Is the login of the mailbox refused now?
	 * @return array Item.
	 */
	private static function item( $s, $dns, $login = false ) {
		$t    = 'GuardNgin_Tools';
		$day  = $s['tested'] ? wp_date( 'j M Y', $s['tested'] ) : '';
		// Refused or lost, and no email of a form went out since: the next enquiry reaches nobody.
		$lost = ! $login && $s['tested'] && ( ! $s['accepted'] || 'nothing' === $s['said'] ) && ! GuardNgin_Way::again( $s['tested'], false );
		$how  = ' ' . GuardNgin_Way::HOW;
		if ( 'website' !== $s['way'] ) {
			$works = $login ? 'The mailbox refuses its login now, so no email goes out.' : ( $s['tested'] ? ( $s['accepted'] ? 'Its login works: the test of ' . $day . ' was accepted.' : 'The test of ' . $day . ' was refused.' ) : 'Its login was not tested yet.' );
			if ( $s['free'] ) {
				$item = $t::item( 'email-way', 'ask', 'An SMTP plugin was added: ' . $s['way'], 'The website sent its email itself, and a person saw on ' . wp_date( 'j M Y', $s['free'] ) . ' that it arrived. ' . GuardNgin_Way::FREE . ' Ask who added it. Nobody knows why: switch it off, and test again. ' . $works ) + array( 'who' => 'team' );
			} else {
				// A refused login has its own point under "Email log".
				$bad  = ! $login && ( ( $s['tested'] && ! $s['accepted'] ) || in_array( $s['said'], array( 'spam', 'nothing' ), true ) );
				$item = $t::item( 'email-way', $bad ? 'ask' : 'info', 'The website sends its email with ' . $s['way'], $works . ( 'here' === $dns['place'] ? ' It may not be needed: the mailboxes of this domain are on the same server as the website.' : '' ) );
			}
		} elseif ( $s['tested'] && ! $s['accepted'] ) {
			$item = $t::item( 'email-way', 'ask', 'The website cannot send email. The test of ' . $day . ' was refused', 'Ask the hosting company why the server refuses email of this website. It cannot be corrected there: install one SMTP plugin with a mailbox of this domain. Then test again.' . $how );
		} elseif ( 'nothing' === $s['said'] ) {
			$item = $t::item( 'email-way', 'ask', 'The test email of ' . $day . ' did not arrive', 'The server took it, but it got lost. Look at the points about SPF and DKIM under "Email records" first. All good there: ask the hosting company. Then test again.' . $how );
		} elseif ( 'spam' === $s['said'] ) {
			$item = $t::item( 'email-way', 'ask', 'The test email of ' . $day . ' landed in Spam', 'Emails of this website can land in Spam for you too. Correct the points about SPF and DKIM under "Email records", then test again.' . $how );
		} elseif ( 'inbox' === $s['said'] ) {
			$item = $t::item( 'email-way', 'ok', 'The website sends its email itself. Tested on ' . $day . '. ' . GuardNgin_Way::FREE, 'A person saw on ' . wp_date( 'j M Y', $s['said_at'] ) . ' that the test email arrived in the Inbox.' );
		} elseif ( false === $dns['may'] ) {
			$item = $t::item( 'email-way', 'ask', 'The email of this domain is at ' . $dns['place'] . ', and this server may not send for it', 'Emails of the website can land in Spam or get lost. Ask the company that manages the domain to add this server to the SPF record. Not possible: install one SMTP plugin with a mailbox of this domain. Then test it.' . $how );
		} elseif ( $s['tested'] ) {
			$item = $t::item( 'email-way', 'ok', 'The website sends its email itself. Tested on ' . $day . ': the server took the email', 'That does not say that it arrived. Look in the mailbox for tests, and press what you see. Please do not add an SMTP plugin before that.' );
		} else {
			$item = $t::item( 'email-way', 'info', 'The website sends its email itself. Not tested yet', 'Please do not add an SMTP plugin before a test.' . $how . ' Then press what you see in the mailbox.' ) + array( 'unknown' => 'never' );
		}
		if ( 'website' !== $s['way'] && $s['said'] ) {
			$words           = array( 'inbox' => 'the email arrived in the Inbox', 'spam' => 'the email landed in Spam', 'nothing' => 'no email arrived' );
			$item['detail'] .= ' A person looked on ' . wp_date( 'j M Y', $s['said_at'] ) . ': ' . $words[ $s['said'] ] . '.';
		}
		// The answer of a person: not while it is known that no email goes out, or when the question was answered well.
		if ( ! $login && ( $s['accepted'] || ! $s['tested'] ) && 'inbox' !== $s['said'] ) {
			$item['fix']   = 'email-inbox';
			$item['fixes'] = array( 'email-spam', 'email-nothing' );
		}
		$item = $lost && 'ask' === $item['status'] ? array_merge( $item, array( 'now' => true, 'who' => 'you' ) ) : $item;
		return $item + array( 'email' => GuardNgin_Way::report( $s ) );
	}

	/**
	 * How does the website send its email?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function way( $job ) {
		$job->data += array( 'dns' => array(), 'dark' => false );
		$late       = false;
		$ask        = static function ( $name, $type ) use ( $job, &$late ) {
			$field = array( 'MX' => 'target', 'TXT' => 'txt', 'A' => 'ip' )[ $type ];
			$key   = $type . ' ' . $name;
			if ( ! isset( $job->data['dns'][ $key ] ) ) {
				if ( $late || ( $job->data['dns'] && ! GuardNgin_Job::more( 3 ) ) ) {
					// One question can take long. The next request goes on with the answers so far.
					$late = true;
					return array();
				}
				$r = GuardNgin_Sight::aside(
					static function () use ( $name, $type, $field ) {
						return GuardNgin_Sight::dns( $name, $type, $field );
					}
				);
				// What is known without DNS stays in the point, so it says itself that something is missing.
				$job->data['dark']       = $job->data['dark'] || false === $r;
				$job->data['dns'][ $key ] = (array) ( $r ? $r : array() );
			}
			return $job->data['dns'][ $key ];
		};
		$host       = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$dns        = function_exists( 'dns_get_record' ) && preg_match( '~\.[a-z][a-z0-9-]+$~i', $host ) ? GuardNgin_Way::dns( $ask, $host, isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '' ) : array( 'place' => '', 'may' => null );
		return $late ? null : array( ( $job->data['dark'] ? array( 'unknown' => 'try' ) : array() ) + self::item( GuardNgin_Way::state(), $dns, self::login() ) );
	}
}
