<?php
/**
 * lane 155. Who can do what an administrator can, whatever the account or its role is called.
 *
 * WordPress asks for single rights, never for the word "administrator". A right comes from the role (option wp_user_roles), or it is
 * written to the account itself. Both are the quiet way back in after a break-in: the account stays an author or a subscriber in the
 * list of users. Read straight from the database, because a hack can change what WordPress answers.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Strong
 */
class GuardNgin_Strong {

	/** With one of these a person can get all the others: change every setting, another account, or the code. */
	const STRONG = array( 'manage_options', 'edit_users', 'promote_users', 'install_plugins', 'edit_plugins', 'install_themes', 'edit_themes' );

	/** In a network the other ones are only for its own administrators, whatever a role says. */
	const IN_NETWORK = array( 'manage_options', 'promote_users' );

	/** What a role has from WooCommerce, which allows it only for customers. Without WooCommerce nobody does that, see is_shop(). */
	const FINE = array( 'shop_manager' => array( 'edit_users' ) );

	/** Roles that only read. Who gets one of them in wp-admin keeps no right of an administrator. */
	const READERS = array( 'subscriber', 'customer', '' );

	/** More accounts than this are not listed: then a role that everybody has is the reason, and the watch names it. */
	const MOST = 500;

	/**
	 * Where the rights of the accounts of the last others() come from: user number => own (written to the account), roles.
	 *
	 * @var array
	 */
	private static $from = array();

	/**
	 * The option with the roles.
	 *
	 * @return string
	 */
	public static function option() {
		return $GLOBALS['wpdb']->get_blog_prefix() . 'user_roles';
	}

	/**
	 * The strong rights of each role that has some. Not of "administrator": that one has them by its name.
	 *
	 * @param mixed $all Value of the option.
	 * @return array Role => rights, as one text.
	 */
	public static function of_roles( $all ) {
		$out = array();
		foreach ( is_array( $all ) ? $all : array() as $role => $is ) {
			$can = self::pick( isset( $is['capabilities'] ) && is_array( $is['capabilities'] ) ? $is['capabilities'] : array() );
			$can = array_diff( $can, isset( self::FINE[ $role ] ) && self::is_shop() ? self::FINE[ $role ] : array() );
			if ( $can && 'administrator' !== $role ) {
				$out[ (string) $role ] = implode( ', ', $can );
			}
		}
		return $out;
	}

	/**
	 * Is WooCommerce active? It limits a shop manager to the accounts of customers. Switched off, its role stays, with all its rights.
	 *
	 * @return bool
	 */
	private static function is_shop() {
		// While it is being switched on, it makes its roles before it is in the list.
		return class_exists( 'WooCommerce', false ) || in_array( 'woocommerce/woocommerce.php', (array) get_option( 'active_plugins', array() ), true ) || ( is_multisite() && array_key_exists( 'woocommerce/woocommerce.php', (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	/**
	 * The same, past WordPress.
	 *
	 * @return array|null Null = the database did not answer.
	 */
	public static function roles() {
		global $wpdb;
		$text = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::option() ) );
		if ( $wpdb->last_error ) {
			return null;
		}
		return self::of_roles( is_string( $text ) ? @unserialize( $text, array( 'allowed_classes' => false ) ) : array() ); // phpcs:ignore
	}

	/**
	 * Strong rights of this account, from its roles and written to itself. What is written to it counts last, also "no".
	 *
	 * @param mixed      $rights What is saved for the account: role or right => on.
	 * @param array|null $roles  See of_roles(), null = as WordPress has them now.
	 * @return array Rights.
	 */
	public static function of( $rights, $roles = null ) {
		if ( ! is_array( $rights ) ) {
			return array();
		}
		$roles = null === $roles ? self::of_roles( get_option( self::option() ) ) : $roles;
		$can   = array();
		foreach ( array_keys( array_filter( $rights ) ) as $name ) {
			$can = array_merge( $can, isset( $roles[ $name ] ) ? explode( ', ', $roles[ $name ] ) : array() );
		}
		$no = array_keys( array_diff_key( $rights, array_filter( $rights ) ) );
		return array_values( array_unique( array_merge( array_diff( $can, $no ), self::pick( $rights ) ) ) );
	}

	/**
	 * Accounts that are no administrator by name and can do the same, past WordPress.
	 *
	 * @return array|null Rows of the users table with "can" = the rights in words. Null = the database did not answer.
	 */
	public static function others() {
		global $wpdb;
		$roles = self::roles();
		if ( null === $roles ) {
			return null;
		}
		$like = array();
		foreach ( array_merge( array_keys( $roles ), self::names() ) as $name ) {
			$like[] = '%' . $wpdb->esc_like( '"' . $name . '"' ) . '%';
		}
		$args = array_merge( array( $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"administrator"' ) . '%' ), $like, array( self::MOST ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.ID, u.user_login, u.display_name, u.user_registered, u.user_email, u.user_pass, m.meta_value AS rights FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = %s AND m.meta_value NOT LIKE %s AND ( " . implode( ' OR ', array_fill( 0, count( $like ), 'm.meta_value LIKE %s' ) ) . ' ) ORDER BY u.ID LIMIT %d', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		$out        = array();
		self::$from = array();
		foreach ( $rows as $u ) {
			$rights = isset( $u->rights ) ? @unserialize( $u->rights, array( 'allowed_classes' => false ) ) : false; // phpcs:ignore
			$can    = self::of( $rights, $roles );
			if ( ! $can ) {
				continue;
			}
			$own = self::pick( $rights );
			$by  = array_values( array_intersect( array_keys( $roles ), array_map( 'strval', array_keys( array_filter( $rights ) ) ) ) );

			self::$from[ (int) $u->ID ] = array( 'own' => (bool) $own, 'roles' => $by );

			$u->can = $own ? 'rights written to the account itself: ' . implode( ', ', $own ) : 'its role ' . implode( ' and ', $by ) . ' can do what an administrator can: ' . implode( ', ', $can ) . ( array_intersect( $by, array_keys( self::FINE ) ) && ! self::is_shop() ? '. WooCommerce is off, and only WooCommerce keeps a shop manager away from the accounts of administrators' : '' );
			$out[]  = $u;
		}
		return $out;
	}

	/**
	 * Does this account of the last others() count only because its role got these rights? Then the role is the news, not the account.
	 *
	 * @param int   $id    User number.
	 * @param array $roles Roles with strong rights as they were, see of_roles().
	 * @return bool
	 */
	public static function by_role( $id, $roles ) {
		return isset( self::$from[ $id ] ) && ! self::$from[ $id ]['own'] && ! array_intersect( self::$from[ $id ]['roles'], array_keys( $roles ) );
	}

	/**
	 * Is this account one of the last others()?
	 *
	 * @param int $id User number.
	 * @return bool
	 */
	public static function is_other( $id ) {
		return isset( self::$from[ $id ] );
	}

	/**
	 * Somebody gave an account a role that only reads. WordPress changes the role and leaves the rights that are written to the account
	 * itself, so it would stay an administrator that nobody sees. Only for a person in wp-admin, or the account has another use.
	 *
	 * @param int    $user User number.
	 * @param string $role New role.
	 * @return array Rights that were taken away.
	 */
	public static function role_set( $user, $role ) {
		if ( ! in_array( (string) $role, self::READERS, true ) || ! is_admin() || ! current_user_can( 'promote_users' ) || ( function_exists( 'get_current_user_id' ) && get_current_user_id() === (int) $user ) ) {
			return array();
		}
		$u   = get_userdata( $user );
		$own = $u && isset( $u->caps ) ? self::pick( (array) $u->caps, true ) : array();
		foreach ( $own as $right ) {
			$u->remove_cap( $right );
		}
		return $own;
	}

	/**
	 * Strong rights in this list that are on.
	 *
	 * @param array $rights Right => on.
	 * @param bool  $all    Also the ones that do nothing in a network.
	 * @return array
	 */
	private static function pick( $rights, $all = false ) {
		return array_values( array_intersect( $all ? self::STRONG : self::names(), array_map( 'strval', array_keys( array_filter( $rights ) ) ) ) );
	}

	/**
	 * The rights that count on this website.
	 *
	 * @return array
	 */
	private static function names() {
		return is_multisite() ? self::IN_NETWORK : self::STRONG;
	}
}
