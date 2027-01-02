<?php
/**
 * The standard settings of UpdraftPlus: a backup every two weeks, the last 4 of them kept, or 3 or 2 where there is less space. GuardNgin sets this
 * on every website and looks at it in every check, whoever has set it before or changes it later. Only what makes more or larger backups waits for
 * the space: GuardNgin_Backup_Space.
 *
 * In it are the plugins, the themes, the uploads, the must-use plugins and the database. "Any other directories found inside wp-content" is off
 * as long as everything there is known and comes back by itself. One name that nobody knows, and it is on, without what comes back.
 *
 * What stays as somebody has set it: the place where the backups go, the password for the database in a backup, the addresses of the reports, tables
 * that are not of WordPress, the folder of the backups, and settings of the paid version that are not here. Also "WordPress core": the
 * deletion of old files in the public folder looks for its way back in there, and wp-config.php is saved nowhere else.
 *
 * Files and database have the same schedule: only then UpdraftPlus puts both into one set, and only a complete set brings a website back.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-backup-space.php';
require_once __DIR__ . '/class-guardngin-backup-smaller.php';

/**
 * Class GuardNgin_Standard_Updraft
 */
class GuardNgin_Standard_Updraft extends GuardNgin_Standard_Profile {

	/** Its main file. */
	const PLUGIN = 'updraftplus/updraftplus.php';

	/** The two schedules: setting => timer. */
	const TIMERS = array(
		'updraft_interval'          => 'updraft_backup',
		'updraft_interval_database' => 'updraft_backup_database',
	);

	/** What UpdraftPlus leaves out of the part "others", as long as nobody has changed it. */
	const SKIP = 'upgrade,cache,updraft,backup*,*backups,mysql.sql,debug.log';

	/**
	 * In wp-content, and never in a backup: it is made new at any time, it is a log, or it is a backup itself. The names and the stars are as
	 * UpdraftPlus reads them.
	 */
	const AGAIN = array( 'cache', 'et-cache', 'litespeed', 'boost-cache', 'wphb-cache', 'endurance-page-cache', 'upgrade', 'upgrade-temp-backup', 'updraft', 'wflogs', 'backup*', '*backups', 'mysql.sql', 'debug.log', 'error_log' );

	/** Nobody misses these either: a plugin writes them again. The pages for the maintenance and empty folders are looked at, see is_known(). */
	const KNOWN = array( 'advanced-cache.php', 'wp-rocket-config', 'guardngin' );

	/** Parts of a backup that every website has. Setting without "updraft_include_" => words. */
	const PARTS = array(
		'plugins' => 'the plugins',
		'themes'  => 'the themes',
		'uploads' => 'the images and documents',
	);

	/** Switches of UpdraftPlus that have to be off => what they do, why not. */
	const OFF = array(
		'updraft_debug_mode'         => array( 'write long logs for its developers', 'They fill the folder of the backups.' ),
		'updraft_ssl_nossl'          => array( 'send data without encryption', 'Others could read it on its way.' ),
		'updraft_ssl_useservercerts' => array( 'use the certificates of the server and not its own', 'On many servers they are old.' ),
		'updraft_ssl_disableverify'  => array( 'send data without asking who the other server is', 'It could be a wrong one.' ),
	);

	/** Not settings of UpdraftPlus: the time of the day at which a backup begins, and whether WordPress updates UpdraftPlus by itself. */
	const HOUR = 'hour-of-day';
	const SELF = 'wordpress-updates';

	/** @return string */
	public static function name() {
		return 'UpdraftPlus';
	}

	/**
	 * When does the first backup come, after GuardNgin has set UpdraftPlus up?
	 *
	 * @return string Empty when it should be there already, or when GuardNgin did not do that.
	 */
	public static function soon() {
		$is = array();
		foreach ( GuardNgin_Fix_Log::log() as $l ) {
			if ( $l['ok'] && ! $l['undone'] && $l['time'] > time() - 2 * DAY_IN_SECONDS ) {
				$is[ $l['fix'] ] = $l['new'];
			}
		}
		$at = (int) wp_next_scheduled( 'updraft_backup' );
		if ( isset( $is['standard-updraft']['updraft_interval'] ) ) {
			return $at && $at < time() + 2 * DAY_IN_SECONDS ? 'It comes by itself on ' . wp_date( 'Y-m-d H:i', $at ) . '.' : '';
		}
		return isset( $is['standard-updraft-install'] ) ? 'GuardNgin has installed UpdraftPlus and sets the schedule next. After that it comes by itself.' : '';
	}

	/** @return string */
	public static function part() {
		return 'backup';
	}

	/** @return string */
	public static function ready() {
		global $updraftplus;
		if ( ! GuardNgin_Tools::active( self::PLUGIN ) ) {
			return 'UpdraftPlus is not active.';
		}
		if ( is_multisite() ) {
			return 'The free version of UpdraftPlus is not made for a network of websites.';
		}
		return is_object( $updraftplus ) && method_exists( $updraftplus, 'schedule_backup' ) && method_exists( $updraftplus, 'schedule_backup_database' ) ? '' : 'UpdraftPlus did not start in this request, or this version works in another way.';
	}

	/** @return bool */
	public static function firm() {
		return true;
	}

	/** @return array */
	public static function settings() {
		$plan = GuardNgin_Backup_Space::plan();
		$new  = array( 'kind' => $plan['leave'] ? 'show' : 'new' );
		$time = $new + array( 'step' => 'plan', 'say' => array( 'GuardNgin_Backup_Space', 'name' ) );
		$keep = $new + array( 'step' => 'plan', 'say' => static function ( $is ) {
			return '' === $is ? 'not set' : '"' . $is . '"';
		} );
		$out  = array(
			'updraft_interval'          => array( 'want' => GuardNgin_Backup_Space::want( 'updraft_interval' ), 'words' => 'how often it saves the files', 'why' => 'Without a schedule there is no backup when it is needed. ' . $plan['leave'] ) + $time,
			'updraft_interval_database' => array( 'want' => GuardNgin_Backup_Space::want( 'updraft_interval_database' ), 'words' => 'how often it saves the database', 'why' => 'The texts, the users and the orders are in there. With the same schedule both come into one backup.' ) + $time,
			'updraft_retain'            => array( 'want' => $plan['number']['updraft_retain'], 'words' => 'backups of the files that it keeps', 'why' => 'The standard is ' . GuardNgin_Backup_Space::COPIES . ', and fewer where there is less space. More of them fill the hosting account.' ) + $keep,
			'updraft_retain_db'         => array( 'want' => $plan['number']['updraft_retain_db'], 'words' => 'backups of the database that it keeps', 'why' => 'The same number, so that files and database belong together.' ) + $keep,
			'updraft_delete_local'      => array( 'want' => '1', 'step' => 'plan', 'words' => 'delete old backups from the server', 'why' => 'Without it UpdraftPlus keeps every backup for ever, and the number above does nothing.' ) + ( GuardNgin_Backup_Space::far( false ) ? array( 'kind' => 'show' ) : $new ), // With another place it is about the copy here, and somebody can want both. After an email it would be the only copy that surely exists.
			GuardNgin_Backup_New::SPLIT => array( 'want' => (string) GuardNgin_Backup_New::split(), 'step' => 'plan', 'words' => 'largest size of a zip file in MB', 'why' => 'A small one is done before the server stops UpdraftPlus.' ) + $new,
			self::HOUR                  => array( 'step' => 'hour', 'words' => 'time at which the next backup begins', 'why' => 'By day a backup makes the website slow.', 'good' => array( __CLASS__, 'is_night' ), 'to' => static function () {
				return self::hour( GuardNgin_Backup_Space::night( time() ) );
			}, 'say' => static function ( $is ) {
				return '' === $is ? 'none' : (string) $is;
			} ) + $new,
			'updraft_service'           => array( 'want' => 'none', 'kind' => 'show', 'words' => 'also sends the backups to another place', 'why' => 'The standard keeps them on the server of the website. Whose account is it? GuardNgin never switches it off.', 'good' => static function ( $is ) {
				return ! array_diff( array_filter( (array) $is ), array( 'none' ) );
			}, 'say' => static function ( $is ) {
				return implode( ', ', array_diff( array_filter( (array) $is ), array( 'none' ) ) );
			} ),
		);
		// One that is off makes the backup larger. So it stays off where that does not fit, or nobody could measure it.
		$more = array( 'kind' => $plan['larger'] ? $new['kind'] : 'show', 'step' => 'parts' );
		$wait = $plan['larger'] ? '' : ' GuardNgin does not switch it on as long as there is too little space for it, or nobody knows how large it is.';
		foreach ( self::parts() as $part => $words ) {
			$out[ 'updraft_include_' . $part ] = array( 'want' => '1', 'words' => 'save ' . $words, 'why' => 'Without them the backup does not bring the whole website back.' . $wait ) + $more;
		}
		if ( self::strange() ) {
			$out['updraft_include_others']         = array( 'want' => '1', 'words' => 'save the other files in wp-content', 'why' => 'There is something in it that nobody knows.' . $wait ) + $more;
			$out['updraft_include_others_exclude'] = array( 'step' => 'parts', 'words' => 'leave out of the other files what comes back by itself', 'why' => 'Such as the page cache. It can be larger than the website.', 'to' => static function ( $is ) {
				$is = array_filter( array_map( 'trim', explode( ',', (string) $is ) ), 'strlen' );
				return implode( ',', array_merge( $is, array_diff( self::AGAIN, $is ) ) );
			}, 'say' => static function ( $is ) {
				return '' === (string) $is ? 'nothing is left out' : str_replace( ',', ', ', (string) $is );
			} ) + $new;
		} else {
			$out['updraft_include_others'] = array( 'want' => '0', 'step' => 'parts', 'words' => 'save the other files in wp-content', 'why' => 'All of them come back by themselves, such as the page cache.' ) + $new;
		}
		foreach ( self::OFF as $name => $one ) {
			$out[ $name ] = array( 'want' => '0', 'step' => 'more', 'words' => $one[0], 'why' => $one[1] ) + $new;
		}
		if ( self::updates() ) {
			$out[ self::SELF ] = array( 'want' => '0', 'step' => 'more', 'words' => 'let WordPress update UpdraftPlus by itself', 'why' => 'GuardNgin updates it, with a test and a way back.' ) + $new;
		}
		return $out;
	}

	/**
	 * Does GuardNgin install the updates on this website, also the one of UpdraftPlus?
	 *
	 * @return bool
	 */
	private static function updates() {
		class_exists( 'GuardNgin_Update_Plan', false ) || GuardNgin_Way_Home::load();
		return GuardNgin_Update_Plan::is_on();
	}

	/**
	 * The parts that have to be in a backup, whatever lies in wp-content. An older UpdraftPlus has no part for the must-use plugins.
	 *
	 * @return array See PARTS.
	 */
	private static function parts() {
		return self::PARTS + ( self::has( 'mu-plugins' ) ? array( 'mu-plugins' => 'the must-use plugins' ) : array() );
	}

	/**
	 * Parts that belong into a backup and are switched off.
	 *
	 * @return string[]
	 */
	public static function off() {
		return array_values( array_filter( array_merge( array_keys( self::parts() ), self::strange() ? array( 'others' ) : array() ), static function ( $part ) {
			return ! get_option( 'updraft_include_' . $part, 1 );
		} ) );
	}

	// ---------------------------------------------------------------- What else lies in wp-content.

	/**
	 * Files and folders directly in wp-content that are in no other part and that nobody knows. Only because of them the part "others" is needed.
	 *
	 * @return string[] Names. Empty = there is none.
	 */
	public static function strange() {
		$all = GuardNgin_Sight::names( WP_CONTENT_DIR );
		$out = array();
		foreach ( $all as $name ) {
			$name = (string) $name;
			self::is_part( $name ) || self::is_left_out( $name ) || self::is_known( $name ) || $out[] = $name;
		}
		return $all ? $out : array( 'wp-content' ); // PHP may not look into it.
	}

	/**
	 * Is it a folder that UpdraftPlus saves as a part of its own, or its own one?
	 *
	 * @param string $name Name in wp-content.
	 * @return bool
	 */
	private static function is_part( $name ) {
		$dirs = array( WP_PLUGIN_DIR, WP_CONTENT_DIR . '/themes', wp_get_upload_dir()['basedir'], GuardNgin_Tools::updraft_dir() );
		if ( self::has( 'mu-plugins' ) ) {
			$dirs[] = WPMU_PLUGIN_DIR;
		}
		return in_array( wp_normalize_path( WP_CONTENT_DIR . '/' . $name ), array_map( 'untrailingslashit', array_map( 'wp_normalize_path', $dirs ) ), true );
	}

	/**
	 * Is it never in the part "others", by our list or by that of a person?
	 *
	 * @param string $name Name in wp-content.
	 * @return bool
	 */
	private static function is_left_out( $name ) {
		foreach ( array_merge( self::AGAIN, array_map( 'trim', explode( ',', (string) get_option( 'updraft_include_others_exclude', self::SKIP ) ) ) ) as $rule ) {
			$word = trim( $rule, '*' );
			if ( '' === $word ) {
				continue;
			}
			$from = '*' === $rule[0] ? '' : '^';
			$to   = '*' === substr( $rule, -1 ) ? '' : '$';
			if ( preg_match( '~' . $from . preg_quote( $word, '~' ) . $to . '~D', $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is it something that comes back by itself, or that nobody misses?
	 *
	 * @param string $name Name in wp-content.
	 * @return bool
	 */
	private static function is_known( $name ) {
		$path = WP_CONTENT_DIR . '/' . $name;
		if ( false !== GuardNgin_Sight::ask( 'is_link', $path ) ) {
			return false;
		}
		if ( in_array( $name, self::KNOWN, true ) ) {
			return true;
		}
		if ( GuardNgin_Sight::is_dir( $path ) ) {
			$in = GuardNgin_Sight::ask( 'scandir', $path );
			$in = is_array( $in ) ? array_diff( $in, array( '.', '..' ) ) : array( $name ); // Closed is not empty.
			return ! $in || ( 'maintenance' === $name && in_array( 'template.phtml', $in, true ) && ! array_diff( $in, array( 'template.phtml', 'assets', 'index.php' ) ) && GuardNgin_Maintenance::is_toolkit( GuardNgin_Sight::text( GuardNgin_Maintenance::file() ) ) );
		}
		if ( 'index.php' === $name ) {
			return 1 === preg_match( '~^<\?php\s*(?://[^\n]*)?\s*(?:\?>)?\s*$~D', GuardNgin_Sight::text( $path ) ); // "Silence is golden."
		}
		return GuardNgin_Maintenance::NAME === $name && ( GuardNgin_Maintenance::is_written( GuardNgin_Sight::text( $path ) ) || GuardNgin_Maintenance::is_toolkit( GuardNgin_Sight::text( GuardNgin_Maintenance::file() ) ) );
	}

	/**
	 * Is this file or folder of wp-content not in a backup, after GuardNgin has set the parts? For the size of a backup.
	 *
	 * @param string $name Name in wp-content.
	 * @param bool   $all  Is the part "others" needed? See strange().
	 * @return bool
	 */
	public static function is_out( $name, $all ) {
		return ! self::is_part( $name ) && ( ! $all || self::is_left_out( $name ) );
	}

	// ---------------------------------------------------------------- The time of the day.

	/** The time zone of the website. @return DateTimeZone */
	private static function zone() {
		return GuardNgin_Clock::here();
	}

	/**
	 * A time of the day, in the time zone of the website.
	 *
	 * @param int $time Time.
	 * @return string Such as "02:15".
	 */
	private static function hour( $time ) {
		return ( new DateTimeImmutable( '@' . $time ) )->setTimezone( self::zone() )->format( 'H:i' );
	}

	/**
	 * Does it begin at night? From 21:00 to 7:00, as UpdraftPlus sees it too.
	 *
	 * @param mixed $is Time of the day, empty = no backup comes by itself.
	 * @return bool
	 */
	public static function is_night( $is ) {
		return '' === (string) $is || (int) $is >= 21 || (int) $is < 7;
	}

	/**
	 * Move the timers to another time of the day. The day stays when it can.
	 *
	 * @param string $hour See hour().
	 */
	private static function move( $hour ) {
		if ( ! preg_match( '~^([01]\d|2[0-3]):([0-5]\d)$~D', $hour, $m ) ) {
			return;
		}
		$files = (string) get_option( 'updraft_interval', 'manual' );
		$to    = null;
		foreach ( self::TIMERS as $name => $timer ) {
			$at    = (int) wp_next_scheduled( $timer );
			$every = (string) get_option( $name, 'manual' );
			if ( ! $at || ! isset( wp_get_schedules()[ $every ] ) ) {
				continue;
			}
			if ( ! $to || $files !== $every ) { // With the same schedule both begin together.
				$to = ( new DateTimeImmutable( '@' . $at ) )->setTimezone( self::zone() )->setTime( (int) $m[1], (int) $m[2] );
				$to = $to->getTimestamp() > $at ? $to->modify( '-1 day' ) : $to;
				while ( $to->getTimestamp() < time() + 5 * MINUTE_IN_SECONDS ) {
					$to = $to->modify( '+1 day' );
				}
			}
			$then = $to->getTimestamp();
			self::timer( $name, $every, static function () use ( $then ) {
				return $then;
			}, PHP_INT_MAX ); // Last: the paid version has a time of its own, and that one is not at night.
		}
	}

	/**
	 * What GuardNgin sets by itself, in one sentence that everybody understands.
	 *
	 * @return array
	 */
	public static function point() {
		$all = self::settings();
		$is  = self::read( array_keys( $all ) );
		$off = array();
		foreach ( $all as $name => $s ) {
			if ( 'new' === $s['kind'] && ! ( isset( $s['good'] ) ? call_user_func( $s['good'], $is[ $name ] ) : GuardNgin_Standard::same( $is[ $name ], isset( $s['to'] ) ? call_user_func( $s['to'], $is[ $name ] ) : $s['want'] ) ) ) {
				$off[ $name ] = $s['words'] . ( isset( $s['want'] ) && '0' === $s['want'] ? ' (off)' : '' );
			}
		}
		if ( GuardNgin_Backup_Space::is_full() || ! array_intersect( array_merge( array_keys( GuardNgin_Backup_Space::HALVES ), array_keys( self::TIMERS ) ), array_keys( $off ) ) ) {
			return array(); // Then the list of the settings says it.
		}
		$n    = GuardNgin_Backup_Space::state()['copies'];
		$more = array_diff_key( $off, GuardNgin_Backup_Space::HALVES, self::TIMERS );
		return array(
			'GuardNgin sets the backups to every two weeks. Copies that are kept: ' . $n,
			'UpdraftPlus saves files and database together, every two weeks at night, and keeps the last ' . $n . '.' . ( $more ? ' GuardNgin also sets: ' . implode( ', ', $more ) . '.' : '' ) . ' It tests the website after it, and goes back when something is not as before.',
		);
	}

	/**
	 * For our team, and for nobody else: what somebody has set and GuardNgin leaves alone, without the value. And what lies in wp-content that
	 * nobody knows.
	 *
	 * @return array Items.
	 */
	public static function also() {
		$say = array(
			'the database in a backup has a password'  => '' !== (string) get_option( 'updraft_encryptionphrase', '' ),
			'reports go to an email address'           => (bool) array_filter( (array) get_option( 'updraft_email', '' ) ),
			'tables that are not of WordPress'         => (bool) get_option( 'updraft_backupdb_nonwp', 0 ),
			'the backups are in a folder of their own' => ! in_array( untrailingslashit( wp_normalize_path( (string) get_option( 'updraft_dir', '' ) ) ), array( '', 'updraft', wp_normalize_path( WP_CONTENT_DIR ) . '/updraft' ), true ),
		);
		$say = array_keys( array_filter( $say ) );
		$out = array();
		if ( GuardNgin_Backup_Space::far() ) {
			$say[] = 'the backups also go to another place (' . self::places() . '), so GuardNgin does not lower the number of copies and leaves "delete local copy" as it is';
		}
		if ( $say ) {
			$out[] = GuardNgin_Tools::item( 'standard-updraft-own', 'info', 'Somebody has set more in UpdraftPlus, and GuardNgin leaves it alone: ' . count( $say ), ucfirst( implode( ', ', $say ) ) . '.' ) + array( 'fact' => true );
		}
		$names = self::strange();
		if ( $names ) {
			$out[] = GuardNgin_Tools::item( 'standard-updraft-others', 'info', 'Files or folders in wp-content that GuardNgin does not know: ' . count( $names ), GuardNgin_Tools::join( $names, 10 ) . '. Because of them the other files of wp-content belong into the backup.' ) + array( 'fact' => true );
		}
		return $out;
	}

	/**
	 * The places outside of this server, as UpdraftPlus calls them.
	 *
	 * @return string
	 */
	private static function places() {
		global $updraftplus;
		$all = isset( $updraftplus->backup_methods ) ? (array) $updraftplus->backup_methods : array();
		return implode( ', ', array_map( static function ( $one ) use ( $all ) {
			return isset( $all[ $one ] ) ? wp_strip_all_tags( (string) $all[ $one ] ) : $one;
		}, array_diff( array_filter( (array) get_option( 'updraft_service', array() ), 'is_string' ), array( 'none', 'email', '' ) ) ) );
	}

	/**
	 * Only for lines in History: until 1.7.2 the number of backups had an action of its own. Now it belongs to all the others.
	 *
	 * @return array
	 */
	public static function buttons() {
		return array( 'number' => array( 'title' => 'Change how many backups UpdraftPlus keeps', 'why' => '' ) );
	}

	/**
	 * Can this version save this part? Only a newer one saves the must-use plugins for themselves.
	 *
	 * @param string $part Part.
	 * @return bool
	 */
	private static function has( $part ) {
		global $updraftplus;
		return is_object( $updraftplus ) && method_exists( $updraftplus, 'get_backupable_file_entities' ) && isset( $updraftplus->get_backupable_file_entities( true )[ $part ] );
	}

	/**
	 * Nobody has set anything.
	 *
	 * @return bool
	 */
	public static function fresh() {
		foreach ( array( 'updraft_interval', 'updraft_interval_database', 'updraft_retain', 'updraft_service', 'updraft_backup_history' ) as $name ) {
			if ( get_option( $name ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read settings, with the value that the plugin takes when there is none.
	 *
	 * @param array $names Names.
	 * @return array
	 */
	public static function read( $names ) {
		// How many it keeps is written down: another version of the plugin can have another number for "not set".
		$none = array( 'updraft_retain' => '', 'updraft_retain_db' => '', 'updraft_include_others_exclude' => self::SKIP, 'updraft_service' => 'none', GuardNgin_Backup_New::SPLIT => (string) GuardNgin_Backup_New::USUAL ) + array_fill_keys( array_keys( self::TIMERS ), 'manual' ) + array_fill_keys( array_keys( self::OFF ), '0' );
		$out  = array();
		foreach ( $names as $name ) {
			if ( self::HOUR === $name ) {
				$at           = (int) wp_next_scheduled( self::TIMERS['updraft_interval'] );
				$at           = $at ? $at : (int) wp_next_scheduled( self::TIMERS['updraft_interval_database'] );
				$out[ $name ] = $at ? self::hour( $at ) : '';
				continue;
			}
			if ( self::SELF === $name ) {
				$out[ $name ] = in_array( self::PLUGIN, (array) get_site_option( 'auto_update_plugins', array() ), true ) ? '1' : '0';
				continue;
			}
			$is = GuardNgin_Lock::fresh( $name, null );
			if ( null === $is ) {
				$is = isset( $none[ $name ] ) ? $none[ $name ] : '1';
			}
			if ( isset( self::TIMERS[ $name ] ) && 'manual' !== $is && ! wp_next_scheduled( self::TIMERS[ $name ] ) ) {
				$is = ''; // It is set, and nothing would ever happen.
			}
			$out[ $name ] = $is;
		}
		return $out;
	}

	/**
	 * Write settings.
	 *
	 * @param array $values Name => value.
	 */
	public static function write( $values ) {
		$open   = GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::OPEN );
		$theirs = static function ( $names ) use ( $open ) {
			$names = array_intersect( $names, array_keys( GuardNgin_Backup_Space::HALVES ) );
			return $names && isset( $open['new'] ) ? self::theirs( self::read( $names ), $open ) : array();
		};
		$wish = array(); // Setting of a new schedule => when GuardNgin wants its first backup.
		if ( preg_grep( '~^updraft_include_others~', array_keys( $values ) ) ) {
			GuardNgin_Backup_Smaller::parts_changed(); // First the note: the next backup has other files in it.
		}
		foreach ( $values as $name => $value ) {
			if ( self::HOUR === $name ) {
				self::read( array( $name ) )[ $name ] === $value || self::move( (string) $value );
				continue;
			}
			if ( self::SELF === $name ) {
				self::put( $name, $value );
				continue;
			}
			if ( $theirs( array( $name ) ) ) {
				continue; // A person has saved another number in this second.
			}
			if ( ! isset( self::TIMERS[ $name ] ) ) {
				self::put( $name, $value );
			} elseif ( '' === $value ) {
				self::timer( $name ); // Undo: there was no timer.
			} else {
				// First the timer, as the plugin does it itself.
				$files = 'updraft_interval' === $name;
				$other = $files ? 'updraft_interval_database' : 'updraft_interval';
				// With the same schedule it keeps its time. A new one starts together with the other half, when that one stays as it is: UpdraftPlus
				// puts both into one backup when they begin at the same time, also with two different schedules.
				$new   = ! wp_next_scheduled( self::TIMERS[ $name ] ) || get_option( $name ) !== $value;
				$at    = ! isset( $values[ $other ] ) && GuardNgin_Backup_Space::often( (string) get_option( $other ) ) ? (int) wp_next_scheduled( self::TIMERS[ $other ] ) : 0;
				$first = static function () use ( $at, $value ) {
					return $at > time() ? $at : GuardNgin_Backup_Space::first( $value );
				};
				// Early: when a person has set a time of the day in the paid version, that one comes after it and counts.
				self::timer( $name, $value, $new ? $first : null );
				$wish[ $name ] = $new ? $first() : 0;
			}
		}
		// Read back what came of it: another plugin, or the paid version, can have given it a time by day. Not when somebody takes that time back.
		if ( array_filter( array_intersect_key( $values, self::TIMERS ) ) && self::is_night( $values[ self::HOUR ] ?? '' ) ) {
			foreach ( self::TIMERS as $timer ) {
				$at = (int) wp_next_scheduled( $timer );
				if ( $at && ! self::is_night( self::hour( $at ) ) ) {
					self::move( self::hour( GuardNgin_Backup_Space::night( time() ) ) );
					break;
				}
			}
		}
		// The paid version knows only the time of the day, so it begins the next day, also when the last good backup is new. Then one backup too many
		// comes, and a full account has no room for it. The time of the day stays, the day is the one of GuardNgin.
		foreach ( array_filter( $wish ) as $name => $want ) {
			$at = (int) wp_next_scheduled( self::TIMERS[ $name ] );
			if ( $at && $at < $want - DAY_IN_SECONDS ) {
				$at += (int) ceil( ( $want - DAY_IN_SECONDS - $at ) / DAY_IN_SECONDS ) * DAY_IN_SECONDS;
				self::timer( $name, $values[ $name ], static function () use ( $at ) {
					return $at;
				}, PHP_INT_MAX );
			}
		}
	}

	/**
	 * One setting.
	 *
	 * @param string $name  Name.
	 * @param mixed  $value Value, empty = there was none.
	 */
	private static function put( $name, $value ) {
		if ( self::SELF === $name ) {
			$list = array_values( array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( self::PLUGIN ) ) );
			update_site_option( 'auto_update_plugins', $value ? array_merge( $list, array( self::PLUGIN ) ) : $list );
		} elseif ( '' === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}

	/**
	 * One schedule with its timer, and UpdraftPlus plans it itself. In wp-admin it plans once more when the setting is written, see
	 * register_setting() there. So the setting is written here, while the answer about the time still counts.
	 *
	 * @param string        $name  Setting of the schedule.
	 * @param string        $every Schedule. Empty = take the timer away.
	 * @param callable|null $first Gives the time of the first backup. Null = UpdraftPlus keeps its own one.
	 * @param int           $late  Which of several answers counts, see add_filter().
	 */
	private static function timer( $name, $every = '', $first = null, $late = 1 ) {
		global $updraftplus;
		if ( '' === $every ) {
			wp_clear_scheduled_hook( self::TIMERS[ $name ] );
			return;
		}
		$files = 'updraft_interval' === $name;
		$hook  = 'updraftplus_schedule_firsttime_' . ( $files ? 'files' : 'db' );
		$first && add_filter( $hook, $first, $late );
		try {
			self::put( $name, $files ? $updraftplus->schedule_backup( $every ) : $updraftplus->schedule_backup_database( $every ) );
		} finally {
			$first && remove_filter( $hook, $first, $late );
		}
	}

	/**
	 * The two numbers: one that is neither the one from before this work nor the new one is from a person.
	 *
	 * @param array $is   Name => value.
	 * @param array $open The work.
	 * @return array Names.
	 */
	public static function theirs( $is, $open ) {
		$out = array();
		foreach ( array_intersect_key( $is, GuardNgin_Backup_Space::HALVES, $open['old'], $open['new'] ) as $name => $value ) {
			if ( ! in_array( (string) $value, array( (string) $open['old'][ $name ], (string) $open['new'][ $name ] ), true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Is the next backup really planned?
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return bool|string|null
	 */
	public static function test( $names, $new ) {
		foreach ( array_intersect_key( $new, self::TIMERS ) as $name => $value ) {
			if ( '' !== $value && 'manual' !== $value && ! wp_next_scheduled( self::TIMERS[ $name ] ) ) {
				return 'WordPress did not keep the timer for the next backup.';
			}
		}
		return true;
	}

	/**
	 * Else it opens its own page and its own questions at the next visit in wp-admin.
	 *
	 * @param bool $done See GuardNgin_Standard_Profile.
	 */
	public static function arrive( $done ) {
		$done && delete_site_option( 'updraftplus_start_onboarding' );
	}

	/**
	 * Without the plugin its timers have nothing to do. The backups stay.
	 *
	 * @return string
	 */
	public static function leave() {
		foreach ( array_merge( array_values( self::TIMERS ), array( 'updraft_backup_increments' ) ) as $timer ) {
			wp_clear_scheduled_hook( $timer );
		}
		GuardNgin_Backup_New::release(); // lane cache: the new backup that GuardNgin has planned, and its marks on the older ones.
		return '';
	}
}
