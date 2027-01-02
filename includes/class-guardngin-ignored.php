<?php
/**
 * Points that a person ignores: what the person saw at that moment, and when ignoring ends.
 *
 * Which points these are stands in the settings (GuardNgin_Settings::get( 'ignored' )), as before. Here is one row for each of
 * them, and the one place that decides: a point that is not the same any more is shown again. That is decided when a check has
 * something new, before that is saved. So when PHP is killed in between, a point is shown again, and never hidden by mistake.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-lock.php';

/**
 * Class GuardNgin_Ignored
 */
class GuardNgin_Ignored {

	/**
	 * Option: id => row. time: when a person ignored it, null = with an older version. module: who looks for it. kind: see kind().
	 * words, count, sum, plain: what was seen, see row(). For a point that is here again: back = since when, why.
	 */
	const OPTION = 'guardngin_ignored';

	/** So long the page says why a point is here again. */
	const DAYS = 30;

	/** Files up to this size are read completely. Of a larger one: three pieces of so many bytes, the size and the times. */
	const BYTES = 20971520;
	const PIECE = 65536;

	/** So many files are read for one point. Of all others the size and the times count, that is much faster. */
	const FILES = 20000;

	/** Why a point is here again. */
	const WHY = array(
		'changed' => 'Somebody ignored this before. It has changed since then, so it is here again.',
		'old'     => 'Somebody ignored this before, but nobody knows what it looked like then. So it is here again: please look at it once more.',
	);

	/** The same for History. */
	const NEWS = array(
		'changed' => 'A point that was ignored is here again, because it has changed',
		'old'     => 'A point that was ignored is here again, because nobody knows what was seen then',
		'gone'    => 'A warning that was ignored is gone',
	);

	/**
	 * The rows as they are in the database now.
	 *
	 * @return array
	 */
	private static function rows() {
		$all = GuardNgin_Lock::fresh( self::OPTION, array() );
		return array_filter( is_array( $all ) ? $all : array(), 'is_array' );
	}

	/**
	 * Save them, without what the page does not need to say any more.
	 *
	 * @param array $rows Rows.
	 */
	private static function save( $rows ) {
		foreach ( $rows as $id => $row ) {
			if ( isset( $row['back'] ) && $row['back'] < time() - self::DAYS * DAY_IN_SECONDS ) {
				unset( $rows[ $id ] );
			}
		}
		update_option( self::OPTION, $rows, false );
	}

	/**
	 * The ids that a person ignores, as they are in the database now.
	 *
	 * @return array
	 */
	private static function ids() {
		GuardNgin_Lock::fresh( GuardNgin_Settings::OPTION );
		return GuardNgin_Results::ignored();
	}

	/**
	 * Is this something that a person can ignore: a warning, or an idea for the client?
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	private static function is_open( $i ) {
		return in_array( $i['status'], array( 'fix', 'ask', 'tip' ), true );
	}

	/**
	 * How bad is this point now? The same rule as on the dashboard (GuardNgin_Board::is_urgent).
	 *
	 * @param array $i Item.
	 * @return string sign = sign of a break-in, now = needs somebody now, empty = it can wait.
	 */
	public static function kind( $i ) {
		if ( ! in_array( $i['status'], array( 'fix', 'ask' ), true ) ) {
			return '';
		}
		if ( GuardNgin_Results::is_sign( $i ) ) {
			return 'sign';
		}
		$say = GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] );
		return $say['sign'] || $say['now'] || GuardNgin_Runner::urgent( $i ) ? 'now' : '';
	}

	/**
	 * The number of files, people and so on in a title: "PHP files in uploads: 3". Not a date, a size or a version.
	 *
	 * @param string $title Title.
	 * @return int|null Null = there is none.
	 */
	public static function count( $title ) {
		return preg_match( '~(?:^|: )(\d+)(?![\d.:-])(?! [KMG]?B\b)~', $title, $m ) ? (int) $m[1] : null;
	}

	/**
	 * A sum of what a check has found: of everything, also of what the text leaves out ("and 5 more"), and of what is behind it. Every
	 * sign of a break-in needs it, or something new stays hidden after "Ignore". tests/test-signs.php goes through all of them.
	 *
	 * @param array              $list  What was found, text or name => anything. Also what the text does not say, such as the sum of a
	 *                                  page. The order does not count.
	 * @param array              $files Full paths of the files and folders behind it. Never a name with a remark: "x (1).php" is a name.
	 * @param GuardNgin_Job|null $job   Keeps the place: a folder, or many files, can take more than one request.
	 * @return array|null sum, for the item. Empty when nothing was found. Null = there is more to read, only with $job.
	 */
	public static function exact( $list, $files = array(), $job = null ) {
		if ( ! $list ) {
			return array();
		}
		$read = self::read( $files, $job );
		if ( null === $read ) {
			return null;
		}
		$all = array();
		foreach ( $list as $key => $one ) {
			$all[] = serialize( array( is_int( $key ) ? '' : $key, $one ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- never read again.
		}
		sort( $all, SORT_STRING );
		return array( 'sum' => md5( implode( "\n", $all ) . "\n" . $read ) );
	}

	/**
	 * Read files and folders, everything below a folder too: names and contents. Links to other folders are not followed. That something
	 * cannot be read is no news of this place: the check itself says that.
	 *
	 * @param array              $files Full paths.
	 * @param GuardNgin_Job|null $job   Place. Null = everything now.
	 * @return string|null Sum. Null = there is more to read.
	 */
	private static function read( $files, $job ) {
		require_once __DIR__ . '/class-guardngin-memory.php'; // lane memory: the request of an update has the list of files of the version before.
		$files = array_values( array_unique( array_map( 'wp_normalize_path', $files ) ) );
		sort( $files, SORT_STRING );
		$key = md5( implode( "\n", $files ) );
		// Number of the path, the place in this folder, the sum so far, and how many files that were.
		$at = isset( $job->data['behind'][ $key ] ) ? $job->data['behind'][ $key ] : array( 0, '', '', 0 );
		while ( isset( $files[ $at[0] ] ) ) {
			$done = GuardNgin_Sight::aside(
				static function () use ( $files, &$at ) {
					$path = $files[ $at[0] ];
					$add  = static function ( $name, $path ) use ( &$at ) {
						if ( GuardNgin_Memory::is_ours( $path ) ) {
							return; // lane memory: no news for somebody who has looked at the other files in mu-plugins.
						}
						$at[2] = md5( "$at[2]\n$name\n" . self::content( $path, ++$at[3] <= self::FILES ) );
					};
					if ( '' === $at[1] ) {
						$root = wp_normalize_path( ABSPATH );
						$add( 0 === strpos( $path, $root ) ? substr( $path, strlen( $root ) ) : $path, $path );
					}
					return ! GuardNgin_Sight::ask( 'is_dir', $path ) || GuardNgin_Tools::walk(
						$path,
						static function ( $f ) use ( $path, $add ) {
							$add( substr( wp_normalize_path( $f->getPathname() ), strlen( $path ) ), $f->getPathname() );
						},
						$at[1]
					);
				}
			);
			if ( $done ) {
				$at = array( $at[0] + 1, '', $at[2], $at[3] );
			}
			if ( $job ) {
				$job->data['behind'][ $key ] = $at;
				if ( isset( $files[ $at[0] ] ) && ! GuardNgin_Job::more() ) {
					return null;
				}
			}
		}
		return $at[2];
	}

	/**
	 * What is in a file. Of one that is too large, or that nobody may read, its size and its times count too. Somebody who changes a
	 * file can set its time back (mtime). The server also keeps the time of every change (ctime), and nobody can set that back.
	 *
	 * @param string $path Path.
	 * @param bool   $read Read it. If not, only its size and its times count.
	 * @return string
	 */
	public static function content( $path, $read = true ) {
		$ask  = static function ( $what, ...$more ) use ( $path ) {
			return GuardNgin_Sight::ask( $what, $path, ...$more );
		};
		$link = $ask( 'is_link' ) ? 'link to ' . $ask( 'readlink' ) . ' ' : '';
		$file = $ask( 'is_file' );
		if ( ! $link && $ask( 'is_dir' ) && $ask( 'is_readable' ) && is_array( $ask( 'scandir' ) ) ) {
			return 'folder';
		}
		$size = $file ? $ask( 'filesize' ) : null;
		$sum  = $read && is_int( $size ) && $size <= self::BYTES ? $ask( 'md5_file' ) : null;
		if ( is_string( $sum ) ) {
			return $link . $sum;
		}
		$out = array( $link, $size, $ask( 'filemtime' ), $ask( 'filectime' ) );
		foreach ( $read && is_int( $size ) ? array( 0, intdiv( $size, 2 ), max( 0, $size - self::PIECE ) ) : array() as $from ) {
			$out[] = md5( (string) $ask( 'file_get_contents', false, null, $from, self::PIECE ) );
		}
		return implode( ' ', $out );
	}

	/**
	 * What there is to see in a point.
	 *
	 * @param array    $i      Item.
	 * @param string   $module Module.
	 * @param int|null $time   When a person ignored it.
	 * @return array
	 */
	private static function row( $i, $module, $time = null ) {
		return array(
			'time'   => $time,
			'module' => $module,
			'kind'   => self::kind( $i ),
			'words'  => md5( preg_replace( '~\d+~', '', $i['title'] ) ),
			'count'  => self::count( $i['title'] ),
			'sum'    => isset( $i['sum'] ) ? $i['sum'] : '',
			'plain'  => GuardNgin_Fixes::seen( $i ),
		);
	}

	/**
	 * Is this point still what the person saw?
	 *
	 * A sign of a break-in only when nothing at all is different. Another point can have a date or a number that changes every day:
	 * it is not the same any more when it says something else, when the number is higher, or when it cannot wait any more. A check
	 * that gives a sum of its own (exact()) wants that for its point.
	 *
	 * @param array $was What was seen.
	 * @param array $is  What there is now.
	 * @return bool
	 */
	private static function still( $was, $is ) {
		$both = '' !== $was['sum'] && '' !== $is['sum'];
		if ( $was['words'] !== $is['words'] || ( $both && $was['sum'] !== $is['sum'] ) ) {
			return false;
		}
		if ( 'sign' === $was['kind'] || 'sign' === $is['kind'] ) {
			return $was['kind'] === $is['kind'] && ( $both || $was['plain'] === $is['plain'] );
		}
		return ( 'now' !== $is['kind'] || 'now' === $was['kind'] ) && ( null === $is['count'] || ( null !== $was['count'] && $is['count'] <= $was['count'] ) );
	}

	/**
	 * A module has new points, and they are not saved yet: which ignored ones are here again?
	 *
	 * @param string $module Module.
	 * @param array  $items  All its points as they are saved after this.
	 * @return array Ids that are not ignored any more. What was said about them before does not count.
	 */
	public static function look( $module, $items ) {
		if ( GuardNgin_Site::readonly() || ! GuardNgin_Results::ignored() ) {
			return array();
		}
		$list = self::ids();
		$rows = self::rows();
		$old  = $rows;
		$open = array();
		$ends = array();
		foreach ( $items as $i ) {
			$id = $i['id'];
			if ( ! in_array( $id, $list, true ) || ! self::is_open( $i ) ) {
				continue;
			}
			$open[ $id ] = $i['title'];
			$is          = self::row( $i, $module, isset( $rows[ $id ]['time'] ) ? $rows[ $id ]['time'] : null );
			if ( empty( $rows[ $id ]['words'] ) || ( 'sign' === $is['kind'] && '' === $rows[ $id ]['sum'] && '' !== $is['sum'] ) ) {
				// Ignored with an older version, or while a result of one was on the page. Or on the command line before the check, or somebody
				// wrote it into the database.
				if ( 'sign' === $is['kind'] ) {
					$ends[ $id ] = 'old';
				} else {
					$rows[ $id ] = $is;
				}
			} elseif ( ! self::still( $rows[ $id ], $is ) ) {
				$ends[ $id ] = 'changed';
			} elseif ( '' === $rows[ $id ]['sum'] ) {
				$rows[ $id ]['sum'] = $is['sum'];
			}
		}
		foreach ( $rows as $id => $row ) {
			// A sign stays in the results until a check has an answer, see GuardNgin_Runner::gaps(). So this one is really gone.
			if ( isset( $row['kind'] ) && in_array( (string) $id, $list, true ) && ! isset( $open[ $id ] ) && $module === $row['module'] && 'sign' === $row['kind'] ) {
				$ends[ $id ] = 'gone';
			}
		}
		if ( $ends ) {
			GuardNgin_Settings::save( array( 'ignored' => array_values( array_diff( $list, array_map( 'strval', array_keys( $ends ) ) ) ) ) );
		}
		$was = array_column( isset( GuardNgin_Results::results()[ $module ]['items'] ) ? GuardNgin_Results::results()[ $module ]['items'] : array(), 'title', 'id' ); // lane 156
		foreach ( $ends as $id => $why ) {
			unset( $rows[ $id ] );
			if ( 'gone' !== $why ) {
				$rows[ $id ] = array( 'back' => time(), 'why' => $why );
			}
			$name = 'gone' === $why ? 'ignored-gone' : 'ignored-back';
			GuardNgin_Events::add( 'guard', $name, 'info', self::NEWS[ $why ], array( 'what' => isset( $open[ $id ] ) ? $open[ $id ] : ( isset( $was[ $id ] ) ? $was[ $id ] : '' ) ) );
		}
		if ( $rows !== $old ) {
			self::save( $rows );
		}
		return array_map( 'strval', array_keys( array_diff( $ends, array( 'gone' ) ) ) );
	}

	/**
	 * New ids in the list: write down what there is to see now. Before the list itself is saved, so that a request that is killed
	 * leaves nothing that is ignored without that.
	 *
	 * @param array $ids Ids.
	 */
	public static function add( $ids ) {
		if ( ! $ids ) {
			return;
		}
		guardngin_load_checks();
		$rows = self::rows();
		$now  = self::now();
		foreach ( $ids as $id ) {
			$rows[ $id ] = isset( $now[ $id ] ) ? self::row( $now[ $id ], $now[ $id ]['module'], time() ) : array( 'time' => time(), 'module' => '', 'kind' => '', 'words' => '', 'count' => null, 'sum' => '', 'plain' => '' );
		}
		self::save( $rows );
	}

	/**
	 * Ids that are not in the list any more.
	 *
	 * @param array $ids Ids.
	 */
	public static function drop( $ids ) {
		if ( $ids ) {
			self::save( array_diff_key( self::rows(), array_flip( $ids ) ) );
		}
	}

	/**
	 * The open points as they are saved now.
	 *
	 * @return array Id => item, with its module.
	 */
	private static function now() {
		$out = array();
		foreach ( GuardNgin_Results::whole( get_option( GuardNgin_Results::RESULTS, array() ) ) as $module => $r ) {
			foreach ( isset( $r['items'] ) ? $r['items'] : array() as $i ) {
				if ( self::is_open( $i ) || GuardNgin_Runner::is_stuck( $i ) ) {
					$out[ $i['id'] ] = array( 'module' => (string) $module ) + $i;
				}
			}
		}
		return $out;
	}

	/**
	 * What a person sees of a point, for the button: only this is ignored.
	 *
	 * @param array $i Item.
	 * @return string
	 */
	public static function shown( $i ) {
		return md5( GuardNgin_Fixes::seen( $i ) . '|' . ( isset( $i['sum'] ) ? $i['sum'] : '' ) );
	}

	/**
	 * A click on "Ignore" or on "Look at this again". The caller has the lock.
	 *
	 * @param string $module Module.
	 * @param string $id     Id of the point.
	 * @param string $shown  From shown(). When the point is another one since then, nothing happens.
	 * @param string $to     ignore or look. So the same click twice does the same.
	 * @return array ok, message.
	 */
	public static function press( $module, $id, $shown, $to ) {
		if ( GuardNgin_Site::readonly() || ! GuardNgin_Settings::may_change() ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$list = self::ids();
		$is   = in_array( $id, $list, true );
		if ( 'look' === $to ) {
			$is && GuardNgin_Settings::save( array( 'ignored' => array_values( array_diff( $list, array( $id ) ) ) ) );
			return array( 'ok' => true, 'message' => 'GuardNgin shows this point again.' );
		}
		GuardNgin_Lock::fresh( GuardNgin_Results::RESULTS );
		$results = GuardNgin_Results::results();
		foreach ( 'ignore' === $to && isset( $results[ $module ] ) ? $results[ $module ]['items'] : array() as $i ) {
			if ( $i['id'] === $id && ! in_array( $id, GuardNgin_Settings::FIRM, true ) && ( self::is_open( $i ) || GuardNgin_Runner::is_stuck( $i ) ) && hash_equals( self::shown( $i ), $shown ) ) {
				$is || GuardNgin_Settings::save( array( 'ignored' => array_merge( $list, array( $id ) ) ) );
				return array( 'ok' => true, 'message' => 'Ignored. When this point changes, GuardNgin shows it again.' );
			}
		}
		return array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' );
	}

	/**
	 * Why is this point here again?
	 *
	 * @param string $id Point.
	 * @return string A sentence, or empty.
	 */
	public static function why( $id ) {
		$all = get_option( self::OPTION, array() );
		$row = is_array( $all ) && isset( $all[ $id ]['back'], $all[ $id ]['why'] ) ? $all[ $id ] : null;
		return $row && $row['back'] > time() - self::DAYS * DAY_IN_SECONDS && isset( self::WHY[ $row['why'] ] ) ? self::WHY[ $row['why'] ] : '';
	}

	/**
	 * Every point that a person ignores, for the report. Never who that was.
	 *
	 * @return array Rows: id, time (null = not known), count (how many it stands for now, null = nothing to count, or it is not there
	 *               now), module (null = not known).
	 */
	public static function report() {
		$rows = self::rows();
		$now  = self::now();
		$out  = array();
		foreach ( GuardNgin_Results::ignored() as $id ) {
			$row   = isset( $rows[ $id ] ) ? $rows[ $id ] : array();
			$out[] = array(
				'id'     => (string) $id,
				'time'   => empty( $row['time'] ) ? null : (int) $row['time'],
				'count'  => isset( $now[ $id ] ) ? self::count( $now[ $id ]['title'] ) : null,
				'module' => isset( $now[ $id ] ) ? $now[ $id ]['module'] : ( empty( $row['module'] ) ? null : $row['module'] ),
			);
		}
		return $out;
	}
}
