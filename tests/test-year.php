<?php
/**
 * Tests: the year in the copyright line, see GuardNgin_Year_Text and GuardNgin_Year.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-year.php';

foreach ( array(
	'get_template'             => static function () {
		return isset( $GLOBALS['template'] ) ? $GLOBALS['template'] : 'Divi';
	},
	'get_template_directory'   => static function () {
		return WP_CONTENT_DIR . '/themes/parent';
	},
	'get_stylesheet_directory' => static function () {
		return WP_CONTENT_DIR . '/themes/child';
	},
	'wp_get_theme'             => static function () {
		return new Year_Theme();
	},
	'get_posts'                => static function () {
		return array();
	},
) as $name => $do ) {
	if ( ! function_exists( $name ) ) {
		$GLOBALS['year_stub'][ $name ] = $do;
		eval( "function $name( ...\$a ) { return \$GLOBALS['year_stub']['$name']( ...\$a ); }" );
	}
}

foreach ( GN_Share::brings( 'sitetext' ) as $gn_file ) {
	require_once $gn_file;
}

/** The files of the theme. */
class Year_Theme {
	public function get_files() {
		$out = array();
		foreach ( array( 'parent', 'child' ) as $dir ) {
			foreach ( (array) glob( WP_CONTENT_DIR . "/themes/$dir/*.php" ) as $f ) {
				$out[ basename( $f ) ] = $f;
			}
		}
		return $out;
	}
}

/** The same small database, and it knows which footer a template names. */
class Year_Db extends Sitetext_Db {
	public $postmeta = 'ab_postmeta';
	public $used     = array( '11' );
	/** What happens before a text is written. @var callable|null */
	public function get_col( $q ) {
		if ( false !== strpos( $q, '_et_footer_layout_id' ) ) {
			$this->last_error = $this->dead ? 'gone away' : '';
			return $this->dead ? null : $this->used;
		}
		return parent::get_col( $q );
	}
}

/** A time in the zone of the website. */
function year_clock( $when ) {
	$at                      = ( new DateTimeImmutable( $when, wp_timezone() ) )->getTimestamp();
	GuardNgin_Rules::$clock = array( static function () use ( $at ) {
		return (float) $at;
	}, static function () {} );
}

/** Run something on a website whose home page shows the footer of Divi, the bottom bar and a widget. */
function year_site( $run, $foot = '[et_pb_text admin_label="Copyright 2020"]<p>© Copyright 2020 NAME SDN BHD (201801012345) . All Rights Reserved.</p>[/et_pb_text]', $when = '2027-01-02 03:00' ) {
	$was = array();
	foreach ( array( 'wpdb', 'options', 'types', 'terms_of', 'hooks', 'server', 'template' ) as $k ) {
		$was[ $k ] = isset( $GLOBALS[ $k ] ) ? $GLOBALS[ $k ] : null;
	}
	$clock = GuardNgin_Rules::$clock;
	$row   = static function ( $type, $text, $status = 'publish' ) {
		return array( 'post_type' => $type, 'post_content' => $text, 'post_status' => $status, 'post_title' => 'One' );
	};
	$db                  = new Year_Db();
	$db->rows            = array(
		11 => $row( 'et_footer_layout', $foot ),
		12 => $row( 'page', '<p>Copyright 2020</p>' ),
		13 => $row( 'et_footer_layout', '<p>Copyright 2019</p>' ), // No template names it.
		14 => $row( 'et_pb_layout', '<p>Copyright 2018</p>' ), // In the library only.
		15 => $row( 'et_header_layout', '<p>Copyright 2017</p>' ),
	);
	$GLOBALS['wpdb']     = $db;
	$GLOBALS['types']    = array( 'post' => 1, 'page' => 1 );
	$GLOBALS['terms_of'] = array();
	$GLOBALS['template'] = 'Divi';
	$GLOBALS['options']  = array(
		'sidebars_widgets' => array( 'sidebar-2' => array( 'text-3' ), 'wp_inactive_widgets' => array( 'text-4' ), 'orphaned_widgets_1' => array( 'text-5' ) ),
	);
	$GLOBALS['year_page'] = '<p>Hello</p>';
	$GLOBALS['year_hits'] = 0;
	$GLOBALS['server']    = static function () use ( $db ) {
		++$GLOBALS['year_hits'];
		$o    = $GLOBALS['options'];
		$foot = preg_replace( '~\[[^\]]*\]~', '', $db->rows[11]['post_content'] ) . ( isset( $o['et_divi'] ) ? '<p>' . $o['et_divi']['custom_footer_credits'] . '</p>' : '' ) . ( isset( $o['widget_text'][3] ) ? '<p>' . $o['widget_text'][3]['text'] . '</p>' : '' );
		$page = is_callable( $GLOBALS['year_page'] ) ? call_user_func( $GLOBALS['year_page'], $foot ) : $GLOBALS['year_page'];
		return array( 'code' => null === $page ? 500 : 200, 'headers' => array(), 'body' => "<html><body>$page<footer>$foot</footer></body></html>" );
	};
	year_clock( $when );
	try {
		$run( $db );
	} finally {
		GuardNgin_Rules::$clock = $clock;
		foreach ( $was as $k => $v ) {
			$GLOBALS[ $k ] = $v;
		}
	}
}

group( 'year: which one is meant', static function () {
	$Y = 'GuardNgin_Year_Text';
	foreach ( array(
		// As they stand on websites.
		'© Copyright 2025 Name Sdn Bhd (499824-X)' => '© Copyright 2027 Name Sdn Bhd (499824-X)',
		'© Copyright 2020 NAME SDN BHD . All Rights Reserved.' => '© Copyright 2027 NAME SDN BHD . All Rights Reserved.',
		'&copy; 2018-2024 Name'                => '&copy; 2018-2027 Name',
		'Copyright 2018 – 2024'                => 'Copyright 2018 – 2027',
		'(c) 2018 - 2024 X'                    => '(c) 2018 - 2027 X',
		'&#169; 2018 &ndash; 2024'             => '&#169; 2018 &ndash; 2027',
		'Copyright &copy; <strong>2019</strong>' => 'Copyright &copy; <strong>2027</strong>',
		'2024 © Name'                          => '2027 © Name',
		'<p>2018-2020 &copy; Name</p>'         => '<p>2018-2027 &copy; Name</p>',
		'Copyright @ 2020'                     => 'Copyright @ 2027',
		'COPYRIGHT: 2020'                      => 'COPYRIGHT: 2027',
		'© 2020 (202001012345)'                => '© 2027 (202001012345)',
		'© 2020 - All Rights'                  => '© 2027 - All Rights',
		'© 2020 – <a href="/2020/">Name</a>'   => '© 2027 – <a href="/2020/">Name</a>',
		// Ours, beside somebody else, or with such a word in the name.
		'Photo Studio Name © 2020'             => 'Photo Studio Name © 2027',
		'Name Photography © 2020'              => 'Name Photography © 2027',
		'Foto-Studio Name © 2020'              => 'Foto-Studio Name © 2027',
		'Designed by X | © 2020 Name'          => 'Designed by X | © 2027 Name',
		'<p>Designed by X</p><p>© 2020 Name</p>' => '<p>Designed by X</p><p>© 2027 Name</p>',
		'Designed by <a href="/x/">Agency</a>. (c) 2021 Name' => 'Designed by <a href="/x/">Agency</a>. (c) 2027 Name',
		'Designed by <a href="/x/">Agency</a> - (c) 2021 Name' => 'Designed by <a href="/x/">Agency</a> - (c) 2027 Name',
		'Designed by Agency – © 2021 Name'     => 'Designed by Agency – © 2027 Name',
		'Designed by Agency &ndash; © 2021 Name' => 'Designed by Agency &ndash; © 2027 Name',
		'Designed by Agency &bull; (c) 2021 Name' => 'Designed by Agency &bull; (c) 2027 Name',
		'Designed by Agency &middot; (c) 2021 Name' => 'Designed by Agency &middot; (c) 2027 Name',
		'Designed by Agency&nbsp;|&nbsp;(c) 2021 Name' => 'Designed by Agency&nbsp;|&nbsp;(c) 2027 Name',
		"Designed by Agency\r\n(c) 2021 Name"  => "Designed by Agency\r\n(c) 2027 Name",
		'Photos by John Doe. © 2021 Name'      => 'Photos by John Doe. © 2027 Name',
		'<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"Designed by Agency \u2022 \u00a9 2021 Name"}}}} /-->' => '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"Designed by Agency \u2022 \u00a9 2027 Name"}}}} /-->',
		'© 2020 Name. Designed by X © 2019'    => '© 2027 Name. Designed by X © 2019',
		'© 2020 Name | Photos: X © 2019'       => '© 2027 Name | Photos: X © 2019',
		'<b>Best West</b> 2020 © Name'         => '<b>Best West</b> 2027 © Name',
		'Established 1998. © 2020 Name'        => 'Established 1998. © 2027 Name',
		'{"title":"Photo","text":"© 2020"}'    => '{"title":"Photo","text":"© 2027"}',
		'© 2020<br>© 2021 Y'                   => '© 2027<br>© 2027 Y',
		'[et_pb_text admin_label="Copyright 2020"]<p>© 2020 X</p>[/et_pb_text]' => '[et_pb_text admin_label="Copyright 2020"]<p>© 2027 X</p>[/et_pb_text]',
		'<!-- wp:paragraph --><p>© 2020</p><!-- /wp:paragraph -->' => '<!-- wp:paragraph --><p>© 2027</p><!-- /wp:paragraph -->',
		'<!-- wp:divi/text {"module":{"meta":{"adminLabel":{"desktop":{"value":"Copyright 2019"}}}},"content":{"innerContent":{"desktop":{"value":"\u003cp\u003e\u00a9 Copyright \u003cstrong\u003e2020\u003c/strong\u003e X\u003c/p\u003e"}}}} /-->' => '<!-- wp:divi/text {"module":{"meta":{"adminLabel":{"desktop":{"value":"Copyright 2019"}}}},"content":{"innerContent":{"desktop":{"value":"\u003cp\u003e\u00a9 Copyright \u003cstrong\u003e2027\u003c/strong\u003e X\u003c/p\u003e"}}}} /-->',
	) as $old => $new ) {
		same( "year: $old", $new, $Y::fresh( $old, 2027 )['text'] );
		same( "year: $old, and then no more", array(), $Y::fresh( $new, 2027 )['cuts'] );
	}
	foreach ( array(
		'© 2018 - present', '© 2018 - [year]', '© [year]', '© 2018-<script>document.write(1)</script>', '© 2018 - <?php echo date( "Y" ); ?>', '© since 2005', 'Since 2005 © Name', 'founded 1998',
		'ISO 9001:2015 © Name', 'Copyright Act 1987', 'Copyright 1987 Act', 'section 5(c) 2015', '© 202001012345', '© 2020-05-01', '© 2018-24', '© 2018, 2020', '© 2018 & 2020', '© 2024-2018', '© Name 2020',
		'<a href="/copyright-2020">x</a>', '<img alt="© 2020">', '[et_pb_text admin_label="Copyright 2020" x="1"]hi[/et_pb_text]', '/copyright/2020/', '© 2027', '© 2018-2027', '© 2031',
		// Of somebody else.
		'Photo (c) 2019 John Doe', 'Map data (c)2019 Google', 'Designed by X (c) 2019', 'Image(s) (c) 2019', 'Foto (c) 2019', 'Images (c) 2019', '<p>Cover photo: <a href="/x/">John</a> © 2019</p>', 'Photos by John &copy; 2019',
		'Photo - John Doe © 2019', "Photo\n(c) 2019 John Doe", 'Photo: J. Doe © 2019', 'Map data &bull; ©2019 Google', 'Name. Photos © 2019 John', 'Designed by J. Doe © 2019', 'Designed by X, © 2019 Name',
		'<b>Photo</b> 2019 © John Doe', 'Powered by <a href="/x/">X</a> &copy; 2019', 'Website by X Inc. Copyright © 2019', 'Direka bentuk oleh X © 2019', '[et_pb_text]Map data ©2019 Google[/et_pb_text]',
		'<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"\u003cp\u003ePhoto \u003cstrong\u003e\u00a9\u003c/strong\u003e 2019 John\u003c/p\u003e"}}}} /-->',
		// The year of the beginning.
		'<strong>Established</strong> 1998 © Name', '<p>Since</p><p>1998 &copy; Name</p>', '<span>Est.</span>&nbsp;1998 © Name', '[et_pb_text]Founded in[/et_pb_text][et_pb_text]1998 © Name[/et_pb_text]', 'Established <strong>1998 © Name</strong>',
		'"\u003cstrong\u003eSince\u003c/strong\u003e 1998 © Name"',
		'<script>var a="© 2020"</script>', '<!-- © 2020 -->', '<style>/* © 2020 */</style>',
	) as $text ) {
		same( "year, stays: $text", $text, $Y::fresh( $text, 2027 )['text'] );
	}
	foreach ( array(
		'Designed by X, © 2019 Name'                                  => array( '2019' ),
		'[et_pb_text admin_label="Copyright"]Photo © 2018-2019 X[/et_pb_text]' => array( '2018-2019' ),
		'Photo © 2027 X'                                              => array(),
		'Photo © 2019 X | © 2020 Name'                                => array(),
		'Photo © 2019 X | © 2027 Name'                                => array(),
		'Photo © 2019 X | © [year] Name'                              => array(),
		'Photo © 2019 X | Copyright Name'                             => array(),
		'Since <b>1998</b> Name'                                      => array(),
	) as $text => $years ) {
		same( "year, of somebody else and alone: $text", $years, $Y::others( $text, 2027 ) );
	}
	same( 'year: one of the future is named', array( 'later', '2031' ), array_values( array_intersect_key( $Y::find( '© 2031', 2027 )[0], array( 'kind' => 1, 'line' => 1 ) ) ) );
	same( 'year: a text that is broken does not stop it', array(), $Y::find( "\xff\xfe © <", 2027 ) );
} );

group( 'year: where it is changed', static function () {
	year_site( static function ( $db ) {
		$Y = 'GuardNgin_Year';
		same( 'only the footer that is used', array( 'post:11' ), array_keys( $Y::places()['todo'] ) );
		$GLOBALS['options']['widget_text'] = array( 3 => array( 'title' => '© 2020', 'text' => '© 2018 - 2024' ), 4 => array( 'text' => '© 2020' ), 5 => array( 'text' => '© 2020' ) );
		$GLOBALS['options']['et_divi']     = array( 'custom_footer_credits' => '© 2024', 'divi_custom_css' => '© 2020' );
		same( 'and the widget that is shown, and the bottom bar', array( 'post:11', 'option:widget_text:3/text', 'option:et_divi:custom_footer_credits' ), array_keys( $Y::places()['todo'] ) );
		$GLOBALS['template'] = 'other';
		if ( 'other' === get_template() ) {
			same( 'not the bar and the footer of Divi under another theme', array( 'option:widget_text:3/text' ), array_keys( $Y::places()['todo'] ) );
		}
		$GLOBALS['template'] = 'Divi';
		$GLOBALS['year_no_divi'] = true;
		same( 'not the footer of Divi that another theme left behind', false, isset( $Y::places()['todo']['post:11'] ) );
		unset( $GLOBALS['year_no_divi'] );
		unset( $GLOBALS['options']['widget_text'], $GLOBALS['options']['et_divi'] );
		foreach ( array( '[et_pb_section global_module="14"][/et_pb_section]', '<!-- wp:divi/section {"globalModule":"14"} /-->' ) as $foot ) {
			$db->rows[11]['post_content'] = $foot;
			same( 'a saved part that the footer shows', array( 'post:14' ), array_keys( $Y::places()['todo'] ) );
		}
		$db->rows[11]['post_content'] = 'x';
		$db->rows[16]                 = array( 'post_type' => 'wp_template_part', 'post_content' => '<!-- wp:block {"ref":17} /--> © 2020', 'post_status' => 'publish', 'post_title' => 'Foot' );
		$db->rows[17]                 = array( 'post_type' => 'wp_block', 'post_content' => '© 2021', 'post_status' => 'publish', 'post_title' => 'Line' );
		$db->rows[18]                 = array( 'post_type' => 'wp_template_part', 'post_content' => '© 2020', 'post_status' => 'publish', 'post_title' => 'Meta' );
		$GLOBALS['terms_of']          = array( 16 => array( get_stylesheet(), 'footer' ), 18 => array( get_stylesheet() ) );
		same( 'the footer of a block theme, and its pattern', array( 'post:16', 'post:17' ), array_keys( $Y::places()['todo'] ) );
		$db->dead = true;
		same( 'no answer of the database is not "fine"', array( null, 'info', 'try' ), array( $Y::places(), $Y::year()[0]['status'], $Y::year()[0]['unknown'] ) );
	} );
} );

group( 'year: the points', static function () {
	year_site( static function ( $db ) {
		$Y = 'GuardNgin_Year';
		$i = $Y::year();
		same( 'point: by itself', array( 1, 'fix', 'copyright-year', 'The copyright line has an old year: 2020' ), array( count( $i ), $i[0]['status'], $i[0]['fix'], $i[0]['title'] ) );
		same( 'point: no page is opened for that', 0, $GLOBALS['year_hits'] );
		$db->rows[11]['post_content'] = '© 2018-2027';
		same( 'point: fine', array( 'ok' ), array_column( $Y::year(), 'status' ) );
		$db->rows[11]['post_content'] = '© 2031 Name';
		$i                            = $Y::year();
		same( 'point: a year of the future stays and is named', array( 'content-year-later', 'info', '' ), array( $i[0]['id'], $i[0]['status'], $i[0]['fix'] ) );
		same( 'point: with the place', 1, preg_match( '~^2031 in the footer of Divi\.~', $i[0]['detail'] ) );
		$db->rows[11]['post_content'] = 'Designed by Agency, © 2021 Name';
		$i                            = $Y::year();
		same( 'point: it looks like the line of somebody else, and nobody has to do anything', array( 1, 'info', '', 'The copyright line looks like one of somebody else: 2021' ), array( count( $i ), $i[0]['status'], $i[0]['fix'], $i[0]['title'] ) );
		same( 'point: with the place, in one sentence', 1, preg_match( '~^It is in the footer of Divi, [^.]+\.$~', $i[0]['detail'] ) );
		same( 'point: it has words of its own', array( true, 1 ), array( GuardNgin_Words::look( $i[0]['id'], $i[0]['title'] )['known'], preg_match( '~behind words about a photo~', GuardNgin_Words::look( $i[0]['id'], $i[0]['title'] )['means'] ) ) );
		$db->rows[11]['post_content'] = 'No line';
		same( 'point: a website without the line', array(), $Y::year() );
		// In the theme.
		foreach ( array( 'parent', 'child' ) as $dir ) {
			is_dir( WP_CONTENT_DIR . "/themes/$dir" ) || mkdir( WP_CONTENT_DIR . "/themes/$dir", 0755, true );
		}
		file_put_contents( WP_CONTENT_DIR . '/themes/parent/functions.php', "<?php\n/* Copyright 2019 Somebody */" );
		file_put_contents( WP_CONTENT_DIR . '/themes/child/footer.php', '<footer><?php x(); ?> &copy; 2019 Name</footer>' );
		$GLOBALS['year_page'] = static function () {
			return '<p>Photo © 2016</p><footer>© 2019 Name</footer>';
		};
		$db->rows[11]['post_content'] = '© 2019 Name';
		$db->used                     = array();
		$i                            = $Y::year();
		same( 'point: in a file of the theme, and nothing is changed', array( 'info', '', 'team', 1 ), array( $i[0]['status'], $i[0]['fix'], $i[0]['who'], preg_match( '~^It is in the file child/footer\.php of the theme\. GuardNgin does not change~', $i[0]['detail'] ) ) );
		unlink( WP_CONTENT_DIR . '/themes/child/footer.php' );
		same( 'point: nobody knows where', 1, preg_match( '~^GuardNgin does not know where~', $Y::year()[0]['detail'] ) );
		$db->rows[11]['post_content'] = 'No line';
		same( 'point: a picture of somebody above the footer is not ours', array(), $Y::year() );
	} );
} );

group( 'year: the change, and Undo', static function () {
	year_site( static function ( $db ) {
		$F    = 'GuardNgin_Fixes';
		$Y    = 'GuardNgin_Year';
		$text = $db->rows[11]['post_content'];
		$rest = array_diff_key( $db->rows, array( 11 => 1 ) );
		$GLOBALS['options']['widget_text'] = array( 3 => array( 'title' => 'x', 'text' => '© 2018 - 2024' ) );
		$r = $F::apply( 'copyright-year', 'automatic' );
		same( 'change: done', true, $r['ok'] );
		same( 'change: only the year', str_replace( 'Copyright 2020 NAME', 'Copyright 2027 NAME', $text ), $db->rows[11]['post_content'] );
		same( 'change: the widget', '© 2018 - 2027', $GLOBALS['options']['widget_text'][3]['text'] );
		same( 'change: nothing else', $rest, array_diff_key( $db->rows, array( 11 => 1 ) ) );
		same( 'change: nothing more to do', array( array(), 'ok' ), array( $Y::places()['todo'], $Y::year()[0]['status'] ) );
		same( 'change: no text in the log', false, strpos( json_encode( $F::log() ), 'NAME' ) );
		year_clock( '2028-01-03 03:00' );
		same( 'change: every January again by itself', array( 'fix', null ), array( $F::judge( $Y::year()[0] )['status'], $F::off( 'copyright-year' ) ) );
		year_clock( '2027-01-05 03:00' );
		$db->rows[11]['post_content'] = $text;
		same( 'change: somebody writes the old year again, so it asks', array( 'ask', 'copyright-year' ), array( $Y::year()[0]['status'], $Y::year()[0]['fix'] ) );
		$r = $F::apply( 'copyright-year', 'automatic' );
		same( 'change: and does not do it by itself', array( false, $text ), array( $r['ok'], $db->rows[11]['post_content'] ) );
		$r = $F::apply( 'copyright-year', 'anna' );
		same( 'change: a click does it', array( true, 1 ), array( $r['ok'], preg_match( '~2027 NAME~', $db->rows[11]['post_content'] ) ) );
		$log = $F::log();
		$r   = $F::undo( end( $log )['key'] );
		same( 'undo: as before', array( true, $text ), array( $r['ok'], $db->rows[11]['post_content'] ) );
		same( 'undo: of the first one is not possible any more, and it says so', array( false, 1 ), array( $F::undo( $log[0]['key'] )['ok'], preg_match( '~only for the last change~', $F::undo( $log[0]['key'] )['message'] ) ) );
		year_clock( '2028-01-03 03:00' );
		same( 'undo: after that it asks, also next year', array( 'undone', 'ask' ), array( $F::off( 'copyright-year' )['why'], $F::judge( $Y::year()[0] )['status'] ) );
	} );
	year_site( static function ( $db ) {
		$F = 'GuardNgin_Fixes';
		$F::apply( 'copyright-year', 'automatic' );
		$db->rows[11]['post_content'] .= ' new words';
		$is                            = $db->rows[11]['post_content'];
		$r                             = $F::undo( $F::log()[0]['key'] );
		same( 'undo: the words of a person stay', array( false, $is ), array( $r['ok'], $db->rows[11]['post_content'] ) );
	} );
	year_site( static function ( $db ) {
		$F = 'GuardNgin_Fixes';
		$GLOBALS['options']['widget_text'] = array( 3 => array( 'text' => '© 2024' ) );
		$F::apply( 'copyright-year', 'automatic' );
		$GLOBALS['options']['guardngin_year_copy']['raws'][0] = str_replace( '2020 NAME', '2020 EVIL', $GLOBALS['options']['guardngin_year_copy']['raws'][0] );
		$is = $db->rows[11]['post_content'];
		$r  = $F::undo( $F::log()[0]['key'] );
		same( 'undo: a copy that somebody else wrote is refused', array( false, $is, '© 2027' ), array( $r['ok'], $db->rows[11]['post_content'], $GLOBALS['options']['widget_text'][3]['text'] ) );
	} );
} );

group( 'year: what a person wants', static function () {
	$Y   = 'GuardNgin_Year';
	$F   = 'GuardNgin_Fixes';
	$R   = 'GuardNgin_Runner';
	$S   = 'GuardNgin_Schedule';
	$see = static function () use ( $Y, $R ) {
		$items = array_map( static function ( $i ) {
			return array( 'step' => 'year' ) + $i;
		}, $Y::year() );
		$GLOBALS['options'][ $R::RESULTS ] = array( 'content' => array( 'time' => time(), 'seconds' => 1, 'items' => $items ) );
		return $items[0]['status'];
	};
	$timed = static function () use ( $F, $R ) {
		$R::$timed = true;
		try {
			return $F::next();
		} finally {
			$R::$timed = false;
		}
	};
	// Somebody writes an old year back. Next January that is still so.
	year_site( static function ( $db ) use ( $see, $F, $timed ) {
		$F::apply( 'copyright-year', 'automatic' );
		$text = str_replace( '2027 NAME', '2021 NAME', $db->rows[11]['post_content'] );
		year_clock( '2028-01-03 03:00' );
		same( '2028: what GuardNgin wrote is changed again', 'fix', $see() );
		$db->rows[11]['post_content'] = $text;
		same( '2028: what a person wrote back is not', 'ask', $see() );
		$db->rows[11]['post_content'] = $text . '<p>© 2027 Name</p>';
		same( '2028: also with a second line that has the year of GuardNgin', 'ask', $see() );
		$db->rows[11]['post_content'] = $text;
		$see();
		same( '2028: the timer leaves it', array( null, $text ), array( $timed(), $db->rows[11]['post_content'] ) );
		same( '2028: a click does it', array( true, 1 ), array( $F::apply( 'copyright-year', 'anna' )['ok'], preg_match( '~2028 NAME~', $db->rows[11]['post_content'] ) ) );
		year_clock( '2029-01-03 03:00' );
		same( '2029: and after the click every January again', 'fix', $see() );
	} );
	// Ignore, before and after the first change.
	foreach ( array( 'before', 'after' ) as $when ) {
		year_site( static function ( $db ) use ( $see, $F, $timed, $when ) {
			if ( 'after' === $when ) {
				$F::apply( 'copyright-year', 'automatic' );
				GuardNgin_Runner::finish(); // The round of 2027.
			}
			$GLOBALS['options'][ GuardNgin_Settings::OPTION ] = array( 'ignored' => array( 'content-year' ) );
			year_clock( '2028-01-03 03:00' );
			$text = $db->rows[11]['post_content'];
			same( "ignored $when the first change: there is an old year", 'fix', $see() );
			same( "ignored $when the first change: the timer leaves it, and \"Check and fix\" too", array( null, null, $text ), array( $timed(), $F::next(), $db->rows[11]['post_content'] ) );
			$GLOBALS['options'][ GuardNgin_Settings::OPTION ] = array( 'ignored' => array() );
			same( "ignored $when the first change: not any more", array( array( 'content:year' ), 1 ), array( $timed(), preg_match( '~2028 NAME~', $db->rows[11]['post_content'] ) ) );
		} );
	}
	// A click on the button of an ignored point: from then on it goes by itself again.
	year_site( static function ( $db ) use ( $see, $F, $timed ) {
		$text = $db->rows[11]['post_content'];
		GuardNgin_Settings::save( array( 'ignored' => array( 'content-year', 'content-links' ) ) );
		$GLOBALS['year_page'] = static function () {
			return null;
		};
		same( 'click: it did not work, so Ignore stays', array( false, array( 'content-year', 'content-links' ) ), array( $F::apply( 'copyright-year', 'anna' )['ok'], GuardNgin_Runner::ignored() ) );
		$GLOBALS['year_page'] = '<p>Hello</p>';
		same( 'click: it worked, so only this point is not ignored any more', array( true, array( 'content-links' ) ), array( $F::apply( 'copyright-year', 'anna' )['ok'], GuardNgin_Runner::ignored() ) );
		GuardNgin_Runner::finish();
		year_clock( '2028-01-03 03:00' );
		same( 'click: the next January it goes by itself', array( 'fix', array( 'content:year' ), str_replace( '2020 NAME', '2028 NAME', $text ) ), array( $see(), $timed(), $db->rows[11]['post_content'] ) );
	} );
	// The round by day right after an update.
	year_site( static function ( $db ) use ( $see, $F, $S, $timed ) {
		$text = $db->rows[11]['post_content'];
		$see();
		$GLOBALS['options'][ $S::LAST ] = array( 'again' => 1, 'early' => 0 );
		$was = isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : null;
		foreach ( array( 'UTC', 'Asia/Tokyo', 'America/Denver' ) as $zone ) { // It is day in one of them.
			if ( $S::is_night() ) {
				$GLOBALS['options']['timezone_string'] = $zone;
				$GLOBALS['zone']                       = $zone; // wp_timezone() of the tests.
			}
		}
		same( 'by day: this is such a round', true, $S::is_extra() );
		same( 'by day: the timer waits for the night', array( null, $text ), array( $timed(), $db->rows[11]['post_content'] ) );
		same( 'by day: a person does not have to wait', array( array( 'content:year' ), false ), array( $F::next(), $text === $db->rows[11]['post_content'] ) );
		if ( null === $was ) {
			unset( $GLOBALS['zone'] );
		} else {
			$GLOBALS['zone'] = $was;
		}
	} );
	// The footer is open in an editor.
	year_site( static function ( $db ) use ( $F ) {
		$meta = $GLOBALS['postmeta'];
		$text = $db->rows[11]['post_content'];
		$GLOBALS['options']['widget_text'] = array( 3 => array( 'text' => '© 2024' ) );
		$GLOBALS['postmeta'][11]           = array( '_edit_lock' => time() . ':7' );
		$r = $F::apply( 'copyright-year', 'automatic' );
		same( 'open editor: it waits, with all texts, and nobody reads about it', array( false, $text, '© 2024', 0, false ), array( $r['ok'], $db->rows[11]['post_content'], $GLOBALS['options']['widget_text'][3]['text'], count( GuardNgin_Events::all() ), get_option( 'guardngin_year_copy' ) ) );
		same( 'open editor: a person reads why', 1, preg_match( '~^Somebody has this text open in the editor now\. Nothing was changed\.~', $F::apply( 'copyright-year', 'anna' )['message'] ) );
		$GLOBALS['postmeta'][11] = array( '_edit_lock' => ( time() - 200 ) . ':7' );
		same( 'open editor: closed again', array( true, '© 2027' ), array( $F::apply( 'copyright-year', 'automatic' )['ok'], $GLOBALS['options']['widget_text'][3]['text'] ) );
		$GLOBALS['postmeta'] = $meta;
	} );
	// The words of a filter.
	year_site( static function () use ( $F ) {
		$GLOBALS['options']['et_divi'] = array( 'custom_footer_credits' => '© 2024 Name', 'x' => 'own' );
		$GLOBALS['translated']         = array( 'et_divi' => array( 'custom_footer_credits' => '© 2024 Nama', 'x' => 'of the filter' ) );
		try {
			$r = $F::apply( 'copyright-year', 'automatic' );
		} finally {
			unset( $GLOBALS['translated'] );
		}
		same( 'filter: only the year in the row is another one', array( true, array( 'custom_footer_credits' => '© 2027 Name', 'x' => 'own' ) ), array( $r['ok'], $GLOBALS['options']['et_divi'] ) );
	} );
	foreach ( array( 'translatepress-multilingual/index.php', 'weglot/weglot.php' ) as $plugin ) {
		year_site( static function ( $db ) use ( $F, $plugin, $see ) {
			$text                               = $db->rows[11]['post_content'];
			$GLOBALS['options']['active_plugins'] = array( $plugin );
			same( "$plugin: a person changes both", array( 'ask', '' ), array( $see(), GuardNgin_Year::year()[0]['fix'] ) );
			same( "$plugin: nothing is written", array( false, $text ), array( $F::apply( 'copyright-year', 'anna' )['ok'], $db->rows[11]['post_content'] ) );
		} );
	}
} );

group( 'year: when something is wrong', static function () {
	$F   = 'GuardNgin_Fixes';
	$bad = array(
		'a part of the page is gone' => static function ( $foot ) {
			return strpos( $foot, '2027' ) ? '' : '<p>Hello</p>';
		},
		'an error of PHP'            => static function ( $foot ) {
			return '<p>Hello</p>' . ( strpos( $foot, '2027' ) ? '<b>Warning</b>: x' : '' );
		},
		'the page does not open'     => static function ( $foot ) {
			return strpos( $foot, '2027' ) ? null : '<p>Hello</p>';
		},
	);
	foreach ( $bad as $name => $page ) {
		year_site( static function ( $db ) use ( $F, $name, $page ) {
			$text                 = $db->rows[11]['post_content'];
			$GLOBALS['year_page'] = $page;
			$r                    = $F::apply( 'copyright-year', 'automatic' );
			same( "wrong, $name: the old year is back", array( false, $text, false ), array( $r['ok'], $db->rows[11]['post_content'], get_option( 'guardngin_year_done' ) ) );
			same( "wrong, $name: it is tried again later", array( 'failed', true ), array( $F::off( 'copyright-year' )['why'], $F::off( 'copyright-year' )['until'] > time() ) );
		} );
	}
	year_site( static function ( $db ) use ( $F ) {
		$text                 = $db->rows[11]['post_content'];
		$GLOBALS['year_page'] = static function () {
			return null;
		};
		$r = $F::apply( 'copyright-year', 'automatic' );
		same( 'wrong before the change: nothing is written', array( false, $text, false ), array( $r['ok'], $db->rows[11]['post_content'], get_option( 'guardngin_year_copy' ) ) );
	} );
	year_site( static function ( $db ) use ( $F ) {
		// PHP was killed after the note, before or after the text was written.
		foreach ( array( 'before', 'after' ) as $when ) {
			$text = $db->rows[11]['post_content'];
			$F::apply( 'copyright-year', 'automatic' );
			$new  = $db->rows[11]['post_content'];
			$line = $F::log()[0];
			if ( 'before' === $when ) {
				$db->rows[11]['post_content'] = $text;
			}
			$open = array( 'ok' => false, 'open' => 0, 'time' => time() - 900 ) + $line;
			$GLOBALS['options'][ $F::LOG ] = array( $open );
			$F::finish_open();
			same( "killed $when the text: finished", array( $new, true ), array( $db->rows[11]['post_content'], $F::log()[0]['ok'] ) );
			same( "killed $when the text: with Undo", array( true, $text ), array( $F::undo( $F::log()[0]['key'] )['ok'], $db->rows[11]['post_content'] ) );
			$db->rows[11]['post_content'] = $new;
			$GLOBALS['options'][ $F::LOG ] = array( array( 'open' => $F::TRIES ) + $open );
			$F::finish_open();
			same( "killed $when the text every time: the old year", array( $text, false ), array( $db->rows[11]['post_content'], $F::log()[0]['ok'] ) );
			unset( $GLOBALS['options'][ $F::LOG ], $GLOBALS['options'][ $F::OFF ], $GLOBALS['options']['guardngin_year_done'] );
		}
	} );
	year_site( static function ( $db ) use ( $F ) {
		$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'started' => ( new DateTimeImmutable( '2026-12-31 23:50', wp_timezone() ) )->getTimestamp(), 'kind' => 'weekly' );
		$text = $db->rows[11]['post_content'];
		year_clock( '2027-01-01 00:20' );
		$r = $F::apply( 'copyright-year', 'automatic' );
		same( 'new year: a round of December does not do it, and nobody reads about it', array( false, $text, 0 ), array( $r['ok'], $db->rows[11]['post_content'], count( GuardNgin_Events::all() ) ) );
		year_clock( '2027-01-01 06:10' );
		same( 'new year: later on that day it is right', true, $F::apply( 'copyright-year', 'automatic' )['ok'] );
	} );
	year_site( static function ( $db ) use ( $F ) {
		year_clock( '2027-01-01 02:30' );
		$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = array( 'started' => GuardNgin_Htaccess::now() - 60, 'kind' => 'daily' );
		same( 'new year: a round of January does it', true, $F::apply( 'copyright-year', 'automatic' )['ok'] );
		same( 'new year: and the next nights find it', 'daily', GuardNgin_Runner::rhythm( 'content', 'year' ) );
	} );
} );

group( 'year: a website with more than one language', static function () {
	year_site( static function ( $db ) {
		if ( ! function_exists( 'pll__' ) ) {
			function pll__( $t ) {
				return $t;
			}
		}
		$db->rows[11]['post_content']      = 'x';
		$GLOBALS['options']['widget_text'] = array( 3 => array( 'text' => '© 2020 Name' ) );
		$i                                 = GuardNgin_Year::year();
		same( 'languages: a person changes both', array( 'ask', '' ), array( $i[0]['status'], $i[0]['fix'] ) );
		same( 'languages: nothing is written', array( false, '© 2020 Name' ), array( GuardNgin_Fixes::apply( 'copyright-year', 'anna' )['ok'], $GLOBALS['options']['widget_text'][3]['text'] ) );
	} );
} );

group( 'year: a note that is not complete', static function () {
	foreach ( array( null, array(), 'x', array( 'copy' => array(), 'year' => 1 ) ) as $n => $new ) {
		foreach ( array( true, false ) as $back ) {
			same( "note $n: nothing is changed, and PHP says nothing", array( false, true ), array( GuardNgin_Year::finish( null, $new, $back )['ok'], GuardNgin_Year::finish( null, $new, $back )['later'] ) );
		}
	}
} );
