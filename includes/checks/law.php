<?php
/**
 * Module: company details and privacy. Does the website show what the law of its country asks for?
 *
 * It only looks and only reminds: it changes no page, writes no legal text, and never says that a website is lawful. The rules of a
 * country are in law-<country>.php. It opens the pages as a visitor does, at most MOST of them in one look, once a week.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-results.php';

// In the request that updates GuardNgin the main file of the version before is in memory, and that one does not know these classes.
require_once dirname( __DIR__ ) . '/class-guardngin-law.php';
require_once dirname( __DIR__ ) . '/class-guardngin-law-page.php';
require_once __DIR__ . '/law-my.php';

/**
 * Class GuardNgin_Check_Law
 */
class GuardNgin_Check_Law {

	/** Pages in one look, and so many of them at least when the website has them. */
	const MOST  = 10;
	const LEAST = 5;

	/** A longer page is cut, and the end is where the footer is. So it was not seen. */
	const WIDE = 1536 * KB_IN_BYTES;

	/**
	 * Words of a page that stands in front of a website or in its place, although the server says 200: a question whether the visitor is a
	 * robot, an error, a hosting account that is closed. See is_door().
	 */
	const DOOR = '~just a moment|(?:one|a) moment,? please|please wait while|checking (?:if |that )?(?:your browser|the site|you are)|(?:verify|verifying|check|checking|make sure) (?:that |if |whether )?you(?:.re| are) (?:a |an |not a )?(?:human|robot|bot)\b|human verification|security (?:check|verification) (?:to (?:access|continue|proceed)|before (?:you|access|proceed|continu)|(?:is )?(?:required|in progress))|(?:complete|solve|enter) the captcha|enable (?:java ?script|cookies)[^\n]{0,30} (?:to (?:continue|proceed|view|access)|and (?:reload|try))|ddos|access (?:to this (?:page|site|website) )?(?:is |was |has been )?(?:denied|limited|blocked)|you have been blocked|^\W*(?:403 )?forbidden\b|request (?:was )?(?:blocked|rejected)|\bray id\b|critical error on|^\W*(?:php )?(?:fatal|parse) error ?:|error establishing|account (?:has been |is )?suspended|index of /|page (?:was )?not found|briefly unavailable~imu';

	/** Words of a website that is not there yet. Real pages have them too ("Coffee: coming soon"), so where they stand counts, see is_door(). */
	const SOON = '(?:coming soon|launching soon|under (?:construction|maintenance(?! (?:contract|agreement|service|package|plan|program|fee)))|maintenance mode|dalam pembinaan|sedang diselenggara|akan datang|建设中|維護中|维护中|即将上线)';

	/** Words for the website itself. */
	const SITE = '(?:web ?(?:site|page|shop|store)|online (?:shop|store)|\bsite\b|\blaman\b|网站|網站|官网)';

	/** Pages with a policy, such as one for each language. */
	const POLICIES = 3;

	/** Links that lead to a page which is worth a look: what it is => words in the link or in its address. */
	const LINKS = array(
		'contact'  => '~\bcontact|hubungi|联系|聯繫|联络|聯絡~iu',
		'terms'    => '~\bterms\b|terma|syarat|条款|條款~iu',
		'delivery' => '~shipping|delivery|refund|\breturns?\b|penghantaran|bayaran balik|pemulangan|运费|送货|退款|退货~iu',
	);

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'look' );
	}

	/**
	 * Open the pages one after the other, then say what was found.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function look( $job ) {
		$d = &$job->data;
		if ( ! $d ) {
			$d = self::start();
		}
		while ( $d['todo'] && $d['n'] < self::MOST ) {
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return null;
			}
			$url = key( $d['todo'] );
			$is  = $d['todo'][ $url ];
			if ( self::MOST - 1 === $d['n'] && ! $d['again'] && ! in_array( 'policy', $is, true ) && ! array_filter( $d['pages'], array( __CLASS__, 'has_policy' ) ) ) {
				break; // The last one is for a policy. When this page had a link to it, nobody could open that any more.
			}
			unset( $d['todo'][ $url ] );
			++$d['n'];
			self::open( $d, $url, $is );
			if ( in_array( 'home', $is, true ) && ( ! $d['country'] || ! isset( GuardNgin_Law::RULES[ $d['country'] ] ) ) ) {
				break; // Without the rules of a country there is nothing to look for.
			}
		}
		foreach ( $d['todo'] as $url => $is ) {
			// Ten pages are the most of a week. What still waits for an answer, and a policy that nobody has opened, was not read.
			if ( $d['again'] || in_array( 'policy', $is, true ) ) {
				$d['dark'][ $url ] = $is;
			}
		}
		return self::say( $d );
	}

	/**
	 * Where a look starts. One that the next night tries again goes on with the pages of this week: only what gave no answer is opened.
	 *
	 * @return array pages (address => facts), todo (address => what it is), dark (the same, gave no answer), n (pages that were opened), country,
	 *               policy (see GuardNgin_Law_My::judge), sells, again (it goes on with the pages of this week), door (address => mark: it does not look like the
	 *               website), anyway (the same, but a person said "Look at it anyway").
	 */
	private static function start() {
		$week  = GuardNgin_Law::all()['week'];
		$round = GuardNgin_Runner::$timed ? GuardNgin_Lock::fresh( GuardNgin_Results::ROUND ) : false;
		if ( $week && isset( $round['kind'] ) && 'daily' === $round['kind'] && $week['time'] > time() - 7 * DAY_IN_SECONDS && $week['version'] === GUARDNGIN_VERSION ) {
			return array( 'todo' => $week['dark'], 'dark' => array(), 'again' => true ) + $week + array( 'door' => array(), 'anyway' => array() );
		}
		return array( 'pages' => array(), 'todo' => array( home_url( '/' ) => array( 'home' ) ), 'dark' => array(), 'n' => 0, 'country' => '', 'policy' => array(), 'sells' => false, 'again' => false, 'door' => array(), 'anyway' => array(), 'time' => time() );
	}

	/**
	 * Was a privacy policy read on this page?
	 *
	 * @param array $page See start().
	 * @return bool
	 */
	private static function has_policy( $page ) {
		return isset( $page['policy'] );
	}

	/**
	 * Is this only something in front of the website, or in its place? Then nothing was seen of the website, and nothing is said about it.
	 * It can be wrong about a very small website. A person says that with "Look at it anyway".
	 *
	 * @param string $html The page.
	 * @param array  $page The same from GuardNgin_Law_Page::read().
	 * @return bool
	 */
	private static function is_door( $html, $page ) {
		// WordPress says it itself, or PHP has stopped in the middle of the page: then the end with the footer never came.
		if ( false !== stripos( $html, '<body id="error-page"' ) || ( preg_match( '~(?:^|[>\n])\s{0,9}(?:PHP )?(?:Fatal|Parse) error(?:</b>)?:\s~', $html, $m, PREG_OFFSET_CAPTURE ) && false === stripos( $html, '</body', $m[0][1] ) ) ) {
			return true;
		}
		$own   = array();
		$marks = array();
		foreach ( $page['links'] as $l ) {
			if ( preg_match( '~^#([\w-]{1,80})$~D', $l['href'], $m ) ) {
				// A website of one page has a menu that goes to its own parts.
				if ( count( $marks ) < 3 && preg_match( '~\bid\s*=\s*["\']?\s*' . preg_quote( $m[1], '~' ) . '(?![\w-])~', $html ) ) {
					$marks[ $m[1] ] = true;
				}
				continue;
			}
			$url = '' === $l['href'] || '#' === $l['href'][0] ? '' : strtok( WP_Http::make_absolute_url( $l['href'], home_url( '/' ) ), '#' );
			if ( $url && GuardNgin_Tools::same_site( $url ) && ! preg_match( '~/wp-(?:login\.php|admin\b)|/cdn-cgi/~', $url ) ) {
				$own[ $url ] = true;
			}
		}
		$words = (int) preg_match_all( '~[\p{L}\p{N}]+~u', $page['text'] ) + (int) ( preg_match_all( '~\p{Han}~u', $page['text'] ) / 2 );
		if ( ! $own && ! $marks && $words < 30 ) {
			return true; // Such as "Loading...": the text comes only in a browser.
		}
		// The page to log in has a link to the home page and one to the privacy policy.
		if ( count( $own ) > 2 ) {
			return false;
		}
		if ( $words < 400 && preg_match( '~' . self::SOON . '~iu', self::name( $html ) ) ) {
			return true;
		}
		return count( $own ) + count( $marks ) < 3 && (
			( $words < 150 && preg_match( '~<input\b[^>]{0,500}type\s*=\s*["\']?\s*password~i', $html ) )
			|| ( $words < 250 && preg_match( self::DOOR, $page['text'] ) )
			|| ( $words < 150 && preg_match( '~' . self::SITE . '[^\n.!?]{0,60}' . self::SOON . '|' . self::SOON . '[^\n.!?]{0,60}' . self::SITE . '~iu', $page['text'] ) )
			|| ( $words < 80 && preg_match( '~' . self::SOON . '~iu', $page['text'] ) )
			|| ( $words < 30 && preg_match( '~^\W*(?:loading|memuatkan)\W*$~imu', $page['text'] ) )
		);
	}

	/**
	 * How a page calls itself: its title and its first big heading.
	 *
	 * @param string $html The page.
	 * @return string
	 */
	private static function name( $html ) {
		$h1 = stripos( $html, '<h1' );
		return ( preg_match( '~<title[^>]{0,200}>([^<]{0,300})~i', $html, $m ) ? $m[1] : '' ) . "\n" . ( false === $h1 ? '' : wp_strip_all_tags( preg_split( '~</h1~i', substr( $html, $h1, 1000 ) )[0] ) );
	}

	/**
	 * Mark the links at the end of the page to posts and products. Lists of the newest ones change every week, and that is no change of the
	 * footer.
	 *
	 * @param array $links Links of GuardNgin_Law_Page.
	 * @return array Links, each with news.
	 */
	private static function news( $links ) {
		$n = 0;
		foreach ( $links as $k => $l ) {
			$url                 = $l['foot'] && '' !== $l['href'] ? WP_Http::make_absolute_url( $l['href'], home_url( '/' ) ) : '';
			$links[ $k ]['news'] = false;
			if ( $url && GuardNgin_Tools::same_site( $url ) ) {
				$id                  = ++$n > 80 ? 0 : url_to_postid( $url );
				$links[ $k ]['news'] = $n > 80 || ( $id && 'page' !== get_post_field( 'post_type', $id ) );
			}
		}
		return $links;
	}

	/**
	 * Open one page, and keep what is known of it.
	 *
	 * @param array  $d   See start().
	 * @param string $url Address.
	 * @param array  $is  What it is.
	 */
	private static function open( &$d, $url, $is ) {
		// This check says itself which pages gave no answer.
		$r      = GuardNgin_Sight::aside( static function () use ( $url ) {
			return GuardNgin_Tools::get( $url, array( 'limit_response_size' => self::WIDE ) );
		} );
		$type   = isset( $r['headers']['content-type'] ) ? implode( ' ', (array) $r['headers']['content-type'] ) : 'text/html';
		$policy = in_array( 'policy', $is, true );
		if ( $policy && ( ( $r['code'] >= 300 && $r['code'] < 400 ) || ( 200 === $r['code'] && false === stripos( $type, 'html' ) ) ) ) {
			$d['policy']['away'] = $url;
			return;
		}
		// 401 and 403 can be a firewall that stops only this check. For a page that has to be read, that is no answer.
		$no = array_merge( array( 301, 302, 303, 307, 308, 404, 410 ), array( 'other' ) === $is ? array( 401, 403 ) : array() );
		if ( ! in_array( 'home', $is, true ) && in_array( $r['code'], $no, true ) ) {
			if ( $policy ) {
				$d['policy'] += array( 'code' => $r['code'], 'url' => $url );
			}
			return; // No page for a visitor.
		}
		$page = 200 === $r['code'] && strlen( $r['body'] ) < self::WIDE ? GuardNgin_Law_Page::read( $r['body'] ) : null;
		$door = $page && '' !== $page['text'] && self::is_door( $r['body'], $page ) ? GuardNgin_Law::mark( $url, $page['text'] ) : '';
		unset( $d['door'][ $url ], $d['anyway'][ $url ] );
		if ( ! $page || '' === $page['text'] || ( $door && ! GuardNgin_Law::is_anyway( $door ) ) ) {
			$d['dark'][ $url ] = $is;
			$d['door']        += $door ? array( $url => $door ) : array();
			return;
		}
		$d['anyway'] += $door ? array( $url => $door ) : array();
		if ( in_array( 'home', $is, true ) ) {
			$d['country'] = GuardNgin_Law::country( $page['foot'] );
		}
		if ( isset( GuardNgin_Law::RULES[ $d['country'] ] ) ) {
			$rules = GuardNgin_Law::RULES[ $d['country'] ];
			if ( in_array( 'home', $is, true ) ) {
				$page['links'] = self::news( $page['links'] );
			}
			$d['pages'][ $url ] = array( 'url' => $url, 'is' => $is ) + $rules::facts( $page, $is );
			if ( in_array( 'home', $is, true ) ) {
				self::plan( $d, $page );
			}
			// Every page can have the link to the policy, not only the home page.
			foreach ( $policy ? array() : array_filter( $page['links'], array( $rules, 'is_policy' ) ) as $l ) {
				self::add( $d, $l['href'], 'policy', array( 'policy' ) );
			}
			foreach ( $policy ? $rules::more_policies( $page ) : array() as $more ) {
				self::add( $d, $more, 'policy', array( 'policy', 'perhaps' ) );
			}
		}
	}

	/**
	 * Which pages are worth a look? The policy, what shows a form, what a shop has to say, and then the newest ones.
	 *
	 * @param array $d    See start().
	 * @param array $page The home page.
	 */
	private static function plan( &$d, $page ) {
		$rules = GuardNgin_Law::RULES[ $d['country'] ];
		$set   = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $set && 'publish' === get_post_status( $set ) ) {
			self::add( $d, get_permalink( $set ), 'policy' );
		} elseif ( $set ) {
			$d['policy']['draft'] = true;
		}
		$links = array( 'contact' => array(), 'terms' => array(), 'delivery' => array() );
		foreach ( $page['links'] as $l ) {
			if ( $rules::is_policy( $l ) ) {
				continue; // See open().
			}
			foreach ( self::LINKS as $what => $look ) {
				if ( strlen( $l['text'] ) < 60 && preg_match( $look, $l['text'] . ' ' . rawurldecode( (string) wp_parse_url( $l['href'], PHP_URL_PATH ) ) ) ) {
					$links[ $what ][] = $l['href'];
				}
			}
		}
		foreach ( array_slice( $links['contact'], 0, 1 ) as $url ) {
			self::add( $d, $url, 'contact' );
		}
		// lane sells: a catalog has none of the points for shops, and for a shop there must be a product to look at.
		$shop = GuardNgin_Sells::is_on();
		if ( GuardNgin_Sells::is_shop() ) {
			$product    = (int) current( GuardNgin_Sells::products( 1 ) );
			$d['sells'] = $product > 0;
			$d['sure']  = 'shop' === GuardNgin_Sells::kind();
		}
		if ( $d['sells'] ) {
			self::add( $d, get_permalink( $product ), 'product' );
			$terms = (int) get_option( 'woocommerce_terms_page_id' );
			$terms = $terms && 'publish' === get_post_status( $terms ) ? array( get_permalink( $terms ) ) : $links['terms'];
			foreach ( array( 'terms' => $terms, 'delivery' => $links['delivery'] ) as $what => $urls ) {
				foreach ( array_slice( $urls, 0, 1 ) as $url ) {
					self::add( $d, $url, $what );
				}
			}
		}
		foreach ( self::form_pages() as $id ) {
			self::add( $d, get_permalink( $id ), 'form' );
		}
		$not = array( 0 );
		foreach ( $shop ? array( 'cart', 'checkout', 'myaccount' ) : array() as $name ) {
			$not[] = (int) get_option( 'woocommerce_' . $name . '_page_id' );
		}
		$more = array_values( array_diff_key( GuardNgin_Tools::sample_pages(), array( 'home' => 1 ) ) );
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => self::LEAST, 'orderby' => 'modified', 'has_password' => false, 'exclude' => $not, 'suppress_filters' => true ) ) as $p ) {
			$more[] = get_permalink( $p );
		}
		foreach ( $more as $url ) {
			if ( 1 + count( $d['todo'] ) < self::LEAST ) {
				self::add( $d, $url, 'other' );
			}
		}
	}

	/**
	 * Pages with a form in them, as the editors and builders write it.
	 *
	 * @return array Ids, at most two.
	 */
	private static function form_pages() {
		global $wpdb;
		$has = array();
		foreach ( array( '[contact-form-7', 'wp:contact-form-7/', '[wpforms', 'wp:wpforms/', '[gravityform', 'wp:gravityforms/', '[et_pb_contact_form', '[et_pb_signup', 'wp:divi/contact-form', 'wp:divi/signup', '[mc4wp_form', 'wp:mailchimp-for-wp/', '[mailpoet_form' ) as $code ) {
			$has[] = "post_content LIKE '%$code%'";
		}
		$out = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_type = 'page' AND post_password = '' AND ( " . implode( ' OR ', $has ) . ' ) ORDER BY post_modified DESC LIMIT 2' ); // phpcs:ignore WordPress.DB.PreparedSQL -- only the words above.
		if ( count( $out ) < 2 && GuardNgin_Tools::active( 'elementor/elementor.php' ) ) {
			$out = array_merge( $out, $wpdb->get_col( "SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = '_elementor_data' WHERE p.post_status = 'publish' AND p.post_type = 'page' AND p.post_password = '' AND m.meta_value LIKE '%\"widgetType\":\"form\"%' ORDER BY p.post_modified DESC LIMIT 2" ) );
		}
		return array_slice( array_map( 'intval', $out ), 0, 2 );
	}

	/**
	 * Put a page on the list.
	 *
	 * @param array  $d     See start().
	 * @param string $href  Address, as it stands in a link.
	 * @param string $what  What it is.
	 * @param array  $first It comes before all others, as this. "perhaps" = it is not sure what it is.
	 */
	private static function add( &$d, $href, $what, $first = array() ) {
		$url = $href ? strtok( WP_Http::make_absolute_url( $href, home_url( '/' ) ), '#' ) : '';
		if ( ! $url || ! preg_match( '~^https?://~i', $url ) ) {
			return;
		}
		if ( ! GuardNgin_Tools::same_site( $url ) || preg_match( '~\.(?:pdf|docx?)$~i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			if ( 'policy' === $what ) {
				$d['policy'] += array( 'away' => strtok( $url, '?' ) );
			}
			return;
		}
		// The same page with and without a slash at its end, with http and https, with and without www.
		$bare = static function ( $u ) {
			return rtrim( (string) preg_replace( '~^https?://(?:www\.)?~i', '', $u ), '/' );
		};
		foreach ( array( 'todo', 'pages', 'dark' ) as $list ) {
			foreach ( $d[ $list ] as $known => $is ) {
				if ( $bare( $known ) !== $bare( $url ) ) {
					continue;
				}
				$is = 'pages' === $list ? $is['is'] : $is;
				if ( in_array( $what, $is, true ) || ( 'pages' === $list && ( 'policy' !== $what || in_array( 'home', $is, true ) || strpos( $href, '#' ) ) ) ) {
					return;
				}
				if ( 'policy' !== $what || 'dark' === $list ) {
					$d[ $list ][ $known ][] = $what;
					return;
				}
				// It is the policy, so it comes first. When it was opened as something else, it is read once more. Not for a place in a page (#).
				unset( $d[ $list ][ $known ] );
				$d['todo'] = array( $known => array_merge( $is, $first ? $first : array( $what ) ) ) + $d['todo'];
				return;
			}
		}
		$n = 0;
		foreach ( array( $d['todo'], $d['dark'], array_column( $d['pages'], 'is' ) ) as $list ) {
			foreach ( $list as $is ) {
				$n += in_array( 'policy', $is, true ) ? 1 : 0;
			}
		}
		if ( 'policy' === $what && $n >= self::POLICIES ) {
			return;
		}
		$d['todo'] = $first ? array( $url => $first ) + $d['todo'] : $d['todo'] + array( $url => array( $what ) );
	}

	/**
	 * What was found.
	 *
	 * @param array $d See start().
	 * @return array Items.
	 */
	private static function say( $d ) {
		$t = 'GuardNgin_Tools';
		GuardNgin_Law::save( array( 'week' => $d['dark'] ? array( 'todo' => array(), 'version' => GUARDNGIN_VERSION ) + $d : array() ) );
		$gap = array();
		$door = array_intersect_key( $d['door'], $d['dark'] );
		$no   = array_diff_key( $d['dark'], $door );
		if ( $no ) {
			$gap[] = $t::item( 'law-not-read', 'info', 'Pages that could not be read for the check of company details and privacy: ' . count( $no ), $t::join( array_keys( $no ), 5 ) . '. The website gave no answer or no text, or the page is too long. So nothing is said about them. GuardNgin tries again by itself.' ) + array( 'unknown' => 'try' );
		}
		if ( $door ) {
			$gap[] = $t::item( 'law-door', 'info', 'Pages that do not look like the website itself: ' . count( $door ), $t::join( array_keys( $door ), 5 ) . '. It looks like a login, a question whether the visitor is a robot, "coming soon", an error, or a page with hardly any words. So nothing is said about them. GuardNgin tries again by itself. Do visitors see the website there? Then press "Look at it anyway". That counts until the page changes.' ) + array( 'unknown' => 'try', 'answer' => 'anyway', 'doors' => array_values( $door ) );
		} elseif ( $d['anyway'] ) {
			$gap[] = $t::item( 'law-door', 'info', 'Looked at anyway, although it does not look like the website itself: ' . count( $d['anyway'] ), $t::join( array_keys( $d['anyway'] ), 5 ) . '. Somebody said that visitors see the website there. This ends when the page changes.' ) + array( 'answer' => 'anyway', 'looked' => time() );
		}
		if ( ! $d['pages'] && $d['dark'] ) {
			return $gap;
		}
		if ( ! $d['country'] ) {
			return array_merge( array( $t::item( GuardNgin_Law::ASK, 'ask', 'Not looked at yet: which country?', 'The law is different in each country. The domain, the footer and the shop do not say clearly where your company is, so GuardNgin has not looked at company details and privacy.' ) + array( 'answer' => 'country' ) ), $gap );
		}
		if ( ! isset( GuardNgin_Law::RULES[ $d['country'] ] ) ) {
			// "whole": nothing of this part was looked at, so the dashboard never calls it fine.
			return array_merge( array( $t::item( GuardNgin_Law::ASK, 'info', 'Company details and privacy: not looked at, GuardNgin knows only the rules of Malaysia', 'This website seems to belong to: ' . GuardNgin_Law::name( $d['country'] ) . '. So GuardNgin has not looked at it. Is that wrong? Then say which country it is.' ) + array( 'unknown' => 'never', 'whole' => true, 'answer' => 'country' ) ), $gap );
		}
		$rules = GuardNgin_Law::RULES[ $d['country'] ];
		$dark  = array_merge( array(), ...array_values( $d['dark'] ) );
		// The link to a policy can stand on a page that could not be read. Then nobody knows if there is one.
		$none = in_array( 'policy', $dark, true ) || ( $dark && empty( $d['policy']['code'] ) && empty( $d['policy']['away'] ) && ! array_filter( $d['pages'], array( __CLASS__, 'has_policy' ) ) );
		$site  = array(
			'title'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'host'   => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			// A page that gave no answer can be the one with everything on it.
			'sells'  => $d['sells'] && ! array_intersect( array( 'product', 'terms', 'delivery', 'contact' ), $dark ),
			'sure'   => ! empty( $d['sure'] ), // lane sells.
			'policy' => $d['policy'] + array( 'none' => $none ),
		);
		$out   = GuardNgin_Law::settle( $rules::judge( array_values( $d['pages'] ), $site ) );
		$out[] = $t::item( 'law-note', 'info', 'GuardNgin only reminds of what the law asks for', 'It looks for some things on the pages that it opens, this time ' . count( $d['pages'] ) . '. That is no legal advice, and more rules can hold for this business, for example for clinics, property agents, schools, insurance or food. A lawyer can say that.' ) + array( 'unknown' => 'never' );
		return array_merge( $out, $gap );
	}
}
