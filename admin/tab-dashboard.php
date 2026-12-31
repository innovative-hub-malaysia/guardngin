<?php
/**
 * Tab: dashboard.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="gn-top">
	<div id="gn-summary"><?php echo wp_kses_post( GuardNgin_Admin::summary() ); ?></div>
	<button type="button" class="button button-primary button-hero" id="gn-all">Check now</button>
</div>
<div id="gn-progress" hidden><progress max="100" value="0"></progress> <span></span></div>
<div id="gn-tips"><?php echo GuardNgin_Admin::tips(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in tips(). ?></div>
<div id="gn-cards">
<?php
echo GuardNgin_Admin::cards(); // phpcs:ignore WordPress.Security.EscapeOutput -- every part is escaped in card().
?>
</div>
<p class="description"><?php echo esc_html( GuardNgin_Schedule::words() ); ?></p>
