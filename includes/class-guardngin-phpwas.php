<?php
/**
 * lane 155. What PHP gave this website before its version was changed.
 *
 * A hosting panel keeps the values and the modules for each PHP version. So a change of the version also takes away what somebody had
 * set, and nobody notices: an upload stops, or images get no small copies any more. The check of PHP keeps the last values here, and
 * after a change it says both in one sentence.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Phpwas
 */
class GuardNgin_Phpwas {

	/** Option: now = version, values and modules of the last look, was = the same from before the last change of the version. */
	const OPTION = 'guardngin_php';

	/** Values that somebody sets: name => what "no limit" is. */
	const VALUES = array(
		'memory_limit'        => '-1',
		'post_max_size'       => '0',
		'upload_max_filesize' => '',
		'max_execution_time'  => '0',
		'max_input_time'      => '-1',
		'max_input_vars'      => '',
	);

	/**
	 * Look at the values of now, and keep them.
	 *
	 * @param array $v See GuardNgin_Check_Php::values().
	 * @return string What is less than before the change of the version, in words. Empty = nothing.
	 */
	public static function look( $v ) {
		$all  = (array) get_option( self::OPTION, array() );
		$last = isset( $all['now']['version'] ) ? $all['now'] : array();
		$now  = array( 'version' => implode( '.', array_slice( explode( '.', (string) $v['version'] ), 0, 2 ) ), 'values' => array(), 'modules' => isset( $v['modules'] ) ? array_values( (array) $v['modules'] ) : null );
		$same = $last && $last['version'] === $now['version'];
		foreach ( array_keys( self::VALUES ) as $k ) {
			// What nobody could ask for today is as it was the last time, as long as the version is the same.
			$now['values'][ $k ] = isset( $v[ $k ] ) ? (string) $v[ $k ] : ( $same && isset( $last['values'][ $k ] ) ? $last['values'][ $k ] : null );
		}
		if ( $same && null === $now['modules'] ) {
			$now['modules'] = $last['modules'];
		}
		$was = $last && ! $same ? $last : ( isset( $all['was']['version'] ) ? $all['was'] : array() );
		$new = array( 'now' => $now ) + ( $was ? array( 'was' => $was ) : array() );
		if ( $new !== $all && ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, $new, false );
		}
		return $was ? self::say( $was, $now ) : '';
	}

	/**
	 * What is less than before, in one sentence.
	 *
	 * @param array $was Before the change.
	 * @param array $now Now.
	 * @return string
	 */
	public static function say( $was, $now ) {
		$low = array();
		foreach ( array_keys( self::VALUES ) as $k ) {
			if ( isset( $was['values'][ $k ], $now['values'][ $k ] ) && self::size( $k, $now['values'][ $k ] ) < self::size( $k, $was['values'][ $k ] ) ) {
				$low[] = $k . ' ' . $now['values'][ $k ] . ' (' . ( self::VALUES[ $k ] === $was['values'][ $k ] ? 'no limit' : $was['values'][ $k ] ) . ' before)';
			}
		}
		$off = isset( $was['modules'], $now['modules'] ) ? array_diff( $was['modules'], $now['modules'], array( 'xdebug' ) ) : array();
		$say = array_filter( array( $low ? 'these values are lower: ' . implode( ', ', $low ) : '', $off ? 'these modules are off: ' . implode( ', ', $off ) : '' ) );
		return $say ? 'PHP was changed from ' . $was['version'] . ' to ' . $now['version'] . ', and since then ' . implode( ', and ', $say ) . '. The hosting company keeps them for each PHP version, so they have to be set for the new one too.' : '';
	}

	/**
	 * A value as a number, to compare it.
	 *
	 * @param string $k    Name.
	 * @param string $text Value.
	 * @return int
	 */
	private static function size( $k, $text ) {
		return '' !== self::VALUES[ $k ] && self::VALUES[ $k ] === $text ? PHP_INT_MAX : (int) GuardNgin_Tools::bytes( $text );
	}
}
