<?php
/**
 * Arguments of the notification list route (GET notificationx/v1/nx,
 * includes/Core/Rest/Posts.php) and of the feedback entries list
 * (GET notificationx/v1/feedback-entries, includes/Core/Rest/Popup.php).
 *
 * @package Notificationx
 */

use NotificationX\Core\Database;
use NotificationX\Core\Helper;
use NotificationX\Core\REST;
use NotificationX\Core\Rest\Posts;

class Test_REST_List_Params extends WP_UnitTestCase {

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	public function setUp(): void {
		parent::setUp();
		REST::get_instance();
		global $wp_rest_server;
		$this->server = $wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		$this->fresh_query_builder();
		parent::tearDown();
	}

	protected function notification( $title, $enabled ) {
		$now = Helper::mysql_time();
		$id  = Database::get_instance()->insert_post(
			Database::$table_posts,
			[
				'title'        => $title,
				'type'         => 'comments',
				'source'       => 'wp_comments',
				'theme'        => 'comments_theme-one',
				'is_inline'    => '',
				'global_queue' => false,
				'enabled'      => $enabled,
				'data'         => [ 'type' => 'comments', 'source' => 'wp_comments', 'themes' => 'comments_theme-one' ],
				'created_at'   => $now,
				'updated_at'   => $now,
			]
		);
		$this->assertGreaterThan( 0, $id );
		return (int) $id;
	}

	/**
	 * A subscriber with only the capability the list routes check.
	 */
	protected function as_reader() {
		$user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		get_user_by( 'id', $user )->add_cap( 'read_notificationx' );
		wp_set_current_user( $user );
	}

	/**
	 * Database::query() keeps one shared builder whose clauses carry over to
	 * the next call in the same PHP process, so start each list query fresh.
	 */
	protected function fresh_query_builder() {
		$property = new ReflectionProperty( Database::class, 'query' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	protected function list_request( $query = [] ) {
		$this->fresh_query_builder();
		$request = new WP_REST_Request( 'GET', '/notificationx/v1/nx' );
		$request->set_query_params( $query );
		return $this->server->dispatch( $request );
	}

	protected function titles( $response ) {
		$this->assertSame( 200, $response->get_status() );
		$titles = wp_list_pluck( $response->get_data()['posts'], 'title' );
		sort( $titles );
		return $titles;
	}

	public function test_route_declares_its_arguments() {
		$routes = $this->server->get_routes();
		$this->assertArrayHasKey( '/notificationx/v1/nx', $routes );

		$args = null;
		foreach ( $routes['/notificationx/v1/nx'] as $endpoint ) {
			if ( ! empty( $endpoint['methods']['GET'] ) ) {
				$args = $endpoint['args'];
			}
		}
		$this->assertNotNull( $args );
		$this->assertSame( [ 'all', 'enabled', 'disabled' ], $args['status']['enum'] );
		$this->assertSame( 'integer', $args['page']['type'] );
		$this->assertSame( 1, $args['page']['minimum'] );
		$this->assertSame( Posts::LIST_MAX_PAGE, $args['page']['maximum'] );
		$this->assertSame( 'integer', $args['per_page']['type'] );
		$this->assertSame( 1, $args['per_page']['minimum'] );
		$this->assertSame( Posts::LIST_MAX_PER_PAGE, $args['per_page']['maximum'] );
		$this->assertSame( 'string', $args['s']['type'] );
		$this->assertSame( Posts::LIST_MAX_SEARCH_LENGTH, $args['s']['maxLength'] );
		$this->assertSame( 'sanitize_text_field', $args['s']['sanitize_callback'] );
		$this->assertSame( 'rest_validate_request_arg', $args['s']['validate_callback'] );
	}

	public function test_status_filters_the_list() {
		$this->notification( 'List alpha', true );
		$this->notification( 'List beta', false );
		$this->as_reader();

		$this->assertSame( [ 'List alpha', 'List beta' ], $this->titles( $this->list_request() ) );
		$this->assertSame( [ 'List alpha', 'List beta' ], $this->titles( $this->list_request( [ 'status' => 'all' ] ) ) );
		$this->assertSame( [ 'List alpha' ], $this->titles( $this->list_request( [ 'status' => 'enabled' ] ) ) );
		$this->assertSame( [ 'List beta' ], $this->titles( $this->list_request( [ 'status' => 'disabled' ] ) ) );
	}

	public function test_search_and_paging() {
		$this->notification( 'List alpha', true );
		$this->notification( 'List beta', true );
		$this->notification( 'List gamma', true );
		$this->as_reader();

		$response = $this->list_request( [ 's' => 'beta' ] );
		$this->assertSame( [ 'List beta' ], $this->titles( $response ) );
		$this->assertSame( 'beta', $response->get_data()['search_keyword'] );

		$this->assertCount( 2, $this->titles( $this->list_request( [ 'page' => '1', 'per_page' => '2' ] ) ) );
		$this->assertCount( 1, $this->titles( $this->list_request( [ 'page' => '2', 'per_page' => '2' ] ) ) );
		$this->assertCount( 3, $this->titles( $this->list_request( [ 'per_page' => (string) Posts::LIST_MAX_PER_PAGE ] ) ) );
	}

	/**
	 * @dataProvider invalid_arguments
	 */
	public function test_invalid_arguments_are_refused( $query ) {
		$this->as_reader();
		$response = $this->list_request( $query );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	public static function invalid_arguments() {
		return [
			'unknown status'        => [ [ 'status' => 'archived' ] ],
			'status in other case'  => [ [ 'status' => 'Enabled' ] ],
			'status as a list'      => [ [ 'status' => [ 'all' ] ] ],
			'page zero'             => [ [ 'page' => '0' ] ],
			'negative page'         => [ [ 'page' => '-2' ] ],
			'page not a number'     => [ [ 'page' => 'two' ] ],
			'page above limit'      => [ [ 'page' => (string) ( Posts::LIST_MAX_PAGE + 1 ) ] ],
			'per_page zero'         => [ [ 'per_page' => '0' ] ],
			'per_page above limit'  => [ [ 'per_page' => (string) ( Posts::LIST_MAX_PER_PAGE + 1 ) ] ],
			'per_page not a number' => [ [ 'per_page' => '1.5' ] ],
			'search too long'       => [ [ 's' => str_repeat( 'a', Posts::LIST_MAX_SEARCH_LENGTH + 1 ) ] ],
		];
	}

	public function test_search_length_counts_characters_and_text_is_sanitized() {
		$this->notification( 'List alpha', true );
		$this->as_reader();

		$long = str_repeat( "\u{00E9}", Posts::LIST_MAX_SEARCH_LENGTH );
		$this->assertGreaterThan( Posts::LIST_MAX_SEARCH_LENGTH, strlen( $long ) );
		$response = $this->list_request( [ 's' => $long ] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $long, $response->get_data()['search_keyword'] );

		$response = $this->list_request( [ 's' => '<b>alpha</b>' ] );
		$this->assertSame( 'alpha', $response->get_data()['search_keyword'] );
		$this->assertSame( [ 'List alpha' ], $this->titles( $response ) );
	}

	public function test_block_editor_picker_request_is_accepted() {
		$this->notification( 'List alpha', true );
		$this->as_reader();
		// blocks/notificationx/components/inspector.js
		$this->assertSame( [ 'List alpha' ], $this->titles( $this->list_request( [ 'per_page' => '999' ] ) ) );
	}

	public function test_permissions() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->list_request()->get_status() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertSame( 403, $this->list_request()->get_status() );
	}

	public function test_direct_call_keeps_values_in_range() {
		$this->notification( 'List alpha', true );
		$this->notification( 'List beta', false );

		$request = new WP_REST_Request( 'GET', '/notificationx/v1/nx' );
		$request->set_query_params(
			[
				'status'   => 'archived',
				'page'     => '-3',
				'per_page' => '99999',
				's'        => [ 'list' ],
			]
		);
		$this->fresh_query_builder();
		$data   = Posts::get_instance()->get_items( $request );
		$titles = wp_list_pluck( $data['posts'], 'title' );
		sort( $titles );
		$this->assertSame( [ 'List alpha', 'List beta' ], $titles );
		$this->assertSame( '', $data['search_keyword'] );
	}

	public function test_feedback_entries_notification_id_is_a_whole_number() {
		$this->as_reader();

		$request = new WP_REST_Request( 'GET', '/notificationx/v1/feedback-entries' );
		$request->set_query_params( [ 'notification_id' => 'abc' ] );
		$this->assertSame( 400, $this->server->dispatch( $request )->get_status() );

		$request->set_query_params( [ 'notification_id' => '5' ] );
		$this->assertSame( 200, $this->server->dispatch( $request )->get_status() );

		$request->set_query_params( [] );
		$this->assertSame( 200, $this->server->dispatch( $request )->get_status() );
	}
}
