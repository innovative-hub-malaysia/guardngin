<?php
/**
 * Tests of version 1.3.4: small points that said too much, too little, or two things at once.
 *
 * @package GuardNgin
 */

$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';

/**
 * Items as id => status, title and detail in one line.
 *
 * @param array $items Items.
 * @return array
 */
function in_words( $items ) {
	$out = array();
	foreach ( $items as $i ) {
		$out[ $i['id'] ] = $i['status'] . ' ' . $i['title'] . ( $i['detail'] ? ' | ' . $i['detail'] : '' );
	}
	return $out;
}

/**
 * A step in as many requests as it needs, each with almost no time.
 *
 * @param callable $step Step.
 * @param bool     $slow Every request has time for one piece only.
 * @return array Items as in_words().
 */
function in_pieces( $step, $slow = false ) {
	$job = new GuardNgin_Job();
	for ( $n = 1; $n < 200; $n++ ) {
		GuardNgin_Job::clock( $slow ? 0 : null );
		$out = $step( $job );
		GuardNgin_Job::clock( null );
		if ( null !== $out ) {
			$GLOBALS['pieces'] = $n;
			return in_words( $out );
		}
	}
	return array( 'never ends' );
}

/**
 * Is this folder in use, when one plugin has this text in a PHP file?
 *
 * @param string $folder Path in wp-content.
 * @param string $text   PHP.
 * @return bool
 */
function folder_in_use( $folder, $text ) {
	foreach ( array( WP_PLUGIN_DIR, WP_CONTENT_DIR . '/' . $folder ) as $dir ) {
		is_dir( $dir ) && wipe( $dir );
		mkdir( $dir, 0777, true );
	}
	mkdir( WP_PLUGIN_DIR . '/other' );
	file_put_contents( WP_PLUGIN_DIR . '/other/a.php', "<?php\n" . $text );
	$say = in_pieces( array( 'GuardNgin_Check_Housekeeping', 'leftovers_left' ) );
	wipe( WP_PLUGIN_DIR );
	wipe( WP_CONTENT_DIR . '/' . $folder );
	return 0 === strpos( $say['house-leftovers'], 'info No leftovers that nothing uses' );
}

group( 'leftovers: the plugin or its folder', static function () {
	$plugins = array( 'cache/autoptimize', 'uploads/wp-optimize', 'uploads/wp-file-manager', 'uploads/wp-file-manager-pro', 'uploads/really-simple-ssl' );
	foreach ( $plugins as $path ) {
		$name = basename( $path );
		// As WP Rocket, UpdraftPlus and others write it: this is the plugin.
		foreach ( array(
			"if ( is_plugin_active( '$name/$name.php' ) ) {",
			"add_action( 'activate_$name/$name.php', 'x' );",
			"is_plugin_active( \"$name/main-file.php\" );",
			"require PATH . 'plugins/$name.php';",
			"file_exists( WP_PLUGIN_DIR . '/$name/$name.php' );",
			"file_exists( \"{\$plugins}/$name/$name.php\" );",
			"if ( '$name.php' === \$file ) {",
			"\$link = 'https://wordpress.org/plugins/$name/';",
			"\$logo = URL . '/images/$name.png';",
			"\$all = array( '$name' => Vendor\\Plugins\\Some_Class::class );\n\$more = array( '$name' => [ 'options' ] );",
		) as $text ) {
			same( "leftovers: $path, only the plugin is named: $text", false, folder_in_use( $path, $text ) );
		}
		// The folder, or nobody can say it.
		foreach ( array(
			"\$dir = WP_CONTENT_DIR . '/$path';",
			"\$dir = '$path/x';",
			"\$dir = '/$path/$name.php';",
			"\$dir = \$parent . '/$name/';",
			"\$dir = \$parent . '$name';",
			"\$dir = \"{\$parent}$name\";",
			"file_put_contents( \$parent . '$name/index.php', '' );",
			"file_put_contents( \$parent . '/$name/data.php', '' );",
			"\$dirs = array( '$name' => array( 'keep' => 1 ) );",
			"is_plugin_active( '$name/$name.php' ) && wipe( '/$name' );",
			"\$all = array( '$name' => Some_Class::class ); \$dir = \$parent . '$name';",
		) as $text ) {
			same( "leftovers: $path, in use: $text", true, folder_in_use( $path, $text ) );
		}
	}
	// Names that no plugin folder has: only a file with the name is something else.
	same( 'leftovers: another list', array( true, true, true, false, false ), array( folder_in_use( 'wflogs', "'wflogs/rules.php'" ), folder_in_use( 'uploads/smush', "'smush'" ), folder_in_use( 'litespeed', "'plugins/litespeed/'" ), folder_in_use( 'litespeed', "'hosting/litespeed.php'" ), folder_in_use( 'litespeed', "get_option( 'litespeed.conf.cache-rest' )" ) ) );
	same( 'leftovers: every folder of the list that has the name of a plugin is tested here', array(), array_values( array_diff( array_filter( array_keys( GuardNgin_Check_Housekeeping::leftovers() ), static function ( $path ) {
		return in_array( basename( $path ), array_merge( ...array_values( GuardNgin_Check_Housekeeping::leftovers() ) ), true );
	} ), $plugins ) ) );
} );

group( 'email log: a login that works again', static function () {
	GuardNgin_Runner::load( 'maillog' );
	$at  = strtotime( '-3 days 08:00' );
	$log = static function ( ...$list ) use ( $at ) {
		$GLOBALS['options']['guardngin_mail_log'] = array();
		foreach ( $list as $n => $one ) {
			$GLOBALS['options']['guardngin_mail_log'][] = array( 'time' => $at + 3600 * $n, 'result' => $one, 'to' => "a$n***@example.com", 'subject' => '' );
		}
		return in_words( GuardNgin_Check_Maillog::run() );
	};
	$when = static function ( $n ) use ( $at ) {
		return wp_date( 'Y-m-d H:i', $at + 3600 * $n );
	};
	$no    = 'failed (login refused)';
	$other = 'failed (no connection)';
	$all   = $log( 'sent', $no, $no, 'sent', 'sent' );
	same( 'refused before: no question, the good point and one line', array( 'maillog', 'maillog-login' ), array_keys( $all ) );
	same( 'refused before: the good point', 0, strpos( $all['maillog'], 'ok Emails sent in 30 days: 3' ) );
	same( 'refused before: an info line, with the time and since when it works', array( 0, 1 ), array( strpos( $all['maillog-login'], 'info ' ), preg_match( '~: 2 \| .*' . $when( 1 ) . '.*' . $when( 2 ) . '.* again since ' . $when( 3 ) . '~', $all['maillog-login'] ) ) );
	$all = $log( $no, $other, 'sent', $no, 'held', 'sent' );
	same( 'another failure stays a question, with the right number and the right last one', 'ask Emails that could not be sent: 1 | Last one ' . $when( 1 ) . ', to a1***@example.com: ' . $other . '. Sent: 2.', $all['maillog'] );
	same( 'and the refused ones are a line of their own', array( 0, 1 ), array( strpos( $all['maillog-login'], 'info ' ), preg_match( '~: 2 \|.* again since ' . $when( 5 ) . '~', $all['maillog-login'] ) ) );
	same( 'refused after the last email that went out: all is still a question', array( 'maillog-login' ), array_keys( $log( 'sent', $no ) ) );
	same( 'the same, and it was refused earlier too', 1, preg_match( '~^ask .* Since ' . $when( 2 ) . ', emails that did not go out: 1\.~', $log( $no, 'sent', $no )['maillog-login'] ) );
	same( 'refused, then another failure, and nothing went out: both count', array( 'maillog' => 'ask Emails that could not be sent: 2 | Last one ' . $when( 1 ) . ', to a1***@example.com: ' . $other . '. Sent: 0.' ), $log( $no, $other ) );
	same( 'a held test proves nothing', array( 'maillog-login' ), array_keys( $log( $no, 'held' ) ) );
	$all = $log( $no, 'sent', $other );
	same( 'refused, works, and then another failure', array( 'maillog', 'maillog-login', 0, 0 ), array( array_keys( $all )[0], array_keys( $all )[1], strpos( $all['maillog'], 'ask Emails that could not be sent: 1 ' ), strpos( $all['maillog-login'], 'info ' ) ) );
	same( 'nothing refused: no such line', array( 'maillog' ), array_keys( $log( 'sent', $other, 'sent' ) ) );
} );
