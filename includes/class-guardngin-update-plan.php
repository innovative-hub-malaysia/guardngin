<?php
/**
 * Which update is made by itself, and when? One table of rules, see decide(). Nothing is updated here.
 *
 * The switch is on, until a person says no on a website: "wp guardngin updates off".
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';

/**
 * Class GuardNgin_Update_Plan
 */
class GuardNgin_Update_Plan {

	/** Option: holes (0 = a person has switched the closing of known holes off, see GuardNgin_Update_Holes), auto (0 or 1: normal updates by itself. Until 1.6 a trial could write "on", and that counts no more), since, days (own days without updates, "11-11" => name), common (0 = without the days of DAYS). */
	const OPTION = 'guardngin_updates';

	/** Option: "kind:name" => version, time (since when this version is offered here), size (bytes of the package), again (time when another package
	 *  came under the same number), unfit (why it does not fit, read from the package), around (the plugins at that time). */
	const SEEN = 'guardngin_update_seen';

	/** A normal update waits until it is so many days old, always. Each new version begins at the first day, also when there is one every week. */
	const AGE = 7;

	/** Normal updates need a complete backup that is not older than this, in days. Once a month is the rarest schedule that GuardNgin sets. */
	const BACKED = 40;

	/** Normal updates in one night. Known holes have a number of their own, see GuardNgin_Update_Holes::nights(). */
	const A_NIGHT = 3;

	/** After so many versions that did not work, the night is over for all of them. */
	const STOP = 2;

	/** Packages come from here, and only from here by themselves. */
	const HOME = 'https://downloads.wordpress.org/';

	/** Sizes of packages that are asked for in one round. */
	const SIZES = 5;

	/** Updates of these are made for a known hole, and a person clicks when it takes longer than so many days. */
	const HOLE_DAYS = 3;

	/** Here a new version often changes how the website looks or sells: a big one is only for a person. Folder => name. */
	const CAREFUL = array(
		'woocommerce'                 => 'WooCommerce',
		'Divi'                        => 'Divi',
		'Extra'                       => 'Extra',
		'divi-builder'                => 'Divi Builder',
		'elementor'                   => 'Elementor',
		'elementor-pro'               => 'Elementor Pro',
		'js_composer'                 => 'WPBakery',
		'beaver-builder-lite-version' => 'Beaver Builder',
		'bb-plugin'                   => 'Beaver Builder',
		'bricks'                      => 'Bricks',
		'oxygen'                      => 'Oxygen',
		'breakdance'                  => 'Breakdance',
		'brizy'                       => 'Brizy',
		'fusion-builder'              => 'Avada Builder',
		'Avada'                       => 'Avada',
		'siteorigin-panels'           => 'SiteOrigin Page Builder',
	);

	/** A change of the first number is a normal new version for these, such as 28.9 to 29.0: they count to 9 and go on like that. Seen in
	 *  their versions of the last years on wordpress.org. Folder => name. */
	const COUNTS = array(
		'wordpress-seo' => 'Yoast SEO',
		'jetpack'       => 'Jetpack',
	);

	/** Here people buy, book, pay or have a membership, also without WooCommerce. Nobody can try that at night. Folder => name. */
	const SHOPS = array(
		'woocommerce'                               => 'WooCommerce',
		'easy-digital-downloads'                    => 'Easy Digital Downloads',
		'easy-digital-downloads-pro'                => 'Easy Digital Downloads',
		'surecart'                                  => 'SureCart',
		'fluent-cart'                               => 'FluentCart',
		'ecwid-shopping-cart'                       => 'Ecwid',
		'wp-express-checkout'                       => 'WP Express Checkout',
		'wordpress-simple-paypal-shopping-cart'     => 'Simple Shopping Cart',
		'wp-easycart'                               => 'WP EasyCart',
		'wp-e-commerce'                             => 'WP eCommerce',
		'bigcommerce'                               => 'BigCommerce',
		'memberpress'                               => 'MemberPress',
		'paid-memberships-pro'                      => 'Paid Memberships Pro',
		'restrict-content'                          => 'Restrict Content',
		'restrict-content-pro'                      => 'Restrict Content Pro',
		'ultimate-member'                           => 'Ultimate Member',
		'simple-membership'                         => 'Simple Membership',
		'armember-membership'                       => 'ARMember',
		'armember'                                  => 'ARMember',
		'wp-members'                                => 'WP-Members',
		's2member'                                  => 's2Member',
		'wishlist-member'                           => 'WishList Member',
		'leaky-paywall'                             => 'Leaky Paywall',
		'give'                                      => 'GiveWP',
		'charitable'                                => 'Charitable',
		'seamless-donations'                        => 'Seamless Donations',
		'stripe'                                    => 'WP Simple Pay',
		'wp-simple-pay-pro-3'                       => 'WP Simple Pay',
		'stripe-payments'                           => 'Accept Stripe Payments',
		'wp-full-stripe'                            => 'WP Full Pay',
		'wp-full-stripe-free'                       => 'WP Full Pay',
		'wp-payment-form'                           => 'Paymattic',
		'contact-form-7-paypal-add-on'              => 'Contact Form 7 PayPal & Stripe',
		'wp-paypal'                                 => 'Payment Button for PayPal',
		'quick-paypal-payments'                     => 'Quick PayPal Payments',
		'gravityformsstripe'                        => 'Gravity Forms Stripe',
		'gravityformspaypal'                        => 'Gravity Forms PayPal',
		'bookly-responsive-appointment-booking-tool' => 'Bookly',
		'ameliabooking'                             => 'Amelia',
		'booking'                                   => 'Booking Calendar',
		'booking-calendar'                          => 'Booking calendar',
		'latepoint'                                 => 'LatePoint',
		'simply-schedule-appointments'              => 'Simply Schedule Appointments',
		'easy-appointments'                         => 'Easy Appointments',
		'booking-package'                           => 'Booking Package',
		'salon-booking-system'                      => 'Salon Booking System',
		'fluent-booking'                            => 'Fluent Booking',
		'webba-booking-lite'                        => 'Webba Booking',
		'appointment-hour-booking'                  => 'Appointment Hour Booking',
		'timetics'                                  => 'Timetics',
		'wp-simple-booking-calendar'                => 'WP Simple Booking Calendar',
		'pinpoint-booking-system'                   => 'Pinpoint Booking System',
		'motopress-hotel-booking'                   => 'MotoPress Hotel Booking',
		'motopress-hotel-booking-lite'              => 'MotoPress Hotel Booking',
		'wp-hotel-booking'                          => 'WP Hotel Booking',
		'vikbooking'                                => 'VikBooking',
		'vikrentcar'                                => 'VikRentCar',
		'vikappointments'                           => 'VikAppointments',
		'restaurant-reservations'                   => 'Restaurant Reservations',
		'wp-cafe'                                   => 'WPCafe',
		'wp-travel-engine'                          => 'WP Travel Engine',
		'wp-travel'                                 => 'WP Travel',
		'tourfic'                                   => 'Tourfic',
		'events-manager'                            => 'Events Manager',
		'event-tickets'                             => 'Event Tickets',
		'wp-event-solution'                         => 'Eventin',
		'modern-events-calendar'                    => 'Modern Events Calendar',
		'modern-events-calendar-lite'               => 'Modern Events Calendar',
		'tickera-event-ticketing-system'            => 'Tickera',
		'learnpress'                                => 'LearnPress',
		'tutor'                                     => 'Tutor LMS',
		'sfwd-lms'                                  => 'LearnDash',
		'lifterlms'                                 => 'LifterLMS',
		'masterstudy-lms-learning-management-system' => 'MasterStudy LMS',
		'sensei-lms'                                => 'Sensei LMS',
	);

	/** What went wrong in the last night without any fault of the new version. */
	const LATER = array(
		'lock' => 'WordPress itself or somebody else was installing something in the last night, so GuardNgin tries again',
		'net'  => 'wordpress.org did not answer in the last night, so GuardNgin tries again',
		'moved' => 'something changed on the website while GuardNgin prepared it in the last night, so GuardNgin tries again', // 1.5.19
		// lane 157.
		'next'  => 'the package of this version was not the right one, so GuardNgin takes the next version',
		'needs' => 'it needs a newer PHP or WordPress',
		'home'  => 'the home page did not open in the last night, so nobody could see whether an update breaks it',
		'broke' => 'pages of the website broke off in the last night, also without an update',
		'large' => 'its tables in the database are too large for a copy, and there is no complete backup of the last 24 hours',
	);

	/** join 1.7.0: the two reasons that the page shows in a shorter way, see GuardNgin_Update_Points. */
	const OFF   = 'GuardNgin does not install updates by itself on this website';
	const YOUNG = 'a new version waits until it is ' . self::AGE . ' days old';

	/** lane 157: nothing is wrong, the night does that before the update. */
	const NEW_HERE = 'GuardNgin has not compared it with wordpress.org yet';

	/** Days without updates on every website: month-day, or from..to. The first and the last day are inside. */
	const DAYS = array(
		'11-10..11-12'           => 'the sale of 11.11',
		'12-24..01-02'           => 'the end of the year',
		'2027-02-04..2027-02-09' => 'Chinese New Year',
		'2028-01-24..2028-01-29' => 'Chinese New Year',
		'2029-02-11..2029-02-16' => 'Chinese New Year',
		'2030-02-01..2030-02-06' => 'Chinese New Year',
		'2031-01-21..2031-01-26' => 'Chinese New Year',
		'2032-02-09..2032-02-14' => 'Chinese New Year',
	);

	/**
	 * What is set on this website.
	 *
	 * @return array auto, since, days, common.
	 */
	public static function settings() {
		$all = GuardNgin_Lock::fresh( self::OPTION, array() ); // lane 157: fresh, so that nobody writes an old switch back.
		$auto = GuardNgin_Way_Home::is_auto( $all ) ? 1 : 0; // lane less-notices: on, until a person says no.
		$all  = ( is_array( $all ) ? $all : array() ) + array( 'since' => 0, 'days' => array(), 'common' => 1 );

		$all['since'] = isset( $all['on'] ) ? 0 : $all['since'];
		$all['auto']  = $auto;
		return $all;
	}

	/**
	 * Does this website update by itself? On until a person switches it off: the owner has decided that for all websites (2027-01-02).
	 *
	 * @return bool
	 */
	public static function is_on() {
		return GuardNgin_Way_Home::$all && ! empty( self::settings()['auto'] );
	}

	/**
	 * Switch it on or off.
	 *
	 * @param bool $on On?
	 */
	public static function turn( $on ) {
		if ( self::is_on() === (bool) $on && self::settings()['since'] ) {
			return;
		}
		update_option( self::OPTION, array( 'auto' => $on ? 1 : 0, 'since' => time() ) + array_diff_key( self::settings(), array( 'on' => 1 ) ), false );
		self::look();
		$on && 'cli' === PHP_SAPI && GuardNgin_Update_Same::round(); // Else in the next night.
		GuardNgin_Events::add( 'update', 'updates:switch', 'info', $on ? 'GuardNgin installs updates by itself from now on' : 'GuardNgin does not install updates by itself any more', array( 'on' => (bool) $on ) );
	}

	/**
	 * Own days of this website.
	 *
	 * @param string $day  Such as 11-11, 2027-02-05 or 12-20..12-31.
	 * @param string $name What it is. Empty = take this day out.
	 * @return bool False = this is no day.
	 */
	public static function day( $day, $name ) {
		$all = self::settings();
		if ( ! self::reads( $day ) ) {
			return false;
		}
		unset( $all['days'][ $day ] );
		if ( '' !== $name ) {
			$all['days'][ $day ] = mb_substr( sanitize_text_field( $name ), 0, 60 );
		}
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * With or without the days that every website has.
	 *
	 * @param bool $on With them?
	 */
	public static function common( $on ) {
		update_option( self::OPTION, array( 'common' => $on ? 1 : 0 ) + self::settings(), false );
	}

	/**
	 * All days of this website.
	 *
	 * @return array Day => name.
	 */
	public static function days() {
		$all = self::settings();
		return (array) $all['days'] + ( $all['common'] ? self::DAYS : array() );
	}

	/**
	 * Read a day or a range.
	 *
	 * @param string $day Text.
	 * @return array|null From, to: both month-day, or both with the year.
	 */
	private static function reads( $day ) {
		$two = explode( '..', (string) $day );
		$two = 1 === count( $two ) ? array( $two[0], $two[0] ) : $two;
		foreach ( $two as $one ) {
			if ( 2 !== count( $two ) || strlen( $one ) !== strlen( $two[0] ) || ! preg_match( '~^(?:(\d{4})-)?(\d\d)-(\d\d)$~D', $one, $m ) || ! checkdate( (int) $m[2], (int) $m[3], '' === $m[1] ? 2028 : (int) $m[1] ) ) {
				return null;
			}
		}
		return 10 === strlen( $two[0] ) && $two[0] > $two[1] ? null : $two;
	}

	/**
	 * Is this a day without updates?
	 *
	 * @param array  $days  Day => name.
	 * @param string $today Year-month-day at the website.
	 * @return string Its name. Empty = no.
	 */
	public static function no_day( $days, $today ) {
		foreach ( $days as $day => $name ) {
			$two = self::reads( $day );
			if ( ! $two ) {
				continue;
			}
			$now = 10 === strlen( $two[0] ) ? $today : substr( $today, 5 );
			// From December to January goes over the end of the year.
			if ( $two[0] <= $two[1] ? $now >= $two[0] && $now <= $two[1] : $now >= $two[0] || $now <= $two[1] ) {
				return (string) $name;
			}
		}
		return '';
	}

	/**
	 * Is this a big step? The first or the second number changes, such as 11.3.2 to 11.4.0.
	 *
	 * @param string $from Version of now.
	 * @param string $to   New version.
	 * @return bool
	 */
	public static function is_big( $from, $to ) {
		return self::two( $from ) !== self::two( $to );
	}

	/**
	 * The first two numbers of a version.
	 *
	 * @param string $version Version.
	 * @return array
	 */
	private static function two( $version ) {
		$n = array_map( 'intval', explode( '.', ltrim( (string) $version, 'vV' ) ) );
		return array( $n[0], isset( $n[1] ) ? $n[1] : 0 );
	}

	/**
	 * Does the first number change? With it a maker says that a lot is different.
	 *
	 * @param string $folder Folder of the plugin.
	 * @param string $from   Version of now.
	 * @param string $to     New version.
	 * @return bool
	 */
	public static function is_first( $folder, $from, $to ) {
		$step = self::two( $to )[0] - self::two( $from )[0];
		return 0 !== $step && ! ( 1 === $step && isset( self::COUNTS[ $folder ] ) );
	}

	/**
	 * The rules. Everything that they need comes in, so that they can be tried one by one.
	 *
	 * @param array $x    vault (is it Form Vault?), own, alone (one file without a folder), refused (why it cannot be installed), paid, bad (why it did not work
	 *                    here), unfit (why it does not fit the other plugins), source (see source()), folder, title, from, to, tried (why it did
	 *                    not begin in the last night),
	 *                    hole (does it close a known hole?), since (time since when this version is known), behind (time since when
	 *                    the installed one is not the newest), unready (so often its own work after the update was not ready in time), goal (is the version that closes the hole known? See GuardNgin_Update_Holes::state()),
	 *                    older (why it waits for a backup with the last change of the plugin, see GuardNgin_Update_Holes::older()).
	 * @param array $site backup (why there is none yet on a new website), mine (name of a day without updates that a person has set), on, network, blocked (why there is no way back here), shop (name of the plugin that makes it one), day (name of a day without updates), made
	 *                    (normal updates of this night), stop (too many did not work tonight), now, holes (see GuardNgin_Update_Holes::gate()).
	 * @return array how: own, cannot, paid, bad, click, wait or auto. why: end of a sentence. from: time when it can start, for wait.
	 */
	public static function decide( $x, $site ) {
		$say = static function ( $how, $why = '', $from = 0 ) {
			return array( 'how' => $how, 'why' => $why, 'from' => $from );
		};
		if ( $x['own'] ) {
			return $say( 'own', 'WordPress installs it by itself, with a way back' );
		}
		if ( ! empty( $x['goes'] ) ) { // join holes
			return $say( 'wait', 'GuardNgin deletes this plugin by itself', $site['now'] + DAY_IN_SECONDS );
		}
		if ( $x['alone'] ) {
			return $say( 'cannot', 'it is one file without a folder, and GuardNgin can only put a folder back. Update it under Plugins, after a backup' );
		}
		if ( $x['paid'] ) {
			return $say( 'paid', GuardNgin_Update_Holes::closed( isset( $x['name'] ) ? $x['name'] : '' ) );
		}
		if ( '' !== $x['refused'] ) {
			return $say( 'cannot', $x['refused'] );
		}
		if ( '' !== $site['blocked'] ) {
			return $say( 'cannot', $site['blocked'] );
		}
		$late = empty( $x['unready'] ) ? 0 : $x['unready']; // lane 157: else the same would happen in one night of every week.
		if ( $late >= GuardNgin_Update::TRIES ) {
			return $say( 'click', 'its own work after the update was not ready in time in ' . $late . ' tries' );
		}
		if ( '' !== $x['bad'] && empty( $x['slow'] ) ) { // slow: join 1.7.0, see below.
			return $say( 'bad', $x['bad'] );
		}
		if ( '' !== $x['unfit'] ) {
			return $say( 'click', $x['unfit'] );
		}
		if ( ! empty( $x['vault'] ) ) {
			return self::vault( $x, $site );
		}
		if ( 'changed' === $x['source'] ) {
			return $say( 'click', GuardNgin_Update_Same::WHY['changed'] );
		}
		// lane 157: closing a known hole has a switch of its own, and its own reasons for a person.
		$hole = $x['hole'] && isset( $site['holes'] );
		if ( $hole && '' !== $site['holes']['click'] ) {
			return $say( 'click', $site['holes']['click'] );
		}
		if ( $hole && isset( $x['goal'] ) && 'none' === $x['goal'] ) {
			return $say( 'click', 'every newer version has a known security hole of its own' );
		}
		if ( ! $hole && ! $site['on'] ) {
			return $say( 'click', self::OFF );
		}
		if ( $site['network'] ) {
			return $say( 'click', 'in a network of websites a person looks at each of them afterwards' );
		}
		// The owner said yes to closing known holes, also with a big version and in a shop.
		if ( ! $hole && isset( self::CAREFUL[ $x['folder'] ] ) && self::is_big( $x['from'], $x['to'] ) ) {
			return $say( 'click', 'a big new version of ' . self::CAREFUL[ $x['folder'] ] . ' can change how the website looks or works' );
		}
		if ( ! $hole && self::is_first( $x['folder'], $x['from'], $x['to'] ) ) {
			return $say( 'click', 'the first number of its version changes, and then a lot can be different' );
		}
		if ( ! $hole && $site['shop'] ) {
			return $say( 'click', 'people buy, book, pay or have a membership on this website (' . $site['shop'] . '), and nobody can try that at night' );
		}
		if ( 'other' === $x['source'] || ( 'maker' === $x['source'] && ! $hole ) ) {
			return $say( 'click', 'it does not come from wordpress.org, but from the server of its maker' );
		}
		if ( isset( GuardNgin_Update_Same::WHY[ $x['source'] ] ) ) {
			return $say( 'click', GuardNgin_Update_Same::WHY[ $x['source'] ] );
		}
		if ( 'home' !== $x['source'] && 'maker' !== $x['source'] ) {
			return $say( 'wait', self::NEW_HERE, $site['now'] + DAY_IN_SECONDS );
		}
		if ( $hole && '' !== $site['holes']['wait'] ) {
			return $say( 'wait', $site['holes']['wait'], $site['now'] + DAY_IN_SECONDS );
		}
		if ( $hole && isset( $x['goal'] ) && 'ask' === $x['goal'] ) {
			return $say( 'wait', 'GuardNgin does not know yet which version closes the hole', $site['now'] + DAY_IN_SECONDS );
		}
		if ( $hole && ! empty( $x['older'] ) ) { // join holes
			return $say( 'wait', 'GuardNgin needs a new backup first: ' . $x['older'], $site['now'] + DAY_IN_SECONDS );
		}
		if ( ! empty( $x['slow'] ) ) { // join 1.7.0.
			return $say( 'wait', $late ? 'its own work after the update was not ready in time. GuardNgin tries once more after 7 days' : 'the website was too slow to test it. GuardNgin tries again after 7 days', $x['slow'] );
		}
		if ( ! empty( $site['slow'] ) ) { // join 1.7.0: each try closes the website for some minutes.
			return $say( 'wait', 'the website was slow in the last night', $site['now'] + DAY_IN_SECONDS );
		}
		if ( $x['tried'] ) {
			return $say( 'wait', $x['tried'], $site['now'] + DAY_IN_SECONDS );
		}
		if ( $site['stop'] ) {
			return $say( 'wait', 'other updates did not work in the last night', $site['now'] + DAY_IN_SECONDS );
		}
		if ( $x['hole'] ) { // Before the days of DAYS, on purpose. A day that a person has set is in $site['holes'], and nights() shares them out.
			return $say( 'auto', 'it closes a known security hole' );
		}
		if ( ! empty( $site['backup'] ) ) { // lane less-notices.
			return $say( 'wait', 'GuardNgin needs a complete backup of this website first: ' . $site['backup'], $site['now'] + DAY_IN_SECONDS );
		}
		if ( '' !== $site['day'] ) {
			return $say( 'wait', 'of a day without updates: ' . $site['day'], $site['now'] + DAY_IN_SECONDS );
		}
		if ( ! empty( $site['big'] ) ) { // join 1.7.0
			return $say( 'wait', $site['big'] . ' less than 12 hours ago, and one night belongs to one big change', $site['now'] + DAY_IN_SECONDS );
		}
		$old = $x['since'] + self::AGE * DAY_IN_SECONDS;
		if ( $site['now'] < $old ) {
			return $say( 'wait', self::YOUNG, $old );
		}
		if ( $site['made'] >= self::A_NIGHT ) {
			return $say( 'wait', 'there are not more than ' . self::A_NIGHT . ' updates in one night', $site['now'] + DAY_IN_SECONDS );
		}
		return $say( 'auto' );
	}

	/**
	 * Lane less-notices. The same for Form Vault. It belongs to GuardNgin, and every version of it was tried with GuardNgin: so it needs no switch and
	 * no 7 days, and a shop gets it too. What speaks against any change at this moment counts for it as well.
	 *
	 * @param array $x    See decide().
	 * @param array $site See decide().
	 * @return array See decide().
	 */
	private static function vault( $x, $site ) {
		$say = static function ( $how, $why, $from = 0 ) {
			return array( 'how' => $how, 'why' => $why, 'from' => $from );
		};
		$day = $site['now'] + DAY_IN_SECONDS;
		if ( $site['network'] ) {
			return $say( 'own', 'WordPress installs it by itself, with a way back' );
		}
		if ( '' !== GuardNgin_Vault_Link::no_updates() ) {
			return $say( 'click', GuardNgin_Vault_Link::no_updates() );
		}
		if ( ! empty( $x['slow'] ) ) {
			return $say( 'wait', 'the website was too slow to test it. GuardNgin tries again after 7 days', $x['slow'] );
		}
		if ( ! empty( $site['slow'] ) ) {
			return $say( 'wait', 'the website was slow in the last night', $day );
		}
		if ( $x['tried'] ) {
			return $say( 'wait', $x['tried'], $day );
		}
		if ( $site['stop'] ) {
			return $say( 'wait', 'other updates did not work in the last night', $day );
		}
		if ( ! empty( $site['mine'] ) ) {
			return $say( 'wait', 'a person has set a day without updates: ' . $site['mine'], $day );
		}
		if ( ! empty( $site['big'] ) ) {
			return $say( 'wait', $site['big'] . ' less than 12 hours ago, and one night belongs to one big change', $day );
		}
		return $say( 'auto', 'it belongs to GuardNgin' );
	}

	/**
	 * Lane less-notices: has Form Vault a new version? Then the night has work, also when everything else is switched off.
	 *
	 * @return bool
	 */
	public static function has_vault() {
		$all = get_site_transient( 'update_plugins' );
		return ! is_multisite() && array() !== array_filter( array_keys( isset( $all->response ) ? (array) $all->response : array() ), array( 'GuardNgin_Way_Home', 'is_vault' ) );
	}

	/**
	 * Lane less-notices: updates by themselves are on from the first day. So that a website does not change before anything of it is saved, the
	 * normal ones wait for the first complete backup. After that each update has its own way back, and this is asked again only when that backup is
	 * old: then the backups have stopped.
	 *
	 * @return string Why there is none, to stand behind a colon. Empty = there was one.
	 */
	private static function first_backup() {
		$all = self::settings();
		if ( (int) ( $all['backed'] ?? 0 ) > time() - self::BACKED * DAY_IN_SECONDS || ! self::is_on() ) {
			return '';
		}
		$why  = '';
		$time = GuardNgin_Goes::newest( $why, self::BACKED );
		if ( ! $time ) {
			return $why;
		}
		update_option( self::OPTION, array( 'backed' => $time ) + self::settings(), false );
		return '';
	}

	/**
	 * This website, for decide().
	 *
	 * @return array
	 */
	public static function site() {
		$made = 0;
		$back = 0;
		$slow = false; // join 1.7.0.
		foreach ( GuardNgin_Window::log() as $l ) {
			if ( 'night' === $l['by'] && $l['start'] > time() - 12 * HOUR_IN_SECONDS ) {
				$made += empty( $l['hole'] ) && 'step' !== $l['kind'] ? 1 : 0;
				$back += 'back' === $l['result'] && ! GuardNgin_Update::never_asked( $l ) ? 1 : 0;
				$slow  = $slow || ! empty( $l['slow'] );
			}
		}
		return array(
			'on'      => self::is_on(),
			'backup'  => self::first_backup(), // lane less-notices.
			'mine'    => self::no_day( (array) self::settings()['days'], ( new DateTimeImmutable( '@' . time() ) )->setTimezone( GuardNgin_Clock::here() )->format( 'Y-m-d' ) ), // lane less-notices.
			'network' => is_multisite(),
			'blocked' => self::blocked(),
			'shop'    => self::shop(),
			'day'     => self::no_day( self::days(), ( new DateTimeImmutable( '@' . time() ) )->setTimezone( GuardNgin_Clock::here() )->format( 'Y-m-d' ) ),
			'made'    => $made,
			'stop'    => $back >= self::STOP,
			'slow'    => $slow,
			'big'     => GuardNgin_Standard::tonight(), // join 1.7.0.
			'now'     => time(),
		);
	}

	/**
	 * Does anybody know when it is night at this website? Without that nothing is updated by itself.
	 *
	 * @return bool
	 */
	public static function knows_night() {
		return GuardNgin_Clock::is_quiet( GuardNgin_Clock::next() );
	}

	/**
	 * Is this a shop, or another website where people buy, book, pay or have a membership?
	 *
	 * @return bool
	 */
	public static function is_shop() {
		return '' !== self::shop();
	}

	/**
	 * What makes this website a shop?
	 *
	 * @return string Name of the plugin, WooCommerce first. Empty = it is none, as far as GuardNgin knows the plugin.
	 */
	public static function shop() {
		$on = array_merge( (array) GuardNgin_Lock::fresh( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		$is = array_intersect_key( self::SHOPS, array_flip( array_map( 'dirname', $on ) ) );
		if ( isset( $is['woocommerce'] ) && 'catalog' === GuardNgin_Sells::kind() ) {
			unset( $is['woocommerce'] ); // join 1.7.0: it only shows products. When nobody knows that, it counts as a shop.
		}
		return $is ? reset( $is ) : '';
	}

	/**
	 * Why no update can have a way back on this website, for a reason that is the same for all of them.
	 *
	 * @return string Empty = nothing is known.
	 */
	public static function blocked() {
		if ( ! wp_is_file_mod_allowed( 'guardngin_update' ) ) {
			return 'wp-config.php forbids changes of files (DISALLOW_FILE_MODS)';
		}
		if ( ! function_exists( 'get_filesystem_method' ) ) {
			if ( ! is_readable( ABSPATH . 'wp-admin/includes/file.php' ) ) {
				return 'PHP cannot read the files of WordPress';
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return 'direct' === get_filesystem_method( array(), WP_PLUGIN_DIR ) ? GuardNgin_Window::general() : 'WordPress cannot write files here without a password';
	}

	/**
	 * Remember since when each version is offered. Called by the check, once a day.
	 * Only for the automatic updates: without them nothing is written.
	 */
	public static function look() {
		if ( ! self::is_on() ) {
			return;
		}
		$old = get_option( self::SEEN, array() );
		$new = array();
		foreach ( array( 'plugin', 'theme' ) as $kind ) {
			$all = get_site_transient( 'update_' . $kind . 's' );
			if ( ! isset( $all->response ) ) {
				// Nobody answered: what was known stays.
				foreach ( (array) $old as $key => $x ) {
					$new += 0 === strpos( $key, $kind . ':' ) ? array( $key => $x ) : array();
				}
				continue;
			}
			foreach ( (array) $all->response as $name => $offer ) {
				$to  = isset( ( (array) $offer )['new_version'] ) ? (string) ( (array) $offer )['new_version'] : '';
				$key = $kind . ':' . $name;
				$was = isset( $old[ $key ]['version'], $old[ $key ]['time'] ) ? $old[ $key ] : array( 'version' => '', 'time' => time() );
				// A new version is offered: its days begin again.
				$new[ $key ] = ( $was['version'] === $to ? array_intersect_key( $was, array_flip( array( 'size', 'again', 'unfit', 'around' ) ) ) : array() ) + array(
					'version' => $to,
					'time'    => $was['version'] === $to ? $was['time'] : time(),
				);
			}
		}
		$n = 0;
		foreach ( $new as $key => $x ) {
			list( $kind, $name ) = explode( ':', $key, 2 );
			$all                 = get_site_transient( 'update_' . $kind . 's' );
			$offer               = isset( $all->response[ $name ] ) ? (array) $all->response[ $name ] : array();
			if ( isset( $x['size'] ) || $n >= self::SIZES || empty( $offer['package'] ) || ! self::is_home( $offer['package'] ) ) {
				continue;
			}
			$r    = wp_safe_remote_head( $offer['package'], array( 'timeout' => 5, 'user-agent' => GuardNgin_Holes::AGENT ) );
			$head = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? array() : wp_remote_retrieve_headers( $r );
			$size = isset( $head['content-length'] ) ? (int) $head['content-length'] : 0;
			if ( ! $size ) {
				break; // Not today. Without the size the date of wordpress.org counts alone.
			}
			$new[ $key ]['size'] = $size;
			++$n;
		}
		if ( $new !== $old ) {
			update_option( self::SEEN, $new, false );
		}
	}

	/**
	 * Is this package on wordpress.org?
	 *
	 * @param string $package Address.
	 * @return bool
	 */
	public static function is_home( $package ) {
		return 0 === strpos( (string) $package, self::HOME );
	}

	/**
	 * Keep something about the new version of a plugin or theme.
	 *
	 * @param array $x    kind, name, to.
	 * @param array $more What.
	 */
	public static function note( $x, $more ) {
		if ( null !== GuardNgin_Update_Holes::note( $x, $more ) ) {
			return; // lane 157: the version that closes a hole is often not the newest one.
		}
		$seen = get_option( self::SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();
		$key  = $x['kind'] . ':' . $x['name'];
		$old  = isset( $seen[ $key ]['version'] ) && $seen[ $key ]['version'] === $x['to'] ? $seen[ $key ] : array( 'version' => $x['to'], 'time' => time() );

		$seen[ $key ] = $more + $old;
		update_option( self::SEEN, $seen, false );
	}

	/**
	 * What is kept about the new version, see SEEN.
	 *
	 * @param array  $x    kind, name, to.
	 * @param string $what size or unfit.
	 * @return mixed Null = nothing.
	 */
	public static function noted( $x, $what ) {
		$hole = GuardNgin_Update_Holes::note( $x ); // lane 157
		if ( null !== $hole ) {
			return isset( $hole[ $what ] ) ? $hole[ $what ] : null;
		}
		$seen = get_option( self::SEEN, array() );
		$key  = $x['kind'] . ':' . $x['name'];
		return isset( $seen[ $key ]['version'], $seen[ $key ][ $what ] ) && $seen[ $key ]['version'] === $x['to'] ? $seen[ $key ][ $what ] : null;
	}

	/**
	 * Is this the package that was looked at when the days of this version began? A maker can put out another one under the same number.
	 *
	 * @param array $x    kind, name, to, hole.
	 * @param int   $size Bytes of the package that was loaded now.
	 * @return bool False = its days begin again.
	 */
	public static function same_package( $x, $size ) {
		$was = self::noted( $x, 'size' );
		if ( ! $was || $was === $size ) {
			return true;
		}
		self::note( $x, array( 'size' => $size, 'again' => time() ) );
		return ! empty( $x['hole'] ); // Closing a hole does not wait for any days.
	}

	/**
	 * What the package said about the plugins around it, or remember it. It counts as long as they are the same ones.
	 *
	 * @param array       $x   kind, name, to.
	 * @param string|null $why Remember this.
	 * @return string Empty = nothing.
	 */
	public static function told( $x, $why = null ) {
		$now = md5( (string) wp_json_encode( array( get_option( 'active_plugins', array() ), defined( 'WC_VERSION' ) ? WC_VERSION : '' ) ) );
		if ( null !== $why ) {
			self::note( $x, array( 'unfit' => $why, 'around' => $now ) );
			return $why;
		}
		return self::noted( $x, 'around' ) === $now ? (string) self::noted( $x, 'unfit' ) : '';
	}

	/**
	 * Does an update come from wordpress.org, and is the installed plugin from there too? Three must say so: the address of the package,
	 * wordpress.org when GuardNgin asked it about this plugin, and the installed files. Another plugin can put any offer into the list of
	 * WordPress, and WordPress makes an offer for every folder with the name of a plugin of wordpress.org.
	 *
	 * @param string     $kind  plugin or theme.
	 * @param array      $offer Offer of WordPress.
	 * @param array|null $org   Kept answer of wordpress.org about the plugin.
	 * @param array|null $same  From GuardNgin_Update_Same::kept().
	 * @return string home, other, unasked (nobody has asked or compared yet), or a key of GuardNgin_Update_Same::WHY.
	 */
	private static function source( $kind, $offer, $org, $same ) {
		if ( empty( $offer['package'] ) || ! self::is_home( $offer['package'] ) ) {
			return 'other';
		}
		if ( 'theme' === $kind ) {
			return isset( $offer['url'] ) && 0 === strpos( (string) $offer['url'], 'https://wordpress.org/themes/' ) ? 'theme' : 'other';
		}
		if ( ! isset( $offer['id'] ) || 0 !== strpos( (string) $offer['id'], 'w.org/plugins/' ) ) {
			return 'other';
		}
		if ( $same && isset( GuardNgin_Update_Same::WHY[ $same['how'] ] ) ) {
			return $same['how'];
		}
		if ( $org && 'open' !== $org['state'] && $org['time'] >= time() - GuardNgin_Holes::OLD_ORG ) {
			return 'other';
		}
		return $org && $same && 'same' === $same['how'] && $org['time'] >= time() - GuardNgin_Holes::OLD_ORG ? 'home' : 'unasked';
	}

	/**
	 * Why does this version not fit the other plugins?
	 *
	 * @param string $folder Folder of the plugin.
	 * @param string $to     New version.
	 * @param mixed  $needs  Plugins that it needs, by folder.
	 * @param bool   $hole   Does it close a known hole? Then it is not enough that somebody has not tested something.
	 * @return string End of a sentence. Empty = it fits, as far as anybody says.
	 */
	public static function unfit( $folder, $to, $needs, $hole = false ) {
		$on   = array_map( 'dirname', array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() ) );
		$miss = array_diff( array_filter( array_map( 'trim', is_array( $needs ) ? $needs : explode( ',', (string) $needs ) ) ), $on );
		if ( $miss ) {
			return 'version ' . $to . ' needs another plugin that is not switched on here: ' . GuardNgin_Tools::join( array_values( $miss ), 5 );
		}
		if ( 'woocommerce' !== $folder || $hole ) {
			return '';
		}
		$old = array();
		foreach ( GuardNgin_Sight::plugins() as $file => $p ) {
			if ( ! in_array( dirname( $file ), $on, true ) || 'woocommerce' === dirname( $file ) || '.' === dirname( $file ) ) {
				continue;
			}
			$head = get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'tested' => 'WC tested up to' ) );
			if ( (int) $head['tested'] && (int) $head['tested'] < (int) $to ) {
				$old[] = wp_strip_all_tags( $p['Name'] );
			}
		}
		return $old ? 'these plugins were not tested with WooCommerce ' . (int) $to . ' by their makers: ' . GuardNgin_Tools::join( $old, 8 ) : '';
	}

	/**
	 * Since when is this version known? wordpress.org says when it was changed there the last time, also when the same number was put
	 * out a second time. For all others the first day on which this website saw it.
	 *
	 * @param string     $key Kind:name.
	 * @param string     $to  Version.
	 * @param array|null $org Kept answer of wordpress.org about the plugin.
	 * @return int
	 */
	public static function since( $key, $to, $org ) {
		$seen = get_option( self::SEEN, array() );
		$time = isset( $seen[ $key ]['version'] ) && $seen[ $key ]['version'] === $to ? (int) $seen[ $key ]['time'] : time();
		$time = $org && 'open' === $org['state'] && $org['version'] === $to && $org['changed'] > 0 ? min( time(), $org['changed'] ) : $time;
		return isset( $seen[ $key ]['again'] ) && $seen[ $key ]['version'] === $to ? max( $time, (int) $seen[ $key ]['again'] ) : $time;
	}

	/**
	 * Everything that has a newer version, with what happens to it. The most dangerous first, then the oldest.
	 *
	 * @return array Each with kind, name, title, from, to, hole, danger, since, and how, why, from of decide() as how, why, start.
	 */
	public static function all() {
		$site  = self::site();
		$holes = array();
		$bads  = GuardNgin_Update::bads();
		$kept  = GuardNgin_Holes::kept();
		foreach ( GuardNgin_Holes::compare() as $x ) {
			if ( 'hit' === $x['state'] && 'core' !== $x['kind'] ) {
				$holes[ $x['kind'] . '/' . $x['slug'] ] = $x;
			}
		}
		$out = array();
		foreach ( array( 'plugin', 'theme' ) as $kind ) {
			$all = get_site_transient( 'update_' . $kind . 's' );
			foreach ( isset( $all->response ) ? (array) $all->response : array() as $name => $raw ) {
				$offer = GuardNgin_Update::offer( $kind, $name );
				$alone = ! $offer && 'plugin' === $kind && '.' === dirname( $name ) && is_file( WP_PLUGIN_DIR . '/' . $name );
				if ( $alone ) {
					$head  = get_file_data( WP_PLUGIN_DIR . '/' . $name, array( 'name' => 'Plugin Name', 'version' => 'Version' ) );
					$offer = array( 'title' => wp_strip_all_tags( $head['name'] ), 'from' => $head['version'], 'to' => isset( ( (array) $raw )['new_version'] ) ? (string) ( (array) $raw )['new_version'] : '', 'package' => 'x', 'active' => GuardNgin_Window::is_on( $name ), 'needs' => '', 'php' => '' );
				}
				if ( ! $offer || ! GuardNgin_Holes::cmp( $offer['to'], $offer['from'], 'gt' ) ) {
					continue;
				}
				$folder = $alone ? basename( $name, '.php' ) : ( 'plugin' === $kind ? dirname( $name ) : $name );
				$slug   = 'plugin' === $kind && ! empty( ( (array) $raw )['slug'] ) ? ( (array) $raw )['slug'] : $folder;
				$hole   = null;
				foreach ( array( $slug, $folder ) as $s ) {
					$hole = $hole ? $hole : ( isset( $holes[ $kind . '/' . strtolower( $s ) ] ) ? $holes[ $kind . '/' . strtolower( $s ) ] : null );
				}
				$closes = $hole && '' !== $hole['fix'] && GuardNgin_Holes::cmp( $offer['to'], $hole['fix'], $hole['after'] ? 'gt' : 'ge' );
				$org    = 'plugin' === $kind && isset( $kept[ 'org/' . strtolower( $slug ) ] ) ? $kept[ 'org/' . strtolower( $slug ) ] : null;
				$goal   = ! empty( $offer['goal'] ); // lane 157: the version for a known hole.
				$since  = $goal ? GuardNgin_Update_Holes::since( $name, $offer['from'] ) : self::since( $kind . ':' . $name, $offer['to'], $org );
				$bad    = GuardNgin_Update::is_bad( $kind, $name, $offer['to'] );
				// The same number was put out again: another try. wordpress.org says that only about its newest version.
				$bad    = $bad && $org && isset( $org['version'] ) && $org['version'] === $offer['to'] && self::since( $kind . ':' . $name, $offer['to'], $org ) > $bad['time'] ? null : $bad;
				$same   = 'plugin' === $kind ? GuardNgin_Update_Same::kept( $name, $offer['from'] ) : null;
				$tried  = isset( $bads[ $kind . ':' . $name ] ) ? $bads[ $kind . ':' . $name ] : array();
				$late   = isset( $tried['later'] ) && isset( self::LATER[ $tried['later'] ] ) ? self::LATER[ $tried['later'] ] : 'it could not be installed in the last night, GuardNgin tries once more';
				$wait   = isset( $tried['version'], $tried['time'] ) && $tried['version'] === $offer['to'] && $tried['time'] > time() - 12 * HOUR_IN_SECONDS;
				if ( isset( $tried['version'], $tried['later'] ) && $tried['version'] === $offer['to'] && 'large' === $tried['later'] ) { // lane 157: until there is a new backup.
					$wait = GuardNgin_Backup_Known::last_sure() < time() - DAY_IN_SECONDS;
				}
				$note   = self::told( array( 'kind' => $kind, 'name' => $name, 'to' => $offer['to'] ) );
				$maker  = 'plugin' === $kind && GuardNgin_Update_Holes::is_maker( $name, $offer['package'] ); // lane 157
				if ( $closes && ! isset( $site['holes'] ) ) {
					$site['holes'] = GuardNgin_Update_Holes::gate(); // Only asked when there is a hole.
				}
				$x      = array(
					'kind'    => $kind,
					'name'    => $name,
					'folder'  => $folder,
					'active'  => $offer['active'],
					'title'   => $offer['title'],
					'from'    => $offer['from'],
					'to'      => $offer['to'],
					'own'     => GUARDNGIN_BASENAME === $name,
					'vault'   => GuardNgin_Way_Home::is_vault( $name ), // lane less-notices.
					'alone'   => $alone,
					'source'  => $maker ? 'maker' : self::source( $kind, (array) $raw, $org, $same ),
					'what'    => $same ? $same['what'] : '',
					'others'  => isset( $same['others'] ) ? $same['others'] : '', // join 1.7.0.
					'unfit'   => '' !== $note ? $note : self::unfit( $folder, $offer['to'], isset( ( (array) $raw )['requires_plugins'] ) ? ( (array) $raw )['requires_plugins'] : array(), $closes ),
					'paid'    => '' === $offer['package'],
					'refused' => '' === $offer['package'] ? '' : GuardNgin_Update::misfit( $offer ),
					'bad'     => $bad ? $bad['why'] : '',
					'slow'    => $bad && ! empty( $bad['slow'] ) && $bad['tries'] < 99 ? $bad['time'] + WEEK_IN_SECONDS : 0, // join 1.7.0: it waits until then.
					'tried'   => $wait ? $late : '',
					'unready' => isset( $tried['version'], $tried['unready'] ) && $tried['version'] === $offer['to'] && $tried['tries'] < 99 ? $tried['unready'] : 0, // lane 157.
					'hole'    => $closes,
					'closes'  => $closes ? $hole['slug'] : '',
					'danger'  => $closes ? $hole['danger'] : 0,
					'goes'    => $closes && 'plugin' === $kind && GuardNgin_Goes::soon( $name ), // join holes
					'goal'    => $closes && 'plugin' === $kind ? GuardNgin_Update_Holes::state( $name, $hole ) : '',
					'older'   => $closes && 'plugin' === $kind && ! $alone ? GuardNgin_Update_Holes::older( $name, $offer['from'] ) : '', // join holes
					'since'   => $since,
				);
				$d      = self::decide( $x, $site );
				$out[]  = array( 'how' => $d['how'], 'why' => $d['why'], 'start' => $d['from'] ) + $x;
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( $b['hole'], $b['danger'], $a['since'], $a['name'] ) <=> array( $a['hole'], $a['danger'], $b['since'], $b['name'] );
			}
		);
		return GuardNgin_Update_Holes::nights( $out ); // lane 157.
	}

	/**
	 * The next update for this night.
	 *
	 * @return array|null
	 */
	public static function next() {
		$last = null;
		foreach ( self::is_on() || GuardNgin_Update_Holes::at_work() || self::has_vault() ? self::all() : array() as $x ) {
			if ( 'auto' !== $x['how'] ) {
				continue;
			}
			if ( ! GuardNgin_Update_Rocket::is( $x ) ) {
				return $x;
			}
			$last = $x; // lane 157: WP Rocket comes last in a night, because all saved pages are made new after it.
		}
		return $last;
	}

	/**
	 * What would install the same things at any time, without a way back? WordPress is asked itself, so it also counts when another
	 * plugin or wp-config.php decides it.
	 *
	 * @return array plugins and themes that WordPress has on its list: kind:name => title. forced: the same, by somebody else.
	 */
	public static function others() {
		$out = array( 'list' => array(), 'forced' => array() );
		class_exists( 'WP_Automatic_Updater' ) || require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ( new WP_Automatic_Updater() )->is_disabled() ) {
			return $out;
		}
		foreach ( array( 'plugin', 'theme' ) as $kind ) {
			$list = (array) get_site_option( 'auto_update_' . $kind . 's', array() );
			$all  = get_site_transient( 'update_' . $kind . 's' );
			$all  = ( isset( $all->response ) ? (array) $all->response : array() ) + ( isset( $all->no_update ) ? (array) $all->no_update : array() );
			foreach ( $all as $name => $item ) {
				if ( in_array( $name, GuardNgin_Way_Home::OWN, true ) ) {
					continue;
				}
				$on    = in_array( $name, $list, true );
				$is    = (bool) apply_filters( 'auto_update_' . $kind, $on, (object) $item ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
				$offer = $is ? GuardNgin_Update::offer( $kind, $name ) : null;
				if ( $offer ) {
					$out[ $on ? 'list' : 'forced' ][ $kind . ':' . $name ] = $offer['title'];
				}
			}
		}
		return $out;
	}

	/**
	 * Only GuardNgin updates from now on: a person clicked. The two lists of WordPress are kept, for the way back.
	 *
	 * @param bool $alone False = the lists come back.
	 * @return bool
	 */
	public static function alone( $alone ) {
		$all  = self::settings();
		$kept = isset( $all['lists'] ) ? (array) $all['lists'] : array();
		$ok   = true;
		foreach ( array( 'auto_update_plugins', 'auto_update_themes' ) as $name ) {
			$now  = (array) get_site_option( $name, array() );
			$own  = array_values( array_intersect( $now, GuardNgin_Way_Home::OWN ) );
			$was  = isset( $kept[ $name ] ) ? (array) $kept[ $name ] : array();
			$next = $alone ? $own : array_values( array_unique( array_merge( $now, $was ) ) );
			if ( $alone ) {
				$kept[ $name ] = array_values( array_unique( array_merge( $was, array_diff( $now, $own ) ) ) );
			}
			update_site_option( $name, $next );
			$ok = array_values( (array) get_site_option( $name, array() ) ) === $next && $ok;
		}
		$all['lists'] = $alone ? $kept : array();
		update_option( self::OPTION, $all, false );
		GuardNgin_Events::add( 'update', 'updates:alone', 'info', $alone ? 'The automatic updates of WordPress for plugins and themes are off, only GuardNgin installs them' : 'The automatic updates of WordPress for plugins and themes are as before', array() );
		return $ok;
	}
}
