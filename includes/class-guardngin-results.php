<?php
/**
 * The results of the checks: which checks there are, what each of them found, and what of it counts. GuardNgin_Runner makes them.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Results
 */
class GuardNgin_Results {

	/**
	 * The same as GuardNgin_Settings::FIRM. In the request of an update this file can be the new one while the settings are
	 * still the old ones in memory, so it does not ask there.
	 */
	const FIRM = array( 'security-admins', 'hacked-changed', 'security-suspect' );
	const RESULTS = 'guardngin_results';
	const ROUND   = 'guardngin_round';

	/**
	 * The modules, in the order of a maintenance round. Name => title.
	 *
	 * @return array
	 */
	public static function modules() {
		return array(
			'backup'       => 'Backup',
			'php'          => 'PHP',
			'cache'        => 'Cache',
			'updates'      => 'Updates and plugins',
			'security'     => 'Security',
			'hacked'       => 'Signs of a hack',
			'files'        => 'Files',
			'speed'        => 'Speed',
			'pictures'     => 'Images',
			'settings'     => 'WordPress settings',
			'housekeeping' => 'Housekeeping',
			'email'        => 'Email records',
			'forms'        => 'Forms and WhatsApp',
			'content'      => 'Content',
			'errors'       => 'Errors',
			'maillog'      => 'Email log',
			'vault'        => 'Enquiries and website email',
			// lane law.
			'law'          => 'Company details and privacy',
		);
	}

	/**
	 * Is this a sign of a break-in that a check has found? What it says decides, not only its name.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	public static function is_sign( $i ) {
		if ( ! isset( $i['status'], $i['title'] ) || 'ask' !== $i['status'] || ! empty( $i['calm'] ) || isset( $i['unknown'] ) ) {
			return false;
		}
		require_once __DIR__ . '/class-guardngin-words.php';
		return GuardNgin_Words::look( $i['id'], $i['title'], isset( $i['detail'] ) ? $i['detail'] : '' )['sign'];
	}

	/**
	 * Is this a sign that stays, because no check has given an answer since?
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	public static function is_kept( $i ) {
		return ( isset( $i['unseen'] ) || isset( $i['other'] ) ) && self::is_sign( $i );
	}

	/**
	 * Put one new item in the kept result of a module.
	 *
	 * @param string $id   Module.
	 * @param array  $item Item.
	 * @param bool   $add  Add it when it is not there yet.
	 */
	public static function replace( $id, $item, $add = false ) {
		$all = self::kept();
		if ( ! isset( $all[ $id ]['items'] ) || GuardNgin_Site::readonly() ) {
			return;
		}
		foreach ( $all[ $id ]['items'] as $n => $i ) {
			if ( $i['id'] === $item['id'] ) {
				// A sign of a break-in stays when this look could not see it, see gaps().
				$all[ $id ]['items'][ $n ] = isset( $item['unknown'] ) && self::is_sign( $i ) ? $i + array( 'unseen' => time() ) : $item + array_intersect_key( $i, array( 'step' => 1 ) ) + array( 'time' => time() );
				$add                       = false;
			}
		}
		if ( $add ) {
			$all[ $id ]['items'][] = $item + array( 'time' => time() );
		}
		// lane connect
		foreach ( GuardNgin_Ignored::look( $id, $all[ $id ]['items'] ) as $name ) {
			$all[ $id ]['closed'][ $name ] = time() - 1;
		}
		update_option( self::RESULTS, $all, false );
	}

	/**
	 * Last results of all modules.
	 *
	 * @return array
	 */
	public static function results() {
		$all = array_filter(
			array_intersect_key( self::whole( get_option( self::RESULTS, array() ) ), self::modules() ),
			static function ( $r ) {
				return isset( $r['items'] );
			}
		);
		return array_map( array( __CLASS__, 'judged' ), $all );
	}

	/**
	 * Kept results as every reader can use them. A check that was cut off, another version or a tool can leave a result without a field that
	 * this version always writes. Nobody may stumble over that, and nothing that is missing is good news: without its points a part
	 * was not checked, without a time nobody knows when (0), and a point without a name is one that could not be checked.
	 *
	 * @param mixed $all What is in the option.
	 * @return array Module => result. What is complete stays exactly as it is. No points = no items.
	 */
	public static function whole( $all ) {
		$all = array_filter( is_array( $all ) ? $all : array(), 'is_array' );
		foreach ( $all as $id => $r ) {
			foreach ( array( 'items', 'lost', 'closed' ) as $key ) {
				if ( isset( $r[ $key ] ) && ! is_array( $r[ $key ] ) ) {
					unset( $r[ $key ] );
				}
			}
			foreach ( array( 'time', 'part', 'seconds' ) as $key ) {
				if ( isset( $r[ $key ] ) && ! is_numeric( $r[ $key ] ) ) {
					unset( $r[ $key ] );
				}
			}
			$r = array_filter(
				$r,
				static function ( $v ) {
					return null !== $v;
				}
			);
			if ( isset( $r['items'] ) ) {
				foreach ( $r['items'] as $n => $i ) {
					$r['items'][ $n ] = self::point( $id, $i );
				}
			}
			$all[ $id ] = $r + array( 'time' => isset( $r['items'] ) ? (int) max( array_merge( array( 0 ), array_column( $r['items'], 'time' ) ) ) : 0 );
		}
		return $all;
	}

	/**
	 * One point of a kept result, complete.
	 *
	 * @param string $id Module.
	 * @param mixed  $i  What was kept.
	 * @return array Item.
	 */
	private static function point( $id, $i ) {
		if ( ! is_array( $i ) || ! isset( $i['id'] ) || ! is_string( $i['id'] ) || '' === $i['id'] ) {
			return GuardNgin_Tools::item( $id . '-not-finished', 'info', 'A part of this check did not finish' ) + array( 'unknown' => 'try' );
		}
		foreach ( array( 'status', 'title', 'detail', 'fix' ) as $key ) {
			if ( ! isset( $i[ $key ] ) || ! is_string( $i[ $key ] ) ) {
				$i[ $key ] = isset( $i[ $key ] ) && is_numeric( $i[ $key ] ) ? (string) $i[ $key ] : '';
			}
		}
		foreach ( array( 'time', 'since', 'unseen' ) as $key ) {
			if ( isset( $i[ $key ] ) && ! is_numeric( $i[ $key ] ) ) {
				unset( $i[ $key ] );
			}
		}
		foreach ( array( 'say', 'step', 'where', 'who', 'unknown', 'other', 'confirm', 'rule', 'sum', 'team' ) as $key ) {
			if ( isset( $i[ $key ] ) && ! is_string( $i[ $key ] ) ) {
				unset( $i[ $key ] );
			}
		}
		foreach ( array( 'fixes', 'seen' ) as $key ) {
			if ( isset( $i[ $key ] ) && ! is_array( $i[ $key ] ) ) {
				unset( $i[ $key ] );
			}
		}
		// The button of old enquiries: all of it, or no button.
		if ( isset( $i['meant'] ) && ( ! is_array( $i['meant'] ) || 5 !== count( array_filter( array_intersect_key( $i['meant'], array( 'slug' => 1, 'mark' => 1, 'n' => 1, 'label' => 1, 'ask' => 1 ) ), 'is_scalar' ) ) ) ) {
			unset( $i['meant'] );
		}
		return $i;
	}

	/**
	 * The same for who changes them: the newest ones, not from the memory of this request.
	 *
	 * @return array Module => result.
	 */
	public static function kept() {
		return self::whole( GuardNgin_Lock::fresh( self::RESULTS, array() ) );
	}

	/**
	 * What is only known when a result is read: a fix that stopped here, and where a point is solved.
	 *
	 * @param array $result Result of a module.
	 * @return array
	 */
	public static function judged( $result ) {
		if ( isset( $result['items'] ) ) {
			$time            = isset( $result['time'] ) ? (int) $result['time'] : 0;
			$result['items'] = array_map(
				static function ( $i ) use ( $time ) {
					return GuardNgin_Fixes::judge( $i, isset( $i['time'] ) ? (int) $i['time'] : $time );
				},
				$result['items']
			);
		}
		return GuardNgin_Tools::place( $result );
	}

	/**
	 * Points that a person ignores. Not the ones about administrators and about changes made outside WordPress: these have
	 * a button of their own, and the list of ignored points is in the database.
	 *
	 * @return array Ids.
	 */
	public static function ignored() {
		return array_values( array_diff( (array) GuardNgin_Settings::get( 'ignored' ), self::FIRM ) );
	}
}
