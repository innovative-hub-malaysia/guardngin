<?php
/**
 * Contact forms of Divi: find them, and send a test through one as a visitor.
 *
 * The page is read fresh, with the key of its form. The entry is sent the way the script of Divi sends it. The server compares
 * the list of the fields with the form, so a wrong list is refused like a visitor who changed the page.
 *
 * Closed by itself: the two fields that start the form travel under another name (GuardNgin_Formtest::HIDE). Only a request
 * with the valid secret of this one test gets them back. When the secret is not known, for whatever reason, Divi sees no entry
 * at all and sends nothing to anybody. Then every email of the request goes to the test address, see GuardNgin_Formtest.
 *
 * One object = one form. The same form on several pages counts once.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Divitest
 */
class GuardNgin_Divitest {

	/** Numbers of Divi forms start here: Contact Form 7 has the numbers of posts. */
	const FIRST = 1000000000;

	/** So many different forms are tested. */
	const MAX = 20;

	/** Parts of Divi that visitors see only inside a page. */
	const PARTS = array( 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'et_pb_layout' );

	/** Hooks that get the entry of a form. The last two are for the email, and some add-ons save the entry there. */
	const HOOKS = array( 'et_pb_contact_form_submit', 'et_contact_page_email_to', 'et_contact_page_headers' );

	/** What a page has when its form asks a service whether this is a person. */
	const ROBOTS = '~\bet_pb_recaptcha_enabled\b|g-recaptcha|h-captcha|cf-turnstile|frc-captcha|data-sitekey~i';

	/**
	 * The forms of this website.
	 *
	 * @var array|null Number => form.
	 */
	private static $all = null;

	/**
	 * What is known about this form.
	 *
	 * @var array id, title, page (0 = the home page), part (it is shown by conditions, so its page has to be found), first (page to begin with), pages (how many), set (settings),
	 *            unique, fields (ids).
	 */
	private $is;

	/**
	 * The page as it was read in this request.
	 *
	 * @var array|null See view().
	 */
	private $view = null;

	/**
	 * A form.
	 *
	 * @param array $is See above.
	 */
	private function __construct( $is ) {
		$this->is = $is;
	}

	/**
	 * Number of this form. Another one after a change of its fields or its email: then it is a new form, and is tested again.
	 *
	 * @return int
	 */
	public function id() {
		return $this->is['id'];
	}

	/**
	 * Name: Divi has none, so it is the name of the page.
	 *
	 * @return string
	 */
	public function title() {
		return $this->is['title'];
	}

	/**
	 * The page where it is tested.
	 *
	 * @return int 0 = the home page.
	 */
	public function page() {
		return $this->is['page'];
	}

	/**
	 * On how many pages is it?
	 *
	 * @return int
	 */
	public function pages() {
		return $this->is['pages'];
	}

	/**
	 * The same question as to a form of Contact Form 7.
	 *
	 * @param string $name Name.
	 * @return mixed
	 */
	public function prop( $name ) {
		return 'form' === $name ? $this->is['set'] : null;
	}

	/**
	 * All forms, the same one only once.
	 *
	 * @param bool $fresh Ask the database again.
	 * @return array Number => form.
	 */
	public static function all( $fresh = false ) {
		global $wpdb;
		if ( null !== self::$all && ! $fresh ) {
			return self::$all;
		}
		self::$all = array();
		$parts     = "'" . implode( "','", self::PARTS ) . "'";
		$rows      = $wpdb->get_results( "SELECT ID, post_type, post_title, post_content FROM $wpdb->posts WHERE post_status = 'publish' AND ( post_type IN (" . GuardNgin_Tools::sql_types() . ") OR post_type IN ( $parts ) ) AND post_content LIKE '%[et_pb_contact_form %' ORDER BY post_type = 'page' DESC, ID LIMIT 200" );
		foreach ( (array) $rows as $row ) {
			$page = in_array( $row->post_type, self::PARTS, true ) ? ( 'et_pb_layout' === $row->post_type ? GuardNgin_Places::used( (int) $row->ID ) : 0 ) : (int) $row->ID; // 0 = shown by conditions.
			if ( null === $page ) {
				continue; // Only in the library of Divi.
			}
			$page = (int) $page; // In doubt its page has to be found.
			foreach ( self::in_text( $row->post_content ) as $n => $form ) {
				$id = self::FIRST + hexdec( substr( md5( (string) wp_json_encode( $form['set'] ) ), 0, 7 ) );
				if ( isset( self::$all[ $id ] ) ) {
					++self::$all[ $id ]->is['pages'];
				} elseif ( count( self::$all ) < self::MAX ) {
					$title            = trim( wp_strip_all_tags( (string) $row->post_title ) );
					self::$all[ $id ] = new self( $form + array( 'id' => $id, 'title' => ( '' === $title ? 'Divi ' . (int) $row->ID : $title ) . ( $n ? ' (' . ( $n + 1 ) . ')' : '' ), 'page' => $page, 'part' => 0 === $page, 'first' => $page ? 0 : GuardNgin_Places::first( (int) $row->ID ), 'pages' => 1 ) );
				}
			}
		}
		return self::$all;
	}

	/**
	 * Find the page of a form that is shown by conditions.
	 *
	 * @return bool False = the time is up, ask again.
	 */
	public function locate() {
		if ( ! $this->is['part'] || isset( $this->is['found'] ) ) {
			return true;
		}
		list( $key, $has, $first ) = $this->thing();
		$page                      = GuardNgin_Places::find( $key, $has, $first );
		if ( false === $page ) {
			$this->is['page'] = GuardNgin_Places::known( $key );
			return false;
		}
		$this->at( $page );
		return true;
	}

	/**
	 * What to look for, for a search for many things.
	 *
	 * @return array|null Name, function and first page, see GuardNgin_Places::find(). Null = its page is known.
	 */
	public function thing() {
		return $this->is['part'] ? array(
			'divi-' . $this->is['id'],
			function ( $html ) {
				return (bool) array_filter( self::parse( $html ), array( $this, 'is_it' ) );
			},
			$this->is['first'],
		) : null;
	}

	/**
	 * The answer of a search.
	 *
	 * @param int|null $page Page, 0 = the home page, null = not seen.
	 */
	public function at( $page ) {
		$this->is['page']  = (int) $page;
		$this->is['found'] = null !== $page;
	}

	/**
	 * Is this form of a finished page the one of this object?
	 *
	 * @param array $form See parse().
	 * @return bool
	 */
	private function is_it( $form ) {
		// Pages that were saved long ago have no such id.
		return '' !== $this->is['unique'] && '' !== $form['unique'] ? $form['unique'] === $this->is['unique'] : array_map( 'strtolower', array_column( $form['fields'], 'id' ) ) === $this->is['fields'];
	}

	/**
	 * The forms in the text of a page.
	 *
	 * @param string $text Text with the short codes of Divi. Its values have no quotes and no brackets.
	 * @return array set, unique, fields.
	 */
	public static function in_text( $text ) {
		$out = array();
		preg_match_all( '~\[et_pb_contact_form (.*?)\](.*?)\[/et_pb_contact_form\]~s', (string) $text, $m, PREG_SET_ORDER );
		foreach ( $m as $form ) {
			$a = self::pairs( $form[1] );
			if ( isset( $a['disabled'] ) && 'on' === $a['disabled'] ) {
				continue;
			}
			$fields = array();
			preg_match_all( '~\[et_pb_contact_field (.*?)\]~s', $form[2], $f );
			foreach ( $f[1] as $one ) {
				$one      = self::pairs( $one );
				$fields[] = array_intersect_key( $one, array_flip( array( 'field_id', 'field_type', 'required_mark', 'conditional_logic', 'checkbox_options', 'radio_options', 'select_options', 'booleancheckbox_options' ) ) );
			}
			$out[] = array(
				'set'    => array( array_intersect_key( $a, array_flip( array( 'email', 'custom_message', 'captcha', 'use_spam_service' ) ) ), $fields ),
				'unique' => isset( $a['_unique_id'] ) ? $a['_unique_id'] : '',
				'fields' => array_map( 'strtolower', array_column( $fields, 'field_id' ) ),
			);
		}
		return $out;
	}

	/**
	 * name="value" pairs.
	 *
	 * @param string $text Text.
	 * @return array Name => value.
	 */
	private static function pairs( $text ) {
		preg_match_all( '~([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~', $text, $m, PREG_SET_ORDER );
		$out = array();
		foreach ( $m as $one ) {
			$out[ strtolower( $one[1] ) ] = html_entity_decode( '' !== $one[2] ? $one[2] : ( isset( $one[3] ) ? $one[3] : '' ), ENT_QUOTES, 'UTF-8' );
		}
		return $out;
	}

	/**
	 * Address of the page.
	 *
	 * @return string
	 */
	public function url() {
		return GuardNgin_Places::url( $this->is['page'] );
	}

	/**
	 * Read the page fresh, as a visitor, and find this form there.
	 *
	 * @param bool $again Read it once more: its key counts only for some hours.
	 * @return array why (text, empty = the form is there), try (is it worth to look again?), and what parse() gives.
	 */
	private function view( $again = false ) {
		if ( null !== $this->view && ! $again ) {
			return $this->view;
		}
		if ( ! $this->locate() && ! $this->is['page'] ) {
			return array( 'why' => 'GuardNgin still looks for its page. Send the test again.', 'try' => true );
		}
		if ( isset( $this->is['found'] ) && ! $this->is['found'] && $this->is['part'] && GuardNgin_Places::is_dark( $this->thing()[0] ) ) {
			// lane 155: nobody knows that it is on no page, so the next nights look again.
			$this->view = array( 'why' => 'It is in a part that the theme shows by conditions. GuardNgin did not see it yet, and a page where it can be did not open.', 'try' => true );
			return $this->view;
		}
		if ( isset( $this->is['found'] ) && ! $this->is['found'] ) {
			$this->view = array( 'why' => 'It is in a part that the theme shows by conditions. GuardNgin did not see it on the pages that it opened, such as the home page, so its page is not known.', 'try' => false );
			return $this->view;
		}
		// No saved page has this address, so WordPress makes the page new.
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin_form', wp_rand( 100000, 999999 ), $this->url() ), array( 'timeout' => GuardNgin_Job::cap( 20 ) ) );
		if ( $r['code'] >= 500 && GuardNgin_Job::more( 8 ) ) { // lane 155: a website that breaks off now and then often answers the second time.
			$r = GuardNgin_Tools::get( add_query_arg( 'guardngin_form', wp_rand( 100000, 999999 ), $this->url() ), array( 'timeout' => GuardNgin_Job::cap( 20 ) ) );
		}
		if ( 200 !== $r['code'] ) {
			$this->view = array( 'why' => 'Its page could not be read: ' . $this->url() . ' ' . GuardNgin_Tools::answer( $r ) . '.', 'try' => true );
			return $this->view;
		}
		$all = self::parse( $r['body'] );
		foreach ( $all as $form ) {
			if ( $this->is_it( $form ) ) {
				$this->view = $form + array( 'why' => $form['open'] ? '' : 'The page shows the form without its fields: ' . $this->url() . '.', 'try' => false );
				return $this->view;
			}
		}
		$this->view = array( 'why' => 'It is saved in the page, but visitors do not see it there: ' . $this->url() . '.', 'try' => false );
		return $this->view;
	}

	/**
	 * The Divi forms in a finished page.
	 *
	 * @param string $html Page.
	 * @return array Forms: n (its number on the page), unique, box (its id), open (are its fields there?), says (its message), robots,
	 *               action, hidden (name => value), captcha (name, sum), file, others (fields of an add-on), fields (name, id, type,
	 *               must, label, values).
	 */
	public static function parse( $html ) {
		$bare = preg_replace( '~<(script|style|noscript)\b.*?</\1\s*>|<!--.*?-->~is', '', (string) $html );
		$html = null === $bare ? (string) $html : $bare;
		$out  = array();
		preg_match_all( '~<div\b(?=[^>]*\bet_pb_contact_form_container\b)(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i', $html, $m, PREG_OFFSET_CAPTURE );
		foreach ( $m[0] as $k => $box ) {
			$end  = isset( $m[0][ $k + 1 ] ) ? $m[0][ $k + 1 ][1] : strlen( $html );
			$part = substr( $html, $box[1], $end - $box[1] );
			$a    = self::pairs( $box[0] );
			$form = preg_match( '~<form\b.*?</form\s*>~is', $part, $f ) ? $f[0] : '';
			$out[] = array(
				'n'      => isset( $a['data-form_unique_num'] ) ? preg_replace( '~[^\w-]~', '', $a['data-form_unique_num'] ) : '0',
				'unique' => isset( $a['data-form_unique_id'] ) ? $a['data-form_unique_id'] : '',
				'box'    => isset( $a['id'] ) ? $a['id'] : '',
				'open'   => '' !== $form,
				'says'   => preg_match( '~et-pb-contact-message[^>]*>(.*?)</div>~is', $part, $s ) ? trim( preg_replace( '~\s+~', ' ', html_entity_decode( wp_strip_all_tags( $s[1] ), ENT_QUOTES, 'UTF-8' ) ) ) : '',
				'robots' => 1 === preg_match( self::ROBOTS, $box[0] . $form ),
			) + self::fields( $form );
		}
		return $out;
	}

	/**
	 * The fields of one form, in their order.
	 *
	 * @param string $form HTML from <form to </form>.
	 * @return array See parse().
	 */
	private static function fields( $form ) {
		$out    = array( 'action' => '', 'hidden' => array(), 'captcha' => null, 'file' => false, 'others' => array(), 'fields' => array() );
		$box    = 0;  // Which of Divi's fields we are in. The boxes to tick of one field belong together.
		$values = array();
		$labels = array();
		$select = -1;
		preg_match_all( '~<(form|p|input|textarea|select|option|label)\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>([^<]*)~i', $form, $tags, PREG_SET_ORDER );
		foreach ( $tags as $tag ) {
			$is    = strtolower( $tag[1] );
			$a     = self::pairs( $tag[2] );
			$class = isset( $a['class'] ) ? ' ' . $a['class'] . ' ' : '';
			$name  = isset( $a['name'] ) ? $a['name'] : '';
			$type  = 'input' === $is ? strtolower( isset( $a['type'] ) ? $a['type'] : 'text' ) : $is;
			$value = isset( $a['value'] ) ? $a['value'] : '';
			if ( 'form' === $is ) {
				$out['action'] = isset( $a['action'] ) ? $a['action'] : '';
			} elseif ( 'p' === $is ) {
				$box += false !== strpos( $class, ' et_pb_contact_field ' ) ? 1 : 0;
			} elseif ( 'label' === $is ) {
				isset( $a['for'] ) && $labels[ $a['for'] ] = trim( html_entity_decode( $tag[3], ENT_QUOTES, 'UTF-8' ) );
			} elseif ( 'option' === $is ) {
				if ( isset( $out['fields'][ $select ] ) ) {
					$out['fields'][ $select ]['values'][] = $value;
				}
			} elseif ( 'file' === $type ) {
				// lane vault-files: the button of Form Vault has no name, so the form never sends it. The test sends no file either.
				$out['file'] = $out['file'] || '' !== $name || false === strpos( $class, ' fv-file-pick ' );
			} elseif ( in_array( $type, array( 'submit', 'button', 'reset', 'image' ), true ) ) {
				continue;
			} elseif ( false !== strpos( $class, ' et_pb_contact_captcha ' ) ) {
				$out['captcha'] = array( $name, ( isset( $a['data-first_digit'] ) ? (int) $a['data-first_digit'] : 0 ) + ( isset( $a['data-second_digit'] ) ? (int) $a['data-second_digit'] : 0 ) );
			} elseif ( 'checkbox' === $type && ( '' === $name || 0 === strpos( $name, 'et_pb_contact_' ) ) ) {
				$values[ $box ][] = $value;
			} elseif ( isset( $a['data-original_id'] ) && 0 === strpos( $name, 'et_pb_contact_' ) ) {
				$last = end( $out['fields'] );
				if ( 'radio' === $type && $last && $last['name'] === $name ) {
					$values[ $box ][] = $value;
					continue;
				}
				$out['fields'][] = array(
					'name'   => $name,
					'id'     => $a['data-original_id'],
					'type'   => 'radio' === $type ? 'radio' : ( isset( $a['data-field_type'] ) ? $a['data-field_type'] : 'text' ),
					'must'   => isset( $a['data-required_mark'] ) && 'required' === $a['data-required_mark'],
					'label'  => isset( $a['placeholder'] ) ? $a['placeholder'] : '',
					'for'    => isset( $a['id'] ) ? $a['id'] : '',
					'box'    => $box,
					'values' => array(),
				) + ( false !== strpos( $class, ' fv-file-text ' ) ? array( 'vault' => true ) : array() ); // lane vault-files
				$select = 'select' === $is ? count( $out['fields'] ) - 1 : -1;
				if ( 'radio' === $type ) {
					$values[ $box ][] = $value;
				}
			} elseif ( 'hidden' === $type ) {
				$out['hidden'][ $name ] = $value;
			} elseif ( 0 === strpos( $name, 'et_pb_contact_et_number_' ) ) {
				$out['hidden'][ $name ] = ''; // A trap for robots: it must stay empty.
			} elseif ( '' !== $name ) {
				$out['others'][] = $name;
			}
		}
		foreach ( $out['fields'] as $k => $f ) {
			if ( '' !== $f['for'] && ! empty( $labels[ $f['for'] ] ) && ! in_array( $f['type'], array( 'radio', 'checkbox', 'booleancheckbox' ), true ) ) {
				$out['fields'][ $k ]['label'] = $labels[ $f['for'] ];
			}
			if ( ! $f['values'] && isset( $values[ $f['box'] ] ) ) {
				$out['fields'][ $k ]['values'] = $values[ $f['box'] ];
			}
			unset( $out['fields'][ $k ]['for'], $out['fields'][ $k ]['box'] );
		}
		return $out;
	}

	/**
	 * Reasons why this form cannot be tested. Reads the page.
	 *
	 * @return array|null Status, reason, unknown ("try" or "never"), and a word for reasons that many forms share.
	 */
	public function refuse() {
		$v = $this->view();
		if ( $v['why'] ) {
			return array( 'info', $v['why'], $v['try'] ? 'try' : 'never', '' );
		}
		if ( $v['robots'] ) {
			return array( 'info', 'The form asks a service such as reCAPTCHA whether the visitor is a person. GuardNgin is a program, so it cannot send this form. Please test it yourself: fill it in once, and look if the email arrives.', 'never', 'robots' );
		}
		if ( $v['file'] || $v['others'] ) {
			return array( 'info', ( $v['file'] ? 'The form has a field for a file.' : 'The form has fields that are not from Divi: ' . GuardNgin_Tools::join( $v['others'] ) . '.' ) . ' Please test it yourself: fill it in once, and look if the email arrives.', 'never', '' );
		}
		$fields = self::fill( $v, 'a@example.com' );
		return is_string( $fields ) ? array( 'info', $fields . ' A person must test it.', 'never', '' ) : null;
	}

	/**
	 * What the browser of a visitor sends.
	 *
	 * @param array  $v     Form, see parse().
	 * @param string $email Test address.
	 * @return array|string Fields, or the reason why it cannot be done.
	 */
	public static function fill( $v, $email ) {
		$post = $v['hidden'];
		$list = array();
		if ( ! $v['fields'] ) {
			return 'The form has no fields.';
		}
		foreach ( $v['fields'] as $f ) {
			$value = self::value( $f, $email );
			if ( '' === $value && $f['must'] ) {
				return 'The field "' . ( '' === $f['label'] ? $f['id'] : $f['label'] ) . '" has nothing to choose.';
			}
			$post[ $f['name'] ] = $value;
			$list[]             = array(
				'field_id'      => $f['name'],
				'original_id'   => $f['id'],
				'required_mark' => $f['must'] ? 'required' : 'not_required',
				'field_type'    => $f['type'],
				// Divi takes every backslash out of the list, so nothing in it may need one.
				'field_label'   => trim( str_replace( array( '"', '\\' ), array( '&quot;', '' ), preg_replace( '~[\x00-\x1f]+~', ' ', $f['label'] ) ) ),
			);
		}
		if ( $v['captcha'] ) {
			$post[ $v['captcha'][0] ] = (string) $v['captcha'][1];
		}
		$post[ 'et_pb_contact_email_fields_' . $v['n'] ] = (string) wp_json_encode( $list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$post['token']                                   = '';
		return $post;
	}

	/**
	 * Value for a field.
	 *
	 * @param array  $f     Field.
	 * @param string $email Test address.
	 * @return string
	 */
	private static function value( $f, $email ) {
		$about = $f['id'] . ' ' . $f['label'];
		if ( in_array( $f['type'], array( 'select', 'radio', 'checkbox', 'booleancheckbox' ), true ) ) {
			$list = array_values( array_filter( array_map( 'trim', $f['values'] ), 'strlen' ) );
			return $list ? $list[0] : '';
		}
		if ( ! empty( $f['vault'] ) ) {
			return GuardNgin_Formtest::WORD; // lane vault-files: the name of a file, whatever the field is called, such as "Photo of your phone".
		}
		if ( 'email' === $f['type'] || ( 'input' === $f['type'] && preg_match( '~\be-?mail~i', $about ) ) ) {
			return $email;
		}
		if ( 'input' === $f['type'] && preg_match( '~phone|mobile|whats ?app|telefon|\b(?:tel|hp|fax)\b|contact (?:no|number)|电话|手机~iu', $about ) ) {
			return (string) GuardNgin_Settings::get( 'test_phone' );
		}
		if ( 'input' === $f['type'] && preg_match( '~country~i', $about ) && GuardNgin_Settings::get( 'test_country' ) ) {
			return (string) GuardNgin_Settings::get( 'test_country' );
		}
		return 'text' === $f['type'] ? GuardNgin_Formtest::WORD . ' - this is a test by GuardNgin.' : GuardNgin_Formtest::WORD;
	}

	/**
	 * Send one test.
	 *
	 * @param array  $also  Add-ons that may get the entry too. When the website finds another one, nothing is sent.
	 * @param string $email Test address.
	 * @return array state (as Contact Form 7 says it, "others", "old key", "unknown" or empty), code, more (add-ons, or the message), vault
	 *               (its name in Form Vault), seen (the add-ons that got it, null = not known).
	 */
	public function send( $also, $email ) {
		$v    = $this->view( true );
		$post = $v['why'] ? $v['why'] : self::fill( $v, $email );
		if ( is_string( $post ) ) {
			return array( 'state' => 'unknown', 'code' => 0, 'more' => array( $post ), 'vault' => '', 'seen' => null );
		}
		$send = array();
		foreach ( $post as $name => $value ) {
			$send[ ( GuardNgin_Formtest::hidden_name( $name ) ? GuardNgin_Formtest::HIDE : '' ) . $name ] = $value;
		}
		$send[ GuardNgin_Formtest::FIELD ] = GuardNgin_Formtest::open( $also );
		$to                                = GuardNgin_Tools::same_site( $v['action'] ) ? $v['action'] : $this->url();
		$from                              = $this->url();
		$r                                 = GuardNgin_Pace::ask(
			static function ( $seconds ) use ( $to, $from, $send ) {
				return wp_remote_post(
					$to,
					array(
						'timeout'     => $seconds,
						'redirection' => 0,
						'user-agent'  => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
						'headers'     => array( 'X-Requested-With' => 'XMLHttpRequest', 'Referer' => $from, 'Accept' => 'text/html, */*;q=0.1' ),
						'body'        => $send,
					)
				);
			},
			GuardNgin_Job::cap( 30 )
		);
		$out = array( 'state' => '', 'code' => 'no answer', 'more' => array(), 'vault' => '' !== $v['unique'] ? $v['unique'] : ( '' !== $v['box'] ? $v['box'] : $v['n'] ), 'seen' => null );
		if ( is_wp_error( $r ) ) {
			return $out; // The secret stays: the server may still be working on it.
		}
		GuardNgin_Formtest::close();
		$out['code'] = (int) wp_remote_retrieve_response_code( $r );
		$body        = (string) wp_remote_retrieve_body( $r );
		$h           = wp_remote_retrieve_headers( $r );
		$h           = array_change_key_case( is_object( $h ) ? $h->getAll() : (array) $h );
		if ( isset( $h[ GuardNgin_Formtest::HEADER ] ) && is_string( $h[ GuardNgin_Formtest::HEADER ] ) ) {
			$out['seen'] = array_values( array_filter( explode( ',', rawurldecode( $h[ GuardNgin_Formtest::HEADER ] ) ), 'strlen' ) );
		}
		$said        = json_decode( $body, true );
		if ( is_array( $said ) && isset( $said['guardngin'] ) ) {
			$out['state'] = (string) $said['guardngin'];
			$out['more']  = isset( $said['also'] ) ? array_map( 'strval', (array) $said['also'] ) : array();
			return $out;
		}
		foreach ( 200 === $out['code'] ? self::parse( $body ) : array() as $form ) {
			if ( $form['n'] === $v['n'] ) {
				$out['state'] = $form['open'] ? ( '' === $form['says'] ? 'unknown' : 'validation_failed' ) : 'mail_sent';
				$out['more']  = '' === $form['says'] ? array() : array( $form['says'] );
			}
		}
		return $out;
	}
}
