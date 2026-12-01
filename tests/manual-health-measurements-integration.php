<?php
// Synthetic, disposable integration for the scoped manual health measurement API.
use SwimLogEvaluation\App_API_Tokens;
use SwimLogEvaluation\Database;
use SwimLogEvaluation\Health_Measurement_Store as Store;

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-measurement-store.php';

$previous = get_current_user_id();
$users = array();
$checks = 0;
$verify = static function ( $condition, $message ) use ( &$checks ) {
    ++$checks;
    if ( ! $condition ) throw new RuntimeException( $message );
};
$dispatch = static function ( $method, $route, $params, $token ) {
    $request = new WP_REST_Request( $method, '/swimlog/v1/' . ltrim( $route, '/' ) );
    if ( 'GET' === $method ) {
        $request->set_query_params( $params );
    } else {
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( $params ) );
    }
    $request->set_header( 'Authorization', 'Bearer ' . $token );
    return rest_do_request( $request );
};

try {
    foreach ( array( 'manual_health_owner', 'manual_health_other' ) as $name ) {
        $id = wp_create_user( $name . '_' . wp_generate_password( 8, false ), wp_generate_password( 32 ) );
        if ( is_wp_error( $id ) ) throw new RuntimeException( 'Synthetic manual-health account creation failed.' );
        $users[] = (int) $id;
        $user = new WP_User( $id );
        $user->add_cap( 'swimlog_manage_own_workouts' );
        $user->add_cap( 'swimlog_view_own_results' );
        update_user_meta( $id, 'swimlog_rest_api_access', '1' );
    }
    list( $owner, $other ) = $users;
    wp_set_current_user( $owner );
    $owner_token = App_API_Tokens::issue_for_authorized_owner( $owner );
    $other_token = App_API_Tokens::issue_for_authorized_owner( $other );
    $verify( is_string( $owner_token ) && is_string( $other_token ), 'Issue two owner-bound account tokens.' );
    $day = wp_date( 'Y-m-d' );
    $date_query = array( 'start' => $day, 'end' => $day );
    $default = $dispatch( 'GET', 'app/manual-health-measurements', $date_query, $owner_token );
    $verify( $default->get_status() >= 400, 'The default account token cannot read manual health records.' );
    $verify( true === App_API_Tokens::grant_scope( $owner, $owner_token, 'health:write' ), 'Explicitly grant only manual health access to the owner token.' );
    $verify( 0 === App_API_Tokens::owner_for_token( $owner_token, 'health:read' ), 'Manual health scope does not grant provider measurement access.' );

    $observed = new DateTimeImmutable( $day . ' 09:30:00', wp_timezone() );
    $timestamp = $observed->format( 'Y-m-d\TH:i:sP' );
    $provider_weight_report = array( 'provider' => 'garmin', 'category' => 'weight', 'calendar_date' => $day, 'fetched_at_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'summary' => array(), 'context' => array() );
    $provider_weight_observation = array(
        'role' => 'sample',
        'observed_at_utc' => $observed->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
        'source_local_time' => $observed->format( 'Y-m-d\TH:i:s' ),
        'source_offset_seconds' => $observed->getOffset(),
        'calendar_date' => $day,
        'date_basis' => 'source_local',
        'values' => array( 'weight' => array( 'value' => '68.0388555', 'unit' => 'kg' ) ),
    );
    wp_set_current_user( $owner );
    $verify( ! is_wp_error( Store::save_report( $owner, $provider_weight_report, array( $provider_weight_observation ) ) ), 'Insert a synthetic provider weight matching the manual entry.' );

    $entries = array(
        array( 'category' => 'blood_pressure', 'observed_at' => $timestamp, 'systolic' => '120', 'diastolic' => '80' ),
        array( 'category' => 'heart_rate', 'observed_at' => $timestamp, 'value' => '72', 'unit' => 'bpm' ),
        array( 'category' => 'weight', 'observed_at' => $timestamp, 'value' => '150', 'unit' => 'lb' ),
    );
    foreach ( $entries as $entry ) {
        $response = $dispatch( 'POST', 'app/manual-health-measurements', $entry, $owner_token );
        $verify( 200 === $response->get_status() && 'saved' === $response->get_data()['status'], 'Owner can save one private ' . $entry['category'] . ' reading.' );
        $verify( 'private, no-store' === $response->get_headers()['Cache-Control'], 'Manual write response is private and uncached.' );
    }
    $duplicate = $dispatch( 'POST', 'app/manual-health-measurements', $entries[1], $owner_token );
    $verify( 200 === $duplicate->get_status() && 'already_saved' === $duplicate->get_data()['status'], 'Repeating an identical timestamp and reading is idempotent.' );
    $foreign = $dispatch( 'POST', 'app/manual-health-measurements', $entries[1], $other_token );
    $verify( $foreign->get_status() >= 400, 'Another owner's token cannot create manual readings.' );

    $bad_payload = $entries[0];
    $bad_payload['owner_id'] = $other;
    $bad = $dispatch( 'POST', 'app/manual-health-measurements', $bad_payload, $owner_token );
    $verify( $bad->get_status() >= 400, 'Client-supplied owner identifiers are rejected.' );

    // A provider measurement on the same date must not leak through the manual-only read route.
    $provider_report = array( 'provider' => 'ihealth', 'category' => 'blood_pressure', 'calendar_date' => $day, 'fetched_at_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'summary' => array(), 'context' => array() );
    $provider_observation = array(
        'role' => 'sample',
        'observed_at_utc' => $observed->modify( '-1 hour' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
        'source_local_time' => $observed->modify( '-1 hour' )->format( 'Y-m-d\TH:i:s' ),
        'source_offset_seconds' => $observed->getOffset(),
        'calendar_date' => $day,
        'date_basis' => 'source_local',
        'values' => array( 'systolic' => array( 'value' => 118, 'unit' => 'mmHg' ), 'diastolic' => array( 'value' => 78, 'unit' => 'mmHg' ) ),
    );
    wp_set_current_user( $owner );
    $verify( ! is_wp_error( Store::save_report( $owner, $provider_report, array( $provider_observation ) ) ), 'Insert a synthetic provider reading for source-isolation verification.' );

    $read = $dispatch( 'GET', 'app/manual-health-measurements', $date_query, $owner_token );
    $data = $read->get_data();
    $readings = $data['days'][0]['readings'] ?? array();
    $verify( 200 === $read->get_status() && 'private, no-store' === $read->get_headers()['Cache-Control'], 'Manual read route is owner-bound and private.' );
    $verify( 3 === count( $readings ), 'Manual read route returns only the three owner-entered records.' );
    $verify( array( 'blood_pressure', 'heart_rate', 'weight' ) === array_values( array_unique( array_column( $readings, 'category' ) ) ), 'Manual projection retains the supported categories.' );
    $verify( 3 === count( array_filter( $readings, static function ( $reading ) { return 'Manual' === $reading['source']; } ) ), 'Manual projection labels records accurately.' );
    $verify( false === strpos( wp_json_encode( $data ), 'iHealth' ), 'Manual-only read does not expose provider records.' );
    $verify( false === strpos( wp_json_encode( $data ), 'external_id' ) && false === strpos( wp_json_encode( $data ), 'provenance' ), 'Manual projection omits source identifiers and provenance.' );

    $revoke = $dispatch( 'DELETE', 'me/manual-health-access', array(), $owner_token );
    $verify( 200 === $revoke->get_status() && 0 === App_API_Tokens::owner_for_token( $owner_token, 'health:write' ), 'Owner can revoke manual health access without replacing the account token.' );
    $verify( $owner === App_API_Tokens::owner_for_token( $owner_token, 'read' ), 'Revoking manual health access preserves the account connection.' );
    WP_CLI::success( 'Manual health API passed ' . $checks . ' private storage, scope, validation, idempotency and source-isolation assertions.' );
} finally {
    global $wpdb;
    foreach ( $users as $id ) {
        foreach ( array( 'health_report_members', 'health_measurements', 'health_reports' ) as $table_name ) {
            Database::write( 'delete', Database::table( $table_name ), array( 'user_id' => $id ) );
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $id );
    }
    wp_set_current_user( $previous );
}
