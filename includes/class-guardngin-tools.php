<?php
/**
 * Small helpers for the checks. Everything here only reads.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';
// In the request that updates GuardNgin the main file of the version before is in memory, and that one does not know this class.
require_once __DIR__ . '/class-guardngin-sight.php';
require_once __DIR__ . '/class-guardngin-pace.php'; // lane slow: the same.

/**
 * Class GuardNgin_Tools
 */
class GuardNgin_Tools {

	/**
	 * So much of robots.txt and of one file of the sitemap is loaded. WordPress and the SEO plugins make files of 1,000 or
	 * 2,000 addresses, far below.
	 */
	const ROBOTS  = 512 * KB_IN_BYTES;
	const SITEMAP = 5 * MB_IN_BYTES;

	/**
	 * Points that nobody can solve inside WordPress: status => id => where.
	 *
	 * hosting = hosting panel, files outside the media library, PHP settings, database tables. dns = records of the domain.
	 * A point that is not here can be solved in wp-admin, or asks nothing.
	 */
	const WHERE = array(
		'ask'  => array(
			'php-version'            => 'hosting',
			'php-values'             => 'hosting',
			'php-memory'             => 'hosting', // lane memory
			'php-display-errors'     => 'hosting',
			'php-log-errors'         => 'hosting',
			'php-modules'            => 'hosting',
			'php-xdebug'             => 'hosting',
			'php-prepend'            => 'hosting',
			'php-prepend-missing'    => 'hosting',
			'updates-need-php'       => 'hosting',
			'security-hidden-admin'  => 'hosting',
			'security-file-mods'     => 'hosting',
			'security-debug'         => 'hosting',
			'security-mu-plugins'    => 'hosting',
			'security-php-opened'    => 'hosting', // lane 155
			'files-uploads-opened'   => 'hosting', // lane 155
			'security-dropins'       => 'hosting',
			'security-ssl'           => 'hosting',
			'security-headers'       => 'hosting',
			'security-php-version'   => 'hosting',
			'security-hsts'          => 'hosting',
			'security-https-redirect' => 'hosting',
			'security-htaccess'      => 'hosting',
			'security-includes'      => 'hosting',
			'security-odd-options'   => 'hosting',
			'security-config-copy'   => 'hosting',
			'security-config-mode'   => 'hosting',
			'hacked-no-keys'         => 'hosting',
			'files-core-cut'         => 'hosting',
			'files-core-extra'       => 'hosting',
			'files-plugin-folders'   => 'hosting',
			'files-uploads-php'      => 'hosting',
			'files-uploads-rule'     => 'hosting',
			'files-cache-rule'       => 'hosting',
			'files-cache-php'        => 'hosting',
			'files-htaccess'         => 'hosting',
			'files-open-copies'      => 'hosting',
			'files-owner'            => 'hosting',
			'files-rights'           => 'hosting',
			'speed-compressed'       => 'hosting',
			'speed-autoload'         => 'hosting',
			'pictures-new'           => 'hosting',
			'pictures-rule'          => 'hosting',
			'pictures-cdn'           => 'hosting',
			'pictures-late'          => 'hosting',
			'pictures-space'         => 'hosting',
			'house-leftovers'        => 'hosting',
			'house-bk-pictures'      => 'hosting',
			'house-visitor-files'    => 'hosting',
			'house-files-false'      => 'hosting',
			'house-files-open'       => 'hosting',
			'house-temp-backup'      => 'hosting',
			'house-home'             => 'hosting',
			'house-client-tables'    => 'hosting',
			'house-old-tables'       => 'hosting',
			'errors-debug-log'       => 'hosting',
			'errors-timer'           => 'hosting',
			'email-mx-changed'       => 'dns',
			'email-spf'              => 'dns',
			'email-dkim'             => 'dns',
			'email-dmarc'            => 'dns',
		),
		'info' => array(
			'php-zlib'               => 'hosting',
			'files-public-other'     => 'hosting',
			'pictures-resmushit'     => 'hosting',
			'pictures-not-sent'      => 'hosting',
			'email-dns'              => 'hosting',
		),
	);

	/**
	 * Who can solve a point that is not in WHERE: who => ids. A * at the end stands for any rest of the name.
	 *
	 * you = a person in wp-admin, with a button or a few clicks. team = we, the hosting company, who manages the domain, or a
	 * developer. client = only the owner of the website can say it. A point that is not here is for "you": so a new one can never
	 * get quiet by mistake. A check can say it itself with "who" in its item, when it depends on what it found.
	 */
	const WHO = array(
		'team'   => array(
			'updates-core', 'updates-themes', 'updates-itself', 'updates-unknown', 'updates-old', 'updates-old-unasked', 'updates-closed-*', 'updates-holes-unasked', 'updates-need-wordpress', 'updates-inactive', 'updates-not-needed', 'updates-extra-themes',
			'security-user-admin', 'security-subscribers', 'security-default-role', 'security-updraftcentral', 'security-file-edit', 'security-aios-on', 'security-aios-firewall', 'security-https-address', 'security-odd-content',
			'hacked-changed', 'hacked-spam', 'hacked-scripts', 'hacked-timers', 'hacked-google', 'hacked-sitemap',
			'files-core-changed', 'files-core-missing', 'files-plugins', 'files-parents',
			'cache-works', 'cache-divi', 'cache-rocket-real',
			'speed-rocket', 'speed-divi', 'speed-used-css', 'speed-answer',
			'content-media', 'content-http', 'content-404', 'content-sitemap',
			'errors-php', 'errors-php-now', 'errors-timer-lost',
			'house-rows', 'house-db-size', 'house-files-log', 'house-files-backup',
			'maillog-login', 'maillog-nobody', 'vault-old',
			// 1.6.0. Most of them say it in their item too. Those of UpdraftPlus are not here: a backup is never a quiet line.
			'security-ad-links', 'standard-aios-list', 'standard-firewall-list', 'standard-login-list', 'standard-rocket-list', 'standard-aios-lock', 'standard-aios-unlock', 'standard-aios-apps', 'standard-login-anyway', 'standard-firewall-files', 'standard-rocket-css', 'standard-rocket-js', 'standard-rocket-look',
			'law-number', 'law-company', 'law-policy', 'law-policy-language', 'law-policy-name', 'law-policy-parts', 'law-forms', 'law-tracking', 'law-shop', 'law-shop-language',
			'redirect-two', // lane redirect.
			'standard-aios-waiting', 'standard-aios-ended', // lane score.
			'security-other', // lane security-switch.
			'backup-account', // lane backup. Too little space is for a person here: only there somebody can ask for more.
			'content-404-page', 'redirect-suggest', 'redirect-many', // lane missing
			'pictures-timer', // lane pictures-late
			'updates-goes-*', // lane 156
			'security-php-look', // lane 155
			'email-sender', // lane sender
			'speed-rocket-combine', 'speed-rocket-sizes', // lane rocket-own
		),
		'client' => array( 'settings-waiting-comments', 'settings-admin-email-waiting' ),
	);

	/**
	 * Lane less-notices: points that only our team can solve, and that tell a client nothing. They never stand on the screen. The command line, the
	 * report and the facts for the team have them as before. Never in this list: a sign of a break-in, a lost enquiry, something that a visitor sees.
	 */
	const OURS = array( 'standard-aios-lock', 'updates-vault', 'updates-need-wordpress', 'pictures-timer', 'house-rows', 'house-db-size', 'cache-divi', 'security-ad-links' /* The firewall keeps no address, so it can be a robot as well as a visitor, and only who makes the advertisements can change their links. */ );

	/**
	 * Is this point only for our team? Not when it has a button, when something could not be looked at, or when GuardNgin is at work.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	public static function team_only( $i ) {
		return in_array( $i['id'], self::OURS, true ) && in_array( $i['status'], array( 'ask', 'info' ), true ) && ! $i['fix'] && empty( $i['fixes'] ) && empty( $i['update'] ) && ! isset( $i['unknown'] ) && empty( $i['at_work'] );
	}

	/**
	 * Points of WHERE that are "To do" all the same: an enquiry, an order, money or the backup can get lost while nobody reads
	 * them. The hosting company or who manages the domain solves them, and somebody here must ask them.
	 */
	const LOUD = array( 'php-memory' /* lane memory */, 'php-prepend-missing', 'security-htaccess', 'files-htaccess', 'pictures-space', 'errors-timer', 'email-mx-changed', 'email-spf' );

	/**
	 * One line of a result.
	 *
	 * @param string $id     Fixed name of the point, for history and "ignore".
	 * @param string $status ok, fix, ask, info or tip.
	 * @param string $title  What was checked. It can be sent by email: no user names, no paths, no personal data.
	 * @param string $detail What was found and what to do.
	 * @param string $fix    Name of a fix, when there is one.
	 * @return array
	 */
	public static function item( $id, $status, $title, $detail = '', $fix = '' ) {
		return compact( 'id', 'status', 'title', 'detail', 'fix' );
	}

	/**
	 * A finished module, with "where" (hosting or dns) on the points that nobody can solve inside WordPress, and "who" on every
	 * point that asks for something. Added when it is read and not saved, so it is right for results of an older version too. A
	 * point with a fix never has "where".
	 *
	 * @param array $result Result of a module.
	 * @return array
	 */
	public static function place( $result ) {
		foreach ( isset( $result['items'] ) ? $result['items'] : array() as $n => $i ) {
			if ( ! $i['fix'] && isset( self::WHERE[ $i['status'] ][ $i['id'] ] ) ) {
				$i['where'] = self::WHERE[ $i['status'] ][ $i['id'] ];
			}
			$who = self::who( $i );
			$i   = array_diff_key( $i, array( 'who' => 1 ) ) + ( $who ? array( 'who' => $who ) : array() );

			$result['items'][ $n ] = $i;
		}
		return $result;
	}

	/**
	 * Who can solve this point?
	 *
	 * @param array $i Item, with its "where".
	 * @return string you, team or client. Empty = it asks nobody for anything.
	 */
	public static function who( $i ) {
		if ( 'ok' === $i['status'] ) {
			return '';
		}
		if ( isset( $i['who'] ) && in_array( $i['who'], array( 'you', 'team', 'client' ), true ) ) {
			return $i['who'];
		}
		if ( 'tip' === $i['status'] ) {
			return 'client'; // It changes what a visitor sees.
		}
		if ( $i['fix'] ) {
			return 'you'; // A button.
		}
		if ( 'ask' === $i['status'] && in_array( $i['id'], self::LOUD, true ) ) {
			return 'you';
		}
		$stopped = (bool) preg_match( '~-not-finished(?:-\d+)?$~D', $i['id'] );
		if ( 0 === strpos( $i['id'], 'hacked-' ) && ( $stopped || isset( $i['unknown'] ) ) ) {
			return 'you'; // Nobody looked for a break-in. That is never a quiet line.
		}
		if ( $stopped || isset( $i['where'] ) ) {
			return 'team'; // A check that stops is for the hosting company or a developer.
		}
		foreach ( self::WHO as $who => $ids ) {
			foreach ( $ids as $id ) {
				if ( $id === $i['id'] || ( '*' === substr( $id, -1 ) && 0 === strpos( $i['id'], substr( $id, 0, -1 ) ) ) ) {
					return $who;
				}
			}
		}
		return 'info' === $i['status'] ? '' : 'you';
	}

	/**
	 * A recommendation: it would change how a page looks or what it says, so only the client can decide.
	 *
	 * Nothing of this is ever done by itself. A button is there only when GuardNgin can do it without a change of the page, with Undo.
	 *
	 * @param string $id     Fixed name of the point.
	 * @param string $title  What was seen.
	 * @param string $detail Where, and what to change after a yes.
	 * @param string $say    Plain sentence for the client.
	 * @param string $fix    What the button does after a yes.
	 * @return array
	 */
	public static function tip( $id, $title, $detail, $say, $fix = '' ) {
		return array_merge( self::item( $id, 'tip', $title, $detail, $fix ), array( 'say' => $say ) );
	}

	/**
	 * Is a plugin active? Works outside wp-admin too.
	 *
	 * @param string $file Folder/file.php.
	 * @return bool
	 */
	public static function active( $file ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		return is_plugin_active( $file );
	}

	/** lane 155: so often the website answered with an error of the server, see GuardNgin_Breaks::after(). @var int */
	public static $broke = 0;

	/** lane 155: the pages that gave such an error in this request: path => true. Not 503: a service in front of the website says that too. @var array */
	public static $errors = array();

	/**
	 * Read a page of this site as a visitor. A redirect is followed only while it stays on this site:
	 * otherwise a page could send the server to an address inside the network of the hosting.
	 *
	 * @param string $url  Address on this site.
	 * @param array  $args Extra request settings. redirection = how many redirects may be followed. own_time = the clock of this request does not
	 *                     count: a test after an update has to ask, see GuardNgin_Window.
	 * @return array code, body, headers (lower case), error, slow (seconds that it waited, 0 = it did not wait in vain).
	 */
	public static function get( $url, $args = array() ) {
		$hops = isset( $args['redirection'] ) ? (int) $args['redirection'] : 3;
		$own  = ! empty( $args['own_time'] );
		unset( $args['own_time'] );
		// lane slow: how long does a page take here? And visitors get a place between two of them.
		$page = GuardNgin_Pace::is_page( $url );
		if ( $page && ! $own && GuardNgin_Pace::is_late( isset( $args['timeout'] ) ? $args['timeout'] : GuardNgin_Pace::LEAST ) ) {
			GuardNgin_Pace::$silent = true;
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => 'no time left', 'slow' => 0 );
		}
		// lane gentle: also before a file or a saved page. What the rest has used the question does not have any more.
		$args += array( 'timeout' => GuardNgin_Pace::usual_limit() );
		$came  = GuardNgin_Htaccess::now();
		if ( ! GuardNgin_Pace::rest( $args['timeout'], $own ) ) { // join 1517: one with its own time never rests before it, and is never refused.
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => 'no time left', 'slow' => 0 );
		}
		$from            = GuardNgin_Htaccess::now();
		$args['timeout'] = GuardNgin_Pace::capped( $args['timeout'], $from - $came );
		$seen = static function ( $r ) use ( $page, $from ) {
			$page && GuardNgin_Pace::saw( GuardNgin_Htaccess::now() - $from, $r );
			GuardNgin_Pace::answered( GuardNgin_Htaccess::now() - $from, (bool) $r['slow'] );
			GuardNgin_Pace::$silent = GuardNgin_Pace::$silent || $r['slow'];
			return $r;
		};
		do {
			$start = microtime( true );
			$r     = wp_remote_get(
				$url,
				array_merge(
					array(
						'timeout'    => 12,
						'user-agent' => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
					),
					$args,
					array( 'redirection' => 0 )
				)
			);
			if ( is_wp_error( $r ) ) {
				$text = GuardNgin_Text::short( $r->get_error_message() );
				return $seen( array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => $text, 'slow' => GuardNgin_Pace::is_cut( $text ) ? max( 1, (int) round( microtime( true ) - $start ) ) : 0 ) );
			}
			$h    = wp_remote_retrieve_headers( $r );
			$h    = array_change_key_case( is_object( $h ) ? $h->getAll() : (array) $h );
			$code = (int) wp_remote_retrieve_response_code( $r );
			$to   = $code >= 300 && $code < 400 && ! empty( $h['location'] ) ? WP_Http::make_absolute_url( is_array( $h['location'] ) ? end( $h['location'] ) : $h['location'], $url ) : '';
			$go   = $to && $hops-- > 0 && self::same_site( $to );
			$url  = $go ? $to : $url;
		} while ( $go );
		// lane 155.
		self::$broke += $code >= 500 ? 1 : 0;
		if ( $code >= 500 && 503 !== $code ) {
			self::$errors[ (string) wp_parse_url( $url, PHP_URL_PATH ) ] = true;
		}
		return $seen( array( 'code' => $code, 'body' => (string) wp_remote_retrieve_body( $r ), 'headers' => $h, 'error' => '', 'slow' => 0 ) );
	}

	/**
	 * Read robots.txt of this site, but not more than the start of a very large file.
	 *
	 * @return array See get().
	 */
	public static function robots() {
		$r = self::get( home_url( '/robots.txt' ), array( 'limit_response_size' => self::ROBOTS ) );
		if ( strlen( $r['body'] ) >= self::ROBOTS ) {
			// The last line can be half of one, and half an address looks like another website.
			$r['body'] = substr( $r['body'], 0, (int) strrpos( $r['body'], "\n" ) );
		}
		return $r;
	}

	/**
	 * Read a sitemap of this site, but not more than the start of a very large file.
	 *
	 * @param string $url Address.
	 * @return array See get(). cut = there is more.
	 */
	public static function sitemap( $url ) {
		$r        = self::get( $url, array( 'limit_response_size' => self::SITEMAP ) );
		$r['cut'] = strlen( $r['body'] ) >= self::SITEMAP;
		if ( $r['cut'] ) {
			// The last address can be half of one.
			$r['body'] = substr( $r['body'], 0, (int) strripos( $r['body'], '</loc>' ) );
		}
		return $r;
	}

	/**
	 * What a page answered, in words.
	 *
	 * @param array $r Answer of get().
	 * @return string Such as "answers 404" or "gives no answer within 12 seconds".
	 */
	public static function answer( $r ) {
		return $r['code'] ? 'answers ' . $r['code'] : 'gives no answer' . ( $r['slow'] ? ' within ' . $r['slow'] . ( 1 === $r['slow'] ? ' second' : ' seconds' ) : '' );
	}

	/**
	 * Is this an address of this site? With or without www, http or https, but the same port.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function same_site( $url ) {
		$a = wp_parse_url( home_url( '/' ) );
		$b = wp_parse_url( $url );
		if ( empty( $b['host'] ) || empty( $b['scheme'] ) || ! in_array( strtolower( $b['scheme'] ), array( 'http', 'https' ), true ) || isset( $b['user'] ) ) {
			return false;
		}
		$bare = static function ( $h ) {
			return preg_replace( '~^www\.~', '', strtolower( $h ) );
		};
		return $bare( $a['host'] ) === $bare( $b['host'] ) && ( isset( $a['port'] ) ? $a['port'] : 0 ) === ( isset( $b['port'] ) ? $b['port'] : 0 );
	}

	/**
	 * Walk through a folder in a fixed order. It stops when the time of this request is up, and goes on after $at.
	 *
	 * @param string   $dir  Folder.
	 * @param callable $each Gets SplFileInfo, and what GuardNgin_Sight::stat() says about it. The disk of a busy server can be slow, and
	 *                       a website has tens of thousands of files: look at the name first, and ask the disk only when it matters.
	 * @param string   $at   Last path that was read, from the folder. Changed by this function.
	 * @return bool True when the whole folder was read.
	 */
	public static function walk( $dir, $each, &$at = '' ) {
		foreach ( self::paths( $dir, '' === $at ? array() : explode( '/', $at ) ) as $path => $stat ) {
			$each( new SplFileInfo( $dir . '/' . $path ), $stat );
			$at = $path;
			if ( ! GuardNgin_Job::more() ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Paths below a folder, a folder before its content. Links are not followed.
	 *
	 * @param string $dir   Folder.
	 * @param array  $after Go on after this path, in parts.
	 * @param string $in    Path so far.
	 * @param bool   $sure  It is a folder, that was asked already.
	 * @return Generator Path => what GuardNgin_Sight::stat() says.
	 */
	private static function paths( $dir, $after, $in = '', $sure = false ) {
		$names = GuardNgin_Sight::names( $dir, $sure );
		sort( $names, SORT_STRING );
		$from = array_shift( $after );
		foreach ( $names as $name ) {
			$cmp = null === $from ? 1 : strcmp( $name, $from );
			if ( $cmp < 0 ) {
				continue;
			}
			$full = $dir . '/' . $name;
			$stat = GuardNgin_Sight::stat( $full );
			$stat || GuardNgin_Sight::there( $full ); // It notes a folder that PHP may not enter.
			if ( $cmp > 0 ) {
				yield $in . $name => $stat;
			}
			if ( $stat ? 0040000 === ( $stat['mode'] & 0170000 ) : GuardNgin_Sight::ask( 'is_dir', $full ) && false === GuardNgin_Sight::ask( 'is_link', $full ) ) {
				yield from self::paths( $full, 0 === $cmp ? $after : array(), $in . $name . '/', (bool) $stat );
			}
		}
	}

	/**
	 * Path without the folder of the site.
	 *
	 * @param string $path Full path.
	 * @return string
	 */
	public static function short( $path ) {
		$root = wp_normalize_path( ABSPATH );
		$path = wp_normalize_path( $path );
		return 0 === strpos( $path, $root ) ? substr( $path, strlen( $root ) ) : basename( $path );
	}

	/**
	 * A short list for a detail line.
	 *
	 * @param array $list Items.
	 * @param int   $max  How many to show.
	 * @return string
	 */
	public static function join( $list, $max = 8 ) {
		$n = count( $list );
		return implode( ', ', array_slice( array_values( $list ), 0, $max ) ) . ( $n > $max ? ' and ' . ( $n - $max ) . ' more' : '' );
	}

	/**
	 * End of a text file.
	 *
	 * @param string $file  Path.
	 * @param int    $bytes How much.
	 * @return string
	 */
	public static function tail( $file, $bytes = 400000 ) {
		$can = GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::can( 'fopen', 'fseek', 'stream_get_contents', 'filesize' );
		$h   = $can ? @fopen( $file, 'rb' ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( false === $h ) {
			GuardNgin_Sight::closed( $file );
		}
		if ( ! $h ) {
			return '';
		}
		fseek( $h, max( 0, filesize( $file ) - $bytes ) );
		$t = stream_get_contents( $h );
		return (string) $t;
	}

	/**
	 * PHP value such as 256M in bytes. -1 = no limit.
	 *
	 * @param string $value ini value.
	 * @return int
	 */
	public static function bytes( $value ) {
		return '-1' === trim( (string) $value ) ? PHP_INT_MAX : (int) wp_convert_hr_to_bytes( $value );
	}

	// lane pictures-late
	/**
	 * Saved parts and templates of page builders. Some of these kinds say that visitors can open them, for the preview in the
	 * editor. A visitor gets "not found" or the home page at their address.
	 */
	const LIBRARY = array(
		'et_pb_layout', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'et_template', 'et_theme_builder', // Divi.
		'elementor_library', 'elementor_snippet', 'elementor-hf',
		'fl-builder-template', 'fl-theme-layout', 'bricks_template', 'ct_template', 'vc_grid_item', 'vc4_templates', 'templatera',
		'fusion_template', 'fusion_element', 'fusion_tb_section', 'fusion_tb_layout', 'tbuilder_layout', 'tbuilder_layout_part',
		'kadence_element', 'gp_elements', 'astra-advanced-hook', 'oceanwp_library',
		'wp_block', 'wp_template', 'wp_template_part', // WordPress: synced patterns, and what somebody changed in a block theme.
	);

	/** Headers, pages and footers of Divi. It does not say that visitors see them, but they do, by conditions. */
	const THEME = array( 'et_header_layout', 'et_body_layout', 'et_footer_layout' );

	/** Saved parts that nobody sees until something names them. */
	const NAMED = array( 'et_pb_layout', 'wp_block' );

	/**
	 * Can a visitor open posts of this kind?
	 *
	 * @param string $type Kind.
	 * @return bool
	 */
	public static function is_seen( $type ) {
		return ! in_array( $type, self::LIBRARY, true ) && is_post_type_viewable( $type );
	}

	/**
	 * Is this no template of another theme? WordPress keeps the changed ones of a theme that is not on any more.
	 *
	 * @param object $post ID, post_type.
	 * @return bool
	 */
	public static function is_ours( $post ) {
		return ! in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) || true === has_term( get_stylesheet(), 'wp_theme', (int) $post->ID );
	}

	/**
	 * Kinds of posts that a visitor can open. Posts of a plugin that is gone stay in the database, but their kind is not
	 * registered any more, and their address answers 404.
	 *
	 * @param bool $public  Only those that are meant to be found.
	 * @param bool $library Also the library of a page builder: only to read its texts, never to open it. A part of it can be on many pages.
	 * @return array Names, without attachments.
	 */
	public static function seen_types( $public = false, $library = false ) {
		$all = array_diff( get_post_types( $public ? array( 'public' => true ) : array() ), array( 'attachment' ) );
		$is  = static function ( $type ) {
			return in_array( $type, self::THEME, true ) || in_array( $type, self::NAMED, true ) || ( in_array( $type, array( 'wp_template', 'wp_template_part' ), true ) ? wp_is_block_theme() : is_post_type_viewable( $type ) );
		};
		return array_values( array_filter( $all, $library ? $is : array( __CLASS__, 'is_seen' ) ) );
	}

	/**
	 * The same, for a question to the database.
	 *
	 * @param bool $public  See seen_types().
	 * @param bool $library See seen_types().
	 * @return string Such as 'page','post'. Escaped.
	 */
	public static function sql_types( $public = false, $library = false ) {
		return "'" . implode( "','", array_map( 'esc_sql', self::seen_types( $public, $library ) ) ) . "'";
	}

	/**
	 * Plugins that are on many websites with GuardNgin and are not on wordpress.org, so there is no list of their files and
	 * often no word about updates. No riddle, so nobody has to read their names. Folder and main file: a name alone can lie.
	 */
	const KNOWN = array( GUARDNGIN_BASENAME, 'form-vault/form-vault.php', 'divi-form-vault/divi-form-vault.php', 'wp-rocket/wp-rocket.php', 'wp-schema-pro/wp-schema-pro.php' );

	/**
	 * lane look156. Is it one of the known plugins? UpdraftPlus is on most websites too. Its free version is on wordpress.org and is
	 * compared like all others. The paid one is in the same folder: its first number is higher by one, and it has a fourth number.
	 *
	 * @param string $file    Folder and main file.
	 * @param string $version Version.
	 * @return bool
	 */
	public static function is_known( $file, $version ) {
		return in_array( $file, self::KNOWN, true ) || ( 'updraftplus/updraftplus.php' === $file && preg_match( '~^(?:[2-9]|\d\d)(?:\.\d+){3}~', (string) $version ) );
	}

	/**
	 * How many of the known plugins, in words.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	public static function known( $n ) {
		return $n . ( 1 === $n ? ' plugin' : ' plugins' ) . ' that GuardNgin knows';
	}

	/**
	 * The page cache of this website.
	 *
	 * @return string Name, empty = none that a plugin makes.
	 */
	public static function page_cache() {
		$all = self::page_caches();
		return $all ? $all[0] : '';
	}

	/**
	 * All page caches of this website: some have two.
	 *
	 * @return array Names.
	 */
	public static function page_caches() {
		$out = array();
		foreach ( array( 'wp-rocket/wp-rocket.php' => 'WP Rocket', 'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache', 'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache', 'wp-super-cache/wp-cache.php' => 'WP Super Cache', 'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache', 'sg-cachepress/sg-cachepress.php' => 'Speed Optimizer' ) as $file => $name ) {
			if ( self::active( $file ) ) {
				$out[] = $name;
			}
		}
		return ! $out && defined( 'WP_CACHE' ) && WP_CACHE && GuardNgin_Sight::is_file( WP_CONTENT_DIR . '/advanced-cache.php' ) ? array( 'the cache plugin' ) : $out;
	}

	/**
	 * Does WP Rocket save pages here? It can be active without that, and then no page has anything old in it.
	 *
	 * @return bool
	 */
	public static function rocket_works() {
		$file = WP_CONTENT_DIR . '/advanced-cache.php';
		return false !== stripos( GuardNgin_Sight::text( $file ), 'rocket' ) && defined( 'WP_CACHE' ) && WP_CACHE;
	}

	/**
	 * Published pages to test: home, plus one of each kind.
	 *
	 * @return array Name => address.
	 */
	public static function sample_pages() {
		$out = array( 'home' => home_url( '/' ) );
		foreach ( self::seen_types( true ) as $type ) {
			$p = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'modified', 'has_password' => false, 'suppress_filters' => true ) );
			if ( $p ) {
				$out[ $type ] = get_permalink( $p[0] );
			}
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Number of expired transients.
	 *
	 * @return int
	 */
	public static function expired_transients() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->options WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', time() ) );
	}

	/**
	 * Where UpdraftPlus keeps its files.
	 *
	 * @return string
	 */
	public static function updraft_dir() {
		$dir = (string) get_option( 'updraft_dir', 'updraft' );
		$dir = $dir ? $dir : 'updraft';
		return untrailingslashit( path_is_absolute( $dir ) ? $dir : WP_CONTENT_DIR . '/' . $dir );
	}

	/**
	 * Files of 0 bytes, older than a day, left by a failed backup or a write test. Only names we know.
	 *
	 * @return array Paths.
	 */
	public static function empty_leftovers() {
		$found = array();
		$lists = array(
			GuardNgin_Sight::glob( self::updraft_dir() . '/backup_*' ),
			GuardNgin_Sight::glob( WP_CONTENT_DIR . '/temp-write-test-*' ),
			GuardNgin_Sight::glob( WP_CONTENT_DIR . '/uploads/temp-write-test-*' ),
			GuardNgin_Sight::glob( ABSPATH . 'temp-write-test-*' ),
		);
		foreach ( array_merge( ...$lists ) as $file ) {
			$time = GuardNgin_Sight::ask( 'is_file', $file ) && false === GuardNgin_Sight::ask( 'is_link', $file ) && 0 === GuardNgin_Sight::ask( 'filesize', $file ) ? GuardNgin_Sight::ask( 'filemtime', $file ) : null;
			if ( $time && $time < time() - DAY_IN_SECONDS ) {
				$found[] = $file;
			}
		}
		return $found;
	}

	// lane missing: the tables of GuardNgin.

	/**
	 * Does this server have InnoDB?
	 *
	 * @return bool
	 */
	public static function has_innodb() {
		global $wpdb;
		return in_array( strtoupper( (string) $wpdb->get_var( "SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE = 'InnoDB'" ) ), array( 'YES', 'DEFAULT' ), true );
	}

	/**
	 * Make a table of GuardNgin. With InnoDB when the server has it, because at some hosting companies the usual type is still MyISAM.
	 *
	 * @param string $sql CREATE TABLE IF NOT EXISTS, without a type.
	 */
	public static function make_table( $sql ) {
		global $wpdb;
		if ( ! self::has_innodb() || false === $wpdb->query( $sql . ' ENGINE=InnoDB' ) ) { // phpcs:ignore WordPress.DB -- own words.
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Is Divi the theme (or the parent theme)?
	 *
	 * @return bool
	 */
	public static function divi() {
		return 'divi' === strtolower( get_template() );
	}

	/**
	 * Size as text.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function mb( $bytes ) {
		return $bytes < 1048576 ? round( $bytes / 1024 ) . ' KB' : ( $bytes < 1073741824 ? round( $bytes / 1048576 ) . ' MB' : round( $bytes / 1073741824, 1 ) . ' GB' );
	}
}
