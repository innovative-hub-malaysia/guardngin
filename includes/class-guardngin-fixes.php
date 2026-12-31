<?php
/**
 * The fixes: small, safe, written down with the old value, and with undo where that is possible.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Fixes
 */
class GuardNgin_Fixes {

	const LOG = 'guardngin_fix_log';
	const MAX = 100;

	/** Fixes that write a rule in uploads/.htaccess. */
	const RULES = array( 'uploads-no-php' => 'php', 'webp-rule' => 'webp' );

	/**
	 * All fixes. auto = may run by itself (setting), undo = the old value can come back.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'expired-transients' => array( 'title' => 'Delete expired temporary data', 'auto' => true, 'undo' => false ),
			'rocket-bloat'       => array( 'title' => 'Clear the page cache and the theme CSS files together', 'auto' => true, 'undo' => false ),
			'default-role'       => array( 'title' => 'New users start with the lowest role', 'auto' => true, 'undo' => true ),
			'empty-temp-files'   => array( 'title' => 'Delete empty leftover files', 'auto' => true, 'undo' => false ),
			'webp-rule'          => array( 'title' => 'Send the WebP copies to browsers that can read them', 'auto' => true, 'undo' => true ),
			'webp-out'           => array( 'title' => 'Take the rule for WebP copies out again', 'auto' => false, 'undo' => false ),
			'comments-off'       => array( 'title' => 'Turn off comments and pingbacks for new posts', 'auto' => false, 'undo' => true ),
			'resmushit-off'      => array( 'title' => 'Switch reSmush.it off', 'auto' => false, 'undo' => false ),
			'registration-off'   => array( 'title' => 'Turn off open registration', 'auto' => false, 'undo' => true ),
			'uploads-no-php'     => array( 'title' => 'Refuse PHP files in uploads', 'auto' => false, 'undo' => true ),
		);
	}

	/**
	 * Do the next automatic fix that is switched on, needed, and not tried yet in this round.
	 *
	 * @return array|null Modules to check again, null when nothing is left.
	 */
	public static function next() {
		$on    = (array) GuardNgin_Settings::get( 'auto_fix' );
		$all   = self::all();
		$tried = array_column( self::since(), 'fix' );
		$todo  = array();
		foreach ( GuardNgin_Runner::problems( GuardNgin_Runner::results() ) as $i ) {
			if ( 'fix' === $i['status'] && ! empty( $all[ $i['fix'] ]['auto'] ) && ! empty( $on[ $i['fix'] ] ) && ! in_array( $i['fix'], $tried, true ) ) {
				$todo[ $i['fix'] ][] = $i['module'];
			}
		}
		if ( ! $todo ) {
			return null;
		}
		$id = key( $todo );
		// A rule that this server does not follow changes the point too: then it says whom to ask.
		return self::apply( $id, 'automatic' )['ok'] || isset( self::RULES[ $id ] ) ? $todo[ $id ] : array();
	}

	/**
	 * Automatic fixes after the end of the last round.
	 *
	 * @return array Lines of the log.
	 */
	public static function since() {
		$history = GuardNgin_Runner::history();
		$key     = $history && isset( end( $history )['log'] ) ? end( $history )['log'] : '';
		$out     = array();
		foreach ( self::log() as $l ) {
			if ( 'automatic' === $l['by'] ) {
				$out[] = $l;
			}
			if ( $l['key'] === $key ) {
				$out = array();
			}
		}
		return $out;
	}

	/**
	 * Run one fix and write it down, also when it stops with an error.
	 *
	 * @param string $id Fix.
	 * @param string $by Who started it.
	 * @return array ok, message.
	 */
	public static function apply( $id, $by = '' ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) || GuardNgin_Runner::readonly() ) {
			return array( 'ok' => false, 'message' => 'Unknown fix, or this is a read-only run.' );
		}
		if ( '' === $by && is_user_logged_in() && ! GuardNgin_Settings::may_change() ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$line = array(
			'key'     => wp_generate_password( 12, false ),
			'time'    => time(),
			'fix'     => $id,
			'by'      => $by ? $by : ( is_user_logged_in() ? wp_get_current_user()->user_login : 'command line' ),
			'ok'      => false,
			'message' => 'PHP stopped during this fix.',
			'old'     => null,
			'new'     => null,
			'undone'  => 0,
		);
		// Written before the work: when PHP dies, the line stays, and the fix is not tried for ever.
		self::write( $line );
		try {
			$r = call_user_func( array( __CLASS__, 'do_' . str_replace( '-', '_', $id ) ), 'automatic' === $by );
		} catch ( Throwable $e ) {
			$r = array( 'ok' => false, 'message' => 'It stopped with an error: ' . $e->getMessage() );
		}
		self::write( array_merge( $line, $r ) );
		return $r;
	}

	/**
	 * Add a line to the log, or replace the line with the same key.
	 *
	 * @param array $line Line.
	 */
	private static function write( $line ) {
		$log  = self::log();
		$last = $log ? count( $log ) - 1 : 0;
		if ( $log && $log[ $last ]['key'] === $line['key'] ) {
			$log[ $last ] = $line;
		} else {
			$log[] = $line;
		}
		update_option( self::LOG, array_values( array_slice( $log, -self::MAX ) ), false );
	}

	/**
	 * Put the old value back. Not when somebody changed it again since.
	 *
	 * @param string $key Key of the log line.
	 * @return array ok, message.
	 */
	public static function undo( $key ) {
		if ( is_user_logged_in() && ! GuardNgin_Settings::may_change() ) {
			return array( 'ok' => false, 'message' => 'Not allowed. In a network only its administrator can do this.' );
		}
		$log = self::log();
		$all = self::all();
		foreach ( $log as $n => $line ) {
			if ( $line['key'] !== $key ) {
				continue;
			}
			if ( empty( $all[ $line['fix'] ]['undo'] ) || ! $line['ok'] || $line['undone'] || ! is_array( $line['old'] ) ) {
				return array( 'ok' => false, 'message' => 'This line cannot be undone.' );
			}
			if ( isset( self::RULES[ $line['fix'] ] ) ) {
				$r = GuardNgin_Rules::undo( self::RULES[ $line['fix'] ] );
				if ( $r['ok'] ) {
					$log[ $n ]['undone'] = time();
					update_option( self::LOG, $log, false );
				}
				return $r;
			}
			foreach ( $line['new'] as $option => $value ) {
				if ( (string) get_option( $option ) !== (string) $value ) {
					return array( 'ok' => false, 'message' => 'The setting ' . $option . ' was changed again after this fix. Nothing was put back.' );
				}
			}
			foreach ( $line['old'] as $option => $value ) {
				update_option( $option, $value );
			}
			$log[ $n ]['undone'] = time();
			update_option( self::LOG, $log, false );
			return array( 'ok' => true, 'message' => 'The old value is back.' );
		}
		return array( 'ok' => false, 'message' => 'Not found in the log.' );
	}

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
			return array( 'ok' => false, 'message' => $e->getMessage() );
		}
		return array( 'ok' => true, 'message' => $message, 'old' => $old, 'new' => $new );
	}

	/** Expired transients. @return array */
	private static function do_expired_transients() {
		$before = GuardNgin_Tools::expired_transients();
		delete_expired_transients( true );
		return array( 'ok' => true, 'message' => 'Deleted ' . max( 0, $before - GuardNgin_Tools::expired_transients() ) . ' expired entries.' );
	}

	/** Page cache, minified files and Divi CSS belong together: clearing only one breaks the look. @return array */
	private static function do_rocket_bloat() {
		if ( ! function_exists( 'rocket_clean_domain' ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket is not active.' );
		}
		// Saved pages link these files. When PHP stops half-way, a later request clears the pages: GuardNgin_Schedule::finish_clearing().
		update_option( GuardNgin_Schedule::CLEARING, time() . '|0', true );
		rocket_clean_domain();
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'do_remove_static_resources' ) ) {
			ET_Core_PageResource::do_remove_static_resources( 'all', 'all' );
		}
		if ( function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
		}
		// Again: a visitor can have opened a page in between.
		rocket_clean_domain();
		delete_option( GuardNgin_Schedule::CLEARING );
		return array( 'ok' => true, 'message' => 'The cache is cleared. It fills again by itself.' );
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
		deactivate_plugins( $file );
		return is_plugin_active( $file )
			? array( 'ok' => false, 'message' => 'reSmush.it is still active.' )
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

	/** Comments. @return array */
	private static function do_comments_off() {
		return self::options(
			array(
				'default_pingback_flag'  => '0',
				'default_ping_status'    => 'closed',
				'default_comment_status' => 'closed',
			),
			'Comments and pingbacks are off for new posts.'
		);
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

	/** The check has seen an old browser get WebP. @return array */
	private static function do_webp_out() {
		$r = GuardNgin_Rules::undo( 'webp', 'cache' );
		return $r['ok'] ? array( 'ok' => true, 'message' => GuardNgin_Rules::MIXED . ' ' . $r['message'] ) : $r;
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

	/** Empty files. Each one is looked at again right before it goes. @return array */
	private static function do_empty_temp_files() {
		GuardNgin_Runner::load( 'backup' );
		if ( GuardNgin_Check_Backup::last_complete() < time() - 40 * DAY_IN_SECONDS ) {
			return array( 'ok' => false, 'message' => 'No complete backup of the last 40 days, so nothing was deleted.' );
		}
		$gone = array();
		foreach ( GuardNgin_Tools::empty_leftovers() as $file ) {
			clearstatcache( true, $file );
			if ( is_file( $file ) && ! is_link( $file ) && 0 === filesize( $file ) && wp_delete_file( $file ) !== false && ! file_exists( $file ) ) {
				$gone[] = GuardNgin_Tools::short( $file );
			}
		}
		return array( 'ok' => (bool) $gone, 'message' => $gone ? 'Deleted ' . count( $gone ) . ' empty files: ' . GuardNgin_Tools::join( $gone, 20 ) : 'No file could be deleted. The hosting company may own them.' );
	}
}
