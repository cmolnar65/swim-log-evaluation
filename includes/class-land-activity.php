<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Recorded non-swimming activities, private to their owner and separate from swimming analytics. */
final class Land_Activity {
    public static function is_land( $type ) { return in_array( $type, array( 'running', 'walking', 'cycling', 'hiking', 'indoor_rowing' ), true ); }
    public static function enabled() { return ! function_exists( 'apply_filters' ) || true === apply_filters( 'swimlog_land_activity_imports_enabled', true ); }
    public static function garmin_types() {
        return self::enabled() ? array( 'lap_swimming', 'open_water_swimming', 'running', 'walking', 'cycling', 'hiking', 'indoor_rowing' ) : array( 'lap_swimming', 'open_water_swimming' );
    }
    /** Map Garmin Connect subtype keys to the supported canonical activity type. */
    public static function normalize_garmin_type( $type ) {
        if ( ! is_string( $type ) ) return '';
        $type = sanitize_key( $type );
        if ( 'treadmill_running' === $type ) $type = 'running';
        // Garmin ride variants share the canonical FIT cycling sport.
        if ( in_array( $type, array( 'road_biking', 'mountain_biking', 'indoor_cycling', 'gravel_cycling', 'e_biking', 'virtual_ride', 'track_cycling', 'cyclocross' ), true ) ) $type = 'cycling';
        return in_array( $type, self::garmin_types(), true ) ? $type : '';
    }
    public static function authorized( $owner ) {
        return is_user_logged_in() && (int) $owner === (int) get_current_user_id()
            && current_user_can( 'swimlog_view_own_results' ) && current_user_can( 'swimlog_manage_own_workouts' );
    }
    public static function no_cache() {
        // Cache plugins recognize this shared constant; prefixing it would not prevent private-page caching.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Established cache-plugin interoperability constant, only for authorized private owner views.
        if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
        if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) nocache_headers();
    }
    public static function distances( $rows ) {
        $totals = array();
        foreach ( array_keys( self::labels() ) as $type ) { $totals[ $type ] = 0.0; $totals[ $type . '_count' ] = 0; $totals[ $type . '_known' ] = 0; }
        foreach ( (array) $rows as $row ) {
            $type=$row->workout_type??'';if(!self::is_land($type))continue;
            $totals[$type.'_count']++;
            if(null!==($row->total_distance_m??null)){$totals[$type]+=(float)$row->total_distance_m;$totals[$type.'_known']++;}
        }
        return $totals;
    }
    public static function labels() {
        return array( 'running' => __( 'Running', 'chriss-swim-training-progress-evaluation' ), 'walking' => __( 'Walking', 'chriss-swim-training-progress-evaluation' ), 'cycling' => __( 'Cycling', 'chriss-swim-training-progress-evaluation' ), 'hiking' => __( 'Hiking', 'chriss-swim-training-progress-evaluation' ), 'indoor_rowing' => __( 'Indoor Rowing', 'chriss-swim-training-progress-evaluation' ) );
    }
    public static function validate( $parsed ) {
        $w = $parsed['workout'];
        if ( ! self::enabled() ) return new \WP_Error( 'swimlog_land_pending', __( 'Land activity imports are disabled on this site.', 'chriss-swim-training-progress-evaluation' ) );
        if ( 'fit' !== ( $parsed['source'] ?? '' ) || ! self::is_land( $w['workout_type'] ?? '' ) || ! in_array( $w['activity_environment'] ?? null, array( null, 'indoor', 'outdoor' ), true ) || ! empty( $parsed['lengths'] ) ) return self::error();
        $date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $w['workout_start'] ?? '', new \DateTimeZone( 'UTC' ) );
        if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $w['workout_start'] ) return self::error();
        foreach ( array( 'total_distance_m', 'elapsed_time_ms', 'moving_time_ms' ) as $field ) {
            if ( isset( $w[$field] ) && ( ! is_numeric( $w[$field] ) || ! is_finite( (float) $w[$field] ) || $w[$field] < 0 ) ) return self::error();
        }
        if ( isset( $w['elapsed_time_ms'], $w['moving_time_ms'] ) && $w['moving_time_ms'] > $w['elapsed_time_ms'] ) return self::error();
        foreach ( array( 'pool_length_m', 'original_pool_length', 'pool_length_unit', 'primary_stroke', 'avg_swolf', 'equivalent_steps' ) as $field ) if ( isset( $w[$field] ) ) return self::error();
        return true;
    }
    private static function error() { return new \WP_Error( 'swimlog_land_format', __( 'The recorded land activity has invalid summary fields.', 'chriss-swim-training-progress-evaluation' ) ); }
}
