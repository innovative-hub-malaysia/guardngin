<?php
/**
 * A real database for the tests of the redirects: SQLite in memory, with the few words of MySQL that they use.
 *
 * @package GuardNgin
 */

/**
 * As $wpdb: numbers come back as text, a failed question gives null or false.
 */
class Redirect_Db {
	public $prefix        = 'wp_';
	public $posts         = 'wp_posts';
	public $postmeta      = 'wp_postmeta';
	public $terms         = 'wp_terms';
	public $term_taxonomy = 'wp_term_taxonomy';
	public $options       = 'wp_options';
	public $insert_id     = 0;
	public $last_error    = '';
	public $asked         = array();
	/** Say no to every question with this text in it. */
	public $refuse = '';
	/** PHP is killed right before the question with this text. */
	public $kill = '';
	/** With true nothing works after that, also not what the same request does at its end. */
	public $dead = false;
	/** The options at that moment. */
	public $left = null;
	/** lane missing: what the server says about InnoDB (DEFAULT, YES, NO, null = nothing), and the type of each table that was made. */
	public $inno  = 'DEFAULT';
	public $types = array();
	private $db;
	private $list;

	/** lane activity. */
	public function get_blog_prefix() {
		return $this->prefix;
	}
	/** lane 156. */
	public function suppress_errors( $suppress = true ) {
		return false;
	}
	public function __construct() {
		$this->list = new Fake_Db();
		$this->db = class_exists( 'Pdo\\Sqlite' ) ? new \Pdo\Sqlite( 'sqlite::memory:' ) : new PDO( 'sqlite::memory:' );
		$this->db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$make = method_exists( $this->db, 'createFunction' ) ? 'createFunction' : 'sqliteCreateFunction';
		foreach ( array(
			'GET_LOCK'     => static function () {
				return 1;
			},
			'RELEASE_LOCK' => static function () {
				return 1;
			},
			'CRC32'        => 'crc32',
			// lane missing: for the table of the plugin Redirection.
			'REGEXP'          => static function ( $want, $text ) {
				return null === $text ? null : (int) preg_match( '~' . $want . '~iu', $text );
			},
			'LEFT_'           => static function ( $text, $n ) {
				return mb_substr( (string) $text, 0, $n );
			},
			'NO_SLASH'        => static function ( $text ) {
				return rtrim( (string) $text, '/' );
			},
			'SUBSTRING'       => static function ( $text, $from ) {
				return $from > 0 ? (string) mb_substr( (string) $text, $from - 1 ) : '';
			},
			'LOCATE'          => static function ( $what, $text, $from = 1 ) {
				$at = $from > mb_strlen( (string) $text ) ? false : mb_stripos( (string) $text, $what, $from - 1 );
				return false === $at ? 0 : $at + 1;
			},
			'CONCAT'          => static function ( ...$all ) {
				return implode( '', $all );
			},
			'SUBSTRING_INDEX' => static function ( $text, $by, $n ) {
				$all = explode( $by, (string) $text );
				return implode( $by, $n > 0 ? array_slice( $all, 0, $n ) : array_slice( $all, $n ) );
			},
			'CONCAT_WS'    => static function ( $by, ...$all ) {
				return implode( $by, array_filter( $all, static function ( $v ) {
					return null !== $v;
				} ) );
			},
		) as $name => $f ) {
			$this->db->$make( $name, $f );
		}
		$this->db->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_name TEXT, post_title TEXT, post_content TEXT, post_status TEXT, post_type TEXT, post_password TEXT DEFAULT \'\', post_parent INTEGER DEFAULT 0); CREATE TABLE wp_postmeta (post_id INTEGER, meta_key TEXT, meta_value TEXT); CREATE TABLE wp_terms (term_id INTEGER, slug TEXT); CREATE TABLE wp_term_taxonomy (term_id INTEGER, taxonomy TEXT, count INTEGER); CREATE TABLE wp_options (option_name TEXT PRIMARY KEY, option_value TEXT, autoload TEXT)' );
	}

	public function get_charset_collate() {
		return 'DEFAULT CHARSET=utf8mb4';
	}

	public function esc_like( $t ) {
		return addcslashes( $t, '_%\\' );
	}

	public function prepare( $sql, ...$args ) {
		if ( 0 === strpos( ltrim( $sql ), 'SELECT option_value' ) && array( 'active_plugins' ) === $args || 0 === strpos( $sql, 'UPDATE' ) && isset( $args[2] ) && 'active_plugins' === $args[1] ) {
			return array( $sql, $args ); // The list of plugins stands with the options, see Fake_Db in stubs.php.
		}
		if ( substr_count( str_replace( '%%', '', $sql ), '%' ) !== count( $args ) ) {
			echo "PREPARE with the wrong number of values: $sql\n";
			$GLOBALS['failed']++;
		}
		$n = 0;
		return preg_replace_callback(
			'~%[%sd]~',
			function ( $m ) use ( &$n, $args ) {
				if ( '%%' === $m[0] ) {
					return '%';
				}
				$v = $args[ $n++ ];
				return '%d' === $m[0] ? (string) (int) $v : $this->db->quote( (string) $v );
			},
			$sql
		);
	}

	private function run( $sql ) {
		$this->asked[]    = $sql;
		$this->last_error = '';
		if ( null !== $this->left ) {
			throw new Exception( 'dead' );
		}
		if ( '' !== $this->kill && false !== strpos( $sql, $this->kill ) ) {
			$this->kill = '';
			$this->left = $this->dead ? $GLOBALS['options'] : null;
			throw new Exception( 'killed' );
		}
		if ( '' !== $this->refuse && false !== strpos( $sql, $this->refuse ) ) {
			$this->last_error = 'refused';
			return null;
		}
		// lane missing.
		if ( strpos( $sql, 'information_schema.ENGINES' ) ) {
			return $this->db->query( 'SELECT ' . ( null === $this->inno ? 'NULL' : $this->db->quote( $this->inno ) ) );
		}
		if ( preg_match( '~^CREATE TABLE IF NOT EXISTS `(\w+)`.*?( ENGINE=InnoDB)?$~s', $sql, $m ) ) {
			if ( isset( $m[2] ) && ! in_array( $this->inno, array( 'DEFAULT', 'YES' ), true ) ) {
				$this->last_error = "Unknown storage engine 'InnoDB'";
				return null;
			}
			$this->types += array( $m[1] => isset( $m[2] ) ? 'InnoDB' : 'the usual one' );
		}
		if ( 0 === strpos( $sql, 'CREATE TABLE' ) ) {
			$sql = preg_replace( array( '~\) DEFAULT CHARSET.*$~s', '~\bid bigint\(20\) unsigned NOT NULL AUTO_INCREMENT~', '~PRIMARY KEY  \(id\),~', '~,\s*KEY \w+ \([\w,]+\)~', '~ unsigned~', '~,\s*,~' ), array( ')', 'id INTEGER PRIMARY KEY AUTOINCREMENT', '', '', '', ',' ), $sql );
			$sql = preg_replace( '~\s*KEY k \(k\)~', '', $sql );
			$sql = preg_replace( '~,\s*\)\s*$~', ')', $sql );
		}
		if ( preg_match( "~^SHOW TABLES LIKE '(.*)'$~", $sql, $m ) ) {
			$sql = 'SELECT name FROM sqlite_master WHERE name = ' . $this->db->quote( stripslashes( $m[1] ) );
		}
		$sql = preg_replace( '~\bIF\(~', 'iif(', $sql );
		// lane missing.
		$sql = str_replace( array( ' LEFT(', "TRIM(TRAILING '/' FROM " ), array( ' LEFT_(', 'NO_SLASH(' ), $sql );
		$sql = preg_replace( '~NOW\(\) - INTERVAL (\d+) DAY~', "datetime('" . gmdate( 'Y-m-d H:i:s' ) . "', '-$1 days')", $sql );
		$sql = str_replace( 'INSERT IGNORE', 'INSERT OR IGNORE', $sql );
		$sql = str_replace( 'ON DUPLICATE KEY UPDATE', 'ON CONFLICT(k, day) DO UPDATE SET', $sql );
		$sql = preg_replace( "~LIKE '((?:[^']|'')*)'~", "LIKE '$1' ESCAPE '\\'", $sql );
		return $this->db->query( $sql );
	}

	public function query( $sql ) {
		if ( is_array( $sql ) ) {
			return $this->list->query( $sql );
		}
		$add = 0;
		if ( strpos( $sql, 'ON DUPLICATE KEY UPDATE' ) ) {
			$add = (int) $this->db->query( 'SELECT COUNT(*) FROM wp_guardngin_missed' )->fetchColumn();
		}
		$r = $this->run( $sql );
		if ( ! $r ) {
			return false;
		}
		if ( 0 === strpos( $sql, 'INSERT' ) ) {
			$this->insert_id = (int) $this->db->lastInsertId();
		}
		if ( strpos( $sql, 'ON DUPLICATE KEY UPDATE' ) ) {
			return $add < (int) $this->db->query( 'SELECT COUNT(*) FROM wp_guardngin_missed' )->fetchColumn() ? 1 : 2;
		}
		return $r->rowCount();
	}

	public function get_results( $sql ) {
		$r = $this->run( $sql );
		return $r ? array_map(
			static function ( $row ) {
				return (object) array_map(
					static function ( $v ) {
						return null === $v ? null : (string) $v;
					},
					$row
				);
			},
			$r->fetchAll( PDO::FETCH_ASSOC )
		) : array(); // As the real one: only last_error says that it was an error.
	}

	public function get_row( $sql ) {
		$r = $this->get_results( $sql );
		return $r ? $r[0] : null;
	}

	public function get_col( $sql ) {
		return array_map(
			static function ( $row ) {
				return current( (array) $row );
			},
			(array) $this->get_results( $sql )
		);
	}

	public function get_var( $sql ) {
		if ( is_array( $sql ) ) {
			return $this->list->get_var( $sql );
		}
		$r = $this->get_col( $sql );
		return $r ? $r[0] : null;
	}

	private function value( $v ) {
		return null === $v ? 'NULL' : $this->db->quote( (string) $v );
	}

	public function insert( $table, $new ) {
		return $this->query( "INSERT INTO `$table` (" . implode( ', ', array_keys( $new ) ) . ') VALUES (' . implode( ', ', array_map( array( $this, 'value' ), $new ) ) . ')' );
	}

	public function update( $table, $new, $where ) {
		$set = static function ( $all, $db ) {
			$out = array();
			foreach ( $all as $k => $v ) {
				$out[] = "$k = " . $db->value( $v );
			}
			return $out;
		};
		return $this->query( "UPDATE `$table` SET " . implode( ', ', $set( $new, $this ) ) . ' WHERE ' . implode( ' AND ', $set( $where, $this ) ) );
	}
}

/** lane missing: the table of the plugin Redirection, empty. */
function missing_table( $db ) {
	$db->query( 'DROP TABLE IF EXISTS wp_redirection_404' );
	$db->query( 'CREATE TABLE wp_redirection_404 (url TEXT, agent TEXT, referrer TEXT, ip TEXT, created TEXT)' );
	$db->query( "CREATE TABLE IF NOT EXISTS wp_redirection_items (id INTEGER PRIMARY KEY, url TEXT, match_data TEXT, regex INTEGER DEFAULT 0, last_count INTEGER DEFAULT 0, last_access TEXT, status TEXT DEFAULT 'enabled', action_type TEXT DEFAULT 'url', action_code INTEGER DEFAULT 301, action_data TEXT DEFAULT '/n1/', match_type TEXT DEFAULT 'url', title TEXT)" );
}

/**
 * Visits to an address that is not there.
 *
 * @param Redirect_Db $db  Database.
 * @param string      $url Address.
 * @param int         $n   How many.
 * @param array       $is  who = different visitors, days = different days, agent, referrer, ip = one for all, last = time of the last one.
 */
function missing_add( $db, $url, $n, $is = array() ) {
	$is  += array( 'who' => 5, 'days' => 3, 'agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0', 'referrer' => '', 'last' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
	$rows = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$ip     = array_key_exists( 'ip', $is ) ? $is['ip'] : '192.0.2.' . ( $i % $is['who'] + 10 );
		$rows[] = '(' . implode( ', ', array_map( static function ( $v ) {
			return null === $v ? 'NULL' : "'" . str_replace( "'", "''", $v ) . "'";
		}, array( $url, $is['agent'], $is['referrer'], $ip, gmdate( 'Y-m-d H:i:s', strtotime( $is['last'] . ' UTC' ) - ( $i % $is['days'] ) * DAY_IN_SECONDS ) ) ) ) . ')';
	}
	foreach ( array_chunk( $rows, 200 ) as $part ) {
		$db->query( 'INSERT INTO wp_redirection_404 (url, agent, referrer, ip, created) VALUES ' . implode( ', ', $part ) );
	}
}
