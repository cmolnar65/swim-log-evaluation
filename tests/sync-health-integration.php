<?php
// Synthetic, disposable owner-only synchronization health integration.
use SwimLogEvaluation\Sync_Health as Health;
use SwimLogEvaluation\Health_Connect_Tokens;
use SwimLogEvaluation\App_API_Tokens;
use SwimLogEvaluation\Admin_Sync_Health;
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-sync-health.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-sync-health.php';

$previous = get_current_user_id();
$owner = wp_create_user( 'sync_health_' . wp_generate_password( 8, false ), wp_generate_password( 28 ) );
if ( is_wp_error( $owner ) ) throw new RuntimeException( 'Synthetic owner creation failed' );
$owner = (int) $owner;
$checks = 0;
$verify = static function ( $result, $message ) use ( &$checks ) {
    ++$checks;
    if ( ! $result ) throw new RuntimeException( $message );
};
try {
    $user = new WP_User( $owner );
    $user->add_cap( 'swimlog_manage_own_workouts' );
    $user->add_cap( 'swimlog_view_own_results' );
    wp_set_current_user( $owner );
    $initial = Health::for_owner( $owner );
    $verify( ! is_wp_error( $initial ) && 4 === count( $initial ), 'All four independent sync streams visible to owner' );
    $verify( array( 'Garmin activities', 'Garmin measurements', 'iHealth measurements', 'Health Connect' ) === array_column( $initial, 'name' ), 'Consistent dashboard order' );
    $verify( 'disabled' === $initial[0]['status'] && 'disabled' === $initial[3]['status'], 'Not configured providers are not claimed healthy' );
    $token = Health_Connect_Tokens::issue( $owner );
    $verify( is_string( $token ), 'Synthetic owner authorizes Health Connect' );
    Health::record_health_connect( $owner, array(
        'workouts' => array( array( 'status' => 'added', 'source_key_hash' => 'SECRET_SOURCE' ), array( 'status' => 'duplicate' ) ),
        'measurements' => array( array( 'status' => 'conflict', 'provider' => 'SECRET_PROVIDER' ) ),
    ) );
    $with_failure = Health::for_owner( $owner );
    $verify( 'attention' === $with_failure[3]['status'] && null === $with_failure[3]['last_success'], 'Partial push does not count as successful batch' );
    $verify( 1 === $with_failure[3]['counts']['conflicts'], 'Safe error counts retained' );
    Health::record_health_connect( $owner, array( 'workouts' => array( array( 'status' => 'added' ) ) ) );
    $complete = Health::for_owner( $owner );
    $verify( 'healthy' === $complete[3]['status'] && null !== $complete[3]['last_success'], 'A fully completed push is healthy' );
    ob_start(); Admin_Sync_Health::render(); $html = ob_get_clean();
    $verify( false !== strpos( $html, 'Synchronization Health' ) && false !== strpos( $html, 'Health Connect' ), 'Private status page renders connected sources' );
    $verify( false === strpos( $html, $token ) && false === strpos( $html, 'SECRET_SOURCE' ) && false === strpos( $html, 'SECRET_PROVIDER' ), 'No token or provider source data leaks through status page' );
    $verify( false === strpos( wp_json_encode( $complete ), $token ), 'No token in model response' );
    $replacement = Health_Connect_Tokens::issue( $owner );
    $verify( is_string( $replacement ) && $replacement !== $token, 'New app authorization replaces the previous token' );
    $reset = Health::for_owner( $owner );
    $verify( 'never_run' === $reset[3]['status'] && null === $reset[3]['last_success'], 'Reauthorization does not inherit a previous app success' );
    update_user_meta( $owner, 'swimlog_rest_api_access', '1' );
    $app_token = App_API_Tokens::issue_for_authorized_owner( $owner );
    $token_hash = get_user_meta( $owner, App_API_Tokens::META_KEY, true )['token_hash'] ?? '';
    $verify( is_string( $app_token ) && 0 === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'New general app token starts without Health Connect upload access' );
    $verify( true === App_API_Tokens::grant_scope( $owner, $app_token, 'health_connect:write' ), 'Explicit consent adds upload scope to the existing app token' );
    $verify( $token_hash === ( get_user_meta( $owner, App_API_Tokens::META_KEY, true )['token_hash'] ?? '' ) && $owner === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'Granted scope preserves the same owner-bound token' );
    $verify( Health_Connect_Tokens::revoke( $owner ), 'Legacy token can be revoked independently' );
    $app_status = Health::for_owner( $owner );
    $verify( 'never_run' === $app_status[3]['status'], 'Sync Health remains enabled from the general token after legacy-token revocation' );
    Health::record_health_connect( $owner, array( 'workouts' => array( array( 'status' => 'added' ) ) ) );
    $checkpoint = get_user_meta( $owner, Health::HC_STATE, true );
    $verify( is_array( $checkpoint ) && 'complete' === $checkpoint['status'], 'Scoped app uploads create the usual bounded Health Connect checkpoint' );
    wp_set_current_user( $previous );
    $verify( is_wp_error( Health::for_owner( $owner ) ), 'Different logged-in user cannot read owner dashboard' );
    wp_set_current_user( $owner );
    $verify( true === App_API_Tokens::revoke_scope( $owner, 'health_connect:write' ), 'Revoke only Health Connect upload permission' );
    $verify( $owner === App_API_Tokens::owner_for_token( $app_token, 'read' ), 'Scope revocation leaves the account connection active' );
    $verify( 0 === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'Revoked scope no longer authorizes uploads' );
    $verify( '' === get_user_meta( $owner, Health::HC_STATE, true ), 'Scope revocation clears the prior Health Connect batch checkpoint' );
    $revoked = Health::for_owner( $owner );
    $verify( 'disabled' === $revoked[3]['status'], 'Revoked upload access is disabled despite the still-active app connection' );
    WP_CLI::success( 'Sync health passed ' . $checks . ' owner-only status, privacy and aggregation assertions.' );
} finally {
    wp_set_current_user( $previous );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user( $owner );
}
