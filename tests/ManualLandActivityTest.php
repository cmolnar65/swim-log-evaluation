<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Manual_Land_Activity;
require_once dirname( __DIR__ ) . '/includes/class-land-activity.php';
require_once dirname( __DIR__ ) . '/includes/class-manual-land-activity.php';

final class ManualLandActivityTest extends TestCase {
	public function test_manual_hiking_and_indoor_rowing_normalize_units_duration_and_environment() {
		$hike = Manual_Land_Activity::validate_input( array( 'activity' => 'hiking', 'start' => '2026-11-20T08:30', 'distance' => '2', 'distance_unit' => 'mi', 'duration_minutes' => '75.5' ) );
		$this->assertSame( 'hiking', $hike['workout_type'] );
		$this->assertSame( 'outdoor', $hike['activity_environment'] );
		$this->assertEqualsWithDelta( 3218.688, $hike['total_distance_m'], 0.001 );
		$this->assertSame( 4530000, $hike['elapsed_time_ms'] );
		$row = Manual_Land_Activity::validate_input( array( 'activity' => 'indoor_rowing', 'start' => '2026-11-20T09:30', 'distance' => '5000', 'distance_unit' => 'm', 'duration_minutes' => '20' ) );
		$this->assertSame( 'indoor_rowing', $row['workout_type'] );
		$this->assertSame( 'indoor', $row['activity_environment'] );
		$this->assertSame( 5000.0, $row['total_distance_m'] );
		$this->assertSame( 1200000, $row['elapsed_time_ms'] );
	}

	public function test_manual_activity_validation_rejects_unknown_type_and_invalid_numeric_input() {
		$this->assertTrue( is_wp_error( Manual_Land_Activity::validate_input( array( 'activity' => 'rowing', 'start' => '2026-11-20T09:30' ) ) ) );
		$this->assertTrue( is_wp_error( Manual_Land_Activity::validate_input( array( 'activity' => 'hiking', 'start' => '2026-11-20T09:30', 'distance' => '-1' ) ) ) );
	}
}
