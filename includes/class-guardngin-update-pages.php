<?php
/**
 * Does the website work after an update as it did before? The same pages are opened before and after, and compared.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Update_Pages
 */
class GuardNgin_Update_Pages {

	/** Seconds for one page before the update. A page that needs longer is not one of the tests. */
	const WAIT = 12;

	/** Seconds that all pages together may need. After the update the website is closed for about that long. */
	const TOGETHER = 45;

	/** A page with this many letters must keep at least half of them. */
	const LETTERS = 300;

	/** Contact forms, for a page with one. */
	const FORMS = array( '[contact-form-7 ', '<!-- wp:contact-form-7/', '[wpforms ', '<!-- wp:wpforms/', 'et_pb_contact_form', 'wp:divi/contact-form', '[gravityform', '[ninja_form', '[fluentform' );

	/** With this name the home page is opened a second time: many websites give a phone another menu, or another page. */
	const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1 GuardNgin';

	/** Mark of such a session. */
	const MARK = 'guardngin_test';

	/** Session of the test inside wp-admin: user, key, cookies. @var array */
	private static $login = array();

	/**
	 * The pages, the most important ones first.
	 *
	 * @param bool $few Only the ones that every website has.
	 * @return array Name => address.
	 */
	public static function pages( $few = false ) {
		$out = array(
			'home'    => home_url( '/' ),
			'login'   => wp_login_url(),
			'ajax'    => admin_url( 'admin-ajax.php?action=guardngin_none' ),
			'admin'   => admin_url( 'plugins.php' ),
		);
		if ( $few ) {
			return $out;
		}
		$out += array(
			'phone' => home_url( '/' ),
			'posts' => admin_url( 'edit.php' ),
		);
		$more = self::shop();
		$form = self::form_page();
		if ( $form ) {
			$more['form'] = $form;
		}
		foreach ( GuardNgin_Tools::sample_pages() as $type => $url ) {
			$more[ 'type-' . $type ] = $url;
		}
		$more['rest']  = rest_url();
		$more['start'] = admin_url( 'index.php' );
		return $out + array_diff( array_unique( array_filter( $more ) ), $out );
	}

	/**
	 * Pages of a shop.
	 *
	 * @return array
	 */
	private static function shop() {
		$out = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $name ) {
				$id                    = (int) wc_get_page_id( $name );
				$out[ 'shop-' . $name ] = $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
			}
		}
		return $out;
	}

	/**
	 * A page with a contact form.
	 *
	 * @return string
	 */
	private static function form_page() {
		global $wpdb;
		$like = array();
		foreach ( self::FORMS as $sign ) {
			$like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $sign ) . '%' );
		}
		$id = (int) $wpdb->get_var( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type IN ( 'page', 'post' ) AND ( " . implode( ' OR ', $like ) . " ) ORDER BY post_type = 'page' DESC, ID LIMIT 1" ); // phpcs:ignore WordPress.DB -- prepared above.
		if ( ! $id ) {
			// Elementor keeps its pages in another place.
			$id = (int) $wpdb->get_var( "SELECT p.ID FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND m.meta_value LIKE '%\"widgetType\":\"form\"%' AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type = 'page' LIMIT 1" ); // phpcs:ignore WordPress.DB
		}
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Open one page.
	 *
	 * @param string $name  Name of pages().
	 * @param string $url   Address.
	 * @param array  $heads More headers.
	 * @param int    $wait  Seconds.
	 * @param array  $was   After the update: the same page before it.
	 * @return array code, end, text, errors, fatal, loaded, slow, took, time, json, and the ones of GuardNgin_Update_Parts.
	 */
	public static function look( $name, $url, $heads = array(), $wait = self::WAIT, $was = null ) {
		$start  = GuardNgin_Pace::clock(); // join 1517: the rest before a question is no time of the page.
		$heads += class_exists( 'GuardNgin_Maintenance', false ) && method_exists( 'GuardNgin_Maintenance', 'heads' ) ? GuardNgin_Maintenance::heads() : array(); // join 1.7.0: somebody can switch the page on while this request runs. Also for the files below. join holes: the class of 1.5.12 has the same name, and only the page for updates.
		$args   = array( 'own_time' => true, 'timeout' => $wait, 'headers' => $heads + array( 'Cache-Control' => 'no-cache', 'X-GuardNgin-Look' => '1' ), 'sslverify' => apply_filters( 'https_local_ssl_verify', false, $url ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
		if ( in_array( $name, array( 'admin', 'posts', 'start' ), true ) ) {
			$args['cookies'] = self::cookies();
		}
		if ( 'phone' === $name ) {
			$args['user-agent'] = self::PHONE;
		}
		// Not from a page cache.
		$r    = GuardNgin_Tools::get( add_query_arg( 'guardngin_look', wp_rand( 1000000, 9999999 ), $url ), $args );
		$took = GuardNgin_Pace::clock() - $start;
		$body = $r['body'];
		$bare = trim( preg_replace( '~\s+~', ' ', wp_strip_all_tags( preg_replace( '~<(script|style|noscript|svg)\b.*?</\1>~is', ' ', $body ) ) ) );
		// The page with a form and the home page: also their styles and scripts.
		$more = 200 === $r['code'] && in_array( $name, array( 'home', 'form' ), true ) ? GuardNgin_Update_Parts::files( $body, $heads, $was, max( 2, $wait - $took ) ) : array();
		return $more + GuardNgin_Update_Parts::read( $body ) + array(
			'code'   => $r['code'],
			'end'    => false !== stripos( $body, '</html>' ),
			'text'   => strlen( $bare ),
			'errors' => preg_match_all( '~<b>(?:Fatal error|Parse error|Warning|Notice|Deprecated|Recoverable fatal error)</b>:~i', $body ),
			'fatal'  => isset( $r['headers']['x-guardngin-fatal'] ) || false !== strpos( $body, '<!-- guardngin-fatal -->' ),
			'loaded' => isset( $r['headers']['x-guardngin-loaded'] ) ? (string) $r['headers']['x-guardngin-loaded'] : '',
			'gate'   => 503 === $r['code'] && false !== strpos( $body, 'This website gets an update.' ),
			'slow'   => (bool) $r['slow'],
			'json'   => null !== json_decode( $body ),
			'took'   => round( $took, 2 ),
			'time'   => round( GuardNgin_Pace::clock() - $start, 2 ), // With its files.
		);
	}

	/**
	 * 1.7.0: the pages before a change that is made in one request. Each of them has its own time, so all of them together get a limit: a
	 * person waits, and the web server does not wait for ever. What comes too late is not compared. The home page is always the first.
	 *
	 * @param array $urls Name => address.
	 * @return array Name => look(), only the usable ones.
	 */
	public static function before( $urls ) {
		$out  = array();
		$from = GuardNgin_Rules::now();
		foreach ( $urls as $name => $url ) {
			if ( $out && GuardNgin_Rules::now() - $from + self::WAIT > self::TOGETHER ) {
				break;
			}
			$r = self::look( $name, $url );
			if ( self::usable( $name, $r ) ) {
				$out[ $name ] = $r;
			} elseif ( GuardNgin_Rules::now() - $from > self::TOGETHER ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Is a page good enough to be compared later?
	 *
	 * @param string $name Name.
	 * @param array  $r    From look().
	 * @return bool
	 */
	public static function usable( $name, $r ) {
		if ( ! $r['code'] || $r['code'] >= 500 || $r['took'] > self::WAIT ) {
			return false;
		}
		// Hidden or refused for everybody: that says nothing about the update.
		return 'ajax' === $name || ( 200 === $r['code'] && ( 'rest' === $name ? $r['json'] : $r['end'] ) );
	}

	/**
	 * What is worse than before?
	 *
	 * @param array $was   Before.
	 * @param array $now   After.
	 * @param bool  $parts Also its forms, menu and styles? Not when a person puts the version before back: what is there now can be
	 *                     the reason for the click.
	 * @return string Empty = nothing.
	 */
	public static function worse( $was, $now, $parts = true ) {
		if ( ! $now['code'] ) {
			return $now['slow'] ? 'needs too long' : 'gives no answer';
		}
		if ( $now['fatal'] || $now['code'] >= 500 ) {
			return 'ends with a PHP error';
		}
		if ( $now['code'] !== $was['code'] && ( $was['code'] < 400 || $now['code'] < 400 ) ) {
			return 'answers ' . $now['code'] . ', not ' . $was['code'];
		}
		if ( $was['end'] && ! $now['end'] ) {
			return $now['text'] ? 'stops in the middle' : 'is white';
		}
		if ( $was['json'] && ! $now['json'] ) {
			return 'gives a broken answer';
		}
		if ( $now['errors'] > $was['errors'] ) {
			return 'shows a PHP error';
		}
		if ( $was['text'] >= self::LETTERS && $now['text'] < $was['text'] / 2 ) {
			return 'lost most of its text';
		}
		return $parts ? GuardNgin_Update_Parts::worse( $was, $now ) : '';
	}

	/**
	 * Name of a page for people.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function say( $name ) {
		$all = array(
			'home'           => 'the home page',
			'phone'          => 'the home page on a phone',
			'login'          => 'the login page',
			'ajax'           => 'admin-ajax.php',
			'admin'          => 'the page Plugins in wp-admin',
			'posts'          => 'the page Posts in wp-admin',
			'start'          => 'the dashboard in wp-admin',
			'rest'           => 'the REST API',
			'form'           => 'the page with a form',
			'shop-shop'      => 'the shop page',
			'shop-cart'      => 'the cart',
			'shop-checkout'  => 'the checkout',
			'shop-myaccount' => 'the account page of the shop',
		);
		return isset( $all[ $name ] ) ? $all[ $name ] : 'a page of the type "' . str_replace( 'type-', '', $name ) . '"';
	}

	/**
	 * Cookies for the pages in wp-admin. A plugin can break only there, and only for somebody who is logged in. The session belongs to
	 * the person who clicked, or to the first administrator. It lives some minutes, no browser gets it, and logout() ends it.
	 *
	 * @return array
	 */
	private static function cookies() {
		if ( ! self::$login ) {
			$user = is_user_logged_in() && current_user_can( 'activate_plugins' ) ? get_current_user_id() : 0;
			if ( ! $user ) {
				$ids  = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) );
				$user = $ids ? (int) $ids[0] : 0;
			}
			if ( ! $user ) {
				return array();
			}
			$end  = time() + 5 * MINUTE_IN_SECONDS;
			self::fresh( $user );
			$mark = static function ( $info ) {
				return array( self::MARK => 1 ) + $info;
			};
			add_filter( 'attach_session_information', $mark );
			$key = WP_Session_Tokens::get_instance( $user )->create( $end );
			remove_filter( 'attach_session_information', $mark );
			$out = array();
			foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $kind ) {
				$out[] = new WP_Http_Cookie( array( 'name' => $name, 'value' => wp_generate_auth_cookie( $user, $end, $kind, $key ) ) );
			}
			self::$login = array( $user, $key, $out );
		}
		return self::$login[2];
	}

	/**
	 * Read the logins of this user from the database. All of them are saved in one piece: with an old list from the memory of this
	 * request, logins would come back that somebody has ended meanwhile ("I think this website was hacked"). // join 1.7.0
	 *
	 * @param int $user User.
	 */
	private static function fresh( $user ) {
		wp_cache_delete( $user, 'user_meta' );
	}

	/** End sessions of tests that were killed. Only ours have the mark. */
	public static function logout_killed() {
		global $wpdb;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM $wpdb->usermeta WHERE meta_key = 'session_tokens' AND meta_value LIKE %s", '%' . $wpdb->esc_like( '"' . self::MARK . '"' ) . '%' ) ) as $user ) {
			self::fresh( (int) $user );
			$all  = get_user_meta( (int) $user, 'session_tokens', true );
			$keep = array_filter(
				(array) $all,
				static function ( $x ) {
					return ! isset( $x[ self::MARK ] );
				}
			);
			$keep ? update_user_meta( (int) $user, 'session_tokens', $keep ) : delete_user_meta( (int) $user, 'session_tokens' );
		}
	}

	/** End the session of the test. */
	public static function logout() {
		if ( self::$login ) {
			self::fresh( self::$login[0] );
			WP_Session_Tokens::get_instance( self::$login[0] )->destroy( self::$login[1] );
			self::$login = array();
		}
	}
}
