<?php
/**
 * Pictures: a WebP copy for new uploads, and a smaller uploaded original when that is switched on.
 *
 * The upload itself only puts the picture in a queue. A timed job does the work, a few files per run and never more
 * than SECONDS, with the same lock as the checks. Quiet while another picture plugin is active, so that no picture
 * is compressed twice.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Pictures
 */
class GuardNgin_Pictures {

	const HOOK = 'guardngin_pictures';

	/** Post meta: place in the queue, pictures that were left out, pictures that failed. */
	const QUEUE  = '_guardngin_queue';
	const LEFT   = '_guardngin_left';
	const FAILED = '_guardngin_failed';

	/** Post meta: size and time of each picture when its copy was made. */
	const COPIES = '_guardngin_copies';

	/** Plugins that do more than pictures: folder => name. Only their picture switch counts. */
	const WIDER = array(
		'litespeed-cache' => 'LiteSpeed Cache',
		'wp-optimize'     => 'WP-Optimize',
		'sg-cachepress'   => 'Speed Optimizer',
		'jetpack-boost'   => 'Jetpack Boost',
	);

	const SECONDS = 15;
	const TRIES   = 3;
	const WEBP    = 80;
	const JPEG    = 82;
	const GAIN    = 0.9;

	/** Folders in uploads with files that visitors sent. */
	const VISITORS = 'advanced-cf7-upload|wpcf7_uploads|wp_dndcf7_uploads|wpcf7-submissions|cfdb7_uploads|gravity_forms|wpforms|ninja-forms|fluentform|formidable|elementor/forms';

	/** Seconds for one million pixels, on the slow side. */
	const PACE = 0.4;

	/**
	 * Pictures of deleted attachments.
	 *
	 * @var array
	 */
	private static $gone = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_generate_attachment_metadata', GuardNgin_Quiet::hook( array( __CLASS__, 'uploaded' ) ), PHP_INT_MAX, 2 );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'delete_attachment', GuardNgin_Quiet::hook( array( __CLASS__, 'deleting' ) ) );
		add_action( 'shutdown', GuardNgin_Quiet::hook( array( __CLASS__, 'deleted' ) ) );
	}

	/**
	 * Other active plugins that work on pictures.
	 *
	 * @return array Plugin file => name.
	 */
	public static function others() {
		$known = array(
			'resmushit-image-optimizer'  => 'reSmush.it',
			'wp-smushit'                 => 'Smush',
			'wp-smush-pro'               => 'Smush Pro',
			'ewww-image-optimizer'       => 'EWWW Image Optimizer',
			'ewww-image-optimizer-cloud' => 'EWWW Image Optimizer Cloud',
			'shortpixel-image-optimiser' => 'ShortPixel',
			'shortpixel-adaptive-images' => 'ShortPixel Adaptive Images',
			'imagify'                    => 'Imagify',
			'webp-converter-for-media'   => 'Converter for Media',
			'webp-express'               => 'WebP Express',
			'tiny-compress-images'       => 'TinyPNG',
			'robin-image-optimizer'      => 'Robin Image Optimizer',
			'optimole-wp'                => 'Optimole',
			'image-optimization'         => 'Image Optimizer',
			'kraken-image-optimizer'     => 'Kraken',
			'wp-compress-image-optimizer' => 'WP Compress',
			'webp-uploads'               => 'Modern Image Formats',
		);
		$all   = (array) get_option( 'active_plugins', array() );
		$all   = is_multisite() ? array_merge( $all, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) : $all;
		$out   = array();
		foreach ( $all as $file ) {
			$name = strtok( (string) $file, '/' );
			if ( isset( $known[ $name ] ) ) {
				$out[ $file ] = $known[ $name ];
			} elseif ( isset( self::WIDER[ $name ] ) && self::switched_on( $name ) ) {
				$out[ $file ] = self::WIDER[ $name ];
			}
		}
		return $out;
	}

	/**
	 * Does one of the wider plugins work on new pictures here? What cannot be read counts as yes.
	 *
	 * @param string $name Folder in WIDER.
	 * @return bool
	 */
	private static function switched_on( $name ) {
		switch ( $name ) {
			case 'litespeed-cache':
				// Its own way to ask: this knows the network and wp-config.php too. Nobody answers = the key itself comes back.
				return apply_filters( 'litespeed_conf', 'img_optm-auto' ) || apply_filters( 'litespeed_conf', 'img_optm-webp' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			case 'wp-optimize':
				$get = is_multisite() ? 'get_site_option' : 'get_option';
				$pre = is_multisite() ? 'wp-optimize-mu-' : 'wp-optimize-';
				return $get( $pre . 'autosmush' ) || $get( $pre . 'webp_conversion' );
			case 'sg-cachepress':
				return get_option( 'siteground_optimizer_compression_level' ) || get_option( 'siteground_optimizer_optimize_images' ) || get_option( 'siteground_optimizer_webp_support' );
			case 'jetpack-boost':
				return (bool) get_option( 'jetpack_boost_status_image-cdn' );
		}
		return true;
	}

	/**
	 * After an upload, when WordPress has made its sizes: put the picture in the queue. It also runs when a picture was
	 * replaced under the same name: its old copies go at once, because they show the old picture.
	 *
	 * @param array $meta Data of the picture. Not changed.
	 * @param int   $id   Attachment.
	 * @return array
	 */
	public static function uploaded( $meta, $id ) {
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) || ! self::from_staff( $id ) || self::others() ) {
			return $meta;
		}
		$new  = self::is_new( $id ) && current_user_can( 'upload_files' );
		$old  = self::drop_old_copies( $id, $meta );
		$webp = GuardNgin_Settings::get( 'webp' ) && 'no' !== GuardNgin_Rules::sending();
		if ( self::engine() && ( ( $webp && ( $new || $old ) ) || ( GuardNgin_Settings::get( 'shrink' ) && $new ) ) ) {
			update_post_meta( $id, self::QUEUE, array( 'n' => 0, 'tries' => 0 ) );
			self::plan( MINUTE_IN_SECONDS );
		}
		return $meta;
	}

	/**
	 * Does this picture belong to somebody who may upload? A file that a visitor sent through a form has no author, or
	 * a customer as its author. Those are never touched.
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	private static function from_staff( $id ) {
		$author = (int) get_post_field( 'post_author', $id );
		return $author > 0 && user_can( $author, 'upload_files' );
	}

	/**
	 * Delete the copies of pictures that are not the same any more.
	 *
	 * @param int   $id   Attachment.
	 * @param array $meta New data of the picture, not saved yet.
	 * @return int How many.
	 */
	private static function drop_old_copies( $id, $meta ) {
		$made = (array) get_post_meta( $id, self::COPIES, true );
		$n    = 0;
		foreach ( self::files( $id, $meta ) as $file ) {
			$copy = $file . '.webp';
			$name = basename( $file );
			clearstatcache();
			if ( ! is_file( $file ) || ! is_file( $copy ) || is_link( $copy ) || self::is_protected( $copy ) || self::is_upload( $copy ) ) {
				continue;
			}
			// No note: the copy was made by something else. Then only a picture that is newer than its copy counts.
			if ( isset( $made[ $name ] ) ? self::stamp( $file ) !== $made[ $name ] : filemtime( $file ) > filemtime( $copy ) ) {
				unlink( $copy ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Size and time of a file.
	 *
	 * @param string $file Path.
	 * @return array
	 */
	private static function stamp( $file ) {
		clearstatcache( true, $file );
		return array( filesize( $file ), filemtime( $file ) );
	}

	/**
	 * Note how the picture looks now, when it has a copy.
	 *
	 * @param int    $id   Attachment.
	 * @param string $file Path.
	 */
	private static function remember( $id, $file ) {
		if ( is_file( $file . '.webp' ) ) {
			$made                      = array_filter( (array) get_post_meta( $id, self::COPIES, true ) );
			$made[ basename( $file ) ] = self::stamp( $file );
			update_post_meta( $id, self::COPIES, $made );
		}
	}

	/**
	 * Did somebody upload a picture with exactly this name?
	 *
	 * @param string $copy Path in uploads.
	 * @return bool
	 */
	private static function is_upload( $copy ) {
		global $wpdb;
		$base = trailingslashit( wp_normalize_path( wp_get_upload_dir()['basedir'] ) );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", substr( wp_normalize_path( $copy ), strlen( $base ) ) ) );
	}

	/**
	 * Uploaded in the last two days? Rebuilding the sizes of an old picture must not compress it again.
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	private static function is_new( $id ) {
		return (int) get_post_time( 'U', true, $id ) > time() - 2 * DAY_IN_SECONDS;
	}

	/**
	 * Plan the next run.
	 *
	 * @param int $seconds From now.
	 */
	private static function plan( $seconds ) {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $seconds, self::HOOK );
		}
	}

	/**
	 * Attachments in the queue.
	 *
	 * @param int $max How many.
	 * @return array Ids.
	 */
	private static function queue( $max ) {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s ORDER BY meta_id LIMIT %d", self::QUEUE, $max ) ) );
	}

	/**
	 * One run of the timed job.
	 */
	public static function run() {
		guardngin_load_checks();
		if ( self::others() ) {
			// The other plugin takes care of these.
			delete_post_meta_by_key( self::QUEUE );
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::plan( 2 * MINUTE_IN_SECONDS );
			return;
		}
		$start = microtime( true );
		wp_raise_memory_limit( 'image' );
		try {
			if ( '' === GuardNgin_Rules::sending() && self::queue( 1 ) && GuardNgin_Settings::get( 'webp' ) && ! empty( GuardNgin_Settings::get( 'auto_fix' )['webp-rule'] ) ) {
				// Nobody has tested yet whether browsers get the copies.
				GuardNgin_Fixes::apply( 'webp-rule', 'automatic' );
				if ( 'yes' === GuardNgin_Rules::sending() ) {
					// The test took its time. The pictures come in the next run.
					self::plan( MINUTE_IN_SECONDS );
					return;
				}
			}
			foreach ( self::queue( 20 ) as $id ) {
				if ( ! self::work( $id, $start ) || microtime( true ) - $start > self::SECONDS / 2 ) {
					break;
				}
			}
		} finally {
			GuardNgin_Lock::give( $lock );
		}
		if ( self::queue( 1 ) ) {
			self::plan( MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Go on with one attachment.
	 *
	 * @param int   $id    Attachment.
	 * @param float $start Start of this run.
	 * @return bool False when the time of this run is up.
	 */
	public static function work( $id, $start ) {
		$place = get_post_meta( $id, self::QUEUE, true );
		$jobs  = self::jobs( $id );
		$place = is_array( $place ) ? $place : array( 'n' => 0, 'tries' => 0 );
		while ( isset( $jobs[ $place['n'] ] ) ) {
			list( $what, $file ) = $jobs[ $place['n'] ];
			$name                = basename( $file );
			$why                 = self::leave_out( $file );
			$key                 = self::LEFT;
			if ( ! $why && self::too_big( $file ) ) {
				$why = 'too many pixels for this server';
			}
			if ( ! $why && $place['tries'] >= self::TRIES ) {
				$why = 'PHP stopped, or the file could not be written';
				$key = self::FAILED;
				// PHP can stop between writing and moving.
				foreach ( array( $file . '.gn-tmp', $file . '.webp.gn-tmp' ) as $tmp ) {
					if ( is_file( $tmp ) ) {
						unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					}
				}
			}
			if ( ! $why ) {
				if ( ! self::fits( $file, microtime( true ) - $start ) ) {
					// No time for this one. The next run starts with it.
					return false;
				}
				// Written before the work: when PHP dies here, this file is not tried for ever.
				++$place['tries'];
				update_post_meta( $id, self::QUEUE, $place );
				try {
					if ( 'webp' === $what ? self::webp( $file ) : self::shrink( $file, $id ) ) {
						self::remember( $id, $file );
					}
				} catch ( GuardNgin_Write_Error $e ) {
					// A full disk: later again.
					return false;
				} catch ( Throwable $e ) {
					$why = 'cannot be read';
					$key = self::FAILED;
				}
			}
			if ( $why && is_file( $file ) ) {
				self::note( $id, $key, $name . ': ' . $why );
			}
			++$place['n'];
			$place['tries'] = 0;
			update_post_meta( $id, self::QUEUE, $place );
		}
		delete_post_meta( $id, self::QUEUE );
		return true;
	}

	/**
	 * What to do for one attachment: copies first, the original last.
	 *
	 * @param int $id Attachment.
	 * @return array Lists of webp|shrink and file.
	 */
	private static function jobs( $id ) {
		$out   = array();
		$files = self::files( $id );
		// No copies while nothing sends them: they would only fill the disk.
		if ( GuardNgin_Settings::get( 'webp' ) && 'yes' === GuardNgin_Rules::sending() ) {
			foreach ( $files as $f ) {
				$out[] = array( 'webp', $f );
			}
		}
		$original = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $id ) : '';
		if ( GuardNgin_Settings::get( 'shrink' ) && self::is_new( $id ) && self::from_staff( $id ) && $original && preg_match( '~\.jpe?g$~i', $original ) ) {
			$out[] = array( 'shrink', $original );
		}
		return $out;
	}

	/**
	 * The jpg and png files of one attachment.
	 *
	 * @param int        $id   Attachment.
	 * @param array|null $meta Data that is not saved yet.
	 * @return array Paths.
	 */
	public static function files( $id, $meta = null ) {
		$main = (string) get_attached_file( $id );
		$meta = $meta ? $meta : wp_get_attachment_metadata( $id );
		$out  = array( basename( $main ) );
		foreach ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array() as $size ) {
			$out[] = isset( $size['file'] ) ? $size['file'] : '';
		}
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
			$out[] = isset( $size['file'] ) ? $size['file'] : '';
		}
		$out[] = isset( $meta['original_image'] ) ? $meta['original_image'] : '';
		$list  = array();
		foreach ( array_unique( $out ) as $name ) {
			if ( $main && basename( $name ) === $name && preg_match( '~\.(jpe?g|png)$~i', $name ) ) {
				$list[] = dirname( $main ) . '/' . $name;
			}
		}
		return $list;
	}

	/**
	 * Folders and names that are never touched: files of visitors, backups, caches, and copies of reSmush.it.
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function is_protected( $file ) {
		$base = trailingslashit( wp_normalize_path( wp_get_upload_dir()['basedir'] ) );
		$file = wp_normalize_path( $file );
		if ( 0 !== strpos( $file, $base ) || false !== strpos( $file, '/../' ) ) {
			return true;
		}
		$path = '/' . strtolower( substr( $file, strlen( $base ) ) );
		return 1 === preg_match( '~/(' . self::VISITORS . ')/|/[^/]*(backup|cache)[^/]*/|/(bak|updraft)/|-unsmushed[^/]*$|\.bk\.\w+$~', $path );
	}

	/**
	 * Reasons to leave a picture alone.
	 *
	 * @param string $file Path.
	 * @return string Reason, or empty.
	 */
	public static function leave_out( $file ) {
		if ( self::is_protected( $file ) ) {
			return 'in a folder that is never touched';
		}
		if ( ! is_file( $file ) || is_link( $file ) ) {
			return 'the file is not there';
		}
		$i    = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a broken picture gives a warning.
		$type = preg_match( '~\.png$~i', $file ) ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
		if ( ! $i ) {
			return ''; // The work itself reports it as failed.
		}
		if ( $i[2] !== $type ) {
			return 'another type than its name says';
		}
		if ( IMAGETYPE_JPEG === $type && isset( $i['channels'] ) && 4 === (int) $i['channels'] ) {
			return 'CMYK colours';
		}
		if ( max( $i[0], $i[1] ) > 16383 ) {
			return 'too large for WebP';
		}
		$head = IMAGETYPE_JPEG === $type ? self::jpeg( $file ) : self::png( $file );
		if ( $head['turn'] > 1 ) {
			return 'turned by its EXIF data';
		}
		if ( ! empty( $head['animated'] ) ) {
			return 'animated PNG';
		}
		// GD drops the colour profile. For another profile than sRGB that changes the colours.
		if ( 'gd' === self::engine() && $head['icc'] && false === stripos( $head['icc'], 'srgb' ) ) {
			return 'a colour profile that this server cannot keep';
		}
		return '';
	}

	/**
	 * Millions of pixels.
	 *
	 * @param string $file Path.
	 * @return float 0 when it cannot be read.
	 */
	private static function size( $file ) {
		$i = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $i ? $i[0] * $i[1] / 1000000 : 0;
	}

	/**
	 * More than one run or the memory can take?
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function too_big( $file ) {
		$limit = GuardNgin_Tools::bytes( (string) ini_get( 'memory_limit' ) );
		return self::PACE * self::size( $file ) > self::SECONDS - 2 || ( 'gd' === self::engine() && $limit > 0 && self::size( $file ) * 6000000 > $limit * 0.8 );
	}

	/**
	 * Is there still time for this picture in this run? The first one always starts.
	 *
	 * @param string $file Path.
	 * @param float  $used Seconds of this run that are gone.
	 * @return bool
	 */
	public static function fits( $file, $used ) {
		return $used < 1 || $used + 1 + self::PACE * self::size( $file ) < self::SECONDS;
	}

	/**
	 * Make the WebP copy. An existing one stays.
	 *
	 * @param string $file Path.
	 * @return bool Made or not.
	 */
	public static function webp( $file ) {
		$to = $file . '.webp';
		if ( file_exists( $to ) || is_link( $to ) ) {
			return false;
		}
		return self::save( $file, $to, self::encode( $file, 'webp', self::WEBP ) );
	}

	/**
	 * Make the uploaded JPEG smaller: same pixels, quality 82. Cannot be undone.
	 *
	 * @param string $file Path.
	 * @param int    $id   Attachment.
	 * @return bool Replaced or not.
	 */
	public static function shrink( $file, $id = 0 ) {
		$head = self::jpeg( $file );
		if ( ! $head['quality'] || $head['quality'] <= self::JPEG ) {
			return false;
		}
		if ( ! self::save( $file, $file, self::encode( $file, 'jpeg', self::JPEG ) ) ) {
			return false;
		}
		$meta = $id ? wp_get_attachment_metadata( $id, true ) : array();
		if ( isset( $meta['filesize'] ) && basename( (string) get_attached_file( $id ) ) === basename( $file ) ) {
			$meta['filesize'] = filesize( $file );
			wp_update_attachment_metadata( $id, $meta );
		}
		return true;
	}

	/**
	 * Write next to the picture, look at the result, then move it to its place in one step.
	 *
	 * @param string $from Source.
	 * @param string $to   Target.
	 * @param string $data New picture.
	 * @return bool False when it is not at least 10% smaller.
	 * @throws GuardNgin_Write_Error When the disk does not take it.
	 * @throws RuntimeException When the new picture is not right.
	 */
	private static function save( $from, $to, $data ) {
		clearstatcache( true, $from );
		if ( '' === $data || strlen( $data ) > self::GAIN * filesize( $from ) ) {
			return false;
		}
		$tmp = $to . '.gn-tmp';
		try {
			$n = @file_put_contents( $tmp, $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- the size is compared.
			clearstatcache( true, $tmp );
			if ( strlen( $data ) !== $n || filesize( $tmp ) !== $n ) {
				throw new GuardNgin_Write_Error( 'not written' );
			}
			self::same_size( $from, $tmp );
			chmod( $tmp, fileperms( $from ) & 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( $from !== $to && file_exists( $to ) ) {
				return false;
			}
			if ( ! rename( $tmp, $to ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				throw new GuardNgin_Write_Error( 'not moved' );
			}
			clearstatcache( true, $to );
			return true;
		} finally {
			if ( is_file( $tmp ) ) {
				unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
	}

	/**
	 * The new picture must open completely and have the same pixels.
	 *
	 * @param string $a File.
	 * @param string $b File.
	 * @throws RuntimeException When not.
	 */
	private static function same_size( $a, $b ) {
		$a    = getimagesize( $a );
		$data = (string) file_get_contents( $b ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( 'imagick' === self::engine() ) {
			$i = new Imagick();
			$i->readImageBlob( $data );
			$size = array( $i->getImageWidth(), $i->getImageHeight() );
			$i->clear();
		} else {
			$i    = @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$size = $i ? array( imagesx( $i ), imagesy( $i ) ) : array();
		}
		if ( array( $a[0], $a[1] ) !== $size ) {
			throw new RuntimeException( 'the new picture is not right' );
		}
	}

	/**
	 * What this server can use to make WebP.
	 *
	 * @return string imagick, gd, or empty.
	 */
	public static function engine() {
		static $engine = null;
		if ( null === $engine ) {
			$engine = '';
			if ( class_exists( 'Imagick' ) && Imagick::queryFormats( 'WEBP' ) ) {
				$engine = 'imagick';
			} elseif ( function_exists( 'imagewebp' ) && function_exists( 'imagecreatefromstring' ) && ( imagetypes() & IMG_WEBP ) ) {
				$engine = 'gd';
			}
		}
		return $engine;
	}

	/**
	 * Read a picture completely and write it in another way.
	 *
	 * @param string $file    Path.
	 * @param string $type    webp or jpeg.
	 * @param int    $quality Quality.
	 * @return string New picture.
	 * @throws RuntimeException When it cannot be read.
	 */
	private static function encode( $file, $type, $quality ) {
		$engine = self::engine();
		$source = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! self::complete( $source ) ) {
			throw new RuntimeException( 'the end is missing' );
		}
		if ( 'imagick' === $engine ) {
			$i = new Imagick();
			$i->readImageBlob( $source );
			$i->setImageFormat( $type );
			$i->setImageCompressionQuality( $quality );
			if ( 'webp' === $type ) {
				$icc = $i->getImageProfiles( 'icc', true );
				$i->stripImage();
				foreach ( $icc as $name => $profile ) {
					$i->profileImage( $name, $profile );
				}
			}
			$data = $i->getImageBlob();
			$i->clear();
			return $data;
		}
		if ( 'gd' !== $engine ) {
			throw new RuntimeException( 'no picture library' );
		}
		// A damaged JPEG only gives a warning and a grey area. That must count as broken.
		$broken = false;
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			static function () use ( &$broken ) {
				$broken = true;
				return true;
			}
		);
		try {
			$i = imagecreatefromstring( $source );
		} finally {
			restore_error_handler();
		}
		if ( ! $i || $broken ) {
			throw new RuntimeException( 'broken picture' );
		}
		imagepalettetotruecolor( $i );
		imagealphablending( $i, false );
		imagesavealpha( $i, true );
		ob_start();
		$ok   = 'webp' === $type ? imagewebp( $i, null, $quality ) : imagejpeg( $i, null, $quality );
		$data = (string) ob_get_clean();
		return $ok ? $data : '';
	}

	/**
	 * Is the end of the file there? A picture library also opens a cut-off picture, with a grey part.
	 *
	 * @param string $data Picture.
	 * @return bool
	 */
	public static function complete( $data ) {
		if ( 0 === strpos( $data, "\x89PNG" ) ) {
			return false !== strpos( substr( $data, -65536 ), 'IEND' );
		}
		// The small preview in the head has an end too, so look only after the start of the picture itself.
		$head = self::jpeg( $data, true );
		return $head['scan'] && false !== strpos( substr( $data, max( $head['scan'], strlen( $data ) - 1048576 ) ), "\xFF\xD9" );
	}

	/**
	 * Head of a JPEG: quality, rotation and colour profile. No PHP extension is needed for it.
	 *
	 * @param string $file    Path, or the picture itself.
	 * @param bool   $is_data It is the picture itself.
	 * @return array quality (0 = unknown), turn, icc, scan (start of the picture itself, 0 = none).
	 */
	public static function jpeg( $file, $is_data = false ) {
		$out  = array( 'quality' => 0, 'turn' => 1, 'icc' => '', 'scan' => 0 );
		$data = $is_data ? $file : (string) file_get_contents( $file, false, null, 0, 8 * MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$max  = strlen( $data );
		for ( $at = 2; $at + 4 <= $max && "\xFF" === $data[ $at ]; ) {
			$mark = ord( $data[ $at + 1 ] );
			if ( 0xFF === $mark ) {
				++$at;
				continue;
			}
			if ( 0xDA === $mark ) {
				$out['scan'] = $at;
				break;
			}
			$n    = unpack( 'n', substr( $data, $at + 2, 2 ) )[1];
			$part = substr( $data, $at + 4, max( 0, $n - 2 ) );
			if ( 0xDB === $mark ) {
				for ( $p = 0; $p + 65 <= strlen( $part ); $p += $wide ? 129 : 65 ) {
					$wide = ord( $part[ $p ] ) >> 4;
					if ( 0 === ( ord( $part[ $p ] ) & 15 ) && ! $wide ) {
						$out['quality'] = self::quality( array_values( unpack( 'C64', substr( $part, $p + 1, 64 ) ) ) );
					}
				}
			} elseif ( 0xE1 === $mark && 0 === strpos( $part, "Exif\0\0" ) ) {
				$out['turn'] = self::turn( substr( $part, 6 ) );
			} elseif ( 0xE2 === $mark && 0 === strpos( $part, "ICC_PROFILE\0" ) ) {
				$out['icc'] .= str_replace( "\0", '', substr( $part, 14 ) );
			}
			$at += 2 + max( 2, $n );
		}
		return $out;
	}

	/**
	 * Head of a PNG: rotation, colour profile, animation.
	 *
	 * @param string $file Path.
	 * @return array turn, icc, animated.
	 */
	public static function png( $file ) {
		$out  = array( 'turn' => 1, 'icc' => '', 'animated' => false );
		$data = (string) file_get_contents( $file, false, null, 0, 4 * MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		for ( $at = 8; $at + 12 <= strlen( $data ); $at += 12 + $n ) {
			$n    = unpack( 'N', substr( $data, $at, 4 ) )[1];
			$name = substr( $data, $at + 4, 4 );
			if ( 'acTL' === $name ) {
				$out['animated'] = true;
			} elseif ( 'iCCP' === $name ) {
				$out['icc'] = substr( $data, $at + 8, 80 );
			} elseif ( 'eXIf' === $name ) {
				$out['turn'] = self::turn( substr( $data, $at + 8, $n ) );
			}
		}
		return $out;
	}

	/**
	 * Rotation in EXIF data.
	 *
	 * @param string $exif Data, from the byte order.
	 * @return int 1 = not turned.
	 */
	private static function turn( $exif ) {
		if ( strlen( $exif ) < 10 ) {
			return 1;
		}
		$small = 'II' === substr( $exif, 0, 2 );
		$two   = $small ? 'v' : 'n';
		$at    = unpack( $small ? 'V' : 'N', substr( $exif, 4, 4 ) )[1];
		$n     = $at + 2 <= strlen( $exif ) ? unpack( $two, substr( $exif, $at, 2 ) )[1] : 0;
		for ( $i = 0; $i < $n && $at + 14 + 12 * $i <= strlen( $exif ); $i++ ) {
			$tag = substr( $exif, $at + 2 + 12 * $i, 12 );
			if ( 0x0112 === unpack( $two, $tag )[1] ) {
				return unpack( $two, substr( $tag, 8, 2 ) )[1];
			}
		}
		return 1;
	}

	/**
	 * Quality of a JPEG from its table of numbers: the setting with the nearest table of the standard library.
	 *
	 * @param array $table 64 numbers.
	 * @return int 1 to 100.
	 */
	public static function quality( $table ) {
		$base = array( 16, 11, 12, 14, 12, 10, 16, 14, 13, 14, 18, 17, 16, 19, 24, 40, 26, 24, 22, 22, 24, 49, 35, 37, 29, 40, 58, 51, 61, 60, 57, 51, 56, 55, 64, 72, 92, 78, 64, 68, 87, 69, 55, 56, 80, 109, 81, 87, 95, 98, 103, 104, 103, 62, 77, 113, 121, 112, 100, 120, 92, 101, 103, 99 );
		$best = array( INF, 0 );
		for ( $q = 1; $q <= 100; $q++ ) {
			$scale = $q < 50 ? intdiv( 5000, $q ) : 200 - 2 * $q;
			$far   = 0;
			foreach ( $base as $k => $b ) {
				$far += abs( log( max( 1, $table[ $k ] ) / min( max( intdiv( $b * $scale + 50, 100 ), 1 ), 255 ) ) );
			}
			$best = $far < $best[0] ? array( $far, $q ) : $best;
		}
		return $best[1];
	}

	/**
	 * Remember a picture that was left out or failed.
	 *
	 * @param int    $id   Attachment.
	 * @param string $key  LEFT or FAILED.
	 * @param string $text Name and reason.
	 */
	private static function note( $id, $key, $text ) {
		$list   = array_filter( (array) get_post_meta( $id, $key, true ) );
		$list[] = $text;
		update_post_meta( $id, $key, array_slice( array_values( array_unique( $list ) ), 0, 20 ) );
	}

	/**
	 * An attachment is going to be deleted: remember its files. WordPress deletes them later.
	 *
	 * @param int $id Attachment.
	 */
	public static function deleting( $id ) {
		self::$gone = array_merge( self::$gone, self::files( $id ) );
	}

	/**
	 * Delete the WebP copies of pictures that are really gone. Without the picture nobody can reach the copy.
	 */
	public static function deleted() {
		foreach ( array_unique( self::$gone ) as $file ) {
			$copy = wp_normalize_path( $file . '.webp' );
			clearstatcache( true, $file );
			if ( file_exists( $file ) || ! is_file( $copy ) || is_link( $copy ) || self::is_protected( $copy ) ) {
				continue;
			}
			// A picture that somebody uploaded with exactly this name stays.
			if ( ! self::is_upload( $copy ) ) {
				unlink( $copy ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		self::$gone = array();
	}
}

/**
 * The disk did not take a file.
 */
class GuardNgin_Write_Error extends RuntimeException {}
