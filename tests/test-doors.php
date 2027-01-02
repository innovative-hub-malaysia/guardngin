<?php
/**
 * Dangerous work has few doors. A door makes a copy, looks that nobody else has changed the file, keeps owner and rights, and reads back what it wrote.
 * Whoever writes, deletes, moves, installs or changes rights beside a door has to think of all that again, and forgets one of it.
 *
 * Rule 3: only the doors change something of the website. What goes past them today stands in known-doors.txt, and that list may only get shorter.
 * Notes of GuardNgin itself (its options, timers and tables) need no door.
 * This test does not see a call through a variable, such as $f = 'unlink'; $f( $file ); or $object->put( $file ); or a note whose name stands in a variable.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/code.php';

/** The doors that there are. A new one comes here, with one line that says for what. */
function doors_all() {
	return array(
		'GuardNgin_Htaccess::put'       => '.htaccess and files with settings',
		'GuardNgin_Htaccess::write'     => 'a part of it',
		'GuardNgin_Copies::delete'      => 'delete a file that somebody else has made: a proven copy first',
		'GuardNgin_Install::add'        => 'a new plugin from a zip',
		'GuardNgin_Install::update'     => 'a new version of a plugin or a theme from a zip',
		'GuardNgin_Rights::config_back' => 'wp-config.php has the rights from before again, after a cache plugin has written it',
		'GuardNgin_Plugin_List::swap'   => 'switch a plugin on or off: GuardNgin_Plugin_List::change(), and this is a part of it',
		'GuardNgin_Guard::home'         => 'the folder of a plugin or theme that GuardNgin itself has moved aside is back at its place. It overwrites nothing', // lane deletions-safe
		'GuardNgin_Guard::names'        => 'a part of it',
		'GuardNgin_Comments_Close::set' => 'whether old posts accept comments: one column, only after a note with the numbers, and it reads back what it wrote', // lane less-notices
	);
}

/** Every place that goes past them. @return array "file method: kind", and " (2)" behind it for the second place of this kind in the method => functions and lines */
function doors_past( $code ) {
	$all = array();
	foreach ( $code->writes as $w ) {
		if ( ! isset( doors_all()[ $w[1] ] ) && ! isset( GN_Code::OWN[ $w[1] ] ) ) {
			$all[ GN_Code::place( $w[0], $w[1] ) . ': ' . $w[3] ][] = "$w[4]() in line $w[2]";
		}
	}
	$out = array();
	foreach ( $all as $one => $places ) {
		foreach ( array_keys( $places ) as $n ) {
			$out[ $one . ( $n ? ' (' . ( $n + 1 ) . ')' : '' ) ] = implode( ', ', $places );
		}
	}
	ksort( $out );
	return $out;
}

group( 'doors: the code of today', static function () {
	ini_set( 'memory_limit', '512M' );
	$code = new GN_Code( GUARDNGIN_DIR );
	same( 'doors: every door is there, and every place in GN_Code::OWN', array(), array_values( array_diff( array_keys( doors_all() + GN_Code::OWN ), array_keys( $code->methods ) ) ) );
	$own = array_intersect_key( array_count_values( array_column( $code->writes, 1 ) ), GN_Code::OWN );
	ksort( $own );
	same( 'doors: GN_Code::OWN has the right number of places for each method. One more: read it, can it touch something of the website? None: delete the line', array_map( 'current', GN_Code::OWN ), $own );
	GN_Code::compare( 'doors', doors_past( $code ), array(
		'' => 'This changes something of the website past the doors. Use one: GuardNgin_Htaccess::put() for .htaccess and settings, GuardNgin_Plugin_List::change() around switching a plugin. A note of GuardNgin itself needs no door, when its name begins with guardngin. A number such as (2) at the end: the method did this once already, and now once more.',
	) );
} );

group( 'doors: does this test see it?', static function () {
	$is = static function ( $body, $above = '' ) {
		return doors_past( new GN_Code( '/nowhere/', array(
			'a.php'    => "<?php\n{$above}class GuardNgin_A {\n\tconst MINE = 'guardngin_a';\n\tconst ALSO = self::MINE;\n\tconst YOURS = 'blog_public';\n\tpublic static function work( \$file ) {\n\t\tglobal \$wpdb;\n\t\t$body\n\t}\n\tprivate static function change( \$do ) {\n\t\treturn GuardNgin_Plugin_List::change( \$do );\n\t}\n\tprivate static function table() {\n\t\treturn 'wp_guardngin_a';\n\t}\n}\n",
			'list.php' => "<?php\nclass GuardNgin_Plugin_List {\n\tpublic static function change( \$do ) {\n\t\treturn \$do();\n\t}\n}\n",
		) ) );
	};
	foreach ( array(
		'write file'  => array( "file_put_contents( \$file, 'x' );", "GuardNgin_Sight::ask( 'file_put_contents', \$file, 'x' );", "\$f = fopen( \$file, 'c+b' );", '$f = fopen( $file, $mode );', '$zip->extractTo( $file );' ),
		'delete file' => array( 'unlink( $file );', '@unlink( $file );', "array_map( 'unlink', \$file );", 'wp_delete_file( $file );' ),
		'move file'   => array( "rename( \$file, 'x' );" ),
		'rights'      => array( 'chmod( $file, 0644 );' ),
		'install'     => array( '$u = new Plugin_Upgrader( $skin );', 'activate_plugin( $file );', '$u->bulk_upgrade( $file );' ),
		'setting'     => array( "update_option( 'blog_public', 1 );", 'update_option( self::YOURS, 1 );', 'delete_option( $file );' ),
		'content'     => array( 'wp_delete_post( $file, true );', "update_post_meta( \$file, '_thumbnail_id', 1 );" ),
		'table'       => array( '$wpdb->query( "DELETE FROM $wpdb->posts" );', '$wpdb->delete( $wpdb->users, array() );', '$wpdb->query( $file );' ),
		'run'         => array( 'exec( $file );' ),
	) as $kind => $all ) {
		foreach ( $all as $body ) {
			same( "it sees $body", array( "a.php work: $kind" ), array_keys( $is( $body ) ) );
		}
	}
	foreach ( array(
		"\$f = fopen( \$file, 'rb' );",
		'update_option( self::ALSO, 1 );',
		"update_option( 'guardngin_' . \$file, 1 );",
		"update_post_meta( \$file, '_guardngin_x', 1 );",
		'wp_schedule_single_event( time(), self::MINE );',
		'$wpdb->query( "SELECT 1" );',
		"\$wpdb->query( 'DELETE FROM ' . self::table() );",
		"GuardNgin_Sight::can( 'unlink' );",
		'$list->unlink( $file );',
		'self::unlink( $file );',
		"// unlink( \$file );\n",
		"return 'unlink( x )';",
		'GuardNgin_Plugin_List::change( static function () use ( $file ) { deactivate_plugins( $file ); } );',
		'self::change( static function () use ( $file ) { activate_plugin( $file ); } );',
	) as $body ) {
		same( "nothing of the website: $body", array(), $is( $body ) );
	}
	foreach ( array(
		"update_option( 'guardngin_x' === \$file ? 'siteurl' : 'home', 1 );"                                          => 'setting',
		"update_option( \$file ?: 'guardngin_x', 1 );"                                                               => 'setting',
		"GuardNgin_Sealed::put( 'blog_public', 1 );"                                                                 => 'setting',
		'GuardNgin_Sealed::put( self::YOURS, 1 );'                                                                   => 'setting',
		"GuardNgin_Schedule::at( 'wp_version_check', 0 );"                                                           => 'timer',
		"\$wpdb->query( \"UPDATE \$wpdb->options SET option_value = 1 WHERE option_name = 'siteurl' -- guardngin\" );" => 'table',
		"\$wpdb->query( \$wpdb->prepare( \"DELETE FROM \$wpdb->options WHERE option_name IN ( 'home', %s )\", self::MINE ) );" => 'table',
		'$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s", self::YOURS ) );'        => 'table',
		'$wpdb->query( "DELETE FROM {$wpdb->prefix}woo WHERE name = \'guardngin\'" );'                               => 'table',
	) as $body => $kind ) {
		same( "the name is not ours: $body", array( "a.php work: $kind" ), array_keys( $is( $body ) ) );
	}
	foreach ( array(
		'GuardNgin_Sealed::put( self::MINE, 1 );',
		'GuardNgin_Schedule::at( self::ALSO, time() );',
		"update_option( 'guardngin_' . ( \$file ? 'a' : 'b' ), 1 );",
		'$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s", self::MINE ) );',
		'$wpdb->query( "DELETE FROM {$wpdb->prefix}guardngin_a" );',
		"\$wpdb->query( \$wpdb->prepare( 'DROP TABLE IF EXISTS %i', \$wpdb->prefix . 'guardngin_a' ) );",
	) as $body ) {
		same( "the name is ours: $body", array(), $is( $body ) );
	}
	same( 'the same once more in one method is a new place', array( 'a.php work: delete file', 'a.php work: delete file (2)' ), array_keys( $is( 'unlink( $file ); unlink( $file );' ) ) );
	same( 'after the door it counts again', array( 'a.php work: install' ), array_keys( $is( 'self::change( static function () {} ); activate_plugin( $file );' ) ) );
	same( 'lines above it change nothing but the number', array( array( 'a.php work: rights' => 'chmod() in line 8' ), array( 'a.php work: rights' => 'chmod() in line 28' ) ), array( $is( 'chmod( $file, 0644 );' ), $is( 'chmod( $file, 0644 );', str_repeat( "// More.\n", 20 ) ) ) );
} );
