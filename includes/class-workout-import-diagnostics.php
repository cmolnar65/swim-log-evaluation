<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-database.php';
require_once __DIR__ . '/class-workout.php';
require_once __DIR__ . '/class-workout-reconciliation.php';

/**
 * Read-only diagnostics of stored workout provenance and data coverage.
 *
 * This is an owner-only record inventory, NOT proof that a particular provider
 * measured each normalized field. Rebuild/merge/visibility decisions are never
 * triggered by these diagnostics. No credentials, source identifiers, filenames,
 * hashes, private notes, raw samples, or route coordinates are returned.
 */
final class Workout_Import_Diagnostics {
    const FIELDS = array(
        'total_distance_m' => 'Distance',
        'elapsed_time_ms' => 'Elapsed time',
        'moving_time_ms' => 'Moving time',
        'average_heart_rate' => 'Average heart rate',
        'max_heart_rate' => 'Maximum heart rate',
        'average_cadence' => 'Average cadence',
        'max_cadence' => 'Maximum cadence',
        'device_manufacturer' => 'Device manufacturer',
        'device_model' => 'Device model',
    );
    const HC_SUMMARY = array(
        'total_calories_kcal' => 'Total calories',
        'active_calories_kcal' => 'Active calories',
        'average_speed_mps' => 'Average speed',
        'maximum_speed_mps' => 'Maximum speed',
        'elevation_gain_m' => 'Elevation gain',
        'floors_climbed' => 'Floors climbed',
    );
    const HC_SERIES = array(
        'segments' => 'Exercise segments',
        'speed_samples' => 'Speed samples',
        'step_cadence_samples' => 'Step cadence samples',
        'cycling_cadence_samples' => 'Cycling cadence samples',
        'power_samples' => 'Power samples',
    );

    private static function denied() {
        return new \WP_Error( 'swimlog_diagnostics_not_found', __( 'Workout diagnostics are unavailable.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 404 ) );
    }

    /** Distinguishes unknown, recorded zero, and positive nonzero values. */
    public static function status( $value ) {
        if ( null === $value || '' === $value ) return 'missing';
        if ( is_numeric( $value ) && (float) $value === 0.0 ) return 'zero';
        return 'recorded';
    }

    public static function field_statuses( $row, array $mapping ) {
        $result = array();
        foreach ( $mapping as $name => $label ) {
            $value = is_array( $row ) ? ( $row[$name] ?? null ) : ( $row->$name ?? null );
            $result[$name] = array( 'label' => $label, 'status' => self::status( $value ) );
        }
        return $result;
    }

    /** Provider/format labels, not stable source keys or unverified origin claims. */
    public static function source_label( $source_type, $provider = '' ) {
        if ( 'garmin' === $provider ) return 'Garmin';
        if ( 'health_connect' === $source_type ) return 'Health Connect';
        if ( in_array( $source_type, array( 'manual', 'manual_workout' ), true ) ) return 'Manual entry';
        $labels = array( 'fit' => 'FIT file', 'csv' => 'CSV file', 'gpx' => 'GPX file', 'tcx' => 'TCX file' );
        return $labels[$source_type] ?? 'Imported activity';
    }

    /** Health Connect details are an inventory, never the raw JSON itself. */
    public static function detail_inventory( $json ) {
        $details = is_string( $json ) ? json_decode( $json, true ) : null;
        $valid = is_array( $details );
        $summary = self::field_statuses( $valid ? $details : array(), self::HC_SUMMARY );
        $series = array();
        foreach ( self::HC_SERIES as $name => $label ) {
            $series[$name] = array( 'label' => $label, 'count' => $valid && isset( $details[$name] ) && is_array( $details[$name] ) ? count( $details[$name] ) : 0 );
        }
        return array(
            'details_stored' => $valid,
            'summary' => $summary,
            'series' => $series,
        );
    }

    /** Count-only, owner-scoped, with no implicit source attribution. */
    private static function normalized_counts( $owner, $id ) {
        global $wpdb;
        $workouts = Database::table( 'workouts' );
        $counts = Database::read( 'get_row', $wpdb->prepare(
            'SELECT (SELECT COUNT(*) FROM %i x INNER JOIN %i w ON w.id=x.workout_id WHERE w.id=%d AND w.user_id=%d) AS laps, ' .
            '(SELECT COUNT(*) FROM %i x INNER JOIN %i w ON w.id=x.workout_id WHERE w.id=%d AND w.user_id=%d) AS lengths, ' .
            '(SELECT COUNT(*) FROM %i x INNER JOIN %i w ON w.id=x.workout_id WHERE w.id=%d AND w.user_id=%d AND x.latitude IS NOT NULL AND x.longitude IS NOT NULL) AS gps_points, ' .
            '(SELECT COUNT(*) FROM %i x WHERE x.workout_id=%d AND x.user_id=%d) AS heart_rate_samples',
            Database::table( 'laps' ), $workouts, $id, $owner,
            Database::table( 'lengths' ), $workouts, $id, $owner,
            Database::table( 'trackpoints' ), $workouts, $id, $owner,
            Database::table( 'health_connect_heart_rate_samples' ), $id, $owner
        ) );
        if ( ! empty( $wpdb->last_error ) || ! $counts ) return null;
        return array(
            'laps' => (int) ( $counts->laps ?? 0 ),
            'lengths' => (int) ( $counts->lengths ?? 0 ),
            'gps_points' => (int) ( $counts->gps_points ?? 0 ),
            'heart_rate_samples' => (int) ( $counts->heart_rate_samples ?? 0 ),
        );
    }

    /**
     * Returns only safe structured inventory fields for an owned workout.
     * Source rows may coexist when FIT/CSV etc. are intentionally attached.
     * Unknown provenance is stated explicitly; NEVER invent source attribution.
     */
    public static function for_owner( $owner, $workout_id ) {
        global $wpdb;
        $owner = absint( $owner );
        $workout_id = absint( $workout_id );
        if ( ! Workout_Reconciliation::authorized( $owner ) || ! $workout_id ) return self::denied();
        $workout = Workout::get_for_user( $workout_id, $owner );
        if ( ! $workout ) return self::denied();
        if ( Land_Activity::is_land( $workout->workout_type ) && ! Land_Activity::authorized( $owner ) ) return self::denied();

        $imports = Database::read( 'get_results', $wpdb->prepare(
            'SELECT id,source_type,source_provider,import_status,imported_at ' .
            'FROM %i WHERE user_id=%d AND workout_id=%d ORDER BY id ASC LIMIT 101',
            Database::table( 'imports' ), $owner, $workout_id
        ) );
        if ( ! empty( $wpdb->last_error ) ) return new \WP_Error( 'swimlog_diagnostics_storage', __( 'Unable to read import diagnostics.', 'chriss-swim-training-progress-evaluation' ) );

        $sources = array();
        $source_records_truncated = count( (array) $imports ) > 100;
        foreach ( array_slice( (array) $imports, 0, 100 ) as $import ) {
            $sources[] = array(
                'kind' => self::source_label( (string) $import->source_type, (string) ( $import->source_provider ?? '' ) ),
                'format' => strtoupper( (string) $import->source_type ),
                'status' => in_array( $import->import_status, array( 'complete', 'pending', 'failed', 'processing' ), true ) ? $import->import_status : 'unknown',
                'authority' => (int) ( $workout->authoritative_import_id ?? 0 ) === (int) $import->id,
                'imported_at' => $import->imported_at,
            );
        }
        $health = Database::read( 'get_row', $wpdb->prepare(
            'SELECT details_json,possible_duplicate,created_at_utc FROM %i WHERE user_id=%d AND workout_id=%d',
            Database::table( 'health_connect_activities' ), $owner, $workout_id
        ) );
        if ( ! empty( $wpdb->last_error ) ) return new \WP_Error( 'swimlog_diagnostics_storage', __( 'Unable to read import diagnostics.', 'chriss-swim-training-progress-evaluation' ) );
        if ( $health ) {
            $sources[] = array(
                'kind' => 'Health Connect',
                'format' => 'HEALTH CONNECT',
                'status' => 'complete',
                'authority' => false,
                'imported_at' => $health->created_at_utc,
            );
        }
        if ( ! $sources ) {
            $sources[] = array(
                'kind' => self::source_label( (string) ( $workout->source_type ?? '' ) ),
                'format' => 'NOT RECORDED',
                'status' => 'not_recorded',
                'authority' => false,
                'imported_at' => null,
            );
        }
        $metrics = self::field_statuses( $workout, self::FIELDS );
        $counts = self::normalized_counts( $owner, $workout_id );
        if ( null === $counts ) return new \WP_Error( 'swimlog_diagnostics_storage', __( 'Unable to read import diagnostics.', 'chriss-swim-training-progress-evaluation' ) );
        $hc = self::detail_inventory( $health ? $health->details_json : null );
        $notices = array();
        if ( 'missing' === $metrics['total_distance_m']['status'] ) $notices[] = 'distance_missing';
        if ( 'missing' === $metrics['elapsed_time_ms']['status'] ) $notices[] = 'duration_missing';
        if ( 0 === $counts['gps_points'] ) $notices[] = 'no_recorded_route';
        if ( 0 === $counts['laps'] ) $notices[] = 'no_recorded_laps';
        if ( $health && (int) $health->possible_duplicate ) $notices[] = 'possible_cross_source_duplicate';
        if ( $health && ! $hc['details_stored'] ) $notices[] = 'no_health_connect_detail_payload';
        if ( count( $sources ) > 1 ) $notices[] = 'multiple_attached_sources';
        if ( $source_records_truncated ) $notices[] = 'additional_source_records_not_shown';
        foreach ( $sources as $source ) if ( in_array( $source['status'], array( 'failed', 'pending', 'processing' ), true ) ) {
            $notices[] = 'source_requires_attention';
            break;
        }
        return array(
            'workout_id' => $workout_id,
            'workout_type' => $workout->workout_type,
            'sources' => $sources,
            'source_records_truncated' => $source_records_truncated,
            'metrics' => $metrics,
            'counts' => $counts,
            'health_connect' => $hc,
            'has_health_connect' => (bool) $health,
            'notices' => array_values( array_unique( $notices ) ),
            'possible_duplicate' => (bool) ( $health && (int) $health->possible_duplicate ),
            'attribution' => 'source_record_only',
        );
    }
}
