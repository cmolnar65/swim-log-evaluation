<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Workout_Import_Diagnostics as Diagnostics;
require_once dirname( __DIR__ ) . '/includes/class-workout-import-diagnostics.php';

final class WorkoutImportDiagnosticsTest extends TestCase {
    public function test_status_distinguishes_missing_empty_zero_and_recorded() {
        $this->assertSame( 'missing', Diagnostics::status( null ) );
        $this->assertSame( 'missing', Diagnostics::status( '' ) );
        $this->assertSame( 'zero', Diagnostics::status( 0 ) );
        $this->assertSame( 'zero', Diagnostics::status( '0.00' ) );
        $this->assertSame( 'recorded', Diagnostics::status( 123 ) );
        $this->assertSame( 'recorded', Diagnostics::status( 'Garmin' ) );
    }

    public function test_field_coverage_is_explicit_and_does_not_copy_raw_values() {
        $row = (object) array( 'total_distance_m' => null, 'elapsed_time_ms' => 0, 'average_heart_rate' => 140, 'device_model' => 'SECRET_DEVICE_ID' );
        $fields = Diagnostics::field_statuses( $row, Diagnostics::FIELDS );
        $this->assertSame( 'missing', $fields['total_distance_m']['status'] );
        $this->assertSame( 'zero', $fields['elapsed_time_ms']['status'] );
        $this->assertSame( 'recorded', $fields['average_heart_rate']['status'] );
        $this->assertSame( 'recorded', $fields['device_model']['status'] );
        $this->assertStringNotContainsString( 'SECRET_DEVICE_ID', json_encode( $fields ) );
    }

    public function test_health_connect_payload_inventory_omits_raw_samples_routes_and_origin() {
        $json = json_encode( array(
            'total_calories_kcal' => 450, 'elevation_gain_m' => null, 'floors_climbed' => '0',
            'segments' => array( array( 'segment_type' => 5, 'start_time' => 'SECRET_TIME' ) ),
            'route' => array( array( 'latitude' => 42.123, 'longitude' => -103.456 ) ),
            'power_samples' => array( array( 'value' => 200, 'time' => 'SECRET_TIME' ) ),
        ) );
        $inventory = Diagnostics::detail_inventory( $json );
        $this->assertTrue( $inventory['details_stored'] );
        $this->assertSame( 'recorded', $inventory['summary']['total_calories_kcal']['status'] );
        $this->assertSame( 'missing', $inventory['summary']['elevation_gain_m']['status'] );
        $this->assertSame( 'zero', $inventory['summary']['floors_climbed']['status'] );
        $this->assertSame( 1, $inventory['series']['segments']['count'] );
        $this->assertSame( 1, $inventory['series']['power_samples']['count'] );
        $this->assertStringNotContainsString( 'latitude', json_encode( $inventory ) );
        $this->assertStringNotContainsString( 'SECRET_TIME', json_encode( $inventory ) );
        $this->assertFalse( Diagnostics::detail_inventory( null )['details_stored'] );
    }

    public function test_source_labels_do_not_reveal_provider_keys() {
        $this->assertSame( 'Garmin', Diagnostics::source_label( 'fit', 'garmin' ) );
        $this->assertSame( 'Health Connect', Diagnostics::source_label( 'health_connect' ) );
        $this->assertSame( 'Manual entry', Diagnostics::source_label( 'manual' ) );
        $this->assertSame( 'FIT file', Diagnostics::source_label( 'fit' ) );
        $this->assertSame( 'Imported activity', Diagnostics::source_label( 'unknown', 'secret-token' ) );
    }

    public function test_ui_routes_both_swim_and_land_through_owner_only_diagnostics() {
        foreach ( array( 'admin/class-admin-workouts.php', 'admin/class-admin-land-activities.php' ) as $path ) {
            $source = file_get_contents( dirname( __DIR__ ) . '/' . $path );
            $this->assertStringContainsString( 'Admin_Workout_Import_Diagnostics::render(', $source );
        }
        $ui = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-workout-import-diagnostics.php' );
        $this->assertStringContainsString( 'Workout_Import_Diagnostics::for_owner(', $ui );
        $this->assertStringNotContainsString( 'source_origin', $ui );
        $this->assertStringNotContainsString( 'original_filename', $ui );
    }
}
