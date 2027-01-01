<?php
/**
 * Tab: dashboard, with its places in a menu at the side.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

$guardngin_place = isset( $_GET['place'] ) && is_string( $_GET['place'] ) ? sanitize_key( $_GET['place'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only what is shown.
?>
<div id="gn-board">
<?php
echo GuardNgin_Board::board( $guardngin_place ); // phpcs:ignore WordPress.Security.EscapeOutput -- every part is escaped in GuardNgin_Board.
?>
</div>
<?php
if ( ! isset( GuardNgin_Board::PLACES[ $guardngin_place ] ) || 'overview' === $guardngin_place ) {
	echo GuardNgin_Portal::box(); // phpcs:ignore WordPress.Security.EscapeOutput -- lane connect, escaped in box().
}
