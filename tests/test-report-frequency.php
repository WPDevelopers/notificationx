<?php
/**
 * Report frequency moved to Pro (#242, G-7.2).
 *
 * Free sends the weekly email report. The daily and monthly reports (their
 * date ranges and cron schedules) are NotificationX Pro's: Pro's ReportEmail
 * overrides supported_frequency(), report_dates() and schedules_cron().
 * Without Pro a saved daily or monthly frequency is kept but not used.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Reports\ReportEmail;
use NotificationX\Admin\Settings;

/**
 * Records the frequency get_data() is asked for.
 */
class NXQA242_Report_Email_Spy extends ReportEmail {
	public $asked = array();
	public $dates_for = array();

	public function get_data( $frequency = 'nx_weekly' ) {
		$this->asked[] = $frequency;
		return array();
	}

	protected function report_dates( $frequency ) {
		$this->dates_for[] = $frequency;
		return parent::report_dates( $frequency );
	}

	public function dates_through_get_data( $frequency ) {
		return ReportEmail::get_data( $frequency );
	}
}

class Test_Report_Frequency extends WP_UnitTestCase {

	protected function spy() {
		$reflection = new ReflectionClass( NXQA242_Report_Email_Spy::class );
		return $reflection->newInstanceWithoutConstructor();
	}

	public function test_free_sends_only_the_weekly_report() {
		$report = ReportEmail::get_instance();
		foreach ( array( 'nx_daily', 'nx_weekly', 'nx_monthly', 'something-else', '' ) as $asked ) {
			$this->assertSame( 'nx_weekly', $report->supported_frequency( $asked ), $asked );
		}
	}

	public function test_a_saved_daily_or_monthly_frequency_is_kept_but_not_used() {
		$settings = Settings::get_instance();
		$before   = $settings->get( 'settings.reporting_frequency', 'nx_weekly' );
		$settings->set( 'settings.reporting_frequency', 'nx_monthly' );

		$this->assertSame( 'nx_weekly', ReportEmail::get_instance()->reporting_frequency() );
		$this->assertSame( 'nx_monthly', $settings->get( 'settings.reporting_frequency' ), 'The saved value is not changed.' );

		$settings->set( 'settings.reporting_frequency', $before );
	}

	public function test_free_registers_only_the_weekly_schedule() {
		$schedules = ReportEmail::get_instance()->schedules_cron( array() );

		$this->assertArrayHasKey( 'nx_weekly', $schedules );
		$this->assertArrayNotHasKey( 'nx_daily', $schedules );
		$this->assertArrayNotHasKey( 'nx_monthly', $schedules );
	}

	public function test_a_daily_send_request_sends_the_weekly_report() {
		$spy = $this->spy();

		$result = $spy->send_email_weekly( 'nx_daily', true, 'nxqa242@example.org' );

		$this->assertSame( array( 'nx_weekly' ), $spy->asked );
		$this->assertWPError( $result, 'No stats in the test site, so nothing is mailed.' );
	}

	public function test_get_data_asks_for_the_weekly_ranges() {
		$spy = $this->spy();

		$spy->dates_through_get_data( 'nx_monthly' );

		$this->assertSame( array( 'nx_weekly' ), $spy->dates_for );
	}

	public function test_the_weekly_ranges_are_unchanged() {
		$report = ReportEmail::get_instance();
		$method = new ReflectionMethod( ReportEmail::class, 'report_dates' );
		$method->setAccessible( true );

		$dates = $method->invoke( $report, 'nx_weekly' );

		$this->assertSame( $report->create_date( '-7days' ), $dates['start_date'] );
		$this->assertSame( $report->create_date( 'last day' ), $dates['end_date'] );
		$this->assertSame( $report->create_date( '-14days' ), $dates['previous_start_date'] );
		$this->assertSame( $report->create_date( '-7days' ), $dates['previous_end_date'] );
		$this->assertSame( $dates['end_date'], $dates['to_date'] );
	}

	/**
	 * Reporting fields by name, from the settings form.
	 *
	 * @return array[]
	 */
	protected function reporting_fields() {
		$form  = json_decode( wp_json_encode( Settings::get_instance()->settings_form() ), true );
		$found = array();
		$walk  = function ( $node ) use ( &$walk, &$found ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( isset( $node['name'], $node['type'] ) && is_string( $node['name'] ) && 0 === strpos( $node['name'], 'reporting_' ) ) {
				$found[ $node['name'] ] = $node;
			}
			foreach ( $node as $child ) {
				$walk( $child );
			}
		};
		$walk( $form );
		return $found;
	}

	public function test_free_alone_locks_the_frequency_and_shows_the_day_for_weekly() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		$fields = $this->reporting_fields();

		$this->assertArrayHasKey( 'reporting_frequency', $fields, 'Still offered, locked.' );
		$this->assertTrue( ! empty( $fields['reporting_frequency']['is_pro'] ) );
		$this->assertArrayNotHasKey( 'reporting_monthly_help_text', $fields, 'No monthly note: the weekly report is sent.' );
		$this->assertArrayHasKey( 'reporting_day', $fields );
		$this->assertStringNotContainsString( 'reporting_frequency', wp_json_encode( $fields['reporting_day']['rules'] ), 'The day picker no longer depends on the frequency.' );
		$this->assertStringContainsString( 'disable_reporting', wp_json_encode( $fields['reporting_day']['rules'] ) );
	}

	public function test_free_alone_says_a_saved_daily_or_monthly_frequency_is_not_used() {
		$settings = Settings::get_instance();
		$before   = $settings->get( 'settings.reporting_frequency', 'nx_weekly' );
		$note     = 'Daily and monthly reports need NotificationX Pro. The weekly report is sent until Pro is active.';

		try {
			foreach ( array( 'nx_daily', 'nx_monthly' ) as $frequency ) {
				$settings->set( 'settings.reporting_frequency', $frequency );
				$fields = $this->reporting_fields();
				// A locked field shows its help; its description is hidden.
				$this->assertSame( $note, $fields['reporting_frequency']['help'] ?? null, $frequency );
				$this->assertArrayNotHasKey( 'description', $fields['reporting_frequency'], $frequency );
			}

			foreach ( array( 'nx_weekly', '', 'something-else' ) as $frequency ) {
				$settings->set( 'settings.reporting_frequency', $frequency );
				$fields = $this->reporting_fields();
				$this->assertArrayNotHasKey( 'help', $fields['reporting_frequency'], "'$frequency': nothing to explain." );
			}
		} finally {
			$settings->set( 'settings.reporting_frequency', $before );
		}
	}

	/**
	 * A Pro that does not answer `report_frequency` (an older Pro) gets no
	 * frequency field; a Pro that answers gets the fields as before.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_fields_follow_its_answer() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}

		$fields = $this->reporting_fields();
		$this->assertArrayNotHasKey( 'reporting_frequency', $fields, 'Older Pro: frequency hidden.' );
		$this->assertArrayHasKey( 'reporting_day', $fields );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'report_frequency' === $feature ? true : $supported;
			},
			10,
			2
		);
		$fields = $this->reporting_fields();
		$this->assertArrayHasKey( 'reporting_frequency', $fields, 'Pro that sends them: frequency shown.' );
		$this->assertArrayHasKey( 'reporting_monthly_help_text', $fields );
		Settings::get_instance()->set( 'settings.reporting_frequency', 'nx_monthly' );
		$fields = $this->reporting_fields();
		$this->assertArrayNotHasKey( 'help', $fields['reporting_frequency'], 'Pro that sends them: no "needs Pro" note.' );
		$this->assertStringContainsString( 'reporting_frequency', wp_json_encode( $fields['reporting_day']['rules'] ), 'Day picker only for weekly, as before.' );
	}

	/**
	 * Free alone with a saved daily frequency: the next admin load clears the
	 * daily and monthly events and schedules the weekly report.
	 */
	public function test_free_alone_replaces_leftover_events_with_the_weekly_report() {
		$settings = Settings::get_instance();
		$before   = $settings->get( 'settings.reporting_frequency', 'nx_weekly' );
		$settings->set( 'settings.reporting_frequency', 'nx_daily' );
		wp_clear_scheduled_hook( 'weekly_email_reporting' );
		wp_schedule_event( time() + 3600, 'daily', 'daily_email_reporting' );
		wp_schedule_event( time() + 3600, 'daily', 'monthly_email_reporting' );

		ReportEmail::get_instance()->mail_report_activation();

		$this->assertFalse( wp_next_scheduled( 'daily_email_reporting' ) );
		$this->assertFalse( wp_next_scheduled( 'monthly_email_reporting' ) );
		$this->assertNotFalse( wp_next_scheduled( 'weekly_email_reporting' ) );
		wp_clear_scheduled_hook( 'weekly_email_reporting' );
		$settings->set( 'settings.reporting_frequency', $before );
	}

	public function test_free_has_no_daily_or_monthly_report_code_left() {
		$code = file_get_contents( dirname( __DIR__ ) . '/includes/Admin/Reports/ReportEmail.php' );

		$this->assertSame( 0, substr_count( $code, "'nx_daily'" ) );
		$this->assertSame( 0, substr_count( $code, "'nx_monthly'" ) );
	}
}
