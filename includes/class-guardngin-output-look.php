<?php
/**
 * Looks at some pages if one of the small repairs of GuardNgin_Output is useful here, and turns it on. Nobody sees a difference, so there
 * is no point on the dashboard: only the line in History, with Undo.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Output_Look
 */
class GuardNgin_Output_Look {

	/** Switch => its fix. */
	const FIXES = array( 'access' => 'access-help', 'robot' => 'robot-off' );

	/** Seconds that a fix needs: it opens up to seven pages. */
	const NEEDS = 12;

	/** Pages for the fix that runs now. @var array */
	private static $pages = array();

	/**
	 * Step of the module "content".
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null No points.
	 */
	public static function help( $job ) {
		if ( GuardNgin_Site::readonly() || GuardNgin_Again::$now ) {
			return array();
		}
		GuardNgin_Quiet::load( 'output-gone' ) && GuardNgin_Output_Gone::tidy();
		// It says nothing about the website. So a page that does not open is no gap here, other parts tell it.
		return GuardNgin_Sight::aside(
			static function () use ( $job ) {
				return self::look( $job );
			}
		);
	}

	/**
	 * Look, and turn on what is useful.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null No points. Null = it goes on in the next request.
	 */
	private static function look( $job ) {
		$d = &$job->data;
		if ( ! isset( $d['todo'] ) ) {
			$d['todo'] = array();
			if ( self::may( 'access' ) ) {
				$d['todo']['access'] = array_values( array_unique( GuardNgin_Tools::sample_pages() ) );
			}
			if ( self::may( 'robot' ) && GuardNgin_Output_Robot::has_key() ) {
				$free               = GuardNgin_Output_Robot::free();
				$d['todo']['robot'] = $free ? array_values( array_unique( array_merge( array( home_url( '/' ) ), $free['forms'] ) ) ) : array();
			} elseif ( GuardNgin_Output::on( 'robot' ) && false === GuardNgin_Output_Robot::free() ) {
				GuardNgin_Output_Robot::back(); // A form that uses it came in another way, such as from a backup.
			}
			$d['seen'] = array();
		}
		foreach ( self::FIXES as $what => $fix ) {
			// lane slow: the change of this one goes on in this request, unless the round has done that already.
			if ( isset( $d['goes'] ) && $what === $d['goes'] ) {
				if ( GuardNgin_Steps::going() === $fix && ! empty( GuardNgin_Fixes::apply( $fix, 'automatic' )['half'] ) ) {
					return null;
				}
				unset( $d['goes'] );
			}
			while ( ! empty( $d['todo'][ $what ] ) ) {
				if ( ! GuardNgin_Job::more() ) {
					return null;
				}
				$url = array_shift( $d['todo'][ $what ] );
				$r   = GuardNgin_Tools::get( add_query_arg( 'guardngin-look', wp_generate_password( 8, false ), $url ), array( 'timeout' => GuardNgin_Job::cap( GuardNgin_Pace::patience() ) /* lane slow */ ) );
				if ( 200 === $r['code'] && GuardNgin_Output_Fix::left( $what, $r['body'] ) ) {
					$d['seen'][ $what ][] = $url;
				}
			}
			if ( ! empty( $d['seen'][ $what ] ) ) {
				if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - self::NEEDS ) ) {
					return null;
				}
				self::$pages = $d['seen'][ $what ];
				unset( $d['seen'][ $what ] );
				$r           = GuardNgin_Fixes::apply( $fix, 'automatic' );
				self::$pages = array();
				if ( ! empty( $r['half'] ) ) {
					$d['goes'] = $what; // lane slow
					return null;
				}
			}
		}
		return array();
	}

	/**
	 * Is it off, and has nobody taken it back?
	 *
	 * @param string $what Switch.
	 * @return bool
	 */
	private static function may( $what ) {
		return ! GuardNgin_Output::on( $what ) && ! GuardNgin_Fix_Log::off( self::FIXES[ $what ] );
	}

	/**
	 * Pages on which the fix has something to do.
	 *
	 * @return array Addresses.
	 */
	public static function pages() {
		return self::$pages;
	}
}
