<?php
/**
 * Tests of the settings of All-In-One Security that fit only while something is true: nobody can register, nobody comments, there are no
 * posts. And of what the login page says while it is locked.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'standard-aios' ) as $gn_file ) {
	require_once $gn_file;
}

require_once GUARDNGIN_DIR . 'includes/class-guardngin-login-note.php';

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID;
		public function __construct( $id ) {
			$this->ID = $id;
		}
	}
}
if ( ! class_exists( 'AIOWPSecurity_Utility_IP' ) ) {
	class AIOWPSecurity_Utility_IP {
		public static function get_user_ip_address() {
			return $GLOBALS['sco_ip'];
		}
	}
}
/** The database with the locks that run now: address => until when. */
class Sco_Db extends Sai_Db {
	public function get_var( $q ) {
		if ( ! is_array( $q ) || false === strpos( $q[0], 'MAX(`released`)' ) ) {
			return parent::get_var( $q );
		}
		$this->last_error = null === $GLOBALS['sco_until'] ? 'no such table' : '';
		$until            = $GLOBALS['sco_until'][ $q[1][0] ] ?? 0;
		return $until > time() ? (string) $until : null;
	}
}

const SCO_LISTS = array( 'lockdown_enable_whitelisting', 'enable_blacklisting' );

/** A request begins: the hooks of every request are there. */
function sco_hooks() {
	$GLOBALS['hooks']                = array();
	GuardNgin_Standard_Timer::$told = false;
	GuardNgin_Standard_Timer::init();
}
/** A website where GuardNgin has set all it may. */
function sco_site( $own = array(), $agree = true ) {
	sai_site( $own, $agree );
	sco_hooks();
	sai_do();
}
/** What is on, of the settings that fit only for some time. */
function sco_on() {
	$all = array( 'registration' => 'enable_registration_page_captcha', 'password' => 'enable_lost_password_captcha', 'robots' => 'enable_spambot_detecting', 'feed' => 'disable_rss_and_atom_feeds' );
	$out = array_keys( array_filter( array_map( 'sai_is', $all ) ) );
	sai_fire( 'forbid_proxy_comments' ) && $out[] = 'proxies';
	return $out;
}
/** A night passes, and the timer does what it has to. */
function sco_night() {
	GuardNgin_Standard_Aios::every_night();
	sai_timer();
}
group( 'score: what GuardNgin switches on where nobody uses it', static function () {
	sco_site();
	same( 'all of them', array( 'registration', 'password', 'robots', 'feed', 'proxies' ), sco_on() );
	same( 'the small sum, which needs no keys', 'simple-math', sai_is( 'default_captcha' ) );
	same( 'comments of robots are marked, never thrown away', array( '1', null ), array( sai_is( 'spam_comments_should' ), sai_is( 'spambot_detect_usecookies' ) ) );
	same( 'the lists are on', array( '1', '1', true ), array( sai_is( SCO_LISTS[0] ), sai_is( SCO_LISTS[1] ), sai_fire( 'enable_blacklisting' ) ) );
	same( 'there is nothing to do for a person about them', array(), array_intersect( array_keys( sai_points() ), array( 'standard-aios', 'standard-aios-list', 'standard-aios-ended', 'standard-aios-waiting', 'standard-aios-approval' ) ) );
	sco_night();
	same( 'the next night changes nothing', array( 'registration', 'password', 'robots', 'feed', 'proxies' ), sco_on() );
	$all = GuardNgin_Standard_Aios::settings();
	foreach ( array( 'lockdown_enable_whitelisting', 'enable_blacklisting', 'fw_enable_blacklisting' ) as $name ) {
		same( "$name: the text says that it protects nothing more", 1, preg_match( '~^Only for the score of the plugin: .*change(?:s)? nothing\.$~', $all[ $name ]['why'] ) );
	}

	// A person decides where somebody else has set the plugin.
	sco_site( array( 'enable_login_lockdown' => '1' ), false );
	same( 'somebody else has set it: only the lists go on by themselves', array( array(), '1', '1' ), array( sco_on(), sai_is( SCO_LISTS[0] ), sai_is( SCO_LISTS[1] ) ) );
	same( 'the rest is a question', 1, preg_match( '~Comments of robots go to Spam: now off, the standard is on~', sai_point( 'standard-aios-list' )['detail'] ) );
	sai_do( 'standard-aios', 'Ana' );
	same( 'a click sets them', 5, count( sco_on() ) );
	$GLOBALS['sai_open'] = 1;
	sco_night();
	same( 'and after a click they end by themselves too', array( 'registration', 'password', 'feed' ), sco_on() );

	// Undo.
	sco_site();
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	sai_timer();
	same( 'Undo: all off', array( array(), null ), array( sco_on(), sai_is( 'default_captcha' ) ? 'on' : null ) );
	sai_do();
	same( 'GuardNgin does not switch them on again', array(), sco_on() );
} );

group( 'score: where they do not fit, they stay off', static function () {
	$is = static function ( $own, $set ) {
		sai_site( $own );
		$set();
		sco_hooks();
		sai_do();
		return sco_on();
	};
	$open = static function () {
		$GLOBALS['options']['users_can_register'] = '1';
	};
	same( 'the registration is open', array( 'robots', 'proxies' ), $is( array(), $open ) );
	same( 'a shop', array( 'robots', 'proxies' ), $is( array(), static function () {
		$GLOBALS['options']['active_plugins'][]           = 'woocommerce/woocommerce.php';
		$GLOBALS['options']['woocommerce_enable_reviews'] = 'no';
	} ) );
	same( 'a shop with reviews', array(), $is( array(), static function () {
		$GLOBALS['options']['active_plugins'][] = 'woocommerce/woocommerce.php';
	} ) );
	foreach ( array( 'ultimate-member/ultimate-member.php', 'paid-memberships-pro/paid-memberships-pro.php', 'sfwd-lms/sfwd_lms.php', 'give/give.php', 'nextend-facebook-connect/nextend-facebook-connect.php', 'ameliabooking/ameliabooking.php', 'bbpress/bbpress.php' ) as $file ) {
		same( "accounts with $file", array( 'robots', 'proxies' ), $is( array(), static function () use ( $file ) {
			$GLOBALS['options']['active_plugins'][] = $file;
		} ) );
	}
	same( 'plugins without accounts change nothing', 5, count( $is( array(), static function () {
		array_push( $GLOBALS['options']['active_plugins'], 'contact-form-7/wp-contact-form-7.php', 'wordpress-seo/wp-seo.php', 'updraftplus/updraftplus.php', 'wp-rocket/wp-rocket.php', 'classic-editor/classic-editor.php', 'hello.php', 'guardngin/guardngin.php' );
	} ) ) );
	same( 'somebody can write a comment', array( 'registration', 'password', 'feed' ), $is( array(), static function () {
		$GLOBALS['sai_open'] = 1;
	} ) );
	same( 'a reader has an account', array( 'registration', 'robots', 'feed', 'proxies' ), $is( array(), static function () {
		$GLOBALS['sai_readers'] = 1;
	} ) );
	same( 'there are posts', array( 'registration', 'password', 'robots', 'proxies' ), $is( array(), static function () {
		$GLOBALS['sai_posts'] = 1;
	} ) );
	same( 'the database gives no answer: nothing of that is known', array( 'registration' ), $is( array(), static function () {
		$GLOBALS['sai_open'] = $GLOBALS['sai_readers'] = $GLOBALS['sai_posts'] = null;
	} ) );
	same( 'another kind of CAPTCHA has keys of its own', array( 'robots', 'feed', 'proxies' ), $is( array( 'default_captcha' => 'cloudflare-turnstile' ), static function () {} ) );
	same( 'and it stays', 'cloudflare-turnstile', sai_is( 'default_captcha' ) );
	same( 'a CAPTCHA that is on without a kind would start now', array( array( 'robots', 'feed', 'proxies' ), 'none' ), array( $is( array( 'default_captcha' => 'none', 'enable_comment_captcha' => '1' ), static function () {} ), sai_is( 'default_captcha' ) ) );
	same( 'somebody uses the sum already', array( 5, 'simple-math' ), array( count( $is( array( 'default_captcha' => 'simple-math', 'enable_login_captcha' => '1' ), static function () {} ) ), sai_is( 'default_captcha' ) ) );

	// A list with something in it, and its switch is off.
	sco_site( array( 'lockdown_allowed_ip_addresses' => '198.51.100.9', 'banned_user_agents' => 'Somebot' ) );
	same( 'a list that somebody has filled and switched off stays off', array( null, null, null ), array( sai_is( SCO_LISTS[0] ), sai_is( SCO_LISTS[1] ), sai_fire( 'enable_blacklisting' ) ) );

	// A proxy: the plugin refuses every comment with such a header, also when the server has put the address right.
	$proxy = static function ( $server, $manager = true ) {
		sai_site( array(), true, false );
		sai_visit( $server, $manager );
		sai_do();
		return in_array( 'proxies', sco_on(), true );
	};
	same( 'nobody has looked yet: not known', false, $proxy( array() ) );
	same( 'a person who only writes does not prove it', false, $proxy( array( 'REMOTE_ADDR' => '198.51.100.7' ), false ) );
	same( 'no header', true, $proxy( array( 'REMOTE_ADDR' => '198.51.100.7' ) ) );
	same( 'the address is right, and the header is there', false, $proxy( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7' ) ) );
	same( 'the same with another header', false, $proxy( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_VIA' => '1.1 varnish' ) ) );
} );

group( 'score: they end by themselves', static function () {
	sco_site();
	$GLOBALS['sai_open'] = 1;
	sco_night();
	same( 'somebody can write a comment now', array( 'registration', 'password', 'feed' ), sco_on() );
	$log = GuardNgin_Fixes::log();
	same( 'a line in History', array( 'standard-aios-ended', true, 'automatic' ), array( end( $log )['fix'], end( $log )['ok'], end( $log )['by'] ) );
	same( 'nothing is left to do', false, isset( sai_points()['standard-aios-ended'] ) );
	GuardNgin_Fixes::undo( end( $log )['key'] );
	sai_timer();
	sco_night();
	same( 'Undo: a person wants them on, and then they stay', 5, count( sco_on() ) );

	sco_site();
	$GLOBALS['sai_posts'] = 1;
	sco_night();
	same( 'the first post', array( 'registration', 'password', 'robots', 'proxies' ), sco_on() );
	$GLOBALS['sai_posts'] = 0;
	sco_night();
	sai_do();
	same( 'the post is gone again', 5, count( sco_on() ) );

	sco_site();
	$GLOBALS['sai_readers'] = 1;
	sco_night();
	same( 'a reader has an account: no sum for a lost password', array( array( 'registration', 'robots', 'feed', 'proxies' ), 'simple-math' ), array( sco_on(), sai_is( 'default_captcha' ) ) );

	sco_site();
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_VIA' => '1.1 varnish' ) );
	sco_night();
	same( 'a proxy comes', array( 'registration', 'password', 'robots', 'feed' ), sco_on() );

	sco_site();
	update_option( 'active_plugins', array_merge( get_option( 'active_plugins' ), array( 'woocommerce/woocommerce.php' ) ) );
	sai_timer();
	same( 'a shop with reviews: all, and no kind of CAPTCHA stays behind', array( array(), 'none' ), array( sco_on(), sai_is( 'default_captcha' ) ) );

	sco_site();
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_login_captcha'] = '1';
	update_option( 'active_plugins', array_merge( get_option( 'active_plugins' ), array( 'woocommerce/woocommerce.php' ) ) );
	sai_timer();
	same( 'somebody uses the sum for the login: it stays', array( array(), 'simple-math' ), array( sco_on(), sai_is( 'default_captcha' ) ) );

	sco_site( array( 'enable_spambot_detecting' => '1', 'disable_rss_and_atom_feeds' => '1' ) );
	$GLOBALS['sai_open'] = $GLOBALS['sai_posts'] = 1;
	sco_night();
	same( 'what somebody else has switched on stays', array( 'registration', 'password', 'robots', 'feed' ), sco_on() );

	sco_site();
	$GLOBALS['sai_open'] = null;
	sco_night();
	same( 'no answer is no reason', 5, count( sco_on() ) );
} );

group( 'score: no comment of a person is refused or lands in Spam: both switches are only for closed comments', static function () {
	// Both of them, or none. Anything else is a fault, and shows as a text.
	$on   = static function () {
		$is = array( (bool) sai_fire( 'forbid_proxy_comments' ), (bool) sai_is( 'enable_spambot_detecting' ) );
		return $is[0] === $is[1] ? $is[0] : wp_json_encode( $is );
	};
	$post = static function ( $status ) {
		do_action( 'save_post', 7, (object) array( 'ID' => 7, 'post_status' => 'publish', 'comment_status' => $status ), true );
	};
	$site = static function ( $set ) {
		sai_site();
		$set();
		sco_hooks();
		sai_do();
	};

	// Where it goes on.
	$site( static function () {
		$GLOBALS['options']['default_comment_status'] = 'closed';
	} );
	same( 'closed everywhere', true, $on() );
	same( 'drafts do not count, and a page that visitors can open does', 1, preg_match( "~comment_status = 'open' AND post_status NOT IN \('draft','auto-draft','pending','trash'\) AND post_type IN \('post','page','attachment'\)$~", $GLOBALS['sai_asked'] ) );
	$site( static function () {
		$GLOBALS['options']['wp_attachment_pages_enabled'] = '0';
	} );
	same( 'pictures have no pages of their own: they do not count', array( true, 1 ), array( $on(), preg_match( "~IN \('post','page'\)$~", $GLOBALS['sai_asked'] ) ) );
	$site( static function () {
		$GLOBALS['options']['default_comment_status'] = 'open';
	} );
	same( 'open for new posts', false, $on() );
	$site( static function () {
		$GLOBALS['sai_open'] = 1;
	} );
	same( 'one old post has them open, although nobody has ever commented', false, $on() );
	$site( static function () {
		$GLOBALS['sai_open'] = null;
	} );
	same( 'the database does not say it', false, $on() );

	// It goes off as soon as somebody opens them: no night, only the timer that runs at once.
	$left = array( 'registration', 'password', 'feed' );
	sco_site();
	update_option( 'default_comment_status', 'open' );
	sai_timer();
	same( 'opened for new posts, and only these two go off', $left, sco_on() );
	$log = GuardNgin_Fixes::log();
	same( 'a line in History', array( 'standard-aios-ended', true, 'automatic' ), array( end( $log )['fix'], end( $log )['ok'], end( $log )['by'] ) );
	same( 'and nothing is left to do', false, isset( sai_points()['standard-aios-ended'] ) );
	$GLOBALS['options']['default_comment_status'] = 'closed';
	sco_hooks();
	sai_do();
	same( 'closed again: on again', true, $on() );
	// join 160: it did not work. Real comments cannot wait for days.
	$T    = GuardNgin_Standard_Timer::OPEN;
	$fail = static function () use ( $T ) {
		unset( $GLOBALS['cron'][ $T ] );
		GuardNgin_Fixes::log() && update_option( GuardNgin_Fixes::LOG, array() );
		update_option( GuardNgin_Fixes::OFF, array( 'standard-aios-ended' => array( 'why' => 'failed', 'time' => time(), 'message' => 'x', 'until' => time() + WEEK_IN_SECONDS ) ) );
		GuardNgin_Standard_Timer::soon( 'aios' );
		unset( $GLOBALS['cron'][ $T ] );
		GuardNgin_Standard_Timer::go_on();
		return isset( $GLOBALS['cron'][ $T ] ) ? $GLOBALS['cron'][ $T ] - time() : 0;
	};
	$GLOBALS['sai_open'] = 1;
	$in                  = $fail();
	same( 'it failed: not at once, and within the hour', array( true, true ), array( $in > 2000 && $in <= 2700, $on() ) );
	$off = get_option( GuardNgin_Fixes::OFF );
	$off['standard-aios-ended']['time'] -= HOUR_IN_SECONDS;
	update_option( GuardNgin_Fixes::OFF, $off );
	sai_timer();
	same( 'the next try does it', false, $on() );
	$GLOBALS['sai_open'] = 0;
	sai_do();
	same( 'on once more', true, $on() );
	$GLOBALS['sai_open'] = 1;
	$fail();
	update_option( GuardNgin_Fixes::LOG, array_fill( 0, 6, array( 'fix' => 'standard-aios-ended', 'ok' => false, 'undone' => 0, 'time' => time(), 'key' => 'k', 'by' => 'automatic', 'message' => 'x' ) ) );
	GuardNgin_Standard_Timer::soon( 'aios' );
	unset( $GLOBALS['cron'][ $T ] );
	GuardNgin_Standard_Timer::go_on();
	same( 'six tries in a day are enough', array( false, true ), array( isset( $GLOBALS['cron'][ $T ] ), $on() ) );
	delete_option( GuardNgin_Fixes::OFF );
	delete_option( GuardNgin_Fixes::LOG );
	$GLOBALS['sai_open'] = 0;
	$GLOBALS['sai_open'] = 1;
	$post( 'open' );
	sai_timer();
	same( 'opened on one page: off, also the second time', false, $on() );

	sco_site();
	$post( 'closed' );
	same( 'a page without comments is saved: nothing to look at', array(), $GLOBALS['cron'] );
	$post( 'open' );
	$GLOBALS['cron'] = array();
	$post( 'open' );
	same( 'an import of many posts: said once in a request', array(), $GLOBALS['cron'] );

	sco_site();
	$GLOBALS['options']['active_plugins'][]           = 'woocommerce/woocommerce.php';
	$GLOBALS['options']['woocommerce_enable_reviews'] = 'no';
	sco_hooks();
	sai_timer();
	same( 'a shop without reviews', true, $on() );
	update_option( 'woocommerce_enable_reviews', 'yes' );
	sai_timer();
	same( 'its reviews are switched on', false, $on() );
	sai_site();
	$GLOBALS['options']['users_can_register'] = '1';
	sco_hooks();
	sai_do();
	same( 'the registration is open', array( 'robots', 'proxies' ), sco_on() );
	update_option( 'active_plugins', array_merge( get_option( 'active_plugins' ), array( 'woocommerce/woocommerce.php' ) ) );
	sai_timer();
	same( 'a shop with reviews comes: the same', array(), sco_on() );

	// Behind a proxy only one of the two is on.
	sai_site( array(), true, false );
	sai_visit( array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_VIA' => '1.1 varnish' ) );
	sai_do();
	sco_hooks();
	same( 'behind a proxy', array( false, '1' ), array( (bool) sai_fire( 'forbid_proxy_comments' ), sai_is( 'enable_spambot_detecting' ) ) );
	update_option( 'default_comment_status', 'open' );
	sai_timer();
	same( 'that one goes off at once, too', false, $on() );

	sco_site();
	$GLOBALS['sai_open'] = 1;
	same( 'opened in the database: nobody has said it', array(), $GLOBALS['cron'] );
	sco_night();
	same( 'then the next night', $left, sco_on() );

	// The one of a person.
	sai_site( array(), false );
	sai_fire( 'forbid_proxy_comments', true );
	$GLOBALS['options']['aio_wp_security_configs']['aiowps_enable_spambot_detecting'] = '1';
	sco_hooks();
	$GLOBALS['cron'] = array();
	update_option( 'default_comment_status', 'open' );
	same( 'a person has switched them on: nothing to look at', array(), $GLOBALS['cron'] );
	sco_night();
	same( 'and they stay', true, $on() );
} );

group( 'score: values that our team has set with the script', static function () {
	$gate = 'enable_manual_registration_approval';
	$all  = array( $gate => '1', 'enable_spambot_detecting' => '1', 'disable_rss_and_atom_feeds' => '1' );
	sai_site( $all, false );
	update_option( GuardNgin_Standard::HAND, array( 'aios' => array( 'disable_rss_and_atom_feeds' => '' ) + $all ) );
	sco_hooks();
	GuardNgin_Standard::points( 'aios' );
	same( 'the note is taken over once', false, get_option( GuardNgin_Standard::HAND ) );
	same( 'a value that is another one by now is not', array( $gate, 'enable_spambot_detecting' ), array_keys( GuardNgin_Standard::state( 'aios' )['own'] ) );
	same( 'and GuardNgin may not set more by itself than before', 0, GuardNgin_Standard::state( 'aios' )['agreed'] );
	$GLOBALS['sai_open'] = $GLOBALS['sai_posts'] = 1;
	sco_night();
	same( 'so they end by themselves, and the one of a person stays', array( 'feed' ), sco_on() );
	update_option( 'users_can_register', '1' );
	sai_timer();
	sco_night();
	same( 'the approval is left alone, and a person is asked', array( '1', 'ask' ), array( sai_is( $gate ), sai_point( 'standard-aios-approval' )['status'] ) );
} );

group( 'score: a list that a person switches off stays off, from the first time on', static function () {
	foreach ( array( true, false ) as $agree ) {
		foreach ( array( 'lockdown_enable_whitelisting' => '', 'enable_blacklisting' => 'enable_blacklisting' ) as $name => $file ) {
			sco_site( array(), $agree );
			GuardNgin_Standard::points( 'aios' );
			$GLOBALS['options']['aio_wp_security_configs'][ 'aiowps_' . $name ] = '';
			$file && sai_fire( $file, false );
			$i = sai_point( 'standard-aios-changed' );
			same( "$name: the notice says that it stays", array( 'info', 1, 0 ), array( $i['status'], preg_match( '~It stays like that\.~', $i['detail'] ), preg_match( '~sets? it back~', $i['detail'] ) ) );
			sco_night();
			sai_do();
			sai_do();
			same( "$name: GuardNgin does not switch it on again", array( '', $file ? false : null ), array( sai_is( $name ), $file ? sai_fire( $file ) : null ) );
			sco_night();
			same( "$name: the other list is on", 1, count( array_filter( array_map( 'sai_is', SCO_LISTS ) ) ) );
		}
	}
	sco_site();
	$log = GuardNgin_Fixes::log();
	GuardNgin_Fixes::undo( end( $log )['key'] );
	sai_timer();
	sco_night();
	sai_do();
	same( 'the same after Undo', array(), array_filter( array_map( 'sai_is', SCO_LISTS ) ) );
} );

group( 'score: the longest lock is an hour', static function () {
	sco_site( array( 'max_lockout_time_length' => '1440' ) );
	same( 'a day is not good any more', '60', sai_is( 'max_lockout_time_length' ) );
	sco_site( array( 'max_lockout_time_length' => '30' ) );
	same( 'less is', '30', sai_is( 'max_lockout_time_length' ) );
} );

group( 'score: the login page says until when it is locked', static function () {
	sai_site();
	$GLOBALS['wpdb']      = new Sco_Db();
	$GLOBALS['sco_ip']    = '198.51.100.7';
	$GLOBALS['sco_until'] = array();
	$GLOBALS['options']['time_format'] = 'g:i A';
	$GLOBALS['options']['date_format'] = 'j F Y';
	$GLOBALS['hooks']     = array();
	$GLOBALS['zone']      = 'UTC'; // join 160: a part before this one can have left another.
	GuardNgin_Login_Note::init();
	$say = array( 'GuardNgin_Login_Note', 'say' );
	$now = gmmktime( 15, 5, 20, 1, 2, 2027 );
	same( 'the time of the website, never too early', 'Too many login attempts. Please try again after 3:45 PM (in about 40 minutes).', $say( gmmktime( 15, 44, 50, 1, 2, 2027 ), $now ) );
	same( 'the last seconds', 'Too many login attempts. Please try again after 3:06 PM (in about 1 minute).', $say( $now + 5, $now ) );
	same( 'a lock of an hour is never called 61 minutes', 'Too many login attempts. Please try again after 4:52 PM (in about 60 minutes).', $say( gmmktime( 16, 51, 18, 1, 2, 2027 ), gmmktime( 15, 51, 18, 1, 2, 2027 ) ) );
	same( 'a lock of one minute', 'Too many login attempts. Please try again after 3:07 PM (in about 1 minute).', $say( $now + 60, $now ) );
	same( 'a lock of a day', 'Too many login attempts. Please try again after 9:15 AM tomorrow (in about 24 hours).', $say( gmmktime( 9, 15, 0, 1, 3, 2027 ), gmmktime( 9, 15, 0, 1, 2, 2027 ) ) );
	same( 'over midnight', 'Too many login attempts. Please try again after 12:20 AM tomorrow (in about 40 minutes).', $say( gmmktime( 0, 20, 0, 1, 3, 2027 ), gmmktime( 23, 40, 30, 1, 2, 2027 ) ) );
	same( 'somebody has set a longer lock', 'Too many login attempts. Please try again after 1:05 AM tomorrow (in about 10 hours).', $say( gmmktime( 1, 5, 0, 1, 3, 2027 ), $now ) );
	same( 'or a very long one', 'Too many login attempts. Please try again after 12 January 2027, 3:05 PM (in about 10 days).', $say( gmmktime( 15, 5, 0, 1, 12, 2027 ), $now ) );
	foreach ( array( null, 0, $now, $now - 60 ) as $until ) {
		same( 'no time is known: no guess', 'Too many login attempts. Please try again later.', $say( $until, $now ) );
	}
	$GLOBALS['options']['time_format'] = '';
	same( 'no format is set', 'Too many login attempts. Please try again after 15:45 (in about 40 minutes).', $say( gmmktime( 15, 44, 50, 1, 2, 2027 ), $now ) );

	$try = static function ( $user, $name = 'robin', $password = 'x' ) {
		$r = apply_filters( 'authenticate', $user, $name, $password );
		return is_wp_error( $r ) ? $r->get_error_message() : 'in';
	};
	$no = new WP_Error( 'authentication_failed', 'Invalid login credentials.' );
	same( 'wrong, and not locked', 'Invalid login credentials.', $try( $no ) );
	$GLOBALS['sco_until'] = array( '198.51.100.7' => time() + 1800 );
	same( 'this try has locked it: said at once', 0, strpos( $try( $no ), 'Too many login attempts. Please try again after ' ) );
	same( 'the same for a name that does not exist', $try( $no ), $try( $no, 'nobody-has-this-name' ) );
	same( 'the page of the plugin gets the same text', $try( $no ), apply_filters( 'aios_ip_blocked_error_msg', 'ERROR: Access from your IP address has been blocked.' ) );
	same( 'not for an account that waits', 'x', $try( new WP_Error( 'account_pending', 'x' ) ) );
	same( 'an empty form is no try', 'empty', $try( new WP_Error( 'empty_username', 'empty' ), '', '' ) );
	same( 'the right password', 'in', $try( new WP_User( 1 ) ) );
	$GLOBALS['sco_ip'] = '198.51.100.8';
	same( 'another address is not locked', 'Invalid login credentials.', $try( $no ) );
	$GLOBALS['sco_ip'] = '';
	same( 'no address is known', 'Invalid login credentials.', $try( $no ) );
	$GLOBALS['sco_ip']    = '198.51.100.7';
	$GLOBALS['sco_until'] = null;
	same( 'the table cannot be read: no time, and nothing is claimed', array( 'Too many login attempts. Please try again later.', 'Invalid login credentials.' ), array( apply_filters( 'aios_ip_blocked_error_msg', 'x' ), $try( $no ) ) );
	same( 'outside the login page the plugin shows it itself', 'text', apply_filters( 'aios_ip_blocked_output_page', 'text', '' ) );
} );

sai_site();
unlink( (string) new Sai_Rules() );
$GLOBALS['server'] = null;
$GLOBALS['ajax']   = null;
unset( $GLOBALS['aio_wp_security'], $GLOBALS['aiowps_firewall_config'], $GLOBALS['sco_ip'], $GLOBALS['sco_until'] );
