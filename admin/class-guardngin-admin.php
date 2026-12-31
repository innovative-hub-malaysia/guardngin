<?php
/**
 * The page in wp-admin: dashboard, settings, history.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Admin
 */
class GuardNgin_Admin {

	const PAGE  = 'guardngin';
	const NONCE = 'guardngin_admin';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_guardngin_save', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . GUARDNGIN_BASENAME, array( __CLASS__, 'link' ) );
		foreach ( array( 'check', 'fixes', 'finish', 'fix', 'undo', 'ignore', 'formask', 'formtest', 'formauto' ) as $name ) {
			add_action( 'wp_ajax_guardngin_' . $name, array( __CLASS__, 'ajax_' . $name ) );
		}
		// The website tells the command line which PHP it uses. Needs a key that works once.
		add_action( 'wp_ajax_nopriv_guardngin_php', array( __CLASS__, 'php_values' ) );
		add_action( 'wp_ajax_guardngin_php', array( __CLASS__, 'php_values' ) );
	}

	/** Answer for GuardNgin_Check_Php::web_values(). */
	public static function php_values() {
		guardngin_load_checks();
		call_user_func( array( GuardNgin_Runner::load( 'php' ), 'answer' ) );
	}

	/** Menu: between Plugins (65) and Users (70). */
	public static function menu() {
		add_menu_page( 'GuardNgin', 'GuardNgin', GuardNgin_Settings::cap(), self::PAGE, array( __CLASS__, 'page' ), 'dashicons-shield', 66 );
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
	 * Style and script, on this page only.
	 *
	 * @param string $hook Screen.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		guardngin_load_checks();
		wp_enqueue_style( 'guardngin', GUARDNGIN_URL . 'assets/admin.css', array(), GUARDNGIN_VERSION );
		wp_enqueue_script( 'guardngin', GUARDNGIN_URL . 'assets/admin.js', array(), GUARDNGIN_VERSION, true );
		wp_localize_script( 'guardngin', 'guardngin', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ), 'modules' => GuardNgin_Runner::modules() ) );
	}

	/** Stop when this is not an administrator who clicked on this page. */
	private static function allowed() {
		if ( ! GuardNgin_Settings::may_change() || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( 'Not allowed. Load the page again.', 403 );
		}
		guardngin_load_checks();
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
		GuardNgin_Job::clock();
		return $lock;
	}

	/**
	 * Give the lock back and answer.
	 *
	 * @param string $lock Lock.
	 * @param array  $data Answer.
	 */
	private static function done( $lock, $data ) {
		GuardNgin_Lock::give( $lock );
		wp_send_json_success( $data + array( 'summary' => self::summary(), 'tips' => self::tips() ) );
	}

	/** A piece of one module. The page asks again until it is done. */
	public static function ajax_check() {
		self::allowed();
		$id = self::post( 'module' );
		if ( ! isset( GuardNgin_Runner::modules()[ $id ] ) ) {
			wp_send_json_error( 'Unknown module.', 400 );
		}
		$lock = self::begin();
		if ( self::post( 'start' ) ) {
			GuardNgin_Job::clear( $id );
		}
		if ( ! GuardNgin_Runner::slice( $id ) ) {
			GuardNgin_Lock::give( $lock );
			wp_send_json_success( array( 'more' => true ) );
		}
		self::done( $lock, array( 'html' => self::card( $id ) ) );
	}

	/** One automatic fix. The page asks again until nothing is left, and checks the modules again. */
	public static function ajax_fixes() {
		self::allowed();
		$lock  = self::begin();
		$again = GuardNgin_Fixes::next();
		$names = array();
		foreach ( (array) $again as $part ) {
			$names[] = GuardNgin_Runner::split( $part )[0];
		}
		self::done( $lock, array( 'more' => null !== $again, 'again' => $names ) );
	}

	/** End of a round from the page. */
	public static function ajax_finish() {
		self::allowed();
		$lock  = self::begin();
		$fixes = GuardNgin_Fixes::since();
		GuardNgin_Runner::finish();
		self::done( $lock, array( 'html' => self::cards(), 'fixes' => implode( ' ', wp_list_pluck( wp_list_filter( $fixes, array( 'ok' => true ) ), 'message' ) ) ) );
	}

	/** One fix. The page checks the module again. */
	public static function ajax_fix() {
		self::allowed();
		$lock = self::begin();
		$r    = GuardNgin_Fixes::apply( self::post( 'fix' ) );
		if ( $r['ok'] ) {
			self::done( $lock, array( 'message' => $r['message'] ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( $r['message'] );
	}

	/** Undo. */
	public static function ajax_undo() {
		self::allowed();
		$lock = self::begin();
		$r    = GuardNgin_Fixes::undo( self::post( 'key' ) );
		GuardNgin_Lock::give( $lock );
		$r['ok'] ? wp_send_json_success( array( 'message' => $r['message'] ) ) : wp_send_json_error( $r['message'] );
	}

	/** The question before a test: the add-ons as they are at this moment, not at the last check. */
	public static function ajax_formask() {
		self::allowed();
		$text = call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'warning' ), (int) self::post( 'form' ) );
		$text ? wp_send_json_success( array( 'message' => $text ) ) : wp_send_json_error( 'This form does not exist any more. Check again.' );
	}

	/** Send the test of one form now. */
	public static function ajax_formtest() {
		self::allowed();
		$lock = self::begin();
		$item = call_user_func( array( GuardNgin_Runner::load( 'forms' ), 'send' ), (int) self::post( 'form' ) );
		if ( $item ) {
			GuardNgin_Runner::replace( 'forms', $item );
			self::done( $lock, array( 'message' => $item['title'] . '. ' . $item['detail'], 'html' => self::card( 'forms' ) ) );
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
			self::done( $lock, array( 'message' => 'on' === self::post( 'to' ) ? 'This form is tested by itself from now on.' : 'This form is not tested by itself any more.', 'html' => self::card( 'forms' ) ) );
		}
		GuardNgin_Lock::give( $lock );
		wp_send_json_error( 'Not possible for this form as it is now. Send a test first, then check again.' );
	}

	/** Ignore a point, or look at it again. */
	public static function ajax_ignore() {
		self::allowed();
		$item = sanitize_key( self::post( 'item' ) );
		$list = (array) GuardNgin_Settings::get( 'ignored' );
		$list = in_array( $item, $list, true ) ? array_diff( $list, array( $item ) ) : array_merge( $list, array( $item ) );
		GuardNgin_Settings::save( array( 'ignored' => $list ) );
		$id = self::post( 'module' );
		wp_send_json_success( array( 'html' => isset( GuardNgin_Runner::modules()[ $id ] ) ? self::card( $id ) : '', 'summary' => self::summary(), 'tips' => self::tips() ) );
	}

	/** Save the settings. */
	public static function save() {
		if ( ! GuardNgin_Settings::may_change() ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );
		$fix = isset( $_POST['auto_fix'] ) && is_array( $_POST['auto_fix'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['auto_fix'] ) ) : array();
		GuardNgin_Settings::save(
			array(
				'test_email'      => self::post( 'test_email' ),
				'alert_email'     => self::post( 'alert_email' ),
				'form_test'       => self::post( 'form_test' ),
				'test_phone'      => self::post( 'test_phone' ),
				'test_country'    => self::post( 'test_country' ),
				'auto_update'     => self::post( 'auto_update' ),
				'webp'            => self::post( 'webp' ),
				'shrink'          => self::post( 'shrink' ),
				'auto_fix'        => array_fill_keys( $fix, 1 ),
				'approved_admins' => explode( "\n", isset( $_POST['approved_admins'] ) ? sanitize_textarea_field( wp_unslash( $_POST['approved_admins'] ) ) : '' ),
			)
		);
		wp_safe_redirect( self::url( 'settings' ) . '&saved=1' );
		exit;
	}

	/** The page. */
	public static function page() {
		if ( ! GuardNgin_Settings::may_change() ) {
			return;
		}
		guardngin_load_checks();
		$tabs = array( 'dashboard' => 'Dashboard', 'settings' => 'Settings', 'history' => 'History' );
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a tab only.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';
		echo '<div class="wrap guardngin"><h1>GuardNgin</h1><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $id => $name ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $id === $tab ? ' nav-tab-active' : '', esc_url( self::url( $id ) ), esc_html( $name ) );
		}
		echo '</nav><div id="gn-message" role="status" aria-live="polite"></div>';
		require GUARDNGIN_DIR . 'admin/tab-' . $tab . '.php';
		echo '</div>';
	}

	/**
	 * Words for a status.
	 *
	 * @return array
	 */
	public static function words() {
		return array( 'ask' => 'Look', 'fix' => 'Fix', 'info' => 'Info', 'tip' => 'Idea', 'ok' => 'OK' );
	}

	/**
	 * Label of a point that cannot be solved inside WordPress.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function where( $i ) {
		$words = array( 'hosting' => 'Needs hosting access', 'dns' => 'Needs domain access' );
		return isset( $i['where'], $words[ $i['where'] ] ) ? ' <span class="gn-where">' . $words[ $i['where'] ] . '</span>' : '';
	}

	/**
	 * Numbers at the top.
	 *
	 * @return string HTML.
	 */
	public static function summary() {
		$all = GuardNgin_Runner::results();
		if ( ! $all ) {
			return '<strong>Not checked yet.</strong>';
		}
		$p    = GuardNgin_Runner::problems( $all );
		$tips = count( GuardNgin_Runner::tips( $all ) );
		$fix  = count( wp_list_filter( $p, array( 'status' => 'fix' ) ) );
		$out  = count( array_filter( array_column( $p, 'where' ) ) );
		$time = min( wp_list_pluck( $all, 'time' ) );
		return sprintf(
			'<strong>%s</strong> <span>%s%s%s</span>',
			$p ? esc_html( count( $p ) . ( 1 === count( $p ) ? ' point needs' : ' points need' ) . ' attention' ) : 'All good',
			$out ? esc_html( $out . ' of them ' . ( 1 === $out ? 'needs' : 'need' ) . ' hosting or domain access. ' ) : '',
			$fix ? esc_html( $fix . ' can be fixed with one click. ' ) : '',
			esc_html( ( $tips ? 'Recommendations for the client: ' . $tips . '. ' : '' ) . 'Oldest check: ' . wp_date( 'Y-m-d H:i', $time ) . '.' )
		);
	}

	/**
	 * Recommendations: a person asks the client. No button to do them.
	 *
	 * @return string HTML, escaped. Empty when there are none.
	 */
	public static function tips() {
		$tips = GuardNgin_Runner::tips( GuardNgin_Runner::results() );
		if ( ! $tips ) {
			return '';
		}
		$html = '<h2>Recommendations</h2><p class="description">These would change how the website looks or what it says. Ask the client first. GuardNgin never does them by itself.</p><ul>';
		foreach ( $tips as $i ) {
			$html .= '<li class="gn-item gn-tip" data-module="' . esc_attr( $i['module'] ) . '"><div><b>' . esc_html( $i['title'] ) . '</b><blockquote>' . esc_html( $i['say'] ) . '</blockquote>';
			$html .= '<p>' . esc_html( $i['detail'] ) . '</p><p class="gn-actions"><button type="button" class="button-link" data-do="ignore" data-item="' . esc_attr( $i['id'] ) . '">Ignore</button></p></div></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * All modules.
	 *
	 * @return string HTML.
	 */
	public static function cards() {
		$html = '';
		foreach ( array_keys( GuardNgin_Runner::modules() ) as $id ) {
			$html .= self::card( $id );
		}
		return $html;
	}

	/**
	 * One module.
	 *
	 * @param string $id Module.
	 * @return string HTML, escaped.
	 */
	public static function card( $id ) {
		$title   = GuardNgin_Runner::modules()[ $id ];
		$results = GuardNgin_Runner::results();
		$r       = isset( $results[ $id ] ) ? $results[ $id ] : null;
		$ignored = (array) GuardNgin_Settings::get( 'ignored' );
		$words   = self::words();
		$open    = $r ? GuardNgin_Runner::problems( array( $id => $r ) ) : array();
		$state   = ! $r ? 'none' : ( wp_list_filter( $open, array( 'status' => 'ask' ) ) ? 'ask' : ( $open ? 'fix' : 'ok' ) );
		$hidden  = 0;
		foreach ( $r ? $r['items'] : array() as $i ) {
			$hidden += in_array( $i['status'], array( 'fix', 'ask' ), true ) && in_array( $i['id'], $ignored, true ) ? 1 : 0;
		}
		$note    = ! $r ? 'not checked yet' : ( $open ? count( $open ) . ' to look at' : 'OK' . ( $hidden ? ', ' . $hidden . ' ignored' : '' ) );
		$html    = '<details class="gn-card gn-' . $state . '" data-module="' . esc_attr( $id ) . '"' . ( $open ? ' open' : '' ) . '><summary><span class="gn-name">' . esc_html( $title ) . '</span> <span class="gn-note">' . esc_html( $note ) . '</span></summary>';
		$html   .= '<p class="gn-tools"><button type="button" class="button button-small" data-do="check">Check again</button>' . ( $r ? ' ' . esc_html( wp_date( 'Y-m-d H:i', $r['time'] ) . ', ' . $r['seconds'] . ' s' . ( isset( $r['part'] ) ? '. Important points: ' . wp_date( 'Y-m-d H:i', $r['part'] ) : '' ) ) : '' ) . '</p>';
		if ( $r ) {
			$items = $r['items'];
			$order = array_flip( array_keys( $words ) );
			usort(
				$items,
				static function ( $a, $b ) use ( $order ) {
					return $order[ $a['status'] ] - $order[ $b['status'] ];
				}
			);
			$html .= '<ul>';
			foreach ( $items as $i ) {
				$skip = in_array( $i['id'], $ignored, true );
				if ( 'tip' === $i['status'] && ! $skip ) {
					continue;
				}
				$html .= '<li class="gn-item gn-' . esc_attr( $skip ? 'skip' : $i['status'] ) . '"><span class="gn-label">' . esc_html( $skip ? 'Ignored' : $words[ $i['status'] ] ) . '</span><div><b>' . esc_html( $i['title'] ) . '</b>' . self::where( $i );
				$html .= $i['detail'] ? '<p>' . esc_html( $i['detail'] ) . '</p>' : '';
				$html .= empty( $i['rule'] ) ? '' : '<details><summary>The rule for .htaccess</summary><pre>' . esc_html( $i['rule'] ) . '</pre></details>';
				if ( in_array( $i['status'], array( 'fix', 'ask', 'tip' ), true ) || ! empty( $i['form'] ) || $i['fix'] ) {
					$html .= '<p class="gn-actions">';
					if ( ! empty( $i['form'] ) && ! $skip ) {
						$html .= '<button type="button" class="button button-small" data-do="formtest" data-form="' . (int) $i['form'] . '">Send test</button> ';
					}
					if ( ! empty( $i['auto'] ) && ! $skip ) {
						$html .= '<label class="gn-switch"><input type="checkbox" data-do="formauto" data-form="' . (int) $i['form'] . '" data-to="' . ( 'on' === $i['auto'] ? 'off' : 'on' ) . '"' . ( 'on' === $i['auto'] ? ' checked' : '' ) . '> Test this form automatically</label> ';
					}
					if ( $i['fix'] && ! $skip ) {
						$html .= '<button type="button" class="button button-primary button-small" data-do="fix" data-fix="' . esc_attr( $i['fix'] ) . '" data-confirm="' . esc_attr( isset( $i['confirm'] ) ? $i['confirm'] : '' ) . '">' . esc_html( GuardNgin_Fixes::all()[ $i['fix'] ]['title'] ) . '</button> ';
					}
					if ( 'info' !== $i['status'] && 'ok' !== $i['status'] ) {
						$html .= '<button type="button" class="button-link" data-do="ignore" data-item="' . esc_attr( $i['id'] ) . '">' . ( $skip ? 'Look at this again' : 'Ignore' ) . '</button>';
					}
					$html .= '</p>';
				}
				$html .= '</div></li>';
			}
			$html .= '</ul>';
		}
		return $html . '</details>';
	}
}
