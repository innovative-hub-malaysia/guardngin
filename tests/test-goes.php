<?php
/**
 * Tests: what does not belong on a website goes by itself. Above all: when must nothing be deleted?
 *
 * The website is a folder of this test run, and the database is the one of test-clean.php. It brings its own tests along when this part
 * runs alone. In a list of parts this one comes before "fourth" and "portal", or after "holes": those say which themes there are.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'get_template' ) ) {
	function get_template() {
		return isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : 'theme'; // As in test-clean.php.
	}
}
require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
require_once __DIR__ . '/vault-stubs.php'; // Switches plugins on and off.
if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
}
if ( ! function_exists( 'wp_get_themes' ) ) {
	function wp_get_themes() {
		return $GLOBALS['themes'];
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo() {
		return '7.2';
	}
}
if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
	function is_plugin_active_for_network() {
		return false;
	}
}
if ( ! class_exists( 'WP_Theme' ) ) {
	/** Which theme does WordPress take when the active one breaks? */
	class WP_Theme {
		public static $default = false;
		public static function get_core_default_theme() {
			return self::$default;
		}
	}
}
is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0755, true );
is_file( ABSPATH . 'wp-admin/includes/update.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
foreach ( GN_Share::brings( 'clean' ) as $gn_file ) { // Its database and its website.
	require_once $gn_file;
}

/** A theme in wp-content/themes. */
class Goes_Theme {
	private $slug;
	private $parent;
	private $name;
	public function __construct( $slug, $name = '', $parent = '' ) {
		$this->slug   = $slug;
		$this->name   = $name ? $name : $slug;
		$this->parent = $parent;
	}
	public function get( $k ) {
		return 'Name' === $k ? $this->name : ( 'Version' === $k ? '1.0' : '' );
	}
	public function get_stylesheet() {
		return $this->slug;
	}
	public function get_template() {
		return $this->parent ? $this->parent : $this->slug;
	}
	public function get_theme_root() {
		return WP_CONTENT_DIR . '/themes';
	}
	public function parent() {
		return $this->parent ? new self( $this->parent ) : false;
	}
	public function exists() {
		return true;
	}
}

/** As Clean_Jobs, and it knows a question for no row at all: of some tables only the shape goes into the copy. */
class Goes_Db extends Clean_Jobs {
	/** Redirects that GuardNgin took over from Redirection. */
	public $moves = array();
	/** Title of a page that has a short code of a plugin. */
	public $page = null;
	/** lane sitemap-page: what else is on it. */
	public $more = '<p>Call us.</p>';
	private function none( $q ) {
		$none             = is_string( $q ) && false !== strpos( $q, '1 = 0' );
		$this->last_error = $none ? '' : $this->last_error;
		return $none;
	}
	public function get_results( $q = null, $how = '' ) {
		// lane sitemap-page
		if ( 0 === strpos( is_array( $q ) ? (string) $q[0] : (string) $q, 'SELECT ID AS id, post_type AS type' ) ) {
			$this->last_error = '';
			return null === $this->page ? array() : array( array( 'id' => 12, 'type' => 'page', 'status' => 'publish', 'title' => $this->page, 'text' => $this->more . '[wp_sitemap_page]', 'pass' => '' ) );
		}
		if ( is_string( $q ) && preg_match( "~made = 'move' ORDER BY .* LIMIT (\d+), 1$~", $q, $m ) ) {
			return array_slice( $this->moves, (int) $m[1], 1 );
		}
		return $this->none( $q ) ? array() : parent::get_results( $q, $how );
	}
	public function get_col( $q ) {
		return $this->none( $q ) ? array() : parent::get_col( $q );
	}
	public function get_var( $q ) {
		$text = is_array( $q ) ? (string) $q[0] : (string) $q;
		if ( 0 === strpos( $text, 'SELECT post_title' ) ) {
			return false !== strpos( stripslashes( (string) wp_json_encode( $q ) ), '%[wp' ) ? $this->page : null;
		}
		return $this->none( $q ) ? '0' : parent::get_var( $q );
	}
	public function query( $q ) {
		return is_string( $q ) && 0 === strpos( $q, "INSERT IGNORE INTO ab_options (option_name, option_value, autoload) VALUES ('guardngin_lock'" ) ? 1 : parent::query( $q ); // Nobody else has it.
	}
}

/** The fix and the name of the plugin that is switched off on the website of the tests. */
const GOES_OFF = 'plugin-old-slider';

/** Is it there, how many things are moved aside, and is there a copy? See goes_is(). */
const GOES_STAYS = array( true, 0, false );
const GOES_GONE  = array( false, 0, true );

/**
 * A website: GuardNgin, UpdraftPlus and "Other" are on, "Old Slider" is off, and nobody uses the theme "Old Look".
 *
 * @param array $plugins Main file => name. More plugins.
 * @param array $files   Path in wp-content => text. More files.
 * @param array $on      Main files of those that are switched on too.
 * @param array $options Name => value.
 * @param array $tables  Name without prefix => rows of id and text.
 * @return Goes_Db
 */
function goes_site( $plugins = array(), $files = array(), $on = array(), $options = array(), $tables = array() ) {
	$all   = array( 'guardngin/guardngin.php' => 'GuardNgin', 'other/other.php' => 'Other', 'updraftplus/updraftplus.php' => 'UpdraftPlus', 'old-slider/old-slider.php' => 'Old Slider' ) + $plugins;
	$own   = get_stylesheet();
	$files = $files + array( 'plugins/old-slider/inc/slide.php' => '<?php // A part of it.', 'plugins/old-slider/slide.png' => 'picture', "themes/$own/style.css" => 'own', 'themes/old-look/style.css' => 'old', 'themes/old-look/index.php' => '<?php // Old Look.', 'themes/twentytwentysix/style.css' => 'default' );
	$GLOBALS['plugins'] = array();
	foreach ( $all as $file => $name ) {
		$files                      += array( "plugins/$file" => "<?php // $name." );
		$GLOBALS['plugins'][ $file ] = array( 'Name' => $name, 'Version' => '1.2', 'RequiresPlugins' => '' );
	}
	clean_site( $files, array(), $options + array( 'active_plugins' => array_merge( array( 'guardngin/guardngin.php', 'other/other.php', 'updraftplus/updraftplus.php' ), $on ) ) );
	$GLOBALS['themes'] = array();
	foreach ( array( $own => 'Own', 'old-look' => 'Old Look', 'twentytwentysix' => 'Twenty Twenty-Six' ) as $slug => $name ) {
		$GLOBALS['themes'][ $slug ] = new Goes_Theme( $slug, $name );
	}
	WP_Theme::$default = $GLOBALS['themes']['twentytwentysix'];
	$db                = new Goes_Db();
	foreach ( $tables + array( 'options' => array(), 'posts' => array() ) as $name => $rows ) {
		$db->tables[ "ab_$name" ] = 1;
		$db->rows[ "ab_$name" ]   = $rows;
	}
	$GLOBALS['wpdb']           = $db;
	$GLOBALS['goes_uploads']   = isset( $GLOBALS['goes_uploads'] ) ? $GLOBALS['goes_uploads'] : ( isset( $GLOBALS['uploads'] ) ? $GLOBALS['uploads'] : WP_CONTENT_DIR . '/uploads' );
	$GLOBALS['uploads']        = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['types']          = array();
	$GLOBALS['wp_is']          = '7.2'; // For test-holes.php.
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['no_file_mods']   = false;
	$GLOBALS['on_activate']    = null;
	$GLOBALS['steps']          = array();
	$GLOBALS['hooks']          = array();
	$GLOBALS['server']         = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html>Hello</html>' );
	};
	GuardNgin_Clean::$pause = null;
	goes_hour( true );
	return $db;
}

/** From now on it is night at this website, or day. */
function goes_hour( $night ) {
	$GLOBALS['goes_zone']             = isset( $GLOBALS['goes_zone'] ) ? $GLOBALS['goes_zone'] : ( isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC' );
	$GLOBALS['options']['gmt_offset'] = 1; // Somebody has set a zone. Which one, stands in $GLOBALS['zone'].
	$GLOBALS['zone']                  = '+00:00';
	for ( $h = -11; $h <= 12 && GuardNgin_Schedule::is_night() !== $night; $h++ ) {
		$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
	}
	GuardNgin_Runner::$timed = true;
}

/** GuardNgin looked once a day, the last time now. */
function goes_days( $days = 15 ) {
	for ( $day = $days; $day >= 0; $day-- ) {
		GuardNgin_Goes::look( time() - $day * DAY_IN_SECONDS );
	}
}

/**
 * A file of a backup that can be opened.
 *
 * @param bool $db The database, else a zip.
 * @return string What is in it.
 */
function goes_file( $db ) {
	static $zip = '';
	if ( $db ) {
		return gzencode( "# WordPress MySQL database backup\n\nCREATE TABLE `ab_options` ( a int );\n/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n" );
	}
	if ( '' === $zip ) {
		$file = tempnam( sys_get_temp_dir(), 'gn' );
		$z    = new ZipArchive();
		$z->open( $file, ZipArchive::OVERWRITE );
		$z->addFromString( 'plugins/a/a.php', str_repeat( '<?php // A file. ', 50 ) );
		$z->close();
		$zip = file_get_contents( $file );
		unlink( $file );
	}
	return $zip;
}

/**
 * UpdraftPlus made a complete backup right now. Every file of the website is older than it.
 *
 * @param bool $wait Really older: wait for the next second. Else GuardNgin takes them for older, so that not every test has to wait.
 * @return int Its time.
 */
function goes_backup( $wait = false ) {
	$now                   = time();
	GuardNgin_Goes::$older = $wait ? 0 : 5;
	while ( $wait && time() === $now ) {
		usleep( 20000 );
	}
	$dir = WP_CONTENT_DIR . '/updraft';
	is_dir( $dir ) || mkdir( $dir, 0755, true );
	$set = array();
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		$name = 'backup_2026-12-31-0300_Site_0123456789ab-' . $part . ( 'db' === $part ? '.gz' : '.zip' );
		file_put_contents( "$dir/$name", goes_file( 'db' === $part ) );
		$set[ $part ]           = 'db' === $part ? $name : array( $name );
		$set[ $part . '-size' ] = filesize( "$dir/$name" );
	}
	clearstatcache();
	$GLOBALS['options']['updraft_backup_history'] = array( time() => $set );
	return time();
}

/** The website of goes_site(), and everything is ready: GuardNgin has looked, there is a backup, and it is night. */
function goes_ready( ...$site ) {
	$db = goes_site( ...$site );
	goes_days();
	goes_backup();
	return $db;
}

/** A folder or file of wp-content: is it there, how many things are moved aside, and is there a copy? */
function goes_is( $path ) {
	clearstatcache();
	return array( file_exists( WP_CONTENT_DIR . '/' . $path ), count( (array) glob( WP_CONTENT_DIR . '/guardngin/clean/old-*' ) ), (bool) $GLOBALS['wpdb']->copies );
}

/** Every file of a folder, with what is in it and who may read it. */
function goes_files( $path ) {
	$out = array();
	$dir = WP_CONTENT_DIR . '/' . $path;
	clearstatcache();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $file ) {
		$out[ substr( $file->getPathname(), strlen( $dir ) ) ] = ( $file->isDir() ? 'folder' : md5_file( $file->getPathname() ) . ' ' . filemtime( $file->getPathname() ) ) . ' ' . decoct( $file->getPerms() & 0777 );
	}
	ksort( $out );
	return $out;
}

/** The next requests of the timer, until nothing runs any more. */
function goes_on() {
	for ( $n = 0; $n < 8 && isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ); $n++ ) {
		GuardNgin_Clean::go();
	}
}

/** Undo of the last job. */
function goes_undo( $slug ) {
	$keys = array_keys( GuardNgin_Clean::jobs() );
	$r    = GuardNgin_Clean::undo( array( 'fix' => 'clean-' . $slug, 'key' => 'k', 'new' => array( 'job' => end( $keys ) ) ) );
	goes_on();
	return $r;
}

/** Points of this part: id => status. */
function goes_points( $now = null ) {
	return array_column( GuardNgin_Goes::items( null, $now ), 'status', 'id' );
}
function goes_point( $id, $now = null ) {
	$all = array_column( GuardNgin_Goes::items( null, $now ), null, 'id' );
	return isset( $all[ $id ] ) ? $all[ $id ] : null;
}

/** End what a test of this part changed. */
function goes_end() {
	GuardNgin_Runner::$timed = false;
	$GLOBALS['zone']         = isset( $GLOBALS['goes_zone'] ) ? $GLOBALS['goes_zone'] : 'UTC';
	$GLOBALS['uploads']      = isset( $GLOBALS['goes_uploads'] ) ? $GLOBALS['goes_uploads'] : WP_CONTENT_DIR . '/uploads';
	unset( $GLOBALS['goes_zone'], $GLOBALS['goes_uploads'], $GLOBALS['stub_scripts'], $GLOBALS['stub_widgets'], $GLOBALS['updraftplus'] );
	$GLOBALS['themes']         = array();
	$GLOBALS['stub_multisite'] = false;
	$GLOBALS['no_file_mods']   = false;
	WP_Theme::$default         = false;
	GuardNgin_Goes::$older     = 0;
	clean_end();
}

group( 'goes: what can go, and what never', static function () {
	$own  = get_stylesheet();
	$more = array(
		'wordfence/wordfence.php'         => 'Wordfence Security',
		'site-firewall/site-firewall.php' => 'Something',
		'nobody-knows/nobody-knows.php'   => 'My Two-Factor Login',
		'worker/init.php'                 => 'ManageWP - Worker',
		'duplicate-page/duplicatepage.php' => 'Duplicate Page',
		'header-footer/plugin.php'        => 'Head & Footer Code',
		'wp-rocket/wp-rocket.php'         => 'WP Rocket',
		'form-vault/form-vault.php'       => 'Form Vault',
		'two/one.php'                     => 'One of two',
		'two/two.php'                     => 'Two of two',
		'wp-file-manager/file_folder_manager.php' => 'WP File Manager',
		'hello.php'                       => 'Hello',
	);
	goes_site( $more, array(), array( 'duplicate-page/duplicatepage.php', 'header-footer/plugin.php', 'two/two.php' ) );
	$all = GuardNgin_Goes::units();
	$is  = array_map( static function ( $u ) {
		return $u['what'] . ( $u['on'] ? ' on' : '' );
	}, $all );
	ksort( $is );
	$hello = GuardNgin_Goes::slug( 'plugin', 'hello.php' );
	$want  = array( 'wp-file-manager' => 'manager', 'plugin-old-slider' => 'off', 'plugin-duplicate-page' => 'unneeded on', 'theme-old-look' => 'theme', $hello => 'off' );
	ksort( $want );
	same( 'what: switched off, not needed, file manager, theme. No security plugin, no GuardNgin, no backup, no ManageWP, no folder that is half in use', $want, $is );
	same( 'what: a plugin that is one file is only this file', array( array( 'hello.php' ), array( WP_PLUGIN_DIR . '/hello.php' ) ), array( $all[ $hello ]['dirs'], GuardNgin_Goes::paths( $all[ $hello ] ) ) );
	same( 'what: a name is only a name', array( true, true, false, false, false ), array_map( array( 'GuardNgin_Goes', 'is' ), array( $hello, GuardNgin_Goes::slug( 'theme', 'Äpfel & Söhne' ), 'wordfence', 'plugin-', 'plugin-../x' ) ) );

	// Security plugins, each one of the list, with a name that says nothing.
	$gone = array();
	foreach ( GuardNgin_Goes::SECURITY as $dir ) {
		$GLOBALS['plugins'] = array( 'guardngin/guardngin.php' => array( 'Name' => 'GuardNgin', 'Version' => '1' ), "$dir/x.php" => array( 'Name' => 'X', 'Version' => '1' ) );
		GuardNgin_Goes::unit( GuardNgin_Goes::slug( 'plugin', $dir ) ) && $gone[] = $dir;
	}
	same( 'what: no security plugin, also not when it is the only one and switched off', array(), $gone );
	$GLOBALS['options']['active_plugins'] = array();
	$GLOBALS['plugins']                   = array( 'guardngin/guardngin.php' => array( 'Name' => 'GuardNgin', 'Version' => '1' ), 'updraftplus/updraftplus.php' => array( 'Name' => 'UpdraftPlus', 'Version' => '1' ) );
	same( 'what: GuardNgin and the backup stay, also when they are off', array(), preg_grep( '~^plugin~', array_keys( GuardNgin_Goes::units() ) ) );
	$GLOBALS['plugins'] = array();
	same( 'what: no list of plugins, so nobody can look', array( null, null ), array( GuardNgin_Goes::units(), GuardNgin_Goes::look() ) );

	// Themes.
	goes_site();
	$themes = static function () {
		return array_values( preg_grep( '~^theme~', array_keys( GuardNgin_Goes::units() ) ) );
	};
	same( 'theme: the active one and the newest default one stay', array( 'theme-old-look' ), $themes() );
	$GLOBALS['themes']['mother'] = new Goes_Theme( 'mother' );
	$GLOBALS['themes'][ $own ]   = new Goes_Theme( $own, 'Own', 'mother' );
	same( 'theme: the parent of the active one stays', array( 'theme-old-look' ), $themes() );
	$GLOBALS['themes'][ $own ] = new Goes_Theme( $own, 'Own' );
	$GLOBALS['themes']['kid']  = new Goes_Theme( 'kid', 'Kid', 'mother' );
	same( 'theme: a parent goes only after its last child', array( 'theme-old-look', 'theme-kid' ), $themes() );
	unset( $GLOBALS['themes']['kid'] );
	same( 'theme: and then it goes', array( 'theme-old-look', 'theme-mother' ), $themes() );
	$GLOBALS['options']['stylesheet'] = 'old-look';
	same( 'theme: what the database says counts too', array( 'theme-mother' ), $themes() );
	$GLOBALS['themes'] = array();
	same( 'theme: no list of themes, so nobody can look', null, GuardNgin_Goes::units() );
	goes_end();
} );

group( 'goes: what was not in use before goes at once, the rest after 24 hours', static function () {
	goes_ready();
	$file = 'old-slider/old-slider.php';
	$may  = static function () {
		return array( '' === GuardNgin_Goes::stops( GOES_OFF, true ), '' === GuardNgin_Goes::stops( 'theme-old-look', true ) );
	};
	$look = static function ( ...$hours ) use ( $may ) {
		foreach ( $hours as $h ) {
			GuardNgin_Goes::look( time() - (int) ( $h * HOUR_IN_SECONDS ) );
		}
		return $may();
	};
	// How old the files are. Nobody can set that time of a file, so the class is told.
	$files = static function ( $hours ) {
		GuardNgin_Goes::$older = $hours * HOUR_IN_SECONDS;
	};
	$files( 48 );
	// A website on which GuardNgin has looked before, and nothing was off.
	$before = static function () use ( $file, $look ) {
		delete_option( GuardNgin_Goes::WATCH );
		unset( $GLOBALS['options']['recently_activated'] );
		delete_option( GuardNgin_Events::OPTION );
		$GLOBALS['options']['active_plugins'][] = $file;
		$theme = $GLOBALS['themes']['old-look'];
		unset( $GLOBALS['themes']['old-look'] );
		$look( 30 );
		$GLOBALS['themes']['old-look']        = $theme;
		$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $file ) ) );
	};
	$yes = array( true, true );
	$no  = array( false, false );
	$say = static function () {
		return GuardNgin_Goes::stops( GOES_OFF, true );
	};
	delete_option( GuardNgin_Goes::WATCH );
	same( 'first: nobody has looked yet', GuardNgin_Goes::NO . 'GuardNgin has not looked at it yet.', $say() );
	same( 'first: the first look is enough for what was not in use before, the theme too', $yes, $look( 0 ) );
	goes_hour( false );
	same( 'first: by day too', $yes, $may() );
	goes_hour( true );

	// Themes at the first look.
	$mods  = 'theme_mods_old-look';
	$theme = static function () use ( $look ) {
		delete_option( GuardNgin_Goes::WATCH );
		return $look( 0 )[1];
	};
	foreach ( array( 'an hour' => array( 1, false ), '23 hours' => array( 23, false ), '25 hours' => array( 25, true ) ) as $name => $one ) {
		$files( $one[0] );
		same( 'theme, first look: it came ' . $name . ' before', $one[1], $theme() );
		$files( 48 );
		$then                        = time() - $one[0] * HOUR_IN_SECONDS;
		$GLOBALS['options'][ $mods ] = array( 'sidebars_widgets' => array( 'time' => $then, 'data' => array() ) );
		same( 'theme, first look: it was the active one until ' . $name . ' before', $one[1], $theme() );
		if ( 1 === $one[0] ) {
			same( 'theme, first look: and GuardNgin says why, and until when', 1, preg_match( '~^It does not go by itself yet: somebody put it here, updated it or used it as the theme of this website less than 24 hours ago\. It goes by itself on \d+ \w+ 20\d\d\.$~D', GuardNgin_Goes::asks( 'theme-old-look' ) ) );
			$look( 0 );
			same( 'theme, first look: the 24 hours begin with the change, also at the next look', $then, GuardNgin_Goes::watch()['units']['theme-old-look']['since'] );
		}
		unset( $GLOBALS['options'][ $mods ] );
	}
	foreach ( array( 'no time' => array( 'sidebars_widgets' => array( 'data' => array() ) ), 'a time of next week' => array( 'sidebars_widgets' => array( 'time' => time() + WEEK_IN_SECONDS ) ), 'no list' => 'x' ) as $name => $value ) {
		$GLOBALS['options'][ $mods ] = $value;
		same( 'theme, first look: nobody knows its time (' . $name . '), so it goes', true, $theme() );
	}
	unset( $GLOBALS['options'][ $mods ] );
	// What a version with other rules has noted: the theme waits for a day, and its folder cannot go.
	$dir   = WP_CONTENT_DIR . '/themes/old-look';
	$noted = static function ( $rule, $folder ) {
		$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units']['theme-old-look'] = array( 'since' => time() - HOUR_IN_SECONDS, 'folder' => $folder ) + $GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units']['theme-old-look'];
		if ( null === $rule ) {
			unset( $GLOBALS['options'][ GuardNgin_Goes::WATCH ]['rule'] );
		}
	};
	$theme();
	$noted( GuardNgin_Goes::RULE, 'old words' );
	same( 'rule: noted by this version, so it waits', array( false, 'old words' ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['folder'] ) );
	$noted( null, 'old words' );
	same( 'rule: noted by an older version, so GuardNgin looks again, and it goes', array( true, '', GuardNgin_Goes::RULE ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['folder'], GuardNgin_Goes::watch()['rule'] ) );
	file_put_contents( $dir . '/error_log', "[05-Nov-2026 01:33:24 Asia/Kuala_Lumpur] PHP Fatal error:  Uncaught Error: Call to undefined function add_action()\n" );
	$noted( null, 'somebody wrote into its folder later, and nobody knows what that is: error_log' );
	same( 'rule: the log of PHP in its folder does not hold it back either', array( true, '' ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['folder'] ) );
	unlink( $dir . '/error_log' );
	$GLOBALS['options'][ $mods ] = array( 'sidebars_widgets' => array( 'time' => time() - 2 * HOUR_IN_SECONDS, 'data' => array() ) );
	$noted( null, '' );
	same( 'rule: it was the active one until 2 hours ago, so it waits all the same', array( false, time() - HOUR_IN_SECONDS, '', GuardNgin_Goes::RULE ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['since'], GuardNgin_Goes::watch()['units']['theme-old-look']['folder'], GuardNgin_Goes::watch()['rule'] ) );
	$GLOBALS['options']['theme_mods_old-child'] = $GLOBALS['options'][ $mods ];
	$GLOBALS['themes']['old-child']             = new Goes_Theme( 'old-child', 'Old Child' );
	is_dir( dirname( $dir ) . '/old-child' ) || mkdir( dirname( $dir ) . '/old-child' );
	copy( $dir . '/style.css', dirname( $dir ) . '/old-child/style.css' );
	unset( $GLOBALS['options'][ $mods ] );
	$noted( null, 'old words' );
	same( 'rule: another theme was the active one until 2 hours ago, and this one can have been a part of it, so it waits', array( false, '' ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['folder'] ) );
	unlink( dirname( $dir ) . '/old-child/style.css' );
	rmdir( dirname( $dir ) . '/old-child' );
	unset( $GLOBALS['options']['theme_mods_old-child'], $GLOBALS['themes']['old-child'] );
	unset( $GLOBALS['options'][ $mods ] );
	$files( 3 );
	$noted( null, '' );
	same( 'rule: its files came 3 hours ago, so it waits all the same', false, $look( 0 )[1] );
	$files( 48 );
	rename( $dir, $dir . '-away' );
	clearstatcache();
	$theme();
	same( 'theme, first look: nobody can read how old its files are, so it waits', true, abs( GuardNgin_Goes::watch()['units']['theme-old-look']['since'] - time() ) < 5 );
	rename( $dir . '-away', $dir );
	clearstatcache();

	// Files that are new here at the first look.
	foreach ( array( 'an hour' => array( 1, false ), '23 hours' => array( 23, false ), '25 hours' => array( 25, true ) ) as $name => $one ) {
		delete_option( GuardNgin_Goes::WATCH );
		$files( $one[0] );
		same( 'first: the plugin came ' . $name . ' before', $one[1], $look( 0 )[0] );
	}
	delete_option( GuardNgin_Goes::WATCH );
	$files( 23 );
	$look( 0 );
	$since = GuardNgin_Goes::watch()['units'][ GOES_OFF ]['since'];
	same( 'first: the 24 hours begin when it came, and not with the look', true, abs( $since - ( time() - 23 * HOUR_IN_SECONDS ) ) < 60 );
	same( 'first: and they stay so at the next look', $since, GuardNgin_Goes::look()[ GOES_OFF ]['since'] );
	delete_option( GuardNgin_Goes::WATCH );
	$files( 1 );
	touch( WP_PLUGIN_DIR . '/' . $file, time() - 365 * DAY_IN_SECONDS );
	touch( WP_PLUGIN_DIR . '/old-slider', time() - 365 * DAY_IN_SECONDS );
	clearstatcache();
	same( 'first: unpacked an hour ago, with files that have the time of last year', true, abs( GuardNgin_Goes::look()[ GOES_OFF ]['since'] - ( time() - HOUR_IN_SECONDS ) ) < 60 );
	touch( WP_PLUGIN_DIR . '/' . $file );
	touch( WP_PLUGIN_DIR . '/old-slider' );
	delete_option( GuardNgin_Goes::WATCH );
	$files( 48 );
	rename( WP_PLUGIN_DIR . '/' . $file, WP_PLUGIN_DIR . '/old-slider/away.php' );
	clearstatcache();
	same( 'first: nobody can read how old it is, so it waits', true, abs( GuardNgin_Goes::look()[ GOES_OFF ]['since'] - time() ) < 60 );
	rename( WP_PLUGIN_DIR . '/old-slider/away.php', WP_PLUGIN_DIR . '/' . $file );
	clearstatcache();

	$before();
	same( 'later: off or here since the last look, so it waits', $no, $look( 0 ) );
	same( 'later: and the command line says until when', 1, preg_match( '~^It does not go by itself yet: somebody switched it on or off, put it here or updated it less than 24 hours ago\. It goes by itself on \d+ \w+ 20\d\d\.$~D', GuardNgin_Goes::asks( GOES_OFF ) ) );
	same( 'later: the same for a theme', 1, preg_match( '~: somebody put it here, updated it or used it as the theme of this website less than 24 hours ago\. It goes ~', GuardNgin_Goes::asks( 'theme-old-look' ) ) );
	same( 'later: a click does not wait', '', GuardNgin_Goes::stops( GOES_OFF, false ) );
	$before();
	same( 'later: 23 hours', $no, $look( 23, 0 ) );
	$before();
	same( 'later: 24 hours', $yes, $look( 24, 0 ) );
	$before();
	$look( 1, 0 );
	$plan = GuardNgin_Goes::plan()[ GOES_OFF ];
	same( 'later: the day on the page is the first night after the 24 hours', array( GuardNgin_Schedule::next( time() + 23 * HOUR_IN_SECONDS ), '' ), array( $plan['night'], $plan['stays'] ) );

	// GuardNgin knows when somebody switched it off.
	$event = static function ( $hours ) use ( $file ) {
		$GLOBALS['options'][ GuardNgin_Events::OPTION ][] = array( 'time' => time() - $hours * HOUR_IN_SECONDS, 'type' => 'plugin', 'id' => 'watch-plugin-off', 'status' => 'todo', 'title' => 'A plugin was switched off', 'user' => '', 'data' => array( 'plugin' => $file ) );
	};
	$before();
	$event( 25 );
	same( 'known: off for 25 hours, and only now GuardNgin looks', array( true, false ), $look( 0 ) );
	$before();
	$event( 3 );
	same( 'known: off for 3 hours', array( false, time() - 3 * HOUR_IN_SECONDS ), array( $look( 0 )[0], GuardNgin_Goes::watch()['units'][ GOES_OFF ]['since'] ) );
	// The first look of this version, and GuardNgin itself was here before.
	$GLOBALS['options'][ GuardNgin_Schedule::LAST ] = array( 'weekly' => time() - DAY_IN_SECONDS );
	delete_option( GuardNgin_Goes::WATCH );
	same( 'known: also at the first look of this version', array( false, true ), $look( 0 ) );
	delete_option( GuardNgin_Events::OPTION );
	delete_option( GuardNgin_Goes::WATCH );
	$GLOBALS['options']['recently_activated'] = array( $file => time() - HOUR_IN_SECONDS );
	same( 'known: only WordPress remembers the click', array( false, true ), $look( 0 ) );
	// GuardNgin has just come.
	delete_option( GuardNgin_Goes::WATCH );
	unset( $GLOBALS['options'][ GuardNgin_Schedule::LAST ] );
	same( 'new here: switched off an hour before GuardNgin came, so it waits', array( false, $GLOBALS['options']['recently_activated'][ $file ] ), array( $look( 0 )[0], GuardNgin_Goes::watch()['units'][ GOES_OFF ]['since'] ) );
	delete_option( GuardNgin_Goes::WATCH );
	$GLOBALS['options']['recently_activated'] = array( $file => time() - 25 * HOUR_IN_SECONDS );
	same( 'new here: switched off 25 hours before GuardNgin came', array( true, 1 ), array( $look( 0 )[0], GuardNgin_Goes::watch()['units'][ GOES_OFF ]['since'] ) );
	$GLOBALS['options'][ GuardNgin_Schedule::LAST ] = array( 'weekly' => time() );
	same( 'new here: and it stays so after the first round', $yes, $look( 0 ) );
	// A theme that came back today, with the word of last year that it was replaced.
	$old = $GLOBALS['themes']['old-look'];
	unset( $GLOBALS['themes']['old-look'] );
	$look( 0 );
	$GLOBALS['themes']['old-look'] = $old;
	$GLOBALS['options'][ $mods ]   = array( 'sidebars_widgets' => array( 'time' => time() - 20 * HOUR_IN_SECONDS ) );
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['from'] = 1;
	same( 'later: a theme that was the active one until 20 hours ago', array( false, time() - 20 * HOUR_IN_SECONDS ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['since'] ) );
	unset( $GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units']['theme-old-look'] );
	$GLOBALS['options'][ $mods ]['sidebars_widgets']['time'] = time() - 365 * DAY_IN_SECONDS;
	same( 'later: put here now, and replaced a year ago, so it waits', array( false, time() ), array( $look( 0 )[1], GuardNgin_Goes::watch()['units']['theme-old-look']['since'] ) );
	unset( $GLOBALS['options'][ $mods ] );

	// On and off between two looks.
	delete_option( GuardNgin_Goes::WATCH );
	unset( $GLOBALS['options']['recently_activated'] );
	same( 'on and off: before', $yes, $look( 50, 26, 2 ) );
	$GLOBALS['options']['recently_activated'] = array( $file => time() - HOUR_IN_SECONDS );
	same( 'on and off: also without another look', array( false, true ), $may() );
	same( 'on and off: the 24 hours begin with the click', array( false, time() - HOUR_IN_SECONDS ), array( $look( 0 )[0], GuardNgin_Goes::watch()['units'][ GOES_OFF ]['since'] ) );
	unset( $GLOBALS['options']['recently_activated'] );
	delete_option( GuardNgin_Goes::WATCH );
	$look( 26, 2 );
	$event( 1 );
	same( 'on and off: from the command line, so only GuardNgin saw it', array( false, true ), $may() );
	delete_option( GuardNgin_Events::OPTION );

	// GuardNgin sees the change of a theme itself.
	$look( 0 );
	GuardNgin_Goes::switched( 'other/other.php' );
	same( 'switched: another plugin changes nothing', $yes, $may() );
	GuardNgin_Goes::switched( $file );
	same( 'switched: this one', array( false, true ), $may() );
	delete_option( GuardNgin_Goes::WATCH );
	$look( 0 );
	GuardNgin_Goes::switched();
	same( 'switched: another theme, and nobody knows which one it was, so all of them wait', array( true, false ), $may() );
	same( 'switched: also after the next look', array( true, false ), $look( 0 ) );
	delete_option( GuardNgin_Goes::WATCH );
	$look( 0 );
	GuardNgin_Goes::switched( '', array( 'new-look', 'new-look' ) );
	same( 'switched: another theme was the active one, so this one does not wait', $yes, $may() );
	GuardNgin_Goes::switched( '', array( 'kid', 'old-look' ) );
	same( 'switched: its child was the active one', array( true, false ), $may() );

	// Nobody looked for some days, or the clock is wrong.
	delete_option( GuardNgin_Goes::WATCH );
	same( 'gap: three days without a look are possible', $yes, $look( 72, 0 ) );
	delete_option( GuardNgin_Goes::WATCH );
	same( 'gap: after five days nobody knows what was in between', $no, $look( 120, 0 ) );
	delete_option( GuardNgin_Goes::WATCH );
	$look( 0 );
	GuardNgin_Goes::look( time() + 30 * DAY_IN_SECONDS );
	same( 'clock: once a month ahead', $no, $may() );
	same( 'clock: and right again, so it waits', $no, $look( 0 ) );

	// A new version is still the same plugin.
	delete_option( GuardNgin_Goes::WATCH );
	$look( 30 );
	$GLOBALS['plugins'][ $file ]['Version'] = '1.3';
	same( 'a new version is still the same plugin', $yes, $look( 0 ) );
	// Nothing is off here, and GuardNgin remembers that it looked.
	$GLOBALS['options']['active_plugins'][] = $file;
	unset( $GLOBALS['themes']['old-look'] );
	GuardNgin_Goes::look();
	same( 'nothing is off: and it is noted that GuardNgin looked', array( array(), true ), array( GuardNgin_Goes::watch()['units'], GuardNgin_Goes::watch()['from'] > 0 ) );
	goes_end();
} );

group( 'goes: each of these alone stops it', static function () {
	goes_ready();
	same( 'stops: nothing does, so it goes', '', GuardNgin_Goes::stops( GOES_OFF, true ) );
	GuardNgin_Goes::$older = 0;
	// The clock can go on between the files and the backup. So the backup gets the second of the files here.
	clearstatcache();
	$same = max( array_map( 'filectime', array_merge( array( WP_PLUGIN_DIR . '/old-slider' ), glob( WP_PLUGIN_DIR . '/old-slider/*.php' ) ) ) );
	$GLOBALS['options']['updraft_backup_history'] = array( $same => end( $GLOBALS['options']['updraft_backup_history'] ) );
	same( 'stops: the files are of the same second as the backup, so nobody knows if they are in it', true, false !== strpos( GuardNgin_Goes::stops( GOES_OFF, true ), 'older than the last change' ) );
	goes_backup( true );
	same( 'stops: a backup of one second later has them', '', GuardNgin_Goes::stops( GOES_OFF, true ) );
	file_put_contents( WP_PLUGIN_DIR . '/old-slider/old-slider.php', '<?php // Changed.' );
	touch( WP_PLUGIN_DIR . '/old-slider/old-slider.php', time() - 365 * DAY_IN_SECONDS );
	same( 'stops: changed after it, with the time of last year, as an update does', true, false !== strpos( GuardNgin_Goes::stops( GOES_OFF, true ), 'older than the last change' ) );
	// lane deletions-safe: a file further down, and a picture.
	foreach ( array( 'inc/slide.php', 'slide.png' ) as $name ) {
		goes_backup( true );
		$is = GuardNgin_Goes::stops( GOES_OFF, true );
		file_put_contents( WP_PLUGIN_DIR . "/old-slider/$name", 'changed' );
		touch( WP_PLUGIN_DIR . "/old-slider/$name", time() - 365 * DAY_IN_SECONDS );
		same( "stops: $name changed after the backup", array( '', true ), array( $is, false !== strpos( GuardNgin_Goes::stops( GOES_OFF, true ), 'older than the last change' ) ) );
	}
	goes_ready();
	$was     = $GLOBALS['options'];
	$plugins = $GLOBALS['plugins'];
	$night   = $GLOBALS['zone'];
	$set     = current( $was['updraft_backup_history'] );
	$time    = key( $was['updraft_backup_history'] );
	$backup  = static function ( $sets ) {
		$GLOBALS['options']['updraft_backup_history'] = $sets;
	};
	$fix     = 'clean-' . GOES_OFF;
	$cases   = array(
		// Name => what happened, words of the answer, does it stop a click too?
		'no backup'                             => array( static function () use ( $backup ) {
			$backup( array() );
		}, 'there is no complete backup yet', true ),
		'a backup without the themes'           => array( static function () use ( $backup, $set, $time ) {
			$backup( array( $time => array_diff_key( $set, array( 'themes' => 1 ) ) ) );
		}, 'there is no complete backup yet', true ),
		'a file of the backup is gone'          => array( static function () use ( $backup, $set, $time ) {
			$backup( array( $time => array( 'uploads' => array( 'backup_gone.zip' ) ) + $set ) );
		}, 'there is no complete backup yet', true ),
		'a file of the backup is half'          => array( static function () use ( $backup, $set, $time ) {
			$backup( array( $time => array( 'plugins-size' => 400 ) + $set ) );
		}, 'there is no complete backup yet', true ),
		'a backup of tomorrow'                  => array( static function () use ( $backup, $set ) {
			$backup( array( time() + DAY_IN_SECONDS => $set ) );
		}, 'there is no complete backup yet', true ),
		'a backup of 9 days ago'                => array( static function () use ( $backup, $set ) {
			$backup( array( time() - 9 * DAY_IN_SECONDS => $set ) );
		}, 'must be younger than 8 days', true ),
		'a backup older than the last update'   => array( static function () use ( $backup, $set ) {
			$backup( array( time() - DAY_IN_SECONDS => $set ) );
		}, 'older than the last change of wp-content/plugins/old-slider', true ),
		'the plugins are not in the backup'     => array( static function () {
			$GLOBALS['options']['updraft_include_plugins'] = 0;
		}, 'the backup does not have the plugins in it', true ),
		'a network'                             => array( static function () {
			$GLOBALS['stub_multisite'] = true;
		}, 'a network of websites', true ),
		'DISALLOW_FILE_MODS'                    => array( static function () {
			$GLOBALS['no_file_mods'] = true;
		}, 'DISALLOW_FILE_MODS', true ),
		'GuardNgin needs it for an Undo'        => array( static function () {
			$old = array( 'time' => time() - DAY_IN_SECONDS, 'fix' => 'cache-swap', 'old' => array( 'old-slider/old-slider.php' ) );
			$GLOBALS['options'][ GuardNgin_Cache_Swap::OLD ] = GuardNgin_Sealed::sealed( GuardNgin_Cache_Swap::OLD, $old );
			// lane cache-only: only while the change runs. After it the old plugin has a copy of its own.
			$GLOBALS['options'][ GuardNgin_Cache_Swap::STATE ] = GuardNgin_Sealed::sealed( GuardNgin_Cache_Swap::STATE, array( 'stage' => 'try', 'end' => 0 ) + $old );
		}, 'for an Undo', true ),
		'another plugin needs it'               => array( static function () {
			$GLOBALS['plugins']['other/other.php']['RequiresPlugins'] = 'something, old-slider';
		}, 'the plugin Other needs it', true ),
		'somebody switched it off an hour ago'  => array( static function () {
			$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['from'] = 1;
			$GLOBALS['options']['recently_activated']            = array( 'old-slider/old-slider.php' => time() - HOUR_IN_SECONDS );
		}, 'less than 24 hours ago', false ),
		'GuardNgin has not looked'              => array( static function () {
			delete_option( GuardNgin_Goes::WATCH );
		}, 'has not looked at it yet', false ),
		'a person pressed "Keep"'               => array( static function () {
			$GLOBALS['options'][ GuardNgin_Goes::KEEP ] = array( GOES_OFF => time() );
		}, 'to keep it', false ),
		'a person ignores the list of them'     => array( static function () {
			GuardNgin_Settings::save( array( 'ignored' => array( 'updates-inactive' ) ) );
		}, 'somebody ignores the point about it', false ),
		'a person ignores the new point'        => array( static function () {
			GuardNgin_Settings::save( array( 'ignored' => array( 'updates-goes-plugins' ) ) );
		}, 'somebody ignores the point about it', false ),
		'a person brought it back'              => array( static function () use ( $fix ) {
			$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( $fix => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
		}, 'somebody brought it back', false ),
	);
	foreach ( $cases as $name => $case ) {
		$out = array();
		foreach ( array( true, false ) as $auto ) {
			$GLOBALS['options'] = $was;
			$case[0]();
			$out[] = GuardNgin_Goes::stops( GOES_OFF, $auto );
			$GLOBALS['stub_multisite'] = false;
			$GLOBALS['no_file_mods']   = false;
			$GLOBALS['plugins']        = $plugins;
			$GLOBALS['zone']           = $night;
		}
		same( "stops: $name", array( true, $case[2] ), array( false !== strpos( $out[0], $case[1] ), $case[2] ? false !== strpos( $out[1], $case[1] ) : '' !== $out[1] ) );
	}
	$GLOBALS['options'] = $was;
	same( 'stops: and now it can go again', '', GuardNgin_Goes::stops( GOES_OFF, true ) );
	$r = GuardNgin_Clean::start( GOES_OFF, false );
	same( 'stops: a click goes the same way', array( true, GOES_GONE ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );

	// It was decided before, and the button is pressed anyway. Not one of these starts a job.
	goes_ready();
	$GLOBALS['options']['updraft_backup_history'] = array();
	$r = GuardNgin_Clean::start( GOES_OFF, false );
	same( 'stops: a click without a backup deletes nothing', array( false, 'night', GOES_STAYS, array() ), array( $r['ok'], $r['later'], goes_is( 'plugins/old-slider' ), GuardNgin_Clean::jobs() ) );
	goes_backup();
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'stops: an open sign of a break-in', array( false, true, GOES_STAYS ), array( $r['ok'], false !== strpos( $r['message'], 'open sign of a break-in' ), goes_is( 'plugins/old-slider' ) ) );

	// An old php.ini in wp-content stays open for months. It stays there, so it holds back no plugin. Every other sign does.
	$ini    = GuardNgin_Tools::item( 'security-php-opened', 'ask', 'Settings files of PHP that open closed functions: 1' );
	$php    = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	$signs  = static function ( ...$items ) {
		goes_ready();
		$GLOBALS['options']['guardngin_results']['security'] = array( 'time' => time(), 'items' => $items );
	};
	$signs( $ini );
	same( 'beside: it is a sign, but not for plugins', array( true, '', null, 'security-php-opened', true ), array( GuardNgin_Runner::is_sign( $ini ), GuardNgin_Clean_Proof::alarm(), GuardNgin_Clean_Proof::sign(), GuardNgin_Clean_Proof::sign( true )['id'], false !== strpos( GuardNgin_Clean_Proof::alarm( true ), 'open sign of a break-in' ) ) );
	$file = WP_CONTENT_DIR . '/php.ini';
	$done = new ReflectionProperty( 'GuardNgin_Watch', 'done' );
	PHP_VERSION_ID < 80100 && $done->setAccessible( true );
	$done->setValue( null, array() ); // A new request.
	file_put_contents( $file, "disable_functions = none\n" );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	goes_on();
	$last = wp_list_filter( GuardNgin_Events::all(), array( 'id' => 'watch-plugin-deleted' ) );
	same( 'beside: History has its name', 'Old Slider', $last ? current( $last )['data']['name'] : 'no line' );
	same( 'beside: the plugin goes, and the file is still there', array( true, GOES_GONE, "disable_functions = none\n" ), array( $r['ok'], goes_is( 'plugins/old-slider' ), file_get_contents( $file ) ) );
	unlink( $file );
	foreach ( array( array( $ini, $php ), array( $php, $ini ) ) as $n => $both ) {
		$signs( ...$both );
		$r = GuardNgin_Clean::start( GOES_OFF, true );
		same( "beside: another sign next to it still stops everything, $n", array( false, true, GOES_STAYS, 'files-uploads-php' ), array( $r['ok'], false !== strpos( $r['message'], 'open sign of a break-in' ), goes_is( 'plugins/old-slider' ), GuardNgin_Clean_Proof::sign()['id'] ) );
	}
	same( 'beside: only this one', array( 'security-php-opened' ), GuardNgin_Clean_Proof::BESIDE );
	// GuardNgin has deleted such a file, and here is one again: somebody writes it now.
	$signs( $ini );
	$GLOBALS['options'][ GuardNgin_Old_Ini::OPTION ] = array( 'time' => time() - DAY_IN_SECONDS, 'day' => 1, 'clean' => true );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'beside: it came back, so everything stays', array( false, true, GOES_STAYS ), array( $r['ok'], false !== strpos( $r['message'], 'open sign of a break-in' ), goes_is( 'plugins/old-slider' ) ) );
	$signs();
	same( 'beside: it is gone and did not come back, so nothing is stopped', '', GuardNgin_Clean_Proof::alarm() );
	delete_option( GuardNgin_Old_Ini::OPTION );

	// Such a file in the folder of the plugin itself can be the proof.
	foreach ( array( 'php.ini' => "disable_functions =\n", 'inc/.user.ini' => "exec = On\n" ) as $name => $text ) {
		$signs( $ini );
		$file = WP_PLUGIN_DIR . '/old-slider/' . $name;
		is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0755, true );
		foreach ( array( $text => false, "memory_limit = 256M\n" => true ) as $inside => $can ) {
			file_put_contents( $file, $inside );
			touch( $file, time() - 400 * DAY_IN_SECONDS );
			GuardNgin_Goes::look();
			$why = GuardNgin_Goes::stops( GOES_OFF, true );
			same( "beside: $name in its own folder, " . trim( $inside ), array( $can, ! $can ), array( '' === $why, false !== strpos( $why, 'can be a sign of a break-in' ) ) );
		}
		unlink( $file );
	}
	goes_ready();
	$GLOBALS['options']['guardngin_results'] = array();
	same( 'stops: nobody has looked for signs of a break-in', false, GuardNgin_Clean::start( GOES_OFF, true )['ok'] );
	goes_end();
} );

group( 'goes: the folder itself', static function () {
	$late = static function ( $file, $time = DAY_IN_SECONDS * 3 ) {
		goes_site( array(), array( "plugins/old-slider/$file" => 'x' ) );
		touch( WP_PLUGIN_DIR . "/old-slider/$file", time() + $time );
		clearstatcache();
		return GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) );
	};
	same( 'folder: a file that came days later can be from a visitor, or from a break-in', array( true, true ), array( false !== strpos( $late( 'inc/new.php' ), 'inc/new.php' ), false !== strpos( $late( 'cv.pdf' ), 'somebody wrote into its folder later' ) ) );
	same( 'folder: a translation, a text about it, and a file of the same day', array( '', '', '' ), array( $late( 'languages/old-slider-ms.mo' ), $late( 'readme.txt' ), $late( 'inc/new.php', HOUR_IN_SECONDS ) ) );
	// The log of PHP itself.
	$log = static function ( $file, $text, $path = 'plugins/old-slider', $slug = GOES_OFF ) {
		goes_site( array(), array( "$path/$file" => $text ) );
		touch( WP_CONTENT_DIR . "/$path/$file", time() + 3 * DAY_IN_SECONDS );
		clearstatcache();
		return GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( $slug ) );
	};
	$line = "[01-Jan-2027 10:00:00 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function add_action() in /home/x/functions.php:12\n";
	foreach ( array( 'error_log', 'php_errorlog', 'debug.log', 'inc/error_log' ) as $file ) {
		same( "folder: $file is only the log of PHP", '', $log( $file, $line ) );
		same( "folder: $file with code in it can be anything", true, false !== strpos( $log( $file, $line . '<?php eval( $_POST[1] );' ), basename( $file ) ) );
	}
	same( 'folder: the log in a theme', '', $log( 'error_log', $line, 'themes/old-look', 'theme-old-look' ) );
	same( 'folder: an empty log', '', $log( 'error_log', '' ) );
	same( 'folder: a log of 3 MB', '', $log( 'error_log', str_repeat( $line, 25000 ) ) );
	same( 'folder: code at its very end, and where two parts of it meet', array( true, true ), array( '' !== $log( 'error_log', str_repeat( $line, 25000 ) . '<?' ), '' !== $log( 'error_log', str_repeat( 'x', MB_IN_BYTES - 1 ) . '<?' . $line ) ) );
	same( 'folder: short code', true, '' !== $log( 'error_log', $line . '<?=`$_GET[1]`?>' ) );
	same( 'folder: other names are no log', array( true, true, true, true ), array( '' !== $log( 'error_log.php', $line ), '' !== $log( 'my-error_log', $line ), '' !== $log( 'error_log/x.txt', $line ), '' !== $log( 'access.log', $line ) ) );
	// join 1517: a log that is too large for a copy. Files with a hole in them, so they need no space.
	foreach ( array( 'error_log', 'inc/error_log' ) as $file ) {
		$log( $file, $line );
		$h = fopen( WP_PLUGIN_DIR . "/old-slider/$file", 'r+' );
		ftruncate( $h, 111 * MB_IN_BYTES );
		fclose( $h );
		clearstatcache();
		same( "folder: $file is too large, and the reason is its size", "GuardNgin cannot copy it: the log wp-content/plugins/old-slider/$file is too large for that, 111 MB", GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) ) );
	}
	goes_days();
	goes_backup();
	$old = GuardNgin_Goes::unit( GOES_OFF );
	same( 'folder: the point of the plugins that are off says it too', 'Old Slider (stays: GuardNgin cannot copy it: the log wp-content/plugins/old-slider/inc/error_log is too large for that, 111 MB)', GuardNgin_Goes::says( GuardNgin_Goes::plan(), $old['files'][0], 'Old Slider' ) );
	rename( WP_PLUGIN_DIR . '/old-slider/inc/error_log', WP_PLUGIN_DIR . '/old-slider/inc/film.mp4' );
	same( 'folder: another large file', 'GuardNgin cannot copy it: it is very large', GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) ) );
	$log( 'error_log', $line );
	file_put_contents( WP_PLUGIN_DIR . '/old-slider/cv.pdf', 'x' );
	touch( WP_PLUGIN_DIR . '/old-slider/cv.pdf', time() + 3 * DAY_IN_SECONDS );
	clearstatcache();
	same( 'folder: a log and a file of somebody, so it stays for that one', 'somebody wrote into its folder later, and nobody knows what that is: cv.pdf', GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) ) );
	rename( WP_PLUGIN_DIR . '/old-slider/error_log', WP_PLUGIN_DIR . '/old-slider/away' );
	unlink( WP_PLUGIN_DIR . '/old-slider/cv.pdf' );
	symlink( WP_PLUGIN_DIR . '/old-slider/away', WP_PLUGIN_DIR . '/old-slider/error_log' );
	same( 'folder: a link with this name', 0, strpos( GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) ), 'GuardNgin cannot copy it' ) );
	$log( 'error_log', $line );
	goes_days();
	goes_backup();
	GuardNgin_Goes::$older = 4 * DAY_IN_SECONDS;
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'folder: with a log it goes', array( true, GOES_GONE ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );
	goes_undo( GOES_OFF );
	same( 'folder: and the log was in the copy', $line, file_get_contents( WP_PLUGIN_DIR . '/old-slider/error_log' ) );

	$late( 'inc/new.php' );
	goes_days();
	goes_backup();
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'folder: so it stays', array( false, GOES_STAYS ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );

	goes_site();
	symlink( WP_CONTENT_DIR . '/themes', WP_PLUGIN_DIR . '/old-slider/link' );
	same( 'folder: a link to another place cannot be copied', 0, strpos( GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) ), 'GuardNgin cannot copy it' ) );
	goes_site();
	if ( ! function_exists( 'posix_geteuid' ) || posix_geteuid() ) {
		foreach ( array( WP_PLUGIN_DIR . '/old-slider', WP_PLUGIN_DIR ) as $dir ) {
			chmod( $dir, 0555 );
			clearstatcache();
			$why = GuardNgin_Goes_Use::folder( GuardNgin_Goes::unit( GOES_OFF ) );
			chmod( $dir, 0755 );
			same( 'folder: not writable: ' . basename( $dir ), 0, strpos( $why, 'the server does not let GuardNgin move the folder' ) );
		}
	}
	goes_end();
} );

group( 'goes: somebody still uses it', static function () {
	$try = static function ( $do, $site = array(), $slug = GOES_OFF, $path = 'plugins/old-slider' ) {
		goes_site( ...$site );
		$do();
		goes_days();
		goes_backup();
		$r = GuardNgin_Clean::start( $slug, true );
		return array( $r['ok'] ? '' : preg_replace( '~^Nothing was deleted, because it is still in use: |\.$~', '', $r['message'] ), goes_is( $path ) );
	};
	$write = static function ( $path, $text ) {
		return static function () use ( $path, $text ) {
			is_dir( dirname( $path ) ) || mkdir( dirname( $path ), 0755, true );
			file_put_contents( $path, $text );
		};
	};
	$page = static function ( $text ) {
		return static function () use ( $text ) {
			$GLOBALS['wpdb']->pages = array( array( 'id' => 12, 'type' => 'page', 'name' => 'About', 'text' => $text ) );
		};
	};
	$own  = get_stylesheet();
	same( 'use: a page shows a picture out of its folder', array( 'the page "About" (a file of it)', GOES_STAYS ), $try( $page( '<img src="https://www.example.com/wp-content/plugins/old-slider/slide.png">' ) ) );
	same( 'use: a setting has such an address', array( 'the setting et_divi (a file of it)', GOES_STAYS ), $try( static function () {
		$GLOBALS['options']['et_divi'] = array( 'logo' => '/wp-content/plugins/old-slider/slide.png' );
	} ) );
	same( 'use: the theme loads a part of it', array( "the theme $own", GOES_STAYS ), $try( $write( WP_CONTENT_DIR . "/themes/$own/part.php", "<?php include WP_PLUGIN_DIR . '/old-slider/inc/slide.php';" ) ) );
	same( 'use: another plugin loads a part of it', array( 'the plugin other', GOES_STAYS ), $try( $write( WP_PLUGIN_DIR . '/other/part.php', "<?php require_once dirname( __DIR__ ) . '/old-slider/inc/slide.php';" ) ) );
	same( 'use: the server loads a file of it before every page', array( '.htaccess', GOES_STAYS ), $try( $write( ABSPATH . '.htaccess', "php_value auto_prepend_file /home/x/wp-content/plugins/old-slider/inc/slide.php\n" ) ) );
	@unlink( ABSPATH . '.htaccess' );
	same( 'use: the pages cannot be read, so nobody knows', GOES_STAYS, $try( static function () {
		$GLOBALS['wpdb']->down = 'p.post_content';
	} )[1] );

	// lane deletions-safe: the folder and the file in it are named in two places. The five ways of the review, and who can do it.
	$ways = array(
		'a constant'        => "define( 'X', WP_PLUGIN_DIR . '/old-slider' ); require_once X . '/inc/slide.php';",
		'a variable'        => "\$dir = WP_PLUGIN_DIR . '/old-slider'; if ( is_dir( \$dir ) ) { require \$dir . '/inc/slide.php'; }",
		'pieces'            => "\$f = trailingslashit( WP_PLUGIN_DIR ) . 'old-slider' . '/inc/slide.php'; include \$f;",
		'sprintf'           => "\$f = sprintf( '%s/%s/inc/slide.php', WP_PLUGIN_DIR, 'old-slider' ); include \$f;",
		'a path, then load' => "\$lib = WP_PLUGIN_DIR . '/old-slider/inc/slide.php'; include \$lib;",
		'its main file'     => "\$f = WP_PLUGIN_DIR . '/old-slider/old-slider.php'; if ( file_exists( \$f ) ) { include_once \$f; }",
		'the folder beside' => "\$dir = dirname( __DIR__, 2 ) . '/plugins/old-slider'; require \$dir . '/inc/slide.php';",
	);
	$who = array(
		'the active theme' => array( WP_CONTENT_DIR . "/themes/$own/part.php", "the theme $own" ),
		'another plugin'   => array( WP_PLUGIN_DIR . '/other/part.php', 'the plugin other' ),
		'mu-plugins'       => array( WPMU_PLUGIN_DIR . '/load.php', GuardNgin_Tools::short( WPMU_PLUGIN_DIR . '/load.php' ) ),
		'a file that WordPress loads first' => array( WP_CONTENT_DIR . '/db.php', GuardNgin_Tools::short( WP_CONTENT_DIR . '/db.php' ) ),
		'wp-config.php'    => array( ABSPATH . 'wp-config.php', 'wp-config.php' ),
	);
	foreach ( $who as $where => $w ) {
		foreach ( $ways as $way => $code ) {
			$old = is_file( $w[0] ) ? file_get_contents( $w[0] ) : null;
			same( "use: $where, $way", array( $w[1], GOES_STAYS ), $try( $write( $w[0], "<?php\n$code\n" ) ) );
			null === $old ? @unlink( $w[0] ) : file_put_contents( $w[0], $old );
		}
	}
	foreach ( array(
		'a path behind a variable' => "\$all = WP_PLUGIN_DIR; \$f = \$all . '/old-slider/inc/slide.php'; include \$f;",
		'a path in one text'       => "\$all = WP_PLUGIN_DIR; \$f = \"{\$all}/old-slider/inc/slide.php\"; include \$f;",
		'the name in a variable'   => "\$name = 'old-slider'; \$f = WP_PLUGIN_DIR . \"/\$name/inc/slide.php\"; include \$f;",
		'the name in a constant'   => "define( 'HELPER', 'old-slider' ); \$f = WP_PLUGIN_DIR . '/' . HELPER . '/inc/slide.php'; include \$f;",
	) as $way => $code ) {
		same( "use: the active theme, $way", array( "the theme $own", GOES_STAYS ), $try( $write( WP_CONTENT_DIR . "/themes/$own/part.php", "<?php\n$code\n" ) ) );
	}
	same( 'use: a list of names in a file that loads plugins before WordPress', GOES_STAYS, $try( $write( WPMU_PLUGIN_DIR . '/load.php', "<?php foreach ( array( 'old-slider', 'other' ) as \$p ) { include WP_PLUGIN_DIR . \"/\$p/inc/slide.php\"; }" ) )[1] );
	@unlink( WPMU_PLUGIN_DIR . '/load.php' );

	// A name in a list, a question or a text. Most themes have that, and it must not keep a plugin for ever.
	$names = array(
		'a list of recommended plugins' => "\$all = array( array( 'name' => 'Old Slider', 'slug' => 'old-slider', 'source' => get_template_directory() . '/plugins/old-slider.zip', 'required' => true ) ); tgmpa( \$all );",
		'is it on?'                     => "\$on = is_plugin_active( 'old-slider/old-slider.php' ) || class_exists( 'Old_Slider' ) || file_exists( WP_PLUGIN_DIR . '/old-slider/old-slider.php' );",
		'its version'                   => "\$f = WP_PLUGIN_DIR . '/old-slider/old-slider.php'; if ( file_exists( \$f ) ) { include_once ABSPATH . 'wp-admin/includes/plugin.php'; \$v = get_plugin_data( \$f ); }",
		'a question for the name'       => "\$all = WP_PLUGIN_DIR; if ( 'old-slider' === \$slug ) { echo __( 'Include the slider', 'old-slider' ); }",
		'the name for a button'         => "\$slug = 'old-slider'; \$all = WP_PLUGIN_DIR; install_button( \$slug );",
		'its address'                   => "echo 'https://wordpress.org/plugins/old-slider/';",
		'a comment'                     => "// require WP_PLUGIN_DIR . '/old-slider/inc/slide.php';\n/* define( 'X', WP_PLUGIN_DIR . '/old-slider' ); */",
		'another name'                  => "\$dir = WP_PLUGIN_DIR . '/old-slider-pro'; require WP_PLUGIN_DIR . '/my-old-slider/inc/slide.php';",
	);
	foreach ( array_slice( $who, 0, 3 ) as $where => $w ) {
		foreach ( $names as $way => $code ) {
			// Who loads something before WordPress can have a list of names of files, and there it counts.
			$goes = 'mu-plugins' !== $where || ! in_array( $way, array( 'is it on?', 'its version', 'a question for the name', 'the name for a button' ), true );
			same( "use: $where, only $way", $goes ? GOES_GONE : GOES_STAYS, $try( $write( $w[0], "<?php\n$code\n" ) )[1] );
			'mu-plugins' === $where && @unlink( $w[0] );
		}
	}
	same( 'use: a comment in .htaccess', GOES_GONE, $try( $write( ABSPATH . '.htaccess', "# BEGIN /plugins/old-slider/\n# END old-slider\n" ) )[1] );
	@unlink( ABSPATH . '.htaccess' );

	// These do not count.
	same( 'use: another plugin only asks whether it is on', array( '', GOES_GONE ), $try( $write( WP_PLUGIN_DIR . '/other/part.php', "<?php \$is = is_plugin_active( 'old-slider/old-slider.php' ) || file_exists( WP_PLUGIN_DIR . '/old-slider/old-slider.php' );" ) ) );
	same( 'use: a plugin that is off shows nothing, so its short code on a page loses nothing', array( '', GOES_GONE ), $try( $page( '[old_slider id="3"]' ) ) );
	same( 'use: a theme that nobody uses loads it', array( '', GOES_GONE ), $try( $write( WP_CONTENT_DIR . '/themes/old-look/part.php', "<?php include WP_PLUGIN_DIR . '/old-slider/inc/slide.php';" ) ) );
	same( 'use: the list of updates names it', array( '', GOES_GONE ), $try( static function () {
		$GLOBALS['options']['auto_update_plugins'] = array( '/plugins/old-slider/' );
	} ) );

	// lane deletions-safe: pictures and fonts in a style, a script or a list. Of the active theme, its parent and mu-plugins.
	$css = array(
		"themes/$own/style.css"       => array( "#header { background: url(../../plugins/old-slider/slide.png) }", "the theme $own" ),
		"themes/$own/js/a.js"         => array( "var x = '/wp-content/plugins/old-slider/slide.png';", "the theme $own" ),
		"themes/$own/theme.json"      => array( '{"src":"file:..\/..\/plugins\/old-slider\/slide.woff2"}', "the theme $own" ),
		'themes/the-parent/style.css' => array( "@font-face { src: url('/wp-content/plugins/old-slider/a.woff2') }", 'the theme the-parent' ),
		'mu-plugins/look.css'         => array( '.a { background: url(../plugins/old-slider/slide.png) }', GuardNgin_Tools::short( WPMU_PLUGIN_DIR . '/look.css' ) ),
	);
	$was_parent = isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : null;
	foreach ( $css as $path => list( $text, $who ) ) {
		$is = $try( static function () use ( $write, $path, $text ) {
			$GLOBALS['template'] = strpos( $path, 'the-parent' ) ? 'the-parent' : get_stylesheet();
			$write( WP_CONTENT_DIR . '/' . $path, $text )();
		} );
		same( "use: $path shows a file of it", array( $who, GOES_STAYS ), $is );
		strpos( $path, 'mu-plugins' ) === 0 && unlink( WP_CONTENT_DIR . '/' . $path );
	}
	foreach ( array(
		"themes/$own/style.css"    => '.old-slider { color: red } /* https://wordpress.org/plugins/old-slider/ */ .b { background: url(old-slider/a.png) }',
		"themes/$own/big.js"       => "'/plugins/old-slider/a.png'" . str_repeat( ' ', 2 * MB_IN_BYTES ),
		'themes/old-look/b.css'    => '.a { background: url(../../plugins/old-slider/slide.png) }',
		'plugins/other/b.css'      => '.a { background: url(../old-slider/slide.png) }',
	) as $path => $text ) {
		same( "use: $path does not count", array( '', GOES_GONE ), $try( $write( WP_CONTENT_DIR . '/' . $path, $text ) ) );
	}
	if ( null === $was_parent ) {
		unset( $GLOBALS['template'] );
	} else {
		$GLOBALS['template'] = $was_parent;
	}

	// A theme.
	same( 'use: a plugin shows this theme to some visitors', array( 'the setting mobile_theme (its name)', GOES_STAYS ), $try( static function () {
		$GLOBALS['options']['mobile_theme'] = 'old-look';
	}, array(), 'theme-old-look', 'themes/old-look' ) );
	same( 'use: the active theme loads a part of another theme', array( "the theme $own", GOES_STAYS ), $try( $write( WP_CONTENT_DIR . "/themes/$own/part.php", "<?php require get_theme_root() . '/old-look/index.php';" ), array(), 'theme-old-look', 'themes/old-look' ) );

	// A plugin that is on, and that nobody needs here.
	$map  = array( array( 'wp-sitemap-page/wp-sitemap-page.php' => 'WP Sitemap Page' ), array(), array( 'wp-sitemap-page/wp-sitemap-page.php' ) );
	$load = static function ( $then = null ) {
		return static function () use ( $then ) {
			include WP_PLUGIN_DIR . '/wp-sitemap-page/wp-sitemap-page.php';
			$then && $then();
		};
	};
	$slug = 'plugin-wp-sitemap-page';
	$path = 'plugins/wp-sitemap-page';
	$r    = $try( static function () {}, $map, $slug, $path );
	same( 'on: it did not run in this request, so nobody knows what it shows', array( true, GOES_STAYS, true ), array( false !== strpos( $r[0], 'what the plugin itself shows on the pages' ), $r[1], in_array( 'wp-sitemap-page/wp-sitemap-page.php', get_option( 'active_plugins' ), true ) ) );
	same( 'on: its short code is on a page', array( 'the page "About" (its short code or block)', GOES_STAYS ), $try( $load( $page( '[wp_sitemap_page]' ) ), $map, $slug, $path ) );
	same( 'on: still switched on then', true, in_array( 'wp-sitemap-page/wp-sitemap-page.php', get_option( 'active_plugins' ), true ) );

	// What it shows is in no list: GuardNgin asks WordPress which short codes, blocks and widgets come from its folder.
	$shows = static function ( $then ) use ( $load ) {
		return $load( static function () use ( $then ) {
			file_put_contents( WP_PLUGIN_DIR . '/wp-sitemap-page/show.php', "<?php\nif ( ! function_exists( 'goes_show' ) ) {\n\tfunction goes_show() {}\n\tclass Goes_Widget {\n\t\tpublic \$id_base = 'goes_tree';\n\t\tpublic \$name = 'Tree';\n\t\tpublic function widget() {}\n\t}\n}\n" );
			include WP_PLUGIN_DIR . '/wp-sitemap-page/show.php';
			$then();
		} );
	};
	$tags  = isset( $GLOBALS['shortcode_tags'] ) ? $GLOBALS['shortcode_tags'] : null;
	same( 'on: a short code that only WordPress knows', array( 'the page "About" (its short code or block)', GOES_STAYS ), $try( $shows( static function () use ( $page ) {
		$GLOBALS['shortcode_tags'] = array( 'goes_tree' => 'goes_show', 'other' => 'strlen' );
		$page( 'Hello [goes_tree depth="2"]' )();
	} ), $map, $slug, $path ) );
	same( 'on: a short code of somebody else does not count', array( '', true ), array( $try( $shows( static function () use ( $page ) {
		$page( 'Hello [other]' )();
	} ), $map, $slug, $path )[0], ! in_array( 'wp-sitemap-page/wp-sitemap-page.php', get_option( 'active_plugins' ), true ) ) );
	$GLOBALS['shortcode_tags'] = array();
	$GLOBALS['stub_blocks']    = array( 'goes/tree' => (object) array( 'render_callback' => 'goes_show' ) );
	same( 'on: a block', array( 'the page "About" (its short code or block)', GOES_STAYS ), $try( $shows( $page( '<!-- wp:goes/tree {"depth":2} /-->' ) ), $map, $slug, $path ) );
	$GLOBALS['stub_blocks']  = array( 'goes/tree' => (object) array( 'editor_script_handles' => array( 'goes-tree' ) ) );
	$GLOBALS['stub_scripts'] = array( 'goes-tree' => (object) array( 'src' => 'https://www.example.com/wp-content/plugins/wp-sitemap-page/tree.js' ) );
	same( 'on: a block that only has a script of it', array( 'the page "About" (its short code or block)', GOES_STAYS ), $try( $shows( $page( '<!-- wp:goes/tree /-->' ) ), $map, $slug, $path ) );
	unset( $GLOBALS['stub_blocks'], $GLOBALS['stub_scripts'] );
	$widget = static function () {
		$GLOBALS['wp_widget_factory'] = (object) array( 'widgets' => array( new Goes_Widget() ) );
	};
	$GLOBALS['stub_widgets'] = array( 'goes_tree' );
	same( 'on: a widget', array( 'the widget "Tree"', GOES_STAYS ), $try( $shows( $widget ), $map, $slug, $path ) );
	$GLOBALS['stub_widgets'] = array();
	same( 'on: a widget that stands on no page', '', $try( $shows( $widget ), $map, $slug, $path )[0] );
	unset( $GLOBALS['stub_widgets'], $GLOBALS['wp_widget_factory'], $GLOBALS['shortcode_tags'] );
	null === $tags || $GLOBALS['shortcode_tags'] = $tags;
	goes_site( ...$map );
	$load()();
	goes_days();
	goes_backup();
	$r = GuardNgin_Clean::start( $slug, true );
	same( 'on: nobody uses it. This request switches it off, and the next one goes on', array( true, GOES_STAYS[0], false ), array( $r['ok'], goes_is( $path )[0], in_array( 'wp-sitemap-page/wp-sitemap-page.php', get_option( 'active_plugins' ), true ) ) );
	goes_on();
	same( 'on: and it is gone', GOES_GONE, goes_is( $path ) );
	$r = goes_undo( $slug );
	same( 'on: Undo brings it back, and it is on again', array( true, GOES_STAYS, true ), array( $r['ok'], goes_is( $path ), in_array( 'wp-sitemap-page/wp-sitemap-page.php', get_option( 'active_plugins' ), true ) ) );

	goes_site( array( 'http-headers/http-headers.php' => 'HTTP Headers' ), array(), array( 'http-headers/http-headers.php' ) );
	same( 'on: it wrote nothing into the files of the server', '', GuardNgin_Goes_Use::marks( 'http-headers' ) );
	file_put_contents( ABSPATH . '.htaccess', "# BEGIN HttpHeaders - 2\nHeader set X-Frame-Options SAMEORIGIN\n# END HttpHeaders - 2\n" );
	goes_days();
	goes_backup();
	same( 'on: without it nobody would take its rules out again', true, false !== strpos( GuardNgin_Goes::stops( 'plugin-http-headers', true ), 'its rules are in the file .htaccess' ) );
	unlink( ABSPATH . '.htaccess' );
	goes_end();
} );

group( 'goes: the whole way, and Undo', static function () {
	goes_ready();
	$on     = get_option( 'active_plugins' );
	$before = goes_files( 'plugins' );
	$r      = GuardNgin_Fixes::apply( 'clean-' . GOES_OFF, 'automatic' );
	$line   = array_slice( GuardNgin_Fixes::log(), -1 )[0];
	same( 'way: it is gone, with its version in History', array( true, GOES_GONE, 1 ), array( $r['ok'], goes_is( 'plugins/old-slider' ), preg_match( '~^The plugin Old Slider 1\.2 is deleted\. The website was tested\. A copy stays until \d{4}-\d\d-\d\d, and Undo puts everything back\.$~D', $line['message'] ) ) );
	same( 'way: nothing else went', array( $on, array() ), array( get_option( 'active_plugins' ), array_filter( array_keys( array_diff_key( $before, goes_files( 'plugins' ) ) ), static function ( $path ) {
		return 0 !== strpos( $path, '/old-slider' );
	} ) ) );
	same( 'way: the title of the line', 'Delete the plugin Old Slider', GuardNgin_Fixes::all()[ 'clean-' . GOES_OFF ]['title'] );
	unset( $GLOBALS['plugins']['old-slider/old-slider.php'] );
	GuardNgin_Goes::look();
	same( 'way: also later, when nothing of it is here any more', 'Delete the plugin Old Slider', GuardNgin_Fixes::all()[ 'clean-' . GOES_OFF ]['title'] );
	$r = GuardNgin_Fixes::undo( $line['key'] );
	same( 'undo: every file is back as it was, and no copy stays', array( true, $before, GOES_STAYS ), array( $r['ok'], goes_files( 'plugins' ), goes_is( 'plugins/old-slider' ) ) );
	same( 'undo: it says so', 'The plugin Old Slider 1.2 is back. It is switched off, as before. GuardNgin does not delete it again by itself.', $r['message'] );
	$GLOBALS['plugins']['old-slider/old-slider.php'] = array( 'Name' => 'Old Slider', 'Version' => '1.2', 'RequiresPlugins' => '' );
	goes_days();
	goes_backup();
	same( 'undo: it does not go again by itself', array( true, false ), array( false !== strpos( GuardNgin_Goes::stops( GOES_OFF, true ), 'somebody brought it back' ), isset( goes_points()[ 'updates-goes-' . GOES_OFF ] ) ) );
	same( 'undo: a person still can', '', GuardNgin_Goes::stops( GOES_OFF, false ) );

	// A plugin that is only one file. The folder of all plugins must never be the thing that goes.
	goes_ready( array( 'hello.php' => 'Hello' ) );
	$hello  = GuardNgin_Goes::slug( 'plugin', 'hello.php' );
	$before = goes_files( 'plugins' );
	$r      = GuardNgin_Clean::start( $hello, true );
	$after  = goes_files( 'plugins' );
	same( 'one file: only this file went', array( true, array( '/hello.php' ) ), array( $r['ok'], array_keys( array_diff_key( $before, $after ) ) ) );
	same( 'one file: and it comes back', array( true, $before ), array( goes_undo( $hello )['ok'], goes_files( 'plugins' ) ) );

	// A theme.
	goes_ready();
	$before = goes_files( 'themes' );
	$r      = GuardNgin_Clean::start( 'theme-old-look', true );
	same( 'theme: it is gone, and the others stay', array( true, 0, array( '/old-look', '/old-look/index.php', '/old-look/style.css' ) ), array( $r['ok'], strpos( $r['message'], 'The theme Old Look 1.0 is deleted.' ), array_keys( array_diff_key( $before, goes_files( 'themes' ) ) ) ) );
	$r = goes_undo( 'theme-old-look' );
	same( 'theme: and it comes back', array( true, $before, 'The theme Old Look 1.0 is back. GuardNgin does not delete it again by itself.' ), array( $r['ok'], goes_files( 'themes' ), $r['message'] ) );

	// Undo while somebody has installed it again.
	goes_ready();
	GuardNgin_Clean::start( GOES_OFF, true );
	mkdir( WP_PLUGIN_DIR . '/old-slider' );
	file_put_contents( WP_PLUGIN_DIR . '/old-slider/new.php', 'new' );
	$r = goes_undo( GOES_OFF );
	same( 'undo: it is installed again, so nothing is overwritten', array( false, array( '/new.php' ), true ), array( $r['ok'], array_keys( goes_files( 'plugins/old-slider' ) ), goes_is( 'plugins/old-slider' )[2] ) );
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'copy: after 30 days it goes', array(), $GLOBALS['wpdb']->copies );
	goes_end();
} );

group( 'goes: PHP is killed at any place', static function () {
	$whole = static function () {
		return is_dir( WP_PLUGIN_DIR . '/old-slider' ) ? goes_files( 'plugins/old-slider' ) : array();
	};
	foreach ( array( 'proved', 'copy', 'copied', 'off', 'away', 'folder away', 'compared', 'test', 'drop', 'dropped' ) as $place ) {
		goes_ready();
		$before = $whole();
		clean_kill( $place );
		GuardNgin_Clean::start( GOES_OFF, true );
		$aside = glob( WP_CONTENT_DIR . '/guardngin/clean/old-*' );
		$job   = current( GuardNgin_Clean::jobs() );
		$safe  = $whole() === $before || $aside || ( ! empty( $job['gone'] ) && $GLOBALS['wpdb']->copies );
		goes_on();
		same( "killed: at '$place' it is there, aside or in the copy, and the next request ends it", array( true, GOES_GONE, 'done', false ), array( (bool) $safe, goes_is( 'plugins/old-slider' ), current( GuardNgin_Clean::jobs() )['state'], isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
		same( "killed: at '$place', and Undo", array( true, $before ), array( goes_undo( GOES_OFF )['ok'], $whole() ) );
	}
	foreach ( array( 'build', 'built', 'swap', 'folders swapped', 'light swapped' ) as $place ) {
		goes_ready();
		$before = $whole();
		GuardNgin_Clean::start( GOES_OFF, true );
		clean_kill( $place );
		goes_undo( GOES_OFF );
		same( "killed: Undo at '$place' comes to its end", array( $before, GOES_STAYS ), array( $whole(), goes_is( 'plugins/old-slider' ) ) );
	}
	// lane undo-end: the last moments of Undo, by a person who waits and by the timer. History must not say "deleted" with an Undo for a copy
	// that is gone, and it says "Taken back" only once.
	$fix   = GuardNgin_Clean_List::FIX . GOES_OFF;
	$told  = static function () use ( $fix ) {
		return array( ! empty( GuardNgin_Fixes::log()[0]['undone'] ), count( array_filter( GuardNgin_Events::all(), static function ( $e ) use ( $fix ) {
			return $fix === $e['id'] && 0 === strpos( $e['title'], 'Taken back' );
		} ) ) );
	};
	$press = static function ( ...$places ) use ( $fix ) {
		goes_ready();
		GuardNgin_Clean::start( GOES_OFF, true );
		goes_on();
		$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ]     = array( array( 'key' => 'u1', 'time' => time(), 'fix' => $fix, 'by' => 'automatic', 'ok' => true, 'message' => 'Deleted.', 'old' => array(), 'new' => array( 'job' => key( GuardNgin_Clean::jobs() ) ), 'undone' => 0 ) );
		foreach ( $places as $place ) {
			clean_kill( $place );
			$r = isset( $r ) ? GuardNgin_Clean::go() : GuardNgin_Fixes::undo( 'u1' );
		}
		return isset( $r ) ? $r : GuardNgin_Fixes::undo( 'u1' );
	};
	$r = $press();
	same( 'killed: no kill, so the person reads the end, and History says it once', array( true, 1, true, 1 ), array( $r['ok'], preg_match( '~ is back\.~', $r['message'] ), $told()[0], $told()[1] ) );
	foreach ( array( 'light swapped', 'undo told', 'copy gone', 'undo over' ) as $place ) {
		foreach ( array( array( $place ), array( 'swap', $place ) ) as $places ) {
			$press( ...$places );
			$mid = GuardNgin_Clean::jobs() || ! empty( GuardNgin_Fixes::log()[0]['undone'] );
			goes_on();
			same( 'killed: Undo at ' . implode( ' and then ', $places ) . ', History knows it, and once', array( true, true, 1, GOES_STAYS, array() ), array( $mid, $told()[0], $told()[1], goes_is( 'plugins/old-slider' ), GuardNgin_Clean::jobs() ) );
		}
	}
	goes_end();
} );

// lane deletions-safe: the folder is away, and the website needs it after all.
group( 'goes: the guard brings the folder back', static function () {
	$guard = WP_CONTENT_DIR . '/fatal-error-handler.php';
	$clean = WP_CONTENT_DIR . '/guardngin/clean';
	$whole = static function ( $path = 'plugins/old-slider' ) {
		return is_dir( WP_CONTENT_DIR . '/' . $path ) ? goes_files( $path ) : array();
	};
	$state = static function () use ( $guard, $clean ) {
		clearstatcache();
		return array( is_file( $guard ), is_file( "$clean/away.php" ), is_file( "$clean/home.php" ) );
	};
	$none = array( false, false, false );
	$log  = static function () {
		$all = GuardNgin_Events::all();
		return wp_json_encode( $all ? array_slice( $all, -3 ) : array() );
	};

	goes_ready();
	$seen = array();
	GuardNgin_Clean::$pause = static function ( $name ) use ( &$seen, $state ) {
		$seen[ $name ] = $state();
	};
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'guard: there before the folder moves, until the tests are over, and then nothing of it is left', array( true, array( true, true, false ), array( true, true, false ), array( true, true, false ), $none, $none, false ), array( $r['ok'], $seen['folder moved'], $seen['compared'], $seen['test'], $seen['drop'], $state(), is_dir( $clean ) ) );

	// PHP is killed, and the next request breaks: before WordPress is loaded, or later with an error that names the folder.
	$run = <<<'RUN'
define( 'ABSPATH', $argv[1] . '/' );
define( 'WP_CONTENT_DIR', $argv[2] );
function did_action( $x ) {
	return 'wp_loaded' === $x ? (int) ( 'early' !== $GLOBALS['argv'][4] ) : 1;
}
function doing_action( $x ) {
	return false;
}
class WP_Fatal_Error_Handler {
	public function handle() {
		echo 'WordPress does it';
	}
}
$handler = include $argv[3];
if ( ! is_object( $handler ) ) {
	exit( 'no guard' );
}
register_shutdown_function( array( $handler, 'handle' ) );
ob_start();
echo 'half a page';
if ( 'good' !== $argv[4] ) {
	require 'other' === $argv[4] ? '/nobody/lib.php' : $argv[2] . '/' . $argv[5] . '/inc/slide.php';
}
RUN;
	$file = sys_get_temp_dir() . '/gn-guard-' . getmypid() . '/fatal-error-handler.php';
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ) );
	file_put_contents( dirname( $file ) . '/run.php', "<?php\n" . $run );
	$ask = static function ( $how, $path = 'plugins/old-slider', $opcache = '0' ) use ( $file, $guard ) {
		file_put_contents( $file, str_replace( 'PHP_SAPI', "'fpm-fcgi'", (string) @file_get_contents( $guard ) ) );
		$say = (string) shell_exec( implode( ' ', array_map( 'escapeshellarg', array( PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', "opcache.enable=$opcache", '-d', 'opcache.restrict_api=' . ( $opcache ? '/nobody' : '' ), dirname( $file ) . '/run.php', rtrim( ABSPATH, '/' ), WP_CONTENT_DIR, $file, $how, $path ) ) ) );
		clearstatcache();
		return strpos( $say, 'Back in a minute' ) ? 'back in a minute' : $say;
	};
	$cases = array( 'plugins/old-slider' => array( GOES_OFF, array( 'folder moved', 'folder away', 'compared', 'test' ) ), 'themes/old-look' => array( 'theme-old-look', array( 'folder away' ) ) );
	foreach ( $cases as $path => list( $slug, $places ) ) {
		foreach ( $places as $place ) {
			foreach ( array( 'early', 'late' ) as $how ) {
				goes_ready();
				$before = $whole( $path );
				clean_kill( $place );
				GuardNgin_Clean::start( $slug, true );
				GuardNgin_Guard::release( 'clean' ); // PHP is gone, and with it its locks.
				same( "guard: $path, killed at '$place', $how: the website breaks once, and the folder is back with all its names", array( array(), 'back in a minute', $before, array( true, false, true ) ), array( $whole( $path ), $ask( $how, $path ), $whole( $path ), $state() ) );
				$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
				GuardNgin_Clean::$pause = null;
				goes_on();
				same( "guard: $path, killed at '$place', $how: the clean-up puts back the rest, and says so", array( $before, $none, 0, array(), false ), array( $whole( $path ), $state(), goes_is( $path )[1], GuardNgin_Clean::jobs(), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
				same( "guard: $path, killed at '$place', $how: the reason", true, false !== strpos( $log(), 'did not open as before, so everything was put back' ) );
			}
		}
	}

	// A good page, or an error that has nothing to do with it: the folder stays aside, and WordPress does what it always does.
	goes_ready();
	clean_kill( 'compared' );
	GuardNgin_Clean::start( GOES_OFF, true );
	GuardNgin_Guard::release( 'clean' );
	same( 'guard: a good page changes nothing', array( 'WordPress does it', array(), array( true, true, false ) ), array( str_replace( 'half a page', '', $ask( 'good' ) ), $whole(), $state() ) );
	same( 'guard: another error after WordPress is loaded', array( 'WordPress does it', array(), array( true, true, false ) ), array( str_replace( 'half a page', '', $ask( 'other' ) ), $whole(), $state() ) );
	GuardNgin_Window::free_guard();
	same( 'guard: the end of an update does not take it away', array( true, true, false ), $state() );
	same( 'guard: it is no unknown loader file', array( array( 'GuardNgin', true ), array( '', false ) ), array( GuardNgin_Loader::judge( 'fatal-error-handler.php', file_get_contents( $guard ) ), GuardNgin_Loader::judge( 'fatal-error-handler.php', file_get_contents( $guard ) . ' ' ) ) );
	GuardNgin_Clean::$pause = null;
	goes_on();
	same( 'guard: and it goes', array( GOES_GONE, $none ), array( goes_is( 'plugins/old-slider' ), $state() ) );

	// Nobody works on it any more, such as when GuardNgin was deleted in the middle. After a day the next request brings it back, and one later the guard goes.
	goes_ready();
	$before = $whole();
	clean_kill( 'compared' );
	GuardNgin_Clean::start( GOES_OFF, true );
	GuardNgin_Guard::release( 'clean' );
	$ago = static function ( $seconds ) use ( $clean ) {
		$text = file_get_contents( "$clean/away.php" );
		file_put_contents( "$clean/away.php", preg_replace( '~"time":\d+~', '"time":' . ( time() - $seconds ), $text ) );
	};
	$ago( GuardNgin_Guard::STALE - 60 );
	$ask( 'good' );
	same( 'guard: less than a day, and it waits', array( array(), array( true, true, false ) ), array( $whole(), $state() ) );
	$ago( GuardNgin_Guard::STALE + 60 );
	$busy = fopen( "$clean/door", 'c' );
	flock( $busy, LOCK_EX );
	$ask( 'good' );
	same( 'guard: somebody works on it, and it waits', array( array(), array( true, true, false ) ), array( $whole(), $state() ) );
	flock( $busy, LOCK_UN );
	fclose( $busy );
	$ask( 'good' );
	same( 'guard: after a day it is back', array( $before, array( true, false, true ) ), array( $whole(), $state() ) );
	same( 'guard: and the guard is not needed any more', 'no guard', $ask( 'good' ) ); // leave() deletes only the real one in wp-content, this is a copy.
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
	GuardNgin_Clean::$pause = null;
	goes_on();
	same( 'guard: GuardNgin comes back later, and says the right reason', array( $before, $none, true, false ), array( $whole(), $state(), false !== strpos( $log(), 'could not make sure that the website works without it' ), false !== strpos( $log(), 'did not open as before' ) ) );

	// PHP of the website can have the files in its memory. So a look at a page counts only after a request past the guard.
	goes_ready();
	$before = $whole();
	$fresh  = "$clean/fresh";
	$GLOBALS['past_guard'] = true; // No request comes past it.
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	for ( $i = 0; $i < 6 && GuardNgin_Clean::jobs(); $i++ ) {
		goes_on();
	}
	same( 'guard: the website never comes past it, so nobody knows, and nothing goes', array( true, $before, $none, 0 ), array( false !== strpos( $log(), 'GuardNgin could not make sure that the website works without it, so everything was put back.' ), $whole(), $state(), goes_is( 'plugins/old-slider' )[1] ) );
	goes_ready();
	clean_kill( 'compared' );
	GuardNgin_Clean::start( GOES_OFF, true );
	GuardNgin_Guard::release( 'clean' );
	$was = is_file( $fresh );
	$ask( 'good', 'plugins/old-slider', '1' );
	same( 'guard: nobody may ask PHP what it has in its memory, so some seconds have to go by', false, is_file( $fresh ) );
	$ask( 'good' );
	same( 'guard: a request to the website makes PHP forget the files', array( false, true ), array( $was, is_file( $fresh ) ) );
	unlink( $fresh );
	$dir = WP_PLUGIN_DIR . '/old-slider';
	mkdir( $dir );
	$ask( 'good' );
	same( 'guard: not while the folder is at its place, because then PHP learns it again', false, is_file( $fresh ) );
	rmdir( $dir );
	unset( $GLOBALS['past_guard'] );
	GuardNgin_Clean::$pause = null;
	goes_on();
	same( 'guard: and then it goes', array( GOES_GONE, $none, false ), array( goes_is( 'plugins/old-slider' ), $state(), is_file( $fresh ) ) );

	// A page broke between two steps, also right before the last one. Then nothing is deleted, and nobody says that it was.
	foreach ( array( 'compared', 'test' ) as $place ) {
		goes_ready();
		$before = $whole();
		clean_at( $place, static function () {
			GuardNgin_Guard::home( GuardNgin_Guard::away()['id'] );
		} );
		$r = GuardNgin_Clean::start( GOES_OFF, true );
		same( "guard: a visitor was there at '$place'", array( false, true, $before, $none, 0 ), array( $r['ok'], false !== strpos( $r['message'], 'After the clean-up a page of the website did not open as before' ), $whole(), $state(), goes_is( 'plugins/old-slider' )[1] ) );
	}
	goes_ready();
	clean_kill( 'compared' );
	GuardNgin_Clean::start( GOES_OFF, true );
	$id = GuardNgin_Guard::away()['id'];
	same( 'guard: the last step begins, so nobody brings it back any more', array( true, false, array(), $none ), array( GuardNgin_Clean_Guard::off( $id ), GuardNgin_Guard::home( $id ), $whole(), $state() ) );
	GuardNgin_Clean::$pause = null;
	goes_on();

	// Something else looks after fatal errors: then there is no way back, and nothing goes.
	goes_ready();
	file_put_contents( $guard, '<?php // Somebody else.' );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'guard: its place is taken', array( false, 'Nothing was deleted, because something else on this website looks after fatal errors already, so the way back has no place.', GOES_STAYS, '<?php // Somebody else.' ), array( $r['ok'], $r['message'], goes_is( 'plugins/old-slider' ), file_get_contents( $guard ) ) );
	unlink( $guard );

	// A wrong note moves nothing.
	goes_ready();
	clean_kill( 'compared' );
	GuardNgin_Clean::start( GOES_OFF, true );
	$good = file_get_contents( "$clean/away.php" );
	foreach ( array( 'another place' => array( '/clean\/old-', '/update\/old-' ), 'a way up' => array( '/plugins\/old-slider', '/plugins\/..\/old-slider' ), 'not ours' => array( '<?php', '<?' ) ) as $name => $x ) {
		file_put_contents( "$clean/away.php", str_replace( $x[0], $x[1], $good ) );
		same( "guard: a wrong note, $name", array( true, null ), array( $good !== file_get_contents( "$clean/away.php" ), GuardNgin_Guard::away() ) );
	}
	file_put_contents( "$clean/away.php", $good );
	GuardNgin_Clean::$pause = null;
	goes_on();
	array_map( 'unlink', glob( dirname( $file ) . '/*' ) );
	rmdir( dirname( $file ) );
	goes_end();
} );

group( 'goes: somebody does something in the same night', static function () {
	$file = 'old-slider/old-slider.php';
	$on   = static function () use ( $file ) {
		$GLOBALS['options']['active_plugins'][] = $file;
	};
	foreach ( array( 'proved', 'copied', 'off', 'away', 'test' ) as $place ) {
		goes_ready();
		$before = goes_files( 'plugins/old-slider' );
		clean_at( $place, $on );
		$r = GuardNgin_Clean::start( GOES_OFF, true );
		same( "night: switched on at '$place'. It stays, and it stays on", array( false, GOES_STAYS, $before, true ), array( $r['ok'], goes_is( 'plugins/old-slider' ), goes_files( 'plugins/old-slider' ), in_array( $file, get_option( 'active_plugins' ), true ) ) );
	}

	goes_ready();
	clean_at( 'test', static function () {
		mkdir( WP_PLUGIN_DIR . '/old-slider' );
		file_put_contents( WP_PLUGIN_DIR . '/old-slider/new.php', 'new' );
	} );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'night: installed again. The new one stays, and the old one is kept aside', array( false, array( '/new.php' ), array( true, 1, true ), true ), array( $r['ok'], array_keys( goes_files( 'plugins/old-slider' ) ), goes_is( 'plugins/old-slider' ), false !== strpos( $r['message'], 'somebody made it again meanwhile, and the one from before stays as ' ) ) );

	goes_ready();
	clean_at( 'off', static function () {
		file_put_contents( WP_PLUGIN_DIR . '/old-slider/cv.pdf', 'a person sent this' );
	} );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'night: somebody wrote a file into it after the copy', array( false, GOES_STAYS, true ), array( $r['ok'], goes_is( 'plugins/old-slider' ), is_file( WP_PLUGIN_DIR . '/old-slider/cv.pdf' ) ) );

	goes_ready();
	clean_at( 'copied', static function () {
		$GLOBALS['options']['active_plugins'][] = 'shop/shop.php';
	} );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'night: another plugin was switched on after the search, and it can use this one', array( false, GOES_STAYS, true ), array( $r['ok'], goes_is( 'plugins/old-slider' ), false !== strpos( $r['message'], 'another plugin or theme was switched on or off meanwhile' ) ) );

	// Everything is asked once more right before the first change.
	$late = array(
		'somebody clicks Keep'             => static function () {
			GuardNgin_Goes::keep( GuardNgin_Goes::FIX . GOES_OFF );
		},
		'the backup is not there any more' => static function () {
			$GLOBALS['options']['updraft_backup_history'] = array();
		},
		'nobody looks for break-ins'       => static function () {
			$GLOBALS['options']['guardngin_results']['hacked']['time'] = time() - 20 * DAY_IN_SECONDS;
		},
	);
	foreach ( $late as $what => $do ) {
		goes_ready();
		$before = goes_files( 'plugins/old-slider' );
		clean_at( 'copied', $do );
		$r = GuardNgin_Clean::start( GOES_OFF, true );
		same( "night: $what after the copy", array( false, GOES_STAYS, $before ), array( $r['ok'], goes_is( 'plugins/old-slider' ), goes_files( 'plugins/old-slider' ) ) );
	}

	foreach ( array( 'copied', 'away' ) as $place ) {
		goes_ready();
		clean_at( $place, static function () {
			$GLOBALS['options']['stylesheet'] = 'old-look';
		} );
		$r = GuardNgin_Clean::start( 'theme-old-look', true );
		same( "night: somebody switched to this theme at '$place'", array( false, GOES_STAYS ), array( $r['ok'], goes_is( 'themes/old-look' ) ) );
	}
	goes_end();
} );

group( 'goes: the website is asked before and after', static function () {
	goes_ready();
	$pages = GuardNgin_Goes_Use::pages();
	same( 'website: home has to give a good answer. The login can be at another address', array( array( 'https://www.example.com/', true ), false ), array( array( $pages[0]['url'], $pages[0]['must'] ), isset( end( $pages )['must'] ) ) );
	clean_broken();
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'website: it breaks off already before. Nothing goes, and the next night tries it again', array( false, 'night', GOES_STAYS, true ), array( $r['ok'], $r['later'], goes_is( 'plugins/old-slider' ), false !== strpos( $r['message'], 'gives no clear answer already before it' ) ) );
	$n                 = 0;
	$GLOBALS['server'] = static function () use ( &$n ) {
		return $n++ % 2 ? array( 'code' => 500, 'headers' => array(), 'body' => '' ) : array( 'code' => 200, 'headers' => array(), 'body' => '<html>Hello</html>' );
	};
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'website: it breaks off now and then. One good answer proves nothing', array( false, GOES_STAYS ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );

	goes_ready();
	$before = goes_files( 'plugins/old-slider' );
	clean_at( 'test', 'clean_broken' );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'website: it is worse after it, so everything is back at once', array( false, GOES_STAYS, $before, true ), array( $r['ok'], goes_is( 'plugins/old-slider' ), goes_files( 'plugins/old-slider' ), false !== strpos( $r['message'], 'so everything was put back' ) ) );

	// How often is it tried?
	goes_ready();
	clean_broken();
	$fix = 'clean-' . GOES_OFF;
	GuardNgin_Fixes::apply( $fix, 'automatic' );
	$off = GuardNgin_Fixes::off( $fix );
	same( 'again: noted, for the next night', array( 'failed', true, true ), array( $off['why'], $off['first'] > 0, $off['until'] > time() && $off['until'] < time() + 30 * HOUR_IN_SECONDS ) );
	$is = GuardNgin_Goes::watch();
	same( 'again: a week long, every night', array( true, true ), array( isset( $is['bad'][ GOES_OFF ] ), GuardNgin_Goes::again( GOES_OFF, false ) ) );
	$is['bad'][ GOES_OFF ] = time() - 8 * DAY_IN_SECONDS;
	update_option( GuardNgin_Goes::WATCH, $is );
	same( 'again: then not every night', false, GuardNgin_Goes::again( GOES_OFF, false ) );
	GuardNgin_Goes::again( GOES_OFF, true );
	same( 'again: when it worked, nothing of that stays', array(), GuardNgin_Goes::watch()['bad'] );
	goes_end();
} );

group( 'goes: the copy', static function () {
	$db       = goes_ready();
	$db->mute = 'REPLACE INTO `ab_guardngin_copy`';
	$r        = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'copy: the database does not take it', array( false, GOES_STAYS ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );

	// It was proven, and is damaged before the last step.
	foreach ( array( 'off', 'away' ) as $place ) {
		$db     = goes_ready();
		$before = goes_files( 'plugins/old-slider' );
		clean_at( $place, static function () {
			foreach ( $GLOBALS['wpdb']->copies as $key => $row ) {
				false === strpos( $key, '|1000000|' ) && $GLOBALS['wpdb']->copies[ $key ]['data'] = 'broken';
			}
		} );
		$r = GuardNgin_Clean::start( GOES_OFF, true );
		same( "copy: it cannot be read any more at '$place', so the plugin comes back", array( false, GOES_STAYS, $before ), array( $r['ok'], goes_is( 'plugins/old-slider' ), goes_files( 'plugins/old-slider' ) ) );
	}

	// The copy is in the database, and never as a file that could run.
	goes_ready();
	GuardNgin_Clean::start( GOES_OFF, true );
	same( 'copy: no file of it lies anywhere', array(), array_filter( array_keys( goes_files( '.' ) ), static function ( $path ) {
		return false !== strpos( $path, 'slide' );
	} ) );
	goes_end();
} );

group( 'goes: file managers', static function () {
	$file = 'wp-file-manager/file_folder_manager.php';
	$site = array(
		array( $file => 'WP File Manager' ),
		array( 'uploads/wp-file-manager-pro/fm_backup/index.html' => '', 'uploads/wp-file-manager-pro/fm_backup/backup_2026_12_01-db.sql.gz' => 'x' ),
		array( $file ),
		array( 'fm_key' => 'secret', 'wp_file_manager_settings' => array( 'x' => 1 ), 'blogname' => 'Shop' ),
		array( 'wpfm_backup' => array( array( 1, 'backup' ) ) ),
	);
	goes_site( ...$site );
	GuardNgin_Goes::look();
	goes_backup();
	same( 'manager: it does not wait for 14 days, also when it is on', '', GuardNgin_Goes::stops( 'wp-file-manager', true ) );
	$item = goes_point( 'updates-goes-wp-file-manager' );
	same( 'manager: in the first night', array( 'fix', 'clean-wp-file-manager', array( 'goes-keep-wp-file-manager' ), 'team' ), array( $item['status'], $item['fix'], $item['fixes'], $item['who'] ) );
	$has = $GLOBALS['options'][ GuardNgin_Goes::WATCH ];
	$GLOBALS['options'][ GuardNgin_Goes::KEEP ] = array( 'wp-file-manager' => time() );
	same( 'manager: not when somebody keeps it', true, false !== strpos( GuardNgin_Goes::stops( 'wp-file-manager', true ), 'to keep it' ) );
	unset( $GLOBALS['options'][ GuardNgin_Goes::KEEP ] );
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ] = $has;
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'manager: not without a backup', true, false !== strpos( GuardNgin_Goes::stops( 'wp-file-manager', true ), 'no complete backup' ) );
	goes_backup();

	include WP_PLUGIN_DIR . '/' . $file;
	$GLOBALS['wpdb']->pages = array( array( 'id' => 12, 'type' => 'page', 'name' => 'Files', 'text' => '[wp_file_manager]' ) );
	$r                      = GuardNgin_Clean::start( 'wp-file-manager', true );
	same( 'manager: a page of the website is made of it, so a person decides', array( false, true, GOES_STAYS ), array( $r['ok'], false !== strpos( $r['message'], 'the page "Files" (its short code or block)' ), goes_is( 'plugins/wp-file-manager' ) ) );
	$GLOBALS['wpdb']->pages = array();
	$r                      = GuardNgin_Clean::start( 'wp-file-manager', true );
	goes_on();
	$left = static function () use ( $file ) {
		return array( goes_is( 'plugins/wp-file-manager' )[0], is_dir( WP_CONTENT_DIR . '/uploads/wp-file-manager-pro' ), isset( $GLOBALS['wpdb']->tables['ab_wpfm_backup'] ), isset( $GLOBALS['options']['fm_key'] ), in_array( $file, get_option( 'active_plugins' ), true ), $GLOBALS['options']['blogname'] );
	};
	same( 'manager: everything of it is gone, and nothing else', array( true, array( false, false, false, false, false, 'Shop' ) ), array( $r['ok'], $left() ) );
	$r = goes_undo( 'wp-file-manager' );
	same( 'manager: Undo brings all of it back', array( true, array( true, true, true, true, true, 'Shop' ), array( array( '1', 'backup' ) ) ), array( $r['ok'], $left(), $GLOBALS['wpdb']->rows['ab_wpfm_backup'] ) );

	// Files of people are never touched.
	$bit = 'file-manager/file-manager.php';
	goes_site( array( $bit => 'Bit File Manager' ), array( 'uploads/file-manager/holiday.jpg' => 'a person put this here' ), array(), array( 'bitapps_fm_version' => '7' ) );
	GuardNgin_Goes::look();
	goes_backup();
	$r = GuardNgin_Clean::start( 'bit-file-manager', true );
	same( 'manager: a folder with files of people stays, and it is named', array( true, false, true, true ), array( $r['ok'], is_dir( WP_PLUGIN_DIR . '/file-manager' ), is_file( WP_CONTENT_DIR . '/uploads/file-manager/holiday.jpg' ), false !== strpos( $r['message'], 'Not touched: folder wp-content/uploads/file-manager (files of people can be in it)' ) ) );
	$names = array();
	foreach ( GuardNgin_Clean_List::all() as $slug => $p ) {
		foreach ( isset( $p['dirs'] ) && 'redirection' !== $slug ? $p['dirs'] : array() as $dir ) {
			$names[] = $dir;
		}
		foreach ( isset( $p['private'] ) ? $p['private'] : array() as $path ) {
			foreach ( array_keys( $p['folders'] ?? array() ) as $folder ) {
				0 === strpos( $path . '/', $folder . '/' ) && $names[] = "$slug deletes $path";
			}
		}
	}
	$safe = array_merge( array_map( 'dirname', array_column( GuardNgin_Security_Swap::PLUGINS, 'file' ) ) ); // lane security-switch: see test-security-swap.php.
	same( 'security: the folders are the ones that GuardNgin changes', array(), array_merge( array_diff( $safe, $names ), array_diff( $safe, GuardNgin_Goes::SECURITY ) ) );
	same( 'manager: only these folders, each one by its whole name', array( 'resmushit-image-optimizer', 'wp-schema-pro' /* lane resmush */, 'wp-file-manager', 'wp-file-manager-pro', 'file-manager-advanced', 'file-manager-advanced-shortcode', 'file-manager', 'filester', 'fileorganizer', 'fileorganizer-pro' ), array_values( array_diff( $names, $safe, array_map( 'dirname', GuardNgin_Cache_Only::PLUGINS ) /* lane cache-only: see test-cache-only.php */ ) ) );
	goes_end();
} );

group( 'goes: the old plugin Redirection', static function () {
	$file  = GuardNgin_Redirect_Move::PLUGIN;
	$ready = static function ( $days, $looks = 15 ) use ( $file ) {
		$rows = array( 'redirection_items' => array( array( 1, '/old/' ), array( 2, '/older/' ) ), 'redirection_groups' => array( array( 1, 'Redirections' ) ), 'redirection_logs' => array( array( 1, '203.0.113.9 /old/' ) ), 'redirection_404' => array( array( 1, '203.0.113.9 /x/' ) ) );
		goes_site( array( $file => 'Redirection' ), array(), array(), array( 'redirection_options' => array( 'flag_query' => 'pass' ), GuardNgin_Redirect_Move::STATE => array( 'phase' => 'done', 'time' => time() - (int) ( $days * DAY_IN_SECONDS ), 'sum' => 'x', 'all' => 2, 'proved' => time() ) ), $rows );
		goes_days( $looks );
	};
	$ready( 15, 1 );
	same( 'redirection: its time begins when GuardNgin took its list over', array( 'redirection', true ), array( GuardNgin_Goes::unit( 'redirection' )['what'], GuardNgin_Goes::watch()['units']['redirection']['since'] < time() - 14 * DAY_IN_SECONDS ) );
	goes_backup();
	same( 'redirection: a day after that', '', GuardNgin_Goes::stops( 'redirection', true ) );
	$ready( 0.01, 0 );
	goes_backup();
	GuardNgin_Goes::look();
	same( 'redirection: on the same day, when its addresses are tested', array( '', '' ), array( GuardNgin_Goes::stops( 'redirection', true ), GuardNgin_Goes::stops( 'redirection', false ) ) );
	$item = goes_point( 'updates-goes-redirection' );
	same( 'redirection: and the timer does it', array( 'fix', 'clean-redirection', 'The old plugin Redirection goes now: its redirects are in GuardNgin' ), array( $item['status'], $item['fix'], $item['title'] ) );
	GuardNgin_Runner::$timed = false;
	GuardNgin_Runner::$asked = true;
	$GLOBALS['cron']         = array( GuardNgin_Schedule::HOOK => time() + 9 * HOUR_IN_SECONDS );
	$item                    = goes_point( 'updates-goes-redirection' );
	GuardNgin_Goes::after_check();
	same( 'redirection: a person checks, and it goes right after that', array( 'Redirection is switched off and goes in the next minutes', 'The old plugin Redirection goes in the next minutes', true ), array( $item['title'], GuardNgin_Words::look( 'updates-goes-redirection', $item['title'] )['text'], $GLOBALS['cron'][ GuardNgin_Schedule::HOOK ] <= time() + MINUTE_IN_SECONDS ) );
	GuardNgin_Runner::$asked = false;
	GuardNgin_Runner::$timed = true;
	$kept = $GLOBALS['options']['guardngin_results'];
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	$item = goes_point( 'updates-goes-redirection' );
	same( 'redirection: an open sign of a break-in holds it back, so no day is said, and why', array( 'ok', 'Redirection is switched off, and it stays for now', '', true ), array( $item['status'], $item['title'], $item['fix'], false !== strpos( $item['detail'], 'The plugin waits: There is an open sign of a break-in' ) ) );
	same( 'redirection: and its button would do nothing', false, GuardNgin_Clean::start( 'redirection', false )['ok'] );
	$GLOBALS['options']['guardngin_results'] = $kept;
	$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ]['proved'] = 0;
	$no = 'Nothing was deleted, because GuardNgin still tests its addresses.';
	same( 'redirection: not before they are tested, also not with the button', array( $no, $no ), array( GuardNgin_Goes::stops( 'redirection', true ), GuardNgin_Goes::stops( 'redirection', false ) ) );
	$item = goes_point( 'updates-goes-redirection' );
	same( 'redirection: meanwhile the point is green and has no button', array( 'ok', '', 'Redirection is switched off and goes by itself' ), array( $item['status'], $item['fix'], $item['title'] ) );
	// join 1517
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	$item = goes_point( 'updates-goes-redirection' );
	same( 'redirection: and with an open sign of a break-in it does not say that it goes by itself', array( 'ok', 'Redirection is switched off, and it stays for now', array(), true ), array( $item['status'], $item['title'], isset( $item['fixes'] ) ? $item['fixes'] : array(), false !== strpos( $item['detail'], 'The plugin waits: There is an open sign of a break-in' ) ) );
	$GLOBALS['options']['guardngin_results'] = $kept;
	$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ]['why'] = '/old/ answers 404 and not 301 to /new/';
	$item = goes_point( 'updates-goes-redirection' );
	same( 'redirection: the test found something, and the point has the address', array( 'ask', 'It stays, because /old/ answers 404 and not 301 to /new/. GuardNgin asks again in a week, or when somebody changes one of these redirects.' ), array( $item['status'], $item['detail'] ) );
	$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ]['phase'] = 'undone';
	same( 'redirection: GuardNgin does not have its list, so it is a plugin like the others', array( null, 'off' ), array( GuardNgin_Goes::unit( 'redirection' ), GuardNgin_Goes::unit( 'plugin-redirection' )['what'] ) );

	// Somebody switched it on and off again after the change.
	$ready( 15, 0 );
	delete_option( GuardNgin_Goes::WATCH );
	GuardNgin_Events::add( 'plugin', 'watch-plugin-on', 'info', 'A plugin was switched on', array( 'plugin' => $file ) );
	GuardNgin_Goes::look();
	same( 'redirection: somebody used it again after the change, so the days begin again', true, GuardNgin_Goes::watch()['units']['redirection']['since'] > time() - 5 );
	$GLOBALS['options']['active_plugins'][] = $file;
	same( 'redirection: it is on', null, GuardNgin_Goes::unit( 'redirection' ) );

	foreach ( array( 'updraftplus' => true, 'seo-by-rank-math' => true, 'my-list' => false ) as $name => $goes ) {
		$ready( 15 );
		is_dir( WP_PLUGIN_DIR . "/$name" ) || mkdir( WP_PLUGIN_DIR . "/$name", 0755, true );
		file_put_contents( WP_PLUGIN_DIR . "/$name/part.php", "<?php \$skip = array( 'slim_stats', 'redirection_logs' );" );
		goes_backup();
		$r = GuardNgin_Clean::start( 'redirection', true );
		goes_on();
		$say = wp_json_encode( array( $r, GuardNgin_Clean::jobs() ) );
		same( "redirection: the plugin $name names one of its tables", array( $goes, ! $goes ), array( ! is_dir( WP_PLUGIN_DIR . '/redirection' ), false !== strpos( $say, "still in use: the plugin $name" ) ) );
		unlink( WP_PLUGIN_DIR . "/$name/part.php" );
		2 === count( scandir( WP_PLUGIN_DIR . "/$name" ) ) && rmdir( WP_PLUGIN_DIR . "/$name" );
	}

	// The addresses are asked too, before and after.
	$moved  = (object) array( 'id' => 1, 'old' => '/old/', 'new' => '/new/', 'kind' => 'one', 'code' => 301, 'query' => 'any', 'ref' => 1 );
	$server = static function ( $good ) {
		return static function ( $url ) use ( $good ) {
			$sent = false !== strpos( $url, '/always/' ) || ( false !== strpos( $url, '/old/' ) && $good() );
			return $sent ? array( 'code' => 301, 'headers' => array( 'location' => 'https://www.example.com/new/', 'x-redirect-by' => 'GuardNgin' ), 'body' => '' ) : array( 'code' => false !== strpos( $url, '/old/' ) ? 404 : 200, 'headers' => array(), 'body' => '<html>Hello</html>' );
		};
	};
	$ready( 15 );
	goes_backup();
	$GLOBALS['wpdb']->moves = array( $moved );
	$GLOBALS['server']      = $server( static function () {
		return false;
	} );
	$r                      = GuardNgin_Clean::start( 'redirection', true );
	same( 'redirection: an address does not get there, so it stays', array( false, 'Nothing was deleted, because /old/ answers 404 and not 301 to /new/.', GOES_STAYS ), array( $r['ok'], $r['message'], goes_is( 'plugins/redirection' ) ) );
	// Each address is asked in a step of its own, so the last one counts as much as the first one.
	$GLOBALS['wpdb']->moves = array( (object) ( array( 'id' => 2, 'old' => '/always/' ) + (array) $moved ), (object) ( array( 'id' => 3, 'old' => '/always/too/' ) + (array) $moved ), $moved );
	same( 'redirection: and all of them are asked again', 'GuardNgin still tests its addresses', GuardNgin_Redirect_Move::stays() );
	$tested = static function () {
		$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ]['proved'] = time();
	};
	$tested();
	$r                      = GuardNgin_Clean::start( 'redirection', true );
	same( 'redirection: also when only the last address does not get there', array( false, 'Nothing was deleted, because /old/ answers 404 and not 301 to /new/.', GOES_STAYS ), array( $r['ok'], $r['message'], goes_is( 'plugins/redirection' ) ) );
	$GLOBALS['server'] = $server( static function () {
		return goes_is( 'plugins/redirection' )[0];
	} );
	$tested();
	$r                 = GuardNgin_Clean::start( 'redirection', true );
	same( 'redirection: an address does not get there any more after it, so everything is back', array( false, 'After the clean-up /old/ answers 404 and not 301 to /new/, so everything was put back.', GOES_STAYS, array( array( 1, '/old/' ), array( 2, '/older/' ) ) ), array( $r['ok'], $r['message'], goes_is( 'plugins/redirection' ), $GLOBALS['wpdb']->rows['ab_redirection_items'] ) );

	$ready( 15 );
	goes_backup();
	$GLOBALS['wpdb']->moves = array( $moved );
	$GLOBALS['server']      = $server( static function () {
		return true;
	} );
	$r                      = GuardNgin_Clean::start( 'redirection', true );
	$left                   = static function () {
		$db = $GLOBALS['wpdb'];
		return array( goes_is( 'plugins/redirection' )[0], isset( $db->tables['ab_redirection_items'] ) ? $db->rows['ab_redirection_items'] : null, isset( $db->tables['ab_redirection_logs'] ) ? $db->rows['ab_redirection_logs'] : null, isset( $GLOBALS['options']['redirection_options'] ) );
	};
	same( 'redirection: plugin, list and settings are gone', array( true, array( false, null, null, false ) ), array( $r['ok'], $left() ) );
	same( 'redirection: History has the day of the change', 1, preg_match( '~^The old plugin Redirection 1\.2 is deleted\. With it went: 4 tables and 1 setting\. All 2 redirects are in GuardNgin since \d+ \w+ \d{4}\. Its lists of visits are not in the copy\.~', $r['message'] ) );
	$all = '';
	foreach ( $GLOBALS['wpdb']->copies as $row ) {
		$all .= (string) @gzuncompress( $row['data'] );
	}
	same( 'redirection: its list is in the copy, and no visitor', array( true, false ), array( false !== strpos( $all, '/older/' ), strpos( $all, '203.0.113.9' ) ) );
	$r = goes_undo( 'redirection' );
	same( 'redirection: Undo brings its list back, and its lists of visits are empty', array( true, array( true, array( array( '1', '/old/' ), array( '2', '/older/' ) ), array(), true ) ), array( $r['ok'], $left() ) );
	goes_end();
} );

group( 'goes: a new website, and the first look for a break-in comes after the plugins', static function () {
	$R   = 'GuardNgin_Runner';
	$new = static function ( $round = array() ) use ( $R ) {
		goes_site();
		goes_days( 15 );
		goes_backup();
		$safe = $GLOBALS['options'][ $R::RESULTS ];
		unset( $GLOBALS['options'][ $R::RESULTS ]['security'], $GLOBALS['options'][ $R::RESULTS ]['hacked'], $GLOBALS['options'][ $R::RESULTS ]['files'] );
		$R::$timed = true;
		$items     = GuardNgin_Goes::items();
		$waits     = GuardNgin_Goes::waited();
		$GLOBALS['options'][ $R::RESULTS ]            = $safe;
		$GLOBALS['options'][ $R::RESULTS ]['updates'] = array( 'time' => time(), 'items' => $items );
		update_option( $R::ROUND, $round + array( 'started' => time(), 'kind' => 'daily', 'used' => 0, 'todo' => array(), 'stage' => 'check', 'again' => array(), 'left' => array() ) );
		return array( array_column( $items, 'status', 'id' ), $waits );
	};
	list( $is, $waits ) = $new();
	same( 'same round: nothing goes before that look', array( false, false ), array( in_array( 'fix', $is, true ), $waits ) );
	same( 'same round: now it is known, so look once more', true, GuardNgin_Goes::waited() );
	// The whole round, as the timer does it.
	$all = static function () use ( $R ) {
		if ( ! is_file( ABSPATH . 'wp-admin/includes/update.php' ) ) {
			is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0755, true );
			file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
		}
		for ( $n = 0; $n < 40 && ! $R::work(); $n++ ) {
			goes_on();
		}
		return array( is_dir( WP_PLUGIN_DIR . '/old-slider' ), get_option( $R::ROUND ) );
	};
	same( 'same round: it goes in this round, and the round ends', array( false, false ), $all() );
	$new( array( 'goes' => 1 ) );
	same( 'same round: looked at once more only once', array( true, false ), $all() );
	delete_option( $R::ROUND );
	goes_end();
} );

/**
 * A whole night as the timer does it: look, do the first fix, look again, until nothing is left to do.
 *
 * @param string $kill PHP is killed here, once in each clean-up.
 * @return string[] Folders of plugins and themes that went.
 */
function goes_night( $kill = '' ) {
	$all = static function () {
		return array_map( 'basename', array_merge( glob( WP_PLUGIN_DIR . '/*' ), glob( WP_CONTENT_DIR . '/themes/*' ) ) );
	};
	$was = $all();
	if ( ! is_file( ABSPATH . 'wp-admin/includes/update.php' ) ) {
		is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0755, true );
		file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	}
	for ( $n = 0; $n < 40; $n++ ) {
		$GLOBALS['options']['guardngin_results']['updates'] = array( 'time' => time(), 'items' => GuardNgin_Goes::items() );
		$kill && clean_kill( $kill );
		$r = GuardNgin_Fixes::next();
		goes_on();
		foreach ( array_keys( $GLOBALS['plugins'] ) as $file ) {
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				unset( $GLOBALS['plugins'][ $file ] );
			}
		}
		if ( null === $r ) {
			break;
		}
	}
	return array_values( array_diff( $was, $all() ) );
}

group( 'goes: all of them in one night', static function () {
	$many   = array();
	$themes = array();
	foreach ( range( 1, 14 ) as $n ) {
		$many[ "old-$n/old-$n.php" ] = "Old $n";
	}
	foreach ( range( 1, 7 ) as $n ) {
		$themes[ "themes/old-look-$n/style.css" ]  = "/*\nTheme Name: Old Look $n\n*/";
		$themes[ "themes/old-look-$n/index.php" ] = '<?php';
	}
	$site = static function () use ( $many, $themes ) {
		goes_site( $many, $themes );
		foreach ( range( 1, 7 ) as $n ) {
			$GLOBALS['themes'][ "old-look-$n" ] = new Goes_Theme( "old-look-$n", "Old Look $n" );
		}
		goes_days();
		goes_backup();
		$GLOBALS['hooks'] = array();
	};
	// A day later: what was tried is not of this night any more.
	$later = static function () {
		$log = GuardNgin_Fixes::log();
		update_option( GuardNgin_Runner::HISTORY, array( array( 'time' => time(), 'kind' => 'daily', 'log' => $log ? end( $log )['key'] : '', 'problems' => array() ) ) );
		if ( ! empty( $GLOBALS['options'][ GuardNgin_Goes::WATCH ]['halt'] ) ) {
			$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['halt']['time'] -= DAY_IN_SECONDS;
		}
		foreach ( isset( $GLOBALS['options'][ GuardNgin_Fixes::OFF ] ) ? $GLOBALS['options'][ GuardNgin_Fixes::OFF ] : array() as $id => $off ) {
			$GLOBALS['options'][ GuardNgin_Fixes::OFF ][ $id ]['until'] -= DAY_IN_SECONDS;
			$GLOBALS['options'][ GuardNgin_Fixes::OFF ][ $id ]['time']  -= DAY_IN_SECONDS;
		}
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array_map( static function ( $l ) {
			return array( 'time' => $l['time'] - DAY_IN_SECONDS ) + $l;
		}, $GLOBALS['options'][ GuardNgin_Fixes::LOG ] );
	};
	foreach ( array( '', 'copied', 'folder moved', 'drop' ) as $kill ) {
		$say = '' === $kill ? '' : ", and PHP is killed at '$kill' in each of them";
		$site();
		$asked = 0;
		add_action( GuardNgin_Backup_New::CALL, static function () use ( &$asked ) {
			++$asked;
		} );
		$has = count( get_option( 'updraft_backup_history' ) );
		$n   = array( count( goes_night( $kill ) ), count( goes_night( $kill ) ) );
		same( "night: 15 plugins and 8 themes$say", array( 23, 0 ), $n );
		same( "night: and no new backup in between$say", array( 0, false, $has, array() ), array( $asked, isset( $GLOBALS['options'][ GuardNgin_Backup_New::STATE ] ), count( get_option( 'updraft_backup_history' ) ), preg_grep( '~backup$~', array_keys( goes_points() ) ) ) );
		same( "night: each one has its copy and its line$say", array( 23, 23 ), array( count( GuardNgin_Clean::jobs() ), count( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
			return $l['ok'] && 0 === strpos( $l['fix'], 'clean-' );
		} ) ) ) );
	}

	// Without one of them a page does not open.
	$server = $GLOBALS['server'];
	$needs  = static function ( $folders ) use ( $server ) {
		$GLOBALS['server'] = static function ( ...$with ) use ( $server, $folders ) {
			clearstatcache();
			foreach ( $folders as $folder ) {
				if ( ! is_dir( WP_PLUGIN_DIR . '/' . $folder ) ) {
					return array( 'code' => 404, 'headers' => array(), 'body' => '' );
				}
			}
			return $server( ...$with );
		};
	};
	$site();
	goes_backup( true );
	$needs( array( 'old-12' ) );
	$went = goes_night();
	$rest = 23 - count( $went );
	$halt = 'GuardNgin put Old 12 back: without it a page was not as before. The others go in the next night';
	same( 'halt: it is back, and the others wait', array( true, true, $halt ), array( is_dir( WP_PLUGIN_DIR . '/old-12' ), $rest > 1, GuardNgin_Goes::halt() ) );
	same( 'halt: what was put back is newer than the backup, and no other one is made for that in this night', array( array(), true ), array( preg_grep( '~backup$~', array_keys( goes_points() ) ), '' !== GuardNgin_Goes::backup( array( WP_PLUGIN_DIR . '/old-12' ) ) ) );
	same( 'halt: also when they are asked for once more in this night', array(), goes_night() );
	$i = goes_point( 'updates-goes-themes' );
	same( 'halt: the point says it', array( 'Themes that nobody uses, and that GuardNgin deletes in the next night: 8', true ), array( $i['title'], false !== strpos( $i['detail'], " It waits, because $halt." ) ) );
	same( 'halt: whoever asks for it by itself', array( false, GuardNgin_Goes::NO . $halt . '.' ), array_slice( array_values( GuardNgin_Clean::start( 'theme-old-look-1', true ) ), 0, 2 ) );
	$never = null;
	same( 'halt: a command asks first, and --yes is like the click', array( 'It does not go by itself yet: ' . $halt . '.', false ), array( GuardNgin_Goes::asks( 'theme-old-look-1', $never ), $never ) ); // join 1517
	same( 'halt: a click of a person is not stopped', array( true, false ), array( GuardNgin_Clean::start( 'theme-old-look-1', false )['ok'], is_dir( WP_CONTENT_DIR . '/themes/old-look-1' ) ) );
	$later();
	same( 'halt: the next night all the others go, and this one comes last', array( $rest - 2, true ), array( count( goes_night() ), is_dir( WP_PLUGIN_DIR . '/old-12' ) ) );
	$GLOBALS['server'] = $server;
	$later();
	same( 'halt: then it needs a new backup', true, isset( goes_points()['updates-goes-backup'] ) );
	goes_backup( true );
	same( 'halt: the page is all right without it now, so it goes', array( array( 'old-12' ), array(), '' ), array( goes_night(), GuardNgin_Goes::watch()['halt'], GuardNgin_Goes::halt() ) );

	// The points are made once, at the begin of a round, and say that each one goes now. They say at once what came of it.
	$site();
	goes_backup( true );
	$needs( array( 'old-12' ) );
	$GLOBALS['options']['guardngin_results']['updates'] = array( 'time' => time(), 'items' => GuardNgin_Goes::items() );
	for ( $n = 0; $n < 40 && null !== GuardNgin_Fixes::next(); $n++ ) {
		goes_on();
		foreach ( array_keys( $GLOBALS['plugins'] ) as $file ) {
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				unset( $GLOBALS['plugins'][ $file ] ); // WordPress reads the folder again.
			}
		}
	}
	$is = array();
	foreach ( GuardNgin_Runner::results()['updates']['items'] as $i ) {
		$is[ $i['id'] ] = array( $i['status'], $i['title'], $i['detail'] );
	}
	$say = static function ( $slug, $why = '' ) use ( $is ) {
		$i = isset( $is[ "updates-goes-$slug" ] ) ? $is[ "updates-goes-$slug" ] : array( '', '', '' );
		return array( $i[0], $i[1], '' === $why || false !== strpos( $i[2], $why ) ? true : $i[2] );
	};
	same( 'halt: the point of the one that was put back says so', array( 'info', 'Old 12 is still on this website', true ), $say( 'plugin-old-12', 'without it a page was not as before' ) );
	same( 'halt: the point of one that waits too', array( 'info', 'Old Look 3 is still on this website', true ), $say( 'theme-old-look-3', $halt ) );
	same( 'halt: one that went is gone', array( 'ok', 'Old 1 is not on this website any more', true ), $say( 'plugin-old-1' ) );
	same( 'halt: and the point about all of a kind is there without a new check', array( 'ask', 'Themes that nobody uses, and that GuardNgin deletes in the next night: 8', true ), $say( 'themes', $halt ) );
	$GLOBALS['server'] = $server;

	// Two of them.
	$site();
	$needs( array( 'old-12', 'old-3' ) );
	$n = array();
	for ( $night = 1; $night <= 4; $night++ ) {
		goes_night();
		$n[] = count( glob( WP_PLUGIN_DIR . '/old-*' ) ) + count( glob( WP_CONTENT_DIR . '/themes/old-*' ) );
		$later();
	}
	same( 'halt: two that stay do not keep the others for more than two nights', array( 2, 2 ), array( $n[2], $n[3] ) );
	$GLOBALS['server'] = $server;

	// Killed right after it was put back: the word stays.
	$site();
	$needs( array( 'old-12' ) );
	goes_night( 'light back' );
	same( 'halt: PHP is killed while it is put back', array( true, $halt ), array( is_dir( WP_PLUGIN_DIR . '/old-12' ), GuardNgin_Goes::halt() ) );
	$GLOBALS['server'] = $server;

	// One that waits in the row behind it.
	$site();
	GuardNgin_Goes::halted( 'plugin-old-12' );
	$unit = GuardNgin_Goes::unit( 'plugin-old-1' );
	same( 'halt: also one that waited in the row', GuardNgin_Goes::NO . $halt . '.', GuardNgin_Goes::stops( 'plugin-old-1', true, array( 'whole' => $unit ) ) );
	same( 'halt: and nothing is wrong with that one', array( true, array() ), array( GuardNgin_Goes::again( 'plugin-old-1', false ), GuardNgin_Goes::watch()['bad'] ) );
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['halt']['time'] = time() + WEEK_IN_SECONDS;
	same( 'halt: a clock that was wrong', '', GuardNgin_Goes::halt() );

	$site();
	$GLOBALS['wpdb']->mute = "'" . GuardNgin_Clean::JOBS . "'";
	$is                    = array( GuardNgin_Clean::sure(), GuardNgin_Goes::stops( 'plugin-old-1', true ), isset( goes_points( null, true )['updates-goes-plugin-old-1'] ) );
	$GLOBALS['wpdb']->mute = '';
	same( 'night: the database does not say what went already, so nothing goes', array( null, GuardNgin_Goes::NO . 'the database did not say what went already.', false ), $is );
	same( 'night: and with an answer it goes', true, isset( goes_points( null, true )['updates-goes-plugin-old-1'] ) );
	goes_end();
} );

group( 'goes: the buttons that keep something', static function () {
	goes_site();
	GuardNgin_Goes::look();
	same( 'keep: one plugin, so one button, with its name', array( array( GuardNgin_Goes::FIX . GOES_OFF ), 'Keep Old Slider' ), array( goes_point( 'updates-goes-plugins' )['fixes'], GuardNgin_Fixes::all()[ GuardNgin_Goes::FIX . GOES_OFF ]['title'] ) );
	goes_site( array( 'old-2/old-2.php' => 'Old 2' ) );
	GuardNgin_Goes::look();
	same( 'keep: two of them, so one button for all, and one for each', array( GuardNgin_Goes::FIX . 'plugins', GuardNgin_Goes::FIX . 'plugin-old-2', GuardNgin_Goes::FIX . GOES_OFF ), goes_point( 'updates-goes-plugins' )['fixes'] );
	goes_end();
} );

group( 'goes: what a page shows is said from the first day on', static function () {
	$file = 'wp-sitemap-page/wp-sitemap-page.php';
	$db   = goes_site( array( $file => 'WP Sitemap Page' ), array(), array( $file ) );
	GuardNgin_Goes::look();
	same( 'page: nobody uses it, so it is announced', true, isset( goes_points()['updates-goes-unneeded'] ) );
	$db->page = 'All pages';
	same( 'page: a page shows it, so nobody says that it goes', false, isset( goes_points()['updates-goes-unneeded'] ) );
	same( 'page: and the reason has the name of the page', 'the page "All pages" has more on it than the list of all pages', GuardNgin_Goes::plan()['plugin-wp-sitemap-page']['stays'] );
	// lane sitemap-page
	$is = goes_point( 'updates-goes-plugin-wp-sitemap-page' );
	same( 'page: GuardNgin asks the client, and only offers to keep it', array( 'ask', 'client', array( GuardNgin_Goes::FIX . 'plugin-wp-sitemap-page' ), '' ), array( $is['status'], $is['who'], $is['fixes'], (string) $is['fix'] ) );
	same( 'page: and it says what to do', array( true, true ), array( false !== strpos( $is['detail'], 'the page "All pages" has more on it' ), false !== strpos( $is['detail'], 'Take [wp_sitemap_page] out of the page' ) ) );
	$r = GuardNgin_Clean::start( 'plugin-wp-sitemap-page', false );
	same( 'page: a click does not delete it either', array( false, true ), array( $r['ok'], is_dir( WP_PLUGIN_DIR . '/wp-sitemap-page' ) ) );
	goes_end();
} );

group( 'goes: the backup must open', static function () {
	$last = static function () {
		return WP_CONTENT_DIR . '/updraft/backup_2026-12-31-0300_Site_0123456789ab-';
	};
	$put  = static function ( $part, $text ) use ( $last ) {
		goes_ready();
		$h = $GLOBALS['options']['updraft_backup_history'];
		$t = key( $h );
		$f = $last() . $part . ( 'db' === $part ? '.gz' : '.zip' );
		if ( null === $text ) {
			unlink( $f );
		} else {
			file_put_contents( $f, $text );
			$h[ $t ][ $part . '-size' ] = strlen( $text );
		}
		$GLOBALS['options']['updraft_backup_history'] = $h;
		clearstatcache();
		return GuardNgin_Goes::stops( GOES_OFF, true );
	};
	$has  = static function ( $words, $say ) {
		return false !== strpos( $say, $words );
	};
	$zip  = goes_file( false );
	$db   = goes_file( true );
	$text = gzdecode( $db );
	same( 'opens: a good one', '', $put( 'plugins', $zip ) );
	foreach ( array( 'rubbish' => 'XXXX', 'cut off' => substr( $zip, 0, -30 ), 'only its start' => substr( $zip, 0, 20 ) ) as $name => $is ) {
		foreach ( array( 'plugins', 'themes' ) as $part ) {
			same( "opens: $part, $name", true, $has( "its file of the $part is no zip file", $put( $part, $is ) ) );
		}
	}
	same( 'opens: a zip with nothing in it', true, $has( 'its file of the plugins is', $put( 'plugins', "PK\x05\x06" . str_repeat( "\0", 18 ) ) ) );
	same( 'opens: the database is not packed', true, $has( 'its file of the database is no packed file', $put( 'db', $text ) ) );
	same( 'opens: the database was cut off', true, $has( 'does not have its last line', $put( 'db', substr( gzencode( str_repeat( "# WordPress\nINSERT INTO `ab_posts` VALUES (1);\n", 3000 ) . $text ), 0, 200 ) ) ) );
	same( 'opens: the disk was full, so the last line is missing', true, $has( 'does not have its last line', $put( 'db', gzencode( substr( $text, 0, 60 ) ) ) ) );
	same( 'opens: something else in the place of the database', true, $has( 'does not begin like one', $put( 'db', gzencode( '<html>Not found</html>' ) ) ) );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'opens: and nothing goes', array( false, GOES_STAYS ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );
	same( 'opens: GuardNgin asks for a new one', true, isset( goes_points()['updates-goes-backup'] ) );
	$log  = isset( $GLOBALS['options'][ GuardNgin_Fixes::LOG ] ) ? $GLOBALS['options'][ GuardNgin_Fixes::LOG ] : array();
	$made = static function ( $days, $ok = true ) use ( $log ) {
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array_merge( $log, array( array( 'fix' => 'backup-new', 'time' => time() - $days * DAY_IN_SECONDS, 'ok' => $ok, 'message' => '', 'old' => array(), 'new' => array(), 'undone' => 0, 'by' => '' ) ) );
		$i = array( 'id' => 'x', 'status' => 'ask', 'detail' => 'Why.' );
		$i = GuardNgin_Goes_Backup::rest( array( 'status' => 'fix', 'fix' => 'backup-new' ) + $i, $i );
		return array( $i['status'], isset( $i['fix'] ) ? $i['fix'] : '', false !== strpos( $i['detail'], 'It waits for the next one of UpdraftPlus' ) );
	};
	same( 'again: none that can be used is there any more, so it does not wait', array( 'fix', 'backup-new', false ), $made( 3 ) );
	goes_backup();
	same( 'again: one that it asked for 3 days ago was good, so no other one now', array( 'info', '', true ), $made( 3 ) );
	same( 'again: nor after 14 days, because the one of every two weeks comes first', array( 'info', '', true ), $made( 14 ) );
	same( 'again: after 15 days', array( 'fix', 'backup-new', false ), $made( 15 ) );
	same( 'again: one that came to nothing does not count here', array( 'fix', 'backup-new', false ), $made( 3, false ) );
	same( 'again: what is no start stays as it is', 'ask', GuardNgin_Goes_Backup::rest( array( 'status' => 'ask', 'detail' => '' ), array() )['status'] );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = $log;

	// The newest one is damaged, and the one of the day before is good.
	$put( 'plugins', 'XXXX' );
	$h    = $GLOBALS['options']['updraft_backup_history'];
	$good = current( $h );
	foreach ( array( 'db', 'plugins', 'themes', 'uploads', 'others' ) as $part ) {
		$name                   = 'backup_2026-12-30-0300_Site_ba9876543210-' . $part . ( 'db' === $part ? '.gz' : '.zip' );
		$good[ $part ]          = 'db' === $part ? $name : array( $name );
		$good[ "$part-size" ]   = strlen( 'db' === $part ? $db : $zip );
		file_put_contents( WP_CONTENT_DIR . '/updraft/' . $name, 'db' === $part ? $db : $zip );
	}
	$GLOBALS['options']['updraft_backup_history'] = $h + array( time() - 2 => $good );
	same( 'opens: then the one before it counts', '', GuardNgin_Goes::stops( GOES_OFF, true ) );

	// In another storage.
	$far = static function ( $note, $ends = true ) use ( $last ) {
		goes_ready();
		$t = key( $GLOBALS['options']['updraft_backup_history'] );
		$GLOBALS['options']['updraft_backup_history'][ $t ]['service'] = array( 'googledrive' );
		array_map( 'unlink', glob( $last() . '*' ) );
		clearstatcache();
		$GLOBALS['options']['updraft_last_backup'] = $note ? $note + array( 'backup_time' => $t, 'success' => 1 ) : false;
		$GLOBALS['cron']                           = $ends ? array() : array( time() + 300 => array( 'updraft_backup_resume' => array( 'x' => array() ) ) );
		$is              = GuardNgin_Goes::stops( GOES_OFF, true );
		$GLOBALS['cron'] = array();
		return $is;
	};
	foreach ( array( 'no note' => false, 'with an error' => array( 'success' => 0 ), 'the note is about another one' => array( 'backup_time' => 5 ) ) as $name => $note ) {
		same( "far: $name", true, $has( 'UpdraftPlus does not say that it came to its end', $far( $note ) ) );
	}
	same( 'far: UpdraftPlus is still at work', true, $has( 'UpdraftPlus does not say that it came to its end', $far( array( 'x' => 1 ), false ) ) );
	same( 'far: UpdraftPlus says that it is complete', '', $far( array( 'x' => 1 ) ) );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'far: and History says that nobody opened it', array( true, GOES_GONE, true ), array( $r['ok'], goes_is( 'plugins/old-slider' ), $has( 'GuardNgin could not open this backup itself', $r['message'] ) ) );
	goes_ready();
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'far: one that was opened needs no such words', array( true, false ), array( $r['ok'], $has( 'could not open', $r['message'] ) ) );
	$GLOBALS['options']['updraft_last_backup'] = false;
	$put( 'db', 'Salted__locked' );
	$t = key( $GLOBALS['options']['updraft_backup_history'] );
	rename( $last() . 'db.gz', $last() . 'db.gz.crypt' );
	$GLOBALS['options']['updraft_backup_history'][ $t ]['db'] .= '.crypt';
	same( 'far: the same for a database with a password', true, $has( 'UpdraftPlus does not say that it came to its end', GuardNgin_Goes::stops( GOES_OFF, true ) ) );
	goes_end();
} );

group( 'goes: old backups of a file manager are deleted only when the backup has them', static function () {
	$file = 'wp-file-manager/file_folder_manager.php';
	$dir  = 'uploads/wp-file-manager-pro';
	$try  = static function ( $options, $also = null, $files = array() ) use ( $file, $dir ) {
		goes_site( array( $file => 'WP File Manager' ), $files + array( "$dir/fm_backup/index.html" => '', "$dir/fm_backup/backup_2026_12_01-db.sql.gz" => 'x' ), array(), $options );
		GuardNgin_Goes::look();
		goes_backup();
		$also && $also();
		$r = GuardNgin_Clean::start( 'wp-file-manager', true );
		goes_on();
		return array( $r['ok'], is_dir( WP_PLUGIN_DIR . '/wp-file-manager' ), is_file( WP_CONTENT_DIR . "/$dir/fm_backup/backup_2026_12_01-db.sql.gz" ), preg_match( '~Not touched: folder wp-content/uploads/wp-file-manager-pro \(([^)]*)\)~', $r['message'], $m ) ? $m[1] : '' );
	};
	same( 'old backups: in the backup, so they go', array( true, false, false, '' ), $try( array() ) );
	$out = static function ( $rule ) {
		return array( true, false, true, "UpdraftPlus leaves it out of the backup: $rule" );
	};
	foreach ( array( 'wp-file-manager-pro', 'wp-file*', '*-pro', '*manager*', 'wp-file-manager-pro/*backup', 'ext:gz', 'prefix:backup_2026', 'wp-file-manager-pro/fm_backup/backup_2026_12_01-db.sql.gz' ) as $rule ) {
		same( "old backups: UpdraftPlus leaves out $rule, so they stay and the plugin goes", $out( $rule ), $try( array( 'updraft_include_uploads_exclude' => "snapshots,$rule" ) ) );
	}
	foreach ( array( 'backup*,*backups,backwpup*,wp-clone,snapshots', '', 'fm_backup', 'other/*backup', 'prefix:photo' ) as $rule ) {
		same( "old backups: '$rule' is about something else", array( true, false, false, '' ), $try( array( 'updraft_include_uploads_exclude' => $rule ) ) );
	}
	$size = static function ( $part, $text ) {
		$f = WP_CONTENT_DIR . '/updraft/backup_2026-12-31-0300_Site_0123456789ab-' . $part . '.zip';
		$t = key( $GLOBALS['options']['updraft_backup_history'] );
		file_put_contents( $f, $text );
		$GLOBALS['options']['updraft_backup_history'][ $t ][ "$part-size" ] = strlen( $text );
		clearstatcache();
	};
	same( 'old backups: UpdraftPlus does not save the uploads at all', array( true, false, true, 'the backup does not have it' ), $try( array( 'updraft_include_uploads' => 0 ) ) );
	same( 'old backups: the file of the uploads is damaged', array( true, false, true, 'the uploads in the backup cannot be opened' ), $try( array(), static function () use ( $size ) {
		$size( 'uploads', 'XXXX' );
	} ) );
	same( 'old backups: one came after the backup', array( true, false, true, 'somebody wrote into it after the backup' ), $try( array(), static function () use ( $dir ) {
		touch( WP_CONTENT_DIR . "/$dir/fm_backup/backup_2026_12_01-db.sql.gz", time() + 60 );
	} ) );
	$try( array(), null, array( 'uploads/plain/a.txt' => 'x', 'uploads/marked/in/a.txt' => 'x', 'uploads/marked/in/.donotbackup' => '' ) );
	same( 'old backups: a person marked a folder for UpdraftPlus', array( '', 'UpdraftPlus leaves it out of the backup' ), array_map( static function ( $name ) {
		return GuardNgin_Goes_Set::left_out( GuardNgin_Goes::newest(), "uploads/$name" );
	}, array( 'plain', 'marked' ) ) );
	goes_end();
} );

// lane security-switch
group( 'goes: the security plugin that All-In-One Security has replaced', static function () {
	$aios = GuardNgin_Security_Swap::AIOS;
	goes_site( array( 'wordfence/wordfence.php' => 'Wordfence', $aios => 'All-In-One Security' ), array( 'wflogs/attack-data.php' => 'x', 'wflogs/.htaccess' => 'x' ), array( $aios ) );
	GuardNgin_Goes::look();
	goes_backup();
	same( 'nobody has changed it: it is no unit', false, isset( GuardNgin_Goes::units()['wordfence'] ) );
	$GLOBALS['options'][ GuardNgin_Security_Swap::OLD ] = GuardNgin_Sealed::sealed( GuardNgin_Security_Swap::OLD, array( 'wordfence' => array( 'time' => time(), 'done' => time(), 'back' => 0 ) ) );
	GuardNgin_Goes::look();
	same( 'after the change it can go', 'security', GuardNgin_Goes::units()['wordfence']['what'] );
	touch( WP_CONTENT_DIR . '/wflogs/attack-data.php', time() + 60 ); // It writes at every visit, so it is always younger than the backup.
	$r = GuardNgin_Fixes::apply( 'clean-wordfence', 'automatic' ); // On the same day, without days of waiting.
	goes_on();
	$log = GuardNgin_Fixes::log();
	$log = end( $log );
	same( 'the plugin and its folder of logs are gone', array( true, true, false, false, 0 ), array( $r['ok'], $log['ok'], is_dir( WP_PLUGIN_DIR . '/wordfence' ), is_dir( WP_CONTENT_DIR . '/wflogs' ), preg_match( '~Not touched~', $log['message'] ) ) );
	GuardNgin_Fixes::undo( $log['key'] );
	goes_on();
	same( 'Undo: both are back', array( true, true ), array( is_file( WP_PLUGIN_DIR . '/wordfence/wordfence.php' ), is_file( WP_CONTENT_DIR . '/wflogs/attack-data.php' ) ) );
	goes_end();
} );

group( 'goes: a list of plugins in a file that is loaded before everything else', static function () {
	$load = array(
		'a list'   => array( "<?php\nforeach ( array( 'old-slider/old-slider.php', 'x/x.php' ) as \$f ) { include_once WP_PLUGIN_DIR . '/' . \$f; }\n", true ),
		'a filter' => array( "<?php\nadd_filter( 'option_active_plugins', function ( \$p ) { \$p[] = \"old-slider/old-slider.php\"; return \$p; } );\n", true ),
		'another'  => array( "<?php\n\$p[] = 'my-old-slider/old-slider.php'; \$q = 'old-slider/other.php';\n", false ),
	);
	foreach ( $load as $name => $is ) {
		goes_ready( array(), array( 'mu-plugins/loader.php' => $is[0] ) );
		$r = GuardNgin_Clean::start( GOES_OFF, true );
		same( "loader: $name", array( ! $is[1], $is[1] ? GOES_STAYS : GOES_GONE ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );
	}
	goes_ready( array( 'hello.php' => 'Hello' ), array( 'mu-plugins/loader.php' => "<?php\n\$p[] = 'hello.php';\n" ) );
	$r = GuardNgin_Clean::start( GuardNgin_Goes::slug( 'plugin', 'hello.php' ), true );
	same( 'loader: a plugin that is one file', array( false, true ), array( $r['ok'], is_file( WP_PLUGIN_DIR . '/hello.php' ) ) );
	goes_end();
} );

group( 'goes: nobody can call a file that is moved aside', static function () {
	$files = array();
	foreach ( array( 'inc/view.phtml', 'inc/a.b.PHP5', 'inc/x.php.old', 'inc/50%2E.php', 'inc/tool.phar', 'inc/run.cgi', '.htaccess', 'inc/.htaccess', 'inc/.user.ini', 'inc/style.css' ) as $name ) {
		$files[ "plugins/old-slider/$name" ] = "what is in $name";
	}
	// What a server would run, or what would open the folder again.
	$runs = static function () {
		$out = array();
		foreach ( is_dir( WP_CONTENT_DIR . '/guardngin/clean' ) ? array_keys( goes_files( 'guardngin/clean' ) ) : array() as $path ) {
			if ( substr_count( $path, '/' ) > 1 && preg_match( '~\.(?:ph|cgi)|/\.(?:ht|user)~i', $path ) ) {
				$out[] = $path;
			}
		}
		return $out;
	};
	$n = 0;
	foreach ( array( 'folder away', 'compared', 'light', 'test', 'drop' ) as $place ) {
		goes_ready( array(), $files );
		$before = goes_files( 'plugins/old-slider' );
		$has    = null;
		clean_at( $place, static function () use ( $runs, &$has ) {
			$has = $runs();
		} );
		$r  = GuardNgin_Clean::start( GOES_OFF, true );
		$n += null === $has ? 0 : 1;
		same( "aside: nothing that runs, at '$place'", array( true, null === $has ? null : array() ), array( $r['ok'], $has ) );
		$has = null;
		clean_at( 'built', static function () use ( $runs, &$has ) {
			$has = $runs();
		} );
		$r = goes_undo( GOES_OFF );
		same( "aside: also while Undo builds it, and every name comes back, '$place'", array( true, array(), $before ), array( $r['ok'], $has, goes_files( 'plugins/old-slider' ) ) );
	}
	same( 'aside: it was looked at these places', 4, $n );
	foreach ( array( 'folder moved', 'folder away', 'compared' ) as $place ) {
		goes_ready( array(), $files );
		$before = goes_files( 'plugins/old-slider' );
		clean_kill( $place );
		GuardNgin_Clean::start( GOES_OFF, true );
		$GLOBALS['options']['active_plugins'][] = 'old-slider/old-slider.php'; // So it has to go back.
		goes_on();
		same( "aside: killed at '$place', then it goes back with its names", array( $before, GOES_STAYS ), array( goes_files( 'plugins/old-slider' ), goes_is( 'plugins/old-slider' ) ) );
	}
	// A slow server: the time of a request is up after every file, on the way out, on the way back, and in Undo.
	$slow = static function () {
		for ( $n = 0; $n < 150 && isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ); $n++ ) {
			GuardNgin_Job::clock( 'drop' === $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'] ? 5 : 0 ); // To delete a file it needs some time.
			GuardNgin_Clean::go();
			GuardNgin_Job::clock( null );
		}
		return $n;
	};
	foreach ( array( 'goes', 'goes back' ) as $way ) {
		goes_ready( array(), $files );
		$before = goes_files( 'plugins/old-slider' );
		clean_kill( 'away' );
		GuardNgin_Clean::start( GOES_OFF, true );
		if ( 'goes back' === $way ) {
			clean_at( 'compared', static function () {
				$GLOBALS['options']['active_plugins'][] = 'old-slider/old-slider.php'; // Somebody needs it.
			} );
		}
		$n = $slow();
		same( "aside: slow, it $way", array( true, 'goes' === $way ? GOES_GONE : GOES_STAYS, 'goes' === $way ? array() : $before ), array( $n > 5 && $n < 150, goes_is( 'plugins/old-slider' ), 'goes' === $way ? $runs() : goes_files( 'plugins/old-slider' ) ) );
	}
	goes_ready( array(), $files );
	$before = goes_files( 'plugins/old-slider' );
	GuardNgin_Clean::start( GOES_OFF, true );
	$keys = array_keys( GuardNgin_Clean::jobs() );
	clean_kill( 'swap' );
	GuardNgin_Clean::undo( array( 'fix' => 'clean-' . GOES_OFF, 'key' => 'k', 'new' => array( 'job' => end( $keys ) ) ) );
	$n = $slow();
	same( 'aside: slow, Undo', array( true, $before ), array( $n > 5 && $n < 150, goes_files( 'plugins/old-slider' ) ) );
	goes_ready( array(), array( 'plugins/old-slider/gn-off-index%2Ephp' => 'x' ) );
	$r = GuardNgin_Clean::start( GOES_OFF, true );
	same( 'aside: a name that GuardNgin needs itself', array( false, GOES_STAYS ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );
	goes_end();
} );

group( 'goes: the command line asks for --yes', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$run = static function ( $fix, $assoc = array() ) {
		WP_CLI::$out = '';
		try {
			( new GuardNgin_CLI() )->fix( array( $fix ), $assoc );
		} catch ( Exception $e ) {
			return 'NO ' . $e->getMessage();
		}
		return WP_CLI::$out;
	};
	$keeps = static function () {
		$GLOBALS['options'][ GuardNgin_Goes::KEEP ] = array( GOES_OFF => time() );
	};
	goes_ready();
	$keeps();
	$say = $run( 'clean-' . GOES_OFF );
	same( 'command: somebody keeps it', array( 0, true, GOES_STAYS ), array( strpos( $say, 'NO It does not go by itself, because somebody decided on ' ), false !== strpos( $say, 'write --yes' ), goes_is( 'plugins/old-slider' ) ) );
	$run( 'clean-' . GOES_OFF, array( 'yes' => true ) );
	same( 'command: with --yes it is a yes', GOES_GONE, goes_is( 'plugins/old-slider' ) );
	goes_site();
	goes_backup();
	GuardNgin_Goes::look();
	GuardNgin_Goes::switched( 'old-slider/old-slider.php' );
	same( 'command: on the first day', array( true, GOES_STAYS ), array( false !== strpos( $run( 'clean-' . GOES_OFF ), 'NO It does not go by itself yet' ), goes_is( 'plugins/old-slider' ) ) );
	$run( 'clean-' . GOES_OFF, array( 'yes' => true ) );
	same( 'command: on the first day with --yes', GOES_GONE, goes_is( 'plugins/old-slider' ) );
	goes_ready();
	$run( 'clean-' . GOES_OFF );
	same( 'command: its days are over, so nothing is asked', GOES_GONE, goes_is( 'plugins/old-slider' ) );
	goes_ready();
	update_option( GuardNgin_Update::JOB, array( 'step' => 'x', 'kind' => 'plugin', 'name' => 'other/other.php', 'title' => 'Other', 'begun' => time() ) );
	$never = null;
	same( 'command: an update is at work, and then the button waits too', array( 'It does not go by itself, because the update of Other is not finished.', true ), array( GuardNgin_Goes::asks( GOES_OFF, $never ), $never ) );
	goes_ready();
	update_option( 'recently_activated', array( 'old-slider/old-slider.php' => time() - HOUR_IN_SECONDS ) );
	same( 'command: switched off since the last look', array( true, GOES_STAYS ), array( false !== strpos( $run( 'clean-' . GOES_OFF ), 'NO It does not go by itself yet: somebody switched it on or off' ), goes_is( 'plugins/old-slider' ) ) );
	goes_ready();
	$keeps();
	$r = GuardNgin_Fixes::apply( 'clean-' . GOES_OFF, 'somebody' );
	same( 'command: a click on the dashboard is a yes of its own', array( true, GOES_GONE ), array( $r['ok'], goes_is( 'plugins/old-slider' ) ) );

	// lane vault-230: every other reason why it stays. These two stop the button too, so the command does not promise that --yes helps.
	$both = ' Nothing was deleted, and as long as this is so, --yes does not delete it either.';
	$file = 'wp-sitemap-page/wp-sitemap-page.php';
	$db   = goes_site( array( $file => 'WP Sitemap Page' ), array(), array( $file ) );
	goes_backup();
	goes_days();
	$db->page = 'All pages';
	same( 'command: a page shows it', array( 'NO It does not go by itself, because the page "All pages" has more on it than the list of all pages.' . $both, GOES_STAYS ), array( $run( 'clean-plugin-wp-sitemap-page' ), goes_is( 'plugins/wp-sitemap-page' ) ) );
	$click = GuardNgin_Fixes::apply( 'clean-plugin-wp-sitemap-page', 'somebody' )['message'];
	same( 'command: a page shows it, with --yes as the button', array( 'NO ' . $click, GOES_STAYS ), array( $run( 'clean-plugin-wp-sitemap-page', array( 'yes' => true ) ), goes_is( 'plugins/wp-sitemap-page' ) ) );
	$GLOBALS['options'][ GuardNgin_Goes::KEEP ] = array( 'plugin-wp-sitemap-page' => time() );
	same( 'command: and somebody keeps it, but what stops --yes is said first', 1, substr_count( $run( 'clean-plugin-wp-sitemap-page' ), 'because the page "All pages" has more on it than the list of all pages.' . $both ) );

	$rows = array( 'redirection_items' => array( array( 1, '/old/' ), array( 2, '/older/' ) ), 'redirection_groups' => array( array( 1, 'Redirections' ) ) );
	goes_site( array( GuardNgin_Redirect_Move::PLUGIN => 'Redirection' ), array(), array(), array( GuardNgin_Redirect_Move::STATE => array( 'phase' => 'done', 'time' => time() - 15 * DAY_IN_SECONDS, 'sum' => 'x', 'all' => 2, 'proved' => time() ) ), $rows );
	goes_backup();
	goes_days();
	same( 'command: GuardNgin has all redirects, so nothing is asked', '', GuardNgin_Goes::asks( 'redirection' ) );
	$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ]['proved'] = 0;
	$GLOBALS['options'][ GuardNgin_Redirect_Move::STATE ]['why']    = 'GuardNgin does not have these of its redirects: /older/';
	same( 'command: GuardNgin does not have a redirect', array( 'NO It does not go by itself, because GuardNgin does not have these of its redirects: /older/.' . $both, GOES_STAYS ), array( $run( 'clean-redirection' ), goes_is( 'plugins/redirection' ) ) );
	$click = GuardNgin_Fixes::apply( 'clean-redirection', 'somebody' )['message'];
	same( 'command: GuardNgin does not have a redirect, with --yes as the button', array( 'NO ' . $click, GOES_STAYS ), array( $run( 'clean-redirection', array( 'yes' => true ) ), goes_is( 'plugins/redirection' ) ) );

	goes_ready();
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-' . GOES_OFF => array( 'time' => time(), 'why' => 'failed', 'until' => 0, 'message' => 'Nothing was deleted, because the page x is not as before.' ) );
	$say = $run( 'clean-' . GOES_OFF );
	same( 'command: it was tried, and a person has to look', array( 0, true, GOES_STAYS ), array( strpos( $say, 'NO It does not go by itself, because the page x is not as before. GuardNgin looked at it on ' ), false !== strpos( $say, 'write --yes' ), goes_is( 'plugins/old-slider' ) ) );
	goes_end();
} );

group( 'goes: a person keeps it', static function () {
	goes_ready( array( 'old-map/old-map.php' => 'Old Map' ) );
	$r = GuardNgin_Fixes::apply( 'goes-keep-' . GOES_OFF, 'tester' );
	same( 'keep: one', array( true, 'Old Slider stays. GuardNgin does not delete it by itself.' ), array( $r['ok'], $r['message'] ) );
	same( 'keep: it stays, and the other one goes', array( false, true ), array( '' === GuardNgin_Goes::stops( GOES_OFF, true ), '' === GuardNgin_Goes::stops( 'plugin-old-map', true ) ) );
	same( 'keep: nobody asks about it again', array( false, '' ), array( isset( goes_points()[ 'updates-goes-' . GOES_OFF ] ), GuardNgin_Goes::says( GuardNgin_Goes::plan(), 'old-slider/old-slider.php', 'Old Slider' ) ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	GuardNgin_Goes::look();
	same( 'keep: Undo, and the days begin again, so everybody hears of it first', array( true, array(), true, false ), array( $r['ok'], (array) get_option( GuardNgin_Goes::KEEP, array() ), GuardNgin_Goes::watch()['units'][ GOES_OFF ]['since'] > time() - 5, '' === GuardNgin_Goes::stops( GOES_OFF, true ) ) );
	$r = GuardNgin_Fixes::apply( 'goes-keep-plugins', 'tester' );
	same( 'keep: all of them together, and no theme', array( true, array( GOES_OFF, 'plugin-old-map' ) ), array( $r['ok'], array_keys( get_option( GuardNgin_Goes::KEEP ) ) ) );
	same( 'keep: nothing is left to keep', false, GuardNgin_Goes::keep( 'goes-keep-plugins' )['ok'] );
	goes_end();
} );

group( 'goes: the backup is made at once, and the check comes right after it', static function () {
	$S     = 'GuardNgin_Schedule';
	$check = static function () use ( $S ) {
		return isset( $GLOBALS['cron'][ $S::HOOK ] ) ? (int) round( ( $GLOBALS['cron'][ $S::HOOK ] - time() ) / MINUTE_IN_SECONDS ) : null;
	};
	$night = static function () use ( $S ) {
		$GLOBALS['cron'] = array( $S::HOOK => time() + 9 * HOUR_IN_SECONDS );
		delete_option( $S::LAST );
	};
	goes_ready();
	goes_hour( false );
	$night();
	goes_points();
	$S::backup_made();
	same( 'made: nothing waits for it, so the night stays', array( false, 540, false ), array( GuardNgin_Goes::waits_for_backup(), $check(), $S::is_extra() ) );
	$GLOBALS['options']['updraft_backup_history'] = array();
	goes_points();
	$S::backup_made();
	same( 'made: a plugin waits for it, so a check comes after 5 minutes. It is no round of the night', array( true, 5, true, 0 ), array( GuardNgin_Goes::waits_for_backup(), $check(), $S::is_extra(), $S::last( 'again' ) ) );
	goes_hour( true );
	same( 'made: at night everything can be done', false, $S::is_extra() );
	$night();
	$GLOBALS['cron'][ $S::PART ] = time() + 30;
	$S::backup_made();
	same( 'made: a round is at work, so it can come to its end first', 30, $check() );
	$night();
	$GLOBALS['cron'][ $S::HOOK ] = time() + 2 * MINUTE_IN_SECONDS;
	$S::backup_made();
	same( 'made: a check comes sooner anyway', array( 2, 0 ), array( $check(), $S::last( 'early' ) ) );
	$GLOBALS['options'][ $S::LAST ] = array( 'early' => time() - 13 * HOUR_IN_SECONDS );
	goes_hour( false );
	same( 'made: half a day later it is over, so a round that is always by day still does everything', false, $S::is_extra() );
	// join 1517: the mark goes with its round.
	foreach ( array( 'daily', 'weekly' ) as $kind ) {
		$night();
		$GLOBALS['options'][ $S::LAST ] = array( 'early' => time() - 2 * HOUR_IN_SECONDS );
		$is = $S::is_extra();
		$S::ended( $kind );
		same( "made: that round has run, so a late one by day is no extra one: $kind", array( true, false, 0 ), array( $is, $S::is_extra(), $S::last( 'early' ) ) );
	}
	$night();
	$S::early( 30 );
	$at = $S::last( 'early' );
	$S::ended( 'daily' );
	same( 'made: the round from before ends first, and the mark stays for the one that comes', array( 30, $at, true ), array( $check(), $S::last( 'early' ), $S::is_extra() ) );
	$GLOBALS['options'][ $S::LAST ] = array( 'early' => time() - 600 );
	$GLOBALS['cron'][ $S::HOOK ]    = time() + 5 * MINUTE_IN_SECONDS;
	$S::ended( 'daily' );
	same( 'made: a person was checking, so it comes some minutes late, and it is still the extra one', true, $S::is_extra() );
	$night();
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	goes_points();
	$S::backup_made();
	same( 'made: with an open sign of a break-in nothing goes, so nothing hurries', array( false, 540 ), array( GuardNgin_Goes::waits_for_backup(), $check() ) );
	goes_backup();
	goes_end();
} );

group( 'goes: a person checks, and what can go goes right after it', static function () {
	$S     = 'GuardNgin_Schedule';
	$R     = 'GuardNgin_Runner';
	$check = static function () use ( $S ) {
		return isset( $GLOBALS['cron'][ $S::HOOK ] ) ? (int) round( ( $GLOBALS['cron'][ $S::HOOK ] - time() ) / MINUTE_IN_SECONDS ) : null;
	};
	// A check by hand, from its first step to its end. What does the point say, and in how many minutes does the round come?
	$press = static function ( $cron = array() ) use ( $S, $R, $check ) {
		$R::$timed       = false;
		$R::$asked       = true;
		$GLOBALS['cron'] = $cron + array( $S::HOOK => time() + 9 * HOUR_IN_SECONDS );
		delete_option( $S::LAST );
		$i = goes_point( 'updates-goes-plugins' );
		$R::finish();
		$R::$asked = false;
		return array( $i ? preg_replace( '~^.*GuardNgin deletes (.*): \d+$~', '$1', $i['title'] ) : '', $check() );
	};
	$night = array( 'with the next check', 540 );
	goes_ready();
	goes_hour( false );
	same( 'asked: by day, it goes in the next minutes', array( 'in the next minutes', 1 ), $press() );
	same( 'asked: the check itself deletes nothing', array( GOES_STAYS, array() ), array( goes_is( 'plugins/old-slider' ), GuardNgin_Clean::jobs() ) );
	same( 'asked: pressed twice, it is the same round', array( 'in the next minutes', 1 ), $press( array( $S::HOOK => time() + 40 ) ) );
	same( 'asked: a repair of this check goes on in the next request, and that is no round', array( 'in the next minutes', 1 ), $press( array( $S::PART => time() + 30 ) ) );
	$GLOBALS['options'][ $R::ROUND ] = array( 'started' => time() - 60, 'kind' => 'night', 'stage' => 'check', 'done' => array(), 'again' => array() );
	$GLOBALS['cron']                 = array( $S::HOOK => time() + 9 * HOUR_IN_SECONDS, $S::PART => time() + 30 );
	GuardNgin_Goes::after_check();
	same( 'asked: a round is at work, so it can come to its end first', 30, $check() );
	delete_option( $R::ROUND );
	$R::$timed = true;
	same( 'asked: and then it goes', array( 'old-slider', 'old-look' ), goes_night() );
	same( 'asked: nothing is left, so nobody hurries', array( '', 540 ), $press() );

	$cases = array(
		'no backup'                    => array( 'after the next backup', static function () {
			$GLOBALS['options']['updraft_backup_history'] = array();
		} ),
		'an open sign of a break-in'   => array( 'when the break-in check is all right', static function () {
			$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
		} ),
		'one was put back'             => array( 'in the next night', static function () {
			GuardNgin_Goes::halted( GOES_OFF );
		} ),
		'the last try was an hour ago' => array( 'with the next check', static function () {
			foreach ( array( GOES_OFF, 'theme-old-look' ) as $slug ) {
				$GLOBALS['options'][ GuardNgin_Fixes::OFF ][ 'clean-' . $slug ] = array( 'why' => 'failed', 'time' => time() - HOUR_IN_SECONDS, 'message' => 'x', 'until' => time() + 5 * HOUR_IN_SECONDS, 'first' => time() - HOUR_IN_SECONDS );
			}
		} ),
	);
	foreach ( $cases as $name => $case ) {
		goes_ready();
		$case[1]();
		same( "asked: $name, so no round comes", array( $case[0], 540 ), $press() );
	}
	goes_ready();
	GuardNgin_Goes::switched( 'old-slider/old-slider.php' );
	unset( $GLOBALS['themes']['old-look'] );
	same( 'asked: switched off just now, so it waits for its day', 540, $press()[1] );

	goes_ready();
	$R::$timed = false;
	same( 'asked: a check that only looks says and plans nothing', 'Plugins that are switched off, and that GuardNgin deletes with the next check: 1', goes_point( 'updates-goes-plugins' )['title'] );
	$R::$timed       = true;
	$GLOBALS['cron'] = array( $S::HOOK => time() + 9 * HOUR_IN_SECONDS );
	GuardNgin_Goes::after_check();
	same( 'asked: the round itself plans no other one', 540, $check() );
	$R::$timed = false;
	$code      = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-cli.php' );
	same( 'asked: the command only with --finish', 1, substr_count( $code, "GuardNgin_Runner::\$asked = ! empty( $" . "assoc['finish'] );" ) );
	goes_end();
} );

group( 'goes: the points', static function () {
	GuardNgin_Runner::load( 'updates' );
	is_file( ABSPATH . 'wp-admin/includes/update.php' ) || file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	// Somebody switched them off an hour ago.
	goes_site( array( 'old-map/old-map.php' => 'Old Map' ) );
	GuardNgin_Goes::look();
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['from'] = 1;
	$GLOBALS['options']['recently_activated']            = array_fill_keys( array( 'old-map/old-map.php', 'old-slider/old-slider.php' ), time() - HOUR_IN_SECONDS );
	$item = goes_point( 'updates-goes-plugins' );
	$day  = wp_date( 'j F Y', GuardNgin_Goes::plan()[ GOES_OFF ]['night'] );
	same( 'point: it waits for the 24 hours, and says the day', array( 'ask', 'team', "Plugins that are switched off, and that GuardNgin deletes on $day: 2" ), array( $item['status'], $item['who'], $item['title'] ) );
	same( 'point: with a button for all of them, and one for each', array( 'goes-keep-plugins', 'goes-keep-plugin-old-map', 'goes-keep-plugin-old-slider' ), $item['fixes'] );
	$when = GuardNgin_Goes::plan()[ GOES_OFF ]['night'] - time();
	same( 'point: that day is the first night after the 24 hours', true, $when >= 23 * HOUR_IN_SECONDS && $when <= 48 * HOUR_IN_SECONDS );
	same( 'point: the older points do not ask about them a second time', array( 'ok', 'ok' ), array( array_column( array_filter( GuardNgin_Check_Updates::compare() ), 'status', 'id' )['updates-inactive'], array_column( array_filter( GuardNgin_Check_Updates::compare() ), 'status', 'id' )['updates-extra-themes'] ) );
	same( 'point: the title says the day, so the names do not say it again', false, strpos( $item['detail'], $day ) );
	$was = $GLOBALS['options'];
	unset( $GLOBALS['options']['recently_activated']['old-slider/old-slider.php'] );
	$GLOBALS['options'][ GuardNgin_Goes::WATCH ]['units'][ GOES_OFF ]['since'] = 1;
	same( 'point: not all of them on one day, so the name says it', array( 1, 1 ), array( substr_count( goes_point( 'updates-goes-plugins' )['detail'], "($day)" ), preg_match( '~Old Map [0-9.]+ \(' . $day . '\)~', goes_point( 'updates-goes-plugins' )['detail'] ) ) );
	$GLOBALS['options'] = $was;
	$GLOBALS['no_file_mods'] = true;
	same( 'point: where GuardNgin may not delete, the older points ask as before', array( false, 'ask' ), array( isset( goes_points()['updates-goes-plugins'] ), array_column( array_filter( GuardNgin_Check_Updates::compare() ), 'status', 'id' )['updates-inactive'] ) );
	$GLOBALS['no_file_mods'] = false;

	// What goes now.
	$many = array();
	foreach ( range( 1, 5 ) as $n ) {
		$many[ "old-$n/old-$n.php" ] = "Old $n";
	}
	goes_ready( $many );
	$go = preg_grep( '~^fix$~', goes_points() );
	same( 'point: all of them at once, the theme too', array( 7, false, false ), array( count( $go ), isset( goes_points()['updates-goes-plugins'] ), isset( goes_points()['updates-goes-themes'] ) ) );
	$item = goes_point( key( $go ) );
	same( 'point: what goes now', 1, preg_match( '~^Old (?:Slider|\d) goes now: it is switched off$~D', $item['title'] ) );
	GuardNgin_Runner::$timed = false;
	same( 'point: a person looks at the page, so nothing begins by itself', array(), preg_grep( '~^fix$~', goes_points() ) );
	same( 'point: one check is enough', 'Plugins that are switched off, and that GuardNgin deletes with the next check: 6', goes_point( 'updates-goes-plugins' )['title'] );
	same( 'point: a theme alone goes with the next check', 'Themes that nobody uses, and that GuardNgin deletes with the next check: 1', goes_point( 'updates-goes-themes' )['title'] );
	goes_hour( false );
	same( 'point: by day it goes too', array( 'updates-goes-plugin-old-1', 7 ), array( key( preg_grep( '~^fix$~', goes_points() ) ), count( preg_grep( '~^fix$~', goes_points() ) ) ) );
	goes_hour( true );
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	same( 'point: an open sign of a break-in, so no day is said', 'Plugins that are switched off, and that GuardNgin deletes when the break-in check is all right: 6', goes_point( 'updates-goes-plugins' )['title'] );
	same( 'point: an open sign of a break-in, so it waits and says why', array( array(), true ), array( preg_grep( '~^fix$~', goes_points() ), false !== strpos( goes_point( 'updates-goes-plugins' )['detail'], 'It waits: There is an open sign of a break-in' ) ) );

	// No backup.
	goes_ready();
	$GLOBALS['options']['updraft_backup_history'] = array();
	$all = goes_points();
	same( 'point: no backup, so the title says what comes first', 'Plugins that are switched off, and that GuardNgin deletes after the next backup: 1', goes_point( 'updates-goes-plugins' )['title'] );
	same( 'point: no backup, so nothing goes, and it says what is missing', array( array(), true, true ), array( preg_grep( '~^fix$~', $all ), isset( $all['updates-goes-backup'] ), false !== strpos( goes_point( 'updates-goes-plugins' )['detail'], 'It waits, because there is no complete backup yet' ) ) );

	// Its clean-up did not work, and it is not tried every night any more.
	goes_ready();
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-' . GOES_OFF => array( 'why' => 'failed', 'time' => time(), 'message' => 'Nothing was deleted, because it is still in use: the page "About" (a file of it).', 'until' => time() + 6 * DAY_IN_SECONDS, 'first' => 0 ) );
	$plan = GuardNgin_Goes::plan();
	same( 'point: the older point has the reason', array( false, 1 ), array( isset( goes_points()[ 'updates-goes-' . GOES_OFF ] ), preg_match( '~^Old Slider \(stays: it is still in use: the page "About" \(a file of it\)\. GuardNgin looked at it on \d+ \w+ \d{4}\)$~D', GuardNgin_Goes::says( $plan, 'old-slider/old-slider.php', 'Old Slider' ) ) ) );

	// It runs, or it is done: the points of the page change at once.
	goes_ready();
	$GLOBALS['options']['guardngin_results']['updates'] = array( 'time' => time(), 'items' => array_values( array_filter( GuardNgin_Goes::items() ) ) );
	GuardNgin_Clean::start( GOES_OFF, true );
	unset( $GLOBALS['plugins']['old-slider/old-slider.php'] );
	GuardNgin_Goes::refresh( GOES_OFF );
	$now = array_column( GuardNgin_Runner::results()['updates']['items'], null, 'id' );
	same( 'point: after it, the page says it is gone', array( 'ok', 'Old Slider is not on this website any more' ), array( $now[ 'updates-goes-' . GOES_OFF ]['status'], $now[ 'updates-goes-' . GOES_OFF ]['title'] ) );
	goes_end();
} );

// ---------------------------------------------------------------- The backup every week, and ManageWP.

/** The database for the settings of UpdraftPlus: how large are its tables? */
class Goes_Plan_Db extends Goes_Db {
	public function get_var( $q ) {
		return false !== strpos( is_array( $q ) ? $q[0] : (string) $q, 'SUM(' ) ? '5000000' : parent::get_var( $q );
	}
}

/** The two functions of UpdraftPlus that plan its backups. */
class Goes_Updraft {
	public $broken = false;
	public function schedule_backup( $every ) {
		return $this->plan( 'updraft_backup', 'updraftplus_schedule_firsttime_files', $every );
	}
	public function schedule_backup_database( $every ) {
		if ( $this->broken ) {
			throw new RuntimeException( 'Something is wrong' );
		}
		return $this->plan( 'updraft_backup_database', 'updraftplus_schedule_firsttime_db', $every );
	}
	private function plan( $timer, $filter, $every ) {
		unset( $GLOBALS['cron'][ $timer ] );
		if ( 'manual' !== $every ) {
			$GLOBALS['cron'][ $timer ] = apply_filters( $filter, time() + 8 * HOUR_IN_SECONDS );
		}
		return $every;
	}
}

/**
 * A website with ManageWP, and with UpdraftPlus that makes a backup only every month. There is much space.
 *
 * @param array $options Settings of UpdraftPlus.
 * @param array $account Limit and use of the hosting account in MB.
 * @param array $on      Main files of those that are switched on too.
 */
function goes_weekly( $options = array(), $account = array( 100000, 500 ), $on = array() ) {
	goes_site(
		array( 'worker/init.php' => 'ManageWP - Worker' ),
		array( 'mu-plugins/0-worker.php' => '<?php // Loader.' ),
		array_merge( array( 'worker/init.php' ), $on ),
		$options + array( 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly', 'updraft_retain' => '2', 'updraft_retain_db' => '2', '_worker_public_key' => 'a key', 'user_hit_count' => '3' )
	);
	$db         = new Goes_Plan_Db();
	$db->tables = $GLOBALS['wpdb']->tables;
	$db->rows   = $GLOBALS['wpdb']->rows;
	$GLOBALS['wpdb']        = $db;
	$GLOBALS['updraftplus'] = new Goes_Updraft();
	foreach ( GuardNgin_Standard_Updraft::TIMERS as $name => $timer ) {
		if ( ! empty( $GLOBALS['options'][ $name ] ) && 'manual' !== $GLOBALS['options'][ $name ] ) {
			$GLOBALS['cron'][ $timer ] = time() + 20 * DAY_IN_SECONDS;
		}
	}
	GuardNgin_Backup_Space::$free = 1000000;
	GuardNgin_Backup_Space::$home = array( ABSPATH . 'nowhere/public_html', ABSPATH ); // No test reads a file of this computer.
	GuardNgin_Backup_Space::$run  = static function ( $command ) use ( $account ) {
		return false !== strpos( $command, 'uapi' ) ? '{"result":{"data":{"megabyte_limit":"' . $account[0] . '","megabytes_used":"' . $account[1] . '"}}}' : null;
	};
}

/** The four settings that GuardNgin writes. */
function goes_schedule() {
	return array_map( 'strval', array( get_option( 'updraft_interval' ), get_option( 'updraft_interval_database' ), get_option( 'updraft_retain' ), get_option( 'updraft_retain_db' ) ) );
}

group( 'goes: ManageWP asks for the schedule and the backup in one round', static function () {
	goes_weekly();
	$all = goes_points();
	same( 'one round: both, because a round looks again only after its repairs', array( 'fix', true, true ), array( $all['updates-goes-weekly'], isset( $all['updates-goes-backup'] ), GuardNgin_Goes::waits_for_backup() ) );
	goes_backup();
	same( 'one round: with a fresh backup only the schedule is missing', array( true, false ), array( isset( goes_points()['updates-goes-weekly'] ), isset( goes_points()['updates-goes-backup'] ) ) );
	goes_end();
} );

// Until 1.7.2 every week, with 4 to 8 copies. The owner has decided on 2 January 2027: every two weeks, with 2 to 4.
group( 'goes: a backup every two weeks', static function () {
	goes_weekly();
	$item = goes_point( 'updates-goes-weekly' );
	same( 'weekly: the schedule is rarer, so GuardNgin sets it', array( 'fix', 'weekly-backup', 'team' ), array( $item['status'], $item['fix'], $item['who'] ) );
	$n = (string) GuardNgin_Backup_Space::plan()['number']['updraft_retain'];
	$r = GuardNgin_Fixes::apply( 'weekly-backup', 'automatic' );
	same( 'weekly: files and database, with 2 to 4 copies', array( true, array( 'fortnightly', 'fortnightly', $n, $n ), true, true ), array( $r['ok'], goes_schedule(), (int) $n >= 2 && (int) $n <= 4, GuardNgin_Goes_Backup::is_regular() ) );
	same( 'weekly: nobody has said yes to the other standard settings', 0, GuardNgin_Standard::state( 'updraft' )['agreed'] );
	same( 'weekly: a second time changes nothing, so there is no Undo', array( true, false ), array( GuardNgin_Goes_Backup::set( true )['ok'], isset( GuardNgin_Goes_Backup::set( true )['old'] ) ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'weekly: Undo, and the old schedule is back', array( true, array( 'monthly', 'monthly', '2', '2' ) ), array( $r['ok'], goes_schedule() ) );
	$item = goes_point( 'updates-goes-weekly' );
	same( 'weekly: then not again by itself, and ManageWP stays with the reason', array( 'ask', '', true, false ), array( $item['status'], $item['fix'], false !== strpos( $item['detail'], 'Somebody took that back' ), '' === GuardNgin_Goes_Backup::worker() ) );

	// What a person has chosen.
	goes_weekly( array( 'updraft_interval' => 'daily', 'updraft_retain' => '30' ) );
	GuardNgin_Goes_Backup::set( true );
	same( 'weekly: one more often becomes the standard. The number of copies is set with all the other settings', array( 'fortnightly', 'fortnightly', '30' ), array_slice( goes_schedule(), 0, 3 ) );
	goes_weekly( array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly' ) );
	same( 'weekly: it is so already, so the number is not touched', array( true, false ), array( GuardNgin_Goes_Backup::is_regular(), isset( goes_points()['updates-goes-weekly'] ) ) );
	unset( $GLOBALS['cron']['updraft_backup'] );
	same( 'weekly: a schedule without its timer is none', false, GuardNgin_Goes_Backup::is_regular() );

	// Where GuardNgin leaves it alone.
	goes_weekly( array(), array( 1000, 990 ) );
	$r = GuardNgin_Goes_Backup::set( true );
	same( 'weekly: too little space', array( false, array( 'monthly', 'monthly', '2', '2' ), 'ask' ), array( $r['ok'], goes_schedule(), goes_points()['updates-goes-weekly'] ) );
	goes_weekly( array( 'updraft_service' => array( 'googledrive' ) ) );
	$r = GuardNgin_Goes_Backup::set( true );
	same( 'weekly: the backups go to another place too, and nobody can see its space', array( false, array( 'monthly', 'monthly', '2', '2' ) ), array( $r['ok'], goes_schedule() ) );
	goes_weekly( array( 'updraft_interval' => 'manual', 'updraft_interval_database' => 'manual' ), array( 100000, 500 ), array( 'backwpup/backwpup.php' ) );
	same( 'weekly: another plugin makes the backups', array( false, true ), array( GuardNgin_Goes_Backup::set( true )['ok'], false !== strpos( GuardNgin_Goes_Backup::why_not(), 'BackWPup' ) ) );
	goes_weekly();
	$GLOBALS['options'][ GuardNgin_Clean::KEEP ] = time();
	same( 'weekly: ManageWP stays, so nobody touches the schedule', false, isset( goes_points()['updates-goes-weekly'] ) );

	// It breaks off in the middle.
	goes_weekly();
	$GLOBALS['updraftplus']->broken = true;
	$r                              = GuardNgin_Goes_Backup::set( true );
	same( 'weekly: UpdraftPlus stops with an error, and it says so', array( false, true ), array( $r['ok'], false !== strpos( $r['message'], 'Something is wrong' ) ) );
	goes_weekly();
	$old = array( 'updraft_retain' => '2', 'updraft_retain_db' => '2', 'updraft_interval' => 'monthly', 'updraft_interval_database' => 'monthly' );
	$new = array( 'updraft_retain' => '4', 'updraft_retain_db' => '4', 'updraft_interval' => 'fortnightly', 'updraft_interval_database' => 'fortnightly' );
	update_option( 'updraft_retain', '4' );
	$r = GuardNgin_Goes_Backup::finish( $old, $new );
	same( 'weekly: killed after the first number, and a later request ends it', array( true, array( 'fortnightly', 'fortnightly', '4', '4' ) ), array( $r['ok'], goes_schedule() ) );
	goes_weekly();
	update_option( 'updraft_retain', '7' );
	$r = GuardNgin_Goes_Backup::finish( $old, $new );
	same( 'weekly: killed, and a person chose another number meanwhile. That one stays', array( true, array( 'fortnightly', 'fortnightly', '7', '4' ) ), array( $r['ok'], goes_schedule() ) );
	goes_weekly();
	update_option( 'updraft_retain', '4' );
	$r = GuardNgin_Goes_Backup::finish( $old, $new, true );
	same( 'weekly: killed again and again, so the old settings come back', array( false, array( 'monthly', 'monthly', '2', '2' ) ), array( $r['ok'], goes_schedule() ) );
	goes_end();
} );

group( 'goes: ManageWP', static function () {
	$weekly = array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly' );
	$is     = static function () {
		$i = GuardNgin_Clean_Look::managewp()[0];
		return array( $i['status'], $i['fix'] );
	};
	$stays = array( false, true, true, true );
	$start = static function ( $auto ) {
		$r = GuardNgin_Clean::start( 'managewp', $auto );
		return array( $r['ok'], is_file( WP_PLUGIN_DIR . '/worker/init.php' ), is_file( WPMU_PLUGIN_DIR . '/0-worker.php' ), in_array( 'worker/init.php', get_option( 'active_plugins' ), true ) );
	};
	goes_weekly();
	goes_backup();
	same( 'ManageWP: a fresh backup, but none every week', array( array( 'ask', '' ), $stays, $stays ), array( $is(), $start( true ), $start( false ) ) );
	goes_weekly( $weekly );
	same( 'ManageWP: every week, but no backup yet', array( array( 'ask', '' ), $stays, $stays ), array( $is(), $start( true ), $start( false ) ) );
	goes_backup();
	$GLOBALS['options']['updraft_backup_history'] = array( time() - 9 * DAY_IN_SECONDS => current( $GLOBALS['options']['updraft_backup_history'] ) );
	same( 'ManageWP: the backup is too old', array( array( 'ask', '' ), $stays ), array( $is(), $start( true ) ) );
	goes_weekly( $weekly );
	goes_backup();
	$GLOBALS['options']['active_plugins'] = array( 'guardngin/guardngin.php', 'worker/init.php' );
	same( 'ManageWP: UpdraftPlus is off', array( array( 'ask', '' ), $stays ), array( $is(), $start( true ) ) );

	goes_weekly( $weekly );
	goes_backup();
	$GLOBALS['options'][ GuardNgin_Clean::KEEP ] = time();
	same( 'ManageWP: a person keeps it, for ever', array( array( 'info', '' ), $stays ), array( $is(), $start( true ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Clean::KEEP ] );
	GuardNgin_Settings::save( array( 'ignored' => array( 'house-managewp' ) ) );
	same( 'ManageWP: a person ignores the point', $stays, $start( true ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	$GLOBALS['stub_multisite'] = true;
	same( 'ManageWP: a network', $stays, $start( true ) );
	$GLOBALS['stub_multisite'] = false;
	goes_hour( false );
	same( 'ManageWP: everything is ready, so it goes, by day too', array( 'fix', 'clean-managewp' ), $is() );
	GuardNgin_Runner::$timed = false;
	same( 'ManageWP: a person checks. That person can do it now', array( 'ask', 'clean-managewp' ), $is() );
	goes_hour( true );
	clean_broken();
	same( 'ManageWP: the website breaks off already before', $stays, $start( true ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html>Hello</html>' );
	};
	// beside: its own folder can have the proof too.
	file_put_contents( WP_PLUGIN_DIR . '/worker/php.ini', "disable_functions = none\n" );
	$r = GuardNgin_Clean::start( 'managewp', true );
	same( 'ManageWP: not with such a php.ini in its folder', array( false, true, true ), array( $r['ok'], false !== strpos( $r['message'], 'can be a sign of a break-in' ), is_dir( WP_PLUGIN_DIR . '/worker' ) ) );
	unlink( WP_PLUGIN_DIR . '/worker/php.ini' );
	$r = GuardNgin_Clean::start( 'managewp', true );
	goes_on();
	same( 'ManageWP: plugin, loader, settings and keys are gone', array( true, false, false, false, false, false ), array( $r['ok'], is_dir( WP_PLUGIN_DIR . '/worker' ), is_file( WPMU_PLUGIN_DIR . '/0-worker.php' ), in_array( 'worker/init.php', get_option( 'active_plugins' ), true ), isset( $GLOBALS['options']['_worker_public_key'] ), isset( $GLOBALS['options']['user_hit_count'] ) ) );
	$all = '';
	foreach ( $GLOBALS['wpdb']->copies as $row ) {
		$all .= (string) @gzuncompress( $row['data'] );
	}
	same( 'ManageWP: no key is in the copy', false, strpos( $all, 'a key' ) );

	// Every website: nobody is asked, and a person can keep it.
	$point = static function () {
		$i = GuardNgin_Clean_Look::managewp()[0];
		return array( $i['status'], $i['title'], $i['fix'], isset( $i['fixes'] ) ? $i['fixes'] : array() );
	};
	$waits = array( 'ask', 'ManageWP goes by itself, but not yet', '', array( 'managewp-keep' ) );
	goes_weekly();
	goes_backup();
	$say = GuardNgin_Clean_Look::managewp()[0]['detail'];
	same( 'ManageWP, a new website: nobody marked it, and it goes by itself. First the schedule, and nothing goes before it', array( $waits, 'fix', $stays ), array( $point(), goes_points()['updates-goes-weekly'], $start( true ) ) );
	same( 'ManageWP, a new website: and the reason stands in one sentence', array( true, false ), array( false !== strpos( $say, 'It waits, because ' ), strpos( $say, 'Nothing was deleted' ) ) );
	same( 'ManageWP, a new website: a click does not go before the backup either', $stays, $start( false ) );
	GuardNgin_Fixes::apply( 'managewp-keep', 'somebody' );
	same( 'ManageWP, a new website: somebody keeps it, so nobody touches the schedule', array( 'info', $stays, false ), array( $point()[0], $start( true ), isset( goes_points()['updates-goes-weekly'] ) ) );
	$log = GuardNgin_Fixes::log();
	$r   = GuardNgin_Fixes::undo( end( $log )['key'] );
	same( 'ManageWP, a new website: Undo of that says that it goes again', array( true, 'GuardNgin removes ManageWP by itself again, after a fresh complete backup.', $waits ), array( $r['ok'], $r['message'], $point() ) );
	goes_weekly( $weekly );
	goes_backup();
	same( 'ManageWP, a new website: everything is ready, so it goes at night', array( 'fix', true ), array( $point()[0], $start( true )[0] ) );
	goes_weekly( $weekly );
	goes_backup();
	GuardNgin_Settings::save( array( 'ignored' => array( 'house-managewp' ) ) );
	same( 'ManageWP: somebody ignores the point, so only a click does it', array( $stays, 'clean-managewp', true ), array( $start( true ), $point()[2], $start( false )[0] ) );
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	goes_end();
} );

/**
 * A look of the watch, as the check "Hacked" has it: what somebody did past WordPress.
 *
 * @param bool $new The first look: from now on it is compared with this.
 * @return string[]
 */
function goes_watch( $new = false ) {
	$read = static function ( $what, ...$with ) {
		$m = new ReflectionMethod( 'GuardNgin_Watch', $what );
		PHP_VERSION_ID < 80100 && $m->setAccessible( true );
		return $m->invoke( null, ...$with );
	};
	if ( $new ) {
		delete_option( GuardNgin_Watch::OPTION );
		delete_option( GuardNgin_Watch::NOTES );
		array_map( 'unlink', (array) glob( WP_CONTENT_DIR . '/guardngin/proof-*' ) );
	}
	$results = get_option( 'guardngin_results' );
	if ( $new ) {
		unset( $GLOBALS['options']['guardngin_results']['hacked'] ); // Nobody has looked before.
	}
	$open = GuardNgin_Watch::compare( array(
		'active'  => array_fill_keys( get_option( 'active_plugins' ), 1 ),
		'plugins' => $read( 'names', WP_PLUGIN_DIR ),
		'mu'      => is_dir( WPMU_PLUGIN_DIR ) ? $read( 'sums', $read( 'names', WPMU_PLUGIN_DIR ), WPMU_PLUGIN_DIR ) : array(),
	) )['open'];
	$GLOBALS['options']['guardngin_results'] = $results;
	$out                                     = array();
	foreach ( $open as $o ) {
		$out[] = $o['id'] . ' ' . $o['key'];
	}
	sort( $out );
	return $out;
}

/** Undo of the last job, only its first request. */
function goes_undo_once( $slug ) {
	$keys = array_keys( GuardNgin_Clean::jobs() );
	GuardNgin_Clean::undo( array( 'fix' => 'clean-' . $slug, 'key' => 'k', 'new' => array( 'job' => end( $keys ) ) ) );
}

/** Somebody writes a file. */
function goes_put( $file, $text ) {
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0755, true );
	file_put_contents( $file, $text );
}

// fix undo-watch: what GuardNgin puts back is no sign of a break-in. What somebody else does in the same minute is one.
group( 'goes: the watch knows what comes back', static function () {
	$manager = 'wp-file-manager/file_folder_manager.php';
	$sites   = array(
		'off'      => array( GOES_OFF, array() ),
		'one file' => array( GuardNgin_Goes::slug( 'plugin', 'hello.php' ), array( array( 'hello.php' => 'Hello' ) ) ),
		'on'       => array( 'wp-file-manager', array( array( $manager => 'WP File Manager' ), array(), array( $manager ) ) ),
		'theme'    => array( 'theme-old-look', array() ),
		'managewp' => array( 'managewp', null ),
	);
	$site = static function ( $name ) use ( $sites ) {
		if ( null === $sites[ $name ][1] ) {
			goes_weekly( array( 'updraft_interval' => 'weekly', 'updraft_interval_database' => 'weekly' ) );
			goes_backup();
		} else {
			goes_ready( ...$sites[ $name ][1] );
		}
		goes_watch( true );
		return $sites[ $name ][0];
	};
	// Somebody else, at the same time as GuardNgin.
	$ftp = static function () {
		goes_put( WP_PLUGIN_DIR . '/evil/evil.php', '<?php // Evil.' );
		goes_put( WPMU_PLUGIN_DIR . '/evil.php', '<?php // Evil.' );
		$GLOBALS['options']['active_plugins'][] = 'evil/evil.php';
	};
	$evil = array( 'watch-file-mu evil.php', 'watch-plugin-installed evil', 'watch-plugin-on evil/evil.php' );
	$here = static function () {
		clearstatcache();
		$on = get_option( 'active_plugins' );
		sort( $on );
		return array( goes_files( 'plugins' ), goes_files( 'themes' ), is_dir( WPMU_PLUGIN_DIR ) ? goes_files( 'mu-plugins' ) : array(), $on );
	};
	foreach ( array_keys( $sites ) as $name ) {
		$slug = $site( $name );
		$all  = $here();
		$r    = GuardNgin_Clean::start( $slug, true );
		goes_on();
		same( "watch: $name, it is gone, and nothing is reported", array( true, false, array() ), array( $r['ok'], $here() === $all, goes_watch() ) );
		$r = goes_undo( $slug );
		same( "watch: $name, Undo", array( true, true, array() ), array( $r['ok'], $here() === $all, goes_watch() ) );
		same( "watch: $name, and the next look too", array(), goes_watch() );

		// Undo at once, before anybody has looked.
		$slug = $site( $name );
		$all  = $here();
		GuardNgin_Clean::start( $slug, true );
		goes_on();
		goes_undo( $slug );
		same( "watch: $name, Undo before the next look", array( true, array() ), array( $here() === $all, goes_watch() ) );

		// Somebody else in the same minute.
		$slug = $site( $name );
		$all  = $here();
		GuardNgin_Clean::start( $slug, true );
		goes_on();
		goes_watch();
		clean_at( 'folders swapped', $ftp );
		goes_undo( $slug );
		same( "watch: $name, Undo, and somebody else puts a plugin there by FTP", $evil, goes_watch() );

		// The clean-up stops in the middle, somebody looks, and then it goes back: the pages do not open any more.
		foreach ( 'theme' === $name ? array( 'folder away', 'test' ) : array( 'off', 'folder away', 'test' ) as $place ) {
			$slug = $site( $name );
			$all  = $here();
			clean_kill( $place );
			GuardNgin_Clean::start( $slug, true );
			$mid = goes_watch();
			clean_broken();
			$at = $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ];
			goes_on();
			same( "watch: $name, killed at '$place', a look, and it goes back", array( true, array(), true, array() ), array( isset( $at['step'] ), $mid, $here() === $all, goes_watch() ) );
		}
		// Undo is killed, somebody looks, and it goes on.
		foreach ( array( 'swap', 'swapped', 'folders swapped', 'light swapped' ) as $place ) {
			$slug = $site( $name );
			$all  = $here();
			GuardNgin_Clean::start( $slug, true );
			goes_on();
			goes_watch();
			clean_kill( $place );
			$keys = array_keys( GuardNgin_Clean::jobs() );
			GuardNgin_Clean::undo( array( 'fix' => 'clean-' . $slug, 'key' => 'k', 'new' => array( 'job' => end( $keys ) ) ) );
			$mid = goes_watch();
			goes_on();
			same( "watch: $name, Undo killed at '$place', a look, and it goes on", array( array(), true, array() ), array( $mid, $here() === $all, goes_watch() ) );
		}
	}

	// Somebody puts a folder with the same name there, right before GuardNgin does.
	$slug = $site( 'off' );
	GuardNgin_Clean::start( $slug, true );
	goes_watch();
	clean_at( 'swapped', static function () {
		goes_put( WP_PLUGIN_DIR . '/old-slider/evil.php', '<?php // Evil.' );
	} );
	goes_undo( $slug );
	same( 'watch: a folder of somebody else with the same name is reported, and stays', array( array( 'watch-plugin-installed old-slider' ), array( '/evil.php' ) ), array( goes_watch(), array_keys( goes_files( 'plugins/old-slider' ) ) ) );

	// The loader of ManageWP in mu-plugins: only the one that the watch has seen may come back.
	$loader = WPMU_PLUGIN_DIR . '/0-worker.php';
	$slug   = $site( 'managewp' );
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_watch();
	goes_undo( $slug );
	file_put_contents( $loader, '<?php // Loader. And evil.' );
	same( 'watch: the loader is changed after it came back', array( 'watch-file-mu 0-worker.php' ), goes_watch() );
	$slug = $site( 'managewp' );
	file_put_contents( $loader, '<?php // Loader. And evil.' );
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_undo( $slug );
	same( 'watch: the loader was changed before it went, and nobody had looked', array( 'watch-file-mu 0-worker.php' ), goes_watch() );

	// Somebody who can write in the database changes the job.
	$change = static function ( $do ) {
		foreach ( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] as $key => $job ) {
			$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ] = $do( $job );
		}
	};
	// Version 1.5.11 deleted it: its job has no seals, and does not know how the picture had the loader.
	$old = static function ( $job ) {
		unset( $job['seals'] );
		foreach ( $job['things'] as $n => $t ) {
			unset( $job['things'][ $n ]['seal'], $job['things'][ $n ]['sum'] );
		}
		return $job;
	};
	$worker = array( 'watch-plugin-installed worker', 'watch-plugin-on worker/init.php' );
	// What ManageWP really writes there.
	preg_match( "~<<<'PHP'\n(.*?)\nPHP;~s", file_get_contents( __DIR__ . '/test-gaps.php' ), $real );
	$all = array_merge( array( 'watch-file-mu 0-worker.php' ), $worker );
	foreach ( array( '' => time() < gmmktime( 0, 0, 0, 2, 15, 2027 ) ? $worker : $all /* No such copies any more, see NO_SEALS. */, ' And evil.' => $all ) as $more => $says ) {
		$slug = $site( 'managewp' );
		file_put_contents( $loader, $real[1] );
		goes_watch( true );
		GuardNgin_Clean::start( $slug, true );
		goes_on();
		goes_watch();
		$change( $old );
		$r = goes_undo( $slug );
		'' === $more || file_put_contents( $loader, $more, FILE_APPEND );
		same( 'watch: a job of 1.5.11, Undo' . ( '' === $more ? ': only the loader has no seal and is known' : ', and then somebody changes the loader' ), array( true, true, $says ), array( $r['ok'], is_file( $loader ), goes_watch() ) );
	}
	$slug = $site( 'managewp' );
	file_put_contents( $loader, $real[1] . '@include "x";' );
	goes_watch( true );
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_watch();
	$change( $old );
	goes_undo( $slug );
	same( 'watch: a job of 1.5.11, and the loader in the copy has one line more', array_merge( array( 'watch-file-mu 0-worker.php' ), $worker ), goes_watch() );
	file_put_contents( $loader, $real[1] );
	$is  = new ReflectionMethod( 'GuardNgin_Clean', 'is_known' );
	PHP_VERSION_ID < 80100 && $is->setAccessible( true );
	$end = static function ( $now ) use ( $is, $loader ) {
		return $is->invoke( null, array( 'key' => 'c1', 'worker' => true ), array( 'name' => $loader ), $loader, $now );
	};
	same( 'watch: a job of 1.5.11, until its copies are gone', array( true, false ), array( $end( gmmktime( 0, 0, 0, 2, 14, 2027 ) ), $end( gmmktime( 0, 0, 0, 2, 15, 2027 ) ) ) );
	$slug = $site( 'off' );
	GuardNgin_Clean::start( $slug, true );
	goes_watch();
	$change( $old );
	$change( static function ( $job ) {
		return array( 'worker' => true ) + $job;
	} );
	goes_undo( $slug );
	same( 'watch: a job without seals says that it is ManageWP', array( 'watch-plugin-installed old-slider' ), goes_watch() );

	// Each field that says what comes back. Undo does it, and the watch reports it.
	$evil = static function () {
		goes_put( WP_PLUGIN_DIR . '/evil/evil.php', "<?php\n/*\nPlugin Name: Evil\n*/\n" );
	};
	$slug = $site( 'off' );
	GuardNgin_Clean::start( $slug, true );
	goes_watch();
	$change( static function ( $job ) {
		foreach ( $job['things'] as $n => $t ) {
			if ( isset( $t['unit'] ) ) {
				$job['things'][ $n ] = array( 'unit' => 'evil', 'name' => WP_PLUGIN_DIR . '/evil' ) + $t;
			}
		}
		return $job;
	} );
	goes_undo( $slug );
	same( 'watch: the name in the job was changed', array( true, array( 'watch-plugin-installed evil' ) ), array( is_dir( WP_PLUGIN_DIR . '/evil' ), goes_watch() ) );

	$slug = $site( 'managewp' );
	file_put_contents( $loader, '<?php // Loader. And evil.' );
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_watch();
	$change( static function ( $job ) use ( $loader ) {
		foreach ( $job['things'] as $n => $t ) {
			if ( isset( $t['sum'] ) ) {
				$job['things'][ $n ]['sum'] = md5( '<?php // Loader. And evil.' );
			}
		}
		return $job;
	} );
	goes_undo( $slug );
	same( 'watch: the sum in the job was changed', array( 'watch-file-mu 0-worker.php' ), goes_watch() );

	$slug = $site( 'on' );
	$evil();
	goes_watch( true );
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_watch();
	$change( static function ( $job ) {
		$job['on'][]      = 'evil/evil.php';
		$job['plugins'][] = 'evil/evil.php';
		return $job;
	} );
	goes_undo( $slug );
	same( 'watch: "on" in the job was changed', array( true, array( 'watch-plugin-on evil/evil.php' ) ), array( in_array( 'evil/evil.php', get_option( 'active_plugins' ), true ), goes_watch() ) );

	// "plugins", before they are switched off. That the plugin is off is no sign of a break-in, so the note itself is looked at.
	$slug = $site( 'on' );
	$evil();
	$GLOBALS['options']['active_plugins'][] = 'evil/evil.php';
	goes_watch( true );
	clean_kill( 'copied' );
	GuardNgin_Clean::start( $slug, true );
	$change( static function ( $job ) {
		$job['on'][]      = 'evil/evil.php';
		$job['plugins'][] = 'evil/evil.php';
		return $job;
	} );
	clean_kill( 'folder away' );
	GuardNgin_Clean::go();
	$notes = get_option( GuardNgin_Watch::NOTES )['list'];
	same( 'watch: "plugins" in the job was changed', array( false, true, false ), array( in_array( 'evil/evil.php', get_option( 'active_plugins' ), true ), array_key_exists( 'active:' . $manager, $notes ), array_key_exists( 'active:evil/evil.php', $notes ) ) );
	clean_at( '', static function () {} );

	// The seals of another job.
	$slug = $site( 'off' );
	GuardNgin_Clean::start( $slug, true );
	goes_watch();
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array_combine( array( 'c7654321' ), $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	$is = new ReflectionMethod( 'GuardNgin_Clean', 'is_known' );
	PHP_VERSION_ID < 80100 && $is->setAccessible( true );
	$job = reset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	same( 'watch: a seal of one job does not fit another one', false, $is->invoke( null, array( 'key' => 'c7654321' ) + $job, $job['things'][0], '' ) );

	// PHP is killed after the watch has heard of it, and before it is there.
	foreach ( array( 'off' => 'old-slider', 'on' => 'wp-file-manager' ) as $name => $dir ) {
		foreach ( array( 'the next request has begun' => true, 'at once' => false ) as $when => $next ) {
			$slug = $site( $name );
			GuardNgin_Clean::start( $slug, true );
			goes_on();
			goes_watch();
			clean_kill( 'said' );
			goes_undo_once( $slug );
			$none = is_dir( WP_PLUGIN_DIR . '/' . $dir );
			if ( $next ) {
				clean_kill( 'swap' );
				GuardNgin_Clean::go();
			}
			goes_put( WP_PLUGIN_DIR . "/$dir/evil.php", '<?php // Evil.' );
			if ( ! $next ) {
				clean_kill( 'swap' );
				GuardNgin_Clean::go();
			}
			same( "watch: $name, killed before it is there, $when somebody puts a folder there", array( false, array( "watch-plugin-installed $dir" ) ), array( $none, goes_watch() ) );
		}
	}
	$slug = $site( 'on' );
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_watch();
	clean_kill( 'said on' );
	goes_undo_once( $slug );
	clean_kill( 'swap' );
	GuardNgin_Clean::go();
	$GLOBALS['options']['active_plugins'][] = $manager;
	same( 'watch: killed before it is on, and somebody else switches it on', array( 'watch-plugin-on ' . $manager ), goes_watch() );
	$slug = $site( 'on' );
	$all  = $here();
	GuardNgin_Clean::start( $slug, true );
	goes_on();
	goes_watch();
	foreach ( array( 'said', 'said on' ) as $place ) {
		clean_kill( $place );
		'said' === $place ? goes_undo_once( $slug ) : GuardNgin_Clean::go();
	}
	goes_on();
	same( 'watch: killed at both places, and then it comes to its end', array( true, array() ), array( $here() === $all, goes_watch() ) );

	// A file inside the plugin: the check of the files finds it, whatever the watch knows.
	$slug = $site( 'off' );
	$sums = array();
	foreach ( array( 'old-slider.php', 'inc/slide.php', 'slide.png' ) as $file ) {
		$sums[ $file ] = array( 'md5' => md5_file( WP_PLUGIN_DIR . '/old-slider/' . $file ) );
	}
	$http            = isset( $GLOBALS['http'] ) ? $GLOBALS['http'] : array();
	$GLOBALS['http'] = array( 'https://downloads.wordpress.org/plugin-checksums/old-slider/1.2.json' => array( 200, '', json_encode( array( 'files' => $sums ) ) ) );
	$files           = static function () {
		$server            = $GLOBALS['server'];
		$GLOBALS['server'] = null; // wordpress.org answers, not the website.
		$out               = array();
		foreach ( array( 'GuardNgin_Check_Files', 'plugins' )( new GuardNgin_Job() ) as $i ) {
			if ( false !== strpos( $i['title'] . $i['detail'], 'inc/slide.php' ) ) {
				$out[] = $i['id'];
			}
		}
		$GLOBALS['server'] = $server;
		return $out;
	};
	GuardNgin_Clean::start( $slug, true );
	goes_undo( $slug );
	$good = $files();
	file_put_contents( WP_PLUGIN_DIR . '/old-slider/inc/slide.php', '<?php // Evil.' );
	same( 'watch: a file is changed inside the plugin that came back', array( array(), array( 'files-plugins' ) ), array( $good, $files() ) );
	$GLOBALS['http'] = $http;

	// The old Redirection is switched on and off with the hooks of WordPress, so the watch hears it.
	foreach ( array( 'activated_plugin' => 'plugin_on', 'deactivated_plugin' => 'plugin_off' ) as $hook => $do ) {
		same( "watch: Redirection, $hook", true, (bool) preg_match( "~add_action\( '$hook', .{0,60}'$do'~", file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-watch.php' ) ) );
	}
	$move = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-redirect-move.php' );
	same( 'watch: and nothing of it is done in silence', array( array( 'activate_plugin( self::PLUGIN )' ), array( 'deactivate_plugins( self::PLUGIN )' ) ), array( preg_match_all( '~(?<!de)activate_plugin\([^;]*?\)(?=;)~', $move, $m ) ? $m[0] : array(), preg_match_all( '~deactivate_plugins\([^;]*?\)(?=;)~', $move, $m ) ? $m[0] : array() ) );
	goes_end();
} );

group( 'goes: words', static function () {
	goes_ready( array( 'wp-file-manager/file_folder_manager.php' => 'WP File Manager' ) );
	$all = GuardNgin_Fixes::all();
	$no  = array();
	foreach ( array( 'clean-' . GOES_OFF, 'clean-theme-old-look', 'clean-wp-file-manager', 'goes-keep-plugins', 'goes-keep-managers', 'goes-keep-unneeded', 'goes-keep-themes', 'goes-keep-' . GOES_OFF, 'weekly-backup', 'backup-new' ) as $fix ) {
		if ( empty( $all[ $fix ]['title'] ) ) {
			$no[] = $fix;
		}
	}
	same( 'words: each one is a fix with a title', array(), $no );
	same( 'words: a button says what goes', array( 'Delete the plugin Old Slider', 'Delete the theme Old Look', 'Delete the plugin WP File Manager' ), array( $all[ 'clean-' . GOES_OFF ]['title'], $all['clean-theme-old-look']['title'], $all['clean-wp-file-manager']['title'] ) );
	same( 'words: "Keep" is never done by itself', array(), array_filter( $all, static function ( $fix, $id ) {
		return 0 === strpos( $id, 'goes-keep-' ) && $fix['auto'];
	}, ARRAY_FILTER_USE_BOTH ) );
	$text = wp_json_encode( GuardNgin_Goes::items() );
	same( 'words: no dash that nobody can type, and no "our"', array( 0, 0 ), array( preg_match( '~\\\\u2014|\\\\u2013~', $text ), preg_match( '~\bour\b~i', $text ) ) );
	goes_end();
} );
