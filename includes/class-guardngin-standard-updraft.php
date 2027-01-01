<?php
/**
 * The standard settings of UpdraftPlus, free version: a backup every week, the last 8 of them kept, on the server of the website. Where the
 * hosting account has too little space it is 6, then 4: GuardNgin_Backup_Space. Only a schedule that is rarer than weekly, or none, becomes
 * weekly. One that is more frequent stays, also when somebody clicks for the standard: a shop would lose orders.
 *
 * The free version has no fixed time, and it cannot save the files of WordPress itself (wp-admin, wp-includes); the paid one can.
 * Files and database have the same schedule: only then UpdraftPlus puts both into one set, and only a complete set brings a website back.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-backup-space.php';

/**
 * Class GuardNgin_Standard_Updraft
 */
class GuardNgin_Standard_Updraft extends GuardNgin_Standard_Profile {

	/** Its main file. */
	const PLUGIN = 'updraftplus/updraftplus.php';

	/** There is too little space for this setting. The point about the space says so, with the numbers, and nothing says it a second time. */
	const TOLD = array( 'kind' => 'click', 'more' => 'told' );

	/** The two schedules: setting => timer. */
	const TIMERS = array(
		'updraft_interval'          => 'updraft_backup',
		'updraft_interval_database' => 'updraft_backup_database',
	);

	/** What it leaves out of the part "others", as long as nobody has changed it. */
	const SKIP = 'upgrade,cache,updraft,backup*,*backups,mysql.sql,debug.log';

	/** Parts of a backup that every website has. Setting without "updraft_include_" => words. */
	const PARTS = array(
		'plugins' => 'the plugins',
		'themes'  => 'the themes',
		'uploads' => 'the images and documents', // lane 156: the page says "image" since 1.5.3.
		'others'  => 'the other files in wp-content',
	);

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
		foreach ( GuardNgin_Fixes::log() as $l ) {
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

	/** @return array */
	public static function settings() {
		$plan  = GuardNgin_Backup_Space::plan();
		$many  = static function ( $is ) {
			return '' === $is ? 'not set' : '"' . $is . '"';
		};
		$note  = $plan['leave'] ? ' ' . $plan['leave'] : '';
		$time  = static function ( $name ) use ( $plan ) {
			// A timer that is gone is no wish of a person: two requests that write the timers of WordPress at the same moment lose one of them.
			return ( $plan['room'] ? self::TOLD : array() ) + array( 'want' => GuardNgin_Backup_Space::want( $name ), 'kind' => $plan['leave'] ? 'show' : 'new', 'step' => 'plan', 'say' => array( 'GuardNgin_Backup_Space', 'name' ), 'always' => '' === self::read( array( $name ) )[ $name ] );
		};
		$keep  = array( 'step' => 'plan', 'say' => $many );
		$state = GuardNgin_Standard::state( 'updraft' );
		$told  = static function ( $name ) use ( $plan, $state ) {
			$good = $plan['good'][ $name ];
			$to   = array( 'want' => $plan['number'][ $name ] );
			if ( in_array( $name, $plan['own'], true ) ) {
				// GuardNgin has set it before, and the space is another one now. With a button of its own it says from what to what.
				return $to + ( $plan['leave'] ? array() : array( 'kind' => 'click', 'more' => 'number' ) );
			}
			$to['good'] = static function ( $is ) use ( $plan, $state, $name, $good ) {
				if ( array_key_exists( $name, $state['kept'] ) || ( isset( $state['seen'][ $name ] ) && (string) $state['seen'][ $name ] !== (string) $is ) ) {
					return false; // A person has changed it: it stays, and GuardNgin_Standard::watch() writes it down.
				}
				// A person's own number is right with the damaged ones and without them. More is right as long as nobody knows the space, and for a
				// schedule that is more frequent than weekly when they fit.
				$more = $plan['leave'] || ! $plan['known'] || ( ! $plan['much'] && GuardNgin_Backup_Space::every( GuardNgin_Backup_Space::want( GuardNgin_Backup_Space::HALVES[ $name ] ) ) < WEEK_IN_SECONDS );
				return in_array( (string) $is, array( $plan['number'][ $name ], (string) $good ), true ) || ( $more && (int) $is >= $good );
			};
			if ( isset( $plan['higher'][ $name ] ) && ! $plan['leave'] ) {
				// Never by itself: then UpdraftPlus deletes backups. Too little space for them is a point about the space.
				return $to + ( $plan['much'] ? self::TOLD : array( 'kind' => $plan['known'] ? 'click' : 'show' ) );
			}
			return $to;
		};
		if ( $plan['room'] ) {
			$keep += self::TOLD;
		} elseif ( $plan['leave'] ) {
			$keep['kind'] = 'show';
		} else {
			$keep['kind'] = GuardNgin_Backup_Space::far() ? 'click' : 'new';
			$note         = $plan['own'] ? '' : ( GuardNgin_Backup_Space::far() ? ' They go to another place too, and GuardNgin cannot see how much space is left there. Is there enough space in that place?' : '' );
		}
		$good  = $plan['good'];
		$goes  = static function ( $name ) use ( $good ) {
			return 'One ' . GuardNgin_Backup_Space::called( GuardNgin_Backup_Space::want( GuardNgin_Backup_Space::HALVES[ $name ] ) ) . ': with ' . $good[ $name ] . ' of them the website can go back ' . GuardNgin_Backup_Space::back( $name, $good[ $name ] ) . '.';
		};
		$same  = GuardNgin_Backup_Space::want( 'updraft_interval' ) === GuardNgin_Backup_Space::want( 'updraft_interval_database' );
		$out   = array(
			'updraft_interval'               => array( 'words' => 'how often it saves the files', 'why' => 'Without a schedule there is no backup when it is needed.' . ( $plan['leave'] ? ' ' . $plan['leave'] : '' ) ) + $time( 'updraft_interval' ),
			'updraft_interval_database'      => array( 'words' => 'how often it saves the database', 'why' => 'The texts, the users and the orders are in there. With the same schedule both come into one backup.' ) + $time( 'updraft_interval_database' ),
			'updraft_retain'                 => array( 'words' => 'backups of the files that it keeps', 'why' => $goes( 'updraft_retain' ) . $note ) + $told( 'updraft_retain' ) + $keep,
			'updraft_retain_db'              => array( 'words' => 'backups of the database that it keeps', 'why' => $same ? 'The same number, so that files and database belong together.' : $goes( 'updraft_retain_db' ) ) + $told( 'updraft_retain_db' ) + $keep,
			'updraft_include_others_exclude' => array( 'kind' => 'safe', 'step' => 'skip', 'words' => 'leave the page cache out of the backup', 'why' => 'It is made new at any time, and it can be larger than the website.', 'good' => array( __CLASS__, 'has_cache' ), 'to' => static function ( $is ) {
				return trim( 'cache,' . $is, ',' );
			}, 'say' => static function ( $is ) {
				return '' === (string) $is ? 'nothing is left out' : str_replace( ',', ', ', (string) $is );
			} ),
			'updraft_service'                => array( 'want' => 'none', 'kind' => 'show', 'words' => 'also sends the backups to another place', 'why' => 'The standard keeps them on the server of the website. Whose account is it?', 'good' => static function ( $is ) {
				return ! array_diff( array_filter( (array) $is ), array( 'none' ) );
			}, 'say' => static function ( $is ) {
				return implode( ', ', array_diff( array_filter( (array) $is ), array( 'none' ) ) );
			} ),
		);
		$parts = self::PARTS + ( self::has_core() ? array( 'wpcore' => 'the files of WordPress itself' ) : array() );
		foreach ( $parts as $part => $words ) {
			$out[ 'updraft_include_' . $part ] = array( 'want' => '1', 'kind' => 'new', 'step' => 'parts', 'words' => 'save ' . $words, 'why' => 'Without them the backup does not bring the whole website back.' );
		}
		return $out;
	}

	/**
	 * What GuardNgin sets by itself, in one sentence that everybody understands.
	 *
	 * @return array
	 */
	public static function point() {
		$all  = self::settings();
		$is   = self::read( array_keys( $all ) );
		$plan = array_keys( array_filter( $all, static function ( $s ) {
			return isset( $s['step'] ) && 'plan' === $s['step'];
		} ) );
		$off  = array();
		foreach ( $all as $name => $s ) {
			if ( in_array( $s['kind'], array( 'new', 'safe' ), true ) && ! ( isset( $s['good'] ) ? call_user_func( $s['good'], $is[ $name ] ) : GuardNgin_Standard::same( $is[ $name ], $s['want'] ) ) ) {
				$off[ $name ] = $s['words'];
			}
		}
		if ( ! array_intersect( $plan, array_keys( $off ) ) || self::stays() ) {
			return array(); // Then the list of the settings says it, and stays() after it.
		}
		$n    = GuardNgin_Backup_Space::plan()['good']['updraft_retain'];
		$more = array_diff_key( $off, array_flip( $plan ) );
		return array(
			'GuardNgin sets the backups to every week. Copies that are kept: ' . $n,
			'UpdraftPlus saves files and database together, once a week at night. So the website can go back to each of the last ' . $n . ' weeks. Where the hosting account has little space it is fewer, but never fewer than 4.' . ( $more ? ' It also sets: ' . implode( ', ', $more ) . '.' : '' ) . ' GuardNgin tests the website after it, and goes back when something is not as before.',
		);
	}

	/**
	 * Somebody has chosen a schedule that is more frequent than the standard. The question says that it stays.
	 *
	 * @return string Empty = there is none.
	 */
	public static function stays() {
		$space = 'GuardNgin_Backup_Space';
		$say   = array();
		foreach ( array( 'updraft_interval' => 'the files', 'updraft_interval_database' => 'the database' ) as $name => $half ) {
			$is = (string) get_option( $name, 'manual' );
			if ( $space::often( $is ) && $space::every( $is ) < WEEK_IN_SECONDS ) {
				$say[ $half ] = $space::called( $is );
			}
		}
		if ( ! $say ) {
			return '';
		}
		$words = 2 === count( $say ) && 1 === count( array_unique( $say ) ) ? 'a backup ' . reset( $say ) : implode( ' and ', array_map( static function ( $half, $every ) {
			return 'a backup of ' . $half . ' ' . $every;
		}, array_keys( $say ), $say ) );
		return 'Somebody has chosen ' . $words . '. That is more often than the standard, one every week, so it stays.';
	}

	/** @return array */
	public static function buttons() {
		return array( 'number' => GuardNgin_Backup_Space::button() );
	}

	/**
	 * Is the page cache left out?
	 *
	 * @param mixed $is List with commas.
	 * @return bool
	 */
	public static function has_cache( $is ) {
		return in_array( 'cache', array_map( 'trim', explode( ',', (string) $is ) ), true );
	}

	/**
	 * Can this version save the files of WordPress itself? Only the paid one can.
	 *
	 * @return bool
	 */
	private static function has_core() {
		global $updraftplus;
		return is_object( $updraftplus ) && method_exists( $updraftplus, 'get_backupable_file_entities' ) && isset( $updraftplus->get_backupable_file_entities( true )['wpcore'] );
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
		$none = array( 'updraft_retain' => '', 'updraft_retain_db' => '', 'updraft_include_others_exclude' => self::SKIP, 'updraft_service' => 'none' ) + array_fill_keys( array_keys( self::TIMERS ), 'manual' );
		$out  = array();
		foreach ( $names as $name ) {
			$is = GuardNgin_Lock::fresh( $name, null );
			if ( null === $is ) {
				$is = isset( $none[ $name ] ) ? $none[ $name ] : '1';
			}
			if ( isset( self::TIMERS[ $name ] ) && 'manual' !== $is && ! wp_next_scheduled( self::TIMERS[ $name ] ) && ! self::lost( $name ) ) {
				$is = ''; // It is set, and nothing would ever happen.
			}
			$out[ $name ] = $is;
		}
		return $out;
	}

	/**
	 * A schedule that a person wants to keep has no timer any more, or one that stays because there is too little space for the standard. It is
	 * not for GuardNgin to set the standard in its place, so the check has a point of its own for it.
	 *
	 * @param string $name One of TIMERS.
	 * @return string The schedule, empty = all is well, or GuardNgin may set it.
	 */
	public static function lost( $name ) {
		$is   = (string) GuardNgin_Lock::fresh( $name, 'manual' );
		$kept = GuardNgin_Standard::state( 'updraft' )['kept'];
		return 'manual' !== $is && ! wp_next_scheduled( self::TIMERS[ $name ] ) && ( ( isset( $kept[ $name ] ) && $kept[ $name ] === $is ) || GuardNgin_Backup_Space::plan()['room'] ) ? $is : '';
	}

	/**
	 * Write settings.
	 *
	 * @param array $values Name => value.
	 */
	public static function write( $values ) {
		global $updraftplus;
		$open   = GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::OPEN );
		$theirs = static function ( $names ) use ( $open ) {
			$names = array_intersect( $names, array_keys( GuardNgin_Backup_Space::HALVES ) );
			return $names && isset( $open['new'] ) ? self::theirs( self::read( $names ), $open ) : array();
		};
		GuardNgin_Backup_Space::wrote( $values );
		GuardNgin_Backup_Space::planned( array_filter( array_intersect_key( $values, self::TIMERS ) ) );
		foreach ( $values as $name => $value ) {
			if ( $theirs( array( $name ) ) ) {
				continue; // A person has saved another number in this second.
			}
			if ( ! isset( self::TIMERS[ $name ] ) ) {
				'' === $value ? delete_option( $name ) : update_option( $name, $value );
			} elseif ( '' === $value ) {
				wp_clear_scheduled_hook( self::TIMERS[ $name ] ); // Undo: there was no timer.
			} else {
				// First the timer, as the plugin does it itself.
				$files = 'updraft_interval' === $name;
				$hook  = 'updraftplus_schedule_firsttime_' . ( $files ? 'files' : 'db' );
				$other = $files ? 'updraft_interval_database' : 'updraft_interval';
				// With the same schedule it keeps its time. A new one starts together with the other half, when that one stays as it is: UpdraftPlus
				// puts both into one backup when they begin at the same time, also with two different schedules.
				$new   = ! wp_next_scheduled( self::TIMERS[ $name ] ) || get_option( $name ) !== $value;
				$at    = ! isset( $values[ $other ] ) && GuardNgin_Backup_Space::often( (string) get_option( $other ) ) ? (int) wp_next_scheduled( self::TIMERS[ $other ] ) : 0;
				$first = static function () use ( $at, $value ) {
					return $at > time() ? $at : GuardNgin_Backup_Space::first( $value );
				};
				// Early: when a person has set a time of the day in the paid version, that one comes after it and counts.
				$new && add_filter( $hook, $first, 1 );
				try {
					update_option( $name, $files ? $updraftplus->schedule_backup( $value ) : $updraftplus->schedule_backup_database( $value ) );
				} finally {
					$new && remove_filter( $hook, $first, 1 );
				}
			}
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
