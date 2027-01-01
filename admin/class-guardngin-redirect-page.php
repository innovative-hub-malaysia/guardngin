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

	/** Rows of the list on one page, and missing addresses with a suggestion. Search and filter are there from so many redirects on. */
	const PER    = 50;
	const MISSED = 50;
	const FIND   = 10;

	/** The kinds, for a person. */
	const KINDS = array(
		'one'  => 'Only this address',
		'rest' => 'Everything below it too, and the rest of the address stays',
		'all'  => 'Everything below it too, all to this one new address',
	);

	/** What is wrong with a redirect: a few words for its row, and a sentence when it is open. */
	const FAULTS = array(
		'dead'    => array( 'Does not open', 'The new address does not open.' ),
		'circle'  => array( 'In a circle', 'It goes in a circle.' ),
		'unsure'  => array( 'Not tested', 'It could not be tested.' ),
		'other'   => array( 'Not confirmed', 'It leads to another website, and nobody confirmed that.' ),
		'differs' => array( 'Answers differently', 'It answers in another way than before.' ),
		'many'    => array( 'Needs a look', 'Its new address goes on or in a circle, as with many others at once. So GuardNgin did not change it.' ),
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		GuardNgin_UI::add( 'redirects', array( 'title' => 'Redirects', 'after' => 'dashboard', 'in' => 'dashboard', 'wide' => true, 'cap' => GuardNgin_Settings::cap(), 'slug' => self::SLUG, 'show' => array( __CLASS__, 'page' ) ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 11 );
		add_action( 'wp_ajax_guardngin_redirect', array( __CLASS__, 'ajax' ) );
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
				wp_send_json_success( array( 'html' => self::table( self::post( 'search' ), self::post( 'only' ), max( 1, (int) self::post( 'page' ) ) ), 'many' => self::many() ) );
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
				GuardNgin_Redirect_Test::remove( array( $id ) ) ? wp_send_json_success( array( 'message' => 'Deleted.' ) ) : wp_send_json_error( 'This redirect does not exist any more.' );
				break;
			case 'refuse':
				// Nobody needs this address: out of the list, and no redirect by itself.
				$key = sanitize_key( self::post( 'key' ) );
				GuardNgin_Redirect_List::refuse( array( $key ) );
				GuardNgin_Redirect_Care::drop( array( $key ) );
				wp_send_json_success( array( 'message' => 'This address is ignored now.' ) );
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
			GuardNgin_Redirect_Move::stop(); // lane 156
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

	// ---------------------------------------------------------------- The page.

	/** The page, with the menu of the dashboard at its side. */
	public static function page() {
		if ( ! GuardNgin_Settings::may_change() ) {
			return;
		}
		$is = self::load();
		GuardNgin_Admin::load();
		echo '<div class="gn-places">' . GuardNgin_Board::side( GuardNgin_Board::PAGE ) . '<div class="gn-parts">'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
		self::write( $is );
		echo '</div></div>';
	}

	/**
	 * What is beside the menu.
	 *
	 * @param bool $is Is the table there?
	 */
	private static function write( $is ) {
		echo '<noscript><div class="gn-card gn-empty"><p>The buttons on this page need JavaScript. Please switch it on in your browser.</p></div></noscript>';
		if ( ! $is ) {
			echo '<div class="gn-card gn-empty"><h1>Redirects</h1><p>The database did not take the table for the redirects. Ask the hosting company if this database can make new tables.</p></div>';
			return;
		}
		// phpcs:disable WordPress.Security.EscapeOutput -- every part is escaped where it is made.
		echo '<div class="gn-head"><div><h1>Redirects</h1><p class="gn-note">Visitors of an old address get to the new one.</p></div><button type="button" class="gn-btn gn-main gr-js" data-gr="new" aria-haspopup="dialog">New redirect</button></div>';
		echo '<div id="gr-other">' . self::other() . '</div>';
		echo '<section class="gn-part" aria-label="All redirects"><form id="gr-find" class="gr-find gr-js" role="search"' . ( self::many() ? '' : ' hidden' ) . '><label><span class="screen-reader-text">Search</span><input type="search" name="search" placeholder="Search"></label><label><span class="screen-reader-text">Show</span><select name="only">';
		foreach ( array( '' => 'All redirects', 'on' => 'On', 'off' => 'Off', 'fault' => 'With a problem', 'other' => 'To another website', 'hand' => 'Made by a person', 'slug' => 'Made when an address was changed', 'found' => 'Made for an address that was not found' ) as $key => $name ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $name ) . '</option>';
		}
		echo '</select></label></form><div id="gr-list">' . self::table( '', '', 1 ) . '</div></section>';
		echo self::part( 'Pages not found', '<div id="gr-missed">' . self::missed() . '</div>', 'What visitors looked for ' . self::since() . '.' );
		echo '<template id="gr-pop">' . self::pop() . '</template>';
		// phpcs:enable
	}

	/**
	 * A part with its title.
	 *
	 * @param string $title Title.
	 * @param string $html  HTML, escaped.
	 * @param string $note  One line about it.
	 * @return string
	 */
	private static function part( $title, $html, $note = '' ) {
		return '<section class="gn-part"><div class="gn-part-head"><h2>' . esc_html( $title ) . '</h2>' . ( $note ? '<p class="gn-note">' . esc_html( $note ) . '</p>' : '' ) . '</div>' . $html . '</section>';
	}

	/**
	 * Are there so many redirects that somebody has to search? Whatever is searched for now does not matter.
	 *
	 * @return bool
	 */
	private static function many() {
		return GuardNgin_Redirect_List::find( array( 'per' => 1 ) )['total'] >= self::FIND;
	}

	/**
	 * The fields of one redirect. What most people never change is folded.
	 *
	 * @param object|null $row Redirect, null = empty.
	 * @return string HTML.
	 */
	private static function fields( $row = null ) {
		$read = array( 'GuardNgin_Redirect_Test', 'read' );
		$out  = '<div class="gr-fields">';
		foreach ( array( 'old' => 'Old address', 'new' => 'New address' ) as $name => $title ) {
			$out .= '<label><span>' . $title . '</span><input type="text" name="' . $name . '" required maxlength="2000" autocomplete="off" autocapitalize="off" spellcheck="false" value="' . esc_attr( $row ? $read( $row->$name ) : '' ) . '" placeholder="' . ( 'old' === $name ? '/old-page/' : '/new-page/' ) . '"></label>';
		}
		$out .= '</div>' . ( $row ? '' : '<div class="gn-btns gr-to-one"></div>' ) . '<details class="gn-more gr-more"><summary>More options' . GuardNgin_UI::arrow() . '</summary><div class="gr-fields"><label><span>For which addresses?</span><select name="kind">';
		foreach ( self::KINDS as $key => $title ) {
			$out .= '<option value="' . $key . '"' . ( $row && $key === $row->kind ? ' selected' : '' ) . '>' . esc_html( $title ) . '</option>';
		}
		$out .= '</select></label><label><span>For how long?</span><select name="code"><option value="301">For good (301)</option><option value="302"' . ( $row && 302 === (int) $row->code ? ' selected' : '' ) . '>For some time (302)</option></select></label>';
		return $out . '<label class="gr-wide"><span>Note, may be empty</span><input type="text" name="note" maxlength="190" autocomplete="off" value="' . esc_attr( $row ? $row->note : '' ) . '"></label></div></details>';
	}

	/**
	 * What is in the pop-up "New redirect": one, or many at once. redirects.js shows one of the two.
	 *
	 * @return string HTML.
	 */
	private static function pop() {
		$say = '<p class="gr-say" role="status" aria-live="polite"></p>';
		return '<div class="gr-pop"><form class="gr-one" novalidate>' . self::fields() . $say . '<div class="gn-btns"><button type="button" class="gn-btn gn-plain" data-gr="many">Many at once</button><button type="button" class="gn-btn gn-plain" data-gr="refuse" hidden>Ignore this address</button><button type="submit" class="gn-btn gn-main">Test and save</button></div></form>'
			. '<form class="gr-many" novalidate hidden><label><span>One redirect in each line: the old address, then the new one.</span><textarea name="text" rows="7" spellcheck="false" autocapitalize="off" placeholder="/old-page/ /new-page/&#10;/old-shop/ /shop/"></textarea></label><label><span>Or a CSV file</span><input type="file" name="file" accept=".csv,.txt,text/csv,text/plain"></label>' . $say . '<div class="gr-result" role="status" aria-live="polite"></div><div class="gn-btns"><button type="button" class="gn-btn gn-plain" data-gr="one">Only one</button><button type="submit" class="gn-btn gn-main">Test and save all</button></div></form></div>';
	}

	/**
	 * A redirect of the list: the old address, where it leads, and its visits. Everything else is under it.
	 *
	 * @param object $row Redirect.
	 * @return string HTML.
	 */
	private static function row( $row ) {
		$read  = array( 'GuardNgin_Redirect_Test', 'read' );
		$fault = isset( self::FAULTS[ $row->fault ] ) && $row->active ? self::FAULTS[ $row->fault ] : array();
		$code  = (int) $row->code;
		$leads = $code >= 300 && $code < 400;
		$fixed = 'regex' === $row->kind || ! in_array( $code, GuardNgin_Redirect_List::CODES, true );
		$codes = array( 301 => 'For good', 302 => 'For some time' );
		$made  = array( 'slug' => 'Made when an address was changed', 'found' => 'Made because visitors asked for it', 'move' => 'From Redirection', 'rest' => 'From an SEO tool', 'goes' /* lane sitemap-page */ => 'Made when a page went with its plugin' );
		$more  = $leads ? array( isset( $codes[ $code ] ) ? $codes[ $code ] : 'Code ' . $code ) : array();
		if ( 'one' !== $row->kind ) {
			$more[] = 'regex' === $row->kind ? 'A pattern' : 'Everything below it too';
		}
		if ( isset( $made[ $row->made ] ) ) {
			$more[] = $made[ $row->made ];
		}
		if ( $row->visits && $row->last > '1971' ) {
			$more[] = 'The last visit was on ' . wp_date( 'j M Y', strtotime( $row->last . ' UTC' ) );
		}
		$to   = $leads ? 'to ' . $read( $row->new ) : ( $code ? 'Answers ' . $code : 'Leaves this address alone' );
		$mark = ( $row->active ? '' : ' <span class="gn-new">Off</span>' ) . ( $fault ? ' <span class="gn-new">' . esc_html( $fault[0] ) . '</span>' : '' );
		$n    = (int) $row->visits;
		$head = '<span class="gn-who"><b>' . esc_html( $read( $row->old ) ) . $mark . '</b> <span class="gr-to">' . esc_html( $to ) . '</span></span><span class="gn-state gr-n">' . esc_html( $n ? number_format_i18n( $n ) . ( 1 === $n ? ' visit' : ' visits' ) : 'No visit yet' ) . '</span>';
		$body = '<div class="gn-in">' . ( $fault ? '<p><b>' . esc_html( $fault[1] ) . '</b></p>' : '' ) . ( $more ? '<p>' . esc_html( implode( '. ', $more ) ) . '.</p>' : '' ) . ( '' !== $row->note ? '<p>Note: ' . esc_html( $row->note ) . '</p>' : '' ) . ( $fixed ? '<p class="gn-note">It can be switched off or deleted here, but not changed.</p>' : '' );
		$body .= '<form class="gr-edit gr-js" novalidate data-id="' . (int) $row->id . '">' . ( $fixed ? '' : self::fields( $row ) ) . '<div class="gn-btns">' . ( $fixed ? '' : '<button type="submit" class="gn-btn gn-main">Test and save</button>' ) . '<button type="button" class="gn-btn" data-gr="' . ( $row->active ? 'off' : 'on' ) . '">' . ( $row->active ? 'Switch off' : 'Switch on' ) . '</button><button type="button" class="gn-btn gn-plain" data-gr="remove">Delete</button></div></form></div>';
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
		$all = '' === trim( $search ) . $only;
		$r   = GuardNgin_Redirect_List::find( array( 'search' => trim( $search ), 'only' => $only, 'page' => $page, 'per' => self::PER ) );
		if ( ! $r['rows'] ) {
			return '<div class="gn-card gn-empty"><p>' . ( $all ? 'No redirects yet.' . ( '' === GuardNgin_Redirect_Move::here() ? ' When you change the address of a page, GuardNgin makes one by itself.' : '' ) : 'Nothing found.' ) . '</p></div>';
		}
		$last = (int) ceil( $r['total'] / self::PER );
		$out  = '<div class="gn-card gn-list">' . implode( '', array_map( array( __CLASS__, 'row' ), $r['rows'] ) ) . '</div>';
		if ( $all && $r['total'] < self::FIND ) {
			return $out; // Everybody sees how many they are.
		}
		$out .= '<div class="gn-btns gr-pages"><span class="gn-state">' . esc_html( number_format_i18n( $r['total'] ) . ( 1 === $r['total'] ? ' redirect' : ' redirects' ) . ( $last > 1 ? ', page ' . $page . ' of ' . $last : '' ) ) . '</span>';
		foreach ( array( 'Newer' => $page - 1, 'Older' => $page + 1 ) as $name => $to ) {
			$out .= $to >= 1 && $to <= $last ? '<button type="button" class="gn-btn gr-js" data-gr="page" data-page="' . $to . '">' . $name . '</button>' : '';
		}
		return $out . '</div>';
	}

	/**
	 * Since when is the list of missing addresses kept? 30 days at most.
	 *
	 * @return string
	 */
	private static function since() {
		$since = '' !== GuardNgin_Redirect_Move::here() ? 0 : (int) GuardNgin_Redirects::state()['since'];
		return $since > time() - 30 * DAY_IN_SECONDS ? 'since ' . wp_date( 'j M Y', $since ) : 'in the last 30 days';
	}

	/**
	 * Addresses that visitors do not find: what is worth a look, and in one line that opens what GuardNgin ignores. Also when the plugin
	 * Redirection counts them.
	 *
	 * @return string HTML.
	 */
	private static function missed() {
		$all   = GuardNgin_Missing::all();
		$other = '' !== GuardNgin_Redirect_Move::here();
		$card  = static function ( $html ) {
			return '<div class="gn-card gn-list">' . $html . '</div>';
		};
		if ( null === $all ) {
			return $card( '<div class="gn-row">' . GuardNgin_UI::who( null, 'The list could not be read', 'The database gave no answer. Load this page again.' ) . '</div>' );
		}
		if ( ! $all ) {
			return $card( '<div class="gn-row">' . ( $other && ! GuardNgin_Missing::table() ? GuardNgin_UI::who( null, 'Nobody counts them', 'The plugin Redirection is on, and it does not write them down.' ) : GuardNgin_UI::who( 'fine', 'Nothing to do', 'Nobody asked for a page that is not here.' ) ) . '</div>' );
		}
		$flag = array();
		$rest = array();
		$n    = 0;
		foreach ( $all as $one ) {
			if ( GuardNgin_Missing::OURS === $one->say ) {
				$flag[] = self::missed_row( $one, count( $flag ) < self::MISSED ? GuardNgin_Redirect_Care::match( $one->old )['list'] : array(), ! $other );
				continue;
			}
			$n     += 0 === strpos( $one->say, 'ignored' ) ? 1 : 0;
			$rest[] = '<div class="gn-row gr-small"><span class="gn-who"><span>' . esc_html( GuardNgin_Redirects::plain( $one->old ) ) . '</span></span><span class="gn-state">' . esc_html( self::reason( $one->say ) ) . '</span></div>';
		}
		$flag = $flag ? array( GuardNgin_UI::rows( $flag, 'missed-worth', 20 ) ) : array();
		if ( $rest ) {
			// The list has an end, so nobody knows how many there are when it is full.
			$many = count( $all ) >= GuardNgin_Missing::ROWS ? 'More than ' : '';
			$is   = count( $rest ) - $n;
			$say  = array();
			if ( $n ) {
				$say[] = $many . $n . ( $flag ? ' more' : '' ) . ( 1 === $n ? ' address was ignored' : ' addresses were ignored' );
			}
			if ( $is ) {
				$say[] = $is . ( $n ? '' : ( 1 === $is ? ' address' : ' addresses' ) ) . ( 1 === $is ? ' works again' : ' work again' );
			}
			$say    = implode( ', ', $say ) . '.';
			$flag[] = GuardNgin_UI::fold( 'missed', $flag ? GuardNgin_UI::who( null, $say ) : GuardNgin_UI::who( 'fine', 'Nothing to do', $say ), '<div class="gn-list gn-rest">' . GuardNgin_UI::rows( $rest, 'missed-more', 20 ) . '</div>' );
		}
		return $card( implode( '', $flag ) );
	}

	/**
	 * Why an address is ignored, in a few words.
	 *
	 * @param string $say See GuardNgin_Missing::why().
	 * @return string
	 */
	private static function reason( $say ) {
		$say   = preg_replace( '~^ignored: (only )?~', '', $say );
		$words = array( 'a robot' => 'Robots only', 'a program' => 'Programs only', 'a person said no' => 'Ignored by a person', 'nobody asked for a week' => 'Not in the last week' );
		return isset( $words[ $say ] ) ? $words[ $say ] : ucfirst( preg_replace( '~^(?=\d+ days?$)~', 'on ', $say ) );
	}

	/**
	 * One address that is worth a look. Its button opens the pop-up "New redirect" with the suggestion in it.
	 *
	 * @param object $one    See GuardNgin_Missing::all().
	 * @param array  $to     Pages that it could lead to.
	 * @param bool   $button Can a redirect be made here? As long as Redirection is on, it answers first.
	 * @return string HTML.
	 */
	private static function missed_row( $one, $to, $button ) {
		$to   = array_slice( array_map( array( 'GuardNgin_Redirect_Test', 'read' ), $to ), 0, 3 );
		$old  = GuardNgin_Redirects::plain( $one->old );
		$note = number_format_i18n( $one->n ) . ' visits' . ( $to ? '. Could lead to ' . implode( ' or ', $to ) : '' ) . ( $button ? '' : '. Make the redirect in the plugin Redirection' );
		return '<div class="gn-row gr-miss">' . GuardNgin_UI::who( null, $old, $note ) . ( $button ? '<button type="button" class="gn-btn gr-js" data-gr="new"' . GuardNgin_UI::data( array( 'key' => $one->k, 'old' => $one->old, 'to' => wp_json_encode( $to ) ) ) . ' aria-haspopup="dialog" aria-label="' . esc_attr( 'Redirect ' . $old ) . '">Redirect</button>' : '' ) . '</div>';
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
			return self::part( 'Taking over from Redirection', '<div class="gn-card gn-box" data-gr-move="on"><p>GuardNgin tests every address with both lists. ' . esc_html( $is['done'] . ' of ' . $is['all'] ) . ' done' . ( $is['nbad'] ? ', ' . (int) $is['nbad'] . ' different' : '' ) . '.</p><span class="gn-bar"><i style="width:' . (int) ( 100 * $is['done'] / max( 1, $is['all'] ) ) . '%"></i></span><p class="gn-note">You can close this page. Then it goes on more slowly.</p><p class="gn-btns"><button type="button" class="gn-btn" data-gr="move-stop">Stop</button></p></div>' );
		}
		if ( GuardNgin_Redirect_Care::taken() ) {
			return self::part( 'The plugin Redirection', '<div class="gn-card gn-box"><p>GuardNgin has its list already, but the plugin is on again and answers first. Switch it off under Plugins.</p><p class="gn-note">Was its list changed since then? Press Undo at "Take the redirects over from the plugin Redirection" in History first.</p></div>' );
		}
		$list  = GuardNgin_Redirect_Move::read();
		$lines = static function ( $rows, $key ) {
			return '<div class="gn-list gr-lines">' . GuardNgin_UI::rows( $rows, $key, 10 ) . '</div>';
		};
		$out   = '';
		if ( 'stuck' === $is['phase'] ) {
			$m    = 'GuardNgin_Redirect_Move'; // lane 156
			$out .= '<p><b>' . esc_html( $m::verdict( $is ) ) . '</b></p>';
			$rows = array();
			foreach ( $is['bad'] as $bad ) {
				$rows[] = '<div class="gn-row">' . GuardNgin_UI::who( null, $bad[0], $m::unasked( $bad ) ? ucfirst( $m::unasked( $bad ) ) . '.' : 'With Redirection: ' . $bad[1] . '. With GuardNgin: ' . $bad[2] . '.' ) . '</div>';
			}
			$out .= $rows ? $lines( $rows, 'bad' ) . ( $m::is_silent( $is ) ? '<p>GuardNgin asks them again ' . ( $m::soon( $is ) ? 'in the next check' : 'in a week' ) . '.</p>' : '<p>Delete or change these in Redirection, and start again.</p>' ) : '';
		}
		$n    = count( $list['rows'] );
		$many = static function ( $n ) {
			return esc_html( 'Redirection has ' . number_format_i18n( $n ) . ( 1 === $n ? ' redirect' : ' redirects' ) );
		};
		if ( 0 === $list['all'] ) {
			// Nothing to take over. With a setting for the whole website it has other work, so nothing is said then.
			return $list['stop'] ? '' : self::part( 'The plugin Redirection', '<div class="gn-card gn-box"><p>It is on, but its list is empty. Switch it off under Plugins, then GuardNgin makes redirects by itself.</p></div>' );
		}
		if ( $list['stop'] || $list['no'] ) {
			$rows = array();
			foreach ( $list['stop'] as $why ) {
				$rows[] = '<div class="gn-row">' . GuardNgin_UI::who( null, 'A setting of Redirection', $why ) . '</div>';
			}
			foreach ( $list['no'] as $no ) {
				$rows[] = '<div class="gn-row">' . GuardNgin_UI::who( null, $no[0], $no[1] ) . '</div>';
			}
			return self::part( 'The plugin Redirection', '<div class="gn-card gn-box">' . $out . '<p>' . $many( $n + count( $list['no'] ) + $list['gone'] ) . '. GuardNgin cannot take over all of it, so Redirection stays and works as before.</p><details class="gn-more" data-key="why"><summary>Why' . GuardNgin_UI::arrow() . '</summary>' . $lines( $rows, 'no' ) . '</details></div>' );
		}
		$off  = $list['off'] + $list['gone'];
		$out .= '<p>' . $many( $n + $list['gone'] ) . ( $off ? ', ' . $off . ' of them ' . ( 1 === $off ? 'is' : 'are' ) . ' off' : '' ) . '. GuardNgin can take ' . ( $list['gone'] ? 'all that are on' : ( 1 === $n ? 'it' : 'all of them' ) ) . ' over. It tests every address, and switches Redirection off only when all answers are the same. Undo is in History.</p>';
		if ( $list['gone'] ) {
			$out .= '<p>' . (int) $list['gone'] . ( 1 === $list['gone'] ? ' that is off cannot be taken over. It stays' : ' that are off cannot be taken over. They stay' ) . ' in the list of Redirection.</p>';
		}
		if ( $list['never'] ) {
			$out .= '<p>' . (int) $list['never'] . ( 1 === $list['never'] ? ' of them does nothing, because another one takes its address first. It comes along, but switched off.' : ' of them do nothing, because others take their addresses first. They come along, but switched off.' ) . '</p>';
		}
		if ( $list['hosts'] ) {
			arsort( $list['hosts'] );
			$names = array();
			foreach ( $list['hosts'] as $host => $many ) {
				$names[] = '<li><b>' . esc_html( $host ) . '</b>, ' . (int) $many . ( 1 === $many ? ' redirect' : ' redirects' ) . '</li>';
			}
			$out .= '<p>These lead to other websites. Do you know all of them? A name that nobody knows can come from a break-in.</p><ul class="gr-hosts">' . implode( '', $names ) . '</ul><label class="gr-check"><input type="checkbox" id="gr-hosts" value="' . esc_attr( implode( ' ', array_keys( $list['hosts'] ) ) ) . '"> <span>Yes, I know these websites</span></label>';
		}
		$out .= '<p class="gn-btns"><button type="button" class="gn-btn gn-main" data-gr="move">Take over from Redirection</button></p>';
		return self::part( 'The plugin Redirection', '<div class="gn-card gn-box">' . $out . '</div>' );
	}
}
