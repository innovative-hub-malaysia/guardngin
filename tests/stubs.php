<?php
/**
 * The few WordPress functions that the tested code needs. As strict as the real ones, not kinder.
 *
 * @package GuardNgin
 */

$GLOBALS['options'] = array();
$GLOBALS['mails']   = array();
$GLOBALS['mail_ok'] = true;

function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['options'] ) ? $GLOBALS['options'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	if ( ! empty( $GLOBALS['throw_on'] ) && $k === $GLOBALS['throw_on'] ) {
		throw new RuntimeException( 'another plugin stopped' );
	}
	// WordPress gives numbers back as text after a new page load.
	$GLOBALS['options'][ $k ] = is_scalar( $v ) ? (string) $v : $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['options'][ $k ] );
	return true;
}
function is_email( $e ) {
	return is_string( $e ) && filter_var( $e, FILTER_VALIDATE_EMAIL ) ? $e : false;
}
function sanitize_email( $e ) {
	return preg_replace( '/[^a-z0-9+_.@-]/i', '', $e );
}
function sanitize_user( $u ) {
	return trim( preg_replace( '~<[^>]*>|&.+?;~', '', $u ) );
}
function sanitize_key( $k ) {
	return is_scalar( $k ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ) : '';
}
function wp_strip_all_tags( $t ) {
	return trim( strip_tags( (string) $t ) );
}
function wp_parse_url( $u, $p = -1 ) {
	return parse_url( $u, $p );
}
function home_url( $p = '' ) {
	return 'https://www.example.com' . $p;
}
function admin_url( $p = '' ) {
	return 'https://www.example.com/wp-admin/' . $p;
}
function wp_normalize_path( $p ) {
	return str_replace( '\\', '/', $p );
}
function wp_list_filter( $l, $want ) {
	return array_filter( $l, static function ( $i ) use ( $want ) {
		return array_intersect_assoc( $want, $i ) === $want;
	} );
}
function wp_list_pluck( $l, $f ) {
	return array_map(
		static function ( $i ) use ( $f ) {
			return $i[ $f ];
		},
		$l
	);
}
function wp_mail( $to, $subject, $body ) {
	$GLOBALS['mails'][] = compact( 'to', 'subject', 'body' );
	return $GLOBALS['mail_ok'];
}
function wp_generate_password( $n = 12, $s = true ) {
	return substr( bin2hex( random_bytes( $n ) ), 0, $n );
}
function is_user_logged_in() {
	return false;
}
function get_role( $r ) {
	$caps = array( 'subscriber' => array( 'read' ), 'customer' => array( 'read' ), 'reader_club' => array( 'read', 'read_private_posts' ), 'editor' => array( 'read', 'edit_posts' ), 'administrator' => array( 'edit_posts', 'manage_options' ) );
	return isset( $caps[ $r ] ) ? (object) array( 'name' => $r, 'capabilities' => array_fill_keys( $caps[ $r ], true ) ) : null;
}
function wp_date( $f, $t = null ) {
	return gmdate( $f, $t ? $t : time() );
}
function trailingslashit( $p ) {
	return rtrim( $p, '/' ) . '/';
}
function wp_convert_hr_to_bytes( $value ) {
	$value = strtolower( trim( $value ) );
	$bytes = (int) $value;

	if ( false !== strpos( $value, 'g' ) ) {
		$bytes *= GB_IN_BYTES;
	} elseif ( false !== strpos( $value, 'm' ) ) {
		$bytes *= MB_IN_BYTES;
	} elseif ( false !== strpos( $value, 'k' ) ) {
		$bytes *= KB_IN_BYTES;
	}

	// Deal with large (float) values which run into the maximum integer size.
	return min( $bytes, PHP_INT_MAX );
}

$GLOBALS['stub_admin']     = false;
$GLOBALS['stub_ajax']      = false;
$GLOBALS['stub_multisite'] = false;
$GLOBALS['blogs']          = array();
$GLOBALS['cron']           = array();

function is_admin() {
	return $GLOBALS['stub_admin'];
}
function wp_doing_ajax() {
	return $GLOBALS['stub_ajax'];
}
function wp_doing_cron() {
	return false;
}
function wp_unslash( $v ) {
	return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v );
}
function rest_get_url_prefix() {
	return 'wp-json';
}
function sanitize_text_field( $v ) {
	return trim( strip_tags( (string) $v ) );
}
function add_filter() {}
function add_action() {}
function remove_filter() {}
function wp_cache_delete() {}
function wp_cache_get() {
	return false;
}
function wp_cache_set() {}
function guardngin_load_checks() {}
function wp_schedule_single_event( $t, $h ) {
	$GLOBALS['cron'][ $h ] = $t;
}
function wp_clear_scheduled_hook( $h ) {
	unset( $GLOBALS['cron'][ $h ] );
}
function wp_next_scheduled( $h ) {
	return isset( $GLOBALS['cron'][ $h ] ) ? $GLOBALS['cron'][ $h ] : false;
}
function is_multisite() {
	return (bool) $GLOBALS['stub_multisite'];
}
function get_sites() {
	return $GLOBALS['stub_multisite'];
}
function switch_to_blog( $b ) {
	unset( $GLOBALS['options'] );
	$GLOBALS['options'] = &$GLOBALS['blogs'][ $b ];
}
function restore_current_blog() {
	switch_to_blog( 1 );
}
function delete_transient() {}
function delete_site_option() {}
function is_wp_error( $e ) {
	return $e instanceof WP_Error;
}
function untrailingslashit( $p ) {
	return rtrim( $p, '/' );
}

/** As in WordPress, only the used parts. */
class WP_Error {
	private $m;
	private $d;
	public function __construct( $c = '', $m = '', $d = '' ) {
		$this->m = $m;
		$this->d = $d;
	}
	public function get_error_message() {
		return $this->m;
	}
	public function get_error_data() {
		return $this->d;
	}
}

// A small website: address => code and Location.
$GLOBALS['http']  = array();
$GLOBALS['asked'] = array();
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['asked'][]   = $url;
	$GLOBALS['last_args'] = $args;
	return isset( $GLOBALS['http'][ $url ] ) ? array( 'code' => $GLOBALS['http'][ $url ][0], 'headers' => array_filter( array( 'Location' => $GLOBALS['http'][ $url ][1] ) ), 'body' => '' ) : new WP_Error( 'x', 'no such page' );
}
function wp_remote_retrieve_headers( $r ) {
	return $r['headers'];
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['code'];
}
function wp_remote_retrieve_body( $r ) {
	return $r['body'];
}
/** The real one resolves more, this is enough for the tests. */
class WP_Http {
	public static function make_absolute_url( $to, $from ) {
		return '/' === $to[0] ? preg_replace( '~^(https?://[^/]+).*~', '$1', $from ) . $to : $to;
	}
}

/** The options table for the lock: INSERT IGNORE, UPDATE and DELETE with the old value, as MySQL does it. */
class Fake_Db {
	public $postmeta = 'wp_postmeta';
	public $options = 'wp_options';
	public $rows    = array();
	public function prepare( $sql, ...$args ) {
		return array( $sql, $args );
	}
	public function query( $q ) {
		list( $sql, $a ) = $q;
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			if ( isset( $this->rows[ $a[0] ] ) ) {
				return 0;
			}
			$this->rows[ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			if ( ! isset( $this->rows[ $a[1] ] ) || $this->rows[ $a[1] ] !== $a[2] ) {
				return 0;
			}
			$this->rows[ $a[1] ] = $a[0];
			return 1;
		}
		if ( 0 === strpos( $sql, 'DELETE' ) && isset( $this->rows[ $a[0] ] ) && $this->rows[ $a[0] ] === $a[1] ) {
			unset( $this->rows[ $a[0] ] );
			return 1;
		}
		return 0;
	}
	public function get_col( $q ) {
		return array_slice( array_keys( array_filter( $GLOBALS['postmeta'], static function ( $m ) use ( $q ) {
			return isset( $m[ $q[1][0] ] );
		} ) ), 0, $q[1][1] );
	}
	public function get_var( $q ) {
		if ( false !== strpos( $q[0], '_wp_attached_file' ) ) {
			return in_array( $q[1][0], array_column( $GLOBALS['postmeta'], '_wp_attached_file' ), true ) ? 1 : null;
		}
		return isset( $this->rows[ $q[1][0] ] ) ? $this->rows[ $q[1][0] ] : null;
	}
}
$GLOBALS['wpdb'] = new Fake_Db();

/** A module with a slow first step. */
class GuardNgin_Check_Fake {
	public static $die = false;
	public static function steps() {
		return array( 'a', 'b' );
	}
	public static function a( $job ) {
		if ( self::$die ) {
			throw new LogicException( 'must not run again' );
		}
		$job->data['n'] = isset( $job->data['n'] ) ? $job->data['n'] + 1 : 1;
		return $job->data['n'] < 2 ? null : array( GuardNgin_Tools::item( 'fake-a', 'ok', 'a' ) );
	}
	public static function b() {
		return array( GuardNgin_Tools::item( 'fake-b', 'ok', 'b' ) );
	}
}

// Posts and pictures.
$GLOBALS['postmeta'] = array();
$GLOBALS['posts']    = array();
function wp_get_upload_dir() {
	return array( 'basedir' => $GLOBALS['uploads'], 'baseurl' => 'https://www.example.com/wp-content/uploads' );
}
function get_post_meta( $id, $k, $one = false ) {
	return isset( $GLOBALS['postmeta'][ $id ][ $k ] ) ? $GLOBALS['postmeta'][ $id ][ $k ] : '';
}
function update_post_meta( $id, $k, $v ) {
	$GLOBALS['postmeta'][ $id ][ $k ] = $v;
}
function delete_post_meta( $id, $k ) {
	unset( $GLOBALS['postmeta'][ $id ][ $k ] );
}
function delete_post_meta_by_key( $k ) {
	foreach ( $GLOBALS['postmeta'] as $id => $m ) {
		unset( $GLOBALS['postmeta'][ $id ][ $k ] );
	}
}
function get_post_mime_type( $id ) {
	return $GLOBALS['posts'][ $id ]['type'];
}
function get_post_time( $f, $gmt, $id ) {
	return $GLOBALS['posts'][ $id ]['time'];
}
function get_attached_file( $id ) {
	return $GLOBALS['uploads'] . '/' . get_post_meta( $id, '_wp_attached_file' );
}
function wp_get_attachment_metadata( $id, $raw = false ) {
	return get_post_meta( $id, '_wp_attachment_metadata' );
}
function wp_update_attachment_metadata( $id, $m ) {
	update_post_meta( $id, '_wp_attachment_metadata', $m );
}
function wp_get_original_image_path( $id ) {
	$m = wp_get_attachment_metadata( $id );
	return empty( $m['original_image'] ) ? get_attached_file( $id ) : dirname( get_attached_file( $id ) ) . '/' . $m['original_image'];
}
function wp_raise_memory_limit() {}
