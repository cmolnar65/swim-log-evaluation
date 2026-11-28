<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-ihealth-personal-api.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-measurement-store.php';

/** Bounded, manually initiated import of private iHealth blood-pressure records. */
final class IHealth_Blood_Pressure_Import {
    const MAX_DAYS = 90;
    const MAX_PAGE = 20;
    const MAX_RECORDS = 200;

    public static function request( $start, $end, $page ) {
        if ( ! is_string( $start ) || ! is_string( $end ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $end ) || ! is_int( $page ) || $page < 1 || $page > self::MAX_PAGE ) return self::error( 'request' );
        $timezone = wp_timezone();
        $first = \DateTimeImmutable::createFromFormat( '!Y-m-d', $start, $timezone );
        $last = \DateTimeImmutable::createFromFormat( '!Y-m-d', $end, $timezone );
        if ( ! $first || ! $last || $first->format( 'Y-m-d' ) !== $start || $last->format( 'Y-m-d' ) !== $end || $last < $first || $first->diff( $last )->days >= self::MAX_DAYS || $last > new \DateTimeImmutable( 'today', $timezone ) ) return self::error( 'request' );
        return array( 'start_time' => $first->getTimestamp(), 'end_time' => $last->modify( '+1 day' )->getTimestamp() - 1, 'page_index' => $page, 'locale' => 'default' );
    }

    private static function error( $kind ) {
        $allowed = array( 'response', 'unit', 'storage' );
        if ( 'request' === $kind ) return new \WP_Error( 'swimlog_ihealth_bp_import', __( 'Choose valid dates within the last 90 days, ending no later than today, and a page from 1 to 20.', 'chriss-swim-training-progress-evaluation' ) );
        if ( ! in_array( $kind, $allowed, true ) ) $kind = 'response';
        return new \WP_Error( 'swimlog_ihealth_bp_' . $kind, __( 'iHealth blood-pressure data could not be imported.', 'chriss-swim-training-progress-evaluation' ) );
    }

    /** Return only fixed, non-sensitive reasons suitable for an admin notice or redirect. */
    public static function failure_reason( $error ) {
        if ( ! is_wp_error( $error ) ) return 'unknown';
        $code = $error->get_error_code();
        $reasons = array(
            'swimlog_ihealth_bp_import' => 'invalid_request',
            'swimlog_ihealth_bp_response' => 'provider_response',
            'swimlog_ihealth_bp_unit' => 'unsupported_unit',
            'swimlog_ihealth_bp_storage' => 'storage',
            'swimlog_ihealth_api_rate_limited' => 'rate_limited',
            'swimlog_ihealth_api_authorization' => 'authorization',
            'swimlog_ihealth_api_provider_unavailable' => 'provider_unavailable',
            'swimlog_ihealth_api_provider_rejected' => 'provider_rejected',
            'swimlog_ihealth_api_response' => 'provider_response',
            'swimlog_ihealth_api_response_size' => 'provider_response',
            'swimlog_ihealth_api_request' => 'provider_unavailable',
            'swimlog_ihealth_reauthorize' => 'reauthorize',
            'swimlog_ihealth_scope' => 'authorization',
            'swimlog_ihealth_api_codes' => 'authorization',
            'swimlog_ihealth_forbidden' => 'authorization',
        );
        return $reasons[ $code ] ?? 'unknown';
    }

    private static function unit( $value ) {
        if ( is_int( $value ) || is_float( $value ) ) {
            // iHealth's BP unit enum is 0 = mmHg and 1 = kPa. Accept only the
            // mmHg code; never guess or relabel values returned in another unit.
            if ( ! is_finite( (float) $value ) || 0.0 !== (float) $value ) return null;
            $unit = '0';
        } elseif ( is_string( $value ) ) {
            $unit = strtolower( trim( $value ) );
        } else {
            return null;
        }

        return in_array( $unit, array( '0', 'mmhg', 'mm hg' ), true ) ? 'mmHg' : null;
    }

    private static function decimal( $value ) {
        if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) return null;
        if ( is_float( $value ) && ! is_finite( $value ) ) return null;
        $text = (string) $value;
        if ( strlen( $text ) > 20 || ! preg_match( '/^[0-9]{1,9}(?:\.[0-9]{1,9})?$/D', $text ) || (float) $text <= 0 ) return null;
        return $text;
    }

    /** Adapt only verified numeric pressure, pulse, time, and private record identity fields. */
    public static function adapt_record( $record, $bp_unit ) {
        if ( ! is_array( $record ) || 'mmHg' !== self::unit( $bp_unit ) || ! is_scalar( $record['DataID'] ?? null ) || ! isset( $record['MDate'] ) || ! is_numeric( (string) $record['MDate'] ) ) return null;
        $external = (string) $record['DataID'];
        if ( '' === $external || strlen( $external ) > 191 || preg_match( '/[^A-Za-z0-9._:-]/', $external ) ) return null;
        $timestamp = filter_var( $record['MDate'], FILTER_VALIDATE_INT );
        if ( false === $timestamp || $timestamp < 0 || $timestamp > time() + 86400 ) return null;
        $systolic = self::decimal( $record['HP'] ?? null );
        $diastolic = self::decimal( $record['LP'] ?? null );
        if ( null === $systolic || null === $diastolic ) return null;

        $values = array(
            'systolic' => array( 'value' => $systolic, 'unit' => 'mmHg' ),
            'diastolic' => array( 'value' => $diastolic, 'unit' => 'mmHg' ),
        );
        $pulse = self::decimal( $record['HR'] ?? null );
        if ( null !== $pulse ) $values['pulse'] = array( 'value' => $pulse, 'unit' => 'bpm' );

        $utc = gmdate( 'Y-m-d\TH:i:s\Z', $timestamp );
        $calendar_date = ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
        return array(
            'day' => $calendar_date,
            'observation' => array(
                'role' => 'sample',
                'external_id' => $external,
                'observed_at_utc' => $utc,
                'calendar_date' => $calendar_date,
                'date_basis' => 'site_timezone',
                'values' => $values,
                'provenance' => array( 'normalization_version' => 'ihealth-bp-v1', 'source_format' => 'ihealth-personal-bp' ),
            ),
        );
    }

    /** Import one manually selected provider page; the payload is never returned to the caller. */
    public static function import_page( $owner, $start, $end, $page ) {
        $params = self::request( $start, $end, $page );
        if ( is_wp_error( $params ) ) return $params;
        $payload = IHealth_Personal_API::get_resource( $owner, 'OpenApiBP', 'bp.json', $params );
        if ( is_wp_error( $payload ) ) return $payload;
        if ( ! is_array( $payload['BPDataList'] ?? null ) || count( $payload['BPDataList'] ) > self::MAX_RECORDS ) return self::error( 'response' );
        // Empty result pages have no measurement unit to validate. Treat them as an
        // empty success, while still requiring an explicit mmHg unit for any readings.
        $unit = self::unit( $payload['BPUnit'] ?? null );
        if ( $payload['BPDataList'] && null === $unit ) return self::error( 'unit' );
        if ( ! $payload['BPDataList'] ) $unit = 'mmHg';

        $groups = array();
        $invalid = 0;
        foreach ( $payload['BPDataList'] as $record ) {
            $adapted = self::adapt_record( $record, $unit );
            if ( ! $adapted ) { ++$invalid; continue; }
            if ( ! isset( $groups[ $adapted['day'] ] ) ) $groups[ $adapted['day'] ] = array( 'day' => $adapted['day'], 'observations' => array() );
            $groups[ $adapted['day'] ]['observations'][] = $adapted['observation'];
        }

        $page_length = filter_var( $payload['PageLength'] ?? null, FILTER_VALIDATE_INT );
        $has_more = ! empty( $payload['NextPageUrl'] ) || ( false !== $page_length && $page_length > 0 && is_numeric( $payload['RecordCount'] ?? null ) && (int) $payload['RecordCount'] > $page * $page_length );
        $totals = array( 'added' => 0, 'updated' => 0, 'skipped' => 0, 'duplicates' => 0, 'possible_duplicates' => 0, 'conflicts' => 0, 'invalid' => $invalid, 'page' => $page, 'has_more' => $has_more );
        foreach ( $groups as $group ) {
            $result = Health_Measurement_Store::save_report( $owner, array(
                'provider' => 'ihealth',
                'category' => 'blood_pressure',
                'calendar_date' => $group['day'],
                'fetched_at_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ),
                'summary' => array(),
                'context' => array( 'normalization_version' => 'ihealth-bp-v1', 'source_format' => 'ihealth-personal-bp' ),
            ), $group['observations'] );
            if ( is_wp_error( $result ) ) return self::error( 'storage' );
            foreach ( array( 'added', 'updated', 'skipped', 'duplicates', 'possible_duplicates', 'conflicts' ) as $counter ) $totals[ $counter ] += (int) $result['counts'][ $counter ];
        }
        return $totals;
    }
}
