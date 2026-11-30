<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-database.php';
require_once __DIR__ . '/class-garmin-personal-api.php';
require_once __DIR__ . '/class-garmin-measurement-sync.php';
require_once __DIR__ . '/class-ihealth-background-sync.php';
require_once __DIR__ . '/class-health-connect-tokens.php';
require_once __DIR__ . '/class-app-api-tokens.php';

/**
 * Read-only, current-user-only sync health summary.
 * Never returns raw provider errors, credentials, external identities, or health samples.
 */
final class Sync_Health {
    const HC_STATE = 'swimlog_health_connect_last_batch_v1';
    const STALE_HOURS = 26;
    private static function denied() {
        return new \WP_Error( 'swimlog_sync_health_denied', __( 'Synchronization status is available only to its owner.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 403 ) );
    }
    public static function allowed( $owner ) {
        return is_user_logged_in() && (int) $owner > 0 && (int) $owner === (int) get_current_user_id()
            && current_user_can( 'swimlog_manage_own_workouts' ) && current_user_can( 'swimlog_view_own_results' );
    }
    /** UTC or WP-local timestamps; never infer success from an attempt. */
    public static function timestamp( $value, $local = false ) {
        if ( ! is_string( $value ) || '' === $value ) return null;
        try {
            $timezone = $local ? wp_timezone() : new \DateTimeZone( 'UTC' );
            $date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $timezone );
            if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $value ) return null;
            return $date->getTimestamp();
        } catch ( \Exception $exception ) {
            return null;
        }
    }
    /**
     * Pure status classification. A missing past result is "never_run", not failed.
     * Push integrations are not judged by the WordPress hourly cron cadence.
     */
    public static function classify( $enabled, $state, $last_success, $last_attempt, $now, $scheduled = true ) {
        if ( ! $enabled ) return 'disabled';
        if ( in_array( $state, array( 'failed', 'job_error', 'schedule_error', 'complete_with_errors', 'partial', 'retrying' ), true ) ) return 'attention';
        if ( in_array( $state, array( 'running', 'queued', 'waiting' ), true ) ) return 'running';
        if ( null === $last_attempt && null === $last_success ) return 'never_run';
        if ( null !== $last_attempt && null === $last_success ) return 'attention';
        if ( $scheduled && null !== $last_success && $now - $last_success > self::STALE_HOURS * 3600 ) return 'stale';
        return 'healthy';
    }
    private static function safe_counts( $result ) {
        $result = is_array( $result ) ? $result : array();
        $out = array();
        foreach ( array( 'imported', 'already', 'pending', 'open_water_review', 'failed', 'added', 'updated', 'skipped', 'duplicates', 'possible_duplicates', 'conflicts', 'invalid', 'retry', 'rejected', 'workouts', 'measurements' ) as $key ) {
            if ( isset( $result[$key] ) && is_numeric( $result[$key] ) ) $out[$key] = min( 1000000, max( 0, (int) $result[$key] ) );
        }
        return $out;
    }
    private static function card( $name, $enabled, $status, $last_attempt, $last_success, $next, $counts, $details ) {
        return array(
            'name' => $name, 'enabled' => (bool) $enabled, 'status' => $status,
            'last_attempt' => $last_attempt, 'last_success' => $last_success,
            'next_scheduled' => $next ?: null, 'counts' => self::safe_counts( $counts ),
            'details' => $details,
        );
    }
    /** Health Connect inbound push: only outcome counts and UTC receipt time are stored. */
    public static function record_health_connect( $owner, $results ) {
        $owner = absint( $owner );
        if ( ! $owner || ! is_array( $results ) ) return;
        $counts = array( 'workouts' => 0, 'measurements' => 0, 'added' => 0, 'skipped' => 0, 'retry' => 0, 'rejected' => 0, 'conflicts' => 0 );
        foreach ( array( 'workouts', 'measurements' ) as $kind ) {
            foreach ( (array) ( $results[$kind] ?? array() ) as $entry ) {
                if ( ! is_array( $entry ) ) continue;
                ++$counts[$kind];
                $status = (string) ( $entry['status'] ?? '' );
                if ( in_array( $status, array( 'added', 'updated' ), true ) ) ++$counts['added'];
                elseif ( in_array( $status, array( 'duplicate', 'skipped' ), true ) ) ++$counts['skipped'];
                elseif ( 'retry' === $status ) ++$counts['retry'];
                elseif ( 'conflict' === $status ) ++$counts['conflicts'];
                else ++$counts['rejected'];
            }
        }
        $failed = $counts['retry'] + $counts['rejected'] + $counts['conflicts'];
        $previous = get_user_meta( $owner, self::HC_STATE, true );
        $last_success = is_array( $previous ) ? (string) ( $previous['last_success'] ?? '' ) : '';
        $now = gmdate( 'Y-m-d H:i:s' );
        if ( 0 === $failed ) $last_success = $now;
        update_user_meta( $owner, self::HC_STATE, array(
            'attempt_utc' => $now, 'last_success' => $last_success,
            'status' => $failed ? 'partial' : 'complete', 'counts' => $counts,
        ) );
    }
    public static function for_owner( $owner ) {
        $owner = absint( $owner );
        if ( ! self::allowed( $owner ) ) return self::denied();
        $now = time();
        $cards = array();
        $garmin_active = '1' === (string) get_user_meta( $owner, 'swimlog_garmin_sync_enabled', true );
        $garmin_attempt = self::timestamp( (string) get_user_meta( $owner, 'swimlog_garmin_sync_last_attempt', true ), true );
        $garmin_success = self::timestamp( (string) get_user_meta( $owner, 'swimlog_garmin_sync_last_success', true ), true );
        $garmin_error = get_user_meta( $owner, 'swimlog_garmin_sync_last_error', true );
        $garmin_result = get_user_meta( $owner, 'swimlog_garmin_sync_last_result', true );
        $garmin_state = $garmin_error || ( is_array( $garmin_result ) && ( (int) ( $garmin_result['pending'] ?? 0 ) > 0 || (int) ( $garmin_result['open_water_review'] ?? 0 ) > 0 ) ) ? 'partial' : 'complete';
        $garmin_next = wp_next_scheduled( 'swimlog_garmin_scheduled_sync', array( $owner ) );
        if ( $garmin_active && ! $garmin_next ) $garmin_state = 'schedule_error';
        if ( $garmin_active && ! Garmin_Personal_API::connection_ready( $owner ) ) $garmin_state = 'failed';
        $garmin_card = self::card( 'Garmin activities', $garmin_active,
            self::classify( $garmin_active, $garmin_state, $garmin_success, $garmin_attempt, $now ),
            $garmin_attempt, $garmin_success, $garmin_next, $garmin_result,
            Garmin_Personal_API::connection_ready( $owner ) ? 'Connection verified' : ( Garmin_Personal_API::is_configured( $owner ) ? 'Connection not verified' : 'No connection' ) );
        $garmin_card['last_completed_scan'] = self::timestamp( (string) get_user_meta( $owner, 'swimlog_garmin_sync_last_run', true ), true );
        $garmin_card['last_partial_scan'] = self::timestamp( (string) get_user_meta( $owner, 'swimlog_garmin_sync_last_partial', true ), true );
        $cards[] = $garmin_card;

        $measurement_categories = Garmin_Measurement_Sync::categories( $owner );
        $measure_state = get_user_meta( $owner, Garmin_Measurement_Sync::STATE, true );
        $measure_state = is_array( $measure_state ) ? $measure_state : array();
        $measure_next = wp_next_scheduled( Garmin_Measurement_Sync::HOOK, array( $owner ) );
        $measure_enabled = (bool) $measurement_categories;
        $measure_status = (string) ( $measure_state['status'] ?? '' );
        if ( $measure_enabled && ! $measure_next ) $measure_status = 'schedule_error';
        if ( $measure_enabled && ! Garmin_Personal_API::connection_ready( $owner ) ) $measure_status = 'failed';
        $measure_counts = array();
        foreach ( (array) ( $measure_state['results'] ?? array() ) as $result ) if ( is_array( $result ) ) {
            foreach ( array( 'added', 'updated', 'skipped', 'failed' ) as $key ) $measure_counts[$key] = (int) ( $measure_counts[$key] ?? 0 ) + max( 0, (int) ( $result[$key] ?? 0 ) );
        }
        $measure_attempt = self::timestamp( (string) ( $measure_state['attempt_utc'] ?? '' ) );
        $measure_success = self::timestamp( (string) get_user_meta( $owner, Garmin_Measurement_Sync::LAST_SUCCESS, true ) );
        if ( null === $measure_success && 'complete' === $measure_status ) $measure_success = self::timestamp( (string) ( $measure_state['finished_utc'] ?? '' ) );
        $cards[] = self::card( 'Garmin measurements', $measure_enabled,
            self::classify( $measure_enabled, $measure_status, $measure_success, $measure_attempt, $now ),
            $measure_attempt, $measure_success, $measure_next, $measure_counts,
            $measure_enabled ? implode( ', ', array_map( 'sanitize_key', $measurement_categories ) ) : 'Not scheduled' );

        $ih_settings = IHealth_Background_Sync::settings( $owner );
        $ih_state = get_user_meta( $owner, IHealth_Background_Sync::STATE, true );
        $ih_state = is_array( $ih_state ) ? $ih_state : array();
        $ih_enabled = ! empty( $ih_settings['enabled'] );
        $ih_status = (string) ( $ih_state['status'] ?? '' );
        $ih_next = wp_next_scheduled( IHealth_Background_Sync::HOOK, array( $owner ) );
        if ( $ih_enabled && ! $ih_next ) $ih_status = 'schedule_error';
        if ( $ih_enabled && null === IHealth_OAuth::connection( $owner ) ) $ih_status = 'failed';
        $ih_counts = array();
        foreach ( (array) ( $ih_state['results'] ?? array() ) as $result ) if ( is_array( $result ) ) {
            foreach ( array( 'added', 'updated', 'skipped', 'failed', 'conflicts', 'possible_duplicates' ) as $key ) $ih_counts[$key] = (int) ( $ih_counts[$key] ?? 0 ) + max( 0, (int) ( $result[$key] ?? 0 ) );
        }
        $ih_attempt = self::timestamp( (string) ( $ih_state['attempt_utc'] ?? '' ) );
        $ih_completed = self::timestamp( (string) get_user_meta( $owner, IHealth_Background_Sync::LAST_COMPLETED, true ) );
        $ih_partial = self::timestamp( (string) get_user_meta( $owner, IHealth_Background_Sync::LAST_PARTIAL, true ) );
        $ih_success = self::timestamp( (string) get_user_meta( $owner, IHealth_Background_Sync::LAST_SUCCESS, true ) );
        if ( null === $ih_completed && in_array( $ih_status, array( 'complete', 'complete_with_errors' ), true ) ) $ih_completed = self::timestamp( (string) ( $ih_state['finished_utc'] ?? '' ) );
        if ( null === $ih_partial && 'complete_with_errors' === $ih_status ) $ih_partial = self::timestamp( (string) ( $ih_state['finished_utc'] ?? '' ) );
        if ( null === $ih_success && 'complete' === $ih_status ) $ih_success = self::timestamp( (string) ( $ih_state['finished_utc'] ?? '' ) );
        $ih_card = self::card( 'iHealth measurements', $ih_enabled,
            self::classify( $ih_enabled, $ih_status, $ih_success, $ih_attempt, $now ),
            $ih_attempt, $ih_success, $ih_next, $ih_counts, $ih_enabled ? implode( ', ', array_map( 'sanitize_key', $ih_settings['categories'] ) ) : 'Not scheduled' );
        $ih_card['last_completed_scan'] = $ih_completed;
        $ih_card['last_partial_scan'] = $ih_partial;
        $cards[] = $ih_card;

        $hc_active = Health_Connect_Tokens::is_active( $owner ) || App_API_Tokens::has_scope( $owner, 'health_connect:write' );
        $hc_state = get_user_meta( $owner, self::HC_STATE, true );
        $hc_state = is_array( $hc_state ) ? $hc_state : array();
        $hc_attempt = self::timestamp( (string) ( $hc_state['attempt_utc'] ?? '' ) );
        $hc_success = self::timestamp( (string) ( $hc_state['last_success'] ?? '' ) );
        $cards[] = self::card( 'Health Connect', $hc_active,
            self::classify( $hc_active, (string) ( $hc_state['status'] ?? '' ), $hc_success, $hc_attempt, $now, false ),
            $hc_attempt, $hc_success, null, $hc_state['counts'] ?? array(),
            'App-initiated push; no WordPress schedule' );

        return $cards;
    }
}
