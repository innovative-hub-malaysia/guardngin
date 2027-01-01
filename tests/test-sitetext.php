<?php
/**
 * Tests: a text in a part that every page has is found, copied, changed and put back, see GuardNgin_Site_Text.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-site-text.php';

/** Posts in memory. */
class Sitetext_Db {
	public $posts      = 'ab_posts';
	public $options    = 'ab_options';
	public $last_error = '';
	/** Number => post_type, post_content, post_status, post_title. */
	public $rows = array();
	public $dead = false;
	public function prepare( $q, ...$args ) {
		foreach ( $args as $a ) {
			$q = preg_replace_callback( '~%[sd]~', static function ( $m ) use ( $a ) {
				return '%d' === $m[0] ? (string) (int) $a : "'" . addslashes( $a ) . "'";
			}, $q, 1 );
		}
		return $q;
	}
	public function esc_like( $t ) {
		return addcslashes( $t, '_%\\' );
	}
	/** The words behind LIKE, as they were before the two escapes. */
	private function words( $q ) {
		preg_match_all( "~(?:post_content|option_value) LIKE '%(.*?)%'(?= OR| \\))~", $q, $m );
		return array_map( 'stripcslashes', array_map( 'stripslashes', $m[1] ) );
	}
	private function has( $text, $words ) {
		foreach ( $words as $w ) {
			if ( false !== stripos( $text, $w ) ) {
				return true;
			}
		}
		return false;
	}
	public function get_results( $q ) {
		$this->last_error = $this->dead ? 'gone away' : '';
		if ( $this->dead ) {
			return null;
		}
		preg_match( '~post_type IN \( (.*?) \)~', $q, $m );
		$kinds = explode( "', '", trim( $m[1], "'" ) );
		$out   = array();
		foreach ( $this->rows as $id => $p ) {
			if ( 'publish' === $p['post_status'] && in_array( $p['post_type'], $kinds, true ) && $this->has( $p['post_content'], $this->words( $q ) ) ) {
				$out[] = (object) ( array( 'ID' => $id ) + $p );
			}
		}
		return $out;
	}
	public function get_col( $q ) {
		$this->last_error = $this->dead ? 'gone away' : '';
		$out              = array();
		foreach ( $GLOBALS['options'] as $name => $value ) {
			if ( ( 0 === strpos( $name, 'widget_' ) || false !== strpos( $q, "'$name'" ) ) && $this->has( is_array( $value ) ? serialize( $value ) : (string) $value, $this->words( $q ) ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}
	public function get_row( $q ) {
		$this->last_error = $this->dead ? 'gone away' : '';
		preg_match( '~ID = (\d+)~', $q, $m );
		return ! $this->dead && isset( $this->rows[ $m[1] ] ) ? (object) ( array( 'ID' => $m[1] ) + $this->rows[ $m[1] ] ) : null;
	}
	/** What another request does between reading and writing. @var callable|null */
	public $meanwhile = null;
	/** The row of an option, past every filter. */
	public function get_var( $q ) {
		$this->last_error = $this->dead ? 'gone away' : '';
		if ( ! preg_match( "~option_name = '(.*?)' LIMIT 1~", $q, $m ) ) {
			return null;
		}
		$value = ! $this->dead && isset( $GLOBALS['options'][ $m[1] ] ) ? $GLOBALS['options'][ $m[1] ] : null;
		$do    = $this->meanwhile;
		$do && $do();
		return $value;
	}
	public function update( $table, $set, $where ) {
		if ( $this->options === $table ) {
			if ( ! isset( $GLOBALS['options'][ $where['option_name'] ] ) || $GLOBALS['options'][ $where['option_name'] ] !== $where['option_value'] ) {
				return 0;
			}
			$GLOBALS['options'][ $where['option_name'] ] = $set['option_value'];
			return 1;
		}
		$this->rows[ $where['ID'] ] = $set + $this->rows[ $where['ID'] ];
		return 1;
	}
}

foreach ( array(
	'wp_slash'           => static function ( $v ) {
		return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v );
	},
	'clean_post_cache'   => static function () {},
	'kses_remove_filters' => static function () {
		$GLOBALS['hooks']['content_save_pre'] = array();
	},
	'kses_init_filters'  => static function () {
		add_filter( 'content_save_pre', 'wp_filter_post_kses' );
	},
	'wp_filter_post_kses' => static function ( $t ) {
		return preg_replace( '~<(iframe|style)\b.*?</\1>~s', '', $t );
	},
	// As the real one: takes slashes away, and everything goes through the filter.
	'wp_update_post'     => static function ( $p ) {
		global $wpdb;
		foreach ( array_diff_key( $p, array( 'ID' => 1 ) ) as $k => $v ) {
			$wpdb->rows[ $p['ID'] ][ $k ] = stripslashes( 'post_content' === $k ? apply_filters( 'content_save_pre', $v ) : $v );
		}
		return $p['ID'];
	},
) as $name => $do ) {
	if ( ! function_exists( $name ) ) {
		$GLOBALS['sitetext_stub'][ $name ] = $do;
		eval( "function $name( ...\$a ) { return \$GLOBALS['sitetext_stub']['$name']( ...\$a ); }" );
	}
}
if ( ! function_exists( 'get_stylesheet' ) ) {
	function get_stylesheet() {
		return 'Divi';
	}
}

if ( ! function_exists( 'get_template' ) ) {
	function get_template() {
		return isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : 'theme';
	}
}

/** Run something on a small website with its own database. */
function sitetext_site( $run ) {
	$was = array();
	foreach ( array( 'wpdb', 'options', 'types', 'terms_of', 'hooks', 'template' ) as $k ) {
		$was[ $k ] = isset( $GLOBALS[ $k ] ) ? $GLOBALS[ $k ] : null;
	}
	$foot                = '[et_pb_section][et_pb_text]<p>Copyright \\2024 "Shop" & Co</p><iframe src="https://maps.example.com/"></iframe><style>.a{color:red}</style>[/et_pb_text][/et_pb_section]';
	$row                 = static function ( $type, $text, $status = 'publish', $title = 'One' ) {
		return array( 'post_type' => $type, 'post_content' => $text, 'post_status' => $status, 'post_title' => $title );
	};
	$GLOBALS['template'] = 'Divi';
	$GLOBALS['wpdb']     = new Sitetext_Db();
	$GLOBALS['types']    = array( 'post' => 1, 'page' => 1, 'topic' => 1 );
	$GLOBALS['terms_of'] = array( 15 => array( get_stylesheet() ), 16 => array( 'another-theme' ) );
	$GLOBALS['wpdb']->rows = array(
		11 => $row( 'et_footer_layout', $foot ),
		12 => $row( 'page', '<p>copyright 2024</p>', 'publish', 'About <b>us</b>' ),
		13 => $row( 'et_footer_layout', $foot, 'draft' ),
		14 => $row( 'topic', 'Copyright question' ),
		15 => $row( 'wp_template_part', 'Copyright 2024', 'publish', 'Footer' ),
		16 => $row( 'wp_template_part', 'Copyright 2024' ),
		17 => $row( 'et_header_layout', 'Nothing here' ),
	);
	$odd                 = new stdClass();
	$odd->text           = 'Copyright 2020';
	$GLOBALS['options']  = array(
		'widget_text'  => array( 3 => array( 'title' => 'Foot', 'text' => 'Copyright 2024' ), 4 => array( 'text' => 'Other' ), '_multiwidget' => 1 ),
		'widget_odd'   => array( 2 => $odd ),
		'et_divi'      => array( 'custom_footer_credits' => 'Copyright 2024', 'a/b:c' => 'Copyright 2023' ),
		'other_plugin' => 'Copyright 2024',
	) + $GLOBALS['options'];
	try {
		$run( $GLOBALS['wpdb'], $foot );
	} finally {
		foreach ( $was as $k => $v ) {
			$GLOBALS[ $k ] = $v;
		}
	}
}

group( 'site text: find, read and name', static function () {
	sitetext_site( static function ( $db, $foot ) {
		$S = 'GuardNgin_Site_Text';
		same( 'parts of many pages, widgets and the theme. No draft, no other theme, no object, no other plugin', array( 'post:11', 'post:15', 'option:widget_text:3/text', 'option:et_divi:custom_footer_credits', 'option:et_divi:a%2Fb%3Ac' ), array_keys( $S::find( array( 'Copyright' ) ) ) );
		same( 'with pages, and still no words of visitors', array( 'post:11', 'post:12', 'post:15' ), array_slice( array_keys( $S::find( array( 'Copyright' ), true ) ), 0, 3 ) );
		same( 'a word that is nowhere', array(), $S::find( array( 'Impressum' ) ) );
		same( '% is a letter', array(), $S::find( array( 'Copy%2024' ) ) );
		same( 'no words, no texts', array(), $S::find( array() ) );
		same( 'text of a post', $foot, $S::read( 'post:11' ) );
		same( 'text with / and : in its name', 'Copyright 2023', $S::read( 'option:et_divi:a%2Fb%3Ac' ) );
		same( 'not there', array( null, null, null ), array( $S::read( 'post:99' ), $S::read( 'option:widget_text:9/text' ), $S::read( 'option:widget_text:3' ) ) );
		same( 'words for a person', array( 'the footer of Divi', 'the page "About us"', 'the part "Footer"', 'the entry number 14 (topic)', 'a widget', 'the theme options of Divi' ), array_map( array( $S, 'where' ), array( 'post:11', 'post:12', 'post:15', 'post:14', 'option:widget_text:3/text', 'option:et_divi:x' ) ) );
		$GLOBALS['template'] = 'another-theme';
		same( 'Divi is not the theme any more: nobody sees its footer', array( 'post:15', 'option:widget_text:3/text' ), array_keys( $S::find( array( 'Copyright' ) ) ) );
		$db->dead = true;
		same( 'a database without an answer is not "nothing"', null, $S::find( array( 'Copyright' ) ) );
	} );
} );

group( 'site text: copy, seal, change, undo', static function () {
	sitetext_site( static function ( $db, $foot ) {
		$S   = 'GuardNgin_Site_Text';
		$new = str_replace( '2024', '2027', $foot );
		$raw = $S::copy( 'post:11', $foot, $new );
		$is  = $S::seal( 'job1', $raw );
		same( 'nothing to change', null, $S::copy( 'post:11', $foot, $foot ) );
		same( 'it is another text by now', null, $S::copy( 'post:11', 'old', 'new' ) );
		same( 'the seal fits', $new, $S::open( 'job1', $raw, $is )['new'] );
		same( 'one of many seals', $foot, $S::open( 'job1', $raw, array( 'x', $is ) )['old'] );
		same( 'the seal of another change, no seal, another text', array( null, null, null ), array( $S::open( 'job2', $raw, $is ), $S::open( 'job1', $raw, '' ), $S::open( 'job1', str_replace( '2027', '2028', $raw ), $is ) ) );

		$one = $S::open( 'job1', $raw, $is );
		add_filter( 'content_save_pre', 'wp_filter_post_kses' ); // As in the timer.
		same( 'changed', 'done', $S::change( $one ) );
		same( 'every letter, with frame, styles and the slash', $new, $db->rows[11]['post_content'] );
		same( 'the filter is there again', true, false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
		wp_update_post( wp_slash( array( 'ID' => 12, 'post_content' => $foot ) ) );
		same( 'control: without it the frame would be gone', false, strpos( $db->rows[12]['post_content'], '<iframe' ) );
		same( 'twice, after a kill', 'was', $S::change( $one ) );
		same( 'undo', 'done', $S::back( $one ) );
		same( 'as before', $foot, $db->rows[11]['post_content'] );
		same( 'undo twice', 'was', $S::back( $one ) );

		$db->rows[11]['post_content'] = 'Somebody wrote this';
		same( 'somebody changed it', array( 'other', 'other', 'Somebody wrote this' ), array( $S::change( $one ), $S::back( $one ), $db->rows[11]['post_content'] ) );
		$db->dead = true;
		same( 'no answer is not "somebody changed it"', 'no', $S::back( $one ) );
		$db->dead                     = false;
		$db->rows[11]['post_content'] = $foot;
		add_filter( 'content_save_pre', static function ( $t ) {
			return $t . ' spoiled';
		}, 20 );
		$GLOBALS['hooks']['content_save_pre'] = array( 20 => $GLOBALS['hooks']['content_save_pre'][20] );
		same( 'another plugin spoils it: the old one is there', array( 'no', $foot ), array( $S::change( $one ), $db->rows[11]['post_content'] ) );
		$db->rows[11]['post_content'] = $new;
		same( 'undo works even then', array( 'done', $foot ), array( $S::back( $one ), $db->rows[11]['post_content'] ) );
	} );
	sitetext_site( static function () {
		$S   = 'GuardNgin_Site_Text';
		$was = $GLOBALS['options'];
		foreach ( array( 'option:widget_text:3/text' => 'Copyright 2024', 'option:et_divi:a%2Fb%3Ac' => 'Copyright 2023' ) as $name => $old ) {
			$raw = $S::copy( $name, $old, 'Copyright 2027' );
			$one = $S::open( 'j', $raw, $S::seal( 'j', $raw ) );
			same( "$name: changed", array( 'done', 'Copyright 2027' ), array( $S::change( $one ), $S::read( $name ) ) );
			same( "$name: back, and nothing beside it is touched", array( 'done', true ), array( $S::back( $one ), $was == $GLOBALS['options'] ) );
		}
		$raw = $S::copy( 'option:widget_text:3/text', 'Copyright 2024', 'Copyright 2027' );
		unset( $GLOBALS['options']['widget_text'][3] );
		same( 'the widget is gone: none is made', array( 'other', false ), array( $S::change( $S::open( 'j', $raw, $S::seal( 'j', $raw ) ) ), isset( $GLOBALS['options']['widget_text'][3] ) ) );
	} );
	sitetext_site( static function ( $db ) {
		// Another plugin gives other words while the setting is read, and changes what is saved.
		$S    = 'GuardNgin_Site_Text';
		$name = 'option:et_divi:custom_footer_credits';
		$was  = $GLOBALS['options'];
		$GLOBALS['translated'] = array( 'et_divi' => array( 'custom_footer_credits' => 'Hak cipta 2024', 'a/b:c' => 'Words of the filter' ) );
		foreach ( array( 'et_divi', 'widget_text' ) as $k ) {
			add_filter( "pre_update_option_$k", static function () {
				return 'spoiled';
			} );
		}
		try {
			same( 'filter: the row is read', array( 'Copyright 2024', 'Copyright 2024' ), array( $S::read( $name ), $S::find( array( 'copyright' ) )[ $name ] ) );
			$raw = $S::copy( $name, 'Copyright 2024', 'Copyright 2027' );
			$one = $S::open( 'j', $raw, $S::seal( 'j', $raw ) );
			$new = $was;
			$new['et_divi']['custom_footer_credits'] = 'Copyright 2027';
			same( 'filter: none of its words is saved', array( 'done', true ), array( $S::change( $one ), $new == $GLOBALS['options'] ) );
			same( 'filter: nor with Undo', array( 'done', true ), array( $S::back( $one ), $was == $GLOBALS['options'] ) );
			// Somebody saves the setting between reading and writing.
			$n             = 0;
			$db->meanwhile = static function () use ( &$n ) {
				if ( 2 === ++$n ) {
					$GLOBALS['options']['et_divi']['custom_footer_credits'] = 'Words of a person';
				}
			};
			same( 'faster: the words of a person stay', array( 'other', 'Words of a person' ), array( $S::change( $one ), $GLOBALS['options']['et_divi']['custom_footer_credits'] ) );
			$db->meanwhile = null;
		} finally {
			unset( $GLOBALS['translated'] );
		}
		$db->dead = true;
		same( 'no answer about a setting is not "somebody changed it"', 'no', $S::back( $one ) );
	} );
} );

group( 'site text: an open editor', static function () {
	$S   = 'GuardNgin_Site_Text';
	$was = $GLOBALS['postmeta'];
	$is  = array();
	foreach ( array( '', time() . ':1', ( time() - 120 ) . ':1', ( time() - 200 ) . ':1' ) as $lock ) {
		$GLOBALS['postmeta'][11] = array( '_edit_lock' => $lock );
		$is[]                    = $S::is_open( 'post:11' );
	}
	$GLOBALS['postmeta'][11] = array( '_edit_lock' => time() . ':1' );
	same( 'none, now, two minutes, more than that', array( false, true, true, false ), $is );
	same( 'another one, and a setting', array( false, false ), array( $S::is_open( 'post:12' ), $S::is_open( 'option:widget_text:11/text' ) ) );
	$GLOBALS['postmeta'] = $was;
} );

group( 'site text: the saved pages', static function () {
	$was               = $GLOBALS['hooks'];
	$GLOBALS['hooks']  = array();
	$GLOBALS['purged'] = array();
	// W3 Total Cache, WP Super Cache and the cache of SiteGround have functions, the others listen.
	foreach ( array( 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache', 'wpfc_clear_all_cache' ) as $f ) {
		if ( ! function_exists( $f ) ) {
			// WP Super Cache goes with a number into get_blog_option(), which only a network has.
			eval( "function $f( \$n = 0 ) { if ( ! empty( \$GLOBALS['purge_throws'] ) || ( 'wp_cache_clear_cache' === '$f' && \$n && ! is_multisite() ) ) { throw new Error( 'Call to undefined function get_blog_option()' ); } \$GLOBALS['purged'][] = '$f'; }" );
		}
	}
	$own = array_filter( array( 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache', 'wpfc_clear_all_cache' ), static function ( $f ) {
		return false !== strpos( ( new ReflectionFunction( $f ) )->getFileName(), 'test-sitetext.php' );
	} );
	foreach ( array( 'litespeed_purge_all', 'breeze_clear_all_cache', 'rt_nginx_helper_purge_all' ) as $hook ) {
		$own[] = $hook;
		add_action( $hook, static function () use ( $hook ) {
			$GLOBALS['purged'][] = $hook;
		} );
	}
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-redirects.php'; // The plugin always loads it.
	GuardNgin_Site_Text::fresh();
	$told = array_count_values( $GLOBALS['purged'] );
	// join 160: errors in the cache plugins of others.
	$GLOBALS['purged']       = array();
	$GLOBALS['purge_throws'] = true;
	add_action( 'breeze_clear_all_cache', static function () {
		throw new Error( 'x' );
	} );
	$end = '';
	try {
		GuardNgin_Redirect_List::forget( array(), 2 );
		GuardNgin_Redirect_List::forget( array( '/a/' ), 1 );
		$end = 'returns';
	} catch ( Throwable $e ) {
		$end = $e->getMessage();
	}
	unset( $GLOBALS['purge_throws'] );
	same( 'functions and hooks that throw: the others are still told, and it comes to its end', array( 'returns', true, true ), array( $end, in_array( 'litespeed_purge_all', $GLOBALS['purged'], true ), in_array( 'rt_nginx_helper_purge_all', $GLOBALS['purged'], true ) ) );
	$GLOBALS['purged'] = array();
	GuardNgin_Redirect_List::forget( array(), 2 );
	same( 'WP Super Cache gets no number without a network', in_array( 'wp_cache_clear_cache', $own, true ), in_array( 'wp_cache_clear_cache', $GLOBALS['purged'], true ) );
	$GLOBALS['hooks'] = $was;
	ksort( $told );
	sort( $own );
	same( 'every cache is told, and only once', array_fill_keys( $own, 1 ), $told );
	same( 'control: these are some', true, count( $own ) >= 3 );
} );

group( 'site text: what a visitor sees', static function () {
	$S    = 'GuardNgin_Site_Text';
	$page = static function ( $foot ) {
		return '<html><head><title>x</title></head><body><script>var a=1</script><p>Hello</p><a href="/a/">A</a> | <a href="/b/">B</a>' . $foot . '</body></html>';
	};
	$all  = $S::marks( $page( '<i>Foot</i>' ) );
	same( 'two texts of links, two links, two texts', 6, count( $all ) );
	same( 'marks have 8 letters', array( 8 ), array_values( array_unique( array_map( 'strlen', array_keys( $all ) ) ) ) );
	same( 'a separator less is no loss', array(), array_diff_key( $S::marks( '<p>Hello</p> - <p>More</p>' ), $S::marks( '<p>Hello |</p><p>More</p>' ) ) );
	same( 'control: a word less is one', 1, count( array_diff_key( $all, $S::marks( $page( '' ) ) ) ) );
	same( 'control: another link is one', 1, count( array_diff_key( $S::marks( '<a href="/a/">A</a>' ), $S::marks( '<a href="/c/">A</a>' ) ) ) );
} );

group( 'site text: pages before and after', static function () {
	$S    = 'GuardNgin_Site_Text';
	$url  = 'https://www.example.com/';
	$foot = 'Copyright 2024';
	$more = '<p>Hello</p>';
	$code = 200;
	$n    = 0;
	$was  = isset( $GLOBALS['server'] ) ? $GLOBALS['server'] : null;
	$GLOBALS['server'] = static function () use ( &$foot, &$more, &$code, &$n ) {
		return array( 'code' => $code, 'headers' => array(), 'body' => '<html><body>' . $more . '<p>Visitor ' . ( ++$n ) . '</p><footer>' . $foot . '</footer></body></html>' );
	};
	$without = static function ( $html ) {
		return preg_replace( '~Copyright \d{4}~', '', $html );
	};
	try {
		$before = $S::before( $url, $without );
		same( 'no word of the page is kept', 1, preg_match( '~^0 (?:x[0-9a-f]{7})+$~D', (string) $before ) );
		$foot = 'Copyright 2027';
		same( 'only the year is another one', '', $S::same( $url, $before, $without ) );
		same( 'control: without the filter it is a loss', 'had lost something else too', $S::same( $url, $S::before( $url ), static function ( $h ) {
			return str_replace( 'Copyright', '', $h );
		} ) );
		$more = '<p>Hello</p><p>New</p>';
		same( 'something new is no fault', '', $S::same( $url, $before, $without ) );
		$more = '';
		same( 'a text is lost', 'had lost something else too', $S::same( $url, $before, $without ) );
		// 1.6.0.1: a shop shows three of four "Related products" at random. On a live shop that looked like a loss, and the old year came back.
		$own   = $GLOBALS['server'];
		$shelf = static function ( $year, $gone, $rest ) {
			$GLOBALS['server'] = static function () use ( $year, &$gone, $rest ) {
				$out = $rest . "<footer>Copyright $year</footer>";
				$not = count( $gone ) > 1 ? array_shift( $gone ) : $gone[0];
				foreach ( array_diff( array( 'S450', 'S510', 'S530', 'S630' ), array( $not ) ) as $one ) {
					$out .= "<a href=\"/$one/\">$one</a>";
				}
				return array( 'code' => 200, 'headers' => array(), 'body' => "<html><body>$out</body></html>" );
			};
		};
		$shelf( 2024, array( 'S510' ), '<p>Hello</p>' );
		$old = $S::before( $url, $without );
		$shelf( 2027, array( 'S450', 'S530', 'S630' ), '<p>Hello</p>' );
		same( 'another product is missing each time: no loss', '', $S::same( $url, $old, $without ) );
		$shelf( 2027, array( 'S450' ), '<p>Hello</p>' );
		same( 'control: the same product is missing each time', 'had lost something else too', $S::same( $url, $old, $without ) );
		$shelf( 2027, array( 'S450', 'S530', 'S630', 'S510' ), '' );
		same( 'control: a text is missing each time', 'had lost something else too', $S::same( $url, $old, $without ) );
		$GLOBALS['server'] = $own;
		$more = '<p>Hello</p><b>Warning</b>: x in y';
		same( 'an error of PHP', 'showed an error', $S::same( $url, $before, $without ) );
		same( 'an error that was there before is none of ours', '', $S::same( $url, $S::before( $url, $without ), $without ) );
		$more = '<p>Hello</p>[et_pb_text]';
		same( 'a short code as text', 'showed an error', $S::same( $url, $before, $without ) );
		$code = 500;
		same( 'no good answer', array( null, 'gave no clear answer' ), array( $S::before( $url ), $S::same( $url, $before ) ) );
	} finally {
		$GLOBALS['server'] = $was;
	}
} );
