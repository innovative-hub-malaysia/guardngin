<?php
/**
 * The fixes: small, safe, written down with the old value, and with undo where that is possible.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

// In the request that updates GuardNgin, guardngin_load_checks() is still the one of the version before.
foreach ( array( 'steps', 'htaccess', 'headers', 'https', 'includes', 'logins', 'standard', 'copies', 'leftovers', /* lane cache */ 'backup-look', 'backup-new', 'plugin-list', 'cache-others', 'page-test', 'cache-swap', /* lane security-switch */ 'security-swap', /* lane backup */ 'backup-space', /* lane backup-standard */ 'backup-smaller', 'backup-old', /* lane log */ 'logs', 'old-ini', 'ini-rule', /* lane 155 */ 'breaks', 'once', /* lane solved */ 'solved' ) as $guardngin_file ) {
	require_once __DIR__ . '/class-guardngin-' . $guardngin_file . '.php';
}
require_once __DIR__ . '/class-guardngin-clean.php'; // lane clean.
// lane names
require_once __DIR__ . '/class-guardngin-editor.php';
require_once __DIR__ . '/class-guardngin-editor-off.php';
require_once __DIR__ . '/class-guardngin-strong.php';
require_once __DIR__ . '/class-guardngin-names.php';

// lane redirect: the list of redirects, for its three fixes and its checks.
require_once __DIR__ . '/class-guardngin-redirects.php';
GuardNgin_Redirects::load();

require_once __DIR__ . '/class-guardngin-found-image.php'; // lane lost
require_once __DIR__ . '/class-guardngin-comments-close.php'; // lane less-notices
require_once __DIR__ . '/class-guardngin-sent-form.php'; // lane lost
require_once __DIR__ . '/class-guardngin-values.php'; // lane values: it brings the memory along.
require_once __DIR__ . '/class-guardngin-maintenance.php'; // lane maintenance
require_once __DIR__ . '/class-guardngin-year.php'; // lane copyright-year

/**
 * Class GuardNgin_Fixes
 */
class GuardNgin_Fixes {

	const LOG = 'guardngin_fix_log';
	const MAX = 100;

	/** So long a plugin that GuardNgin switched off stays for Undo, see kept(). The change of the cache plugin has the same 30 days. */
	const KEPT = 30 * DAY_IN_SECONDS;

	/** Option: automatic fixes that a person took back, or that did not work here. Fix => why, time, message, until. */
	const OFF = 'guardngin_fix_off';

	/** Fixes that write a rule in uploads/.htaccess. */
	const RULES = array( 'uploads-no-php' => 'php', 'uploads-https' => 'https', 'webp-rule' => 'webp' );

	/** Fixes that write down their old and new value before the change, see note(), and who ends them when PHP was killed. */
	const FINISH = array(
		'aios-keys'     => array( 'GuardNgin_Login_Keys', 'finish' ),
		'visitor-files' => array( 'GuardNgin_Tidy', 'finish_folders' ),
		'innodb'        => array( 'GuardNgin_Tidy', 'finish_tables' ),
		'config-rights' => array( 'GuardNgin_Rights', 'finish' ),
		'file-rights'   => array( 'GuardNgin_Rights', 'finish' ),
		// lane calm.
		'copies-close'   => array( 'GuardNgin_Aios_Copies', 'finish' ),
		'rocket-cdn-off' => array( 'GuardNgin_Rocket_Look', 'cdn_finish' ),
		'gallery-defer'  => array( 'GuardNgin_Rocket_Look', 'gallery_finish' ),
		'suspect'        => array( 'GuardNgin_Suspect', 'finish' ), // lane 170
		// lane quiet
		'https-files'   => array( 'GuardNgin_Output_Fix', 'finish' ),
		'still-start'   => array( 'GuardNgin_Output_Fix', 'finish' ),
		'videos-later'  => array( 'GuardNgin_Output_Fix', 'finish' ),
		// lane zoom.
		'access-help'   => array( 'GuardNgin_Output_Fix', 'finish' ),
		'robot-off'     => array( 'GuardNgin_Output_Fix', 'finish' ),
		// lane redirect.
		'redirect-found' => array( 'GuardNgin_Redirect_Care', 'finish_found' ),
		'redirect-tidy'  => array( 'GuardNgin_Redirect_Care', 'finish_tidy' ),
		'redirect-move'  => array( 'GuardNgin_Redirect_Move', 'finish' ),
		// lane memory
		'more-memory'    => array( 'GuardNgin_Memory', 'finish' ),
		// lane names
		'editor-off'     => array( 'GuardNgin_Editor_Off', 'finish' ),
		'public-name'    => array( 'GuardNgin_Names', 'finish' ),
		'comments-close' => array( 'GuardNgin_Comments_Close', 'finish' ), // lane less-notices
		// lane lost
		'image-use'      => array( 'GuardNgin_Found_Image', 'finish' ),
		'raise-values'   => array( 'GuardNgin_Values', 'finish' ), // lane values
		'weekly-backup'  => array( 'GuardNgin_Goes_Backup', 'finish' ), // lane 156
		'update-page'    => array( 'GuardNgin_Maintenance', 'finish' ), // lane maintenance
		// lane rocket-own
		'rocket-combine' => array( 'GuardNgin_Rocket_Own', 'finish' ),
		'rocket-sizes'   => array( 'GuardNgin_Rocket_Own', 'finish' ),
		'rocket-phones'  => array( 'GuardNgin_Rocket_Own', 'finish' ),
		'copyright-year' => array( 'GuardNgin_Year', 'finish' ), // lane copyright-year
	);

	/** What a person has to look at when also the later test stops every time. %s = folders or tables of this line. */
	const LOOK = array(
		'aios-keys'     => 'the setting of All-In-One Security: WP Security > User Security > Salt',
		'visitor-files' => 'the file .htaccess in these folders: %s',
		'innodb'        => 'the type of these tables in the database: %s',
		'config-rights' => 'the rights of the file wp-config.php',
		'file-rights'   => 'the rights of the files and folders of WordPress',
		// lane calm.
		'copies-close'   => 'the file .htaccess in these folders of wp-content: aiowps_backups, uploads/aios',
		'rocket-cdn-off' => 'the CDN in WP Rocket: Settings > WP Rocket > CDN',
		'gallery-defer'  => 'the box "Load JavaScript deferred" in the editor of the pages with a gallery',
		'suspect'        => 'GuardNgin > Emergency: it says what is off', // lane 170
		// lane quiet
		'https-files'   => 'a page with images',
		'still-start'   => 'the first part of the home page',
		'videos-later'  => 'a page with a video',
		// lane zoom.
		'access-help'   => 'the home page on a phone',
		'robot-off'     => 'a page with a form',
		// lane redirect.
		'redirect-found' => 'the list in GuardNgin > Redirects',
		'redirect-tidy'  => 'the list in GuardNgin > Redirects',
		'redirect-move'  => 'the plugin Redirection: it has to be on, or the redirects have to be in GuardNgin > Redirects',
		// lane memory
		'more-memory'    => 'the file guardngin-memory.php in wp-content/mu-plugins, and the lines of GuardNgin in the file .user.ini',
		// lane names
		'editor-off'     => 'Plugins > Plugin File Editor: is it there?',
		'public-name'    => 'the names under Users',
		'comments-close' => 'the setting "Discussion" of old posts', // lane less-notices
		// lane lost
		'image-use'      => 'the image in the media library, and the page that shows it',
		'raise-values'   => 'the lines of GuardNgin in the file .user.ini', // lane values
		'weekly-backup'  => 'the schedule in UpdraftPlus > Settings', // lane 156
		'update-page'    => 'the file maintenance.php in wp-content', // lane maintenance
		// lane rocket-own
		'rocket-combine' => 'Settings > WP Rocket > File Optimization > Combine CSS files',
		'rocket-sizes'   => 'Settings > WP Rocket > Media > Add missing image dimensions',
		'rocket-phones'  => 'Settings > WP Rocket > File Optimization > Optimize CSS delivery',
		'copyright-year' => 'the copyright line at the end of the home page', // lane copyright-year
	);

	/** Option: points that GuardNgin does by itself and that were still there at the end of a round. Id of the point => so many rounds. */
	const ROUNDS = 'guardngin_fix_rounds'; // lane pictures-late

	/** After so many of them nobody reads "in the next round" any more: our team looks at it. GuardNgin still tries it. */
	const PATIENCE = 2;

	/** When one of these does not work, a stranger can read or change something, or an enquiry gets lost. So its point stays a thing to do. */
	const DOORS = array( 'vault-install', 'visitor-files', 'copies-close', 'config-rights', 'file-rights', 'default-role', 'uploads-no-php', 'https-address', 'end-old-logins' );

	/** End of the message when a test in several requests did not come to its end, and the server is not to blame for that. */
	const AGAIN = 'Everything is as before, and GuardNgin tries it again by itself in some days.';

	/** Start of the message then. */
	const KILLED = 'PHP stopped during this fix, so GuardNgin tested it again later. ';
	const LATE   = 'The test of this was interrupted, so GuardNgin tested it again later. '; // lane slow

	/**
	 * When the later test ends so many times with an error, or because PHP was killed, the old value comes back without one.
	 * When that ends so too, as many times, the line is closed and a person reads it.
	 */
	const TRIES = 3;

	/** The line of the fix that runs now. @var array|null */
	private static $line = null;

	/** lane kill: the option OFF from before an Undo. Null = it has not begun. @var array|null */
	private static $before = null;

	/** What a point says about an automatic fix => the same when it only runs after a click. */
	const PROMISES = array(
		' It does this by itself in the next night.' => ' It does not do this by itself now, a click does it.',
		'GuardNgin changes this tonight'             => 'The button changes this',
		'GuardNgin adds a rule in the file .htaccess at night' => 'The button adds a rule in the file .htaccess',
		// lane memory
		'GuardNgin raises it by itself and tests the website.' => 'Ask the hosting company to raise memory_limit to 256M, for the PHP version the website uses. Many hosting panels have a page for this.',
		// lane values
		'GuardNgin raises them by itself and tests the website.' => 'The button raises them and tests the website.',
		// lane rocket-own
		'GuardNgin switches it off, and looks at the pages before and after.' => 'The button switches it off, and looks at the pages before and after.',
		'GuardNgin switches it on when no image can change its shape by that, and looks at the pages before and after.' => 'The button switches it on when no image can change its shape by that, and looks at the pages before and after.',
	);

	/** lane 155: a line says this from its start, until the fix is at its end. */
	const DIED = 'PHP stopped during this fix.';

	/** Fixes that change another .htaccess, or test the website in steps. Their point is looked at again also when they did not work: then it says why. */
	const FILES = array( 'hide-php', 'hsts', 'hsts-end', 'close-includes', 'https-address', 'force-https', 'known-files', /* lane log */ 'close-logs', 'old-php-ini' );

	/** Two steps of one thing, only by the timer: the first one ends every login, also the one of a person who checks now. */
	const HTTPS = array( 'https-address', 'force-https' );

	/**
	 * lane copyright-year: these change words that visitors read. Ignore on their point stops them, and right after an update the timer waits for
	 * the night. Fix => point.
	 */
	const TEXTS = array( 'copyright-year' => 'content-year' );

	/**
	 * Does the last fix wait for a request of its own? Then this one ends here, see apply().
	 *
	 * @var bool
	 */
	public static $fresh = false;

	/**
	 * All fixes. auto = always runs by itself, undo = the old value can come back, retry = tried again after some days when PHP
	 * was killed, because everything is as before then. night = tried again every night for a week in that case, see until().
	 *
	 * careful = people notice it, and this is the question before the button. By itself such a fix runs only in the round
	 * of the timer, at night, not for a point that a person ignores, and never a second time.
	 *
	 * @return array
	 */
	public static function all() {
		// lane standard: its actions are in GuardNgin_Standard.
		return GuardNgin_Standard::fixes() + array(
			'expired-transients' => array( 'title' => 'Delete expired temporary data', 'auto' => true, 'undo' => false ),
			'rocket-bloat'       => array( 'title' => 'Clear the page cache and the theme CSS files together', 'auto' => true, 'undo' => false ),
			// Runs from GuardNgin_Schedule::new_keys(), not for a point.
			'cache-keys'         => array( 'title' => 'Clear the page cache after a change of the login keys', 'auto' => true, 'undo' => false ),
			'default-role'       => array( 'title' => 'New users start with the lowest role', 'auto' => true, 'undo' => true ),
			'empty-temp-files'   => array( 'title' => 'Delete empty leftover files', 'auto' => true, 'undo' => false ),
			'known-files'        => array( 'title' => 'Delete files that PHP and OpenSSL left in the folders of WordPress', 'auto' => true, 'undo' => true ),
			'close-logs'         => array( 'title' => 'Close the logs of PHP errors for visitors', 'auto' => true, 'undo' => true ), // lane log
			'old-php-ini'        => array( 'title' => 'Delete an old settings file of PHP that opens closed functions', 'auto' => true, 'undo' => true ), // lane log
			'visitor-files'      => array( 'title' => 'Close the folders with files of visitors', 'auto' => true, 'undo' => true ),
			'old-downloads'      => array( 'title' => 'Delete old downloads in the home folder', 'auto' => true, 'undo' => false ),
			'innodb'             => array( 'title' => 'Change old MyISAM tables to InnoDB', 'auto' => true, 'undo' => true ),
			'https-address'      => array( 'title' => 'The addresses of the website start with https', 'auto' => true, 'undo' => true ),
			'rocket-lists'       => array( 'title' => 'Let WP Rocket make its lists with old addresses new', 'auto' => true, 'undo' => false ),
			'force-https'        => array( 'title' => 'Every visit with http leads to https', 'auto' => true, 'undo' => true ),
			'hide-php'           => array( 'title' => 'Do not show the version of PHP', 'auto' => true, 'undo' => true ),
			'hsts'               => array( 'title' => 'Browsers open the website only with https (HSTS)', 'auto' => true, 'undo' => true ),
			'hsts-end'           => array( 'title' => 'Take the line for HSTS out', 'auto' => true, 'undo' => false ),
			'close-includes'     => array( 'title' => 'Close the PHP files of WordPress for direct visits', 'auto' => true, 'undo' => true ),
			'end-old-logins'     => array( 'title' => 'End old logins of administrators', 'auto' => true, 'undo' => false ),
			'webp-rule'          => array( 'title' => 'Send the WebP copies to browsers that can read them', 'auto' => true, 'undo' => true ),
			'webp-out'           => array( 'title' => 'Take the rule for WebP copies out again', 'auto' => false, 'undo' => false ),
			'comments-close'     => array( 'title' => 'Close comments under old posts, pages and files', 'auto' => false, 'undo' => true ), // lane less-notices
			'comments-off'       => array( 'title' => 'Turn off comments and pingbacks for new posts', 'auto' => true, 'undo' => true ),
			'resmushit-off'      => array( 'title' => 'Switch reSmush.it off', 'auto' => false, 'undo' => false ),
			'registration-off'   => array( 'title' => 'Turn off open registration', 'auto' => false, 'undo' => true ),
			'uploads-no-php'     => array( 'title' => 'Refuse PHP files in uploads', 'auto' => true, 'undo' => true ),
			'uploads-https'      => array( 'title' => 'Files in uploads lead from http to https too', 'auto' => true, 'undo' => true ),
			'cache-no-php'       => array( 'title' => 'Refuse PHP files in the cache folders', 'auto' => true, 'undo' => true, 'retry' => true ),
			'aios-keys'          => array( 'title' => 'Stop All-In-One Security from changing the login keys', 'auto' => true, 'undo' => true, 'careful' => 'Everybody who is logged in has to log in again after this, you too. Go on?' ),
			'config-rights'      => array( 'title' => 'Set stricter rights for wp-config.php', 'auto' => true, 'undo' => true, 'retry' => true ),
			'file-rights'        => array( 'title' => 'Stop others on the server from changing files', 'auto' => true, 'undo' => true, 'retry' => true ),
			'vault-install'      => array( 'title' => 'Install Form Vault, which keeps a copy of every enquiry', 'auto' => true, 'undo' => true, 'night' => true ),
			'vault-leave'        => array( 'title' => 'Leave Form Vault off', 'auto' => false, 'undo' => true ), // lane back.
			// lane sells: the two answers to one question. The page asks once more with the title as a question.
			'sells-yes'          => array( 'title' => 'People can buy on this website', 'auto' => false, 'undo' => true ),
			'sells-no'           => array( 'title' => 'This website only shows products', 'auto' => false, 'undo' => true ),
			'vault-import'       => array( 'title' => 'Move the old enquiries into Form Vault', 'auto' => false, 'undo' => true ),
			'vault-told'         => array( 'title' => 'You have these enquiries now', 'auto' => false, 'undo' => true ),
			'vault-partly-told'  => array( 'title' => 'Somebody looked at the enquiries of which one email failed', 'auto' => false, 'undo' => true ),
			'vault-past-told'    => array( 'title' => 'You have the old enquiries now', 'auto' => false, 'undo' => true ),
			'mailbox-space'      => array( 'title' => 'There is space in the mailbox again', 'auto' => false, 'undo' => true ), // lane 155
			'email-inbox'        => array( 'title' => 'It arrived in the Inbox', 'auto' => false, 'undo' => true ),
			'email-spam'         => array( 'title' => 'It landed in Spam', 'auto' => false, 'undo' => true ),
			'email-nothing'      => array( 'title' => 'Nothing arrived', 'auto' => false, 'undo' => true ),
			// lane cache.
			'backup-new'         => array( 'title' => 'Let UpdraftPlus make a new backup', 'auto' => true, 'undo' => false, 'retry' => true ),
			'cache-swap'         => array( 'title' => 'Put WP Rocket in the place of the other cache plugin', 'auto' => true, 'undo' => true, 'careful' => 'GuardNgin changes the cache plugin in small steps, tests the website after each one, and goes back when something is not right. This takes some minutes. Go on?' ),
			'cache-swap-on'      => array( 'title' => 'Switch WP Rocket on again', 'auto' => true, 'undo' => false, 'careful' => 'GuardNgin switches WP Rocket on in small steps, tests the website after each one, and goes back when something is not right. This takes some minutes. Go on?' ), // lane back.
			'cache-swap-shop'    => array( 'title' => 'Put WP Rocket in the place of the other cache plugin, without an object cache', 'auto' => false, 'undo' => true, 'careful' => 'This shop has an object cache that belongs to the old cache plugin: it goes and comes together with it. Without it the shop can be slower for customers and in wp-admin. Go on?' ),
			// lane security-switch.
			'security-swap'      => array( 'title' => 'Put All-In-One Security in the place of the other security plugin', 'auto' => true, 'undo' => true ),
			'security-swap-yes'  => array( 'title' => 'Put All-In-One Security in the place of the other security plugin, after a question', 'auto' => false, 'undo' => true ),
			'rocket-looked'      => array( 'title' => 'Somebody looked at the website with the new settings of WP Rocket', 'auto' => false, 'undo' => false ),
			// end of lane cache.
			// lane calm.
			'copies-close'       => array( 'title' => 'Close the folder with the copies of All-In-One Security', 'auto' => true, 'undo' => true, 'retry' => true ),
			'rocket-cdn-off'     => array( 'title' => 'Switch RocketCDN off, which WP Rocket had switched on by itself', 'auto' => true, 'undo' => true, 'retry' => true ),
			'gallery-defer'      => array( 'title' => 'Pages with a gallery of Divi load their scripts at once', 'auto' => true, 'undo' => true, 'retry' => true ),
			'suspect'            => array( 'title' => 'Everybody logged out, registration and application passwords off', 'auto' => false, 'undo' => true ), // lane 170
			// lane quiet
			'https-files'        => array( 'title' => 'Load the files of this website over https', 'auto' => true, 'undo' => true, 'retry' => true ),
			'still-start'        => array( 'title' => 'Show the first part of the home page at once, without its animation', 'auto' => false, 'undo' => true, 'careful' => 'The first part of the home page appears at once then, without fading or sliding in. The page itself is not changed, and you can take it back with Undo.' ),
			'videos-later'       => array( 'title' => 'Load videos when somebody plays them', 'auto' => false, 'undo' => true, 'careful' => 'A video without a cover image shows an empty box until somebody plays it. The pages themselves are not changed, and you can take it back with Undo.' ),
			// lane zoom.
			'access-help'        => array( 'title' => 'Help people who need larger letters or a screen reader', 'auto' => true, 'undo' => true, 'retry' => true ),
			'robot-off'          => array( 'title' => 'Stop the spam check of Google that no form uses', 'auto' => true, 'undo' => true, 'retry' => true ),
			'search-on'          => array( 'title' => 'Let Google show this website', 'auto' => false, 'undo' => true, 'careful' => 'Is the website ready for visitors? After this Google may show it. You can take it back with Undo, but Google can need days to forget a page.' ),
			'privacy-page'       => array( 'title' => 'Choose the privacy policy page in the settings', 'auto' => true, 'undo' => true ),
			// Has its own buttons and functions: know(), know_all().
			'known-admin'        => array( 'title' => 'Administrator confirmed as known', 'auto' => false, 'undo' => true ),
			// lane redirect. The check of the list runs the first two by itself. They are not "auto": Undo takes these redirects back and
			// does not switch the whole thing off.
			'redirect-found'     => array( 'title' => 'Old addresses lead to the page with the same name', 'auto' => false, 'undo' => true ),
			'redirect-tidy'      => array( 'title' => 'Put the list of redirects in order', 'auto' => false, 'undo' => true ),
			'redirect-okay'      => array( 'title' => 'These redirects to another website are right', 'auto' => false, 'undo' => true ), // lane 155
			'redirect-move'      => array( 'title' => 'Take the redirects over from the plugin Redirection', 'auto' => false, 'undo' => true, 'careful' => 'Redirection is switched on again, and the redirects that came from it go out of GuardNgin. Go on?' ),
			// lane backup. The question before it is in its point.
			'backup-old-files'   => array( 'title' => 'Delete old backup files that UpdraftPlus does not list any more', 'auto' => false, 'undo' => false ),
			// lane memory
			'more-memory'        => array( 'title' => 'Give pages for visitors 256 MB of memory', 'auto' => true, 'undo' => true, 'night' => true ),
			// lane names
			'editor-off'         => array( 'title' => 'Turn off the editor for plugin and design files in WordPress', 'auto' => true, 'undo' => true, 'retry' => true ),
			'public-name'        => array( 'title' => 'The public name does not show the login name', 'auto' => true, 'undo' => true, 'retry' => true ),
			// lane lost
			'image-use'          => array( 'title' => 'Use an image that fits for one that is missing', 'auto' => false, 'undo' => true ),
			// lane values
			'raise-values'       => array( 'title' => 'Raise PHP values that are too low', 'auto' => true, 'undo' => true, 'retry' => true ),
			'sender-own'         => array( 'title' => 'Send the emails as the own domain of the website', 'auto' => true, 'undo' => true ), // lane sender
			// lane 156: what must be there before something goes by itself.
			'weekly-backup'      => array( 'title' => 'UpdraftPlus makes a backup every two weeks', 'auto' => true, 'undo' => true, 'retry' => true ),
			// lane maintenance
			'update-page'        => array( 'title' => 'Put your own page there for the minutes of an update', 'auto' => true, 'undo' => true, 'retry' => true ),
			// lane rocket-own
			'rocket-combine'     => array( 'title' => 'Stop WP Rocket from putting all CSS files into one', 'auto' => true, 'undo' => true, 'retry' => true ),
			'rocket-sizes'       => array( 'title' => 'Let WP Rocket add the missing sizes of images', 'auto' => true, 'undo' => true, 'retry' => true ),
			'rocket-phones'      => array( 'title' => 'Load the design of a page at once, not after it', 'auto' => false, 'undo' => true ),
			// lane copyright-year
			'copyright-year'     => array( 'title' => 'Write the present year in the copyright line', 'auto' => true, 'undo' => true, 'retry' => true ),
			// lane clean: one for each removed plugin that GuardNgin knows, and ManageWP. lane 156: and what goes by itself.
		) + GuardNgin_Clean_List::fixes();
	}

	/**
	 * The question before the button of a careful fix, and before its Undo.
	 *
	 * @param string $id Fix.
	 * @return string Empty = it is not a careful one.
	 */
	public static function question( $id ) {
		$all = self::all();
		return isset( $all[ $id ]['careful'] ) ? $all[ $id ]['careful'] : '';
	}

	/**
	 * Do the next automatic fix that is needed and not tried yet in this round. Also for a point that a person ignores:
	 * that hides the point, it does not switch the fix off. Only a careful one stays away then, and one that changes words (TEXTS).
	 *
	 * The check of one card is a round of its own: a fix is tried once after each check of its point, and the next night
	 * does not count it.
	 *
	 * A change that needs several requests comes first until it ends: nothing else happens on the website in the meantime.
	 *
	 * @param string $card Only what this module needs, after a person checked it alone.
	 * @return array|null Parts to check again ("module:step"), null when nothing is left.
	 */
	public static function next( $card = '' ) {
		self::$fresh = false;
		$all   = self::all();
		$tried = array_column( $card ? array() : wp_list_filter( self::since(), array( 'room' => true ), 'NOT' ), 'fix' ); // lane memory: see more_room().
		$going = GuardNgin_Steps::going();
		if ( ( $going && ! self::is_mine( $going ) ) || GuardNgin_Standard::at_work() ) {
			return null; // The timer goes on with it. GuardNgin_Runner::work() waits for the ones of lanes standard and cache.
		}
		GuardNgin_Breaks::look(); // lane 155
		$todo  = array();
		$ids   = array();
		$id    = $going;
		// Also without a card a person can have started this.
		$night   = GuardNgin_Runner::$timed && GuardNgin_Schedule::is_quiet();
		$ignored = GuardNgin_Runner::ignored();
		// The round after an update of GuardNgin comes at any time.
		$day = GuardNgin_Schedule::is_extra(); // lane 156
		foreach ( GuardNgin_Runner::results() as $module => $r ) {
			foreach ( $r['items'] as $i ) {
				// The point of the one that goes on has no button now, see judge().
				$on = $going && isset( $i['goes'] ) && $going === $i['goes'];
				if ( $on ) {
					$i['fix'] = $going;
				}
				if ( ! $on && ( 'fix' !== $i['status'] || empty( $all[ $i['fix'] ]['auto'] ) || in_array( $i['fix'], $tried, true ) || ! self::is_mine( $i['fix'] ) ) ) {
					continue;
				}
				if ( self::is_long( $i['fix'] ) && '' !== GuardNgin_Standard::others_work() ) { // join 160
					continue; // The next night does it.
				}
				if ( self::rests( $i['fix'] ) ) { // join 1.7.0
					continue;
				}
				if ( self::question( $i['fix'] ) && ( ! $night || in_array( $i['id'], $ignored, true ) ) ) {
					continue;
				}
				if ( in_array( $i['fix'], array( GuardNgin_Security_Swap::FIX, GuardNgin_Cache_Swap::FIX ), true ) && ( ! GuardNgin_Schedule::is_night() || in_array( $i['id'], $ignored, true ) ) ) {
					continue; // lane security-switch: many tests of the website, and somebody who ignores it wants the other plugin. lane cache-only: the same.
				}
				if ( in_array( $i['fix'], array( GuardNgin_Security_Swap::FIX, GuardNgin_Cache_Swap::FIX ), true ) && self::has_update() ) {
					continue; // lane https-only: another night does it.
				}
				if ( ! $on && isset( self::TEXTS[ $i['fix'] ] ) && ( in_array( $i['id'], $ignored, true ) || ( $day && GuardNgin_Runner::$timed ) ) ) {
					continue;
				}
				$wait = $card ? null : self::soon( $i['fix'] );
				if ( $wait && $wait['until'] > time() ) {
					continue; // Tried in this night already.
				}
				if ( ! $on && GuardNgin_Stops::out( 'fix:' . $i['fix'] ) ) {
					continue; // lane round-dies: PHP stopped in it again and again.
				}
				if ( ! $on && $day && in_array( $i['fix'], self::HTTPS, true ) ) {
					continue; // Everybody must log in once more. The next night does it.
				}
				if ( ! $on && GuardNgin_Breaks::is_for_night( $i['fix'] ) ) {
					continue; // lane 155: perhaps the server refuses it, and then visitors get an error while it is tested.
				}
				$todo[ $i['fix'] ][] = $module . ( empty( $i['step'] ) ? '' : ':' . $i['step'] );
				if ( ! $card || ( $card === $module && ! self::tried_after( $i['fix'], isset( $i['time'] ) ? $i['time'] : $r['time'] ) ) ) {
					$ids[] = $i['fix'];
				}
			}
		}
		// lane 155: what gives the website more memory first, and nothing that tests it while it breaks off by itself.
		GuardNgin_Breaks::$asked = false;
		// One that works over several requests comes last: until its end no other one can begin.
		$long = array_filter( $ids, array( __CLASS__, 'is_long' ) );
		$ids  = array_merge( array_diff( $ids, $long ), $long );
		$id   = $id ? $id : GuardNgin_Breaks::choose( $ids, (bool) array_filter( GuardNgin_Breaks::FIRST, array( __CLASS__, 'is_open' ) ) );
		if ( $id && GuardNgin_Breaks::$asked && GuardNgin_Job::left() < GuardNgin_Job::HARD ) {
			self::$fresh = true;
			return array(); // The next request knows the answer, and has all its time for the fix.
		}
		if ( ! $id ) {
			in_array( $card, array( '', 'backup' ), true ) && self::old_backups();
			// The saved pages go now, one time for all repairs of this round. The checks that follow see the new ones.
			if ( GuardNgin_Stops::out( 'pages' ) ) {
				return null; // lane round-dies: the timer of GuardNgin_Once does it.
			}
			GuardNgin_Stops::at( 'pages' );
			if ( GuardNgin_Once::end() ) {
				return null;
			}
			self::$fresh = true;
			return array();
		}
		if ( isset( $todo[ $id ] ) && in_array( $id, GuardNgin_Breaks::FIRST, true ) ) {
			$todo[ $id ][] = 'errors:logs'; // lane slow: what the full memory stopped before is over.
		}
		if ( 'webp-rule' === $id && ! in_array( 'pictures', $todo[ $id ], true ) ) {
			// Only now it is known that browsers get the copies: then this step says how far the old pictures are.
			$todo[ $id ][] = 'pictures:progress';
		}
		// A rule that this server does not follow changes the point too: then it says whom to ask.
		GuardNgin_Stops::at( 'fix:' . $id ); // lane round-dies: when PHP stops in it, the next request knows that it was this one.
		GuardNgin_Once::$round = true; // lane 155
		try {
			$r = self::apply( $id, 'automatic', $card );
		} finally {
			GuardNgin_Once::$round = false;
		}
		GuardNgin_Stops::at( 'repairs' );
		if ( ! empty( $r['half'] ) || self::$fresh ) {
			return array();
		}
		return ( $r['ok'] || isset( self::RULES[ $id ] ) || in_array( $id, self::FILES, true ) ) && isset( $todo[ $id ] ) ? $todo[ $id ] : array();
	}

	/**
	 * lane backup-standard: old backup files go by themselves, and there is no point about them. First the line of a try that PHP did not live
	 * to the end gets its real end.
	 */
	private static function old_backups() {
		GuardNgin_Runner::load( 'backup' );
		$id  = GuardNgin_Backup_Old::ID;
		$was = GuardNgin_Backup_Old::plan();
		if ( ! $was && ! GuardNgin_Backup_Old::waits() || GuardNgin_Stops::out( 'fix:' . $id ) || GuardNgin_Runner::readonly() || GuardNgin_Lock::other() ) {
			return;
		}
		GuardNgin_Stops::at( 'fix:' . $id );
		if ( $was && ! GuardNgin_Events::has( 'fix', $id, self::all()[ $id ]['title'], $was['time'] ) ) {
			$r = GuardNgin_Events::own( array( 'GuardNgin_Backup_Old', 'delete' ), 'fix ' . $id );
			empty( $r['ok'] ) || self::finish( $id, true, $r['message'] );
		} elseif ( ! $was ) {
			self::apply( $id, 'automatic' );
		}
		GuardNgin_Backup_Old::plan() && GuardNgin_Backup_Old::done();
		GuardNgin_Stops::at( 'repairs' );
	}

	/**
	 * Did an automatic fix run after this check?
	 *
	 * @param string $id   Fix.
	 * @param int    $time Time of the check.
	 * @return bool
	 */
	private static function tried_after( $id, $time ) {
		foreach ( self::log() as $l ) {
			if ( $l['fix'] === $id && 'automatic' === $l['by'] && $l['time'] >= $time ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What happened by itself after the check of this card, for the card.
	 *
	 * @param string $card Module.
	 * @param int    $time Time of its result: it was checked once more after the fix.
	 * @return array Messages.
	 */
	public static function done_for( $card, $time ) {
		$out = array();
		foreach ( self::log() as $l ) {
			if ( isset( $l['card'] ) && $l['card'] === $card && $l['ok'] && ! $l['undone'] && empty( $l['quiet'] ) && $l['time'] > $time - 10 * MINUTE_IN_SECONDS ) {
				$out[] = $l['message'];
			}
		}
		return $out;
	}

	/**
	 * The last try of an automatic fix, when it did not work and is tried again: then a person can do it too.
	 *
	 * @param string $id Fix.
	 * @return array|null Line of the log. Null also when it is tried again every night: that is no work for a person yet.
	 */
	public static function failed( $id ) {
		if ( self::soon( $id ) || GuardNgin_Breaks::waits( $id ) || GuardNgin_Breaks::is_for_night( $id ) /* lane 155 */ ) {
			return null;
		}
		$last = null;
		foreach ( self::log() as $l ) {
			$last = $l['fix'] === $id ? $l : $last;
		}
		return $last && 'automatic' === $last['by'] && ! $last['ok'] ? $last : null;
	}

	/**
	 * A point whose automatic fix does not run here any more: a person must look, and reads why.
	 *
	 * A result can be older than this version, or than the Undo of a rule: a point with a question for a person, and a rule
	 * that a person took out, never run by themselves.
	 *
	 * @param array $i    Item.
	 * @param int   $time When this was checked, 0 = now.
	 * @return array
	 */
	public static function judge( $i, $time = 0 ) {
		if ( $i['fix'] && ( self::is_open( $i['fix'] ) || GuardNgin_Steps::going() === $i['fix'] ) ) {
			// goes: next() still needs the name, but there is no button for it now.
			return array_merge( $i, array( 'status' => 'info', 'goes' => $i['fix'], 'fix' => '', 'detail' => trim( 'GuardNgin is still testing this. ' . $i['detail'] ) ) );
		}
		if ( in_array( $i['status'], array( 'ok', 'info' ), true ) && ! strpos( ' ' . $i['detail'], 'GuardNgin tests it' ) && GuardNgin_Solved::tests( $i['id'] ) ) { // lane solved: the check finds it good, but the test of the change is not over.
			return array_merge( $i, array( 'status' => 'info', 'detail' => trim( 'GuardNgin is still testing this. ' . $i['detail'] ) ) );
		}
		$auto = 'fix' === $i['status'] && ! empty( self::all()[ $i['fix'] ]['auto'] ); // Asked once: the list looks for the folder of each plugin.
		if ( $auto && ( ! empty( $i['confirm'] ) || ( isset( self::RULES[ $i['fix'] ] ) && 'undone' === GuardNgin_Rules::why_not( self::RULES[ $i['fix'] ] ) ) ) ) {
			$i['status'] = 'ask';
		}
		$soon = 'fix' === $i['status'] && empty( $i['now'] ) ? self::soon( $i['fix'] ) : null; // lane memory: what cannot wait is not quiet for a week.
		if ( $soon ) {
			$i['detail'] = 'GuardNgin tried this on ' . wp_date( 'Y-m-d', $soon['time'] ) . ', and it did not work: ' . $soon['message'] . ' It tries again every night. ' . $i['detail'];
			return $i;
		}
		$off = 'fix' === $i['status'] ? self::off( $i['fix'] ) : null;
		// lane round-dies: it does not come now, and nobody may read that GuardNgin is on it.
		$stop = 'fix' === $i['status'] && $auto && ! $off ? GuardNgin_Stops::why( $i['fix'] ) : '';
		if ( '' !== $stop ) {
			$i = array_merge( $i, array( 'held' => true, 'rests' => true, 'detail' => trim( $stop . ' ' . $i['detail'] ) ) );
		}
		// lane 155: the website breaks off by itself, so nobody can say now if this works. Or it waits for the night after the update.
		if ( 'fix' === $i['status'] && ! $off && $auto ) {
			$night = GuardNgin_Breaks::is_for_night( $i['fix'] );
			if ( $night || GuardNgin_Breaks::waits( $i['fix'] ) ) {
				return array_merge( $i, array( 'held' => true, 'at_night' => $night, 'detail' => trim( GuardNgin_Breaks::say( $i['fix'] ) . ' ' . $i['detail'] ) ) );
			}
		}
		if ( 'fix' === $i['status'] && ( ! $off || self::comes_back( $off ) ) && $auto && self::rounds( $i['id'] ) >= self::PATIENCE ) {
			$i['late'] = true;
			if ( ! in_array( $i['fix'], self::DOORS, true ) ) {
				$i['who'] = 'team';
			}
			if ( ! $off ) {
				$last        = self::failed( $i['fix'] );
				$i['detail'] = trim( 'GuardNgin wanted to do this by itself, but after ' . self::rounds( $i['id'] ) . ' rounds it is still not done. ' . ( $last ? 'The last try was on ' . wp_date( 'Y-m-d', $last['time'] ) . ': ' . rtrim( $last['message'], '. ' ) . '. ' : '' ) . strtr( $i['detail'], self::PROMISES ) );
			}
		}
		if ( $off ) {
			$day = wp_date( 'Y-m-d', $off['time'] );
			if ( 'done' === $off['why'] && $time && $time <= $off['time'] ) {
				// What this point says is from before the fix.
				return array_merge( $i, array( 'status' => 'info', 'fix' => '', 'detail' => 'GuardNgin did this on ' . $day . '. The next check looks at it again. Before that: ' . $i['detail'] ) );
			}
			$i['status'] = 'ask';
			$say         = array(
				'undone' => 'Somebody took this fix back on ' . $day . ', so GuardNgin does not do it again by itself.',
				'done'   => 'GuardNgin did this on ' . $day . ', and somebody changed it back. So GuardNgin does not do it again by itself.',
				'failed' => 'GuardNgin tried to fix this on ' . $day . '. It did not work: ' . $off['message'],
			);
			// The check was before that, and promised it.
			$i['detail'] = trim( $say[ $off['why'] ] . ' ' . strtr( $i['detail'], self::PROMISES ) );
		}
		return $i;
	}

	/**
	 * Did this fix fail, and is it tried again in some days? Not one that a person took back, or that only a person starts now.
	 *
	 * @param array $off See off().
	 * @return bool
	 */
	private static function comes_back( $off ) {
		return 'failed' === $off['why'] && $off['until'];
	}

	/**
	 * How many rounds ended with this point, although GuardNgin does it by itself?
	 *
	 * @param string $id Point.
	 * @return int
	 */
	private static function rounds( $id ) {
		$all = get_option( self::ROUNDS, array() );
		return is_array( $all ) && isset( $all[ $id ] ) ? (int) $all[ $id ] : 0;
	}

	/**
	 * A round of the timer is at its end: which points are still there that GuardNgin does by itself? A point that is gone
	 * begins at 0 again. One that is tried every night for a week says so itself, and that has an end.
	 */
	public static function count_round() {
		// Right after an update a round comes at any time. What people notice waits for the night, so this round says nothing about it.
		$day     = GuardNgin_Schedule::is_extra(); // lane 156
		$ignored = GuardNgin_Runner::ignored();
		$was     = get_option( self::ROUNDS, array() );
		$was     = is_array( $was ) ? $was : array();
		$now     = array();
		foreach ( GuardNgin_Runner::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				if ( ! $i['fix'] || empty( self::all()[ $i['fix'] ]['auto'] ) || in_array( $i['id'], $ignored, true ) || self::soon( $i['fix'] ) || GuardNgin_Breaks::waits( $i['fix'] ) /* lane 155 */ ) {
					continue;
				}
				$off = self::off( $i['fix'] );
				if ( 'fix' !== $i['status'] && ! ( 'ask' === $i['status'] && $off && self::comes_back( $off ) ) ) {
					continue;
				}
				$n = isset( $was[ $i['id'] ] ) ? (int) $was[ $i['id'] ] : 0;
				$n = $day && ( self::question( $i['fix'] ) || in_array( $i['fix'], self::HTTPS, true ) ) || GuardNgin_Breaks::is_for_night( $i['fix'] ) /* lane 155 */ ? $n : $n + 1;
				$n && $now[ $i['id'] ] = $n;
			}
		}
		$now !== $was && update_option( self::ROUNDS, $now, false );
	}

	/**
	 * Who started the fix that is running?
	 *
	 * @return string automatic, a user name, or command line.
	 */
	public static function by() {
		return self::$line ? self::$line['by'] : 'automatic';
	}

	/**
	 * Why does this automatic fix not run here?
	 *
	 * The rules in uploads/.htaccess are here only when PHP was killed in an Undo: GuardNgin_Rules remembers that itself, and the point says it.
	 *
	 * @param string $id Fix.
	 * @return array|null why (undone, failed, done = a careful one that worked), time, message. Null = it runs.
	 */
	public static function off( $id ) {
		$off = self::waits( $id );
		return $off && ( ! $off['until'] || $off['until'] > time() ) ? $off : null;
	}

	/**
	 * What is remembered of a fix that does not run here. Until 1.4.0 one that is tried every night now waited for six days,
	 * and a person was asked at once: such a note has no "first", and its week begins with that try.
	 *
	 * @param string $id Fix.
	 * @return array|null
	 */
	private static function waits( $id ) {
		$all = get_option( self::OFF, array() );
		$off = is_array( $all ) && isset( $all[ $id ] ) ? $all[ $id ] : null;
		$off = $off && 'undone' === $off['why'] && GuardNgin_Standard::is_firm( $id ) ? null : $off; // lane backup-standard: taken back before 1.7.3.
		if ( $off && ! isset( $off['first'] ) && $off['until'] && ! empty( self::all()[ $id ]['night'] ) ) {
			$off['first'] = $off['time'];
			$off['until'] = min( $off['until'], $off['time'] + 6 * HOUR_IN_SECONDS );
		}
		return $off;
	}

	/**
	 * Is this one of the fixes that are tried again every night, and is its week not over?
	 *
	 * @param string $id Fix.
	 * @return array|null why, time, message, until, first = time of the first try that did not work.
	 */
	public static function soon( $id ) {
		$off = self::waits( $id );
		return $off && ! empty( $off['first'] ) && $off['until'] && $off['first'] > time() - WEEK_IN_SECONDS ? $off : null;
	}

	/**
	 * When did this fix begin not to work? Tries that are longer ago than the usual days have nothing to do with the one of now.
	 *
	 * @param string $id Fix.
	 * @return int Now, when it is the first try.
	 */
	private static function first( $id ) {
		$off = self::waits( $id );
		return $off && ! empty( $off['first'] ) && $off['time'] > time() - 2 * WEEK_IN_SECONDS ? $off['first'] : time();
	}

	/**
	 * When is a fix that did not work tried again by itself?
	 *
	 * @param string          $id    Fix.
	 * @param bool|int|string $later A number = so many days, true = the usual ones, night = the next night, and after a week the usual
	 *                               ones. Empty = never.
	 * @return int Time. 0 = only when a person clicks.
	 */
	private static function until( $id, $later ) {
		if ( ! $later ) {
			return 0;
		}
		if ( 'night' === $later && self::first( $id ) > time() - WEEK_IN_SECONDS ) {
			return time() + 6 * HOUR_IN_SECONDS;
		}
		return time() + ( is_int( $later ) ? $later : 6 ) * DAY_IN_SECONDS;
	}

	/**
	 * For a fix that is tried again when PHP was killed in it: from here on it can be the change itself that kills PHP. So no night
	 * does this again, only a person.
	 */
	public static function only_a_person() {
		self::$line && self::stop( self::$line['fix'], 'failed', self::$line['message'] );
	}

	/**
	 * This automatic fix did not work, but the reason was wrong: the next night tries it again. Not when a person took it back.
	 *
	 * @param string $id Fix.
	 */
	public static function try_again( $id ) {
		$off = self::off( $id );
		if ( $off && 'failed' === $off['why'] ) {
			self::stop( $id, '' );
		}
	}

	/**
	 * lane memory: a page had too little memory, and now it has more. What waited for that, and what did not work because the website broke off in
	 * its test, is tried again in this round.
	 */
	public static function more_room() {
		GuardNgin_Breaks::over( true );
	}

	/**
	 * lane 155: automatic fixes of the last day in which PHP stopped before they had changed something.
	 *
	 * @return array Fix => time of its last try.
	 */
	public static function died() {
		$out = array();
		foreach ( self::log() as $l ) {
			$out[ $l['fix'] ] = self::DIED === $l['message'] && 'automatic' === $l['by'] && ! $l['ok'] && empty( $l['room'] ) && $l['time'] > time() - DAY_IN_SECONDS ? $l['time'] : 0;
		}
		return array_filter( $out );
	}

	/**
	 * lane 155: how often was this fix excused since it worked the last time? A website can break off and refuse the change too.
	 *
	 * @param string $id Fix.
	 * @return int
	 */
	private static function excused( $id ) {
		$n = 0;
		foreach ( self::log() as $l ) {
			if ( $l['fix'] === $id ) {
				$n = $l['ok'] ? 0 : $n + ( empty( $l['room'] ) ? 0 : 1 );
			}
		}
		return $n;
	}

	/**
	 * lane 155: this fix did not work, and the website gives the same error without the change. So that says nothing about the fix.
	 * But only until the last of GuardNgin_Breaks::TRIES: then it is off as any other that failed, and a person has to look.
	 *
	 * @param string $id Fix.
	 * @return bool False = it is not tried again soon, or its last try ended in another way.
	 */
	public static function excuse( $id ) {
		$log  = self::log();
		$last = null;
		$old  = false;
		foreach ( $log as $n => $l ) {
			if ( $l['fix'] === $id ) {
				$old  = null !== $last && ! empty( $log[ $last ]['room'] );
				$last = $n;
			}
		}
		if ( null === $last || $log[ $last ]['ok'] || $log[ $last ]['undone'] || isset( $log[ $last ]['open'] ) || ! empty( $log[ $last ]['room'] ) ) {
			return false;
		}
		$off = self::waits( $id );
		if ( self::excused( $id ) >= GuardNgin_Breaks::TRIES - 1 || ( $off && ! $off['until'] && ! empty( self::all()[ $id ]['night'] ) ) ) {
			return false; // The second one: see only_a_person().
		}
		// room = it does not count as tried, see next(). again = one such line in History is enough.
		$log[ $last ] = array_merge( $log[ $last ], array( 'room' => true, 'message' => rtrim( $log[ $last ]['message'] ) . ' The website gives an error without this change too, so GuardNgin tries it again later.' ), $old ? array( 'again' => true ) : array() );
		update_option( self::LOG, $log, false );
		self::forget( $id );
		return true;
	}

	/**
	 * lane 155: the website does not break off any more. What did not work only because of that is tried again: not what a person took back,
	 * not what only a person may start again (until = 0), and not what failed for another reason. One more try after those of excuse(), not
	 * one each time that this is called.
	 *
	 * @return string[] These fixes.
	 */
	public static function free() {
		$log  = self::log();
		$last = array();
		foreach ( $log as $n => $l ) {
			$last[ $l['fix'] ] = $n;
		}
		$ids = array();
		$off = get_option( self::OFF, array() );
		$off = is_array( $off ) ? $off : array();
		foreach ( $off as $id => $o ) {
			if ( 'failed' === $o['why'] && $o['until'] && ! in_array( $id, GuardNgin_Breaks::FIRST, true ) && self::excused( $id ) < GuardNgin_Breaks::TRIES && preg_match( GuardNgin_Breaks::SAID, $o['message'] ) ) {
				$ids[] = $id;
			}
		}
		// The rules in uploads/.htaccess have only the line.
		foreach ( array_diff_key( $last, array_filter( $off, static function ( $o ) {
			return ! $o['until'];
		} ), array_flip( GuardNgin_Breaks::FIRST ) ) as $id => $n ) {
			$l = $log[ $n ];
			if ( 'automatic' === $l['by'] && ! $l['ok'] && ! $l['undone'] && ! isset( $l['open'] ) && empty( $l['half'] ) && empty( $l['room'] ) && self::excused( $id ) < GuardNgin_Breaks::TRIES && preg_match( GuardNgin_Breaks::SAID, $l['message'] ) ) {
				$log[ $n ]['room'] = true;
				$ids[]             = $id;
			}
		}
		if ( $ids ) {
			update_option( self::LOG, $log, false );
			$ids = array_values( array_unique( $ids ) );
			array_map( array( __CLASS__, 'forget' ), $ids );
		}
		return $ids;
	}

	/**
	 * lane 155: forget that a fix failed. What a person took back stays so.
	 *
	 * @param string $id Fix.
	 */
	private static function forget( $id ) {
		$off = self::waits( $id );
		if ( $off && 'failed' === $off['why'] ) {
			self::stop( $id, '' );
		}
		if ( isset( self::RULES[ $id ] ) ) {
			GuardNgin_Rules::forget( self::RULES[ $id ] );
		}
	}

	/**
	 * Remember that an automatic fix does not run here any more, or that it does again.
	 *
	 * @param string $id      Fix.
	 * @param string $why     undone, failed, done, or empty: it works.
	 * @param string $message Reason.
	 * @param int    $until   Try again after this time. 0 = only when a person clicks.
	 * @param bool   $night   Is it one that is tried again every night?
	 */
	private static function stop( $id, $why, $message = '', $until = 0, $night = false ) {
		// lane kill: of a rule only the intention of an Undo is here, until GuardNgin_Rules remembers it or the rule works again.
		if ( empty( self::all()[ $id ]['auto'] ) || ( isset( self::RULES[ $id ] ) && ! in_array( $why, array( 'undone', '' ), true ) ) ) {
			return;
		}
		$all = get_option( self::OFF, array() );
		$all = is_array( $all ) ? $all : array();
		$was = $all;
		// lane clean: what a person took back stays so until it worked once more. A click that was refused, or a clean-up that only
		// started, does not change that.
		$slug = GuardNgin_Clean_List::slug( $id );
		if ( isset( $all[ $id ] ) && 'undone' === $all[ $id ]['why'] && ( 'failed' === $why || ( '' === $why && '' !== $slug && GuardNgin_Clean::runs( $slug ) ) ) ) {
			return;
		}
		$off = array( 'why' => $why, 'time' => time(), 'message' => $message, 'until' => $until ) + ( ! $night && empty( self::all()[ $id ]['night'] ) ? array() : array( 'first' => $night ? self::first( $id ) : 0 ) );
		unset( $all[ $id ] );
		if ( $why ) {
			$all[ $id ] = $off;
		}
		if ( $all !== $was ) {
			update_option( self::OFF, $all, false );
		}
	}

	/**
	 * Automatic fixes after the end of the last round, without those after the check of one card.
	 *
	 * @return array Lines of the log.
	 */
	public static function since() {
		$history = GuardNgin_Runner::history();
		$key     = $history && isset( end( $history )['log'] ) ? end( $history )['log'] : '';
		$out     = array();
		foreach ( self::log() as $l ) {
			if ( 'automatic' === $l['by'] && empty( $l['card'] ) ) {
				$out[] = $l;
			}
			if ( $l['key'] === $key ) {
				$out = array();
			}
		}
		return $out;
	}

	/**
	 * lane 155. How many things did GuardNgin repair after the end of the last round? Each fix once, and not one that only looked once more.
	 *
	 * @return int
	 */
	public static function did() {
		$out = array();
		foreach ( self::since() as $l ) {
			if ( $l['ok'] && ! $l['undone'] && empty( $l['quiet'] ) && empty( $l['half'] ) ) {
				$out[ $l['fix'] ] = true;
			}
		}
		return count( $out );
	}

	/**
	 * Run one fix and write it down, also when it stops with an error.
	 *
	 * @param string $id Fix.
	 * @param string $by Who started it.
	 * @param string $card Module, when it runs by itself after the check of this one.
	 * @return array ok, message.
	 */
	public static function apply( $id, $by = '', $card = '' ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) || self::sleeps( $id ) || 'known-admin' === $id || GuardNgin_Clean_Moved::MEANT === $id || GuardNgin_Runner::readonly() ) { // lane clean: MEANT, see meant().
			return array( 'ok' => false, 'message' => 'Unknown fix, or this is a read-only run.' );
		}
		if ( '' === $by && is_user_logged_in() && ! GuardNgin_Settings::may_change() ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		GuardNgin_Steps::let_go(); // lane slow
		$going = GuardNgin_Steps::going();
		$busy  = $going === $id ? '' : self::busy( $id );
		if ( 'suspect' === $id ) { // join 1.7.0: it does not wait for ever, and it waits for every change that has an open note.
			$busy = GuardNgin_Suspect::waits();
			$busy = '' === $busy ? '' : $busy . ' Try it again in some minutes. Nothing was changed.';
		}
		if ( $busy ) {
			// Every fix waits, also one that changes something else: the test of the change that goes on would count it.
			return array( 'ok' => false, 'message' => $busy );
		}
		self::complete(); // lane kill
		$open = self::open_lines();
		if ( isset( $open[ $id ] ) && $going !== $id ) { // lane slow: its test goes on in this request.
			return self::end_line( $open[ $id ], self::KILLED );
		}
		$line = self::line( $id, $by ) + ( $card ? array( 'card' => $card ) : array() ) + array( 'points' => GuardNgin_Solved::points( $id ) ); // lane solved
		foreach ( self::log() as $l ) {
			if ( ! empty( $l['half'] ) && $l['fix'] === $id && $going === $id ) {
				// The next request of the same change. A person can have started it.
				$line  = array_diff_key( $l, array( 'half' => 1 ) );
			} elseif ( ! empty( $l['half'] ) && $l['fix'] !== $going && ! isset( $l['open'] ) /* lane slow */ ) {
				self::write( array( 'message' => 'The test was interrupted. ' . self::AGAIN ) + array_diff_key( $l, array( 'half' => 1 ) ) );
			}
		}
		if ( isset( $open[ $id ] ) ) {
			$line = array_diff_key( $open[ $id ], array( 'half' => 1 ) ); // lane slow: with the old value.
		}
		$line['message'] = 'PHP stopped during this fix.';
		'automatic' === $by || GuardNgin_Stops::again( 'fix:' . $id ); // lane round-dies: a person wants it now.
		$off             = get_option( self::OFF, array() );
		self::$fresh     = false;
		self::$line      = $line;
		GuardNgin_Tools::$broke = 0; // lane 155
		// Written before the work: when PHP dies, both stay, and the fix is not tried for ever.
		self::write( $line );
		$night = ! empty( $all[ $id ]['night'] );
		$first = $night || ! empty( self::waits( $id )['first'] ); // lane slow: since when it gets no answer.
		self::stop( $id, 'failed', $line['message'], self::until( $id, $night ? 'night' : ! empty( $all[ $id ]['retry'] ) ), $first );
		GuardNgin_Pace::$silent = false; // lane slow
		add_filter( 'http_request_args', array( 'GuardNgin_Job', 'last' ), PHP_INT_MAX );
		try {
			$r = GuardNgin_Events::own(
				static function () use ( $id, $by ) {
					// lane standard.
					if ( GuardNgin_Standard::has( $id ) ) {
						return GuardNgin_Standard::run( $id, 'automatic' === $by, self::$line['key'] );
					}
					// lane clean: one function for all of them.
					if ( '' !== GuardNgin_Clean_List::slug( $id ) ) {
						return GuardNgin_Clean::start( GuardNgin_Clean_List::slug( $id ), 'automatic' === $by );
					}
					// lane 156: the buttons "Keep", one function for all of them.
					if ( 0 === strpos( $id, GuardNgin_Goes::FIX ) ) {
						return GuardNgin_Goes::keep( $id );
					}
					return call_user_func( array( __CLASS__, 'do_' . str_replace( '-', '_', $id ) ), 'automatic' === $by );
				},
				'fix ' . $id
			);
		} catch ( Throwable $e ) {
			$r    = array( 'ok' => false, 'message' => self::stopped( $e ) );
			$open = self::open_lines();
			if ( isset( $open[ $id ] ) ) {
				return self::end_line( $open[ $id ], self::stopped( $e ) . ' So GuardNgin tested it once more. ' );
			}
		} finally {
			remove_filter( 'http_request_args', array( 'GuardNgin_Job', 'last' ), PHP_INT_MAX );
		}
		self::$line = null;
		if ( ! empty( $r['fresh'] ) ) {
			// Nothing was changed, and nothing is said. The caller does it once more in another request.
			self::$fresh = true;
			update_option( self::OFF, $off, false );
			update_option( self::LOG, array_values( wp_list_filter( self::log(), array( 'key' => $line['key'] ), 'NOT' ) ), false );
			return $r;
		}
		if ( ! empty( $r['half'] ) && GuardNgin_Standard::has( $id ) ) {
			// lane standard: its own timer goes on with it, and end_work() writes the end.
			unset( $r['later'] );
			self::write( array_merge( $line, $r ) );
			self::stop( $id, '' );
			return $r;
		}
		// lane memory
		if ( ! empty( $r['waits'] ) ) {
			return self::wait( $line, $r );
		}
		if ( ! empty( $r['half'] ) ) {
			// Counts as not working until it ends: when the next steps never come, it is not tried every night.
			unset( $r['later'] );
			$open = self::open_lines(); // lane slow: with the old value, when the change was made in this request.
			self::write( array_merge( isset( $open[ $id ] ) ? $open[ $id ] : $line, $r ) );
			self::stop( $id, 'failed', 'The test was interrupted. ' . self::AGAIN, time() + 6 * DAY_IN_SECONDS, $first );
			GuardNgin_Breaks::after( $id, null ); // lane 155
			GuardNgin_Schedule::go_on();
			return $r;
		}
		if ( isset( $line['open'] ) ) { // lane slow: the test came to its end.
			unset( $line['open'] );
			$line = array_merge( $line, array( 'old' => null, 'new' => null ) );
		}
		empty( $r['ok'] ) || GuardNgin_Stops::good( 'fix:' . $id ); // lane round-dies: also after a click.
		return self::close( $line, $r );
	}

	/**
	 * lane slow: the work of a fix was given up between two steps. Its old value comes back from the note in its line, without a test.
	 *
	 * @param string $id Fix.
	 */
	public static function take_back( $id ) {
		$open = self::open_lines();
		if ( ! isset( $open[ $id ] ) ) {
			return;
		}
		$line = $open[ $id ];
		try {
			GuardNgin_Events::own(
				static function () use ( $line ) {
					call_user_func( self::FINISH[ $line['fix'] ], $line['old'], $line['new'], true );
				},
				'fix ' . $line['fix']
			);
		} catch ( Throwable $e ) {
			return; // The line stays open, and the timer does it: GuardNgin_Schedule::finish_fix().
		}
		unset( $line['open'] );
		self::write( array_merge( $line, array( 'old' => null, 'new' => null ) ) );
		self::settled();
	}

	/**
	 * lane https-only: does this night belong to an update? When a page is not as before in the morning, somebody must know whether the new
	 * version did it, or the change of a plugin. A version that closes a known hole goes first, so the change waits for it, also when it is only
	 * planned. Without a known time zone GuardNgin installs no updates at night, and then nothing waits for one.
	 *
	 * @return bool
	 */
	private static function has_update() {
		GuardNgin_Way_Home::load();
		foreach ( GuardNgin_Window::log() as $l ) {
			if ( 'night' === $l['by'] && 'failed' !== $l['result'] && $l['end'] > time() - 12 * HOUR_IN_SECONDS ) {
				return true;
			}
		}
		return GuardNgin_Schedule::is_quiet() && '' !== self::hole_first();
	}

	/**
	 * lane https-only: which update closes a known hole, and goes before the change of a plugin? One that did not go in enough nights holds nothing
	 * back any more: a person has to look at it then.
	 *
	 * @return string Title. Empty = none.
	 */
	public static function hole_first() {
		GuardNgin_Way_Home::load();
		$next = GuardNgin_Update_Plan::next();
		return $next && $next['hole'] && ! GuardNgin_Update_Holes::late( $next ) ? $next['title'] : '';
	}

	/**
	 * Lanes standard and cache: a fix that works over several requests with a timer of its own. join 160: and the installation of a standard
	 * plugin, which tests the website too.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	private static function is_long( $id ) {
		return ( GuardNgin_Standard::has( $id ) && ! preg_match( '~-leave$~D', $id ) ) || 0 === strpos( $id, 'cache-swap' ) || 0 === strpos( $id, GuardNgin_Security_Swap::FIX ) /* lane security-switch */ || GuardNgin_Year::FIX === $id; // join 1.7.0: the year is on every page.
	}

	/**
	 * join 1.7.0: must this wait for another night? One night belongs to one big change, and a website that somebody has closed because of a
	 * break-in keeps its plugins: they can be a proof. Only for what GuardNgin does by itself.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	private static function rests( $id ) {
		if ( ! in_array( $id, array( GuardNgin_Security_Swap::FIX, GuardNgin_Cache_Swap::FIX, GuardNgin_Security_Swap::FIRST ), true ) ) {
			return false;
		}
		return ( GuardNgin_Security_Swap::FIRST !== $id && GuardNgin_Suspect::since() ) || '' !== GuardNgin_Standard::tonight( true );
	}

	/**
	 * An error in words, as a complete sentence.
	 *
	 * @param Throwable $e Error.
	 * @return string
	 */
	private static function stopped( $e ) {
		$text = 'It stopped with an error: ' . trim( GuardNgin_Text::short( $e->getMessage() ) );
		return preg_match( '~[.!?]$~', $text ) ? $text : $text . '.';
	}

	/**
	 * Write the end of a fix in its line, and what follows from it.
	 *
	 * @param array $line Line as it was before the work.
	 * @param array $r    Answer of the fix.
	 * @return array ok, message.
	 */
	private static function close( $line, $r ) {
		$id    = $line['fix'];
		$by    = $line['by'];
		// lane slow: the website gave no answer in time. That says nothing about the change, so the next night tries it again, and not only the
		// next week. An error is an answer.
		if ( GuardNgin_Pace::$silent && ! $r['ok'] && ! empty( $r['unsure'] ) && ! empty( $r['later'] ) && empty( $r['seldom'] ) ) {
			$r['later'] = 'night';
		}
		$night = isset( $r['later'] ) && 'night' === $r['later'];
		$later = self::until( $id, isset( $r['later'] ) ? $r['later'] : 0 );
		unset( $r['later'] );
		// Tried again and again without an answer of the website: one line in History is enough, as long as it says the same. lane slow
		// The same for something that is only put back, such as a rule that went with the cache.
		$again = 'automatic' === $by && ! empty( $r['unsure'] ) && self::was_unsure( $id, $line['key'], $r['message'] );
		// Only done again, such as a rule that "Clear cache" deletes every day: the line of the first time and its Undo stay.
		$same = 'automatic' === $by && ! empty( $r['quiet'] ) && self::has_undo( $id, $line['key'] );
		// Nothing was there to do any more: no line for that either.
		$same = $same || ! empty( $r['none'] );
		$none = ! empty( $r['none'] ) ? array( 'none' => true ) : array(); // lane solved
		unset( $r['quiet'], $r['none'] );
		// lane names: one fix for several people, and each of them has a line with its own Undo. The same keys when this is done twice.
		$each = isset( $r['each'] ) ? $r['each'] : array();
		unset( $r['each'] );
		if ( $same ) {
			// Not in History, but in the log: without it the same round would try the fix once more. One such line is enough.
			self::drop( $id );
			$r = array_diff_key( $r, array( 'old' => 1, 'new' => 1 ) );
		}
		// lane kill: first the lines of the single people, and then everything that follows, together with the end.
		$title = self::all()[ $id ]['title'];
		$say   = $again || $same ? array() : array( array( $title . ( $r['ok'] ? '' : '. This did not work' ), array( 'ok' => $r['ok'], 'by' => $by, 'message' => $r['message'] ) ) );
		foreach ( $each as $n => $one ) { // lane names
			self::write( array_merge( $line, $one, array( 'ok' => true, 'key' => $line['key'] . '-' . ( $n + 1 ) ) ) );
			$say[] = array( $title, array( 'ok' => true, 'by' => $by, 'message' => $one['message'] ) );
		}
		if ( $r['ok'] && 'automatic' !== $by && isset( self::TEXTS[ $id ] ) ) {
			// lane copyright-year: somebody pressed the button, so Ignore does not count any more. Before the end: after a kill it is done again.
			$ignored = (array) GuardNgin_Settings::get( 'ignored' );
			in_array( self::TEXTS[ $id ], $ignored, true ) && GuardNgin_Settings::save( array( 'ignored' => array_values( array_diff( $ignored, array( self::TEXTS[ $id ] ) ) ) ) );
		}
		self::end( array_merge( $line, $r, $again || $same ? array( 'again' => true ) : array(), $same ? array( 'quiet' => true ) : array(), $none ), array( $r['ok'] ? ( self::question( $id ) ? 'done' : '' ) : 'failed', $r['message'], $later, $night ), $say );
		GuardNgin_Breaks::after( $id, $r['ok'] ); // lane 155
		GuardNgin_Memory::FIX === $id && GuardNgin_Memory::look(); // lane memory
		GuardNgin_Values::FIX === $id && GuardNgin_Values::look(); // lane values
		self::tell( $line['key'] );
		return $r;
	}

	/**
	 * lane kill: write the end of a fix, or of its Undo, and with it what has to follow: the note whether it runs again by itself, and the
	 * line in History. When PHP is killed before both are there, the next request does it: see complete().
	 *
	 * @param array $line Line of the log.
	 * @param array $off  For stop(): why, message, until, night.
	 * @param array $say  Lines for History, each with title and data.
	 * @param array $log  The log, when other lines of it change too. Null = as it is.
	 */
	private static function end( $line, $off, $say, $log = null ) {
		get_option( GuardNgin_Schedule::FIX_OPEN ) || update_option( GuardNgin_Schedule::FIX_OPEN, time(), true );
		$line['end']  = array( 'time' => time(), 'off' => $off, 'say' => $say );
		$line['over'] = time(); // lane solved
		self::write( $line, $log );
		self::stop( $line['fix'], ...$off );
	}

	/**
	 * lane kill: the lines in History that end() promised, and then the promise goes.
	 *
	 * @param string $key   Key of the line.
	 * @param bool   $later Is this another request? Then PHP can have been killed right after one of them, and it is there already.
	 */
	private static function tell( $key, $later = false ) {
		$line = current( wp_list_filter( self::log(), array( 'key' => $key ) ) );
		if ( ! $line || empty( $line['end'] ) ) {
			return;
		}
		$there = array();
		foreach ( $later ? GuardNgin_Events::all( $line['end']['time'], 0 ) : array() as $e ) {
			$there[] = array( $e['id'], $e['data'] );
		}
		foreach ( $line['end']['say'] as $one ) {
			in_array( array( $line['fix'], $one[1] ), $there, true ) || GuardNgin_Events::add( 'known-admin' === $line['fix'] ? 'user' : 'fix', $line['fix'], 'info', $one[0], $one[1] );
		}
		// Something between both can have changed the line.
		unset( $line['end'] );
		self::write( $line );
		self::settled();
	}

	/**
	 * lane kill: PHP was killed after the end of a fix was written. Do what follows from it. The caller has the lock.
	 */
	private static function complete() {
		foreach ( self::log() as $line ) {
			if ( ! empty( $line['end'] ) ) {
				self::stop( $line['fix'], ...$line['end']['off'] );
				self::tell( $line['key'], true );
			}
		}
	}

	/**
	 * lane names: this round did its part of a point, and the next one goes on. So the point does not count as one that stays.
	 *
	 * @param string $id Point.
	 */
	public static function more_to_come( $id ) {
		$all = get_option( self::ROUNDS, array() );
		if ( is_array( $all ) && isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			update_option( self::ROUNDS, $all, false );
		}
	}

	/**
	 * For a fix with several parts: this part is done and proven. Written now with its Undo, because PHP can be killed in the
	 * next part. The end of the fix writes the line once more.
	 *
	 * @param string $message What is done until now.
	 * @param array  $new     For Undo.
	 */
	public static function so_far( $message, $new ) {
		if ( self::$line ) {
			self::write( array_merge( self::$line, array( 'ok' => true, 'message' => $message, 'old' => array(), 'new' => $new ) ) );
		}
	}

	/**
	 * For a fix that changes something and then tests it: write the old and the new value in its line before the change.
	 * When PHP is killed after it, the change stays, and nothing of this request can put it back. A later one tests it then,
	 * and closes the line: GuardNgin_Schedule::look_at_fix().
	 *
	 * @param array $old For Undo.
	 * @param array $new For Undo.
	 * @return bool Is it saved? Without this nothing may be changed.
	 */
	public static function note( $old, $new ) {
		if ( ! self::$line ) {
			// A later request has the line already.
			return true;
		}
		$line = array_merge( self::$line, array( 'message' => 'PHP stopped during this fix. GuardNgin tests it again in some minutes.', 'old' => $old, 'new' => $new, 'open' => 0 ) );
		update_option( GuardNgin_Schedule::FIX_OPEN, time(), true );
		self::write( $line );
		$open = self::open_lines();
		return isset( $open[ $line['fix'] ] ) && $open[ $line['fix'] ]['new'] === $new && GuardNgin_Lock::fresh( GuardNgin_Schedule::FIX_OPEN );
	}

	/**
	 * Lines of fixes that made a change and did not come to their end.
	 *
	 * @return array Fix => line.
	 */
	private static function open_lines() {
		$log = GuardNgin_Lock::fresh( self::LOG );
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $l ) {
			if ( isset( $l['open'], self::FINISH[ $l['fix'] ] ) ) {
				$out[ $l['fix'] ] = $l;
			}
		}
		return $out;
	}

	/**
	 * Did this fix make a change that is not tested to the end? Only for what a person reads.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	public static function is_open( $id ) {
		// lane standard.
		if ( GuardNgin_Standard::has( $id ) ) {
			return GuardNgin_Standard::busy_with( $id );
		}
		foreach ( isset( self::FINISH[ $id ] ) ? self::log() : array() as $l ) {
			if ( $l['fix'] === $id && isset( $l['open'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * End the fixes in which PHP was killed after the change. The caller has the lock.
	 */
	public static function finish_open() {
		self::complete(); // lane kill
		foreach ( self::open_lines() as $line ) {
			self::end_line( $line, self::KILLED );
		}
		self::settled();
	}

	/**
	 * Test a change that is there already. It stays, with Undo, or the old value comes back.
	 *
	 * @param array  $line Its line.
	 * @param string $say  Start of the message.
	 * @return array ok, message.
	 */
	private static function end_line( $line, $say ) {
		$tries      = (int) $line['open'];
		self::$line = null;
		if ( ! empty( $line['half'] ) ) { // lane slow: the next step never came.
			unset( $line['half'] );
			$say = self::KILLED === $say ? self::LATE : $say;
		}
		GuardNgin_Tools::$broke = 0; // lane 155
		if ( $tries >= 2 * self::TRIES ) {
			unset( $line['open'] );
			$names = isset( $line['new']['folders'] ) ? preg_filter( '~^~', 'uploads/', $line['new']['folders'] ) : ( isset( $line['new']['tables'] ) ? $line['new']['tables'] : array() );
			return self::close( array_merge( $line, array( 'old' => null, 'new' => null ) ), array( 'ok' => false, 'message' => 'The test stopped every time, and GuardNgin could not put the old value back. Look at ' . sprintf( self::LOOK[ $line['fix'] ], implode( ', ', $names ) ) . '. And open the website once.' ) );
		}
		// Again a time from which nobody disturbs this, and one try more: PHP can be killed here too.
		update_option( GuardNgin_Schedule::FIX_OPEN, time(), true );
		self::write( array_merge( $line, array( 'open' => $tries + 1 ) ) );
		try {
			$r = GuardNgin_Events::own(
				static function () use ( $line, $tries ) {
					return call_user_func( self::FINISH[ $line['fix'] ], $line['old'], $line['new'], $tries >= self::TRIES );
				},
				'fix ' . $line['fix']
			);
		} catch ( Throwable $e ) {
			return array( 'ok' => false, 'message' => self::stopped( $e ) . ' GuardNgin tests it again in some minutes.' );
		}
		// lane memory
		if ( ! empty( $r['waits'] ) ) {
			return self::wait( $line, $r );
		}
		$say = ! $tries && ! empty( $line['waits'] ) ? '' : $say; // Nobody has stopped it.
		unset( $line['open'], $line['waits'] );
		$r['message'] = $say . $r['message'];
		return self::close( array_merge( $line, array( 'old' => null, 'new' => null ) ), $r );
	}

	/**
	 * lane memory: the change is made, and it can be tested only later: the server follows after some minutes, or the test needs a request of its
	 * own. The line stays open, and the timer goes on with it as if PHP had been killed.
	 *
	 * @param array $line Its line.
	 * @param array $r    Answer of the fix: waits = so many seconds, message, and new when the next request needs something else.
	 * @return array ok, message.
	 */
	private static function wait( $line, $r ) {
		$open = self::open_lines();
		$line = isset( $open[ $line['fix'] ] ) ? $open[ $line['fix'] ] : $line;
		self::write( array_merge( $line, array( 'open' => 0, 'waits' => true, 'message' => $r['message'] ), isset( $r['new'] ) ? array( 'new' => $r['new'] ) : array() ) );
		update_option( GuardNgin_Schedule::FIX_OPEN, time() + $r['waits'] - GuardNgin_Schedule::FIX_TIME, true );
		GuardNgin_Schedule::at( GuardNgin_Schedule::FIX_OPEN, time() + $r['waits'] );
		return array( 'ok' => true, 'message' => $r['message'] );
	}

	/** No line is open any more, and nothing has to follow: the mark for it goes. */
	private static function settled() {
		if ( get_option( GuardNgin_Schedule::FIX_OPEN ) && ! self::open_lines() && ! array_filter( array_column( self::log(), 'end' ) ) ) {
			delete_option( GuardNgin_Schedule::FIX_OPEN );
		}
	}

	/**
	 * Take the lines out of the log that only say: it was put back. Not the one where the last round ended, since() needs it.
	 *
	 * @param string $id Fix.
	 */
	private static function drop( $id ) {
		$history = GuardNgin_Runner::history();
		$key     = $history && isset( end( $history )['log'] ) ? end( $history )['log'] : '';
		$log     = array_filter(
			self::log(),
			static function ( $l ) use ( $id, $key ) {
				return $l['fix'] !== $id || empty( $l['quiet'] ) || $l['key'] === $key;
			}
		);
		update_option( self::LOG, array_values( $log ), false );
	}

	/**
	 * Does an earlier line have an Undo for this fix?
	 *
	 * @param string $id  Fix.
	 * @param string $key Line of now.
	 * @return bool
	 */
	private static function has_undo( $id, $key ) {
		foreach ( self::log() as $l ) {
			if ( $l['fix'] === $id && $l['key'] !== $key && $l['ok'] && ! $l['undone'] && null !== $l['new'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Did the last try of this fix before this one end without an answer too, and with the same words?
	 *
	 * @param string $id      Fix.
	 * @param string $key     Line of now.
	 * @param string $message What it says now. Another number of seconds is no news.
	 * @return bool
	 */
	private static function was_unsure( $id, $key, $message ) {
		$same = static function ( $text ) {
			return preg_replace( '~\d+ seconds?~', '', $text );
		};
		$last = array();
		foreach ( self::log() as $l ) {
			$last = $l['fix'] === $id && $l['key'] !== $key ? $l : $last;
		}
		return ! empty( $last['unsure'] ) && $same( $last['message'] ) === $same( $message );
	}

	/**
	 * A new line for the log.
	 *
	 * @param string $id Fix.
	 * @param string $by Who started it.
	 * @return array
	 */
	private static function line( $id, $by = '' ) {
		return array(
			'key'     => wp_generate_password( 12, false ),
			'time'    => time(),
			'fix'     => $id,
			'by'      => $by ? $by : self::who(),
			'ok'      => false,
			'message' => self::DIED,
			'old'     => null,
			'new'     => null,
			'undone'  => 0,
			'part'    => self::part_of( $id ),
		);
	}

	/**
	 * lane loader: which check has found what this fix repairs? After it the point is gone, so its line remembers it for Undo.
	 *
	 * @param string $id Fix.
	 * @return string "module:step". Empty = no point has it now.
	 */
	private static function part_of( $id ) {
		foreach ( GuardNgin_Runner::results() as $module => $r ) {
			foreach ( isset( $r['items'] ) ? $r['items'] : array() as $i ) {
				if ( isset( $i['fix'] ) && $id === $i['fix'] ) {
					return $module . ( empty( $i['step'] ) ? '' : ':' . $i['step'] );
				}
			}
		}
		return '';
	}

	/**
	 * lane loader: what has to be checked again after this fix was taken back.
	 *
	 * @param string $key Key of the log line.
	 * @return string "module:step". Empty = nobody knows: a line from before 1.5.17.
	 */
	public static function part( $key ) {
		foreach ( self::log() as $line ) {
			if ( $line['key'] === $key ) {
				return isset( $line['part'] ) ? $line['part'] : '';
			}
		}
		return '';
	}

	/**
	 * Who does this?
	 *
	 * @return string
	 */
	private static function who() {
		return is_user_logged_in() ? wp_get_current_user()->user_login : 'command line';
	}

	/**
	 * A person knows this administrator. Also for a name that is in the list already and was never confirmed.
	 *
	 * @param string $login User name.
	 * @return array ok, message.
	 */
	public static function know( $login ) {
		if ( ! in_array( $login, self::strangers(), true ) ) {
			return array( 'ok' => false, 'message' => 'This is not an unknown administrator. Load the page again.' );
		}
		return self::confirm( array( $login ) );
	}

	/**
	 * A person knows all administrators from before version 1.3. One click for all of them.
	 *
	 * @param array $logins The names that the person has read. When they are not the ones of now, nothing happens.
	 * @return array ok, message.
	 */
	public static function know_all( $logins ) {
		if ( ! $logins || array_values( $logins ) !== self::waiting() ) {
			return array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' );
		}
		return self::confirm( self::waiting() );
	}

	/**
	 * Confirm administrators. Never in silence: a line in History, and an event with who clicked. The event is urgent when
	 * the person who clicks is not a known one, also when that is about the own account.
	 *
	 * @param array $logins User names.
	 * @return array ok, message.
	 */
	private static function confirm( $logins ) {
		if ( GuardNgin_Runner::readonly() || ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$list = (array) GuardNgin_Settings::get( 'approved_admins' );
		$old  = array_map( 'strtolower', GuardNgin_Watch::waiting() );
		$line = self::line( 'known-admin' );
		$self = is_user_logged_in() && 1 === count( $logins ) && 0 === strcasecmp( $logins[0], $line['by'] );
		// Somebody has to be the first one: while nobody is known, nobody can be one of them.
		// Not after somebody changed the picture: then there were known ones before.
		$odd = ( $old || GuardNgin_Watch::alarm() || GuardNgin_Watch::approved() ) && is_user_logged_in() && ! GuardNgin_Settings::knows( $line['by'] ) && ! in_array( strtolower( $line['by'] ), $old, true );
		foreach ( $logins as $login ) {
			// Before the list is saved: a name that is in it already is not a change of the list.
			if ( ! GuardNgin_Watch::approve( $login ) ) {
				return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
			}
			if ( ! in_array( strtolower( $login ), array_map( 'strtolower', $list ), true ) ) {
				$list[] = $login;
			}
		}
		GuardNgin_Settings::save( array( 'approved_admins' => $list ) );
		if ( array_filter( $logins, array( 'GuardNgin_Settings', 'knows' ) ) !== $logins ) {
			return array( 'ok' => false, 'message' => 'WordPress did not keep this name.' );
		}
		$one = 1 === count( $logins );
		$who = implode( ', ', $logins );
		// Without an old value version 1.2 says that it cannot undo this line. It would stop at a list of names.
		self::write( array_merge( $line, array( 'ok' => true, 'message' => $who . ( $one ? ' is a known administrator now.' : ' are known administrators now.' ), 'old' => $one ? array() : null, 'new' => array( 'login' => $one ? $logins[0] : $logins ) ) ) );
		GuardNgin_Events::add( 'user', 'known-admin', $odd ? 'urgent' : 'info', $self ? 'An administrator confirmed their own account as known' : ( $one ? 'An administrator was confirmed as known' : 'Administrators were confirmed as known: ' . count( $logins ) ), array( 'login' => $who, 'by' => $line['by'] ) );
		self::changed_now();
		return array( 'ok' => true, 'message' => 'Saved. ' . $who . ( $one ? ' is a known administrator now.' : ' are known administrators now.' ) . ' Undo is in History.' );
	}

	/**
	 * Administrators that a person confirms with one click: in the list from before version 1.3, and administrator now.
	 *
	 * @return array User names, as in the database.
	 */
	public static function waiting() {
		$old = array_map( 'strtolower', GuardNgin_Watch::waiting() );
		return array_values(
			array_filter(
				self::strangers(),
				static function ( $login ) use ( $old ) {
					return in_array( strtolower( $login ), $old, true );
				}
			)
		);
	}

	/**
	 * A person has looked at the changes that nobody made in WordPress, and they are all right.
	 *
	 * @param string $seen What the person has read, see seen(). When something was found since, nothing happens.
	 * @return array ok, message.
	 */
	public static function accept_changes( $seen ) {
		if ( GuardNgin_Runner::readonly() || ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$item = self::changes();
		$n    = GuardNgin_Watch::closable();
		if ( ! $n || self::seen( $item ) !== $seen ) {
			return array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' );
		}
		$who = self::who();
		$odd = self::is_odd( $who );
		GuardNgin_Watch::known();
		GuardNgin_Events::add( 'guard', 'watch-known', $odd ? 'urgent' : 'info', 'Changes made outside WordPress were marked as known: ' . $n, array( 'what' => $item['detail'], 'by' => $who ) );
		self::changed_now();
		return array( 'ok' => true, 'message' => 'Marked as known. A new change is reported again.' );
	}

	/**
	 * A sign of a break-in that no check can look at any more is repaired: a person says so. Without this it would stay urgent for
	 * ever. It counts only for this sign as it was seen. When a check finds it again, it is new, also when it was ignored before.
	 *
	 * @param string $module Module.
	 * @param string $id     Id of the point.
	 * @param string $mark   What the person has read, see mark(). When something was found since, nothing happens.
	 * @return array ok, message.
	 */
	public static function repaired( $module, $id, $mark ) {
		if ( GuardNgin_Runner::readonly() || ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$sign = GuardNgin_Runner::close( $module, $id, $mark );
		if ( ! $sign ) {
			return array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' );
		}
		$ignored = (array) GuardNgin_Settings::get( 'ignored' );
		if ( in_array( $id, $ignored, true ) ) {
			GuardNgin_Settings::save( array( 'ignored' => array_values( array_diff( $ignored, array( $id ) ) ) ) );
		}
		$who = self::who();
		GuardNgin_Events::add( 'guard', 'watch-repaired', self::is_odd( $who ) ? 'urgent' : 'info', 'A sign of a break-in was marked as repaired', array( 'what' => $sign['title'], 'point' => $id, 'module' => $module, 'by' => $who ) );
		return array( 'ok' => true, 'message' => 'Marked as repaired. When GuardNgin finds it again, it says so.' );
	}

	/**
	 * Does somebody press a button whom nobody has confirmed as an administrator?
	 *
	 * @param string $who Login name.
	 * @return bool
	 */
	private static function is_odd( $who ) {
		return ( GuardNgin_Watch::alarm() || GuardNgin_Watch::approved() ) && is_user_logged_in() && ! GuardNgin_Settings::knows( $who );
	}

	/**
	 * Take names out of the list of known administrators that somebody wrote there past WordPress, and that have no
	 * administrator account. They never counted as known. Without this their red point could not be closed.
	 *
	 * @return array ok, message.
	 */
	public static function drop_names() {
		if ( GuardNgin_Runner::readonly() || ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$out  = self::droppable();
		$list = array();
		foreach ( (array) GuardNgin_Settings::get( 'approved_admins' ) as $login ) {
			if ( ! in_array( strtolower( $login ), $out, true ) ) {
				$list[] = $login;
			}
		}
		if ( ! $out ) {
			return array( 'ok' => false, 'message' => 'The list has changed. Load the page again.' );
		}
		GuardNgin_Settings::save( array( 'approved_admins' => $list ) );
		GuardNgin_Events::add( 'guard', 'watch-known', 'info', 'Names without an account were taken out of the list of known administrators: ' . count( $out ), array( 'login' => implode( ', ', $out ) ) );
		self::changed_now();
		return array( 'ok' => true, 'message' => 'Taken out of the list: ' . implode( ', ', $out ) . '.' );
	}

	/**
	 * The names that drop_names() takes out.
	 *
	 * @return array Logins in small letters.
	 */
	public static function droppable() {
		return array_values( array_diff( GuardNgin_Watch::added(), array_map( 'strtolower', self::strangers() ) ) );
	}

	/**
	 * The point about changes past WordPress, as it is now.
	 *
	 * @return array Item.
	 */
	private static function changes() {
		$class = GuardNgin_Runner::load( 'hacked' );
		return $class::changed()[0];
	}

	/**
	 * Short sum of what a person reads in a point.
	 *
	 * @param array $i Item.
	 * @return string
	 */
	public static function seen( $i ) {
		return md5( $i['title'] . '|' . $i['detail'] );
	}

	/**
	 * The same for a sign that stays, with the time when it was seen: the same words on another day are another sign.
	 *
	 * @param array $i Item.
	 * @return string
	 */
	public static function mark( $i ) {
		return md5( self::seen( $i ) . '|' . ( isset( $i['time'] ) ? (int) $i['time'] : 0 ) );
	}

	/**
	 * The points about administrators and about changes past WordPress say at once what a person has just confirmed or taken back. Only
	 * from the database: on a slow website nobody waits for a check.
	 */
	private static function changed_now() {
		// lane kill
		$class = GuardNgin_Runner::load( 'security' );
		foreach ( $class::admins() as $i ) {
			'security-admins' === $i['id'] && GuardNgin_Runner::replace( 'security', $i );
		}
		GuardNgin_Runner::replace( 'hacked', self::changes() );
	}

	/**
	 * User names of the administrators that no person has confirmed. Straight from the database, as the check does it: a
	 * hack can hide a user in wp-admin.
	 *
	 * @return array
	 */
	public static function strangers() {
		return array_values( array_udiff( array_unique( GuardNgin_Watch::logins() ), GuardNgin_Watch::approved(), 'strcasecmp' ) );
	}

	/**
	 * Add a line to the log, or replace the line with the same key.
	 *
	 * @param array $line Line.
	 * @param array $log  The log, when other lines of it change too.
	 */
	private static function write( $line, $log = null ) {
		$log = null === $log ? self::log() : $log;
		$n   = array_search( $line['key'], array_column( $log, 'key' ), true );
		if ( false === $n ) {
			$log[] = $line;
		} else {
			$log[ $n ] = $line;
		}
		update_option( self::LOG, array_values( array_slice( $log, -self::MAX ) ), false );
	}

	/**
	 * The timer brought a fix to its end. Its line in the log says how it went, also when PHP was killed during the click:
	 * then nobody could write that, and there would be no Undo.
	 *
	 * @param string $id      Fix.
	 * @param bool   $ok      Did it work?
	 * @param string $message Text for a person.
	 * @param array  $new     For Undo. Null = what the line has already.
	 * @param bool   $night   lane 156: when it did not work, the next night tries it again, for a week.
	 */
	public static function finish( $id, $ok, $message, $new = null, $night = false ) {
		$log = self::log();
		foreach ( array_reverse( array_keys( $log ) ) as $n ) {
			if ( $id === $log[ $n ]['fix'] ) {
				if ( ! $log[ $n ]['undone'] ) {
					$log[ $n ] = array_merge( $log[ $n ], array( 'ok' => $ok, 'message' => $message, 'old' => (array) $log[ $n ]['old'], 'new' => null === $new ? (array) $log[ $n ]['new'] : $new ) );
					// lane clean: an automatic one that did not work is tried again after some days, and one that worked is not off.
					// What is too large for the copy is too large after some days too.
					// lane slow: no answer of the website says nothing about the clean-up, so the next night tries it again, for a week.
					$quiet = ! $ok && preg_match( '~gave no answer~', $message );
					foreach ( $log as $l ) {
						$quiet = $quiet && ! ( $l['fix'] === $id && ! $l['ok'] && $l['time'] < time() - WEEK_IN_SECONDS && $l['time'] > time() - 2 * WEEK_IN_SECONDS && preg_match( '~gave no answer~', $l['message'] ) );
					}
					$night = $quiet || ( $night && ! $ok ); // lane 156
					self::end( $log[ $n ], array( $ok ? '' : 'failed', $message, $ok || strpos( $message, GuardNgin_Clean::SIZE ) ? 0 : self::until( $id, $night ? 'night' : true ), $night ), array( array( $message, array( 'ok' => $ok ) ) ) ); // lane kill
					self::tell( $log[ $n ]['key'] );
					return;
				}
				break;
			}
		}
		GuardNgin_Events::add( 'fix', $id, 'info', $message, array( 'ok' => $ok ) );
	}

	/**
	 * lane standard: the timer brought a work over several requests to its end. The line in History gets its result and its Undo,
	 * also when PHP was killed in the first request.
	 *
	 * @param string $key  Key of its line.
	 * @param array  $r    ok, message, old, new, later.
	 * @param bool   $undo The work was the Undo of this line.
	 */
	public static function end_work( $key, $r, $undo ) {
		foreach ( self::log() as $n => $line ) {
			if ( $line['key'] !== $key ) {
				continue;
			}
			unset( $line['half'] );
			if ( ! $undo ) {
				self::close( $line, $r );
			} elseif ( $r['ok'] ) {
				self::undone( $n, $r['message'] );
			} else {
				GuardNgin_Events::add( 'fix', $line['fix'], 'info', 'The old settings did not come back', array( 'message' => $r['message'] ) );
			}
			return;
		}
	}

	/**
	 * Put the old value back. Not when somebody changed it again since.
	 *
	 * @param string $key Key of the log line.
	 * @return array ok, message.
	 */
	public static function undo( $key ) {
		return GuardNgin_Events::own(
			static function () use ( $key ) {
				self::complete(); // lane kill
				self::$before = null;
				$r            = self::put_back( $key );
				if ( ! $r['ok'] && null !== self::$before ) {
					update_option( self::OFF, self::$before, false ); // Nothing was taken back, so nothing is remembered.
				}
				return $r;
			},
			'undo'
		);
	}

	/**
	 * May this request do this fix by itself? The two steps for https are only for the timer.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	public static function is_mine( $id ) {
		return ( ! in_array( $id, self::HTTPS, true ) || wp_doing_cron() ) && ! self::sleeps( $id );
	}

	/**
	 * lane sender: is this a fix that GuardNgin does not use now? It stays in the list for its lines in History and their Undo.
	 *
	 * @param string $id Fix.
	 * @return bool
	 */
	private static function sleeps( $id ) {
		return 'sender-own' === $id && ( ! ( class_exists( 'GuardNgin_Sender', false ) && is_callable( array( 'GuardNgin_Sender', 'asleep' ) ) ) || GuardNgin_Sender::asleep() );
	}

	/**
	 * GuardNgin itself ended the test of a change between two requests: say why.
	 *
	 * @param string $id  Fix.
	 * @param string $why One sentence.
	 */
	public static function broke_off( $id, $why ) {
		$message = $why . ' ' . self::AGAIN;
		foreach ( self::log() as $l ) {
			if ( ! empty( $l['half'] ) && $l['fix'] === $id ) {
				self::write( array( 'message' => $message ) + array_diff_key( $l, array( 'half' => 1 ) ) );
				self::stop( $id, 'failed', $message, time() + 6 * DAY_IN_SECONDS );
			}
		}
	}

	/**
	 * Is a change waiting for its next step? Then no other one may come in between: each one compares the website with how it was at its
	 * start, and would take a change of another for its own fault. It did not begin, so there is no line in History.
	 *
	 * @param string $id Fix that wants to begin, or whose Undo does.
	 * @return string Words for a person, empty when there is none.
	 */
	private static function busy( $id = '' ) {
		$going = GuardNgin_Steps::going();
		$all   = self::all();
		if ( isset( $all[ $going ] ) ) {
			return 'GuardNgin is still testing another change: ' . $all[ $going ]['title'] . '. Try again in some minutes.';
		}
		// Lanes standard and cache.
		$work = GuardNgin_Standard::at_work();
		$work = ! $work && self::is_long( $id ) ? GuardNgin_Standard::others_work() : $work; // join 160
		return $work ? $work . ' Try it again in some minutes. Nothing was changed.' : '';
	}

	/**
	 * Was Undo of this line pressed already, and is it not at its end yet?
	 *
	 * @param array $line Line.
	 * @return bool
	 */
	private static function is_going_back( $line ) {
		if ( ! $line['undone'] ) {
			return false;
		}
		foreach ( array( GuardNgin_Security_Swap::FIX => 'GuardNgin_Security_Swap', GuardNgin_Cache_Swap::FIX => 'GuardNgin_Cache_Swap' ) as $fix => $class ) {
			if ( 0 === strpos( $line['fix'], $fix ) ) {
				return $class::is_open() && $class::state()['undo'] && $line['undone'] >= $class::state()['time'] - 5 * MINUTE_IN_SECONDS;
			}
		}
		return GuardNgin_Standard::has( $line['fix'] ) && GuardNgin_Standard::busy_with( $line['fix'] );
	}

	/**
	 * The work of undo().
	 *
	 * @param string $key Key of the log line.
	 * @return array ok, message.
	 */
	private static function put_back( $key ) {
		if ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$log = self::log();
		$all = self::all();
		foreach ( $log as $n => $line ) {
			if ( $line['key'] !== $key ) {
				continue;
			}
			if ( self::is_going_back( $line ) ) {
				return array( 'ok' => false, 'message' => 'Undo is still at work. It goes on by itself, and the result comes in History.' );
			}
			if ( empty( $all[ $line['fix'] ]['undo'] ) || ! $line['ok'] || $line['undone'] || ( ! is_array( $line['old'] ) && 'known-admin' !== $line['fix'] ) ) {
				return array( 'ok' => false, 'message' => 'This line cannot be undone.' );
			}
			$busy = 'known-admin' === $line['fix'] ? '' : self::busy( $line['fix'] );
			if ( $busy ) {
				return array( 'ok' => false, 'message' => $busy );
			}
			// lane kill: a person does not want this. That is written before the first change: when PHP is killed in the middle, GuardNgin would
			// do it again by itself. Not for the names: each of them has its turn only once, and the others still get another one.
			$off = get_option( self::OFF, array() );
			foreach ( GuardNgin_Names::FIX === $line['fix'] ? array() : ( in_array( $line['fix'], self::HTTPS, true ) ? self::HTTPS : array( $line['fix'] ) ) as $id ) {
				self::stop( $id, 'undone' );
			}
			self::$before = $off;
			if ( isset( self::RULES[ $line['fix'] ] ) ) {
				$r = GuardNgin_Rules::undo( self::RULES[ $line['fix'] ] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane standard.
			if ( GuardNgin_Standard::has( $line['fix'] ) ) {
				$r = GuardNgin_Standard::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane cache.
			if ( 0 === strpos( $line['fix'], 'cache-swap' ) ) {
				$r = GuardNgin_Cache_Swap::undo( $line['time'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// end of lane cache.
			if ( 0 === strpos( $line['fix'], GuardNgin_Security_Swap::FIX ) ) { // lane security-switch
				$r = GuardNgin_Security_Swap::undo( $line['time'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( 'mailbox-space' === $line['fix'] ) { // lane 155
				$r = GuardNgin_Mail_Why::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( GuardNgin_Sender_Look::FIX === $line['fix'] ) { // lane sender
				return self::undone( $n, GuardNgin_Sender_Look::undo()['message'] );
			}
			if ( preg_match( '~^(?:vault|email)-~', $line['fix'] ) ) {
				$r = 'v' === $line['fix'][0] ? GuardNgin_Vault_Work::undo( $line ) : GuardNgin_Way::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane sells.
			if ( in_array( $line['fix'], array( 'sells-yes', 'sells-no' ), true ) ) {
				$r = GuardNgin_Sells::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane clean.
			if ( GuardNgin_Clean_Moved::MEANT === $line['fix'] ) {
				$r = GuardNgin_Clean_Moved::unsure( $line['new'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane clean: a large one goes on by itself, and taken_back() says its end.
			if ( 'managewp-keep' === $line['fix'] || '' !== GuardNgin_Clean_List::slug( $line['fix'] ) ) {
				$r = GuardNgin_Clean::undo( $line );
				return $r['ok'] && empty( $r['runs'] ) ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane 156
			if ( 'weekly-backup' === $line['fix'] || 0 === strpos( $line['fix'], GuardNgin_Goes::FIX ) ) {
				$r = 'weekly-backup' === $line['fix'] ? GuardNgin_Goes_Backup::undo( $line ) : GuardNgin_Goes::unkeep( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( in_array( $line['fix'], array( 'visitor-files', 'innodb' ), true ) ) {
				$r = 'innodb' === $line['fix'] ? GuardNgin_Tidy::to_myisam( $line['new']['tables'] ) : GuardNgin_Tidy::open( $line['new']['folders'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( in_array( $line['fix'], self::HTTPS, true ) ) {
				$r = GuardNgin_Https::undo();
				if ( ! $r['ok'] ) {
					return $r;
				}
				// Both steps are gone, and neither comes back by itself. The rule in uploads belongs to them, and comes with them again.
				foreach ( self::HTTPS as $id ) {
					self::stop( $id, 'undone' );
				}
				foreach ( $log as $k => $one ) {
					$log[ $k ]['undone'] = in_array( $one['fix'], array_merge( self::HTTPS, array( 'uploads-https' ) ), true ) && $one['ok'] && ! $one['undone'] ? time() : $one['undone'];
				}
				return self::undone( $n, $r['message'], $log );
			}
			if ( 'cache-no-php' === $line['fix'] ) {
				$r = GuardNgin_Cache_Rule::open( $line['new']['folders'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( in_array( $line['fix'], array( 'config-rights', 'file-rights' ), true ) ) {
				$r = GuardNgin_Rights::undo( $line['old'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( 'aios-keys' === $line['fix'] ) {
				$r = GuardNgin_Login_Keys::on( (int) $line['old']['next'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane log
			if ( GuardNgin_Old_Ini::FIX === $line['fix'] ) {
				$r = GuardNgin_Old_Ini::undo( $line['old']['files'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( GuardNgin_Leftovers::FIX === $line['fix'] ) {
				$r = GuardNgin_Leftovers::undo( $line['old']['files'] );
				if ( ! $r['ok'] || ! $r['open'] ) {
					return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
				}
				// The line stays open for the others: their copies are still there, and only this line leads to them.
				$log[ $n ]['old']['files'] = $r['open'];
				$log[ $n ]['message']     .= ' Undo of ' . wp_date( 'Y-m-d' ) . ': ' . $r['message'];
				self::end( $log[ $n ], array( 'undone' ), array( array( 'Taken back, but not for all files: ' . $all[ $line['fix'] ]['title'], array( 'by' => self::who() ) ) ) ); // lane kill
				self::tell( $key );
				return array( 'ok' => true, 'message' => $r['message'] );
			}
			// lane memory
			if ( GuardNgin_Memory::FIX === $line['fix'] ) {
				$r = GuardNgin_Memory::undo();
				$r = $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
				GuardNgin_Memory::tell( $line['new']['was'] );
				GuardNgin_Memory::look();
				return $r;
			}
			// lane values
			if ( GuardNgin_Values::FIX === $line['fix'] ) {
				$r = GuardNgin_Values::undo( $line['new'] );
				$r = $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
				GuardNgin_Values::look();
				return $r;
			}
			if ( in_array( $line['fix'], self::FILES, true ) ) {
				$r = 'close-includes' === $line['fix'] ? GuardNgin_Includes::open() : ( GuardNgin_Logs::FIX === $line['fix'] ? GuardNgin_Logs::open() : GuardNgin_Headers::undo( $line['fix'] ) ); // lane log: close-logs
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane calm.
			if ( in_array( $line['fix'], array( 'copies-close', 'rocket-cdn-off', 'gallery-defer' ), true ) ) {
				$r = 'copies-close' === $line['fix'] ? GuardNgin_Aios_Copies::open( $line['new']['folders'] ) : ( 'gallery-defer' === $line['fix'] ? GuardNgin_Rocket_Look::gallery_on( $line['old'] ) : GuardNgin_Rocket_Look::cdn_on( $line['old'] ) );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane 170
			if ( 'suspect' === $line['fix'] ) {
				$r = GuardNgin_Suspect::open( $line['old'], $line['new'] );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane rocket-own
			if ( isset( GuardNgin_Rocket_Own::SETS[ $line['fix'] ] ) ) {
				$r = GuardNgin_Rocket_Own::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane lost
			if ( GuardNgin_Found_Image::FIX === $line['fix'] ) {
				$r = GuardNgin_Found_Image::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane maintenance
			if ( GuardNgin_Maintenance::FIX === $line['fix'] ) {
				$r = GuardNgin_Maintenance::undo();
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane redirect.
			if ( 0 === strpos( $line['fix'], 'redirect-' ) ) {
				$r = 'redirect-move' === $line['fix'] ? GuardNgin_Redirect_Move::undo() : GuardNgin_Redirect_Care::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane copyright-year
			if ( GuardNgin_Year::FIX === $line['fix'] ) {
				$r = GuardNgin_Year::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane names
			if ( GuardNgin_Editor::FIX === $line['fix'] ) {
				$r = GuardNgin_Editor_Off::undo();
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( GuardNgin_Names::FIX === $line['fix'] ) {
				$r = GuardNgin_Names::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			// lane less-notices
			if ( GuardNgin_Comments_Close::FIX === $line['fix'] ) {
				$r = GuardNgin_Comments_Close::undo( $line );
				return $r['ok'] ? self::undone( $n, $r['message'] ) : $r;
			}
			if ( 'known-admin' === $line['fix'] ) {
				$out  = array_map( 'strtolower', (array) $line['new']['login'] );
				$list = array();
				foreach ( (array) GuardNgin_Settings::get( 'approved_admins' ) as $login ) {
					if ( ! in_array( strtolower( $login ), $out, true ) ) {
						$list[] = $login;
					}
				}
				GuardNgin_Settings::save( array( 'approved_admins' => $list ) );
				$r = self::undone( $n, 'Not known any more: ' . implode( ', ', (array) $line['new']['login'] ) . '.' );
				self::changed_now(); // lane kill
				return $r + array( 'now' => true );
			}
			foreach ( $line['new'] as $option => $value ) {
				if ( (string) get_option( $option ) !== (string) $value ) {
					return array( 'ok' => false, 'message' => 'The setting ' . $option . ' was changed again after this fix. Nothing was put back.' );
				}
			}
			foreach ( $line['old'] as $option => $value ) {
				update_option( $option, $value );
			}
			return self::undone( $n, 'The old value is back.' . ( 'comments-off' === $line['fix'] ? GuardNgin_Comments::between( $line ) : '' ) ); // lane calm.
		}
		return array( 'ok' => false, 'message' => 'Not found in the log.' );
	}

	/**
	 * Write down that a fix was taken back. It does not come back by itself.
	 *
	 * @param int    $n       Place in the log.
	 * @param string $message Text for the person.
	 * @param array  $log     The log, when more lines of it change. Null = as it is.
	 * @return array ok, message.
	 */
	private static function undone( $n, $message, $log = null ) {
		if ( null === $log ) {
			$log = self::log();
			if ( ! empty( $log[ $n ]['undone'] ) ) {
				return array( 'ok' => true, 'message' => $message ); // lane undo-end: taken_back() wrote it down already, right before the copy went.
			}
		}
		$log[ $n ]['undone'] = time();
		$id                  = $log[ $n ]['fix'];
		// lane kill: GuardNgin_Rules remembers the rules in uploads/.htaccess by itself now. A name is taken back only for one person.
		$why = isset( self::RULES[ $id ] ) || GuardNgin_Names::FIX === $id ? '' : 'undone';
		self::end( $log[ $n ], array( $why ), array( array( 'Taken back: ' . self::all()[ $id ]['title'], array( 'by' => self::who() ) ) ), $log );
		self::tell( $log[ $n ]['key'] );
		return array( 'ok' => true, 'message' => $message );
	}

	/**
	 * join 160: an Undo over several requests put nothing back. The line in History was "taken back" from its start on. Now its button is
	 * there again. GuardNgin still does not do the change again by itself: nobody wanted it.
	 *
	 * @param string $id   Fix.
	 * @param int    $time When was the change?
	 */
	public static function not_back( $id, $time ) {
		$log = self::log();
		foreach ( array_reverse( array_keys( $log ) ) as $n ) {
			if ( $id === $log[ $n ]['fix'] && $log[ $n ]['undone'] && abs( $log[ $n ]['time'] - $time ) <= 5 * MINUTE_IN_SECONDS ) {
				$log[ $n ]['undone'] = 0;
				update_option( self::LOG, $log, false );
				return;
			}
		}
	}

	/**
	 * Lane clean: a person says that old enquiries were deleted in Form Vault on purpose, and why.
	 *
	 * @param string $slug Name in the list.
	 * @param string $mark Which ones: the checksum on the page.
	 * @param string $why  Reason.
	 * @return array ok, message, key of the line in History.
	 */
	public static function meant( $slug, $mark, $why ) {
		if ( GuardNgin_Runner::readonly() || ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$r = GuardNgin_Clean_Moved::confirm( $slug, $mark, $why );
		if ( ! $r['ok'] ) {
			return $r;
		}
		$line = array_merge( self::line( GuardNgin_Clean_Moved::MEANT ), array( 'ok' => true, 'message' => $r['say'], 'old' => array(), 'new' => $r['new'] ) );
		self::write( $line );
		GuardNgin_Events::add( 'fix', $line['fix'], 'info', self::all()[ $line['fix'] ]['title'], array( 'ok' => true, 'by' => $line['by'], 'message' => $r['say'] ) );
		return array( 'ok' => true, 'message' => $r['message'], 'key' => $line['key'] );
	}

	/**
	 * Lane clean: the timer brought an Undo to its end.
	 *
	 * @param string $key Key of the line.
	 */
	public static function taken_back( $key ) {
		$n = array_search( $key, array_column( self::log(), 'key' ), true );
		false === $n || self::undone( $n, '' );
	}

	/**
	 * The import of old enquiries is not over when PHP stops: a timer goes on. So its line in the log is not a failure yet. The same
	 * for a test in several requests. When its next step never came, the line does not know that.
	 *
	 * @param array $line Line.
	 * @return string What a person reads then. Empty = the line says it itself.
	 */
	public static function unfinished( $line ) {
		// lane standard.
		if ( ! empty( $line['half'] ) && GuardNgin_Standard::has( $line['fix'] ) ) {
			return 'Not finished yet. It goes on by itself in some minutes.';
		}
		// lane cache.
		if ( 0 === strpos( $line['fix'], 'cache-swap' ) ) {
			return $line['ok'] && ! $line['undone'] && null === $line['old'] && GuardNgin_Cache_Swap::is_open() ? 'Not finished yet. ' . GuardNgin_Cache_Swap::goes_on() : '';
		}
		// end of lane cache.
		if ( 0 === strpos( $line['fix'], GuardNgin_Security_Swap::FIX ) ) { // lane security-switch
			return $line['ok'] && ! $line['undone'] && null === $line['old'] && GuardNgin_Security_Swap::is_open() ? 'Not finished yet. ' . GuardNgin_Security_Swap::goes_on() : '';
		}
		// lane clean.
		if ( '' !== GuardNgin_Clean_List::slug( $line['fix'] ) ) {
			return $line['undone'] ? '' : GuardNgin_Clean::unfinished( $line );
		}
		if ( ! empty( $line['half'] ) ) {
			return GuardNgin_Steps::going() === $line['fix'] ? 'Not finished yet. ' . $line['message'] : 'The test was interrupted. ' . self::AGAIN;
		}
		$is = 'vault-import' === $line['fix'] && ! $line['ok'] && null === $line['new'] && GuardNgin_Vault::state( 'import' );
		return $is ? 'Not finished yet. ' . GuardNgin_Vault_Link::goes_on() : '';
	}

	// lane cache.
	/**
	 * Is the time over in which this could be taken back? Then there is no button for it.
	 *
	 * @param array $line Line.
	 * @return bool
	 */
	public static function is_over( $line ) {
		if ( 0 === strpos( $line['fix'], GuardNgin_Security_Swap::FIX ) ) { // lane security-switch
			return ! GuardNgin_Security_Swap::can_undo( $line['time'] );
		}
		// Before that came All-In-One Security alone. Without it nothing protects the website now: Undo of the change itself brings the old one back.
		if ( ( GuardNgin_Security_Swap::FIRST === $line['fix'] && GuardNgin_Security_Swap::instead() ) || ( 'standard-firewall' === $line['fix'] && GuardNgin_Security_Swap::instead( $line['time'] ) ) ) {
			return true;
		}
		return 0 === strpos( $line['fix'], 'cache-swap' ) && ! GuardNgin_Cache_Swap::can_undo( $line['time'] );
	}
	// end of lane cache.

	/**
	 * Plugins that GuardNgin itself switched off, and that Undo needs. Nobody is told to delete one before its time is over, and whoever
	 * deletes plugins that are off has to leave these out.
	 *
	 * @return int[] Folder/file.php => until when. Only times in the future.
	 */
	public static function kept() {
		$out   = GuardNgin_Cache_Swap::kept();
		$class = GuardNgin_Standard::profile( 'login' );
		$login = $class ? array( $class::OLD ) : array();
		$add   = static function ( $list, $time ) use ( &$out ) {
			foreach ( $list as $file ) {
				$out[ $file ] = max( isset( $out[ $file ] ) ? $out[ $file ] : 0, $time + self::KEPT );
			}
		};
		foreach ( self::log() as $line ) {
			if ( ! $line['ok'] || $line['undone'] ) {
				continue;
			}
			if ( 'standard-login' === $line['fix'] && ! empty( $line['old']['old'] ) ) {
				$add( $login, $line['time'] );
			} elseif ( 'vault-import' === $line['fix'] ) {
				$add( array_filter( (array) GuardNgin_Vault::state( 'old' ) ), $line['time'] );
			} elseif ( 'redirect-move' === $line['fix'] && GuardNgin_Redirect_Move::waits() ) {
				$add( array( GuardNgin_Redirect_Move::PLUGIN ), time() - self::KEPT + DAY_IN_SECONDS ); // lane 156: until its addresses are tested.
			}
		}
		if ( GuardNgin_Standard::busy( 'login' ) ) {
			$add( $login, time() ); // The way back can come in the next request.
		}
		return array_filter(
			$out,
			static function ( $until ) {
				return $until > time();
			}
		);
	}

	// lane 156.

	/** UpdraftPlus makes a backup every two weeks. @return array */
	private static function do_weekly_backup( $auto ) {
		return GuardNgin_Goes_Backup::set( $auto );
	}
	// end of lane 156.

	/**
	 * Fixes done, oldest first.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Change options and remember the old values.
	 *
	 * @param array  $new     Option => value.
	 * @param string $message Text for the log.
	 * @return array
	 */
	private static function options( $new, $message ) {
		$old = array();
		try {
			foreach ( $new as $option => $value ) {
				$old[ $option ] = get_option( $option );
				update_option( $option, $value );
				if ( (string) get_option( $option ) !== (string) $value ) {
					throw new RuntimeException( 'WordPress did not keep the new value of ' . $option . '.' );
				}
			}
		} catch ( Throwable $e ) {
			// All or nothing. A setting that refuses the new value may refuse the old one too.
			foreach ( $old as $option => $value ) {
				if ( get_option( $option ) !== $value ) {
					update_option( $option, $value );
				}
			}
			return array( 'ok' => false, 'message' => GuardNgin_Text::short( $e->getMessage() ) );
		}
		return array( 'ok' => true, 'message' => $message, 'old' => $old, 'new' => $new );
	}

	/** Lane clean: a person keeps ManageWP. @return array */
	private static function do_managewp_keep() {
		return GuardNgin_Clean::keep_worker();
	}

	/** Expired transients. @return array */
	private static function do_expired_transients() {
		$before = GuardNgin_Tools::expired_transients();
		delete_expired_transients( true );
		$n = $before - GuardNgin_Tools::expired_transients();
		return $n > 0
			? array( 'ok' => true, 'message' => 'Deleted ' . $n . ' expired entries.' )
			: array( 'ok' => true, 'message' => 'WordPress has deleted the expired data already.', 'none' => true );
	}

	/**
	 * Page cache, minified files and Divi CSS belong together: clearing only one breaks the look.
	 *
	 * @param bool $auto Nobody pressed a button.
	 * @param bool $look Open the home page afterwards? Not in the middle of another change: its own test must come first, in the same request.
	 * @return array
	 */
	public static function do_rocket_bloat( $auto = false, $look = true ) {
		if ( ! function_exists( 'rocket_clean_domain' ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket is not active.' );
		}
		// Saved pages link these files. When PHP stops half-way, a later request clears the pages: GuardNgin_Schedule::finish_clearing().
		update_option( GuardNgin_Schedule::CLEARING, time() . '|0', true );
		self::rocket_pages();
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'do_remove_static_resources' ) ) {
			ET_Core_PageResource::do_remove_static_resources( 'all', 'all' );
		}
		if ( function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
		}
		// Again: a visitor can have opened a page in between.
		self::rocket_pages();
		$lost = $look && GuardNgin_Job::left() > 12 && self::lost_file();
		// Seen on a real website: saved pages named files that were gone. Without them a page has no look, and each one costs seconds.
		$lost && self::rocket_pages();
		delete_option( GuardNgin_Schedule::CLEARING );
		return array( 'ok' => true, 'message' => 'The cache is cleared. It fills again by itself.' . ( $lost ? ' The new home page named a file that was not there, so the saved pages were cleared once more.' : '' ) );
	}

	/**
	 * Does the home page name a file of WP Rocket that is not there? One look, as a visitor.
	 *
	 * @return bool False also when the home page gives no answer.
	 */
	private static function lost_file() {
		$r = GuardNgin_Tools::get( home_url( '/' ), array( 'timeout' => 10 ) );
		if ( 200 !== $r['code'] || ! preg_match_all( '~["\']([^"\'\s]+/cache/min/[^"\'\s]+\.(?:css|js)(?:\?[^"\'\s]*)?)["\']~', $r['body'], $m ) ) {
			return false;
		}
		foreach ( array_slice( array_unique( $m[1] ), 0, 6 ) as $file ) {
			$file = WP_Http::make_absolute_url( html_entity_decode( $file, ENT_QUOTES, 'UTF-8' ), home_url( '/' ) );
			if ( GuardNgin_Job::left() < 6 ) {
				break;
			}
			if ( GuardNgin_Tools::same_site( $file ) && 200 !== GuardNgin_Tools::get( $file, array( 'timeout' => 5, 'limit_response_size' => 1024 ) )['code'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The saved pages of WP Rocket. It does this once in a request and then never again, so its note of the first time goes.
	 * It also remembers which folders there were the first time: a folder that a visitor makes in between would stay.
	 */
	public static function rocket_pages() {
		unset( $GLOBALS['wp_actions']['rocket_after_clean_domain'] );
		if ( function_exists( '_rocket_get_cache_dirs' ) ) {
			_rocket_get_cache_dirs( '', '', true );
		}
		rocket_clean_domain();
	}

	/** The form keys in the saved pages are old. The CSS files are still right. @return array */
	private static function do_cache_keys() {
		if ( ! function_exists( 'rocket_clean_domain' ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket is not active.' );
		}
		// No mark for finish_clearing(), which runs in the request of a visitor: the pages still work, only their forms do
		// not. When PHP stops here, the timer does it again: GuardNgin_Schedule::new_keys().
		self::rocket_pages();
		return array( 'ok' => true, 'message' => 'The login keys of WordPress changed, so the page cache was cleared: saved pages had old form keys. It fills again by itself.' );
	}

	/**
	 * Is this a safe role for new users? Only the three known roles with real power are corrected by themselves. A site
	 * can give its new users the role author or contributor on purpose, so that is a recommendation.
	 *
	 * @param string $role Role.
	 * @return string ok, fix, tip or ask.
	 */
	public static function judge_role( $role ) {
		if ( in_array( $role, array( 'subscriber', 'customer' ), true ) ) {
			return 'ok';
		}
		if ( in_array( $role, array( 'administrator', 'editor', 'shop_manager' ), true ) ) {
			return 'fix';
		}
		return in_array( $role, array( 'author', 'contributor' ), true ) ? 'tip' : 'ask';
	}

	/**
	 * reSmush.it. Only switched off: the plugin, its settings and its files stay.
	 *
	 * @return array
	 */
	private static function do_resmushit_off() {
		$file = array_search( 'reSmush.it', GuardNgin_Pictures::others(), true );
		if ( ! $file ) {
			return array( 'ok' => false, 'message' => 'reSmush.it is not active.' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( is_plugin_active_for_network( $file ) ) {
			return array( 'ok' => false, 'message' => 'reSmush.it is active for the whole network. Switch it off in the network admin.' );
		}
		$is = GuardNgin_Plugin_List::change(
			static function () use ( $file ) {
				deactivate_plugins( $file );
			}
		);
		return is_plugin_active( $file )
			? array( 'ok' => false, 'message' => trim( $is['stop'] . ' reSmush.it is still active.' ) )
			: array( 'ok' => true, 'message' => 'reSmush.it is off. Nothing was deleted. To go back, activate it under Plugins.' );
	}

	/** Default role. @return array */
	private static function do_default_role() {
		if ( 'fix' !== self::judge_role( (string) get_option( 'default_role' ) ) ) {
			return array( 'ok' => false, 'message' => 'Only administrator, editor and shop manager are corrected. For another role a person must decide.' );
		}
		$role = class_exists( 'WooCommerce' ) && get_role( 'customer' ) ? 'customer' : 'subscriber';
		return self::options( array( 'default_role' => $role ), 'Default role is now ' . $role . '.' );
	}

	/**
	 * Comments.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_comments_off( $auto ) {
		return self::options( ...GuardNgin_Comments::off( $auto ) ); // lane calm: by itself only where nobody uses them.
	}

	/** lane less-notices. A person closes comments under what is here already. @return array */
	private static function do_comments_close() {
		return GuardNgin_Comments_Close::close( array( __CLASS__, 'note' ) );
	}

	/** lane calm. Copies of All-In-One Security. @return array */
	private static function do_copies_close() {
		return GuardNgin_Aios_Copies::close();
	}

	/** RocketCDN. @return array */
	private static function do_rocket_cdn_off() {
		return GuardNgin_Rocket_Look::cdn_off();
	}

	/**
	 * lane rocket-own.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_rocket_combine( $auto ) {
		return GuardNgin_Rocket_Own::set( 'rocket-combine', $auto );
	}

	/**
	 * lane rocket-own.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_rocket_sizes( $auto ) {
		return GuardNgin_Rocket_Own::set( 'rocket-sizes', $auto );
	}

	/** lane rocket-own. @return array */
	private static function do_rocket_phones() {
		return GuardNgin_Rocket_Own::set( 'rocket-phones' );
	}

	/** Divi galleries. @return array */
	private static function do_gallery_defer() {
		return GuardNgin_Rocket_Look::gallery_off();
	}

	/** Search engines may show the website. The saved pages are made new, see GuardNgin_Output::init(). @return array */
	private static function do_search_on() {
		return self::options( array( 'blog_public' => '1' ), 'Google may show this website now. It can take some days until it does.' );
	}

	/** Own files over https, see GuardNgin_Output_Fix. @return array */
	private static function do_https_files() {
		return GuardNgin_Output_Fix::https();
	}

	/** Larger letters and names for screen readers, see GuardNgin_Output_Fix. @return array */
	private static function do_access_help() { // lane zoom.
		return GuardNgin_Output_Fix::access();
	}

	/** The spam check that no form uses, see GuardNgin_Output_Fix. @return array */
	private static function do_robot_off() { // lane zoom.
		return GuardNgin_Output_Fix::robot();
	}

	/** The first part of the home page, see GuardNgin_Output_Fix. @return array */
	private static function do_still_start() {
		return GuardNgin_Output_Fix::start_still();
	}

	/** Videos, see GuardNgin_Output_Fix. @return array */
	private static function do_videos_later() {
		return GuardNgin_Output_Fix::later();
	}

	/** The privacy policy page, see GuardNgin_Privacy. @return array */
	private static function do_privacy_page() {
		$r = GuardNgin_Privacy::choose();
		return isset( $r['new'] ) ? self::options( $r['new'], $r['message'] ) : $r;
	}

	/** Registration. @return array */
	private static function do_registration_off() {
		return self::options( array( 'users_can_register' => '0' ), 'Registration is off.' );
	}

	/**
	 * No PHP in uploads.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_uploads_no_php( $auto ) {
		return GuardNgin_Rules::add_php( $auto );
	}

	/** http leads to https in uploads too. @return array */
	private static function do_uploads_https() {
		return GuardNgin_Rules::add_https();
	}

	/**
	 * No PHP in the folders of a cache.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_cache_no_php( $auto ) {
		return GuardNgin_Cache_Rule::close( $auto );
	}

	/** wp-config.php and its copies. @return array */
	private static function do_config_rights() {
		return GuardNgin_Rights::close_config();
	}

	/**
	 * Files that others may change.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_file_rights( $auto ) {
		return GuardNgin_Rights::tighten( $auto );
	}

	/**
	 * The rule for WebP goes out.
	 *
	 * @param bool $auto The check has seen an old browser get WebP right now. After a click nobody knows whether that is still so.
	 * @return array
	 */
	private static function do_webp_out( $auto ) {
		$r = GuardNgin_Rules::undo( 'webp', 'cache' );
		return $r['ok'] ? array( 'ok' => true, 'message' => ( $auto ? GuardNgin_Rules::MIXED . ' ' : '' ) . $r['message'] ) : $r;
	}

	/**
	 * WebP copies.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_webp_rule( $auto ) {
		return GuardNgin_Rules::add_webp( $auto );
	}

	/** Install Form Vault. */
	private static function do_vault_install() {
		return GuardNgin_Vault_Install::install();
	}

	/** Lane back: nobody wants it here. @return array */
	private static function do_vault_leave() {
		return GuardNgin_Return_Work::leave( 'vault' );
	}

	/** Lane sells: a person says that people can buy here. @return array */
	private static function do_sells_yes() {
		return GuardNgin_Sells::answer( 'yes' );
	}

	/** Lane sells: a person says that the website only shows products. @return array */
	private static function do_sells_no() {
		return GuardNgin_Sells::answer( 'no' );
	}

	/** Move the enquiries of the old plugins into Form Vault. */
	private static function do_vault_import() {
		return GuardNgin_Vault_Work::start();
	}

	/** The client knows about the enquiries that were not sent by email. */
	private static function do_vault_told() {
		return GuardNgin_Vault_Work::told();
	}

	/** Somebody looked at the enquiries of which one email failed and another one went out. */
	private static function do_vault_partly_told() {
		return GuardNgin_Vault_Work::told( 'partly' );
	}

	/** The same for those from before GuardNgin. */
	private static function do_vault_past_told() {
		return GuardNgin_Vault_Work::told( 'past' );
	}

	/** lane 155. The full mailbox has space again. */
	private static function do_mailbox_space() {
		return GuardNgin_Mail_Why::space();
	}

	/** The three answers of a person: did the test email arrive? */
	private static function do_email_inbox() {
		return GuardNgin_Way::say( 'email-inbox' );
	}

	/** See do_email_inbox(). */
	private static function do_email_spam() {
		return GuardNgin_Way::say( 'email-spam' );
	}

	/** See do_email_inbox(). */
	private static function do_email_nothing() {
		return GuardNgin_Way::say( 'email-nothing' );
	}

	/** Files of visitors: nobody opens them from outside. @return array */
	private static function do_visitor_files() {
		return GuardNgin_Tidy::close();
	}

	/** Copies that WP-CLI keeps in the home folder. @return array */
	private static function do_old_downloads() {
		return GuardNgin_Tidy::drop_downloads();
	}

	/**
	 * The login keys do not change any more.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_aios_keys( $auto ) {
		return GuardNgin_Login_Keys::off( $auto );
	}

	/** lane memory: pages for visitors have too little. @return array */
	private static function do_more_memory() {
		return GuardNgin_Memory::raise();
	}

	/** lane names: the editor for files in wp-admin. @return array */
	private static function do_editor_off() {
		return GuardNgin_Editor_Off::off();
	}

	/** lane names: login names that visitors can read. @return array */
	private static function do_public_name() {
		return GuardNgin_Names::change();
	}

	/**
	 * lane copyright-year: an old year in the copyright line.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	private static function do_copyright_year( $auto ) {
		return GuardNgin_Year::change( $auto );
	}

	/** lane values: PHP values that are too low. @return array */
	private static function do_raise_values() {
		return GuardNgin_Values::raise();
	}

	/** Files that PHP and OpenSSL left in the folders of WordPress. @return array */
	private static function do_known_files() {
		return GuardNgin_Leftovers::delete();
	}

	/** lane log: see GuardNgin_Old_Ini. @return array */
	private static function do_old_php_ini() {
		return GuardNgin_Old_Ini::delete();
	}

	/** lane log: logs of PHP errors that visitors can open. @return array */
	private static function do_close_logs() {
		return GuardNgin_Logs::close();
	}

	/** Tables of the old type. @return array */
	private static function do_innodb() {
		return GuardNgin_Tidy::to_innodb();
	}

	/** Addresses with https. @return array */
	private static function do_https_address() {
		return GuardNgin_Https::addresses();
	}

	/** Lists of WP Rocket with http. @return array */
	private static function do_rocket_lists() {
		return GuardNgin_Https::rocket_lists();
	}

	/** http leads to https. @return array */
	private static function do_force_https() {
		return GuardNgin_Https::rule();
	}

	/** Version of PHP. @return array */
	private static function do_hide_php() {
		return GuardNgin_Headers::hide_php();
	}

	/** HSTS, one step. @return array */
	private static function do_hsts() {
		return GuardNgin_Headers::hsts();
	}

	/** The end of HSTS. @return array */
	private static function do_hsts_end() {
		return GuardNgin_Headers::hsts_end();
	}

	/** PHP files in wp-includes. @return array */
	private static function do_close_includes() {
		return GuardNgin_Includes::close();
	}

	/** Old logins. @return array */
	private static function do_end_old_logins() {
		return GuardNgin_Logins::end();
	}

	// lane cache.
	/** The newest backup is damaged, old, or missing. @return array */
	private static function do_backup_new( $auto ) {
		return GuardNgin_Backup_New::start( $auto );
	}

	/** Another cache plugin. @return array */
	private static function do_cache_swap( $auto ) {
		return GuardNgin_Cache_Swap::start( GuardNgin_Cache_Swap::FIX, $auto ); // lane cache-only: also by itself.
	}

	/** Lane back. @return array */
	private static function do_cache_swap_on() {
		return GuardNgin_Cache_Swap::start( GuardNgin_Cache_Swap::ON );
	}

	/** lane security-switch. @return array */
	private static function do_security_swap( $auto ) {
		return GuardNgin_Security_Swap::start( GuardNgin_Security_Swap::FIX, $auto );
	}

	/** lane security-switch. @return array */
	private static function do_security_swap_yes() {
		return GuardNgin_Security_Swap::start( GuardNgin_Security_Swap::ASK, false );
	}

	/** A person has looked at what GuardNgin set by itself. @return array */
	private static function do_rocket_looked() {
		$is = class_exists( 'GuardNgin_Standard', false ) && null !== GuardNgin_Standard::profile( 'rocket' );
		return $is ? GuardNgin_Standard_Rocket::looked() : array( 'ok' => false, 'message' => 'This point is not there any more. Load the page again.' );
	}

	/** The same in a shop with an object cache. @return array */
	private static function do_cache_swap_shop() {
		return GuardNgin_Cache_Swap::start( GuardNgin_Cache_Swap::SHOP );
	}
	// end of lane cache.

	/** lane backup: old backup files. Only old_backups() starts this. @return array */
	private static function do_backup_old_files() {
		GuardNgin_Runner::load( 'backup' );
		return GuardNgin_Backup_Old::delete();
	}

	/** lane redirect: old addresses. @return array */
	private static function do_redirect_found() {
		return GuardNgin_Redirect_Care::make();
	}

	/** lane redirect: chains and circles. @return array */
	private static function do_redirect_tidy() {
		return GuardNgin_Redirect_Care::tidy_now();
	}

	/** lane 155: a person says yes again after new security keys. @return array */
	private static function do_redirect_okay() {
		return GuardNgin_Redirect_Care::okay();
	}

	/** lane maintenance: the page that visitors see during an update. @param bool $auto No click. @return array */
	private static function do_update_page( $auto = false ) {
		return GuardNgin_Maintenance::write( $auto );
	}

	/** lane 170: the button "I think this website was hacked". @return array */
	private static function do_suspect() {
		return GuardNgin_Suspect::lock();
	}

	/** lane lost. @return array */
	private static function do_image_use() {
		return GuardNgin_Found_Image::take();
	}

	/** lane redirect: from the plugin Redirection. @return array */
	private static function do_redirect_move() {
		return GuardNgin_Redirect_Move::go();
	}

	/** lane sender: the envelope sender. @return array */
	private static function do_sender_own() {
		return GuardNgin_Sender_Look::go();
	}

	/** Empty files. Each one is looked at again right before it goes. @return array */
	private static function do_empty_temp_files() {
		$list = GuardNgin_Tools::empty_leftovers();
		if ( ! $list ) {
			return array( 'ok' => false, 'message' => 'GuardNgin found no empty leftover files. Nothing was deleted.', 'later' => true );
		}
		GuardNgin_Runner::load( 'backup' );
		if ( GuardNgin_Check_Backup::last_complete() < time() - 40 * DAY_IN_SECONDS ) {
			return array( 'ok' => false, 'message' => 'No complete backup of the last 40 days, so nothing was deleted.', 'later' => true );
		}
		$gone = array();
		foreach ( $list as $file ) {
			clearstatcache( true, $file );
			if ( is_file( $file ) && ! is_link( $file ) && 0 === filesize( $file ) && wp_delete_file( $file ) !== false && ! file_exists( $file ) ) {
				$gone[] = GuardNgin_Tools::short( $file );
			}
		}
		return array( 'ok' => (bool) $gone, 'message' => $gone ? 'Deleted ' . count( $gone ) . ' empty files: ' . GuardNgin_Tools::join( $gone, 20 ) : 'No file could be deleted. The hosting company may own them.' );
	}
}
