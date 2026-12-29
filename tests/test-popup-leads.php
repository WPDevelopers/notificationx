<?php
/**
 * Popup and exit-intent form submissions (`POST /notificationx/v1/popup-submit`).
 *
 * - Submissions are leads: they are kept out of the Cache Limit clean-up.
 *   Display entries keep the Cache Limit, and the oldest go first.
 * - The public route is rate-limited per visitor address and popup (IPv6 by
 *   /64). Over the limit the reply is a 429 with the usual body, nothing is
 *   saved and no email is sent. Every number is filterable; 0 turns it off.
 * - Long values are trimmed; a too-long email is dropped and the lead kept.
 * - The address saved with a lead is the connection's own, not a request header.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Admin\EntriesMailReceiver;
use NotificationX\Admin\Settings;
use NotificationX\Core\Database;
use NotificationX\Core\Limiter;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\Extensions\Popup\PopupNotification;

class Test_Popup_Leads extends WP_UnitTestCase {

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Cache Limit before the test.
	 *
	 * @var mixed
	 */
	protected $cache_limit;

	/**
	 * $_SERVER values the tests change, restored afterwards.
	 *
	 * @var array
	 */
	protected $server_vars = array();

	/**
	 * wp_using_ext_object_cache() before the test.
	 *
	 * @var bool
	 */
	protected $ext_cache;

	public function setUp(): void {
		parent::setUp();

		REST::get_instance();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		// The route is public; every request here is anonymous.
		wp_set_current_user( 0 );
		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP' ) as $key ) {
			$this->server_vars[ $key ] = isset( $_SERVER[ $key ] ) ? $_SERVER[ $key ] : null;
		}
		$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP'] );

		$this->cache_limit = Settings::get_instance()->get( 'settings.cache_limit', 100 );
		$this->ext_cache   = (bool) wp_using_ext_object_cache();
		// The database counter, unless a test asks for the cache one.
		wp_using_ext_object_cache( false );
		$this->reset_entry_count_memo();
	}

	public function tearDown(): void {
		Settings::get_instance()->set( 'settings.cache_limit', $this->cache_limit );
		wp_using_ext_object_cache( $this->ext_cache );
		foreach ( $this->server_vars as $key => $value ) {
			if ( null === $value ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	/**
	 * Entries::count() keeps its first result for the whole PHP process; give
	 * each test a fresh one.
	 */
	protected function reset_entry_count_memo() {
		$property = new ReflectionProperty( Entries::class, 'count' );
		$property->setAccessible( true );
		$property->setValue( Entries::get_instance(), array() );
	}

	protected function create_notification( $type, $source, $theme, $enabled = true ) {
		$saved = PostType::get_instance()->save_post(
			array(
				'type'    => $type,
				'source'  => $source,
				'themes'  => $theme,
				'enabled' => $enabled,
				'title'   => "popup leads test {$source}",
			)
		);
		$this->assertNotEmpty( $saved['nx_id'] );
		return (int) $saved['nx_id'];
	}

	protected function popup( $enabled = true ) {
		return $this->create_notification( 'popup', 'popup_notification', 'popup_notification_theme-four', $enabled );
	}

	protected function exit_intent( $enabled = true ) {
		return $this->create_notification( 'exit_intent', 'exit_intent_custom', 'exit_intent_custom_theme-one', $enabled );
	}

	protected function submit( $nx_id, $params = array() ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/popup-submit' );
		$params  = array_merge(
			array(
				'nx_id'   => $nx_id,
				'message' => 'Hello',
			),
			$params
		);
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request );
	}

	/**
	 * Insert `$count` entries for a notification and return their IDs.
	 * `$timestamps` optionally gives each entry its own time, in insert order.
	 */
	protected function seed( $nx_id, $source, $count, $timestamps = array() ) {
		global $wpdb;
		$ids = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			Entries::get_instance()->insert_entry(
				array(
					'nx_id'     => $nx_id,
					'source'    => $source,
					'entry_key' => "{$source}_{$nx_id}_{$i}",
					'data'      => array(
						'title'     => "Entry {$i}",
						'timestamp' => isset( $timestamps[ $i - 1 ] ) ? $timestamps[ $i - 1 ] : time(),
					),
				)
			);
			$ids[] = (int) $wpdb->insert_id;
		}
		return $ids;
	}

	protected function entry_ids( $nx_id ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( "SELECT entry_id FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d ORDER BY entry_id", $nx_id ) )
		);
	}

	protected function latest_data( $nx_id ) {
		global $wpdb;
		return maybe_unserialize(
			$wpdb->get_var( $wpdb->prepare( "SELECT data FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d ORDER BY entry_id DESC LIMIT 1", $nx_id ) )
		);
	}

	protected function limit_to( $limit ) {
		add_filter(
			'nx_popup_submit_rate_limit',
			function () use ( $limit ) {
				return $limit;
			}
		);
	}

	/* ---------------------------------------------------------------------
	 * Leads and the Cache Limit
	 * ------------------------------------------------------------------ */

	public function test_popup_leads_are_kept_past_the_cache_limit() {
		Settings::get_instance()->set( 'settings.cache_limit', 5 );
		$nx_id  = $this->popup();
		$seeded = $this->seed( $nx_id, 'popup_notification', 5 );

		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		}

		$ids = $this->entry_ids( $nx_id );
		$this->assertCount( 8, $ids );
		$this->assertSame( array(), array_values( array_diff( $seeded, $ids ) ), 'No earlier lead may be removed.' );
	}

	public function test_exit_intent_leads_are_kept_past_the_cache_limit() {
		Settings::get_instance()->set( 'settings.cache_limit', 5 );
		$nx_id  = $this->exit_intent();
		$seeded = $this->seed( $nx_id, 'exit_intent_custom', 5 );

		$this->assertSame( 200, $this->submit( $nx_id, array( 'email' => 'jane@example.org' ) )->get_status() );

		$ids = $this->entry_ids( $nx_id );
		$this->assertCount( 6, $ids );
		$this->assertSame( array(), array_values( array_diff( $seeded, $ids ) ) );
	}

	public function test_disabled_popup_is_still_accepted_and_its_leads_kept() {
		Settings::get_instance()->set( 'settings.cache_limit', 5 );
		$nx_id = $this->popup( false );
		$this->seed( $nx_id, 'popup_notification', 5 );

		$response = $this->submit( $nx_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertCount( 6, $this->entry_ids( $nx_id ) );
	}

	public function test_display_entries_keep_the_cache_limit_oldest_first() {
		Settings::get_instance()->set( 'settings.cache_limit', 5 );
		$nx_id = $this->create_notification( 'notification_bar', 'press_bar', 'press_bar_theme-one' );
		// Like a first load of orders: the newest is inserted first, so the
		// lowest entry ID holds the newest time.
		$now    = time();
		$seeded = $this->seed( $nx_id, 'press_bar', 6, array( $now - 100, $now - 200, $now - 300, $now - 400, $now - 500, $now - 600 ) );

		$queries = array();
		add_filter(
			'query',
			function ( $query ) use ( &$queries ) {
				if ( 0 === strpos( ltrim( $query ), 'DELETE' ) ) {
					$queries[] = $query;
				}
				return $query;
			}
		);
		// Two new entries on top of six, with a limit of five: the three
		// oldest by time go, which here are the highest IDs.
		Limiter::get_instance()->remove( $nx_id, 2 );

		$this->assertSame( array_slice( $seeded, 0, 3 ), $this->entry_ids( $nx_id ) );
		$this->assertCount( 1, $queries );
		$this->assertStringContainsString( 'ORDER BY `created_at` ASC, `entry_id` ASC', $queries[0] );
		$this->assertStringContainsString( 'LIMIT 3', $queries[0] );
	}

	public function test_entries_with_the_same_time_go_lowest_id_first() {
		Settings::get_instance()->set( 'settings.cache_limit', 3 );
		$nx_id  = $this->create_notification( 'notification_bar', 'press_bar', 'press_bar_theme-one' );
		$same   = time() - 100;
		$seeded = $this->seed( $nx_id, 'press_bar', 4, array( $same, $same, $same, $same ) );

		Limiter::get_instance()->remove( $nx_id, 1 );

		$this->assertSame( array_slice( $seeded, 2 ), $this->entry_ids( $nx_id ) );
	}

	public function test_delete_order_accepts_only_plain_columns() {
		$nx_id = $this->create_notification( 'notification_bar', 'press_bar', 'press_bar_theme-one' );
		$this->seed( $nx_id, 'press_bar', 6 );

		$queries = array();
		add_filter(
			'query',
			function ( $query ) use ( &$queries ) {
				if ( 0 === strpos( ltrim( $query ), 'DELETE' ) ) {
					$queries[] = $query;
				}
				return $query;
			}
		);
		$db      = Database::get_instance();
		$table   = Database::$table_entries;
		$deleted = $db->delete_posts( $table, array( 'nx_id' => $nx_id ), 1, 'RAND()' );
		$db->delete_posts( $table, array( 'nx_id' => $nx_id ), 1, 'entry_id DESC LIMIT 5' );
		$db->delete_posts( $table, array( 'nx_id' => $nx_id ), 1, 'entry_id,' );
		$db->delete_posts( $table, array( 'nx_id' => $nx_id ), 1, 'entry_id desc' );
		$db->delete_posts( $table, array( 'nx_id' => $nx_id ), 1, 'created_at, entry_id DESC' );

		$this->assertSame( 1, $deleted );
		$this->assertStringNotContainsString( 'ORDER BY', $queries[0] );
		$this->assertStringNotContainsString( 'ORDER BY', $queries[1] );
		$this->assertStringNotContainsString( 'ORDER BY', $queries[2] );
		$this->assertStringContainsString( 'ORDER BY `entry_id` DESC LIMIT 1', $queries[3] );
		$this->assertStringContainsString( 'ORDER BY `created_at` ASC, `entry_id` DESC LIMIT 1', $queries[4] );
		$this->assertCount( 1, $this->entry_ids( $nx_id ) );
	}

	public function test_can_entry_filter_still_decides() {
		$nx_id = $this->popup();
		$seen  = array();
		add_filter(
			'nx_can_entry_popup_notification',
			function ( $can, $entry, $post ) use ( &$seen ) {
				$seen = array( $entry, $post );
				return false;
			},
			10,
			3
		);

		$response = $this->submit( $nx_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertSame( array(), $this->entry_ids( $nx_id ) );
		$this->assertSame( $nx_id, (int) $seen[0]['nx_id'] );
		$this->assertSame( 'popup_notification', $seen[0]['source'] );
		$this->assertSame( 'popup_notification', $seen[1]['source'] );
	}

	/* ---------------------------------------------------------------------
	 * Rate limit
	 * ------------------------------------------------------------------ */

	public function test_rate_limit_allows_thirty_then_answers_429() {
		$nx_id = $this->popup();

		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertSame( 200, $this->submit( $nx_id )->get_status(), "Submission {$i}" );
		}
		$response = $this->submit( $nx_id );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( array( 'success', 'message' ), array_keys( $response->get_data() ) );
		$this->assertFalse( $response->get_data()['success'] );
		$this->assertIsString( $response->get_data()['message'] );
		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'Retry-After', $headers );
		$this->assertGreaterThan( 0, (int) $headers['Retry-After'] );
		$this->assertLessThanOrEqual( 600, (int) $headers['Retry-After'] );
		$this->assertCount( 30, $this->entry_ids( $nx_id ) );
	}

	public function test_rate_limited_submission_saves_nothing_and_sends_no_email() {
		$this->limit_to( 1 );
		$nx_id = $this->popup();

		$mails = 0;
		add_filter(
			'pre_wp_mail',
			function () use ( &$mails ) {
				++$mails;
				return true;
			}
		);
		$inserted = 0;
		add_action(
			'nx_after_entry_inserted',
			function () use ( &$inserted ) {
				++$inserted;
			}
		);
		// What "Entries mail" hooks when it is switched on.
		add_action( 'nx_after_entry_inserted', array( EntriesMailReceiver::get_instance(), 'notify_on_entry' ) );

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 1, $mails );
		$this->assertSame( 1, $inserted );

		$this->assertSame( 429, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 1, $mails, 'No email for a refused submission.' );
		$this->assertSame( 1, $inserted );
		$this->assertCount( 1, $this->entry_ids( $nx_id ) );
	}

	public function test_rate_limit_is_per_popup() {
		$this->limit_to( 1 );
		$first  = $this->popup();
		$second = $this->exit_intent( false );

		$this->assertSame( 200, $this->submit( $first )->get_status() );
		$this->assertSame( 429, $this->submit( $first )->get_status() );
		$this->assertSame( 200, $this->submit( $second )->get_status() );
	}

	public function test_rate_limit_is_per_address() {
		$this->limit_to( 1 );
		$nx_id = $this->popup();

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 429, $this->submit( $nx_id )->get_status() );

		$_SERVER['REMOTE_ADDR'] = '192.0.2.11';
		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
	}

	public function test_forwarded_headers_do_not_change_the_address() {
		$this->limit_to( 1 );
		$nx_id = $this->popup();

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20';
		$_SERVER['HTTP_CLIENT_IP']       = '198.51.100.21';
		$this->assertSame( 429, $this->submit( $nx_id )->get_status() );
	}

	public function test_rate_limit_starts_again_after_the_window() {
		$this->limit_to( 1 );
		$nx_id = $this->popup();

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 429, $this->submit( $nx_id )->get_status() );

		// Move the stored window into the past.
		global $wpdb;
		$key = PopupNotification::submit_rate_key( '192.0.2.10', $nx_id );
		$wpdb->update( $wpdb->options, array( 'option_value' => '2|' . ( time() - 601 ) ), array( 'option_name' => '_transient_' . $key ) );
		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 429, $this->submit( $nx_id )->get_status(), 'A new window has the same limit.' );
	}

	public function test_rate_limit_numbers_are_filterable() {
		$nx_id = $this->popup();
		$args  = array();
		add_filter(
			'nx_popup_submit_rate_limit',
			function ( $limit, $id ) use ( &$args ) {
				$args[] = array( $limit, $id );
				return 2;
			},
			10,
			2
		);
		add_filter(
			'nx_popup_submit_rate_window',
			function () {
				return 50;
			}
		);

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$response = $this->submit( $nx_id );

		$this->assertSame( 429, $response->get_status() );
		$this->assertLessThanOrEqual( 50, (int) $response->get_headers()['Retry-After'] );
		$this->assertSame( array( 30, $nx_id ), $args[0], 'The filter gets the default and the popup ID.' );
	}

	public function test_a_limit_of_zero_turns_the_rate_limit_off() {
		$this->limit_to( 0 );
		$nx_id = $this->popup();

		for ( $i = 0; $i < 35; $i++ ) {
			$this->assertSame( 200, $this->submit( $nx_id )->get_status(), "Submission {$i}" );
		}
		$this->assertCount( 35, $this->entry_ids( $nx_id ) );
	}

	public function test_client_address_is_filterable() {
		$this->limit_to( 1 );
		$nx_id = $this->popup();
		$n     = 0;
		add_filter(
			'nx_popup_submit_client_ip',
			function ( $ip ) use ( &$n ) {
				++$n;
				return '203.0.113.' . $n;
			}
		);

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( 200, $this->submit( $nx_id )->get_status(), 'A proxy filter decides the address.' );
	}

	/**
	 * The address saved with the only entry of a notification.
	 */
	protected function saved_address( $nx_id ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT data FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d", $nx_id ) );
		$this->assertCount( 1, $rows );
		$data = maybe_unserialize( $rows[0] );
		return $data['ip'];
	}

	public function test_saved_address_is_the_connection_address() {
		$popup       = $this->popup();
		$exit_intent = $this->exit_intent();

		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'not an address';
		$_SERVER['HTTP_CLIENT_IP']       = '198.51.100.21';
		$this->assertSame( 200, $this->submit( $popup )->get_status() );
		$this->assertSame( '192.0.2.10', $this->saved_address( $popup ) );

		unset( $_SERVER['HTTP_CLIENT_IP'] );
		$this->assertSame( 200, $this->submit( $exit_intent )->get_status() );
		$this->assertSame( '192.0.2.10', $this->saved_address( $exit_intent ) );
	}

	public function test_saved_address_follows_the_proxy_filter() {
		$nx_id = $this->popup();
		add_filter(
			'nx_popup_submit_client_ip',
			function () {
				return '203.0.113.7';
			}
		);

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( '203.0.113.7', $this->saved_address( $nx_id ) );
	}

	public function test_saved_address_is_empty_when_the_server_has_none() {
		$nx_id = $this->popup();
		unset( $_SERVER['REMOTE_ADDR'] );

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$this->assertSame( '', $this->saved_address( $nx_id ) );
	}

	public function test_ipv6_addresses_are_grouped_by_64() {
		$this->assertSame( '2001:db8:1:2::/64', PopupNotification::submit_address_group( '2001:db8:1:2:aaaa::1' ) );
		$this->assertSame( '2001:db8:1:2::/64', PopupNotification::submit_address_group( '2001:DB8:1:2:FFFF:1:2:3' ) );
		$this->assertSame( '2001:db8:1:3::/64', PopupNotification::submit_address_group( '2001:db8:1:3::1' ) );
		$this->assertSame( '192.0.2.5', PopupNotification::submit_address_group( '192.0.2.5' ) );
		$this->assertSame( '192.0.2.5', PopupNotification::submit_address_group( '::ffff:192.0.2.5' ), 'IPv4-mapped addresses count as IPv4.' );
		$this->assertSame( '', PopupNotification::submit_address_group( '' ) );

		$this->limit_to( 1 );
		$nx_id = $this->popup();

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
		$this->assertSame( 429, $this->submit( $nx_id )->get_status(), 'Same /64.' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
		$this->assertSame( 200, $this->submit( $nx_id )->get_status(), 'Another /64.' );
	}

	public function test_other_types_are_refused_and_not_counted() {
		$this->limit_to( 1 );
		$bar = $this->create_notification( 'notification_bar', 'press_bar', 'press_bar_theme-one' );

		$this->assertSame( 404, $this->submit( $bar )->get_status() );
		$this->assertSame( 404, $this->submit( $bar )->get_status(), 'A refused request is not rate-limited.' );
		$this->assertSame( 404, $this->submit( 999999 )->get_status() );
		$this->assertSame( array(), $this->entry_ids( $bar ) );
	}

	/* ---------------------------------------------------------------------
	 * Rate-limit counters
	 * ------------------------------------------------------------------ */

	protected function counter_row( $key ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", '_transient_' . $key ) );
	}

	public function test_db_counter_counts_each_submission_in_one_statement() {
		$key               = PopupNotification::submit_rate_key( '192.0.2.50', 7 );
		$statements        = 0;
		$selects_insert_id = 0;
		add_filter(
			'query',
			function ( $query ) use ( &$statements, &$selects_insert_id, $key ) {
				if ( false !== strpos( $query, 'LAST_INSERT_ID(' ) && false !== strpos( $query, "'_transient_{$key}'" ) ) {
					++$statements;
				}
				if ( 0 === stripos( ltrim( $query ), 'SELECT LAST_INSERT_ID' ) ) {
					++$selects_insert_id;
				}
				return $query;
			}
		);

		$first  = PopupNotification::submit_count_in_db( $key, 600 );
		$second = PopupNotification::submit_count_in_db( $key, 600 );
		$third  = PopupNotification::submit_count_in_db( $key, 600 );

		$this->assertSame( array( 1, 2, 3 ), array( $first['count'], $second['count'], $third['count'] ) );
		$this->assertSame( $first['start'], $third['start'] );
		$this->assertSame( 3, $statements, 'One counting statement per submission.' );
		$this->assertSame( 0, $selects_insert_id, 'The count comes from the statement itself.' );
		$this->assertSame( '3|' . $first['start'], $this->counter_row( $key ) );
		$this->assertSame( (string) ( $first['start'] + 600 ), get_option( '_transient_timeout_' . $key ), 'WordPress can clean the row up.' );
		global $wpdb;
		$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nx\\_popup\\_submit\\_rl\\_%'" );
		$this->assertSame( 1, $rows, 'The pattern used below finds a counter row.' );
	}

	public function test_db_counter_starts_a_new_window_when_the_old_one_ended() {
		global $wpdb;
		$key = PopupNotification::submit_rate_key( '192.0.2.51', 7 );
		PopupNotification::submit_count_in_db( $key, 600 );
		PopupNotification::submit_count_in_db( $key, 600 );

		$wpdb->update( $wpdb->options, array( 'option_value' => '9|' . ( time() - 600 ) ), array( 'option_name' => '_transient_' . $key ) );
		$past = PopupNotification::submit_count_in_db( $key, 600 );

		$wpdb->update( $wpdb->options, array( 'option_value' => '9|' . ( time() + 3600 ) ), array( 'option_name' => '_transient_' . $key ) );
		$future = PopupNotification::submit_count_in_db( $key, 600 );

		$this->assertSame( 1, $past['count'], 'An ended window starts again.' );
		$this->assertSame( 1, $future['count'], 'A start in the future (clock change) starts again.' );
		$this->assertLessThanOrEqual( time(), $future['start'] );
	}

	public function test_refused_submissions_do_not_make_the_window_longer() {
		$this->limit_to( 1 );
		$nx_id = $this->popup();
		$key   = PopupNotification::submit_rate_key( '192.0.2.10', $nx_id );

		$this->assertSame( 200, $this->submit( $nx_id )->get_status() );
		$start = explode( '|', $this->counter_row( $key ) )[1];
		for ( $i = 0; $i < 3; $i++ ) {
			$response = $this->submit( $nx_id );
			$this->assertSame( 429, $response->get_status() );
		}

		$this->assertSame( $start, explode( '|', $this->counter_row( $key ) )[1] );
		$this->assertLessThanOrEqual( 600, (int) $response->get_headers()['Retry-After'] );
		$this->assertCount( 1, $this->entry_ids( $nx_id ) );
	}

	public function test_persistent_object_cache_counter_is_used_when_available() {
		global $wpdb;
		wp_using_ext_object_cache( true );
		$this->limit_to( 2 );
		$nx_id = $this->popup();

		$codes = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$codes[] = $this->submit( $nx_id )->get_status();
		}
		$response = $this->submit( $nx_id );

		$this->assertSame( array( 200, 200, 429 ), $codes );
		$this->assertLessThanOrEqual( 600, (int) $response->get_headers()['Retry-After'] );
		$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nx\\_popup\\_submit\\_rl\\_%'" );
		$this->assertSame( 0, $rows, 'No options rows with a persistent cache.' );
		$this->assertCount( 2, $this->entry_ids( $nx_id ) );
	}

	public function test_cache_counter_counts_and_starts_again_after_expiry() {
		$key = PopupNotification::submit_rate_key( '192.0.2.52', 7 );

		$first  = PopupNotification::submit_count_in_cache( $key, 600 );
		$second = PopupNotification::submit_count_in_cache( $key, 600 );
		wp_cache_delete( $key, 'nx_popup_submit' );
		$again = PopupNotification::submit_count_in_cache( $key, 600 );

		$this->assertSame( array( 1, 2, 1 ), array( $first['count'], $second['count'], $again['count'] ) );
		$this->assertSame( $first['start'], $second['start'] );
	}

	public function test_a_locked_counter_is_tried_twice_then_refused() {
		global $wpdb;
		$this->limit_to( 30 );
		$nx_id    = $this->popup();
		$attempts = 0;
		// A database whose counter row stays locked (the error names a deadlock).
		add_filter(
			'query',
			function ( $query ) use ( &$attempts ) {
				if ( false !== strpos( $query, 'LAST_INSERT_ID( IF' ) ) {
					++$attempts;
					return 'SELECT * FROM `Deadlock found when trying to get lock`';
				}
				return $query;
			}
		);
		$suppress = $wpdb->suppress_errors( true );

		$response = $this->submit( $nx_id );

		$wpdb->suppress_errors( $suppress );
		$this->assertSame( 2, $attempts );
		$this->assertSame( 429, $response->get_status() );
		$this->assertLessThanOrEqual( 10, (int) $response->get_headers()['Retry-After'] );
		$this->assertSame( array(), $this->entry_ids( $nx_id ) );
	}

	public function test_lock_errors_are_recognised() {
		$this->assertTrue( PopupNotification::is_lock_error( 'Deadlock found when trying to get lock; try restarting transaction' ) );
		$this->assertTrue( PopupNotification::is_lock_error( 'Lock wait timeout exceeded; try restarting transaction' ) );
		$this->assertFalse( PopupNotification::is_lock_error( "Table 'x' doesn't exist" ) );
		$this->assertFalse( PopupNotification::is_lock_error( '' ) );
	}

	/**
	 * A persistent cache like Redis: when the counter expired between add()
	 * and incr(), incr() creates it again with no expiry and returns 1.
	 */
	public function test_cache_counter_gets_its_expiry_back_after_an_expiry_race() {
		global $wp_object_cache;
		$original        = $wp_object_cache;
		$wp_object_cache = new NX_Test_Redis_Like_Cache();
		$key             = PopupNotification::submit_rate_key( '192.0.2.53', 7 );

		$hit = PopupNotification::submit_count_in_cache( $key, 600 );

		$sets            = $wp_object_cache->sets;
		$wp_object_cache = $original;
		$this->assertSame( 1, $hit['count'] );
		$this->assertContains( array( $key, 1, 600 ), $sets, 'The counter is set again with the window as expiry.' );
		$this->assertContains( array( $key . '_start', $hit['start'], 600 ), $sets );
	}

	public function test_falls_back_when_the_counting_statement_fails() {
		global $wpdb;
		$this->limit_to( 1 );
		$nx_id = $this->popup();
		// A database that refuses the statement.
		add_filter(
			'query',
			function ( $query ) {
				return false !== strpos( $query, 'LAST_INSERT_ID( IF' ) ? 'SELECT nx_counter_unavailable(' : $query;
			}
		);
		$suppress = $wpdb->suppress_errors( true );

		$codes = array( $this->submit( $nx_id )->get_status(), $this->submit( $nx_id )->get_status() );

		$wpdb->suppress_errors( $suppress );
		$this->assertSame( array( 200, 429 ), $codes );
		$key = PopupNotification::submit_rate_key( '192.0.2.10', $nx_id );
		$this->assertSame( 2, get_transient( $key . '_fallback' )['count'] );
	}

	/**
	 * A database that can't run the counting statement (SQLite, for one) must
	 * not print the error: with WP_DEBUG_DISPLAY on it would go out before the
	 * JSON reply, and the front end could not read it.
	 */
	public function test_a_failing_counting_statement_prints_nothing() {
		global $wpdb;
		$this->limit_to( 1 );
		$nx_id = $this->popup();
		add_filter(
			'query',
			function ( $query ) {
				return false !== strpos( $query, 'LAST_INSERT_ID( IF' ) ? 'SELECT nx_counter_unavailable(' : $query;
			}
		);
		$suppress = $wpdb->suppress_errors( false );
		$shown    = $wpdb->show_errors( true );

		ob_start();
		$codes  = array( $this->submit( $nx_id )->get_status(), $this->submit( $nx_id )->get_status() );
		$output = ob_get_clean();

		$wpdb->show_errors( $shown );
		$wpdb->suppress_errors( $suppress );
		$this->assertSame( array( 200, 429 ), $codes );
		$this->assertSame( '', $output );
		$this->assertFalse( $wpdb->suppress_errors, 'wpdb error suppression is restored' );
	}

	/* ---------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------ */

	public function test_notice_route_does_not_load_form_entries() {
		global $wpdb;
		$popup = $this->popup();
		$this->seed( $popup, 'popup_notification', 3 );
		$bar = $this->create_notification( 'notification_bar', 'press_bar', 'press_bar_theme-one' );
		$this->seed( $bar, 'press_bar', 1 );

		$selects = array();
		add_filter(
			'query',
			function ( $query ) use ( &$selects, $wpdb ) {
				if ( 0 === strpos( ltrim( $query ), 'SELECT' ) && false !== strpos( $query, "{$wpdb->prefix}nx_entries" ) ) {
					$selects[] = $query;
				}
				return $query;
			}
		);
		$result = \NotificationX\FrontEnd\FrontEnd::get_instance()->get_notifications_data( array( 'active' => array( $popup, $bar ) ) );

		$this->assertArrayNotHasKey( $popup, $result['active'], 'A popup has no entries to show.' );
		$this->assertNotEmpty( $selects, 'Entries of other sources are still loaded.' );
		foreach ( $selects as $query ) {
			$this->assertStringNotContainsString( 'nx_id = ' . $popup, $query );
		}
		$this->assertStringContainsString( 'nx_id = ' . $bar, implode( "\n", $selects ) );
	}

	/* ---------------------------------------------------------------------
	 * Length caps
	 * ------------------------------------------------------------------ */

	public function test_long_fields_are_trimmed() {
		$nx_id = $this->popup();

		$response = $this->submit(
			$nx_id,
			array(
				'message' => str_repeat( 'é', 6000 ),
				'name'    => str_repeat( 'n', 300 ),
				'title'   => str_repeat( 't', 600 ),
				'theme'   => str_repeat( 'h', 150 ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$data = $this->latest_data( $nx_id );
		$this->assertSame( str_repeat( 'é', 5000 ), $data['message'] );
		$this->assertSame( 255, mb_strlen( $data['name'] ) );
		$this->assertSame( 500, mb_strlen( $data['title'] ) );
		$this->assertSame( 100, mb_strlen( $data['theme'] ) );
	}

	public function test_short_fields_are_unchanged() {
		$nx_id = $this->popup();

		$this->submit(
			$nx_id,
			array(
				'message' => 'Hello there',
				'name'    => 'Jane',
				'title'   => 'Join us',
				'email'   => 'jane@example.org',
				'theme'   => 'popup_notification_theme-four',
			)
		);

		$data = $this->latest_data( $nx_id );
		$this->assertSame( 'Hello there', $data['message'] );
		$this->assertSame( 'Jane', $data['name'] );
		$this->assertSame( 'Join us', $data['title'] );
		$this->assertSame( 'jane@example.org', $data['email'] );
		$this->assertSame( 'popup_notification_theme-four', $data['theme'] );
	}

	public function test_long_email_is_dropped_and_the_lead_kept() {
		$nx_id = $this->popup();
		$long  = str_repeat( 'a', 243 ) . '@example.org'; // 255 characters.
		$fits  = str_repeat( 'a', 242 ) . '@example.org'; // 254 characters.

		$response = $this->submit(
			$nx_id,
			array(
				'email'   => $long,
				'message' => 'Keep me',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$data = $this->latest_data( $nx_id );
		$this->assertArrayNotHasKey( 'email', $data );
		$this->assertSame( 'Keep me', $data['message'] );

		$this->submit( $nx_id, array( 'email' => $fits ) );
		$this->assertSame( $fits, $this->latest_data( $nx_id )['email'] );
	}

	public function test_lengths_are_filterable() {
		$nx_id = $this->popup();
		add_filter(
			'nx_popup_submit_max_lengths',
			function ( $lengths ) {
				$lengths['message'] = 10;
				return $lengths;
			}
		);

		$this->submit( $nx_id, array( 'message' => str_repeat( 'm', 40 ) ) );

		$this->assertSame( 10, mb_strlen( $this->latest_data( $nx_id )['message'] ) );
	}
}

/**
 * Object cache double for test_cache_counter_gets_its_expiry_back_after_an_expiry_race().
 */
if ( ! class_exists( 'NX_Test_Redis_Like_Cache' ) ) {
	class NX_Test_Redis_Like_Cache extends WP_Object_Cache {
		public $sets = array();

		public function add( $key, $data, $group = 'default', $expire = 0 ) {
			if ( 'nx_popup_submit' === $group && false === strpos( $key, '_start' ) ) {
				return false; // The counter still existed for add().
			}
			return parent::add( $key, $data, $group, $expire );
		}

		public function incr( $key, $offset = 1, $group = 'default' ) {
			if ( 'nx_popup_submit' === $group ) {
				return 1; // ...and had expired for incr(), which made a new one.
			}
			return parent::incr( $key, $offset, $group );
		}

		public function set( $key, $data, $group = 'default', $expire = 0 ) {
			if ( 'nx_popup_submit' === $group ) {
				$this->sets[] = array( $key, $data, (int) $expire );
			}
			return parent::set( $key, $data, $group, $expire );
		}
	}
}
