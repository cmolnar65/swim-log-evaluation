<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\App_API_Authorization;
use SwimLogEvaluation\App_API_Tokens;

require_once dirname( __DIR__ ) . '/includes/class-app-api-tokens.php';
require_once dirname( __DIR__ ) . '/includes/class-app-api-authorization.php';

/** Minimal code-table fixture for PKCE exchange and replay regression coverage. */
final class AppApiAuthorizationTestDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $codes = array();

	public function prepare( $sql, ...$args ) { return json_encode( array( $sql, $args ) ); }

	public function insert( $table, $data ) {
		$this->codes[ $data['code_hash'] ] = $data;
		return 1;
	}

	public function delete( $table, $where ) {
		$deleted = 0;
		foreach ( $this->codes as $hash => $row ) {
			$matches = true;
			foreach ( $where as $key => $value ) {
				if ( ! isset( $row[ $key ] ) || (string) $row[ $key ] !== (string) $value ) $matches = false;
			}
			if ( $matches ) {
				unset( $this->codes[ $hash ] );
				$deleted++;
			}
		}
		return $deleted;
	}

	public function get_row( $prepared ) {
		list( $sql, $args ) = json_decode( $prepared, true );
		if ( false === strpos( $sql, 'WHERE code_hash = %s' ) ) return null;
		$row = $this->codes[ $args[1] ] ?? null;
		if ( ! $row
			|| $row['client_id'] !== $args[2]
			|| $row['redirect_uri'] !== $args[3]
			|| $row['code_challenge'] !== $args[4]
			|| $row['expires_at_utc'] <= $args[5]
			|| null !== $row['consumed_at_utc']
		) return null;
		return (object) array( 'owner_id' => $row['owner_id'] );
	}

	public function query( $prepared ) {
		list( $sql, $args ) = json_decode( $prepared, true );
		if ( 0 === strpos( $sql, 'DELETE FROM' ) ) {
			$deleted = 0;
			foreach ( $this->codes as $hash => $row ) {
				if ( $row['expires_at_utc'] <= $args[1] || null !== $row['consumed_at_utc'] ) {
					unset( $this->codes[ $hash ] );
					$deleted++;
				}
			}
			return $deleted;
		}
		if ( 0 !== strpos( $sql, 'UPDATE' ) ) return 0;
		$hash = $args[2];
		if ( ! isset( $this->codes[ $hash ] ) ) return 0;
		$row =& $this->codes[ $hash ];
		if ( (int) $row['owner_id'] !== (int) $args[3]
			|| $row['client_id'] !== $args[4]
			|| $row['redirect_uri'] !== $args[5]
			|| $row['code_challenge'] !== $args[6]
			|| $row['expires_at_utc'] <= $args[7]
			|| null !== $row['consumed_at_utc']
		) return 0;
		$row['consumed_at_utc'] = $args[1];
		return 1;
	}
}

final class AppApiAuthorizationTest extends TestCase {
	private $previous;

	protected function setUp(): void {
		global $wpdb, $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta;
		$this->previous = array(
			'wpdb' => isset( $wpdb ) ? $wpdb : null,
			'user' => isset( $swimlog_test_current_user_id ) ? $swimlog_test_current_user_id : null,
			'caps' => isset( $swimlog_test_capabilities ) ? $swimlog_test_capabilities : null,
			'logged_in' => isset( $swimlog_test_logged_in ) ? $swimlog_test_logged_in : null,
			'meta' => isset( $swimlog_test_user_meta ) ? $swimlog_test_user_meta : null,
		);
		$wpdb = new AppApiAuthorizationTestDB();
		$swimlog_test_current_user_id = 42;
		$swimlog_test_capabilities = array( 'swimlog_view_own_results' => true, 'swimlog_manage_own_workouts' => true );
		$swimlog_test_logged_in = true;
		$swimlog_test_user_meta = array( 42 => array( 'swimlog_rest_api_access' => '1' ) );
	}

	protected function tearDown(): void {
		global $wpdb, $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta;
		$wpdb = $this->previous['wpdb'];
		$swimlog_test_current_user_id = $this->previous['user'];
		$swimlog_test_capabilities = $this->previous['caps'];
		$swimlog_test_logged_in = $this->previous['logged_in'];
		$swimlog_test_user_meta = $this->previous['meta'];
	}

	public function test_pkce_authorization_binds_client_redirect_and_state() {
		$valid = array(
			'response_type' => 'code',
			'client_id' => App_API_Authorization::CLIENT_ID,
			'redirect_uri' => App_API_Authorization::REDIRECT_URI,
			'code_challenge' => str_repeat( 'A', 43 ),
			'code_challenge_method' => 'S256',
			'state' => str_repeat( 'B', 43 ),
		);
		$this->assertTrue( App_API_Authorization::valid_authorization_parameters( $valid ) );
		$this->assertFalse( App_API_Authorization::valid_authorization_parameters( array_merge( $valid, array( 'redirect_uri' => 'https://attacker.example/callback' ) ) ) );
		$this->assertFalse( App_API_Authorization::valid_authorization_parameters( array_merge( $valid, array( 'client_id' => 'another_client' ) ) ) );
		$this->assertFalse( App_API_Authorization::valid_authorization_parameters( array_merge( $valid, array( 'code_challenge_method' => 'plain' ) ) ) );
		$this->assertTrue( App_API_Authorization::valid_authorization_parameters( array_merge( $valid, array( 'scope' => 'health:write' ) ) ) );
		$this->assertFalse( App_API_Authorization::valid_authorization_parameters( array_merge( $valid, array( 'scope' => 'health:admin' ) ) ) );
	}

	public function test_app_token_is_owner_bound_scoped_separate_and_revocable() {
		global $swimlog_test_user_meta;
		$token = App_API_Tokens::issue_for_authorized_owner( 42 );
		$this->assertIsString( $token );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'preferences:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'workouts:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'goals:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'planning:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'events:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'sync:read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'reconciliation:write' ) );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health:read' ), 'Health readings require separate consent.' );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'location:read' ), 'Precise routes require separate consent.' );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health_connect:write' ), 'Health Connect upload is absent from a new account connection.' );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health:write' ), 'Manual health access requires separate consent.' );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( str_replace( 'slapi_42_', 'slapi_43_', $token ), 'read' ) );
		$this->assertSame( 'slapi_', substr( $token, 0, 6 ) );
		$this->assertArrayNotHasKey( 'swimlog_health_connect_tokens', $swimlog_test_user_meta[42] );
		$this->assertNotSame( $token, $swimlog_test_user_meta[42][App_API_Tokens::META_KEY]['token_hash'], 'The bearer secret is never stored in plaintext.' );
		$read_only = $swimlog_test_user_meta[42][App_API_Tokens::META_KEY];
		$read_only['scopes'] = array( 'read' );
		$swimlog_test_user_meta[42][App_API_Tokens::META_KEY] = $read_only;
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'workouts:write' ), 'Read-only tokens cannot mutate user resources.' );
		$read_only['scopes'] = App_API_Tokens::SCOPES;
		$swimlog_test_user_meta[42][App_API_Tokens::META_KEY] = $read_only;

		$swimlog_test_user_meta[42]['swimlog_rest_api_access'] = '0';
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'read' ), 'Disabling REST API Access immediately disables the app token.' );
		$swimlog_test_user_meta[42]['swimlog_rest_api_access'] = '1';
		$this->assertTrue( App_API_Tokens::revoke( 42 ) );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'read' ) );
	}

	public function test_code_exchange_consumes_pkce_code_once_and_issues_only_app_token() {
		global $wpdb;
		$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
		$challenge = App_API_Authorization::challenge_for_verifier( $verifier );
		$code = App_API_Authorization::create_code_for_current_user( $challenge );
		$this->assertIsString( $code );
		$this->assertCount( 1, $wpdb->codes );
		$this->assertNotSame( $code, reset( $wpdb->codes )['code_hash'] );

		$payload = array(
			'grant_type' => 'authorization_code',
			'client_id' => App_API_Authorization::CLIENT_ID,
			'redirect_uri' => App_API_Authorization::REDIRECT_URI,
			'code' => $code,
			'code_verifier' => str_repeat( 'x', 43 ),
		);
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $payload ) );
		$payload['code_verifier'] = $verifier;
		$result = App_API_Authorization::exchange( $payload );
		$this->assertIsArray( $result );
		$this->assertSame( array( 'access_token', 'token_type', 'scope' ), array_keys( $result ) );
		$this->assertSame( 'Bearer', $result['token_type'] );
		$this->assertSame( 'read preferences:write workouts:write goals:write planning:write events:write sync:read imports:read reconciliation:read reconciliation:write', $result['scope'] );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $result['access_token'], 'read' ) );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $result['access_token'], 'health-connect:import' ) );
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $payload ), 'Authorization codes cannot be replayed.' );
		$payload['owner_id'] = 99;
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $payload ), 'Client-supplied owner IDs are rejected.' );
	}

	public function test_optional_health_and_location_scopes_require_signed_explicit_consent() {
		$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
		$challenge = App_API_Authorization::challenge_for_verifier( $verifier );
		$code = App_API_Authorization::create_code_for_current_user( $challenge, array( 'health:read', 'location:read' ) );
		$this->assertIsString( $code );
		$payload = array(
			'grant_type' => 'authorization_code',
			'client_id' => App_API_Authorization::CLIENT_ID,
			'redirect_uri' => App_API_Authorization::REDIRECT_URI,
			'code' => $code,
			'code_verifier' => $verifier,
		);
		$tampered = $payload;
		$tampered['code'] = str_replace( '_hl_', '_h_', $code );
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $tampered ), 'Scope claims cannot be altered after consent.' );
		$result = App_API_Authorization::exchange( $payload );
		$this->assertIsArray( $result );
		$this->assertStringContainsString( 'health:read location:read', $result['scope'] );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $result['access_token'], 'health:read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $result['access_token'], 'location:read' ) );
	}


	public function test_health_connect_scope_is_incremental_preserves_the_token_and_all_previous_scopes() {
		global $wpdb, $swimlog_test_user_meta;
		$token = App_API_Tokens::issue_for_authorized_owner( 42, array( 'health:read', 'location:read' ) );
		$this->assertIsString( $token );
		$before = $swimlog_test_user_meta[42][App_API_Tokens::META_KEY];
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health_connect:write' ) );

		$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
		$challenge = App_API_Authorization::challenge_for_verifier( $verifier );
		$code = App_API_Authorization::create_code_for_current_user( $challenge, array( 'health_connect:write' ) );
		$this->assertIsString( $code );
		$this->assertSame( $before, $swimlog_test_user_meta[42][App_API_Tokens::META_KEY], 'Pending consent does not grant upload permission.' );

		$payload = array(
			'grant_type' => 'authorization_code',
			'client_id' => App_API_Authorization::CLIENT_ID,
			'redirect_uri' => App_API_Authorization::REDIRECT_URI,
			'code' => $code,
			'code_verifier' => $verifier,
		);
		$swimlog_test_user_meta[43]['swimlog_rest_api_access'] = '1';
		$other = App_API_Tokens::issue_for_authorized_owner( 43 );
		$this->assertIsString( $other );
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $payload, $other ), 'A different account token cannot accept this browser-session grant.' );
		$this->assertSame( $before, $swimlog_test_user_meta[42][App_API_Tokens::META_KEY], 'A mismatched connection leaves the original token untouched.' );

		$result = App_API_Authorization::exchange( $payload, $token );
		$this->assertIsArray( $result );
		$this->assertSame( $token, $result['access_token'], 'Incremental consent keeps the existing bearer token.' );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'health_connect:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'health:read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'location:read' ) );
		$this->assertStringContainsString( 'health_connect:write', $result['scope'] );
		$this->assertSame( $before['token_hash'], $swimlog_test_user_meta[42][App_API_Tokens::META_KEY]['token_hash'] );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $other, 'health_connect:write' ) );
	}

	public function test_manual_health_scope_is_incremental_owner_bound_and_separate_from_provider_reading_access() {
		global $wpdb, $swimlog_test_user_meta;
		$token = App_API_Tokens::issue_for_authorized_owner( 42, array( 'health:read', 'location:read' ) );
		$this->assertIsString( $token );
		$before = $swimlog_test_user_meta[42][App_API_Tokens::META_KEY];
		$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
		$code = App_API_Authorization::create_code_for_current_user( App_API_Authorization::challenge_for_verifier( $verifier ), array( 'health:write' ) );
		$this->assertIsString( $code );
		$this->assertStringContainsString( '_m_', $code, 'Manual-health consent is encoded in the signed one-time code.' );
		$this->assertSame( $before, $swimlog_test_user_meta[42][App_API_Tokens::META_KEY], 'Pending consent does not grant the scope.' );
		$payload = array( 'grant_type' => 'authorization_code', 'client_id' => App_API_Authorization::CLIENT_ID, 'redirect_uri' => App_API_Authorization::REDIRECT_URI, 'code' => $code, 'code_verifier' => $verifier );
		$result = App_API_Authorization::exchange( $payload, $token );
		$this->assertIsArray( $result );
		$this->assertSame( $token, $result['access_token'] );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'health:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'health:read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'location:read' ) );
		$this->assertStringContainsString( 'health:write', $result['scope'] );
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $payload, $token ), 'The manual-health consent code cannot be replayed.' );
	}

	public function test_failed_or_cancelled_incremental_consent_keeps_existing_permissions() {
		global $wpdb, $swimlog_test_user_meta;
		$token = App_API_Tokens::issue_for_authorized_owner( 42, array( 'location:read' ) );
		$before = $swimlog_test_user_meta[42][App_API_Tokens::META_KEY];
		$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
		$code = App_API_Authorization::create_code_for_current_user( App_API_Authorization::challenge_for_verifier( $verifier ), array( 'health_connect:write' ) );
		$this->assertIsString( $code );
		$payload = array( 'grant_type' => 'authorization_code', 'client_id' => App_API_Authorization::CLIENT_ID, 'redirect_uri' => App_API_Authorization::REDIRECT_URI, 'code' => $code, 'code_verifier' => str_repeat( 'x', 43 ) );
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::exchange( $payload, $token ), 'PKCE failure must not grant the requested scope.' );
		$this->assertSame( $before, $swimlog_test_user_meta[42][App_API_Tokens::META_KEY] );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'location:read' ) );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health_connect:write' ) );

		// The browser Cancel button and an unchecked incremental permission both
		// return before the handler creates an authorization code.
		$pending_codes = count( $wpdb->codes );
		$cancel_submission = array(
			'response_type' => 'code',
			'client_id' => App_API_Authorization::CLIENT_ID,
			'redirect_uri' => App_API_Authorization::REDIRECT_URI,
			'code_challenge' => App_API_Authorization::challenge_for_verifier( $verifier ),
			'code_challenge_method' => 'S256',
			'state' => str_repeat( 'C', 43 ),
			'scope' => 'health_connect:write',
			'swimlog_app_api_authorization_action' => 'cancel',
		);
		$this->assertTrue( App_API_Authorization::user_cancelled_authorization( $cancel_submission ) );
		$declined_submission = $cancel_submission;
		$declined_submission['swimlog_app_api_authorization_action'] = 'authorize';
		$this->assertTrue( App_API_Authorization::user_cancelled_authorization( $declined_submission ) );
		$approved_submission = $declined_submission;
		$approved_submission['health_connect_upload'] = '1';
		$this->assertFalse( App_API_Authorization::user_cancelled_authorization( $approved_submission ) );
		$this->assertSame( $pending_codes, count( $wpdb->codes ), 'Cancellation creates no authorization code.' );
		$this->assertSame( $before, $swimlog_test_user_meta[42][App_API_Tokens::META_KEY] );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health_connect:write' ) );
	}

	public function test_revoking_health_connect_scope_only_clears_upload_and_checkpoint() {
		global $swimlog_test_user_meta;
		$token = App_API_Tokens::issue_for_authorized_owner( 42, array( 'health:read', 'location:read' ) );
		$this->assertTrue( App_API_Tokens::grant_scope( 42, $token, 'health_connect:write' ) );
		$swimlog_test_user_meta[42]['swimlog_health_connect_last_batch_v1'] = array( 'status' => 'complete' );
		$this->assertTrue( App_API_Tokens::revoke_scope( 42, 'health_connect:write' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'location:read' ) );
		$this->assertSame( 42, App_API_Tokens::owner_for_token( $token, 'health:read' ) );
		$this->assertSame( 0, App_API_Tokens::owner_for_token( $token, 'health_connect:write' ) );
		$this->assertSame( '', get_user_meta( 42, 'swimlog_health_connect_last_batch_v1', true ) );
		$this->assertNotEmpty( $swimlog_test_user_meta[42][App_API_Tokens::META_KEY]['token_hash'] );
	}


	public function test_authorization_requires_rest_api_opt_in_and_both_owner_capabilities() {
		global $swimlog_test_user_meta, $swimlog_test_capabilities;
		$swimlog_test_user_meta[42]['swimlog_rest_api_access'] = '0';
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::create_code_for_current_user( str_repeat( 'A', 43 ) ) );
		$swimlog_test_user_meta[42]['swimlog_rest_api_access'] = '1';
		unset( $swimlog_test_capabilities['swimlog_manage_own_workouts'] );
		$this->assertInstanceOf( WP_Error::class, App_API_Authorization::create_code_for_current_user( str_repeat( 'A', 43 ) ) );
	}
}
