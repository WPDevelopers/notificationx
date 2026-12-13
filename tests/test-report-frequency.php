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

	public function test_free_has_no_daily_or_monthly_report_code_left() {
		$code = file_get_contents( dirname( __DIR__ ) . '/includes/Admin/Reports/ReportEmail.php' );

		$this->assertSame( 0, substr_count( $code, "'nx_daily'" ) );
		$this->assertSame( 0, substr_count( $code, "'nx_monthly'" ) );
	}
}
