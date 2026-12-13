<?php
/**
 * One-time upgrade step for the Verified Card credit (#242, G-11): notifications
 * saved with the old default (on) are turned off once, behind a flag option;
 * nothing else in them changes, and a second run does nothing.
 *
 * @package Notificationx
 */

use NotificationX\Core\Database;
use NotificationX\Core\Upgrader;

class Test_Vc_Credit_Upgrade extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		delete_option( Upgrader::VC_CREDIT_OFF_OPTION );
		// Start from an empty table: counts below assume only this test's rows
		// (rolled back with the test's transaction).
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Database::$table_posts ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function tearDown(): void {
		delete_option( Upgrader::VC_CREDIT_OFF_OPTION );
		parent::tearDown();
	}

	/**
	 * @return int
	 */
	protected function insert_row( $data ) {
		return (int) Database::get_instance()->insert_post(
			Database::$table_posts,
			array(
				'title'      => 'NXQA242 credit',
				'type'       => 'conversions',
				'source'     => 'woocommerce',
				'theme'      => 'theme-one',
				'enabled'    => 1,
				'data'       => $data,
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
	}

	protected function data_of( $nx_id ) {
		$row = Database::get_instance()->get_post( Database::$table_posts, $nx_id, 'data' );
		return $row['data'];
	}

	public function test_upgrade_turns_the_old_default_off_once_and_touches_nothing_else() {
		$on      = $this->insert_row( array( 'vc_show_credit' => true, 'themes' => 'nxqa242_theme', 'title' => 'keep me' ) );
		$on_str  = $this->insert_row( array( 'vc_show_credit' => '1', 'themes' => 'nxqa242_theme' ) );
		$off     = $this->insert_row( array( 'vc_show_credit' => false, 'themes' => 'nxqa242_theme' ) );
		$missing = $this->insert_row( array( 'themes' => 'nxqa242_theme' ) );
		$extra   = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$extra[] = $this->insert_row( array( 'vc_show_credit' => true ) );
		}

		$changed = Upgrader::get_instance()->maybe_turn_off_vc_credit( 2 );

		$this->assertSame( 7, $changed );
		$this->assertFalse( $this->data_of( $on )['vc_show_credit'] );
		$this->assertSame( 'keep me', $this->data_of( $on )['title'] );
		$this->assertSame( 'nxqa242_theme', $this->data_of( $on )['themes'] );
		$this->assertFalse( $this->data_of( $on_str )['vc_show_credit'] );
		$this->assertFalse( $this->data_of( $off )['vc_show_credit'] );
		$this->assertArrayNotHasKey( 'vc_show_credit', $this->data_of( $missing ) );
		foreach ( $extra as $id ) {
			$this->assertFalse( $this->data_of( $id )['vc_show_credit'] );
		}
		$this->assertNotEmpty( get_option( Upgrader::VC_CREDIT_OFF_OPTION ) );

		// The owner turns it on again afterwards: a second run leaves it on.
		$data                   = $this->data_of( $on );
		$data['vc_show_credit'] = true;
		Database::get_instance()->update_post( Database::$table_posts, array( 'data' => $data ), $on );

		$this->assertSame( 0, Upgrader::get_instance()->maybe_turn_off_vc_credit( 2 ) );
		$this->assertTrue( $this->data_of( $on )['vc_show_credit'] );
	}

	public function test_upgrade_on_a_site_without_notifications_only_sets_the_flag() {
		$this->assertSame( 0, Upgrader::get_instance()->maybe_turn_off_vc_credit() );
		$this->assertNotEmpty( get_option( Upgrader::VC_CREDIT_OFF_OPTION ) );
	}
}
