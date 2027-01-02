<?php
/**
 * Module: files compared with the official ones
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// In the request that updates GuardNgin, guardngin_load_checks() is still the one of the version before.
foreach ( array( 'htaccess', 'headers', 'https', 'includes', 'logins', 'cache-rule', 'rights', 'copies', 'leftovers', /* lane 155 */ 'ownrules' ) as $guardngin_file ) {
	require_once dirname( __DIR__ ) . '/class-guardngin-' . $guardngin_file . '.php';
}

/**
 * Class GuardNgin_Check_Files
 */
class GuardNgin_Check_Files {

	const PHP = '~\.(php\d?|phtml|phar|pht|inc\.php|suspected)$~i';

	/**
	 * Extra files in the folders of WordPress that a person looks at first: what a server can run, also with one more ending (some run
	 * x.php.jpg), and rules for the server, also a copy of them.
	 */
	const FIRST = '~\.(?:(?:php\d*|phtml|phar|pht|htaccess)(?:\.[^/]*)?|phps|inc|shtml|suspected|user\.ini)$~i';

	/** Official files that anybody may change or delete. */
	const FREE = array( 'readme.html', 'license.txt', 'wp-config-sample.php' );

	/** So many names of extra files in the folders of WordPress are kept. The others are counted. */
	const MANY = 2000;

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'core', 'plugins', 'plugin_folders', 'uploads', 'uploads_rule', 'cache_rule', 'open_files', 'owners', 'rights' );
	}

	/**
	 * WordPress itself: first the official files, then what else is in its folders.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function core( $job ) {
		$t    = 'GuardNgin_Tools';
		$sums = self::sums();
		if ( ! $sums ) {
			return array( $t::item( 'files-core', 'info', 'WordPress files could not be compared', 'wordpress.org did not answer. Try again later.' ) + array( 'unknown' => 'try' ) );
		}
		$job->data += array( 'n' => 0, 'seen' => 0, 'changed' => array(), 'missing' => array(), 'extra' => array(), 'more' => 0, 'other' => array(), 'others' => 0, 'cut' => array(), 'rest' => '', 'wp-admin' => '', 'wp-includes' => '' );
		$names      = array_keys( $sums );
		for ( $max = count( $names ); $job->data['n'] < $max; ) {
			$name = $names[ $job->data['n']++ ];
			$is   = 0 === strpos( $name, 'wp-content/' ) ? null : GuardNgin_Sight::sum( ABSPATH . $name );
			$what = null === $is ? '' : self::judge( $name, $is, $sums[ $name ] );

			$job->data['seen'] += null === $is || in_array( $name, self::FREE, true ) ? 0 : 1;
			if ( $what ) {
				$job->data[ $what ][] = $name;
			}
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
			$all = $t::walk(
				ABSPATH . $dir,
				static function ( $f ) use ( $job, $sums, $names ) {
					$name = GuardNgin_Tools::short( $f->getPathname() );
					if ( ! isset( $sums[ $name ] ) && ( $f->isFile() || $f->isLink() ) && ! ( WPINC . '/.htaccess' === $name && GuardNgin_Includes::is_ours() ) ) {
						if ( GuardNgin_Leftovers::kind( $name ) ) {
							return; // Only "Housekeeping" speaks about it, whatever is in it: it looks inside, also without the list of wordpress.org.
						}
						$named = self::named( $job->data );
						self::extra( $job->data, $name, $f->isLink(), $names );
						if ( self::named( $job->data ) === $named ) {
							// Not named, but ignoring ends when one of these changes too. Of very many only the size and the times are asked.
							$read              = $job->data['more'] + $job->data['others'] <= GuardNgin_Ignored::FILES;
							$job->data['rest'] = md5( $job->data['rest'] . $name . GuardNgin_Ignored::content( $f->getPathname(), $read ) );
						}
					}
				},
				$job->data[ $dir ]
			);
			if ( ! $all ) {
				return null;
			}
		}
		$r = $job->data;
		$root = self::root( $sums, $names );
		$fire = $root['firewall'];
		foreach ( array( 'cut', 'extra' ) as $k ) {
			$r[ $k ] = array_merge( $r[ $k ], $root[ $k ] );
		}
		$changed = GuardNgin_Ignored::exact( $r['changed'], self::under( ABSPATH, $r['changed'] ), $job );
		$named   = array_merge( $r['extra'], $r['other'] );
		$extra   = GuardNgin_Ignored::exact( $named ? array_merge( $named, array( $r['rest'] ) ) : array(), self::under( ABSPATH, $named ), $job );
		if ( null === $changed || null === $extra ) {
			return null;
		}
		$out = $fire ? array( $t::item( 'files-core-firewall', 'ok', 'Files of the firewall in the public folder: ' . count( $fire ), $t::join( $fire ) . '. Leave them there: without them the website can stop.' ) ) : array();
		if ( $r['changed'] ) {
			$out[] = $t::item( 'files-core-changed', 'ask', 'WordPress files were changed: ' . count( $r['changed'] ), $t::join( $r['changed'] ) . '. Ask the hosting company for a copy of these files first, because it can be a hack. Then put the official files back: Dashboard > Updates > Re-install.' ) + $changed + array( 'seen' => GuardNgin_Again::seen( $r['changed'] ) );
		}
		if ( $r['missing'] ) {
			$out[] = $t::item( 'files-core-missing', 'ask', 'WordPress files are missing: ' . count( $r['missing'] ), $t::join( $r['missing'] ) . '. Put them back: Dashboard > Updates > Re-install.' ) + array( 'seen' => GuardNgin_Again::seen( $r['missing'] ) );
		}
		if ( $r['cut'] ) {
			$out[] = $t::item( 'files-core-cut', 'ask', 'WordPress files with a cut-off name: ' . count( $r['cut'] ), $t::join( $r['cut'], 3 ) . '. Usually left by a reinstall of the hosting company. Ask them to compare each one with the real file, and then to delete it.' ) + array( 'seen' => GuardNgin_Again::seen( $r['cut'] ) );
		}
		if ( $r['extra'] || $r['others'] ) {
			$out[] = $t::item( 'files-core-extra', 'ask', 'Files that do not belong to WordPress: ' . ( count( $r['extra'] ) + $r['more'] + $r['others'] ), self::say_extra( $r ) . '. Ask the hosting company for a copy and look inside. Only then let them delete it.' ) + $extra + array( 'seen' => GuardNgin_Again::seen( $named ) );
		}
		return count( $out ) > ( $fire ? 1 : 0 ) ? $out : array_merge( $out, array( $t::item( 'files-core', 'ok', 'WordPress files are the official ones', $r['seen'] . ( 1 === $r['seen'] ? ' file compared.' : ' files compared.' ) ) ) );
	}

	/**
	 * Full paths of files in a folder.
	 *
	 * @param string $dir   Folder.
	 * @param array  $names Names in it.
	 * @return array
	 */
	private static function under( $dir, $names ) {
		return array_map(
			static function ( $name ) use ( $dir ) {
				return $dir . $name;
			},
			$names
		);
	}

	/**
	 * How many extra files are kept with their names?
	 *
	 * @param array $d Findings.
	 * @return int
	 */
	private static function named( $d ) {
		return count( $d['extra'] ) + count( $d['other'] ) + count( $d['cut'] );
	}

	/**
	 * Keep an extra file. What can run, change a rule or lead to another place has a list of its own, so a folder full of rubbish never
	 * hides it. Of all others the first names are enough.
	 *
	 * @param array  $d     Findings. Changed.
	 * @param string $name  Name.
	 * @param bool   $link  Is it a link?
	 * @param array  $names Official names.
	 */
	private static function extra( &$d, $name, $link, $names ) {
		if ( $link || preg_match( self::FIRST, $name ) ) {
			if ( count( $d['extra'] ) < self::MANY ) {
				$d['extra'][] = $name;
			} else {
				++$d['more'];
			}
		} elseif ( $d['others'] < self::MANY && count( $d['cut'] ) < self::MANY && self::is_cut( $name, $names ) ) {
			$d['cut'][] = $name; // This question takes long, so it is not asked for tens of thousands of files.
		} elseif ( ++$d['others'] <= 8 ) {
			$d['other'][] = $name;
		}
	}

	/**
	 * The names of the extra files for a person, the important ones first.
	 *
	 * @param array $r See extra().
	 * @return string
	 */
	private static function say_extra( $r ) {
		$say = static function ( $list, $all, $max ) {
			$list = array_slice( $list, 0, $max );
			return implode( ', ', $list ) . ( $all > count( $list ) ? ' and ' . ( $all - count( $list ) ) . ' more' : '' );
		};
		$all = count( $r['extra'] ) + $r['more'];
		if ( ! $all || ! $r['others'] ) {
			return $all ? $say( $r['extra'], $all, 8 ) : $say( $r['other'], $r['others'], 8 );
		}
		return 'Look at these first, they can be PHP files, links or rules for the server: ' . $say( $r['extra'], $all, 8 ) . '. The others: ' . $say( $r['other'], $r['others'], 3 );
	}

	/**
	 * PHP files in the public folder that WordPress does not have. The file of a firewall is only known when there is
	 * nothing in it but what that plugin writes.
	 *
	 * @param array $sums  Official files.
	 * @param array $names Their names.
	 * @return array firewall, cut, extra: names.
	 */
	public static function root( $sums, $names ) {
		$security = GuardNgin_Runner::load( 'security' );
		$out      = array( 'firewall' => array(), 'cut' => array(), 'extra' => array() );
		foreach ( GuardNgin_Sight::glob( ABSPATH . '*.php' ) as $f ) {
			$name = basename( $f );
			if ( isset( $sums[ $name ] ) || 'wp-config.php' === $name ) {
				continue;
			}
			$whose = $security::firewall_of( $f );
			if ( null === $whose ) {
				continue; // It can be the one of the firewall.
			}
			if ( $whose ) {
				$out['firewall'][] = $name . ' (' . $whose . ')';
			} else {
				$out[ self::is_cut( $name, $names ) ? 'cut' : 'extra' ][] = $name;
			}
		}
		return $out;
	}

	/**
	 * Official list of this WordPress version.
	 *
	 * @return array Name => md5. Empty when wordpress.org did not answer.
	 */
	private static function sums() {
		if ( null === self::$sums ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
			$sums       = get_core_checksums( get_bloginfo( 'version' ), get_locale() );
			$sums       = is_array( $sums ) ? $sums : get_core_checksums( get_bloginfo( 'version' ), 'en_US' );
			self::$sums = is_array( $sums ) ? $sums : array();
		}
		return self::$sums;
	}

	/**
	 * What it was in this request.
	 *
	 * @var array|null
	 */
	private static $sums = null;

	/**
	 * Compare one official file with the real one.
	 *
	 * @param string       $name Name.
	 * @param string|false $is   md5 of the real file, false when it is gone.
	 * @param string       $sum  Official md5.
	 * @return string changed, missing, or empty.
	 */
	public static function judge( $name, $is, $sum ) {
		if ( $is === $sum || in_array( $name, self::FREE, true ) ) {
			return '';
		}
		return false === $is ? 'missing' : 'changed';
	}

	/**
	 * Is this an official name that was cut off?
	 *
	 * @param string $name  Name of an extra file.
	 * @param array  $names Official names.
	 * @return bool
	 */
	public static function is_cut( $name, $names ) {
		if ( strlen( basename( $name ) ) >= 12 ) {
			foreach ( $names as $real ) {
				if ( 0 === strpos( $real, $name ) && dirname( $real ) === dirname( $name ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Plugins of wordpress.org, file by file.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function plugins( $job ) {
		$t          = 'GuardNgin_Tools';
		$all        = GuardNgin_Sight::plugins();
		$job->data += array( 'todo' => array_keys( $all ), 'bad' => array(), 'none' => array(), 'known' => 0, 'good' => 0, 'n' => 0, 'at' => '', 'diff' => array(), 'paths' => array(), 'sums' => array(), 'seen' => array() );
		while ( $job->data['todo'] ) {
			$file = $job->data['todo'][0];
			$slug = dirname( $file );
			$done = true;
			if ( isset( $all[ $file ] ) && ( method_exists( $t, 'is_known' ) ? $t::is_known( $file, $all[ $file ]['Version'] ) : in_array( $file, $t::KNOWN, true ) ) ) {
				++$job->data['known'];
			} elseif ( isset( $all[ $file ] ) && '.' !== $slug ) {
				$r    = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $all[ $file ]['Version'] ) . '.json', array( 'timeout' => 8 ) );
				$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
				$json = 200 === $code ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
				if ( 404 === $code ) {
					$job->data['none'][] = $all[ $file ]['Name'];
				} elseif ( empty( $json['files'] ) ) {
					// Only "not found" means that wordpress.org does not have it. Everything else is no answer.
					GuardNgin_Sight::miss( 'net', 'downloads.wordpress.org' );
					$job->data['mute'] = true;
				} else {
					GuardNgin_Loader::learn( $slug, $all[ $file ]['Version'], $json['files'] ); // lane loader
					$done = self::plugin_diff( WP_PLUGIN_DIR . '/' . $slug, $json['files'], $job );
					$sum  = $done ? GuardNgin_Ignored::exact( $job->data['diff'], $job->data['paths'], $job ) : null;
					$done = null !== $sum;
					if ( $sum ) {
						$job->data['bad'][]         = $all[ $file ]['Name'] . ': ' . $t::join( $job->data['diff'], 4 );
						$job->data['sums'][ $slug ] = $sum;
						foreach ( array_slice( $job->data['diff'], 0, 5 ) as $name ) {
							$job->data['seen'][] = $t::short( WP_PLUGIN_DIR . '/' . $slug . '/' . preg_replace( '~ \\((?:gone|changed|extra)\\)$~', '', $name ) );
						}
					} elseif ( $done ) {
						++$job->data['good'];
					}
				}
			}
			if ( ! $done ) {
				return null;
			}
			array_shift( $job->data['todo'] );
			$job->data = array_merge( $job->data, array( 'n' => 0, 'at' => '', 'diff' => array(), 'paths' => array(), 'behind' => array() ) );
			if ( $job->data['todo'] && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		$bad  = $job->data['bad'];
		$none = $job->data['none'];
		// None was compared. Without an answer of wordpress.org the runner says so, and it can work the next time.
		$out  = ! $bad && ! $job->data['good'] && ! empty( $job->data['mute'] ) ? array() : array( ! $bad && ! $job->data['good'] ? $t::item( 'files-plugins', 'info', 'No plugin could be compared with its original' ) + array( 'unknown' => 'never' ) : $t::item( 'files-plugins', $bad ? 'ask' : 'ok', $bad ? 'Plugins with changed or extra files: ' . count( $bad ) : 'Plugin files are the official ones: ' . $job->data['good'], $bad ? implode( ' | ', $bad ) . '. Somebody changed the plugin on purpose, or it is a hack. Ask the hosting company for a copy of these files before you update, because an update puts the official files back and hides it.' : '' ) + GuardNgin_Ignored::exact( $job->data['sums'] ) + ( $bad ? array( 'seen' => GuardNgin_Again::seen( $job->data['seen'] ) ) : array() ) );
		// Never in silence: nobody compares the files of the known ones either.
		$known = $job->data['known'] ? 'There is also no official list for ' . $t::known( $job->data['known'] ) . ', so changes in their files are not seen here.' : '';
		if ( $none ) {
			$out[] = $t::item( 'files-plugins-unknown', 'info', 'Plugins that cannot be compared: ' . count( $none ), trim( $t::join( $none, 12 ) . '. Paid plugins, or not on wordpress.org. ' . $known ) ) + array( 'unknown' => 'never' );
		} elseif ( $known ) {
			$out[] = $t::item( 'files-plugins-unknown', 'ok', 'No unknown plugin without an official list', str_replace( 'There is also no', 'There is no', $known ) );
		}
		return $out;
	}

	/**
	 * Folders in the plugins folder that WordPress does not know.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function plugin_folders( $job ) {
		$t       = 'GuardNgin_Tools';
		$all     = GuardNgin_Sight::plugins( $closed );
		$folders = array_flip( array_merge( array_map( 'dirname', array_keys( $all ) ), $closed ) );
		$odd     = array();
		$paths   = array();
		if ( ! $all ) {
			return array(); // Without the list every folder would be odd.
		}
		foreach ( GuardNgin_Sight::glob( WP_PLUGIN_DIR . '/*' ) as $f ) {
			$name = basename( $f );
			$dir  = GuardNgin_Sight::is_dir( $f );
			if ( $dir ? ! isset( $folders[ $name ] ) : ( 'index.php' !== $name && preg_match( self::PHP, $name ) && ! isset( $all[ $name ] ) ) ) {
				$odd[]   = $name . ( $dir && ! GuardNgin_Sight::glob( $f . '/*' ) ? ' (empty)' : '' );
				$paths[] = $f;
			}
		}
		$sum = GuardNgin_Ignored::exact( $odd, $paths, $job );
		if ( null === $sum ) {
			return null;
		}
		return $odd ? array( $t::item( 'files-plugin-folders', 'ask', 'In the plugins folder, but not a plugin: ' . count( $odd ), $t::join( $odd ) . '. WordPress does not list these, so they cannot be deleted under Plugins. Ask the hosting company for a copy and look inside. Only then let them delete it.' ) + $sum ) : array();
	}

	/**
	 * Changed files and extra PHP files of one plugin. The findings and the place are kept in the job.
	 *
	 * @param string        $dir   Folder.
	 * @param array         $files Name => md5 (one or more).
	 * @param GuardNgin_Job $job   Place.
	 * @return bool True when the whole plugin was read.
	 */
	private static function plugin_diff( $dir, $files, $job ) {
		$names = array_keys( $files );
		for ( $max = count( $names ); $job->data['n'] < $max; ) {
			$name = $names[ $job->data['n']++ ];
			$path = $dir . '/' . $name;
			$sums = isset( $files[ $name ]['md5'] ) ? (array) $files[ $name ]['md5'] : array();
			if ( preg_match( '~^(readme|changelog|license)\b~i', basename( $name ) ) ) {
				continue;
			}
			$is = GuardNgin_Sight::sum( $path );
			if ( false === $is ) {
				// A picture that is not there cannot be a hack: some plugins ship without them.
				if ( ! preg_match( '~\.(png|jpe?g|gif|svg|webp|md|txt|map|scss|less|po|pot)$~i', $name ) ) {
					$job->data['diff'][]  = $name . ' (gone)';
					$job->data['paths'][] = $path;
				}
			} elseif ( $is && $sums && ! in_array( $is, $sums, true ) ) {
				$job->data['diff'][]  = $name . ' (changed)';
				$job->data['paths'][] = $path;
			}
			if ( ! GuardNgin_Job::more() ) {
				return false;
			}
		}
		return GuardNgin_Tools::walk(
			$dir,
			static function ( $f ) use ( $job, $files, $dir ) {
				$name = substr( wp_normalize_path( $f->getPathname() ), strlen( wp_normalize_path( $dir ) ) + 1 );
				if ( preg_match( self::PHP, $name ) && ! isset( $files[ $name ] ) && $f->isFile() ) {
					$job->data['diff'][]  = $name . ' (extra)';
					$job->data['paths'][] = $f->getPathname();
				}
			},
			$job->data['at']
		);
	}

	/**
	 * Uploads hold pictures and documents, never programs.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function uploads( $job ) {
		$t          = 'GuardNgin_Tools';
		$job->data += array( 'at' => '', 'php' => array(), 'known' => array(), 'known_n' => 0, 'aios' => 0, 'opens' => array() );
		$top        = wp_normalize_path( wp_get_upload_dir()['basedir'] ) . '/.htaccess';
		$all        = $t::walk(
			wp_get_upload_dir()['basedir'],
			static function ( $f ) use ( $job, $top ) {
				if ( '.htaccess' === $f->getFilename() ) {
					// lane 155: rules that make a program of an image, or open PHP files again.
					$path  = wp_normalize_path( $f->getPathname() );
					$lines = $path !== $top ? GuardNgin_Ownrules::runs( GuardNgin_Sight::text( $path ) ) : array();
					if ( $lines ) {
						$job->data['opens'][ $path ] = implode( ', ', array_slice( $lines, 0, 3 ) );
					}
					return;
				}
				if ( ! preg_match( self::PHP, $f->getFilename() ) || ! $f->isFile() ) {
					return;
				}
				if ( self::tests( $f->getPathname() ) ) {
					return; // lane two-flaws
				}
				$name = GuardNgin_Tools::short( $f->getPathname() );
				if ( ! self::silent( $f->getPathname() ) && ! self::inert( $f->getPathname() ) ) {
					$job->data['php'][] = $f->getPathname();
					return;
				}
				++$job->data['known_n'];
				$job->data['aios'] += strpos( $name, '/aios/' ) ? 1 : 0;
				if ( count( $job->data['known'] ) < 4 ) {
					$job->data['known'][] = $name;
				}
			},
			$job->data['at']
		);
		$sum = $all ? GuardNgin_Ignored::exact( $job->data['php'], $job->data['php'], $job ) : null;
		if ( null === $sum ) {
			return null;
		}
		$opens = self::opens( $job );
		if ( null === $opens ) {
			return null;
		}
		$php   = array_map( array( $t, 'short' ), $job->data['php'] );
		$known = $job->data['known_n'];
		if ( ! $php && $known ) {
			return array_merge( $opens, array( $t::item( 'files-uploads-php', 'ok', 'Only known PHP files in uploads: ' . $known . ( $known === $job->data['aios'] ? ' (All-In-One Security)' : '' ), 'They do nothing when somebody opens them: empty index.php files, or data after a stop. ' . implode( ', ', $job->data['known'] ) . ( $known > 4 ? ' and ' . ( $known - 4 ) . ' more' : '' ) . '.' ) ) );
		}
		return array_merge( $opens, array( $t::item( 'files-uploads-php', $php ? 'ask' : 'ok', $php ? 'PHP files in uploads: ' . count( $php ) : 'No PHP files in uploads', $php ? $t::join( $php ) . '. This can be a hack. Ask the hosting company for a copy, and when each file was made. Only then let them delete it.' : '' ) + $sum + ( $php ? array( 'seen' => GuardNgin_Again::seen( $php ) ) : array() ) ) );
	}

	/**
	 * lane 155. Rules in folders of uploads that let the server run files there.
	 *
	 * @param GuardNgin_Job $job Place, opens = path => lines.
	 * @return array|null Point, or nothing. Null = go on in the next request.
	 */
	private static function opens( $job ) {
		$t   = 'GuardNgin_Tools';
		$all = $job->data['opens'];
		$sum = GuardNgin_Ignored::exact( $all, array_keys( $all ), $job );
		if ( null === $sum || ! $all ) {
			return null === $sum ? null : array();
		}
		$say = array();
		foreach ( $all as $path => $lines ) {
			$say[] = $t::short( $path ) . ' (' . $lines . ')';
		}
		return array( $t::item( 'files-uploads-opened', 'ask', 'Rules in uploads that let files run as programs: ' . count( $all ), $t::join( $say, 5 ) . '. With such a rule a file that looks like an image can be a program. This can be a hack. Ask the hosting company for a copy, and when each file was made. Only then let them delete it.' ) + $sum );
	}

	/**
	 * The rule that stops PHP in uploads.
	 *
	 * @return array|null Null = go on in the next request.
	 */
	public static function uploads_rule() {
		// In the request that updates GuardNgin the class of the version before is still in memory.
		if ( class_exists( 'GuardNgin_Rules', false ) && method_exists( 'GuardNgin_Rules', 'settling' ) && ! GuardNgin_Lock::fresh( GuardNgin_Rules::OPEN ) && GuardNgin_Rules::settling() ) {
			return null;
		}
		$out    = self::php_rule();
		$missed = GuardNgin_Rules::missed();
		if ( $missed ) {
			$out[] = GuardNgin_Tools::item( 'files-parents', 'ask', 'Rules in a folder above uploads do not work for uploads', 'Because uploads has rewrite rules of its own (GuardNgin), the server does not follow these for uploads: ' . GuardNgin_Tools::join( $missed, 5 ) . '. Does uploads need them, such as against hotlinks or for private files? Then use Undo in History for the rules of GuardNgin. Else choose Ignore. GuardNgin changes nothing here by itself.' );
		}
		return $out;
	}

	/**
	 * Is PHP refused in uploads?
	 *
	 * @return array
	 */
	private static function php_rule() {
		$t = 'GuardNgin_Tools';
		if ( GuardNgin_Lock::fresh( GuardNgin_Rules::OPEN ) ) {
			return array( $t::item( 'files-htaccess', 'ask', 'uploads/.htaccess could not be put back after a test', 'GuardNgin keeps the old content and tries again with every check. The disk may be full, or PHP may not write in uploads any more. Ask the hosting company to look at both, then check again. When images do not open, ask them to take the lines between "BEGIN GuardNgin" and "END GuardNgin" out of that file.' ) );
		}
		$works = GuardNgin_Rules::stops_php( $half );
		// Tested on the website: then the text of the file does not matter.
		$file = GuardNgin_Rules::file();
		$text = $works ? '' : GuardNgin_Sight::text( $file );
		$rule = preg_match( '~php~i', $text ) && preg_match( '~denied|deny|\[F~i', $text );
		if ( null === $works && ! $rule && GuardNgin_Sight::dark( $file ) ) {
			return array(); // Neither tested nor read. The runner says so.
		}
		$own   = array();
		$dirs  = GuardNgin_Rules::folders( $own );
		if ( $dirs && in_array( 'php', GuardNgin_Rules::here(), true ) ) {
			return array( $t::item( 'files-uploads-rule', 'ask', 'The rule that stops PHP in uploads also refuses the pictures in some folders', 'The names of these folders end like a PHP file: ' . $t::join( $dirs, 5 ) . '. Use Undo in History for the rule, or ask the hosting company to give the folders another name.' ) );
		}
		// lane 155: a folder with rules of its own does not look at the rule above it. In the request that updates GuardNgin the class of the
		// version before is still in memory.
		$newer = class_exists( 'GuardNgin_Rules', false ) && method_exists( 'GuardNgin_Rules', 'open_folders' );
		$open  = $works && $newer ? GuardNgin_Rules::open_folders( $own, $all ) : array();
		$below = $works && $newer && GuardNgin_Rules::wants_below( $open );
		if ( ( $works && ! $below && ! $open ) || ( null === $works && $rule ) ) {
			$say = 'Tested on the website' . ( ! empty( $all ) ? ', and where a folder has rules of its own' : '' ) . '.';
			return array( $t::item( 'files-uploads-rule', 'ok', 'Uploads has a rule that stops PHP', $works ? $say : 'The rule is there. It could not be tested on the website.' ) + ( $works ? array() : array( 'unknown' => 'try' ) ) );
		}
		if ( $open && ! $below ) {
			return array( array( 'rule' => implode( "\n", GuardNgin_Rules::BELOW ) ) + $t::item( 'files-uploads-rule', 'ask', 'Uploads has a rule that stops PHP, but not in folders with rules of their own: ' . count( $open ), $t::join( $open, 5 ) . '. Each of them has a .htaccess of its own, so the server does not look at the rule above it there. ' . ( GuardNgin_Rules::blocked() ? GuardNgin_Rules::blocked() . ' ' : 'GuardNgin tried it with .htaccess, and this server does not follow that. ' ) . 'Ask the hosting company for a rule that no PHP file can run in wp-content/uploads and in every folder of it.' ) );
		}
		if ( $half && GuardNgin_Rules::is_older() ) {
			return array( array( 'rule' => implode( "\n", GuardNgin_Rules::PHP ) ) + $t::item( 'files-uploads-rule', 'ask', 'The rule that stops PHP in uploads misses addresses such as x.php/a', 'It was written by hand, so GuardNgin does not change it. Ask the hosting company to put the line below in the place of the RewriteRule for php in uploads/.htaccess.' ) );
		}
		$title = $half ? 'Uploads has a rule that stops PHP, but it misses addresses such as x.php/a' : ( $rule ? 'Uploads has a rule that stops PHP, but the server does not follow it' : 'Uploads has no rule that stops PHP' );
		// lane 155: with $below and no open folder nothing is wrong now, and the rule only gets stronger.
		$title = $below ? ( $open ? 'Uploads has a rule that stops PHP, but it does not count in a folder with rules of its own' : 'The rule that stops PHP in uploads can be stronger' ) : $title;
		$no    = GuardNgin_Rules::blocked();
		if ( ! $no && 'server' !== GuardNgin_Rules::why_not( 'php' ) ) {
			$lost = GuardNgin_Rules::here() ? array() : GuardNgin_Parents::lost();
			$many = 'Uploads has too many folders to look at all of them. When the name of one ends in .php, the images in it will be refused.';
			$ask  = $dirs ? 'Everything in these folders will be refused, images too: ' . $t::join( $dirs, 5 ) . '. ' : ( null === $dirs ? $many . ' ' : '' );
			$ask .= $lost ? GuardNgin_Parents::CONFIRM : ( $ask ? 'Go on?' : '' );
			// By itself only when there is no question for a person, and nobody took the rule out.
			$out  = 'undone' === GuardNgin_Rules::why_not( 'php' );
			$auto = ! $ask && ! $out;
			return array(
				( $ask ? array( 'confirm' => $ask ) : array() ) +
				$t::item( 'files-uploads-rule', $auto ? 'fix' : 'ask', $title, ( $below ? 'The server does not look at a rule above a folder that has a .htaccess of its own' . ( $open ? ', such as ' . $t::join( $open, 5 ) : '' ) . '. ' : '' ) . ( $below && ! $open ? 'GuardNgin found no open folder, but one that gets such a file later would be open. ' : 'A PHP file that somebody gets into uploads could run. ' ) . ( $out ? 'Somebody took the rule of GuardNgin out with Undo, so it does not come back by itself. ' : '' ) . ( $auto ? 'GuardNgin' : 'The button' ) . ' writes the rule in uploads/.htaccess' . ( $below && $open ? ', or in the .htaccess of the folder itself' : '' ) . ', tests it on the website, and takes it out again when it does not work.' . ( $lost ? ' ' . GuardNgin_Parents::warning( $lost ) : '' ) . ( $dirs ? ' Read this first: uploads has folders with a name that ends like a PHP file: ' . $t::join( $dirs, 5 ) . '. The rule would refuse the images in them too.' : ( null === $dirs ? ' ' . $many : '' ) ), 'uploads-no-php' ),
			);
		}
		$rule = array( 'rule' => implode( "\n", GuardNgin_Rules::lines( array( 'php' ) ) ) );
		return array( $rule + $t::item( 'files-uploads-rule', 'ask', $title, ( $no ? $no . ' ' : 'GuardNgin tried it with .htaccess, and this server does not follow that. ' ) . 'Ask the hosting company for a rule that no PHP file can run in wp-content/uploads, and to test it with a real PHP file.' ) );
	}

	/**
	 * Is PHP refused in the folders of a cache, such as wp-content/cache?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null Null = go on in the next request.
	 */
	public static function cache_rule( $job ) {
		if ( ! GuardNgin_Cache_Rule::look( $job ) ) {
			return null;
		}
		$t     = 'GuardNgin_Tools';
		$k     = GuardNgin_Cache_Rule::known();
		$sum   = GuardNgin_Ignored::exact( array_merge( $k['php'], $k['rest'] ), GuardNgin_Cache_Rule::paths( $k['php'] ), $job );
		if ( null === $sum ) {
			return null;
		}
		$out   = $k['php'] ? array( $t::item( 'files-cache-php', 'ask', 'PHP files in the cache folders that nobody knows: ' . count( $k['php'] ), $t::join( $k['php'], 5 ) . '. A cache holds saved pages, CSS and images, so this can be a hack. Ask the hosting company for a copy, and when each file was made. Only then let them delete it.' ) + $sum + array( 'seen' => GuardNgin_Again::seen( $k['php'] ) ) ) : array();
		if ( $k['tpl'] ) {
			$out[] = $t::item( 'files-cache-templates', 'info', 'Template files in the folder for saved pages: ' . array_sum( array_column( $k['tpl'], 1 ) ), 'They look like files of Smarty, Twig or Blade. GuardNgin cannot prove it. They are in ' . $t::join( array_keys( $k['tpl'] ), 5 ) . '. Usually a theme or a plugin makes them, and only that one opens them.' );
		}
		$title = 'PHP files can open in the cache folders';
		$todo  = array_values( array_diff( $k['open'], array_keys( $k['no'] ) ) );
		if ( $todo ) {
			$why   = array_merge( $k['doubt'], $k['php'] ? array( 'There are PHP files that nobody knows.' ) : array() );
			$out[] = ( $why ? array( 'confirm' => implode( ' ', $why ) . ' When a plugin needs PHP files there, parts of the pages can miss their look. Refuse them all the same?' ) : array() ) +
				$t::item( 'files-cache-rule', $why ? 'ask' : 'fix', $title, 'A PHP file that somebody gets into ' . GuardNgin_Cache_Rule::names( $todo ) . ' could run. ' . ( $why ? 'The button' : 'GuardNgin' ) . ' writes a rule in the .htaccess of the folder, tests it on the website, and takes it out again when it does not work. Saved pages and all other files open as before.' . ( $why ? ' Read this first: ' . implode( ' ', $why ) : '' ), 'cache-no-php' );
		} elseif ( $k['no'] ) {
			$out[] = array( 'rule' => implode( "\n", GuardNgin_Cache_Rule::LINES ) ) + $t::item( 'files-cache-rule', 'ask', $title, implode( ' ', array_unique( $k['no'] ) ) . ' Ask the hosting company for a rule that no PHP file can run in ' . GuardNgin_Cache_Rule::names( array_keys( $k['no'] ) ) . ', and to test it with a real PHP file.' );
		} elseif ( $k['dark'] ) {
			$out[] = $t::item( 'files-cache-rule', 'info', 'It is not known whether PHP files open in the cache folders', 'The website gave no clear answer to a test file in ' . GuardNgin_Cache_Rule::names( $k['dark'] ) . '. GuardNgin asks again next time.' ) + array( 'unknown' => 'try' );
		} elseif ( $k['shut'] ) {
			$out[] = $k['but'] ? $t::item( 'files-cache-rule', 'info', 'PHP files are refused in the cache folders, but not in every folder in them', implode( ' ', $k['doubt'] ) . ' Autoptimize needs that. If you do not use it, show this folder to the hosting company.' ) : $t::item( 'files-cache-rule', 'ok', 'PHP files are refused in the cache folders', GuardNgin_Cache_Rule::names( $k['shut'] ) . '. Tested on the website.' . ( $k['doubt'] ? ' ' . implode( ' ', $k['doubt'] ) . ' When a page misses its look, use Undo in History.' : '' ) );
		}
		return $out;
	}

	/**
	 * A data file that stops before it does anything, such as the settings of the firewall of All-In-One Security.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function inert( $path ) {
		// lane security-switch: Sucuri keeps its settings and its list of logins in uploads, in files that begin with exit(0). Before that only lines
		// that begin with //, and none of them may end PHP, because what stands after that would run.
		return 1 === preg_match( '~\A<\?php\s+(?:__halt_compiler\(\)|(?://(?:(?!\?>)[^\r\n])*+[\r\n]\s*+)*+exit(?:\(0?\))?)\s*;~', GuardNgin_Sight::text( $path, 500 ) );
	}

	/**
	 * lane two-flaws: a file of GuardNgin's own test in uploads, from a request that was killed. Place and whole content count, not the name.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function tests( $path ) {
		// In the request that updates GuardNgin the class of the version before is still in memory.
		return class_exists( 'GuardNgin_Below', false ) && is_callable( array( 'GuardNgin_Below', 'is_own' ) ) && GuardNgin_Below::is_own( $path );
	}

	/**
	 * The usual empty index.php.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	public static function silent( $path ) {
		if ( 'index.php' !== basename( $path ) || GuardNgin_Sight::ask( 'filesize', $path ) > 300 ) {
			return false;
		}
		// lane loader: from the start to the end, so that no code hides behind the end of a comment.
		$gap  = '(?:\s++|(?://|#(?!\[))(?:(?!\?>)[^\n\r])*+|/\*.*?\*/)*+';
		$stop = '(?:exit|die)(?:\(\))?';
		// join 1517: header() has no variable in it but the protocol of the server, because a variable can call something.
		$does = $stop . '\s*;?|defined\(\s*[\'"]ABSPATH[\'"]\s*\)\s*(?:\|\||or)\s*' . $stop . '\s*;|header\((?![^)]*(?:include|require|__))(?!(?:\$_SERVER\[\s*(?:\'SERVER_PROTOCOL\'|"SERVER_PROTOCOL")\s*\]|[^)$])*+\$)(?=(?:[^\'"()]|\'[^\'$\\\\]*+\'|"[^"$\\\\]*+")*+\))[^`(){};]{0,60}40[34][^`(){};]{0,20}\)\s*;?\s*(?:' . $stop . '\s*;?)?';
		return 1 === preg_match( '~\A\s*+(?:<\?php(?=\s|/|\z)' . $gap . '(?:(?:' . $does . ')' . $gap . ')?(?:\?>\s*+)?)?\z~is', GuardNgin_Sight::text( $path ) );
	}

	/**
	 * Is this a small file that proves to a service that the domain is ours? The name alone proves nothing: such a file is short
	 * and has no code in it, and the one of Google names itself.
	 *
	 * @param string $name Name in the public folder.
	 * @return string Whose. Empty = it is something else.
	 */
	private static function proof( $name ) {
		$known = array(
			'~^ms\d{6,12}\.txt$~i'                                              => 'Microsoft 365',
			'~^google[0-9a-f]{8,}\.html$~i'                                      => 'Google',
			'~^BingSiteAuth\.xml$~i'                                             => 'Bing',
			'~^yandex_[0-9a-f]+\.(?:html|txt)$~i'                                => 'Yandex',
			'~^baidu_verify_[\w-]+\.html$~i'                                     => 'Baidu',
			'~^naver[0-9a-f]{20,}\.html$~i'                                      => 'Naver',
			'~^pinterest-[0-9a-z]+\.html$~i'                                     => 'Pinterest',
			'~^ahrefs_[0-9a-f]+$~i'                                              => 'Ahrefs',
			'~^loaderio-[0-9a-f]+\.(?:html|txt)$~i'                              => 'loader.io',
			'~^apple-developer-merchantid-domain-association(?:\.txt)?$~i'       => 'Apple Pay',
			'~^apple-app-site-association$~i'                                    => 'app of Apple',
			'~^assetlinks\.json$~i'                                              => 'app of Google',
			'~^[0-9a-f]{32}\.txt$~i'                                             => 'IndexNow',
		);
		foreach ( $known as $regex => $whose ) {
			if ( ! preg_match( $regex, $name ) ) {
				continue;
			}
			// The one of Apple Pay is the longest, about 9 KB.
			$text = GuardNgin_Sight::text( ABSPATH . $name, 20001 );
			$self = 'Google' === $whose ? $name : ( 'IndexNow' === $whose ? substr( $name, 0, 32 ) : '' );
			$fine = is_string( $text ) && strlen( $text ) <= 20000 && ! preg_match( '~<\?php|<\?=|<script|<iframe~i', $text ) && ( '' === $self || false !== stripos( $text, $self ) );
			return $fine ? $whose : '';
		}
		return '';
	}

	/**
	 * Old copies that anybody can download.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function open_files( $job ) {
		$t     = 'GuardNgin_Tools';
		$open  = array();
		$shut  = array(); // Apache and LiteSpeed send no file whose name starts with .ht to a visitor.
		$safe  = isset( $_SERVER['SERVER_SOFTWARE'] ) && preg_match( '~apache|litespeed~i', (string) $_SERVER['SERVER_SOFTWARE'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
		$paths = array();
		foreach ( array( ABSPATH, WP_CONTENT_DIR . '/', WP_CONTENT_DIR . '/uploads/' ) as $dir ) {
			foreach ( GuardNgin_Sight::names( $dir ) as $name ) {
				if ( GuardNgin_Sight::is_file( $dir . $name ) && self::is_open_copy( $name ) ) {
					if ( $safe && 0 === strpos( $name, '.ht' ) ) {
						$shut[] = $t::short( $dir . $name );
						continue;
					}
					$open[]  = $t::short( $dir . $name );
					$paths[] = $dir . $name;
				}
			}
		}
		$sum = GuardNgin_Ignored::exact( $open, $paths, $job );
		if ( null === $sum ) {
			return null;
		}
		$known = '~^(\.htaccess(\.guardngin)?|\.htpasswd|\.user\.ini|php\.ini|robots\.txt|favicon\.ico|llms\.txt|ads\.txt|app-ads\.txt|site\.webmanifest|error_log|\.ftpquota|\.litespeed_flag|readme\.html|license\.txt|.*\.php)$~i';
		$other = array();
		$proof = array();
		foreach ( GuardNgin_Sight::names( ABSPATH ) as $name ) {
			$whose = GuardNgin_Sight::is_file( ABSPATH . $name ) ? self::proof( $name ) : '';
			if ( $whose ) {
				$proof[] = $name . ' (' . $whose . ')';
				continue;
			}
			if ( GuardNgin_Sight::is_file( ABSPATH . $name ) && ! preg_match( $known, $name ) && ! self::is_open_copy( $name ) ) {
				$other[] = $name;
			}
		}
		$more = $other ? array( $t::item( 'files-public-other', 'info', 'Other files in the public folder: ' . count( $other ), $t::join( $other ) . '. Often the proof for a service that the domain is yours. Ask the hosting company to delete what is not needed any more.' ) ) : array();
		$proof ? $more[] = $t::item( 'files-public-proof', 'ok', 'Proofs that the domain is yours: ' . count( $proof ), $t::join( $proof ) . '. Keep them: without its file a service can stop to work.' ) : null;
		$shut = $shut ? 'Visitors cannot open these: ' . $t::join( $shut ) . '.' : '';
		return array_merge( $more, array( $t::item( 'files-open-copies', $open ? 'ask' : 'ok', $open ? 'Old copies in the public folder: ' . count( $open ) : 'No old copies that anybody can download', trim( ( $open ? $t::join( $open ) . '. Anybody can download them. Ask the hosting company to send you a copy, and then to delete them on the server. ' : '' ) . $shut ) ) + $sum ) );
	}

	/**
	 * Is this the name of a copy, dump or archive?
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function is_open_copy( $name ) {
		return 1 === preg_match( '~\.(sql|sql\.gz|zip|tar|tgz|gz|rar|7z|bak|bk|old|orig|save|swp)$~i', $name )
			|| 1 === preg_match( '~^wp-config(?!\.php$|-sample\.php$).+~i', $name )
			|| ( 1 === preg_match( '~^\.htaccess.+~', $name ) && '.htaccess' . GuardNgin_Htaccess::BESIDE !== $name )
			|| 1 === preg_match( '~^(phpinfo|info|test|adminer|installer)\.php$~i', $name );
	}

	/**
	 * Files of another user cannot be updated or deleted by WordPress.
	 *
	 * @return array
	 */
	public static function owners() {
		$t  = 'GuardNgin_Tools';
		$me = GuardNgin_Sight::ask( 'fileowner', WP_CONTENT_DIR );
		if ( ! is_int( $me ) ) {
			null === $me || GuardNgin_Sight::closed( WP_CONTENT_DIR );
			return array();
		}
		$odd = array();
		foreach ( array_merge( GuardNgin_Sight::glob( ABSPATH . '*' ), GuardNgin_Sight::glob( WP_CONTENT_DIR . '/*' ), GuardNgin_Sight::glob( WP_CONTENT_DIR . '/*/*' ) ) as $f ) {
			$o = GuardNgin_Sight::ask( 'fileowner', $f );
			if ( false === $o ) {
				GuardNgin_Sight::ask( 'is_link', $f ) || GuardNgin_Sight::closed( $f );
			} elseif ( $o !== $me ) {
				$u     = function_exists( 'posix_getpwuid' ) ? posix_getpwuid( $o ) : false;
				$odd[] = $t::short( $f ) . ' (' . ( $u ? $u['name'] : $o ) . ')';
			}
		}
		return array( $t::item( 'files-owner', $odd ? 'ask' : 'ok', $odd ? 'Files that belong to another user: ' . count( $odd ) : 'No files of another user found', $odd ? $t::join( $odd ) . '. Ask the hosting company to correct the owner.' : 'Looked at: the public folder and the first two levels of wp-content.' ) );
	}

	/**
	 * Which files may others on the server change?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null Null = go on in the next request.
	 */
	public static function rights( $job ) {
		if ( ! is_main_site() || '\\' === DIRECTORY_SEPARATOR ) {
			// In a network all sites have the same files. Windows has other rights.
			return array();
		}
		$k = GuardNgin_Rights::look( $job );
		if ( ! $k ) {
			return null;
		}
		$t     = 'GuardNgin_Tools';
		$all   = $k['many']['all'];
		$group = $k['many']['group'];
		$title = 'Others on the server may change files of this website';
		$found = implode( ' ', array_filter( array( $all ? 'Files and folders that everybody on the server may change: ' . $all . '.' : '', $group ? 'Files and folders that the group of the account may change: ' . $group . '.' : '', $k['names'] ? 'For example: ' . implode( ', ', $k['names'] ) . '.' : '' ) ) );
		$steps = 'folders to 755, files to 644';
		$left  = $k['left'] ? 'Files and folders that everybody may change, but that belong to another user, to a backup or to another website, or that hand on their group to new files: ' . $k['left'] . '. GuardNgin leaves them alone, with everything in them.' : '';
		if ( 'own' !== $k['by'] && ( $all || $k['left'] ) ) {
			return array( $t::item( 'files-rights', 'ask', $title, trim( $found . ' ' . $left ) . ( 'other' === $k['by'] ? ' PHP runs here as another user than the owner of the files. So GuardNgin changes nothing: the website could not save anything any more.' : ' ' . ( GuardNgin_Rights::no_owner() ? GuardNgin_Rights::no_owner() : 'It is not known as which user PHP runs here, so GuardNgin changes nothing.' ) ) . ' Ask the hosting company to let PHP run as the owner of the files, and then to set ' . $steps . '.' ) );
		}
		if ( 'own' !== $k['by'] || ( ! $all && ! $group && ! $left ) ) {
			return array( $t::item( 'files-rights', 'ok', 'Not everybody on the server may change files of this website', 'Files and folders looked at: ' . $k['n'] . '.' . ( $group ? ' The group of the account may change some of them. ' . ( 'other' === $k['by'] ? 'The website needs that here, because PHP runs as another user than the owner of the files.' : 'It is not known whether the website needs that.' ) : '' ) ) );
		}
		if ( ! $all && $group && $k['back'] ) {
			return array( $t::item( 'files-rights', $left ? 'ask' : 'info', $left ? $title : 'The group of the account may change files of this website again', $found . ' GuardNgin took this right away on ' . wp_date( 'Y-m-d', $k['back'] ) . ', and new files have it again, so the server or a plugin gives it to them. On most servers nobody else is in this group. ' . trim( $left . ' Ask the hosting company when you want to be sure.' ) ) );
		}
		if ( ! $all && ! $group ) {
			return array( $t::item( 'files-rights', 'ask', $title, $left . ' For example: ' . implode( ', ', $k['names'] ) . '. Ask the hosting company to look at them, and to set ' . $steps . '.' ) );
		}
		$max  = GuardNgin_Rights::MAX;
		$does = ' GuardNgin takes this right away, tests the website, and writes down the old rights for Undo. The website works as before, because it runs as the owner of the files.';
		// What is too much for one time waits until a person says yes. The rest is done before.
		$few  = ( $all && $all <= $max ) || ( $group && $group <= $max && ! $k['back'] );
		return array(
			( $few ? array() : array( 'confirm' => 'These are many files. Each click changes at most ' . $max . ' of them, and each has its own Undo in History. Go on?' ) ) +
			$t::item( 'files-rights', $few ? 'fix' : 'ask', $title, $found . ' ' . trim( $left . ( $few ? $does : ' That is too much for one time, so the button changes at most ' . $max . ' of them.' . $does . ' Or ask the hosting company to do it in one step: ' . $steps . '.' ) ), 'file-rights' ),
		);
	}
}
