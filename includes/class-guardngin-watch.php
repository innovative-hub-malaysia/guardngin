<?php
/**
 * Important changes: noted at once when they go through WordPress, and found by a comparison with a stored picture of
 * the website when they do not (directly in the database or on the disk).
 *
 * The hooks run in every request, so they only look at the change itself and save one small option.
 *
 * Whoever can write into the database could also write "this is known" there. So the picture and the notes carry a
 * signature made with the security keys of wp-config.php, which are not in the database.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Watch
 */
class GuardNgin_Watch {

	/** lane loader. In the picture, before the sum of a loader file: this plugin has written it, and then "|". */
	const BY = 'by ';

	/** The picture: part => key => value, and "open" = changes that nobody has explained. */
	const OPTION = 'guardngin_watch';

	/** Changes that went through WordPress since the last picture. list = "part:key" => time, value after it; sig. */
	const NOTES = 'guardngin_watch_notes';

	/** The security plugin of our websites. */
	const SECURITY = 'all-in-one-wp-security-and-firewall/wp-security.php';

	/** An unexplained change is shown this long. The event stays longer. */
	const DAYS = 30;

	/** These stay urgent, whoever did it. */
	const URGENT = array( 'watch-admin-new', 'watch-security-off', 'watch-address', 'watch-picture', 'watch-admin-double' );

	/**
	 * Every event: id => type, status, title. No names, addresses or paths in a title: they go into the data. The status
	 * is for a change by somebody who is not known. See event().
	 *
	 * @var array
	 */
	const EVENTS = array(
		'watch-admin-new'        => array( 'user', 'urgent', 'New administrator that is not in the list of known ones' ),
		'watch-admin-known'      => array( 'user', 'info', 'A known person became administrator' ),
		'watch-admin-gone'       => array( 'user', 'info', 'Somebody is no administrator any more' ), // lane look156
		'watch-admin-email'      => array( 'user', 'todo', 'The email address of an administrator was changed' ),
		'watch-admin-password'   => array( 'user', 'todo', 'The password of an administrator was changed' ),
		'watch-admin-double'     => array( 'user', 'urgent', 'Two accounts have the login name of one administrator' ),
		'watch-role'             => array( 'user', 'todo', 'A role can now do what an administrator can' ), // lane 155
		'watch-confirm'          => array( 'user', 'todo', 'The administrators have to be confirmed on the dashboard' ),
		'watch-approved'         => array( 'user', 'urgent', 'A name was added to the list of known administrators' ),
		'watch-picture'          => array( 'problem', 'urgent', 'What GuardNgin keeps for its comparison was changed or deleted' ),
		'watch-plugin-installed' => array( 'plugin', 'todo', 'A plugin was installed' ),
		'watch-plugin-on'        => array( 'plugin', 'todo', 'A plugin was switched on' ),
		'watch-plugin-off'       => array( 'plugin', 'todo', 'A plugin was switched off' ),
		'watch-plugin-deleted'   => array( 'plugin', 'todo', 'A plugin was deleted' ),
		'watch-security-off'     => array( 'plugin', 'urgent', 'The security plugin is off' ),
		'watch-editor-on'        => array( 'problem', 'todo', 'Files can be edited in wp-admin again' ),
		'watch-registration-on'  => array( 'problem', 'todo', 'Anyone can register now' ),
		'watch-address'          => array( 'problem', 'urgent', 'The address of the website was changed' ),
		'watch-site-email'       => array( 'problem', 'todo', 'The administration email was changed' ),
		'watch-file-mu'          => array( 'file', 'todo', 'A file in mu-plugins is new or changed' ),
		'watch-file-loader'      => array( 'file', 'todo', 'A loader file in wp-content is new or changed' ),
		'watch-file-uploads'     => array( 'file', 'todo', 'New PHP file in uploads' ),
		'watch-ignored'          => array( 'guard', 'todo', 'A point of GuardNgin was put on the ignore list' ),
		'watch-again'            => array( 'guard', 'todo', 'The comparison starts again. Look yourself at what may have changed before' ),
	);

	/**
	 * What this request has reported already: one click can fire several hooks.
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Names of plugins that are about to be deleted.
	 *
	 * @var array
	 */
	private static $going = array();

	/**
	 * Users that were administrator before their rights are saved.
	 *
	 * @var array
	 */
	private static $was = array();

	/**
	 * The confirmed administrators as they were when the comparison started, only while it runs.
	 *
	 * @var array|null
	 */
	private static $ok = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'update_user_meta', GuardNgin_Quiet::hook( array( __CLASS__, 'before_rights' ) ), 10, 3 );
		add_action( 'updated_user_meta', GuardNgin_Quiet::hook( array( __CLASS__, 'rights' ) ), 10, 4 );
		add_action( 'added_user_meta', GuardNgin_Quiet::hook( array( __CLASS__, 'rights' ) ), 10, 4 );
		add_action( 'set_user_role', GuardNgin_Quiet::hook( array( __CLASS__, 'role_set' ) ), 99, 2 ); // lane 155
		add_action( 'update_option_' . $GLOBALS['wpdb']->get_blog_prefix() . 'user_roles', GuardNgin_Quiet::hook( array( __CLASS__, 'roles' ) ), 10, 2 ); // lane 155
		add_action( 'granted_super_admin', GuardNgin_Quiet::hook( array( __CLASS__, 'super_admin' ) ) );
		add_action( 'revoked_super_admin', GuardNgin_Quiet::hook( array( __CLASS__, 'super_admin_gone' ) ) );
		add_action( 'deleted_user', GuardNgin_Quiet::hook( array( __CLASS__, 'user_gone' ) ), 10, 3 );
		add_action( 'remove_user_from_blog', GuardNgin_Quiet::hook( array( __CLASS__, 'user_leaves' ) ), 10, 2 ); // lane look156
		add_action( 'profile_update', GuardNgin_Quiet::hook( array( __CLASS__, 'profile' ) ), 10, 2 );
		add_action( 'wp_set_password', GuardNgin_Quiet::hook( array( __CLASS__, 'password' ) ), 10, 3 );
		add_action( 'activated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'plugin_on' ) ) );
		add_action( 'deactivated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'plugin_off' ) ) );
		add_action( 'delete_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'plugin_goes' ) ) );
		add_action( 'deleted_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'plugin_deleted' ) ), 10, 2 );
		add_action( 'upgrader_process_complete', GuardNgin_Quiet::hook( array( __CLASS__, 'plugin_installed' ) ), 10, 2 );
		add_action( 'update_option_users_can_register', GuardNgin_Quiet::hook( array( __CLASS__, 'registration' ) ), 10, 2 );
		add_action( 'update_site_option_registration', GuardNgin_Quiet::hook( array( __CLASS__, 'network_registration' ) ), 10, 3 );
		add_action( 'update_option_aio_wp_security_configs', GuardNgin_Quiet::hook( array( __CLASS__, 'editor' ) ), 10, 2 );
		add_action( 'update_option_siteurl', GuardNgin_Quiet::hook( array( __CLASS__, 'address' ) ), 10, 3 );
		add_action( 'update_option_home', GuardNgin_Quiet::hook( array( __CLASS__, 'address' ) ), 10, 3 );
		add_action( 'update_option_admin_email', GuardNgin_Quiet::hook( array( __CLASS__, 'site_email' ) ), 10, 2 );
		add_filter( 'pre_update_option_' . GuardNgin_Settings::OPTION, array( __CLASS__, 'approvals' ), 10, 2 );
		add_filter( 'rocket_advanced_cache_file', GuardNgin_Quiet::hook( array( __CLASS__, 'rocket_file' ) ), PHP_INT_MAX );
	}

	/**
	 * Security keys that are written in wp-config.php. The ones that WordPress makes itself are in the database, where
	 * an attacker of the database can read them.
	 *
	 * @param array|null $all Values, null = of this website.
	 * @return string Empty when there are none.
	 */
	public static function keys( $all = null ) {
		if ( null === $all ) {
			$all = array();
			foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $name ) {
				$all[] = defined( $name ) ? (string) constant( $name ) : '';
			}
		}
		$good = array();
		foreach ( $all as $key ) {
			if ( strlen( $key ) >= 20 && 'put your unique phrase here' !== $key ) {
				$good[] = $key;
			}
		}
		return implode( '', array_unique( $good ) );
	}

	/**
	 * Signature of a saved value, only good for this option on this website.
	 *
	 * @param string $name Option.
	 * @param array  $data Value.
	 * @param bool   $old  As before 1.3.4: together with what other plugins add to the login keys.
	 * @return string
	 */
	private static function sign( $name, $data, $old = false ) {
		unset( $data['sig'] );
		$keys = self::keys();
		return hash_hmac( 'sha256', $name . '|' . get_current_blog_id() . '|' . serialize( $data ), '' === $keys ? ( $old ? wp_salt() : self::salt() ) : $keys ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- never read back.
	}

	/**
	 * lane 155. A short seal for something that a person has confirmed, with the secret of the record. Whoever can only write in the database
	 * cannot make one.
	 *
	 * @param string $text Text.
	 * @return string 12 letters.
	 */
	public static function seal( $text ) {
		$keys = self::keys();
		return substr( hash_hmac( 'sha256', 'seal|' . get_current_blog_id() . '|' . $text, '' === $keys ? self::salt() : $keys ), 0, 12 );
	}

	/**
	 * The login keys that WordPress itself made. All-In-One Security adds something that changes every week, and not at all
	 * any more when somebody switches that off. That is no change of what is kept here.
	 *
	 * @return string
	 */
	private static function salt() {
		global $wp_filter;
		$others = isset( $wp_filter['salt'] ) ? $wp_filter['salt'] : null;
		unset( $wp_filter['salt'] );
		try {
			return wp_salt();
		} finally {
			if ( null !== $others ) {
				$wp_filter['salt'] = $others; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- put back as it was.
			}
		}
	}

	/**
	 * Sign again what an older version has signed, while the login keys are still the ones of that moment.
	 */
	public static function sign_again() {
		foreach ( '' === self::keys() && ! self::readonly() ? array( self::OPTION, self::NOTES ) : array() as $name ) {
			list( $data, $ours ) = self::kept( $name );
			if ( $ours && ! hash_equals( self::sign( $name, $data ), $data['sig'] ) ) {
				self::keep( $name, $data );
			}
		}
	}

	/**
	 * Save a value with its signature and its number.
	 *
	 * @param string $name Option.
	 * @param array  $data Value.
	 */
	private static function keep( $name, $data ) {
		list( $before, $ours ) = self::kept( $name );
		$data['n']             = max( $ours && isset( $before['n'] ) ? (int) $before['n'] : 0, self::number( $name ) ) + 1;
		$data['sig']           = self::sign( $name, $data );
		// First the database, then the file: a request in between must not take the value of now for an old one.
		if ( update_option( $name, $data, false ) && self::has_proof() ) {
			self::write_proof( array( $name => $data['n'] ) + (array) self::proof() );
		}
	}

	/**
	 * Read a value.
	 *
	 * @param string $name Option.
	 * @return array Value, and whether it is ours: true, false = changed by somebody else, null = there is none. A value of
	 *               ours from before the last one was put back by somebody else.
	 */
	private static function kept( $name ) {
		$data = get_option( $name, null );
		$ours = self::is_ours( $name, $data );
		if ( null === $data ? self::has_proof() : $ours && self::is_older( $name, $data ) ) {
			// Another request may have saved the first one, or a newer one, since this one has read it.
			self::load();
			$data = GuardNgin_Lock::fresh( $name, null );
			$ours = self::is_ours( $name, $data ) && ! self::is_older( $name, $data );
		}
		return null === $data ? array( array(), null ) : array( is_array( $data ) ? $data : array(), $ours );
	}

	/**
	 * Is this value signed by us?
	 *
	 * @param string $name Option.
	 * @param mixed  $data Value.
	 * @return bool
	 */
	private static function is_ours( $name, $data ) {
		return is_array( $data ) && isset( $data['sig'] ) && is_string( $data['sig'] ) && ( hash_equals( self::sign( $name, $data ), $data['sig'] ) || hash_equals( self::sign( $name, $data, true ), $data['sig'] ) );
	}

	/**
	 * Is there a newer one than this value of ours?
	 *
	 * @param string $name Option.
	 * @param array  $data Value.
	 * @return bool
	 */
	private static function is_older( $name, $data ) {
		return ( isset( $data['n'] ) ? (int) $data['n'] : 0 ) < self::number( $name );
	}

	/**
	 * The notes. Notes that are not ours count as none.
	 *
	 * @return array list, and broken = there were some that are not ours, or they were deleted.
	 */
	private static function notes() {
		list( $data, $ours ) = self::kept( self::NOTES );
		if ( ! $ours ) {
			// With a picture there are always notes, also empty ones.
			return array( array(), false === $ours || null !== get_option( self::OPTION, null ) );
		}
		return array( $data['list'], ! empty( $data['broken'] ) );
	}

	/**
	 * The file that says that there was a picture. Outside the database, for somebody who can only write there. It has the
	 * number of the last picture and of the last notes, so that older ones cannot be put back.
	 *
	 * @return string
	 */
	private static function proof_file() {
		return WP_CONTENT_DIR . '/guardngin/proof-' . get_current_blog_id() . '.php';
	}

	/**
	 * What the proof says. A proof with a signature of other keys came with files of another website, and does not count.
	 *
	 * @return array|null Option => number. Null when there is none.
	 */
	private static function proof() {
		$text = GuardNgin_Sight::ask( 'is_readable', self::proof_file() ) ? (string) GuardNgin_Sight::ask( 'file_get_contents', self::proof_file() ) : '';
		if ( ! preg_match( '~: (\d+) (\d+) (\w+)\s*$~', $text, $m ) ) {
			return null;
		}
		$all = array( self::OPTION => (int) $m[1], self::NOTES => (int) $m[2] );
		if ( '' === self::keys() ) {
			// Without keys in wp-config.php the signature depends on the database, so it says nothing.
			return array( self::OPTION => 0, self::NOTES => 0 );
		}
		return hash_equals( self::sign( 'proof', $all ), $m[3] ) ? $all : null;
	}

	/**
	 * Was there a picture of this website before?
	 *
	 * @return bool
	 */
	private static function has_proof() {
		return null !== self::proof();
	}

	/**
	 * Number of the last value that we saved. 0 = not known, because the folder cannot be written.
	 *
	 * @param string $name Option.
	 * @return int
	 */
	private static function number( $name ) {
		$all = self::proof();
		return $all ? $all[ $name ] : 0;
	}

	/**
	 * Write the proof. It is a PHP file that stops at once, so nobody can read it from the internet on any server. When
	 * the folder cannot be written there is none.
	 *
	 * @param array $numbers Option => number.
	 */
	private static function write_proof( $numbers ) {
		$all = array( self::OPTION => (int) $numbers[ self::OPTION ], self::NOTES => (int) $numbers[ self::NOTES ] );
		if ( function_exists( 'file_put_contents' ) && wp_mkdir_p( dirname( self::proof_file() ) ) ) {
			@file_put_contents( self::proof_file(), "<?php\nexit; // GuardNgin keeps here that this website was looked at: " . implode( ' ', $all ) . ' ' . self::sign( 'proof', $all ) . "\n", LOCK_EX ); // phpcs:ignore
		}
	}

	/**
	 * Did somebody change or delete what is kept here, and no comparison has said it yet?
	 *
	 * @return string Empty = no. changed, deleted, older = an old one was put back, or notes = only the notes.
	 */
	private static function trouble() {
		$ours = self::kept( self::OPTION )[1];
		if ( false === $ours ) {
			$now = get_option( self::OPTION );
			return self::is_ours( self::OPTION, $now ) ? 'older' : 'changed';
		}
		if ( null === $ours && self::was_there() ) {
			return 'deleted';
		}
		return self::notes()[1] ? 'notes' : '';
	}

	/**
	 * Is there an alarm about the picture? Then nobody counts as known until a person says so, and nothing else ends it.
	 *
	 * @return bool
	 */
	public static function alarm() {
		return '' !== self::trouble() || isset( self::kept( self::OPTION )[0]['open']['picture:signature'] );
	}

	/**
	 * What a person has to look at after such an alarm, in plain words. Empty when only the notes were changed: then the
	 * picture itself is good, and everything was compared.
	 *
	 * @return string
	 */
	public static function lost() {
		list( $all, $ours ) = self::kept( self::OPTION );
		$sign               = $ours && isset( $all['open']['picture:signature'] ) ? $all['open']['picture:signature'] : array( 'lost' => 'notes' !== self::trouble() );
		return self::alarm() && ! empty( $sign['lost'] ) ? 'GuardNgin cannot say what else was changed before this. Look yourself: site address and administration email (Settings > General), and whether the security plugin is on (Plugins). Then give every administrator a new password (Users).' : '';
	}

	/**
	 * The known administrators that a person has confirmed. A name that is only in the database is left out.
	 *
	 * Without a picture of ours only what was confirmed since then counts: somebody could have deleted the picture and
	 * then added a name. An account that came past WordPress is not the person that was confirmed, whatever its name is.
	 *
	 * @return array Logins.
	 */
	public static function approved() {
		if ( null !== self::$ok ) {
			return self::$ok;
		}
		$list    = (array) GuardNgin_Settings::get( 'approved_admins' );
		$trouble = self::trouble();
		$all     = $trouble ? array() : self::kept( self::OPTION )[0];
		$notes   = self::notes()[0];
		$had     = isset( $all['parts']['approved'] ) ? $all['parts']['approved'] : array();
		$seen    = isset( $all['seen']['approved'] ) ? $all['seen']['approved'] : 0;
		$new     = $list ? self::newcomers( $all, $notes ) : array();
		$out     = array();
		foreach ( $list as $login ) {
			$key  = strtolower( $login );
			$note = isset( $notes[ 'approved:' . $key ] ) && $notes[ 'approved:' . $key ]['time'] >= $seen ? $notes[ 'approved:' . $key ] : null;
			// What a note says is newer than the picture, also "not any more".
			$is = $note ? ! empty( $note['value'] ) && ( ! $trouble || ! empty( $note['value']['alarm'] ) ) : isset( $had[ $key ] );
			if ( $is && ( ! isset( $new[ $key ] ) || ( $note && ! array_diff( $new[ $key ], $note['value']['ids'] ) ) ) ) {
				$out[] = $login;
			}
		}
		return $out;
	}

	/**
	 * Accounts of administrators that are there now, not in the picture, and did not come through WordPress.
	 *
	 * @param array $all   Picture of ours.
	 * @param array $notes Notes.
	 * @return array Login in small letters => numbers of the accounts.
	 */
	private static function newcomers( $all, $notes ) {
		$out = array();
		if ( ! isset( $all['parts']['admins'] ) ) {
			return $out;
		}
		foreach ( (array) self::present() as $id => $one ) {
			$note = isset( $notes[ 'admins:' . $id ] ) && $notes[ 'admins:' . $id ]['time'] >= $all['seen']['admins'] ? $notes[ 'admins:' . $id ] : null;
			if ( self::is_foreign( $one, isset( $all['parts']['admins'][ $id ] ) ? $all['parts']['admins'][ $id ] : null, $note ) ) {
				$out[ strtolower( $one['login'] ) ][] = $id;
			}
		}
		return $out;
	}

	/**
	 * Did this administrator come past WordPress? Also one that lost the role in WordPress and has it again. That somebody
	 * logged in, or has a new password, explains nothing.
	 *
	 * @param array      $one  Administrator now.
	 * @param array|null $old  In the picture.
	 * @param array|null $note Note since the picture, see note_user().
	 * @return bool
	 */
	private static function is_foreign( $one, $old, $note ) {
		if ( $note && ! empty( $note['joined'] ) && $note['value'] ) {
			return $note['value']['login'] !== $one['login'];
		}
		return ! $old || $old['login'] !== $one['login'] || self::has_left( $note );
	}

	/**
	 * Was this user no administrator any more at some time, and did not get the role again in WordPress?
	 *
	 * @param array|null $note Note of an administrator.
	 * @return bool
	 */
	private static function has_left( $note ) {
		return $note && ( null === $note['value'] || ! empty( $note['gone'] ) );
	}

	/**
	 * Names of the list from before version 1.3, which kept no picture: a person confirms them once, all together. Only from
	 * a first look, and only accounts that were administrator then. After a picture that was changed or deleted nobody knows
	 * where a name comes from.
	 *
	 * Needs the checks to be loaded.
	 *
	 * @return array Logins in the list that are not confirmed yet.
	 */
	public static function waiting() {
		if ( self::alarm() ) {
			return array();
		}
		$all = self::kept( self::OPTION )[0];
		$old = array();
		foreach ( isset( $all['open'] ) ? $all['open'] : array() as $o ) {
			if ( 'watch-confirm' === $o['id'] && ! empty( $o['before'] ) ) {
				$old[ $o['key'] ] = $o['before'];
			}
		}
		$out   = array();
		$there = self::accounts( self::present() );
		$old   = self::never_seen( $all ) ? self::older_accounts( $there, self::notes()[0] ) : $old;
		$known = array_map( 'strtolower', self::approved() );
		foreach ( (array) GuardNgin_Settings::get( 'approved_admins' ) as $login ) {
			$key = strtolower( $login );
			if ( isset( $there[ $key ], $old[ $key ] ) && ! array_diff( $there[ $key ], $old[ $key ] ) && ! in_array( $key, $known, true ) ) {
				$out[] = $login;
			}
		}
		return $out;
	}

	/**
	 * lane cache-php. Administrators that were there at the first look, when nobody was known yet: a person confirms them one
	 * after the other. Somebody who came later, or lost the role in between, is not one of them, and nobody is after an alarm.
	 *
	 * @return array Logins.
	 */
	public static function beginners() {
		$there = self::present();
		$all   = self::kept( self::OPTION )[0];
		$from  = self::alarm() ? array() : (array) self::from_start( $there, (array) GuardNgin_Settings::get( 'approved_admins' ), $all, self::notes()[0] );
		$out   = array();
		foreach ( self::accounts( $there ) as $ids ) {
			// A second account with the same name came later.
			if ( ! array_diff( $ids, array_keys( $from ) ) ) {
				$out[] = $there[ $ids[0] ]['login'];
			}
		}
		return $out;
	}

	/**
	 * lane cache-php. See beginners(). The picture keeps them under "first", so nobody can write a name there.
	 *
	 * @param array|null $there Administrators now.
	 * @param array      $list  Names in the list of known administrators.
	 * @param array      $all   Picture of ours.
	 * @param array      $notes Notes.
	 * @return array|null User number => login. Null when it cannot be said now.
	 */
	private static function from_start( $there, $list, $all, $notes ) {
		if ( ! $there ) {
			return isset( $all['first'] ) ? $all['first'] : null;
		}
		$ok    = array_map( 'strtolower', self::approved() );
		$first = isset( $all['first'] ) ? $all['first'] : null;
		if ( null === $first && ( array_diff( array_map( 'strtolower', $list ), $ok ) || ( $ok && ! self::never_seen( $all ) ) ) ) {
			// There was a list before. Who is not in it came after somebody had looked.
			return array();
		}
		if ( null === $first && isset( $all['parts']['admins'] ) ) {
			// A picture of a version that did not keep this. After the second look it does not say any more who was in the first one,
			// and somebody who came past WordPress long ago is in it like all others.
			$first = isset( $all['looks']['admins'] ) && 1 === $all['looks']['admins'] ? array_map( static function ( $one ) {
				return $one['login'];
			}, $all['parts']['admins'] ) : array();
		}
		$late = self::newcomers( $all, $notes );
		$out  = array();
		foreach ( $there as $id => $one ) {
			$key = strtolower( $one['login'] );
			if ( ( null === $first || ( isset( $first[ $id ] ) && $first[ $id ] === $one['login'] ) )
				&& ! ( isset( $late[ $key ] ) && in_array( $id, $late[ $key ], true ) )
				&& ! ( isset( $all['open'][ 'admins:' . $id ] ) && 'watch-admin-new' === $all['open'][ 'admins:' . $id ]['id'] )
				&& self::older_accounts( array( $key => array( $id ) ), $notes ) ) {
				$out[ $id ] = $one['login'];
			}
		}
		return $out;
	}

	/**
	 * Administrators by name.
	 *
	 * @param array|null $admins User number => login and sums.
	 * @return array Login in small letters => user numbers.
	 */
	private static function accounts( $admins ) {
		$out = array();
		foreach ( (array) $admins as $id => $one ) {
			$out[ strtolower( $one['login'] ) ][] = $id;
		}
		return $out;
	}

	/**
	 * Without the ones that became administrator since GuardNgin watches, or were none for a moment. A new password or
	 * email says nothing about that.
	 *
	 * @param array $accounts Login => user numbers.
	 * @param array $notes    Notes.
	 * @return array
	 */
	private static function older_accounts( $accounts, $notes ) {
		return array_filter(
			$accounts,
			static function ( $ids ) use ( $notes ) {
				foreach ( $ids as $id ) {
					$note = isset( $notes[ 'admins:' . $id ] ) ? $notes[ 'admins:' . $id ] : null;
					if ( $note && ( ! empty( $note['joined'] ) || self::has_left( $note ) ) ) {
						return false;
					}
				}
				return true;
			}
		);
	}

	/**
	 * Was the list of known administrators never looked at? Not the same as "no picture": the part before it may have
	 * failed in the first check.
	 *
	 * @param array $all Picture of ours, or empty.
	 * @return bool
	 */
	private static function never_seen( $all ) {
		return ! isset( $all['parts']['approved'] ) && ! self::has_proof();
	}

	/** A hook of WordPress can come here before the checks are loaded. */
	private static function load() {
		class_exists( 'GuardNgin_Runner', false ) || guardngin_load_checks();
	}

	/**
	 * Has this website been compared before? Then a picture that is missing was deleted.
	 *
	 * @return bool
	 */
	private static function was_there() {
		self::load();
		return isset( GuardNgin_Results::results()['hacked'] ) || self::has_proof();
	}

	/**
	 * May this request say who is known? Only the command line, GuardNgin itself, and somebody who may change GuardNgin.
	 *
	 * @return bool
	 */
	private static function may_approve() {
		return ( defined( 'WP_CLI' ) && WP_CLI ) || self::is_own() || ( function_exists( 'wp_get_current_user' ) && is_user_logged_in() && GuardNgin_Settings::may_change() );
	}

	/**
	 * A person says that this administrator is known. Needed when the name is in the list already, but did not come
	 * there through WordPress.
	 *
	 * @param string $login User name.
	 * @return bool
	 */
	public static function approve( $login ) {
		if ( ! self::may_approve() ) {
			return false;
		}
		// Only the accounts of now, and whether this was said with the alarm in view.
		$key = strtolower( $login );
		$all = self::accounts( self::present() );
		self::note( 'approved', $key, array( 'ids' => isset( $all[ $key ] ) ? $all[ $key ] : array(), 'alarm' => self::alarm() ) );
		return true;
	}

	/**
	 * The settings of GuardNgin are saved: who is new in the list of known administrators, and may this request do that?
	 * The same for the points to ignore: what comes there past WordPress is found by the comparison.
	 *
	 * @param mixed $new New settings.
	 * @param mixed $old Settings before.
	 * @return mixed The new settings, not changed.
	 */
	public static function approvals( $new, $old ) {
		if ( GuardNgin_Quiet::over() ) {
			return $new;
		}
		$names = static function ( $all, $key = 'approved_admins' ) {
			return is_array( $all ) && isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? array_map( 'strtolower', array_map( 'strval', $all[ $key ] ) ) : array();
		};
		foreach ( array_diff( $names( $new ), $names( $old ) ) as $login ) {
			if ( ! self::approve( $login ) ) {
				self::event( 'watch-approved', array( 'login' => $login ), $login );
			}
		}
		foreach ( array_diff( $names( $old ), $names( $new ) ) as $login ) {
			self::note( 'approved', $login, null );
		}
		foreach ( self::may_approve() ? array_diff( $names( $new, 'ignored' ), $names( $old, 'ignored' ) ) : array() as $id ) {
			self::note( 'ignored', $id, 1 );
		}
		foreach ( array_diff( $names( $old, 'ignored' ), $names( $new, 'ignored' ) ) as $id ) {
			self::note( 'ignored', $id, null );
		}
		return $new;
	}

	/**
	 * WP Rocket makes its loader file now: exactly this content is known.
	 *
	 * @param mixed $text Content.
	 * @return mixed The same.
	 */
	public static function rocket_file( $text ) {
		if ( is_string( $text ) && '' !== $text ) {
			self::note( 'loaders', 'advanced-cache.php', self::sum_of( 'advanced-cache.php', $text ) );
		}
		return $text;
	}

	/**
	 * Report one change, once per request.
	 *
	 * Our own work, and what a known administrator does in WordPress, is only written down. Three things stay urgent
	 * whoever did it: a hacker can use the account of a known person.
	 *
	 * @param string $id   Event.
	 * @param array  $data Details.
	 * @param string $key  What was changed, for "once".
	 */
	private static function event( $id, $data, $key = '' ) {
		if ( isset( self::$done[ $id . '|' . $key ] ) || ! class_exists( 'GuardNgin_Events', false ) ) {
			return;
		}
		self::$done[ $id . '|' . $key ] = true;
		list( $type, $status, $title ) = self::EVENTS[ $id ];
		if ( ! empty( $data['found'] ) ) {
			// Found by the comparison: whoever is logged in now did not do it.
			$title .= in_array( $id, array( 'watch-confirm', 'watch-again' ), true ) ? '' : ', not through WordPress';
			$status = 'info' === $status ? 'todo' : $status;
		} elseif ( ! in_array( $id, self::URGENT, true ) && 'watch-approved' !== $id && ( self::is_own() || self::by_known() ) ) {
			$status = 'info';
		}
		if ( empty( $data['found'] ) && self::is_own() ) {
			$data['own'] = true;
		}
		GuardNgin_Events::add( $type, $id, $status, $title, $data );
	}

	/**
	 * Is GuardNgin doing this itself?
	 *
	 * @return bool
	 */
	private static function is_own() {
		return class_exists( 'GuardNgin_Events', false ) && is_callable( array( 'GuardNgin_Events', 'is_own' ) ) && GuardNgin_Events::is_own();
	}

	/**
	 * Is a known administrator doing this?
	 *
	 * @return bool
	 */
	private static function by_known() {
		return function_exists( 'wp_get_current_user' ) && is_user_logged_in() && self::is_known( (string) wp_get_current_user()->user_login );
	}

	/**
	 * This change went through WordPress: the next comparison knows it already. Only this one thing, and only the value
	 * that it has now: when somebody changes the same thing again past WordPress, that is still found.
	 *
	 * @param string $part  Part of the picture.
	 * @param string $key   Key in it.
	 * @param mixed  $value Value after the change, null = it is gone.
	 * @param array  $more  More to remember, see note_user().
	 */
	private static function note( $part, $key, $value, $more = array() ) {
		if ( self::readonly() ) {
			return;
		}
		list( $notes, $broken ) = self::notes();

		$n = $part . ':' . $key;
		unset( $notes[ $n ] );
		$notes[ $n ] = array( 'time' => time(), 'value' => $value ) + $more;
		self::keep( self::NOTES, array( 'list' => array_slice( $notes, -300, null, true ), 'broken' => $broken ) );
	}

	/**
	 * An administrator as the picture has it. Only short sums of email and password are kept: enough to see a change,
	 * useless for anything else.
	 *
	 * @param object $u Row of the users table, or WP_User.
	 * @return array
	 */
	private static function person( $u ) {
		return array( 'login' => (string) $u->user_login, 'email' => substr( sha1( strtolower( $u->user_email ) ), 0, 12 ), 'pass' => substr( sha1( $u->user_pass ), 0, 12 ) );
	}

	/**
	 * Note a user in the present state.
	 *
	 * joined = became administrator through WordPress. Only that explains a new administrator: one that somebody made in
	 * the database logs in and gets a new password too. gone = was no administrator any more before this.
	 *
	 * @param int         $user   User.
	 * @param bool        $admin  Administrator now?
	 * @param bool        $joined Became administrator just now.
	 * @param object|false|null $old User data before the change, when WordPress gives it. false = a new password, and
	 *                               WordPress does not say what was there before.
	 */
	private static function note_user( $user, $admin, $joined = false, $old = null ) {
		$u     = $admin ? get_userdata( $user ) : false;
		$notes = self::notes()[0];
		$was   = isset( $notes[ 'admins:' . $user ] ) ? $notes[ 'admins:' . $user ] : null;
		$more  = array();
		if ( $u ) {
			list( $all, $ours ) = self::kept( self::OPTION );
			$known              = $was ? $was['value'] : ( $ours && isset( $all['parts']['admins'][ $user ] ) ? $all['parts']['admins'][ $user ] : null );
			$before             = is_object( $old ) ? self::person( $old ) : ( false === $old && $known ? array_merge( self::person( $u ), array( 'pass' => $known['pass'] ) ) : $known );
			if ( ! $joined && $known && $before !== $known ) {
				// Somebody changed this user past WordPress before. The next comparison must still see that.
				return;
			}
			$more = $joined || ! empty( $was['joined'] ) ? array( 'joined' => 1 ) : ( self::has_left( $was ) ? array( 'gone' => 1 ) : array() );
		}
		self::note( 'admins', $user, $u ? self::person( $u ) : null, $more );
	}

	/**
	 * An email address as the picture has it.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private static function mail_sum( $email ) {
		return GuardNgin_Maillog::mask( $email ) . ' ' . substr( sha1( strtolower( $email ) ), 0, 12 );
	}

	/**
	 * Is this person in the list of known administrators?
	 *
	 * @param string $login User name.
	 * @return bool
	 */
	private static function is_known( $login ) {
		return in_array( strtolower( $login ), array_map( 'strtolower', self::approved() ), true );
	}

	/**
	 * Are these the saved rights of an administrator?
	 *
	 * @param mixed $rights Value of the user meta.
	 * @return bool
	 */
	private static function is_admin_rights( $rights ) {
		// lane 155: whatever the role is called.
		return is_array( $rights ) && ( ! empty( $rights['administrator'] ) || ( GuardNgin_Quiet::load( 'strong' ) && GuardNgin_Strong::of( $rights ) ) );
	}

	/**
	 * lane 155. Somebody got another role. With one that only reads, also the rights go that are written to the account itself.
	 *
	 * @param int    $user User.
	 * @param string $role New role.
	 */
	public static function role_set( $user, $role ) {
		$gone = GuardNgin_Quiet::load( 'strong' ) ? GuardNgin_Strong::role_set( $user, $role ) : array();
		if ( $gone && class_exists( 'GuardNgin_Events', false ) ) {
			GuardNgin_Events::add( 'user', 'watch-rights-gone', 'info', 'Rights of an administrator were taken away together with the role', array( 'user_id' => (int) $user, 'what' => $gone ) );
		}
	}

	/**
	 * lane 155. The roles were saved in WordPress.
	 *
	 * @param mixed $old Before.
	 * @param mixed $new Now.
	 */
	public static function roles( $old, $new ) {
		if ( ! GuardNgin_Quiet::load( 'strong' ) ) {
			return;
		}
		$a = GuardNgin_Strong::of_roles( $old );
		$b = GuardNgin_Strong::of_roles( $new );
		foreach ( array_keys( $a + $b ) as $role ) {
			$is = isset( $b[ $role ] ) ? $b[ $role ] : null;
			if ( $is === ( isset( $a[ $role ] ) ? $a[ $role ] : null ) ) {
				continue;
			}
			self::note( 'roles', $role, $is );
			if ( $is && ! isset( $a[ $role ] ) ) {
				self::event( 'watch-role', array( 'what' => array( $role . ': ' . $is ) ), $role );
			}
		}
	}

	/**
	 * Before the rights of a user are saved: what are they now?
	 *
	 * @param int    $row  Row.
	 * @param int    $user User.
	 * @param string $key  Meta key.
	 */
	public static function before_rights( $row, $user, $key ) {
		global $wpdb;
		if ( $wpdb->get_blog_prefix() . 'capabilities' === $key ) {
			self::$was[ $user ] = self::is_admin_rights( get_user_meta( $user, $key, true ) );
		}
	}

	/**
	 * The rights of a user were saved.
	 *
	 * @param int    $row  Row.
	 * @param int    $user User.
	 * @param string $key  Meta key.
	 * @param mixed  $now  New rights.
	 */
	public static function rights( $row, $user, $key, $now ) {
		global $wpdb;
		if ( $wpdb->get_blog_prefix() . 'capabilities' !== $key ) {
			return;
		}
		$was = ! empty( self::$was[ $user ] );
		$is  = self::is_admin_rights( $now );
		unset( self::$was[ $user ] );
		if ( $was !== $is ) {
			// An administrator of the network stays one, whatever the role on this site is.
			self::note_user( $user, $is || ( is_multisite() && is_super_admin( $user ) ), $is );
		}
		if ( $is && ! $was ) {
			self::new_admin( $user );
		} elseif ( $was && ! $is ) {
			self::admin_gone( get_userdata( $user ) ); // lane look156
		}
	}

	/**
	 * A new administrator of the whole network.
	 *
	 * @param int $user User.
	 */
	public static function super_admin( $user ) {
		$u = get_userdata( $user );
		if ( $u ) {
			self::note( 'supers', strtolower( $u->user_login ), 1 );
			self::note_user( $user, true, true );
		}
		self::new_admin( $user );
	}

	/**
	 * Somebody is no administrator of the network any more.
	 *
	 * @param int $user User.
	 */
	public static function super_admin_gone( $user ) {
		$u = get_userdata( $user );
		if ( $u ) {
			self::note( 'supers', strtolower( $u->user_login ), null );
		}
	}

	/**
	 * Report a new administrator.
	 *
	 * @param int $user User.
	 */
	private static function new_admin( $user ) {
		$u     = get_userdata( $user );
		$login = $u ? (string) $u->user_login : '';
		self::event( self::is_known( $login ) ? 'watch-admin-known' : 'watch-admin-new', array( 'login' => $login, 'user_id' => (int) $user ), $user );
	}

	/**
	 * A deleted user is no surprise for the next comparison.
	 *
	 * @param int           $user User.
	 * @param int|null      $to   Who gets the posts.
	 * @param WP_User|false $was  The user as it was.
	 */
	public static function user_gone( $user, $to = null, $was = false ) {
		self::note( 'admins', $user, null );
		if ( is_object( $was ) && self::is_administrator( $was ) ) {
			self::admin_gone( $was );
		}
	}

	/**
	 * lane look156. Somebody takes a user out of one website of a network. The account itself stays.
	 *
	 * @param int $user User.
	 * @param int $site Website.
	 */
	public static function user_leaves( $user, $site ) {
		$u = get_userdata( $user );
		// This comes before the rights go. WordPress is at that website already.
		if ( (int) $site === get_current_blog_id() && $u && in_array( 'administrator', (array) $u->roles, true ) ) {
			self::note_user( $user, is_super_admin( $user ), false );
			self::admin_gone( $u );
		}
	}

	/**
	 * lane look156. One line in History: an administrator was deleted, or lost the role. Who did it stands in every event. Nothing to do, so
	 * also when the administrators are not confirmed yet.
	 *
	 * @param WP_User|false $u User.
	 */
	private static function admin_gone( $u ) {
		if ( $u ) {
			self::event( 'watch-admin-gone', array( 'login' => (string) $u->user_login, 'user_id' => (int) $u->ID ), (int) $u->ID );
		}
	}

	/**
	 * Is this user an administrator?
	 *
	 * @param WP_User|false $u User.
	 * @return bool
	 */
	private static function is_administrator( $u ) {
		return $u && ( in_array( 'administrator', (array) $u->roles, true ) || ( isset( $u->caps ) && self::is_admin_rights( $u->caps ) ) || ( is_multisite() && is_super_admin( $u->ID ) ) );
	}

	/**
	 * A profile was saved.
	 *
	 * @param int    $user User.
	 * @param object $old  User data before.
	 */
	public static function profile( $user, $old ) {
		$u = get_userdata( $user );
		if ( ! self::is_administrator( $u ) || ! is_object( $old ) ) {
			return;
		}
		$who = array( 'login' => $u->user_login, 'user_id' => (int) $user );
		if ( strtolower( $u->user_email ) !== strtolower( $old->user_email ) ) {
			self::note_user( $user, true, false, $old );
			self::event( 'watch-admin-email', $who + array( 'from' => GuardNgin_Maillog::mask( $old->user_email ), 'to' => GuardNgin_Maillog::mask( $u->user_email ) ), $user );
		}
		if ( $u->user_pass !== $old->user_pass ) {
			self::note_user( $user, true, false, $old );
			self::event( 'watch-admin-password', $who, $user );
		}
	}

	/**
	 * A password was set. WordPress also does this at a login, to save the same password in a newer way: no news.
	 *
	 * @param string      $password The password. Never kept.
	 * @param int         $user     User.
	 * @param object|null $old      User data before, since WordPress 6.7.
	 */
	public static function password( $password, $user, $old = null ) {
		$u = get_userdata( $user );
		if ( ! self::is_administrator( $u ) ) {
			return;
		}
		if ( ! is_object( $old ) && doing_filter( 'authenticate' ) ) {
			// Before WordPress 6.7. It saves a password again only when the database had an old kind of sum, as somebody
			// who changes it there by hand would write. The next comparison must see that.
			return;
		}
		self::note_user( $user, true, false, is_object( $old ) ? $old : false );
		if ( doing_filter( 'authenticate' ) || ( is_object( $old ) && ! empty( $old->user_pass ) && wp_check_password( $password, $old->user_pass ) ) ) {
			return;
		}
		self::event( 'watch-admin-password', array( 'login' => $u->user_login, 'user_id' => (int) $user ), $user );
	}

	/**
	 * Name of a plugin, for the data of an event.
	 *
	 * @param string $file Folder/file.php.
	 * @return array
	 */
	private static function plugin( $file ) {
		$path = WP_PLUGIN_DIR . '/' . $file;
		$name = is_file( $path ) ? get_file_data( $path, array( 'name' => 'Plugin Name' ) )['name'] : '';
		return array( 'plugin' => $file, 'name' => $name );
	}

	/**
	 * Folder of a plugin, or the file of a plugin without a folder.
	 *
	 * @param string $file Folder/file.php.
	 * @return string
	 */
	private static function folder( $file ) {
		return strtok( $file, '/' );
	}

	/**
	 * A plugin was switched on.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin_on( $file ) {
		self::note( 'active', $file, 1 );
		self::event( 'watch-plugin-on', self::plugin( $file ), $file );
	}

	/**
	 * A plugin was switched off.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin_off( $file ) {
		self::note( 'active', $file, null );
		if ( self::SECURITY === $file ) {
			// It kept the file editor closed.
			self::note( 'settings', 'editor', 1 );
		}
		self::event( self::SECURITY === $file ? 'watch-security-off' : 'watch-plugin-off', self::plugin( $file ), $file );
		GuardNgin_Output::gone( $file ); // lane zoom
	}

	/**
	 * A plugin is about to be deleted. After that nobody can read its name any more.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin_goes( $file ) {
		self::$going[ $file ] = self::plugin( $file )['name'];
	}

	/**
	 * A plugin was deleted.
	 *
	 * @param string $file Plugin.
	 * @param bool   $gone It worked.
	 * @param string $name Lane 156: its name, when its files are gone already.
	 */
	public static function plugin_deleted( $file, $gone = true, $name = '' ) {
		if ( $gone && GUARDNGIN_BASENAME === $file ) {
			GuardNgin_Quiet::over( true );
			return;
		}
		if ( $gone ) {
			self::note( 'plugins', self::folder( $file ), null );
			self::note( 'active', $file, null );
			self::event( 'watch-plugin-deleted', array( 'plugin' => $file, 'name' => isset( self::$going[ $file ] ) ? self::$going[ $file ] : $name ), $file );
			GuardNgin_Output::gone( $file ); // lane zoom
		}
	}

	/**
	 * fix undo-watch: the clean-up of GuardNgin moves this folder or file away now, or puts it back. WordPress has no hook for that.
	 * Call it right before the move, so that it also counts when PHP is killed after it. Nothing is written into History: the line of the
	 * clean-up is there.
	 *
	 * @param string            $path  Folder or file.
	 * @param bool              $there Will it be there?
	 * @param string|false|null $sum   For a file in mu-plugins: see picture_of(). Null = a job of an older version, which does not know it.
	 * @param string            $from  Where it is now. Without $sum this one counts, only for the loader of ManageWP: the clean-up has compared
	 *                                 it with its copy.
	 */
	public static function moves( $path, $there, $sum = null, $from = '' ) {
		$name = basename( $path );
		if ( $there && null === $sum && dirname( $path ) === WPMU_PLUGIN_DIR ) {
			$text = '' === $from || '0-worker.php' !== $name ? null : GuardNgin_Sight::ask( 'file_get_contents', $from );
			$sum  = is_string( $text ) ? self::loader_sum( $name, $text ) : false; // Nobody can read it: then it is reported.
		}
		if ( dirname( $path ) === WP_PLUGIN_DIR ) {
			self::note( 'plugins', $name, $there ? 1 : null );
		} elseif ( dirname( $path ) === WPMU_PLUGIN_DIR && false !== $sum ) {
			self::note( 'mu', $name, $there ? $sum : null );
		}
	}

	/**
	 * fix undo-watch: the clean-up switches a plugin on or off now, and no hook says it.
	 *
	 * @param string $file Plugin.
	 * @param bool   $on   Will it be on?
	 */
	public static function turns( $file, $on ) {
		self::note( 'active', $file, $on ? 1 : null );
	}

	/**
	 * fix undo-watch: PHP was killed after moves() or turns() said that something comes, and it did not come. Else somebody else could put
	 * something there until the next look, and nobody would hear of it.
	 *
	 * @param string $path Folder or file. Empty = $file is not on.
	 * @param string $file Plugin.
	 */
	public static function did_not_come( $path, $file = '' ) {
		$places = array( WP_PLUGIN_DIR => 'plugins', WPMU_PLUGIN_DIR => 'mu' );
		$part   = '' === $path ? 'active' : ( isset( $places[ dirname( $path ) ] ) ? $places[ dirname( $path ) ] : '' );
		$name   = '' === $path ? $file : basename( $path );
		$notes  = self::notes()[0];
		if ( isset( $notes[ "$part:$name" ]['value'] ) ) {
			self::note( $part, $name, null );
		}
	}

	/**
	 * fix undo-watch: how the last picture has this file in mu-plugins. Only exactly this one may come back without a word.
	 *
	 * @param string $path File.
	 * @return string|false False = the picture does not have it.
	 */
	public static function picture_of( $path ) {
		list( $all, $ours ) = self::kept( self::OPTION );
		$name               = basename( $path );
		return dirname( $path ) === WPMU_PLUGIN_DIR && $ours && isset( $all['parts']['mu'][ $name ] ) ? $all['parts']['mu'][ $name ] : false;
	}

	/**
	 * A plugin was installed. Updates are not reported here.
	 *
	 * @param object $upgrader Installer of WordPress.
	 * @param array  $what     type, action.
	 */
	public static function plugin_installed( $upgrader, $what ) {
		if ( ! is_array( $what ) || ! isset( $what['type'], $what['action'] ) || 'plugin' !== $what['type'] || 'install' !== $what['action'] ) {
			return;
		}
		$folder = isset( $upgrader->result ) && is_array( $upgrader->result ) && ! empty( $upgrader->result['destination_name'] ) ? (string) $upgrader->result['destination_name'] : '';
		if ( '' !== $folder ) {
			self::note( 'plugins', $folder, 1 );
			self::event( 'watch-plugin-installed', array( 'plugin' => $folder, 'name' => isset( $upgrader->new_plugin_data['Name'] ) ? sanitize_text_field( $upgrader->new_plugin_data['Name'] ) : '' ), $folder );
		}
	}

	/**
	 * Registration was changed.
	 *
	 * @param mixed $old Before.
	 * @param mixed $new Now.
	 */
	public static function registration( $old, $new ) {
		self::note( 'settings', 'register', $new ? 1 : 0 );
		if ( $new && ! $old ) {
			self::event( 'watch-registration-on', array() );
		}
	}

	/**
	 * Registration of a network was changed.
	 *
	 * @param string $name Option.
	 * @param mixed  $new  Now.
	 * @param mixed  $old  Before.
	 */
	public static function network_registration( $name, $new, $old ) {
		$open = array( 'user', 'all' );
		if ( in_array( $new, $open, true ) && ! in_array( $old, $open, true ) ) {
			self::event( 'watch-registration-on', array() );
		}
	}

	/**
	 * lane names: GuardNgin itself turned the file editor off, or on again with Undo.
	 *
	 * @param bool $closed Is it off now?
	 */
	public static function editor_is( $closed ) {
		self::note( 'settings', 'editor', $closed ? 0 : 1 );
	}

	/**
	 * The settings of All-In-One Security were saved: is the file editor open now?
	 *
	 * @param mixed $old Before.
	 * @param mixed $new Now.
	 */
	public static function editor( $old, $new ) {
		$off = static function ( $c ) {
			return is_array( $c ) && ! empty( $c['aiowps_disable_file_editing'] );
		};
		if ( $off( $old ) === $off( $new ) ) {
			return;
		}
		self::note( 'settings', 'editor', $off( $new ) ? 0 : 1 );
		if ( $off( $old ) ) {
			self::event( 'watch-editor-on', array() );
		}
	}

	/**
	 * Address without http or https and www: that change is normal.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function bare( $url ) {
		return untrailingslashit( preg_replace( '~^https?://(www\.)?~', '', strtolower( trim( (string) $url ) ) ) );
	}

	/**
	 * The site address was changed.
	 *
	 * @param string $old  Before.
	 * @param string $new  Now.
	 * @param string $name siteurl or home.
	 */
	public static function address( $old, $new, $name = 'home' ) {
		if ( self::bare( $old ) !== self::bare( $new ) ) {
			self::note( 'settings', $name, self::bare( $new ) );
			self::event( 'watch-address', array( 'from' => (string) $old, 'to' => (string) $new ) );
		}
	}

	/**
	 * The administration email was changed.
	 *
	 * @param string $old Before.
	 * @param string $new Now.
	 */
	public static function site_email( $old, $new ) {
		self::note( 'settings', 'admin_email', self::mail_sum( $new ) );
		self::event( 'watch-site-email', array( 'from' => GuardNgin_Maillog::mask( $old ), 'to' => GuardNgin_Maillog::mask( $new ) ) );
	}

	/**
	 * May this run write anything?
	 *
	 * @return bool
	 */
	private static function readonly() {
		return ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) || GuardNgin_Quiet::over();
	}

	/**
	 * The website now, read past WordPress: a hack can change what WordPress answers.
	 *
	 * @return array Part => key => value. A part that could not be read is null. A part that belongs to the main site of a
	 *               network is not in the list on the other sites.
	 */
	public static function look() {
		$now = array( 'admins' => self::present(), 'doubles' => null ) + self::options();
		// lane 155
		$now['roles'] = GuardNgin_Quiet::load( 'strong' ) ? GuardNgin_Strong::roles() : null;
		if ( is_main_site() ) {
			if ( is_multisite() ) {
				$now['supers'] = self::supers();
			}
			$now['plugins'] = self::names( WP_PLUGIN_DIR );
			$now['mu']      = GuardNgin_Sight::gone( WPMU_PLUGIN_DIR ) ? array() : self::sums( self::names( WPMU_PLUGIN_DIR ), WPMU_PLUGIN_DIR );
			$now['loaders'] = self::sums( array_fill_keys( array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php', 'maintenance.php', 'fatal-error-handler.php', 'install.php', 'sunrise.php' ), 1 ), WP_CONTENT_DIR );
		}
		$now['doubles'] = self::doubles( $now['admins'] );
		return $now;
	}

	/**
	 * Everybody who is administrator now. On the main site of a network also the administrators of the network.
	 *
	 * @return array|null User number => login and sums, null when it could not be read.
	 */
	private static function present() {
		$all = self::admins();
		$all = is_multisite() && is_main_site() ? self::with_supers( $all, self::supers() ) : $all;
		if ( $all ) {
			ksort( $all );
		}
		return $all;
	}

	/**
	 * Their login names, straight from the database: a hack can hide a user in wp-admin.
	 *
	 * @return array
	 */
	public static function logins() {
		return array_column( (array) self::present(), 'login' );
	}

	/**
	 * Login names of administrators that more than one account has. WordPress itself never makes a second one.
	 *
	 * @param array|null $admins Administrators.
	 * @return array|null Login in small letters => number of accounts.
	 */
	private static function doubles( $admins ) {
		global $wpdb;
		if ( ! $admins ) {
			return null;
		}
		$logins = array_values( array_unique( array_map( 'strtolower', array_column( $admins, 'login' ) ) ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, user_login FROM $wpdb->users WHERE user_login IN ( " . implode( ', ', array_fill( 0, count( $logins ), '%s' ) ) . ' )', $logins ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $wpdb->last_error || ! $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $u ) {
			$login         = strtolower( $u->user_login );
			$out[ $login ] = isset( $out[ $login ] ) ? $out[ $login ] + 1 : 1;
		}
		return array_filter(
			$out,
			static function ( $n ) {
				return $n > 1;
			}
		);
	}

	/**
	 * Administrators, by SQL.
	 *
	 * @return array|null User number => login and a sum of email and password, each.
	 */
	private static function admins() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.ID, u.user_login, u.user_email, u.user_pass FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = %s AND m.meta_value LIKE %s", $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"administrator"' ) . '%' ) );
		$out  = array();
		foreach ( (array) $rows as $u ) {
			$out[ (int) $u->ID ] = self::person( $u );
		}
		// A website without any administrator does not exist: then the question failed.
		if ( ! $out ) {
			return null;
		}
		// lane 155: also who can do the same without the name.
		$others = GuardNgin_Quiet::load( 'strong' ) ? GuardNgin_Strong::others() : null;
		if ( null === $others ) {
			return null;
		}
		foreach ( $others as $u ) {
			$out[ (int) $u->ID ] = self::person( $u );
		}
		return $out;
	}

	/**
	 * Administrators of the network, by SQL.
	 *
	 * @return array|null Login in small letters => 1.
	 */
	private static function supers() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_value FROM $wpdb->sitemeta WHERE meta_key = 'site_admins' AND site_id = %d", get_current_network_id() ) );
		$list = $rows ? @unserialize( $rows[0]->meta_value, array( 'allowed_classes' => false ) ) : false; // phpcs:ignore
		return is_array( $list ) && $list ? array_fill_keys( array_map( 'strtolower', array_map( 'strval', $list ) ), 1 ) : null;
	}

	/**
	 * Administrators of the main site and of the network together, so that email and password of both are compared.
	 *
	 * @param array|null $admins Administrators of the site.
	 * @param array|null $supers Logins of the administrators of the network.
	 * @return array|null
	 */
	private static function with_supers( $admins, $supers ) {
		global $wpdb;
		if ( null === $admins || null === $supers ) {
			return null;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, user_login, user_email, user_pass FROM $wpdb->users WHERE user_login IN ( " . implode( ', ', array_fill( 0, count( $supers ), '%s' ) ) . ' )', array_map( 'strval', array_keys( $supers ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		foreach ( $rows as $u ) {
			$admins[ (int) $u->ID ] = self::person( $u );
		}
		return $admins;
	}

	/**
	 * Settings, active plugins and the list of known administrators, by SQL.
	 *
	 * @return array settings, active, approved, ignored.
	 */
	private static function options() {
		global $wpdb;
		$row = array();
		foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN ( 'siteurl', 'home', 'admin_email', 'users_can_register', 'active_plugins', 'aio_wp_security_configs', '" . GuardNgin_Settings::OPTION . "' )" ) as $r ) {
			$row[ $r->option_name ] = (string) $r->option_value;
		}
		if ( ! isset( $row['siteurl'], $row['home'], $row['active_plugins'] ) ) {
			return array( 'settings' => null, 'active' => null, 'approved' => null, 'ignored' => null );
		}
		$list   = @unserialize( $row['active_plugins'], array( 'allowed_classes' => false ) ); // phpcs:ignore
		$aios   = isset( $row['aio_wp_security_configs'] ) ? @unserialize( $row['aio_wp_security_configs'], array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore
		$active = is_array( $list ) ? array_fill_keys( array_map( 'strval', $list ), 1 ) : null;
		if ( null !== $active && is_multisite() && is_main_site() ) {
			$active += array_fill_keys( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ), 1 );
		}
		$known = array();
		$skip  = array();
		if ( isset( $row[ GuardNgin_Settings::OPTION ] ) ) {
			$own   = @unserialize( $row[ GuardNgin_Settings::OPTION ], array( 'allowed_classes' => false ) ); // phpcs:ignore
			$names = static function ( $key ) use ( $own ) {
				return is_array( $own ) ? array_fill_keys( array_map( 'strtolower', array_map( 'strval', isset( $own[ $key ] ) ? (array) $own[ $key ] : array() ) ), 1 ) : null;
			};
			$known = $names( 'approved_admins' );
			$skip  = $names( 'ignored' );
		}
		// The security plugin closes the editor itself, so its setting counts only while it is active.
		$aios_on = isset( $active[ self::SECURITY ] ) || ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ self::SECURITY ] ) );
		$closed  = GuardNgin_Editor::is_closed() || ( $aios_on && ! empty( $aios['aiowps_disable_file_editing'] ) ); // lane names
		return array(
			'settings' => array(
				'siteurl'     => self::bare( $row['siteurl'] ),
				'home'        => self::bare( $row['home'] ),
				'admin_email' => isset( $row['admin_email'] ) ? self::mail_sum( $row['admin_email'] ) : '',
				'register'    => empty( $row['users_can_register'] ) ? 0 : 1,
				'editor'      => $closed ? 0 : 1,
			),
			'active'   => $active,
			'approved' => $known,
			'ignored'  => $skip,
		);
	}

	/**
	 * Folders and PHP files directly in a folder.
	 *
	 * @param string $dir Folder.
	 * @return array|null Name => 1. Null when it could not be read.
	 */
	private static function names( $dir ) {
		$list = GuardNgin_Sight::readable( $dir ) ? GuardNgin_Sight::ask( 'scandir', $dir ) : false;
		if ( ! is_array( $list ) ) {
			return null;
		}
		$out = array();
		foreach ( $list as $name ) {
			if ( '.' !== $name[0] && 'index.php' !== $name && ( GuardNgin_Sight::ask( 'is_dir', $dir . '/' . $name ) || 'php' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) ) {
				$out[ $name ] = 1;
			}
		}
		return $out;
	}

	/**
	 * Sum of each file. The loader of a known firewall counts as one that never changes.
	 *
	 * @param array|null $names Name => 1.
	 * @param string     $dir   Folder.
	 * @return array|null Null when nobody can see whether they are there, or what is in them.
	 */
	private static function sums( $names, $dir ) {
		$out = array();
		foreach ( (array) $names as $name => $one ) {
			$file = $dir . '/' . $name;
			if ( is_file( $file ) ) {
				$whose = GuardNgin_Check_Security::firewall_of( $file );
				$big   = GuardNgin_Loader::is_big( $file ); // lane loader: only its sum, without reading it into the memory.
				$text  = is_readable( $file ) ? GuardNgin_Sight::ask( $big ? 'md5_file' : 'file_get_contents', $file ) : false;
				if ( null === $whose || null === $text ) {
					return null;
				}
				if ( WP_CONTENT_DIR === $dir && is_string( $text ) && GuardNgin_Loader::is_guard( $name, $text ) ) {
					continue; // lane deletions-safe: it comes and goes, and it is our own.
				}
				$out[ $name ] = $whose ? 'known' : ( is_readable( $file ) ? ( $big ? $text : self::loader_sum( $name, (string) $text ) ) : 'closed' );
				$owner        = WP_CONTENT_DIR === $dir && ! $whose && is_string( $text ) ? self::written_by( $name, $out[ $name ] ) : ''; // lane loader
				$out[ $name ] = $owner ? self::BY . $owner . '|' . $out[ $name ] : $out[ $name ];
			} elseif ( is_dir( $file ) ) {
				$out[ $name ] = 'folder';
			} elseif ( ! GuardNgin_Sight::gone( $file ) ) {
				return null;
			}
		}
		return null === $names ? null : $out;
	}

	/**
	 * lane loader: the cache plugin that has written this loader file in wp-content.
	 *
	 * After an update of the plugin its own copy is a new one, and the file in wp-content stays the old one until the plugin writes it again. So
	 * what was known in the last look stays known, as long as no letter of it changes and the plugin is on.
	 *
	 * @param string $name File in wp-content.
	 * @param string $sum  Its sum, see loader_sum().
	 * @return string Plugin. Empty = nobody knows.
	 */
	private static function written_by( $name, $sum ) {
		$owner = GuardNgin_Loader::whose( $name );
		if ( '' !== $owner || ! isset( GuardNgin_Loader::FROM[ $name ] ) ) {
			return (string) $owner;
		}
		list( $all, $ours ) = self::kept( self::OPTION );
		$was                = $ours && isset( $all['parts']['loaders'][ $name ] ) ? $all['parts']['loaders'][ $name ] : '';
		foreach ( array_keys( GuardNgin_Loader::FROM[ $name ] ) as $plugin ) {
			if ( self::BY . $plugin . '|' . $sum === $was && GuardNgin_Tools::active( $plugin ) ) {
				return $plugin;
			}
		}
		return '';
	}

	/**
	 * lane loader: the same for the check of the loader files.
	 *
	 * @param string $name File in wp-content.
	 * @return string Name of the plugin. Empty = nobody knows.
	 */
	public static function owner_of( $name ) {
		$text  = isset( GuardNgin_Loader::FROM[ $name ] ) ? GuardNgin_Sight::ask( 'file_get_contents', WP_CONTENT_DIR . '/' . $name ) : null;
		$owner = is_string( $text ) ? self::written_by( $name, self::loader_sum( $name, $text ) ) : '';
		return $owner ? GuardNgin_Loader::NAMES[ $owner ] : '';
	}

	/**
	 * lane maintenance: the page of WP Toolkit, word for word as it comes, is no news: WP Toolkit writes it again by itself.
	 *
	 * @param string $name Name.
	 * @param string $text Content.
	 * @return string
	 */
	private static function loader_sum( $name, $text ) {
		return 'maintenance.php' === $name && class_exists( 'GuardNgin_Maintenance', false ) && 'known' === GuardNgin_Maintenance::whose( $text ) ? 'known' : self::sum_of( $name, $text );
	}

	/**
	 * lane maintenance: GuardNgin itself has written this file in wp-content, or has deleted it.
	 *
	 * @param string      $name Name.
	 * @param string|null $text Content, null = it is gone.
	 */
	public static function loader_is( $name, $text ) {
		self::note( 'loaders', $name, null === $text ? null : self::loader_sum( $name, $text ) );
	}

	/**
	 * Sum of a file. For the loader file of caches also the sum of its structure.
	 *
	 * @param string $name Name.
	 * @param string $text Content.
	 * @return string
	 */
	private static function sum_of( $name, $text ) {
		return md5( $text ) . ( 'advanced-cache.php' === $name ? ' ' . sha1( self::structure( $text ) ) : '' );
	}

	/**
	 * The code of a file without the few things that may change by themselves: the PHP version that it needs, plain
	 * numbers, and the folder of this website at the start of a path. Everything else stays as it is, also the rest of each path, so a
	 * path to another file is another structure.
	 *
	 * @param string $text PHP file.
	 * @return string
	 */
	public static function structure( $text ) {
		if ( ! GuardNgin_Sight::can( 'token_get_all' ) ) {
			return $text;
		}
		$out  = '';
		$root = wp_normalize_path( ABSPATH );
		foreach ( token_get_all( $text ) as $one ) {
			$kind = is_array( $one ) ? $one[0] : 0;
			$word = is_array( $one ) ? $one[1] : $one;
			if ( in_array( $kind, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			if ( T_LNUMBER === $kind || T_DNUMBER === $kind || ( T_CONSTANT_ENCAPSED_STRING === $kind && preg_match( '~^(["\'])\d+(?:\.\d+){1,2}\1$~', $word ) && preg_match( '~\bversion_compare\((?:phpversion\(\)|PHP_VERSION),$~', $out ) ) ) {
				$word = "\0number";
			} elseif ( T_CONSTANT_ENCAPSED_STRING === $kind && 0 === strpos( substr( $word, 1 ), $root ) && false === strpos( $word, '..' ) ) {
				$word = $word[0] . "\0site/" . substr( $word, 1 + strlen( $root ) );
			}
			$out .= ( preg_match( '~\w$~', $out ) && preg_match( '~^\w~', $word ) ? ' ' : '' ) . $word;
		}
		return $out;
	}

	/**
	 * The first look, right after an update from a version that did not compare, or after the installation. What comes
	 * later past WordPress is found, and the dashboard does not show what the old version thought of the administrators.
	 *
	 * @return bool False = it did not work, a round has to do it.
	 */
	public static function first_look() {
		self::load();
		if ( self::readonly() || null !== get_option( self::OPTION, null ) || self::was_there() ) {
			return true;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return false;
		}
		try {
			if ( null !== GuardNgin_Lock::fresh( self::OPTION, null ) ) {
				return true;
			}
			$class = GuardNgin_Runner::load( 'security' );
			$start = time();
			$r     = self::compare( self::look(), $start );
			foreach ( $class::admins() as $i ) {
				'security-admins' === $i['id'] && GuardNgin_Results::replace( 'security', $i );
			}
			return ! array_intersect( array( 'admins', 'approved' ), $r['unread'] );
		} catch ( Throwable $e ) {
			return false;
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Compare the website with the picture, report what nobody did in WordPress, and keep the new picture.
	 *
	 * The first time a part is seen it is only kept. A part that could not be read keeps its old picture, so that the
	 * change is found when it can be read again.
	 *
	 * @param array $now  Part => key => value, of look() or PHP files in uploads.
	 * @param int   $time Time when the look started: notes that are younger wait for the next comparison.
	 * @return array open = unexplained changes, first = parts seen for the first time, unread = parts that could not be read.
	 */
	public static function compare( $now, $time = 0 ) {
		self::$ok = self::approved();
		try {
			return self::do_compare( $now, $time );
		} finally {
			self::$ok = null;
		}
	}

	/**
	 * See compare().
	 *
	 * @param array $now  Part => key => value.
	 * @param int   $time Time when the look started.
	 * @return array
	 */
	private static function do_compare( $now, $time ) {
		list( $all, $ours ) = self::kept( self::OPTION );
		$notes              = self::notes()[0];
		$why                = self::trouble();
		$ok                 = array_fill_keys( array_map( 'strtolower', self::$ok ), 1 );
		// Nothing of a picture that somebody else has written is used.
		$all    = $ours ? $all : array();
		$never  = ! self::alarm() && self::never_seen( $all );
		$added  = self::newcomers( $all, $notes );
		// For the first look at the list: who was administrator before GuardNgin watched. An open one came later.
		$before = $never && isset( $now['admins'] ) ? self::older_accounts( self::accounts( $now['admins'] ), $notes ) : array();
		$open   = isset( $all['open'] ) && is_array( $all['open'] ) ? $all['open'] : array();
		// lane cache-php: who was there from the start. Somebody who is not any more never comes back into it.
		$first = $why || self::alarm() ? array() : ( isset( $now['admins'], $now['approved'] ) ? self::from_start( $now['admins'], array_map( 'strval', array_keys( $now['approved'] ) ), $all, $notes ) : ( isset( $all['first'] ) ? $all['first'] : null ) );
		$parts  = isset( $all['parts'] ) && is_array( $all['parts'] ) ? $all['parts'] : array();
		$looks  = isset( $all['looks'] ) && is_array( $all['looks'] ) ? $all['looks'] : array();
		$seen   = isset( $all['seen'] ) && is_array( $all['seen'] ) ? $all['seen'] : array();
		$time   = $time ? $time : time();
		$out    = array( 'open' => array(), 'first' => array(), 'unread' => array() );
		$news   = array();
		if ( $why ) {
			$lost                      = 'notes' !== $why || ! empty( $open['picture:signature']['lost'] );
			$news['watch-picture'][]   = array( 'part' => 'picture', 'key' => $why );
			$open['picture:signature'] = array( 'id' => 'watch-picture', 'part' => 'picture', 'key' => $why, 'time' => time(), 'value' => 1, 'lost' => $lost );
		}
		if ( isset( $parts['admins'], $now['admins'], $now['roles'] ) ) {
			// lane 155: a picture from before 1.5.5 knew only the role "administrator", and with a role that got more rights everybody who
			// has it counts. Both is nothing that somebody did with the account. The point about administrators asks for the names.
			$old_roles = isset( $parts['roles'] ) ? $parts['roles'] : null;
			foreach ( array_diff_key( $now['admins'], $parts['admins'] ) as $key => $one ) {
				if ( null === $old_roles ? GuardNgin_Strong::is_other( $key ) : GuardNgin_Strong::by_role( $key, $old_roles ) ) {
					$parts['admins'][ $key ] = $one;
				}
			}
			if ( null === $old_roles ) {
				$parts['roles'] = $now['roles'];
				$looks['roles'] = 1;
			}
		}
		foreach ( $now as $part => $new ) {
			// Who was administrator at the first look at the list? Without that the names say nothing.
			if ( null === $new || ( 'approved' === $part && $never && array_key_exists( 'admins', $now ) && null === $now['admins'] ) ) {
				$out['unread'][] = $part;
				continue;
			}
			if ( 'approved' === $part ) {
				// Names that no person has confirmed are not trusted: they could come from anywhere.
				$old = isset( $parts[ $part ] ) ? $parts[ $part ] : null;
				foreach ( $open as $o ) {
					if ( 'watch-admin-new' === $o['id'] && isset( $o['value']['login'] ) ) {
						unset( $before[ strtolower( $o['value']['login'] ) ] );
					}
				}
				foreach ( array_keys( $new ) as $key ) {
					$n = 'approved:' . $key;
					if ( isset( $ok[ $key ] ) ) {
						continue;
					}
					// It does not count as known, however often it is seen.
					unset( $new[ $key ] );
					if ( isset( $open[ $n ] ) && ! self::explained( $open[ $n ] ) ) {
						if ( $why ) {
							$open[ $n ]['before'] = array();
						}
					} elseif ( $why || null === $old || ( isset( $old[ $key ] ) && isset( $added[ $key ] ) ) ) {
						$open[ $n ] = self::unsure( $key, isset( $before[ $key ] ) ? $before[ $key ] : array() );
					} else {
						$news['watch-approved'][] = array( 'part' => $part, 'key' => $key );
						$open[ $n ]               = array( 'id' => 'watch-approved', 'part' => $part, 'key' => $key, 'time' => time(), 'value' => 1 );
					}
				}
				if ( null === $old || $why ) {
					$out['first'][] = $part;
					foreach ( isset( $now['admins'] ) ? $now['admins'] : array() as $key => $one ) {
						if ( ! isset( $new[ strtolower( $one['login'] ) ] ) ) {
							$news['watch-confirm'][] = array( 'part' => 'admins', 'key' => $key );
						}
					}
				}
				foreach ( $open as $n => $o ) {
					if ( $o['part'] === $part && ( ! isset( $now[ $part ][ $o['key'] ] ) || self::explained( $o ) ) ) {
						unset( $open[ $n ] );
					}
				}
			} elseif ( ! isset( $parts[ $part ] ) && 'doubles' !== $part ) {
				$out['first'][] = $part;
			} else {
				$old = isset( $parts[ $part ] ) ? $parts[ $part ] : array();
				foreach ( array_keys( $old + $new ) as $key ) {
					$a = isset( $old[ $key ] ) ? $old[ $key ] : null;
					$b = isset( $new[ $key ] ) ? $new[ $key ] : null;
					$n = $part . ':' . $key;
					// The same, or changed in WordPress to exactly this. A note from before the last look is an old one that
					// somebody put back.
					$note = isset( $notes[ $n ] ) && $notes[ $n ]['time'] >= ( isset( $seen[ $part ] ) ? $seen[ $part ] : 0 ) ? $notes[ $n ] : null;
					if ( 'admins' === $part && $b && self::is_foreign( $b, $a, $note ) ) {
						$a = null;
					} elseif ( $a === $b || ( $note && $note['value'] === $b ) ) {
						continue;
					}
					$id = self::name_of( $part, $key, $a, $b );
					if ( $id ) {
						$news[ $id ][] = array( 'part' => $part, 'key' => $key );
						$open[ $n ]    = array( 'id' => $id, 'part' => $part, 'key' => $key, 'time' => time(), 'value' => $b );
					}
				}
				// What is gone again, or has changed again, is closed here at the next look. For a file that is safe: there is nothing left that
				// could run, its event stays in History, and a part that could not be read to its end never comes here (null). When the
				// file comes back it is new again, because this picture does not have it.
				foreach ( $open as $n => $o ) {
					$is = isset( $now[ $part ][ $o['key'] ] ) ? $now[ $part ][ $o['key'] ] : null;
					if ( $o['part'] === $part && ( $is !== $o['value'] || self::explained( $o ) ) ) {
						unset( $open[ $n ] );
					}
				}
			}
			$parts[ $part ] = $new;
			$looks[ $part ] = isset( $looks[ $part ] ) ? 2 : 1;
			$seen[ $part ]  = $time;
			foreach ( $notes as $n => $when ) {
				if ( 0 === strpos( $n, $part . ':' ) && $when['time'] <= $time ) {
					unset( $notes[ $n ] );
				}
			}
		}
		if ( ! isset( $now['approved'] ) && isset( $parts['approved'] ) ) {
			// The list was not read now. What does not count any more goes all the same.
			$list = array_map( 'strtolower', (array) GuardNgin_Settings::get( 'approved_admins' ) );
			foreach ( array_keys( array_diff_key( $parts['approved'], $ok ) ) as $key ) {
				unset( $parts['approved'][ $key ] );
				if ( in_array( (string) $key, $list, true ) ) {
					$open[ 'approved:' . $key ] = self::unsure( $key );
				}
			}
		}
		$sign = isset( $open['picture:signature'] ) && ! $why ? $open['picture:signature'] : null;
		if ( $sign && ! empty( $now['admins'] ) && isset( $now['settings'], $now['active'] ) && ! array_diff_key( self::accounts( $now['admins'] ), $ok ) ) {
			// A person has confirmed everybody who is administrator now, all of them after the alarm.
			unset( $open['picture:signature'] );
			if ( ! empty( $sign['lost'] ) ) {
				$news['watch-again'] = array();
			}
		}
		$out['open'] = array_values( $open );
		if ( self::readonly() ) {
			return $out;
		}
		$save = array(
			self::OPTION => array( 'time' => time(), 'parts' => $parts, 'looks' => $looks, 'seen' => $seen, 'open' => $open ) + ( null === $first ? array() : array( 'first' => $first ) ),
			self::NOTES  => array( 'list' => $notes, 'broken' => false ),
		);
		// The first time the notes come first: a picture without notes is an alarm, also for a request in between.
		foreach ( null === $ours ? array_reverse( $save ) : $save as $name => $data ) {
			self::keep( $name, $data );
		}
		if ( isset( $parts['approved'] ) && ! self::has_proof() ) {
			self::write_proof( array( self::OPTION => self::kept( self::OPTION )[0]['n'], self::NOTES => self::kept( self::NOTES )[0]['n'] ) );
		}
		foreach ( $news as $id => $list ) {
			$keys = array();
			foreach ( array_slice( $list, 0, 8 ) as $one ) {
				$word   = self::word( $one['part'], $one['key'], $now );
				$keys[] = strlen( $word ) > 100 ? '...' . substr( $word, -97 ) : $word;
			}
			if ( 'watch-picture' === $id ) {
				// Whatever was hidden this way is most likely an administrator: name them all.
				$keys = array_merge( $keys, array_slice( array_column( isset( $now['admins'] ) ? $now['admins'] : array(), 'login' ), 0, 20 ) );
			}
			if ( 'watch-again' === $id ) {
				$keys = array( 'site address ' . $now['settings']['home'], 'WordPress address ' . $now['settings']['siteurl'], 'administration email ' . strtok( $now['settings']['admin_email'], ' ' ), 'security plugin ' . ( GuardNgin_Tools::active( self::SECURITY ) ? 'on' : 'off' ), 'passwords of ' . implode( ', ', array_column( $now['admins'], 'login' ) ) );
			}
			self::event( $id, array( 'found' => 'check', 'count' => count( $list ), 'what' => $keys ), 'found' );
		}
		return $out;
	}

	/**
	 * A name of the list that no person has confirmed.
	 *
	 * @param string $key    Login in small letters.
	 * @param array  $before Accounts with this name from before the first look.
	 * @return array Open change.
	 */
	private static function unsure( $key, $before = array() ) {
		return array( 'id' => 'watch-confirm', 'part' => 'approved', 'key' => $key, 'time' => time(), 'value' => 1, 'before' => $before );
	}

	/**
	 * Which event is this difference?
	 *
	 * @param string $part Part.
	 * @param string $key  Key.
	 * @param mixed  $a    Before, null = it was not there.
	 * @param mixed  $b    Now, null = it is gone.
	 * @return string Empty = not interesting.
	 */
	private static function name_of( $part, $key, $a, $b ) {
		switch ( $part ) {
			case 'admins':
				if ( null === $b ) {
					return '';
				}
				if ( null === $a || $a['login'] !== $b['login'] ) {
					return self::is_known( $b['login'] ) ? 'watch-admin-known' : 'watch-admin-new';
				}
				return $a['email'] !== $b['email'] ? 'watch-admin-email' : 'watch-admin-password';
			case 'doubles':
				return null === $b ? '' : 'watch-admin-double';
			case 'supers':
				return null === $b ? '' : ( self::is_known( $key ) ? 'watch-admin-known' : 'watch-admin-new' );
			case 'roles': // lane 155
				return null !== $b && array_diff( explode( ', ', $b ), explode( ', ', (string) $a ) ) ? 'watch-role' : '';
			case 'ignored':
				return null === $b ? '' : 'watch-ignored';
			case 'plugins':
				return null === $b ? 'watch-plugin-deleted' : 'watch-plugin-installed';
			case 'active':
				return null === $b ? ( self::SECURITY === $key ? 'watch-security-off' : 'watch-plugin-off' ) : 'watch-plugin-on';
			case 'mu':
				return null === $b || 'known' === $b ? '' : 'watch-file-mu';
			case 'loaders':
				// lane loader: a cache plugin has written it, or it is the file of before and only its plugin went off.
				// WP Rocket empties its file when somebody switches it off, and nothing in it is like no file.
				return null === $b || 'known' === $b || self::sum_of( $key, '' ) === $b || 0 === strpos( $b, self::BY ) || self::is_left( $a, $b ) || self::by_cache( $key, $a, $b ) ? '' : 'watch-file-loader';
			case 'uploads':
				return null === $b ? '' : 'watch-file-uploads';
		}
		$words = array( 'siteurl' => 'watch-address', 'home' => 'watch-address', 'admin_email' => 'watch-site-email' );
		if ( isset( $words[ $key ] ) ) {
			return $words[ $key ];
		}
		return $b ? ( 'register' === $key ? 'watch-registration-on' : 'watch-editor-on' ) : '';
	}

	/**
	 * lane loader: is this the file of a cache plugin that went off, with no letter changed? Whose it is says the check of the loader files.
	 *
	 * @param string|null $a Before.
	 * @param string      $b Now.
	 * @return bool
	 */
	private static function is_left( $a, $b ) {
		$was = explode( '|', substr( (string) $a, strlen( self::BY ) ), 2 );
		return 0 === strpos( (string) $a, self::BY ) && isset( $was[1] ) && $was[1] === $b && ! GuardNgin_Tools::active( $was[0] );
	}

	/**
	 * WP Rocket writes its loader file again now and then. That is no news while the structure is the one from before.
	 *
	 * @param string      $name File in wp-content.
	 * @param string|null $a    Sums before.
	 * @param string      $b    Sums now.
	 * @return bool
	 */
	private static function by_cache( $name, $a, $b ) {
		return 'advanced-cache.php' === $name && null !== $a && GuardNgin_Tools::active( 'wp-rocket/wp-rocket.php' ) && preg_match( '~^\w+ (\w+)\|\w+ \1$~', $a . '|' . $b );
	}

	/**
	 * lane loader: for the check of the loader files. Is this what WP Rocket wrote, as far as the picture and the notes know?
	 *
	 * @param string $text All of advanced-cache.php.
	 * @return bool|null Null = there is no picture to compare with.
	 */
	public static function knows_rocket( $text ) {
		list( $all, $ours ) = self::kept( self::OPTION );
		if ( ! $ours || ! isset( $all['parts']['loaders'] ) ) {
			return null;
		}
		$key = 'loaders:advanced-cache.php';
		if ( isset( $all['open'][ $key ] ) ) {
			return false;
		}
		$is    = self::sum_of( 'advanced-cache.php', $text );
		$notes = self::notes()[0];
		$was   = isset( $all['parts']['loaders']['advanced-cache.php'] ) ? $all['parts']['loaders']['advanced-cache.php'] : null;
		return $was === $is || ( isset( $notes[ $key ] ) && $notes[ $key ]['value'] === $is ) || (bool) self::by_cache( 'advanced-cache.php', $was, $is );
	}

	/**
	 * Has somebody explained this change since, or is it too old?
	 *
	 * @param array $o Open change.
	 * @return bool
	 */
	private static function explained( $o ) {
		if ( 'approved' === $o['part'] ) {
			$known = in_array( (string) $o['key'], array_map( 'strtolower', self::approved() ), true );
			$there = in_array( (string) $o['key'], array_map( 'strtolower', (array) GuardNgin_Settings::get( 'approved_admins' ) ), true );
			return $known || ! $there || ( 'watch-confirm' !== $o['id'] && $o['time'] < time() - self::DAYS * DAY_IN_SECONDS );
		}
		if ( 'doubles' === $o['part'] || 'picture' === $o['part'] ) {
			// The first never becomes normal, the second needs a person: see compare().
			return false;
		}
		return $o['time'] < time() - self::DAYS * DAY_IN_SECONDS || ( in_array( $o['id'], array( 'watch-admin-new', 'watch-admin-known' ), true ) && self::is_known( 'supers' === $o['part'] ? $o['key'] : $o['value']['login'] ) );
	}

	/**
	 * What was changed, as a person knows it.
	 *
	 * @param string $part Part.
	 * @param string $key  Key.
	 * @param array  $now  The website now, for the login name.
	 * @return string
	 */
	private static function word( $part, $key, $now ) {
		if ( 'admins' === $part ) {
			return isset( $now['admins'][ $key ]['login'] ) ? $now['admins'][ $key ]['login'] : 'user ' . $key;
		}
		if ( 'picture' === $part ) {
			$words = array( 'changed' => 'the saved state of the website was changed', 'deleted' => 'the saved state of the website was deleted', 'older' => 'an old state of the website was put back', 'notes' => 'the notes about changes in WordPress were changed or deleted' );
			return isset( $words[ $key ] ) ? $words[ $key ] : (string) $key;
		}
		$words = array( 'siteurl' => 'WordPress address', 'home' => 'site address', 'admin_email' => 'administration email', 'register' => 'registration', 'editor' => 'file editor' );
		return 'settings' === $part && isset( $words[ $key ] ) ? $words[ $key ] : (string) $key;
	}

	/**
	 * Is there a part that was seen only once? Then nothing was compared yet.
	 *
	 * @return bool
	 */
	public static function is_first() {
		$all = self::kept( self::OPTION )[0];
		return empty( $all['looks'] ) || in_array( 1, $all['looks'], true );
	}

	/**
	 * Unexplained changes, for the check: title of the event => what was changed.
	 *
	 * @return array
	 */
	public static function open() {
		list( $all, $ours ) = self::kept( self::OPTION );
		$list               = $ours && isset( $all['open'] ) ? $all['open'] : array();
		$why                = self::trouble();
		$out                = array();
		if ( $why ) {
			// No comparison has said it yet. What somebody else wrote there is not shown.
			$list['picture:signature'] = array( 'id' => 'watch-picture', 'part' => 'picture', 'key' => $why, 'time' => time(), 'value' => 1 );
		}
		foreach ( $list as $o ) {
			if ( 'watch-confirm' === $o['id'] || self::explained( $o ) ) {
				// The point about administrators says it, or somebody has said it since.
				continue;
			}
			$now = 'admins' === $o['part'] ? array( 'admins' => array( $o['key'] => $o['value'] ) ) : array();

			$out[ self::EVENTS[ $o['id'] ][2] ][] = self::word( $o['part'], $o['key'], $now ) . ' (' . wp_date( 'Y-m-d', $o['time'] ) . ')';
		}
		return $out;
	}

	/**
	 * Is this change about who is administrator, or about the picture itself? Such a change is never closed by "This is
	 * known": it needs the names, with "I know this person".
	 *
	 * @param array $o Open change.
	 * @return bool
	 */
	private static function about_people( $o ) {
		return in_array( $o['id'], array( 'watch-admin-new', 'watch-admin-double', 'watch-approved', 'watch-confirm', 'watch-picture' ), true );
	}

	/**
	 * How many unexplained changes can a person close with "This is known"?
	 *
	 * @return int
	 */
	public static function closable() {
		list( $all, $ours ) = self::kept( self::OPTION );
		$n                  = 0;
		foreach ( $ours && isset( $all['open'] ) ? $all['open'] : array() as $o ) {
			$n += self::about_people( $o ) || self::explained( $o ) ? 0 : 1;
		}
		return $n;
	}

	/**
	 * Names in the list of known administrators that came there past WordPress and are not confirmed.
	 *
	 * @return array Logins in small letters.
	 */
	public static function added() {
		list( $all, $ours ) = self::kept( self::OPTION );
		$out                = array();
		foreach ( $ours && isset( $all['open'] ) ? $all['open'] : array() as $o ) {
			if ( 'watch-approved' === $o['id'] && ! self::explained( $o ) ) {
				$out[] = (string) $o['key'];
			}
		}
		return $out;
	}

	/**
	 * Somebody looked at the unexplained changes and knows them. Not the ones about who is administrator: for these
	 * approve() is needed, one name at a time.
	 */
	public static function known() {
		if ( self::readonly() || ! self::may_approve() ) {
			return;
		}
		list( $all, $ours ) = self::kept( self::OPTION );
		if ( $ours ) {
			$all['open'] = array_filter( $all['open'], array( __CLASS__, 'about_people' ) );
			self::keep( self::OPTION, $all );
		}
	}
}
