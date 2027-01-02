<?php
/**
 * Changes a text in the parts that every page has, such as the footer: layouts of Divi's Theme Builder, parts of a block theme, widgets and
 * settings of the theme. And in pages and posts.
 *
 * It finds the texts, makes a copy with a seal, writes only when the text is still the one in the copy, reads it again, empties the saved pages
 * and the styles of Divi, compares pages, and puts the old text back when nobody has changed it since. What a new text says, where the copy is
 * kept and when it happens is the work of who calls it. It keeps no state: every call looks at the website, so it can be done twice after PHP
 * was killed.
 *
 * A text has a name: "post:12", or "option:widget_text:3/text", that is the setting and the way into it.
 *
 *   foreach ( GuardNgin_Site_Text::find( array( 'Copyright' ) ) as $name => $text ) { ... }
 *   $raw  = GuardNgin_Site_Text::copy( $name, $text, $new );   keep $raw in a copy, and
 *   $seal = GuardNgin_Site_Text::seal( $key, $raw );           $seal beside it. $key: the change that it belongs to.
 *   $one  = GuardNgin_Site_Text::open( $key, $raw, $seal );    null: somebody else wrote it
 *   GuardNgin_Site_Text::change( $one );  GuardNgin_Site_Text::fresh();  GuardNgin_Site_Text::back( $one );
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Site_Text
 */
class GuardNgin_Site_Text {

	/** Kinds of posts that are parts of many pages. */
	const PARTS = array( 'et_footer_layout', 'et_header_layout', 'et_body_layout', 'et_pb_layout', 'wp_template_part', 'wp_template', 'wp_block', 'wp_navigation' );

	/** Kinds of posts with words of visitors. */
	const VISITORS = array( 'topic', 'reply' );

	/** So many texts come back. */
	const MOST = 1000;

	/** So many seconds after its last sign of life an editor counts as open, as in WordPress. */
	const OPEN = 150;

	/** So many marks of a page are kept, see marks(). */
	const MARKS = 800;

	// ---------------------------------------------------------------- Find and read.

	/**
	 * All texts that have one of these words.
	 *
	 * @param string[] $words Pieces of text, as they stand in the database. Small and capital letters are the same.
	 * @param bool     $pages Also pages, posts and the like, not only the parts of many pages.
	 * @return array|null Name => text. Null = the database did not answer.
	 */
	public static function find( $words, $pages = false ) {
		global $wpdb;
		$like = static function ( $field ) use ( $words, $wpdb ) {
			$out = array();
			foreach ( array_unique( $words ) as $word ) {
				$out[] = $wpdb->prepare( "$field LIKE %s", '%' . $wpdb->esc_like( $word ) . '%' ); // phpcs:ignore WordPress.DB
			}
			return '( ' . implode( ' OR ', $out ) . ' )';
		};
		$out  = array();
		$divi = GuardNgin_Tools::divi() || defined( 'ET_BUILDER_VERSION' ); // The second is for Extra and the plugin Divi Builder.
		$part = $divi ? self::PARTS : preg_grep( '~^et_~', self::PARTS, PREG_GREP_INVERT ); // After a change of the theme nobody sees them any more.
		$kind = array_unique( array_merge( $part, $pages ? array_diff( GuardNgin_Tools::seen_types(), self::VISITORS ) : array() ) );
		$rows = $words ? $wpdb->get_results( "SELECT ID, post_type, post_content FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ( '" . implode( "', '", array_map( 'esc_sql', $kind ) ) . "' ) AND " . $like( 'post_content' ) . ' ORDER BY ID LIMIT ' . self::MOST ) : array(); // phpcs:ignore WordPress.DB -- escaped above.
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		foreach ( $rows as $post ) {
			if ( GuardNgin_Tools::is_ours( $post ) ) { // Not a part of a theme that is not on.
				$out[ 'post:' . (int) $post->ID ] = (string) $post->post_content;
			}
		}
		$names = $words ? $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE ( option_name LIKE %s OR option_name IN ( %s, %s ) ) AND ", $wpdb->esc_like( 'widget_' ) . '%', $divi ? 'et_divi' : 'widget_text', 'theme_mods_' . get_stylesheet() ) . $like( 'option_value' ) . ' ORDER BY option_name' ) : array(); // phpcs:ignore WordPress.DB -- escaped above.
		if ( $wpdb->last_error || ! is_array( $names ) ) {
			return null;
		}
		foreach ( $names as $name ) {
			$raw = self::raw( $name );
			if ( null === $raw && $wpdb->last_error ) {
				return null;
			}
			foreach ( self::leaves( maybe_unserialize( $raw ) ) as $way => $text ) {
				foreach ( $words as $word ) {
					if ( false !== stripos( $text, $word ) ) {
						$out[ "option:$name:$way" ] = $text;
						break;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * A setting as it stands in the database. Another plugin can change on the way what WordPress gives, such as a text in the language of the
	 * visitor. That must never be saved.
	 *
	 * @param string $name Option.
	 * @return string|null Null = it is not there, or the database did not answer.
	 */
	private static function raw( $name ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", $name ) );
	}

	/**
	 * Has a person this text open in the editor? Their next click on "Save" would write their own text over every change.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function is_open( $name ) {
		if ( 0 !== strpos( $name, 'post:' ) ) {
			return false; // A setting has no such sign.
		}
		$id = (int) substr( $name, 5 );
		wp_cache_delete( $id, 'post_meta' );
		return (int) get_post_meta( $id, '_edit_lock', true ) > time() - self::OPEN; // It begins with the time.
	}

	/**
	 * Every text in a setting.
	 *
	 * @param mixed  $value Setting, or a part of it.
	 * @param string $way   Way to it.
	 * @return array Way => text. What is an object is left out: nobody knows what it does when it is saved.
	 */
	private static function leaves( $value, $way = '' ) {
		$out = is_string( $value ) ? array( $way => $value ) : array();
		foreach ( is_array( $value ) ? $value : array() as $key => $part ) {
			$out += self::leaves( $part, ( '' === $way ? '' : $way . '/' ) . rawurlencode( (string) $key ) );
		}
		return $out;
	}

	/**
	 * A text as it is in the database now.
	 *
	 * @param string $name Name.
	 * @return string|null Null = it is not there, or it lies in the trash.
	 */
	public static function read( $name ) {
		list( $kind, $id, $way ) = explode( ':', $name, 3 ) + array( '', '', '' );
		if ( 'post' === $kind ) {
			global $wpdb;
			$post = $wpdb->get_row( $wpdb->prepare( "SELECT post_content, post_status FROM $wpdb->posts WHERE ID = %d", $id ) );
			return $post && 'trash' !== $post->post_status ? (string) $post->post_content : null;
		}
		$value = 'option' === $kind ? maybe_unserialize( self::raw( $id ) ) : null;
		foreach ( '' === $way ? array() : array_map( 'rawurldecode', explode( '/', $way ) ) as $key ) {
			$value = is_array( $value ) && isset( $value[ $key ] ) ? $value[ $key ] : null;
		}
		return is_string( $value ) ? $value : null;
	}

	/**
	 * Where is it? For a person.
	 *
	 * @param string $name Name.
	 * @return string Such as "the footer of Divi".
	 */
	public static function where( $name ) {
		list( $kind, $id ) = explode( ':', $name, 3 ) + array( '', '' );
		if ( 'post' !== $kind ) {
			return 0 === strpos( $id, 'widget_' ) ? 'a widget' : ( 'et_divi' === $id ? 'the theme options of Divi' : ( 0 === strpos( $id, 'theme_mods_' ) ? 'the settings of the theme' : 'the setting ' . $id ) );
		}
		global $wpdb;
		$post = $wpdb->get_row( $wpdb->prepare( "SELECT post_type, post_title FROM $wpdb->posts WHERE ID = %d", $id ) );
		if ( ! $post ) {
			return 'the entry number ' . (int) $id;
		}
		$say = array( 'et_footer_layout' => 'the footer of Divi', 'et_header_layout' => 'the header of Divi', 'et_body_layout' => 'a page layout of Divi', 'et_pb_layout' => 'a saved layout of Divi' );
		if ( isset( $say[ $post->post_type ] ) ) {
			return $say[ $post->post_type ];
		}
		$say   = array( 'wp_navigation' => 'the menu', 'wp_template_part' => 'the part', 'wp_template' => 'the template', 'wp_block' => 'the pattern', 'page' => 'the page', 'post' => 'the post' );
		$title = GuardNgin_Text::short( wp_strip_all_tags( (string) $post->post_title ) );
		// The title of another kind of entry can be the name of a person.
		return isset( $say[ $post->post_type ] ) ? $say[ $post->post_type ] . ' "' . ( '' === $title ? 'without a title' : $title ) . '"' : 'the entry number ' . (int) $id . ' (' . $post->post_type . ')';
	}

	// ---------------------------------------------------------------- Copy and seal.

	/**
	 * What belongs into the copy before a text is changed: how it is now, and how it will be.
	 *
	 * @param string $name Name.
	 * @param string $old  The text for which the new one was made.
	 * @param string $new  New text.
	 * @return string|null Null = it is another text by now, or the new one says the same.
	 */
	public static function copy( $name, $old, $new ) {
		return $old !== $new && self::read( $name ) === $old ? serialize( array( 'name' => $name, 'where' => self::where( $name ), 'old' => $old, 'new' => $new ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * The seal of a copy. Without it, who can write into the database could let Undo write something into every page.
	 *
	 * @param string $key Key of the change: the seal of one does not fit another one.
	 * @param string $raw See copy().
	 * @return string
	 */
	public static function seal( $key, $raw ) {
		return GuardNgin_Watch::seal( "text|$key|" . hash( 'sha256', $raw ) );
	}

	/**
	 * Read a copy.
	 *
	 * @param string          $key  Key of the change.
	 * @param string          $raw  See copy().
	 * @param string|string[] $seal The seal, or all seals of this change.
	 * @return array|null name, where, old, new. Null = GuardNgin did not write it.
	 */
	public static function open( $key, $raw, $seal ) {
		$one = in_array( self::seal( $key, $raw ), array_map( 'strval', (array) $seal ), true ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP
		return isset( $one['name'], $one['where'], $one['old'], $one['new'] ) ? $one : null;
	}

	// ---------------------------------------------------------------- Write.

	/**
	 * Write the new text.
	 *
	 * @param array $one See open().
	 * @return string done, was (it was there already), other (somebody changed it since the copy: their text stays), no (the website does not take
	 *                it and the old one is there, or the database did not answer).
	 */
	public static function change( $one ) {
		return self::turn( $one, 'old', 'new' );
	}

	/**
	 * Undo: write the old text.
	 *
	 * @param array $one See open().
	 * @return string See change(). With "no" the new one is still there.
	 */
	public static function back( $one ) {
		return self::turn( $one, 'new', 'old' );
	}

	/**
	 * Write one of the two texts where the other one is.
	 *
	 * @param array  $one  See open().
	 * @param string $from old or new.
	 * @param string $to   The other one.
	 * @return string See change().
	 */
	private static function turn( $one, $from, $to ) {
		$now = self::read( $one['name'] );
		if ( $now === $one[ $to ] ) {
			return 'was';
		}
		if ( $now !== $one[ $from ] ) {
			global $wpdb;
			return null === $now && $wpdb->last_error ? 'no' : 'other';
		}
		self::write( $one['name'], $one[ $to ] );
		$now = self::read( $one['name'] );
		if ( $now === $one[ $to ] ) {
			return 'done';
		}
		global $wpdb;
		if ( 0 !== strpos( $one['name'], 'post:' ) ) {
			// Written directly, so nobody changed it on the way: the database did not take it, or somebody else was faster.
			return $now === $one[ $from ] || $wpdb->last_error ? 'no' : 'other';
		}
		// Another plugin changed it on the way. The old text is always right, so that one is written directly.
		$id = (int) substr( $one['name'], 5 );
		$wpdb->update( $wpdb->posts, array( 'post_content' => $one['old'] ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		return 'old' === $to && self::read( $one['name'] ) === $one['old'] ? 'done' : 'no';
	}

	/**
	 * Write a text: a post with WordPress' own functions, a setting directly, see raw().
	 *
	 * @param string $name Name.
	 * @param string $text Text.
	 */
	private static function write( $name, $text ) {
		list( $kind, $id, $way ) = explode( ':', $name, 3 ) + array( '', '', '' );
		if ( 'post' === $kind ) {
			self::save( (int) $id, array( 'post_content' => $text ) );
			return;
		}
		global $wpdb;
		$raw  = self::raw( $id );
		$all  = maybe_unserialize( $raw );
		if ( null === $raw ) {
			return;
		}
		$part = &$all;
		foreach ( '' === $way ? array() : array_map( 'rawurldecode', explode( '/', $way ) ) as $key ) {
			$part = &$part[ $key ];
		}
		$part = $text;
		unset( $part );
		// Only when it is still the same one: somebody can save the widgets in this moment.
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $all ) ), array( 'option_name' => $id, 'option_value' => $raw ) );
		GuardNgin_Lock::fresh( $id ); // WordPress forgets what it knew.
	}

	/**
	 * Save fields of a post.
	 *
	 * @param int   $id     Number.
	 * @param array $fields Field => value.
	 */
	public static function save( $id, $fields ) {
		clean_post_cache( $id ); // WordPress takes all other fields from its memory.
		self::plainly(
			static function () use ( $id, $fields ) {
				wp_update_post( wp_slash( array( 'ID' => $id ) + $fields ) );
			}
		);
	}

	/**
	 * The timer has no user, and for somebody without rights WordPress takes styles and frames out of a whole text. What is written here was in
	 * the website before, so that filter is off for this moment. Never for words that come from outside.
	 *
	 * @param callable $do What to do.
	 */
	public static function plainly( $do ) {
		$had = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ) || false !== has_filter( 'content_save_pre', 'wp_filter_kses' );
		$had && kses_remove_filters();
		try {
			$do();
		} finally {
			$had && kses_init_filters();
		}
	}

	/**
	 * Saved pages, and the styles that Divi saved, know the text of before. Once after all changes, and again after a kill.
	 */
	public static function fresh() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			GuardNgin_Fixes::do_rocket_bloat( true, false ); // Its pages and the styles of Divi belong together.
		} elseif ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'do_remove_static_resources' ) ) {
			ET_Core_PageResource::do_remove_static_resources( 'all', 'all' );
		}
		if ( class_exists( 'GuardNgin_Redirects', false ) && GuardNgin_Redirects::load() ) {
			GuardNgin_Redirect_List::forget( array(), 2 ); // Every other page cache, also the ones of a host.
		}
	}

	// ---------------------------------------------------------------- Are the pages as before?

	/**
	 * How is a page before a change? Asked three times: what is another one each time, such as a date or a random picture, says nothing.
	 *
	 * @param string        $url     Address on this website.
	 * @param callable|null $without Gets the page and gives it back without what will change.
	 * @return string|null For same(). No words of the page are in it. Null = the page gave no good answer.
	 */
	public static function before( $url, $without = null ) {
		$has  = null;
		$bad  = 0;
		for ( $n = 0; $n < 3; ++$n ) {
			$html = self::page( $url );
			if ( null === $html ) {
				return null;
			}
			$bad = max( $bad, self::faults( $html ) );
			$now = self::marks( $without ? $without( $html ) : $html );
			$has = null === $has ? $now : array_intersect_key( $has, $now );
		}
		return $bad . ' ' . implode( '', array_slice( array_map( 'strval', array_keys( $has ) ), 0, self::MARKS ) );
	}

	/**
	 * Is everything still on a page? Something new is no fault, only an error is. What a change has taken away is missing each time. A product
	 * that a shop picks at random, such as under "Related products", comes back in one of the answers.
	 *
	 * @param string        $url     Address.
	 * @param string        $before  See before().
	 * @param callable|null $without See before().
	 * @return string Empty = yes. Else what is wrong, to stand behind the name of the page.
	 */
	public static function same( $url, $before, $without = null ) {
		list( $bad, $has ) = explode( ' ', $before, 2 );
		$say               = '';
		$lost              = '' === $has ? array() : str_split( $has, 8 );
		for ( $n = 0; $n < 5; ++$n ) {
			$html = self::page( $url );
			if ( null === $html ) {
				$say = 'gave no clear answer';
				continue;
			}
			if ( self::faults( $html ) > (int) $bad ) {
				$say = 'showed an error';
				continue;
			}
			$lost = array_diff( $lost, array_map( 'strval', array_keys( self::marks( $without ? $without( $html ) : $html ) ) ) );
			if ( ! $lost ) {
				return '';
			}
			$say = 'had lost something else too';
		}
		return $say;
	}

	/**
	 * Read a page as a visitor, past the saved pages.
	 *
	 * @param string $url Address.
	 * @return string|null
	 */
	private static function page( $url ) {
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => GuardNgin_Job::cap( GuardNgin_Pace::patience() ) ) );
		return 200 === $r['code'] && false !== stripos( $r['body'], '</html>' ) ? $r['body'] : null;
	}

	/**
	 * What a visitor sees on a page: each piece of text, each link and each picture, as a mark of 8 letters.
	 *
	 * @param string $html Page.
	 * @return array Mark => 1.
	 */
	public static function marks( $html ) {
		$html = (string) preg_replace( '~<(script|style|noscript|template|head)\b.*?</\1\s*>|<!--.*?-->~is', ' ', $html );
		$out  = array();
		$mark = static function ( $text ) use ( &$out ) {
			$out[ 'x' . substr( md5( $text ), 0, 7 ) ] = 1;
		};
		preg_match_all( '~<(a|img)\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', $html, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$has = GuardNgin_Attribute::all( $m[0], false ) + array( 'href' => '', 'src' => '' );
			$url = trim( $has[ 'a' === strtolower( $m[1] ) ? 'href' : 'src' ] );
			$url = substr( $url, 0, strcspn( $url, "? \t\r\n" ) );
			'' === $url || 0 === strpos( $url, 'data:' ) || $mark( $m[1] . ' ' . $url );
		}
		// The signs between links belong to no text.
		$sign = '~^(?:[|,/\s-]|\xC2[\xA0\xA6\xB7\xBB]|\xE2\x80[\x93\x94\xA2\xBA]|&(?:nbsp|\#160|\#124|vert|bull|middot|ndash|mdash|\#8211|\#8212|\#8226|\#183);)+|(?:[|,/\s-]|\xC2[\xA0\xA6\xB7\xBB]|\xE2\x80[\x93\x94\xA2\xBA]|&(?:nbsp|\#160|\#124|vert|bull|middot|ndash|mdash|\#8211|\#8212|\#8226|\#183);)+$~';
		foreach ( (array) preg_split( '~<[^>]*>~', $html ) as $text ) {
			$text = (string) preg_replace( $sign, '', $text );
			'' === $text || $mark( preg_replace( '~\s+~', ' ', $text ) );
		}
		return $out;
	}

	/**
	 * How many errors does a page show? Of PHP, and short codes that nobody answers.
	 *
	 * @param string $html Page.
	 * @return int
	 */
	private static function faults( $html ) {
		return (int) preg_match_all( '~(?:Fatal error|Parse error|Warning|Notice|Deprecated)</b>:|There has been a critical error|\[/?et_pb_~', $html );
	}
}
