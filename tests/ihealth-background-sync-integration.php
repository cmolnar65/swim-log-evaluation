<?php
// Synthetic-only iHealth background sync, token refresh and owner-scoped persistence integration.
use SwimLogEvaluation\Database;
use SwimLogEvaluation\IHealth_OAuth as OAuth;
use SwimLogEvaluation\IHealth_Background_Sync as Sync;
use SwimLogEvaluation\Health_Measurement_Store as Store;

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-ihealth-background-sync.php';

global $wpdb;
$previous_user = (int) get_current_user_id();
$old_application = get_option( OAuth::APP_OPTION, null );
$users = array();
$weight_fails = true;
$refresh_calls = 0;
$bp_calls = 0;
$checks = 0;
$timestamp = time() - 300;
$verify = static function ( $condition, $message ) use ( &$checks ) { ++$checks; if ( ! $condition ) throw new RuntimeException( $message ); };
$mock = static function ( $pre, $args, $url ) use ( &$weight_fails, &$refresh_calls, &$bp_calls, $timestamp ) {
    if ( false !== strpos( $url, 'userauthorization' ) ) {
        parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
        if ( 'refresh_token' === ( $query['response_type'] ?? '' ) ) {
            ++$refresh_calls;
            return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array(
                'AccessToken' => 'synthetic-ihealth-refreshed-access',
                'RefreshToken' => 'synthetic-ihealth-rotated-refresh',
                'UserID' => 'synthetic-ihealth-account',
                'Expires' => 3600,
                'APIName' => 'OpenApiWeight OpenApiBP',
            ) ) );
        }
        return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array(
            'APIName' => 'OpenApiWeight OpenApiBP',
            'AccessToken' => 'synthetic-ihealth-expiring-access',
            'RefreshToken' => 'synthetic-ihealth-refresh',
            'UserID' => 'synthetic-ihealth-account',
            'Expires' => 1,
        ) ) );
    }
    if ( false !== strpos( $url, '/weight.json/' ) ) {
        if ( $weight_fails ) return array( 'response' => array( 'code' => 503 ), 'body' => '{}' );
        return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array(
            'WeightDataList' => array(), 'PageLength' => 25, 'RecordCount' => 0, 'NextPageUrl' => '',
        ) ) );
    }
    if ( false !== strpos( $url, '/bp.json/' ) ) {
        ++$bp_calls;
        return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array(
            'BPUnit' => 'mmHg',
            'BPDataList' => array( array(
                'DataID' => 'synthetic-ihealth-background-bp',
                'MDate' => (string) $timestamp,
                'HP' => 121,
                'LP' => 79,
                'HR' => 64,
                'Note' => 'must-not-be-retained',
            ) ),
            'PageLength' => 25,
            'RecordCount' => 1,
            'NextPageUrl' => '',
        ) ) );
    }
    return $pre;
};
add_filter( 'pre_http_request', $mock, 10, 3 );
try {
    $created = wp_create_user( 'swimlog_ihealth_sync_' . wp_generate_password( 8, false ), wp_generate_password( 32 ) );
    $verify( ! is_wp_error( $created ), 'Create synthetic iHealth sync owner.' );
    $owner = (int) $created;
    $users[] = $owner;
    $user = new WP_User( $owner );
    $user->add_cap( 'manage_options' );
    $user->add_cap( 'swimlog_manage_own_workouts' );
    wp_set_current_user( $owner );

    $verify( ! Sync::settings( $owner )['enabled'] && ! wp_next_scheduled( Sync::HOOK, array( $owner ) ), 'Background sync defaults off.' );
    $verify( ! Sync::configure( true, array( 'unknown' ) ), 'Reject unsupported categories.' );
    $view = OAuth::application_view();
    $verify( true === OAuth::save_application( $owner, 'synthetic-ihealth-sync-app', 'synthetic-ihealth-sync-secret', array( 'OpenApiWeight', 'OpenApiBP' ), $view['revision'], array(
        'sc' => 'synthetic-ihealth-sync-sc',
        'weight_sv' => 'synthetic-ihealth-weight-sv',
        'blood_pressure_sv' => 'synthetic-ihealth-bp-sv',
    ) ), 'Save encrypted iHealth app credentials and category signing codes.' );
    $authorization = OAuth::begin_authorization( $owner );
    $verify( is_string( $authorization ), 'Start category-scoped iHealth authorization.' );
    parse_str( (string) parse_url( $authorization, PHP_URL_QUERY ), $auth_query );
    parse_str( (string) parse_url( $auth_query['redirect_uri'] ?? '', PHP_URL_QUERY ), $redirect );
    $verify( true === OAuth::complete_authorization( $owner, array( 'state' => $redirect['state'] ?? '', 'code' => 'synthetic-ihealth-sync-code' ) ), 'Save an expiring synthetic grant with a rotated refresh token.' );

    $verify( true === Sync::configure( true, array( 'weight', 'blood_pressure' ) ), 'Enable hourly sync for authorized measurement categories.' );
    $verify( Sync::settings( $owner )['enabled'] && array( 'weight', 'blood_pressure' ) === Sync::settings( $owner )['categories'], 'Save the selected private categories.' );
    $verify( (bool) wp_next_scheduled( Sync::HOOK, array( $owner ) ), 'Schedule an hourly owner-scoped job.' );

    if ( ! defined( 'DOING_CRON' ) ) define( 'DOING_CRON', true );
    wp_set_current_user( 0 );
    Sync::run( $owner );
    $verify( 0 === get_current_user_id(), 'Restore the previous user after cron processing.' );
    $state = get_user_meta( $owner, Sync::STATE, true );
    $verify( 'complete_with_errors' === $state['status'], 'Record the failed weight category without stopping the job.' );
    $verify( 'failed' === $state['results']['weight']['status'] && 'complete' === $state['results']['blood_pressure']['status'], 'Continue and complete the blood-pressure category after weight fails.' );
    $verify( 1 === $state['results']['blood_pressure']['added'] && 1 === $bp_calls, 'Persist the successful private blood-pressure reading.' );
    $verify( 1 === $refresh_calls, 'Refresh an expiring token once before the first Personal API request.' );

    $connection_meta = get_user_meta( $owner, OAuth::CONNECTION_META, true );
    $verify( false === strpos( (string) $connection_meta, 'synthetic-ihealth-refreshed-access' ) && false === strpos( (string) $connection_meta, 'synthetic-ihealth-rotated-refresh' ), 'Keep refreshed credentials encrypted at rest.' );
    $state_json = wp_json_encode( $state );
    $has_raw_measurement = false;
    array_walk_recursive( $state, static function ( $value ) use ( &$has_raw_measurement ) {
        if ( is_scalar( $value ) && in_array( (string) $value, array( '121', 'synthetic-ihealth-background-bp', 'synthetic-ihealth-expiring-access', 'synthetic-ihealth-refreshed-access', 'synthetic-ihealth-rotated-refresh' ), true ) ) $has_raw_measurement = true;
    } );
    $verify( ! $has_raw_measurement && false === strpos( $state_json, 'synthetic-ihealth-expiring-access' ) && false === strpos( $state_json, 'synthetic-ihealth-background-bp' ), 'Persist only safe aggregate status and counts, never tokens, provider IDs or measurements.' );

    $day = wp_date( 'Y-m-d', $timestamp, wp_timezone() );
    $table = Database::table( 'health_measurements' );
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND provider = %s AND category = %s AND external_id = %s', $table, $owner, 'ihealth', 'blood_pressure', 'synthetic-ihealth-background-bp' ) );
    $verify( $row && false === strpos( $row->provenance_json, 'must-not-be-retained' ), 'Use the existing private, normalized importer and discard provider notes.' );

    $weight_fails = false;
    wp_set_current_user( $owner );
    $verify( true === Sync::configure( true, array( 'weight' ) ), 'Changing categories resets the previous job cursor.' );
    wp_set_current_user( 0 );
    Sync::run( $owner );
    $state = get_user_meta( $owner, Sync::STATE, true );
    $verify( 'complete' === $state['status'] && array( 'weight' ) === $state['categories'], 'A later run processes only the newly selected category.' );
    wp_set_current_user( $owner );
    $verify( true === Sync::configure( false, array( 'weight' ) ), 'Disable iHealth background sync.' );
    wp_set_current_user( 0 );
    $verify( ! Sync::settings( $owner )['enabled'] && ! wp_next_scheduled( Sync::HOOK, array( $owner ) ) && ! wp_next_scheduled( Sync::CONTINUE_HOOK, array( $owner ) ), 'Disabling cancels recurring and continuation events.' );

    WP_CLI::success( 'Synthetic iHealth background sync passed ' . $checks . ' assertions: default-off settings, scoped scheduling, access-token refresh, failure isolation, private importer persistence, safe status storage and disable cleanup.' );
} finally {
    remove_filter( 'pre_http_request', $mock, 10 );
    if ( isset( $owner ) ) {
        Sync::deleted_user( $owner );
        foreach ( array( 'health_measurements', 'health_report_members', 'health_reports' ) as $table_name ) {
            Database::write( 'delete', Database::table( $table_name ), array( 'user_id' => $owner ) );
        }
    }
    foreach ( $users as $user_id ) {
        delete_user_meta( $user_id, OAuth::CONNECTION_META );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $user_id );
    }
    if ( null === $old_application ) delete_option( OAuth::APP_OPTION );
    else update_option( OAuth::APP_OPTION, $old_application, false );
    wp_set_current_user( $previous_user );
}
