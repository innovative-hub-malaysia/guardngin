<?php
/**
 * Tests of the connection with the portal, against a pretend portal. Nothing leaves this computer.
 *
 * The files in samples/portal/ are the signed samples of the portal, with TEST keys that are only for these files.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/wire.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-ui.php';
if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
	echo "portal: SKIPPED, this PHP has no sodium. Use SODIUM_COMPAT, see run.php\n";
	return;
}

if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
	function get_bloginfo() {
		return '7.2';
	}
	function is_plugin_active_for_network() {
		return false;
	}
	function get_stylesheet() {
		return 'x';
	}
	function wp_get_themes() {
		return array();
	}
}
require_once __DIR__ . '/stub-people.php'; // lane zoom

/** The options table for direct SQL. The row with the key is only here: get_option() must never see it. */
class Portal_Db extends Fake_Db {
	public $asked     = 0;
	public $queries   = array( 'a query of before' );
	public $quiet     = false;
	public $loud      = false;
	public $broken_db = false;
	public function get_results( $q = null ) {
		if ( ! is_array( $q ) || false === strpos( $q[0], "'home'" ) ) {
			return parent::get_results( $q );
		}
		$this->asked++;
		$out = array();
		foreach ( array( 'home' => get_option( 'home' ), $q[1][0] => isset( $this->rows[ $q[1][0] ] ) ? $this->rows[ $q[1][0] ] : false ) as $k => $v ) {
			false === $v || $out[] = (object) array( 'option_name' => $k, 'option_value' => $v );
		}
		return $out;
	}
	public function suppress_errors( $on = true ) {
		$old         = $this->quiet;
		$this->quiet = $on;
		return $old;
	}
	public function flush() {}
	public function query( $q ) {
		list( $sql, $a )  = $q;
		$this->queries[]  = json_encode( $q );
		if ( false !== strpos( $sql, 'ON DUPLICATE KEY' ) ) {
			$this->loud = $this->loud || ! $this->quiet;
			if ( $this->broken_db ) {
				$GLOBALS['EZSQL_ERROR'][] = array( 'query' => json_encode( $q ) );
				return false;
			}
			$this->rows[ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'DELETE' ) && 1 === count( $a ) ) {
			unset( $this->rows[ $a[0] ] );
			return 1;
		}
		return parent::query( $q );
	}
}

/** The pretend portal. It checks what comes in as the real one does, and keeps it. */
class Pretend {
	public static $code  = 200;
	public static $got   = array();
	public static $trick = null;
	public static function answer( $url, $args ) {
		$args['url']   = $url;
		$args['body*'] = json_decode( $args['body'], true );
		self::$got[]   = $args;
		if ( self::$trick ) {
			call_user_func( self::$trick );
		}
		// A false portal says a lot. Nothing of it may count.
		return self::$code ? array( 'code' => self::$code, 'headers' => array( 'Location' => 'https://evil.example.net/', 'X-Do' => 'install' ), 'body' => '{"install":"evil","settings":{"form_test":0},"format":1}' ) : new WP_Error( 'x', 'cURL error 28: Operation timed out' );
	}
	public static function last() {
		return end( self::$got );
	}
}

const PORTAL_CODE = 'GN-7KQ2M-X4TRB-9HWCE-5NPAD';

/**
 * A website that is not connected.
 *
 * @param string $home Stored address.
 */
function portal_site( $home = 'https://example.com' ) {
	$GLOBALS['options']      = array( 'home' => $home, 'active_plugins' => array() );
	$GLOBALS['site_options'] = array();
	$GLOBALS['hooks']        = array();
	$GLOBALS['cron']         = array();
	$GLOBALS['plugins']      = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ) );
	$GLOBALS['themes']       = array();
	$GLOBALS['people']       = array();
	$GLOBALS['spawned']      = 0;
	$GLOBALS['wpdb']         = new Portal_Db();
	$GLOBALS['portal']       = array( 'Pretend', 'answer' );
	$GLOBALS['EZSQL_ERROR']  = array();
	$GLOBALS['stub_admin']   = false;
	Pretend::$code           = 200;
	Pretend::$got            = array();
	Pretend::$trick          = null;
	GuardNgin_Portal::init();
}

/** Connected, and the first report is stored. */
function portal_connected() {
	portal_site();
	same( 'portal: connects', 'connected', GuardNgin_Portal::connect( PORTAL_CODE ) );
	GuardNgin_Portal::send();
	Pretend::$got = array();
}

/** The connection as the website keeps it. */
function portal_key() {
	return json_decode( $GLOBALS['wpdb']->rows[ GuardNgin_Portal::KEY ], true );
}

/**
 * Change the state.
 *
 * @param array $new Values.
 */
function portal_state( $new = array() ) {
	return $GLOBALS['options'][ GuardNgin_Portal::OPTION ] = array_merge( $GLOBALS['options'][ GuardNgin_Portal::OPTION ], $new );
}

/** Send a report. Gives what was in it. */
function portal_report() {
	GuardNgin_Portal::send();
	return Pretend::last()['body*'];
}

/** The first run of a part, before anything else ran. */
function portal_first( $runner, $part ) {
	delete_option( $runner::RESULTS );
	$runner::run( $part );
}

/** Minutes until the next report, null = none is planned. */
function portal_next() {
	$at = wp_next_scheduled( GuardNgin_Portal::HOOK );
	return $at ? (int) round( ( $at - time() ) / 60 ) : null;
}
$portal_db = $GLOBALS['wpdb'];

group( 'portal: shared rules and samples', static function () {
	$dir  = __DIR__ . '/samples/portal/';
	$load = static function ( $name ) use ( $dir ) {
		return json_decode( file_get_contents( $dir . $name ), true );
	};
	$keys = array_column( $load( 'keys.json' )['keys'], null, 'key_id' );
	$good = 0;
	foreach ( $load( 'cases.json' ) as $c ) {
		$body   = file_get_contents( $dir . $c['body'] );
		$k      = $keys[ $c['headers']['X-GuardNgin-Key'] ];
		$sign   = $c['headers']['X-GuardNgin-Signature'];
		$good  += $c['signature'] ? 1 : 0;
		same( 'sample ' . $c['name'], $c['signature'], guardngin_signature_ok( $c['door'], $body, $k['public'], $sign ) );
		if ( $c['signature'] ) {
			// The same key and the same bytes give the same signature here.
			$pair = sodium_crypto_sign_seed_keypair( base64_decode( $k['private'] ) );
			same( 'sample signed here ' . $c['name'], $sign, guardngin_sign( $c['door'], $body, sodium_crypto_sign_secretkey( $pair ) ) );
			same( 'sample changed ' . $c['name'], false, guardngin_signature_ok( $c['door'], $body . ' ', $k['public'], $sign ) );
			same( 'sample other door ' . $c['name'], false, guardngin_signature_ok( 'connect' === $c['door'] ? 'report' : 'connect', $body, $k['public'], $sign ) );
		}
	}
	$sorted = static function ( $list ) {
		sort( $list );
		return $list;
	};
	same( 'samples: both kinds are there', true, $good > 10 && $good < count( $load( 'cases.json' ) ) );
	foreach ( $load( 'addresses.json' ) as $a ) {
		same( 'address ' . $a[0], $a[1], guardngin_site_name( $a[0] ) );
	}
	foreach ( $load( 'alive.json' ) as $a ) {
		same( 'alive sample', $a['answer'], guardngin_alive_answer( $a['number'], $a['key_id'] ) );
	}
	// What is urgent or a sign of a break-in here must be one there. The list of the portal is made from the words of GuardNgin.
	$ours = array_merge( GuardNgin_Events::URGENT, GuardNgin_Watch::URGENT );
	foreach ( json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'] as $w ) {
		foreach ( empty( $w['sign'] ) ? array() : $w['ids'] as $id ) {
			$ours[] = strtok( $id, ' ' );
		}
	}
	$ours = array_unique( $ours );
	$both = $load( 'urgent.json' );
	$list = array_merge( $both['ids'], array_keys( $both['titles'] ) );
	same( 'urgent ids: the portal knows them', array(), $sorted( array_diff( $ours, $list ) ) );
	same( 'urgent ids: it has no other ones', array(), $sorted( array_diff( $list, $ours ) ) );
	// And what really goes out. Every point of the plugin with nothing else said about it: those that are urgent only by their name.
	$all = array();
	$now = array();
	foreach ( glob( GUARDNGIN_DIR . 'includes/{,checks/}*.php', GLOB_BRACE ) as $f ) {
		preg_match_all( "~'((?:" . implode( '|', array_keys( GuardNgin_Runner::modules() ) ) . "|house)-[a-z0-9-]*[a-z0-9])'~", file_get_contents( $f ), $m );
		$all  = array_merge( $all, $m[1] );
		$text = file_get_contents( $f );
		preg_match_all( "~'now' => true~", $text, $m, PREG_OFFSET_CAPTURE );
		foreach ( $m[0] as $one ) {
			// The point that it is said about: the last id before it.
			preg_match_all( "~item\( '([a-z0-9-]+)'~", substr( $text, 0, $one[1] ), $id );
			$at = 'class-guardngin-standard.php' === basename( $f ) ? 'standard-aios-approval' : (string) end( $id[1] );
			$at && $now[] = $at; // lane kill: an answer of the page can have this word too, and there is no point before it. lane standard: put together from the name of the plugin and of the button.
		}
	}
	$sent = array_filter( array_unique( array_merge( $all, $ours ) ), static function ( $id ) {
		return GuardNgin_Runner::urgent( array( 'id' => $id ) );
	} );
	same( 'urgent ids: many were looked at', true, count( array_unique( $all ) ) > 150 );
	same( 'urgent ids: what the plugin sends as urgent is in the list', array(), $sorted( array_diff( $sent, $list ) ) );
	same( 'urgent ids: and the page that visitors cannot open', true, in_array( 'errors-php-now', $sent, true ) && in_array( 'errors-php-now', $both['ids'], true ) );
	// These are urgent only sometimes, and the report says when. By its name such a point is always urgent there, so it must not be in the list.
	same( 'urgent ids: those with "now"', array( 'email-way', 'forms-config-', 'php-memory' /* lane memory */, 'pictures-space', 'security-ssl', 'standard-aios-approval', 'vault-limit' /* lane 155 */, 'vault-mailbox' ), $sorted( array_unique( $now ) ) );
	same( 'urgent ids: none of them is in the list', array(), array_intersect( $now, $list ) );
} );

group( 'portal: there is none', static function () {
	same( 'none: the address is not published yet', '', GuardNgin_Portal::ADDRESS );
	portal_site();
	$_GET['guardngin_alive'] = str_repeat( 'a', 32 );
	GuardNgin_Portal::init();
	unset( $_GET['guardngin_alive'] );
	same( 'none: no hook, no line, no question to the database', array( array(), '', '', 0 ), array( $GLOBALS['hooks'], GuardNgin_Portal::box(), GuardNgin_Portal::answer( str_repeat( 'a', 32 ) ), $GLOBALS['wpdb']->asked ) );
	GuardNgin_Portal::commands();
	same( 'none: no connecting, no report', array( 'code', 0, array() ), array( GuardNgin_Portal::connect( PORTAL_CODE ), GuardNgin_Portal::send(), Pretend::$got ) );
	GuardNgin_Portal::deactivate();
	same( 'none: also not when GuardNgin is switched off', array(), Pretend::$got );
} );

// Which addresses may be used? Each in a PHP of its own, because it is a constant.
group( 'portal: address', static function () {
	foreach ( array(
		'https://portal.example.com'        => 'https://portal.example.com',
		'https://portal.example.com/'       => 'https://portal.example.com',
		'http://localhost:8020'             => 'http://localhost:8020',
		'http://127.0.0.1:8020'             => 'http://127.0.0.1:8020',
		'http://portal.example.com'         => '',
		'http://localhost.example.com'      => '',
		'http://localhost:80@example.com'   => '',
		'https://user:word@example.com'     => '',
		'https://example.com/other'         => '',
		"https://example.com\n"             => '',
		'ftp://example.com'                 => '',
		'nonsense'                          => '',
	) as $is => $want ) {
		$php = 'define("ABSPATH","/");define("GUARDNGIN_PORTAL",' . var_export( $is, true ) . ');class GuardNgin_Events{const OPTION="x";}require ' . var_export( GUARDNGIN_DIR . 'includes/class-guardngin-portal.php', true ) . ';echo GuardNgin_Portal::address();';
		same( 'address of the portal: ' . trim( $is ), $want, (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $php ) ) );
	}
} );

// From here on there is a portal.
define( 'GUARDNGIN_PORTAL', 'http://localhost:8020' );

group( 'portal: connect', static function () {
	$P = 'GuardNgin_Portal';
	portal_site();
	same( 'connect: the field is there', array( 1, 0 ), array( substr_count( $P::box(), 'name="code"' ), substr_count( $P::box(), 'Disconnect' ) ) );
	foreach ( array( '', 'GN-', 'GN-7KQ2M-X4TRB-9HWCE', 'GN-7KQ2M-X4TRB-9HWCE-5NPA0', 'https://example.com', array( 'x' ), null ) as $bad ) {
		same( 'connect: not a code ' . json_encode( $bad ), 'code', $P::connect( $bad ) );
	}
	same( 'connect: nothing was sent for that', array(), Pretend::$got );

	same( 'connect: pasted with spaces and small letters', 'connected', $P::connect( " gn-7kq2m-x4trb \u{a0}-9hwce-5npad\n" ) );
	$r    = Pretend::last();
	$body = $r['body*'];
	same( 'connect: door', array( 'http://localhost:8020/in/v1/connect/', 'application/json', 10, 0, true, 'GuardNgin' ), array( $r['url'], $r['headers']['Content-Type'], $r['timeout'], $r['redirection'], $r['sslverify'], $r['user-agent'] ) );
	same( 'connect: only these fields', array( 'format', 'code', 'public_key', 'address', 'guardngin', 'sent' ), array_keys( $body ) );
	same( 'connect: values', array( 1, PORTAL_CODE, 'https://example.com', '9.0.0', true ), array( $body['format'], $body['code'], $body['address'], $body['guardngin'], abs( $body['sent'] - time() ) < 3 ) );
	same( 'connect: signed with the new key', array( true, false ), array( guardngin_signature_ok( 'connect', $r['body'], $body['public_key'], $r['headers']['X-GuardNgin-Signature'] ), guardngin_signature_ok( 'report', $r['body'], $body['public_key'], $r['headers']['X-GuardNgin-Signature'] ) ) );
	same( 'connect: key id', guardngin_key_id( $body['public_key'] ), $r['headers']['X-GuardNgin-Key'] );
	$key = portal_key();
	same( 'connect: kept', array( $r['headers']['X-GuardNgin-Key'], 'example.com', true ), array( $key['id'], $key['name'], 64 === strlen( base64_decode( $key['private'] ) ) ) );
	same( 'connect: the first report is planned', 0, portal_next() );
	same( 'connect: in History', array( 'portal-connected', 'info' ), array( GuardNgin_Events::all()[0]['id'], GuardNgin_Events::all()[0]['status'] ) );
	$P::send();
	same( 'connect: first report', array( 'connect', $key['id'] ), array( Pretend::last()['body*']['reason'], Pretend::last()['headers']['X-GuardNgin-Key'] ) );
	same( 'connect: signed with the saved key', array( true, false ), array( guardngin_signature_ok( 'report', Pretend::last()['body'], $body['public_key'], Pretend::last()['headers']['X-GuardNgin-Signature'] ), guardngin_signature_ok( 'connect', Pretend::last()['body'], $body['public_key'], Pretend::last()['headers']['X-GuardNgin-Signature'] ) ) );
	same( 'connect: no field any more, but since when', array( 0, 1, 1 ), array( substr_count( $P::box(), 'name="code"' ), substr_count( $P::box(), 'Connected to GuardNgin Portal since ' . gmdate( 'Y-m-d' ) ), substr_count( $P::box(), 'value="disconnect"' ) ) );

	// The old connection stays when a new one does not work.
	foreach ( array( 400 => 'failed', 401 => 'failed', 403 => 'refused', 422 => 'clock', 429 => 'many', 503 => 'silent', 302 => 'silent', 0 => 'silent' ) as $code => $said ) {
		Pretend::$code = $code;
		same( "connect: answer $code", array( $said, $key ), array( $P::connect( PORTAL_CODE ), portal_key() ) );
	}
	Pretend::$code = 200;
	same( 'connect: again gives a new key', array( 'connected', false ), array( $P::connect( PORTAL_CODE ), portal_key()['private'] === $key['private'] ) );
	$GLOBALS['wpdb']->rows = array();
	$GLOBALS['wpdb']->broken_db = true;
	same( 'connect: the key could not be saved', array( 'lost', array() ), array( $P::connect( PORTAL_CODE ), $GLOBALS['wpdb']->rows ) );
	foreach ( array_keys( $P::SAYS ) as $word ) {
		$_GET['gn_portal'] = $word;
		same( "connect: text for $word", 1, substr_count( $P::box(), esc_html( $P::SAYS[ $word ] ) ) );
	}
	$_GET['gn_portal'] = '<script>x</script>';
	same( 'connect: no other text', 0, substr_count( $P::box(), 'script' ) );
	unset( $_GET['gn_portal'] );
	portal_site( 'https://example.com?a=1' );
	same( 'connect: address that cannot be used', array( 'address', array() ), array( $P::connect( PORTAL_CODE ), Pretend::$got ) );
} );

group( 'portal: the private key', static function () {
	$P = 'GuardNgin_Portal';
	portal_connected();
	$GLOBALS['wpdb']->broken_db = true;
	$P::connect( PORTAL_CODE );
	$GLOBALS['wpdb']->broken_db = false;
	$secret = portal_key()['private'];
	$P::send();
	Pretend::$code = 403;
	$P::send();
	$P::connect( PORTAL_CODE );
	$seed = substr( $secret, 0, 40 );
	$all  = str_replace( '\\', '', json_encode( array( Pretend::$got, $GLOBALS['options'], $GLOBALS['wpdb']->queries, $GLOBALS['EZSQL_ERROR'], $P::box(), $P::status(), GuardNgin_Events::all() ) ) );
	$row  = str_replace( '\\', '', json_encode( $GLOBALS['wpdb']->rows ) );
	same( 'key: it is in its row, and nowhere else', array( 1, 0, 0 ), array( substr_count( $row, $seed ), substr_count( $all, $seed ), substr_count( $all, bin2hex( substr( base64_decode( $secret ), 0, 16 ) ) ) ) );
	same( 'key: not in the list of queries or errors, the others stay', array( 'a query of before', array(), false ), array( $GLOBALS['wpdb']->queries[0], $GLOBALS['EZSQL_ERROR'], $GLOBALS['wpdb']->loud ) );
	same( 'key: errors are shown again afterwards', false, $GLOBALS['wpdb']->quiet );
	same( 'key: no option', false, get_option( $P::KEY ) );
	$text = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-portal.php' );
	same( 'key: no error text is shown', 0, substr_count( $text, 'getMessage' ) );
} );

group( 'portal: the answer changes nothing', static function () {
	$P = 'GuardNgin_Portal';
	portal_connected();
	$before = $GLOBALS['options'];
	Pretend::$trick = static function () use ( $before ) {
		$GLOBALS['same_before'] = $before;
	};
	$P::send();
	$changed = array();
	foreach ( $GLOBALS['options'] as $k => $v ) {
		if ( ! isset( $before[ $k ] ) || $before[ $k ] !== $v ) {
			$changed[] = $k;
		}
	}
	// 200 with a text full of orders: only our own state can be another one.
	same( 'answer: only the state', array(), array_diff( $changed, array( $P::OPTION ) ) );
	same( 'answer: one request, no jump to the address in it', 1, count( Pretend::$got ) );
	$text = file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-portal.php' );
	same( 'answer: text and headers are never read', array( 1, 0 ), array( substr_count( $text, 'wp_remote_retrieve_response_code' ), preg_match( '~wp_remote_retrieve_(?!response_code)~', $text ) ) );
	same( 'answer: certificates are always checked', array( '/x.crt', true ), array( $P::certificate( '/x.crt' ), (bool) $P::certificate( false ) ) );
} );

group( 'portal: alive', static function () {
	$P = 'GuardNgin_Portal';
	$n = str_repeat( '0a', 16 );
	portal_site();
	same( 'alive: not connected', '', $P::answer( $n ) );
	$P::connect( PORTAL_CODE );
	$want  = 'guardngin:' . hash( 'sha256', "guardngin alive\n$n\n" . portal_key()['id'] );
	$asked = $GLOBALS['wpdb']->asked;
	same( 'alive: right answer, 74 bytes, one query', array( $want, 74, 1 ), array( $P::answer( $n ), strlen( $want ), $GLOBALS['wpdb']->asked - $asked ) );
	foreach ( array( '', strtoupper( $n ), $n . "\n", $n . 'a', substr( $n, 1 ), array( $n ), 12, null ) as $bad ) {
		same( 'alive: another form ' . json_encode( $bad ), '', $P::answer( $bad ) );
	}
	same( 'alive: other forms cost no query', 1, $GLOBALS['wpdb']->asked - $asked );
	$GLOBALS['options']['home'] = 'https://staging.example.com';
	same( 'alive: a copy says nothing', '', $P::answer( $n ) );
	$GLOBALS['options']['home'] = 'http://www.example.com/';
	same( 'alive: www and http are the same website', $want, $P::answer( $n ) );
	$GLOBALS['wpdb']->rows = array();
	same( 'alive: the key is gone, whatever WordPress remembers', '', $P::answer( $n ) );

	// The real thing in a PHP of its own: with a page that another plugin has begun, and what must not run any more.
	$php = 'define("ABSPATH","/");define("GUARDNGIN_DIR",' . var_export( GUARDNGIN_DIR, true ) . ');define("GUARDNGIN_PORTAL","http://localhost:8020");const DAY_IN_SECONDS=86400;
class GuardNgin_Events{const OPTION="x";}
class D{public $options="o";function prepare($s,...$a){return $s;}function get_results($q){return array((object)array("option_name"=>"home","option_value"=>"https://example.com"),(object)array("option_name"=>"guardngin_portal_key","option_value"=>' . var_export( $GLOBALS['kept_row'] = json_encode( array( 'id' => str_repeat( 'b', 32 ), 'name' => 'example.com', 'since' => 1, 'private' => base64_encode( str_repeat( 'x', 64 ) ) ) ), true ) . '));}}
$wpdb=new D();function is_multisite(){return false;}function status_header($n){echo "";}function nocache_headers(){}function add_action(){}function is_admin(){return false;}
ob_start();echo "half a page";ob_start();$_GET["guardngin_alive"]=NUMBER;
require GUARDNGIN_DIR."includes/class-guardngin-quiet.php";require GUARDNGIN_DIR."includes/class-guardngin-portal.php";GuardNgin_Portal::init();echo "the normal page";';
	$run = static function ( $number ) use ( $php ) {
		return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( str_replace( 'NUMBER', var_export( $number, true ), $php ) ) );
	};
	same( 'alive: exactly this and nothing else', guardngin_alive_answer( $n, str_repeat( 'b', 32 ) ), $run( $n ) );
	same( 'alive: otherwise the normal page', 'half a pagethe normal page', $run( 'x' ) );
} );

group( 'portal: what is in a report', static function () {
	$P = 'GuardNgin_Portal';
	$t = 'GuardNgin_Tools';
	portal_connected();
	$GLOBALS['people']  = array( (object) array( 'user_login' => 'hacker1', 'roles' => array( 'administrator' ) ), (object) array( 'user_login' => 'anna.boss', 'roles' => array( 'administrator' ) ) );
	$GLOBALS['plugins'] = array(
		GUARDNGIN_BASENAME    => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0' ),
		'shop/shop.php'       => array( 'Name' => 'Shop <b>of</b> boss@example.com', 'Version' => '1.0' ),
		'shop/add-on.php'     => array( 'Name' => 'Shop add-on', 'Version' => '2.0' ),
		'paid/paid.php'       => array( 'Name' => 'Paid', 'Version' => '3.0' ),
		'hello.php'           => array( 'Name' => "Broken \xC3 letter", 'Version' => '1.7.2' ),
	);
	$GLOBALS['options']['active_plugins'] = array( 'shop/shop.php', GUARDNGIN_BASENAME );
	$GLOBALS['site_options']['_site_transient_update_plugins'] = (object) array(
		'last_checked' => time(),
		'response'     => array( 'shop/shop.php' => (object) array( 'new_version' => '1.1', 'slug' => 'shop' ) ),
		'no_update'    => array( 'hello.php' => (object) array( 'new_version' => '1.7.2' ) ),
	);
	$old = time() - 100;
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array(
		'php'      => array( 'time' => $old, 'seconds' => 1, 'items' => array( $t::item( 'php-version', 'ask', 'PHP 8.1 is too old', 'Secret detail in /home/abc/public_html' ), $t::item( 'php-modules', 'ok', 'PHP modules' ) ) ),
		'security' => array( 'time' => $old, 'seconds' => 1, 'items' => array( $t::item( 'security-hidden-admin', 'ask', 'Hidden administrator', 'hacker1' ), $t::item( 'security-dropins', 'ask', 'Loader files to check: evil.php (unknown)' ) + array( 'time' => $old - 50 ), $t::item( 'security-x', 'ask', 'Seen from 203.0.113.7 and 2001:db8:0:1::7 by hacker1 at https://example.com/secret-login' ), $t::item( 'security-ignored', 'ask', 'Ignored: 2' ), $t::item( 'hacked-google', 'ask', 'It could not be checked whether Google gets the same page' ) + array( 'unknown' => 'try' ) ) ),
		'forms'    => array( 'time' => $old, 'seconds' => 1, 'items' => array( $t::item( 'forms-test-12', 'ask', 'Form "Job of Anna Tan": the test did not finish' ), $t::item( 'forms-other-Divi', 'info', 'Divi: 3' ) ) ),
		'settings' => array( 'time' => $old, 'seconds' => 1, 'items' => array( $t::item( 'settings-home', 'ok', 'Home page: Wedding of Anna' ) ) ),
	);
	GuardNgin_Settings::save( array( 'ignored' => array( 'security-ignored', 'not-there-now' ) ) );
	$E = 'GuardNgin_Events';
	$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator that is not in the list of known ones', array( 'login' => 'hacker1', 'ip' => '203.0.113.7' ) );
	$E::add( 'login', 'hacker1', 'info', 'Login of hacker1' );
	$E::add( 'update', 'plugin:shop/shop.php', 'info', 'Updated: Shop 2.26.16.4 > 2.26.16.5' );
	$E::add( 'solved', 'forms-test-12', 'info', 'Form "Job of Anna Tan": test sent' );
	$E::add( 'solved', 'settings-home', 'info', 'Home page: Wedding of Anna' );
	$E::add( 'problem', 'forms-page-7', 'todo', 'Form "' . str_repeat( 'Anna Tan ', 40 ) . '": the form is not on the page' );
	$GLOBALS['stub_user'] = array( 'id' => 7, 'caps' => array() );
	$E::add( 'fix', 'default-role', 'info', 'New users start with the lowest role' );
	$E::add( 'guard', 'watch-repaired', 'info', 'A sign of a break-in was marked as repaired', array( 'what' => 'x', 'point' => 'files-uploads-php', 'module' => 'files', 'by' => 'hacker1' ) );
	$E::add( 'problem', 'watch-other', 'info', 'Other', array( 'point' => 'files-uploads-php' ) );
	$P::send();
	$text = Pretend::last()['body'];
	$r    = Pretend::last()['body*'];

	same( 'report: fields', array( 'format', 'website', 'sent', 'address', 'reason', 'guardngin', 'software', 'groups', 'modules', 'points', 'ignored', 'ignored_points', 'backup', 'email', 'events', 'events_left', 'left_out' ), array_keys( $r ) );
	same( 'report: head', array( 1, portal_key()['id'], 'https://example.com', 'urgent', '9.0.0', 2, array( 'time' => null ), 0, 0 ), array( $r['format'], $r['website'], $r['address'], $r['reason'], $r['guardngin'], $r['ignored'], $r['backup'], $r['events_left'], $r['left_out'] ) );
	$fields = static function ( $rows ) {
		return array_values( array_unique( array_map( static function ( $row ) {
			return implode( ' ', array_keys( $row ) );
		}, $rows ) ) );
	};
	// "who" is there as soon as the results have it.
	same( 'report: fields of the rows', array( array( 'kind slug name version active new hole' ), array( 'id time counts' ), array( 'id module status title level where time' . ( isset( $r['points'][0]['who'] ) ? ' who' : '' ) ), array( 'time type about status title', 'time type about status title point' ) ), array( $fields( $r['software'] ), $fields( $r['modules'] ), $fields( $r['points'] ), $fields( $r['events'] ) ) );

	same( 'report: every group that this version has', array_keys( GuardNgin_Runner::modules() ), $r['groups'] );
	$rows = array_map( static function ( $x ) {
		return array( 'time' => abs( $x['time'] - time() ) < 5 ) + $x;
	}, $r['ignored_points'] );
	same( 'report: ignored points, and not who', array( array( 'time' => true, 'id' => 'security-ignored', 'count' => 2, 'module' => 'security' ), array( 'time' => true, 'id' => 'not-there-now', 'count' => null, 'module' => null ) ), $rows );
	same( 'report: how the email goes out', GuardNgin_Way::report(), $r['email'] );
	same( 'report: which sign was closed, only there', array( 'watch-repaired' => 'files-uploads-php' ), array_column( $r['events'], 'point', 'about' ) );
	foreach ( array( 'hacker1', 'anna', 'Anna', 'user7', 'boss@', '203.0.113', '2001:db8', '/home/', 'public_html', 'Secret', 'secret-login', 'evil.php', 'Wedding', '<b>' ) as $no ) {
		same( "report: no $no", 0, substr_count( $text, $no ) );
	}
	$soft = array_column( $r['software'], null, 'slug' );
	same( 'report: software', array( 'wordpress', 'php', 'guardngin', 'shop', 'hello', 'paid', 'add-on' ), array_keys( $soft ) );
	same( 'report: a new version, none, and not known', array( '1.1', '', '?', '?', '?' ), array( $soft['shop']['new'], $soft['hello']['new'], $soft['paid']['new'], $soft['guardngin']['new'], $soft['wordpress']['new'] ) );
	same( 'report: active', array( true, false ), array( $soft['shop']['active'], $soft['add-on']['active'] ) );
	same( 'report: name', array( 'Shop of (email)', 'Broken letter' ), array( $soft['shop']['name'], $soft['hello']['name'] ) );
	if ( ! class_exists( 'GuardNgin_Holes' ) ) {
		same( 'report: holes are not known without a list', array( 'unknown' ), array_values( array_unique( array_column( $r['software'], 'hole' ) ) ) );
	}
	same( 'report: PHP of the command line is not that of the website', '', $soft['php']['version'] );
	portal_state( array( 'php' => '8.3.14' ) );
	$modules = array_column( $r['modules'], null, 'id' );
	same( 'report: every module, also when it never ran', array( array(), null, $old, 1, 1 ), array( array_diff( array( 'backup', 'php', 'cache', 'updates', 'security', 'files', 'speed', 'pictures', 'settings', 'housekeeping', 'email', 'forms', 'content', 'errors', 'maillog', 'hacked' ), array_keys( $modules ) ), $modules['backup']['time'], $modules['php']['time'], $modules['php']['counts']['ok'], $modules['php']['counts']['ask'] ) );
	$points = array_column( $r['points'], null, 'id' );
	same( 'report: open points, the urgent one first', array( 'security-hidden-admin', 'security-dropins', 'php-version', 'security-x', 'hacked-google', 'forms-test-12' ), array_keys( $points ) );
	same( 'report: urgent, where, time', array( 'urgent', 'todo', 'todo', 'hosting', '', $old - 50 ), array( $points['security-hidden-admin']['level'], $points['php-version']['level'], $points['hacked-google']['level'], $points['php-version']['where'], $points['forms-test-12']['where'], $points['security-dropins']['time'] ) );
	same( 'report: titles', array( 'PHP 8.1 is too old', 'Contact form 12: the test did not finish', 'Loader files to check' ), array( $points['php-version']['title'], $points['forms-test-12']['title'], $points['security-dropins']['title'] ) );
	$last = array_slice( $r['events'], -9, 7 );
	same( 'report: events, the oldest first', array( 'user', 'login', 'update', 'solved', 'solved', 'problem', 'fix' ), array_column( $last, 'type' ) );
	same( 'report: about', array( 'watch-admin-new', '', 'shop', 'forms-test-12', 'settings-home', 'forms-page-7', 'default-role' ), array_column( $last, 'about' ) );
	same( 'report: titles of events', array( 'New administrator that is not in the list of known ones', 'Login of (name)', 'Updated: Shop 2.26.16.4 > 2.26.16.5', 'Contact form 12: test sent', 'Home page', 'Contact form 7: look at it in wp-admin', 'New users start with the lowest role' ), array_column( $last, 'title' ) );

	// Known from the last visit of a person in wp-admin.
	$P::send();
	same( 'report: PHP of the website', '8.3.14', array_column( Pretend::last()['body*']['software'], 'version', 'slug' )['php'] );
	$GLOBALS['site_options']['_site_transient_update_plugins']->last_checked = time() - 5 * DAY_IN_SECONDS;
	$P::send();
	same( 'report: an old answer of wordpress.org is no answer', array( '?' ), array_values( array_unique( array_column( array_slice( Pretend::last()['body*']['software'], 2 ), 'new' ) ) ) );
} );

/**
 * Every title in the checks that is put together from pieces: id and title, as they are in the code.
 *
 * @param array $files Files.
 * @return array
 */
function portal_titles( $files ) {
	$out = array();
	foreach ( $files as $file ) {
		$all = token_get_all( file_get_contents( $file ) );
		foreach ( $all as $n => $x ) {
			if ( ! is_array( $x ) || T_STRING !== $x[0] || ! in_array( $x[1], array( 'item', 'tip', 'add' ), true ) || '(' !== $all[ $n + 1 ] || ( 'add' === $x[1] && 'GuardNgin_Events' !== ( isset( $all[ $n - 2 ][1] ) ? $all[ $n - 2 ][1] : '' ) ) ) {
				continue;
			}
			$args = array( '' );
			$deep = 0;
			for ( $i = $n + 1; isset( $all[ $i ] ); $i++ ) {
				$s     = is_array( $all[ $i ] ) ? $all[ $i ][1] : $all[ $i ];
				$deep += in_array( $s, array( '(', '[' ), true ) ? 1 : ( in_array( $s, array( ')', ']' ), true ) ? -1 : 0 );
				if ( ! $deep ) {
					break;
				}
				if ( ',' === $s && 1 === $deep ) {
					$args[] = '';
				} elseif ( $i > $n + 1 ) {
					$args[ count( $args ) - 1 ] .= $s;
				}
			}
			$args  = array_map( 'trim', $args );
			$id    = $args[ 'add' === $x[1] ? 1 : 0 ];
			$title = isset( $args[ 'add' === $x[1] ? 3 : ( 'tip' === $x[1] ? 1 : 2 ) ] ) ? $args[ 'add' === $x[1] ? 3 : ( 'tip' === $x[1] ? 1 : 2 ) ] : '';
			// A number says nothing about anybody.
			$rest = preg_replace( '~(?:count|round|array_sum|decoct)\( (?:[^()]|\([^()]*(?:\([^()]*\))?[^()]*\))* \)|\$t::mb\([^;]*\)~', '', $title );
			if ( false !== strpos( $rest, '$' ) || preg_match( '~\w\(~', $rest ) ) {
				$out[] = array( trim( $id, "'" ), $title );
			}
		}
	}
	return $out;
}

group( 'portal: names and versions of plugins', static function () {
	portal_connected();
	$GLOBALS['people'] = array( (object) array( 'user_login' => 'anna.boss', 'roles' => array( 'administrator' ) ) );
	$all               = array(
		'Shop, call +60 12-345 6789'        => 'Shop, call (phone)',
		'Shop (012) 345 6789'               => 'Shop (phone)',
		'Shop 03-1234 5678 KL'              => 'Shop (phone) KL',
		'Shop 6123 4567'                    => 'Shop (phone)',
		'Shop 60123456789'                  => 'Shop (phone)',
		'Shop 2026-12-31 012-345 6789'      => 'Shop (phone)',
		'Made by anna.boss'                 => 'Made by (name)',
		'From /home/anna/public_html/shop'  => 'From (path)',
		'From C:\\\\Users\\\\anna\\\\shop'       => 'From (path)',
		'From /home/müller/shop'            => 'From (path)',
		// Without a slash at the beginning.
		'Of wp-content/uploads/secret/list.csv' => 'Of (path)',
		'Of wp-content/uploads/müller/a, b' => 'Of (path), b',
		'Of uploads-2026/anna/ and more'    => 'Of (path) and more',
		'Of wp-content\\\\uploads\\\\x'         => 'Of (path)',
		'Of home/anna/public_html'          => 'Of (path)',
		'Of anna/list.csv (old)'            => 'Of (path) (old)',
		'Of ../anna/.htpasswd'              => 'Of (path)',
		'Of home/anna/shop/new'             => 'Of (path)',
		'For https://client.example.com/x'  => 'For (address)',
		'Mail to boss@example.com'          => 'Mail to (email)',
		// Names that have none of it.
		'Calendar 2026-2027'                => 'Calendar 2026-2027',
		'Theme 2026-12-31'                  => 'Theme 2026-12-31',
		'WP 2FA and 404 to 301'             => 'WP 2FA and 404 to 301',
		'SEO/GEO/AEO 4.27.4'                => 'SEO/GEO/AEO 4.27.4',
		'A/B Test, 24/7, 1.0/2.0'           => 'A/B Test, 24/7, 1.0/2.0',
		'Annabel Boss'                      => 'Annabel Boss',
	);
	$versions          = array( '1.0 +60123456789' => '1.0 (phone)', '1.0 anna.boss' => '1.0 (name)', '1.0 /home/anna/x' => '1.0 (path)', '4.27.4' => '4.27.4', '1.2.3.4' => '1.2.3.4', '2026.12.31.1200' => '2026.12.31.1200', '20261231' => '20261231', '202612311200' => '202612311200', '1798357140' => '1798357140', '1.0.0-20261231' => '1.0.0-20261231', '1.0.0-beta-2+build.123456789' => '1.0.0-beta-2+build.123456789' );
	$n                 = 0;
	foreach ( array_keys( $all ) as $name ) {
		$GLOBALS['plugins'][ 'n' . ++$n . '/x.php' ] = array( 'Name' => str_replace( '\\\\', '\\', $name ), 'Version' => '1' );
	}
	foreach ( array_keys( $versions ) as $version ) {
		$GLOBALS['plugins'][ 'v' . ++$n . '/x.php' ] = array( 'Name' => 'x', 'Version' => (string) $version );
	}
	$soft = array_column( portal_report()['software'], null, 'slug' );
	$n    = 0;
	foreach ( $all as $name => $want ) {
		same( "names: $name", $want, $soft[ 'n' . ++$n ]['name'] );
	}
	foreach ( $versions as $version => $want ) {
		same( "versions: $version", $want, $soft[ 'v' . ++$n ]['version'] );
	}
	$GLOBALS['people'] = array();
} );

group( 'portal: no title with text of the website', static function () {
	// Looked at by a person: the pieces in these titles are numbers, dates, versions, names of plugins and words of ours.
	$fine = array(
		'backup-complete', "backup-schedule-' . \$what", 'cache-works', 'content-media', 'content-pictures', 'content-parts', 'content-links', 'content-404', 'content-robots',
		'email-spf', 'email-dkim', 'email-dmarc', 'errors-php', 'errors-timer', 'files-plugins', 'files-uploads-php', 'files-uploads-opened', 'files-uploads-rule', 'files-open-copies', 'files-owner',
		"forms-other-' . sanitize_key( \$name )", 'forms-whatsapp', 'house-leftovers', 'house-bk-pictures', 'house-temp-backup', 'house-home', 'house-transients', 'house-rows', 'maillog',
		'php-prepend-missing', 'php-version', 'php-values', 'php-display-errors', 'php-log-errors', 'php-modules', 'php-prepend',
		'pictures-new', 'pictures-plugin', 'pictures-webp', 'pictures-resmushit', 'pictures-cdn', 'pictures-rule', 'pictures-late', 'pictures-timer', 'pictures-remade', 'pictures-saved', '$say[0]',
		'security-subscribers', 'security-admins', 'security-registration', 'security-file-edit', 'security-mu-plugins', 'security-php-opened', 'security-aios-on', 'security-config-copy', 'security-ssl', 'security-https-redirect',
		'security-home-page', 'security-headers', 'security-odd-options', 'settings-identity', 'settings-timezone', 'settings-home', 'settings-search', 'settings-comments', 'settings-open-comments',
		'settings-waiting-comments', 'speed-rocket', 'speed-cache-life', 'speed-divi', 'speed-used-css', 'speed-compressed', 'speed-answer',
		'updates-core', 'updates-plugins', 'updates-themes', 'updates-inactive', 'updates-extra-themes', 'updates-itself', 'updates-old', 'known-admin',
		'hacked-changed', 'hacked-database', 'hacked-timers', 'hacked-google',
		// From 1.4.0 and 1.4.1: numbers, days, names of plugins, providers and of the two kinds of forms.
		'content-no-picture', 'files-cache-rule', 'files-rights', 'house-visitor-files', 'maillog-enquiries', 'pictures-nobody', 'security-config-mode', 'security-htaccess', 'security-hsts', 'security-old-logins',
		'vault', 'vault-unsent', 'vault-partly', 'vault-maybe', 'vault-unknown', 'vault-uncovered', 'vault-past', 'vault-old', 'email-way', 'watch-known', '$name', 'rights-open', 'used-css',
		// 1.4.1: numbers. The title of a fix is one of ours. RocketCDN and https: two or three sentences without anything in them.
		'content-404-page', 'content-idle', 'cache-gallery', 'cache-rocket-cdn', 'security-https-old', 'security-https-address', 'self::FIX', "\$line['fix']",
		'content-404-over', 'content-videos', 'forms-other-robots', 'settings-admin-email-waiting',
		// 1.6.0: numbers, days, names of plugins and hosting companies, and words of ours. The law check puts no name of a company into a title.
		'cache-others', 'backup-opens', "\$old['fix']", 'standard-rocket-look', 'standard', '$point', 'law-policy-language',
		// lane redirect: numbers and words of ours.
		'redirect-list', 'redirect-slug',
		'backup-account', // lane backup: numbers.
		'self::POINT', 'self::PARTS', // lane sells: words of ours, and a number.
		'updates-back', "return-' . \$id", // lane back: names of our standard plugins.
		'redirect-keys', "redirect-' . \$what", // lane 155
		// 1.5.0: three numbers added up.
		'files-core-extra',
		'php-memory', // lane memory: a number.
		'self::ID', // lane security-switch: names of security plugins out of its own list.
		'content-images-many', 'errors-sent-forms', // lane lost: a number.
		'errors-stopped', // lane round-dies: a number.
		'backup-account', // lane 156, from lane backup: numbers.
		'backup-room', // lane backup-standard: one of two sentences without anything in them.
		'updates-vault', // lane less-notices: two versions.
		'updates-slow', 'updates:holes', 'updates:switch', 'updates:alone', 'updates:off', "step:' . \$line['name']", // lane 157: names of plugins, versions, numbers.
		'backup-damaged', // lane whole: a number.
		'errors-timer-late', // lane at-once: a date.
		'backup-number', // lane true-points: names of storage out of our own list, and a number.
		'content-year', // lane copyright-year: only years, four digits each.
		'maintenance', 'suspect', 'security-suspect', // lane 170: a time, a title of ours, a date.
		'GuardNgin_Redirect_Auto::ID', // lane 156: one title has a number, the others nothing.
	);
	// Updates: name of the plugin and versions. Clean-up: names of plugins out of its own list, and numbers. The others only pass on a title that is in this list already.
	$parts  = array( "updates-hole-'", "updates-closed-'", "\$kind . ':'", '$key', '$id', 'string $id', '$s', 'GuardNgin_Way::state()', "\$i['id']", "\$item['id']", 'self::ID . $slug', 'GuardNgin_Clean_List::FIX', /* lane standard */ 'GuardNgin_Standard::FIX', "self::FIX . \$id . '-", '$fix', /* lane 156: names of plugins and themes, and days */ "self::ID . \$u['slug']", 'self::ID . self::GROUPS', "self::ID . 'redirection" );
	$titles = portal_titles( array_merge( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'includes/*.php' ) ) );
	$new    = array();
	foreach ( $titles as $one ) {
		$ok = in_array( $one[0], $fine, true ) || preg_match( "~^forms-(config|page|test|where)-' \\. \\$~", $one[0] );
		foreach ( $parts as $p ) {
			$ok = $ok || 0 === strpos( $one[0], $p );
		}
		foreach ( GuardNgin_Report::ONLY as $start ) {
			$ok = $ok || false !== strpos( $one[1], "'" . $start );
		}
		if ( ! $ok ) {
			$new[] = $one;
		}
	}
	// A new one? Can a name of a person, a page or a form be in it? Then GuardNgin_Report::title() needs a line. Otherwise add its id here.
	same( 'titles: all are known', array( array(), true ), array( $new, count( $titles ) > 60 ) );

	$T = 'GuardNgin_Report';
	$forms = 'Form "Say "x": hi"';
	foreach ( array(
		array( 'forms-test-3', $forms . ': the test failed (spam)', 'Contact form 3: the test failed (spam)' ),
		array( 'forms-test-3', $forms . ': says "sent", but WordPress sent no email', 'Contact form 3: says "sent", but WordPress sent no email' ),
		array( 'forms-page-3', $forms . ': its script is combined with others and may not start. Turn off "combine JavaScript"', 'Contact form 3: its script is combined with others and may not start. Turn off "combine JavaScript"' ),
		array( 'forms-where-3', $forms . ': GuardNgin does not know its page', 'Contact form 3: GuardNgin does not know its page' ), // lane pictures-late
		array( 'forms-page-3', $forms . ': the page answers 404', 'Contact form 3: the page answers 404' ),
		array( 'forms-page-3', $forms . ' is on the page, with its script', 'Contact form 3: look at it in wp-admin' ),
		array( 'forms-page-3', 'Form "x": Anna T...', 'Contact form 3: look at it in wp-admin' ),
		array( 'settings-address', 'Site address: https://secret.example.com', 'Site address' ),
		array( 'security-dropins', 'Loader files to check: db.php (unknown), object-cache.php (Redis, but that plugin is gone)', 'Loader files to check: db.php (unknown), object-cache.php (Redis, but that plugin is gone)' ),
		array( 'security-dropins', 'Loader files to check: advanced-cache.php (WP Optimize, but that plugin is off), object-cache.php (Redis, but GuardNgin cannot match it)', 'Loader files to check: advanced-cache.php (WP Optimize, but that plugin is off), object-cache.php (Redis, but GuardNgin cannot match it)' ),
		array( 'security-dropins', 'Loader files to check: anna.php (unknown)', 'Loader files to check' ),
		array( 'security-dropins', 'Loader files to check: db.php (unknown) of anna', 'Loader files to check' ),
		array( 'security-default-role', 'Role of new users: friend_of_anna', 'Role of new users' ),
		array( 'forms-whatsapp', 'WhatsApp button: 60123456789', 'WhatsApp button' ),
		array( 'x', 'File /var/www/x/y.php from 10.0.0.1, mail to a.b@example.com', 'File (path) from (IP), mail to (email)' ),
		array( 'updates-hole-plugin-x-2', 'Known security hole: X 2.26.16.5', 'Known security hole: X 2.26.16.5' ),
		array( 'updates-hole-plugin-x-2', 'Known security hole: Shop, call +60 12-345 6789 1.2.3', 'Known security hole: Shop, call (phone) 1.2.3' ),
		array( 'updates-closed-x', 'Closed on wordpress.org: Shop 0123456789', 'Closed on wordpress.org: Shop (phone)' ),
		array( 'backup-complete', 'Last complete backup: 2026-12-31 10:20', 'Last complete backup: 2026-12-31 10:20' ),
		array( 'files-uploads-rule', 'Uploads has a rule that stops PHP, but it misses addresses such as x.php/a', 'Uploads has a rule that stops PHP, but it misses addresses such as x.php/a' ),
		array( 'errors-debug-log', 'wp-content/debug.log exists: 12 KB', 'wp-content/debug.log exists: 12 KB' ),
		array( 'files-htaccess', 'uploads/.htaccess could not be put back after a test', 'uploads/.htaccess could not be put back after a test' ),
		array( 'x', 'File wp-content/debug.log/anna.txt', 'File (path)' ),
		array( 'x', 'File wp-content/uploads/secret/list.csv from 10.0.0.1', 'File (path) from (IP)' ),
		array( 'x', "\xff\xfe", 'A point without a title' ),
		array( 'x', str_repeat( 'é', 150 ), str_repeat( 'é', 100 ) ),
	) as $x ) {
		same( 'title: ' . $x[0] . ' ' . substr( $x[2], 0, 40 ), $x[2], $T::title( $x[0], $x[1] ) );
	}

	// Every id of ours is sent, a name of a person never.
	$code = implode( '', array_map( 'file_get_contents', array_merge( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'includes/*.php' ) ) ) );
	preg_match_all( "~(?:item|tip)\( '([a-z0-9-]+)'|Events::add\( '[a-z]+', '([a-z0-9-]+)'~", $code, $m );
	$ids = array_filter( array_unique( array_merge( $m[1], $m[2] ) ) );
	same( 'about: all ids of ours', array( array(), true ), array( array_values( array_filter( $ids, static function ( $id ) use ( $T ) {
		return $id !== $T::about( 'problem', $id ) && ! in_array( $id, array( 'forms-other-', 'redirect-', /* lane back: only the beginning */ 'return-' ), true );
	} ) ), count( $ids ) > 60 ) );
	foreach ( array( array( 'login', 'security-anna', '' ), array( 'user', 'anna', '' ), array( 'user', 'known-admin', 'known-admin' ), array( 'guard', 'anna', '' ), array( 'update', 'core:', 'wordpress' ), array( 'update', 'theme:my-theme', 'my-theme' ), array( 'update', 'plugin:hello.php', 'hello' ), array( 'login', 'plugin:anna/x.php', '' ), array( 'solved', 'forms-other-anna', '' ), array( 'guard', 'ignored-back', 'ignored-back' ), array( 'guard', 'ignored-gone', 'ignored-gone' ), array( 'guard', 'others', 'others' ) ) as $x ) {
		same( "about: $x[0] $x[1]", $x[2], $T::about( $x[0], $x[1] ) );
	}
} );

group( 'portal: when was a group looked at', static function () {
	$t    = 'GuardNgin_Tools';
	$R    = 'GuardNgin_Runner';
	$now  = time();
	$day  = DAY_IN_SECONDS;
	$time = static function ( $r ) use ( $R, $now ) {
		$GLOBALS['options'][ $R::RESULTS ] = array( 'files' => $r );
		GuardNgin_Portal::send();
		$at = array_column( Pretend::last()['body*']['modules'], 'time', 'id' )['files'];
		return null === $at ? null : $now - $at;
	};
	$one = static function ( $ago, $more = array() ) use ( $t, $now ) {
		return $t::item( 'files-core', 'ok', 'x' ) + array( 'time' => $now - $ago ) + $more;
	};
	portal_connected();
	$all = array( 'time' => $now - 2 * $day, 'version' => '1', 'seconds' => 1, 'items' => array( $one( 2 * $day ) ) );
	same( 'time: the whole group', 2 * $day, $time( $all ) );
	same( 'time: never', null, $time( array() ) );
	same( 'time: the small round of a day', 500, $time( array( 'part' => $now - 500 ) + $all ) );
	same( 'time: one point was looked at alone', 300, $time( array( 'items' => array( $one( 300 ) ) ) + $all ) );
	same( 'time: could not look, marked as repaired: that is no look', 2 * $day, $time( array( 'items' => array( $one( 300, array( 'unknown' => 'try' ) ) ) ) + $all ) );
	same( 'time: the whole group is too old, and one point does not help', 9 * $day, $time( array( 'time' => $now - 9 * $day, 'part' => $now - 500, 'items' => array( $one( 300 ) ) ) + $all ) );
	same( 'time: only a part of it ever ran', null, $time( array( 'some' => 1 ) + $all ) );
	same( 'time: not in the future', true, $time( array( 'time' => $now + 5000 ) + $all ) <= 0 );

	// The runner says itself when there is only a part.
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	portal_first( $R, 'files:open_files' );
	same( 'some: a first part alone', array( 1, null ), array( get_option( $R::RESULTS )['files']['some'], array_column( portal_report()['modules'], 'time', 'id' )['files'] ) );
	$R::run( 'files:open_files' );
	same( 'some: also after the second one', 1, get_option( $R::RESULTS )['files']['some'] );
	$R::run( 'backup' );
	same( 'some: not after a whole one', array( false, true ), array( isset( get_option( $R::RESULTS )['backup']['some'] ), array_column( portal_report()['modules'], 'time', 'id' )['backup'] >= $now ) );
} );

group( 'portal: who solves a point', static function () {
	$t = 'GuardNgin_Tools';
	portal_connected();
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array(
		'email' => array( 'time' => time(), 'version' => '1', 'seconds' => 1, 'items' => array( $t::item( 'email-spf', 'ask', 'No SPF' ) + array( 'who' => 'team' ), $t::item( 'email-dkim', 'ask', 'No DKIM' ) + array( 'who' => 'anna' ) ) ),
		'files' => array( 'time' => time(), 'version' => '1', 'seconds' => 1, 'items' => array( $t::item( 'files-uploads-php', 'ask', 'PHP files in uploads: 1' ) + array( 'who' => 'team' ) ) ),
	);
	$r = array_column( portal_report()['points'], null, 'id' );
	same( 'who: work for our team is told, with its group as before', array( 'team', 'todo', 'ask', 'dns', 'team', 'urgent' ), array( $r['email-spf']['who'], $r['email-spf']['level'], $r['email-spf']['status'], $r['email-spf']['where'], $r['files-uploads-php']['who'], $r['files-uploads-php']['level'] ) );
	same( 'who: only the three words', false, isset( $r['email-dkim']['who'] ) && ! in_array( $r['email-dkim']['who'], GuardNgin_Report::WHO, true ) );
} );

group( 'portal: names of points', static function () {
	$T = 'GuardNgin_Report';
	$long = str_repeat( 'long-', 15 );
	same( 'id: as it is', array( 'files-uploads-php', str_repeat( 'a', 90 ) ), array( $T::id( 'files-uploads-php' ), $T::id( str_repeat( 'a', 90 ) ) ) );
	same( 'id: not longer than 90, and two stay two', array( 90, true, 1 ), array( strlen( $T::id( $long . $long ) ), $T::id( $long . $long ) !== $T::id( $long . $long . 'x' ), preg_match( '~^[a-z0-9._-]{1,90}$~D', $T::id( "Ü b/$long" ) ) ) );
	portal_connected();
	$id = 'updates-hole-plugin-' . $long;
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'updates' => array( 'time' => time(), 'version' => '1', 'seconds' => 1, 'items' => array( GuardNgin_Tools::item( $id, 'ask', 'Known security hole: X 1.0' ) ) ) );
	$open = portal_report()['points'][0]['id'];
	GuardNgin_Settings::save( array( 'ignored' => array( $id ) ) );
	GuardNgin_Events::add( 'guard', 'watch-repaired', 'info', 'A sign of a break-in was marked as repaired', array( 'point' => $id ) );
	GuardNgin_Events::add( 'problem', $id, 'urgent', 'Known security hole: X 1.0' );
	$r = portal_report();
	same( 'id: the same name everywhere', array( 90, array( $open ), array( $open ), array( $open ) ), array( strlen( $open ), array_column( $r['ignored_points'], 'id' ), array_column( $r['events'], 'point' ), array_values( preg_grep( '~^updates-~', array_column( $r['events'], 'about' ) ) ) ) );
} );

group( 'portal: a copy, a move, a backup', static function () {
	$P = 'GuardNgin_Portal';
	portal_connected();
	$GLOBALS['options']['home'] = 'https://staging.example.com';
	same( 'copy: sends nothing', array( 0, array() ), array( $P::send(), Pretend::$got ) );
	$GLOBALS['options'][ GuardNgin_Events::OPTION ] = array();
	same( 'copy: says it, and has the field', array( 1, 1, 1 ), array( substr_count( $P::box(), 'Connect again: this website was connected as example.com' ), substr_count( $P::box(), 'name="code"' ), substr_count( $P::box(), 'gets no reports' ) ) );
	same( 'copy: looks again in the next night, not every minute', true, portal_next() > 60 );
	$P::deactivate();
	same( 'copy: switched off, still silent', array( array(), null ), array( Pretend::$got, portal_next() ) );
	$GLOBALS['options']['home'] = 'https://www.example.com/';
	same( 'copy: the right address again', array( 200, 'https://www.example.com' ), array( $P::send(), Pretend::last()['body*']['address'] ) );

	// Connected as the copy: another website for the portal, which must get all events. The same website again: only the new ones.
	$mark = time() - 50;
	portal_state( array( 'event' => $mark ) );
	$P::connect( PORTAL_CODE );
	same( 'copy: the same website goes on', $mark, portal_state()['event'] );
	$GLOBALS['options']['home'] = 'https://staging.example.com';
	$P::connect( PORTAL_CODE );
	same( 'copy: another website begins again', array( 0, 'staging.example.com' ), array( portal_state()['event'], portal_key()['name'] ) );

	// A backup brings one row back and not the other.
	portal_connected();
	portal_state( array( 'id' => str_repeat( 'c', 32 ), 'sent' => time() + 500 ) );
	same( 'backup: the state of another key does not count', array( 200, portal_key()['id'] ), array( $P::send(), portal_state()['id'] ) );
	unset( $GLOBALS['options'][ $P::OPTION ] );
	same( 'backup: the state is gone', array( 200, portal_key()['id'], 200 ), array( $P::send(), portal_state()['id'], portal_state()['code'] ) );
	$GLOBALS['wpdb']->rows = array();
	Pretend::$got          = array();
	same( 'backup: from before the connection', array( 0, array(), false, null ), array( $P::send(), Pretend::$got, get_option( $P::OPTION ), portal_next() ) );
	foreach ( array( 'x', '{"id":"x"}', '{"id":"x","name":"example.com","since":1,"private":"AAAA"}', '5' ) as $broken ) {
		$GLOBALS['wpdb']->rows = array( $P::KEY => $broken );
		same( "backup: broken row $broken", array( null, 0, '' ), array( $P::status(), $P::send(), $P::answer( str_repeat( 'a', 32 ) ) ) );
	}
} );

group( 'portal: clock', static function () {
	$P = 'GuardNgin_Portal';
	$E = 'GuardNgin_Events';
	portal_connected();
	portal_state( array( 'sent' => time() + 30 ) );
	$P::send();
	same( 'clock: every report is newer than the last one', true, Pretend::last()['body*']['sent'] === portal_state()['sent'] && Pretend::last()['body*']['sent'] > time() + 29 );
	portal_state( array( 'sent' => time() + DAY_IN_SECONDS ) );
	$P::send();
	same( 'clock: but never far away from the clock', true, abs( Pretend::last()['body*']['sent'] - time() ) < 3 );

	// An event from the time when the clock was a week ahead must not hide the ones after it.
	portal_connected();
	$GLOBALS['options'][ $E::OPTION ][] = array( 'time' => time() + WEEK_IN_SECONDS, 'type' => 'user', 'id' => 'watch-admin-new', 'status' => 'urgent', 'title' => 'From next week', 'user' => '', 'data' => array() );
	$P::send();
	same( 'clock: it waits and is counted', array( 0, 1, true ), array( substr_count( Pretend::last()['body'], 'From next week' ), Pretend::last()['body*']['events_left'], portal_state()['event'] <= time() ) );
	same( 'clock: and does not make a report every minute', true, portal_next() > 60 );
	$E::add( 'guard', 'x', 'info', 'After that' );
	$P::send();
	same( 'clock: the next event arrives', 1, substr_count( Pretend::last()['body'], 'After that' ) );

	// The portal says that the clock is wrong: in one hour again, with the events of these days once more.
	Pretend::$code = 422;
	portal_state( array( 'event' => time() ) );
	$P::send();
	same( 'clock: events of these days once more', true, portal_state()['event'] <= time() - 2 * DAY_IN_SECONDS );
	same( 'clock: tried again in one hour, and seen', array( true, 1 ), array( portal_next() >= 60 && portal_next() <= 70, substr_count( $P::box(), 'The clock of this server is wrong' ) ) );

	// Planned for next month by a wrong clock.
	Pretend::$code         = 200;
	$GLOBALS['stub_admin'] = true;
	$GLOBALS['cron'][ $P::HOOK ] = time() + 30 * DAY_IN_SECONDS;
	$P::keep();
	same( 'clock: a timer in next month is put right', 1, portal_next() );
	$GLOBALS['cron'][ $P::HOOK ] = time() + 5 * HOUR_IN_SECONDS;
	$P::keep();
	same( 'clock: a normal one stays', 300, portal_next() );
	unset( $GLOBALS['cron'][ $P::HOOK ] );
	$GLOBALS['stub_admin'] = false;
	$P::keep();
	same( 'clock: not in the request of a visitor', null, portal_next() );
	portal_state( array( 'at' => time() + 30 * DAY_IN_SECONDS ) );
	$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator' );
	same( 'clock: a last try in the future does not stop an urgent report', true, portal_next() <= 1 );
} );

group( 'portal: when', static function () {
	$P = 'GuardNgin_Portal';
	$E = 'GuardNgin_Events';
	$R = 'GuardNgin_Runner';
	portal_site();
	$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator' );
	same( 'when: not connected, nothing is planned', null, portal_next() );
	portal_connected();
	$night = portal_next();
	same( 'when: the next one after the next night', true, $night > 3 * 60 && $night <= 28 * 60 );
	$E::add( 'login', 'x', 'info', 'Login' );
	same( 'when: a small event waits for the night', $night, portal_next() );
	portal_state( array( 'at' => time() - 300 ) );
	$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator' );
	same( 'when: an urgent one is sent now, by the timer and not here', array( 0, 'urgent', array() ), array( portal_next(), portal_state()['why'], Pretend::$got ) );
	do_action( 'shutdown' );
	same( 'when: the timer is started', 1, $GLOBALS['spawned'] );
	$P::run();
	same( 'when: with the reason', array( 'urgent', '', true ), array( Pretend::last()['body*']['reason'], portal_state()['why'], portal_next() > 60 ) );
	$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator' );
	same( 'when: at most one in a minute', 1, portal_next() );

	// WordPress has another hook for the first event of all.
	portal_connected();
	portal_state( array( 'at' => 0 ) );
	$GLOBALS['options'][ $E::OPTION ] = array( array( 'time' => time(), 'type' => 'user', 'id' => 'watch-admin-new', 'status' => 'urgent', 'title' => 'x', 'user' => '', 'data' => array() ) );
	do_action( 'add_option_' . $E::OPTION );
	same( 'when: the first event of all', 0, portal_next() );

	// The end of a round.
	foreach ( array( 'daily' => 'round', '' => 'button' ) as $kind => $why ) {
		portal_connected();
		portal_state( array( 'at' => 0 ) );
		$R::finish( $kind );
		same( "when: end of a round '$kind'", array( 0, $why ), array( portal_next(), portal_state()['why'] ) );
	}
	same( 'when: in the same option as History', $R::HISTORY, 'guardngin_history' );

	// Something urgent happens while a report is on its way.
	portal_connected();
	Pretend::$trick = static function () use ( $E ) {
		Pretend::$trick = null;
		$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator' );
	};
	$P::run();
	same( 'when: it goes with the next one, in a minute', array( 1, 'urgent' ), array( portal_next(), portal_state()['why'] ) );

	// Somebody disconnects while a report is on its way.
	portal_connected();
	Pretend::$trick = static function () use ( $P ) {
		Pretend::$trick = null;
		$P::disconnect();
	};
	$P::run();
	same( 'when: disconnected stays disconnected', array( false, array(), null ), array( get_option( $P::OPTION ), $GLOBALS['wpdb']->rows, portal_next() ) );
	$P::connect( PORTAL_CODE );
	same( 'when: (control) connected again', true, 0 === portal_next() );
} );

group( 'portal: when it does not answer', static function () {
	$P = 'GuardNgin_Portal';
	$E = 'GuardNgin_Events';
	portal_connected();
	$mark = portal_state()['event'];
	$E::add( 'user', 'watch-admin-new', 'urgent', 'Not lost' );
	Pretend::$code = 0;
	$wait          = array();
	for ( $i = 0; $i < 5; $i++ ) {
		$P::run();
		$wait[] = intdiv( portal_next(), 60 );
	}
	same( 'dead: 1, 2, 4 hours, not longer', array( 1, 2, 4, 4, 4 ), $wait );
	same( 'dead: no event about it, the old mark', array( $mark, 0 ), array( portal_state()['event'], substr_count( json_encode( array_slice( $E::all(), 0, 1 ) ), 'portal' ) ) );
	same( 'dead: one line, and no alarm on the first day', array( 1, 1 ), array( substr_count( $P::box(), 'does not answer' ), substr_count( $P::box(), 'Working well: ' ) ) );
	portal_state( array( 'sent' => time() - 2 * DAY_IN_SECONDS ) );
	same( 'dead: on the second day it is seen', 1, substr_count( $P::box(), 'gets no reports' ) );
	portal_state( array( 'at' => time() - 60 ) );
	$E::add( 'user', 'watch-admin-new', 'urgent', 'Again' );
	same( 'dead: not asked every minute', 9, portal_next() );
	portal_state( array( 'at' => time() - 3600 ) );
	GuardNgin_Runner::finish( 'daily' );
	Pretend::$code = 200;
	$P::run();
	same( 'dead: later everything arrives', array( 1, 0 ), array( substr_count( Pretend::last()['body'], 'Not lost' ), portal_state()['tries'] ) );

	foreach ( array( 409 => 1, 422 => 1, 429 => 1, 503 => 1, 302 => 1, 500 => 1 ) as $code => $hours ) {
		portal_connected();
		Pretend::$code = $code;
		$P::run();
		same( "answer $code: in one hour", $hours, intdiv( portal_next(), 60 ) );
	}
	foreach ( array( 400, 401, 403, 410 ) as $code ) {
		portal_connected();
		$night         = portal_next();
		$key           = portal_key();
		Pretend::$code = $code;
		$P::run();
		portal_state( array( 'at' => 0 ) );
		$E::add( 'user', 'watch-admin-new', 'urgent', 'New administrator' );
		same( "answer $code: only the next night, the key stays, and it is seen", array( $night, $key, 1 ), array( portal_next(), portal_key(), substr_count( $P::box(), 'gets no reports' ) ) );
		same( "answer $code: field for a new code", 400 === $code ? 0 : 1, substr_count( $P::box(), 'name="code"' ) );
		GuardNgin_Runner::finish( 'daily' );
		same( "answer $code: the round of the night tries it", 0, portal_next() );
		Pretend::$code = 200;
		$P::run();
		same( "answer $code: and then all is well again", array( 200, 1 ), array( portal_state()['code'], substr_count( $P::box(), 'Working well: ' ) ) );
	}

	// PHP stops in the middle of a report.
	portal_connected();
	Pretend::$trick = static function () {
		$GLOBALS['planned_then'] = portal_next();
		throw new Error( 'stopped' );
	};
	same( 'stopped: caught, planned before, and tried again', array( -1, 60, 1 ), array( $P::send(), $GLOBALS['planned_then'], intdiv( portal_next(), 60 ) ) );
} );

group( 'portal: a lot of events and a large report', static function () {
	$P = 'GuardNgin_Portal';
	$E = 'GuardNgin_Events';
	$many = static function ( $n, $time, $title = 'Event' ) use ( $E ) {
		$rows = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$rows[] = array( 'time' => is_int( $time ) ? $time : $time( $i ), 'type' => 'update', 'id' => 'plugin:shop/shop.php', 'status' => 'info', 'title' => "$title $i", 'user' => '', 'data' => array() );
		}
		$GLOBALS['options'][ $E::OPTION ] = $rows;
	};
	$start = time() - 5000;
	portal_connected();
	portal_state( array( 'event' => 0 ) );
	$many( 700, static function ( $i ) use ( $start ) {
		return $start + $i;
	} );
	$seen = array();
	$left = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$P::run();
		$r    = Pretend::last()['body*'];
		$left[] = $r['events_left'];
		$seen = array_merge( $seen, array_column( $r['events'], 'title' ) );
	}
	same( 'many: 300 at most, the rest is counted', array( 401, 102, 0 ), array( $left[0] + 1, $left[1] + 1, $left[2] ) );
	same( 'many: every one arrives', 700, count( array_unique( $seen ) ) );
	same( 'many: the oldest first', 'Event 0', $seen[0] );

	// More in one second than fit in a report: it must go on.
	portal_connected();
	portal_state( array( 'event' => 0 ) );
	$many( 500, $start );
	$P::run();
	same( 'many: one second does not hold it up', array( 300, 200, $start + 1 ), array( count( Pretend::last()['body*']['events'] ), Pretend::last()['body*']['events_left'], portal_state()['event'] ) );
	$P::run();
	same( 'many: and it ends', array( 0, true ), array( Pretend::last()['body*']['events_left'], portal_next() > 60 ) );

	// Too large for the portal.
	portal_connected();
	portal_state( array( 'event' => 0 ) );
	$many( 300, $start );
	Pretend::$code = 413;
	$P::run();
	same( 'large: the half, soon', array( 150, 1, 0 ), array( portal_state()['most'], portal_next(), portal_state()['event'] ) );
	Pretend::$code = 200;
	$P::run();
	same( 'large: 150 events', 150, count( Pretend::last()['body*']['events'] ) );

	// Never larger than the contract, with long names in the largest website.
	portal_connected();
	portal_state( array( 'event' => 0 ) );
	$many( 300, $start, str_repeat( '测', 60 ) );
	for ( $i = 0; $i < 450; $i++ ) {
		$GLOBALS['plugins'][ str_repeat( 'long-', 18 ) . "$i/x.php" ] = array( 'Name' => str_repeat( '测', 33 ), 'Version' => str_repeat( '1', 40 ) );
	}
	$P::run();
	$r = Pretend::last();
	same( 'large: it fits, and says what is not in it', array( true, 1, true, true ), array( strlen( $r['body'] ) <= 262144, count( array_unique( array_map( 'count', array( $r['body*']['software'] ) ) ) ), count( $r['body*']['software'] ) <= 400, $r['body*']['left_out'] >= 53 ) );
	same( 'large: rows and what is left out are all of them', 453, count( $r['body*']['software'] ) + $r['body*']['left_out'] );
	same( 'large: active ones are not cut off', 'guardngin', $r['body*']['software'][2]['slug'] === 'guardngin' ? 'guardngin' : implode( ' ', array_slice( array_column( $r['body*']['software'], 'slug' ), 0, 3 ) ) );

	// Now it would be too large: quotation marks need two bytes each. First fewer events, then fewer plugins, never the points.
	$items = array();
	for ( $i = 0; $i < 320; $i++ ) {
		$items[] = GuardNgin_Tools::item( "security-x-$i", 'ask', str_repeat( '"', 190 ) . $i );
	}
	$items[] = GuardNgin_Tools::item( 'security-hidden-admin', 'ask', 'Hidden administrator' );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'security' => array( 'time' => $start, 'seconds' => 1, 'items' => $items ) );
	portal_state( array( 'event' => 0 ) );
	$many( 300, $start, str_repeat( '"', 180 ) );
	$P::run();
	$r    = Pretend::last();
	$body = $r['body*'];
	same( 'large: made smaller', array( true, true, true ), array( strlen( $r['body'] ) <= 262144, count( $body['events'] ) < 300, count( $body['software'] ) < 400 ) );
	same( 'large: nothing disappears without being counted', array( 300, 453 + 321 ), array( count( $body['events'] ) + $body['events_left'], count( $body['software'] ) + count( $body['points'] ) + $body['left_out'] ) );
	same( 'large: the urgent point is the first', array( 300, 'security-hidden-admin' ), array( count( $body['points'] ), $body['points'][0]['id'] ) );
	same( 'large: the rest of the events soon', 1, portal_next() );
} );

group( 'portal: visitors, disconnect, uninstall', static function () {
	$P = 'GuardNgin_Portal';
	portal_connected();
	$asked   = $GLOBALS['wpdb']->asked;
	$queries = count( $GLOBALS['wpdb']->queries );
	$GLOBALS['hooks'] = array();
	$P::init();
	do_action( 'init' );
	same( 'visitor: no query, no request', array( 0, 0, array() ), array( $GLOBALS['wpdb']->asked - $asked, count( $GLOBALS['wpdb']->queries ) - $queries, Pretend::$got ) );
	same( 'visitor: the form of the dashboard is not open to visitors', false, isset( $GLOBALS['hooks']['admin_post_guardngin_portal'] ) || isset( $GLOBALS['hooks']['admin_post_nopriv_guardngin_portal'] ) );

	$P::deactivate();
	same( 'off: a last report says so', array( 'off', null ), array( Pretend::last()['body*']['reason'], portal_next() ) );
	// WordPress calls these two in this order, and the first one puts the hooks of GuardNgin to rest.
	portal_connected();
	$text = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	same( 'off: the order', true, strpos( $text, "array( 'GuardNgin_Schedule', 'deactivate' ) );" ) < strpos( $text, "array( 'GuardNgin_Portal', 'deactivate' ) );" ) );
	GuardNgin_Quiet::over( true );
	$P::deactivate();
	GuardNgin_Quiet::over( false );
	same( 'off: the last report also goes out then', array( 1, 'off', null ), array( count( Pretend::$got ), Pretend::last()['body*']['reason'], portal_next() ) );
	portal_connected();
	$P::disconnect();
	same( 'disconnect: says so, and forgets the key', array( 'off', array(), false, null ), array( Pretend::last()['body*']['reason'], $GLOBALS['wpdb']->rows, get_option( $P::OPTION ), portal_next() ) );
	portal_connected();
	Pretend::$code = 0;
	$P::disconnect();
	same( 'disconnect: also with a dead portal', array( array(), false ), array( $GLOBALS['wpdb']->rows, get_option( $P::OPTION ) ) );

	$text = file_get_contents( GUARDNGIN_DIR . 'uninstall.php' );
	same( 'uninstall: both options and the timer', array( 1, 1 ), array( preg_match( "~'portal', 'portal_key' \\)~", $text ), substr_count( $text, "'" . $P::HOOK . "'" ) ) );
	same( 'uninstall: these are the names', array( 'guardngin_portal', 'guardngin_portal_key' ), array( $P::OPTION, $P::KEY ) );
} );

group( 'portal: the buttons', static function () {
	$P = 'GuardNgin_Portal';
	// Each of these stubs ends the request, as in WordPress.
	foreach ( array(
		'wp_die'              => 'throw new Exception( "die" );',
		'check_admin_referer' => 'if ( empty( $GLOBALS["nonce_ok"] ) ) { throw new Exception( "nonce" ); }',
		'wp_safe_redirect'    => '$all = func_get_args(); throw new Exception( $all[0] );',
	) as $name => $code ) {
		if ( ! function_exists( $name ) ) {
			eval( 'function ' . $name . '() { ' . $code . ' }' ); // phpcs:ignore Squiz.PHP.Eval -- a stub.
		}
	}
	$click = static function ( $post, $caps, $nonce ) use ( $P ) {
		$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => $caps );
		$GLOBALS['nonce_ok']  = $nonce;
		$_POST                = $post;
		try {
			$P::click();
		} catch ( Exception $e ) {
			$_POST = array();
			// Another test has this stub too, with its own word.
			return preg_replace( array( '~^.*gn_portal=~', '~^died 403 .*$~' ), array( '', 'die' ), $e->getMessage() );
		}
	};
	portal_site();
	same( 'button: a person without the right', array( 'die', array() ), array( $click( array( 'code' => PORTAL_CODE ), array( 'edit_posts' ), true ), Pretend::$got ) );
	same( 'button: a request that another website started', array( 'nonce', array() ), array( $click( array( 'code' => PORTAL_CODE ), array( 'manage_options' ), false ), Pretend::$got ) );
	same( 'button: connect sends the first report at once', array( 'connected', 2 ), array( $click( array( 'code' => PORTAL_CODE ), array( 'manage_options' ), true ), count( Pretend::$got ) ) );
	same( 'button: disconnect', array( 'disconnected', array() ), array( $click( array( 'do' => 'disconnect' ), array( 'manage_options' ), true ), $GLOBALS['wpdb']->rows ) );
} );

unset( $GLOBALS['portal'] );
$GLOBALS['wpdb'] = $portal_db;
