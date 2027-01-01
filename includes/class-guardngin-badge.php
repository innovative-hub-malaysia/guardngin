<?php
/**
 * The Visor mark, and the badge with it under the login form.
 *
 * The badge says nothing about versions or about the state of the website, and it is no link: everybody can see this page. It
 * brings its own colours, so it can be read on every background, and it loads nothing.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Badge
 */
class GuardNgin_Badge {

	/** The Visor mark: the forehead, the left and the right half. */
	const MARK = array( 'M54 98C54 66 82 42 120 42C158 42 186 66 186 98A8 8 0 0 1 178 106H62A8 8 0 0 1 54 98Z', 'M62 126H104A8 8 0 0 1 112 134V190A7 7 0 0 1 102 197L70 180A28 28 0 0 1 54 155V134A8 8 0 0 1 62 126Z', 'M178 126H136A8 8 0 0 0 128 134V190A7 7 0 0 0 138 197L170 180A28 28 0 0 0 186 155V134A8 8 0 0 0 178 126Z' );

	/**
	 * The Visor mark in its colours. Each one has its own name for them: with two of the same, a browser takes the first, and
	 * that can be hidden.
	 *
	 * @param int $size Pixels.
	 * @return string SVG.
	 */
	public static function mark( $size ) {
		static $n = 0;
		$id = 'gn-mark-' . ( ++$n );
		return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 240 240" fill="none" aria-hidden="true" focusable="false" style="display:block;flex:none"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="240" y2="240" gradientUnits="userSpaceOnUse"><stop stop-color="#EA4335"/><stop offset="1" stop-color="#FF6B35"/></linearGradient></defs><rect x="10" y="10" width="220" height="220" rx="54" fill="url(#' . $id . ')"/><path fill="#fff" d="' . implode( '', self::MARK ) . '"/></svg>';
	}

	/** lane 155: the words under the login form, only here. The owner chose them. */
	const LINE = 'Protected by GuardNgin';

	/** Under the login form. Not in the small window in wp-admin that asks for the password again: it has no room. */
	public static function show() {
		if ( empty( $GLOBALS['interim_login'] ) ) {
			// Styles in the tag: a login page of a theme can have rules for every paragraph, and a picture or a colour behind it.
			echo '<p class="guardngin-badge" style="position:relative;z-index:1;box-sizing:border-box;display:flex;align-items:center;gap:7px;width:fit-content;max-width:calc(100% - 32px);margin:18px auto;padding:5px 13px 5px 6px;border:0;border-radius:15px;background:#FFFFFF;box-shadow:0 0 0 1px #D9DEE8;font-size:13px;font-weight:400;line-height:20px;letter-spacing:normal;text-align:left;text-transform:none;text-shadow:none;color:#586072">' . self::mark( 20 ) . self::LINE . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed drawing.
		}
	}
}
