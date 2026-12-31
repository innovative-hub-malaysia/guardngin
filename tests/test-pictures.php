<?php
/**
 * Tests of the pictures: real files in a temporary folder.
 *
 * @package GuardNgin
 */

$GLOBALS['uploads'] = str_replace( '\\', '/', realpath( sys_get_temp_dir() ) ) . '/guardngin-tests-pictures-' . getmypid();

/**
 * Make a picture with some detail, with the library that this PHP has.
 *
 * @param string $name File in uploads.
 * @param int    $w    Width.
 * @param int    $h    Height.
 * @param int    $q    Quality.
 * @return string Path.
 */
function picture( $name, $w = 400, $h = 300, $q = 95 ) {
	$file = $GLOBALS['uploads'] . '/' . $name;
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	mt_srand( 7 );
	$png = '.png' === strtolower( substr( $name, -4 ) );
	if ( function_exists( 'imagecreatetruecolor' ) ) {
		$i = imagecreatetruecolor( $w, $h );
		if ( $png ) {
			imagealphablending( $i, false );
			imagesavealpha( $i, true );
			imagefill( $i, 0, 0, imagecolorallocatealpha( $i, 0, 0, 0, 127 ) );
		}
		for ( $n = 0; $n < 300; $n++ ) {
			imagefilledellipse( $i, mt_rand( 0, $w ), mt_rand( 0, $h ), mt_rand( 5, 60 ), mt_rand( 5, 60 ), imagecolorallocate( $i, mt_rand( 0, 255 ), mt_rand( 0, 255 ), mt_rand( 0, 255 ) ) );
		}
		for ( $n = 0; $png && $n < $w * $h; $n++ ) {
			$c = mt_rand( 0, 60 );
			imagesetpixel( $i, $n % $w, intdiv( $n, $w ), imagecolorallocatealpha( $i, 100 + $c, 90 + $c, 80 + $c, $n % $w < 100 ? 127 : 0 ) );
		}
		$png ? imagepng( $i, $file ) : imagejpeg( $i, $file, $q );
	} else {
		$i = new Imagick();
		$i->newPseudoImage( $w, $h, 'plasma:fractal' );
		$i->setImageFormat( $png ? 'png' : 'jpeg' );
		$i->setImageCompressionQuality( $q );
		$i->writeImage( $file );
	}
	return $file;
}

/**
 * Make an attachment.
 *
 * @param int    $id   Id.
 * @param string $main File.
 * @param array  $meta Data.
 * @param int    $age  Seconds since the upload.
 */
function attachment( $id, $main, $meta = array(), $age = 60 ) {
	$GLOBALS['posts'][ $id ]    = array( 'type' => '.png' === substr( $main, -4 ) ? 'image/png' : 'image/jpeg', 'time' => time() - $age );
	$GLOBALS['postmeta'][ $id ] = array( '_wp_attached_file' => $main, '_wp_attachment_metadata' => $meta );
}

/**
 * One group with an empty folder and default settings.
 *
 * @param string   $name Group.
 * @param callable $run  Tests.
 */
function pictures( $name, $run ) {
	wipe( $GLOBALS['uploads'] );
	mkdir( $GLOBALS['uploads'] );
	$GLOBALS['postmeta'] = array();
	$GLOBALS['cron']     = array();
	group(
		"pictures $name",
		static function () use ( $run ) {
			$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'upload_files' ) );
			GuardNgin_Rules::set_sending( 'yes' );
			$run();
		}
	);
	wipe( $GLOBALS['uploads'] );
}

$P = 'GuardNgin_Pictures';
if ( ! $P::engine() ) {
	echo "SKIPPED pictures: this PHP has no imagick or gd with WebP\n";
	return;
}

pictures( 'upload', static function () use ( $P ) {
	$file = picture( '2026/12/a.jpg' );
	picture( '2026/12/a-150x100.jpg', 150, 100, 82 );
	$was = md5_file( $file );
	attachment( 5, '2026/12/a.jpg', array( 'sizes' => array( 'thumbnail' => array( 'file' => 'a-150x100.jpg' ), 'bad' => array( 'file' => '../../x.jpg' ) ) ) );
	same( 'pictures upload keeps the data', array( 'x' => 1 ), $P::uploaded( array( 'x' => 1 ), 5 ) );
	same( 'pictures upload makes nothing by itself', false, is_file( "$file.webp" ) );
	same( 'pictures planned', true, (bool) wp_next_scheduled( $P::HOOK ) );
	same( 'pictures no path outside the folder', 2, count( $P::files( 5 ) ) );
	$P::run();
	same( 'pictures copy', array( IMAGETYPE_WEBP, 400, 300 ), array( getimagesize( "$file.webp" )[2], getimagesize( "$file.webp" )[0], getimagesize( "$file.webp" )[1] ) );
	same( 'pictures copy is smaller', true, filesize( "$file.webp" ) <= 0.9 * filesize( $file ) );
	same( 'pictures the original did not change', $was, md5_file( $file ) );
	same( 'pictures queue is empty', '', get_post_meta( 5, $P::QUEUE ) );
	same( 'pictures lock is free', array(), $GLOBALS['wpdb']->rows );
	// Second run.
	file_put_contents( "$file.webp", 'mine' );
	$P::uploaded( array(), 5 );
	$P::run();
	same( 'pictures an existing copy stays', 'mine', file_get_contents( "$file.webp" ) );
	same( 'pictures no leftovers', array(), glob( $GLOBALS['uploads'] . '/2026/12/*.gn-tmp' ) );
	GuardNgin_Settings::save( array( 'webp' => 0 ) );
	$P::uploaded( array(), 5 );
	same( 'pictures switched off', '', get_post_meta( 5, $P::QUEUE ) );
} );

pictures( 'png', static function () use ( $P ) {
	$file = picture( 'a.png' );
	$was  = md5_file( $file );
	attachment( 5, 'a.png' );
	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	$P::uploaded( array(), 5 );
	$P::run();
	same( 'pictures png copy, png itself never changed', array( true, $was ), array( is_file( "$file.webp" ), md5_file( $file ) ) );
	if ( function_exists( 'imagecreatefromwebp' ) ) {
		$i = imagecreatefromwebp( "$file.webp" );
		same( 'pictures transparency stays', array( 127, 0 ), array( imagecolorat( $i, 50, 150 ) >> 24, imagecolorat( $i, 300, 150 ) >> 24 ) );
	}
} );

pictures( 'shrink', static function () use ( $P ) {
	$file = picture( 'big.jpg', 900, 700, 97 );
	chmod( $file, 0640 );
	$old = filesize( $file );
	attachment( 5, 'big.jpg', array( 'filesize' => $old ) );
	same( 'pictures shrink is off at first', 0, GuardNgin_Settings::get( 'shrink' ) );
	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	$P::uploaded( array(), 5 );
	$P::run();
	clearstatcache();
	$new = filesize( $file );
	same( 'pictures smaller, same pixels, same rights', array( true, 900, 700, 0640 ), array( $new <= 0.9 * $old, getimagesize( $file )[0], getimagesize( $file )[1], fileperms( $file ) & 0777 ) );
	same( 'pictures quality now', $P::JPEG, $P::jpeg( $file )['quality'] );
	same( 'pictures size in the data', $new, wp_get_attachment_metadata( 5 )['filesize'] );
	same( 'pictures no backup copy', array( 'big.jpg', 'big.jpg.webp' ), array_values( array_diff( scandir( $GLOBALS['uploads'] ), array( '.', '..' ) ) ) );
	$was = md5_file( $file );
	$P::uploaded( array(), 5 );
	$P::run();
	same( 'pictures never compressed twice', $was, md5_file( $file ) );

	$file = picture( 'old.jpg', 900, 700, 97 );
	$was  = md5_file( $file );
	attachment( 6, 'old.jpg', array(), 30 * 86400 );
	$P::uploaded( array(), 6 );
	$P::run();
	same( 'pictures an old upload is not touched', array( $was, false ), array( md5_file( $file ), is_file( "$file.webp" ) ) );

	picture( 'cam-scaled.jpg', 400, 300, 82 );
	$raw = picture( 'cam.jpg', 900, 700, 97 );
	attachment( 7, 'cam-scaled.jpg', array( 'original_image' => 'cam.jpg' ) );
	$P::uploaded( array(), 7 );
	$P::run();
	same( 'pictures shrinks the uploaded file behind -scaled', $P::JPEG, $P::jpeg( $raw )['quality'] );
} );

pictures( 'left out', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	foreach ( array( 'a.jpg' => false, 'gravity_forms/a.jpg' => true, 'x/elementor/forms/a.jpg' => true, 'my-backup-1/a.jpg' => true, 'cache/a.jpg' => true, '2026/a-unsmushed.jpg' => true, 'a.bk.jpg' => true, 'backup-room.jpg' => false, '../wp-config.jpg' => true ) as $f => $want ) {
		same( "pictures protected $f", $want, $P::is_protected( "$up/$f" ) );
	}
	same( 'pictures protected outside', true, $P::is_protected( '/etc/x.jpg' ) );

	$jpg  = file_get_contents( picture( 'plain.jpg' ) );
	$exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
	file_put_contents( "$up/turned.jpg", "\xFF\xD8\xFF\xE1" . pack( 'n', strlen( $exif ) + 2 ) . $exif . substr( $jpg, 2 ) );
	same( 'pictures turned', 'turned by its EXIF data', $P::leave_out( "$up/turned.jpg" ) );
	same( 'pictures plain', '', $P::leave_out( "$up/plain.jpg" ) );
	$png = file_get_contents( picture( 'plain.png' ) );
	$act = pack( 'NN', 1, 0 );
	file_put_contents( "$up/moves.png", substr( $png, 0, 33 ) . pack( 'N', 8 ) . 'acTL' . $act . pack( 'N', crc32( 'acTL' . $act ) ) . substr( $png, 33 ) );
	same( 'pictures animated', 'animated PNG', $P::leave_out( "$up/moves.png" ) );
	copy( "$up/plain.png", "$up/wrong.jpg" );
	same( 'pictures wrong name', 'another type than its name says', $P::leave_out( "$up/wrong.jpg" ) );
	// Four colours: the head is enough.
	file_put_contents( "$up/cmyk.jpg", "\xFF\xD8\xFF\xC0\0\x14\x08\0\x10\0\x10\x04\x01\x11\0\x02\x11\0\x03\x11\0\x04\x11\0\xFF\xD9" );
	same( 'pictures cmyk', 'CMYK colours', $P::leave_out( "$up/cmyk.jpg" ) );

	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	$was = md5_file( "$up/turned.jpg" );
	attachment( 5, 'turned.jpg' );
	$P::uploaded( array(), 5 );
	$P::run();
	same( 'pictures turned is listed and not changed', array( array( 'turned.jpg: turned by its EXIF data' ), $was, false ), array( get_post_meta( 5, $P::LEFT ), md5_file( "$up/turned.jpg" ), is_file( "$up/turned.jpg.webp" ) ) );
} );

pictures( 'broken', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	$jpg = file_get_contents( picture( 'x.jpg', 900, 700, 97 ) );
	foreach ( array( 'half.jpg' => substr( $jpg, 0, 60000 ), 'text.jpg' => 'not a picture', 'empty.jpg' => '' ) as $name => $data ) {
		file_put_contents( "$up/$name", $data );
		attachment( 9, $name );
		$P::uploaded( array(), 9 );
		$P::run();
		same( "pictures $name is reported and stays", array( array( "$name: cannot be read" ), md5( $data ), false, '' ), array( get_post_meta( 9, $P::FAILED ), md5_file( "$up/$name" ), is_file( "$up/$name.webp" ), get_post_meta( 9, $P::QUEUE ) ) );
	}
	attachment( 10, 'gone.jpg' );
	$P::uploaded( array(), 10 );
	$P::run();
	same( 'pictures a file that is gone is no failure', array( '', '' ), array( get_post_meta( 10, $P::FAILED ), get_post_meta( 10, $P::QUEUE ) ) );
} );

pictures( 'disk', static function () use ( $P ) {
	$file = picture( 'd/a.jpg', 900, 700, 97 );
	$was  = md5_file( $file );
	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	attachment( 5, 'd/a.jpg' );
	$P::uploaded( array(), 5 );
	chmod( dirname( $file ), 0555 );
	if ( ! is_writable( dirname( $file ) ) ) {
		$P::run();
		same( 'pictures disk: tried again later', array( 1, true ), array( get_post_meta( 5, $P::QUEUE )['tries'], (bool) wp_next_scheduled( $P::HOOK ) ) );
		for ( $i = 0; $i < 8; $i++ ) {
			$P::run();
		}
		same( 'pictures disk: not for ever', array( array( 'a.jpg: PHP stopped, or the file could not be written' ), '' ), array( get_post_meta( 5, $P::FAILED ), get_post_meta( 5, $P::QUEUE ) ) );
	}
	chmod( dirname( $file ), 0777 );
	same( 'pictures disk: original is safe', array( $was, array( 'a.jpg' ) ), array( md5_file( $file ), array_values( array_diff( scandir( dirname( $file ) ), array( '.', '..' ) ) ) ) );
} );

pictures( 'time', static function () use ( $P ) {
	$file = picture( 'a.jpg' );
	attachment( 5, 'a.jpg' );
	$P::uploaded( array(), 5 );
	same( 'pictures no time left', false, $P::work( 5, microtime( true ) - $P::SECONDS ) );
	same( 'pictures nothing was made, nothing was lost', array( false, 0 ), array( is_file( "$file.webp" ), get_post_meta( 5, $P::QUEUE )['tries'] ) );
	same( 'pictures next run', true, $P::work( 5, microtime( true ) ) );
	same( 'pictures made now', true, is_file( "$file.webp" ) );
	// 40 million pixels: only the head.
	$png = file_get_contents( picture( 'h.png', 20, 20 ) );
	file_put_contents( $GLOBALS['uploads'] . '/huge.png', substr( $png, 0, 16 ) . pack( 'NN', 8000, 5000 ) . substr( $png, 24 ) );
	attachment( 6, 'huge.png' );
	$P::uploaded( array(), 6 );
	$P::run();
	same( 'pictures too many pixels', array( 'huge.png: too many pixels for this server' ), get_post_meta( 6, $P::LEFT ) );
	attachment( 5, 'a.jpg' );
	unlink( "$file.webp" );
	$P::uploaded( array(), 5 );
	$lock = GuardNgin_Lock::take();
	$P::run();
	same( 'pictures wait for the lock', array( false, true ), array( is_file( "$file.webp" ), (bool) wp_next_scheduled( $P::HOOK ) ) );
	GuardNgin_Lock::give( $lock );
} );

pictures( 'other plugin', static function () use ( $P ) {
	$file = picture( 'a.jpg' );
	attachment( 5, 'a.jpg' );
	$GLOBALS['options']['active_plugins'] = array( 'wp-rocket/wp-rocket.php', 'resmushit-image-optimizer/resmushit.php' );
	$P::uploaded( array(), 5 );
	same( 'pictures quiet at the upload', '', get_post_meta( 5, $P::QUEUE ) );
	$GLOBALS['options']['active_plugins'] = array();
	$P::uploaded( array(), 5 );
	$GLOBALS['options']['active_plugins'] = array( 'imagify/imagify.php' );
	$P::run();
	same( 'pictures quiet in the timed job', array( '', false ), array( get_post_meta( 5, $P::QUEUE ), is_file( "$file.webp" ) ) );
	$items = GuardNgin_Check_Pictures::plugins();
	same( 'pictures plugin is a recommendation', array( 'tip', '', true ), array( $items[0]['status'], $items[0]['fix'], false !== strpos( $items[0]['title'], 'Imagify' ) ) );
} );

pictures( 'delete', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	foreach ( array( 'a.jpg', 'a-1.jpg', 'keep.jpg', 'own.jpg' ) as $f ) {
		picture( $f, 20, 20 );
		file_put_contents( "$up/$f.webp", 'w' );
	}
	attachment( 5, 'a.jpg', array( 'sizes' => array( 's' => array( 'file' => 'a-1.jpg' ), 'k' => array( 'file' => 'keep.jpg' ), 'o' => array( 'file' => 'own.jpg' ) ) ) );
	attachment( 6, 'own.jpg.webp' );
	$P::deleting( 5 );
	unlink( "$up/a.jpg" );
	unlink( "$up/a-1.jpg" );
	unlink( "$up/own.jpg" );
	$P::deleted();
	same( 'pictures delete only copies of what is gone', array( false, false, true, true ), array( is_file( "$up/a.jpg.webp" ), is_file( "$up/a-1.jpg.webp" ), is_file( "$up/keep.jpg.webp" ), is_file( "$up/own.jpg.webp" ) ) );
} );

pictures( 'check', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	$j  = 'GuardNgin_Check_Pictures';
	foreach ( array( 'webp,other,1' => 'ok', 'webp,webp,1' => 'ask', 'other,other,1' => 'ask', 'other,other,0' => 'ask', 'error,error,1' => 'info' ) as $in => $want ) {
		list( $a, $b, $rule ) = explode( ',', $in );
		same( "pictures served $in", $want, $j::judge_served( $a, $b, (bool) $rule )['status'] );
	}
	foreach ( array( 30, 60, 75, 82, 90, 95 ) as $q ) {
		same( "pictures reads quality $q", $q, $P::jpeg( picture( 'q.jpg', 60, 60, $q ) )['quality'] );
	}
	unlink( "$up/q.jpg" );
	picture( '1.jpg' );
	picture( '2.jpg' );
	picture( '3-unsmushed.jpg' );
	file_put_contents( "$up/3-unsmushed.gif", 'x' );
	picture( 'wpforms/4.jpg' );
	$GLOBALS['options']['active_plugins'] = array( 'resmushit-image-optimizer/resmushit.php' );
	$job                                  = new GuardNgin_Job();
	$n                                    = 0;
	do {
		GuardNgin_Job::clock( 0 );
		$items = $j::uploads( $job );
	} while ( null === $items && ++$n < 30 );
	GuardNgin_Job::clock( null );
	$by = array_column( $items, null, 'id' );
	same( 'pictures counted in pieces', array( true, 'Pictures without a WebP copy: 2 of 2' ), array( $n > 3, $by['pictures-webp']['title'] ) );
	same( 'pictures resmushit line', array( 'info', 'resmushit-off', 1 ), array( $by['pictures-resmushit']['status'], $by['pictures-resmushit']['fix'], preg_match( '~originals: 2$~', $by['pictures-resmushit']['title'] ) ) );
	same( 'pictures the button never runs by itself', false, GuardNgin_Fixes::all()['resmushit-off']['auto'] );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'pictures nothing to switch off', false, GuardNgin_Fixes::apply( 'resmushit-off' )['ok'] );
} );

pictures( 'B4 visitors', static function () use ( $P ) {
	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	$file = picture( 'a.jpg', 900, 700, 97 );
	$was  = md5_file( $file );
	foreach ( array( 'a visitor' => array( 0, array(), '0' ), 'a customer' => array( 20, array( 'read' ), '20' ), 'the picture of a visitor, sizes made again by staff' => array( 1, array( 'upload_files' ), '0' ), 'of a customer' => array( 1, array( 'upload_files' ), '20' ), 'a form that writes under the name of staff' => array( 0, array(), '1' ) ) as $name => $x ) {
		attachment( 5, 'a.jpg' );
		$GLOBALS['posts'][5]['post_author'] = $x[2];
		$GLOBALS['stub_user']               = array( 'id' => $x[0], 'caps' => $x[1] );
		$P::uploaded( array(), 5 );
		$P::run();
		same( "pictures B4 $name", array( $was, false, '' ), array( md5_file( $file ), is_file( "$file.webp" ), get_post_meta( 5, $P::QUEUE ) ) );
	}
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'upload_files' ) );
	$P::uploaded( array(), 5 );
	$P::run();
	same( 'pictures B4 staff', true, is_file( "$file.webp" ) );
} );

pictures( 'A3 replaced', static function () use ( $P ) {
	$file = picture( 'a.jpg' );
	$size = picture( 'a-150x100.jpg', 150, 100 );
	$meta = array( 'sizes' => array( 's' => array( 'file' => 'a-150x100.jpg' ) ) );
	attachment( 5, 'a.jpg', $meta );
	$P::uploaded( $meta, 5 );
	$P::run();
	$copy = md5_file( "$file.webp" );
	$P::uploaded( $meta, 5 );
	same( 'pictures A3 the same picture keeps its copy', $copy, md5_file( "$file.webp" ) );
	$P::run();
	// A month later: another picture with the same name, and a time that is older than the copy.
	$GLOBALS['posts'][5]['time'] = time() - 30 * 86400;
	picture( 'a.jpg', 500, 300 );
	touch( $file, time() - 86400 );
	clearstatcache();
	$P::uploaded( $meta, 5 );
	same( 'pictures A3 the wrong copy is gone at once', array( false, true ), array( is_file( "$file.webp" ), is_file( "$size.webp" ) ) );
	$P::run();
	same( 'pictures A3 the new copy shows the new picture', 500, getimagesize( "$file.webp" )[0] );
	// The new one is so small that no copy is worth it.
	picture( 'a.jpg', 8, 8, 10 );
	$P::uploaded( $meta, 5 );
	$P::run();
	same( 'pictures A3 no copy is better than a wrong one', true, ! is_file( "$file.webp" ) || 8 === getimagesize( "$file.webp" )[0] );

	// A copy that something else made: only a newer picture counts.
	$other = picture( 'b.jpg' );
	file_put_contents( "$other.webp", 'theirs' );
	touch( $other, time() - 100 );
	attachment( 6, 'b.jpg', array(), 30 * 86400 );
	$P::uploaded( array(), 6 );
	same( 'pictures A3 their copy stays', 'theirs', file_get_contents( "$other.webp" ) );
	touch( "$other.webp", time() - 200 );
	clearstatcache();
	$P::uploaded( array(), 6 );
	same( 'pictures A3 their old copy goes', false, is_file( "$other.webp" ) );

	// GuardNgin makes the picture itself smaller: that is not "replaced".
	GuardNgin_Settings::save( array( 'shrink' => 1 ) );
	$big = picture( 'c.jpg', 900, 700, 97 );
	attachment( 7, 'c.jpg' );
	$P::uploaded( array(), 7 );
	$P::run();
	touch( "$big.webp", time() - 50 );
	$was = md5_file( "$big.webp" );
	$P::uploaded( array(), 7 );
	same( 'pictures A3 our own smaller picture keeps its copy', $was, is_file( "$big.webp" ) ? md5_file( "$big.webp" ) : '' );
} );
