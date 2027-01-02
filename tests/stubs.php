<?php
/**
 * The few WordPress functions that the tested code needs. As strict as the real ones, not kinder.
 *
 * @package GuardNgin
 */

$GLOBALS['options'] = array();
$GLOBALS['mails']   = array();
$GLOBALS['mail_ok'] = true;
$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads'; // A part that needs a folder of its own says so.
$GLOBALS['plugins'] = array();
$GLOBALS['themes']  = array();

function get_template() { // lane sells: one for all parts. $GLOBALS['template'] = the theme that is on.
	return isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : 'x';
}
function get_option( $k, $d = false ) {
	if ( isset( $GLOBALS['cache'] ) ) {
		return cached_option( $k, $d );
	}
	if ( isset( $GLOBALS['translated'][ $k ] ) ) {
		return $GLOBALS['translated'][ $k ]; // lane maintenance: a filter of another plugin.
	}
	return array_key_exists( $k, $GLOBALS['options'] ) ? $GLOBALS['options'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	if ( ! empty( $GLOBALS['throw_on'] ) && $k === $GLOBALS['throw_on'] ) {
		throw new RuntimeException( 'another plugin stopped' );
	}
	$new = $v;
	$old = get_option( $k );
	$v   = apply_filters( 'pre_update_option_' . $k, $v, $old, $k );
	if ( $v !== $new && $v === $old ) {
		return false; // A filter wants the old value: WordPress writes nothing.
	}
	if ( ( isset( $GLOBALS['refuse'] ) && $k === $GLOBALS['refuse'] ) || db_fails( "UPDATE wp_options $k" ) ) {
		return false;
	}
	// WordPress gives numbers back as text after a new page load.
	$GLOBALS['options'][ $k ] = is_scalar( $v ) ? (string) $v : $v;
	do_action( 'update_option_' . $k, $old, $v, $k );
	return true;
}
function delete_option( $k ) {
	if ( db_fails( "DELETE wp_options $k" ) ) {
		return false;
	}
	$was = array_key_exists( $k, $GLOBALS['options'] ); // lane calm: as the real one, false when there was none.
	unset( $GLOBALS['options'][ $k ] );
	return $was;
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
function site_url( $p = '' ) {
	return home_url( '/' . ltrim( $p, '/' ) );
}
/** lane sender. One website, so the same. */
function network_home_url( $p = '' ) {
	return home_url( $p );
}
function home_url( $p = '' ) {
	return ( isset( $GLOBALS['home'] ) ? $GLOBALS['home'] : 'https://www.example.com' ) . $p;
}
function admin_url( $p = '' ) {
	return 'https://www.example.com/wp-admin/' . $p;
}
/** As in WordPress: two slashes become one, also in the middle of a text. */
function wp_normalize_path( $p ) {
	$at      = strpos( $p, '://' );
	$wrapper = false !== $at && in_array( substr( $p, 0, $at ), stream_get_wrappers(), true ) ? substr( $p, 0, $at + 3 ) : '';
	$p       = preg_replace( '|(?<=.)/+|', '/', str_replace( '\\', '/', substr( $p, strlen( $wrapper ) ) ) );
	return $wrapper . ( ':' === substr( $p, 1, 1 ) ? ucfirst( $p ) : $p );
}
function wp_list_filter( $l, $want, $how = 'AND' ) {
	return array_filter( $l, static function ( $i ) use ( $want, $how ) {
		$same = array_intersect_assoc( $want, $i );
		return 'NOT' === $how ? ! $same : $same === $want;
	} );
}
function wp_list_pluck( $l, $f, $by = null ) {
	$out = array();
	foreach ( $l as $k => $i ) {
		$i = (array) $i;
		$out[ null === $by ? $k : $i[ $by ] ] = $i[ $f ];
	}
	return $out;
}
function get_current_blog_id() {
	return 1;
}
/** As in WordPress: other plugins can add something each time, that is not kept. */
function wp_salt( $scheme = 'auth' ) {
	return apply_filters( 'salt', 'wp_salt of the tests, not from wp-config.php' . ( isset( $GLOBALS['salt'] ) ? $GLOBALS['salt'] : '' ) . $scheme, $scheme );
}
function wp_hash( $data, $scheme = 'auth' ) {
	return hash_hmac( 'md5', $data, wp_salt( $scheme ) );
}
/**
 * What is in a folder, a file, and its sum. Without the functions of PHP that a test may switch off.
 *
 * @param string $dir Folder.
 * @return array Names, sorted.
 */
function dir_names( $dir ) {
	$out = array();
	foreach ( new DirectoryIterator( $dir ) as $f ) {
		$f->isDot() || $out[] = $f->getFilename();
	}
	sort( $out );
	return $out;
}
function file_text( $file ) {
	$f = new SplFileObject( $file, 'rb' );
	return $f->getSize() ? $f->fread( $f->getSize() ) : '';
}
/**
 * Delete the test folder.
 *
 * @param string $dir Folder.
 */
function wipe( $dir ) {
	foreach ( is_dir( $dir ) ? dir_names( $dir ) : array() as $f ) {
		$is = new SplFileInfo( "$dir/$f" );
		$is->isDir() && ! $is->isLink() ? wipe( "$dir/$f" ) : unlink( "$dir/$f" );
	}
	is_dir( $dir ) && rmdir( $dir );
}

// A PHP that was killed leaves its folder behind (test-oldpics.php does that on purpose), and after a while its number comes again.
if ( 'guardngin-tests-' . getmypid() === basename( ABSPATH ) && is_dir( ABSPATH ) ) {
	chmod( ABSPATH, 0777 );
	wipe( rtrim( ABSPATH, '/' ) );
}

// GuardNgin looks where wp_mail comes from, so it is in the same place as in WordPress.
foreach ( array( WPINC . '/pluggable.php' => 'function wp_mail( $to, $subject, $body, $headers = "" ) { return stub_mail( $to, $subject, $body, $headers ); }', 'wp-admin/includes/plugin.php' => '' ) as $file => $code ) {
	is_dir( dirname( ABSPATH . $file ) ) || mkdir( dirname( ABSPATH . $file ), 0777, true );
	file_put_contents( ABSPATH . $file, '<?php ' . $code );
}
require ABSPATH . WPINC . '/pluggable.php';
register_shutdown_function( static function () {
	wipe( rtrim( ABSPATH, '/' ) );
} );

/**
 * The same steps as wp_mail(): filter, last look, the mailer with Cc and Bcc from the headers, last hook, send.
 */
function stub_mail( $to, $subject, $message, $headers = '' ) {
	$mail = apply_filters( 'wp_mail', compact( 'to', 'subject', 'message', 'headers' ) );
	$send = apply_filters( 'pre_wp_mail', null, $mail );
	if ( null !== $send ) {
		return $send;
	}
	$mailer = new $GLOBALS['mailer']();
	foreach ( (array) $mail['to'] as $a ) {
		$mailer->addAddress( $a );
	}
	foreach ( is_array( $mail['headers'] ) ? $mail['headers'] : explode( "\n", $mail['headers'] ) as $line ) {
		if ( preg_match( '~^b?cc:\s*(.+)$~i', trim( $line ), $m ) ) {
			$mailer->addBCC( $m[1] );
		}
	}
	do_action( 'phpmailer_init', $mailer );
	if ( ! $mailer->list || ! $GLOBALS['mail_ok'] ) {
		return false;
	}
	$GLOBALS['mails'][] = array( 'to' => $mail['to'], 'subject' => $mail['subject'], 'body' => $mail['message'], 'all' => array_keys( $mailer->list ) );
	GuardNgin_Maillog::ok( $mail );
	return true;
}

/** The used part of PHPMailer. */
class Fake_Mailer {
	public $list = array();
	public function addAddress( $a ) {
		$this->list[ strtolower( $a ) ] = true;
	}
	public function addBCC( $a ) {
		$this->addAddress( $a );
	}
	public function clearAllRecipients() {
		$this->list = array();
	}
	public function getAllRecipientAddresses() {
		return $this->list;
	}
}
$GLOBALS['mailer'] = 'Fake_Mailer';

// Hooks, in the order of WordPress: number, then who came first.
$GLOBALS['hooks'] = array();
function has_filter( $h, $f = null ) {
	if ( null === $f ) {
		return has_action( $h );
	}
	foreach ( isset( $GLOBALS['hooks'][ $h ] ) ? $GLOBALS['hooks'][ $h ] : array() as $p => $list ) {
		if ( in_array( $f, array_column( $list, 0 ), true ) ) {
			return $p;
		}
	}
	return false;
}
function add_filter( $h, $f, $p = 10, $n = 1 ) {
	$GLOBALS['hooks'][ $h ][ $p ][] = array( $f, $n );
}
function add_action( $h, $f, $p = 10, $n = 1 ) {
	add_filter( $h, $f, $p, $n );
}
function has_action( $h ) {
	return ! empty( $GLOBALS['hooks'][ $h ] );
}
function remove_filter( $h, $f, $p = 10 ) {
	$was = false; // lane rocket-own: as the real one, it says if there was one.
	foreach ( isset( $GLOBALS['hooks'][ $h ][ $p ] ) ? $GLOBALS['hooks'][ $h ][ $p ] : array() as $k => $one ) {
		if ( $one[0] === $f ) {
			unset( $GLOBALS['hooks'][ $h ][ $p ][ $k ] );
			$was = true;
		}
	}
	return $was;
}
function remove_action( $h, $f, $p = 10 ) {
	return remove_filter( $h, $f, $p );
}
function apply_filters( $h, $v, ...$more ) {
	$all = isset( $GLOBALS['hooks'][ $h ] ) ? $GLOBALS['hooks'][ $h ] : array();
	ksort( $all );
	foreach ( $all as $list ) {
		foreach ( $list as $one ) {
			$v = call_user_func_array( $one[0], array_slice( array_merge( array( $v ), $more ), 0, $one[1] ) );
		}
	}
	return $v;
}
function doing_action( $h ) {
	return ! empty( $GLOBALS['doing'] ) && $h === $GLOBALS['doing'];
}
function wp_is_file_mod_allowed( $c ) {
	return empty( $GLOBALS['no_file_mods'] );
}
function wp_is_writable( $f ) {
	return is_writable( $f );
}
function do_action( $h, ...$args ) {
	$all = isset( $GLOBALS['hooks'][ $h ] ) ? $GLOBALS['hooks'][ $h ] : array();
	ksort( $all );
	foreach ( $all as $list ) {
		foreach ( $list as $one ) {
			call_user_func_array( $one[0], array_slice( $args, 0, $one[1] ) );
		}
	}
}

/** One form of Contact Form 7. */
class WPCF7_ContactForm {
	public static $all = array();
	public $id;
	public $props;
	public $tags;
	public function __construct( $id, $tags, $props = array() ) {
		$this->id         = $id;
		$this->tags       = $tags;
		$this->props      = $props + array( 'form' => implode( ' ', $tags ), 'mail' => array( 'recipient' => 'client@example.com' ) );
		self::$all[ $id ] = $this;
	}
	public static function find() {
		return array_values( self::$all );
	}
	public function id() {
		return $this->id;
	}
	public function title() {
		return 'Form ' . $this->id;
	}
	public function locale() {
		return 'en_US';
	}
	public function prop( $n ) {
		return isset( $this->props[ $n ] ) ? $this->props[ $n ] : null;
	}
	public function scan_form_tags() {
		return array_map( static function ( $n ) {
			$type = strtok( $n, ' ' );
			return (object) array( 'type' => $type, 'basetype' => rtrim( $type, '*' ), 'name' => (string) strtok( ' ' ), 'values' => array() );
		}, $this->tags );
	}
}
/** Contact Form 7 looks at the settings of a form. A test that needs it gives it the real name, WPCF7_ConfigValidator. */
class Loud_Validator {
	public static $errors = array();
	public static $codes  = array();
	public function has_error( $section, $code ) {
		return in_array( "$section $code", self::$codes, true );
	}
	public function __construct( $form ) {}
	public function validate() {}
	public function count_errors() {
		return count( self::$errors );
	}
	public function collect_error_messages() {
		return self::$errors;
	}
}
function wpcf7_contact_form( $id ) {
	return isset( WPCF7_ContactForm::$all[ $id ] ) ? WPCF7_ContactForm::$all[ $id ] : null;
}
function rest_url( $p = '' ) {
	return 'https://www.example.com/wp-json/' . $p;
}
function get_permalink( $id ) {
	// lane redirect: $GLOBALS['links'] = address of each post.
	if ( isset( $GLOBALS['links'] ) ) {
		return str_replace( '%postname%', isset( $id->post_name ) ? $id->post_name : '', $GLOBALS['links'][ is_object( $id ) ? $id->ID : $id ] );
	}
	return 'https://www.example.com/?p=' . $id;
}
/** $GLOBALS['terms_of'] = post => its terms. */
function has_term( $term, $tax, $id ) {
	return isset( $GLOBALS['terms_of'][ $id ] ) && in_array( $term, $GLOBALS['terms_of'][ $id ], true );
}
function wp_is_block_theme() {
	return ! empty( $GLOBALS['block_theme'] );
}
function is_post_type_viewable( $type ) {
	return ! isset( $GLOBALS['types'] ) || ! empty( $GLOBALS['types'][ $type ] );
}
/** $GLOBALS['types'] = registered types: name => can visitors open them? All of them say that they are public. */
function esc_sql( $t ) {
	return addslashes( $t );
}
/** Lane 153. */
function get_post_types_by_support( $what ) {
	return isset( $GLOBALS['comment_types'] ) ? $GLOBALS['comment_types'] : array( 'post', 'page', 'project' );
}
function get_post_types( $args = array() ) {
	$all = array_keys( isset( $GLOBALS['types'] ) ? $GLOBALS['types'] : array( 'post' => 1, 'page' => 1, 'attachment' => 1 ) );
	return array_combine( $all, $all );
}
function is_plugin_active( $f ) {
	return in_array( $f, (array) get_option( 'active_plugins', array() ), true );
}

/**
 * The website receives a form: a new page load with its own hooks, the check against spam, the email, the answer.
 * $GLOBALS['web'] = code of other plugins in that page load. $GLOBALS['spam'] = answer of reCAPTCHA. $GLOBALS['dead'] = no answer.
 */
function wp_remote_post( $url, $args ) {
	if ( ! empty( $GLOBALS['post_server'] ) ) {
		return $GLOBALS['post_server']( $url, $args );
	}
	if ( ! empty( $GLOBALS['portal'] ) ) { // lane connect
		return $GLOBALS['portal']( $url, $args );
	}
	if ( isset( $args['body'] ) && is_array( $args['body'] ) ) {
		return isset( $GLOBALS['ajax'] ) ? $GLOBALS['ajax']( $url, $args ) : new WP_Error( 'x', 'no answer' );
	}
	if ( ! isset( $args['body'] ) || ! is_string( $args['body'] ) ) {
		// Not a form: a question to a server.
		return wp_remote_get( $url, $args );
	}
	preg_match_all( '~name="([^"]+)"\r\n\r\n(.*?)\r\n--~s', $args['body'], $m );
	$post = array_combine( $m[1], $m[2] );
	$keep = array( $_POST, $GLOBALS['hooks'], WPCF7_Submission::$data );
	request( $post, array_filter( $post, static function ( $k ) {
		return '_' !== $k[0];
	}, ARRAY_FILTER_USE_KEY ) );
	add_filter( 'wpcf7_spam', static function ( $spam ) {
		return $spam || $GLOBALS['spam'];
	}, 9 );
	if ( $GLOBALS['web'] ) {
		$GLOBALS['web']();
	}
	$spam  = ! apply_filters( 'wpcf7_skip_spam_check', false ) && apply_filters( 'wpcf7_spam', false );
	$state = $spam ? 'spam' : ( wp_mail( 'client@example.com', 'Enquiry', 'x', "Cc: boss@example.com\nReply-To: v@example.com" ) ? 'mail_sent' : 'mail_failed' );
	if ( $GLOBALS['late'] ) {
		$GLOBALS['late']();
	}
	request();
	list( $_POST, $GLOBALS['hooks'], WPCF7_Submission::$data ) = $keep;
	$r = $GLOBALS['dead'] ? new WP_Error( 'x', 'timeout' ) : array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'status' => $state ) ) );
	do_action( 'http_api_debug', $r, 'response', 'WpOrg\Requests\Requests', $args, $url );
	return $r;
}
$GLOBALS['web']  = null;
$GLOBALS['late'] = null;
$GLOBALS['spam'] = false;
$GLOBALS['dead'] = false;

/** Contact Form 7: there is a submission only while it works on a form. */
class WPCF7_Submission {
	public static $data = null;
	public static function get_instance() {
		return null === self::$data ? null : new self();
	}
	public function get_posted_data() {
		return self::$data;
	}
}
function wp_generate_password( $n = 12, $s = true ) {
	static $all = 0; // No chance in a test: the same ones in every run, and each of them only once. See group() in run.php.
	return substr( hash( 'sha512', getenv( 'GN_SEED' ) . ' ' . ++$all ), 0, $n );
}
$GLOBALS['stub_user'] = array( 'id' => 0, 'caps' => array() );
function is_user_logged_in() {
	return $GLOBALS['stub_user']['id'] > 0;
}
// join 1.7.0: who pressed the button?
function get_current_user_id() {
	return $GLOBALS['stub_user']['id'];
}
function wp_get_current_user() {
	if ( ! empty( $GLOBALS['stub_person'] ) ) {
		return $GLOBALS['stub_person']; // lane activity: one with rights.
	}
	return (object) array( 'user_login' => 'user' . $GLOBALS['stub_user']['id'] );
}
function current_user_can( $c ) {
	return in_array( $c, $GLOBALS['stub_user']['caps'], true );
}
/** Users 1 to 9 are staff, the others are customers. */
function user_can( $id, $c ) {
	return $id > 0 && $id < 10;
}
$GLOBALS['site_options'] = array();
function get_site_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['site_options'] ) ? $GLOBALS['site_options'][ $k ] : $d;
}
function update_site_option( $k, $v ) { // lane 155: was in vault-stubs.php.
	$GLOBALS['site_options'][ $k ] = $v;
}
function get_site_transient( $k ) {
	return get_site_option( '_site_transient_' . $k );
}
function wp_load_alloptions() {
	return $GLOBALS['options'];
}
function maybe_serialize( $v ) {
	return $v;
}
function maybe_unserialize( $v ) {
	return $v;
}
function is_main_site() {
	return ! empty( $GLOBALS['main_site'] );
}
function wp_rand( $min = 0, $max = 0 ) {
	return $max ? mt_rand( $min, $max ) : mt_rand();
}
function add_query_arg( $k, $v, $url ) {
	return $url . ( strpos( $url, '?' ) ? '&' : '?' ) . "$k=$v";
}
function wp_json_encode( $v, $flags = 0 ) {
	return json_encode( $v, $flags );
}
function get_temp_dir() {
	return ABSPATH;
}
function wp_delete_file( $f ) {
	is_file( $f ) && unlink( $f );
}
function get_role( $r ) {
	$caps = array( 'subscriber' => array( 'read' ), 'customer' => array( 'read' ), 'reader_club' => array( 'read', 'read_private_posts' ), 'editor' => array( 'read', 'edit_posts' ), 'administrator' => array( 'edit_posts', 'manage_options' ) );
	return isset( $caps[ $r ] ) ? (object) array( 'name' => $r, 'capabilities' => array_fill_keys( $caps[ $r ], true ) ) : null;
}
function wp_date( $f, $t = null ) {
	return ( new DateTimeImmutable( '@' . ( $t ? (int) $t : time() ) ) )->setTimezone( wp_timezone() )->format( $f ); // As the real one: in the zone of the website.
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
	return ! empty( $GLOBALS['stub_timer'] );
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
/**
 * What a request of WordPress remembers of the options: all that load at the start in one piece ('alloptions'), the others
 * one by one, and a list of those that do not exist. Only while $GLOBALS['cache'] is an array. $GLOBALS['at_start'] = names
 * that load at the start.
 */
$GLOBALS['cache']    = null;
$GLOBALS['at_start'] = array();
function cached_option( $k, $d ) {
	$c = &$GLOBALS['cache'];
	if ( ! isset( $c['alloptions'] ) ) {
		$c['alloptions'] = array_intersect_key( $GLOBALS['options'], array_flip( $GLOBALS['at_start'] ) );
	}
	if ( isset( $c['alloptions'][ $k ] ) ) {
		return $c['alloptions'][ $k ];
	}
	if ( isset( $c['notoptions'][ $k ] ) ) {
		return $d;
	}
	if ( ! isset( $c[ $k ] ) ) {
		if ( ! array_key_exists( $k, $GLOBALS['options'] ) ) {
			$c['notoptions'][ $k ] = true;
			return $d;
		}
		$c[ $k ] = $GLOBALS['options'][ $k ];
	}
	return $c[ $k ];
}
function wp_cache_delete( $k, $group = '' ) {
	unset( $GLOBALS['cache'][ $k ], $GLOBALS['cron_seen'][ $k ] );
}
function wp_cache_get( $k, $group = '' ) {
	return isset( $GLOBALS['cache'][ $k ] ) ? $GLOBALS['cache'][ $k ] : false;
}
function wp_cache_set( $k, $v, $group = '' ) {
	if ( isset( $GLOBALS['cache'] ) ) {
		$GLOBALS['cache'][ $k ] = $v;
	}
}
function guardngin_load_checks() {}
function wp_get_schedule( $h ) {
	return isset( $GLOBALS['cron'][ $h ], $GLOBALS['cron_names'][ $h ] ) ? $GLOBALS['cron_names'][ $h ] : false;
}
function wp_schedule_event( $t, $name, $h ) {
	$GLOBALS['cron'][ $h ]       = $t;
	$GLOBALS['cron_names'][ $h ] = $name;
}
function wp_schedule_single_event( $t, $h ) {
	if ( db_fails( "UPDATE wp_options cron $h" ) || ( isset( $GLOBALS['stub_refuse'] ) && $GLOBALS['stub_refuse'] === $h ) ) {
		return false;
	}
	// WordPress writes the whole list as this request knows it. What another request has put in it meanwhile is gone.
	$GLOBALS['cron']       = isset( $GLOBALS['cron_seen']['cron'] ) ? $GLOBALS['cron_seen']['cron'] : $GLOBALS['cron'];
	$GLOBALS['cron'][ $h ] = $t;
	if ( isset( $GLOBALS['cron_seen']['cron'] ) ) {
		$GLOBALS['cron_seen']['cron'] = $GLOBALS['cron'];
	}
	unset( $GLOBALS['cron_names'][ $h ] );
}
function wp_timezone() {
	return new DateTimeZone( isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'UTC' );
}
function wp_clear_scheduled_hook( $h ) {
	foreach ( isset( $GLOBALS['cron_seen'] ) ? $GLOBALS['cron_seen'] : array() as $list ) {
		if ( ! isset( $list[ $h ] ) ) {
			return; // This request has read the list of timers before another one has put this timer in it.
		}
	}
	unset( $GLOBALS['cron'][ $h ] );
}
function wp_unschedule_hook( $h ) { // lane calm.
	unset( $GLOBALS['cron'][ $h ] );
}
function delete_metadata( $type, $id, $key, $value = '', $all = false ) { // lane calm.
	$GLOBALS['deleted_meta'][] = "$type $key";
	return true;
}
// lane quiet
/** The timed jobs as WordPress keeps them: time => names. Many tests keep only name => time. */
function gn_cron_list() {
	if ( ! is_array( $GLOBALS['cron'] ) ) {
		return $GLOBALS['cron']; // A list that cannot be read.
	}
	$out = array();
	foreach ( $GLOBALS['cron'] as $k => $v ) {
		if ( is_int( $k ) || ! is_numeric( $v ) ) {
			$out[ $k ] = $v;
		} else {
			$out[ (int) $v ][ $k ] = array();
		}
	}
	return $out;
}
// lane backup.
function wp_get_schedules() {
	return array( 'twicedaily' => array( 'interval' => DAY_IN_SECONDS / 2 ), 'daily' => array( 'interval' => DAY_IN_SECONDS ), 'every3days' => array( 'interval' => 3 * DAY_IN_SECONDS ), 'weekly' => array( 'interval' => WEEK_IN_SECONDS ), 'fortnightly' => array( 'interval' => 2 * WEEK_IN_SECONDS ), 'monthly' => array( 'interval' => 30 * DAY_IN_SECONDS ) );
}
function wp_next_scheduled( $h ) {
	if ( isset( $GLOBALS['cron_seen']['cron'] ) ) {
		return isset( $GLOBALS['cron_seen']['cron'][ $h ] ) ? $GLOBALS['cron_seen']['cron'][ $h ] : false;
	}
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
/**
 * Kept with the options. As in WordPress, a request remembers what it has read or written ($GLOBALS['memory']): when another
 * request has deleted the row, this one does not know that. Then it deletes nothing, and writes a row that is not there.
 */
$GLOBALS['memory'] = array();
function set_transient( $name, $value, $seconds = 0 ) {
	if ( false !== get_transient( $name ) && false === get_option( '_transient_' . $name ) ) {
		return false;
	}
	$GLOBALS['memory'][ $name ] = $value;
	return update_option( '_transient_' . $name, $value );
}
function get_transient( $name ) {
	if ( ! isset( $GLOBALS['memory'][ $name ] ) ) {
		$GLOBALS['memory'][ $name ] = get_option( '_transient_' . $name );
	}
	return $GLOBALS['memory'][ $name ];
}
function delete_transient( $name ) {
	if ( false === get_option( '_transient_' . $name ) ) {
		return false;
	}
	unset( $GLOBALS['memory'][ $name ] );
	return delete_option( '_transient_' . $name );
}
function delete_site_option() {}
// lane pictures
function wp_using_ext_object_cache() {
	return ! empty( $GLOBALS['stub_ext_cache'] );
}
function is_wp_error( $e ) {
	return $e instanceof WP_Error;
}
function untrailingslashit( $p ) {
	return rtrim( $p, '/' );
}
function path_is_absolute( $p ) {
	return '' !== (string) $p && '/' === $p[0];
}

/** As in WordPress, only the used parts. */
class WP_Error {
	private $c;
	private $m;
	private $d;
	public function __construct( $c = '', $m = '', $d = '' ) {
		$this->c = $c;
		$this->m = $m;
		$this->d = $d;
	}
	public function get_error_code() {
		return $this->c;
	}
	public function get_error_message() {
		return $this->m;
	}
	public function get_error_data() {
		return $this->d;
	}
	public function has_errors() {
		return '' !== $this->c;
	}
}

// A small website: address => code and Location.
$GLOBALS['http']  = array();
$GLOBALS['asked'] = array();
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['asked'][]   = $url;
	$GLOBALS['last_args'] = $args;
	// lane deletions-safe: a request to the website comes past the guard, and that one tells that PHP has forgotten the folder.
	if ( empty( $GLOBALS['past_guard'] ) && 0 === strpos( $url, home_url( '/' ) ) && is_file( WP_CONTENT_DIR . '/fatal-error-handler.php' ) && is_file( WP_CONTENT_DIR . '/guardngin/clean/away.php' ) ) {
		touch( WP_CONTENT_DIR . '/guardngin/clean/fresh' );
	}
	// As in WordPress: when another plugin answers, nobody is told about it.
	$r = apply_filters( 'pre_http_request', false, $args, $url );
	if ( false === $r ) {
		$r = stub_answer( $url, $args );
		do_action( 'http_api_debug', $r, 'response', 'WpOrg\Requests\Requests', $args, $url );
		$r = is_wp_error( $r ) ? $r : apply_filters( 'http_response', $r, $args, $url ); // lane back: as in WordPress, after the word about it.
	}
	return $r;
}
function stub_answer( $url, $args ) {
	if ( ! empty( $GLOBALS['server'] ) ) {
		return $GLOBALS['server']( $url, $args );
	}
	if ( isset( $GLOBALS['http'][ $url ] ) && is_string( $GLOBALS['http'][ $url ] ) ) {
		return new WP_Error( 'x', $GLOBALS['http'][ $url ] );
	}
	return isset( $GLOBALS['http'][ $url ] ) ? array( 'code' => $GLOBALS['http'][ $url ][0], 'headers' => array_filter( array( 'Location' => $GLOBALS['http'][ $url ][1] ) ), 'body' => isset( $GLOBALS['http'][ $url ][2] ) ? $GLOBALS['http'][ $url ][2] : '' ) : new WP_Error( 'x', 'no such page' );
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
function wp_safe_remote_get( $url, $args = array() ) {
	return wp_remote_get( $url, $args );
}
/** The zip that a release offers: address => file. */
$GLOBALS['zips'] = array();
function download_url( $url ) {
	$GLOBALS['asked'][] = $url;
	$to                 = ABSPATH . 'download-' . count( $GLOBALS['asked'] ) . '.tmp';
	return isset( $GLOBALS['zips'][ $url ] ) && copy( $GLOBALS['zips'][ $url ], $to ) ? $to : new WP_Error( 'x', 'no such file' );
}
/** The real one resolves more, this is enough for the tests. */
class WP_Http {
	public static function make_absolute_url( $to, $from ) {
		return '/' === $to[0] ? preg_replace( '~^(https?://[^/]+).*~', '$1', $from ) . $to : $to;
	}
}

/** The options table for the lock: INSERT IGNORE, UPDATE and DELETE with the old value, as MySQL does it. */
class Fake_Db {
	/** Nothing can be written, as with a full table. */
	public $full        = false;
	public $show_errors = false;
	public $logged      = array();
	/** lane 155: expired transients, see test-house.php. */
	public $expired     = 0;
	public function show_errors( $show = true ) {
		$was               = $this->show_errors;
		$this->show_errors = $show;
		return $was;
	}
	public function hide_errors() {
		return $this->show_errors( false );
	}
	public function print_error( $query ) {
		$this->last_error = 'The table is full';
		$this->logged[]   = $query;
		if ( $this->show_errors ) {
			echo "<div id=\"error\">WordPress database error: [The table is full] $query</div>";
		}
	}
	public $postmeta = 'wp_postmeta';
	public $prefix   = 'wp_';
	// lane redirect.
	public function get_charset_collate() {
		return '';
	}
	public function suppress_errors( $suppress = true ) {
		return false;
	}
	public $options = 'wp_options';
	public $sitemeta = 'wp_sitemeta';
	public $posts   = 'wp_posts';
	public $comments = 'wp_comments'; // join 160
	public $users    = 'wp_users';
	public $usermeta = 'wp_usermeta';
	public function get_blog_prefix() {
		return 'wp_';
	}
	public $actions = array();
	public $others  = array();
	public $old        = array();
	public $last_error = '';
	public $broken     = '';
	public function get_results( $q = null ) {
		if ( isset( $GLOBALS['admins'] ) && is_array( $q ) && 0 === strpos( $q[0], 'SELECT u.ID, u.user_login, u.user_email' ) ) {
			$out = array();
			foreach ( $GLOBALS['admins'] as $n => $login ) {
				$out[] = (object) array( 'ID' => $n + 1, 'user_login' => $login, 'user_email' => 'x@example.com', 'user_pass' => 'x' );
			}
			return $out;
		}
		if ( is_array( $q ) && false !== strpos( $q[0], 'meta_key LIKE' ) ) {
			$this->last_error = 'old' === $this->broken ? 'no such table' : '';
			$start            = stripslashes( rtrim( $q[1][1], '%' ) );
			$out              = array();
			foreach ( $this->last_error ? array() : $this->old as $k => $v ) {
				0 === strpos( $k, $start ) && $out[] = (object) array( 'meta_key' => $k, 'meta_value' => $v );
			}
			return $out;
		}
		$out = array();
		foreach ( WPCF7_ContactForm::$all as $id => $f ) {
			$out[] = (object) array( 'ID' => 100 + $id, 'post_type' => 'page', 'post_content' => '[contact-form-7 id="' . $id . '" title="x"]' );
		}
		return $out;
	}
	public function esc_like( $t ) {
		return addcslashes( $t, '_%\\' );
	}
	public $rows    = array();
	public function prepare( $sql, ...$args ) {
		if ( preg_match( '~^\w+ LIKE %s$| AND $~D', $sql ) ) {
			return vsprintf( str_replace( '%s', "'%s'", $sql ), array_map( 'addslashes', $args ) ); // join 160: a piece of a larger question, see GuardNgin_Site_Text.
		}
		return array( $sql, $args );
	}
	/** join 160: GuardNgin_Clean::sure(). */
	public function get_row( $q ) {
		return is_array( $q ) && 0 === strpos( $q[0], 'SELECT 1 AS here' ) ? array( 'here' => 1, 'v' => isset( $GLOBALS['options'][ $q[1][0] ] ) ? serialize( $GLOBALS['options'][ $q[1][0] ] ) : null ) : null;
	}
	public function query( $q ) {
		// lane redirect: CREATE TABLE has no values.
		if ( is_string( $q ) ) {
			return ! db_fails( $q );
		}
		list( $sql, $a ) = $q;
		if ( db_fails( $sql ) ) {
			return false;
		}
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) && 'guardngin_htaccess_open' === $a[0] ) {
			// The note of a change is read as an option.
			if ( isset( $GLOBALS['options'][ $a[0] ] ) ) {
				return 0;
			}
			if ( isset( $GLOBALS['refuse'] ) && $a[0] === $GLOBALS['refuse'] ) {
				return false;
			}
			$GLOBALS['options'][ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			if ( isset( $this->rows[ $a[0] ] ) ) {
				return 0;
			}
			$this->rows[ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE' ) && in_array( $a[1], array( 'active_plugins', 'active_sitewide_plugins' ), true ) ) {
			$in = 'active_plugins' === $a[1] ? 'options' : 'site_options';
			if ( ! isset( $GLOBALS[ $in ][ $a[1] ] ) || $GLOBALS[ $in ][ $a[1] ] !== $a[2] ) {
				return 0;
			}
			$GLOBALS[ $in ][ $a[1] ] = $a[0];
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			if ( ! isset( $this->rows[ $a[1] ] ) || $this->rows[ $a[1] ] !== $a[2] ) {
				return 0;
			}
			$this->rows[ $a[1] ] = $a[0];
			return 1;
		}
		if ( 0 === strpos( $sql, 'DELETE' ) && isset( $this->rows[ $a[0] ] ) && ( 1 === count( $a ) /* lane quiet-wait */ || $this->rows[ $a[0] ] === $a[1] ) ) {
			unset( $this->rows[ $a[0] ] );
			return 1;
		}
		return 0;
	}
	public function get_col( $q ) {
		if ( is_string( $q ) ) {
			return array_reverse( array_keys( $GLOBALS['posts'] ) );
		}
		if ( false !== strpos( $q[0], 'wpcf7r_action' ) ) {
			// As WordPress: an empty list when the question failed, and the next question forgets the error.
			$this->last_error = 'new' === $this->broken ? 'no such table' : '';
			return $this->last_error ? array() : $this->actions;
		}
		return array_slice( array_keys( array_filter( $GLOBALS['postmeta'], static function ( $m ) use ( $q ) {
			return isset( $m[ $q[1][0] ] );
		} ) ), 0, isset( $q[1][1] ) ? $q[1][1] : null );
	}
	/** Minutes between the clock of the server and UTC, null = it does not say. */
	public $minutes = 0;
	public function get_var( $q ) {
		if ( is_string( $q ) && false !== strpos( $q, 'UTC_TIMESTAMP' ) ) {
			return $this->minutes;
		}
		if ( in_array( $q[1][0], array( 'guardngin_rules_open', 'guardngin_htaccess_open' ), true ) ) {
			return get_option( $q[1][0], null );
		}
		if ( in_array( $q[1][0], array( 'active_plugins', 'active_sitewide_plugins' ), true ) ) {
			$in = 'active_plugins' === $q[1][0] ? 'options' : 'site_options'; // Past everything that a request remembers.
			return isset( $GLOBALS[ $in ][ $q[1][0] ] ) ? $GLOBALS[ $in ][ $q[1][0] ] : null;
		}
		if ( false !== strpos( $q[0], 'post_content LIKE' ) ) {
			foreach ( $this->others as $code => $n ) {
				if ( false !== strpos( stripslashes( $q[1][0] ), $code ) ) {
					return $n;
				}
			}
			return 0;
		}
		if ( false !== strpos( $q[0], '_wp_attached_file' ) ) {
			return in_array( $q[1][0], array_column( $GLOBALS['postmeta'], '_wp_attached_file' ), true ) ? 1 : null;
		}
		return isset( $this->rows[ $q[1][0] ] ) ? $this->rows[ $q[1][0] ] : null;
	}
}
$GLOBALS['wpdb'] = new Fake_Db();

function wp_mkdir_p( $dir ) { // lane at-once: every repair makes the folder of its lock.
	return is_dir( $dir ) || @mkdir( $dir, 0777, true );
}

/**
 * Does this write fail now? WordPress prints the error when errors are shown.
 *
 * @param string $query What is written.
 * @return bool
 */
function db_fails( $query ) {
	$db = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
	if ( ! $db instanceof Fake_Db || ! $db->full ) {
		return false;
	}
	$db->print_error( $query );
	return true;
}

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

/** The first lines of a plugin file, as WordPress reads them. */
function get_file_data( $file, $want ) {
	$text = str_replace( "\r", "\n", (string) file_get_contents( $file, false, null, 0, 8192 ) );
	foreach ( $want as $k => $name ) {
		$want[ $k ] = preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', $text, $m ) && $m[1] ? trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) ) : '';
	}
	return $want;
}

function register_deactivation_hook() {} // lane update
function __return_false() { // lane update
	return false;
}
function __return_true() { // lane update
	return true;
}
/** Can WordPress write files without a password? The tests of Form Vault set the answer. */
function get_filesystem_method() { // lane update
	return isset( $GLOBALS['method'] ) ? $GLOBALS['method'] : 'direct';
}

/** The end of the automatic updates, as in WordPress 6.2 to 7.2: who is in the email to the administrator, and which email it is. */
class WP_Automatic_Updater {
	public function is_disabled() { // lane update
		return ! isset( $GLOBALS['wp_auto'] );
	}
	protected $update_results = array();
	public function finish( $results ) {
		$this->update_results = $results;
		if ( ! empty( $results['plugin'] ) || ! empty( $results['theme'] ) ) {
			$this->after_plugin_theme_update( $results );
		}
		do_action( 'automatic_updates_complete', $results );
	}
	protected function after_plugin_theme_update( $update_results ) {
		$good = array();
		$bad  = array();
		foreach ( array( 'plugin', 'theme' ) as $type ) {
			if ( ! empty( $update_results[ $type ] ) && apply_filters( "auto_{$type}_update_send_email", true, $update_results[ $type ] ) ) {
				foreach ( $update_results[ $type ] as $one ) {
					true === $one->result ? $good[] = $one->name : $bad[] = $one->name;
				}
			}
		}
		if ( $good || $bad ) {
			$GLOBALS['wordpress_mails'][] = ( ! $bad ? 'success' : ( ! $good ? 'fail' : 'mixed' ) ) . ': ' . implode( ',', array_merge( $good, $bad ) );
		}
	}
}

/** As WordPress: 0 for an address that is no post, page or product. One for all parts. $GLOBALS['links'] = number => address, else $GLOBALS['law']['ids'] = path => number. */
function url_to_postid( $url ) {
	if ( isset( $GLOBALS['links'] ) ) {
		return (int) array_search( $url, $GLOBALS['links'], true );
	}
	$path = preg_replace( '~^https?://[^/]+~', '', $url );
	return isset( $GLOBALS['law']['ids'][ $path ] ) ? $GLOBALS['law']['ids'][ $path ] : 0;
}

// Posts and pictures.
$GLOBALS['postmeta'] = array();
$GLOBALS['posts']    = array();
function get_theme_root() {
	return WP_CONTENT_DIR . '/themes';
}
function wp_get_upload_dir() {
	return array( 'basedir' => $GLOBALS['uploads'], 'baseurl' => isset( $GLOBALS['uploads_url'] ) ? $GLOBALS['uploads_url'] : 'https://www.example.com/wp-content/uploads' );
}
function get_post_meta( $id, $k, $one = false ) {
	return isset( $GLOBALS['postmeta'][ $id ][ $k ] ) ? $GLOBALS['postmeta'][ $id ][ $k ] : '';
}
function update_post_meta( $id, $k, $v ) {
	if ( db_fails( "INSERT wp_postmeta $k" ) ) {
		return false;
	}
	$GLOBALS['postmeta'][ $id ][ $k ] = $v;
}
function metadata_exists( $type, $id, $k ) { // lane calm.
	return isset( $GLOBALS['postmeta'][ $id ][ $k ] );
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
function get_post_field( $f, $id ) {
	return isset( $GLOBALS['posts'][ $id ][ $f ] ) ? $GLOBALS['posts'][ $id ][ $f ] : '1';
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
function esc_html( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES );
}
function esc_attr( $t ) {
	return esc_html( $t );
}
function wp_basename( $path, $suffix = '' ) {
	return urldecode( basename( str_replace( array( '%2F', '%5C' ), '/', urlencode( $path ) ), $suffix ) );
}
// lane maintenance: the logo and the name of the website.
function get_theme_mod( $name, $else = false ) {
	return isset( $GLOBALS['theme_mods'][ $name ] ) ? $GLOBALS['theme_mods'][ $name ] : $else;
}
function wp_get_attachment_url( $id ) {
	return isset( $GLOBALS['attachments'][ $id ] ) ? $GLOBALS['attachments'][ $id ] : false;
}
function attachment_url_to_postid( $url ) {
	return (int) array_search( $url, $GLOBALS['attachments'], true );
}
function wp_specialchars_decode( $text, $how = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( $text, $how );
}
function set_url_scheme( $url, $scheme = null ) {
	return preg_replace( '~^\w+://~', ( $scheme ? $scheme : 'https' ) . '://', $url );
}

// lane redirect
/** The plugin Redirection is at work, for the tests that read its table of addresses that were not found. */
function redirection_is_on() {
	$file = WP_PLUGIN_DIR . '/redirection/redirection.php';
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	is_file( $file ) || file_put_contents( $file, '<?php' );
	$GLOBALS['options']['active_plugins'] = array( 'redirection/redirection.php' );
}

// What the pages need. It stands here, so that every part can run alone.
function esc_url( $url ) {
	return esc_html( $url );
}
function number_format_i18n( $n ) {
	return number_format( $n );
}
function network_admin_url( $p = '' ) {
	return 'https://www.example.com/wp-admin/network/' . $p;
}
function esc_textarea( $u ) {
	return $u;
}
function wp_nonce_field() {}
function selected() {}
function checked() {}
function submit_button() {}
/** lane quiet: see gn_cron_list(). The sweep has the real list of a website. */
function _get_cron_array() {
	if ( in_array( 'sweep', $GLOBALS['argv'], true ) ) {
		$all = get_option( 'cron' );
		return is_array( $all ) ? array_diff_key( $all, array( 'version' => 1 ) ) : array();
	}
	return gn_cron_list();
}
$GLOBALS['spawned'] = 0;
function spawn_cron() {
	$GLOBALS['spawned']++;
}

/** Remembers what goes into the menu, and gives a name for the screen as WordPress does. */
function add_submenu_page( ...$all ) {
	$GLOBALS['subs'][] = $all;
	return $all[0] . '_page_' . $all[4];
}

/** What the command line prints. */
class WP_CLI {
	public static $out = '';
	public static function line( $t ) {
		self::$out .= $t;
	}
	public static function success( $t ) {
		self::$out .= $t;
	}
	public static function warning( $t ) { // lane 157
		self::$out .= "Warning: $t\n";
	}
	public static function error( $t ) {
		throw new Exception( $t );
	}
}

/** The key of a page. Every action has its own, as in WordPress. */
function wp_create_nonce( $action = -1 ) {
	return substr( md5( "the key for $action" ), 0, 10 );
}
/** As in WordPress: only the key of this action is right, and the request ends when nobody asks for the answer. */
function check_ajax_referer( $action = -1, $name = false, $stop = true ) {
	$sent = $_POST + $_GET;
	$key  = $name && isset( $sent[ $name ] ) ? $sent[ $name ] : ( isset( $sent['_ajax_nonce'] ) ? $sent['_ajax_nonce'] : ( isset( $sent['_wpnonce'] ) ? $sent['_wpnonce'] : '' ) );
	if ( wp_create_nonce( $action ) === $key ) {
		return 1;
	}
	if ( $stop ) {
		throw new Exception( 'died -1' );
	}
	return false;
}
/** The end of an answer to the page. */
class Answer extends Exception {
	public $data;
	public $ok;
	public $status;
	public function __construct( $ok, $data, $status = 200 ) {
		parent::__construct( 'answer' );
		$this->ok     = $ok;
		$this->data   = $data;
		$this->status = $status;
	}
}
function wp_send_json_success( $data = null, $code = 200 ) {
	throw new Answer( true, $data, $code );
}
function wp_send_json_error( $data = null, $code = 200 ) {
	throw new Answer( false, $data, $code );
}
/**
 * Press a button as the page does, or as somebody does who may not.
 *
 * @param callable $action What answers the page.
 * @param string   $name   Name of its key.
 * @param array    $post   Fields.
 * @param string   $how    Empty = all right. key = without the key, wrong = with the key of another page, right = a person without the
 *                         right, get = all of it in an address.
 * @return array ok, data, status.
 */
function gn_press( $action, $name, $post = array(), $how = '' ) {
	$keep                      = array( $_POST, $_GET, $_SERVER, $GLOBALS['stub_user'] );
	$GLOBALS['stub_user']      = array( 'id' => 1, 'caps' => 'right' === $how ? array( 'edit_posts' ) : array( 'manage_options' ) );
	$post                     += 'key' === $how ? array() : array( 'nonce' => wp_create_nonce( 'wrong' === $how ? 'another page' : $name ) );
	$_POST                     = 'get' === $how ? array() : $post;
	$_GET                      = 'get' === $how ? $post : array();
	$_SERVER['REQUEST_METHOD'] = 'get' === $how ? 'GET' : 'POST';
	try {
		call_user_func( $action );
		$is = array( null, null, 0 );
	} catch ( Answer $a ) {
		$is = array( $a->ok, $a->data, $a->status );
	}
	list( $_POST, $_GET, $_SERVER, $GLOBALS['stub_user'] ) = $keep;
	return $is;
}

/**
 * The dashboard with these points, everything else checked and fine.
 *
 * @param array ...$items Items, each in the part of the website that its id begins with.
 * @return string HTML.
 */
function gn_board( ...$items ) {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
	$all = array_fill_keys( array_keys( GuardNgin_Runner::modules() ), array( 'time' => time(), 'seconds' => 1, 'items' => array(), 'version' => GUARDNGIN_VERSION ) );
	foreach ( $items as $i ) {
		$part                    = explode( '-', $i['id'] )[0];
		$all[ isset( $all[ $part ] ) ? $part : 'housekeeping' ]['items'][] = $i;
	}
	update_option( GuardNgin_Runner::RESULTS, $all );
	return GuardNgin_Board::board();
}

/**
 * Another place of the dashboard with these points.
 *
 * @param string $place    recommendations or pictures.
 * @param array  ...$items Items.
 * @return string HTML.
 */
function gn_place( $place, ...$items ) {
	gn_board( ...$items );
	return GuardNgin_Board::board( $place );
}

/**
 * How many areas have the word "Good" alone?
 *
 * @param string $html Dashboard.
 * @return int
 */
function gn_good( $html ) {
	return preg_match_all( '~</b><span class="gn-is gn-is-good"><svg.*?</svg><span>Good</span></span></summary>~', $html );
}

/**
 * Titles of the rows of a group.
 *
 * @param string $html  Dashboard.
 * @param string $group Name of the group, or note.
 * @return array
 */
function gn_titles( $html, $group ) {
	$html = explode( '<h2>All areas</h2>', $html )[0]; // See gn_above().
	if ( in_array( $group, array( 'note', 'idea' ), true ) ) {
		// The notices, and the recommendations: what a person in wp-admin cannot solve.
		preg_match_all( '~data-key="' . $group . '-[^"]*"><summary class="gn-row"><span class="gn-pic">.*?</span><span class="gn-who"><b>(.*?)</b>~', $html, $m );
		return array_map( 'html_entity_decode', $m[1] );
	}
	preg_match_all( '~<span class="screen-reader-text">' . $group . ': </span>(.*?)</b>~', $html, $m );
	return array_map( 'html_entity_decode', $m[1] );
}

/**
 * The dashboard without the table of all areas. Every point stands in that table once more, with its buttons.
 *
 * @param string $html Dashboard.
 * @return string
 */
function gn_above( $html ) {
	return explode( '<h2>All areas</h2>', $html )[0];
}

// lane 156: what goes by itself asks these. Lane backup has the first one too.
if ( ! function_exists( 'wp_get_schedules' ) ) {
	function wp_get_schedules() {
		return array( 'twicedaily' => array( 'interval' => DAY_IN_SECONDS / 2 ), 'daily' => array( 'interval' => DAY_IN_SECONDS ), 'every3days' => array( 'interval' => 3 * DAY_IN_SECONDS ), 'weekly' => array( 'interval' => WEEK_IN_SECONDS ), 'fortnightly' => array( 'interval' => 2 * WEEK_IN_SECONDS ), 'monthly' => array( 'interval' => 30 * DAY_IN_SECONDS ) );
	}
}
if ( ! function_exists( 'wp_scripts' ) ) {
	function wp_scripts() {
		return (object) array( 'registered' => isset( $GLOBALS['stub_scripts'] ) ? $GLOBALS['stub_scripts'] : array() );
	}
	function wp_styles() {
		return (object) array( 'registered' => array() );
	}
	/** $GLOBALS['stub_widgets'] = kinds of widgets that stand on a page. */
	function is_active_widget( $call = false, $id = false, $base = false ) {
		return isset( $GLOBALS['stub_widgets'] ) && in_array( $base, $GLOBALS['stub_widgets'], true );
	}
	function wp_clean_themes_cache( $updates = true ) {}
}
if ( ! class_exists( 'WP_Block_Type_Registry' ) ) {
	/** $GLOBALS['stub_blocks'] = name => block. */
	class WP_Block_Type_Registry {
		public static function get_instance() {
			return new self();
		}
		public function get_all_registered() {
			return isset( $GLOBALS['stub_blocks'] ) ? $GLOBALS['stub_blocks'] : array();
		}
	}
}
