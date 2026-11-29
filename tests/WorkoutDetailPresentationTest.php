<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Admin_Workout_Detail_Presentation as Presentation;

require_once dirname( __DIR__ ) . '/admin/class-admin-workout-detail-presentation.php';

final class WorkoutDetailPresentationTest extends TestCase {
    public function test_cadence_labels_and_units_follow_the_activity_sport() {
        $expected = array(
            'running' => array( 'Step cadence', 'steps/min' ),
            'walking' => array( 'Step cadence', 'steps/min' ),
            'hiking' => array( 'Step cadence', 'steps/min' ),
            'cycling' => array( 'Cycling cadence', 'rpm' ),
            'indoor_rowing' => array( 'Stroke rate', 'strokes/min' ),
            'open_water' => array( 'Cadence', 'steps/min' ),
        );
        foreach ( $expected as $type => $values ) {
            $this->assertSame( $values[0], Presentation::cadence_label( $type ), $type );
            $this->assertSame( $values[1], Presentation::cadence_unit( $type ), $type );
        }
    }

    public function test_shared_overview_uses_accessible_definition_list_and_escapes_values() {
        ob_start();
        Presentation::render_fields( array( 'Distance' => '5 mi', 'Notes' => '<script>bad</script>' ) );
        $html = ob_get_clean();
        $this->assertStringContainsString( '<dl class="swimlog-workout-overview">', $html );
        $this->assertStringContainsString( '<dt>Distance</dt>', $html );
        $this->assertStringContainsString( '&lt;script&gt;bad&lt;/script&gt;', $html );
        $this->assertStringNotContainsString( '<script>', $html );
    }

    public function test_swimming_and_land_details_share_overview_without_losing_sport_sections() {
        $swimming = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-workouts.php' );
        $land = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-land-activities.php' );
        $this->assertStringContainsString( 'Admin_Workout_Detail_Presentation::render_fields(', $swimming );
        $this->assertStringContainsString( 'Admin_Workout_Detail_Presentation::render_fields(', $land );
        $this->assertStringContainsString( 'GPS Route', $land );
        $this->assertStringContainsString( 'Recorded laps / splits', $land );
        $this->assertStringContainsString( 'Normalized Lengths and Rest', $swimming );
        $this->assertStringContainsString( 'Workout Performances', $swimming );
    }
}
