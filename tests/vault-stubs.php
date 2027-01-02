<?php
/**
 * Stand-ins for test-vault.php: a database on SQLite, the installer of WordPress, GitHub, and the functions of Form Vault.
 *
 * @package GuardNgin
 */

defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );

/** Real questions, with the same tables as the plugins make. */
class Vault_Db extends Fake_Db {
	public $prefix = 'wp_';
	public $sick   = '';
	public $asked  = array();
	public $wrong  = array(); // Tables that are not there. MySQL has an error for these, and WordPress writes it into a log.
	private $db;
	public function __construct() {
		$this->db = new PDO( 'sqlite::memory:' );
		$this->db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$concat = static function ( ...$parts ) {
			return in_array( null, $parts, true ) ? null : implode( '', $parts );
		};
		$seconds = static function ( $t ) {
			return $t && $t > '0000-01-01' ? strtotime( "$t UTC" ) + 62167219200 : null;
		};
		foreach ( array( 'CONCAT' => $concat, 'TO_SECONDS' => $seconds ) as $name => $does ) {
			// Since PHP 8.5 this one is old, and the new one is not in PHP 7.4 to 8.3.
			$this->db instanceof \Pdo\Sqlite ? $this->db->createFunction( $name, $does ) : @$this->db->sqliteCreateFunction( $name, $does ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$this->db->exec( "CREATE TABLE wp_posts ( ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT DEFAULT 'publish', post_password TEXT DEFAULT '', post_content TEXT DEFAULT '', post_date TEXT, post_date_gmt TEXT, post_modified TEXT DEFAULT '0000-00-00 00:00:00', post_modified_gmt TEXT DEFAULT '0000-00-00 00:00:00' )" );
		$this->db->exec( 'CREATE TABLE wp_postmeta ( meta_id INTEGER PRIMARY KEY, post_id INTEGER, meta_key TEXT, meta_value TEXT )' );
	}
	public function run( $sql, $args = array() ) {
		$this->db->prepare( $sql )->execute( $args );
	}
	private function ask( $q, $how = PDO::FETCH_COLUMN ) {
		list( $sql, $args ) = is_array( $q ) ? $q : array( $q, array() );
		$args               = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		$this->last_error   = '';
		$this->asked[]      = $sql;
		if ( $this->sick && false !== strpos( $sql, $this->sick ) ) {
			$this->last_error = 'gone away';
			return array();
		}
		if ( 0 === strpos( $sql, 'SHOW TABLES LIKE' ) ) {
			$sql  = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?";
			$args = array( stripslashes( $args[0] ) );
		}
		if ( preg_match( '~^SHOW COLUMNS FROM `(\w+)`$~', $sql, $m ) ) {
			$sql = "SELECT name FROM pragma_table_info( '$m[1]' )";
			if ( ! $this->db->query( $sql )->fetchAll() ) {
				$this->wrong[] = $m[1];
			}
		}
		$sql = preg_replace( '~LIKE (%s|\'[^\']*\')~', "LIKE $1 ESCAPE '\\'", $sql );
		try {
			$st = $this->db->prepare( str_replace( '%s', '?', $sql ) );
		} catch ( PDOException $e ) {
			if ( ! preg_match( '~no such table: (\w+)~', $e->getMessage(), $m ) ) {
				throw $e;
			}
			$this->wrong[]    = $m[1];
			$this->last_error = 'There is no such table.';
			return array();
		}
		$st->execute( $args );
		return $st->fetchAll( $how );
	}
	public function get_col( $q ) {
		return array_map( 'strval', $this->ask( $q ) );
	}
	public function get_results( $q = null, $how = '' ) {
		return $this->ask( $q, PDO::FETCH_NUM );
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && in_array( $q[1][0], array( 'active_plugins', 'active_sitewide_plugins' ), true ) ) {
			return parent::get_var( $q ); // The options are not in this database.
		}
		$r = $this->ask( $q );
		return $r ? (string) $r[0] : null;
	}
}

function sanitize_textarea_field( $v ) {
	return trim( strip_tags( (string) $v ) );
}
function get_gmt_from_date( $t ) {
	return ( new DateTimeImmutable( $t, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
}
/** As WordPress: the file runs once before it is in the list. */
function activate_plugin( $file ) {
	$GLOBALS['steps'][] = 'on';
	$r                  = $GLOBALS['on_activate'] ? $GLOBALS['on_activate']( $file ) : null;
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$on   = (array) get_option( 'active_plugins', array() );
	$on[] = $file;
	sort( $on );
	update_option( 'active_plugins', $on );
	return null;
}
function deactivate_plugins( $file, $silent = false, $network_wide = null ) {
	$GLOBALS['steps'][] = 'off';
	$GLOBALS['wide']    = $network_wide; // Null = also in the whole network, when it is on there.
	empty( $GLOBALS['on_deactivate'] ) || $GLOBALS['on_deactivate']( $file ); // join 160
	if ( isset( $GLOBALS['sticks'] ) && in_array( $file, $GLOBALS['sticks'], true ) ) {
		return; // Other code puts it into the list again.
	}
	$on = (array) get_option( 'active_plugins', array() );
	$silent || do_action( 'deactivated_plugin', $file ); // As WordPress: the list is read before, and written after it.
	update_option( 'active_plugins', array_values( array_diff( $on, (array) $file ) ) );
}
/** WordPress leaves the reason in here, and gives back nothing. */
class Automatic_Upgrader_Skin {
	public $result = null;
}
/**
 * Unpacks the zip as WordPress does. $GLOBALS['unpack']: dead = PHP is killed before the first file, half = after the first
 * one, full = the disk is full after the first one, none = it is full already, early =
 * PHP is killed before the old files are gone, lost = WordPress says that all is well, but the last file is not there.
 */
class Plugin_Upgrader {
	private $skin;
	public function __construct( $skin ) {
		$this->skin = $skin;
	}
	public function install( $file, $args = array() ) {
		$GLOBALS['steps'][] = 'unpack';
		$to                 = WP_PLUGIN_DIR . '/form-vault';
		$look               = new ZipArchive(); // lane standard: other plugins too.
		if ( true === $look->open( $file ) && 0 !== strpos( (string) $look->getNameIndex( 0 ), 'form-vault/' ) ) {
			$to = WP_PLUGIN_DIR . '/' . strtok( (string) $look->getNameIndex( 0 ), '/' );
		}
		if ( file_exists( $to ) && empty( $args['overwrite_package'] ) ) {
			$this->skin->result = new WP_Error( 'folder_exists', 'Destination folder already exists. ' . $to . '/' );
			return null;
		}
		if ( 'none' === $GLOBALS['unpack'] ) {
			return null; // Not even a reason.
		}
		if ( 'early' === $GLOBALS['unpack'] ) {
			throw new Exception( 'PHP was killed' );
		}
		wipe( $to );
		$z = new ZipArchive();
		$z->open( $file );
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			if ( 'dead' === $GLOBALS['unpack'] || ( $i && 'half' === $GLOBALS['unpack'] ) ) {
				is_dir( $to ) || mkdir( $to, 0777, true );
				throw new Exception( 'PHP was killed' );
			}
			if ( $i && 'full' === $GLOBALS['unpack'] ) {
				$this->skin->result = new WP_Error( 'copy_failed', 'Could not copy file. ' . $to . '/' . basename( $z->getNameIndex( $i ) ) );
				return null;
			}
			if ( 'lost' === $GLOBALS['unpack'] && $i === $z->numFiles - 1 ) {
				continue;
			}
			$one = WP_PLUGIN_DIR . '/' . $z->getNameIndex( $i );
			is_dir( dirname( $one ) ) || mkdir( dirname( $one ), 0777, true );
			file_put_contents( $one, $z->getFromIndex( $i ) );
		}
		$z->close();
		return true;
	}
}
function wp_tempnam( $name ) {
	$file = ABSPATH . 'download-' . $name . '-' . count( $GLOBALS['asked'] ) . '.tmp';
	touch( $file );
	return $file;
}
function wp_remote_retrieve_header( $r, $name ) {
	return isset( $r['headers'][ $name ] ) ? $r['headers'][ $name ] : '';
}

if ( class_exists( 'GuardNgin_Vault_Install', false ) ) {
	/** With a key of this test. */
	class Vault_Test extends GuardNgin_Vault_Install {
		public static $key = '';
		public static function get() {
			return static::download();
		}
		protected static function proven( $text, $signature ) {
			$s = base64_decode( $signature, true );
			return is_string( $s ) && 64 === strlen( $s ) && sodium_crypto_sign_verify_detached( $s, $text, self::$key );
		}
	}
}

/** The first step of a fix, for a test that lets PHP die in the second one. */
class Vault_Fixes extends GuardNgin_Fixes {
	public static function __callStatic( $name, $args ) {
		return vault_call( method_exists( 'GuardNgin_Fixes', $name ) ? 'GuardNgin_Fixes' : 'GuardNgin_Fix_Log', $name, ...$args );
	}
}

// $GLOBALS['fv_later']: they come later, when a test loads Form Vault. Then nothing has to be told, see vault_request().
if ( empty( $GLOBALS['fv_later'] ) ) {
	require __DIR__ . '/vault-functions.php';
}

/**
 * The next request: WordPress loads the plugins that are on. A function cannot be taken away again in this PHP, so
 * GuardNgin is told that Form Vault is off.
 */
function vault_request() {
	GuardNgin_Vault_Link::$off = empty( $GLOBALS['fv_later'] ) && ! array_filter( (array) get_option( 'active_plugins', array() ), static function ( $f ) {
		return in_array( basename( $f ), array( 'form-vault.php', 'divi-form-vault.php' ), true );
	} );
}

/** What Form Vault says when nothing has happened. */
function vault_state() {
	return array(
		'status' => array( 'version' => '2.0.1', 'sources' => array( 'divi' ), 'healthy' => true, 'saves_since' => 1, 'leads_30_days' => 12, 'last_lead' => 1798700000, 'oldest_lead' => 1 ),
		'test'   => true,
		'marked' => array(),
		'sent'   => array(),
		'checked' => array(),
		'writes' => false, // Does the mark go into the table, too?
		'slow'   => false,
		'import' => array( 'found' => 0, 'will_fail' => 0, 'readable' => true, 'running' => false, 'done' => false, 'complete' => false, 'moved' => 0, 'left' => 0 ),
	);
}
// Its functions ask these two. They are there from now on, also in a PHP that does not run the tests of Form Vault.
$GLOBALS['fv']          = vault_state();
$GLOBALS['on_activate'] = null;

/** A website with a Divi form on page 7. Every page answers, unless $GLOBALS['broken_page'] says something else. */
function vault_site( $forms = true ) {
	$GLOBALS['options']     = array( 'active_plugins' => array() ); // WordPress always has this row.
	$GLOBALS['hooks']       = array();
	$GLOBALS['wpdb']        = new Vault_Db();
	$GLOBALS['template']    = 'Divi';
	$GLOBALS['method']      = 'direct';
	$GLOBALS['steps']       = array();
	$GLOBALS['asked']       = array();
	$GLOBALS['on_activate'] = null;
	$GLOBALS['sticks']      = array();
	$GLOBALS['unpack']      = '';
	$GLOBALS['zone']        = 'UTC';
	$GLOBALS['cron']        = array();
	$GLOBALS['fv']          = vault_state();
	$GLOBALS['broken_page'] = array(); // Part of the address => always, code or half (these two: only with Form Vault).
	$GLOBALS['server']      = static function ( $url ) {
		foreach ( $GLOBALS['broken_page'] as $part => $how ) {
			$with = array_filter( (array) get_option( 'active_plugins', array() ), static function ( $f ) {
				return in_array( basename( $f ), array( 'form-vault.php', 'divi-form-vault.php' ), true );
			} );
			if ( false !== strpos( $url, $part ) && ( 'always' === $how || $with ) ) {
				return array( 'code' => 'half' === $how ? 200 : 500, 'headers' => array(), 'body' => '<html>' );
			}
		}
		return array( 'code' => 200, 'headers' => array(), 'body' => '<html></html>' );
	};
	WPCF7_ContactForm::$all = array();
	if ( $forms ) {
		$GLOBALS['wpdb']->run( "INSERT INTO wp_posts ( ID, post_type, post_content ) VALUES ( 7, 'page', '[et_pb_section][et_pb_contact_form title=\"x\"]' )" );
	}
	vault_pages();
	foreach ( array( WP_PLUGIN_DIR, ABSPATH . 'wp-admin/includes' ) as $dir ) {
		is_dir( $dir ) || mkdir( $dir, 0777, true );
	}
	foreach ( array( 'file', 'misc', 'plugin', 'class-wp-upgrader' ) as $f ) {
		is_file( ABSPATH . "wp-admin/includes/$f.php" ) || file_put_contents( ABSPATH . "wp-admin/includes/$f.php", '<?php' );
	}
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	wipe( WP_PLUGIN_DIR . '/divi-form-vault' );
	array_map( 'unlink', function_exists( 'glob' ) ? glob( ABSPATH . 'download-*.tmp' ) : array() );
	vault_request();
}

/**
 * One saved enquiry of a person. Every plugin keeps it in its own way.
 *
 * @param string $by   legacy, divi or cf7 (in Form Vault), old (Divi Contact Form DB), flamingo, cfdb7.
 * @param int    $t    Unix time.
 * @param string $name Name. The address is made from it.
 * @param string $text Message.
 * @param array  $more is_spam, mark (what Form Vault knows about the email), raw (what the old plugin saved), add (more fields).
 */
function vault_enquiry( $by, $t, $name, $text = 'Hello', $more = array() ) {
	$db   = $GLOBALS['wpdb'];
	$at   = gmdate( 'Y-m-d H:i:s', $t );
	$mail = strtolower( $name ) . '@example.com';
	$db->run( "CREATE TABLE IF NOT EXISTS wp_dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT DEFAULT 'legacy', is_spam INTEGER DEFAULT 0, submitted_at TEXT, fields TEXT )" );
	$db->run( 'CREATE TABLE IF NOT EXISTS wp_db7_forms ( form_id INTEGER PRIMARY KEY, form_value TEXT, form_date TEXT )' );
	if ( 'cfdb7' === $by ) {
		$db->run( 'INSERT INTO wp_db7_forms ( form_value, form_date ) VALUES ( ?, ? )', array( serialize( array( 'cfdb7_status' => 'unread', 'your-name' => $name, 'your-email' => $mail, 'your-message' => str_replace( array( '/', '\\', '"', "'" ), array( '&#047;', '&#092;', '&quot;', '&#039;' ), $text ) ) + ( isset( $more['add'] ) ? $more['add'] : array() ) ), $at ) );
	} elseif ( 'old' === $by || 'flamingo' === $by ) {
		$db->run( 'INSERT INTO wp_posts ( post_type, post_date, post_date_gmt ) VALUES ( ?, ?, ? )', array( 'old' === $by ? 'divi_cf_db' : 'flamingo_inbound', $at, $at ) );
		$list = array( array( 'label' => 'Name', 'value' => $name ), array( 'label' => 'Email', 'value' => $mail ), array( 'label' => 'Phone', 'value' => '-' ), array( 'label' => 'Message', 'value' => $text ) );
		$meta = 'old' === $by ? array( 'sb_divi_cfd' => isset( $more['raw'] ) ? $more['raw'] : serialize( array( 'data' => json_encode( $list ), 'post' => array( 'token' => mt_rand() ) ) ) ) : array( '_field_your-name' => $name, '_field_your-email' => $mail, '_field_your-message' => $text, '_from_name' => "$name via the website", '_subject' => 'A question' ) + ( isset( $more['add'] ) ? $more['add'] : array() );
		foreach ( $meta as $k => $v ) {
			$db->run( 'INSERT INTO wp_postmeta ( post_id, meta_key, meta_value ) VALUES ( ( SELECT MAX( ID ) FROM wp_posts ), ?, ? )', array( $k, $v ) );
		}
	} else {
		$fields = array( 'name' => $name, 'email' => $mail, 'message' => $text ) + ( isset( $more['mark'] ) ? array( '_mail' => $more['mark'] ) : array() ) + ( isset( $more['add'] ) ? $more['add'] : array() );
		$db->run( 'INSERT INTO wp_dfv_submissions ( source, is_spam, submitted_at, fields ) VALUES ( ?, ?, ?, ? )', array( $by, isset( $more['is_spam'] ) ? $more['is_spam'] : 0, $at, json_encode( $fields ) ) );
	}
}

/** An object in a saved list must never come to life. */
class Vault_Trap {
	public static $sprung = 0;
	public function __wakeup() {
		++self::$sprung;
	}
}

/**
 * Which code sent an email, as Easy WP SMTP and WP Mail SMTP write it.
 *
 * @param string $by cf7, divi, divi5, core or other.
 */
function vault_code( $by ) {
	$files = array(
		'cf7'   => 'plugins/contact-form-7/includes/mail.php',
		'divi'  => 'themes/Divi/includes/builder/module/ContactForm.php',
		'divi5' => 'themes/Divi/includes/builder-5/server/Packages/ModuleLibrary/ContactForm/ContactFormModule.php',
		'other' => 'plugins/contact-form-7-helper/mail.php',
	);
	return json_encode( array( 'file' => '/home/x/public_html/' . ( 'core' === $by ? 'wp-includes/pluggable.php' : 'wp-content/' . $files[ $by ] ), 'line' => 646 ) );
}

/** The empty record of Easy WP SMTP. Lines that do not say which code sent the email are from Divi. */
function vault_log() {
	$GLOBALS['wpdb']->run( "CREATE TABLE IF NOT EXISTS wp_easywpsmtp_debug_events ( id INTEGER PRIMARY KEY, content TEXT, initiator TEXT DEFAULT '" . vault_code( 'divi' ) . "', event_type INTEGER, created_at TEXT )" );
}

/** Emails that failed, in the record of Easy WP SMTP: Unix times, or a code of vault_code() for all behind it. At first: Divi. */
function vault_refused( ...$times ) {
	$by = 'divi';
	vault_log();
	foreach ( $times as $t ) {
		if ( is_string( $t ) ) {
			$by = $t;
			continue;
		}
		$GLOBALS['wpdb']->run( "INSERT INTO wp_easywpsmtp_debug_events ( content, initiator, event_type, created_at ) VALUES ( 'secret@example.com', ?, 0, ? )", array( vault_code( $by ), gmdate( 'Y-m-d H:i:s', $t ) ) );
	}
}

/** A page that somebody changed: it shows the time zone (in seconds) of that moment. $date: its own date can be any other one. */
function vault_page( $t, $zone = 0, $date = 0 ) {
	$at = array();
	foreach ( array( $date ? $date : $t, $t ) as $x ) {
		array_push( $at, gmdate( 'Y-m-d H:i:s', $x + $zone ), gmdate( 'Y-m-d H:i:s', $x ) );
	}
	$GLOBALS['wpdb']->run( "INSERT INTO wp_posts ( ID, post_type, post_date, post_date_gmt, post_modified, post_modified_gmt ) VALUES ( ( SELECT MAX( 99, MAX( ID ) ) + 1 FROM wp_posts ), 'page', ?, ?, ?, ? )", $at );
}

/** A website where somebody works: a page every 10 days since 2022, always with this time zone. Null = no pages. */
function vault_pages( $zone = 0 ) {
	$GLOBALS['wpdb']->run( "DELETE FROM wp_posts WHERE post_type = 'page' AND ID <> 7" );
	for ( $x = 1640995200; null !== $zone && $x < time(); $x += 10 * DAY_IN_SECONDS ) {
		vault_page( $x, $zone );
	}
}

/** A form of Contact Form 7 in the database, as that plugin saves it. */
function vault_form( $to = 'client@example.com', $second = false ) {
	$db = $GLOBALS['wpdb'];
	$db->run( "INSERT INTO wp_posts ( post_type ) VALUES ( 'wpcf7_contact_form' )" );
	foreach ( array( '_mail' => array( 'recipient' => $to ), '_mail_2' => array( 'active' => $second, 'recipient' => '[your-email]' ) ) as $k => $v ) {
		$db->run( 'INSERT INTO wp_postmeta ( post_id, meta_key, meta_value ) VALUES ( ( SELECT MAX( ID ) FROM wp_posts ), ?, ? )', array( $k, serialize( $v ) ) );
	}
}

/** Put a Form Vault in a folder. */
function vault_files( $folder = 'form-vault', $on = false ) {
	is_dir( WP_PLUGIN_DIR . "/$folder" ) || mkdir( WP_PLUGIN_DIR . "/$folder" );
	file_put_contents( WP_PLUGIN_DIR . "/$folder/$folder.php", "<?php define( 'DFV_VERSION', 1 );" );
	$on && update_option( 'active_plugins', array( "$folder/$folder.php" ) );
}

/** What is in the zip of a release: name => text. */
function vault_pack( $version = GuardNgin_Vault_Install::FIRST ) {
	return array(
		'form-vault.php'       => "<?php\n/**\n * Version: $version\n */\ndefine( 'DFV_VERSION', '$version' );",
		'includes/class-a.php' => "<?php // A $version",
		'readme.txt'           => "Stable tag: $version",
	);
}

/** The folder form-vault as GuardNgin left it: whole, or with these files only. */
function vault_ours( $only = null, $record = array() ) {
	$pack = vault_pack();
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	mkdir( WP_PLUGIN_DIR . '/form-vault/includes', 0777, true );
	foreach ( null === $only ? array_keys( $pack ) : $only as $name ) {
		file_put_contents( WP_PLUGIN_DIR . '/form-vault/' . $name, $pack[ $name ] );
	}
	update_site_option( GuardNgin_Vault_Install::FILES, $record + array( 'version' => GuardNgin_Vault_Install::FIRST, 'files' => array_map( 'strlen', $pack ), 'before' => array(), 'done' => null === $only ? 1 : 0, 'bad' => null === $only ? 0 : 1, 'time' => time() - 86400 ) );
}

/** The files in the folder form-vault. */
function vault_folder() {
	$out = array();
	$dir = WP_PLUGIN_DIR . '/form-vault';
	foreach ( is_dir( $dir ) ? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) : array() as $f ) {
		$out[] = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) );
	}
	sort( $out );
	return $out;
}

/** The newest release on GitHub. */
function vault_release( $version = GuardNgin_Vault_Install::FIRST, $sign = true, $more = array() ) {
	$pair            = sodium_crypto_sign_keypair();
	Vault_Test::$key = sodium_crypto_sign_publickey( $pair );
	$zip             = ABSPATH . 'fv.zip';
	$z               = new ZipArchive();
	$z->open( $zip, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( vault_pack( $version ) as $name => $text ) {
		$z->addFromString( 'form-vault/' . $name, $text );
	}
	foreach ( $more as $name => $text ) {
		$z->addFromString( $name, $text );
	}
	$z->close();
	$url               = "https://github.com/innovative-hub-malaysia/form-vault/releases/download/v$version/form-vault-$version.zip";
	$sig               = base64_encode( sodium_crypto_sign_detached( "form-vault release\n$version\n" . hash_file( 'sha256', $zip ), sodium_crypto_sign_secretkey( $pair ) ) );
	$GLOBALS['zips']   = array( $url => $zip );
	$pages             = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $to, $args ) use ( $url, $sig, $version, $sign, $pages ) {
		if ( 0 === strpos( $to, 'https://api.github.com/' ) ) {
			$GLOBALS['agent'] = $args['user-agent'];
			return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'tag_name' => "v$version", 'assets' => array( array( 'browser_download_url' => 'https://evil.example.com/x.zip' ) ) ) ) );
		}
		if ( "$url.sig" === $to ) {
			return array( 'code' => $sign ? 200 : 404, 'headers' => array(), 'body' => $sign ? $sig : '' );
		}
		if ( $url === $to ) {
			// As WordPress: it stops writing at the limit, and says nothing about that.
			$text = file_get_contents( $GLOBALS['zips'][ $url ] );
			if ( empty( $args['stream'] ) || empty( $args['limit_response_size'] ) ) {
				return new WP_Error( 'x', 'The whole zip in the memory, or without a limit.' );
			}
			file_put_contents( $args['filename'], substr( $text, 0, empty( $GLOBALS['cut'] ) ? $args['limit_response_size'] : $GLOBALS['cut'] ) );
			return array( 'code' => 200, 'headers' => empty( $GLOBALS['no_length'] ) ? array( 'content-length' => (string) strlen( $text ) ) : array(), 'body' => '' );
		}
		return $pages( $to, $args );
	};
}

/** The seconds of all enquiries that got a mark, also of those that got it by their number. */
function vault_marked( $what = 'marked' ) {
	$out = array();
	foreach ( $GLOBALS['fv'][ $what ] as $m ) {
		$out = array_merge( $out, is_array( $m ) ? $m : array( strtotime( $GLOBALS['wpdb']->get_var( "SELECT submitted_at FROM wp_dfv_submissions WHERE id = $m" ) . ' UTC' ) ) );
	}
	sort( $out );
	return $out;
}

/** The points of these steps: id => item. */
function vault_points( ...$steps ) {
	vault_request();
	$out = array();
	foreach ( $steps ? $steps : array( 'here', 'unsent', 'past', 'old' ) as $s ) {
		$job = new GuardNgin_Job();
		do {
			$items = GuardNgin_Runner::step( 'vault', $s, $job );
		} while ( null === $items );
		foreach ( $items as $i ) {
			$out[ $i['id'] ] = $i;
		}
	}
	return $out;
}

/** Call a private function. */
function vault_call( $class, $name, ...$args ) {
	$m = new ReflectionMethod( $class, $name );
	PHP_VERSION_ID < 80100 && $m->setAccessible( true );
	return $m->invoke( null, ...$args );
}

/**
 * One website with all of it: two kinds of forms, old enquiries, emails that failed, the import. The answers must be the
 * same wherever Form Vault runs from.
 *
 * @param bool $inside Is it a part of another plugin?
 * @return array What GuardNgin says and what it gives to Form Vault, before and after the import.
 */
function vault_everything( $inside = false ) {
	vault_site();
	GuardNgin_Vault::init();
	$old = 'sb_divi_contact_form_db/sb_divi_contact_form_db.php';
	$inside || vault_files( 'form-vault' );
	update_option( 'active_plugins', array( $inside ? 'guardngin/guardngin.php' : 'form-vault/form-vault.php', $old ) );
	new WPCF7_ContactForm( 5, array() );
	$fv                      = &$GLOBALS['fv'];
	$fv['status']['sources'] = array( 'divi', 'cf7' );
	$fv['status']['unsent']  = array( 'open' => 2, 'first' => 1735689600, 'last' => 1735789600 );
	$t                       = 1735689600; // 1 January 2025.
	foreach ( array( 'Ann', 'Bob', 'Cat', 'Dan' ) as $i => $name ) {
		vault_enquiry( 'old', $t + $i * 100000, $name );
	}
	vault_enquiry( 'cf7', $t + 100000, 'Eve' );
	vault_form();
	vault_refused( $t, 'cf7', $t + 100000, 'divi', $t + 100000, $t + 200000 );
	$fv['import']['found'] = 4;
	$say                   = static function () use ( &$fv ) {
		$out = array();
		foreach ( vault_points() as $id => $p ) {
			$out[ $id ] = array( $p['status'], $p['title'], $p['fix'] );
		}
		$out['marked'] = vault_marked();
		$out['times']  = get_option( GuardNgin_Vault_Work::PAST )['times'];
		return $out;
	};
	$all = array( $say() );
	GuardNgin_Vault_Work::start();
	foreach ( array( 'Ann', 'Bob', 'Cat', 'Dan' ) as $i => $name ) {
		vault_enquiry( 'legacy', $t + $i * 100000, $name );
	}
	$all[]        = $say();
	$item         = GuardNgin_Tools::item( 'x', 'ok', 'Form', 'It was sent.' );
	$fv['test']   = false;
	$all['test']  = array( GuardNgin_Vault_Work::tested( $item, 5, $t, 'mail_sent', false )['title'], $fv['asked'] );
	$all['seen']  = GuardNgin_Vault::state( 'seen' );
	$all['steps'] = $GLOBALS['steps'];
	return $all;
}

/** The answers. */
function vault_everything_is() {
	$t     = 1735689600;
	$vault = array( 'ok', 'Form Vault keeps the enquiries. In 30 days: 12', '' );
	$open  = array( 'ask', 'Enquiries that were saved, but nobody got the email: 2', '' );
	$dan   = array( 'info', 'Not known for 1 enquiry: the record of emails does not cover their time', '' );
	return array(
		array(
			'vault'        => $vault,
			'vault-unsent' => $open,
			'vault-past'   => array( 'ask', '3 enquiries since 1 January 2025 were saved but not sent by email', 'vault-past-told' ),
			'vault-uncovered' => $dan,
			'vault-old'    => array( 'ask', 'Old enquiries that are not in Form Vault yet: 4', 'vault-import' ),
			'marked'       => array( $t + 100000 ),
			'times'        => array( $t, $t + 100000, $t + 200000 ),
		),
		array(
			'vault'        => $vault,
			'vault-unsent' => $open,
			'vault-past'   => array( 'ok', 'The enquiries from 1 January 2025 to 3 January 2025 were compared with the record of failed emails', '' ),
			'vault-uncovered' => $dan,
			'vault-old'    => array( 'ok', 'All old enquiries are in Form Vault: 4', '' ),
			'marked'       => array( $t, $t + 100000, $t + 100000, $t + 100000, $t + 200000 ),
			'times'        => array(),
		),
		'test'  => array( 'Form, but Form Vault did not save it', array( '5', $t ) ),
		'seen'  => 1,
		'steps' => array( 'off' ), // The old plugin, after the import. Nothing was installed or switched on.
	);
}
