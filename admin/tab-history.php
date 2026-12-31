<?php
/**
 * Tab: history.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

$guardngin_fixes = GuardNgin_Fixes::all();
$guardngin_plain = array( 'GuardNgin_Words', 'plain' );

// What happened. A point has the words of the dashboard first, and what the check said under it.
$guardngin_news = array();
foreach ( GuardNgin_Events::all( 0, 100 ) as $guardngin_e ) {
	$guardngin_title = $guardngin_e['title'];
	$guardngin_note  = GuardNgin_Events::more( $guardngin_e );
	if ( ! in_array( $guardngin_e['type'], array( 'fix', 'update' ), true ) ) {
		$guardngin_words = GuardNgin_Words::look( $guardngin_e['id'], $guardngin_title );
		if ( $guardngin_words['known'] ) {
			$guardngin_note  = $guardngin_title . ( '' === $guardngin_note ? '' : ': ' . $guardngin_note );
			$guardngin_title = $guardngin_words['text'];
		}
	}
	$guardngin_note   = call_user_func( $guardngin_plain, $guardngin_note );
	$guardngin_by     = $guardngin_e['user'] ? ( '' === $guardngin_note ? 'By ' : ( '.' === substr( $guardngin_note, -1 ) ? ' By ' : ', by ' ) ) . $guardngin_e['user'] : '';
	$guardngin_news[] = GuardNgin_UI::line( $guardngin_e['time'], GuardNgin_Events::words( $guardngin_e ), call_user_func( $guardngin_plain, $guardngin_title ), $guardngin_note . $guardngin_by );
}

// Fixes, with Undo.
$guardngin_done = array();
foreach ( array_reverse( GuardNgin_Fixes::log() ) as $guardngin_l ) {
	if ( ! empty( $guardngin_l['again'] ) ) {
		continue;
	}
	$guardngin_end = '';
	if ( $guardngin_l['undone'] ) {
		$guardngin_end = '<span class="gn-state">' . esc_html( 'Undone ' . GuardNgin_UI::date( $guardngin_l['undone'] ) ) . '</span>';
	} elseif ( $guardngin_l['ok'] && ! empty( $guardngin_fixes[ $guardngin_l['fix'] ]['undo'] ) ) {
		$guardngin_end = '<button type="button" class="gn-btn" data-do="undo" data-confirm="' . esc_attr( GuardNgin_Fixes::question( $guardngin_l['fix'] ) ) . '" data-key="' . esc_attr( $guardngin_l['key'] ) . '">Undo<span class="screen-reader-text">: ' . esc_html( $guardngin_fixes[ $guardngin_l['fix'] ]['title'] . ', ' . GuardNgin_UI::date( $guardngin_l['time'] ) ) . '</span></button>';
	}
	// Open: PHP was stopped in it, and its test comes. Nobody knows yet if it worked. Or a timer goes on with it.
	$guardngin_more   = GuardNgin_Fixes::unfinished( $guardngin_l );
	$guardngin_open   = isset( $guardngin_l['open'] ) || $guardngin_more;
	$guardngin_done[] = GuardNgin_UI::line( $guardngin_l['time'], $guardngin_l['ok'] || $guardngin_open ? '' : 'Failed', isset( $guardngin_fixes[ $guardngin_l['fix'] ] ) ? $guardngin_fixes[ $guardngin_l['fix'] ]['title'] : $guardngin_l['fix'], call_user_func( $guardngin_plain, $guardngin_more ? $guardngin_more : $guardngin_l['message'] ) . ' ' . ( 'automatic' === $guardngin_l['by'] ? 'GuardNgin ' . ( $guardngin_l['ok'] ? 'did' : ( $guardngin_open ? 'started' : 'tried' ) ) . ' this by itself.' : 'By ' . $guardngin_l['by'] . '.' ), $guardngin_end );
}

// Every round of checks.
$guardngin_rounds = array();
foreach ( array_reverse( GuardNgin_Runner::history() ) as $guardngin_r ) {
	$guardngin_list = '';
	foreach ( $guardngin_r['problems'] as $guardngin_id => $guardngin_title ) {
		$guardngin_list .= '<li>' . esc_html( GuardNgin_Words::look( $guardngin_id, $guardngin_title )['text'] ) . ( in_array( $guardngin_id, $guardngin_r['new'], true ) ? ' <span class="gn-new">New</span>' : '' ) . '</li>';
	}
	foreach ( $guardngin_r['solved'] as $guardngin_title ) {
		$guardngin_list .= '<li>' . esc_html( call_user_func( $guardngin_plain, $guardngin_title ) ) . ' <span class="gn-new">Solved</span></li>';
	}
	$guardngin_n        = count( $guardngin_r['problems'] );
	$guardngin_note     = ( $guardngin_n ? $guardngin_n . ( 1 === $guardngin_n ? ' point' : ' points' ) : 'Nothing found' ) . ( $guardngin_r['new'] ? ', ' . count( $guardngin_r['new'] ) . ' new' : '' ) . ( $guardngin_r['solved'] ? ', ' . count( $guardngin_r['solved'] ) . ' solved' : '' );
	// A round of a person that did not come to its end. In the short rounds of the night the rest waits for the weekly one.
	$guardngin_n    = empty( $guardngin_r['kind'] ) && ! empty( $guardngin_r['left'] ) ? count( $guardngin_r['left'] ) : 0;
	$guardngin_note .= $guardngin_n ? ', ' . $guardngin_n . ( 1 === $guardngin_n ? ' check' : ' checks' ) . ' did not finish' : '';
	$guardngin_head     = GuardNgin_UI::who( null, GuardNgin_UI::date( $guardngin_r['time'] ), $guardngin_note );
	$guardngin_rounds[] = $guardngin_list ? GuardNgin_UI::fold( 'round-' . $guardngin_r['time'], $guardngin_head, '<div class="gn-in"><ul class="gn-lines">' . $guardngin_list . '</ul></div>' ) : '<div class="gn-row">' . $guardngin_head . '</div>';
}

// Emails.
$guardngin_mail = array();
foreach ( array_slice( array_reverse( GuardNgin_Maillog::all() ), 0, 50 ) as $guardngin_l ) {
	$guardngin_mail[] = GuardNgin_UI::line( $guardngin_l['time'], '', ucfirst( $guardngin_l['result'] ), $guardngin_l['to'] . ( '' === $guardngin_l['subject'] ? '' : ': ' . $guardngin_l['subject'] ) );
}

echo '<h1 class="screen-reader-text">History</h1>';
foreach ( array(
	array( 'What happened', '', $guardngin_news, 'Nothing yet.', 'news' ),
	array( 'Fixes', '', $guardngin_done, 'Nothing was fixed yet.', 'fixes' ),
	array( 'Checks', '', $guardngin_rounds, 'No complete check yet.', 'rounds' ),
	array( 'Sent emails', 'The last 50. GuardNgin never keeps the text. The subject is kept only for form tests. Of the address only the first letter and the domain are shown.', $guardngin_mail, 'No email yet.', 'mail' ),
) as $guardngin_x ) :
	?>
	<section class="gn-part">
		<div class="gn-part-head"><h2><?php echo esc_html( $guardngin_x[0] ); ?></h2></div>
		<?php if ( $guardngin_x[1] ) : ?>
			<p class="gn-note"><?php echo esc_html( $guardngin_x[1] ); ?></p>
		<?php endif; ?>
		<?php if ( $guardngin_x[2] ) : ?>
			<div class="gn-card gn-list"><?php echo GuardNgin_UI::rows( $guardngin_x[2], $guardngin_x[4] ); // phpcs:ignore WordPress.Security.EscapeOutput -- every line is escaped where it is made. ?></div>
		<?php else : ?>
			<div class="gn-card gn-empty"><p><?php echo esc_html( $guardngin_x[3] ); ?></p></div>
		<?php endif; ?>
	</section>
	<?php
endforeach;
