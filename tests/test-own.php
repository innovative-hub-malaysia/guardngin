<?php
/**
 * Tests: PHP files that cache plugins from wordpress.org write by themselves are known by their content, and nothing else is.
 *
 * The samples in samples/cache are what the plugins write (Autoptimize and WP Super Cache, GPL), not changed.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'cacherule', 'join' ) as $gn_file ) {
	require_once $gn_file;
}

/** What a plugin writes. */
function own_sample( $name ) {
	return file_get_contents( __DIR__ . "/samples/cache/$name.txt" );
}

/** The plugins are on this website. */
const OWN_PLUGINS = array( 'plugins/autoptimize/autoptimize.php' => '<?php // Autoptimize.', 'plugins/wp-super-cache/wp-cache.php' => '<?php // WP Super Cache.' );

/** The files that the point about unknown PHP files names, for a cache with these files. */
function own_unknown( $files, $plugins = OWN_PLUGINS ) {
	cache_site( $files + $plugins );
	$i = cache_points();
	if ( ! isset( $i['files-cache-php'] ) ) {
		return array();
	}
	return array_values( array_filter( array_keys( $files ), static function ( $f ) use ( $i ) {
		return false !== strpos( $i['files-cache-php']['detail'], "wp-content/$f" );
	} ) );
}

group( 'own: files that a cache plugin writes', static function () {
	$ao    = own_sample( 'autoptimize-3.1.18' );
	$old   = own_sample( 'autoptimize-2.1.2-delayed' );
	$view  = own_sample( 'wp-super-cache-3.1.7-view' );
	$first = own_sample( 'wp-super-cache-1.5.9-view' );
	$empty = 'cache/autoptimize/autoptimize_d41d8cd98f00b204e9800998ecf8427e.php';
	$log   = 'cache/view_0123456789abcdef0123456789abcdef.php';
	$wphb  = '{"page_types":{"frontpage":"Front page"},"custom_post_types":[],"settings":{"logged_in":0},"exclude":{"url_strings":["wp-.*\\\\.php"]}}';
	$blogs = '{"example.com\/one":"c2","example.com\/two":"m3"}';
	foreach ( array(
		'Autoptimize, an empty text'         => array( $empty => $ao, "$empty.none" => '' ),
		'Autoptimize, JavaScript'            => array( $empty => str_replace( 'text/css', 'text/javascript', $ao ) ),
		'Autoptimize, a picture as text'     => array( $empty => str_replace( 'text/css', 'text/plain', $ao ) ),
		'Autoptimize in a network'           => array( 'cache/autoptimize/2/autoptimize_0123456789abcdef0123456789abcdef.min.php' => $ao ),
		'Autoptimize 2.1.2'                  => array( $empty => $old ),
		'WP Super Cache, page for its log'   => array( $log => $view ),
		'WP Super Cache 1.5.9'               => array( $log => $first ),
		'WP Super Cache, another folder'     => array( $log => str_replace( '/home/site/public_html/', '/var/www/my site-1.com/', $view ) ),
		'Hummingbird, settings'              => array( 'wphb-cache/wphb-cache.php' => $wphb, 'wphb-cache/wphb-cache.backup.php' => $wphb ),
		'W3 Total Cache, websites'           => array( 'cache/blogs.php' => $blogs ),
	) as $what => $files ) {
		same( "own: $what", array(), own_unknown( $files ) );
	}

	// The same with one thing that is not from the plugin. Name and folder are right each time.
	$hack = '<?php eval( $_POST["a"] );';
	foreach ( array(
		'Autoptimize, code at the end'       => array( $empty => $ao . "\neval( \$_POST['a'] );" ),
		'Autoptimize, code after the end'    => array( $empty => $ao . '?>' . $hack ),
		'Autoptimize, code at the beginning' => array( $empty => str_replace( "<?php ", "<?php eval( \$_POST['a'] );", $ao ) ),
		'Autoptimize, one space more'        => array( $empty => $ao . ' ' ),
		'Autoptimize, another file is read'  => array( $empty => str_replace( "file_get_contents(__FILE__.'.none')", "file_get_contents(__FILE__.'.nona')", $ao ) ),
		'Autoptimize, code for the type'     => array( $empty => str_replace( 'text/css', "text/css'.eval(\$_POST[1]).'", $ao ) ),
		'Autoptimize, another type'          => array( $empty => str_replace( 'text/css', 'text/html', $ao ) ),
		'Autoptimize, its own template'      => array( $empty => str_replace( '<?php ', '<?php  ', $ao ) ),
		'only the name of Autoptimize'       => array( $empty => $hack ),
		'WP Super Cache, code for the name'  => array( $log => str_replace( 'ffeeddccbbaa99887766554433221100', 'ffeeddccbbaa99887766554433221100" . eval( $_POST[1] ) . "', $view ) ),
		'WP Super Cache, code for the folder' => array( $log => str_replace( '"/home/site/public_html/"', '"/home/{$_GET[1]}/"', $view ) ),
		'WP Super Cache, code in its text'   => array( $log => str_replace( 'such as /home/site/public_html/.', 'such as <?php echo `id`; ?>.', $view ) ),
		'WP Super Cache, another file'       => array( $log => str_replace( './0123456789abcdef0123456789abcdef.php', '../../wp-config.php', $view ) ),
		'only the name of WP Super Cache'    => array( $log => $hack ),
		'only the name of Hummingbird'       => array( 'wphb-cache/wphb-cache.php' => $hack ),
		'Hummingbird, code in a setting'     => array( 'wphb-cache/wphb-cache.php' => str_replace( 'Front page', '<?php eval($_POST[1]);?>', $wphb ) ),
		'Hummingbird, code behind it'        => array( 'wphb-cache/wphb-cache.php' => $wphb . $hack ),
		'Hummingbird, another list'          => array( 'wphb-cache/wphb-cache.php' => '{"a":"b"}' ),
		'only the name of W3 Total Cache'    => array( 'cache/blogs.php' => $hack ),
		'W3 Total Cache, another value'      => array( 'cache/blogs.php' => '{"example.com":"ZXZhbA=="}' ),
		'the list with another name'         => array( 'cache/sites.php' => $blogs ),
	) as $what => $files ) {
		same( "own: no, $what", array_keys( $files ), own_unknown( $files ) );
	}

	// The plugin is not on this website: then the same file is from somebody else. The other plugin does not help.
	$auto = array_slice( OWN_PLUGINS, 0, 1, true );
	$wpsc = array_slice( OWN_PLUGINS, 1, 1, true );
	foreach ( array(
		'the file of Autoptimize'         => array( array( $empty => $ao ), $auto, $wpsc ),
		'the page of WP Super Cache'      => array( array( $log => $view ), $wpsc, $auto ),
	) as $what => $c ) {
		same( "own: $what with its plugin, without any, and with another one", array( array(), array_keys( $c[0] ), array_keys( $c[0] ) ), array( own_unknown( $c[0], $c[1] ), own_unknown( $c[0], array() ), own_unknown( $c[0], $c[2] ) ) );
	}

	// A strange file beside it is as strange as before.
	$all = array( $empty => $ao, 'cache/autoptimize/autoptimize_0123456789abcdef0123456789abcdef.php' => $hack, 'cache/autoptimize/x.php' => $hack );
	same( 'own: only the strange ones beside it', array_slice( array_keys( $all ), 1 ), own_unknown( $all ) );
	same( 'own: and they are counted', 'PHP files in the cache folders that nobody knows: 2', cache_points()['files-cache-php']['title'] );
} );

group( 'own: what follows from it', static function () {
	$ao    = own_sample( 'autoptimize-3.1.18' );
	$empty = 'cache/autoptimize/autoptimize_d41d8cd98f00b204e9800998ecf8427e.php';
	$S     = GuardNgin_Cache_Rule::STATE;
	// Saved pages can have its address, also when the setting is another one now. So the rule is no work for the night.
	cache_site( array( $empty => $ao ) + OWN_PLUGINS );
	$i = cache_points()['files-cache-rule'];
	same( 'own: the rule is a question, and it says why', array( 'ask', 1, 0 ), array( $i['status'], preg_match( '~There are PHP files that Autoptimize has made\. Saved pages can need them\.~', $i['confirm'] ), preg_match( '~nobody knows~', $i['confirm'] ) ) );
	cache_site( array( $empty => $ao, 'cache/view_0123456789abcdef0123456789abcdef.php' => own_sample( 'wp-super-cache-3.1.7-view' ) ) + OWN_PLUGINS );
	same( 'own: and two plugins', 1, preg_match( '~There are PHP files that Autoptimize and WP Super Cache have made\.~', cache_points()['files-cache-rule']['confirm'] ) );
	cache_site( array( $empty => $ao ) + OWN_PLUGINS );
	cache_points();
	same( 'own: and nothing is written in the night', array( false, null, $ao ), array( cache_night()['ok'], cache_htaccess(), file_get_contents( WP_CONTENT_DIR . "/$empty" ) ) );

	// The version before called it unknown, and remembers that for six days.
	foreach ( array( $empty, 'cache/blogs.php' ) as $file ) {
		cache_site( array( $file => 'cache/blogs.php' === $file ? '{"example.com":"c1"}' : $ao ) + OWN_PLUGINS );
		cache_points();
		$GLOBALS['options'][ $S ]['cache']['php']   = array( "wp-content/$file" );
		$GLOBALS['options'][ $S ]['cache']['doubt'] = array();
		same( "own: after the update the next look knows $file", false, isset( cache_points()['files-cache-php'] ) );
	}
	$hack = 'cache/autoptimize/x.php';
	cache_site( array( $hack => '<?php eval( $_POST["a"] );' ) );
	cache_points();
	$asked = count( $GLOBALS['asked'] );
	same( 'own: a strange file stays, without another look', array( true, $asked ), array( isset( cache_points()['files-cache-php'] ), count( $GLOBALS['asked'] ) ) );
} );

group( 'own: one administrator after the other', static function () {
	$W     = 'GuardNgin_Watch';
	$title = static function () {
		$i = round_of_night()[0];
		return array( $i['title'], ! empty( $i['calm'] ) );
	};
	$say = static function ( ...$names ) {
		login_as( 1 );
		foreach ( $names as $name ) {
			GuardNgin_Fixes::know( $name );
		}
		login_as( 0 );
	};
	$left = static function ( $n ) {
		return array( "Administrators: $n, not confirmed yet", true );
	};
	$strange = array( 'Unknown administrators: 1', false );

	old_site( array( 1 => 'anna', 2 => 'ben', 3 => 'carl' ), array() );
	same( 'people: nobody is known', $left( 3 ), $title() );
	$say( 'anna' );
	same( 'people: one of three', array( $left( 2 ), array( 'ben', 'carl' ) ), array( $title(), GuardNgin_Fixes::strangers() ) );
	same( 'people: the next night too', $left( 2 ), $title() );
	same( 'people: the names that are left, and what to do', 1, preg_match( '~^ben, carl\. The others are confirmed\. Click "I know this person"~', round_of_night()[0]['detail'] ) );
	// A new one in the meantime is strange, and the others are named apart.
	person( 8, 'evil' );
	$i = round_of_night()[0];
	same( 'people: a new one in between', array( 'Unknown administrators: 1', false, 1 ), array( $i['title'], ! empty( $i['calm'] ), preg_match( '~^evil \(.*Not confirmed yet, but here from the start: ben, carl\.$~', $i['detail'] ) ) );
	same( 'people: he stays strange', $strange, $title() );
	unset( $GLOBALS['people'][8] );
	same( 'people: he is gone', $left( 2 ), $title() );
	$say( 'ben', 'carl' );
	same( 'people: all of them', array( 'All administrators are known: 3', false ), $title() );
	person( 9, 'evil' );
	same( 'people: a new one after that', $strange, $title() );

	// Before the night has looked.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	$title();
	$say( 'anna' );
	person( 8, 'evil' );
	same( 'people: new, before the next look', array( 'anna', 'ben' ), $W::beginners() );
	// The same name, another account. Also a second account with the name.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	$title();
	$say( 'anna' );
	unset( $GLOBALS['people'][2] );
	person( 7, 'ben' );
	same( 'people: his name on another account', $strange, $title() );
	unset( $GLOBALS['people'][7] );
	person( 2, 'ben' );
	same( 'people: he was away, and is back past WordPress', $strange, $title() );
	// The role was taken from him in WordPress, and is back in the database.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	$title();
	$say( 'anna' );
	do_action( 'deleted_user', 2 );
	same( 'people: the role came back past WordPress', array( array( 'anna' ), $strange ), array( $W::beginners(), $title() ) );
	// Somebody writes a name into the picture: then nobody is known, and nobody was there from the start.
	old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
	$title();
	$say( 'anna' );
	person( 8, 'evil' );
	$GLOBALS['options'][ $W::OPTION ]['first'][8] = 'evil';
	same( 'people: a name written into the picture', array( array(), false ), array( $W::beginners(), $title()[1] ) );
	$say( 'anna' );
	same( 'people: and it stays loud', array( array(), false ), array( $W::beginners(), $title()[1] ) );

	// A list from before: who is not in it came after somebody had looked.
	old_site( array( 1 => 'anna', 2 => 'ben', 3 => 'evil' ), array( 'anna', 'ben' ) );
	same( 'people: not in the list from before', $strange, $title() );
	$say( 'anna', 'ben' );
	same( 'people: also when the others are confirmed', $strange, $title() );
	// A picture of the version before does not say who was there from the start.
	// Only a picture that was never compared is the first one.
	foreach ( array(
		'nobody is confirmed, the first picture'  => array( array(), 1, $left( 1 ) ),
		'nobody is confirmed, a later picture'    => array( array(), 2, $strange ),
		'one is confirmed, the first picture'     => array( array( 'anna' ), 1, $strange ),
		'one is confirmed, a later picture'       => array( array( 'anna' ), 2, $strange ),
	) as $how => $c ) {
		old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
		$title();
		2 === $c[1] && $title();
		same( "people: update, $how: how often it was looked at", $c[1], $GLOBALS['options'][ $W::OPTION ]['looks']['admins'] );
		$say( ...$c[0] );
		edit_picture( static function ( &$all ) {
			unset( $all['first'] );
		} );
		$title();
		$say( 'anna' );
		same( "people: update, $how", $c[2], $title() );
	}
	// Somebody who came past WordPress long ago: the news about it ended after 30 days, and the picture has the account like all others.
	foreach ( array( 'the version before' => true, 'this version' => false ) as $how => $old ) {
		old_site( array( 1 => 'anna', 2 => 'ben' ), array() );
		$title();
		person( 8, 'evil' );
		$title();
		edit_picture( static function ( &$all ) use ( $old ) {
			$all['open']['admins:8']['time'] -= 31 * DAY_IN_SECONDS;
			if ( $old ) {
				unset( $all['first'] );
			}
		} );
		$title();
		same( "people: long ago, $how: the news has ended", false, isset( $GLOBALS['options'][ $W::OPTION ]['open']['admins:8'] ) );
		$say( 'anna' );
		$i = round_of_night()[0];
		same( "people: long ago, $how: not from the start", array( $old ? 'Unknown administrators: 2' : 'Unknown administrators: 1', false, $old ? array() : array( 'anna', 'ben' ) ), array( $i['title'], ! empty( $i['calm'] ), $W::beginners() ) );
	}

	// Both kinds of names at once: the point says why it asks for the one that is known already.
	$say_old = '~An older version of GuardNgin knows carl already\. The new one also protects this list from hackers, so it asks one more time\.$~';
	$judge   = static function ( $ok, $wait, $new ) {
		$all = array( 'anna', 'ben', 'carl' );
		return GuardNgin_Check_Security::judge_admins( $all, $all, $ok, $wait, array(), false, array(), $new )[0];
	};
	foreach ( array( 'one is confirmed' => array( 'anna' ), 'nobody is confirmed' => array() ) as $how => $ok ) {
		$i = $judge( $ok, array( 'carl' ), array( 'anna', 'ben' ) );
		same( "people: both kinds, $how", array( 'Administrators: ' . ( 3 - count( $ok ) ) . ', not confirmed yet', true, 1 ), array( $i['title'], ! empty( $i['calm'] ), preg_match( $say_old, $i['detail'] ) ) );
	}
	same( 'people: only from the start, no such sentence', 0, preg_match( '~older version~', $judge( array( 'anna' ), array(), array( 'anna', 'ben', 'carl' ) )['detail'] ) );
} );
