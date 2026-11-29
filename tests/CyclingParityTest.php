<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\FIT_Importer;
use SwimLogEvaluation\Land_Activity;
require_once __DIR__ . '/land-activity-fixtures.php';

final class CyclingParityTest extends TestCase {
 public function test_cycling_fit_subtypes_are_imported_without_swim_derivations() {
  foreach ( array( 6 => 'outdoor', 13 => 'indoor', 0 => null ) as $subtype => $environment ) {
   $path = tempnam( sys_get_temp_dir(), 'swimlog-cycling-fit-' );
   try {
    file_put_contents( $path, \SwimLogEvaluation\Tests\Land_Fixture::bytes( 2, $subtype, 13 !== $subtype ) );
    $result = ( new FIT_Importer() )->parse( $path );
    $this->assertIsArray( $result );
    $this->assertSame( 'cycling', $result['workout']['workout_type'] );
    $this->assertSame( $environment, $result['workout']['activity_environment'] );
    $this->assertNull( $result['workout']['average_cadence'] );
    $this->assertSame( array(), $result['lengths'] );
   } finally { unlink( $path ); }
  }
 }
 public function test_garmin_cycling_aliases_are_canonical_and_unrecognized_types_fail_closed() {
  $this->assertContains( 'cycling', Land_Activity::garmin_types() );
  foreach ( array( 'cycling', 'road_biking', 'mountain_biking', 'indoor_cycling', 'gravel_cycling', 'e_biking', 'virtual_ride', 'track_cycling', 'cyclocross' ) as $key ) {
   $this->assertSame( 'cycling', Land_Activity::normalize_garmin_type( $key ), $key );
  }
  $this->assertSame( '', Land_Activity::normalize_garmin_type( 'unsupported_garmin_sport' ) );
 }
 public function test_health_connect_visibility_controls_use_owner_only_adapter_for_all_workouts() {
  foreach ( array( 'admin/class-admin-workouts.php', 'admin/class-admin-land-activities.php' ) as $path ) {
   $source = file_get_contents( dirname( __DIR__ ) . '/' . $path );
   $this->assertStringContainsString( 'Workout_Visibility::controls(', $source );
   $this->assertStringNotContainsString( 'Health Connect workouts and routes remain private to this account.', $source );
  }
  $visibility = file_get_contents( dirname( __DIR__ ) . '/includes/class-workout-visibility.php' );
  $this->assertStringContainsString( 'self::owner_error(get_current_user_id())', $visibility );
  $this->assertStringContainsString( 'route_allowed(', $visibility );
 }
 public function test_garmin_manual_and_scheduled_selection_offer_cycling() {
  $source = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-garmin.php' );
  $this->assertGreaterThanOrEqual( 2, substr_count( $source, "array( 'running', 'walking', 'cycling', 'hiking', 'indoor_rowing' )" ) );
  $this->assertStringContainsString( 'foreach ( Land_Activity::garmin_types() as $type )', $source );
  $history = file_get_contents( dirname( __DIR__ ) . '/includes/class-garmin-history.php' );
  $this->assertStringContainsString( 'count( Land_Activity::garmin_types() )', $history );
 }
 public function test_private_rest_land_access_is_opt_in_and_never_returns_raw_route_details() {
  $source = file_get_contents( dirname( __DIR__ ) . '/includes/class-rest-api.php' );
  $this->assertStringContainsString( "'include_land'=>array('sanitize_callback'=>'rest_sanitize_boolean')", $source );
  $this->assertStringContainsString( "'swim_only'=>!\$include_land", $source );
  $this->assertStringContainsString( 'Land_Activity::authorized($uid)', $source );
  $this->assertStringContainsString( "\$response->header('Cache-Control','private, no-store')", $source );
  $this->assertStringNotContainsString( 'Workout::trackpoints($id', $source );
 }
}
