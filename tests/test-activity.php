<?php
/**
 * lane activity. The Activity log: who logged in, who changed what. What is never in it is as important as what is.
 *
 * @package GuardNgin
 */

// The accounts, the roles and the kinds of pages are its own, and other parts have stand-ins with the same names. So together with them it runs in a PHP of its own.
if ( array( 'activity' ) !== $parts ) {
	group( 'activity: in a PHP of its own', static function () {
		$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' activity 2>&1' );
		same( 'activity: all of it', 1, preg_match( '~^[1-9]\d+ passed, 0 failed\s*$~', $out ) ? 1 : $out );
	} );
	return;
}

require_once __DIR__ . '/redirect-db.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-activity.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-noted.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-activities.php';
foreach ( array( 'ui', 'history' ) as $activity_file ) {
	require_once GUARDNGIN_DIR . "admin/class-guardngin-$activity_file.php";
}

if ( ! class_exists( 'WP_User', false ) ) {
	/** A user, with the few things that are asked. */
	class WP_User {
		public $ID;
		public $user_login;
		public $user_email;
		public $user_pass = 'old';
		public $roles;
		public function __construct( $id, $login, $role, $email = '' ) {
			$this->ID         = $id;
			$this->user_login = $login;
			$this->roles      = $role ? array( $role ) : array();
			$this->user_email = $email ? $email : "$login@example.com";
		}
		public function has_cap( $c ) {
			$role = $this->roles ? get_role( $this->roles[0] ) : null;
			return $role && ! empty( $role->capabilities[ $c ] );
		}
	}
}
if ( ! class_exists( 'WP_Term', false ) ) {
	class WP_Term {
		public $name;
		public function __construct( $name ) {
			$this->name = $name;
		}
	}
}
$activity_code = array(
	'get_userdata'           => 'return isset( $GLOBALS["act_users"][ $a ] ) ? $GLOBALS["act_users"][ $a ] : false;',
	'get_user_by'            => 'foreach ( $GLOBALS["act_users"] as $u ) { if ( strtolower( $b ) === strtolower( "email" === $a ? $u->user_email : $u->user_login ) ) { return $u; } } return false;',
	'get_post_type_object'   => '$all = array( "post" => array( "Post", "Posts", true ), "page" => array( "Page", "Pages", true ), "product" => array( "Product", "Products", true ), "et_pb_layout" => array( "Layout", "Layouts", false ), "shop_order" => array( "Order", "Orders", false ), "flamingo_inbound" => array( "Message", "Messages", false ), "attachment" => array( "Media", "Media", true ), "revision" => array( "Revision", "Revisions", false ) ); return isset( $all[ $a ] ) ? (object) array( "public" => $all[ $a ][2], "labels" => (object) array( "singular_name" => $all[ $a ][0], "name" => $all[ $a ][1] ) ) : null;',
	'translate_user_role'    => 'return $a;',
	'wp_roles'               => 'return new Activity_Roles();',
	'get_term'               => 'return new WP_Term( "Main menu" );',
	'wp_get_nav_menu_object' => 'return new WP_Term( "Main menu" );',
	'doing_filter'           => 'return ! empty( $GLOBALS["act_filter"] ) && $a === $GLOBALS["act_filter"];',
	'get_the_title'          => 'return "A picture";',
	'get_stylesheet'         => 'return "theme";',
);
/** Names of the roles. */
class Activity_Roles {
	public function get_names() {
		return array( 'editor' => 'Editor', 'administrator' => 'Administrator', 'subscriber' => 'Subscriber' );
	}
}
foreach ( $activity_code as $activity_name => $activity_body ) {
	if ( ! function_exists( $activity_name ) ) {
		eval( "function $activity_name( \$a = null, \$b = null, \$c = null ) { $activity_body }" ); // phpcs:ignore Squiz.PHP.Eval -- only when no test before has it.
	}
}

/** With the two tables of the users, for the question who is confirmed. */
class Activity_Db extends Redirect_Db {
	public $users    = 'wp_users';
	public $usermeta = 'wp_usermeta';
	public function __construct() {
		parent::__construct();
		$this->query( 'CREATE TABLE wp_users (ID INTEGER, user_login TEXT, user_email TEXT, user_pass TEXT, user_registered TEXT)' );
		$this->query( 'CREATE TABLE wp_usermeta (user_id INTEGER, meta_key TEXT, meta_value TEXT)' );
	}
}

/** A website with its people and an empty table. */
function activity_new() {
	$db = new Activity_Db();

	$GLOBALS['wpdb']      = $db;
	unset( $GLOBALS['options']['guardngin_activity'] );
	$GLOBALS['act_users'] = array(
		1 => new WP_User( 1, 'anna', 'administrator' ),
		2 => new WP_User( 2, 'ben', 'editor' ),
		9 => new WP_User( 9, 'carla', 'customer' ),
	);
	activity_as( 1 );
	activity_start();
	return $db;
}

/** The hooks of a new request. */
function activity_start() {
	$GLOBALS['hooks'] = array();
	GuardNgin_Activity::init();
	GuardNgin_Activity::settings();
}

/** Somebody is logged in. 0 = nobody. */
function activity_as( $id ) {
	$GLOBALS['stub_user']   = array( 'id' => $id, 'caps' => array() );
	$GLOBALS['stub_person'] = $id ? $GLOBALS['act_users'][ $id ] : null;
}

/** The end of the request. */
function activity_end() {
	do_action( 'shutdown' );
	activity_start();
}

/** All lines: "login who act name, more xN". */
function activity_is() {
	$out = array();
	foreach ( array_reverse( GuardNgin_Activities::all( 0, array(), '', 0, 1000 ) ) as $r ) {
		$out[ $r['id'] ] = trim( "$r[login] $r[who] $r[act]" ) . ( '' === $r['name'] ? '' : " $r[name]" ) . ( '' === $r['more'] ? '' : ", $r[more]" ) . ( $r['n'] > 1 ? " x$r[n]" : '' );
	}
	ksort( $out );
	return array_values( $out );
}

/** A post goes from one state to another. */
function activity_post( $new, $old, $id = 5, $type = 'page', $title = 'About' ) {
	do_action( 'transition_post_status', $new, $old, (object) array( 'ID' => $id, 'post_type' => $type, 'post_title' => $title, 'post_status' => $new ) );
}

group( 'activity: logins', static function () {
	$db                     = activity_new();
	$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
	activity_as( 0 );
	$u = $GLOBALS['act_users'];
	do_action( 'wp_login', 'anna', $u[1] );
	do_action( 'wp_login', 'carla', $u[9] );
	activity_end();
	foreach ( array( 'ben', 'BEN', 'ben@example.com', 'carla', 'nobody-here', 'my-password', '' ) as $name ) {
		do_action( 'wp_login_failed', $name );
		activity_end();
	}
	do_action( 'wp_logout', 2 );
	do_action( 'wp_logout', 9 );
	activity_end();
	same( 'logins: only who can work in wp-admin; what was typed is never kept', array( 'anna site login', 'ben none login-no x3', 'ben site logout' ), activity_is() );
	same( 'logins: an address only for a login that worked', array( '203.0.113.5', '', '' ), array_column( array_reverse( GuardNgin_Activities::all( 0, array(), '', 0, 9 ) ), 'ip' ) );
	$_SERVER = array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4' ) + $_SERVER;
	do_action( 'wp_login', 'ben', $u[2] );
	activity_end();
	same( 'logins: the address of a program in front of the website says nothing', '', GuardNgin_Activities::all( 0, array( 'login' ), '', 0, 9 )[0]['ip'] );
	$GLOBALS['options']['guardngin_activity']['since'] = 1;
	same( 'logins: a wrong password is nobody\'s work, also for an account of the maintenance', array( 0, 1 ), array( count( array_filter( array_column( GuardNgin_Activities::all( 0, array( 'login-no' ), '', 0, 9 ), 'who' ), static function ( $who ) {
		return 'none' !== $who;
	} ) ), substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-noted.php' ), "self::add( 'login-no'" ) ) );
	same( 'table: InnoDB', array( 'wp_guardngin_activity' => 'InnoDB' ), $db->types );
} );

group( 'activity: pages, posts, products', static function () {
	$db = activity_new();
	activity_post( 'auto-draft', 'new' );
	activity_post( 'draft', 'auto-draft' );
	activity_post( 'inherit', 'new', 6, 'revision' );
	activity_end();
	activity_post( 'publish', 'draft' );
	activity_post( 'publish', 'publish' );
	activity_end();
	$n = count( $db->asked );
	activity_post( 'publish', 'publish', 5, 'page', 'About us' );
	activity_end();
	activity_post( 'publish', 'publish', 5, 'page', 'About us' );
	activity_end();
	same( 'content: one write for each request', 2, count( preg_grep( '~^(INSERT|UPDATE|DELETE)~', array_slice( $db->asked, $n ) ) ) );
	activity_post( 'draft', 'publish' );
	activity_end();
	activity_post( 'trash', 'draft' );
	activity_end();
	activity_post( 'draft', 'trash' );
	activity_end();
	do_action( 'deleted_post', 5, (object) array( 'ID' => 5, 'post_type' => 'page', 'post_title' => '', 'post_status' => 'draft' ) );
	foreach ( array( 'shop_order', 'flamingo_inbound', 'attachment', 'unknown' ) as $type ) {
		activity_post( 'publish', 'new', 7, $type );
	}
	activity_post( 'publish', 'new', 8, 'et_pb_layout', 'Header' );
	activity_end();
	same( 'content: each step once, and no order, message, revision or media file', array( 'anna site made About, Page', 'anna site published About, Page', 'anna site changed About us, Page x2', 'anna site hidden About, Page', 'anna site trashed About, Page', 'anna site back About, Page', 'anna site gone (no title), Page', 'anna site published Header, Layout' ), activity_is() );

	activity_new();
	foreach ( array( array( 'private', 'publish' ), array( 'private', 'private' ), array( 'publish', 'private' ), array( 'private', 'draft' ), array( 'draft', 'private' ), array( 'private', 'auto-draft' ), array( 'pending', 'publish' ), array( 'future', 'draft' ) ) as $n => $x ) {
		activity_post( $x[0], $x[1], 20 + $n );
		activity_end();
	}
	same( 'private: a page that visitors do not see any more was not published', array( 'hidden', 'changed', 'published', 'changed', 'changed', 'made', 'hidden', 'changed' ), array_column( array_reverse( GuardNgin_Activities::all( 0, array(), '', 0, 99 ) ), 'act' ) );
	activity_new();
	activity_post( 'publish', 'publish', 5, 'page', 'Price <100 &amp; <b>more</b> &lt;5' );
	activity_end();
	same( 'name: a tag goes, a smaller-than sign stays', array( 'anna site changed Price <100 & more <5, Page' ), activity_is() );

	activity_new();
	for ( $i = 1; $i <= 20; $i++ ) {
		activity_post( 'trash', 'publish', $i, 'product', "Shoe $i" );
	}
	activity_end();
	same( 'many: twenty are twenty lines', 20, count( activity_is() ) );
	activity_new();
	for ( $i = 1; $i <= 21; $i++ ) {
		activity_post( 'trash', 'publish', $i, 'product', "Shoe $i" );
	}
	activity_end();
	same( 'many: more are one with the number', array( 'anna site trashed, Product x21' ), activity_is() );
} );

group( 'activity: who is never in it', static function () {
	activity_new();
	foreach ( array( 0, 9 ) as $id ) {
		activity_as( $id );
		activity_post( 'publish', 'new' );
		do_action( 'user_register', 9 );
		do_action( 'profile_update', 9, (object) array( 'user_email' => 'x@example.com', 'user_pass' => 'x' ) );
		do_action( 'wp_set_password', 'secret', 9, $GLOBALS['act_users'][9] );
		do_action( 'deleted_user', 9, null, $GLOBALS['act_users'][9] );
		do_action( 'updated_option', 'widget_text', 1, 2 );
		do_action( 'wp_update_nav_menu', 3 );
		activity_end();
	}
	same( 'never: visitors and customers, also when a plugin writes something in their request', array(), activity_is() );
	$GLOBALS['stub_timer'] = true;
	activity_as( 0 );
	activity_post( 'publish', 'publish' );
	activity_post( 'publish', 'future', 6 );
	activity_end();
	$GLOBALS['stub_timer'] = false;
	same( 'timer: only what was planned', array( 'wp published About, Page' ), activity_is() );
	activity_as( 1 );
	GuardNgin_Events::own( static function () {
		activity_post( 'trash', 'publish' );
		do_action( 'activated_plugin', 'x/x.php' );
		do_action( 'update_option_blogname', 'a', 'b', 'blogname' );
	}, 'test' );
	activity_end();
	same( 'GuardNgin itself: its work stands in the other places', 1, count( activity_is() ) );
	activity_as( 0 );
	$GLOBALS['act_users'][4] = new WP_User( 4, 'eve', 'administrator' );
	do_action( 'user_register', 4 );
	activity_end();
	same( 'but: an administrator that comes while nobody is logged in is', 'none user-new eve, Administrator', activity_is()[1] );
} );

/** A handler of a request in the background, as Action Scheduler has it. */
class Activity_Background {
	public function maybe_handle() {}
}

group( 'activity: work in the background', static function () {
	activity_new();
	$one = static function ( $method, $inside = true ) {
		$GLOBALS['wp_filter'] = array( 'wp_ajax_as_async' => (object) array( 'callbacks' => array( 10 => array( array( 'function' => array( new Activity_Background(), $method ) ) ) ) ) );
		$GLOBALS['stub_ajax'] = true;
		$_REQUEST             = array( 'action' => 'as_async' );
		$GLOBALS['doing']     = $inside ? 'wp_ajax_as_async' : 'admin_init';
		activity_post( 'publish', 'publish', 1 );
		activity_post( 'publish', 'future', 2 );
		do_action( 'activated_plugin', 'x/x.php' );
		$GLOBALS['doing'] = '';
		activity_end();
		$GLOBALS['stub_ajax'] = false;
		$_REQUEST             = array();
		unset( $GLOBALS['wp_filter'] );
	};
	$one( 'maybe_handle' );
	same( 'background: the cookie is there, and it is not the work of that person', array( 'wp published About, Page', 'wp plugin-on x' ), activity_is() );
	$one( 'save' );
	same( 'background: another request of the same kind is', array( 'anna site changed About, Page', 'anna site published About, Page', 'anna site plugin-on x' ), array_slice( activity_is(), 2 ) );
	activity_new();
	$one( 'maybe_handle', false );
	same( 'background: its name in an address hides nothing that another plugin does before it', array( 'anna site changed About, Page', 'anna site published About, Page', 'anna site plugin-on x' ), activity_is() );
} );

group( 'activity: other roles', static function () {
	activity_new();
	$ben = $GLOBALS['act_users'][2];
	// As WordPress does it: the user has the new roles already, then come the hooks.
	$ben->roles = array( 'editor', 'administrator' );
	do_action( 'add_user_role', 2, 'administrator' );
	activity_end();
	$ben->roles = array( 'editor' );
	do_action( 'remove_user_role', 2, 'administrator' );
	activity_end();
	$ben->roles = array( 'administrator' );
	do_action( 'remove_user_role', 2, 'editor' );
	do_action( 'add_user_role', 2, 'administrator' );
	do_action( 'set_user_role', 2, 'administrator', array( 'editor' ) );
	activity_end();
	$ben->roles = array( 'administrator', 'editor' );
	do_action( 'add_user_role', 2, 'editor' );
	$ben->roles = array( 'administrator' );
	do_action( 'remove_user_role', 2, 'editor' );
	activity_end();
	do_action( 'granted_super_admin', 2 );
	activity_end();
	do_action( 'revoked_super_admin', 2 );
	activity_end();
	$carla        = $GLOBALS['act_users'][9];
	$carla->roles = array( 'customer', 'subscriber' );
	do_action( 'add_user_role', 9, 'subscriber' );
	activity_end();
	$carla->roles = array( 'administrator' );
	do_action( 'add_user_role', 9, 'administrator' );
	do_action( 'set_user_role', 9, 'administrator', array() );
	do_action( 'user_register', 9 );
	activity_end();
	same( 'roles: a second one, one less, another one, there and back, super admin, a new user', array( 'anna site user-role ben, Editor to Editor, Administrator', 'anna site user-role ben, Editor, Administrator to Editor', 'anna site user-role ben, Editor to Administrator', 'anna site user-role ben, Super Admin', 'anna site user-role ben, Not Super Admin any more', 'anna site user-new carla, Administrator' ), activity_is() );
} );

group( 'activity: a network', static function () {
	activity_new();
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['blogs']          = array( 1 => $GLOBALS['options'], 2 => array() );
	activity_post( 'publish', 'new' );
	activity_end();
	same( 'network: the line has its website', array( 'anna site published About, Page' ), activity_is() );
	GuardNgin_Activities::put( array( array( 'act' => 'login', 'thing' => '', 'name' => '', 'more' => '', 'user' => 1, 'login' => 'anna', 'who' => 'site', 'ip' => '', 'mail' => '', 'n' => 1 ) ), true );
	unset( $GLOBALS['options']['guardngin_activity'] );
	$n = count( $GLOBALS['wpdb']->asked );
	GuardNgin_Activities::put( array( array( 'act' => 'login', 'thing' => '', 'name' => '', 'more' => '', 'user' => 1, 'login' => 'anna', 'who' => 'site', 'ip' => '', 'mail' => '', 'n' => 1 ) ), true );
	same( 'network: a website without GuardNgin gets no table', $n, count( $GLOBALS['wpdb']->asked ) );
	$GLOBALS['stub_multisite'] = false;
} );

group( 'activity: people', static function () {
	activity_new();
	$u = $GLOBALS['act_users'];
	do_action( 'set_user_role', 2, 'editor', array() );
	do_action( 'user_register', 2 );
	activity_end();
	same( 'people: a new one is one line', array( 'anna site user-new ben, Editor' ), activity_is() );
	do_action( 'profile_update', 2, (object) array( 'user_email' => 'BEN@example.com', 'user_pass' => 'old' ) );
	activity_end();
	same( 'people: a name or a text about oneself is nothing', 1, count( activity_is() ) );
	do_action( 'profile_update', 2, (object) array( 'user_email' => 'before@example.com', 'user_pass' => 'other' ) );
	do_action( 'set_user_role', 2, 'administrator', array( 'editor' ) );
	do_action( 'set_user_role', 2, 'editor', array( 'editor' ) );
	activity_end();
	$GLOBALS['act_filter'] = 'authenticate';
	do_action( 'wp_set_password', 'the-secret', 1, $u[1] );
	$GLOBALS['act_filter'] = '';
	do_action( 'wp_set_password', 'the-secret', 1, $u[1] );
	do_action( 'deleted_user', 2, null, $u[2] );
	activity_end();
	same( 'people: email, password, role, deleted', array( 'anna site user-email ben', 'anna site password ben', 'anna site user-role ben, Editor to Administrator', 'anna site password anna', 'anna site user-gone ben, Editor' ), array_slice( activity_is(), 1 ) );
	$all = json_encode( GuardNgin_Activities::all( 0, array(), '', 0, 99 ) );
	same( 'people: no password and no email address anywhere', array( false, false ), array( strpos( $all, 'secret' ), strpos( $all, 'example.com' ) ) );
	$u[9]->roles = array( 'editor' );
	do_action( 'set_user_role', 9, 'subscriber', array( 'editor' ) );
	activity_end();
	$u[9]->roles = array( 'customer' );
	do_action( 'set_user_role', 9, 'customer', array( 'subscriber' ) );
	activity_end();
	same( 'people: who loses the rights, but not one customer who becomes another', 'anna site user-role carla, Editor to Subscriber', activity_is()[6] );
	same( 'people: and nothing more', 7, count( activity_is() ) );
} );

group( 'activity: plugins, designs, settings', static function () {
	activity_new();
	$dir = WP_PLUGIN_DIR . '/act-one';
	mkdir( $dir, 0755, true );
	$put = static function ( $version ) use ( $dir ) {
		file_put_contents( "$dir/one.php", "<?php\n/*\nPlugin Name: Number One\nVersion: $version\n*/" );
	};
	$put( '1.0' );
	$extra = array( 'plugin' => 'act-one/one.php' );
	do_action( 'activated_plugin', 'act-one/one.php' );
	same( 'plugin: a filter gives back what it got', array( true, array( 'x' => 1 ) ), array( apply_filters( 'upgrader_pre_install', true, $extra ), apply_filters( 'upgrader_install_package_result', array( 'x' => 1 ), array( 'plugin' => 'act-two/two.php' ) ) ) );
	$put( '1.1' );
	apply_filters( 'upgrader_install_package_result', array( 'destination_name' => 'act-one' ), $extra );
	apply_filters( 'upgrader_install_package_result', new WP_Error( 'x', 'x' ), array( 'plugin' => 'bad/bad.php' ) );
	apply_filters( 'upgrader_install_package_result', array(), array( 'language_update_type' => 'plugin' ) );
	activity_end();
	do_action( 'delete_plugin', 'act-one/one.php' );
	unlink( "$dir/one.php" );
	rmdir( $dir );
	do_action( 'deleted_plugin', 'act-one/one.php', true );
	do_action( 'deleted_plugin', 'act-no/no.php', false );
	activity_end();
	same( 'plugin: on, updated, deleted, with its name', array( 'anna site plugin-on Number One', 'anna site updated act-two', 'anna site updated Number One, 1.0 to 1.1', 'anna site plugin-gone Number One' ), activity_is() );

	activity_new();
	do_action( 'update_option_admin_email', 'old@example.com', 'new@example.com', 'admin_email' );
	do_action( 'update_option_users_can_register', '0', '1', 'users_can_register' );
	do_action( 'update_option_show_on_front', 'posts', 'page', 'show_on_front' );
	do_action( 'update_option_page_on_front', 0, 5, 'page_on_front' );
	do_action( 'update_option_blogname', 'Same', 'Same', 'blogname' );
	do_action( 'pre_delete_term', 3, 'nav_menu' );
	do_action( 'wp_delete_nav_menu', 3 );
	do_action( 'updated_option', 'sidebars_widgets', 1, 2 );
	do_action( 'updated_option', 'widget_text', 1, 2 );
	do_action( 'updated_option', 'some_other', 1, 2 );
	activity_end();
	same( 'settings: names, and only yes or no as a value', array( 'anna site setting Administration email address', 'anna site setting Everybody can register, Yes', 'anna site setting Homepage', 'anna site menu-gone Main menu', 'anna site widgets' ), activity_is() );

	activity_new();
	$all = array( 'divi_logo' => 'https://secret', 'accent_color' => '#111', 'divi_a' => 1, 'divi_b' => 1, 'divi_c' => 1, 'divi_d' => 1, 'divi_old' => 1 );
	do_action( 'updated_option', 'et_divi', array(), $all );
	activity_end();
	same( 'Divi: what it writes by itself is nothing', array(), activity_is() );
	do_action( 'et_epanel_changing_options' );
	do_action( 'updated_option', 'et_divi', array( 'divi_old' => 1 ), array( 'divi_old' => 1, 'divi_logo' => 'https://secret' ) );
	do_action( 'updated_option', 'et_divi', array( 'divi_logo' => 'https://secret', 'divi_old' => 1 ), array_diff_key( $all, array( 'divi_old' => 1 ) ) );
	activity_end();
	same( 'Divi: one line with the names', array( 'anna site divi, logo, accent color, a, b, c and 2 more' ), activity_is() );
} );

group( 'activity: maintenance', static function () {
	activity_new();
	$at = preg_replace( '~^www\.~', '', wp_parse_url( get_file_data( GUARDNGIN_DIR . 'guardngin.php', array( 'x' => 'Author URI' ) )['x'], PHP_URL_HOST ) );
	$GLOBALS['act_users'][3] = new WP_User( 3, 'mark', 'administrator', "mark@$at" );
	$do = static function ( $email, $known ) {
		GuardNgin_Watch::init();
		activity_as( 1 );
		$GLOBALS['stub_user']['caps'] = array( 'manage_options' );
		update_option( GuardNgin_Settings::OPTION, array( 'approved_admins' => array() ) );
		update_option( GuardNgin_Settings::OPTION, array( 'approved_admins' => $known ) );
		activity_start();
		$GLOBALS['act_users'][3]->user_email = $email;
		activity_as( 3 );
		activity_post( 'publish', 'publish', mt_rand() );
		activity_end();
		return GuardNgin_Activities::all( 0, array(), '', 0, 1 )[0]['who'];
	};
	same( 'maintenance: address and confirmed; one of both is not enough', array( 'care', 'site', 'site', 'site' ), array( $do( "mark@$at", array( 'mark' ) ), $do( "mark@$at", array() ), $do( 'mark@example.com', array( 'mark' ) ), $do( "mark@$at.example.com", array( 'mark' ) ) ) );
	same( 'maintenance: the filter', array( 1, 3, 4 ), array( count( GuardNgin_Activities::all( 0, array(), 'care', 0, 9 ) ), count( GuardNgin_Activities::all( 0, array(), 'site', 0, 9 ) ), count( GuardNgin_Activities::all( 0, array(), '', 0, 9 ) ) ) );
} );

group( 'activity: the nights, and when the database says no', static function () {
	$db = activity_new();
	GuardNgin_Activities::tidy();
	$now = time();
	for ( $i = 0; $i < 30; $i++ ) {
		$at = $now - $i * 20 * DAY_IN_SECONDS;
		$db->query( "INSERT INTO `wp_guardngin_activity` (time, last, act, ip) VALUES ($at, $at, 'login', '203.0.113.5')" );
	}
	$is = static function () {
		$all = GuardNgin_Activities::all( 0, array(), '', 0, 99 );
		return array( count( $all ), GuardNgin_Activities::count( 0 ), count( array_filter( array_column( $all, 'ip' ) ) ) );
	};
	same( 'before the night: what is too old is not shown', array( 30, 19, 19, 5 ), array_merge( array( (int) $db->get_var( 'SELECT COUNT(*) FROM wp_guardngin_activity' ) ), $is() ) );
	GuardNgin_Activities::tidy();
	same( 'nights: a year, and the address 90 days', array( 19, 19, 19, 5, 5 ), array_merge( array( (int) $db->get_var( 'SELECT COUNT(*) FROM wp_guardngin_activity' ) ), $is(), array( (int) $db->get_var( "SELECT COUNT(*) FROM wp_guardngin_activity WHERE ip <> ''" ) ) ) );
	same( 'older: is there something?', array( true, false, false, false ), array( (bool) GuardNgin_Activities::has_older( $now - 30 * DAY_IN_SECONDS ), (bool) GuardNgin_Activities::has_older( $now - 364 * DAY_IN_SECONDS ), (bool) GuardNgin_Activities::has_older( $now - 30 * DAY_IN_SECONDS, array( 'export' ) ), (bool) GuardNgin_Activities::has_older( $now - 30 * DAY_IN_SECONDS, array(), 'care' ) ) );
	same( 'older: of this filter', array( true, false ), array( (bool) GuardNgin_Activities::has_older( $now - 30 * DAY_IN_SECONDS ), (bool) GuardNgin_Activities::has_older( $now - 364 * DAY_IN_SECONDS ) ) );

	$db         = activity_new();
	$db->refuse = 'CREATE TABLE';
	activity_post( 'publish', 'new' );
	activity_end();
	same( 'no table: nothing stops, and no line', array( 0, array() ), array( GuardNgin_Activities::since(), activity_is() ) );
	$n = count( preg_grep( '~CREATE TABLE IF~', $db->asked ) );
	activity_post( 'publish', 'new' );
	activity_end();
	$db->refuse = '';
	activity_post( 'publish', 'new' );
	activity_end();
	same( 'no table: tried once a day', $n, count( preg_grep( '~CREATE TABLE IF~', $db->asked ) ) );
	$GLOBALS['options']['guardngin_activity']['no'] -= DAY_IN_SECONDS + 1;
	activity_post( 'publish', 'new', 6, 'page', 'Caf' . "\xC3\xA9" );
	activity_end();
	same( 'the next time it is there', array( 'anna site published Café, Page' ), activity_is() );
	$is         = $GLOBALS['options']['guardngin_activity'];
	$db->refuse = 'SHOW TABLES';
	GuardNgin_Activities::tidy();
	same( 'a short error of the database switches nothing off', $is, $GLOBALS['options']['guardngin_activity'] );
	$db->refuse = "\xC3\xBC";
	activity_post( 'publish', 'new', 7, 'page', "T\xC3\xBCr" );
	activity_end();
	same( 'a letter that the table cannot take: the line comes without it', 'anna site published T?r, Page', activity_is()[1] );
	$GLOBALS['wpdb'] = new Redirect_Db();
	GuardNgin_Activities::tidy();
	activity_post( 'publish', 'new' );
	activity_end();
	same( 'a table that is lost is there again after the night', 1, count( activity_is() ) );
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-activities.php' );
	same( 'nothing empties it: one DELETE, for what is too old', array( 1, 0 ), array( substr_count( $code, 'DELETE' ), substr_count( $code, 'TRUNCATE' ) ) );
	same( 'the table goes with the plugin, and the cleaning never names it', array( 1, true ), array( substr_count( file_get_contents( GUARDNGIN_DIR . 'uninstall.php' ), "guardngin_activity`'" ), in_array( 'guardngin_activity', GuardNgin_Tidy::OWN, true ) ) );
} );

group( 'activity: personal data', static function () {
	activity_new();
	activity_as( 2 );
	activity_post( 'publish', 'new' );
	activity_end();
	$erase  = apply_filters( 'wp_privacy_personal_data_erasers', array() )['guardngin-activity']['callback'];
	$export = apply_filters( 'wp_privacy_personal_data_exporters', array() )['guardngin-activity']['callback'];
	$r      = call_user_func( $erase, 'ben@example.com', 1 );
	same( 'erase: as long as the account works in wp-admin everything stays, and it is said', array( false, true, 1, 'ben site published About, Page' ), array( $r['items_removed'], $r['items_retained'], count( $r['messages'] ), activity_is()[0] ) );
	activity_as( 1 );
	do_action( 'deleted_user', 2, null, $GLOBALS['act_users'][2] );
	activity_end();
	unset( $GLOBALS['act_users'][2] );
	$r = call_user_func( $export, 'ben@example.com', 1 );
	same( 'export: also when the account is gone', array( array( 'Page published: About', 'User deleted: ben' ), true ), array( array_map( static function ( $one ) {
		return $one['data'][1]['value'];
	}, $r['data'] ), $r['done'] ) );
	$r = call_user_func( $erase, 'BEN@example.com', 1 );
	same( 'erase: then the name goes, and no line', array( true, false, array( 'site published About, Page', 'anna site user-gone, Editor' ) ), array( $r['items_removed'], $r['items_retained'], activity_is() ) );
	same( 'erase: for a stranger nothing', array( array(), false ), array( call_user_func( $export, 'x@example.com', 1 )['data'], call_user_func( $erase, 'x@example.com', 1 )['items_removed'] ) );
} );

group( 'activity: the page History', static function () {
	$db = activity_new();
	GuardNgin_Activities::tidy();
	$noon = strtotime( gmdate( 'Y-m-d' ) . ' 12:00 UTC' ) - DAY_IN_SECONDS;
	$put  = static function ( $at, $act, $thing, $name, $more = '', $user = array( 1, 'anna', 'site' ), $n = 1, $ip = '' ) use ( $db ) {
		$db->query( $db->prepare( 'INSERT INTO `wp_guardngin_activity` (time, last, n, user, login, who, act, thing, name, more, ip) VALUES (%d, %d, %d, %d, %s, %s, %s, %s, %s, %s, %s)', $at - ( $n > 1 ? 600 : 0 ), $at, $n, $user[0], $user[1], $user[2], $act, $thing, $name, $more, $ip ) );
	};
	$mark = array( 3, 'mark', 'care' );
	$put( $noon, 'login', '', '', '', $mark, 2, '203.0.113.5' );
	$put( $noon - 60, 'login-no', '', '', '', array( 2, 'ben', 'site' ), 4 );
	$put( $noon - 120, 'plugin-on', 'plugin:a/a.php', 'One', '', $mark );
	$put( $noon - 180, 'plugin-on', 'plugin:b/b.php', 'Two', '', $mark );
	$put( $noon - 1200, 'changed', 'post:page:5', '<b>About</b>', 'Page', array( 1, 'anna', 'site' ), 3 );
	$put( $noon - 1260, 'changed', 'post:post:6', 'News', 'Post' );
	$put( $noon - 1320, 'trashed', 'post:product:', '', 'Product', array( 1, 'anna', 'site' ), 25 );
	$put( $noon - 1380, 'published', 'post:post:7', 'Planned', 'Post', array( 0, '', 'wp' ) );
	$put( $noon - 1440, 'updated', 'plugin:c/c.php', 'Three', '1.0 to 1.1', array( 0, '', 'cli' ) );
	$put( $noon - 1500, 'user-new', 'user:8', '', 'Editor', array( 0, '', 'none' ) );
	$page = static function ( $get = array() ) {
		$_GET = $get + array( 'place' => 'activity' );
		ob_start();
		GuardNgin_History::show();
		$html = ob_get_clean();
		$_GET = array();
		return $html;
	};
	$see  = static function ( $html ) {
		preg_match_all( '~<details class="gn-fold".*?</details>|<div class="gn-row">.*?</div>~s', $html, $m );
		return array_map( static function ( $row ) {
			return trim( preg_replace( '~\s+~', ' ', html_entity_decode( strip_tags( str_replace( array( '&ensp;', '</time>', '</b>', '<li>' ), array( ' ', '</time> ', '</b> |', ' - ' ), preg_replace( '~<svg.*?</svg>~s', '', $row ) ) ), ENT_QUOTES ) ) );
		}, $m[0] );
	};
	$html = $page();
	same(
		'page: the lines',
		array(
			'12:00 Logged in Maintenance | By mark. From 203.0.113.5. 2 times since 11:50.',
			'11:59 Wrong password | For ben. 4 times since 11:49.',
			'11:58 2 plugins switched on Maintenance | By mark. - 11:58 One - 11:57 Two',
			'11:40 Page changed: <b>About</b> | By anna. 3 times since 11:30.',
			'11:39 Post changed: News | By anna.',
			'11:38 25 products moved to the trash | By anna.',
			'11:37 Post published: Planned | By WordPress itself.',
			'11:36 Three updated | 1.0 to 1.1. By the command line.',
			'11:35 New user: user 8 | Editor. Nobody was logged in.',
		),
		$see( $html )
	);
	same( 'page: nothing of it is HTML of somebody else', 0, substr_count( $html, '<b>About</b>' ) );
	same( 'page: whose work', array( 2, 4, 9 ), array( count( $see( $page( array( 'who' => 'care' ) ) ) ), count( $see( $page( array( 'who' => 'site' ) ) ) ), count( $see( $page( array( 'who' => '"><x>' ) ) ) ) ) );
	same( 'page: what', array( 2, 4, 2, 1, 0 ), array_map( static function ( $kind ) use ( $page, $see ) {
		return count( $see( $page( array( 'kind' => $kind ) ) ) );
	}, array( 'logins', 'content', 'plugins', 'people', 'settings' ) ) );
	$html = $page( array( 'who' => 'care', 'kind' => 'logins', 'time' => '30' ) );
	same( 'page: the filters keep each other', array( 1, 1, 6, 1 ), array( substr_count( $html, '<option value="care" selected>' ), substr_count( $html, 'name="kind" value="logins"' ), preg_match_all( '~class="gn-chip" href="[^"]*who=care~', $html ), substr_count( $html, '<em>10</em>' ) ) );
	same( 'page: how long it stays', 1, substr_count( $html, 'Each line stays for a year, an internet address for 90 days.' ) );
	same( 'page: no button that changes something', 0, substr_count( $html, 'data-do=' ) );
	same( 'page: not under Everything', 0, count( $see( $page( array( 'place' => 'all' ) ) ) ) );
	$put( $noon - 20 * DAY_IN_SECONDS, 'export', '', '', 'Posts' );
	$n = count( $db->asked );
	$page( array( 'place' => 'fixes' ) );
	same( 'page: another place only asks for the number', array( 1, 0 ), array( count( preg_grep( '~^SELECT COUNT~', array_slice( $db->asked, $n ) ) ), count( preg_grep( '~^SELECT \*~', array_slice( $db->asked, $n ) ) ) ) );
	same( 'page: nothing older in this filter, so no button', array( 1, 0 ), array( substr_count( $page( array( 'kind' => 'content' ) ), 'class="gn-older"' ), substr_count( $page( array( 'kind' => 'plugins' ) ), 'class="gn-older"' ) ) );
	same( 'page: further back', array( 1, 0 ), array( substr_count( $page(), 'time=30' ), substr_count( $page( array( 'time' => '30' ) ), 'gn-older' ) ) );
	$lines = GuardNgin_Activity_Page::lines( 0, '', '', 0, 4, 300 );
	same( 'page: more than fits leads on, from the last one', array( 3, $noon - 180, $noon - 180 ), array( count( $lines ), GuardNgin_Activity_Page::$more, GuardNgin_Activities::all( 0, array(), '', GuardNgin_Activity_Page::$more, 9 )[0]['last'] ) );
	$all = array();
	foreach ( array( 'class-guardngin-noted' ) as $f ) {
		preg_match_all( "~self::add\( (?:empty\([^)]+\) \? [^:]+: )?'([a-z-]+)'~", file_get_contents( GUARDNGIN_DIR . "includes/$f.php" ), $m );
		$all = array_merge( $all, $m[1] );
	}
	same( 'words: every kind of line has some', array( true, array() ), array( count( $all ) > 12, array_values( array_diff( $all, array_keys( GuardNgin_Activity_Page::ACTS ) ) ) ) );
} );

group( 'activity: how long the rest of History stays', static function () {
	$day = static function ( $n ) {
		return time() - $n * DAY_IN_SECONDS;
	};
	$one = static function ( $n, $type ) use ( $day ) {
		return array( 'time' => $day( $n ), 'type' => $type, 'id' => "$type-$n", 'status' => 'info', 'title' => 'x', 'user' => '', 'data' => array() );
	};
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array( $one( 366, 'fix' ), $one( 364, 'plugin' ), $one( 200, 'fix' ), $one( 91, 'problem' ), $one( 91, 'solved' ), $one( 89, 'problem' ) );
	same( 'events: what was done a year, what a check said 90 days', array( 'problem-89', 'fix-200', 'plugin-364' ), array_column( GuardNgin_Events::all(), 'id' ) );
	GuardNgin_Events::add( 'plugin', 'new', 'info', 'x' );
	same( 'events: and the old ones are really gone', array( 'plugin-364', 'fix-200', 'problem-89', 'new' ), array_column( get_option( GuardNgin_Events::OPTION ), 'id' ) );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array_merge( array( $one( 50, 'plugin' ) ), array_fill( 0, 320, $one( 20, 'problem' ) ) );
	GuardNgin_Events::add( 'fix', 'new', 'info', 'x' );
	same( 'events: many points push no change out', array( 302, 'plugin-50' ), array( count( get_option( GuardNgin_Events::OPTION ) ), get_option( GuardNgin_Events::OPTION )[0]['id'] ) );
	$big = $one( 5, 'plugin' );
	$big['data'] = array( 'x' => str_repeat( 'x', 1900 ) );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array_merge( array( array( 'id' => 'open' ) + $one( 6, 'problem' ) ), array_fill( 0, 490, $big ), array( $one( 1, 'fix' ) ) );
	GuardNgin_Events::add( 'fix', 'new', 'info', 'x' );
	$list = get_option( GuardNgin_Events::OPTION );
	same( 'events: never more than 800 KB of changes, the newest stay, and no open point goes', array( true, true, array( 'fix-1', 'new' ), 'open' ), array( strlen( serialize( $list ) ) <= GuardNgin_Events::BYTES + 1000, count( $list ) > 350, array_column( array_slice( $list, -2 ), 'id' ), $list[0]['id'] ) );
	$mail = static function ( $n ) use ( $day ) {
		return array( 'time' => $day( $n ), 'result' => 'sent', 'to' => 'x', 'subject' => '' );
	};
	$GLOBALS['options'][ GuardNgin_Maillog::OPTION ] = array( $mail( 100 ), $mail( 80 ) );
	same( 'emails: 90 days', 1, count( GuardNgin_Maillog::all() ) );
	GuardNgin_Maillog::tidy();
	same( 'emails: gone in the night', 1, count( get_option( GuardNgin_Maillog::OPTION ) ) );
} );

group( 'activity: a page of a visitor', static function () {
	activity_new();
	activity_as( 0 );
	$GLOBALS['hooks'] = array();
	GuardNgin_Activity::init();
	same( 'visitor: the hook for every option is not there', false, has_action( 'updated_option' ) );
	$usual = array( 'init', 'wp_loaded', 'plugins_loaded', 'template_redirect', 'wp', 'wp_head', 'wp_footer', 'the_content', 'shutdown', 'parse_request', 'pre_get_posts', 'updated_option', 'add_option', 'save_post' );
	same( 'visitor: nor one that a page calls', array(), array_values( array_intersect( array_keys( $GLOBALS['hooks'] ), $usual ) ) );
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	same( 'visitor: only the small file is loaded', array( 1, 0, 0 ), array( substr_count( $main, 'class-guardngin-activity.php' ), substr_count( $main, 'class-guardngin-noted.php' ), substr_count( $main, 'class-guardngin-activities.php' ) ) );
	$GLOBALS['stub_person'] = null;
} );

// join 1.7.0: what GuardNgin does itself.
foreach ( array( 'holes', 'record', 'pack', 'update-data', 'update-parts', 'update-pages', 'update-same', 'update-plan', 'update', 'update-undo', 'update-steps', 'update-calm', 'update-night', 'update-points', 'update-holes', 'update-rocket', 'window', 'guard' ) as $one_file ) {
	is_file( GUARDNGIN_DIR . "includes/class-guardngin-$one_file.php" ) && require_once GUARDNGIN_DIR . "includes/class-guardngin-$one_file.php";
}
group( 'activity: what GuardNgin does itself', static function () {
	activity_new();
	$line = array( 'kind' => 'plugin', 'name' => 'a/a.php', 'title' => 'Akismet', 'from' => '1.0', 'to' => '1.1', 'start' => time(), 'end' => time(), 'by' => 'night', 'user' => 0, 'result' => 'updated', 'why' => '', 'undo' => false );
	$say  = static function ( $more ) use ( $line ) {
		GuardNgin_Events::own( static function () use ( $more, $line ) {
			$f = new ReflectionMethod( 'GuardNgin_Update', 'event' );
			PHP_VERSION_ID < 80100 && $f->setAccessible( true );
			$f->invoke( null, $more + $line );
		}, 'update' );
		activity_end();
	};
	$say( array() ); // Anna is there, and GuardNgin finishes its update in her request.
	$say( array( 'by' => 'person', 'user' => 2, 'title' => 'Ben clicked', 'name' => 'b/b.php' ) ); // And here the one of Ben.
	$say( array( 'by' => 'person', 'user' => 2, 'undo' => true, 'from' => '1.1', 'to' => '1.0' ) );
	$say( array( 'by' => 'command', 'name' => 'c/c.php', 'title' => 'By command' ) );
	$say( array( 'result' => 'back' ) );
	$say( array( 'result' => 'failed' ) );
	$say( array( 'by' => 'wordpress' ) );
	GuardNgin_Activity::did( 'logout-all', '', '', '', 1, 'self', true );
	GuardNgin_Activity::did( 'logout-all', '', '', '', 0, 'self', true );
	GuardNgin_Activity::did( 'locked', '', '', '', 1 );
	activity_end();
	same( 'the right name', array( 'self updated Akismet, 1.0 to 1.1', 'ben site updated Ben clicked, 1.0 to 1.1', 'ben site put-back Akismet, 1.1 to 1.0', 'cli updated By command, 1.0 to 1.1', 'anna site logout-all', 'self logout-all', 'anna site locked' ), activity_is() );
	$words = array();
	foreach ( array_reverse( GuardNgin_Activities::all( 0, array(), '', 0, 99 ) ) as $row ) {
		$is      = GuardNgin_Activity_Page::say( array( $row ) );
		$words[] = $is['title'] . ' / ' . $is['note'];
	}
	sort( $words );
	same( 'in words', array(
		'Akismet updated / 1.0 to 1.1. By GuardNgin.',
		'Ben clicked updated / 1.0 to 1.1. By ben.',
		'By command updated / 1.0 to 1.1. By the command line.',
		'Emergency: registration and application passwords are off / By anna.',
		'Everybody logged out / By GuardNgin.',
		'Everybody logged out / By anna.',
		'Version before put back: Akismet / 1.1 to 1.0. By ben.',
	), $words );
} );
