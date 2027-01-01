<?php
/**
 * The way to a person: "Need help?" on every page of GuardNgin, and "Not sure? Ask us" in a point. Both are links to a chat on
 * WhatsApp. Nothing comes from WhatsApp before somebody clicks: no script, no image, no request. The drawing is in this file.
 *
 * The link tells WhatsApp only what stands in it: the address of the website and, from a point, its title. Who is logged in, an
 * email address and the versions of the website are never in it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Help
 */
class GuardNgin_Help {

	/** The number, with the code of its country and without a plus. Empty = there is no button and no link, and then the steps in
	 *  GuardNgin_Words and tests/make-words.php that name the button need other words. This is its only place. */
	const WHATSAPP = '601170196380';

	/** So much of a title goes into the message. */
	const LONG = 200;

	/** The mark of WhatsApp. */
	const MARK = 'M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z';

	/**
	 * The address of the chat, with the first message in it. The person sees the message in WhatsApp and sends it, or not.
	 *
	 * @param string $title  Title of a point, as the page shows it. Empty = a question about the website.
	 * @param string $number Number.
	 * @return string Empty = no number.
	 */
	public static function link( $title = '', $number = self::WHATSAPP ) {
		$number = (string) preg_replace( '~\D~', '', $number );
		if ( '' === $number ) {
			return '';
		}
		$title = trim( (string) preg_replace( '~\s+~u', ' ', $title ) );
		// No title has an email address in it. Should one ever have it, it stays here.
		$title = (string) preg_replace( '~[^\s@"<>()]+@[^\s@"<>()]+~u', '...', $title );
		$title = mb_strlen( $title, 'UTF-8' ) > self::LONG ? rtrim( mb_substr( $title, 0, self::LONG, 'UTF-8' ) ) . '...' : $title;
		$text  = 'Hi, I have a question about my website ' . self::website() . ( '' === $title ? '.' : ': "' . $title . '".' );
		return 'https://wa.me/' . $number . '?text=' . rawurlencode( $text );
	}

	/**
	 * The address of this website as people say it, without https:// and without a name or a password in it.
	 *
	 * @return string
	 */
	private static function website() {
		$at = wp_parse_url( home_url( '/' ) );
		return ( isset( $at['host'] ) ? $at['host'] : '' ) . ( isset( $at['port'] ) ? ':' . $at['port'] : '' ) . ( isset( $at['path'] ) ? untrailingslashit( $at['path'] ) : '' );
	}

	/**
	 * The button in the corner of a page. It is the last thing of the page, for the keyboard too.
	 *
	 * @param string $number Number.
	 * @return string HTML, escaped.
	 */
	public static function button( $number = self::WHATSAPP ) {
		return self::a( 'gn-help', '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . self::MARK . '"/></svg><span class="gn-help-word">Need help?</span><span class="screen-reader-text"> Ask us on WhatsApp. Opens in a new tab.</span>', '', $number );
	}

	/**
	 * The line in a point.
	 *
	 * @param string $title  Title of the point, as the page shows it.
	 * @param string $number Number.
	 * @return string HTML, escaped.
	 */
	public static function ask( $title, $number = self::WHATSAPP ) {
		$a = self::a( 'gn-ask-us', 'Not sure? Ask us<span class="screen-reader-text"> on WhatsApp about: ' . esc_html( $title ) . '. Opens in a new tab.</span>', $title, $number );
		return $a ? '<p class="gn-ask">' . $a . '</p>' : '';
	}

	/**
	 * A link to the chat.
	 *
	 * @param string $class  Class.
	 * @param string $inside HTML, escaped.
	 * @param string $title  Title of a point, or empty.
	 * @param string $number Number.
	 * @return string HTML, escaped. Empty = no number.
	 */
	private static function a( $class, $inside, $title, $number ) {
		$link = self::link( $title, $number );
		return $link ? '<a class="' . $class . '" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . $inside . '</a>' : '';
	}
}
