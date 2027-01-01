<?php
/**
 * Tests of the word "image": a person reads it everywhere, and "picture" nowhere. Names in the code, and the titles that are saved and
 * compared, stay as they are.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';
require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';

/** The old word as a word, not as a part of a name such as pictures-webp, old_pictures or picture.jpg. */
const IMAGE_OLD = '~(?<![\w/:.-])pictures?(?![\w/:-]|\.\w)~i';

/** Sentences of the code that have it with a reason, and nobody reads them like this. */
const IMAGE_NOT = array(
	// A line of our rule in uploads/.htaccess. With another word every rule on every website would be an old one, and written again.
	'# Send the WebP copy (picture.jpg.webp) when it exists and the browser can read it',
	// They read a title, or a detail that a version before 1.5.2 has saved.
	'~^(\d+) of (\d+) pictures ~',
	'~(?:^|\. )(\d+) of \d+ (?:images|pictures) waits?\.~',
	'~(he sizes of \d+) pictures( are made| again and again)~',
	// Parts of titles, put together and tested below.
	' picture is',
	' pictures are',
	'one picture',
	' pictures',
);

/**
 * Every text in a file of PHP that is more than a name.
 *
 * @param string $file File.
 * @return array
 */
function image_texts( $file ) {
	$out = array();
	foreach ( token_get_all( file_get_contents( $file ) ) as $t ) {
		if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
			$text = T_CONSTANT_ENCAPSED_STRING === $t[0] ? stripslashes( substr( $t[1], 1, -1 ) ) : $t[1];
			if ( false !== strpos( $text, ' ' ) || preg_match( '~^Pictures?$~', $text ) ) {
				$out[] = T_CONSTANT_ENCAPSED_STRING === $t[0] && "'" === $t[1][0] ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), substr( $t[1], 1, -1 ) ) : $text;
			}
		}
	}
	return $out;
}

/**
 * The files of the plugin.
 *
 * @param string $end Ending.
 * @return array
 */
function image_files( $end ) {
	$out = array();
	foreach ( array( '', 'admin/', 'assets/', 'includes/', 'includes/checks/' ) as $dir ) {
		$out = array_merge( $out, (array) glob( GUARDNGIN_DIR . $dir . '*.' . $end ) );
	}
	return $out;
}

group( 'image: every text in the code', static function () {
	$all  = array();
	$left = array();
	foreach ( image_files( 'php' ) as $file ) {
		foreach ( image_texts( $file ) as $text ) {
			$all[] = $text;
			// The table itself has both words, side by side.
			if ( preg_match( IMAGE_OLD, GuardNgin_Words::image( $text ) ) && ! in_array( $text, IMAGE_NOT, true ) ) {
				$left[] = basename( $file ) . ': ' . $text;
			}
		}
	}
	same( 'image: the files were read', true, count( $all ) > 5000 );
	same( 'image: no sentence has the old word', array(), $left );
	same( 'image: no exception that nobody needs any more', array(), array_values( array_diff( IMAGE_NOT, $all ) ) );
	same( 'image: no line of the table that nobody needs any more', array(), array_values( array_filter( array_keys( GuardNgin_Words::IMAGE ), static function ( $old ) use ( $all ) {
		// Once in the table, and once in the code, or saved by an older version.
		return ! preg_match( '~^(?:Tested on the|are refused now|Pictures and |another plugin works|the old pictures of|the picture of|an old picture of| picture is| pictures are|he sizes of)~', $old ) && count( array_filter( $all, static function ( $text ) use ( $old ) {
			return false !== strpos( $text, $old );
		} ) ) < 2;
	} ) ) );
	foreach ( array_merge( image_files( 'js' ), image_files( 'css' ) ) as $file ) {
		$text = preg_replace( array( '~/\*.*?\*/~s', '~^\s*//.*$~m' ), '', file_get_contents( $file ) );
		same( 'image: ' . basename( $file ), 0, preg_match( '~[\'"][^\'"\n]*(?:\bPictures?\b| pictures?\b|\bpictures? )~', $text ) );
	}
} );

group( 'image: the words of the points', static function () {
	$table = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true );
	$left  = array();
	$old   = array();
	foreach ( $table['rows'] as $row ) {
		foreach ( $row['titles'] as $title ) {
			if ( preg_match( IMAGE_OLD, $title ) ) {
				$old[ $title ] = $row;
			}
		}
		unset( $row['ids'], $row['titles'] );
		array_walk_recursive( $row, static function ( $text ) use ( &$left ) {
			preg_match( IMAGE_OLD, (string) $text ) && $left[] = $text;
		} );
	}
	foreach ( array( 'buttons', 'asks' ) as $part ) {
		array_walk_recursive( $table[ $part ], static function ( $text ) use ( &$left ) {
			preg_match( IMAGE_OLD, (string) $text ) && $left[] = $text;
		} );
	}
	same( 'image: words.json', array( array(), 'Images' ), array( $left, GuardNgin_Words::area( 'pictures' ) ) );
	same( 'image: the list still has the titles of the checks', true, count( $old ) > 15 );
	foreach ( $old as $title => $row ) {
		$title = str_replace( array( '{n}', '{what}' ), array( '12', 'x' ), $title );
		$id    = explode( ' (', $row['ids'][0] )[0];
		$say   = GuardNgin_Words::look( $id, $title );
		same( "image: known by its old title, and shown with the new word: $title", array( true, 0, 0 ), array( $say['known'], preg_match( IMAGE_OLD, $say['text'] . $say['means'] ), preg_match( IMAGE_OLD, GuardNgin_Words::plain( $title ) ) ) );
	}
} );

group( 'image: titles that are put together', static function () {
	$n    = array( 'all' => 128, 'done' => 20, 'copies' => 13, 'left' => 0, 'before' => 6e6, 'after' => 2e6, 'disk' => 2e6 );
	$seen = array();
	foreach ( array( $n, array( 'left' => 1 ) + $n, array( 'left' => 7 ) + $n, array( 'all' => null ) + $n ) as $one ) {
		foreach ( GuardNgin_Check_Pictures::judge_progress( $one, GuardNgin_Old_Pictures::state() ) as $i ) {
			$seen[ $i['id'] ][] = GuardNgin_Words::plain( $i['title'] );
			same( 'image: the detail of ' . $i['title'], 0, preg_match( IMAGE_OLD, GuardNgin_Words::plain( $i['title'] . '. ' . $i['detail'] ) ) );
		}
	}
	same( 'image: one of them', '1 image is left out: its author may not upload files', $seen['pictures-nobody'][0] );
	same( 'image: more of them', '7 images are left out: their author may not upload files', $seen['pictures-nobody'][1] );
	same( 'image: how far', '13 of 128 images in the media library have a WebP copy', $seen['pictures-webp'][0] );
	foreach ( array( 'one picture' => 'one image', '23 pictures' => '23 images' ) as $old => $new ) {
		same( "image: made again, $new", array( "A plugin makes the sizes of $new again and again", "The sizes of $new are made again and again" ), array( GuardNgin_Words::plain( "A plugin makes the sizes of $old again and again" ), GuardNgin_Words::plain( "The sizes of $old are made again and again" ) ) );
	}
} );

group( 'image: names of the website stay', static function () {
	foreach ( array( 'Picture frames', 'Our pictures', 'https://www.example.com/pictures/picture-1.jpg', 'Pages that show a missing file: 2. Picture of the day: a picture.jpg', 'Plugins with an update: Picture Gallery', 'A page with 12 pictures of Bali' ) as $name ) {
		same( "image: $name", $name, GuardNgin_Words::plain( $name ) );
	}
} );

group( 'image: an ignored point of 1.5.1 stays ignored', static function () {
	$title = 'New pictures get no WebP copy yet: a person must look at the rules above uploads';
	$item  = GuardNgin_Tools::item( 'pictures-rule', 'ask', $title, 'Other words than before.' );
	update_option( GuardNgin_Settings::OPTION, array( 'ignored' => array( 'pictures-rule' ) ) );
	update_option( GuardNgin_Ignored::OPTION, array( 'pictures-rule' => array( 'time' => time() - 900, 'module' => 'pictures', 'kind' => '', 'words' => md5( $title ), 'count' => null, 'sum' => '', 'plain' => md5( $title . '|The detail of 1.5.1 with its pictures.' ) ) ) );
	same( 'image: it is not here again', array(), GuardNgin_Ignored::look( 'pictures', array( $item ) ) );
	same( 'image: the check still says this title', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'includes/checks/pictures.php' ), "'$title'" ) );
	same( 'image: a known one with another title would be', array( 'pictures-rule' ), GuardNgin_Ignored::look( 'pictures', array( array( 'title' => GuardNgin_Words::image( $title ) ) + $item ) ) );
} );

group( 'image: what else a person reads', static function () {
	foreach ( array( 'README.md', 'readme.txt', 'QA-CHECKLIST.md' ) as $file ) {
		$text = preg_replace( array( '~^```.*?^```~ms', '~`[^`\n]*`~', '~^.*The titles of the checks still say "picture".*$~m' ), '', file_get_contents( GUARDNGIN_DIR . $file ) );
		preg_match_all( '~^.*' . trim( IMAGE_OLD, '~i' ) . '.*$~mi', $text, $m );
		same( "image: $file", array(), $m[0] );
	}
	// What "wp help guardngin" shows.
	$help = '';
	foreach ( ( new ReflectionClass( 'GuardNgin_CLI' ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $one ) {
		$help .= $one->getDocComment();
	}
	same( 'image: the help of the command line', 0, preg_match( IMAGE_OLD, str_replace( 'wp guardngin pictures', '', $help ) ) );
	same( 'image: the title of the page, and its name in the menu', array( 1, 1 ), array( substr_count( GuardNgin_Board::board( 'pictures' ), '>Image Optimization</h1>' ), substr_count( GuardNgin_Board::board(), '<span>Images</span>' ) ) );
} );
