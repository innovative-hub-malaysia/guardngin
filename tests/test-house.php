<?php
/**
 * Tests: tables of plugins that are gone, and automatic fixes right after the check of one card.
 *
 * @package GuardNgin
 */

/** A database with some tables. */
class House_Db extends Fake_Db {
	public $base_prefix = 'ab_';
	public $tables      = array(); // Name => rows, -1 = cannot be read.
	public $expired     = 0;
	public function get_col( $q ) {
		return is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLES' ) ? array_keys( $this->tables ) : array();
	}
	public function get_var( $q ) {
		$this->last_error = '';
		if ( is_string( $q ) && preg_match( '~^SELECT 1 FROM `([^`]+)` LIMIT 1$~', $q, $m ) ) {
			$this->last_error = $this->tables[ $m[1] ] < 0 ? 'crashed' : '';
			return $this->tables[ $m[1] ] > 0 ? '1' : null;
		}
		if ( is_array( $q ) && false !== strpos( $q[0], '_transient' ) || is_array( $q ) && 3 === count( $q[1] ) ) {
			return $this->expired;
		}
		return is_array( $q ) ? parent::get_var( $q ) : null;
	}
}
if ( ! function_exists( 'delete_expired_transients' ) ) {
	function delete_expired_transients() {
		if ( ! empty( $GLOBALS['stuck_transients'] ) ) {
			throw new RuntimeException( 'the database said no' );
		}
		$GLOBALS['wpdb']->expired = 0;
	}
	function check_ajax_referer() {
		return true;
	}
	/** The end of an answer to the page. */
	class Answer extends Exception {
		public $data;
		public $ok;
		public function __construct( $ok, $data ) {
			parent::__construct( 'answer' );
			$this->ok   = $ok;
			$this->data = $data;
		}
	}
	function wp_send_json_success( $data = null ) {
		throw new Answer( true, $data );
	}
	function wp_send_json_error( $data = null, $code = 0 ) {
		throw new Answer( false, $data );
	}
}
require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';

/**
 * A website with files.
 *
 * @param array $files  Path in wp-content => content.
 * @param array $tables Name => rows.
 */
function house( $files, $tables ) {
	wipe( WP_PLUGIN_DIR );
	wipe( WPMU_PLUGIN_DIR );
	wipe( WP_CONTENT_DIR . '/themes' );
	mkdir( WP_PLUGIN_DIR, 0777, true );
	foreach ( $files as $file => $text ) {
		$file = WP_CONTENT_DIR . '/' . $file;
		is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
		file_put_contents( $file, $text );
	}
	$GLOBALS['wpdb']         = new House_Db();
	$GLOBALS['wpdb']->tables = $tables;
}

/** The points about tables: id => title and detail. In as many pieces as it needs. */
function tables() {
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 200; $n++ ) {
		$out = GuardNgin_Check_Housekeeping::gone_tables( $job );
		if ( null !== $out ) {
			$list = array();
			foreach ( $out as $i ) {
				$list[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ' | ' . $i['detail'];
			}
			$GLOBALS['pieces'] = $n + 1;
			return $list;
		}
	}
	return array( 'never ends' );
}

group( 'tables: who uses them', static function () {
	$gone = static function ( $table, $plugins ) {
		$r = GuardNgin_Check_Housekeeping::old_tables( array( $table ), 'ab_', $plugins );
		return $r['data'] ? 'data' : ( $r['rest'] ? 'rest' : '' );
	};
	foreach ( array( 'wp-optimize', 'wp-optimize-premium', 'all-in-one-wp-security-and-firewall', 'all-in-one-wp-security-and-firewall-premium', 'stops-core-theme-and-plugin-updates' ) as $plugin ) {
		same( "tables: tasks of $plugin", array( '', '' ), array( $gone( 'ab_tm_tasks', array( $plugin ) ), $gone( 'ab_tm_taskmeta', array( $plugin ) ) ) );
	}
	same( 'tables: tasks of nobody', 'rest', $gone( 'ab_tm_tasks', array( 'akismet' ) ) );
	foreach ( array(
		array( 'yoast_indexable', 'wordpress-seo-premium' ),
		array( 'smush_dir_images', 'wp-smush-pro' ),
		array( 'defender_lockout', 'wp-defender' ),
		array( 'wpfm_backup', 'wp-file-manager-pro' ),
		array( 'wfls_settings', 'wordfence-login-security' ),
		array( 'aiowps_audit_log', 'all-in-one-wp-security-and-firewall-premium' ),
	) as $row ) {
		same( "tables: $row[0] of $row[1]", '', $gone( 'ab_' . $row[0], array( $row[1] ) ) );
	}
	// The same start, another plugin: WordPress File Upload, wpDiscuz, somebody else.
	foreach ( array( 'wfu_log', 'wfu_userdata', 'wc_users_voted', 'wc_comments_subscription', 'wpr_something', 'tm_taskforce' ) as $name ) {
		same( "tables: $name is not known", '', $gone( 'ab_' . $name, array() ) );
	}
	// Old versions of Wordfence wrote large letters.
	same( 'tables: large letters', array( 'rest', 'rest', 'data' ), array( $gone( 'ab_wfConfig', array() ), $gone( 'ab_wfls_2fa_secrets', array( 'wordfence-old' ) ), $gone( 'ab_wc_orders', array() ) ) );
} );

group( 'tables: the files are asked', static function () {
	$all = array( 'ab_posts' => 5, 'ab_tm_tasks' => 3, 'ab_wfconfig' => 0, 'ab_wfhits' => -1, 'ab_gf_entry' => 2 );
	house( array( 'plugins/hello/hello.php' => '<?php // Nothing.' ), $all );
	$say = tables();
	same( 'files: nobody names them', array( 'house-client-tables', 'house-old-tables' ), array_keys( $say ) );
	same( 'files: which', array( 1, 1 ), array( preg_match( '~^ask Tables with visitor data of a plugin that is gone: 1 \| ab_gf_entry\. ~', $say['house-client-tables'] ), preg_match( '~^ask Tables of plugins that are gone: 3 \| ab_tm_tasks, ab_wfconfig \(no rows\), ab_wfhits\. ~', $say['house-old-tables'] ) ) );

	foreach ( array( 'plugins/renamed-plugin/src/deep/a.php', 'plugins/one-file.php', 'mu-plugins/loader.php', 'mu-plugins/more/a.php', 'themes/child/functions.php', 'db.php', 'plugins/renamed/a.inc' ) as $file ) {
		house( array( $file => '<?php $wpdb->query( "SELECT * FROM {$wpdb->base_prefix}TM_Tasks" );' ), $all );
		$say = tables();
		same( "files: named in $file", array( false, 1 ), array( strpos( $say['house-old-tables'], 'tm_tasks' ), preg_match( '~: 2 \|~', $say['house-old-tables'] ) ) );
		is_file( WP_CONTENT_DIR . '/db.php' ) && unlink( WP_CONTENT_DIR . '/db.php' );
	}
	house( array( 'plugins/x/a.php' => 'tm_tasks wfconfig wfhits gf_entry', 'plugins/x/readme.txt' => '' ), $all );
	same( 'files: all are in use', array(), tables() );
	house( array( 'plugins/x/readme.txt' => 'tm_tasks', 'plugins/x/a.js' => 'tm_tasks' ), array( 'ab_tm_tasks' => 1 ) );
	same( 'files: other files do not count', array( 'house-old-tables' ), array_keys( tables() ) );
	// Yoast puts some names together from pieces.
	house( array( 'plugins/my-seo/a.php' => '<?php namespace Yoast\WP\SEO; use Yoast\WP\Lib\Model;' ), array( 'ab_yoast_indexable_hierarchy' => 1, 'ab_yoast_primary_term' => 1 ) );
	same( 'files: Yoast in another folder', array(), tables() );
	house( array(), array( 'ab_posts' => 1, 'ab_options' => 1 ) );
	same( 'files: no table to ask about', array(), tables() );
	house( array( 'plugins/wp-optimize/a.php' => '' ), array( 'ab_tm_tasks' => 1 ) );
	same( 'files: the plugin is there', array(), tables() );
} );

group( 'tables: own folder', static function () {
	// The list itself names every table. A second copy of GuardNgin beside it is another plugin: then we say nothing.
	house( array(), array( 'ab_tm_tasks' => 1 ) );
	symlink( rtrim( GUARDNGIN_DIR, '/' ), WP_PLUGIN_DIR . '/guardngin' );
	same( 'own: left out, also behind a link', array( 'house-old-tables' ), array_keys( tables() ) );
	unlink( WP_PLUGIN_DIR . '/guardngin' );
} );

group( 'tables: not all was read', static function () {
	$files = array();
	for ( $n = 0; $n < 6; $n++ ) {
		$files[ "plugins/p$n/a.php" ] = '<?php';
	}
	$files['plugins/p5/a.php'] = 'tm_tasks';
	house( $files, array( 'ab_tm_tasks' => 1, 'ab_wfconfig' => 1 ) );
	GuardNgin_Job::clock( 0 );
	$job   = new GuardNgin_Job();
	$first = GuardNgin_Check_Housekeeping::gone_tables( $job );
	$say   = tables();
	GuardNgin_Job::clock( null );
	same( 'half: nothing is said before the end', null, $first );
	same( 'half: goes on, and forgets nothing', array( true, 1 ), array( $GLOBALS['pieces'] > 5, preg_match( '~: 1 \| ab_wfconfig\.~', $say['house-old-tables'] ) ) );

	house( array( 'plugins/x/a.php' => '<?php' ), array( 'ab_tm_tasks' => 1 ) );
	$calm = array( 'house-tables-unread' => 'info Tables that may be of a plugin that is gone: 1 | ab_tm_tasks. Not all files of the plugins and themes could be read, so it is not known whether something still uses them. Leave them.' );
	if ( function_exists( 'posix_geteuid' ) && posix_geteuid() ) {
		chmod( WP_PLUGIN_DIR . '/x/a.php', 0 );
		same( 'unread: a file', $calm, tables() );
		chmod( WP_PLUGIN_DIR . '/x/a.php', 0644 );
		chmod( WP_PLUGIN_DIR . '/x', 0 );
		same( 'unread: a folder', $calm, tables() );
		chmod( WP_PLUGIN_DIR . '/x', 0755 );
	}
	mkdir( ABSPATH . 'elsewhere' );
	symlink( ABSPATH . 'elsewhere', WP_PLUGIN_DIR . '/linked' );
	same( 'unread: a folder behind a link', $calm, tables() );
	unlink( WP_PLUGIN_DIR . '/linked' );
	rmdir( ABSPATH . 'elsewhere' );
	wipe( WP_PLUGIN_DIR );
	same( 'unread: no folder for plugins', $calm, tables() );
	mkdir( WP_PLUGIN_DIR );
	same( 'step: part of the module, and only there', array( true, 1 ), array( in_array( 'gone_tables', GuardNgin_Check_Housekeeping::steps(), true ), substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/checks/housekeeping.php' ), 'self::old_tables(' ) ) );
} );

group( 'tables: the wrong point of 1.2 goes at the update', static function () {
	$t = 'GuardNgin_Tools';
	update_option( 'guardngin_results', array( 'housekeeping' => array( 'time' => 5, 'seconds' => 1, 'items' => array( $t::item( 'house-old-tables', 'ask', 'x' ), $t::item( 'house-rows', 'ok', 'y' ), $t::item( 'house-client-tables', 'ask', 'z' ) ) ), 'php' => array( 'time' => 5, 'seconds' => 1, 'items' => array( $t::item( 'php-version', 'ok', 'p' ) ) ) ) );
	GuardNgin_Schedule::forget_tables();
	$all = get_option( 'guardngin_results' );
	same( 'update: only these points', array( array( 'house-rows' ), 5, array( 'php-version' ) ), array( array_column( $all['housekeeping']['items'], 'id' ), $all['housekeeping']['time'], array_column( $all['php']['items'], 'id' ) ) );
	delete_option( 'guardngin_results' );
	GuardNgin_Schedule::forget_tables();
	same( 'update: a website without results', false, get_option( 'guardngin_results' ) );
	same( 'update: it is called', 1, preg_match( '~function upgrade\(\).*?self::forget_tables\(\);.*?\n\t\}~s', file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ) ) );
} );

$GLOBALS['wpdb'] = new Fake_Db();
