<?php
/**
 * Module: leftover files and the database
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';
require_once dirname( __DIR__ ) . '/class-guardngin-fix-log.php';

// In the request that updates GuardNgin, guardngin_load_checks() is still the one of the version before.
require_once dirname( __DIR__ ) . '/class-guardngin-leftovers.php';
require_once dirname( __DIR__ ) . '/class-guardngin-clean.php'; // lane clean: also in the request that updates GuardNgin.

/**
 * Class GuardNgin_Check_Housekeeping
 */
class GuardNgin_Check_Housekeeping {

	const SIZE = 'guardngin_db_size';

	/**
	 * Folders in the home folder that the tools of hosting companies make and need: Softaculous, Installatron, WP Toolkit. The
	 * LiteSpeed manager makes lscmData. They are no leftovers, whatever their name sounds like.
	 */
	const HOSTING = array( 'lscmData', 'softaculous_backups', 'application_backups', 'wordpress-backups' );

	const UNREAD = 'Not all files of the plugins and themes could be read, so it is not known whether something still uses them. Leave them.';

	/**
	 * Folders and files that belong to a plugin: path in wp-content => plugin folders, also of the paid version. Only the
	 * first look, see leftovers_left().
	 *
	 * @return array
	 */
	public static function leftovers() {
		$files    = array( 'wp-file-manager', 'wp-file-manager-pro' );
		$optimize = array( 'wp-optimize', 'wp-optimize-premium' );
		return array(
			'litespeed'                   => array( 'litespeed-cache' ),
			'uploads/litespeed'           => array( 'litespeed-cache' ),
			'wflogs'                      => array( 'wordfence' ),
			'uploads/ithemes-security'    => array( 'better-wp-security', 'ithemes-security-pro' ),
			'uploads/wp-file-manager-pro' => $files,
			'uploads/wp-file-manager'     => $files,
			'uploads/sucuri'              => array( 'sucuri-scanner' ),
			'uploads/wp-optimize'         => $optimize,
			'cache/autoptimize'           => array( 'autoptimize' ),
			'cache/wpo-cache'             => $optimize,
			'w3tc-config'                 => array( 'w3-total-cache' ),
			'wphb-cache'                  => array( 'hummingbird-performance', 'wp-hummingbird' ),
			'uploads/smush'               => array( 'wp-smushit', 'wp-smush-pro' ),
			'uploads/really-simple-ssl'   => array( 'really-simple-ssl', 'really-simple-ssl-pro' ),
			'ai1wm-backups'               => array( 'all-in-one-wp-migration' ),
			'mwp-download'                => array( 'worker' ),
			'managewp'                    => array( 'worker' ),
		);
	}

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'leftovers_left', 'old_copies', 'visitor_files', 'temp_files', 'known_files', 'home', 'database', 'gone_tables', 'removed', 'moved', 'managewp' ); // The last three: lane clean.
	}

	/**
	 * Lane clean: what known plugins left behind, one point for each.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function removed( $job ) {
		return GuardNgin_Clean_Look::gone( $job );
	}

	/**
	 * Lane clean: old enquiries that are in Form Vault too.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function moved( $job ) {
		return GuardNgin_Clean_Moved::points( $job );
	}

	/**
	 * Lane clean: is ManageWP installed?
	 *
	 * @return array
	 */
	public static function managewp() {
		return GuardNgin_Clean_Look::managewp();
	}

	/**
	 * Known leftovers that no installed file names.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function leftovers_left( $job ) {
		$t = 'GuardNgin_Tools';
		$r = self::unnamed(
			$job,
			static function () {
				$has  = self::installed();
				$left = array();
				foreach ( self::leftovers() as $path => $plugins ) {
					// Lane clean: removed() has a point for these, with a button.
					if ( GuardNgin_Sight::there( WP_CONTENT_DIR . '/' . $path ) && ! array_intersect( $plugins, $has ) && ! GuardNgin_Clean_List::has_folder( $path ) ) {
						$left[] = $path;
					}
				}
				foreach ( array( '.litespeed_flag', 'lscmData', '.htaccess.bk' ) as $name ) {
					if ( GuardNgin_Sight::there( ABSPATH . $name ) ) {
						$left[] = $name;
					}
					if ( GuardNgin_Sight::there( WP_CONTENT_DIR . '/' . $name ) ) {
						$left[] = 'wp-content/' . $name;
					}
				}
				foreach ( array_merge( GuardNgin_Sight::glob( WP_CONTENT_DIR . '/*-old', true ), GuardNgin_Sight::glob( WP_CONTENT_DIR . '/*-old-*', true ) ) as $dir ) {
					$left[] = basename( $dir );
				}
				$find = array();
				foreach ( $left as $path ) {
					$find[ $path ] = self::pattern( $path );
				}
				return $find;
			}
		);
		if ( ! $r ) {
			return null;
		}
		if ( $r['left'] && $r['unread'] ) {
			return array( $t::item( 'house-leftovers', 'info', 'Folders or files that may be left behind: ' . count( $r['left'] ), $t::join( $r['left'], 12 ) . '. ' . self::UNREAD ) + array( 'unknown' => 'never' === $r['unread'] ? 'never' : 'try' ) );
		}
		$used = $r['used'] ? 'In use, because a plugin or theme here names them: ' . $t::join( $r['used'] ) . '.' : '';
		if ( ! $r['left'] ) {
			return array( $t::item( 'house-leftovers', $used ? 'info' : 'ok', $used ? 'No leftovers that nothing uses' : 'No known leftovers in the website', $used ) );
		}
		// lane rests-self: what a plugin of the list left goes by itself, see removed(). The rest is of a person or of the hosting, and only our
		// team can solve it. So it is a fact for the team and no notice here. Who ignored the point before hears nothing more of it.
		$facts = in_array( 'house-leftovers', GuardNgin_Results::ignored(), true ) ? array() : array( 'facts' => array( 'house-leftovers' => 'Left behind by old plugins or the hosting: ' . count( $r['left'] ) ) );
		return array( $t::item( 'house-leftovers', $used ? 'info' : 'ok', 'No leftovers that GuardNgin has to clean up', $used ) + array( 'team' => $t::join( $r['left'], 12 ) . '. No plugin or theme here names them. Ask the hosting company for a copy and look inside. Only then let them delete it.' ) + $facts );
	}

	/**
	 * How a PHP file names this folder: as a part of a path or a text of its own, '/smush/', "{$dir}smush", 'smush'. A
	 * longer name, or a file such as smush.php, is something else.
	 *
	 * @param string $path Path in wp-content.
	 * @return string Pattern.
	 */
	private static function pattern( $path ) {
		$name = preg_quote( basename( $path ), '~' ) . '(?![\w-]|\.\w)';
		if ( ! self::is_plugin( $path ) ) {
			return '~[/\'"\\\\}]' . $name . '~';
		}
		// The plugin has the same name. These are the plugin: 'x/x.php', 'x/main.php', plugins/x. In doubt it is the folder.
		$main = '(?!/' . preg_quote( basename( $path ), '~' ) . '\.php)';
		return '~\b' . preg_quote( dirname( $path ), '~' ) . '/' . $name . '|(?:(?<!plugins)/|[\\\\}])' . $name . $main . '|[\'"]' . $name . $main . '(?!/(?!index\.)[\w.-]+\.php)~';
	}

	/**
	 * Has a plugin the same name as this folder?
	 *
	 * @param string $path Path in wp-content.
	 * @return bool
	 */
	private static function is_plugin( $path ) {
		$all = self::leftovers();
		return isset( $all[ $path ] ) && in_array( basename( $path ), array_merge( ...array_values( $all ) ), true );
	}

	/**
	 * A file that gives a plugin a class of its own ('autoptimize' => Autoptimize::class): there the name in front of an
	 * arrow is the plugin and never its folder.
	 *
	 * @param string $path Path in wp-content.
	 * @param string $text PHP.
	 * @return string The text without these.
	 */
	private static function without_classes( $path, $text ) {
		$key = '[\'"]' . preg_quote( basename( $path ), '~' ) . '[\'"]\s*=>';
		return preg_match( '~' . $key . '\s*[\w\\\\]+::class~', $text ) ? (string) preg_replace( '~' . $key . '~', '', $text ) : $text;
	}

	/**
	 * Folders in the plugins folder.
	 *
	 * @return array
	 */
	private static function installed() {
		return array_map( 'basename', GuardNgin_Sight::glob( WP_PLUGIN_DIR . '/*', true ) );
	}

	/**
	 * Which of these names stand in no PHP file of the plugins, must-use plugins, themes and drop-ins? A list of owners is
	 * only a first look: several plugins can use one table or folder, and a plugin can have another folder name.
	 *
	 * @param GuardNgin_Job $job  Place.
	 * @param callable      $make Gives name => pattern. Asked once, at the start.
	 * @param bool          $core Look in WordPress itself too?
	 * @return array|null left and used = names, unread = not everything could be read, so "left" is not known: try or never, as in
	 *                    GuardNgin_Runner::is_gap(). Empty = all was read.
	 */
	private static function unnamed( $job, $make, $core = false ) {
		if ( ! isset( $job->data['find'] ) ) {
			$find      = $make();
			$job->data = array( 'find' => $find, 'used' => array(), 'unread' => GuardNgin_Sight::readable( WP_PLUGIN_DIR ) ? '' : 'try', 'root' => 0, 'at' => '' );
			foreach ( $find ? array_merge( GuardNgin_Sight::glob( WP_CONTENT_DIR . '/*.php' ), $core ? GuardNgin_Sight::glob( ABSPATH . '*.php' ) : array() ) : array() as $file ) {
				self::search( $job, new SplFileInfo( $file ) );
			}
		}
		$themes = isset( $GLOBALS['wp_theme_directories'] ) ? (array) $GLOBALS['wp_theme_directories'] : array();
		$roots  = array_values( array_unique( array_merge( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, WP_CONTENT_DIR . '/themes' ), $themes, $core ? array( ABSPATH . 'wp-admin', ABSPATH . WPINC ) : array() ) ) );
		while ( isset( $roots[ $job->data['root'] ] ) && $job->data['find'] && ! $job->data['unread'] ) {
			$dir = $roots[ $job->data['root'] ];
			$all = GuardNgin_Tools::walk(
				$dir,
				static function ( $f ) use ( $job ) {
					self::search( $job, $f );
				},
				$job->data['at']
			);
			if ( ! $all ) {
				return null;
			}
			$job->data['unread'] = $job->data['unread'] ? $job->data['unread'] : ( GuardNgin_Sight::dark( $dir ) ? 'try' : '' );
			$job->data['at']     = '';
			++$job->data['root'];
		}
		return array( 'left' => array_keys( $job->data['find'] ), 'used' => $job->data['used'], 'unread' => $job->data['unread'] );
	}

	/**
	 * Take the names off the list that stand in this file.
	 *
	 * @param GuardNgin_Job $job Place, with the names that are left.
	 * @param SplFileInfo   $f   File or folder.
	 */
	private static function search( $job, $f ) {
		if ( ! $job->data['find'] || $job->data['unread'] ) {
			return;
		}
		$path = $f->getPathname();
		if ( ! GuardNgin_Sight::can( 'realpath', 'is_link', 'filesize' ) ) {
			$job->data['unread'] = 'try';
			return;
		}
		if ( 0 === strpos( GuardNgin_Sight::ask( 'realpath', $path ) . '/', GuardNgin_Sight::ask( 'realpath', GUARDNGIN_DIR ) . '/' ) ) {
			return; // Our own lists name everything.
		}
		if ( GuardNgin_Sight::is_dir( $path ) ) {
			// walk() goes into no link, and into no folder that it cannot read.
			$job->data['unread'] = GuardNgin_Sight::ask( 'is_link', $path ) ? 'never' : ( GuardNgin_Sight::readable( $path ) ? '' : 'try' );
			return;
		}
		if ( ! preg_match( '~\.(php\d?|phtml|inc)$~i', $path ) ) {
			return;
		}
		if ( ! GuardNgin_Sight::readable( $path ) ) {
			$job->data['unread'] = 'try';
			return;
		}
		$text = GuardNgin_Sight::ask( 'filesize', $path ) < 10 * MB_IN_BYTES ? GuardNgin_Sight::text( $path ) : false;
		foreach ( $job->data['find'] as $name => $pattern ) {
			$is = false === $text ? false : preg_match( $pattern, $text );
			if ( $is && self::is_plugin( $name ) ) {
				$is = preg_match( $pattern, self::without_classes( $name, $text ) );
			}
			if ( false === $is ) {
				$job->data['unread'] = 'never'; // Too large, that stays so.
				return;
			}
			// Form Vault names the tables of "Advanced CF7 DB" because it takes the enquiries out of them. It does not use them.
			if ( $is && ( false === strpos( $name, 'cf7_vdata' ) || ! GuardNgin_Vault_Link::owns( $path ) ) ) {
				$job->data['used'][] = $name;
				unset( $job->data['find'][ $name ] );
			}
		}
	}

	/**
	 * Count files and their size below a folder. Goes on in the next request.
	 *
	 * @param GuardNgin_Job $job  Place.
	 * @param string        $dir  Folder.
	 * @param callable      $want Gets SplFileInfo, true = count it.
	 * @return array|null n, size.
	 */
	private static function count_files( $job, $dir, $want ) {
		$job->data += array( 'at' => '', 'n' => 0, 'size' => 0 );
		$all        = GuardNgin_Tools::walk(
			$dir,
			static function ( $f ) use ( $job, $want ) {
				if ( $f->isFile() && $want( $f ) ) {
					++$job->data['n'];
					$job->data['size'] += $f->getSize();
				}
			},
			$job->data['at']
		);
		if ( ! $all ) {
			return null;
		}
		$r         = array( 'n' => $job->data['n'], 'size' => $job->data['size'] );
		$job->data = array_merge( $job->data, array( 'at' => '', 'n' => 0, 'size' => 0 ) );
		return $r;
	}

	/**
	 * Copies of pictures, left by LiteSpeed Cache.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function old_copies( $job ) {
		if ( ! GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/litespeed-cache' ) ) {
			return array();
		}
		$t = 'GuardNgin_Tools';
		$r = self::count_files(
			$job,
			wp_get_upload_dir()['basedir'],
			static function ( $f ) {
				return 1 === preg_match( '~\.bk\.(jpe?g|png|gif)$~i', $f->getFilename() );
			}
		);
		if ( ! $r ) {
			return null;
		}
		return $r['n'] ? array( $t::item( 'house-bk-pictures', 'ask', 'Old picture copies of LiteSpeed Cache: ' . $r['n'], $t::mb( $r['size'] ) . '. The plugin is gone. Ask the hosting company for a copy and check that copy. Only then let them delete the files.' ) ) : array();
	}

	/**
	 * Several folders, one after the other.
	 *
	 * @param GuardNgin_Job $job  Place.
	 * @param array         $dirs Name => folder.
	 * @param callable      $want Gets SplFileInfo.
	 * @return array|null Name => n, size. Only folders with files.
	 */
	private static function count_folders( $job, $dirs, $want ) {
		$job->data += array( 'found' => array(), 'done' => 0 );
		foreach ( array_slice( $dirs, $job->data['done'], null, true ) as $name => $dir ) {
			$r = self::count_files( $job, $dir, $want );
			if ( ! $r ) {
				return null;
			}
			++$job->data['done'];
			if ( $r['n'] ) {
				$job->data['found'][ $name ] = $r;
			}
		}
		return $job->data['found'];
	}

	/**
	 * Files that visitors sent through a form.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function visitor_files( $job ) {
		$dirs = array();
		foreach ( array_keys( GuardNgin_Tidy::FOLDERS ) as $name ) {
			$dirs[ $name ] = GuardNgin_Tidy::path( $name );
		}
		$found = self::count_folders(
			$job,
			$dirs,
			static function ( $f ) {
				return ! GuardNgin_Tidy::is_ours( $f->getFilename() );
			}
		);
		if ( null === $found ) {
			return null;
		}
		$list = array();
		$open = array();
		$used = array();
		foreach ( $found as $name => $r ) {
			$list[] = 'uploads/' . $name . ' (' . $r['n'] . ')';
			GuardNgin_Tidy::ask_again( $name );
			if ( ! GuardNgin_Tidy::is_closed( $name ) ) {
				if ( GuardNgin_Tidy::in_use( $name ) ) {
					$used[] = $name;
				} else {
					$open[] = $name;
				}
			}
		}
		if ( ! $list ) {
			return array();
		}
		$n    = array_sum( wp_list_pluck( $found, 'n' ) );
		$list = implode( ', ', $list );
		if ( $open ) {
			return array( GuardNgin_Tools::item( 'house-visitor-files', 'fix', 'Files sent by visitors, not closed yet: ' . $n, $list . '. Personal data. Everybody who knows the address can perhaps open them. GuardNgin closes the folder and tests it. No file is deleted or opened.', 'visitor-files' ) );
		}
		if ( $used ) {
			return array( GuardNgin_Tools::item( 'house-visitor-files', 'ask', 'Files sent by visitors: ' . $n, $list . '. Personal data. The plugin that keeps them is still installed, and links in its emails may lead there, so GuardNgin does not close the folder by itself. Ask the hosting company to make sure that nobody can open these folders from outside.' ) );
		}
		$stay  = 'They stay until you decide about them.';
		$vault = array_filter( array_keys( $found ), array( 'GuardNgin_Vault_Link', 'has_files_of' ) );
		if ( $vault ) {
			$stay = 'uploads/' . implode( ', uploads/', $vault ) . ': Form Vault shows a file on the page of its enquiry, and deletes it together with the enquiry. All other files stay until you decide about them.';
		}
		return array( GuardNgin_Tools::item( 'house-visitor-files', 'info', 'Files sent by visitors: ' . $n . ', closed', $list . '. Nobody can open them from outside, tested on the website. ' . $stay ) );
	}

	/**
	 * Temporary files.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function temp_files( $job ) {
		$t = 'GuardNgin_Tools';
		$r = self::count_files(
			$job,
			WP_CONTENT_DIR . '/upgrade-temp-backup',
			static function ( $f ) {
				return $f->getCTime() < time() - 7 * DAY_IN_SECONDS;
			}
		);
		if ( ! $r ) {
			return null;
		}
		$out = $r['n'] ? array( $t::item( 'house-temp-backup', 'ask', 'Old files in upgrade-temp-backup: ' . $r['n'], 'WordPress cleans this folder every week by itself. It did not. Ask the hosting company whether wp-cron.php of this website runs, and whether WordPress may delete files in this folder.' ) ) : array();
		$tmp = array_filter(
			$t::empty_leftovers(),
			static function ( $f ) {
				return 0 === strpos( basename( $f ), 'temp-write-test-' );
			}
		);
		if ( $tmp ) {
			$out[] = $t::item( 'house-empty-files', 'fix', 'Empty files of a write test: ' . count( $tmp ), $t::join( array_map( 'basename', $tmp ), 3 ), 'empty-temp-files' );
		}
		return $out;
	}

	/**
	 * Files of a known kind that PHP or OpenSSL left in the folders of WordPress.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function known_files( $job ) {
		return GuardNgin_Leftovers::check(
			$job,
			static function ( $job, $name ) {
				$place       = new GuardNgin_Job();
				$place->data = isset( $job->data['names'] ) ? $job->data['names'] : array();
				$r           = self::unnamed(
					$place,
					static function () use ( $name ) {
						return array( $name => '~' . preg_quote( basename( $name ), '~' ) . '(?![\w-])~' );
					},
					true
				);
				$job->data['names'] = $place->data;
				if ( ! $r ) {
					return null;
				}
				return $r['unread'] ? 'unread' : ( $r['used'] ? 'named' : '' );
			}
		);
	}

	/**
	 * The home folder of the account, next to the public folder. Often not readable, then nothing is reported.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function home( $job ) {
		$t    = 'GuardNgin_Tools';
		$home = GuardNgin_Tidy::home();
		if ( ! $home ) {
			return array();
		}
		$dirs = array( '.trash' => $home . '/.trash' );
		foreach ( array_merge( GuardNgin_Sight::glob( $home . '/*backup*', true ), GuardNgin_Sight::glob( $home . '/*-old', true ) ) as $dir ) {
			in_array( basename( $dir ), self::HOSTING, true ) ? null : $dirs[ basename( $dir ) ] = $dir;
		}
		$found = self::count_folders(
			$job,
			$dirs,
			static function ( $f ) {
				return '.trash_restore' !== $f->getFilename();
			}
		);
		if ( null === $found ) {
			return null;
		}
		$list = array();
		foreach ( $found as $name => $r ) {
			$list[] = $name . ' (' . $r['n'] . ' files, ' . $t::mb( $r['size'] ) . ')';
		}
		$old = GuardNgin_Tidy::downloads();
		$out = $old ? array( $t::item( 'house-downloads', 'fix', 'Old downloads in the home folder: ' . count( $old ), '.wp-cli/cache, ' . $t::mb( array_sum( $old ) ) . '. Old copies of plugins and WordPress. Nothing needs them.', 'old-downloads' ) ) : array();
		return array_merge( $out, array( $t::item( 'house-home', $list ? 'ask' : 'ok', $list ? 'In the home folder of the account: ' . count( $list ) : 'The home folder of the account is clean', $list ? implode( ', ', $list ) . '. Old copies and downloads take space. Ask the hosting company for a copy of what is needed, and then to delete it.' : '' ) ) );
	}

	/**
	 * Has GuardNgin given tables another type since then? For a note of the size that a version before 1.3.8 has written.
	 *
	 * @param int $time Time.
	 * @return bool
	 */
	private static function changed_since( $time ) {
		foreach ( GuardNgin_Fix_Log::log() as $l ) {
			if ( 'innodb' === $l['fix'] && $l['ok'] && $l['time'] >= $time ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Database.
	 *
	 * @return array
	 */
	public static function database() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$size = 0;
		$free = 0;
		$top  = array();
		$inno = array();
		$old  = array();
		$own  = 0;
		$undo = 0;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) );
		foreach ( $rows as $r ) {
			$s = (int) $r->Data_length + (int) $r->Index_length;
			// lane mailbox-again: its own tables are no work for a person. In the request that updates GuardNgin the other class can be the old one.
			if ( class_exists( 'GuardNgin_Tidy', false ) && is_callable( array( 'GuardNgin_Tidy', 'is_own' ) ) && GuardNgin_Tidy::is_own( $r->Name ) ) {
				$own  += $s;
				$undo += preg_match( '~guardngin_copy$~i', $r->Name ) ? $s : 0;
				continue;
			}
			$size             += $s;
			$free             += 'InnoDB' === $r->Engine && $r->Data_free < 8 * MB_IN_BYTES ? 0 : (int) $r->Data_free;
			$top[ $r->Name ]   = $s;
			if ( 'InnoDB' === $r->Engine ) {
				$inno[] = $r->Name;
			} else {
				$old[] = $r->Name;
			}
		}
		if ( ! $size && ! $own ) {
			return array( $t::item( 'house-db-size', 'info', 'The size of the database could not be read' ) + array( 'unknown' => 'try' ) );
		}
		arsort( $top );
		$big = array();
		foreach ( array_slice( $top, 0, 3, true ) as $name => $s ) {
			$big[] = $name . ' ' . $t::mb( $s );
		}
		$before = get_option( self::SIZE );
		// A table needs more space as InnoDB. That is no growth, so a new type starts the comparison again.
		$new    = is_array( $before ) && ( isset( $before['isam'] ) ? array_intersect( $before['isam'], $inno ) : self::changed_since( $before['time'] ) );
		$before = $new ? null : $before;
		$jump   = is_array( $before ) && $before['size'] > 5 * MB_IN_BYTES && $size > 1.5 * $before['size'];
		$out[]  = $t::item( 'house-db-size', $jump ? 'ask' : 'ok', 'Database: ' . $t::mb( $size ), ( $jump ? 'It was ' . $t::mb( $before['size'] ) . ' on ' . wp_date( 'Y-m-d', $before['time'] ) . '. Find out what grows. ' : '' ) . ( $new ? 'Tables have another type now and need more space for the same data, so the comparison starts again. ' : '' ) . 'Biggest: ' . implode( ', ', $big ) . '. Free space inside: ' . $t::mb( $free ) . '.' . ( $own < MB_IN_BYTES ? '' : ' Not counted: ' . $t::mb( $own ) . ' of GuardNgin itself' . ( $undo > $own / 2 ? ', most of it copies for Undo. They go after 30 days' : '' ) . '.' ) );
		if ( ! GuardNgin_Site::readonly() && ( ! is_array( $before ) || $before['time'] < time() - 20 * DAY_IN_SECONDS ) ) {
			update_option( self::SIZE, array( 'time' => time(), 'size' => $size, 'isam' => $old ), false );
		}
		$isam = GuardNgin_Tidy::tables( $rows );
		if ( $isam['change'] ) {
			$out[] = $t::item( 'house-myisam', 'fix', 'Tables of the old type MyISAM: ' . count( $isam['change'] ), $t::join( $isam['change'], 6 ) . '. InnoDB is safer after a crash. GuardNgin changes them, the small ones first, some seconds each night. The website works as before.', 'innodb' );
		} elseif ( $isam['stay'] ) {
			$why = array();
			foreach ( array_slice( $isam['stay'], 0, 4, true ) as $name => $text ) {
				$why[] = $name . ': ' . $text;
			}
			$out[] = $t::item( 'house-myisam', 'info', 'Tables that stay MyISAM: ' . count( $isam['stay'] ), implode( '. ', $why ) . '.' . ( count( $isam['stay'] ) > 4 ? ' And ' . ( count( $isam['stay'] ) - 4 ) . ' more.' : '' ) . ' They work. Nobody has to do anything now.' );
		}

		$expired = $t::expired_transients();
		$out[]   = $t::item( 'house-transients', $expired > 20 ? 'fix' : 'ok', 'Expired temporary data: ' . $expired, $expired > 20 ? 'WordPress makes it again when it is needed.' : '', $expired > 20 ? 'expired-transients' : '' );

		$lost  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta m LEFT JOIN $wpdb->posts p ON p.ID = m.post_id WHERE p.ID IS NULL" );
		$rev   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'revision'" );
		$trash = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'trash'" );
		$out[] = $t::item( 'house-rows', $lost > 100 ? 'ask' : ( $rev > 500 ? 'info' : 'ok' ), 'Old versions: ' . $rev . ', trash: ' . $trash . ', data of deleted posts: ' . $lost, $lost > 100 ? 'Data of deleted posts is not cleaned by WP Rocket. Make a backup, then clean it with the plugin WP-Optimize (Clean post metadata), and delete that plugin again.' : '' );
		return $out;
	}

	/**
	 * Tables of plugins that are gone, and that no installed file names.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function gone_tables( $job ) {
		global $wpdb;
		$t = 'GuardNgin_Tools';
		$r = self::unnamed(
			$job,
			static function () use ( $wpdb ) {
				$all  = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) );
				// Lane clean: removed() has a point for these, with a button.
				$all  = array_filter( $all, static function ( $table ) use ( $wpdb ) {
					return ! GuardNgin_Clean_List::has_table( $table, $wpdb->prefix );
				} );
				$find = array();
				foreach ( array_keys( self::old_tables( $all, $wpdb->base_prefix, self::installed() ) ) as $table ) {
					$name = substr( $table, strlen( $wpdb->base_prefix ) );
					// Yoast SEO puts the names of its tables together from pieces.
					$find[ $table ] = '~' . preg_quote( $name, '~' ) . ( 0 === stripos( $name, 'yoast_' ) ? '|Yoast\\\\WP\\\\Lib' : '' ) . '~i';
				}
				return $find;
			}
		);
		if ( ! $r ) {
			return null;
		}
		if ( $r['left'] && $r['unread'] ) {
			return array( $t::item( 'house-tables-unread', 'info', 'Tables that may be of a plugin that is gone: ' . count( $r['left'] ), $t::join( $r['left'] ) . '. ' . self::UNREAD ) + array( 'unknown' => 'never' === $r['unread'] ? 'never' : 'try' ) );
		}
		return self::say_gone( self::old_tables( $r['left'], $wpdb->base_prefix, self::installed() ) );
	}

	/**
	 * The points about tables that nothing uses. Visitor data only when there is some: a plugin without a row in any of its
	 * tables left no enquiry and no order.
	 *
	 * @param array $tables Table => kind and owner, see old_tables().
	 * @return array
	 */
	private static function say_gone( $tables ) {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$full  = array();
		$empty = array();
		foreach ( $tables as $table => $o ) {
			$row = $wpdb->get_var( 'SELECT 1 FROM `' . str_replace( '`', '``', $table ) . '` LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL -- a name from SHOW TABLES.
			if ( null === $row && ! $wpdb->last_error ) {
				$empty[ $table ] = $o;
			} else {
				$full[ $table ] = $o;
			}
		}
		$has  = array_column( $full, 1 );
		$data = array();
		$rest = array();
		$forms = array();
		$none = 0;
		foreach ( $full as $table => $o ) {
			if ( 'advanced-cf7-db' === $o[1] ) {
				$forms[] = $table;
			} elseif ( 'data' === $o[0] ) {
				$data[] = $table;
			} else {
				$rest[] = $table;
			}
		}
		foreach ( $empty as $table => $o ) {
			if ( 'data' === $o[0] && in_array( $o[1], $has, true ) ) {
				++$none;
			} else {
				$rest[] = $table . ' (no rows)';
			}
		}
		$out = array();
		// Form Vault speaks for this website only. In a network the tables of the others are in the list, too.
		$in   = $forms ? GuardNgin_Vault_Link::took( GuardNgin_Vault_Link::CF7_DB ) : null;
		$mine = null === $in ? array() : array_intersect( $forms, array( $wpdb->prefix . 'cf7_vdata', $wpdb->prefix . 'cf7_vdata_entry' ) );
		// Not in Form Vault yet: "Enquiries and website email" has the button for them.
		$forms = array_diff( $forms, $mine );
		// Lane clean: moved() has a point for these when it can say more.
		if ( $in && $mine && ! $forms && ! in_array( GuardNgin_Clean_Moved::ready( GuardNgin_Clean_Moved::CF7 ), array( 'go', 'backup' ), true ) ) {
			$out[] = $t::item( 'house-old-enquiries', 'info', 'The old enquiries of a plugin that is gone are in Form Vault', $t::join( $mine ) . '. The plugin was Advanced CF7 DB. Nothing in these tables was deleted.' );
		}
		if ( $forms ) {
			$out[] = $t::item( 'house-old-enquiries', 'info', 'Old enquiries of a plugin that is gone', $t::join( $forms ) . '. The plugin was Advanced CF7 DB. Nothing is deleted. They can be moved into the list of another form plugin, such as Form Vault, and stay here until then.' );
		}
		if ( $data ) {
			$out[] = $t::item( 'house-client-tables', 'ask', 'Tables with visitor data of a plugin that is gone: ' . count( $data ), $t::join( $data ) . '. ' . ( $none ? 'Without rows, so not in this list: ' . $none . '. ' : '' ) . 'No plugin or theme here names them. Enquiries or orders. Do not delete them without a copy. Ask the hosting company for an export of these tables first.' );
		}
		if ( $rest ) {
			// lane redirect
			$have  = array_intersect( $rest, array( $wpdb->prefix . 'redirection_items' ) ) ? ' The redirects of the plugin Redirection are in these tables. To keep them, install that plugin again. Then GuardNgin can take them over.' : '';
			$out[] = $t::item( 'house-old-tables', 'ask', 'Tables of plugins that are gone: ' . count( $rest ), $t::join( $rest ) . '. No plugin or theme here names them.' . $have . ' Make a backup, then ask the hosting company for an export of these tables, and to delete them.' );
		}
		return $out;
	}

	/**
	 * Tables whose known plugins are not installed. Only the first look, see gone_tables().
	 *
	 * Compared with the sources of these plugins on wordpress.org in December 2026. Starts that another plugin uses too
	 * are written out: wfu_ is WordPress File Upload, wc_users_voted and others are wpDiscuz.
	 *
	 * @param array  $tables  Names.
	 * @param string $prefix  Prefix.
	 * @param array  $plugins Folders in the plugins folder.
	 * @return array Table => kind (data = with client data, or rest) and owner.
	 */
	public static function old_tables( $tables, $prefix, $plugins ) {
		$woo = array( 'woocommerce' );
		// The same library in all of them.
		$tasks  = array( 'wp-optimize', 'wp-optimize-premium', 'all-in-one-wp-security-and-firewall', 'all-in-one-wp-security-and-firewall-premium', 'stops-core-theme-and-plugin-updates' );
		$owners = array(
			array( 'data', 'cf7_vdata', array( 'advanced-cf7-db' ) ),
			array( 'data', 'db7_forms', array( 'contact-form-cfdb7' ) ),
			array( 'data', 'gf_', array( 'gravityforms' ) ),
			array( 'data', 'wpforms_', array( 'wpforms', 'wpforms-lite' ) ),
			array( 'data', 'frmt_', array( 'forminator' ) ),
			array( 'data', 'nf3_', array( 'ninja-forms' ) ),
			array( 'data', 'fluentform_', array( 'fluentform', 'fluentformpro' ) ),
			array( 'data', 'wc_(admin_note|category_lookup|customer_lookup|download_log|email_unsub|order|product_|rate_limits|reserved_stock|stock_notif|tax_rate|webhooks)', $woo ),
			array( 'data', 'woocommerce_', $woo ),
			array( 'rest', 'wfls_', array( 'wordfence', 'wordfence-login-security' ) ),
			array( 'rest', 'wf(audit|badleech|block|config|crawlers|filechanges|filemods|hits|hoover|issues|knownfile|leechers|livetraffic|lockedout|locs|logins|net404|notifications|pendingissues|reversecache|scanners|securityevents|snipcache|status|throttle|trafficrates|vulnscanners|waffail)', array( 'wordfence' ) ),
			array( 'rest', 'itsec_', array( 'better-wp-security', 'ithemes-security-pro' ) ),
			array( 'rest', 'litespeed_', array( 'litespeed-cache' ) ),
			array( 'rest', 'aiowps_', array( 'all-in-one-wp-security-and-firewall', 'all-in-one-wp-security-and-firewall-premium' ) ),
			array( 'rest', 'wpfm_backup', array( 'wp-file-manager', 'wp-file-manager-pro' ) ),
			array( 'rest', 'tm_(tasks|taskmeta)$', $tasks ),
			array( 'rest', 'defender_', array( 'defender-security', 'wp-defender' ) ),
			array( 'rest', 'yoast_', array( 'wordpress-seo', 'wordpress-seo-premium' ) ),
			array( 'rest', 'rank_math_', array( 'seo-by-rank-math' ) ),
			array( 'rest', 'redirection_', array( 'redirection' ) ),
			array( 'rest', 'yarpp_', array( 'yet-another-related-posts-plugin' ) ),
			array( 'rest', 'smush_dir_images', array( 'wp-smushit', 'wp-smush-pro' ) ),
			array( 'rest', 'wpr_(rucss|rocket_cache|above_the_fold|lazy_render|preload_fonts)', array( 'wp-rocket' ) ),
		);
		// lane redirect: while GuardNgin takes its list over, Redirection is at work, whatever is in the folder of the plugins.
		GuardNgin_Redirect_Move::busy() && $plugins[] = 'redirection';
		$out = array();
		foreach ( $tables as $table ) {
			$name = 0 === strpos( $table, $prefix ) ? substr( $table, strlen( $prefix ) ) : '';
			foreach ( $owners as $o ) {
				if ( preg_match( '~^' . $o[1] . '~i', $name ) ) {
					if ( ! array_intersect( $o[2], $plugins ) ) {
						$out[ $table ] = array( $o[0], $o[2][0] );
					}
					break;
				}
			}
		}
		return $out;
	}
}
