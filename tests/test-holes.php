<?php
/**
 * Tests of known holes, plugins that nobody looks after, updates that do not fit, and the record of updates.
 *
 * The files in samples/ are real answers of wpvulnerability.net and api.wordpress.org (December 2026), shortened.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/checks/updates.php';

// The same as in test-fourth.php, with themes and a version that can change. This file must be loaded first.
$GLOBALS['themes']  = array();
$GLOBALS['wp_is']   = '7.2';
$GLOBALS['plugins'] = array();
if ( ! function_exists( 'get_plugins' ) ) {
	function get_plugins() {
		return $GLOBALS['plugins'];
	}
	function get_bloginfo() {
		return $GLOBALS['wp_is'];
	}
	function is_plugin_active_for_network() {
		return false;
	}
	function get_stylesheet() {
		return 'x';
	}
	function wp_get_themes() {
		return $GLOBALS['themes'];
	}
	function wp_get_theme( $slug = '' ) {
		return isset( $GLOBALS['themes'][ $slug ] ) ? $GLOBALS['themes'][ $slug ] : new Fake_Theme( '', '', false, false );
	}
}

/** The used part of WP_Theme. */
class Fake_Theme {
	private $data;
	private $parent;
	private $there;
	public function __construct( $name, $version, $parent = false, $there = true ) {
		$this->data   = array( 'Name' => $name, 'Version' => $version );
		$this->parent = $parent;
		$this->there  = $there;
	}
	/** join 160: for the part about the year. */
	public function get_files( ...$a ) {
		return class_exists( 'Year_Theme', false ) ? ( new Year_Theme() )->get_files( ...$a ) : array();
	}
	public function get( $k ) {
		return $this->data[ $k ];
	}
	public function parent() {
		return $this->parent;
	}
	public function exists() {
		return $this->there;
	}
	// lane 156: the folder of a theme, as in $GLOBALS['themes'].
	public function get_stylesheet() {
		return (string) array_search( $this, $GLOBALS['themes'], true );
	}
	public function get_template() {
		return $this->parent ? $this->parent->get_stylesheet() : $this->get_stylesheet();
	}
	public function get_theme_root() {
		return WP_CONTENT_DIR . '/themes';
	}
}

/**
 * A website with these plugins, and the two servers with the samples.
 *
 * @param array $plugins File => name, version, and what WordPress says: org, own, or nothing. Then the new version, and the address of its
 *                       package. Without one only wordpress.org has a package, as in real life. // lane 157
 * @param array $down    Parts of addresses that do not answer.
 */
function holes_site( $plugins, $down = array() ) {
	$GLOBALS['wp_is']        = '7.2';
	$GLOBALS['themes']       = array();
	$GLOBALS['asked']        = array();
	$GLOBALS['agents']       = array();
	$GLOBALS['options']      = array();
	$GLOBALS['site_options'] = array();
	$GLOBALS['plugins']      = array( GUARDNGIN_BASENAME => array( 'Name' => 'GuardNgin', 'Version' => '9.0.0', 'UpdateURI' => '' ) );
	$GLOBALS['down']         = $down;
	GuardNgin_Update_Holes::forget(); // lane 157
	$t                       = (object) array( 'response' => array(), 'no_update' => array() );
	foreach ( $plugins as $file => $p ) {
		$GLOBALS['plugins'][ $file ] = array( 'Name' => $p[0], 'Version' => $p[1], 'UpdateURI' => '', 'PluginURI' => 'https://maker.example.org/' );
		if ( isset( $p[2] ) ) {
			$new                                                   = isset( $p[3] ) ? $p[3] : $p[1];
			$t->{$new === $p[1] ? 'no_update' : 'response'}[ $file ] = (object) array( 'id' => 'org' === $p[2] ? 'w.org/plugins/' . dirname( $file ) : $file, 'slug' => dirname( $file ), 'new_version' => $new, 'package' => isset( $p[4] ) ? $p[4] : ( 'org' === $p[2] ? 'https://downloads.wordpress.org/plugin/' . dirname( $file ) . ".$new.zip" : '' ) );
		}
	}
	$GLOBALS['site_options']['_site_transient_update_plugins'] = $t;
	$GLOBALS['server'] = static function ( $url, $args ) {
		$GLOBALS['agents'][] = $args['user-agent'];
		foreach ( $GLOBALS['down'] as $part ) {
			if ( false !== strpos( $url, $part ) ) {
				return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
			}
		}
		if ( preg_match( '~^https://www\.wpvulnerability\.net/(plugin|theme|core)/([^/]+)/$~', $url, $m ) ) {
			if ( isset( $GLOBALS['lists'][ $m[2] ] ) ) {
				$all = array();
				foreach ( $GLOBALS['lists'][ $m[2] ] as $o ) {
					$all[] = array( 'operator' => array_combine( array( 'min_version', 'min_operator', 'max_version', 'max_operator', 'unfixed' ), $o ), 'source' => array() );
				}
				return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'error' => 0, 'data' => array( 'name' => 'x', $m[1] => $m[2], 'vulnerability' => $all ) ) ) );
			}
			$file = __DIR__ . '/samples/list-' . ( 'core' === $m[1] ? 'core-' : '' ) . $m[2] . '.json';
			$body = is_file( $file ) ? file_get_contents( $file ) : str_replace( array( 'zz-no-such-plugin-zz', '"plugin"' ), array( $m[2], '"' . $m[1] . '"' ), file_get_contents( __DIR__ . '/samples/list-unknown.json' ) );
			return array( 'code' => 200, 'headers' => array(), 'body' => $body );
		}
		if ( preg_match( '~^https://api\.wordpress\.org/plugins/info/1\.2/\?action=plugin_information&request%5Bslug%5D=([^&]+)&~', $url, $m ) ) {
			// lane 157: which versions are there? Only asked when there is a known hole.
			if ( strpos( $url, '%5Bversions%5D=1' ) ) {
				$all = isset( $GLOBALS['versions'][ $m[1] ] ) ? $GLOBALS['versions'][ $m[1] ] : null;
				return array( 'code' => null === $all ? 404 : 200, 'headers' => array(), 'body' => json_encode( null === $all ? array( 'error' => 'Plugin not found.' ) : array( 'slug' => $m[1], 'versions' => $all ) ) );
			}
			if ( isset( $GLOBALS['org'][ $m[1] ] ) ) {
				return array( 'code' => 200, 'headers' => array(), 'body' => json_encode( $GLOBALS['org'][ $m[1] ] + array( 'slug' => $m[1] ) ) );
			}
			$file = __DIR__ . '/samples/org-' . $m[1] . '.json';
			$file = is_file( $file ) ? $file : __DIR__ . '/samples/org-unknown.json';
			$body = file_get_contents( $file );
			return array( 'code' => strpos( $body, '"error"' ) ? 404 : 200, 'headers' => array(), 'body' => $body );
		}
		throw new LogicException( 'asked for ' . $url );
	};
}

/**
 * One round of the new steps: id => item.
 *
 * @return array
 */
function holes_round() {
	$out = array();
	foreach ( array( 'ask_org', 'ask_list', 'holes' ) as $step ) {
		$job = new GuardNgin_Job();
		do {
			$items = GuardNgin_Check_Updates::$step( $job );
		} while ( null === $items );
		$out = array_merge( $out, $items );
	}
	$out = array_column( $out, null, 'id' );
	unset( $out['updates-close-holes'] ); // lane 157: it is there on every website, and has its own tests in test-closing.php.
	return $out;
}

/**
 * How many addresses were asked, without the questions for the versions of a plugin with a known hole? // lane 157
 *
 * @return int
 */
function holes_asked() {
	return count( preg_grep( '~%5Bversions%5D=1~', $GLOBALS['asked'], PREG_GREP_INVERT ) );
}

/**
 * All versions of a plugin, as wordpress.org says it: version => package. // lane 157
 *
 * @param string $slug     Plugin.
 * @param array  $versions Versions.
 * @return array
 */
function holes_versions( $slug, $versions ) {
	$out = array();
	foreach ( $versions as $v ) {
		$out[ $v ] = "https://downloads.wordpress.org/plugin/$slug.$v.zip";
	}
	return $out + array( 'trunk' => "https://downloads.wordpress.org/plugin/$slug.zip" );
}
$GLOBALS['versions'] = array( 'contact-form-7' => holes_versions( 'contact-form-7', array( '6.2.4', '6.2.7' ) ) );
$GLOBALS['lists'] = array();
$GLOBALS['org']   = array(
	'contact-form-7-datepicker' => array( 'name' => 'Contact Form 7 Datepicker', 'version' => '2.6.0', 'last_updated' => '2013-09-09 7:39am GMT' ),
	'updraftplus'               => array( 'name' => 'UpdraftPlus: WP Backup &amp; Migration Plugin', 'version' => '1.26.17', 'last_updated' => '2026-12-08 12:06pm GMT' ),
	'hello-dolly'               => array( 'name' => 'Hello Dolly', 'version' => '1.7.2', 'last_updated' => gmdate( 'Y-m-d g:ia', time() - 100 * DAY_IN_SECONDS ) . ' GMT' ),
);
$GLOBALS['holes_cf7'] = 'contact-form-7/wp-contact-form-7.php';

group( 'holes: a real list', static function () {
	$cf7 = $GLOBALS['holes_cf7'];
	holes_site( array( $cf7 => array( 'Contact Form 7', '6.2.4', 'org', '6.2.7' ) ) );
	$all = holes_round();
	same( 'holes hit', array( 'ask', 'Known security hole: Contact Form 7 6.2.4', 'Solved in version 6.2.5. Version 6.2.7 is ready: Dashboard > Updates. Backup first. Number of the hole: CVE-2026-120407.' ), array_values( array_slice( $all['updates-hole-plugin-contact-form-7-6-2-5'], 1, 3 ) ) );
	same( 'holes hit: nothing says all is well', false, isset( $all['updates-holes'] ) );
	same( 'holes: neutral, no address of the website', array( array( GuardNgin_Holes::AGENT ), false ), array( array_values( array_unique( $GLOBALS['agents'] ) ), strpos( implode( ' ', $GLOBALS['asked'] ) . GuardNgin_Holes::AGENT, 'example' ) ) );
	same( 'holes: GuardNgin is not sent to anybody', false, strpos( implode( ' ', $GLOBALS['asked'] ), 'guardngin' ) );

	$at = static function ( $version ) use ( $cf7 ) {
		$GLOBALS['plugins'][ $cf7 ]['Version'] = $version;
		$ids = array_keys( array_column( GuardNgin_Check_Updates::holes(), null, 'id' ) );
		return implode( ' ', preg_grep( '~^updates-holes?~', $ids ) );
	};
	$n = holes_asked();
	foreach ( array( '6.2.5' => 'updates-holes', '6.2.5.0' => 'updates-holes', '6.2' => 'updates-hole-plugin-contact-form-7-6-2-5', '5.3.1' => 'updates-hole-plugin-contact-form-7-6-2-5', '6.2.7' => 'updates-holes', '' => 'updates-holes updates-holes-numbers', '7.0' => 'updates-holes updates-holes-numbers' ) as $version => $want ) {
		same( "holes version '$version'", $want, $at( (string) $version ) );
	}
	same( 'holes: comparing asks nobody', $n, holes_asked() );
	holes_round();
	same( 'holes: answers are kept', $n, holes_asked() );
} );

group( 'holes: no fix, not in the list, paid', static function () {
	holes_site(
		array(
			'contact-form-7-datepicker/x.php' => array( 'Contact Form 7 Datepicker', '2.6.0' ),
			'made-for-us/x.php'               => array( 'Made For Us', '1.0' ),
			'wp-rocket/wp-rocket.php'         => array( 'WP Rocket', '3.23.2', 'own', '3.24.4' ),
			'hello-dolly/hello.php'           => array( 'Hello Dolly', '1.7.2', 'org' ),
		)
	);
	$all = holes_round();
	// lane 157: one clear next step. This plugin is switched off already.
	same( 'holes no fix', 'Next step: look for another plugin that does the same. It is switched off, but its files can still be attacked. When nobody needs it, delete it under Plugins. No version that solves this is known yet. Number of the hole: CVE-2020-11516.', $all['updates-hole-plugin-contact-form-7-datepicker-no-fix']['detail'] );
	same( 'holes unlisted', array( 'info', 'Not in the list of known holes: 1', 0 ), array( $all['updates-holes-unlisted']['status'], $all['updates-holes-unlisted']['title'], strpos( $all['updates-holes-unlisted']['detail'], 'Made For Us 1.0.' ) ) );
	same( 'holes: a plugin that is only sold is compared', 0, strpos( $all['updates-hole-plugin-wp-rocket-3-24-4']['detail'], 'Solved in version 3.24.4. Version 3.24.4 is ready' ) );
	unset( $GLOBALS['plugins']['contact-form-7-datepicker/x.php'], $GLOBALS['plugins']['wp-rocket/wp-rocket.php'] );
	$all = holes_round();
	same( 'holes: the unlisted one is not in the good number', 'No known security holes in 2 that could be compared', $all['updates-holes']['title'] );
	same( 'holes: answers of deleted plugins are gone', array( 'core/7.2', 'org/hello-dolly', 'org/made-for-us', 'plugin/hello-dolly', 'plugin/made-for-us' ), array_keys( (static function ( $l ) {
		ksort( $l );
		return $l;
	})( get_option( GuardNgin_Holes::OPTION ) ) ) );
} );

group( 'holes: the paid UpdraftPlus', static function () {
	$ids = static function ( $version ) {
		holes_site( array( 'updraftplus/updraftplus.php' => array( 'UpdraftPlus - Backup/Restore', $version, 'own' ) ) );
		return implode( ' ', array_keys( holes_round() ) );
	};
	same( 'paid: as the free 1.26.15', 'updates-hole-plugin-updraftplus-2-26-16', $ids( '2.26.15.3' ) );
	same( 'paid: solved', 'updates-holes', $ids( '2.26.16.1' ) );
	same( 'paid: its own numbers in the list', 'updates-hole-plugin-updraftplus-2-26-16', $ids( '2.23.1.5' ) );
	same( 'paid: another first digit is not known', 'updates-holes updates-holes-numbers', $ids( '3.1.0' ) );
	// Another paid plugin in the folder of a free one: never compare across.
	holes_site( array( $GLOBALS['holes_cf7'] => array( 'Contact Form 7 Gold', '5.0', 'own' ) ) );
	same( 'paid: not compared', 'updates-holes updates-holes-numbers', implode( ' ', array_keys( holes_round() ) ) );
	// "<= 1.13.12" with the extra component of the paid version.
	$GLOBALS['org']['updraftplus']['version'] = '1.13.12';
	same( 'paid: the extra component does not hide a hole', 1, preg_match( '~^updates-hole-plugin-updraftplus~', $ids( '2.13.12.5' ) ) );
	$GLOBALS['org']['updraftplus']['version'] = '1.26.17';
} );

group( 'holes: WordPress and themes', static function () {
	holes_site( array() );
	$GLOBALS['wp_is']  = '6.4.1';
	$divi              = new Fake_Theme( 'Divi', '5.8' );
	$GLOBALS['themes'] = array( 'Divi' => $divi, 'client-child' => new Fake_Theme( 'Client Child', '1.0', $divi ) );
	$GLOBALS['site_options']['_site_transient_update_core'] = (object) array( 'updates' => array( (object) array( 'response' => 'upgrade', 'current' => '7.2' ) ) );
	$all = holes_round();
	same( 'core hit', array( 'Known security hole: WordPress 6.4.1', 0 ), array( $all['updates-hole-core-7-2']['title'], strpos( $all['updates-hole-core-7-2']['detail'], 'Update to 7.2: Dashboard > Updates.' ) ) );
	same( 'theme hit', array( 0, 1 ), array( strpos( $all['updates-hole-theme-divi-5-12-0']['detail'], 'WordPress does not offer it here. Get it from the maker, and install it under Appearance > Themes after a backup.' ), substr_count( $all['updates-hole-theme-divi-5-12-0']['detail'], 'Solved in version 5.12.0.' ) ) ); // lane 157
	same( 'child theme: its name goes nowhere', array( false, 0 ), array( strpos( implode( ' ', $GLOBALS['asked'] ), 'client' ), strpos( $all['updates-holes-private']['detail'], 'Child theme: Client Child 1.0. That is normal' ) ) );
	same( 'child theme: nothing is said about plugins', 0, preg_match( '~[Pp]lugin|Look who~', $all['updates-holes-private']['detail'] ) );
	// After the update the old answer does not count: it was about another version.
	$GLOBALS['wp_is'] = '7.2';
	$now              = array_column( GuardNgin_Check_Updates::holes(), null, 'id' );
	same( 'core: a new version is not checked yet', 0, strpos( $now['updates-holes-unasked']['detail'], 'WordPress 7.2.' ) );
} );

group( 'holes: the servers are down', static function () {
	$cf7   = $GLOBALS['holes_cf7'];
	$sites = array( $cf7 => array( 'Contact Form 7', '6.2.7', 'org' ), 'hello-dolly/hello.php' => array( 'Hello Dolly', '1.7.2', 'org' ) );
	holes_site( $sites, array( 'contact-form-7' ) );
	$all = holes_round();
	same( 'down: one bad call does not stop the others', array( 'No known security holes in 2 that could be compared', 'Not checked for known holes: 1' ), array( $all['updates-holes']['title'], $all['updates-holes-unasked']['title'] ) );
	same( 'down: unknown is not ok', 'ask', $all['updates-holes-unasked']['status'] );

	holes_site( $sites );
	holes_round();
	$age = static function ( $seconds ) {
		foreach ( $GLOBALS['options'][ GuardNgin_Holes::OPTION ] as $k => $one ) {
			$GLOBALS['options'][ GuardNgin_Holes::OPTION ][ $k ]['time'] = time() - $seconds;
		}
	};
	$age( 2 * DAY_IN_SECONDS );
	$GLOBALS['down']  = array( 'http' );
	$GLOBALS['asked'] = array();
	same( 'down for two days: the last answers still count', array( 'updates-holes', 'updates-old' ), array_keys( holes_round() ) );
	same( 'down: asked again', 3, count( $GLOBALS['asked'] ) );
	$age( 4 * DAY_IN_SECONDS );
	$all = holes_round();
	same( 'down for days: one line, with the date', array( array( 'updates-holes-unasked', 'updates-old' ), 1 ), array( array_keys( $all ), preg_match( '~Last answer: ' . gmdate( 'Y-m-d', time() - 4 * DAY_IN_SECONDS ) . '\.~', $all['updates-holes-unasked']['detail'] ) ) );

	// A page of a firewall, an answer about something else, and half an answer are no answers.
	foreach ( array( 'a page' => '<html>no</html>', 'another one' => file_get_contents( __DIR__ . '/samples/list-updraftplus.json' ), 'half' => '{"error":0,"data":{"plugin":"contact-form-7","name":"x"}}' ) as $n => $body ) {
		holes_site( $sites );
		$real              = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $body ) {
			return strpos( $url, 'wpvulnerability.net/plugin/contact-form-7' ) ? array( 'code' => 200, 'headers' => array(), 'body' => $body ) : $real( $url, $args );
		};
		same( "down: $n is no answer", 'Not checked for known holes: 1', holes_round()['updates-holes-unasked']['title'] );
	}
} );

group( 'holes: which server is asked, and how often', static function () {
	$many = array();
	for ( $i = 1; $i < 9; $i++ ) {
		$many[ "p$i/p$i.php" ] = array( "P$i", '1.0' );
	}
	holes_site( $many, array( 'http' ) );
	holes_round();
	same( 'stop: three calls to each dead server', 6, count( $GLOBALS['asked'] ) );
	// Two that fail, one that works, again and again: the server is not dead.
	holes_site( $many, array( 'p1/', 'p2/', 'p4/', 'p5/', 'p7/', 'p8/' ) );
	$job = new GuardNgin_Job();
	GuardNgin_Check_Updates::ask_list( $job );
	same( 'stop: only calls in a row count', 9, count( $GLOBALS['asked'] ) );
	// The oldest answer first.
	$GLOBALS['down']  = array();
	$GLOBALS['asked'] = array();
	$old              = array();
	foreach ( array( 'p1' => 2, 'p2' => 5, 'p3' => 3 ) as $slug => $days ) {
		$old[ "plugin/$slug" ] = array( 'time' => time() - $days * DAY_IN_SECONDS, 'known' => false, 'holes' => array() );
	}
	holes_site( array_slice( $many, 0, 3 ) );
	$old['core/7.2'] = array( 'time' => time(), 'known' => true, 'holes' => array() );
	$GLOBALS['options'][ GuardNgin_Holes::OPTION ] = $old;
	GuardNgin_Check_Updates::ask_list( new GuardNgin_Job() );
	same( 'order: the oldest answer first', 'p2 p3 p1', implode( ' ', array_map( 'basename', $GLOBALS['asked'] ) ) );
} );

group( 'holes: ranges', static function () {
	$ids = static function ( $version, $ranges, $name = 'P', $slug = 'p' ) {
		$GLOBALS['lists'] = array( $slug => $ranges );
		holes_site( array( "$slug/p.php" => array( $name, $version, 'updraftplus' === $slug ? 'own' : null ) ) );
		$all = holes_round();
		return implode( ' ', preg_grep( '~^updates-hole~', array_keys( $all ) ) ) . ( isset( $all['updates-hole-plugin-p-1-5'] ) ? ( strpos( $all['updates-hole-plugin-p-1-5']['detail'], ' It needs a version newer than 1.5.' ) ? ': newer' : ': this one' ) : '' ); // lane 157: the next step comes first.
	};
	same( 'range: up to and with 1.5', 'updates-hole-plugin-p-1-5: newer', $ids( '1.5', array( array( null, null, '1.5', 'le', '0' ) ) ) );
	same( 'range: the stricter end wins', 'updates-hole-plugin-p-1-5: newer', $ids( '1.2', array( array( null, null, '1.5', 'lt', '0' ), array( null, null, '1.5', 'le', '0' ) ) ) );
	same( 'range: not yet', 'updates-holes', $ids( '1.2', array( array( '1.3', 'ge', '1.5', 'lt', '0' ) ) ) );
	same( 'range: all versions, no fix', 'updates-hole-plugin-p-no-fix', $ids( '1.2', array( array( null, null, null, null, '1' ) ) ) );
	same( 'range: an end nobody knows', 'updates-hole-plugin-p-no-fix', $ids( '1.2', array( array( '1.0', 'ge', null, null, '0' ) ) ) );
	same( 'range: says nothing, so it is not ok', 'updates-holes updates-holes-numbers', $ids( '1.2', array( array( null, null, null, null, '0' ) ) ) );
	same( 'range: a sign that nobody knows is not ok', 'updates-holes updates-holes-numbers', $ids( '1.2', array( array( null, null, '1.5', 'about', '0' ) ) ) );
	same( 'range: paid, up to and with 1.26.12', 'updates-hole-plugin-updraftplus-2-26-12', $ids( '2.26.12.5', array( array( null, null, '1.26.12', 'le', '0' ) ), 'UpdraftPlus - Backup/Restore', 'updraftplus' ) );
	$GLOBALS['lists'] = array();

	// Is it the plugin on wordpress.org at all? Without an answer nobody knows.
	holes_site( array( 'wp-rocket/wp-rocket.php' => array( 'WP Rocket', '3.99' ) ), array( 'api.wordpress.org' ) );
	same( 'which plugin is this: not known', 0, strpos( holes_round()['updates-holes-unasked']['detail'], 'WP Rocket 3.99.' ) );
	holes_site( array( $GLOBALS['holes_cf7'] => array( 'Contact Form 7', '5.0' ) ) );
	$GLOBALS['plugins'][ $GLOBALS['holes_cf7'] ]['UpdateURI'] = 'https://example.com/updates/';
	same( 'its maker says it is another plugin', true, isset( holes_round()['updates-holes-numbers'] ) );
	$GLOBALS['plugins'][ $GLOBALS['holes_cf7'] ]['UpdateURI'] = 'https://wordpress.org/plugins/contact-form-7/';
	same( 'its maker says it is this plugin', true, isset( holes_round()['updates-hole-plugin-contact-form-7-6-2-5'] ) );
} );

group( 'holes: test versions', static function () {
	foreach ( array( '4.0.0-RC1' => '4.0.0', '3.0-beta1' => '3.0', '2.0b' => '2.0', '6.0-rc2' => '6.0', '10.0.0-dev' => '10.0.0', '4.0-RC1' => '4.0.0', '3.1-beta1' => '3.1' ) as $test => $final ) {
		same( "test version $test", array( true, false, true ), array( GuardNgin_Holes::cmp( $test, $final, 'lt' ), GuardNgin_Holes::cmp( $final, $test, 'le' ), GuardNgin_Holes::cmp( $test, '1.9', 'gt' ) ) );
	}
	foreach ( array( array( '2.0.0+build5', '2.0', 'eq' ), array( '2.0+7', '2.0.1', 'lt' ), array( '2.0', '2.0.0+build5', 'ge' ), array( '2.0.0-RC1+build5', '2.0', 'lt' ), array( '5.0', '5.0.0', 'eq' ), array( '5.0.0-RC1', '5.0-RC1', 'eq' ), array( '5.0.0.1', '5.0', 'gt' ), array( '10.0', '1', 'gt' ), array( '20.0.10', '20.0.1', 'gt' ), array( '1.10', '1.9', 'gt' ) ) as $c ) {
		same( 'version ' . implode( ' ', $c ), true, GuardNgin_Holes::cmp( ...$c ) );
	}
	$GLOBALS['lists'] = array( 'p' => array( array( null, null, '4.0.0', 'lt', '0' ) ) );
	holes_site( array( 'p/p.php' => array( 'P', '4.0.0-RC1' ) ) );
	same( 'test version: its hole is seen', true, isset( holes_round()['updates-hole-plugin-p-4-0-0'] ) );
	$GLOBALS['lists'] = array();
} );

group( 'holes: an answer that is too big', static function () {
	$many = static function ( $n ) {
		$out = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$out[] = array( null, null, "0.$i", 'lt', '0' );
		}
		return $out;
	};
	$state = static function ( $ranges ) {
		$GLOBALS['lists'] = array( 'p' => $ranges );
		holes_site( array( 'p/p.php' => array( 'P', '1.0' ) ) );
		$all = holes_round();
		return array( isset( $all['updates-holes-unasked'] ) ? $all['updates-holes-unasked']['status'] : '', $all['updates-holes']['title'] );
	};
	same( 'big: 500 ranges are read', array( '', 'No known security holes in 2 that could be compared' ), $state( $many( 500 ) ) );
	same( 'big: more is not checked', array( 'ask', 'No known security holes in 1 that could be compared' ), $state( $many( 501 ) ) );
	$GLOBALS['lists'] = array();
	$real             = $GLOBALS['server'];
	foreach ( array( 1 => array( 1048576, false ), 2 => array( 1048577, true ) ) as $n => $x ) {
		holes_site( array( 'p/p.php' => array( 'P', '1.0' ) ) );
		$real              = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $x ) {
			$GLOBALS['limit'] = $args['limit_response_size'];
			return strpos( $url, 'net/plugin/p/' ) ? array( 'code' => 200, 'headers' => array(), 'body' => str_pad( '{"error":0,"data":{"plugin":"p","name":"P","vulnerability":null}}', $x[0] ) ) : $real( $url, $args );
		};
		same( "big: bytes $n", $x[1], isset( holes_round()['updates-holes-unasked'] ) );
	}
	same( 'big: not even read', 1048577, $GLOBALS['limit'] );
} );

group( 'holes: plugins made for one client', static function () {
	$sent = static function ( $plugin, $uri, $update = '', $offer = null, $author = '' ) {
		holes_site( array( "$plugin/x.php" => array( 'Special', '1.0', $offer ) ) );
		$GLOBALS['plugins'][ "$plugin/x.php" ]['PluginURI'] = $uri;
		$GLOBALS['plugins'][ "$plugin/x.php" ]['UpdateURI'] = $update;
		$GLOBALS['plugins'][ "$plugin/x.php" ]['AuthorURI'] = $author;
		$all  = holes_round();
		$sent = (bool) strpos( implode( ' ', $GLOBALS['asked'] ), $plugin );
		$id   = $sent ? 'updates-holes-unlisted' : 'updates-holes-private';
		same( "private: '$uri' $update $offer $author is in the right line", array( 'info', 'Special 1.0.', false ), array( $all[ $id ]['status'], substr( str_replace( 'Plugins: ', '', $all[ $id ]['detail'] ), 0, 12 ), isset( $all[ $sent ? 'updates-holes-private' : 'updates-holes-unlisted' ] ) ) );
		return $sent;
	};
	foreach ( array( '', 'https://www.example.com/', 'http://example.com/plugin', 'https://dev.example.com/', 'example.com', 'no address' ) as $uri ) {
		same( "private: '$uri' goes nowhere", false, $sent( 'client-special', $uri ) );
	}
	same( 'private: updates switched off by its maker', false, $sent( 'client-special', '', 'false' ) );
	same( 'sold: Plugin URI', true, $sent( 'client-special', 'https://maker.example.org/' ) );
	same( 'sold: a name that only ends the same', true, $sent( 'client-special', 'https://notexample.com/' ) );
	same( 'sold: Update URI', true, $sent( 'client-special', '', 'https://maker.example.org/x' ) );
	same( 'sold: an offer of its maker', true, $sent( 'client-special', '', '', 'own' ) );

	same( 'sold: Author URI', true, $sent( 'client-special', '', '', null, 'https://maker.example.org/' ) );
	same( 'private: Author URI of the website itself', false, $sent( 'client-special', '', '', null, 'https://www.example.com/' ) );
	$readme = static function ( $text, $name = 'readme.txt' ) use ( $sent ) {
		wipe( WP_PLUGIN_DIR . '/client-special' );
		mkdir( WP_PLUGIN_DIR . '/client-special', 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/client-special/$name", $text );
		$is = $sent( 'client-special', '' );
		wipe( WP_PLUGIN_DIR . '/client-special' );
		return $is;
	};
	same( 'sold: readme with a stable tag', true, $readme( "=== X ===\r\nStable tag: 1.0\r\n" ) );
	same( 'sold: readme with contributors', true, $readme( "=== X ===\nContributors: anna\n" ) );
	same( 'private: a readme of another kind', false, $readme( "Made for the client.\nThe contributors: see the contract, no stable tag: none" ) );

	// Closed plugin, no offer, no address: only its readme says that it is public.
	holes_site( array( 'display-widgets/x.php' => array( 'Display Widgets', '2.7' ) ) );
	$GLOBALS['plugins']['display-widgets/x.php']['PluginURI'] = '';
	same( 'closed without any sign: never "nobody has reported"', array( 1, 0 ), (static function ( $all ) {
		return array( preg_match( '~^Not checked, looks made for this website: 1$~', $all['updates-holes-private']['title'] ), preg_match( '~Nobody has reported~', implode( ' ', array_column( $all, 'detail' ) ) ) );
	})( holes_round() ) );
	mkdir( WP_PLUGIN_DIR . '/display-widgets', 0777, true );
	file_put_contents( WP_PLUGIN_DIR . '/display-widgets/readme.txt', "=== Display Widgets ===\nStable tag: 2.7\n" );
	same( 'closed: found by its readme', true, isset( holes_round()['updates-closed-display-widgets-security'] ) );
	wipe( WP_PLUGIN_DIR . '/display-widgets' );

	// It was on wordpress.org last week, has no address in its head, and is closed now: no offer any more.
	holes_site( array( 'display-widgets/x.php' => array( 'Display Widgets', '2.7' ) ) );
	$GLOBALS['plugins']['display-widgets/x.php']['PluginURI'] = '';
	$GLOBALS['options'][ GuardNgin_Holes::OPTION ] = array( 'org/display-widgets' => array( 'time' => time() - 2 * DAY_IN_SECONDS, 'state' => 'open', 'name' => 'Display Widgets', 'version' => '2.7', 'changed' => time() ) );
	same( 'private: known there before, so it is asked again', true, isset( holes_round()['updates-closed-display-widgets-security'] ) );
} );

group( 'holes: in small pieces', static function () {
	holes_site( array( $GLOBALS['holes_cf7'] => array( 'Contact Form 7', '6.2.7', 'org' ), 'hello-dolly/hello.php' => array( 'Hello Dolly', '1.7.2', 'org' ) ) );
	$clock = new ReflectionProperty( 'GuardNgin_Job', 'clock' );
	PHP_VERSION_ID < 80100 && $clock->setAccessible( true );
	$real              = $GLOBALS['server'];
	$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $clock ) {
		$clock->setValue( null, array( microtime( true ) - 11, 10 ) ); // This call took the whole time.
		return $real( $url, $args );
	};
	$job    = new GuardNgin_Job();
	$pieces = array();
	do {
		GuardNgin_Job::clock();
		$items    = GuardNgin_Check_Updates::ask_list( $job );
		$pieces[] = count( $GLOBALS['asked'] );
	} while ( null === $items && count( $pieces ) < 9 );
	GuardNgin_Job::clock( null );
	same( 'pieces: one call in each request, none twice', array( 1, 2, 3 ), $pieces );
	same( 'pieces: nothing is lost', 3, count( get_option( GuardNgin_Holes::OPTION ) ) );
} );

group( 'plugins that nobody looks after', static function () {
	holes_site(
		array(
			'display-widgets/x.php'           => array( 'Display Widgets', '2.7' ),
			'contact-form-7-datepicker/x.php' => array( 'Contact Form 7 Datepicker', '2.6.0', 'org' ),
			'hello-dolly/hello.php'           => array( 'Hello Dolly', '1.7.2', 'org' ),
		)
	);
	$all = holes_round();
	same( 'closed for security', array( 'Closed for a security reason: Display Widgets', 'Closed since 2021-01-30. Reason: Security Issue. It gets no updates any more. Replace it, then delete it.' ), array( $all['updates-closed-display-widgets-security']['title'], $all['updates-closed-display-widgets-security']['detail'] ) );
	same( 'old', array( 'ask', 'Plugins without an update for two years: 1', 0 ), array( $all['updates-old']['status'], $all['updates-old']['title'], strpos( $all['updates-old']['detail'], 'Contact Form 7 Datepicker (2013-09-09).' ) ) );

	holes_site( array( 'display-widgets/x.php' => array( 'Widgets of the Client', '1.0' ) ) );
	same( 'closed: perhaps another plugin with the same folder', array( 'Closed on wordpress.org: Widgets of the Client', 1 ), array( holes_round()['updates-closed-display-widgets']['title'], preg_match( '~There it is called Display Widgets\.~', holes_round()['updates-closed-display-widgets']['detail'] ) ) );

	// The free plugin with this folder name is old, but ours comes from somewhere else.
	holes_site( array( 'contact-form-7-datepicker/x.php' => array( 'Datepicker of the Agency', '9.0', 'own' ) ) );
	same( 'old: not ours', false, isset( holes_round()['updates-old'] ) );

	holes_site( array( 'display-widgets/x.php' => array( 'Display Widgets', '9.0', 'own' ) ) );
	same( 'closed: not ours', false, isset( holes_round()['updates-closed-display-widgets-security'] ) );
	$keep = $GLOBALS['org']['hello-dolly'];
	$GLOBALS['org']['hello-dolly']['last_updated'] = 'soon';
	holes_site( array( 'hello-dolly/hello.php' => array( 'Hello Dolly', '1.7.2', 'org' ) ) );
	same( 'old: no date is not fine', array( false, true ), array( isset( holes_round()['updates-old'] ), isset( holes_round()['updates-old-unasked'] ) ) );
	$GLOBALS['org']['hello-dolly'] = $keep;

	holes_site( array( 'hello-dolly/hello.php' => array( 'Hello Dolly', '1.7.2', 'org' ) ), array( 'api.wordpress.org' ) );
	$all = holes_round();
	same( 'old: no answer', array( 'ask', false, 1 ), array( $all['updates-old-unasked']['status'], isset( $all['updates-old'] ), preg_match( '~Last answer: never~', $all['updates-old-unasked']['detail'] ) ) );

	// Closed since yesterday: WordPress has no update information any more, so the answer of last week is not enough.
	holes_site( array( 'hello-dolly/hello.php' => array( 'Hello Dolly', '1.7.2', 'org' ) ) );
	holes_round();
	$GLOBALS['options'][ GuardNgin_Holes::OPTION ]['org/hello-dolly']['time'] -= DAY_IN_SECONDS;
	$GLOBALS['asked'] = array();
	holes_round();
	same( 'closed: not asked every day', array(), $GLOBALS['asked'] );
	$GLOBALS['site_options']['_site_transient_update_plugins']->no_update = array();
	$keep                          = $GLOBALS['org']['hello-dolly'];
	$GLOBALS['org']['hello-dolly'] = array( 'error' => 'closed', 'name' => 'Hello Dolly', 'closed' => true, 'closed_date' => '2026-12-30', 'reason' => false );
	same( 'closed: seen the next day', 1, preg_match( '~^Closed since 2026-12-30\. Reason: not published yet~', holes_round()['updates-closed-hello-dolly']['detail'] ) );
	$GLOBALS['org']['hello-dolly'] = $keep;
} );

group( 'updates that do not fit', static function () {
	file_put_contents( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	$cf7   = $GLOBALS['holes_cf7'];
	$other = 'other/other.php';
	holes_site( array( $cf7 => array( 'Contact Form 7', '6.2.4', 'org', '6.2.7' ), $other => array( 'Other', '1', 'own', '2' ) ) );
	$GLOBALS['options'][ GuardNgin_Update_Plan::OPTION ] = array( 'auto' => 0, 'since' => 1 ); // lane less-notices: somebody has switched it off.
	$needs = static function ( $file, $php, $wp ) {
		$o = $GLOBALS['site_options']['_site_transient_update_plugins']->response[ $file ];
		$o->requires_php = $php;
		$o->requires     = $wp;
	};
	$look = static function () {
		return array_column( GuardNgin_Check_Updates::compare(), null, 'id' );
	};
	$needs( $cf7, '99.3', '7.1' );
	$needs( $other, '7.4', '6.2' );
	$all = $look();
	same( 'fit: only what fits is offered', array( 'Plugin updates: 1', 0 ), array( $all['updates-plugins']['title'], strpos( $all['updates-plugins']['detail'], 'Other 1 > 2.' ) ) );
	same( 'fit: PHP', array( 'ask', 0, 1, 'hosting' ), array( $all['updates-need-php']['status'], strpos( $all['updates-need-php']['detail'], 'Contact Form 7 6.2.7 needs PHP 99.3. This website has PHP ' . PHP_VERSION . '. Do not install them' ), preg_match( '~hosting company for PHP 99\.3 or newer~', $all['updates-need-php']['detail'] ), GuardNgin_Tools::place( array( 'items' => array( $all['updates-need-php'] ) ) )['items'][0]['where'] ) );
	same( 'fit: nothing else is said', array( false, false ), array( isset( $all['updates-need-wordpress'] ), isset( $all['updates-need-unknown'] ) ) );
	same( 'fit: a hole says it too', 1, preg_match( '~Backup first\. It needs PHP 99\.3 first\.~', holes_round()['updates-hole-plugin-contact-form-7-6-2-5']['detail'] ) );

	$needs( $other, false, '7.3' );
	$all = $look();
	same( 'fit: nothing fits', array( 'info', 'No plugin update that fits this website' ), array( $all['updates-plugins']['status'], $all['updates-plugins']['title'] ) );
	same( 'fit: WordPress', 'Other 2 needs WordPress 7.3. This website has WordPress 7.2. First update WordPress to 7.3 or newer: Dashboard > Updates.', $all['updates-need-wordpress']['detail'] );
	$GLOBALS['wp_is'] = '7.3-RC1';
	same( 'fit: a test version counts, as in WordPress', false, isset( $look()['updates-need-wordpress'] ) );
	$GLOBALS['wp_is'] = '7.2';
	$needs( $other, PHP_VERSION, '7.2.0' );
	same( 'fit: exactly this version', false, isset( $look()['updates-need-wordpress'] ) );
	$needs( $other, null, null );
	$all = $look();
	same( 'fit: the maker does not say it', array( false, 'Plugin updates: 1', 1 ), array( isset( $all['updates-need-unknown'] ), $all['updates-plugins']['title'], preg_match( '~after each one\. Not known which PHP and WordPress they need, look at the website of the maker first: Other 2\.$~', $all['updates-plugins']['detail'] ) ) );

	$GLOBALS['themes'] = array( 'shop' => new Fake_Theme( 'Shop', '1.0' ) );
	$GLOBALS['site_options']['_site_transient_update_themes'] = (object) array( 'response' => array( 'shop' => array( 'new_version' => '2.0', 'requires' => '9.0', 'requires_php' => '7.4' ), 'gone' => array( 'new_version' => '2.0' ) ) );
	$all = $look();
	same( 'fit: themes', array( 'No theme update that fits this website', 0 ), array( $all['updates-themes']['title'], strpos( $all['updates-need-wordpress']['detail'], 'Shop 2.0 needs WordPress 9.0.' ) ) );

	$GLOBALS['site_options']['_site_transient_update_themes']->response['shop'] = array( 'new_version' => '2.0' );
	same( 'fit: a theme that does not say it', 'Shop 1.0 > 2.0. Not known which PHP and WordPress they need, look at the website of the maker first: Shop 2.0.', $look()['updates-themes']['detail'] );

	$core = static function ( $php ) {
		$GLOBALS['site_options']['_site_transient_update_core'] = (object) array( 'updates' => array( (object) array( 'response' => 'upgrade', 'current' => '8.0', 'php_version' => $php ) ) );
	};
	$core( '7.4' );
	same( 'fit: WordPress itself', 'Version 8.0 is ready. Backup first.', $look()['updates-core']['detail'] );
	$core( '99.0' );
	$all = $look();
	same( 'fit: not WordPress itself', array( 'Version 8.0 does not fit this website yet: it needs PHP 99.0. Do not update before that.', 0 ), array( $all['updates-core']['detail'], strpos( $all['updates-need-php']['detail'], 'WordPress 8.0 needs PHP 99.0' ) ) );
	// WordPress has an answer, and nothing is new. Without any answer: see test-truth.php.
	$GLOBALS['site_options'] = array( '_site_transient_update_core' => (object) array( 'updates' => array( (object) array( 'response' => 'latest', 'current' => '7.2' ) ) ) );
	same( 'fit: nothing waits', array( 'Newest version.', false, false ), array( $look()['updates-core']['detail'], isset( $look()['updates-need-wordpress'] ), isset( $look()['updates-need-php'] ) ) );
} );

if ( ! class_exists( 'GuardNgin_Events' ) ) {
	/** Until the real one of lane auto is there: the same interface. */
	class GuardNgin_Events {
		private static $own = array();
		public static function add( string $type, string $id, string $status, string $title, array $data = array() ) {
			$GLOBALS['options']['guardngin_events'][] = array( 'time' => time(), 'type' => $type, 'id' => substr( $id, 0, 100 ), 'status' => $status, 'title' => $title, 'user' => '', 'data' => $data );
		}
		public static function all( int $since = 0, int $limit = 200 ) {
			return array_reverse( (array) get_option( 'guardngin_events', array() ) );
		}
		public static function own( callable $do, string $why ) {
			self::$own[] = $why;
			try {
				return $do();
			} finally {
				array_pop( self::$own );
			}
		}
		public static function is_own(): bool {
			return (bool) self::$own;
		}
	}
}
if ( ! class_exists( 'Core_Upgrader' ) ) {
	class Core_Upgrader {}
	class Language_Pack_Upgrader {}
}
if ( ! function_exists( 'get_theme_root' ) ) {
	function get_theme_root() {
		return WP_CONTENT_DIR . '/themes';
	}
}

/**
 * Put a version of something on the disk. Empty = delete it.
 *
 * @param string $what    core, plugin or theme.
 * @param string $version Version.
 */
function on_disk( $what, $version ) {
	$files = array(
		'core'   => array( ABSPATH . WPINC . '/version.php', "<?php\n/** @global string \$wp_version */\n\$wp_version = '$version';\n" ),
		'plugin' => array( WP_PLUGIN_DIR . '/shop/shop.php', "<?php\n/*\n * Plugin Name: My Shop\n * Version: $version\n */" ),
		'theme'  => array( WP_CONTENT_DIR . '/themes/look/style.css', "/*\nTheme Name: My Look\nVersion: $version\n*/" ),
	);
	list( $file, $text ) = $files[ $what ];
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	'' === $version ? unlink( $file ) : file_put_contents( $file, $text );
}

/** A website with version 1.0 of everything, and nothing in the record. */
function record_site() {
	$GLOBALS['options']      = array();
	$GLOBALS['hooks']        = array();
	$GLOBALS['plugins']      = array( 'shop/shop.php' => array( 'Name' => 'My Shop', 'Version' => '1.0' ) );
	$GLOBALS['themes']       = array( 'look' => new Fake_Theme( 'My Look', '1.0' ) );
	$GLOBALS['site_options'] = array(
		'_site_transient_update_plugins' => (object) array( 'response' => array( 'shop/shop.php' => (object) array( 'new_version' => '2.0' ) ) ),
		'_site_transient_update_themes'  => (object) array( 'response' => array( 'look' => array( 'new_version' => '2.0' ) ) ),
	);
	foreach ( array( 'core', 'plugin', 'theme' ) as $what ) {
		on_disk( $what, '1.0' );
	}
	GuardNgin_Record::init();
}

/**
 * The hooks of WP_Upgrader::run() in WordPress 7.2, in the same order.
 *
 * @param array         $extra    hook_extra.
 * @param callable|null $copy     Puts the new files there, gives the result. Null = the download did not work.
 * @param array         $options  Other options.
 * @param object        $upgrader Upgrader.
 */
function wp_run( $extra, $copy, $options = array(), $upgrader = null ) {
	$upgrader = $upgrader ? $upgrader : new stdClass();
	apply_filters( 'upgrader_package_options', $options + array( 'clear_destination' => true, 'hook_extra' => $extra ) );
	apply_filters( 'upgrader_pre_download', false, 'https://example.com/x.zip', $upgrader, $extra );
	if ( ! $copy ) {
		return;
	}
	apply_filters( 'upgrader_source_selection', '/tmp/x/shop/', '/tmp/x', $upgrader, $extra );
	$result = $copy();
	same( 'record: the result is not changed', true, apply_filters( 'upgrader_install_package_result', $result, $extra ) === $result );
}

/**
 * Status and title of the events, oldest first. Then the list is empty again.
 *
 * @return array
 */
function record_events() {
	$all                   = GuardNgin_Events::all();
	$GLOBALS['last_event'] = $all ? $all[0] : null;
	$out                   = array();
	foreach ( array_reverse( $all ) as $e ) {
		same( 'record: type', 'update', $e['type'] );
		$out[] = $e['status'] . ' ' . $e['title'];
	}
	unset( $GLOBALS['options']['guardngin_events'] );
	return $out;
}

/**
 * New files of a version that arrive well.
 *
 * @param string $what    core, plugin or theme.
 * @param string $version Version.
 * @return callable
 */
function arrives( $what, $version ) {
	return static function () use ( $what, $version ) {
		on_disk( $what, $version );
		return array( 'destination' => 'x' );
	};
}

group( 'record: by hand', static function () {
	record_site();
	$GLOBALS['stub_user']['id'] = 3;
	wp_run( array( 'plugin' => 'shop/shop.php' ), static function () {
		same( 'record: the old version is written down before the files change', '1.0', get_option( GuardNgin_Record::OPEN )['plugin:shop/shop.php']['from'] );
		return arrives( 'plugin', '2.0' )();
	} );
	same( 'record: plugin', array( 'info Updated: My Shop 1.0 > 2.0' ), record_events() );
	$d = $GLOBALS['last_event']['data'];
	same( 'record: who and how', array( 'user3', 'person', '1.0', '2.0', true ), array( $d['who'], $d['how'], $d['from'], $d['to'], $d['ok'] ) );
	wp_run( array( 'theme' => 'look' ), arrives( 'theme', '2.0' ) );
	same( 'record: theme', array( 'info Updated: My Look 1.0 > 2.0' ), record_events() );
	do_action( 'shutdown' );
	same( 'record: finished ones are not told twice', array( array(), array() ), array( record_events(), get_option( GuardNgin_Record::OPEN ) ) );

	// WordPress itself.
	apply_filters( 'upgrader_pre_download', false, 'https://downloads.wordpress.org/release/wordpress-1.1.2-new-bundled.zip', new Core_Upgrader(), array() );
	$open = get_option( GuardNgin_Record::OPEN )['core:'];
	same( 'record: WordPress, the version it should get', array( '1.0', '1.1.2' ), array( $open['from'], $open['to'] ) );
	on_disk( 'core', '1.1.2' );
	do_action( '_core_updated_successfully', '1.1.2' );
	same( 'record: WordPress', array( 'info Updated: WordPress 1.0 > 1.1.2' ), record_events() );

	// A zip over the old plugin, with an older version in it.
	$zip                  = new stdClass();
	$zip->new_plugin_data = array( 'Version' => '1.5' );
	wp_run( array( 'type' => 'plugin', 'action' => 'install' ), arrives( 'plugin', '1.5' ), array(), $zip );
	same( 'record: uploaded zip', array( 'info Older version installed: My Shop 2.0 > 1.5' ), record_events() );
	// The first try of an upload, before somebody clicks "Replace".
	wp_run( array( 'type' => 'plugin', 'action' => 'install' ), static function () {
		return new WP_Error( 'folder_exists', 'Destination folder already exists.' );
	}, array( 'clear_destination' => false ), $zip );
	do_action( 'shutdown' );
	same( 'record: the question before a replace is no failure', array(), record_events() );
} );

group( 'record: it did not work', static function () {
	$plugin = array( 'plugin' => 'shop/shop.php' );
	record_site();
	// The old files are gone for a moment, WordPress puts them back at the end of the request.
	wp_run( $plugin, static function () {
		on_disk( 'plugin', '' );
		return new WP_Error( 'copy_failed', 'Could not copy file.' );
	} );
	add_action( 'shutdown', static function () {
		on_disk( 'plugin', '1.0' );
	}, 10, 0 );
	same( 'record: not told too early', array(), record_events() );
	do_action( 'shutdown' );
	same( 'record: failed', array( 'todo Update failed: My Shop stays at 1.0, not 2.0' ), record_events() );
	$d = $GLOBALS['last_event']['data'];
	same( 'record: reason', array( 'Could not copy file.', false, 'tool' ), array( $d['why'], $d['ok'], $d['how'] ) );

	record_site();
	$upgrader       = new stdClass();
	$upgrader->skin = new class() {
		public function get_errors() {
			return new WP_Error( 'no_package', 'Update package not available.' );
		}
	};
	wp_run( $plugin, null, array(), $upgrader );
	apply_filters( 'upgrader_pre_download', false, 'x', new Language_Pack_Upgrader(), array() );
	do_action( 'shutdown' );
	same( 'record: no download', array( array( 'todo Update failed: My Shop stays at 1.0, not 2.0' ), 'Update package not available.' ), array( record_events(), $GLOBALS['last_event']['data']['why'] ) );

	record_site();
	wp_run( $plugin, static function () {
		on_disk( 'plugin', '2.0' );
		return new WP_Error( 'x', 'Half of the files.' );
	} );
	do_action( 'shutdown' );
	same( 'record: half done is failed', array( 'todo Update failed: My Shop has version 2.0 now' ), record_events() );

	record_site();
	wp_run( $plugin, static function () {
		on_disk( 'plugin', '' );
		return new WP_Error( 'x', 'x' );
	} );
	do_action( 'shutdown' );
	same( 'record: files are gone', array( 'todo Update of My Shop broke off: its files are missing or damaged' ), record_events() );
} );

group( 'record: by itself', static function () {
	record_site();
	$plugin = array( 'plugin' => 'shop/shop.php' );
	$auto   = static function ( $kind, $result ) {
		do_action( 'automatic_updates_complete', array( $kind => array( (object) array( 'item' => (object) array( 'plugin' => 'shop/shop.php', 'theme' => 'look' ), 'name' => 'x', 'result' => $result ) ) ) );
	};
	do_action( 'pre_auto_update', 'plugin' );
	wp_run( $plugin, arrives( 'plugin', '2.0' ) );
	same( 'record auto: WordPress still tests the website', array(), record_events() );
	$auto( 'plugin', true );
	same( 'record auto: calm, and says who', array( array( 'info Updated: My Shop 1.0 > 2.0, by WordPress itself' ), 'auto' ), array( record_events(), $GLOBALS['last_event']['data']['how'] ) );

	// It broke the website, and WordPress put the old version back.
	$back = static function () use ( $plugin, $auto ) {
		on_disk( 'plugin', '1.0' );
		do_action( 'pre_auto_update', 'plugin' );
		wp_run( $plugin, arrives( 'plugin', '2.0' ) );
		on_disk( 'plugin', '1.0' );
		$auto( 'plugin', new WP_Error( 'x', 'The update contained a fatal error.' ) );
		do_action( 'shutdown' );
	};
	$back();
	$events = GuardNgin_Events::all();
	same( 'record auto: put back', array( 1, 'todo', 'Update failed: My Shop stays at 1.0, not 2.0, by WordPress itself', 'The update contained a fatal error.' ), array( count( $events ), $events[0]['status'], $events[0]['title'], $events[0]['data']['why'] ) );
	$back();
	same( 'record auto: the same failure is told once', 1, count( GuardNgin_Events::all() ) );
	$GLOBALS['site_options']['_site_transient_update_plugins']->response['shop/shop.php']->new_version = '2.1';
	$back();
	same( 'record auto: a failure of another version is news', 2, count( GuardNgin_Events::all() ) );
	record_events();

	do_action( 'pre_auto_update', 'core' );
	apply_filters( 'upgrader_pre_download', false, 'https://downloads.wordpress.org/release/wordpress-1.1.zip', new Core_Upgrader(), array() );
	do_action( '_core_updated_successfully', '1.1' );
	apply_filters( 'upgrader_pre_download', false, 'https://downloads.wordpress.org/release/wordpress-1.0-rollback.zip', new Core_Upgrader(), array() );
	do_action( '_core_updated_successfully', '1.0' );
	$auto( 'core', new WP_Error( 'rollback_was_required', 'Rolled back.' ) );
	do_action( 'shutdown' );
	same( 'record auto: WordPress rolled back', array( 'todo Update failed: WordPress stays at 1.0, not 1.1, by WordPress itself' ), record_events() );
} );

group( 'record: our own work', static function () {
	if ( ! method_exists( 'GuardNgin_Events', 'own' ) ) {
		return; // Not in this copy of the events yet.
	}
	record_site();
	GuardNgin_Check_Updates::record();
	GuardNgin_Events::own( static function () {
		wp_run( array( 'plugin' => 'shop/shop.php' ), arrives( 'plugin', '2.0' ) );
	}, 'update' );
	same( 'own: calm, and says who', array( array( 'info Updated: My Shop 1.0 > 2.0, by GuardNgin' ), 'guardngin' ), array( record_events(), $GLOBALS['last_event']['data']['how'] ) );
	// Somebody else changed the theme at the same moment: that must still be found.
	on_disk( 'theme', '9.0' );
	GuardNgin_Check_Updates::record();
	same( 'own: another change is still found', array( 'info Updated, not through WordPress: My Look 1.0 > 9.0' ), record_events() );
	wp_run( array( 'plugin' => 'shop/shop.php' ), arrives( 'plugin', '3.0' ) );
	same( 'own: not after it', array( 'info Updated: My Shop 2.0 > 3.0' ), record_events() );
} );

group( 'record: found by the round', static function () {
	record_site();
	GuardNgin_Check_Updates::record();
	same( 'record: the first look only remembers', array( array(), '1.0' ), array( record_events(), get_option( GuardNgin_Record::SEEN )['core:'] ) );
	on_disk( 'theme', '3.0' );
	GuardNgin_Check_Updates::record();
	same( 'record: not through WordPress', array( array( 'info Updated, not through WordPress: My Look 1.0 > 3.0' ), 'outside' ), array( record_events(), $GLOBALS['last_event']['data']['how'] ) );
	GuardNgin_Check_Updates::record();
	same( 'record: told once', array(), record_events() );
	wp_run( array( 'plugin' => 'shop/shop.php' ), arrives( 'plugin', '2.0' ) );
	record_events();
	GuardNgin_Check_Updates::record();
	same( 'record: the round does not repeat an update of WordPress', array(), record_events() );

	// The new version has another main file.
	$main = WP_PLUGIN_DIR . '/shop/';
	$move = static function ( $name, $version, $extra = '' ) use ( $main ) {
		return static function () use ( $main, $name, $version, $extra ) {
			unlink( $main . 'shop.php' );
			file_put_contents( $main . 'main.php', "<?php\n/*\n * Plugin Name: $name\n * Version: $version\n */" );
			$extra && file_put_contents( $main . 'extra.php', "<?php\n/*\n * Plugin Name: Extra\n * Version: 7.0\n */" );
			return array();
		};
	};
	$new = static function () use ( $main ) {
		wipe( rtrim( $main, '/' ) );
		record_site();
		GuardNgin_Check_Updates::record();
	};
	$new();
	wp_run( array( 'plugin' => 'shop/shop.php' ), $move( 'My Shop', '2.0', 'extra' ) );
	same( 'renamed: the same name', array( array( 'info Updated: My Shop 1.0 > 2.0' ), 'plugin:shop/main.php' ), array( record_events(), $GLOBALS['last_event']['id'] ) );
	$new();
	wp_run( array( 'plugin' => 'shop/shop.php' ), $move( 'My Shop Two', '2.0' ) );
	same( 'renamed: another name, the only one', array( 'info Updated: My Shop 1.0 > 2.0' ), record_events() );
	$GLOBALS['plugins'] = array( 'shop/main.php' => array( 'Name' => 'My Shop Two', 'Version' => '2.0' ) );
	GuardNgin_Check_Updates::record();
	same( 'renamed: told once', array(), record_events() );
	$new();
	$move( 'My Shop', '2.0' )();
	$GLOBALS['options'][ GuardNgin_Record::OPEN ] = array( 'plugin:shop/shop.php' => array( 'name' => 'My Shop', 'from' => '1.0', 'to' => '2.0', 'time' => time() - 2 * HOUR_IN_SECONDS, 'who' => '', 'how' => 'tool' ) );
	GuardNgin_Check_Updates::record();
	same( 'renamed: found later', array( 'info Updated: My Shop 1.0 > 2.0' ), record_events() );
	// Only the second plugin of the folder is left: that is not the new main file.
	$new();
	file_put_contents( $main . 'extra.php', "<?php\n/*\n * Plugin Name: Extra\n * Version: 7.0\n */" );
	$GLOBALS['plugins']['shop/extra.php'] = array( 'Name' => 'Extra', 'Version' => '7.0' );
	GuardNgin_Check_Updates::record();
	wp_run( array( 'plugin' => 'shop/shop.php' ), static function () use ( $main ) {
		unlink( $main . 'shop.php' );
		return array();
	} );
	same( 'renamed: not a second plugin that was there before', array( 'todo Update of My Shop broke off: its files are missing or damaged' ), record_events() );
	$new();
	on_disk( 'theme', '3.0' );
	on_disk( 'plugin', '2.0' );
	GuardNgin_Check_Updates::record();
	record_events();

	$main                      = isset( $GLOBALS['main_site'] ) ? $GLOBALS['main_site'] : null;
	$GLOBALS['main_site']      = false; // join 1517: a part before this one can have left another answer.
	$GLOBALS['stub_multisite'] = array( 1, 2 );
	on_disk( 'theme', '3.1' );
	GuardNgin_Check_Updates::record();
	same( 'record: only the main site of a network looks', array(), record_events() );
	$GLOBALS['main_site']      = $main;
	$GLOBALS['stub_multisite'] = false;
	on_disk( 'theme', '3.0' );

	// PHP was killed in the middle.
	$dead = static function ( $age, $from, $to ) {
		$GLOBALS['options'][ GuardNgin_Record::OPEN ] = array( 'plugin:shop/shop.php' => array( 'name' => 'My Shop', 'from' => $from, 'to' => $to, 'time' => time() - $age, 'who' => 'anna', 'how' => 'person' ) );
		GuardNgin_Check_Updates::record();
		return record_events();
	};
	on_disk( 'plugin', '4.0' );
	same( 'record: perhaps still working', array(), $dead( 60, '2.0', '4.0' ) );
	same( 'record: finished later, by the right person', array( array( 'info Updated: My Shop 2.0 > 4.0' ), 'anna' ), array( $dead( 2 * HOUR_IN_SECONDS, '2.0', '4.0' ), $GLOBALS['last_event']['data']['who'] ) );
	same( 'record: broke off', array( 'todo Update failed: My Shop stays at 4.0, not 5.0' ), $dead( 2 * HOUR_IN_SECONDS, '4.0', '5.0' ) );

	$GLOBALS['plugins'] = array();
	GuardNgin_Check_Updates::record();
	same( 'record: a deleted plugin is no update', array( array(), false ), array( record_events(), isset( get_option( GuardNgin_Record::SEEN )['plugin:shop/shop.php'] ) ) );
} );

// The other files have their own small website.
$GLOBALS['server'] = null;

group( 'holes: the command line without the lock', static function () { // lane at-once
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-update-cli.php';
	$GLOBALS['wpdb']->rows['guardngin_lock'] = ( time() + 60 ) . '|other';
	GuardNgin_Runner::$patience              = 0;
	update_option( GuardNgin_Update_Plan::OPTION, array( 'holes' => true ) + (array) get_option( GuardNgin_Update_Plan::OPTION, array() ) );
	$press = new ReflectionMethod( 'GuardNgin_Update_CLI', 'press' );
	$press->setAccessible( true );
	foreach ( array(
		'night' => static function () {
			( new GuardNgin_Update_CLI() )->night();
		},
		'press' => static function () use ( $press ) {
			$press->invoke( new GuardNgin_Update_CLI(), 'plugin:dd/dd.php' );
		},
	) as $what => $do ) {
		try {
			$do();
			$said = 'went on';
		} catch ( Exception $e ) {
			$said = $e->getMessage();
		}
		same( "$what: it ends", 'A check is running. Try again in two minutes.', $said );
	}
	GuardNgin_Runner::$patience = 120;
	unset( $GLOBALS['wpdb']->rows['guardngin_lock'] );
} );
