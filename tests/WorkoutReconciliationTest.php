<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Workout_Reconciliation as Reconciliation;
require_once dirname( __DIR__ ) . '/includes/class-workout-reconciliation.php';

final class WorkoutReconciliationTest extends TestCase {
    private function row( $type = 'pool', $start = '2026-11-10 07:00:00', $distance = 2000, $elapsed = 3600000, $extra = array() ) {
        return array_merge( array(
            'workout_type' => $type, 'workout_start' => $start,
            'total_distance_m' => $distance, 'elapsed_time_ms' => $elapsed,
            'workout_end' => null, 'average_heart_rate' => null, 'pool_length_unit' => null,
        ), $extra );
    }

    public function test_all_supported_sports_match_only_when_interval_and_distance_are_close() {
        foreach ( array( 'pool', 'open_water', 'running', 'walking', 'cycling', 'hiking', 'indoor_rowing' ) as $sport ) {
            $left = $this->row( $sport );
            $right = $this->row( $sport, '2026-11-10 07:02:00', 2100, 3600000 );
            $comparison = Reconciliation::compare( $left, $right );
            $this->assertIsArray( $comparison, $sport );
            $this->assertSame( 'likely', $comparison['classification'], $sport );
            $this->assertSame( 120, $comparison['start_delta_seconds'] );
            $this->assertLessThan( 0.1, $comparison['distance_difference_fraction'] );
            $this->assertNull( Reconciliation::compare( $left, $this->row( $sport, '2026-11-10 08:30:00' ) ) );
        }
    }

    public function test_different_workout_types_and_nonoverlapping_recordings_do_not_match() {
        $this->assertNull( Reconciliation::compare( $this->row( 'pool' ), $this->row( 'open_water' ) ) );
        $this->assertNull( Reconciliation::compare( $this->row( 'cycling' ), $this->row( 'running' ) ) );
        $this->assertNull( Reconciliation::compare(
            $this->row( 'cycling', '2026-11-10 07:00:00', 1000, 60000 ),
            $this->row( 'cycling', '2026-11-10 07:05:00', 1000, 60000 )
        ) );
        $this->assertNull( Reconciliation::compare( $this->row( 'pool', 'malformed date' ), $this->row() ) );
    }

    public function test_conflicting_indoor_outdoor_types_are_not_assumed_identical() {
        $indoor = $this->row( 'cycling', '2026-11-10 07:00:00', 15000, 3600000, array( 'activity_environment' => 'indoor' ) );
        $outdoor = $this->row( 'cycling', '2026-11-10 07:00:30', 15000, 3600000, array( 'activity_environment' => 'outdoor' ) );
        $this->assertNull( Reconciliation::compare( $indoor, $outdoor ) );
        $unknown = $this->row( 'cycling', '2026-11-10 07:00:30', 15000, 3600000 );
        $this->assertNotNull( Reconciliation::compare( $indoor, $unknown ) );
    }

    public function test_missing_distances_are_not_assumed_zero_and_need_stronger_time_match() {
        $a = $this->row( 'walking', '2026-11-10 07:00:00', null );
        $b = $this->row( 'walking', '2026-11-10 07:00:30', 5000 );
        $candidate = Reconciliation::compare( $a, $b );
        $this->assertSame( 'possible', $candidate['classification'] );
        $this->assertTrue( $candidate['missing_distance'] );
        $this->assertNull( $candidate['distance_difference_fraction'] );
        $this->assertNull( Reconciliation::compare( $a, $this->row( 'walking', '2026-11-10 07:04:00', 5000 ) ) );
    }

    public function test_conflicting_distance_heart_rate_course_and_elapsed_are_reviewed_not_merged() {
        $a = $this->row( 'pool', '2026-11-10 07:00:00', 2000, 3600000,
            array( 'average_heart_rate' => 130, 'pool_length_unit' => 'm' ) );
        $b = $this->row( 'pool', '2026-11-10 07:00:10', 2800, 4300000,
            array( 'average_heart_rate' => 155, 'pool_length_unit' => 'yd' ) );
        $comparison = Reconciliation::compare( $a, $b );
        $this->assertSame( 'conflicting', $comparison['classification'] );
        $this->assertContains( 'distance', $comparison['conflicts'] );
        $this->assertContains( 'heart_rate', $comparison['conflicts'] );
        $this->assertContains( 'pool_course', $comparison['conflicts'] );
        $this->assertContains( 'elapsed_time', $comparison['conflicts'] );
        $this->assertNull( Reconciliation::compare( $a, $this->row( 'pool', '2026-11-10 07:04:00', 2800, 3600000 ) ) );
    }

    public function test_no_duration_and_no_distance_only_match_when_starts_are_near() {
        $a = $this->row( 'indoor_rowing', '2026-11-10 07:00:00', null, null );
        $close = $this->row( 'indoor_rowing', '2026-11-10 07:00:45', null, null );
        $this->assertSame( 'possible', Reconciliation::compare( $a, $close )['classification'] );
        $far = $this->row( 'indoor_rowing', '2026-11-10 07:02:00', null, null );
        $this->assertNull( Reconciliation::compare( $a, $far ) );
    }

    public function test_ownership_requires_exact_authenticated_owner_and_both_permissions() {
        global $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_current_user_id;
        $saved = array( $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_current_user_id );
        try {
            $swimlog_test_current_user_id = 42;
            $swimlog_test_logged_in = true;
            $swimlog_test_capabilities = array( 'swimlog_manage_own_workouts' => true, 'swimlog_view_own_results' => true );
            $this->assertTrue( Reconciliation::authorized( 42 ) );
            $this->assertFalse( Reconciliation::authorized( 43 ) );
            $swimlog_test_capabilities['swimlog_manage_own_workouts'] = false;
            $this->assertFalse( Reconciliation::authorized( 42 ) );
            $swimlog_test_capabilities['swimlog_manage_own_workouts'] = true;
            $swimlog_test_logged_in = false;
            $this->assertFalse( Reconciliation::authorized( 42 ) );
        } finally {
            list( $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_current_user_id ) = $saved;
        }
    }
}
