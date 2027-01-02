<?php
/**
 * Who can do what an administrator can, whatever the account or its role is called. lane 155.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'watch' ) as $gn_file ) {
	require_once $gn_file;
}

/** The accounts with what is saved for each of them, and the option with the roles. */
class Strong_Db extends Watch_Db {
	public $roles = array();
	public function get_results( $q = null ) {
		if ( ! is_array( $q ) || false === strpos( $q[0], 'AS rights' ) || $this->down ) {
			return parent::get_results( $q );
		}
		$this->last_error = '';
		$out              = array();
		foreach ( $GLOBALS['people'] as $u ) {
			$text = serialize( strong_rights( $u ) );
			$hit  = array_filter( array_slice( $q[1][0], 2, -1 ), static function ( $like ) use ( $text ) {
				return false !== strpos( $text, stripslashes( trim( $like, '%' ) ) );
			} );
			if ( $hit && false === strpos( $text, '"administrator"' ) ) {
				$out[] = (object) ( array( 'display_name' => 'Somebody', 'rights' => $text ) + get_object_vars( $u ) );
			}
		}
		return $out;
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && 'wp_user_roles' === $q[1][0] ) {
			$this->last_error = $this->down ? 'gone away' : '';
			return $this->down ? null : serialize( $this->roles );
		}
		return parent::get_var( $q );
	}
}

/** What WordPress has saved for this account: its roles and what was written to itself. */
function strong_rights( $u ) {
	return array_fill_keys( $u->roles, true ) + ( isset( $u->own ) ? $u->own : array() );
}

/** A role as WordPress saves it. */
function strong_role( ...$rights ) {
	return array( 'name' => 'x', 'capabilities' => array_fill_keys( $rights, true ) );
}

/** WooCommerce is switched on, or off. */
function strong_shop( $on ) {
	update_option( 'active_plugins', array_merge( array_diff( (array) get_option( 'active_plugins', array() ), array( 'woocommerce/woocommerce.php' ) ), $on ? array( 'woocommerce/woocommerce.php' ) : array() ) );
	do_action( $on ? 'activated_plugin' : 'deactivated_plugin', 'woocommerce/woocommerce.php' );
}

/** A website with an administrator, an author and a shop manager, looked at once. */
function strong_site() {
	watched_site();
	$GLOBALS['wpdb']        = new Strong_Db();
	$GLOBALS['wpdb']->roles = array( 'administrator' => strong_role( 'manage_options' ), 'author' => strong_role( 'read', 'edit_posts' ), 'shop_manager' => strong_role( 'read', 'edit_users' ) );
	strong_shop( true );
	daily();
	person( 5, 'writer', array( 'author' ) );
	person( 6, 'seller', array( 'shop_manager' ) );
	daily();
	news();
}

/** The points about administrators: id => title, and the details. */
function strong_points() {
	$all = GuardNgin_Check_Security::admins();
	return array( array_column( $all, 'title', 'id' ), implode( ' ', array_column( $all, 'detail' ) ) );
}

group( 'strong: what is written for an account', static function () {
	GuardNgin_Quiet::load( 'strong' );
	strong_shop( true );
	$of    = static function ( $rights, $roles = array() ) {
		return GuardNgin_Strong::of( $rights, GuardNgin_Strong::of_roles( $roles ) );
	};
	$boss  = array( 'boss' => strong_role( 'manage_options', 'install_plugins', 'edit_posts' ) );
	$cases = array(
		'a subscriber'                     => array( array(), $of( array( 'subscriber' => true ), $boss ) ),
		'one right, written to the account' => array( array( 'edit_users' ), $of( array( 'subscriber' => true, 'edit_users' => true ) ) ),
		'the same, and it is off'          => array( array(), $of( array( 'subscriber' => true, 'edit_users' => false ) ) ),
		'the role gives them'              => array( array( 'manage_options', 'install_plugins' ), $of( array( 'boss' => true ), $boss ) ),
		'the role is off'                  => array( array(), $of( array( 'boss' => false ), $boss ) ),
		'the account says no to one'       => array( array( 'install_plugins' ), $of( array( 'boss' => true, 'manage_options' => false ), $boss ) ),
		'nothing is saved'                 => array( array(), $of( '' ) ),
		'a shop manager, customers only'   => array( array(), $of( array( 'shop_manager' => true ), array( 'shop_manager' => strong_role( 'edit_users' ) ) ) ),
		'a shop manager with more'         => array( array( 'manage_options' ), $of( array( 'shop_manager' => true ), array( 'shop_manager' => strong_role( 'edit_users', 'manage_options' ) ) ) ),
	);
	foreach ( $cases as $name => $c ) {
		same( "strong: $name", $c[0], $c[1] );
	}
	same( 'strong: the roles that have some, without the administrator', array( 'boss' => 'manage_options, install_plugins' ), GuardNgin_Strong::of_roles( $boss + array( 'administrator' => strong_role( 'manage_options' ), 'author' => strong_role( 'edit_posts' ) ) ) );
	same( 'strong: the option is broken', array(), GuardNgin_Strong::of_roles( false ) );
	$GLOBALS['stub_multisite'] = array( 1 );
	same( 'strong: in a network only two of them do something', array( 'manage_options' ), $of( array( 'edit_plugins' => true, 'manage_options' => true ) ) );
	$GLOBALS['stub_multisite'] = false;
} );

group( 'strong: a shop manager without WooCommerce', static function () {
	strong_site();
	same( 'shop: with WooCommerce a shop manager is no administrator', array( 'security-admins' => 'All administrators are known: 1' ), strong_points()[0] );
	strong_shop( false );
	list( $titles, $text ) = strong_points();
	same( 'shop: without it nothing keeps them away from other accounts', array( 'security-admins' => 'Unknown administrators: 1' ), $titles );
	same( 'shop: and the point says why', 1, preg_match( '~seller \(.*its role shop_manager can do what an administrator can: edit_users\. WooCommerce is off, and only WooCommerce keeps a shop manager away from the accounts of administrators~', $text ) );
	$i = daily();
	same( 'shop: the role is the news', array( array( 'watch-plugin-off todo', 'watch-role todo' ), 1 ), array( news(), preg_match( '~shop_manager~', $i['detail'] ) ) );
	strong_shop( true );
	same( 'shop: WooCommerce is back', array( 'security-admins' => 'All administrators are known: 1' ), strong_points()[0] );
} );

group( 'strong: an account with rights that somebody wrote into the database', static function () {
	strong_site();
	same( 'strong: nobody is new', array( array( 'security-admins' => 'All administrators are known: 1' ), '' ), strong_points() );
	$GLOBALS['people'][7]      = clone $GLOBALS['people'][5];
	$GLOBALS['people'][7]->ID  = 7;
	$GLOBALS['people'][7]->own = array( 'manage_options' => true, 'edit_users' => true );

	$GLOBALS['people'][7]->user_login = 'buyer';
	$GLOBALS['people'][7]->roles      = array( 'subscriber' );
	list( $titles, $text )            = strong_points();
	same( 'strong: it is an unknown administrator, and it is not hidden', array( 'security-admins' => 'Unknown administrators: 1' ), $titles );
	same( 'strong: with the reason, and the way out', array( true, true, true ), array( false !== strpos( $text, 'buyer (account from 2020-01-01; no administrator by name, but rights written to the account itself: manage_options, edit_users)' ), false !== strpos( $text, 'give it the role Subscriber under Users' ), false === strpos( $text, 'writer' ) ) );
	same( 'strong: it was not made in WordPress', 'ask', daily()['status'] );
	same( 'strong: and it is in History', array( 'watch-admin-new urgent' ), news() );
	same( 'strong: a person can say "I know this person"', array( 'buyer' ), GuardNgin_Fixes::strangers() );
	login_as( 1 );
	$r = GuardNgin_Fixes::know( 'buyer' );
	login_as( 0 );
	same( 'strong: the button works', array( true, 'Saved. buyer is a known administrator now. Undo is in History.' ), array( $r['ok'], $r['message'] ) );
	same( 'strong: then it is known', array( 'security-admins' => 'All administrators are known: 2' ), strong_points()[0] );
	$GLOBALS['people'][7]->hidden = true;
	same( 'strong: a hack hides it in the list of users', true, isset( strong_points()[0]['security-hidden-admin'] ) );
	$GLOBALS['wpdb']->down = true;
	same( 'strong: the database does not answer, that is no news', null, GuardNgin_Watch::look()['admins'] );
	$GLOBALS['wpdb']->down = false;
} );

group( 'strong: a role that got more rights', static function () {
	strong_site();
	$GLOBALS['wpdb']->roles['author'] = strong_role( 'read', 'edit_posts', 'install_plugins' );
	$i = daily();
	same( 'strong: the role is the news, not everybody who has it', array( 'ask', array( 'watch-role todo' ), 1 ), array( $i['status'], news(), preg_match( '~A role can now do what an administrator can: author \(~', $i['detail'] ) ) );
	list( $titles, $text ) = strong_points();
	same( 'strong: the accounts with it have to be confirmed', array( array( 'security-admins' => 'Unknown administrators: 1' ), true ), array( $titles, false !== strpos( $text, 'its role author can do what an administrator can: install_plugins' ) ) );
	same( 'strong: the next day nothing is new', array( array(), 1 ), array( daily() ? news() : null, GuardNgin_Watch::closable() ) );
	// Somebody puts another account into that role, past WordPress. That is the account.
	person( 8, 'second', array( 'author' ) );
	daily();
	same( 'strong: an account that came into such a role', array( 'watch-admin-new urgent' ), news() );

	strong_site();
	$old = $GLOBALS['wpdb']->roles;
	$GLOBALS['wpdb']->roles['author'] = strong_role( 'read', 'edit_posts', 'install_plugins' );
	do_action( 'update_option_wp_user_roles', $old, $GLOBALS['wpdb']->roles );
	same( 'strong: in WordPress, by nobody that is known', array( 'watch-role todo' ), news() );
	same( 'strong: the comparison knows it', array( 'ok', array() ), array( daily()['status'], news() ) );
	$old = $GLOBALS['wpdb']->roles;
	$GLOBALS['wpdb']->roles['author'] = strong_role( 'read', 'edit_posts' );
	do_action( 'update_option_wp_user_roles', $old, $GLOBALS['wpdb']->roles );
	same( 'strong: fewer rights are no news', array( array(), 'ok', array() ), array( news(), daily()['status'], news() ) );
} );

group( 'strong: a website that was watched before', static function () {
	strong_site();
	$GLOBALS['people'][5]->own = array( 'manage_options' => true );
	edit_picture( static function ( &$all ) {
		unset( $all['parts']['roles'], $all['looks']['roles'], $all['seen']['roles'] );
	} );
	same( 'strong: the new rule is no change of the website', array( 'ok', array(), false ), array( daily()['status'], news(), GuardNgin_Watch::is_first() ) );
	same( 'strong: the account has to be confirmed all the same', 'Unknown administrators: 1', strong_points()[0]['security-admins'] );
	$GLOBALS['people'][6]->own = array( 'edit_plugins' => true );
	same( 'strong: from then on it is compared', array( 'ask', array( 'watch-admin-new urgent' ) ), array( daily()['status'], news() ) );
} );

/** An account of WordPress that can lose a right. */
class Strong_User {
	public $ID    = 7;
	public $user_login = 'buyer';
	public $user_email = 'buyer@example.com';
	public $user_pass  = 'x';
	public $roles = array( 'subscriber' );
	public $caps  = array();
	public function remove_cap( $right ) {
		$GLOBALS['gone'][] = $right;
	}
}

group( 'strong: a role that only reads takes the rights along', static function () {
	strong_site();
	$user       = new Strong_User();
	$user->caps = array( 'subscriber' => true, 'manage_options' => true, 'edit_users' => true, 'edit_plugins' => false, 'read_maps' => true );
	$set        = static function ( $role, $admin = true, $caps = array( 'promote_users' ), $me = 1 ) use ( $user ) {
		$GLOBALS['gone']       = array();
		$GLOBALS['people'][7]  = $user;
		$GLOBALS['stub_admin'] = $admin;
		$GLOBALS['stub_user']  = array( 'id' => $me, 'caps' => $caps );
		do_action( 'set_user_role', 7, $role, array( 'author' ) );
		$GLOBALS['stub_admin'] = false;
		login_as( 0 );
		return $GLOBALS['gone'];
	};
	same( 'strong: Subscriber takes the two away, nothing else', array( 'manage_options', 'edit_users' ), $set( 'subscriber' ) );
	same( 'strong: and it is in History', array( 'watch-rights-gone info' ), news() );
	same( 'strong: another role can need them', array(), $set( 'author' ) );
	same( 'strong: not when a plugin does it for a visitor', array(), $set( 'subscriber', false ) );
	same( 'strong: not by somebody who may not change roles', array(), $set( 'subscriber', true, array( 'edit_posts' ) ) );
	$user->caps = array( 'subscriber' => true );
	same( 'strong: nothing to take away', array( array(), array() ), array( $set( 'subscriber' ), news() ) );
	unset( $GLOBALS['people'][7] );
} );
