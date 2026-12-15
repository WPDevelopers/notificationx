<?php
/**
 * The "update NotificationX Pro" notice for a Pro that predates the Pro
 * feature gate (Admin::pro_misses_gate()): Pro is active but nothing answers
 * `nx_pro_supports`, so the features moved to Pro stop working. No version
 * number decides it.
 *
 * A Pro is simulated by defining its main class (and version constant), which
 * cannot be undone, so those cases run in their own process.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Admin;

class Test_Older_Pro_Notice extends WP_UnitTestCase {

	private function notice_as( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		if ( 'administrator' === $role && is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$admin = ( new ReflectionClass( Admin::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$admin->pro_version_notice();
		return ob_get_clean();
	}

	private function simulate_pro( $version ) {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		if ( null !== $version && ! defined( 'NOTIFICATIONX_PRO_VERSION' ) ) {
			define( 'NOTIFICATIONX_PRO_VERSION', $version );
		}
	}

	private function answer_the_gate() {
		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'bar_schedule' === $feature ? true : $supported;
			},
			10,
			2
		);
	}

	public function test_free_alone_never_misses_the_gate() {
		if ( class_exists( '\NotificationXPro\NotificationX' ) ) {
			$this->markTestSkipped( 'NotificationX Pro is loaded in this test run.' );
		}
		$this->assertFalse( Admin::pro_misses_gate() );
		$this->answer_the_gate();
		$this->assertFalse( Admin::pro_misses_gate() );
	}

	public function test_free_alone_shows_no_notice() {
		if ( class_exists( '\NotificationXPro\NotificationX' ) ) {
			$this->markTestSkipped( 'NotificationX Pro is loaded in this test run.' );
		}
		$this->assertSame( '', $this->notice_as( 'administrator' ) );
	}

	/**
	 * A Pro at or above MIN_PRO_VERSION that does not answer the gate.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_without_the_gate_gets_the_notice_without_a_version() {
		$this->simulate_pro( Admin::MIN_PRO_VERSION );
		$this->assertFalse( Admin::pro_needs_update(), 'The version check alone would not show it.' );
		$this->assertTrue( Admin::pro_misses_gate() );

		$this->assertSame( '', $this->notice_as( 'editor' ), 'Hidden from users who cannot update plugins.' );

		$html = $this->notice_as( 'administrator' );
		$this->assertStringContainsString( 'nx-pro-version-notice', $html );
		$this->assertStringContainsString( '<p>NotificationX Pro needs a compatibility update. <a href=', $html );
		$this->assertStringNotContainsString( 'Please update to the v', $html, 'No version: this Pro already meets MIN_PRO_VERSION.' );
		$this->assertStringContainsString( 'plugins.php', $html );
		$this->assertStringNotContainsString( 'is-dismissible', $html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_that_answers_the_gate_gets_no_notice() {
		$this->simulate_pro( Admin::MIN_PRO_VERSION );
		$this->answer_the_gate();

		$this->assertFalse( Admin::pro_misses_gate() );
		$this->assertSame( '', $this->notice_as( 'administrator' ) );
	}

	/**
	 * A Pro whose version is unknown is judged by the gate alone.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_with_no_version_constant_is_judged_by_the_gate() {
		$this->simulate_pro( null );
		$this->assertFalse( Admin::pro_needs_update() );
		$this->assertTrue( Admin::pro_misses_gate() );
		$this->assertStringContainsString( 'NotificationX Pro needs a compatibility update.', $this->notice_as( 'administrator' ) );

		$this->answer_the_gate();
		$this->assertSame( '', $this->notice_as( 'administrator' ) );
	}

	/**
	 * Below MIN_PRO_VERSION the notice keeps its text with the version, whether
	 * or not something answers the gate.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_below_the_minimum_keeps_the_versioned_text() {
		$this->simulate_pro( '3.2.2' );
		$this->answer_the_gate();

		$html = $this->notice_as( 'administrator' );
		$this->assertStringContainsString( 'Please update to the v' . Admin::MIN_PRO_VERSION . ' or later version.', $html );
	}

	/**
	 * Below MIN_PRO_VERSION and without the gate: the versioned text wins.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_below_the_minimum_without_the_gate_keeps_the_versioned_text() {
		$this->simulate_pro( '3.2.2' );
		$this->assertTrue( Admin::pro_misses_gate() );

		$html = $this->notice_as( 'administrator' );
		$this->assertStringContainsString( 'Please update to the v' . Admin::MIN_PRO_VERSION . ' or later version.', $html );
		$this->assertSame( 1, substr_count( $html, 'nx-pro-version-notice' ), 'One notice, not two.' );
	}
}
