<?php
/**
 * The Upgrader's version markers settle when two plugin versions share one
 * database, as they do while an update is rolled out across several servers
 * (NotificationX Pro issue #80).
 *
 * Before, every version overwrote `nx_free_version` with its own number
 * whenever it differed, so two versions kept overwriting each other and ran
 * their upgrade steps (and cleared the builder cache) on almost every request.
 *
 * @package NotificationX
 */

use NotificationX\Core\Database;
use NotificationX\Core\Upgrader;
use NotificationX\NotificationX;

/**
 * @group upgrader
 */
class Test_Version_Markers extends WP_UnitTestCase {

	/** @var string[] Statements that wrote one of the markers, as recorded by record_query(). */
	private $writes = array();

	/** @var int CREATE TABLE statements handed to dbDelta(). */
	private $schema_runs = 0;

	public function set_up() {
		parent::set_up();
		// The schema is current unless a test says otherwise, and nothing here may alter a table.
		$this->set_marker( 'nx_db_version', Database::$version );
		add_filter( 'dbdelta_queries', array( $this, 'skip_schema' ) );
		add_filter( 'query', array( $this, 'record_query' ) );
		$this->writes      = array();
		$this->schema_runs = 0;
	}

	public function tear_down() {
		remove_filter( 'dbdelta_queries', array( $this, 'skip_schema' ) );
		remove_filter( 'query', array( $this, 'record_query' ) );
		delete_transient( 'nx_builder_fields' );
		parent::tear_down();
	}

	public function skip_schema( $queries ) {
		$this->schema_runs += count( $queries );
		return array();
	}

	public function record_query( $query ) {
		if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE)\b/i', $query ) && preg_match( '/nx_free_version|nx_free_installed_version|nx_db_version/', $query ) ) {
			$this->writes[] = $query;
		}
		return $query;
	}

	/** Store a marker the way the Upgrader reads it: straight from the table, past the options cache. */
	private function set_marker( $name, $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
		if ( null !== $value ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => $name,
					'option_value' => $value,
					'autoload'     => 'no',
				)
			);
		}
	}

	private function marker( $name ) {
		return Database::get_instance()->get_option( $name, null );
	}

	/** A request: the Upgrader constructor runs once per page load. */
	private function request() {
		$this->writes = array();
		$reflection   = new ReflectionClass( Upgrader::class );
		$upgrader     = $reflection->newInstanceWithoutConstructor();
		$reflection->getConstructor()->invoke( $upgrader );
		return $upgrader;
	}

	public function test_markers_have_the_expected_names() {
		$this->assertSame( 'nx_free_installed_version', Upgrader::VERSION_OPTION );
		$this->assertSame( 'nx_free_version', Upgrader::LEGACY_VERSION_OPTION );
	}

	public function test_first_run_stores_the_version_in_both_markers() {
		$this->set_marker( Upgrader::VERSION_OPTION, null );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, null );

		$this->request();

		$this->assertSame( NOTIFICATIONX_VERSION, $this->marker( Upgrader::VERSION_OPTION ) );
		$this->assertSame( NOTIFICATIONX_VERSION, $this->marker( Upgrader::LEGACY_VERSION_OPTION ) );
	}

	public function test_update_from_a_version_with_only_the_legacy_marker() {
		$this->set_marker( Upgrader::VERSION_OPTION, null );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, '3.0.0' );

		$this->request();

		$this->assertSame( NOTIFICATIONX_VERSION, $this->marker( Upgrader::VERSION_OPTION ) );
		$this->assertSame( '3.0.0', $this->marker( Upgrader::LEGACY_VERSION_OPTION ), 'The marker of older versions was overwritten.' );
	}

	public function test_legacy_marker_seeds_the_upgrade_steps() {
		$this->set_marker( Upgrader::VERSION_OPTION, null );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, '3.0.0' );
		delete_option( NotificationX::FIRST_ACTIVATION_OPTION );

		$this->request();

		// Only a site that already ran NotificationX gets the first-activation flag seeded.
		$this->assertNotEmpty( get_option( NotificationX::FIRST_ACTIVATION_OPTION ) );
	}

	public function test_older_stored_version_is_raised() {
		$this->set_marker( Upgrader::VERSION_OPTION, '3.0.0' );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, '3.0.0' );

		$this->request();

		$this->assertSame( NOTIFICATIONX_VERSION, $this->marker( Upgrader::VERSION_OPTION ) );
		$this->assertSame( '3.0.0', $this->marker( Upgrader::LEGACY_VERSION_OPTION ) );
	}

	public function test_same_version_writes_nothing() {
		$this->set_marker( Upgrader::VERSION_OPTION, NOTIFICATIONX_VERSION );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, NOTIFICATIONX_VERSION );

		$this->request();

		$this->assertSame( array(), $this->writes );
	}

	/** A server that has the next version already ran: this one must not set the marker back. */
	public function test_newer_stored_version_is_left_alone() {
		$this->set_marker( Upgrader::VERSION_OPTION, '99.0.0' );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, '99.0.0' );

		$this->request();

		$this->assertSame( '99.0.0', $this->marker( Upgrader::VERSION_OPTION ) );
		$this->assertSame( '99.0.0', $this->marker( Upgrader::LEGACY_VERSION_OPTION ) );
		$this->assertSame( array(), $this->writes );
	}

	/**
	 * The rolling update of issue #80: servers on a version that still
	 * overwrites the legacy marker alternate with servers on this version.
	 */
	public function test_alternating_with_an_older_version_settles() {
		$this->set_marker( Upgrader::VERSION_OPTION, null );
		$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, '3.3.5' );
		$this->request(); // The first request on the updated server.

		$nx      = NotificationX::get_instance();
		$nx->get_tab();
		$key     = $nx->builder_fields_key();
		$clears  = (int) get_option( NotificationX::BUILDER_CACHE_GENERATION, 0 );
		$written = array();
		for ( $i = 0; $i < 5; $i++ ) {
			// What a request on a server with the older version does to the marker.
			$this->set_marker( Upgrader::LEGACY_VERSION_OPTION, '3.3.5' );
			$this->request();
			$written = array_merge( $written, $this->writes );
		}

		$this->assertSame( array(), $written, 'This version answered the older version by writing a marker.' );
		$this->assertSame( NOTIFICATIONX_VERSION, $this->marker( Upgrader::VERSION_OPTION ) );
		$this->assertSame( '3.3.5', $this->marker( Upgrader::LEGACY_VERSION_OPTION ) );
		$this->assertSame( $clears, (int) get_option( NotificationX::BUILDER_CACHE_GENERATION, 0 ), 'The builder cache was cleared.' );
		$this->assertIsArray( get_transient( $key ), 'The cached builder fields were deleted.' );
	}

	public function test_update_does_not_clear_the_builder_cache() {
		$nx = NotificationX::get_instance();
		$nx->get_tab();
		$key    = $nx->builder_fields_key();
		$clears = (int) get_option( NotificationX::BUILDER_CACHE_GENERATION, 0 );
		$this->set_marker( Upgrader::VERSION_OPTION, '3.0.0' );

		$this->request();

		// The cache key holds the plugin version, so an update reads another key by itself.
		$this->assertSame( $clears, (int) get_option( NotificationX::BUILDER_CACHE_GENERATION, 0 ) );
		$this->assertIsArray( get_transient( $key ) );
	}

	public function test_current_schema_version_runs_no_schema_check() {
		$this->set_marker( Upgrader::VERSION_OPTION, NOTIFICATIONX_VERSION );

		$this->request();

		$this->assertSame( 0, $this->schema_runs );
	}

	public function test_newer_schema_version_runs_no_schema_check() {
		$this->set_marker( Upgrader::VERSION_OPTION, NOTIFICATIONX_VERSION );
		$this->set_marker( 'nx_db_version', '99.0' );

		$this->request();

		$this->assertSame( 0, $this->schema_runs );
		$this->assertSame( '99.0', $this->marker( 'nx_db_version' ) );
	}

	public function test_older_schema_version_runs_the_schema_check_once() {
		$this->set_marker( Upgrader::VERSION_OPTION, NOTIFICATIONX_VERSION );
		$this->set_marker( 'nx_db_version', '1.0' );

		$this->request();
		$this->assertSame( 3, $this->schema_runs, 'One CREATE TABLE per table.' );
		$this->assertSame( Database::$version, $this->marker( 'nx_db_version' ) );

		$this->schema_runs = 0;
		$this->request();
		$this->assertSame( 0, $this->schema_runs );
	}
}
