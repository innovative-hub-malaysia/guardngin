<?php
/**
 * Form Vault, the only place that knows it: its functions, constants, hooks and its table.
 *
 * All other code of GuardNgin asks this class. So an older version without one of the functions is no surprise anywhere,
 * and on the day when the code of Form Vault is a part of GuardNgin, only this file has to know that.
 *
 * Loaded with every request.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Vault_Link
 */
class GuardNgin_Vault_Link {

	/** Names that Form Vault promises to keep, see the top of its main file. */
	const VERSION = 'DFV_VERSION';
	const DIR     = 'DFV_PLUGIN_DIR';
	const MAIN    = array( 'form-vault.php', 'divi-form-vault.php' ); // Its main file, the second one until version 1.2.
	const TABLE   = 'dfv_submissions';

	/** The import is used from this version on: it says which old plugins have enquiries. The rest works with 2.0, too. */
	const IMPORT = '2.2.0';

	/** From this version on the files of "Advanced CF7 DB" go with their enquiry. */
	const FILES = '2.3.0';

	/** The old plugins whose enquiries it can take over, by the names that it gives them. */
	const DIVI_DB = 'Divi Contact Form DB';
	const CF7_DB  = 'Advanced CF7 DB';

	/** What it knows about the email of an enquiry. UNSURE = Contact Form 7 was stopped while it sent the email. */
	const SENT   = 1;
	const FAILED = 2;
	const UNSURE = 3;

	/** What a person reads instead of "update it under Plugins", when it is not in that list. */
	const INSIDE = 'It is a part of another plugin and is updated together with that one.';

	/**
	 * This request switched it off. Its functions are still in the memory then, until the request ends.
	 *
	 * @var bool
	 */
	public static $off = false;

	/**
	 * Its hooks: an enquiry was saved (number, enquiry), and all old enquiries were moved.
	 *
	 * @param callable $saved Hook.
	 * @param callable $moved Hook.
	 */
	public static function listen( $saved, $moved ) {
		add_action( 'dfv_submission_captured', $saved, 10, 2 );
		add_action( 'form_vault_import_complete', $moved );
	}

	/**
	 * Does code of somebody else get its tests?
	 *
	 * @return bool
	 */
	public static function shares_tests() {
		return (bool) has_action( 'dfv_test_captured' );
	}

	/**
	 * Is Form Vault there? What runs decides, never a folder or the list of plugins: it can also be a part of another plugin.
	 *
	 * @return bool
	 */
	public static function there() {
		return ! self::$off && ( self::answers() || defined( self::VERSION ) );
	}

	/**
	 * Was it ever on, on this website? In a network its files say nothing about that.
	 *
	 * @return bool
	 */
	public static function was_here() {
		return false !== get_option( 'dfv_version' );
	}

	/**
	 * Folder of a Form Vault that is not a plugin of its own, for example guardngin/vault.
	 *
	 * @return string Path. Empty = it is a plugin of its own, or not there.
	 */
	public static function inside() {
		$dir = defined( self::DIR ) ? rtrim( (string) constant( self::DIR ), '/\\' ) : '';
		if ( '' === $dir ) {
			return '';
		}
		$one = WP_PLUGIN_DIR . '/' . basename( $dir );
		// A link can stand between the two. Without realpath() only the names count.
		$same = wp_normalize_path( $one ) === wp_normalize_path( $dir ) || ( function_exists( 'realpath' ) && realpath( $one ) === realpath( $dir ) );
		return $same ? '' : wp_normalize_path( $dir );
	}

	/**
	 * Does this file belong to such a Form Vault?
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function holds( $file ) {
		$dir = self::inside();
		return '' !== $dir && 0 === strpos( wp_normalize_path( $file ), $dir . '/' );
	}

	/**
	 * Is this a file of Form Vault, also of one that is switched off? Only for the checks.
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function owns( $file ) {
		$file = wp_normalize_path( $file );
		$root = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		if ( self::holds( $file ) ) {
			return true;
		}
		$dir = 0 === strpos( $file, $root ) ? strtok( substr( $file, strlen( $root ) ), '/' ) : '';
		foreach ( $dir ? self::MAIN : array() as $name ) {
			$main = $root . $dir . '/' . $name;
			if ( false !== strpos( GuardNgin_Sight::text( $main ), self::VERSION ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Can it say how it is? Version 1 cannot.
	 *
	 * @return bool
	 */
	public static function answers() {
		return function_exists( 'form_vault_status' );
	}

	/**
	 * Its version.
	 *
	 * @param string $file Its main file, for when it does not run. Only the checks can read it. Empty = do not look there.
	 * @return string Empty = not known.
	 */
	public static function version( $file ) {
		if ( defined( self::VERSION ) ) {
			return (string) constant( self::VERSION );
		}
		$head = '' === $file ? array() : GuardNgin_Sight::data( $file, array( 'version' => 'Version' ) );
		return isset( $head['version'] ) ? $head['version'] : '';
	}

	/**
	 * Is all of it loaded? Not when it was switched on in this same request.
	 *
	 * @return bool
	 */
	public static function loaded() {
		return class_exists( 'DFV_Plugin', false );
	}

	/**
	 * How it is.
	 *
	 * @return array version, sources, healthy, saves_since, leads_30_days, last_lead, oldest_lead, unsent. Empty = it cannot say.
	 */
	public static function status() {
		return self::answers() ? form_vault_status() : array();
	}

	/**
	 * Can it save enquiries?
	 *
	 * @return bool
	 */
	public static function works() {
		return ! empty( self::status()['healthy'] );
	}

	/**
	 * How many enquiries are open in Form Vault, when it counts them itself.
	 *
	 * @return array|null open, first, last, maybe: those in "open" where nobody knows if the email went out, see UNSURE.
	 *                    Null = its version does not say it, or it does not work.
	 * @throws RuntimeException When the database gives an error: nobody may read "it failed" without a proof.
	 */
	public static function counts() {
		global $wpdb;
		$s = self::status();
		if ( empty( $s['healthy'] ) || ! isset( $s['unsent']['open'] ) ) {
			return null;
		}
		$maybe = 0;
		if ( $s['unsent']['open'] ) {
			$maybe = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}" . self::TABLE . ' WHERE is_spam = 0 AND fields LIKE \'%"\_mail":"unknown"%\' AND NOT ( fields LIKE \'%"\_done":%\' ) AND NOT ( fields LIKE \'%"\_double":%\' )' ); // phpcs:ignore WordPress.DB
			if ( $wpdb->last_error ) {
				throw new RuntimeException( 'The database did not answer a question about the enquiries.' );
			}
		}
		return array( 'maybe' => min( $maybe, (int) $s['unsent']['open'] ) ) + $s['unsent'];
	}

	/**
	 * Did it save a test of this form?
	 *
	 * @param int|string $form  Number of the form.
	 * @param int        $since Unix time.
	 * @return bool|null Null = it cannot say.
	 */
	public static function has_test( $form, $since ) {
		return function_exists( 'form_vault_has_test' ) ? form_vault_has_test( $form, $since ) : null;
	}

	/**
	 * Its functions for marks. Their names are remembered, to see when an update brought new ones.
	 *
	 * @return string[]
	 */
	public static function marks() {
		return array_values( array_filter( array( 'form_vault_mark_unsent', 'form_vault_mark_sent', 'form_vault_mark_checked' ), 'function_exists' ) );
	}

	/**
	 * Can it mark enquiries as not sent?
	 *
	 * @return bool
	 */
	public static function marks_unsent() {
		return function_exists( 'form_vault_mark_unsent' );
	}

	/**
	 * Mark enquiries: nobody got the email. It marks every enquiry of these seconds.
	 *
	 * @param int[] $times Unix times.
	 * @param int   $id    Or one enquiry.
	 * @return bool False = it cannot do that.
	 */
	public static function unsent( $times, $id = 0 ) {
		if ( ! self::marks_unsent() ) {
			return false;
		}
		form_vault_mark_unsent( $times, $id );
		return true;
	}

	/**
	 * Mark enquiries: the email went out.
	 *
	 * @param int[] $times Unix times.
	 * @param int   $id    Or one enquiry.
	 */
	public static function sent( $times, $id = 0 ) {
		if ( function_exists( 'form_vault_mark_sent' ) ) {
			form_vault_mark_sent( $times, $id );
		}
	}

	/**
	 * A period in which every enquiry was compared with the record of the emails.
	 *
	 * @param int $from Unix time.
	 * @param int $to   Unix time.
	 */
	public static function checked( $from, $to ) {
		if ( function_exists( 'form_vault_mark_checked' ) ) {
			form_vault_mark_checked( $from, $to );
		}
	}

	/**
	 * How far is it with the old enquiries?
	 *
	 * @return array found, moved, left, readable, running, done, complete, plugins (names of the old plugins that have some).
	 *               The numbers are for all of these plugins together. Empty = it cannot move them, see needs().
	 */
	public static function import() {
		return self::moves() ? form_vault_import_status() : array();
	}

	/**
	 * Did it take over the enquiries of this old plugin?
	 *
	 * @param string $name Name.
	 * @return bool|null True = all of them. False = not yet, but it can. Null = it found none, or cannot say.
	 */
	public static function took( $name ) {
		$s = self::loaded() ? self::import() : array();
		return $s && $s['readable'] && $s['found'] && in_array( $name, $s['plugins'], true ) ? (bool) $s['complete'] : null;
	}

	/**
	 * Does it look after the files that visitors sent through this old plugin? An administrator gets them on the page of
	 * their enquiry, and they are deleted together with it.
	 *
	 * @param string $folder Folder in uploads.
	 * @return bool
	 */
	public static function has_files_of( $folder ) {
		return 'advanced-cf7-upload' === $folder && self::there() && version_compare( self::version( '' ), self::FILES, '>=' );
	}

	/**
	 * Can it move old enquiries?
	 *
	 * @return bool
	 */
	public static function moves() {
		return function_exists( 'form_vault_import_step' ) && version_compare( self::version( '' ), self::IMPORT, '>=' );
	}

	/**
	 * What does it need for that? Only when not moves().
	 *
	 * @return string
	 */
	public static function needs() {
		if ( ! self::there() ) {
			return 'Form Vault must be on, and it needs its newest version for this. Update it under Plugins first.';
		}
		return 'Form Vault needs its newest version for this. ' . ( self::inside() ? self::INSIDE : 'It updates itself. Still the same in a week: update it under Plugins.' );
	}

	/**
	 * When does the import go on by itself? Form Vault keeps a lock for 5 minutes when PHP was killed in the middle.
	 *
	 * @return string
	 */
	public static function goes_on() {
		return 'It goes on by itself in ' . ( self::waits() ? 'about 5 minutes.' : 'a few minutes.' );
	}

	/**
	 * Does Form Vault only wait for the end of its lock?
	 *
	 * @param int $before The lock is older than this Unix time, so it is not from the last step. 0 = any.
	 * @return bool
	 */
	public static function waits( $before = 0 ) {
		$lock = (int) get_option( 'dfv_import.lock' );
		return $lock > time() - 5 * MINUTE_IN_SECONDS && ( ! $before || $lock < $before );
	}

	/**
	 * How many of the old enquiries are in Form Vault? It counts only at the end of a piece. When PHP was killed in the
	 * middle, more of them are in its table.
	 *
	 * @param array $s See import().
	 * @return int
	 */
	public static function moved( $s ) {
		global $wpdb;
		$rows = ! self::works() ? 0 : (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . self::TABLE . " WHERE source = 'legacy'" ); // phpcs:ignore WordPress.DB
		return min( (int) $s['found'], max( (int) $s['moved'], $rows ) );
	}

	/**
	 * Move the next old enquiries. Only when moves().
	 *
	 * @return array See import(), and ok.
	 */
	public static function step() {
		return form_vault_import_step();
	}

	/**
	 * Its table, for the look back.
	 *
	 * @param callable $rows See GuardNgin_Vault_Past::rows().
	 * @param bool     $real True: the enquiries. False: spam and tests.
	 * @return array List of Unix time, number, from an old plugin (1 = DIVI_DB, 2 = CF7_DB, 0 = no), and for the enquiries:
	 *               SENT, FAILED, UNSURE or 0 = not known, is it a second copy, and the kind of its form (1 = Contact Form 7,
	 *               2 = Divi, 0 = another one).
	 */
	public static function enquiries( $rows, $real ) {
		// In LIKE a "_" stands for any letter, and nearly every enquiry has a field "email".
		$old  = "CASE WHEN source <> 'legacy' THEN 0 WHEN fields LIKE '%\"\\_legacy\\_ref\":\"cf7db:%' THEN 2 ELSE 1 END";
		$mail = '';
		foreach ( array( 'failed' => self::FAILED, 'unknown' => self::UNSURE, '' => self::SENT ) as $word => $is ) {
			$mail .= ' WHEN fields LIKE \'%"\_mail":"' . ( $word ? $word . '"' : '' ) . "%' THEN $is";
		}
		$more = ", CASE$mail ELSE 0 END, CASE WHEN fields LIKE '%\"\\_double\":%' THEN 1 ELSE 0 END, CASE WHEN source = 'cf7' THEN 1 WHEN source = 'divi' THEN 2 WHEN source <> 'legacy' THEN 0 WHEN fields LIKE '%\"\\_legacy\\_ref\":\"cf7db:%' THEN 1 ELSE 2 END";
		return (array) $rows( self::TABLE, 'id', 'submitted_at', $real ? 'is_spam = 0' : 'is_spam <> 0', 'utc', ", $old" . ( $real ? $more : '' ) );
	}

	/**
	 * The question for the texts of enquiries. Their numbers come behind it.
	 *
	 * @return string SQL.
	 */
	public static function texts() {
		global $wpdb;
		return "SELECT id, fields FROM {$wpdb->prefix}" . self::TABLE . ' WHERE id IN ';
	}

	// ---------------------------------------------------------------- lane clean: is every old enquiry here? See GuardNgin_Clean_Moved.

	/** How it marks an enquiry that it took over: this, and the number that it had in the old plugin. */
	const REF_CF7  = 'cf7db:advanced-cf7-db:';
	const REF_POST = 'cpt:';

	/**
	 * Its folder on the server.
	 *
	 * @return string
	 */
	public static function folder() {
		return defined( self::DIR ) ? untrailingslashit( constant( self::DIR ) ) : WP_PLUGIN_DIR . '/form-vault';
	}

	/**
	 * When did the move of the old enquiries end?
	 *
	 * @return int Unix time. 0 = never, or it runs again.
	 */
	public static function ended() {
		$s = get_option( 'dfv_import_state' );
		return is_array( $s ) && ! empty( $s['done'] ) && empty( $s['running'] ) && ! empty( $s['last_run'] ) ? (int) strtotime( $s['last_run'] . ' UTC' ) : 0;
	}

	/**
	 * Enquiries that it took over from an old plugin.
	 *
	 * @param string[] $times When they came in, GMT.
	 * @return array[]|null id, ref, form, time, texts (name => text, without its own notes), files (names). Null = the database
	 *                      did not answer.
	 */
	public static function moved_ones( $times ) {
		return $times ? self::read_ones( "source = 'legacy' AND submitted_at IN ( " . implode( ', ', array_fill( 0, count( $times ), '%s' ) ) . ' )', array_values( $times ) ) : array();
	}

	/**
	 * Enquiries that it saved itself, around some moments.
	 *
	 * @param string[] $times GMT.
	 * @param int      $near  Seconds before and after.
	 * @return array[]|null See moved_ones(). Their ref is empty.
	 */
	public static function own_ones( $times, $near ) {
		$say = array();
		$all = array();
		foreach ( $times as $time ) {
			$at    = (int) strtotime( $time . ' UTC' );
			$say[] = 'submitted_at BETWEEN %s AND %s';
			$all[] = gmdate( 'Y-m-d H:i:s', $at - $near );
			$all[] = gmdate( 'Y-m-d H:i:s', $at + $near );
		}
		return $say ? self::read_ones( "source <> 'legacy' AND ( " . implode( ' OR ', $say ) . ' )', $all ) : array();
	}

	/**
	 * Which of these old enquiries did it have once, and has them no more? It remembers which ones it had, so that a second move
	 * does not bring back what somebody deleted.
	 *
	 * @param string[] $refs Its marks, see REF_CF7.
	 * @return string[]|null The marks of those. Null = the database did not answer.
	 */
	public static function deleted_ones( $refs ) {
		global $wpdb;
		$had = get_option( 'dfv_import_copied' );
		$out = array();
		foreach ( $refs as $ref ) {
			$cut = (int) strrpos( $ref, ':' );
			if ( isset( $had[ substr( $ref, 0, $cut ) ][ substr( $ref, $cut + 1 ) ] ) ) {
				$out[] = $ref;
			}
		}
		if ( ! $out ) {
			return $out;
		}
		// Also one with another time, or in a row that cannot be read, is still there.
		$like = array_map( static function ( $ref ) use ( $wpdb ) {
			return '%' . $wpdb->esc_like( $ref . '"' ) . '%';
		}, $out );
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT fields FROM `' . $wpdb->prefix . self::TABLE . '` WHERE ' . implode( ' OR ', array_fill( 0, count( $like ), 'fields LIKE %s' ) ), $like ) ); // phpcs:ignore WordPress.DB
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		$rows = implode( "\n", $rows );
		return array_values( array_filter( $out, static function ( $ref ) use ( $rows ) {
			return false === strpos( $rows, $ref . '"' );
		} ) );
	}

	/**
	 * Read enquiries as they are in its table.
	 *
	 * @param string $where SQL.
	 * @param array  $v     Its values.
	 * @return array[]|null See moved_ones().
	 */
	private static function read_ones( $where, $v ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, form_id, submitted_at, is_spam, fields FROM `' . $wpdb->prefix . self::TABLE . "` WHERE $where ORDER BY id", $v ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$f     = json_decode( (string) $row['fields'], true );
			$f     = is_array( $f ) ? $f : array();
			$out[] = array(
				'id'    => (int) $row['id'],
				'ref'   => isset( $f['_legacy_ref'] ) && is_string( $f['_legacy_ref'] ) ? $f['_legacy_ref'] : '',
				'form'  => (string) $row['form_id'],
				'time'  => (string) $row['submitted_at'],
				'test'  => 2 === (int) $row['is_spam'], // Form Vault deletes a form test by itself.
				'texts' => array_filter( $f, static function ( $name ) {
					return '_' !== substr( (string) $name, 0, 1 );
				}, ARRAY_FILTER_USE_KEY ),
				'files' => isset( $f['_files'] ) && is_array( $f['_files'] ) ? array_values( $f['_files'] ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Lane less-notices: does a line in wp-config.php say that Form Vault gets no updates by itself?
	 *
	 * @return string The reason. Empty = no.
	 */
	public static function no_updates() {
		return defined( 'DFV_DISABLE_AUTO_UPDATE' ) && DFV_DISABLE_AUTO_UPDATE ? 'a line in wp-config.php stops its automatic updates (DFV_DISABLE_AUTO_UPDATE)' : '';
	}
}
