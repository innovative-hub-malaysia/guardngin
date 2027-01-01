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
		return $r ? current( $r )[0] : '';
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
	same( 'files: which', array( 1, 1 ), array( preg_match( '~^ask Tables with visitor data of a plugin that is gone: 1 \| ab_gf_entry\. ~', $say['house-client-tables'] ), preg_match( '~^ask Tables of plugins that are gone: 3 \| ab_tm_tasks, ab_wfhits, ab_wfconfig \(no rows\)\. ~', $say['house-old-tables'] ) ) );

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
	same( 'step: part of the module, and only there', array( true, 2 ), array( in_array( 'gone_tables', GuardNgin_Check_Housekeeping::steps(), true ), substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/checks/housekeeping.php' ), 'self::old_tables(' ) ) );
} );

group( 'tables: a shop that is gone', static function () {
	// As on a real website: WooCommerce and Solid Security are gone, Wordfence is active.
	$files = array( 'plugins/wordfence/wordfence.php' => '<?php', 'plugins/updraftplus/updraftplus.php' => '<?php' );
	$shop  = array_fill_keys( array( 'ab_woocommerce_order_items', 'ab_woocommerce_order_itemmeta', 'ab_woocommerce_sessions', 'ab_woocommerce_api_keys', 'ab_woocommerce_tax_rates', 'ab_wc_orders', 'ab_wc_orders_meta', 'ab_wc_order_stats', 'ab_wc_customer_lookup', 'ab_wc_webhooks' ), 0 );
	$rest  = array( 'ab_posts' => 9, 'ab_wfconfig' => 200, 'ab_wfhits' => 50, 'ab_wfls_settings' => 9, 'ab_itsec_logs' => 7, 'ab_itsec_lockouts' => 0 );
	house( $files, array( 'ab_wc_category_lookup' => 3, 'ab_wc_product_meta_lookup' => 4 ) + $shop + $rest );
	$say = tables();
	same( 'shop: the tables with rows first, the empty ones as a number', 'ask Tables with visitor data of a plugin that is gone: 2 | ab_wc_category_lookup, ab_wc_product_meta_lookup. Without rows, so not in this list: 10. No plugin or theme here names them. Enquiries or orders. Do not delete them without a copy. Ask the hosting company for an export of these tables first.', $say['house-client-tables'] );
	same( 'shop: Solid Security is gone, Wordfence is not', array( 1, 0 ), array( preg_match( '~gone: 2 \| ab_itsec_logs, ab_itsec_lockouts \(no rows\)\. ~', $say['house-old-tables'] ), preg_match( '~ab_wf~', implode( $say ) ) ) );

	house( $files, $shop + $rest );
	$say = tables();
	same( 'shop: nothing in it is no reason to be afraid', array( array( 'house-old-tables' ), 1, 0 ), array( array_keys( $say ), preg_match( '~gone: 12 \| ab_itsec_logs, ab_\w+ \(no rows\), ~', $say['house-old-tables'] ), preg_match( '~Enquiries|owner~', $say['house-old-tables'] ) ) );
	// Another owner has rows: that says nothing about the shop.
	house( $files, $shop + array( 'ab_gf_entry' => 5, 'ab_gf_form_view' => 0 ) );
	$say = tables();
	same( 'shop: each plugin for itself', array( 1, 1 ), array( preg_match( '~gone: 1 \| ab_gf_entry\. Without rows, so not in this list: 1\. ~', $say['house-client-tables'] ), preg_match( '~gone: 10 \|~', $say['house-old-tables'] ) ) );
	house( $files, array( 'ab_wc_orders' => -1, 'ab_wc_orders_meta' => 0 ) );
	same( 'shop: a table that cannot be read may have rows', array( 'house-client-tables' ), array_keys( tables() ) );
	house( $files + array( 'plugins/woocommerce/woocommerce.php' => '<?php' ), $shop );
	same( 'shop: still there', array(), tables() );
} );

/** The point about folders: status, title and detail. */
function folders() {
	$job = new GuardNgin_Job();
	for ( $n = 0; $n < 200; $n++ ) {
		$out = GuardNgin_Check_Housekeeping::leftovers_left( $job );
		if ( null !== $out ) {
			return $out[0]['id'] . ' ' . $out[0]['status'] . ' ' . $out[0]['title'] . ' | ' . $out[0]['detail'];
		}
	}
	return 'never ends';
}

group( 'folders: who uses them', static function () {
	$make = static function ( $names, $files = array() ) {
		house( $files, array() );
		foreach ( $names as $name ) {
			is_dir( WP_CONTENT_DIR . '/' . $name ) || mkdir( WP_CONTENT_DIR . '/' . $name, 0777, true );
		}
	};
	$drop = static function ( $names ) {
		foreach ( $names as $name ) {
			wipe( WP_CONTENT_DIR . '/' . $name );
		}
	};
	$none = 'house-leftovers ok No known leftovers in the website | ';
	$make( array() );
	same( 'folders: none', $none, folders() );
	foreach ( array( 'uploads/smush' => 'wp-smush-pro', 'uploads/wp-optimize' => 'wp-optimize-premium', 'cache/wpo-cache' => 'wp-optimize-premium', 'uploads/ithemes-security' => 'ithemes-security-pro', 'wphb-cache' => 'wp-hummingbird', 'uploads/really-simple-ssl' => 'really-simple-ssl-pro', 'uploads/wp-file-manager-pro' => 'wp-file-manager-pro', 'wflogs' => 'wordfence' ) as $name => $plugin ) {
		$make( array( $name ), array( "plugins/$plugin/a.php" => '<?php' ) );
		same( "folders: $name of $plugin", $none, folders() );
		$make( array( $name ) );
		same( "folders: $name of nobody", "house-leftovers ask Left behind by old plugins or the hosting: 1 | $name. No plugin or theme here names them. Ask the hosting company for a copy and look inside. Only then let them delete it.", folders() );
		$drop( array( $name ) );
	}

	$two = array( 'wflogs', 'ai1wm-backups', 'themes-old' );
	foreach ( array( 'plugins/renamed/a.php' => "WP_CONTENT_DIR . '/wflogs/'", 'mu-plugins/a.php' => '"$dir/wflogs"', 'themes/x/functions.php' => "define( 'LOGS', 'wflogs' );", 'object-cache.php' => '"{$dir}wflogs/x"' ) as $file => $text ) {
		$make( $two, array( $file => '<?php ' . $text ) );
		same( "folders: named in $file", 'house-leftovers ask Left behind by old plugins or the hosting: 2 | ai1wm-backups, themes-old. No plugin or theme here names them. Ask the hosting company for a copy and look inside. Only then let them delete it. In use, because a plugin or theme here names them: wflogs.', folders() );
		$drop( $two );
		is_file( WP_CONTENT_DIR . '/object-cache.php' ) && unlink( WP_CONTENT_DIR . '/object-cache.php' );
	}
	$make( array( 'wflogs' ), array( 'plugins/x/a.php' => "'my-wflogs' '/wflogs2' '/wflogs-x' WFLOGS" ) );
	same( 'folders: another name is not this one', 0, strpos( folders(), 'house-leftovers ask ' ) );
	$make( array( 'wflogs' ), array( 'plugins/x/a.php' => "'wflogs'" ) );
	same( 'folders: all are in use', 'house-leftovers info No leftovers that nothing uses | In use, because a plugin or theme here names them: wflogs.', folders() );

	symlink( WP_CONTENT_DIR . '/wflogs', WP_PLUGIN_DIR . '/linked' );
	$make( array( 'wflogs' ), array() );
	symlink( WP_CONTENT_DIR . '/wflogs', WP_PLUGIN_DIR . '/linked' );
	same( 'folders: not all was read', 'house-leftovers info Folders or files that may be left behind: 1 | wflogs. Not all files of the plugins and themes could be read, so it is not known whether something still uses them. Leave them.', folders() );
	unlink( WP_PLUGIN_DIR . '/linked' );

	$files = array( 'plugins/p9/a.php' => "'/wflogs'" );
	for ( $n = 0; $n < 5; $n++ ) {
		$files[ "plugins/p$n/a.php" ] = '<?php';
	}
	$make( array( 'wflogs', 'managewp' ), $files );
	GuardNgin_Job::clock( 0 );
	$first = GuardNgin_Check_Housekeeping::leftovers_left( new GuardNgin_Job() );
	$say   = folders();
	GuardNgin_Job::clock( null );
	same( 'folders: in pieces', array( null, 1 ), array( $first, preg_match( '~: 1 \| managewp\. .* names them: wflogs\.$~', $say ) ) );
	$drop( array( 'wflogs', 'managewp' ) );
} );

group( 'tables: the wrong point of 1.2 goes at the update', static function () {
	$t = 'GuardNgin_Tools';
	update_option( 'guardngin_results', array( 'housekeeping' => array( 'time' => 5, 'seconds' => 1, 'items' => array( $t::item( 'house-old-tables', 'ask', 'x' ), $t::item( 'house-rows', 'ok', 'y' ), $t::item( 'house-client-tables', 'ask', 'z' ), $t::item( 'house-leftovers', 'ask', 'w' ) ) ), 'php' => array( 'time' => 5, 'seconds' => 1, 'items' => array( $t::item( 'php-version', 'ok', 'p' ) ) ) ) );
	GuardNgin_Schedule::forget_leftovers();
	$all = get_option( 'guardngin_results' );
	same( 'update: only these points', array( array( 'house-rows' ), 5, array( 'php-version' ) ), array( array_column( $all['housekeeping']['items'], 'id' ), $all['housekeeping']['time'], array_column( $all['php']['items'], 'id' ) ) );
	delete_option( 'guardngin_results' );
	GuardNgin_Schedule::forget_leftovers();
	same( 'update: a website without results', false, get_option( 'guardngin_results' ) );
	same( 'update: it is called', 1, preg_match( '~function upgrade\(\).*?self::forget_leftovers\(\);.*?\n\t\}~s', file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-schedule.php' ) ) );
} );

/**
 * Ask as the page does.
 *
 * @param string $name Action.
 * @param array  $post Fields.
 * @return array ok, data.
 */
function page_asks( $name, $post = array() ) {
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options' ) );
	$_POST                = $post + array( 'nonce' => wp_create_nonce( GuardNgin_Admin::NONCE ) );
	try {
		call_user_func( array( 'GuardNgin_Admin', 'ajax_' . $name ) );
	} catch ( Answer $a ) {
		$_POST = array();
		return array( $a->ok, $a->data );
	}
	return array( null, null );
}

/**
 * A module as it was checked a moment ago.
 *
 * @param string $id    Module.
 * @param array  $items Items.
 * @param int    $time  When.
 */
function card_checked( $id, $items, $time = 0 ) {
	$time = $time ? $time : time();
	$all  = get_option( 'guardngin_results', array() );
	foreach ( $items as $n => $i ) {
		$items[ $n ] = $i + array( 'step' => 'run', 'time' => $time );
	}
	$all[ $id ] = array( 'time' => $time, 'seconds' => 1, 'items' => $items );
	update_option( 'guardngin_results', $all );
}

group( 'one card: no button for what happens by itself', static function () {
	$t        = 'GuardNgin_Tools';
	$button   = static function ( $id ) {
		return substr_count( GuardNgin_Admin::card( $id ), 'data-do="fix"' );
	};
	$role     = $t::item( 'security-default-role', 'fix', 'Role', 'Detail.', 'default-role' );
	$register = $t::item( 'security-registration', 'fix', 'Anyone', 'Detail.', 'registration-off' );
	card_checked( 'security', array( $role ) );
	same( 'button: none', array( 0, 1 ), array( $button( 'security' ), substr_count( GuardNgin_Admin::card( 'security' ), 'No button needed: GuardNgin does this by itself after the next check. To have it now, press &quot;Check this area&quot;.' ) + substr_count( GuardNgin_Admin::card( 'security' ), 'No button needed: GuardNgin does this by itself after the next check. To have it now, press "Check this area".' ) ) );
	same( 'button: the top does not promise a click', array( 1, 0 ), array( preg_match( '~<b><span class="screen-reader-text">Working well: </span>GuardNgin is on it</b>~', GuardNgin_Board::board() ), substr_count( gn_above( GuardNgin_Board::board() ), 'data-do="fix"' ) ) );
	card_checked( 'security', array( $register ) );
	same( 'button: a person decides', array( 1, 0, 1 ), array( $button( 'security' ), substr_count( GuardNgin_Admin::card( 'security' ), 'by itself' ), substr_count( gn_above( GuardNgin_Board::board() ), 'data-do="fix"' ) ) );
	foreach ( GuardNgin_Fixes::all() as $id => $fix ) {
		card_checked( 'php', array( $t::item( 'x', 'fix', 'X', '', $id ) ) );
		same( "button: $id", $fix['auto'] && empty( $fix['careful'] ) ? 0 : 1, $button( 'php' ) );
	}
	// The point asks a person, also for a fix that is automatic elsewhere.
	card_checked( 'pictures', array( $t::item( 'pictures-rule', 'ask', 'x', '', 'webp-rule' ) + array( 'confirm' => 'Really?' ) ) );
	same( 'button: the point itself asks', 1, $button( 'pictures' ) );
	card_checked( 'pictures', array( $t::item( 'pictures-rule', 'info', 'x', 'Somebody used Undo. The button writes the rule again.', 'webp-rule' ) ) );
	same( 'button: the rule was taken back', 1, $button( 'pictures' ) );

	// It was tried and could not be tested: the point stays, and says why.
	update_option( 'active_plugins', array( 'imagify/imagify.php' ) );
	card_checked( 'pictures', array( $t::item( 'pictures-rule', 'fix', 'x', '', 'webp-rule' ) ) );
	same( 'button: not tried yet', 0, $button( 'pictures' ) );
	GuardNgin_Fixes::apply( 'webp-rule', 'automatic' );
	same( 'button: tried, with the reason', array( 1, 1 ), array( $button( 'pictures' ), preg_match( '~GuardNgin tried this by itself on \d{4}-\d\d-\d\d\. It did not work: GuardNgin makes no WebP copies here.* It tries again in the next round\.~', GuardNgin_Admin::card( 'pictures' ) ) ) );
} );

group( 'one card: the fixes run at once', static function () {
	$t               = 'GuardNgin_Tools';
	$GLOBALS['wpdb'] = new House_Db();
	$many            = $t::item( 'house-transients', 'fix', 'Expired temporary data: 30', '', 'expired-transients' );
	$role            = $t::item( 'security-default-role', 'fix', 'Role', 'Detail.', 'default-role' );
	$GLOBALS['options']['default_role'] = 'editor';
	$GLOBALS['wpdb']->expired           = 30;
	card_checked( 'housekeeping', array( $many ), time() - 5 );
	card_checked( 'security', array( $role ), time() - 5 );
	list( $ok, $r ) = page_asks( 'fixes', array( 'module' => 'housekeeping' ) );
	same( 'at once: done, and what must be checked again', array( true, true, array( 'housekeeping' ), 0, 'Fixed by itself: Deleted 30 expired entries.' ), array( $ok, $r['more'], $r['again'], $GLOBALS['wpdb']->expired, $r['message'] ) );
	same( 'at once: only this card', 'editor', get_option( 'default_role' ) );
	same( 'at once: the lock is free again', true, (bool) GuardNgin_Lock::take() );
	$GLOBALS['wpdb']->rows = array();
	$l                     = GuardNgin_Fixes::log();
	$e                     = GuardNgin_Events::all()[0];
	same( 'at once: log and History', array( 1, 'automatic', true, 'fix', 'expired-transients' ), array( count( $l ), $l[0]['by'], $l[0]['ok'], $e['type'], $e['id'] ) );
	list( , $r ) = page_asks( 'fixes', array( 'module' => 'housekeeping' ) );
	same( 'at once: one try', array( false, array(), 1 ), array( $r['more'], $r['again'], count( GuardNgin_Fixes::log() ) ) );

	// WordPress was faster: a line in the log, so that this round does not try it once more, but none that a person sees.
	$keep = $GLOBALS['options'];
	delete_option( GuardNgin_Fixes::LOG );
	$n = count( GuardNgin_Events::all() );
	card_checked( 'housekeeping', array( $many ), time() - 5 );
	list( $ok, $r ) = page_asks( 'fixes', array( 'module' => 'housekeeping' ) );
	same( 'at once: nothing was there any more, and nothing is said', array( true, false, $n, 0 ), array( $ok, isset( $r['message'] ), count( GuardNgin_Events::all() ), substr_count( GuardNgin_Admin::card( 'housekeeping' ), 'Fixed by itself' ) ) );
	same( 'at once: and it is not tried again', array( 1, array() ), array( count( GuardNgin_Fixes::log() ), page_asks( 'fixes', array( 'module' => 'housekeeping' ) )[1]['again'] ) );
	$GLOBALS['options'] = $keep;

	// After the check that follows.
	card_checked( 'housekeeping', array( $t::item( 'house-transients', 'ok', 'Expired temporary data: 0' ) ) );
	$card = GuardNgin_Admin::card( 'housekeeping' );
	same( 'at once: the card says it, and is open', array( 1, 1, 0 ), array( substr_count( $card, '<b>Fixed by itself:</b> Deleted 30 expired entries.' ), preg_match( '~^<details [^>]* open>~', $card ), substr_count( GuardNgin_Admin::card( 'security' ), 'Fixed by itself' ) ) );
	card_checked( 'housekeeping', array( $t::item( 'house-transients', 'ok', 'Expired temporary data: 0' ) ), time() + HOUR_IN_SECONDS );
	same( 'at once: not for ever', 0, substr_count( GuardNgin_Admin::card( 'housekeeping' ), 'Fixed by itself' ) );

	// It has its own round: the night and the next click do it again.
	$GLOBALS['wpdb']->expired = 40;
	card_checked( 'housekeeping', array( $many ), time() + 10 );
	same( 'own round: the next click', array( 'housekeeping:run' ), GuardNgin_Fixes::next( 'housekeeping' ) );
	$GLOBALS['wpdb']->expired = 50;
	card_checked( 'housekeeping', array( $many ), time() );
	same( 'own round: the night too', array( array( 'housekeeping:run' ), 0 ), array( GuardNgin_Fixes::next(), $GLOBALS['wpdb']->expired ) );
	same( 'own round: the night counts only its own', 1, count( GuardNgin_Fixes::since() ) );
	same( 'at once: unknown card', false, page_asks( 'fixes', array( 'module' => 'nothing' ) )[0] );
	page_asks( 'fixes' );
	same( 'at once: without a card it is the round of all', 'subscriber', get_option( 'default_role' ) );
	GuardNgin_Lock::take();
	same( 'at once: not while a check runs', array( true, array( 'busy' => true ) ), page_asks( 'fixes', array( 'module' => 'housekeeping' ) ) );
	$GLOBALS['wpdb']->rows = array();

	// The same files are a point in two cards.
	$empty = $t::item( 'x-empty', 'fix', 'Empty', '', 'empty-temp-files' );
	card_checked( 'housekeeping', array( $empty ), time() - 5 );
	card_checked( 'backup', array( $empty ), time() - 5 );
	touch( ABSPATH . 'temp-write-test-house', time() - 3 * DAY_IN_SECONDS );
	list( , $r ) = page_asks( 'fixes', array( 'module' => 'backup' ) );
	same( 'at once: failed, the file is still there', true, unlink( ABSPATH . 'temp-write-test-house' ) );
	same( 'at once: failed, so the card asks a person and says why', array( true, array(), 1, 1 ), array( $r['more'], $r['again'], substr_count( gn_above( $r['html'] ), 'data-fix="empty-temp-files"' ), preg_match( '~It did not work: No complete backup~', $r['html'] ) ) );
	same( 'at once: failed is not "Fixed by itself"', array( false, 0 ), array( isset( $r['message'] ), substr_count( GuardNgin_Admin::card( 'backup' ), 'Fixed by itself' ) ) );
} );

group( 'one card: taken back stays taken back', static function () {
	$t               = 'GuardNgin_Tools';
	$GLOBALS['wpdb'] = new House_Db();
	$role            = $t::item( 'security-default-role', 'fix', 'Role', 'Detail.', 'default-role' );
	$GLOBALS['options']['default_role'] = 'editor';
	card_checked( 'security', array( $role ), time() - 5 );
	page_asks( 'fixes', array( 'module' => 'security' ) );
	same( 'back: it was done', 'subscriber', get_option( 'default_role' ) );
	page_asks( 'undo', array( 'key' => GuardNgin_Fixes::log()[0]['key'] ) );
	card_checked( 'security', array( $role ) );
	list( , $r ) = page_asks( 'fixes', array( 'module' => 'security' ) );
	same( 'back: "Check again" does not do it again', array( false, 'editor', 1 ), array( $r['more'], get_option( 'default_role' ), count( GuardNgin_Fixes::log() ) ) );
	same( 'back: a button, and why', array( 1, 1, 0 ), array( substr_count( gn_above( $r['html'] ), 'data-fix="default-role"' ), substr_count( gn_above( $r['html'] ), 'Somebody took this fix back on' ), substr_count( $r['html'], 'Fixed by itself' ) ) );
	page_asks( 'fix', array( 'fix' => 'default-role' ) );
	same( 'back: a click does it', 'subscriber', get_option( 'default_role' ) );
} );

group( 'one card: a fix that people notice waits for the night', static function () {
	$t               = 'GuardNgin_Tools';
	$GLOBALS['wpdb'] = new House_Db();
	card_checked( 'security', array( $t::item( 'security-aios-keys', 'fix', 'Keys', 'Detail.', 'aios-keys' ) + array( 'step' => 'aios' ) ), time() - 5 );
	$card = GuardNgin_Admin::card( 'security' );
	same( 'careful: when, and the button with its question', array( 1, 0, 1 ), array( substr_count( $card, 'GuardNgin does this by itself in the next night.' ), substr_count( $card, 'Check again".' ) + substr_count( $card, 'Check again&quot;.' ), preg_match( '~data-fix="aios-keys" data-module="security" data-ask="Stop the change of the login keys\?" data-text="[^"]*Everybody has to log in again, you too~', $card ) ) );
	foreach ( array( array(), array( 'module' => 'security' ) ) as $post ) {
		same( 'careful: "Check again" does not do it', array( false, array() ), array( page_asks( 'fixes', $post )[1]['more'], GuardNgin_Fixes::log() ) );
	}
	// The login of the page is over after it: the answer has all that the page needs.
	list( $ok, $r ) = page_asks( 'fix', array( 'fix' => 'aios-keys' ) );
	same( 'careful: the page does not ask again', array( true, true, 0 ), array( $ok, $r['login'], substr_count( $r['html'], 'data-fix="aios-keys"' ) ) );
	same( 'careful: the page knows that', 1, preg_match( '~&& ! \( r\.success && r\.data\.login \) \) \{\s+return \( r\.success && \'undo\' !== what \? alone~', file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' ) ) );
	same( 'careful: Undo asks too', 1, preg_match( '~Everybody has to log in again, you too~', GuardNgin_Words::back( 'aios-keys' )['text'] ) );
	update_option( GuardNgin_Fixes::LOG, array() );
	same( 'careful: an ordinary one goes on as before', false, isset( page_asks( 'fix', array( 'fix' => 'comments-off' ) )[1]['login'] ) );
} );

group( 'one card: a fix that stops PHP', static function () {
	$t                           = 'GuardNgin_Tools';
	$GLOBALS['wpdb']             = new House_Db();
	$GLOBALS['wpdb']->expired    = 30;
	$GLOBALS['stuck_transients'] = true;
	card_checked( 'housekeeping', array( $t::item( 'house-transients', 'fix', 'x', '', 'expired-transients' ) ), time() - 5 );
	list( , $r )                 = page_asks( 'fixes', array( 'module' => 'housekeeping' ) );
	$GLOBALS['stuck_transients'] = false;
	same( 'stops: a person, with the reason', array( 1, 1 ), array( substr_count( gn_above( $r['html'] ), 'data-fix="expired-transients"' ), substr_count( gn_above( $r['html'] ), 'the database said no' ) ) );
	card_checked( 'housekeeping', array( $t::item( 'house-transients', 'fix', 'x', '', 'expired-transients' ) ), time() + 5 );
	same( 'stops: the next click does not try it for ever', null, GuardNgin_Fixes::next( 'housekeeping' ) );
} );

group( 'one card: the page and the command line', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'page: "Check again" runs them', 1, preg_match( "~if \( 'check' === what \) \{\s+message\( slow \);\s+return alone\( module \);~", $js ) );
	// Without --finish nothing on the website changes.
	$code = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-cli.php' );
	same( 'command line: only with --finish', array( 1, 1 ), array( preg_match( "~if \( ! empty\( .assoc\['finish'\] \) \) \{.*?\n\t\t\}~s", $code, $m ), substr_count( $code, 'GuardNgin_Fixes::next()' ) === substr_count( $m[0], 'GuardNgin_Fixes::next()' ) ? 1 : 0 ) );
	// The newest first, and not more than somebody wants.
	function_exists( 'WP_CLI\\Utils\\format_items' ) || eval( 'namespace WP_CLI\\Utils; function format_items( $as, $rows, $names ) { $GLOBALS["rows"] = $rows; }' );
	$list = static function ( $assoc ) {
		$GLOBALS['rows'] = array();
		( new GuardNgin_CLI() )->log( array(), $assoc );
		return array_column( $GLOBALS['rows'], 'key' );
	};
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array_map( static function ( $n ) {
		return array( 'key' => "k$n", 'time' => 1700000000 + $n, 'fix' => 'hsts', 'by' => 'anna', 'ok' => true, 'message' => 'x', 'old' => null, 'new' => null, 'undone' => 0 );
	}, array( 1, 2, 3, 4 ) );
	same( 'command line: the log', array( array( 'k4', 'k3', 'k2', 'k1' ), array( 'k4', 'k3' ), array( 'k4' ), array( 'k4', 'k3', 'k2', 'k1' ) ), array( $list( array() ), $list( array( 'limit' => '2' ) ), $list( array( 'since' => '1700000004' ) ), $list( array( 'limit' => '0' ) ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Fixes::LOG ] );
	// Keep a point, with the reason: the same list and the same limits as the button.
	$t    = 'GuardNgin_Tools';
	$S    = 'GuardNgin_Settings';
	$keep = static function ( $id, $why ) {
		WP_CLI::$out = '';
		try {
			( new GuardNgin_CLI() )->keep( array( $id, $why ) );
		} catch ( Exception $e ) {
			return 'no: ' . $e->getMessage();
		}
		return WP_CLI::$out;
	};
	$S::save( array( 'ignored' => array( 'x-1' ) ) );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array(
		'php'      => array( 'time' => 5, 'seconds' => 1, 'items' => array( $t::item( 'php-version', 'ask', 'PHP is old', 'Detail.' ), $t::item( 'php-memory', 'ok', 'Fine', '' ), $t::item( 'php-tip', 'tip', 'A tip', '' ), $t::item( 'php-info', 'info', 'An info', '' ) ) ),
		'security' => array( 'time' => 5, 'seconds' => 1, 'items' => array( $t::item( 'security-admins', 'ask', 'Unknown', '' ) ) ),
	);
	$n = count( get_option( GuardNgin_Events::OPTION, array() ) );
	same( 'keep: done', 'GuardNgin does not ask about this any more: PHP is old', $keep( 'php-version', ' The <b>shop</b> needs it until June. ' ) );
	same( 'keep: in the list, beside the others', array( array( 'x-1', 'php-version' ), array( 'php-version' => 'The shop needs it until June.' ), array( 'php-version' ) ), array( $S::get( 'ignored' ), $S::get( 'reasons' ), array_values( array_diff( array( 'php-version', 'security-admins' ), array_keys( GuardNgin_Runner::problems( GuardNgin_Runner::results() ) ) ) ) ) );
	$e = GuardNgin_Events::all()[0];
	same( 'keep: in History, with the reason', array( $n + 1, 'point-kept', 1 ), array( count( get_option( GuardNgin_Events::OPTION, array() ) ), $e['id'], preg_match( '~PHP is old.*until June~', wp_json_encode( $e ) ) ) );
	$keep( 'php-version', 'Until July.' );
	$keep( 'php-tip', 'Not now.' );
	same( 'keep: once more with another reason, and a tip', array( array( 'x-1', 'php-version', 'php-tip' ), array( 'php-version' => 'Until July.', 'php-tip' => 'Not now.' ) ), array( $S::get( 'ignored' ), $S::get( 'reasons' ) ) );
	$list = array( $S::get( 'ignored' ), $S::get( 'reasons' ) );
	foreach ( array( 'security-admins' => 'Nobody can ignore this point', 'hacked-changed' => 'Nobody can ignore this point', 'php-memory' => 'The last check has no such point', 'php-info' => 'The last check has no such point', 'nonsense' => 'The last check has no such point', '' => 'The last check has no such point' ) as $id => $say ) {
		same( "keep: not $id", 1, preg_match( "~^no: $say~", $keep( $id, 'Because.' ) ) );
	}
	same( 'keep: not without a reason', 1, preg_match( '~^no: Say why~', $keep( 'php-version', '  ' ) ) );
	same( 'keep: nothing else was changed', $list, array( $S::get( 'ignored' ), $S::get( 'reasons' ) ) );
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	same( 'keep: the dashboard says why', array( 1, 1 ), array( preg_match( '~Ignored</span></span><div [^>]*>.*?<p><b>PHP is old</b></p>.*?<dt>Why ignored</dt><dd><span>Until July\.</span></dd>~s', GuardNgin_Admin::card( 'php' ) ), substr_count( GuardNgin_Admin::card( 'php' ), 'Until July.' ) ) );
	$S::save( array( 'ignored' => array( 'x-1', 'php-tip' ) ) );
	same( 'keep: "Look at this again" forgets the reason', array( 'php-tip' => 'Not now.' ), $S::get( 'reasons' ) );
	$S::save( array( 'approved_admins' => array( 'anna' ) ) );
	same( 'keep: another change does not', array( 'php-tip' => 'Not now.' ), $S::get( 'reasons' ) );
	$GLOBALS['options'][ $S::OPTION ]['reasons'] = 'nonsense';
	same( 'keep: a broken value', array(), $S::get( 'reasons' ) );
	$S::save( array( 'ignored' => array(), 'approved_admins' => array() ) );
	unset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ] );
	$GLOBALS['wpdb']          = new House_Db();
	$GLOBALS['wpdb']->expired = 30;
	WP_CLI::$out              = '';
	$GLOBALS['cron']          = array();
	( new GuardNgin_CLI() )->check( array(), array( 'module' => 'errors', 'format' => 'json' ) );
	same( 'command line: nothing was fixed', array( 30, array() ), array( $GLOBALS['wpdb']->expired, GuardNgin_Fixes::log() ) );
} );
$GLOBALS['wpdb'] = new Fake_Db();
