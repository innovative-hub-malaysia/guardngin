<?php
/**
 * The year in the copyright line of the website. Every January it is an old one, and a visitor who reads it thinks that nobody is there any
 * more. GuardNgin writes the present year. lane copyright-year.
 *
 * Only in the part that every page has: the footer of Divi's Theme Builder and the text in the bottom bar of Divi, widgets that are shown, the
 * footer of a block theme, and the settings of the theme. Never in pages and posts, and never in a file of the theme: the next update of the
 * theme would bring the old year back, so there is only a point that says where it is.
 *
 * Which year is meant says GuardNgin_Year_Text. Finding, writing and comparing does GuardNgin_Site_Text.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-site-text.php';
require_once __DIR__ . '/class-guardngin-year-text.php';

/**
 * Class GuardNgin_Year
 */
class GuardNgin_Year {

	const FIX = 'copyright-year';

	/** Option: key, raws, seals, pages. The texts of before, for Undo and for a later request. Only of the last change: the one before that is a year old. */
	const COPY = 'guardngin_year_copy';

	/** Option: name of the text => the year that GuardNgin wrote there. When an older one is there again, somebody wants it so. */
	const DONE = 'guardngin_year_done';

	/** How the sign and the word stand in the database. */
	const WORDS = array( '©', '&copy;', '&#169;', '&#xa9;', '\u00a9', '(c)', 'copyright' );

	/** These translate the words of a finished page, wherever they come from. With another year the line has no translation any more. */
	const TRANSLATORS = array( 'translatepress-multilingual/index.php', 'weglot/weglot.php' );

	/** How a footer names a saved part that it shows: Divi 4, Divi 5, WordPress. */
	const NAMES = '~(?:global_module="|"globalModule":"|<!-- wp:block \{"ref":)(\d+)~';

	/** So many bytes of a file of the theme are read, and so many files. */
	const BYTES = 300000;
	const FILES = 400;

	// ---------------------------------------------------------------- Which year.

	/**
	 * The present year in the time zone of the website.
	 *
	 * @return int
	 */
	public static function now() {
		return (int) wp_date( 'Y', (int) GuardNgin_Htaccess::now() );
	}

	/**
	 * It is the night of the new year, and this round began in the old one. The next night does it.
	 *
	 * @return bool
	 */
	private static function is_early() {
		$now   = (int) GuardNgin_Htaccess::now();
		$round = GuardNgin_Lock::fresh( GuardNgin_Results::ROUND );
		return is_array( $round ) && isset( $round['started'] ) && '01-01' === wp_date( 'm-d', $now ) && (int) wp_date( 'G', $now ) < 6 && wp_date( 'Y', $round['started'] ) !== wp_date( 'Y', $now );
	}

	// ---------------------------------------------------------------- Where.

	/**
	 * The texts that stand on every page and have a copyright line.
	 *
	 * @return array|null Name => text. Null = the database did not answer.
	 */
	private static function texts() {
		$all  = GuardNgin_Site_Text::find( array_merge( self::WORDS, array( 'global_module', 'globalModule', 'wp:block ' ) ) );
		$used = null === $all ? null : self::layouts();
		if ( null === $used ) {
			return null;
		}
		$out = array();
		$ref = array();
		foreach ( $all as $name => $text ) {
			if ( self::is_everywhere( $name, $used ) ) {
				$out[ $name ] = $text;
				preg_match_all( self::NAMES, $text, $m );
				$ref = array_merge( $ref, $m[1] );
			}
		}
		foreach ( array_unique( $ref ) as $id ) {
			if ( isset( $all[ "post:$id" ] ) ) {
				$out[ "post:$id" ] = $all[ "post:$id" ];
			}
		}
		return $out;
	}

	/**
	 * Footers of Divi that a template names. Others are left over, and no visitor sees them. All of them are, when Divi is not the theme any more.
	 *
	 * @return array|null Numbers. Null = the database did not answer.
	 */
	private static function layouts() {
		if ( ! post_type_exists( 'et_footer_layout' ) ) {
			return array();
		}
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_et_footer_layout_id' AND p.post_type = 'et_template' AND p.post_status = 'publish'" );
		return $wpdb->last_error || ! is_array( $ids ) ? null : array_map( 'intval', $ids );
	}

	/**
	 * Does this text stand on every page?
	 *
	 * @param string $name Name of the text.
	 * @param int[]  $used See layouts().
	 * @return bool
	 */
	private static function is_everywhere( $name, $used ) {
		list( $kind, $id, $way ) = explode( ':', $name, 3 ) + array( '', '', '' );
		if ( 'post' === $kind ) {
			$type = get_post_type( (int) $id );
			return 'et_footer_layout' === $type ? in_array( (int) $id, $used, true ) : 'wp_template_part' === $type && true === has_term( 'footer', 'wp_template_part_area', (int) $id );
		}
		if ( 'et_divi' === $id ) {
			return 'custom_footer_credits' === $way && GuardNgin_Tools::divi();
		}
		if ( 0 !== strpos( $id, 'widget_' ) ) {
			return true; // Settings of the theme that is on.
		}
		if ( ! preg_match( '~^(\d+)/(?:text|content)$~', $way, $m ) ) {
			return false;
		}
		foreach ( (array) get_option( 'sidebars_widgets', array() ) as $bar => $widgets ) {
			if ( 'wp_inactive_widgets' !== $bar && 0 !== strpos( (string) $bar, 'orphaned_widgets' ) && is_array( $widgets ) && in_array( substr( $id, 7 ) . '-' . $m[1], $widgets, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every place with an old year or one that has not come yet, by what happens with it.
	 *
	 * @return array|null todo, ask (somebody wrote the old year again), words (a translation belongs to it): name => text. later: words for a
	 *                    person => year. others: the same for what looks like the line of somebody else. old: the years that visitors read. now: is the present year somewhere? Null = the database did not answer.
	 */
	public static function places() {
		$all = self::texts();
		if ( null === $all ) {
			return null;
		}
		$now  = self::now();
		$done = (array) get_option( self::DONE, array() );
		$out  = array( 'todo' => array(), 'ask' => array(), 'words' => array(), 'later' => array(), 'others' => array(), 'old' => array(), 'now' => false );
		// These keep a translation beside the text of a setting. With another text it does not fit any more, and the other language is gone.
		$lang = defined( 'WPML_ST_VERSION' ) || function_exists( 'pll__' );
		$page = (bool) array_filter( self::TRANSLATORS, array( 'GuardNgin_Tools', 'active' ) );
		foreach ( $all as $name => $text ) {
			$is   = array();
			$back = false;
			foreach ( GuardNgin_Year_Text::find( $text, $now ) as $one ) {
				$is[ $one['kind'] ][] = $one['line'];
				// Older than what GuardNgin wrote, perhaps years ago: a person wants it so. What GuardNgin wrote itself last January is not.
				$back = $back || ( isset( $done[ $name ] ) && $one['is'] < (int) $done[ $name ] );
			}
			$others = GuardNgin_Year_Text::others( $text, $now );
			if ( $others ) {
				$out['others'][ GuardNgin_Site_Text::where( $name ) ] = implode( ', ', $others );
			}
			if ( isset( $is['later'] ) ) {
				$out['later'][ GuardNgin_Site_Text::where( $name ) ] = $is['later'][0];
			}
			if ( isset( $is['old'] ) ) {
				$why                  = $page || ( $lang && 0 === strpos( $name, 'option:' ) ) ? 'words' : ( $back ? 'ask' : 'todo' );
				$out[ $why ][ $name ] = $text;
				$out['old']           = array_merge( $out['old'], $is['old'] );
			}
			$out['now'] = $out['now'] || isset( $is['now'] );
		}
		$out['old'] = array_values( array_unique( $out['old'] ) );
		return $out;
	}

	// ---------------------------------------------------------------- The points.

	/**
	 * The step of the check.
	 *
	 * @return array Points.
	 */
	public static function year() {
		$t = 'GuardNgin_Tools';
		$p = self::places();
		if ( null === $p ) {
			return array( $t::item( 'content-year', 'info', 'The year in the copyright line: not checked', 'The database did not answer. The next check looks again.' ) + array( 'unknown' => 'try' ) );
		}
		$now = self::now();
		$in  = static function ( $texts ) use ( $t ) {
			return $t::join( array_values( array_unique( array_map( array( 'GuardNgin_Site_Text', 'where' ), array_keys( $texts ) ) ) ) );
		};
		$out = array();
		$old = 'The copyright line has an old year: ' . implode( ', ', $p['old'] );
		if ( $p['todo'] ) {
			$out[] = $t::item( 'content-year', 'fix', $old, 'It is in ' . $in( $p['todo'] ) . '. GuardNgin writes ' . $now . ' there and compares the pages before and after. Nothing else changes. It does this by itself in the next night, unless somebody presses Ignore here.', self::FIX );
		} elseif ( $p['ask'] ) {
			$out[] = $t::item( 'content-year', 'ask', 'Somebody wrote the old year into the copyright line again: ' . implode( ', ', $p['old'] ), 'It is in ' . $in( $p['ask'] ) . '. GuardNgin wrote ' . $now . ' there, and somebody changed it back. So it does not do this again by itself. The button does it.', self::FIX );
		} elseif ( $p['words'] ) {
			$out[] = $t::item( 'content-year', 'ask', 'The copyright line has an old year, also in the translation: ' . implode( ', ', $p['old'] ), 'It is in ' . $in( $p['words'] ) . '. This website has more than one language, and a translation belongs to this text. So please change the year there, and in the translation too. GuardNgin changes nothing here.' );
		} else {
			$file = self::shown();
			if ( $file ) {
				$out[] = $file;
			} elseif ( $p['now'] ) {
				$out[] = $t::item( 'content-year', 'ok', 'The copyright line has the present year: ' . $now );
			} elseif ( $p['others'] && ! $p['later'] ) {
				$out[] = $t::item( 'content-year', 'info', 'The copyright line looks like one of somebody else: ' . implode( ', ', array_unique( $p['others'] ) ), 'It is in ' . $t::join( array_keys( $p['others'] ) ) . ', right behind words about a photo, a map or who made the website, so GuardNgin leaves the year as it is.' );
			}
		}
		if ( $p['later'] ) {
			$say = array();
			foreach ( $p['later'] as $where => $line ) {
				$say[] = $line . ' in ' . $where;
			}
			$out[] = $t::item( 'content-year-later', 'info', 'The copyright line has a year that has not come yet', ucfirst( $t::join( $say ) ) . '. GuardNgin leaves it as it is.' );
		}
		return $out;
	}

	/**
	 * Does a visitor read an old year in the footer, although no text in the database has it? Then it is in a file of the theme, or a page
	 * builder keeps it.
	 *
	 * @return array|null Point.
	 */
	private static function shown() {
		$r    = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), home_url( '/' ) ), array( 'timeout' => GuardNgin_Job::cap( GuardNgin_Pace::patience() ) ) );
		$at   = 200 === $r['code'] ? strripos( $r['body'], '<footer' ) : false;
		$line = '';
		foreach ( false === $at ? array() : GuardNgin_Year_Text::find( substr( $r['body'], $at ), self::now() ) as $one ) {
			$line = 'old' === $one['kind'] ? $one['line'] : $line;
		}
		if ( '' === $line ) {
			return null;
		}
		$file = self::file( $line );
		$why  = $file ? 'It is in the file ' . $file . ' of the theme. GuardNgin does not change files of a theme, because the next update of the theme brings the old ones back.' : 'GuardNgin does not know where the theme or the page builder keeps this text, so it changes nothing.';
		return GuardNgin_Tools::item( 'content-year', 'info', 'The theme has an old year in the copyright line: ' . $line, $why . ' Everything works, only the year is old.' ) + array( 'who' => 'team' );
	}

	/**
	 * In which file of the theme is this year?
	 *
	 * @param string $line Years.
	 * @return string Name, such as footer.php. Empty = in none.
	 */
	private static function file( $line ) {
		$all = array();
		foreach ( (array) wp_get_theme()->get_files( array( 'php', 'html' ), 3, true ) as $name => $path ) {
			$all[ $name ] = false === stripos( $name, 'footer' ) ? 1 : 0;
		}
		asort( $all );
		foreach ( array_slice( array_keys( $all ), 0, self::FILES ) as $name ) {
			foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
				$path = $dir . '/' . $name;
				$text = GuardNgin_Sight::readable( $path ) ? GuardNgin_Sight::ask( 'file_get_contents', $path, false, null, 0, self::BYTES ) : false;
				// Who wrote the file stands in a comment of it, and no visitor reads that.
				$text = is_string( $text ) ? (string) preg_replace( '~/\*.*?\*/~s', '', $text ) : '';
				if ( in_array( $line, array_column( GuardNgin_Year_Text::find( $text, self::now() ), 'line' ), true ) ) {
					return basename( $dir ) . '/' . $name;
				}
			}
		}
		return '';
	}

	// ---------------------------------------------------------------- The fix.

	/**
	 * Write the present year.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function change( $auto ) {
		$no = static function ( $message ) {
			return array( 'ok' => false, 'message' => $message . ' Nothing was changed.', 'later' => 'night' );
		};
		if ( $auto && self::is_early() ) {
			return $no( 'The new year has just begun. GuardNgin does this in the next night.' ) + array( 'none' => true );
		}
		$p = self::places();
		if ( null === $p ) {
			return $no( 'The database did not answer.' );
		}
		$texts = $p['todo'] + ( $auto ? array() : $p['ask'] );
		if ( ! $texts ) {
			return $no( 'GuardNgin found no old year that it can change.' ) + ( $auto ? array( 'none' => true ) : array() );
		}
		$pages = array();
		foreach ( self::pages() as $n => $url ) {
			$before = GuardNgin_Site_Text::before( $url, array( __CLASS__, 'without' ) );
			if ( null !== $before ) {
				$pages[ $url ] = $before;
			} elseif ( 0 === $n ) {
				return $no( 'The home page gave no good answer before the change.' ) + array( 'unsure' => true );
			}
		}
		// All of them wait: then the line says the same everywhere, and one Undo is enough.
		if ( array_filter( array_keys( $texts ), array( 'GuardNgin_Site_Text', 'is_open' ) ) ) {
			return $no( 'Somebody has this text open in the editor now.' ) + ( $auto ? array( 'none' => true ) : array() );
		}
		$now  = self::now();
		$key  = wp_generate_password( 12, false );
		$copy = array( 'key' => $key, 'year' => $now, 'raws' => array(), 'seals' => array(), 'pages' => $pages );
		foreach ( $texts as $name => $text ) {
			$raw = GuardNgin_Site_Text::copy( $name, $text, GuardNgin_Year_Text::fresh( $text, $now )['text'] );
			if ( null !== $raw ) { // Null: somebody has saved it in this moment. The next night looks again.
				$copy['raws'][]  = $raw;
				$copy['seals'][] = GuardNgin_Site_Text::seal( $key, $raw );
			}
		}
		if ( ! $copy['raws'] ) {
			return $no( 'Somebody is working on this text now.' );
		}
		update_option( self::COPY, $copy, false );
		if ( GuardNgin_Lock::fresh( self::COPY ) !== $copy ) {
			return $no( 'The database did not keep the copy for Undo.' );
		}
		if ( ! GuardNgin_Fixes::note( array(), array( 'copy' => $key, 'year' => $now ) ) ) {
			return $no( 'The database did not keep the note for Undo.' );
		}
		return self::write( $key, $now );
	}

	/**
	 * Write the texts of the copy, and compare the pages. Can be done twice.
	 *
	 * @param string $key Key of the copy.
	 * @param int    $now Year.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function write( $key, $now ) {
		$all = self::copies( $key );
		if ( ! $all ) {
			return array( 'ok' => false, 'message' => 'The copy of the texts is not there any more, so GuardNgin changed nothing more.', 'later' => true );
		}
		$in = array();
		foreach ( $all['texts'] as $one ) {
			$is = GuardNgin_Site_Text::change( $one );
			if ( 'done' === $is || 'was' === $is ) {
				$in[ $one['name'] ] = $one['where'];
			}
		}
		if ( ! $in ) {
			return array( 'ok' => false, 'message' => 'The website did not take the new year, so everything is as before.', 'later' => true );
		}
		GuardNgin_Site_Text::fresh();
		foreach ( $all['pages'] as $url => $before ) {
			$why = GuardNgin_Site_Text::same( $url, $before, array( __CLASS__, 'without' ) );
			if ( '' !== $why ) {
				self::back( $all['texts'] );
				return array( 'ok' => false, 'message' => 'A page ' . $why . ' after the change, so the old year is back. The page: ' . $url, 'later' => true ) + ( 'gave no clear answer' === $why ? array( 'unsure' => true ) : array() );
			}
		}
		$done = array_fill_keys( array_keys( $in ), $now ) + (array) get_option( self::DONE, array() );
		update_option( self::DONE, $done, false );
		return array(
			'ok'      => true,
			'message' => 'The copyright line has the year ' . $now . ' now, in ' . GuardNgin_Tools::join( array_values( array_unique( $in ) ) ) . '. The pages were compared before and after: nothing else changed.',
			'old'     => array(),
			'new'     => array( 'copy' => $key, 'year' => $now ),
		);
	}

	/**
	 * PHP was stopped after the note: bring it to its end, or take it back.
	 *
	 * @param array $old  Nothing.
	 * @param array $new  copy, year.
	 * @param bool  $back No test any more, only back.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function finish( $old, $new, $back ) {
		if ( ! isset( $new['copy'], $new['year'] ) || ! is_string( $new['copy'] ) ) { // join 160
			return array( 'ok' => false, 'message' => 'The note about this change is not complete any more, so GuardNgin changed nothing.', 'later' => true );
		}
		if ( ! $back ) {
			return self::write( $new['copy'], (int) $new['year'] );
		}
		$all = self::copies( $new['copy'] );
		$all && self::back( $all['texts'] );
		return array( 'ok' => false, 'message' => 'The test stopped every time, so the old year is back.', 'later' => true );
	}

	/**
	 * Undo.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		$all = isset( $line['new']['copy'] ) ? self::copies( $line['new']['copy'] ) : null;
		if ( ! $all ) {
			return array( 'ok' => false, 'message' => 'The texts of before are not there any more: GuardNgin keeps them only for the last change. Nothing was put back.' );
		}
		$is = self::back( $all['texts'] );
		if ( in_array( 'no', $is, true ) ) {
			return array( 'ok' => false, 'message' => 'The website did not take the old text. Please try it again.' );
		}
		if ( ! array_diff( $is, array( 'other' ) ) ) {
			return array( 'ok' => false, 'message' => 'The text was changed again after this. Nothing was put back.' );
		}
		return array( 'ok' => true, 'message' => 'The old year is back.' . ( in_array( 'other', $is, true ) ? ' One text was changed again after this, and it stays as it is.' : '' ) . ' GuardNgin does not change it again by itself.' );
	}

	/**
	 * Put the old texts back.
	 *
	 * @param array $texts See copies().
	 * @return array What happened with each, see GuardNgin_Site_Text::change().
	 */
	private static function back( $texts ) {
		$is = array_map( array( 'GuardNgin_Site_Text', 'back' ), $texts );
		GuardNgin_Site_Text::fresh();
		return $is;
	}

	/**
	 * The texts of one change.
	 *
	 * @param string $key Key.
	 * @return array|null texts, pages. Null = they are not there, or one of them was not written by GuardNgin.
	 */
	private static function copies( $key ) {
		$copy = GuardNgin_Lock::fresh( self::COPY );
		if ( ! is_array( $copy ) || ! isset( $copy['key'], $copy['raws'], $copy['seals'], $copy['pages'] ) || $copy['key'] !== $key ) {
			return null;
		}
		$out = array();
		foreach ( $copy['raws'] as $raw ) {
			$one = GuardNgin_Site_Text::open( $key, $raw, $copy['seals'] );
			if ( ! $one ) {
				return null;
			}
			$out[] = $one;
		}
		return $out ? array( 'texts' => $out, 'pages' => $copy['pages'] ) : null;
	}

	/**
	 * A page without the years of its copyright lines: they are the only thing that may change.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public static function without( $html ) {
		foreach ( GuardNgin_Year_Text::find( $html, self::now() ) as $one ) {
			$html = substr_replace( $html, '0000', $one['at'], 4 );
		}
		return $html;
	}

	/**
	 * Pages to compare: the home page and one more. On a slow website only the home page.
	 *
	 * @return array Addresses.
	 */
	private static function pages() {
		$all = GuardNgin_Pace::is_slow() ? array() : GuardNgin_Tools::sample_pages();
		return array_slice( array_values( array_unique( array_merge( array( home_url( '/' ) ), array_values( $all ) ) ) ), 0, 2 );
	}
}
