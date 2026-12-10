<?php
/**
 * Setup Wizard usage-data consent (issue #242, G-13).
 *
 * Sharing usage data is a site-wide choice, so only a user who can manage
 * the site (manage_options) may make it: the wizard's opt-in request is
 * refused for anyone else, and the admin app is told whether to offer the
 * choice at all (`can_share_usage`).
 *
 * @package Notificationx
 */

use NotificationX\Admin\PluginInsights;
use NotificationX\Core\SetupWizard;

/**
 * @group insights
 */
class Test_Setup_Wizard_Consent extends WP_UnitTestCase {

	/**
	 * The PluginInsights instance from before the test, put back afterwards.
	 *
	 * @var PluginInsights|null
	 */
	protected $saved_insights;

	public function setUp(): void {
		parent::setUp();
		$this->saved_insights = $this->insights_property()->getValue();
		$this->reset_state();
		// The opt-in sends the data at once; nothing may leave the test run.
		add_filter( 'pre_http_request', [ $this, 'block_http' ] );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', [ $this, 'block_http' ] );
		$this->reset_state();
		$this->insights_property()->setValue( null, $this->saved_insights );
		wp_clear_scheduled_hook( 'put_do_weekly_action' );
		parent::tearDown();
	}

	public function block_http() {
		return [ 'response' => [ 'code' => 200 ], 'body' => '{}' ];
	}

	protected function reset_state() {
		delete_option( 'wpins_allow_tracking' );
		delete_option( 'wpins_block_notice' );
		$this->insights_property()->setValue( null, null );
	}

	protected function insights_property() {
		$property = new ReflectionProperty( PluginInsights::class, '_instance' );
		$property->setAccessible( true );
		return $property;
	}

	/**
	 * A user who can use NotificationX and change its settings, but cannot
	 * manage the site.
	 *
	 * @return int
	 */
	protected function nx_manager_without_manage_options() {
		$user_id = self::factory()->user->create( [ 'role' => 'editor' ] );
		$user    = new WP_User( $user_id );
		$user->add_cap( 'read_notificationx' );
		$user->add_cap( 'edit_notificationx_settings' );
		$this->assertFalse( user_can( $user_id, 'manage_options' ) );
		return $user_id;
	}

	protected function consent_recorded() {
		$allow = get_option( 'wpins_allow_tracking' );
		return is_array( $allow ) && isset( $allow['notificationx'] );
	}

	public function test_user_without_manage_options_cannot_opt_the_site_in() {
		wp_set_current_user( $this->nx_manager_without_manage_options() );

		$this->assertFalse( SetupWizard::get_instance()->optin_tracking() );
		$this->assertFalse( $this->consent_recorded() );
	}

	public function test_wizard_opt_in_request_is_refused_without_manage_options() {
		wp_set_current_user( $this->nx_manager_without_manage_options() );

		SetupWizard::get_instance()->handle_actions( null, [ 'action' => 'setup_wizard_optin' ] );

		$this->assertFalse( $this->consent_recorded() );
	}

	/**
	 * End to end through the REST route: a user who may change NotificationX
	 * settings (so the route itself lets them in) still cannot opt the site in.
	 */
	public function test_rest_opt_in_is_refused_without_manage_options() {
		wp_set_current_user( $this->nx_manager_without_manage_options() );

		$request = new WP_REST_Request( 'POST', '/notificationx/v1/miscellaneous' );
		$request->set_body_params( [ 'action' => 'setup_wizard_optin' ] );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $this->consent_recorded() );
	}

	public function test_rest_opt_in_works_for_an_administrator() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$request = new WP_REST_Request( 'POST', '/notificationx/v1/miscellaneous' );
		$request->set_body_params( [ 'action' => 'setup_wizard_optin' ] );
		rest_do_request( $request );

		$this->assertTrue( $this->consent_recorded() );
	}

	public function test_administrator_can_opt_the_site_in() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->assertTrue( SetupWizard::get_instance()->optin_tracking() );
		$this->assertTrue( $this->consent_recorded() );
	}

	public function test_admin_app_is_told_who_may_share_usage_data() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$context = SetupWizard::get_instance()->add_status_to_context( [] );
		$this->assertTrue( $context['can_share_usage'] );

		wp_set_current_user( $this->nx_manager_without_manage_options() );
		$context = SetupWizard::get_instance()->add_status_to_context( [] );
		$this->assertFalse( $context['can_share_usage'] );
	}
}
