<?php
/**
 * Module: updates, and plugins that can go
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-holes.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-record.php';

/**
 * Class GuardNgin_Check_Updates
 */
class GuardNgin_Check_Updates {

	/** Nobody knows what is new. */
	const QUIET = 'wordpress.org did not answer, or something on this website stops WordPress from asking. The next round looks again.';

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
			// lane sells: others of the same kind. The first and the third are paid, so they are not in the directory of wordpress.org.
			'wp-file-manager-pro'                    => 'A file manager in wp-admin is a well-known way in for hackers.',
			'file-manager-advanced'                  => 'A file manager in wp-admin is a well-known way in for hackers.',
			'file-manager-advanced-shortcode'        => 'A file manager in wp-admin is a well-known way in for hackers.',
			'filester'                               => 'A file manager in wp-admin is a well-known way in for hackers.',
			'file-manager'                           => 'A file manager in wp-admin is a well-known way in for hackers.',
		);
	}

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		// lane 157: first the holes are asked for, then the list of new versions leaves out what GuardNgin does itself, and "goes" knows what needs a backup.
		return array( 'ask_core', 'ask_plugins', 'ask_themes', 'ask_org', 'ask_list', 'compare', /* lane 156 */ 'goes', 'holes', 'record' );
	}

	/**
	 * Ask wordpress.org. Three steps, because each one can be slow.
	 *
	 * In a request of the timer wp_version_check() also starts the automatic updates. Here it must only ask: an update in
	 * the middle of a round can replace the files of GuardNgin itself. The timer of WordPress does the updates as always.
	 */
	public static function ask_core() {
		if ( GuardNgin_Site::readonly() ) {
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
		if ( ! GuardNgin_Site::readonly() && GuardNgin_Sight::can( ...GuardNgin_Sight::PLUGINS ) ) {
			wp_update_plugins();
		}
		return array();
	}

	/** Themes. */
	public static function ask_themes() {
		if ( ! GuardNgin_Site::readonly() && GuardNgin_Sight::can( ...GuardNgin_Sight::THEMES ) ) {
			wp_update_themes();
		}
		return array();
	}

	/**
	 * Ask wordpress.org which plugins are closed or old.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function ask_org( $job ) {
		return self::ask( 'org', $job );
	}

	/**
	 * Ask the public list of known holes.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function ask_list( $job ) {
		return self::ask( 'list', $job );
	}

	/**
	 * Ask one of the two. No answer is nothing to report here: holes() knows how old each answer is, and says what is too old.
	 *
	 * @param string        $which org or list.
	 * @param GuardNgin_Job $job   Place.
	 * @return array|null
	 */
	private static function ask( $which, $job ) {
		return GuardNgin_Sight::aside(
			static function () use ( $which, $job ) {
				return GuardNgin_Holes::ask( $which, $job );
			}
		);
	}

	/**
	 * Updates that broke off, or that did not go through WordPress. They are events, not points.
	 *
	 * @return array
	 */
	public static function record() {
		GuardNgin_Record::look();
		return array();
	}

	/**
	 * lane 156: what goes by itself, and when? And the backup that it needs.
	 *
	 * @param GuardNgin_Job|null $job Place.
	 * @return array
	 */
	public static function goes( $job = null ) {
		return GuardNgin_Goes::items( $job );
	}

	/**
	 * What is new, not used, or not needed?
	 *
	 * @return array
	 */
	public static function compare() {
		$t = 'GuardNgin_Tools';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		// lane 157
		GuardNgin_Way_Home::load();
		GuardNgin_Site::readonly() || GuardNgin_Update_Plan::look(); // lane 170: since when is each new version there?
		GuardNgin_Site::readonly() || GuardNgin_Sight::aside( array( 'GuardNgin_Update_Same', 'again' ) ); // Without an answer the plan says so.
		GuardNgin_Update_Points::forget();
		$all    = GuardNgin_Sight::plugins();
		$offers = get_site_transient( 'update_plugins' );
		$new    = isset( $offers->response ) ? (array) $offers->response : array();
		$same   = isset( $offers->no_update ) ? (array) $offers->no_update : array();
		$out    = array();

		$wait  = array();
		$next  = self::next_core();
		$fits  = self::fits( 'WordPress ' . $next['version'], $next, $wait );
		// WordPress keeps these lists only after an answer. Without one nobody knows what is new.
		$out[] = ! $next['asked'] ? $t::item( 'updates-core', 'info', 'It could not be checked whether WordPress ' . get_bloginfo( 'version' ) . ' is the newest version', self::QUIET ) + array( 'unknown' => 'try' ) : $t::item( 'updates-core', $next['version'] ? 'ask' : 'ok', 'WordPress ' . get_bloginfo( 'version' ), $next['version'] ? 'Version ' . $next['version'] . ( $fits ? ' is ready. Backup first.' : ' does not fit this website yet: it needs PHP ' . $next['requires_php'] . '. Do not update before that.' ) : 'Newest version.' );

		$out[] = self::itself();

		$list = array();
		$late = false; // There is an update that does not fit.
		// Its own update was refused: the point about that says not to install it by hand.
		$own = GuardNgin_Updates::failure() ? array( GUARDNGIN_BASENAME => 1 ) : array();
		// lane 157: GuardNgin closes the known hole in these by itself, so they are no work for a person. What it reads for that is no part of this check.
		$mine = GuardNgin_Sight::aside( array( 'GuardNgin_Update_Points', 'mine' ) );
		foreach ( array_diff_key( array_intersect_key( $new, $all ), $own, $mine ) as $file => $u ) {
			$to = isset( $u->new_version ) ? $u->new_version : '?';
			if ( self::fits( $all[ $file ]['Name'] . ' ' . $to, $u, $wait ) ) {
				$list[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] . ' > ' . $to;
			} else {
				$late = true;
			}
		}
		// Only what WordPress has compared. It says nothing about a paid plugin without a licence, and GuardNgin has a point of its own.
		$seen = count( array_intersect_key( $all, $new + $same, array_diff_key( $all, array( GUARDNGIN_BASENAME => 1 ) ) ) );
		$left = count( array_diff_key( $all, array( GUARDNGIN_BASENAME => 1 ) ) ) - $seen;
		$fine = $left || ( 1 === $seen && ! $own ) ? $seen . ( $own ? ' other' : '' ) . ( 1 === $seen ? ' plugin is' : ' plugins are' ) . ' up to date' : ( $own ? 'All other plugins are up to date' : 'All ' . $seen . ' plugins are up to date' );
		$rest = $left ? 'WordPress knows nothing about ' . $left . ( 1 === $left ? ' other.' : ' others.' ) : '';
		// Without a list of the plugins there is nothing to say about them. The runner says so. None was compared: updates-unknown says it.
		$one = ! $all || ( isset( $offers->response ) && ! $seen && ! $list && ! $late ) || ( $mine && ! $list && ! $late ) ? null : ( ! isset( $offers->response ) ? $t::item( 'updates-plugins', 'info', 'It could not be checked whether plugins have a new version', self::QUIET ) + array( 'unknown' => 'try' ) : $t::item( 'updates-plugins', $list ? 'ask' : ( $late ? 'info' : 'ok' ), $list ? 'Plugin updates: ' . count( $list ) : ( $late ? 'No plugin update that fits this website' : $fine ), $list ? $t::join( $list, 12 ) . '. Update one at a time and look at the site after each one.' . self::unsaid( $wait ) : ( $late ? '' : $rest ) ) );

		$on  = GuardNgin_Way_Home::$all; // lane 170: who installs which of them.
		$out = array_merge( $out, $on ? GuardNgin_Update_Points::offers( 'plugin', $one ) : array( $one ) );

		$silent = array();
		$known  = 0;
		foreach ( array_diff_key( $all, $new, $same, array( GUARDNGIN_BASENAME => 1 ) ) as $file => $p ) {
			if ( method_exists( $t, 'is_known' ) ? $t::is_known( $file, $p['Version'] ) : in_array( $file, $t::KNOWN, true ) ) {
				++$known;
			} else {
				$silent[] = $p['Name'] . ' ' . $p['Version'];
			}
		}
		$known = $known ? 'WordPress also gets no word about updates for ' . $t::known( $known ) . '. A person may have to install new versions of these.' : '';
		if ( $silent && isset( $offers->response ) ) {
			$out[] = $t::item( 'updates-unknown', 'info', 'No update information: ' . count( $silent ), trim( $t::join( $silent, 12 ) . '. Paid plugin without a valid licence, or removed from wordpress.org. Compare with the website of the maker. ' . $known ) ) + array( 'unknown' => 'never' );
		} elseif ( $known ) {
			$out[] = $t::item( 'updates-unknown', 'ok', 'No unknown plugin without update information', str_replace( 'WordPress also gets', 'WordPress gets', $known ) );
		}

		$themes = array();
		$late   = false;
		$offer  = get_site_transient( 'update_themes' );
		foreach ( isset( $offer->response ) ? (array) $offer->response : array() as $slug => $u ) {
			$theme = wp_get_theme( $slug );
			if ( ! $theme->exists() ) {
				continue;
			}
			if ( self::fits( $theme->get( 'Name' ) . ' ' . $u['new_version'], $u, $wait ) ) {
				$themes[] = $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ' > ' . $u['new_version'];
			} else {
				$late = true;
			}
		}
		$one = ! isset( $offer->response ) ? $t::item( 'updates-themes', 'info', 'It could not be checked whether themes have a new version', self::QUIET ) + array( 'unknown' => 'try' ) : $t::item( 'updates-themes', $themes ? 'ask' : ( $late ? 'info' : 'ok' ), $themes ? 'Theme updates: ' . count( $themes ) : ( $late ? 'No theme update that fits this website' : 'Themes are up to date' ), $t::join( $themes ) . ( $themes ? '.' . self::unsaid( $wait ) : '' ) );
		$out = array_merge( $out, $on ? GuardNgin_Update_Points::offers( 'theme', $one ) : array( $one ), $on ? GuardNgin_Update_Points::more() : array() ); // lane 170
		$out = array_merge( $out, self::too_new( $wait ) );

		$off  = array();
		$stay = array(); // GuardNgin has switched them off, and Undo needs them.
		$kept = GuardNgin_Fixes::kept();
		$both = GuardNgin_Cache_Others::active(); // The point cache-others says what to do with these, and with WP Rocket beside them.
		$next = '';
		$more = ''; // lane missing: Redirection stays for some time after GuardNgin took its redirects over.
		// lane 156: what goes by itself, or stays because a person said so, is not asked here. goes() says when it goes.
		$plan = GuardNgin_Goes::plan();
		$own  = false;
		foreach ( $all as $file => $p ) {
			if ( ! is_plugin_active( $file ) && ! is_plugin_active_for_network( $file ) && GUARDNGIN_BASENAME !== $file ) {
				if ( $both && GuardNgin_Cache_Others::ROCKET === $file ) {
					$next = ' Not counted: ' . $p['Name'] . '. It can take the place of ' . GuardNgin_Cache_Others::names( $both ) . '.';
				} elseif ( GuardNgin_Return_Work::waits_for( $file ) ) {
					continue; // lane back: it comes back, or a point of its own asks about it.
				} elseif ( isset( $kept[ $file ] ) ) {
					$stay[ $file ] = $p['Name'] . ': kept until ' . wp_date( 'Y-m-d', $kept[ $file ] ) . ', so that Undo works';
				} else {
					$say = GuardNgin_Clean_Proof::WORKER === $file ? '' : GuardNgin_Goes::says( $plan, $file, $p['Name'] );
					$own = $own || '' === $say;
					if ( '' !== $say ) {
						list( $off[], $more ) = GuardNgin_Redirect_Move::PLUGIN === $file ? GuardNgin_Redirect_Move::off( $say ) : array( $say, $more );
					}
				}
			}
		}
		$undo = $stay ? implode( '. ', $stay ) . '. Do not delete ' . ( 1 === count( $stay ) ? 'it' : 'them' ) . ' before that day.' : '';
		$off  = array_values( array_filter( $off ) );
		if ( $all && ! $off && $stay && ! $more ) {
			$out[] = $t::item( 'updates-inactive', 'info', 'Plugins that are off and kept for Undo: ' . count( $stay ), $undo . $next );
		} else {
			$out[] = ! $all ? null : $t::item( 'updates-inactive', $off ? 'ask' : 'ok', $off ? 'Plugins that are switched off: ' . count( $off ) : ( $more || $own ? 'No other plugins that are switched off' : 'No plugins that are switched off' ), ltrim( ( $off ? $t::join( $off ) . '. Free plugin: delete. Paid plugin: save a zip first, then delete.' . ( $undo ? ' Not in this number: ' . $undo : '' ) . $next : trim( $next ) ) . ( $more ? ' ' . $more : '' ) ) );
		}

		$out = array_merge( $out, GuardNgin_Return_Work::news() ); // lane back.
		$go  = array();
		foreach ( self::not_needed() as $folder => $why ) {
			if ( GuardNgin_Security_Swap::knows( $folder ) ) {
				continue; // lane security-switch: it has a point of its own, and GuardNgin does it.
			}
			if ( in_array( $folder, GuardNgin_Standard_Install::https_only(), true ) ) {
				continue; // lane https-only: it is no security plugin here, and the website needs it for https.
			}
			foreach ( array_diff_key( $all, $stay, array_flip( $both ) ) as $file => $p ) {
				if ( 0 === strpos( $file, $folder . '/' ) ) {
					$say = GuardNgin_Clean_Proof::WORKER === $file ? '' : GuardNgin_Goes::says( $plan, $file, $p['Name'] ); // lane 156
					if ( '' !== $say ) {
						$go[] = $say . ': ' . $why;
					}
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
		$out[] = self::themes( $plan );
		return $out;
	}

	/**
	 * Newest version of WordPress that is offered here.
	 *
	 * @return array version (empty = it has the newest one), requires_php, asked (false = nobody answered).
	 */
	private static function next_core() {
		$core = get_site_transient( 'update_core' );
		$next = array( 'version' => '', 'requires_php' => '', 'asked' => ! empty( $core->updates ) );
		foreach ( isset( $core->updates ) ? (array) $core->updates : array() as $u ) {
			if ( 'upgrade' === $u->response && version_compare( $u->current, get_bloginfo( 'version' ), '>' ) && version_compare( $u->current, $next['version'] ? $next['version'] : '0', '>' ) ) {
				$next = array( 'version' => $u->current, 'requires_php' => isset( $u->php_version ) ? (string) $u->php_version : '' ) + $next;
			}
		}
		return $next;
	}

	/**
	 * What a new version needs and this website does not have.
	 *
	 * @param array|object|null $offer requires_php and requires, when the maker says it.
	 * @return array PHP and WordPress => needed version, only what is missing.
	 */
	private static function missing( $offer ) {
		$offer = (array) $offer;
		$out   = array();
		// As WordPress does it: a test version of 7.2 counts as 7.2.
		foreach ( array( 'PHP' => array( 'requires_php', PHP_VERSION ), 'WordPress' => array( 'requires', strtok( get_bloginfo( 'version' ), '-' ) ) ) as $what => $x ) {
			$need = isset( $offer[ $x[0] ] ) && is_string( $offer[ $x[0] ] ) ? trim( $offer[ $x[0] ] ) : '';
			if ( '' !== $need && ! GuardNgin_Holes::cmp( $x[1], $need, 'ge' ) ) {
				$out[ $what ] = $need;
			}
		}
		return $out;
	}

	/**
	 * Does a new version run on this website? When not, or when nobody says it, it is put in the list.
	 *
	 * @param string       $name  Name and new version.
	 * @param array|object $offer Offer.
	 * @param array        $wait  PHP and WordPress: name => needed version. silent: names.
	 * @return bool
	 */
	private static function fits( $name, $offer, &$wait ) {
		$missing = self::missing( $offer );
		foreach ( $missing as $what => $version ) {
			$wait[ $what ][ $name ] = $version;
		}
		$offer = (array) $offer;
		if ( empty( $offer['requires_php'] ) && empty( $offer['requires'] ) && ! isset( $offer['version'] ) ) {
			$wait['silent'][] = $name;
		}
		return ! $missing;
	}

	/**
	 * Updates whose maker does not say which PHP and WordPress they need, as the end of a detail. Then the list is empty.
	 *
	 * @param array $wait From fits().
	 * @return string
	 */
	private static function unsaid( &$wait ) {
		$names          = isset( $wait['silent'] ) ? $wait['silent'] : array();
		$wait['silent'] = array();
		return $names ? ' Not known which PHP and WordPress they need, look at the website of the maker first: ' . GuardNgin_Tools::join( $names, 12 ) . '.' : '';
	}

	/**
	 * Updates that must wait, and what they need.
	 *
	 * @param array $wait From fits().
	 * @return array
	 */
	private static function too_new( $wait ) {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$most = array();
		$text = array();
		foreach ( array( 'PHP', 'WordPress' ) as $what ) {
			$most[ $what ] = '0';
			$text[ $what ] = array();
			foreach ( isset( $wait[ $what ] ) ? $wait[ $what ] : array() as $name => $v ) {
				$most[ $what ]   = GuardNgin_Holes::cmp( $v, $most[ $what ], 'gt' ) ? $v : $most[ $what ];
				$text[ $what ][] = $name . ' needs ' . $what . ' ' . $v;
			}
		}
		if ( $text['PHP'] ) {
			$out[] = $t::item( 'updates-need-php', 'ask', 'Updates that need a newer PHP: ' . count( $text['PHP'] ), $t::join( $text['PHP'], 12 ) . '. This website has PHP ' . PHP_VERSION . '. Do not install them before that. Ask the hosting company for PHP ' . $most['PHP'] . ' or newer, after a backup.' );
		}
		if ( $text['WordPress'] ) {
			$out[] = $t::item( 'updates-need-wordpress', 'ask', 'Updates that need a newer WordPress: ' . count( $text['WordPress'] ), $t::join( $text['WordPress'], 12 ) . '. This website has WordPress ' . get_bloginfo( 'version' ) . '. First update WordPress to ' . $most['WordPress'] . ' or newer: Dashboard > Updates.' );
		}
		return $out;
	}

	/**
	 * Known holes. One point for each plugin or theme, with the version that solves it in its name: when somebody ignores
	 * a hole, the next one in the same plugin is seen again. Also one that the same version solves, by its number.
	 *
	 * @return array
	 */
	public static function holes() {
		// lane 157: which version closes each hole? When there is more to ask than fits into one request, this step comes again.
		GuardNgin_Way_Home::load();
		if ( null === GuardNgin_Sight::aside( array( 'GuardNgin_Update_Holes', 'look' ) ) ) {
			return null;
		}
		GuardNgin_Update_Points::forget();
		$t    = 'GuardNgin_Tools';
		$next = self::next_core();
		$by   = array( 'hit' => array(), 'ok' => array(), 'unlisted' => array(), 'private' => array(), 'child' => array(), 'numbers' => array(), 'unclear' => array(), 'unasked' => array() );
		$out  = array();
		foreach ( GuardNgin_Holes::compare() as $x ) {
			// Of the themes only child themes are not asked for.
			$state          = 'private' === $x['state'] && 'theme' === $x['kind'] ? 'child' : $x['state'];
			$by[ $state ][] = 'hit' === $state ? $x : trim( $x['name'] . ' ' . $x['version'] );
		}
		foreach ( $by['hit'] as $x ) {
			$fix = 'core' === $x['kind'] ? $next['version'] : $x['fix'];
			$fit = '';
			foreach ( self::missing( 'core' === $x['kind'] ? $next : $x['offer'] ) as $what => $v ) {
				$fit .= ' It needs ' . $what . ' ' . $v . ' first.';
			}
			$ids = $x['ids'] ? ' Number of the hole: ' . $t::join( $x['ids'], 3 ) . '.' : '';
			$say = 'No version that solves this is known yet. Switch it off or replace it.';
			if ( 'core' === $x['kind'] ) {
				$say = $fix ? 'Update to ' . $fix . ': Dashboard > Updates. Backup first.' . $fit : 'No newer version is ready yet. Look at Dashboard > Updates every day.';
			} elseif ( $fix ) {
				$get = $x['new'] && GuardNgin_Holes::cmp( $x['new'], $fix, $x['after'] ? 'gt' : 'ge' );
				$say = ( $x['after'] ? 'It needs a version newer than ' . $fix : 'Solved in version ' . $fix ) . '. ' . ( $get ? 'Version ' . $x['new'] . ' is ready: Dashboard > Updates. Backup first.' . $fit : 'WordPress does not offer it here. Get it from the maker, or switch this off.' );
			}
			$one   = $t::item( 'updates-hole-' . sanitize_key( str_replace( '.', '-', $x['kind'] . '-' . ( 'core' === $x['kind'] ? '' : $x['slug'] . '-' ) . ( $fix ? $fix : 'no-fix' ) ) ), 'ask', 'Known security hole: ' . $x['name'] . ' ' . $x['version'], $say . $ids ) + GuardNgin_Ignored::exact( array( $x['ids'] ) );
			// lane 157: what it reads for that is no part of this check.
			$out[] = GuardNgin_Sight::aside(
				static function () use ( $one, $x, $fit ) {
					return GuardNgin_Update_Points::hole( $one, $x + array( 'fit' => $fit ) );
				}
			);
		}
		if ( ! $by['hit'] && $by['ok'] ) {
			$out[] = $t::item( 'updates-holes', 'ok', 'No known security holes in ' . count( $by['ok'] ) . ' that could be compared', 'WordPress, plugins and themes, also switched-off ones. Public list: wpvulnerability.net.' );
		}
		if ( $by['unlisted'] ) {
			$out[] = $t::item( 'updates-holes-unlisted', 'info', 'Not in the list of known holes: ' . count( $by['unlisted'] ), $t::join( $by['unlisted'], 12 ) . '. Nobody has reported a hole there, or nobody has looked.' );
		}
		if ( $by['private'] || $by['child'] ) {
			$say   = array(
				$by['private'] ? 'Plugins: ' . $t::join( $by['private'], 12 ) . '. Look who made them. A plugin from wordpress.org is only here when it has no readme.' : '',
				$by['child'] ? 'Child theme: ' . $t::join( $by['child'], 12 ) . '. That is normal: it is made for one website, and gets no updates.' : '',
				'The names were not sent to the public lists.',
			);
			$out[] = $t::item( 'updates-holes-private', 'info', 'Not checked, looks made for this website: ' . count( array_merge( $by['private'], $by['child'] ) ), implode( ' ', array_filter( $say ) ) ) + array( 'unknown' => 'never' );
		}
		$odd = array_merge( $by['numbers'], $by['unclear'] );
		if ( $odd ) {
			$out[] = $t::item( 'updates-holes-numbers', 'info', 'Known holes cannot be compared: ' . count( $odd ), $t::join( $odd, 12 ) . '. The version numbers here are not the ones in the list, often because it is the paid version. Look at the website of the maker.' ) + array( 'unknown' => 'never' );
		}
		if ( $by['unasked'] ) {
			$out[] = self::silent( $t::item( 'updates-holes-unasked', 'ask', 'Not checked for known holes: ' . count( $by['unasked'] ), $t::join( $by['unasked'], 12 ) . '. ' ) + array( 'unknown' => 'try' ), 'list', 'The public list (wpvulnerability.net) or wordpress.org' );
		}
		return array_merge( $out, GuardNgin_Sight::aside( array( 'GuardNgin_Update_Points', 'holes' ) ) /* lane 157 */, self::alone() );
	}

	/**
	 * Plugins that nobody looks after.
	 *
	 * @return array
	 */
	private static function alone() {
		$t   = 'GuardNgin_Tools';
		$a   = GuardNgin_Holes::alone();
		$out = array();
		foreach ( $a['closed'] as $x ) {
			$bad   = $x['same'] && 'security-issue' === $x['info']['why'];
			$say   = 'Closed' . ( $x['info']['since'] ? ' since ' . $x['info']['since'] : '' ) . '. Reason: ' . ( $x['info']['say'] ? $x['info']['say'] : 'not published yet, it can be a security hole' ) . '. ';
			$out[] = $t::item( 'updates-closed-' . sanitize_key( str_replace( '.', '-', $x['slug'] . ( $bad ? '-security' : '' ) ) ), 'ask', ( $bad ? 'Closed for a security reason: ' : 'Closed on wordpress.org: ' ) . $x['name'], $say . ( $x['same'] ? 'It gets no updates any more. Replace it, then delete it.' : 'There it is called ' . $x['info']['name'] . '. When this is another plugin with the same folder name, ignore this point.' ) );
		}
		$old = array();
		foreach ( $a['old'] as $x ) {
			$old[] = $x['name'] . ' (' . wp_date( 'Y-m-d', $x['info']['changed'] ) . ')';
		}
		if ( $old ) {
			$out[] = $t::item( 'updates-old', 'ask', 'Plugins without an update for two years: ' . count( $old ), $t::join( $old, 12 ) . '. Look for a plugin that somebody still looks after.' );
		} elseif ( $a['fine'] ) {
			$out[] = $t::item( 'updates-old', 'ok', 'Plugins from wordpress.org that somebody looks after: ' . $a['fine'] );
		}
		if ( $a['unasked'] ) {
			$out[] = self::silent( $t::item( 'updates-old-unasked', 'ask', 'Not known if somebody looks after them: ' . count( $a['unasked'] ), $t::join( $a['unasked'], 12 ) . '. ' ) + array( 'unknown' => 'try' ), 'org', 'wordpress.org' );
		}
		return $out;
	}

	/**
	 * Add to a point that a server did not answer, and since when.
	 *
	 * @param array  $item  Point.
	 * @param string $which list or org.
	 * @param string $who   Server.
	 * @return array
	 */
	private static function silent( $item, $which, $who ) {
		$last            = GuardNgin_Holes::last( $which );
		$item['detail'] .= $who . ' did not answer. Last answer: ' . ( $last ? wp_date( 'Y-m-d', $last ) : 'never' ) . '. The next round asks again. When this stays, ask the hosting company if the server may call other websites.';
		return $item;
	}

	/**
	 * Could GuardNgin update itself? WordPress does not email anybody about this plugin, so it must be seen here.
	 *
	 * @return array
	 */
	public static function itself() {
		return array_merge( GuardNgin_Tools::item( 'updates-itself', 'ok', '' ), GuardNgin_Updates::point() );
	}

	/**
	 * Keep the active theme, its parent, and one default theme.
	 *
	 * @param array|null $plan lane 156: see GuardNgin_Goes::plan().
	 * @return array
	 */
	private static function themes( $plan ) {
		$t       = 'GuardNgin_Tools';
		$all     = GuardNgin_Sight::themes();
		if ( ! $all ) {
			return null; // The runner says that nobody knows.
		}
		$keep    = array( get_stylesheet(), get_template() );
		$default = class_exists( 'WP_Theme' ) ? WP_Theme::get_core_default_theme() : false;
		$fall    = $default ? $default->get_stylesheet() : '';
		$extra   = array();
		$own     = false; // lane 156
		foreach ( $all as $slug => $theme ) {
			if ( ! in_array( $slug, $keep, true ) && $slug !== $fall ) {
				$extra[] = GuardNgin_Goes::says( $plan, (string) $slug, $theme->get( 'Name' ) );
				$own     = $own || '' === end( $extra );
			}
		}
		$extra = array_values( array_filter( $extra ) );
		if ( $extra ) {
			return $t::item( 'updates-extra-themes', 'ask', 'Themes that are not used: ' . count( $extra ), $t::join( $extra ) . '. Keep the active theme and the newest default theme.' );
		}
		if ( $own && $fall ) {
			return $t::item( 'updates-extra-themes', 'ok', 'No other themes that are not used' ); // lane 156: goes() names the ones that go.
		}
		return $t::item( 'updates-extra-themes', $fall ? 'ok' : 'info', $fall ? 'Themes: active, and one default (' . $default->get( 'Name' ) . ')' : 'No default theme as a fallback', $fall ? '' : 'When the active theme breaks, WordPress has nothing to fall back on.' );
	}
}
