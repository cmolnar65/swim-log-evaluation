<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Admin_Health_Summary;
require_once dirname( __DIR__ ) . '/admin/class-admin-health-summary.php';

final class HealthSummaryTest extends TestCase {
	public function test_default_range_includes_today_and_prior_twenty_nine_days() {
		$this->assertSame( array( 'start' => '2026-10-03', 'end' => '2026-11-01' ), Admin_Health_Summary::default_range( '2026-11-01' ) );
	}

	public function test_selected_range_is_strict_and_bounded_to_366_inclusive_days() {
		$this->assertSame( array( 'start' => '2025-11-01', 'end' => '2026-11-01' ), Admin_Health_Summary::valid_range( '2025-11-01', '2026-11-01' ) );
		foreach ( array( array( '2026-02-30', '2026-03-01' ), array( '2026-11-02', '2026-11-01' ), array( '2025-10-31', '2026-11-01' ), array( array(), '2026-11-01' ) ) as $range ) {
			$this->assertFalse( Admin_Health_Summary::valid_range( ...$range ) );
		}
	}

	public function test_report_keeps_daily_sources_and_workout_average_heart_rates_distinct() {
		$data = array( 'days' => array(
			array( 'date' => '2026-11-01',
				'readings' => array(
					array( 'category' => 'blood_pressure', 'source' => 'iHealth', 'time_utc' => '2026-11-01T14:05:00Z', 'values' => array( 'systolic' => array( 'value' => 121 ), 'diastolic' => array( 'value' => 78 ) ) ),
					array( 'category' => 'weight', 'source' => 'Garmin', 'time_utc' => '2026-11-01T15:00:00Z', 'values' => array( 'weight' => array( 'value' => 80, 'unit' => 'kg' ) ) ),
					array( 'category' => 'spo2', 'source' => 'Garmin', 'time_utc' => '2026-11-01T16:00:00Z', 'values' => array( 'spo2' => array( 'value' => 97, 'unit' => '%' ) ) ),
				),
				'reports' => array(
				array( 'category' => 'spo2', 'source' => 'Garmin', 'values' => array( 'average' => array( 'value' => 96.5, 'unit' => '%' ) ) ),
				array( 'category' => 'heart_rate', 'source' => 'Garmin', 'values' => array( 'resting' => array( 'value' => 54, 'unit' => 'bpm' ), 'seven_day_average' => array( 'value' => 56, 'unit' => 'bpm' ) ) ),
			),
			),
			array( 'date' => '2026-11-02', 'readings' => array(), 'aggregates' => array(), 'reports' => array( array( 'category' => 'heart_rate', 'source' => 'Garmin', 'values' => array( 'resting' => array( 'value' => 48, 'unit' => 'bpm' ) ) ) ) ),
		) );
		$workouts = array(
			array( 'workout_start' => '2026-11-01 08:00:00', 'workout_type' => 'pool', 'average_heart_rate' => 132 ),
			array( 'workout_start' => '2026-11-02 08:00:00', 'workout_type' => 'hiking', 'average_heart_rate' => 118 ),
		);
		$rows = Admin_Health_Summary::build_daily_rows( $data, $workouts, '2026-11-01', '2026-11-02', array( 'weight' => 'lb', 'show_secondary' => true ) );
		$this->assertCount( 2, $rows );
		$this->assertSame( '2026-11-01', $rows[0]['date'] );
		$this->assertSame( '121/78 mmHg (iHealth, 14:05 UTC)', $rows[0]['blood_pressure'][0] );
		$this->assertSame( '176.4 lb (80.0 kg) (Garmin, 15:00 UTC)', $rows[0]['weight'][0] );
		$this->assertSame( '97.0% (Garmin, 16:00 UTC)', $rows[0]['spo2'][0] );
		$this->assertSame( 'Average 96.5% (Garmin summary)', $rows[0]['spo2'][1] );
		$this->assertSame( 'Resting: 54 bpm (Garmin)', $rows[0]['heart_rate'][0] );
		$this->assertSame( 'Workout average: 132 bpm · Pool swim (08:00)', $rows[0]['heart_rate'][1] );
		$this->assertSame( 'Resting: 48 bpm (Garmin)', $rows[1]['heart_rate'][0] );
		$this->assertSame( 'Workout average: 118 bpm · Hiking (08:00)', $rows[1]['heart_rate'][1] );
		$this->assertSame( array( 'maximum' => 54.0, 'minimum' => 48.0, 'average' => 51.0 ), Admin_Health_Summary::resting_heart_rate_summary( $rows ) );
		$this->assertSame( array(), $rows[1]['blood_pressure'] );
	}
	public function test_cell_values_use_safe_line_breaks_and_escape_text() {
		$this->assertSame( 'First &amp; safe<br>&lt;script&gt;bad&lt;/script&gt;', Admin_Health_Summary::format_cell_values( array( 'First & safe', '<script>bad</script>' ) ) );
		$this->assertSame( '—', Admin_Health_Summary::format_cell_values( array() ) );
	}

	public function test_health_summary_page_is_restricted_to_the_current_swimmer() {
		$page = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-health-summary.php' );
		$admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin.php' );
		$this->assertStringContainsString("current_user_can( 'swimlog_view_own_results' )", $page);
		$this->assertStringContainsString("current_user_can( 'swimlog_manage_own_workouts' )", $page);
		$this->assertStringContainsString('get_current_user_id()', $page);
		$this->assertStringContainsString("esc_html_e( 'Heart Rate'", $page );
		$this->assertStringContainsString("'Maximum resting: %s bpm'", $page );
		$this->assertStringNotContainsString('implode( \'; \', $row[\'heart_rate\'] )', $page );
		$this->assertStringNotContainsString('selected_user_id', $page);
		$this->assertStringContainsString("'swimlog-health-summary', 'health_summary'", $admin);
	}

}
