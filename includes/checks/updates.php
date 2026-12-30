<?php
/**
 * Module: updates, and plugins that can go
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Updates
 */
class GuardNgin_Check_Updates {

	/**
	 * Plugins that do the same work twice, or are a risk: folder => reason.
	 *
	 * @return array
	 */
	public static function not_needed() {
		return array(
			'worker'                                 => 'Remote control by ManageWP. Remove it when nobody uses it.',
			'http-headers'                           => 'All-In-One Security and GuardNgin cover this.',
			'disable-admin-notices'                  => 'It also hides important notices.',
			'duplicate-page'                         => 'Usually left over from the building of the site. Keep it if somebody uses it.',
			'wp-sitemap-page'                        => 'An HTML sitemap can show pages that should stay hidden. The XML sitemap stays.',
			'wp-optimize'                            => 'WP Rocket and GuardNgin clean the database.',
			'litespeed-cache'                        => 'Only one cache plugin: WP Rocket.',
			'w3-total-cache'                         => 'Only one cache plugin: WP Rocket.',
			'wp-super-cache'                         => 'Only one cache plugin: WP Rocket.',
			'wp-fastest-cache'                       => 'Only one cache plugin: WP Rocket.',
			'autoptimize'                            => 'WP Rocket does this already.',
			'wordfence'                              => 'Only one security plugin: All-In-One Security. First Wordfence > Firewall > All Firewall Options > Remove Extended Protection, or the whole site stops.',
			'better-wp-security'                     => 'Only one security plugin: All-In-One Security.',
			'sucuri-scanner'                         => 'Only one security plugin: All-In-One Security.',
			'defender-security'                      => 'Only one security plugin: All-In-One Security.',
			'really-simple-ssl'                      => 'Only one security plugin: All-In-One Security. Keep the http to https redirect.',
			'wp-file-manager'                        => 'A file manager in wp-admin is a well-known way in for hackers.',
		);
	}

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'ask_core', 'ask_plugins', 'ask_themes', 'compare' );
	}

	/**
	 * Ask wordpress.org. Three steps, because each one can be slow.
	 *
	 * In a request of the timer wp_version_check() also starts the automatic updates. Here it must only ask: an update in
	 * the middle of a round can replace the files of GuardNgin itself. The timer of WordPress does the updates as always.
	 */
	public static function ask_core() {
		if ( GuardNgin_Runner::readonly() ) {
			return array();
		}
		$hook = 'wp_maybe_auto_update';
		$keep = isset( $GLOBALS['wp_filter'][ $hook ] ) ? $GLOBALS['wp_filter'][ $hook ] : null;
		unset( $GLOBALS['wp_filter'][ $hook ] );
		try {
			wp_version_check();
		} finally {
			if ( $keep ) {
				$GLOBALS['wp_filter'][ $hook ] = $keep; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- put back as it was.
			}
		}
		return array();
	}

	/** Plugins. */
	public static function ask_plugins() {
		GuardNgin_Runner::readonly() || wp_update_plugins();
		return array();
	}

	/** Themes. */
	public static function ask_themes() {
		GuardNgin_Runner::readonly() || wp_update_themes();
		return array();
	}

	/**
	 * What is new, not used, or not needed?
	 *
	 * @return array
	 */
	public static function compare() {
		$t = 'GuardNgin_Tools';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$all    = get_plugins();
		$offers = get_site_transient( 'update_plugins' );
		$new    = isset( $offers->response ) ? (array) $offers->response : array();
		$same   = isset( $offers->no_update ) ? (array) $offers->no_update : array();
		$out    = array();

		$core = get_site_transient( 'update_core' );
		$next = '';
		foreach ( isset( $core->updates ) ? (array) $core->updates : array() as $u ) {
			if ( 'upgrade' === $u->response && version_compare( $u->current, get_bloginfo( 'version' ), '>' ) ) {
				$next = version_compare( $u->current, $next ? $next : '0', '>' ) ? $u->current : $next;
			}
		}
		$out[] = $t::item( 'updates-core', $next ? 'ask' : 'ok', 'WordPress ' . get_bloginfo( 'version' ), $next ? 'Version ' . $next . ' is ready. Backup first.' : 'Newest version.' );

		$out[] = self::itself();

		$list = array();
		// Its own update was refused: the point about that says not to install it by hand.
		$own = GuardNgin_Updates::failure() ? array( GUARDNGIN_BASENAME => 1 ) : array();
		foreach ( array_diff_key( array_intersect_key( $new, $all ), $own ) as $file => $u ) {
			$list[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] . ' > ' . ( isset( $u->new_version ) ? $u->new_version : '?' );
		}
		$out[] = $t::item( 'updates-plugins', $list ? 'ask' : 'ok', $list ? 'Plugin updates: ' . count( $list ) : ( $own ? 'All other plugins are up to date' : 'All ' . count( $all ) . ' plugins are up to date' ), $list ? $t::join( $list, 12 ) . '. Update one at a time and look at the site after each one.' : '' );

		$silent = array();
		foreach ( array_diff_key( $all, $new, $same, array( GUARDNGIN_BASENAME => 1 ) ) as $p ) {
			$silent[] = $p['Name'] . ' ' . $p['Version'];
		}
		if ( $silent ) {
			$out[] = $t::item( 'updates-unknown', 'info', 'No update information: ' . count( $silent ), $t::join( $silent, 12 ) . '. Paid plugin without a valid licence, or removed from wordpress.org. Compare with the website of the maker.' );
		}

		$themes = array();
		$offer  = get_site_transient( 'update_themes' );
		foreach ( isset( $offer->response ) ? (array) $offer->response : array() as $slug => $u ) {
			if ( wp_get_theme( $slug )->exists() ) {
				$themes[] = wp_get_theme( $slug )->get( 'Name' ) . ' ' . wp_get_theme( $slug )->get( 'Version' ) . ' > ' . $u['new_version'];
			}
		}
		$out[] = $t::item( 'updates-themes', $themes ? 'ask' : 'ok', $themes ? 'Theme updates: ' . count( $themes ) : 'Themes are up to date', $t::join( $themes ) );

		$off = array();
		foreach ( $all as $file => $p ) {
			if ( ! is_plugin_active( $file ) && ! is_plugin_active_for_network( $file ) && GUARDNGIN_BASENAME !== $file ) {
				$off[] = $p['Name'];
			}
		}
		$out[] = $t::item( 'updates-inactive', $off ? 'ask' : 'ok', $off ? 'Plugins that are switched off: ' . count( $off ) : 'No plugins that are switched off', $off ? $t::join( $off ) . '. Free plugin: delete. Paid plugin: save a zip first, then delete.' : '' );

		$go = array();
		foreach ( self::not_needed() as $folder => $why ) {
			foreach ( $all as $file => $p ) {
				if ( 0 === strpos( $file, $folder . '/' ) ) {
					$go[] = $p['Name'] . ': ' . $why;
				}
			}
		}
		if ( $t::divi() ) {
			foreach ( $all as $file => $p ) {
				if ( 0 === strpos( $file, 'header-footer/' ) ) {
					$go[] = $p['Name'] . ': Divi > Theme Options > Integration already does this. Move the code first, and check that each code is there exactly once.';
				}
			}
		}
		if ( $go ) {
			$out[] = $t::item( 'updates-not-needed', 'ask', 'Plugins that are better removed: ' . count( $go ), implode( ' ', $go ) );
		}
		$out[] = self::themes();
		return $out;
	}

	/**
	 * Could GuardNgin update itself? WordPress does not email anybody about this plugin, so it must be seen here.
	 *
	 * @return array
	 */
	public static function itself() {
		$f = GuardNgin_Updates::failure();
		if ( ! $f ) {
			return GuardNgin_Tools::item( 'updates-itself', 'ok', 'GuardNgin ' . GUARDNGIN_VERSION );
		}
		return GuardNgin_Tools::item( 'updates-itself', 'ask', 'GuardNgin could not update itself', ( $f['version'] ? 'Version ' . $f['version'] . ', ' : '' ) . wp_date( 'Y-m-d H:i', $f['time'] ) . ': ' . rtrim( $f['why'], '. ' ) . '. This website still has version ' . GUARDNGIN_VERSION . '. WordPress tries again by itself. When the signature is missing or wrong, look at the release first and do not install it by hand.' );
	}

	/**
	 * Keep the active theme, its parent, and one default theme.
	 *
	 * @return array
	 */
	private static function themes() {
		$t       = 'GuardNgin_Tools';
		$keep    = array( get_stylesheet(), get_template() );
		$default = class_exists( 'WP_Theme' ) ? WP_Theme::get_core_default_theme() : false;
		$fall    = $default ? $default->get_stylesheet() : '';
		$extra   = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			if ( ! in_array( $slug, $keep, true ) && $slug !== $fall ) {
				$extra[] = $theme->get( 'Name' );
			}
		}
		if ( $extra ) {
			return $t::item( 'updates-extra-themes', 'ask', 'Themes that are not used: ' . count( $extra ), $t::join( $extra ) . '. Keep the active theme and the newest default theme.' );
		}
		return $t::item( 'updates-extra-themes', $fall ? 'ok' : 'info', $fall ? 'Themes: active, and one default (' . $default->get( 'Name' ) . ')' : 'No default theme as a fallback', $fall ? '' : 'When the active theme breaks, WordPress has nothing to fall back on.' );
	}
}
