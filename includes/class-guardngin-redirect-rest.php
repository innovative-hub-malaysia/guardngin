<?php
/**
 * The redirects for our own SEO tools: /wp-json/guardngin/v1/redirects.
 *
 * Who may use it: a user who may manage the options of this website (in a network: its administrator). A tool logs in with an application
 * password of WordPress, there is no key of GuardNgin. The tests are the same as on the page, and every answer says what is wrong.
 *
 * GET    /redirects                 list: page, per_page, search, only
 * POST   /redirects                 one: old, new, code, kind, note, active, confirm
 * GET    /redirects/12              one
 * POST   /redirects/12              change it (PUT and PATCH too)
 * DELETE /redirects/12              delete it
 * POST   /redirects/many            add, change and delete many: add = list, change = list with id, delete = ids, confirm, test
 * GET    /redirects/missed          addresses that visitors do not find, with suggestions
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirect_Rest
 */
class GuardNgin_Redirect_Rest {

	const SPACE = 'guardngin/v1';

	/** So many in one request, and seconds after which no other one is started. */
	const MANY  = 100;
	const LIMIT = 20;

	/**
	 * Say to WordPress what there is.
	 */
	public static function routes() {
		$may = array( __CLASS__, 'may' );
		// show_in_index: visitors do not need to read in /wp-json/ that GuardNgin is here, and what it can be asked.
		$one = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$new = array(
			'old'     => array( 'type' => 'string', 'description' => 'Old address, such as /old/' ),
			'new'     => array( 'type' => 'string', 'description' => 'New address' ),
			'code'    => array( 'type' => 'integer', 'enum' => GuardNgin_Redirect_List::CODES ),
			'kind'    => array( 'type' => 'string', 'enum' => array( 'one', 'all', 'rest' ), 'description' => 'one = this address, all = it and everything below it, rest = the same, and the rest of the address goes along' ),
			'note'    => array( 'type' => 'string' ),
			'active'  => array( 'type' => 'boolean' ),
			'confirm' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => GuardNgin_Redirect_Test::ASK ), 'description' => 'other = another website is right, unsure = save it also when an address gives no clear answer' ),
		);
		register_rest_route(
			self::SPACE,
			'/redirects',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => self::calls( 'find' ),
					'permission_callback' => $may,
					'show_in_index'       => false,
					'args'                => array(
						'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100 ),
						'search'   => array( 'type' => 'string', 'default' => '' ),
						'only'     => array( 'type' => 'string', 'enum' => array( '', 'on', 'off', 'fault', 'other', 'hand', 'slug', 'found' ), 'default' => '' ),
					),
				),
				array( 'methods' => 'POST', 'callback' => self::calls( 'add' ), 'permission_callback' => $may, 'show_in_index' => false, 'args' => array_replace_recursive( $new, array( 'old' => array( 'required' => true ), 'new' => array( 'required' => true ) ) ) ),
			)
		);
		register_rest_route( self::SPACE, '/redirects/missed', array( 'methods' => 'GET', 'callback' => self::calls( 'missed' ), 'permission_callback' => $may, 'show_in_index' => false ) );
		register_rest_route(
			self::SPACE,
			'/redirects/many',
			array(
				'methods'             => 'POST',
				'callback'            => self::calls( 'many' ),
				'permission_callback' => $may,
				'show_in_index'       => false,
				'args'                => array(
					'add'     => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'maxItems' => self::MANY ),
					'change'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'maxItems' => self::MANY ),
					'delete'  => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'maxItems' => 1000 ),
					'confirm' => $new['confirm'],
					'test'    => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only test the ones to add, save nothing' ),
				),
			)
		);
		register_rest_route(
			self::SPACE,
			'/redirects/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => self::calls( 'get' ), 'permission_callback' => $may, 'show_in_index' => false, 'args' => $one ),
				array( 'methods' => 'POST, PUT, PATCH', 'callback' => self::calls( 'change' ), 'permission_callback' => $may, 'show_in_index' => false, 'args' => $one + $new ),
				array( 'methods' => 'DELETE', 'callback' => self::calls( 'delete' ), 'permission_callback' => $may, 'show_in_index' => false, 'args' => $one ),
			)
		);
	}

	/**
	 * Who may use this?
	 *
	 * @return bool
	 */
	public static function may() {
		return current_user_can( 'manage_options' ) && current_user_can( GuardNgin_Settings::cap() );
	}

	/**
	 * Load what is needed only when somebody asks.
	 *
	 * @param string $name Function.
	 * @return callable
	 */
	private static function calls( $name ) {
		return static function ( $request ) use ( $name ) {
			guardngin_load_checks();
			if ( ! GuardNgin_Redirect_List::ready() ) {
				return new WP_Error( 'guardngin_table', 'The table for the redirects could not be made.', array( 'status' => 500 ) );
			}
			$out = self::$name( $request );
			if ( ! is_wp_error( $out ) ) {
				// No cache keeps a list that only an administrator may see.
				$out = rest_ensure_response( $out );
				$out->header( 'Cache-Control', 'no-store, private' );
			}
			return $out;
		};
	}

	/**
	 * A redirect for a tool.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	public static function show( $row ) {
		return array(
			'id'         => (int) $row->id,
			'old'        => $row->old,
			'new'        => $row->new,
			'code'       => (int) $row->code,
			'kind'       => $row->kind,
			'active'     => (bool) $row->active,
			'visits'     => (int) $row->visits,
			'last_visit' => $row->last && $row->last > '1971' ? str_replace( ' ', 'T', $row->last ) . 'Z' : null,
			'note'       => $row->note,
			'group'      => $row->part,
			'made'       => $row->made,
			'problem'    => 'again' === $row->fault ? '' : $row->fault,
		);
	}

	/**
	 * An answer with a code: 400 for a test that was not good.
	 *
	 * @param array $r Answer of the tests.
	 * @return array|WP_Error
	 */
	private static function result( $r ) {
		return $r['ok'] ? $r : new WP_Error( 'guardngin_' . $r['code'], $r['message'], array( 'status' => 'missing' === $r['code'] ? 404 : ( 'database' === $r['code'] ? 500 : 400 ) ) + array_diff_key( $r, array( 'ok' => 1, 'message' => 1 ) ) );
	}

	/**
	 * What was confirmed.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array
	 */
	private static function yes( $q ) {
		return array_intersect( (array) $q['confirm'], GuardNgin_Redirect_Test::ASK );
	}

	/**
	 * What was sent about a redirect.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array
	 */
	private static function sent( $q ) {
		$out = array( 'made' => 'rest' );
		foreach ( array( 'old', 'new', 'code', 'kind', 'note', 'active' ) as $name ) {
			if ( null !== $q[ $name ] ) {
				$out[ $name ] = $q[ $name ];
			}
		}
		return $out;
	}

	/**
	 * The list.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return WP_REST_Response
	 */
	private static function find( $q ) {
		$r   = GuardNgin_Redirect_List::find( array( 'search' => $q['search'], 'only' => $q['only'], 'page' => $q['page'], 'per' => $q['per_page'] ) );
		$out = rest_ensure_response( array_map( array( __CLASS__, 'show' ), $r['rows'] ) );
		$out->header( 'X-WP-Total', (string) $r['total'] );
		$out->header( 'X-WP-TotalPages', (string) (int) ceil( $r['total'] / $q['per_page'] ) );
		return $out;
	}

	/**
	 * One.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array|WP_Error
	 */
	private static function get( $q ) {
		$row = GuardNgin_Redirect_List::get( (int) $q['id'] );
		return $row ? self::show( $row ) : self::result( array( 'ok' => false, 'code' => 'missing', 'message' => 'This redirect does not exist.' ) );
	}

	/**
	 * Add one.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array|WP_Error
	 */
	private static function add( $q ) {
		return self::result( GuardNgin_Redirect_Test::add( array( self::sent( $q ) ), self::yes( $q ) )[0] );
	}

	/**
	 * Change one.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array|WP_Error
	 */
	private static function change( $q ) {
		return self::result( GuardNgin_Redirect_Test::change( (int) $q['id'], self::sent( $q ), self::yes( $q ) ) );
	}

	/**
	 * Delete one.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array|WP_Error
	 */
	private static function delete( $q ) {
		$n = GuardNgin_Redirect_Test::remove( array( (int) $q['id'] ) );
		return self::result( $n ? array( 'ok' => true, 'code' => 'deleted', 'message' => 'Deleted.', 'id' => (int) $q['id'] ) : array( 'ok' => false, 'code' => 'missing', 'message' => 'This redirect does not exist.' ) );
	}

	/**
	 * Many. Every one has its own answer, in the same order.
	 *
	 * @param WP_REST_Request $q Request.
	 * @return array
	 */
	private static function many( $q ) {
		$until = time() + self::LIMIT;
		$yes   = self::yes( $q );
		$out   = array( 'add' => array(), 'change' => array(), 'deleted' => 0 );
		if ( $q['delete'] ) {
			$out['deleted'] = GuardNgin_Redirect_Test::remove( $q['delete'] );
		}
		foreach ( (array) $q['change'] as $in ) {
			$out['change'][] = time() >= $until ? array( 'ok' => false, 'code' => 'later', 'message' => 'There was no time left for this one. Send it again.' ) : GuardNgin_Redirect_Test::change( isset( $in['id'] ) ? (int) $in['id'] : 0, $in, $yes );
		}
		$list = array();
		foreach ( (array) $q['add'] as $in ) {
			$list[] = array( 'made' => 'rest' ) + (array) $in;
		}
		$out['add'] = array_values( GuardNgin_Redirect_Test::add( $list, $yes, $until, ! $q['test'] ) );
		return $out;
	}

	/**
	 * Addresses that visitors do not find.
	 *
	 * @return array
	 */
	private static function missed() {
		return array_map(
			static function ( $row ) {
				return array( 'old' => $row->old, 'visits' => $row->n, 'days' => $row->days, 'last' => $row->last, 'suggestions' => GuardNgin_Redirect_Care::match( $row->old )['list'] );
			},
			GuardNgin_Redirect_Care::missed( 200 )
		);
	}
}
