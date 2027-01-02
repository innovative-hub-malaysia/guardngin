<?php
/**
 * May GuardNgin change something on this website? Everybody asks it, and it asks nobody.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Site
 */
class GuardNgin_Site {

	/**
	 * May this run write anything?
	 *
	 * @return bool
	 */
	public static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}
}
