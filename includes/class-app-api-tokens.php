<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Owner-bound bearer credentials for the native app REST API. */
final class App_API_Tokens {
	const META_KEY = 'swimlog_app_api_token_v1';
	const DEFAULT_SCOPES = array( 'read', 'preferences:write', 'workouts:write', 'goals:write', 'planning:write', 'events:write', 'sync:read', 'imports:read', 'reconciliation:read', 'reconciliation:write' );
	const INITIAL_OPTIONAL_SCOPES = array( 'health:read', 'location:read' );
	const OPTIONAL_SCOPES = array( 'health:read', 'location:read', 'health_connect:write', 'health:write' );
	const SCOPES = array( 'read', 'preferences:write', 'workouts:write', 'goals:write', 'planning:write', 'events:write', 'sync:read', 'imports:read', 'reconciliation:read', 'reconciliation:write', 'health:read', 'location:read', 'health_connect:write', 'health:write' );

	private static function digest( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/** Issue one revocable app API token after the browser consent code is consumed. */
	public static function issue_for_authorized_owner( $owner, $optional_scopes = array() ) {
		$owner = absint( $owner );
		if ( ! is_array( $optional_scopes ) || array_diff( $optional_scopes, self::INITIAL_OPTIONAL_SCOPES ) ) return new \WP_Error( 'swimlog_app_api_scope', __( 'The requested app API scope is invalid.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 400 ) );
		$optional_scopes = array_values( array_unique( $optional_scopes ) );
		if ( ! $owner || ! user_can( $owner, 'swimlog_view_own_results' ) || ! user_can( $owner, 'swimlog_manage_own_workouts' ) || '1' !== (string) get_user_meta( $owner, 'swimlog_rest_api_access', true ) ) {
			return new \WP_Error( 'swimlog_app_api_forbidden', __( 'This swimmer is not authorized for app API access.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 403 ) );
		}

		try {
			$token = 'slapi_' . $owner . '_' . rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'swimlog_app_api_token', __( 'An app API token could not be generated.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) );
		}

		$previous = get_user_meta( $owner, self::META_KEY, true );
		$stored = array(
			'token_hash' => self::digest( $token ),
			'scopes' => array_merge( self::DEFAULT_SCOPES, $optional_scopes ),
			'created_at_utc' => gmdate( 'Y-m-d H:i:s' ),
		);
		update_user_meta( $owner, self::META_KEY, $stored );
		$verified = get_user_meta( $owner, self::META_KEY, true );
		if ( ! is_array( $verified ) || ! isset( $verified['token_hash'] ) || ! hash_equals( $stored['token_hash'], (string) $verified['token_hash'] ) ) {
			return new \WP_Error( 'swimlog_app_api_token', __( 'An app API token could not be saved.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) );
		}
		if ( is_array( $previous ) && ! empty( $previous['scopes'] ) && in_array( 'health_connect:write', $previous['scopes'], true ) ) delete_user_meta( $owner, 'swimlog_health_connect_last_batch_v1' );
		return $token;
	}

	/** Resolve a token to its owner only when the requested scope is granted. */
	public static function owner_for_token( $token, $required_scope = 'read' ) {
		if ( ! is_string( $token ) || ! in_array( $required_scope, self::SCOPES, true ) || ! preg_match( '/^slapi_(\d{1,20})_([A-Za-z0-9_-]{43})$/D', $token, $matches ) ) return 0;
		$owner = absint( $matches[1] );
		if ( ! $owner ) return 0;
		$stored = get_user_meta( $owner, self::META_KEY, true );
		if ( ! is_array( $stored ) || empty( $stored['token_hash'] ) || ! hash_equals( (string) $stored['token_hash'], self::digest( $token ) ) ) return 0;
		if ( empty( $stored['scopes'] ) || ! is_array( $stored['scopes'] ) || ! in_array( $required_scope, $stored['scopes'], true ) ) return 0;
		if ( '1' !== (string) get_user_meta( $owner, 'swimlog_rest_api_access', true ) || ! user_can( $owner, 'swimlog_view_own_results' ) ) return 0;
		if ( 'read' !== $required_scope && ! user_can( $owner, 'swimlog_manage_own_workouts' ) ) return 0;
		return $owner;
	}

	/** Return whether this owner currently has an app API token. */
	public static function is_active( $owner ) {
		$owner = absint( $owner );
		$stored = $owner ? get_user_meta( $owner, self::META_KEY, true ) : array();
		return is_array( $stored ) && ! empty( $stored['token_hash'] ) && ! empty( $stored['scopes'] );
	}

	/** Return the scopes on an owner's active app token without exposing its hash. */
	public static function scopes_for_owner( $owner ) {
		$owner = absint( $owner );
		$stored = $owner ? get_user_meta( $owner, self::META_KEY, true ) : array();
		return is_array( $stored ) && ! empty( $stored['token_hash'] ) && is_array( $stored['scopes'] ?? null ) ? array_values( array_unique( array_filter( $stored['scopes'], 'is_string' ) ) ) : array();
	}

	/** Check whether the owner's current, enabled app token grants a scope. */
	public static function has_scope( $owner, $scope ) {
		$owner = absint( $owner );
		if ( ! $owner || ! in_array( $scope, self::SCOPES, true ) || ! self::is_active( $owner ) || '1' !== (string) get_user_meta( $owner, 'swimlog_rest_api_access', true ) || ! user_can( $owner, 'swimlog_view_own_results' ) ) return false;
		if ( 'read' !== $scope && ! user_can( $owner, 'swimlog_manage_own_workouts' ) ) return false;
		return in_array( $scope, self::scopes_for_owner( $owner ), true );
	}

	/** Add one explicitly consented permission to the same app token. */
	public static function grant_scope( $owner, $token, $scope ) {
		$owner = absint( $owner );
		if ( ! $owner || ! in_array( $scope, self::OPTIONAL_SCOPES, true ) || self::owner_for_token( $token, 'read' ) !== $owner || ! user_can( $owner, 'swimlog_manage_own_workouts' ) ) return new \WP_Error( 'swimlog_app_api_scope', __( 'The existing app connection could not be upgraded.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 403 ) );
		$stored = get_user_meta( $owner, self::META_KEY, true );
		if ( ! is_array( $stored ) || empty( $stored['token_hash'] ) || ! is_array( $stored['scopes'] ?? null ) ) return new \WP_Error( 'swimlog_app_api_scope', __( 'The existing app connection is unavailable.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 401 ) );
		$stored['scopes'] = array_values( array_unique( array_merge( $stored['scopes'], array( $scope ) ) ) );
		update_user_meta( $owner, self::META_KEY, $stored );
		$verified = get_user_meta( $owner, self::META_KEY, true );
		if ( ! is_array( $verified ) || empty( $verified['token_hash'] ) || ! hash_equals( (string) $stored['token_hash'], (string) $verified['token_hash'] ) || ! in_array( $scope, (array) ( $verified['scopes'] ?? array() ), true ) ) return new \WP_Error( 'swimlog_app_api_scope', __( 'The app permission could not be saved. Your existing connection is unchanged.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) );
		return true;
	}

	/** Revoke one optional permission while leaving the account token and other scopes active. */
	public static function revoke_scope( $owner, $scope ) {
		$owner = absint( $owner );
		if ( ! $owner || ! is_user_logged_in() || (int) get_current_user_id() !== $owner || ! in_array( $scope, self::OPTIONAL_SCOPES, true ) ) return false;
		$stored = get_user_meta( $owner, self::META_KEY, true );
		if ( ! is_array( $stored ) || empty( $stored['token_hash'] ) || ! is_array( $stored['scopes'] ?? null ) ) return false;
		$scopes = array_values( array_filter( $stored['scopes'], static function ( $granted ) use ( $scope ) { return $granted !== $scope; } ) );
		if ( count( $scopes ) === count( $stored['scopes'] ) ) return true;
		$stored['scopes'] = $scopes;
		update_user_meta( $owner, self::META_KEY, $stored );
		$verified = get_user_meta( $owner, self::META_KEY, true );
		if ( ! is_array( $verified ) || empty( $verified['token_hash'] ) || ! hash_equals( (string) $stored['token_hash'], (string) $verified['token_hash'] ) || in_array( $scope, (array) ( $verified['scopes'] ?? array() ), true ) ) return false;
		if ( 'health_connect:write' === $scope ) delete_user_meta( $owner, 'swimlog_health_connect_last_batch_v1' );
		return true;
	}

	/** Revoke the current swimmer's app token; callers cannot revoke another owner. */
	public static function revoke( $owner ) {
		$owner = absint( $owner );
		if ( ! $owner || ! is_user_logged_in() || (int) get_current_user_id() !== $owner ) return false;
		$stored = get_user_meta( $owner, self::META_KEY, true );
		$removed = delete_user_meta( $owner, self::META_KEY );
		if ( $removed && is_array( $stored ) && in_array( 'health_connect:write', (array) ( $stored['scopes'] ?? array() ), true ) ) delete_user_meta( $owner, 'swimlog_health_connect_last_batch_v1' );
		return $removed;
	}
}
