<?php
/**
 * A page asks for an image that is not there, and the same image is there under the name without the number that WordPress adds:
 * name-1-1024x612.jpg is missing, name-1024x612.jpg is here.
 *
 * GuardNgin only offers it. It changes what a page shows, and only a person can see whether it is the right image. After a click the image gets a
 * copy under the missing name. A copy and not a change of the page: the page stays as it is, whatever it was built with, every page that asks for this
 * name has the image again, and Undo only deletes the copy.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Found_Image
 */
class GuardNgin_Found_Image {

	const FIX = 'image-use';

	/** Folder, name, number that WordPress adds, width, height, kind. */
	const NAME = '~^((?:[^/\x00-\x1f\\\\]+/)*)([^/\x00-\x1f\\\\]+)-([1-9]\d?)-([1-9]\d{0,4})x([1-9]\d{0,4})\.(jpe?g|png|gif|webp)$~iD';

	/** So many missing files of one point are looked at. */
	const MOST = 30;

	/** An image that a page shows is never larger. */
	const SIZE = 20 * MB_IN_BYTES;

	/** The copy while it is written. A name that no page asks for. */
	const TEMP = '.guardngin-image-';

	/** Which one the person has seen, from the button. Null = the command line: the one that is offered now. @var string|null */
	public static $seen = null;

	/** Names in a folder, for this request. @var array */
	private static $names = array();

	// ---------------------------------------------------------------- What fits?

	/**
	 * Is exactly one image here that fits this missing one? The name without the number has to be there. When the same name is there with another
	 * number too, nobody can say which one it was.
	 *
	 * @param string $file Path in the uploads folder.
	 * @return string[] Paths in the uploads folder. One = it fits. More = a person has to choose. Empty = nothing fits.
	 */
	public static function fits( $file ) {
		$base = wp_get_upload_dir()['basedir'];
		if ( ! preg_match( self::NAME, $file, $m ) || preg_match( '~(?:^|/)\.~', $file ) || ! self::is_inside( $base . '/' . $m[1] ) || ! GuardNgin_Sight::gone( $base . '/' . $file ) ) {
			return array();
		}
		$plain = "$m[2]-$m[4]x$m[5].$m[6]";
		$dir   = $base . '/' . $m[1];
		if ( ! isset( self::$names[ $dir ] ) ) {
			self::$names[ $dir ] = GuardNgin_Sight::names( $dir );
		}
		if ( ! in_array( $plain, self::$names[ $dir ], true ) || ! self::is_image( $base . '/' . $m[1] . $plain, (int) $m[4], (int) $m[5], $m[6] ) ) {
			return array();
		}
		$more = preg_grep( '~^' . preg_quote( $m[2], '~' ) . '-[1-9]\d?' . preg_quote( "-$m[4]x$m[5].$m[6]", '~' ) . '$~D', self::$names[ $dir ] );
		return preg_filter( '~^~', $m[1], array_merge( array( $plain ), array_values( $more ) ) );
	}

	/**
	 * Is this folder really in the uploads folder? The address of a missing image comes from outside, and a link can lead anywhere.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private static function is_inside( $dir ) {
		$base = GuardNgin_Sight::ask( 'realpath', wp_get_upload_dir()['basedir'] );
		$real = GuardNgin_Sight::ask( 'realpath', $dir );
		return $base && $real && 0 === strpos( trailingslashit( wp_normalize_path( $real ) ), trailingslashit( wp_normalize_path( $base ) ) );
	}

	/**
	 * Is it a real image of this size and kind? The name alone says nothing.
	 *
	 * @param string $path   File.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param string $kind   End of its name.
	 * @return bool
	 */
	private static function is_image( $path, $width, $height, $kind ) {
		if ( ! GuardNgin_Sight::is_file( $path ) || GuardNgin_Sight::ask( 'is_link', $path ) || (int) GuardNgin_Sight::ask( 'filesize', $path ) > self::SIZE ) {
			return false;
		}
		$is    = GuardNgin_Sight::ask( 'getimagesize', $path );
		$kinds = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp' );
		return is_array( $is ) && $width === $is[0] && $height === $is[1] && $kinds[ strtolower( $kind ) ] === $is['mime'];
	}

	// ---------------------------------------------------------------- The points.

	/**
	 * Files of the uploads folder out of addresses of this website.
	 *
	 * @param array $urls Address => where it is asked for, in words.
	 * @return array File => the same words.
	 */
	public static function files( $urls ) {
		$path = wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ) . '/';
		$out  = array();
		foreach ( $urls as $url => $where ) {
			$file = rawurldecode( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
			if ( 0 === strpos( $file, $path ) ) {
				$out[ substr( $file, strlen( $path ) ) ] = $where;
			}
		}
		return $out;
	}

	/**
	 * For a point about missing files: what the step below needs to know. When an image fits every one of them, the point only tells it, because the
	 * point with the button asks for the click.
	 *
	 * @param array $item  Item.
	 * @param array $files File in the uploads folder => where it is asked for, in words.
	 * @param int   $all   So many things are in the point. Not each of them has to be a file.
	 * @return array Item.
	 */
	public static function mark( $item, $files, $all ) {
		self::$names = array();
		$files = array_filter( array_slice( $files, 0, self::MOST, true ), array( __CLASS__, 'fits' ), ARRAY_FILTER_USE_KEY );
		if ( ! $files || 'ask' !== $item['status'] ) {
			return $item;
		}
		$one = array_filter( array_keys( $files ), static function ( $file ) {
			return 1 === count( self::fits( (string) $file ) );
		} );
		if ( count( $one ) === $all ) {
			$item['status'] = 'info';
			$item['detail'] = rtrim( $item['detail'], '. ' ) . '. An image that fits is here: see the point with the button "Use this image".';
		}
		return $item + array( 'lost' => $files );
	}

	/**
	 * Images that are missing and where one that fits is here. The last step of the content: it takes what the steps before it have found.
	 *
	 * One offer at a time. Each needs a look at the image, and the page has one button for one fix.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array Items.
	 */
	public static function images( $job ) {
		$t     = 'GuardNgin_Tools';
		$was   = GuardNgin_Results::results();
		$was   = isset( $was['content']['items'] ) ? $was['content']['items'] : array();
		$steps = array_column( $job->items, 'step' );
		// Only some of the steps ran now: what the others have found is still in the results. Every file is looked at again below.
		$was   = in_array( 'pictures', $steps, true ) ? array() : array_filter( $was, static function ( $i ) use ( $steps ) {
			return ! isset( $i['step'] ) || ! in_array( $i['step'], $steps, true );
		} );
		$files = array();
		foreach ( array_merge( $job->items, $was ) as $i ) {
			$files += isset( $i['lost'] ) && is_array( $i['lost'] ) ? $i['lost'] : array();
		}
		self::$names = array();
		$skip        = GuardNgin_Results::ignored();
		$open        = array();
		$out         = array();
		$many        = array();
		foreach ( $files as $file => $where ) {
			$file = (string) $file;
			$fits = self::fits( $file );
			if ( count( $fits ) > 1 ) {
				$many[] = basename( $file ) . ' (here are ' . implode( ' and ', array_map( 'basename', $fits ) ) . ')';
			} elseif ( $fits ) {
				$key  = substr( md5( $file ), 0, 8 );
				$id   = 'content-image-' . $key;
				$item = $t::item( $id, 'ask', 'An image is missing, and one that fits is here', 'The image ' . basename( $file ) . ' is missing on ' . $where . '. The image ' . basename( $fits[0] ) . ' has the same name without the number, and the same size.', self::FIX )
					+ array( 'offer' => array( 'key' => $key, 'file' => $file, 'from' => $fits[0] ) ) + GuardNgin_Ignored::exact( array( $file, $fits[0] ) );
				in_array( $id, $skip, true ) ? $out[] = $item : $open[] = $item;
			}
		}
		if ( $open ) {
			$n                  = count( $open ) - 1;
			$open[0]['detail'] .= $n ? ' After this one GuardNgin shows ' . ( 1 === $n ? '1 more.' : $n . ' more, one by one.' ) : '';
			$out[]              = $open[0];
		}
		if ( $many ) {
			$out[] = $t::item( 'content-images-many', 'info', 'Missing images for which more than one fits: ' . count( $many ), $t::join( $many, 5 ) . '. GuardNgin cannot know which one it was, so it offers none. Open the page and choose the right image.' );
		}
		return $out;
	}

	/**
	 * Both addresses and the image, for the page of GuardNgin.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	public static function show( $i ) {
		if ( ! isset( $i['offer']['file'], $i['offer']['from'] ) || ! is_string( $i['offer']['file'] ) || ! is_string( $i['offer']['from'] ) ) {
			return '';
		}
		$from = self::url( $i['offer']['from'] );
		return '<div class="gn-offer"><p>Missing: <code>' . esc_html( self::url( $i['offer']['file'] ) ) . '</code></p><p>This one fits: <code>' . esc_html( $from ) . '</code></p><img src="' . esc_url( $from ) . '" alt="The image that fits" loading="lazy"></div>';
	}

	/**
	 * Address of a file in the uploads folder.
	 *
	 * @param string $file Path in it.
	 * @return string
	 */
	private static function url( $file ) {
		return wp_get_upload_dir()['baseurl'] . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) );
	}

	// ---------------------------------------------------------------- The click.

	/**
	 * Give the image a copy under the missing name.
	 *
	 * @return array See GuardNgin_Fixes::apply().
	 */
	public static function take() {
		$seen        = self::$seen;
		self::$seen  = null;
		self::$names = array();
		$offer       = null;
		$all         = GuardNgin_Results::results();
		foreach ( isset( $all['content']['items'] ) ? $all['content']['items'] : array() as $i ) {
			if ( self::FIX === $i['fix'] && isset( $i['offer']['file'] ) && ( null === $seen ? ! in_array( $i['id'], GuardNgin_Results::ignored(), true ) : $seen === $i['offer']['key'] ) ) {
				$offer = $i['offer'];
				break;
			}
		}
		if ( ! $offer ) {
			return self::no( 'GuardNgin does not offer this image any more. Load the page again.' );
		}
		if ( array( $offer['from'] ) !== self::fits( $offer['file'] ) ) {
			return self::no( 'The images in this folder are not as they were at the last check. Press "Check this area", and look again.' );
		}
		$is = self::see( $offer['file'] );
		if ( 'none' !== $is ) {
			return self::no( 'image' === $is ? 'Visitors get an image at this address already.' : 'The website gave no clear answer, so GuardNgin could not test it. Try again later.' );
		}
		$dir  = wp_get_upload_dir()['basedir'] . '/';
		$from = $dir . $offer['from'];
		$sum  = GuardNgin_Sight::ask( 'hash_file', 'sha256', $from );
		if ( ! $sum || ! GuardNgin_Sight::ask( 'is_writable', dirname( $from ) ) ) {
			return self::no( 'PHP may not write in this folder.' );
		}
		$new = array( 'file' => $offer['file'], 'from' => $offer['from'], 'sum' => $sum );
		if ( ! GuardNgin_Fixes::note( array(), $new ) ) {
			return self::no( 'The database did not keep the note for Undo.' );
		}
		$temp = self::temp( $new );
		$done = self::write( $from, $temp, $dir . $new['file'], $sum );
		GuardNgin_Sight::ask( 'is_file', $temp ) && wp_delete_file( $temp );
		return $done ? self::test( $new ) : self::no( 'The copy could not be written.' );
	}

	/**
	 * Write the copy beside its place, compare it, and only then give it the name that the page asks for. So nobody ever gets half an image, and a
	 * file that came there in the meantime is never written over.
	 *
	 * @param string $from Image.
	 * @param string $temp Copy.
	 * @param string $to   Its place.
	 * @param string $sum  Sum of the image.
	 * @return bool
	 */
	private static function write( $from, $temp, $to, $sum ) {
		if ( ! GuardNgin_Sight::ask( 'copy', $from, $temp ) || $sum !== GuardNgin_Sight::ask( 'hash_file', 'sha256', $temp ) ) {
			return false;
		}
		$rights = GuardNgin_Sight::ask( 'fileperms', $from );
		$rights && GuardNgin_Sight::ask( 'chmod', $temp, $rights & 0777 );
		clearstatcache();
		// A second name for the same file fails when the place is taken. Some servers do not have that.
		$is = GuardNgin_Sight::ask( 'link', $temp, $to ) || ( GuardNgin_Sight::gone( $to ) && GuardNgin_Sight::ask( 'rename', $temp, $to ) );
		clearstatcache();
		return $is && $sum === GuardNgin_Sight::ask( 'hash_file', 'sha256', $to );
	}

	/**
	 * Where the copy is written.
	 *
	 * @param array $new See take().
	 * @return string
	 */
	private static function temp( $new ) {
		return dirname( wp_get_upload_dir()['basedir'] . '/' . $new['file'] ) . '/' . self::TEMP . substr( md5( $new['file'] ), 0, 12 );
	}

	/**
	 * Do visitors get the image now? If not, the copy goes again.
	 *
	 * @param array $new See take().
	 * @return array
	 */
	private static function test( $new ) {
		$is   = self::see( $new['file'] );
		$late = 'none' === $is && 'image' === self::see( $new['file'], true ); // Something in front of the website still has the old answer.
		if ( 'image' !== $is && ! $late ) {
			$gone = self::out( $new );
			return array( 'ok' => false, 'message' => ( 'none' === $is ? 'Visitors did not get the image, although the copy was there.' : 'The website gave no clear answer.' ) . ( $gone ? ' GuardNgin deleted the copy again. Everything is as before.' : ' The copy could not be deleted: ' . basename( $new['file'] ) . '.' ) );
		}
		return array(
			'ok'      => true,
			'message' => 'The image ' . basename( $new['file'] ) . ' is there again. It is a copy of ' . basename( $new['from'] ) . '. The page itself was not changed. Tested on the website.' . ( $late ? ' A page cache or a service in front of the website can still say "not found" for some time.' : '' ),
			'old'     => array(),
			'new'     => $new,
		);
	}

	/**
	 * PHP was killed after the note: what is there is tested, or it goes. See GuardNgin_Fixes::FINISH.
	 *
	 * @param array $old  Nothing.
	 * @param array $new  See take().
	 * @param bool  $back The test stopped every time: only put it back.
	 * @return array
	 */
	public static function finish( $old, $new, $back ) {
		$temp = self::temp( $new );
		GuardNgin_Sight::ask( 'is_file', $temp ) && wp_delete_file( $temp );
		$to = wp_get_upload_dir()['basedir'] . '/' . $new['file'];
		if ( GuardNgin_Sight::gone( $to ) ) {
			return self::no( 'The image was not there yet. Press the button again.' );
		}
		if ( $new['sum'] !== GuardNgin_Sight::ask( 'hash_file', 'sha256', $to ) ) {
			return array( 'ok' => false, 'message' => 'Another file has this name now, so GuardNgin left it alone: ' . basename( $new['file'] ) . '.' );
		}
		if ( $back ) {
			return array( 'ok' => false, 'message' => self::out( $new ) ? 'The test stopped every time, so GuardNgin deleted the copy again. Everything is as before.' : 'The test stopped every time, and the copy could not be deleted: ' . basename( $new['file'] ) . '.' );
		}
		return self::test( $new );
	}

	/**
	 * Undo: the copy goes, and only the copy.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		$new = $line['new'];
		$dir = wp_get_upload_dir()['basedir'] . '/';
		if ( GuardNgin_Sight::gone( $dir . $new['file'] ) ) {
			return array( 'ok' => true, 'message' => 'The copy was gone already.' );
		}
		if ( $new['sum'] !== GuardNgin_Sight::ask( 'hash_file', 'sha256', $dir . $new['file'] ) ) {
			return array( 'ok' => false, 'message' => 'Somebody changed this image after that. Nothing was deleted.' );
		}
		if ( $new['sum'] !== ( GuardNgin_Sight::is_file( $dir . $new['from'] ) ? GuardNgin_Sight::ask( 'hash_file', 'sha256', $dir . $new['from'] ) : '' ) ) {
			return array( 'ok' => false, 'message' => 'The image it was copied from is not there any more, so this copy is the only one. Nothing was deleted.' );
		}
		return self::out( $new ) ? array( 'ok' => true, 'message' => 'The copy is deleted. The image is missing on the page again, as before.' ) : array( 'ok' => false, 'message' => 'The copy could not be deleted.' );
	}

	/**
	 * Delete the copy, when it is still the one that GuardNgin has made and the image itself is there.
	 *
	 * @param array $new See take().
	 * @return bool Is it gone?
	 */
	private static function out( $new ) {
		$dir = wp_get_upload_dir()['basedir'] . '/';
		if ( $new['sum'] !== GuardNgin_Sight::ask( 'hash_file', 'sha256', $dir . $new['file'] ) || $new['sum'] !== GuardNgin_Sight::ask( 'hash_file', 'sha256', $dir . $new['from'] ) ) {
			return false;
		}
		wp_delete_file( $dir . $new['file'] );
		clearstatcache();
		return GuardNgin_Sight::gone( $dir . $new['file'] );
	}

	/**
	 * What does a visitor get at the address of this file?
	 *
	 * @param string $file Path in the uploads folder.
	 * @param bool   $past Ask past a saved answer.
	 * @return string image, none, or empty = no clear answer.
	 */
	private static function see( $file, $past = false ) {
		$url  = self::url( $file ) . ( $past ? '?guardngin=' . wp_rand() : '' );
		$r    = GuardNgin_Sight::aside(
			static function () use ( $url ) {
				return GuardNgin_Tools::get( $url, array( 'limit_response_size' => 2048 ) );
			}
		);
		$type = isset( $r['headers']['content-type'] ) ? implode( ' ', (array) $r['headers']['content-type'] ) : '';
		$is   = $r['code'] >= 200 && $r['code'] < 300;
		if ( $is && 0 === stripos( $type, 'image/' ) ) {
			return 'image';
		}
		// Some websites send the home page for everything that is missing.
		return in_array( $r['code'], array( 404, 410 ), true ) || ( $is && false !== stripos( $type, 'text/html' ) ) ? 'none' : '';
	}

	/**
	 * Nothing was changed.
	 *
	 * @param string $why One or two sentences.
	 * @return array
	 */
	private static function no( $why ) {
		return array( 'ok' => false, 'message' => $why . ' Nothing was changed.' );
	}
}
