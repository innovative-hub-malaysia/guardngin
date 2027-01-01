<?php
/**
 * The page "Redirects" in wp-admin.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirect_Page
 */
class GuardNgin_Redirect_Page {

	const SLUG = 'guardngin-redirects';

	/** Rows of the list on one page, and addresses that are not found. */
	const PER    = 50;
	const MISSED = 50;

	/** The kinds, for a person. */
	const KINDS = array(
		'one'  => 'Only this address',
		'rest' => 'Everything below it too, and the rest of the address stays',
		'all'  => 'Everything below it too, all to this one new address',
	);

	/** What is wrong with a redirect, for a person. */
	const FAULTS = array(
		'dead'    => 'The new address does not open',
		'circle'  => 'It goes in a circle',
		'unsure'  => 'It could not be tested',
		'other'   => 'It leads to another website, and nobody confirmed that',
		'differs' => 'It answers in another way than before',
		'many'    => 'Its new address goes on or in a circle, as with many others at once. So GuardNgin did not change it',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		GuardNgin_UI::add( 'redirects', array( 'title' => 'Redirects', 'cap' => GuardNgin_Settings::cap(), 'slug' => self::SLUG, 'show' => array( __CLASS__, 'page' ) ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 11 );
		add_action( 'wp_ajax_guardngin_redirect', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_guardngin_redirects', array( __CLASS__, 'export' ) );
	}

	/** Everything that the page needs. @return bool */
	private static function load() {
		guardngin_load_checks();
		return GuardNgin_Redirects::load() && GuardNgin_Redirect_List::ready();
	}

	/**
	 * Style and script, on this page only.
	 *
	 * @param string $hook Screen.
	 */
	public static function assets( $hook ) {
		if ( ! preg_match( '~_page_' . self::SLUG . '$~', $hook ) ) {
			return;
		}
		wp_enqueue_style( 'guardngin-redirects', GUARDNGIN_URL . 'assets/redirects.css', array( 'guardngin-ui' ), GUARDNGIN_VERSION );
		wp_enqueue_script( 'guardngin-redirects', GUARDNGIN_URL . 'assets/redirects.js', array(), GUARDNGIN_VERSION, true );
		wp_localize_script( 'guardngin-redirects', 'guardnginRedirects', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::SLUG ) ) );
	}

	/**
	 * A value from the request.
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private static function post( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security -- after ajax() has asked who this is, and every value is tested where it is used.
	}

	// ---------------------------------------------------------------- What the page asks for.

	/** Answer the page. */
	public static function ajax() {
		// Only POST: an address in a link or a picture must never do something.
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! GuardNgin_Settings::may_change() || ! check_ajax_referer( self::SLUG, 'nonce', false ) ) {
			wp_send_json_error( 'Not allowed. Load the page again.', 403 );
		}
		if ( ! self::load() ) {
			wp_send_json_error( 'The database did not take the table for the redirects.' );
		}
		$what = self::post( 'what' );
		$id   = (int) self::post( 'id' );
		$yes  = array_intersect( explode( ',', self::post( 'yes' ) ), GuardNgin_Redirect_Test::ASK );
		switch ( $what ) {
			case 'list':
				wp_send_json_success( array( 'html' => self::table( self::post( 'search' ), self::post( 'only' ), max( 1, (int) self::post( 'page' ) ) ) ) );
				break;
			case 'missed':
				wp_send_json_success( array( 'html' => self::missed() ) );
				break;
			case 'lines':
				$list = GuardNgin_Redirect_Test::inside( GuardNgin_Redirect_Out::lines( self::post( 'text' ) ) );
				$list ? wp_send_json_success( array( 'list' => $list ) ) : wp_send_json_error( 'There is no line with two addresses in it.' );
				break;
			case 'add':
				$list = json_decode( self::post( 'list' ), true );
				if ( ! is_array( $list ) || count( $list ) > 50 ) {
					wp_send_json_error( 'The server did not understand this. Load the page again.' );
				}
				wp_send_json_success( array( 'done' => array_values( GuardNgin_Redirect_Test::add( array_values( $list ), $yes, time() + 15 ) ) ) );
				break;
			case 'change':
				$in = json_decode( self::post( 'list' ), true );
				self::answer( GuardNgin_Redirect_Test::change( $id, is_array( $in ) ? $in : array(), $yes ) );
				break;
			case 'remove':
				GuardNgin_Redirect_List::remove( array( $id ) ) ? wp_send_json_success( array( 'message' => 'Deleted.' ) ) : wp_send_json_error( 'This redirect does not exist any more.' );
				break;
			case 'refuse':
				// Nobody needs this address: out of the list, and no redirect by itself.
				$key = sanitize_key( self::post( 'key' ) );
				GuardNgin_Redirect_List::refuse( array( $key ) );
				GuardNgin_Redirect_Care::drop( array( $key ) );
				wp_send_json_success( array( 'message' => 'This address is out of the list.' ) );
				break;
			case 'remove-all':
				update_option( GuardNgin_Redirect_List::LEAVE, 'on' === self::post( 'to' ) ? 1 : 0, false );
				wp_send_json_success( array( 'message' => 'Saved.' ) );
				break;
			case 'move':
			case 'move-part':
			case 'move-stop':
				self::move( $what );
				break;
		}
		wp_send_json_error( 'The server did not understand this. Load the page again.' );
	}

	/**
	 * An answer of the tests, for the page.
	 *
	 * @param array $r ok, code, message.
	 */
	private static function answer( $r ) {
		$r['ok'] ? wp_send_json_success( $r ) : wp_send_json_error( isset( $r['ask'] ) ? $r : $r['message'] );
	}

	/**
	 * Take the redirects over from Redirection.
	 *
	 * @param string $what move, move-part or move-stop.
	 */
	private static function move( $what ) {
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_send_json_success( array( 'busy' => true ) );
		}
		if ( 'move' === $what ) {
			$r = GuardNgin_Redirect_Move::start( array_filter( explode( ' ', self::post( 'hosts' ) ) ) );
		} elseif ( 'move-stop' === $what ) {
			GuardNgin_Redirect_Move::cancel();
			$r = array( 'ok' => true, 'message' => 'Stopped. Redirection works as before.' );
		} else {
			$r = GuardNgin_Redirect_Move::part();
		}
		GuardNgin_Lock::give( $lock );
		if ( isset( $r['ok'] ) && ! $r['ok'] && 'move' === $what ) {
			wp_send_json_error( $r['message'] );
		}
		$is = GuardNgin_Redirect_Move::state();
		wp_send_json_success( array( 'message' => isset( $r['message'] ) ? $r['message'] : '', 'more' => in_array( $is['phase'], array( 'test', 'ready' ), true ), 'html' => self::other() ) );
	}

	/** The whole list as a file. */
	public static function export() {
		if ( ! GuardNgin_Settings::may_change() || ! check_admin_referer( self::SLUG ) || ! self::load() ) {
			wp_die( 'Not allowed.' );
		}
		$as    = isset( $_GET['as'] ) ? sanitize_key( $_GET['as'] ) : '';
		$files = array( 'csv' => array( 'redirects.csv', 'text/csv' ), 'htaccess' => array( 'redirects-htaccess.txt', 'text/plain' ), 'redirection' => array( 'redirects-redirection.json', 'application/json' ) );
		if ( ! isset( $files[ $as ] ) ) {
			wp_die( 'Unknown file.' );
		}
		nocache_headers();
		header( 'Content-Type: ' . $files[ $as ][1] . '; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . $files[ $as ][0] . '"' );
		echo call_user_func( array( 'GuardNgin_Redirect_Out', $as ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- a file, not a page.
		exit;
	}

	// ---------------------------------------------------------------- The page.

	/** Write the page. */
	public static function page() {
		if ( ! GuardNgin_Settings::may_change() ) {
			return;
		}
		echo '<noscript><div class="gn-card gn-empty"><p>The buttons on this page need JavaScript. Please switch it on in your browser.</p></div></noscript>';
		if ( ! self::load() ) {
			echo '<div class="gn-card gn-empty"><h1>Redirects</h1><p>The database did not take the table for the redirects. Ask the hosting company if this database can make new tables.</p></div>';
			return;
		}
		// phpcs:disable WordPress.Security.EscapeOutput -- every part is escaped where it is made.
		echo '<div class="gn-head"><div><h1>Redirects</h1><p class="gn-note">Somebody opens an old address and gets to the new one. When you change the address of a page in the editor, GuardNgin makes the redirect by itself.</p></div></div>';
		echo '<div id="gr-other">' . self::other() . '</div>';
		echo self::part( 'New redirect', '<div class="gn-card gn-box"><form id="gr-new">' . self::fields() . '<p class="gn-btns"><button type="submit" class="gn-btn gn-main">Test and save</button></p></form>' . self::many() . '</div>' );
		echo self::part( 'Addresses that visitors do not find', '<div id="gr-missed">' . self::missed() . '</div>' );
		echo '<section class="gn-part"><div class="gn-part-head"><h2>All redirects</h2></div><form id="gr-find" class="gr-find"><label><span>Search</span><input type="search" name="search"></label><label><span>Show</span><select name="only">';
		foreach ( array( '' => 'All', 'on' => 'On', 'off' => 'Off', 'fault' => 'With a problem', 'other' => 'To another website', 'hand' => 'Made by a person', 'slug' => 'Made when an address was changed', 'found' => 'Made for an address that was not found' ) as $key => $name ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $name ) . '</option>';
		}
		echo '</select></label></form><div id="gr-list">' . self::table( '', '', 1 ) . '</div></section>';
		echo self::part( 'When GuardNgin goes', self::leave() );
		// phpcs:enable
	}

	/**
	 * A part with its title.
	 *
	 * @param string $title Title.
	 * @param string $html  HTML, escaped.
	 * @return string
	 */
	private static function part( $title, $html ) {
		return '<section class="gn-part"><div class="gn-part-head"><h2>' . esc_html( $title ) . '</h2></div>' . $html . '</section>';
	}

	/**
	 * The fields of one redirect.
	 *
	 * @param object|null $row Redirect, null = empty.
	 * @return string HTML.
	 */
	private static function fields( $row = null ) {
		$read = array( 'GuardNgin_Redirect_Test', 'read' );
		$out  = '<div class="gr-fields">';
		foreach ( array( 'old' => 'Old address', 'new' => 'New address' ) as $name => $title ) {
			$out .= '<label><span>' . $title . '</span><input type="text" name="' . $name . '" required maxlength="2000" autocomplete="off" spellcheck="false" value="' . esc_attr( $row ? $read( $row->$name ) : '' ) . '" placeholder="' . ( 'old' === $name ? '/old-page/' : '/new-page/' ) . '"></label>';
		}
		$out .= '<label><span>For which addresses?</span><select name="kind">';
		foreach ( self::KINDS as $key => $title ) {
			$out .= '<option value="' . $key . '"' . ( $row && $key === $row->kind ? ' selected' : '' ) . '>' . esc_html( $title ) . '</option>';
		}
		$out .= '</select></label><label><span>For how long?</span><select name="code"><option value="301">For good (301)</option><option value="302"' . ( $row && 302 === (int) $row->code ? ' selected' : '' ) . '>For some time (302)</option></select></label>';
		return $out . '<label class="gr-wide"><span>Note, may be empty</span><input type="text" name="note" maxlength="190" autocomplete="off" value="' . esc_attr( $row ? $row->note : '' ) . '"></label></div>';
	}

	/**
	 * Many at once.
	 *
	 * @return string HTML.
	 */
	private static function many() {
		return '<details class="gn-more"><summary>Many at once' . GuardNgin_UI::arrow() . '</summary><div class="gr-many"><form id="gr-many"><label><span>One redirect in each line: the old address, then the new one. Or the text of a CSV file.</span><textarea name="text" rows="8" spellcheck="false" placeholder="/old-page/ /new-page/&#10;/old-shop/, /shop/, 301"></textarea></label><label><span>Or choose a CSV file</span><input type="file" name="file" accept=".csv,.txt,text/csv,text/plain"></label><p class="gn-btns"><button type="submit" class="gn-btn gn-main">Test and save all</button></p></form><div id="gr-result" role="status" aria-live="polite"></div></div></details>';
	}

	/**
	 * A redirect of the list.
	 *
	 * @param object $row Redirect.
	 * @return string HTML.
	 */
	private static function row( $row ) {
		$read  = array( 'GuardNgin_Redirect_Test', 'read' );
		$fault = isset( self::FAULTS[ $row->fault ] ) && $row->active ? self::FAULTS[ $row->fault ] : '';
		$fixed = 'regex' === $row->kind || ! in_array( (int) $row->code, GuardNgin_Redirect_List::CODES, true );
		$made  = array( 'slug' => 'Made when an address was changed', 'found' => 'Made because visitors asked for it', 'move' => 'From Redirection', 'rest' => 'From an SEO tool' );
		$codes = array( 0 => 'Leaves this address alone', 301 => 'For good', 302 => 'For some time' );
		$note  = array( isset( $codes[ (int) $row->code ] ) ? $codes[ (int) $row->code ] : ( $row->code < 400 ? 'Code ' : 'Answers ' ) . (int) $row->code );
		if ( 'one' !== $row->kind ) {
			$note[] = 'regex' === $row->kind ? 'A pattern' : 'And everything below it';
		}
		$note[] = $row->visits ? number_format_i18n( $row->visits ) . ( 1 === (int) $row->visits ? ' visit' : ' visits' ) . ( $row->last > '1971' ? ', the last on ' . wp_date( 'j M Y', strtotime( $row->last . ' UTC' ) ) : '' ) : 'No visit yet';
		if ( isset( $made[ $row->made ] ) ) {
			$note[] = $made[ $row->made ];
		}
		if ( '' !== $row->note ) {
			$note[] = $row->note;
		}
		$head = '<span class="gn-who"><b>' . esc_html( $read( $row->old ) ) . ( $row->active ? '' : ' <span class="gn-new">Off</span>' ) . ( $fault ? ' <span class="gn-new">' . esc_html( $fault ) . '</span>' : '' ) . '</b><span class="gr-to">' . esc_html( $row->code < 400 && $row->code ? 'to ' . $read( $row->new ) : '' ) . '</span><span>' . esc_html( implode( '. ', $note ) ) . '</span></span>';
		$body = '<form class="gn-in gr-edit" data-id="' . (int) $row->id . '">' . ( $fixed ? '<p class="gn-note">This one came from Redirection. It can be switched off or deleted here, but not changed.</p>' : self::fields( $row ) ) . '<p class="gn-btns">' . ( $fixed ? '' : '<button type="submit" class="gn-btn gn-main">Test and save</button>' ) . '<button type="button" class="gn-btn" data-gr="' . ( $row->active ? 'off' : 'on' ) . '">' . ( $row->active ? 'Switch off' : 'Switch on' ) . '</button><button type="button" class="gn-btn gn-plain" data-gr="remove">Delete</button></p></form>';
		return GuardNgin_UI::fold( 'r' . $row->id, $head, $body );
	}

	/**
	 * A page of the list.
	 *
	 * @param string $search Text.
	 * @param string $only   Which ones.
	 * @param int    $page   Page.
	 * @return string HTML.
	 */
	private static function table( $search, $only, $page ) {
		$r = GuardNgin_Redirect_List::find( array( 'search' => trim( $search ), 'only' => $only, 'page' => $page, 'per' => self::PER ) );
		if ( ! $r['rows'] ) {
			return '<div class="gn-card gn-empty"><p>' . ( '' === trim( $search ) . $only ? 'No redirects yet.' : 'Nothing found.' ) . '</p></div>';
		}
		$last = (int) ceil( $r['total'] / self::PER );
		$out  = '<div class="gn-card gn-list">' . implode( '', array_map( array( __CLASS__, 'row' ), $r['rows'] ) ) . '</div>';
		$out .= '<p class="gn-btns gr-pages"><span class="gn-state">' . esc_html( number_format_i18n( $r['total'] ) . ( 1 === $r['total'] ? ' redirect' : ' redirects' ) . ( $last > 1 ? ', page ' . $page . ' of ' . $last : '' ) ) . '</span>';
		foreach ( array( 'Newer' => $page - 1, 'Older' => $page + 1 ) as $name => $to ) {
			$out .= $to >= 1 && $to <= $last ? '<button type="button" class="gn-btn" data-gr="page" data-page="' . $to . '">' . $name . '</button>' : '';
		}
		return $out . '</p>';
	}

	/**
	 * Addresses that visitors do not find, and what GuardNgin thinks of each. Also when the plugin Redirection counts them.
	 *
	 * @return string HTML.
	 */
	private static function missed() {
		$all   = GuardNgin_Missing::all();
		$other = '' !== GuardNgin_Redirect_Move::here();
		$since = $other ? 0 : (int) GuardNgin_Redirects::state()['since'];
		$empty = static function ( $text ) {
			return '<div class="gn-card gn-empty"><p>' . esc_html( $text ) . '</p></div>';
		};
		if ( null === $all ) {
			return $empty( 'The database gave no answer, so nobody can say now which addresses were not found. Load this page again.' );
		}
		if ( ! $all ) {
			return $empty( $other && ! GuardNgin_Missing::table() ? 'The plugin Redirection is on, and it does not write down which addresses are not found.' : 'No visitor asked for an address that does not exist, since ' . wp_date( 'j M Y', max( $since, time() - 30 * DAY_IN_SECONDS ) ) . '.' );
		}
		$flag = array_filter(
			$all,
			static function ( $one ) {
				return GuardNgin_Missing::OURS === $one->say;
			}
		);
		// Without a choice: what is worth a look, when there is something. Else the list is folded.
		$show = self::show();
		$only = 'flagged' === $show || ( '' === $show && $flag );
		$rows = array();
		$n    = 0;
		foreach ( $only ? $flag : $all as $one ) {
			// A redirect helps where a visitor was. The own list only: as long as Redirection is on, it answers first.
			$to     = $one->n && GuardNgin_Missing::DONE !== $one->say && $n < self::MISSED ? GuardNgin_Redirect_Care::match( $one->old )['list'] : array();
			$rows[] = self::missed_row( $one, $to, ! $other && $one->n && GuardNgin_Missing::DONE !== $one->say );
			$n     += $one->n ? 1 : 0;
		}
		$link = static function ( $key, $title, $on ) {
			return $on ? '<b>' . esc_html( $title ) . '</b>' : '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&show=' . $key . '#gr-missed' ) ) . '">' . esc_html( $title ) . '</a>';
		};
		$head = count( $all ) >= GuardNgin_Missing::ROWS ? 'The newest ' . count( $all ) . ' addresses' : ( 1 === count( $all ) ? '1 address' : count( $all ) . ' addresses' );
		$text = 'The last 30 days. GuardNgin looks at an address only when at least ' . GuardNgin_Missing::VISITS . ' visits by real browsers came, on at least ' . GuardNgin_Missing::DAYS . ' days' . ( $other ? ', by at least ' . GuardNgin_Missing::VISITORS . ' visitors' : '. Of one day at most ' . GuardNgin_Missing::A_DAY . ' visits count, so one browser that asks again and again is not enough' ) . '. It ignores everything else, and says why. Tests by GuardNgin and by ' . GuardNgin_Words::WHO . ' are not in the list. '
			. ( $other ? 'The plugin Redirection counts them. It is on and answers first, so a redirect has to be made there.' : 'GuardNgin keeps the address, the day, and whether somebody came from another website. Nothing about the visitor. It makes a redirect by itself at night when the address was here once, or a page or a menu of this website still has a link to it, exactly one page has the same name, and visitors asked on two days. It also corrects a redirect that misses visitors only because of the slash at the end or capital letters. For the others it can only suggest a page.' );
		return '<p class="gn-note">' . esc_html( $text ) . '</p><details class="gn-more" data-key="missed-all"' . ( $only || 'all' === $show ? ' open' : '' ) . '><summary>' . esc_html( $head . ', ' . ( $flag ? count( $flag ) : 'none' ) . ' for ' . GuardNgin_Words::WHO ) . GuardNgin_UI::arrow() . '</summary><p class="gn-note">Show: ' . $link( 'all', 'All', ! $only ) . ' | ' . $link( 'flagged', 'Only those for ' . GuardNgin_Words::WHO, $only ) . '</p>'
			. ( $rows ? '<div class="gn-card gn-list">' . GuardNgin_UI::rows( $rows, 'missed', 20 ) . '</div>' : $empty( 'None. GuardNgin ignores all of them.' ) ) . '</details>';
	}

	/**
	 * One address of that list.
	 *
	 * @param object $one  See GuardNgin_Missing::all().
	 * @param array  $to   Pages that it could lead to.
	 * @param bool   $form Can a person make the redirect here?
	 * @return string HTML.
	 */
	private static function missed_row( $one, $to, $form ) {
		$n    = $one->n ? $one->n : $one->robots + $one->programs;
		$read = array( 'GuardNgin_Redirect_Test', 'read' );
		$note = array( number_format_i18n( $n ) . ( $one->n ? ( 1 === $n ? ' visit' : ' visits' ) : ( 1 === $n ? ' request' : ' requests' ) ) . ( $one->n ? ' on ' . $one->days . ( 1 === $one->days ? ' day' : ' days' ) : '' ) . ', the last on ' . wp_date( 'j M Y', strtotime( $one->last . ' 12:00 UTC' ) ) );
		if ( ! empty( $one->outside ) ) {
			$note[] = 'Some came from another website';
		}
		if ( $to ) {
			$note[] = $form ? 'GuardNgin has a suggestion' : 'It could lead to ' . $read( $to[0] );
		}
		$note[] = ucfirst( $one->say );
		$head   = GuardNgin_UI::who( null, GuardNgin_Redirects::plain( $one->old ), implode( '. ', $note ) );
		if ( ! $form ) {
			return '<div class="gn-row">' . $head . '</div>';
		}
		$button = '';
		foreach ( array_slice( $to, 0, 3 ) as $new ) {
			$button .= '<button type="button" class="gn-btn' . ( 1 === count( $to ) ? ' gn-main' : '' ) . '" data-gr="take" data-new="' . esc_attr( $new ) . '">Redirect to ' . esc_html( $read( $new ) ) . '</button>';
		}
		return GuardNgin_UI::fold( 'm' . $one->k, $head, '<form class="gn-in gr-take" data-key="' . esc_attr( $one->k ) . '" data-old="' . esc_attr( $one->old ) . '">' . ( $button ? '<p class="gn-btns">' . $button . '</p>' : '' ) . '<label><span>' . ( $button ? 'Or to another address' : 'New address' ) . '</span><input type="text" name="new" required maxlength="2000" autocomplete="off" spellcheck="false" placeholder="/new-page/"></label><p class="gn-btns"><button type="submit" class="gn-btn">Test and save</button><button type="button" class="gn-btn gn-plain" data-gr="refuse">Nobody needs this address</button></p></form>' );
	}

	/**
	 * Which addresses does the person want to see? It stands in the address of the page, also when the script asks for the list again.
	 *
	 * @return string flagged, all, or empty = no choice.
	 */
	private static function show() {
		$from = wp_doing_ajax() ? (string) wp_parse_url( (string) wp_get_raw_referer(), PHP_URL_QUERY ) : '';
		wp_parse_str( $from, $is );
		$is = wp_doing_ajax() ? $is : $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- only what is shown.
		return isset( $is['show'] ) && in_array( $is['show'], array( 'flagged', 'all' ), true ) ? $is['show'] : '';
	}

	/**
	 * Redirection is here: what GuardNgin can take over.
	 *
	 * @return string HTML, empty when it is not here.
	 */
	private static function other() {
		$here = GuardNgin_Redirect_Move::here();
		$is   = GuardNgin_Redirect_Move::state();
		if ( '' === $here ) {
			return '';
		}
		if ( in_array( $is['phase'], array( 'test', 'ready' ), true ) ) {
			return self::part( 'Taking over from Redirection', '<div class="gn-card gn-box" data-gr-move="on"><p>GuardNgin tests every address two times: with Redirection, and with its own copy. ' . esc_html( $is['done'] . ' of ' . $is['all'] ) . ' done' . ( $is['nbad'] ? ', ' . (int) $is['nbad'] . ' different' : '' ) . '.</p><span class="gn-bar"><i style="width:' . (int) ( 100 * $is['done'] / max( 1, $is['all'] ) ) . '%"></i></span><p class="gn-note">Visitors notice nothing. You can close this page, then it goes on more slowly.</p><p class="gn-btns"><button type="button" class="gn-btn" data-gr="move-stop">Stop</button></p></div>' );
		}
		if ( GuardNgin_Redirect_Care::taken() ) {
			return self::part( 'The plugin Redirection', '<div class="gn-card gn-box"><p>GuardNgin has the list of Redirection already, but the plugin is on again. It answers first. Switch it off under Plugins.</p><p>Did somebody change its list since then? Press Undo at "Take the redirects over from the plugin Redirection" in History, and start here again.</p></div>' );
		}
		$list  = GuardNgin_Redirect_Move::read();
		$lines = static function ( $rows, $key ) {
			return '<div class="gn-list gr-lines">' . GuardNgin_UI::rows( $rows, $key, 10 ) . '</div>';
		};
		$out   = '';
		if ( 'stuck' === $is['phase'] ) {
			$out .= '<p><b>' . esc_html( $is['why'] ) . '</b></p>';
			$rows = array();
			foreach ( $is['bad'] as $bad ) {
				$rows[] = '<div class="gn-row">' . GuardNgin_UI::who( null, $bad[0], 'With Redirection: ' . $bad[1] . '. With GuardNgin: ' . $bad[2] . '.' ) . '</div>';
			}
			$out .= $rows ? $lines( $rows, 'bad' ) . '<p>Delete or change these in Redirection, and start again.</p>' : '';
		}
		$n    = count( $list['rows'] );
		$many = static function ( $n ) {
			return esc_html( 'Redirection has ' . number_format_i18n( $n ) . ( 1 === $n ? ' redirect' : ' redirects' ) );
		};
		if ( 0 === $list['all'] ) {
			// Nothing to take over. With a setting for the whole website it has other work, so nothing is said then.
			return $list['stop'] ? '' : self::part( 'The plugin Redirection', '<div class="gn-card gn-box"><p>Redirection is on, but it has no redirects, so there is nothing to take over. As long as it is on, GuardNgin makes no redirects by itself. Switch it off under Plugins.</p></div>' );
		}
		if ( $list['stop'] || $list['no'] ) {
			$rows = array();
			foreach ( $list['stop'] as $why ) {
				$rows[] = '<div class="gn-row">' . GuardNgin_UI::who( null, 'A setting of Redirection', $why ) . '</div>';
			}
			foreach ( $list['no'] as $no ) {
				$rows[] = '<div class="gn-row">' . GuardNgin_UI::who( null, $no[0], $no[1] ) . '</div>';
			}
			return self::part( 'The plugin Redirection', '<div class="gn-card gn-box">' . $out . '<p>' . $many( $n + count( $list['no'] ) + $list['gone'] ) . '. GuardNgin cannot take over everything, so Redirection stays and works as before:</p>' . $lines( $rows, 'no' ) . '</div>' );
		}
		$off  = $list['off'] + $list['gone'];
		$out .= '<p>' . $many( $n + $list['gone'] ) . ( $off ? ', ' . $off . ' of them ' . ( 1 === $off ? 'is' : 'are' ) . ' off' : '' ) . '. GuardNgin can take ' . ( $list['gone'] ? 'all that are on' : ( 1 === $n ? 'it' : 'all of them' ) ) . ' over. It tests every address before and after, and only when all answers are the same it switches Redirection off. Undo is in History.</p>';
		if ( $list['gone'] ) {
			$out .= '<p>' . (int) $list['gone'] . ( 1 === $list['gone'] ? ' that is off cannot be taken over. It stays' : ' that are off cannot be taken over. They stay' ) . ' in the list of Redirection.</p>';
		}
		if ( $list['never'] ) {
			$out .= '<p>' . (int) $list['never'] . ( 1 === $list['never'] ? ' of them does nothing, because another one takes its address first. It comes along, but switched off.' : ' of them do nothing, because others take their addresses first. They come along, but switched off.' ) . '</p>';
		}
		$out .= '<p class="gn-note">The log of Redirection has IP addresses of visitors in it. GuardNgin does not take it over.</p>';
		if ( $list['hosts'] ) {
			arsort( $list['hosts'] );
			$names = array();
			foreach ( $list['hosts'] as $host => $many ) {
				$names[] = '<li><b>' . esc_html( $host ) . '</b>, ' . (int) $many . ( 1 === $many ? ' redirect' : ' redirects' ) . '</li>';
			}
			$out .= '<p>These lead to other websites. Do you know all of them? A name that nobody knows can come from a break-in.</p><ul class="gr-hosts">' . implode( '', $names ) . '</ul><label class="gr-check"><input type="checkbox" id="gr-hosts" value="' . esc_attr( implode( ' ', array_keys( $list['hosts'] ) ) ) . '"> <span>Yes, these websites are right</span></label>';
		}
		$out .= '<p class="gn-btns"><button type="button" class="gn-btn gn-main" data-gr="move">Take over from Redirection</button></p>';
		return self::part( 'The plugin Redirection', '<div class="gn-card gn-box">' . $out . '</div>' );
	}

	/**
	 * What happens when GuardNgin is not there any more.
	 *
	 * @return string HTML.
	 */
	private static function leave() {
		$link = static function ( $as, $title ) {
			return '<a class="gn-btn" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=guardngin_redirects&as=' . $as ), self::SLUG ) ) . '">' . esc_html( $title ) . '</a>';
		};
		return '<div class="gn-card gn-box"><p>When GuardNgin is switched off or deleted, these redirects end: visitors of the old addresses see "not found" then. So save the list before that, and bring it in somewhere else.</p><p class="gn-btns">' . $link( 'csv', 'CSV file' ) . $link( 'htaccess', 'Lines for .htaccess' ) . $link( 'redirection', 'File for the plugin Redirection' ) . '</p><p class="gn-note">When GuardNgin is deleted, the list stays in the database. It is there again when GuardNgin comes back.</p><label class="gr-check"><input type="checkbox" data-gr="remove-all"' . ( get_option( GuardNgin_Redirect_List::LEAVE ) ? ' checked' : '' ) . '> <span>Delete the list too when GuardNgin is deleted</span></label></div>';
	}
}
