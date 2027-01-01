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
	public function update( $table, $set, $where ) {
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
