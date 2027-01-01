<?php
/**
 * Tests of the way to a person: the button in the corner of every page of GuardNgin, and "Not sure? Ask us" in a point.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

/**
 * The message that stands in a link.
 *
 * @param string $html HTML with one link, or an address.
 * @return string
 */
function help_text( $html ) {
	$link = preg_match( '~href="([^"]*)"~', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : $html;
	parse_str( (string) parse_url( $link, PHP_URL_QUERY ), $q );
	return isset( $q['text'] ) ? $q['text'] : '';
}

group( 'help: the message', static function () {
	$h = 'GuardNgin_Help';
	same( 'help: one number, and only the address of the website', 'https://wa.me/601170196380?text=Hi%2C%20I%20have%20a%20question%20about%20my%20website%20www.example.com.', $h::link() );
	same( 'help: with the title of the point', 'Hi, I have a question about my website www.example.com: "The home page starts slowly: 2.4 seconds".', help_text( $h::link( 'The home page starts slowly: 2.4 seconds' ) ) );
	same( 'help: signs of a title break nothing', array( 'Hi, I have a question about my website www.example.com: "5 < 6 & "a" #1 + 100% é 名".', 1 ), array( help_text( $h::ask( "5 < 6 & \"a\" #1 +\n 100% é 名" ) ), substr_count( $h::ask( '"><script>' ), '<' ) - 5 ) );
	same( 'help: an email address stays here', 'Hi, I have a question about my website www.example.com: "Email to ... fails".', help_text( $h::link( 'Email to anna.lee@example.org fails' ) ) );
	same( 'help: a very long title is cut', array( 200 + 3, '...' ), array( mb_strlen( explode( '"', help_text( $h::link( str_repeat( 'é', 900 ) ) ) )[1], 'UTF-8' ), mb_substr( explode( '"', help_text( $h::link( str_repeat( 'é', 900 ) ) ) )[1], -3 ) ) );
	$GLOBALS['home'] = 'https://example.com:8443/blog';
	same( 'help: a website in a folder', 'Hi, I have a question about my website example.com:8443/blog.', help_text( $h::link() ) );
	unset( $GLOBALS['home'] );
	same( 'help: half a letter is no title', 'Hi, I have a question about my website www.example.com.', help_text( $h::link( "\xC3" ) ) );
} );

group( 'help: no number, no button and no link', static function () {
	foreach ( array( '', '  ', '+' ) as $none ) {
		same( "help: \"$none\"", array( '', '', '', '' ), array( GuardNgin_Help::link( '', $none ), GuardNgin_Help::link( 'x', $none ), GuardNgin_Help::button( $none ), GuardNgin_Help::ask( 'x', $none ) ) );
	}
	same( 'help: a number as people write it', 'https://wa.me/6012345678?', substr( GuardNgin_Help::link( '', '+60 12-345 678' ), 0, 25 ) );
} );

group( 'help: the button', static function () {
	$GLOBALS['stub_user'] = array( 'id' => 7, 'caps' => array( 'manage_options' ), 'login' => 'anna', 'email' => 'anna@example.org' );
	$html                 = GuardNgin_Help::button();
	same( 'help: a new tab that knows nothing of this one', array( 1, 1, 1 ), array( substr_count( $html, ' target="_blank"' ), substr_count( $html, ' rel="noopener noreferrer"' ), substr_count( $html, '<a ' ) ) );
	same( 'help: its name for a screen reader begins with what stands there', 'Need help? Ask us on WhatsApp. Opens in a new tab.', trim( html_entity_decode( strip_tags( $html ) ) ) );
	same( 'help: the drawing is here, and a screen reader does not read it', array( 1, 1, 0 ), array( substr_count( $html, '<svg ' ), substr_count( $html, 'aria-hidden="true"' ), preg_match( '~<img|<script|<iframe|src=|onclick|style=~', $html ) ) );
	same( 'help: who is logged in and the versions are not in it', 0, preg_match( '~anna|example\.org|' . preg_quote( GUARDNGIN_VERSION, '~' ) . '|' . preg_quote( PHP_VERSION, '~' ) . '~', $html ) );
	ob_start();
	GuardNgin_UI::close();
	same( 'help: it is the last thing of every page', GuardNgin_Help::button() . '</div></div>', ob_get_clean() );
} );

group( 'help: in a point', static function () {
	$item = GuardNgin_Tools::item( 'content-links', 'ask', 'Broken pages or links: 11', 'https://example.com/old' );
	$all  = array_fill_keys( array_keys( GuardNgin_Runner::modules() ), array( 'time' => time(), 'seconds' => 1, 'items' => array(), 'version' => GUARDNGIN_VERSION ) );

	$all['content']['items'] = array( $item );
	update_option( GuardNgin_Runner::RESULTS, $all );
	$html  = GuardNgin_Board::board();
	$title = GuardNgin_Words::look( $item['id'], $item['title'], $item['detail'] )['text'];
	preg_match( '~<p class="gn-ask">(.*?)</p>~s', $html, $m );
	same( 'help: the point asks with the title that the person sees', array( 1, 'Hi, I have a question about my website www.example.com: "' . $title . '".', "Not sure? Ask us on WhatsApp about: $title. Opens in a new tab." ), array( substr_count( $html, 'class="gn-ask"' ), help_text( $m[1] ), html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES ) ) );
	same( 'help: the details of the point are not in the message', 0, preg_match( '~wa\.me[^"]*(example\.com%2Fold|Broken)~', $html ) );
} );

group( 'help: in the files', static function () {
	$code = '';
	foreach ( array_merge( glob( GUARDNGIN_DIR . '*.php' ), glob( GUARDNGIN_DIR . 'admin/*.php' ), glob( GUARDNGIN_DIR . 'includes/*.php' ), glob( GUARDNGIN_DIR . 'includes/checks/*.php' ), glob( GUARDNGIN_DIR . 'assets/*.js' ), glob( GUARDNGIN_DIR . 'assets/*.css' ) ) as $file ) {
		$code .= file_get_contents( $file );
	}
	// lane maintenance: the page for updates has the same address, with the number of the website.
	same( 'help: the number and the address stand in one place', array( 1, 1, 1 ), array( substr_count( $code, GuardNgin_Help::WHATSAPP ), substr_count( $code, 'https://wa.me/' ) - substr_count( $code, "'https://wa.me/' . substr( \$n, 1 )" ), substr_count( $code, "'https://wa.me/' . substr( \$n, 1 )" ) ) );
	same( 'help: only the frame of our own pages shows the button', 1, substr_count( $code, 'GuardNgin_Help::button(' ) );
	same( 'help: nobody is asked to write to a company', 0, preg_match( '~Not sure\? Ask (?!us)~', $code ) );
	$css = file_get_contents( GUARDNGIN_DIR . 'assets/ui.css' );
	same( 'help: away behind a pop-up, on a phone as large as a thumb', array( 1, 1, 1 ), array( substr_count( $css, '.gn:has(dialog[open]) .gn-help { display: none; }' ), preg_match( '~@media \(max-width: 782px\) \{\s*\.gn a\.gn-help \{[^}]*width: 44px; min-height: 44px;~', $css ), substr_count( $css, '.gn a.gn-help.gn-off:not(:focus-visible) { opacity: 0; pointer-events: none; }' ) ) );
	same( 'help: the script only looks where it stands', array( 1, 0 ), array( substr_count( file_get_contents( GUARDNGIN_DIR . 'assets/pop.js' ), "'gn-off'" ), preg_match( '~wa\.me|whatsapp~i', file_get_contents( GUARDNGIN_DIR . 'assets/pop.js' ) ) ) );
} );

/**
 * Every text in the code of the plugin: file => texts. Strings and HTML of PHP, and the scripts and styles without their comments.
 *
 * @return array
 */
function help_texts() {
	$out = array();
	foreach ( array( '', 'admin/', 'assets/', 'includes/', 'includes/checks/' ) as $dir ) {
		foreach ( array_merge( glob( GUARDNGIN_DIR . $dir . '*.php' ), glob( GUARDNGIN_DIR . $dir . '*.js' ), glob( GUARDNGIN_DIR . $dir . '*.css' ) ) as $file ) {
			$name = substr( $file, strlen( GUARDNGIN_DIR ) );
			$code = file_get_contents( $file );
			if ( '.php' !== substr( $file, -4 ) ) {
				$out[ $name ] = array( preg_replace( array( '~/\*.*?\*/~s', '~^\s*//.*$~m' ), '', $code ) );
				continue;
			}
			$out[ $name ] = array();
			foreach ( token_get_all( $code ) as $t ) {
				if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
					$out[ $name ][] = T_CONSTANT_ENCAPSED_STRING === $t[0] ? stripslashes( substr( $t[1], 1, -1 ) ) : $t[1];
				}
			}
		}
	}
	return $out;
}

group( 'us: no company has its name on the screen', static function () {
	$company = '~innovative[\s_-]*hub~i';
	$w       = 'GuardNgin_Words';
	$old     = array_values( preg_grep( $company, array_keys( $w::PLAIN ) ) );
	$all     = 0;
	$left    = array();
	foreach ( help_texts() as $file => $texts ) {
		$all += count( $texts );
		foreach ( preg_grep( $company, $texts ) as $text ) {
			// Where the updates come from is an address for the machine. And the table has what older versions have saved.
			if ( ! preg_match( '~^https://(?:api\.)?github\.com/(?:repos/)?innovative-hub-malaysia/[\w./%$-]+$~', $text ) && ! ( 'includes/class-guardngin-words.php' === $file && in_array( $text, $old, true ) ) ) {
				$left[] = "$file: $text";
			}
		}
	}
	same( 'us: the files were read', true, $all > 9000 );
	same( 'us: no sentence in the code', array(), $left );
	same( 'us: no sentence in words.json', 0, preg_match( $company, file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ) ) );
	same( 'us: the line with the author stays', 1, preg_match( '~^ \* Author:            Innovative Hub$~m', file_get_contents( GUARDNGIN_DIR . 'guardngin.php' ) ) );
	// What older versions have saved in History and in the results.
	same( 'us: no line of the table that is not tried here', 6, count( $old ) );
	foreach ( array(
		'ManageWP 4.9 is active. Innovative Hub does not use ManageWP any more. GuardNgin removes it by itself at night.',
		'These are all that there are. Perhaps Form Vault lost them: ask Innovative Hub first. The old plugin still has them.',
		'Nothing was deleted: table ab_a (too large for an own copy, Innovative Hub does it with a full copy of its own).',
		'Nothing was put back: table ab_a did not come out of the copy as it was. The copy stays. Ask Innovative Hub.',
		'GuardNgin does not try it again by itself. Tell the team of Innovative Hub. Often the disk is full.',
		'Nothing is deleted: they stay here until Innovative Hub has moved them into Form Vault.',
	) as $text ) {
		same( "us: saved by an older version: $text", array( 1, 0, true ), array( count( preg_grep( $company, array( $text ) ) ), preg_match( $company, $w::plain( $text ) ), strlen( $w::plain( $text ) ) > strlen( $text ) - 20 ) );
	}
	same( 'us: a page of the website keeps its name', 'Broken links: About Innovative Hub', $w::plain( 'Broken links: About Innovative Hub' ) );
} );

group( 'us: a point that has no steps of its own', static function () {
	$GLOBALS['stub_user'] = array( 'id' => 7, 'caps' => array( 'manage_options' ), 'login' => 'anna', 'email' => 'anna@example.org' );
	$item = GuardNgin_Tools::item( 'house-tomorrow', 'ask', 'New things: 4', 'In the root. Look there.' );
	$all  = array_fill_keys( array_keys( GuardNgin_Runner::modules() ), array( 'time' => time(), 'seconds' => 1, 'items' => array(), 'version' => GUARDNGIN_VERSION ) );
	foreach ( array( 'Press <b>Need help?</b> and tell us.' => array(), 'Press <b>Need help?</b> now and tell us.' => array( 'now' => true ) ) as $say => $more ) {
		$all['housekeeping']['items'] = array( $item + $more );
		update_option( GuardNgin_Runner::RESULTS, $all );
		same( "us: $say", array( array( '<p class="gn-strong">' . $say . '</p>' ), 0 ), array( preg_match_all( '~<p class="gn-strong">.*?</p>~', GuardNgin_Board::board(), $m ) ? $m[0] : array(), preg_match( '~<ol class="gn-steps"~', GuardNgin_Board::board() ) ) );
	}
} );

group( 'us: the step names the button', static function () {
	$w     = 'GuardNgin_Words';
	$table = json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true );
	$steps = array();
	$now   = array();
	foreach ( $table['rows'] as $row ) {
		foreach ( isset( $row['steps'] ) ? $row['steps'] : array() as $step ) {
			$steps[] = $step['text'];
			if ( $w::US_NOW === $step['text'] ) {
				$now[] = $row['ids'][0];
			}
		}
	}
	$us = preg_grep( '~\*\*Need help\?\*\*~', $steps );
	same( 'us: many steps', true, count( $us ) > 140 && in_array( $w::US, $us, true ) );
	same( 'us: each in one of these words', array(), array_values( preg_grep( '~(?:^|[.?:,] )[Pp]ress \*\*Need help\?\*\*(?: now| today)? and (?:tell us(?: how many [a-z ]+)?|write what [a-z ]+|name the page)\.~', $us, PREG_GREP_INVERT ) ) );
	same( 'us: nobody is asked in the old way, and no hole is left', array(), array_values( preg_grep( '~\{who\}|\bask (?:us|our team|the team)\b~i', $steps ) ) );
	same( 'us: a sign of a break-in is for now', true, in_array( 'security-admins', $now, true ) );
	same( 'us: the button has this word, and there is one', array( 1, true ), array( substr_count( GuardNgin_Help::button(), '<span class="gn-help-word">Need help?</span>' ), '' !== GuardNgin_Help::link() ) );
} );

// Lists that say who sends spam allow no questions of a service that somebody pays for (read on 2027-01-01). So nothing here asks them.
group( 'lists: nobody is asked', static function () {
	$left = array();
	foreach ( help_texts() as $file => $texts ) {
		foreach ( preg_grep( '~spamhaus|surbl|spamcop|barracuda|\b(?:zen|dbl|dnsbl|rbl)\.~i', $texts ) as $text ) {
			$left[] = "$file: $text";
		}
	}
	same( 'lists: not in the code', array(), $left );
	same( 'lists: a name that stands in the code is found', array( 'admin/class-guardngin-help.php', 'includes/class-guardngin-maintenance.php' /* lane maintenance */ ), array_keys( array_filter( help_texts(), static function ( $texts ) {
		return (bool) preg_grep( '~https://wa\.me/~', $texts );
	} ) ) );
	$left = array();
	foreach ( array( 'includes/words.json', 'README.md', 'readme.txt', 'QA-CHECKLIST.md', 'uninstall.php' ) as $file ) {
		if ( preg_match( '~spamhaus|surbl|spamcop|barracuda|public blacklist|guardngin_listed~i', file_get_contents( GUARDNGIN_DIR . $file ) ) ) {
			$left[] = $file;
		}
	}
	same( 'lists: and nothing says so', array( array(), false ), array( $left, file_exists( GUARDNGIN_DIR . 'includes/class-guardngin-listed.php' ) ) );
} );

group( 'help: the corner', static function () {
	// What a browser does with it is looked at by hand. Here: nobody takes one of them out of the list.
	same( 'help: it goes away over what can be pressed, and over the arrow of a row', 1, substr_count( file_get_contents( GUARDNGIN_DIR . 'assets/pop.js' ), "'a, button, input, select, textarea, .gn-arrow'" ) );
} );
