<?php
/**
 * Copies of what a clean-up deletes: tables, settings, timed jobs and folders, in packed parts in an own table of the database.
 * Nobody can open them from outside, and the next backup of the database has them too.
 *
 * Everything is read as bytes and never as text, so a letter, a date or a number comes back exactly as it was. A part counts
 * only after it was read back from the database, unpacked and compared.
 *
 * This class deletes nothing but its own copies.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Clean_Copy
 */
class GuardNgin_Clean_Copy {

	/** So large a table may be when its rows are counted for a print, see mark(). */
	const COUNTED = 50 * MB_IN_BYTES;

	/** Name of the table, after the prefix of this website. */
	const TABLE = 'guardngin_copy';

	/** Bytes and rows of one part, before it is packed. */
	const PIECE = 512 * KB_IN_BYTES;
	const ROWS  = 5000;

	/**
	 * Number of the note beside a copy: the job, and since when its days count. So a copy knows its own age, also when the list of
	 * jobs is lost. No job has so many things.
	 */
	const NOTE = 1000000;

	/** One row or one file larger than this is not copied. */
	const ROW = 4 * MB_IN_BYTES;

	/** Types of columns that are read as a number, and as a date or a time. */
	const NUMBERS = array( 'tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'bit', 'year', 'enum', 'set' );
	const TIMES   = array( 'date', 'time', 'datetime', 'timestamp' );
	const BYTES   = array( 'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob' );
	const TEXTS   = array( 'char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext' );

	/**
	 * Full name of the table with the copies.
	 *
	 * @return string
	 */
	public static function table() {
		return $GLOBALS['wpdb']->prefix . self::TABLE;
	}

	/**
	 * Is the table there? It is made when it is needed for the first time.
	 *
	 * @param bool $make Make it.
	 * @return bool
	 */
	public static function ready( $make = true ) {
		global $wpdb;
		$there = static function () use ( $wpdb ) {
			return self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) );
		};
		if ( $there() || ! $make ) {
			return $there();
		}
		GuardNgin_Tools::make_table( 'CREATE TABLE IF NOT EXISTS `' . self::table() . '` ( job varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, thing int unsigned NOT NULL, part int unsigned NOT NULL, n int unsigned NOT NULL, sum char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, data longblob NOT NULL, PRIMARY KEY (job, thing, part) )' ); // lane missing
		return $there();
	}

	/** Time zone of the connection before session(). Empty = not in there. */
	private static $zone = '';

	/**
	 * Do something with settings of the database that change no value: no strict rules, and all times in UTC. After it they are
	 * as before, because other code of the same request uses the same connection.
	 *
	 * @param callable $do Work.
	 * @return mixed What it gives back.
	 */
	public static function session( $do ) {
		global $wpdb;
		$was = $wpdb->get_row( 'SELECT @@SESSION.sql_mode AS m, @@SESSION.time_zone AS z, @@SESSION.foreign_key_checks AS f', ARRAY_A );
		if ( ! is_array( $was ) ) {
			return null;
		}
		$wpdb->query( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,ALLOW_INVALID_DATES', SESSION time_zone = '+00:00', SESSION foreign_key_checks = 0" );
		self::$zone = (string) $was['z'];
		try {
			return $do();
		} finally {
			self::$zone = '';
			$wpdb->query( $wpdb->prepare( 'SET SESSION sql_mode = %s, SESSION time_zone = %s, SESSION foreign_key_checks = %d', $was['m'], $was['z'], $was['f'] ) );
		}
	}

	/**
	 * Read as the website itself reads. A column of the type TIMESTAMP gives another text in another time zone, and a plugin that
	 * wrote GMT into it gets that text back only in the zone of its own connection.
	 *
	 * @param string $sql Question.
	 * @return array|null Rows. Null = the database did not answer.
	 */
	public static function as_website( $sql ) {
		global $wpdb;
		self::$zone && $wpdb->query( $wpdb->prepare( 'SET SESSION time_zone = %s', self::$zone ) );
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
		$rows = $wpdb->last_error ? null : $rows; // The next question forgets the error.
		self::$zone && $wpdb->query( "SET SESSION time_zone = '+00:00'" );
		return $rows;
	}

	/**
	 * Ask for sizes and times of tables. MySQL 8 and newer keep them for a day, also when another table has this name now. MariaDB does
	 * not know that setting.
	 *
	 * @param callable $ask Question.
	 * @return mixed Its answer.
	 */
	private static function of_now( $ask ) {
		global $wpdb;
		$old = $wpdb->get_row( "SHOW VARIABLES LIKE 'information_schema_stats_expiry'", ARRAY_N );
		$old && $wpdb->query( 'SET SESSION information_schema_stats_expiry = 0' );
		$is = $ask();
		$old && $wpdb->query( 'SET SESSION information_schema_stats_expiry = ' . (int) $old[1] );
		return $is;
	}

	/**
	 * When did somebody write into tables the last time?
	 *
	 * @param string[] $tables Full names.
	 * @return array|null Name => time. 0 = the database does not say it: InnoDB forgets it when the database starts again. Null = it did
	 *                    not answer.
	 */
	public static function written( $tables ) {
		global $wpdb;
		$rows = $tables ? self::of_now(
			static function () use ( $wpdb, $tables ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS name, UNIX_TIMESTAMP( UPDATE_TIME ) AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ( ' . implode( ', ', array_fill( 0, count( $tables ), '%s' ) ) . ' )', array_values( $tables ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
				return $wpdb->last_error ? null : $rows; // The next question forgets the error.
			}
		) : array();
		return is_array( $rows ) ? array_map( 'intval', array_column( $rows, 't', 'name' ) ) + array_fill_keys( $tables, 0 ) : null;
	}

	/**
	 * A small print of a table, to see some days later whether somebody has written into it: how many rows, and the next number that the
	 * database gives to a row. Nothing of what is in it. The rows of a large table are not counted, its size counts there.
	 *
	 * @param string $table Full name.
	 * @return string|null Null = the database did not answer.
	 */
	public static function mark( $table ) {
		global $wpdb;
		$is   = self::of_now(
			static function () use ( $wpdb, $table ) {
				return $wpdb->get_row( $wpdb->prepare( 'SELECT DATA_LENGTH AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ), ARRAY_A );
			}
		);
		if ( ! $is ) {
			return null; // Without its size nobody knows whether its rows can be counted.
		}
		$name = '`' . str_replace( '`', '``', $table ) . '`';
		$make = $wpdb->get_row( "SHOW CREATE TABLE $name", ARRAY_N ); // phpcs:ignore WordPress.DB
		$n    = (int) $is['size'] > self::COUNTED ? 'size ' . (int) $is['size'] : $wpdb->get_var( "SELECT COUNT(*) FROM $name" ); // phpcs:ignore WordPress.DB
		return isset( $make[1] ) && null !== $n ? $n . ' ' . ( preg_match( '~\bAUTO_INCREMENT=(\d+)~', $make[1], $m ) ? $m[1] : '-' ) : null;
	}

	/**
	 * How many rows of a table does a copy speak of?
	 *
	 * @param string $table Full name.
	 * @param array  $shape See shape().
	 * @return int|null Null = the database did not answer.
	 */
	public static function count( $table, $shape ) {
		$n = $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM `$table`" . self::where( $shape, array() ) ); // phpcs:ignore WordPress.DB
		return null === $n ? null : (int) $n;
	}

	/**
	 * How a table is made, or why it cannot be copied so that every byte comes back.
	 *
	 * @param string $table Full name.
	 * @return array|string make, columns (name => kind, charset), key (columns of its unique key, can be empty), rows (about), size.
	 *                      As text: the reason.
	 */
	public static function shape( $table ) {
		global $wpdb;
		if ( ! preg_match( '~^[A-Za-z0-9_$-]{1,64}$~', $table ) ) {
			return 'its name has unusual letters';
		}
		$is = self::of_now(
			static function () use ( $wpdb, $table ) {
				return $wpdb->get_row( $wpdb->prepare( 'SELECT TABLE_TYPE AS kind, ENGINE AS engine, TABLE_ROWS AS n, DATA_LENGTH AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ), ARRAY_A );
			}
		);
		if ( ! $is || 'BASE TABLE' !== $is['kind'] || ! in_array( strtolower( (string) $is['engine'] ), array( 'innodb', 'myisam', 'aria', 'memory' ), true ) ) {
			return $is ? 'it is no normal table' : 'the database does not show it';
		}
		$make = $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N ); // phpcs:ignore WordPress.DB
		if ( ! isset( $make[1] ) || 0 !== strpos( $make[1], "CREATE TABLE `$table` (" ) ) {
			return 'the database does not say how it is made';
		}
		if ( preg_match( '~\bFOREIGN KEY\b|\bPARTITION BY\b|\bWITH SYSTEM VERSIONING\b~', $make[1] ) ) {
			return 'it is tied to another table or split in parts';
		}
		$ties = array(
			$wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = %s', $table ),
			$wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE UNIQUE_CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = %s', $table ),
			$wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND VIEW_DEFINITION LIKE %s', '%' . $wpdb->esc_like( $table ) . '%' ),
		);
		foreach ( $ties as $sql ) {
			$n = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
			if ( null === $n || (int) $n ) {
				return null === $n ? 'the database does not say what is tied to it' : 'something else in the database is tied to it';
			}
		}
		$columns = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, CHARACTER_SET_NAME AS charset, EXTRA AS extra FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION', $table ), ARRAY_A ) as $c ) {
			$type = strtolower( $c['type'] );
			$kind = in_array( $type, self::NUMBERS, true ) ? $type : ( in_array( $type, self::TIMES, true ) ? 'time' : ( in_array( $type, self::BYTES, true ) ? 'bytes' : ( in_array( $type, self::TEXTS, true ) ? 'text' : ( 'json' === $type ? 'json' : '' ) ) ) );
			if ( ! $kind || ! preg_match( '~^[A-Za-z0-9_$ -]+$~', $c['name'] ) ) {
				return 'it has a column of the type ' . GuardNgin_Text::short( $type );
			}
			$columns[ $c['name'] ] = array(
				'kind'    => $kind,
				'charset' => 'text' === $kind ? preg_replace( '~\W~', '', (string) $c['charset'] ) : '',
				// The database fills it by itself. "DEFAULT_GENERATED" is only a default value.
				'made'    => (bool) preg_match( '~(?<!DEFAULT_)GENERATED|\bVIRTUAL\b|\bPERSISTENT\b~i', (string) $c['extra'] ),
			);
		}
		if ( ! $columns || $wpdb->last_error ) {
			return 'the database does not say which columns it has';
		}
		$keys = array();
		foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM `$table`", ARRAY_A ) as $k ) { // phpcs:ignore WordPress.DB
			$name = isset( $k['Column_name'] ) ? $k['Column_name'] : '';
			$good = ! (int) $k['Non_unique'] && null === $k['Sub_part'] && '' === (string) $k['Null'] && isset( $columns[ $name ] ) && ! in_array( $columns[ $name ]['kind'], array( 'float', 'double', 'json' ), true );
			$keys[ $k['Key_name'] ][] = $good ? $name : '';
		}
		$key = array();
		foreach ( $keys as $name => $cols ) {
			if ( ! in_array( '', $cols, true ) && ( ! $key || 'PRIMARY' === $name ) ) {
				$key = $cols;
			}
		}
		return array( 'make' => $make[1], 'columns' => $columns, 'key' => $key, 'rows' => (int) $is['n'], 'size' => (int) $is['size'] );
	}

	/**
	 * A column as the database gives it out byte for byte.
	 *
	 * @param string $name Column.
	 * @param array  $c    Its kind.
	 * @return string
	 */
	private static function out( $name, $c ) {
		switch ( $c['kind'] ) {
			case 'bytes':
			case 'text':
				return "CAST( `$name` AS BINARY )";
			case 'json':
				return "CAST( CAST( `$name` AS CHAR CHARACTER SET utf8mb4 ) AS BINARY )";
			case 'float':
				// A float shows only 6 digits. As a double it shows all of them.
				return "CAST( `$name` + 0E0 AS CHAR )";
			case 'bit':
			case 'enum':
			case 'set':
				return "CAST( `$name` + 0 AS CHAR )";
			default:
				return "CAST( `$name` AS CHAR )";
		}
	}

	/**
	 * A value for the database, only in letters that nothing on the way can change.
	 *
	 * @param string|null $v Value.
	 * @param array       $c Kind of the column.
	 * @return string
	 */
	private static function in( $v, $c ) {
		if ( null === $v ) {
			return 'NULL';
		}
		if ( 'time' === $c['kind'] ) {
			return "'" . preg_replace( '~[^0-9:. -]~', '', $v ) . "'";
		}
		if ( ! in_array( $c['kind'], array( 'text', 'bytes', 'json' ), true ) ) {
			return preg_match( '~^-?\d+(?:\.\d+)?(?:e[+-]?\d+)?$~i', $v ) ? $v : 'NULL';
		}
		if ( '' === $v ) {
			return "''";
		}
		$hex = "x'" . bin2hex( $v ) . "'";
		return 'json' === $c['kind'] ? "CONVERT( $hex USING utf8mb4 )" : ( 'text' === $c['kind'] && $c['charset'] ? '_' . $c['charset'] . ' ' . $hex : $hex );
	}

	/**
	 * The rows behind a place, in the order of the key.
	 *
	 * @param array $shape See shape().
	 * @param array $after Values of the key columns of the last row, empty = from the start.
	 * @return string
	 */
	private static function where( $shape, $after ) {
		// Only some rows of a table of WordPress, such as old enquiries among the posts.
		$only = empty( $shape['only'] ) ? '' : ' WHERE ( ' . $shape['only'] . ' )';
		if ( ! $after || ! $shape['key'] ) {
			return $only;
		}
		$say = '';
		foreach ( array_reverse( $shape['key'] ) as $name ) {
			$v   = self::in( $after[ $name ], $shape['columns'][ $name ] );
			$say = $say ? "( `$name` > $v OR ( `$name` = $v AND $say ) )" : "`$name` > $v";
		}
		// The first part is said once more: only so the database jumps to the place and does not read from the start.
		$name = $shape['key'][0];
		return ( $only ? $only . ' AND' : ' WHERE' ) . " `$name` >= " . self::in( $after[ $name ], $shape['columns'][ $name ] ) . " AND $say";
	}

	/**
	 * Read one part of a table.
	 *
	 * @param string   $table Full name.
	 * @param array    $shape See shape().
	 * @param array    $after Place, see where().
	 * @param int|null $n     So many rows. Null = as many as fit into one part.
	 * @return array|string n, last (place behind it), raw (all of it), sum. As text: why it cannot be copied.
	 */
	public static function portion( $table, $shape, $after = array(), $n = null ) {
		global $wpdb;
		$where = self::where( $shape, $after );
		$order = $shape['key'] ? ' ORDER BY `' . implode( '`, `', $shape['key'] ) . '`' : '';
		if ( null === $n ) {
			$long = array();
			foreach ( $shape['columns'] as $name => $c ) {
				if ( in_array( $c['kind'], array( 'text', 'bytes', 'json' ), true ) ) {
					$long[] = "IFNULL( OCTET_LENGTH( `$name` ), 0 )";
				}
			}
			$sizes = $wpdb->get_col( 'SELECT ' . ( $long ? implode( ' + ', $long ) : '0' ) . " FROM `$table`$where$order LIMIT " . self::ROWS ); // phpcs:ignore WordPress.DB
			if ( $wpdb->last_error ) {
				return 'the database did not answer';
			}
			$n   = 0;
			$sum = 0;
			foreach ( $sizes as $size ) {
				if ( $size > self::ROW || 2 * $size + 64 * KB_IN_BYTES > self::packet() ) { // fill() sends it as hex, and that is twice as long.
					return 'one of its rows is very large';
				}
				$sum += (int) $size + 16 * count( $shape['columns'] );
				if ( $n && $sum > self::PIECE ) {
					break;
				}
				++$n;
			}
			if ( ! $shape['key'] && $n < count( $sizes ) || ( ! $shape['key'] && self::ROWS <= count( $sizes ) ) ) {
				return 'it has no key, and it is too large for one part';
			}
			unset( $sizes );
		}
		$cols = array();
		foreach ( $shape['columns'] as $name => $c ) {
			$cols[] = self::out( $name, $c );
		}
		// One more when it has no key: then a new row is seen too.
		$rows = $n || ! $shape['key'] ? $wpdb->get_results( 'SELECT ' . implode( ', ', $cols ) . " FROM `$table`$where$order LIMIT " . ( $n + ( $shape['key'] ? 0 : 1 ) ), ARRAY_N ) : array(); // phpcs:ignore WordPress.DB
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return 'the database did not answer';
		}
		$names = array_keys( $shape['columns'] );
		foreach ( $names as $i => $name ) {
			if ( 0 === strpos( $shape['columns'][ $name ]['charset'], 'utf8' ) ) {
				foreach ( $rows as $row ) {
					if ( null !== $row[ $i ] && ! preg_match( '//u', $row[ $i ] ) ) {
						return 'it has broken text that the database would not take back';
					}
				}
			}
		}
		if ( ! $shape['key'] ) {
			// Without a key the database gives them in any order.
			usort(
				$rows,
				static function ( $a, $b ) {
					return strcmp( serialize( $a ), serialize( $b ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				}
			);
		}
		$last = $rows && $shape['key'] ? array_intersect_key( array_combine( $names, end( $rows ) ), array_flip( $shape['key'] ) ) : $after;
		$raw  = serialize( array_values( $rows ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- only lists and text.
		return array( 'n' => count( $rows ), 'last' => $last, 'raw' => $raw, 'sum' => hash( 'sha256', $raw ) );
	}

	/**
	 * Are there rows behind this place?
	 *
	 * @param string $table Full name.
	 * @param array  $shape See shape().
	 * @param array  $after Place. Empty = is there any row at all?
	 * @return bool|null Null when the database did not answer.
	 */
	public static function has_more( $table, $shape, $after ) {
		global $wpdb;
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM ( SELECT 1 FROM `$table`" . self::where( $shape, $after ) . ' LIMIT 1 ) AS x' ); // phpcs:ignore WordPress.DB
		return null === $n ? null : (bool) (int) $n;
	}

	/**
	 * Make a table again, under another name and empty.
	 *
	 * @param string $table Full name of the old one.
	 * @param string $as    New name.
	 * @param array  $shape See shape().
	 * @return bool Is it made exactly as the old one?
	 */
	public static function make( $table, $as, $shape ) {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `$as`" ); // phpcs:ignore WordPress.DB -- an own one of a request before.
		$start = "CREATE TABLE `$table` (";
		$wpdb->query( "CREATE TABLE `$as` (" . substr( $shape['make'], strlen( $start ) ) ); // phpcs:ignore WordPress.DB
		return self::same( $table, $as, $shape );
	}

	/**
	 * Is a table made as the copy says? The counter for new rows counts too.
	 *
	 * @param string $table Full name of the old one.
	 * @param string $as    Name now.
	 * @param array  $shape See shape().
	 * @param bool   $count Look at the counter, and set it when the rows are in and it is lower.
	 * @return bool
	 */
	public static function same( $table, $as, $shape, $count = false ) {
		global $wpdb;
		$plain = static function ( $make ) {
			// MySQL 8 writes the letters of a column (utf8mb4) twice when the table was made from this text. The collation says it too.
			return preg_replace( '~ AUTO_INCREMENT=\d+| CHARACTER SET \w+(?= COLLATE \w)~', '', substr( $make, strpos( $make, '(' ) ) );
		};
		$is = static function () use ( $wpdb, $as ) {
			$row = $wpdb->get_row( "SHOW CREATE TABLE `$as`", ARRAY_N ); // phpcs:ignore WordPress.DB
			return isset( $row[1] ) ? $row[1] : '(';
		};
		$now = $is();
		if ( $plain( $now ) !== $plain( $shape['make'] ) ) {
			return false;
		}
		if ( $count && preg_match( '~ AUTO_INCREMENT=(\d+)~', $shape['make'], $m ) && false === strpos( $now, $m[0] ) ) {
			$wpdb->query( "ALTER TABLE `$as` AUTO_INCREMENT = " . $m[1] ); // phpcs:ignore WordPress.DB
			return false !== strpos( $is(), $m[0] );
		}
		return true;
	}

	/**
	 * Put the rows of one part into a table. The same part can be put twice: PHP may have been killed in the middle of it.
	 *
	 * @param string $table Full name.
	 * @param array  $shape See shape().
	 * @param string $raw   Part, see portion().
	 * @return bool
	 */
	public static function fill( $table, $shape, $raw ) {
		global $wpdb;
		$rows = unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$all  = array_values( $shape['columns'] );
		$cols = array();
		foreach ( $shape['columns'] as $name => $c ) {
			if ( ! $c['made'] ) {
				$cols[] = "`$name`";
			}
		}
		if ( ! $shape['key'] ) {
			$wpdb->query( "DELETE FROM `$table`" ); // phpcs:ignore WordPress.DB -- an own table that is just being filled.
		}
		$start = "REPLACE INTO `$table` (" . implode( ', ', $cols ) . ') VALUES ';
		$sql   = '';
		$most  = min( MB_IN_BYTES, self::packet() / 2 );
		$put   = static function () use ( $wpdb, $start, &$sql ) {
			$ok  = '' === $sql || false !== $wpdb->query( $start . $sql ); // phpcs:ignore WordPress.DB
			$sql = '';
			return $ok;
		};
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$one = array();
			foreach ( $row as $i => $v ) {
				if ( ! $all[ $i ]['made'] ) {
					$one[] = self::in( $v, $all[ $i ] );
				}
			}
			$one = '(' . implode( ',', $one ) . ')';
			if ( '' !== $sql && strlen( $sql ) + strlen( $one ) > $most && ! $put() ) {
				return false;
			}
			$sql .= ( '' === $sql ? '' : ',' ) . $one;
		}
		return is_array( $rows ) && $put();
	}

	/**
	 * Largest question that the database takes. When it does not say, it is the old limit of MySQL.
	 *
	 * @return int
	 */
	public static function packet() {
		static $most = 0;
		$most = $most ? $most : (int) $GLOBALS['wpdb']->get_var( 'SELECT @@max_allowed_packet' );
		return $most ? $most : MB_IN_BYTES;
	}

	// ---------------------------------------------------------------- The parts.

	/**
	 * Save one part and prove it: read it back, unpack it, compare it.
	 *
	 * @param string $job   Key of the job.
	 * @param int    $thing Number of the table, folder, or list.
	 * @param int    $part  Number of the part.
	 * @param int    $n     How many rows or files are in it.
	 * @param string $raw   All of it.
	 * @return int Bytes of the packed part. 0 = there is no proven copy.
	 */
	public static function put( $job, $thing, $part, $n, $raw ) {
		global $wpdb;
		$zip = function_exists( 'gzcompress' ) && function_exists( 'gzuncompress' ) ? gzcompress( $raw, 6 ) : false;
		if ( ! $zip || 2 * strlen( $zip ) + KB_IN_BYTES > self::packet() ) {
			return 0;
		}
		$sum = hash( 'sha256', $raw );
		$wpdb->query( $wpdb->prepare( 'REPLACE INTO `' . self::table() . '` (job, thing, part, n, sum, data) VALUES ( %s, %d, %d, %d, %s, ', $job, $thing, $part, $n, $sum ) . "x'" . bin2hex( $zip ) . "' )" ); // phpcs:ignore WordPress.DB
		$back = self::get( $job, $thing, $part );
		return $back && $back['n'] === $n && $back['raw'] === $raw ? strlen( $zip ) : 0;
	}

	/**
	 * One part, unpacked and compared with its own sum.
	 *
	 * @param string $job   Key of the job.
	 * @param int    $thing Number of the thing.
	 * @param int    $part  Number of the part.
	 * @return array|null n, sum, raw.
	 */
	public static function get( $job, $thing, $part ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT n, sum, data FROM `' . self::table() . '` WHERE job = %s AND thing = %d AND part = %d', $job, $thing, $part ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$raw = $row && function_exists( 'gzuncompress' ) ? @gzuncompress( $row['data'] ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return is_string( $raw ) && hash( 'sha256', $raw ) === $row['sum'] ? array( 'n' => (int) $row['n'], 'sum' => $row['sum'], 'raw' => $raw ) : null;
	}

	/**
	 * Write the note beside a copy.
	 *
	 * @param string $job  Key of the job.
	 * @param array  $what The job.
	 * @param int    $time Its days count from here.
	 * @return bool Is it there, and proven?
	 */
	public static function note( $job, $what, $time ) {
		return (bool) self::put( $job, self::NOTE, 0, $time, serialize( $what ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * Which copies are there, and how old are they?
	 *
	 * @return array|null Key of the job => time of its note, 0 = it has none. Null = the database did not answer.
	 */
	public static function there() {
		global $wpdb;
		$is = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', self::table() ) );
		if ( ! $is ) {
			return null === $is ? null : array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT job, MAX( IF( thing = %d, n, 0 ) ) AS t FROM `' . self::table() . '` GROUP BY job', self::NOTE ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $wpdb->last_error || ! is_array( $rows ) ? null : array_map( 'intval', array_column( $rows, 't', 'job' ) );
	}

	/**
	 * Are all parts of a thing in the copy?
	 *
	 * @param string   $job   Key of the job.
	 * @param int      $thing Number of the thing.
	 * @param int      $parts So many parts it has.
	 * @param int|null $part  Only the one with this number.
	 * @return bool|null Null = the database did not answer.
	 */
	public static function has( $job, $thing, $parts, $part = null ) {
		global $wpdb;
		$n = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . self::table() . '` WHERE job = %s AND thing = %d', $job, $thing ) . ( null === $part ? '' : ' AND part = ' . (int) $part ) ); // phpcs:ignore WordPress.DB
		return null === $n ? null : $parts && (int) $n === (int) $parts;
	}

	/**
	 * Delete the copy of a job. In portions, because it can be large. The note is the last one that goes.
	 *
	 * @param string $job Key of the job.
	 * @return bool Is it gone?
	 */
	public static function forget( $job ) {
		global $wpdb;
		if ( ! self::ready( false ) ) {
			return true;
		}
		do {
			$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM `' . self::table() . '` WHERE job = %s ORDER BY thing, part LIMIT 50', $job ) ); // phpcs:ignore WordPress.DB
		} while ( $n && GuardNgin_Job::more() );
		return '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . self::table() . '` WHERE job = %s', $job ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Bytes of all copies.
	 *
	 * @return int
	 */
	public static function size() {
		return self::ready( false ) ? (int) $GLOBALS['wpdb']->get_var( 'SELECT SUM( OCTET_LENGTH( data ) ) FROM `' . self::table() . '`' ) : 0; // phpcs:ignore WordPress.DB
	}
}
