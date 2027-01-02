<?php
/**
 * Tests of "where": points that nobody can solve inside WordPress, for a website without SSH.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';

/**
 * Every call of item() in the checks: id => source of its calls.
 *
 * @return array
 */
function points() {
	$out = array();
	foreach ( array_merge( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), array( GUARDNGIN_DIR . 'includes/class-guardngin-rocket-own.php' /* lane rocket-own */, GUARDNGIN_DIR . 'includes/class-guardngin-editor-off.php' /* lane names */, GUARDNGIN_DIR . 'includes/class-guardngin-names.php', GUARDNGIN_DIR . 'includes/class-guardngin-values.php' /* lane values */, GUARDNGIN_DIR . 'includes/class-guardngin-mail-why.php' /* lane 155 */, GUARDNGIN_DIR . 'includes/class-guardngin-sender-look.php' /* lane sender */, GUARDNGIN_DIR . 'includes/class-guardngin-used-css.php', GUARDNGIN_DIR . 'includes/class-guardngin-headers.php', GUARDNGIN_DIR . 'includes/class-guardngin-https.php', GUARDNGIN_DIR . 'includes/class-guardngin-includes.php', GUARDNGIN_DIR . 'includes/class-guardngin-logins.php', GUARDNGIN_DIR . 'includes/class-guardngin-leftovers.php' ), array( /* lane cache */ GUARDNGIN_DIR . 'includes/class-guardngin-backup-look.php', /* lane standard */ GUARDNGIN_DIR . 'includes/class-guardngin-standard-rocket.php', /* lane redirect */ GUARDNGIN_DIR . 'includes/class-guardngin-redirect-care.php' ), /* lane calm */ glob( GUARDNGIN_DIR . 'includes/class-guardngin-{comments,aios-copies,rocket-look,idle,over,privacy,backup-space,backup-old,goes-backup,suspect}.php', GLOB_BRACE ) ) as $f ) {
		foreach ( array_slice( preg_split( '~(?=::(?:item|tip)\()~', file_get_contents( $f ) ), 1 ) as $call ) {
			if ( preg_match( '~^::item\(\s*\'([a-z0-9-]+)\'~', $call, $m ) ) {
				$out[ $m[1] ] = ( isset( $out[ $m[1] ] ) ? $out[ $m[1] ] : '' ) . strtok( $call, "\n" );
			}
		}
		// lane standard: the installer gets the id of its point from the check.
		if ( preg_match( "~Standard_Install::points\( '\w+', '([a-z-]+)' \)~", file_get_contents( $f ), $m ) ) {
			$out[ $m[1] ] = "'ask' 'fix'" . ( 'backup-plugin' === $m[1] ? '' : " 'who' => 'team'" );
		}
	}
	$out['standard-aios-waiting'] = "'ask' 'who' => 'team'"; // lane score.
	$out['security-other']        = "'ask' 'fix' 'who' => 'team'"; // lane security-switch: its id is a constant.
	// lane standard: these ids are put together from the name of the plugin. The backup is never for our team only.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-standard.php';
	foreach ( array_keys( GuardNgin_Standard::PROFILES ) as $id ) {
		$class = GuardNgin_Standard::profile( $id );
		$team  = 'updraft' === $id ? '' : " 'who' => 'team'";
		$out  += array( "standard-$id" => "'fix'", "standard-$id-list" => "'ask'$team" );
		foreach ( $class::buttons() as $more => $b ) {
			$out[ "standard-$id-$more" ] = "'ask'" . ( isset( $b['who'] ) && 'you' === $b['who'] ? '' : $team );
		}
	}
	return $out + array( 'standard-aios-lock' => "'ask' 'who' => 'team'", 'security-ad-links' => "'ask' 'who' => 'team'" );
}

/**
 * One item as the dashboard gets it.
 *
 * @param array $item Item.
 * @return array
 */
function placed( $item ) {
	return GuardNgin_Tools::place( array( 'items' => array( $item ) ) )['items'][0];
}

group( 'where: the map', static function () {
	$t = 'GuardNgin_Tools';
	same( 'where hosting', 'hosting', placed( $t::item( 'php-version', 'ask', 'x' ) )['where'] );
	same( 'where dns', 'dns', placed( $t::item( 'email-spf', 'ask', 'x' ) )['where'] );
	same( 'where inside WordPress', false, isset( placed( $t::item( 'updates-plugins', 'ask', 'x' ) )['where'] ) );
	same( 'where ok needs none', false, isset( placed( $t::item( 'php-version', 'ok', 'x' ) )['where'] ) );
	same( 'where info', 'hosting', placed( $t::item( 'php-zlib', 'info', 'x' ) )['where'] );
	same( 'where a button means inside WordPress', array( false, true ), array( isset( placed( $t::item( 'pictures-resmushit', 'info', 'x', '', 'resmushit-off' ) )['where'] ), isset( placed( $t::item( 'pictures-resmushit', 'info', 'x' ) )['where'] ) ) );
	// The same point can ask for the hosting, or only tell something.
	foreach ( array( 'php-values', 'security-ssl', 'pictures-new', 'pictures-rule' ) as $id ) {
		same( "where $id", array( true, false ), array( isset( placed( $t::item( $id, 'ask', 'x' ) )['where'] ), isset( placed( $t::item( $id, 'info', 'x' ) )['where'] ) ) );
	}
	same( 'where never on a recommendation', false, isset( placed( $t::tip( 'php-version', 'x', 'x', 'x' ) )['where'] ) );
} );

group( 'where: every point is decided', static function () {
	// A new point must be put in GuardNgin_Tools::WHERE, or here.
	$inside = array(
		'backup-plugin', 'backup-complete', 'backup-incomplete', 'backup-number', 'backup-space', 'backup-empty-files', 'backup-schedule-',
		// lane cache
		'backup-opens', 'backup-damaged', 'cache-others',
		// end of lane cache
		'cache-works', 'cache-bloat', 'cache-divi',
		'updates-core', 'updates-itself', 'updates-plugins', 'updates-unknown', 'updates-themes', 'updates-inactive', 'updates-not-needed', 'updates-extra-themes',
		'updates-hole-',
		'updates-holes',
		'updates-holes-unlisted',
		'updates-holes-private',
		'updates-holes-numbers',
		'updates-holes-unasked',
		'updates-closed-',
		'updates-old',
		'updates-old-unasked',
		'updates-need-wordpress',
		'security-display-name', 'security-subscribers', 'security-admins', 'security-user-admin', 'security-registration', 'security-default-role', 'security-file-edit', 'security-plugin', /* lane security-switch */ 'security-other', 'security-aios-on', 'security-aios-off', 'security-aios-keys', 'security-login-name', 'security-https-address', 'security-https-old', 'security-home-page', 'security-odd-content', 'security-updraftcentral',
		'security-aios-firewall',
		'security-old-logins',
		'hacked-changed',
		'hacked-not-seen-changed',
		'hacked-not-compared',
		'hacked-weak',
		'hacked-spam',
		'hacked-scripts',
		'hacked-database',
		'hacked-timers',
		'hacked-google',
		'hacked-sitemap',
		'files-cache-templates', 'files-core', 'files-core-firewall', 'files-parents', 'files-core-changed', 'files-core-missing', 'files-plugins', 'files-plugins-unknown',
		'speed-rocket', 'speed-cache-life', 'speed-delay', 'speed-divi', 'speed-used-css', 'speed-answer',
		'pictures-webp', 'pictures-big',
		'pictures-saved',
		'pictures-nobody',
		'settings-identity', 'settings-address', 'settings-admin-email', 'settings-admin-email-waiting', 'settings-timezone', 'settings-home', 'settings-search', 'settings-permalinks', 'settings-privacy', 'settings-comments', 'settings-open-comments', 'settings-waiting-comments',
		'house-empty-files', 'house-downloads', 'house-myisam', 'house-old-enquiries', 'house-db-size', 'house-transients', 'house-rows', 'house-tables-unread', 'house-files', 'house-files-log', 'house-files-backup', 'house-files-wait', 'house-files-unsure', /* lane log */ 'house-files-owner',
		'email-mx',
		'forms-unused', 'forms-config-', 'forms-page-', 'forms-test-', 'forms-other-', 'forms-none', 'forms-whatsapp',
		'security-copies', 'cache-rocket-cdn', 'cache-rocket-real', 'cache-gallery', 'cache-gallery-template', 'content-idle', // lane calm.
		'content-media', 'content-no-picture', 'content-pictures', 'content-links', 'content-slow', 'content-shown', 'content-webp-only', 'content-http', 'content-404', 'content-404-page', 'content-robots', 'content-sitemap', 'content-tests',
		'errors-php', 'errors-timer-lost',
		// lane quiet
		'errors-php-now', 'files-public-proof', 'content-http-other', 'content-videos', 'content-404-over', 'forms-other-robots', 'maillog-nobody',
		'pictures-timer', 'pictures-remade', 'forms-where-', 'content-parts', // lane pictures-late
		'maillog', 'maillog-login', 'maillog-enquiries',
		'vault', 'vault-unsent', 'vault-partly', 'vault-past', 'vault-maybe', 'vault-unknown', 'vault-uncovered', 'vault-old', 'email-way',
		// lane law.
		'law-company', 'law-number', 'law-policy', 'law-policy-closed', 'law-policy-link', 'law-policy-language', 'law-policy-parts', 'law-policy-template', 'law-policy-name', 'law-forms', 'law-tracking', 'law-shop', 'law-shop-language', 'law-note', 'law-not-read', 'law-door',
		// lanes standard and cache.
		'standard-aios', 'standard-aios-list', 'standard-aios-approval', 'standard-aios-lock', 'standard-aios-unlock', 'standard-aios-apps', 'standard-firewall', 'standard-firewall-list', 'standard-firewall-files', 'standard-login', 'standard-login-list', 'standard-login-anyway',
		'standard-updraft', 'standard-updraft-list', 'standard-updraft-number' /* only in lines of History since 1.7.3 */, 'standard-rocket', 'standard-rocket-list', 'standard-rocket-css', 'standard-rocket-js', 'standard-rocket-look', 'security-ad-links',
		'standard-aios-ended', 'standard-aios-waiting', // lane score.
		// lane backup. It is the package of the customer, and its words say how to get a larger one.
		'backup-room', 'backup-account',
		// lane redirect.
		'redirect-list', 'redirect-other', 'redirect-dead', 'redirect-circle', 'redirect-page', 'redirect-dark', 'redirect-suggest', 'redirect-two',
		'redirect-many', // lane missing
		'updates-goes-weekly', 'updates-goes-backup', // lane 156
		'redirect-keys', // lane 155
		'security-php-look', // lane 155
		'vault-mailbox', 'vault-limit', // lane 155
		'email-sender', // lane sender
		'security-suspect', /* lane 170 */ 'speed-rocket-combine', 'speed-rocket-sizes', 'speed-phones', // lane rocket-own
	);
	$points = points();
	$map    = array_merge( array_keys( GuardNgin_Tools::WHERE['ask'] ), array_keys( GuardNgin_Tools::WHERE['info'] ) );
	same( 'decided: points found', true, count( $points ) > 100 );
	same( 'decided: every point', array(), array_values( array_diff( array_keys( $points ), $map, $inside ) ) );
	same( 'decided: never both', array(), array_values( array_intersect( $map, $inside ) ) );
	same( 'decided: every name exists', array(), array_values( array_diff( array_merge( $map, $inside ), array_keys( $points ) ) ) );
	same( 'decided: two values', array( 'dns', 'hosting' ), array_values( array_unique( array_merge( ...array_map( static function ( $l ) {
		sort( $l );
		return array_values( array_unique( $l ) );
	}, array_values( GuardNgin_Tools::WHERE ) ) ) ) ) );

	// The text says whom to ask, and needs no command line.
	$dumb = array();
	foreach ( $map as $id ) {
		if ( ! preg_match( '~hosting company|\$ask~', isset( $points[ $id ] ) ? $points[ $id ] : '' ) ) {
			$dumb[] = $id;
		}
	}
	same( 'text: says whom to ask', array(), $dumb );
	$code = array();
	foreach ( glob( GUARDNGIN_DIR . '{includes,includes/checks,admin}/*.php', GLOB_BRACE ) as $f ) {
		foreach ( token_get_all( file_get_contents( $f ) ) as $token ) {
			// Only the name of a function, to look if PHP has it, is no text.
			if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && "'chmod'" !== $token[1] && preg_match( '~\bSSH\b|\bSFTP\b|\bshell\b|WP-CLI|wp guardngin|chmod|phpMyAdmin~', $token[1] ) ) {
				$code[] = basename( $f ) . ':' . $token[2];
			}
		}
	}
	same( 'text: no command line', array(), $code );
} );

group( 'where: texts as a person sees them', static function () {
	$v   = array( 'version' => '8.1.0', 'memory_limit' => '64M', 'post_max_size' => '8M', 'upload_max_filesize' => '2M', 'max_input_time' => '60', 'max_input_vars' => '1000', 'max_execution_time' => '30', 'display_errors' => '1', 'log_errors' => '0', 'zlib.output_compression' => '1', 'modules' => array( 'xdebug' ), 'prepend' => '/x/waf.php' );
	$all = GuardNgin_Check_Php::judge( $v );
	$all[] = GuardNgin_Check_Pictures::judge_served( 'webp', 'webp', true );
	$all[] = GuardNgin_Check_Pictures::judge_served( 'other', 'other', true );
	$all[] = GuardNgin_Check_Pictures::judge_served( 'other', 'other', false );
	$all[] = GuardNgin_Check_Security::judge_admins( array( 'anna', 'evil' ), array( 'anna' ), array( 'anna', 'evil' ) )[0];
	same( 'seen: number', 12, count( $all ) );
	foreach ( array_map( 'placed', $all ) as $i ) {
		same( 'seen: ' . $i['id'], array( 'hosting', 1 ), array( isset( $i['where'] ) ? $i['where'] : '', preg_match( '~hosting company~', $i['detail'] ) ) );
	}

	$email = static function ( $txt, $dmarc, $key ) {
		$job       = new GuardNgin_Job();
		$job->data = array( 'dns' => array( 'MX example.com' => array( 'aspmx.l.google.com' ), 'TXT example.com' => $txt, 'TXT _dmarc.example.com' => $dmarc, 'TXT google._domainkey.example.com' => $key, 'CNAME google._domainkey.example.com' => array(), 'TXT default._domainkey.example.com' => array(), 'CNAME default._domainkey.example.com' => array() ) );
		return array_column( array_map( 'placed', GuardNgin_Check_Email::run( $job ) ), null, 'id' );
	};
	$bad   = $email( array( 'v=spf1 ?all' ), array(), array() );
	foreach ( array( 'email-spf', 'email-dkim', 'email-dmarc' ) as $id ) {
		same( "seen: $id", array( 'dns', 1 ), array( isset( $bad[ $id ]['where'] ) ? $bad[ $id ]['where'] : '', preg_match( '~ask the company that manages the domain example\.com to ~i', $bad[ $id ]['detail'] ) ) );
	}
	same( 'seen: the record itself stays in the text', 0, strpos( $bad['email-spf']['detail'], 'v=spf1 ?all. Ask' ) );
	$good = $email( array( 'v=spf1 include:_spf.google.com ~all' ), array( 'v=DMARC1; p=none' ), array( 'v=DKIM1; p=abc' ) );
	same( 'seen: good records ask nothing', array( 'v=spf1 include:_spf.google.com ~all', 'Found: google. ', 'v=DMARC1; p=none' ), array( $good['email-spf']['detail'], $good['email-dkim']['detail'], $good['email-dmarc']['detail'] ) );
	same( 'seen: two DMARC records', 1, preg_match( '~to keep only one of them~', $email( array(), array( 'v=DMARC1; p=none', 'v=DMARC1; p=reject' ), array() )['email-dmarc']['detail'] ) );
} );

group( 'where: headers and home page', static function () {
	$url  = home_url( '/' );
	$page = static function ( $code ) use ( $url ) {
		$GLOBALS['http'] = array( $url => array( $code, '', 'x' ) );
		return placed( GuardNgin_Check_Security::home_page()[0] );
	};
	$i    = $page( 200 );
	same( 'headers: title without values', array( 'security-headers', 'hosting', 'Security headers missing: X-Frame-Options, X-Content-Type-Options, Referrer-Policy' ), array( $i['id'], $i['where'], $i['title'] ) );
	same( 'headers: what to ask for', 1, preg_match( '~Ask the hosting company to send these with every page: X-Frame-Options: SAMEORIGIN, X-Content-Type-Options: nosniff, Referrer-Policy: strict-origin-when-cross-origin\. ~', $i['detail'] ) );
	// A website that is down is another point: it must give an alert, also when the headers were in an older one.
	$i = $page( 500 );
	same( 'home page down', array( 'security-home-page', 'ask', false ), array( $i['id'], $i['status'], isset( $i['where'] ) ) );
} );

group( 'where: a check that stopped', static function () {
	$stop = static function ( $job ) {
		$GLOBALS['options'][ GuardNgin_Job::OPTION ] = array( 'php' => $job + array( 'step' => 0, 'started' => time() ) );
		GuardNgin_Runner::slice( 'php' );
		return GuardNgin_Runner::results()['php']['items'][0];
	};
	$i    = $stop( array( 'tries' => GuardNgin_Job::TRIES ) );
	same( 'stopped by PHP', array( 'php-not-finished-0', 'hosting', 1 ), array( $i['id'], isset( $i['where'] ) ? $i['where'] : '', preg_match( '~Ask the hosting company~', $i['detail'] ) ) );
	$i = $stop( array( 'tries' => 0, 'slices' => GuardNgin_Job::SLICES ) );
	same( 'too long is not the hosting', array( 'It takes too long on this site.', false ), array( $i['detail'], isset( $i['where'] ) ) );
} );

group( 'where: dashboard', static function () {
	$t    = 'GuardNgin_Tools';
	$host = '<dt>Needs</dt><dd><span>Access to the hosting</span></dd>';
	$dns  = '<dt>Needs</dt><dd><span>Access to the domain</span></dd>';
	$show = static function ( ...$items ) {
		$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'php' => array( 'time' => time(), 'seconds' => 1, 'items' => $items, 'version' => GUARDNGIN_VERSION ) ) + array_fill_keys( array_keys( GuardNgin_Runner::modules() ), array( 'time' => time(), 'seconds' => 1, 'items' => array(), 'version' => GUARDNGIN_VERSION ) );
		return array( GuardNgin_Admin::card( 'php' ), GuardNgin_Board::board(), GuardNgin_Board::board() );
	};
	list( $card, $top, $page ) = $show( $t::item( 'php-version', 'ask', 'old' ), $t::item( 'email-spf', 'ask', 'spf' ), $t::item( 'updates-core', 'ask', 'core' ), $t::item( 'php-zlib', 'info', 'isam' ) );
	// Where nobody has to do anything, nothing says what somebody needs for it. The data know it.
	same( 'label hosting', array( 0, 'hosting' ), array( substr_count( $card, $host ), $t::WHERE['ask']['php-version'] ) );
	same( 'label domain', 1, preg_match( '~<b>spf</b>.{0,60}' . $dns . '~s', $card ) );
	same( 'label none', 1, substr_count( $card, '<dt>Needs</dt>' ) );
	same( 'count', array( 1, 0, 1 ), array( preg_match( '~>1 thing to do</h1>~', $top ), substr_count( gn_above( $page ), $host ), substr_count( gn_above( $page ), $dns ) ) );
	list( , $top, $page ) = $show( $t::item( 'php-version', 'ask', 'old' ), $t::item( 'updates-core', 'ask', 'core' ) );
	same( 'count one', array( 1, 0 ), array( preg_match( '~>All caught up!</h1>~', $top ), substr_count( gn_above( $page ), '<dt>Needs</dt>' ) ) );
	list( , $top, $page ) = $show( $t::item( 'updates-core', 'ask', 'core' ), $t::item( 'php-zlib', 'info', 'isam' ) );
	same( 'count none', array( 1, 0 ), array( preg_match( '~>All caught up!</h1>~', $top ), substr_count( gn_above( $page ), '<dt>Needs</dt>' ) ) );
	GuardNgin_Settings::save( array( 'ignored' => array( 'php-version' ) ) );
	list( , $top, $page ) = $show( $t::item( 'php-version', 'ask', 'old' ), $t::item( 'updates-core', 'ask', 'core' ) );
	same( 'count without ignored', array( 1, 0 ), array( preg_match( '~>All caught up!</h1>~', $top ), substr_count( gn_above( $page ), '<dt>Needs</dt>' ) ) );
	// Results of an older version: the place is looked up when they are shown, and is never saved.
	GuardNgin_Settings::save( array( 'ignored' => array() ) );
	list( $card, , $page ) = $show( array( 'id' => 'email-spf', 'status' => 'ask', 'title' => 'old', 'detail' => '', 'fix' => '' ) );
	same( 'old results', array( 1, 1 ), array( substr_count( $card, $dns ), substr_count( gn_above( $page ), $dns ) ) );
	same( 'not saved', false, strpos( serialize( get_option( GuardNgin_Runner::RESULTS ) ), 'where' ) );
} );

group( 'where: command line and page', static function () {
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$GLOBALS['cron'] = array( time() - 3 * DAY_IN_SECONDS => array( 'backup' => array() ) );
	WP_CLI::$out     = '';
	( new GuardNgin_CLI() )->check( array(), array( 'module' => 'errors', 'format' => 'json' ) );
	$items = array_column( json_decode( WP_CLI::$out, true )['modules']['errors']['items'], null, 'id' );
	same( 'json has the key', 'hosting', isset( $items['errors-timer']['where'] ) ? $items['errors-timer']['where'] : '' );
	same( 'timer: what to ask for', 1, preg_match( '~Ask the hosting company for a cron job that opens wp-cron\.php~', $items['errors-timer']['detail'] ) );
	// What only the dashboard needs is not in the output for scripts.
	$GLOBALS['cron'] = array();
	WP_CLI::$out     = '';
	( new GuardNgin_CLI() )->check( array(), array( 'module' => 'errors', 'format' => 'json' ) );
	$errors = json_decode( WP_CLI::$out, true )['modules']['errors'];
	$timer  = array_column( $errors['items'], null, 'id' )['errors-timer'];
	same( 'json: keys of a module', array( 'items', 'seconds', 'time' ), ( static function ( $k ) {
		sort( $k );
		return $k;
	} )( array_keys( $errors ) ) );
	same( 'json: a point that could not be read', array( 'The list of timed jobs could not be read', array() ), array( $timer['title'], array_values( array_intersect( array( 'unknown', 'since', 'unseen', 'other' ), array_keys( $timer ) ) ) ) );
	same( 'json: all fields that stay inside', true, false !== strpos( file_get_contents( GUARDNGIN_DIR . 'includes/class-guardngin-cli.php' ), 'array_diff_key( $i, array( \'unknown\' => 1, \'since\' => 1, \'unseen\' => 1, \'other\' => 1, \'sum\' => 1, \'seen\' => 1 ) )' ) );

	// Nothing may be possible on the command line only. A new command needs a row here.
	$page = array(
		'check'    => 'ajax_check',
		'fix'      => 'ajax_fix',
		'undo'     => 'ajax_undo',
		'formtest' => 'ajax_formtest',
		'formauto' => 'ajax_formauto',
		'log'      => 'page', // Tab History.
		'pictures' => 'page', // Points pictures-webp and pictures-saved.
		'set'      => 'ajax_ignore', // And ajax_know.
		'law'      => 'ajax_law', // lane law.
		'backup'   => 'ajax_space', // lane backup.
		'keep'     => 'ajax_ignore', // The reason comes only from here, and the page shows it.
	);
	$has  = array_map( static function ( $m ) {
		return $m->getName();
	}, array_filter( ( new ReflectionClass( 'GuardNgin_CLI' ) )->getMethods( ReflectionMethod::IS_PUBLIC ), static function ( $m ) {
		return ! $m->isStatic(); // WP-CLI makes no command of a static one.
	} ) );
	// The only one that is not: the list of redirects as a file. Its place is the page where everything is exported together, and that comes later.
	same( 'one command is not on the page yet', true, in_array( 'redirects', $has, true ) );
	$has = array_values( array_diff( $has, array( 'redirects' ) ) );
	sort( $has );
	$want = array_keys( $page );
	sort( $want );
	same( 'every command is on the page', $want, $has );
	foreach ( $page as $method ) {
		same( "page has $method", true, method_exists( 'GuardNgin_Admin', $method ) );
	}
	same( 'page: ignore', true, method_exists( 'GuardNgin_Admin', 'ajax_ignore' ) );
	same( 'page: that link is really there', 1, preg_match( "~__\\('Check for updates', 'plugin-update-checker'\\)~", implode( '', array_map( 'file_get_contents', glob( GUARDNGIN_DIR . 'lib/plugin-update-checker/Puc/v5*/Plugin/Ui.php' ) ) ) ) );
} );
