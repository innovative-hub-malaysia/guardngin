<?php
/**
 * The report for the portal: versions, checks, open points, events. Only loaded when one is made.
 *
 * It holds nothing but the fields below. Never in it: the detail of a point, "user" and "data" of an event, names of
 * people, email addresses, IP addresses, paths, names of forms and pages, the login address.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';

/**
 * Class GuardNgin_Report
 */
class GuardNgin_Report {

	/** Most bytes and rows that the portal takes. */
	const BYTES    = 262144;
	const SOFTWARE = 400;
	const POINTS   = 300;

	/** Ignored points that the portal takes, and the longest name of a point: it puts something in front of it. */
	const IGNORED = 300;
	const ID      = 90;

	/** Who can solve a point: a person in wp-admin, our team with the hosting company, or the owner of the website. */
	const WHO = array( 'you', 'team', 'client' );

	/** Longest title, in bytes. As in GuardNgin_Events. */
	const TITLE = 200;

	/** How the ids of our own checks begin. An event with another id is sent without it. */
	const IDS = '~^(?:backup|php|cache|updates|security|hacked|files|speed|pictures|settings|house|email|forms|content|errors|maillog|portal|watch|vault|rights|used-css|left|others|ignored|redirect|point-kept|old-pictures|new-address|https|law|standard|return|suspect|maintenance)(?:-[a-z0-9._-]+)?$~D';

	/** What WordPress knows about new versions counts for this long. */
	const OLD = 3 * DAY_IN_SECONDS;

	/**
	 * The one title that is sent whole, whatever the administrators are called: the portal reads the names in it, to see which file is
	 * gone. They are the eight names of WordPress, see GuardNgin_Check_Security, and what is in brackets is our text.
	 */
	const LOADERS = '~^Loader files to check: (?:(?:, )?(?:advanced-cache|object-cache|db|db-error|maintenance|fatal-error-handler|install|sunrise)\.php \([A-Za-z ,]+\))+$~D';

	/** Beginnings of titles where the rest is text of this website: only the beginning is sent. */
	const ONLY = array(
		'Site address: ',
		'Home page: ',
		'Permalinks: ',
		'WhatsApp button: ',
		'Email of ',
		'The address ',
		'No mail server found for ',
		'Role of new users: ',
		'New users can write on the website: they get the role ',
		'The administration email uses another domain (',
		'Loader files to check: ',
	);

	/** Ends of titles of the forms that have quotation marks in them. See title(). */
	const FORM_ENDS = array(
		'says "sent", but WordPress sent no email',
		'its script is combined with others and may not start. Turn off "combine JavaScript"',
	);

	/**
	 * Login names of the administrators, for title().
	 *
	 * @var array|null
	 */
	private static $logins = null;

	/**
	 * Make a report.
	 *
	 * @param array $head  website, sent, address, reason.
	 * @param array $state See GuardNgin_Portal::state(): event, most, php.
	 * @return array body = text to sign and send, mark = time of its newest event, more = events are left for the next one.
	 */
	public static function make( $head, $state ) {
		self::$logins = null;
		$now          = $head['sent'];
		$results      = GuardNgin_Results::results();
		$software     = self::software( $state['php'] );
		$points       = self::points( $results, $now );
		$ignored      = self::ignored();
		$left_out     = max( 0, count( $software ) - self::SOFTWARE ) + max( 0, count( $points ) - self::POINTS );
		$software     = array_slice( $software, 0, self::SOFTWARE );
		$points       = array_slice( $points, 0, self::POINTS );
		$most         = $state['most'];
		do {
			$events = self::events( min( $state['event'], $now ), $now, $most );
			$body   = GuardNgin_Portal::json(
				array( 'format' => GuardNgin_Portal::FORMAT ) + $head + array(
					'guardngin'      => GUARDNGIN_VERSION,
					'software'       => $software,
					'groups'         => array_keys( GuardNgin_Results::modules() ),
					'modules'        => self::modules( $results, $now ),
					'points'         => $points,
					'ignored'        => min( 1000, count( $ignored ) ),
					'ignored_points' => array_slice( $ignored, 0, self::IGNORED ),
					'backup'         => array( 'time' => self::backup( $now ) ),
					'email'          => GuardNgin_Way::report(),
					'events'         => $events['list'],
					'events_left'    => $events['left'],
					'left_out'       => $left_out,
				)
			);
			$large  = strlen( $body ) > self::BYTES;
			if ( $large && $most > 1 ) {
				$most = intdiv( $most, 2 );
			} elseif ( $large && count( $software ) > 50 ) {
				$software  = array_slice( $software, 0, -50 );
				$left_out += 50;
			} else {
				break;
			}
		} while ( true );
		return array( 'body' => $body, 'mark' => $events['mark'], 'more' => $events['more'] );
	}

	/**
	 * One row for WordPress, PHP, each theme and each plugin. What is active comes first: the end is cut off when there
	 * are too many.
	 *
	 * @param string $php PHP version of the website, empty = not known.
	 * @return array
	 */
	private static function software( $php ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$holes = self::holes();
		$core  = (string) get_bloginfo( 'version' );
		$out   = array(
			self::thing( 'core', 'wordpress', 'WordPress', $core, true, self::new_core( $core ), isset( $holes['core'] ) ? $holes['core'] : 'unknown' ),
			self::thing( 'php', 'php', 'PHP', $php, true, '', 'unknown' ),
		);
		$on     = array();
		$off    = array();
		$used   = array();
		$offers = get_site_transient( 'update_themes' );
		foreach ( wp_get_themes() as $slug => $theme ) {
			$slug   = (string) $slug;
			$active = in_array( $slug, array( get_stylesheet(), get_template() ), true );
			$key    = 'theme/' . strtolower( $slug );
			$row    = self::thing( 'theme', $slug, $theme->get( 'Name' ), $theme->get( 'Version' ), $active, self::new_version( $offers, $slug, $theme->get( 'Version' ) ), isset( $holes[ $key ] ) ? $holes[ $key ] : 'unknown' );
			$active ? $on[] = $row : $off[] = $row;
		}
		$offers = get_site_transient( 'update_plugins' );
		$all    = get_plugins();
		// Two plugins can be in one folder. The active one keeps the name of the folder.
		uksort(
			$all,
			static function ( $a, $b ) {
				return self::active( $a ) !== self::active( $b ) ? ( self::active( $a ) ? -1 : 1 ) : strcmp( $a, $b );
			}
		);
		foreach ( $all as $file => $p ) {
			$slug = self::slug( $file );
			$slug = isset( $used[ $slug ] ) ? self::slug( basename( $file ) ) : $slug;
			if ( isset( $used[ $slug ] ) ) {
				continue;
			}
			$used[ $slug ] = 1;
			$offer         = self::offer( $offers, $file );
			$key           = 'plugin/' . strtolower( isset( $offer['id'], $offer['slug'] ) && 0 === strpos( (string) $offer['id'], 'w.org/plugins/' ) ? $offer['slug'] : self::slug( $file ) );
			$row           = self::thing( 'plugin', $slug, $p['Name'], $p['Version'], self::active( $file ), self::new_version( $offers, $file, $p['Version'] ), isset( $holes[ $key ] ) && GUARDNGIN_BASENAME !== $file ? $holes[ $key ] : 'unknown' );
			$row['active'] ? $on[] = $row : $off[] = $row;
		}
		return array_merge( $out, $on, $off );
	}

	/**
	 * One row of them.
	 *
	 * @param string $kind    core, php, theme or plugin.
	 * @param string $slug    Folder.
	 * @param string $name    Name in its header.
	 * @param string $version Version, empty = not known.
	 * @param bool   $active  Active?
	 * @param string $new     Version that waits, empty = none, "?" = not known.
	 * @param string $hole    yes, no or unknown.
	 * @return array
	 */
	private static function thing( $kind, $slug, $name, $version, $active, $new, $hole ) {
		return array(
			'kind'    => $kind,
			'slug'    => self::text( $slug, 100 ),
			'name'    => self::text( self::phones( self::mask( self::plain( $name ) ) ), 100 ),
			'version' => self::text( self::phones( self::mask( self::plain( $version ) ) ), 40 ),
			'active'  => $active,
			'new'     => self::text( self::phones( self::mask( self::plain( $new ) ) ), 40 ),
			'hole'    => $hole,
		);
	}

	/**
	 * Is this plugin active, on this site or in the whole network?
	 *
	 * @param string $file Folder/file.php.
	 * @return bool
	 */
	private static function active( $file ) {
		return is_plugin_active( $file ) || is_plugin_active_for_network( $file );
	}

	/**
	 * Folder of a plugin, or the file name of one without a folder.
	 *
	 * @param string $file Folder/file.php.
	 * @return string
	 */
	private static function slug( $file ) {
		return false !== strpos( $file, '/' ) ? strtok( $file, '/' ) : basename( $file, '.php' );
	}

	/**
	 * What WordPress knows about updates of one thing.
	 *
	 * @param mixed  $all  Transient of WordPress.
	 * @param string $name File of a plugin, folder of a theme.
	 * @return array Empty = nothing.
	 */
	private static function offer( $all, $name ) {
		foreach ( array( 'response', 'no_update' ) as $list ) {
			$list = isset( $all->$list ) ? (array) $all->$list : array();
			if ( isset( $list[ $name ] ) ) {
				return (array) $list[ $name ];
			}
		}
		return array();
	}

	/**
	 * Which version waits?
	 *
	 * @param mixed  $all     Transient of WordPress.
	 * @param string $name    File of a plugin, folder of a theme.
	 * @param string $version Version that is installed.
	 * @return string Empty = none, "?" = not known: no answer, an old one, or a paid plugin without a licence.
	 */
	private static function new_version( $all, $name, $version ) {
		$offer = self::offer( $all, $name );
		if ( ! $offer || ! self::recent( $all ) ) {
			return '?';
		}
		$new = isset( $offer['new_version'] ) && is_scalar( $offer['new_version'] ) ? (string) $offer['new_version'] : '';
		if ( '' === $new ) {
			return isset( $all->response[ $name ] ) ? '?' : '';
		}
		return version_compare( $new, (string) $version, '>' ) ? $new : '';
	}

	/**
	 * The same for WordPress itself.
	 *
	 * @param string $version Version that is installed.
	 * @return string
	 */
	private static function new_core( $version ) {
		$all = get_site_transient( 'update_core' );
		if ( empty( $all->updates ) || ! self::recent( $all ) ) {
			return '?';
		}
		$next = '';
		foreach ( (array) $all->updates as $u ) {
			if ( isset( $u->response, $u->current ) && 'upgrade' === $u->response && version_compare( $u->current, $next ? $next : $version, '>' ) ) {
				$next = (string) $u->current;
			}
		}
		return $next;
	}

	/**
	 * Did wordpress.org answer in the last days?
	 *
	 * @param mixed $all Transient of WordPress.
	 * @return bool
	 */
	private static function recent( $all ) {
		return isset( $all->last_checked ) && $all->last_checked > time() - self::OLD;
	}

	/**
	 * Known security holes: "core", "plugin/<folder>" or "theme/<folder>" => yes or no. What is not in it is not known.
	 *
	 * @return array
	 */
	private static function holes() {
		$out = array();
		foreach ( class_exists( 'GuardNgin_Holes', false ) ? GuardNgin_Holes::compare() : array() as $x ) {
			$words = array( 'hit' => 'yes', 'ok' => 'no' );
			if ( isset( $words[ $x['state'] ] ) ) {
				$out[ 'core' === $x['kind'] ? 'core' : $x['key'] ] = $words[ $x['state'] ];
			}
		}
		return $out;
	}

	/**
	 * Every group of checks, also one that never ran.
	 *
	 * @param array $results Results of all modules.
	 * @param int   $now     Time of the report.
	 * @return array
	 */
	private static function modules( $results, $now ) {
		$out = array();
		foreach ( array_keys( GuardNgin_Results::modules() ) as $id ) {
			$counts = array( 'ok' => 0, 'info' => 0, 'tip' => 0, 'fix' => 0, 'ask' => 0 );
			foreach ( isset( $results[ $id ]['items'] ) ? $results[ $id ]['items'] : array() as $i ) {
				if ( isset( $counts[ $i['status'] ] ) ) {
					$counts[ $i['status'] ] = min( 1000, $counts[ $i['status'] ] + 1 );
				}
			}
			$out[] = array( 'id' => $id, 'time' => isset( $results[ $id ] ) ? self::looked( $results[ $id ], $now ) : null, 'counts' => $counts );
		}
		return $out;
	}

	/**
	 * When was this group looked at last? One point that was checked again and the small round of a day count too, as long as the whole
	 * group is not older than a week: a warning stays in the results until a check has an answer, so nothing is over by mistake.
	 *
	 * @param array $r   Result of the module.
	 * @param int   $now Time of the report.
	 * @return int|null Null = never, or only a part of it.
	 */
	private static function looked( $r, $now ) {
		if ( empty( $r['time'] ) || isset( $r['some'] ) ) {
			return null;
		}
		$times = array( (int) $r['time'] );
		if ( $r['time'] > $now - 8 * DAY_IN_SECONDS ) {
			$times[] = isset( $r['part'] ) ? (int) $r['part'] : 0;
			foreach ( $r['items'] as $i ) {
				// "Marked as repaired" and "could not look" are no look.
				$times[] = isset( $i['time'] ) && ! isset( $i['unknown'] ) ? (int) $i['time'] : 0;
			}
		}
		return min( $now, max( $times ) );
	}

	/**
	 * Name of a point, as the portal takes it: small letters, not too long, and never the same for two points.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	public static function id( $id ) {
		$id = strtolower( $id );
		return preg_match( '~^[a-z0-9._-]{1,' . self::ID . '}$~D', $id ) ? $id : substr( (string) preg_replace( '~[^a-z0-9._-]+~', '-', $id ), 0, self::ID - 9 ) . '-' . substr( md5( $id ), 0, 8 );
	}

	/**
	 * Open points, the urgent ones first.
	 *
	 * @param array $results Results of all modules.
	 * @param int   $now     Time of the report.
	 * @return array
	 */
	private static function points( $results, $now ) {
		$first = array();
		$then  = array();
		foreach ( GuardNgin_Runner::problems( $results ) as $i ) {
			$urgent = '' !== GuardNgin_Ignored::kind( $i );
			$row    = array(
				'id'     => self::id( $i['id'] ),
				'module' => $i['module'],
				'status' => $i['status'],
				'title'  => self::title( $i['id'], $i['title'] ),
				'level'  => $urgent ? 'urgent' : 'todo',
				'where'  => isset( $i['where'] ) ? $i['where'] : '',
				'time'   => min( $now, (int) ( isset( $i['time'] ) ? $i['time'] : $results[ $i['module'] ]['time'] ) ),
			);
			if ( isset( $i['who'] ) && in_array( $i['who'], self::WHO, true ) ) {
				// wp-admin says less about what is not for the person there. The portal gets all of it, with the group as it is.
				$row['who'] = $i['who'];
			}
			$urgent ? $first[] = $row : $then[] = $row;
		}
		return array_merge( $first, $then, self::facts( $results, $now, array_column( array_merge( $first, $then ), 'id' ) ) );
	}

	/**
	 * lane backup-standard: what is no point in wp-admin, because nobody there can do anything with it, and our team has to know it. A check keeps it
	 * in an item of its own as "facts": id => title.
	 *
	 * @param array $results Module => result.
	 * @param int   $now     Time of the report.
	 * @param array $open    Ids of the points.
	 * @return array Rows as in points().
	 */
	private static function facts( $results, $now, $open ) {
		$out = array();
		foreach ( $results as $module => $r ) {
			foreach ( array_filter( array_column( $r['items'], 'facts' ) ) as $facts ) {
				foreach ( $facts as $id => $title ) {
					if ( ! in_array( self::id( $id ), $open, true ) ) {
						$out[] = array( 'id' => self::id( $id ), 'module' => $module, 'status' => 'ask', 'title' => self::title( $id, $title ), 'level' => 'todo', 'where' => '', 'time' => min( $now, (int) $r['time'] ), 'who' => 'team' );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Every point that a person ignores. What is a warning and what is not, the portal decides.
	 *
	 * @return array
	 */
	private static function ignored() {
		$out = array();
		foreach ( GuardNgin_Ignored::report() as $row ) {
			$row['id']         = self::id( $row['id'] );
			$out[ $row['id'] ] = $row;
		}
		return array_values( $out );
	}

	/**
	 * Time of the last good backup.
	 *
	 * @param int $now Time of the report.
	 * @return int|null Null = none, or not known.
	 */
	private static function backup( $now ) {
		if ( ! GuardNgin_Tools::active( 'updraftplus/updraftplus.php' ) ) {
			return null;
		}
		$time = (int) GuardNgin_Backup_Known::last_complete();
		return $time > 0 && $time <= $now ? $time : null;
	}

	/**
	 * Events since a second, that second included, the oldest first. The portal knows the ones it has.
	 *
	 * @param int $since Time of the newest event that the portal has.
	 * @param int $now   Time of the report.
	 * @param int $most  How many at most.
	 * @return array list, left = how many are not in it, mark = time of the newest one in it, more = send the next report soon.
	 */
	private static function events( $since, $now, $most ) {
		$all  = array();
		$late = 0;
		foreach ( array_reverse( GuardNgin_Events::all( $since, 0 ) ) as $n => $e ) {
			if ( $e['time'] > $now ) {
				// The clock was wrong when it was written. It waits, or everything until that day would be skipped.
				++$late;
				continue;
			}
			$all[] = array( (int) $e['time'], $n, $e );
		}
		sort( $all );
		$part = array_slice( $all, 0, $most );
		$cut  = count( $all ) > count( $part );
		$mark = $part ? end( $part )[0] : $since;
		if ( $cut && $part && $part[0][0] === $mark ) {
			// More events in one second than fit in a report: go on with the next second, or it never ends.
			++$mark;
		}
		$list = array();
		foreach ( $part as $one ) {
			$e      = $one[2];
			$row    = array(
				'time'   => $one[0],
				'type'   => $e['type'],
				'about'  => self::about( $e['type'], $e['id'] ),
				'status' => $e['status'],
				'title'  => self::title( $e['id'], $e['title'], $e['type'] ),
			);
			if ( 'watch-repaired' === $e['id'] && isset( $e['data']['point'] ) ) {
				// Which sign a person has closed.
				$row['point'] = self::id( (string) $e['data']['point'] );
			}
			if ( 'solved' === $e['type'] && isset( $e['data']['by'] ) && in_array( $e['data']['by'], array( GuardNgin_Solved::OWN, GuardNgin_Solved::OTHER ), true ) ) {
				$row['by'] = $e['data']['by']; // lane solved: by GuardNgin or not. An older version does not say it.
			}
			$list[] = $row;
		}
		return array( 'list' => $list, 'left' => count( $all ) - count( $part ) + $late, 'mark' => $mark, 'more' => $cut );
	}

	/**
	 * What an event is about, when that is a name of ours or a folder. Everything else could be the name of a person.
	 *
	 * @param string $type Type of the event.
	 * @param string $id   Id of the event.
	 * @return string
	 */
	public static function about( $type, $id ) {
		$id = (string) $id;
		if ( 'update' === $type && preg_match( '~^(core|plugin|theme):(.*)$~Ds', $id, $m ) ) {
			return 'core' === $m[1] ? 'wordpress' : self::text( self::slug( $m[2] ), 100 );
		}
		$ours = preg_match( self::IDS, $id ) || isset( GuardNgin_Fixes::all()[ $id ] );
		if ( ! $ours || ( 0 === strpos( $id, 'forms-other-' ) && 'forms-other-robots' !== $id ) || ( in_array( $type, array( 'user', 'login' ), true ) && 'known-admin' !== $id && 0 !== strpos( $id, 'watch-' ) ) ) {
			return '';
		}
		return self::id( $id );
	}

	/**
	 * A title without text of this website: names of forms and pages, addresses, people.
	 *
	 * Our checks put such a text only at the places that are named here, and tests/test-portal.php looks for new ones. The
	 * search for email addresses, paths and login names is the second net.
	 *
	 * @param string $id    Id of the point or event.
	 * @param string $title Its title.
	 * @param string $type  Type of the event. Empty = it is a point.
	 * @return string Never empty.
	 */
	public static function title( $id, $title, $type = '' ) {
		$title = self::plain( $title );
		if ( strlen( $title ) < self::TITLE && preg_match( self::LOADERS, $title ) ) {
			return $title;
		}
		if ( preg_match( '~^forms-(?:config|page|test|where)-(\d+)$~D', $id, $m ) ) {
			// Form "Name": what is wrong. After the name there are no quotation marks, except in the ends that we know.
			$say = 'look at it in wp-admin';
			foreach ( self::FORM_ENDS as $end ) {
				$say = '": ' . $end === substr( $title, -strlen( $end ) - 3 ) ? $end : $say;
			}
			if ( '...' !== substr( $title, -3 ) && preg_match( '~": ([^"]+)$~D', $title, $end ) ) {
				$say = $end[1];
			}
			$title = 'Contact form ' . $m[1] . ': ' . $say;
		}
		foreach ( self::ONLY as $start ) {
			if ( 0 === strpos( $title, $start ) ) {
				$title = rtrim( $start, ' :(' );
			}
		}
		$title = self::mask( $title );
		if ( 'update' === $type || preg_match( '~^(?:updates|clean|goes-keep)-~', $id ) ) { // lane 156: clean- and goes-keep- too.
			// Here stands the name of a plugin or theme, and a version that can look like an IP address.
			$title = self::phones( $title );
		} else {
			$title = (string) preg_replace( '~(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?![\d.])~', '(IP)', $title );
		}
		$title = self::text( $title, self::TITLE );
		return '' === $title ? 'A point without a title' : $title;
	}

	/**
	 * Without addresses of websites, people, files and visitors, and without login names.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function mask( $text ) {
		// One part of a path, and folders that every website has.
		$part = '[\pL\pM\pN_.%+=-]';
		$ours = '(?:wp-(?:content|admin|includes)|public_html|httpdocs|htdocs|mu-plugins|uploads)[\w.-]*';
		// The end of the name of a file.
		$file = "(?:$part*\.(?:[a-z][a-z0-9]{1,4}|7z)|\.$part+)(?!$part)";
		$out  = array(
			'~https?://\S+~i'                                                   => '(address)',
			'~[^\s<>"\'()]+@[a-z0-9.-]+\.[a-z]{2,}~i'                           => '(email)',
			"~(?<![\pL\pN_.:/])(?:[a-z]:)?(?:[\\\\/]$part+){2,}[\\\\/]?~iu"       => '(path)',
			// Without a slash at the beginning: with one of these folders, or to a file, or with four parts. "SEO/GEO/AEO" is a name, and
			// these two files stand in titles of ours.
			"~(?<![\pL\pN_.:/\\\\-])(?!(?:uploads/\.htaccess|wp-content/debug\.log)(?![\w./\\\\-]))(?:(?:$part+[\\\\/])+$ours(?:[\\\\/]$part+)*|$ours(?:[\\\\/]$part+)+|(?:$part+[\\\\/])+$file|$part+(?:[\\\\/]$part+){3,})[\\\\/]?~iu" => '(path)',
			'~(?<![\w:])(?:[0-9a-f]{0,4}:){3,7}[0-9a-f]{0,4}(?![\w:])~i'        => '(IP)',
		);
		$names = self::logins();
		if ( $names ) {
			$out[ '~(?<![\w.-])(?:' . implode( '|', $names ) . ')(?![\w-])~u' ] = '(name)';
		}
		foreach ( $out as $what => $word ) {
			$text = (string) preg_replace( $what, $word, $text );
		}
		return $text;
	}

	/**
	 * The name or version of a plugin or theme without phone numbers. Whoever makes one for a client can write anything there. A date,
	 * two years, or the time when a version was made (a number of ten digits that begins with 1) is none.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function phones( $text ) {
		return (string) preg_replace_callback(
			'~(?<![\w.+-])\+?\(?\d(?:[\s()/-]*\d){6,}(?![\w.]|-\d)~',
			static function ( $m ) {
				$n = preg_replace( '~\D+~', '', $m[0] );
				if ( '+' !== $m[0][0] && '0' !== $n[0] && ( strlen( $n ) < 8 || preg_match( '~^(?:19|20)\d\d(?:\D?(?:0\d|1[0-2])\D?(?:[0-2]\d|3[01])(?:\D?\d\d){0,3}|\D+(?:19|20)\d\d)$|^1\d{9}$~D', $m[0] ) ) ) {
					return $m[0];
				}
				return '(phone)';
			},
			$text
		);
	}

	/**
	 * Login names of the administrators, ready for a search.
	 *
	 * @return array
	 */
	private static function logins() {
		if ( null === self::$logins ) {
			$all = (array) GuardNgin_Settings::get( 'approved_admins' );
			foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_login' ), 'number' => 200 ) ) as $u ) {
				$all[] = $u->user_login;
			}
			// lane 155
			require_once __DIR__ . '/class-guardngin-strong.php';
			$all = array_merge( $all, array_column( (array) GuardNgin_Strong::others(), 'user_login' ) );
			self::$logins = array();
			foreach ( array_unique( $all ) as $login ) {
				if ( strlen( $login ) > 2 && preg_match( '~~u', $login ) ) {
					self::$logins[] = preg_quote( $login, '~' );
				}
			}
		}
		return self::$logins;
	}

	/**
	 * Text in one line, without tags and broken letters.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		$text = is_scalar( $text ) ? (string) $text : '';
		if ( ! preg_match( '~~u', $text ) ) {
			$text = (string) json_decode( (string) json_encode( $text, JSON_INVALID_UTF8_IGNORE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return trim( (string) preg_replace( '~\s+~u', ' ', wp_strip_all_tags( $text ) ) );
	}

	/**
	 * The same, not longer than this, and never cut in the middle of a letter.
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Bytes.
	 * @return string
	 */
	private static function text( $text, $max ) {
		$text = (string) preg_replace( '~[^\s<>"\'()]+@[a-z0-9.-]+\.[a-z]{2,}~i', '(email)', self::plain( $text ) );
		if ( strlen( $text ) > $max ) {
			$text = substr( $text, 0, $max );
			$text = preg_match( '~~u', $text ) ? $text : (string) preg_replace( '~[\xC0-\xFF][\x80-\xBF]*$~D', '', $text );
		}
		return $text;
	}
}
