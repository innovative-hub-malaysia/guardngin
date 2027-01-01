<?php
/**
 * Put the version before of a plugin or theme back, days after its update, because a person wants it. Only the files: what visitors
 * did since then stays. So not when the new version has changed its tables: the old one could not read them.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Update_Undo
 */
class GuardNgin_Update_Undo {

	/**
	 * Updates that can be taken back.
	 *
	 * @return array Id => line of the log, with stop: why it cannot be done, empty = it can.
	 */
	public static function all() {
		$out  = array();
		$seen = array();
		foreach ( array_reverse( GuardNgin_Window::log(), true ) as $id => $l ) {
			$key = $l['kind'] . ':' . $l['name'];
			if ( ! in_array( $l['kind'], array( 'plugin', 'theme' ), true ) || isset( $seen[ $key ] ) || 'updated' !== $l['result'] ) {
				continue;
			}
			$seen[ $key ] = 1;
			// After these days nobody promises it any more, also when the cleaning of the night did not run yet.
			if ( $l['end'] < time() - GuardNgin_Update::DAYS * DAY_IN_SECONDS || '' === $l['pack'] || ! GuardNgin_Pack::parts( GuardNgin_Update::folder() . '/' . $l['pack'] ) ) {
				continue;
			}
			$now = GuardNgin_Update::offer( $l['kind'], $l['name'] );
			if ( $now && $now['from'] === $l['to'] ) {
				$out[ $id ] = $l;
			}
		}
		return $out;
	}

	/**
	 * Has the newer version changed its data? Then its files alone cannot go back.
	 *
	 * @param array $l Line.
	 * @return bool
	 */
	public static function changed( $l ) {
		$step = 'plugin' === $l['kind'] && isset( GuardNgin_Update_Steps::ALL[ $l['name'] ] ) ? (string) GuardNgin_Lock::fresh( GuardNgin_Update_Steps::ALL[ $l['name'] ][2], '' ) : '';
		return '' !== $step && version_compare( $step, $l['from'], '>' );
	}

	/**
	 * Why this one cannot be taken back.
	 *
	 * @param array $l   Line.
	 * @param array $now Offer.
	 * @return string Empty = it can.
	 */
	private static function refused( $l, $now ) {
		if ( self::changed( $l ) || ( isset( $l['shape'] ) && GuardNgin_Update_Data::shape( GuardNgin_Update_Data::of( $now['path'] ) ) !== $l['shape'] ) ) {
			return 'version ' . $l['to'] . ' has changed the database, and version ' . $l['from'] . ' cannot read that. Use a backup';
		}
		return GuardNgin_Window::blocked( $now['path'] );
	}

	/**
	 * Put the version before back, with the same tests as an update.
	 *
	 * @param string $id Id of the line.
	 * @param string $by person or command.
	 * @return array ok, message.
	 */
	public static function run( $id, $by ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return array( 'ok' => false, 'message' => 'The version before is not there any more. GuardNgin keeps it for ' . GuardNgin_Update::DAYS . ' days.' );
		}
		$l    = $all[ $id ];
		$now  = GuardNgin_Update::offer( $l['kind'], $l['name'] );
		$stop = self::refused( $l, $now );
		if ( '' !== $stop ) {
			return array( 'ok' => false, 'message' => $l['title'] . ' stays at version ' . $l['to'] . ': ' . $stop . '.' );
		}
		$new  = GuardNgin_Update::folder() . '/open-' . strtolower( wp_generate_password( 32, false ) );
		$pack = GuardNgin_Update::folder() . '/' . $l['pack'];
		try {
			$why = self::swap( $l, $now, $new, $pack, $by );
		} finally {
			GuardNgin_Pack::clear( $new );
			GuardNgin_Update_Pages::logout();
			GuardNgin_Update::$now = '';
		}
		return '' === $why ? array( 'ok' => true, 'message' => $l['title'] . ' has version ' . $l['from'] . ' again, and the pages open without an error. Please have a look at the website.' ) : array( 'ok' => false, 'message' => $l['title'] . ' stays at version ' . $l['to'] . ': ' . $why . '.' );
	}

	/**
	 * The work of run().
	 *
	 * @param array  $l    Line.
	 * @param array  $now  Offer.
	 * @param string $new  Folder for the unpacked version.
	 * @param string $pack Packed version.
	 * @param string $by   Who.
	 * @return string Reason why not. Empty = done.
	 */
	private static function swap( $l, $now, $new, $pack, $by ) {
		if ( '' === $l['sum'] || ! GuardNgin_Pack::open( $pack, $new, $l['sum'] ) ) {
			return 'the packed version before is damaged, or the disk is full';
		}
		chmod( $new, empty( $l['mode'] ) ? fileperms( $now['path'] ) & 0777 : $l['mode'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$urls   = GuardNgin_Update_Pages::pages( ! $now['active'] );
		$before = array();
		foreach ( $urls as $name => $url ) {
			$r = GuardNgin_Update_Pages::look( $name, $url );
			// A page that is broken now can be the reason for the click. It is not compared.
			if ( GuardNgin_Update_Pages::usable( $name, $r ) ) {
				$before[ $name ] = $r;
			}
		}
		GuardNgin_Update_Pages::logout();
		// lane 157: an older WP Rocket empties all saved pages at once too. So it gets the same care as in an update, with a copy of its data.
		$rocket = GuardNgin_Update_Rocket::is( $now + $l );
		$tables = $rocket ? GuardNgin_Update_Data::of( $now['path'] ) : array();
		$tables = $rocket ? array( 'tables' => array_sum( $tables ) > GuardNgin_Update_Data::LARGEST ? array() : array_keys( $tables ) ) : array();

		GuardNgin_Update::$now = $l['kind'] . ':' . $l['name'];
		$why                   = GuardNgin_Window::open( $tables + array( 'kind' => $l['kind'], 'name' => $l['name'], 'title' => $l['title'], 'from' => $l['to'], 'to' => $l['from'], 'by' => $by, 'undo' => true ) + array_intersect_key( $now, array_flip( array( 'path', 'main', 'active', 'network' ) ) ) );
		if ( '' !== $why ) {
			return $why;
		}
		$ok = false;
		$rocket && GuardNgin_Update_Rocket::hold();
		try {
			$why = GuardNgin_Window::move() && rename( $new, $now['path'] ) ? '' : 'the folder cannot be moved'; // phpcs:ignore WordPress.WP.AlternativeFunctions
			GuardNgin_Window::step( 'installed' );
			if ( '' === $why && $rocket ) {
				$r   = GuardNgin_Window::work( array_sum( array_column( $before, 'time' ) ) );
				$why = 'error' === $r['how'] ? 'its own work did not end well: ' . $r['why'] : '';
			}
			$why = '' === $why ? GuardNgin_Window::judge( $before, $urls ) : $why;
			$ok  = '' === $why && GuardNgin_Window::keep();
		} catch ( Throwable $e ) {
			$why = 'it ended with an error: ' . GuardNgin_Text::short( $e->getMessage() );
		} finally {
			if ( ! $ok ) {
				$why = '' === $why ? 'the tests needed too long' : $why;
				GuardNgin_Window::back( $why );
			}
			$rocket && GuardNgin_Update_Rocket::free();
		}
		if ( $ok ) {
			// The newer version is not installed by itself again.
			GuardNgin_Update::never( array( 'kind' => $l['kind'], 'name' => $l['name'], 'to' => $l['to'], 'person' => true ), 'a person took it back' );
		}
		return $why;
	}
}
