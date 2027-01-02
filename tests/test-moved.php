<?php
/**
 * Old enquiries that are in Form Vault too: may they go? Every enquiry in here is invented.
 *
 * @package GuardNgin
 */

$moved_keep = $GLOBALS['wpdb'];
require_once __DIR__ . '/vault-stubs.php';
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
if ( ! function_exists( 'is_serialized' ) ) {
	function is_serialized( $v ) {
		return is_string( $v ) && 1 === preg_match( '~^(?:[abisdO]:|N;)~', $v );
	}
}
if ( ! function_exists( 'get_current_network_id' ) ) {
	function get_current_network_id() {
		return 1;
	}
}
if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $t ) {
		return trim( preg_replace( '~[^a-z0-9%_]+~', '-', strtolower( preg_replace_callback( '~[^\x00-\x7f]~', static function ( $m ) {
			return rawurlencode( $m[0] );
		}, $t ) ) ), '-' );
	}
}

/** A database on SQLite with the tables of the old plugins and of Form Vault. */
class Moved_Db extends Fake_Db {
	public $prefix = 'mv_';
	public $posts  = 'mv_posts';
	public $postmeta = 'mv_postmeta';
	public $sick   = '';
	private $db;
	public function __construct() {
		$this->db = new PDO( 'sqlite::memory:' );
		$this->db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		foreach ( array( 'cf7_vdata ( id INTEGER PRIMARY KEY, created TEXT )', 'cf7_vdata_entry ( id INTEGER PRIMARY KEY, cf7_id INTEGER, data_id INTEGER, name TEXT, value TEXT )', 'posts ( ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_content TEXT, post_excerpt TEXT, post_date TEXT, post_date_gmt TEXT )', 'postmeta ( meta_id INTEGER PRIMARY KEY, post_id INTEGER, meta_key TEXT, meta_value TEXT )', 'dfv_submissions ( id INTEGER PRIMARY KEY, source TEXT, form_id TEXT, submitted_at TEXT, fields TEXT, is_spam INTEGER DEFAULT 0 )' ) as $t ) {
			$this->db->exec( 'CREATE TABLE mv_' . $t );
		}
	}
	public function esc_like( $t ) {
		return $t;
	}
	public function run( $sql, ...$args ) {
		$this->db->prepare( $sql )->execute( $args );
	}
	private function ask( $q, $how ) {
		list( $sql, $args ) = is_array( $q ) ? $q : array( $q, array() );
		$args               = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		$this->last_error   = $this->sick && false !== strpos( $sql, $this->sick ) ? 'gone away' : '';
		if ( 0 === strpos( $sql, 'SHOW TABLES LIKE' ) ) {
			$sql = "SELECT name FROM sqlite_master WHERE name = %s";
		}
		$st = $this->db->prepare( str_replace( array( '%s', '%d', ' IF(' ), array( '?', '?', ' iif(' ), $sql ) );
		foreach ( array_values( $args ) as $n => $v ) {
			$st->bindValue( $n + 1, $v, is_int( $v ) ? PDO::PARAM_INT : PDO::PARAM_STR );
		}
		$st->execute();
		return $this->last_error ? array() : $st->fetchAll( $how );
	}
	public function get_col( $q ) {
		return $this->ask( $q, PDO::FETCH_COLUMN );
	}
	public function get_results( $q = null, $how = '' ) {
		return $this->ask( $q, PDO::FETCH_ASSOC );
	}
	public function get_var( $q ) {
		$r = $this->ask( $q, PDO::FETCH_COLUMN );
		return $r ? (string) $r[0] : null;
	}
}

/** One entry of Advanced CF7 DB on this day of November, 04:00 GMT. */
function moved_old( $id, $texts, $day = null ) {
	$db  = $GLOBALS['wpdb'];
	$gmt = sprintf( '2026-11-%02d 04:00:00', null === $day ? $id : $day );
	$db->run( 'INSERT INTO mv_cf7_vdata VALUES ( ?, ? )', $id, $gmt );
	foreach ( $texts + array( 'submit_time' => get_date_from_gmt_moved( $gmt ), 'submit_ip' => '203.0.113.5' ) as $name => $text ) {
		$db->run( 'INSERT INTO mv_cf7_vdata_entry ( cf7_id, data_id, name, value ) VALUES ( 7, ?, ?, ? )', $id, $name, $text );
	}
}

/** GMT in the time of the website. */
function get_date_from_gmt_moved( $gmt ) {
	return ( new DateTimeImmutable( $gmt, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
}

/** The same in Form Vault. */
function moved_new( $id, $texts, $day = null, $ref = null, $source = 'legacy', $form = '7' ) {
	$ref = null === $ref ? 'cf7db:advanced-cf7-db:' . $id : $ref;
	$GLOBALS['wpdb']->run( 'INSERT INTO mv_dfv_submissions ( source, form_id, submitted_at, fields ) VALUES ( ?, ?, ?, ? )', $source, $form, sprintf( '2026-11-%02d 04:00:00', null === $day ? $id : $day ), json_encode( $texts + ( $ref ? array( '_legacy_ref' => $ref, '_mail' => 'sent' ) : array() ) ) );
}

/** An entry of a plugin for Divi. */
function moved_post( $id, $type, $meta, $status = 'publish' ) {
	$gmt = sprintf( '2026-11-%02d 04:00:00', $id );
	$GLOBALS['wpdb']->run( 'INSERT INTO mv_posts VALUES ( ?, ?, ?, ?, ?, ?, ? )', $id, $type, $status, '', '', get_date_from_gmt_moved( $gmt ), $gmt );
	foreach ( $meta as $key => $v ) {
		$GLOBALS['wpdb']->run( 'INSERT INTO mv_postmeta ( post_id, meta_key, meta_value ) VALUES ( ?, ?, ? )', $id, $key, is_array( $v ) ? serialize( $v ) : $v );
	}
}

/** Compare all: how many, how many are missing, which. */
function moved_all( $slug = 'old-cf7' ) {
	$s = GuardNgin_Clean_Moved::begin( $slug );
	GuardNgin_Job::clock( null );
	while ( ! GuardNgin_Clean_Moved::compare( $s ) ) {
		continue;
	}
	return $s;
}

$moved_zone      = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null;
$GLOBALS['zone'] = '+08:00';

group( 'moved: Advanced CF7 DB, one by one', static function () {
	$say  = static function () {
		$s = moved_all();
		return array( $s['n'], $s['miss'], $s['which'] );
	};
	$text = array( 'your-name' => 'Ben', 'your-message' => "Line 1\nLine 2", 'sum' => '' );
	$GLOBALS['wpdb'] = new Moved_Db();
	for ( $n = 1; $n <= 28; $n++ ) {
		moved_old( $n, array( 'your-name' => "Ben $n" ) + $text );
		moved_new( $n, array( 'your-name' => "Ben $n" ) + $text );
	}
	same( 'all are there', array( 28, 0, array() ), $say() );
	$sum = moved_all()['sum'];
	same( 'the same checksum a second time', $sum, moved_all()['sum'] );
	$db = $GLOBALS['wpdb'];
	$db->run( "UPDATE mv_cf7_vdata_entry SET value = 'Ben 3.' WHERE value = 'Ben 3'" );
	same( 'one letter more in the old one', array( 28, 1, array( 3 ) ), $say() );
	same( 'and another checksum', false, moved_all()['sum'] === $sum );
	$db->run( "UPDATE mv_cf7_vdata_entry SET value = 'Ben 3' WHERE value = 'Ben 3.'" );
	$db->run( "UPDATE mv_dfv_submissions SET submitted_at = '2026-11-04 12:00:00' WHERE id = 4" );
	same( 'another time in Form Vault', array( 28, 1, array( 4 ) ), $say() );
	$db->run( "UPDATE mv_dfv_submissions SET submitted_at = '2026-11-04 04:00:00', form_id = '8' WHERE id = 4" );
	same( 'another form', array( 28, 1, array( 4 ) ), $say() );
	$db->run( "UPDATE mv_dfv_submissions SET form_id = '7' WHERE id = 4" );
	$db->run( 'DELETE FROM mv_dfv_submissions WHERE id IN ( 9, 10 )' );
	same( 'two were deleted in Form Vault', array( 28, 2, array( 9, 10 ) ), $say() );
	moved_new( 9, array( 'your-name' => 'Ben 9' ) + $text );
	moved_new( 10, array( 'your-name' => 'Ben 10' ) + $text );
	same( 'all there again', array( 28, 0, array() ), $say() );
	$db->run( "INSERT INTO mv_cf7_vdata_entry ( cf7_id, data_id, name, value ) VALUES ( 7, 0, 'your-name', 'Nobody' )" );
	same( 'a line without a number', array( 29, 1, array() ), $say() );
	$db->sick = 'dfv_submissions';
	$got      = '';
	try {
		moved_all();
	} catch ( RuntimeException $e ) {
		$got = $e->getMessage();
	}
	same( 'the database does not answer: that is no "all there"', 'The database did not answer.', $got );
} );

group( 'moved: how the old plugin wrote a text', static function () {
	$GLOBALS['wpdb'] = new Moved_Db();
	moved_old( 1, array( 'a&quot;b' => 'Tan &amp; Sons', 'x' => '5 &lt; 6 & 7', '_wpcf7_x' => 'z', 'g-recaptcha-response' => 'token' ) );
	moved_new( 1, array( 'a"b' => 'Tan & Sons', 'x' => '5 &lt; 6 & 7' ) );
	$s = moved_all();
	same( 'codes of HTML only when all of the text has them, and no token', array( 1, 0 ), array( $s['n'], $s['miss'] ) );
	$GLOBALS['wpdb']->run( 'DELETE FROM mv_cf7_vdata' );
	$GLOBALS['wpdb']->run( "UPDATE mv_cf7_vdata_entry SET value = '' WHERE name = 'submit_time'" );
	$GLOBALS['wpdb']->run( "UPDATE mv_dfv_submissions SET submitted_at = '1970-01-01 00:00:00'" );
	same( 'nobody knows when it came', 0, moved_all()['miss'] );
} );

group( 'moved: the names of the fields', static function () {
	$GLOBALS['wpdb'] = new Moved_Db();
	moved_old( 1, array( 'Your-Name' => 'Ben', '_note' => 'x', 'a.b' => 'y', 'topic' => 'z' ) );
	moved_new( 1, array( 'your-name' => 'Ben', 'note' => 'x', 'ab' => 'y', 'topic_2' => 'z' ) );
	same( 'names: small letters, signs left out, a number behind it', 0, moved_all()['miss'] );
	moved_old( 2, array( 'first-name' => 'Ben', 'last-name' => 'Example' ) );
	moved_new( 2, array( 'first-name' => 'Example', 'last-name' => 'Ben' ) );
	same( 'names: the same texts under other names', array( 1, array( 2 ) ), array( moved_all()['miss'], moved_all()['which'] ) );
	moved_old( 3, array( 'your-name' => 'Ben', 'phone' => '1', 'fax' => '1' ) );
	moved_new( 3, array( 'your-name' => 'Ben', 'phone' => '1', 'phone_2' => '1' ) );
	same( 'names: one field is not there, another one twice', array( 2, 3 ), moved_all()['which'] );
	moved_old( 4, array( 'your-name' => 'Ben', 'phone' => '12345', 'date' => 'May' ) );
	moved_new( 4, array( 'your-name' => 'May', 'phone' => '12345', 'date' => 'Ben' ), 4, '', 'cf7' );
	same( 'names: also when Form Vault saved it itself', array( 2, 3, 4 ), moved_all()['which'] );
} );

group( 'moved: only marked as a form test, so Form Vault deletes it by itself', static function () {
	$m    = 'GuardNgin_Clean_Moved';
	$db   = new Moved_Db();
	$text = array( 'your-name' => 'Ben', 'your-message' => 'Hello there' );
	$GLOBALS['wpdb'] = $db;
	for ( $n = 1; $n <= 5; $n++ ) {
		moved_old( $n, $text );
		moved_new( $n, $text, $n, 5 === $n ? '' : null, 5 === $n ? 'cf7' : 'legacy' );
	}
	$say = static function () {
		$s = moved_all();
		return array( $s['miss'], $s['gone']['n'], $s['gone']['tests'], $s['sure'] );
	};
	$db->run( 'UPDATE mv_dfv_submissions SET is_spam = 1 WHERE id = 2' );
	same( 'test: spam stays there, so it counts', array( 0, 0, 0, 0 ), $say() );
	$db->run( 'UPDATE mv_dfv_submissions SET is_spam = 2 WHERE id IN ( 3, 5 )' );
	same( 'test: these are not kept there', array( 2, 2, 2, 0 ), $say() );
	$i = $m::item( 'old-cf7', 'go', moved_all() );
	same( 'test: a person is asked, and reads why', array( 2, true ), array( $i['meant']['n'], 0 === strpos( $i['detail'], '2 of 5 are there only as a form test, and Form Vault deletes these by itself after 30 days. Days and forms: 2026-11-03, the form' ) && false === strpos( $i['detail'], 'deleted' ) ) );
	$db->run( 'DELETE FROM mv_dfv_submissions WHERE id = 1' );
	update_option( 'dfv_import_copied', array( 'cf7db:advanced-cf7-db' => array( 1 => 1 ) ), false );
	$both = $m::item( 'old-cf7', 'go', moved_all() );
	same( 'test: and another one that somebody deleted', array( 'Old enquiries of Advanced CF7 DB that do not stay in Form Vault: 3', true ), array( $both['title'], 0 === strpos( $both['detail'], '1 of 5 old enquiries of Advanced CF7 DB was in Form Vault and is not there any more. 2 of 5 are there only as a form test' ) ) );
	moved_new( 1, $text );
	$m::mean( 'old-cf7', array( 'mark' => $i['meant']['mark'], 'n' => 2, 'time' => time() ) );
	same( 'test: after the answer they count', array( 0, 2, 2, 2 ), $say() );
	update_option( 'dfv_import_copied', array( 'cf7db:advanced-cf7-db' => array( 3 => 1, 5 => 1 ) ), false );
	$db->run( 'DELETE FROM mv_dfv_submissions WHERE is_spam = 2' );
	same( 'test: the answer still counts when Form Vault has deleted them', array( 0, 2, 0, 2 ), $say() );
	$m::mean( 'old-cf7' );
	// Nobody knows who deleted them, or whether somebody did.
	$why = static function () use ( $m ) {
		return preg_match( '~ Form Vault had .*?\\.~', $m::why( moved_all() ), $w ) ? $w[0] : '';
	};
	same( 'gone: the point and the answer to a click', array( 'Old enquiries of Advanced CF7 DB that are not in Form Vault any more: 2', ' Form Vault had 2 of them, and they are not there any more.' ), array( $m::item( 'old-cf7', 'go', moved_all() )['title'], $why() ) );
	moved_new( 3, $text );
	same( 'gone: only one', ' Form Vault had 1 of them, and it is not there any more.', $why() );
} );

group( 'moved: not before its version', static function () {
	foreach ( array( '1.4.1' => 'no', '1.5.9' => 'no', '1.5.10' => 'no', '1.5.11' => 'no', '1.5.12' => 'no', '1.5.14' => 'no', '1.5.14.1' => 'no', '1.5.15' => 'no', '1.5.15.1' => 'no', '1.5.16' => 'no', '1.5.16.1' => 'no', '1.5.16.2' => 'no', '1.5.17' => 'no', '1.5.18' => 'no', '1.5.19' => 'no', '1.6.0' => 'goes on', '1.6.0.1' => 'goes on', '1.6.1' => 'goes on', '1.7.0' => 'goes on', '1.10.0' => 'goes on' ) as $version => $want ) {
		$code = "error_reporting( -1 ); define( 'ABSPATH', '/' ); define( 'GUARDNGIN_VERSION', '$version' ); function is_multisite() { exit( 'goes on' ); } require " . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-clean-moved.php', true ) . "; echo GuardNgin_Clean_Moved::ready( 'old-cf7' );";
		same( "version $version: $want", $want, trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -r ' . escapeshellarg( $code ) ) ) );
	}
} );

group( 'moved: both plugins saved it', static function () {
	$GLOBALS['wpdb'] = new Moved_Db();
	$old = array( 'your-name' => 'Ben', 'topic' => "One\nTwo, three", 'captcha-1' => '4711' );
	$new = array( 'your-name' => 'Ben', 'topic' => array( 'One', 'Two, three' ) );
	moved_old( 1, $old );
	moved_new( 1, $new, 1, '', 'cf7' );
	same( 'several answers and a captcha', 0, moved_all()['miss'] );
	moved_old( 2, $old, 1 );
	same( 'two old ones never count for the same new one', array( 1, array( 2 ) ), array( moved_all()['miss'], moved_all()['which'] ) );
	moved_new( 1, $new, 1, '', 'cf7' );
	same( 'two and two', 0, moved_all()['miss'] );
	moved_old( 3, array( 'your-name' => 'Ben', 'topic' => 'Two' ) );
	moved_new( 3, $new, 3, '', 'cf7' );
	same( 'a text that is not in it', array( 3 ), moved_all()['which'] );
} );

group( 'moved: files of visitors', static function () {
	$dir = GuardNgin_Tidy::path( 'advanced-cf7-upload' );
	is_dir( $dir ) || mkdir( $dir, 0755, true );
	file_put_contents( $dir . '/plan1.pdf', 'plan' );
	$GLOBALS['wpdb'] = new Moved_Db();
	$url = 'https://example.com/wp-content/uploads/advanced-cf7-upload/';
	moved_old( 1, array( 'your-name' => 'Ben', 'plan' => $url . 'plan1.pdf' ) );
	moved_new( 1, array( 'your-name' => 'Ben', 'plan' => $url . 'plan1.pdf' ) );
	$knows = GuardNgin_Vault_Link::has_files_of( 'advanced-cf7-upload' );
	$s     = moved_all();
	same( 'the file is there: only when Form Vault looks after it', array( 1, $knows ? 0 : 1 ), array( $s['files'], $s['lost'] ) );
	unlink( $dir . '/plan1.pdf' );
	$s = moved_all();
	same( 'the file is not on the server', array( 1, 1, 1 ), array( $s['files'], $s['lost'], $s['miss'] ) );
	same( 'and a person reads it', true, false !== strpos( GuardNgin_Clean_Moved::why( $s ), 'Files of visitors that are not on the server any more, or that Form Vault does not know: 1.' ) );
} );

group( 'moved: the plugins for Divi', static function () {
	$say = static function () {
		$s = moved_all( 'old-divi' );
		return array( $s['n'], $s['which'], $s['trash'] );
	};
	$ref  = 'cpt:divi_cf_db:';
	$data = array( array( 'label' => 'Name', 'value' => 'Ben' ), array( 'label' => 'Message', 'value' => "It's \"here\"" ) );
	$post = array( 'et_pb_contact_name_0' => 'Ben', 'et_pb_contact_message_0' => "It\\'s \\\"here\\\"", 'et_pb_contact_et_number_0' => '9', 'et_pb_contact_captcha_0' => '4', '_wpnonce' => 'x' );
	$new  = array( 'name' => 'Ben', 'message' => "It's \"here\"" );
	$GLOBALS['wpdb'] = new Moved_Db();
	moved_post( 1, 'divi_cf_db', array( 'sb_divi_cfd' => array( 'data' => $data, 'post' => $post ), 'sb_divi_cfd_read' => '1' ) );
	moved_new( 1, $new, 1, $ref . 1, 'legacy', '' );
	moved_post( 2, 'divi_cf_db', array( 'sb_divi_cfd' => addslashes( json_encode( array( 'data' => json_encode( $data ) ) ) ) ) );
	moved_new( 2, $new, 2, $ref . 2, 'legacy', '' );
	moved_post( 3, 'divi_cf_db', array( 'sb_divi_cfd' => array( 'data' => array(), 'post' => array( 'et_pb_contact_name_0' => 'Ben' ) ) ) );
	moved_new( 3, array( 'name' => 'Ben' ), 3, $ref . 3, 'legacy', '' );
	moved_post( 4, 'divi_cf_db', array( 'sb_divi_cfd' => array( 'data' => array(), 'post' => array( 'x' => 1 ) ), 'sb_divi_cfd_email' => 'ben@example.com' ) );
	moved_new( 4, array( 'email' => 'ben@example.com' ), 4, $ref . 4, 'legacy', '' );
	moved_post( 5, 'lwp_form_submission', array( 'processed_fields_values' => array( 'name' => array( 'label' => 'Name', 'value' => 'Ben' ), 'more' => array( 'value' => array( 'a', 'b' ) ) ), 'additional_details' => array( 'date_submitted' => '2026-11-05 11:59:59' ), 'lwp_cfdb_page_id' => '3' ) );
	moved_new( 5, array( 'name' => 'Ben', 'more' => '["a","b"]' ), 5, 'cpt:lwp_form_submission:5', 'legacy', 'abc' );
	moved_post( 6, 'page', array() );
	moved_post( 7, 'divi_cf_db', array(), 'auto-draft' );
	same( 'each way of writing', array( 5, array(), 0 ), $say() );
	moved_post( 8, 'divi_cf_db', array( 'sb_divi_cfd' => array( 'data' => $data ) ), 'trash' );
	same( 'one in the trash is not in Form Vault', array( 6, array( 8 ), 1 ), $say() );
	$GLOBALS['wpdb']->run( 'DELETE FROM mv_posts WHERE ID = 8' );
	$label = "I agree, \xe5\xa7\x93\xe5\x90\x8d";
	moved_post( 10, 'lwp_form_submission', array( 'processed_fields_values' => array( 'field_1' => array( 'label' => $label, 'value' => 'yes' ), 'field_2' => array( 'label' => $label, 'value' => 'no' ) ) ) );
	moved_new( 10, array( sanitize_title( $label ) => 'yes', sanitize_title( $label ) . '_field_2' => 'no' ), 10, 'cpt:lwp_form_submission:10', 'legacy', '' );
	same( 'names made of labels, also twice and in Chinese', array( 6, array(), 0 ), $say() );
	$GLOBALS['wpdb']->run( 'UPDATE mv_dfv_submissions SET fields = replace( fields, ?, ? ) WHERE submitted_at LIKE ?', '"yes"', '"no "', '2026-11-10%' );
	same( 'and another text there', array( 6, array( 10 ), 0 ), $say() );
	$GLOBALS['wpdb']->run( 'DELETE FROM mv_posts WHERE ID = 10' );
	$GLOBALS['wpdb']->run( "INSERT INTO mv_postmeta ( post_id, meta_key, meta_value ) VALUES ( 1, 'note_of_the_office', 'call him' )" );
	same( 'somebody wrote a note to it', array( 5, array( 1 ), 0 ), $say() );
	$GLOBALS['wpdb']->run( "UPDATE mv_postmeta SET meta_key = '_edit_lock' WHERE meta_key = 'note_of_the_office'" );
	moved_post( 9, 'divi_cf_db', array( 'sb_divi_cfd' => array( 'data' => $data, 'post' => $post + array( 'et_pb_contact_phone_0' => '0123' ) ) ) );
	moved_new( 9, $new, 9, $ref . 9, 'legacy', '' );
	same( 'a text that only the browser sent', array( 6, array( 9 ), 0 ), $say() );
} );

group( 'moved: what a person reads', static function () {
	$m    = 'GuardNgin_Clean_Moved';
	$s    = array( 'n' => 12, 'miss' => 0, 'files' => 2 ) + $m::begin( 'old-cf7' );
	$look = static function ( $state, $s = null ) use ( $m ) {
		$i = $m::item( 'old-cf7', $state, $s );
		return $i ? array( $i['status'], $i['fix'], isset( $i['who'] ) ? $i['who'] : '' ) : null;
	};
	$GLOBALS['plugins'] = array();
	same( 'point: all there, one click', array( 'ask', 'clean-old-cf7', '' ), $look( 'go', $s ) );
	same( 'point: one is missing, no button', array( 'info', '', 'team' ), $look( 'go', array( 'miss' => 1, 'which' => array( 5 ) ) + $s ) );
	same( 'point: no backup yet', array( 'info', '', '' ), $look( 'backup' ) );
	same( 'point: the night after the next backup looks again', array( 'backup' => 0 ), $m::item( 'old-cf7', 'backup' )['waits'] );
	same( 'point: one table is too large, only told', array( 'info', '', 'team' ), $look( 'stays', array( 'stay' => array( 'mv_cf7_vdata_entry' => GuardNgin_Clean::LARGE ) ) + $s ) );
	same( 'point: nothing to say', array( null, null ), array( $look( 'no' ), $look( 'soon' ) ) );
	same( 'fix: never by itself, and with Undo', array( false, true ), array( $m::fixes()['clean-old-cf7']['auto'], $m::fixes()['clean-old-cf7']['undo'] ) );
	same( 'list: the slug, and not among those that may go by themselves', array( 'old-divi', false ), array( GuardNgin_Clean_List::slug( 'clean-old-divi' ), isset( GuardNgin_Clean_List::all()['old-divi'] ) ) );
	same( 'the folder with files of visitors is in no list', false, strpos( serialize( $m::all() ) . serialize( GuardNgin_Clean_List::all() ), 'advanced-cf7-upload' ) );
} );
group( 'moved: the time zone of the database', static function () {
	// The clean-up works in UTC. The old plugin wrote GMT into a TIMESTAMP, and reads it back in the zone of the server.
	$GLOBALS['wpdb'] = new class() extends Fake_Db {
		public $last_error = '';
		public $asked      = array();
		public function get_row( $q = null, $how = '' ) {
			return array( 'm' => '', 'z' => '+08:00', 'f' => '1' );
		}
		public function query( $q ) {
			$this->asked[]    = is_array( $q ) ? implode( ' ', array_merge( array( $q[0] ), (array) $q[1] ) ) : $q;
			$this->last_error = '';
			return true;
		}
		public function get_results( $q = null, $how = '' ) {
			$this->asked[]    = $q;
			$this->last_error = 'bad' === $q ? 'gone away' : '';
			return array();
		}
	};
	$C   = 'GuardNgin_Clean_Copy';
	$got = $C::session( static function () use ( $C ) {
		return array( $C::as_website( 'good' ), $C::as_website( 'bad' ) );
	} );
	$all = $GLOBALS['wpdb']->asked;
	same( 'zone: an error is not forgotten', array( array(), null ), $got );
	same( 'zone: the one of the website for this question only', array( true, 'good', true ), array( false !== strpos( $all[1], 'time_zone = ' ) && false !== strpos( $all[1], '+08:00' ), $all[2], false !== strpos( $all[3], "'+00:00'" ) ) );
	$GLOBALS['wpdb']->asked = array();
	$C::as_website( 'good' );
	same( 'zone: outside of a clean-up nothing changes', array( 'good' ), $GLOBALS['wpdb']->asked );
} );

group( 'moved: deleted in Form Vault on purpose', static function () {
	$m   = 'GuardNgin_Clean_Moved';
	$F   = 'GuardNgin_Fixes';
	$say = static function () {
		$s = moved_all();
		return array( $s['miss'], $s['gone']['n'], $s['sure'] );
	};
	// The check wrote down its point, as in a round.
	$look = static function () use ( $m ) {
		$i   = $m::item( 'old-cf7', 'go', moved_all() );
		$all = get_option( GuardNgin_Runner::RESULTS, array() );
		$all['housekeeping'] = array( 'time' => time(), 'items' => array( $i ) );
		update_option( GuardNgin_Runner::RESULTS, $all, false );
		return $i;
	};
	$db   = new Moved_Db();
	$had  = array_fill( 1, 12, 1 );
	unset( $had[8] );
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['plugins'] = array();
	$GLOBALS['posts'][7] = array( 'post_title' => 'Contact' );
	update_option( 'dfv_import_copied', array( 'cf7db:advanced-cf7-db' => $had ), false );
	for ( $n = 1; $n <= 12; $n++ ) {
		moved_old( $n, array( 'your-name' => "Ben $n", 'your-message' => 'Hello there' ) );
		4 === $n || 5 === $n || moved_new( $n, array( 'your-name' => "Ben $n", 'your-message' => 'Hello there' ) );
	}
	same( 'meant: two are gone, and nothing may be deleted', array( 2, 2, 0 ), $say() );
	$i = $look();
	same( 'meant: a point with its own button, and no button to delete', array( 'ask', '', 2 ), array( $i['status'], $i['fix'], $i['meant']['n'] ) );
	same( 'meant: days and forms, and nothing of what is in them', array( true, true, false, false ), array( false !== strpos( $i['detail'], '2026-11-04, the form "Contact"; 2026-11-05' ), false !== strpos( $i['meant']['ask'], '2026-11-05, the form ' ), strpos( serialize( $i ), 'Ben' ), strpos( serialize( $i ), 'Hello' ) ) );
	$mark = $i['meant']['mark'];
	same( 'meant: no reason', false, $F::meant( 'old-cf7', $mark, ' . ' )['ok'] );
	same( 'meant: an address or a number of a person', array( false, false ), array( $F::meant( 'old-cf7', $mark, 'ben@example.com wanted it' )['ok'], $F::meant( 'old-cf7', $mark, 'call +60 12-345 6789' )['ok'] ) );
	same( 'meant: other ones than on the page', array( false, false, false ), array( $F::meant( 'old-cf7', str_repeat( 'a', 64 ), 'It was spam' )['ok'], $F::meant( 'old-cf7', '', 'It was spam' )['ok'], $F::meant( 'old-divi', $mark, 'It was spam' )['ok'] ) );
	same( 'meant: no other way in', false, $F::apply( 'moved-meant' )['ok'] );
	same( 'meant: while nobody has looked for signs of a break-in', false, $F::meant( 'old-cf7', $mark, 'It was spam' )['ok'] );
	$all           = get_option( GuardNgin_Runner::RESULTS );
	$all['hacked'] = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'hacked-uploads', 'ok', 'Fine' ) ) );
	// lane 156: for plugins an old php.ini is no reason to wait, for enquiries it is.
	$all['security'] = array( 'time' => time(), 'items' => array( GuardNgin_Tools::item( 'security-php-opened', 'ask', 'Settings files of PHP that open closed functions: 1' ) ) );
	update_option( GuardNgin_Runner::RESULTS, $all, false );
	same( 'meant: an old php.ini stops old enquiries', array( '', true, true ), array( GuardNgin_Clean_Proof::alarm(), false !== strpos( $F::meant( 'old-cf7', $mark, 'It was spam' )['message'], 'open sign of a break-in' ), false !== strpos( GuardNgin_Clean::start( 'old-cf7', false )['message'], 'open sign of a break-in' ) ) );
	unset( $all['security'] );
	update_option( GuardNgin_Runner::RESULTS, $all, false );
	same( 'meant: nothing was saved', array( false, array( 2, 2, 0 ) ), array( get_option( $m::SURE ), $say() ) );
	$r    = $F::meant( 'old-cf7', $mark, 'It was spam, 2 of them' );
	$line = $F::log();
	$line = end( $line );
	same( 'meant: now they count', array( true, array( 0, 2, 2 ) ), array( $r['ok'], $say() ) );
	same( 'meant: the reason and the number are in History', array( 'moved-meant', $r['key'], true, true ), array( $line['fix'], $line['key'], false !== strpos( $line['message'], ': 2. Reason: It was spam, 2 of them' ), false !== strpos( serialize( GuardNgin_Events::all( 0, 1 ) ), 'It was spam' ) ) );
	$i = $look();
	same( 'meant: the button to delete, and it says how many', array( 'clean-old-cf7', false, true, true ), array( $i['fix'], isset( $i['meant'] ), false !== strpos( $i['title'], 'can go' ), false !== strpos( $i['confirm'], 'a person confirmed that: 2.' ) ) );
	$db->run( 'DELETE FROM mv_dfv_submissions WHERE form_id = 7 AND submitted_at LIKE ?', '2026-11-09%' );
	same( 'meant: one more is gone, so all are asked again', array( 3, 3, 0 ), $say() );
	moved_new( 9, array( 'your-name' => 'Ben 9', 'your-message' => 'Hello there' ) );
	same( 'meant: exactly these again', array( 0, 2, 2 ), $say() );
	$db->run( "UPDATE mv_cf7_vdata_entry SET value = 'Ben 4.' WHERE value = 'Ben 4'" );
	same( 'meant: one letter in an old one', array( 2, 2, 0 ), $say() );
	$db->run( "UPDATE mv_cf7_vdata_entry SET value = 'Ben 4' WHERE value = 'Ben 4.'" );
	$db->run( "UPDATE mv_dfv_submissions SET form_id = '9' WHERE submitted_at LIKE ?", '2026-11-11%' );
	same( 'meant: another one is not the same, so nothing may be deleted', array( 3, 2, 0 ), $say() );
	$i = $look();
	same( 'meant: and then there is no button at all', array( 'info', '', false, 'team' ), array( $i['status'], $i['fix'], isset( $i['meant'] ), $i['who'] ) );
	$db->run( "UPDATE mv_dfv_submissions SET form_id = '7' WHERE form_id = '9'" );
	same( 'meant: Undo', array( true, array( 2, 2, 0 ), false ), array( $F::undo( $r['key'] )['ok'], $say(), get_option( $m::SURE ) ) );
	$db->run( 'DELETE FROM mv_dfv_submissions WHERE submitted_at LIKE ?', '2026-11-08%' );
	same( 'meant: one that Form Vault never had is not "deleted"', array( 3, 2, 0 ), $say() );
	moved_new( 8, array( 'your-name' => 'Ben 8', 'your-message' => 'Hello there' ) );
	moved_new( 4, array( 'your-name' => 'Ben 4', 'your-message' => 'Hello there' ), 20 );
	same( 'meant: it is there with another time, so it is not "deleted"', array( 2, 1, 0 ), $say() );
	moved_new( 5, array( 'your-name' => 'Ben', 'your-message' => 'Hello there' ), 5, '', 'cf7' );
	same( 'meant: Form Vault saved nearly the same one itself', array( 2, 0, 0 ), $say() );
	$db->run( "DELETE FROM mv_dfv_submissions WHERE source = 'cf7'" );
	$db->sick = 'fields LIKE';
	$got      = '';
	try {
		moved_all();
	} catch ( RuntimeException $e ) {
		$got = $e->getMessage();
	}
	same( 'meant: the database does not answer', 'The database did not answer.', $got );
	$db->sick = '';
	$db->run( 'DELETE FROM mv_dfv_submissions' );
	$db->run( 'DELETE FROM mv_cf7_vdata' );
	$db->run( 'DELETE FROM mv_cf7_vdata_entry' );
	update_option( 'dfv_import_copied', array( 'cf7db:advanced-cf7-db' => array_fill( 1, 28, 1 ) ), false );
	for ( $n = 1; $n <= 28; $n++ ) {
		moved_old( $n, array( 'your-name' => "Ben $n" ) );
	}
	$i = $look();
	same( 'meant: many are counted for each form, and all of them is a question', array( 28, true, true ), array( $i['meant']['n'], false !== strpos( $i['detail'], 'the form "Contact" (28, 2026-11-01 to 2026-11-28)' ), false !== strpos( $i['detail'], 'press "Need help?" and ask us first' ) ) );
	delete_option( 'dfv_import_copied' );
	same( 'meant: Form Vault does not say what it had', array( 28, 0, 0 ), $say() );
	unset( $GLOBALS['posts'][7] );
} );
// lane clean-safe.
if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
	function wp_clean_plugins_cache() {}
}
group( 'moved: a network', static function () {
	$call = static function ( $name, ...$args ) {
		$m = new ReflectionMethod( 'GuardNgin_Clean', $name );
		PHP_VERSION_ID < 80100 && $m->setAccessible( true );
		return $m->invoke( null, ...$args );
	};
	$keep                      = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']           = $GLOBALS['moved_keep']; // join 160: the list of plugins is read from the database itself.
	$file                      = 'worker/init.php';
	$was                       = array_intersect_key( $GLOBALS, array_flip( array( 'options', 'on_activate', 'wide' ) ) );
	$wide                      = null;
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	$GLOBALS['on_activate']    = static function () use ( &$wide ) {
		$wide = array_slice( debug_backtrace()[1]['args'], 2, 1 ); // What activate_plugin() was told about the network.
	};
	is_dir( WP_PLUGIN_DIR . '/worker' ) || mkdir( WP_PLUGIN_DIR . '/worker', 0755, true );
	file_put_contents( WP_PLUGIN_DIR . '/' . $file, '<?php // Worker.' );
	foreach ( array( 'the whole network' => array( array( $file ), array( true ) ), 'one website' => array( array(), array( false ) ) ) as $what => $x ) {
		$GLOBALS['options']['active_plugins'] = array();
		$call( 'plugins_on', array( 'on' => array( $file ), 'net' => $x[0] ), true );
		same( "network: a plugin comes back as it was on: $what", $x[1], $wide );
	}
	$at = array( 'key' => 'c1', 'step' => 'off', 'n' => 0, 'part' => 0, 'tries' => 0, 'time' => time() );
	foreach ( array( 'ManageWP goes for all' => false, 'an old form plugin only here' => true ) as $what => $moved ) {
		$GLOBALS['options']['active_plugins'] = array( $file );
		$GLOBALS['wide']                      = 'not asked';
		$call( 'step_off', $at, array( 'key' => 'c1', 'plugins' => array( $file ), 'worker' => ! $moved, 'moved' => $moved ) );
		same( "network: $what", $moved ? false : null, $GLOBALS['wide'] );
	}
	same( 'network: old enquiries are not offered', 'no', GuardNgin_Clean_Moved::ready( 'old-cf7' ) );
	wipe( WP_PLUGIN_DIR . '/worker' );
	$GLOBALS['stub_multisite'] = false;
	foreach ( array( 'options', 'on_activate', 'wide' ) as $name ) {
		$GLOBALS[ $name ] = isset( $was[ $name ] ) ? $was[ $name ] : null;
	}
	$GLOBALS['wpdb'] = $keep;
} );
$GLOBALS['zone'] = $moved_zone;
$GLOBALS['wpdb'] = $moved_keep;
