<?php
/**
 * Database::Create_DB() changes nothing on tables that already match it.
 *
 * It runs again on updates, and NotificationX Pro runs it once per Pro
 * version. A column declared in a form MySQL reports back differently (BOOLEAN
 * is stored as tinyint(1)) makes dbDelta() send an ALTER TABLE on every call;
 * an ALTER waits for, and blocks, every other query on the table
 * (NotificationX Pro issue #80).
 *
 * @package NotificationX
 */

use NotificationX\Core\Database;

/**
 * @group upgrader
 */
class Test_Database_Schema extends WP_UnitTestCase {

	/** @var string[] CREATE TABLE statements Create_DB() handed to dbDelta(). */
	private $statements = array();

	public function capture( $queries ) {
		$this->statements = array_merge( $this->statements, $queries );
		// Nothing is executed: the test only looks at what would change.
		return array();
	}

	/** The statements of Create_DB(), without running them. */
	private function statements() {
		$this->statements = array();
		add_filter( 'dbdelta_queries', array( $this, 'capture' ) );
		try {
			Database::get_instance()->Create_DB();
		} finally {
			remove_filter( 'dbdelta_queries', array( $this, 'capture' ) );
		}
		return $this->statements;
	}

	public function test_create_db_declares_every_table() {
		$sql = implode( "\n", $this->statements() );

		$this->assertStringContainsString( 'CREATE TABLE ' . Database::$table_entries, $sql );
		$this->assertStringContainsString( 'CREATE TABLE ' . Database::$table_posts, $sql );
		$this->assertStringContainsString( 'CREATE TABLE ' . Database::$table_stats, $sql );
	}

	public function test_existing_tables_need_no_change() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$statements = $this->statements();
		$this->assertNotEmpty( $statements );

		// A dry run: what dbDelta() would do to the tables of this site.
		$changes = dbDelta( $statements, false );

		$this->assertSame( array(), $changes, 'Create_DB() would alter existing tables on every call.' );
	}

	public function test_no_column_uses_an_alias_type() {
		// MySQL stores these under another name, so dbDelta() sees a difference forever.
		foreach ( $this->statements() as $statement ) {
			$this->assertDoesNotMatchRegularExpression( '/\b(BOOLEAN|BOOL|INTEGER|NUMERIC|DEC|FIXED|REAL)\b/i', $statement );
		}
	}

	public function test_flag_columns_keep_their_stored_definition() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_results( 'SHOW COLUMNS FROM ' . Database::$table_posts, OBJECT_K );

		foreach ( array( 'global_queue', 'enabled' ) as $column ) {
			$this->assertArrayHasKey( $column, $columns );
			$this->assertSame( 'tinyint(1)', strtolower( $columns[ $column ]->Type ) );
			$this->assertSame( '0', (string) $columns[ $column ]->Default );
		}
	}
}
