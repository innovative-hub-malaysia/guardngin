<?php
/**
 * Every visit comes over https. Two changes, in two nights, each tested on the website: first the addresses in the settings
 * of WordPress start with https, then http leads there with a rule in the .htaccess of the public folder.
 *
 * What can go wrong here takes the whole website away: a rule that sends https to https again and again, because a proxy
 * before the server (Cloudflare "Flexible") brings every visit over http. So the rule believes every sign of https that such
 * a proxy sends, it is tried in a folder of its own first, and all questions go the way of a visitor from outside.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

// Loaded late: in the request that updates GuardNgin itself, the version of before has started and does not know it.
require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-rocket-lists.php';

/**
 * Class GuardNgin_Https
 */
class GuardNgin_Https {

	/** Option: time = last change, home and siteurl = the addresses before it. */
	const STATE = 'guardngin_https';

	/** Option: a change of the addresses that is not proven yet. */
	const OPEN = 'guardngin_https_open';

	const MARK = 'GuardNgin https';

	/**
	 * Yoast SEO and Rank Math keep ready sitemaps, for a day and longer. The one of WordPress is made new each time. Not
	 * WPSEO_Sitemaps_Cache::clear(): that one waits for the end of the request, and the test comes before it.
	 */
	const SITEMAPS = array( 'WPSEO_Sitemaps_Cache_Validator', 'RankMath\\Sitemap\\Cache' );

	const FILES = 'Only files such as images still open with http too, because the server sends them before it reads a rule. The pages ask for them with https.';

	/** Days that the certificate must be valid. Many hosts renew one of 90 days late, but none in the last week. */
	const DAYS = 8;

	/** Where the name leads to, for the tests: gets the name, gives array( addresses from outside, address on this server ). @var callable|null */
	public static $dns = null;

	/** Name => address that is asked, empty = as the server finds it, null = it cannot be said. @var array */
	private static $way = array();

	/** Does the name with www, or the one without, lead here too? See certificate(). @var bool */
	private static $both = false;

	/** An address with http that a page from a cache still tells. See after(). @var string */
	private static $old_page = '';

	/** Do files still open with http, although the pages lead to https? See proof(). @var bool */
	private static $files = false;

	/** Result of ssl() in this request. @var array|null */
	private static $ssl = null;

	/** Key of the change of the addresses that this process makes. @var string */
	private static $mine = '';

	// ---------------------------------------------------------------- The addresses.

	/**
	 * The name of the website.
	 *
	 * @return string
	 */
	private static function host() {
		return strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
	}

	/**
	 * The same name with www, or without.
	 *
	 * @return string
	 */
	private static function other() {
		return 0 === strpos( self::host(), 'www.' ) ? substr( self::host(), 4 ) : 'www.' . self::host();
	}

	/**
	 * An address with https, or with http.
	 *
	 * @param string $url Address.
	 * @param string $as  Scheme.
	 * @return string
	 */
	private static function with_scheme( $url, $as = 'https' ) {
		return preg_replace( '~^https?://~i', $as . '://', (string) $url );
	}

	/**
	 * Do both addresses start with https?
	 *
	 * @return bool
	 */
	public static function is_on() {
		return 0 === stripos( (string) get_option( 'home' ), 'https://' ) && 0 === stripos( (string) get_option( 'siteurl' ), 'https://' );
	}

	/**
	 * When did GuardNgin change something here?
	 *
	 * @return int Time, 0 = never.
	 */
	public static function since() {
		$all = get_option( self::STATE );
		return is_array( $all ) && ! empty( $all['time'] ) ? (int) $all['time'] : 0;
	}

	/**
	 * Remember a change.
	 *
	 * @param array $new home and siteurl from before.
	 */
	private static function remember( $new = array() ) {
		$all = get_option( self::STATE );
		update_option( self::STATE, array_merge( is_array( $all ) ? $all : array(), $new, array( 'time' => time() ) ), false );
	}

	// ---------------------------------------------------------------- The way from outside.

	/**
	 * Which address must be asked, so that the question goes the way of a visitor? A server can find its own name in a
	 * list of its own, and then the question never passes the proxy before it.
	 *
	 * @param string $host Name.
	 * @return string|null Address, empty = as the server finds it. Null = it cannot be said.
	 */
	private static function way( $host ) {
		if ( ! array_key_exists( $host, self::$way ) ) {
			if ( self::$dns ) {
				list( $out, $here ) = call_user_func( self::$dns, $host );
			} else {
				// Without an answer the point itself says that it could not be tested.
				list( $list, $here ) = GuardNgin_Sight::aside(
					static function () use ( $host ) {
						return array( GuardNgin_Sight::ask( 'dns_get_record', $host, DNS_A ), (string) GuardNgin_Sight::ask( 'gethostbyname', $host ) );
					}
				);
				$out = is_array( $list ) ? array_column( $list, 'ip' ) : array();
			}
			$public = static function ( $ip ) {
				return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
			};
			$out    = array_values( array_filter( $out, $public ) );
			if ( $out ) {
				self::$way[ $host ] = in_array( $here, $out, true ) ? '' : $out[0];
			} else {
				self::$way[ $host ] = $public( $here ) ? '' : null;
			}
		}
		return self::$way[ $host ];
	}

	/**
	 * For one question: go the way from outside.
	 *
	 * @param resource|CurlHandle $handle Question.
	 */
	public static function pin( $handle ) {
		$list = array();
		foreach ( self::$way as $host => $ip ) {
			if ( $ip ) {
				$list[] = $host . ':80:' . $ip;
				$list[] = $host . ':443:' . $ip;
			}
		}
		$list && curl_setopt( $handle, CURLOPT_RESOLVE, $list ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Do something with all questions going the way from outside, and with the limit in time of a change.
	 *
	 * @param callable $do  Work.
	 * @param string   $fix A change that can need several requests: see GuardNgin_Htaccess::work().
	 * @return mixed
	 */
	private static function outside( $do, $fix = '' ) {
		static $busy = false;
		if ( $busy ) {
			return $do(); // A part of a work that goes this way already.
		}
		$busy = true;
		self::$way   = array();
		self::$both  = false;
		self::$files = false;
		self::way( self::host() );
		add_action( 'http_api_curl', array( __CLASS__, 'pin' ) );
		try {
			return $fix ? GuardNgin_Htaccess::work( $fix, $do ) : GuardNgin_Htaccess::timed( $do );
		} finally {
			$busy = false;
			remove_action( 'http_api_curl', array( __CLASS__, 'pin' ) );
		}
	}

	/**
	 * Does https open with a certificate that browsers accept: right name, right time, signed by somebody they know? It does
	 * not matter if the addresses of the website start with https.
	 *
	 * @param bool $again Not the result of before in this request.
	 * @return array is = ok, bad, none (https does not open, http does) or unknown; days, why.
	 */
	public static function ssl( $again = false ) {
		if ( null === self::$ssl || $again ) {
			self::$ssl = self::outside(
				static function () {
					$url  = wp_parse_url( (string) get_option( 'home' ) );
					$safe = isset( $url['scheme'] ) && 'https' === strtolower( $url['scheme'] );
					$port = $safe && isset( $url['port'] ) ? (int) $url['port'] : 443;
					$r    = GuardNgin_Htaccess::ask( 'https://' . self::host() . ( 443 === $port ? '' : ':' . $port ) . '/' );
					$ip   = (string) self::way( self::host() );
					$out  = array( 'is' => 'unknown', 'days' => null, 'why' => '' );
					if ( $r['code'] ) {
						$days = call_user_func( GuardNgin_Headers::$days ? GuardNgin_Headers::$days : array( GuardNgin_Runner::load( 'security' ), 'ssl_days' ), self::host(), $port, $ip );
						return array( 'is' => 'ok', 'days' => $days ) + $out;
					}
					if ( self::is_untrusted( $r ) ) {
						return array( 'is' => 'bad', 'why' => call_user_func( array( GuardNgin_Runner::load( 'security' ), 'ssl_problem' ), self::host(), $port, $ip, $r['error'] ) ) + $out;
					}
					// Only when http opens it is https that is missing, and not the way from this server to itself. A website with
					// https in its address has it already.
					return ! $r['slow'] && ! $safe && GuardNgin_Htaccess::ask( 'http://' . self::host() . '/' )['code'] ? array( 'is' => 'none' ) + $out : $out;
				}
			);
		}
		return self::$ssl;
	}

	// ---------------------------------------------------------------- The rule.

	/**
	 * The lines. The new address is fixed, so nobody can lead a visitor to another website with it.
	 *
	 * Only GET and HEAD: a form or a payment service that sends its data over http gets no redirect, because it would
	 * arrive without the data. The timer of WordPress, xmlrpc.php and answers of payment services (wc-api) stay open too.
	 *
	 * @return array
	 */
	public static function lines() {
		$bare = preg_quote( preg_replace( '~^www\.~', '', self::host() ) );
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$',
			'RewriteCond %{HTTP_HOST} ^(www\.)?' . $bare . '(:80)?$ [NC]',
			// The line as it was sent. The rules of WordPress make /index.php of these, and then the server starts again here.
			'RewriteCond %{THE_REQUEST} !^\S+\s+(https?://[^/\s]+)?/+(\.well-known/|wp-cron\.php|xmlrpc\.php|wc-api/) [NC]',
			'RewriteCond %{THE_REQUEST} ![?&]wc-api= [NC]',
			// Each of these says that the visitor has https already.
			'RewriteCond %{HTTPS} !^(on|1)$ [NC]',
			'RewriteCond %{SERVER_PORT} !^443$',
			'RewriteCond %{HTTP:X-Forwarded-Proto} !https [NC]',
			'RewriteCond %{HTTP:X-Forwarded-Protocol} !https [NC]',
			'RewriteCond %{HTTP:X-Forwarded-Scheme} !https [NC]',
			'RewriteCond %{HTTP:X-Url-Scheme} !https [NC]',
			'RewriteCond %{HTTP:X-Forwarded-Ssl} !^(on|1)$ [NC]',
			'RewriteCond %{HTTP:Front-End-Https} !^(on|1)$ [NC]',
			'RewriteCond %{HTTP:X-Forwarded-Port} !443',
			'RewriteCond %{HTTP:CloudFront-Forwarded-Proto} !https [NC]',
			'RewriteCond %{HTTP:CF-Visitor} !https [NC]',
			'RewriteCond %{HTTP:Forwarded} !proto="?https [NC]',
			// A proxy that does not say how the visitor came: no redirect.
			'RewriteCond %{HTTP:X-Forwarded-For} ^$ [OR]',
			'RewriteCond %{HTTP:X-Forwarded-Proto} http [NC]',
			'RewriteRule ^ https://' . self::host() . '%{REQUEST_URI} [R=301,L]',
			'</IfModule>',
		);
	}

	/**
	 * The own part of a content, with the line end after it.
	 *
	 * @param string $text Content.
	 * @return string Empty when there is none.
	 */
	private static function part( $text ) {
		return preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '[ \t]*\r?\n.*?^[ \t]*# END ' . self::MARK . '[ \t]*(\r?\n|\z)~ms', (string) $text, $m ) ? $m[0] : '';
	}

	/** The rule with its conditions. */
	const CORE = GuardNgin_Rules::HTTPS;

	/**
	 * Is the rule in the file?
	 *
	 * @return bool
	 */
	public static function has_rule() {
		return self::has_core( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) );
	}

	/**
	 * Is the last line of the rule in a content, whatever is around it?
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	public static function has_core( $text ) {
		return 1 === preg_match( '~^[ \t]*RewriteRule \^ https://[^\s%]*%\{REQUEST_URI\} \[R=301,L\][ \t]*\r?$~m', (string) $text );
	}

	/**
	 * Are the markers not one pair, or is there nothing of the rule between them any more?
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	public static function is_damaged( $text ) {
		$part = self::part( $text );
		$n    = '' === $part ? 0 : 1;
		return substr_count( $text, '# BEGIN ' . self::MARK ) !== $n || substr_count( $text, '# END ' . self::MARK ) !== $n || ( $n && ! preg_match( self::CORE, $part ) );
	}

	/**
	 * The content without the own part, or with it as the first one: the rules of WordPress and of the page cache end the
	 * work of the server, so a rule after them is never reached. Every other byte stays, also what somebody else wrote
	 * between the markers: then only the rule itself goes.
	 *
	 * @param string $text Content.
	 * @param bool   $on   With the rule?
	 * @return string
	 */
	public static function with( $text, $on ) {
		$old  = self::part( $text );
		$rest = array_diff( array_filter( array_map( 'trim', explode( "\n", (string) preg_replace( self::CORE, '', $old, 1 ) ) ) ), array( '# BEGIN ' . self::MARK, '<IfModule mod_rewrite.c>', 'RewriteEngine On', '</IfModule>', '# END ' . self::MARK ) );
		$text = '' === $old || $rest ? (string) preg_replace( self::CORE, '', $text, 1 ) : substr_replace( $text, '', strpos( $text, $old ), strlen( $old ) );
		$eol  = false !== strpos( $text, "\r\n" ) ? "\r\n" : "\n";
		return $on ? implode( $eol, array_merge( array( '# BEGIN ' . self::MARK ), self::lines(), array( '# END ' . self::MARK, '' ) ) ) . $text : $text;
	}

	/**
	 * Is there a rule of somebody else that has to do with https?
	 *
	 * @param string $text Content of the file.
	 * @return bool
	 */
	public static function foreign( $text ) {
		$text = preg_replace( '~^[ \t]*#.*$~m', '', self::with( (string) $text, false ) );
		// Conditions, and the rule that they belong to.
		preg_match_all( '~((?:^[ \t]*RewriteCond[^\n]*\n\s*)+)^[ \t]*RewriteRule[ \t]+\S+[ \t]+"?https:~mi', $text, $m );
		// Conditions that say "not https yet". One that only leads www to the other name and keeps http or https is no such rule.
		return (bool) preg_grep( '~HTTPS\}s?\s+"?(!=?\^?(on|1)|=?\^?off)|SERVER_PORT\}\s+"?(=?\^?80|!=?\^?443)|REQUEST_SCHEME\}\s+"?(=?\^?http\b|!)|(Proto|Protocol|Scheme|Visitor|Ssl)\}\s+"?(!|=?\^?http\b)~i', $m[1] );
	}

	/**
	 * Why can the rule not be written?
	 *
	 * @return string Reason, empty when it can.
	 */
	private static function blocked() {
		$text = GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		$why  = GuardNgin_Htaccess::blocked( GuardNgin_Headers::file() );
		if ( $why ) {
			return $why;
		}
		if ( null === $text ) {
			return 'There is no file .htaccess in the public folder.';
		}
		if ( GuardNgin_Lock::fresh( GuardNgin_Htaccess::OPEN ) ) {
			return 'An earlier change of the file .htaccess is not finished yet.';
		}
		if ( self::is_damaged( $text ) ) {
			return 'The markers "BEGIN GuardNgin https" and "END GuardNgin https" in the file .htaccess are not one pair.';
		}
		if ( "\xEF\xBB\xBF" === substr( $text, 0, 3 ) ) {
			return 'The file .htaccess starts with a hidden sign (BOM).';
		}
		return self::foreign( $text ) ? 'There is a rule for https of somebody else in the file .htaccess, so GuardNgin adds none.' : '';
	}

	// ---------------------------------------------------------------- What a page says.

	/**
	 * Files that a browser refuses on a page with https, because they come over http: scripts, styles, frames, fonts, and
	 * the addresses that scripts of this website ask. Pictures are not in the list: browsers ask for them over https.
	 *
	 * @param string $html Page or style.
	 * @param string $host Name of this website.
	 * @return array Addresses.
	 */
	public static function refused( $html, $host ) {
		$html = preg_replace( '~<!--.*?-->~s', '', (string) $html );
		$out  = array();
		preg_match_all( '~<(script|iframe|embed|object|link|form)\b[^>]*>~i', $html, $tags, PREG_SET_ORDER );
		foreach ( $tags as $tag ) {
			$name = strtolower( $tag[1] );
			$has  = GuardNgin_Attribute::all( $tag[0] ) + array( 'rel' => '', 'as' => '' );
			if ( 'link' === $name && ( ! preg_match( '~\b(stylesheet|preload|modulepreload|manifest)\b~i', $has['rel'] ) || 0 === stripos( $has['as'], 'image' ) ) ) {
				continue;
			}
			$key = array( 'link' => 'href', 'object' => 'data', 'form' => 'action' );
			$key = isset( $key[ $name ] ) ? $key[ $name ] : 'src';
			if ( isset( $has[ $key ] ) && preg_match( '~^\s*(http://[^\s>]+)~i', $has[ $key ], $m ) ) {
				$out[] = $m[1];
			}
		}
		// In styles: also the ones in a page. A link in a comment, for example to a licence, is no file.
		$css = false === strpos( $html, '<' ) ? $html : ( preg_match_all( '~<style\b[^>]*>(.*?)</style>~is', $html, $m ) ? implode( "\n", $m[1] ) : '' );
		$css = preg_replace( '~/\*.*?\*/~s', '', $css );
		preg_match_all( '~(?:@import\s+(?:url\()?|url\()\s*["\']?(http://[^"\'\s)]+)~i', $css, $m, PREG_SET_ORDER );
		foreach ( $m as $one ) {
			if ( 0 === stripos( $one[0], '@import' ) || preg_match( '~\.(woff2?|ttf|otf|eot)\b~i', $one[1] ) ) {
				$out[] = $one[1];
			}
		}
		preg_match_all( '~http:(?:\\\\?/){2}' . preg_quote( $host, '~' ) . '[^"\'\s]*?(?:admin-ajax\.php|wp-json)~i', $html, $m );
		return array_values( array_unique( array_merge( $out, str_replace( '\\/', '/', $m[0] ) ) ) );
	}

	/**
	 * Does a page tell search engines an address of this website with http? Looks at canonical, og:url and the schema.
	 *
	 * @param string $html Page.
	 * @return string Where and which one, empty when it does not.
	 */
	public static function told( $html ) {
		$own = 'http:(?:\\\\?/){2}(?:www\.)?' . preg_quote( preg_replace( '~^www\.~', '', self::host() ), '~' ) . '(?![\w.-])[^"\'\s>]*';
		preg_match_all( '~<(?:link|meta)\b[^>]*>~i', $html, $tags );
		foreach ( $tags[0] as $tag ) {
			$has = GuardNgin_Attribute::all( $tag ) + array( 'rel' => '', 'property' => '', 'href' => '', 'content' => '' );
			if ( preg_match( '~^(canonical|og:url)$~i', trim( $has['rel'] . $has['property'] ), $name ) && preg_match( '~^\s*(' . $own . ')~i', $has['href'] . $has['content'], $m ) ) {
				return strtolower( $name[1] ) . ' ' . $m[1];
			}
		}
		preg_match_all( '~<script\b[^>]*application/ld\+json[^>]*>(.*?)</script>~is', $html, $all );
		preg_match_all( '~"(?:@id|url)"\s*:\s*"(' . $own . ')~i', implode( "\n", $all[1] ), $m );
		foreach ( $m[1] as $url ) {
			// A picture has the address that is saved in the text of the page: see old_addresses(). It is not the page.
			if ( ! preg_match( '~\.(png|jpe?g|gif|webp|avif|svg|ico|pdf|mp4)\b~i', $url ) ) {
				return 'schema ' . str_replace( '\\/', '/', $url );
			}
		}
		return '';
	}

	/**
	 * What must be the same before and after: title, class of the page, and the names of the hidden keys in its forms.
	 *
	 * @param array $r Answer.
	 * @return array title, class, keys.
	 */
	private static function face( $r ) {
		preg_match_all( '~<input\s[^>]*(?:nonce|_wpcf7)[^>]*>~i', $r['body'], $keys );
		$keys = array_map(
			static function ( $tag ) {
				return (string) GuardNgin_Attribute::get( $tag, 'name' );
			},
			$keys[0]
		);
		$keys = array_unique( preg_grep( '~nonce|_wpcf7~i', $keys ) );
		sort( $keys );
		return array(
			'title' => preg_match( '~<title[^>]*>(.*?)</title>~is', $r['body'], $m ) ? trim( $m[1] ) : '',
			'class' => preg_match( '~<body\s[^>]*>~i', $r['body'], $m ) ? (string) GuardNgin_Attribute::get( $m[0], 'class' ) : '',
			'keys'  => $keys,
		);
	}

	/**
	 * Where does an answer lead?
	 *
	 * @param array $r Answer.
	 * @return string Address, empty when it leads nowhere.
	 */
	private static function to( $r ) {
		$to = GuardNgin_Htaccess::header( $r, 'location' );
		return $r['code'] >= 300 && $r['code'] < 400 && $to ? end( $to ) : '';
	}

	/**
	 * Go to an address as a visitor does, through at most three redirects. Each question has the time that is left: one call
	 * for the whole way would give a fourth of it to each step.
	 *
	 * @param string $url Address.
	 * @return array The last answer.
	 */
	private static function visit( $url ) {
		$look = array( __CLASS__, 'note' );
		$r    = GuardNgin_Htaccess::page( $url, $look, 0, true );
		for ( $n = 0; $n < 3 && preg_match( '~^https?://~i', self::to( $r ) ); $n++ ) {
			$r = GuardNgin_Htaccess::page( self::to( $r ), $look, 0, true );
		}
		return $r;
	}

	/**
	 * Everything that a page says about https, so that the page itself does not have to be kept.
	 *
	 * @param array $r Answer.
	 * @return array face, refused (files that a browser refuses), told (an address with http for search engines), files
	 *               (scheme of its own files), picture, styles (saved ones, at most two).
	 */
	public static function note( $r ) {
		$name = preg_quote( self::host(), '~' );
		preg_match( '~(https?):(?:\\\\?/){2}' . $name . '\\\\?/wp-(?:includes|content)\\\\?/~i', $r['body'], $files );
		preg_match( '~https?://' . $name . '/[^"\'\s()<>?&]+\.(?:png|jpe?g|webp|gif|svg)\b~i', $r['body'], $picture );
		preg_match_all( '~https://' . $name . '/[^"\'\s()<>?]*cache/[^"\'\s()<>?]+\.css\b~i', $r['body'], $styles );
		return array(
			'face'    => self::face( $r ),
			'refused' => array_slice( self::refused( $r['body'], self::host() ), 0, 20 ),
			'told'    => self::told( $r['body'] ),
			'files'   => $files ? strtolower( $files[1] ) : '',
			'picture' => $picture ? self::with_scheme( $picture[0] ) : '',
			'styles'  => array_slice( array_unique( $styles[0] ), 0, 2 ),
		);
	}

	/**
	 * Pages to test: home, another one, and one with a form.
	 *
	 * @return array Addresses with https.
	 */
	private static function pages() {
		global $wpdb;
		$all  = array_values( GuardNgin_Tools::sample_pages() );
		$out  = array( trailingslashit( (string) get_option( 'home' ) ) );
		$form = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type = 'page' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 1", '%contact-form-7%', '%et_pb_contact_form%', '%wpforms%', '%gravityform%', '%fluentform%' ) );
		$more = $form ? array( get_permalink( $form ) ) : array();
		foreach ( array_merge( array_slice( $all, 1, 1 ), $more ) as $url ) {
			$out[] = (string) $url;
		}
		$out = array_filter(
			array_map( array( __CLASS__, 'with_scheme' ), $out ),
			static function ( $url ) {
				return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === self::host();
			}
		);
		return array_values( array_unique( $out ) );
	}

	/**
	 * A page in a few words, for a person.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function name( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' === $path || '/' === $path ? 'the home page' : 'the page ' . $path;
	}

	// ---------------------------------------------------------------- Is the website ready for it?

	/**
	 * Reasons that need no question to the website.
	 *
	 * @return string Reason, empty when there is none.
	 */
	private static function person() {
		$home = wp_parse_url( (string) get_option( 'home' ) );
		$site = wp_parse_url( (string) get_option( 'siteurl' ) );
		if ( is_multisite() ) {
			return 'This is a network of websites. A person changes the addresses of each one, after a backup.';
		}
		if ( empty( $home['host'] ) || empty( $site['host'] ) || ! preg_match( '~^([a-z0-9-]+\.)+[a-z][a-z0-9-]+$~i', $home['host'] ) ) {
			return 'The address of this website is not a normal name.';
		}
		if ( isset( $home['port'] ) || isset( $site['port'] ) || trim( isset( $home['path'] ) ? $home['path'] : '', '/' ) || trim( isset( $site['path'] ) ? $site['path'] : '', '/' ) ) {
			return 'The website is in a folder or has a port in its address. GuardNgin does this only for a website at the top of its name.';
		}
		if ( strtolower( $home['host'] ) !== strtolower( $site['host'] ) ) {
			return 'The two addresses under Settings > General have different names. Both must be the same first.';
		}
		if ( GuardNgin_Tools::active( 'really-simple-ssl/rlrsssl-really-simple-ssl.php' ) || GuardNgin_Tools::active( 'really-simple-ssl-pro/really-simple-ssl-pro.php' ) ) {
			return 'The plugin Really Simple Security does this here. Finish it there, or switch that plugin off.';
		}
		if ( ! self::is_on() && ( defined( 'WP_HOME' ) || defined( 'WP_SITEURL' ) ) ) {
			$new = self::with_scheme( untrailingslashit( (string) get_option( 'home' ) ) );
			return "The addresses are fixed in the file wp-config.php. Change them there to: define( 'WP_HOME', '" . $new . "' ); define( 'WP_SITEURL', '" . $new . "' );";
		}
		return self::below() ? 'Another WordPress is in a folder of this website, and the rule would count for it too.' : '';
	}

	/**
	 * Is another WordPress in a folder below, at an address of this website?
	 *
	 * @return bool
	 */
	private static function below() {
		foreach ( GuardNgin_Sight::glob( dirname( GuardNgin_Headers::file() ) . '/*/wp-load.php' ) as $file ) {
			// A folder with the name of a domain is a website of its own name. The rule only counts for this one.
			if ( trailingslashit( wp_normalize_path( ABSPATH ) ) !== trailingslashit( wp_normalize_path( dirname( $file ) ) ) && ! preg_match( '~\.[a-z]{2,}$~i', basename( dirname( $file ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Did this question end with a problem of the certificate?
	 *
	 * @param array $r Answer.
	 * @return bool
	 */
	private static function is_untrusted( $r ) {
		return ! $r['code'] && preg_match( '~cURL error (51|60)\b|certificate~i', $r['error'] );
	}

	/**
	 * The certificate, for both names.
	 *
	 * @param string $title Title of the home page.
	 * @return string|null Reason, empty when everything is right. Null = it cannot be said.
	 */
	private static function certificate( $title ) {
		$host = self::host();
		$days = GuardNgin_Steps::step(
			'certificate',
			static function () use ( $host ) {
				return call_user_func( GuardNgin_Headers::$days ? GuardNgin_Headers::$days : array( GuardNgin_Runner::load( 'security' ), 'ssl_days' ), $host, 443, (string) self::way( $host ) );
			},
			9
		);
		if ( null === $days ) {
			return null;
		}
		if ( $days < self::DAYS ) {
			return 'The SSL certificate ends in less than ' . self::DAYS . ' days. It should renew by itself first.';
		}
		self::$both = self::leads_here( $title );
		if ( ! self::$both ) {
			return '';
		}
		$r = GuardNgin_Htaccess::page( 'https://' . self::other() . '/' );
		if ( self::is_untrusted( $r ) ) {
			return 'The SSL certificate is not valid for ' . self::other() . ', and this name leads here too.';
		}
		return $r['code'] ? '' : null;
	}

	/**
	 * Does the other name, with or without www, lead to this website?
	 *
	 * @param string $title Title of the home page.
	 * @return bool
	 */
	private static function leads_here( $title ) {
		if ( null === self::way( self::other() ) ) {
			return false; // There is no such name.
		}
		$r = GuardNgin_Htaccess::page( 'http://' . self::other() . '/', array( __CLASS__, 'note' ) );
		return 200 === $r['code'] ? $r['say']['face']['title'] === $title : strtolower( (string) wp_parse_url( self::to( $r ), PHP_URL_HOST ) ) === self::host();
	}

	/**
	 * Does PHP know that a visitor has https? When it does not, wp-admin leads to itself for ever.
	 *
	 * @param string $files Scheme of its own files on the home page with https, see note().
	 * @return string|null Reason, empty when it does. Null = it cannot be said.
	 */
	private static function is_seen( $files ) {
		$r = GuardNgin_Htaccess::page(
			self::with_scheme( wp_login_url() ),
			static function ( $r ) {
				preg_match_all( '~<form\s[^>]*>~i', $r['body'], $all );
				foreach ( $all[0] as $tag ) {
					if ( preg_match( '~^(https?):~i', (string) GuardNgin_Attribute::get( $tag, 'action' ), $m ) ) {
						return strtolower( $m[1] );
					}
				}
				return '';
			}
		);
		// The login page can be hidden here. WordPress writes the addresses of its own files in the same way.
		$is = 200 === $r['code'] && $r['say'] ? $r['say'] : $files;
		if ( strtok( self::to( $r ), '?' ) === strtok( self::with_scheme( wp_login_url() ), '?' ) ) {
			$is = 'http'; // WordPress asks for https on a visit with https.
		}
		if ( ! $is ) {
			return null;
		}
		return 'https' === $is ? '' : 'PHP on this server does not see that a visitor comes with https. That happens behind a proxy, for example Cloudflare with the setting Flexible, and then wp-admin would lead to itself again and again. At Cloudflare choose SSL/TLS > Full (strict).';
	}

	/**
	 * Look at the pages with https and with http. This only looks.
	 *
	 * @return array|string|bool|null What they are like now (pages, picture, http, files), a reason against the change, true =
	 *                                all right until now, but a check has no time for the rest, null = it cannot be said.
	 */
	private static function survey() {
		if ( null === self::way( self::host() ) ) {
			return 'The server does not find this website from outside, so nothing can be tested the way that a visitor comes. Ask the hosting company to check the DNS of the domain, and that this server finds its public address.';
		}
		$was   = array( 'pages' => array(), 'picture' => '', 'http' => 0 );
		$pages = GuardNgin_Steps::step(
			'pages',
			static function () {
				return self::pages();
			}
		);
		foreach ( $pages as $n => $url ) {
			$no = self::compare( $url, $was );
			if ( '' === $no && ! $n ) {
				$no = self::is_seen( $was['files'] );
				$no = '' === $no ? self::certificate( $was['pages'][ $url ]['title'] ) : $no;
			}
			$no = self::slow_or( $no );
			if ( null === $no && ! GuardNgin_Steps::is_on() && GuardNgin_Htaccess::left() < GuardNgin_Htaccess::ASK ) {
				return true; // The change looks at everything again, with as many requests as it needs.
			}
			if ( '' !== $no ) {
				return $no;
			}
		}
		return $was;
	}

	/**
	 * Everything that must be right before the addresses change.
	 *
	 * @return array See survey(), and way. Or ok and message: then nothing is changed.
	 */
	public static function before() {
		$no = self::is_on() ? 'Both addresses start with https already.' : self::person();
		if ( ! $no && ! function_exists( 'wp_update_urls_to_https' ) ) {
			$no = 'This WordPress is too old.';
		}
		if ( ! $no && ! self::finished() ) {
			return self::say( 'busy' );
		}
		$was = $no ? $no : self::survey();
		if ( null === $was ) {
			return self::say( 'unsure' );
		}
		if ( is_string( $was ) ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $was, 'later' => 1 );
		}
		// Is it really the same folder, and not a website that looks like this one? A file with a random word knows it.
		$same = GuardNgin_Htaccess::try_lines(
			array(),
			null,
			static function ( $url, $word ) {
				$r = GuardNgin_Htaccess::page( self::with_scheme( $url ), self::has_word( $word ) );
				return 200 === $r['code'] && $r['say'] ? true : ( $r['code'] ? false : null );
			}
		);
		if ( ! $same ) {
			return null === $same ? self::say( 'unsure' ) : array( 'ok' => false, 'message' => 'Nothing was changed. With https the server shows another folder than with http.', 'later' => 6 );
		}
		return array( 'way' => self::$way ) + $was;
	}

	/**
	 * A slow website is the reason that a person must know, also when it gave no answer because of that.
	 *
	 * @param string|null $no Reason until now.
	 * @return string|null
	 */
	private static function slow_or( $no ) {
		$slow = $no ? '' : GuardNgin_Steps::too_slow();
		return $slow ? $slow : $no;
	}

	/**
	 * Is a text file exactly this word?
	 *
	 * @param string $word Word.
	 * @return callable Gets the answer.
	 */
	private static function has_word( $word ) {
		return static function ( $r ) use ( $word ) {
			return trim( $r['body'] ) === $word;
		};
	}

	/**
	 * Is a page the same with https and with http?
	 *
	 * @param string $url Address with https.
	 * @param array  $was What was seen: this page comes into it, and from the first one, the home page, files and picture, see note().
	 * @return string|null Reason against the change, empty when everything is right. Null = it cannot be said.
	 */
	private static function compare( $url, &$was ) {
		$look = array( __CLASS__, 'note' );
		$safe = GuardNgin_Htaccess::page( $url, $look );
		if ( self::is_untrusted( $safe ) ) {
			return 'There is no valid SSL certificate for ' . self::host() . '.';
		}
		if ( ! $safe['code'] ) {
			return null;
		}
		$to = self::to( $safe );
		if ( $to ) {
			return 0 === stripos( $to, 'http://' ) ? 'With https ' . self::name( $url ) . ' leads back to http.' : 'With https ' . self::name( $url ) . ' leads to another address.';
		}
		if ( 200 !== $safe['code'] ) {
			return 'With https ' . self::name( $url ) . ' answers ' . $safe['code'] . '.';
		}
		foreach ( $safe['say']['refused'] as $bad ) {
			if ( strtolower( (string) wp_parse_url( $bad, PHP_URL_HOST ) ) !== self::host() ) {
				return 'A browser would refuse a file on ' . self::name( $url ) . ', because it comes with http from another website: ' . $bad . '.';
			}
		}
		$plain = GuardNgin_Htaccess::page( self::with_scheme( $url, 'http' ), $look );
		if ( 200 === $plain['code'] ) {
			if ( $plain['say']['face'] !== $safe['say']['face'] || '' === $safe['say']['face']['title'] ) {
				return 'With https ' . self::name( $url ) . ' is not the same as with http.';
			}
			$was['http'] = 200;
		} elseif ( 0 !== stripos( self::to( $plain ), 'https://' ) ) {
			return null;
		}
		if ( ! $was['pages'] ) {
			$was['files']   = $safe['say']['files'];
			$was['picture'] = $safe['say']['picture'];
		}
		$was['pages'][ $url ] = $safe['say']['face'];
		return '';
	}

	// ---------------------------------------------------------------- The addresses.

	/**
	 * Is the website as good as before, now that its addresses start with https?
	 *
	 * @param array $was See before().
	 * @return string|null Reason against it, empty when everything is right. Null = it cannot be said.
	 */
	private static function after( $was ) {
		$look   = array( __CLASS__, 'note' );
		$styles = array();
		foreach ( $was['pages'] as $url => $face ) {
			$r = GuardNgin_Htaccess::page( $url, $look );
			if ( ! $r['code'] ) {
				return null;
			}
			if ( 200 !== $r['code'] ) {
				return ucfirst( self::name( $url ) ) . ( self::to( $r ) ? ' leads to another address.' : ' answers ' . $r['code'] . '.' );
			}
			if ( $r['say']['face'] !== $face ) {
				return ucfirst( self::name( $url ) ) . ' is not the same as before.';
			}
			$bad = $r['say']['refused'];
			if ( $bad ) {
				return 'A browser would refuse a file on ' . self::name( $url ) . ', because its address still starts with http: ' . $bad[0] . '.';
			}
			$told = $r['say']['told'];
			if ( $told ) {
				return ucfirst( self::name( $url ) ) . ' still tells search engines the address with http: ' . $told . '. Look at this page in the SEO plugin.';
			}
			$styles = array_merge( $styles, $r['say']['styles'] );
		}
		foreach ( array_slice( array_unique( $styles ), 0, 2 ) as $url ) {
			$r   = GuardNgin_Htaccess::page( $url, $look );
			$bad = 200 === $r['code'] ? $r['say']['refused'] : array();
			if ( $bad ) {
				return 'A browser would refuse a font or style, because its address still starts with http: ' . $bad[0] . '.';
			}
		}
		if ( $was['picture'] && 200 !== GuardNgin_Htaccess::page( $was['picture'] )['code'] ) {
			return 'An image does not open: ' . $was['picture'] . '.';
		}
		$login = GuardNgin_Htaccess::page( self::with_scheme( wp_login_url() ) );
		if ( $login['code'] >= 500 ) {
			return 'The login page answers ' . $login['code'] . '.';
		}
		$admin = GuardNgin_Htaccess::page( self::with_scheme( admin_url() ) );
		if ( ! $login['code'] || ! $admin['code'] ) {
			return null;
		}
		foreach ( array( $login, $admin ) as $n => $r ) {
			// To the login page is right. To the same page again is a loop.
			$to = self::to( $r );
			if ( $to && (string) wp_parse_url( $to, PHP_URL_PATH ) === (string) wp_parse_url( $n ? admin_url() : wp_login_url(), PHP_URL_PATH ) ) {
				return $n ? 'The administration leads to itself again and again.' : 'The login page leads to itself again and again.';
			}
		}
		$plain = self::visit( self::with_scheme( trailingslashit( (string) get_option( 'home' ) ), 'http' ) );
		// The page as a visitor gets it. GuardNgin cleared every cache that it knows.
		self::$old_page = $plain['say']['told'] ? $plain['say']['told'] : self::sitemap();
		return 200 === $plain['code'] ? '' : ( $plain['code'] ? 'With http the home page leads nowhere.' : null );
	}

	/**
	 * Both addresses start with https.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function addresses() {
		return self::outside(
			static function () {
				$was = GuardNgin_Steps::part( 'before', array( __CLASS__, 'before' ) );
				if ( isset( $was['ok'] ) ) {
					return $was;
				}
				self::$way = $was['way'];
				$old       = GuardNgin_Steps::step(
					'change',
					static function () {
						if ( GuardNgin_Steps::is_seldom() ) {
							return 'seldom';
						}
						if ( ! self::finished() ) {
							return 'busy'; // PHP stopped in this same step before. The old addresses come back first.
						}
						$old = array( 'home' => (string) get_option( 'home' ), 'siteurl' => (string) get_option( 'siteurl' ) );
						GuardNgin_Pace::ready(); // lane gentle: before the change, so that its first question comes at once.
						if ( ! self::begin( $old ) ) {
							return 'write';
						}
						if ( ! wp_update_urls_to_https() ) {
							self::back();
							return 'write';
						}
						self::clear();
						return $old + array( 'key' => self::$mine );
					},
					GuardNgin_Pace::need() + 3 + GuardNgin_Pace::wait() // lane slow
				);
				if ( ! is_array( $old ) ) {
					return self::say( $old );
				}
				$keep = self::kept();
				$ready = ! $keep && self::is_on(); // Proven already, and PHP stopped right after that.
				if ( ! $ready && ( ! $keep || $keep['key'] !== $old['key'] ) ) {
					return self::say( 'unsure' ); // The next step came too late, and the old addresses are back.
				}
				self::$mine = $ready ? '' : $old['key'];
				unset( $old['key'] );
				$bad = $ready ? '' : self::after( $was );
				if ( '' !== $bad ) {
					self::back();
					return $bad
						? array( 'ok' => false, 'message' => 'The addresses had https for a short time, and the old ones are back: ' . $bad, 'later' => 30 )
						: self::say( 'unsure' );
				}
				$new        = array( 'home' => (string) get_option( 'home' ), 'siteurl' => (string) get_option( 'siteurl' ) );
				self::$mine = '';
				delete_option( self::OPEN );
				self::remember( $old );
				GuardNgin_New_Address::changed( $old['home'], true ); // lane missing: the last step, in a new request.
				return array( 'ok' => true, 'message' => 'The addresses of the website start with https now. Tested on the website. Everybody who was logged in must log in once more.' . ( self::$old_page ? ' A cache before the website still holds an old page (' . self::$old_page . '). Clear the cache of the hosting company or of Cloudflare.' : '' ) . GuardNgin_Rocket_Lists::left( array( self::host(), self::other() ) ), 'old' => $old, 'new' => $new );
			},
			'https-address'
		);
	}

	/**
	 * Keep the old addresses until the new ones are proven.
	 *
	 * @param array $old home and siteurl.
	 * @return bool
	 */
	private static function begin( $old ) {
		self::$mine = wp_generate_password( 20, false );
		$keep       = $old + array( 'time' => (int) GuardNgin_Htaccess::now(), 'key' => self::$mine );
		update_option( self::OPEN, $keep, true );
		GuardNgin_Steps::open( self::$mine );
		return self::kept() === $keep;
	}

	/**
	 * The time of this request is over: see GuardNgin_Htaccess::hold().
	 *
	 * @return bool
	 */
	public static function hold() {
		self::$mine = '';
		return true;
	}

	/**
	 * A work ended before its proof: put its change back.
	 *
	 * @param string $key Key of its note.
	 */
	public static function drop( $key ) {
		$keep = self::kept();
		$keep && $keep['key'] === $key && self::back();
	}

	/** PHP stops in the middle, with an error or after its last second. */
	public static function end() {
		$keep = self::$mine ? self::kept() : null;
		if ( $keep && $keep['key'] === self::$mine ) {
			self::back();
		}
	}

	/**
	 * The addresses that are kept, from the database itself.
	 *
	 * @return array|null home, siteurl, time, key.
	 */
	private static function kept() {
		global $wpdb;
		$keep = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", self::OPEN ) ) );
		return is_array( $keep ) && isset( $keep['home'], $keep['siteurl'], $keep['time'], $keep['key'] ) ? $keep : null;
	}

	/**
	 * Put addresses back. One that somebody changed since then stays.
	 *
	 * @param array $old home and siteurl.
	 * @return bool Are they the old ones now?
	 */
	private static function restore( $old ) {
		$is = true;
		foreach ( array( 'home', 'siteurl' ) as $name ) {
			if ( get_option( $name ) === self::with_scheme( $old[ $name ] ) ) {
				update_option( $name, $old[ $name ] );
			}
			$is = $is && get_option( $name ) === $old[ $name ];
		}
		return $is;
	}

	/** The new addresses are not proven: the old ones come back. */
	private static function back() {
		$keep       = self::kept();
		self::$mine = '';
		if ( $keep ) {
			self::restore( $keep );
			self::clear();
		}
		delete_option( self::OPEN );
	}

	/**
	 * Is no earlier change open? One that a killed process left is put back first.
	 *
	 * @return bool
	 */
	private static function finished() {
		$keep = self::kept();
		if ( $keep && ( $keep['time'] > GuardNgin_Htaccess::now() - GuardNgin_Htaccess::WAIT || GuardNgin_Steps::holds( $keep['key'] ) ) ) {
			return false;
		}
		$keep && self::back();
		return true;
	}

	/** In the next request after PHP was killed: GuardNgin_Rules::finish(). */
	public static function finish() {
		if ( ! GuardNgin_Site::readonly() && self::finished() ) {
			delete_option( self::OPEN ); // Also one that says nothing.
		}
	}

	/**
	 * Saved sitemaps hold the old addresses.
	 *
	 * @return bool Is there a plugin that saves them?
	 */
	public static function new_sitemaps() {
		foreach ( self::sitemaps() as $class ) {
			try {
				call_user_func( array( $class, 'invalidate_storage' ) );
			} catch ( Throwable $e ) {
				GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
			}
		}
		return (bool) self::sitemaps();
	}

	/** Saved pages, styles and sitemaps hold the old addresses. */
	private static function clear() {
		self::new_sitemaps();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			GuardNgin_Rocket_Lists::clear( array( self::host(), self::other() ) ); // First: a page that is saved in between would get the old addresses again.
			GuardNgin_Fixes::do_rocket_bloat( true, false ); // Divi's files too. This change opens the pages itself.
			return;
		}
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'do_remove_static_resources' ) ) {
			ET_Core_PageResource::do_remove_static_resources( 'all', 'all' );
		}
		// LiteSpeed Cache and WP Fastest Cache listen to these, and nobody else does.
		do_action( 'litespeed_purge_all' );
		do_action( 'wpfc_clear_all_cache' );
		foreach ( array( 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache' ) as $name ) {
			function_exists( $name ) && $name();
		}
	}

	/**
	 * Plugins here that keep a sitemap.
	 *
	 * @return array Classes.
	 */
	private static function sitemaps() {
		return array_filter(
			self::SITEMAPS,
			static function ( $class ) {
				return is_callable( array( $class, 'invalidate_storage' ) );
			}
		);
	}

	/**
	 * Does a kept sitemap still give search engines an address with http?
	 *
	 * @return string The first one, empty when there is none, or no such sitemap.
	 */
	private static function sitemap() {
		if ( ! self::sitemaps() ) {
			return '';
		}
		$r = GuardNgin_Htaccess::page(
			trailingslashit( (string) get_option( 'home' ) ) . 'sitemap_index.xml',
			static function ( $r ) {
				return preg_match( '~<loc>\s*(?:<!\[CDATA\[)?\s*(http://' . preg_quote( self::host(), '~' ) . '/[^\s<\]]*)~i', $r['body'], $m ) ? 'sitemap ' . $m[1] : '';
			},
			1,
			true
		);
		return 200 === $r['code'] ? $r['say'] : '';
	}

	/**
	 * The result in words.
	 *
	 * @param string $why See GuardNgin_Htaccess::change(). refused = already in the folder for the trial.
	 * @return array ok, message.
	 */
	private static function say( $why ) {
		$all = array(
			'refused' => array( 'This server does not follow the rule as it should. GuardNgin tried it in a folder of its own, and did not touch the file .htaccess of the website.', 90 ),
			'deaf'    => array( 'The server does not follow the rule in the file .htaccess of the website. The old file is back.', 90 ),
			'error'   => array( 'The website was not as good as before with the rule. The old file .htaccess came back at once.', 90 ),
			'left'    => array( 'The website was not as good as before with the rule, and the old file .htaccess could not come back completely. GuardNgin tries again. See the point about .htaccess in Security.', 6 ),
			'write'   => array( 'WordPress could not save the change. Everything is as before.', 6 ),
			'busy'    => array( 'Another change of the same settings or of the file .htaccess is not finished yet. GuardNgin tries again later.', 1 ),
			'unsure'  => array( 'The website gave no clear answer to its own server, so everything is as before. GuardNgin tries again later.', 6 ),
			'seldom'  => array( GuardNgin_Htaccess::SELDOM, 6 ),
			'late'    => array( 'The server did not show in time that it reads a new file .htaccess, so nothing was changed. GuardNgin tries again later.', 6 ),
		);
		return array( 'ok' => false, 'message' => $all[ $why ][0], 'later' => $all[ $why ][1] ) + ( 'unsure' === $why ? array( 'unsure' => true ) : array() );
	}

	// ---------------------------------------------------------------- http leads to https.

	/**
	 * Does an address with http lead to the same address with https, in one step?
	 *
	 * @param string $url  Address with http.
	 * @param string $want Address with https, empty = the same.
	 * @return bool|string|null True, "no" = the page itself comes, "weak" = it leads there, but PHP does it, for example
	 *                          WordPress, or it is no lasting redirect, false = it leads somewhere else, null = no answer.
	 */
	private static function leads( $url, $want = '' ) {
		$r = GuardNgin_Htaccess::page( $url, null, 0, true );
		if ( ! $r['code'] ) {
			return null;
		}
		$to = self::to( $r );
		if ( '' === $to ) {
			return 'no';
		}
		$php = GuardNgin_Htaccess::header( $r, 'x-redirect-by' ) || preg_grep( '~php~i', GuardNgin_Htaccess::header( $r, 'x-powered-by' ) );
		if ( self::same_signs( $want ? $want : self::with_scheme( $url ) ) === self::same_signs( $to ) ) {
			return ! $php && in_array( $r['code'], array( 301, 308 ), true ) ? true : 'weak';
		}
		// The rule comes before PHP, so it does not matter to which page of this website PHP leads after it.
		return $php && 0 === stripos( $to, 'https://' . self::host() . '/' ) ? 'weak' : false;
	}

	/**
	 * A file of this website that needs no PHP, with http. Not a picture in uploads: when browsers get WebP copies there, that
	 * folder has rules of its own, and the server does not look at the ones above it.
	 *
	 * @return string Address.
	 */
	private static function file() {
		$url = GUARDNGIN_URL . 'assets/admin.css';
		return self::with_scheme( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === self::host() ? $url : includes_url( 'css/dashicons.min.css' ), 'http' );
	}

	/**
	 * The home page and another one with a question, with http.
	 *
	 * @param string $host Name of the website.
	 * @return array home => address, page => address when there is one.
	 */
	private static function two_pages( $host ) {
		$pages = GuardNgin_Steps::step(
			'page',
			static function () {
				return array_slice( GuardNgin_Tools::sample_pages(), 1, 1 );
			}
		);
		$list  = array( 'home' => "http://$host/" );
		if ( $pages && strtolower( (string) wp_parse_url( reset( $pages ), PHP_URL_HOST ) ) === $host ) {
			$list['page'] = add_query_arg( 'a', '1', self::with_scheme( reset( $pages ), 'http' ) );
		}
		return $list;
	}

	/**
	 * Do the pages with http lead to https of the same name, whoever does it, and to whatever page? HSTS waits for that.
	 *
	 * @param string $host Name of the website.
	 * @return bool
	 */
	public static function pages_lead( $host ) {
		foreach ( self::two_pages( $host ) as $url ) {
			if ( 0 !== stripos( self::to( GuardNgin_Htaccess::page( $url, null, 0, true ) ), "https://$host/" ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Does every visit with http lead to https? The home page alone does not say it: when it is a page of WordPress, WordPress
	 * leads it to the address in its settings, but no other page and no file.
	 *
	 * @param bool $ruled Is there a rule for it already? Then the pages count, whatever the file says.
	 * @return array is = true: all of them, also when PHP does it or the redirect is not a lasting one, "no" = not all,
	 *               false = one leads to another address (at), null = no answer; file, home and page = see leads(), when it was
	 *               asked and gave an answer.
	 */
	private static function everywhere( $ruled = false ) {
		$out = array( 'is' => true, 'at' => '' );
		foreach ( array( 'file' => self::file() ) + self::two_pages( self::host() ) as $name => $url ) {
			$known = 'page' === $name && 'no' === $out['is'] && ! $ruled;
			if ( $known && 'no' === $out['home'] ) {
				break; // This one can be slow.
			}
			$is = self::leads( $url );
			if ( null === $is && $known ) {
				break;
			}
			if ( null === $is || ( false === $is && 'file' !== $name ) ) {
				return array( 'is' => $is, 'at' => $url ) + $out;
			}
			$out[ $name ] = false === $is ? 'no' : $is;
			$out['is']    = 'no' === $out[ $name ] ? 'no' : $out['is'];
		}
		return $out;
	}

	/**
	 * An address with its signs like %E4 written in one way: servers write them with small or with capital letters.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function same_signs( $url ) {
		return preg_replace_callback(
			'~%[0-9a-f]{2}~i',
			static function ( $m ) {
				return strtoupper( $m[0] );
			},
			$url
		);
	}

	/**
	 * What comes from the folder where the certificate renews itself, over http?
	 *
	 * @return array|null Code and where it leads. Null = no answer.
	 */
	private static function renewal() {
		$r = GuardNgin_Htaccess::page( 'http://' . self::host() . '/.well-known/acme-challenge/guardngin-test', null, 0, true );
		return $r['code'] ? array( $r['code'], self::to( $r ) ) : null;
	}

	/**
	 * Try the rule in a folder of its own: http leads to https in one step, https opens, and data that is sent stays.
	 *
	 * @return bool|null See GuardNgin_Htaccess::try_lines().
	 */
	private static function try_rule() {
		return GuardNgin_Htaccess::try_lines(
			self::lines(),
			null,
			static function ( $url, $word ) {
				$safe = GuardNgin_Htaccess::page( self::with_scheme( $url ), self::has_word( $word ), 0, true );
				if ( 200 !== $safe['code'] ) {
					return $safe['code'] ? false : null; // Also when https leads to https again and again.
				}
				$url = self::with_scheme( $url, 'http' );
				$is  = $safe['say'] ? self::leads( $url . '?a=1&b=%20x' ) : false;
				if ( true !== $is ) {
					return null === $is ? null : false;
				}
				return GuardNgin_Steps::step(
					'send',
					static function () use ( $url ) {
						$post = GuardNgin_Pace::ask(
							static function ( $seconds ) use ( $url ) {
								return wp_remote_post( $url, array( 'timeout' => $seconds, 'redirection' => 0, 'body' => array( 'a' => '1' ) ) );
							},
							GuardNgin_Htaccess::cap( GuardNgin_Pace::patience() )
						);
						return is_wp_error( $post ) ? null : ! in_array( (int) wp_remote_retrieve_response_code( $post ), array( 301, 302, 307, 308 ), true );
					},
					GuardNgin_Pace::need() + 1 + GuardNgin_Steps::rest() // lane slow
				);
			}
		);
	}

	/**
	 * Every visit with http leads to https.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function rule() {
		return self::outside(
			static function () {
				$plan = GuardNgin_Steps::part( 'before', array( __CLASS__, 'plan' ) );
				if ( isset( $plan['ok'] ) ) {
					return $plan;
				}
				self::$way  = $plan['way'];
				self::$both = $plan['both'];
				$text       = base64_decode( $plan['text'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				$why        = GuardNgin_Htaccess::change(
					GuardNgin_Headers::file(),
					$text,
					self::with( $text, true ),
					static function () use ( $plan ) {
						return self::proof( 'http://' . self::host() . '/', $plan['was'], $plan['renewal'] );
					}
				);
				if ( $why ) {
					return self::say( $why );
				}
				self::remember();
				self::clear();
				return array( 'ok' => true, 'message' => 'Every page with http leads to the same page with https now. Tested on the website.' . ( self::$files ? ' ' . self::FILES : '' ), 'old' => array(), 'new' => array() );
			},
			'force-https'
		);
	}

	/**
	 * Everything before the rule comes: is the website ready, what is it like, and does the server follow the rule?
	 *
	 * @return array text, was, renewal, both, way, or ok and message: then nothing is changed.
	 */
	public static function plan() {
		GuardNgin_Htaccess::stuck(); // Tries to finish it first.
		$text = GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		$no   = self::is_on() ? self::person() : 'The addresses of the website do not start with https yet.';
		$no   = $no ? $no : self::blocked();
		if ( ! $no && ! self::finished() ) {
			return self::say( 'busy' );
		}
		if ( ! $no && null === self::way( self::host() ) ) {
			$no = 'The server does not find this website from outside, so the rule cannot be tested.';
		}
		if ( ! $no ) {
			$is = self::everywhere()['is'];
			if ( true === $is ) {
				return array( 'ok' => true, 'message' => 'http leads to https already. Nothing was changed.' );
			}
			// Somebody else leads http to another place: two rules for the same thing can make a loop.
			$no = self::slow_or( null === $is ? null : ( false === $is ? 'http leads to another address.' : '' ) );
		}
		$was     = null;
		$renewal = null;
		if ( '' === $no ) {
			$was = GuardNgin_Htaccess::look(
				null,
				null,
				static function ( $r ) {
					return self::note( $r )['files'];
				}
			);
			$no  = self::slow_or( $was ? '' : null );
			$no  = '' === $no ? self::is_seen( $was['home']['more'] ) : $no;
			$no  = '' === $no ? self::certificate( $was['title'] ) : $no;
			if ( '' === $no ) {
				$renewal = self::renewal();
				$no      = null === $renewal ? null : '';
			}
			$no = self::slow_or( $no );
		}
		if ( null === $no ) {
			return self::say( 'unsure' );
		}
		if ( $no ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $no, 'later' => 1 );
		}
		$try = self::try_rule();
		return true === $try
			? array( 'text' => base64_encode( $text ), 'was' => $was, 'renewal' => $renewal, 'both' => self::$both, 'way' => self::$way ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- any bytes must survive the database.
			: self::say( false === $try ? 'refused' : 'unsure' );
	}

	/**
	 * Is the rule at work, and is the website as good as before?
	 *
	 * @param string $home    Home page with http.
	 * @param array  $was     See GuardNgin_Htaccess::look().
	 * @param array  $renewal See renewal(), from before.
	 * @return bool|string|null See there.
	 */
	private static function proof( $home, $was, $renewal ) {
		$is = self::leads( $home );
		if ( true !== $is ) {
			return $is ? 'wait' : $is; // Also when WordPress still does it: the server has not read the rule yet.
		}
		// First that https opens: when it does not, every second counts.
		$look = GuardNgin_Htaccess::look( $was );
		if ( true !== $look ) {
			return $look;
		}
		$list = array();
		foreach ( array_keys( $was['pages'] ) as $url ) {
			$url    = self::with_scheme( $url, 'http' );
			$list[] = add_query_arg( 'a', '1', $url );
		}
		foreach ( $list as $one ) {
			$is = self::leads( $one );
			if ( true !== $is ) {
				return null === $is ? null : false;
			}
		}
		if ( self::$both ) {
			// A rule of somebody else before this one can lead to the right name first. Then it takes two steps, and that is fine.
			$url = 'http://' . self::other() . '/';
			$is  = self::leads( $url, self::with_scheme( $home ) );
			$is  = false === $is || 'weak' === $is ? 200 === self::visit( $url )['code'] : $is;
			if ( true !== $is ) {
				return null === $is ? null : false;
			}
		}
		// Many servers send files before Apache sees them. That is no reason against the rule, but it is said.
		$is = self::leads( self::file() );
		if ( null === $is ) {
			return null;
		}
		self::$files = true !== $is;
		// The rule must not touch the folder where the certificate renews itself.
		$now = self::renewal();
		return null === $now ? null : $now === $renewal;
	}

	// ---------------------------------------------------------------- The way back.

	/**
	 * Undo of a person: the rule goes, and the addresses are the old ones again.
	 *
	 * @return array ok, message.
	 */
	public static function undo() {
		if ( ! self::finished() || GuardNgin_Htaccess::stuck() ) {
			return self::say( 'busy' );
		}
		$all  = get_option( self::STATE );
		$old  = is_array( $all ) && isset( $all['home'], $all['siteurl'] ) ? $all : null;
		$rule = self::has_rule();
		if ( ! $old && ! $rule ) {
			return array( 'ok' => false, 'message' => 'Nothing of it is there any more. Nothing was changed.' );
		}
		$more = '';
		$hsts = GuardNgin_Headers::here( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) )['hsts'];
		if ( $hsts ) {
			$r = GuardNgin_Headers::undo( 'hsts' );
			if ( ! $r['ok'] ) {
				return array( 'ok' => false, 'message' => 'Browsers still remember https (HSTS), and that could not be switched off first. ' . $r['message'] );
			}
			$more = ' HSTS is being switched off too: browsers are told for 30 days to forget it.';
		}
		if ( $rule && ! self::leave() ) {
			return self::say( 'write' );
		}
		$more .= GuardNgin_Rules::leave_https() ? '' : ' Files in uploads still lead to https, because GuardNgin could not change uploads/.htaccess.';
		$now = (string) get_option( 'home' );
		$is  = ! $old || self::restore( $old );
		self::clear();
		GuardNgin_New_Address::changed( $now, true ); // lane missing: the last step, in a new request.
		delete_option( self::STATE );
		return array(
			'ok'      => true,
			'message' => ( $rule ? 'The rule for https is out of the file .htaccess. ' : '' )
				. ( $old ? ( $is ? 'The old addresses are back, so everybody must log in once more. ' : 'Somebody changed the addresses since then, so they stay as they are. ' ) : '' )
				. 'Browsers can remember for a long time that http led to https. Keep https working.' . $more,
		);
	}

	/**
	 * Take the rule out, without a question to the website: no page needs it to open. The addresses stay.
	 *
	 * @return bool Is it out?
	 */
	public static function leave() {
		if ( is_multisite() && ! is_main_site() ) {
			return true;
		}
		GuardNgin_Htaccess::back();
		GuardNgin_Rules::leave_https(); // When it cannot go, it does no harm: https works.
		$file = GuardNgin_Headers::file();
		$text = GuardNgin_Htaccess::read( $file );
		if ( ! is_string( $text ) ) {
			return true;
		}
		$new = self::with( $text, false );
		return ! self::has_core( $new ) && ( $new === $text || ( false === GuardNgin_Sight::ask( 'is_link', $file ) && GuardNgin_Htaccess::put( $file, $new, $text ) ) );
	}

	// ---------------------------------------------------------------- The points.

	/**
	 * The addresses, and where http leads.
	 *
	 * @return array Items.
	 */
	public static function points() {
		return self::outside(
			static function () {
				return self::is_on() ? array( GuardNgin_Tools::item( 'security-https-address', 'ok', 'The addresses of the website start with https' ), self::rule_point() ) : array_values( array_filter( array( self::address_point() ) ) );
			}
		);
	}

	/**
	 * The addresses.
	 *
	 * @return array|null Item, null when the point about the certificate says it all.
	 */
	private static function address_point() {
		$t     = 'GuardNgin_Tools';
		$title = 'The certificate is there, but the website still uses http';
		$ssl   = self::ssl();
		if ( 'ok' !== $ssl['is'] ) {
			// What there is to do, and by whom, is in the point about the certificate. One cause, one point.
			return 'unknown' === $ssl['is'] ? $t::item( 'security-https-address', 'info', 'The website still uses http', 'It could not be tested now if https works here. GuardNgin looks again next night.' ) + array( 'unknown' => 'try' ) : null;
		}
		$why = self::person();
		$was = $why ? $why : self::survey();
		if ( is_string( $was ) ) {
			return $t::item( 'security-https-address', 'ask', $title, 'GuardNgin does not change it now: ' . $was );
		}
		if ( ! $was ) {
			return $t::item( 'security-https-address', 'info', $title, 'It could not be tested now, because the website gave no clear answer. GuardNgin looks again next night.' ) + array( 'unknown' => 'try' );
		}
		return $t::item( 'security-https-address', 'fix', $title, 'Others can read what visitors write in a form. ' . ( GuardNgin_Fix_Log::off( 'https-address' ) ? 'The button changes this' : 'GuardNgin changes this tonight' ) . ' and tests the website. After that everybody must log in once more.', 'https-address' );
	}

	/**
	 * Why does the rule for https not come into uploads too?
	 *
	 * @return string A sentence, empty when nothing is against it.
	 */
	private static function uploads() {
		$say = array(
			'undone' => 'Somebody took the rule for them out.',
			'server' => 'The server does not follow the rule for them.',
		);
		$why = GuardNgin_Rules::why_not( 'https' );
		$why = isset( $say[ $why ] ) ? $say[ $why ] : GuardNgin_Rules::blocked();
		return $why ? 'Only files in uploads still open with http too. The pages ask for them with https. ' . $why : '';
	}

	/**
	 * Where does http lead?
	 *
	 * @return array Item.
	 */
	private static function rule_point() {
		$t  = 'GuardNgin_Tools';
		$own  = self::has_rule();
		$text = GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		// A file that PHP may not read can have one.
		$rule = $own || false === $text || self::foreign( (string) $text );
		$all  = self::everywhere( $rule );
		$is   = $all['is'];
		if ( null === $is ) {
			return $t::item( 'security-https-redirect', 'info', 'Does http lead to https? It could not be tested', 'The website gave no answer over http to its own server.' ) + array( 'unknown' => 'try' );
		}
		$off  = GuardNgin_Fix_Log::off( 'force-https' );
		// The server does all pages. For the files alone nobody has to do anything when the rule does not work here.
		$files = 'no' === $is && ( $rule || ( $off && 'failed' === $off['why'] ) ) && true === $all['home'] && ( ! isset( $all['page'] ) || true === $all['page'] );
		if ( 'no' !== $is || $files ) {
			$r = $is ? null : GuardNgin_Htaccess::ask( $all['at'] );
			if ( true === $is && in_array( 'weak', $all, true ) ) {
				// The host or a plugin does it in its own way. Every visitor is led, so nobody has to do anything.
				return $t::item( 'security-https-redirect', 'ok', 'http leads to https', 'The redirect is not a lasting one (301), or a plugin makes it. For visitors that is the same.' );
			}
			if ( $is || 0 === stripos( self::to( $r ), 'https://' ) ) {
				$why = $own && ! $files && GuardNgin_Rules::hides_https() ? self::uploads() : null;
				if ( '' === $why ) {
					return $t::item( 'security-https-redirect', 'fix', 'http does not lead to https for pictures', 'All other addresses do. In uploads the server only follows the rules that stand there. GuardNgin adds the one for https there too, and tests the website after that.', 'uploads-https' );
				}
				return $t::item( 'security-https-redirect', 'ok', 'http leads to https', trim( ( $own ? 'GuardNgin does it with a rule in the file .htaccess. ' : '' ) . ( $files ? self::FILES : (string) $why ) ) );
			}
			return $t::item( 'security-https-redirect', 'ask', 'http does not lead to https', 'It leads to another address: ' . self::to( $r ) . '. Look in the plugin for redirects first. When it is not there, ask the hosting company for the rule that does this.' );
		}
		// Which of them does lead there?
		$some  = array_filter( array_intersect_key( $all, array( 'file' => 1, 'home' => 1, 'page' => 1 ) ), static function ( $one ) {
			return 'no' !== $one;
		} );
		$title = 'http does not lead to https';
		$say   = '';
		if ( array_keys( $some ) === array( 'home' ) && isset( $all['page'] ) ) {
			$title = 'http leads to https only on the home page';
			$say   = 'weak' === $all['home'] ? 'WordPress or a plugin does that one. ' : '';
		} elseif ( $some ) {
			$title = 'http does not lead to https everywhere';
			$say   = 'no' === $all['file'] ? 'Files do not. ' : ( isset( $some['home'] ) ? 'Other pages than the home page do not. ' : 'Pages do not. ' );
		}
		$why = self::person();
		$why = $why ? $why : self::blocked();
		// After a test that was interrupted nobody has to do anything: GuardNgin_Fixes::judge() says that it is tried again.
		if ( ! $why && $off && 'failed' === $off['why'] && false === strpos( $off['message'], GuardNgin_Fixes::AGAIN ) ) {
			$why = $off['message'];
		}
		if ( ! $why && self::has_rule() && 0 === strpos( ltrim( (string) GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) ), '# BEGIN ' . self::MARK ) ) {
			$why = 'GuardNgin has a rule for it in the file .htaccess, but the server does not follow it.';
		}
		return $why
			? $t::item( 'security-https-redirect', 'ask', $title, $say . $why . ' Ask the hosting company to lead every visit with http to https (301), but not the folder .well-known.' )
			: $t::item( 'security-https-redirect', 'fix', $title, $say . 'Visitors can still open the unsafe address of ' . ( $some ? 'the rest' : 'every page' ) . '. ' . ( $off ? 'The button adds a rule in the file .htaccess' : 'GuardNgin adds a rule in the file .htaccess at night' ) . ', and tests the website after that.', 'force-https' );
	}

	/**
	 * The lists of WP Rocket with old addresses.
	 *
	 * @return array Items.
	 */
	public static function rocket_point() {
		return self::is_on() ? GuardNgin_Rocket_Lists::point( array( self::host(), self::other() ) ) : array();
	}

	/**
	 * WP Rocket makes its lists new. For a website where somebody else changed the addresses, or an older GuardNgin.
	 *
	 * @return array ok, message.
	 */
	public static function rocket_lists() {
		return self::is_on()
			? GuardNgin_Rocket_Lists::fix( array( self::host(), self::other() ) )
			: array( 'ok' => false, 'message' => 'The addresses of the website do not start with https. Nothing was changed.', 'later' => 1 );
	}

	/**
	 * Old addresses with http in the database. WordPress changes them in the text of a page when it is opened, but not in
	 * settings, widgets and styles.
	 *
	 * @return array Items.
	 */
	public static function old_addresses() {
		global $wpdb;
		if ( ! self::is_on() ) {
			return array();
		}
		$like = array();
		foreach ( array( self::host(), self::other() ) as $name ) {
			$like[] = '%' . $wpdb->esc_like( 'http://' . $name ) . '%';
			$like[] = '%' . $wpdb->esc_like( 'http:\\/\\/' . $name ) . '%';
		}
		$posts   = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'publish' AND post_type NOT IN ( 'attachment', 'revision' ) AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )", $like ) );
		$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE ( option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s ) AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT 50", array_merge( $like, array( $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $wpdb->esc_like( 'guardngin_' ) . '%' ) ) ) );
		$t       = 'GuardNgin_Tools';
		$seo     = 0;
		$table   = $wpdb->prefix . 'yoast_indexable';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			$seo = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE permalink LIKE %s OR permalink LIKE %s OR canonical LIKE %s OR canonical LIKE %s", ltrim( $like[0], '%' ), ltrim( $like[2], '%' ), ltrim( $like[0], '%' ), ltrim( $like[2], '%' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( null === $posts ) {
			return array( $t::item( 'security-https-old', 'info', 'Old addresses with http could not be counted', 'The database gave no answer.' ) + array( 'unknown' => 'try' ) );
		}
		if ( ! (int) $posts && ! $options && ! $seo ) {
			return array( $t::item( 'security-https-old', 'ok', 'No old addresses with http in pages and settings' ) );
		}
		return array( $t::item( 'security-https-old', 'info', 'Old addresses with http: ' . (int) $posts . ' pages, ' . count( $options ) . ' settings' . ( $seo ? ', ' . $seo . ' of Yoast SEO' : '' ), ( $seo ? 'Yoast SEO tells its addresses to search engines. It makes one new when that page is saved again. ' : '' ) . ( (int) $posts ? 'WordPress changes them to https when a page is opened, but an SEO plugin can still tell search engines the old address of an image. ' : '' ) . ( $options ? 'In settings nobody changes them: ' . $t::join( $options ) . '. Look there when an image or a font is missing. ' : '' ) . 'GuardNgin does not change them by itself.' ) );
	}
}
