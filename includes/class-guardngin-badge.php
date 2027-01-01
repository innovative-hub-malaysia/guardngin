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

	/** lane maintenance: the name as a drawing, "Guard" and "Ngin", in the viewBox 5 -74 500 94. Also for the page during an update. */
	const NAME = array( 'M30.8 1.4Q23.6 1.4 17.8 -1.9Q11.9 -5.1 8.4 -11.4Q5 -17.6 5 -26.6V-43.4Q5 -56.9 12.6 -64.2Q20.2 -71.4 33.2 -71.4Q46.1 -71.4 53.2 -64.6Q60.2 -57.7 60.2 -46V-45.6H47.2V-46.4Q47.2 -52 43.8 -55.8Q40.3 -59.6 33.2 -59.6Q26.2 -59.6 22.2 -55.3Q18.2 -51 18.2 -43.6V-26.4Q18.2 -19.1 22.2 -14.7Q26.2 -10.2 33.4 -10.2Q40.6 -10.2 43.9 -14Q47.2 -17.8 47.2 -23.6V-24.6H30.6V-35.8H60.2V0H48V-6.7H46.2Q45.5 -5 44 -3.1Q42.4 -1.2 39.3 0.1Q36.2 1.4 30.8 1.4ZM90.1 0.8Q84.3 0.8 80 -1.9Q75.6 -4.5 73.2 -9.2Q70.8 -13.9 70.8 -20V-49.6H83.4V-21Q83.4 -15.4 86.2 -12.6Q88.9 -9.8 94 -9.8Q99.8 -9.8 103 -13.7Q106.2 -17.5 106.2 -24.4V-49.6H118.8V0H106.4V-6.5H104.6Q103.4 -4 100.1 -1.6Q96.8 0.8 90.1 0.8ZM146.2 1.4Q140.9 1.4 136.7 -0.5Q132.5 -2.3 130.1 -5.9Q127.6 -9.4 127.6 -14.5Q127.6 -22.2 133 -26.1Q138.4 -30 146.8 -30H160.4V-32.8Q160.4 -36.3 158.2 -38.6Q156 -40.8 151.2 -40.8Q146.5 -40.8 144.2 -38.7Q141.9 -36.5 141.2 -33.1L129.6 -37Q130.8 -40.8 133.5 -44Q136.1 -47.1 140.6 -49Q145 -51 151.4 -51Q161.2 -51 166.9 -46.1Q172.6 -41.2 172.6 -31.9V-13.4Q172.6 -10.4 175.4 -10.4H179.4V0H171Q167.3 0 164.9 -1.8Q162.5 -3.6 162.5 -6.6V-6.7H160.6Q160.2 -5.5 158.8 -3.5Q157.4 -1.6 154.4 -0.1Q151.4 1.4 146.2 1.4ZM148.4 -8.8Q153.7 -8.8 157.1 -11.8Q160.4 -14.7 160.4 -19.6V-20.6H147.7Q144.2 -20.6 142.2 -19.1Q140.2 -17.6 140.2 -14.9Q140.2 -12.2 142.3 -10.5Q144.4 -8.8 148.4 -8.8ZM186.6 0V-49.6H199V-44H200.8Q201.9 -47 204.5 -48.4Q207 -49.8 210.4 -49.8H216.4V-38.6H210.2Q205.4 -38.6 202.3 -36Q199.2 -33.5 199.2 -28.2V0ZM244.2 1.4Q238.3 1.4 233.2 -1.5Q228 -4.5 224.9 -10.2Q221.8 -15.9 221.8 -24V-25.6Q221.8 -33.7 224.9 -39.4Q228 -45.1 233.1 -48Q238.2 -51 244.2 -51Q251 -51 254.5 -48.8Q258 -46.5 259.6 -43.9H261.4V-70H274V0H261.6V-6H259.8Q258.1 -3.2 254.6 -0.9Q251 1.4 244.2 1.4ZM248 -9.6Q253.8 -9.6 257.7 -13.4Q261.6 -17.1 261.6 -24.3V-25.3Q261.6 -32.5 257.8 -36.2Q253.9 -40 248 -40Q242.2 -40 238.3 -36.2Q234.4 -32.5 234.4 -25.3V-24.3Q234.4 -17.1 238.3 -13.4Q242.2 -9.6 248 -9.6Z', 'M288.1 0V-70H313.9L322.1 -6.6H323.9V-70H337.1V0H311.3L303.1 -63.4H301.3V0ZM352.9 20V8H378.7Q381.4 8 381.4 5V-7.2H379.6Q378.1 -3.9 374.6 -1.2Q371.2 1.4 364.1 1.4Q358 1.4 353.1 -1.5Q348.2 -4.5 345.3 -10.2Q342.4 -15.8 342.4 -23.9V-25.7Q342.4 -33.7 345.4 -39.4Q348.5 -45 353.5 -48Q358.6 -51 364.6 -51Q370.6 -51 374.1 -48.8Q377.7 -46.5 379.6 -42.4H381.4V-49.6H394V12.2Q394 15.6 391.9 17.8Q389.7 20 386.3 20ZM368.2 -10.6Q374.1 -10.6 377.8 -14.4Q381.4 -18.1 381.4 -24.2V-25.4Q381.4 -31.5 377.8 -35.2Q374.1 -39 368.2 -39Q362.4 -39 358.7 -35.3Q355 -31.6 355 -25.4V-24.2Q355 -18 358.7 -14.3Q362.4 -10.6 368.2 -10.6ZM426.1 -54.8Q422.2 -54.8 419.4 -57.6Q416.6 -60.3 416.6 -64.3Q416.6 -68.3 419.4 -71Q422.2 -73.8 426.1 -73.8Q430 -73.8 432.8 -71Q435.6 -68.3 435.6 -64.3Q435.6 -60.3 432.8 -57.6Q430 -54.8 426.1 -54.8ZM403.1 0V-12H419.9V-37.6H404.3V-49.6H432.5V-12H446.9V0ZM458.4 0V-49.6H471V-42.2H472.8Q474.5 -46.4 478.3 -48.7Q482.1 -51 487.2 -51Q492 -51 495.9 -49Q499.9 -46.9 502.2 -42.6Q504.6 -38.2 504.6 -31.4V0H492V-28.2Q492 -33.5 489.4 -36.5Q486.9 -39.6 482.1 -39.6Q476.6 -39.6 473.8 -35.9Q471 -32.1 471 -25.8V0Z' );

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
