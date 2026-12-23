<?php
/**
 * WPML Translate action (`wp_ajax_nx-translate`): who may use it, the nonce it
 * needs, and the builder flag that shows the Translate icon.
 *
 * WPML itself is not loaded here; the class is called directly.
 *
 * @package NotificationX
 */

use NotificationX\Core\PostType;
use NotificationX\ThirdParty\WPML;

/**
 * Stops wp_safe_redirect() so the test sees where the action would go.
 */
class NX_Test_Translate_Redirect extends Exception {}

class Test_WPML_Translate_Access extends WP_UnitTestCase {

	/** @var int */
	private $nx_id;

	public function set_up() {
		parent::set_up();
		$saved       = PostType::get_instance()->save_post(
			array(
				'enabled' => false,
				'title'   => 'Translate test',
				'type'    => 'custom',
				'source'  => 'custom_notification',
				'themes'  => 'custom_theme-one',
			)
		);
		$this->nx_id = (int) $saved['nx_id'];
		add_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
	}

	public function tear_down() {
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		unset( $_GET['id'], $_REQUEST['id'], $_GET['_wpnonce'], $_REQUEST['_wpnonce'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function stop_redirect( $location ) {
		throw new NX_Test_Translate_Redirect( $location );
	}

	/**
	 * A user with the given capabilities (on top of the subscriber role).
	 */
	private function user_with( array $caps ) {
		$id   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$user = new WP_User( $id );
		foreach ( $caps as $cap ) {
			$user->add_cap( $cap );
		}
		wp_set_current_user( $id );
		return $id;
	}

	private function request( $id, $nonce = null ) {
		$_GET['id']     = (string) $id;
		$_REQUEST['id'] = (string) $id;
		if ( null !== $nonce ) {
			$_GET['_wpnonce']     = $nonce;
			$_REQUEST['_wpnonce'] = $nonce;
		}
	}

	private function is_translated() {
		$post = PostType::get_instance()->get_post( $this->nx_id );
		return ! empty( $post['is_translated'] );
	}

	/**
	 * Runs translate() and returns 'die', 'redirect:<url>' or the return value.
	 */
	private function run_translate() {
		try {
			return WPML::get_instance()->translate();
		} catch ( WPDieException $e ) {
			return 'die';
		} catch ( NX_Test_Translate_Redirect $e ) {
			return 'redirect:' . $e->getMessage();
		}
	}

	public function test_can_translate_needs_both_capabilities() {
		$wpml = WPML::get_instance();

		$this->user_with( array() );
		$this->assertFalse( $wpml->can_translate() );

		$this->user_with( array( 'edit_notificationx' ) );
		$this->assertFalse( $wpml->can_translate() );

		$this->user_with( array( 'wpml_manage_string_translation' ) );
		$this->assertFalse( $wpml->can_translate() );

		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$this->assertTrue( $wpml->can_translate() );
	}

	public function test_builder_configs_hides_the_icon_without_the_rights() {
		$this->user_with( array( 'read_notificationx' ) );
		$tabs = WPML::get_instance()->builder_configs( array() );

		$this->assertFalse( $tabs['can_translate'] );
		$this->assertArrayNotHasKey( 'translate_nonce', $tabs );
	}

	public function test_builder_configs_sends_a_nonce_to_users_who_may_translate() {
		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$tabs = WPML::get_instance()->builder_configs( array( 'other' => 1 ) );

		$this->assertTrue( $tabs['can_translate'] );
		$this->assertSame( 1, $tabs['other'] );
		$this->assertSame( 1, wp_verify_nonce( $tabs['translate_nonce'], WPML::TRANSLATE_NONCE_ACTION ) );
	}

	public function test_translate_stops_without_the_rights() {
		$this->user_with( array( 'read_notificationx' ) );
		$this->request( $this->nx_id, wp_create_nonce( WPML::TRANSLATE_NONCE_ACTION ) );

		$this->assertSame( 'die', $this->run_translate() );
		$this->assertFalse( $this->is_translated() );
	}

	public function test_translate_stops_with_only_one_of_the_two_capabilities() {
		foreach ( array( 'edit_notificationx', 'wpml_manage_string_translation' ) as $cap ) {
			$this->user_with( array( $cap ) );
			$this->request( $this->nx_id, wp_create_nonce( WPML::TRANSLATE_NONCE_ACTION ) );

			$this->assertSame( 'die', $this->run_translate(), $cap );
			$this->assertFalse( $this->is_translated(), $cap );
		}
	}

	public function test_translate_stops_without_a_nonce() {
		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$this->request( $this->nx_id );

		$this->assertSame( 'die', $this->run_translate() );
		$this->assertFalse( $this->is_translated() );
	}

	public function test_translate_stops_with_a_nonce_for_another_action() {
		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$this->request( $this->nx_id, wp_create_nonce( 'another-action' ) );

		$this->assertSame( 'die', $this->run_translate() );
		$this->assertFalse( $this->is_translated() );
	}

	public function test_translate_marks_the_notification_with_rights_and_nonce() {
		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$this->request( $this->nx_id, wp_create_nonce( WPML::TRANSLATE_NONCE_ACTION ) );

		$result = $this->run_translate();

		$this->assertStringStartsWith( 'redirect:', $result );
		$this->assertStringContainsString( 'page=wpml-string-translation', $result );
		$this->assertStringContainsString( 'context=notificationx-' . $this->nx_id, $result );
		$this->assertTrue( $this->is_translated() );
	}

	public function test_translate_with_an_unknown_id_changes_nothing() {
		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$this->request( $this->nx_id + 100000, wp_create_nonce( WPML::TRANSLATE_NONCE_ACTION ) );

		$this->assertInstanceOf( WP_Error::class, $this->run_translate() );
		$this->assertFalse( $this->is_translated() );
	}

	public function test_translate_without_an_id_changes_nothing() {
		$this->user_with( array( 'edit_notificationx', 'wpml_manage_string_translation' ) );
		$_GET['_wpnonce']     = wp_create_nonce( WPML::TRANSLATE_NONCE_ACTION );
		$_REQUEST['_wpnonce'] = $_GET['_wpnonce'];

		$this->assertInstanceOf( WP_Error::class, $this->run_translate() );
		$this->assertFalse( $this->is_translated() );
	}
}
