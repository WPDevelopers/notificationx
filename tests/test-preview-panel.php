<?php
/**
 * Builder live preview panel: the same preview request with
 * `nx-preview-mode=panel`. The card shows at once and stays, makes no sound,
 * on a bare page; only for an authorised preview POST.
 *
 * @package Notificationx
 */

use NotificationX\Core\Database;
use NotificationX\FrontEnd\Preview;

class Test_Preview_Panel extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tearDown(): void {
		$_POST = array();
		remove_all_filters( 'nx_preview_trusted_settings' );
		remove_all_filters( 'nx_is_preview' );
		remove_all_filters( 'nx_live_preview_excluded' );
		parent::tearDown();
	}

	/**
	 * Builder values of a comments notification.
	 */
	protected function settings( $extra = array() ) {
		return array_merge(
			array(
				'type'                    => 'comments',
				'source'                  => 'wp_comments',
				'themes'                  => 'comments_theme-one',
				'position'                => 'bottom_left',
				'delay_before'            => 8,
				'display_for'             => 7,
				'loop'                    => true,
				'sound'                   => 'to-the-point',
				'link_type'               => 'none',
				'show_notification_image' => 'gravatar',
				'show_default_image'      => false,
				'notification-template'   => array(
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
	 * Fill $_POST like the builder does.
	 *
	 * @param array       $values     Builder values.
	 * @param string|null $mode       nx-preview-mode, or null to leave it out.
	 * @param bool        $authorised A valid nonce or not.
	 * @param string|null $replay     nx-preview-replay, or null to leave it out.
	 */
	protected function post( $values, $mode = 'panel', $authorised = true, $replay = null ) {
		$_POST = array(
			'nx-preview'       => base64_encode( wp_json_encode( $values ) ),
			'nx-preview-nonce' => $authorised ? wp_create_nonce( Preview::NONCE_ACTION ) : 'nope',
		);
		if ( null !== $mode ) {
			$_POST[ Preview::PANEL_FIELD ] = $mode;
		}
		if ( null !== $replay ) {
			$_POST[ Preview::REPLAY_FIELD ] = $replay;
		}
	}

	/**
	 * What the preview page would embed (notificationXArr).
	 */
	protected function preview( $values, $mode = 'panel', $authorised = true ) {
		$this->post( $values, $mode, $authorised );
		return Preview::get_instance()->enqueue_scripts( false );
	}

	protected function card( $result ) {
		$this->assertIsArray( $result );
		$group = reset( $result['active'] );
		return $group['post'];
	}

	public function test_a_panel_request_needs_the_nonce_and_the_capability() {
		$preview = Preview::get_instance();

		$this->post( $this->settings() );
		$this->assertTrue( $preview->is_panel_request() );

		$this->post( $this->settings(), 'panel', false );
		$this->assertFalse( $preview->is_panel_request(), 'Bad nonce.' );

		$this->post( $this->settings(), null );
		$this->assertFalse( $preview->is_panel_request(), 'No mode field: the normal Preview.' );

		$this->post( $this->settings(), 'something-else' );
		$this->assertFalse( $preview->is_panel_request(), 'Unknown mode.' );

		$this->post( $this->settings() );
		$_POST[ Preview::PANEL_FIELD ] = array( 'panel' );
		$this->assertFalse( $preview->is_panel_request(), 'Not a string.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->post( $this->settings() );
		$this->assertFalse( $preview->is_panel_request(), 'No edit_notificationx.' );
	}

	public function test_a_panel_request_that_is_not_authorised_is_refused() {
		$preview = Preview::get_instance();
		$this->assertSame( 0, has_action( 'template_redirect', array( $preview, 'refuse_panel_request' ) ) );

		$this->post( $this->settings(), 'panel', false );
		$this->assertTrue( $preview->is_refused_panel_request(), 'Bad nonce.' );

		$this->post( $this->settings() );
		$this->assertFalse( $preview->is_refused_panel_request(), 'Authorised.' );
		wp_set_current_user( 0 );
		$this->assertTrue( $preview->is_refused_panel_request(), 'Logged out.' );

		// The normal Preview and ordinary visits keep their page.
		$this->post( $this->settings(), null, false );
		$this->assertFalse( $preview->is_refused_panel_request(), 'No mode field.' );
		$this->post( $this->settings(), 'something-else', false );
		$this->assertFalse( $preview->is_refused_panel_request(), 'Unknown mode.' );
		$_POST = array();
		$this->assertFalse( $preview->is_refused_panel_request(), 'No preview request.' );
		$preview->refuse_panel_request();
	}

	public function test_share_links_and_trusted_settings_are_never_a_panel_request() {
		$values = $this->settings();
		// Pro's share links: settings from the server, preview switched on, no authorised POST.
		add_filter( 'nx_is_preview', '__return_true' );
		add_filter(
			'nx_preview_trusted_settings',
			function () use ( $values ) {
				return $values;
			}
		);
		$result = $this->preview( $values, 'panel', false );

		$this->assertFalse( Preview::get_instance()->is_panel_request() );
		$card = $this->card( $result );
		$this->assertEquals( 8, $card['delay_before'] );
		$this->assertSame( 'to-the-point', $card['sound'] );
		$this->assertSame( 'index.php', Preview::get_instance()->panel_template( 'index.php' ) );
	}

	public function test_the_panel_card_shows_at_once_stays_and_makes_no_sound() {
		$card = $this->card( $this->preview( $this->settings() ) );

		$this->assertSame( Preview::PANEL_DELAY, $card['delay_before'] );
		$this->assertSame( Preview::PANEL_DISPLAY_FOR, $card['display_for'] );
		$this->assertFalse( $card['loop'] );
		$this->assertSame( 'none', $card['sound'] );
		// Everything else is the normal preview.
		$this->assertSame( 'comments_theme-one', $card['themes'] );
		$this->assertTrue( $card['is_preview'] );
	}

	public function test_global_queue_timing_comes_from_settings_so_it_changes_too() {
		$result = $this->preview( $this->settings( array( 'global_queue' => true ) ) );

		$this->assertTrue( $this->card( $result )['_global_queue'] );
		$this->assertSame( Preview::PANEL_DELAY, $result['settings']['delay_before'] );
		$this->assertSame( Preview::PANEL_DISPLAY_FOR, $result['settings']['display_for'] );
		$this->assertFalse( $result['settings']['loop'] );
		$this->assertFalse( $result['settings']['enable_analytics'] );
	}

	public function test_the_normal_preview_is_unchanged() {
		$result = $this->preview( $this->settings(), null );
		$card   = $this->card( $result );

		$this->assertEquals( 8, $card['delay_before'] );
		$this->assertEquals( 7, $card['display_for'] );
		$this->assertTrue( $card['loop'] );
		$this->assertSame( 'to-the-point', $card['sound'] );
		$this->assertSame( 'index.php', Preview::get_instance()->panel_template( 'index.php' ) );
	}

	public function test_the_live_notification_list_is_never_changed() {
		$this->post( $this->settings() );
		// The site's own list (no nxPreview), even during a panel request.
		$live = array(
			'active'   => array( 'wp_comments' => array( 'post' => array( 'delay_before' => 8 ) ) ),
			'settings' => array( 'delay_before' => 5 ),
		);
		$this->assertSame( $live, Preview::get_instance()->panel_notifications( $live ) );
		$this->assertSame( 'not an array', Preview::get_instance()->panel_notifications( 'not an array' ) );
	}

	public function test_a_panel_request_gets_the_bare_page() {
		$this->post( $this->settings() );
		$template = Preview::get_instance()->panel_template( 'index.php' );

		$this->assertStringEndsWith( 'includes/FrontEnd/views/preview-panel.php', $template );
		$this->assertFileExists( $template );

		$this->post( $this->settings(), 'panel', false );
		$this->assertSame( 'index.php', Preview::get_instance()->panel_template( 'index.php' ) );
	}

	public function test_the_entrance_animation_plays_only_on_replay() {
		// The CSS is inline on the front-end stylesheet; the head prints none itself.
		$styles = function () {
			wp_deregister_style( 'notificationx-public' );
			wp_register_style( 'notificationx-public', 'http://example.org/frontend.css', array(), '1' );
			Preview::get_instance()->enqueue_scripts( false );
			$this->assertTrue( wp_style_is( 'notificationx-public', 'enqueued' ) );
			return implode( '', (array) wp_styles()->get_data( 'notificationx-public', 'after' ) );
		};

		$this->post( $this->settings() );
		$css = $styles();
		$this->assertStringContainsString( 'overflow:hidden', $css );
		$this->assertStringContainsString( '.nx-notification', $css );
		$this->assertStringContainsString( '.nx-res-notification', $css );
		$this->assertStringContainsString( 'animation:none', $css );

		$this->post( $this->settings(), 'panel', true, '1' );
		$this->assertTrue( Preview::get_instance()->is_panel_replay() );
		$css = $styles();
		$this->assertStringContainsString( 'overflow:hidden', $css );
		$this->assertStringNotContainsString( 'animation:none', $css );

		$this->post( $this->settings(), null );
		$this->assertSame( '', $styles(), 'Nothing for the normal Preview.' );

		$this->post( $this->settings(), null, true, '1' );
		$this->assertFalse( Preview::get_instance()->is_panel_replay(), 'Replay alone is not a panel request.' );

		$this->post( $this->settings(), 'panel', false );
		wp_deregister_style( 'notificationx-public' );
		wp_register_style( 'notificationx-public', 'http://example.org/frontend.css', array(), '1' );
		$this->assertFalse( Preview::get_instance()->enqueue_scripts( false ), 'Bad nonce: the normal page.' );
		$this->assertFalse( wp_styles()->get_data( 'notificationx-public', 'after' ) );
	}

	public function test_the_builder_gets_the_hidden_types_and_sources() {
		$tabs = Preview::get_instance()->content_heading( array( 'config' => array( 'content_heading' => array() ) ) );
		$live = $tabs['config']['content_heading']['preview']['live_preview'];

		$this->assertSame( array( 'notification_bar', 'popup', 'exit_intent', 'gdpr', 'inline', 'flashing_tab' ), $live['types'] );
		$this->assertSame( array( 'press_bar', 'popup_notification', 'gdpr_notification', 'flashing_tab' ), $live['sources'] );
	}

	public function test_the_hidden_list_can_be_filtered() {
		add_filter(
			'nx_live_preview_excluded',
			function ( $excluded ) {
				$excluded['types'][]   = 'my_type';
				$excluded['types'][]   = array( 'not', 'a', 'string' );
				$excluded['sources'][] = 'My_Source';
				return $excluded;
			}
		);
		$live = Preview::get_instance()->live_preview_excluded();
		$this->assertContains( 'my_type', $live['types'] );
		$this->assertContains( 'notification_bar', $live['types'] );
		$this->assertContains( 'my_source', $live['sources'] );
		$this->assertSame( array_values( array_filter( $live['types'], 'is_string' ) ), $live['types'] );

		remove_all_filters( 'nx_live_preview_excluded' );
		add_filter( 'nx_live_preview_excluded', '__return_false' );
		$live = Preview::get_instance()->live_preview_excluded();
		$this->assertContains( 'notification_bar', $live['types'], 'A broken filter keeps the defaults.' );
		$this->assertContains( 'press_bar', $live['sources'] );
	}

	/**
	 * Whether the page this request gets is kept from counting.
	 */
	protected function is_quiet() {
		$preview = Preview::get_instance();
		$before  = did_action( 'nx_ignore_analytics' );
		$preview->quiet_panel_frame();
		$quiet = did_action( 'nx_ignore_analytics' ) > $before;
		$this->assertSame( $quiet, false !== has_filter( 'pre_do_shortcode_tag', array( $preview, 'quiet_shortcodes' ) ) );
		$this->assertSame( $quiet, false !== has_action( 'wp_enqueue_scripts', array( $preview, 'dequeue_counting_scripts' ) ) );
		remove_filter( 'pre_do_shortcode_tag', array( $preview, 'quiet_shortcodes' ) );
		remove_action( 'wp_enqueue_scripts', array( $preview, 'dequeue_counting_scripts' ), PHP_INT_MAX );
		return $quiet;
	}

	public function test_only_the_panel_page_is_kept_from_counting() {
		$this->assertSame( 1, has_action( 'template_redirect', array( Preview::get_instance(), 'quiet_panel_frame' ) ) );
		$this->assertFalse( $this->is_quiet(), 'An ordinary visit counts.' );
		$this->post( $this->settings(), null );
		$this->assertFalse( $this->is_quiet(), 'The normal Preview is unchanged.' );
		$this->post( $this->settings() );
		$this->assertTrue( $this->is_quiet(), 'The panel.' );
	}

	public function test_a_page_the_preview_request_was_redirected_to_is_kept_from_counting() {
		$server = $_SERVER;
		$frame  = array(
			'REQUEST_METHOD'      => 'GET',
			'HTTP_SEC_FETCH_DEST' => 'iframe',
			'HTTP_REFERER'        => admin_url( 'admin.php?page=nx-edit&id=5' ),
		);
		$_SERVER = array_merge( $server, $frame );
		$this->assertTrue( $this->is_quiet() );

		$others = array(
			'A link from the builder, in a tab.' => array( 'HTTP_SEC_FETCH_DEST' => 'document' ),
			'A frame on another page.'           => array( 'HTTP_REFERER' => home_url( '/?page=nx-edit' ) ),
			'Another admin page.'                => array( 'HTTP_REFERER' => admin_url( 'admin.php?page=nx-admin' ) ),
			'The normal Preview.'                => array( 'REQUEST_METHOD' => 'POST' ),
		);
		foreach ( $others as $message => $other ) {
			$_SERVER = array_merge( $server, $frame, $other );
			$this->assertFalse( $this->is_quiet(), $message );
		}
		$_SERVER = $server;
	}

	public function test_what_is_left_out_of_the_panel_page() {
		$preview = Preview::get_instance();
		$this->assertSame( '', $preview->quiet_shortcodes( false, 'notificationx' ) );
		$this->assertSame( '', $preview->quiet_shortcodes( false, 'notificationx_inline' ) );
		$this->assertFalse( $preview->quiet_shortcodes( false, 'gallery' ) );

		foreach ( array_merge( Preview::COUNTING_SCRIPTS, array( 'nx-test-other' ) ) as $handle ) {
			wp_enqueue_script( $handle, 'https://example.org/' . $handle . '.js', array(), '1', true );
		}
		$preview->dequeue_counting_scripts();
		foreach ( Preview::COUNTING_SCRIPTS as $handle ) {
			$this->assertFalse( wp_script_is( $handle, 'enqueued' ), $handle );
		}
		$this->assertTrue( wp_script_is( 'nx-test-other', 'enqueued' ) );
		wp_dequeue_script( 'nx-test-other' );
	}

	public function test_a_live_notification_on_the_panel_page_counts_no_view() {
		$views = function () {
			return count( Database::get_instance()->get_posts( Database::$table_stats, '*', array( 'nx_id' => 987654 ) ) );
		};
		$this->post( $this->settings() );
		Preview::get_instance()->quiet_panel_frame();
		\NotificationX\Core\Analytics::get_instance()->insert_views( array(), array( 'nx_id' => 987654 ) );
		$this->assertSame( 0, $views() );

		// The same call counts on an ordinary page.
		unset( $GLOBALS['wp_actions']['nx_ignore_analytics'] );
		\NotificationX\Core\Analytics::get_instance()->insert_views( array(), array( 'nx_id' => 987654 ) );
		$this->assertSame( 1, $views() );
	}

	public function test_nothing_is_written_during_a_panel_preview() {
		global $wpdb;
		$count = function () use ( $wpdb ) {
			return array(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read of plugin tables.
				(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::$table_entries ),
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read of plugin tables.
				(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::$table_stats ),
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read of plugin tables.
				(int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::$table_posts ),
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test read.
				(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ),
			);
		};
		$before = $count();
		$card   = $this->card( $this->preview( $this->settings() ) );
		$this->assertSame( 'none', $card['sound'] );
		$this->assertSame( $before, $count() );
	}
}
