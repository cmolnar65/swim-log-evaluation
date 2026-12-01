<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Private calendar projection; never exposes storage identities or raw provenance. */
final class Calendar_Measurements {
    public static function authorized( $owner ) {
        return is_int( $owner ) && $owner > 0 && is_user_logged_in() && $owner === (int) get_current_user_id()
            && current_user_can( 'swimlog_view_own_results' ) && current_user_can( 'swimlog_manage_own_workouts' );
    }

    public static function range( $start, $end, $maximum_span_days = 61 ) {
        if ( ! is_string( $start ) || ! is_string( $end ) ) return self::error( 'date', 400 );
        $tz = new \DateTimeZone( 'UTC' );
        $a = \DateTimeImmutable::createFromFormat( '!Y-m-d', $start, $tz );
        $b = \DateTimeImmutable::createFromFormat( '!Y-m-d', $end, $tz );
        if ( ! $a || ! $b || $a->format( 'Y-m-d' ) !== $start || $b->format( 'Y-m-d' ) !== $end || $b < $a || $a->diff( $b )->days > absint( $maximum_span_days ) ) return self::error( 'date', 400 );
        return array( 'start' => $start, 'end' => $end, 'end_exclusive' => $b->modify( '+1 day' )->format( 'Y-m-d' ) );
    }

    private static function error( $code, $status = 403 ) {
        return new \WP_Error( 'swimlog_health_calendar_' . $code,
            'date' === $code ? __( 'Choose valid calendar dates spanning no more than 62 inclusive days.', 'chriss-swim-training-progress-evaluation' ) :
            ( 'dense' === $code ? __( 'This measurement range is too large. Choose fewer days.', 'chriss-swim-training-progress-evaluation' ) :
            __( 'Private calendar measurements are unavailable.', 'chriss-swim-training-progress-evaluation' ) ),
            array( 'status' => $status ) );
    }

    private static function envelope( $json, $key ) {
        if ( ! is_string( $json ) || strlen( $json ) > 16384 ) return null;
        $value = json_decode( $json, true, 8 );
        return is_array( $value ) && isset( $value['version'] ) && 1 === $value['version'] && isset( $value[ $key ] ) && is_array( $value[ $key ] ) ? $value[ $key ] : null;
    }

    private static function day( &$days, $date ) {
        if ( ! isset( $days[ $date ] ) ) $days[ $date ] = array( 'date' => $date, 'reports' => array(), 'readings' => array(), 'aggregates' => array(), 'sleep_periods' => array() );
    }

    /** Derive elapsed time only from verified UTC boundaries; local wake time supplies the day. */
    public static function sleep_periods( $context ) {
        require_once __DIR__ . '/class-health-measurement-store.php';
        if ( ! is_array( $context ) ) return array();
        $periods = array();
        foreach ( array( 'sleep', 'next_sleep' ) as $prefix ) {
            $start = Health_Measurement_Store::timestamp( $context[ $prefix . '_start_utc' ] ?? null );
            $end = Health_Measurement_Store::timestamp( $context[ $prefix . '_end_utc' ] ?? null );
            $local_end = Health_Measurement_Store::timestamp( $context[ $prefix . '_end_local' ] ?? null, false );
            if ( is_wp_error( $start ) || is_wp_error( $end ) || is_wp_error( $local_end ) ) continue;
            $a = new \DateTimeImmutable( $start );
            $b = new \DateTimeImmutable( $end );
            $seconds = (float) $b->format( 'U.u' ) - (float) $a->format( 'U.u' );
            // Refuse reversed, zero or implausibly long windows instead of inventing sleep.
            if ( $seconds < 1 || $seconds > 36 * 3600 ) continue;
            $wake = new \DateTimeImmutable( $local_end, new \DateTimeZone( 'UTC' ) );
            if ( abs( $wake->getTimestamp() - $b->getTimestamp() ) > 14 * 3600 ) continue;
            $local_start = Health_Measurement_Store::timestamp( $context[ $prefix . '_start_local' ] ?? null, false );
            if ( is_wp_error( $local_start ) ) $local_start = null;
            if ( null !== $local_start ) {
                $bed = new \DateTimeImmutable( $local_start, new \DateTimeZone( 'UTC' ) );
                if ( abs( $bed->getTimestamp() - $a->getTimestamp() ) > 14 * 3600 ) $local_start = null;
            }
            $key = $start . '|' . $end;
            $periods[ $key ] = array( 'source' => 'Garmin', 'date' => substr( $local_end, 0, 10 ),
                'start_utc' => $start, 'end_utc' => $end, 'start_local' => $local_start, 'end_local' => $local_end,
                'duration_seconds' => (int) floor( $seconds ) );
        }
        return array_values( $periods );
    }

    /** Indexed, bounded owner queries; derived sleep does not alter stored measurement dates. */
    public static function for_user( $owner, $start, $end, $maximum_span_days = 61, $provider_filter = null ) {
        global $wpdb;
        if ( ! self::authorized( $owner ) ) return self::error( 'forbidden' );
        if ( null !== $provider_filter && 'manual' !== $provider_filter ) return self::error( 'provider' );
        $range = self::range( $start, $end, $maximum_span_days );
        if ( is_wp_error( $range ) ) return $range;
        require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-measurement-store.php';
        $reports_table = Database::table( 'health_reports' );
        $measurements_table = Database::table( 'health_measurements' );
        $report_sql = 'SELECT category,provider,provider_date,summary_json,context_json,fetched_at_utc FROM %i WHERE user_id = %d AND provider_date >= %s AND provider_date < %s';
        $report_args = array( $reports_table, $owner, ( new \DateTimeImmutable( $start ) )->modify( '-2 days' )->format( 'Y-m-d' ), ( new \DateTimeImmutable( $range['end_exclusive'] ) )->modify( '+2 days' )->format( 'Y-m-d' ) );
        if ( null !== $provider_filter ) {
            $report_sql .= ' AND provider = %s';
            $report_args[] = $provider_filter;
        }
        $reports = Database::read( 'get_results', $wpdb->prepare( $report_sql . ' ORDER BY provider_date,category,id LIMIT 501', $report_args ) );
        if ( ! empty( $wpdb->last_error ) ) return self::error( 'read', 500 );
        $row_sql = 'SELECT m.*, EXISTS (SELECT 1 FROM %i p WHERE p.user_id = %d AND p.provider = m.provider AND p.category = m.category AND p.record_role = m.record_role AND p.observed_at_utc = m.observed_at_utc AND p.id != m.id) AS has_conflict FROM %i m WHERE m.user_id = %d AND m.calendar_date >= %s AND m.calendar_date < %s';
        $row_args = array( $measurements_table, $owner, $measurements_table, $owner, $range['start'], $range['end_exclusive'] );
        if ( null !== $provider_filter ) {
            $row_sql .= ' AND m.provider = %s';
            $row_args[] = $provider_filter;
        }
        $rows = Database::read( 'get_results', $wpdb->prepare( $row_sql . ' ORDER BY m.calendar_date,m.observed_at_utc,m.id LIMIT 2001', $row_args ) );
        if ( ! empty( $wpdb->last_error ) ) return self::error( 'read', 500 );
        if ( count( (array) $reports ) > 500 || count( (array) $rows ) > 2000 ) return self::error( 'dense', 413 );
        $days = array();
        $invalid = 0;
        $sleep = array();
        foreach ( (array) $reports as $report ) {
            $source = self::envelope( $report->summary_json, 'values' );
            $values = null !== $source ? Health_Measurement_Store::normalize_values( $report->category, $source, true ) : null;
            if ( ! in_array( $report->provider, array( 'garmin', 'ihealth', 'manual' ), true ) || null === $values || is_wp_error( $values ) ) { ++$invalid; continue; }

            $window = array();
            $context = self::envelope( $report->context_json, 'context' );
            foreach ( array( 'window_start_utc', 'window_end_utc', 'window_start_local', 'window_end_local', 'sleep_start_utc', 'sleep_end_utc', 'sleep_start_local', 'sleep_end_local', 'next_sleep_start_utc', 'next_sleep_end_utc', 'next_sleep_start_local', 'next_sleep_end_local', 'latest_time_utc', 'latest_time_local' ) as $key ) {
                if ( ! isset( $context[ $key ] ) ) continue;
                $time = Health_Measurement_Store::timestamp( $context[ $key ], false !== strpos( $key, '_utc' ) );
                if ( ! is_wp_error( $time ) ) $window[ $key ] = $time;
            }
            if ( 'garmin' === $report->provider && 'spo2' === $report->category ) {
                foreach ( self::sleep_periods( $window ) as $period ) {
                    if ( $period['date'] < $start || $period['date'] > $end ) continue;
                    $key = $period['start_utc'] . '|' . $period['end_utc'];
                    // Same interval in adjacent sleep/next-sleep reports displays once.
                    if ( ! isset( $sleep[ $key ] ) || $report->fetched_at_utc >= $sleep[ $key ]['fetched'] ) {
                        $sleep[ $key ] = array( 'period' => $period, 'fetched' => $report->fetched_at_utc );
                    }
                }
            }
            if ( ! $values || $report->provider_date < $start || $report->provider_date > $end ) continue;
            self::day( $days, $report->provider_date );
            $source = 'garmin' === $report->provider ? 'Garmin' : ( 'ihealth' === $report->provider ? 'iHealth' : 'Manual' );
            $days[ $report->provider_date ]['reports'][] = array( 'category' => $report->category, 'source' => $source, 'role' => 'provider_report', 'values' => $values, 'window' => $window );
        }
        foreach ( (array) $rows as $row ) {
            $source = self::envelope( $row->values_json, 'values' );
            $manual = 'manual' === $row->provider;
            $values = null !== $source ? Health_Measurement_Store::normalize_values( $row->category, $source, false, $manual ) : null;
            if ( ! in_array( $row->provider, array( 'garmin', 'ihealth', 'manual' ), true ) || ! in_array( $row->record_role, array( 'sample', 'hourly_average', 'sleep_average', 'calculated_mean' ), true ) || ( 'spo2' !== $row->category && 'sample' !== $row->record_role ) ) { ++$invalid; continue; }
            if ( null === $values || is_wp_error( $values ) ) {
                // Raw-only body composition is kept private and is not a normalized calendar reading.
                if ( 'ihealth' === $row->provider && 'body_composition' === $row->category && is_array( $source ) && ! $source ) continue;
                ++$invalid;
                continue;
            }
            if ( ! $values || ( 'ihealth' === $row->provider && 'body_composition' === $row->category && ! $source ) ) continue;
            $utc = null === $row->observed_at_utc ? null : Health_Measurement_Store::timestamp( $row->observed_at_utc );
            $local = null === $row->source_local_time ? null : Health_Measurement_Store::timestamp( $row->source_local_time, false );
            if ( is_wp_error( $utc ) || is_wp_error( $local ) || ! in_array( $row->date_basis, array( 'provider_calendar', 'source_local', 'site_timezone' ), true ) ) { ++$invalid; continue; }
            if ( null !== $row->source_offset_seconds ) {
                $offset = (int) $row->source_offset_seconds;
                if ( abs( $offset ) > 50400 || null === $utc || null === $local || ( new \DateTimeImmutable( $utc ) )->modify( ( $offset >= 0 ? '+' : '' ) . $offset . ' seconds' )->format( 'Y-m-d H:i:s.u' ) !== ( new \DateTimeImmutable( $local, new \DateTimeZone( 'UTC' ) ) )->format( 'Y-m-d H:i:s.u' ) ) { ++$invalid; continue; }
            }
            $provenance = self::envelope( $row->provenance_json, 'source' );
            if ( in_array( 'weight', $provenance['deduplicated_values'] ?? array(), true ) ) unset( $values['weight'] );
            if ( ! $values ) continue;
            $source = 'garmin' === $row->provider ? 'Garmin' : ( 'ihealth' === $row->provider ? 'iHealth' : 'Manual' );
            $item = array( 'id' => (int) $row->id, 'category' => $row->category, 'source' => $source, 'role' => $row->record_role,
                'values' => $values, 'time_utc' => $utc, 'source_local_time' => $local,
                'source_offset_seconds' => null !== $row->source_offset_seconds ? (int) $row->source_offset_seconds : null,
                'date_basis' => $row->date_basis, 'has_conflict' => (bool) $row->has_conflict );
            if ( 'calculated_mean' === $row->record_role ) {
                $provenance = self::envelope( $row->provenance_json, 'source' );
                if ( ! isset( $provenance['method'] ) || 'arithmetic_mean_v1' !== $provenance['method'] ) { ++$invalid; continue; }
                $item['method'] = 'arithmetic_mean_v1';
            }
            self::day( $days, $row->calendar_date );
            $bucket = 'sample' === $row->record_role ? 'readings' : 'aggregates';
            $days[ $row->calendar_date ][ $bucket ][] = $item;
        }
        ksort( $sleep );
        foreach ( $sleep as $entry ) {
            $period = $entry['period'];
            self::day( $days, $period['date'] );
            $days[ $period['date'] ]['sleep_periods'][] = $period;
        }
        ksort( $days );
        return array( 'range' => array( 'start' => $start, 'end' => $end, 'date_policy' => 'stored_source_calendar_date' ), 'days' => array_values( $days ), 'invalid_records' => $invalid );
    }
}
