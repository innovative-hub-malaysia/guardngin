<?php
/**
 * Tests of two repairs: the editor for files in wp-admin is turned off, and a public name that is the login name gets another one.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/stub-people.php';
foreach ( GN_Share::brings( 'memory' ) as $gn_file ) {
	require_once $gn_file;
}

if ( ! function_exists( 'get_author_posts_url' ) ) {
	function get_author_posts_url( $id ) {
		return home_url( '/author/' . $id . '/' );
	}
}
if ( ! function_exists( 'clean_user_cache' ) ) {
	function clean_user_cache( $id ) {
		$GLOBALS['names_cleaned'][] = $id;
	}
}

/** The accounts of a website. Number => login, public name, role, and a number for a post of theirs. */
class Names_Db extends Fake_Db {
	public $people = array();
	/** What happens right before a name is written. @var callable|null */
	public $between = null;
	public function get_results( $q = null ) {
		$this->last_error = 'people' === $this->broken ? 'gone' : '';
		$sql              = is_array( $q ) ? $q[0] : $q;
		if ( $this->last_error ) {
			return array();
		}
		$row = static function ( $u ) {
			return clone $u;
		};
		if ( 0 === strpos( $sql, 'SELECT ID, user_login, display_name FROM wp_users WHERE ID IN' ) ) {
			preg_match( '~IN \( ([\d,]+) \)~', $sql, $m );
			return array_values( array_map( $row, array_intersect_key( $this->people, array_flip( explode( ',', $m[1] ) ) ) ) );
		}
		if ( false !== strpos( $sql, 'u.display_name = u.user_login' ) ) {
			$like = array_map( 'stripslashes', array_slice( $q[1][0], 1, -1 ) );
			return array_values( array_map( $row, array_filter( $this->people, static function ( $u ) use ( $like ) {
				return 0 === strcasecmp( $u->user_login, $u->display_name ) && in_array( '%"' . $u->role . '"%', $like, true );
			} ) ) );
		}
		return array();
	}
	public function get_row( $sql ) {
		foreach ( $this->people as $id => $u ) {
			if ( $u->post && preg_match( '~post_author IN \( (?:\d+,)*' . $id . '[, ]~', $sql ) ) {
				return (object) array( 'ID' => $u->post, 'post_author' => $id );
			}
		}
		return null;
	}
	public function update( $table, $new, $where ) {
		$this->between && call_user_func( $this->between, $where['ID'] );
		$u = $this->people[ $where['ID'] ];
		if ( 'wp_users' !== $table || $u->display_name !== $where['display_name'] ) {
			return 0;
		}
		$u->display_name = $new['display_name'];
		return 1;
	}
	/** Number => public name. */
	public function names() {
		return array_map( static function ( $u ) {
			return $u->display_name;
		}, $this->people );
	}
}

/** A website with these accounts: number => login, public name, role, number of a post. */
function names_site( $people, $meta = array(), $options = array() ) {
	$GLOBALS['options']       = $options + array( 'blogname' => 'Blue &amp; Green', 'default_role' => 'subscriber' );
	$GLOBALS['names_meta']    = $meta;
	$GLOBALS['names_cleaned'] = array();
	$GLOBALS['wpdb']          = new Names_Db();
	foreach ( $people as $id => $u ) {
		$GLOBALS['wpdb']->people[ $id ] = (object) array( 'ID' => (string) $id, 'user_login' => $u[0], 'display_name' => $u[1], 'role' => isset( $u[2] ) ? $u[2] : 'administrator', 'post' => isset( $u[3] ) ? $u[3] : 0 );
	}
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => str_repeat( 'page ', 50 ) );
	};
}

/** A website on which nobody has decided about the editor. $works = does a new request follow the switch? */
function editor_site( $works = true, $home = 200 ) {
	$GLOBALS['options'] = array();
	$GLOBALS['server']  = static function ( $url ) use ( $works, $home ) {
		if ( ! strpos( $url, 'admin-ajax.php' ) ) {
			$code = is_array( $home ) ? $home[ GuardNgin_Editor::is_on() ? 1 : 0 ] : $home;
			return array( 'code' => $code, 'headers' => array(), 'body' => str_repeat( 'page ', 50 ) );
		}
		preg_match( '~guardngin-editor=(\w+)$~', $url, $m );
		$ok = hash( 'sha256', $m[1] ) === get_transient( GuardNgin_Editor::KEY );
		return array( 'code' => 400, 'headers' => $ok && null !== $works ? array( 'X-GuardNgin-Editor' => $works && GuardNgin_Editor::is_on() ? 'off' : 'on' ) : array(), 'body' => '0' );
	};
}

group( 'editor: what a new request does', static function () {
	$on  = 'update_option( "guardngin_no_editor", "1" );';
	$look = '$ask = apply_filters( "map_meta_cap", array( "edit_plugins" ), "edit_plugins", 1 ); $is = array( $ask[0], GuardNgin_Editor::state(), defined( "DISALLOW_FILE_EDIT" ) ); isset( $says ) && $is[] = $says;';
	$late = '$says = ""; set_error_handler( static function ( $n, $text ) use ( &$says ) { $says .= $text; return true; } ); add_action( "a_late_plugin", static function () { define( "DISALLOW_FILE_EDIT", %s ); } ); do_action( "a_late_plugin" );';
	$see  = static function ( $before, $after, $then = '' ) use ( $look ) {
		return memory_seen( array(), $before, $after . ' do_action( "wp_loaded" );' . $then, '', $look );
	};
	same( 'request: the switch is off, nothing is refused', array( 'edit_plugins', '', false ), $see( '', '' ) );
	same( 'request: on, and the constant stays free', array( 'do_not_allow', 'guardngin', false ), $see( '', $on ) );
	same( 'request: wp-config.php says no', array( 'edit_plugins', 'open', true ), $see( 'define( "DISALLOW_FILE_EDIT", false );', $on ) );
	same( 'request: wp-config.php says yes', array( 'edit_plugins', 'closed', true ), $see( 'define( "DISALLOW_FILE_EDIT", true );', '' ) );
	foreach ( array( 'true' => 'closed', 'false' => 'open' ) as $value => $state ) {
		same( "request: another plugin sets it after all others, $value, and PHP says nothing", array( 'edit_plugins', $state, true, '' ), $see( '', $on, sprintf( $late, $value ) ) );
	}
	same( 'request: no other right', array( 'edit_posts' ), GuardNgin_Editor::refuse( array( 'edit_posts' ), 'edit_post' ) );
	same( 'request: GuardNgin is off in this request', 'edit_plugins', $see( '', $on . ' GuardNgin_Quiet::over( true );' )[0] );
} );

group( 'editor: the fix', static function () {
	$F = 'GuardNgin_Fixes';
	$E = 'GuardNgin_Editor';
	$i = static function () use ( $E ) {
		$i = GuardNgin_Editor_Off::item();
		return array( $i['status'], $i['fix'] );
	};
	same( 'editor: this PHP has no constant, so the tests can fail', false, defined( 'DISALLOW_FILE_EDIT' ) );
	editor_site();
	same( 'editor: open', array( 'fix', 'editor-off' ), $i() );
	$r = $F::apply( 'editor-off', 'automatic' );
	same( 'editor: done', array( true, 'guardngin', array( 'ok', '' ), false ), array( $r['ok'], $E::state(), $i(), get_option( '_transient_' . $E::KEY ) ) );
	$notes = get_option( GuardNgin_Watch::NOTES );
	same( 'editor: the watch knows it', 0, $notes['list']['settings:editor']['value'] );
	same( 'editor: once more changes nothing', array( false, 'guardngin' ), array( $F::apply( 'editor-off', 'automatic' )['ok'], $E::state() ) );
	$line = $F::log()[0];
	same( 'editor: Undo', array( true, '', array( 'info', '' ) ), array( $F::undo( $line['key'] )['ok'], $E::state(), $i() ) );
	$notes = get_option( GuardNgin_Watch::NOTES );
	same( 'editor: the watch knows that too', 1, $notes['list']['settings:editor']['value'] );
	// What does not work goes back.
	foreach ( array(
		'the switch has no effect'  => array( false, 200, 'still on' ),
		'no answer about the switch' => array( null, 200, 'could not see' ),
		'the website broke after it' => array( true, array( 200, 500 ), 'answers 500 after' ),
		'the website was broken'    => array( true, 500, 'answers 500 before' ),
	) as $name => list( $works, $home, $say ) ) {
		editor_site( $works, $home );
		$r = $F::apply( 'editor-off', 'automatic' );
		same( "editor: $name", array( false, '', 1, false ), array( $r['ok'], $E::state(), substr_count( $r['message'], $say ), $F::is_open( 'editor-off' ) ) );
	}
	// Stopped after the note, before and after the switch.
	foreach ( array( 'before' => '', 'after' => '1' ) as $name => $is ) {
		foreach ( array( 1 => array( true, 'guardngin' ), 9 => array( false, '' ) ) as $tries => $want ) {
			editor_site();
			$GLOBALS['options'] = array( $F::LOG => array( array( 'key' => 'k', 'time' => time() - 200, 'fix' => 'editor-off', 'by' => 'automatic', 'ok' => false, 'message' => 'x', 'undone' => 0, 'old' => array(), 'new' => array( 'editor' => 1 ), 'open' => 1 === $tries ? 0 : $F::TRIES ) ) ) + ( $is ? array( $E::OPTION => '1' ) : array() );
			$F::finish_open();
			same( "editor: stopped $name the switch, try $tries", array_merge( $want, array( false ) ), array( $F::log()[0]['ok'], $E::state(), $F::is_open( 'editor-off' ) ) );
			1 === $tries && same( "editor: stopped $name the switch, Undo is there", array( true, '' ), array( $F::undo( 'k' )['ok'], $E::state() ) );
		}
	}
	// A network: one switch, and only the main website has it.
	editor_site();
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['main_site']      = false;
	same( 'editor: network, another website', array( array( 'ask', '' ), false, '' ), array( $i(), $F::apply( 'editor-off', 'automatic' )['ok'], $E::state() ) );
	$GLOBALS['main_site'] = true;
	same( 'editor: network, the main one', array( array( 'fix', 'editor-off' ), true, '1', false ), array( $i(), $F::apply( 'editor-off', 'automatic' )['ok'], get_site_option( $E::OPTION ), get_option( $E::OPTION ) ) );
	same( 'editor: network, the watch of the main one counts it', true, $E::is_closed() );
	$GLOBALS['main_site'] = false;
	same( 'editor: network, the other one is closed too, and its watch sees no change', array( 'guardngin', false ), array( $E::state(), $E::is_closed() ) );
	$GLOBALS['main_site']      = null;
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['site_options']   = array();
	$GLOBALS['server']         = null;
} );

group( 'names: who, and which name', static function () {
	$N    = 'GuardNgin_Names';
	$keep = $GLOBALS['wpdb'];
	names_site(
		array(
			1  => array( 'kim88', 'kim88' ),
			2  => array( 'mia', 'mia', 'editor' ),
			3  => array( 'ana', 'Ana', 'author' ),
			4  => array( 'joe', 'Joe Tan', 'author' ),
			5  => array( 'buyer', 'buyer', 'customer' ),
			6  => array( 'guest', 'guest', 'subscriber' ),
			7  => array( 'tom@shop.test', 'tom@shop.test', 'shop_manager' ),
			8  => array( 'sam', 'sam', 'contributor' ),
		),
		array( 1 => array( 'first_name' => ' Kim ', 'last_name' => 'Tan' ), 2 => array( 'first_name' => 'Mia' ), 7 => array( 'first_name' => 'tom@shop.test' ), 8 => array( 'last_name' => "O'Neil" ) )
	);
	$p = $N::people();
	same( 'names: first and last name, or the name of the website', array( 1 => array( 'kim88', 'Kim Tan' ), 2 => array( 'mia', 'Blue & Green' ), 7 => array( 'tom@shop.test', 'Blue & Green' ), 8 => array( 'sam', "O'Neil" ) ), $p['todo'] );
	same( 'names: a name that somebody wrote is for a person, customers are left alone', array( array( 'ana' ), array() ), array( $p['ask'], $p['kept'] ) );
	$i = $N::item();
	same( 'names: the point', array( 'fix', 'public-name', 'The public name shows the login name: 4' ), array( $i['status'], $i['fix'], $i['title'] ) );
	$GLOBALS['options'] = array( 'users_can_register' => '1', 'default_role' => 'contributor' ) + $GLOBALS['options'];
	same( 'names: strangers who register as contributor are members', array( 1, 2, 7 ), array_keys( $N::people()['todo'] ) );
	names_site( array( 1 => array( 'acme', 'acme' ) ), array(), array( 'blogname' => 'ACME' ) );
	same( 'names: the website has the name of the login', array( 'ask', '' ), array( $N::item()['status'], $N::item()['fix'] ) );
	$r = GuardNgin_Fixes::apply( 'public-name', 'automatic' );
	same( 'names: so nothing changes', array( false, array( 1 => 'acme' ) ), array( $r['ok'], $GLOBALS['wpdb']->names() ) );
	names_site( array( 1 => array( 'kim', 'Kim Tan' ) ) );
	same( 'names: all fine', null, $N::item() );
	$GLOBALS['wpdb']->broken = 'people';
	same( 'names: the database does not answer', array( null, null, 1 ), array( $N::people(), $N::item(), substr_count( GuardNgin_Fixes::apply( 'public-name', 'automatic' )['message'], 'did not answer' ) ) );
	names_site( array( 1 => array( 'kim88', 'kim88' ) ) );
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['main_site']      = false;
	same( 'names: in a network the main website does it', array( 'ask', false, array( 1 => 'kim88' ) ), array( $N::item()['status'], GuardNgin_Fixes::apply( 'public-name', 'automatic' )['ok'], $GLOBALS['wpdb']->names() ) );
	$GLOBALS['main_site']      = null;
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['wpdb']           = $keep;
} );

group( 'names: the fix, and Undo for each person', static function () {
	$F    = 'GuardNgin_Fixes';
	$N    = 'GuardNgin_Names';
	$keep = $GLOBALS['wpdb'];
	$all  = array( 1 => array( 'kim88', 'kim88', 'administrator', 70 ), 2 => array( 'mia', 'mia', 'editor' ), 3 => array( 'joe', 'joe', 'author' ) );
	$meta = array( 1 => array( 'first_name' => 'Kim', 'last_name' => 'Tan' ) );
	names_site( $all, $meta );
	$GLOBALS['asked'] = array();
	$r                = $F::apply( 'public-name', 'automatic' );
	$new              = array( 1 => 'Kim Tan', 2 => 'Blue & Green', 3 => 'Blue & Green' );
	same( 'names: all of them', array( true, $new, array( 1, 2, 3 ) ), array( $r['ok'], $GLOBALS['wpdb']->names(), $GLOBALS['names_cleaned'] ) );
	same( 'names: before and after it looked at the home page, a post and its author', 6, count( $GLOBALS['asked'] ) );
	$log = $F::log();
	same( 'names: a line for each, all done', array( array( true, true, true ), 3, 0 ), array( array_column( $log, 'ok' ), count( array_unique( array_column( $log, 'key' ) ) ), count( array_filter( array_column( $log, 'open' ), 'is_int' ) ) ) );
	same( 'names: each line has its person', array( array( 1 ), array( 2 ), array( 3 ) ), array_map( static function ( $l ) {
		return array_keys( $l['new']['people'] );
	}, $log ) );
	same( 'names: an event for each', 3, count( wp_list_filter( GuardNgin_Events::all(), array( 'id' => 'public-name' ) ) ) );
	same( 'names: one repair, not three', 1, $F::did() );
	// Undo of one.
	$r = $F::undo( $log[1]['key'] );
	same( 'names: Undo of the second one only', array( true, array( 1 => 'Kim Tan', 2 => 'mia', 3 => 'Blue & Green' ) ), array( $r['ok'], $GLOBALS['wpdb']->names() ) );
	same( 'names: that one stays so, and the fix goes on for others', array( array( 'mia' ), array(), null, 'info' ), array( $N::people()['kept'], $N::people()['todo'], $F::off( 'public-name' ), $N::item()['status'] ) );
	$GLOBALS['wpdb']->people[4] = (object) array( 'ID' => '4', 'user_login' => 'new', 'display_name' => 'new', 'role' => 'editor', 'post' => 0 );
	same( 'names: a new person', array( true, 'mia', 'Blue & Green' ), array( $F::apply( 'public-name', 'automatic' )['ok'], $GLOBALS['wpdb']->people[2]->display_name, $GLOBALS['wpdb']->people[4]->display_name ) );
	// Somebody changed it since.
	$GLOBALS['wpdb']->people[1]->display_name = 'Kim T.';
	$r = $F::undo( $log[0]['key'] );
	same( 'names: changed since, Undo touches nothing', array( false, 'Kim T.', 0 ), array( $r['ok'], $GLOBALS['wpdb']->people[1]->display_name, $F::log()[0]['undone'] ) );
	$GLOBALS['wpdb']->people = array();
	same( 'names: the account is gone', false, $F::undo( $log[2]['key'] )['ok'] );
	// No login, no name and no email in what is saved for Undo.
	same( 'names: only numbers and sums are saved', 0, preg_match( '~kim|lee|joe|Green~i', json_encode( array( get_option( $N::DONE ), array_column( $log, 'new' ), array_column( $log, 'old' ) ) ) ) );

	// Worse after it.
	foreach ( array( 'an error' => array( 500, 'x' ), 'half a page' => array( 200, 'x' ) ) as $name => list( $code, $body ) ) {
		names_site( $all, $meta );
		$old               = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url ) use ( $old, $code, $body ) {
			return 'kim88' === $GLOBALS['wpdb']->people[1]->display_name ? $old( $url ) : array( 'code' => $code, 'headers' => array(), 'body' => $body );
		};
		$r = $F::apply( 'public-name', 'automatic' );
		same( "names: $name after it, all old names are back", array( false, array( 1 => 'kim88', 2 => 'mia', 3 => 'joe' ), false, 1 ), array( $r['ok'], $GLOBALS['wpdb']->names(), get_option( $N::DONE ), count( $F::log() ) ) );
	}
	// lane gentle: in a request of the timer, 2 seconds after its start. All pages when there is time for them, on a slow website the home page.
	foreach ( array( array( 1, 6 ), array( 2.5, 6 ), array( 7.3, 2 ), array( 9, 2 ), array( 2.5, 4, 4 ) ) as $one ) {
		// The last one: pages usually take 2.5 seconds, but now there are visitors, and they take longer.
		list( $need, $count ) = $one;
		names_site( $all, $meta );
		update_option( GuardNgin_Pace::OPTION, array( $need, $need, $need ) );
		$need              = isset( $one[2] ) ? $one[2] : $need;
		$GLOBALS['asked']  = array();
		$old               = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $old, $need ) {
			$GLOBALS['slept'] += min( $need, $args['timeout'] );
			return $need > $args['timeout'] ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : $old( $url );
		};
		rested();
		GuardNgin_Job::$from = GuardNgin_Rules::now() - 2;
		$r                   = $F::apply( 'public-name', 'automatic' );
		same( "names: pages of $need seconds, and no rest in the middle", array( true, $new, $count, true ), array( $r['ok'], $GLOBALS['wpdb']->names(), count( $GLOBALS['asked'] ), 0 < GuardNgin_Job::left() ) );
		same( "names: pages of $need seconds, the website rests after it", true, GuardNgin_Pace::wait() > 0.9 * $need * $count );
		GuardNgin_Job::$from = null;
	}
	rested();
	// Somebody saves the profile between reading and writing.
	names_site( $all, $meta );
	$GLOBALS['wpdb']->between = static function ( $id ) {
		2 === (int) $id && $GLOBALS['wpdb']->people[2]->display_name = 'Mia Wong';
	};
	$F::apply( 'public-name', 'automatic' );
	same( 'names: the name of a person wins', array( 1 => 'Kim Tan', 2 => 'Mia Wong', 3 => 'Blue & Green' ), $GLOBALS['wpdb']->names() );
	same( 'names: and has no line', array( 1, 3 ), get_option( $N::DONE ) );
	$GLOBALS['wpdb'] = $keep;
} );

group( 'names: stopped half-way, and many', static function () {
	$F    = 'GuardNgin_Fixes';
	$N    = 'GuardNgin_Names';
	$keep = $GLOBALS['wpdb'];
	$sum  = static function ( $name ) {
		return substr( sha1( $name ), 0, 12 );
	};
	$open = static function ( $open ) use ( $F, $sum ) {
		names_site( array( 1 => array( 'kim88', 'Blue & Green' ), 2 => array( 'mia', 'mia' ), 3 => array( 'joe', 'Blue & Green' ) ) );
		$GLOBALS['options'][ $F::LOG ] = array( array( 'key' => 'k', 'time' => time() - 200, 'fix' => 'public-name', 'by' => 'automatic', 'ok' => false, 'message' => 'x', 'undone' => 0, 'old' => array(), 'new' => array( 'people' => array_fill_keys( array( 1, 2, 3 ), $sum( 'Blue & Green' ) ) ), 'open' => $open ) );
		$F::finish_open();
	};
	$open( 0 );
	same( 'stopped: who has the new name keeps it, each with a line', array( array( true, true ), array( 'k', 'k-1' ), array( 1, 3 ), false ), array( array_column( $F::log(), 'ok' ), array_column( $F::log(), 'key' ), get_option( $N::DONE ), $F::is_open( 'public-name' ) ) );
	same( 'stopped: Undo of both', array( true, true, array( 1 => 'kim88', 2 => 'mia', 3 => 'joe' ) ), array( $F::undo( 'k' )['ok'], $F::undo( 'k-1' )['ok'], $GLOBALS['wpdb']->names() ) );
	same( 'stopped: the third one has its turn in the next round', array( 2 ), array_keys( $N::people()['todo'] ) );
	$open( $F::TRIES );
	same( 'stopped every time: the old names are back', array( array( false ), array( 1 => 'kim88', 2 => 'mia', 3 => 'joe' ) ), array( array_column( $F::log(), 'ok' ), $GLOBALS['wpdb']->names() ) );

	$many = array();
	for ( $n = 1; $n <= 45; $n++ ) {
		$many[ $n ] = array( "user$n", "user$n", 'author' );
	}
	names_site( $many );
	$left = array();
	for ( $n = 0; $n < 3; $n++ ) {
		$GLOBALS['options'][ $F::ROUNDS ] = array( 'security-display-name' => 1 );
		$F::apply( 'public-name', 'automatic' );
		$left[] = count( $N::people()['todo'] );
		$wait[] = count( (array) get_option( $F::ROUNDS ) );
	}
	same( 'many: in parts, and a part is no point that stays', array( array( 25, 5, 0 ), array( 0, 0, 1 ), 45 ), array( $left, $wait, count( $F::log() ) ) );
	$GLOBALS['wpdb']   = $keep;
	$GLOBALS['server'] = null;
	unset( $GLOBALS['names_meta'] );
} );
