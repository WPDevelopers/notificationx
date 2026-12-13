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

use NotificationX\Admin\ImportExport;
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

	protected function has_role_section() {
		$form = json_decode( wp_json_encode( Settings::get_instance()->settings_form() ), true );
		$walk = function ( $node ) use ( &$walk ) {
			if ( ! is_array( $node ) ) {
				return false;
			}
			if ( isset( $node['name'], $node['type'] ) && 'role_management' === $node['name'] && 'section' === $node['type'] ) {
				return true;
			}
			foreach ( $node as $child ) {
				if ( $walk( $child ) ) {
					return true;
				}
			}
			return false;
		};
		return $walk( $form );
	}

	public function test_free_alone_shows_the_section_locked() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		$this->assertTrue( $this->has_role_section() );
		$this->assertStringContainsString( '"notification_roles"', wp_json_encode( Settings::get_instance()->settings_form() ) );
	}

	/**
	 * A Pro that does not answer `role_management` (an older Pro) gets no
	 * Role Management section; a Pro that answers gets it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_section_follows_its_answer() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}

		$this->assertFalse( $this->has_role_section(), 'Older Pro: hidden.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'role_management' === $feature ? true : $supported;
			},
			10,
			2
		);
		$this->assertTrue( $this->has_role_section(), 'Pro that applies it: shown.' );
	}

	/**
	 * With a Pro that does not write the roles (an older Pro), the section is
	 * hidden; a direct post of the role settings, even by a user who can
	 * delete users, keeps the stored values. A Pro that writes them saves the
	 * posted values as before.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_an_older_pro_a_direct_post_keeps_the_stored_roles() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( current_user_can( 'delete_users' ) );
		$settings = Settings::get_instance();
		$settings->set( 'settings.notification_roles', array( 'administrator' ) );
		$posted                                     = (array) $settings->get( 'settings', array() );
		$posted['notification_roles']               = array( 'editor' );
		$posted['custom_notification_import_limit'] = 77;
		$this->assertNotEquals( 77, $settings->get( 'settings.custom_notification_import_limit' ) );

		$settings->save_settings( $posted );
		$this->assertSame( 77, $settings->get( 'settings.custom_notification_import_limit' ), 'Older Pro: the save ran and stored a non-role setting.' );
		$this->assertSame( array( 'administrator' ), array_values( (array) $settings->get( 'settings.notification_roles' ) ), 'Older Pro: stored value kept.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'role_management' === $feature ? true : $supported;
			},
			10,
			2
		);
		$settings->save_settings( $posted );
		$this->assertSame( array( 'administrator', 'editor' ), array_values( (array) $settings->get( 'settings.notification_roles' ) ), 'Pro that writes them: saved as posted.' );
	}

	/**
	 * Settings reset with an older Pro: the reset clears the other settings
	 * but keeps the stored role settings. With a Pro that writes the roles the
	 * reset clears them, as before.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_an_older_pro_a_settings_reset_keeps_the_stored_roles() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( current_user_can( 'delete_users' ) );
		$settings = Settings::get_instance();
		$settings->set( 'settings.notification_roles', array( 'administrator', 'editor' ) );
		$settings->set( 'settings.custom_notification_import_limit', 77 );
		$this->assertSame( 77, $settings->get( 'settings.custom_notification_import_limit' ) );

		$settings->save_settings( array( 'delete_settings' => true ) );
		$this->assertFalse( $settings->get( 'settings.custom_notification_import_limit' ), 'Older Pro: the reset ran and cleared a non-role setting.' );
		$this->assertSame( array( 'administrator', 'editor' ), array_values( (array) $settings->get( 'settings.notification_roles' ) ), 'Older Pro: stored value kept.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'role_management' === $feature ? true : $supported;
			},
			10,
			2
		);
		$settings->save_settings( array( 'delete_settings' => true ) );
		$this->assertFalse( $settings->get( 'settings.notification_roles' ), 'Pro that writes them: the reset clears them.' );
	}

	/**
	 * Settings import with an older Pro: the imported role settings are not
	 * stored, the stored ones are kept. With a Pro that writes the roles the
	 * imported values are saved, as before.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_an_older_pro_a_settings_import_keeps_the_stored_roles() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( current_user_can( 'delete_users' ) );
		$settings = Settings::get_instance();
		$settings->set( 'settings.notification_roles', array( 'administrator' ) );

		$imported                                     = (array) $settings->get( 'settings', array() );
		$imported['notification_roles']               = array( 'editor' );
		$imported['custom_notification_import_limit'] = 77;
		$request                                      = new WP_REST_Request( 'POST', '/notificationx/v1/import' );
		$request->set_param( 'import', wp_json_encode( array( 'settings' => $imported ) ) );

		$this->assertNotEquals( 77, $settings->get( 'settings.custom_notification_import_limit' ) );

		$result = ImportExport::get_instance()->import( $request );
		$this->assertSame( 'success', $result['status'] );
		$this->assertSame( 77, $settings->get( 'settings.custom_notification_import_limit' ), 'Older Pro: the import ran and stored a non-role setting.' );
		$this->assertSame( array( 'administrator' ), array_values( (array) $settings->get( 'settings.notification_roles' ) ), 'Older Pro: stored value kept.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'role_management' === $feature ? true : $supported;
			},
			10,
			2
		);
		$result = ImportExport::get_instance()->import( $request );
		$this->assertSame( 'success', $result['status'] );
		$this->assertSame( array( 'administrator', 'editor' ), array_values( (array) $settings->get( 'settings.notification_roles' ) ), 'Pro that writes them: saved as imported.' );
	}
}
