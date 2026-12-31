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
	function get_template() {
		return 'x';
	}
	function get_stylesheet() {
		return 'x';
	}
	function wp_get_themes() {
		return $GLOBALS['themes'];
	}
	function wp_get_theme( $slug ) {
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
	public function get( $k ) {
		return $this->data[ $k ];
	}
	public function parent() {
		return $this->parent;
	}
	public function exists() {
		return $this->there;
	}
}

/**
 * A website with these plugins, and the two servers with the samples.
 *
 * @param array $plugins File => name, version, and what WordPress says: org, own, or nothing.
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
	$t                       = (object) array( 'response' => array(), 'no_update' => array() );
	foreach ( $plugins as $file => $p ) {
		$GLOBALS['plugins'][ $file ] = array( 'Name' => $p[0], 'Version' => $p[1], 'UpdateURI' => '' );
		if ( isset( $p[2] ) ) {
			$new                                                   = isset( $p[3] ) ? $p[3] : $p[1];
			$t->{$new === $p[1] ? 'no_update' : 'response'}[ $file ] = (object) array( 'id' => 'org' === $p[2] ? 'w.org/plugins/' . dirname( $file ) : $file, 'slug' => dirname( $file ), 'new_version' => $new );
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
			$file = __DIR__ . '/samples/list-' . ( 'core' === $m[1] ? 'core-' : '' ) . $m[2] . '.json';
			$body = is_file( $file ) ? file_get_contents( $file ) : str_replace( array( 'zz-no-such-plugin-zz', '"plugin"' ), array( $m[2], '"' . $m[1] . '"' ), file_get_contents( __DIR__ . '/samples/list-unknown.json' ) );
			return array( 'code' => 200, 'headers' => array(), 'body' => $body );
		}
		if ( preg_match( '~^https://api\.wordpress\.org/plugins/info/1\.2/\?action=plugin_information&request%5Bslug%5D=([^&]+)&~', $url, $m ) ) {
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
	return array_column( $out, null, 'id' );
}
$GLOBALS['org'] = array(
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
	$n = count( $GLOBALS['asked'] );
	foreach ( array( '6.2.5' => 'updates-holes', '6.2.5.0' => 'updates-holes', '6.2' => 'updates-hole-plugin-contact-form-7-6-2-5', '5.3.1' => 'updates-hole-plugin-contact-form-7-6-2-5', '6.2.7' => 'updates-holes', '' => 'updates-holes updates-holes-numbers', '7.0' => 'updates-holes updates-holes-numbers' ) as $version => $want ) {
		same( "holes version '$version'", $want, $at( (string) $version ) );
	}
	same( 'holes: comparing asks nobody', $n, count( $GLOBALS['asked'] ) );
	holes_round();
	same( 'holes: answers are kept', $n, count( $GLOBALS['asked'] ) );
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
	same( 'holes no fix', 'No version that solves this is known yet. Switch it off or replace it. Number of the hole: CVE-2020-11516.', $all['updates-hole-plugin-contact-form-7-datepicker-no-fix']['detail'] );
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
	same( 'theme hit', 0, strpos( $all['updates-hole-theme-divi-5-12-0']['detail'], 'Solved in version 5.12.0. WordPress does not offer it here.' ) );
	same( 'child theme: its name goes nowhere', array( false, 0 ), array( strpos( implode( ' ', $GLOBALS['asked'] ), 'client' ), strpos( $all['updates-holes-unlisted']['detail'], 'Client Child 1.0.' ) ) );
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
	same( 'down: asked again, three calls and no more', 3, count( $GLOBALS['asked'] ) );
	$age( 4 * DAY_IN_SECONDS );
	$all = holes_round();
	same( 'down for days: one line, with the date', array( array( 'updates-holes-unasked', 'updates-old' ), 1 ), array( array_keys( $all ), preg_match( '~Last answer: ' . gmdate( 'Y-m-d', time() - 4 * DAY_IN_SECONDS ) . '\.~', $all['updates-holes-unasked']['detail'] ) ) );

	// A page of a firewall, an answer about something else, and half an answer are no answers.
	foreach ( array( 'a page' => '<html>no</html>', 'another one' => file_get_contents( __DIR__ . '/samples/list-divi.json' ), 'half' => '{"error":0,"data":{"plugin":"contact-form-7","name":"x"}}' ) as $n => $body ) {
		holes_site( $sites );
		$real              = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $real, $body ) {
			return strpos( $url, 'wpvulnerability.net/plugin/contact-form-7' ) ? array( 'code' => 200, 'headers' => array(), 'body' => $body ) : $real( $url, $args );
		};
		same( "down: $n is no answer", 'Not checked for known holes: 1', holes_round()['updates-holes-unasked']['title'] );
	}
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
	same( 'fit: the maker does not say it', array( 'Updates that do not say what they need: 1', 0, 'Plugin updates: 1' ), array( $all['updates-need-unknown']['title'], strpos( $all['updates-need-unknown']['detail'], 'Other 2.' ), $all['updates-plugins']['title'] ) );

	$GLOBALS['themes'] = array( 'shop' => new Fake_Theme( 'Shop', '1.0' ) );
	$GLOBALS['site_options']['_site_transient_update_themes'] = (object) array( 'response' => array( 'shop' => array( 'new_version' => '2.0', 'requires' => '9.0', 'requires_php' => '7.4' ), 'gone' => array( 'new_version' => '2.0' ) ) );
	$all = $look();
	same( 'fit: themes', array( 'No theme update that fits this website', 0 ), array( $all['updates-themes']['title'], strpos( $all['updates-need-wordpress']['detail'], 'Shop 2.0 needs WordPress 9.0.' ) ) );

	$core = static function ( $php ) {
		$GLOBALS['site_options']['_site_transient_update_core'] = (object) array( 'updates' => array( (object) array( 'response' => 'upgrade', 'current' => '8.0', 'php_version' => $php ) ) );
	};
	$core( '7.4' );
	same( 'fit: WordPress itself', 'Version 8.0 is ready. Backup first.', $look()['updates-core']['detail'] );
	$core( '99.0' );
	$all = $look();
	same( 'fit: not WordPress itself', array( 'Version 8.0 does not fit this website yet: it needs PHP 99.0. Do not update before that.', 0 ), array( $all['updates-core']['detail'], strpos( $all['updates-need-php']['detail'], 'WordPress 8.0 needs PHP 99.0' ) ) );
	$GLOBALS['site_options'] = array();
	same( 'fit: nothing waits', array( 'Newest version.', false, false ), array( $look()['updates-core']['detail'], isset( $look()['updates-need-unknown'] ), isset( $look()['updates-need-php'] ) ) );
} );

// The other files have their own small website.
$GLOBALS['server'] = null;
