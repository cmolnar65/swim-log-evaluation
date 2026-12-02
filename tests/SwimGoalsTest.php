<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Swim_Goals;

final class SwimGoalsTest extends TestCase {
	public function test_period_goal_keeps_selected_unit_and_normalizes_yards_for_aggregation() {
		$goal = Swim_Goals::normalize_input( array(
			'goal_type' => Swim_Goals::PERIOD,
			'course_unit' => 'yd',
			'target_distance' => '1000',
			'start_date' => '2026-11-01',
			'end_date' => '2026-11-30',
			'title' => 'November swim goal',
		) );
		$this->assertIsArray( $goal );
		$this->assertSame( 'yd', $goal['course_unit'] );
		$this->assertSame( 914.4, $goal['target_distance_m'] );
		$this->assertSame( '2026-11-01', $goal['start_date'] );
		$this->assertSame( '2026-11-30', $goal['end_date'] );
		$this->assertNull( $goal['target_distance_value'] );
	}

	public function test_date_range_single_workout_option_uses_existing_goal_type_storage() {
		$goal = Swim_Goals::normalize_input( array(
			'goal_type' => Swim_Goals::PERIOD,
			'single_workout' => '1',
			'course_unit' => 'yd',
			'target_distance' => '5000',
			'start_date' => '2026-11-01',
			'end_date' => '2026-11-30',
		) );
		$this->assertIsArray( $goal );
		$this->assertSame( Swim_Goals::SINGLE_WORKOUT, $goal['goal_type'] );
		$this->assertSame( 4572.0, $goal['target_distance_m'] );
		$this->assertLessThanOrEqual( 24, strlen( Swim_Goals::SINGLE_WORKOUT ) );
	}

	public function test_single_performance_goal_uses_exact_course_and_accepts_any_stroke() {
		$future_due_date = ( new \DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'Y-m-d' );
		$goal = Swim_Goals::normalize_input( array(
			'goal_type' => Swim_Goals::SINGLE,
			'course_unit' => 'm',
			'target_distance_value' => '1500',
			'target_pace_ms' => '120000',
			'start_date' => '2026-11-01',
			'end_date' => $future_due_date,
		) );
		$this->assertIsArray( $goal );
		$this->assertSame( 1500, $goal['target_distance_value'] );
		$this->assertSame( 'm', $goal['course_unit'] );
		$this->assertSame( '', $goal['stroke'] );
		$this->assertNull( $goal['target_distance_m'] );
	}

	public function test_invalid_or_reversed_goal_dates_and_unsupported_performance_distances_are_rejected() {
		$invalid_date = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::PERIOD, 'course_unit' => 'm', 'target_distance' => '1000', 'start_date' => '2026-02-30', 'end_date' => '2026-03-01' ) );
		$this->assertTrue( is_wp_error( $invalid_date ) );	
		$reversed = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::PERIOD, 'course_unit' => 'm', 'target_distance' => '1000', 'start_date' => '2026-11-30', 'end_date' => '2026-11-01' ) );
		$this->assertTrue( is_wp_error( $reversed ) );

		$unsupported = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::SINGLE, 'course_unit' => 'm', 'target_distance_value' => '125', 'target_pace_ms' => '120000', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30' ) );
		$this->assertTrue( is_wp_error( $unsupported ) );
	}

	public function test_monthly_distance_goal_normalizes_calendar_months_and_selected_units() {
		$goal = Swim_Goals::normalize_input( array(
			'goal_type' => Swim_Goals::MONTHLY_DISTANCE,
			'course_unit' => 'yd',
			'target_distance' => '1000',
			'start_month' => '2024-02',
			'end_month' => '2024-03',
		) );
		$this->assertIsArray( $goal );
		$this->assertSame( '2024-02-01', $goal['start_date'] );
		$this->assertSame( '2024-03-31', $goal['end_date'] );
		$this->assertSame( 914.4, $goal['target_distance_m'] );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::MONTHLY_DISTANCE, 'course_unit' => 'm', 'target_distance' => '1000', 'start_month' => '2026-13', 'end_month' => '2027-01' ) ) ) );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::MONTHLY_DISTANCE, 'course_unit' => 'm', 'target_distance' => '1000', 'start_month' => '2020-01', 'end_month' => '2030-02' ) ) ) );
	}

	public function test_weekly_frequency_requires_complete_monday_to_sunday_weeks() {
		$goal = Swim_Goals::normalize_input( array(
			'goal_type' => Swim_Goals::WEEKLY_FREQUENCY,
			'frequency_per_week' => '3',
			'start_date' => '2026-11-23',
			'end_date' => '2026-11-29',
		) );
		$this->assertIsArray( $goal );
		$this->assertSame( 3, $goal['frequency_per_week'] );
		$this->assertSame( 'm', $goal['course_unit'] );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::WEEKLY_FREQUENCY, 'frequency_per_week' => '3', 'start_date' => '2026-11-24', 'end_date' => '2026-11-29' ) ) ) );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::WEEKLY_FREQUENCY, 'frequency_per_week' => '15', 'start_date' => '2026-11-23', 'end_date' => '2026-11-29' ) ) ) );
	}

	public function test_pb_improvement_input_is_stroke_specific_and_uses_milliseconds() {
		$goal = Swim_Goals::normalize_input( array(
			'goal_type' => Swim_Goals::PB_IMPROVEMENT,
			'course_unit' => 'yd',
			'target_distance_value' => '100',
			'stroke' => 'br',
			'target_improvement_seconds' => '1.25',
			'end_date' => '2026-12-31',
		) );
		$this->assertIsArray( $goal );
		$this->assertSame( 'BR', $goal['stroke'] );
		$this->assertSame( 1250, $goal['target_improvement_ms'] );
		$this->assertSame( wp_date( 'Y-m-d', null, wp_timezone() ), $goal['start_date'] );
		$this->assertNull( $goal['baseline_duration_ms'] );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::PB_IMPROVEMENT, 'course_unit' => 'm', 'target_distance_value' => '125', 'stroke' => 'FR', 'target_improvement_seconds' => '1', 'start_date' => '2026-11-01', 'end_date' => '2026-12-31' ) ) ) );
	}

	public function test_duration_and_date_range_count_goals_validate_and_normalize_targets() {
		$duration = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::PERIOD_DURATION, 'course_unit' => 'm', 'target_duration_ms' => '54000000', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) );
		$this->assertIsArray( $duration );
		$this->assertSame( 54000000, $duration['target_duration_ms'] );
		$this->assertNull( $duration['target_distance_m'] );
		$single = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::SINGLE_DURATION, 'course_unit' => 'm', 'target_duration_ms' => '3600000', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) );
		$this->assertSame( Swim_Goals::SINGLE_DURATION, $single['goal_type'] );
		$count = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::PERIOD_COUNT, 'course_unit' => 'm', 'target_count' => '20', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) );
		$this->assertSame( 20, $count['target_count'] );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::PERIOD_COUNT, 'course_unit' => 'm', 'target_count' => '0', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) ) ) );
		$this->assertTrue( is_wp_error( Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::SINGLE_DURATION, 'course_unit' => 'm', 'target_duration_ms' => '0', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) ) ) );
	}

	public function test_single_workout_distance_time_and_personal_best_goals_accept_arbitrary_distances() {
		$timed = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::SINGLE_WORKOUT, 'course_unit' => 'm', 'target_distance' => '1609.344', 'target_duration_ms' => '1420000', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) );
		$this->assertIsArray( $timed );
		$this->assertSame( 1609.344, $timed['target_distance_m'] );
		$this->assertSame( 1420000, $timed['target_duration_ms'] );
		$pb = Swim_Goals::normalize_input( array( 'goal_type' => Swim_Goals::SINGLE_WORKOUT_PB, 'course_unit' => 'yd', 'target_distance' => '1760', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31' ) );
		$this->assertIsArray( $pb );
		$this->assertSame( 1609.344, $pb['target_distance_m'] );
		$this->assertNull( $pb['target_duration_ms'] );
	}

	public function test_goal_storage_and_progress_queries_are_owner_scoped_and_private() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-swim-goals.php' );
		$this->assertStringContainsString( 'WHERE id = %d AND user_id = %d', $source );
		$this->assertStringContainsString( 'WHERE user_id = %d ORDER BY start_date DESC', $source );
		$this->assertStringContainsString( "workout_type IN ('pool','open_water')", $source );
		$this->assertStringContainsString( "p.course_unit = %s AND p.achieved_at >= %s AND p.achieved_at < %s", $source );
		$performance_start = strpos( $source, 'private static function performance_progress' );
		$distance_start = strpos( $source, 'private static function distance_progress' );
		$this->assertNotFalse( $performance_start );
		$this->assertNotFalse( $distance_start );
		$this->assertStringNotContainsString( 'p.stroke = %s', substr( $source, $performance_start, $distance_start - $performance_start ) );
		$this->assertStringContainsString( 'p.stroke = %s', $source );
		$this->assertStringContainsString( 'AND user_id = %d', $source );
		$this->assertStringContainsString( 'self::MONTHLY_DISTANCE === $goal[\'goal_type\']', $source );
		$this->assertStringContainsString( 'self::WEEKLY_FREQUENCY === $goal[\'goal_type\']', $source );
		$this->assertStringContainsString( 'self::PB_IMPROVEMENT === $goal[\'goal_type\']', $source );
		$this->assertStringContainsString( 'migrate_legacy_achievements', $source );
		$this->assertStringContainsString( 'goal_achievements', $source );
	}

	public function test_goal_management_uses_owner_capability_and_nonce_and_is_not_public() {
		$admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-goals.php' );
		$rest = file_get_contents( dirname( __DIR__ ) . '/includes/class-rest-api.php' );
		$this->assertStringContainsString( "current_user_can( 'swimlog_manage_own_workouts' )", $admin );
		$this->assertStringContainsString( 'check_admin_referer(', $admin );
		$this->assertStringContainsString( 'check_admin_referer( in_array( $action, $text_actions, true ) ? \'swimlog_goal_text_import\' : \'swimlog_goal_action\' )', $admin );
		$this->assertStringContainsString( "Database::write( 'query', 'START TRANSACTION' )", $admin );
		$this->assertStringContainsString( "Database::write( 'query', 'ROLLBACK' )", $admin );
		$this->assertStringContainsString( 'Goal_Text_Importer::parse(', $admin );
		$this->assertStringContainsString( "current_user_can( 'swimlog_manage_all_users' )", $admin );
		$this->assertStringNotContainsString( "'/goals'", $rest );
	}
}

