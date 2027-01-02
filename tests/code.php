<?php
/**
 * Reads the code of GuardNgin with PHP's own tokenizer, for the three tests that guard its order: test-arrows.php, test-doors.php, test-looks.php.
 *
 * It finds for each method: which other classes it uses, and where it writes, deletes, moves, installs or changes rights. Nothing is run.
 * What it cannot see: a function, method or object in a variable ($f = 'unlink'; $f( $file );), a name that is put together while PHP runs, and what another plugin
 * calls through a hook. The few names of that kind that matter are written down in by_hand(), and what only looks dangerous in OWN.
 *
 * @package GuardNgin
 */

/** The code of one folder. */
class GN_Code {
	/** What a function changes. setting, content and timer: only when it is not a note of GuardNgin itself, see is_own(). */
	const WRITES = array(
		'write file'  => 'file_put_contents fopen fwrite fputs copy touch ftruncate tempnam wp_tempnam move_uploaded_file insert_with_markers save_mod_rewrite_rules flush_rewrite_rules imagewebp imagejpeg imagepng extractTo put_contents',
		'delete file' => 'unlink rmdir wp_delete_file wp_delete_file_from_directory',
		'move file'   => 'rename move_dir copy_dir',
		'folder'      => 'mkdir wp_mkdir_p symlink link',
		'rights'      => 'chmod chown chgrp',
		'install'     => 'activate_plugin activate_plugins deactivate_plugins delete_plugins switch_theme delete_theme unzip_file download_url Plugin_Upgrader Theme_Upgrader Core_Upgrader Language_Pack_Upgrader bulk_upgrade',
		'run'         => 'exec shell_exec system passthru proc_open popen pcntl_exec',
		'setting'     => 'update_option add_option delete_option update_site_option add_site_option delete_site_option update_network_option delete_network_option update_blog_option set_theme_mod remove_theme_mod set_transient delete_transient set_site_transient delete_site_transient',
		'content'     => 'wp_delete_post wp_trash_post wp_update_post wp_insert_post wp_delete_attachment wp_insert_attachment wp_update_attachment_metadata wp_generate_attachment_metadata wp_delete_comment wp_update_comment wp_set_comment_status wp_delete_user wp_update_user wp_insert_user wp_set_object_terms wp_delete_term update_post_meta add_post_meta delete_post_meta delete_post_meta_by_key update_user_meta delete_user_meta update_metadata add_metadata delete_metadata',
		'timer'       => 'wp_schedule_event wp_schedule_single_event wp_clear_scheduled_hook wp_unschedule_event wp_unschedule_hook',
		'table'       => 'dbDelta',
	);
	/** Where the name of the note stands in such a call, when it is not the first value. */
	const NAME_AT = array( 'update_post_meta' => 1, 'add_post_meta' => 1, 'delete_post_meta' => 1, 'update_user_meta' => 1, 'delete_user_meta' => 1, 'update_metadata' => 2, 'add_metadata' => 2, 'delete_metadata' => 2, 'update_network_option' => 1, 'delete_network_option' => 1, 'update_blog_option' => 1, 'wp_schedule_event' => 2, 'wp_schedule_single_event' => 1, 'wp_unschedule_event' => 1 );

	/**
	 * Places that write only what belongs to GuardNgin itself, and the code alone does not show it. Each one was read.
	 * Write a place here only when it can never touch something of the website. The number says how many places that are, so one more is seen.
	 */
	const OWN = array(
		'GuardNgin_Aios_Copies::opens'         => array( 1, 'its own test file, and it goes at the end' ),
		'GuardNgin_Aios_Copies::own'           => array( 2, 'its own test file' ),
		'GuardNgin_Aios_Copies::sweep'         => array( 1, 'its own test file that a killed PHP left' ),
		'GuardNgin_Backup_Space::command'      => array( 3, 'asks a program of the server how much space there is, and changes nothing' ),
		'GuardNgin_Below::drop'                => array( 2, 'its own test folder' ),
		'GuardNgin_Below::make'                => array( 6, 'its own test folder' ),
		'GuardNgin_Cache_Rule::drop'           => array( 2, 'its own test folder' ),
		'GuardNgin_Cache_Rule::make'           => array( 4, 'its own test folder' ),
		'GuardNgin_Cache_Rule::sweep'          => array( 1, 'its own test folder and half files that a killed PHP left' ),
		'GuardNgin_Clean_Copy::put'            => array( 1, 'its own table for copies' ),
		'GuardNgin_Clean_Guard::off'           => array( 2, 'its own notes about a deletion, in its own folder' ), // lane deletions-safe
		'GuardNgin_Clean_Guard::on'            => array( 3, 'its own note about a deletion, in its own folder' ),
		'GuardNgin_Guard::unlearn'             => array( 1, 'its own note about a deletion, in its own folder' ), // lane deletions-safe
		'GuardNgin_Htaccess::sweep'            => array( 2, 'its own test folder' ),
		'GuardNgin_Lock::leave_pool'           => array( 1, 'its own lock' ),
		'GuardNgin_Lock::lone'                 => array( 2, 'its own lock, in the folder of GuardNgin' ),
		'GuardNgin_Lock::open'                 => array( 2, 'its own lock' ),
		'GuardNgin_Lock::row'                  => array( 2, 'its own lock' ),
		'GuardNgin_Lock::write'                => array( 1, 'its own lock' ),
		'GuardNgin_Old_Pictures::prove'        => array( 2, 'its own file that proves how much space is free' ),
		'GuardNgin_Old_Pictures::release'      => array( 1, 'its own file that proves how much space is free' ),
		'GuardNgin_Redirect_Care::drop'        => array( 1, 'its own list of addresses that were not found' ),
		'GuardNgin_Redirect_Care::one'         => array( 1, 'when a redirect was tested, and how it went' ),
		'GuardNgin_Redirect_Move::for_good'    => array( 1, 'who made a redirect, in its own table, and no redirect changes' ),
		'GuardNgin_Tidy::clear'                => array( 1, 'its own test files' ),
		'GuardNgin_Tidy::with_files'           => array( 2, 'its own test files' ),
		'GuardNgin_Tools::make_table'          => array( 2, 'its own tables' ),
		'GuardNgin_Update::folder'             => array( 3, 'its own folder for the version before' ),
		'GuardNgin_Watch::keep'                => array( 1, 'its own sealed notes' ),
		'GuardNgin_Watch::write_proof'         => array( 2, 'its own file with the number of its notes' ),
		'GuardNgin_Window::take_guard'         => array( 1, 'its own guard in wp-content, after a look that it is this one' ), // lane deletions-safe
	);

	/** Helpers that write a note whose name comes from the caller. So the name is looked at there. */
	const NAMED = array( 'GuardNgin_Sealed::put' => 'setting', 'GuardNgin_Clock::at' => 'timer', 'GuardNgin_Schedule::at' => 'timer' );

	/** Path => tokens without spaces and comments, each [ id or 0, text, line ]. */
	public $files = array();
	/** Class => path. */
	public $home = array();
	/** "Class::method" => path. */
	public $methods = array();
	/** Uses of a class: [ path, method or '', line, class, member or '' ]. Also of its own one. */
	public $uses = array();
	/** Places that change something: [ path, method or '', line, kind, function, class ]. */
	public $writes = array();
	/** Questions without an answer "no" for a class that is not loaded: [ path, method, line, text ]. See test-loads.php. */
	public $asks = array();
	/** "Class::NAME" => its first piece, a text or the name of another constant. */
	private $const = array();
	/** "Class::method" => the words in it, to see what a small helper does. */
	private $words = array();

	/** @param string $root Folder of the plugin, with / at the end. @param string[] $more Path => code: read this in place of the file, or as one more. */
	public function __construct( $root, $more = array() ) {
		$all = $more;
		if ( is_dir( $root ) ) {
			// Every PHP file that a website gets, in whatever folder. Not the library of somebody else, and not what stays at home: tests, bin, .git.
			$ours = new RecursiveCallbackFilterIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), static function ( $file, $path ) use ( $root ) {
				return ! preg_match( '~^(lib|tests|bin|\..*)$~', substr( $path, strlen( $root ) ) );
			} );
			foreach ( new RecursiveIteratorIterator( $ours ) as $path => $file ) {
				if ( 'php' === $file->getExtension() ) {
					$all += array( substr( $path, strlen( $root ) ) => file_get_contents( $path ) );
				}
			}
		}
		ksort( $all );
		foreach ( $all as $path => $code ) {
			$this->files[ $path ] = self::tokens( $code );
			$this->first_look( $path );
		}
		foreach ( array_keys( $this->files ) as $path ) {
			$this->look( $path );
		}
	}

	/** @param string $code PHP. @return array */
	private static function tokens( $code ) {
		$out  = array();
		$line = 1;
		foreach ( token_get_all( $code ) as $x ) {
			$line = is_array( $x ) ? $x[2] : $line;
			if ( ! is_array( $x ) || ! in_array( $x[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML ), true ) ) {
				$out[] = is_array( $x ) ? array( $x[0], $x[1], $line ) : array( 0, $x, $line );
			}
		}
		$out[] = array( 0, '', $line );
		$out[] = array( 0, '', $line );
		return $out;
	}

	/** The classes, constants and methods of a file: go( class, method, number of the token ) for each token. */
	private function walk( $path, $do ) {
		$t     = $this->files[ $path ];
		$class = '';
		$fn    = '';
		$deep  = 0;
		$out   = array( 'class' => -1, 'fn' => -1 ); // How deep each of them begins.
		for ( $i = 0, $n = count( $t ) - 2; $i < $n; $i++ ) {
			list( $id, $text ) = $t[ $i ];
			if ( '{' === $text || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
				++$deep;
			} elseif ( 0 === $id && '}' === $text ) {
				--$deep;
				$fn    = $deep === $out['fn'] ? '' : $fn;
				$class = $deep === $out['class'] ? '' : $class;
			} elseif ( ';' === $text && '' !== $fn && $deep === $out['fn'] ) {
				$fn = ''; // A method without a body.
			} elseif ( T_CLASS === $id && T_STRING === $t[ $i + 1 ][0] && ( ! $i || T_DOUBLE_COLON !== $t[ $i - 1 ][0] ) ) {
				$class        = $t[ ++$i ][1];
				$out['class'] = $deep;
				continue;
			} elseif ( T_FUNCTION === $id && '' === $fn && '(' !== $t[ $i + 1 ][1] ) {
				$i        += '&' === $t[ $i + 1 ][1] ? 2 : 1;
				$fn        = $t[ $i ][1];
				$out['fn'] = $deep;
				continue;
			}
			$do( $class, $fn, $i );
		}
	}

	/** Which class is where, and what its constants begin with. */
	private function first_look( $path ) {
		$t = $this->files[ $path ];
		$this->walk( $path, function ( $class, $fn, $i ) use ( $t, $path ) {
			if ( '' !== $class ) {
				$this->home[ $class ] = $path;
				if ( T_CONST === $t[ $i ][0] && '' === $fn && '=' === $t[ $i + 2 ][1] ) {
					$this->const[ $class . '::' . $t[ $i + 1 ][1] ] = self::piece( $t, $i + 3, $class );
				} elseif ( '' !== $fn ) {
					$this->methods[ "$class::$fn" ] = $path;
					$this->words[ "$class::$fn" ]   = ( isset( $this->words[ "$class::$fn" ] ) ? $this->words[ "$class::$fn" ] : '' ) . $t[ $i ][1];
				}
			}
		} );
	}

	/** What stands there: the text of a string, "Class::NAME" of a constant, or ''. */
	private static function piece( $t, $i, $class ) {
		if ( T_CONSTANT_ENCAPSED_STRING === $t[ $i ][0] ) {
			return substr( $t[ $i ][1], 1, -1 );
		}
		if ( T_ENCAPSED_AND_WHITESPACE === $t[ $i + 1 ][0] && '"' === $t[ $i ][1] ) {
			return $t[ $i + 1 ][1];
		}
		return T_DOUBLE_COLON === $t[ $i + 1 ][0] && T_STRING === $t[ $i + 2 ][0] ? self::real( $t[ $i ][1], $class ) . '::' . $t[ $i + 2 ][1] : '';
	}

	/** self, static and __CLASS__ are the class itself. */
	private static function real( $name, $class ) {
		return in_array( $name, array( 'self', 'static', '__CLASS__' ), true ) ? $class : $name;
	}

	/**
	 * Is this name one of GuardNgin's own notes? @param string $name Result of piece().
	 * @return bool
	 */
	private function is_own( $name ) {
		for ( $n = 0; $n < 5 && isset( $this->const[ $name ] ); $n++ ) {
			$name = $this->const[ $name ];
		}
		return 1 === preg_match( '~^(_?guardngin|external_updates-guardngin)~', $name );
	}

	/**
	 * Is this value of a call the name of an own note? "$a ? 'guardngin_a' : 'b'" is not: there it can be another one too.
	 *
	 * @param array  $t      Tokens.
	 * @param int[]  $values Result of values().
	 * @param int    $n      Which value.
	 * @param string $class  Class around it.
	 * @return bool
	 */
	private function is_own_value( $t, $values, $n, $class ) {
		$deep = 0;
		for ( $j = $values[ $n ]; $j < $values[ $n + 1 ]; $j++ ) {
			$deep += in_array( $t[ $j ][1], array( '(', '[' ), true ) ? 1 : ( in_array( $t[ $j ][1], array( ')', ']' ), true ) ? -1 : 0 );
			if ( 0 === $deep && in_array( $t[ $j ][1], array( '?', '??' ), true ) ) {
				return false;
			}
		}
		return $this->is_own( self::piece( $t, $values[ $n ], $class ) );
	}

	/** The values of a call: where each one begins. @param array $t Tokens. @param int $i Number of its "(". @return array Numbers, and the last one is the ")". */
	private static function values( $t, $i ) {
		$out  = array( $i + 1 );
		$deep = 0;
		for ( $j = $i, $n = count( $t ); $j < $n; $j++ ) {
			if ( in_array( $t[ $j ][1], array( '(', '[', '{' ), true ) || T_CURLY_OPEN === $t[ $j ][0] ) {
				++$deep;
			} elseif ( 0 === $t[ $j ][0] && in_array( $t[ $j ][1], array( ')', ']', '}' ), true ) && 0 === --$deep ) {
				break;
			} elseif ( ',' === $t[ $j ][1] && 1 === $deep ) {
				$out[] = $j + 1;
			}
		}
		$out[] = $j;
		return $out;
	}

	/** Code from one token to another, for a person. */
	private static function text( $t, $from, $to ) {
		return implode( '', array_column( array_slice( $t, $from, max( 0, $to - $from ) ), 1 ) );
	}

	/** All uses and writes of a file. */
	private function look( $path ) {
		$t    = $this->files[ $path ];
		$kind = array();
		foreach ( self::WRITES as $name => $list ) {
			$kind += array_fill_keys( explode( ' ', $list ), $name );
		}
		$vars   = array(); // $t = 'GuardNgin_Tools'; $t::item().
		$inside = -1;      // Up to here goes a call of GuardNgin_Plugin_List::change(): switching a plugin in it goes through the door.
		$now    = '';
		$this->walk( $path, function ( $class, $fn, $i ) use ( $t, $path, $kind, &$vars, &$inside, &$now ) {
			list( $id, $text, $line ) = $t[ $i ];
			$next = $t[ $i + 1 ];
			$then = $t[ $i + 2 ];
			$last = $i ? $t[ $i - 1 ] : array( 0, '', 0 );
			$at   = '' === $class ? $fn : ( '' === $fn ? '' : "$class::$fn" );
			if ( $now !== $at ) {
				$now  = $at;
				$vars = array();
			}
			$use = function ( $to, $member ) use ( $path, $at, $line, $class ) {
				$to = self::real( $to, $class );
				if ( isset( $this->home[ $to ] ) ) {
					$this->uses[] = array( $path, $at, $line, $to, $member );
				}
			};
			$write = function ( $name, $what ) use ( $path, $at, $line, $class ) {
				$this->writes[] = array( $path, $at, $line, $what, $name, $class );
			};
			$function = T_STRING === $id && '(' === $next[1] && ! in_array( $last[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ), true );

			// A class by its name, or in a variable.
			if ( T_DOUBLE_COLON === $next[0] && in_array( $id, array( T_STRING, T_STATIC, T_VARIABLE ), true ) ) {
				$to = T_VARIABLE === $id ? ( isset( $vars[ $text ] ) ? array( $vars[ $text ] ) : $this->by_hand( $path, $text, $then[1] ) ) : array( $text );
				foreach ( $to as $one ) {
					$use( $one, $then[1] );
				}
				if ( 'GuardNgin_Runner' === self::real( $text, $class ) && 'load' === $then[1] && T_CONSTANT_ENCAPSED_STRING === $t[ $i + 4 ][0] ) {
					$module = 'GuardNgin_Check_' . ucfirst( self::piece( $t, $i + 4, '' ) );
					// array( GuardNgin_Runner::load( 'backup' ), 'last_complete' ).
					$use( $module, ')' === $t[ $i + 5 ][1] && ',' === $t[ $i + 6 ][1] && T_CONSTANT_ENCAPSED_STRING === $t[ $i + 7 ][0] ? self::piece( $t, $i + 7, '' ) : '' );
				}
				$helper = self::real( $text, $class ) . '::' . $then[1];
				if ( isset( self::NAMED[ $helper ] ) && '(' === $t[ $i + 3 ][1] ) {
					$values = self::values( $t, $i + 3 );
					// A name in a variable is not seen.
					'' === self::piece( $t, $values[0], $class ) || $this->is_own_value( $t, $values, 0, $class ) || $write( substr( $helper, 10 ), self::NAMED[ $helper ] );
				}
				if ( 'change' === $then[1] && '(' === $t[ $i + 3 ][1] ) {
					$door = self::real( $text, $class ) . '::change';
					if ( 'GuardNgin_Plugin_List::change' === $door || isset( $this->words[ $door ] ) && strpos( $this->words[ $door ], 'GuardNgin_Plugin_List::change(' ) ) {
						$values = self::values( $t, $i + 3 );
						$inside = max( $inside, end( $values ) );
					}
				}
			} elseif ( T_STRING === $id && ! in_array( $last[0], array( T_DOUBLE_COLON, T_OBJECT_OPERATOR ), true ) ) {
				$use( $text, '' ); // new, instanceof, catch, a type.
			}
			if ( T_VARIABLE === $id && '=' === $next[1] ) {
				if ( T_CONSTANT_ENCAPSED_STRING === $then[0] && ';' === $t[ $i + 3 ][1] ) {
					$vars[ $text ] = self::piece( $t, $i + 2, '' );
				} elseif ( 'GuardNgin_Runner' === self::real( $then[1], $class ) && 'load' === $t[ $i + 4 ][1] ) {
					$vars[ $text ] = 'GuardNgin_Check_' . ucfirst( self::piece( $t, $i + 6, '' ) );
				}
			}

			// A callback: 'GuardNgin_X::y', array( 'GuardNgin_X', 'y' ), array( __CLASS__, 'y' ).
			if ( T_CONSTANT_ENCAPSED_STRING === $id || T_CLASS_C === $id ) {
				$name   = explode( '::', T_CLASS_C === $id ? '__CLASS__' : self::piece( $t, $i, '' ) ) + array( '', '' );
				$second = ',' === $next[1] && T_CONSTANT_ENCAPSED_STRING === $then[0] ? self::piece( $t, $i + 2, '' ) : '';
				'__CLASS__' === $name[0] && '' === $second || $use( $name[0], '' === $name[1] ? $second : $name[1] );
			}

			// A function that changes something, by its name or through GuardNgin_Sight::ask( 'name', ... ) and array_map( 'name', ... ).
			$name = $text;
			$from = $i + 1;
			if ( T_CONSTANT_ENCAPSED_STRING === $id && '(' === $last[1] && in_array( $t[ $i - 2 ][1], array( 'ask', 'array_map', 'array_walk', 'call_user_func', 'call_user_func_array' ), true ) ) {
				$name     = self::piece( $t, $i, '' );
				$from     = $i - 1;
				$function = true;
			}
			if ( isset( $kind[ $name ] ) && ( $function || 'install' === $kind[ $name ] && in_array( $last[0], array( T_NEW, T_OBJECT_OPERATOR ), true ) || T_OBJECT_OPERATOR === $last[0] && in_array( $name, array( 'extractTo', 'put_contents' ), true ) ) ) {
				$values = self::values( $t, $from );
				$first  = $from === $i + 1 ? 0 : 1;
				$n      = $first + ( isset( self::NAME_AT[ $name ] ) ? self::NAME_AT[ $name ] : 0 );
				$own    = in_array( $kind[ $name ], array( 'setting', 'content', 'timer' ), true ) && isset( $values[ $n + 1 ] ) && ( $this->is_own_value( $t, $values, $n, $class ) || isset( self::NAMED[ $at ] ) && T_VARIABLE === $t[ $values[ $n ] ][0] );
				$reads  = 'fopen' === $name && isset( $values[ $first + 2 ] ) && preg_match( '~^rb?$~', self::piece( $t, $values[ $first + 1 ], '' ) );
				if ( ! $own && ! $reads && ! ( 'install' === $kind[ $name ] && $i < $inside ) ) {
					$write( $name, $kind[ $name ] );
				}
			}
			// $wpdb->query( "DELETE ..." ), $wpdb->update( ... ).
			if ( T_OBJECT_OPERATOR === $last[0] && '(' === $next[1] && in_array( $t[ $i - 2 ][1], array( '$wpdb', '$db', ']' ), true ) && in_array( $text, array( 'query', 'insert', 'update', 'delete', 'replace' ), true ) ) {
				$values = self::values( $t, $i + 1 );
				$sql    = self::text( $t, $i + 2, end( $values ) );
				$only   = 'query' === $text && preg_match( '~^[^a-z]*(?:\$wpdb->prepare\()?[\'"]\s*(?:SELECT|SHOW|SET|START|COMMIT|ROLLBACK|CHECK|ANALYZE)\b~i', $sql );
				$only || $this->is_own_table( strtr( $sql, $vars ), $class ) || $write( '$wpdb->' . $text, 'table' );
			}

			// A question that would load the class as soon as classes are found by themselves. It must ask with class_exists( ..., false ) first.
			if ( $function && in_array( $text, array( 'class_exists', 'method_exists', 'is_callable', 'defined', 'is_a', 'is_subclass_of' ), true ) ) {
				$values = self::values( $t, $i + 1 );
				$asked  = self::text( $t, $i + 2, end( $values ) );
				if ( preg_match( '~^(?:array\(|\[)?\'(GuardNgin_\w+)~', $asked, $m ) && ! ( 'class_exists' === $text && ',false' === substr( $asked, -6 ) ) ) {
					$before = self::text( $t, max( 0, $i - 10 ), $i );
					$first  = "class_exists\('" . $m[1] . "',false\)";
					// "It is loaded and ...", or "it is not loaded or ...". The other way round the second question is asked when it is not loaded.
					if ( ! preg_match( "~(?<!!)$first&&!?$|!$first\|\|!?$~", $before ) ) {
						$this->asks[] = array( $path, $at, $line, "$text($asked)" );
					}
				}
			}
		} );
	}

	/** Does this SQL change a table of GuardNgin itself, or only its own rows in the settings? Posts and users are never its own, also when it only writes a mark there. */
	private function is_own_table( $sql, $class ) {
		// The table stands first, or right after the order. Only that place counts, not a word somewhere behind it.
		$sql = preg_replace( '~^(\$wpdb|\$GLOBALS\[\'wpdb\'\])->prepare\(~', '', $sql );
		$to  = preg_replace( '~^[\'"]\s*(DROP TABLE( IF EXISTS)?|DELETE FROM|INSERT( IGNORE)? INTO|REPLACE INTO|UPDATE|TRUNCATE( TABLE)?|ALTER TABLE|CREATE TABLE( IF NOT EXISTS)?)\s+(%i\',)?~i', '', $sql );
		$to  = preg_replace( '~^([`\'"{}.]|(\$wpdb|\$GLOBALS\[\'wpdb\'\])->prefix)+~', '', $to );
		if ( 0 === strpos( $to, 'guardngin_' ) ) {
			return true;
		}
		if ( preg_match( '~^(\w+)::(\w+)(\()?~', $to, $m ) ) {
			$name = self::real( $m[1], $class ) . '::' . $m[2];
			if ( 'GuardNgin_Redirects::table' === $name ) {
				return false; // The redirects of the website. Visitors follow them, so they are no notes.
			}
			return isset( $m[3] ) ? isset( $this->words[ $name ] ) && strpos( $this->words[ $name ], 'guardngin' ) : $this->is_own( $name );
		}
		if ( ! preg_match( '~^\$wpdb->options\b~', $to ) ) {
			return false;
		}
		// The settings: every name in it must be an own one, in the SQL and behind it.
		preg_match_all( '~(?:option_name\'?\s*(?:=>?|LIKE|IN\s*\()|WHEN)\s*\'([^\']+)\'~i', $to, $m );
		$names = $m[1];
		preg_match_all( '~(\w+)::(\w+)\b(?!\()~', $to, $m, PREG_SET_ORDER );
		foreach ( $m as $x ) {
			$names[] = self::real( $x[1], $class ) . '::' . $x[2];
		}
		return $names && count( $names ) === count( array_filter( $names, array( $this, 'is_own' ) ) );
	}

	/**
	 * Classes that stand in a variable, and nobody can read there which ones.
	 *
	 * @param string $path   File.
	 * @param string $var    Variable.
	 * @param string $member What is used of it.
	 * @return string[]
	 */
	private function by_hand( $path, $var, $member ) {
		$file = basename( $path );
		$all  = array();
		if ( '$rules' === $var && 'law.php' === $file ) {
			$all = array( 'GuardNgin_Law_My' );
		} elseif ( '$aios' === $var ) {
			$all = array( 'GuardNgin_Standard_Aios' );
		} elseif ( '$class' === $var && 'class-guardngin-fixes.php' === $file ) {
			$all = array( 'GuardNgin_Cache_Swap', 'GuardNgin_Security_Swap' );
		} elseif ( '$class' === $var && preg_match( '~-(standard|standard-install|return-work)\.php$~', $file ) ) {
			$all = array( 'GuardNgin_Standard_Aios', 'GuardNgin_Standard_Updraft', 'GuardNgin_Standard_Rocket', 'GuardNgin_Standard_Firewall', 'GuardNgin_Standard_Login' );
		}
		return array_filter( $all, function ( $class ) use ( $member ) {
			return isset( $this->methods[ "$class::$member" ] ) || isset( $this->const[ "$class::$member" ] );
		} );
	}

	/** "Class::method" => the methods that it can call, as names of the array. */
	public function calls() {
		$out  = array();
		$list = array(); // Callbacks in a constant, such as GuardNgin_Fixes::FINISH.
		foreach ( $this->uses as $u ) {
			if ( isset( $this->methods[ "$u[3]::$u[4]" ] ) ) {
				if ( '' !== $u[1] ) {
					$out[ $u[1] ][ "$u[3]::$u[4]" ] = 1;
				} else {
					$list[ $u[0] ][ "$u[3]::$u[4]" ] = 1;
				}
			}
		}
		foreach ( $this->words as $name => $words ) {
			list( $class ) = explode( '::', $name );
			// call_user_func( array( __CLASS__, 'do_' . $id ) ).
			if ( preg_match_all( "~array\(__CLASS__,'(do_|step_)'\.~", $words, $m ) ) {
				foreach ( preg_grep( '~^' . $class . '::(' . implode( '|', $m[1] ) . ')~', array_keys( $this->methods ) ) as $to ) {
					$out[ $name ][ $to ] = 1;
				}
			}
			if ( strpos( $words, 'call_user_func(self::FINISH[' ) ) {
				$out[ $name ] = ( isset( $out[ $name ] ) ? $out[ $name ] : array() ) + $list[ $this->home[ $class ] ];
			}
		}
		return $out;
	}

	/** The name of a place for a list: file and method, never a line. */
	public static function place( $path, $method ) {
		$at = explode( '::', $method );
		return $path . ' ' . ( '' === $method ? '(outside of a method)' : end( $at ) );
	}

	/** The lines of a text file beside this one, without empty ones and remarks. @param string $name File name. @return string[] */
	public static function lines( $name ) {
		return array_values( array_filter( array_map( 'trim', file( __DIR__ . '/' . $name ) ), static function ( $l ) {
			return '' !== $l && '#' !== $l[0];
		} ) );
	}

	/**
	 * Compare what the code does today with the list of exceptions. The list may only get shorter.
	 *
	 * @param string $name  List: arrows, doors or looks.
	 * @param array  $is    Exception => where it stands, for a person.
	 * @param array  $rules Begin of an exception => the rule that it breaks, and what to do. '' = for all others.
	 */
	public static function compare( $name, $is, $rules ) {
		list( $new, $gone, $twice ) = self::differ( self::lines( "known-$name.txt" ), $is );
		same( "$name: nothing new. The rule stands at the top of tests/test-$name.php", 0, count( $new ) );
		foreach ( array_slice( $new, 0, 10 ) as $one => $where ) {
			foreach ( $rules as $begin => $rule ) {
				if ( '' === $begin || 0 === strpos( $one, $begin ) ) {
					break;
				}
			}
			same( "$name: $one ($where)\n  $rule\n  Do not add it to tests/known-$name.txt. Only when a method or a file got another name: change its line there.", 'not there', 'there' );
		}
		same( "$name: well done, these exceptions are not needed any more. Delete their lines in tests/known-$name.txt, so that they cannot come back", array(), $gone );
		same( "$name: each line stands in tests/known-$name.txt once", array(), $twice );
	}

	/** What is new, what is not needed any more, and what stands there twice. @param string[] $known Lines of the list. @param array $is Exception => where. @return array */
	public static function differ( $known, $is ) {
		return array( array_diff_key( $is, array_flip( $known ) ), array_values( array_diff( $known, array_keys( $is ) ) ), array_values( array_diff_assoc( $known, array_unique( $known ) ) ) );
	}
}
