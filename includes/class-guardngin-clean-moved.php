<?php
/**
 * Old enquiries after the move into Form Vault: they are here twice. When every single one is in Form Vault, a person can delete
 * the old ones together with the plugin that kept them ("Advanced CF7 DB", "Divi Contact Form DB").
 *
 * Before that GuardNgin reads each old entry itself and compares it with Form Vault: all texts, the form, the time, and each file
 * of a visitor. It does so twice, before the copy and right before the end. When one is missing, nothing is deleted.
 *
 * An old entry that Form Vault had and that somebody deleted there is missing too, until a person says that this was on purpose.
 * That counts for exactly these entries: with one more, one less or one other letter, the point asks again.
 *
 * The files in uploads/advanced-cf7-upload are never deleted: Form Vault shows them from there.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';

/**
 * Class GuardNgin_Clean_Moved
 */
class GuardNgin_Clean_Moved {

	/** Names in the list. */
	const CF7  = 'old-cf7';
	const DIVI = 'old-divi';

	/** Start of the names of the points. */
	const ID = 'house-moved-';

	/** From this version on. Before it nothing of this is on the page, and no click does anything. */
	const FROM = '1.6.0';

	/** Days after the move. */
	const DAYS = 7;

	/** The two old plugins for Divi keep an entry as a post of these types. */
	const TYPES = array( 'divi_cf_db', 'lwp_form_submission' );

	/** What they and WordPress write beside an entry. Something else was written by a person or by another plugin. */
	const META = '~^(?:sb_divi_cfd(?:_read|_email)?|processed_fields_values|additional_details|lwp_cfdb_\w+|_.*)$~D';

	/** Folder of Advanced CF7 DB for the files of visitors. */
	const FOLDER = 'advanced-cf7-upload';

	/** The fix that is only a line in History, and the option with what a person said: name in the list => mark, n, time. */
	const MEANT = 'moved-meant';
	const SURE  = 'guardngin_clean_meant';

	/** So many deleted entries are listed one by one. More are counted for each form. */
	const LIST = 20;

	/** Entries in one part, and seconds between two copies of one enquiry that both plugins saved. */
	const PIECE = 50;
	const NEAR  = 300;

	/**
	 * The old plugins, as in GuardNgin_Clean_List.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			self::CF7  => array(
				'name'    => GuardNgin_Vault_Link::CF7_DB,
				'tables'  => 'cf7_vdata|cf7_vdata_entry',
				'options' => 'vsz_cf7_\w+',
				'signs'   => array( 'cf7_vdata', 'vsz_cf7' ),
				'by'      => array(),
				'shows'   => array( '[acf7db', '[cf7-db-display-ip' ),
			),
			self::DIVI => array(
				'name'    => GuardNgin_Vault_Link::DIVI_DB,
				'options' => 'lwp_cfdb_\w+',
				'signs'   => array( 'lwp_cfdb', 'lwp_form_submission', 'divi_cf_db', 'sb_divi_cfd' ),
				'by'      => array(),
			),
		);
	}

	/**
	 * Is this one of them?
	 *
	 * @param string $slug Name in the list.
	 * @return bool
	 */
	public static function is( $slug ) {
		return self::CF7 === $slug || self::DIVI === $slug;
	}

	/**
	 * The fixes.
	 *
	 * @return array
	 */
	public static function fixes() {
		$out = array();
		foreach ( self::all() as $slug => $p ) {
			$out[ GuardNgin_Clean_List::FIX . $slug ] = array( 'title' => 'Delete the old enquiries of ' . $p['name'], 'auto' => false, 'undo' => true );
		}
		return $out + array( self::MEANT => array( 'title' => 'Old enquiries that do not have to be in Form Vault', 'auto' => false, 'undo' => true ) );
	}

	/**
	 * The old plugin itself, when it is installed.
	 *
	 * @param string $slug Name in the list.
	 * @return array Files, such as advanced-cf7-db/advanced-cf7-db.php.
	 */
	public static function plugins( $slug ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$out = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( self::all()[ $slug ]['name'] === GuardNgin_Vault_Work::name( $file ) && '.' !== dirname( $file ) ) {
				$out[] = $file;
			}
		}
		return $out;
	}

	/**
	 * May the old entries go, as far as one can say without reading them?
	 *
	 * @param string $slug Name in the list.
	 * @return string go. Or: no (there is nothing to say), soon (the days are not over), backup (there is no new one).
	 */
	public static function ready( $slug ) {
		if ( version_compare( GUARDNGIN_VERSION, self::FROM, '<' ) ) {
			return 'no';
		}
		// In the request that updates GuardNgin, the class for Form Vault can be the one of the version before.
		if ( is_multisite() || ! ( class_exists( 'GuardNgin_Vault_Link', false ) && method_exists( 'GuardNgin_Vault_Link', 'ended' ) ) || ! GuardNgin_Vault_Link::loaded() || true !== GuardNgin_Vault_Link::took( self::all()[ $slug ]['name'] ) ) {
			return 'no';
		}
		$s   = GuardNgin_Vault_Link::status();
		$end = GuardNgin_Vault_Link::ended();
		if ( empty( $s['healthy'] ) || ! $end ) {
			return 'no';
		}
		if ( $end > time() - self::DAYS * DAY_IN_SECONDS ) {
			return 'soon';
		}
		return GuardNgin_Backup_Known::last_complete() > $end ? 'go' : 'backup';
	}

	// ---------------------------------------------------------------- Compare.

	/**
	 * Start to compare.
	 *
	 * @param string $slug   Name in the list.
	 * @param array  $tables Where its tables are now, when they are moved aside: name without prefix => full name.
	 * @return array Place.
	 */
	public static function begin( $slug, $tables = array() ) {
		return array( 'slug' => $slug, 'tables' => $tables, 'after' => 0, 'n' => 0, 'miss' => 0, 'trash' => 0, 'files' => 0, 'lost' => 0, 'which' => array(), 'took' => array(), 'sum' => '', 'sure' => 0, 'gone' => array( 'n' => 0, 'tests' => 0, 'sum' => '', 'files' => 0, 'list' => array(), 'forms' => array() ) );
	}

	/**
	 * Compare the next entries with Form Vault, as many as the time allows.
	 *
	 * @param array $s Place. At the end: n entries, miss = how many of them Form Vault does not have like this, lost = files,
	 *                 gone = those of the missing ones that somebody deleted in Form Vault, sure = how many of them a person has
	 *                 confirmed. Those are not missing any more.
	 * @return bool Is it at its end?
	 * @throws RuntimeException When the database does not answer.
	 */
	public static function compare( &$s ) {
		do {
			$rows = self::CF7 === $s['slug'] ? self::cf7( $s ) : self::divi( $s );
			if ( $rows ) {
				self::look( $s, $rows );
				$s['after'] = max( array_keys( $rows ) );
			}
			if ( count( $rows ) < self::PIECE ) {
				$all = self::number( $s );
				// Somebody wrote or deleted one meanwhile: then the number is another one, and nothing is deleted.
				$s['miss'] += abs( $all - $s['n'] );
				$s['n']     = max( $all, $s['n'] );
				if ( self::is_away( $s ) && self::meant( $s['slug'] ) === $s['gone']['sum'] ) {
					$s['sure']  = $s['miss'];
					$s['miss']  = 0;
					$s['which'] = array();
				}
				return true;
			}
		} while ( GuardNgin_Job::more() );
		return false;
	}

	/**
	 * Is every missing one an entry that somebody deleted in Form Vault?
	 *
	 * @param array $s Place of compare() at its end.
	 * @return bool
	 */
	private static function is_away( $s ) {
		return $s['miss'] && $s['miss'] === $s['gone']['n'];
	}

	/**
	 * What did a person confirm as deleted on purpose?
	 *
	 * @param string $slug Name in the list.
	 * @return string Checksum of exactly these entries, or empty.
	 */
	private static function meant( $slug ) {
		$all = get_option( self::SURE );
		return isset( $all[ $slug ]['mark'] ) ? (string) $all[ $slug ]['mark'] : '';
	}

	/**
	 * Keep or forget what a person confirmed.
	 *
	 * @param string     $slug Name in the list.
	 * @param array|null $what mark, n, time. Null = forget it.
	 * @return bool
	 */
	public static function mean( $slug, $what = null ) {
		$all = get_option( self::SURE );
		$all = array_diff_key( is_array( $all ) ? $all : array(), array( $slug => 1 ) ) + ( $what ? array( $slug => $what ) : array() );
		$all ? update_option( self::SURE, $all, false ) : delete_option( self::SURE );
		return self::meant( $slug ) === ( $what ? $what['mark'] : '' );
	}

	/**
	 * Name of a table of Advanced CF7 DB.
	 *
	 * @param array  $s    Place.
	 * @param string $name Without prefix.
	 * @return string
	 */
	private static function table( $s, $name ) {
		return isset( $s['tables'][ $name ] ) ? $s['tables'][ $name ] : $GLOBALS['wpdb']->prefix . $name;
	}

	/**
	 * Stop when the last read failed: an empty answer looks like "no entries".
	 *
	 * @param bool $bad Is it known already?
	 * @throws RuntimeException When it failed.
	 */
	private static function check( $bad = false ) {
		if ( $bad || $GLOBALS['wpdb']->last_error ) {
			throw new RuntimeException( 'The database did not answer.' );
		}
	}

	/**
	 * How many old entries are there?
	 *
	 * @param array $s Place.
	 * @return int
	 */
	private static function number( $s ) {
		global $wpdb;
		if ( self::CF7 === $s['slug'] ) {
			$table = self::table( $s, 'cf7_vdata_entry' );
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				self::check();
				return 0;
			}
			// Lines without a number belong to nobody. They are one more, and nobody can find it in Form Vault.
			$n = $wpdb->get_var( "SELECT COUNT( DISTINCT IF( data_id > 0, data_id, 0 ) ) FROM `$table`" ); // phpcs:ignore WordPress.DB
		} else {
			$n = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE " . self::only() ); // phpcs:ignore WordPress.DB
		}
		self::check();
		return (int) $n;
	}

	/**
	 * The entries among the posts.
	 *
	 * @return string SQL.
	 */
	public static function only() {
		return "post_type IN ( '" . implode( "', '", self::TYPES ) . "' ) AND post_status <> 'auto-draft'";
	}

	/**
	 * The next entries of Advanced CF7 DB.
	 *
	 * @param array $s Place.
	 * @return array Number => ref, form, times (GMT, any of them is right), texts (list of name, text, other names of this field).
	 */
	private static function cf7( $s ) {
		global $wpdb;
		$table = self::table( $s, 'cf7_vdata_entry' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT data_id FROM `$table` WHERE data_id > %d ORDER BY data_id LIMIT %d", $s['after'], self::PIECE ) ); // phpcs:ignore WordPress.DB
		self::check();
		$out = array();
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = array( 'ref' => GuardNgin_Vault_Link::REF_CF7 . (int) $id, 'form' => '', 'times' => array(), 'texts' => array(), 'bad' => false );
		}
		if ( ! $out ) {
			return $out;
		}
		$in    = implode( ', ', array_keys( $out ) );
		$lines = $wpdb->get_results( "SELECT cf7_id, data_id, name, value FROM `$table` WHERE data_id IN ( $in ) ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB
		self::check();
		$first = self::table( $s, 'cf7_vdata' );
		$made  = GuardNgin_Clean_Copy::as_website( "SELECT id, created FROM `$first` WHERE id IN ( $in )" );
		self::check( null === $made );
		foreach ( $made as $row ) {
			$out[ (int) $row['id'] ]['times'][] = (string) $row['created'];
		}
		foreach ( $lines as $line ) {
			$one         = &$out[ (int) $line['data_id'] ];
			$name        = htmlspecialchars_decode( (string) $line['name'], ENT_QUOTES );
			$text        = self::plain_html( (string) $line['value'] );
			$one['form'] = (string) (int) $line['cf7_id'];
			if ( 'submit_time' === $name ) {
				// WordPress makes the time of now out of an empty text.
				$one['times'][] = '' === trim( $text ) ? '' : (string) get_gmt_from_date( $text );
			} elseif ( 'submit_ip' !== $name && ! preg_match( '~^(?:_wpcf7.*|g-recaptcha-response|h-captcha-response|cf-turnstile-response)$~', $name ) ) {
				$one['texts'][] = array( $name, $text );
			}
			unset( $one );
		}
		return $out;
	}

	/**
	 * Old versions of Advanced CF7 DB saved a text with the codes of HTML. Only a text that is exactly what PHP makes of another
	 * one is turned back, as in Form Vault.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain_html( $text ) {
		foreach ( array( ENT_COMPAT, ENT_QUOTES ) as $quotes ) {
			$plain = htmlspecialchars_decode( $text, $quotes );
			if ( $plain !== $text && htmlspecialchars( $plain, $quotes, 'UTF-8' ) === $text ) {
				return $plain;
			}
		}
		return $text;
	}

	/**
	 * The next entries of the plugins for Divi.
	 *
	 * @param array $s Place.
	 * @return array See cf7(). also = texts that must be somewhere in the entry of Form Vault.
	 */
	private static function divi( &$s ) {
		global $wpdb;
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_status, post_content, post_excerpt, post_date, post_date_gmt FROM $wpdb->posts WHERE " . self::only() . ' AND ID > %d ORDER BY ID LIMIT %d', $s['after'], self::PIECE ), ARRAY_A ); // phpcs:ignore WordPress.DB
		self::check();
		$out = array();
		foreach ( $posts as $p ) {
			$out[ (int) $p['ID'] ] = array( 'ref' => GuardNgin_Vault_Link::REF_POST . $p['post_type'] . ':' . (int) $p['ID'], 'form' => null, 'times' => array( $p['post_date_gmt'], get_gmt_from_date( $p['post_date'] ) ), 'texts' => array(), 'also' => array( $p['post_content'], $p['post_excerpt'] ), 'bad' => false );
			$s['trash']           += 'trash' === $p['post_status'] ? 1 : 0;
		}
		$meta = $out ? $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id IN ( " . implode( ', ', array_keys( $out ) ) . ' ) ORDER BY meta_id', ARRAY_A ) : array(); // phpcs:ignore WordPress.DB
		self::check();
		$all = array();
		foreach ( $meta as $m ) {
			$id = (int) $m['post_id'];
			$all[ $id ] = ( isset( $all[ $id ] ) ? $all[ $id ] : array() ) + array( $m['meta_key'] => $m['meta_value'] ); // The first one counts.
			if ( ! preg_match( self::META, $m['meta_key'] ) && '' !== trim( (string) $m['meta_value'] ) ) {
				$out[ $id ]['bad'] = true;
			}
		}
		foreach ( $all as $id => $m ) {
			$old = isset( $m['sb_divi_cfd'] ) ? self::unpack( $m['sb_divi_cfd'] ) : array();
			if ( $old ) {
				self::divi_record( $out[ $id ], $old, isset( $m['sb_divi_cfd_email'] ) ? (string) $m['sb_divi_cfd_email'] : '' );
			}
			foreach ( isset( $m['processed_fields_values'] ) ? self::unpack( $m['processed_fields_values'] ) : array() as $name => $one ) {
				$text = is_array( $one ) ? ( array_key_exists( 'value', $one ) ? $one['value'] : null ) : $one;
				if ( null !== $text ) {
					$label = is_array( $one ) && isset( $one['label'] ) && is_scalar( $one['label'] ) ? (string) $one['label'] : '';

					$out[ $id ]['texts'][] = array( (string) $name, is_array( $text ) ? (string) wp_json_encode( $text ) : (string) $text, '' === $label ? array() : array( $label, $label . $name ) );
				}
			}
			$more = isset( $m['additional_details'] ) ? self::unpack( $m['additional_details'] ) : array();
			$page = ! empty( $m['lwp_cfdb_page_id'] ) ? $m['lwp_cfdb_page_id'] : ( isset( $more['page_id'] ) ? $more['page_id'] : 0 );

			$out[ $id ]['page'] = is_scalar( $page ) ? (int) $page : 0;
			if ( ! empty( $more['date_submitted'] ) && is_string( $more['date_submitted'] ) ) {
				$out[ $id ]['times'][] = (string) get_gmt_from_date( $more['date_submitted'] );
			}
		}
		return $out;
	}

	/**
	 * An entry of the premium plugin: everything in one record.
	 *
	 * @param array  $one   Entry.
	 * @param array  $old   Record: data = list of label and value, post = what the browser sent.
	 * @param string $email Its copy of the address.
	 */
	private static function divi_record( &$one, $old, $email ) {
		$sent = array();
		foreach ( isset( $old['post'] ) ? self::unpack( $old['post'] ) : array() as $name => $text ) {
			if ( is_scalar( $text ) && '' !== trim( (string) $text ) && preg_match( '~^et_pb_contact_(?!et_number_|captcha_|email_fields_|email_hidden_fields_)(.+)_\d+$~', (string) $name, $m ) ) {
				$sent[] = array( $m[1], (string) $text );
			}
		}
		foreach ( isset( $old['data'] ) ? self::unpack( $old['data'] ) : array() as $name => $f ) {
			$text           = is_array( $f ) && array_key_exists( 'value', $f ) ? $f['value'] : $f;
			$one['texts'][] = array( (string) $name, is_array( $text ) ? (string) wp_json_encode( $text ) : (string) $text, array( is_array( $f ) && isset( $f['label'] ) && is_scalar( $f['label'] ) ? (string) $f['label'] : '' ) );
		}
		if ( $one['texts'] ) {
			$one['also'] = array_merge( $one['also'], array_column( $sent, 1 ) );
		} else {
			$one['texts'] = $sent ? $sent : ( '' !== $email ? array( array( 'email', $email ) ) : array() );
		}
	}

	/**
	 * An array that a plugin saved as an array, as JSON, or as JSON with too many slashes.
	 *
	 * @param mixed $v Value.
	 * @return array
	 */
	private static function unpack( $v ) {
		if ( is_string( $v ) ) {
			$v   = trim( $v );
			$raw = $v;
			$v   = is_serialized( $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : json_decode( $raw, true ); // phpcs:ignore WordPress.PHP
			$v   = null === $v ? json_decode( stripslashes( $raw ), true ) : $v;
			$v   = is_string( $v ) && $v !== $raw ? self::unpack( $v ) : $v;
		}
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Look for each of these entries in Form Vault.
	 *
	 * @param array $s    Place.
	 * @param array $rows See cf7().
	 */
	private static function look( &$s, $rows ) {
		foreach ( $rows as $id => $old ) {
			$good = array_values( array_unique( preg_grep( '~^[12]\d{3}-\d\d-\d\d \d\d:\d\d:\d\d$~D', array_map( 'strval', $old['times'] ) ) ) );
			// Form Vault writes this one when nobody knows the time.
			$rows[ $id ]['times'] = $good ? $good : array( '1970-01-01 00:00:00' );
		}
		$times = array_unique( array_merge( array(), ...array_values( array_column( $rows, 'times' ) ) ) );
		$there = array();
		$found = GuardNgin_Vault_Link::moved_ones( $times );
		self::check( null === $found );
		foreach ( $found as $one ) {
			$there[ $one['ref'] ] = $one;
		}
		$rest = array();
		foreach ( $rows as $id => $old ) {
			$new = isset( $there[ $old['ref'] ] ) ? $there[ $old['ref'] ] : null;
			if ( ! $new ) {
				$rest = array_merge( $rest, $old['times'] );
			}
			$rows[ $id ]['new'] = $new;
		}
		$own = $rest ? GuardNgin_Vault_Link::own_ones( array_unique( $rest ), self::NEAR ) : array();
		self::check( null === $own );
		$ask = array();
		foreach ( $rows as $id => $old ) {
			$rows[ $id ]['good'] = $old['new'] && self::same( $old, $old['new'] );
			if ( $old['new'] ) {
				continue;
			}
			// Both plugins were on: then Form Vault saved this one itself, and it has no number of the old one.
			$like = false;
			foreach ( $own as $one ) {
				if ( in_array( $one['id'], $s['took'], true ) ) {
					continue;
				}
				if ( self::twin( $old, $one ) ) {
					$rows[ $id ]['new']  = $one;
					$rows[ $id ]['good'] = true;
					// Two old ones never count for the same new one.
					$s['took'] = array_slice( array_merge( $s['took'], array( $one['id'] ) ), -500 );
					break;
				}
				$like = $like || self::alike( $old, $one );
			}
			if ( ! $rows[ $id ]['new'] && ! $like && ! $old['bad'] ) {
				$ask[] = $old['ref'];
			}
		}
		$gone = $ask ? GuardNgin_Vault_Link::deleted_ones( $ask ) : array();
		self::check( null === $gone );
		foreach ( $rows as $id => $old ) {
			// What is marked as a test goes in Form Vault by itself after some days.
			$test = $old['good'] && ! $old['bad'] && $old['new']['test'];
			$away = $test || ( ! $old['new'] && in_array( $old['ref'], $gone, true ) );
			$sums = $away ? null : self::files( $s, $old, $old['new'] );
			$good = $old['good'] && ! $old['bad'] && ! $away && null !== $sums;
			$what = serialize( array( $old['form'], $old['times'], $old['texts'], isset( $old['also'] ) ? $old['also'] : array(), $sums ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			++$s['n'];
			if ( ! $good ) {
				++$s['miss'];
				$s['which'] = array_slice( array_merge( $s['which'], array( $id ) ), 0, 5 );
			}
			if ( $away ) {
				self::away( $s['gone'], $old, $old['ref'] . $what );
				$s['gone']['tests'] += $test ? 1 : 0;
			}
			$s['sum'] = hash( 'sha256', $s['sum'] . $id . $what );
		}
	}

	/**
	 * Count an entry that somebody deleted in Form Vault. Only its day and its form are kept, nothing of what is in it.
	 *
	 * @param array  $g    See begin().
	 * @param array  $old  Old entry.
	 * @param string $what All of it, for the checksum.
	 */
	private static function away( &$g, $old, $what ) {
		$day  = '1970-01-01 00:00:00' === $old['times'][0] ? '' : (string) wp_date( 'Y-m-d', strtotime( $old['times'][0] . ' UTC' ) );
		$id   = null === $old['form'] ? ( isset( $old['page'] ) ? $old['page'] : 0 ) : (int) $old['form'];
		$name = $id ? trim( wp_strip_all_tags( (string) get_post_field( 'post_title', $id, 'raw' ) ) ) : '';
		$form = null === $old['form'] ? ( '' === $name ? 'a form of Divi' : 'the page "' . $name . '"' ) : ( '' === $name ? 'the form number ' . $id : 'the form "' . $name . '"' );
		++$g['n'];
		$g['sum'] = hash( 'sha256', $g['sum'] . $what );
		foreach ( $old['texts'] as $f ) {
			$file        = self::file( $f[1] );
			$g['files'] += '' !== $file && GuardNgin_Sight::is_file( GuardNgin_Tidy::path( self::FOLDER ) . '/' . $file ) ? 1 : 0;
		}
		if ( $g['n'] <= self::LIST ) {
			$g['list'][] = ( $day ? $day : 'no date' ) . ', ' . $form;
		}
		$form = isset( $g['forms'][ $form ] ) || count( $g['forms'] ) < self::LIST ? $form : 'other forms';
		$sum  = isset( $g['forms'][ $form ] ) ? $g['forms'][ $form ] : array( 0, '', '' );

		$g['forms'][ $form ] = array( $sum[0] + 1, $day && ( ! $sum[1] || $day < $sum[1] ) ? $day : $sum[1], max( $day, $sum[2] ) );
	}

	/**
	 * Is this copy the same? Every text, byte for byte, under its name, none more and none less.
	 *
	 * @param array $old Old entry.
	 * @param array $new Entry of Form Vault.
	 * @return bool
	 */
	private static function same( $old, $new ) {
		$b = array_map( static function ( $text ) {
			return is_scalar( $text ) ? (string) $text : (string) wp_json_encode( $text );
		}, $new['texts'] );
		if ( ! $old['texts'] || count( $old['texts'] ) !== count( $b ) || ! in_array( $new['time'], $old['times'], true ) || ( null !== $old['form'] && $old['form'] !== $new['form'] ) ) {
			return false;
		}
		$rest = $b;
		foreach ( $old['texts'] as $f ) {
			$is = null;
			foreach ( $rest as $name => $text ) {
				if ( $text === $f[1] && self::named( $name, $f ) ) {
					$is = $name;
					break;
				}
			}
			if ( null === $is ) {
				return false;
			}
			unset( $rest[ $is ] );
		}
		// What the old plugin kept a second time, in another way of writing.
		$letters = static function ( $text ) {
			return (string) preg_replace( '~[^\p{L}\p{N}]+~u', '', html_entity_decode( wp_strip_all_tags( stripslashes( (string) $text ) ), ENT_QUOTES, 'UTF-8' ) );
		};
		$all = $letters( implode( ' ', $b ) );
		foreach ( isset( $old['also'] ) ? $old['also'] : array() as $text ) {
			$text = $letters( $text );
			if ( '' !== $text && false === strpos( $all, $text ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Can a field of the old plugin have this name in Form Vault? That one takes the name or the label, writes small letters, leaves
	 * signs out, and puts a number behind a name that is there twice.
	 *
	 * @param string $new Name in Form Vault.
	 * @param array  $f   Old field: name, text, other names of it.
	 * @return bool
	 */
	private static function named( $new, $f ) {
		$bare = static function ( $name ) {
			$name = (string) preg_replace( '~[^\p{L}\p{M}\p{N}]+~u', '', mb_strtolower( (string) $name, 'UTF-8' ) );
			return '' === $name ? 'field' : $name;
		};
		$new  = $bare( $new );
		foreach ( array_merge( array( $f[0] ), isset( $f[2] ) ? $f[2] : array() ) as $name ) {
			foreach ( array( $bare( $name ), $bare( sanitize_title( $name ) ) ) as $is ) {
				// It cuts a very long name.
				if ( preg_match( '~^' . preg_quote( $is, '~' ) . '\d*$~D', $new ) || ( strlen( $new ) >= 100 && 0 === strpos( $is, $new ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Did Form Vault save the same enquiry itself? All texts of the old one are in it, and it came in the same minutes.
	 *
	 * Form Vault cleans a text and puts a comma between several answers. It has no answer to a captcha, and of a file it has the
	 * name; files() looks after that one.
	 *
	 * @param array $old Old entry.
	 * @param array $new Entry of Form Vault.
	 * @return bool
	 */
	private static function twin( $old, $new ) {
		if ( ! self::near( $old, $new ) ) {
			return false;
		}
		$there = array_map( array( __CLASS__, 'plain' ), $new['texts'] );
		$some  = false;
		foreach ( array_merge( $old['texts'], array_map( static function ( $text ) {
			return array( '', $text );
		}, isset( $old['also'] ) ? $old['also'] : array() ) ) as $f ) {
			$text = self::plain( $f[1] );
			if ( '' === $text || '-' === $text || '' !== self::file( $f[1] ) || ( ! isset( $new['texts'][ $f[0] ] ) && preg_match( '~captcha|quiz~', $f[0] ) ) ) {
				continue;
			}
			// The names of Contact Form 7 are the same in both. The plugins for Divi do not always know the label.
			$names = array_keys( $there, $text, true );
			if ( ! array_filter( $names, static function ( $name ) use ( $old, $f ) {
				return null === $old['form'] || self::named( $name, $f );
			} ) ) {
				return false;
			}
			$some = true;
		}
		return $some;
	}

	/**
	 * The same form, in the same minutes?
	 *
	 * @param array $old Old entry.
	 * @param array $new Entry of Form Vault.
	 * @return bool
	 */
	private static function near( $old, $new ) {
		$near = false;
		foreach ( $old['times'] as $time ) {
			$near = $near || abs( strtotime( $time . ' UTC' ) - strtotime( $new['time'] . ' UTC' ) ) <= self::NEAR;
		}
		return $near && ( null === $old['form'] || $old['form'] === $new['form'] );
	}

	/**
	 * A text as Form Vault cleans it, for twin().
	 *
	 * @param mixed $text Text, or several answers.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( (string) preg_replace( '/[\s,]+/u', ' ', sanitize_textarea_field( is_array( $text ) ? implode( ', ', array_filter( $text, 'is_scalar' ) ) : (string) $text ) ) );
	}

	/**
	 * Can this be the same enquiry, but changed? Then nobody deleted it: one text is the same.
	 *
	 * @param array $old Old entry.
	 * @param array $new Entry of Form Vault.
	 * @return bool
	 */
	private static function alike( $old, $new ) {
		$a = array_map( array( __CLASS__, 'plain' ), array_merge( array_column( $old['texts'], 1 ), isset( $old['also'] ) ? $old['also'] : array() ) );
		return self::near( $old, $new ) && (bool) array_diff( array_intersect( $a, array_map( array( __CLASS__, 'plain' ), array_values( $new['texts'] ) ) ), array( '', '-' ) );
	}

	/**
	 * Is this text the address of a file that Advanced CF7 DB kept?
	 *
	 * @param string $text Text.
	 * @return string Name of the file, or empty.
	 */
	private static function file( $text ) {
		return preg_match( '~^https?://[^\s?#\\\\]+/' . self::FOLDER . '/([^/\s?#\\\\]+)$~D', trim( $text ), $m ) ? $m[1] : '';
	}

	/**
	 * The files of one entry: each one is on the server, can be read, and Form Vault knows it.
	 *
	 * @param array      $s   Place.
	 * @param array      $old Old entry.
	 * @param array|null $new Entry of Form Vault.
	 * @return array|null Checksums. Null = one is not there.
	 */
	private static function files( &$s, $old, $new ) {
		$out = array();
		$dir = GuardNgin_Tidy::path( self::FOLDER ) . '/';
		foreach ( $old['texts'] as $f ) {
			$name = self::file( $f[1] );
			if ( '' === $name ) {
				continue;
			}
			++$s['files'];
			$knows = $new && GuardNgin_Vault_Link::has_files_of( self::FOLDER ) && ( '' !== $new['ref'] || in_array( $name, $new['files'], true ) );
			$sum   = $knows && GuardNgin_Sight::is_file( $dir . $name ) && GuardNgin_Sight::readable( $dir . $name ) ? @hash_file( 'sha256', $dir . $name ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! $sum ) {
				++$s['lost'];
				$out = null;
			} elseif ( null !== $out ) {
				$out[] = $name . ' ' . $sum;
			}
		}
		return $out;
	}

	// ---------------------------------------------------------------- What a person reads.

	/**
	 * Step of the check: old enquiries that are here twice.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function points( $job ) {
		if ( ! isset( $job->data['moved'] ) ) {
			$job->data['moved'] = array( 'todo' => array_keys( self::all() ), 's' => null, 'out' => array() );
		}
		$d = &$job->data['moved'];
		while ( $d['todo'] ) {
			$slug  = $d['todo'][0];
			$state = self::ready( $slug );
			$run   = GuardNgin_Clean::runs( $slug );
			if ( 'go' === $state && ! $run ) {
				$d['s'] = $d['s'] ? $d['s'] : self::begin( $slug );
				if ( ! self::compare( $d['s'] ) ) {
					return null;
				}
			}
			if ( 'go' === $state && ! $run && ! $d['s']['miss'] && $d['s']['n'] ) {
				$has   = GuardNgin_Clean_Proof::found( $slug );
				$stay  = array_filter( GuardNgin_Clean::shapes( $slug, $has ? $has['tables'] : array() ), 'is_string' );
				$state = $stay ? 'stays' : 'go';

				$d['s']['stay'] = $stay;
			}
			$item = self::item( $slug, $run ? 'runs' : $state, $d['s'] );
			if ( $item ) {
				$d['out'][] = $item;
			}
			$d['s'] = null;
			array_shift( $d['todo'] );
		}
		return $d['out'];
	}

	/**
	 * One point.
	 *
	 * @param string     $slug  Name in the list.
	 * @param string     $state See ready(), or runs, or stays (a table that GuardNgin cannot copy).
	 * @param array|null $s     Place of compare() at its end.
	 * @return array|null Item.
	 */
	public static function item( $slug, $state, $s = null ) {
		$t    = 'GuardNgin_Tools';
		$name = self::all()[ $slug ]['name'];
		$id   = self::ID . $slug;
		if ( 'runs' === $state ) {
			return $t::item( $id, 'info', 'GuardNgin is deleting the old enquiries of ' . $name, 'It goes on by itself, and the end is in History.' );
		}
		if ( 'backup' === $state ) {
			return $t::item( $id, 'info', 'The old enquiries of ' . $name . ' are here twice', 'All of them were moved into Form Vault. A button to delete the old ones comes here after the next complete backup, so that one more copy of the website from after the move is there. GuardNgin does not look for the enquiries in that backup: it compares each one with Form Vault and makes a copy of its own.' ) + array( 'waits' => array( 'backup' => (int) GuardNgin_Backup_Known::last_complete() ) );
		}
		if ( 'stays' === $state ) {
			$list = array();
			foreach ( $s['stay'] as $table => $why ) {
				$list[] = 'table ' . $table . ' (' . $why . ')';
			}
			return $t::item( $id, 'info', 'All old enquiries of ' . $name . ' are in Form Vault, but the old ones stay here: ' . $s['n'], 'GuardNgin deletes only what it can copy and bring back. This is why they stay: ' . implode( ', ', $list ) . '.' ) + array( 'who' => 'team' );
		}
		if ( 'go' !== $state ) {
			return null;
		}
		if ( self::is_away( $s ) ) {
			$g    = $s['gone'];
			$one  = 1 === $g['n'];
			$away = $g['n'] - $g['tests'];
			$list = self::list_of( $g ) . '.';
			$say  = $away ? $away . ' of ' . $s['n'] . ' old enquiries of ' . $name . ( 1 === $away ? ' was' : ' were' ) . ' in Form Vault and ' . ( 1 === $away ? 'is' : 'are' ) . ' not there any more' . ( $g['tests'] ? '. ' : ': ' . $list ) : '';
			$say .= $g['tests'] ? $g['tests'] . ' of ' . $s['n'] . ( 1 === $g['tests'] ? ' is' : ' are' ) . ' there only as a form test, and Form Vault deletes these by itself after 30 days. Days and forms: ' . $list : '';
			$say .= $away === $s['n'] ? ' These are all that there are. Perhaps Form Vault lost them: press "Need help?" and ask us first.' : '';
			$say .= ' The old plugin still has ' . ( $one ? 'it' : 'them' ) . '. ' . ( $g['tests'] ? 'When none of them is needed any more' : 'When this was on purpose, for example spam, or because a person asked for it' ) . ', press the button and write why. Then all old enquiries can go. When nobody knows it, do not press it.' . ( $g['files'] ? ' Files of visitors that belong to them and are still on the server: ' . $g['files'] . '. GuardNgin does not delete these.' : '' );
			$ask  = ( $g['tests'] ? 'Is none of these needed any more? ' : 'Were these deleted in Form Vault on purpose? ' ) . $g['n'] . ' of ' . $s['n'] . ': ' . $list . "\n\nWrite why. No name, address or number of a person: it stands in History.";
			return $t::item( $id, 'ask', 'Old enquiries of ' . $name . ( $g['tests'] ? ' that do not stay in Form Vault: ' : ' that are not in Form Vault any more: ' ) . $g['n'], $say ) + array( 'meant' => array( 'slug' => $slug, 'mark' => $g['sum'], 'n' => $g['n'], 'label' => $g['tests'] ? 'These are not needed any more' : 'These were deleted on purpose', 'ask' => $ask ) );
		}
		if ( $s['miss'] ) {
			return $t::item( $id, 'info', 'Old enquiries that are not the same in Form Vault: ' . $s['miss'], self::why( $s ) . ' So nothing of ' . $name . ' is deleted. Do not delete that plugin or its data.' ) + array( 'who' => 'team' );
		}
		$sure = $s['sure'] ? ' ' . self::sure( $s['sure'] ) : '';
		return $t::item( $id, 'ask', $sure ? 'The old enquiries of ' . $name . ' can go, and they are still here: ' . $s['n'] : 'All old enquiries of ' . $name . ' are in Form Vault, and the old ones are still here: ' . $s['n'], 'GuardNgin compared every single one with Form Vault' . ( $s['files'] ? ', and ' . ( 1 === $s['files'] ? 'the file' : 'all ' . $s['files'] . ' files' ) . ' of visitors' : '' ) . '.' . $sure . ' The button deletes the old ones' . ( self::plugins( $slug ) ? ' and the old plugin' : '' ) . '. It compares again first, makes a copy and tests the website. Undo works for 30 days.' . ( $s['files'] ? ' The files of visitors stay: Form Vault shows them from the same folder.' : '' ), GuardNgin_Clean_List::FIX . $slug ) + array( 'confirm' => 'Delete the old enquiries of ' . $name . '? They stay in Form Vault.' . $sure . ' A copy stays for 30 days.' );
	}

	/**
	 * How many are not in Form Vault, or do not stay there, and a person said that this is right?
	 *
	 * @param int $n Number.
	 * @return string
	 */
	public static function sure( $n ) {
		return 'Not kept in Form Vault, and a person confirmed that: ' . $n . '.';
	}

	/**
	 * Days and forms of the entries that were deleted in Form Vault. Never what is in them.
	 *
	 * @param array $g See begin().
	 * @return string
	 */
	private static function list_of( $g ) {
		$out = array();
		if ( $g['n'] <= self::LIST ) {
			foreach ( array_count_values( $g['list'] ) as $text => $n ) {
				$out[] = $text . ( 1 < $n ? ' (' . $n . ')' : '' );
			}
			return implode( '; ', $out );
		}
		foreach ( $g['forms'] as $form => $f ) {
			$out[] = $form . ' (' . $f[0] . ( $f[1] ? ', ' . $f[1] . ( $f[1] === $f[2] ? '' : ' to ' . $f[2] ) : '' ) . ')';
		}
		return implode( '; ', $out );
	}

	/**
	 * A person says that these were deleted in Form Vault on purpose. Nothing is deleted here: the next comparison knows it, and it
	 * counts only while exactly the same entries are missing.
	 *
	 * @param string $slug Name in the list.
	 * @param string $mark Checksum of the entries that the person has read about.
	 * @param string $why  What the person wrote.
	 * @return array ok, message. When it worked also say (for History) and new.
	 */
	public static function confirm( $slug, $mark, $why ) {
		$no = static function ( $text ) {
			return array( 'ok' => false, 'message' => $text );
		};
		$why = mb_substr( trim( sanitize_text_field( $why ) ), 0, 200 );
		if ( ! preg_match( '~\p{L}{3}|\p{Han}{2}~u', $why ) ) {
			return $no( 'Write in a few words why they were deleted. Nothing was saved.' );
		}
		if ( preg_match( '~@|\d(?:[\s().+/-]*\d){6}~', $why ) ) {
			return $no( 'Write the reason without an address or a number of a person: it stays in History. Nothing was saved.' );
		}
		$all  = GuardNgin_Results::results();
		$item = null;
		foreach ( isset( $all['housekeeping']['items'] ) ? $all['housekeeping']['items'] : array() as $i ) {
			$item = self::ID . $slug === $i['id'] ? $i : $item;
		}
		if ( ! self::is( $slug ) || '' === $mark || ! isset( $item['meant']['mark'] ) || $item['meant']['mark'] !== $mark ) {
			return $no( 'The list has changed. Load the page again.' );
		}
		if ( GuardNgin_Clean::runs( $slug ) ) {
			return $no( 'GuardNgin is working on this already. It goes on by itself.' );
		}
		$alarm = GuardNgin_Clean_Proof::alarm( true );
		if ( $alarm ) {
			return $no( $alarm );
		}
		if ( ! self::mean( $slug, array( 'mark' => $mark, 'n' => $item['meant']['n'], 'time' => time() ) ) ) {
			return $no( 'WordPress could not save this.' );
		}
		return array( 'ok' => true, 'message' => 'Written down. When everything else is in Form Vault, a button to delete the old enquiries comes here.', 'say' => 'Old enquiries of ' . self::all()[ $slug ]['name'] . ' that do not have to be in Form Vault: ' . $item['meant']['n'] . '. Reason: ' . $why, 'new' => array( 'slug' => $slug, 'mark' => $mark ) );
	}

	/**
	 * Take that back.
	 *
	 * @param array $new See confirm().
	 * @return array ok, message.
	 */
	public static function unsure( $new ) {
		if ( self::meant( $new['slug'] ) === $new['mark'] && ! self::mean( $new['slug'] ) ) {
			return array( 'ok' => false, 'message' => 'WordPress could not save this.' );
		}
		return array( 'ok' => true, 'message' => 'It does not count any more. What was deleted already comes back with Undo at its own line.' );
	}

	/**
	 * What is missing, in words.
	 *
	 * @param array $s Place of compare() at its end.
	 * @return string
	 */
	public static function why( $s ) {
		$say = 'Form Vault does not have ' . $s['miss'] . ' of ' . $s['n'] . ' old enquiries exactly as they were.';
		if ( $s['which'] ) {
			$say .= ' Their numbers in the old plugin: ' . implode( ', ', $s['which'] ) . ( $s['miss'] > count( $s['which'] ) ? ' and more' : '' ) . '. Perhaps somebody deleted them in Form Vault.';
		}
		if ( $s['gone']['n'] > $s['gone']['tests'] ) {
			$had  = $s['gone']['n'] - $s['gone']['tests'];
			$say .= ' Form Vault had ' . $had . ' of them, and ' . ( 1 === $had ? 'it is' : 'they are' ) . ' not there any more.';
		}
		if ( $s['gone']['tests'] ) {
			$say .= ' Only there as a form test, which Form Vault deletes by itself: ' . $s['gone']['tests'] . '.';
		}
		if ( $s['trash'] ) {
			$say .= ' In the trash of the old plugin: ' . $s['trash'] . '.';
		}
		if ( $s['lost'] ) {
			$say .= ' Files of visitors that are not on the server any more, or that Form Vault does not know: ' . $s['lost'] . '.';
		}
		return $say;
	}

	// ---------------------------------------------------------------- Rows among the posts of the website.

	/**
	 * Where the old entries are, when they are not in tables of their own. First what belongs to an entry, then the entry.
	 *
	 * @param string $slug Name in the list.
	 * @return array Table => SQL that says which rows.
	 */
	public static function rows( $slug ) {
		global $wpdb;
		return self::DIVI === $slug ? array( $wpdb->postmeta => "post_id IN ( SELECT ID FROM $wpdb->posts WHERE " . self::only() . ' )', $wpdb->posts => self::only() ) : array();
	}

	/**
	 * Which rows are in a part of the copy: the number, and one more thing that must be the same. A database can give a number away
	 * a second time after a restart.
	 *
	 * @param array  $t   Thing.
	 * @param string $raw Part of the copy.
	 * @return array SQL for each row.
	 */
	private static function which( $t, $raw ) {
		global $wpdb;
		$names = array_flip( array_keys( $t['shape']['columns'] ) );
		$out   = array();
		foreach ( unserialize( $raw, array( 'allowed_classes' => false ) ) as $row ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$out[] = $wpdb->posts === $t['name'] ? $wpdb->prepare( '( ID = %d AND post_type = %s )', $row[ $names['ID'] ], $row[ $names['post_type'] ] ) : $wpdb->prepare( '( meta_id = %d AND post_id = %d )', $row[ $names['meta_id'] ], $row[ $names['post_id'] ] );
		}
		return $out;
	}

	/**
	 * Delete the rows of a part. Twice is as good as once.
	 *
	 * @param array  $t   Thing.
	 * @param string $raw Part of the copy.
	 * @return bool
	 */
	public static function rows_out( $t, $raw ) {
		global $wpdb;
		foreach ( array_chunk( self::which( $t, $raw ), 200 ) as $some ) {
			if ( false === $wpdb->query( "DELETE FROM `{$t['name']}` WHERE " . implode( ' OR ', $some ) ) ) { // phpcs:ignore WordPress.DB
				return false;
			}
		}
		self::flush( $t, $raw );
		return true;
	}

	/**
	 * Is one of the numbers of a part in use?
	 *
	 * @param array  $t   Thing.
	 * @param string $raw Part of the copy.
	 * @return bool
	 */
	public static function rows_there( $t, $raw ) {
		global $wpdb;
		$key = $t['shape']['key'][0];
		$at  = array_search( $key, array_keys( $t['shape']['columns'] ), true );
		$ids = array_map( 'intval', array_column( unserialize( $raw, array( 'allowed_classes' => false ) ), $at ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$n   = $ids ? $wpdb->get_var( "SELECT COUNT(*) FROM `{$t['name']}` WHERE `$key` IN ( " . implode( ', ', $ids ) . ' )' ) : 0; // phpcs:ignore WordPress.DB
		self::check();
		return (bool) (int) $n;
	}

	/**
	 * Put rows back out of a table that was built from the copy and compared with it.
	 *
	 * @param array  $t   Thing.
	 * @param string $new Table.
	 * @return bool
	 */
	public static function rows_in( $t, $new ) {
		global $wpdb;
		$cols = array();
		foreach ( $t['shape']['columns'] as $name => $c ) {
			if ( ! $c['made'] ) {
				$cols[] = "`$name`";
			}
		}
		$cols = implode( ', ', $cols );
		$key  = $t['shape']['key'][0];
		$wpdb->query( "INSERT IGNORE INTO `{$t['name']}` ( $cols ) SELECT $cols FROM `$new`" ); // phpcs:ignore WordPress.DB
		$all   = $wpdb->get_var( "SELECT COUNT(*) FROM `$new`" ); // phpcs:ignore WordPress.DB
		$there = $wpdb->get_var( "SELECT COUNT(*) FROM `$new` AS a JOIN `{$t['name']}` AS b ON a.`$key` = b.`$key`" ); // phpcs:ignore WordPress.DB
		if ( null === $all || $all !== $there ) {
			return false;
		}
		wp_cache_flush();
		$wpdb->query( "DROP TABLE IF EXISTS `$new`" ); // phpcs:ignore WordPress.DB
		return true;
	}

	/**
	 * WordPress keeps posts in its memory.
	 *
	 * @param array  $t   Thing.
	 * @param string $raw Part of the copy.
	 */
	private static function flush( $t, $raw ) {
		$post = $GLOBALS['wpdb']->posts === $t['name'];
		$at   = array_search( $post ? 'ID' : 'post_id', array_keys( $t['shape']['columns'] ), true );
		foreach ( array_unique( array_column( unserialize( $raw, array( 'allowed_classes' => false ) ), $at ) ) as $id ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			wp_cache_delete( (int) $id, $post ? 'posts' : 'post_meta' );
		}
	}

	/**
	 * After a job.
	 *
	 * @param string $slug Name in the list.
	 * @return array|null Item, when the old ones are gone.
	 */
	public static function over( $slug ) {
		return self::number( self::begin( $slug ) ) ? null : GuardNgin_Tools::item( self::ID . $slug, 'ok', 'The old enquiries of ' . self::all()[ $slug ]['name'] . ' are only in Form Vault now' );
	}
}
