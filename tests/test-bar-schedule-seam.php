<?php
/**
 * Notification Bar schedule moved to Pro (#242, G-5.4).
 *
 * Free keeps the hook point: show_on_exclude() asks schedule_excludes(),
 * which in free always answers "not excluded", so free alone shows a bar
 * whatever its saved schedule. Pro's mirror class overrides
 * schedule_excludes() with the real check. Saved schedule values are kept.
 *
 * @package Notificationx
 */

use NotificationX\Types\NotificationBar;

class Test_Bar_Schedule_Seam extends WP_UnitTestCase {

	protected function scheduled_bar() {
		return array(
			'nx_id'            => 4242,
			'type'             => 'notification_bar',
			'source'           => 'press_bar',
			'schedule_type'    => 'custom',
			'custom_schedule'  => array( 'startDate' => '2020-01-01', 'endDate' => '2020-01-02' ),
			'custom_from_time' => '09:00',
			'custom_to_time'   => '17:00',
		);
	}

	public function test_free_alone_never_hides_a_bar_for_its_schedule() {
		$bar = NotificationBar::get_instance();

		$this->assertFalse( $bar->schedule_excludes( $this->scheduled_bar() ) );
		$this->assertFalse( $bar->show_on_exclude( false, $this->scheduled_bar() ) );
		$daily = array(
			'nx_id'           => 4243,
			'schedule_type'   => 'daily',
			'daily_from_time' => '00:00',
			'daily_to_time'   => '00:01',
		);
		$this->assertFalse( $bar->show_on_exclude( false, $daily ) );
	}

	public function test_an_override_decides_like_pro_does() {
		$pro_like = new class() extends NotificationBar {
			public function schedule_excludes( $settings, $now = null ) {
				return 'custom' === ( $settings['schedule_type'] ?? '' );
			}
		};

		$this->assertTrue( $pro_like->show_on_exclude( false, $this->scheduled_bar() ) );
		$this->assertFalse( $pro_like->show_on_exclude( false, array( 'nx_id' => 4244 ) ) );
	}

	public function test_bar_reappearance_still_works_in_free() {
		$_COOKIE['nx_bar_4245'] = 'shown';
		$hidden = NotificationBar::get_instance()->show_on_exclude( false, array( 'nx_id' => 4245, 'bar_reappearance' => 'dont_show_welcomebar' ) );
		unset( $_COOKIE['nx_bar_4245'] );

		$this->assertTrue( $hidden );
	}
}
