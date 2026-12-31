<?php
/**
 * Tab: dashboard.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;
?>
<div id="gn-board" class="gn-parts">
<?php
echo GuardNgin_Board::board(); // phpcs:ignore WordPress.Security.EscapeOutput -- every part is escaped in GuardNgin_Board.
?>
</div>
<?php echo GuardNgin_Portal::box(); // phpcs:ignore WordPress.Security.EscapeOutput -- lane connect, escaped in box(). ?>
<p class="gn-note"><?php echo esc_html( GuardNgin_Schedule::words() ); ?></p>
