<?php
/**
 * A message of PHP or WordPress, as a person may read it.
 *
 * A class of its own, not a part of GuardNgin_Quiet: in the request that updates GuardNgin, the checks are the new ones and
 * GuardNgin_Quiet can be the old one that is in the memory.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Text
 */
class GuardNgin_Text {

	/**
	 * An error message for a person and for the database, without the folders of the server: of a path only the name of the
	 * file is left. An address on the web stays as it is.
	 *
	 * @param string $text Message of PHP or WordPress.
	 * @return string
	 */
	public static function short( $text ) {
		// These can have a space in them, so the pattern below would not see where they end.
		$text = str_replace( array( ABSPATH, WP_CONTENT_DIR . '/' ), '/./', (string) $text );
		return (string) preg_replace( '~(?<![\w./\\\\-])(?!(?<=:)//)(?:[a-z]:)?(?:[\\\\/]+[^\s\\\\/:*?"\'<>|()]+)+[\\\\/]+([^\s\\\\/:*?"\'<>|()]*)~i', '$1', $text );
	}
}
