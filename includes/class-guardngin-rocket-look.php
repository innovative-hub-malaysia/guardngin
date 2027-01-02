<?php
/**
 * Small points around WP Rocket: its own CDN that switched itself on, a copy that is not from its maker, and Divi galleries that
 * can break while scripts are deferred.
 *
 * Nothing of the files of WP Rocket is changed. The licence is only looked at here: neither its key nor its email address is
 * ever part of a text, an option or a log.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Rocket_Look
 */
class GuardNgin_Rocket_Look {

	/** The settings of WP Rocket. */
	const OPTION = 'wp_rocket_settings';

	/** Setting of one page: do not defer its scripts. */
	const META = '_rocket_exclude_defer_all_js';

	/** How WP Rocket marks a script that it defers. */
	const MARK = 'data-rocket-defer';

	/** So many pages in one night. The others are for the next one. */
	const PAGES = 200;

	/** So many of them are opened as a visitor does. */
	const SAMPLE = 3;

	/** With more pages than this the whole cache is cleared, not page by page. */
	const SINGLE = 20;

	/** lane slow: why there was no change, see GuardNgin_Steps::change(). */
	const NOT = array(
		'seldom' => GuardNgin_Htaccess::SELDOM,
		'note'   => 'GuardNgin could not write down the old value, so nothing was changed.',
	);

	/**
	 * Is WP Rocket active?
	 *
	 * @return bool
	 */
	private static function is_here() {
		return GuardNgin_Tools::active( 'wp-rocket/wp-rocket.php' );
	}

	/**
	 * The settings, as they are in the database now.
	 *
	 * @return array
	 */
	private static function settings() {
		$all = get_option( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Can this page of the website be opened? The number at the end: no cache may answer.
	 *
	 * @return array See GuardNgin_Steps::ask().
	 */
	private static function home() {
		return GuardNgin_Steps::ask( add_query_arg( 'guardngin', wp_rand(), home_url( '/' ) ), null, array( 'redirection' => 1 ) );
	}

	/**
	 * It did not work. lane slow: without an answer of the website nobody knows, and the next night tries it again. See GuardNgin_Fixes::close().
	 *
	 * @param string     $message What a person reads.
	 * @param array|null $r       The last answer, see GuardNgin_Steps::ask(). Null = it has nothing to do with one.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function no( $message, $r = null ) {
		GuardNgin_Pace::$silent = GuardNgin_Pace::$silent || ( $r && ! $r['code'] && $r['slow'] );
		return array( 'ok' => false, 'message' => $message, 'later' => true ) + ( $r && ! $r['code'] ? array( 'unsure' => true ) : array() );
	}

	// ---------------------------------------------------------------- RocketCDN.

	/**
	 * How is the CDN in WP Rocket set? Only from what WP Rocket has saved: nobody outside is asked.
	 *
	 * @param array $s Settings of WP Rocket.
	 * @return string off, own (somebody entered an address), alone (RocketCDN is on, and nobody has an account for it), account
	 *                (somebody has one).
	 */
	public static function cdn( $s ) {
		if ( empty( $s['cdn'] ) ) {
			return 'off';
		}
		$names = array_filter( isset( $s['cdn_cnames'] ) ? (array) $s['cdn_cnames'] : array() );
		$type  = isset( $s['cdn_type'] ) ? $s['cdn_type'] : ( isset( $s['cdn_state'] ) && 0 === strpos( $s['cdn_state'], 'rocketcdn' ) ? 'rocketcdn' : '' );
		if ( $names || 'rocketcdn' !== $type ) {
			return 'own';
		}
		if ( isset( $s['cdn_state'] ) && 'rocketcdn_paid' === $s['cdn_state'] ) {
			return 'account';
		}
		// The account has a key, and WP Rocket keeps its last answer for a while. No answer is not "it has ended".
		$is = get_transient( 'rocketcdn_status' );
		return ! get_option( 'rocketcdn_user_token' ) || ( is_array( $is ) && isset( $is['status_code'], $is['subscription_status'] ) && 200 === (int) $is['status_code'] && 'cancelled' === $is['subscription_status'] && empty( $is['is_active'] ) ) ? 'alone' : 'account';
	}

	/**
	 * Step: the CDN of WP Rocket.
	 *
	 * @return array Items.
	 */
	public static function rocket_cdn() {
		$t = 'GuardNgin_Tools';
		if ( ! self::is_here() ) {
			return array();
		}
		$is = self::cdn( self::settings() );
		if ( 'alone' === $is ) {
			return array( $t::item( 'cache-rocket-cdn', 'fix', 'WP Rocket has switched its own CDN on by itself', 'New versions of WP Rocket do this without a question. Nobody has an account for RocketCDN here, so it does nothing for this website. GuardNgin switches it off.', 'rocket-cdn-off' ) );
		}
		if ( 'account' === $is ) {
			return array( $t::item( 'cache-rocket-cdn', 'info', 'WP Rocket uses RocketCDN, and there is an account for it', 'GuardNgin leaves it as it is. When nobody needs it any more: end the account first, then switch it off under WP Rocket > CDN.' ) );
		}
		return array( $t::item( 'cache-rocket-cdn', 'ok', 'own' === $is ? 'WP Rocket uses a CDN that somebody has set up' : 'RocketCDN is off' ) );
	}

	/**
	 * Switch RocketCDN off.
	 *
	 * @return array ok, message, old, new, later.
	 */
	public static function cdn_off() {
		// lane slow: in as many requests as the website needs. So every look at the settings is a step, too.
		return GuardNgin_Htaccess::work(
			'rocket-cdn-off',
			static function () {
				$was = GuardNgin_Steps::step(
					'where',
					static function () {
						$s = self::settings();
						return ! self::is_here() || ! function_exists( 'update_rocket_option' ) || 'alone' !== self::cdn( $s ) ? self::cdn( $s ) : array( 'cdn' => $s['cdn'] );
					}
				);
				if ( ! is_array( $was ) ) {
					return array( 'ok' => false, 'message' => 'off' === $was ? 'RocketCDN is off.' : 'Somebody has an account for RocketCDN, or uses another CDN. Nothing was changed.' );
				}
				$r = self::home();
				if ( 200 !== $r['code'] ) {
					return self::no( 'GuardNgin could not open the home page, so nothing was changed.', $r );
				}
				$not = GuardNgin_Steps::change(
					$was,
					array( 'cdn' => 0 ),
					static function () {
						update_rocket_option( 'cdn', 0 );
					}
				);
				return $not ? self::no( self::NOT[ $not ] ) : self::cdn_test( $was, array( 'cdn' => 0 ) );
			}
		);
	}

	/**
	 * PHP was killed in the middle of it: set the new value and test the website.
	 *
	 * @param array $old  Old value.
	 * @param array $new  New value.
	 * @param bool  $back The test breaks off every time: only put the old value back.
	 * @return array ok, message, old, new, later.
	 */
	public static function cdn_finish( $old, $new, $back ) {
		if ( ! function_exists( 'update_rocket_option' ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket is not active any more. Nothing was changed.' );
		}
		if ( $back ) {
			return self::cdn_back( $old );
		}
		update_rocket_option( 'cdn', 0 );
		return self::cdn_test( $old, $new );
	}

	/**
	 * The new value is there. Does the website go on with it?
	 *
	 * @param array $old Old value.
	 * @param array $new New value.
	 * @return array ok, message, old, new, later.
	 */
	private static function cdn_test( $old, $new ) {
		$r = self::home();
		$r = 200 === $r['code'] || ( ! $r['code'] && GuardNgin_Steps::is_on() ) ? $r : self::home(); // In a work a question without an answer was asked twice.
		if ( 200 === $r['code'] && 'off' === self::cdn( self::settings() ) ) {
			return array( 'ok' => true, 'message' => 'RocketCDN is off. WP Rocket had switched it on by itself, and nobody has an account for it here.', 'old' => $old, 'new' => $new );
		}
		return self::cdn_back( $old, $r );
	}

	/**
	 * Put the old value back.
	 *
	 * @param array      $old Old value.
	 * @param array|null $r   Last answer.
	 * @return array ok, message, later.
	 */
	private static function cdn_back( $old, $r = null ) {
		update_rocket_option( 'cdn', $old['cdn'] );
		return self::no( 'After the change the home page did not answer as before, or WP Rocket did not keep the new value. So the old value is back.', $r );
	}

	/**
	 * Undo: RocketCDN on again.
	 *
	 * @param array $old Old value.
	 * @return array ok, message.
	 */
	public static function cdn_on( $old ) {
		if ( ! function_exists( 'update_rocket_option' ) || 'off' !== self::cdn( self::settings() ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket is not active, or somebody changed its CDN again after this fix. Nothing was put back.' );
		}
		update_rocket_option( 'cdn', $old['cdn'] );
		return array( 'ok' => true, 'message' => 'The old value is back.' );
	}

	// ---------------------------------------------------------------- Is it genuine?

	/**
	 * Step: is this WP Rocket from its maker?
	 *
	 * @return array Items.
	 */
	public static function rocket_real() {
		$t   = 'GuardNgin_Tools';
		$dir = WP_PLUGIN_DIR . '/wp-rocket';
		if ( ! self::is_here() || GuardNgin_Sight::dark( $dir ) ) {
			return array();
		}
		$seen  = false;
		$signs = self::signs( $dir, $seen );
		$no    = self::licence( self::settings() );
		if ( $signs ) {
			return array( $t::item( 'cache-rocket-real', 'ask', 'WP Rocket may not be a genuine copy', ucfirst( implode( '; ', $signs ) ) . '. Copies from other websites can hold foreign code, and they get no updates. Install WP Rocket again from the account at its maker. The settings stay.' . ( $no ? ' ' . $no : '' ) ) + array( 'who' => 'team' ) );
		}
		if ( $no ) {
			return array( $t::item( 'cache-rocket-real', 'ask', 'WP Rocket has no valid licence', $no . ' Without it there are no updates. Download WP Rocket from the account at its maker, and install it over this one. The settings stay.' ) + array( 'who' => 'team' ) );
		}
		if ( ! $seen || null === $no ) {
			return array(); // Not known, so nothing is said.
		}
		return array( $t::item( 'cache-rocket-real', 'ok', 'WP Rocket has a licence, and no sign of a foreign copy', 'Its maker has no public list of its files, so GuardNgin looks at the parts that such copies change.' ) );
	}

	/**
	 * What is wrong with the licence? WP Rocket itself answers that, GuardNgin does not count anything.
	 *
	 * @param array $s Settings of WP Rocket.
	 * @return string|null Empty = nothing. Null = not known. Never a value of the licence.
	 */
	private static function licence( $s ) {
		if ( get_option( 'wp_rocket_no_licence' ) ) {
			return 'The maker of WP Rocket did not accept the licence.';
		}
		if ( empty( $s['secret_key'] ) ) {
			return 'The licence data are missing.';
		}
		if ( GuardNgin_Site::readonly() || ! function_exists( 'rocket_valid_key' ) ) {
			return null; // A "no" of WP Rocket writes into the database, so a read-only run does not ask.
		}
		$was = get_transient( 'rocket_check_key_errors' );
		try {
			$is = rocket_valid_key();
		} catch ( Throwable $e ) {
			$is = null;
		}
		if ( false === $was && false !== get_transient( 'rocket_check_key_errors' ) ) {
			// With a "no" it leaves an error for the next page of wp-admin. Nobody has asked for that.
			delete_transient( 'rocket_check_key_errors' );
		}
		return is_bool( $is ) ? ( $is ? '' : 'WP Rocket itself says that its licence is not valid.' ) : null;
	}

	/**
	 * A function in the text of a file.
	 *
	 * @param string $text Text of the file.
	 * @param string $name Name of the function.
	 * @return string Empty = it is not in this file.
	 */
	private static function part( $text, $name ) {
		return preg_match( '~\bfunction\s+' . $name . '\s*\(.*?(?:\n\}|\z)~s', $text, $m ) ? $m[0] : '';
	}

	/**
	 * Signs that somebody has changed the parts that look at the licence.
	 *
	 * @param string $dir  Folder of WP Rocket.
	 * @param bool   $seen Were these parts there to look at?
	 * @return array Parts of a sentence.
	 */
	public static function signs( $dir, &$seen = null ) {
		$out  = array();
		$seen = false;
		$main = GuardNgin_Sight::text( $dir . '/wp-rocket.php' );
		$part = GuardNgin_Sight::text( $dir . '/inc/functions/options.php' );
		if ( '' === $main || GuardNgin_Sight::has( 'files' ) ) {
			return $out; // The runner says what could not be read.
		}
		if ( preg_match( '~^[ \t/*#@]*Version:\s*([\w.-]+)~mi', $main, $a ) && preg_match( '~define\(\s*[\'"]WP_ROCKET_VERSION[\'"]\s*,\s*[\'"]([^\'"]+)~', $main, $b ) && $a[1] !== $b[1] ) {
			$out[] = 'its main file has two different version numbers';
		}
		// A later WP Rocket can keep these two functions in another file. Then nothing is known about them, and that is no sign.
		$key = self::part( $part, 'rocket_valid_key' );
		$web = self::part( $part, 'rocket_check_key' );
		if ( '' !== $web && ! preg_match( '~wp-rocket\.me/valid_key\.php|WP_ROCKET_WEB_VALID~', $part ) ) {
			$out[] = 'the address of its maker is missing';
		}
		$seen  = '' !== $key && '' !== $web;
		$files = array_merge( GuardNgin_Sight::glob( $dir . '/*.php' ), GuardNgin_Sight::glob( $dir . '/inc/*.php' ), GuardNgin_Sight::glob( $dir . '/inc/functions/*.php' ), GuardNgin_Sight::glob( $dir . '/inc/admin/*.php' ), GuardNgin_Sight::glob( $dir . '/inc/classes/*.php' ), GuardNgin_Sight::glob( $dir . '/inc/Engine/License/*.php' ), GuardNgin_Sight::glob( $dir . '/inc/Engine/License/API/*.php' ) );
		$fake  = false;
		$names = false;
		foreach ( $files as $file ) {
			$text  = GuardNgin_Sight::text( $file );
			$fake  = $fake || false !== strpos( $text, 'pre_http_request' );
			$names = $names || preg_match( '~weadown|babiato|festingervault|gpldl|gplvault|nullphp|weaplay|null24~i', $text );
		}
		if ( $fake ) {
			$out[] = 'one of its files answers in place of the server of its maker';
		}
		if ( $names ) {
			$out[] = 'one of its files names a website that gives away paid plugins';
		}
		return $out;
	}

	// ---------------------------------------------------------------- Divi galleries.

	/**
	 * Does WP Rocket defer the scripts here?
	 *
	 * @return bool
	 */
	private static function defers() {
		$s = self::settings();
		return self::is_here() && ! empty( $s['defer_all_js'] ) && ( GuardNgin_Tools::divi() || GuardNgin_Tools::active( 'divi-builder/divi-builder.php' ) );
	}

	/**
	 * Published pages with a Divi gallery whose scripts are deferred.
	 *
	 * @param int $max Not more than this.
	 * @return array Numbers of the pages.
	 */
	private static function pages( $max ) {
		global $wpdb;
		$is  = "( p.post_content LIKE '%[et\_pb\_gallery %' OR p.post_content LIKE '%wp:divi/gallery %'";
		$ids = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'et_pb_layout' AND post_status = 'publish' AND ( post_content LIKE '%[et\_pb\_gallery %' OR post_content LIKE '%wp:divi/gallery %' ) ORDER BY ID DESC LIMIT 20" );
		foreach ( array_map( 'intval', $ids ) as $id ) {
			// A global part is in the library, and a page only has its number.
			$is .= " OR p.post_content LIKE '%global\_module=\"$id\"%' OR p.post_content LIKE '%\"globalModule\":\"$id\"%'";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL -- names of types are escaped, the rest are numbers.
		return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT p.ID FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = '" . self::META . "' WHERE p.post_status = 'publish' AND p.post_type IN (" . GuardNgin_Tools::sql_types() . ") AND $is ) AND ( m.meta_value IS NULL OR m.meta_value IN ('','0') ) ORDER BY p.ID LIMIT " . (int) $max ) );
	}

	/**
	 * Step: pages with a Divi gallery. Its script needs another one that a deferred page can load too late: then the gallery stands
	 * still, on some visits only.
	 *
	 * @return array Items.
	 */
	public static function gallery() {
		global $wpdb;
		$t = 'GuardNgin_Tools';
		if ( ! self::defers() ) {
			return array();
		}
		$ids = self::pages( self::PAGES + 1 );
		if ( $wpdb->last_error ) {
			return array(); // The runner says it.
		}
		$out = array();
		if ( $ids ) {
			$names = array();
			foreach ( array_slice( $ids, 0, 8 ) as $id ) {
				$names[] = '"' . get_the_title( $id ) . '"';
			}
			$n     = count( $ids ) > self::PAGES ? 'more than ' . self::PAGES : count( $ids );
			$out[] = $t::item( 'cache-gallery', 'fix', 'Pages with a gallery that can stand still: ' . $n, 'WP Rocket loads the scripts of these pages later (Load JavaScript deferred), and the gallery of Divi does not always work with that: ' . implode( ', ', $names ) . ( count( $ids ) > 8 ? ' and more' : '' ) . '. GuardNgin switches this off for these pages only.', 'gallery-defer' );
		}
		$in = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ('et_header_layout','et_body_layout','et_footer_layout') AND ( post_content LIKE '%[et\_pb\_gallery %' OR post_content LIKE '%wp:divi/gallery %' )" );
		if ( $in ) {
			$out[] = $t::item( 'cache-gallery-template', 'info', 'A template of the Divi Theme Builder has a gallery', 'It is on many pages, so it cannot be set page by page. If a gallery stands still sometimes: switch off "Load JavaScript deferred" under WP Rocket > File Optimization.' ) + array( 'who' => 'team' );
		}
		return $out ? $out : array( $t::item( 'cache-gallery', 'ok', 'No gallery of Divi has the scripts that WP Rocket loads later' ) );
	}

	/**
	 * Switch it off for these pages.
	 *
	 * @return array ok, message, old, new, later.
	 */
	public static function gallery_off() {
		return GuardNgin_Htaccess::work(
			'gallery-defer',
			static function () { // lane slow: see cdn_off().
				$old = GuardNgin_Steps::step(
					'where',
					static function () {
						$old = array();
						foreach ( self::defers() && function_exists( 'rocket_clean_post' ) ? self::pages( self::PAGES ) : array() as $id ) {
							// "None" and "empty" are two things for Undo.
							$old[ $id ] = metadata_exists( 'post', $id, self::META ) ? (string) get_post_meta( $id, self::META, true ) : null;
						}
						return $old;
					}
				);
				if ( ! $old ) {
					return array( 'ok' => false, 'message' => 'There is no page with a gallery and deferred scripts any more. Nothing was changed.' );
				}
				$new = array( 'pages' => array_keys( $old ), 'see' => self::see( array_keys( $old ), $r ) );
				if ( ! $new['see'] ) {
					return self::no( 'GuardNgin could not open these pages, so nothing was changed.', $r );
				}
				$not = GuardNgin_Steps::change(
					array( 'pages' => $old ),
					$new,
					static function () use ( $new ) {
						self::gallery_set( $new );
					}
				);
				if ( $not ) {
					return self::no( 'note' === $not ? 'GuardNgin could not write down the old values, so nothing was changed.' : self::NOT[ $not ] );
				}
				return self::gallery_test( array( 'pages' => $old ), $new );
			}
		);
	}

	/**
	 * Which of these pages open? They are looked at again after the change.
	 *
	 * @param array      $ids Pages.
	 * @param array|null $r   Set to the last answer.
	 * @return array Some of them.
	 */
	private static function see( $ids, &$r = null ) {
		$out = array();
		foreach ( array_slice( $ids, 0, 2 * self::SAMPLE ) as $id ) {
			if ( count( $out ) < self::SAMPLE ) {
				$r = self::open( $id );
				200 === $r['code'] && $out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Open a page as a visitor does, at its real address: a page with something behind its address is not cached.
	 *
	 * @param int $id Page.
	 * @return array See GuardNgin_Steps::ask(). say = does it have a script that is loaded later?
	 */
	private static function open( $id ) {
		return GuardNgin_Steps::ask(
			get_permalink( $id ),
			static function ( $r ) {
				return false !== strpos( $r['body'], self::MARK );
			},
			array( 'redirection' => 1 )
		);
	}

	/**
	 * Set the pages, and clear them.
	 *
	 * @param array $new See gallery_finish().
	 */
	private static function gallery_set( $new ) {
		foreach ( $new['pages'] as $id ) {
			update_post_meta( $id, self::META, '1' );
		}
		self::clear( $new['pages'], $new['see'] );
	}

	/**
	 * PHP was killed in the middle of it: set the pages, clear them, and look at some.
	 *
	 * @param array $old  pages => old value, null = there was none.
	 * @param array $new  pages, see = the ones to look at.
	 * @param bool  $back The test breaks off every time: only put the old values back.
	 * @return array ok, message, old, new, later.
	 */
	public static function gallery_finish( $old, $new, $back ) {
		if ( $back ) {
			self::restore( $old['pages'] );
			return self::no( 'The test broke off every time. So the old values are back.' );
		}
		self::gallery_set( $new );
		return self::gallery_test( $old, $new );
	}

	/**
	 * The pages are set. Look at some of them.
	 *
	 * @param array $old See gallery_finish().
	 * @param array $new See gallery_finish().
	 * @return array ok, message, old, new, later.
	 */
	private static function gallery_test( $old, $new ) {
		foreach ( $new['see'] as $id ) {
			$r = self::open( $id );
			$r = 200 === $r['code'] || ( ! $r['code'] && GuardNgin_Steps::is_on() ) ? $r : self::open( $id );
			if ( 200 !== $r['code'] || ( self::defers() && $r['say'] ) ) {
				self::restore( $old['pages'] );
				return self::no( ( 200 !== $r['code'] ? 'A page did not open after the change.' : 'WP Rocket still loads the scripts of a page later.' ) . ' So the old values are back.', $r );
			}
		}
		$n = count( $new['pages'] );
		return array( 'ok' => true, 'message' => 'WP Rocket does not load the scripts later any more on ' . $n . ( 1 === $n ? ' page' : ' pages' ) . ' with a gallery of Divi. The cache of ' . ( 1 === $n ? 'this page' : 'these pages' ) . ' was cleared, and GuardNgin looked at ' . count( $new['see'] ) . '.', 'old' => $old, 'new' => $new );
	}

	/**
	 * Undo.
	 *
	 * @param array $old pages => old value.
	 * @return array ok, message.
	 */
	public static function gallery_on( $old ) {
		$n = self::restore( $old['pages'] );
		return array( 'ok' => true, 'message' => 'The old values are back on ' . $n . ( 1 === $n ? ' page.' : ' pages.' ) );
	}

	/**
	 * Put the old values back, only where the value of GuardNgin is still there.
	 *
	 * @param array $pages Page => old value.
	 * @return int How many.
	 */
	private static function restore( $pages ) {
		$done = array();
		foreach ( $pages as $id => $value ) {
			if ( '1' === (string) get_post_meta( $id, self::META, true ) ) {
				null === $value ? delete_post_meta( $id, self::META ) : update_post_meta( $id, self::META, $value );
				$done[] = $id;
			}
		}
		self::clear( $done );
		return count( $done );
	}

	/**
	 * Clear the saved copies of these pages.
	 *
	 * @param array $ids Pages.
	 * @param array $now The ones that are looked at now. lane 155: many pages go at the end of the round, but these at once.
	 */
	private static function clear( $ids, $now = array() ) {
		if ( count( $ids ) > self::SINGLE && function_exists( 'rocket_clean_domain' ) ) {
			if ( ! GuardNgin_Once::later() ) {
				GuardNgin_Fixes::rocket_pages();
				return;
			}
			$ids = $now;
		}
		foreach ( function_exists( 'rocket_clean_post' ) ? $ids : array() as $id ) {
			rocket_clean_post( $id );
		}
	}
}
