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
	private $db;

	public function __construct() {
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
		$this->asked[] = $sql;
		if ( null !== $this->left ) {
			throw new Exception( 'dead' );
		}
		if ( '' !== $this->kill && false !== strpos( $sql, $this->kill ) ) {
			$this->kill = '';
			$this->left = $this->dead ? $GLOBALS['options'] : null;
			throw new Exception( 'killed' );
		}
		if ( '' !== $this->refuse && false !== strpos( $sql, $this->refuse ) ) {
			return null;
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
		$sql = str_replace( 'INSERT IGNORE', 'INSERT OR IGNORE', $sql );
		$sql = str_replace( 'ON DUPLICATE KEY UPDATE', 'ON CONFLICT(k, day) DO UPDATE SET', $sql );
		$sql = preg_replace( "~LIKE '((?:[^']|'')*)'~", "LIKE '$1' ESCAPE '\\'", $sql );
		return $this->db->query( $sql );
	}

	public function query( $sql ) {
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
		) : null;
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
