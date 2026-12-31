<?php
/**
 * Words that must not be in a public repository, or not on the page. The list itself must not be here either:
 *
 *   GUARDNGIN_PRIVATE_WORDS=<file> php tests/run.php
 *
 * One word on each line. "screen: " in front of it = only not in what a person can read on the page. # = a comment.
 *
 * @package GuardNgin
 */

/**
 * Private words in a text.
 *
 * @param string $text   Text.
 * @param bool   $screen Is it something that a person reads on the page?
 * @return array Words.
 */
function gn_private( $text, $screen = false ) {
	static $list = null;
	if ( null === $list ) {
		$list = array( array(), array() );
		$file = (string) getenv( 'GUARDNGIN_PRIVATE_WORDS' );
		foreach ( '' === $file ? array() : file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			if ( '' !== trim( $line ) && '#' !== $line[0] ) {
				$only            = 0 === strpos( $line, 'screen: ' );
				$list[ $only ][] = trim( $only ? substr( $line, 8 ) : $line );
			}
		}
	}
	$out = array();
	foreach ( $screen ? array_merge( $list[0], $list[1] ) : $list[0] as $word ) {
		if ( preg_match( '~(?<!\w)' . preg_quote( $word, '~' ) . '(?!\w)~u', $text ) ) {
			$out[] = $word;
		}
	}
	return $out;
}

/**
 * Is there a list? Without one the test says so: a check that did not run is not a good one.
 *
 * @param string $test Name of the test.
 * @return bool
 */
function gn_has_private( $test ) {
	$file = (string) getenv( 'GUARDNGIN_PRIVATE_WORDS' );
	if ( '' !== $file && is_file( $file ) ) {
		return true;
	}
	echo "SKIPPED $test: GUARDNGIN_PRIVATE_WORDS does not name a file with the words\n";
	return false;
}
