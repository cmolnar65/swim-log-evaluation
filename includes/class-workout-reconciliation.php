<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-database.php';
require_once __DIR__ . '/class-land-activity.php';
require_once __DIR__ . '/class-workout.php';

/**
 * Owner-reviewed, non-destructive association of independently stored workouts.
 *
 * No workout, import, health measurement, route, or performance is modified by a
 * review. A linked pair contributes only its preferred workout to aggregate
 * totals; both original recordings remain available in workout details.
 */
final class Workout_Reconciliation {
    const TYPES = array( 'pool', 'open_water', 'running', 'walking', 'cycling', 'hiking', 'indoor_rowing' );

    private static function error( $code, $message, $http = 400 ) {
        return new \WP_Error( 'swimlog_reconcile_' . $code, $message, array( 'status' => $http ) );
    }

    public static function authorized( $owner ) {
        return is_user_logged_in() && (int) $owner > 0 &&
            (int) $owner === (int) get_current_user_id() &&
            current_user_can( 'swimlog_manage_own_workouts' ) &&
            current_user_can( 'swimlog_view_own_results' );
    }

    private static function owner_error( $owner ) {
        return self::authorized( $owner ) ? null : self::error( 'owner', __( 'Only the workout owner can review duplicates.', 'chriss-swim-training-progress-evaluation' ), 403 );
    }

    public static function ready() {
        global $wpdb;
        $table = Database::table( 'workout_reconciliations' );
        $like = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $table ) : addcslashes( $table, '_%\\' );
        return $table === Database::read( 'get_var', $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
    }

    /**
     * SQL predicate that excludes the nonpreferred workout in owner-linked pairs.
     * The alias is an internal, validated SQL identifier supplied by plugin code.
     */
    public static function aggregate_filter_sql( $alias = 'w' ) {
        global $wpdb;
        if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_]*$/D', (string) $alias ) || ! self::ready() ) return '1=1';
        return $wpdb->prepare(
            'NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=' . $alias . '.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>' . $alias . '.id AND (' . $alias . '.id=r.workout_id_a OR ' . $alias . '.id=r.workout_id_b))',
            Database::table( 'workout_reconciliations' ),
            'linked'
        );
    }

    /** Filter summary rows while leaving the underlying workout records untouched. */
    public static function filter_non_preferred_rows( $owner, $rows ) {
        global $wpdb;
        $owner = absint( $owner );
        if ( ! $owner || ! self::ready() ) return (array) $rows;
        $excluded = Database::read( 'get_col', $wpdb->prepare(
            'SELECT CASE WHEN preferred_workout_id=workout_id_a THEN workout_id_b ELSE workout_id_a END FROM %i WHERE owner_id=%d AND status=%s AND preferred_workout_id IS NOT NULL',
            Database::table( 'workout_reconciliations' ), $owner, 'linked'
        ) );
        if ( ! $excluded ) return (array) $rows;
        $excluded = array_fill_keys( array_map( 'absint', $excluded ), true );
        return array_values( array_filter( (array) $rows, static function ( $row ) use ( $excluded, $owner ) {
            $id = is_array( $row ) ? absint( $row['id'] ?? $row['workout_id'] ?? 0 ) : absint( $row->id ?? $row->workout_id ?? 0 );
            $row_owner = is_array( $row ) ? absint( $row['user_id'] ?? $owner ) : absint( $row->user_id ?? $owner );
            return $row_owner === $owner && ! isset( $excluded[ $id ] );
        } ) );
    }

    /** Check whether this owner-linked workout is the nonpreferred side of any pair. */
    public static function is_non_preferred_workout( $owner, $workout_id ) {
        global $wpdb;
        $owner = absint( $owner );
        $workout_id = absint( $workout_id );
        if ( ! $owner || ! $workout_id || ! self::ready() ) return false;
        return 1 === (int) Database::read( 'get_var', $wpdb->prepare(
            'SELECT 1 FROM %i WHERE owner_id=%d AND status=%s AND preferred_workout_id IS NOT NULL AND preferred_workout_id<>%d AND (workout_id_a=%d OR workout_id_b=%d) LIMIT 1',
            Database::table( 'workout_reconciliations' ), $owner, 'linked', $workout_id, $workout_id, $workout_id
        ) );
    }

    /** Cache namespace revision for derived dashboard totals. */
    private static function invalidate_aggregate_cache( $owner ) {
        $key = 'swimlog_reconciliation_aggregate_version';
        update_user_meta( absint( $owner ), $key, (int) get_user_meta( absint( $owner ), $key, true ) + 1 );
    }

    private static function field( $row, $key ) {
        return is_array( $row ) ? ( $row[ $key ] ?? null ) : ( $row->$key ?? null );
    }

    private static function start_seconds( $row ) {
        $raw = self::field( $row, 'workout_start' );
        if ( ! is_string( $raw ) || ! preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $raw ) ) return false;
        return strtotime( $raw . ' UTC' );
    }

    private static function end_seconds( $row, $start ) {
        $end = self::field( $row, 'workout_end' );
        if ( is_string( $end ) && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $end ) ) {
            $parsed = strtotime( $end . ' UTC' );
            if ( false !== $parsed && $parsed > $start ) return $parsed;
        }
        $elapsed = self::field( $row, 'elapsed_time_ms' );
        return is_numeric( $elapsed ) && (float) $elapsed > 0 ? $start + (int) ceil( (float) $elapsed / 1000 ) : null;
    }

    /**
     * Pure, conservative comparison of two sport-identical sessions.
     * Conflicting distance/course measurements remain reviewable, never merged.
     * Missing values never become an assumed zero.
     */
    public static function compare( $left, $right ) {
        $type = self::field( $left, 'workout_type' );
        if ( ! in_array( $type, self::TYPES, true ) || self::field( $right, 'workout_type' ) !== $type ) return null;
        $a = self::start_seconds( $left );
        $b = self::start_seconds( $right );
        if ( false === $a || false === $b ) return null;
        $start_diff = abs( $a - $b );
        if ( $start_diff > 600 ) return null;
        $ae = self::end_seconds( $left, $a );
        $be = self::end_seconds( $right, $b );
        $overlap = null;
        if ( null !== $ae && null !== $be ) {
            $shorter = min( $ae - $a, $be - $b );
            $overlap = $shorter > 0 ? max( 0, min( $ae, $be ) - max( $a, $b ) ) / $shorter : 0;
            if ( $overlap < 0.75 ) return null;
        } elseif ( $start_diff > ( null === $ae && null === $be ? 90 : 120 ) ) {
            return null;
        }
        $environment_a = self::field( $left, 'activity_environment' );
        $environment_b = self::field( $right, 'activity_environment' );
        if ( null !== $environment_a && null !== $environment_b && $environment_a !== $environment_b ) return null;
        $da = self::field( $left, 'total_distance_m' );
        $db = self::field( $right, 'total_distance_m' );
        $both_distance = null !== $da && null !== $db && is_numeric( $da ) && is_numeric( $db ) && (float) $da > 0 && (float) $db > 0;
        $difference = $both_distance ? abs( (float) $da - (float) $db ) / max( (float) $da, (float) $db ) : null;
        // Large differences are only useful as explicit conflicts for nearly
        // identical intervals, not as weak general-purpose matches.
        if ( null !== $difference && $difference > 0.15 && ( $start_diff > 120 || null === $overlap || $overlap < 0.90 ) ) return null;
        if ( ! $both_distance && $start_diff > 120 ) return null;
        $course_conflict = 'pool' === $type && null !== self::field( $left, 'pool_length_unit' ) &&
            null !== self::field( $right, 'pool_length_unit' ) &&
            self::field( $left, 'pool_length_unit' ) !== self::field( $right, 'pool_length_unit' );
        $conflicts = array();
        if ( null !== $difference && $difference > 0.10 ) $conflicts[] = 'distance';
        if ( $course_conflict ) $conflicts[] = 'pool_course';
        $hr_a = self::field( $left, 'average_heart_rate' );
        $hr_b = self::field( $right, 'average_heart_rate' );
        if ( null !== $hr_a && null !== $hr_b && abs( (float) $hr_a - (float) $hr_b ) > 10 ) $conflicts[] = 'heart_rate';
        $elapsed_a = self::field( $left, 'elapsed_time_ms' );
        $elapsed_b = self::field( $right, 'elapsed_time_ms' );
        if ( $elapsed_a > 0 && $elapsed_b > 0 && abs( (float) $elapsed_a - (float) $elapsed_b ) / max( (float) $elapsed_a, (float) $elapsed_b ) > 0.15 ) $conflicts[] = 'elapsed_time';
        return array(
            'classification' => $conflicts ? 'conflicting' : ( $both_distance ? 'likely' : 'possible' ),
            'start_delta_seconds' => $start_diff,
            'overlap_fraction' => $overlap,
            'distance_difference_fraction' => $difference,
            'missing_distance' => ! $both_distance,
            'conflicts' => $conflicts,
        );
    }

    /** Provider labels are safe summaries; never expose source IDs or filenames. */
    public static function source( $owner, $workout ) {
        global $wpdb;
        $id = (int) self::field( $workout, 'id' );
        if ( ! self::authorized( $owner ) || ! $id || (int) self::field( $workout, 'user_id' ) !== (int) $owner ) return '';
        $type = (string) self::field( $workout, 'source_type' );
        if ( 'health_connect' === $type ) return 'Health Connect';
        if ( 'manual' === $type || 'manual_workout' === $type ) return 'Manual';
        $row = Database::read( 'get_row', $wpdb->prepare(
            "SELECT source_type,source_provider FROM %i WHERE workout_id=%d AND user_id=%d AND import_status='complete' ORDER BY id ASC LIMIT 1",
            Database::table( 'imports' ), $id, $owner
        ) );
        if ( $row && 'garmin' === (string) $row->source_provider ) return 'Garmin';
        if ( $row && 'fit' === (string) $row->source_type ) return 'FIT upload';
        if ( $row && 'csv' === (string) $row->source_type ) return 'CSV upload';
        if ( $row && 'tcx' === (string) $row->source_type ) return 'TCX upload';
        if ( $row && 'gpx' === (string) $row->source_type ) return 'GPX upload';
        return $row ? 'Imported file' : ( 'import' === $type ? 'Imported workout' : 'Manual' );
    }

    public static function completeness( $owner, $workout ) {
        global $wpdb;
        if ( self::owner_error( $owner ) ) return array();
        $id = (int) self::field( $workout, 'id' );
        if ( $id <= 0 || (int) self::field( $workout, 'user_id' ) !== (int) $owner ) return array();
        $counts = Database::read( 'get_row', $wpdb->prepare(
            'SELECT (SELECT COUNT(*) FROM %i WHERE workout_id=%d) AS laps, (SELECT COUNT(*) FROM %i WHERE workout_id=%d) AS lengths, (SELECT COUNT(*) FROM %i WHERE workout_id=%d AND latitude IS NOT NULL AND longitude IS NOT NULL) AS gps_points, (SELECT COUNT(*) FROM %i WHERE workout_id=%d AND user_id=%d) AS heart_rate_samples',
            Database::table( 'laps' ), $id, Database::table( 'lengths' ), $id,
            Database::table( 'trackpoints' ), $id, Database::table( 'health_connect_heart_rate_samples' ), $id, $owner
        ) );
        return array(
            'distance' => null !== self::field( $workout, 'total_distance_m' ),
            'elapsed_time' => null !== self::field( $workout, 'elapsed_time_ms' ),
            'average_heart_rate' => null !== self::field( $workout, 'average_heart_rate' ),
            'max_heart_rate' => null !== self::field( $workout, 'max_heart_rate' ),
            'cadence' => null !== self::field( $workout, 'average_cadence' ),
            'laps' => (int) ( $counts->laps ?? 0 ),
            'lengths' => (int) ( $counts->lengths ?? 0 ),
            'gps_points' => (int) ( $counts->gps_points ?? 0 ),
            'heart_rate_samples' => (int) ( $counts->heart_rate_samples ?? 0 ),
        );
    }

    private static function canonical_ids( $a, $b ) {
        $a = absint( $a ); $b = absint( $b );
        return $a && $b && $a !== $b ? array( min( $a, $b ), max( $a, $b ) ) : null;
    }

    public static function decision( $owner, $a, $b ) {
        global $wpdb;
        if ( self::owner_error( $owner ) ) return null;
        $ids = self::canonical_ids( $a, $b );
        if ( ! $ids || ! self::ready() ) return null;
        return Database::read( 'get_row', $wpdb->prepare(
            'SELECT * FROM %i WHERE owner_id=%d AND workout_id_a=%d AND workout_id_b=%d',
            Database::table( 'workout_reconciliations' ), $owner, $ids[0], $ids[1]
        ) );
    }

    /** Scan one bounded page; candidates are same-sport, nearby sessions only. */
    public static function candidates( $owner, $page = 1, $per_page = 20 ) {
        global $wpdb;
        if ( $e = self::owner_error( $owner ) ) return $e;
        if ( ! self::ready() ) return self::error( 'upgrade', __( 'The duplicate review upgrade is incomplete.', 'chriss-swim-training-progress-evaluation' ), 503 );
        $page = max( 1, (int) $page ); $per_page = max( 1, min( 30, (int) $per_page ) );
        $offset = ( $page - 1 ) * $per_page;
        $workouts = Database::table( 'workouts' );
        $rows = Database::read( 'get_results', $wpdb->prepare(
            'SELECT * FROM %i WHERE user_id=%d ORDER BY workout_start DESC,id DESC LIMIT %d OFFSET %d',
            $workouts, $owner, $per_page, $offset
        ) );
        $pairs = array();
        foreach ( (array) $rows as $workout ) {
            if ( Land_Activity::is_land( $workout->workout_type ) && ! Land_Activity::authorized( $owner ) ) continue;
            $other_rows = Database::read( 'get_results', $wpdb->prepare(
                'SELECT * FROM %i WHERE user_id=%d AND workout_type=%s AND id<%d AND ABS(TIMESTAMPDIFF(SECOND,workout_start,%s))<=600 ORDER BY ABS(TIMESTAMPDIFF(SECOND,workout_start,%s)) ASC,id DESC LIMIT 30',
                $workouts, $owner, $workout->workout_type, $workout->id, $workout->workout_start, $workout->workout_start
            ) );
            foreach ( (array) $other_rows as $other ) {
                $comparison = self::compare( $workout, $other );
                if ( null === $comparison ) continue;
                if ( self::source( $owner, $workout ) === self::source( $owner, $other ) ) continue;
                $pair = self::canonical_ids( $workout->id, $other->id );
                $pairs[] = array(
                    'a' => $workout,
                    'b' => $other,
                    'comparison' => $comparison,
                    'source_a' => self::source( $owner, $workout ),
                    'source_b' => self::source( $owner, $other ),
                    'quality_a' => self::completeness( $owner, $workout ),
                    'quality_b' => self::completeness( $owner, $other ),
                    'decision' => self::decision( $owner, $pair[0], $pair[1] ),
                );
            }
        }
        $total = (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id=%d', $workouts, $owner ) );
        return array( 'pairs' => $pairs, 'page' => $page, 'total_workouts' => $total, 'pages' => (int) ceil( $total / $per_page ) );
    }

    /**
     * Optimistic revision + nonce. Never modifies either workout.
     * Link = choose which record contributes to totals for this pair; no physical merge or hiding from workout history.
     */
    public static function review( $owner, $a, $b, $action, $preferred, $revision, $nonce ) {
        global $wpdb;
        if ( $e = self::owner_error( $owner ) ) return $e;
        $ids = self::canonical_ids( $a, $b );
        if ( ! $ids || ! in_array( $action, array( 'link', 'dismiss', 'clear' ), true ) || ! is_int( $revision ) || $revision < 0 ) return self::error( 'input', __( 'Invalid duplicate review selection.', 'chriss-swim-training-progress-evaluation' ) );
        if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'swimlog_reconcile_' . $ids[0] . '_' . $ids[1] ) ) return self::error( 'nonce', __( 'Reload this comparison before saving.', 'chriss-swim-training-progress-evaluation' ), 403 );
        if ( ! self::ready() ) return self::error( 'upgrade', __( 'The duplicate review upgrade is incomplete.', 'chriss-swim-training-progress-evaluation' ), 503 );
        $a_row = Workout::get_for_user( $ids[0], $owner );
        $b_row = Workout::get_for_user( $ids[1], $owner );
        if ( ! $a_row || ! $b_row ) return self::error( 'missing', __( 'One of these workouts is no longer available.', 'chriss-swim-training-progress-evaluation' ), 404 );
        if ( null === self::compare( $a_row, $b_row ) || self::source( $owner, $a_row ) === self::source( $owner, $b_row ) ) return self::error( 'changed', __( 'These workouts no longer qualify as a cross-source match.', 'chriss-swim-training-progress-evaluation' ), 409 );
        $preferred = absint( $preferred );
        if ( 'link' === $action && ! in_array( $preferred, $ids, true ) ) return self::error( 'preferred', __( 'Select one of the compared workouts as preferred.', 'chriss-swim-training-progress-evaluation' ) );
        $table = Database::table( 'workout_reconciliations' );
        $current = self::decision( $owner, $ids[0], $ids[1] );
        if ( ( $current ? (int) $current->revision : 0 ) !== $revision ) return self::error( 'conflict', __( 'This review changed. Reload before saving.', 'chriss-swim-training-progress-evaluation' ), 409 );
        if ( 'clear' === $action ) {
            if ( ! $current ) return self::error( 'conflict', __( 'No saved review remains.', 'chriss-swim-training-progress-evaluation' ), 409 );
            $result = Database::write( 'query', $wpdb->prepare( 'DELETE FROM %i WHERE id=%d AND owner_id=%d AND revision=%d', $table, $current->id, $owner, $revision ) );
        } elseif ( $current ) {
            $result = Database::write( 'query', $wpdb->prepare(
                'UPDATE %i SET status=%s,preferred_workout_id=%s,revision=revision+1,updated_at_gmt=%s WHERE id=%d AND owner_id=%d AND revision=%d',
                $table, $action === 'link' ? 'linked' : 'dismissed',
                $action === 'link' ? (string) $preferred : null, gmdate( 'Y-m-d H:i:s' ), $current->id, $owner, $revision
            ) );
        } else {
            $result = Database::write( 'query', $wpdb->prepare(
                'INSERT IGNORE INTO %i (owner_id,workout_id_a,workout_id_b,preferred_workout_id,status,revision,created_at_gmt,updated_at_gmt) VALUES (%d,%d,%d,%s,%s,1,%s,%s)',
                $table, $owner, $ids[0], $ids[1], $action === 'link' ? (string) $preferred : null,
                $action === 'link' ? 'linked' : 'dismissed', gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s' )
            ) );
        }
        if ( 1 !== $result ) return self::error( 'conflict', __( 'The review was not saved. Reload and try again.', 'chriss-swim-training-progress-evaluation' ), 409 );
        self::invalidate_aggregate_cache( $owner );
        Land_Activity::no_cache();
        return array( 'status' => 'clear' === $action ? 'unreviewed' : ( 'link' === $action ? 'linked' : 'dismissed' ), 'preferred_workout_id' => 'link' === $action ? $preferred : null );
    }

    /** Invoked inside an owner's existing workout-deletion transaction. */
    public static function delete_workout_decisions( $owner, $id ) {
        global $wpdb;
        if ( ! self::ready() ) return true;
        $deleted = false !== Database::write( 'query', $wpdb->prepare(
            'DELETE FROM %i WHERE owner_id=%d AND (workout_id_a=%d OR workout_id_b=%d)',
            Database::table( 'workout_reconciliations' ), $owner, $id, $id
        ) );
        if ( $deleted ) self::invalidate_aggregate_cache( $owner );
        return $deleted;
    }

    public static function deleted_user( $owner ) {
        if ( ! absint( $owner ) || ! self::ready() ) return;
        Database::write( 'delete', Database::table( 'workout_reconciliations' ), array( 'owner_id' => absint( $owner ) ) );
        delete_user_meta( absint( $owner ), 'swimlog_reconciliation_aggregate_version' );
    }
}
