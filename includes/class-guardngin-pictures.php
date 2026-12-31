<?php
/**
 * Pictures: a WebP copy for every picture. The uploaded picture itself is never changed.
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

	/** Timed job for old pictures. The round of the night starts it when it is done. */
	const NIGHT = 'guardngin_old_pictures';

	/** Seconds between two parts of the old pictures: the server has this time for others. */
	const PAUSE = 20;

	/** Post meta: place in the queue, pictures that were left out, pictures that failed. */
	const QUEUE  = '_guardngin_queue';
	const LEFT   = '_guardngin_left';
	const FAILED = '_guardngin_failed';

	/** Until 1.2.0 a full disk was noted like this too, as if the picture was bad. These get another chance. */
	const BEFORE = ': PHP stopped, or the file could not be written';

	/** Post meta: size and time of each picture when its copy was made. */
	const COPIES = '_guardngin_copies';

	/** Post meta: place in an old picture that is being worked on, and the bytes before and after of a finished one. */
	const OLD   = '_guardngin_old';
	const SAVED = '_guardngin_saved';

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
	const GAIN    = 0.9;

	/** Folders in uploads with files that visitors sent. */
	const VISITORS = 'advanced-cf7-upload|wpcf7_uploads|wp_dndcf7_uploads|wpcf7-submissions|cfdb7_uploads|gravity_forms|wpforms|ninja-forms|fluentform|formidable|elementor/forms';

	/** Seconds for one million pixels, on the slow side. */
	const PACE = 0.4;

	/**
	 * What this request has done: bytes of new copies, files, millions of pixels, seconds, and whether the disk refused.
	 * And for old pictures: room = bytes that may be written, null = no limit; last = that is the rest of this night;
	 * asked = bytes that this part had to prove for one large copy; need = bytes that the next part must prove.
	 *
	 * @var array
	 */
	public static $did = array( 'bytes' => 0, 'files' => 0, 'size' => 0, 'seconds' => 0, 'full' => false, 'room' => null, 'last' => false, 'asked' => 0, 'need' => 0 );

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
		add_action( self::NIGHT, array( __CLASS__, 'night' ) );
		add_action( 'delete_attachment', GuardNgin_Quiet::hook( array( __CLASS__, 'deleting' ) ) );
		add_action( 'shutdown', GuardNgin_Quiet::hook( array( __CLASS__, 'deleted' ) ) );
	}

	/**
	 * Copies for old pictures: one part of the night. The timer calls this again and again, with a pause between.
	 *
	 * It takes the lock itself, so the caller must not have it. One call makes pictures for SECONDS at most.
	 * Before that it asks the home page and proves that there is space, so give it 45 seconds. It is never longer than $until. PHP can stop in the middle of a
	 * picture: plan the next call before this one.
	 *
	 * @param int $until Unix time.
	 * @return bool True = there is more to do tonight, call again. False = nothing more tonight.
	 */
	public static function old( $until ) {
		guardngin_load_checks();
		return GuardNgin_Old_Pictures::run( (int) $until );
	}

	/**
	 * The timed job for old pictures: one part after the other, until all is done or the night is over. By day
	 * the pause is five minutes, and it works only when nobody opens the website at night.
	 */
	public static function night() {
		wp_clear_scheduled_hook( self::NIGHT );
		guardngin_load_checks();
		$day = ! GuardNgin_Schedule::is_night();
		if ( $day && ! GuardNgin_Old_Pictures::by_day() ) {
			// PHP can be killed while the file is there. With the lock: nobody else is testing the disk now.
			$lock = GuardNgin_Lock::take();
			if ( $lock ) {
				GuardNgin_Old_Pictures::release();
				GuardNgin_Lock::give( $lock );
			}
			if ( ! self::look_again() ) {
				wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::NIGHT );
			}
			return;
		}
		if ( ! GuardNgin_Schedule::may( self::NIGHT ) ) {
			return;
		}
		$day || GuardNgin_Schedule::follow();
		// Planned before the work: when PHP is stopped half-way, the night still goes on.
		wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, self::NIGHT );
		$more = self::old( time() + 45 );
		if ( ! $more && ! self::look_again() ) {
			// Somebody is checking. The next call is planned already.
			return;
		}
		wp_clear_scheduled_hook( self::NIGHT );
		if ( $more ) {
			$pause = $day ? 5 * MINUTE_IN_SECONDS : ( GuardNgin_Lock::pooled() ? GuardNgin_Schedule::BREATH : self::PAUSE );
			wp_schedule_single_event( max( time() + $pause, GuardNgin_Old_Pictures::state()['again'] ), self::NIGHT );
		} elseif ( ! $day && GuardNgin_Old_Pictures::state()['wait'] < time() && self::queue( 1 ) ) {
			// New uploads of the evening: perhaps nobody comes before the morning. Their own timer can also be lost, for example
			// in a copy of the website.
			wp_clear_scheduled_hook( self::HOOK );
			self::plan( GuardNgin_Schedule::BREATH );
		}
	}

	/**
	 * The old pictures are done for now: the points on the dashboard are from before this work. Only reads the database.
	 *
	 * @return bool False = later again, somebody has the lock or the time is up.
	 */
	private static function look_again() {
		if ( GuardNgin_Runner::readonly() || ! isset( GuardNgin_Runner::results()['pictures'] ) ) {
			return true;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return false;
		}
		GuardNgin_Job::clock();
		try {
			return GuardNgin_Runner::slice( 'pictures:progress,problems' );
		} finally {
			GuardNgin_Job::clock( null );
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * What the copies save for visitors. Never disk space: the copies need extra space.
	 *
	 * @return array done, all (pictures that can get a copy), left (left out: no author, or one who may not upload any
	 *               more), these three are null when the database gave no answer; before, after (bytes that visitors
	 *               get, all sizes), copies (pictures with a copy), disk (bytes of the copies), sent (do browsers get them?).
	 */
	public static function saved() {
		guardngin_load_checks();
		return GuardNgin_Old_Pictures::saved();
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
		// Its sizes are new, so its numbers are not right any more. They come again with the next work on it.
		delete_post_meta( $id, self::SAVED );
		delete_post_meta( $id, self::OLD );
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) || ! self::from_staff( $id ) || self::others() ) {
			return $meta;
		}
		$new = self::is_new( $id ) && current_user_can( 'upload_files' );
		$old = self::drop_old_copies( $id, $meta );
		if ( self::engine() && 'no' !== GuardNgin_Rules::sending() && ( $new || $old ) ) {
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
	public static function from_staff( $id ) {
		$author = (int) get_post_field( 'post_author', $id );
		return $author > 0 && user_can( $author, 'upload_files' );
	}

	/**
	 * Delete the copies of pictures that are not the same any more.
	 *
	 * @param int        $id   Attachment.
	 * @param array|null $meta New data of the picture, not saved yet.
	 * @return int How many.
	 */
	public static function drop_old_copies( $id, $meta = null ) {
		$made = (array) get_post_meta( $id, self::COPIES, true );
		$n    = 0;
		foreach ( self::files( $id, $meta ) as $file ) {
			$copy = $file . '.webp';
			$name = wp_basename( $file );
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
			$made[ wp_basename( $file ) ] = self::stamp( $file );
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
	 * Uploaded in the last two days? When the sizes of all old pictures are made again, their copies come at night.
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
	public static function plan( $seconds ) {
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
	public static function queue( $max ) {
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
		if ( ! GuardNgin_Schedule::may( self::HOOK ) ) {
			return;
		}
		$pause = MINUTE_IN_SECONDS;
		if ( GuardNgin_Schedule::is_night() && GuardNgin_Lock::pooled() ) {
			$pause = GuardNgin_Schedule::BREATH;
			GuardNgin_Schedule::follow();
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::plan( 2 * MINUTE_IN_SECONDS );
			return;
		}
		$start             = microtime( true );
		self::$did['full'] = false;
		wp_raise_memory_limit( 'image' );
		// PHP can be killed while a disk is tested.
		GuardNgin_Old_Pictures::release();
		try {
			if ( '' === GuardNgin_Rules::sending() && self::queue( 1 ) ) {
				// Nobody has tested yet whether browsers get the copies.
				GuardNgin_Fixes::apply( 'webp-rule', 'automatic' );
				if ( 'yes' === GuardNgin_Rules::sending() ) {
					// The test took its time. The pictures come in the next run.
					self::plan( $pause );
					return;
				}
			}
			foreach ( self::queue( 20 ) as $id ) {
				if ( ! self::work( $id, $start ) || microtime( true ) - $start > min( self::SECONDS / 2, GuardNgin_Schedule::seconds() ) ) {
					break;
				}
			}
			if ( self::$did['full'] ) {
				GuardNgin_Old_Pictures::full();
			}
		} finally {
			GuardNgin_Lock::give( $lock );
		}
		if ( self::queue( 1 ) ) {
			self::plan( self::$did['full'] ? HOUR_IN_SECONDS : $pause );
		}
	}

	/**
	 * Go on with one attachment.
	 *
	 * @param int    $id    Attachment.
	 * @param float  $start Start of this run.
	 * @param string $row   QUEUE = new upload, OLD = old picture.
	 * @return bool False when the time of this run is up.
	 */
	public static function work( $id, $start, $row = self::QUEUE ) {
		$place = get_post_meta( $id, $row, true );
		$files = 'yes' === GuardNgin_Rules::sending() ? self::files( $id ) : array(); // Copies that nobody gets only fill the disk.
		$place = is_array( $place ) ? $place : array( 'n' => 0, 'tries' => 0 );
		while ( isset( $files[ $place['n'] ] ) ) {
			$file = $files[ $place['n'] ];
			if ( is_file( $file . '.webp' ) ) {
				// There already, also when something else made it.
				++$place['n'];
				$place['tries'] = 0;
				continue;
			}
			$name = wp_basename( $file );
			$why  = self::leave_out( $file );
			$key  = self::LEFT;
			if ( ! $why && self::OLD === $row && ! is_writable( dirname( $file ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$why = 'PHP may not write in its folder';
			}
			if ( ! $why && self::too_big( $file ) ) {
				$why = 'too many pixels for this server';
			}
			if ( ! $why && $place['tries'] >= self::TRIES ) {
				$why = 'PHP stopped, or its folder did not take the file';
				$key = self::FAILED;
				// PHP can stop between writing and moving.
				if ( is_file( $file . '.webp.gn-tmp' ) ) {
					unlink( $file . '.webp.gn-tmp' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
			}
			if ( ! $why ) {
				if ( microtime( true ) - $start >= GuardNgin_Schedule::seconds() || ! self::fits( $file, microtime( true ) - $start ) ) {
					// No time for this one. The next run starts with it.
					return false;
				}
				// Written before the work: when PHP dies here, this file is not tried for ever.
				++$place['tries'];
				update_post_meta( $id, $row, $place );
				$time = microtime( true );
				try {
					if ( self::webp( $file ) ) {
						self::remember( $id, $file );
					}
					self::note( $id, self::FAILED, $name );
				} catch ( GuardNgin_Write_Error $e ) {
					// Later again. A full disk is not the fault of the picture, so it costs no try.
					if ( self::is_full( $file ) ) {
						self::$did['full'] = true;
						--$place['tries'];
						update_post_meta( $id, $row, $place );
					}
					return false;
				} catch ( GuardNgin_No_Room $e ) {
					$need = 2 * $e->getCode();
					if ( $need <= GuardNgin_Old_Pictures::MOST && ( self::$did['bytes'] || self::$did['last'] || self::$did['asked'] < $need ) ) {
						// The next part starts with it, and proves enough space.
						self::$did['need'] = $need;
						--$place['tries'];
						update_post_meta( $id, $row, $place );
						return false;
					}
					$why = 'its copy is too large for this slow server';
				} catch ( GuardNgin_Changed $e ) {
					// Somebody replaced or deleted it at this moment: later again.
					return false;
				} catch ( Throwable $e ) {
					$why = 'cannot be read';
					$key = self::FAILED;
				} finally {
					++self::$did['files'];
					self::$did['size']    += self::size( $file );
					self::$did['seconds'] += microtime( true ) - $time;
				}
			}
			if ( $why && is_file( $file ) ) {
				self::note( $id, $key, $name, $why );
			}
			++$place['n'];
			$place['tries'] = 0;
			update_post_meta( $id, $row, $place );
		}
		delete_post_meta( $id, $row );
		if ( 'yes' === GuardNgin_Rules::sending() ) {
			GuardNgin_Old_Pictures::count( $id );
		}
		return true;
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
		$out  = array( wp_basename( $main ) );
		foreach ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array() as $size ) {
			$out[] = isset( $size['file'] ) ? $size['file'] : '';
		}
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
			$out[] = isset( $size['file'] ) ? $size['file'] : '';
		}
		$out[] = isset( $meta['original_image'] ) ? $meta['original_image'] : '';
		$list  = array();
		foreach ( array_unique( $out ) as $name ) {
			if ( $main && wp_basename( $name ) === $name && preg_match( '~\.(jpe?g|png)$~i', $name ) ) {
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
	 * @throws GuardNgin_Changed When the picture was replaced or deleted in the meantime.
	 */
	public static function webp( $file ) {
		$to = $file . '.webp';
		if ( file_exists( $to ) || is_link( $to ) ) {
			return false;
		}
		$was  = self::stamp( $file );
		$made = self::save( $file, $to, self::encode( $file ) );
		clearstatcache( true, $file );
		if ( ! is_file( $file ) || self::stamp( $file ) !== $was ) {
			if ( $made ) {
				unlink( $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- it shows the picture from before.
			}
			throw new GuardNgin_Changed( 'changed' );
		}
		self::$did['bytes'] += $made ? filesize( $to ) : 0;
		return $made;
	}

	/**
	 * Write the copy, look at the result, then move it to its place in one step.
	 *
	 * @param string $from Picture.
	 * @param string $to   Its copy.
	 * @param string $data Content of the copy.
	 * @return bool False when it is not at least 10% smaller.
	 * @throws GuardNgin_No_Room When it is larger than what may be written now.
	 * @throws GuardNgin_Write_Error When the disk does not take it.
	 * @throws RuntimeException When the new picture is not right.
	 */
	private static function save( $from, $to, $data ) {
		clearstatcache( true, $from );
		if ( '' === $data || strlen( $data ) > self::GAIN * filesize( $from ) ) {
			return false;
		}
		if ( null !== self::$did['room'] && self::$did['bytes'] + strlen( $data ) > self::$did['room'] ) {
			throw new GuardNgin_No_Room( 'no room', strlen( $data ) );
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
			if ( file_exists( $to ) ) {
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
	 * Read a picture completely and make WebP of it.
	 *
	 * @param string $file Path.
	 * @return string WebP.
	 * @throws RuntimeException When it cannot be read.
	 */
	private static function encode( $file ) {
		$engine = self::engine();
		$source = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! self::complete( $source ) ) {
			throw new RuntimeException( 'the end is missing' );
		}
		if ( 'imagick' === $engine ) {
			$i = new Imagick();
			$i->readImageBlob( $source );
			$i->setImageFormat( 'webp' );
			$i->setImageCompressionQuality( self::WEBP );
			$icc = $i->getImageProfiles( 'icc', true );
			$i->stripImage();
			foreach ( $icc as $name => $profile ) {
				$i->profileImage( $name, $profile );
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
		$ok   = imagewebp( $i, null, self::WEBP );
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
	 * Head of a JPEG: rotation and colour profile. No PHP extension is needed for it.
	 *
	 * @param string $file    Path, or the picture itself.
	 * @param bool   $is_data It is the picture itself.
	 * @return array turn, icc, scan (start of the picture itself, 0 = none).
	 */
	public static function jpeg( $file, $is_data = false ) {
		$out  = array( 'turn' => 1, 'icc' => '', 'scan' => 0 );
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
			if ( 0xE1 === $mark && 0 === strpos( $part, "Exif\0\0" ) ) {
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
	 * Remember a picture that was left out or failed. An older note about the same file goes.
	 *
	 * @param int    $id   Attachment.
	 * @param string $key  LEFT or FAILED.
	 * @param string $name File.
	 * @param string $why  Reason, empty = all is well now.
	 */
	private static function note( $id, $key, $name, $why = '' ) {
		$was  = array_filter( (array) get_post_meta( $id, $key, true ) );
		$list = array();
		foreach ( $was as $text ) {
			if ( 0 !== strpos( $text, $name . ': ' ) ) {
				$list[] = $text;
			}
		}
		if ( $why ) {
			$list[] = $name . ': ' . $why;
		}
		self::notes( $id, $key, $was, array_slice( $list, 0, 20 ) );
	}

	/**
	 * Save the notes when they are not the same any more.
	 *
	 * @param int    $id   Attachment.
	 * @param string $key  LEFT or FAILED.
	 * @param array  $was  Notes until now.
	 * @param array  $list New notes.
	 */
	private static function notes( $id, $key, $was, $list ) {
		if ( ! $list && $was ) {
			delete_post_meta( $id, $key );
		} elseif ( $list !== $was ) {
			update_post_meta( $id, $key, $list );
		}
	}

	/**
	 * Was a file of this picture marked as failed by an older version, maybe only because the disk was full? The note
	 * goes. Newer notes say something else, so this happens once.
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	public static function again( $id ) {
		$was  = array_filter( (array) get_post_meta( $id, self::FAILED, true ) );
		$list = array();
		foreach ( $was as $text ) {
			if ( substr( $text, -strlen( self::BEFORE ) ) !== self::BEFORE ) {
				$list[] = $text;
			}
		}
		self::notes( $id, self::FAILED, $was, $list );
		return count( $list ) < count( $was );
	}

	/**
	 * A copy could not be written. Is the disk full, or is it only this file or its folder? Another file, at least as
	 * large, in uploads tells it.
	 *
	 * @param string $file Picture.
	 * @return bool
	 */
	private static function is_full( $file ) {
		$n = min( GuardNgin_Old_Pictures::MOST, MB_IN_BYTES * (int) ceil( filesize( $file ) / MB_IN_BYTES ) );
		return is_writable( wp_get_upload_dir()['basedir'] ) && false === GuardNgin_Old_Pictures::prove( $n, $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions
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

/**
 * The copy is larger than what may be written now. Its code is the number of bytes.
 */
class GuardNgin_No_Room extends RuntimeException {}

/**
 * The picture is not the same any more.
 */
class GuardNgin_Changed extends RuntimeException {}
