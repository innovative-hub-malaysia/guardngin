<?php
/**
 * Tab: settings.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

$guardngin_s     = GuardNgin_Settings::get();
$guardngin_fixed = defined( 'GUARDNGIN_TEST_EMAIL' ) && is_email( GUARDNGIN_TEST_EMAIL );
if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message only.
	echo '<div class="notice notice-success inline"><p>Saved.</p></div>';
}
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="guardngin_save">
	<?php wp_nonce_field( GuardNgin_Admin::NONCE ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="gn-schedule">Check by itself</label></th>
			<td><select name="schedule" id="gn-schedule">
				<?php foreach ( array( 'monthly' => 'Every month', 'weekly' => 'Every week', 'off' => 'Never' ) as $guardngin_k => $guardngin_v ) : ?>
					<option value="<?php echo esc_attr( $guardngin_k ); ?>" <?php selected( $guardngin_s['schedule'], $guardngin_k ); ?>><?php echo esc_html( $guardngin_v ); ?></option>
				<?php endforeach; ?>
			</select></td>
		</tr>
		<tr>
			<th scope="row"><label for="gn-alert">Send alerts to</label></th>
			<td><input type="email" class="regular-text" name="alert_email" id="gn-alert" value="<?php echo esc_attr( $guardngin_s['alert_email'] ); ?>">
			<p class="description">One email when the automatic check finds something new or fixed a setting. Empty = no emails.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="gn-test">Send form tests to</label></th>
			<td><input type="email" class="regular-text" name="test_email" id="gn-test" value="<?php echo esc_attr( $guardngin_s['test_email'] ); ?>" <?php echo $guardngin_fixed ? 'readonly' : ''; ?>>
			<p class="description"><?php echo $guardngin_fixed ? 'Set in wp-config.php.' : 'When a form has a field that is IHTEST or starts with that word, its email comes here and not to the client. Empty = that email is not sent at all. Contact Form 7 only.'; ?></p>
			<label><input type="checkbox" name="form_test" value="1" <?php checked( $guardngin_s['form_test'] ); ?>> Test the forms of Contact Form 7 once a month</label>
			<p class="description">Only the email is redirected. A form with an add-on waits for a click on "Send test". After that worked, it has its own switch on the dashboard. A form that saves entries or sends them to another system is never tested by itself.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="gn-phone">Values for the form test</label></th>
			<td><label for="gn-phone">Phone</label> <input type="text" name="test_phone" id="gn-phone" value="<?php echo esc_attr( $guardngin_s['test_phone'] ); ?>">
			<label for="gn-country">Country</label> <input type="text" name="test_country" id="gn-country" value="<?php echo esc_attr( $guardngin_s['test_country'] ); ?>">
			<p class="description">Fill these in when a form refuses the test.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="gn-admins">Known administrators</label></th>
			<td><textarea name="approved_admins" id="gn-admins" rows="4" class="regular-text"><?php echo esc_textarea( implode( "\n", $guardngin_s['approved_admins'] ) ); ?></textarea>
			<p class="description">User names, one per line. Anybody else with this role gives an alert.</p></td>
		</tr>
		<tr>
			<th scope="row">Fix by itself</th>
			<td><fieldset>
				<?php foreach ( GuardNgin_Fixes::all() as $guardngin_k => $guardngin_v ) : ?>
					<?php if ( $guardngin_v['auto'] ) : ?>
						<label><input type="checkbox" name="auto_fix[]" value="<?php echo esc_attr( $guardngin_k ); ?>" <?php checked( ! empty( $guardngin_s['auto_fix'][ $guardngin_k ] ) ); ?>> <?php echo esc_html( $guardngin_v['title'] ); ?></label><br>
					<?php endif; ?>
				<?php endforeach; ?>
				<p class="description">Everything else waits for a person. Every fix is written down in History.</p>
			</fieldset></td>
		</tr>
		<tr>
			<th scope="row">New pictures</th>
			<td><label><input type="checkbox" name="webp" value="1" <?php checked( $guardngin_s['webp'] ); ?>> Make a WebP copy of every new JPG and PNG</label>
			<p class="description">A few minutes after the upload. The picture itself does not change. Quiet while another picture plugin is active.</p>
			<label><input type="checkbox" name="shrink" value="1" <?php checked( $guardngin_s['shrink'] ); ?>> Also make the uploaded JPG itself smaller</label>
			<p class="description"><strong>This cannot be undone.</strong> The uploaded file is replaced by a version with quality 82 and the same number of pixels. No copy of the old file stays on the server.</p></td>
		</tr>
		<tr>
			<th scope="row">Updates of GuardNgin</th>
			<td><label><input type="checkbox" name="auto_update" value="1" <?php checked( $guardngin_s['auto_update'] ); ?>> Install new versions by itself</label>
			<p class="description"><?php echo '' === GuardNgin_Updates::PUBLIC_KEY ? 'Off in this copy: it has no key to check new versions. Update it by hand.' : 'Only a version with the right signature is installed, also after a click. To look for a new version now: <a href="' . esc_url( network_admin_url( 'plugins.php' ) ) . '">Plugins</a>, then "Check for updates" in the line of GuardNgin.'; ?></p></td>
		</tr>
	</table>
	<?php submit_button( 'Save' ); ?>
</form>
