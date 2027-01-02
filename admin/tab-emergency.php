<?php
/**
 * Tab: emergency. "I think this website was hacked", and the maintenance page.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

guardngin_load_checks();
$guardngin_since = GuardNgin_Suspect::since();
$guardngin_until = GuardNgin_Maintenance::until( GuardNgin_Lock::fresh( GuardNgin_Maintenance::SWITCH ) );
$guardngin_kept  = GuardNgin_Suspect::kept();
$guardngin_shop  = GuardNgin_Suspect::by_order() ? ' A customer of the shop can still get an account with an order.' : '';
$guardngin_press = static function ( $do, $word, $class, $data ) {
	return '<button type="button" class="gn-btn' . ( $class ? ' ' . $class : '' ) . '"' . GuardNgin_UI::data( array( 'do' => $do ) + $data ) . '>' . esc_html( $word ) . '</button>';
};
// phpcs:disable WordPress.Security.EscapeOutput -- escaped in $guardngin_press and in GuardNgin_UI.
?>
<div id="gn-news" class="gn-parts gn-sos">
<h1 class="screen-reader-text">Emergency</h1>
<section class="gn-part">
	<div class="gn-part-head"><h2>I think this website was hacked</h2></div>
	<div class="gn-card gn-box">
		<?php if ( GuardNgin_Suspect::unfinished() ) : ?>
			<p><b>The last click did not finish. Click again, nothing is done twice.</b></p>
		<?php endif; ?>
		<?php if ( $guardngin_since ) : ?>
			<p><b><?php echo esc_html( 'Registration and application passwords are off since ' . GuardNgin_UI::date( $guardngin_since ) . '.' ); ?></b><?php echo esc_html( $guardngin_shop ); ?></p>
			<ol>
				<li>First every administrator chooses a new password. Somebody who knows an old one can still log in. The hosting account and the database get new ones too.</li>
				<li><?php echo esc_html( 'Then press "' . GuardNgin_Board::CHECK . '" on the Dashboard.' ); ?> GuardNgin looks for changed files, scheduled jobs, and scripts in the database.</li>
				<li>Delete nothing yet, everything can show how it happened. Give the list below to the person who repairs the website. Files, scheduled jobs, and the keys of a shop for payments or deliveries are as before, so this person looks at them too.</li>
				<li>When the website is clean, open registration and application passwords again.</li>
			</ol>
			<div class="gn-btns">
				<?php
				echo $guardngin_press( 'suspect', 'Open both again', '', array( 'to' => 'open', 'ask' => 'Is the website clean?', 'text' => 'Registration and application passwords will be as before.', 'yes' => 'Open both again', 'care' => 1 ) );
				echo $guardngin_press( 'suspect', 'Log everybody out again', 'gn-plain', array( 'ask' => 'Log everybody out again?', 'text' => 'You have to log in again too.', 'yes' => 'Log everybody out', 'care' => 1 ) );
				?>
			</div>
		<?php else : ?>
			<p>One click does this at once:</p>
			<ul>
				<li>Everybody is logged out. You log in again with your password.</li>
				<li>Registration and application passwords are off. Apps and services that use one stop until you open them again.<?php echo esc_html( $guardngin_shop ); ?></li>
				<li><?php echo esc_html( 'GuardNgin writes down what it knows about the last ' . GuardNgin_Suspect::DAYS . ' days: files, administrators, plugins, scheduled jobs and scripts in the database.' ); ?></li>
			</ul>
			<p>Nothing is deleted. The website stays open for visitors.</p>
			<p><b>What it does not do:</b> somebody who knows the password of an administrator can log in again, so change the passwords right after it. Files, scheduled jobs, and the keys of a shop for payments or deliveries stay as they are.</p>
			<div class="gn-btns"><?php echo $guardngin_press( 'suspect', 'I think this website was hacked', 'gn-main', array( 'ask' => 'Log everybody out now?', 'text' => 'You have to log in again too, so have your password ready. Registration and application passwords will be off until you open them again. Nothing is deleted.', 'yes' => 'Log everybody out', 'care' => 1 ) ); ?></div>
		<?php endif; ?>
		<p class="gn-note"><?php echo esc_html( 'The list of the logins that ended (address and browser) is kept in the database for ' . GuardNgin_Suspect::KEEP . ' days, because it can show who was there.' ); ?></p>
	</div>
</section>
<section class="gn-part">
	<div class="gn-part-head"><h2>Maintenance page</h2></div>
	<div class="gn-card gn-box">
		<?php if ( $guardngin_until ) : ?>
			<p><b><?php echo esc_html( 'Visitors see the maintenance page until ' . GuardNgin_Maintenance::clock( $guardngin_until ) . '.' ); ?></b> Administrators see the website. It ends by itself.</p>
			<div class="gn-btns"><?php echo $guardngin_press( 'maintenance', 'Open the website now', 'gn-main', array( 'to' => '0' ) ); ?></div>
			<p class="gn-note">Another time, from now on:</p>
		<?php else : ?>
			<p>Visitors see a page with your logo that says when the website is back. Administrators see the website. Search engines come back later, and payments that are on their way still arrive. It ends by itself after the time that you choose.</p>
		<?php endif; ?>
		<div class="gn-btns">
			<?php
			foreach ( GuardNgin_Maintenance::HOURS as $guardngin_h ) {
				$guardngin_word = $guardngin_h . ( 1 === $guardngin_h ? ' hour' : ' hours' );
				echo $guardngin_press( 'maintenance', $guardngin_word, '', array( 'to' => (string) $guardngin_h, 'ask' => 'Close the website for visitors for ' . $guardngin_word . '?', 'text' => 'You can open it again at any time.', 'yes' => 'Close for ' . $guardngin_word, 'care' => 1 ) );
			}
			?>
		</div>
	</div>
</section>
<?php
$guardngin_lists = $guardngin_kept ? array( 'What changed' => $guardngin_kept ) : array();
if ( isset( $guardngin_kept['first'] ) ) {
	$guardngin_lists['The first list'] = $guardngin_kept['first'];
}
foreach ( $guardngin_lists as $guardngin_name => $guardngin_one ) :
	?>
<section class="gn-part">
	<div class="gn-part-head"><h2><?php echo esc_html( $guardngin_name ); ?></h2></div>
	<p class="gn-note"><?php echo esc_html( 'What GuardNgin knew on ' . GuardNgin_UI::date( $guardngin_one['time'] ) . ' about the ' . GuardNgin_Suspect::DAYS . ' days before. A list without lines does not prove that nothing happened there.' ); ?></p>
	<div class="gn-card gn-list">
		<?php
		foreach ( GuardNgin_Suspect::LISTS as $guardngin_id => $guardngin_title ) {
			$guardngin_rows = array();
			foreach ( isset( $guardngin_one['lists'][ $guardngin_id ] ) ? $guardngin_one['lists'][ $guardngin_id ] : array() as $guardngin_x ) {
				$guardngin_say    = array_pad( explode( '. ', $guardngin_x[1], 2 ), 2, '' ); // join 1.7.0: only the title is bold, a point can have many lines.
				$guardngin_rows[] = $guardngin_x[0] ? GuardNgin_UI::line( $guardngin_x[0], '', $guardngin_say[0], $guardngin_say[1] ) : '<div class="gn-row gn-line"><time></time><div class="gn-who"><b>' . esc_html( $guardngin_say[0] ) . '</b>' . ( '' === $guardngin_say[1] ? '' : '<span>' . esc_html( $guardngin_say[1] ) . '</span>' ) . '</div></div>';
			}
			$guardngin_n    = count( $guardngin_rows );
			$guardngin_head = GuardNgin_UI::who( null, $guardngin_title, $guardngin_n ? $guardngin_n . ( 1 === $guardngin_n ? ' line' : ' lines' ) : 'Nothing known' );
			echo $guardngin_rows ? GuardNgin_UI::fold( 'suspect-' . $guardngin_id . '-' . (int) $guardngin_one['time'], $guardngin_head, '<div class="gn-list gn-rest">' . implode( '', $guardngin_rows ) . '</div>' ) : '<div class="gn-row">' . $guardngin_head . '</div>';
		}
		?>
	</div>
</section>
<?php endforeach; ?>
</div>
<?php
// phpcs:enable
