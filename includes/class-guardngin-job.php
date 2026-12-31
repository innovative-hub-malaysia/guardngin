<?php
/**
 * One module in pieces. A module has steps, a step can stop half-way and go on in the next request.
 *
 * Shared hosting stops PHP after 30 seconds and does not allow set_time_limit(). So a request works for SOFT
 * seconds, and nothing it waits for may take longer than HARD.
 *
 * A step is a public static function of the module. It gets this object, keeps its place in $job->data, and gives
 * its items, or null when it wants to go on later.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Job
 */
class GuardNgin_Job {

	const OPTION = 'guardngin_jobs';
	const SOFT   = 10;
	const HARD   = 18;
	/** Seconds after the start of the request at which a fix has to be over, too. */
	const END    = 26;
	const TRIES  = 2;
	const SLICES = 60;

	/**
	 * Step now.
	 *
	 * @var int
	 */
	public $step = 0;

	/**
	 * Place and findings of the step now.
	 *
	 * @var array
	 */
	public $data = array();

	/**
	 * What the step now could not look at so far, see GuardNgin_Sight.
	 *
	 * @var array
	 */
	public $missed = array();

	/**
	 * Results of the finished steps.
	 *
	 * @var array
	 */
	public $items = array();

	/**
	 * Seconds used so far.
	 *
	 * @var float
	 */
	public $seconds = 0.0;

	/**
	 * Requests used by the step now.
	 *
	 * @var int
	 */
	public $slices = 0;

	/**
	 * Requests in a row that died in this place.
	 *
	 * @var int
	 */
	public $tries = 0;

	/**
	 * Start of the job.
	 *
	 * @var int
	 */
	public $started = 0;

	/**
	 * Start and work time of this request. Null = no limit.
	 *
	 * @var array|null
	 */
	private static $clock = null;

	/**
	 * Jobs of a read-only run, which may not save anything.
	 *
	 * @var array
	 */
	private static $memory = array();

	/**
	 * Start of this request, for the tests. Null = PHP says it. 0 = nobody stops this one.
	 *
	 * @var float|null
	 */
	public static $from = null;

	/**
	 * Seconds that a fix still has in this request. WordPress and other timers can have used some before it.
	 *
	 * @return float On the command line nobody stops PHP.
	 */
	public static function left() {
		$from = self::$from;
		if ( null === $from ) {
			$from = 'cli' !== PHP_SAPI && isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : 0;
		}
		return $from ? self::END - ( GuardNgin_Rules::now() - $from ) : PHP_INT_MAX;
	}

	/**
	 * Limit for every request that WordPress makes during a fix: no answer in time is an answer that the fix understands. A PHP that
	 * the server stops leaves its change without a test.
	 *
	 * @param array $args Request settings.
	 * @return array
	 */
	public static function last( $args ) {
		$times           = 1 + ( isset( $args['redirection'] ) ? (int) $args['redirection'] : 5 );
		$args['timeout'] = min( isset( $args['timeout'] ) ? (float) $args['timeout'] : 5, max( 1, self::left() / $times ) );
		return $args;
	}

	/**
	 * Start the clock of this request.
	 *
	 * @param float|null $soft Work time in seconds. Null = no limit.
	 */
	public static function clock( $soft = self::SOFT ) {
		self::$clock = null === $soft ? null : array( microtime( true ), $soft );
	}

	/**
	 * Is there time for one more piece?
	 *
	 * @param float|null $soft Another limit, for work that cannot be stopped.
	 * @return bool
	 */
	public static function more( $soft = null ) {
		return ! self::$clock || microtime( true ) - self::$clock[0] < ( null === $soft ? self::$clock[1] : min( $soft, self::$clock[1] ) );
	}

	/**
	 * The time a request may wait, never longer than this request may live.
	 *
	 * @param float $want Seconds.
	 * @return float
	 */
	public static function cap( $want ) {
		return self::$clock ? max( 1, min( $want, self::HARD - ( microtime( true ) - self::$clock[0] ) ) ) : $want;
	}

	/**
	 * Limit for every request that WordPress makes during a check, also its own update checks.
	 *
	 * @param array  $args Request settings.
	 * @param string $url  Address.
	 * @return array
	 */
	public static function http( $args, $url = '' ) {
		if ( preg_match( '~^https?://[\w.-]*wordpress\.org/~', $url ) ) {
			$args['redirection'] = 0;
		}
		$times           = 1 + ( isset( $args['redirection'] ) ? (int) $args['redirection'] : 5 );
		$args['timeout'] = min( isset( $args['timeout'] ) ? (float) $args['timeout'] : 5, self::cap( self::HARD ) / $times );
		return $args;
	}

	/**
	 * The job of a module: a saved one goes on, unless it is older than an hour.
	 *
	 * @param string $id Module.
	 * @return GuardNgin_Job
	 */
	public static function load( $id ) {
		$all  = self::all();
		$job  = new self();
		$from = isset( $all[ $id ] ) && is_array( $all[ $id ] ) && $all[ $id ]['started'] > time() - HOUR_IN_SECONDS ? $all[ $id ] : array( 'started' => time() );
		foreach ( $from as $k => $v ) {
			$job->$k = $v;
		}
		return $job;
	}

	/**
	 * Keep the job for the next request.
	 *
	 * @param string $id Module.
	 */
	public function save( $id ) {
		$all        = self::all();
		$all[ $id ] = get_object_vars( $this );
		self::store( $all );
	}

	/**
	 * Forget the job of a module.
	 *
	 * @param string $id Module.
	 */
	public static function clear( $id ) {
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			self::store( $all );
		}
	}

	/**
	 * All unfinished jobs.
	 *
	 * @return array
	 */
	private static function all() {
		$all = GuardNgin_Runner::readonly() ? self::$memory : GuardNgin_Lock::fresh( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Save them.
	 *
	 * @param array $all Jobs.
	 */
	private static function store( $all ) {
		if ( GuardNgin_Runner::readonly() ) {
			self::$memory = $all;
		} else {
			update_option( self::OPTION, $all, false );
		}
	}
}
