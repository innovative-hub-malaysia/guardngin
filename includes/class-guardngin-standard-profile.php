<?php
/**
 * What GuardNgin_Standard has to know about one plugin: which settings it has, what we want them to be, and how to read and write
 * them. One class for each plugin.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Standard_Profile
 */
abstract class GuardNgin_Standard_Profile {

	/**
	 * Name of the plugin, as a person knows it.
	 *
	 * @return string
	 */
	abstract public static function name();

	/**
	 * GuardNgin has installed the plugin and switches it on, in this request.
	 *
	 * @param bool $done False = right before that, true = right after it.
	 */
	public static function arrive( $done ) {}

	/**
	 * A person takes the installation back, and GuardNgin switches the plugin off now, without the clean-up of the plugin itself. Take
	 * away what must not stay without it, such as lines in .htaccess and timers.
	 *
	 * @return string Empty = done. Else a sentence why it must stay on.
	 */
	public static function leave() {
		return '';
	}

	/**
	 * What the button for all settings together does, for the button and for History.
	 *
	 * @return string
	 */
	public static function title() {
		return 'Set ' . static::name() . ' as in the standard';
	}

	/**
	 * Title and text of the point about what GuardNgin sets by itself, when a list of settings says too little.
	 *
	 * @return array Empty = the list.
	 */
	public static function point() {
		return array();
	}

	/**
	 * The settings, in the order in which they are set. Name => array(
	 *   want  => the value we want,
	 *   words => what it is, as a short part of a sentence: "lock the login after 5 wrong passwords",
	 *   why   => one sentence: why we want it so,
	 *   kind  => safe: it only makes the website safer, and no visitor and no editor notices it. GuardNgin sets it by itself, everywhere.
	 *            new: GuardNgin sets it by itself where it has installed the plugin, or nobody has ever set it up. Else a person decides.
	 *            click: it can change what a visitor sees, or lock somebody out. Always a person.
	 *            show: only say it,
	 *   step  => settings with the same word here are set and tested together. Without it: each one alone,
	 *   more  => for "click": the word of its button, see buttons(). Without it the button for all others does it too,
	 *   ends  => it counts only while something is true, such as "nobody can register here". GuardNgin takes its own one back after that, also
	 *            when a person has clicked for it. The profile does that: then the setting is there with another "want" and an automatic button,
	 *   stays => for "safe": when a person changes it, it stays like that from the first time on,
	 *   always => for "click": say it every time. It is not taken for the wish of a person when somebody has changed it,
	 *   good  => optional function( $is ): is this value good too? Without it only "want" is,
	 *   to    => optional function( $is ): the new value, made from the old one, such as a list with one line more. Not "want" then,
	 *   say   => optional function( $value ): a value in words. Without it: on, off, or the value,
	 * ).
	 *
	 * Never a setting with a key, a password or an email address: the values are kept in the database, and History shows them.
	 *
	 * @return array
	 */
	abstract public static function settings();

	/**
	 * Is this plugin as it was right after the installation, so that nobody has chosen its settings?
	 *
	 * @return bool False when it is not sure.
	 */
	public static function fresh() {
		return false;
	}

	/**
	 * Read settings as they are saved now, never from the memory of this request.
	 *
	 * @param array $names Names. Also ones that are not in settings() any more.
	 * @return array Name => value. Null = it cannot be read: then nothing is said about it and nothing is changed.
	 */
	abstract public static function read( $names );

	/**
	 * Write settings. Read all others again right before it, so that a change of somebody else in this second stays.
	 *
	 * @param array $values Name => value.
	 */
	abstract public static function write( $values );

	/**
	 * Which of these has a person saved while GuardNgin was at it? They stay, and that is no failure. Only a plugin that keeps a value exactly as
	 * it is written can say this.
	 *
	 * @param array $is   Name => value that stands there now.
	 * @param array $open The work: old, new = name => value.
	 * @return array Names.
	 */
	public static function theirs( $is, $open ) {
		return array();
	}

	/**
	 * Why can GuardNgin not read or change this plugin now?
	 *
	 * @return string Empty = it can. Else a sentence, such as "WP Rocket is not active."
	 */
	abstract public static function ready();

	/**
	 * Is it safe to write these values? For what can stop the whole website before any PHP runs, such as new lines in .htaccess:
	 * try them in a folder of their own first, see GuardNgin_Htaccess::try_lines(). Nothing brings the website back when PHP is
	 * killed right after such a change.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => new value.
	 * @return string Empty = yes. Else a sentence why not: then this step is left out. GuardNgin_Standard::SILENT = there was no
	 *                answer, try it again another day.
	 */
	public static function before( $names, $new ) {
		return '';
	}

	/**
	 * What belongs to a change of these settings: rewrite .htaccess, clear the page cache. Also after the old values came back, and
	 * once more when PHP was killed in it.
	 *
	 * @param array $names Names.
	 */
	public static function after( $names ) {}

	/**
	 * Lane back: settings that are on, and what they have written outside the database is gone. A plugin takes that away when it is switched
	 * off.
	 *
	 * @param array $is Name => value.
	 * @return array Names.
	 */
	public static function torn( $is ) {
		return array();
	}

	/**
	 * Seconds until the website surely works with the new values. Until then a good answer proves nothing. A server can read a
	 * new .htaccess late: 12.
	 *
	 * @param array $names Names.
	 * @return int
	 */
	public static function wait( $names ) {
		return 0;
	}

	/**
	 * The part of the checks that shows the points of this plugin, as "module:step,step" or "module". It is checked again after a work
	 * of several requests.
	 *
	 * @return string
	 */
	public static function part() {
		return '';
	}

	/**
	 * More pages that must be the same before and after. The home page, another page and the login page are always tested.
	 *
	 * @return array Addresses.
	 */
	public static function pages() {
		return array();
	}

	/**
	 * What must be found out before anything is set, with a question to the website. Only right before a work, not in every check.
	 */
	public static function prepare() {}

	/**
	 * Does GuardNgin decide about all settings of this plugin, whoever has set it? Then there is no question and no "Leave it", a change of somebody
	 * goes back with the next check, and what cannot be set is only for our team.
	 *
	 * @return bool
	 */
	public static function firm() {
		return false;
	}

	/**
	 * Only with firm(): can a visitor see these settings? Then Undo stays. What a person takes back with it does not fit this website, and GuardNgin
	 * never sets it again. A change in the plugin itself is no such word.
	 *
	 * @return bool
	 */
	public static function visible() {
		return false;
	}

	/**
	 * More points of this plugin, about something that is not a setting of the standard.
	 *
	 * @return array Items.
	 */
	public static function also() {
		return array();
	}

	/**
	 * A test of its own after the pages were good: do the settings work?
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value that must work now. After going back these are the old values.
	 * @return bool|string|null True = yes. False = no: the old values come back. "wait" = the server does not follow yet, ask again. Null = no
	 *                          answer. A sentence = no, and this is why.
	 */
	public static function test( $names, $new ) {
		return true;
	}

	/**
	 * More buttons, for settings of the kind "click" that a person decides one by one. Word => array( title => name of the action for
	 * History, why => what a person must know before the click, says => title of the point when it is another one, who => "you" when it is
	 * not only for the team, now => function: must it be done today? ).
	 *
	 * @return array
	 */
	public static function buttons() {
		return array();
	}
}
