<?php
/**
 * What several files of tests use: make pictures and attachments.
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
