<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-app-api-tokens.php';

/** Owner-scoped private data routes for authorized app clients. */
final class App_API_Private_Data {
    const NS = 'swimlog/v1';

    public static function register( $namespace = self::NS ) {
        $routes = array(
            array(
                '/app/health-measurements', 'GET', 'health_permission', 'health_measurements',
                array(
                    'start' => array( 'required' => true ),
                    'end' => array( 'required' => true ),
                ),
            ),
            array(
                '/app/manual-health-measurements', 'GET', 'manual_health_permission', 'manual_health_measurements',
                array(
                    'start' => array( 'required' => true ),
                    'end' => array( 'required' => true ),
                ),
            ),
            array( '/app/manual-health-measurements', 'POST', 'manual_health_permission', 'create_manual_health_measurement', array() ),
            array( '/sync/health', 'GET', 'sync_permission', 'sync_health', array() ),
            array(
                '/workouts/(?P<id>\d+)/import-diagnostics', 'GET', 'imports_permission', 'import_diagnostics',
                array( 'id' => array( 'required' => true, 'sanitize_callback' => 'absint' ) ),
            ),
            array(
                '/workout-reconciliation/candidates', 'GET', 'reconciliation_read_permission', 'candidates',
                array(
                    'page' => array( 'sanitize_callback' => 'absint' ),
                    'per_page' => array( 'sanitize_callback' => 'absint' ),
                ),
            ),
            array( '/workout-reconciliation/review', 'POST', 'reconciliation_write_permission', 'review', array() ),
            array(
                '/workouts/(?P<id>\d+)/route', 'GET', 'location_permission', 'route',
                array( 'id' => array( 'required' => true, 'sanitize_callback' => 'absint' ) ),
            ),
        );
        foreach ( $routes as $route ) {
            register_rest_route( $namespace, $route[0], array(
                'methods' => $route[1],
                'callback' => array( __CLASS__, $route[3] ),
                'permission_callback' => array( __CLASS__, $route[2] ),
                'args' => $route[4],
            ) );
        }
    }

    private static function owner( $request, $scope ) {
        if ( ! $request || ! method_exists( $request, 'get_header' ) ) return 0;
        $header = trim( (string) $request->get_header( 'authorization' ) );
        if ( ! preg_match( '/^Bearer\s+(slapi_[A-Za-z0-9_-]+)$/iD', $header, $match ) ) return 0;
        $owner = App_API_Tokens::owner_for_token( $match[1], $scope );
        if ( ! $owner ) return 0;
        wp_set_current_user( $owner );
        return (int) $owner;
    }

    private static function allowed( $request, $scope ) { return self::owner( $request, $scope ) > 0; }
    public static function health_permission( $request ) { return self::allowed( $request, 'health:read' ); }
    public static function manual_health_permission( $request ) { return self::allowed( $request, 'health:write' ); }
    public static function sync_permission( $request ) { return self::allowed( $request, 'sync:read' ); }
    public static function imports_permission( $request ) { return self::allowed( $request, 'imports:read' ); }
    public static function reconciliation_read_permission( $request ) { return self::allowed( $request, 'reconciliation:read' ); }
    public static function reconciliation_write_permission( $request ) {
        return self::allowed( $request, 'reconciliation:write' );
    }
    public static function location_permission( $request ) { return self::allowed( $request, 'location:read' ); }

    private static function denied() {
        return new \WP_Error(
            'swimlog_app_api_private_data',
            __( 'This private app API access is not authorized.', 'chriss-swim-training-progress-evaluation' ),
            array( 'status' => 401 )
        );
    }

    private static function response( $data ) {
        if ( is_wp_error( $data ) ) return $data;
        $response = rest_ensure_response( $data );
        $response->header( 'Cache-Control', 'private, no-store' );
        $response->header( 'Pragma', 'no-cache' );
        return $response;
    }

    public static function health_measurements( $request ) {
        $owner = self::owner( $request, 'health:read' );
        if ( ! $owner ) return self::denied();
        require_once __DIR__ . '/class-calendar-measurements.php';
        $start = $request->get_param( 'start' );
        $end = $request->get_param( 'end' );
        if ( ! is_string( $start ) || ! is_string( $end ) ) {
            return new \WP_Error(
                'swimlog_app_api_measurement_range',
                __( 'Choose valid measurement dates.', 'chriss-swim-training-progress-evaluation' ),
                array( 'status' => 400 )
            );
        }
        return self::response( Calendar_Measurements::for_user( $owner, $start, $end ) );
    }

    /** Read only the authenticated owner's manually entered health readings. */
    public static function manual_health_measurements( $request ) {
        $owner = self::owner( $request, 'health:write' );
        if ( ! $owner ) return self::denied();
        require_once __DIR__ . '/class-calendar-measurements.php';
        $start = $request->get_param( 'start' );
        $end = $request->get_param( 'end' );
        if ( ! is_string( $start ) || ! is_string( $end ) ) {
            return new \WP_Error(
                'swimlog_app_api_measurement_range',
                __( 'Choose valid measurement dates.', 'chriss-swim-training-progress-evaluation' ),
                array( 'status' => 400 )
            );
        }
        return self::response( Calendar_Measurements::for_user( $owner, $start, $end, 61, 'manual' ) );
    }

    /** Save one measurement supplied by the owner; the API ignores any client owner identifier. */
    public static function create_manual_health_measurement( $request ) {
        $owner = self::owner( $request, 'health:write' );
        if ( ! $owner ) return self::denied();
        require_once __DIR__ . '/class-health-measurement-store.php';
        $payload = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : null;
        $result = Health_Measurement_Store::save_manual_measurement( $owner, $payload );
        if ( is_wp_error( $result ) ) return $result;
        $counts = is_array( $result['counts'] ?? null ) ? $result['counts'] : array();
        return self::response( array(
            'status' => ! empty( $counts['added'] ) ? 'saved' : 'already_saved',
            'counts' => array(
                'added' => max( 0, (int) ( $counts['added'] ?? 0 ) ),
                'skipped' => max( 0, (int) ( $counts['skipped'] ?? 0 ) ),
            ),
        ) );
    }

    public static function sync_health( $request ) {
        $owner = self::owner( $request, 'sync:read' );
        if ( ! $owner ) return self::denied();
        require_once __DIR__ . '/class-sync-health.php';
        $cards = Sync_Health::for_owner( $owner );
        if ( is_wp_error( $cards ) ) return $cards;
        $safe = array();
        foreach ( (array) $cards as $card ) {
            if ( ! is_array( $card ) ) continue;
            $safe[] = array(
                'name' => (string) ( $card['name'] ?? '' ),
                'enabled' => (bool) ( $card['enabled'] ?? false ),
                'status' => (string) ( $card['status'] ?? 'unknown' ),
                'last_attempt' => $card['last_attempt'] ?? null,
                'last_success' => $card['last_success'] ?? null,
                'last_completed_scan' => $card['last_completed_scan'] ?? null,
                'last_partial_scan' => $card['last_partial_scan'] ?? null,
                'next_scheduled' => $card['next_scheduled'] ?? null,
                'counts' => is_array( $card['counts'] ?? null ) ? $card['counts'] : array(),
                'details' => (string) ( $card['details'] ?? '' ),
            );
        }
        return self::response( array( 'providers' => $safe ) );
    }

    public static function import_diagnostics( $request ) {
        $owner = self::owner( $request, 'imports:read' );
        if ( ! $owner ) return self::denied();
        require_once __DIR__ . '/class-workout-import-diagnostics.php';
        return self::response( Workout_Import_Diagnostics::for_owner( $owner, absint( $request->get_param( 'id' ) ) ) );
    }

    private static function workout_summary( $row ) {
        if ( ! is_object( $row ) ) return null;
        return array(
            'id' => (int) ( $row->id ?? 0 ),
            'type' => (string) ( $row->workout_type ?? '' ),
            'start' => $row->workout_start ?? null,
            'end' => $row->workout_end ?? null,
            'distance_m' => null !== ( $row->total_distance_m ?? null ) ? (float) $row->total_distance_m : null,
            'elapsed_time_ms' => null !== ( $row->elapsed_time_ms ?? null ) ? (int) $row->elapsed_time_ms : null,
            'pool_course_unit' => $row->pool_length_unit ?? null,
            'average_heart_rate' => null !== ( $row->average_heart_rate ?? null ) ? (int) $row->average_heart_rate : null,
        );
    }

    private static function decision_summary( $decision ) {
        if ( ! is_object( $decision ) ) return array( 'status' => 'unreviewed', 'preferred_workout_id' => null, 'revision' => 0 );
        return array(
            'status' => in_array( $decision->status ?? '', array( 'linked', 'dismissed' ), true )
                ? $decision->status
                : 'unreviewed',
            'preferred_workout_id' => null !== ( $decision->preferred_workout_id ?? null )
                ? (int) $decision->preferred_workout_id
                : null,
            'revision' => max( 0, (int) ( $decision->revision ?? 0 ) ),
        );
    }

    public static function candidates( $request ) {
        $owner = self::owner( $request, 'reconciliation:read' );
        if ( ! $owner ) return self::denied();
        require_once __DIR__ . '/class-workout-reconciliation.php';
        $page = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
        $per_page = max( 1, min( 30, absint( $request->get_param( 'per_page' ) ?: 20 ) ) );
        $result = Workout_Reconciliation::candidates( $owner, $page, $per_page );
        if ( is_wp_error( $result ) ) return $result;
        $pairs = array();
        foreach ( (array) ( $result['pairs'] ?? array() ) as $pair ) {
            if ( ! is_array( $pair ) ) continue;
            $pairs[] = array(
                'a' => self::workout_summary( $pair['a'] ?? null ),
                'b' => self::workout_summary( $pair['b'] ?? null ),
                'comparison' => is_array( $pair['comparison'] ?? null ) ? $pair['comparison'] : array(),
                'source_a' => (string) ( $pair['source_a'] ?? 'Unknown source' ),
                'source_b' => (string) ( $pair['source_b'] ?? 'Unknown source' ),
                'completeness_a' => is_array( $pair['quality_a'] ?? null ) ? $pair['quality_a'] : array(),
                'completeness_b' => is_array( $pair['quality_b'] ?? null ) ? $pair['quality_b'] : array(),
                'decision' => self::decision_summary( $pair['decision'] ?? null ),
            );
        }
        return self::response( array(
            'pairs' => $pairs,
            'page' => (int) ( $result['page'] ?? $page ),
            'total_workouts' => max( 0, (int) ( $result['total_workouts'] ?? 0 ) ),
            'pages' => max( 0, (int) ( $result['pages'] ?? 0 ) ),
        ) );
    }

    private static function positive_int( $value, $allow_zero = false ) {
        if ( is_int( $value ) ) $number = $value;
        elseif ( is_string( $value ) && 1 === preg_match( '/^[0-9]+$/D', $value ) ) $number = (int) $value;
        else return false;
        return ( $allow_zero ? $number >= 0 : $number > 0 ) ? $number : false;
    }

    public static function review( $request ) {
        $owner = self::owner( $request, 'reconciliation:write' );
        if ( ! $owner ) return self::denied();
        $payload = $request->get_json_params();
        $allowed = array( 'a', 'b', 'action', 'preferred_workout_id', 'revision' );
        if (
            ! is_array( $payload ) ||
            array_diff( array_keys( $payload ), $allowed ) ||
            array_diff( array( 'a', 'b', 'action', 'revision' ), array_keys( $payload ) )
        ) {
            return new \WP_Error(
                'swimlog_app_api_review',
                __( 'Provide a valid duplicate review selection.', 'chriss-swim-training-progress-evaluation' ),
                array( 'status' => 400 )
            );
        }
        $a = self::positive_int( $payload['a'] );
        $b = self::positive_int( $payload['b'] );
        $revision = self::positive_int( $payload['revision'], true );
        $action = is_string( $payload['action'] ) ? sanitize_key( $payload['action'] ) : '';
        $preferred = self::positive_int( $payload['preferred_workout_id'] ?? 0, true );
        if (
            false === $a || false === $b || false === $revision ||
            $a === $b || ! in_array( $action, array( 'link', 'dismiss', 'clear' ), true ) ||
            false === $preferred
        ) {
            return new \WP_Error(
                'swimlog_app_api_review',
                __( 'Provide a valid duplicate review selection.', 'chriss-swim-training-progress-evaluation' ),
                array( 'status' => 400 )
            );
        }
        require_once __DIR__ . '/class-workout-reconciliation.php';
        $ids = array( $a, $b );
        sort( $ids, SORT_NUMERIC );
        $nonce = wp_create_nonce( 'swimlog_reconcile_' . $ids[0] . '_' . $ids[1] );
        return self::response( Workout_Reconciliation::review( $owner, $a, $b, $action, $preferred, $revision, $nonce ) );
    }

    /** Whitelist route geometry; timestamps and biometric samples stay out of this app projection. */
    public static function route_points( $rows, $workout_start_local = null, $workout_start_gmt = null ) {
        $points = array();
        $base_local = null;
        $base_utc = null;
        try {
            if ( is_string( $workout_start_local ) && is_string( $workout_start_gmt ) ) {
                $base_local = new \DateTimeImmutable( $workout_start_local, wp_timezone() );
                $base_utc = new \DateTimeImmutable( $workout_start_gmt, new \DateTimeZone( 'UTC' ) );
            }
        } catch ( \Exception $error ) {
            $base_local = null;
            $base_utc = null;
        }
        foreach ( (array) $rows as $row ) {
            $latitude = is_object( $row ) ? ( $row->latitude ?? null ) : ( $row['latitude'] ?? null );
            $longitude = is_object( $row ) ? ( $row->longitude ?? null ) : ( $row['longitude'] ?? null );
            if (
                ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ||
                (float) $latitude < -90 || (float) $latitude > 90 ||
                (float) $longitude < -180 || (float) $longitude > 180
            ) continue;
            $point = array( 'latitude' => (float) $latitude, 'longitude' => (float) $longitude );
            $altitude = is_object( $row ) ? ( $row->altitude_m ?? null ) : ( $row['altitude_m'] ?? null );
            if ( is_numeric( $altitude ) && is_finite( (float) $altitude ) && (float) $altitude >= -1000 && (float) $altitude <= 10000 ) $point['altitude_m'] = (float) $altitude;
            foreach ( array( 'horizontal_accuracy_m', 'vertical_accuracy_m' ) as $accuracy_field ) {
                $accuracy = is_object( $row ) ? ( $row->{$accuracy_field} ?? null ) : ( $row[ $accuracy_field ] ?? null );
                if ( is_numeric( $accuracy ) && is_finite( (float) $accuracy ) && (float) $accuracy >= 0 && (float) $accuracy <= 10000 ) $point[ $accuracy_field ] = (float) $accuracy;
            }
            $recorded_at = is_object( $row ) ? ( $row->recorded_at ?? null ) : ( $row['recorded_at'] ?? null );
            if ( is_string( $recorded_at ) && '' !== $recorded_at ) {
                try {
                    $point_local = new \DateTimeImmutable( $recorded_at, wp_timezone() );
                    $point_utc = $base_local && $base_utc
                        ? $base_utc->modify( ( $point_local->getTimestamp() - $base_local->getTimestamp() >= 0 ? '+' : '' ) . ( $point_local->getTimestamp() - $base_local->getTimestamp() ) . ' seconds' )
                        : new \DateTimeImmutable( get_gmt_from_date( $recorded_at, 'Y-m-d H:i:s' ), new \DateTimeZone( 'UTC' ) );
                    $point['time_utc'] = $point_utc->format( 'Y-m-d H:i:s' );
                } catch ( \Exception $error ) {
                    // Keep the valid coordinate but omit an unusable timestamp.
                }
            }
            $distance = is_object( $row ) ? ( $row->distance_m ?? null ) : ( $row['distance_m'] ?? null );
            if ( is_numeric( $distance ) && is_finite( (float) $distance ) && (float) $distance >= 0 ) {
                $point['distance_m'] = (float) $distance;
            }
            $sequence = is_object( $row ) ? ( $row->sequence_no ?? null ) : ( $row['sequence_no'] ?? null );
            if ( is_numeric( $sequence ) && (int) $sequence >= 0 ) $point['sequence_no'] = (int) $sequence;
            $points[] = $point;
        }
        return $points;
    }

    public static function route( $request ) {
        $owner = self::owner( $request, 'location:read' );
        if ( ! $owner ) return self::denied();
        $id = absint( $request->get_param( 'id' ) );
        require_once __DIR__ . '/class-workout.php';
        $workout = Workout::get_for_user( $id, $owner );
        if ( ! $workout ) {
            return new \WP_Error(
                'swimlog_app_api_route',
                __( 'Workout route is unavailable.', 'chriss-swim-training-progress-evaluation' ),
                array( 'status' => 404 )
            );
        }
        $rows = Workout::trackpoints( $id, $owner );
        $workout_start_gmt = get_gmt_from_date( (string) $workout->workout_start, 'Y-m-d H:i:s' );
        return self::response( array( 'workout_id' => $id, 'points' => self::route_points( $rows, (string) $workout->workout_start, $workout_start_gmt ) ) );
    }
}
