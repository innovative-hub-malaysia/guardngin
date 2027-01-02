<?php
/**
 * The page that visitors see while WordPress updates: wp-content/maintenance.php. WordPress loads this file when the file .maintenance is
 * there, before the database and before any plugin. So everything in it is ready: name, logo and numbers are put in when it is written.
 *
 * WordPress has only one line of text for that moment, and WP Toolkit of the hosting company writes a page of its own there. GuardNgin
 * replaces that one only when it knows every word of it, and it keeps the old file: for Undo, and for the day when GuardNgin is deleted
 * (uninstall.php). A file that somebody else wrote stays.
 *
 * The same page closes the website for planned work: a person switches it on until a time, at most 24 hours. Then WordPress shows it, with
 * the status 503, and administrators see the website. It ends by itself: only the time in one option counts, no timer has to come. A plain
 * request loads this file only while that option is there.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-badge.php';

/**
 * Class GuardNgin_Maintenance
 */
class GuardNgin_Maintenance {

	/** The fix. */
	const FIX = 'update-page';

	/** The point. With -own, -changed or -closed it is one that GuardNgin does not change by itself. */
	const ITEM = 'updates-page';

	/** The file in wp-content. */
	const NAME = 'maintenance.php';

	/** Option: was = the file before ours (text, mode), or null. sums = of our page, the new one and the one before. found = numbers on the home page, looked = time of that. */
	const OPTION = 'guardngin_update_page';

	/** Option: what a person filled in: phone, whatsapp. Each can be empty. */
	const NUMBERS = 'guardngin_contact';

	/** The country of a number that names none: Malaysia. */
	const HERE = '60';

	/** So often the home page is read for the numbers. */
	const OFTEN = 6 * DAY_IN_SECONDS;

	/** A larger file is not one of these pages, and has no place in an option. */
	const MAX = 200 * KB_IN_BYTES;

	/** A logo up to this size stands in the page itself. A larger one is loaded from its address: the server sends files also during an update. */
	const LOGO = 100 * KB_IN_BYTES;

	/** So much room a logo gets, in square pixels, and its largest height and width. So a wide one and a square one look equally large. */
	const ROOM = 13500;
	const HIGH = 112;
	const WIDE = 300;

	/** PHP needs 4 bytes and more for each pixel of a logo that it looks at, and no try catches a full memory. Of a larger one it takes a smaller copy. */
	const PIXELS = 3000000;

	/** Tags without an end. */
	const VOID = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/**
	 * All PHP of our page. It knows nothing of the visitor: no address, no cookie, nothing that was sent. Who opens the file itself gets
	 * nothing.
	 */
	const HEAD = <<<'PHP'
<?php
// The page for visitors while WordPress updates. GuardNgin writes this file, and writes it again for a new name, logo or number.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! headers_sent() ) {
	header( 'Content-Type: text/html; charset=utf-8', true, 503 );
	header( 'Retry-After: 120' );
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
}
?>

PHP;

	/** join 160: the same until 1.5.18. When something had been sent already, it wrote four warnings into the log. Such a page is ours too, and a new one takes its place. */
	const BEFORE = <<<'PHP'
<?php
// The page for visitors while WordPress updates. GuardNgin writes this file, and writes it again for a new name, logo or number.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
header( 'Content-Type: text/html; charset=utf-8', true, 503 );
header( 'Retry-After: 120' );
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
?>

PHP;

	/**
	 * Sums of the page of WP Toolkit as it comes, without what differs between two websites, see plain(). People can change that page in the
	 * hosting panel, and then it has another sum.
	 */
	const KNOWN = array( '4e392452ef900fc60438159e3174e2a2ed9814496c5d5afb929bf7bc6403fe45' );

	/** Sums of all PHP of that page, and of nothing else. With other words in it, this stays. */
	const HEADS = array( 'b7fc8c0743ea9577e18f09c8b9f4eaafbf4314c337d6fba835353d0d1c1f3e82' );

	// The constants of the page for planned work, lane 170.

	/** Option: from and until, two times. Loaded with all other options, and only there while the page is on. */
	const SWITCH = 'guardngin_maintenance';

	/** Option: the page for it, with TIME where the time of its end comes. */
	const PAGE_OPTION = 'guardngin_maintenance_page';
	const TIME        = '{until}';

	/** Timer: clears the page cache once more, and writes down the end. */
	const HOOK = 'guardngin_maintenance';

	/** Hours that a person can choose. */
	const HOURS = array( 1, 2, 4, 8, 24 );

	/** Stands in the page, so that the test knows it. */
	const MARK = '<!-- GuardNgin: maintenance page -->';

	/**
	 * Header with which this website itself sees its pages. Not "X-GuardNgin-Look": that one tells Elementor and WooCommerce to keep
	 * still, and this one goes with every request of the website to itself, also with the ones that start their work.
	 */
	const PASS = 'X-GuardNgin-Pass';

	/** GuardNgin looks as a visitor now. @var bool */
	private static $visitor = false;

	// ---------------------------------------------------------------- The file.

	/**
	 * Where it is.
	 *
	 * @return string
	 */
	public static function file() {
		return WP_CONTENT_DIR . '/' . self::NAME;
	}

	/**
	 * Is this text a page of GuardNgin? Then all PHP in it is HEAD, or BEFORE.
	 *
	 * @param string $text Text of the file.
	 * @return bool
	 */
	public static function is_ours( $text ) {
		return ( 0 === strpos( $text, self::HEAD ) || 0 === strpos( $text, self::BEFORE ) ) && 1 === substr_count( $text, '<?' );
	}

	/**
	 * The page of WP Toolkit without the three things that differ: the home folder in the comment, the address of the icon, and the address
	 * of the website before its own files. An address of another website stays, and then it is not the page as it comes.
	 *
	 * @param string $text Text of the file.
	 * @return string
	 */
	public static function plain( $text ) {
		$text = preg_replace( array( '~\r\n~', '~[ \t]+$~m' ), array( "\n", '' ), $text );
		$text = preg_replace( '~^//  /[^\n<>?]*/maintenance/template\.phtml$~m', '//  template', (string) $text, 1 );
		$text = preg_replace( '~<link rel="icon" href="https?://[^"<>\s]*">~', '<link rel="icon">', (string) $text, 1 );
		$text = preg_replace_callback(
			'~"(https?://[^"<>\s]*?)/wp-content/maintenance/assets/~',
			static function ( $m ) {
				return GuardNgin_Tools::same_site( $m[1] . '/' ) ? '"/assets/' : $m[0];
			},
			(string) $text
		);
		return rtrim( (string) $text );
	}

	/**
	 * WP Toolkit of cPanel and Plesk leaves wp-content/maintenance.php there, also when the maintenance is over. It shows the page
	 * in the folder beside it, and names that page.
	 *
	 * @param string $text Text of the file.
	 * @return bool
	 */
	public static function is_toolkit( $text ) {
		return 1 === preg_match( '~maintenance[\s\\\\/\'".]{1,12}template\.phtml|WP Toolkit|WordPress Toolkit~i', $text );
	}

	/**
	 * Is this exactly what GuardNgin has written? Somebody can put words into our page and leave its PHP as it is.
	 *
	 * @param string $text Text of the file.
	 * @return bool
	 */
	public static function is_written( $text ) {
		// Without the sum, such as after a database from a backup, it can still be the page of today.
		if ( in_array( hash( 'sha256', $text ), self::saved()['sums'], true ) ) {
			return true;
		}
		$text = 0 === strpos( $text, self::BEFORE ) ? self::HEAD . substr( $text, strlen( self::BEFORE ) ) : $text;
		return self::is_ours( $text ) && self::text() === $text;
	}

	/**
	 * Did GuardNgin put it there, whoever has changed it since? Also for uninstall.php, where most classes are not there.
	 *
	 * @param string $text Text of the file.
	 * @return bool
	 */
	private static function is_from_us( $text ) {
		return self::is_ours( $text ) || in_array( hash( 'sha256', $text ), self::saved()['sums'], true );
	}

	/**
	 * Whose page is it?
	 *
	 * @param string|null|false $text See GuardNgin_Htaccess::read().
	 * @return string none, closed = PHP may not read it, guardngin, edited = of GuardNgin, and somebody changed it, known = of WP Toolkit,
	 *                as it comes, changed = of WP Toolkit, and not as it comes, other.
	 */
	public static function whose( $text ) {
		if ( null === $text || false === $text ) {
			return null === $text ? 'none' : 'closed';
		}
		if ( self::is_from_us( $text ) ) {
			return self::is_written( $text ) ? 'guardngin' : 'edited';
		}
		if ( strlen( $text ) > self::MAX ) {
			return 'other';
		}
		$plain = self::plain( $text );
		if ( in_array( hash( 'sha256', $plain ), self::KNOWN, true ) ) {
			return 'known';
		}
		// With other words in it. Its PHP must still be the one of WP Toolkit: nobody offers to replace, and to keep, a bad file.
		$head = strstr( $plain, '<!DOCTYPE', true );
		return $head && in_array( hash( 'sha256', rtrim( $head ) ), self::HEADS, true ) && 1 === substr_count( $text, '<?' ) ? 'changed' : 'other';
	}

	// ---------------------------------------------------------------- The point.

	/**
	 * Step of the area "Updates".
	 *
	 * @param GuardNgin_Job|null $job Not used.
	 * @return array Items.
	 */
	public static function update_page( $job = null ) {
		$t = 'GuardNgin_Tools';
		if ( is_multisite() && ! is_main_site() ) {
			return array(); // One file for all websites of a network.
		}
		$text  = GuardNgin_Htaccess::read( self::file() );
		$whose = self::whose( $text );
		$off   = GuardNgin_Fix_Log::off( self::FIX );
		$keep  = 'The button puts the page of GuardNgin there, with your name or logo. The old page is kept, with Undo in History.';
		if ( 'closed' === $whose ) {
			return array( $t::item( self::ITEM . '-closed', 'info', 'GuardNgin may not read the page that visitors see during an update', 'It is wp-content/' . self::NAME . '. The page works as it is.' ) + array( 'who' => 'team', 'unknown' => 'never' ) );
		}
		if ( 'other' === $whose ) {
			return array( $t::item( self::ITEM . '-own', 'info', 'Your website has its own page for updates', 'Visitors see it while WordPress updates. Somebody made wp-content/' . self::NAME . ' for this website, so GuardNgin does not change it.' ) );
		}
		if ( 'edited' === $whose ) {
			// It can be a sign of a break-in. So it is not repaired in silence: "Signs of a hack" says it too, until a person looks.
			return array( $t::item( self::ITEM . '-edited', 'info', 'Somebody changed the page that visitors see during an update', 'GuardNgin had made it, and the file wp-content/' . self::NAME . ' is not the same any more. The button writes it again.', self::FIX ) );
		}
		if ( 'guardngin' !== $whose && $off && 'undone' === $off['why'] ) {
			return array( $t::item( self::ITEM . '-changed', 'info', 'Visitors see the old page during an update, as somebody wanted', 'GuardNgin had put its own page there, and somebody took that back. ' . $keep, self::FIX ) );
		}
		if ( 'changed' === $whose ) {
			return array( $t::item( self::ITEM . '-changed', 'info', 'Your website has a page of the hosting company for updates', 'Visitors see it while WordPress updates. It is not the usual one: its words or links were changed, so GuardNgin leaves it. ' . $keep, self::FIX ) );
		}
		self::look();
		$links = array_keys( self::links() );
		$say   = self::logo() ? 'With your logo' : 'With your name, because there is no logo that can be used';
		$say  .= $links ? ', and with buttons for: ' . implode( ', ', $links ) . '.' : '. There is no phone number on it yet.';
		if ( 'guardngin' === $whose && self::text() === $text ) {
			return array( $t::item( self::ITEM, 'ok', 'Visitors see your own page while WordPress updates', $say ) + array( 'contact' => 1 ) );
		}
		$why = self::blocked();
		if ( $why ) {
			return array( $t::item( self::ITEM . '-closed', 'info', 'GuardNgin cannot write the page that visitors see during an update', $why ) + array( 'who' => 'team', 'contact' => 1 ) );
		}
		$say = ' GuardNgin puts a calm page there, with your name or logo.';
		if ( 'none' === $whose ) {
			$out = $t::item( self::ITEM, 'fix', 'Visitors see a bare page while WordPress updates', 'It has only one line of text.' . $say, self::FIX );
		} elseif ( 'known' === $whose ) {
			$out = $t::item( self::ITEM, 'fix', 'Visitors see the page of the hosting company while WordPress updates', 'It has links that do not belong to you.' . $say, self::FIX );
		} else {
			$out = $t::item( self::ITEM, 'fix', 'The page for updates is not the newest one', 'The name, the logo or a number has changed.', self::FIX );
		}
		return array( $out + array( 'contact' => 1 ) );
	}

	/**
	 * Why can GuardNgin not write it?
	 *
	 * @return string Empty = it can.
	 */
	private static function blocked() {
		$file = self::file();
		if ( ! GuardNgin_Sight::can( 'fopen', 'flock', 'chmod', 'rename', 'unlink', 'fileperms', 'fileowner', 'filegroup', 'stat', 'is_link', 'file_put_contents', 'file_get_contents', 'base64_encode', 'base64_decode' ) ) {
			return 'The hosting company has switched off functions of PHP that this needs.';
		}
		if ( GuardNgin_Sight::ask( 'is_link', $file ) ) {
			return 'The file wp-content/' . self::NAME . ' is a link to another file.';
		}
		return wp_is_writable( WP_CONTENT_DIR ) ? '' : 'WordPress may not write in the folder wp-content.';
	}

	// ---------------------------------------------------------------- The fix.

	/**
	 * Write the page.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function write( $auto = false ) {
		$no = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why . ' Nothing was changed.', 'later' => true );
		};
		if ( is_multisite() && ! is_main_site() ) {
			return $no( 'The main website of this network does this for all of them.' );
		}
		$old   = GuardNgin_Htaccess::read( self::file() );
		$whose = self::whose( $old );
		if ( in_array( $whose, $auto ? array( 'closed', 'other', 'changed', 'edited' ) : array( 'closed', 'other' ), true ) ) {
			return $no( 'edited' === $whose ? 'Somebody changed the page that is there.' : 'Somebody made the page that is there for this website.' );
		}
		$why = self::blocked();
		if ( $why ) {
			return $no( $why );
		}
		self::look( ! $auto );
		$new = self::text();
		if ( '' === $new ) {
			return $no( 'The new page was not complete.' );
		}
		if ( $new === $old ) {
			return array( 'ok' => true, 'message' => 'The page is there already. Nothing was changed.' );
		}
		// The old file first. Ours has the one before it there already. The sums say later that nobody else has changed ours:
		// also the one of now, because PHP can stop before the new page is there.
		$is         = self::saved();
		$is['sums'] = array_merge( array( hash( 'sha256', $new ) ), 'guardngin' === $whose ? array( hash( 'sha256', $old ) ) : array() );
		if ( 'guardngin' !== $whose && 'edited' !== $whose ) {
			$is['was'] = null === $old ? null : array( 'text' => base64_encode( $old ), 'mode' => (int) GuardNgin_Sight::ask( 'fileperms', self::file() ) & 0777 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- the option takes only text.
		}
		update_option( self::OPTION, $is, false );
		$kept = self::saved();
		if ( $kept['was'] !== $is['was'] || $kept['sums'] !== $is['sums'] ) {
			return $no( 'The database did not keep the old page.' );
		}
		if ( ! GuardNgin_Fixes::note( array( 'page' => $whose ), array( 'page' => 1 ) ) ) {
			return $no( 'The database did not keep the note for Undo.' );
		}
		if ( ! self::put( $new, $old ) ) {
			return $no( 'The server did not take the new page.' );
		}
		return self::done( $whose );
	}

	/**
	 * It is there.
	 *
	 * @param string $whose What was there before.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function done( $whose ) {
		$links = array_keys( self::links() );
		$say   = 'guardngin' === $whose || 'edited' === $whose ? 'The page that visitors see while WordPress updates is the newest one again.' : 'Visitors see your own page now while WordPress updates.' . ( 'none' === $whose ? '' : ' The old page is kept.' );
		return array( 'ok' => true, 'message' => $say . ( $links ? ' It has buttons for: ' . implode( ', ', $links ) . '.' : '' ), 'old' => array( 'page' => $whose ), 'new' => array( 'page' => 1 ) );
	}

	/**
	 * PHP was stopped in the middle: the old file is there, or the new one, never a half.
	 *
	 * @param array $old  page = what was there before.
	 * @param array $new  Not used.
	 * @param bool  $back No more tries.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function finish( $old, $new, $back ) {
		$text = GuardNgin_Htaccess::read( self::file() );
		if ( 'guardngin' === self::whose( $text ) && ( 'guardngin' !== $old['page'] || self::text() === $text ) ) {
			self::known( $text );
			return self::done( $old['page'] );
		}
		return array( 'ok' => false, 'message' => 'The page for updates is as before. GuardNgin tries it again by itself.', 'later' => true );
	}

	/**
	 * Undo.
	 *
	 * @return array ok, message.
	 */
	public static function undo() {
		$now = GuardNgin_Htaccess::read( self::file() );
		if ( ! self::is_from_us( (string) $now ) ) {
			return array( 'ok' => true, 'message' => 'The page of GuardNgin is not there any more. Nothing was changed.' );
		}
		$is   = self::saved();
		$was  = isset( $is['was']['text'] ) ? base64_decode( $is['was']['text'], true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- see write().
		if ( false === $was || ! self::put( $was, $now ) ) {
			return array( 'ok' => false, 'message' => 'The server did not take the old page. Nothing was put back.' );
		}
		return array( 'ok' => true, 'message' => null === $was ? 'The page is gone. Visitors see the plain line of WordPress during an update, as before.' : 'The old page is back.' );
	}

	/** GuardNgin is deleted: its page goes, and the one before it comes back. Called by uninstall.php. */
	public static function leave() {
		self::undo();
	}

	/**
	 * Write the file whole, or delete it, and tell the watch that GuardNgin did it.
	 *
	 * @param string|null $text   New text.
	 * @param string|null $expect Text of now.
	 * @return bool
	 */
	private static function put( $text, $expect ) {
		if ( ! GuardNgin_Htaccess::put( self::file(), $text, $expect ) ) {
			return false;
		}
		// PHP can remember the old one for some time.
		function_exists( 'opcache_invalidate' ) && @opcache_invalidate( self::file(), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a server can forbid it.
		self::known( $text );
		return true;
	}

	/**
	 * Tell the watch. In the request that updates GuardNgin it can still be the class of the version before.
	 *
	 * @param string|null $text Text of the file.
	 */
	private static function known( $text ) {
		class_exists( 'GuardNgin_Watch', false ) && is_callable( array( 'GuardNgin_Watch', 'loader_is' ) ) && GuardNgin_Watch::loader_is( self::NAME, $text );
	}

	/**
	 * What is kept.
	 *
	 * @return array was, sums, found, looked.
	 */
	private static function saved() {
		$is = GuardNgin_Lock::fresh( self::OPTION );
		return ( is_array( $is ) ? $is : array() ) + array( 'was' => null, 'sums' => array(), 'found' => array(), 'looked' => 0 );
	}

	/**
	 * Our own option for the search for hidden code. The copy of the page of WP Toolkit is in it as coded PHP, and that looks like hidden
	 * code. Only a page that GuardNgin itself would take goes out: the usual one, or one with other words in it, and then its words are
	 * read. Anything else in this option stays as it is, so that it is found.
	 *
	 * @param string $raw Value as it is in the database.
	 * @return string The same without the copy, or with its plain text.
	 */
	public static function read_for_signs( $raw ) {
		$is   = is_serialized( $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP -- our own option, and no classes.
		$code = is_array( $is ) && isset( $is['was']['text'] ) && is_string( $is['was']['text'] ) ? $is['was']['text'] : '';
		$text = '' === $code ? false : base64_decode( $code, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- see write().
		if ( ! is_string( $text ) || base64_encode( $text ) !== $code ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- nothing beside it.
			return $raw;
		}
		$whose = self::whose( $text );
		return 'known' === $whose || 'changed' === $whose ? str_replace( $code, 'known' === $whose ? '' : $text, $raw ) : $raw;
	}

	// ---------------------------------------------------------------- The numbers.

	/**
	 * A phone number in one form: + and digits. A number without a country is one of Malaysia.
	 *
	 * @param string $text As somebody wrote it.
	 * @return string Empty = it is none.
	 */
	public static function number( $text ) {
		$text = trim( (string) $text );
		if ( ! preg_match( '~^\+?[\d\s().\-]+$~D', $text ) ) {
			return '';
		}
		$n = preg_replace( '~\(0\)|\D~', '', $text );
		if ( '+' !== $text[0] && 0 === strpos( $n, '00' ) ) {
			$n = substr( $n, 2 );
		} elseif ( '+' !== $text[0] && preg_match( '~^1[38]00\d{6}$~', $n ) ) {
			return $n; // 1300 and 1800 work only inside the country.
		} elseif ( '+' !== $text[0] && '0' === substr( $n, 0, 1 ) ) {
			$n = '60' . substr( $n, 1 );
		} elseif ( '+' !== $text[0] && 0 !== strpos( $n, '60' ) ) {
			return '';
		}
		$n = preg_replace( '~^600~', '60', $n );
		if ( 0 === strpos( $n, '60' ) ) {
			return preg_match( '~^60(?:1\d{8,9}|[3-9]\d{7,8})$~', $n ) ? '+' . $n : '';
		}
		return preg_match( '~^[1-9]\d{7,14}$~', $n ) ? '+' . $n : '';
	}

	/**
	 * The number as people in Malaysia write it. One of another country stays with its + and its digits.
	 *
	 * @param string $n See number().
	 * @return string
	 */
	public static function shown( $n ) {
		if ( preg_match( '~^(1[38]00)(\d\d)(\d{4})$~', $n, $m ) ) {
			return "$m[1]-$m[2]-$m[3]";
		}
		if ( 0 !== strpos( $n, '+' . self::HERE ) ) {
			return $n;
		}
		$n = '0' . substr( $n, 3 );
		// 012-345 6789, 011-2345 6789, 03-1234 5678, 04-123 4567, 088-123 456.
		$at = preg_match( '~^0(?:1|8)~', $n ) ? 3 : 2;
		$n  = array( substr( $n, 0, $at ), substr( $n, $at ) );
		return $n[0] . '-' . substr( $n[1], 0, strlen( $n[1] ) > 7 ? 4 : 3 ) . ' ' . substr( $n[1], strlen( $n[1] ) > 7 ? 4 : 3 );
	}

	/**
	 * The numbers that a page has for a call and for WhatsApp. Only when there is one of each kind: with two nobody knows which one is right.
	 * With several the one in the header and the footer counts, when it is one there. What a visitor wrote in a comment never counts.
	 *
	 * @param string $html Page.
	 * @return array phone, whatsapp.
	 */
	public static function read( $html ) {
		$all = array( 'phone' => array(), 'whatsapp' => array() );
		$top = $all;
		foreach ( self::hrefs( $html ) as list( $to, $is_top ) ) {
			$kind = '';
			if ( 0 === stripos( $to, 'tel:' ) ) {
				$kind = 'phone';
				$n    = self::number( rawurldecode( substr( $to, 4 ) ) );
			} elseif ( preg_match( '~^(?:https?:)?//(?:www\.)?wa\.me/\+?(\d+)(?:[/?#]|$)|^(?:https?://(?:api|web|www)\.whatsapp\.com/send/?|whatsapp://send/?)\?(?:[^#]*&)?phone=(?:\+|%2B|\s)?([\d\s\-]+|[\d%]+)~i', $to, $n ) ) {
				// WhatsApp takes only numbers with their country.
				$kind = 'whatsapp';
				$n    = self::number( '+' . preg_replace( '~\D~', '', rawurldecode( end( $n ) ) ) );
			}
			if ( $kind ) {
				$all[ $kind ][ $n ] = 1;
				$is_top && $top[ $kind ][ $n ] = 1;
			}
		}
		foreach ( $all as $kind => $list ) {
			$list         = count( $list ) > 1 ? $top[ $kind ] : $list;
			$all[ $kind ] = 1 === count( $list ) ? (string) key( $list ) : '';
		}
		return $all;
	}

	/**
	 * The links of a page, without those in comments: of visitors, where WordPress allows a link for a call too, and of HTML.
	 *
	 * @param string $html Page.
	 * @return array Each one: address, and is it in the header or the footer of the website?
	 */
	private static function hrefs( $html ) {
		$html = (string) preg_replace( '~<(script|style|template|noscript)\b.*?</\1\s*>|<!--.*?-->~is', '', $html ); // An error gives no links.
		preg_match_all( '~<(/?)([a-z][a-z0-9-]*)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>~i', $html, $tags, PREG_SET_ORDER );
		$value = static function ( $name, $in ) {
			return (string) GuardNgin_Attribute::get( $in, $name );
		};
		$open = array();
		$out  = array();
		foreach ( $tags as list( , $end, $tag, $in ) ) {
			$tag = strtolower( $tag );
			if ( $end ) {
				// Up to the tag that it closes. One that nobody has opened closes nothing.
				$at   = array_keys( array_column( $open, 0 ), $tag, true );
				$open = $at ? array_slice( $open, 0, end( $at ) ) : $open;
				continue;
			}
			$up = $open ? end( $open ) : array( '', '' );
			$is = $up[1];
			if ( 'comment' !== $is && ! in_array( $tag, array( 'html', 'body' ), true ) ) {
				$names = ' ' . $value( 'id', $in ) . ' ' . $value( 'class', $in ) . ' ';
				if ( preg_match( '~\s(?:wp-block-(?:latest-)?)?comment(?:s|list)?(?:[-_]\S*)?\s~i', $names ) ) {
					$is = 'comment';
				} elseif ( '' === $is && in_array( $tag, array( 'article', 'main' ), true ) ) {
					$is = 'text'; // A header in it is the one of a post.
				} elseif ( '' === $is && ( in_array( $tag, array( 'header', 'footer' ), true ) || preg_match( '~\s(?:(?:top|main|site|page)-(?:header|footer)|elementor-location-(?:header|footer))\s~i', $names ) ) ) {
					$is = 'top';
				}
			}
			// WordPress marks every link that a visitor wrote with "ugc".
			if ( 'a' === $tag && 'comment' !== $is && ! preg_match( '~\bugc\b~i', $value( 'rel', $in ) ) ) {
				$out[] = array( $value( 'href', $in ), 'top' === $is );
			}
			if ( '/' !== substr( $in, -1 ) && ! in_array( $tag, self::VOID, true ) ) {
				$open[] = array( $tag, $is );
			}
		}
		return $out;
	}

	/**
	 * Read the home page again after some days, as a visitor gets it. Without an answer the numbers of the last time stay.
	 *
	 * @param bool $now Also when it was read a short while ago.
	 */
	private static function look( $now = false ) {
		$is = self::saved();
		$of = self::filled();
		if ( ( $of['phone'] && $of['whatsapp'] ) || ( ! $now && $is['looked'] > time() - self::OFTEN ) || GuardNgin_Site::readonly() ) {
			return;
		}
		$r = GuardNgin_Tools::get( home_url( '/' ) );
		if ( 200 === $r['code'] && false !== stripos( $r['body'], '</html>' ) ) {
			update_option( self::OPTION, array( 'found' => self::read( $r['body'] ), 'looked' => time() ) + $is, false );
		}
	}

	/**
	 * What a person filled in.
	 *
	 * @return array phone, whatsapp.
	 */
	public static function filled() {
		$is = get_option( self::NUMBERS );
		return ( is_array( $is ) ? array_intersect_key( $is, array( 'phone' => 1, 'whatsapp' => 1 ) ) : array() ) + array( 'phone' => '', 'whatsapp' => '' );
	}

	/**
	 * The numbers for the page: first what a person filled in, then what stands on the home page.
	 *
	 * @return array Call, WhatsApp => number. Only the ones that are known.
	 */
	public static function links() {
		$found = self::saved()['found'] + array( 'phone' => '', 'whatsapp' => '' );
		$of    = self::filled();
		return array_filter( array( 'Call' => $of['phone'] ? $of['phone'] : $found['phone'], 'WhatsApp' => $of['whatsapp'] ? $of['whatsapp'] : $found['whatsapp'] ) );
	}

	/**
	 * A person fills in the numbers, and the page gets them at once. Empty = GuardNgin looks on the home page.
	 *
	 * @param array $new phone, whatsapp: as somebody wrote them. One that is missing stays as it is.
	 * @return array ok, message.
	 */
	public static function fill( $new ) {
		$is = self::filled();
		foreach ( array( 'phone' => 'phone number', 'whatsapp' => 'WhatsApp number' ) as $key => $name ) {
			if ( ! isset( $new[ $key ] ) ) {
				continue;
			}
			$n = self::number( $new[ $key ] );
			if ( '' !== trim( $new[ $key ] ) && ( '' === $n || ( 'whatsapp' === $key && '+' !== $n[0] ) ) ) {
				return array( 'ok' => false, 'message' => 'This ' . $name . ' is not complete. Write it like 012-345 6789, or with + and the country.' );
			}
			$is[ $key ] = $n;
		}
		update_option( self::NUMBERS, $is, false );
		if ( self::filled() !== $is ) {
			return array( 'ok' => false, 'message' => 'The database did not keep the numbers.' );
		}
		// Only our own page gets them now. Another one is a thing of its own.
		if ( 'guardngin' !== self::whose( GuardNgin_Htaccess::read( self::file() ) ) ) {
			return array( 'ok' => true, 'message' => 'Saved.' );
		}
		$r = GuardNgin_Fixes::apply( self::FIX );
		return array( 'ok' => true, 'message' => $r['ok'] ? 'Saved. The page for updates has the numbers now.' : 'Saved. The page for updates gets the numbers later: ' . $r['message'] );
	}

	// ---------------------------------------------------------------- The logo.

	/**
	 * The logo of the design: the one of Divi, or else the one of WordPress. Only one that can be seen on white.
	 *
	 * @return array|null src and height. Null = the name stands there.
	 */
	private static function logo() {
		$divi = array( 'Divi' => array( 'et_divi', 'divi_logo' ), 'Extra' => array( 'et_extra', 'extra_logo' ) );
		$of   = (string) get_template();
		$url  = isset( $divi[ $of ] ) ? get_option( $divi[ $of ][0] ) : '';
		$url  = is_array( $url ) && ! empty( $url[ $divi[ $of ][1] ] ) && is_string( $url[ $divi[ $of ][1] ] ) ? $url[ $divi[ $of ][1] ] : '';
		$id   = $url ? 0 : (int) get_theme_mod( 'custom_logo' );
		$url  = $id ? (string) wp_get_attachment_url( $id ) : $url;
		if ( ! $url ) {
			return null;
		}
		$base = wp_get_upload_dir();
		$path = static function ( $url ) {
			return rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		};
		// A file of this website in uploads, or GuardNgin cannot look at it.
		if ( 0 !== strpos( $path( $url ), $path( $base['baseurl'] ) . '/' ) || ! GuardNgin_Tools::same_site( $url ) ) {
			return null;
		}
		$file = $base['basedir'] . substr( $path( $url ), strlen( $path( $base['baseurl'] ) ) );
		$is   = self::image( $file, $base['basedir'] );
		if ( false === $is ) {
			// Too large to look at, and nobody may see that it is white. WordPress has made smaller ones of it.
			$meta = wp_get_attachment_metadata( $id ? $id : attachment_url_to_postid( $url ) );
			foreach ( array( 'medium_large', 'medium' ) as $size ) {
				$name = isset( $meta['sizes'][ $size ]['file'] ) ? wp_basename( $meta['sizes'][ $size ]['file'] ) : '';
				$is   = '' === $name ? null : self::image( dirname( $file ) . '/' . $name, $base['basedir'] );
				if ( $is ) {
					$url = substr( $url, 0, strrpos( $url, '/' ) + 1 ) . rawurlencode( $name );
					break;
				}
			}
		}
		if ( ! $is ) {
			return null;
		}
		$high = min( self::HIGH, sqrt( self::ROOM / $is['ratio'] ), self::WIDE / $is['ratio'] );
		return array( 'src' => strlen( $is['bytes'] ) > self::LOGO ? set_url_scheme( $url, wp_parse_url( home_url(), PHP_URL_SCHEME ) ) : 'data:' . $is['type'] . ';base64,' . base64_encode( $is['bytes'] ), 'high' => max( 1, (int) round( $high ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- an image in a page.
	}

	/**
	 * Look at one image file.
	 *
	 * @param string $file Path.
	 * @param string $top  The uploads folder. A file outside it is not read.
	 * @return array|null|false bytes, type, ratio = width to height. Null = it cannot be used. False = too large to look at.
	 */
	private static function image( $file, $top ) {
		$file = (string) GuardNgin_Sight::ask( 'realpath', $file );
		$top  = (string) GuardNgin_Sight::ask( 'realpath', $top );
		if ( ! $file || ! $top || 0 !== strpos( $file, $top . DIRECTORY_SEPARATOR ) || ! GuardNgin_Sight::is_file( $file ) || ! GuardNgin_Sight::readable( $file ) ) {
			return null;
		}
		if ( GuardNgin_Sight::ask( 'filesize', $file ) > 5 * MB_IN_BYTES ) {
			return false;
		}
		$bytes = GuardNgin_Sight::text( $file );
		$is    = 'svg' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ? self::drawing( $bytes ) : self::photo( $bytes );
		return $is ? array( 'bytes' => $bytes ) + $is : $is;
	}

	/**
	 * A logo of pixels.
	 *
	 * @param string $bytes File.
	 * @return array|null|false type, ratio = width to height. Null = it is no image, or nobody sees it on white. False = too large to look at.
	 */
	private static function photo( $bytes ) {
		$size = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- it can be anything.
		if ( ! $size || ! $size[0] || ! $size[1] || ! in_array( $size['mime'], array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
			return null;
		}
		if ( $size[0] * $size[1] > self::PIXELS ) {
			return false;
		}
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}
		$img = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- see above.
		if ( ! $img ) {
			return null;
		}
		$seen = 0;
		$all  = 0;
		$step = max( 1, (int) ceil( max( $size[0], $size[1] ) / 120 ) );
		for ( $x = 0; $x < $size[0]; $x += $step ) {
			for ( $y = 0; $y < $size[1]; $y += $step ) {
				$c     = imagecolorsforindex( $img, imagecolorat( $img, $x, $y ) );
				$solid = 1 - $c['alpha'] / 127;
				$light = ( 0.2126 * $c['red'] + 0.7152 * $c['green'] + 0.0722 * $c['blue'] ) / 255;
				$all  += $solid > 0.1 ? 1 : 0;
				$seen += $solid * ( 1 - $light ) > 0.2 ? 1 : 0;
			}
		}
		return $seen && $seen >= 0.02 * $all ? array( 'type' => $size['mime'], 'ratio' => $size[0] / $size[1] ) : null;
	}

	/**
	 * A logo of lines. As an image in a page nothing in it can run.
	 *
	 * @param string $text File.
	 * @return array|null See photo().
	 */
	private static function drawing( $text ) {
		if ( ! preg_match( '~<svg\b[^>]*>~i', $text, $tag ) ) {
			return null;
		}
		$n     = '[\s"\',]*([\d.]+)(?:px)?[\s"\',]';
		$ratio = 0;
		if ( preg_match( '~\bviewBox\s*=\s*["\'][\s\d.,-]*?([\d.]+)[\s,]+([\d.]+)\s*["\']~i', $tag[0], $m ) || ( preg_match( "~\swidth\s*=$n~i", $tag[0], $w ) && preg_match( "~\sheight\s*=$n~i", $tag[0], $h ) && $m = array( 0, $w[1], $h[1] ) ) ) {
			$ratio = (float) $m[2] > 0 ? (float) $m[1] / (float) $m[2] : 0;
		}
		// Every colour that it names is white, or nearly: on a white page nobody sees it. Without a name it is black.
		preg_match_all( '~#([0-9a-f]{6}|[0-9a-f]{3})\b|(?:fill|stroke|stop-color)\s*[:=]\s*["\']?\s*(?!none|url|transparent|currentcolor|inherit|#)([a-z]{3,}|rgb[^)]*\))~i', $text, $c, PREG_SET_ORDER );
		$dark = ! $c;
		foreach ( $c as $one ) {
			$hex  = strtolower( strlen( $one[1] ) === 3 ? preg_replace( '~(.)~', '$1$1', $one[1] ) : $one[1] );
			$dark = $dark || ( $hex ? ! preg_match( '~^(?:[ef].){3}$~', $hex ) : ! preg_match( '~^(?:white|snow|ivory|rgba?\(\s*2[3-5]\d\D+2[3-5]\d\D+2[3-5]\d\D)~i', $one[2] . ' ' ) );
		}
		return $ratio > 0.1 && $ratio < 20 && $dark ? array( 'type' => 'image/svg+xml', 'ratio' => $ratio ) : null;
	}

	// ---------------------------------------------------------------- Planned work, lane 170: a person closes the website until a time.

	/**
	 * Hooks. Only while it is on, or was on.
	 */
	public static function init() {
		$all = wp_load_alloptions();
		if ( empty( $all[ self::SWITCH ] ) ) {
			return; // Costs nothing: WordPress has loaded these in any case.
		}
		add_action( self::HOOK, array( __CLASS__, 'timer' ) );
		if ( ! self::until() ) {
			add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'over' ) ) );
			return;
		}
		// No cache may keep a page of this time: not the maintenance page, and not one that an administrator sees.
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		add_action( 'template_redirect', array( __CLASS__, 'show' ), PHP_INT_MIN );
		add_filter( 'http_request_args', GuardNgin_Quiet::hook( array( __CLASS__, 'pass' ) ), 10, 2 );
		add_action( 'wp_footer', GuardNgin_Quiet::hook( array( __CLASS__, 'bar' ) ), PHP_INT_MAX );
		add_action( 'admin_notices', GuardNgin_Quiet::hook( array( __CLASS__, 'notice' ) ) );
		// The rounds of GuardNgin wait: somebody is working on the website. A fix that was killed never waits (FIX_OPEN).
		foreach ( array( GuardNgin_Clock::HOOK => 'start', GuardNgin_Clock::PART => 'part' ) as $hook => $do ) {
			remove_action( $hook, array( 'GuardNgin_Schedule', $do ) );
			add_action(
				$hook,
				static function () use ( $hook ) {
					wp_next_scheduled( $hook ) || wp_schedule_single_event( self::until() + 5 * MINUTE_IN_SECONDS, $hook );
				}
			);
		}
	}

	/**
	 * Until when is it on?
	 *
	 * @param mixed $set The option, null = as WordPress has it.
	 * @return int Time, 0 = it is off. Never more than a day after its start, whatever is in the option.
	 */
	public static function until( $set = null ) {
		$set = null === $set ? get_option( self::SWITCH ) : $set;
		if ( ! is_array( $set ) || empty( $set['from'] ) || empty( $set['until'] ) || (int) $set['from'] > time() + MINUTE_IN_SECONDS ) {
			return 0;
		}
		$end = min( (int) $set['until'], (int) $set['from'] + DAY_IN_SECONDS );
		return $end > time() ? $end : 0;
	}

	/**
	 * Switch it on, or give it another end. The page is made first: a visitor never waits for the logo or the numbers.
	 *
	 * @param int $hours One of HOURS.
	 * @return array ok, message.
	 */
	public static function on( $hours ) {
		if ( ! in_array( $hours, self::HOURS, true ) ) {
			return array( 'ok' => false, 'message' => 'Choose how long it may take.' );
		}
		$set = array( 'from' => time(), 'until' => time() + $hours * HOUR_IN_SECONDS );
		// The timers first: PHP can be killed after every line here.
		self::forget();
		wp_schedule_single_event( time() + 30, self::HOOK );
		wp_schedule_single_event( $set['until'] + 5, self::HOOK, array( 'end' ) );
		guardngin_load_checks();
		update_option( self::PAGE_OPTION, self::closed_page(), false );
		update_option( self::SWITCH, $set, true );
		if ( GuardNgin_Lock::fresh( self::SWITCH ) !== $set ) {
			return array( 'ok' => false, 'message' => 'WordPress could not save this. The maintenance page is not on.' );
		}
		GuardNgin_Events::add( 'guard', 'maintenance', 'info', 'The maintenance page was switched on until ' . wp_date( 'j M Y, H:i', $set['until'] ) );
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		self::clear();
		$say = 'Visitors see the maintenance page until ' . self::clock( $set['until'] ) . '. Then the website opens by itself.';
		$is  = self::seen();
		if ( null === $is ) {
			return array( 'ok' => true, 'message' => $say . ' GuardNgin could not open the website from here to test it. Look at it in a private window of your browser.' );
		}
		return array( 'ok' => true, 'message' => $is ? $say . ' Tested on the website.' : $say . ' But some visitors still get an old page: a cache outside WordPress keeps it, at the hosting company or a service in front of the website. Clear the cache there.' );
	}

	/**
	 * Switch it off.
	 *
	 * @return array ok, message.
	 */
	public static function off() {
		self::forget();
		if ( ! self::over( 'The maintenance page was switched off' ) && get_option( self::SWITCH ) ) {
			return array( 'ok' => false, 'message' => 'WordPress could not save this. The maintenance page is still on.' );
		}
		return array( 'ok' => true, 'message' => 'The website is open for everybody.' );
	}

	/**
	 * It is over. Of several requests at the same time, the one that deletes the option writes the line.
	 *
	 * @param string $say Line for History.
	 * @return bool Was it this request?
	 */
	public static function over( $say = '' ) {
		if ( ! delete_option( self::SWITCH ) ) {
			return false;
		}
		delete_option( self::PAGE_OPTION );
		GuardNgin_Events::add( 'guard', 'maintenance', 'info', $say ? $say : 'The maintenance page has ended by itself' );
		return true;
	}

	/** Switched off, or a new start: no timer stays. */
	public static function forget() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK, array( 'end' ) );
	}

	/** The timer. A page that was being made while somebody switched this on can have come into the cache after it was cleared. */
	public static function timer() {
		self::until() ? self::clear() : self::over();
	}

	/**
	 * The time of its end, for a person: "today at 3:00 PM".
	 *
	 * @param int $time Time.
	 * @return string
	 */
	public static function clock( $time ) {
		$days = array( wp_date( 'Y-m-d' ) => 'today', wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) => 'tomorrow' );
		$day  = wp_date( 'Y-m-d', $time );
		return ( isset( $days[ $day ] ) ? $days[ $day ] : wp_date( 'j F', $time ) ) . ' at ' . wp_date( 'g:i', $time ) . ( wp_date( 'G', $time ) < 12 ? ' AM' : ' PM' ); // Not the letter A: it follows the language of the website, and the page is English.
	}

	/** Clear the page caches: they would go on showing the website. */
	private static function clear() {
		guardngin_load_checks();
		GuardNgin_Events::own(
			static function () {
				if ( function_exists( 'rocket_clean_domain' ) ) {
					GuardNgin_Fixes::rocket_pages();
				}
				foreach ( array( 'w3tc_flush_all', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache' ) as $do ) {
					function_exists( $do ) && $do();
				}
				foreach ( array( 'litespeed_purge_all', 'cache_enabler_clear_complete_cache', 'breeze_clear_all_cache' ) as $hook ) {
					do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- hooks of cache plugins.
				}
			},
			'maintenance page'
		);
	}

	/**
	 * Does a visitor get the maintenance page? At the real addresses: with something behind it, no cache would answer.
	 *
	 * @return bool|null Null = no clear answer.
	 */
	private static function seen() {
		$out           = null;
		$pages         = array_slice( GuardNgin_Tools::sample_pages(), 0, 3 );
		self::$visitor = true;
		try {
			foreach ( $pages as $url ) {
				$r = GuardNgin_Tools::get( $url, array( 'timeout' => 8, 'redirection' => 1 ) );
				if ( 503 === $r['code'] && false !== strpos( $r['body'], self::MARK ) ) {
					$out = null === $out ? true : $out;
				} elseif ( 200 === $r['code'] ) {
					$out = false;
				}
			}
		} finally {
			self::$visitor = false;
		}
		return $out;
	}

	/**
	 * GuardNgin itself sees the website: else a check that a person starts now says that every page is broken.
	 *
	 * @param array  $args Request.
	 * @param string $url  Address.
	 * @return array
	 */
	public static function pass( $args, $url ) {
		if ( ! self::$visitor && isset( $args['headers'] ) && is_array( $args['headers'] ) && ! isset( $args['headers'][ self::PASS ] ) && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$args['headers'][ self::PASS ] = self::word();
		}
		return $args;
	}

	/**
	 * The word for it. Only this website can make it, and it ends together with the maintenance page.
	 *
	 * @param int|null $until Its end, null = as this request knows it.
	 * @return string
	 */
	private static function word( $until = null ) {
		return wp_hash( 'guardngin maintenance ' . ( null === $until ? self::until() : $until ) );
	}

	/**
	 * The header for the tests of an update. A command can work for minutes, and somebody can switch the page on, or give it another
	 * end, after it began: else the update would be taken back because of this page.
	 *
	 * @return array Empty = the page is off.
	 */
	public static function heads() {
		$until = self::until( GuardNgin_Lock::fresh( self::SWITCH ) );
		return $until ? array( self::PASS => self::word( $until ) ) : array();
	}

	/**
	 * Does this request see the website?
	 *
	 * @return bool
	 */
	public static function may_pass() {
		$word = isset( $_SERVER['HTTP_X_GUARDNGIN_PASS'] ) && is_string( $_SERVER['HTTP_X_GUARDNGIN_PASS'] ) ? $_SERVER['HTTP_X_GUARDNGIN_PASS'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
		if ( current_user_can( 'manage_options' ) || ( '' !== $word && hash_equals( self::word(), $word ) ) ) {
			return true;
		}
		// What is sent is never lost: an enquiry, a payment, the answer of a payment service. The basket of a shop asks like this too.
		if ( ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) || ( function_exists( 'WC' ) && ( isset( $_GET['wc-ajax'] ) || isset( $_GET['wc-api'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- shows a page only.
			return true;
		}
		// Somebody who has paid comes back to this page, and some payment services tell the shop about it only here.
		if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
			return true;
		}
		// Without robots.txt a search engine stops for days.
		return is_robots() || is_favicon();
	}

	/** The page. Login, wp-admin, admin-ajax, wp-cron and the REST API never come here. */
	public static function show() {
		$end = self::until();
		if ( ! $end ) {
			return;
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
			header( 'CDN-Cache-Control: no-store' );
			header( 'Surrogate-Control: no-store' );
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
		}
		if ( self::may_pass() ) {
			return;
		}
		status_header( 503 );
		header( 'Retry-After: ' . max( MINUTE_IN_SECONDS, $end - time() ) );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo self::filled_in( get_option( self::PAGE_OPTION ), $end ); // phpcs:ignore WordPress.Security.EscapeOutput -- made and escaped by html().
		exit;
	}

	/**
	 * The page for planned work: the same as for the minutes of an update, with other words. The time comes in when somebody sees it.
	 *
	 * @return string
	 */
	private static function closed_page() {
		$text = self::text( self::TIME );
		return '' === $text ? '' : substr( $text, strlen( self::HEAD ) );
	}

	/**
	 * Put the time into it.
	 *
	 * @param mixed $page The made page. Without it: the same with the name only.
	 * @param int   $end  Time.
	 * @return string
	 */
	public static function filled_in( $page, $end ) {
		$page = is_string( $page ) && false !== strpos( $page, self::TIME ) ? $page : self::html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), null, array(), self::TIME );
		return str_replace( array( self::TIME, '</body>' ), array( esc_html( self::clock( $end ) ), self::MARK . "\n</body>" ), $page );
	}

	/**
	 * The sentence for administrators.
	 *
	 * @return string
	 */
	private static function sentence() {
		return 'Visitors see the maintenance page until ' . self::clock( self::until() ) . '.';
	}

	/**
	 * The link behind it, for who may use it.
	 *
	 * @param string $style Style, escaped.
	 * @return string HTML.
	 */
	private static function change( $style = '' ) {
		return GuardNgin_Settings::may_change() ? ' <a' . $style . ' href="' . esc_url( admin_url( 'admin.php?page=guardngin&tab=emergency' ) ) . '">Change this</a>' : '';
	}

	/** Bar on the website. */
	public static function bar() {
		if ( current_user_can( 'manage_options' ) && self::until() ) {
			echo '<div style="position:fixed;left:0;right:0;bottom:0;z-index:2147483647;padding:10px 16px;background:#1d2327;color:#fff;font:14px/1.5 -apple-system,BlinkMacSystemFont,Arial,sans-serif;text-align:center">' . esc_html( self::sentence() ) . self::change( ' style="color:#fff;text-decoration:underline"' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in change().
		}
	}

	/** The same in wp-admin. */
	public static function notice() {
		if ( current_user_can( 'manage_options' ) && self::until() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( self::sentence() ) . self::change() . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in change().
		}
	}

	// ---------------------------------------------------------------- The page.

	/**
	 * The whole file.
	 *
	 * @param string $until Work that was planned: when the website is back, such as "today at 3:00 PM". See closed_page().
	 * @return string Empty = it is not good, and must not be written.
	 */
	public static function text( $until = '' ) {
		if ( ! ( class_exists( 'GuardNgin_Badge', false ) && defined( 'GuardNgin_Badge::NAME' ) ) ) {
			return ''; // In the request that updates GuardNgin it is still the class of the version before.
		}
		// As it is stored: a plugin for languages gives another name to the timer than to a person, and the page would be written again and again.
		$all  = wp_load_alloptions();
		$name = isset( $all['blogname'] ) ? $all['blogname'] : get_option( 'blogname' );
		$name = trim( wp_specialchars_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES ) );
		$name = '' === $name ? preg_replace( '~^www\.~i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) : $name;
		$text = self::HEAD . self::html( $name, self::logo(), self::links(), $until );
		return self::is_good( $text ) ? $text : '';
	}

	/**
	 * Can PHP read this file, and is there nothing to run in it but HEAD? An error in it would show during every update.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_good( $text ) {
		if ( ! self::is_ours( $text ) || ! preg_match( '~</html>\n$~D', $text ) || strlen( $text ) > self::MAX ) {
			return false;
		}
		if ( ! GuardNgin_Sight::can( 'token_get_all' ) ) {
			return true; // is_ours() has compared all PHP in it.
		}
		try {
			$all = token_get_all( $text, TOKEN_PARSE );
		} catch ( Throwable $e ) {
			return false;
		}
		$last = end( $all );
		return 1 === count( array_keys( array_column( array_filter( $all, 'is_array' ), 0 ), T_INLINE_HTML, true ) ) && T_INLINE_HTML === $last[0];
	}

	/**
	 * The page itself.
	 *
	 * @param string     $name  Name of the website.
	 * @param array|null $logo  See logo().
	 * @param array      $links See links().
	 * @param string     $until See text().
	 * @return string
	 */
	private static function html( $name, $logo, $links, $until ) {
		$e     = static function ( $text ) {
			return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$title = $until ? 'We’re working on our website' : 'We’ll be right back';
		$say   = $until ? 'We expect to be back ' . $e( $until ) . '.<br>Thank you for your patience.' : 'We’re updating our website.<br>It usually takes a few minutes.';
		$line  = 'fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"';
		$icon  = array(
			'Call'     => '<path d="M6.5 3.5h3l1.5 4-2 1.5a12 12 0 0 0 6 6l1.5-2 4 1.5v3a2 2 0 0 1-2.2 2A17 17 0 0 1 4.5 5.7a2 2 0 0 1 2-2.2Z"/>',
			'WhatsApp' => '<path d="M12 3.5a8.5 8.5 0 0 0-7.3 12.8L3.5 20.5l4.3-1.1A8.5 8.5 0 1 0 12 3.5Z"/><path d="M9 9c0 3.3 2.7 6 6 6"/>',
		);
		$now   = '';
		foreach ( $links as $what => $n ) {
			$now .= '<a href="' . $e( 'Call' === $what ? 'tel:' . $n : 'https://wa.me/' . substr( $n, 1 ) ) . '"><svg width="18" height="18" viewBox="0 0 24 24" ' . $line . ' aria-hidden="true">' . $icon[ $what ] . '</svg>' . $what . ' ' . $e( self::shown( $n ) ) . '</a>';
		}
		$top = $logo ? '<img class="logo" src="' . $e( $logo['src'] ) . '" alt="' . $e( $name ) . '" style="height:' . (int) $logo['high'] . 'px">' : '<div class="name">' . $e( $name ) . '</div>';
		return strtr(
			self::PAGE,
			array(
				'{title}' => $title,
				'{name}'  => $e( $name ),
				'{top}'   => $top,
				'{line}'  => $line,
				'{say}'   => $say,
				'{now}'   => $now ? '<div class="now">' . $now . '</div>' : '',
				'{mark}'  => implode( '', GuardNgin_Badge::MARK ),
				'{word}'  => '<path fill="currentColor" d="' . GuardNgin_Badge::NAME[0] . '"/><path fill="#EA4335" d="' . GuardNgin_Badge::NAME[1] . '"/>',
			)
		);
	}

	/**
	 * The design that was chosen for it. The ring fills in 20 seconds, and then the page looks if the website is back. Who has switched
	 * movements off sees no ring filling. Without JavaScript the browser loads the page again.
	 */
	const PAGE = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{title} - {name}</title>
<noscript><meta http-equiv="refresh" content="20"></noscript>
<style>
*{box-sizing:border-box;margin:0}html,body{height:100%}
body{background:#fff;color:#161B26;font:400 18px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;display:flex;flex-direction:column;min-height:100%;padding:32px 28px 24px;-webkit-font-smoothing:antialiased}
main{flex:1;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center}
.logo{display:block;width:auto;max-width:min(300px,72vw);object-fit:contain}
.name{font-size:24px;font-weight:600;line-height:1.25;letter-spacing:-.01em;overflow-wrap:anywhere}
.top{margin-bottom:40px}
h1{font-size:clamp(32px,6vw,46px);line-height:1.08;letter-spacing:-.028em;font-weight:600;text-wrap:balance}
p{color:#586072;font-size:16px;margin-top:14px;text-wrap:balance}
.tool{position:relative;width:96px;height:96px;display:grid;place-items:center;color:#1F2A44;margin-bottom:26px}
.ring{position:absolute;inset:0;transform:rotate(-90deg)}
.ring circle{fill:none;stroke-width:2}.ring .t{stroke:#E4E7ED}.ring .f{stroke:#1F2A44;stroke-linecap:round;stroke-dasharray:180;stroke-dashoffset:180;animation:go 20s linear infinite}
@keyframes go{94%,to{stroke-dashoffset:0}}
@media(prefers-reduced-motion:reduce){.ring .f{display:none}}
.now{display:flex;flex-wrap:wrap;gap:10px;margin-top:34px;justify-content:center}
.now a{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:0 18px;border-radius:22px;color:#161B26;text-decoration:none;font-size:15px;font-weight:500;background:#F1F3F7}
.now a:focus-visible{outline:2px solid #161B26;outline-offset:2px}
.now svg{flex:none}
footer{display:flex;align-items:center;gap:7px;font-size:12px;color:#6B7280;justify-content:center;margin-top:28px}
footer svg+svg{margin-left:-2px;color:#454D5F}
@media(max-width:480px){body{font-size:17px;padding:26px 22px 20px}.now{flex-direction:column;align-self:stretch}.now a{justify-content:center}.top{margin-bottom:32px}}
</style>
</head>
<body>
<main>
<div class="top">{top}</div>
<div class="tool" aria-hidden="true"><svg class="ring" viewBox="0 0 60 60"><circle class="t" cx="30" cy="30" r="28.65"/><circle class="f" cx="30" cy="30" r="28.65"/></svg><svg width="44" height="44" viewBox="0 0 24 24" {line}><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg></div>
<h1>{title}</h1>
<p>{say}</p>
{now}
</main>
<footer>Website care by <svg width="16" height="16" viewBox="0 0 240 240" aria-hidden="true"><defs><linearGradient id="gn" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#EA4335"/><stop offset="1" stop-color="#FF6B35"/></linearGradient></defs><rect width="240" height="240" rx="54" fill="url(#gn)"/><path fill="#fff" d="{mark}"/></svg><svg width="75" height="14" viewBox="5 -74 500 94" role="img" aria-label="GuardNgin">{word}</svg></footer>
<script>
( function () {
	var ring = document.querySelector( '.f' ), timer;
	function start() {
		clearTimeout( timer );
		ring.style.animation = 'none';
		ring.getBoundingClientRect();
		ring.style.animation = '';
		timer = setTimeout( look, 20000 );
	}
	// The same address again, without what was sent to it. A hidden tab waits until somebody looks at it.
	function open() {
		location.href = location.href.split( '#' )[ 0 ];
	}
	function look() {
		if ( document.hidden ) {
			return;
		}
		if ( ! window.fetch ) {
			open();
			return;
		}
		fetch( location.href, { cache: 'no-store', credentials: 'same-origin', redirect: 'manual' } ).then( function ( r ) {
			if ( 503 === r.status ) {
				start();
			} else {
				open();
			}
		}, start );
	}
	document.addEventListener( 'visibilitychange', function () {
		clearTimeout( timer );
		if ( ! document.hidden ) {
			look();
		}
	} );
	start();
}() );
</script>
</body>
</html>

HTML;
}
