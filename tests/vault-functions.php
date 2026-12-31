<?php
/**
 * The functions of Form Vault, for the tests. $GLOBALS['fv'] is what they say. With $GLOBALS['fv_old']: only those of
 * version 2.0.0. $GLOBALS['fv_version']: another one than the newest.
 *
 * @package GuardNgin
 */

// With $GLOBALS['fv_new']: it was switched on in this same request, so the rest of it is not loaded.
if ( empty( $GLOBALS['fv_new'] ) ) {
	class DFV_Plugin {}
}
if ( ! defined( 'DFV_VERSION' ) ) {
	define( 'DFV_VERSION', isset( $GLOBALS['fv_version'] ) ? $GLOBALS['fv_version'] : ( empty( $GLOBALS['fv_old'] ) ? '2.2.0' : '2.0.0' ) );
}
/** Since version 2.2 it names the old plugins that have enquiries. */
function fv_named( $i ) {
	return $i + ( version_compare( DFV_VERSION, '2.2.0', '<' ) ? array() : array( 'plugins' => $i['found'] ? array( 'Divi Contact Form DB' ) : array() ) );
}
function form_vault_status() {
	return $GLOBALS['fv']['status'];
}
function form_vault_has_test( $form, $since ) {
	$GLOBALS['fv']['asked'] = array( (string) $form, $since );
	return $GLOBALS['fv']['test'];
}
if ( empty( $GLOBALS['fv_old'] ) ) {
	function form_vault_mark_unsent( array $times, $id = 0 ) {
		$GLOBALS['fv']['marked'][] = $id ? $id : $times;
		if ( $GLOBALS['fv']['writes'] ) {
			foreach ( $id ? array( $id ) : $times as $t ) {
				$GLOBALS['wpdb']->run( "UPDATE wp_dfv_submissions SET fields = '{\"_mail\":\"failed\",' || SUBSTR( fields, 2 ) WHERE " . ( $id ? 'id' : 'submitted_at' ) . ' = ?', array( $id ? $id : gmdate( 'Y-m-d H:i:s', $t ) ) );
			}
		}
		return count( $times );
	}
	function form_vault_mark_sent( array $times, $id = 0 ) {
		$GLOBALS['fv']['sent'][] = $id ? $id : $times;
		if ( $GLOBALS['fv']['writes'] ) {
			foreach ( $id ? array( $id ) : $times as $t ) {
				$GLOBALS['wpdb']->run( "UPDATE wp_dfv_submissions SET fields = '{\"_mail\":\"sent\",' || SUBSTR( fields, 2 ) WHERE " . ( $id ? 'id' : 'submitted_at' ) . ' = ?', array( $id ? $id : gmdate( 'Y-m-d H:i:s', $t ) ) );
			}
		}
	}
	function form_vault_mark_checked( int $from, int $to ) {
		$GLOBALS['fv']['checked'][] = array( $from, $to );
	}
	function form_vault_import_status() {
		return fv_named( $GLOBALS['fv']['import'] );
	}
	function form_vault_import_step() {
		$i = &$GLOBALS['fv']['import'];
		if ( ! empty( $GLOBALS['fv']['busy'] ) ) {
			return fv_named( $i ) + array( 'ok' => false );
		}
		$i['moved']    = min( $i['found'] - $i['will_fail'], $i['moved'] + 200 );
		$i['running']  = $i['moved'] < $i['found'] - $i['will_fail'];
		$i['done']     = ! $i['running'];
		$i['left']     = $i['done'] ? $i['will_fail'] : 0;
		$i['complete'] = $i['done'] && ! $i['left'];
		$GLOBALS['fv']['slow'] && GuardNgin_Job::clock( 0 ); // No time left after one piece.
		return fv_named( $i ) + array( 'ok' => true );
	}
}
