<?php
/**
 * Entries::count() and the Cache Limit (issue #144).
 *
 * count() is read by Limiter::remove() before every write. It must return the
 * current number of rows for the value and column it is asked about, also
 * when it is called for several notifications, or again after a write, in
 * the same request.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Admin\Settings;
use NotificationX\Core\Limiter;

class Test_Entries_Count extends WP_UnitTestCase {

	protected $cache_limit;

	public function setUp(): void {
		parent::setUp();
		// The Entries singleton outlives a test; start every test without a stored count.
		$prop = new ReflectionProperty( Entries::class, 'count' );
		$prop->setAccessible( true );
		$prop->setValue( Entries::get_instance(), array() );
		$this->cache_limit = Settings::get_instance()->get( 'settings.cache_limit', 100 );
	}

	public function tearDown(): void {
		Settings::get_instance()->set( 'settings.cache_limit', $this->cache_limit );
		parent::tearDown();
	}

	/**
	 * Inserts $n rows for a notification through Entries.
	 */
	protected function add_rows( $nx_id, $n, $source = 'wp_comments' ) {
		$rows = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$rows[] = array(
				'nx_id'     => $nx_id,
				'source'    => $source,
				'entry_key' => "{$source}_{$nx_id}_" . wp_rand(),
				'data'      => array(
					'name'      => 'Ann',
					'title'     => 'Hello',
					'timestamp' => time() - $i,
				),
			);
		}
		Entries::get_instance()->insert_entries( $rows );
	}

	protected function rows( $nx_id ) {
		return count( Entries::get_instance()->get_entries( array( 'nx_id' => $nx_id ) ) );
	}

	public function test_counts_two_notifications_in_one_request() {
		$this->add_rows( 1441, 3 );
		$this->add_rows( 1442, 6 );

		$this->assertEquals( 3, Entries::get_instance()->count( 1441, 'nx_id' ) );
		$this->assertEquals( 6, Entries::get_instance()->count( 1442, 'nx_id' ) );
	}

	public function test_counts_by_source_then_by_notification() {
		$this->add_rows( 1443, 2, 'wp_comments' );
		$this->add_rows( 1444, 4, 'woo_reviews' );

		$this->assertEquals( 2, Entries::get_instance()->count( 'wp_comments' ) );
		$this->assertEquals( 4, Entries::get_instance()->count( 1444, 'nx_id' ) );
	}

	public function test_count_is_current_after_a_write() {
		$this->add_rows( 1445, 3 );
		$this->assertEquals( 3, Entries::get_instance()->count( 1445, 'nx_id' ) );

		$this->add_rows( 1445, 2 );
		$this->assertEquals( 5, Entries::get_instance()->count( 1445, 'nx_id' ) );
	}

	public function test_cache_limit_applies_to_every_notification_in_one_request() {
		Settings::get_instance()->set( 'settings.cache_limit', 5 );
		$this->add_rows( 1446, 5 );
		$this->add_rows( 1447, 5 );

		foreach ( array( 1446, 1447 ) as $nx_id ) {
			Limiter::get_instance()->remove( $nx_id, 1 );
			$this->add_rows( $nx_id, 1 );
		}

		$this->assertSame( 5, $this->rows( 1446 ) );
		$this->assertSame( 5, $this->rows( 1447 ) );
	}

	public function test_each_call_runs_one_query() {
		global $wpdb;
		$this->add_rows( 1448, 2 );

		for ( $i = 0; $i < 2; $i++ ) {
			$before = $wpdb->num_queries;
			$this->assertEquals( 2, Entries::get_instance()->count( 1448, 'nx_id' ) );
			$this->assertSame( 1, $wpdb->num_queries - $before );
		}
	}

	public function test_return_shape_is_unchanged() {
		$this->assertIsArray( Entries::get_instance()->count( '', 'nx_id' ) );
		$this->assertSame( 0, Entries::get_instance()->count( 1449, 'nx_id' ) );
	}
}
