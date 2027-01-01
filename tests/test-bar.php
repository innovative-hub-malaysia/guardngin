<?php
/**
 * Tests of the speech bubble "Comments" in the bar at the top: it goes only where nobody needs it.
 *
 * @package GuardNgin
 */

require_once GUARDNGIN_DIR . 'includes/class-guardngin-bar.php';
guardngin_load_checks();
GuardNgin_Runner::load( 'settings' );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );

/** The bar of WordPress, as far as it matters: entries that go and entries that stay. */
class Bar_Stub {
	public $nodes = array( 'wp-logo' => 1, 'site-name' => 1, 'updates' => 1, 'comments' => 1, 'new-content' => 1, 'my-account' => 1 );
	public function remove_node( $id ) {
		unset( $this->nodes[ $id ] );
	}
}

/** Three questions and their answers: readers (used|waiting), reviews that wait, posts that take comments. Null = no answer. */
class Bar_Db extends Fake_Db {
	public $comments = 'wp_comments';
	public $says  = array();
	public $asked = array();
	private function say( $q ) {
		$this->asked[]    = $q;
		$this->last_error = '';
		foreach ( array( 'readers' => 'FROM wp_comments c ', 'wait' => 'FROM wp_comments WHERE', 'open' => 'FROM wp_posts' ) as $name => $part ) {
			if ( false !== strpos( $q, $part ) ) {
				$this->last_error = null === $this->says[ $name ] ? 'gone away' : '';
				return $this->says[ $name ];
			}
		}
		throw new RuntimeException( "Not known: $q" );
	}
	public function prepare( $q, ...$args ) {
		return vsprintf( str_replace( '%s', "'%s'", $q ), $args );
	}
	public function get_row( $q, $how = '' ) {
		$r = $this->say( $q );
		return null === $r ? null : array_combine( array( 'used', 'waiting' ), explode( '|', $r ) );
	}
	public function get_var( $q ) {
		return $this->say( $q );
	}
}

/**
 * A website where nobody needs the bubble, but for what is given here.
 *
 * @param array $says    See Bar_Db.
 * @param array $options Options.
 * @return array The answer that is saved, and is the bubble there?
 */
function bar_site( $says = array(), $options = array() ) {
	$was                         = $GLOBALS['wpdb'];
	$GLOBALS['wpdb']             = new Bar_Db();
	$GLOBALS['wpdb']->says       = $says + array( 'readers' => '0|0', 'wait' => '0', 'open' => '0' );
	$GLOBALS['options']          = $options + array( 'default_comment_status' => 'closed' );
	try {
		GuardNgin_Bar::save();
		$GLOBALS['bar_asked'] = $GLOBALS['wpdb']->asked;
		$GLOBALS['wpdb']->asked = array();
		$there                = bar_there();
		same( 'bar: a page asks the database nothing', array(), $GLOBALS['wpdb']->asked );
		return array( get_option( GuardNgin_Bar::COMMENTS ), $there );
	} finally {
		$GLOBALS['wpdb'] = $was;
	}
}

/**
 * Make the bar as WordPress does it.
 *
 * @return bool Is the bubble there? Every other entry must be.
 */
function bar_there() {
	$GLOBALS['hooks']['admin_bar_menu'] = array();
	GuardNgin_Bar::init();
	$bar = new Bar_Stub();
	do_action( 'admin_bar_menu', $bar );
	same( 'bar: every other entry stays', array( 'wp-logo', 'site-name', 'updates', 'new-content', 'my-account' ), array_keys( array_diff_key( $bar->nodes, array( 'comments' => 1 ) ) ) );
	return isset( $bar->nodes['comments'] );
}

group( 'bar: nobody needs it', static function () {
	same( 'bar: it goes', array( 'quiet', false ), bar_site() );
	same( 'bar: an empty setting is not open', array( 'quiet', false ), bar_site( array(), array( 'default_comment_status' => '' ) ) );
	same( 'bar: after the entry of WordPress, and only there', array( 99 ), array_keys( array_filter( $GLOBALS['hooks']['admin_bar_menu'] ) ) );
	same( 'bar: three questions', 3, count( $GLOBALS['bar_asked'] ) );
	same( 'bar: only what is published, and only where somebody can write', array( 1, 1 ), array( substr_count( $GLOBALS['bar_asked'][2], "post_status = 'publish'" ), substr_count( $GLOBALS['bar_asked'][2], "post_type IN ('post','page','project')" ) ) );
	$GLOBALS['comment_types'] = array();
	same( 'bar: another plugin has taken comments from every kind of page', array( array( 'quiet', false ), 2 ), array( bar_site( array( 'open' => '7' ) ), count( $GLOBALS['bar_asked'] ) ) );
	unset( $GLOBALS['comment_types'] );
} );

group( 'bar: somebody needs it', static function () {
	$shop = array( 'active_plugins' => array( 'woocommerce/woocommerce.php' ) );
	foreach ( array(
		'a reader has written'                        => array( array( 'readers' => '1|0' ), array() ),
		'one waits for approval'                      => array( array( 'readers' => '0|1' ), array() ),
		'a review of a product waits'                 => array( array( 'wait' => '1' ), array() ),
		'a published post takes comments'             => array( array( 'open' => '1' ), array() ),
		'a shop with reviews'                         => array( array(), $shop ),
		'no answer about the readers'                 => array( array( 'readers' => null ), array() ),
		'no answer about what waits'                  => array( array( 'wait' => null ), array() ),
		'no answer about the posts'                   => array( array( 'open' => null ), array() ),
	) as $name => list( $says, $options ) ) {
		same( "bar: $name", array( 'needed', true ), bar_site( $says, $options ) );
	}
	same( 'bar: a shop without reviews', array( 'quiet', false ), bar_site( array(), $shop + array( 'woocommerce_enable_reviews' => 'no' ) ) );
	same( 'bar: new posts take comments', array( 'quiet', true ), bar_site( array(), array( 'default_comment_status' => 'open' ) ) );
} );

group( 'bar: between two checks', static function () {
	bar_site();
	update_option( 'default_comment_status', 'open' );
	same( 'bar: somebody opens comments, and it is back at once', true, bar_there() );
	update_option( 'default_comment_status', 'closed' );
	same( 'bar: and closes them', false, bar_there() );
	delete_option( GuardNgin_Bar::COMMENTS );
	same( 'bar: nobody has looked yet', true, bar_there() );
	update_option( GuardNgin_Bar::COMMENTS, 'x' );
	same( 'bar: an answer that nobody knows', true, bar_there() );
} );

group( 'bar: in wp-admin and on the website', static function () {
	$was = $GLOBALS['stub_admin'];
	foreach ( array( true, false ) as $admin ) {
		$GLOBALS['stub_admin'] = $admin;
		same( 'bar: ' . ( $admin ? 'wp-admin' : 'the website' ), array( 'quiet', false ), bar_site() );
	}
	$GLOBALS['stub_admin'] = $was;
	same( 'bar: nothing for a visitor who has no bar', array( 'admin_bar_menu', GuardNgin_Bar::COMMENTS ), call_user_func( static function () {
		$GLOBALS['hooks'] = array();
		GuardNgin_Bar::init();
		return array_keys( $GLOBALS['hooks'] );
	} ) );
	bar_site();
	GuardNgin_Quiet::over( true );
	same( 'bar: GuardNgin was switched off', true, bar_there() );
	GuardNgin_Quiet::over( false );
} );

group( 'bar: when the answer is saved', static function () {
	$b = GuardNgin_Bar::COMMENTS;
	GuardNgin_Bar::plan();
	same( 'bar: in a request of its own, at once', true, abs( wp_next_scheduled( $b ) - time() ) < 3 );
	$GLOBALS['cron'][ $b ] = 77;
	GuardNgin_Bar::plan();
	same( 'bar: planned once', 77, wp_next_scheduled( $b ) );
	$code = array();
	foreach ( array( 'includes/class-guardngin-schedule.php', 'includes/checks/settings.php', 'uninstall.php', 'guardngin.php' ) as $file ) {
		$code[] = file_get_contents( GUARDNGIN_DIR . $file );
	}
	same( 'bar: after an update and when GuardNgin is switched on, in the check of the settings, and nothing is left behind', array( 2, 1, 1, 1, 1, 1 ), array( substr_count( $code[0], 'GuardNgin_Bar::plan();' ), substr_count( $code[0], 'wp_clear_scheduled_hook( GuardNgin_Bar::COMMENTS );' ), substr_count( $code[1], 'GuardNgin_Bar::save();' ), substr_count( $code[2], "delete_option( '$b' );" ), substr_count( $code[2], "wp_clear_scheduled_hook( '$b' );" ), substr_count( $code[3], 'GuardNgin_Bar::init();' ) ) );
} );
