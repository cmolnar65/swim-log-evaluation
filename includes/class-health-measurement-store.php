<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Private, owner-only persistence for normalized measurement report bundles.
 * Callers supply verified source semantics; no Garmin transport or public routes.
 */
final class Health_Measurement_Store {
    private static function error( $code ) {
        return new \WP_Error( 'swimlog_health_' . $code, sprintf( /* translators: %s: Internal validation or storage error code; contains no measurement values. */ __( 'The private measurement operation could not be completed (%s).', 'chriss-swim-training-progress-evaluation' ), $code ) );
    }

    private static function authorized( $owner ) {
        return is_int( $owner ) && $owner > 0 && is_user_logged_in()
            && $owner === (int) get_current_user_id() && current_user_can( 'swimlog_manage_own_workouts' );
    }

    private static function date( $value ) {
        if ( ! is_string( $value ) ) return false;
        $date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );
        return $date && $date->format( 'Y-m-d' ) === $value;
    }

    /** Canonicalize explicit UTC/local timestamps without inferring offsets. */
    public static function timestamp( $value, $utc = true ) {
        if ( ! is_string( $value ) || ! preg_match( '/^(\\d{4}-\\d{2}-\\d{2})T(\\d{2}:\\d{2}:\\d{2})(?:\\.(\\d{1,6}))?' . ( $utc ? 'Z' : '' ) . '$/D', $value, $match ) ) return self::error( 'timestamp' );
        $base = $match[1] . 'T' . $match[2];
        $date = \DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i:s', $base, new \DateTimeZone( 'UTC' ) );
        if ( ! $date || $date->format( 'Y-m-d\\TH:i:s' ) !== $base ) return self::error( 'timestamp' );
        $fraction = isset( $match[3] ) ? rtrim( $match[3], '0' ) : '';
        return $base . ( '' !== $fraction ? '.' . $fraction : '' ) . ( $utc ? 'Z' : '' );
    }

    private static function json( $value ) {
        $json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( false === $json || strlen( $json ) > 16384 ) return self::error( 'size' );
        return $json;
    }

    private static function decimal( $value ) {
        if ( is_float( $value ) ) {
            if ( ! is_finite( $value ) ) return self::error( 'value' );
            $value = wp_json_encode( $value );
        }
        if ( ! is_string( $value ) && ! is_int( $value ) ) return self::error( 'value' );
        $value = (string) $value;
        if ( ! preg_match( '/^([0-9]{1,9})(?:\\.([0-9]{1,9}))?$/D', $value, $match ) ) return self::error( 'value' );
        $integer = ltrim( $match[1], '0' );
        $integer = '' === $integer ? '0' : $integer;
        $fraction = isset( $match[2] ) ? rtrim( $match[2], '0' ) : '';
        return $integer . ( '' !== $fraction ? '.' . $fraction : '' );
    }

    private static function units( $category, $summary, $manual = false ) {
        if ( 'heart_rate' === $category ) return $summary ? array( 'resting' => 'bpm', 'seven_day_average' => 'bpm' ) : ( $manual ? array( 'bpm' => 'bpm' ) : array() );
        if ( 'spo2' === $category ) {
            return array_fill_keys( $summary ? array( 'average', 'lowest', 'latest', 'sleep_average', 'next_sleep_average', 'seven_day_average' ) : array( 'spo2' ), '%' );
        }
        if ( $summary ) return array();
        if ( 'weight' === $category ) return array( 'weight' => 'kg' );
        if ( 'body_composition' === $category ) return array( 'weight' => 'kg', 'body_fat' => '%', 'body_water' => '%', 'bone_mass' => 'kg', 'muscle_mass' => 'kg', 'lean_body_mass' => 'kg', 'bmi' => 'kg/m2' );
        if ( 'blood_pressure' === $category ) return array( 'systolic' => 'mmHg', 'diastolic' => 'mmHg', 'pulse' => 'bpm' );
        return array();
    }

    public static function normalize_values( $category, $values, $summary = false, $manual = false ) {
        if ( ! in_array( $category, array( 'weight', 'body_composition', 'blood_pressure', 'spo2', 'heart_rate' ), true ) || ( 'heart_rate' === $category && ! $summary && ! $manual ) ) return self::error( 'category' );
        if ( ! is_array( $values ) || ( ! $summary && ! $values ) ) return self::error( 'values' );
        $units = self::units( $category, $summary, $manual );
        $out = array();
        foreach ( $values as $name => $entry ) {
            if ( ! isset( $units[ $name ] ) || ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'value', 'unit' ) ) || ! isset( $entry['value'], $entry['unit'] ) || $units[ $name ] !== $entry['unit'] ) return self::error( 'unit' );
            $value = self::decimal( $entry['value'] );
            if ( is_wp_error( $value ) ) return $value;
            if ( ( '%' === $entry['unit'] && (float) $value > 100 ) || ( ( 'spo2' === $category || in_array( $name, array( 'weight', 'lean_body_mass', 'systolic', 'diastolic', 'pulse', 'resting', 'seven_day_average', 'bpm' ), true ) ) && (float) $value <= 0 ) || ( ( 'heart_rate' === $category || ( $manual && 'bpm' === $name ) ) && (float) $value > 255 ) ) return self::error( 'value' );
            $out[ $name ] = array( 'value' => $value, 'unit' => $entry['unit'] );
        }
        if ( 'blood_pressure' === $category && ! $summary && ( ! isset( $out['systolic'] ) || ! isset( $out['diastolic'] ) ) ) return self::error( 'pair' );
        ksort( $out );
        return $out;
    }

    private static function context( $input ) {
        if ( ! is_array( $input ) ) return self::error( 'context' );
        $allowed = array( 'normalization_version', 'device', 'source_format', 'source_weight_grams', 'window_start_utc', 'window_end_utc', 'window_start_local', 'window_end_local', 'method', 'coverage', 'source_revision', 'sleep_start_utc', 'sleep_end_utc', 'next_sleep_start_utc', 'next_sleep_end_utc', 'latest_time_utc', 'sleep_start_local', 'sleep_end_local', 'next_sleep_start_local', 'next_sleep_end_local', 'latest_time_local', 'source_fields', 'deduplicated_values', 'possible_cross_provider_duplicate' );
        $out = array();
        foreach ( $input as $key => $value ) {
            if ( ! in_array( $key, $allowed, true ) ) return self::error( 'context' );
            if ( 'source_fields' === $key ) {
                $value = self::source_fields( $value );
                if ( is_wp_error( $value ) ) return $value;
                $out[ $key ] = $value;
                continue;
            }
            if ( 'deduplicated_values' === $key ) {
                if ( ! is_array( $value ) || array_diff( $value, array( 'weight' ) ) || count( $value ) > 1 ) return self::error( 'context' );
                $out[ $key ] = array_values( array_unique( $value ) );
                continue;
            }
            if ( 'possible_cross_provider_duplicate' === $key ) {
                if ( ! is_bool( $value ) ) return self::error( 'context' );
                $out[ $key ] = $value;
                continue;
            }
            if ( ! is_string( $value ) || strlen( $value ) > 191 || preg_match( '/[\\x00-\\x1f]/', $value ) ) return self::error( 'context' );
            if ( preg_match( '/_(utc|local)$/D', $key ) ) {
                $value = self::timestamp( $value, false !== strpos( $key, '_utc' ) );
                if ( is_wp_error( $value ) ) return $value;
            }
            $out[ $key ] = $value;
        }
        foreach ( array( 'utc', 'local' ) as $kind ) {
            $start = 'window_start_' . $kind;
            $end = 'window_end_' . $kind;
            if ( isset( $out[ $start ], $out[ $end ] ) && new \DateTimeImmutable( $out[ $end ], new \DateTimeZone( 'UTC' ) ) < new \DateTimeImmutable( $out[ $start ], new \DateTimeZone( 'UTC' ) ) ) return self::error( 'window' );
        }
        ksort( $out );
        return $out;
    }

    /** Keep only explicitly named numeric source fields; unknown units remain labeled unknown. */
    private static function source_fields( $fields ) {
        $allowed = array( 'WeightValue', 'BMI', 'BoneValue', 'FatValue', 'WaterValue', 'MuscaleValue', 'VFR', 'DCI' );
        if ( ! is_array( $fields ) || count( $fields ) > count( $allowed ) || array_diff( array_keys( $fields ), $allowed ) ) return self::error( 'source_fields' );
        $out = array();
        foreach ( $fields as $name => $entry ) {
            if ( ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'value', 'unit' ) ) || ! array_key_exists( 'value', $entry ) || ! is_string( $entry['unit'] ?? null )
                || ! in_array( $entry['unit'], array( 'unknown', 'kg', 'lbs', 'stone' ), true ) ) return self::error( 'source_fields' );
            $value = $entry['value'];
            if ( ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) || ( is_float( $value ) && ! is_finite( $value ) ) || ! is_numeric( (string) $value ) || strlen( (string) $value ) > 64 ) return self::error( 'source_fields' );
            $out[ $name ] = array( 'value' => $value, 'unit' => $entry['unit'] );
        }
        ksort( $out );
        return $out;
    }

    /** Pure validation/canonicalization, also exercised on every supported PHP. */
    public static function normalize_observation( $category, $input, $manual = false ) {
        if ( ! is_bool( $manual ) || ! in_array( $category, $manual ? array( 'weight', 'blood_pressure', 'heart_rate' ) : array( 'weight', 'body_composition', 'blood_pressure', 'spo2' ), true ) || ! is_array( $input ) ) return self::error( 'category' );
        $allowed = array( 'role', 'external_id', 'confirmed_correction', 'expected_content_hash', 'observed_at_utc', 'source_local_time', 'source_offset_seconds', 'calendar_date', 'date_basis', 'values', 'provenance' );
        if ( array_diff( array_keys( $input ), $allowed ) ) return self::error( 'fields' );
        $role = $input['role'] ?? '';
        if ( ! in_array( $role, array( 'sample', 'hourly_average', 'sleep_average', 'calculated_mean' ), true ) || ( 'spo2' !== $category && 'sample' !== $role ) ) return self::error( 'role' );
        $provenance = self::context( $input['provenance'] ?? array() );
        if ( is_wp_error( $provenance ) ) return $provenance;
        $raw_only = 'body_composition' === $category && ! empty( $provenance['source_fields'] ) && array() === ( $input['values'] ?? null );
        $values = $raw_only ? array() : self::normalize_values( $category, $input['values'] ?? null, false, $manual );
        if ( is_wp_error( $values ) ) return $values;
        $external = $input['external_id'] ?? null;
        if ( null !== $external && ( ! is_string( $external ) || '' === $external || strlen( $external ) > 191 || preg_match( '/[\\x00-\\x1f]/', $external ) ) ) return self::error( 'identity' );
        $utc = $input['observed_at_utc'] ?? null;
        $local = $input['source_local_time'] ?? null;
        if ( null !== $utc ) $utc = self::timestamp( $utc );
        if ( null !== $local ) $local = self::timestamp( $local, false );
        if ( is_wp_error( $utc ) || is_wp_error( $local ) ) return self::error( 'timestamp' );
        if ( null === $external && null === $utc ) return self::error( 'identity' );
        $offset = $input['source_offset_seconds'] ?? null;
        if ( null !== $offset && ( ! is_int( $offset ) || abs( $offset ) > 50400 || null === $utc || null === $local ) ) return self::error( 'offset' );
        if ( null !== $offset ) {
            $instant = new \DateTimeImmutable( $utc );
            $local_in_utc = new \DateTimeImmutable( $local, new \DateTimeZone( 'UTC' ) );
            if ( $instant->modify( ( $offset >= 0 ? '+' : '' ) . $offset . ' seconds' )->format( 'Y-m-d H:i:s.u' ) !== $local_in_utc->format( 'Y-m-d H:i:s.u' ) ) return self::error( 'offset' );
        }
        $day = $input['calendar_date'] ?? null;
        $basis = $input['date_basis'] ?? 'unresolved';
        if ( ! in_array( $basis, array( 'provider_calendar', 'source_local', 'site_timezone', 'unresolved' ), true ) || ( null !== $day && ! self::date( $day ) ) || ( 'unresolved' === $basis ? null !== $day : null === $day ) ) return self::error( 'date' );
        if ( 'source_local' === $basis && ( null === $local || substr( $local, 0, 10 ) !== $day ) ) return self::error( 'date' );
        if ( 'site_timezone' === $basis && ( null === $utc || ( new \DateTimeImmutable( $utc ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' ) !== $day ) ) return self::error( 'date' );
        $correction = $input['confirmed_correction'] ?? false;
        if ( ! is_bool( $correction ) || ( $correction && null === $external ) ) return self::error( 'correction' );
        $expected = $input['expected_content_hash'] ?? null;
        if ( ( null !== $expected && ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) ) || ( $correction && null === $expected ) ) return self::error( 'correction' );
        return array( 'expected_content_hash' => $expected, 'record_role' => $role, 'external_id' => $external, 'confirmed_correction' => $correction, 'observed_at_utc' => $utc, 'source_local_time' => $local, 'source_offset_seconds' => $offset, 'calendar_date' => $day, 'date_basis' => $basis, 'values' => $values, 'provenance' => $provenance );
    }

    /** Validate one manually entered private reading and save its local date and explicit offset. */
    public static function save_manual_measurement( $owner, $input ) {
        if ( ! self::authorized( $owner ) ) return self::error( 'forbidden' );
        $normalized = self::normalize_manual_input( $input );
        if ( is_wp_error( $normalized ) ) return $normalized;
        return self::save_report( $owner, $normalized['report'], array( $normalized['observation'] ), false, true );
    }

    /** Pure input validation for the narrowly scoped manual-measurement API. */
    public static function normalize_manual_input( $input ) {
        if ( ! is_array( $input ) ) return self::error( 'fields' );
        $category = $input['category'] ?? '';
        if ( ! in_array( $category, array( 'weight', 'blood_pressure', 'heart_rate' ), true ) || ! is_string( $input['observed_at'] ?? null ) ) return self::error( 'fields' );
        $fields = 'blood_pressure' === $category
            ? array( 'category', 'observed_at', 'systolic', 'diastolic' )
            : array( 'category', 'observed_at', 'value', 'unit' );
        if ( array_diff( array_keys( $input ), $fields ) || array_diff( $fields, array_keys( $input ) ) ) return self::error( 'fields' );
        $text = $input['observed_at'];
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $text ) ) return self::error( 'timestamp' );
        try {
            $instant = new \DateTimeImmutable( $text );
        } catch ( \Exception $error ) {
            return self::error( 'timestamp' );
        }
        $date_errors = \DateTimeImmutable::getLastErrors();
        if ( is_array( $date_errors ) && ( $date_errors['warning_count'] || $date_errors['error_count'] ) ) return self::error( 'timestamp' );
        $offset = $instant->getOffset();
        if ( abs( $offset ) > 50400 ) return self::error( 'offset' );
        $local = $instant->format( 'Y-m-d\TH:i:s' );
        $utc = $instant->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
        $values = array();
        if ( 'weight' === $category ) {
            if ( ! is_string( $input['value'] ) || ! in_array( $input['unit'], array( 'kg', 'lb' ), true ) ) return self::error( 'value' );
            $weight = self::decimal( $input['value'] );
            if ( is_wp_error( $weight ) || (float) $weight <= 0 || (float) $weight > 1000 ) return self::error( 'value' );
            if ( 'lb' === $input['unit'] ) $weight = rtrim( rtrim( number_format( (float) $weight * 0.45359237, 9, '.', '' ), '0' ), '.' );
            $values = array( 'weight' => array( 'value' => $weight, 'unit' => 'kg' ) );
        } elseif ( 'blood_pressure' === $category ) {
            foreach ( array( 'systolic', 'diastolic' ) as $name ) if ( ! is_string( $input[ $name ] ) || ! ctype_digit( $input[ $name ] ) ) return self::error( 'value' );
            $systolic = (int) $input['systolic'];
            $diastolic = (int) $input['diastolic'];
            if ( $systolic < 1 || $systolic > 1000 || $diastolic < 1 || $diastolic >= $systolic ) return self::error( 'value' );
            $values = array( 'systolic' => array( 'value' => $systolic, 'unit' => 'mmHg' ), 'diastolic' => array( 'value' => $diastolic, 'unit' => 'mmHg' ) );
        } else {
            if ( ! is_string( $input['value'] ) || 'bpm' !== ( $input['unit'] ?? null ) || ! ctype_digit( $input['value'] ) ) return self::error( 'value' );
            $bpm = (int) $input['value'];
            if ( $bpm < 1 || $bpm > 255 ) return self::error( 'value' );
            $values = array( 'bpm' => array( 'value' => $bpm, 'unit' => 'bpm' ) );
        }
        $observation = array(
            'role' => 'sample',
            'external_id' => null,
            'observed_at_utc' => $utc,
            'source_local_time' => $local,
            'source_offset_seconds' => $offset,
            'calendar_date' => substr( $local, 0, 10 ),
            'date_basis' => 'source_local',
            'values' => $values,
            'provenance' => array( 'source_format' => 'manual-entry-v1' ),
        );
        $report = array(
            'provider' => 'manual',
            'category' => $category,
            'calendar_date' => substr( $local, 0, 10 ),
            'fetched_at_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ),
            'summary' => array(),
            'context' => array( 'normalization_version' => 'manual-entry-v1', 'source_format' => 'manual-entry' ),
        );
        return array( 'report' => $report, 'observation' => $observation );
    }

    private static function hash( $value ) {
        return hash( 'sha256', self::json( $value ) );
    }

    private static function read_identity( $table, $owner, $identity ) {
        global $wpdb;
        return Database::read( 'get_row', $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND identity_hash = %s FOR UPDATE', $table, $owner, $identity ) );
    }

    /**
     * Resolve only the exact v1.3-dev gram-as-kg defect while holding the owner/category lock.
     * Preserve the row ID and report memberships. Other same-instant changes remain ambiguous.
     */
    private static function legacy_weight( $table, $owner, $provider, $category, $row ) {
        if ( 'garmin' !== $provider || 'weight' !== $category || 'sample' !== $row['record_role'] || null !== $row['external_id'] || 'provider_calendar' !== $row['date_basis']
            || 'garmin-weight-ms-grams-v2' !== ( $row['provenance']['source_format'] ?? '' ) ) return null;
        $grams = self::decimal( $row['provenance']['source_weight_grams'] ?? null );
        if ( is_wp_error( $grams ) || (float) $grams <= 0 ) return null;
        $kg = rtrim( rtrim( number_format( (float) $grams / 1000, 9, '.', '' ), '0' ), '.' );
        if ( $kg !== $row['values']['weight']['value'] ) return null;
        $values = array( 'weight' => array( 'value' => $grams, 'unit' => 'kg' ) );
        $identity = self::hash( array( $provider, $category, 'sample', array( 'fingerprint', $row['observed_at_utc'], $values ) ) );
        $old = self::read_identity( $table, $owner, $identity );
        if ( ! $old ) return null;
        $provenance = json_decode( $old->provenance_json, true );
        if ( array( 'version' => 1, 'source' => array( 'normalization_version' => 'garmin-measurements-v1' ) ) !== $provenance
            || (int) $old->user_id !== $owner || $provider !== $old->provider || $category !== $old->category
            || 'sample' !== $old->record_role || null !== $old->external_id || null !== $old->source_offset_seconds
            || $row['observed_at_utc'] !== $old->observed_at_utc || $row['calendar_date'] !== $old->calendar_date
            || 'provider_calendar' !== $old->date_basis || self::json( array( 'version' => 1, 'values' => $values ) ) !== $old->values_json ) return null;
        // Verify the full old content, not merely a matching number.
        $content = array( 'provider' => $provider, 'category' => $category, 'record_role' => 'sample', 'external_id' => null,
            'identity_hash' => $identity, 'observed_at_utc' => $old->observed_at_utc, 'source_local_time' => $old->source_local_time,
            'source_offset_seconds' => null, 'calendar_date' => $old->calendar_date, 'date_basis' => 'provider_calendar', 'values_json' => $old->values_json );
        return hash_equals( $old->content_hash, self::hash( $content ) ) ? $old : null;
    }

    /** Save one bounded, prevalidated report and its observations atomically. */
    public static function save_report( $owner, $report, $observations, $health_connect = false, $manual = false ) {
        global $wpdb;
        if ( ! is_bool( $health_connect ) || ! is_bool( $manual ) || ( $health_connect && $manual ) || ( $health_connect ? ( ! is_int( $owner ) || $owner <= 0 || ! is_array( $report ) || ! get_userdata( $owner ) ) : ! self::authorized( $owner ) ) ) return self::error( 'forbidden' );
        if ( ! is_array( $report ) || ! is_array( $observations ) || count( $observations ) > 1000 || array_diff( array_keys( $report ), array( 'provider', 'category', 'calendar_date', 'fetched_at_utc', 'summary', 'context' ) ) ) return self::error( 'report' );
        $provider = $report['provider'] ?? '';
        $category = $report['category'] ?? '';
        $day = $report['calendar_date'] ?? '';
        if ( ! in_array( $provider, array( 'garmin', 'ihealth', 'health_connect', 'manual' ), true ) || ! in_array( $category, array( 'weight', 'body_composition', 'blood_pressure', 'spo2', 'heart_rate' ), true ) || ! self::date( $day ) || ( ( 'manual' === $provider ) !== $manual ) ) return self::error( 'report' );
        if ( $health_connect && 'health_connect' !== $provider ) return self::error( 'forbidden' );
        if ( 'heart_rate' === $category && ! in_array( $provider, array( 'garmin', 'manual' ), true ) ) return self::error( 'report' );
        if ( $manual && ! in_array( $category, array( 'weight', 'blood_pressure', 'heart_rate' ), true ) ) return self::error( 'report' );
        if ( 'ihealth' === $provider && ! in_array( $category, array( 'weight', 'body_composition', 'blood_pressure' ), true ) ) return self::error( 'report' );
        if ( 'health_connect' === $provider && ! in_array( $category, array( 'weight', 'body_composition', 'blood_pressure' ), true ) ) return self::error( 'report' );
        $fetched = self::timestamp( $report['fetched_at_utc'] ?? '' );
        $summary = self::normalize_values( $category, $report['summary'] ?? array(), true );
        $context = self::context( $report['context'] ?? array() );
        if ( is_wp_error( $fetched ) || is_wp_error( $summary ) || is_wp_error( $context ) || strlen( $fetched ) !== 20 ) return self::error( 'report' );
        // Transport and category authorization remain restricted to the explicit iHealth Personal API importer.
        $rows = array();
        foreach ( $observations as $observation ) {
            $row = self::normalize_observation( $category, $observation, $manual );
            if ( is_wp_error( $row ) ) return $row;
            if ( 'ihealth' !== $provider && ( ! empty( $row['provenance']['source_fields'] ) || ! empty( $row['provenance']['deduplicated_values'] ) ) ) return self::error( 'source_fields' );
            if ( ! empty( $row['provenance']['source_fields'] ) && ! in_array( $category, array( 'weight', 'body_composition' ), true ) ) return self::error( 'source_fields' );
            $rows[] = $row;
        }
        $summary_json = self::json( array( 'version' => 1, 'values' => $summary ) );
        $context_json = self::json( array( 'version' => 1, 'context' => $context ) );
        if ( is_wp_error( $summary_json ) || is_wp_error( $context_json ) ) return self::error( 'size' );
        $reports = Database::table( 'health_reports' );
        $measurements = Database::table( 'health_measurements' );
        $members = Database::table( 'health_report_members' );
        // Refuse unsafe nested transactions and nontransactional installations.
        if ( (int) Database::read( 'get_var', 'SELECT @@session.in_transaction' ) ) return self::error( 'transaction' );
        foreach ( array( $reports, $measurements, $members ) as $table ) {
            $status = Database::read( 'get_row', $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
            if ( ! $status || 'InnoDB' !== $status->Engine ) return self::error( 'engine' );
        }
        // Serialize all provider/category writes for this owner so cross-provider
        // duplicate classification cannot race another private import.
        $lock = 'swimlog_health_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $owner . ':measurements' ), 0, 48 );
        if ( 1 !== (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) return self::error( 'busy' );
        $transaction = false;
        try {
            if ( false === Database::write( 'query', 'START TRANSACTION' ) ) throw new \RuntimeException( 'transaction' );
            $transaction = true;
            $identity = self::hash( array( $provider, $category, 'report', $day ) );
            $existing = self::read_identity( $reports, $owner, $identity );
            $content = hash( 'sha256', $summary_json . ':' . $context_json );
            $fetched_sql = str_replace( array( 'T', 'Z' ), array( ' ', '' ), $fetched );
            if ( $existing && $fetched_sql <= $existing->fetched_at_utc && $content !== $existing->content_hash ) throw new \RuntimeException( 'stale_report' );
            if ( $existing && $fetched_sql < $existing->fetched_at_utc ) throw new \RuntimeException( 'stale_report' );
            $now = gmdate( 'Y-m-d H:i:s' );
            $report_data = array( 'provider' => $provider, 'category' => $category, 'provider_date' => $day, 'identity_hash' => $identity, 'content_hash' => $content, 'summary_json' => $summary_json, 'context_json' => $context_json, 'fetched_at_utc' => $fetched_sql, 'updated_at_utc' => $now );
            $counts = array( 'added' => 0, 'updated' => 0, 'skipped' => 0, 'duplicates' => 0, 'possible_duplicates' => 0, 'conflicts' => 0, 'failed' => 0 );
            $report_status = $existing ? ( $content === $existing->content_hash ? 'skipped' : 'updated' ) : 'added';
            if ( $existing ) {
                $report_id = (int) $existing->id;
                if ( false === Database::write( 'update', $reports, $report_data, array( 'id' => $report_id, 'user_id' => $owner ) ) ) throw new \RuntimeException( 'write' );
            } else {
                $report_data['user_id'] = $owner;
                $report_data['created_at_utc'] = $now;
                if ( false === Database::write( 'insert', $reports, $report_data ) ) throw new \RuntimeException( 'write' );
                $report_id = (int) $wpdb->insert_id;
            }
            foreach ( $rows as $row ) {
                // An owner-entered weight is an intentional event and must never be
                // hidden by provider duplicate reconciliation.
                $cross = $manual ? array( 'matches' => false, 'possible' => false, 'conflicts' => 0 ) : self::cross_provider_matches( $measurements, $owner, $provider, $category, $row );
                if ( is_wp_error( $cross ) ) throw new \RuntimeException( 'read' );
                if ( $cross['matches'] ) {
                    $row['provenance']['deduplicated_values'] = array( 'weight' );
                    ++$counts['duplicates'];
                } elseif ( $cross['possible'] ) {
                    $row['provenance']['possible_cross_provider_duplicate'] = true;
                    ++$counts['possible_duplicates'];
                }
                $counts['conflicts'] += $cross['conflicts'];
                $values_json = self::json( array( 'version' => 1, 'values' => $row['values'] ) );
                $provenance_json = self::json( array( 'version' => 1, 'source' => $row['provenance'] ) );
                $identity = self::hash( array( $provider, $category, $row['record_role'], null !== $row['external_id'] ? array( 'external_id', $row['external_id'] ) : array( 'fingerprint', $row['observed_at_utc'], $row['values'] ) ) );
                $old = self::read_identity( $measurements, $owner, $identity );
                $legacy = self::legacy_weight( $measurements, $owner, $provider, $category, $row );
                if ( $old && $legacy && (int) $old->id !== (int) $legacy->id ) throw new \RuntimeException( 'weight_repair_conflict' );
                $repair = ! $old && $legacy;
                if ( $repair ) $old = $legacy;
                $data = array( 'provider' => $provider, 'category' => $category, 'record_role' => $row['record_role'], 'external_id' => $row['external_id'], 'identity_hash' => $identity, 'observed_at_utc' => $row['observed_at_utc'], 'source_local_time' => $row['source_local_time'], 'source_offset_seconds' => $row['source_offset_seconds'], 'calendar_date' => $row['calendar_date'], 'date_basis' => $row['date_basis'], 'values_json' => $values_json );
                // A provider encoding change can omit optional local time on an identical reading.
                // Preserve previously verified metadata; absence is not a correction or deletion.
                if ( $old && null === $data['source_local_time'] ) $data['source_local_time'] = $old->source_local_time;
                // Provenance and containing report do not create a second source measurement.
                // Raw iHealth source values participate in correction protection, while
                // duplicate classification remains derived and does not alter source identity.
                $content_data = $data;
                if ( isset( $row['provenance']['source_fields'] ) ) $content_data['source_fields'] = $row['provenance']['source_fields'];
                $data['content_hash'] = self::hash( $content_data );
                if ( $old && ! $repair && $old->content_hash !== $data['content_hash'] && ( ! $row['confirmed_correction'] || null === $row['external_id'] || $row['expected_content_hash'] !== $old->content_hash ) ) throw new \RuntimeException( 'ambiguous_correction' );
                $data['provenance_json'] = $provenance_json;
                $data['updated_at_utc'] = $now;
                if ( $old ) {
                    $id = (int) $old->id;
                    $state = $old->content_hash === $data['content_hash'] ? 'skipped' : 'updated';
                    if ( 'updated' === $state ) {
                        $changed = Database::write( 'update', $measurements, $data, array( 'id' => $id, 'user_id' => $owner, 'content_hash' => $old->content_hash, 'identity_hash' => $old->identity_hash ) );
                        if ( false === $changed || ( $repair && 1 !== $changed ) ) throw new \RuntimeException( 'write' );
                    } elseif ( $old->provenance_json !== $provenance_json ) {
                        // Cross-provider duplicate classification is derived metadata;
                        // update it without changing the source measurement/hash.
                        $changed = Database::write( 'update', $measurements, array( 'provenance_json' => $provenance_json, 'updated_at_utc' => $now ), array( 'id' => $id, 'user_id' => $owner, 'content_hash' => $old->content_hash, 'identity_hash' => $old->identity_hash ) );
                        if ( false === $changed || 1 !== $changed ) throw new \RuntimeException( 'write' );
                    }
                } else {
                    $data['user_id'] = $owner;
                    $data['created_at_utc'] = $now;
                    if ( false === Database::write( 'insert', $measurements, $data ) ) throw new \RuntimeException( 'write' );
                    $id = (int) $wpdb->insert_id;
                    $state = 'added';
                }
                ++$counts[ $state ];
                if ( null !== $row['observed_at_utc'] ) {
                    $peers = Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND provider = %s AND category = %s AND record_role = %s AND observed_at_utc = %s AND id != %d', $measurements, $owner, $provider, $category, $row['record_role'], $row['observed_at_utc'], $id ) );
                    if ( null === $peers ) throw new \RuntimeException( 'read' );
                    if ( (int) $peers > 0 && ! $cross['conflicts'] ) ++$counts['conflicts'];
                }
                // Both rows were resolved/created by owner identity within this transaction.
                $member_id = Database::read( 'get_var', $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND report_id = %d AND measurement_id = %d', $members, $owner, $report_id, $id ) );
                if ( ! empty( $wpdb->last_error ) ) throw new \RuntimeException( 'read' );
                if ( ! $member_id && false === Database::write( 'insert', $members, array( 'user_id' => $owner, 'report_id' => $report_id, 'measurement_id' => $id, 'created_at_utc' => $now ) ) ) throw new \RuntimeException( 'write' );
            }
            if ( false === Database::write( 'query', 'COMMIT' ) ) throw new \RuntimeException( 'write' );
            $transaction = false;
            return array( 'report_id' => $report_id, 'report_status' => $report_status, 'counts' => $counts );
        } catch ( \RuntimeException $exception ) {
            return self::error( $exception->getMessage() );
        } finally {
            if ( $transaction ) Database::write( 'query', 'ROLLBACK' );
            Database::read( 'get_var', $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }

    /** Find only same-owner, cross-provider weight matches; never merge identities. */
    private static function cross_provider_matches( $table, $owner, $provider, $category, $row ) {
        global $wpdb;
        if ( ! in_array( $category, array( 'weight', 'body_composition' ), true ) || ! isset( $row['values']['weight'] ) || null === $row['observed_at_utc'] ) {
            return array( 'matches' => false, 'possible' => false, 'conflicts' => 0 );
        }
        $candidates = Database::read( 'get_results', $wpdb->prepare(
            'SELECT provider,category,observed_at_utc,calendar_date,values_json FROM %i WHERE user_id = %d AND category IN (%s,%s) AND record_role = %s AND observed_at_utc IS NOT NULL AND (observed_at_utc = %s OR calendar_date = %s) ORDER BY id LIMIT 201',
            $table, $owner, 'weight', 'body_composition', 'sample', $row['observed_at_utc'], $row['calendar_date']
        ) );
        if ( ! empty( $wpdb->last_error ) || count( (array) $candidates ) > 200 ) return self::error( 'read' );
        $exact = false;
        $possible = false;
        $conflicts = 0;
        foreach ( (array) $candidates as $candidate ) {
            $envelope = json_decode( $candidate->values_json, true );
            $value = is_array( $envelope ) ? ( $envelope['values']['weight'] ?? null ) : null;
            if ( ! is_array( $value ) || 'kg' !== ( $value['unit'] ?? null ) || ! is_string( $value['value'] ?? null ) ) continue;
                $health_connect_pair = 'health_connect' === $provider || 'health_connect' === $candidate->provider;
                if ( $candidate->observed_at_utc === $row['observed_at_utc'] ) {
                $same_weight = round( (float) $value['value'] * 1000 ) === round( (float) $row['values']['weight']['value'] * 1000 );
                    if ( $same_weight && $candidate->provider !== $provider && $health_connect_pair ) $possible = true;
                    elseif ( $same_weight && $candidate->provider !== $provider ) $exact = true;
                elseif ( ! $same_weight ) $conflicts = 1;
            } elseif ( $candidate->provider !== $provider && $candidate->calendar_date === $row['calendar_date'] && round( (float) $value['value'] * 1000 ) === round( (float) $row['values']['weight']['value'] * 1000 ) ) {
                $possible = true;
            }
        }
        // A matching provider cannot suppress a reading when another provider reports
        // a different value for the same instant.
        return array( 'matches' => $exact && 0 === $conflicts, 'possible' => ! $exact && $possible, 'conflicts' => $conflicts );
    }

    /** Owner-only lookup; same-instant ambiguity is derived, never arrival-order resolution. */
    public static function get_for_user( $id, $owner ) {
        global $wpdb;
        if ( ! self::authorized( $owner ) || ! is_int( $id ) || $id <= 0 ) return self::error( 'forbidden' );
        $table = Database::table( 'health_measurements' );
        $row = Database::read( 'get_row', $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', $table, $id, $owner ) );
        if ( ! $row ) return null;
        $row->has_conflict = false;
        if ( null !== $row->observed_at_utc ) {
            $row->has_conflict = (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND provider = %s AND category = %s AND record_role = %s AND observed_at_utc = %s AND id != %d', $table, $owner, $row->provider, $row->category, $row->record_role, $row->observed_at_utc, $id ) ) > 0;
        }
        return $row;
    }
}
