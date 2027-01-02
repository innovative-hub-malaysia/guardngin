<?php
/**
 * WordPress keeps all timers in one option, and a request writes the whole list as it knew it at its start. After some seconds of work that throws away what
 * others have planned meanwhile, such as the next step of a backup. GuardNgin_Clock::at() reads the list again right before it writes.
 *
 * So only that class calls wp_schedule_single_event() and wp_clear_scheduled_hook(). Who does it today stands in known-timers.txt, and that list may only get shorter.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';

/** Every place that plans or clears a timer itself. @param string $code PHP. @param string $path File. @return array "file method: function", with " (2)" for the second one => line */
function timers_in( $code, $path ) {
	$out    = array();
	$n      = array();
	$method = '';
	$last   = array( 0, '' );
	foreach ( token_get_all( $code ) as $t ) {
		if ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		if ( is_array( $t ) && T_STRING === $t[0] && T_FUNCTION === $last[0] ) {
			$method = $t[1];
		} elseif ( is_array( $t ) && in_array( $t[0], array( T_STRING, T_CONSTANT_ENCAPSED_STRING, defined( 'T_NAME_FULLY_QUALIFIED' ) ? T_NAME_FULLY_QUALIFIED : T_STRING /* PHP 7.4 */ ), true ) && ! in_array( $last[0], array( T_DOUBLE_COLON, T_OBJECT_OPERATOR ), true ) ) {
			$name = trim( $t[1], "'\"\\" );
			if ( in_array( $name, array( 'wp_schedule_single_event', 'wp_clear_scheduled_hook' ), true ) ) {
				$one         = GN_Code::place( $path, $method ) . ": $name";
				$n[ $one ]   = isset( $n[ $one ] ) ? $n[ $one ] + 1 : 1;
				$out[ $one . ( $n[ $one ] > 1 ? " ($n[$one])" : '' ) ] = "line $t[2]";
			}
		}
		$last = is_array( $t ) ? $t : array( 0, $t );
	}
	return $out;
}

group( 'timers: the code of today', static function () {
	$is   = array();
	$ours = new RecursiveCallbackFilterIterator( new RecursiveDirectoryIterator( GUARDNGIN_DIR, FilesystemIterator::SKIP_DOTS ), static function ( $file, $path ) {
		return ! preg_match( '~^(lib|tests|bin|\..*)$~', substr( $path, strlen( GUARDNGIN_DIR ) ) );
	} );
	foreach ( new RecursiveIteratorIterator( $ours ) as $path => $file ) {
		$name = substr( $path, strlen( GUARDNGIN_DIR ) );
		if ( 'php' === $file->getExtension() && 'class-guardngin-clock.php' !== basename( $name ) ) {
			$is += timers_in( file_get_contents( $path ), $name );
		}
	}
	ksort( $is );
	GN_Code::compare( 'timers', $is, array( '' => 'Use GuardNgin_Clock::at( $hook, $time ), and $time = 0 to clear it. It reads the list of timers again first, so no timer of another request is lost.' ) );
} );

group( 'timers: does this test see it?', static function () {
	$is = static function ( $body ) {
		return array_keys( timers_in( "<?php\nclass A {\n\tfunction work() {\n$body\n\t}\n}", 'a.php' ) );
	};
	same( 'plan', array( 'a.php work: wp_schedule_single_event' ), $is( 'wp_schedule_single_event( time(), self::X );' ) );
	same( 'clear, twice', array( 'a.php work: wp_clear_scheduled_hook', 'a.php work: wp_clear_scheduled_hook (2)' ), $is( '\wp_clear_scheduled_hook( self::X ); array_map( "wp_clear_scheduled_hook", $all );' ) );
	same( 'in a closure', array( 'a.php work: wp_schedule_single_event' ), $is( '$do = static function () { wp_schedule_single_event( time(), self::X ); };' ) );
	same( 'not the clock, not a word', array(), $is( "GuardNgin_Clock::at( self::X, 0 ); // wp_clear_scheduled_hook()\n\$x->wp_clear_scheduled_hook();" ) );
} );
