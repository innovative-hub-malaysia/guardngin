<?php
/**
 * Tab: history.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

$guardngin_rounds = array_reverse( GuardNgin_Runner::history() );
$guardngin_log    = array_reverse( array_filter( GuardNgin_Fixes::log(), static function ( $l ) {
	return empty( $l['again'] );
} ) );
$guardngin_fixes  = GuardNgin_Fixes::all();
$guardngin_news   = GuardNgin_Events::all( 0, 100 );
$guardngin_mail   = array_slice( array_reverse( GuardNgin_Maillog::all() ), 0, 50 );
?>
<h2>What happened</h2>
<?php if ( ! $guardngin_news ) : ?>
	<p>Nothing yet.</p>
<?php else : ?>
	<ul class="gn-log">
		<?php foreach ( $guardngin_news as $guardngin_e ) : ?>
			<li><?php echo esc_html( wp_date( 'Y-m-d H:i', $guardngin_e['time'] ) ); ?> <b><?php echo esc_html( GuardNgin_Events::words( $guardngin_e ) ); ?></b> <?php echo esc_html( $guardngin_e['title'] . ( '' === GuardNgin_Events::more( $guardngin_e ) ? '' : ': ' . GuardNgin_Events::more( $guardngin_e ) ) . ( $guardngin_e['user'] ? ' (by ' . $guardngin_e['user'] . ')' : '' ) ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<h2>Checks</h2>
<?php if ( ! $guardngin_rounds ) : ?>
	<p>No complete check yet.</p>
<?php endif; ?>
<?php foreach ( $guardngin_rounds as $guardngin_r ) : ?>
	<details class="gn-card">
		<summary><span class="gn-name"><?php echo esc_html( wp_date( 'Y-m-d H:i', $guardngin_r['time'] ) ); ?></span>
			<span class="gn-note"><?php echo esc_html( count( $guardngin_r['problems'] ) . ' to look at, ' . count( $guardngin_r['new'] ) . ' new, ' . count( $guardngin_r['solved'] ) . ' solved' ); ?></span></summary>
		<ul>
			<?php foreach ( $guardngin_r['problems'] as $guardngin_id => $guardngin_title ) : ?>
				<li><?php echo esc_html( ( in_array( $guardngin_id, $guardngin_r['new'], true ) ? 'New: ' : '' ) . $guardngin_title ); ?></li>
			<?php endforeach; ?>
			<?php foreach ( $guardngin_r['solved'] as $guardngin_title ) : ?>
				<li><?php echo esc_html( 'Solved: ' . $guardngin_title ); ?></li>
			<?php endforeach; ?>
		</ul>
	</details>
<?php endforeach; ?>

<h2>Fixes</h2>
<?php if ( ! $guardngin_log ) : ?>
	<p>Nothing was fixed yet.</p>
<?php else : ?>
	<ul class="gn-log">
		<?php foreach ( $guardngin_log as $guardngin_l ) : ?>
			<li><b><?php echo esc_html( isset( $guardngin_fixes[ $guardngin_l['fix'] ] ) ? $guardngin_fixes[ $guardngin_l['fix'] ]['title'] : $guardngin_l['fix'] ); ?></b>
				<?php echo esc_html( wp_date( 'Y-m-d H:i', $guardngin_l['time'] ) . ', ' . $guardngin_l['by'] . '. ' . ( $guardngin_l['ok'] || isset( $guardngin_l['open'] ) ? '' : 'Failed: ' ) . $guardngin_l['message'] ); ?>
				<?php if ( $guardngin_l['undone'] ) : ?>
					<em><?php echo esc_html( 'Undone ' . wp_date( 'Y-m-d H:i', $guardngin_l['undone'] ) ); ?></em>
				<?php elseif ( $guardngin_l['ok'] && ! empty( $guardngin_fixes[ $guardngin_l['fix'] ]['undo'] ) ) : ?>
					<button type="button" class="button button-small" data-do="undo" data-confirm="<?php echo esc_attr( GuardNgin_Fixes::question( $guardngin_l['fix'] ) ); ?>" data-key="<?php echo esc_attr( $guardngin_l['key'] ); ?>">Undo</button>
				<?php endif; ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<h2>Emails</h2>
<p class="description">The last 50. GuardNgin never keeps the text. The subject is kept only for form tests. Of the address only the first letter and the domain are shown.</p>
<ul class="gn-log">
	<?php foreach ( $guardngin_mail as $guardngin_l ) : ?>
		<li><?php echo esc_html( wp_date( 'Y-m-d H:i', $guardngin_l['time'] ) ); ?> <b><?php echo esc_html( $guardngin_l['result'] ); ?></b> <?php echo esc_html( $guardngin_l['to'] . ( '' === $guardngin_l['subject'] ? '' : ': ' . $guardngin_l['subject'] ) ); ?></li>
	<?php endforeach; ?>
</ul>
