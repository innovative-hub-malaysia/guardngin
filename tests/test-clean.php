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
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $dir ) {
		return is_dir( $dir ) || mkdir( $dir, 0755, true );
	}
}
if ( ! function_exists( 'get_template' ) ) {
	function get_template() {
		return 'theme';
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
			$l::fits( $p['tables'], $name, true ) && 'redirection redirection_items' !== "$slug $name" && $hits[] = $slug . ' ' . $name;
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
		return array( GuardNgin_Clean_Proof::CACHE => array( 'time' => 1, 'fix' => 'cache-swap', 'old' => $old ) );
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
	same( 'point: tables are one click', array( 'ask', 'clean-yarpp', '' ), $look( $heavy + $light ) );
	same( 'point: somebody uses it', array( 'info', '', '' ), $look( $heavy, array( 'the theme theme' ) ) );
	same( 'point: not all could be read', array( 'info', '', 'team' ), $look( $heavy, array(), 'wp-content/plugins/x' ) );
	same( 'point: only things that cannot be copied', array( 'info', '', 'team' ), $look( array( 'stay' => array( 'folder wp-content/x' => 'it is very large' ) ) ) );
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
	same( 'point: after 30 days, but a person looks at the page', array( 'info', '', '' ), $look( $light ) );
	GuardNgin_Runner::$timed = true;
	same( 'point: after 30 days at night it goes by itself', array( 'fix', 'clean-yarpp', '' ), $look( $light ) );
	$GLOBALS['options']['guardngin_results']['hacked']['items'][] = GuardNgin_Tools::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' );
	same( 'point: not while there is a sign of a break-in', array( 'info', '', '' ), $look( $light + $heavy ) );
	GuardNgin_Runner::$timed = false;
	$GLOBALS['zone']         = $zone;

	$GLOBALS['options'] = $old;
	GuardNgin_Settings::save( array( 'ignored' => array( 'house-old-tables' ) ) );
	same( 'point: tables that somebody keeps', array( 'info', '', '' ), $look( $heavy ) );
	$GLOBALS['options'] = $old;
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-yarpp' => array( 'why' => 'undone', 'time' => time(), 'message' => '', 'until' => 0 ) );
	same( 'point: somebody took it back', array( 'info', '', '' ), $look( $heavy + $light ) );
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
	same( 'ManageWP: asks, with two buttons', array( 'ask', 'clean-managewp', array( 'managewp-keep' ) ), array( $i['status'], $i['fix'], $i['fixes'] ) );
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
	same( 'ManageWP: Undo of that asks again, and at once on the dashboard', array( 'ask', 'ask' ), array( GuardNgin_Clean_Look::managewp()[0]['status'], GuardNgin_Runner::results()['housekeeping']['items'][0]['status'] ) );
	update_option( GuardNgin_Clean::OURS, 1 );
	same( 'ManageWP: ours goes at night, so by day it is only said', 'info', GuardNgin_Clean_Look::managewp()[0]['status'] );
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
		$code = "error_reporting( -1 ); define( 'ABSPATH', '/' ); require " . var_export( GUARDNGIN_DIR . 'includes/' . $file, true ) . '; foreach ( ' . var_export( $names, true ) . " as \$c ) { echo (int) class_exists( 'GuardNgin_Clean' . \$c, false ); }";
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
	$no  = 'too large for an own copy, the team does it with a full copy of its own';
	same( 'large: alone', array( 'ab_d' => $no ), $say( 'ab_d' ) );
	same( 'large: together, and a small one still goes', array( 'ab_a' => 'goes', 'ab_b' => $no, 'ab_c' => 'goes' ), $say( 'ab_a', 'ab_b', 'ab_c' ) );
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-wordfence' => array( 'why' => 'failed', 'time' => time(), 'message' => "Nothing was deleted: table ab_a ($no).", 'until' => 0 ) );
	same( 'large: only its packed copy was, and that is known after a try', array( 'ab_a' => $no, 'ab_c' => 'goes' ), $say( 'ab_a', 'ab_c' ) );
	// Saved by a version before 1.5.3.
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ]['clean-wordfence']['message'] = 'Nothing was deleted: table ab_a (too large for an own copy, Innovative Hub does it with a full copy of its own).';
	same( 'large: and after a try of an older version', array( 'ab_a' => $no, 'ab_c' => 'goes' ), $say( 'ab_a', 'ab_c' ) );
	$i = GuardNgin_Clean_Look::item( 'wordfence', array( 'tables' => array(), 'options' => array(), 'jobs' => array(), 'folders' => array(), 'stay' => array( 'table ab_d' => $no ) ) );
	same( 'large: only told, and to our team', array( 'info', '', 'team', true ), array( $i['status'], $i['fix'], $i['who'], false !== strpos( $i['detail'], "table ab_d ($no)" ) ) );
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
clean_empty();
unset( $GLOBALS['main_site'] );
GuardNgin_Clean_List::$points = false;
