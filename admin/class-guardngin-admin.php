<?php
/**
 * The page in wp-admin: dashboard and history.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-ui.php';

/**
 * Class GuardNgin_Admin
 */
class GuardNgin_Admin {

	const PAGE  = GuardNgin_UI::MENU;
	const NONCE = 'guardngin_admin';

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'dashboard' => 'Dashboard', 'history' => 'History', 'emergency' => 'Emergency' /* lane 170 */ ) as $tab => $title ) {
			GuardNgin_UI::add( $tab, array( 'title' => $title, 'wide' => true, 'cap' => GuardNgin_Settings::cap(), 'show' => static function () use ( $tab ) {
				require GUARDNGIN_DIR . 'admin/tab-' . $tab . '.php';
			} ) );
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . GUARDNGIN_BASENAME, array( __CLASS__, 'link' ) );
		foreach ( array( 'check', 'fixes', 'finish', 'fix', 'undo', 'ignore', 'know', 'knowall', 'known', 'dropnames', 'repaired', 'formask', 'formtest', 'formauto', 'law', 'meant', 'pictures', 'progress', 'update' ) as $name ) { // update: lane 157
			add_action( 'wp_ajax_guardngin_' . $name, array( __CLASS__, 'ajax_' . $name ) );
		}
		// lane clean-progress
		add_action( 'wp_ajax_guardngin_running', array( __CLASS__, 'ajax_running' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row' ), 10, 2 );
		add_action( 'wp_ajax_guardngin_space', array( __CLASS__, 'ajax_space' ) ); // lane backup.
		// lane quiet
		add_action( 'wp_ajax_guardngin_again', array( __CLASS__, 'ajax_again' ) );
		add_action( 'wp_ajax_guardngin_contact', array( __CLASS__, 'ajax_contact' ) ); // lane maintenance
		// lane 170
		add_action( 'wp_ajax_guardngin_suspect', array( __CLASS__, 'ajax_suspect' ) );
		add_action( 'wp_ajax_guardngin_maintenance', array( __CLASS__, 'ajax_maintenance' ) );
		// The website tells the command line which PHP it uses. Needs a key that works once.
		add_action( 'wp_ajax_nopriv_guardngin_php', array( __CLASS__, 'php_values' ) );
		add_action( 'wp_ajax_guardngin_php', array( __CLASS__, 'php_values' ) );
	}

	/** The checks and the dashboard, only when somebody looks at them. The page Redirects has the menu of the dashboard. */
	public static function load() {
		guardngin_load_checks();
		require_once GUARDNGIN_DIR . 'includes/class-guardngin-words.php';
		require_once __DIR__ . '/class-guardngin-board.php';
	}

	/** Answer for GuardNgin_Check_Php::web_values(). */
	public static function php_values() {
		guardngin_load_checks();
		call_user_func( array( GuardNgin_Runner::load( 'php' ), 'answer' ) );
	}

	/** Menu: between Plugins (65) and Users (70). */
	public static function menu() {
		add_menu_page( 'GuardNgin', 'GuardNgin', GuardNgin_Settings::cap(), self::PAGE, array( __CLASS__, 'page' ), GuardNgin_UI::icon(), 66 );
		GuardNgin_UI::menu();
	}

	/**
	 * Link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Dashboard</a>' );
		return $links;
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		return admin_url( 'admin.php?page=' . self::PAGE . ( $tab ? '&tab=' . $tab : '' ) );
	}

	/**
	 * The style on every page under GuardNgin, the script and the rest on this page only.
	 *
	 * @param string $hook Screen.
	 */
	public static function assets( $hook ) {
		if ( ! GuardNgin_UI::is_ours( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'guardngin-ui', GUARDNGIN_URL . 'assets/ui.css', array(), GUARDNGIN_VERSION );
		wp_enqueue_script( 'guardngin-pop', GUARDNGIN_URL . 'assets/pop.js', array(), GUARDNGIN_VERSION, true ); // The scripts of all pages ask with it.
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		self::load();
		wp_enqueue_style( 'guardngin', GUARDNGIN_URL . 'assets/admin.css', array( 'guardngin-ui' ), GUARDNGIN_VERSION );
		wp_enqueue_script( 'guardngin', GUARDNGIN_URL . 'assets/admin.js', array( 'guardngin-pop' ), GUARDNGIN_VERSION, true );
		$names = array();
		foreach ( array_keys( GuardNgin_Runner::modules() ) as $id ) {
			$names[ $id ] = GuardNgin_Words::area( $id );
		}
		wp_localize_script( 'guardngin', 'guardngin', array( 'going' => GuardNgin_Board::GOING, 'fixing' => GuardNgin_Board::FIXING, /* lane 155 */ 'ending' => GuardNgin_Board::ENDING, 'run' => array( 'card' => GuardNgin_Board::running(), 'now' => GuardNgin_Board::turn( true ), 'wait' => GuardNgin_Board::turn( false ) ), /* lane look156 */ 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ), 'modules' => $names, 'clock' => GuardNgin_UI::ic( 'checks', 56 ), 'was' => GuardNgin_UI::state( 'open', 'Was good' ), 'again' => GuardNgin_Again::open( GuardNgin_Again::FRESH ) ? '1' : '' ) );
	}

	/** Stop when this is not an administrator who clicked on this page. */
	private static function allowed() {
		// Only POST: an address in a link or a picture must never do something, also not with a right key in it.
		$post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		if ( ! $post || ! GuardNgin_Settings::may_change() || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( 'Not allowed. Load the page again.', 403 );
		}
		self::load();
	}

	/**
	 * Text from the request.
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private static function post( $key ) {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- after allowed().
	}

	/**
	 * Get the lock and start the clock, or tell the page to try again in a moment.
	 *
	 * @return string Lock.
	 */
	private static function begin() {
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_send_json_success( array( 'busy' => true ) );
		}
		if ( ! GuardNgin_Pace::settle() ) { // lane gentle
			GuardNgin_Lock::give( $lock );
			wp_send_json_success( array( 'busy' => true ) );
		}
		GuardNgin_Job::clock();
		return $lock;
	}

	/**
	 * Give the lock back and answer with the dashboard as it is now.
	 *
	 * @param string $lock Lock.
	 * @param array  $data Answer.
	 */
	private static function done( $lock, $data ) {
		GuardNgin_Lock::give( $lock );
		if ( isset( $data['message'] ) ) {
			$data['message'] = GuardNgin_Words::plain( $data['message'] );
		}
		wp_send_json_success( $data + array( 'html' => GuardNgin_Board::board( sanitize_key( self::post( 'place' ) ) ) ) );
	}

	/** A piece of one module. The page asks again until it is done. */
	public static function ajax_check() {
		self::allowed();
		$id                    = self::post( 'module' );
		list( $module, $only ) = GuardNgin_Runner::split( $id ); // lane loader: after Undo in History only one step.
		if ( ! isset( GuardNgin_Runner::modules()[ $module ] ) || ( $only && array_diff( $only, GuardNgin_Runner::steps( $module ) ) ) ) {
			wp_send_json_error( 'Unknown module.', 400 );
		}
		$lock = self::begin();
		if ( self::post( 'start' ) ) {
			GuardNgin_Job::clear( $id );
		}
		GuardNgin_Runner::$asked = '' === self::post( 'behind' ); // join holes
		if ( ! GuardNgin_Runner::slice( $id ) ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_success( array( 'more' => true ) );
		}
		self::done( $lock, array() );
	}

	/**
	 * One automatic fix. The page asks again until nothing is left, and checks the modules again. With a module: only what
	 * this card needs.
	 */
	public static function ajax_fixes() {
		self::allowed();
		$id = self::post( 'module' );
		if ( $id && ! isset( GuardNgin_Runner::modules()[ $id ] ) ) {
			wp_send_json_error( 'Unknown module.', 400 );
		}
		$lock  = self::begin();
		$again = GuardNgin_Fixes::next( $id );
		if ( 'updates' === $id && null === $again ) {
			GuardNgin_Goes::after_check(); // join holes: the check of this card alone ends here.
		}
		$names = array();
		foreach ( (array) $again as $part ) {
			$names[] = GuardNgin_Runner::split( $part )[0];
		}
		$data = array( 'more' => null !== $again, 'again' => $names );
		if ( ! $id ) {
			$data['done'] = GuardNgin_Fixes::did(); // lane 155
		} else {
			$log = GuardNgin_Fixes::log();
			if ( $data['more'] && ! GuardNgin_Fixes::$fresh && end( $log )['ok'] && empty( end( $log )['quiet'] ) ) {
				$data['message'] = 'Fixed by itself: ' . end( $log )['message'];
			}
		}
		self::done( $lock, $data );
	}

	/** End of a round from the page. It says which modules did not finish. */
	public static function ajax_finish() {
		self::allowed();
		$lock  = self::begin();
		$fixes = GuardNgin_Fixes::since();
		GuardNgin_Runner::finish( '', array_values( array_intersect( array_keys( GuardNgin_Runner::modules() ), explode( ',', self::post( 'left' ) ) ) ) );
		self::done( $lock, array( 'fixes' => implode( ' ', wp_list_pluck( wp_list_filter( $fixes, array( 'ok' => true ) ), 'message' ) ) ) );
	}

	/** Somebody has opened the page: look again at the open points that are older than some minutes. */
	public static function ajax_again() {
		self::allowed();
		$lock = self::begin();
		if ( is_array( GuardNgin_Lock::fresh( GuardNgin_Runner::ROUND ) ) ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_success( array( 'more' => false ) ); // The round looks at everything.
		}
		$was  = GuardNgin_Again::mark();
		$more = GuardNgin_Again::look( GuardNgin_Again::FRESH );
		GuardNgin_Job::clock( null );
		if ( ! $more ) {
			GuardNgin_Again::plan();
		}
		if ( GuardNgin_Again::mark() === $was ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_success( array( 'more' => $more ) );
		}
		self::done( $lock, array( 'more' => $more ) );
	}

	/** One fix. The page asks again until it is done, and then checks the module again. */
	public static function ajax_fix() {
		self::allowed();
		$lock = self::begin();
		$fix  = self::post( 'fix' );
		GuardNgin_Found_Image::$seen = self::post( 'item' ); // lane lost: the image that stands beside the button, and no other one.
		$r    = GuardNgin_Fixes::apply( $fix );
		if ( $r['ok'] && 'aios-keys' === $fix ) {
			// The login of this page is over, and its next request would be refused. So its point is checked here.
			GuardNgin_Runner::slice( 'security:aios' );
			self::done( $lock, array( 'message' => $r['message'], 'login' => true ) );
		}
		$fresh = ! empty( $r['fresh'] );
		$half  = ! empty( $r['half'] ) && ! GuardNgin_Standard::has( $fix ); // The page asks for the next step. The standard settings have a timer of their own.
		if ( $r['ok'] || ! empty( $r['half'] ) || $fresh ) {
			// With the line of History, so that the page can offer "Undo" at once. Not while a test in several requests goes on.
			$log  = GuardNgin_Fixes::log();
			$last = $log ? end( $log ) : array();
			$key  = $r['ok'] && $last && ! isset( $last['open'] ) /* lane memory: not tested yet */ && $fix === $last['fix'] && ! empty( GuardNgin_Fixes::all()[ $fix ]['undo'] ) ? $last['key'] : '';
			self::done( $lock, array( 'message' => $r['message'], 'key' => $key, 'more' => $half || $fresh, 'fresh' => $fresh ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( $r['message'] );
	}

	/** lane 157: an update with a way back, or another button of the updates. The page asks again until it is done. */
	public static function ajax_update() {
		self::allowed();
		GuardNgin_Way_Home::load();
		$lock = self::begin();
		$what = self::post( 'item' );
		$r    = GuardNgin_Events::own(
			static function () use ( $what ) {
				return self::post( 'after' ) ? GuardNgin_Update_Points::after( $what ) : GuardNgin_Update_Points::press( $what );
			},
			'update'
		);
		if ( null === $r ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_success( array( 'busy' => true ) );
		}
		// The points say what is true now, also when it did not work.
		GuardNgin_Job::clock();
		GuardNgin_Update_Points::forget();
		GuardNgin_Runner::slice( 'updates:compare' );
		GuardNgin_Runner::slice( 'updates:holes' );
		if ( $r['ok'] ) {
			self::done( $lock, array( 'message' => $r['message'] ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( GuardNgin_Words::plain( $r['message'] ) );
	}

	/** Undo. */
	public static function ajax_undo() {
		self::allowed();
		$lock = self::begin();
		$was  = GuardNgin_Suspect::since(); // lane 170
		$r    = GuardNgin_Fixes::undo( self::post( 'key' ) );
		if ( $was && ! GuardNgin_Suspect::since() && isset( GuardNgin_Runner::results()['security'] ) ) {
			GuardNgin_Runner::slice( 'security:suspect' );
		}
		if ( $r['ok'] && ! empty( $r['now'] ) && self::post( 'place' ) ) {
			self::done( $lock, array( 'message' => $r['message'], 'now' => true ) ); // lane kill: nothing to check, see changes().
		}
		GuardNgin_Lock::give( $lock );
		$r['ok'] ? wp_send_json_success( array( 'message' => $r['message'], 'part' => GuardNgin_Fixes::part( self::post( 'key' ) ) ) + GuardNgin_Works::undone( self::post( 'key' ), self::post( 'place' ) ) /* lane clean-progress */ ) : wp_send_json_error( $r['message'] );
	}

	/** lane 170: the button "I think this website was hacked". */
	public static function ajax_suspect() {
		self::allowed();
		$lock = self::begin();
		$open = 'open' === self::post( 'to' );
		$rest = $open ? 0 : GuardNgin_Suspect::rests();
		if ( $rest ) {
			GuardNgin_Lock::give( $lock );
			$rest = (int) ceil( $rest / MINUTE_IN_SECONDS );
			wp_send_json_error( 'Everybody was logged out some minutes ago. You can do it again in ' . $rest . ( 1 === $rest ? ' minute.' : ' minutes.' ) );
		}
		$work = $open ? '' : GuardNgin_Suspect::waits(); // join 1.7.0
		if ( '' !== $work ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_error( $work . ' That ends in some minutes, and nobody was logged out yet. Click again then. You can change the passwords of the administrators now.' );
		}
		// The logins end before anything else is written. So when PHP is killed later, no old login works any more.
		$open || GuardNgin_Suspect::end_logins();
		$r = $open ? GuardNgin_Suspect::reopen() : GuardNgin_Fixes::apply( 'suspect' );
		if ( isset( GuardNgin_Runner::results()['security'] ) ) {
			GuardNgin_Runner::slice( 'security:suspect' );
		}
		GuardNgin_Lock::give( $lock );
		if ( $open && $r['ok'] ) {
			wp_send_json_success( array( 'message' => $r['message'], 'part' => self::emergency() ) );
		}
		// The login of this page is over: its other buttons would be refused.
		// join 1.7.0: the part says all of it, so the message below only the first sentence.
		$r['ok'] ? wp_send_json_success( array( 'message' => 'Everybody is logged out.', 'login' => true, 'part' => '<div id="gn-news" class="gn-card gn-box"><p><b>Done.</b> ' . esc_html( $r['message'] ) . '</p><p>If the login asks for a second code, wait for a new one: each code works only once.</p><p><a class="gn-btn gn-main" href="' . esc_url( wp_login_url( self::url( 'emergency' ) ) ) . '">Log in again</a></p></div>' ) ) : wp_send_json_error( $r['message'] );
	}

	/** lane 170: the maintenance page. to = hours, 0 = off. */
	public static function ajax_maintenance() {
		self::allowed();
		$lock  = self::begin();
		$hours = (int) self::post( 'to' );
		$r     = $hours ? GuardNgin_Maintenance::on( $hours ) : GuardNgin_Maintenance::off();
		GuardNgin_Lock::give( $lock );
		if ( ! $r['ok'] ) {
			wp_send_json_error( $r['message'] );
		}
		wp_send_json_success( array( 'message' => $r['message'], 'part' => self::emergency() ) );
	}

	/** lane 170: the page Emergency as it is now. @return string HTML. */
	private static function emergency() {
		ob_start();
		require GUARDNGIN_DIR . 'admin/tab-emergency.php';
		return ob_get_clean();
	}

	/** The question before a test: the add-ons as they are at this moment, not at the last check. */
	public static function ajax_formask() {
		self::allowed();
		$text = call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'warning' ), (int) self::post( 'form' ), '' !== self::post( 'every' ) );
		$text ? wp_send_json_success( array( 'message' => $text ) ) : wp_send_json_error( 'This form does not exist any more. Check again.' );
	}

	/** Send the test of one form now. With "every" it is also the click that the automatic test waits for. */
	public static function ajax_formtest() {
		self::allowed();
		$lock  = self::begin();
		$form  = (int) self::post( 'form' );
		$every = '' !== self::post( 'every' );
		$item  = GuardNgin_Events::own(
			static function () use ( $form, $every ) {
				$every && call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'automate' ), $form, true );
				return call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'send' ), $form );
			},
			'form test'
		);
		if ( $item ) {
			GuardNgin_Runner::replace( 'forms', $item );
			$every && GuardNgin_Runner::slice( 'forms:divi' ); // The other forms do not wait any more.
			self::done( $lock, array( 'message' => $item['title'] . '. ' . $item['detail'] ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( 'This form is on no page.' );
	}

	/** Switch the automatic test of one form on or off. */
	public static function ajax_formauto() {
		self::allowed();
		$lock = self::begin();
		$item = call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'automate' ), (int) self::post( 'form' ), 'on' === self::post( 'to' ) );
		if ( $item ) {
			GuardNgin_Runner::replace( 'forms', $item );
			self::done( $lock, array( 'message' => 'on' === self::post( 'to' ) ? 'This form is tested by itself from now on.' : 'This form is not tested by itself any more.' ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( 'Not possible for this form as it is now. Send a test first, then check again.' );
	}

	/** The rest of the small copies of pictures now, or not any more. The work itself is done by the timer, also when the page is closed. */
	public static function ajax_pictures() {
		self::allowed();
		if ( 'start' !== self::post( 'to' ) ) {
			// Without the lock: the part that works now must not make a person wait.
			GuardNgin_Pictures_Now::stop();
			self::done( '', array( 'message' => 'Stopped. The rest comes by itself at night.' ) );
		}
		$lock = self::begin();
		if ( ! GuardNgin_Pictures_Now::may() ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_error( 'Not possible here at the moment. Check the area Images again.' );
		}
		GuardNgin_Pictures_Now::is_on() || GuardNgin_Pictures_Now::start();
		GuardNgin_Lock::give( $lock );
		GuardNgin_Pictures_Now::push();
		self::done( '', array() );
	}

	/** How far the pictures are, or a check that runs by itself, while the page is open and the work goes on. It changes nothing. */
	public static function ajax_progress() {
		self::allowed();
		// lane look156
		if ( 'overview' === self::post( 'place' ) ) {
			$run = GuardNgin_Board::run();
			wp_send_json_success( $run ? array( 'run' => $run ) : array( 'html' => GuardNgin_Board::board( 'overview' ) ) );
		}
		GuardNgin_Pictures_Now::is_on() && GuardNgin_Pictures_Now::push();
		wp_send_json_success( array( 'card' => GuardNgin_Board::pictures() ) );
	}

	/** lane clean-progress: how far is the deletion that this page shows? */
	public static function ajax_running() {
		self::allowed();
		$board = '' !== self::post( 'place' );
		GuardNgin_Clean_Now::push();
		$news         = GuardNgin_Works::news( self::post( 'works' ), $board );
		$news['html'] = $news['board'] ? GuardNgin_Board::board( self::post( 'place' ) ) : '';
		$news['end']  = implode( ' ', $news['end'] );
		unset( $news['board'] );
		wp_send_json_success( $news );
	}

	/**
	 * lane clean-progress: the list of plugins of WordPress. Nothing is loaded for it while nothing is at work.
	 *
	 * @param array  $meta Words under the description of a plugin.
	 * @param string $file Its file.
	 * @return array
	 */
	public static function plugin_row( $meta, $file ) {
		if ( ! get_option( GuardNgin_Clean_Timer::AT ) ) {
			return $meta;
		}
		guardngin_load_checks();
		return GuardNgin_Clean_Now::plugin( (array) $meta, $file );
	}

	/** lane maintenance: the numbers on the page for updates. */
	public static function ajax_contact() {
		self::allowed();
		$lock = self::begin();
		$r    = GuardNgin_Maintenance::fill( array( 'phone' => self::post( 'phone' ), 'whatsapp' => self::post( 'whatsapp' ) ) );
		if ( $r['ok'] ) {
			GuardNgin_Runner::slice( 'updates:update_page' );
			self::done( $lock, array( 'message' => $r['message'] ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( $r['message'] );
	}

	/** Ignore a point, or look at it again. */
	public static function ajax_ignore() {
		self::allowed();
		// lane connect: only what the person saw, see GuardNgin_Ignored.
		$lock = self::begin();
		$r    = GuardNgin_Ignored::press( self::post( 'module' ), sanitize_key( self::post( 'item' ) ), sanitize_key( self::post( 'key' ) ), self::post( 'to' ) );
		if ( $r['ok'] ) {
			self::done( $lock, array( 'message' => $r['message'] ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( $r['message'] );
	}

	/** A person knows this administrator. */
	public static function ajax_know() {
		self::allowed();
		self::changes( 'know', isset( $_POST['item'] ) && is_string( $_POST['item'] ) ? sanitize_user( wp_unslash( $_POST['item'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- after allowed().
	}

	/** A person knows all administrators from before version 1.3. */
	public static function ajax_knowall() {
		self::allowed();
		$names = isset( $_POST['item'] ) && is_string( $_POST['item'] ) ? json_decode( wp_unslash( $_POST['item'] ), true ) : null; // phpcs:ignore WordPress.Security -- after allowed(), compared with the names in the database.
		self::changes( 'know_all', is_array( $names ) ? $names : array() );
	}

	/** A person knows the changes that nobody made in WordPress. */
	public static function ajax_known() {
		self::allowed();
		self::changes( 'accept_changes', self::post( 'item' ) );
	}

	/** Names without an account go out of the list of known administrators. */
	public static function ajax_dropnames() {
		self::allowed();
		self::changes( 'drop_names' );
	}

	/** A person says that a sign is repaired which no check can look at again. The page checks the module again. */
	public static function ajax_repaired() {
		self::allowed();
		self::changes( 'repaired', self::post( 'module' ), sanitize_key( self::post( 'key' ) ), self::post( 'item' ) );
	}

	/** Lane law: a person says which country it is, or that a point of the law check is all right. */
	public static function ajax_law() {
		self::allowed();
		$lock = self::begin();
		$r    = GuardNgin_Law::answer( self::post( 'to' ), self::post( 'item' ), self::post( 'key' ), self::post( 'why' ) );
		if ( $r['ok'] ) {
			self::done( $lock, array( 'message' => $r['message'] ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( $r['message'] );
	}

	/** Lane backup: how much space the hosting account has, as it stands in cPanel. The page checks the module again. */
	public static function ajax_space() {
		self::allowed();
		$lock = self::begin();
		GuardNgin_Runner::load( 'backup' );
		$r = GuardNgin_Backup_Space::said( self::post( 'why' ) );
		GuardNgin_Lock::give( $lock );
		$r['ok'] ? wp_send_json_success( array( 'message' => $r['message'] ) ) : wp_send_json_error( $r['message'] );
	}

	/** Lane clean: old enquiries were deleted in Form Vault on purpose. The page checks the module again. */
	public static function ajax_meant() {
		self::allowed();
		$lock = self::begin();
		$r    = GuardNgin_Fixes::meant( sanitize_key( self::post( 'key' ) ), sanitize_key( self::post( 'item' ) ), self::post( 'why' ) );
		GuardNgin_Lock::give( $lock );
		$r['ok'] ? wp_send_json_success( array( 'message' => $r['message'], 'key' => $r['key'] ) ) : wp_send_json_error( $r['message'] );
	}

	/**
	 * Do something with a sign, and show the dashboard again. lane kill: now = the stored points say it already, so nobody waits for a
	 * check of the module.
	 *
	 * @param string $method   Function of GuardNgin_Fixes.
	 * @param string ...$more For that function.
	 */
	private static function changes( $method, ...$more ) {
		$lock = self::begin();
		$r    = GuardNgin_Fixes::$method( ...$more );
		if ( $r['ok'] ) {
			self::done( $lock, array( 'message' => $r['message'], 'now' => true ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( $r['message'] );
	}

	/** The page. */
	public static function page() {
		if ( ! GuardNgin_Settings::may_change() ) {
			return;
		}
		self::load();
		$tabs = GuardNgin_UI::pages();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a tab only.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';
		GuardNgin_UI::open( $tab );
		echo '<noscript><div class="gn-card gn-empty"><p>The buttons on this page need JavaScript. Please switch it on in your browser.</p></div></noscript>';
		call_user_func( $tabs[ $tab ]['show'] );
		GuardNgin_UI::close();
	}

	/**
	 * Sentence at the top.
	 *
	 * @return string HTML, escaped.
	 */
	public static function summary() {
		self::load();
		return GuardNgin_Board::summary();
	}

	/**
	 * One part of the website, with all its points.
	 *
	 * @param string $id Module.
	 * @return string HTML, escaped.
	 */
	public static function card( $id ) {
		self::load();
		return GuardNgin_Board::card( $id );
	}
}
