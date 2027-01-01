<?php
/**
 * lane look156. The card at the top: what it shows while a check runs, the way to the recommendations, the version beside the name. And
 * the paid UpdraftPlus is one of the known plugins.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
	function get_bloginfo() {
		return '7.2';
	}
	function is_plugin_active_for_network() {
		return false;
	}
	function get_template() {
		return 'x';
	}
	function get_stylesheet() {
		return 'x';
	}
	function wp_get_themes() {
		return array();
	}
}

/** The card at the top. */
function card_top( $html ) {
	return preg_match( '~<div class="gn-card gn-top.*?id="gn-progress"[^>]*></p></div></div>~s', $html, $m ) ? $m[0] : '';
}

group( 'card: the way to the recommendations', static function () {
	$t   = 'GuardNgin_Tools';
	$tip = $t::tip( 'speed-animation', 'Animation', 'why', 'May we turn it off?' );
	$see = static function ( $html ) {
		return preg_match( '~data-do="all">Check and fix</button><a class="gn-btn gn-see" href="([^"]*)">See recommendations</a></div>~', card_top( $html ), $m ) ? html_entity_decode( $m[1] ) : '';
	};
	$is = $see( gn_board( $tip ) );
	same( 'see: beside the button, when nothing is to do', 1, preg_match( '~admin\.php\?page=guardngin&place=recommendations$~', $is ) );
	same( 'see: not without a recommendation', array( '', 0 ), array( $see( gn_board() ), substr_count( gn_board(), 'See recommendations' ) ) );
	same( 'see: not beside something to do', 0, substr_count( gn_board( $tip, $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) ), 'See recommendations' ) );
	$html = gn_board( $tip, $t::item( 'files-core', 'info', 'WordPress files could not be compared' ) + array( 'unknown' => 'try', 'since' => time() - 90 ) );
	same( 'see: also under "Nothing to do"', array( 1, $is ), array( substr_count( $html, '>Nothing to do</h1>' ), $see( $html ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'files-uploads-php' ) ) );
	$html = gn_board( $tip, $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 2' ) );
	same( 'see: not beside an ignored sign of a break-in', array( 1, 0 ), array( preg_match( '~was ignored</h1>~', $html ), substr_count( $html, 'See recommendations' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	same( 'see: Recommendations has no line beside its title', array( 1, 0 ), array( substr_count( gn_place( 'recommendations', $tip ), '>Recommendations</h1><p id="gn-progress"' ), substr_count( gn_place( 'recommendations', $tip ), 'class="gn-note"' ) ) );
	same( 'see: quieter than the other one', 1, preg_match( '~\.gn \.gn-btn\.gn-see \{ background: none;~', file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' ) ) );
	delete_option( GuardNgin_Runner::RESULTS );
} );

group( 'card: the version beside the name, on every page', static function () {
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( GuardNgin_Settings::cap() ) );
	GuardNgin_Admin::init();
	foreach ( array_keys( GuardNgin_UI::pages() ) as $id ) {
		ob_start();
		GuardNgin_UI::open( $id );
		same( "version: $id", 1, preg_match( '~<span class="gn-name"><svg [^>]*aria-label="GuardNgin">.*?</svg><span class="gn-version"><span class="screen-reader-text">Version </span>9\.0\.0</span></span></span><nav~s', ob_get_clean() ) );
	}
	same( 'version: there are pages', true, count( GuardNgin_UI::pages() ) > 1 );
	// Dark enough on the ground of the page: 4.5 to 1 and more.
	$css   = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' );
	$light = static function ( $name ) use ( $css ) {
		preg_match( '~' . $name . ': #(\w\w)(\w\w)(\w\w);~', $css, $m );
		$v = array_map( static function ( $x ) {
			$x = hexdec( $x ) / 255;
			return $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
		}, array_slice( $m, 1 ) );
		return 0.2126 * $v[0] + 0.7152 * $v[1] + 0.0722 * $v[2];
	};
	same( 'version: can be read', array( 1, true ), array( preg_match( '~\.gn-version \{[^}]*color: var\(--gn-text-2\)~', $css ), ( $light( '--gn-ground' ) + .05 ) / ( $light( '--gn-text-2' ) + .05 ) >= 4.5 ) );
} );

group( 'card: a check runs', static function () {
	$R     = 'GuardNgin_Runner';
	$t     = 'GuardNgin_Tools';
	$all   = array_keys( $R::modules() );
	$n     = count( $all );
	$round = static function ( $todo, $more = array() ) use ( $R ) {
		update_option( $R::ROUND, $more + array( 'started' => time() - 60, 'on' => time(), 'kind' => 'weekly', 'used' => 0, 'todo' => $todo, 'stage' => 'check', 'again' => array(), 'left' => array() ) );
	};
	$words = static function ( $html ) {
		preg_match( '~<h1[^>]*>(.*?)</h1><p class="gn-now">(.*?)</p><p>(.*?)</p>~', card_top( $html ), $m );
		preg_match( '~<span>(\d+)</span></div>~', card_top( $html ), $o );
		return array_slice( $m + array( '', '', '', '' ), 1 ) + array( 3 => isset( $o[1] ) ? (int) $o[1] : 0 );
	};
	$state = static function ( $html, $id ) {
		return preg_match( '~data-key="area-' . $id . '"[^>]*><summary>.*?</b>(.*?)</summary>~s', $html, $m ) ? trim( strip_tags( $m[1] ) ) : '';
	};
	gn_board( $t::item( 'content-links', 'ask', 'Broken pages or links: 11' ) );
	$at = array_search( 'pictures', $all, true );
	$round( array_slice( $all, $at ) );
	$html = GuardNgin_Board::board();
	same( 'run: the card says where it is', array( 'Checking and repairing', 'Now: Images, ' . ( $at + 1 ) . " of $n.", 'This check runs by itself. You can close this page.', $at + 1 ), $words( $html ) );
	same( 'run: never "Nothing to do" above it, and no second button', array( 0, 0, 1 ), array( preg_match( '~Nothing to do|All caught up|things? to do</h1>~', card_top( $html ) ), substr_count( card_top( $html ), '<button' ), substr_count( card_top( $html ), 'gn-running" data-self>' ) ) );
	same( 'run: the ring has as much as is done', 1, preg_match( '~class="gn-fill"[^>]* stroke-dashoffset="' . ( 100 - (int) round( 100 * $at / $n ) ) . '"~', $html ) );
	same( 'run: each area', array( 'Good', 'Checking', 'Waiting', 'Waiting' ), array( $state( $html, $all[0] ), $state( $html, 'pictures' ), $state( $html, $all[ $at + 1 ] ), $state( $html, 'content' ) ) );
	same( 'run: what was found before is still on the page', 1, substr_count( $html, '<h2>To do</h2>' ) );
	same( 'run: who only hears the page hears it politely', 1, substr_count( $html, 'class="screen-reader-text" id="gn-progress" role="status" aria-live="polite"' ) );
	$run = GuardNgin_Board::run();
	same( 'run: the same for a page that is open', array( $at, $n, 'Now: Images, ' . ( $at + 1 ) . " of $n.", $n, GuardNgin_Board::turn( true ), GuardNgin_Board::turn( false ) ), array( $run['done'], $run['all'], $run['text'], count( $run['states'] ), $run['states']['pictures'], $run['states']['content'] ) );
	$round( array( 'content' ), array( 'stage' => 'again' ) );
	$html = GuardNgin_Board::board();
	same( 'run: the last step', array( 'Checking and repairing', 'Last step: repairing what was found.', $n, 'To do' ), array( $words( $html )[0], $words( $html )[1], $words( $html )[3], $state( $html, 'content' ) ) );
	// A short round has only some areas, and some of them only in parts.
	$round( array_slice( $R::parts( 'daily' ), 1 ), array( 'kind' => 'daily' ) );
	$short = count( array_unique( array_map( static function ( $part ) {
		return GuardNgin_Runner::split( $part )[0];
	}, $R::parts( 'daily' ) ) ) );
	same( 'run: a short round', 1, preg_match( "~^Now: [\w -]+, 2 of $short\.$~", $words( GuardNgin_Board::board() )[1] ) );
	foreach ( array( 'it rests' => array( 'on' => time() - 600 ), 'only a change that a person started' => array( 'kind' => '' ), 'from an older version' => array( 'on' => null ) ) as $name => $more ) {
		$round( array( 'content' ), $more );
		same( "run: nothing turns: $name", array( array(), 0 ), array( GuardNgin_Board::run(), substr_count( GuardNgin_Board::board(), 'gn-running' ) ) );
	}
	delete_option( $R::ROUND );
	same( 'run: no round', array( array(), 0, 1 ), array( GuardNgin_Board::run(), substr_count( GuardNgin_Board::board(), 'gn-running' ), substr_count( GuardNgin_Board::board(), 'data-do="all"' ) ) );
	// The very first check, and nothing is known yet.
	delete_option( $R::RESULTS );
	$round( $all );
	same( 'run: the first one', array( 'Checking and repairing', "Now: Backup, 1 of $n." ), array_slice( $words( GuardNgin_Board::board() ), 0, 2 ) );
	delete_option( $R::ROUND );
} );

group( 'card: what turns is CSS, and only for who wants it', static function () {
	$css  = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' );
	$js   = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	// The key of a row is area-backup, not backup: else no area ever says "Checking" or "Waiting".
	same( 'card: the script finds the row of an area', array( 1, 0, true ), array( (int) ( false !== strpos( file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-board.php' ), "'area-' . " ) ), preg_match( '~\barea\( id \)~', $js ), false !== strpos( $js, "area( 'area-' + id )" ) ) );
	$calm = preg_replace( '~@media \(prefers-reduced-motion: no-preference\) \{.*?\n\}~s', '', $css );
	same( 'turn: nothing outside of the question', array( 2, 0, 0 ), array( substr_count( $css, 'animation: gn-turn' ), preg_match( '~animation:~', $calm ), preg_match( '~transition: stroke~', $calm ) ) );
	same( 'turn: the short piece is not there then, and the ring is', array( 1, 1 ), array( preg_match( '~\.gn-ring \.gn-run \{ display: none;~', $calm ), preg_match( '~\.gn-ring \.gn-fill \{ stroke~', $calm ) ) );
	same( 'turn: "checks did not run" is not there while they wait', array( 1, 1 ), array( substr_count( $css, '.gn-running ~ .gn-part [data-key="not_told"]' ), preg_match( "~add\( 'not_told'~", file_get_contents( GUARDNGIN_DIR . 'admin/class-guardngin-board.php' ) ) ) );
	same( 'turn: no timer for it in the script', array( 0, 0 ), array( substr_count( $js, 'setInterval' ), substr_count( $js, 'requestAnimationFrame' ) ) );
	same( 'turn: the card is the one of the server', array( 1, 1, 1 ), array( substr_count( $js, 'now.innerHTML = gn.run.card' ), preg_match( "~class=\"gn-now\"></p><p>Keep this page open\.</p>~", GuardNgin_Board::running() ), substr_count( GuardNgin_Board::running(), 'data-self' ) ? 0 : 1 ) );
	same( 'turn: after a reload it goes on where it was', array( 1, 1 ), array( substr_count( $js, 'all( place() )' ), substr_count( $js, "place( { at: id, failed: failed } );" ) ) );
	same( 'turn: without an answer the page is as before', 1, preg_match( '~over\(\);\s+remember\( true \);\s+recall\(\);~', $js ) );
} );

group( 'known: the paid UpdraftPlus', static function () {
	$t = 'GuardNgin_Tools';
	$f = 'updraftplus/updraftplus.php';
	same( 'known: the paid one, and no other', array( true, true, false, false, false, false, true ), array( $t::is_known( $f, '2.26.16.5' ), $t::is_known( $f, '3.1.2.24' ), $t::is_known( $f, '1.26.17' ), $t::is_known( $f, '2.1.0' ), $t::is_known( 'updraft/updraftplus.php', '2.26.16.5' ), $t::is_known( $f, null ), $t::is_known( 'wp-rocket/wp-rocket.php', '1' ) ) );
	is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0755, true );
	is_file( ABSPATH . 'wp-admin/includes/update.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	$was  = array( $GLOBALS['options'], isset( $GLOBALS['plugins'] ) ? $GLOBALS['plugins'] : null );
	$look = static function ( $version ) use ( $f ) {
		$GLOBALS['asked']   = array();
		$GLOBALS['server']  = static function ( $url ) {
			$GLOBALS['asked'][] = $url;
			return array( 'code' => 404, 'headers' => array(), 'body' => '' );
		};
		$GLOBALS['plugins'] = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ), $f => array( 'Name' => 'UpdraftPlus - Backup/Restore', 'Version' => $version ) );
		GuardNgin_Job::clock();
		$job = GuardNgin_Job::load( 'files' );
		do {
			$files = GuardNgin_Check_Files::plugins( $job );
		} while ( null === $files );
		GuardNgin_Job::clock( null );
		unset( $GLOBALS['server'] );
		$GLOBALS['site_options']['_site_transient_update_plugins'] = (object) array( 'response' => array(), 'no_update' => array() );
		$files = array_column( $files, null, 'id' );
		$all   = array_column( array_filter( GuardNgin_Check_Updates::compare() ), null, 'id' );
		return array( $files['files-plugins-unknown']['status'], count( array_unique( preg_grep( '~plugin-checksums/updraftplus~', $GLOBALS['asked'] ) ) ), isset( $all['updates-unknown'] ) ? $all['updates-unknown']['status'] : '' );
	};
	same( 'known: no riddle in files and updates', array( 'ok', 0, 'ok' ), $look( '2.26.16.5' ) );
	same( 'known: the free one is compared', array( 'info', 1, 'info' ), $look( '1.26.17' ) );
	list( $GLOBALS['options'], $GLOBALS['plugins'] ) = $was;
} );
