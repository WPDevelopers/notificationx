<?php
/**
 * The field list that normalize_post() needs on every notification read is
 * cached apart from the large builder fields and loaded once per request, so a
 * store that cannot keep the large value does not rebuild it per notification.
 *
 * @package NotificationX
 */

use NotificationX\NotificationX;

class Test_Builder_Field_Names_Cache extends WP_UnitTestCase {

	/** @var NotificationX */
	private $nx;

	/** @var int Times the builder fields were built. */
	private $builds = 0;

	/** @var int Times the large builder fields value was read. */
	private $large_reads = 0;

	/** @var array Transient filters added by a test, as array( hook, callback, priority ). */
	private $filters = array();

	/** @var array The site's active plugins before the test. */
	private $active;

	public function set_up() {
		parent::set_up();
		$this->nx     = NotificationX::get_instance();
		$this->active = get_option( 'active_plugins', array() );
		// Clears the cache; the values are stored under builder_fields_key().
		delete_transient( 'nx_builder_fields' );
		$this->builds      = 0;
		$this->large_reads = 0;
		// GlobalFields::tabs() applies this filter once per build.
		add_filter( 'nx_is_pro_sources', array( $this, 'count_build' ) );
		$this->filter_transient( $this->nx->builder_fields_key(), array( $this, 'count_large_read' ), 10 );
	}

	public function tear_down() {
		remove_filter( 'nx_is_pro_sources', array( $this, 'count_build' ) );
		foreach ( $this->filters as $filter ) {
			remove_filter( $filter[0], $filter[1], $filter[2] );
		}
		$this->filters = array();
		update_option( 'active_plugins', $this->active );
		delete_transient( 'nx_builder_fields' );
		parent::tear_down();
	}

	/** Filter what get_transient() returns for a cache key, until the test ends. */
	private function filter_transient( $key, $callback, $priority ) {
		add_filter( 'transient_' . $key, $callback, $priority );
		$this->filters[] = array( 'transient_' . $key, $callback, $priority );
	}

	/** As with an object cache that rejects values over its item size limit. */
	private function lose_builder_fields() {
		$this->filter_transient( $this->nx->builder_fields_key(), '__return_false', 99 );
	}

	private function lose_field_names() {
		$this->filter_transient( $this->nx->field_names_key(), '__return_false', 99 );
	}

	public function count_build( $value ) {
		$this->builds++;
		return $value;
	}

	public function count_large_read( $value ) {
		$this->large_reads++;
		return $value;
	}

	/** A new request has no field list in memory. */
	private function new_request() {
		$memo = new ReflectionProperty( NotificationX::class, 'field_names' );
		$memo->setAccessible( true );
		$memo->setValue( $this->nx, array() );
		$this->builds      = 0;
		$this->large_reads = 0;
	}

	public function test_field_list_matches_the_builder_fields() {
		$tabs     = $this->nx->get_tab();
		$expected = $this->nx->_get_field_names( $tabs['tabs'] );

		$this->assertNotEmpty( $expected );
		$this->assertSame( $expected, $this->nx->get_field_names() );
		$this->assertSame( $expected, get_transient( $this->nx->field_names_key() ) );
	}

	public function test_a_request_does_not_read_the_large_value() {
		$expected = $this->nx->get_field_names();
		$this->new_request();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->nx->normalize_post( array( 'source' => 'press_bar' ) );
		}

		$this->assertSame( $expected, $this->nx->get_field_names() );
		$this->assertSame( 0, $this->large_reads, 'The large builder fields value was read on a warm request.' );
		$this->assertSame( 0, $this->builds );
	}

	public function test_large_value_not_kept_costs_no_rebuild() {
		$expected = $this->nx->get_field_names();
		$this->lose_builder_fields();
		$this->new_request();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->nx->normalize_post( array( 'source' => 'press_bar' ) );
		}

		$this->assertSame( 0, $this->builds );
		$this->assertSame( $expected, $this->nx->get_field_names() );
	}

	public function test_nothing_kept_rebuilds_once_per_request() {
		$expected = $this->nx->get_field_names();
		$this->lose_builder_fields();
		$this->lose_field_names();
		$this->new_request();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->nx->normalize_post( array( 'source' => 'press_bar' ) );
		}

		$this->assertSame( 1, $this->builds, 'The builder fields were rebuilt for every notification.' );
		// Keys only: some defaults hold the build time, so a rebuild changes them.
		$this->assertSame( array_keys( $expected ), array_keys( $this->nx->get_field_names() ) );
	}

	public function test_clearing_the_builder_fields_clears_the_field_list() {
		$this->nx->get_field_names();
		$key = $this->nx->field_names_key();
		$this->assertIsArray( get_transient( $key ) );

		delete_transient( 'nx_builder_fields' );

		$this->assertFalse( get_transient( $key ) );
		$this->assertNotSame( $key, $this->nx->field_names_key() );
		$this->builds = 0;
		$this->assertNotEmpty( $this->nx->get_field_names() );
		$this->assertSame( 1, $this->builds, 'The field list was served from memory after the cache was cleared.' );
	}

	/**
	 * Another environment (the NotificationX Pro version, Elementor, Essential
	 * Blocks) has its own field list, and the list kept in memory for the
	 * request is not served for it.
	 */
	public function test_changed_environment_builds_its_own_field_list() {
		$this->nx->get_field_names();
		$key = $this->nx->field_names_key();
		update_option( 'active_plugins', array_merge( (array) $this->active, array( 'essential-blocks/essential-blocks.php' ) ) );
		$this->builds = 0;

		$this->assertNotSame( $key, $this->nx->field_names_key() );
		$this->assertNotEmpty( $this->nx->get_field_names() );
		$this->assertSame( 1, $this->builds );
		$this->assertIsArray( get_transient( $key ), 'The field list of the first environment was deleted.' );
	}

	/** Two states that alternate, as two servers do during a rolling update, build once each. */
	public function test_alternating_environments_do_not_rebuild() {
		$other = array_merge( (array) $this->active, array( 'essential-blocks/essential-blocks.php' ) );
		$this->nx->get_field_names();
		update_option( 'active_plugins', $other );
		$this->nx->get_field_names();
		$this->builds = 0;

		for ( $i = 0; $i < 4; $i++ ) {
			update_option( 'active_plugins', $this->active );
			$this->new_request();
			$this->nx->normalize_post( array( 'source' => 'press_bar' ) );
			update_option( 'active_plugins', $other );
			$this->new_request();
			$this->nx->normalize_post( array( 'source' => 'press_bar' ) );
		}

		$this->assertSame( 0, $this->builds );
	}

	public function test_evicted_field_list_is_derived_from_the_kept_builder_fields() {
		$tabs = $this->nx->get_tab();
		// A store that dropped the small value and kept the large one.
		delete_transient( $this->nx->field_names_key() );
		$this->new_request();

		$this->assertSame( $this->nx->_get_field_names( $tabs['tabs'] ), $this->nx->get_field_names() );
		$this->assertSame( 0, $this->builds );
		$this->assertLessThanOrEqual(
			(int) get_option( '_transient_timeout_' . $this->nx->builder_fields_key() ),
			(int) get_option( '_transient_timeout_' . $this->nx->field_names_key() ),
			'The field list outlives the builder fields it was derived from.'
		);
	}

	public function test_saving_settings_clears_the_field_list() {
		$this->nx->get_field_names();
		$key = $this->nx->field_names_key();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		if ( ! current_user_can( 'edit_notificationx_settings' ) ) {
			get_role( 'administrator' )->add_cap( 'edit_notificationx_settings' );
			wp_set_current_user( 0 );
			wp_set_current_user( $admin );
		}

		\NotificationX\Admin\Settings::get_instance()->save_settings( array() );

		$this->assertFalse( get_transient( $key ) );
	}

	/** Each site of a network has its own modules, so its own field list. */
	public function test_field_list_in_memory_is_per_site() {
		$expected = $this->nx->get_field_names();
		$memo     = new ReflectionProperty( NotificationX::class, 'field_names' );
		$memo->setAccessible( true );
		$memo->setValue( $this->nx, array( get_current_blog_id() + 1 => array( 'other_site_field' => array() ) ) );

		$this->assertSame( $expected, $this->nx->get_field_names() );
	}

	/** @group ms-required */
	public function test_switching_site_does_not_reuse_the_field_list() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a network.' );
		}
		$expected = $this->nx->get_field_names();
		$other    = self::factory()->blog->create();

		switch_to_blog( $other );
		set_transient(
			$this->nx->builder_fields_key(),
			array(
				'tabs' => array(
					array(
						'type' => 'text',
						'name' => 'other_site_field',
					),
				),
			),
			DAY_IN_SECONDS
		);
		$on_other = array_keys( $this->nx->get_field_names() );
		restore_current_blog();

		$this->assertSame( array( 'other_site_field' ), $on_other );
		$this->assertSame( $expected, $this->nx->get_field_names() );
	}

	public function test_explicit_fields_are_not_cached() {
		$names = $this->nx->get_field_names(
			array(
				'tabs' => array(
					array(
						'type' => 'text',
						'name' => 'settings_field',
					),
				),
			)
		);

		$this->assertSame( array( 'settings_field' ), array_keys( $names ) );
		$this->assertArrayNotHasKey( 'settings_field', $this->nx->get_field_names() );
	}
}
