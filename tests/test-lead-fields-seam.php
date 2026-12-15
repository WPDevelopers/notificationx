<?php
/**
 * Lead Name and Email moved to Pro (#242, G-4). Feature key `lead_fields`.
 *
 * Free keeps the hook points and nothing else:
 *   - popup-submit stores no name or email; Pro adds them through
 *     `nx_popup_submission_data`. While a Pro that does not answer
 *     `lead_fields` (an older Pro) is active, free still stores them, so the
 *     leads its forms post are not lost (temporary, marked in the code).
 *   - The Feedback Entries REST list and the MCP list carry no name or email;
 *     Pro adds them through `nx_feedback_entries_item`.
 *   - The MCP export takes its extra columns from the CSV export filters
 *     (`nx_feedback_entries_csv_headers` / `_cells`).
 *   - The Elementor "NotificationX Form" widget has no Name or Email controls
 *     or inputs; it fires `nx_form_widget_lead_fields` where Pro prints them.
 * Saved values are kept in the database and never deleted.
 *
 * @package Notificationx
 */

use NotificationX\Abilities\Read\ExportEntries;
use NotificationX\Abilities\Read\ListEntries;
use NotificationX\Admin\Entries;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;

class Test_Lead_Fields_Seam extends WP_UnitTestCase {

	const NAME    = 'Marker Name';
	const EMAIL   = 'marker@example.org';
	const MESSAGE = 'Marker message';

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	public function setUp(): void {
		parent::setUp();

		REST::get_instance();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		wp_set_current_user( 0 );
	}

	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		remove_all_filters( 'nx_pro_supports' );
		remove_all_filters( 'nx_popup_submission_data' );
		remove_all_filters( 'nx_feedback_entries_item' );
		remove_all_filters( 'nx_feedback_entries_csv_headers' );
		remove_all_filters( 'nx_feedback_entries_csv_cells' );
		remove_all_actions( 'nx_form_widget_lead_fields' );
		parent::tearDown();
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	protected function create_popup() {
		$saved = PostType::get_instance()->save_post(
			array(
				'type'    => 'popup',
				'source'  => 'popup_notification',
				'themes'  => 'popup_notification_theme-five',
				'enabled' => true,
				'title'   => 'lead fields seam popup',
			)
		);
		$this->assertNotEmpty( $saved['nx_id'] );
		return (int) $saved['nx_id'];
	}

	protected function submit( $nx_id ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/popup-submit' );
		foreach (
			array(
				'nx_id'   => $nx_id,
				'name'    => self::NAME,
				'email'   => self::EMAIL,
				'message' => self::MESSAGE,
				'theme'   => 'popup_notification_theme-five',
				'title'   => 'Seam',
			) as $key => $value
		) {
			$request->set_param( $key, $value );
		}
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		return $response;
	}

	/** Data of every stored entry of one notification, in storage order. */
	protected function stored_data( $nx_id ) {
		global $wpdb;
		$rows = $wpdb->get_col(
			$wpdb->prepare( "SELECT data FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d ORDER BY entry_id ASC", $nx_id )
		);
		return array_map( 'maybe_unserialize', $rows );
	}

	/** An entry stored while Pro was active: it has a name and an email. */
	protected function insert_pro_era_entry( $nx_id ) {
		Entries::get_instance()->insert_entry(
			array(
				'nx_id'     => $nx_id,
				'source'    => 'popup_notification',
				'entry_key' => 'popup_notification_' . $nx_id,
				'data'      => array(
					'title'     => 'Seam',
					'timestamp' => time(),
					'email'     => self::EMAIL,
					'message'   => self::MESSAGE,
					'name'      => self::NAME,
				),
			)
		);
	}

	protected function list_entries_over_rest( $nx_id ) {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_user_by( 'id', $user )->add_cap( 'read_notificationx' );
		wp_set_current_user( $user );

		$request = new WP_REST_Request( 'GET', '/notificationx/v1/feedback-entries' );
		$request->set_query_params( array( 'notification_id' => (string) $nx_id ) );
		$response = $this->server->dispatch( $request );
		wp_set_current_user( 0 );

		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['entries'];
	}

	protected function export_header( $nx_id ) {
		$result = ( new ExportEntries() )->execute( array( 'nx_id' => $nx_id ) );
		$this->assertIsArray( $result );
		return str_getcsv( strtok( $result['csv_content'], "\n" ) );
	}

	protected function define_pro_main_class() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
	}

	protected function answer_lead_fields() {
		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'lead_fields' === $feature ? true : $supported;
			},
			10,
			2
		);
	}

	/* ---------------------------------------------------------------------
	 * Free alone
	 * ------------------------------------------------------------------ */

	public function test_free_alone_stores_no_name_or_email() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		$nx_id = $this->create_popup();

		$this->submit( $nx_id );

		$data = $this->stored_data( $nx_id );
		$this->assertCount( 1, $data );
		$this->assertSame( self::MESSAGE, $data[0]['message'] );
		$this->assertArrayNotHasKey( 'name', $data[0] );
		$this->assertArrayNotHasKey( 'email', $data[0] );
	}

	public function test_free_alone_lists_no_name_or_email_and_keeps_saved_values() {
		$nx_id = $this->create_popup();
		$this->insert_pro_era_entry( $nx_id );

		$items = $this->list_entries_over_rest( $nx_id );
		$this->assertCount( 1, $items );
		$this->assertSame( self::MESSAGE, $items[0]['message'] );
		$this->assertArrayNotHasKey( 'name', $items[0] );
		$this->assertArrayNotHasKey( 'email', $items[0] );

		$mcp = ( new ListEntries() )->execute( array( 'nx_id' => $nx_id ) );
		$this->assertFalse( $mcp['is_pro'] );
		$this->assertArrayNotHasKey( 'name', $mcp['entries'][0] );
		$this->assertArrayNotHasKey( 'email', $mcp['entries'][0] );

		$this->assertSame( array( 'No', 'Date', 'NotificationX Title', 'Message' ), $this->export_header( $nx_id ) );

		// Kept, not deleted or changed.
		$data = $this->stored_data( $nx_id );
		$this->assertSame( self::NAME, $data[0]['name'] );
		$this->assertSame( self::EMAIL, $data[0]['email'] );
	}

	public function test_the_item_filter_feeds_the_rest_list_and_the_mcp_list() {
		$nx_id = $this->create_popup();
		$this->insert_pro_era_entry( $nx_id );
		$contexts = array();
		add_filter(
			'nx_feedback_entries_item',
			function ( $item, $data, $context ) use ( &$contexts ) {
				$contexts[]     = $context;
				$item['marker'] = $data['name'];
				return $item;
			},
			10,
			3
		);

		$items = $this->list_entries_over_rest( $nx_id );
		$mcp   = ( new ListEntries() )->execute( array( 'nx_id' => $nx_id ) );

		$this->assertSame( self::NAME, $items[0]['marker'] );
		$this->assertSame( self::NAME, $mcp['entries'][0]['marker'] );
		$this->assertSame( array( 'rest', 'mcp' ), $contexts );
	}

	public function test_mcp_export_takes_its_extra_columns_from_the_csv_filters() {
		$nx_id = $this->create_popup();
		$this->insert_pro_era_entry( $nx_id );
		add_filter(
			'nx_feedback_entries_csv_headers',
			function ( $columns ) {
				$columns[] = 'Marker Column';
				return $columns;
			}
		);
		add_filter(
			'nx_feedback_entries_csv_cells',
			function ( $cells, $data ) {
				$cells[] = $data['email'];
				return $cells;
			},
			10,
			2
		);

		$result = ( new ExportEntries() )->execute( array( 'nx_id' => $nx_id ) );
		$lines  = array_map( 'str_getcsv', array_filter( explode( "\n", $result['csv_content'] ) ) );

		$this->assertSame( array( 'No', 'Date', 'NotificationX Title', 'Marker Column', 'Message' ), $lines[0] );
		$this->assertSame( self::EMAIL, $lines[1][3] );
		$this->assertSame( self::MESSAGE, $lines[1][4] );
	}

	public function test_a_filter_answer_that_is_not_an_array_is_ignored() {
		$nx_id = $this->create_popup();
		$this->insert_pro_era_entry( $nx_id );
		add_filter( 'nx_popup_submission_data', '__return_null' );
		add_filter( 'nx_feedback_entries_item', '__return_false' );

		$this->submit( $nx_id );
		$data = $this->stored_data( $nx_id );
		$this->assertSame( self::MESSAGE, $data[1]['message'] );

		$items = $this->list_entries_over_rest( $nx_id );
		$this->assertSame( self::MESSAGE, $items[0]['message'] );
		$mcp = ( new ListEntries() )->execute( array( 'nx_id' => $nx_id ) );
		$this->assertSame( self::MESSAGE, $mcp['entries'][0]['message'] );
	}

	/* ---------------------------------------------------------------------
	 * With Pro (stand-in for the Pro main class)
	 * ------------------------------------------------------------------ */

	/**
	 * An older Pro (no `lead_fields` answer) still gets its leads stored,
	 * with the same keys in the same order as before.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_older_pro_still_gets_name_and_email_stored() {
		$this->define_pro_main_class();
		$nx_id = $this->create_popup();

		$this->submit( $nx_id );

		$data = $this->stored_data( $nx_id )[0];
		$this->assertSame( self::NAME, $data['name'] );
		$this->assertSame( self::EMAIL, $data['email'] );
		$this->assertSame( array( 'title', 'timestamp', 'email', 'message', 'name', 'theme', 'ip' ), array_keys( $data ) );
	}

	/**
	 * A Pro that answers `lead_fields` stores them itself through the filter;
	 * free adds nothing of its own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_that_answers_stores_them_through_the_filter() {
		$this->define_pro_main_class();
		$this->answer_lead_fields();
		$nx_id = $this->create_popup();

		$this->submit( $nx_id );
		$data = $this->stored_data( $nx_id )[0];
		$this->assertArrayNotHasKey( 'name', $data, 'Free stores nothing for a Pro that answers.' );
		$this->assertArrayNotHasKey( 'email', $data );

		$seen = array();
		add_filter(
			'nx_popup_submission_data',
			function ( $entry_data, $params, $notification ) use ( &$seen ) {
				$seen                 = array( $params['email'], $notification['source'] );
				$entry_data['marker'] = $params['name'];
				return $entry_data;
			},
			10,
			3
		);
		$this->submit( $nx_id );

		$data = $this->stored_data( $nx_id )[1];
		$this->assertSame( self::NAME, $data['marker'] );
		$this->assertSame( array( self::EMAIL, 'popup_notification' ), $seen );
		$this->assertSame( self::MESSAGE, $data['message'] );
	}

	/**
	 * With Pro active but no CSV filters (none registered), the MCP export has
	 * no Name/Email columns: they come from the filters, not from a Pro check.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_mcp_reads_no_pro_check_of_its_own() {
		$this->define_pro_main_class();
		$nx_id = $this->create_popup();
		$this->insert_pro_era_entry( $nx_id );

		$this->assertSame( array( 'No', 'Date', 'NotificationX Title', 'Message' ), $this->export_header( $nx_id ) );

		$mcp = ( new ListEntries() )->execute( array( 'nx_id' => $nx_id ) );
		$this->assertTrue( $mcp['is_pro'], 'The flag still says whether Pro is active.' );
		$this->assertArrayNotHasKey( 'name', $mcp['entries'][0] );
		$this->assertArrayNotHasKey( 'email', $mcp['entries'][0] );
	}

	/* ---------------------------------------------------------------------
	 * Elementor "NotificationX Form" widget (Elementor test doubles)
	 * ------------------------------------------------------------------ */

	protected function widget() {
		require_once __DIR__ . '/doubles/elementor-widget.php';
		return new \NotificationX\Extensions\Elementor\FormWidget();
	}

	protected function saved_widget_settings( $nx_id ) {
		return array(
			'nx_campaign_id'       => (string) $nx_id,
			'nx_form_title'        => 'Seam form',
			'nx_show_name'         => 'yes',
			'nx_name_width'        => '50',
			'nx_name_label'        => 'Name',
			'nx_name_placeholder'  => 'Your name',
			'nx_show_email'        => 'yes',
			'nx_email_width'       => '50',
			'nx_email_label'       => 'Email',
			'nx_email_placeholder' => 'you@example.com',
			'nx_email_required'    => 'yes',
			'nx_show_message'      => 'yes',
			'nx_message_width'     => '100',
			'nx_message_label'     => 'Message',
			'nx_submit_text'       => 'Send',
			'nx_submit_width'      => '100',
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_widget_free_alone_keeps_the_two_notices_and_collects_the_message_only() {
		$widget   = $this->widget();
		$controls = $widget->nx_register();

		// The contract Pro relies on: widget `nx-form`, headings in `section_form_settings`.
		$this->assertSame( 'nx-form', $widget->get_name() );
		$sections = array_keys( array_filter( $widget->nx_controls, function ( $args ) { return 'section' === ( $args['type'] ?? '' ); } ) );
		$owner    = null;
		foreach ( $controls as $id ) {
			if ( in_array( $id, $sections, true ) ) {
				$owner = $id;
			}
			if ( in_array( $id, array( 'nx_name_heading', 'nx_email_heading' ), true ) ) {
				$this->assertSame( 'section_form_settings', $owner, $id );
			}
		}

		$this->assertContains( 'nx_name_pro_notice', $controls );
		$this->assertContains( 'nx_email_pro_notice', $controls );
		$this->assertSame( 'The Name field is available in NotificationX Pro.', $widget->nx_controls['nx_name_pro_notice']['raw'] );
		$this->assertSame( 'The Email field is available in NotificationX Pro.', $widget->nx_controls['nx_email_pro_notice']['raw'] );
		foreach ( array( 'nx_show_name', 'nx_name_width', 'nx_show_email', 'nx_email_width' ) as $id ) {
			$this->assertNotContains( $id, $controls );
		}

		$html = $widget->nx_render( $this->saved_widget_settings( $this->create_popup() ) );
		$this->assertStringContainsString( 'name="message"', $html );
		$this->assertStringNotContainsString( 'name="name"', $html );
		$this->assertStringNotContainsString( 'name="email"', $html );
	}

	/**
	 * Free renders no Name/Email field for any Pro: a Pro that answers
	 * `lead_fields` prints them through the hook, an older Pro gets none.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_widget_has_no_name_or_email_code_with_pro_either() {
		$this->define_pro_main_class();
		$widget = $this->widget();
		$nx_id  = $this->create_popup();

		$html = $widget->nx_render( $this->saved_widget_settings( $nx_id ) );
		$this->assertStringNotContainsString( 'name="name"', $html, 'Older Pro: no field from free.' );
		$this->assertStringNotContainsString( 'name="email"', $html );
		$this->assertContains( 'nx_name_pro_notice', $widget->nx_register(), 'Older Pro: the notice stays.' );

		$this->answer_lead_fields();
		$widget   = $this->widget();
		$controls = $widget->nx_register();
		$this->assertNotContains( 'nx_name_pro_notice', $controls, 'A Pro that answers: no notice.' );
		$this->assertNotContains( 'nx_email_pro_notice', $controls );
		$this->assertNotContains( 'nx_show_name', $controls, 'The controls come from Pro.' );
		$this->assertNotContains( 'nx_show_email', $controls );
		$this->assertSame(
			array( 'nx_name_heading', 'nx_email_heading', 'nx_message_heading' ),
			array_values( array_intersect( $controls, array( 'nx_name_heading', 'nx_email_heading', 'nx_message_heading' ) ) )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_widget_fires_the_hook_once_before_the_message_row() {
		$widget = $this->widget();
		$nx_id  = $this->create_popup();
		$calls  = array();
		add_action(
			'nx_form_widget_lead_fields',
			function ( $hook_widget, $settings, $form_id ) use ( &$calls, $widget ) {
				$calls[] = array( $hook_widget === $widget, $settings['nx_name_width'], $form_id );
				echo '<div class="' . esc_attr( $hook_widget->row_width_classes( $settings, 'nx_name_width' ) ) . '">MARKER-ROW</div>';
			},
			10,
			3
		);

		$html = $widget->nx_render( $this->saved_widget_settings( $nx_id ) );

		$this->assertSame( array( array( true, '50', 'nx-form-nxtest1' ) ), $calls );
		$this->assertStringContainsString( '<div class="nx-form-row nx-w-50">MARKER-ROW</div>', $html );
		$this->assertLessThan( strpos( $html, 'name="message"' ), strpos( $html, 'MARKER-ROW' ) );
		$this->assertGreaterThan( strpos( $html, '<div class="nx-form-rows">' ), strpos( $html, 'MARKER-ROW' ) );
	}
}
