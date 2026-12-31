<?php
/**
 * Active plugins for galleries, sliders, forms, tables and maps for which no page was found. Only a list: a person decides.
 *
 * It looks for words, not for the exact way a plugin is put on a page: a word too much only means that a plugin is not in the list.
 * So "not found" is said only after looking everywhere where a page can come from.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Idle
 */
class GuardNgin_Idle {

	/**
	 * Folder of the plugin => name, words that stand on a page (short code, block, module of a page builder), its own post types:
	 * what a plugin saves for itself is no page.
	 */
	const KNOWN = array(
		'envira-gallery-lite'                       => array( 'Envira Gallery', array( 'envira' ), array( 'envira', 'envira_album' ) ),
		'envira-gallery'                            => array( 'Envira Gallery', array( 'envira' ), array( 'envira', 'envira_album' ) ),
		'nextgen-gallery'                           => array( 'NextGEN Gallery', array( '[ngg', '[nggallery', '[singlepic', '[slideshow', '[album', '[imagebrowser', 'imagely', 'ngg_' ), array( 'ngg_album', 'ngg_gallery', 'ngg_pictures', 'displayed_gallery', 'display_type', 'gal_display_source', 'lightbox_library', 'photocrati-comments' ) ),
		'foogallery'                                => array( 'FooGallery', array( 'foogallery' ), array( 'foogallery', 'foogallery-album' ) ),
		'modula-best-grid-gallery'                  => array( 'Modula', array( '[modula', 'modula/', 'modula-', 'modula_' ), array( 'modula-gallery' ) ),
		'photo-gallery'                             => array( 'Photo Gallery', array( 'best_wordpress_gallery', 'bwg' ), array( 'bwg_gallery', 'bwg_album', 'bwg_tag', 'bwg_share' ) ),
		'robo-gallery'                              => array( 'Robo Gallery', array( 'robo-gallery', 'robo_gallery' ), array( 'robo_gallery_table' ) ),
		'simply-gallery-block'                      => array( 'SimpLy Gallery', array( 'simplygallery', 'pgc_simply' ), array( 'pgc_simply_gallery' ) ),
		'final-tiles-grid-gallery-lite'             => array( 'Final Tiles Grid Gallery', array( 'finaltilesgallery' ), array() ),
		'unite-gallery-lite'                        => array( 'Unite Gallery', array( 'unitegallery' ), array() ),
		'revslider'                                 => array( 'Slider Revolution', array( 'rev_slider', 'revslider', 'rs-module', 'themepunch' ), array( 'rs_slider' ) ),
		'smart-slider-3'                            => array( 'Smart Slider 3', array( 'smartslider', 'smart-slider', 'smart_slider' ), array() ),
		'nextend-smart-slider3-pro'                 => array( 'Smart Slider 3 Pro', array( 'smartslider', 'smart-slider', 'smart_slider' ), array() ),
		'ml-slider'                                 => array( 'MetaSlider', array( 'metaslider', 'ml-slider' ), array( 'ml-slider', 'ml-slide' ) ),
		'ml-slider-pro'                             => array( 'MetaSlider Pro', array( 'metaslider', 'ml-slider' ), array( 'ml-slider', 'ml-slide' ) ),
		'LayerSlider'                               => array( 'LayerSlider', array( 'layerslider' ), array() ),
		'master-slider'                             => array( 'Master Slider', array( 'masterslider', 'master_slider', 'master-slider' ), array() ),
		'soliloquy-lite'                            => array( 'Soliloquy', array( 'soliloquy' ), array( 'soliloquy' ) ),
		'soliloquy'                                 => array( 'Soliloquy', array( 'soliloquy' ), array( 'soliloquy' ) ),
		'logo-carousel-free'                        => array( 'Logo Carousel', array( 'logocarousel', 'logo-carousel' ), array( 'sp_logo_carousel', 'sp_lc_shortcodes' ) ),
		'contact-form-7'                            => array( 'Contact Form 7', array( '[contact-form', 'contact-form-7', 'contactform7', 'contact_form_7', 'cf7' ), array( 'wpcf7_contact_form', 'flamingo_inbound', 'flamingo_outbound', 'flamingo_contact' ) ),
		'wpforms-lite'                              => array( 'WPForms', array( 'wpforms' ), array( 'wpforms', 'wpforms-template', 'wpforms_log' ) ),
		'wpforms'                                   => array( 'WPForms', array( 'wpforms' ), array( 'wpforms', 'wpforms-template', 'wpforms_log' ) ),
		'gravityforms'                              => array( 'Gravity Forms', array( 'gravityform', 'gravity_form', 'gform' ), array() ),
		'ninja-forms'                               => array( 'Ninja Forms', array( 'ninja_form', 'ninja-form', 'ninjaform' ), array( 'nf_sub' ) ),
		'formidable'                                => array( 'Formidable Forms', array( 'formidable', 'frm_' ), array( 'frm_form_actions', 'frm_styles', 'frm_display' ) ),
		'forminator'                                => array( 'Forminator', array( 'forminator' ), array( 'forminator_forms', 'forminator_polls', 'forminator_quizzes' ) ),
		'fluentform'                                => array( 'Fluent Forms', array( 'fluentfo', 'fluent_form', 'fluent-form' ), array() ),
		'everest-forms'                             => array( 'Everest Forms', array( 'everest_form', 'everest-form', 'everestform' ), array( 'everest_form' ) ),
		'caldera-forms'                             => array( 'Caldera Forms', array( 'caldera_form', 'caldera-form', 'calderaform' ), array() ),
		'tablepress'                                => array( 'TablePress', array( '[table', 'tablepress' ), array( 'tablepress_table' ) ),
		'wpdatatables'                              => array( 'wpDataTables', array( 'wpdatatable', 'wpdatachart' ), array() ),
		'ninja-tables'                              => array( 'Ninja Tables', array( 'ninja_table', 'ninja-table' ), array( 'ninja-table' ) ),
		'data-tables-generator-by-supsystic'        => array( 'Data Tables Generator', array( 'supsystic' ), array() ),
		'wp-google-maps'                            => array( 'WP Go Maps', array( 'wpgmza' ), array() ),
		'wp-google-map-plugin'                      => array( 'WP Maps', array( 'put_wpgm', 'wpgmp' ), array() ),
		'google-maps-widget'                        => array( 'Maps Widget', array( 'googlemapswidget', 'google-maps-widget', 'gmw' ), array() ),
		'leaflet-map'                               => array( 'Leaflet Map', array( '[leaflet-', 'leaflet-map' ), array() ),
		'mappress-google-maps-for-wordpress'        => array( 'MapPress', array( 'mappress' ), array() ),
	);

	/** So many rows in one question. */
	const ROWS = 1000;

	/** Values of WordPress itself about a post, where no page is written. */
	const SKIP = "'_wp_attachment_metadata','_wp_attached_file','_edit_lock','_edit_last','_wp_old_slug','_thumbnail_id'";

	/**
	 * Which of them are active on this website? One that is active for a whole network can be there for another website.
	 *
	 * @return array Folders.
	 */
	private static function here() {
		return array_values( array_intersect( array_keys( self::KNOWN ), array_map( 'dirname', array_filter( (array) get_option( 'active_plugins', array() ), 'is_string' ) ) ) );
	}

	/**
	 * Step: look through everything a page can come from. Goes on in the next request.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function idle( $job ) {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$here = self::here();
		if ( ! $here ) {
			return array();
		}
		$job->data += array( 'left' => $here, 'part' => 0, 'last' => 0, 'theme' => 0, 'file' => '' );
		$d          = &$job->data;
		while ( $d['left'] && $d['part'] < 4 ) {
			if ( 0 === $d['part'] || 1 === $d['part'] ) {
				$id    = $d['part'] ? 'meta_id' : 'ID';
				$table = $d['part'] ? $wpdb->postmeta : $wpdb->posts;
				// phpcs:disable WordPress.DB.PreparedSQL -- names of tables, numbers, and words from this file.
				$end = (int) $wpdb->get_var( "SELECT MAX(x.$id) FROM ( SELECT $id FROM $table WHERE $id > " . (int) $d['last'] . " ORDER BY $id LIMIT " . self::ROWS . ' ) x' );
				if ( $wpdb->last_error ) {
					return array(); // The runner says that nobody knows.
				}
				$ok = true;
				if ( $end ) {
					$ok = self::look(
						$d['left'],
						$d['part'] ? 'm.meta_value' : 'p.post_content',
						( $d['part'] ? "$wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id" : "$wpdb->posts p" ) . ' WHERE ' . ( $d['part'] ? 'm.meta_id' : 'p.ID' ) . ' BETWEEN ' . ( (int) $d['last'] + 1 ) . " AND $end AND p.post_type NOT IN ('revision','attachment','oembed_cache') AND p.post_status NOT IN ('trash','auto-draft')" . ( $d['part'] ? ' AND m.meta_key NOT IN (' . self::SKIP . ')' : '' ),
						true
					);
				}
				// phpcs:enable
			} elseif ( 2 === $d['part'] ) {
				$end = 0;
				$ok  = self::look( $d['left'], 'o.option_value', "$wpdb->options o WHERE o.option_name LIKE 'widget\\_%' OR o.option_name LIKE 'theme\\_mods\\_%' OR o.option_name LIKE 'et\\_%' OR o.option_name = 'sidebars_widgets'", false )
					&& self::look( $d['left'], 'x.description', "$wpdb->term_taxonomy x WHERE x.description <> ''", false );
			} else {
				if ( ! self::files( $d ) ) {
					return null;
				}
				$end = 0;
				$ok  = true;
			}
			if ( ! $ok ) {
				return array(); // The runner says that nobody knows.
			}
			$d['last'] = $end;
			$d['part'] = $end ? $d['part'] : $d['part'] + 1;
			if ( $d['left'] && $d['part'] < 4 && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		if ( ! $d['left'] ) {
			return array( $t::item( 'content-idle', 'ok', 'The plugins for galleries, sliders, forms, tables and maps are on a page', 'Looked for: ' . $t::join( self::names( $here ) ) . '.' ) );
		}
		$n = count( $d['left'] );
		return array( $t::item( 'content-idle', 'info', 'Active plugins for which GuardNgin found no page: ' . $n, $t::join( self::names( $d['left'] ) ) . '. GuardNgin looked at the pages, posts, templates and widgets, and at the files of the theme. ' . ( 1 === $n ? 'The plugin' : 'Such a plugin' ) . ' can still be needed in a place that GuardNgin does not know. If nobody needs it: switch it off under Plugins, look at the website, and delete it some weeks later.' ) );
	}

	/**
	 * Names for people.
	 *
	 * @param array $list Folders.
	 * @return array
	 */
	private static function names( $list ) {
		return array_values(
			array_unique(
				array_map(
					static function ( $one ) {
						return self::KNOWN[ $one ][0];
					},
					$list
				)
			)
		);
	}

	/**
	 * Take the plugins out of the list whose words are there. The database only answers yes or no: no text of a page is sent.
	 *
	 * @param array  $left  Folders that are still looked for.
	 * @param string $what  Column.
	 * @param string $from  Tables and conditions.
	 * @param bool   $posts Are these posts? Then the own ones of a plugin do not count.
	 * @return bool False = no answer.
	 */
	private static function look( &$left, $what, $from, $posts ) {
		global $wpdb;
		if ( ! $left ) {
			return true;
		}
		$ask = array();
		foreach ( array_values( $left ) as $n => $one ) {
			$or = array();
			foreach ( self::KNOWN[ $one ][1] as $word ) {
				// Some tables tell big and small letters apart.
				$or[] = "LOWER(CONVERT($what USING utf8mb4)) LIKE '%" . esc_sql( $wpdb->esc_like( $word ) ) . "%'";
			}
			$own   = $posts && self::KNOWN[ $one ][2] ? " AND p.post_type NOT IN ('" . implode( "','", self::KNOWN[ $one ][2] ) . "')" : '';
			$ask[] = 'MAX( ( ' . implode( ' OR ', $or ) . " )$own ) AS p$n";
		}
		$row = $wpdb->get_row( 'SELECT ' . implode( ', ', $ask ) . ' FROM ' . $from, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- see idle().
		if ( $wpdb->last_error || ! is_array( $row ) ) {
			return false;
		}
		foreach ( array_values( $left ) as $n => $one ) {
			if ( ! empty( $row[ "p$n" ] ) ) {
				$left = array_values( array_diff( $left, array( $one ) ) );
			}
		}
		return true;
	}

	/**
	 * The files of the theme and of wp-content/mu-plugins. Not of Divi itself: it knows many plugins by name and uses none.
	 *
	 * @param array $d Place.
	 * @return bool False = go on in the next request.
	 */
	private static function files( &$d ) {
		$dirs = array( WPMU_PLUGIN_DIR );
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $slug ) {
			if ( 'divi' !== strtolower( $slug ) ) {
				$dirs[] = get_theme_root( $slug ) . '/' . $slug;
			}
		}
		while ( $d['theme'] < count( $dirs ) ) {
			$left = &$d['left'];
			$all  = GuardNgin_Tools::walk(
				$dirs[ $d['theme'] ],
				static function ( $f ) use ( &$left ) {
					if ( ! $left || ! preg_match( '~\.(?:php|html|json)$~i', $f->getFilename() ) || ! $f->isFile() || $f->getSize() > MB_IN_BYTES ) {
						return;
					}
					$text = strtolower( GuardNgin_Sight::text( $f->getPathname() ) );
					foreach ( $left as $one ) {
						foreach ( self::KNOWN[ $one ][1] as $word ) {
							if ( false !== strpos( $text, $word ) ) {
								$left = array_values( array_diff( $left, array( $one ) ) );
								break;
							}
						}
					}
				},
				$d['file']
			);
			if ( ! $all ) {
				return false;
			}
			$d['file'] = '';
			++$d['theme'];
		}
		return true;
	}
}
