<?php
/**
 * The plugin Redirection is replaced without a click. lane 156.
 *
 * In the first check of the timer, and in every later one that finds Redirection at work, GuardNgin takes its redirects over with the same code
 * as the button: every address is asked before anything is switched. After the change up to 200 addresses are compared with the answers from
 * before. All are right: the plugin goes the same day, with a copy, like every other plugin that is not needed, see GuardNgin_Goes.
 *
 * It asks a person when redirects lead to other websites: nobody but a person knows if these names are right. And it leaves everything as it
 * is when a redirect cannot be taken over, when somebody took the change back before, and with an open sign of a break-in.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Redirect_Auto
 */
class GuardNgin_Redirect_Auto {

	/** The point. */
	const ID = 'updates-goes-redirection-on';

	/** After a test that failed the same list is not tried again for so long. */
	const REST = WEEK_IN_SECONDS;

	/**
	 * What happens to Redirection while it is at work? In a check of the timer this begins with it. The caller has the lock.
	 *
	 * @param bool   $timer Is it a check of the timer that may change something?
	 * @param string $alarm What stops every clean-up now, a sentence. Empty = nothing.
	 * @return array|null Item. Null = nothing to say.
	 */
	public static function point( $timer, $alarm ) {
		$m  = 'GuardNgin_Redirect_Move';
		$is = $m::state();
		if ( $is['undoing'] ) {
			$timer && self::undo(); // Somebody pressed Undo, and PHP was stopped in the middle.
			$is = $m::state();
		} elseif ( $timer && 'undone' === $is['phase'] ) {
			self::mark(); // Stopped right before History was told.
		}
		if ( $is['undoing'] ) {
			return null;
		}
		if ( '' === $m::here() ) {
			if ( '' !== $is['dead'] && GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . $m::PLUGIN ) ) {
				return self::say( 'info', 'Undo did not work: the plugin Redirection does not start', 'Redirection could not be switched on: ' . $is['dead'] . ' The redirects stay in GuardNgin, and they work. The plugin stays here, switched off.' );
			}
			// Taken over by an older version, or the test found something: now once more, and after that it goes. This only asks the website.
			$timer && $m::waits() && ! wp_next_scheduled( $m::TIMER ) && $m::again();
			return null;
		}
		$timer && $m::starts();
		if ( is_multisite() || ! wp_is_file_mod_allowed( 'guardngin_goes' ) ) {
			return null;
		}
		if ( in_array( $is['phase'], array( 'test', 'ready' ), true ) ) {
			$timer && $m::plan();
			return self::say( 'info', 'GuardNgin is taking over the redirects of the plugin Redirection', 'Tested: ' . (int) $is['done'] . ' of ' . (int) $is['all'] . '. Redirection does its work until all of them are tested.' );
		}
		if ( self::is_kept( $is ) || ( GuardNgin_Redirects::TABLES === GuardNgin_Redirects::state()['v'] && GuardNgin_Redirect_Care::taken() ) ) {
			return null; // A person wants it, or switched it on again: that has a point of its own.
		}
		$list = $m::read();
		$no   = array_merge( array_map( static function ( $one ) {
			return rtrim( $one, '.' );
		}, array_values( $list['stop'] ) ), array_map( static function ( $one ) {
			return $one[0] . ': ' . rtrim( $one[1], '.' );
		}, $list['no'] ) );
		if ( null === $list['all'] || $no ) {
			return self::say( 'info', 'The plugin Redirection stays, because GuardNgin cannot take over all of its redirects', $no ? GuardNgin_Tools::join( $no, 10 ) . '. Nothing was changed.' : 'Its list could not be read. Nothing was changed.' );
		}
		if ( $list['hosts'] ) {
			return self::say( 'ask', 'Redirects that lead to other websites: ' . array_sum( $list['hosts'] ), 'They are in the plugin Redirection, and they lead to ' . GuardNgin_Tools::join( array_keys( $list['hosts'] ), 10 ) . '. A name that nobody knows can come from a break-in. All of them are right? Say so in GuardNgin > Redirects. Then GuardNgin takes the redirects over, and the plugin goes by itself.' );
		}
		$soon = $m::soon( $is ); // Nothing came back: the next check tries again, and not only after a week.
		if ( 'stuck' === $is['phase'] && $is['sum'] === $m::sum() && $is['time'] > time() - self::REST && ! ( $soon && $timer && '' === $alarm ) ) {
			$bad = array_map( static function ( $one ) {
				$no = GuardNgin_Redirect_Move::unasked( $one );
				return $no ? $one[0] . ' (' . $no . ')' : $one[0] . ' (now ' . $one[1] . ', with GuardNgin ' . $one[2] . ')';
			}, $is['bad'] );
			return self::say( 'info', 'The plugin Redirection stays for now', $m::verdict( $is ) . ( $bad ? ' ' . GuardNgin_Tools::join( $bad, 5 ) . '.' : '' ) . ( $soon ? ' GuardNgin tries again in the next check.' : ( $m::is_silent( $is ) ? ' GuardNgin has tried it ' . $is['silent'] . ' times. It' : ' GuardNgin' ) . ' tries again when its list changes, or in a week.' ) );
		}
		if ( $timer && '' === $alarm ) {
			$r = GuardNgin_Redirect_List::ready() ? $m::start( array(), 'automatic' ) : array( 'ok' => false, 'message' => 'The database did not take the table for the redirects.' );
			return $r['ok'] ? self::say( 'info', 'GuardNgin is taking over the redirects of the plugin Redirection', $r['message'] . ' Redirection does its work until all of them are tested.' ) : self::say( 'info', 'The plugin Redirection stays for now', $r['message'] );
		}
		return self::say( 'ok', 'GuardNgin takes over the redirects of the plugin Redirection by itself', 'GuardNgin tests every address first. Then the plugin goes, with a copy. Undo works for ' . GuardNgin_Clean::DAYS . ' days.' . ( '' === $alarm ? '' : ' It waits: ' . $alarm ) );
	}

	/**
	 * Did a person decide that Redirection stays?
	 *
	 * @param array $is State of the move.
	 * @return bool
	 */
	private static function is_kept( $is ) {
		$keep = get_option( GuardNgin_Goes::KEEP );
		return in_array( $is['phase'], array( 'undone', 'stopped' ), true ) || isset( $keep['redirection'] ) || array_intersect( array( self::ID, GuardNgin_Goes::ID . 'redirection' ), GuardNgin_Results::ignored() );
	}

	/**
	 * The point.
	 *
	 * @param string $status Status.
	 * @param string $title  Title.
	 * @param string $detail Detail.
	 * @return array
	 */
	private static function say( $status, $title, $detail ) {
		return GuardNgin_Tools::item( GuardNgin_Redirect_Auto::ID, $status, $title, $detail ) + array( 'who' => 'ask' === $status ? 'you' : 'team' ); // A question is "To do": a person here has to answer it.
	}

	/**
	 * Undo brought the plugin back. When GuardNgin had taken its redirects over by itself, both were one thing for the person who pressed it:
	 * Redirection works again as before.
	 *
	 * @return string A sentence for that person. Empty = it stays off, as before the deletion.
	 */
	public static function back() {
		$m  = 'GuardNgin_Redirect_Move';
		$is = $m::state();
		if ( 'automatic' === $is['by'] && ( 'undone' === $is['phase'] || $is['undoing'] || ( '' === $m::here() && $m::since() ) ) ) {
			$why = self::undo( ! $is['undoing'] ); // A person pressed it just now, or it goes on with one that broke off.
			if ( '' !== $why ) {
				return ' ' . $why;
			}
		}
		return '' === $m::here() ? '' : ' It is switched on and does the redirects again, as before.';
	}

	/**
	 * Take the takeover back, with its line in History. PHP can be stopped at any place in it, and the next call brings it to its end.
	 *
	 * @param bool $press Does a person press it now? Then the tries of an earlier day do not count.
	 * @return string Empty, or why it did not work.
	 */
	private static function undo( $press = false ) {
		$m = 'GuardNgin_Redirect_Move';
		if ( 'undone' !== $m::state()['phase'] ) {
			$r = $m::undo( $press );
			if ( ! $r['ok'] ) {
				return $r['message'];
			}
		}
		self::mark();
		return '';
	}

	/** Undo is done: its line in History says so. */
	private static function mark() {
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $line ) {
			if ( 'redirect-move' === $line['fix'] && $line['ok'] ) {
				$line['undone'] || GuardNgin_Fixes::taken_back( $line['key'] );
				break;
			}
		}
	}
}
