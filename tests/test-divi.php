<?php
/**
 * Tests: contact forms of Divi, found in the pages and tested as a visitor.
 *
 * The website here is as strict as Divi: the key of the page, the trap for robots, the field with the sum, the list of the
 * fields against the form in the page, and "thank you" whatever the email did.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'forms_site' ) ) {
	require __DIR__ . '/test-second.php';
}
if ( ! class_exists( 'Answered', false ) ) {
	require __DIR__ . '/test-keys.php';
}
if ( ! function_exists( 'nocache_headers' ) ) {
	function nocache_headers() {}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $n, $a ) {
		return $n === 'key of ' . $a ? 1 : false;
	}
}

if ( ! function_exists( 'form_vault_has_test' ) ) {
	function form_vault_has_test( $form, $since ) {
		$GLOBALS['fv']['asked'] = array( (string) $form, $since );
		return $GLOBALS['fv']['test'];
	}
}

/** Pages with forms, as one question to the database gives them. */
class Divi_Db extends Fake_Db {
	public $divi = array();
	public $used = array();
	public $newest = array(); // Kind => pages to open.
	public function get_col( $q ) {
		if ( is_string( $q ) && 0 === strpos( $q, 'SELECT ID FROM wp_posts' ) ) {
			return array_column( array_filter( $this->divi, static function ( $p ) {
				return 'page' !== $p->post_type;
			} ), 'ID' );
		}
		return is_array( $q ) && false !== strpos( $q[0], 'post_type = %s AND' ) ? ( isset( $this->newest[ $q[1][0] ] ) ? $this->newest[ $q[1][0] ] : array() ) : parent::get_col( $q );
	}
	public function get_results( $q = null ) {
		if ( is_array( $q ) && strpos( $q[0], 'ID <= %d' ) ) {
			$out = array();
			foreach ( $this->used as $part => $page ) {
				$out[] = (object) array( 'ID' => $page, 'post_type' => 'page', 'post_content' => '[et_pb_row global_module="' . $part . '"]' );
			}
			return $out;
		}
		return is_string( $q ) && false !== strpos( $q, '[et_pb_contact_form ' ) ? $this->divi : array();
	}
}

/** One field of a form. */
function divi_field( $id, $type = 'input', $more = '' ) {
	return '[et_pb_contact_field field_id="' . $id . '" field_title="' . ucfirst( $id ) . '"' . ( 'input' === $type ? '' : ' field_type="' . $type . '"' ) . ' ' . $more . '][/et_pb_contact_field]';
}

/** A form in the text of a page. */
function divi_text( $fields = null, $set = '', $unique = 'u-1' ) {
	$fields = null === $fields ? divi_field( 'Name' ) . divi_field( 'Email', 'email' ) . divi_field( 'Phone', 'input', 'required_mark="off"' ) . divi_field( 'Message', 'text' ) : $fields;
	return '[et_pb_section][et_pb_contact_form email="client@example.com" title="Ask us" ' . ( $unique ? '_unique_id="' . $unique . '" ' : '' ) . $set . ' button_text_color="#fff"]' . $fields . '[/et_pb_contact_form][/et_pb_section]';
}

/** The website. */
class Divi_Site {
	public static $pages  = array(); // Address => text.
	public static $key    = 'key of et-pb-contact-form-submit';
	public static $body   = '';      // Class or HTML that a page has too.
	public static $posts  = array();
	public static $code   = 200;
	public static $front  = null;    // Code that connects only in the page of a visitor.
	public static $says   = '';      // Another plugin says no.

	/** HTML of one field. */
	private static function field( $a, $n ) {
		$id   = strtolower( $a['field_id'] );
		$type = isset( $a['field_type'] ) ? $a['field_type'] : 'input';
		$must = isset( $a['required_mark'] ) && 'off' === $a['required_mark'] ? 'not_required' : 'required';
		$name = "et_pb_contact_{$id}_$n";
		$data = 'data-required_mark="' . $must . '" data-field_type="' . $type . '" data-original_id="' . $id . '"';
		$list = isset( $a[ $type . '_options' ] ) ? explode( '|', $a[ $type . '_options' ] ) : array();
		$html = '<p class="et_pb_contact_field et_pb_contact_field_0 et_pb_contact_field_half" data-id="' . $id . '" data-type="' . $type . '"><label for="' . $name . '" class="et_pb_contact_form_label">' . $a['field_title'] . '</label>';
		if ( 'text' === $type ) {
			return $html . "<textarea name=\"$name\" id=\"$name\" class=\"et_pb_contact_message input\" $data placeholder=\"{$a['field_title']}\"></textarea></p>";
		}
		if ( 'checkbox' === $type || 'booleancheckbox' === $type ) {
			$html .= "<input class=\"et_pb_checkbox_handle\" type=\"hidden\" name=\"$name\" $data>";
			foreach ( $list as $k => $v ) {
				$html .= '<span class="et_pb_contact_field_checkbox"><input type="checkbox" id="' . "et_pb_contact_{$id}_{$n}_$k" . '" class="input" value="' . $v . '" data-id="' . $k . '"><label for="et_pb_contact_' . "{$id}_{$n}_$k" . '"><i></i>' . $v . '</label></span>';
			}
			return $html . '</p>';
		}
		if ( 'radio' === $type ) {
			foreach ( $list as $k => $v ) {
				$html .= "<span class=\"et_pb_contact_field_radio\"><input type=\"radio\" id=\"{$name}_$k\" class=\"input\" value=\"$v\" name=\"$name\" $data><label for=\"{$name}_$k\"><i></i>$v</label></span>";
			}
			return $html . '</p>';
		}
		if ( 'select' === $type ) {
			$html .= "<select id=\"$name\" class=\"et_pb_contact_select input\" name=\"$name\" $data><option value=\"\">{$a['field_title']}</option>";
			foreach ( $list as $v ) {
				$html .= "<option value=\"$v\">$v</option>";
			}
			return $html . '</select></p>';
		}
		if ( 0 === strpos( $id, 'fv-file' ) ) { // lane vault-files: as Form Vault draws a field for a file.
			return str_replace( '<p class="', '<p class="fv-file ', $html ) . "<input tabindex=\"-1\" aria-hidden=\"true\" autocomplete=\"off\" value=\"\" type=\"text\" id=\"$name\" class=\"input fv-file-text\" name=\"$name\" $data placeholder=\"{$a['field_title']}\"><input type=\"file\" class=\"fv-file-pick\" id=\"fv-$name\" accept=\"image/jpeg,image/png,application/pdf\"><input type=\"hidden\" class=\"fv-file-token\" name=\"dfv_file[$name]\" value=\"\"><label class=\"input fv-file-box\" for=\"fv-$name\"><span class=\"fv-file-title\">{$a['field_title']}</span><span class=\"fv-file-say\" role=\"status\" data-hint=\"JPG\">JPG</span></label><button type=\"button\" class=\"fv-file-x\" aria-label=\"Remove the file\" hidden>&times;</button></p>";
		}
		return $html . "<input type=\"text\" id=\"$name\" class=\"input\" value=\"\" name=\"$name\" $data placeholder=\"{$a['field_title']}\"></p>";
	}

	/** Attributes of a short code, as WordPress reads them. */
	public static function atts( $text ) {
		preg_match_all( '~(\w+)="([^"]*)"~', $text, $m );
		return $m[1] ? array_combine( $m[1], $m[2] ) : array();
	}

	/** The page. $post = the entry, null = a visit. */
	public static function page( $url, $post = null ) {
		$html = '<html><head><script>var a = "<div class=\'et_pb_contact_form_container\'>";</script></head><body class="' . '">';
		preg_match_all( '~\[et_pb_contact_form (.*?)\](.*?)\[/et_pb_contact_form\]~s', self::$pages[ strtok( $url, '?&' ) . ( preg_match( '~\?(p=\d+)~', $url, $p ) ? '?' . $p[1] : '' ) ], $m, PREG_SET_ORDER );
		foreach ( $m as $n => $form ) {
			$a = self::atts( $form[1] );
			preg_match_all( '~\[et_pb_contact_field (.*?)\]~', $form[2], $f );
			$fields = array_map( array( __CLASS__, 'atts' ), $f[1] );
			$sum    = ! isset( $a['captcha'] ) || 'on' === $a['captcha'];
			$says   = '';
			$bad    = true;
			$key    = isset( $post[ "_wpnonce-et-pb-contact-form-submitted-$n" ] ) && wp_verify_nonce( $post[ "_wpnonce-et-pb-contact-form-submitted-$n" ], 'et-pb-contact-form-submit' );
			if ( $key && isset( $post[ "et_pb_contactform_submit_$n" ] ) && empty( $post[ "et_pb_contact_et_number_$n" ] ) ) {
				$bad  = false;
				$want = array();
				foreach ( $fields as $one ) {
					$want[] = array( isset( $one['field_type'] ) ? $one['field_type'] : 'input', strtolower( $one['field_id'] ), isset( $one['required_mark'] ) ? $one['required_mark'] : 'on' );
				}
				$is   = array();
				$list = json_decode( str_replace( '\\', '', addslashes( $post[ "et_pb_contact_email_fields_$n" ] ) ), true );
				$data = array();
				foreach ( (array) $list as $one ) {
					$is[]  = array( $one['field_type'], $one['original_id'], 'required' === $one['required_mark'] ? 'on' : 'off' );
					$value = isset( $post[ $one['field_id'] ] ) ? trim( $post[ $one['field_id'] ] ) : '';
					if ( 'required' === $one['required_mark'] && '' === $value ) {
						$bad  = true;
						$says = 'Make sure you fill in all required fields.';
					}
					$data[ $one['original_id'] ] = array( 'value' => $value, 'label' => $one['field_label'] );
				}
				if ( $sum && empty( $post[ "et_pb_contact_captcha_$n" ] ) ) {
					$bad  = true;
					$says = 'Make sure you entered the captcha.';
				}
				if ( $is !== $want ) {
					$bad  = true;
					$says = 'Invalid submission.';
				}
				if ( self::$says ) {
					$bad  = true;
					$says = self::$says;
				}
				if ( ! $bad ) {
					$text = '';
					foreach ( $data as $id => $one ) {
						$text .= $one['label'] . ': ' . $one['value'] . "\r\n";
					}
					if ( ! wp_mail( 'client@example.com', 'New Message From Us', $text, array( 'From: "x" <mail@example.com>', 'Bcc: boss@example.com' ) ) ) {
						GuardNgin_Maillog::failed( new WP_Error( 'x', 'Could not connect', array( 'to' => array( 'test@example.net' ), 'subject' => '[IHTEST www.example.com] New Message' ) ) );
					}
					$says = 'Thanks for contacting us';
				}
				foreach ( isset( $GLOBALS['wp_filter']['et_pb_contact_form_submit'] ) ? $GLOBALS['wp_filter']['et_pb_contact_form_submit']->callbacks : array() as $all ) {
					foreach ( $all as $one ) {
						call_user_func( $one['function'], $data, $bad );
					}
				}
			}
			$html .= '<div id="et_pb_contact_form_' . $n . '" class="et_pb_module et_pb_contact_form_' . $n . ' et_pb_contact_form_container clearfix' . ( isset( $a['use_spam_service'] ) && 'on' === $a['use_spam_service'] ? ' et_pb_recaptcha_enabled' : '' ) . '" data-form_unique_num="' . $n . '"' . ( isset( $a['_unique_id'] ) ? ' data-form_unique_id="' . $a['_unique_id'] . '"' : '' ) . '><h1 class="et_pb_contact_main_title">Ask us</h1><div class="et-pb-contact-message"><p>' . $says . '</p></div>';
			if ( $bad ) {
				$html .= '<div class="et_pb_contact"><form class="et_pb_contact_form clearfix" method="post" action="' . str_replace( '&', '&#038;', $url ) . '">';
				foreach ( $fields as $one ) {
					$html .= self::field( $one, $n );
				}
				$html .= '<input type="hidden" value="et_contact_proccess" name="et_pb_contactform_submit_' . $n . '"/><div class="et_contact_bottom_container">';
				$html .= $sum ? '<div class="et_pb_contact_right"><p class="clearfix"><span class="et_pb_contact_captcha_question">3 + 9</span> = <input type="text" size="2" class="input et_pb_contact_captcha" data-first_digit="3" data-second_digit="9" value="" name="et_pb_contact_captcha_' . $n . '" data-required_mark="required" autocomplete="off"></p></div>' : '';
				$html .= '<button type="submit" name="et_builder_submit_button" class="et_pb_contact_submit et_pb_button">Send</button></div><input type="hidden" id="k' . $n . '" name="_wpnonce-et-pb-contact-form-submitted-' . $n . '" value="' . self::$key . '" /><input type="hidden" name="_wp_http_referer" value="/x" />' . self::$body . '</form></div>';
			}
			$html .= '</div>';
		}
		return $html . '</body></html>';
	}
}

/** A website with these pages: number => text. $types = number => kind of post. */
function divi_site( $pages, $types = array(), $plugins = array() ) {
	forms_site( $plugins );
	unset( $GLOBALS['options'][ GuardNgin_Check_Forms::LAST ], $GLOBALS['options'][ GuardNgin_Maillog::OPTION ] );
	// Somebody has pressed the button for the first test of this website, see the part about the first click.
	$GLOBALS['options'][ GuardNgin_Check_Forms::AUTO ] = array( GuardNgin_Check_Forms::DIVI => array( 'time' => 1 ) );
	$GLOBALS['fv']['test'] = null;
	$GLOBALS['mails']   = array();
	$GLOBALS['mail_ok'] = true;
	$GLOBALS['wpdb']    = new Divi_Db();
	Divi_Site::$key     = 'key of et-pb-contact-form-submit';
	Divi_Site::$body    = '';
	Divi_Site::$code    = 200;
	Divi_Site::$front   = null;
	Divi_Site::$says    = '';
	Divi_Site::$pages   = array();
	Divi_Site::$posts   = array();
	foreach ( $pages as $id => $text ) {
		$type                      = isset( $types[ $id ] ) ? $types[ $id ] : 'page';
		$GLOBALS['wpdb']->divi[]   = (object) array( 'ID' => $id, 'post_type' => $type, 'post_title' => "Page $id", 'post_content' => $text );
		Divi_Site::$pages[ 'page' === $type ? get_permalink( $id ) : home_url( '/' ) ] = $text;
	}
	$GLOBALS['server']      = static function ( $url ) {
		$is = strtok( $url, '?&' ) . ( preg_match( '~\?(p=\d+)~', $url, $p ) ? '?' . $p[1] : '' );
		return isset( Divi_Site::$pages[ $is ] ) ? array( 'code' => 200, 'headers' => array(), 'body' => Divi_Site::page( $url ) ) : array( 'code' => 404, 'headers' => array(), 'body' => '' );
	};
	$GLOBALS['post_server'] = static function ( $url, $args ) {
		Divi_Site::$posts[] = $args['body'];
		if ( 200 !== Divi_Site::$code ) {
			return Divi_Site::$code ? array( 'code' => Divi_Site::$code, 'headers' => array(), 'body' => 'no' ) : new WP_Error( 'x', 'timeout' );
		}
		$keep = array( $_POST, $GLOBALS['hooks'], isset( $GLOBALS['wp_filter'] ) ? $GLOBALS['wp_filter'] : null );
		request( $args['body'] );
		if ( Divi_Site::$front ) {
			call_user_func( Divi_Site::$front );
		}
		try {
			do_action( 'template_redirect' );
			$all  = GuardNgin_Check_Forms::connected( GuardNgin_Divitest::HOOKS );
			$body = Divi_Site::page( $url, $_POST );
		} catch ( Answered $e ) {
			$body = json_encode( $e->data );
		}
		$seen = $_POST;
		request();
		list( $_POST, $GLOBALS['hooks'], $GLOBALS['wp_filter'] ) = $keep;
		$GLOBALS['divi_seen'] = $seen;
		return array( 'code' => 200, 'headers' => isset( $all ) ? array( 'X-GuardNgin-Also' => rawurlencode( implode( ',', $all ) ) ) : array(), 'body' => $body );
	};
	GuardNgin_Divitest::all( true );
}

/** The points of a run. */
function divi_points( $timed = false ) {
	GuardNgin_Runner::$timed = $timed;
	$job                     = new GuardNgin_Job();
	do {
		$out = GuardNgin_Check_Forms::divi( $job );
	} while ( null === $out );
	GuardNgin_Runner::$timed = false;
	return $out;
}

/** Connect an add-on to the hook of Divi. */
function divi_add_on( $name, $code = '' ) {
	add_on( $name, $code );
	$GLOBALS['wp_filter']['et_pb_contact_form_submit'] = $GLOBALS['wp_filter']['wpcf7_mail_sent'];
	unset( $GLOBALS['wp_filter']['wpcf7_mail_sent'] );
}

group( 'divi: forms are found', static function () {
	divi_site(
		array( 11 => divi_text(), 12 => str_replace( 'u-1', 'u-2', divi_text() ), 13 => divi_text( divi_field( 'Name' ), '', 'u-3' ) . divi_text( divi_field( 'Name' ) . divi_field( 'City' ), '', 'u-4' ), 14 => divi_text( null, 'disabled="on"', 'u-5' ), 20 => divi_text( divi_field( 'Foot' ), '', 'u-6' ), 21 => divi_text( divi_field( 'Lib' ), '', 'u-7' ), 22 => divi_text( divi_field( 'Used' ), '', 'u-8' ) ),
		array( 20 => 'et_footer_layout', 21 => 'et_pb_layout', 22 => 'et_pb_layout' )
	);
	$GLOBALS['wpdb']->used = array( 22 => 12 );
	$GLOBALS['types']      = array( 'page' => true, 'et_pb_layout' => false, 'et_footer_layout' => false );
	delete_option( GuardNgin_Places::PARTS );
	$all                   = GuardNgin_Divitest::all( true );
	same( 'the same form counts once, a switched off one and one that is only in the library do not count', array( array( 'Page 11', 11, 2 ), array( 'Page 13', 13, 1 ), array( 'Page 13 (2)', 13, 1 ), array( 'Page 20', 0, 1 ), array( 'Page 22', 12, 1 ) ), array_map( static function ( $f ) {
		return array( $f->title(), $f->page(), $f->pages() );
	}, array_values( $all ) ) );
	unset( $GLOBALS['types'] );
	same( 'numbers for the buttons', true, min( array_keys( $all ) ) >= GuardNgin_Divitest::FIRST && max( array_keys( $all ) ) < 2147483647 );
	$old = array_key_first( $all );
	divi_site( array( 11 => str_replace( '#fff', '#000', divi_text() ) ) );
	same( 'a new color is the same form', $old, array_key_first( GuardNgin_Divitest::all( true ) ) );
	divi_site( array( 11 => str_replace( 'client@', 'other@', divi_text() ) ) );
	same( 'a new address is a new form', true, array_key_first( GuardNgin_Divitest::all( true ) ) !== $old );
} );

group( 'divi: a footer that only some pages show', static function () {
	$reset = static function () {
		delete_option( GuardNgin_Places::OPTION );
		delete_option( GuardNgin_Places::PARTS );
		GuardNgin_Places::$html = array();
	};
	$was  = isset( $GLOBALS['types'] ) ? $GLOBALS['types'] : null;
	$home = home_url( '/' );
	$GLOBALS['types'] = array( 'page' => true, 'project' => true );
	$only = static function ( $id ) use ( $reset, $home ) {
		$reset();
		divi_site( array( 20 => divi_text() ), array( 20 => 'et_footer_layout' ) );
		$GLOBALS['wpdb']->newest = array( 'page' => array( '31' ), 'project' => array( '41' ) );
		$text = Divi_Site::$pages[ $home ];
		Divi_Site::$pages = array( $home => '', get_permalink( 31 ) => '' ) + array( get_permalink( $id ) => $text );
	};
	$only( 41 );
	$one = divi_points()[0];
	same( 'footer: its form is found on a project', array( 'Form "Page 20": not tested yet', 41 ), array( $one['title'], array_values( GuardNgin_Divitest::all() )[0]->page() ) );
	GuardNgin_Places::$html = array();
	same( 'footer: and a test goes through there', 'ok', GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all( true ) ) )['status'] );
	$only( 99 );
	$one = divi_points()[0];
	same( 'footer: on none of the pages that were opened', array( 'info', 1 ), array( $one['status'], substr_count( $one['detail'], 'so its page is not known' ) ) );
	// 12 footers with a form each, and a page with a form of its own. The search opens every page once for all of them.
	$reset();
	$texts = array( 11 => divi_text( divi_field( 'Own' ), '', 'own' ) );
	$types = array();
	for ( $i = 20; $i < 32; $i++ ) {
		$texts[ $i ] = divi_text( divi_field( "F$i" ), '', "foot-$i" );
		$types[ $i ] = 'et_footer_layout';
	}
	divi_site( $texts, $types );
	$GLOBALS['wpdb']->newest = array( 'page' => array( '41', '42', '43' ), 'project' => array( '51' ) );
	Divi_Site::$pages[ $home ] = $texts[20] . $texts[21];
	$n                         = 0;
	$web                       = $GLOBALS['server'];
	$GLOBALS['server']         = static function ( $url ) use ( &$n, $web ) {
		$n += strpos( $url, 'guardngin_form' ) ? 0 : 1;
		return $web( $url );
	};
	$all = divi_points();
	same( 'footer: 12 of them, and 5 pages opened', array( 13, 5, 'Form "Page 11": not tested yet', 10 ), array( count( $all ), $n, $all[0]['title'], count( preg_grep( '~so its page is not known~', array_column( $all, 'detail' ) ) ) ) );
	$reset();
	$GLOBALS['types'] = $was;
	if ( null === $was ) {
		unset( $GLOBALS['types'] );
	}
} );

group( 'divi: a test', static function () {
	$options = divi_field( 'Topic', 'select', 'select_options="One|Two"' ) . divi_field( 'Way', 'radio', 'radio_options="Phone|Mail"' ) . divi_field( 'Agree', 'booleancheckbox', 'booleancheckbox_options="I agree"' ) . divi_field( 'Days', 'checkbox', 'checkbox_options="Monday|Friday" required_mark="off"' );
	divi_site( array( 11 => divi_text( divi_field( 'Name' ) . divi_field( 'Email', 'email' ) . divi_field( 'Mobile' ) . $options . divi_field( 'Message', 'text' ) ) ) );
	same( 'check now sends nothing', array( 'Form "Page 11": not tested yet', array() ), array( divi_points()[0]['title'], Divi_Site::$posts ) );
	$i  = divi_points( true )[0];
	$id = array_key_first( GuardNgin_Divitest::all() );
	same( 'the timer tests it', array( 'forms-test-' . $id, 'ok', 'Form "Page 11": test sent', $id ), array( $i['id'], $i['status'], $i['title'], $i['form'] ) );
	same( 'only to the test address', array( array( 'test@example.net' ), 1 ), array( receivers(), count( $GLOBALS['mails'] ) ) );
	$mail = $GLOBALS['mails'][0];
	same( 'its subject', 0, strpos( $mail['subject'], '[IHTEST www.example.com] New Message' ) );
	same( 'who gets a real one is in the text', 1, preg_match( '~A real enquiry goes to: client@example\.com, Bcc boss@example\.com\.$~', $mail['body'] ) );
	same( 'the values', array( 1, 1, 1, 1, 1, 1 ), array( preg_match( '~^Name: IHTEST\r~', $mail['body'] ), preg_match( '~Email: test@example\.net\r~', $mail['body'] ), preg_match( '~Mobile: 0123456789\r~', $mail['body'] ), preg_match( '~: One\r~', $mail['body'] ), preg_match( '~: Phone\r~', $mail['body'] ), preg_match( '~: I agree\r~', $mail['body'] ) ) );
	same( 'nobody sees our own fields', array(), preg_grep( '~guardngin~', array_keys( $GLOBALS['divi_seen'] ) ) );
	same( 'the secret is used up', false, get_option( GuardNgin_Formtest::TOKEN ) );
	same( 'no address in the notes of GuardNgin', 0, preg_match( '~client@|boss@|test@~', serialize( array( get_option( GuardNgin_Maillog::OPTION ), get_option( GuardNgin_Check_Forms::LAST ) ) ) ) );
	divi_points( true );
	same( 'once a month', 1, count( Divi_Site::$posts ) );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][ $id ]['time'] = time() - 26 * 86400;
	divi_points( true );
	same( 'and the next month again', 2, count( Divi_Site::$posts ) );
	same( 'the button', array( 'ok', 1 ), array( GuardNgin_Check_Forms::send( $id )['status'], preg_match( '~^This sends one test entry\. The email goes to the address for tests~', GuardNgin_Check_Forms::warning( $id ) ) ) );
	same( 'a form that is gone', array( null, '' ), array( GuardNgin_Check_Forms::send( $id + 1 ), GuardNgin_Check_Forms::warning( $id + 1 ) ) );
} );

group( 'divi: a test that is not known as one does nothing', static function () {
	divi_site( array( 11 => divi_text() ) );
	$id = array_key_first( GuardNgin_Divitest::all() );
	// The secret is not there: an object cache that forgets, a copy of the database, a request that comes too late.
	Divi_Site::$front = null;
	$server           = $GLOBALS['post_server'];
	$GLOBALS['post_server'] = static function ( $url, $args ) use ( $server ) {
		delete_option( GuardNgin_Formtest::TOKEN );
		return $server( $url, $args );
	};
	$i = GuardNgin_Check_Forms::send( $id );
	same( 'nothing is sent, to nobody', array( array(), 'info', 'try' ), array( receivers(), $i['status'], $i['unknown'] ) );
	same( 'the title', 'Form "Page 11": not tested', $i['title'] );
	same( 'the form got no key', array(), preg_grep( '~_wpnonce|contactform_submit|guardngin~', array_keys( $GLOBALS['divi_seen'] ) ) );
	// A stranger with the names, but without the secret.
	request( array( 'guardngin_is_et_pb_contactform_submit_0' => 'x', 'guardngin_is_user_login' => 'x' ) );
	same( 'a stranger gets nothing back', array(), $_POST );
	GuardNgin_Formtest::open();
	request( array( 'guardngin_test' => GuardNgin_Formtest::open( array() ), 'guardngin_is_et_pb_contactform_submit_0' => 'x', 'guardngin_is_user_login' => 'x' ) );
	same( 'also our own test starts only a form', array( 'et_pb_contactform_submit_0' => 'x' ), $_POST );
	request();
} );

group( 'divi: what can go wrong', static function () {
	divi_site( array( 11 => divi_text() ) );
	$id = array_key_first( GuardNgin_Divitest::all() );
	Divi_Site::$key = 'an old one';
	$i              = GuardNgin_Check_Forms::send( $id );
	same( 'the page has an old key', array( 'ask', 'Form "Page 11": the test failed (old key)', array() ), array( $i['status'], $i['title'], receivers() ) );
	Divi_Site::$key     = 'key of et-pb-contact-form-submit';
	$GLOBALS['mail_ok'] = false;
	$i                  = GuardNgin_Check_Forms::send( $id );
	same( 'Divi says thank you, the server could not send', array( 'ask', 'Form "Page 11": the test failed (mail_failed)' ), array( $i['status'], $i['title'] ) );
	$GLOBALS['mail_ok'] = true;
	same( 'the hourly look does not send again at once', array( 'ask', 1 ), array( divi_points()[0]['status'], preg_match( '~tests this form again every day~', divi_points()[0]['detail'] ) ) );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][ $id ]['time'] = time() - 86500;
	$n = count( Divi_Site::$posts );
	GuardNgin_Again::$now = true;
	divi_points();
	same( 'somebody who opens the page sends nothing', $n, count( Divi_Site::$posts ) );
	$GLOBALS['stub_timer'] = true;
	$i               = divi_points()[0];
	$GLOBALS['stub_timer'] = false;
	GuardNgin_Again::$now = false;
	same( 'a day later the timer tests it, and the point is gone', array( 'ok', $n + 1 ), array( $i['status'], count( Divi_Site::$posts ) ) );

	Divi_Site::$code = 403;
	same( 'refused by a firewall', 'Form "Page 11": the test failed (403)', GuardNgin_Check_Forms::send( $id )['title'] );
	Divi_Site::$code = 0;
	same( 'no answer', array( 'Form "Page 11": the test failed (no answer)', true ), array( GuardNgin_Check_Forms::send( $id )['title'], (bool) get_option( GuardNgin_Formtest::TOKEN ) ) );
	Divi_Site::$code = 200;
	Divi_Site::$says = 'This name is not possible.';
	$i               = GuardNgin_Check_Forms::send( $id );
	same( 'refused with a message', array( 'info', 'Form "Page 11": the test was refused by a field', 0 ), array( $i['status'], $i['title'], strpos( $i['detail'], 'This name is not possible. The form itself answers.' ) ) );
	GuardNgin_Settings::save( array( 'test_email' => '' ) );
	Divi_Site::$says = '';
	$i               = GuardNgin_Check_Forms::send( $id );
	same( 'without a test address nothing leaves', array( 'info', 'Form "Page 11": works up to its email, sending was not tested' ), array( $i['status'], $i['title'] ) );
	GuardNgin_Settings::save( array( 'test_email' => 'test@example.net' ) );
	same( 'nobody but us got an email in all of this', array( 'test@example.net' ), receivers() );
	// The email of the form before went out in the same second. Seen with the real Divi: it said "Emails: 2", and it would have hidden this failure.
	divi_site( array( 11 => divi_text() ) );
	$GLOBALS['mail_ok'] = false;
	$line = array( 'time' => time() + 1, 'result' => 'sent', 'to' => 't***@example.net', 'subject' => '[IHTEST www.example.com] New Message' );
	update_option( GuardNgin_Maillog::OPTION, array( $line, $line ) );
	$i = GuardNgin_Check_Forms::send( $id );
	same( 'an email of another form is not one of this form', array( 'ask', 'Form "Page 11": the test failed (mail_failed)' ), array( $i['status'], $i['title'] ) );
	$GLOBALS['mail_ok'] = true;
	update_option( GuardNgin_Maillog::OPTION, array( $line, array( 'result' => 'failed (no connection)' ) + $line ) );
	$i = GuardNgin_Check_Forms::send( $id );
	same( 'and is not counted', array( 'ok', 0 ), array( $i['status'], strpos( $i['detail'], 'Emails: 1, to the test address.' ) ) );
} );

group( 'divi: forms that GuardNgin cannot send', static function () {
	divi_site( array( 11 => divi_text( null, 'use_spam_service="on"' ), 12 => divi_text( null, 'use_spam_service="on"', 'u-2' ), 13 => divi_text( divi_field( 'Other' ), 'use_spam_service="on"', 'u-3' ) ) );
	$i = divi_points( true );
	same( 'reCAPTCHA: one point for all of them', array( array( 'forms-other-robots', 'info', 'Divi contact form with a check against robots on 3 pages: not tested yet by GuardNgin', 'never' ) ), array_map( static function ( $x ) {
		return array( $x['id'], $x['status'], $x['title'], $x['unknown'] );
	}, $i ) );
	$one = GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all() ) );
	same( 'reCAPTCHA: also not by hand', array( 'info', array(), 1 ), array( $one['status'], Divi_Site::$posts, preg_match( '~such as reCAPTCHA~', $one['detail'] ) ) );
	foreach ( array( '<input type="file" name="cv">' => 'field for a file', '<input type="text" name="my_honey">' => 'not from Divi: my_honey', '<div class="cf-turnstile"></div>' => 'reCAPTCHA' ) as $html => $why ) {
		divi_site( array( 11 => divi_text() ) );
		Divi_Site::$body = $html;
		$i               = GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all() ) );
		same( "not sent: $why", array( 'info', array(), true ), array( $i['status'], Divi_Site::$posts, false !== strpos( $i['detail'], $why ) ) );
	}
	divi_site( array( 11 => divi_text() ) );
	Divi_Site::$body = '<input type="hidden" name="_from" value="a&amp;b">';
	same( 'a hidden field goes along as it is', array( 'ok', 'a&b' ), array( GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all() ) )['status'], Divi_Site::$posts[0]['_from'] ) );
	Divi_Site::$pages = array( get_permalink( 11 ) => 'no form here' );
	$i                = GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all( true ) ) );
	same( 'the page does not show it', array( 'info', 'never', 1 ), array( $i['status'], $i['unknown'], preg_match( '~visitors do not see it~', $i['detail'] ) ) );
	Divi_Site::$pages = array();
	$i                = GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all( true ) ) );
	same( 'the page cannot be read: look again', array( 'info', 'try', 1 ), array( $i['status'], $i['unknown'], preg_match( '~could not be read.*answers 404~', $i['detail'] ) ) );
} );

group( 'divi: a field for a file by Form Vault', static function () {
	GuardNgin_Settings::save( array( 'test_phone' => '' ) );
	$file = str_replace( 'field_title="Fv-file"', 'field_title="Photo of your phone"', divi_field( 'fv-file' ) );
	divi_site( array( 11 => divi_text( divi_field( 'Name' ) . $file . divi_field( 'Email', 'email' ) ) ) );
	$GLOBALS['vault_asks'] = null;
	Divi_Site::$front      = static function () {
		$GLOBALS['vault_asks'] = GuardNgin_Formtest::is_test();
	};
	$id = array_key_first( GuardNgin_Divitest::all() );
	$i  = GuardNgin_Check_Forms::send( $id );
	same( 'vault file: the form is tested, with a word and without a file', array( 'ok', 'IHTEST', '' ), array( $i['status'], Divi_Site::$posts[0]['et_pb_contact_fv-file_0'], Divi_Site::$posts[0]['dfv_file[et_pb_contact_fv-file_0]'] ) );
	same( 'vault file: Form Vault can ask whether this is a test', true, $GLOBALS['vault_asks'] );
	$file = 'input type="file" class="fv-file-pick"';
	foreach ( array( "<$file name=\"cv\">" => 'one with a name is sent', '<input type="file">' => 'one without the class is of somebody else', '<input type="file" name="cv"><' . $file . '>' => 'two, the first is of somebody else' ) as $html => $why ) {
		divi_site( array( 11 => divi_text( divi_field( 'Name' ) . divi_field( 'fv-file' ) ) ) );
		Divi_Site::$body = $html;
		$i               = GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all() ) );
		same( "vault file: another field for a file still stops the test, $why", array( 'info', array(), true ), array( $i['status'], Divi_Site::$posts, false !== strpos( $i['detail'], 'field for a file' ) ) );
	}
} );

group( 'divi: old pages without an id, two forms on a page', static function () {
	divi_site( array( 11 => divi_text( divi_field( 'Name' ), '', '' ) . divi_text( divi_field( 'City' ), 'captcha="off"', '' ) ) );
	$ids = array_keys( GuardNgin_Divitest::all() );
	same( 'the second one', array( 'ok', array( 'et_pb_contact_city_1' ) ), array( GuardNgin_Check_Forms::send( $ids[1] )['status'], array_values( preg_grep( '~^et_pb_contact_(?!email_fields|captcha)~', array_keys( Divi_Site::$posts[0] ) ) ) ) );
	same( 'the first one, with its sum', array( 'ok', '12' ), array( GuardNgin_Check_Forms::send( $ids[0] )['status'], Divi_Site::$posts[1]['et_pb_contact_captcha_0'] ) );
	// Letters that JSON and Divi do not like.
	divi_site( array( 11 => divi_text( str_replace( 'field_title="Name"', 'field_title="姓名 \\ Tên"', divi_field( 'Name' ) ) ) ) );
	same( 'a label in Chinese', array( 'ok', 1 ), array( GuardNgin_Check_Forms::send( array_key_first( GuardNgin_Divitest::all() ) )['status'], preg_match( '~^姓名  ?Tên: IHTEST~u', $GLOBALS['mails'][0]['body'] ) ) );
} );

group( 'divi: add-ons', static function () {
	divi_site( array( 11 => divi_text() ) );
	divi_add_on( 'divi-crm' );
	$id = array_key_first( GuardNgin_Divitest::all() );
	$i  = divi_points( true )[0];
	same( 'an add-on: waits for a click', array( 'ask', 'Form "Page 11": the test waits for a click', array() ), array( $i['status'], $i['title'], Divi_Site::$posts ) );
	same( 'the question names it', 1, preg_match( '~The add-on divi-crm may still save it~', GuardNgin_Check_Forms::warning( $id ) ) );
	same( 'by hand it works, without a switch', array( 'ok', false ), array( GuardNgin_Check_Forms::send( $id )['status'], isset( divi_points()[0]['auto'] ) ) );

	// It connects only in the page of a visitor.
	divi_site( array( 11 => divi_text() ), array(), array( 'late-crm/late-crm.php' ) );
	Divi_Site::$front = static function () {
		divi_add_on( 'late-crm' );
	};
	$i = divi_points( true )[0];
	same( 'seen in the page of a visitor: nothing is sent', array( 'ask', 'Form "Page 11": the test waits for a click', array(), 1 ), array( $i['status'], $i['title'], receivers(), preg_match( '~late-crm~', $i['detail'] ) ) );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][ $id ]['time'] = time() - 26 * 86400;
	divi_points( true );
	same( 'the timer does not try again', 1, count( Divi_Site::$posts ) );
	same( 'a click, and it works', array( 'ok', array( 'test@example.net' ) ), array( GuardNgin_Check_Forms::send( $id )['status'], receivers() ) );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][ $id ]['time'] = time() - 26 * 86400;
	divi_points( true );
	same( 'it got the entry, so the timer still does not send', 2, count( Divi_Site::$posts ) );
	Divi_Site::$front = null;
	GuardNgin_Check_Forms::send( $id );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][ $id ]['time'] = time() - 26 * 86400;
	divi_points( true );
	same( 'the add-on is gone: after one click the timer sends again', 4, count( Divi_Site::$posts ) );

	divi_site( array( 11 => divi_text() ) );
	divi_add_on( 'later-mailer', "// wp_schedule_single_event wp_mail\n" );
	$i = divi_points( true )[0];
	same( 'an email of its own later: never', array( 'info', array(), 1 ), array( $i['status'], Divi_Site::$posts, preg_match( '~later-mailer can send an email of its own later~', $i['detail'] ) ) );
} );

group( 'divi: the automatic test waits for one click on each website', static function () {
	$F    = 'GuardNgin_Check_Forms';
	$both = array( 11 => divi_text(), 12 => divi_text( divi_field( 'City' ), '', 'u-9' ) );
	$old  = static function ( $days ) use ( $F ) {
		foreach ( $GLOBALS['options'][ $F::LAST ] as $id => $one ) {
			$GLOBALS['options'][ $F::LAST ][ $id ]['time'] = time() - $days * 86400;
		}
	};
	$new  = static function () use ( $both, $F ) {
		divi_site( $both );
		unset( $GLOBALS['options'][ $F::AUTO ] );
		return array_keys( GuardNgin_Divitest::all() );
	};
	list( $a, $b ) = $new();
	$i             = divi_points( true );
	same( 'first: the timer sends nothing', array(), Divi_Site::$posts );
	same( 'first: each form says it, and it is work for our team', array( 'ask Form "Page 11": the automatic test waits for one click team', 'ask Form "Page 12": the automatic test waits for one click team' ), array_map( static function ( $i ) {
		return $i['status'] . ' ' . $i['title'] . ' ' . $i['who'];
	}, $i ) );
	same( 'first: the button, without a switch', array( $a, true, false ), array( $i[0]['form'], $i[0]['every'], isset( $i[0]['auto'] ) ) );
	$start = 'This sends one test entry. The email goes to the address for tests, not to your mailbox for real questions.';
	same( 'first: the question says what the click means', array( $start, $start . ' From now on GuardNgin tests all forms of Divi on this website once a month by itself.' ), array( $F::warning( $a ), $F::warning( $a, true ) ) );
	same( 'first: one test by hand is no yes for the others', array( 'ok', true ), array( $F::send( $a )['status'], divi_points( true )[0]['every'] ) );
	$old( 40 );
	divi_points( true );
	same( 'first: also not for the next month', array( 1, 'the automatic test waits for one click' ), array( count( Divi_Site::$posts ), substr( divi_points()[0]['title'], 16 ) ) );

	$i = $F::automate( $a, true );
	same( 'click: now the switch is there, and no wait', array( 'on', false, 'info' ), array( $i['auto'], isset( $i['every'] ), $i['status'] ) );
	same( 'click: the same question as before for the next one', $start, $F::warning( $b, true ) );
	divi_points( true );
	same( 'click: from now on the timer tests all of them', 3, count( Divi_Site::$posts ) );
	$i = $F::automate( $b, false );
	$old( 40 );
	divi_points( true );
	same( 'click: one form can be switched off', array( 'off', 4, 'Form "Page 12": not tested', 'info' ), array( $i['auto'], count( Divi_Site::$posts ), divi_points()[1]['title'], divi_points()[1]['status'] ) );
	$F::automate( $b, true );
	$old( 40 );
	divi_points( true );
	same( 'click: and on again', 6, count( Divi_Site::$posts ) );

	// A person says no before the first test.
	list( $a ) = $new();
	$i         = $F::automate( $a, false );
	same( 'no: that is no work any more, and the button stays', array( 'info', 'Form "Page 11": not tested', true ), array( $i['status'], $i['title'], $i['every'] ) );
	divi_points( true );
	same( 'no: nothing is sent', array(), Divi_Site::$posts );

	// An add-on of a stranger has its own click, with and without this one. Our own has only this one.
	$new();
	divi_add_on( 'divi-crm' );
	$i = divi_points( true )[0];
	same( 'add-on: it says where the entry goes', array( 'Form "Page 11": the test waits for a click', false, false ), array( $i['title'], isset( $i['every'] ), isset( $i['who'] ) ) );
	divi_site( $both, array(), array( 'form-vault/form-vault.php' ) );
	unset( $GLOBALS['options'][ $F::AUTO ] );
	divi_add_on( 'form-vault' );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/form-vault.php', "<?php\n/**\n * Plugin Name: Form Vault\n * Version: 2.1.0\n */\n" );
	$i = divi_points( true );
	same( 'Form Vault: it waits too', array( 'Form "Page 11": the automatic test waits for one click', true, array() ), array( $i[0]['title'], $i[0]['every'], Divi_Site::$posts ) );
	$F::automate( $i[0]['form'], true );
	divi_points( true );
	same( 'Form Vault: after the click both are tested', 2, count( Divi_Site::$posts ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
} );

group( 'divi: the button for the first click', static function () {
	require_once GUARDNGIN_DIR . 'admin/class-guardngin-admin.php';
	divi_site( array( 11 => divi_text(), 12 => divi_text( divi_field( 'City' ), '', 'u-9' ) ) );
	unset( $GLOBALS['options'][ GuardNgin_Check_Forms::AUTO ] );
	list( $a ) = array_keys( GuardNgin_Divitest::all() );
	$was       = isset( $GLOBALS['options'][ GuardNgin_Runner::RESULTS ] ) ? $GLOBALS['options'][ GuardNgin_Runner::RESULTS ] : null;
	$i         = array_map( static function ( $i ) {
		return $i + array( 'step' => 'divi', 'time' => time() );
	}, divi_points() );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = array( 'forms' => array( 'time' => time(), 'seconds' => 1, 'items' => $i ) );
	$html = GuardNgin_Admin::card( 'forms' );
	same( 'button: its words and what it says to the server', array( 2, 2 ), array( preg_match_all( '~data-do="formtest" data-form="\d+" data-every="1">Test this form now, and every month by itself<~', $html ), preg_match_all( '~data-do="formtest" data-form="\d+">Send test<~', $html ) ) );
	$js = file_get_contents( GUARDNGIN_DIR . 'assets/admin.js' );
	same( 'button: the page sends it with the question and with the test', 2, substr_count( $js, "every: button.getAttribute( 'data-every' ) || ''" ) );
	same( 'button: tested now', array( true, 1 ), array( page_asks( 'formtest', array( 'form' => (string) $a, 'every' => '1' ) )[0], count( Divi_Site::$posts ) ) );
	$i     = array_column( GuardNgin_Runner::results()['forms']['items'], null, 'title' );
	same( 'button: allowed, and no other form waits', array( 'on', array( 'Form "Page 11": test sent', 'Form "Page 12": not tested yet' ) ), array( $i['Form "Page 11": test sent']['auto'], array_keys( $i ) ) );
	$GLOBALS['options'][ GuardNgin_Runner::RESULTS ] = $was;
} );

group( 'divi: Form Vault needs no click', static function () {
	divi_site( array( 11 => divi_text() ), array(), array( 'form-vault/form-vault.php' ) );
	divi_add_on( 'form-vault' );
	file_put_contents( WP_PLUGIN_DIR . '/form-vault/form-vault.php', "<?php\n/**\n * Plugin Name: Form Vault\n * Version: 2.1.0\n */\n" );
	$id = array_key_first( GuardNgin_Divitest::all() );
	$i  = divi_points( true )[0];
	same( 'tested by itself, with the switch on', array( 'ok', 'on', 1 ), array( $i['status'], $i['auto'], count( Divi_Site::$posts ) ) );
	$i = GuardNgin_Check_Forms::automate( $id, false );
	same( 'a person can switch it off', 'off', $i['auto'] );
	$GLOBALS['options'][ GuardNgin_Check_Forms::LAST ][ $id ]['time'] = time() - 40 * 86400;
	$i = divi_points( true )[0];
	same( 'then no test, and that is no work', array( 1, 'info', 'Form "Page 11": not tested' ), array( count( Divi_Site::$posts ), $i['status'], $i['title'] ) );
	GuardNgin_Check_Forms::automate( $id, true );
	divi_points( true );
	same( 'and on again', 2, count( Divi_Site::$posts ) );
	$GLOBALS['fv']['test'] = true;
	$i                     = GuardNgin_Check_Forms::send( $id );
	same( 'Form Vault is asked with its own name of the form', array( 'u-1', 0 ), array( $GLOBALS['fv']['asked'][0], strpos( $i['detail'], 'Saved: yes, email: accepted.' ) ) );
	$GLOBALS['fv']['test'] = false;
	$i                     = GuardNgin_Check_Forms::send( $id );
	same( 'and when it did not save it', array( 'ask', 1 ), array( $i['status'], preg_match( '~but Form Vault did not save it$~', $i['title'] ) ) );
	$GLOBALS['fv']['test'] = null;
	wipe( WP_PLUGIN_DIR . '/form-vault' );
} );

$GLOBALS['server']      = null;
$GLOBALS['post_server'] = null;
$GLOBALS['wpdb']        = new Fake_Db();
unset( $GLOBALS['wp_filter'] );
GuardNgin_Divitest::all( true );
