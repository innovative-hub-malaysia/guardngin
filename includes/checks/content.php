<?php
/**
 * Module: missing pictures, broken links and pages nobody should see
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Check_Content
 */
class GuardNgin_Check_Content {

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'pictures', 'no_pictures', 'in_pages', 'links', 'not_found', 'redirects', 'robots', 'sitemap', 'tests', 'videos', 'in_parts' );
	}

	/**
	 * Media library entries without their file.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function pictures( $job ) {
		global $wpdb;
		$t          = 'GuardNgin_Tools';
		$base       = trailingslashit( wp_get_upload_dir()['basedir'] );
		$job->data += array( 'last' => 0, 'n' => 0, 'gone' => array(), 'gone_n' => 0 );
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_id > %d ORDER BY meta_id LIMIT 500", $job->data['last'] ) );
			foreach ( $rows as $r ) {
				$job->data['last'] = (int) $r->meta_id;
				++$job->data['n'];
				if ( false === strpos( $r->meta_value, '://' ) && GuardNgin_Sight::gone( $base . $r->meta_value ) ) {
					++$job->data['gone_n'];
					if ( count( $job->data['gone'] ) < 20 ) {
						$job->data['gone'][] = $r->meta_value;
					}
				}
			}
			if ( count( $rows ) < 500 ) {
				$n = $job->data['gone_n'];
				return array( $t::item( 'content-media', $n ? 'ask' : 'ok', $n ? 'In the media library, but the file is gone: ' . $n : 'All ' . $job->data['n'] . ' media files exist', $n ? $t::join( $job->data['gone'], 6 ) . '. Look in an older backup, or upload the file again.' : '' ) + ( $n ? array( 'seen' => GuardNgin_Again::seen( array_map( array( $t, 'short' ), preg_filter( '~^~', $base, $job->data['gone'] ) ) ) ) : array() ) );
			}
		} while ( GuardNgin_Job::more() );
		return null;
	}

	/**
	 * Originals in the media library that have the name of a picture, but something else is in them, such as the error page
	 * that a server sent once in the place of a picture. Only the first 16 bytes are read, nothing is changed.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function no_pictures( $job ) {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$base = trailingslashit( wp_get_upload_dir()['basedir'] );
		if ( strpos( $base, '://' ) ) {
			return array(); // On another server: every file would be a request.
		}
		$job->data += array( 'last' => 0, 'n' => 0, 'bad' => array(), 'bad_n' => 0, 'closed' => 0, 'seen' => array(), 'posts' => array() );
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value, post_id FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_id > %d ORDER BY meta_id LIMIT 500", $job->data['last'] ) );
			foreach ( $rows as $at => $r ) {
				if ( $at && 0 === $at % 100 && ! GuardNgin_Job::more() ) {
					return null;
				}
				$job->data['last'] = (int) $r->meta_id;
				if ( ! preg_match( '~\.(jpe?g|png|gif|webp)$~i', $r->meta_value ) || strpos( $r->meta_value, '://' ) || ! GuardNgin_Sight::is_file( $base . $r->meta_value ) ) {
					continue; // A file that is gone is the business of pictures().
				}
				$start = GuardNgin_Sight::readable( $base . $r->meta_value ) ? GuardNgin_Sight::ask( 'file_get_contents', $base . $r->meta_value, false, null, 0, 16 ) : false;
				if ( ! is_string( $start ) ) {
					++$job->data['closed'];
					continue;
				}
				++$job->data['n'];
				if ( ! self::is_picture( $start ) ) {
					++$job->data['bad_n'];
					if ( count( $job->data['bad'] ) < 5 ) {
						$job->data['bad'][]  = basename( $r->meta_value );
						$job->data['seen'][] = $t::short( $base . $r->meta_value );
					}
					if ( isset( $r->post_id ) && count( $job->data['posts'] ) <= GuardNgin_Edit_Links::MOST ) { // lane less-notices.
						$job->data['posts'][] = (int) $r->post_id;
					}
				}
			}
			if ( count( $rows ) < 500 ) {
				$n      = $job->data['bad_n'];
				$closed = $job->data['closed'] ? 'Files that could not be read: ' . $job->data['closed'] . '.' : '';
				if ( $n ) {
					return array( $t::item( 'content-no-picture', 'ask', 'Picture files that are no pictures: ' . $n, implode( ', ', $job->data['bad'] ) . ( $n > 5 ? ' and ' . ( $n - 5 ) . ' more' : '' ) . '. Something else is in them, such as a saved error page, so browsers and Google show nothing there. Look for each name in the media library and upload the right image. GuardNgin changes nothing here. ' . $closed ) + GuardNgin_Edit_Links::to( $job->data['posts'], $n ) + array( 'seen' => GuardNgin_Again::seen( $job->data['seen'] ) ) );
				}
				return $job->data['n'] ? array( $t::item( 'content-no-picture', 'ok', 'The pictures in the media library are pictures', $closed ) ) : array();
			}
		} while ( GuardNgin_Job::more() );
		return null;
	}

	/**
	 * Do these first 16 bytes belong to a picture? Also of another kind than the name says: browsers look inside.
	 *
	 * @param string $start Start of the file.
	 * @return bool
	 */
	private static function is_picture( $start ) {
		// JPG, PNG, GIF, WebP. Then HEIC and AVIF, BMP, TIFF, Photoshop, icon, JPEG 2000 and XL.
		return 1 === preg_match( '~^(\xFF\xD8\xFF|\x89PNG\r\n\x1A\n|GIF8[79]a|RIFF.{4}WEBP|.{4}ftyp|BM.{4}\x00{4}|II\*\x00|MM\x00\*|8BPS|\x00\x00\x01\x00|\x00\x00\x00\x0C(jP  |JXL )|\xFF\x0A)~s', $start );
	}

	/**
	 * Pictures that a published page asks for, but that are not on the disk. Only what a visitor can open: the products
	 * of a shop plugin that is gone are still in the database. Headers, footers and saved parts come in in_parts().
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function in_pages( $job ) {
		global $wpdb;
		$t          = 'GuardNgin_Tools';
		$up         = wp_get_upload_dir();
		$path       = wp_parse_url( $up['baseurl'], PHP_URL_PATH );
		$job->data += array( 'last' => 0, 'gone' => array(), 'posts' => array(), 'at' => array() );
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_type, post_content FROM $wpdb->posts WHERE ID > %d AND post_status = 'publish' AND post_type IN (" . $t::sql_types() . ") AND post_content LIKE %s ORDER BY ID LIMIT 50", $job->data['last'], '%' . $wpdb->esc_like( $path . '/' ) . '%' ) );
			foreach ( $rows as $p ) {
				$job->data['last'] = (int) $p->ID;
				$title = $p->post_title ? $p->post_title : $p->post_type . ' ' . $p->ID;
				foreach ( self::gone_in( $p->post_content, $path, $up['basedir'] ) as $f ) {
					$job->data['gone'][ $f ] = $title;
					$job->data['at'][ $f ]   = (int) $p->ID; // lane less-notices.
					$job->data['posts'][]    = (int) $p->ID;
				}
			}
			if ( count( $rows ) < 50 ) {
				$list = array();
				$copy = self::only_copy( array_keys( $job->data['gone'] ) );
				$lost = array();
				foreach ( array_diff_key( $job->data['gone'], array_flip( $copy ) ) as $f => $title ) {
					$list[]     = basename( $f ) . ' (' . $title . ')';
					$lost[ $f ] = 'the page "' . $title . '"';
				}
				return array( GuardNgin_Found_Image::mark( /* lane lost */ $t::item( 'content-pictures', $list ? 'ask' : 'ok', $list ? 'Pages that show a missing file: ' . count( $list ) : 'No missing pictures in the pages', $list ? $t::join( $list, 8 ) : '' ), $lost, count( $list ) ) + GuardNgin_Edit_Links::to( array_intersect_key( $job->data['at'], $lost ) ) + ( $list ? array( 'seen' => GuardNgin_Again::seen( array_map( array( $t, 'short' ), preg_filter( '~^~', $up['basedir'] . '/', array_keys( $job->data['gone'] ) ) ), array_unique( $job->data['posts'] ) ) ) : array() ) );
			}
		} while ( GuardNgin_Job::more() );
		return null;
	}

	/**
	 * Missing pictures in headers, footers, templates and saved parts. This is a step of its own and the last one: to find the page can
	 * take long, and what the other steps found stays, whatever happens here.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function in_parts( $job ) {
		global $wpdb;
		$t          = 'GuardNgin_Tools';
		$up         = wp_get_upload_dir();
		$path       = wp_parse_url( $up['baseurl'], PHP_URL_PATH );
		$job->data += array( 'last' => 0, 'read' => false, 'parts' => array(), 'look' => array() );
		$tired      = $job->tries > 1;
		$types      = array_intersect( $t::seen_types( false, true ), $t::LIBRARY );
		while ( $types && ! $job->data['read'] && ! $tired ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_type, post_content FROM $wpdb->posts WHERE ID > %d AND post_status = 'publish' AND post_type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "') AND post_content LIKE %s ORDER BY ID LIMIT 50", $job->data['last'], '%' . $wpdb->esc_like( $path . '/' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- names of post types, escaped.
			foreach ( $rows as $p ) {
				$job->data['last'] = (int) $p->ID;
				$gone              = $t::is_ours( $p ) ? self::gone_in( $p->post_content, $path, $up['basedir'] ) : array();
				if ( $gone ) {
					$job->data['parts'][ (int) $p->ID ] = array( $p->post_title ? $p->post_title : $p->post_type . ' ' . $p->ID, array_values( $gone ), in_array( $p->post_type, $t::NAMED, true ) );
				}
			}
			$job->data['read'] = count( $rows ) < 50;
			// The list is kept before the long work begins: only the end of a request saves it.
			if ( $job->data['read'] ? $job->data['parts'] : ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		if ( ! $job->data['parts'] ) {
			return $tired && ! $job->data['read'] ? array( $t::item( 'content-parts', 'info', 'Headers, footers and saved parts: not checked for missing files', 'The server stopped this check. GuardNgin does it again in the next round.' ) + array( 'unknown' => 'try' ) ) : array();
		}
		if ( ! GuardNgin_Places::ready( $job ) ) {
			return null;
		}
		if ( ! isset( $job->data['sure'] ) ) {
			// Which of them stand in a page for sure, and which ones have to be found? What is only saved in the library is shown to nobody.
			$job->data += array( 'sure' => array(), 'open' => 0 );
			foreach ( $job->data['parts'] as $id => $part ) {
				$page = $part[2] ? GuardNgin_Places::used( $id ) : 0;
				if ( $page ) {
					$job->data['sure'][ $id ] = $page;
				} elseif ( 0 !== $page ) {
					$job->data['open'] += false === $page ? 1 : 0;
					unset( $job->data['parts'][ $id ] );
				}
			}
		}
		$things = array();
		foreach ( array_diff_key( $job->data['parts'], $job->data['sure'] ) as $id => $part ) {
			$things[ 'part-' . $id ] = array(
				static function ( $html ) use ( $part ) {
					foreach ( $part[1] as $f ) {
						if ( false !== strpos( $html, basename( $f ) ) || false !== strpos( $html, rawurlencode( basename( $f ) ) ) ) {
							return true;
						}
					}
					return false;
				},
				GuardNgin_Places::first( $id ),
			);
		}
		if ( $things && ! GuardNgin_Places::search( $things, $job->data['look'], $tired ) ) {
			return null;
		}
		$gone = array();
		foreach ( $job->data['parts'] as $id => $part ) {
			$key   = 'part-' . $id;
			$title = isset( $job->data['sure'][ $id ] ) ? get_the_title( $job->data['sure'][ $id ] ) : GuardNgin_Places::words( $part[0], isset( $job->data['look']['seen'][ $key ] ) ? $job->data['look']['seen'][ $key ] : null );
			$gone += array_fill_keys( $part[1], '' === (string) $title ? $part[0] : $title );
		}
		$gone = array_diff_key( $gone, array_flip( self::only_copy( array_keys( $gone ) ) ) );
		$list = array();
		$lost = array();
		foreach ( $gone as $f => $title ) {
			$list[]     = basename( $f ) . ' (' . $title . ')';
			$lost[ $f ] = '"' . $title . '"';
		}
		$more = $job->data['open'] || ! empty( $job->data['look']['limit'] ) ? 'GuardNgin did not open all pages in this round. It goes on in the next round.' : '';
		if ( ! $list ) {
			return $job->data['open'] ? array( $t::item( 'content-parts', 'info', 'Headers, footers and saved parts: not checked for missing files', $more ) + array( 'unknown' => 'try' ) ) : array();
		}
		return array( GuardNgin_Found_Image::mark( /* lane lost */ $t::item( 'content-parts', 'ask', 'Missing files in headers, footers and other parts: ' . count( $list ), rtrim( $t::join( $list, 8 ), '.' ) . '.' . ( $more ? ' ' . $more : '' ) ), $lost, count( $list ) ) + GuardNgin_Edit_Links::to( array_keys( array_filter( $job->data['parts'], static function ( $part ) use ( $lost ) {
			return array() !== array_intersect( $part[1], array_keys( $lost ) );
		} ) ) ) + array( 'seen' => GuardNgin_Again::seen( array_map( array( $t, 'short' ), preg_filter( '~^~', $up['basedir'] . '/', array_keys( $gone ) ) ), array_keys( $job->data['parts'] ) ) ) );
	}

	/**
	 * Files of the uploads folder that a text names, but that are not on the disk.
	 *
	 * @param string $text Content.
	 * @param string $path Path of the uploads folder in an address.
	 * @param string $dir  The folder.
	 * @return array
	 */
	private static function gone_in( $text, $path, $dir ) {
		return array_filter(
			self::files_in( $text, $path ),
			static function ( $f ) use ( $dir ) {
				return GuardNgin_Sight::gone( $dir . '/' . $f );
			}
		);
	}

	/**
	 * Missing pictures that visitors still see, because the server sends the WebP copy instead.
	 *
	 * Asks the website for one of them. When it is not sent, all of them count as missing.
	 *
	 * @param array $files Files that are not on the disk, from the uploads folder.
	 * @return array
	 */
	public static function only_copy( $files ) {
		$up   = wp_get_upload_dir();
		$copy = array();
		foreach ( $files as $f ) {
			if ( preg_match( '~\.(?:jpe?g|png)$~i', $f ) && ( GuardNgin_Sight::is_file( $up['basedir'] . '/' . $f . '.webp' ) || GuardNgin_Sight::is_file( $up['basedir'] . '/' . preg_replace( '~\.[^.]+$~', '.webp', $f ) ) ) ) {
				$copy[] = $f;
			}
		}
		if ( ! $copy ) {
			return array();
		}
		$r = GuardNgin_Tools::get( $up['baseurl'] . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $copy[0] ) ) ), array( 'timeout' => 6, 'limit_response_size' => 2048, 'headers' => array( 'Accept' => 'image/webp,*/*' ) ) );
		// Without an answer nobody knows it, and that is no reason to call them missing.
		return in_array( $r['code'], array( 0, 200 ), true ) ? $copy : array();
	}

	/**
	 * Names of uploaded files in a text. Not those of another website, such as the logo of a partner: they are not on this disk.
	 *
	 * @param string $text Content.
	 * @param string $path Path of the uploads folder in an address.
	 * @return array
	 */
	public static function files_in( $text, $path ) {
		preg_match_all( '~' . preg_quote( $path, '~' ) . '/([^"\'\s<>()\\\\|\[\]?#,]+\.(?:jpe?g|png|gif|webp|svg|avif|mp4|mov|webm|pdf))~iu', $text, $m, PREG_OFFSET_CAPTURE );
		$out = array();
		foreach ( isset( $m[1] ) ? $m[1] : array() as $n => $name ) {
			// What stands before the path. Without a host it is this website. In JSON each slash can have a backslash.
			$at = $m[0][ $n ][1];
			preg_match( '~[^\s"\'<>(),;|\[\]{}]*$~D', substr( $text, max( 0, $at - 300 ), min( 300, $at ) ), $before );
			if ( ! preg_match( '~^(?:.*https?:|(?:.*=)?)//([^/]*)~i', str_replace( '\\/', '/', $before[0] ), $host ) || GuardNgin_Tools::same_site( 'https://' . $host[1] . '/' ) ) {
				$out[] = rawurldecode( $name[0] );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Open the pages like a visitor: they must answer, show no missing file, and have no broken links.
	 *
	 * Random order and a limit in time: a big site is not read completely in one round, but every round sees other pages. Between the
	 * rounds only what was found is opened again: see found().
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function links( $job ) {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$up   = wp_get_upload_dir();
		$path = (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH );
		if ( ! empty( $job->data['again'] ) && ! GuardNgin_Again::$now ) {
			$job->data = array(); // A small look was not finished, and this is the round for all pages.
		}
		if ( ! isset( $job->data['pages'] ) && GuardNgin_Again::$now ) {
			$job->data = self::found();
			if ( ! $job->data['again'] ) {
				return $job->data['keep'];
			}
		}
		if ( ! isset( $job->data['pages'] ) ) {
			$ids       = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type IN (" . $t::sql_types( true ) . ') ORDER BY RAND() LIMIT 300' ); // phpcs:ignore WordPress.DB.PreparedSQL -- escaped.
			$pages     = array_values( array_unique( array_merge( array_values( $t::sample_pages() ), array_filter( array_map( 'get_permalink', $ids ) ) ) ) );
			$job->data = array( 'pages' => $pages, 'n' => 0, 'links' => array(), 'l' => 0, 'bad' => array(), 'slow' => array(), 'gone' => array(), 'plain' => array(), 'seconds' => 0 );
		}
		$d = &$job->data;
		// A page without an answer is a finding of its own here.
		$open = static function ( $url, $args = array() ) use ( &$d ) {
			$r = GuardNgin_Sight::aside(
				static function () use ( $url, $args ) {
					return GuardNgin_Tools::get( $url, $args );
				}
			);
			$d['answers'] = ( isset( $d['answers'] ) ? $d['answers'] : 0 ) + ( $r['code'] ? 1 : 0 );
			return $r;
		};
		while ( isset( $d['pages'][ $d['n'] ] ) && $d['seconds'] < 40 ) {
			// Every page gets its full time, or a slow request before it makes this one look slow.
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return null;
			}
			$start = GuardNgin_Pace::clock();
			$url   = $d['pages'][ $d['n']++ ];
			$r     = $open( $url );
			if ( 200 === $r['code'] ) {
				$in = self::links_in( $r['body'], $host, $url );
				if ( empty( $d['again'] ) ) {
					// The first page that has the link: a person must know where it stands.
					$d['links'] += count( $d['links'] ) < 500 ? array_fill_keys( $in, $url ) : array();
				} else {
					// The page does not have the link any more, so it is no broken link of this website.
					$d['links'] = array_filter( $d['links'], static function ( $from, $l ) use ( $url, $in ) {
						return $from !== $url || in_array( $l, $in, true );
					}, ARRAY_FILTER_USE_BOTH );
				}
				foreach ( self::files_in( html_entity_decode( $r['body'] ), $path ) as $f ) {
					if ( GuardNgin_Sight::gone( $up['basedir'] . '/' . $f ) ) {
						$d['gone'][ $f ] = $url;
					}
				}
				if ( 0 === strpos( $url, 'https://' ) ) {
					foreach ( GuardNgin_Output::plain( $r['body'] ) as $whose => $files ) {
						foreach ( array_slice( $files, 0, 20 ) as $file ) {
							$d[ 'own' === $whose ? 'plain' : 'foreign' ][ $file ] = $url;
						}
					}
				}
			} elseif ( $r['slow'] ) {
				$d['slow'][] = $url;
			} elseif ( $r['code'] < 300 || $r['code'] >= 400 ) {
				$d['bad'][ $url . ' (' . ( $r['code'] ? $r['code'] : 'no answer' ) . ')' ] = array( $url, '' );
			}
			$d['seconds'] += GuardNgin_Pace::clock() - $start;
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		$opened = array_slice( $d['pages'], 0, $d['n'] );
		$other  = array_keys( array_diff_key( $d['links'], array_flip( $opened ) ) );
		while ( isset( $other[ $d['l'] ] ) && $d['l'] < 60 && $d['seconds'] < 60 ) {
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return null;
			}
			$start = GuardNgin_Pace::clock();
			$l     = $other[ $d['l']++ ];
			$r     = $open( $l, array( 'limit_response_size' => 2048 ) );
			if ( $r['slow'] ) {
				$d['slow'][] = $l;
				$d['from'][ $l ] = $d['links'][ $l ];
			} elseif ( ! $r['code'] || ( $r['code'] >= 400 && ! in_array( $r['code'], array( 403, 405, 429 ), true ) ) ) {
				$d['bad'][ $l . ' (' . ( $r['code'] ? $r['code'] : 'no answer' ) . '), a link on ' . $d['links'][ $l ] ] = array( $l, $d['links'][ $l ] );
			}
			$d['seconds'] += GuardNgin_Pace::clock() - $start;
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		if ( empty( $d['answers'] ) && in_array( home_url( '/' ), $opened, true ) ) {
			// Not one page, also not the home page: that says something about the server, and nothing about the pages.
			return array( $t::item( 'content-links', 'info', 'The pages could not be opened', 'The server gave no answer to itself for ' . $d['n'] . ' of ' . count( $d['pages'] ) . ' pages. Ask the hosting company whether the server may open its own website.' ) + array( 'unknown' => 'try' ) );
		}
		$list = array();
		$copy = self::only_copy( array_keys( $d['gone'] ) );
		foreach ( array_diff_key( $d['gone'], array_flip( $copy ) ) as $f => $url ) {
			$list[] = basename( $f ) . ' on ' . $url;
		}
		$bad  = $d['bad'];
		$look = static function ( $pages ) {
			return array( 'look' => array_slice( array_fill_keys( array_unique( array_values( $pages ) ), '' ), 0, 21 ) );
		};
		$text = empty( $d['again'] ) ? $d['n'] . ' of ' . count( $d['pages'] ) . ' pages opened, ' . $d['l'] . ' other links tested.' : 'GuardNgin opened the pages with a problem again. All pages have their turn once a week.';
		$out  = array( $t::item( 'content-links', $bad ? 'ask' : 'ok', $bad ? 'Broken pages or links: ' . count( $bad ) : 'No broken pages or links', ( $bad ? $t::join( array_keys( $bad ), 6 ) . '. ' : '' ) . $text ) + ( $bad ? array( 'look' => array_slice( array_column( $bad, 1, 0 ), 0, 21 ) ) + GuardNgin_Edit_Links::to( GuardNgin_Edit_Links::of( array_column( $bad, 1 ) ) ) : array() ) ); // lane less-notices: the pages with such a link in them.
		$out  = array_merge( $out, isset( $d['keep'] ) ? $d['keep'] : array() );
		if ( ! empty( $d['slow'] ) ) {
			$out[] = $t::item( 'content-slow', 'ask', 'Pages that give no answer within 12 seconds: ' . count( $d['slow'] ), $t::join( $d['slow'], 6 ) . '. These are slow, not broken. Look at the cache and at the newest plugins first, then ask the hosting company.' ) + array( 'look' => array_slice( array_merge( array_fill_keys( $d['slow'], '' ), isset( $d['from'] ) ? $d['from'] : array() ), 0, 21 ) );
		}
		if ( $list ) {
			$lost  = array_diff_key( $d['gone'], array_flip( $copy ) );
			$out[] = GuardNgin_Found_Image::mark( /* lane lost */ $t::item( 'content-shown', 'ask', 'Visitors see a missing file: ' . count( $list ), $t::join( $list, 6 ) ) + $look( $lost ) + GuardNgin_Edit_Links::to( GuardNgin_Edit_Links::of( array_values( $lost ) ) ), preg_filter( '~^~', 'the page ', $lost ), count( $list ) );
		}
		if ( $copy ) {
			$out[] = $t::item( 'content-webp-only', 'info', 'Pictures of which only the WebP copy is left: ' . count( $copy ), $t::join( array_map( 'basename', $copy ), 6 ) . '. Visitors see them. Never delete these copies.' );
		}
		if ( $d['plain'] ) {
			$out[] = $t::item( 'content-http', 'fix', 'Files that pages load without https: ' . count( $d['plain'] ), $t::join( array_keys( $d['plain'] ), 4 ) . '. Browsers may block them.', 'https-files' ) + array( 'files' => array_slice( array_keys( $d['plain'] ), 0, 10 ), 'pages' => array_slice( array_values( array_unique( $d['plain'] ) ), 0, 2 ) ) + $look( $d['plain'] );
		}
		if ( ! empty( $d['foreign'] ) ) {
			$out[] = $t::item( 'content-http-other', 'info', 'Files of other websites that pages load without https: ' . count( $d['foreign'] ), $t::join( array_keys( $d['foreign'] ), 4 ) . '. Seen on ' . $t::join( array_values( array_unique( $d['foreign'] ) ), 2 ) . '. Browsers may block them. GuardNgin does not change addresses of others.' ) + $look( $d['foreign'] );
		}
		return $out;
	}

	/**
	 * What links() has found, for a look between two rounds: only these pages and links are opened. When it is much, only the round
	 * does it, and everything stays as it is.
	 *
	 * @return array Start of the work, see links(): again = there is something to open, keep = points that stay as they are.
	 */
	private static function found() {
		$all  = GuardNgin_Results::results();
		$old  = array_filter( isset( $all['content']['items'] ) ? $all['content']['items'] : array(), static function ( $i ) {
			return isset( $i['step'] ) && 'links' === $i['step'];
		} );
		$look = array();
		$keep = array();
		foreach ( $old as $i ) {
			if ( isset( $i['look'] ) ) {
				$look += $i['look'];
			} elseif ( 'content-links' !== $i['id'] ) {
				$keep[] = $i;
			}
		}
		if ( ! $look || count( $look ) > 20 ) {
			return array( 'again' => false, 'keep' => array_values( $old ) );
		}
		$links = array_filter( $look );
		$pages = array_values( array_unique( array_merge( array_keys( array_diff_key( $look, $links ) ), array_values( $links ) ) ) );
		return array( 'again' => true, 'keep' => $keep, 'pages' => $pages, 'n' => 0, 'links' => $links, 'l' => 0, 'bad' => array(), 'slow' => array(), 'gone' => array(), 'plain' => array(), 'seconds' => -300 ); // Minus: time for all twenty, also when each one is slow.
	}

	/**
	 * Links to this site.
	 *
	 * @param string $html Page.
	 * @param string $host Host.
	 * @param string $from Address of this page: a link that begins with "/" has its http or https, and its port.
	 * @return array
	 */
	public static function links_in( $html, $host, $from = '' ) {
		$root = preg_match( '~^https?://[^/?#:]+(:\d+)?~i', $from, $m ) ? $m[0] : 'https://' . $host;
		$port = isset( $m[1] ) ? $m[1] : ''; // Another port is another website.
		$bare = preg_replace( '~^www\.~', '', $host );
		preg_match_all( '~<a\s[^>]*>~i', $html, $m );
		$out = array();
		foreach ( $m[0] as $tag ) {
			$l = (string) GuardNgin_Attribute::get( $tag, 'href' );
			$l = (string) preg_replace( '~[#?].*~s', '', $l );
			if ( 0 === strpos( $l, '/' ) && 0 !== strpos( $l, '//' ) ) {
				$l = $root . $l;
			}
			if ( preg_match( '~^https?://(www\.)?' . preg_quote( $bare . $port, '~' ) . '(/|$)~i', $l ) && ! preg_match( '~/(wp-admin|wp-login\.php|feed|cart|checkout|my-account|logout)\b|\.(jpe?g|png|gif|webp|svg|mp4|mov)$~i', $l ) ) {
				$out[] = $l;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Addresses that enough visitors asked for and did not find: GuardNgin_Missing decides which ones are worth a look.
	 *
	 * @param GuardNgin_Job|null $job Place.
	 * @return array|null
	 */
	public static function not_found( $job = null ) {
		global $wpdb;
		$job   = $job ? $job : new GuardNgin_Job();
		// lane redirect: the own list. The one of Redirection only as long as that plugin is at work.
		if ( '' === GuardNgin_Redirect_Move::here() ) {
			return GuardNgin_Redirect_Care::not_found( $job );
		}
		$t     = 'GuardNgin_Tools';
		$table = GuardNgin_Missing::table();
		if ( ! $table ) {
			return array();
		}
		$rows = GuardNgin_Missing::redirection( true );
		if ( null === $rows ) {
			return array( $t::item( 'content-404', 'info', GuardNgin_Missing::BLIND[0], GuardNgin_Missing::BLIND[1] ) + array( 'unknown' => 'try' ) );
		}
		$list = array();
		$all  = array();
		foreach ( $rows as $row ) {
			$all[ $row->old ] = $row->n;
		}
		$from = array();
		if ( $all ) {
			// Where they came from, and when that was the last time.
			$urls = array_map( 'strval', array_keys( $all ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT LEFT(SUBSTRING_INDEX(url, '?', 1), 200) u, SUBSTRING_INDEX(referrer, '?', 1) r, COUNT(*) n, MAX(created) last FROM `$table` WHERE created > NOW() - INTERVAL 30 DAY AND " . GuardNgin_Own_Visit::none_in( $table ) . ' AND ' . GuardNgin_Missing::browser() . " AND LEFT(SUBSTRING_INDEX(url, '?', 1), 200) IN (" . implode( ',', array_fill( 0, count( $urls ), '%s' ) ) . ') GROUP BY u, r ORDER BY n DESC LIMIT 5000', ...$urls ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix.
			foreach ( (array) $rows as $r ) {
				// The database does not look at large and small letters.
				$from[ strtolower( $r->u ) ][ (string) $r->r ] = array( (int) $r->n, (string) $r->last );
			}
		}
		$broken = array();
		$up     = wp_get_upload_dir();
		$path   = wp_parse_url( $up['baseurl'], PHP_URL_PATH ) . '/';
		foreach ( $all as $url => $n ) {
			$url  = (string) $url;
			$file = rawurldecode( $url );
			if ( 0 === strpos( $file, $path ) && GuardNgin_Sight::is_file( $up['basedir'] . '/' . substr( $file, strlen( $path ) ) ) ) {
				continue; // It is there again.
			}
			$is = self::real_visits( $url, $n, isset( $from[ strtolower( $url ) ] ) ? $from[ strtolower( $url ) ] : array() );
			if ( $is['n'] < GuardNgin_Missing::VISITS ) {
				continue;
			}
			if ( '' === $is['page'] ) {
				$list[ $url ] = self::clean_url( $url ) . ' (' . $is['n'] . ')';
			} else {
				$broken[ $url ] = $is;
			}
		}
		$opens = $list ? GuardNgin_Named::opens( array_keys( $list ), $job ) : array();
		if ( null === $opens ) {
			return null;
		}
		$list  = array_diff_key( $list, array_filter( $opens ) );
		$out   = array();
		$over  = array();
		$since = array();
		$lost  = array(); // lane lost
		foreach ( $broken ? GuardNgin_Results::results() : array() as $id => $r ) {
			foreach ( 'content' === $id && isset( $r['items'] ) ? $r['items'] : array() as $i ) {
				$since += isset( $i['over'] ) ? $i['over'] : array();
			}
		}
		// Most of these have been corrected long ago, and the list still has them: see for yourself.
		$seen = $broken ? GuardNgin_Named::look( $broken, $since, $job ) : array();
		if ( null === $seen ) {
			return null;
		}
		foreach ( $broken as $url => $is ) {
			$say = self::broken( $url, $is['page'] ) . ' (' . $is['n'] . ' times, last on ' . substr( $is['last'], 0, 10 ) . ')';
			$now = isset( $seen[ $url ] ) ? $seen[ $url ] : array( 'is' => 'unknown', 'why' => '' );
			if ( 'over' !== $now['is'] ) {
				$lost[ $url ]   = '' === trim( $is['page'], '/' ) ? 'the home page' : 'the page ' . self::clean_url( $is['page'] ); // lane lost
				$broken[ $url ] = $say . ( $now['why'] ? '. ' . rtrim( $now['why'], '.' ) : '' ) . ( 'unknown' === $now['is'] ? '. GuardNgin could not look if it is still so' : '' );
				continue;
			}
			unset( $broken[ $url ] );
			$done = max( strtotime( $is['last'] . ' ' . wp_date( 'P' ) ), 0 );
			if ( $done > time() - 7 * DAY_IN_SECONDS ) {
				$over[ $url ] = array( $now['since'], $say . '. ' . $now['why'] );
			}
		}
		if ( $over ) {
			$n     = count( $over );
			$out[] = $t::item( 'content-404-over', 'info', 'Not missing any more on pages of this website: ' . $n, implode( ' ', array_slice( array_column( $over, 1 ), 0, 6 ) ) . ( $n > 6 ? ' And ' . ( $n - 6 ) . ' more.' : '' ) . ' GuardNgin has opened the pages and looked. There is nothing to do.' ) + array( 'over' => array_map( 'intval', array_combine( array_keys( $over ), array_column( $over, 0 ) ) ) );
		}
		if ( $list || ( ! $broken && ! $over ) ) {
			$out[] = $t::item( 'content-404', $list ? 'ask' : 'ok', $list ? 'Addresses that visitors do not find: ' . count( $list ) : 'No address is asked for often and not found', $list ? $t::join( $list, 8 ) . '. Add a redirect only for a real old page.' : 'Last 30 days, without robots.' );
		}
		if ( $broken ) {
			$n     = count( $broken );
			$out[] = GuardNgin_Found_Image::mark( /* lane lost */ $t::item( 'content-404-page', 'ask', 'Missing on pages of this website: ' . $n, implode( '. ', array_slice( $broken, 0, 6 ) ) . ( $n > 6 ? '. And ' . ( $n - 6 ) . ' more' : '' ) . '. Open the page, and put the right image or link there. A redirect does not help a missing image. GuardNgin looks at the page again every hour, and also when you open this page here. When it is right, this point goes away.' ), GuardNgin_Found_Image::files( $lost ), $n );
		}
		return $out;
	}

	/**
	 * What is broken on a page of this website, in words.
	 *
	 * @param string $url  Address that is not there.
	 * @param string $page Page that visitors came from, only its path.
	 * @return string
	 */
	private static function broken( $url, $page ) {
		$read = static function ( $text ) {
			$plain = rawurldecode( $text );
			return self::clean_url( preg_match( '~^[^\x00-\x1f]*$~u', $plain ) ? $plain : $text );
		};
		$url  = $read( $url );
		$page = $read( $page );
		$name = preg_replace( '~^.*/~s', '', $url );
		$what = preg_match( '~\.(?:jpe?g|png|gif|webp|svg|avif|bmp|ico)$~i', $name ) ? 'an image' : ( preg_match( '~\.(?:pdf|mp[34]|webm|mov|css|woff2?|ttf|otf|eot|docx?|xlsx?|pptx?|csv|txt|xml)$~i', $name ) ? 'a file' : '' );
		if ( $what && preg_match( '~([^/]+\.css)$~i', $page, $m ) ) {
			return 'The styles of the website (' . $m[1] . ') ask for ' . $what . ' that is missing: ' . $name;
		}
		$page = '' === trim( $page, '/' ) ? 'the home page' : 'the page ' . $page;
		return $what ? ucfirst( $what ) . ' on ' . $page . ' is missing: ' . $name : 'Visitors came from ' . $page . ' to ' . $url . ', and nothing is there';
	}

	/**
	 * lane redirect: the list of redirects.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function redirects( $job ) {
		return GuardNgin_Redirect_Care::look( $job );
	}

	/**
	 * How many of the visits to an address that does not exist can be people? A link on this website, or a visit from a
	 * search engine, is a broken link: then all of them count. Robots call an address that names itself as the page before.
	 * Work in the dashboard is no visit.
	 *
	 * When most of them, or at least three, came from a page of this website, something is broken on that page.
	 *
	 * @param string $url  Address, without its question part.
	 * @param int    $n    Visits.
	 * @param array  $from Page before => visits, last time.
	 * @return array n = visits, page = path of the page of this website with the most of them, or empty, last = last time from a page of this website, pages = all these pages.
	 */
	public static function real_visits( $url, $n, $from ) {
		$name  = static function ( $path ) {
			return strtolower( trim( rawurldecode( $path ), '/' ) );
		};
		$self   = 0;
		$search = 0;
		$own    = array();
		$last   = '';
		foreach ( $from as $page => list( $visits, $time ) ) {
			$page = (string) $page;
			if ( GuardNgin_Tools::same_site( $page ) ) {
				$path = (string) wp_parse_url( $page, PHP_URL_PATH );
				if ( $name( $path ) === $name( $url ) ) {
					$self += $visits;
				} elseif ( false !== strpos( $path, '/wp-admin/' ) ) {
					$n -= $visits;
				} else {
					$path         = '' === $path ? '/' : $path;
					$own[ $path ] = $visits + ( isset( $own[ $path ] ) ? $own[ $path ] : 0 );
					$last         = max( $last, $time );
				}
			} elseif ( preg_match( '~(^|\.)(google|bing|yahoo|duckduckgo|ecosia|baidu|yandex|qwant|brave|startpage|naver)\.[a-z.]+$~i', (string) wp_parse_url( $page, PHP_URL_HOST ) ) ) {
				$search += $visits;
			}
		}
		if ( $own || $search ) {
			arsort( $own );
			$here = array_sum( $own );
			return array( 'n' => $n, 'page' => $own && ( $here >= 3 || 2 * $here >= $n - $self ) ? (string) key( $own ) : '', 'last' => $last, 'pages' => array_map( 'strval', array_keys( $own ) ) );
		}
		return array( 'n' => $n - $self, 'page' => '', 'last' => '', 'pages' => array() );
	}

	/**
	 * An address without its question part and without email addresses. Both can hold personal data.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function clean_url( $url ) {
		return preg_replace( '~[^/\s]+(?:@|%40)[^/\s]+~i', '(address)', strtok( $url, '?' ) );
	}

	/**
	 * Robots.txt: is it there, and does it keep search engines away? The sitemap has a point of its own.
	 *
	 * @return array
	 */
	public static function robots() {
		$t = 'GuardNgin_Tools';
		$r = $t::get( home_url( '/robots.txt' ) );
		if ( in_array( $r['code'], array( 404, 410 ), true ) ) {
			return array( $t::item( 'content-robots', 'info', 'No robots.txt', 'That is no problem: search engines may look at every page then.' ) );
		}
		if ( 200 !== $r['code'] ) {
			return array( $t::item( 'content-robots', 'info', 'robots.txt could not be read', 'The address ' . $t::answer( $r ) . '.' ) + array( 'unknown' => 'try' ) );
		}
		if ( preg_match( '~^\s*Disallow:\s*/\s*$~mi', $r['body'] ) && preg_match( '~User-agent:\s*\*\s*[\r\n]+(?:(?!User-agent).)*?Disallow:\s*/\s*$~mis', $r['body'] ) ) {
			if ( ! get_option( 'blog_public' ) ) {
				return array( $t::item( 'content-robots', 'info', 'robots.txt keeps search engines away, on purpose', 'Settings > Reading says the same: this website should not be in Google. Change it there when the website is ready.' ) );
			}
			return array( $t::item( 'content-robots', 'ask', 'robots.txt closes the whole site for Google', 'Look in the SEO plugin. When there is a real file robots.txt in the public folder, ask the hosting company to delete it.' ) );
		}
		return array( $t::item( 'content-robots', 'ok', 'robots.txt lets search engines in' ) );
	}

	/**
	 * The sitemap: its address, how many addresses are in it, and whether some of them open. 10 requests at most, never to
	 * another website. That it names another website, or spam, is the business of GuardNgin_Check_Hacked::sitemap().
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function sitemap( $job ) {
		$d = &$job->data;
		if ( ! isset( $d['left'] ) ) {
			$d = array( 'left' => 10, 'todo' => array( array( 'robots', home_url( '/robots.txt' ) ) ), 'guess' => array(), 'parts' => array(), 'pages' => array(), 'named' => false, 'name' => '', 'wrong' => array(), 'closed' => array(), 'packed' => 0, 'cut' => 0, 'all' => 0, 'read' => 0, 'n' => 0, 'opened' => 0, 'bad' => array() );
		}
		while ( $d['todo'] && $d['left'] > 0 ) {
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return null;
			}
			--$d['left'];
			list( $kind, $url ) = array_shift( $d['todo'] );
			// Of a page only the answer counts.
			$r = 'page' === $kind ? GuardNgin_Tools::get( $url, array( 'limit_response_size' => 2048 ) ) : ( 'robots' === $kind ? GuardNgin_Tools::robots() : GuardNgin_Tools::sitemap( $url ) );
			self::read_sitemap( $d, $kind, $url, $r );
			if ( $d['todo'] ) {
				continue;
			}
			// The next kind of address, when all of the last kind were asked for.
			if ( $d['guess'] && ! $d['name'] ) {
				$d['todo'][] = array( 'guess', array_shift( $d['guess'] ) );
			} elseif ( $d['parts'] ) {
				$d['todo']  = self::some( 'part', $d['parts'], 3 );
				$d['parts'] = array();
			} elseif ( $d['pages'] ) {
				$d['todo']  = self::some( 'page', $d['pages'], 5 );
				$d['pages'] = array();
			}
		}
		return array( self::report_sitemap( $d ) );
	}

	/**
	 * Some of these addresses, others in every round.
	 *
	 * @param string $kind part or page.
	 * @param array  $urls Addresses.
	 * @param int    $most So many.
	 * @return array Pairs of kind and address.
	 */
	private static function some( $kind, $urls, $most ) {
		shuffle( $urls );
		$out = array();
		foreach ( array_slice( array_values( array_unique( $urls ) ), 0, $most ) as $url ) {
			$out[] = array( $kind, $url );
		}
		return $out;
	}

	/**
	 * What one answer says about the sitemap.
	 *
	 * @param array  $d    Findings, changed here.
	 * @param string $kind robots, named, guess, part or page.
	 * @param string $url  Address.
	 * @param array  $r    Answer.
	 */
	private static function read_sitemap( &$d, $kind, $url, $r ) {
		$t = 'GuardNgin_Tools';
		if ( 'robots' === $kind ) {
			preg_match_all( '~^\s*Sitemap:\s*(\S+)~mi', 200 === $r['code'] ? $r['body'] : '', $m );
			foreach ( array_filter( array_unique( $m[1] ), array( $t, 'same_site' ) ) as $one ) {
				if ( preg_match( '~\.gz$~i', $one ) ) {
					++$d['packed'];
				} elseif ( 0 !== strpos( preg_replace( '~^https?:~i', '', $one ), preg_replace( '~^https?:~i', '', home_url( '/' ) ) ) ) {
					$d['wrong'][] = $one;
				} elseif ( count( $d['todo'] ) < 2 ) {
					// Only http instead of https is a matter of the point about https. So it is opened as the website is.
					$d['todo'][] = array( 'named', set_url_scheme( $one, wp_parse_url( home_url(), PHP_URL_SCHEME ) ) );
				}
			}
			$d['named'] = $d['todo'] || $d['packed'];
			$d['guess'] = $d['named'] ? array() : array( home_url( '/sitemap_index.xml' ), home_url( '/wp-sitemap.xml' ), home_url( '/sitemap.xml' ) );
			return;
		}
		if ( 'page' === $kind ) {
			// 403 and others: the website does not like robots, a visitor can open the page. No answer is slow, not broken.
			if ( 200 === $r['code'] ) {
				++$d['opened'];
			} elseif ( $r['code'] >= 300 && ! in_array( $r['code'], array( 403, 405, 429 ), true ) ) {
				$d['bad'][] = $url . ' (' . $r['code'] . ')';
			}
			return;
		}
		if ( 200 !== $r['code'] || ! preg_match( '~<(urlset|sitemapindex)\b~i', $r['body'], $is ) ) {
			if ( 'part' === $kind ) {
				$d['bad'][] = $url . ' (' . ( 200 === $r['code'] ? 'no sitemap' : ( $r['code'] ? $r['code'] : 'no answer' ) ) . ')';
			} elseif ( 'named' === $kind ) {
				$d['closed'][] = $url . ' ' . ( 200 === $r['code'] ? 'is not a sitemap' : $t::answer( $r ) );
			}
			return;
		}
		if ( 'part' !== $kind ) {
			$d['name'] = $d['name'] ? $d['name'] : $url;
		} else {
			++$d['read'];
		}
		$d['cut'] += (int) $r['cut'];
		preg_match_all( '~<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]\s]+)~i', $r['body'], $m );
		$list = array_map( 'html_entity_decode', $m[1] );
		$own  = array_values( array_filter( $list, array( $t, 'same_site' ) ) );
		if ( 'sitemapindex' === strtolower( $is[1] ) ) {
			if ( 'part' !== $kind ) {
				$d['all']  += count( $list );
				$d['parts'] = array_merge( $d['parts'], preg_grep( '~\.gz$~i', $own, PREG_GREP_INVERT ) );
			}
			return;
		}
		$d['n'] += count( $list );
		shuffle( $own );
		$d['pages'] = array_merge( $d['pages'], array_slice( $own, 0, 5 ) );
	}

	/**
	 * The point about the sitemap.
	 *
	 * @param array $d Findings.
	 * @return array
	 */
	private static function report_sitemap( $d ) {
		$t = 'GuardNgin_Tools';
		if ( $d['closed'] ) {
			return $t::item( 'content-sitemap', 'ask', 'The sitemap does not open', 'robots.txt gives this address to search engines: ' . $t::join( $d['closed'], 3 ) . '. Look in the SEO plugin whether its sitemap is on, and clear the page cache.' );
		}
		$say = '';
		if ( $d['name'] ) {
			$in  = $d['all'] ? ' in ' . ( $d['read'] < $d['all'] ? $d['read'] . ' of its ' : '' ) . $d['all'] . ( 1 === $d['all'] ? ' part' : ' parts' ) : '';
			$say = $d['name'] . ': ' . ( $d['cut'] ? 'more than ' : '' ) . $d['n'] . ( 1 === $d['n'] ? ' address' : ' addresses' ) . $in . ( $d['opened'] ? '. Looked at ' . $d['opened'] . ' of them: they open' : '' ) . '.' . ( $d['cut'] ? ' GuardNgin read only the first ' . GuardNgin_Tools::mb( GuardNgin_Tools::SITEMAP ) . ' of a very large file.' : '' ) . ( $d['named'] || $d['wrong'] ? '' : ' robots.txt does not name it, so search engines know it only when somebody gave them the address.' );
		}
		if ( $d['bad'] ) {
			return $t::item( 'content-sitemap', 'ask', 'Addresses in the sitemap that do not open: ' . count( $d['bad'] ), $t::join( $d['bad'], 8 ) . '. Search engines get them from the sitemap. Clear the page cache first. When they stay, look in the SEO plugin. ' . $say );
		}
		if ( $d['wrong'] ) {
			return $t::item( 'content-sitemap', 'ask', 'robots.txt names the sitemap with another address', $t::join( $d['wrong'], 3 ) . '. The website is ' . home_url( '/' ) . ', so search engines first go to an old address. Correct it in the SEO plugin. ' . $say );
		}
		if ( ! $d['name'] && $d['packed'] ) {
			return $t::item( 'content-sitemap', 'info', 'The sitemap is a packed file', 'robots.txt names it. GuardNgin does not read packed files, search engines do.' );
		}
		if ( ! $d['name'] ) {
			return $t::item( 'content-sitemap', 'info', 'No sitemap found', get_option( 'blog_public' ) ? 'That breaks nothing: search engines also find the pages through links. With a sitemap they see new pages sooner. The SEO plugin can make one.' : 'Search engines are kept away on purpose (Settings > Reading), so none is needed now.' );
		}
		if ( ! $d['n'] && ! $d['cut'] && $d['read'] >= $d['all'] ) {
			return $t::item( 'content-sitemap', 'info', 'The sitemap is empty', $say . ' Look in the SEO plugin which kinds of pages belong in it.' );
		}
		return $t::item( 'content-sitemap', 'ok', 'The sitemap works', $say );
	}

	/**
	 * Pages from the building of the site.
	 *
	 * @return array
	 */
	public static function tests() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$list = array();
		$ids  = array(); // lane less-notices.
		foreach ( $wpdb->get_results( "SELECT post_title, post_type, ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type IN (" . $t::sql_types( true ) . ") AND ( post_title LIKE '%test%' OR post_title LIKE '%sample page%' OR post_title LIKE '%hello world%' OR post_title LIKE '%dummy%' OR post_title LIKE '%lorem%' ) LIMIT 100" ) as $p ) {
			if ( self::is_test( $p->post_title ) ) {
				$list[] = $p->post_title . ' (' . $p->post_type . ')';
				$ids[]  = isset( $p->ID ) ? (int) $p->ID : 0;
			}
		}
		return array(
			$list
				? $t::tip( 'content-tests', 'Test pages that visitors can see: ' . count( $list ), 'Open each one. Is it only a test? Set it to draft, do not delete it.', 'Your website still has pages that look like a test. Visitors and Google can see them.' ) + GuardNgin_Edit_Links::to( $ids )
				: $t::item( 'content-tests', 'ok', 'No test pages in public' ),
		);
	}

	/**
	 * Is this the title of a test page?
	 *
	 * @param string $title Title.
	 * @return bool
	 */
	public static function is_test( $title ) {
		return 1 === preg_match( '~^\W*(hello world|sample page|dummy|lorem ipsum|test(ing)?(\W*(page|post|product|form|project|\d+))*)\W*$|\btest(ing)? for\b|\bproduct test(ing)?\b|\bfor test(ing)?\b~i', $title );
	}

	/**
	 * Very big videos in the media library.
	 *
	 * @return array
	 */
	public static function videos() {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$base  = trailingslashit( wp_get_upload_dir()['basedir'] );
		$list  = array();
		$names = array();
		foreach ( $wpdb->get_col( "SELECT m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_wp_attached_file' AND p.post_mime_type LIKE 'video/%'" ) as $f ) {
			$s = GuardNgin_Sight::is_file( $base . $f ) ? GuardNgin_Sight::ask( 'filesize', $base . $f ) : 0;
			if ( $s > 10 * MB_IN_BYTES ) {
				$names[] = basename( $f );
				$list[]  = basename( $f ) . ' ' . $t::mb( $s );
			}
		}
		if ( ! $list ) {
			return array();
		}
		$title = 'Videos over 10 MB: ' . count( $list );
		// On which page is it, and is it loaded before somebody plays it?
		$wait = 0;
		$seen = array();
		foreach ( array_slice( $names, 0, 5 ) as $name ) {
			$id = count( $seen ) < 2 ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type IN (" . $t::sql_types( true ) . ') AND post_content LIKE %s ORDER BY ID LIMIT 1', '%' . $wpdb->esc_like( $name ) . '%' ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL -- escaped.
			if ( ! $id || isset( $seen[ $id ] ) ) {
				continue;
			}
			$url         = get_permalink( $id );
			$r           = GuardNgin_Sight::aside(
				static function () use ( $t, $url ) {
					return $t::get( $url, array( 'timeout' => 6 ) );
				}
			);
			$seen[ $id ] = $url;
			$wait       += 200 === $r['code'] ? GuardNgin_Output::waiting( $r['body'] ) : 0;
		}
		if ( $wait ) {
			return array( $t::tip( 'content-videos', $title, $t::join( $list ) . '. The button changes nothing on the page itself. Or upload the video to YouTube or Vimeo, and put that player on the page.', 'Your website loads a large video from its own server before anybody plays it: ' . $t::join( $list, 3 ) . '. On a phone this is slow and uses a lot of data. GuardNgin can load it only when somebody presses play. A video without a cover image shows an empty box until then.', 'videos-later' ) + array( 'pages' => array_values( $seen ) ) + GuardNgin_Edit_Links::to( array_keys( $seen ) ) );
		}
		if ( $seen && GuardNgin_Output::on( 'videos' ) ) {
			return array( $t::item( 'content-videos', 'info', $title, $t::join( $list ) . '. GuardNgin loads a video that waits for a click only when somebody plays it.' ) + GuardNgin_Edit_Links::to( array_keys( $seen ) ) );
		}
		return array( $t::tip( 'content-videos', $title, $t::join( $list ) . '. Upload it to YouTube or Vimeo, and put that player on the page.', 'Your website plays a large video from its own server: ' . $t::join( $list, 3 ) . '. On a phone this is slow and uses a lot of data. It can play from YouTube or Vimeo instead. The player looks a little different.' ) + GuardNgin_Edit_Links::to( array_keys( $seen ) ) );
	}
}
