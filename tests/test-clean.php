<?php
/**
 * Tests: what removed plugins left behind. The list, the search for somebody who still uses it, the points, and folders.
 *
 * Tables need a real database: tests/clean-trial.php runs on a trial website, with kills at every place.
 * Everything here happens in the temporary folder of this run (ABSPATH, see run.php).
 *
 * @package GuardNgin
 */

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0755, true );
	}
}
if ( ! function_exists( '_get_cron_array' ) ) {
	function _get_cron_array() {
		return isset( $GLOBALS['options']['cron'] ) ? $GLOBALS['options']['cron'] : array();
	}
}
if ( ! function_exists( 'get_template' ) ) {
	function get_template() {
		return isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : 'theme'; // lane sitemap-page
	}
}
if ( ! function_exists( 'get_stylesheet' ) ) {
	function get_stylesheet() {
		return 'theme';
	}
}

/** A database with tables and the settings of $GLOBALS['options']. */
class Clean_Db extends Fake_Db {
	public $tables     = array();
	public $last_error = '';
	public $prefix     = 'ab_';
	public $base_prefix = 'ab_';
	public $options  = 'ab_options';
	public $posts    = 'ab_posts';
	public $snippets = array();
	public $dead     = false;
	/** Texts in pages, and beside them: list of id, type, name, text, key. */
	public $pages    = array();
	public $down     = '';
	public function get_col( $q ) {
		if ( is_string( $q ) && false !== strpos( $q, 'snippets`' ) ) {
			return $this->snippets;
		}
		$this->last_error = $this->dead ? 'gone away' : '';
		return is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLES' ) && ! $this->dead ? array_keys( $this->tables ) : array();
	}
	/** Who has one of these short codes? */
	private function short( $q ) {
		$this->last_error = $this->down && false !== strpos( $q[0], $this->down ) ? 'gone away' : '';
		$marks            = isset( $q[1][0] ) && is_array( $q[1][0] ) ? $q[1][0] : $q[1];
		$out              = array();
		foreach ( $marks as $mark ) {
			$mark = '~' . preg_quote( str_replace( '\\_', '_', trim( $mark, '%' ) ), '~' ) . '~i';
			if ( false !== strpos( $q[0], 'option_value' ) ) {
				foreach ( $GLOBALS['options'] as $name => $v ) {
					preg_match( $mark, serialize( $v ) ) && $out[] = array( 'id' => 0, 'type' => 'option', 'name' => $name );
				}
			}
			foreach ( $this->pages as $p ) {
				if ( false !== strpos( $q[0], isset( $p['key'] ) ? 'm.meta_value' : 'p.post_content' ) && preg_match( $mark, $p['text'] ) ) {
					$out[] = array_intersect_key( $p, array( 'id' => 1, 'type' => 1, 'name' => 1 ) );
				}
			}
		}
		return $this->last_error ? null : $out;
	}
	public function get_results( $q = null ) {
		if ( is_array( $q ) && preg_match( '~option_value LIKE|p\.post_content LIKE|m\.meta_value LIKE~', $q[0] ) ) {
			return $this->short( $q );
		}
		$out = array();
		foreach ( is_string( $q ) && false !== strpos( $q, 'option_name AS n' ) && ! $this->dead ? $GLOBALS['options'] : array() as $n => $v ) {
			$out[] = array( 'n' => $n, 'size' => strlen( serialize( $v ) ) );
		}
		return $out;
	}
	public function get_var( $q ) {
		if ( is_string( $q ) && false !== strpos( $q, 'snippets`' ) ) {
			return strlen( implode( '', $this->snippets ) );
		}
		if ( is_array( $q ) && 0 === strpos( $q[0], 'SHOW TABLES' ) ) {
			return $this->snippets ? 'ab_snippets' : null;
		}
		return is_string( $q ) && false !== strpos( $q, 'post_content' ) ? 0 : parent::get_var( $q );
	}
}

/** Empty wp-content of this test run, and nothing else. */
function clean_empty() {
	$own  = realpath( sys_get_temp_dir() ) . '/guardngin-tests-' . getmypid();
	$real = realpath( WP_CONTENT_DIR );
	// Where it really is, not only its name: it can be a link.
	if ( realpath( ABSPATH ) !== $own || ( false === $real ? is_link( WP_CONTENT_DIR ) : 0 !== strpos( $real, $own . '/' ) ) ) {
		throw new RuntimeException( 'This is not the temporary folder of the tests.' );
	}
	wipe( WP_CONTENT_DIR );
}

/**
 * A website without plugins, with these files in wp-content.
 *
 * @param array $files   Path => text.
 * @param array $tables  Names without prefix.
 * @param array $options Name => value.
 */
function clean_site( $files = array(), $tables = array(), $options = array() ) {
	clean_empty();
	foreach ( $files + array( 'plugins/other/other.php' => '<?php // Other.', 'themes/theme/functions.php' => '<?php // Theme.' ) as $path => $text ) {
		is_dir( dirname( WP_CONTENT_DIR . '/' . $path ) ) || mkdir( dirname( WP_CONTENT_DIR . '/' . $path ), 0755, true );
		file_put_contents( WP_CONTENT_DIR . '/' . $path, $text );
	}
	$db = new Clean_Db();
	foreach ( array_merge( array( 'options', 'posts' ), $tables ) as $t ) {
		$db->tables[ 'ab_' . $t ] = 1;
	}
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['options'] = $options + array( 'siteurl' => 'x', 'active_plugins' => array(), 'guardngin_results' => array( 'hacked' => array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'hacked-none', 'ok', 'Nothing' ) ) ) ) );
	$GLOBALS['main_site']         = true;
	GuardNgin_Clean_List::$points = true;
	GuardNgin_Job::clock( null );
	$GLOBALS['cron'] = isset( $options['cron'] ) ? $options['cron'] : array(); // Where another test keeps them.
	GuardNgin_Clean_Proof::forget();
}

/**
 * Who names what one plugin left?
 *
 * @param string $slug Name in the list.
 * @return array Names, and what could not be read.
 */
function clean_used( $slug ) {
	$s = GuardNgin_Clean_Proof::begin( array( $slug => GuardNgin_Clean_Proof::found( $slug ) ) );
	GuardNgin_Clean_Proof::search( $s );
	return array( isset( $s['used'][ $slug ] ) ? array_keys( $s['used'][ $slug ] ) : array(), $s['unread'] );
}

group( 'clean: the list', static function () {
	GuardNgin_Clean_List::$points = true;
	$l     = 'GuardNgin_Clean_List';
	$never = array( 'cf7_vdata', 'cf7_vdata_entry', 'db7_forms', 'lwp_form_submissions', 'wpforms_entries', 'wpforms_logs', 'gf_entry', 'gf_form', 'frmt_form_entry', 'nf3_forms', 'fluentform_submissions', 'e_submissions', 'dfv_entries', 'flamingo_inbound', 'woocommerce_order_items', 'wc_orders', 'users', 'usermeta', 'posts', 'postmeta', 'options', 'comments', 'redirection_items', 'rank_math_redirections', 'statistics_visitor', 'wpfm_backup', 'wp_mail_smtp_emails_log', 'fsmpt_email_logs', 'defender_quarantine', 'guardngin_copy', 'wfu_log', 'snippets', 'actionscheduler_actions', 'yoast_prominent_words' );
	$keep  = array( 'siteurl', 'cron', 'active_plugins', 'wpseo', 'wpseo_titles', 'wpseo_social', 'rank-math-options-titles', 'rank_math_redirections', 'widget_text', 'theme_mods_theme', 'cf7_vdata_settings', 'wpcf7', 'woocommerce_version', 'guardngin_settings', 'updraft_backup_history', 'updraft_interval', 'flamingo', 'wpforms_settings', 'service_worker_cache', 'worker_type' );
	$hits  = array();
	foreach ( $l::all() as $slug => $p ) {
		$p = $l::one( $slug );
		foreach ( $never as $name ) {
			// lane redirect: only after GuardNgin took the redirects over, see "redirect: the move".
			$l::fits( $p['tables'], $name, true ) && 'redirection redirection_items' !== "$slug $name" && 'wp-file-manager wpfm_backup' !== "$slug $name" && $hits[] = $slug . ' ' . $name; // lane 156: that one goes with its plugin.
		}
		foreach ( $keep as $name ) {
			$l::fits( $p['options'], $name ) && $hits[] = $slug . ' ' . $name;
		}
		foreach ( array_keys( $p['folders'] ) as $path ) {
			preg_match( '~advanced-cf7-upload|wpforms|gravity|forminator|backups|updraft|divi_|wpcf7|uploads/20~', $path ) && $hits[] = $slug . ' ' . $path;
			foreach ( array( 'shell.php', 'a/b.php', 'photo.jpg', 'cv.pdf', 'backup.zip', 'dump.sql' ) as $file ) {
				$l::fits( $p['folders'][ $path ], $file ) && $hits[] = $slug . ' ' . $path . '/' . $file;
			}
		}
		same( "list: $slug has a name, a family and signs", true, '' !== $p['name'] && array() !== $p['by'] && array() !== $p['signs'] && min( array_map( 'strlen', $p['by'] ) ) > 4 );
	}
	same( 'list: never enquiries, orders, users, posts, backups, redirects or what a person wrote', array(), $hits );
	same( 'list: the whole name', array( true, false, false, true ), array( $l::fits( 'yarpp_\w+', 'yarpp_x' ), $l::fits( 'yarpp_\w+', 'my_yarpp_x' ), $l::fits( '', '' ), $l::fits( 'wfhits', 'wfHits', true ) ) );
	same( 'list: fixes', array( 'yarpp', '', '', 'managewp' ), array( $l::slug( 'clean-yarpp' ), $l::slug( 'clean-nobody' ), $l::slug( 'hsts' ), $l::slug( 'clean-managewp' ) ) );
	same( 'list: each fix can be undone', array(), array_keys( array_filter( $l::fixes(), static function ( $f ) {
		return ! $f['undo'];
	} ) ) );
	same( 'list: tables with a point of their own', array( true, false, false ), array( $l::has_table( 'ab_wfHits', 'ab_' ), $l::has_table( 'ab_2_wfHits', 'ab_' ), $l::has_table( 'ab_cf7_vdata', 'ab_' ) ) );
	foreach ( $l::HARMLESS as $name ) {
		same( "list: $name is of ManageWP and no key", array( true, false ), array( $l::fits( $l::one( 'managewp' )['options'], $name ), (bool) preg_match( '~public_key$|secret|token|nonce|communication~', $name ) ) );
	}
} );

group( 'clean: is the plugin gone', static function () {
	$p = 'GuardNgin_Clean_Proof';
	clean_site();
	same( 'gone: yes', true, $p::gone( 'yoast' ) );
	clean_site( array( 'plugins/wordpress-seo-premium/x.php' => '' ) );
	same( 'gone: its Premium is there', false, $p::gone( 'yoast' ) );
	clean_site( array( 'plugins/_wordfence.off/x.php' => '' ) );
	same( 'gone: only renamed', false, $p::gone( 'wordfence' ) );
	clean_site( array( 'mu-plugins/Wordfence-loader.php' => '' ) );
	same( 'gone: as a must-use plugin', false, $p::gone( 'wordfence' ) );
	clean_site( array(), array(), array( 'active_plugins' => array( 'wp-optimize-premium/wp-optimize.php' ) ) );
	same( 'gone: active, but its folder is away for a moment', false, $p::gone( 'wp-optimize' ) );
	same( 'gone: a library stays while one of its plugins is there', false, $p::gone( 'task-manager' ) );
	// Why it stays: the true reason, not always "it is installed".
	$why = new ReflectionMethod( 'GuardNgin_Clean', 'stays' );
	PHP_VERSION_ID < 80100 && $why->setAccessible( true );
	same( 'stays: it is installed', 1, preg_match( '~ or a plugin of its family is installed\.$~', $why->invoke( null, 'wp-optimize' ) ) );
	clean_site();
	same( 'stays: no SEO plugin, and nobody says that it is installed', array( false, 'There is no SEO plugin on this website, so what Schema Pro left stays.' ), array( $p::gone( 'schema-pro' ), $why->invoke( null, 'schema-pro' ) ) );
	same( 'stays: and the button says it too', array( false, 0 ), array( ( $r = GuardNgin_Clean::start( 'schema-pro', false ) )['ok'], preg_match( '~is installed~', $r['message'] ) ) );
} );

group( 'clean: what is there', static function () {
	$p = 'GuardNgin_Clean_Proof';
	clean_site( array( 'wflogs/rules.php' => 'x' ), array( 'wfHits', 'wfu_log', 'wflivetraffichuman', 'cf7_vdata' ), array( 'wordfence_version' => '7', '_transient_wordfence_x' => 'y', 'other_wordfence_x' => 1, 'cron' => array( 100 => array( 'wordfence_daily_cron' => array( 'a' => array( 'args' => array() ) ), 'wp_version_check' => array( 'a' => array( 'args' => array() ) ) ) ) ) );
	$has = $p::found( 'wordfence' );
	same( 'found: tables', array( 'ab_wfHits', 'ab_wflivetraffichuman' ), $has['tables'] );
	same( 'found: settings, also short-lived ones', array( 'wordfence_version', '_transient_wordfence_x' ), array_keys( $has['options'] ) );
	same( 'found: timed jobs and folders', array( array( 'wordfence_daily_cron' ), array( 'wflogs' ) ), array( $has['jobs'], $has['folders'] ) );
	add_action( 'wordfence_daily_cron', 'strlen' );
	$p::forget();
	same( 'found: a timed job with a function belongs to somebody', array(), $p::found( 'wordfence' )['jobs'] );
	$GLOBALS['wpdb']->dead = true;
	$p::forget();
	same( 'found: the database does not answer', null, $p::found( 'wordfence' ) );
} );

group( 'clean: does somebody use it', static function () {
	$tables  = array( 'yarpp_related_cache' );
	$options = array( 'yarpp_version' => '5' );
	clean_site( array(), $tables, $options );
	same( 'used: nobody', array( array(), '' ), clean_used( 'yarpp' ) );
	$codes = array(
		'plugins/other/a.php'          => array( '$wpdb->get_results( "SELECT * FROM {$wpdb->prefix}yarpp_related_cache" );', 'the plugin other' ),
		'plugins/other/inc/deep/b.inc' => array( "get_option( 'yarpp_version' )", 'the plugin other' ),
		'themes/theme/c.php'           => array( "\$x = 'yarpp_' . \$name;", 'the theme theme' ),
		'themes/other/d.phtml'         => array( '$t = "{$p}yarpp_{$name}";', 'the theme other' ),
		'mu-plugins/e.php'             => array( "LIKE 'yarpp\\_%'", 'wp-content/mu-plugins/e.php' ),
		'db.php'                       => array( "'yarpp_version'", 'wp-content/db.php' ),
		'plugins/other/f.module'       => array( "get_option( 'yarpp_version' )", 'the plugin other' ),
		'plugins/other/g.class'        => array( "get_option( 'yarpp_version' )", 'the plugin other' ),
		'themes/theme/h.php.inc'       => array( "get_option( 'yarpp_version' )", 'the theme theme' ),
		'themes/theme/no-ending'       => array( "get_option( 'yarpp_version' )", 'the theme theme' ),
	);
	foreach ( $codes as $path => $c ) {
		clean_site( array( $path => '<?php ' . $c[0] ), $tables, $options );
		same( 'used: ' . $path, array( array( $c[1] ), '' ), clean_used( 'yarpp' ) );
	}
	clean_site( array( 'plugins/other/a.php' => "<?php \$a = 'myyarpp_version_x'; // yarpp was here", 'plugins/other/readme.txt' => 'yarpp_version' ), $tables, $options );
	same( 'used: another name, and a text file', array( array(), '' ), clean_used( 'yarpp' ) );
	clean_site( array( 'plugins/other/notes' => "get_option( 'yarpp_version' )", 'plugins/other/picture.png' => "<?php get_option( 'yarpp_version' )" ), $tables, $options );
	same( 'used: no PHP in it, and a picture', array( array(), '' ), clean_used( 'yarpp' ) );
	$list = "<?php \$skip = array( 'wfhits', 'other' );";
	clean_site( array( 'plugins/updraftplus/includes/a.php' => $list ), array( 'wfhits' ) );
	same( 'used: UpdraftPlus only names it, in a list of tables to skip', array( array(), '' ), clean_used( 'wordfence' ) );
	clean_site( array( 'plugins/updraftplus-more/a.php' => $list, 'themes/updraftplus/a.php' => $list ), array( 'wfhits' ) );
	same( 'used: only this plugin, not one with a longer name, and no theme', array( array( 'the plugin updraftplus-more', 'the theme updraftplus' ), '' ), clean_used( 'wordfence' ) );
	clean_site( array( 'plugins/updraftplus/a.php' => "<?php \$x = 'yarpp_version';" ), $tables, $options );
	same( 'used: and only for the names that were read', array( array( 'the plugin updraftplus' ), '' ), clean_used( 'yarpp' ) );
	clean_site( array( 'far/x.php' => '' ), $tables, $options );
	symlink( WP_CONTENT_DIR . '/far', WP_PLUGIN_DIR . '/linked' );
	same( 'used: a link to another place is not read, so nobody knows', array( array(), 'wp-content/plugins/linked' ), clean_used( 'yarpp' ) );
	clean_site( array(), $tables, $options );
	$GLOBALS['wpdb']->snippets = array( 'echo 1;', "delete_option( 'yarpp_version' );" );
	same( 'used: a snippet in the database', array( array( 'a snippet of code in the database (table ab_snippets)' ), '' ), clean_used( 'yarpp' ) );
	clean_site( array(), $tables, $options + array( 'active_plugins' => array( 'wpcodebox2/wpcodebox2.php' ) ) );
	same( 'used: code in the database that GuardNgin cannot read', array( array(), 'the code that wpcodebox2 keeps in the database' ), clean_used( 'yarpp' ) );
	clean_site( array( 'cache/autoptimize/index.html' => '' ) );
	file_put_contents( WP_PLUGIN_DIR . '/list.php', "<?php is_plugin_active( 'autoptimize/autoptimize.php' );" );
	same( 'used: a question if the plugin is there', array( array(), '' ), clean_used( 'autoptimize' ) );
	file_put_contents( ABSPATH . '.htaccess', "RewriteRule . /wp-content/cache/autoptimize/x\n" );
	same( 'used: a rule of the server', array( array( '.htaccess' ), '' ), clean_used( 'autoptimize' ) );
	unlink( ABSPATH . '.htaccess' );
} );

group( 'clean: a page that shows something of it', static function () {
	$tables = array( 'yarpp_related_cache' );
	$say    = static function ( $pages, $options = array(), $slug = 'yarpp' ) use ( $tables ) {
		clean_site( array(), $tables, array( 'yarpp_version' => '5' ) + $options );
		$GLOBALS['wpdb']->pages = $pages;
		return clean_used( $slug )[0];
	};
	$page = array( 'id' => 12, 'type' => 'page', 'name' => 'About', 'text' => 'Before [yarpp limit="3"] after' );
	same( 'short code: in a page', array( 'the page "About" (its short code)' ), $say( array( $page ) ) );
	same( 'short code: a block in a page', array( 'the page "About" (its short code)' ), $say( array( array( 'text' => '<!-- wp:yarpp/yarpp-block /-->' ) + $page ) ) );
	same( 'short code: in a module of Divi', array( 'the page "About" (its short code)' ), $say( array( array( 'text' => '[et_pb_section][et_pb_text]<p>[yarpp]</p>[/et_pb_text][/et_pb_section]' ) + $page ) ) );
	same( 'short code: beside the page, where Elementor keeps it', array( 'the page "About" (its short code)' ), $say( array( $page + array( 'key' => '_elementor_data' ) ) ) );
	same( 'short code: another kind of entry is named by its number only', array( 'the entry number 12 (enquiry) (its short code)' ), $say( array( array( 'type' => 'enquiry', 'name' => 'Ben Example' ) + $page ) ) );
	same( 'short code: in a widget', array( 'a widget (its short code)' ), $say( array(), array( 'widget_text' => array( 2 => array( 'text' => '[yarpp]' ) ) ) ) );
	same( 'short code: in a setting of another plugin', array( 'the setting et_divi (its short code)' ), $say( array(), array( 'et_divi' => array( 'x' => '[yarpp]' ) ) ) );
	same( 'short code: its own settings, a cache and GuardNgin do not count', array(), $say( array(), array( 'yarpp_x' => '[yarpp]', '_transient_x' => '[yarpp]', 'guardngin_x' => '[yarpp]' ) ) );
	same( 'short code: only the word', array(), $say( array( array( 'text' => 'We used yarpp before.' ) + $page ) ) );
	$GLOBALS['shortcode_tags'] = array( 'yarpp' => 'strlen' );
	same( 'short code: another plugin answers it now', array(), $say( array( $page ) ) );
	unset( $GLOBALS['shortcode_tags'] );
	foreach ( array( 'p.post_content', 'm.meta_value', 'option_value' ) as $down ) {
		clean_site( array(), $tables );
		$GLOBALS['wpdb']->down = $down;
		same( "short code: the database does not answer: $down", array( array(), 'the pages in the database' ), clean_used( 'yarpp' ) );
	}
	$all = array();
	foreach ( GuardNgin_Clean_List::all() as $slug => $p ) {
		foreach ( isset( $p['shows'] ) ? $p['shows'] : array() as $mark ) {
			preg_match( '~^(?:\[\w{3}|wp:[\w-]+/)~', $mark ) || $all[] = "$slug $mark";
		}
	}
	same( 'short code: each one of the list begins like one', array(), $all );
} );

group( 'clean: what Undo of the change to WP Rocket needs', static function () {
	$options = array( 'litespeed.conf.x' => '1' );
	$cache   = static function ( ...$old ) {
		return array( GuardNgin_Cache_Swap::OLD => GuardNgin_Sealed::sealed( GuardNgin_Cache_Swap::OLD, array( 'time' => 1, 'fix' => 'cache-swap', 'old' => $old ) ) );
	};
	clean_site( array(), array( 'litespeed_url' ), $options + $cache( 'litespeed-cache/litespeed-cache.php' ) );
	same( 'cache: it stays while Undo is possible', array( array( 'GuardNgin itself, because Undo can still bring this cache plugin back' ), '' ), clean_used( 'litespeed' ) );
	clean_site( array(), array( 'litespeed_url' ), $options + $cache( 'breeze/breeze.php', 'w3-total-cache/w3-total-cache.php' ) );
	same( 'cache: another plugin is named', array(), clean_used( 'litespeed' )[0] );
	clean_site( array( 'w3tc-config/master.php' => '' ), array(), $cache( 'breeze/breeze.php', 'w3-total-cache/w3-total-cache.php' ) );
	same( 'cache: the second one of two', 1, count( clean_used( 'w3tc' )[0] ) );
	clean_site( array(), array( 'litespeed_url' ), $options );
	same( 'cache: after that it can go', array( array(), '' ), clean_used( 'litespeed' ) );
	$other = array();
	foreach ( array( 'litespeed-cache/litespeed-cache.php' => 'litespeed', 'w3-total-cache/w3-total-cache.php' => 'w3tc', 'wp-super-cache/wp-cache.php' => 'super-cache', 'wp-fastest-cache/wpFastestCache.php' => 'fastest-cache', 'autoptimize/autoptimize.php' => 'autoptimize', 'hummingbird-performance/wp-hummingbird.php' => 'hummingbird' ) as $file => $slug ) {
		$GLOBALS['options'] = $cache( $file ) + $GLOBALS['options'];
		$s                  = GuardNgin_Clean_Proof::begin( array_fill_keys( array_keys( GuardNgin_Clean_List::all() ), array( 'tables' => array(), 'options' => array(), 'jobs' => array(), 'folders' => array() ) ) );
		array( $slug ) === array_keys( $s['used'] ) || $other[] = $file;
	}
	same( 'cache: each plugin that WP Rocket can replace is known here, and only it stays', array(), $other );
} );

group( 'clean: a sign of a break-in, and what a person decided', static function () {
	$p = 'GuardNgin_Clean_Proof';
	clean_site();
	same( 'alarm: none', '', $p::alarm() );
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	same( 'alarm: open', true, false !== strpos( $p::alarm(), 'open sign of a break-in' ) );
	$GLOBALS['options']['guardngin_results']['hacked'] = array( 'time' => time() - 10 * DAY_IN_SECONDS, 'items' => array( GuardNgin_Tools::item( 'hacked-none', 'ok', 'Nothing' ) ) );
	same( 'alarm: not looked for days', true, '' !== $p::alarm() );
	$GLOBALS['options']['guardngin_results'] = array();
	same( 'alarm: never looked', true, '' !== $p::alarm() );
	GuardNgin_Settings::save( array( 'ignored' => array( 'house-old-tables', 'house-gone-yarpp' ) ) );
	same( 'kept: the old point about tables, one plugin, and nothing else', array( true, false, true, false ), array( $p::kept( 'loginizer', 'tables' ), $p::kept( 'loginizer', 'folders' ), $p::kept( 'yarpp' ), $p::kept( 'loginizer' ) ) );
} );

group( 'clean: the points', static function () {
	$look = static function ( $has, ...$more ) {
		$i = GuardNgin_Clean_Look::item( 'yarpp', $has + array( 'tables' => array(), 'options' => array(), 'jobs' => array(), 'folders' => array() ), ...$more );
		return array( $i['status'], $i['fix'], isset( $i['who'] ) ? $i['who'] : '' );
	};
	$light = array( 'options' => array( 'yarpp_version' => 2 ) );
	$heavy = array( 'tables' => array( 'ab_yarpp_related_cache' ) );
	clean_site();
	same( 'point: settings wait for their night', array( 'info', '', '' ), $look( $light ) );
	same( 'point: tables too, without a click', array( 'info', '', '' ), $look( $heavy + $light ) );
	same( 'point: somebody uses it', array( 'info', '', '' ), $look( $heavy, array( 'the theme theme' ) ) );
	same( 'point: not all could be read', array( 'info', '', 'team' ), $look( $heavy, array(), 'wp-content/plugins/x' ) );
	same( 'point: only things that cannot be copied are no notice here', array( 'ok', '', '' ), $look( array( 'stay' => array( 'folder wp-content/x' => 'it is very large' ) ) ) );
	GuardNgin_Clean::saw( array( 'yarpp' ) );
	same( 'seen: today', true, GuardNgin_Clean::since( 'yarpp' ) > time() - 5 );
	$old = $GLOBALS['options'];

	$GLOBALS['options'][ GuardNgin_Clean::SEEN ] = array( 'yarpp' => time() - 31 * DAY_IN_SECONDS );
	GuardNgin_Clean::saw( array( 'yarpp', 'loginizer' ) );
	same( 'seen: the first day stays', array( true, true ), array( GuardNgin_Clean::since( 'yarpp' ) < time() - 30 * DAY_IN_SECONDS, GuardNgin_Clean::since( 'loginizer' ) > time() - 5 ) );
	// A time zone in which it is night now.
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	$GLOBALS['options']['gmt_offset'] = 1;
	for ( $h = -11; $h <= 12 && ! GuardNgin_Schedule::is_night(); $h++ ) {
		$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
	}
	same( 'point: the test found a night', true, GuardNgin_Schedule::is_night() );
	GuardNgin_Runner::$timed = false;
	same( 'point: it is time, but a person looks at the page', array( 'info', '', '' ), $look( $light ) );
	GuardNgin_Runner::$timed = true;
	same( 'point: at night it goes by itself', array( 'fix', 'clean-yarpp', '' ), $look( $light ) );
	same( 'point: tables and folders too', array( 'fix', 'clean-yarpp', '' ), $look( $light + $heavy + array( 'folders' => array( 'x' ) ) ) );
	$GLOBALS['options'][ GuardNgin_Clean::SEEN ] = array();
	same( 'point: nobody knows since when, so the time is noted now, and it waits', array( array( 'info', '', '' ), true ), array( $look( $light ), GuardNgin_Clean::since( 'yarpp' ) > time() - 5 ) );
	$GLOBALS['options'][ GuardNgin_Clean::SEEN ] = array( 'yarpp' => time() - HOUR_IN_SECONDS );
	same( 'point: gone for an hour, and somebody changed something in the plugins today', array( 'info', '', '' ), $look( $light ) );
	$GLOBALS['options'][ GuardNgin_Clean::SEEN ] = array( 'yarpp' => time() - 25 * HOUR_IN_SECONDS );
	same( 'point: a day is enough', array( 'fix', 'clean-yarpp', '' ), $look( $light ) );
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	same( 'point: not while there is a sign of a break-in', array( 'info', '', '' ), $look( $light + $heavy ) );
	GuardNgin_Runner::$timed = false;
	$GLOBALS['zone']         = $zone;

	$GLOBALS['options'] = $old;
	GuardNgin_Settings::save( array( 'ignored' => array( 'house-old-tables' ) ) );
	same( 'point: tables that somebody keeps', array( 'info', '', '' ), $look( $heavy ) );
	$GLOBALS['options'] = $old;
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-yarpp' => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
	same( 'point: somebody took it back, and a person still has the button', array( 'info', 'clean-yarpp', '' ), $look( $heavy + $light ) );
	same( 'numbers', array( '1 table', '2 tables and 1 folder', '3 tables, 1 setting and 2 timed jobs', '' ), array_map( array( 'GuardNgin_Clean_Look', 'count' ), array( array( 'tables' => 1 ), array( 'tables' => 2, 'folders' => 1 ), array( 'tables' => 3, 'options' => 1, 'jobs' => 2 ), array() ) ) );
} );

group( 'clean: words on the buttons', static function () {
	clean_site();
	$button = array( 'GuardNgin_Words', 'button' );
	same( 'button: short, and the title of the fix has the name', array( 'Clean up', 'Clean up after Wordfence' ), array( $button( 'clean-wordfence' ), GuardNgin_Fixes::all()['clean-wordfence']['title'] ) );
	same( 'button: the others say what they do', array( 'Remove ManageWP', 'Keep ManageWP', GuardNgin_Fixes::all()['clean-old-cf7']['title'] ), array( $button( 'clean-managewp' ), $button( 'managewp-keep' ), $button( 'clean-old-cf7' ) ) );
	$ask = new ReflectionMethod( 'GuardNgin_Board', 'fix_button' );
	PHP_VERSION_ID < 80100 && $ask->setAccessible( true );
	$html = $ask->invoke( null, 'clean-wordfence', GuardNgin_Clean_Look::item( 'wordfence', array( 'tables' => array( 'ab_wfhits' ), 'folders' => array(), 'options' => array(), 'jobs' => array() ) ) + array( 'module' => 'housekeeping' ) );
	same( 'button: a screen reader hears which plugin, and the page asks with its name', array( 1, 1 ), array( preg_match( '~>Clean up<span class="screen-reader-text">: [^<]*Wordfence~', $html ), preg_match( '~data-ask="Delete what Wordfence left behind\?"~', $html ) ) );
} );

group( 'clean: ManageWP', static function () {
	clean_site();
	same( 'ManageWP: not there', array(), GuardNgin_Clean_Look::managewp() );
	clean_site( array( 'plugins/worker/init.php' => '<?php' ), array(), array( 'active_plugins' => array( 'worker/init.php' ) ) );
	$i = GuardNgin_Clean_Look::managewp()[0];
	// lane 156: it goes by itself on every website, and a backup comes first, see test-goes.php.
	same( 'ManageWP: waits for a backup, with the button to keep it', array( 'ManageWP goes by itself, but not yet', '', array( 'managewp-keep' ) ), array( $i['title'], $i['fix'], $i['fixes'] ) );
	$ask = new ReflectionMethod( 'GuardNgin_Board', 'fix_button' );
	PHP_VERSION_ID < 80100 && $ask->setAccessible( true );
	$ask = static function ( $fix ) use ( $ask, $i ) {
		return preg_match( '~data-ask="([^"]*)"~', $ask->invoke( null, $fix, $i + array( 'module' => 'housekeeping' ) ), $m ) ? html_entity_decode( $m[1] ) : null;
	};
	same( 'ManageWP: "Keep" does not ask the question of "Remove"', array( 'Remove ManageWP from this website?', 'Keep ManageWP?' ), array( $ask( 'clean-managewp' ), $ask( 'managewp-keep' ) ) );
	GuardNgin_Clean::keep_worker();
	same( 'ManageWP: somebody keeps it', array( 'info', '' ), array( GuardNgin_Clean_Look::managewp()[0]['status'], GuardNgin_Clean_Look::managewp()[0]['fix'] ) );
	$GLOBALS['options']['guardngin_results']['housekeeping'] = array( 'time' => time(), 'items' => GuardNgin_Clean_Look::managewp() );
	GuardNgin_Clean::undo( array( 'fix' => 'managewp-keep', 'new' => array() ) );
	same( 'ManageWP: Undo of that, and at once on the dashboard', array( 'ask', 'ask' ), array( GuardNgin_Clean_Look::managewp()[0]['status'], GuardNgin_Runner::results()['housekeeping']['items'][0]['status'] ) );
} );

group( 'clean: History promises only what is in the copy', static function () {
	$say = new ReflectionMethod( 'GuardNgin_Clean', 'deleted' );
	PHP_VERSION_ID < 80100 && $say->setAccessible( true );
	$job = array( 'slug' => 'wordfence', 'worker' => false, 'moved' => false, 'whole' => array(), 'pages' => array(), 'done' => time(), 'plugins' => array(), 'stay' => array(), 'things' => array( array( 'kind' => 'options', 'name' => array( 'a' ), 'went' => 1 ) ) );
	same( 'all of it comes back', 1, preg_match( '~, and Undo puts everything back\.$~', $say->invoke( null, $job ) ) );
	$job = array_merge( $job, array( 'slug' => 'managewp', 'worker' => true ) );
	$job['things'][] = array( 'kind' => 'secrets', 'name' => array( 'k' ), 'went' => 1 );
	$is = $say->invoke( null, $job );
	same( 'the keys of ManageWP do not', array( 0, 1, 1 ), array( preg_match( '~everything~', $is ), preg_match( '~and Undo puts back what is in it\.~', $is ), preg_match( '~never kept\.$~', $is ) ) );
} );

group( 'clean: folders', static function () {
	$f = 'GuardNgin_Clean_Files';
	clean_site( array( 'x/a.js' => 'one', 'x/b/c.css' => str_repeat( 'two', 400000 ), 'x/b/empty.txt' => '' ) );
	$x = WP_CONTENT_DIR . '/x';
	chmod( $x . '/a.js', 0600 );
	touch( $x . '/a.js', 1500000000 );
	same( 'folder: only files that the plugin writes', array( true, 'there is a file in it that this plugin does not write' ), array( is_array( $f::paths( $x, '[\w/]+\.(?:js|css|txt)' ) ), $f::paths( $x, '[\w/]+\.js' ) ) );
	$parts = array();
	$after = array();
	do {
		$p       = $f::portion( $x, $after );
		$parts[] = $p;
		$after   = $p['last'];
	} while ( $p['more'] );
	same( 'folder: a large file is in several parts', true, count( $parts ) > 1 );
	same( 'folder: its place', true, '' !== $f::place() && is_file( WP_CONTENT_DIR . '/guardngin/clean/.htaccess' ) );
	$new = WP_CONTENT_DIR . '/guardngin/clean/new';
	foreach ( $parts as $p ) {
		$f::fill( $new, $p['raw'] );
		$f::fill( $new, $p['raw'] );
	}
	$after = array();
	$sums  = array();
	foreach ( $parts as $p ) {
		$back   = $f::portion( $new, $after, $p['n'] );
		$after  = $back['last'];
		$sums[] = $back['sum'];
	}
	same( 'folder: back byte for byte, with rights and time', array_column( $parts, 'sum' ), $sums );
	same( 'folder: a folder outside its own place is refused', array( false, true ), array( $f::delete( $x ), is_file( $x . '/a.js' ) ) );
	same( 'folder: deleted', array( true, false ), array( $f::delete( $new ), file_exists( $new ) ) );
	same( 'folder: a part cannot write outside', false, $f::fill( $new, serialize( array( array( '../y.php', 0644, 1, 1, 0, 'x' ) ) ) ) );
	symlink( $x . '/a.js', $x . '/b/link' );
	same( 'folder: with a link in it nothing is touched', 'there is a link to another place in it', $f::paths( $x ) );
	$f::leave();
	same( 'folder: its place goes when it is empty', false, is_dir( WP_CONTENT_DIR . '/guardngin/clean' ) );
} );

defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );
group( 'clean: the request that updates GuardNgin has the old list of files', static function () {
	$names = array( '', '_Timer', '_List', '_Copy', '_Files', '_Proof', '_Look', '_Moved' );
	foreach ( array( 'checks/housekeeping.php', 'class-guardngin-fixes.php' ) as $file ) {
		$code = "error_reporting( -1 ); define( 'ABSPATH', '/' ); define( 'GUARDNGIN_BASENAME', 'guardngin/guardngin.php' ); function get_option( \$a, \$b = false ) { return \$b; } function is_multisite() { return false; } require " . var_export( GUARDNGIN_DIR . 'includes/' . $file, true ) . '; foreach ( ' . var_export( $names, true ) . " as \$c ) { echo (int) class_exists( 'GuardNgin_Clean' . \$c, false ); }";
		same( 'update: brings the new classes along: ' . $file, str_repeat( '1', count( $names ) ), trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -r ' . escapeshellarg( $code ) ) ) );
	}
} );

group( 'clean: the size of a table', static function () {
	clean_site();
	foreach ( array( '86400' => array( 'SHOW', 'SET 0', 'SIZE', 'SET 86400' ), '' => array( 'SHOW', 'SIZE' ) ) as $days => $want ) {
		$GLOBALS['wpdb'] = new class() extends Clean_Db {
			public $days = '';
			public $did  = array();
			public function get_row( $q = null, $how = '' ) {
				$show        = is_string( $q ) && 0 === strpos( $q, 'SHOW VARIABLES' );
				$this->did[] = $show ? 'SHOW' : 'SIZE';
				return $show && '' !== $this->days ? array( 'information_schema_stats_expiry', $this->days ) : null;
			}
			public function query( $q ) {
				$this->did[] = preg_replace( '~^SET SESSION information_schema_stats_expiry =~', 'SET', $q );
				return 0;
			}
		};
		$GLOBALS['wpdb']->days = (string) $days;
		GuardNgin_Clean_Copy::shape( 'ab_big' );
		same( 'size: ' . ( $days ? 'MySQL gives the one of now, and its setting is as before' : 'MariaDB does not know the setting' ), $want, $GLOBALS['wpdb']->did );
	}
	clean_site();
} );

/** Tables of these sizes in MB. */
class Clean_Sizes extends Clean_Db {
	public $sizes = array();
	public function get_row( $q = null, $how = '' ) {
		if ( is_string( $q ) ) {
			return preg_match( '~^SHOW CREATE TABLE `(\w+)`~', $q, $m ) ? array( $m[1], "CREATE TABLE `$m[1]` (" ) : null;
		}
		return false !== strpos( $q[0], 'information_schema.TABLES' ) ? array( 'kind' => 'BASE TABLE', 'engine' => 'InnoDB', 'n' => 1, 'size' => $this->sizes[ $q[1][0] ] * MB_IN_BYTES ) : null;
	}
	public function get_var( $q ) {
		return is_array( $q ) && false !== strpos( $q[0], 'information_schema' ) ? '0' : parent::get_var( $q );
	}
	public function get_results( $q = null ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'information_schema.COLUMNS' ) ) {
			return array( array( 'name' => 'id', 'type' => 'int', 'charset' => null, 'extra' => '' ) );
		}
		return is_string( $q ) && 0 === strpos( $q, 'SHOW INDEX' ) ? array( array( 'Key_name' => 'PRIMARY', 'Column_name' => 'id', 'Non_unique' => 0, 'Sub_part' => null, 'Null' => '' ) ) : parent::get_results( $q );
	}
}
group( 'clean: a table that is too large for the copy stays, also with a complete backup', static function () {
	clean_site( array( 'updraft/backup_2026-12-01-0000_Site_0123456789ab-db.gz' => 'x' ) );
	$GLOBALS['wpdb']        = new Clean_Sizes();
	$GLOBALS['wpdb']->sizes = array( 'ab_a' => 120, 'ab_b' => 120, 'ab_c' => 40, 'ab_d' => 201 );
	$say = static function ( ...$tables ) {
		return array_map( static function ( $shape ) {
			return is_array( $shape ) ? 'goes' : $shape;
		}, GuardNgin_Clean::shapes( 'wordfence', $tables ) );
	};
	$no  = 'too large for an own copy';
	same( 'large: alone', array( 'ab_d' => $no ), $say( 'ab_d' ) );
	same( 'large: together, and a small one still goes', array( 'ab_a' => 'goes', 'ab_b' => $no, 'ab_c' => 'goes' ), $say( 'ab_a', 'ab_b', 'ab_c' ) );
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-wordfence' => array( 'why' => 'failed', 'time' => time(), 'message' => "Nothing was deleted: table ab_a ($no).", 'until' => 0 ) );
	same( 'large: only its packed copy was, and that is known after a try', array( 'ab_a' => $no, 'ab_c' => 'goes' ), $say( 'ab_a', 'ab_c' ) );
	// Saved by a version before 1.5.3.
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['clean-wordfence']['message'] = 'Nothing was deleted: table ab_a (too large for an own copy, Innovative Hub does it with a full copy of its own).';
	same( 'large: and after a try of an older version', array( 'ab_a' => $no, 'ab_c' => 'goes' ), $say( 'ab_a', 'ab_c' ) );
	$i = GuardNgin_Clean_Look::item( 'wordfence', array( 'tables' => array(), 'options' => array(), 'jobs' => array(), 'folders' => array(), 'stay' => array( 'table ab_d' => $no ) ) );
	same( 'large: only told, and to our team', array( 'ok', '', 1, true ), array( $i['status'], $i['fix'], count( $i['facts'] ), false !== strpos( $i['team'], "table ab_d ($no)" ) ) );
} );

group( 'clean: what a person took back stays so', static function () {
	clean_site();
	$stop = new ReflectionMethod( 'GuardNgin_Fixes', 'stop' );
	PHP_VERSION_ID < 80100 && $stop->setAccessible( true );
	$why = static function ( ...$x ) use ( $stop ) {
		$x && $stop->invoke( null, 'clean-yarpp', ...$x );
		$off = GuardNgin_Fixes::off( 'clean-yarpp' );
		return $off ? $off['why'] : '';
	};
	same( 'undone: written down', 'undone', $why( 'undone' ) );
	same( 'undone: a click that was refused does not change it', 'undone', $why( 'failed', 'No.', time() - 1 ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array( 'c1' => array( 'slug' => 'yarpp', 'state' => 'run' ) );
	same( 'undone: a clean-up that only started does not change it', 'undone', $why( '' ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array( 'c1' => array( 'slug' => 'yarpp', 'state' => 'done' ) );
	same( 'undone: one that worked does', '', $why( '' ) );
	same( 'failed: as before', array( 'failed', '' ), array( $why( 'failed', 'No.' ), $why( '' ) ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array();
	// The whole way: the page of before is still open, and the click is refused.
	$why( 'undone' );
	$GLOBALS['options']['guardngin_results'] = array();
	GuardNgin_Fixes::apply( 'clean-yarpp', 'tester' );
	same( 'undone: after a refused click the point still says it', array( 'undone', 'failed' ), array( $why(), empty( array_slice( GuardNgin_Fixes::log(), -1 )[0]['ok'] ) ? 'failed' : 'ok' ) );
} );

// ---------------------------------------------------------------- 1.5.4: the clean-up never loses a copy.

if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
	function wp_clean_plugins_cache() {}
}
if ( ! function_exists( 'wp_login_url' ) ) {
	function wp_login_url() {
		return 'https://www.example.com/wp-login.php';
	}
}

if ( ! function_exists( '_set_cron_array' ) ) {
	/** What is there only as name => time stays so, see gn_cron_list(). */
	function _set_cron_array( $all ) {
		$own = array_filter( $GLOBALS['cron'], 'is_numeric' );
		foreach ( $all as $time => $hooks ) {
			if ( array_filter( $hooks ) ) {
				$own[ $time ] = array_filter( $hooks );
			}
		}
		$GLOBALS['cron'] = $own;
		return true;
	}
}
if ( ! function_exists( 'wp_unschedule_event' ) ) {
	function wp_unschedule_event( $time, $hook, $args = array() ) {
		unset( $GLOBALS['cron'][ $time ][ $hook ][ md5( serialize( $args ) ) ] );
		if ( isset( $GLOBALS['cron'][ $time ] ) && ! array_filter( $GLOBALS['cron'][ $time ] ) ) {
			unset( $GLOBALS['cron'][ $time ] );
		}
		return true;
	}
}

/** A database in which a whole clean-up can run: tables with rows, the copies, and the settings of $GLOBALS['options']. */
class Clean_Jobs extends Clean_Db {
	/** Table => rows of id and text. */
	public $rows = array();
	/** Table => time of the last write, as the database tells it. */
	public $written = array();
	/** "job|thing|part" => n, sum, data. */
	public $copies = array();
	/** Table => its next number, and its size. */
	public $next = array();
	public $size = array();
	/** Questions with this in them get no answer. */
	public $mute = '';
	/** Somebody deleted the whole table with the copies. */
	public $no_table = false;
	/** Every change. */
	public $did = array();
	public function prepare( $sql, ...$args ) {
		if ( preg_match( '~^SHOW TABLES|LIKE~', $sql ) ) {
			return parent::prepare( $sql, ...$args );
		}
		if ( array_filter( $args, static function ( $v ) {
			return in_array( $v, array( 'active_plugins', 'active_sitewide_plugins' ), true );
		} ) ) {
			return parent::prepare( $sql, ...$args ); // See GuardNgin_Plugin_List: the list is an array here.
		}
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback( '~%[sd]~', static function ( $m ) use ( &$args ) {
			$v = array_shift( $args );
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( $v ) . "'";
		}, $sql );
	}
	public function get_col_charset() {
		return 'utf8mb4';
	}
	/** Rows of the copy that a question is about, in the order of its key. */
	private function copies( $sql ) {
		$out = array();
		foreach ( $this->copies as $key => $row ) {
			list( $job, $thing, $part ) = explode( '|', $key );
			foreach ( array( 'job' => "'$job'", 'thing' => $thing, 'part' => $part ) as $name => $v ) {
				if ( preg_match( "~\b$name = ('\w+'|\d+)~", preg_replace( '~IF\(.*?\)~', '', $sql ), $m ) && $m[1] !== $v ) {
					continue 2;
				}
			}
			$out[ $key ] = array( 'job' => $job, 'thing' => (int) $thing ) + $row;
		}
		uksort( $out, 'strnatcmp' );
		return $out;
	}
	/** All answers, as rows with names. Null = this is a question for the parent. */
	private function ask( $sql ) {
		$this->last_error = '';
		if ( $this->mute && false !== strpos( $sql, $this->mute ) ) {
			$this->last_error = 'gone away';
			return array();
		}
		if ( $this->no_table && false !== strpos( $sql, 'ab_guardngin_copy' ) ) {
			$this->last_error = false === strpos( $sql, 'information_schema' ) ? 'no such table' : '';
			return $this->last_error ? array() : array( array( 'c' => '0' ) );
		}
		if ( false !== strpos( $sql, 'information_schema_stats_expiry' ) ) {
			return array( array( 'Variable_name' => 'information_schema_stats_expiry', 'Value' => '86400' ) );
		}
		if ( preg_match( "~^SELECT 1 AS here, .*option_name = '(\w+)'~", $sql, $m ) ) {
			return array( array( 'here' => '1', 'v' => isset( $GLOBALS['options'][ $m[1] ] ) ? serialize( $GLOBALS['options'][ $m[1] ] ) : null ) );
		}
		if ( 0 === strpos( $sql, 'SELECT @@SESSION' ) ) {
			return array( array( 'm' => '', 'z' => 'SYSTEM', 'f' => '1' ) );
		}
		if ( 0 === strpos( $sql, 'SHOW VARIABLES' ) || 0 === strpos( $sql, 'SELECT @@max' ) ) {
			return array();
		}
		if ( preg_match( '~^SHOW CREATE TABLE `(\w+)`~', $sql, $m ) ) {
			return isset( $this->tables[ $m[1] ] ) ? array( array( 't' => $m[1], 'c' => "CREATE TABLE `$m[1]` (`id` int, `t` text, PRIMARY KEY (`id`))" . ( isset( $this->next[ $m[1] ] ) ? ' ENGINE=InnoDB AUTO_INCREMENT=' . $this->next[ $m[1] ] : '' ) ) ) : array();
		}
		if ( 0 === strpos( $sql, 'SHOW INDEX' ) ) {
			return array( array( 'Key_name' => 'PRIMARY', 'Column_name' => 'id', 'Non_unique' => 0, 'Sub_part' => null, 'Null' => '' ) );
		}
		if ( preg_match( "~information_schema\.TABLES .*TABLE_NAME = '(\w+)'~", $sql, $m ) ) {
			$is = isset( $this->tables[ $m[1] ] ) || ( 'ab_guardngin_copy' === $m[1] && $this->copies );
			if ( false !== strpos( $sql, 'COUNT(*)' ) ) {
				return array( array( 'c' => $is ? '1' : '0' ) );
			}
			return $is ? array( array( 'kind' => 'BASE TABLE', 'engine' => 'InnoDB', 'n' => 1, 'size' => isset( $this->size[ $m[1] ] ) ? $this->size[ $m[1] ] : 100, 't' => isset( $this->written[ $m[1] ] ) ? (string) $this->written[ $m[1] ] : null ) ) : array();
		}
		if ( preg_match( '~information_schema\.TABLES .*TABLE_NAME IN \((.*)\)~', $sql, $m ) ) {
			$out = array();
			foreach ( array_intersect( array_keys( $this->tables ), explode( "', '", trim( $m[1], " '" ) ) ) as $name ) {
				$out[] = array( 'name' => $name, 't' => isset( $this->written[ $name ] ) ? (string) $this->written[ $name ] : null );
			}
			return $out;
		}
		if ( false !== strpos( $sql, 'information_schema.COLUMNS' ) ) {
			return array( array( 'name' => 'id', 'type' => 'int', 'charset' => null, 'extra' => '' ), array( 'name' => 't', 'type' => 'text', 'charset' => 'utf8mb4', 'extra' => '' ) );
		}
		if ( false !== strpos( $sql, 'information_schema' ) ) {
			return array( array( 'c' => '0' ) );
		}
		if ( false !== strpos( $sql, 'FROM `ab_guardngin_copy`' ) ) {
			$all = $this->copies( $sql );
			if ( false !== strpos( $sql, 'GROUP BY job' ) || false !== strpos( $sql, 'DISTINCT job' ) ) {
				$out = array();
				foreach ( $all as $r ) {
					$out[ $r['job'] ] = array( 'job' => $r['job'], 't' => (string) ( 1000000 === $r['thing'] ? $r['n'] : ( isset( $out[ $r['job'] ] ) ? $out[ $r['job'] ]['t'] : 0 ) ) );
				}
				return array_values( $out );
			}
			if ( false !== strpos( $sql, 'COUNT(*)' ) ) {
				return array( array( 'c' => (string) count( $all ) ) );
			}
			return 0 === strpos( $sql, 'SELECT SUM' ) ? array( array( 'c' => '0' ) ) : array_map( static function ( $r ) {
				return array_intersect_key( $r, array( 'n' => 1, 'sum' => 1, 'data' => 1 ) );
			}, array_values( $all ) );
		}
		if ( preg_match( '~option_name IN \(([^)]*)\)~', $sql, $m ) ) {
			$out = array();
			foreach ( array_intersect_key( $GLOBALS['options'], array_flip( explode( "', '", trim( $m[1], " '" ) ) ) ) as $name => $v ) {
				$out[] = array( 'option_name' => $name, 'v' => is_scalar( $v ) ? (string) $v : serialize( $v ), 'autoload' => 'on' );
			}
			return $out;
		}
		if ( preg_match( '~FROM `(ab_\w+)`~', $sql, $m ) && isset( $this->rows[ $m[1] ] ) ) {
			$rows = $this->rows[ $m[1] ];
			if ( preg_match( '~`id` > (\d+)~', $sql, $w ) ) {
				$rows = array_values( array_filter( $rows, static function ( $r ) use ( $w ) {
					return (int) $r[0] > (int) $w[1];
				} ) );
			}
			if ( false !== strpos( $sql, 'COUNT(*)' ) ) {
				return array( array( 'c' => (string) ( strpos( $sql, 'LIMIT 1 )' ) ? min( 1, count( $rows ) ) : count( $rows ) ) ) );
			}
			return array_map( static function ( $r ) use ( $sql ) {
				return false !== strpos( $sql, 'OCTET_LENGTH' ) ? array( 's' => (string) strlen( $r[1] ) ) : array( 'id' => (string) $r[0], 't' => $r[1] );
			}, preg_match( '~LIMIT (\d+)$~', $sql, $l ) ? array_slice( $rows, 0, (int) $l[1] ) : $rows );
		}
		return null;
	}
	public function get_row( $q = null, $how = '' ) {
		$all = is_string( $q ) ? $this->ask( $q ) : null;
		return $all ? ( ARRAY_N === $how ? array_values( $all[0] ) : $all[0] ) : null;
	}
	public function get_var( $q ) {
		$all = is_string( $q ) ? $this->ask( $q ) : null;
		if ( is_array( $q ) && preg_match( '~^SHOW TABLES~', $q[0] ) && false !== strpos( $q[1][0], 'guardngin' ) ) {
			return $this->no_table ? null : 'ab_guardngin_copy';
		}
		if ( is_array( $q ) && false !== strpos( $q[0], 'information_schema' ) ) {
			return '0';
		}
		return null === $all ? parent::get_var( $q ) : ( $all ? array_values( $all[0] )[0] : null );
	}
	public function get_col( $q ) {
		$all = is_string( $q ) ? $this->ask( $q ) : null;
		return null === $all ? parent::get_col( $q ) : array_map( static function ( $r ) {
			return array_values( $r )[0];
		}, $all );
	}
	public function get_results( $q = null, $how = '' ) {
		$all = is_string( $q ) ? $this->ask( $q ) : null;
		return null === $all ? parent::get_results( $q ) : ( ARRAY_N === $how ? array_map( 'array_values', $all ) : $all );
	}
	public function query( $q ) {
		$this->last_error = '';
		if ( is_array( $q ) ) {
			return parent::query( $q );
		}
		if ( 0 === strpos( $q, 'SET ' ) ) {
			return 0;
		}
		$this->did[] = substr( $q, 0, 60 );
		if ( $this->mute && false !== strpos( $q, $this->mute ) ) {
			$this->last_error = 'gone away';
			return false;
		}
		if ( $this->no_table && false !== strpos( $q, 'ab_guardngin_copy' ) ) {
			$this->no_table   = 0 !== strpos( $q, 'CREATE TABLE' );
			$this->last_error = $this->no_table ? 'no such table' : '';
			return $this->no_table ? false : 0;
		}
		if ( preg_match( "~^REPLACE INTO `ab_guardngin_copy` .* VALUES \( '(\w+)', (\d+), (\d+), (\d+), '(\w+)', x'(\w+)' \)$~", $q, $m ) ) {
			$this->copies[ "$m[1]|$m[2]|$m[3]" ] = array( 'n' => $m[4], 'sum' => $m[5], 'data' => hex2bin( $m[6] ) );
			return 1;
		}
		if ( 0 === strpos( $q, 'DELETE FROM `ab_guardngin_copy`' ) ) {
			$go           = $this->copies( $q );
			$go           = array_slice( strpos( $q, 'ORDER BY thing, part' ) ? $go : array_reverse( $go, true ), 0, 50, true );
			$this->copies = array_diff_key( $this->copies, $go );
			return count( $go );
		}
		if ( 0 === strpos( $q, 'RENAME TABLE' ) ) {
			preg_match_all( '~`(\w+)` TO `(\w+)`~', $q, $m, PREG_SET_ORDER );
			foreach ( $m as $x ) {
				if ( ! isset( $this->tables[ $x[1] ] ) || isset( $this->tables[ $x[2] ] ) ) {
					return false;
				}
			}
			foreach ( $m as $x ) {
				foreach ( array( 'tables', 'rows', 'written' ) as $what ) {
					if ( isset( $this->{$what}[ $x[1] ] ) ) {
						$this->{$what}[ $x[2] ] = $this->{$what}[ $x[1] ];
						unset( $this->{$what}[ $x[1] ] );
					}
				}
			}
			return 0;
		}
		if ( preg_match( '~^DROP TABLE IF EXISTS `(\w+)`~', $q, $m ) ) {
			unset( $this->tables[ $m[1] ], $this->rows[ $m[1] ], $this->written[ $m[1] ] );
			return 0;
		}
		if ( preg_match( '~^CREATE TABLE `(\w+)`~', $q, $m ) ) {
			$this->tables[ $m[1] ] = 1;
			$this->rows[ $m[1] ]   = array();
			return 0;
		}
		if ( preg_match( '~^REPLACE INTO `(\w+)`~', $q, $m ) ) {
			preg_match_all( "~\((\d+),(?:_utf8mb4 x'(\w*)'|'')\)~", $q, $rows, PREG_SET_ORDER );
			foreach ( $rows as $r ) {
				$this->rows[ $m[1] ][] = array( $r[1], isset( $r[2] ) ? hex2bin( $r[2] ) : '' );
			}
			$this->written[ $m[1] ] = time();
			return count( $rows );
		}
		if ( preg_match( "~^DELETE FROM ab_options WHERE option_name = '(\w+)'~", $q, $m ) ) {
			unset( $GLOBALS['options'][ $m[1] ] );
			return 1;
		}
		if ( preg_match( "~^INSERT IGNORE INTO ab_options .* SELECT '(\w+)', .*x'(\w+)'~", $q, $m ) ) {
			$GLOBALS['options'] += array( $m[1] => hex2bin( $m[2] ) );
			return 1;
		}
		return 0;
	}
}

/**
 * A website on which Wordfence is gone since 40 days: two tables, a folder and a setting.
 *
 * @param array $options More settings.
 * @return Clean_Jobs
 */
function clean_wordfence( $options = array() ) {
	clean_site( array( 'wflogs/rules.php' => 'rules', 'wflogs/ips.php' => 'ips' ), array(), $options + array( 'wordfence_version' => '7.11', GuardNgin_Clean::SEEN => array( 'wordfence' => time() - 40 * DAY_IN_SECONDS ) ) );
	foreach ( array( 'rules', 'ips' ) as $file ) {
		touch( WP_CONTENT_DIR . "/wflogs/$file.php", time() - 50 * DAY_IN_SECONDS );
	}
	$db = new Clean_Jobs();
	foreach ( array( 'options', 'posts', 'wfhits', 'wfconfig' ) as $t ) {
		$db->tables[ "ab_$t" ] = 1;
	}
	$db->rows        = array( 'ab_wfhits' => array( array( 1, 'one' ), array( 2, 'two' ) ), 'ab_wfconfig' => array( array( 5, 'five' ) ) );
	$GLOBALS['wpdb'] = $db;
	$GLOBALS['types']  = array();
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html>Hello</html>' );
	};
	GuardNgin_Clean::$pause = null;
	return $db;
}

/** At a place of the clean-up, something happens once. */
function clean_at( $place, $do ) {
	$n                      = 0;
	GuardNgin_Clean::$pause = static function ( $name ) use ( $place, $do, &$n ) {
		if ( $name === $place && ! $n++ ) {
			$do();
		}
	};
}

/** What is there of Wordfence. */
function clean_left() {
	$db  = $GLOBALS['wpdb'];
	$old = array_filter( array_keys( $db->tables ), static function ( $t ) {
		return false !== strpos( $t, 'guardngin_old' );
	} );
	$dir = WP_CONTENT_DIR . '/wflogs';
	return array(
		'tables'  => array_values( array_intersect( array( 'ab_wfhits', 'ab_wfconfig' ), array_keys( $db->tables ) ) ),
		'folder'  => is_dir( $dir ) ? dir_names( $dir ) : array(),
		'setting' => isset( $GLOBALS['options']['wordfence_version'] ) ? $GLOBALS['options']['wordfence_version'] : '',
		'aside'   => count( $old ),
	);
}
const CLEAN_ALL  = array( 'tables' => array( 'ab_wfhits', 'ab_wfconfig' ), 'folder' => array( 'ips.php', 'rules.php' ), 'setting' => '7.11', 'aside' => 0 );
const CLEAN_NONE = array( 'tables' => array(), 'folder' => array(), 'setting' => '', 'aside' => 0 );

/** Two looks, the second one a day later: only then a copy goes. */
function clean_over( $time = 0 ) {
	$time = $time ? $time : time();
	GuardNgin_Clean::expire( $time );
	GuardNgin_Clean::expire( $time + DAY_IN_SECONDS );
}

/** PHP is killed at this place. */
function clean_kill( $place ) {
	clean_at( $place, static function () {
		throw new RuntimeException( 'PHP was killed here.' );
	} );
}

/** Undo of the line that a job has. */
function clean_undo( $key ) {
	return GuardNgin_Clean::undo( array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => array( 'job' => $key ) ) );
}

/** From now on no page of the website opens. */
function clean_broken() {
	$GLOBALS['server'] = static function () {
		return array( 'code' => 500, 'headers' => array(), 'body' => '' );
	};
}

/** End what a test of a clean-up changed. */
function clean_end() {
	GuardNgin_Clean::$pause = null;
	unset( $GLOBALS['server'], $GLOBALS['types'] );
	clean_site();
}

group( 'clean: a whole clean-up, and Undo', static function () {
	$db = clean_wordfence();
	$r  = GuardNgin_Clean::start( 'wordfence', false );
	same( 'whole: all of it went, and it says so', array( true, CLEAN_NONE, true ), array( $r['ok'], clean_left(), 0 === strpos( $r['message'], 'Deleted what Wordfence left behind: 2 tables, 1 folder and 1 setting. The website was tested. A copy stays until ' ) ) );
	$r = GuardNgin_Clean::undo( array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => $r['new'] ) );
	same( 'whole: Undo brings all of it back', array( true, CLEAN_ALL, array( array( '1', 'one' ), array( '2', 'two' ) ) ), array( $r['ok'], clean_left(), $db->rows['ab_wfhits'] ) );
	same( 'whole: and its copy is not needed any more', array( array(), array() ), array( $db->copies, GuardNgin_Clean::jobs() ) );
	clean_end();
} );

group( 'clean: a copy never goes because the list of jobs is not there', static function () {
	$made = static function ( $days ) {
		$db = clean_wordfence();
		$r  = GuardNgin_Clean::start( 'wordfence', false );
		// The days go by: for the job, and for the note beside its copy.
		$key = $r['new']['job'];
		$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['done'] -= $days * DAY_IN_SECONDS;
		$job = $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ];
		isset( $db->copies[ "$key|1000000|0" ] ) && GuardNgin_Clean_Copy::note( $key, $job, $job['done'] );
		return array( $db, $key, array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => $r['new'] ) );
	};
	list( $db, $key ) = $made( 5 );
	$all  = $db->copies;
	$jobs = $GLOBALS['options'][ GuardNgin_Clean::JOBS ];
	// WordPress gives "not there" for an option that the database did not give.
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	$db->mute = 'ab_options';
	GuardNgin_Clean::expire();
	same( 'copy: the list cannot be read, so nothing is deleted', array( array_keys( $all ), false ), array( array_keys( $db->copies ), isset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] ) ) );
	$db->mute = '';
	GuardNgin_Clean::expire();
	same( 'copy: the list is gone, and the copy brings its job back', array( array_keys( $all ), array( $key ) ), array( array_keys( $db->copies ), array_keys( GuardNgin_Clean::jobs() ) ) );
	$i = GuardNgin_Clean_Look::gone( (object) array( 'data' => array() ) );
	same( 'copy: a person sees it, with its last day', array( array( 'house-copies-kept', 'info', 'team' ), true ), array( array( $i[0]['id'], $i[0]['status'], $i[0]['who'] ), false !== strpos( $i[0]['detail'], 'A copy of what Wordfence left: it stays until ' . wp_date( 'Y-m-d', $jobs[ $key ]['done'] + 30 * DAY_IN_SECONDS ) . '.' ) ) );
	$r = GuardNgin_Clean::undo( array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => array( 'job' => $key ) ) );
	same( 'copy: and Undo works', array( true, CLEAN_ALL ), array( $r['ok'], clean_left() ) );

	list( $db, $key, $line ) = $made( 5 );
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	$r = GuardNgin_Clean::undo( $line );
	same( 'copy: Undo finds it also before the next look', array( true, CLEAN_ALL ), array( $r['ok'], clean_left() ) );

	list( $db, $key, $line ) = $made( 5 );
	$jobs                    = $GLOBALS['options'][ GuardNgin_Clean::JOBS ];
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	$db->mute = 'ab_options';
	$r        = GuardNgin_Clean::undo( $line );
	same( 'copy: Undo without an answer does not say that there is none', array( false, false ), array( $r['ok'], strpos( $r['message'], 'no copy any more' ) ) );
	$db->mute = '';

	// One copy is lost from the list, another one is in it.
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array( 'cother' => array( 'slug' => 'yarpp', 'state' => 'done', 'done' => time(), 'things' => array() ) );
	GuardNgin_Clean::expire();
	same( 'copy: an old list came back, without this one', array( array( 'cother', $key ), true ), array( array_keys( GuardNgin_Clean::jobs() ), count( $db->copies ) > 4 ) );

	list( $db, $key ) = $made( 31 );
	$all = count( $db->copies );
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	GuardNgin_Clean::expire();
	same( 'copy: never in the request that finds no list, also when its days are over', $all, count( $db->copies ) );
	// It was looked at before, so only the missing answer, or the copy without a job, keeps it here.
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['seen'] = time() - 2 * DAY_IN_SECONDS;
	foreach ( array( 'GROUP BY job', GuardNgin_Clean_Timer::AT ) as $mute ) {
		$db->mute = $mute;
		GuardNgin_Clean::expire();
		same( "copy: no answer to one question, so nothing is deleted: $mute", $all, count( $db->copies ) );
	}
	$db->mute               = '';
	$db->copies['cx|0|0'] = array( 'n' => '1', 'sum' => '', 'data' => '' );
	GuardNgin_Clean::expire();
	same( 'copy: not in a request that finds another one without a job', $all + 2, count( $db->copies ) );
	unset( $db->copies['cx|0|0'], $db->copies['cx|1000000|0'], $GLOBALS['options'][ GuardNgin_Clean::JOBS ]['cx'] );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['seen'] = time() - 2 * DAY_IN_SECONDS;
	GuardNgin_Clean_Look::gone( new GuardNgin_Job() );
	same( 'copy: the check alone deletes nothing', $all, count( $db->copies ) );
	GuardNgin_Runner::step( 'housekeeping', 'removed', new GuardNgin_Job() );
	same( 'copy: after its 30 days it goes, in the upkeep before the check', array( array(), array() ), array( $db->copies, GuardNgin_Clean::jobs() ) );

	// Undo on the last day, and PHP was killed in the middle of it.
	list( $db, $key, $line ) = $made( 31 );
	clean_kill( 'built' );
	GuardNgin_Clean::undo( $line );
	GuardNgin_Clean::$pause = null;
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['seen'] = time() - 2 * DAY_IN_SECONDS;
	$all = count( $db->copies );
	GuardNgin_Clean::expire();
	same( 'copy: its days are over while Undo works with it, so it stays', $all, count( $db->copies ) );
	GuardNgin_Clean::go();
	same( 'copy: and Undo comes to its end', array( CLEAN_ALL, array() ), array( clean_left(), $db->copies ) );

	// A large copy goes in portions, and the note is the last one.
	for ( $n = 0; $n < 60; $n++ ) {
		$db->copies[ "cy|0|$n" ] = array( 'n' => '1', 'sum' => '', 'data' => '' );
	}
	GuardNgin_Clean_Copy::note( 'cy', array( 'slug' => 'wordfence', 'state' => 'done', 'done' => 1, 'things' => array() ), 1 );
	GuardNgin_Job::clock( 0 );
	$r = GuardNgin_Clean_Copy::forget( 'cy' );
	GuardNgin_Job::clock( null );
	same( 'copy: a part of it is deleted, and what is left still knows its age', array( false, 11, array( 'cy' => 1 ) ), array( $r, count( $db->copies ), GuardNgin_Clean_Copy::there() ) );
	$db->copies = array();

	list( $db, $key ) = $made( 31 );
	$db->copies[ "$key|1000000|0" ]['n'] = (string) time();
	clean_over();
	same( 'copy: the job says that its days are over, the note beside it does not', true, count( $db->copies ) > 4 );

	// Made by 1.5.3, without a note.
	list( $db, $key ) = $made( 5 );
	unset( $db->copies[ "$key|1000000|0" ] );
	GuardNgin_Clean::expire();
	same( 'copy: one of an older version gets its note, with its own age', (string) $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['done'], $db->copies[ "$key|1000000|0" ]['n'] );
	unset( $db->copies[ "$key|1000000|0" ], $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	$all = count( $db->copies );
	GuardNgin_Clean::expire();
	$job = current( GuardNgin_Clean::jobs() );
	same( 'copy: nobody knows what is in it. It stays 30 days from now, and a person sees it', array( $all + 1, true, true ), array( count( $db->copies ), $job['done'] > time() - 5, false !== strpos( GuardNgin_Clean::open_copies()[0], 'nobody knows any more what is in it' ) ) );
	$r = GuardNgin_Clean::undo( array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => array( 'job' => $key ) ) );
	same( 'copy: and Undo says that', array( false, true ), array( $r['ok'], false !== strpos( $r['message'], 'does not know any more what is in this copy' ) ) );
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'copy: after these days it goes too', array( array(), array() ), array( $db->copies, GuardNgin_Clean::jobs() ) );

	// A job whose list cannot be read keeps its place, and nothing is written over the list.
	$db = clean_wordfence();
	clean_at( 'tables away', static function () {
		throw new RuntimeException( 'PHP was killed here.' );
	} );
	GuardNgin_Clean::start( 'wordfence', false );
	$at       = $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ];
	$jobs     = $GLOBALS['options'][ GuardNgin_Clean::JOBS ];
	$db->mute = 'AS here';
	GuardNgin_Clean::go();
	same( 'job: it waits for an answer, with its place', array( $at['step'], 1, 2 ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], count( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] ), clean_left()['aside'] ) );
	$db->mute = '';
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
	$r = GuardNgin_Clean::undo( array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => array( 'job' => $at['key'] ) ) );
	same( 'job: without its place it comes to its end first, and Undo waits', array( false, true, 2 ), array( $r['ok'], false !== strpos( $r['message'], 'brings it to its end first' ), clean_left()['aside'] ) );
	$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] = $at;
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	GuardNgin_Clean::go();
	same( 'job: its list is gone while two tables are aside, and it still comes to its end', array( CLEAN_NONE, 'done' ), array( clean_left(), current( GuardNgin_Clean::jobs() )['state'] ) );

	// The database stops to answer in the middle of a job.
	$other = array( 'cother' => array( 'slug' => 'yarpp', 'state' => 'done', 'done' => time(), 'things' => array() ) );
	$db    = clean_wordfence( array( GuardNgin_Clean::JOBS => $other ) );
	clean_at( 'copy', static function () {
		$GLOBALS['wpdb']->mute = 'AS here';
	} );
	GuardNgin_Clean::start( 'wordfence', false );
	same( 'job: a list that cannot be read is not written again without the others', $other['cother'], GuardNgin_Clean::jobs()['cother'] );

	// Everything is back, but the database does not delete the copy now.
	$db       = clean_wordfence();
	$r        = GuardNgin_Clean::start( 'wordfence', false );
	$line     = array( 'fix' => 'clean-wordfence', 'key' => 'k', 'new' => $r['new'] );
	$db->mute = 'DELETE FROM `ab_guardngin_copy`';
	$r        = GuardNgin_Clean::undo( $line );
	$db->mute = '';
	same( 'over: Undo worked, and the rest of the copy is nothing for a person', array( true, CLEAN_ALL, true, array(), false ), array( $r['ok'], clean_left(), count( $db->copies ) > 4, GuardNgin_Clean::open_copies(), GuardNgin_Clean::undo( $line )['ok'] ) );
	GuardNgin_Clean::expire();
	same( 'over: it goes with the next look', array( array(), array() ), array( $db->copies, GuardNgin_Clean::jobs() ) );
	clean_end();
} );

group( 'clean: something disappears during the clean-up', static function () {
	$run = static function ( $place, $do ) {
		$db = clean_wordfence();
		clean_at( $place, $do );
		$r = GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		return array( $db, $r );
	};
	$no_dir = static function () {
		wipe( WP_CONTENT_DIR . '/wflogs' );
	};
	foreach ( array( 'away', 'tables away' ) as $place ) {
		list( $db, $r ) = $run( $place, $no_dir );
		same( "gone: a folder, at '$place': it goes back, with all the rest at its place", array( false, array( 'folder' => array() ) + CLEAN_ALL ), array( $r['ok'], array( 'folder' => clean_left()['folder'] ) + clean_left() ) );
		same( "gone: it claims nothing, at '$place'", array( false, false, true ), array( strpos( $r['message'], 'Deleted what' ), strpos( $r['message'], 'was tested' ), false !== strpos( $r['message'], 'somebody deleted it meanwhile, and its copy stays until ' ) ) );
		GuardNgin_Clean::expire();
		$has = count( $db->copies );
		clean_over( time() + 31 * DAY_IN_SECONDS );
		same( "gone: its copy stays its 30 days, at '$place'", array( true, 0 ), array( $has > 4, count( $db->copies ) ) );
	}
	list( $db, $r ) = $run( 'away', static function () {
		unset( $GLOBALS['wpdb']->tables['ab_wfhits'], $GLOBALS['wpdb']->rows['ab_wfhits'] );
	} );
	same( 'gone: a table. The others are at their place', array( false, array( 'ab_wfconfig' ), array( 'ips.php', 'rules.php' ), '7.11', 0 ), array_merge( array( $r['ok'] ), array_values( clean_left() ) ) );
	same( 'gone: a person sees that copy', true, false !== strpos( implode( GuardNgin_Clean::open_copies() ), 'the table ab_wfhits: somebody deleted it meanwhile' ) );

	// A page did not open after that, and a table that is moved aside disappeared.
	$db = clean_wordfence();
	clean_at( 'test', static function () {
		foreach ( array_keys( $GLOBALS['wpdb']->tables ) as $t ) {
			if ( preg_match( '~guardngin_old_\w+_0$~', $t ) ) {
				unset( $GLOBALS['wpdb']->tables[ $t ], $GLOBALS['wpdb']->rows[ $t ] );
			}
		}
		$GLOBALS['server'] = static function () {
			return array( 'code' => 500, 'headers' => array(), 'body' => '' );
		};
	} );
	$r = GuardNgin_Clean::start( 'wordfence', false );
	same( 'gone: and a page did not open: back, not forward', array( false, array( 'ab_wfconfig' ), array( 'ips.php', 'rules.php' ), '7.11', 0 ), array_merge( array( $r['ok'] ), array_values( clean_left() ) ) );
	same( 'gone: with both reasons', array( 0, true ), array( strpos( $r['message'], 'After the clean-up a page of the website did not open as before' ), false !== strpos( $r['message'], 'somebody deleted it meanwhile' ) ) );

	// The database does not say if the copy of that one is there.
	$db = clean_wordfence();
	clean_at( 'light back', static function () {
		$GLOBALS['wpdb']->mute = 'COUNT(*) FROM `ab_guardngin_copy`';
	} );
	$pause = GuardNgin_Clean::$pause;
	GuardNgin_Clean::$pause = static function ( $name ) use ( $pause, $no_dir ) {
		'tables away' === $name && $no_dir();
		$pause( $name );
	};
	GuardNgin_Clean::start( 'wordfence', false );
	same( 'gone: without an answer the copy stays, and it is asked again', array( 'back', true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], count( $db->copies ) > 4 ) );

	// Somebody made a table again while the old one is aside.
	list( $db, $r ) = $run( 'test', static function () {
		$GLOBALS['wpdb']->tables['ab_wfhits'] = 1;
		$GLOBALS['wpdb']->rows['ab_wfhits']   = array( array( 9, 'new' ) );
		$GLOBALS['server']                    = static function () {
			return array( 'code' => 500, 'headers' => array(), 'body' => '' );
		};
	} );
	same( 'again: nothing is written over, the rest is back, and it has an end', array( false, array( array( 9, 'new' ) ), 1, '7.11', array( 'ips.php', 'rules.php' ), false ), array( $r['ok'], $db->rows['ab_wfhits'], clean_left()['aside'], clean_left()['setting'], clean_left()['folder'], isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
	same( 'again: it says where the one from before is', 1, preg_match( '~the table ab_wfhits: somebody made it again meanwhile, and the one from before stays as ab_guardngin_old_\w+_0 until ~', $r['message'] ) );
	clean_over( time() + 28 * DAY_IN_SECONDS );
	$has = clean_left()['aside'];
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'again: it stays 30 days, and only that one goes then', array( 1, 0, array( array( 9, 'new' ) ), array() ), array( $has, clean_left()['aside'], $db->rows['ab_wfhits'], $db->copies ) );

	// Everything ran, but one thing was gone before the last step: only what really went is counted.
	list( $db, $r ) = $run( 'drop', static function () {} );
	same( 'claim: all of it', true, false !== strpos( $r['message'], ': 2 tables, 1 folder and 1 setting. The website was tested.' ) );
	$db = clean_wordfence();
	$n  = 0;
	GuardNgin_Clean::$pause = static function ( $name ) use ( &$n ) {
		if ( 'test' === $name && ! $n++ ) {
			foreach ( glob( WP_CONTENT_DIR . '/guardngin/clean/old-*' ) as $dir ) {
				wipe( $dir );
			}
		}
	};
	$r = GuardNgin_Clean::start( 'wordfence', false );
	same( 'claim: the folder was not deleted by GuardNgin', array( true, true ), array( $r['ok'], false !== strpos( $r['message'], ': 2 tables and 1 setting. The website was tested.' ) ) );
	clean_wordfence();
	clean_at( 'drop', static function () {
		throw new RuntimeException( 'PHP was killed here.' );
	} );
	GuardNgin_Clean::start( 'wordfence', false );
	$key = key( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	foreach ( $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['pages'] as $n => $page ) {
		unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['pages'][ $n ]['again'] );
	}
	GuardNgin_Clean::go();
	$say = json_encode( $GLOBALS['options'] );
	same( 'claim: no page was opened, so nobody says that it was tested', array( true, false ), array( false !== strpos( $say, 'Deleted what Wordfence left behind: 2 tables, 1 folder and 1 setting. A copy stays until' ), strpos( $say, 'The website was tested' ) ) );
	clean_end();
} );

group( 'clean: the plugin comes back during the clean-up', static function () {
	$back = static function () {
		mkdir( WP_PLUGIN_DIR . '/wordfence', 0755, true );
		file_put_contents( WP_PLUGIN_DIR . '/wordfence/wordfence.php', '<?php // Wordfence.' );
	};
	foreach ( array( 'folder away' => 'before the settings', 'compared' => 'before the settings', 'test' => 'before the last step' ) as $place => $when ) {
		$db = clean_wordfence();
		clean_at( $place, $back );
		$r = GuardNgin_Clean::start( 'wordfence', false );
		same( "back: $when, so they were " . ( 'test' === $place ? 'deleted and came back' : 'never deleted' ), 'test' === $place ? 1 : 0, count( preg_grep( '~^DELETE FROM ab_options~', $db->did ) ) );
		same( "back: $when, at '$place'", array( false, CLEAN_ALL, true ), array( $r['ok'], clean_left(), false !== strpos( $r['message'], 'Wordfence was installed again meanwhile. So everything is as before.' ) ) );
	}
	clean_wordfence();
	clean_at( 'compared', static function () {
		chmod( WP_PLUGIN_DIR, 0 );
	} );
	$r = GuardNgin_Clean::start( 'wordfence', false );
	chmod( WP_PLUGIN_DIR, 0755 );
	same( 'back: nobody can look, so it goes back and says that', array( false, CLEAN_ALL, true ), array( $r['ok'], clean_left(), false !== strpos( $r['message'], 'GuardNgin could not look if Wordfence is still gone.' ) ) );
	clean_end();
} );

group( 'clean: somebody else may use it, so it waits until nobody writes any more', static function () {
	$look = static function () {
		return GuardNgin_Clean_Look::gone( (object) array( 'data' => array() ) )[0];
	};
	$since = time() - 40 * DAY_IN_SECONDS;
	$day   = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
	$old   = array( 'ab_wfhits' => $since + DAY_IN_SECONDS - 60, 'ab_wfconfig' => $since );

	// Another website with the same database, or this one was moved to another server: then every time is new.
	$db          = clean_wordfence();
	$db->written = array( 'ab_wfhits' => time() - DAY_IN_SECONDS, 'ab_wfconfig' => time() - DAY_IN_SECONDS );
	touch( WP_CONTENT_DIR . '/wflogs/ips.php', time() - DAY_IN_SECONDS );
	$i = $look();
	same( 'else: what was written later waits, without a button', array( 'info', '', false, true ), array( $i['status'], $i['fix'], strpos( $i['detail'], 'GuardNgin does not touch' ), false !== strpos( $i['detail'], "folder wp-content/wflogs (written or moved on $day)" ) ) );
	same( 'else: until nobody has done that for 7 days', array( true, 1 ), array( abs( $i['waits']['until'] - time() - 6 * DAY_IN_SECONDS ) < 5, substr_count( $i['detail'], 'So it waits until nobody has done that for 7 days, with a copy for 30 days.' ) ) );
	$db->written = array( 'ab_wfhits' => time() - 8 * DAY_IN_SECONDS, 'ab_wfconfig' => time() - 8 * DAY_IN_SECONDS );
	touch( WP_CONTENT_DIR . '/wflogs/ips.php', time() - 8 * DAY_IN_SECONDS );
	$r = GuardNgin_Clean::start( 'wordfence', true );
	same( 'else: then all of it goes, so after a move nothing stays for ever', array( true, CLEAN_NONE ), array( $r['ok'], clean_left() ) );

	// A file that the plugin does not write is a reason to stay, with its name.
	clean_wordfence();
	file_put_contents( WP_CONTENT_DIR . '/wflogs/my-photo.jpg', 'x' );
	same( 'else: a folder with the file of somebody else is never touched', true, false !== strpos( $look()['detail'], 'GuardNgin does not touch: folder wp-content/wflogs (there is a file in it that this plugin does not write).' ) );

	// At night.
	$zone = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC';
	$db   = clean_wordfence();
	for ( $h = -11; $h <= 12 && ! GuardNgin_Schedule::is_night(); $h++ ) {
		$GLOBALS['zone'] = sprintf( '%s%02d:00', $h < 0 ? '-' : '+', abs( $h ) );
	}
	GuardNgin_Runner::$timed = true;
	$db->written             = $old;
	same( 'night: nobody wrote, so it goes by itself', array( true, 'fix' ), array( GuardNgin_Schedule::is_night(), $look()['status'] ) );
	$db->written = array( 'ab_wfhits' => time() - DAY_IN_SECONDS ) + $old;
	same( 'night: somebody wrote into a table, so it waits', 'info', $look()['status'] );
	$r = GuardNgin_Clean::start( 'wordfence', true );
	same( 'night: and nothing goes by itself', array( false, CLEAN_ALL, true, array(), array() ), array( $r['ok'], clean_left(), false !== strpos( $r['message'], 'It goes when nobody has written into it for 7 days.' ), $db->copies, GuardNgin_Clean::jobs() ) );
	$db->written = $old;
	touch( WP_CONTENT_DIR . '/wflogs/ips.php', time() - DAY_IN_SECONDS );
	same( 'night: the same for a folder', array( 'info', false, CLEAN_ALL ), array( $look()['status'], GuardNgin_Clean::start( 'wordfence', true )['ok'], clean_left() ) );
	// The table itself cannot be copied. Its settings still wait.
	$has = array( 'tables' => array(), 'folders' => array(), 'options' => array( 'wordfence_version' => 4 ), 'jobs' => array(), 'stay' => array( 'table ab_wfhits' => 'x' ), 'calm' => time() + DAY_IN_SECONDS );
	same( 'night: also when only the settings can go', array( array( 'info', '' ), array( 'fix', 'clean-wordfence' ) ), array_map( static function ( $late ) use ( $has ) {
		$i = GuardNgin_Clean_Look::item( 'wordfence', array( 'late' => $late, 'calm' => $late ? $has['calm'] : 0 ) + $has );
		return array( $i['status'], $i['fix'] );
	}, array( array( 'table ab_wfhits (written or moved on 2026-12-30)' ), array() ) ) );
	// The database does not say when somebody wrote.
	$db          = clean_wordfence();
	$db->written = array( 'ab_wfhits' => time() - DAY_IN_SECONDS ) + $old;
	$db->mute    = 'UPDATE_TIME';
	same( 'night: no answer is not the same as no time', array( null, null ), array( GuardNgin_Clean_Copy::written( array( 'ab_wfhits' ) ), GuardNgin_Clean::late( 'wordfence', array( 'tables' => array( 'ab_wfhits' ), 'folders' => array() ) )['late'] ) );
	$i = $look();
	same( 'night: no answer, so nothing goes', array( 'info', '', false ), array( $i['status'], $i['fix'], isset( $i['waits'] ) ) );
	$r = GuardNgin_Clean::start( 'wordfence', true );
	same( 'night: and it waits for an answer', array( CLEAN_ALL, 'prove', array() ), array( clean_left(), $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], $db->copies ) );
	$db->mute = '';
	GuardNgin_Clean::go();
	same( 'night: the answer is that somebody wrote, so nothing goes', array( CLEAN_ALL, array() ), array( clean_left(), GuardNgin_Clean::jobs() ) );
	$i = GuardNgin_Clean_Look::item( 'wordfence', $has + array( 'late' => null ) );
	same( 'night: no answer, and only settings can go', array( 'info', false ), array( $i['status'], isset( $i['fix'] ) && $i['fix'] ) );

	$db          = clean_wordfence();
	$db->written = $old;
	$r           = GuardNgin_Clean::start( 'wordfence', true );
	same( 'night: without that all of it goes', array( true, CLEAN_NONE ), array( $r['ok'], clean_left() ) );
	// InnoDB forgets the times at each start of the database.
	$db = clean_wordfence();
	$go    = static function () {
		return array( GuardNgin_Clean::start( 'wordfence', true )['ok'], clean_left() );
	};
	$after = static function ( $days ) {
		// So many days go by: the notes are older.
		foreach ( $GLOBALS['options'][ GuardNgin_Clean::PRINTS ]['wordfence'] as $table => $one ) {
			$GLOBALS['options'][ GuardNgin_Clean::PRINTS ]['wordfence'][ $table ][1] -= $days * DAY_IN_SECONDS;
		}
	};
	$in    = static function ( $i ) {
		return array( $i['status'], (int) round( ( $i['waits']['until'] - time() ) / DAY_IN_SECONDS ) );
	};
	same( 'night: no time of any table is known: that is not "nobody", so it keeps a print and waits', array( array( 'info', 7 ), array( false, CLEAN_ALL ) ), array( $in( $look() ), $go() ) );
	same( 'print: how many rows, and nothing of what is in them', array( 'ab_wfhits' => '2 -', 'ab_wfconfig' => '1 -' ), array_map( static function ( $one ) {
		return $one[0];
	}, $GLOBALS['options'][ GuardNgin_Clean::PRINTS ]['wordfence'] ) );
	$after( 6 );
	$db->rows['ab_wfhits'][] = array( 3, 'three' );
	same( 'print: it is compared after 7 days, not before', array( 'info', 1 ), $in( $look() ) );
	$after( 1 );
	$i = $look();
	same( 'print: another one: somebody wrote, and the 7 days begin again', array( array( 'info', 7 ), 1, array( false, CLEAN_ALL ) ), array( $in( $i ), preg_match( '~Somebody wrote into it after Wordfence.* table ab_wfhits \(changed after \d{4}-\d\d-\d\d\)\.~', $i['detail'] ), $go() ) );
	$after( 7 );
	same( 'print: the same after 7 days: it goes', array( 'fix', array( true, CLEAN_NONE ) ), array( $look()['status'], $go() ) );
	GuardNgin_Clean::saw( array( 'yarpp' ) );
	same( 'print: nothing is left of the plugin, so its prints go too', false, isset( $GLOBALS['options'][ GuardNgin_Clean::PRINTS ] ) );
	$db       = clean_wordfence();
	$db->next = array( 'ab_wfhits' => 9 );
	$db->size = array( 'ab_wfconfig' => 60 * MB_IN_BYTES );
	same( 'print: the next number too, because a row can come and go. A large table is not counted', array( '2 9', 'size 62914560 -', null ), array( GuardNgin_Clean_Copy::mark( 'ab_wfhits' ), GuardNgin_Clean_Copy::mark( 'ab_wfconfig' ), GuardNgin_Clean_Copy::mark( 'ab_none' ) ) );
	// The database started again in these 7 days: the time was known at the first look, and is not any more.
	$db          = clean_wordfence();
	$db->written = $old;
	same( 'print: none is kept while the time is known', array( 'fix', false ), array( $look()['status'], isset( $GLOBALS['options'][ GuardNgin_Clean::PRINTS ] ) ) );
	$db->written = array();
	same( 'print: there is none to compare with, so it waits', array( array( 'info', 7 ), array( false, CLEAN_ALL ) ), array( $in( $look() ), $go() ) );
	$after( 7 );
	$db->mute = 'COUNT(*) FROM `ab_wfhits`';
	same( 'print: no answer is not "nobody" either', array( 'info', CLEAN_ALL ), array( $look()['status'], clean_left() ) );

	// A second website with the same database or folder writes soon after the first look. One day was enough before.
	$other = static function ( $since, $wrote ) {
		$db = clean_wordfence();
		$GLOBALS['options'][ GuardNgin_Clean::SEEN ] = array( 'wordfence' => time() - $since );
		$db->written = array( 'ab_wfhits' => time() - $wrote, 'ab_wfconfig' => time() - $wrote );
		touch( WP_CONTENT_DIR . '/wflogs/ips.php', time() - $wrote );
	};
	$other( 25 * HOUR_IN_SECONDS, 2 * HOUR_IN_SECONDS );
	same( 'second website: it wrote after the first look, so all of it stays', array( array( 'info', 7 ), array( false, CLEAN_ALL ) ), array( $in( $look() ), $go() ) );
	$other( 25 * HOUR_IN_SECONDS, 30 * HOUR_IN_SECONDS );
	$i = $look();
	same( 'tables and folders wait for 7 days, also when nobody wrote: a write before the first look was the plugin itself', array( array( 'info', 6 ), 0, 1, array( false, CLEAN_ALL ) ), array( $in( $i ), substr_count( $i['detail'], 'Somebody wrote' ), substr_count( $i['detail'], 'Another website can use the same' ), $go() ) );
	$other( 7 * DAY_IN_SECONDS + 60, 7 * DAY_IN_SECONDS + HOUR_IN_SECONDS );
	same( 'and then all of it goes', array( 'fix', array( true, CLEAN_NONE ) ), array( $look()['status'], $go() ) );
	$other( 40 * DAY_IN_SECONDS, 40 * DAY_IN_SECONDS );
	unset( $GLOBALS['options'][ GuardNgin_Clean::SEEN ] );
	touch( WP_PLUGIN_DIR, time() - 300 * DAY_IN_SECONDS );
	clearstatcache();
	same( 'gone long ago, and GuardNgin sees it for the first time: the 7 days begin now', array( array( false, CLEAN_ALL ), true, array( 'info', 7 ) ), array( $go(), GuardNgin_Clean::since( 'wordfence' ) > time() - 5, $in( $look() ) ) );
	GuardNgin_Runner::$timed = false;
	$GLOBALS['zone']         = $zone;

	// Undo writes into the tables itself. That is nobody else.
	$db          = clean_wordfence();
	$db->written = $old;
	$r           = GuardNgin_Clean::start( 'wordfence', false );
	$GLOBALS['options'][ GuardNgin_Clean::PRINTS ] = array( 'wordfence' => array( 'ab_wfhits' => array( '9 -', time() - 9 * DAY_IN_SECONDS ) ) );
	clean_undo( $r['new']['job'] );
	same( 'print: Undo writes into the tables, so the old prints are gone', false, isset( $GLOBALS['options'][ GuardNgin_Clean::PRINTS ] ) );
	same( 'else: after Undo nobody else wrote', array(), GuardNgin_Clean::late( 'wordfence', array( 'tables' => array( 'ab_wfhits', 'ab_wfconfig' ), 'folders' => array( 'wflogs' ) ) )['late'] );
	clean_end();
} );

group( 'clean: an old list of the clean-ups comes back', static function () {
	// The settings are kept at one place. After the clean-up, or after it was killed, they come back, and no other table does.
	$run = static function ( $place, $kill = '', $undo = false ) {
		$db                     = clean_wordfence();
		$keep                   = null;
		$n                      = 0;
		GuardNgin_Clean::$pause = static function ( $name ) use ( $place, $kill, &$keep, &$n ) {
			$keep = $name === $place && null === $keep ? $GLOBALS['options'] : $keep;
			if ( $name === $kill && ( 'drop' !== $kill || 2 === ++$n ) ) {
				throw new RuntimeException( 'PHP was killed here.' );
			}
		};
		GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		$key                    = key( $keep[ GuardNgin_Clean::JOBS ] );
		$undo && clean_undo( $key );
		$GLOBALS['options'] = $keep;
		return array( $db, $key );
	};
	$is = static function ( $key ) {
		$jobs = GuardNgin_Clean::jobs();
		return array( isset( $jobs[ $key ] ) ? $jobs[ $key ]['state'] : '', isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ), clean_left()['tables'], clean_left()['aside'] );
	};
	foreach ( array( 'proved', 'copy', 'copied', 'tables away', 'compared', 'light', 'test', 'drop' ) as $place ) {
		list( $db, $key ) = $run( $place );
		$was              = $db->copies;
		GuardNgin_Clean::go();
		same( "older: of '$place', and the tables are gone: the copy is not touched, and the job is at its end", array( true, array( 'done', false, array(), 0 ) ), array( $was === $db->copies, $is( $key ) ) );
		same( "older: of '$place': and Undo brings all of it back", array( true, CLEAN_ALL, array( array( '1', 'one' ), array( '2', 'two' ) ) ), array( clean_undo( $key )['ok'], clean_left(), isset( $db->rows['ab_wfhits'] ) ? $db->rows['ab_wfhits'] : '' ) );
	}
	list( $db, $key ) = $run( 'copy' );
	same( 'older: Undo is pressed before the timer looks', array( true, CLEAN_ALL, array() ), array( clean_undo( $key )['ok'], clean_left(), $db->copies ) );

	// Of the moment before it began.
	list( $db, $key ) = $run( 'proved' );
	$was              = $db->copies;
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['state'] = 'wait';
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
	$next = new ReflectionMethod( 'GuardNgin_Clean', 'next' );
	PHP_VERSION_ID < 80100 && $next->setAccessible( true );
	$next->invoke( null );
	GuardNgin_Clean::go();
	same( 'older: it waits for its turn there', array( true, array( 'done', false, array(), 0 ) ), array( $was === $db->copies, $is( $key ) ) );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ] = array( 'state' => 'wait', 'things' => array() ) + $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ];
	$r = clean_undo( $key );
	same( 'older: and Undo does not say that it had not begun', array( true, CLEAN_ALL, false ), array( $r['ok'], clean_left(), strpos( $r['message'], 'had not begun' ) ) );

	// PHP was killed, and the list is of an earlier moment.
	foreach ( array( 'proved', 'copy', 'tables away', 'compared', 'light', 'test' ) as $place ) {
		list( $db, $key ) = $run( $place, 'drop' );
		$aside            = clean_left()['aside'];
		GuardNgin_Clean::go();
		same( "older: of '$place', and one table was deleted already, so it goes forward", array( 1, array( 'done', false, array(), 0 ) ), array( $aside, $is( $key ) ) );
		same( "older: of '$place': and Undo brings all of it back, also that table", array( true, CLEAN_ALL ), array( clean_undo( $key )['ok'], clean_left() ) );
	}
	foreach ( array( 'proved', 'copy' ) as $place ) {
		foreach ( array( 'tables away', 'compared', 'test' ) as $kill ) {
			list( $db, $key ) = $run( $place, $kill );
			GuardNgin_Clean::go();
			same( "older: of '$place', killed at '$kill': everything goes back", array( CLEAN_ALL, array(), array(), false ), array( clean_left(), $db->copies, GuardNgin_Clean::jobs(), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
		}
	}
	// The settings were deleted before, and the list that comes back does not know that.
	list( $db, $key ) = $run( 'copy', 'test' );
	unset( $GLOBALS['options']['wordfence_version'] );
	GuardNgin_Clean::go();
	same( 'older: the settings come back too', CLEAN_ALL, clean_left() );

	// Undo is done, and its copy is gone.
	list( $db, $key ) = $run( 'drop', '', true );
	GuardNgin_Clean::go();
	// The setting is not in that list of settings any more, and its copy is gone: nobody can bring it back.
	same( 'older: Undo was done before, so there is nothing more to delete', array( array_merge( CLEAN_ALL, array( 'setting' => '' ) ), array(), false ), array( clean_left(), GuardNgin_Clean::jobs(), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
	same( 'older: and nobody says that something was deleted', false, strpos( json_encode( $GLOBALS['options'] ), 'Deleted what Wordfence left behind' ) );
	clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	$all = $GLOBALS['options'];
	clean_undo( $key );
	$GLOBALS['options'] = $all + array( 'wordfence_version' => '7.11' );
	$r                  = clean_undo( $key );
	same( 'older: a second Undo says what is true', array( false, true, CLEAN_ALL ), array( $r['ok'], false !== strpos( $r['message'], 'There is no copy any more' ), clean_left() ) );

	// GuardNgin is switched off, and the list says that the clean-up waits.
	list( $db, $key ) = $run( 'proved' );
	$was              = $db->copies;
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['state'] = 'wait';
	unset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
	$off = new ReflectionMethod( 'GuardNgin_Clean', 'stop_all' );
	PHP_VERSION_ID < 80100 && $off->setAccessible( true );
	$off->invoke( null );
	same( 'older: switched off, and it does not say that nothing was deleted', array( true, array( 'done', false, array(), 0 ), false ), array( $was === $db->copies, $is( $key ), strpos( json_encode( $GLOBALS['options'] ), 'before it began' ) ) );

	// Two days nobody visits the website: the search for somebody who uses it begins again, and the first copy with its note goes.
	$db = clean_wordfence();
	clean_kill( 'away' );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['time'] -= 2 * DAY_IN_SECONDS;
	$db->mute = 'DELETE FROM `ab_guardngin_copy`';
	GuardNgin_Clean::go();
	same( 'older: the first copy cannot be deleted, so nothing begins again', array( 'away', CLEAN_ALL ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left() ) );
	$db->mute = '';
	GuardNgin_Clean::go();
	same( 'older: then it does, and comes to its end', CLEAN_NONE, clean_left() );

	// Somebody deleted the whole copy in the middle.
	$db = clean_wordfence();
	clean_kill( 'test' );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	$db->copies             = array();
	GuardNgin_Clean::go();
	same( 'no copy: what is aside goes back, and it has an end', array( array_merge( CLEAN_ALL, array( 'setting' => '' ) ), array(), false ), array( clean_left(), GuardNgin_Clean::jobs(), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
	same( 'no copy: and it says what is missing', true, false !== strpos( json_encode( $GLOBALS['options'] ), 'The copy of it is gone, so GuardNgin stopped, and everything is as before. Except 1 setting: somebody deleted the copy meanwhile.' ) );

	// The database does not say what stands in the note.
	list( $db, $key ) = $run( 'copy' );
	$was              = $db->copies;
	$at               = $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ];
	$db->mute         = 'thing = 1000000';
	GuardNgin_Clean::go();
	same( 'older: no answer, so it waits at its place', array( true, $at['step'], array() ), array( $was === $db->copies, $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['tables'] ) );
	$db->mute = '';
	// Nobody can read the note.
	$db->copies[ "$key|1000000|0" ]['sum'] = 'x';
	GuardNgin_Clean::go();
	same( 'older: a note that nobody can read: the copy stays, and a person sees it', array( count( $was ), 1, 1 ), array( count( $db->copies ), count( GuardNgin_Clean::open_copies() ), preg_match( '~nobody knows any more what is in it.*Press "Need help\?"~', implode( GuardNgin_Clean::open_copies() ) ) ) );
	clean_end();
} );

group( 'clean: somebody deletes the copy before the end', static function () {
	$say = static function () {
		return $GLOBALS['options'][ GuardNgin_Fixes::LOG ][0]['message'];
	};
	// PHP is killed in the last step, when the thing with this number would be the next one.
	$stop = static function ( $next ) {
		$db = clean_wordfence();
		$n  = 0;
		GuardNgin_Clean::$pause = static function ( $name ) use ( $next, &$n ) {
			if ( ( 'drop' === $name && $next === $n++ ) || $name === $next ) {
				throw new RuntimeException( 'PHP was killed here.' );
			}
		};
		GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		// The line in History that the click made.
		$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'key' => 'k', 'fix' => 'clean-wordfence', 'time' => time(), 'by' => '', 'ok' => true, 'message' => '', 'old' => array(), 'new' => array(), 'undone' => 0 ) );
		return array( $db, key( GuardNgin_Clean::jobs() ) );
	};
	$why  = 'Somebody deleted the copy or a part of it during the last step, so GuardNgin stopped and put back what was still there. Except 1 setting: somebody deleted the copy meanwhile. GuardNgin had deleted already: ';
	$one  = array_merge( CLEAN_ALL, array( 'tables' => array( 'ab_wfconfig' ), 'setting' => '' ) );
	$ways = array(
		'its rows'                     => static function ( $db ) {
			$db->copies = array();
		},
		'its whole table'              => static function ( $db ) {
			$db->copies   = array();
			$db->no_table = true;
		},
		'and the place was lost too'   => static function ( $db ) {
			$db->copies = array();
			$GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'] = 'back';
		},
		'and PHP was killed once more' => static function ( $db ) {
			$db->copies = array();
			clean_kill( 'back' );
			GuardNgin_Clean::go();
			GuardNgin_Clean::$pause = null;
		},
	);
	foreach ( $ways as $what => $do ) {
		list( $db ) = $stop( 1 );
		$do( $db );
		GuardNgin_Clean::go();
		same( "last step: $what: what was still aside is back, and it has an end", array( $one, array(), false ), array( clean_left(), GuardNgin_Clean::jobs(), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
		same( "last step: $what: History names what went", $why . 'the table ab_wfhits.', $say() );
		GuardNgin_Clean::expire();
		clean_over( time() + 31 * DAY_IN_SECONDS );
		same( "last step: $what: after 30 days it is still there", $one, clean_left() );
	}
	list( $db ) = $stop( 'dropped' );
	$db->copies = array();
	GuardNgin_Clean::go();
	same( 'last step: everything was deleted already, and all of it has its name', array( CLEAN_NONE, $why . 'the table ab_wfhits, the table ab_wfconfig, the folder wp-content/wflogs.' ), array( clean_left(), $say() ) );

	// The copy is there: it goes forward, as before.
	list( $db, $key ) = $stop( 1 );
	GuardNgin_Clean::go();
	same( 'last step: with its copy it goes forward, and Undo brings all of it back', array( CLEAN_NONE, true, CLEAN_ALL ), array( clean_left(), clean_undo( $key )['ok'], clean_left() ) );
	// Nobody knows if the copy is there.
	list( $db ) = $stop( 1 );
	$db->copies = array( 'cother|1000000|0' => array( 'n' => (string) time(), 'sum' => '', 'data' => '' ) );
	$db->mute   = 'GROUP BY job';
	GuardNgin_Clean::go();
	same( 'last step: no answer, so it waits, and nothing more is deleted', array( 'drop', 1, 1 ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['aside'], count( GuardNgin_Clean::jobs() ) ) );
	$db->mute = '';
	GuardNgin_Clean::go();
	same( 'last step: then it goes back', $one, clean_left() );

	// Only one part of the copy is gone, after the first table was deleted. Every other one is the only one that is left of its thing.
	$day  = wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
	$help = ' Is something missing? Press "Need help?" and tell us.';
	$less = 'Somebody deleted the copy or a part of it during the last step, so GuardNgin stopped and put back what was still there.';
	$kept = static function ( $what ) use ( $day ) {
		return " Except $what: GuardNgin had deleted it already, and its copy stays until $day.";
	};
	$rest = " A part of the copy is missing, and the rest of it stays until $day.";
	$back = array_merge( CLEAN_ALL, array( 'tables' => array( 'ab_wfconfig' ) ) );
	$none = array_merge( CLEAN_NONE, array( 'setting' => '7.11' ) );
	$hits = $kept( 'the table ab_wfhits' );
	$conf = $kept( 'the table ab_wfconfig' );
	$logs = $kept( 'the folder wp-content/wflogs' );
	$all  = array(
		'of a table that is still aside'          => array( 1, 1, $back, $less . $hits . $help ),
		'of the folder that is still aside'       => array( 2, 2, array_merge( $back, array( 'tables' => array() ) ), $less . $hits . $conf . $help ),
		'of a table that is deleted already'      => array( 1, 0, $back, $less . ' GuardNgin had deleted already: the table ab_wfhits.' . $rest . $help ),
		'the same, and it is known at the end'    => array( 'live', 0, $none, $less . $conf . $logs . ' GuardNgin had deleted already: the table ab_wfhits.' . $rest . $help ),
		'of the settings'                         => array( 1, 3, CLEAN_NONE, $less . $hits . $conf . $logs . ' Except 1 setting: somebody deleted the copy meanwhile.' . $help ),
	);
	foreach ( $all as $what => $x ) {
		if ( 'live' === $x[0] ) {
			$db = clean_wordfence();
			$n  = 0;
			GuardNgin_Clean::$pause = static function ( $name ) use ( $db, &$n ) {
				if ( 'drop' === $name && 2 === ++$n ) {
					unset( $db->copies[ key( GuardNgin_Clean::jobs() ) . '|0|0' ] );
				}
			};
			$is                     = GuardNgin_Clean::start( 'wordfence', false )['message'];
			GuardNgin_Clean::$pause = null;
			$key                    = key( GuardNgin_Clean::jobs() );
		} else {
			list( $db, $key ) = $stop( $x[0] );
			unset( $db->copies[ "$key|$x[1]|0" ] );
			GuardNgin_Clean::go();
			$is = $say();
		}
		same( "one part: $what: the rest is back, and History is right", array( $x[2], $x[3], false ), array( clean_left(), $is, isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
		same( "one part: $what: what is left of the copy stays, and a person sees it", array( 4, array( 'Wordfence: ' . $x[3] ) ), array( count( $db->copies ), GuardNgin_Clean::open_copies() ) );
		clean_over( time() + 28 * DAY_IN_SECONDS );
		$has = count( $db->copies );
		clean_over( time() + 31 * DAY_IN_SECONDS );
		same( "one part: $what: it goes after 30 days, and only the copy does", array( 4, 0, $x[2], array() ), array( $has, count( $db->copies ), clean_left(), GuardNgin_Clean::jobs() ) );
	}
	// Only the note is gone: everything else is there, so it goes forward.
	list( $db, $key ) = $stop( 1 );
	unset( $db->copies[ "$key|1000000|0" ] );
	GuardNgin_Clean::go();
	same( 'one part: only the note, so it comes to its end, and Undo works', array( CLEAN_NONE, true, CLEAN_ALL ), array( clean_left(), clean_undo( $key )['ok'], clean_left() ) );
	// Nobody knows if the part is there.
	list( $db, $key ) = $stop( 1 );
	$db->mute = 'COUNT(*) FROM `ab_guardngin_copy` WHERE job';
	GuardNgin_Clean::go();
	same( 'one part: no answer, so it waits, and nothing more is deleted', array( 'drop', 1, true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['aside'], GuardNgin_Clean::jobs()[ $key ]['gone'] ) );
	$db->mute = '';
	// The note cannot be written: it would win over the list, so it waits too.
	unset( $db->copies[ "$key|1|0" ] );
	$db->mute = 'REPLACE INTO `ab_guardngin_copy`';
	GuardNgin_Clean::go();
	same( 'one part: no note, so it waits at its place', array( 'drop', 1 ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['aside'] ) );
	$db->mute = '';
	GuardNgin_Clean::go();
	same( 'one part: and then it goes back', array( $back, $less . $hits . $help ), array( clean_left(), $say() ) );

	// Keys of ManageWP and old enquiries are deleted in the last step too. And somebody else took the folder away before it.
	foreach ( array( 'some went' => 1, 'none went' => 0 ) as $what => $went ) {
		list( $db, $key ) = $stop( 1 );
		$job              = GuardNgin_Clean::jobs()[ $key ];
		$shape            = $job['things'][1]['shape'];
		$job['things'][2]['went'] = 0;
		$job['things'][]          = array( 'kind' => 'secrets', 'name' => array( 'worker_a', 'worker_b' ), 'parts' => 0, 'rows' => 2, 'went' => 2 );
		$job['things'][]          = array( 'kind' => 'rows', 'name' => 'ab_old', 'shape' => $shape, 'parts' => 1, 'rows' => 3, 'went' => 1 );
		$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ] = $job;
		$GLOBALS['options'] += array( 'worker_a' => 'x' ) + ( $went ? array() : array( 'worker_b' => 'x' ) );
		$db->rows['ab_old']  = array_slice( array( array( 1, 'a' ), array( 2, 'b' ), array( 3, 'c' ) ), $went );
		$db->copies          = array();
		foreach ( glob( WP_CONTENT_DIR . '/guardngin/clean/old-*' ) as $dir ) {
			wipe( $dir );
		}
		if ( $went ) {
			foreach ( array( 'worker_a', 'FROM `ab_old`' ) as $mute ) {
				$db->mute = $mute;
				GuardNgin_Clean::go();
				same( "last step: no answer about $mute, so it waits", 'back', $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'] );
			}
			$db->mute = '';
		}
		GuardNgin_Clean::go();
		same( "last step: $what of the keys and the old enquiries", true, false !== strpos( $say(), 'Except the folder wp-content/wflogs: somebody deleted it meanwhile. Except 1 setting: somebody deleted the copy meanwhile. GuardNgin had deleted already: the table ab_wfhits' . ( $went ? ', the keys and addresses of ManageWP, the old enquiries in the table ab_old (1 of 3 rows, and each enquiry is in Form Vault).' : '.' ) ) );
	}

	// One part of the copy is gone, before anything is deleted.
	$much = array();
	for ( $n = 100; $n < 220; $n++ ) {
		$much[ "wfls_$n" ] = "v$n";
	}
	$time  = time() + HOUR_IN_SECONDS;
	$parts = array( 'of a table' => array( '0|0', 0 ), 'of the folder' => array( '2|0', 0 ), 'of the settings' => array( '3|0', 100 ), 'the other one of the settings' => array( '3|1', 21 ), 'the timed job' => array( '4|0', 0 ) );
	foreach ( $parts as $what => $x ) {
		$db              = clean_wordfence( $much );
		$GLOBALS['cron'] = array( $time => array( 'wordfence_daily_cron' => array( md5( serialize( array() ) ) => array( 'schedule' => 'daily', 'args' => array(), 'interval' => DAY_IN_SECONDS ) ) ) );
		$all             = null;
		clean_at( 'test', static function () use ( $db, $x, &$all ) {
			$key = key( GuardNgin_Clean::jobs() );
			$all = count( $db->copies );
			unset( $db->copies[ "$key|$x[0]" ] );
		} );
		$r    = GuardNgin_Clean::start( 'wordfence', false );
		$job  = '4|0' === $x[0];
		$less = $x[1] ? " Except $x[1] settings: somebody deleted the copy meanwhile." : ( $job ? ' Except 1 timed job: somebody deleted the copy meanwhile.' : '' );
		same( "part: $what: nothing is deleted, and the rest is back", array( 7, false, 'A part of the copy is gone, so GuardNgin stopped, and everything is as before.' . $less, 121 - $x[1], ! $job, array(), array() ), array( $all, $r['ok'], $r['message'], count( preg_grep( '~^(wfls_|wordfence_version)~', array_keys( $GLOBALS['options'] ) ) ), isset( gn_cron_list()[ $time ]['wordfence_daily_cron'] ), $db->copies, GuardNgin_Clean::jobs() ) );
		same( "part: $what: tables and folder", array( CLEAN_ALL['tables'], CLEAN_ALL['folder'], 0 ), array( clean_left()['tables'], clean_left()['folder'], clean_left()['aside'] ) );
	}
	$GLOBALS['cron'] = array();
	$db              = clean_wordfence();
	clean_kill( 'test' );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	$db->mute               = 'COUNT(*) FROM `ab_guardngin_copy` WHERE job';
	GuardNgin_Clean::go();
	same( 'part: no answer, so nothing is deleted yet', array( 'drop', 2, true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['aside'], empty( current( GuardNgin_Clean::jobs() )['gone'] ) ) );
	$db->mute = '';
	// Keys of ManageWP are never in the copy. That is no reason to stop.
	$key = key( GuardNgin_Clean::jobs() );
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['things'][] = array( 'kind' => 'secrets', 'name' => array( 'worker_a' ), 'parts' => 0, 'rows' => 1 );
	$GLOBALS['options']['worker_a'] = 'x';
	GuardNgin_Clean_Copy::note( $key, $GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ], time() );
	GuardNgin_Clean::go();
	same( 'part: and then it comes to its end, with the keys that have no copy', array( CLEAN_NONE, false, 'done' ), array( clean_left(), isset( $GLOBALS['options']['worker_a'] ), current( GuardNgin_Clean::jobs() )['state'] ) );

	// The settings are in the copy, but nobody can read them now, for example without zlib. They are not gone.
	$db = clean_wordfence();
	clean_at( 'test', static function () use ( $db ) {
		$db->copies[ key( GuardNgin_Clean::jobs() ) . '|3|0' ]['sum'] = 'x';
		clean_broken();
	} );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	same( 'part: it cannot be read, so it waits, and the copy stays', array( 'back', '', true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['setting'], count( $db->copies ) > 4 ) );

	// On the way back the database does not say if the settings are in the copy.
	$db = clean_wordfence();
	clean_at( 'test', 'clean_broken' );
	$pause                  = GuardNgin_Clean::$pause;
	GuardNgin_Clean::$pause = static function ( $name ) use ( $pause, $db ) {
		$pause( $name );
		$db->mute = 'tables back' === $name ? 'thing = 3 AND part = 0' : $db->mute;
	};
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	same( 'part: no answer on the way back, so it waits, and the copy stays', array( 'back', '', true ), array( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ]['step'], clean_left()['setting'], count( $db->copies ) > 4 ) );
	$db->mute = '';
	GuardNgin_Clean::go();
	same( 'part: and then all of it is back', array( CLEAN_ALL, array() ), array( clean_left(), $db->copies ) );
	clean_end();
} );

group( 'clean: a network has one folder for all its websites', static function () {
	$of_other = static function () {
		GuardNgin_Clean_Files::place();
		$dir = WP_CONTENT_DIR . '/guardngin/clean/old-cabc1234-2';
		is_dir( $dir ) || mkdir( $dir );
		file_put_contents( $dir . '/a.txt', 'of website 1' );
		return $dir;
	};
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$db                        = clean_wordfence();
	$dir                       = $of_other();
	GuardNgin_Clean::expire();
	same( 'network: what another website moved aside is not ours', array( array(), array() ), array( GuardNgin_Clean::jobs(), GuardNgin_Clean::open_copies() ) );
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'network: and it stays', array( 'a.txt' ), dir_names( $dir ) );

	// What is ours: it is known from a table that is aside, from the copy, or from the list.
	foreach ( array( 'table', 'copy', 'list' ) as $from ) {
		$db = clean_wordfence();
		clean_kill( 'compared' );
		GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		$dir                    = $of_other();
		$key                    = key( GuardNgin_Clean::jobs() );
		unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ], $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
		$old = "ab_guardngin_old_{$key}_";
		if ( 'table' !== $from ) {
			unset( $db->tables[ $old . 0 ], $db->tables[ $old . 1 ] );
		}
		if ( 'copy' === $from ) {
			$db->copies[ "$key|1000000|0" ]['sum'] = 'x';
		} else {
			$db->copies = array();
		}
		if ( 'list' === $from ) {
			$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = array( $key => array( 'slug' => '', 'state' => 'done', 'done' => time(), 'found' => time(), 'things' => array() ) );
		}
		GuardNgin_Clean::expire();
		same( "network: ours, known from the $from", array( 1, true ), array( count( GuardNgin_Clean::open_copies() ), false !== strpos( GuardNgin_Clean::open_copies()[0], "clean/old-$key-2" ) ) );
		clean_over( time() + 31 * DAY_IN_SECONDS );
		same( "network: after 30 days ours goes, and only ours, known from the $from", array( false, true, array() ), array( is_dir( WP_CONTENT_DIR . "/guardngin/clean/old-$key-2" ), is_dir( $dir ), GuardNgin_Clean::jobs() ) );
	}
	// No answer: nobody knows whose it is.
	$db = clean_wordfence();
	$of_other();
	foreach ( array( 'AS here', 'GROUP BY job' ) as $mute ) {
		$db->copies = array( 'cx|1000000|0' => array( 'n' => '1', 'sum' => '', 'data' => '' ) );
		$db->mute   = $mute;
		GuardNgin_Clean::expire();
		$db->mute = '';
		same( "network: no answer to $mute, so nothing is written down", array(), GuardNgin_Clean::jobs() );
	}
	// One website alone: everything in the folder is its own.
	$GLOBALS['stub_multisite'] = false;
	$db                        = clean_wordfence();
	$dir                       = $of_other();
	GuardNgin_Clean::expire();
	$say = implode( GuardNgin_Clean::open_copies() );
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'network: without one it has its 30 days', array( true, false ), array( false !== strpos( $say, 'clean/old-cabc1234-2' ), is_dir( $dir ) ) );
	clean_end();
} );

group( 'clean: a setting or a timed job that somebody made again', static function () {
	$run = static function ( $place, $do ) {
		clean_at( $place, $do );
		$r = GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		return $r;
	};
	$say = ' Except the setting wordfence_version: somebody made it again meanwhile, and the one from before stays in the copy until ' . wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) . '. Is something missing? Press "Need help?" and tell us.';
	$db  = clean_wordfence();
	$r   = $run( 'test', static function () {
		$GLOBALS['options']['wordfence_version'] = '8.0';
		clean_broken();
	} );
	same( 'setting: the new one stays, and the rest is back', array( false, array_merge( CLEAN_ALL, array( 'setting' => '8.0' ) ) ), array( $r['ok'], clean_left() ) );
	same( 'setting: it does not say that all is as before', array( true, false, false ), array( false !== strpos( $r['message'], $say ), strpos( $r['message'], '7.11' ), strpos( $r['message'], '8.0' ) ) );
	$key = key( GuardNgin_Clean::jobs() );
	$old = GuardNgin_Clean_Copy::get( $key, 3, 0 );
	same( 'setting: the one from before is in the copy, and a person sees it', array( true, true ), array( false !== strpos( (string) $old['raw'], '7.11' ), false !== strpos( implode( GuardNgin_Clean::open_copies() ), $say ) ) );
	clean_over( time() + 28 * DAY_IN_SECONDS );
	$has = count( $db->copies );
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'setting: the copy stays 30 days', array( true, 0 ), array( $has > 4, count( $db->copies ) ) );

	$db = clean_wordfence();
	$r  = $run( 'compared', static function () {
		$GLOBALS['options']['wordfence_version'] = '8.0';
	} );
	same( 'setting: changed before the first one was deleted. GuardNgin took nothing away, so nothing is missing', array( false, array_merge( CLEAN_ALL, array( 'setting' => '8.0' ) ), 0, false, array() ), array( $r['ok'], clean_left(), strpos( $r['message'], 'A setting changed during the clean-up, so everything is as before.' ), strpos( $r['message'], 'Except' ), $db->copies ) );

	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	clean_at( 'swap', static function () {
		$GLOBALS['options']['wordfence_version'] = '8.0';
	} );
	$r                      = clean_undo( $key );
	GuardNgin_Clean::$pause = null;
	same( 'setting: the same during Undo', array( true, array_merge( CLEAN_ALL, array( 'setting' => '8.0' ) ), true, true, 1, false ), array( $r['ok'], clean_left(), false !== strpos( $r['message'], $say ), count( $db->copies ) > 4, count( GuardNgin_Clean::open_copies() ), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );

	// Timed jobs: time => how often.
	$time = time() + HOUR_IN_SECONDS;
	$set  = static function ( $all ) {
		$GLOBALS['cron'] = array_filter( $GLOBALS['cron'], 'is_numeric' );
		foreach ( $all as $when => $how ) {
			$GLOBALS['cron'][ $when ]['wordfence_daily_cron'][ md5( serialize( array() ) ) ] = array( 'schedule' => $how, 'args' => array(), 'interval' => 'daily' === $how ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		}
	};
	$there = static function () {
		$out = array();
		foreach ( gn_cron_list() as $when => $hooks ) {
			foreach ( isset( $hooks['wordfence_daily_cron'] ) ? $hooks['wordfence_daily_cron'] : array() as $one ) {
				$out[ $when ] = $one['schedule'];
			}
		}
		return $out;
	};
	$tries = array(
		'nobody touched it'                      => array( 'test', null, array( $time => 'daily' ), false ),
		'made again at the same time'            => array( 'test', array( $time => 'hourly' ), array( $time => 'hourly' ), true ),
		'made again at another time'             => array( 'test', array( $time + 60 => 'hourly' ), array( $time + 60 => 'hourly' ), true ),
		'the same one again, at another time'    => array( 'test', array( $time + 60 => 'daily' ), array( $time + 60 => 'daily' ), false ),
		'WordPress ran it, and it has a new time' => array( 'compared', array( $time + DAY_IN_SECONDS => 'daily' ), array( $time + DAY_IN_SECONDS => 'daily' ), false ),
	);
	foreach ( $tries as $what => $x ) {
		$db = clean_wordfence();
		$set( array( $time => 'daily' ) );
		clean_broken();
		$open              = $GLOBALS['server'];
		$GLOBALS['server'] = static function () {
			return array( 'code' => 200, 'headers' => array(), 'body' => '<html>Hello</html>' );
		};
		$n                      = 0;
		GuardNgin_Clean::$pause = static function ( $name ) use ( $x, $set, $open, &$n ) {
			if ( $name === $x[0] && ! $n++ ) {
				null === $x[1] || $set( $x[1] );
			}
			$GLOBALS['server'] = 'test' === $name ? $open : $GLOBALS['server'];
		};
		$r                      = GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		same( "timer: $what: it is there once, and it has an end", array( false, $x[2], CLEAN_ALL, false ), array( $r['ok'], $there(), clean_left(), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
		same( "timer: $what: " . ( $x[3] ? 'it is named, and the copy stays' : 'all is as before, and no copy is needed' ), array( $x[3], $x[3] ), array( false !== strpos( $r['message'], ' Except the timed job wordfence_daily_cron: somebody made it again' ), (bool) $db->copies ) );
	}
	$db = clean_wordfence();
	$r  = $run( 'test', static function () {
		$GLOBALS['options']['wordfence_version'] = '8.0';
	} );
	same( 'setting: made again, and the clean-up worked: History does not count it', array( true, '8.0', true ), array( $r['ok'], clean_left()['setting'], 0 === strpos( $r['message'], 'Deleted what Wordfence left behind: 2 tables and 1 folder.' ) ) );
	clean_end();
} );

group( 'clean: a clean-up that 1.5.3 or older began', static function () {
	// Killed in the last step: one table was deleted already, and that version writes down nothing of it.
	$db = clean_wordfence();
	clean_kill( 'drop' );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	$key                    = key( GuardNgin_Clean::jobs() );
	$job                    = GuardNgin_Clean::jobs()[ $key ];
	foreach ( $job['things'] as $n => $t ) {
		unset( $job['things'][ $n ]['went'] );
	}
	$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ] = array_diff_key( $job, array( 'lit' => 1, 'prefix' => 1, 'net' => 1, 'gone' => 1 ) );
	unset( $db->copies[ "$key|1000000|0" ], $db->tables[ "ab_guardngin_old_{$key}_0" ], $db->rows[ "ab_guardngin_old_{$key}_0" ] );
	GuardNgin_Clean::go();
	same( 'begun before: History says all that went', array( true, CLEAN_NONE ), array( false !== strpos( json_encode( $GLOBALS['options'] ), 'Deleted what Wordfence left behind: 2 tables, 1 folder and 1 setting.' ), clean_left() ) );
	same( 'begun before: and Undo brings it back', array( true, CLEAN_ALL ), array( clean_undo( $key )['ok'], clean_left() ) );
	clean_end();
} );

group( 'clean: nothing stays in silence', static function () {
	// Two tables and a folder are aside, and nobody can read of what.
	foreach ( array( 'its note is broken', 'the whole copy is gone' ) as $what ) {
		$db = clean_wordfence();
		clean_kill( 'compared' );
		GuardNgin_Clean::start( 'wordfence', false );
		GuardNgin_Clean::$pause = null;
		$key                    = key( GuardNgin_Clean::jobs() );
		unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ], $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] );
		if ( 'the whole copy is gone' === $what ) {
			$db->copies = array();
		} else {
			$db->copies[ "$key|1000000|0" ]['sum'] = 'x';
		}
		GuardNgin_Clean::expire();
		$say = implode( GuardNgin_Clean::open_copies() );
		same( "silent: $what: a person sees what is aside, and has a button", array( true, true, true, true ), array( false !== strpos( $say, "the table ab_guardngin_old_{$key}_0, the table ab_guardngin_old_{$key}_1" ), false !== strpos( $say, "clean/old-$key-2" ), false !== strpos( $say, 'Press "Need help?" and tell us.' ), false !== strpos( $say, 'it stays until ' . wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) ) ) );
		clean_over( time() + 28 * DAY_IN_SECONDS );
		$has = array( clean_left()['aside'], is_dir( WP_CONTENT_DIR . "/guardngin/clean/old-$key-2" ) );
		clean_over( time() + 31 * DAY_IN_SECONDS );
		same( "silent: $what: it has its 30 days like every copy", array( array( 2, true ), 0, false, array() ), array( $has, clean_left()['aside'], is_dir( WP_CONTENT_DIR . "/guardngin/clean/old-$key-2" ), $db->copies ) );
	}

	// One copy cannot be brought back into the list, and another one is over.
	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	$db->copies['cx|0|0'] = array( 'n' => '1', 'sum' => '', 'data' => '' );
	$db->mute             = 'REPLACE INTO `ab_guardngin_copy`';
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'silent: it does not stop the others, it stays itself, and a person sees it', array( array( 'cx|0|0' ), array( 'A copy that GuardNgin cannot read, and so it stays. Press "Need help?" and tell us.' ) ), array( array_keys( $db->copies ), GuardNgin_Clean::open_copies() ) );
	$db->mute = '';

	// Its days are over, and the database does not delete it.
	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	foreach ( array( 2 => 0, 8 => 1 ) as $days => $want ) {
		$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['done'] = time() - 40 * DAY_IN_SECONDS;
		$GLOBALS['options'][ GuardNgin_Clean::JOBS ][ $key ]['seen'] = time() - $days * DAY_IN_SECONDS;
		same( "silent: it should be gone for $days days", $want, substr_count( implode( GuardNgin_Clean::open_copies() ), 'A copy of what Wordfence left: it should be gone since ' ) );
	}

	// The job is at its end, and one of its tables is still aside.
	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	$db->tables[ "ab_guardngin_old_{$key}_0" ] = 1;
	GuardNgin_Clean::expire();
	same( 'silent: a table that nobody knew of', true, false !== strpos( implode( GuardNgin_Clean::open_copies() ), "A copy of what Wordfence left, with the table ab_guardngin_old_{$key}_0: it stays until " ) );
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'silent: and it goes with its copy', array( 0, array() ), array( clean_left()['aside'], $db->copies ) );

	// A line with Undo is in History, or it is not.
	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	unset( $GLOBALS['options'][ GuardNgin_Clean::JOBS ] );
	GuardNgin_Clean::expire();
	$say = array( implode( GuardNgin_Clean::open_copies() ) );
	$GLOBALS['options'][ GuardNgin_Fixes::LOG ] = array( array( 'key' => 'k', 'fix' => 'clean-wordfence', 'time' => time(), 'by' => '', 'ok' => true, 'message' => '', 'old' => array(), 'new' => array( 'job' => $key ), 'undone' => 0 ) );
	$say[] = implode( GuardNgin_Clean::open_copies() );
	same( 'silent: it speaks of Undo only when there is a line for it', array( false, true, true, false ), array( strpos( $say[0], 'Undo is in History' ), false !== strpos( $say[0], 'Need help?' ), false !== strpos( $say[1], 'Undo is in History' ), strpos( $say[1], 'Need help?' ) ) );
	clean_end();
} );

group( 'clean: a clock that jumps', static function () {
	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	$all = $db->copies;
	$far = time() + 400 * DAY_IN_SECONDS;
	GuardNgin_Clean::expire( $far );
	GuardNgin_Clean::expire( $far + DAY_IN_SECONDS - 60 );
	same( 'clock: one wrong day deletes nothing', array_keys( $all ), array_keys( $db->copies ) );
	GuardNgin_Clean::expire();
	same( 'clock: it is right again, so that look is forgotten', false, isset( GuardNgin_Clean::jobs()[ $key ]['seen'] ) );
	GuardNgin_Clean::expire( $far + 2 * DAY_IN_SECONDS );
	same( 'clock: wrong once more, and it begins again', array_keys( $all ), array_keys( $db->copies ) );
	GuardNgin_Clean::expire();
	$far = time() + 31 * DAY_IN_SECONDS;
	GuardNgin_Clean::expire( $far + 300 * DAY_IN_SECONDS );
	clean_over( $far );
	same( 'clock: after 30 days and two looks it goes, also after one more wrong day', array( array(), array() ), array( $db->copies, GuardNgin_Clean::jobs() ) );
	clean_end();
} );

group( 'clean: the website was moved', static function () {
	// Another website on the same server, with the same folder: the old path of this one.
	$other = dirname( WP_CONTENT_DIR ) . '/other/wp-content';
	$move  = static function ( $key, $change ) use ( $other ) {
		$jobs = GuardNgin_Clean::jobs();
		$jobs[ $key ] = $change( $jobs[ $key ] );
		$GLOBALS['options'][ GuardNgin_Clean::JOBS ] = $jobs;
		GuardNgin_Clean_Copy::note( $key, $jobs[ $key ], time() );
	};
	$path = static function ( $job ) use ( $other ) {
		$job['things'][2]['name'] = $other . '/wflogs';
		return $job;
	};
	mkdir( $other, 0755, true );
	$db  = clean_wordfence();
	$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
	$move( $key, $path );
	$r = clean_undo( $key );
	same( 'moved: Undo writes into this website, and not into the other one', array( true, CLEAN_ALL, array() ), array( $r['ok'], clean_left(), dir_names( $other ) ) );

	$db = clean_wordfence();
	clean_kill( 'away' );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	mkdir( $other . '/wflogs', 0755 );
	foreach ( dir_names( WP_CONTENT_DIR . '/wflogs' ) as $file ) {
		copy( WP_CONTENT_DIR . "/wflogs/$file", "$other/wflogs/$file" );
		touch( "$other/wflogs/$file", filemtime( WP_CONTENT_DIR . "/wflogs/$file" ) );
	}
	$move( key( GuardNgin_Clean::jobs() ), $path );
	GuardNgin_Clean::go();
	same( 'moved: in the middle: the folder of this website goes, the other one stays', array( CLEAN_NONE, array( 'ips.php', 'rules.php' ) ), array( clean_left(), dir_names( $other . '/wflogs' ) ) );
	wipe( dirname( $other ) );

	// The tables have another start now: a second website in the same database.
	$names = array(
		'written down'     => static function ( $job ) {
			$job['prefix'] = 'xy_';
			return $job;
		},
		'begun by 1.5.3' => static function ( $job ) {
			unset( $job['prefix'] );
			$job['things'][0]['name'] = 'xy_wfhits';
			return $job;
		},
	);
	foreach ( $names as $what => $change ) {
		$db  = clean_wordfence();
		$key = GuardNgin_Clean::start( 'wordfence', false )['new']['job'];
		$move( $key, $change );
		$r = clean_undo( $key );
		same( "moved: other names of tables, $what: Undo touches nothing and says it", array( false, true, CLEAN_NONE, false, true ), array( $r['ok'], false !== strpos( $r['message'], 'its tables have other names now' ), clean_left(), isset( $db->tables['xy_wfhits'] ), count( $db->copies ) > 4 ) );
	}
	$db = clean_wordfence();
	clean_kill( 'compared' );
	GuardNgin_Clean::start( 'wordfence', false );
	GuardNgin_Clean::$pause = null;
	$key                    = key( GuardNgin_Clean::jobs() );
	$move( $key, $names['written down'] );
	GuardNgin_Clean::go();
	same( 'moved: other names in the middle: it stops, everything stays, and a person sees it', array( 2, true, 1, false ), array( clean_left()['aside'], count( $db->copies ) > 4, count( GuardNgin_Clean::open_copies() ), isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ) ) );
	GuardNgin_Clean::expire();
	clean_over( time() + 31 * DAY_IN_SECONDS );
	same( 'moved: what is aside has its 30 days too', array( 0, array() ), array( clean_left()['aside'], $db->copies ) );

	$twice = array();
	foreach ( GuardNgin_Clean_List::all() as $slug => $p ) {
		foreach ( array_keys( isset( $p['folders'] ) ? $p['folders'] : array() ) as $a ) {
			foreach ( array_keys( $p['folders'] ) as $b ) {
				$a !== $b && substr( $a, - strlen( "/$b" ) ) === "/$b" && $twice[] = "$slug $a";
			}
		}
	}
	same( 'moved: the end of a path says which folder of the list it is', array(), $twice );
	clean_end();
} );

clean_empty();
unset( $GLOBALS['main_site'] );
GuardNgin_Clean_List::$points = false;

group( 'clean: a folder with rights that are less than usual', static function () {
	$c     = 'GuardNgin_Clean_Files';
	$dir   = WP_CONTENT_DIR . '/plugins/locked';
	$new   = WP_CONTENT_DIR . '/guardngin/clean/new-locked';
	wp_mkdir_p( $dir . '/sub' );
	wp_mkdir_p( dirname( $new ) );
	$text = str_repeat( 'read only ', 70000 );
	file_put_contents( $dir . '/big.pack', $text );
	chmod( $dir . '/big.pack', 0444 );
	$parts = array();
	do {
		$p       = $c::portion( $dir, $parts ? end( $parts )['last'] : array() );
		$parts[] = $p;
	} while ( $p['more'] );
	$ok = array_map( static function ( $p ) use ( $c, $new ) {
		return $c::fill( $new, $p['raw'] ) && $c::fill( $new, $p['raw'] );
	}, $parts );
	same( 'rights: a read-only file of several parts is built, and each part can come twice', array( array( true, true ), true, '0444' ), array( $ok, file_get_contents( $new . '/big.pack' ) === $text, substr( sprintf( '%o', fileperms( $new . '/big.pack' ) ), -4 ) ) );
	chmod( $dir . '/sub', 0555 );
	same( 'rights: a folder that could not be made again as it was stays', 'a folder in it is locked against changes', $c::paths( $dir ) );
	chmod( $dir . '/sub', 0755 );
	clearstatcache();
	same( 'rights: an open one goes', true, is_array( $c::paths( $dir ) ) );
} );
