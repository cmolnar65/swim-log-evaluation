<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Admin_Workout_Detail_Presentation as Presentation;

require_once dirname( __DIR__ ) . '/admin/class-admin-workout-detail-presentation.php';

final class WorkoutSwimDisplayTest extends TestCase {
    private function length( $sequence, $distance_m, $time_ms, $stroke = 'FR', $type = 'active', $stroke_count = null, $swolf = null ) {
        return (object) array(
            'sequence_no' => $sequence,
            'distance_m' => $distance_m,
            'elapsed_time_ms' => $time_ms,
            'stroke' => $stroke,
            'length_type' => $type,
            'stroke_count' => $stroke_count,
            'swolf_score' => $swolf,
        );
    }

    public function test_groups_only_at_recorded_rest_and_computes_measured_course_unit_summaries() {
        $rows = array(
            $this->length( 1, 22.86, 20000, 'FR', 'active', 15, 35 ),
            $this->length( 2, 22.86, 22000, 'FR', 'active', 16, 38 ),
            $this->length( 3, 0, 10000, '', 'rest' ),
            $this->length( 4, 22.86, 30000, 'BR', 'active', 18, 48 ),
        );

        $segments = Presentation::swim_intervals( $rows, 'yd' );

        $this->assertSame( array( 'interval', 'rest', 'interval' ), array_column( $segments, 'kind' ) );
        $this->assertSame( 1, $segments[0]['number'] );
        $this->assertSame( 2, $segments[0]['length_count'] );
        $this->assertEqualsWithDelta( 50.0, $segments[0]['distance'], 0.01 );
        $this->assertSame( 42000, $segments[0]['elapsed_time_ms'] );
        $this->assertSame( 84000, $segments[0]['average_pace_ms_per_100'] );
        $this->assertSame( 80000, $segments[0]['best_pace_ms_per_100'] );
        $this->assertSame( 'FR', $segments[0]['stroke'] );
        $this->assertSame( 42000, $segments[0]['cumulative_time_ms'] );
        $this->assertSame( 52000, $segments[1]['cumulative_time_ms'] );
        $this->assertSame( 82000, $segments[2]['cumulative_time_ms'] );
        $this->assertSame( 'BR', $segments[2]['stroke'] );
        $this->assertSame( 15, $segments[0]['rows'][0]['stroke_count'] );
        $this->assertSame( 35, $segments[0]['rows'][0]['swolf_score'] );
        $this->assertSame( 'yd', $segments[0]['course_unit'] );
    }

    public function test_missing_times_and_distance_are_not_presented_as_complete_interval_totals() {
        $rows = array(
            $this->length( 1, 25, 20000 ),
            $this->length( 2, null, null ),
            $this->length( 3, 25, 21000, 'MX' ),
        );

        $segments = Presentation::swim_intervals( $rows, 'm' );

        $this->assertCount( 1, $segments );
        $this->assertSame( 'MIXED', $segments[0]['stroke'] );
        $this->assertNull( $segments[0]['distance'] );
        $this->assertNull( $segments[0]['elapsed_time_ms'] );
        $this->assertNull( $segments[0]['average_pace_ms_per_100'] );
        $this->assertNull( $segments[0]['rows'][1]['elapsed_time_ms'] );
        $this->assertNull( $segments[0]['rows'][1]['pace_ms_per_100'] );
        $this->assertNull( $segments[0]['rows'][1]['cumulative_time_ms'] );
        $this->assertNull( $segments[0]['rows'][2]['cumulative_time_ms'] );
    }

    public function test_consecutive_and_leading_rest_records_are_kept_as_separate_segments() {
        $rows = array(
            $this->length( 1, 0, 5000, '', 'rest' ),
            $this->length( 2, 0, 6000, '', 'rest' ),
            $this->length( 3, 25, 30000 ),
        );

        $segments = Presentation::swim_intervals( $rows, 'm' );

        $this->assertSame( array( 'rest', 'rest', 'interval' ), array_column( $segments, 'kind' ) );
        $this->assertSame( 5000, $segments[0]['cumulative_time_ms'] );
        $this->assertSame( 11000, $segments[1]['cumulative_time_ms'] );
        $this->assertSame( 41000, $segments[2]['cumulative_time_ms'] );
    }

    public function test_graphical_rest_tiles_follow_their_recorded_interval() {
        $method = new \\ReflectionMethod( Presentation::class, 'graphical_segments' );
        $method->setAccessible( true );
        $segments = array(
            array( 'kind' => 'rest', 'elapsed_time_ms' => 5000 ),
            array( 'kind' => 'interval', 'number' => 1 ),
            array( 'kind' => 'rest', 'elapsed_time_ms' => 10000 ),
            array( 'kind' => 'rest', 'elapsed_time_ms' => 15000 ),
            array( 'kind' => 'interval', 'number' => 2 ),
            array( 'kind' => 'rest', 'elapsed_time_ms' => null ),
        );

        $graphical = $method->invoke( null, $segments );

        $this->assertSame( array( 'rest', 'interval', 'interval' ), array_column( $graphical, 'kind' ) );
        $this->assertSame( array( 10000, 15000 ), array_column( $graphical[1]['rest_segments'], 'elapsed_time_ms' ) );
        $this->assertSame( 1, count( $graphical[2]['rest_segments'] ) );
        $this->assertNull( $graphical[2]['rest_segments'][0]['elapsed_time_ms'] );
    }

    public function test_display_wires_accessible_tabs_and_stroke_color_classes() {
        $admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-workouts.php' );
        $presentation = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-workout-detail-presentation.php' );
        $script = file_get_contents( dirname( __DIR__ ) . '/assets/js/admin.js' );
        $style = file_get_contents( dirname( __DIR__ ) . '/assets/css/admin.css' );

        $this->assertStringContainsString( 'render_swim_display(', $admin );
        $this->assertStringContainsString( 'role="tablist"', $presentation );
        $this->assertStringContainsString( 'aria-controls=', $presentation );
        $this->assertStringContainsString( 'data-swimlog-swim-display', $presentation );
        $this->assertStringContainsString( 'swimlog-swim-interval', $presentation );
        $this->assertStringContainsString( "'FR' => 'FR'", $presentation );
        $this->assertStringContainsString( "'MX' => 'MIXED'", $presentation );
        $this->assertStringContainsString( "'BR' => 'BR'", $presentation );
        $this->assertStringContainsString( "'FLY' => 'FLY'", $presentation );
        $this->assertStringContainsString( "'BACK' => 'BACK'", $presentation );
        $this->assertStringContainsString( "strtolower( \$row['stroke'] )", $presentation );
        $this->assertStringContainsString( 'ArrowRight', $script );
        $this->assertStringContainsString( '.swimlog-swim-tile.is-fr', $style );
        $this->assertStringContainsString( '.swimlog-swim-tile.is-mixed', $style );
        $this->assertStringContainsString( '.swimlog-swim-tile.is-br', $style );
        $this->assertStringContainsString( '.swimlog-swim-tile.is-fly', $style );
        $this->assertStringContainsString( '.swimlog-swim-tile.is-back', $style );
        $this->assertStringContainsString( 'rest_segments', $presentation );
        $this->assertStringContainsString( '<li class="swimlog-swim-tile is-rest">', $presentation );
        $this->assertStringContainsString( '.swimlog-swim-tile.is-rest .swimlog-swim-tile-stroke { background: #a5a5a5; color: #1d2327; }', $style );
        $this->assertStringNotContainsString( '.swimlog-swim-tile.is-rest { flex-basis: 170px; }', $style );
    }
}
