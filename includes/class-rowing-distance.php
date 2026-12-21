<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-land-activity.php';
require_once __DIR__ . '/class-workout-visibility.php';

/** Owner corrections to rowing summaries, kept separately from preserved source files. */
final class Rowing_Distance {
    private static function key( $workout_id ) {
        return '_swimlog_rowing_distance_m_' . absint( $workout_id );
    }

    public static function meters( $value, $unit ) {
        if ( ! in_array( $unit, array( 'm', 'km', 'mi' ), true ) ||
            ( ! is_int( $value ) && ! is_float( $value ) && ! is_string( $value ) ) ||
            ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 ) {
            return new \WP_Error( 'swimlog_rowing_distance', __( 'Enter a non-negative distance in meters, kilometers or miles.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 400 ) );
        }
        $factor = 'mi' === $unit ? 1609.344 : ( 'km' === $unit ? 1000 : 1 );
        $meters = round( (float) $value * $factor, 3 );
        if ( ! is_finite( $meters ) || $meters > 9999999.999 ) {
            return new \WP_Error( 'swimlog_rowing_distance', __( 'The rowing distance is too large.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 400 ) );
        }
        return $meters;
    }

    /** Return an explicit correction, or null when the source remains authoritative. */
    public static function override_m( $owner, $workout_id ) {
        $value = get_user_meta( absint( $owner ), self::key( $workout_id ), true );
        if ( '' === $value ) return null;
        $meters = self::meters( $value, 'm' );
        return is_wp_error( $meters ) ? null : $meters;
    }

    public static function input_value( $meters ) {
        return null === $meters || '' === $meters ? '' : rtrim( rtrim( number_format( (float) $meters, 3, '.', '' ), '0' ), '.' );
    }

    public static function save( $workout_id, $owner, $value, $unit ) {
        $owner = absint( $owner );
        $workout_id = absint( $workout_id );
        $authority = Workout_Visibility::owner_error( $owner );
        if ( $authority ) return $authority;
        if ( ! Land_Activity::authorized( $owner ) ) {
            return new \WP_Error( 'swimlog_rowing_owner', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 404 ) );
        }
        $meters = self::meters( $value, $unit );
        if ( is_wp_error( $meters ) ) return $meters;
        require_once __DIR__ . '/class-workout.php';
        require_once __DIR__ . '/class-importer.php';
        $lock = Importer::owner_lock( $owner );
        if ( is_wp_error( $lock ) ) return $lock;
        try {
            $workout = Workout::get_for_user( $workout_id, $owner );
            if ( ! $workout || 'indoor_rowing' !== $workout->workout_type ) {
                return new \WP_Error( 'swimlog_rowing_owner', __( 'Indoor rowing workout not found.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 404 ) );
            }
            $key = self::key( $workout_id );
            $previous = get_user_meta( $owner, $key, true );
            $stored = number_format( $meters, 3, '.', '' );
            update_user_meta( $owner, $key, $stored );
            if ( (string) get_user_meta( $owner, $key, true ) !== $stored ) {
                return new \WP_Error( 'swimlog_rowing_save', __( 'The rowing distance could not be saved.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) );
            }
            $result = Database::write( 'update', Database::table( 'workouts' ),
                array( 'total_distance_m' => $stored, 'updated_at' => current_time( 'mysql' ) ),
                array( 'id' => $workout_id, 'user_id' => $owner, 'workout_type' => 'indoor_rowing' ),
                array( '%s', '%s' ), array( '%d', '%d', '%s' ) );
            if ( false === $result || ( 0 === $result && ! self::matches( $workout_id, $owner, $meters ) ) ) {
                if ( '' === $previous ) delete_user_meta( $owner, $key );
                else update_user_meta( $owner, $key, $previous );
                return new \WP_Error( 'swimlog_rowing_save', __( 'The rowing distance could not be saved.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) );
            }
            return true;
        } finally {
            Importer::owner_lock( $owner, true );
        }
    }

    private static function matches( $workout_id, $owner, $meters ) {
        $workout = Workout::get_for_user( $workout_id, $owner );
        return $workout && 'indoor_rowing' === $workout->workout_type &&
            null !== $workout->total_distance_m && abs( (float) $workout->total_distance_m - $meters ) < 0.0005;
    }

    public static function forget( $owner, $workout_id ) {
        delete_user_meta( $owner, self::key( $workout_id ) );
    }
}
