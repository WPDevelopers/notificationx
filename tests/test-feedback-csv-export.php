<?php
/**
 * Feedback entries CSV: the admin export (`/feedback-entries/export`) and the
 * "Export form entries" ability write every cell through Helper::csv_cell(),
 * so both give the same file and spreadsheet apps show stored values as text.
 *
 * All data is made up (reserved example domains).
 *
 * @package NotificationX
 */

use NotificationX\Abilities\Read\ExportEntries;
use NotificationX\Core\Helper;

class Test_Feedback_Csv_Export extends WP_UnitTestCase {

	const NX_ID = 990311;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();
	}

	public function tear_down() {
		global $wpdb, $wp_rest_server;
		remove_filter( 'nx_feedback_entries_csv_headers', array( $this, 'extra_headers' ) );
		remove_filter( 'nx_feedback_entries_csv_cells', array( $this, 'extra_cells' ), 10 );
		$wpdb->delete( $wpdb->prefix . 'nx_entries', array( 'nx_id' => self::NX_ID ) );
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * @dataProvider cells
	 */
	public function test_csv_cell( $value, $expected ) {
		$this->assertSame( $expected, Helper::csv_cell( $value ) );
	}

	public function cells() {
		return array(
			'plain text'                  => array( 'Great product', 'Great product' ),
			'empty'                       => array( '', '' ),
			'null'                        => array( null, '' ),
			'integer'                     => array( 12, '12' ),
			'quotes doubled'              => array( 'say "hi"', 'say ""hi""' ),
			'equals sign'                 => array( '=1+1', "'=1+1" ),
			'plus sign'                   => array( '+1 from me', "'+1 from me" ),
			'minus sign'                  => array( '-great', "'-great" ),
			'at sign'                     => array( '@team', "'@team" ),
			'marker after spaces'         => array( '   =1+1', "'   =1+1" ),
			'marker after a line break'   => array( "\n=1+1", "'\n=1+1" ),
			'leading tab'                 => array( "\tnote", "'\tnote" ),
			'leading carriage return'     => array( "\rnote", "'\rnote" ),
			'leading line break, no mark' => array( "\nnote", "\nnote" ),
			'marker later in the text'    => array( 'a=b and c+d', 'a=b and c+d' ),
			'email address'               => array( 'visitor@example.com', 'visitor@example.com' ),
			'marker and quotes'           => array( '=say "hi"', "'=say \"\"hi\"\"" ),
		);
	}

	protected function add_entry( array $data, $created_at ) {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'nx_entries',
			array(
				'nx_id'      => self::NX_ID,
				'source'     => 'popup_notification',
				'entry_key'  => 'csv-test-' . wp_generate_password( 8, false ),
				'data'       => maybe_serialize( $data ),
				'created_at' => $created_at,
				'updated_at' => $created_at,
			)
		);
	}

	protected function add_entries() {
		$this->add_entry( array( 'message' => '=1+1', 'name' => '@Visitor', 'email' => 'one@example.com' ), '2026-12-01 10:00:00' );
		$this->add_entry( array( 'message' => 'Plain "quoted" text', 'name' => 'Sam', 'email' => 'two@example.org' ), '2026-12-02 10:00:00' );
		$this->add_entry( array( 'message' => "\tTabbed", 'name' => ' -Dash', 'email' => 'three@example.net' ), '2026-12-03 10:00:00' );
	}

	protected function admin_export() {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_user_by( 'id', $user )->add_cap( 'read_notificationx' );
		wp_set_current_user( $user );

		$request = new WP_REST_Request( 'POST', '/notificationx/v1/feedback-entries/export' );
		$request->set_body_params( array( 'notification_id' => (string) self::NX_ID ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['csv_content'];
	}

	public function test_admin_export_writes_cells_as_text() {
		$this->add_entries();

		$csv = $this->admin_export();

		$this->assertStringContainsString( "\"'=1+1\"\n", $csv );
		$this->assertStringContainsString( "\"Plain \"\"quoted\"\" text\"\n", $csv );
		$this->assertStringContainsString( "\"'\tTabbed\"\n", $csv );
		$this->assertStringStartsWith( '"No","Date","NotificationX Title","Message"' . "\n", $csv );
	}

	public function extra_headers( $headers ) {
		return array_merge( $headers, array( 'Name', 'Email Address' ) );
	}

	public function extra_cells( $cells, $data ) {
		return array_merge( $cells, array( $data['name'] ?? '', $data['email'] ?? '' ) );
	}

	public function test_cells_added_through_the_filter_are_written_as_text() {
		// The way NotificationX Pro adds its Name and Email Address columns.
		add_filter( 'nx_feedback_entries_csv_headers', array( $this, 'extra_headers' ) );
		add_filter( 'nx_feedback_entries_csv_cells', array( $this, 'extra_cells' ), 10, 2 );
		$this->add_entries();

		$csv = $this->admin_export();

		$this->assertStringContainsString( "\"'@Visitor\",\"one@example.com\",\"'=1+1\"\n", $csv );
		$this->assertStringContainsString( "\"' -Dash\",\"three@example.net\",\"'\tTabbed\"\n", $csv );
	}

	public function test_both_exports_give_the_same_csv() {
		$this->add_entries();

		$admin = $this->admin_export();
		$ability = ( new ExportEntries() )->execute( array( 'nx_id' => self::NX_ID ) );

		$this->assertIsArray( $ability );
		$this->assertSame( $admin, $ability['csv_content'] );
		$this->assertStringContainsString( "\"'=1+1\"\n", $ability['csv_content'] );
	}
}
