<?php
// Synthetic authorization-code integration test in disposable wp-env only; never shipped.
use SwimLogEvaluation\Database;
use SwimLogEvaluation\Health_Connect_Authorization;
use SwimLogEvaluation\Health_Connect_Tokens;
use SwimLogEvaluation\App_API_Authorization;
use SwimLogEvaluation\App_API_Tokens;
use SwimLogEvaluation\Sync_Health;

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-database.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-connect-tokens.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-health-connect-authorization.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-authorization.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-sync-health.php';

global $wpdb;
$checks = 0;
$verify = static function ( $condition, $message ) use ( &$checks ) {
	++$checks;
	if ( ! $condition ) throw new RuntimeException( $message );
};
$previous_user = get_current_user_id();
$previous_https = isset( $_SERVER['HTTPS'] ) ? $_SERVER['HTTPS'] : null;
$previous_db_version = get_option( 'swimlog_db_version', false );
$owner = wp_create_user( 'swimlog_hc_auth_' . strtolower( wp_generate_password( 8, false ) ), wp_generate_password( 32 ) );
$other = wp_create_user( 'swimlog_hc_auth_other_' . strtolower( wp_generate_password( 8, false ) ), wp_generate_password( 32 ) );
if ( is_wp_error( $owner ) || is_wp_error( $other ) ) throw new RuntimeException( 'Could not create synthetic authorization owners.' );
$owner = (int) $owner;
$other = (int) $other;
try {
	foreach ( array( $owner, $other ) as $user_id ) {
		( new WP_User( $user_id ) )->add_cap( 'swimlog_manage_own_workouts' );
		( new WP_User( $user_id ) )->add_cap( 'swimlog_view_own_results' );
		update_user_meta( $user_id, 'swimlog_rest_api_access', '1' );
	}
	$_SERVER['HTTPS'] = 'on';
	$verify( Database::install_schema(), 'Database schema install/verification failed.' );
	$verify( false !== has_action( 'admin_post_swimlog_hc_authorize', array( Health_Connect_Authorization::class, 'handle_admin_post' ) ), 'Consent submissions must use the authenticated admin-post handler before page output.' );
	update_option( 'swimlog_db_version', SWIMLOG_EVALUATION_DB_VERSION );
	wp_set_current_user( $owner );
	$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
	$challenge = Health_Connect_Authorization::challenge_for_verifier( $verifier );
	$verify( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM' === $challenge, 'PKCE S256 vector mismatch.' );
	$old_token = Health_Connect_Tokens::issue( $owner );
	$verify( is_string( $old_token ) && $owner === Health_Connect_Tokens::owner_for_token( $old_token ), 'Existing manual owner token is active before consent.' );
	$code = Health_Connect_Authorization::create_code_for_current_user( $challenge );
	$verify( is_string( $code ) && 1 === preg_match( '/^slhca_[A-Za-z0-9_-]{43}$/D', $code ), 'WordPress did not issue an authorization code.' );
	$code_hash = hash( 'sha256', $code );
	$stored_hash = Database::read( 'get_var', $wpdb->prepare( 'SELECT code_hash FROM %i WHERE code_hash = %s AND owner_id = %d', Database::table( 'health_connect_auth_codes' ), $code_hash, $owner ) );
	$verify( $code_hash === $stored_hash && $code !== $stored_hash, 'Only the authorization-code hash is stored.' );

	$base = array( 'grant_type' => 'authorization_code', 'client_id' => Health_Connect_Authorization::CLIENT_ID, 'redirect_uri' => Health_Connect_Authorization::REDIRECT_URI, 'code' => $code, 'code_verifier' => $verifier );
	$forged = $base;
	$forged['owner_id'] = $owner + 1;
	$verify( 401 === swimlog_hc_authorization_test_request_token( $forged )->get_status(), 'Caller-supplied owner ID must be rejected.' );
	$wrong_verifier = $base;
	$wrong_verifier['code_verifier'] = str_repeat( 'x', 43 );
	$verify( 401 === swimlog_hc_authorization_test_request_token( $wrong_verifier )->get_status(), 'Incorrect PKCE verifier must be rejected.' );
	$verify( $owner === Health_Connect_Tokens::owner_for_token( $old_token ), 'Failed exchanges leave the existing token active.' );
	$response = swimlog_hc_authorization_test_request_token( $base );
	$verify( 200 === $response->get_status(), 'Valid PKCE exchange failed.' );
	$data = $response->get_data();
	$verify( isset( $data['access_token'], $data['token_type'] ) && 'Bearer' === $data['token_type'] && ! isset( $data['owner_id'] ), 'Exchange returns only a bearer token, not owner identity.' );
	$verify( $owner === Health_Connect_Tokens::owner_for_token( $data['access_token'] ), 'Exchanged token is scoped to the WordPress session owner.' );
	$verify( 0 === Health_Connect_Tokens::owner_for_token( $old_token ), 'Successful authorization replaces the previous owner token.' );
	$verify( 401 === swimlog_hc_authorization_test_request_token( $base )->get_status(), 'A consumed authorization code cannot be replayed.' );

	$legacy_batch = array( 'contract_version' => 1, 'batch_id' => 'batch-legacy-0001', 'workouts' => array(), 'measurements' => array() );
	$legacy_import = swimlog_hc_authorization_test_import( $data['access_token'], $legacy_batch );
	$verify( 200 === $legacy_import->get_status(), 'Legacy slhc_ token remains accepted by the import receiver.' );

	$app_token = App_API_Tokens::issue_for_authorized_owner( $owner, array( 'health:read', 'location:read' ) );
	$verify( is_string( $app_token ) && 0 === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'New account token has no Health Connect upload scope by default.' );
	$unscoped = swimlog_hc_authorization_test_import( $app_token, $legacy_batch );
	$verify( 401 === $unscoped->get_status(), 'A general app token without health_connect:write is rejected.' );
	$other_app_token = App_API_Tokens::issue_for_authorized_owner( $other );
	$verify( is_string( $other_app_token ), 'A separate synthetic app connection was created.' );
	$other_unscoped = swimlog_hc_authorization_test_import( $other_app_token, $legacy_batch );
	$verify( 401 === $other_unscoped->get_status(), 'An unrelated account token cannot upload without its own consent.' );

	$app_verifier = 'E9s9Qk9wKf5vR1_bVkW5gLKtRzjXwD8V0cYHnG-4Jhw';
	$app_challenge = App_API_Authorization::challenge_for_verifier( $app_verifier );
	$app_code = App_API_Authorization::create_code_for_current_user( $app_challenge, array( 'health_connect:write' ) );
	$verify( is_string( $app_code ), 'Incremental Health Connect consent creates a PKCE app authorization code.' );
	$app_payload = array( 'grant_type' => 'authorization_code', 'client_id' => App_API_Authorization::CLIENT_ID, 'redirect_uri' => App_API_Authorization::REDIRECT_URI, 'code' => $app_code, 'code_verifier' => $app_verifier );
	$wrong_owner_exchange = swimlog_app_api_test_exchange( $app_payload, $other_app_token );
	$verify( 401 === $wrong_owner_exchange->get_status() && 0 === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'A code from one browser account cannot upgrade a different account token.' );
	$wrong_verifier_payload = $app_payload;
	$wrong_verifier_payload['code_verifier'] = str_repeat( 'z', 43 );
	$failed_upgrade = swimlog_app_api_test_exchange( $wrong_verifier_payload, $app_token );
	$verify( 401 === $failed_upgrade->get_status() && $owner === App_API_Tokens::owner_for_token( $app_token, 'read' ) && 0 === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'Failed PKCE exchange leaves the original account token and permissions working.' );
	$upgraded = swimlog_app_api_test_exchange( $app_payload, $app_token );
	$verify( 200 === $upgraded->get_status(), 'Valid incremental PKCE consent upgrades the existing token.' );
	$upgraded_data = $upgraded->get_data();
	$verify( $app_token === $upgraded_data['access_token'] && false !== strpos( $upgraded_data['scope'], 'health_connect:write' ), 'Upgrade returns the same token with the new upload scope.' );
	$verify( $owner === App_API_Tokens::owner_for_token( $app_token, 'health:read' ) && $owner === App_API_Tokens::owner_for_token( $app_token, 'location:read' ), 'Previously granted optional scopes survive incremental consent.' );

	$forged_owner_batch = $legacy_batch;
	$forged_owner_batch['owner_id'] = $other;
	$forged_owner = swimlog_hc_authorization_test_import( $app_token, $forged_owner_batch );
	$verify( 400 === $forged_owner->get_status(), 'The import contract rejects a caller-supplied owner ID.' );
	$workout_batch = array(
		'contract_version' => 1,
		'batch_id' => 'batch-appwrite-0001',
		'workouts' => array( array(
			'record_id' => 'synthetic-app-scope-swim',
			'origin' => 'com.swimlog.synthetic',
			'activity' => 'pool_swimming',
			'start_time' => '2026-11-28T10:00:00Z',
			'end_time' => '2026-11-28T10:20:00Z',
			'distance_m' => 1000,
			'pool_length_value' => 25,
			'pool_length_unit' => 'm',
		) ),
		'measurements' => array(),
	);
	$app_import = swimlog_hc_authorization_test_import( $app_token, $workout_batch );
	$verify( 200 === $app_import->get_status() && 'added' === $app_import->get_data()['results']['workouts'][0]['status'], 'A scoped app token can import a private workout.' );
	$owner_count = (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id=%d AND source_type=%s', Database::table( 'workouts' ), $owner, 'health_connect' ) );
	$other_count = (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id=%d AND source_type=%s', Database::table( 'workouts' ), $other, 'health_connect' ) );
	$verify( 1 === $owner_count && 0 === $other_count, 'The bearer token determines the imported workout owner.' );

	$verify( Health_Connect_Tokens::revoke( $owner ), 'Remove the legacy credential while retaining the account token.' );
	$scoped_only = swimlog_hc_authorization_test_import( $app_token, array( 'contract_version' => 1, 'batch_id' => 'batch-appwrite-0002', 'workouts' => array(), 'measurements' => array() ) );
	$verify( 200 === $scoped_only->get_status(), 'Health Connect uploads work with only the scoped general app token.' );
	$revoke = new WP_REST_Request( 'DELETE', '/swimlog/v1/me/health-connect-access' );
	$revoke->set_header( 'authorization', 'Bearer ' . $app_token );
	$revoked = rest_do_request( $revoke );
	$verify( 200 === $revoked->get_status(), 'The app can revoke Health Connect scope without revoking its account token.' );
	$verify( $owner === App_API_Tokens::owner_for_token( $app_token, 'read' ) && 0 === App_API_Tokens::owner_for_token( $app_token, 'health_connect:write' ), 'Scope-only revocation preserves read and account access.' );
	$verify( '' === get_user_meta( $owner, Sync_Health::HC_STATE, true ), 'Revoking upload permission clears the old batch checkpoint.' );
	$revoked_import = swimlog_hc_authorization_test_import( $app_token, $legacy_batch );
	$verify( 401 === $revoked_import->get_status(), 'The app token cannot upload after its Health Connect scope is revoked.' );


	$expired = Health_Connect_Authorization::create_code_for_current_user( $challenge );
	$expired_hash = hash( 'sha256', $expired );
	Database::write( 'update', Database::table( 'health_connect_auth_codes' ), array( 'expires_at_utc' => gmdate( 'Y-m-d H:i:s', time() - 1 ) ), array( 'code_hash' => $expired_hash ) );
	$expired_payload = $base;
	$expired_payload['code'] = $expired;
	$verify( 401 === swimlog_hc_authorization_test_request_token( $expired_payload )->get_status(), 'Expired authorization code must be rejected.' );

	$_SERVER['HTTPS'] = 'off';
	$verify( 403 === swimlog_hc_authorization_test_request_token( $base )->get_status(), 'Token exchange requires HTTPS.' );
	WP_CLI::success( 'Health Connect browser consent and PKCE token exchange passed ' . $checks . ' checks.' );
} finally {
	$_SERVER['HTTPS'] = null === $previous_https ? '' : $previous_https;
	wp_set_current_user( $owner );
	Health_Connect_Tokens::revoke( $owner );
	App_API_Tokens::revoke( $owner );
	Database::write( 'delete', Database::table( 'health_connect_auth_codes' ), array( 'owner_id' => $owner ) );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $owner );
	wp_delete_user( $other );
	wp_set_current_user( $previous_user );
	if ( false === $previous_db_version ) delete_option( 'swimlog_db_version' );
	else update_option( 'swimlog_db_version', $previous_db_version );
}

function swimlog_hc_authorization_test_import( $token, $payload ) {
	$request = new WP_REST_Request( 'POST', '/swimlog/v1/health-connect/import-batch' );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_header( 'authorization', 'Bearer ' . $token );
	$request->set_body( wp_json_encode( $payload ) );
	return rest_do_request( $request );
}

function swimlog_app_api_test_exchange( $payload, $token ) {
	$request = new WP_REST_Request( 'POST', '/swimlog/v1/app-api/token' );
	$request->set_header( 'content-type', 'application/json' );
	if ( is_string( $token ) ) $request->set_header( 'authorization', 'Bearer ' . $token );
	$request->set_body( wp_json_encode( $payload ) );
	return rest_do_request( $request );
}

function swimlog_hc_authorization_test_request_token( $payload ) {
	$request = new WP_REST_Request( 'POST', '/swimlog/v1/health-connect/token' );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_body( wp_json_encode( $payload ) );
	return rest_do_request( $request );
}
