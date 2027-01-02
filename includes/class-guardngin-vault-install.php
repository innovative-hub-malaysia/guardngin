<?php
/**
 * Form Vault as a plugin of its own: the download, the proof that it is ours, the installation, and the way back when it
 * breaks a page or when PHP dies in the middle.
 *
 * On the day when the code of Form Vault is a part of GuardNgin this file goes in one piece. With it go the few lines that
 * name GuardNgin_Vault_Install, the fix "vault-install", and "guardngin_vault_files" in uninstall.php.
 *
 * Loaded with the checks. A request of a visitor loads it only while a trial waits, see GuardNgin_Vault::init().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-return-work.php'; // lane back.

/**
 * Class GuardNgin_Vault_Install
 */
class GuardNgin_Vault_Install {

	/** Where Form Vault comes from. Nothing else is ever installed. */
	const LATEST = 'https://api.github.com/repos/innovative-hub-malaysia/form-vault/releases/latest';
	const ZIP    = 'https://github.com/innovative-hub-malaysia/form-vault/releases/download/v%1$s/form-vault-%1$s.zip';

	/** The first version that GuardNgin installs: the one that it was tested with. bin/build-release.sh warns when a newer one is out. */
	const FIRST = '2.3.0';

	/** Largest zip in bytes, ten times the one of 2.3.0. A larger one is something else, and must not fill the disk. */
	const LARGEST = 3145728;

	/**
	 * Site option, written before the first file: what GuardNgin put into the folder form-vault. version. files: name =>
	 * size, as in the zip. before: the same of earlier tries, whose files can still be there. done: was everything written?
	 * bad: tries since it last worked. time: of the last one.
	 */
	const FILES = 'guardngin_vault_files';

	/** lane 155. Site option: the newest version of Form Vault with our signature that this website has seen. An older one is not installed. */
	const NEWEST = 'guardngin_vault_newest';

	/** So often GuardNgin tries to complete a half copy, once a night. Then it is for the team. */
	const TRIES = 7;

	/** Seconds until a trial counts as broken off. The look at the pages takes less. */
	const TRIAL = 180;

	/** lane slow: seconds for the files of Form Vault and for switching it on. */
	const ROOM = 5;

	/**
	 * Version of the last download.
	 *
	 * @var string
	 */
	private static $version = '';

	/**
	 * Is the reason one that only a person can change? Then a person reads it at once. Everything else is first tried again every
	 * night for a week.
	 *
	 * @var bool
	 */
	private static $person = false;

	/**
	 * The plugin Form Vault in the folder of the plugins. Whether Form Vault works on this website is another question, see
	 * GuardNgin_Vault_Link::there().
	 *
	 * @return array file (folder/file.php, empty = not there), on, blind (could not look, so nobody knows if it is there).
	 */
	public static function find() {
		return GuardNgin_Sight::aside( array( __CLASS__, 'seek' ) ); // It says itself that it could not look.
	}

	/**
	 * See find().
	 *
	 * @return array
	 */
	public static function seek() {
		$out  = array( 'file' => '', 'on' => false, 'blind' => false );
		$dirs = array();
		try {
			// Not glob(): hosting companies switch it off.
			foreach ( new DirectoryIterator( WP_PLUGIN_DIR ) as $f ) {
				if ( ! $f->isDot() ) {
					$dirs[] = $f->getFilename();
				}
			}
		} catch ( Exception $e ) {
			$out['blind'] = true;
		}
		sort( $dirs );
		foreach ( GuardNgin_Vault_Link::MAIN as $name ) {
			foreach ( $dirs as $dir ) {
				$file = $dir . '/' . $name;
				$at   = WP_PLUGIN_DIR . '/' . $file;
				if ( ! GuardNgin_Sight::is_file( $at ) ) {
					if ( $dir . '.php' === $name && ! GuardNgin_Sight::gone( $at ) ) {
						$out['blind'] = ! $out['file']; // No right to look into its folder.
					}
					continue;
				}
				if ( ! GuardNgin_Sight::readable( $at ) ) {
					$out['blind'] = ! $out['file'];
					continue;
				}
				if ( false === strpos( GuardNgin_Sight::text( $at ), GuardNgin_Vault_Link::VERSION ) ) {
					continue; // Another plugin with this name.
				}
				$on = GuardNgin_Tools::active( $file );
				if ( $on || ! $out['file'] ) {
					$out = array( 'file' => $file, 'on' => $on, 'blind' => false );
				}
				if ( $on ) {
					return $out;
				}
			}
		}
		return $out;
	}

	/**
	 * Is this another plugin than Form Vault?
	 *
	 * @param string $file Folder/file.php.
	 * @return bool
	 */
	public static function is_other( $file ) {
		return ! in_array( basename( (string) $file ), GuardNgin_Vault_Link::MAIN, true );
	}

	/**
	 * What GuardNgin put into the folder form-vault.
	 *
	 * @return array See FILES. Empty = nothing.
	 */
	private static function record() {
		$r = get_site_option( self::FILES );
		return is_array( $r ) ? $r + array( 'version' => '', 'files' => array(), 'before' => array(), 'done' => 0, 'bad' => 0, 'time' => 0 ) : array();
	}

	/**
	 * Whose files are these, and are all of them there? In a network the files are the same for all websites, and somebody
	 * can have put other ones there since.
	 *
	 * @param string $file What find() found.
	 * @return string own, half (own, but not complete, or not even one file came), mixed (half, with files of somebody else
	 *                between them), other. Empty = there is no such folder.
	 */
	private static function whose( $file ) {
		$dir = WP_PLUGIN_DIR . '/form-vault';
		if ( $file && 'form-vault' !== dirname( $file ) ) {
			return 'other';
		}
		$r = self::record();
		if ( ! GuardNgin_Sight::there( $dir ) ) {
			return $r && ! $r['done'] ? 'half' : '';
		}
		if ( ! $r || ! GuardNgin_Sight::is_dir( $dir ) || ! GuardNgin_Sight::ask( 'is_readable', $dir ) ) {
			return 'other';
		}
		$now = $r['done'] && $file ? ( GuardNgin_Sight::data( WP_PLUGIN_DIR . '/' . $file, array( 'v' => 'Version' ) ) + array( 'v' => '' ) )['v'] : $r['version'];
		if ( $now !== $r['version'] ) {
			// Form Vault updates itself. An older one was put there by a person.
			return version_compare( $now, $r['version'], '>' ) ? 'own' : 'other';
		}
		$have = array();
		$all  = new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS );
		foreach ( new RecursiveIteratorIterator( $all, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
			$have[ str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) ) ] = $f->isLink() ? -1 : $f->getSize();
		}
		if ( ! array_diff_assoc( $r['files'], $have ) ) {
			return 'own';
		}
		// PHP writes its errors into a file "error_log" next to the code.
		unset( $have['error_log'] );
		return array_diff_key( $have, $r['files'] + $r['before'] ) ? 'mixed' : 'half';
	}

	/**
	 * Form Vault is not there. What does a person read?
	 *
	 * When it was here before, it is the decision of a person. That is asked for each website of a network: there, files that
	 * GuardNgin put there for another website do not count, and neither do the ones of an installation that did not work.
	 *
	 * @param bool $need Is there a form?
	 * @return array|null Items. Null = it is in the list of plugins that are on, but it did not run in this request.
	 */
	public static function missing( $need ) {
		$now = self::find();
		if ( $now['on'] ) {
			return null;
		}
		if ( $now['blind'] ) {
			return $need ? array( GuardNgin_Tools::item( 'vault', 'ask', 'Form Vault does not run, and GuardNgin could not look for it', 'The folder of the plugins, or a file in it, cannot be read. Look under Plugins: is Form Vault there, and is it on? Without it nobody keeps a copy of the enquiries. Ask the hosting company to correct the rights of the files in wp-content/plugins.' ) + array( 'unknown' => 'try' ) ) : array();
		}
		$whose = self::whose( $now['file'] );
		$seen  = GuardNgin_Vault::state( 'seen' ) || ( $now['file'] && 'other' === $whose ) || ( GuardNgin_Vault_Link::was_here() && ! GuardNgin_Vault::state( 'mine' ) );
		if ( $seen && ! GuardNgin_Runner::readonly() ) {
			GuardNgin_Vault::keep( array( 'seen' => 1 ) );
		}
		if ( ! $need ) {
			return array();
		}
		// lane back.
		$back = GuardNgin_Return_Work::points( 'vault', 'vault' );
		if ( null !== $back ) {
			return $back;
		}
		if ( $seen ) {
			return array( GuardNgin_Tools::item( 'vault', 'info', $now['file'] ? 'Form Vault is switched off: nobody keeps a copy of the enquiries' : 'Form Vault was deleted: nobody keeps a copy of the enquiries', 'Somebody did that, and GuardNgin does not know when. So it does not change it by itself. When an email gets lost, the enquiry is lost too. Bring it back with the first button. Or leave it off: then this point goes away.', 'vault-install' ) + array( 'fixes' => array( GuardNgin_Return_Work::no( 'vault' ) ) ) );
		}
		if ( 'mixed' === $whose ) {
			return array( GuardNgin_Tools::item( 'vault', 'ask', 'Form Vault is only half there, and other files are in its folder', 'So it cannot be switched on, and nobody keeps a copy of the enquiries. GuardNgin does not touch the files of somebody else. Look into the folder wp-content/plugins/form-vault. When nobody needs it, delete it: then GuardNgin installs Form Vault again.' ) );
		}
		if ( 'half' === $whose ) {
			$r = self::record();
			if ( $r['bad'] >= self::TRIES ) {
				return array( GuardNgin_Tools::item( 'vault', 'ask', 'Form Vault could not be installed: ' . $r['bad'] . ' tries did not work', 'The website works as before, but nobody keeps a copy of the enquiries. GuardNgin does not try it again by itself. Press "Need help?" and tell us. Often the disk is full, or the hosting company stops PHP too early.', 'vault-install' ) );
			}
			if ( $r['time'] < time() - 20 * HOUR_IN_SECONDS && ! GuardNgin_Runner::readonly() ) {
				GuardNgin_Fixes::try_again( 'vault-install' ); // Once a night.
			}
		}
		return array( GuardNgin_Tools::item( 'vault', 'fix', 'Nobody keeps a copy of the enquiries', 'When an email gets lost, the enquiry is lost too. Form Vault keeps a copy on this website.', 'vault-install' ) );
	}

	/** lane slow: did the last look() end because a page gave no answer? @var bool */
	private static $silent = false;

	/**
	 * Does every page answer, and to its end? A question at the end of the address goes past the page cache.
	 *
	 * @param array $pages Addresses.
	 * @return string Empty = yes, otherwise what is wrong.
	 */
	private static function look( $pages ) {
		self::$silent = false;
		foreach ( $pages as $name => $url ) {
			$r = array();
			for ( $try = 1; $try <= 2; $try++ ) {
				$r = GuardNgin_Tools::get( add_query_arg( 'guardngin_look', (string) wp_rand( 100000, 999999 ), $url ), array( 'timeout' => GuardNgin_Pace::patience() /* lane slow */ ) );
				if ( 200 === $r['code'] && false !== stripos( $r['body'], '</html>' ) ) {
					continue 2;
				}
			}
			self::$silent = ! $r['code'];
			return $name . ' ' . ( 200 === $r['code'] ? 'stops in the middle' : GuardNgin_Tools::answer( $r ) );
		}
		return '';
	}

	/**
	 * The fix: install Form Vault and switch it on. Every step leaves a working website when PHP dies in it: the files
	 * alone do nothing, and a plugin that is on without its look at the pages is switched off by broken_off().
	 *
	 * @return array ok, message, old, new, later.
	 */
	public static function install() {
		$no   = static function ( $why, $person = false ) {
			return array( 'ok' => false, 'message' => $why ) + ( $person ? array( 'later' => true ) : array( 'later' => 'night', 'unsure' => true ) );
		};
		$now  = self::find();
		if ( GuardNgin_Vault_Link::there() || $now['on'] ) {
			return array( 'ok' => true, 'message' => 'Form Vault is on already.' );
		}
		if ( $now['blind'] ) {
			return $no( 'GuardNgin could not look into the folder of the plugins, so nothing was installed. Ask the hosting company to correct the rights of the files in wp-content/plugins.', true );
		}
		$forms = GuardNgin_Vault_Work::forms();
		if ( ! $forms['cf7'] && ! $forms['divi'] ) {
			return $no( 'This website has no form that Form Vault can save.', true );
		}
		$whose = self::whose( $now['file'] );
		if ( 'mixed' === $whose ) {
			return $no( 'Form Vault is only half there, and other files are in the folder form-vault. GuardNgin does not touch them.', true );
		}
		if ( 'half' === $whose ) {
			$r = self::record();
			update_site_option( self::FILES, array( 'bad' => $r['bad'] + 1, 'time' => time() ) + $r ); // Before the work: PHP can die again.
		}
		$pages = array( 'The home page' => home_url( '/' ) );
		foreach ( $forms['pages'] as $n => $page ) {
			$pages[ $n ? 'The page with the other form' : 'The page with the form' ] = get_permalink( $page );
		}
		// lane slow: the look before it, and the work with the look after it, each have a request of their own when the pages are slow.
		$known = GuardNgin_Pace::known( 'vault' );
		$bad   = $known ? '' : self::look( $pages );
		if ( $bad ) {
			return $no( $bad . ' already now, without Form Vault. So GuardNgin could not see whether Form Vault does any harm. Correct that first.' );
		}
		if ( ! $known && GuardNgin_Job::left() < self::ROOM + count( $pages ) * max( 1, 1.5 * GuardNgin_Pace::usual() ) && GuardNgin_Pace::know( 'vault' ) ) {
			return GuardNgin_Pace::once_more();
		}
		if ( ! $now['file'] || 'half' === $whose ) {
			self::$person = false;
			$why          = self::put();
			if ( '' !== $why ) {
				return $no( $why, self::$person );
			}
			$now['file'] = 'form-vault/form-vault.php';
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		GuardNgin_Return_Work::begin( 'vault' ); // lane back.
		GuardNgin_Vault::keep( array( 'trial' => time(), 'mine' => 1 ) );
		if ( time() - (int) GuardNgin_Lock::fresh( GuardNgin_Vault::OPTION, array( 'trial' => 0 ) )['trial'] > MINUTE_IN_SECONDS ) {
			return $no( 'The database did not keep a note of GuardNgin, so Form Vault was not switched on.' );
		}
		require_once __DIR__ . '/class-guardngin-plugin-list.php';
		GuardNgin_Vault_Link::$off = false;
		GuardNgin_Fixes::only_a_person();
		try {
			$is  = GuardNgin_Plugin_List::change(
				static function () use ( $now ) {
					return activate_plugin( $now['file'] );
				}
			);
			$r   = $is['r'];
			$bad = $is['stop'];
			if ( '' === $bad ) {
				$bad = is_wp_error( $r ) ? 'WordPress could not switch it on: ' . GuardNgin_Text::short( $r->get_error_message() ) : GuardNgin_Pace::together(
					static function () use ( $pages ) {
						return self::look( $pages ); // lane gentle: nobody rests in the middle of it.
					}
				);
			}
		} catch ( Throwable $e ) {
			$bad = 'It stopped with an error: ' . GuardNgin_Text::short( $e->getMessage() );
		}
		if ( '' === $bad && ! GuardNgin_Tools::active( $now['file'] ) ) {
			$bad = 'It took too long';
		}
		if ( '' !== $bad ) {
			self::off( $now['file'] );
			GuardNgin_Return_Work::failed( 'vault' ); // lane back.
			$wait = self::$silent ? array( 'later' => 'night', 'unsure' => true ) : array(); // lane slow: no answer is not the fault of Form Vault.
			return array( 'ok' => false, 'message' => 'Form Vault was switched off again, and the website is as before. ' . rtrim( $bad, '.' ) . '.' ) + $wait;
		}
		GuardNgin_Vault::keep( array( 'trial' => 0, 'seen' => 1 ) );
		if ( self::record() && 'form-vault' === dirname( $now['file'] ) ) {
			update_site_option( self::FILES, array( 'bad' => 0, 'done' => 1 ) + self::record() );
		}
		GuardNgin_Return_Work::back( 'vault' ); // lane back.
		return array( 'ok' => true, 'message' => 'Form Vault is on. It keeps a copy of every enquiry from now on. The home page' . array( ' was', ' and the page with the form were', ' and the 2 pages with forms were' )[ count( $forms['pages'] ) ] . ' looked at after it.', 'old' => array(), 'new' => array() );
	}

	/**
	 * Switch Form Vault off. Its enquiries stay in the database.
	 *
	 * @param string $file Folder/file.php.
	 * @return bool Is it off?
	 */
	private static function off( $file ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once __DIR__ . '/class-guardngin-plugin-list.php';
		GuardNgin_Plugin_List::change(
			static function () use ( $file ) {
				deactivate_plugins( $file );
			},
			true
		);
		GuardNgin_Vault::keep( array( 'trial' => 0 ) );
		GuardNgin_Vault_Link::$off = ! GuardNgin_Tools::active( $file );
		return GuardNgin_Vault_Link::$off;
	}

	/**
	 * Undo of the installation.
	 *
	 * @return array ok, message.
	 */
	public static function undo() {
		$now = self::find();
		$ok  = ( ! $now['on'] || self::off( $now['file'] ) ) && ! GuardNgin_Vault_Link::there();
		if ( $ok ) {
			GuardNgin_Return_Work::undone( 'vault' ); // lane back.
			return array( 'ok' => true, 'message' => 'Form Vault is off. The enquiries that it saved stay in the database.' );
		}
		return array( 'ok' => false, 'message' => $now['blind'] ? 'Form Vault is still on, and GuardNgin could not look for it. Switch it off under Plugins.' : 'Form Vault is still on. In a network it can be on for all websites: switch it off there.' );
	}

	/**
	 * Somebody switched a plugin off. When it was Form Vault, GuardNgin remembers that it was here. Whether it comes back: GuardNgin_Return.
	 *
	 * @param string $file Folder/file.php.
	 */
	public static function by_a_person( $file ) {
		if ( ! self::is_other( $file ) && ! GuardNgin_Events::is_own() ) {
			GuardNgin_Vault::keep( array( 'seen' => 1 ) );
		}
	}

	/**
	 * PHP died between "Form Vault is on" and the look at the pages, so nobody knows whether the website works with it.
	 * This runs while the plugins load, before the later code of Form Vault, so it also works when that one stops every page.
	 */
	public static function broken_off() {
		if ( GuardNgin_Vault::state( 'trial' ) > time() - self::TRIAL ) {
			return;
		}
		require_once __DIR__ . '/class-guardngin-plugin-list.php';
		$is = GuardNgin_Plugin_List::change(
			static function () {
				$on   = (array) get_option( 'active_plugins', array() );
				$left = array_values( array_filter( $on, array( __CLASS__, 'is_other' ) ) );
				if ( count( $left ) === count( $on ) ) {
					return false;
				}
				update_option( 'active_plugins', $left );
				return true;
			},
			true
		);
		if ( $is['r'] ) {
			GuardNgin_Vault_Link::$off = true;
			GuardNgin_Events::add( 'plugin', 'vault', 'todo', 'Form Vault was switched off again: its installation stopped half-way' );
		}
		GuardNgin_Vault::keep( array( 'trial' => 0 ) );
	}

	/**
	 * Download the newest release, prove that it is ours, and unpack it.
	 *
	 * @return string Empty = done, otherwise the reason.
	 */
	private static function put() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		self::$person = true;
		if ( ! wp_is_file_mod_allowed( 'guardngin_vault' ) ) {
			return 'This website forbids new plugins (DISALLOW_FILE_MODS in wp-config.php). Ask the hosting company to remove that line, or install Form Vault by hand.';
		}
		if ( ! wp_is_writable( WP_PLUGIN_DIR ) || 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			return 'WordPress may not write in the folder of the plugins. Ask the hosting company to correct the owner and rights of the files.';
		}
		$dir  = WP_PLUGIN_DIR . '/form-vault';
		$half = GuardNgin_Sight::there( $dir );
		$was  = self::record();
		if ( $half && ( ! $was || in_array( self::whose( '' ), array( 'mixed', 'other' ), true ) ) ) {
			return 'There is a folder form-vault from another plugin.';
		}
		self::$person = false;
		$zip          = static::download();
		if ( is_wp_error( $zip ) ) {
			return $zip->get_error_message();
		}
		$files = static::listed( $zip );
		if ( ! isset( $files['form-vault.php'] ) ) {
			wp_delete_file( $zip );
			return 'Form Vault was not installed: its zip cannot be read. Nothing changed on this website.';
		}
		$new = array( 'version' => self::$version, 'files' => $files, 'before' => $was ? $was['files'] + $was['before'] : array(), 'done' => 0, 'bad' => $was && ( $half || ! $was['done'] ) ? $was['bad'] : 1, 'time' => time() );
		update_site_option( self::FILES, $new ); // Before the work: a folder that is only half there is ours, too.
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin      = new Automatic_Upgrader_Skin();
		$installer = new Plugin_Upgrader( $skin );
		$r         = $installer->install( $zip, array( 'overwrite_package' => $half ) );
		wp_delete_file( $zip );
		if ( true !== $r || 'own' !== self::whose( '' ) ) {
			// WordPress often gives back nothing, and leaves the reason in its skin.
			$r = is_wp_error( $r ) || empty( $skin->result ) ? $r : $skin->result;
			return 'WordPress could not unpack Form Vault' . ( is_wp_error( $r ) ? ': ' . rtrim( GuardNgin_Text::short( wp_strip_all_tags( $r->get_error_message() ) ), '. ' ) : '. Often the disk is full' ) . '.';
		}
		update_site_option( self::FILES, array( 'before' => array(), 'done' => 1 ) + $new );
		return '';
	}

	/**
	 * What is in the zip.
	 *
	 * @param string $zip File.
	 * @return array Name in the folder form-vault => size. Empty = it cannot be read, or something is outside this folder.
	 */
	protected static function listed( $zip ) {
		$all = array();
		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true !== $z->open( $zip ) ) {
				return array();
			}
			for ( $i = 0; $i < $z->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				$one                 = $z->statIndex( $i );
				$all[ $one['name'] ] = (int) $one['size'];
			}
			$z->close();
		} else {
			// As WordPress does it on a server without that.
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$z = new PclZip( $zip );
			foreach ( (array) $z->listContent() as $one ) {
				if ( is_array( $one ) ) {
					$all[ $one['filename'] ] = (int) $one['size'];
				}
			}
		}
		$out = array();
		foreach ( $all as $name => $size ) {
			if ( 0 !== strpos( $name, 'form-vault/' ) || false !== strpos( $name, '..' ) ) {
				return array();
			}
			if ( '/' !== substr( $name, -1 ) ) {
				$out[ substr( $name, 11 ) ] = $size;
			}
		}
		return $out;
	}

	/**
	 * The newest release, only with our signature.
	 *
	 * @return string|WP_Error File.
	 */
	protected static function download() {
		$no = static function ( $why ) {
			return new WP_Error( 'guardngin_vault', 'Form Vault was not installed: ' . $why . '. Nothing changed on this website.' );
		};
		self::sweep();
		foreach ( array( 'filesize', 'hash_file' ) as $f ) {
			if ( ! function_exists( $f ) ) {
				self::$person = true;
				return $no( "the hosting company has switched off $f() in PHP, so GuardNgin cannot check the file" );
			}
		}
		// Not the usual name of WordPress: that has the address of the website in it.
		$args    = array( 'timeout' => 10, 'user-agent' => 'GuardNgin', 'limit_response_size' => 262144 );
		$r       = wp_safe_remote_get( self::LATEST, $args );
		$data    = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		$version = isset( $data['tag_name'] ) && is_string( $data['tag_name'] ) && preg_match( '~^v?(\d+(?:\.\d+){1,3})$~D', $data['tag_name'], $m ) ? $m[1] : '';
		if ( ! $version ) {
			return $no( 'GitHub gave no complete answer' );
		}
		if ( version_compare( $version, self::FIRST, '<' ) ) {
			return $no( 'the version there is too old' );
		}
		// lane 155. The signature says "ours", not "the newest".
		$newest = (string) get_site_option( self::NEWEST, '' );
		$had    = self::record();
		$newest = $had && version_compare( (string) $had['version'], $newest, '>' ) ? (string) $had['version'] : $newest;
		if ( version_compare( $version, $newest, '<' ) ) {
			self::$person = true; // Somebody can have changed it.
			return $no( "version $version there is older than version $newest, which this website has seen before" );
		}
		// The address is made here, not taken from the answer.
		$url = sprintf( self::ZIP, $version );
		$sig = wp_safe_remote_get( $url . '.sig', array( 'limit_response_size' => 1024 ) + $args );
		if ( is_wp_error( $sig ) || 200 !== (int) wp_remote_retrieve_response_code( $sig ) ) {
			return $no( 'its signature is missing' );
		}
		// Not download_url(): that takes any size. This goes to the disk piece by piece, and stops when it is too much.
		$zip  = wp_tempnam( 'form-vault.zip' );
		$r    = wp_safe_remote_get( $url, array( 'timeout' => 30, 'stream' => true, 'filename' => $zip, 'limit_response_size' => self::LARGEST + 1 ) + $args );
		$size = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? 0 : (int) @filesize( $zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$want = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_header( $r, 'content-length' );
		if ( ! $size || $size > self::LARGEST || $size < $want ) {
			wp_delete_file( $zip );
			return $no( max( $size, $want ) > self::LARGEST ? 'its zip is much too large' : 'the download did not work' );
		}
		if ( ! static::proven( self::message( $zip, $version ), wp_remote_retrieve_body( $sig ) ) ) {
			wp_delete_file( $zip );
			self::$person = true; // Somebody can have changed it.
			return $no( 'its signature is wrong' );
		}
		self::$version = $version;
		update_site_option( self::NEWEST, $version );
		return $zip;
	}

	/**
	 * When PHP is killed in the download, its file stays in the temporary folder. Only files with the name that download() gives, and
	 * only when they are older than a day: another website of this server can be in the middle of it.
	 */
	public static function sweep() {
		try {
			foreach ( new DirectoryIterator( get_temp_dir() ) as $f ) {
				if ( preg_match( '~^form-vault-[a-zA-Z0-9]{6}(-\d+)?\.tmp$~D', $f->getFilename() ) && ! $f->isLink() && $f->isFile() && $f->getMTime() < time() - DAY_IN_SECONDS ) {
					wp_delete_file( $f->getPathname() );
				}
			}
		} catch ( Exception $e ) {
			return; // PHP may not look there.
		}
	}

	/**
	 * What is signed. The same as in bin/sign-release.php of Form Vault. Another first line than for GuardNgin itself, so
	 * one can never pass for the other.
	 *
	 * @param string $file    Zip.
	 * @param string $version Version.
	 * @return string
	 */
	public static function message( $file, $version ) {
		return "form-vault release\n" . $version . "\n" . hash_file( 'sha256', $file );
	}

	/**
	 * Lane less-notices, for an update: is this zip the version that it says, from our own place and signed with our key? An older Form Vault, or one
	 * that is switched off, does not look at that itself.
	 *
	 * @param string $zip     File.
	 * @param string $file    Folder/file.php of the plugin: the older form for Divi has another name and its own package.
	 * @param string $version Version.
	 * @param string $package Address it came from.
	 * @return bool
	 */
	public static function is_ours( $zip, $file, $version, $package ) {
		if ( ! GuardNgin_Sight::can( 'hash_file' ) ) {
			return false; // The hosting company has switched it off: nothing can prove the file.
		}
		$slug = dirname( $file );
		$at   = substr( self::ZIP, 0, strpos( self::ZIP, 'form-vault/' ) );
		$v    = preg_quote( $version, '~' );
		if ( ! preg_match( '~^' . preg_quote( $at, '~' ) . '[\w.-]+/releases/download/v?' . $v . '/' . preg_quote( $slug, '~' ) . '-' . $v . '\.zip$~D', (string) $package ) ) {
			return false;
		}
		$url = $at . 'form-vault/releases/download/v' . $version . '/' . $slug . '-' . $version . '.zip.sig';
		$sig = wp_safe_remote_get( $url, array( 'timeout' => 15, 'limit_response_size' => 1024 ) );
		return 200 === (int) wp_remote_retrieve_response_code( $sig ) && static::proven( $slug . " release\n" . $version . "\n" . hash_file( 'sha256', $zip ), wp_remote_retrieve_body( $sig ) );
	}

	/**
	 * Signed with our key?
	 *
	 * @param string $text      Text.
	 * @param string $signature Signature.
	 * @return bool
	 */
	protected static function proven( $text, $signature ) {
		return GuardNgin_Updates::verified( $text, $signature );
	}
}
