<?php
/**
 * What only WP Sitemap Page needs before it goes: its page and the links to it. The work is done by GuardNgin_Clean, as for every other
 * plugin, and this is one step of it.
 *
 * WP Sitemap Page 1.9.6 was read: it has one short code, [wp_sitemap_page], and its settings. Nothing else of it is on a page. The list for
 * Google (/sitemap_index.xml, /sitemap.xml) comes from the SEO plugin or from WordPress, and is not touched here.
 *
 * A page that shows nothing but this list becomes a draft: its number, its content and its address stay. Its address leads to the home page,
 * and the links to it go where that is possible without a gap. Every old text is in the copy with a seal. Each part looks at the website and
 * not at a note, so it can be done twice: PHP can be killed after every line.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-link-out.php';
require_once __DIR__ . '/class-guardngin-site-text.php';

/**
 * Class GuardNgin_Goes_Page
 */
class GuardNgin_Goes_Page {

	/** Folder of the plugin, its name in the list, and its short code. */
	const DIR  = 'wp-sitemap-page';
	const SLUG = 'plugin-wp-sitemap-page';
	const MARK = '[wp_sitemap_page';

	/** Who made the redirect, see GuardNgin_Redirect_List. */
	const MADE = 'goes';

	/** So many texts are changed. What is more than that stays: the links work, because of the redirect. */
	const MOST = 60;

	/** So many pages are compared. */
	const PAGES = 4;

	/** Modules of Divi and blocks that are only the frame of a page, its title or a picture. */
	const FRAME  = '~^(?:et_pb_(?:section|row|row_inner|column|column_inner|text|code|heading|divider|post_title|image|fullwidth_header|fullwidth_image|fullwidth_post_title|fullwidth_code)|wp_sitemap_page)$~D';
	const BLOCKS = '~^(?:paragraph|heading|shortcode|group|columns?|spacer|separator|cover|image|html|freeform|post-title|divi/(?:placeholder|section|row|row-inner|column|column-inner|text|code|heading|divider|post-title|image|fullwidth-header|fullwidth-image|fullwidth-post-title|fullwidth-code))$~D';

	/** Here another page builder keeps its page. */
	const BUILDERS = array( '_elementor_data', '_fl_builder_data', '_bricks_page_content_2', 'ct_builder_json', 'ct_builder_shortcodes', '_breakdance_data', '_themify_builder_settings_json', 'panels_data' );

	/** Links of this request, see links(). @var array */
	private static $links = array();

	/**
	 * Is it this plugin?
	 *
	 * @param string $slug Name in the list.
	 * @return bool
	 */
	public static function is( $slug ) {
		return self::SLUG === $slug;
	}

	// ---------------------------------------------------------------- The page.

	/**
	 * Everything that has the short code in its text.
	 *
	 * @return array|null Number => id, type, status, title, text, pass. Null = the database did not answer.
	 */
	private static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_type AS type, post_status AS status, post_title AS title, post_content AS text, post_password AS pass FROM $wpdb->posts WHERE post_type <> 'revision' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_content LIKE %s ORDER BY ID LIMIT 50", '%' . $wpdb->esc_like( self::MARK ) . '%' ), ARRAY_A );
		return $wpdb->last_error || ! is_array( $rows ) ? null : array_column( $rows, null, 'id' );
	}

	/**
	 * Why can its page not go by itself?
	 *
	 * @return string Empty = it can, or there is none. Written so that it fits behind "because".
	 */
	public static function why() {
		$all = self::all();
		if ( null === $all ) {
			return 'the database did not say which pages use it';
		}
		foreach ( $all as $id => $p ) {
			$name = self::name( $p );
			$bare = 'page' === $p['type'] && self::is_bare( $p['text'], $p['title'] ) && ! self::builder( $id );
			if ( $bare && in_array( $p['status'], array( 'draft', 'pending' ), true ) ) {
				continue; // Nobody sees it.
			}
			if ( 'page' !== $p['type'] || 'publish' !== $p['status'] || '' !== (string) $p['pass'] ) {
				return $name . ' shows something of it';
			}
			$why = $bare ? self::keeps( (int) $id ) : ' has more on it than the list of all pages';
			if ( '' !== $why ) {
				return 0 === strpos( $why, ' ' ) ? $name . $why : $why;
			}
		}
		$pages = self::shown_now( $all );
		$links = $pages ? self::links( $pages ) : array( 'hard' => '' );
		if ( null === $links ) {
			return 'the database did not say who links to its page';
		}
		return '' === $links['hard'] ? '' : 'a link in ' . $links['hard'] . ' has only the number of its page, and a redirect does not help there';
	}

	/**
	 * Those that visitors see now.
	 *
	 * @param array $all See all().
	 * @return array Number => title, url.
	 */
	private static function shown_now( $all ) {
		$out = array();
		foreach ( $all as $id => $p ) {
			if ( 'publish' === $p['status'] ) {
				$out[ (int) $id ] = array( 'title' => GuardNgin_Text::short( wp_strip_all_tags( $p['title'] ) ), 'url' => (string) get_permalink( (int) $id ) );
			}
		}
		return $out;
	}

	/**
	 * Does something else need this page?
	 *
	 * @param int $id Number.
	 * @return string Empty = no. With a space at the start it goes behind the name of the page.
	 */
	private static function keeps( $id ) {
		global $wpdb;
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return 'the addresses of this website have only numbers, and GuardNgin makes no redirect for them';
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent = %d AND post_type = 'page' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) LIMIT 1", $id ) ) ) {
			return ' has other pages below it';
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_value = %s LIMIT 1", '%page%', $wpdb->esc_like( '_' ) . '%', $wpdb->esc_like( 'wsp_' ) . '%' /* its own: pages that are not in the list */, '%' . $wpdb->esc_like( 'per_page' ) . '%', (string) $id ) ) ) {
			return ' has a place in the settings of this website, such as the home page or the privacy page';
		}
		foreach ( self::menus( array( $id => '' ), null ) as $item ) {
			if ( $item['below'] ) {
				return ' has other points below it in a menu';
			}
		}
		if ( $wpdb->last_error ) {
			return 'the database did not say who needs its page';
		}
		if ( ! GuardNgin_Redirects::load() ) {
			return 'GuardNgin itself is not complete now';
		}
		if ( GuardNgin_Redirects::other() ) {
			return 'the plugin Redirection is switched on, and it answers first';
		}
		$row = self::redirect( $id, (string) get_permalink( $id ), '' );
		if ( ! is_object( $row ) ) {
			return ' has an address that cannot be redirected';
		}
		$is = GuardNgin_Redirects::state()['v'] ? GuardNgin_Redirect_List::same_old( $row ) : null;
		return $is && self::MADE !== $is->made ? ' has an address for which somebody made a redirect already' : '';
	}

	/**
	 * The pages that go with the plugin: those that visitors see now.
	 *
	 * @return array|null Number => title, url. Null = the database did not answer, or something speaks against it, see why().
	 */
	public static function pages() {
		return '' === self::why() ? self::shown_now( (array) self::all() ) : null;
	}

	/**
	 * Pages that do not count as use of the plugin, because they go with it or nobody sees them.
	 *
	 * @param string $slug Name in the list.
	 * @return int[] Numbers.
	 */
	public static function lets( $slug ) {
		return self::is( $slug ) && '' === self::why() ? array_map( 'intval', array_keys( (array) self::all() ) ) : array();
	}

	/**
	 * A page with its title.
	 *
	 * @param array $p id, type, title.
	 * @return string
	 */
	private static function name( $p ) {
		if ( ! in_array( $p['type'], array( 'page', 'post' ), true ) ) {
			return 'the entry number ' . (int) $p['id'] . ' (' . $p['type'] . ')';
		}
		$title = GuardNgin_Text::short( wp_strip_all_tags( (string) $p['title'] ) );
		return 'the ' . $p['type'] . ' "' . ( '' === $title ? 'without a title' : $title ) . '"';
	}

	/**
	 * Did another page builder make this page? Then its content is somewhere else.
	 *
	 * @param int $id Number.
	 * @return bool
	 */
	private static function builder( $id ) {
		foreach ( self::BUILDERS as $key ) {
			if ( get_post_meta( $id, $key, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this page nothing but the list? Around it only its title, headings, one picture and the frame of Divi or WordPress. Whatever is not
	 * known here counts as content.
	 *
	 * @param string $text  Content.
	 * @param string $title Title of the page.
	 * @return bool
	 */
	public static function is_bare( $text, $title ) {
		$pictures = 0;
		$html     = '';
		// Blocks. What Divi 5 shows stands in their heads.
		if ( preg_match_all( '~<!-- /?wp:([a-z][\w/-]*)(?:\s+(\{.*?\}))?\s+/?-->~s', $text, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $m ) {
				if ( ! preg_match( self::BLOCKS, $m[1] ) ) {
					return false;
				}
				$pictures += preg_match( '~image$~', $m[1] ) && 0 === strpos( $m[0], '<!-- wp:divi' ) ? 1 : 0;
				if ( 0 !== strpos( $m[1], 'divi/' ) || empty( $m[2] ) ) {
					continue;
				}
				$data = json_decode( $m[2], true );
				if ( ! is_array( $data ) || isset( $data['globalModule'] ) ) {
					return false;
				}
				$html .= ' ' . self::shown( $data, 'divi/heading' === $m[1] );
			}
			$text = (string) preg_replace( '~<!-- /?wp:.*?-->~s', ' ', $text );
		}
		if ( false !== strpos( $text, '<!--' ) ) {
			return false;
		}
		// Short codes.
		preg_match_all( '~\[(/?)([a-z][\w-]*)((?:[^\]"]|"[^"]*")*)\]~i', $text, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			if ( ! preg_match( self::FRAME, $m[2] ) ) {
				return false;
			}
			if ( '' !== $m[1] || 'wp_sitemap_page' === $m[2] ) {
				continue;
			}
			$pictures += preg_match( '~image$~', $m[2] ) ? 1 : 0;
			preg_match_all( '~\s([\w-]+)="([^"]*)"~', $m[3], $has, PREG_SET_ORDER );
			foreach ( $has as $a ) {
				if ( '' === trim( $a[2] ) ) {
					continue;
				}
				if ( 'global_module' === $a[1] ) {
					return false; // It stands on other pages too.
				}
				if ( 'title' === $a[1] && 'et_pb_post_title' !== $m[2] && 'et_pb_fullwidth_post_title' !== $m[2] ) {
					$html .= ' <h1>' . html_entity_decode( $a[2], ENT_QUOTES, 'UTF-8' ) . '</h1>';
				} elseif ( preg_match( '~^(?:subhead\w*|button_\w*text\w*|content\w*|link_option_url\w*|url|button_\w*url\w*|raw_content)$~', $a[1] ) && ! preg_match( '~_(?:edited|enabled|size|color|font|style|weight|height|spacing|shadow\w*|level|align\w*|orientation|width|new_window)(?:_\w+)?$~', $a[1] ) ) {
					return false; // A button, a second line, a link.
				}
			}
		}
		$text  = (string) preg_replace( '~\[(/?)([a-z][\w-]*)((?:[^\]"]|"[^"]*")*)\]~i', ' ', $text );
		$html .= ' ' . str_replace( '[', ' [', $text );
		$html  = (string) preg_replace( '~\[wp_sitemap_page[^\]]*\]~', ' ', $html );
		// HTML.
		if ( preg_match( '~<(?!/?(?:p|div|span|br|hr|h[1-6]|strong|b|em|i|u|small|center|section|figure|img)\b)/?[a-z!]~i', $html ) || false !== strpos( $html, '[' ) ) {
			return false;
		}
		if ( $pictures + preg_match_all( '~<img\b~i', $html ) > 1 ) {
			return false;
		}
		$heads = 0;
		$html  = (string) preg_replace_callback(
			'~<(h[1-6])\b[^>]*>(.*?)</\1\s*>~is',
			static function ( $m ) use ( &$heads ) {
				$say    = GuardNgin_Link_Out::words( $m[2] );
				$heads += strlen( $say ) > 80 || preg_match( '~\d{5}|@|\d[\d\s().-]{6,}\d~', $say ) ? 100 : ( '' === $say ? 0 : 1 );
				return ' ';
			},
			$html
		);
		$say = strtolower( GuardNgin_Link_Out::words( $html ) );
		return $heads <= 3 && ( '' === $say || strtolower( GuardNgin_Link_Out::words( $title ) ) === $say || preg_match( '~^(?:home\s*\S{1,3}\s*)?(?:html |ou[r] |the )?site ?map$~D', $say ) );
	}

	/**
	 * What a module of Divi 5 shows, as HTML.
	 *
	 * @param array $data Head of the block, or a part of it.
	 * @param bool  $head Is it a heading?
	 * @param bool  $in   Inside of what it shows?
	 * @return string With "[" in it when something is there that is not known: then the page is no bare one.
	 */
	private static function shown( $data, $head, $in = false ) {
		$out = '';
		foreach ( $data as $key => $value ) {
			$here = $in || 'innerContent' === $key;
			if ( is_array( $value ) ) {
				$out .= self::shown( $value, $head || ( ! $in && 'title' === $key ), $here );
			} elseif ( $here && is_string( $value ) && '' !== trim( $value ) ) {
				if ( in_array( $key, array( 'value', 'text' ), true ) ) {
					$out .= $head ? ' <h1>' . $value . '</h1>' : ' ' . $value;
				} elseif ( preg_match( '~url$~i', (string) $key ) ) {
					$out .= ' [';
				}
			}
		}
		return $out;
	}

	// ---------------------------------------------------------------- The links.

	/**
	 * Does an address lead to one of the pages?
	 *
	 * @param string $url   Address, as it stands in a text.
	 * @param array  $pages Number => path, without the last slash.
	 * @return string Empty = no. "address", or "number" when it has the number of the page and not its address: the redirect does not help there.
	 */
	public static function leads( $url, $pages ) {
		$g   = 'GuardNgin_Redirects';
		$url = trim( (string) $url );
		if ( preg_match( '~^@ET-DC@([A-Za-z0-9+/=]+)@$~D', $url, $m ) ) {
			$data = json_decode( (string) base64_decode( $m[1] ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- this is how Divi writes a link to a page.
			return isset( $data['content'], $data['settings']['post_id'] ) && 0 === strpos( (string) $data['content'], 'post_link_url' ) && isset( $pages[ (int) $data['settings']['post_id'] ] ) ? 'number' : '';
		}
		$url = (string) strtok( $url, '#' );
		if ( ! preg_match( '~^(?:https?:)?//|^/|^\?~i', $url ) ) {
			return '';
		}
		$url = '?' === $url[0] ? $g::base() . $url : $url;
		$url = $g::absolute( preg_replace( '~^//~', 'https://', $url ) );
		if ( ! $g::is_own( $url ) ) {
			return '';
		}
		list( $path, $query ) = $g::parts( $url );
		if ( preg_match( '~^(?:page_id|p)=(\d+)$~D', $query, $m ) ) {
			return isset( $pages[ (int) $m[1] ] ) && untrailingslashit( $path ) === untrailingslashit( $g::base() ) ? 'number' : '';
		}
		return '' === $query && in_array( $g::small( untrailingslashit( $path ) ), array_map( array( $g, 'small' ), $pages ), true ) ? 'address' : '';
	}

	/**
	 * Is a link still in this text? In whatever form.
	 *
	 * @param string $text  Text.
	 * @param array  $pages See leads().
	 * @return string See leads(). "number" wins.
	 */
	private static function mentions( $text, $pages ) {
		$text = str_replace( array( '\\/', '%22', '\\u0022', '\\"', '&quot;', '&#034;' ), array( '/', '"', '"', '"', '"', '"' ), $text );
		$out  = '';
		preg_match_all( '~@ET-DC@[A-Za-z0-9+/=]+@|(?<=["\'\s=(>])(?:(?:https?:)?//[^\s"\'<>()\\\\]+|[/?][^\s"\'<>()\\\\]*)~i', ' ' . $text, $all );
		foreach ( array_unique( $all[0] ) as $url ) {
			$is  = self::leads( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ), $pages );
			$out = 'number' === $is || '' === $out ? $is : $out;
			if ( 'number' === $out ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Paths of pages.
	 *
	 * @param array $pages See pages().
	 * @return array Number => path without the last slash.
	 */
	private static function paths( $pages ) {
		$out = array();
		foreach ( $pages as $id => $p ) {
			$out[ (int) $id ] = untrailingslashit( GuardNgin_Redirects::parts( $p['url'] )[0] );
		}
		return $out;
	}

	/**
	 * What to look for in the database.
	 *
	 * @param array $paths See paths().
	 * @return string[] Pieces of text.
	 */
	private static function words( $paths ) {
		$all = array();
		foreach ( array( 0, 1, 2 ) as $n ) {
			// Divi writes a link to a page as base64, see leads(). The same words look different there at each of three places.
			$all[] = substr( base64_encode( str_repeat( 'x', $n ) . 'post_link_url' ), $n ? 4 : 0, $n > 1 ? 16 : 12 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		foreach ( $paths as $id => $path ) {
			$code = GuardNgin_Redirects::coded( $path );
			array_push( $all, $path, $code, strtolower( $code ), str_replace( '/', '\\/', $code ), 'page_id=' . $id, '?p=' . $id );
		}
		return array_values( array_unique( $all ) );
	}

	/**
	 * Points of menus that lead there.
	 *
	 * @param array         $ids Number of each page => anything.
	 * @param callable|null $is  Gets an address. Null = only points for the pages themselves.
	 * @return array Number of the point => where, below (are there points below it?).
	 */
	private static function menus( $ids, $is ) {
		global $wpdb;
		$in   = implode( ',', array_map( 'intval', array_keys( $ids ) ) );
		$live = "JOIN $wpdb->posts p ON p.ID = m.post_id AND p.post_type = 'nav_menu_item' AND p.post_status = 'publish'";
		$all  = (array) $wpdb->get_col( "SELECT m.post_id FROM $wpdb->postmeta m $live JOIN $wpdb->postmeta t ON t.post_id = m.post_id AND t.meta_key = '_menu_item_type' AND t.meta_value = 'post_type' WHERE m.meta_key = '_menu_item_object_id' AND m.meta_value IN ( '" . str_replace( ',', "','", $in ) . "' ) LIMIT 50" ); // phpcs:ignore WordPress.DB -- numbers.
		foreach ( $is ? (array) $wpdb->get_results( "SELECT m.post_id AS id, m.meta_value AS url FROM $wpdb->postmeta m $live WHERE m.meta_key = '_menu_item_url' AND m.meta_value <> ''", ARRAY_A ) : array() as $row ) { // phpcs:ignore WordPress.DB
			$is( $row['url'] ) && $all[] = $row['id'];
		}
		$out = array();
		foreach ( array_unique( array_map( 'intval', $all ) ) as $id ) {
			$names = wp_get_object_terms( $id, 'nav_menu', array( 'fields' => 'names' ) );
			if ( ! is_array( $names ) || ! $names ) {
				continue; // It is in no menu.
			}
			$below      = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_menu_item_menu_item_parent' AND meta_value = %s LIMIT 1", (string) $id ) );
			$out[ $id ] = array( 'where' => 'the menu "' . GuardNgin_Text::short( wp_strip_all_tags( html_entity_decode( $names[0], ENT_QUOTES, 'UTF-8' ) ) ) . '"', 'below' => null !== $below );
		}
		return $out;
	}

	/**
	 * All links to these pages.
	 *
	 * @param array $pages See pages().
	 * @return array|null todo (what can be taken out: target => where), left (where a link stays, in words), hard (a link that would lead
	 *                    nowhere, in words, or empty). Null = the database did not answer.
	 */
	public static function links( $pages ) {
		global $wpdb;
		$key = md5( wp_json_encode( $pages ) );
		if ( isset( self::$links[ $key ] ) ) {
			return self::$links[ $key ];
		}
		$paths = self::paths( $pages );
		$is    = static function ( $url ) use ( $paths ) {
			return '' !== self::leads( $url, $paths );
		};
		$out   = array( 'todo' => array(), 'left' => array(), 'hard' => '' );
		$stays = static function ( $how, $where ) use ( &$out ) {
			if ( '' !== $how ) {
				$out['left'][ $where ] = 1;
				$out['hard']           = 'number' === $how && '' === $out['hard'] ? $where : $out['hard'];
			}
		};
		foreach ( self::menus( $pages, $is ) as $id => $item ) {
			if ( $item['below'] ) {
				$stays( 'address', $item['where'] ); // A point for the page itself was refused in keeps().
			} else {
				$out['todo'][ 'menu:' . $id ] = $item['where'];
			}
		}
		$words = self::words( $paths );
		$texts = GuardNgin_Site_Text::find( $words, true );
		if ( null === $texts ) {
			return null;
		}
		foreach ( $texts as $name => $text ) {
			if ( 0 === strpos( $name, 'post:' ) && isset( $pages[ (int) substr( $name, 5 ) ] ) ) {
				continue;
			}
			if ( '' === self::mentions( $text, $paths ) ) {
				continue;
			}
			$new = count( $out['todo'] ) < self::MOST ? GuardNgin_Link_Out::out( $text, $is ) : array( 'out' => 0 );
			if ( $new['out'] ) {
				$out['todo'][ 'text:' . $name ] = GuardNgin_Site_Text::where( $name );
				$text                           = $new['text'];
			}
			$stays( self::mentions( $text, $paths ), GuardNgin_Site_Text::where( $name ) );
		}
		// Here GuardNgin changes nothing, and only says it.
		foreach ( (array) $wpdb->get_results( "SELECT option_name AS name, option_value AS text FROM $wpdb->options WHERE option_name NOT LIKE '\\_%' AND option_name NOT LIKE 'guardngin%' AND option_name NOT LIKE 'widget\\_%' AND option_name NOT LIKE 'theme\\_mods\\_%' AND option_name NOT IN ( 'rewrite_rules', 'cron', 'et_divi' ) AND option_value LIKE '%href%' AND " . self::like( 'option_value', $words ) . ' LIMIT 30', ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB -- escaped in like().
			// Not always a whole tag: it can be a piece of one, in a list that PHP or a script has written.
			preg_match_all( '~href\s*=\s*["\']?\s*([^"\'\s>]+)~i', str_replace( array( '\\/', '\\"' ), array( '/', '"' ), $row['text'] ), $all );
			array_filter( $all[1], $is ) && $stays( 'address', 'the setting ' . $row['name'] );
		}
		foreach ( (array) $wpdb->get_results( "SELECT p.ID AS id, p.post_type AS type, p.post_title AS title, m.meta_value AS text FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key IN ( '" . implode( "','", self::BUILDERS ) . "' ) AND " . self::like( 'm.meta_value', $words ) . ' LIMIT 30', ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB -- escaped above.
			$stays( self::mentions( $row['text'], $paths ), self::name( $row ) );
		}
		if ( $wpdb->last_error ) {
			return null;
		}
		$out['left']         = array_map( 'strval', array_keys( $out['left'] ) );
		self::$links[ $key ] = $out;
		return $out;
	}

	/**
	 * These pieces of text in a question to the database.
	 *
	 * @param string   $field Column.
	 * @param string[] $words See words().
	 * @return string SQL, escaped.
	 */
	private static function like( $field, $words ) {
		global $wpdb;
		$out = array();
		foreach ( $words as $word ) {
			$out[] = $wpdb->prepare( "$field LIKE %s", '%' . $wpdb->esc_like( $word ) . '%' ); // phpcs:ignore WordPress.DB
		}
		return '( ' . implode( ' OR ', $out ) . ' )';
	}

	/**
	 * A post as it is in the database now.
	 *
	 * @param int $id Number.
	 * @return object|null
	 */
	private static function post( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $wpdb->posts WHERE ID = %d", $id ) );
	}

	// ---------------------------------------------------------------- One part of the clean-up.

	/**
	 * What goes with the plugin, for the list of things of the job.
	 *
	 * @param array $job Job. Gets "page": the pages and the links that stay.
	 * @return array|null A thing, or empty when there is no such page. Null = the database did not answer.
	 */
	public static function thing( &$job ) {
		unset( $job['page'] );
		if ( ! self::is( $job['slug'] ) ) {
			return array();
		}
		self::$links = array();
		$pages       = self::pages();
		if ( null === $pages ) {
			// A plugin that is off shows nothing. So nothing is lost when it goes, and nobody touches the page.
			return empty( $job['whole']['on'] ) && 'the database' !== substr( self::why(), 0, 12 ) ? array() : null;
		}
		if ( ! $pages ) {
			return array();
		}
		$links = self::links( $pages );
		if ( null === $links ) {
			return null;
		}
		$todo = array();
		foreach ( array_keys( $pages ) as $id ) {
			$todo[] = 'page:' . $id;
		}
		$job['page'] = array( 'pages' => $pages, 'left' => $links['left'], 'from' => array_values( array_unique( $links['todo'] ) ) );
		return array( 'kind' => 'page', 'name' => array_merge( $todo, array_keys( $links['todo'] ) ), 'parts' => 0, 'rows' => 0, 'own' => true );
	}

	/**
	 * One part of the copy: how it is now, and how it will be.
	 *
	 * @param array  $job    Job.
	 * @param string $target One of the names of the thing.
	 * @return string|null Text for the copy. Null = it is not as it was a moment ago.
	 */
	public static function part( $job, $target ) {
		list( $kind, $id ) = explode( ':', $target, 2 );
		$is                = self::is_it( $job );
		$one               = null;
		if ( 'page' === $kind ) {
			$post = self::post( $id );
			$one  = $post && 'publish' === $post->post_status ? array( 'url' => $job['page']['pages'][ $id ]['url'], 'title' => $job['page']['pages'][ $id ]['title'] ) : null;
		} elseif ( 'text' === $kind ) {
			$text = GuardNgin_Site_Text::read( $id );
			$new  = null === $text ? null : GuardNgin_Link_Out::out( $text, $is );
			$one  = $new && $new['out'] ? array( 'name' => $id, 'where' => GuardNgin_Site_Text::where( $id ), 'old' => $text, 'new' => $new['text'] ) : null;
		} elseif ( 'menu' === $kind ) {
			global $wpdb;
			$post = self::post( $id );
			$meta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key AS k, meta_value AS v FROM $wpdb->postmeta WHERE post_id = %d ORDER BY meta_id", $id ), ARRAY_A );
			$in   = wp_get_object_terms( (int) $id, 'nav_menu', array( 'fields' => 'ids' ) );
			$name = wp_get_object_terms( (int) $id, 'nav_menu', array( 'fields' => 'names' ) );
			$one  = $post && 'nav_menu_item' === $post->post_type && $meta && is_array( $in ) && $in ? array( 'where' => 'the menu "' . GuardNgin_Text::short( wp_strip_all_tags( $name[0] ) ) . '"', 'post' => (array) $post, 'meta' => $meta, 'in' => array_map( 'intval', $in ) ) : null;
		}
		return $one ? serialize( array( 'kind' => $kind, 'id' => $id ) + $one ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * Does an address lead to a page of this job?
	 *
	 * @param array $job Job.
	 * @return callable
	 */
	private static function is_it( $job ) {
		$paths = self::paths( $job['page']['pages'] );
		return static function ( $url ) use ( $paths ) {
			return '' !== self::leads( $url, $paths );
		};
	}

	/**
	 * The seal of one part: nobody else can let Undo write something into a page.
	 *
	 * @param string $key Key of the job.
	 * @param int    $n   Number of the part.
	 * @param string $raw Text of the copy.
	 * @return string
	 */
	public static function seal( $key, $n, $raw ) {
		return GuardNgin_Clean::seal( $key, 'page', $n . '|' . hash( 'sha256', $raw ) );
	}

	/**
	 * Read one part.
	 *
	 * @param array $job Job.
	 * @param int   $n   Number of the thing.
	 * @param int   $at  Number of the part.
	 * @return array|null|false Null = it is not in the copy, or it is not ours. False = the database did not answer.
	 */
	private static function saved( $job, $n, $at ) {
		$copy = GuardNgin_Clean_Copy::get( $job['key'], $n, $at );
		if ( ! $copy ) {
			return null === GuardNgin_Clean_Copy::has( $job['key'], $n, 1, $at ) ? false : null;
		}
		$one = GuardNgin_Clean::fits( $job, 'page', $at . '|' . hash( 'sha256', $copy['raw'] ) ) ? unserialize( $copy['raw'], array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return is_array( $one ) ? $one : null;
	}

	/**
	 * Number of the thing with the pages.
	 *
	 * @param array $job Job.
	 * @return int|null Null = this job has none.
	 */
	public static function at( $job ) {
		foreach ( $job['things'] as $n => $t ) {
			if ( 'page' === $t['kind'] ) {
				return $n;
			}
		}
		return null;
	}

	/**
	 * Do one part. First the redirect, which does nothing as long as the page is there, then the page: so its address is never lost.
	 *
	 * @param array $job Job. Where a link stayed is written into it.
	 * @param int   $at  Number of the part.
	 * @return bool|null Null = that was the last one. False = it cannot be done, so everything has to go back.
	 */
	public static function change( &$job, $at ) {
		$n = self::at( $job );
		if ( null === $n || $at >= count( $job['things'][ $n ]['name'] ) ) {
			return null;
		}
		$one = self::saved( $job, $n, $at );
		if ( ! $one ) {
			return false;
		}
		if ( 'page' === $one['kind'] ) {
			$row = GuardNgin_Redirects::load() && GuardNgin_Redirect_List::ready() ? self::redirect( (int) $one['id'], $one['url'], $one['title'] ) : null;
			$is  = is_object( $row ) ? GuardNgin_Redirect_List::same_old( $row ) : null;
			if ( ! is_object( $row ) || ( $is && ( self::MADE !== $is->made || $is->new !== $row->new ) ) || ( ! $is && ! GuardNgin_Redirect_List::insert( $row ) ) ) {
				return false;
			}
			self::here( 'redirect made' );
			$post = self::post( $one['id'] );
			if ( $post && 'publish' === $post->post_status ) {
				GuardNgin_Site_Text::save( (int) $one['id'], array( 'post_status' => 'draft' ) );
				$post = self::post( $one['id'] );
			}
			self::here( 'page hidden' );
			return $post && 'draft' === $post->post_status;
		}
		if ( 'menu' === $one['kind'] ) {
			$post = self::post( $one['id'] );
			if ( $post && 'nav_menu_item' === $post->post_type ) {
				wp_delete_post( (int) $one['id'], true ); // All of it is in the copy.
			}
			self::here( 'menu changed' );
			return ! self::post( $one['id'] );
		}
		if ( in_array( GuardNgin_Site_Text::change( $one ), array( 'other', 'no' ), true ) ) {
			$job['page']['left'][] = $one['where']; // Somebody has changed it since the copy: their text stays. Or the website does not take it.
		}
		$job['page']['left'] = array_values( array_unique( $job['page']['left'] ) );
		self::here( 'link out' );
		return true;
	}

	/**
	 * Put everything back: first the pages, then the links, and at the end the redirects.
	 *
	 * @param array $job  Job.
	 * @param bool  $over Was the clean-up at its end? Else a draft counts only when there is the redirect of GuardNgin for it: then GuardNgin
	 *                    made it one.
	 * @return string|null|false Empty, or sentences about what could not be put back. Null = the database refuses it now. False = the time of
	 *                           this request is up.
	 */
	public static function back( $job, $over ) {
		$n = self::at( $job );
		if ( null === $n || ! GuardNgin_Redirects::load() ) {
			return null === $n ? '' : null;
		}
		self::$links = array();
		$say         = array();
		$rows        = array();
		$did         = 0;
		foreach ( $job['things'][ $n ]['name'] as $at => $target ) {
			if ( $did && ! GuardNgin_Job::more() ) { // Each request puts at least one thing back, so it comes to an end.
				return false;
			}
			$one = self::saved( $job, $n, $at );
			if ( false === $one ) {
				return null;
			}
			list( $kind, $id ) = explode( ':', $target, 2 );
			if ( 'page' === $kind ) {
				$p   = $job['page']['pages'][ $id ];
				$row = self::redirect( (int) $id, $p['url'], $p['title'] );
				$is  = is_object( $row ) && GuardNgin_Redirects::state()['v'] ? GuardNgin_Redirect_List::same_old( $row ) : null;
				$own = $is && self::MADE === $is->made && $is->new === $row->new;
				$is  = self::show( (int) $id, $p, $own || $over );
				if ( null === $is ) {
					return null;
				}
				$did += is_int( $is ) ? $is : 0;
				if ( is_string( $is ) ) {
					$say[] = $is;
				} elseif ( $own ) {
					$rows[ $p['url'] ] = (int) GuardNgin_Redirect_List::same_old( $row )->id;
				}
				self::here( 'page shown' );
				continue;
			}
			if ( ! $one ) {
				if ( $at < $job['things'][ $n ]['parts'] ) {
					$say[] = 'One link to the page does not come back, because its part of the copy is gone.';
				}
				continue;
			}
			if ( 'menu' === $kind ) {
				$is = self::menu_in( $one );
				if ( null === $is ) {
					return null;
				}
				$did += $is ? 1 : 0;
				if ( false === $is ) {
					$say[] = 'The link in ' . $one['where'] . ' does not come back, because this menu is gone.';
				}
				self::here( 'menu back' );
				continue;
			}
			$is = GuardNgin_Site_Text::back( $one );
			if ( 'no' === $is ) {
				return null;
			}
			$did += 'done' === $is ? 1 : 0;
			if ( 'other' === $is && ! in_array( $one['where'], $job['page']['left'], true ) ) {
				$say[] = 'The link in ' . $one['where'] . ' does not come back, because somebody changed this text meanwhile. Their change stays.';
			}
			self::here( 'link back' );
		}
		if ( $did || $rows ) {
			self::fresh( $job ); // Before the redirect goes: as long as it is there, this is done again after a kill.
			self::here( 'caches empty' );
		}
		if ( $rows ) {
			GuardNgin_Redirect_List::remove( array_values( $rows ) );
			self::here( 'redirect gone' );
		}
		return $say ? ' ' . implode( ' ', array_unique( $say ) ) : '';
	}

	/**
	 * Show a page again.
	 *
	 * @param int   $id  Number.
	 * @param array $p   title, url.
	 * @param bool  $own Did GuardNgin hide it?
	 * @return int|string|null 1 = it is public again, 0 = it was public. Text = why not. Null = the database refuses it.
	 */
	private static function show( $id, $p, $own ) {
		global $wpdb;
		$post = self::post( $id );
		$name = 'The page "' . $p['title'] . '"';
		if ( ! $post ) {
			return $wpdb->last_error ? null : $name . ' does not come back, because somebody deleted it.';
		}
		if ( 'publish' === $post->post_status || ( 'draft' === $post->post_status && ! $own ) ) {
			return 0;
		}
		if ( 'draft' !== $post->post_status ) {
			return $name . ' stays as it is, because somebody changed it meanwhile.';
		}
		$there = url_to_postid( $p['url'] );
		if ( $there && $there !== $id ) {
			return $name . ' stays a draft, because another page has its address now.';
		}
		GuardNgin_Site_Text::save( $id, array( 'post_status' => 'publish' ) );
		$post = self::post( $id );
		return $post && 'publish' === $post->post_status ? 1 : null;
	}

	/**
	 * Put a point of a menu back, with its number.
	 *
	 * @param array $one Part of the copy.
	 * @return int|false|null 1 = it is back, 0 = it was there. False = its menu is gone. Null = the database refuses it.
	 */
	private static function menu_in( $one ) {
		$id   = (int) $one['id'];
		$post = self::post( $id );
		$in   = array_values( array_filter( $one['in'], static function ( $term ) {
			return term_exists( $term, 'nav_menu' );
		} ) );
		if ( $post && 'nav_menu_item' === $post->post_type && array_intersect( (array) wp_get_object_terms( $id, 'nav_menu', array( 'fields' => 'ids' ) ), $one['in'] ) ) {
			return 0;
		}
		if ( ! $in || ( $post && 'nav_menu_item' !== $post->post_type ) ) {
			return false;
		}
		if ( ! $post ) {
			$new = $one['post'];
			unset( $new['ID'], $new['filter'] );
			GuardNgin_Site_Text::plainly( static function () use ( $new, $id ) {
				wp_insert_post( wp_slash( array( 'import_id' => $id ) + $new ) );
			} );
			$post = self::post( $id );
			if ( ! $post || 'nav_menu_item' !== $post->post_type ) {
				return null;
			}
		}
		self::here( 'menu half' );
		delete_post_meta( $id, '_menu_item_type' ); // Killed in the middle of this the last time: all of them again.
		foreach ( array_unique( array_column( $one['meta'], 'k' ) ) as $key ) {
			delete_post_meta( $id, $key );
		}
		foreach ( $one['meta'] as $m ) {
			add_post_meta( $id, $m['k'], wp_slash( maybe_unserialize( $m['v'] ) ) );
		}
		// The last one: with it the point is in the menu again.
		return is_wp_error( wp_set_object_terms( $id, $in, 'nav_menu' ) ) ? null : 1;
	}

	/**
	 * The redirect for a page.
	 *
	 * @param int    $id    Number of the page.
	 * @param string $url   Its address.
	 * @param string $title Its title.
	 * @return object|array See GuardNgin_Redirect_List::clean().
	 */
	private static function redirect( $id, $url, $title ) {
		$row = GuardNgin_Redirect_List::clean( array( 'old' => $url, 'new' => home_url( '/' ), 'kind' => 'one', 'code' => 301, 'made' => self::MADE, 'ref' => $id, 'note' => 'The page "' . $title . '" went with the plugin WP Sitemap Page' ) );
		if ( is_object( $row ) ) {
			$row->early = 0; // Somebody publishes the page again: then it opens.
		}
		return $row;
	}

	/**
	 * Saved pages and the saved styles of Divi still know the links.
	 *
	 * @param array $job Job.
	 */
	public static function fresh( $job ) {
		GuardNgin_Redirects::load();
		GuardNgin_Site_Text::fresh();
		GuardNgin_Redirect_List::forget( array_values( self::paths( $job['page']['pages'] ) ), 1 );
	}

	/**
	 * A place where PHP could be killed.
	 *
	 * @param string $name Name.
	 */
	private static function here( $name ) {
		GuardNgin_Clean::$pause && call_user_func( GuardNgin_Clean::$pause, $name );
	}

	// ---------------------------------------------------------------- The website before and after it.

	/**
	 * One question to the website in each call. Before: how are the pages? After: is everything there except the link, does the old address lead
	 * to the home page, and do the lists for Google answer as before?
	 *
	 * @param array $job   Job. What was seen before is written into it.
	 * @param int   $n     Which one, from 0.
	 * @param bool  $after After the clean-up?
	 * @return string|null Empty = good. Null = that was the last one. Else what is wrong, to stand behind "because" and "After the clean-up".
	 */
	public static function look( &$job, $n, $after ) {
		if ( empty( $job['page']['pages'] ) ) {
			return null;
		}
		$T = 'GuardNgin_Redirect_Test';
		GuardNgin_Redirects::load();
		if ( ! isset( $job['page']['look'] ) ) {
			if ( $after ) {
				return null;
			}
			$job['page']['look'] = array();
			foreach ( self::looks( $job ) as $url ) {
				$job['page']['look'][] = array( 'url' => $url, 'was' => '' );
			}
			$job['page']['xml'] = array();
		}
		if ( isset( $job['page']['look'][ $n ] ) ) {
			return self::compare( $job, $n, $after );
		}
		$n    -= count( $job['page']['look'] );
		$pages = array_values( $job['page']['pages'] );
		if ( isset( $pages[ $n ] ) ) {
			$url = $pages[ $n ]['url'];
			$say = GuardNgin_Text::short( $T::read( $url ) );
			for ( $try = 0; $try < 2; ++$try ) {
				$bad = '';
				foreach ( $after ? array( trailingslashit( $url ), untrailingslashit( $url ) ) : array( $url ) as $one ) {
					$is = $T::ask( array( array( add_query_arg( 'guardngin', wp_rand(), $one ), '', true ) ) )[0];
					if ( ! $after ) {
						$bad = 200 === $is['code'] ? $bad : 'the address ' . $say . ' ' . $T::why( $is ) . ' already before it';
					} elseif ( 301 !== $is['code'] || 'GuardNgin' !== $is['by'] || $T::page( $is['to'] ) !== $T::page( home_url( '/' ) ) ) {
						$bad = 'the old address ' . $say . ' did not lead to the home page: it ' . $T::why( $is );
					}
				}
				if ( '' === $bad ) {
					return '';
				}
				$after && self::fresh( $job );
			}
			return $bad;
		}
		$n  -= count( $pages );
		$xml = array( '/sitemap_index.xml', '/sitemap.xml', '/wp-sitemap.xml' );
		if ( ! isset( $xml[ $n ] ) ) {
			return null;
		}
		for ( $try = 0; $try < 2; ++$try ) {
			$is = $T::ask( array( array( add_query_arg( 'guardngin', wp_rand(), home_url( $xml[ $n ] ) ), '', true ) ) )[0];
			$is = $is['code'] . ' ' . ( '' === $is['to'] ? '' : $T::page( $is['to'] ) );
			if ( ! $after ) {
				$job['page']['xml'][ $n ] = $is;
				return '';
			}
			if ( ! isset( $job['page']['xml'][ $n ] ) || $job['page']['xml'][ $n ] === $is ) {
				return '';
			}
		}
		return 'the list for Google ' . $xml[ $n ] . ' did not answer as before';
	}

	/**
	 * Which pages are compared? The home page, one more, and some whose own text changes. Never the page that goes.
	 *
	 * @param array $job Job.
	 * @return string[] Addresses.
	 */
	private static function looks( $job ) {
		$own = array_column( $job['page']['pages'], 'url' );
		$out = array_values( array_diff( array( home_url( '/' ) ), $own ) );
		$t   = $job['things'][ self::at( $job ) ];
		foreach ( $t['name'] as $target ) {
			$id   = 0 === strpos( $target, 'text:post:' ) ? (int) substr( $target, 10 ) : 0;
			$post = $id ? get_post( $id ) : null;
			if ( $post && GuardNgin_Tools::is_seen( $post->post_type ) && '' === $post->post_password ) {
				$out[] = (string) get_permalink( $id );
			}
		}
		foreach ( $job['pages'] as $p ) {
			if ( ! empty( $p['must'] ) ) {
				$out[] = $p['url'];
			}
		}
		return array_slice( array_values( array_unique( array_diff( $out, $own ) ) ), 0, self::PAGES );
	}

	/**
	 * Compare one page.
	 *
	 * @param array $job   Job.
	 * @param int   $n     Which one.
	 * @param bool  $after After the clean-up?
	 * @return string See look().
	 */
	private static function compare( &$job, $n, $after ) {
		$one     = $job['page']['look'][ $n ];
		$is      = self::is_it( $job );
		$page    = 'the page ' . GuardNgin_Text::short( $one['url'] );
		$without = static function ( $html ) use ( $is ) {
			return (string) preg_replace_callback(
				GuardNgin_Link_Out::LINK,
				static function ( $m ) use ( $is ) {
					return $is( GuardNgin_Link_Out::attribute( $m[0], 'href' ) ) ? ' ' : $m[0];
				},
				$html
			);
		};
		if ( $after ) {
			$bad = GuardNgin_Site_Text::same( $one['url'], $one['was'], $without );
			return '' === $bad ? '' : $page . ' ' . $bad;
		}
		$was = GuardNgin_Site_Text::before( $one['url'], $without );
		if ( null === $was ) {
			return $page . ' gave no clear answer';
		}
		$job['page']['look'][ $n ]['was'] = $was;
		return '';
	}

	// ---------------------------------------------------------------- Words.

	/**
	 * For History: what happened to the page.
	 *
	 * @param array $job Job at its end.
	 * @return string
	 */
	public static function says( $job ) {
		if ( empty( $job['page']['pages'] ) ) {
			return '';
		}
		GuardNgin_Redirects::load();
		$say = '';
		foreach ( $job['page']['pages'] as $p ) {
			$say .= ' The page "' . $p['title'] . '" is a draft now, and its address ' . GuardNgin_Redirect_Test::read( $p['url'] ) . ' leads to the home page.';
		}
		$from = array_diff( $job['page']['from'], $job['page']['left'] );
		$say .= $from ? ' The links to it are gone from: ' . GuardNgin_Tools::join( array_values( $from ), 6 ) . '.' : '';
		return $say . self::left( $job['page']['left'] );
	}

	/**
	 * Links that stay.
	 *
	 * @param string[] $left Where.
	 * @return string
	 */
	private static function left( $left ) {
		return $left ? ' A link to it stays in ' . GuardNgin_Tools::join( $left, 6 ) . '. It leads to the home page.' : '';
	}

	/**
	 * What the page says about it as long as the plugin is here.
	 *
	 * @param array  $u     Unit of GuardNgin_Goes::plan().
	 * @param string $alarm What stops every clean-up now, a sentence. Empty = nothing.
	 * @param string $when  The day, empty = with the next check.
	 * @return array|null|false Item. Null = nothing to say: somebody decided that it stays. False = no page shows it, so it is one of many.
	 */
	public static function point( $u, $alarm = '', $when = '' ) {
		if ( ! self::is( $u['slug'] ) || is_multisite() || ! wp_is_file_mod_allowed( 'guardngin_goes' ) ) {
			return false;
		}
		$t     = 'GuardNgin_Tools';
		$id    = GuardNgin_Goes::ID . $u['slug'];
		$keep  = array( 'fixes' => array( GuardNgin_Goes::FIX . $u['slug'] ) );
		$why   = self::why();
		if ( '' === $u['stays'] ) {
			$pages = self::pages();
			$links = $pages ? self::links( $pages ) : null;
			if ( ! $pages ) {
				return false;
			}
			$names = array();
			foreach ( $pages as $p ) {
				$names[] = '"' . $p['title'] . '"';
			}
			$waits = '' !== $alarm ? ' It waits: ' . $alarm : ( isset( $u['waits'] ) ? ' It waits, because ' . $u['waits'] . '.' : ( ! empty( $u['soon'] ) ? ' It goes in the next minutes.' /* join 1517 */ : ( '' === $when ? '' : ' GuardNgin does it on ' . $when . '.' ) ) );
			return $t::item( $id, 'ok', $u['name'] . ' is not needed any more, and GuardNgin deletes it by itself', 'It only makes the list on the page ' . $t::join( $names, 4 ) . '. The page becomes a draft, its address leads to the home page, and the links to it go.' . ( $links ? self::left( $links['left'] ) : '' ) . ' GuardNgin makes a copy first and tests the website. Undo works for ' . GuardNgin_Clean::DAYS . ' days.' . $waits ) + $keep;
		}
		if ( $why !== $u['stays'] ) {
			return ! empty( $u['person'] ) && '' !== $why ? null : false;
		}
		if ( ! preg_match( '~^the (?:page|post|entry) ~', $why ) ) {
			return $t::item( $id, 'info', $u['name'] . ' stays for now', 'It stays, because ' . $why . '.' );
		}
		return $t::item( $id, 'ask', $u['name'] . ' is not needed, but its page needs a look', 'It stays, because ' . $why . '. Nobody needs the list of pages? Take ' . self::MARK . '] out of the page. Then GuardNgin deletes the plugin by itself. Somebody needs it? Press the button to keep it.' ) + $keep + array( 'who' => 'client' );
	}
}
