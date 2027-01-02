<?php
/**
 * Known security holes, and plugins that nobody looks after. Everything here only asks and compares.
 *
 * Two public lists, no key needed: wpvulnerability.net knows the holes, wordpress.org knows which plugins are closed
 * or old. Only the name of the folder (for WordPress itself the version) is sent, never the address of this website.
 * The answers are kept, so a round compares the versions of today even when a list does not answer.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Holes
 */
class GuardNgin_Holes {

	const OPTION = 'guardngin_holes';
	const LIST_  = 'https://www.wpvulnerability.net/';
	const ORG    = 'https://api.wordpress.org/plugins/info/1.2/';

	/** WordPress puts the address of the website in its own user agent. */
	const AGENT = 'WordPress maintenance check';

	/** An answer is asked again after this time. A bit less than a day, for a daily round that starts earlier. */
	const FRESH = 20 * HOUR_IN_SECONDS;

	/** The same for wordpress.org, as long as WordPress itself still gets update information for the plugin. */
	const FRESH_ORG = 7 * DAY_IN_SECONDS;

	/** An older answer does not count any more. */
	const OLD     = 3 * DAY_IN_SECONDS;
	const OLD_ORG = 14 * DAY_IN_SECONDS;

	/** Seconds for one call, and calls in a row without an answer before the round stops asking this server. */
	const WAIT = 8;
	const STOP = 3;

	/** Largest answer (the biggest real one has 156 KB), and most ranges of versions in it. More is no answer. */
	const BYTES  = MB_IN_BYTES;
	const RANGES = 500;

	/** Nobody changed the plugin for this long. */
	const LEFT = 730 * DAY_IN_SECONDS;

	/**
	 * Paid versions with other numbers in the same folder, only when the maker says how they belong together.
	 *
	 * UpdraftPlus, first lines of its changelog: the paid version "is 1 higher in the first digit, and has an extra
	 * component on the end". So 2.26.16.5 is the free 1.26.16.
	 */
	const PAID = array( 'updraftplus' => 1 );

	/**
	 * Answers, in the memory of this request.
	 *
	 * @var array|null
	 */
	private static $kept = null;

	/**
	 * All kept answers: "plugin/<slug>", "theme/<slug>", "core/<version>" and "org/<slug>".
	 *
	 * @return array
	 */
	public static function kept() {
		if ( null === self::$kept || ! GuardNgin_Site::readonly() ) {
			$all        = GuardNgin_Lock::fresh( self::OPTION, array() );
			self::$kept = GuardNgin_Site::readonly() || ! is_array( $all ) ? array() : $all;
		}
		return self::$kept;
	}

	/**
	 * Keep them for the next round. Answers about things that are gone are dropped.
	 *
	 * @param array $all    Answers.
	 * @param array $things Everything on this website.
	 */
	private static function keep( $all, $things ) {
		$names = array();
		foreach ( $things as $x ) {
			$names[ $x['key'] ] = 1;
			if ( 'plugin' === $x['kind'] ) {
				$names[ 'org/' . $x['slug'] ] = 1;
			}
		}
		self::$kept = array_intersect_key( $all, $names );
		if ( ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, self::$kept, false );
		}
	}

	/**
	 * WordPress, all plugins (also switched-off ones) and all themes on this website, without GuardNgin itself.
	 *
	 * @return array Each with kind, slug, key, name, version, org (WordPress says it is from wordpress.org), new, offer, ask.
	 */
	public static function things() {
		$version = get_bloginfo( 'version' );
		$out     = array( self::thing( 'core', $version, 'WordPress', $version, null ) );
		$offers  = self::offers( 'update_plugins' );
		$kept    = self::kept();
		foreach ( GuardNgin_Sight::plugins() as $file => $p ) {
			if ( GUARDNGIN_BASENAME === $file ) {
				continue;
			}
			$offer = isset( $offers[ $file ] ) ? $offers[ $file ] : null;
			$org   = $offer && isset( $offer->id ) && 0 === strpos( (string) $offer->id, 'w.org/plugins/' );
			$slug  = $org && ! empty( $offer->slug ) ? $offer->slug : ( strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' ) );
			$one   = self::thing( 'plugin', $slug, $p['Name'], $p['Version'], $offer );
			// The maker says that it gets its updates from somewhere else. Then it is not the plugin on wordpress.org.
			$uri          = isset( $p['UpdateURI'] ) ? (string) $p['UpdateURI'] : '';
			$one['org']   = $org;
			$one['file']  = $file; // lane 157: which plugin it is, for the update that closes a hole.
			$one['other'] = ( $offer && ! $org ) || ( '' !== $uri && ! preg_match( '~^(https?://)?(www\.)?(wordpress\.org|w\.org)/~i', $uri ) );
			// No sign that others have it too: made for this website, often with the name of the client in it. Its name goes
			// nowhere. An update offer is not enough as a sign, because wordpress.org sends none for a closed plugin.
			$had        = isset( $kept[ 'org/' . $one['slug'] ]['state'] ) && 'none' !== $kept[ 'org/' . $one['slug'] ]['state'];
			$one['ask'] = $one['ask'] && ( $offer || $had || self::elsewhere( $uri ) || self::elsewhere( isset( $p['PluginURI'] ) ? $p['PluginURI'] : '' ) || self::elsewhere( isset( $p['AuthorURI'] ) ? $p['AuthorURI'] : '' ) || self::readme( $file ) );
			$out[]      = $one;
		}
		$offers = self::offers( 'update_themes' );
		foreach ( GuardNgin_Sight::themes() as $slug => $theme ) {
			$offer      = isset( $offers[ $slug ] ) ? (object) $offers[ $slug ] : null;
			$one        = self::thing( 'theme', $slug, $theme->get( 'Name' ), $theme->get( 'Version' ), $offer );
			$one['org'] = $offer && isset( $offer->url ) && preg_match( '~^https://wordpress\.org/themes/~', $offer->url );
			// A child theme is made for one website, often with the name of the client in it. No list knows it.
			if ( $theme->parent() && ! $one['org'] ) {
				$one['ask'] = false;
			}
			$out[] = $one;
		}
		return $out;
	}

	/**
	 * Has the plugin a readme.txt as wordpress.org wants it?
	 *
	 * @param string $file Main file of the plugin.
	 * @return bool
	 */
	private static function readme( $file ) {
		$folder = dirname( $file );
		foreach ( '.' === $folder ? array() : array( 'readme.txt', 'README.txt', 'README.TXT', 'Readme.txt' ) as $name ) {
			if ( preg_match( '~^\W*(stable tag|contributors)\s*:~mi', GuardNgin_Sight::text( WP_PLUGIN_DIR . '/' . $folder . '/' . $name, 8192 ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this an address on another domain than this website? Without one, or with "false", nobody else has the plugin.
	 *
	 * @param string $uri Address in the head of a plugin.
	 * @return bool
	 */
	private static function elsewhere( $uri ) {
		$uri  = trim( (string) $uri );
		$bare = static function ( $url ) {
			return preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		};
		$host = $bare( strpos( $uri, '://' ) ? $uri : 'https://' . $uri );
		$own  = $bare( home_url( '/' ) );
		return false !== strpos( $host, '.' ) && $host !== $own && '.' . $own !== substr( $host, -strlen( $own ) - 1 ) && '.' . $host !== substr( $own, -strlen( $host ) - 1 );
	}

	/**
	 * One thing.
	 *
	 * @param string      $kind    core, plugin or theme.
	 * @param string      $slug    Folder on wordpress.org.
	 * @param string      $name    Name for people.
	 * @param string      $version Installed version.
	 * @param object|null $offer   What WordPress knows about updates.
	 * @return array
	 */
	private static function thing( $kind, $slug, $name, $version, $offer ) {
		$slug = strtolower( (string) $slug );
		return array(
			'kind'    => $kind,
			'slug'    => $slug,
			'key'     => $kind . '/' . $slug,
			'name'    => wp_strip_all_tags( $name ),
			'version' => trim( (string) $version ),
			'org'     => false,
			'other'   => false,
			'new'     => $offer && isset( $offer->new_version ) ? (string) $offer->new_version : '',
			'offer'   => $offer,
			'ask'     => (bool) preg_match( '~^[a-z0-9][a-z0-9._-]*$~', $slug ),
		);
	}

	/**
	 * Update information of WordPress: with an update, and without one.
	 *
	 * @param string $name Transient.
	 * @return array
	 */
	private static function offers( $name ) {
		$t = get_site_transient( $name );
		return ( isset( $t->response ) ? (array) $t->response : array() ) + ( isset( $t->no_update ) ? (array) $t->no_update : array() );
	}

	/**
	 * Ask one of the two servers about everything whose answer is too old. One bad call never stops the round, but a
	 * server that is down is left alone until the next one.
	 *
	 * @param string        $which list or org.
	 * @param GuardNgin_Job $job   Place.
	 * @return array|null
	 */
	public static function ask( $which, $job ) {
		$things = self::things();
		$all    = self::kept();
		if ( ! isset( $job->data['todo'] ) ) {
			$job->data = array( 'todo' => self::stale( $which, $things, $all ), 'bad' => 0 );
		}
		while ( $job->data['todo'] && GuardNgin_Job::more() ) {
			$key    = array_shift( $job->data['todo'] );
			$answer = 'org' === $which ? self::from_org( substr( $key, 4 ) ) : self::from_list( $key );
			if ( $answer ) {
				$all[ $key ]      = array( 'time' => time() ) + $answer;
				$job->data['bad'] = 0;
			} elseif ( ++$job->data['bad'] >= self::STOP ) {
				$job->data['todo'] = array();
			}
		}
		self::keep( $all, $things );
		return $job->data['todo'] ? null : array();
	}

	/**
	 * What must be asked now, the oldest answer first: when the time is up, the others had their turn.
	 *
	 * @param string $which  list or org.
	 * @param array  $things Everything on this website.
	 * @param array  $all    Kept answers.
	 * @return array Keys.
	 */
	private static function stale( $which, $things, $all ) {
		$out = array();
		foreach ( $things as $x ) {
			if ( ! $x['ask'] || ( 'org' === $which && 'plugin' !== $x['kind'] ) ) {
				continue;
			}
			$key  = 'org' === $which ? 'org/' . $x['slug'] : $x['key'];
			$time = isset( $all[ $key ] ) ? $all[ $key ]['time'] : 0;
			// Not offered any more, but it was there last time: perhaps closed since yesterday.
			$gone = isset( $all[ $key ]['state'] ) && 'open' === $all[ $key ]['state'] && ! $x['org'];
			// lane update: another version is offered than the one we know: its date is needed.
			$gone = $gone || ( 'org' === $which && $x['org'] && isset( $all[ $key ]['version'] ) && '' !== $x['new'] && $all[ $key ]['version'] !== $x['new'] );
			if ( $time < time() - ( 'org' === $which && ! $gone ? self::FRESH_ORG : self::FRESH ) ) {
				$out[ $key ] = $time;
			}
		}
		asort( $out );
		return array_keys( $out );
	}

	/**
	 * One call.
	 *
	 * @param string $url Address.
	 * @return array Code and JSON, null when it is none.
	 */
	public static function get( $url ) { // lane 157: public, for the versions of a plugin.
		$r = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => GuardNgin_Job::cap( self::WAIT ),
				'redirection'         => 0,
				'user-agent'          => self::AGENT,
				'limit_response_size' => self::BYTES + 1,
			)
		);
		if ( is_wp_error( $r ) ) {
			return array( 0, null );
		}
		$body = (string) wp_remote_retrieve_body( $r );
		$json = strlen( $body ) > self::BYTES ? null : json_decode( $body, true );
		return array( (int) wp_remote_retrieve_response_code( $r ), is_array( $json ) ? $json : null );
	}

	/**
	 * Holes of one thing. Only an answer that is clearly about this thing counts.
	 *
	 * @param string $key Such as plugin/contact-form-7.
	 * @return array|null known, holes. Null = no useful answer.
	 */
	private static function from_list( $key ) {
		list( $kind, $slug ) = explode( '/', $key, 2 );
		list( $code, $json ) = self::get( self::LIST_ . $kind . '/' . rawurlencode( $slug ) . '/' );
		$data                = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array();
		if ( 200 !== $code || ! empty( $json['error'] ) || ! isset( $data[ $kind ] ) || $slug !== $data[ $kind ] || ! array_key_exists( 'vulnerability', $data ) ) {
			return null;
		}
		$holes = array();
		foreach ( is_array( $data['vulnerability'] ) ? $data['vulnerability'] : array() as $v ) {
			$o   = isset( $v['operator'] ) && is_array( $v['operator'] ) ? $v['operator'] : array();
			$one = array( self::end( $o, 'min', array( 'ge', 'gt', 'eq' ) ), self::end( $o, 'max', array( 'le', 'lt', 'eq' ) ), empty( $o['unfixed'] ) ? 0 : 1 );
			$id  = '';
			foreach ( isset( $v['source'] ) && is_array( $v['source'] ) ? $v['source'] : array() as $s ) {
				if ( ! $id && isset( $s['id'] ) && is_string( $s['id'] ) && preg_match( '~^CVE-\d{4}-\d{4,}$~', $s['id'] ) ) {
					$id = $s['id'];
				}
			}
			// The same versions again and again: once is enough, with the first number that people can look up.
			$n = md5( (string) wp_json_encode( $one ) );
			$bad = max( self::danger( $v ), isset( $holes[ $n ] ) ? $holes[ $n ][4] : 0 ); // lane update
			if ( ! isset( $holes[ $n ] ) || ! $holes[ $n ][3] ) {
				$holes[ $n ] = array_merge( $one, array( $id ) );
			}
			$holes[ $n ][4] = $bad;
			if ( count( $holes ) > self::RANGES ) {
				return null;
			}
		}
		// A thing without a name is not in the list. For WordPress itself the answer is about exactly this version.
		return array( 'known' => 'core' === $kind || ! empty( $data['name'] ) || $holes, 'holes' => array_values( $holes ) );
	}

	/**
	 * How dangerous is a hole? Only for the order of the updates. // lane update
	 *
	 * @param array $v One entry of the list.
	 * @return float 0 to 10, as in the public scale (CVSS). Without a number: what the names say.
	 */
	private static function danger( $v ) {
		$score = isset( $v['impact']['cvss']['score'] ) && is_numeric( $v['impact']['cvss']['score'] ) ? (float) $v['impact']['cvss']['score'] : 0;
		if ( $score > 0 && $score <= 10 ) {
			return $score;
		}
		$names = isset( $v['source'] ) && is_array( $v['source'] ) ? implode( ' ', array_filter( array_column( $v['source'], 'name' ), 'is_string' ) ) : '';
		if ( preg_match( '~code (execution|injection)|file (upload|deletion|inclusion)|privilege escalation|authentication bypass|account takeover|object injection|sql injection|backdoor~i', $names ) ) {
			return 9.0;
		}
		return 5.0;
	}

	/**
	 * Has this version no known hole of its own? For the version that is going to be installed, so stricter than judge(): when nobody has
	 * solved a hole yet, every later version has it too. // lane 157
	 *
	 * @param string $key     Such as plugin/contact-form-7.
	 * @param string $version Version.
	 * @return bool|null Null = nobody knows, there is no fresh answer of the list.
	 */
	public static function clean( $key, $version ) {
		$all = self::kept();
		if ( ! isset( $all[ $key ]['holes'] ) || $all[ $key ]['time'] <= time() - self::OLD || empty( $all[ $key ]['known'] ) ) {
			return null;
		}
		foreach ( $all[ $key ]['holes'] as $hole ) {
			$open = $hole[2] && false !== $hole[0] ? ( ! $hole[0] || self::cmp( $version, $hole[0][0], $hole[0][1] ) ) : self::in( $version, $hole );
			if ( $open ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * One end of a range.
	 *
	 * @param array  $o    operator of the list.
	 * @param string $side min or max.
	 * @param array  $can  Operators that make sense on this side.
	 * @return array|null|false Version and operator, null = open, false = cannot be read.
	 */
	private static function end( $o, $side, $can ) {
		$version = isset( $o[ $side . '_version' ] ) && is_scalar( $o[ $side . '_version' ] ) ? trim( (string) $o[ $side . '_version' ] ) : '';
		$how     = isset( $o[ $side . '_operator' ] ) ? $o[ $side . '_operator' ] : '';
		if ( '' === $version ) {
			return null;
		}
		return preg_match( '~^v?\d[\w.+-]{0,39}$~', $version ) && in_array( $how, $can, true ) ? array( $version, $how ) : false;
	}

	/**
	 * What wordpress.org knows about a plugin.
	 *
	 * @param string $slug Folder.
	 * @return array|null state (open, closed, none), name, version, changed, since, why. Null = no useful answer.
	 */
	private static function from_org( $slug ) {
		$off = '';
		foreach ( array( 'sections', 'versions', 'reviews', 'screenshots', 'banners', 'icons', 'ratings', 'contributors' ) as $f ) {
			$off .= '&request%5Bfields%5D%5B' . $f . '%5D=0';
		}
		list( $code, $json ) = self::get( self::ORG . '?action=plugin_information&request%5Bslug%5D=' . rawurlencode( $slug ) . $off );
		$text                = static function ( $k ) use ( $json ) {
			return isset( $json[ $k ] ) && is_string( $json[ $k ] ) ? substr( wp_strip_all_tags( html_entity_decode( $json[ $k ], ENT_QUOTES ) ), 0, 200 ) : '';
		};
		if ( 'Plugin not found.' === $text( 'error' ) && 404 === $code ) {
			return array( 'state' => 'none' );
		}
		if ( $slug !== $text( 'slug' ) ) {
			return null;
		}
		if ( 'closed' === $text( 'error' ) || ! empty( $json['closed'] ) ) {
			return array( 'state' => 'closed', 'name' => $text( 'name' ), 'since' => $text( 'closed_date' ), 'why' => $text( 'reason' ), 'say' => $text( 'reason_text' ) );
		}
		if ( 200 !== $code || '' === $text( 'version' ) ) {
			return null;
		}
		return array( 'state' => 'open', 'name' => $text( 'name' ), 'version' => $text( 'version' ), 'changed' => (int) strtotime( $text( 'last_updated' ) ) );
	}

	/**
	 * Is the plugin in this folder the one that wordpress.org has under this name, and are its numbers the same ones?
	 *
	 * @param array      $x   Thing.
	 * @param array|null $org Answer of wordpress.org.
	 * @return string same, paid (other numbers that we can read), other (cannot be compared), unknown (not asked yet).
	 */
	private static function numbers( $x, $org ) {
		if ( 'plugin' !== $x['kind'] ) {
			return $x['org'] && $x['new'] && self::cmp( $x['version'], $x['new'], 'gt' ) ? 'other' : 'same';
		}
		if ( ! $org && ! $x['org'] ) {
			return 'unknown';
		}
		if ( $org && 'none' === $org['state'] ) {
			return 'same'; // Only sold by its maker, so the list means this one.
		}
		$newest = self::newest( $x, $org );
		$ours   = $x['org'] || ( ! $x['other'] && self::same_name( $x['name'], $org['name'] ) );
		if ( $ours && ( '' === $newest || ! self::cmp( $x['version'], $newest, 'gt' ) ) ) {
			return 'same';
		}
		return isset( self::PAID[ $x['slug'] ] ) && '' !== $newest && (int) $x['version'] === (int) $newest + self::PAID[ $x['slug'] ] ? 'paid' : 'other';
	}

	/**
	 * Newest version on wordpress.org.
	 *
	 * @param array      $x   Thing.
	 * @param array|null $org Answer of wordpress.org.
	 * @return string Empty = not known.
	 */
	private static function newest( $x, $org ) {
		$a = $x['org'] ? $x['new'] : '';
		$b = isset( $org['version'] ) ? $org['version'] : '';
		return '' === $a || ( '' !== $b && self::cmp( $b, $a, 'gt' ) ) ? $b : $a;
	}

	/**
	 * The same name? Only letters and numbers count.
	 *
	 * @param string $a Name.
	 * @param string $b Name.
	 * @return bool
	 */
	private static function same_name( $a, $b ) {
		$plain = static function ( $name ) {
			return (string) preg_replace( '~[^\p{L}\p{N}]+~u', '', strtolower( html_entity_decode( (string) $name, ENT_QUOTES ) ) );
		};
		return '' !== $plain( $a ) && $plain( $a ) === $plain( $b );
	}

	/**
	 * Compare two versions. 5.0, 5.0.0 and 5.0+build7 are the same, and 5.0.0-RC1 comes before them.
	 *
	 * @param string $a   Version.
	 * @param string $b   Version.
	 * @param string $how Operator.
	 * @return bool
	 */
	public static function cmp( $a, $b, $how ) {
		$bare = static function ( $v ) {
			// Only the zeros at the end of the number itself, also when a word such as -RC1 follows.
			return preg_replace( '~^(\d+(?:\.\d+)*?)(?:\.0+)+(?![\d.]*\d)~', '$1', ltrim( trim( strtok( $v . '+', '+' ) ), 'vV' ) );
		};
		return version_compare( $bare( $a ), $bare( $b ), $how );
	}

	/**
	 * Is this version in the range of a hole?
	 *
	 * @param string $version Version.
	 * @param array  $hole    Of the kept answer.
	 * @return bool|null Null = the list does not say which versions.
	 */
	private static function in( $version, $hole ) {
		list( $min, $max, $unfixed ) = $hole;
		if ( false === $min || false === $max || ( null === $min && null === $max && ! $unfixed ) ) {
			return null;
		}
		return ( ! $min || self::cmp( $version, $min[0], $min[1] ) ) && ( ! $max || self::cmp( $version, $max[0], $max[1] ) );
	}

	/**
	 * Compare everything on this website with the kept answers.
	 *
	 * @return array Things, each with state: hit, ok, unlisted, private (never asked), numbers, unclear, unasked. A hit also has fix (version
	 *               that solves it, empty = none), after (true = only a version after that one), ids, danger and org.
	 */
	public static function compare() {
		$all = self::kept();
		$out = array();
		foreach ( self::things() as $x ) {
			$list = isset( $all[ $x['key'] ] ) && $all[ $x['key'] ]['time'] > time() - self::OLD ? $all[ $x['key'] ] : null;
			$out[] = array_merge( $x, self::judge( $x, $list, self::org( $x, $all ) ) );
		}
		return $out;
	}

	/**
	 * The kept answer of wordpress.org about a plugin.
	 *
	 * @param array $x   Thing.
	 * @param array $all Kept answers.
	 * @return array|null
	 */
	private static function org( $x, $all ) {
		$key = 'org/' . $x['slug'];
		return 'plugin' === $x['kind'] && isset( $all[ $key ] ) && $all[ $key ]['time'] > time() - self::OLD_ORG ? $all[ $key ] : null;
	}

	/**
	 * Does this version have a known hole?
	 *
	 * @param array      $x    Thing.
	 * @param array|null $list Answer of the list.
	 * @param array|null $org  Answer of wordpress.org.
	 * @return array state, and for a hit: fix, after, ids.
	 */
	private static function judge( $x, $list, $org ) {
		if ( ! $x['ask'] ) {
			return array( 'state' => 'core' === $x['kind'] ? 'unclear' : 'private' );
		}
		if ( ! $list ) {
			return array( 'state' => 'unasked' );
		}
		if ( ! $list['known'] ) {
			return array( 'state' => 'unlisted' );
		}
		if ( ! preg_match( '~^v?\d~i', $x['version'] ) ) {
			return array( 'state' => 'unclear' );
		}
		if ( 'core' === $x['kind'] ) {
			$ids = array_values( array_filter( array_column( $list['holes'], 3 ) ) );
			return $list['holes'] ? array( 'state' => 'hit', 'fix' => '', 'after' => false, 'ids' => $ids, 'danger' => 0 ) : array( 'state' => 'ok' );
		}
		$how = self::numbers( $x, $org );
		if ( 'unknown' === $how ) {
			return array( 'state' => 'unasked' );
		}
		$newest = self::newest( $x, $org );
		$up     = 'paid' === $how ? self::PAID[ $x['slug'] ] : 0;
		$free   = $x['version'];
		if ( $up ) {
			// 2.26.16.5 is the free 1.26.16.
			$part = array_slice( explode( '.', $x['version'] ), 0, 3 );
			$free = implode( '.', array( (int) $part[0] - $up ) + $part );
		}
		$found = array();
		$dim   = false;
		foreach ( $list['holes'] as $hole ) {
			// A range that starts above everything on wordpress.org can only mean the paid version.
			$paid = 'same' !== $how && $hole[0] && '' !== $newest && self::cmp( $hole[0][0], $newest, 'gt' );
			if ( 'other' === $how && ! $paid ) {
				continue;
			}
			$in  = self::in( $paid ? $x['version'] : $free, $hole );
			$dim = $dim || null === $in;
			if ( $in ) {
				$found[] = array( $hole, $paid ? 0 : $up );
			}
		}
		if ( ! $found ) {
			return array( 'state' => 'other' === $how ? 'numbers' : ( $dim ? 'unclear' : 'ok' ) );
		}
		$fix   = '0';
		$after = false;
		$none  = false;
		$ids   = array();
		$bad   = 0; // lane update
		foreach ( $found as $f ) {
			list( $hole, $plus ) = $f;
			$ids[] = $hole[3];
			$bad   = max( $bad, isset( $hole[4] ) ? $hole[4] : 5.0 );
			if ( $hole[2] || ! $hole[1] ) {
				$none = true;
				continue;
			}
			$need = $plus ? preg_replace_callback( '~^\d+~', static function ( $m ) use ( $plus ) {
				return (string) ( (int) $m[0] + $plus );
			}, $hole[1][0] ) : $hole[1][0];
			$then = 'lt' !== $hole[1][1];
			if ( self::cmp( $need, $fix, 'gt' ) || ( $then && self::cmp( $need, $fix, 'eq' ) ) ) {
				$fix   = $need;
				$after = $then;
			}
		}
		return array( 'state' => 'hit', 'fix' => $none ? '' : $fix, 'after' => ! $none && $after, 'ids' => array_values( array_unique( array_filter( $ids ) ) ), 'danger' => $bad );
	}

	/**
	 * Plugins that wordpress.org has closed, or that nobody changed for years.
	 *
	 * @return array closed and old: things with org. unasked: names. fine: number.
	 */
	public static function alone() {
		$all = self::kept();
		$out = array( 'closed' => array(), 'old' => array(), 'unasked' => array(), 'fine' => 0 );
		foreach ( self::things() as $x ) {
			if ( 'plugin' !== $x['kind'] || ! $x['ask'] ) {
				continue;
			}
			$org = self::org( $x, $all );
			if ( ! $org ) {
				$out['unasked'][] = $x['name'];
				continue;
			}
			if ( 'none' === $org['state'] || $x['other'] ) {
				continue;
			}
			$same = $x['org'] || self::same_name( $x['name'], $org['name'] );
			if ( 'closed' === $org['state'] ) {
				$out['closed'][] = $x + array( 'info' => $org, 'same' => $same );
			} elseif ( $same && ! $org['changed'] ) {
				$out['unasked'][] = $x['name'];
			} elseif ( $same && $org['changed'] < time() - self::LEFT ) {
				$out['old'][] = $x + array( 'info' => $org, 'same' => true );
			} elseif ( $same ) {
				++$out['fine'];
			}
		}
		return $out;
	}

	/**
	 * Time of the newest answer of a server.
	 *
	 * @param string $which list or org.
	 * @return int 0 = never.
	 */
	public static function last( $which ) {
		$last = 0;
		foreach ( self::kept() as $key => $one ) {
			if ( ( 'org' === $which ) === ( 0 === strpos( $key, 'org/' ) ) ) {
				$last = max( $last, $one['time'] );
			}
		}
		return $last;
	}
}
