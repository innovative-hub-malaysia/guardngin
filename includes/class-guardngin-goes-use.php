<?php
/**
 * Does somebody still use a plugin or theme that could go? This class only looks.
 *
 * A plugin that is switched off runs nothing. But its files can still be in use: a page shows a picture out of its folder, the server
 * loads a file of it before every page, the theme reads a part of it. And a plugin that is on can have a short code, a block or a
 * widget on a page. Only what is found to be unused goes, and what could not be read is never "unused".
 *
 * The search itself is the one of GuardNgin_Clean_Proof. This class says what it has to look for.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Goes_Use
 */
class GuardNgin_Goes_Use {

	/** Settings that only write down the names of plugins and files. They use nothing. */
	const LISTS = '~^(?:active_plugins|recently_activated|uninstall_plugins|auto_update_plugins|auto_update_themes|auto_plugin_theme_update_emails|cron|rewrite_rules|recovery_mode_\w+|wp_rocket_\w+|rocket_\w+|updraft\w*|aio_?w\w+|aios\w*|itsec\w*|wf\w+|wordfence\w*|theme_switched|_?fs_\w+)$~i';

	/** Files that come later than the plugin itself and say nothing: texts about it, and translations. */
	const TEXTS = '~(?:^|/)(?:readme|changelog|license|licence)[\w.-]*$|\.(?:po|pot|mo|l10n\.php)$|(?:^|/)index\.(?:php|html?)$~i';

	/** Short codes of the plugins in GuardNgin_Goes::UNNEEDED. Some plugins tell WordPress about them only on the pages for visitors. */
	const SHOWS = array( 'wp-sitemap-page' => array( '[wp_sitemap_page' ) );

	/** Pictures and the like, which a file manager makes by itself in its own folder. */
	const SMALL = '~\.(?:png|jpe?g|gif|webp|svg|ico|tmb|tmp)$|(?:^|/)\.(?:tmb|tmp|trash|quarantine|gitignore|htaccess)(?:/|$)~i';

	/** join holes: the log that PHP itself writes into the folder in which it runs. */
	const LOGS = array( 'error_log', 'php_errorlog', 'debug.log' );

	// ---------------------------------------------------------------- The folder.

	/**
	 * Why can this folder not go? Because it cannot be copied, or because somebody wrote into it after the plugin came: that can be a
	 * file of a visitor, or the proof of a break-in. A new version writes all files at once, so a day of room is enough.
	 *
	 * @param array $u Unit, see GuardNgin_Goes::units().
	 * @return string Empty = it can. Written so that it fits behind "because".
	 */
	public static function folder( $u ) {
		$late = array();
		foreach ( GuardNgin_Goes::paths( $u ) as $n => $path ) {
			// Else the plugin would be switched off, and then it could not go.
			if ( ! wp_is_writable( dirname( $path ) ) || ! wp_is_writable( $path ) ) {
				return 'the server does not let GuardNgin move the folder ' . GuardNgin_Tools::short( $path );
			}
			$all = GuardNgin_Clean_Files::paths( $path );
			if ( is_string( $all ) ) {
				$log = self::large_log( $path );
				return 'GuardNgin cannot copy it: ' . ( '' === $log ? $all : $log );
			}
			$opened = self::opened( $path, $all );
			if ( '' !== $opened ) {
				return $opened;
			}
			$from = 0;
			foreach ( 'theme' === $u['kind'] ? array( $u['dirs'][ $n ] . '/style.css' ) : $u['files'] as $main ) {
				$file = dirname( $path ) . '/' . $main;
				$from = 0 === strpos( $main . '/', $u['dirs'][ $n ] . '/' ) && is_file( $file ) ? max( $from, (int) filemtime( $file ) ) : $from;
			}
			foreach ( $from ? $all : array() as $name => $is_dir ) {
				$name = (string) $name;
				if ( $is_dir || '' === $name || preg_match( self::TEXTS, $name ) || ( 'manager' === $u['what'] && preg_match( self::SMALL, $name ) ) ) {
					continue;
				}
				if ( filemtime( $path . '/' . $name ) > $from + DAY_IN_SECONDS && ! self::is_log( $path . '/' . $name ) ) {
					$late[] = $name;
				}
			}
		}
		return $late ? 'somebody wrote into its folder later, and nobody knows what that is: ' . GuardNgin_Tools::join( $late, 3 ) : '';
	}

	/**
	 * join 1517: is it the log of PHP that makes this folder too large for a copy? Then the point says so: without the log it can go.
	 *
	 * @param string $path Folder.
	 * @return string Empty = no.
	 */
	private static function large_log( $path ) {
		foreach ( array( '', '/*' ) as $in ) {
			foreach ( self::LOGS as $name ) {
				foreach ( GuardNgin_Sight::glob( $path . $in . '/' . $name ) as $file ) {
					$size = is_link( $file ) ? 0 : (int) GuardNgin_Sight::ask( 'filesize', $file );
					if ( $size > GuardNgin_Clean_Files::SIZE ) {
						return 'the log ' . GuardNgin_Tools::short( $file ) . ' is too large for that, ' . GuardNgin_Tools::mb( $size );
					}
				}
			}
		}
		return '';
	}

	/**
	 * join holes: is this only the log of PHP? It goes into the copy with the folder. With code of PHP in it, it can be something else that
	 * has this name, so it counts like every other file.
	 *
	 * @param string $file Path. No link: GuardNgin_Clean_Files::paths() has looked.
	 * @return bool
	 */
	private static function is_log( $file ) {
		if ( ! in_array( basename( $file ), self::LOGS, true ) ) {
			return false;
		}
		$size = GuardNgin_Sight::ask( 'filesize', $file );
		$end  = '';
		if ( ! is_int( $size ) || $size > GuardNgin_Clean_Files::SIZE ) {
			return false; // Too large for a copy, so nobody has to read it.
		}
		for ( $at = 0; $at < $size; $at += MB_IN_BYTES ) { // In parts, because it can be larger than the memory of PHP.
			$part = GuardNgin_Sight::ask( 'file_get_contents', $file, false, null, $at, MB_IN_BYTES );
			if ( ! is_string( $part ) || false !== strpos( $end . $part, '<?' ) ) {
				return false;
			}
			$end = substr( $part, -1 );
		}
		return true;
	}

	/**
	 * Is there a settings file of PHP in this folder that opens what the hosting company has closed? It can be the proof of a break-in, so the
	 * folder stays, see GuardNgin_Clean_Proof::BESIDE.
	 *
	 * @param string $path Folder.
	 * @param array  $all  Name => is it a folder, see GuardNgin_Clean_Files::paths().
	 * @return string Empty = no. Written so that it fits behind "because".
	 */
	public static function opened( $path, $all ) {
		foreach ( $all as $name => $is_dir ) {
			if ( $is_dir || ! in_array( strtolower( basename( (string) $name ) ), array( 'php.ini', '.user.ini' ), true ) ) {
				continue;
			}
			$class = GuardNgin_Runner::load( 'security' );
			$file  = $path . '/' . $name;
			if ( ! GuardNgin_Sight::readable( $file ) || $class::opens( GuardNgin_Sight::text( $file, 200000 ) ) ) {
				return 'the file ' . GuardNgin_Tools::short( $file ) . ' can be a sign of a break-in, and it has to stay until somebody has looked at it';
			}
		}
		return '';
	}

	/**
	 * What a plugin that is on has written into the files of the website. Without the plugin nobody would take that out again.
	 *
	 * @param string $dir Folder of the plugin.
	 * @return string Empty = nothing. Written so that it fits behind "because".
	 */
	public static function marks( $dir ) {
		$look = array(
			'http-headers' => array( '~HttpHeaders~i', array( ABSPATH . '.htaccess', ABSPATH . '.user.ini' ), 'its rules are in the file %s. Switch them off in its settings first' ),
			'wp-optimize'  => array( '~WP[-_ ]?Optimize|\bwpo_~i', array( ABSPATH . '.htaccess', WP_CONTENT_DIR . '/advanced-cache.php', WP_CONTENT_DIR . '/object-cache.php' ), 'its cache or its rules are at work in the file %s. Switch them off in its settings first' ),
		);
		foreach ( isset( $look[ $dir ] ) ? $look[ $dir ][1] : array() as $file ) {
			if ( ! GuardNgin_Sight::is_file( $file ) ) {
				continue;
			}
			if ( ! GuardNgin_Sight::readable( $file ) ) {
				return 'GuardNgin could not read the file ' . GuardNgin_Tools::short( $file );
			}
			if ( preg_match( $look[ $dir ][0], (string) GuardNgin_Sight::text( $file ) ) ) {
				return sprintf( $look[ $dir ][2], GuardNgin_Tools::short( $file ) );
			}
		}
		// The long search comes on the last day. What everybody can see on a page is said from the first day on, and not "nobody needs it".
		global $wpdb;
		if ( GuardNgin_Goes_Page::DIR === $dir ) {
			return GuardNgin_Goes_Page::why(); // lane sitemap-page: a page that shows nothing else goes with it.
		}
		foreach ( isset( self::SHOWS[ $dir ] ) ? self::SHOWS[ $dir ] : array() as $mark ) {
			$title = $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM $wpdb->posts WHERE post_status IN ( 'publish', 'private', 'draft', 'pending', 'future' ) AND post_type <> 'revision' AND post_content LIKE %s ORDER BY ID LIMIT 1", '%' . $wpdb->esc_like( $mark ) . '%' ) );
			if ( null !== $title ) {
				return 'the page "' . GuardNgin_Text::short( '' === (string) $title ? 'without a title' : (string) $title ) . '" shows something of it';
			}
		}
		return '';
	}

	// ---------------------------------------------------------------- What the search looks for.

	/**
	 * Who would miss this folder?
	 *
	 * Every path that ends at this folder or goes into it counts, also when the file behind it is named somewhere else in the code. A name
	 * alone does not: in a list of recommended plugins, in is_plugin_active(), in a text. Most themes name plugins like that, and nothing
	 * could ever go. Other plugins name a folder often only to know whether it is there, so there the path has to begin at the folder of all
	 * plugins. The theme is made for this website, so there a path behind a variable counts too. And in the files that the server or
	 * WordPress loads before everything else also the name alone counts, when the same file knows the folder of all plugins.
	 * GuardNgin_Clean_Proof leaves comments out.
	 *
	 * @param array $whole kind, what, dirs, files, on: the unit, as the job has it.
	 * @return array signs (one of them must be in the text), plugin, theme, any (rules; a list of two is for files in which the
	 *               first one is found too), shown (rules for styles and scripts), paths (for the database), marks (short codes and
	 *               blocks), names (for the settings; with = the whole value), used (what is known already), dark (what could not be looked
	 *               at, or empty).
	 */
	public static function find( $whole ) {
		$out   = array( 'signs' => array(), 'plugin' => array(), 'theme' => array(), 'any' => array(), 'shown' => array(), 'paths' => array(), 'marks' => array(), 'names' => array(), 'used' => array(), 'dark' => '' );
		$theme = 'theme' === $whole['kind'];
		$root  = $theme ? 'themes' : 'plugins';
		$from  = $theme ? 'get_theme_root(?:_uri)?|get_theme_file_\w+|WP_CONTENT_DIR|WP_CONTENT_URL|content_url' : 'WP_PLUGIN_DIR|WP_PLUGIN_URL|plugins_url|plugin_dir_path|plugin_dir_url|WP_CONTENT_DIR|WP_CONTENT_URL|content_url';
		foreach ( $whole['dirs'] as $dir ) {
			$q    = preg_quote( $dir, '~' );
			$file = ! $theme && in_array( $dir, $whole['files'], true ); // A plugin that is one file.
			$end  = $file ? '(?![\w.-])' : '\\\\*/';
			$main = array();
			foreach ( $whole['files'] as $one ) {
				if ( 0 === strpos( $one, $dir . '/' ) ) {
					$main[] = preg_quote( substr( $one, strlen( $dir ) + 1 ), '~' );
				}
			}
			// In the files that are loaded before everything else a list of plugins to load can have only 'folder/main.php'.
			foreach ( $file ? array( $q ) : $main as $one ) {
				$out['any'][] = '~[\'"/]' . ( $file ? '' : $q . '\\\\*/' ) . $one . '[\'"]~i';
			}
			// 'folder/main.php' is how everybody asks whether a plugin is on.
			$not             = $main ? '(?!(?:' . implode( '|', $main ) . ')[\'"])' : '';
			// lane deletions-safe: the folder itself counts too: '/my-helper' at the end of a text, or 'my-helper' with something behind it.
			$to              = $file ? $end : '(?:\\\\*/|[\'"])';
			$load            = '~\b(?:include|require)(?:_once)?\b[^;]{0,200}(?:[/\'"]' . $q . $end . ( $file ? '' : '|/' . $q . '[\'"]|[\'"]' . $q . '[\'"]\s*\.' ) . ')~i';
			$path            = '~(?<![\w-])' . $root . '\\\\*/' . $q . $to . $not . '~i';
			$at              = '~\b(?:' . $from . ')\b[^;]{0,120}[/\'"]' . $q . $to . $not . '~i';
			$knows           = '~\b(?:' . $from . ')\b~i';
			$out['signs'][]  = $dir;
			$out['shown'][]  = '~(?<![\w-])' . $root . '\\\\*/' . $q . $end . '~i';
			$out['plugin'][] = $load;
			$out['plugin'][] = $path;
			$out['plugin'][] = $at;
			$out['theme'][]  = $load;
			$out['theme'][]  = $path;
			$out['theme'][]  = $at;
			$out['any'][]    = $load;
			$out['any'][]    = '~(?<![\w-])' . $root . '\\\\*/' . $q . $to . '~i';
			$out['any'][]    = '~\b(?:' . $from . ')\b[^;]{0,120}[/\'"]' . $q . $to . '~i';
			$out['any'][]    = array( $knows, '~[\'"]/?' . $q . '/?[\'"]~i' );
			if ( $main ) {
				// $file = WP_PLUGIN_DIR . '/my-helper/my-helper.php'; if ( file_exists( $file ) ) { include $file; }
				$out['plugin'][] = '~(?|(\$\w+)\s*=|\bdefine\s*\(\s*[\'"](\w+)[\'"]\s*,|\bconst\s+(\w+)\s*=)[^;]{0,200}[/\'"]' . $q . '\\\\*/(?:' . implode( '|', $main ) . ')[\'"][\s\S]{0,5000}?\b(?:include|require)(?:_once)?\b[^;]{0,200}(?<![\w$])\1\b~i';
				$out['theme'][]  = end( $out['plugin'] );
			}
			foreach ( array( 'theme', 'any' ) as $part ) {
				// $all = WP_PLUGIN_DIR; $file = $all . '/my-helper/inc/lib.php'; or "$all/my-helper/inc/lib.php"
				$out[ $part ][] = array( $knows, '~(?:(?:\$[\w>\[\]\'"-]+|\b[A-Z][A-Z0-9_]+|\))\s*\.\s*[\'"]/?|(?:\$\w+|\})/)' . $q . $to . $not . '~' );
				// $name = 'my-helper'; or define( 'NAME', 'my-helper' ); and later a path with $name or NAME in it.
				$out[ $part ][] = '~(?|(\$\w+)\s*=|\bdefine\s*\(\s*[\'"](\w+)[\'"]\s*,|\bconst\s+(\w+)\s*=)\s*[\'"]/?' . $q . '/?[\'"][\s\S]{0,5000}?\b(?:' . $from . ')\b[^;]{0,120}(?<![\w$])\1\b~i';
			}
			$out['paths'][]  = $root . '/' . $dir . ( $file ? '' : '/' );
			$out['paths'][]  = $root . '\\/' . $dir . ( $file ? '' : '\\/' );
			if ( $theme ) {
				// A plugin that changes the theme for some visitors has its name in a setting.
				$out['names'][]  = '=' . $dir;
				$out['names'][]  = '"' . $dir . '"';
				$out['plugin'][] = '~\bswitch_theme\s*\(\s*[\'"]' . $q . '[\'"]~i';
				$out['any'][]    = '~\b(?:switch_theme\s*\(\s*|WP_DEFAULT_THEME[\'"]\s*,\s*)[\'"]' . $q . '[\'"]~i';
			}
		}
		if ( ! $theme && ! empty( $whole['on'] ) ) {
			$live         = self::live( $whole );
			$out['marks'] = array_merge( $live['marks'], GuardNgin_Clean_List::one( $whole['slug'] )['shows'] );
			foreach ( $whole['dirs'] as $dir ) {
				$out['marks'] = array_merge( $out['marks'], isset( self::SHOWS[ $dir ] ) ? self::SHOWS[ $dir ] : array() );
			}
			$out['used']  = $live['used'];
			$out['dark']  = $live['dark'];
		}
		return $out;
	}

	/**
	 * Short codes, blocks and widgets of a plugin that is switched on. It has to be loaded in this request: else nobody knows them.
	 *
	 * @param array $whole See find().
	 * @return array marks, used, dark.
	 */
	private static function live( $whole ) {
		$out    = array( 'marks' => array(), 'used' => array(), 'dark' => '' );
		$loaded = array_map( 'wp_normalize_path', get_included_files() );
		$paths  = array();
		foreach ( GuardNgin_Goes::paths( $whole ) as $path ) {
			$paths[] = trailingslashit( wp_normalize_path( $path ) );
			$real    = GuardNgin_Sight::ask( 'realpath', $path );
			$paths[] = $real ? trailingslashit( wp_normalize_path( $real ) ) : end( $paths );
		}
		$mine = static function ( $file ) use ( $paths ) {
			foreach ( $paths as $path ) {
				if ( '' !== (string) $file && 0 === strpos( wp_normalize_path( $file ), $path ) ) {
					return true;
				}
			}
			return false;
		};
		foreach ( $whole['files'] as $file ) {
			$full = wp_normalize_path( WP_PLUGIN_DIR . '/' . $file );
			$real = GuardNgin_Sight::ask( 'realpath', $full );
			if ( GuardNgin_Tools::active( $file ) && ! array_intersect( array( $full, $real ? wp_normalize_path( $real ) : $full ), $loaded ) ) {
				$out['dark'] = 'what the plugin itself shows on the pages';
			}
		}
		foreach ( isset( $GLOBALS['shortcode_tags'] ) ? (array) $GLOBALS['shortcode_tags'] : array() as $tag => $call ) {
			if ( $mine( self::file_of( $call ) ) ) {
				$out['marks'][] = '[' . $tag;
			}
		}
		foreach ( class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance()->get_all_registered() : array() as $name => $type ) {
			$is = ! empty( $type->render_callback ) && $mine( self::file_of( $type->render_callback ) );
			foreach ( array( 'editor_script_handles', 'script_handles', 'view_script_handles', 'style_handles', 'editor_style_handles' ) as $part ) {
				foreach ( ! $is && isset( $type->$part ) ? (array) $type->$part : array() as $handle ) {
					$is = $is || self::from( $handle, $whole['dirs'] );
				}
			}
			if ( $is ) {
				$out['marks'][] = 'wp:' . preg_replace( '~^core/~', '', $name );
			}
		}
		$all = isset( $GLOBALS['wp_widget_factory']->widgets ) ? (array) $GLOBALS['wp_widget_factory']->widgets : array();
		foreach ( $all as $widget ) {
			if ( is_object( $widget ) && $mine( self::file_of( array( $widget, 'widget' ) ) ) && is_active_widget( false, false, $widget->id_base ) ) {
				$out['used'][] = 'the widget "' . GuardNgin_Text::short( wp_strip_all_tags( (string) $widget->name ) ) . '"';
			}
		}
		return $out;
	}

	/**
	 * In which file is a function?
	 *
	 * @param mixed $call What WordPress calls.
	 * @return string Empty = nobody knows, or PHP itself has it.
	 */
	private static function file_of( $call ) {
		if ( is_string( $call ) && false !== strpos( $call, '::' ) ) {
			$call = explode( '::', $call, 2 );
		}
		try {
			if ( is_array( $call ) && isset( $call[0], $call[1] ) ) {
				$r = method_exists( $call[0], $call[1] ) ? new ReflectionMethod( $call[0], $call[1] ) : new ReflectionClass( $call[0] );
			} else {
				$r = is_object( $call ) && ! $call instanceof Closure ? new ReflectionClass( $call ) : new ReflectionFunction( $call );
			}
			return (string) $r->getFileName();
		} catch ( Throwable $e ) {
			return '';
		}
	}

	/**
	 * Does a script or a style of WordPress lie in one of these folders?
	 *
	 * @param string   $handle Its name.
	 * @param string[] $dirs   Folders of plugins.
	 * @return bool
	 */
	private static function from( $handle, $dirs ) {
		foreach ( array( wp_scripts(), wp_styles() ) as $list ) {
			$src = isset( $list->registered[ $handle ]->src ) ? (string) $list->registered[ $handle ]->src : '';
			foreach ( $dirs as $dir ) {
				if ( false !== strpos( $src, '/plugins/' . $dir . '/' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Folders that the search leaves out: what goes, and what runs nothing. A plugin that is off and a theme that nobody uses may name
	 * each other.
	 *
	 * @param string[] $own Paths of what goes.
	 * @return string[]
	 */
	public static function skip( $own ) {
		$units = GuardNgin_Goes::units();
		foreach ( null === $units ? array() : $units as $u ) {
			$own = $u['on'] ? $own : array_merge( $own, GuardNgin_Goes::paths( $u ) );
		}
		return array_values( array_unique( $own ) );
	}

	/**
	 * What is switched on now. When that changes, the search has to begin again.
	 *
	 * @param string[] $without Main files of the plugin that goes: GuardNgin itself switches it off.
	 * @return string
	 */
	public static function world( $without ) {
		$on = array_values( array_diff( (array) get_option( 'active_plugins', array() ), $without ) );
		sort( $on );
		return md5( wp_json_encode( array( $on, get_option( 'stylesheet' ), get_option( 'template' ) ) ) );
	}

	/**
	 * Folders with files of people, which a file manager made. GuardNgin never touches them, and names them.
	 *
	 * @param array $p Entry of GuardNgin_Clean_List.
	 * @return string[]
	 */
	public static function people( $p ) {
		$out = array();
		foreach ( isset( $p['private'] ) ? $p['private'] : array() as $path ) {
			if ( GuardNgin_Sight::is_dir( WP_CONTENT_DIR . '/' . $path ) ) {
				$out[] = 'folder wp-content/' . $path . ' (files of people can be in it)';
			}
		}
		foreach ( isset( $p['outside'] ) ? $p['outside'] : array() as $name ) {
			if ( GuardNgin_Sight::is_dir( dirname( untrailingslashit( ABSPATH ) ) . '/' . $name ) ) {
				$out[] = 'folder ' . $name . ' beside the folder of WordPress (old backups of this plugin)';
			}
		}
		return $out;
	}

	// ---------------------------------------------------------------- The test.

	/**
	 * Pages that are opened before and after: home, one with a form, the shop or the catalog, one more, and the login. The website has to
	 * give a good answer for all of them but the login, which can be at another address.
	 *
	 * @return array List of url, ok, must.
	 */
	public static function pages() {
		global $wpdb;
		$all  = GuardNgin_Tools::sample_pages();
		$form = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type = 'page' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 1", '%contact-form-7%', '%et_pb_contact_form%', '%wpforms%', '%gravityform%', '%fluentform%' ) );
		$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$list = array(
			$all['home'],
			$form ? get_permalink( $form ) : '',
			$shop > 0 ? get_permalink( $shop ) : '',
			isset( $all['product'] ) ? $all['product'] : '',
		);
		$rest = array_diff( array_values( $all ), $list );
		$list = array_slice( array_values( array_unique( array_filter( array_merge( $list, $rest ), 'is_string' ) ) ), 0, 5 );
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$out  = array();
		foreach ( array_filter( $list ) as $url ) {
			if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $host ) {
				$out[] = array( 'url' => $url, 'ok' => false, 'must' => true );
			}
		}
		$out[] = array( 'url' => wp_login_url(), 'ok' => false );
		return $out;
	}
}
