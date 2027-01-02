<?php
/**
 * Are the installed files of a plugin the ones that wordpress.org gave out for this version?
 *
 * WordPress offers an update to every plugin whose folder has the name of a plugin of wordpress.org. That can be a private plugin of
 * somebody else, or a copy that a developer has changed. An update would replace it in silence, so only a person decides about that.
 *
 * Compared at night, kept for some days, and compared again right before each update.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Update_Same
 */
class GuardNgin_Update_Same {

	/** Option: "kind:name" => version (the installed one), how (see look()), what (names of files), others (see compare()), time, said (what a person has read), when. */
	const OPTION = 'guardngin_update_same';

	/** An answer that is older does not count. */
	const OLD = 3 * DAY_IN_SECONDS;

	/** Files that makers change after a version is out. Only papers: a program can have such a name too. */
	const PAPER = '~^(?:readme|changelog|license)\b.*\.(?:txt|md|html)$~iD';

	/** When wordpress.org did not answer, it is asked again after this time. */
	const AGAIN = 12 * HOUR_IN_SECONDS;

	/** Files that somebody can have made here: programs, styles and translations. */
	const OWN = '~\.(?:php\d?|phtml|phar|js|css|po|mo)$~i';

	/** Files that WordPress, the server or a computer leaves in a folder. Nobody misses them. // join 1.7.0 */
	const DUST = '~^(?:error_log|debug\.log|\.DS_Store|Thumbs\.db|desktop\.ini)$~iD';

	/** Why a person has to decide. */
	const WHY = array(
		'changed'  => 'this plugin was changed, or it is not the one of wordpress.org. An update would delete the changes',
		'unlisted' => 'wordpress.org has no list of the files of this version, so GuardNgin cannot see whether somebody changed them. An update would delete such changes',
		'closed'   => 'PHP cannot read all of its files, so GuardNgin cannot see whether somebody changed them. An update would delete such changes',
		'theme'    => 'wordpress.org has no lists of the files of themes, so GuardNgin cannot see whether somebody changed this one. An update would delete such changes',
	);

	/** wordpress.org did not answer. */
	const SILENT = 'wordpress.org did not answer, so GuardNgin cannot see whether somebody changed the files of this plugin. An update would delete such changes';

	/**
	 * Compare now, and keep the result.
	 *
	 * @param string $name File of the plugin.
	 * @param array  $x    From GuardNgin_Update::offer(): slug, from, path.
	 * @return array how: same, changed, unlisted, closed, or empty (wordpress.org did not answer). what: names of files. others: see compare().
	 */
	public static function look( $name, $x ) {
		$time = time(); // Before it reads the files: one of them can change meanwhile, see again().
		$r    = self::compare( $x['slug'], $x['from'], $x['path'] );
		$all  = self::all();
		$key  = 'plugin:' . $name;
		$said = isset( $all[ $key ]['said'], $all[ $key ]['version'] ) && $all[ $key ]['version'] === $x['from'] ? array_intersect_key( $all[ $key ], array( 'said' => 1, 'when' => 1 ) ) : array();

		$all[ $key ] = $r + array( 'version' => $x['from'], 'time' => $time ) + $said;
		foreach ( $all as $k => $one ) {
			if ( ! isset( $one['time'] ) || $one['time'] < time() - 30 * DAY_IN_SECONDS ) {
				unset( $all[ $k ] );
			}
		}
		update_option( self::OPTION, $all, false );
		return $r;
	}

	/**
	 * See look().
	 *
	 * @param string $slug    Name on wordpress.org.
	 * @param string $version Installed version.
	 * @param string $dir     Folder.
	 * @return array how, what, and others (join 1.7.0) = names of files that do not belong to the plugin and are no programs, such as a note.
	 *               An update deletes them too.
	 */
	private static function compare( $slug, $version, $dir ) {
		$say  = static function ( $how, $what = '' ) {
			return array( 'how' => $how, 'what' => $what );
		};
		$r    = wp_safe_remote_get( GuardNgin_Update_Plan::HOME . 'plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $version ) . '.json', array( 'timeout' => 8, 'user-agent' => GuardNgin_Holes::AGENT ) );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( 404 === $code ) {
			return $say( 'unlisted' );
		}
		$json = 200 === $code ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		if ( empty( $json['files'] ) || ! is_array( $json['files'] ) ) {
			return $say( '' ); // Only "not found" means that there is no list.
		}
		$files = GuardNgin_Pack::files( $dir );
		if ( ! $files ) {
			return $say( 'closed' );
		}
		$bad    = array();
		$others = array();
		foreach ( $files as $file => $size ) {
			if ( $size < 0 ) {
				continue; // A folder.
			}
			if ( ! isset( $json['files'][ $file ] ) ) {
				if ( preg_match( self::OWN, $file ) ) {
					$bad[] = $file;
				} elseif ( ! preg_match( self::DUST, basename( $file ) ) ) {
					$others[] = $file;
				}
				continue;
			}
			$sums = isset( $json['files'][ $file ]['md5'] ) ? (array) $json['files'][ $file ]['md5'] : array();
			if ( $sums && ! preg_match( self::PAPER, basename( $file ) ) && ! in_array( md5_file( $dir . '/' . $file ), $sums, true ) ) {
				$bad[] = $file;
			}
		}
		foreach ( array_keys( array_diff_key( $json['files'], $files ) ) as $file ) {
			// Pictures and papers are missing in some packages. A program that is missing says that this is another plugin.
			preg_match( '~\.(?:php|js|css)$~i', $file ) && $bad[] = $file;
		}
		return ( $bad ? $say( 'changed', GuardNgin_Tools::join( $bad, 3 ) ) : $say( 'same' ) ) + array( 'others' => $others ? GuardNgin_Tools::join( $others, 3 ) : '' );
	}

	/**
	 * What is kept.
	 *
	 * @return array
	 */
	private static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * The result for the version that is installed now.
	 *
	 * @param string $name    File of the plugin.
	 * @param string $version Installed version.
	 * @param int    $age     Not older than this.
	 * @return array|null how, what, time. Null = nobody has compared it.
	 */
	public static function kept( $name, $version, $age = self::OLD ) {
		$all = self::all();
		$x   = isset( $all[ 'plugin:' . $name ] ) ? $all[ 'plugin:' . $name ] : array();
		return isset( $x['how'], $x['what'], $x['version'], $x['time'] ) && $x['version'] === $version && $x['time'] > time() - $age ? $x : null;
	}

	/**
	 * Did a person read this in the last hour? Then the next click does it.
	 *
	 * @param string $name File of the plugin.
	 * @param string $why  The reason that the person got to read, from sign().
	 * @return bool False = not yet. It is written down now.
	 */
	public static function said( $name, $why ) {
		$all = self::all();
		$key = 'plugin:' . $name;
		if ( isset( $all[ $key ]['said'], $all[ $key ]['when'] ) && $all[ $key ]['said'] === $why && $all[ $key ]['when'] > time() - HOUR_IN_SECONDS ) {
			return true;
		}
		if ( isset( $all[ $key ] ) ) {
			$all[ $key ] = array( 'said' => $why, 'when' => time() ) + $all[ $key ];
			update_option( self::OPTION, $all, false );
		}
		return false;
	}

	/**
	 * The reason with the names of the files.
	 *
	 * @param string $how  See look().
	 * @param string $what Names.
	 * @return string End of a sentence. Empty = all is well.
	 */
	public static function why( $how, $what = '' ) {
		if ( 'same' === $how ) {
			return '';
		}
		return ( isset( self::WHY[ $how ] ) ? self::WHY[ $how ] : self::SILENT ) . ( '' === $what ? '' : ': ' . $what );
	}

	/**
	 * Other files in the folder go with an update too. // join 1.7.0
	 *
	 * @param string $others From compare().
	 * @return string End of a sentence. Empty = there are none, or nobody knows.
	 */
	public static function others( $others ) {
		return '' === $others ? '' : 'other files in its folder go too: ' . $others;
	}

	/**
	 * Everything that an update deletes, for a person who decides: the changes, and the other files. // join 1.7.0
	 *
	 * @param string $how    See look().
	 * @param string $what   Names of changed files.
	 * @param string $others From compare().
	 * @return string End of a sentence. Empty = nothing.
	 */
	public static function full( $how, $what, $others ) {
		$why = self::why( $how, $what );
		if ( '' === $why ) {
			return self::others( $others );
		}
		$others = 'changed' === $how ? self::others( $others ) : 'other files in its folder go too'; // Without the list of wordpress.org nobody knows whether there are any.
		return $why . ( '' === $others ? '' : '. ' . ucfirst( $others ) );
	}

	/**
	 * What a person has to know before the click, without the names of the other files: a plugin can write a new one every minute, and
	 * then the question would never be answered. // join 1.7.0
	 *
	 * @param string $how    See look().
	 * @param string $what   Names of changed files.
	 * @param string $others From compare().
	 * @return string
	 */
	public static function sign( $how, $what, $others ) {
		return self::why( $how, $what ) . ( '' === $others ? '' : '|others' );
	}

	/**
	 * A short sign for a reason. The button carries the one that its question has said.
	 *
	 * @param string $why From sign().
	 * @return string
	 */
	public static function mark( $why ) {
		return substr( md5( $why ), 0, 8 );
	}

	/**
	 * Somebody can have repaired a plugin that was changed. Compare it again when something in its folder is newer than the answer.
	 *
	 * @param int $age Only when the answer is older than so many seconds. Some plugins write into their own folder all the time.
	 * @return bool Was there one?
	 */
	public static function again( $age = 0 ) {
		$did = false;
		foreach ( self::all() as $key => $x ) {
			if ( ! isset( $x['how'], $x['version'], $x['time'] ) || ! in_array( $x['how'], array( 'changed', 'closed' ), true ) || $x['time'] > time() - $age ) {
				continue;
			}
			$name  = substr( $key, strlen( 'plugin:' ) );
			$offer = GuardNgin_Update::offer( 'plugin', $name );
			if ( ! $offer || '' === $offer['slug'] || $offer['from'] !== $x['version'] || self::newest( $offer['path'] ) < $x['time'] ) {
				continue;
			}
			self::look( $name, $offer );
			$did = true;
			if ( ! GuardNgin_Job::more() ) {
				break;
			}
		}
		return $did;
	}

	/**
	 * When was something in this folder changed the last time? The second time of a file counts too: a program that unpacks gives a file the
	 * date of the package, but nobody can choose that one.
	 *
	 * @param string $dir Folder.
	 * @return int 0 = nobody can say.
	 */
	private static function newest( $dir ) {
		$files = GuardNgin_Sight::can( 'scandir', 'is_link', 'filesize', 'filemtime', 'filectime' ) ? GuardNgin_Pack::files( $dir ) : null;
		$time  = 0;
		foreach ( null === $files ? array() : array_merge( array( '' ), array_keys( $files ) ) as $name ) {
			$time = max( $time, (int) @filemtime( $dir . '/' . $name ), (int) @filectime( $dir . '/' . $name ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- it can be gone in this moment.
		}
		return $time;
	}

	/**
	 * Compare the plugins that wait only for this, and the ones that somebody can have repaired. For the night.
	 *
	 * @return bool Was there one? Then the plan is another one now.
	 */
	public static function round() {
		$on  = GuardNgin_Update_Plan::is_on() || GuardNgin_Update_Holes::at_work(); // lane 157.
		$did = $on && self::again( HOUR_IN_SECONDS );
		foreach ( $on ? GuardNgin_Update_Plan::all() : array() as $x ) {
			if ( 'wait' !== $x['how'] || 'unasked' !== $x['source'] || ( ! $x['hole'] && ! GuardNgin_Update_Plan::is_on() ) || self::kept( $x['name'], $x['from'], self::AGAIN ) ) {
				continue;
			}
			$offer = GuardNgin_Update::offer( 'plugin', $x['name'] );
			if ( ! $offer || '' === $offer['slug'] ) {
				continue;
			}
			self::look( $x['name'], $offer );
			$did = true;
			if ( ! GuardNgin_Job::more() ) {
				break;
			}
		}
		return $did;
	}
}
