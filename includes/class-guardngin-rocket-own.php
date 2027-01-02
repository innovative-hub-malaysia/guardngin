<?php
/**
 * Settings of WP Rocket that GuardNgin changes by itself or with one button, each one with a look at the pages before and after, and with Undo.
 *
 * WP Rocket writes two files when its settings are saved: its lines in .htaccess, and a small PHP file that answers before WordPress is there.
 * None of the settings here stands in one of them. So GuardNgin does not let it write them: without a licence it would take its lines out of
 * .htaccess, and a PHP that is killed in the middle of the small file leaves a website that does not open.
 *
 * Critical CSS for phones: WP Rocket shows a page first with a short list of rules and loads the CSS files later. That list can hold the widths
 * of a computer. What can be read of it without a browser is in GuardNgin_Page_Css.
 *
 * Combined CSS: WP Rocket puts the one file at the top of a page, in front of all other CSS. Without it every file is at its own place again, and
 * of two equal rules the last one wins. So GuardNgin does it by itself only where no other CSS stands between the files.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-page-css.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Rocket_Own
 */
class GuardNgin_Rocket_Own {

	/** The settings of WP Rocket. */
	const OPTION = 'wp_rocket_settings';

	/** Fix => setting => value. */
	const SETS = array(
		'rocket-combine' => array( 'minify_concatenate_css' => 0 ),
		'rocket-sizes'   => array( 'image_dimensions' => 1 ),
		'rocket-phones'  => array( 'async_css' => 0, 'async_css_mobile' => 0, 'optimize_css_delivery' => 0 ),
	);

	/** What is good after it. */
	const DONE = array(
		'rocket-combine' => 'WP Rocket does not put all CSS files into one any more. The combined files that are there already stay on the disk.',
		'rocket-sizes'   => 'WP Rocket writes the size of an image into the page where it is missing. So the page does not jump while it loads.',
		'rocket-phones'  => 'WP Rocket does not load the CSS later any more. Every page comes with its whole design at once.',
	);

	/** So many pages are looked at, the home page for computers and the one for phones too. */
	const PAGES = 4;

	/** Why a person has to do it. */
	const NO_PHONE = 'no page for phones opened';

	/**
	 * Can GuardNgin change the settings here?
	 *
	 * @return string Empty = yes, else why not.
	 */
	public static function not() {
		if ( ! GuardNgin_Tools::active( 'wp-rocket/wp-rocket.php' ) || ! function_exists( 'rocket_clean_domain' ) ) {
			return 'WP Rocket is not active.';
		}
		if ( is_multisite() ) {
			return 'In a network of websites GuardNgin does not change WP Rocket.';
		}
		return self::settings() ? '' : 'The settings of WP Rocket cannot be read.';
	}

	/**
	 * The settings, as they are in the database now.
	 *
	 * @return array
	 */
	private static function settings() {
		$all = GuardNgin_Lock::fresh( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * What is different from this fix?
	 *
	 * @param string $fix Fix.
	 * @return array Setting => value of now. Empty = nothing to do, or this version of WP Rocket does not know it.
	 */
	private static function old( $fix ) {
		$s   = self::settings();
		$out = array();
		foreach ( self::SETS[ $fix ] as $name => $value ) {
			if ( isset( $s[ $name ] ) && (int) (bool) $s[ $name ] !== $value ) {
				$out[ $name ] = $s[ $name ];
			}
		}
		if ( 'rocket-phones' === $fix ) {
			if ( ! isset( $out['async_css'] ) ) {
				return array(); // The one for phones alone does nothing, and a new WP Rocket has it.
			}
			if ( ! empty( $s['remove_unused_css'] ) ) {
				unset( $out['optimize_css_delivery'] ); // The same switch is above "Remove unused CSS".
			}
		}
		return $out;
	}

	/**
	 * The point that needs no look at a page. The one for combined CSS is in combine().
	 *
	 * @param bool $list join 160: does the caller have a list with the setting for combined CSS too? Only then it is asked for.
	 * @return array Setting => item, null = another step says something about this setting.
	 */
	public static function points( $list = true ) {
		$t   = 'GuardNgin_Tools';
		$out = array();
		if ( self::not() ) {
			return $out;
		}
		if ( $list && self::old( 'rocket-combine' ) && self::opens() ) {
			$out['minify_concatenate_css'] = null;
		}
		if ( self::old( 'rocket-sizes' ) ) {
			$out['image_dimensions'] = $t::item( 'speed-rocket-sizes', 'fix', 'WP Rocket does not add the missing sizes of images', 'Without the sizes the page jumps while it loads. GuardNgin switches it on when no image can change its shape by that, and looks at the pages before and after.', 'rocket-sizes' );
		}
		return $out;
	}

	// ---------------------------------------------------------------- Combined CSS.

	/**
	 * Does one of the pages open? Without one combine() sees nothing, and then the setting stays in the list of speed-rocket.
	 *
	 * @return bool
	 */
	private static function opens() {
		foreach ( self::pages() as $page ) {
			if ( 200 === self::look( $page )['code'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Step: does WP Rocket put all CSS files into one, and can GuardNgin stop it by itself?
	 *
	 * @return array Items.
	 */
	public static function combine() {
		$t = 'GuardNgin_Tools';
		if ( self::not() || ! self::old( 'rocket-combine' ) ) {
			return array();
		}
		$one   = false; // Newer versions keep the setting and do nothing with it.
		$why   = '';
		$phone = false;
		$seen  = false;
		foreach ( self::pages() as $page ) {
			$r = self::look( $page, 'order' );
			if ( 200 !== $r['code'] ) {
				continue;
			}
			$seen  = true;
			$phone = $phone || $page[1];
			if ( in_array( '*', array_column( (array) $r['say']['order'], 0 ), true ) ) {
				$one = true;
				$why = self::moves( self::plain( $page ), $r['say']['order'] );
				if ( $why ) {
					break;
				}
			}
		}
		if ( ! $seen ) {
			// The next night again, and not in a week.
			return array( $t::item( 'speed-rocket-combine', 'info', 'It could not be checked whether WP Rocket puts all CSS files into one', 'No page of the website opened for the check.' ) + array( 'unknown' => 'try' ) );
		}
		if ( ! $one ) {
			return array();
		}
		$why  = $why || $phone ? $why : self::NO_PHONE;
		// The first sentence is also the one of words.json: the dashboard says nothing twice.
		$what = 'A visitor who goes to another kind of page loads the whole design again. ';
		$look = ' Look at the website once afterwards.';
		return array(
			$why
			? $t::item( 'speed-rocket-combine', 'ask', 'WP Rocket puts all CSS files into one', $what . 'GuardNgin does not switch it off by itself, because ' . $why . '.' . $look, 'rocket-combine' )
			: $t::item( 'speed-rocket-combine', 'fix', 'WP Rocket puts all CSS files into one', $what . 'GuardNgin switches it off and tests the website.' . $look, 'rocket-combine' ),
		);
	}

	/**
	 * The CSS of a page without WP Rocket.
	 *
	 * @param array $page Address, and is it for a phone?
	 * @return array|null See GuardNgin_Page_Css::order(). Null = not known.
	 */
	private static function plain( $page ) {
		$r = self::look( array( add_query_arg( 'nowprocket', '1', $page[0] ), $page[1] ), 'order' );
		return 200 === $r['code'] ? $r['say']['order'] : null;
	}

	/**
	 * Could another rule win when every file is at its own place again?
	 *
	 * @param array|null $plain CSS of the page without WP Rocket, in its order.
	 * @param array|null $now   CSS of the page with the one file.
	 * @return string Empty = no, else why nobody can be sure.
	 */
	private static function moves( $plain, $now ) {
		if ( null === $plain || null === $now ) {
			return 'it could not read the CSS of a page';
		}
		$files = array_values( array_filter( array_column( $plain, 0 ) ) );
		$here  = array_filter( array_column( $now, 0 ) );
		$in    = array_diff( $files, $here ); // These went into the one file.
		if ( in_array( '*', $files, true ) || in_array( '*', $here, true ) === ! $in || array_diff( $here, $files, array( '*' ) ) ) {
			return 'it could not see which files went into it';
		}
		if ( count( $files ) !== count( array_unique( $files ) ) ) {
			return 'a page names a CSS file twice';
		}
		return self::between( $plain, $in ) ? 'the order of the design rules can change here' : '';
	}

	/**
	 * Does other CSS stand in front of one of these files? What is only for paper does not count.
	 *
	 * @param array $order See GuardNgin_Page_Css::order().
	 * @param array $files Files.
	 * @return bool
	 */
	private static function between( $order, $files ) {
		$other = false;
		foreach ( $order as $one ) {
			if ( in_array( $one[0], $files, true ) ) {
				if ( $other ) {
					return true;
				}
			} else {
				$other = $other || ! $one[1];
			}
		}
		return false;
	}

	/**
	 * How many files at the top of a page must have no other CSS between them after the change?
	 *
	 * @param array $plain CSS of the page without WP Rocket.
	 * @param array $now   CSS of the page with the one file.
	 * @return int
	 */
	private static function top( $plain, $now ) {
		$files = array_values( array_filter( array_column( $plain, 0 ) ) );
		$in    = array_diff( $files, array_column( $now, 0 ) );
		return $in ? max( array_keys( $in ) ) + 1 : 0;
	}

	/**
	 * The files of a page in their order, as one short text.
	 *
	 * @param array|null $order See GuardNgin_Page_Css::order().
	 * @return string Empty = not known, or WP Rocket has put them into one.
	 */
	private static function files( $order ) {
		$files = array_filter( array_column( (array) $order, 0 ) );
		return null === $order || in_array( '*', $files, true ) ? '' : md5( implode( "\n", $files ) );
	}

	// ---------------------------------------------------------------- Phones.

	/**
	 * Step: does the critical CSS make a page too narrow on a phone?
	 *
	 * @return array Items.
	 */
	public static function phones() {
		$t = 'GuardNgin_Tools';
		if ( self::not() || ! self::old( 'rocket-phones' ) ) {
			return array();
		}
		$list  = array();
		$parts = array(); // What is narrow there. Nobody reads that on the dashboard: it is only in the saved result.
		$seen  = 0; // Pages of which GuardNgin could compare everything.
		$all   = 0;
		foreach ( self::some() as $url ) {
			$r  = $t::get( $url, array( 'user-agent' => GuardNgin_Page_Css::phone() ) );
			$is = 200 === $r['code'] ? GuardNgin_Page_Css::narrow( $r['body'] ) : array( 'parts' => array(), 'whole' => false );
			if ( null === $is ) {
				continue; // This page has its CSS at once.
			}
			++$all;
			$seen += $is['whole'] ? 1 : 0;
			foreach ( array_slice( $is['parts'], 0, 1, true ) as $selector => $w ) {
				$list[]  = $url;
				$parts[] = $url . ': ' . $w[0] . ( '' === $w[1] ? ', and the design itself has this width only for larger screens' : ' in place of ' . $w[1] ) . ' (' . GuardNgin_Text::short( $selector ) . ')';
			}
		}
		if ( $list ) {
			return array( $t::item( 'speed-phones', 'ask', 'Pages that can be too narrow on a phone: ' . count( $list ), $t::join( $list, 5 ) . '. WP Rocket shows a page first with a short list of design rules, and this list does not fit a phone. After the fix, pages can take a moment longer to appear.', 'rocket-phones' ) + array( 'who' => 'you', 'parts' => $parts ) );
		}
		if ( ! $all ) {
			return array();
		}
		return array(
			$t::tip(
				'speed-css-later',
				'WP Rocket loads the design of a page after the page itself',
				( $seen === $all ? 'GuardNgin compared the widths on ' . $all . ( 1 === $all ? ' page' : ' pages' ) . ' and found nothing wrong, but only a look at a phone shows it for sure.' : 'GuardNgin could not read all CSS files of these pages, so it cannot say if they are right on a phone.' ) . ' By hand: WP Rocket > File Optimization > Optimize CSS delivery.',
				'The setting "Load CSS asynchronously" shows a page sooner, but on some websites parts of it are too narrow on a phone. Open one page of each kind on your phone. Does something look wrong? This button switches the setting off, tests the pages, and has an Undo.',
				'rocket-phones'
			),
		);
	}

	/**
	 * Pages of a different kind. A product first: its page has columns.
	 *
	 * @return array Addresses, the home page is the first one.
	 */
	private static function some() {
		$all = GuardNgin_Tools::sample_pages();
		return array_values( array_unique( array_slice( array_merge( array_intersect_key( $all, array( 'home' => 1 ) ), array_intersect_key( $all, array( 'product' => 1 ) ), array_intersect_key( $all, array( 'page' => 1 ) ), $all ), 0, 3 ) ) );
	}

	/**
	 * Pages that are looked at before and after a change.
	 *
	 * @return array Each: address, is it for a phone?
	 */
	private static function pages() {
		$all = self::some();
		$out = array( array( $all[0], false ) );
		foreach ( $all as $url ) {
			$out[] = array( $url, true ); // The saved page for phones is another one.
		}
		return array_slice( $out, 0, self::PAGES );
	}

	// ---------------------------------------------------------------- Change.

	/**
	 * Do one of them.
	 *
	 * @param string $fix  Fix.
	 * @param bool   $auto Nobody pressed a button.
	 * @return array ok, message, old, new, later.
	 */
	public static function set( $fix, $auto = false ) {
		return GuardNgin_Htaccess::work(
			$fix,
			static function () use ( $fix, $auto ) {
				$old = GuardNgin_Steps::step(
					'where',
					static function () use ( $fix ) {
						$not = self::not();
						return $not ? $not : self::old( $fix );
					}
				);
				if ( ! is_array( $old ) || ! $old ) {
					return array( 'ok' => false, 'message' => ( $old ? $old : 'This setting of WP Rocket is right already.' ) . ' Nothing was changed.' );
				}
				$pages = GuardNgin_Steps::step(
					'pages',
					static function () {
						return self::pages();
					}
				);
				$see = array();
				$css = 'rocket-combine' === $fix;
				foreach ( $pages as $n => $one ) {
					$r = self::look( $one, $css ? 'order' : ( 'rocket-sizes' === $fix ? 'images' : '' ) );
					if ( 200 === $r['code'] && '' !== $r['say']['pressed'] ) {
						return array( 'ok' => false, 'message' => 'An image could change its shape, because ' . $r['say']['pressed'] . '. So nothing was changed. Somebody can try it under WP Rocket > Media, and look at the images after it.' );
					}
					if ( 200 === $r['code'] ) {
						$plain = $css ? self::plain( $one ) : null;
						$why   = $css ? self::moves( $plain, $r['say']['order'] ) : '';
						if ( $auto && $why ) {
							return self::no( 'GuardNgin does not do this by itself here, because ' . $why . '. Nothing was changed.' );
						}
						$see[] = array( $one[0], $one[1], $r['say']['title'], $r['say']['end'], $r['say']['css'], self::files( $plain ), $css && ! $why ? self::top( $plain, $r['say']['order'] ) : 0 );
					} elseif ( ! $n ) {
						return self::no( 'GuardNgin could not open the home page, so nothing was changed.', $r );
					}
				}
				if ( $auto && ! array_filter( array_column( $see, 1 ) ) ) {
					return self::no( 'GuardNgin does not do this by itself here, because ' . self::NO_PHONE . '. Nothing was changed.' );
				}
				$new = array( 'set' => array_intersect_key( self::SETS[ $fix ], $old ), 'see' => $see );
				$not = GuardNgin_Steps::change(
					$old,
					$new,
					static function () use ( $new ) {
						self::write( $new['set'] );
					}
				);
				return $not ? self::no( GuardNgin_Rocket_Look::NOT[ $not ] ) : self::test( $old, $new );
			}
		);
	}

	/**
	 * Open a page as a visitor does, at its real address: WP Rocket leaves a page with something behind its address as it is.
	 *
	 * @param array  $one  Address, and is it for a phone?
	 * @param string $more "images" = would an image change its shape? "order" = the CSS files in their order.
	 * @return array See GuardNgin_Steps::ask(). say = title, end, css, later, lost, pressed, order.
	 */
	private static function look( $one, $more = '' ) {
		return GuardNgin_Steps::ask(
			$one[0],
			static function ( $r ) use ( $more ) {
				$html = $r['body'];
				preg_match_all( '~(?:href|src)\s*=\s*["\']([^"\']+/cache/min/[^"\']+\.css)\b~i', $html, $m );
				$lost = false;
				foreach ( array_unique( $m[1] ) as $url ) {
					$file = GuardNgin_Page_Css::on_disk( WP_Http::make_absolute_url( $url, home_url( '/' ) ) );
					$lost = $lost || ( '' !== $file && ! GuardNgin_Sight::is_file( $file ) );
				}
				return array(
					'title'   => preg_match( '~<title[^>]*>(.*?)</title>~is', $html, $t ) ? md5( trim( $t[1] ) ) : '',
					'end'     => false !== stripos( $html, '</html>' ),
					'css'     => (bool) preg_match( '~<style\b|<link\b[^>]*stylesheet~i', $html ),
					'later'   => false !== strpos( $html, 'id="rocket-critical-css"' ) || false !== strpos( $html, 'data-rocket-async' ),
					'lost'    => $lost,
					'pressed' => 'images' === $more ? GuardNgin_Page_Css::pressed( $html ) : '',
					'order'   => 'order' === $more ? GuardNgin_Page_Css::order( $html ) : null,
				);
			},
			array( 'redirection' => 1 ) + ( $one[1] ? array( 'user-agent' => GuardNgin_Page_Css::phone() ) : array() )
		);
	}

	/**
	 * Save settings, and delete the saved pages. The files that WP Rocket made from the CSS stay: a page that somebody has open still asks for
	 * them, and an Undo too.
	 *
	 * @param array $values Setting => value.
	 */
	private static function write( $values ) {
		$s = self::settings();
		if ( ! $s ) {
			return;
		}
		$s = array_merge( $s, $values );
		// WP Rocket changes more than it was given. Only the names of its files and its licence come from it.
		$own  = array_flip( array( 'minify_css_key', 'minify_js_key', 'consumer_key', 'consumer_email', 'secret_key', 'license' ) );
		$only = static function ( $new ) use ( $s, $own ) {
			return is_array( $new ) ? array_intersect_key( $new, $own ) + $s : $s;
		};
		$hook = 'update_option_' . self::OPTION;
		// When PHP is killed before the saved pages are gone, a later request deletes them. First of all, because another plugin can stop it here,
		// and then no filter below may be left.
		update_option( GuardNgin_Clock::CLEARING, time() . '|0', true );
		add_filter( 'pre_update_option_' . self::OPTION, $only, PHP_INT_MAX );
		// In wp-admin WP Rocket looks at its licence when it is saved, and asks its own server when it does not like it. The values are its own
		// ones from the database, so they need no cleaning.
		$all   = get_registered_settings();
		$clean = isset( $all[ self::OPTION ]['sanitize_callback'] ) ? $all[ self::OPTION ]['sanitize_callback'] : null;
		$clean = $clean && remove_filter( 'sanitize_option_' . self::OPTION, $clean ) ? $clean : null;
		$has   = remove_action( $hook, 'rocket_after_save_options', 10 );
		add_filter( 'rocket_generate_advanced_cache_file', '__return_false', 999 );
		// Its critical CSS stays on the disk as it is. With an Undo it would delete it and ask its own server for a new one.
		add_filter( 'do_rocket_critical_css_generation', '__return_false', 999 );
		try {
			update_option( self::OPTION, $s );
		} finally {
			remove_filter( 'pre_update_option_' . self::OPTION, $only, PHP_INT_MAX );
			remove_filter( 'rocket_generate_advanced_cache_file', '__return_false', 999 );
			remove_filter( 'do_rocket_critical_css_generation', '__return_false', 999 );
			$clean && add_filter( 'sanitize_option_' . self::OPTION, $clean );
			$has && add_action( $hook, 'rocket_after_save_options', 10, 2 );
		}
		GuardNgin_Fixes::rocket_pages();
		delete_option( GuardNgin_Clock::CLEARING );
		if ( isset( $values['async_css'] ) && class_exists( 'GuardNgin_Standard', false ) ) {
			GuardNgin_Standard::saw( 'rocket', array( 'async_css' => $values['async_css'] ) ); // join 160: else it says that somebody has changed it.
		}
		do_action( 'rocket_options_changed', $s ); // As WP Rocket does it. It begins with its new pages then.
	}

	/**
	 * PHP was killed in the middle of it: set the new values and look at the pages.
	 *
	 * @param array $old  Setting => value.
	 * @param array $new  set, see.
	 * @param bool  $back The test breaks off every time: only put the old values back.
	 * @return array ok, message, old, new, later.
	 */
	public static function finish( $old, $new, $back ) {
		if ( self::not() ) {
			return array( 'ok' => false, 'message' => self::not() . ' Nothing was tested.' );
		}
		if ( $back ) {
			self::restore( $old, $new );
			return self::no( 'The test broke off every time. So the old values are back.' );
		}
		self::write( $new['set'] );
		return self::test( $old, $new );
	}

	/**
	 * The new values are there. Are the pages as good as before?
	 *
	 * @param array $old See finish().
	 * @param array $new See finish().
	 * @return array ok, message, old, new, later.
	 */
	private static function test( $old, $new ) {
		$fix = '';
		foreach ( self::SETS as $id => $set ) {
			$fix = array_intersect_key( $set, $new['set'] ) ? $id : $fix;
		}
		$why = array_diff_assoc( array_map( 'intval', $new['set'] ), array_map( 'intval', array_intersect_key( self::settings(), $new['set'] ) ) ) ? 'WP Rocket did not keep the new value.' : '';
		$r   = null;
		$css = 'rocket-combine' === $fix ? 'order' : '';
		foreach ( $why ? array() : $new['see'] as $one ) {
			$r   = self::look( $one, $css );
			$why = self::worse( $r, $one, $fix );
			if ( $why && ( $r['code'] || ! GuardNgin_Steps::is_on() ) ) {
				$r   = self::look( $one, $css ); // Once can be a page in the middle of a change.
				$why = self::worse( $r, $one, $fix );
			}
			if ( $why ) {
				break;
			}
		}
		if ( $why ) {
			self::restore( $old, $new );
			return self::no( $why . ' So the old values are back.', $r );
		}
		$n     = count( $new['see'] );
		$phone = count( array_filter( array_column( $new['see'], 1 ) ) );
		return array( 'ok' => true, 'message' => self::DONE[ $fix ] . ' GuardNgin looked at ' . $n . ( 1 === $n ? ' page' : ' pages' ) . ' before and after: ' . ( $n - $phone ) . ' as a computer, ' . $phone . ' as a phone.' . ( $phone ? '' : ' No page opened as a phone, so look at the website on your phone.' ) . ' It cannot see what a browser shows, so look at the website once.', 'old' => $old, 'new' => $new );
	}

	/**
	 * What is worse than before?
	 *
	 * @param array  $r   Answer of look().
	 * @param array  $one Address, for a phone, title, end, css, its CSS files without WP Rocket, so many of them with nothing between them.
	 * @param string $fix Fix.
	 * @return string Empty = nothing.
	 */
	private static function worse( $r, $one, $fix ) {
		if ( 200 !== $r['code'] ) {
			return 'A page did not open after the change.';
		}
		$is = $r['say'];
		if ( $is['title'] !== $one[2] || ( $one[3] && ! $is['end'] ) ) {
			return 'A page was not the same after the change.';
		}
		if ( ( $one[4] && ! $is['css'] ) || $is['lost'] ) {
			return 'After the change a page named a CSS file that is not there.';
		}
		if ( ! empty( $one[5] ) && self::files( $is['order'] ) !== $one[5] ) {
			return 'After the change a page did not have the same CSS files in the same order as without WP Rocket.';
		}
		if ( ! empty( $one[6] ) && self::between( $is['order'], array_slice( array_filter( array_column( $is['order'], 0 ) ), 0, $one[6] ) ) ) {
			return 'After the change other CSS stood between the CSS files of a page.';
		}
		return 'rocket-phones' === $fix && $is['later'] ? 'WP Rocket still loads the CSS later.' : '';
	}

	/**
	 * Put the old values back, only where the value of GuardNgin is still there.
	 *
	 * @param array $old Setting => value.
	 * @param array $new set.
	 * @return bool Was there one?
	 */
	private static function restore( $old, $new ) {
		$s    = self::settings();
		$back = array();
		foreach ( array_intersect_key( $new['set'], $old ) as $name => $value ) {
			if ( isset( $s[ $name ] ) && (int) $s[ $name ] === (int) $value ) {
				$back[ $name ] = $old[ $name ];
			}
		}
		$back && self::write( $back );
		return (bool) $back;
	}

	/**
	 * Undo.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		$not = self::not();
		if ( ! $not && ! array_diff_assoc( array_map( 'intval', $line['old'] ), array_map( 'intval', array_intersect_key( self::settings(), $line['old'] ) ) ) ) {
			return array( 'ok' => true, 'message' => 'The old values are there already.' ); // PHP was killed in the first Undo.
		}
		if ( $not || ! self::restore( $line['old'], $line['new'] ) ) {
			return array( 'ok' => false, 'message' => ( $not ? $not : 'Somebody changed this setting of WP Rocket again after this fix.' ) . ' Nothing was put back.' );
		}
		return array( 'ok' => true, 'message' => 'The old values are back, and the saved pages were deleted.' );
	}

	/**
	 * It did not work, and it is tried again. Without an answer of the website nobody knows.
	 *
	 * @param string     $message What a person reads.
	 * @param array|null $r       The last answer.
	 * @return array
	 */
	private static function no( $message, $r = null ) {
		GuardNgin_Pace::$silent = GuardNgin_Pace::$silent || ( $r && ! $r['code'] && $r['slow'] );
		return array( 'ok' => false, 'message' => $message, 'later' => true ) + ( $r && ! $r['code'] ? array( 'unsure' => true ) : array() );
	}
}
