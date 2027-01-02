<?php
/**
 * GuardNgin and Form Vault, the work: move the old enquiries, look back at the emails that failed.
 *
 * Loaded with the checks. No step is ever done in the request of a visitor.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Vault_Work
 */
class GuardNgin_Vault_Work {

	/** Option: result of the look back, see GuardNgin_Vault_Past::finish(). */
	const PAST = GuardNgin_Vault::PAST;

	/**
	 * Forms that Form Vault can save, on this website.
	 *
	 * @return array cf7, divi: is there one? pages: numbers of a page with each kind, as far as there is one.
	 */
	public static function forms() {
		global $wpdb;
		$cf7   = class_exists( 'WPCF7_ContactForm' ) && WPCF7_ContactForm::find( array( 'posts_per_page' => 1 ) );
		$first = static function ( $codes, $library = false ) use ( $wpdb ) {
			$like = array();
			foreach ( $codes as $code ) {
				$like[] = '%' . $wpdb->esc_like( $code ) . '%';
			}
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type IN (" . GuardNgin_Tools::sql_types( false, $library ) . ") AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_type = 'page' DESC LIMIT 1", $like ) ); // phpcs:ignore WordPress.DB
		};
		// lane pictures-late: a form in the library of a page builder counts, but nobody can open it there. The page that shows it can be opened.
		$find  = static function ( $codes ) use ( $first ) {
			$page = $first( $codes );
			$part = $page ? 0 : $first( $codes, true );
			return array( $page || $part, $part ? (int) GuardNgin_Places::used( $part ) : $page );
		};
		list( $is, $divi ) = GuardNgin_Tools::divi() || GuardNgin_Tools::active( 'divi-builder/divi-builder.php' ) ? $find( array( '[et_pb_contact_form ', 'wp:divi/contact-form ' ) ) : array( false, 0 );
		$other             = $cf7 ? $find( array( '[contact-form-7 ', 'wp:contact-form-7/' ) )[1] : 0;
		return array( 'cf7' => (bool) $cf7, 'divi' => $is, 'pages' => array_values( array_unique( array_filter( array( $divi, $other ) ) ) ) );
	}

	/**
	 * Undo of the fixes of this file.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once __DIR__ . '/class-guardngin-plugin-list.php';
		if ( 'vault-install' === $line['fix'] ) {
			return GuardNgin_Vault_Install::undo();
		}
		if ( 'vault-leave' === $line['fix'] ) {
			return GuardNgin_Return_Work::ask( 'vault' ); // lane back.
		}
		if ( 'vault-import' === $line['fix'] ) {
			$old = array_filter( (array) GuardNgin_Vault::state( 'old' ) );
			GuardNgin_Vault::keep( array( 'import' => 0 ) );
			wp_clear_scheduled_hook( GuardNgin_Vault::TIMER );
			$on  = array();
			$bad = array();
			foreach ( $old as $file ) {
				$r = new WP_Error( 'gone', 'It was deleted.' );
				if ( is_file( WP_PLUGIN_DIR . '/' . $file ) ) {
					$r = GuardNgin_Plugin_List::change(
						static function () use ( $file ) {
							return activate_plugin( $file );
						},
						true
					)['r'];
				}
				if ( is_wp_error( $r ) ) {
					$bad[ $file ] = 'The ' . self::names( array( self::name( $file ) ), ' could not be switched on: ' ) . GuardNgin_Text::short( wp_strip_all_tags( $r->get_error_message() ) );
				} else {
					$on[] = self::name( $file );
				}
			}
			GuardNgin_Vault::keep( array( 'old' => array_keys( $bad ) ) );
			$text = $on ? 'The ' . self::names( $on, ' is on again.', ' are on again.' ) : '';
			if ( $bad ) {
				return array( 'ok' => false, 'message' => trim( $text . ' ' . implode( ' ', $bad ) ) );
			}
			return array( 'ok' => true, 'message' => ( $on ? $text : 'Moving has stopped.' ) . ' The enquiries that were copied stay in Form Vault, and nothing was deleted.' );
		}
		// vault-told, vault-partly-told and vault-past-told: the point comes back.
		if ( 'vault-told' === $line['fix'] ) {
			$was = GuardNgin_Vault::unsent( $line['old']['unsent'] );
			$now = GuardNgin_Vault::unsent();
			update_option( GuardNgin_Vault::UNSENT, ( $was['n'] + $now['n'] ) . '|' . $was['first'] . '|' . max( $was['last'], $now['last'] ) . '|' . ( $was['maybe'] + $now['maybe'] ), false );
		} elseif ( 'vault-partly-told' === $line['fix'] ) {
			$was = $line['old'];
			$now = GuardNgin_Vault::partly();
			update_option( GuardNgin_Vault::PARTLY, array( 'n' => $was['n'] + $now['n'], 'first' => $was['first'], 'last' => max( $was['last'], $now['last'] ) ) + $now, false );
		} else {
			update_option( self::PAST, array( 'told' => 0 ) + (array) get_option( self::PAST, array() ), false );
		}
		return array( 'ok' => true, 'message' => 'The point is back.' );
	}

	/**
	 * A person says that these enquiries are known, or that somebody looked at them.
	 *
	 * @param string $which past = those of the look back, partly = those of which another email went out, empty = the others.
	 * @return array ok, message, old, new.
	 */
	public static function told( $which = '' ) {
		if ( 'past' === $which ) {
			update_option( self::PAST, array( 'told' => time() ) + (array) get_option( self::PAST, array() ), false );
			return array( 'ok' => true, 'message' => 'Noted: you know about the old enquiries.', 'old' => array(), 'new' => array() );
		}
		if ( 'partly' === $which ) {
			$old = GuardNgin_Vault::partly();
			update_option( GuardNgin_Vault::PARTLY, array( 'n' => 0, 'first' => 0, 'last' => 0 ) + $old, false ); // The look back still needs their numbers.
			return array( 'ok' => true, 'message' => 'Noted: somebody looked at ' . $old['n'] . '. GuardNgin counts from 0 again.', 'old' => array_diff_key( $old, array( 'ids' => 1 ) ), 'new' => array() );
		}
		$old = (string) get_option( GuardNgin_Vault::UNSENT, '' );
		$was = GuardNgin_Vault::unsent( $old );
		update_option( GuardNgin_Vault::UNSENT, '0|0|0', false );
		return array( 'ok' => true, 'message' => 'Noted: you know about ' . ( $was['n'] + $was['maybe'] ) . '. GuardNgin counts from 0 again.', 'old' => array( 'unsent' => $old ), 'new' => array() );
	}

	/**
	 * The old plugins that are on. More than one is possible.
	 *
	 * @param string[]|null $names Only these ones, null = all that Form Vault can take over.
	 * @return string[] Folder/file.php => name.
	 */
	public static function old_plugins( $names = null ) {
		$out = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$name = self::name( $file );
			if ( '' !== $name && ( null === $names || in_array( $name, $names, true ) ) ) {
				$out[ $file ] = $name;
			}
		}
		return $out;
	}

	/**
	 * Name of an old plugin. The same folders as in Form Vault.
	 *
	 * @param string $file Folder/file.php.
	 * @return string Empty = another plugin.
	 */
	public static function name( $file ) { // Public: lane clean.
		$file = str_replace( '_', '-', strtolower( (string) $file ) );
		if ( 0 === strpos( $file, 'advanced-cf7-db/' ) ) {
			return GuardNgin_Vault_Link::CF7_DB;
		}
		return preg_match( '~contact-form-db-divi|divi-contact-form-db|divi-contact-db|divi-cfdb~', $file ) ? GuardNgin_Vault_Link::DIVI_DB : '';
	}

	/**
	 * Old plugins in a sentence: plugin "A", or plugins "A" and "B".
	 *
	 * @param string[] $names Names.
	 * @param string   $one   What comes behind one.
	 * @param string   $more  What comes behind more than one.
	 * @return string
	 */
	public static function names( $names, $one = '', $more = '' ) {
		$names = array_values( array_unique( $names ) );
		$last  = '"' . array_pop( $names ) . '"';
		return $names ? 'plugins "' . implode( '", "', $names ) . '" and ' . $last . $more : 'plugin ' . $last . $one;
	}

	/**
	 * Are there enquiries of "Advanced CF7 DB" that the look back does not see? It does not read those tables. In Form Vault
	 * it sees them.
	 *
	 * @return bool
	 */
	public static function unseen() {
		global $wpdb;
		$table = $wpdb->prefix . 'cf7_vdata_entry';
		if ( GuardNgin_Vault_Link::took( GuardNgin_Vault_Link::CF7_DB ) || ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB
			return false;
		}
		return null !== $wpdb->get_var( "SELECT 1 FROM $table LIMIT 1" ) || '' !== (string) $wpdb->last_error; // phpcs:ignore WordPress.DB
	}

	/**
	 * The fix: move the old enquiries. It does what fits in this request, the timer does the rest.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function start() {
		if ( ! GuardNgin_Vault_Link::moves() ) {
			return array( 'ok' => false, 'message' => GuardNgin_Vault_Link::needs() );
		}
		// Those that were switched off after an earlier import stay in the list, so Undo knows all of them.
		$old = array_filter(
			(array) GuardNgin_Vault::state( 'old' ),
			static function ( $file ) {
				return $file && is_file( WP_PLUGIN_DIR . '/' . $file );
			}
		);
		GuardNgin_Vault::keep( array( 'import' => 1, 'old' => array_values( $old ) ) );
		return array( 'ok' => true, 'message' => self::move(), 'old' => array(), 'new' => array() );
	}

	/**
	 * Go on with the import. The next piece is planned before the work: when PHP dies, the timer goes on where it stopped.
	 *
	 * @param bool $timer Not after a click: then nobody reads the answer, and History says it.
	 * @return string What happened, for a person.
	 */
	public static function move( $timer = false ) {
		$say = static function ( $ok, $text ) use ( $timer ) {
			if ( $timer ) {
				GuardNgin_Fixes::finish( 'vault-import', $ok, $text );
			}
			return $text;
		};
		wp_clear_scheduled_hook( GuardNgin_Vault::TIMER );
		if ( ! GuardNgin_Vault_Link::moves() ) {
			GuardNgin_Vault::keep( array( 'import' => 0 ) );
			return $say( false, 'Form Vault is off, so nothing more was moved.' );
		}
		wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, GuardNgin_Vault::TIMER );
		do {
			$at = time();
			$s  = GuardNgin_Vault_Link::step();
		} while ( $s['ok'] && $s['running'] && GuardNgin_Job::more() );
		$waits = GuardNgin_Vault_Link::waits( $at ); // The lock of a request that was killed. That is no try.
		if ( ! $s['ok'] && ( $s['readable'] && ! $s['found'] || ( ! $waits && GuardNgin_Vault::state( 'import' ) > 30 ) ) ) {
			wp_clear_scheduled_hook( GuardNgin_Vault::TIMER );
			GuardNgin_Vault::keep( array( 'import' => 0 ) );
			return $say( false, $s['readable'] && ! $s['found'] ? 'No old enquiries were found.' : 'The database did not answer, again and again. Nothing is lost. Try it again later.' );
		}
		if ( ! $s['ok'] || $s['running'] ) {
			GuardNgin_Vault::keep( array( 'import' => $s['ok'] ? 1 : GuardNgin_Vault::state( 'import' ) + ( $waits ? 0 : 1 ) ) );
			return 'Moved so far: ' . GuardNgin_Vault_Link::moved( $s ) . ' of ' . $s['found'] . '. The rest goes on by itself in a few minutes. You can close this page.';
		}
		wp_clear_scheduled_hook( GuardNgin_Vault::TIMER );
		$end = array( 'import' => 0 );
		$old = self::old_plugins( $s['plugins'] );
		if ( ! $s['complete'] ) {
			GuardNgin_Vault::keep( $end );
			$where = $s['plugins'] ? ': what the ' . self::names( $s['plugins'] ) . ' left is still in the database.' : '.';
			return $say( false, 'Moved: ' . $s['moved'] . '. Not possible for ' . $s['left'] . ( $old ? ', so the ' . self::names( $old, ' stays on.', ' stay on.' ) : '. Nothing was deleted' . $where ) );
		}
		if ( $old ) {
			// Written before, so that Undo knows them whatever happens now.
			GuardNgin_Vault::keep( array( 'old' => array_values( array_unique( array_merge( array_filter( (array) GuardNgin_Vault::state( 'old' ) ), array_keys( $old ) ) ) ) ) );
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			require_once __DIR__ . '/class-guardngin-plugin-list.php';
			foreach ( array_keys( $old ) as $file ) {
				$is = GuardNgin_Plugin_List::change(
					static function () use ( $file ) {
						deactivate_plugins( $file, false, false ); // Only on this website, never in the whole network: another one can still need it.
					}
				);
				if ( $is['stop'] ) {
					break; // Somebody has switched GuardNgin off. The ones that are still on are in the sentence below.
				}
			}
		}
		GuardNgin_Vault::keep( $end );
		GuardNgin_Vault::again(); // Now Form Vault has them, so it can mark the ones that were not sent.
		$on  = array_intersect_key( $old, array_flip( array_filter( array_keys( $old ), array( 'GuardNgin_Tools', 'active' ) ) ) );
		$off = array_diff_key( $old, $on );
		return $say( true, 'All ' . $s['moved'] . ' old enquiries are in Form Vault.' . ( $off ? ' The ' . self::names( $off, ' is off. Nothing in it was deleted.', ' are off. Nothing in them was deleted.' ) : '' ) . ( $on ? ' The ' . self::names( $on, ' is still on: switch it off under Plugins.', ' are still on: switch them off under Plugins.' ) : '' ) );
	}

	/**
	 * Add the result in Form Vault to the result of a form test.
	 *
	 * @param array      $item  Item of the test.
	 * @param int|string $form  Number of the form.
	 * @param int        $start Unix time before the test.
	 * @param string     $state Answer of Contact Form 7.
	 * @param bool       $held  Did GuardNgin hold the email?
	 * @return array Item.
	 */
	public static function tested( $item, $form, $start, $state, $held ) {
		$saved = in_array( $state, array( 'mail_sent', 'mail_failed' ), true ) ? GuardNgin_Vault_Link::has_test( $form, $start ) : null;
		if ( null === $saved ) {
			return $item;
		}
		$item['detail'] = 'Saved: ' . ( $saved ? 'yes' : 'no' ) . ', email: ' . ( 'mail_failed' === $state ? 'refused' : ( $held ? 'not tested' : 'accepted' ) ) . '. ' . $item['detail'];
		if ( ! $saved ) {
			$item['status'] = 'ask';
			$item['title'] .= ', but Form Vault did not save it';
			$item['detail'] .= ' When an email gets lost, nobody has this enquiry. Look at Form Vault: is it on, and does its page say that something is wrong?';
		} elseif ( 'mail_failed' === $state ) {
			$item['detail'] = str_replace( 'You are losing enquiries.', 'You get no enquiries by email. They are in Form Vault.', $item['detail'] );
		}
		return $item;
	}

	/** Form Vault was updated and can mark enquiries now: those that waited for it. */
	public static function hand_over() {
		$later = GuardNgin_Vault::state( 'later' );
		if ( $later && GuardNgin_Vault_Link::marks_unsent() && ! GuardNgin_Site::readonly() ) {
			foreach ( $later as $id ) {
				GuardNgin_Vault_Link::unsent( array(), $id );
			}
			GuardNgin_Vault::keep( array( 'later' => array() ) );
		}
	}

	/**
	 * Look back: which saved enquiries had a failed email? See GuardNgin_Vault_Past.
	 *
	 * @param GuardNgin_Job|null $job Keeps the place between two requests.
	 * @return array|null Null = there is more to do.
	 */
	public static function past( $job = null ) {
		return GuardNgin_Vault_Past::look( $job );
	}
}
