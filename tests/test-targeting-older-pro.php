<?php
/**
 * Country and user-role targeting with a NotificationX Pro that does not
 * apply it (an older Pro: it does not answer `targeting` on nx_pro_supports):
 * fail closed. A notification that carries a saved restriction is not shown;
 * one without a restriction shows as before. Free alone and a Pro that
 * applies targeting are not changed by this.
 *
 * A Pro is simulated by defining its main class, which cannot be undone, so
 * those cases run in their own process.
 *
 * @package NotificationX
 */

use NotificationX\Core\Targeting;

class Test_Targeting_Older_Pro extends WP_UnitTestCase {

	private function excluded( $settings, $already = false ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's own hook.
		return (bool) apply_filters( 'nx_show_on_exclude', $already, $settings );
	}

	private function simulate_pro() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
	}

	public function restricted_settings() {
		return array(
			'one role'                   => array( array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'administrator' ) ) ),
			'logged-out visitors only'   => array( array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'guest' ) ) ),
			'one country (object)'       => array( array( 'source' => 'press_bar', 'country_targeting' => array( array( 'value' => 'US', 'label' => 'United States' ) ) ) ),
			'one country (plain string)' => array( array( 'source' => 'press_bar', 'country_targeting' => array( 'bd' ) ) ),
			'role and all countries'     => array( array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'editor' ), 'country_targeting' => array( array( 'value' => 'ALL', 'label' => 'All' ) ) ) ),
		);
	}

	public function unrestricted_settings() {
		return array(
			'nothing saved'           => array( array( 'source' => 'press_bar' ) ),
			'all users'               => array( array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'all_users' ) ) ),
			'all users and a role'    => array( array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'all_users', 'editor' ) ) ),
			'all countries'           => array( array( 'source' => 'press_bar', 'country_targeting' => array( array( 'value' => 'ALL', 'label' => 'All' ) ) ) ),
			'empty lists'             => array( array( 'source' => 'press_bar', 'targeting_user_roles' => array(), 'country_targeting' => array() ) ),
		);
	}

	/**
	 * @dataProvider restricted_settings
	 */
	public function test_restrictions_are_recognised( $settings ) {
		$this->assertTrue( Targeting::has_restriction( $settings ) );
	}

	/**
	 * @dataProvider unrestricted_settings
	 */
	public function test_no_restriction_is_recognised( $settings ) {
		$this->assertFalse( Targeting::has_restriction( $settings ) );
	}

	/**
	 * @dataProvider restricted_settings
	 */
	public function test_free_alone_still_shows_a_restricted_notification( $settings ) {
		if ( class_exists( '\NotificationXPro\NotificationX' ) ) {
			$this->markTestSkipped( 'NotificationX Pro is loaded in this test run.' );
		}
		$this->assertFalse( $this->excluded( $settings ), 'Free alone ignores the locked Targeting section, as before.' );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_without_targeting_hides_restricted_notifications_only() {
		$this->simulate_pro();
		foreach ( $this->restricted_settings() as $name => $args ) {
			$this->assertTrue( $this->excluded( $args[0] ), "Restricted ($name): not shown." );
		}
		foreach ( $this->unrestricted_settings() as $name => $args ) {
			$this->assertFalse( $this->excluded( $args[0] ), "No restriction ($name): shown as before." );
		}
		$this->assertTrue( $this->excluded( array( 'source' => 'press_bar' ), true ), 'An earlier exclusion stays.' );
	}

	/**
	 * Visitor state does not matter: an administrator does not see an
	 * administrator-only notification either, since nothing can check it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_without_targeting_hides_it_from_every_visitor() {
		$this->simulate_pro();
		$settings = array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'administrator' ) );
		wp_set_current_user( 0 );
		$this->assertTrue( $this->excluded( $settings ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( $this->excluded( $settings ) );
	}

	/**
	 * A Pro that applies targeting checks it itself; free's fail-closed check
	 * stays out of the way.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_that_applies_targeting_is_not_changed() {
		$this->simulate_pro();
		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'targeting' === $feature ? true : $supported;
			},
			10,
			2
		);
		foreach ( $this->restricted_settings() as $name => $args ) {
			$this->assertFalse( Targeting::get_instance()->exclude_restricted_without_pro_targeting( false, $args[0] ), "Left to Pro ($name)." );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_saved_values_are_not_changed() {
		$this->simulate_pro();
		$settings = array( 'source' => 'press_bar', 'targeting_user_roles' => array( 'administrator' ), 'country_targeting' => array( 'US' ) );
		$copy     = $settings;
		$this->excluded( $settings );
		$this->assertSame( $copy, $settings );
	}
}
