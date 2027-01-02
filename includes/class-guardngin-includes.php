<?php
/**
 * No PHP file in wp-includes opens directly: WordPress loads them itself, and nobody else needs their addresses. The rule
 * is a file .htaccess in that folder, so the one of the public folder is not touched.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Includes
 */
class GuardNgin_Includes {

	/** Option: time and sum of the file, when the website was last asked and nothing opened. */
	const STATE = 'guardngin_includes';

	/** Days that an answer of the website counts, while the file is the same. */
	const DAYS = 6;

	/** A file that every page needs. Without it a website that refuses its own server would look closed. */
	const SCRIPT = 'js/jquery/jquery.min.js';

	/** The editor opens this one directly. */
	const EDITOR = 'js/tinymce/wp-tinymce.php';

	/**
	 * The file.
	 *
	 * @return string
	 */
	public static function file() {
		return ABSPATH . WPINC . '/.htaccess';
	}

	/**
	 * Its content. The editor needs wp-tinymce.php, and an old network needs ms-files.php for its pictures.
	 *
	 * @param bool|null $old Is it an old network? Null = look.
	 * @return string
	 */
	public static function text( $old = null ) {
		$old = null === $old ? is_multisite() && get_site_option( 'ms_files_rewriting' ) : $old;
		return implode(
			"\n",
			array(
				'# GuardNgin: PHP files in this folder do not open directly',
				'<FilesMatch "(?i)^(?!' . ( $old ? '(wp-tinymce|ms-files)' : 'wp-tinymce' ) . '\.php$).*\.(php[0-9]?|phtml|phar)$">',
				'<IfModule mod_authz_core.c>',
				'Require all denied',
				'</IfModule>',
				'<IfModule !mod_authz_core.c>',
				'Order allow,deny',
				'Deny from all',
				'</IfModule>',
				'</FilesMatch>',
				'',
			)
		);
	}

	/**
	 * Is the file there, with nothing in it but what GuardNgin writes?
	 *
	 * @return bool
	 */
	public static function is_ours() {
		return false === GuardNgin_Sight::ask( 'is_link', self::file() ) && in_array( GuardNgin_Htaccess::read( self::file() ), array( self::text( false ), self::text( true ) ), true );
	}

	/**
	 * Ask for a file in wp-includes.
	 *
	 * @param string $name Name.
	 * @return array Answer. say = is it empty?
	 */
	private static function ask( $name ) {
		return GuardNgin_Htaccess::page(
			set_url_scheme( includes_url( $name ), (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) ),
			static function ( $r ) {
				return '' === trim( $r['body'] );
			}
		);
	}

	/**
	 * Does a PHP file open? version.php only sets some values and says nothing, so an empty page is the sign.
	 *
	 * @return bool|null True = at least one way is open, false = both are closed, and the script opens. Null = it cannot be
	 *                   said.
	 */
	private static function opens() {
		$is = false;
		foreach ( array( 'version.php', 'version.php/x' ) as $name ) {
			$r = self::ask( $name );
			if ( 200 === $r['code'] && $r['say'] ) {
				return true;
			}
			$is = in_array( $r['code'], array( 401, 403, 404, 410 ), true ) ? $is : null;
		}
		return false === $is && 200 !== self::ask( self::SCRIPT )['code'] ? null : $is;
	}

	/**
	 * Is the last answer of the website still good?
	 *
	 * @return bool
	 */
	private static function is_known() {
		$known = get_option( self::STATE );
		return is_array( $known ) && isset( $known['sum'], $known['time'] ) && self::sum() === $known['sum'] && $known['time'] > time() - self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Sum of the file of now.
	 *
	 * @return string
	 */
	private static function sum() {
		return md5( (string) GuardNgin_Htaccess::read( self::file() ) );
	}

	/** Nothing opened. */
	private static function remember() {
		if ( ! GuardNgin_Site::readonly() ) {
			update_option( self::STATE, array( 'time' => time(), 'sum' => self::sum() ), false );
		}
	}

	/**
	 * The point.
	 *
	 * @return array Items.
	 */
	public static function points() {
		$t = 'GuardNgin_Tools';
		if ( is_multisite() && ! is_main_site() ) {
			return array(); // The main site takes care of it.
		}
		$known = self::is_known();
		$is    = $known ? false : self::opens();
		if ( false === $is ) {
			$known || self::remember();
			return array( $t::item( 'security-includes', 'ok', 'Nobody can open the PHP files of WordPress directly', self::is_ours() ? 'GuardNgin closed them with a file .htaccess in wp-includes.' : 'The server or a plugin closed them already.' ) );
		}
		if ( null === $is ) {
			return array( $t::item( 'security-includes', 'info', 'Can somebody open the PHP files of WordPress directly? It could not be tested', 'The website gave no clear answer to its own server. GuardNgin asks again next night.' ) + array( 'unknown' => 'try' ) );
		}
		$off = GuardNgin_Fix_Log::off( 'close-includes' );
		$why = GuardNgin_Htaccess::blocked( self::file() );
		if ( self::is_ours() ) {
			$why = 'GuardNgin has a rule against it in wp-includes, but the server does not follow it.';
		} elseif ( null !== GuardNgin_Htaccess::read( self::file() ) ) {
			$why = 'There is a file .htaccess of somebody else in wp-includes, and it does not close them. GuardNgin does not change it.';
		} elseif ( ! $why && $off && 'failed' === $off['why'] ) {
			$why = $off['message'];
		}
		if ( $why ) {
			return array( $t::item( 'security-includes', 'ask', 'PHP files of WordPress can be opened directly', $why . ' Ask the hosting company to refuse PHP files in the folder wp-includes, but not wp-includes/' . self::EDITOR . '.' ) );
		}
		return array( $t::item( 'security-includes', 'fix', 'PHP files of WordPress can be opened directly', 'Nobody needs that, and some of them show the name of folders on the server. GuardNgin closes them, and tests the website after that.', 'close-includes' ) );
	}

	/**
	 * Close them.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function close() {
		return GuardNgin_Htaccess::work(
			'close-includes',
			static function () {
				$was = GuardNgin_Steps::part( 'before', array( __CLASS__, 'before' ) );
				if ( is_array( $was ) ) {
					return $was;
				}
				$why = GuardNgin_Htaccess::change(
					self::file(),
					null,
					self::text(),
					static function () use ( $was ) {
						$code = self::ask( self::SCRIPT )['code'];
						if ( 200 !== $code ) {
							return $code >= 500 ? false : null;
						}
						if ( false !== self::opens() ) {
							return 'wait';
						}
						return self::ask( self::EDITOR )['code'] === $was ? true : null;
					}
				);
				if ( '' === $why ) {
					self::remember();
				}
				return self::say( $why );
			}
		);
	}

	/**
	 * Everything before the change.
	 *
	 * @return array|int Code of the file for the editor, or ok and message: then nothing is changed.
	 */
	public static function before() {
		$no = null === GuardNgin_Htaccess::read( self::file() ) ? GuardNgin_Htaccess::blocked( self::file() ) : 'There is a file .htaccess in wp-includes already.';
		if ( $no ) {
			return array( 'ok' => false, 'message' => $no . ' Nothing was changed.', 'later' => true );
		}
		$is = self::opens();
		if ( false === $is ) {
			self::remember();
			return array( 'ok' => true, 'message' => 'They are closed already. Nothing was changed.' );
		}
		$was  = self::ask( self::EDITOR )['code'];
		$slow = GuardNgin_Steps::too_slow();
		if ( $slow ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $slow, 'later' => 1 );
		}
		if ( null === $is || ! $was || 200 !== self::ask( self::SCRIPT )['code'] ) {
			return self::say( 'unsure' );
		}
		$try = GuardNgin_Htaccess::try_lines( explode( "\n", trim( self::text() ) ) );
		return true === $try ? $was : self::say( false === $try ? 'refused' : 'late' );
	}

	/**
	 * The result in words.
	 *
	 * @param string $why See GuardNgin_Htaccess::change(). refused = already in the folder for the trial.
	 * @return array ok, message, old, new.
	 */
	private static function say( $why ) {
		$all = array(
			'refused' => array( 'This server does not allow the rule. GuardNgin tried it in a folder of its own, and changed nothing in wp-includes.', 90 ),
			'deaf'    => array( 'The server does not follow a rule in wp-includes, so it was taken out again.', 90 ),
			'error'   => array( 'With the rule the files of the pages did not open any more, so it was taken out again at once.', 90 ),
			'left'    => array( 'The website was not as good as before, and the file .htaccess in wp-includes could not be put back. GuardNgin tries again.', 6 ),
			'write'   => array( 'WordPress may not write in the folder wp-includes.', 6 ),
			'busy'    => array( 'Another program changed the same folder at the same time. GuardNgin tries again later.', 6 ),
			'unsure'  => array( 'The website gave no clear answer to its own server, so nothing was changed. GuardNgin tries again later.', 6 ),
			'late'    => array( 'The server did not show in time that it reads a new file .htaccess, so nothing was changed. GuardNgin tries again tomorrow. When this text is still here after a week, ask the hosting company if the server follows the file .htaccess at all.', 1 ),
			'seldom'  => array( GuardNgin_Htaccess::SELDOM, 6 ),
		);
		return $why
			? array( 'ok' => false, 'message' => $all[ $why ][0], 'later' => $all[ $why ][1] ) + ( in_array( $why, array( 'unsure', 'late' ), true ) ? array( 'unsure' => true ) : array() )
			: array( 'ok' => true, 'message' => 'Nobody can open the PHP files of WordPress in wp-includes directly any more. Tested on the website.', 'old' => array(), 'new' => array() );
	}

	/**
	 * Take the file out again. Only when nothing else is in it.
	 *
	 * @return array ok, message.
	 */
	public static function open() {
		if ( ! self::is_ours() ) {
			return array( 'ok' => false, 'message' => 'The file of GuardNgin in wp-includes is not there any more, or somebody changed it. Nothing was changed.' );
		}
		delete_option( self::STATE );
		return GuardNgin_Htaccess::put( self::file(), null, GuardNgin_Htaccess::read( self::file() ) )
			? array( 'ok' => true, 'message' => 'The rule is out of wp-includes.' )
			: array( 'ok' => false, 'message' => 'WordPress may not delete the file .htaccess in wp-includes. Nothing was changed.' );
	}
}
