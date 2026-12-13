<?php
/**
 * Role Management moved to Pro (#242, G-6).
 *
 * Free keeps the capability runtime (administrators hold the four
 * NotificationX capabilities; each edit / analytics capability also grants
 * read_notificationx), built from a fixed map. Choosing which other roles
 * hold them, and writing that into the WordPress roles, is NotificationX
 * Pro's. Free keeps the four settings and Settings::get_role_map(), which
 * Pro calls.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Settings;
use NotificationX\Core\WPDRoleManagement;

class Test_Role_Management_Runtime extends WP_UnitTestCase {

	const CAPS = array( 'read_notificationx', 'edit_notificationx', 'edit_notificationx_settings', 'read_notificationx_analytics' );

	public function tear_down() {
		$editor = get_role( 'editor' );
		foreach ( self::CAPS as $cap ) {
			$editor->remove_cap( $cap );
		}
		parent::tear_down();
	}

	public function test_the_fixed_map_is_what_the_settings_gave_by_default() {
		$this->assertSame( Settings::get_instance()->get_role_map( Settings::get_instance()->get_selected_roles( array() ) ), WPDRoleManagement::fixed_cap_map() );
	}

	public function test_administrators_hold_every_capability() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		foreach ( self::CAPS as $cap ) {
			$this->assertTrue( user_can( $admin, $cap ), $cap );
		}
	}

	public function test_a_role_without_the_capabilities_is_denied() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		foreach ( self::CAPS as $cap ) {
			$this->assertFalse( user_can( $editor, $cap ), $cap );
		}
	}

	/**
	 * A role granted "create" earlier (stored in the WordPress role) keeps it,
	 * and the dependency map still gives it read_notificationx.
	 */
	public function test_a_role_granted_earlier_keeps_access_with_the_dependency() {
		get_role( 'editor' )->add_cap( 'edit_notificationx' );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertTrue( user_can( $editor, 'edit_notificationx' ) );
		$this->assertTrue( user_can( $editor, 'read_notificationx' ), 'Mapped from edit_notificationx.' );
		$this->assertFalse( user_can( $editor, 'edit_notificationx_settings' ) );
	}

	public function test_edit_needs_read_through_map_meta_cap() {
		$this->assertContains( 'read_notificationx', map_meta_cap( 'edit_notificationx', 1 ) );
		$this->assertContains( 'read_notificationx', map_meta_cap( 'read_notificationx_analytics', 1 ) );
	}

	public function test_saved_role_settings_grant_nothing_at_runtime() {
		$settings = Settings::get_instance();
		$before   = $settings->get( 'settings.notification_roles', array() );
		$settings->set( 'settings.notification_roles', array( 'editor' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertFalse( user_can( $editor, 'edit_notificationx' ) );

		$settings->set( 'settings.notification_roles', $before );
	}

	/**
	 * Writing the chosen roles is NotificationX Pro's: on free alone,
	 * `wpd_add_cap` (which Pro fires on settings save) changes no role.
	 */
	public function test_free_alone_writes_no_role_capabilities() {
		$map                                = WPDRoleManagement::fixed_cap_map();
		$map['edit_notificationx']['roles'] = array( 'administrator', 'editor' );
		get_role( 'author' )->add_cap( 'read_notificationx' );

		do_action( 'wpd_add_cap', $map );

		$this->assertFalse( get_role( 'editor' )->has_cap( 'edit_notificationx' ), 'Nothing added.' );
		$this->assertTrue( get_role( 'author' )->has_cap( 'read_notificationx' ), 'Nothing removed.' );
		$this->assertFalse( method_exists( WPDRoleManagement::class, 'add_role_caps' ) );
		get_role( 'author' )->remove_cap( 'read_notificationx' );
	}
}
