<?php
/**
 * Tests: reSmush.it and Schema Pro go by themselves. What only these two need, see GuardNgin_Goes_Own. The whole way with a real database is
 * in the trial on a website. Brings the part goes along.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'goes_site' ) ) {
	require __DIR__ . '/test-goes.php';
}

/** A database that knows the schemas of Schema Pro and nothing else. */
class Goesown_Db extends Goes_Db {
	public $postmeta = 'ab_postmeta';
	/** List of id, title, type. */
	public $schemas = array();
	/** Numbers of those with which visitors can rate. */
	public $rated = array();
	public $broken = false;
	/** Settings with "-" in their name, and lists: the database of test-clean.php knows only words. */
	public function query( $q ) {
		if ( is_string( $q ) && preg_match( "~^DELETE FROM ab_options WHERE option_name = '([\\w-]+)'~", $q, $m ) ) {
			unset( $GLOBALS['options'][ $m[1] ] );
			return 1;
		}
		if ( is_string( $q ) && preg_match( "~^INSERT IGNORE INTO ab_options .* SELECT '([\\w-]+)', .*x'(\\w+)'~", $q, $m ) ) {
			$text                  = hex2bin( $m[2] );
			$GLOBALS['options'] += array( $m[1] => 0 === strpos( $text, 'a:' ) ? unserialize( $text ) : $text );
			return 1;
		}
		return parent::query( $q );
	}
	/** Number of a schema => its fields, as Schema Pro saves them, or text. */
	public $fields = array();
	/** Number of a schema => how many fields somebody wrote for single pages. */
	public $single = array();
	public function get_var( $q ) {
		$text = is_array( $q ) ? $q[0] : (string) $q;
		if ( preg_match( "~^SELECT meta_value FROM ab_postmeta WHERE post_id = (\\d+) AND meta_key = 'bsf-aiosrs-local-business'~", $text, $m ) ) {
			$is = isset( $this->fields[ $m[1] ] ) ? $this->fields[ $m[1] ] : null;
			return is_array( $is ) ? serialize( $is ) : $is;
		}
		if ( preg_match( "~^SELECT COUNT\\(\\*\\) FROM ab_postmeta WHERE LEFT\\( meta_key, (\\d+) \\) = '(local-business-(\\d+)-)'~", $text, $m ) ) {
			return strlen( $m[2] ) === (int) $m[1] && isset( $this->single[ $m[3] ] ) ? (string) $this->single[ $m[3] ] : '0';
		}
		return 0 === strpos( $text, 'SELECT COUNT(*) FROM `ab_post' ) ? '0' : parent::get_var( $q );
	}
	public function get_results( $q = null, $how = '' ) {
		$text = is_array( $q ) ? $q[0] : (string) $q;
		if ( false !== strpos( $text, 'bsf-aiosrs-schema-type' ) ) {
			$this->last_error = $this->broken ? 'gone away' : '';
			return $this->broken ? null : $this->schemas;
		}
		return parent::get_results( $q, $how );
	}
	public function get_col( $q ) {
		$text = is_array( $q ) ? $q[0] : (string) $q;
		if ( false !== strpos( $text, 'INSTR( meta_value' ) ) {
			return $this->rated;
		}
		if ( 0 === strpos( $text, 'SELECT ID FROM ab_posts WHERE post_type' ) ) {
			$this->last_error = $this->broken ? 'gone away' : '';
			return array_column( $this->schemas, 'id' );
		}
		return parent::get_col( $q );
	}
}

const GOESOWN_YOAST = 'wordpress-seo/wp-seo.php';
const GOESOWN_RANK  = 'seo-by-rank-math/rank-math.php';
const GOESOWN_GRAPH = '{"@context":"https://schema.org","@graph":[{"@type":"WebPage"}]}';

/** A website with Schema Pro and an SEO plugin. */
function goesown_site( $schemas = array(), $seo = GOESOWN_YOAST, $options = array(), $plugins = array() ) {
	goes_site( array( 'wp-schema-pro/wp-schema-pro.php' => 'Schema Pro' ) + ( $seo ? array( $seo => 'SEO' ) : array() ) + $plugins, array(), array_filter( array( 'wp-schema-pro/wp-schema-pro.php', $seo ) ), $options );
	$old                = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']    = new Goesown_Db();
	foreach ( get_object_vars( $old ) as $name => $value ) {
		$GLOBALS['wpdb']->$name = $value;
	}
	$GLOBALS['wpdb']->postmeta = 'ab_postmeta';
	$GLOBALS['wpdb']->tables['ab_postmeta'] = 1;
	$GLOBALS['wpdb']->rows['ab_postmeta']   = array();
	foreach ( $schemas as $id => $s ) {
		$GLOBALS['wpdb']->schemas[] = array( 'id' => (string) $id, 'title' => $s[0], 'type' => $s[1] );
	}
}

/** A page with the block of Yoast SEO, and more. */
function goesown_page( $more = '', $graph = GOESOWN_GRAPH, $class = 'yoast-schema-graph' ) {
	return '<html><head><script type="application/ld+json" class="' . $class . '">' . $graph . '</script>' . $more . '</head></html>';
}

/** A block of Schema Pro. */
function goesown_pro( $text = '{"@type":"LocalBusiness"}' ) {
	return '<!-- Schema optimized by Schema Pro --><script type="application/ld+json">' . $text . '</script><!-- / Schema optimized by Schema Pro -->';
}

group( 'own: what is in a page', static function () {
	$O    = 'GuardNgin_Goes_Own';
	$y    = 'yoast-schema-graph';
	$r    = 'rank-math-schema|rank-math-schema-pro';
	$is   = static function ( $html, $name ) use ( $O ) {
		return array_values( $O::blocks( $html, $name ) );
	};
	$none = array( false, false, 0 );
	same( 'Yoast SEO', array( true, false, 0 ), $is( goesown_page(), $y ) );
	same( 'the other way around, and other quotes', array( true, false, 0 ), $is( "<script class='a yoast-schema-graph b' data-x type='application/ld+json'>" . GOESOWN_GRAPH . '</script>', $y ) );
	same( 'without quotes', array( true, false, 0 ), $is( '<script type=application/ld+json class=yoast-schema-graph>' . GOESOWN_GRAPH . '</script>', $y ) );
	same( 'Rank Math, free and paid', array( true, true ), array( $is( goesown_page( '', GOESOWN_GRAPH, 'rank-math-schema' ), $r )[0], $is( goesown_page( '', GOESOWN_GRAPH, 'rank-math-schema-pro' ), $r )[0] ) );
	same( 'another one is not enough', $none, $is( goesown_page( '', GOESOWN_GRAPH, 'aioseo-schema' ), $y ) );
	same( 'a longer name neither', $none, $is( goesown_page( '', GOESOWN_GRAPH, 'x-yoast-schema-graph' ), $y ) );
	same( 'broken', array( false, false, 1 ), $is( goesown_page( '', '{"@graph":[' ), $y ) );
	same( 'nothing in it', array( false, false, 1 ), $is( goesown_page( '', '[]' ), $y ) );
	same( 'an empty list', $none, $is( goesown_page( '', '{"@context":"x","@graph":[]}' ), $y ) );
	same( 'no page', $none, $is( '', $y ) );
	same( 'with a block of Schema Pro, that is not counted', array( true, true, 0 ), $is( goesown_page( goesown_pro( '[]' ) . str_replace( 'Schema optimized', 'breadcrumb Schema optimized', goesown_pro( '' ) ) ), $y ) );
	same( 'an empty one of somebody else', array( true, true, 1 ), $is( goesown_page( goesown_pro() . '<script type="application/ld+json"></script>' ), $y ) );
} );

group( 'own: may Schema Pro go?', static function () {
	$O  = 'GuardNgin_Goes_Own';
	$is = static function ( $type, $auto = true ) use ( $O ) {
		goesown_site( array( 12 => array( 'My <b>one</b>', $type ) ) );
		return $O::why( 'schema-pro', $auto );
	};
	foreach ( array( 'local-business', 'article', 'webpage' ) as $type ) {
		same( "$type: nothing is lost", '', $is( $type ) );
	}
	foreach ( array( 'faq' => 'FAQ', 'product' => 'Product', 'job-posting' => 'Job posting', 'custom-markup' => 'text of its own', 'podcast' => 'Podcast', '' => 'of an unknown kind' ) as $type => $name ) {
		same( "$type: stays, with its name and kind", 'Yoast SEO does not write this by itself: "My one" (' . $name . ')', $is( $type ) );
		same( "$type: a person can do it", '', $is( $type, false ) );
	}
	goesown_site( array( 1 => array( 'A', 'local-business' ), 2 => array( 'B', 'recipe' ) ) );
	same( 'one of two is enough', 1, substr_count( $O::why( 'schema-pro' ), '"B" (Recipe)' ) );
	goesown_site( array( 1 => array( 'A', 'local-business' ) ) );
	$GLOBALS['wpdb']->rated = array( '1' );
	same( 'visitors give stars with it', 1, substr_count( $O::why( 'schema-pro' ), '"A" (Local business, visitors can rate with it)' ) );
	$GLOBALS['wpdb']->broken = true;
	same( 'the database does not answer', 1, substr_count( $O::why( 'schema-pro' ), 'the database did not say' ) );
	goesown_site( array(), '' );
	same( 'without an SEO plugin it stays, also for a person', array( 1, 1 ), array( substr_count( $O::why( 'schema-pro' ), 'neither Yoast SEO nor Rank Math' ), substr_count( $O::why( 'schema-pro', false ), 'neither Yoast SEO nor Rank Math' ) ) );
	same( 'and what it left stays too', false, GuardNgin_Clean_List::ready( 'schema-pro' ) );
	goesown_site( array(), GOESOWN_RANK );
	same( 'control: Rank Math', array( '', true ), array( $O::why( 'schema-pro' ), GuardNgin_Clean_List::ready( 'schema-pro' ) ) );
	same( 'reSmush.it needs none of this', '', $O::why( 'resmushit' ) );
} );

group( 'own: the pages before and after', static function () {
	$O     = 'GuardNgin_Goes_Own';
	$asked = array();
	$set   = static function ( $body, $code = 200 ) use ( &$asked ) {
		$GLOBALS['server'] = static function ( $url ) use ( $body, $code, &$asked ) {
			$asked[] = $url;
			return array( 'code' => $code, 'headers' => array(), 'body' => is_array( $body ) ? $body[ min( count( $asked ), count( $body ) ) - 1 ] : $body );
		};
		$asked = array();
	};
	goesown_site();
	$job = array( 'slug' => 'resmushit' );
	same( 'nothing to ask for reSmush.it', array( null, array( 'slug' => 'resmushit' ) ), array( $O::look( $job, 0, false ), $job ) );
	$job = array( 'slug' => 'schema-pro', 'key' => 'c1' );
	$set( goesown_page( goesown_pro() ) );
	same( 'before: good', array( '', 1 ), array( $O::look( $job, 0, false ), count( $asked ) ) );
	same( 'never out of a cache', 1, preg_match( '~[?&]guardngin=\d+~', $asked[0] ) );
	same( 'the last one', null, $O::look( $job, count( $job['blocks'] ), false ) );
	foreach ( array( 'switched off' => '<html></html>', 'broken' => goesown_page( '', '{' ) ) as $name => $body ) {
		$set( $body );
		$new = array( 'slug' => 'schema-pro' );
		same( "before: $name: nothing goes", 1, substr_count( (string) $O::look( $new, 0, false ), 'Yoast SEO does not tell Google what is on the page' ) );
		same( "after: $name: back", 1, substr_count( (string) $O::look( $job, 0, true ), 'Yoast SEO does not tell Google what is on the page' ) );
	}
	$set( goesown_page(), 500 );
	same( 'an error is no answer', 1, substr_count( (string) $O::look( $job, 0, true ), 'gave no clear answer' ) );
	$set( goesown_page( goesown_pro() ) );
	same( 'after: its blocks are still there', 1, substr_count( (string) $O::look( $job, 0, true ), 'still had the blocks of Schema Pro' ) );
	$set( goesown_page( '<script type="application/ld+json">[]</script>' ) );
	same( 'after: an empty block', 1, substr_count( (string) $O::look( $job, 0, true ), 'had an empty block' ) );
	$set( array( '', goesown_page() ) );
	same( 'after: bad for a moment', array( '', 2 ), array( $O::look( $job, 0, true ), count( $asked ) ) );
	$set( goesown_page( '<script type="application/ld+json">[]</script>' ) );
	$old = array( 'slug' => 'schema-pro' );
	same( 'control: an empty block of somebody else was there before', array( '', '' ), array( $O::look( $old, 0, false ), $O::look( $old, 0, true ) ) );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'the SEO plugin was switched off meanwhile', 1, substr_count( (string) $O::look( $job, 0, true ), 'any more' ) );
} );

group( 'own: which entries go', static function () {
	$O = 'GuardNgin_Goes_Own';
	goesown_site( array( 12 => array( 'A', 'local-business' ), 13 => array( 'B', "x' OR 1=1 -- " ) ) );
	$rows = $O::rows( 'schema-pro' );
	same( 'first what belongs to a post', array( 'ab_postmeta', 'ab_posts' ), array_keys( $rows ) );
	same( 'the posts by their numbers', "post_type = 'aiosrs-schema' AND ID IN ( 12, 13 )", $rows['ab_posts'] );
	same( 'what somebody wrote for one page', 1, substr_count( $rows['ab_postmeta'], "LEFT( meta_key, 18 ) = 'local-business-12-'" ) );
	same( 'a name that is none is left out', 0, substr_count( $rows['ab_postmeta'], '1=1' ) );
	same( 'nothing that the database reads as any letter', 0, preg_match( '~%|\{~', implode( '', $rows ) ) );
	same( 'the finished blocks are not in the copy', 1, substr_count( $rows['ab_postmeta'], "meta_key NOT IN ( 'wp_schema_pro_optimized_structured_data', '_wp_schema_pro_optimized_structured_data_signature' )" ) );
	goesown_site();
	same( 'no schema: no posts', array( 'ab_postmeta' ), array_keys( $O::rows( 'schema-pro' ) ) );
	$GLOBALS['wpdb']->broken = true;
	same( 'the database does not answer', null, $O::rows( 'schema-pro' ) );
	same( 'reSmush.it', array( 'ab_postmeta' => "meta_key IN ( 'resmushed_quality', 'resmushed_cumulated_original_sizes', 'resmushed_cumulated_optimized_sizes', 'resmushed_disabled' )" ), $O::rows( 'resmushit' ) );
	same( 'every other plugin', array(), $O::rows( 'redirection' ) );
	$p = GuardNgin_Clean_List::one( 'schema-pro' );
	same( 'settings that others share are not in the list', array_fill( 0, 6, false ), array_map( static function ( $n ) use ( $p ) {
		return GuardNgin_Clean_List::fits( $p['options'], $n );
	}, array( 'brainstrom_products', 'brainstrom_bundled_products', 'bsf_options', 'astra_notices_allowed', 'hide_label', 'custom_user_role' ) ) );
	same( 'control: its own are', array_fill( 0, 4, true ), array_map( static function ( $n ) use ( $p ) {
		return GuardNgin_Clean_List::fits( $p['options'], $n );
	}, array( 'wp-schema-pro-general-settings', 'aiosrs-pro-settings', 'schema_pro_db_version', 'wp_backward_field1213' ) ) );
} );

group( 'own: the licence', static function () {
	$O     = 'GuardNgin_Goes_Own';
	$maker = static function ( $file, $author ) {
		$GLOBALS['plugins'][ $file ]['Author'] = $author;
	};
	$lic   = array( 'brainstrom_products' => array( 'plugins' => array( 'x' => array( 'purchase_key' => 'SECRET' ) ) ) );
	goesown_site( array(), GOESOWN_YOAST, $lic );
	$maker( 'wp-schema-pro/wp-schema-pro.php', 'Brainstorm Force' );
	mkdir( WP_PLUGIN_DIR . '/wp-schema-pro/admin/bsf-core', 0755, true );
	same( 'nobody else needs it: only its name', array( 'brainstrom_products' ), $O::secrets( 'schema-pro' ) );
	$maker( 'old-slider/old-slider.php', '<a href="https://www.brainstormforce.com">BSF</a>' );
	same( 'a plugin of the same maker that is off', array(), $O::secrets( 'schema-pro' ) );
	$maker( 'old-slider/old-slider.php', 'Somebody' );
	same( 'control', 1, count( $O::secrets( 'schema-pro' ) ) );
	mkdir( WP_PLUGIN_DIR . '/old-slider/admin/bsf-core', 0755, true );
	same( 'one with another name of its maker', array(), $O::secrets( 'schema-pro' ) );
	rmdir( WP_PLUGIN_DIR . '/old-slider/admin/bsf-core' );
	mkdir( WP_CONTENT_DIR . '/themes/old-look/bsf-core' );
	same( 'a theme', array(), $O::secrets( 'schema-pro' ) );
	rmdir( WP_CONTENT_DIR . '/themes/old-look/bsf-core' );
	same( 'control again', 1, count( $O::secrets( 'schema-pro' ) ) );
	same( 'not with reSmush.it', array(), $O::secrets( 'resmushit' ) );
	goesown_site();
	same( 'there is none', array(), $O::secrets( 'schema-pro' ) );
} );

group( 'own: addresses of social profiles', static function () {
	$O    = 'GuardNgin_Goes_Own';
	$from = array( 'facebook' => 'https://www.facebook.com/firm/', 'twitter' => 'https://twitter.com/firm', 'google-plus' => 'https://plus.google.com/1', 'instagram' => 'https://www.instagram.com/firm', 'youtube' => 'no address', 'linkedin' => '', 'other' => array( 'https://example.com/me', 'https://www.instagram.com/firm' ) );
	$run  = static function ( $seo, $option, $now, $more = array() ) use ( $O, $from ) {
		goesown_site( array(), $seo, array( 'wp-schema-pro-social-profiles' => $from, $option => $now ) + $more );
		$job = array( 'slug' => 'schema-pro', 'key' => 'c1' );
		$O::social( $job );
		$ok = $O::social_in( $job );
		return array( $job, $ok, get_option( $option ) );
	};
	$none             = array( 'facebook_site' => '', 'twitter_site' => '', 'other_social_urls' => array(), 'opengraph' => true );
	list( $job, $ok, $is ) = $run( GOESOWN_YOAST, 'wpseo_social', $none );
	$want             = array( 'facebook_site' => 'https://www.facebook.com/firm/', 'twitter_site' => 'firm', 'other_social_urls' => array( 'https://www.instagram.com/firm', 'https://example.com/me' ), 'opengraph' => true );
	same( 'Yoast SEO has none: it gets them', array( true, $want ), array( $ok, array_merge( $none, $is ) ) );
	same( 'twice is as good as once', array( true, $is ), array( $O::social_in( $job ), get_option( 'wpseo_social' ) ) );
	$O::social_out( $job );
	same( 'Undo: as before', true, $none == get_option( 'wpseo_social' ) ); // phpcs:ignore Universal.Operators.StrictComparisons -- in any order.
	// Somebody who can write into the database puts another address into the note. It gets on no page, and Undo brings none back.
	$bad                                   = $job;
	$bad['social']['new']['facebook_site'] = 'https://evil.test/';
	same( 'a changed note: nothing is written', array( false, true ), array( $O::social_in( $bad ), $none == get_option( 'wpseo_social' ) ) ); // phpcs:ignore Universal.Operators.StrictComparisons -- in any order.
	$O::social_in( $job );
	$bad                                   = $job;
	$bad['social']['old']['facebook_site'] = 'https://evil.test/';
	same( 'a changed note: Undo leaves it and says so', array( 1, 'https://www.facebook.com/firm/' ), array( substr_count( $O::social_out( $bad ), 'somebody changed the note' ), get_option( 'wpseo_social' )['facebook_site'] ) );
	same( 'a seal of another job does not fit', false, $O::social_in( array( 'key' => 'c2' ) + $job ) );
	$O::social_out( $job );
	$O::social_in( $job );
	$GLOBALS['options']['wpseo_social']['facebook_site'] = 'https://www.facebook.com/new';
	$O::social_out( $job );
	same( 'Undo: what somebody wrote since stays', array( 'https://www.facebook.com/new', '', array() ), array_values( array_intersect_key( array_merge( $none, get_option( 'wpseo_social' ) ), array( 'facebook_site' => 1, 'twitter_site' => 1, 'other_social_urls' => 1 ) ) ) );
	$has = array( 'other_social_urls' => array( 'https://example.com/own' ) ) + $none;
	same( 'it has one: nothing changes', array( array(), false, $has ), array( $run( GOESOWN_YOAST, 'wpseo_social', $has )[0]['social'], $run( GOESOWN_YOAST, 'wpseo_social', $has )[1], $run( GOESOWN_YOAST, 'wpseo_social', $has )[2] ) );
	same( 'the website stands for a person', $none, $run( GOESOWN_YOAST, 'wpseo_social', $none, array( 'wpseo_titles' => array( 'company_or_person' => 'person' ) ) )[2] );
	$GLOBALS['options']['wpseo_social'] = array( 'twitter_site' => 'somebody' ) + $none;
	same( 'somebody wrote one between the search and the end', array( false, 'somebody', '' ), array( $O::social_in( $job ), get_option( 'wpseo_social' )['twitter_site'], get_option( 'wpseo_social' )['facebook_site'] ) );
	list( $job, $ok, $is ) = $run( GOESOWN_RANK, 'rank-math-options-titles', array( 'x' => 1 ) );
	same( 'Rank Math', array( true, array( 'social_additional_profiles' => "https://www.instagram.com/firm\nhttps://example.com/me", 'social_url_facebook' => 'https://www.facebook.com/firm/', 'twitter_author_names' => 'firm', 'x' => 1 ) ), array( $ok, call_user_func( static function ( $a ) {
		ksort( $a );
		return $a;
	}, $is ) ) );
	$O::social_out( $job );
	same( 'Rank Math: Undo', array( 'x' => 1 ), get_option( 'rank-math-options-titles' ) );
	goesown_site();
	$job = array( 'slug' => 'schema-pro', 'key' => 'c1' );
	$O::social( $job );
	same( 'Schema Pro has none', array( false, false ), array( $O::social_in( $job ), isset( $job['social'] ) && $job['social'] ) );
} );

/** Settings of a "Local Business" as on a real website: address, phone number, opening hours, and visitors can rate. */
function goesown_firm() {
	return array(
		'name'                          => 'blogname',
		'image'                         => 'site_logo',
		'telephone'                     => 'custom-text',
		'telephone-custom-text'         => '+60 3 1234',
		'location-street'               => 'fixed-text',
		'location-street-fixed-text'    => '1 Some Street',
		'location-country'              => 'create-field',
		'price-range'                   => 'none',
		'hours-specification'           => array( array( 'days' => 'custom-text', 'days-custom-text' => array( 'Monday' ), 'opens' => 'custom-text', 'opens-custom-text' => '09:00', 'closes' => 'none' ) ),
		'rating'                        => 'accept-user-rating',
	);
}

group( 'own: a "Local Business"', static function () {
	$O   = 'GuardNgin_Goes_Own';
	$is  = static function ( $fields, $single = 0, $seo = GOESOWN_YOAST ) use ( $O ) {
		goesown_site( array( 7 => array( 'The firm', 'local-business' ) ), $seo );
		$GLOBALS['wpdb']->fields = array( 7 => $fields );
		$GLOBALS['wpdb']->single = array( 7 => $single );
		$why = $O::why( 'schema-pro' );
		return '' === $why ? '' : substr( $why, strpos( $why, '(' ) );
	};
	$empty = array( 'name' => 'blogname', 'image' => 'create-field', 'telephone' => 'create-field', 'location-street' => 'create-field', 'location-country' => 'none', 'price-range' => 'custom-text', 'price-range-custom-text' => ' ', 'hours-specification' => array( array( 'days' => 'none', 'opens' => 'none', 'closes' => 'none' ) ) );
	same( 'nothing in it: it goes', array( '', '', '' ), array( $is( $empty ), $is( null ), $is( array() ) ) );
	same( 'one field of one page', '(Local business with fields of single pages)', $is( $empty, 1 ) );
	foreach ( array(
		'phone number'  => array( 'telephone-custom-text' => '1', 'telephone' => 'custom-text' ),
		'address'       => array( 'location-country-fixed-text' => 'MY', 'location-country' => 'fixed-text' ),
		'price range'   => array( 'price-range-custom-text' => '$$' ),
		'opening hours' => array( 'hours-specification' => array( array( 'days' => 'none' ), array( 'opens' => 'custom-text', 'opens-custom-text' => '09:00' ) ) ),
	) as $word => $more ) {
		same( "$word: it stays", "(Local business with $word)", $is( $more + $empty ) );
	}
	same( 'the place on the map is an address', '(Local business with address)', $is( array( 'geo-latitude' => 'specific-field', 'geo-latitude-specific-field' => 'lat' ) + $empty ) );
	same( 'settings that nobody can read', '(Local business with settings that cannot be read)', $is( 'a:2:{s:4:"name' ) );

	// As on a real website.
	$is( goesown_firm() );
	$GLOBALS['wpdb']->rated = array( '7' );
	goes_backup();
	$all = '"The firm" (Local business with address, phone number, opening hours, visitors can rate with it)';
	$p   = goes_point( 'updates-goes-schema-pro' );
	same( 'the real one: it stays, and the point asks with all of it', array( 'ask', 'clean-schema-pro', 1, 1 ), array( $p['status'], $p['fix'], substr_count( $p['detail'], $all ), substr_count( $p['detail'], ' Yoast SEO does not write address and opening hours.' ) ) );
	same( 'never what stands in it', 0, preg_match( '~1234|Some Street|09:00~', $p['detail'] ) );
	same( 'by itself never, with the button yes', array( false, '' ), array( '' === GuardNgin_Goes::stops( 'schema-pro', true ), GuardNgin_Goes::stops( 'schema-pro', false ) ) );
	$GLOBALS['options']['active_plugins'][] = 'wpseo-local/local-seo.php';
	same( 'with the plugin Yoast Local it can', 1, substr_count( goes_point( 'updates-goes-schema-pro' )['detail'], ' Yoast SEO writes address and opening hours only when somebody entered them there.' ) );
	$is( goesown_firm(), 0, GOESOWN_RANK );
	same( 'Rank Math can', 1, substr_count( $O::names( 'schema-pro', '' ), ' Rank Math writes address and opening hours only when somebody entered them there.' ) );
	$is( array( 'telephone' => 'custom-text', 'telephone-custom-text' => '1' ) );
	same( 'only a phone number: no sentence about opening hours', 0, substr_count( $O::names( 'schema-pro', '' ), 'opening hours' ) );

	// What goes has its name too.
	goesown_site( array( 1 => array( 'News', 'article' ), 2 => array( 'Firm', 'local-business' ) ) );
	$names = ' In it: "News" (Article), "Firm" (Local business).';
	$GLOBALS['options']['updraft_backup_history'] = array();
	same( 'before it goes', 1, substr_count( goes_point( 'updates-goes-schema-pro' )['detail'], $names ) );
	goes_backup();
	same( 'when it goes', array( 'fix', 1 ), array( goes_point( 'updates-goes-schema-pro' )['status'], substr_count( goes_point( 'updates-goes-schema-pro' )['detail'], $names ) ) );
	goesown_site( array( 1 => array( 'News', 'article' ), 2 => array( 'Questions', 'faq' ) ) );
	same( 'the button takes the others too, and the point says it', 1, substr_count( goes_point( 'updates-goes-schema-pro' )['detail'], 'deletes the plugin with all of it, also "News" (Article).' ) );
} );

group( 'own: a whole clean-up, its line in History, and a kill beside the social profiles', static function () {
	$none  = array( 'facebook_site' => '', 'twitter_site' => '', 'other_social_urls' => array() );
	$start = static function () use ( $none ) {
		goesown_site( array( 7 => array( 'The firm', 'local-business' ) ), GOESOWN_YOAST, array( 'wp-schema-pro-social-profiles' => array( 'facebook' => 'https://www.facebook.com/firm' ), 'wpseo_social' => $none ) );
		$GLOBALS['wpdb']->fields = array( 7 => goesown_firm() );
		$GLOBALS['server']       = static function () {
			return array( 'code' => 200, 'headers' => array(), 'body' => goesown_page() );
		};
		include_once WP_PLUGIN_DIR . '/wp-schema-pro/wp-schema-pro.php'; // As WordPress does with one that is switched on.
		goes_days( 0 );
		goes_backup();
	};
	$run  = static function ( $place = '' ) {
		$dead = false;
		if ( $place ) {
			GuardNgin_Clean::$pause = static function ( $name ) use ( $place, &$dead ) {
				if ( $name === $place ) {
					$dead = true;
					throw new RuntimeException( 'PHP was killed here.' );
				}
			};
		}
		GuardNgin_Fixes::apply( 'clean-schema-pro' );
		for ( $n = 0; $n < 8 && ! $dead && isset( $GLOBALS['options'][ GuardNgin_Clean_Timer::AT ] ); $n++ ) {
			GuardNgin_Clean::go();
		}
		return $dead;
	};
	$line = static function () {
		$log = GuardNgin_Fixes::log();
		return end( $log );
	};
	$has  = static function () {
		return get_option( 'wpseo_social' )['facebook_site'];
	};
	$start();
	$run();
	$l = $line();
	same( 'control: after the click it is gone, and Yoast SEO has the address', array( true, false, 'https://www.facebook.com/firm' ), array( $l['ok'], is_dir( WP_PLUGIN_DIR . '/wp-schema-pro' ), $has() ) );
	same( 'History names it, and what is not there any more', array( 1, 1 ), array( substr_count( $l['message'], ' In it was: "The firm" (Local business with address, phone number, opening hours). Yoast SEO does not write address and opening hours.' ), substr_count( $l['message'], 'It got the addresses of the social profiles' ) ) );
	goes_undo( 'schema-pro' );
	same( 'Undo takes the address back', array( true, '' ), array( is_dir( WP_PLUGIN_DIR . '/wp-schema-pro' ), $has() ) );

	// lane vault-230: the same from the command line. The point asks a person, so the command asks too.
	require_once GUARDNGIN_DIR . 'includes/class-guardngin-cli.php';
	$type = static function ( $assoc = array() ) {
		WP_CLI::$out = '';
		try {
			( new GuardNgin_CLI() )->fix( array( 'clean-schema-pro' ), $assoc );
		} catch ( Exception $e ) {
			return 'NO ' . $e->getMessage();
		}
		return WP_CLI::$out;
	};
	$start();
	same( 'command: it says what Yoast SEO does not write, and deletes nothing', array( 'NO It does not go by itself, because Yoast SEO does not write this by itself: "The firm" (Local business with address, phone number, opening hours). Nothing was deleted. To delete it all the same, write --yes behind the command.', true, array() ), array( $type(), is_dir( WP_PLUGIN_DIR . '/wp-schema-pro' ), GuardNgin_Clean::jobs() ) );
	$say = $type( array( 'yes' => true ) );
	goes_on();
	same( 'command: with --yes it goes, as with the button', array( false, false, true ), array( strpos( $say, 'NO ' ), is_dir( WP_PLUGIN_DIR . '/wp-schema-pro' ), $line()['ok'] ) );
	goesown_site( array( 1 => array( 'News', 'article' ) ) );
	goes_days( 0 );
	same( 'command: nothing is in it that Yoast SEO does not write, so nothing is asked', '', GuardNgin_Goes::asks( 'schema-pro' ) );

	foreach ( array( 'the job goes on' => '', 'a part of the copy is gone, and it goes back' => 'part', 'the whole copy is gone, and it goes back' => 'all' ) as $what => $lost ) {
		$start();
		$dead                   = $run( 'social' );
		GuardNgin_Clean::$pause = null;
		same( "killed right after it was written: $what: the address is there, nobody noted the end", array( true, 'https://www.facebook.com/firm', false ), array( $dead, $has(), ! empty( current( GuardNgin_Clean::jobs() )['carried'] ) ) );
		$keys = preg_grep( '~\\|1000000\\|~', array_keys( $GLOBALS['wpdb']->copies ), PREG_GREP_INVERT );
		if ( 'part' === $lost ) {
			unset( $GLOBALS['wpdb']->copies[ end( $keys ) ] );
		} elseif ( $lost ) {
			$GLOBALS['wpdb']->copies = array();
		}
		unset( $GLOBALS['options']['guardngin_lock'] );
		goes_on();
		same( "and then: $what", $lost ? array( false, '' ) : array( true, 'https://www.facebook.com/firm' ), array( $line()['ok'], $has() ) );
	}

	// Somebody was faster: what that person wrote stays.
	$start();
	GuardNgin_Clean::$pause = static function ( $name ) {
		if ( 'light' === $name ) {
			$GLOBALS['options']['wpseo_social']['facebook_site'] = 'https://www.facebook.com/own';
		}
	};
	$run();
	GuardNgin_Clean::$pause = null;
	same( 'somebody wrote one meanwhile: it stays, and History does not claim it', array( true, 'https://www.facebook.com/own', 0 ), array( $line()['ok'], $has(), substr_count( $line()['message'], 'social profiles' ) ) );
	goes_undo( 'schema-pro' );
	same( 'also after Undo', 'https://www.facebook.com/own', $has() );
	goes_end();
} );

/** The point about one of the two. */
function goesown_point( $slug ) {
	$p = goes_point( 'updates-goes-' . $slug );
	return $p ? array( $p['status'], $p['fix'] ) : null;
}

group( 'own: what the page says, and when it goes', static function () {
	$G      = 'GuardNgin_Goes';
	$smush  = array( 'resmushit-image-optimizer/resmushit.php' => 'reSmush.it Image Optimizer' );
	$is     = static function ( $slug ) use ( $G ) {
		$u = $G::unit( $slug );
		return $u ? array( $u['what'], $u['on'] ) : null;
	};
	goesown_site( array( 1 => array( 'A', 'local-business' ) ) );
	same( 'Schema Pro, switched on', array( 'own', true ), $is( 'schema-pro' ) );
	$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( 'wp-schema-pro/wp-schema-pro.php' ) ) );
	same( 'and off', array( 'own', false ), $is( 'schema-pro' ) );
	goesown_site( array(), '' );
	same( 'without an SEO plugin nobody touches it, on or off', array( null, null, null ), array( $is( 'schema-pro' ), $is( 'plugin-wp-schema-pro' ), goesown_point( 'schema-pro' ) ) );

	// No backup yet.
	$GLOBALS['options']['updraft_backup_history'] = array();
	goesown_site( array( 1 => array( 'A', 'local-business' ) ), GOESOWN_YOAST, array(), $smush );
	same( 'no backup: both wait, and the point says it', array( array( 'ok', '' ), array( 'ok', '' ), true ), array( goesown_point( 'schema-pro' ), goesown_point( 'resmushit' ), false !== strpos( goes_point( 'updates-goes-schema-pro' )['detail'], 'It waits, because there is no complete backup yet' ) ) );
	same( 'and it cannot go', 1, substr_count( $G::stops( 'schema-pro', true ), 'there is no complete backup yet' ) );
	goes_backup();
	foreach ( array( true, false ) as $night ) {
		goes_hour( $night );
		$at = $night ? 'by night' : 'by day';
		same( "$at: with the first look, no day to wait", array( array( 'fix', 'clean-schema-pro' ), array( 'fix', 'clean-resmushit' ) ), array( goesown_point( 'schema-pro' ), goesown_point( 'resmushit' ) ) );
		same( "$at: nothing stops it", array( '', '' ), array( $G::stops( 'schema-pro', true ), $G::stops( 'resmushit', true ) ) );
	}
	GuardNgin_Runner::$timed = false;
	same( 'a person looks: the next check of the timer does it', array( 'ok', '' ), goesown_point( 'schema-pro' ) );
	GuardNgin_Runner::$asked = true;
	same( 'a person checks: it goes right after that', true, false !== strpos( goes_point( 'updates-goes-schema-pro' )['detail'], ' It goes in the next minutes.' ) );
	GuardNgin_Runner::$asked = false;
	same( 'with a button to keep it', array( 'goes-keep-schema-pro' ), goes_point( 'updates-goes-schema-pro' )['fixes'] );
	GuardNgin_Runner::$timed = true;
	$G::keep( 'goes-keep-schema-pro' );
	same( 'somebody keeps it: no point, and it stays', array( null, 1 ), array( goesown_point( 'schema-pro' ), substr_count( $G::stops( 'schema-pro', true ), 'to keep it' ) ) );

	// A kind that the SEO plugin does not write.
	goesown_site( array( 1 => array( 'Questions', 'faq' ) ) );
	goes_backup();
	$p = goes_point( 'updates-goes-schema-pro' );
	same( 'FAQ: it stays, with name, kind and a button', array( array( 'ask', 'clean-schema-pro' ), 1, 1 ), array( goesown_point( 'schema-pro' ), substr_count( $p['detail'], '"Questions" (FAQ)' ), substr_count( $G::stops( 'schema-pro', true ), 'does not write this by itself' ) ) );
	same( 'the button works', '', $G::stops( 'schema-pro', false ) );
	// lane vault-230
	$ask = GuardNgin_Words::ask( 'clean-schema-pro', isset( $p['confirm'] ) ? $p['confirm'] : '', $p['title'] );
	same( 'the pop-up of the button says what is lost', array( 'Delete Schema Pro now?', 'Google does not get this from the website any more: "Questions" (FAQ). Yoast SEO does not write it by itself. GuardNgin makes a copy first and tests the website after it. Undo works for 30 days.' ), array( $ask['ask'], preg_replace( '~ Undo is in History\.$~', '', $ask['text'] ) ) );
	same( 'no second point names it', array(), preg_grep( '~schema~i', array_map( static function ( $u ) use ( $G ) {
		return $G::says( $G::plan(), 'wp-schema-pro/wp-schema-pro.php', $u );
	}, array( 'Schema Pro' ) ) ) );

	// The look at the pages did not work.
	goesown_site( array( 1 => array( 'A', 'local-business' ) ) );
	goes_backup();
	$GLOBALS['options'][ GuardNgin_Fixes::OFF ] = array( 'clean-schema-pro' => array( 'time' => time(), 'why' => 'failed', 'until' => 0, 'message' => 'Nothing was deleted, because Yoast SEO does not tell Google what is on the page x.' ) );
	$p = goes_point( 'updates-goes-schema-pro' );
	same( 'a calm point with the reason', array( 'info', '', 1 ), array( $p['status'], $p['fix'], substr_count( $p['detail'], 'because Yoast SEO does not tell Google what is on the page x' ) ) );

	// Where nothing may be deleted.
	goesown_site( array( 1 => array( 'A', 'local-business' ) ), GOESOWN_YOAST, array(), $smush );
	goes_backup();
	$GLOBALS['no_file_mods'] = true;
	same( 'files must not be changed: no point', array( null, null ), array( goesown_point( 'schema-pro' ), goesown_point( 'resmushit' ) ) );
	$GLOBALS['no_file_mods']   = false;
	$GLOBALS['stub_multisite'] = true;
	same( 'a network: no point, and it stays', array( null, 1 ), array( goesown_point( 'resmushit' ), substr_count( $G::stops( 'resmushit', true ), 'network' ) ) );
	$GLOBALS['stub_multisite'] = false;
	goes_end();
} );
