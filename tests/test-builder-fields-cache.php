<?php
/**
 * The builder's cached fields are kept per plugin version and environment
 * (NotificationX Pro version, Elementor, Essential Blocks), so field defaults
 * such as is_elementor are never stale, and a different version or environment
 * never deletes what another one cached (NotificationX Pro issue #80).
 *
 * @package NotificationX
 */

use NotificationX\Core\Upgrader;
use NotificationX\NotificationX;

class Test_Builder_Fields_Cache extends WP_UnitTestCase {

	private $stale = array( 'stale' => true );

	/** @var NotificationX */
	private $nx;

	/** @var array The site's active plugins before the test. */
	private $active;

	public function set_up() {
		parent::set_up();
		$this->nx     = NotificationX::get_instance();
		$this->active = get_option( 'active_plugins', array() );
		delete_transient( 'nx_builder_fields' );
	}

	public function tear_down() {
		update_option( 'active_plugins', $this->active );
		delete_transient( 'nx_builder_fields' );
		parent::tear_down();
	}

	/** Put a marker where the builder fields of the current state are cached. */
	private function prime() {
		set_transient( $this->nx->builder_fields_key(), $this->stale, DAY_IN_SECONDS );
		return $this->nx->builder_fields_key();
	}

	/** Change the environment the fields are built from, as another server or version would see it. */
	private function switch_environment() {
		update_option( 'active_plugins', array_merge( (array) $this->active, array( 'essential-blocks/essential-blocks.php' ) ) );
	}

	private function restore_environment() {
		update_option( 'active_plugins', $this->active );
	}

	public function test_unchanged_state_keeps_the_cache() {
		$this->prime();
		$this->assertSame( $this->stale, $this->nx->get_tab() );
	}

	public function test_keys_share_one_suffix_and_keep_the_base_names() {
		$fields = $this->nx->builder_fields_key();
		$names  = $this->nx->field_names_key();

		$this->assertMatchesRegularExpression( '/^nx_builder_fields_[0-9a-f]{12}$/', $fields );
		$this->assertMatchesRegularExpression( '/^nx_builder_field_names_[0-9a-f]{12}$/', $names );
		$this->assertSame( substr( $fields, -12 ), substr( $names, -12 ) );
		$this->assertSame( $fields, $this->nx->builder_fields_key(), 'The key changed between two reads of one state.' );
	}

	public function test_changed_environment_reads_its_own_copy() {
		$key = $this->prime();
		$this->switch_environment();

		$this->assertNotSame( $key, $this->nx->builder_fields_key() );
		$tabs = $this->nx->get_tab();
		$this->assertNotSame( $this->stale, $tabs );
		$this->assertArrayHasKey( 'tabs', $tabs );
	}

	/**
	 * The point of issue #80: two states that alternate (two servers, during a
	 * rolling update) must not delete each other's copy.
	 */
	public function test_changed_environment_does_not_delete_the_other_copy() {
		$key = $this->prime();

		$this->switch_environment();
		$other = $this->nx->builder_fields_key();
		$this->nx->get_tab();
		$this->restore_environment();

		$this->assertSame( $key, $this->nx->builder_fields_key() );
		$this->assertSame( $this->stale, get_transient( $key ), 'Reading in another environment deleted this copy.' );
		$this->assertSame( $this->stale, $this->nx->get_tab() );
		$kept = get_transient( $other );
		$this->assertIsArray( $kept, 'Coming back deleted the other copy.' );
		$this->assertArrayHasKey( 'tabs', $kept );
	}

	public function test_alternating_environments_build_each_copy_once() {
		$builds = 0;
		$count  = function ( $value ) use ( &$builds ) {
			$builds++;
			return $value;
		};
		// GlobalFields::tabs() applies this filter once per build.
		add_filter( 'nx_is_pro_sources', $count );
		try {
			for ( $i = 0; $i < 4; $i++ ) {
				$this->restore_environment();
				$this->nx->get_tab();
				$this->switch_environment();
				$this->nx->get_tab();
			}
		} finally {
			remove_filter( 'nx_is_pro_sources', $count );
		}

		$this->assertSame( 2, $builds, 'Alternating states rebuilt the builder fields.' );
	}

	/** A value cached by a version that used the bare name is neither read nor deleted. */
	public function test_copy_of_an_older_version_is_left_alone() {
		$forget_legacy = remove_action( 'delete_transient_nx_builder_fields', array( $this->nx, 'clear_builder_cache' ) );
		set_transient( 'nx_builder_fields', $this->stale, DAY_IN_SECONDS );
		set_transient( 'nx_builder_fields_pro', 'none', DAY_IN_SECONDS );
		if ( $forget_legacy ) {
			add_action( 'delete_transient_nx_builder_fields', array( $this->nx, 'clear_builder_cache' ) );
		}

		$tabs = $this->nx->get_tab();

		$this->assertNotSame( $this->stale, $tabs );
		$this->assertArrayHasKey( 'tabs', $tabs );
		$this->assertSame( $this->stale, get_transient( 'nx_builder_fields' ) );
		$this->assertSame( 'none', get_transient( 'nx_builder_fields_pro' ), 'The marker of older versions was rewritten.' );
		delete_transient( 'nx_builder_fields_pro' );
	}

	public function test_deleting_the_bare_name_clears_the_cache() {
		$key        = $this->prime();
		$generation = (int) get_option( NotificationX::BUILDER_CACHE_GENERATION, 0 );

		delete_transient( 'nx_builder_fields' );

		$this->assertFalse( get_transient( $key ) );
		$this->assertSame( $generation + 1, (int) get_option( NotificationX::BUILDER_CACHE_GENERATION, 0 ) );
		$this->assertNotSame( $key, $this->nx->builder_fields_key() );
		$this->assertArrayHasKey( 'tabs', $this->nx->get_tab() );
	}

	public function test_clear_builder_cache_and_the_upgrader_helper_clear_it() {
		$key = $this->prime();
		$this->nx->clear_builder_cache();
		$this->assertFalse( get_transient( $key ) );

		$key = $this->prime();
		Upgrader::get_instance()->clear_transient();
		$this->assertFalse( get_transient( $key ) );
		$this->assertNotSame( $this->stale, $this->nx->get_tab() );
	}

	/**
	 * A clear must also reach the copy of another environment: otherwise a
	 * site that goes back to that environment within a day gets fields built
	 * before the settings changed.
	 */
	public function test_clearing_reaches_the_copy_of_another_environment() {
		$key = $this->prime();

		$this->switch_environment();
		$this->nx->get_tab();
		delete_transient( 'nx_builder_fields' );
		$this->restore_environment();

		$this->assertNotSame( $key, $this->nx->builder_fields_key() );
		$tabs = $this->nx->get_tab();
		$this->assertNotSame( $this->stale, $tabs );
		$this->assertArrayHasKey( 'tabs', $tabs );
	}
}
