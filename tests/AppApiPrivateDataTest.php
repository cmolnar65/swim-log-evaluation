<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\App_API_Private_Data;
use SwimLogEvaluation\App_API_Tokens;

require_once dirname( __DIR__ ) . '/includes/class-app-api-private-data.php';

final class AppApiPrivateDataTest extends TestCase {

    public function test_optional_routes_require_the_matching_consent_scope() {
        global $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta;
        $previous = array( $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta );
        $swimlog_test_current_user_id = 42;
        $swimlog_test_capabilities = array( 'swimlog_view_own_results' => true, 'swimlog_manage_own_workouts' => true );
        $swimlog_test_logged_in = true;
        $swimlog_test_user_meta = array( 42 => array( 'swimlog_rest_api_access' => '1' ) );
        try {
            $token = App_API_Tokens::issue_for_authorized_owner( 42 );
            $request = new class( $token ) {
                private $token;
                public function __construct( $token ) { $this->token = $token; }
                public function get_header( $name ) { return 'authorization' === strtolower( $name ) ? 'Bearer ' . $this->token : ''; }
            };
            $this->assertFalse( App_API_Private_Data::health_permission( $request ) );
            $this->assertFalse( App_API_Private_Data::location_permission( $request ) );

            $token = App_API_Tokens::issue_for_authorized_owner( 42, array( 'health:read', 'location:read' ) );
            $request = new class( $token ) {
                private $token;
                public function __construct( $token ) { $this->token = $token; }
                public function get_header( $name ) { return 'authorization' === strtolower( $name ) ? 'Bearer ' . $this->token : ''; }
            };
            $this->assertTrue( App_API_Private_Data::health_permission( $request ) );
            $this->assertTrue( App_API_Private_Data::location_permission( $request ) );
        } finally {
            list( $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta ) = $previous;
        }
    }

    public function test_manual_measurement_routes_require_manual_health_scope_not_provider_read_scope() {
        global $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta;
        $previous = array( $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta );
        $swimlog_test_current_user_id = 42;
        $swimlog_test_capabilities = array( 'swimlog_view_own_results' => true, 'swimlog_manage_own_workouts' => true );
        $swimlog_test_logged_in = true;
        $swimlog_test_user_meta = array( 42 => array( 'swimlog_rest_api_access' => '1' ) );
        try {
            $this->assertInstanceOf( WP_Error::class, App_API_Tokens::issue_for_authorized_owner( 42, array( 'health:write' ) ), 'Manual health access cannot be silently granted on initial account consent.' );
            $token = App_API_Tokens::issue_for_authorized_owner( 42 );
            $request = new class( $token ) {
                private $token;
                public function __construct( $token ) { $this->token = $token; }
                public function get_header( $name ) { return 'authorization' === strtolower( $name ) ? 'Bearer ' . $this->token : ''; }
            };
            $this->assertFalse( App_API_Private_Data::manual_health_permission( $request ) );
            $this->assertTrue( App_API_Tokens::grant_scope( 42, $token, 'health:write' ) );
            $this->assertTrue( App_API_Private_Data::manual_health_permission( $request ) );
            $this->assertFalse( App_API_Private_Data::health_permission( $request ), 'Manual health access does not grant access to Garmin/iHealth readings.' );
        } finally {
            list( $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta ) = $previous;
        }
    }

    public function test_route_projection_exposes_coordinates_and_available_route_metadata_only() {
        $rows = array(
            (object) array(
                'sequence_no' => 4,
                'latitude' => '40.1',
                'longitude' => '-105.2',
                'distance_m' => '18.5',
                'recorded_at' => '2026-11-29 10:20:30',
                'altitude_m' => '1650.25',
                'horizontal_accuracy_m' => '5.5',
                'vertical_accuracy_m' => '7.5',
                'heart_rate' => 142,
                'cadence' => 38,
            ),
            (object) array( 'sequence_no' => 5, 'latitude' => 91, 'longitude' => 0, 'distance_m' => 19 ),
            (object) array( 'latitude' => null, 'longitude' => -105.2 ),
        );
        $points = App_API_Private_Data::route_points( $rows );
        $this->assertSame( array(
            array(
                'latitude' => 40.1,
                'longitude' => -105.2,
                'altitude_m' => 1650.25,
                'horizontal_accuracy_m' => 5.5,
                'vertical_accuracy_m' => 7.5,
                'time_utc' => '2026-11-29 17:20:30',
                'distance_m' => 18.5,
                'sequence_no' => 4,
            ),
        ), $points );
        $this->assertArrayNotHasKey( 'recorded_at', $points[0] );
        $this->assertArrayNotHasKey( 'heart_rate', $points[0] );
        $this->assertArrayNotHasKey( 'cadence', $points[0] );
    }
}
