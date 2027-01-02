<?php
/**
 * Points that only our team can solve never stand on the screen of a client, and the team still has them. lane less-notices.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-history.php';

group( 'ours: what only the team can solve', static function () {
	$t     = 'GuardNgin_Tools';
	$title = 'One robot can lock everybody out of the login page';
	$lock  = $t::item( 'standard-aios-lock', 'ask', $title, 'Many visitors seem to have the same address.' ) + array( 'who' => 'team' );
	$other = $t::item( 'updates-old', 'ask', 'Very old plugins: 2', 'One, Two' );
	$seen  = static function ( $html ) {
		return substr_count( $html, 'One robot' );
	};
	same( 'on no screen', array( 0, 0, 0 ), array( $seen( gn_board( $lock ) ), $seen( gn_place( 'recommendations', $lock ) ), $seen( GuardNgin_Board::card( 'security' ) . GuardNgin_Board::card( 'housekeeping' ) ) ) );
	same( 'a team point with something for the client stays', 1, count( gn_titles( gn_board( $other ), 'note' ) ) );
	gn_board( $lock );
	$all = GuardNgin_Runner::results();
	same( 'the command line, and the report have it', array( true, 'team' ), array( isset( GuardNgin_Runner::problems( $all )['standard-aios-lock'] ), $t::who( GuardNgin_Runner::problems( $all )['standard-aios-lock'] ) ) );
	same( 'and the area does not say that all is good', 1, substr_count( gn_board( $lock ), '</svg><span>Checked<' ) );
	same( 'without such a point nobody says it', 0, substr_count( gn_board( $other ), '</svg><span>Checked<' ) );

	// What can never be hidden.
	same( 'not with a button, not looked at, at work', array( true, false, false, false, false, false ), array(
		$t::team_only( $lock ),
		$t::team_only( array( 'fix' => 'comments-off' ) + $lock ),
		$t::team_only( array( 'fixes' => array( 'x' ) ) + $lock ),
		$t::team_only( array( 'unknown' => 'try' ) + $lock ),
		$t::team_only( array( 'at_work' => 5 ) + $lock ),
		$t::team_only( array( 'id' => 'hacked-spam' ) + $lock ),
	) );
	same( 'nothing about a break-in or an enquiry is in the list', array(), preg_grep( '~^(hacked|security|files|law|forms|email|maillog|vault|errors|backup)-~', array_diff( $t::OURS, array( 'security-ad-links' ) ) ) ); // That one is about the names of campaigns, and nobody here can change them (decided on 2027-01-02).
	same( 'and nothing that is loud', array(), array_intersect( $t::OURS, $t::LOUD ) );

	// History: the events stay, the screen does not say them.
	$keep = $GLOBALS['options'];
	$now  = time() - 600;
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ] = array( array( 'time' => $now, 'problems' => array( $title ), 'new' => array( 'standard-aios-lock' ), 'by' => array(), 'left' => array(), 'solved' => array( 'Database: 90 MB' ) ) );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ]  = array(
		array( 'time' => $now, 'type' => 'problem', 'id' => 'standard-aios-lock', 'status' => 'info', 'title' => $title, 'user' => '', 'data' => array() ),
		array( 'time' => $now, 'type' => 'solved', 'id' => 'house-db-size', 'status' => 'info', 'title' => 'Database: 90 MB', 'user' => '', 'data' => array() ),
		array( 'time' => $now, 'type' => 'problem', 'id' => 'updates-old', 'status' => 'info', 'title' => 'Very old plugins: 2', 'user' => '', 'data' => array() ),
		array( 'time' => $now - 5000, 'type' => 'problem', 'id' => 'standard-aios-lock', 'status' => 'info', 'title' => $title, 'user' => '', 'data' => array() ),
	);
	$GLOBALS['options'][ GuardNgin_Runner::HISTORY ][] = array( 'time' => $now + 2000, 'problems' => array( 'standard-aios-lock' => $title ), 'new' => array( 'standard-aios-lock' ), 'solved' => array(), 'by' => array(), 'left' => array() ); // No event says it.
	$was  = $_GET;
	$_GET = array( 'place' => 'checks' );
	ob_start();
	$html = (string) GuardNgin_History::show();
	$html = ob_get_clean() . $html;
	$_GET = $was;
	same( 'History: only the other one', array( 0, 0, true, 4 ), array( $seen( $html ), substr_count( $html, '90 MB' ), false !== stripos( $html, 'old' ), count( GuardNgin_Events::all() ) ) );
	same( 'History: without a warning', array(), preg_match( '~PHP: .*~', $html, $m ) ? $m : array() );
	$GLOBALS['options'] = $keep;
} );
