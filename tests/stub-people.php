<?php
/**
 * The accounts of a website, for the tests of the watch, of the connection and of the saved pages after a plugin has gone. One for all of them:
 * PHP knows a function only once, so the first part would decide for the others.
 *
 * $GLOBALS['people'] = the accounts, number => account. $GLOBALS['zoom_admins'] = only administrators, number => what WP Rocket keeps for
 * them. As long as it is set, it is the one that counts.
 *
 * @package GuardNgin
 */

isset( $GLOBALS['people'] ) || $GLOBALS['people'] = array();

if ( ! function_exists( 'get_users' ) ) {
	function get_users() {
		if ( isset( $GLOBALS['zoom_admins'] ) ) {
			return array_keys( $GLOBALS['zoom_admins'] );
		}
		return array_values(
			array_filter(
				$GLOBALS['people'],
				static function ( $u ) {
					return in_array( 'administrator', $u->roles, true );
				}
			)
		);
	}
	function get_user_meta( $id ) {
		if ( isset( $GLOBALS['zoom_admins'] ) ) {
			return isset( $GLOBALS['zoom_admins'][ $id ] ) ? $GLOBALS['zoom_admins'][ $id ] : '';
		}
		return isset( $GLOBALS['people'][ $id ] ) ? array_fill_keys( $GLOBALS['people'][ $id ]->roles, true ) : '';
	}
	function update_user_meta( $id, $name, $value ) {
		if ( isset( $GLOBALS['zoom_admins'] ) ) {
			$GLOBALS['zoom_admins'][ $id ] = $value;
		}
		return true;
	}
}
