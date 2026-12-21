<?php
/**
 * Builder Preview "My data": the preview shows the saved notification's own
 * latest entries, prepared as for visitors, and falls back to the sample.
 *
 * @package Notificationx
 */

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Core\Helper;
use NotificationX\FrontEnd\FrontEnd;
use NotificationX\FrontEnd\Preview;

class Test_Preview_My_Data extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tearDown(): void {
		$_POST = array();
		remove_all_filters( 'nx_preview_trusted_settings' );
		remove_all_filters( 'nx_is_preview' );
		remove_all_filters( 'nx_entry_show_on_frontend_wp_comments' );
		// A "My data" preview switches view counting off for the request.
		unset( $GLOBALS['wp_actions']['nx_ignore_analytics'] );
		parent::tearDown();
	}

	/**
	 * Builder values of a comments notification.
	 */
	protected function settings( $extra = array() ) {
		return array_merge(
			array(
				'type'                  => 'comments',
				'source'                => 'wp_comments',
				'themes'                => 'comments_theme-one',
				'position'              => 'bottom_left',
				'display_from'          => 30,
				'display_last'          => 20,
				'link_type'             => 'none',
				// The builder always sends these.
				'show_notification_image' => 'gravatar',
				'show_default_image'      => false,
				'notification-template' => array(
					'first_param'  => 'tag_name',
					'second_param' => 'commented on',
					'third_param'  => 'tag_post_title',
					'fourth_param' => 'tag_time',
				),
			),
			$extra
		);
	}

	/**
	 * A saved notification (no save hooks, so no entries are imported).
	 */
	protected function notification( $data = array() ) {
		$data = $this->settings( $data );
		$now  = Helper::mysql_time();
		$id   = Database::get_instance()->insert_post(
			Database::$table_posts,
			array(
				'title'        => 'My data test',
				'type'         => $data['type'],
				'source'       => $data['source'],
				'theme'        => $data['themes'],
				'is_inline'    => '',
				'global_queue' => false,
				'enabled'      => true,
				'data'         => $data,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		$this->assertGreaterThan( 0, $id );
		return (int) $id;
	}

	protected function entry( $nx_id, $name, $hours_ago, $source = 'wp_comments' ) {
		Entries::get_instance()->insert_entry(
			array(
				'nx_id'     => $nx_id,
				'source'    => $source,
				'entry_key' => 'k' . wp_rand(),
				'data'      => array(
					'name'       => $name,
					'email'      => strtolower( $name ) . '@example.org',
					'ip'         => '203.0.113.7',
					'post_title' => 'Hello world',
					'timestamp'  => time() - $hours_ago * HOUR_IN_SECONDS,
					'link'       => '',
				),
			)
		);
	}

	/**
	 * Post a builder preview and return what the page would embed.
	 */
	protected function preview( $values, $real = true, $authorised = true ) {
		$_POST = array(
			'nx-preview'       => base64_encode( wp_json_encode( $values ) ),
			'nx-preview-nonce' => $authorised ? wp_create_nonce( Preview::NONCE_ACTION ) : 'nope',
		);
		if ( $real ) {
			$_POST[ Preview::DATA_FIELD ] = 'real';
		}
		return Preview::get_instance()->enqueue_scripts( false );
	}

	protected function entries( $result ) {
		$this->assertIsArray( $result );
		$group = reset( $result['active'] );
		return $group['entries'];
	}

	protected function names( $result ) {
		return array_map(
			function ( $entry ) {
				return $entry['name'] ?? null;
			},
			$this->entries( $result )
		);
	}

	public function test_a_real_entry_shows_up() {
		$id = $this->notification();
		$this->entry( $id, 'Rahim', 2 );

		$result = $this->preview( $this->settings( array( 'nx_id' => $id ) ) );

		$this->assertSame( array( 'Rahim' ), $this->names( $result ) );
		$this->assertSame( array( 'mode' => 'real', 'fallback' => false ), $result['nxPreviewData'] );
	}

	public function test_the_latest_three_newest_first_with_the_preview_id() {
		$id = $this->notification();
		$this->entry( $id, 'Oldest', 40 );
		$this->entry( $id, 'Third', 30 );
		$this->entry( $id, 'Second', 20 );
		$this->entry( $id, 'Newest', 10 );

		$result  = $this->preview( $this->settings( array( 'nx_id' => $id ) ) );
		$entries = $this->entries( $result );
		$group   = reset( $result['active'] );

		$this->assertSame( array( 'Newest', 'Second', 'Third' ), $this->names( $result ) );
		foreach ( $entries as $entry ) {
			// The preview's own random id: nothing is counted or remembered for the real one.
			$this->assertSame( $group['post']['nx_id'], $entry['nx_id'] );
			$this->assertNotSame( $id, $entry['nx_id'] );
		}
	}

	public function test_another_notifications_entries_never_appear() {
		$id    = $this->notification();
		$other = $this->notification();
		$this->entry( $other, 'Stranger', 1 );
		$this->entry( $id, 'Mine', 5 );

		$this->assertSame( array( 'Mine' ), $this->names( $this->preview( $this->settings( array( 'nx_id' => $id ) ) ) ) );
	}

	public function test_a_new_notification_shows_the_sample_and_the_note() {
		$id     = $this->notification();
		$result = $this->preview( $this->settings( array( 'nx_id' => $id ) ) );

		$this->assertCount( 1, $this->entries( $result ) );
		$this->assertSame( 'John Doe', $this->entries( $result )[0]['name'] );
		$this->assertSame( array( 'mode' => 'real', 'fallback' => true ), $result['nxPreviewData'] );
	}

	public function test_an_unsaved_notification_shows_the_sample_and_the_note() {
		$result = $this->preview( $this->settings() );
		$this->assertSame( 'John Doe', $this->entries( $result )[0]['name'] );
		$this->assertTrue( $result['nxPreviewData']['fallback'] );
	}

	public function test_another_source_in_the_unsaved_form_shows_the_sample() {
		$id = $this->notification();
		$this->entry( $id, 'Mine', 5 );
		$result = $this->preview(
			$this->settings(
				array(
					'nx_id'  => $id,
					'type'   => 'reviews',
					'source' => 'wp_reviews',
					'themes' => 'total-rated',
				)
			)
		);
		$this->assertNotContains( 'Mine', $this->names( $result ) );
		$this->assertTrue( $result['nxPreviewData']['fallback'] );
	}

	public function test_entries_hidden_on_the_site_are_hidden_in_the_preview() {
		$id = $this->notification();
		$this->entry( $id, 'TooOld', 24 * 40 );
		$this->entry( $id, 'Hidden', 2 );
		add_filter(
			'nx_entry_show_on_frontend_wp_comments',
			function ( $skip, $entry ) {
				return 'Hidden' === ( $entry['name'] ?? '' ) ? true : $skip;
			},
			10,
			2
		);

		$result = $this->preview( $this->settings( array( 'nx_id' => $id ) ) );
		$this->assertSame( 'John Doe', $this->entries( $result )[0]['name'] );
		$this->assertTrue( $result['nxPreviewData']['fallback'] );
	}

	public function test_fields_the_template_does_not_show_are_not_embedded() {
		$id = $this->notification();
		$this->entry( $id, 'Rahim', 2 );

		$json = wp_json_encode( $this->preview( $this->settings( array( 'nx_id' => $id ) ) ) );
		$this->assertStringContainsString( 'Rahim', $json );
		$this->assertStringNotContainsString( 'rahim@example.org', $json );
		$this->assertStringNotContainsString( '203.0.113.7', $json );
	}

	public function test_sample_is_the_default() {
		$id = $this->notification();
		$this->entry( $id, 'Rahim', 2 );

		$result = $this->preview( $this->settings( array( 'nx_id' => $id ) ), false );
		$this->assertSame( 'John Doe', $this->entries( $result )[0]['name'] );
		$this->assertSame( array( 'mode' => 'sample', 'fallback' => false ), $result['nxPreviewData'] );
	}

	public function test_without_an_authorised_post_the_flag_is_ignored() {
		$id = $this->notification();
		$this->entry( $id, 'Rahim', 2 );
		$values = $this->settings( array( 'nx_id' => $id ) );

		// Pro's share links: settings from the server, preview switched on, no authorised POST.
		add_filter( 'nx_is_preview', '__return_true' );
		add_filter(
			'nx_preview_trusted_settings',
			function () use ( $values ) {
				return $values;
			}
		);
		$result = $this->preview( $values, true, false );

		$this->assertSame( 'John Doe', $this->entries( $result )[0]['name'] );
		$this->assertSame( array( 'mode' => 'sample', 'fallback' => false ), $result['nxPreviewData'] );
		$this->assertStringNotContainsString( 'Rahim', wp_json_encode( $result ) );
	}

	public function test_types_without_stored_entries_always_show_the_sample() {
		$id = $this->notification();
		$this->entry( $id, 'Rahim', 2 );
		foreach ( array( 'popup' => 'popup_notification', 'gdpr' => 'gdpr_notification' ) as $type => $source ) {
			$values = $this->settings(
				array(
					'nx_id'  => $id,
					'type'   => $type,
					'source' => $source,
				)
			);
			$this->assertFalse( Preview::supports_real_data( $values ), $type );
			$result = $this->preview( $values );
			$this->assertSame( 'sample', $result['nxPreviewData']['mode'], $type );
			$this->assertStringNotContainsString( 'Rahim', wp_json_encode( $result ), $type );
		}
	}

	public function test_inline_custom_and_page_analytics_sources_keep_the_sample() {
		$cases = array(
			array( 'woocommerce_sales', 'woocommerce_sales_inline' ),
			array( 'conversions', 'woo_inline' ),
			array( 'conversions', 'custom_notification_conversions' ),
			array( 'conversions', 'custom_notification' ),
			array( 'page_analytics', 'google' ),
		);
		foreach ( $cases as $case ) {
			$this->assertFalse( Preview::supports_real_data( array( 'type' => $case[0], 'source' => $case[1] ) ), implode( '/', $case ) );
		}
		$this->assertTrue( Preview::supports_real_data( array( 'type' => 'conversions', 'source' => 'woocommerce' ) ) );
		$this->assertTrue( Preview::supports_real_data( array( 'type' => 'comments', 'source' => 'wp_comments' ) ) );
		$this->assertFalse( Preview::supports_real_data( array( 'type' => 'comments' ) ) );
	}

	public function test_a_bar_preview_builds_no_entries() {
		$calls = 0;
		$count = function ( $entry ) use ( &$calls ) {
			$calls++;
			return $entry;
		};
		add_filter( 'nx_preview_entry_press_bar', $count );
		$result = $this->preview(
			array(
				'type'   => 'notification_bar',
				'source' => 'press_bar',
				'themes' => 'press_bar_theme-one',
				'nx_id'  => 3,
			)
		);
		remove_filter( 'nx_preview_entry_press_bar', $count );
		$this->assertSame( 0, $calls );
		$this->assertNotEmpty( $result['pressbar'] );
		$this->assertSame( array( 'mode' => 'sample', 'fallback' => false ), $result['nxPreviewData'] );
	}

	public function test_nothing_is_written_during_a_preview() {
		global $wpdb;
		$id = $this->notification();
		$this->entry( $id, 'Rahim', 2 );
		$count = function () use ( $wpdb, $id ) {
			return array(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read of plugin tables.
				(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::$table_entries ),
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read of plugin tables.
				(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::$table_stats ),
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read of plugin tables.
				(string) $wpdb->get_var( $wpdb->prepare( 'SELECT updated_at FROM ' . Database::$table_posts . ' WHERE nx_id = %d', $id ) ),
			);
		};
		$before = $count();
		$result = $this->preview( $this->settings( array( 'nx_id' => $id ) ) );
		$this->assertSame( 'real', $result['nxPreviewData']['mode'] );
		$this->assertFalse( $result['nxPreviewData']['fallback'] );
		$this->assertSame( $before, $count() );
	}

	public function test_the_builder_gets_the_type_list() {
		$tabs = Preview::get_instance()->content_heading( array( 'config' => array( 'content_heading' => array() ) ) );
		$this->assertSame( Preview::REAL_DATA_TYPES, $tabs['config']['content_heading']['preview']['real_data_types'] );
	}

	/**
	 * The live `notice` response for comments notifications: the per-entry
	 * code moved into FrontEnd::prepare_entry(), and what visitors get must
	 * not change. These expectations pass the same way on the code before.
	 */
	public function test_live_output_is_unchanged() {
		$id     = $this->notification();
		$hidden = $this->notification();
		$this->entry( $id, 'Rahim', 2 );
		$this->entry( $id, 'Karim', 3 );
		$this->entry( $id, 'TooOld', 24 * 40 );
		$this->entry( $hidden, 'Hidden', 1 );
		add_filter(
			'nx_entry_show_on_frontend_wp_comments',
			function ( $skip, $entry ) {
				return 'Hidden' === ( $entry['name'] ?? '' ) ? true : $skip;
			},
			10,
			2
		);

		$result = FrontEnd::get_instance()->get_notifications_data( array( 'active' => array( $id, $hidden ) ) );

		$this->assertArrayNotHasKey( $hidden, $result['active'] );
		$entries = $result['active'][ $id ]['entries'];
		$this->assertSame( array( 'Rahim', 'Karim' ), wp_list_pluck( $entries, 'name' ) );
		foreach ( $entries as $entry ) {
			$this->assertSame( $id, (int) $entry['nx_id'] );
			$this->assertSame( 'Hello world', $entry['post_title'] );
			$this->assertIsInt( $entry['timestamp'] );
			$this->assertArrayHasKey( 'image_data', $entry );
			$this->assertSame( '', $entry['link'] );
			$this->assertArrayNotHasKey( 'email', $entry );
			$this->assertArrayNotHasKey( 'ip', $entry );
		}
	}

	public function test_prepare_entry_skips_like_the_live_loop() {
		$frontend = FrontEnd::get_instance();
		$settings = $this->settings( array( 'nx_id' => 5 ) );
		$entry    = array(
			'nx_id'     => 5,
			'source'    => 'wp_comments',
			'name'      => '',
			'timestamp' => time() - HOUR_IN_SECONDS,
		);

		$prepared = $frontend->prepare_entry( $entry, $settings );
		$this->assertSame( 'Someone', $prepared['name'], 'Fallback values apply.' );

		$this->assertNull( $frontend->prepare_entry( array_merge( $entry, array( 'timestamp' => time() - 40 * DAY_IN_SECONDS ) ), $settings ), 'Outside the display window.' );
	}
}
