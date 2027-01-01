<?php
/**
 * What only two plugins need before they go: reSmush.it and Schema Pro. The work is done by GuardNgin_Clean, as for every other plugin.
 *
 * reSmush.it 1.0.6 was read: it makes images smaller at their place and keeps copies named "-unsmushed". It makes no WebP files, no rules in
 * .htaccess and nothing in a page. So nothing that visitors get is missing without it. The images and those copies are never touched here.
 *
 * Schema Pro 2.12.7 was read: it writes blocks for Google into the pages. It goes only when Yoast SEO or Rank Math writes such a block too,
 * and that is read in the pages before and after it. A kind of schema that the SEO plugin does not write by itself stays.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Goes_Own
 */
class GuardNgin_Goes_Own {

	const SMUSH  = 'resmushit';
	const SCHEMA = 'schema-pro';

	/** Type of the posts in which Schema Pro keeps its schemas. */
	const POSTS = 'aiosrs-schema';

	/** What reSmush.it writes down for an image. */
	const SMUSHED = array( 'resmushed_quality', 'resmushed_cumulated_original_sizes', 'resmushed_cumulated_optimized_sizes', 'resmushed_disabled' );

	/**
	 * The finished blocks that Schema Pro keeps for each page. They are not in the copy: a page that a visitor opens writes them again, also in
	 * the middle of a clean-up, and after Undo they come back by themselves.
	 */
	const BLOCKS = array( 'wp_schema_pro_optimized_structured_data', '_wp_schema_pro_optimized_structured_data_signature' );

	/**
	 * Kinds that go by themselves, because Yoast SEO and Rank Math write them too. Every other kind stays, and a person is asked. Should a
	 * "Local Business" go with its address and opening hours, then 'local-business' belongs here.
	 */
	const PLAIN = array( 'article', 'webpage' );

	/** These go by themselves only when nothing stands in them that the SEO plugin may not have, see holds(). */
	const BARE = array( 'local-business' );

	/** What can stand in them: words for the page => fields. */
	const FIELDS = array(
		'address'       => array( 'location-street', 'location-locality', 'location-postal', 'location-region', 'location-country', 'geo-latitude', 'geo-longitude' ),
		'phone number'  => array( 'telephone' ),
		'opening hours' => array( 'hours-specification' ),
		'price range'   => array( 'price-range' ),
	);

	/** The licence. Plugins of the same maker share it. Never copied, never shown. */
	const LICENCE = 'brainstrom_products';

	/** The blocks of the SEO plugins in a page, by the class of their element. */
	const SEO = array(
		'wordpress-seo/wp-seo.php'             => array( 'Yoast SEO', 'yoast-schema-graph' ),
		'wordpress-seo-premium/wp-seo-premium.php' => array( 'Yoast SEO', 'yoast-schema-graph' ),
		'seo-by-rank-math/rank-math.php'       => array( 'Rank Math', 'rank-math-schema|rank-math-schema-pro' ),
		'seo-by-rank-math-pro/rank-math-pro.php' => array( 'Rank Math', 'rank-math-schema|rank-math-schema-pro' ),
	);

	/** So many pages are read for their blocks. */
	const PAGES = 3;

	/**
	 * Is this one of the two?
	 *
	 * @param string $slug Name in the list.
	 * @return bool
	 */
	public static function is( $slug ) {
		return in_array( $slug, array( self::SMUSH, self::SCHEMA ), true );
	}

	/**
	 * The SEO plugin that is switched on.
	 *
	 * @return array|null Its name, and the class of its block.
	 */
	public static function seo() {
		foreach ( self::SEO as $file => $is ) {
			if ( GuardNgin_Tools::active( $file ) ) {
				return $is;
			}
		}
		return null;
	}

	// ---------------------------------------------------------------- May it go? Without a question to the website.

	/**
	 * Why does it stay? Only the database is asked.
	 *
	 * @param string $slug Name in the list.
	 * @param bool   $auto By itself. A person who presses the button has read which kinds of schema go too.
	 * @return string Empty = nothing stops it. Else to stand behind "because".
	 */
	public static function why( $slug, $auto = true ) {
		if ( self::SCHEMA !== $slug ) {
			return '';
		}
		if ( ! self::seo() ) {
			return 'neither Yoast SEO nor Rank Math is switched on, so nobody else tells Google what is on a page';
		}
		if ( ! $auto ) {
			return '';
		}
		$own = self::kinds();
		if ( null === $own ) {
			return 'the database did not say what it writes into the pages';
		}
		return $own ? self::seo()[0] . ' does not write this by itself: ' . GuardNgin_Tools::join( $own, 4 ) : '';
	}

	/**
	 * Its schemas that the SEO plugin does not write by itself, with their kind.
	 *
	 * @return string[]|null Null = the database did not answer.
	 */
	private static function kinds() {
		$all = self::schemas();
		$out = array();
		foreach ( null === $all ? array() : $all as $s ) {
			if ( ! self::goes( $s ) ) {
				$out[] = self::named( $s );
			}
		}
		return null === $all ? null : $out;
	}

	/**
	 * Does this schema go by itself?
	 *
	 * @param array $s One of schemas().
	 * @return bool
	 */
	private static function goes( $s ) {
		return ! $s['rated'] && ( in_array( $s['type'], self::PLAIN, true ) || ( in_array( $s['type'], self::BARE, true ) && ! $s['holds'] ) );
	}

	/**
	 * A schema with its name, its kind and what is in it.
	 *
	 * @param array $s One of schemas().
	 * @return string
	 */
	private static function named( $s ) {
		return '"' . $s['title'] . '" (' . self::kind( $s['type'] ) . ( $s['holds'] ? ' with ' . GuardNgin_Tools::join( $s['holds'] ) : '' ) . ( $s['rated'] ? ', visitors can rate with it' : '' ) . ')';
	}

	/**
	 * Every schema by name and kind, and what the SEO plugin does not write. For the page, and for History.
	 *
	 * @param string $slug Name in the list.
	 * @param string $say  Words before the list.
	 * @return string One or two sentences. Empty = there is none.
	 */
	public static function names( $slug, $say ) {
		$all = self::SCHEMA === $slug && self::seo() ? self::schemas() : array();
		return $all ? $say . GuardNgin_Tools::join( array_map( array( __CLASS__, 'named' ), array_values( $all ) ), 12 ) . '.' . self::lost( $all ) : '';
	}

	/**
	 * Is an address or are opening hours among them, and does the SEO plugin write these?
	 *
	 * @param array $all See schemas().
	 * @return string A sentence, or empty.
	 */
	private static function lost( $all ) {
		foreach ( $all as $s ) {
			if ( array_intersect( $s['holds'], array( 'address', 'opening hours' ) ) ) {
				$seo = self::seo()[0];
				return ' ' . $seo . ( 'Yoast SEO' === $seo && ! GuardNgin_Tools::active( 'wpseo-local/local-seo.php' ) ? ' does not write address and opening hours.' : ' writes address and opening hours only when somebody entered them there.' );
			}
		}
		return '';
	}

	/**
	 * What the page says about it as long as it is here.
	 *
	 * @param array  $u     Unit of GuardNgin_Goes::plan().
	 * @param string $alarm What stops every clean-up now, a sentence. Empty = nothing.
	 * @return array|null Item. Null = nothing to say: somebody decided that it stays.
	 */
	public static function point( $u, $alarm = '' ) {
		if ( is_multisite() || ! wp_is_file_mod_allowed( 'guardngin_goes' ) ) {
			return null; // Here nothing goes by itself. The list of plugins that are not needed has its name.
		}
		$t      = 'GuardNgin_Tools';
		$id     = GuardNgin_Goes::ID . $u['slug'];
		$schema = self::SCHEMA === $u['slug'];
		$say    = $schema ? 'Two plugins tell Google what is on a page, and one is enough: ' . ( self::seo() ? self::seo()[0] : 'the SEO plugin' ) . '.' : 'Nothing that visitors see comes from it, and GuardNgin makes the smaller copies of images itself.';
		if ( '' === $u['stays'] ) {
			$waits = '' !== $alarm ? ' It waits: ' . $alarm : ( isset( $u['waits'] ) ? ' It waits, because ' . $u['waits'] . '.' : ( ! empty( $u['soon'] ) ? ' It goes in the next minutes.' : '' ) );
			return $t::item( $id, 'ok', $u['name'] . ' is not needed any more, and GuardNgin deletes it by itself', $say . self::names( $u['slug'], ' In it: ' ) . ' GuardNgin makes a copy first and tests the website. Undo works for ' . GuardNgin_Clean::DAYS . ' days.' . $waits ) + array( 'fixes' => array( GuardNgin_Goes::FIX . $u['slug'] ) );
		}
		$why = self::why( $u['slug'] );
		if ( ! empty( $u['person'] ) && $why !== $u['stays'] ) {
			return null;
		}
		$own = $schema && self::seo() ? self::kinds() : array();
		if ( $own && $why === $u['stays'] ) {
			$more = array_udiff( array_map( array( __CLASS__, 'named' ), (array) self::schemas() ), $own, 'strcmp' );
			return $t::item( $id, 'ask', $u['name'] . ' writes something for Google that ' . self::seo()[0] . ' does not write by itself', $t::join( $own, 12 ) . '.' . self::lost( (array) self::schemas() ) . ' So GuardNgin does not delete it by itself. Is this not needed any more, or does ' . self::seo()[0] . ' have it too? Then the button deletes the plugin with all of it' . ( $more ? ', also ' . $t::join( $more, 12 ) : '' ) . '. GuardNgin makes a copy first, and Undo works for ' . GuardNgin_Clean::DAYS . ' days.', GuardNgin_Clean_List::FIX . $u['slug'] ) + array(
				'who'     => 'client',
				// lane vault-230: the pop-up of the button says it too.
				'confirm' => 'Google does not get this from the website any more: ' . $t::join( $own, 12 ) . '. ' . self::seo()[0] . ' does not write it by itself. GuardNgin makes a copy first and tests the website after it. Undo works for ' . GuardNgin_Clean::DAYS . ' days.',
			);
		}
		return $t::item( $id, 'info', $u['name'] . ' stays for now', 'It stays, because ' . $u['stays'] . '.' );
	}

	/**
	 * The schemas that somebody made in Schema Pro, without those in the trash.
	 *
	 * @return array|null Number of the post => title, type, rated (visitors can give stars), holds (what stands in one of the kinds BARE). Null =
	 *                    the database did not answer.
	 */
	public static function schemas() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_title AS title, m.meta_value AS type FROM $wpdb->posts AS p LEFT JOIN $wpdb->postmeta AS m ON m.post_id = p.ID AND m.meta_key = 'bsf-aiosrs-schema-type' WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) ORDER BY p.ID", self::POSTS ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		$rated = $rows ? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM $wpdb->postmeta WHERE post_id IN ( " . implode( ', ', array_map( 'intval', array_column( $rows, 'id' ) ) ) . ' ) AND INSTR( meta_value, %s ) > 0', 'accept-user-rating' ) ) : array(); // phpcs:ignore WordPress.DB
		if ( $wpdb->last_error ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$title = GuardNgin_Text::short( wp_strip_all_tags( (string) $row['title'] ) );
			$holds = in_array( $row['type'], self::BARE, true ) ? self::holds( (int) $row['id'], $row['type'] ) : array();
			if ( null === $holds ) {
				return null;
			}
			$out[ (int) $row['id'] ] = array( 'title' => '' === $title ? 'without a title' : $title, 'type' => (string) $row['type'], 'rated' => in_array( (string) $row['id'], array_map( 'strval', $rated ), true ), 'holds' => $holds );
		}
		return $out;
	}

	/**
	 * What stands in a schema that the SEO plugin may not have? Never the values, only what they are.
	 *
	 * @param int    $id   Number of its post.
	 * @param string $type Kind, one of BARE.
	 * @return string[]|null Names of FIELDS, and "fields of single pages". Null = the database did not answer.
	 */
	private static function holds( $id, $type ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s LIMIT 1", $id, 'bsf-aiosrs-' . $type ) );
		if ( $wpdb->last_error ) {
			return null;
		}
		$start = $type . '-' . $id . '-';
		$pages = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE LEFT( meta_key, %d ) = %s AND RIGHT( meta_key, 10 ) <> '-fieldtype' AND meta_value NOT IN ( '', 'none', 'a:0:{}' )", strlen( $start ), $start ) );
		if ( $wpdb->last_error || null === $pages ) {
			return null;
		}
		$data = @unserialize( (string) $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore -- what is broken gives false.
		$out  = '' === (string) $raw || is_array( $data ) ? array() : array( 'settings that cannot be read' );
		foreach ( is_array( $data ) ? self::FIELDS : array() as $word => $fields ) {
			foreach ( $fields as $field ) {
				if ( self::is_set( $data, $field ) ) {
					$out[] = $word;
					break;
				}
			}
		}
		return $pages ? array_merge( $out, array( 'fields of single pages' ) ) : $out;
	}

	/**
	 * Does a field give something to a page? Schema Pro keeps in it where the value comes from, and a fixed text stands beside it. What each
	 * page has for itself is counted in holds().
	 *
	 * @param array  $data  Fields of a schema.
	 * @param string $field Name.
	 * @return bool
	 */
	private static function is_set( $data, $field ) {
		$from = isset( $data[ $field ] ) ? $data[ $field ] : '';
		if ( is_array( $from ) ) {
			foreach ( $from as $row ) { // Such as one row for each time of the opening hours.
				foreach ( is_array( $row ) ? array_keys( $row ) : array() as $part ) {
					if ( self::is_set( $row, $part ) ) {
						return true;
					}
				}
			}
			return false;
		}
		if ( in_array( $from, array( 'custom-text', 'fixed-text' ), true ) ) {
			$text = isset( $data[ $field . '-' . $from ] ) ? $data[ $field . '-' . $from ] : '';
			return is_array( $text ) ? (bool) array_filter( $text ) : '' !== trim( (string) $text );
		}
		return ! in_array( $from, array( '', 'none', 'create-field', null, false ), true );
	}

	/**
	 * A kind of schema for people.
	 *
	 * @param string $type Such as job-posting.
	 * @return string
	 */
	private static function kind( $type ) {
		$say = array( 'faq' => 'FAQ', 'qa-page' => 'Q&A page', 'how-to' => 'How-to', 'custom-markup' => 'text of its own', '' => 'of an unknown kind' );
		return isset( $say[ $type ] ) ? $say[ $type ] : GuardNgin_Text::short( ucfirst( str_replace( '-', ' ', $type ) ) );
	}

	// ---------------------------------------------------------------- The pages.

	/**
	 * A page with an image in it, for the test.
	 *
	 * @return string Address, or empty.
	 */
	public static function page() {
		global $wpdb;
		$id  = (int) $wpdb->get_var( "SELECT p.ID FROM $wpdb->posts AS p WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ( 'page', 'post', 'product' ) AND ( INSTR( p.post_content, '<img' ) > 0 OR INSTR( p.post_content, 'et_pb_image' ) > 0 OR EXISTS ( SELECT 1 FROM $wpdb->postmeta AS m WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id' ) ) ORDER BY p.post_type = 'page' DESC, p.ID LIMIT 1" );
		$url = $id ? get_permalink( $id ) : '';
		return is_string( $url ) ? $url : '';
	}

	/**
	 * The blocks of a page, one page in each call. Before the clean-up the SEO plugin must write its block there. After it the block is still
	 * there, nothing of Schema Pro is left, and no block is empty that was not empty before.
	 *
	 * @param array $job   Job. What was seen before is written into it.
	 * @param int   $n     Which page, from 0.
	 * @param bool  $after After the clean-up?
	 * @return string|null Empty = good. Null = that was the last one. Else what is wrong, to stand behind "because" and "After the clean-up".
	 */
	public static function look( &$job, $n, $after ) {
		if ( self::SCHEMA !== $job['slug'] ) {
			return null;
		}
		if ( ! isset( $job['blocks'] ) ) {
			$all           = GuardNgin_Tools::sample_pages();
			$job['blocks'] = array();
			foreach ( array_slice( array_intersect_key( $all, array_flip( array( 'home', 'page', 'product', 'post' ) ) ), 0, self::PAGES ) as $url ) {
				$job['blocks'][] = array( 'url' => $url, 'empty' => 0 );
			}
		}
		if ( ! isset( $job['blocks'][ $n ] ) ) {
			return null;
		}
		$seo  = self::seo();
		$url  = $job['blocks'][ $n ]['url'];
		$page = GuardNgin_Text::short( $url );
		if ( ! $seo ) {
			return 'neither Yoast SEO nor Rank Math is switched on any more';
		}
		for ( $try = 0; $try < 2; ++$try ) {
			$r  = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => GuardNgin_Job::cap( GuardNgin_Pace::patience() ) ) );
			$is = 200 === $r['code'] ? self::blocks( $r['body'], $seo[1] ) : null;
			if ( $is && $is['seo'] && ( ! $after || ( ! $is['pro'] && $is['empty'] <= $job['blocks'][ $n ]['empty'] ) ) ) {
				if ( ! $after ) {
					$job['blocks'][ $n ]['empty'] = $is['empty'];
				}
				return '';
			}
		}
		if ( ! $is ) {
			return 'the page ' . $page . ' gave no clear answer';
		}
		if ( ! $is['seo'] ) {
			return $seo[0] . ' does not tell Google what is on the page ' . $page . ': its block of schema is not there, or it is broken';
		}
		return $is['pro'] ? 'the page ' . $page . ' still had the blocks of Schema Pro, perhaps out of a cache' : 'the page ' . $page . ' had an empty block of schema';
	}

	/**
	 * What is in a page?
	 *
	 * @param string $html Page.
	 * @param string $name Class of the block of the SEO plugin, as a pattern.
	 * @return array seo (its block is there and has something in it), pro (something of Schema Pro is there), empty (how many blocks say
	 *               nothing, without those of Schema Pro).
	 */
	public static function blocks( $html, $name ) {
		$pro  = '~<!-- [^>]{0,80}Schema optimized by Schema Pro -->~i';
		$out  = array( 'seo' => false, 'pro' => 1 === preg_match( $pro, $html ), 'empty' => 0 );
		$html = (string) preg_replace( '~<!-- (?!/)[^>]{0,80}Schema optimized by Schema Pro -->.*?<!-- / [^>]{0,80}Schema optimized by Schema Pro -->~is', '', $html );
		preg_match_all( '~<script\b([^>]*\btype\s*=\s*["\']?application/ld\+json\b[^>]*)>(.*?)</script>~is', $html, $all, PREG_SET_ORDER );
		foreach ( $all as $one ) {
			$data = json_decode( trim( $one[2] ), true );
			if ( ! is_array( $data ) || ! $data ) {
				++$out['empty'];
			} elseif ( preg_match( '~\bclass\s*=\s*(["\']?)(?:[^"\'>]*\s)?(?:' . $name . ')(?:\s[^"\'>]*)?\1(?=\s|$)~i', $one[1] ) ) {
				$out['seo'] = $out['seo'] || ! empty( $data['@graph'] ) || ! empty( $data['@type'] );
			}
		}
		return $out;
	}

	// ---------------------------------------------------------------- What goes with it.

	/**
	 * Its rows in tables of WordPress. First what belongs to a post, then the post. The numbers of its posts are in the text, so it means the
	 * same rows from the copy to the end.
	 *
	 * @param string $slug Name in the list.
	 * @return array|null Table => SQL that says which rows. Null = the database did not answer.
	 */
	public static function rows( $slug ) {
		global $wpdb;
		$in = static function ( $names ) {
			return "'" . implode( "', '", array_map( 'esc_sql', $names ) ) . "'";
		};
		if ( self::SMUSH === $slug ) {
			return array( $wpdb->postmeta => 'meta_key IN ( ' . $in( self::SMUSHED ) . ' )' );
		}
		if ( self::SCHEMA !== $slug ) {
			return array();
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s ORDER BY ID", self::POSTS ) );
		if ( $wpdb->last_error ) {
			return null;
		}
		// LEFT and not LIKE: a name with "_" or "%" in it would mean other rows too.
		$meta = array( "LEFT( meta_key, 11 ) = 'bsf-aiosrs-'", "LEFT( meta_key, 15 ) = 'bsf-schema-pro-'" );
		if ( $ids ) {
			$ids    = array_map( 'intval', $ids );
			$meta[] = 'post_id IN ( ' . implode( ', ', $ids ) . ' )';
			// What somebody wrote for one page: kind, number of the schema, field, such as local-business-12-name.
			$types = $wpdb->get_results( "SELECT post_id AS id, meta_value AS type FROM $wpdb->postmeta WHERE meta_key = 'bsf-aiosrs-schema-type' AND post_id IN ( " . implode( ', ', $ids ) . ' ) ORDER BY meta_id', ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( $wpdb->last_error ) {
				return null;
			}
			foreach ( $types as $row ) {
				if ( preg_match( '~^[a-z]+(?:-[a-z]+)*$~D', $row['type'] ) ) {
					$start  = $row['type'] . '-' . (int) $row['id'] . '-';
					$meta[] = 'LEFT( meta_key, ' . strlen( $start ) . " ) = '$start'";
				}
			}
		}
		$out = array( $wpdb->postmeta => '( ' . implode( ' OR ', $meta ) . ' ) AND meta_key NOT IN ( ' . $in( self::BLOCKS ) . ' )' );
		return $ids ? $out + array( $wpdb->posts => "post_type = '" . self::POSTS . "' AND ID IN ( " . implode( ', ', $ids ) . ' )' ) : $out;
	}

	/**
	 * Delete the finished blocks, see BLOCKS.
	 *
	 * @param string $slug Name in the list.
	 * @return bool
	 */
	public static function blocks_out( $slug ) {
		global $wpdb;
		if ( self::SCHEMA !== $slug ) {
			return true;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM $wpdb->postmeta WHERE meta_key IN ( %s, %s )", self::BLOCKS[0], self::BLOCKS[1] ) );
		if ( $wpdb->last_error || false === $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE meta_key IN ( %s, %s )", self::BLOCKS[0], self::BLOCKS[1] ) ) ) {
			return false;
		}
		foreach ( $ids as $id ) {
			wp_cache_delete( (int) $id, 'post_meta' );
		}
		return true;
	}

	/**
	 * Settings that go without a copy: the licence, when nobody else needs it.
	 *
	 * @param string $slug Name in the list.
	 * @return string[] Names. Never their content.
	 */
	public static function secrets( $slug ) {
		return self::SCHEMA === $slug && null !== get_option( self::LICENCE, null ) && self::is_alone() ? array( self::LICENCE ) : array();
	}

	/**
	 * Is no other plugin or theme of the maker of Schema Pro here, also none that is switched off? By the name of the maker, and by the folder
	 * with which its plugins ask for updates: a paid one can have another name of its maker.
	 *
	 * @return bool False also when nobody can look.
	 */
	private static function is_alone() {
		$plugins = GuardNgin_Sight::plugins();
		$themes  = GuardNgin_Sight::themes();
		if ( ! $plugins || ! $themes ) {
			return false;
		}
		$own = GuardNgin_Clean_List::one( self::SCHEMA );
		$own = isset( $own['dirs'] ) ? $own['dirs'] : array( 'wp-schema-pro' );
		foreach ( $plugins as $file => $p ) {
			if ( ! in_array( dirname( $file ), $own, true ) && self::is_maker( ( isset( $p['Author'] ) ? $p['Author'] : '' ) . ' ' . ( isset( $p['AuthorURI'] ) ? $p['AuthorURI'] : '' ) ) ) {
				return false;
			}
		}
		foreach ( $themes as $theme ) {
			if ( self::is_maker( $theme->get( 'Author' ) . ' ' . $theme->get( 'AuthorURI' ) ) ) {
				return false;
			}
		}
		foreach ( array( WP_PLUGIN_DIR, WP_CONTENT_DIR . '/themes' ) as $root ) {
			foreach ( array( '/*/bsf-core', '/*/*/bsf-core' ) as $deep ) {
				foreach ( GuardNgin_Sight::glob( $root . $deep ) as $dir ) {
					if ( WP_PLUGIN_DIR !== $root || ! in_array( strtok( substr( $dir, strlen( $root ) + 1 ), '/' ), $own, true ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	/**
	 * Is this the maker of Schema Pro?
	 *
	 * @param string $text Name and address of a maker.
	 * @return bool
	 */
	private static function is_maker( $text ) {
		return 1 === preg_match( '~brainstorm ?force~i', $text );
	}

	// ---------------------------------------------------------------- Addresses of social profiles.

	/**
	 * Where does the SEO plugin keep them?
	 *
	 * @param array $all Settings of the SEO plugin.
	 * @return array|null Their names: facebook, twitter, other. Null = it has some, or the website stands for a person, who has them in the
	 *                    profile of that user.
	 */
	private static function places( $all ) {
		if ( 'Yoast SEO' === self::seo()[0] ) {
			$titles = get_option( 'wpseo_titles' );
			if ( isset( $titles['company_or_person'] ) && 'person' === $titles['company_or_person'] ) {
				return null;
			}
			$at = array( 'facebook' => 'facebook_site', 'twitter' => 'twitter_site', 'other' => 'other_social_urls' );
		} else {
			$at = array( 'facebook' => 'social_url_facebook', 'twitter' => 'twitter_author_names', 'other' => 'social_additional_profiles' );
		}
		foreach ( $at as $name ) {
			if ( ! empty( $all[ $name ] ) && array_filter( (array) $all[ $name ] ) ) {
				return null;
			}
		}
		return $at;
	}

	/**
	 * Which addresses of Schema Pro does the SEO plugin get? Only when that one has none.
	 *
	 * @param array $job Job. Gets "social": the setting, the names in it, and how they were before and are after it.
	 */
	public static function social( &$job ) {
		if ( self::SCHEMA !== $job['slug'] || ! self::seo() ) {
			return;
		}
		$job['schemas'] = self::names( $job['slug'], ' In it was: ' ); // For History, because later they are not there any more.
		$job['social']  = array();
		$option         = 'Yoast SEO' === self::seo()[0] ? 'wpseo_social' : 'rank-math-options-titles';
		$all           = get_option( $option );
		$from          = get_option( 'wp-schema-pro-social-profiles' );
		$at            = is_array( $all ) && is_array( $from ) ? self::places( $all ) : null;
		if ( ! $at ) {
			return;
		}
		$new = array( 'facebook' => '', 'twitter' => '', 'other' => array() );
		foreach ( $from as $name => $urls ) {
			foreach ( 'google-plus' === $name ? array() : (array) $urls as $url ) { // Google closed it in 2019.
				$url = is_string( $url ) ? trim( $url ) : '';
				if ( 'twitter' === $name && preg_match( '~^(?:https?://(?:www\.|mobile\.)?(?:twitter|x)\.com/)?@?(\w{1,25})/?$~i', $url, $m ) ) {
					$new['twitter'] = $m[1];
				} elseif ( preg_match( '~^https?://~i', $url ) && filter_var( $url, FILTER_VALIDATE_URL ) ) {
					if ( 'facebook' === $name ) {
						$new['facebook'] = $url;
					} else {
						$new['other'][] = $url;
					}
				}
			}
		}
		$new['other'] = array_values( array_unique( $new['other'] ) );
		if ( ! array_filter( $new ) ) {
			return;
		}
		$new['other']  = 'wpseo_social' === $option ? $new['other'] : implode( "\n", $new['other'] );
		$job['social'] = array( 'option' => $option, 'old' => array(), 'new' => array() );
		foreach ( $at as $what => $name ) {
			$job['social']['old'][ $name ] = isset( $all[ $name ] ) ? $all[ $name ] : null;
			if ( $new[ $what ] ) {
				$job['social']['new'][ $name ] = $new[ $what ];
			}
		}
		$job['seals'][] = GuardNgin_Clean::seal( $job['key'], 'social', wp_json_encode( $job['social'] ) ); // lane 156
	}

	/**
	 * lane 156: are the addresses in the job the ones that GuardNgin wrote there itself? Who can write into the database could put others there.
	 *
	 * @param array $job Job.
	 * @return bool
	 */
	private static function is_ours( $job ) {
		return GuardNgin_Clean::fits( $job, 'social', wp_json_encode( $job['social'] ) );
	}

	/**
	 * Write them, when nobody has written some in the meantime. Twice is as good as once.
	 *
	 * @param array $job Job.
	 * @return bool Are they there?
	 */
	public static function social_in( $job ) {
		if ( empty( $job['social']['new'] ) || ! self::is_ours( $job ) ) {
			return false;
		}
		$s   = $job['social'];
		$all = get_option( $s['option'] );
		if ( ! is_array( $all ) ) {
			return false;
		}
		foreach ( array_keys( $s['old'] ) as $name ) {
			if ( ! empty( $all[ $name ] ) && ( ! isset( $s['new'][ $name ] ) || ! self::same( $all, array( $name => $s['new'][ $name ] ) ) ) ) {
				return false;
			}
		}
		self::same( $all, $s['new'] ) || update_option( $s['option'], $s['new'] + $all );
		$now = get_option( $s['option'] );
		return is_array( $now ) && self::same( $now, $s['new'] );
	}

	/**
	 * Undo: as it was before, where nobody has written something else since.
	 *
	 * @param array $job Job.
	 * @return string A sentence when it is not possible. Empty = done, or there was nothing.
	 */
	public static function social_out( $job ) {
		if ( empty( $job['social']['new'] ) ) {
			return '';
		}
		if ( ! self::is_ours( $job ) ) {
			return ' The addresses of social profiles in the SEO plugin stay as they are now, because somebody changed the note about them in the database.';
		}
		$s   = $job['social'];
		$all = get_option( $s['option'] );
		$is  = is_array( $all ) ? $all : array();
		foreach ( $s['new'] as $name => $value ) {
			if ( ! self::same( $is, array( $name => $value ) ) ) {
				continue;
			}
			if ( null === $s['old'][ $name ] ) {
				unset( $is[ $name ] );
			} else {
				$is[ $name ] = $s['old'][ $name ];
			}
		}
		is_array( $all ) && $is !== $all && update_option( $s['option'], $is );
		return '';
	}

	/**
	 * Do these settings have these values? The SEO plugin can write an address a little differently, such as with other signs for letters.
	 *
	 * @param array $all  Settings.
	 * @param array $want Some of them.
	 * @return bool
	 */
	private static function same( $all, $want ) {
		$plain = static function ( $value ) {
			return array_map( static function ( $one ) {
				return strtolower( rtrim( rawurldecode( trim( (string) $one ) ), '/' ) );
			}, array_values( array_filter( (array) $value, 'is_scalar' ) ) );
		};
		foreach ( $want as $name => $value ) {
			if ( ! isset( $all[ $name ] ) || $plain( $all[ $name ] ) !== $plain( $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * For History: what else a person has to know.
	 *
	 * @param array $job Job at its end.
	 * @return string
	 */
	public static function says( $job ) {
		if ( self::SMUSH === $job['slug'] ) {
			return ' No image changed, and its copies of old originals with "-unsmushed" in their names stay.';
		}
		if ( self::SCHEMA !== $job['slug'] || ! self::seo() ) {
			return '';
		}
		return ( isset( $job['schemas'] ) ? $job['schemas'] : '' ) . ' ' . self::seo()[0] . ' alone tells Google now what is on a page.' . ( ! empty( $job['carried'] ) ? ' It got the addresses of the social profiles from Schema Pro, because it had none.' : '' );
	}
}
