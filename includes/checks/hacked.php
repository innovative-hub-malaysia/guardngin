<?php
/**
 * Module: signs of a hack. Changes that nobody made in WordPress, hidden code and links in the database, timed jobs,
 * and the page that Google gets.
 *
 * It only looks and lists. Page builders, caches and shops keep long coded values that are normal, so a long value is
 * never a sign by itself: it is decoded, and what comes out is judged.
 *
 * Some words are written with [ ] in the patterns, so that a virus scanner does not take this file for a hack.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Hacked
 */
class GuardNgin_Check_Hacked {

	/** Characters of a text that are read at once. */
	const PIECE = 300000;

	/** Name of an option that is only a sum. */
	const SUM = '~^[0-9a-f]{32}$~D';

	/** Longest value of such an option that is read at once, to see what it is. */
	const WHOLE = 3000000;

	/** Rows of a table that one question may go through. */
	const ROWS = 1000;

	/** Runs code that was hidden, or takes it from the visitor. */
	const RUNS = '~\b(?:ev[a]l|ass[e]rt|create_[f]unction)\s*\(\s*@?\s*(?:base64_[d]ecode|gzinf[l]ate|gzunc[o]mpress|gzd[e]code|str_[r]ot13|strrev|hex2bin|(?:raw)?urldecode|unescape|atob|decodeURIComponent|String\.fromCharCode|\$_(?:POST|GET|REQUEST|COOKIE|SERVER)\b)|\b(?:gzinf[l]ate|gzunc[o]mpress|gzd[e]code|str_[r]ot13)\s*\(\s*(?:base64_[d]ecode|str_[r]ot13|strrev|hex2bin)\s*\(|\$_(?:POST|GET|REQUEST|COOKIE)\s*\[[^\]]{1,60}\]\s*\(|document\.write\s*\(\s*unescape\s*\(\s*["\'](?:%[0-9a-f]{2}){10}~i';

	/** Program code that has no reason to be hidden in a coded value. */
	const PROGRAM = '~<\?php|\b(?:base64_[d]ecode|gzinf[l]ate|shell_[e]xec|passthru|proc_open|move_uploaded_file|fsockopen)\s*\(|\$_(?:POST|GET|REQUEST|COOKIE)\s*\[~i';

	/** What a script does when it was written as numbers, so that nobody can read it. */
	const SECRET = '~<(?:script|iframe)\b|https?://|document\.(?:write|createElement)|\bev[a]l\s*\(|location\s*(?:\.href\s*)?=~i';

	/** Style that hides an element. */
	const HIDES = 'display\s*:\s*none|visibility\s*:\s*hidden|(?:left|top|right|text-indent|margin-left|margin-top)\s*:\s*-\d{3,}|font-size\s*:\s*0(?![.\d])|opacity\s*:\s*0(?![.\d])|height\s*:\s*[01]px[^"\']*overflow\s*:\s*hidden|overflow\s*:\s*hidden[^"\']*height\s*:\s*[01]px';

	/** Script that was packed to make it short. Sliders and old players do this too: it is unpacked and judged. */
	const PACKED = '~\bev[a]l\s*\(\s*function\s*\(\s*p\s*,\s*a\s*,\s*c\s*,\s*k~i';

	/** What a packed script does that a slider or a player does not: it looks who comes from a search, or at Google itself. */
	const SPIES = '~\bgoogle ?bot|\bbingbot|document\s*\.\s*referrer\b.{0,200}\b(?:google|bing|yahoo|baidu|location)\b~is';

	/** Hides an element outside the screen or without a size. Nobody needs that for a tab or a popup. */
	const AWAY = '~(?:left|top|right|text-indent|margin-left|margin-top)\s*:\s*-\d{3,}|font-size\s*:\s*0(?![.\d])|(?<![\w-])height\s*:\s*[01](?:px)?\s*(?:[;"\']|$)~i';

	/** Names of elements that open with a click: hidden until then is normal. */
	const OPENS = '~\b(?:class|id|role|data-[\w-]+)\s*=\s*["\'][^"\']*(?:tab|acc|popup|pop-up|modal|menu|nav|toggle|collaps|drop|slide|panel|dialog|lightbox|overlay|faq|more|mobile|hidden-|sub-|wa-|chat|carousel)~i';

	/**
	 * Which of the words belong together, and which websites write about it as their own subject.
	 *
	 * @var array Subject => words of spam, words in the name, menu or old pages of a website where they are normal.
	 */
	const SUBJECTS = array(
		'medicine' => array( '~viagra|cialis|levitra|sildenafil|tadalafil|pharmacy|виагра~iu', '~pharma|farmasi|apotek|clinic|klinik|\bhealth|kesihatan|\bsihat|medic|perubatan|doctor|doktor|hospital|\bdrugs?\b|viagra|sildenafil|药|藥|医|醫|诊所|健康~iu' ),
		'loans'    => array( '~loan|pinjaman|pinjol|kredit|贷款|貸款|займ~iu', '~\bloans?\b|credit|kredit|financ|kewangan|\bbank|pinjam|lend(?:er|ing)|money|mortgage|propert|hartanah|real estate|realt[yo]|贷|貸|房|地产|地產|金融|银行|銀行|信用~iu' ),
		'casinos'  => array( '~casino|gambling|betting|sportsbook|poker|slots? online|online slots?|赌场|賭場|娱乐城|娛樂城|カジノ|казино|카지노|คาสิโน~iu', '~casino|poker|\bgaming|hotel|resort|travel|\btours?\b|touris|holiday|vacation|cruise|pelancongan|percutian|macau|genting|酒店|旅游|旅遊|旅行|度假|澳门|澳門|云顶|雲頂|ホテル~iu' ),
	);

	/** Words that hardly anybody uses but spam. */
	const ONLY_SPAM = '~kamagra|gacor|situs slot|judi|togel|sbobet|maxwin|pinjol|replica watch|cheap jerseys|essay writing|kredit ohne|cá cược|nhà cái|sòng bạc|六合彩|百家乐|百家樂|スーパーコピー|激安通販|สล็อต|บาคาร่า|พนัน|ставки|바카라|토토~iu';

	/** Words of the usual spam, in the languages it comes in. */
	const SPAM = '~\b(?:viagra|cialis|levitra|sildenafil|tadalafil|kamagra|online pharmacy|casinos?|gambling|sportsbook|sports? betting|online betting|slot gacor|slots? online|online slots?|situs slot|judi (?:online|bola|slot)|agen judi|togel|sbobet|maxwin|poker online|online poker|payday loans?|quick loans?|instant loans?|cash loans?|pinjaman (?:online|wang)|pinjol|replica watch(?:es)?|cheap jerseys|escort service|porn|essay writing service|kredit ohne schufa|cá cược|nhà cái|sòng bạc)\b|博彩|赌场|賭場|娱乐城|娛樂城|六合彩|百家乐|百家樂|贷款|貸款|カジノ|スーパーコピー|激安通販|คาสิโน|สล็อต|บาคาร่า|พนัน|казино|займы? онлайн|виагра|ставки на спорт|카지노|바카라|토토사이트~iu';

	/** The same in a host name, where words are not separated. */
	const SPAM_HOST = '~casino|gacor|togel|judi(?:online|bola|slot)|sbobet|viagra|(?<!so)(?<!spe)cialis|payday|slot(?:online|88|77)|pokeronline~i';

	/** Endings of names that cost almost nothing, so hackers use them once and throw them away. */
	const CHEAP = '~\.(?:top|icu|cyou|tk|ml|ga|cf|gq|buzz|rest|pw|su|monster|quest|sbs|cfd)$~i';

	/** Servers whose scripts and frames are normal on websites. The name itself or a name below it. */
	const HOSTS = array(
		'google.com', 'google.com.my', 'google.com.sg', 'goo.gl', 'withgoogle.com', 'googleapis.com', 'gstatic.com', 'googletagmanager.com', 'google-analytics.com', 'googleadservices.com', 'googlesyndication.com', 'doubleclick.net', 'recaptcha.net', 'youtube.com', 'youtube-nocookie.com', 'ytimg.com', 'youtu.be',
		'facebook.com', 'facebook.net', 'fbcdn.net', 'instagram.com', 'whatsapp.com', 'wa.me', 'whatsapp.net', 'threads.net',
		'twitter.com', 'x.com', 'twimg.com', 'linkedin.com', 'licdn.com', 'tiktok.com', 'ttwstatic.com', 'pinterest.com', 'pinimg.com', 'reddit.com', 'telegram.org', 't.me', 'line.me', 'line-scdn.net', 'wechat.com', 'qq.com', 'youku.com', 'bilibili.com', 'xiaohongshu.com', 'baidu.com',
		'vimeo.com', 'vimeocdn.com', 'dailymotion.com', 'wistia.com', 'wistia.net', 'spotify.com', 'soundcloud.com', 'issuu.com', 'slideshare.net', 'canva.com', 'matterport.com', 'waze.com', 'openstreetmap.org', 'mapbox.com',
		'bing.com', 'clarity.ms', 'microsoft.com', 'office.com', 'hotjar.com', 'hotjar.io', 'cloudflare.com', 'cloudflareinsights.com', 'hcaptcha.com', 'jsdelivr.net', 'unpkg.com', 'cdnjs.com', 'jquery.com', 'bootstrapcdn.com', 'fontawesome.com', 'typekit.net', 'adobe.com', 'fonts.net',
		'stripe.com', 'paypal.com', 'paypalobjects.com', 'ipay88.com', 'ipay88.com.my', 'razer.com', 'fiuu.com', 'billplz.com', 'atome.my', 'atome.sg', 'grab.com',
		'hubspot.com', 'hsforms.net', 'hsforms.com', 'hs-scripts.com', 'hs-analytics.net', 'mailchimp.com', 'chimpstatic.com', 'list-manage.com', 'mailerlite.com', 'brevo.com', 'sibforms.com', 'activehosted.com', 'typeform.com', 'jotform.com', 'calendly.com', 'zoom.us', 'zohopublic.com', 'zoho.com', 'zohocdn.com', 'tawk.to', 'crisp.chat', 'intercom.io', 'intercomcdn.com', 'tidio.co', 'zdassets.com', 'zendesk.com', 'freshchat.com', 'freshworks.com', 'elfsight.com', 'elfsightcdn.com', 'trustindex.io', 'trustpilot.com', 'tripadvisor.com', 'jscache.com', 'onesignal.com', 'cookiebot.com', 'cookieyes.com', 'cdn-cookieyes.com', 'iubenda.com', 'termly.io', 'addtoany.com', 'addthis.com', 'sharethis.com', 'statcounter.com', 'semrush.com',
		'booking.com', 'agoda.com', 'expedia.com', 'siteminder.com', 'thebookingbutton.com', 'cloudbeds.com', 'synxis.com', 'travelclick.com', 'mews.com', 'hotelrunner.com', 'simplybook.me', 'acuityscheduling.com', 'opentable.com', 'sevenrooms.com', 'tableapp.com', 'involve.asia', 'invol.co', 'shareasale.com', 'awin1.com', 'criteo.com', 'criteo.net', 'taboola.com', 'outbrain.com',
		'gravatar.com', 'wordpress.org', 'wordpress.com', 'wp.com', 'elementor.com', 'elegantthemes.com', 'wp-rocket.me', 'yoast.com', 'w3.org', 'schema.org', 'gmpg.org', 'apple.com', 'shopee.com.my', 'lazada.com.my',
	);

	/**
	 * The parts of the check, in order. The first three are short and good for every day.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'picture', 'uploads', 'changed', 'database', 'timers', 'google', 'sitemap' );
	}

	/**
	 * Changes that nobody made in WordPress: administrators, plugins, loader files, settings.
	 *
	 * @return array
	 */
	public static function picture() {
		GuardNgin_Runner::load( 'security' );
		$start = time();
		$out   = self::unread( GuardNgin_Watch::compare( GuardNgin_Watch::look(), $start ) );
		if ( '' === GuardNgin_Watch::keys() ) {
			$out[] = GuardNgin_Tools::item( 'hacked-no-keys', 'ask', 'wp-config.php has no security keys of its own', 'Ask the hosting company to put the eight security keys (AUTH_KEY and so on) into wp-config.php. ' .
				'WordPress keeps them in the database now, so whoever can write there can also change what GuardNgin compares with. Everybody has to log in again afterwards.' );
		}
		return $out;
	}

	/**
	 * The same for PHP files in uploads.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function uploads( $job ) {
		$files      = GuardNgin_Runner::load( 'files' );
		$dir        = wp_get_upload_dir()['basedir'];
		$job->data += array( 'at' => '', 'php' => array(), 'start' => time() );
		if ( ! GuardNgin_Sight::readable( $dir ) ) {
			return self::unread( GuardNgin_Watch::compare( array( 'uploads' => null ) ) );
		}
		$all = GuardNgin_Tools::walk(
			$dir,
			static function ( $f ) use ( $job, $files, $dir ) {
				if ( count( $job->data['php'] ) < 2000 && preg_match( $files::PHP, $f->getFilename() ) && $f->isFile() && ! $files::silent( $f->getPathname() ) && ! $files::inert( $f->getPathname() ) && ! ( method_exists( $files, 'tests' ) && $files::tests( $f->getPathname() ) ) ) {
					// Size and time are enough to see a new content, without reading a big file every day.
					$job->data['php'][ substr( wp_normalize_path( $f->getPathname() ), strlen( wp_normalize_path( $dir ) ) + 1 ) ] = $f->getSize() . ' ' . $f->getMTime();
				}
			},
			$job->data['at']
		);
		// With a folder inside that PHP may not read, its files would look as if they were gone, and later as if they were new.
		return $all ? self::unread( GuardNgin_Watch::compare( array( 'uploads' => GuardNgin_Sight::has( 'files' ) ? null : $job->data['php'] ), $job->data['start'] ) ) : null;
	}

	/**
	 * Parts that could not be compared are said, never skipped.
	 *
	 * @param array $r Result of compare().
	 * @return array
	 */
	private static function unread( $r ) {
		$words = array( 'admins' => 'administrators', 'doubles' => 'login names', 'settings' => 'settings', 'approved' => 'known administrators', 'supers' => 'administrators of the network', 'active' => 'active plugins', 'plugins' => 'plugins folder', 'mu' => 'mu-plugins', 'loaders' => 'loader files', 'uploads' => 'uploads', 'ignored' => 'ignored points', 'roles' => 'roles' );
		return $r['unread'] ? array( GuardNgin_Tools::item( 'hacked-not-compared' . ( array( 'uploads' ) === $r['unread'] ? '-uploads' : '' ), 'ask', 'Could not be compared with the last check: ' . count( $r['unread'] ), GuardNgin_Tools::join( array_intersect_key( $words, array_flip( $r['unread'] ) ) ) . '. The database or the server did not answer. Check again. When it stays, ask the hosting company whether PHP may read wp-content.' ) + array( 'unknown' => 'try' ) ) : array();
	}

	/**
	 * What is still unexplained after both comparisons.
	 *
	 * @param GuardNgin_Job|null $job With the points of the steps before. Null = a person said that a change is known.
	 * @return array
	 */
	public static function changed( $job = null ) {
		$list = array();
		$n    = 0;
		foreach ( GuardNgin_Watch::open() as $title => $what ) {
			$n     += count( $what );
			$list[] = $title . ': ' . GuardNgin_Tools::join( $what, 4 );
		}
		if ( ! $n && $job && GuardNgin_Runner::blind( $job->items ) ) {
			return array( GuardNgin_Tools::item( 'hacked-not-seen-changed', 'info', 'Could not be read: all that is compared with the last check', 'The points above say what is missing. Until then nobody knows if something was changed outside WordPress.' ) + array( 'unknown' => 'try' ) );
		}
		if ( ! $n && GuardNgin_Watch::is_first() ) {
			return array( GuardNgin_Tools::item( 'hacked-changed', 'info', 'First look at administrators, plugins and files', 'GuardNgin keeps what is there now. From the next check on it reports what was changed outside WordPress.' ) );
		}
		if ( ! $n ) {
			return array( GuardNgin_Tools::item( 'hacked-changed', 'ok', 'No changes made outside WordPress', 'Administrators, plugins, loader files, PHP files in uploads and the site address are compared with the last check.' ) );
		}
		$text = implode( '. ', $list ) . '. Somebody changed this directly in the files or the database, not in wp-admin: the hosting company, a colleague, or a hacker. Find out who.';
		if ( GuardNgin_Watch::alarm() ) {
			$text .= ' ' . trim( GuardNgin_Watch::lost() . ' It is normal after a backup was put back, the website was moved, or wp-config.php got new keys. This point goes away when every administrator is confirmed again: click "I know this person" in the part Security, then "Check again" here.' );
		} elseif ( GuardNgin_Watch::closable() < $n ) {
			$text .= ' Administrators are confirmed in the part Security, with "I know this person".';
		}
		$text .= GuardNgin_Watch::closable() ? ' ' . ( GuardNgin_Watch::closable() < $n ? 'Are the others all right?' : 'Is it all right?' ) . ' Then click "This is known".' : '';
		return array( GuardNgin_Tools::item( 'hacked-changed', 'ask', 'Changes made outside WordPress: ' . $n, $text ) );
	}

	/**
	 * Host names of this website.
	 *
	 * @return array Without www.
	 */
	private static function own_hosts() {
		$out = array();
		foreach ( array( home_url( '/' ), (string) get_option( 'siteurl' ), (string) get_option( 'home' ) ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( $host ) {
				$out[] = preg_replace( '~^www\.~', '', $host );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Is this host one of the list, or a name below one of them?
	 *
	 * @param string $host Host.
	 * @param array  $list Hosts.
	 * @return bool
	 */
	public static function in_list( $host, $list ) {
		foreach ( $list as $one ) {
			if ( $host === $one || substr( $host, -strlen( $one ) - 1 ) === '.' . $one ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Host of an address in a page. Empty for this website, an address without a host, and a script in the page.
	 *
	 * @param string $url Address.
	 * @param array  $own Hosts of this website.
	 * @return string
	 */
	public static function foreign( $url, $own ) {
		$url = html_entity_decode( trim( $url ), ENT_QUOTES );
		if ( ! preg_match( '~^(?:https?:)?//(?:[^/@?#]*@)?([^/:?#\s]+)~i', $url, $m ) ) {
			return '';
		}
		$host = rtrim( strtolower( $m[1] ), '.' );
		return self::in_list( $host, $own ) ? '' : $host;
	}

	/**
	 * A text as the browser gets it: page builders write HTML inside JSON.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		return str_ireplace( array( '\u003c', '\u003e', '\u0022', '\u0027', '\u0026', '\/', '\"', "\\'" ), array( '<', '>', '"', "'", '&', '/', '"', "'" ), $text );
	}

	/**
	 * Did a pattern match? A pattern that PHP gave up is remembered: the text is then not judged, and not clean.
	 *
	 * @param string $pattern Pattern.
	 * @param string $text    Text.
	 * @param array  $r       Result of judge(). Changed by this function.
	 * @param array  $m       Matches, with places.
	 * @return bool
	 */
	private static function found( $pattern, $text, &$r, &$m = null ) {
		$is = preg_match( $pattern, $text, $m, PREG_OFFSET_CAPTURE );
		if ( false === $is ) {
			$r['unread'] = true;
		}
		return 1 === $is;
	}

	/**
	 * A short piece of a text around a place, readable and harmless. The dashboard escapes it.
	 *
	 * @param string $text Text.
	 * @param int    $at   Place in bytes.
	 * @return string
	 */
	public static function excerpt( $text, $at = 0 ) {
		$cut = substr( $text, max( 0, $at - 10 ), 90 );
		$cut = (string) preg_replace( '~^[\x80-\xBF]+|[\xC0-\xFF][\x80-\xBF]*$~', '', $cut );
		$cut = preg_match( '~~u', $cut ) ? $cut : (string) preg_replace( '~[^\x20-\x7e]+~', ' ', $cut );
		return trim( (string) preg_replace( '~\s+~', ' ', $cut ) );
	}

	/**
	 * Judge a text of the database.
	 *
	 * @param string $text  Text.
	 * @param array  $own   Hosts of this website.
	 * @param string $about What the website is about, see about(): its own subject is no spam.
	 * @param int    $deep  How many coded values are inside each other.
	 * @return array code, spam, script = short piece or empty; weak = kind => short piece, signs that are often normal;
	 *               hosts = unknown servers; unread = not judged completely.
	 */
	public static function judge( $text, $own, $about = '', $deep = 0 ) {
		$r    = array( 'code' => '', 'spam' => '', 'script' => '', 'weak' => array(), 'hosts' => array(), 'unread' => false );
		$raw  = $text;
		$text = self::plain( $text );
		if ( self::found( self::RUNS, $text, $r, $m ) ) {
			$r['code'] = self::excerpt( $text, $m[0][1] );
		}
		foreach ( array_merge( self::decoded( $text, $r ), self::packed( $raw, $r ) ) as $one ) {
			list( $kind, $inside, $at ) = $one;
			if ( 'value' === $kind && preg_match( '~</\w+>~', $inside ) ) {
				// HTML of a page builder. Code that it shows to the reader does nothing; code outside of that is a sign.
				$shown = (string) preg_replace( '~<(code|pre|textarea)\b[^>]*>.*?</\1>~is', ' ', $inside );
				$words = preg_match_all( self::PROGRAM, $shown, $m );
				if ( false === $words ) {
					$r['unread'] = true;
				} elseif ( $words < 2 && ! preg_match( '~<\?(?:php|=)~i', $shown ) ) {
					// The name of one function in a text is no program.
					if ( self::found( self::PROGRAM, $inside, $r ) ) {
						$r['weak']['program code shown in a text'] = self::excerpt( $text, $at );
					}
					$inside = (string) preg_replace( self::PROGRAM, ' ', $shown );
				} else {
					$inside = $shown;
				}
			}
			if ( self::found( 'secret' === $kind ? self::SECRET : self::PROGRAM, $inside, $r ) ) {
				$r['code'] = $r['code'] ? $r['code'] : self::excerpt( $text, $at );
			} elseif ( $deep < 3 && 'packed' === $kind && self::judge_packed( $inside, $own ) ) {
				$r['script'] = $r['script'] ? $r['script'] : self::judge_packed( $inside, $own );
			} elseif ( $deep < 3 && ! preg_match( '~[\x00-\x08]~', $inside ) ) {
				// Page builders keep normal HTML this way: it is judged like all other HTML.
				$in = self::judge( $inside, $own, $about, $deep + 1 );
				foreach ( array( 'code', 'spam', 'script' ) as $k ) {
					$r[ $k ] = $r[ $k ] ? $r[ $k ] : $in[ $k ];
				}
				$r['weak']  += $in['weak'];
				$r['hosts']  = array_merge( $r['hosts'], $in['hosts'] );
				$r['unread'] = $r['unread'] || $in['unread'];
			}
		}
		self::scripts( $text, $own, $r );
		self::links( $text, $own, $about, $r );
		if ( self::found( self::PACKED, $text, $r, $m ) ) {
			$r['weak']['packed script'] = self::excerpt( $text, $m[0][1] );
		}
		if ( 0 === $deep && count( $r['weak'] ) > 1 && ! $r['code'] && ! $r['spam'] && ! $r['script'] ) {
			// Each of them is often normal, together they are not.
			$r['script'] = implode( ' + ', array_keys( $r['weak'] ) );
		}
		$r['hosts'] = array_values( array_unique( $r['hosts'] ) );
		return $r;
	}

	/**
	 * Coded values in a text, decoded. Nothing of it is ever run.
	 *
	 * @param string $text Text.
	 * @param array  $r    Result of judge(). Changed by this function.
	 * @return array Each: kind (secret = written so that nobody can read it, value = usual), decoded text, place.
	 */
	private static function decoded( $text, &$r ) {
		$out = array();
		$add = static function ( $kind, $inside, $at ) use ( &$out ) {
			if ( is_string( $inside ) && '' !== $inside && count( $out ) < 300 ) {
				$out[] = array( $kind, $inside, $at );
			}
		};
		$all = static function ( $pattern ) use ( $text, &$r ) {
			$n = preg_match_all( $pattern, $text, $m, PREG_OFFSET_CAPTURE );
			if ( false === $n ) {
				$r['unread'] = true;
			}
			return $n ? $m[ isset( $m[1] ) ? 1 : 0 ] : array();
		};
		foreach ( $all( '~[A-Za-z0-9+/]{120,}+={0,2}~' ) as $m ) {
			$before = substr( $text, max( 0, $m[1] - 60 ), min( 60, $m[1] ) );
			if ( preg_match( '~data:(?:image|font|audio|video|application/(?:x-)?font)[\w.+/-]*(?:;[\w=-]+)*;base64,$~i', $before ) ) {
				continue;
			}
			if ( preg_match( '~^[0-9a-f]+$~i', $m[0] ) ) {
				$add( 'value', 0 === strlen( $m[0] ) % 2 ? (string) GuardNgin_Sight::ask( 'hex2bin', $m[0] ) : '', $m[1] );
				continue;
			}
			$bin = (string) GuardNgin_Sight::ask( 'base64_decode', $m[0] );
			// Packed: unpack a limited part. Pictures and random values give nothing.
			foreach ( array( 'gzinflate', 'gzuncompress', 'gzdecode' ) as $unpack ) {
				$big = GuardNgin_Sight::ask( $unpack, $bin, self::PIECE );
				if ( is_string( $big ) && strlen( $big ) > 20 && ! preg_match( '~[\x00-\x08]~', $big ) ) {
					$bin = $big;
					break;
				}
			}
			// WPBakery puts the HTML in the address form first.
			$add( 'value', preg_match( '~^(?:%[0-9a-f]{2}|[\w.\~+-])++%?[0-9a-f]?$~i', substr( $bin, 0, 2000 ) ) ? rawurldecode( $bin ) : $bin, $m[1] );
		}
		foreach ( $all( '~fromCharCode\s*\(((?:\s*(?:0x[0-9a-f]+|\d+)\s*,){9,}+\s*(?:0x[0-9a-f]+|\d+)\s*)\)~i' ) as $m ) {
			$codes = '';
			foreach ( explode( ',', $m[0] ) as $n ) {
				$n      = (int) ( 0 === stripos( trim( $n ), '0x' ) ? hexdec( trim( $n ) ) : trim( $n ) );
				$codes .= $n > 0 && $n < 128 ? chr( $n ) : ' ';
			}
			$add( 'secret', $codes, $m[1] );
		}
		foreach ( $all( '~(?:\\\\{1,2}x[0-9a-f]{2}){12,}+~i' ) as $m ) {
			$add( 'secret', (string) GuardNgin_Sight::ask( 'hex2bin', str_ireplace( array( '\\', 'x' ), '', $m[0] ) ), $m[1] );
		}
		return $out;
	}

	/**
	 * Packed scripts in a text, unpacked.
	 *
	 * @param string $raw Text as it is in the database, because the packed script needs its own signs.
	 * @param array  $r   Result of judge(). Changed by this function.
	 * @return array As decoded().
	 */
	private static function packed( $raw, &$r ) {
		$out = array();
		if ( ! self::found( self::PACKED, $raw, $r ) ) {
			return $out;
		}
		// Inside JSON each backslash is there twice.
		foreach ( array_unique( array( $raw, str_replace( '\\\\', '\\', $raw ) ) ) as $text ) {
			if ( false === preg_match_all( '~\}\s*\(\s*\'((?:[^\'\\\\]|\\\\.)*+)\'\s*,\s*(\d+)\s*,\s*\d+\s*,\s*\'((?:[^\'\\\\]|\\\\.)*+)\'\.split\(~s', $text, $m, PREG_SET_ORDER ) ) {
				$r['unread'] = true;
				continue;
			}
			foreach ( array_slice( $m, 0, 20 ) as $one ) {
				$out[] = array( 'packed', self::unpacked( $one[1], (int) $one[2], explode( '|', $one[3] ) ), 0 );
			}
		}
		return $out;
	}

	/**
	 * A packed script as it was before: each short word stands for one of the list.
	 *
	 * @param string $text  Packed script.
	 * @param int    $base  Number of different signs in the short words.
	 * @param array  $words The words.
	 * @return string
	 */
	private static function unpacked( $text, $base, $words ) {
		$signs = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		return (string) preg_replace_callback(
			'~\b\w{1,4}\b~',
			static function ( $m ) use ( $base, $words, $signs ) {
				$n = 0;
				foreach ( str_split( $m[0] ) as $sign ) {
					$at = strpos( $signs, $sign );
					if ( false === $at || $at >= $base ) {
						return $m[0];
					}
					$n = $n * $base + $at;
				}
				return isset( $words[ $n ] ) && '' !== $words[ $n ] ? $words[ $n ] : $m[0];
			},
			stripslashes( $text )
		);
	}

	/**
	 * What does an unpacked script do that it should not?
	 *
	 * @param string $text Script.
	 * @param array  $own  Hosts of this website.
	 * @return string Empty = nothing.
	 */
	private static function judge_packed( $text, $own ) {
		$text = self::plain( $text );
		if ( preg_match( self::SPIES, $text ) ) {
			return 'packed script that looks who comes from Google';
		}
		preg_match_all( '~(?:https?:)?//[^"\'\s\\\\<>]+~i', $text, $m );
		$hosts = array();
		foreach ( $m[0] as $url ) {
			$host = self::foreign( $url, $own );
			if ( $host && ! self::in_list( $host, self::HOSTS ) ) {
				$hosts[] = $host;
			}
		}
		if ( ! $hosts ) {
			return '';
		}
		if ( preg_match( '~\blocation\b\s*(?:\.\s*href\s*)?=[^=]|\blocation\s*\.\s*(?:replace|assign)\s*\(|\bwindow\s*\.\s*open\s*\(~i', $text ) ) {
			return 'packed script that sends to ' . $hosts[0];
		}
		return preg_match( '~<script|createElement\s*\(\s*["\'](?:script|iframe)|\bgetScript\s*\(|\bimportScripts\s*\(|\bimport\s*\(~i', $text ) ? 'packed script that loads from ' . $hosts[0] : '';
	}

	/**
	 * Scripts and frames of unknown servers.
	 *
	 * @param string $text Text.
	 * @param array  $own  Hosts of this website.
	 * @param array  $r    Result of judge(). Changed by this function.
	 */
	private static function scripts( $text, $own, &$r ) {
		$n = preg_match_all( '~<(script|iframe)\b([^>]*?\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))[^>]*)|\.src\s*=\s*(?:"((?:https?:)?//[^"]+)"|\'((?:https?:)?//[^\']+)\')~i', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		if ( false === $n ) {
			$r['unread'] = true;
			return;
		}
		foreach ( $m as $one ) {
			$url  = end( $one )[0];
			$host = self::foreign( $url, $own );
			if ( ! $host || self::in_list( $host, self::HOSTS ) ) {
				continue;
			}
			$tag    = isset( $one[2][0] ) ? $one[2][0] : '';
			$hidden = isset( $one[1][0] ) && 'iframe' === strtolower( $one[1][0] ) && preg_match( '~' . self::HIDES . '|\b(?:width|height)\s*[=:]\s*["\']?\s*[01](?:px)?\s*(?:["\'\s;>]|$)~i', $tag );
			$cheap  = preg_match( self::CHEAP, $host ) || preg_match( '~^(?:\d{1,3}(?:\.\d{1,3}){3}|0x[0-9a-f]+|\d{8,10}|\[.*)$~i', $host );
			if ( $cheap || $hidden ) {
				$r['script'] = $r['script'] ? $r['script'] : ( $hidden ? 'hidden frame of ' : 'script of ' ) . $host;
			}
			$r['hosts'][] = $host;
		}
	}

	/**
	 * Inside of the elements that a visitor cannot see.
	 *
	 * @param string $text Text.
	 * @param array  $r    Result of judge(). Changed by this function.
	 * @return array Each: piece of HTML, how hidden: 2 = outside the screen, without a size or by a script, 1 = display none,
	 *               0 = it opens with a click.
	 */
	private static function invisible( $text, &$r ) {
		$out   = array();
		$style = '[^>]*?\sstyle\s*=\s*(?:"[^"]*?(?:' . self::HIDES . ')[^"]*"|\'[^\']*?(?:' . self::HIDES . ')[^\']*\')[^>]*>';
		$ids   = array();
		// Hidden by a small script after the element.
		if ( preg_match_all( '~getElementById\(\s*["\']([\w-]+)["\']\s*\)\.style\.(?:display|visibility)\s*=\s*["\'](?:none|hidden)~i', $text, $m ) ) {
			$ids = array_slice( array_unique( $m[1] ), 0, 20 );
		}
		$start = '~<(div|span|p|ul|ol|section|font|b|i|marquee|table|td|center|article)\b(?:' . $style . ( $ids ? '|[^>]*?\sid\s*=\s*["\'](?:' . implode( '|', array_map( 'preg_quote', $ids ) ) . ')["\'][^>]*>' : '' ) . ')~i';
		$n     = preg_match_all( $start, $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		if ( false === $n ) {
			$r['unread'] = true;
			return array();
		}
		foreach ( array_slice( $m, 0, 200 ) as $one ) {
			$from = $one[0][1] + strlen( $one[0][0] );
			$part = substr( $text, $from, 20000 );
			$open = 1;
			$end  = strlen( $part );
			// Up to the tag that closes this element.
			preg_match_all( '~<(/?)' . $one[1][0] . '\b~i', $part, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			foreach ( $tags as $tag ) {
				$open += '/' === $tag[1][0] ? -1 : 1;
				if ( 0 === $open ) {
					$end = $tag[0][1];
					break;
				}
			}
			$how = 2;
			if ( preg_match( '~' . self::HIDES . '~i', $one[0][0] ) && ! preg_match( self::AWAY, $one[0][0] ) ) {
				$how = preg_match( self::OPENS, $one[0][0] ) ? 0 : ( preg_match( '~display\s*:\s*none~i', $one[0][0] ) ? 1 : 2 );
			}
			$out[] = array( substr( $part, 0, $end ), $how );
		}
		return $out;
	}

	/**
	 * Links to other websites that are not on the list of normal ones.
	 *
	 * @param string $text Text.
	 * @param array  $own  Hosts of this website.
	 * @param array  $r    Result of judge(). Changed by this function.
	 * @return array Each: host, spam word or empty, place.
	 */
	private static function anchors( $text, $own, &$r ) {
		$n = preg_match_all( '~<a\b[^>]*?\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))[^>]*>(.{0,400}?)</a~is', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		if ( false === $n ) {
			$r['unread'] = true;
			return array();
		}
		$out = array();
		foreach ( $m as $one ) {
			$url  = '' !== $one[1][0] ? $one[1][0] : ( '' !== $one[2][0] ? $one[2][0] : $one[3][0] );
			$host = self::foreign( $url, $own );
			// Links to WhatsApp, Facebook and the like are never spam, whatever their text says.
			if ( $host && ! self::in_list( $host, self::HOSTS ) ) {
				$words = self::spam_word( wp_strip_all_tags( $one[4][0] ) . ' ' . str_replace( array( '-', '_', '/', '+', '.' ), ' ', rawurldecode( $url ) ) );
				$out[] = array( $host, $words ? $words : ( preg_match( self::SPAM_HOST, $host ) ? $host : '' ), $one[0][1] );
			}
		}
		return $out;
	}

	/**
	 * First word of the usual spam in a text.
	 *
	 * @param string $text Text, also with broken letters.
	 * @return string
	 */
	public static function spam_word( $text ) {
		$text = preg_match( '~~u', $text ) ? $text : (string) preg_replace( '~[^\x20-\x7e]+~', ' ', $text );
		return preg_match( self::SPAM, $text, $m ) ? strtolower( $m[0] ) : '';
	}

	/**
	 * Is this word normal on a website about this?
	 *
	 * @param string $word  Word of the usual spam, or a host with one.
	 * @param string $about What the website is about.
	 * @return bool
	 */
	public static function own_subject( $word, $about ) {
		if ( '' !== $word && false !== stripos( $about, $word ) ) {
			return true;
		}
		if ( preg_match( self::ONLY_SPAM, $word ) ) {
			return false;
		}
		foreach ( self::SUBJECTS as $one ) {
			if ( preg_match( $one[0], $word ) && preg_match( $one[1], $about ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Do the name, the menu or the old pages use words of this subject themselves? A hotel can write about casinos, but
	 * nobody sees that there.
	 *
	 * @param string $word  Word of the usual spam.
	 * @param string $about What the website is about.
	 * @return bool
	 */
	public static function visible_subject( $word, $about ) {
		foreach ( self::SUBJECTS as $one ) {
			if ( preg_match( $one[0], $word ) ) {
				return 1 === preg_match( $one[0], $about );
			}
		}
		return false !== stripos( $about, $word );
	}

	/**
	 * What this website is about: its name, description, addresses and menus. A subject of at least three of its oldest
	 * pages and products counts too. Only old ones, because the pages of a hacker come later.
	 *
	 * @return string
	 */
	private static function about() {
		global $wpdb;
		$out = get_option( 'blogname' ) . ' ' . get_option( 'blogdescription' ) . ' ' . implode( ' ', self::own_hosts() );
		foreach ( array_slice( array_unique( array_filter( (array) get_nav_menu_locations() ) ), 0, 5 ) as $menu ) {
			foreach ( array_slice( (array) wp_get_nav_menu_items( $menu ), 0, 60 ) as $item ) {
				$out .= is_object( $item ) ? ' ' . $item->title : '';
			}
		}
		$titles = (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_title FROM $wpdb->posts WHERE post_type IN ( 'page', 'product' ) AND post_status = 'publish' AND post_date_gmt < %s ORDER BY ID LIMIT 200", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
		foreach ( self::SUBJECTS as $one ) {
			$some = preg_grep( str_replace( '~iu', '', $one[0] ) . '|' . substr( $one[1], 1 ), array_map( 'strval', $titles ) );
			if ( $some && count( $some ) >= 3 ) {
				$out .= ' ' . implode( ' ', array_slice( $some, 0, 3 ) );
			}
		}
		return substr( wp_strip_all_tags( $out ), 0, 5000 );
	}

	/**
	 * Spam links. A word of the usual spam is one sign. Others are: the link is hidden, a word that only spam uses, many
	 * links. Two signs are a finding, one is only information. That the website itself is about this excuses links that a
	 * visitor can see, and up to three with display none, as tabs and menus have it. Never links outside the screen or
	 * without a size.
	 *
	 * @param string $text  Text.
	 * @param array  $own   Hosts of this website.
	 * @param string $about What the website is about.
	 * @param array  $r     Result of judge(). Changed by this function.
	 */
	private static function links( $text, $own, $about, &$r ) {
		if ( false === stripos( $text, '<a' ) ) {
			return;
		}
		$strange = array();
		foreach ( self::invisible( $text, $r ) as $one ) {
			list( $part, $hidden ) = $one;

			$n     = 0;
			$other = 0;
			foreach ( self::anchors( $part, $own, $r ) as $a ) {
				if ( $a[1] ) {
					$ours = self::own_subject( $a[1], $about );
					++$n;
					$other += $ours ? 0 : 1;
					if ( 2 === $hidden || $n > 3 || $other > 2 || ( $hidden && $other ) || preg_match( self::ONLY_SPAM, $a[1] ) ) {
						$r['spam'] = 'hidden link: ' . $a[1] . ' (' . $a[0] . ')';
						return;
					}
					if ( ! $ours ) {
						$r['weak']['link with a word of spam'] = $a[1] . ' (' . $a[0] . ')';
					}
				}
				$strange[ $a[0] ] = max( $hidden, isset( $strange[ $a[0] ] ) ? $strange[ $a[0] ] : 0 );
			}
		}
		if ( count( array_filter( $strange ) ) >= 5 ) {
			$r['spam'] = 'hidden links to ' . count( array_filter( $strange ) ) . ' websites, such as ' . key( array_filter( $strange ) );
			return;
		}
		$open  = array();
		$hosts = array();
		$only  = 0;
		foreach ( self::anchors( $text, $own, $r ) as $a ) {
			if ( $a[1] && ! self::own_subject( $a[1], $about ) ) {
				$open[]  = $a[1] . ' (' . $a[0] . ')';
				$hosts[] = $a[0];
				$only   += preg_match( self::ONLY_SPAM, $a[1] );
			}
		}
		if ( count( $open ) < 3 ) {
			return;
		}
		// An article links to a few sources once. Spam repeats one website, or comes in larger numbers.
		if ( $only || max( array_count_values( $hosts ) ) >= 3 || count( $open ) >= 5 ) {
			$r['spam'] = count( $open ) . ' links: ' . $open[0];
		} else {
			$r['weak']['links with words of spam'] = count( $open ) . ' links: ' . $open[0];
		}
	}

	/**
	 * Does this name look like made by a machine?
	 *
	 * @param string $name Name of an option or a timed job.
	 * @return bool
	 */
	public static function random_name( $name ) {
		$name = (string) preg_replace( '~^(?:wp)?_~', '', $name );
		if ( preg_match( '~^(?:[0-9]{6,}|[0-9a-f]{16,})$~', $name ) ) {
			return true;
		}
		if ( ! preg_match( '~^[a-z0-9]{10,64}$~i', $name ) ) {
			return false;
		}
		// Many changes between letters and numbers, or hardly a vowel.
		$turns = preg_match_all( '~[a-z](?=\d)|\d(?=[a-z])~i', $name );
		return $turns >= 4 || strlen( (string) preg_replace( '~[^aeiouy]~i', '', $name ) ) < 0.13 * strlen( $name );
	}

	/**
	 * Is most of this value one coded piece?
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_coded( $value ) {
		if ( strlen( $value ) < 300 || ! preg_match_all( '~[A-Za-z0-9+/=_-]{200,}+~', $value, $m ) ) {
			return false;
		}
		return strlen( implode( '', $m[0] ) ) > 0.5 * strlen( $value );
	}

	/**
	 * Is this the answer about a new version that a paid plugin keeps under a sum as name? The updater of EDD Software
	 * Licensing does that, in many plugins: timeout and value, and value is JSON with new_version and slug, or empty.
	 *
	 * With a script or coded pieces in it, it is not. Only the download link has a long key: that is one short address in
	 * a field of its own.
	 *
	 * @param string $value The complete value.
	 * @return bool
	 */
	public static function is_update_cache( $value ) {
		$all = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore
		if ( ! is_array( $all ) || ! isset( $all['timeout'] ) || ! is_int( $all['timeout'] ) || ! array_key_exists( 'value', $all ) ) {
			return false;
		}
		$json = $all['value'];
		if ( in_array( $json, array( null, false, '', 'false', 'null' ), true ) ) {
			$json = array();
		} else {
			$json = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( ! is_array( $json ) || ! isset( $json['new_version'], $json['slug'] ) || ! is_string( $json['new_version'] ) || ! is_string( $json['slug'] ) ) {
				return false;
			}
		}
		foreach ( array( 'package', 'download_link', 'download_url' ) as $key ) {
			if ( isset( $json[ $key ] ) && is_string( $json[ $key ] ) && preg_match( '~^https?://[^\s"\'<>\\\\]{1,1000}$~D', $json[ $key ] ) ) {
				unset( $json[ $key ] );
			}
		}
		unset( $all['value'] );
		// Written again, also the names of the fields, so that no letter hides behind its number.
		$text = wp_json_encode( array( $json, $all ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $text ) && ! self::has_script( $text ) && ! self::has_coded_pieces( $text );
	}

	/**
	 * Is there a script or PHP code in this text?
	 *
	 * @param string $text Text.
	 * @return bool Yes also when PHP gave up.
	 */
	private static function has_script( $text ) {
		return 0 !== preg_match( '~<script|javascript:|<\?(?:php|=)|\bev' . 'al\s*\(|fromCharCode|<[a-z][^<>]{0,1000}\son[a-z]{3,20}\s*=~i', $text );
	}

	/**
	 * Are there coded pieces in this text, one long or many short ones? Real pictures do not count. A coded piece
	 * changes from small letters to capitals, and between letters and numbers, all the time. Words, addresses and names of
	 * functions do not. The same piece again counts once.
	 *
	 * @param string $text Text.
	 * @return bool Yes also when PHP gave up.
	 */
	private static function has_coded_pieces( $text ) {
		$text = preg_replace_callback(
			'~data:image/(?:png|jpe?g|gif|webp);base64,([A-Za-z0-9+/=]++)~i',
			static function ( $m ) {
				$bin = (string) GuardNgin_Sight::ask( 'base64_decode', $m[1] );
				return preg_match( '~^(?:\x89PNG\r\n|\xFF\xD8\xFF|GIF8[79]a|RIFF.{4}WEBP)~s', $bin ) && ! self::has_script( $bin ) ? ' ' : $m[1];
			},
			$text
		);
		// Lines that only divide a text.
		$text = null === $text ? null : preg_replace( '~([=_+/-])\1{3,}+~', ' ', $text );
		if ( null === $text || 0 !== preg_match( '~[A-Za-z0-9+/=_-]{200}~', $text ) || false === preg_match_all( '~[A-Za-z0-9+/=_-]{16,}+~', $text, $m ) ) {
			return true;
		}
		$sum = 0;
		foreach ( array_unique( $m[0] ) as $one ) {
			$turns = preg_match_all( '~[a-z](?=[A-Z0-9])|[A-Z](?=[0-9])|[0-9](?=[A-Za-z])~', $one );
			$sum  += $turns >= 0.25 * strlen( $one ) ? strlen( $one ) : 0;
		}
		return $sum >= 300;
	}

	/**
	 * Judge one option.
	 *
	 * @param string    $name  Name.
	 * @param string    $value Value as it is in the database, or a piece of it.
	 * @param array     $own   Hosts of this website.
	 * @param string    $about What the website is about.
	 * @param bool|null $cache Is the complete value the answer about a new version? Null = this is the complete value.
	 * @return array As judge(), and odd = a random name: always when it is a sum, else with a large coded value.
	 */
	public static function judge_option( $name, $value, $own, $about = '', $cache = null ) {
		$none = array( 'code' => '', 'spam' => '', 'script' => '', 'weak' => array(), 'hosts' => array(), 'unread' => false, 'odd' => false );
		// Our own results and events show what was found, so they would be found again. News of other websites is not ours.
		if ( in_array( $name, array( 'guardngin_results', 'guardngin_jobs', 'guardngin_events', 'guardngin_history' ), true ) || preg_match( '~^_(?:site_)?transient_(?:timeout_|feed_|dash_)~', $name ) ) {
			return $none;
		}
		if ( GuardNgin_Maintenance::OPTION === $name ) {
			$value = GuardNgin_Maintenance::read_for_signs( $value );
		}
		$r        = self::judge( $value, $own, $about );
		if ( preg_match( self::SUM, $name ) ) {
			$r['odd'] = $r['code'] || ! ( null === $cache ? self::is_update_cache( $value ) : $cache );
		} else {
			$r['odd'] = self::random_name( $name ) && ( $r['code'] || self::is_coded( $value ) );
		}
		if ( 0 === strpos( $name, '_transient_' ) || 0 === strpos( $name, '_site_transient_' ) ) {
			// Answers of other servers, kept for a short time: only hidden code counts.
			$r = array_merge( $none, array( 'code' => $r['code'], 'unread' => $r['unread'] ) );
		}
		return $r;
	}

	/**
	 * Where to look in the database: settings, contents, and the pages of page builders. Not what visitors sent.
	 *
	 * @return array Each: id column, name column, text column, tables and condition, table, id column in it.
	 */
	private static function sources() {
		global $wpdb;
		return array(
			array( 'option_id', 'option_name', 'option_value', "$wpdb->options WHERE 1 = 1", $wpdb->options, 'option_id' ),
			array( 'ID', 'post_type', 'post_content', "$wpdb->posts WHERE post_content <> '' AND post_status NOT IN ( 'trash', 'auto-draft' ) AND post_type NOT IN ( 'revision', 'oembed_cache', 'flamingo_inbound', 'flamingo_outbound', 'flamingo_contact', 'feedback', 'nf_sub', 'scheduled-action' )", $wpdb->posts, 'ID' ),
			array( 'm.meta_id', "CONCAT( p.post_type, ' ', p.ID )", 'm.meta_value', "$wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key IN ( '_elementor_data', '_fl_builder_data', '_bricks_page_content_2', '_bricks_page_header_2', '_bricks_page_footer_2', 'ct_builder_shortcodes', 'ct_builder_json' ) AND p.post_type <> 'revision' AND p.post_status NOT IN ( 'trash', 'auto-draft' )", $wpdb->postmeta, 'meta_id' ),
		);
	}

	/**
	 * Hidden code, spam links and scripts of unknown servers in the database, a few rows at a time.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function database( $job ) {
		global $wpdb;
		$job->data += array( 'from' => 0, 'at' => 0, 'end' => 0, 'about' => '', 'rows' => 0, 'failed' => 0, 'odd' => array(), 'code' => array(), 'spam' => array(), 'script' => array(), 'weak' => array(), 'hosts' => array(), 'unread' => array(), 'sums' => array() );
		$all        = self::sources();
		$own        = self::own_hosts();
		if ( '' === $job->data['about'] ) {
			$job->data['about'] = self::about();
		}
		while ( isset( $all[ $job->data['from'] ] ) ) {
			list( $id, $name, $text, $where, $table, $key ) = $all[ $job->data['from'] ];
			if ( $job->data['at'] >= $job->data['end'] ) {
				// The next rows of the table by their number, so that the database never has to go through all of it at once.
				$end = $wpdb->get_var( $wpdb->prepare( "SELECT MAX( id ) FROM ( SELECT $key AS id FROM $table WHERE $key > %d ORDER BY $key LIMIT %d ) AS part", $job->data['at'], self::ROWS ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( $wpdb->last_error ) {
					++$job->data['failed'];
				}
				if ( ! $end || $wpdb->last_error ) {
					++$job->data['from'];
					$job->data['at']  = 0;
					$job->data['end'] = 0;
					continue;
				}
				$job->data['end'] = (int) $end;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $id AS id, $name AS name, CHAR_LENGTH( $text ) AS size, LEFT( $text, %d ) AS text FROM $where AND $id > %d AND $id <= %d ORDER BY $id LIMIT 10", self::PIECE, $job->data['at'], $job->data['end'] ) );
			if ( $wpdb->last_error || ! is_array( $rows ) ) {
				++$job->data['failed'];
				$rows = array();
			}
			foreach ( $rows as $row ) {
				self::row( $job, $row, $job->data['from'], $own );
				$job->data['at'] = (int) $row->id;
				++$job->data['rows'];
				if ( ! GuardNgin_Job::more() ) {
					return null;
				}
			}
			if ( count( $rows ) < 10 ) {
				$job->data['at'] = $job->data['end'];
				if ( ! GuardNgin_Job::more() ) {
					return null;
				}
			}
		}
		return self::report( $job->data );
	}

	/**
	 * Judge one row, a long one in pieces.
	 *
	 * @param GuardNgin_Job $job   Findings.
	 * @param object        $row   id, name, size, text.
	 * @param int           $from  Number of the source.
	 * @param array         $own   Hosts of this website.
	 */
	private static function row( $job, $row, $from, $own ) {
		global $wpdb;
		$about = $job->data['about'];
		list( $id, , $text, $where ) = self::sources()[ $from ];

		$label = 0 === $from ? ( 0 === strpos( $row->name, 'widget_' ) ? 'widgets (' . $row->name . ')' : 'setting ' . substr( $row->name, 0, 80 ) ) : ( 1 === $from ? $row->name . ' ' . $row->id : $row->name );
		$step  = self::PIECE - 5000;
		$cache = null;
		if ( 0 === $from && (int) $row->size > self::PIECE && preg_match( self::SUM, $row->name ) ) {
			// One piece alone does not say what it is.
			$cache = (int) $row->size <= self::WHOLE && self::is_update_cache( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_id = %d", $row->id ) ) );
		}
		$whole = (string) $row->size;
		$found = array();
		for ( $at = 0, $part = (string) $row->text; ; ) {
			$whole = md5( $whole . $part );
			$r     = 0 === $from ? self::judge_option( $row->name, $part, $own, $about, $cache ) : self::judge( $part, $own, $about ) + array( 'odd' => false );
			if ( $r['odd'] || ( 0 === $from && $r['code'] ) ) {
				$job->data['odd'][ $label ] = $r['code'];
				$found['odd']               = 1;
			} elseif ( $r['code'] ) {
				$job->data['code'][ $label ] = $r['code'];
				$found['code']               = 1;
			}
			foreach ( array( 'spam', 'script' ) as $k ) {
				if ( $r[ $k ] ) {
					$found[ $k ] = 1;
				}
				if ( $r[ $k ] && count( $job->data[ $k ] ) < 200 ) {
					$job->data[ $k ][ $label ] = $r[ $k ];
				}
			}
			foreach ( $r['weak'] as $kind => $piece ) {
				if ( count( $job->data['weak'] ) < 200 ) {
					$job->data['weak'][ $label ] = $kind . ': ' . $piece;
				}
			}
			foreach ( $r['hosts'] as $host ) {
				if ( count( $job->data['hosts'] ) < 200 ) {
					$job->data['hosts'] += array( $host => $label );
				}
			}
			if ( $r['unread'] ) {
				$job->data['unread'][ $label ] = 1;
			}
			$at += $step;
			if ( $at >= (int) $row->size - 5000 ) {
				break;
			}
			if ( $at > 50 * $step ) {
				$job->data['unread'][ $label ] = 1;
				break;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL
			$part = (string) $wpdb->get_var( $wpdb->prepare( "SELECT SUBSTRING( $text, %d, %d ) FROM $where AND $id = %d", $at + 1, self::PIECE, $row->id ) );
			if ( '' === $part ) {
				$job->data['unread'][ $label ] = 1;
				break;
			}
		}
		foreach ( array_keys( $found ) as $k ) {
			// The point shows one small piece of the row. Ignoring ends when anything in one of these rows changes.
			$job->data['sums'][ $k ] = md5( ( isset( $job->data['sums'][ $k ] ) ? $job->data['sums'][ $k ] : '' ) . "$from $row->id $whole" );
		}
	}

	/**
	 * The findings as points.
	 *
	 * @param array $d Findings.
	 * @return array
	 */
	public static function report( $d ) {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$all  = ! $d['failed'] && ! $d['unread'];
		$list = static function ( $what ) use ( $t ) {
			$lines = array();
			foreach ( $what as $label => $piece ) {
				$lines[] = $label . ( '' === $piece ? '' : ' [' . $piece . ']' );
			}
			return $t::join( $lines, 6 );
		};
		$sum  = static function ( $k ) use ( $d ) {
			return GuardNgin_Ignored::exact( array( $d[ $k ], isset( $d['sums'][ $k ] ) ? $d['sums'][ $k ] : '' ) );
		};
		// Somebody has edited one of these pages: look again soon, and not only in a week.
		$seen = static function ( $what ) {
			return array( 'seen' => GuardNgin_Again::seen( array(), array_values( preg_filter( '~^[\w-]+ (\d+)$~D', '$1', array_map( 'strval', array_keys( $what ) ) ) ) ) );
		};
		if ( $d['odd'] ) {
			$out[] = $t::item( 'security-odd-options', 'ask', 'Settings with a random name or hidden code: ' . count( $d['odd'] ), $list( $d['odd'] ) . '. A hacker can keep a copy here. Ask the hosting company for a copy of these rows of the options table, to see what they are, before anybody deletes them.' ) + $sum( 'odd' );
		} elseif ( $all ) {
			$out[] = $t::item( 'security-odd-options', 'ok', 'No settings with a random name or hidden code' );
		}
		if ( $d['code'] ) {
			$out[] = $t::item( 'security-odd-content', 'ask', 'Pages with hidden code: ' . count( $d['code'] ), $list( $d['code'] ) . '. The number is the one in the address when you edit the page. Make a backup before you change anything, and find out how it came there.' ) + $sum( 'code' ) + $seen( $d['code'] );
		}
		if ( $d['spam'] ) {
			$out[] = $t::item( 'hacked-spam', 'ask', 'Spam links on this website: ' . count( $d['spam'] ), $list( $d['spam'] ) . '. Usually put there by a hacker, and often not visible. The number is the one in the address when you edit the page. Make a backup before you take them out, and find out how they came there.' ) + $sum( 'spam' ) + $seen( $d['spam'] );
		}
		$weak = array_diff_key( $d['weak'], $d['odd'], $d['code'], $d['spam'], $d['script'] );
		if ( $weak ) {
			$out[] = $t::item( 'hacked-weak', 'info', 'Small signs that are usually normal: ' . count( $weak ), $list( $weak ) . '. One such sign alone is no hack: hotels, clinics, lenders, booking windows and old sliders have them. Look at them when something else is found too.' );
		}
		if ( $d['script'] ) {
			$out[] = $t::item( 'hacked-scripts', 'ask', 'Doubtful scripts or hidden frames: ' . count( $d['script'] ), $list( $d['script'] ) . '. Normal services do not use such addresses, or several of these signs together. Find out who put it there. The number is the one in the address when you edit the page.' ) + $sum( 'script' ) + $seen( $d['script'] );
		} elseif ( $d['hosts'] ) {
			$hosts = array();
			foreach ( $d['hosts'] as $host => $label ) {
				$hosts[] = $host . ' (' . $label . ')';
			}
			$out[] = $t::item( 'hacked-scripts', 'info', 'Scripts and frames of servers that GuardNgin does not know: ' . count( $d['hosts'] ), $t::join( $hosts, 10 ) . '. Usually a booking, chat or map service. Look whether the website really uses them.' );
		}
		$out[] = $t::item( 'hacked-database', $all ? 'ok' : 'ask', $all ? 'The database was looked through: ' . $d['rows'] . ' settings and pages' : 'A part of the database could not be looked through', $all ? 'Settings, widgets, pages and page builders. Tables of other plugins are not part of it.' : ( $d['failed'] ? 'The database gave no answer ' . $d['failed'] . ' times. ' : '' ) . ( $d['unread'] ? 'Too long or not readable: ' . $t::join( array_keys( $d['unread'] ) ) . '. ' : '' ) . 'Check again. When it stays, look at these places yourself.' ) + ( $all ? array() : array( 'unknown' => 'try' ) );
		return $out;
	}

	/**
	 * Timed jobs: a random name, hidden code in the job, or code from a place where no plugin is.
	 *
	 * Jobs whose plugin is gone are in the module Errors.
	 *
	 * @return array
	 */
	public static function timers() {
		global $wp_filter;
		$t   = 'GuardNgin_Tools';
		$own = self::own_hosts();
		$bad = array();
		$is  = array();
		$at  = array();
		$names = array(); // A job can wait for more than one time.
		$all = _get_cron_array();
		if ( ! $all ) {
			// WordPress always has some.
			return array( $t::item( 'hacked-timers', 'ask', 'The timed jobs could not be read', 'The option "cron" is damaged or empty. Check again, then look with the plugin WP Crontrol.' ) + array( 'unknown' => 'try' ) );
		}
		foreach ( $all as $hooks ) {
			foreach ( (array) $hooks as $hook => $jobs ) {
				$names[ $hook ] = 1;
				$files          = array();
				$calls = isset( $wp_filter[ $hook ] ) && is_object( $wp_filter[ $hook ] ) ? (array) $wp_filter[ $hook ]->callbacks : array();
				foreach ( $calls as $list ) {
					foreach ( $list as $one ) {
						$files[] = self::file_of( $one['function'] );
					}
				}
				$args = (string) wp_json_encode( wp_list_pluck( (array) $jobs, 'args' ) );
				$why  = self::judge_timer( (string) $hook, $args, array_filter( $files ), $own );
				if ( $why ) {
					$bad[ $hook ] = substr( $hook, 0, 60 ) . ' (' . $why . ')';
					// With a random name alone the values say nothing: they can be other ones every day.
					$is[] = array( $hook, $why, self::HIDDEN === $why ? $args : '' );
					$at   = 0 === strpos( $why, self::PLACE ) ? array_merge( $at, array_filter( $files ) ) : $at;
				}
			}
		}
		return array( $t::item( 'hacked-timers', $bad ? 'ask' : 'ok', $bad ? 'Doubtful timed jobs: ' . count( $bad ) : 'No doubtful timed jobs: ' . count( $names ) . ' looked at', $bad ? $t::join( $bad, 6 ) . '. A hacker uses a timed job to come back after a clean-up. The plugin WP Crontrol shows what each one does. Find its owner before you delete it.' : '' ) + GuardNgin_Ignored::exact( $is, $at ) );
	}

	/** What judge_timer() says: hidden code in its values, or its code is in an odd place. */
	const HIDDEN = 'hidden code in it';
	const PLACE  = 'its code is in ';

	/**
	 * What is wrong with this timed job?
	 *
	 * @param string $hook  Name.
	 * @param string $args  Its values, as JSON.
	 * @param array  $files Files with the code that it starts.
	 * @param array  $own   Hosts of this website.
	 * @return string Empty = nothing.
	 */
	public static function judge_timer( $hook, $args, $files, $own ) {
		$r = self::judge( $args, $own );
		if ( $r['code'] ) {
			return self::HIDDEN;
		}
		$home = array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root(), ABSPATH . 'wp-includes', ABSPATH . 'wp-admin' );
		foreach ( $files as $f ) {
			$is = false;
			foreach ( $home as $dir ) {
				$real = GuardNgin_Sight::ask( 'realpath', $dir );
				$path = wp_normalize_path( $f );
				$is   = $is || 0 === strpos( $path, wp_normalize_path( $dir ) . '/' ) || ( $real && 0 === strpos( $path, wp_normalize_path( $real ) . '/' ) );
			}
			if ( ! $is && ! ( dirname( wp_normalize_path( $f ) ) === wp_normalize_path( WP_CONTENT_DIR ) && in_array( basename( $f ), array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'sunrise.php' ), true ) ) ) {
				return self::PLACE . GuardNgin_Tools::short( $f );
			}
		}
		return self::random_name( $hook ) ? 'random name' : '';
	}

	/**
	 * The file with the code of a hook.
	 *
	 * @param mixed $call Callback.
	 * @return string Empty for code of PHP itself.
	 */
	private static function file_of( $call ) {
		try {
			if ( is_string( $call ) && strpos( $call, '::' ) ) {
				$call = explode( '::', $call, 2 );
			}
			if ( is_array( $call ) && 2 === count( $call ) ) {
				$f = method_exists( $call[0], $call[1] ) ? new ReflectionMethod( $call[0], $call[1] ) : new ReflectionClass( $call[0] );
			} elseif ( is_object( $call ) && ! $call instanceof Closure ) {
				$f = new ReflectionClass( $call );
			} elseif ( is_string( $call ) || $call instanceof Closure ) {
				$f = new ReflectionFunction( $call );
			} else {
				return '';
			}
			return (string) preg_replace( '~\(\d+\) : .*$~s', '', (string) $f->getFileName() );
		} catch ( Throwable $e ) { // Also a TypeError: another plugin can write anything there.
			return '';
		}
	}

	/** Who asks for a page: name => browser, address where the visitor comes from. */
	const EYES = array(
		'visitor' => array( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', '' ),
		'google'  => array( 'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '' ),
		'phone'   => array( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', '' ),
		'search'  => array( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', 'https://www.google.com/' ),
	);

	/** Answers of a firewall that refuses. "Not found" is none of them. */
	const REFUSED = array( 401, 403, 406, 429, 503 );

	/** What this check cannot see. */
	const LIMIT = 'A hacker who looks at the internet address of Google itself is not found this way: the URL inspection in Google Search Console shows what Google really gets.';

	/**
	 * Some pages as a visitor with a computer and with a phone, as Google (which looks with a phone), and as a visitor
	 * with a phone who comes from a Google search. A difference to both normal visitors counts, and only when
	 * it is there twice, because pages with changing parts are normal.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function google( $job ) {
		if ( ! isset( $job->data['pages'] ) ) {
			$job->data['pages'] = array_slice( GuardNgin_Tools::sample_pages(), 0, 3 );
		}
		$aios       = (array) get_option( 'aio_wp_security_configs', array() );
		$job->data += array( 'got' => array(), 'bad' => array(), 'all' => array(), 'unread' => array(), 'n' => 0, 'broke' => false, 'others' => false, 'closed' => GuardNgin_Tools::active( 'all-in-one-wp-security-and-firewall/wp-security.php' ) && ( ! empty( $aios['aiowps_block_fake_googlebots'] ) || ! empty( $aios['block_fake_googlebots'] ) ) );
		$own        = self::own_hosts();
		$eyes       = $job->data['closed'] ? array( 'visitor', 'phone', 'search' ) : array( 'visitor', 'phone', 'google', 'search' );
		while ( $job->data['pages'] ) {
			$name = key( $job->data['pages'] );
			$url  = current( $job->data['pages'] );
			$n    = array_sum( array_map( 'count', $job->data['got'] ) );
			$once = count( $eyes );
			if ( $n < $once || ( $n < 2 * $once && self::differences( $job->data['got'] )['bad'] ) ) {
				$who = $eyes[ $n % $once ];
				// Another address each time, so that no cache answers with the page of somebody else.
				$r = GuardNgin_Tools::get( add_query_arg( 'gnlook', wp_rand( 100000, 999999 ), $url ), array( 'user-agent' => self::EYES[ $who ][0], 'headers' => self::EYES[ $who ][1] ? array( 'referer' => self::EYES[ $who ][1] ) : array() ) );

				$job->data['got'][ $who ][] = self::seen( $r, $own );
			} else {
				$r = self::differences( $job->data['got'] );
				if ( $r['bad'] ) {
					$job->data['bad'][] = $name . ': ' . implode( ', ', $r['bad'] );
					$job->data['all'][] = array( $name, self::differences( $job->data['got'], PHP_INT_MAX )['bad'] );
				} elseif ( $r['unread'] ) {
					$job->data['unread'][] = $name . ': ' . implode( ', ', $r['unread'] );
					$seen                  = $job->data['got'];
					$google                = array_diff( array_column( isset( $seen['google'] ) ? $seen['google'] : array(), 'code' ), array( 200 ) );
					// Did only the name of Google get no page, and did a firewall say so?
					$job->data['others'] = $job->data['others'] || ! $google || array_diff( $google, self::REFUSED ) || array_diff( array_column( array_merge( ...array_values( array_diff_key( $seen, array( 'google' => 1 ) ) ) ), 'code' ), array( 200 ) );
					$code                 = max( array_column( array_merge( ...array_values( $job->data['got'] ) ), 'code' ) ); // lane 155
					$job->data['broke']   = $job->data['broke'] || GuardNgin_Breaks::is_itself( $code, $url );
				}
				++$job->data['n'];
				array_shift( $job->data['pages'] );
				$job->data['got'] = array();
			}
			if ( $job->data['pages'] && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		return array( self::judge_google( $job->data['bad'], $job->data['unread'], $job->data['closed'], $job->data['n'], $job->data['all'], $job->data['broke'], $job->data['unread'] && ! $job->data['others'] ) );
	}

	/**
	 * The point about Google.
	 *
	 * @param array $bad    Differences.
	 * @param array $unread Pages that could not be compared.
	 * @param bool  $closed The security plugin refuses everybody who says to be Google.
	 * @param int   $n      Pages.
	 * @param array $all    The differences, nothing left out.
	 * @param bool  $broke  lane 155. The website itself broke off, see GuardNgin_Breaks::is_itself().
	 * @param bool  $name   A firewall refuses only the name of Google, and everybody else got the page. That is the same every time.
	 * @return array
	 */
	public static function judge_google( $bad, $unread, $closed, $n, $all = array(), $broke = false, $name = false ) {
		$t = 'GuardNgin_Tools';
		if ( $bad ) {
			return $t::item( 'hacked-google', 'ask', 'The page that Google or its visitors get is not the normal one', implode( '. ', $bad ) . '. This is a usual sign of a hack. Make a backup, then look for the code that does it: changed files, mu-plugins, .htaccess. ' . self::LIMIT ) + GuardNgin_Ignored::exact( array( $bad, $all ) );
		}
		if ( $unread && $broke ) {
			return $t::item( 'hacked-google', 'ask', 'The website broke off, so it is not known whether Google gets the same page', implode( '. ', $unread ) . '. The website itself gave this error, not a firewall. GuardNgin looks again with the next check.' ) + array( 'unknown' => 'try' );
		}
		if ( $unread || ! $n ) {
			return $t::item( 'hacked-google', $name ? 'info' : 'ask', 'It could not be checked whether Google gets the same page', ( $unread ? implode( '. ', $unread ) . '. ' : '' ) . 'Often a firewall or a service in front of the website refuses this check, and that is no hack. Look in Google Search Console with the URL inspection instead.' ) + array( 'unknown' => $name ? 'never' : 'try' );
		}
		if ( $closed ) {
			// Everything else was compared. Only the page for Google itself, and that stays so.
			return $t::item( 'hacked-google', 'info', 'The security plugin blocks this check, so it is not known whether Google gets the same page', 'All-In-One Security blocks everybody who says to be Google, also this check: AIOS > Firewall > PHP rules, "block fake Googlebots". Look in Google Search Console with the URL inspection instead.' ) + array( 'unknown' => 'never' );
		}
		return $t::item( 'hacked-google', 'ok', 'Google gets the same page as a visitor: ' . $n . ( 1 === $n ? ' page' : ' pages' ), self::LIMIT );
	}

	/**
	 * What is on a page, short enough to keep.
	 *
	 * @param array $r   Answer of GuardNgin_Tools::get().
	 * @param array $own Hosts of this website.
	 * @return array code, to = other website it sends to, script = the same written in a script, title, words, hosts, unread.
	 */
	public static function seen( $r, $own ) {
		$out = array( 'code' => $r['code'], 'to' => '', 'script' => '', 'title' => '', 'words' => array(), 'hosts' => array(), 'unread' => false );
		$to  = isset( $r['headers']['location'] ) ? $r['headers']['location'] : '';
		if ( $r['code'] >= 300 && $r['code'] < 400 ) {
			$out['to'] = self::foreign( (string) ( is_array( $to ) ? end( $to ) : $to ), $own );
		}
		if ( 200 !== $r['code'] ) {
			return $out;
		}
		$html = substr( $r['body'], 0, 2 * MB_IN_BYTES );
		// Some send away with a line in the page, not with the answer of the server.
		if ( preg_match( '~<meta\b[^>]*http-equiv\s*=\s*["\']?refresh\b[^>]*url\s*=\s*["\']?\s*((?:https?:)?//[^"\'\s>]+)~i', $html, $m ) ) {
			$out['to'] = self::foreign( $m[1], $own );
		} elseif ( preg_match_all( '~\blocation(?:\.href)?\s*=\s*["\']((?:https?:)?//[^"\']+)|\blocation\.(?:replace|assign)\(\s*["\']((?:https?:)?//[^"\']+)~i', $html, $all, PREG_SET_ORDER ) ) {
			// Buttons do this too, so it counts only when a visitor does not get it, and never for WhatsApp and the like.
			foreach ( $all as $m ) {
				$host = self::foreign( end( $m ), $own );
				if ( $host && ! self::in_list( $host, self::HOSTS ) ) {
					$out['script'] = $host;
					break;
				}
			}
		}
		$out['title'] = preg_match( '~<title\b[^>]*>(.*?)</title>~is', $html, $m ) ? self::excerpt( trim( html_entity_decode( $m[1], ENT_QUOTES ) ) ) : '';
		$text         = wp_strip_all_tags( (string) preg_replace( '~<(script|style)\b.*?</\1>~is', ' ', $html ) );
		$text         = preg_match( '~~u', $text ) ? $text : (string) preg_replace( '~[^\x20-\x7e]+~', ' ', $text );
		if ( false === preg_match_all( self::SPAM, $text . ' ' . $out['title'], $m ) ) {
			$out['unread'] = true;
		} else {
			$out['words'] = array_slice( array_values( array_unique( array_map( 'strtolower', $m[0] ) ) ), 0, 20 );
		}
		$all = array( 'script' => '', 'hosts' => array(), 'unread' => false );
		self::scripts( $html, $own, $all );
		foreach ( self::anchors( $html, $own, $all ) as $a ) {
			if ( ! self::in_list( $a[0], self::HOSTS ) ) {
				$all['hosts'][] = $a[0];
			}
		}
		$out['hosts']  = array_slice( array_values( array_unique( $all['hosts'] ) ), 0, 200 );
		$out['unread'] = $out['unread'] || $all['unread'];
		return $out;
	}

	/**
	 * Compare what the eyes saw. With two looks each, only what was there both times. What a normal visitor gets with a
	 * computer or with a phone is normal, and a title that changes between two normal looks is not compared.
	 *
	 * @param array $got visitor, phone, google, search => list of seen().
	 * @param int   $max Name so many words or websites.
	 * @return array bad, unread.
	 */
	public static function differences( $got, $max = 4 ) {
		$out  = array( 'bad' => array(), 'unread' => array() );
		$me   = $got['visitor'];
		$who  = array( 'phone' => 'a visitor with a phone', 'google' => 'Google', 'search' => 'a visitor from a Google search' );
		$both = static function ( $list, $key ) {
			$sets = array_column( $list, $key );
			return 1 === count( $sets ) ? $sets[0] : array_intersect( ...$sets );
		};
		$mine = static function ( $key ) use ( &$me ) {
			return array_merge( ...array_column( $me, $key ) );
		};
		if ( count( array_filter( array_column( $me, 'to' ) ) ) === count( $me ) ) {
			$out['bad'][] = 'everybody is sent to ' . $me[0]['to'];
			return $out;
		}
		if ( array_filter( array_column( $me, 'code' ), static function ( $c ) {
			return 200 !== $c;
		} ) ) {
			$out['unread'][] = 'the page does not open for a visitor';
			return $out;
		}
		$steady = 1 === count( array_unique( array_column( $me, 'title' ) ) );
		if ( isset( $got['phone'] ) ) {
			$steady = $steady && 1 === count( array_unique( array_column( $got['phone'], 'title' ) ) );
		}
		foreach ( array_intersect_key( $who, $got ) as $eye => $words ) {
			$list = $got[ $eye ];
			$to   = array_unique( array_column( $list, 'to' ) );
			if ( 1 === count( $to ) && $to[0] && ! in_array( $to[0], array_column( $me, 'to' ), true ) ) {
				$out['bad'][] = $words . ' is sent to ' . $to[0];
				continue;
			}
			$to = array_unique( array_column( $list, 'script' ) );
			if ( 1 === count( $to ) && $to[0] && ! in_array( $to[0], array_column( $me, 'script' ), true ) ) {
				$out['bad'][] = $words . ' is sent to ' . $to[0] . ' by a script';
				continue;
			}
			$codes = array_diff( array_column( $list, 'code' ), array( 200 ) );
			if ( $codes ) {
				$out['unread'][] = $words . ( end( $codes ) ? ' gets the answer ' . end( $codes ) : ' gets no answer' );
				if ( 'phone' === $eye ) {
					// Google looks with a phone too: without this there is nothing to compare with.
					return $out;
				}
				continue;
			}
			if ( 'phone' === $eye ) {
				// Another page for phones is normal, only sending them away is not.
				$me = array_merge( $me, $list );
				continue;
			}
			$titles = array_column( $list, 'title' );
			if ( $steady && ! array_intersect( $titles, array_column( $me, 'title' ) ) ) {
				$out['bad'][] = $words . ' gets another title: ' . ( $titles[0] ? $titles[0] : '(empty)' );
			}
			$more = array_diff( $both( $list, 'words' ), $mine( 'words' ) );
			if ( $more ) {
				$out['bad'][] = $words . ' gets spam words: ' . GuardNgin_Tools::join( $more, $max );
			}
			$more = array_diff( $both( $list, 'hosts' ), $mine( 'hosts' ) );
			if ( $more ) {
				$out['bad'][] = $words . ' gets links to ' . GuardNgin_Tools::join( $more, $max );
			}
			if ( array_filter( array_column( array_merge( $list, $me ), 'unread' ) ) ) {
				$out['unread'][] = 'a part of the page could not be read';
			}
		}
		return $out;
	}

	/**
	 * Do robots.txt and the sitemap send Google to another website, or to spam pages on this one?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function sitemap( $job ) {
		$own = self::own_hosts();
		if ( ! isset( $job->data['todo'] ) ) {
			$r         = GuardNgin_Tools::robots();
			$job->data = array( 'todo' => array(), 'guess' => array(), 'bad' => array(), 'spam' => array(), 'related' => array(), 'read' => 0, 'unread' => array(), 'n' => 0, 'cut' => false, 'all' => array() );
			$s         = self::seen( array( 'body' => '' ) + $r, $own );
			if ( $s['to'] ) {
				$job->data['bad'][] = 'robots.txt goes to ' . $s['to'];
			} elseif ( 200 === $r['code'] ) {
				preg_match_all( '~^\s*Sitemap:\s*(\S+)~mi', $r['body'], $m );
				foreach ( $m[1] as $url ) {
					$host = self::foreign( $url, $own );
					if ( $host ) {
						$job->data['bad'][] = 'robots.txt names a sitemap of ' . $host;
					} elseif ( GuardNgin_Tools::same_site( $url ) && count( $job->data['todo'] ) < 3 ) {
						$job->data['todo'][] = $url;
					}
				}
			} elseif ( ! in_array( $r['code'], array( 404, 410 ), true ) ) {
				$job->data['unread'][] = 'robots.txt ' . GuardNgin_Tools::answer( $r );
				$job->data['broke']    = GuardNgin_Breaks::is_itself( $r['code'], home_url( '/robots.txt' ) ); // lane 155
			}
			if ( ! $job->data['todo'] ) {
				$job->data['guess'] = array( home_url( '/sitemap_index.xml' ), home_url( '/wp-sitemap.xml' ), home_url( '/sitemap.xml' ) );
			}
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		$about = self::about();
		while ( $job->data['todo'] || ( ! $job->data['read'] && $job->data['guess'] ) ) {
			$sure = (bool) $job->data['todo'];
			$url  = $sure ? array_shift( $job->data['todo'] ) : array_shift( $job->data['guess'] );
			$r    = GuardNgin_Tools::sitemap( $url );
			$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			$to   = self::seen( array( 'body' => '' ) + $r, $own )['to'];
			if ( $to ) {
				$job->data['bad'][] = $name . ' goes to ' . $to;
			} elseif ( 200 === $r['code'] && preg_match( '~<(urlset|sitemapindex)\b~i', $r['body'], $kind ) ) {
				++$job->data['read'];
				$found = self::judge_sitemap( $r['body'], $own, $about );
				if ( $found['hosts'] ) {
					$job->data['bad'][] = $name . ' has addresses of ' . GuardNgin_Tools::join( $found['hosts'], 3 );
				}
				if ( $found['doubt'] ) {
					$job->data['all'][] = array( $name, GuardNgin_Ignored::exact( $found['doubt'] ) );
				}
				$job->data['spam'] = array_slice( array_merge( $job->data['spam'], $found['spam'] ), 0, 100 );
				$job->data['n']   += $found['n'];
				$job->data['cut']  = $job->data['cut'] || $r['cut'];

				$job->data['related'] = array_slice( array_merge( $job->data['related'], $found['related'] ), 0, 100 );
				if ( 'sitemapindex' === strtolower( $kind[1] ) ) {
					// The first and the last ones: spam pages are new.
					$next              = array_values( array_filter( $found['own'], array( 'GuardNgin_Tools', 'same_site' ) ) );
					$job->data['todo'] = array_merge( $job->data['todo'], $job->data['read'] > 1 ? array() : array_unique( array_merge( array_slice( $next, 0, 2 ), array_slice( $next, -2 ) ) ) );
				}
			} elseif ( $sure ) {
				$job->data['unread'][] = $name . ' ' . ( 200 === $r['code'] ? 'is not a sitemap' : GuardNgin_Tools::answer( $r ) );
				$job->data['broke']    = ! empty( $job->data['broke'] ) || GuardNgin_Breaks::is_itself( $r['code'], $url ); // lane 155
			}
			if ( ( $job->data['todo'] || $job->data['guess'] ) && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		return array( self::report_sitemap( $job->data ) );
	}

	/**
	 * Addresses in a sitemap.
	 *
	 * @param string $xml   Sitemap.
	 * @param array  $own   Hosts of this website.
	 * @param string $about What the website is about.
	 * @return array hosts = other websites, spam = own addresses with spam words, own = own addresses (first and last), n,
	 *               doubt = all of these websites and addresses with spam words.
	 */
	public static function judge_sitemap( $xml, $own, $about = '' ) {
		$out = array( 'hosts' => array(), 'spam' => array(), 'related' => array(), 'own' => array(), 'doubt' => array(), 'n' => 0 );
		preg_match_all( '~<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]\s]+)~i', $xml, $m );
		foreach ( $m[1] as $url ) {
			$url  = html_entity_decode( $url, ENT_QUOTES );
			$host = self::foreign( $url, $own );
			++$out['n'];
			if ( $host ) {
				$out['hosts'][ $host ] = $host;
				$out['doubt'][ $host ] = 1;
				continue;
			}
			$out['own'][] = $url;
			$word         = self::spam_word( str_replace( array( '-', '_', '/', '+' ), ' ', rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
			if ( $word ) {
				$out['doubt'][ $url ] = 1;
			}
			if ( $word && self::own_subject( $word, $about ) ) {
				if ( ! self::visible_subject( $word, $about ) ) {
					$out['related'][] = $word;
				}
			} elseif ( $word ) {
				$out['spam'][] = $word;
			}
		}
		$out['hosts'] = array_values( $out['hosts'] );
		return $out;
	}

	/**
	 * The point about robots.txt and the sitemap.
	 *
	 * @param array $d Findings.
	 * @return array
	 */
	public static function report_sitemap( $d ) {
		$t = 'GuardNgin_Tools';
		$weak = '';
		if ( count( $d['spam'] ) >= 3 ) {
			$weak = 'pages with spam words in the address: ' . count( $d['spam'] ) . ', such as ' . $d['spam'][0];
			// A blog may write about something. Words that only spam uses, several subjects or a great many are more than that.
			$kinds = array();
			foreach ( $d['spam'] as $word ) {
				$kind = $word;
				foreach ( self::SUBJECTS as $name => $one ) {
					$kind = preg_match( $one[0], $word ) ? $name : $kind;
				}
				$kinds[ $kind ] = true;
			}
			if ( preg_grep( self::ONLY_SPAM, $d['spam'] ) || count( $kinds ) > 1 || count( $d['spam'] ) >= 30 ) {
				$d['bad'][] = $weak;
			}
		}
		if ( isset( $d['related'] ) && count( $d['related'] ) >= 10 ) {
			$d['bad'][] = 'pages about something that the menu and the old pages do not have: ' . count( $d['related'] ) . ', such as ' . $d['related'][0];
		}
		if ( $d['bad'] ) {
			return $t::item( 'hacked-sitemap', 'ask', 'robots.txt or the sitemap leads Google to other pages', $t::join( array_unique( $d['bad'] ), 6 ) . '. An old address of this website is usually left from a move: correct it in the SEO plugin. An unknown one is a sign of a hack.' ) + GuardNgin_Ignored::exact( array( array_unique( $d['bad'] ), isset( $d['all'] ) ? $d['all'] : array() ) );
		}
		if ( $d['unread'] ) {
			return $t::item( 'hacked-sitemap', 'ask', 'robots.txt or the sitemap could not be read', $t::join( $d['unread'], 4 ) . ( empty( $d['broke'] ) ? '. Open both in a browser. The sitemap is made by the SEO plugin.' : '. The website itself broke off when GuardNgin asked for them. GuardNgin looks again with the next check.' ) ) + array( 'unknown' => 'try' );
		}
		$few = isset( $d['related'] ) ? count( $d['related'] ) : 0;
		if ( ! $weak && $few >= 3 ) {
			$weak = 'pages with spam words in the address: ' . $few . ', such as ' . $d['related'][0];
		}
		if ( $weak ) {
			return $t::item( 'hacked-sitemap', 'info', 'The sitemap has some pages about a subject that spam likes', $weak . '. Look whether the website really writes about this.' );
		}
		$n = ( empty( $d['cut'] ) ? '' : 'More than ' ) . $d['n'] . ( 1 === $d['n'] ? ' address' : ' addresses' ) . ' looked at.' . ( empty( $d['cut'] ) ? '' : ' GuardNgin read only the first ' . $t::mb( $t::SITEMAP ) . ' of a very large file.' );
		return $d['read'] ? $t::item( 'hacked-sitemap', 'ok', 'robots.txt and the sitemap name only this website', $n ) : $t::item( 'hacked-sitemap', 'info', 'No sitemap found', 'Nothing in robots.txt leads to another website.' );
	}
}
