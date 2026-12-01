<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-app-api-tokens.php';

/** Browser consent and one-time PKCE authorization-code exchange for general app API access. */
final class App_API_Authorization {
	const CLIENT_ID = 'swimlog_android_api';
	const REDIRECT_URI = 'com.cmolnar65.swimlog:/oauth2redirect';
	const CODE_TTL = 300;
	const AUTHORIZE_PAGE = 'swimlog-app-api-authorize';

	public static function valid_authorization_parameters( $parameters ) {
		if ( ! is_array( $parameters ) ) return false;
		return isset( $parameters['response_type'], $parameters['client_id'], $parameters['redirect_uri'], $parameters['code_challenge'], $parameters['code_challenge_method'], $parameters['state'] )
			&& is_string( $parameters['response_type'] ) && 'code' === $parameters['response_type']
			&& is_string( $parameters['client_id'] ) && self::CLIENT_ID === $parameters['client_id']
			&& is_string( $parameters['redirect_uri'] ) && self::REDIRECT_URI === $parameters['redirect_uri']
			&& is_string( $parameters['code_challenge'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]{43}$/D', $parameters['code_challenge'] )
			&& is_string( $parameters['code_challenge_method'] ) && 'S256' === $parameters['code_challenge_method']
			&& is_string( $parameters['state'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]{43,128}$/D', $parameters['state'] )
			&& ( ! isset( $parameters['scope'] ) || ( is_string( $parameters['scope'] ) && in_array( $parameters['scope'], array( 'health_connect:write', 'health:write' ), true ) ) );
	}

	public static function challenge_for_verifier( $verifier ) {
		if ( ! is_string( $verifier ) || 1 !== preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $verifier ) ) return new \WP_Error( 'swimlog_app_api_authorization', __( 'The app API authorization could not be completed.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 401 ) );
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	/** Render private data/API preference scopes to the authenticated swimmer for explicit consent. */
	public static function admin_page() {
		if ( ! is_ssl() ) wp_die( esc_html__( 'App API authorization requires HTTPS.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
		if ( ! current_user_can( 'swimlog_view_own_results' ) || ! current_user_can( 'swimlog_manage_own_workouts' ) ) wp_die( esc_html__( 'You cannot authorize app API access for this account.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
		nocache_headers();
		if ( ! headers_sent() ) header( 'Referrer-Policy: no-referrer' );
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $request_method ) wp_die( esc_html__( 'Submit authorization through the secure Swim Log form.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 405 ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only OAuth initiation is bound to random state and PKCE; consent uses a nonce.
		$input = wp_unslash( $_GET );
		if ( ! self::valid_authorization_parameters( $input ) ) wp_die( esc_html__( 'This app API authorization request is invalid or expired. Return to the app and try again.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 400 ) );
		$owner = (int) get_current_user_id();
		$incremental_scope = $input['scope'] ?? '';
		$incremental = in_array( $incremental_scope, array( 'health_connect:write', 'health:write' ), true );
		if ( $incremental && ! App_API_Tokens::is_active( $owner ) ) wp_die( esc_html__( 'Connect Swim Log in the app before adding this permission.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
		$api_enabled = '1' === (string) get_user_meta( $owner, 'swimlog_rest_api_access', true );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Authorize Swim Log Android API Access', 'chriss-swim-training-progress-evaluation' ); ?></h1>
			<?php if ( ! $api_enabled ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Enable REST API Access in Swimmer Configuration before authorizing this connection.', 'chriss-swim-training-progress-evaluation' ); ?></p><p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=swimlog-privacy' ) ); ?>"><?php esc_html_e( 'Open Swimmer Configuration', 'chriss-swim-training-progress-evaluation' ); ?></a></p></div>
			<?php else : ?>
				<p><?php esc_html_e( 'This connection can read your private workout history, calendar, personal bests, events, training analytics, synchronization health, import diagnostics, and duplicate review details. It can also review possible cross-source matches, create, edit, and delete your own workouts, goals, planned workouts, structured workouts, and event results. It can update your display preferences: units, first day of week, and training-volume period.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<?php if ( $incremental ) : ?>
					<?php if ( 'health:write' === $incremental_scope ) : ?>
						<p><?php esc_html_e( 'This lets the app add and display only blood pressure, heart-rate, and weight readings that you enter manually. It does not let the app read measurements from Garmin, iHealth, or Health Connect. Your current token and previously granted permissions stay active.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<?php else : ?>
						<p><?php esc_html_e( 'This adds Health Connect upload permission to your existing app connection. Your current token and every previously granted permission stay active.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<p><?php esc_html_e( 'Optional health-measurement and precise-route access are off unless you select them below. Health Connect upload access is not included in the account connection; the app can request it later when you enable Health Connect sync.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<p><?php esc_html_e( 'There is one active app API token per account. A new account authorization replaces the previous token; incremental Health Connect consent keeps the same token. You can revoke app access in Swimmer Configuration.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=swimlog_app_api_authorize' ) ); ?>">
					<?php wp_nonce_field( 'swimlog_app_api_authorize' ); ?>
					<input type="hidden" name="response_type" value="code">
					<input type="hidden" name="client_id" value="<?php echo esc_attr( $input['client_id'] ); ?>">
					<input type="hidden" name="redirect_uri" value="<?php echo esc_attr( $input['redirect_uri'] ); ?>">
					<input type="hidden" name="code_challenge" value="<?php echo esc_attr( $input['code_challenge'] ); ?>">
					<input type="hidden" name="code_challenge_method" value="S256">
					<input type="hidden" name="state" value="<?php echo esc_attr( $input['state'] ); ?>">
					<?php if ( $incremental ) : ?>
						<input type="hidden" name="scope" value="<?php echo esc_attr( $incremental_scope ); ?>">
						<?php if ( 'health:write' === $incremental_scope ) : ?>
							<p><label><input type="checkbox" name="manual_health_write" value="1"> <?php esc_html_e( 'Allow this app to save and display the blood pressure, heart-rate, and weight readings I enter manually', 'chriss-swim-training-progress-evaluation' ); ?></label></p>
						<?php else : ?>
							<p><label><input type="checkbox" name="health_connect_upload" value="1"> <?php esc_html_e( 'Allow this app to upload the private workouts and measurements I select in Health Connect', 'chriss-swim-training-progress-evaluation' ); ?></label></p>
						<?php endif; ?>
					<?php else : ?>
						<p><label><input type="checkbox" name="health_measurements" value="1"> <?php esc_html_e( 'Allow this app to read my health measurements', 'chriss-swim-training-progress-evaluation' ); ?></label></p>
						<p><label><input type="checkbox" name="location_routes" value="1"> <?php esc_html_e( 'Allow this app to read precise GPS routes for my workouts', 'chriss-swim-training-progress-evaluation' ); ?></label></p>
					<?php endif; ?>
					<p><button class="button button-primary" type="submit" name="swimlog_app_api_authorization_action" value="authorize"><?php if ( 'health:write' === $incremental_scope ) : ?><?php esc_html_e( 'Continue with selected manual measurement access', 'chriss-swim-training-progress-evaluation' ); ?><?php elseif ( $incremental ) : ?><?php esc_html_e( 'Continue with selected Health Connect access', 'chriss-swim-training-progress-evaluation' ); ?><?php else : ?><?php esc_html_e( 'Authorize app API access', 'chriss-swim-training-progress-evaluation' ); ?><?php endif; ?></button>
					<button class="button" type="submit" name="swimlog_app_api_authorization_action" value="cancel"><?php esc_html_e( 'Cancel', 'chriss-swim-training-progress-evaluation' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Return true for an explicit cancel or declined incremental upload checkbox. */
	public static function user_cancelled_authorization( $input ) {
		if ( ! is_array( $input ) ) return false;
		$action = isset( $input['swimlog_app_api_authorization_action'] ) && is_string( $input['swimlog_app_api_authorization_action'] ) ? sanitize_key( $input['swimlog_app_api_authorization_action'] ) : '';
		if ( 'cancel' === $action ) return true;
		if ( 'authorize' !== $action ) return false;
		if ( 'health_connect:write' === ( $input['scope'] ?? '' ) ) return ! isset( $input['health_connect_upload'] ) || '1' !== $input['health_connect_upload'];
		if ( 'health:write' === ( $input['scope'] ?? '' ) ) return ! isset( $input['manual_health_write'] ) || '1' !== $input['manual_health_write'];
		return false;
	}

	public static function handle_admin_post() {
		if ( ! is_ssl() ) wp_die( esc_html__( 'App API authorization requires HTTPS.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
		if ( ! current_user_can( 'swimlog_view_own_results' ) || ! current_user_can( 'swimlog_manage_own_workouts' ) ) wp_die( esc_html__( 'You cannot authorize app API access for this account.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
		check_admin_referer( 'swimlog_app_api_authorize' );
		$input = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		if ( ! self::valid_authorization_parameters( $input ) ) wp_die( esc_html__( 'This app API authorization request is invalid or expired. Return to the app and try again.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 400 ) );
		if ( '1' !== (string) get_user_meta( get_current_user_id(), 'swimlog_rest_api_access', true ) ) wp_die( esc_html__( 'Enable REST API Access in Swimmer Configuration before authorizing this connection.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
		if ( self::user_cancelled_authorization( $input ) ) self::redirect_to_app( array( 'error' => 'access_denied', 'state' => $input['state'] ) );
		$action = isset( $input['swimlog_app_api_authorization_action'] ) && is_string( $input['swimlog_app_api_authorization_action'] ) ? sanitize_key( $input['swimlog_app_api_authorization_action'] ) : '';
		if ( 'authorize' !== $action ) wp_die( esc_html__( 'This app API authorization request is invalid. Return to the app and try again.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 400 ) );
		$incremental_scope = $input['scope'] ?? '';
		$incremental = in_array( $incremental_scope, array( 'health_connect:write', 'health:write' ), true );
		$optional_scopes = array();
		if ( $incremental ) {
			if ( ! App_API_Tokens::is_active( get_current_user_id() ) ) wp_die( esc_html__( 'Connect Swim Log in the app before adding this permission.', 'chriss-swim-training-progress-evaluation' ), '', array( 'response' => 403 ) );
			$optional_scopes[] = $incremental_scope;
		} else {
			if ( isset( $input['health_measurements'] ) && '1' === $input['health_measurements'] ) $optional_scopes[] = 'health:read';
			if ( isset( $input['location_routes'] ) && '1' === $input['location_routes'] ) $optional_scopes[] = 'location:read';
		}
		$code = self::create_code_for_current_user( $input['code_challenge'], $optional_scopes );
		if ( is_wp_error( $code ) ) wp_die( esc_html( $code->get_error_message() ), esc_html__( 'App API authorization failed', 'chriss-swim-training-progress-evaluation' ), array( 'response' => 500 ) );
		self::redirect_to_app( array( 'code' => $code, 'state' => $input['state'] ) );
	}

	public static function create_code_for_current_user( $challenge, $optional_scopes = array() ) {
		$owner = (int) get_current_user_id();
		if ( ! is_array( $optional_scopes ) || array_diff( $optional_scopes, App_API_Tokens::OPTIONAL_SCOPES ) ) return new \WP_Error( 'swimlog_app_api_authorization', __( 'The app API authorization could not be completed.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 400 ) );
		$optional_scopes = array_values( array_unique( $optional_scopes ) );
		$incremental_scopes = array_values( array_intersect( $optional_scopes, array( 'health_connect:write', 'health:write' ) ) );
		$incremental = ! empty( $incremental_scopes );
		if ( $incremental && ( 1 !== count( $optional_scopes ) || 1 !== count( $incremental_scopes ) || ! App_API_Tokens::is_active( $owner ) ) ) return new \WP_Error( 'swimlog_app_api_authorization', __( 'Optional write access requires an existing app connection and separate consent.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 403 ) );
		if ( $owner <= 0 || ! is_user_logged_in() || ! current_user_can( 'swimlog_view_own_results' ) || ! current_user_can( 'swimlog_manage_own_workouts' ) || '1' !== (string) get_user_meta( $owner, 'swimlog_rest_api_access', true ) || ! is_string( $challenge ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{43}$/D', $challenge ) ) return new \WP_Error( 'swimlog_app_api_authorization', __( 'The app API authorization could not be completed.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 401 ) );
		try {
			$secret = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
			$flags = $incremental ? ( 'health_connect:write' === $incremental_scopes[0] ? 'w' : 'm' ) : ( ( in_array( 'health:read', $optional_scopes, true ) ? 'h' : '' ) . ( in_array( 'location:read', $optional_scopes, true ) ? 'l' : '' ) );
			if ( '' === $flags ) $flags = '-';
			$code = 'slapia_' . $secret . '_' . $flags . '_' . self::code_signature( $secret, $flags );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'swimlog_app_api_authorization', __( 'An app API authorization code could not be created.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) );
		}
		global $wpdb;
		$table = Database::table( 'health_connect_auth_codes' );
		$now = gmdate( 'Y-m-d H:i:s' );
		Database::write( 'query', $wpdb->prepare( 'DELETE FROM %i WHERE expires_at_utc <= %s OR consumed_at_utc IS NOT NULL', $table, $now ) );
		Database::write( 'delete', $table, array( 'owner_id' => $owner, 'client_id' => self::CLIENT_ID ) );
		$inserted = Database::write( 'insert', $table, array(
			'code_hash' => hash( 'sha256', $code ),
			'owner_id' => $owner,
			'client_id' => self::CLIENT_ID,
			'redirect_uri' => self::REDIRECT_URI,
			'code_challenge' => $challenge,
			'expires_at_utc' => gmdate( 'Y-m-d H:i:s', time() + self::CODE_TTL ),
			'consumed_at_utc' => null,
			'created_at_utc' => $now,
		) );
		return false === $inserted ? new \WP_Error( 'swimlog_app_api_authorization', __( 'An app API authorization code could not be saved. Try again.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 500 ) ) : $code;
	}

	public static function exchange( $payload, $existing_token = null ) {
		$fields = array( 'grant_type', 'client_id', 'redirect_uri', 'code', 'code_verifier' );
		if ( ! is_array( $payload ) || array_diff( array_keys( $payload ), $fields ) || array_diff( $fields, array_keys( $payload ) ) ) return self::invalid_code();
		foreach ( $fields as $field ) if ( ! is_string( $payload[ $field ] ) ) return self::invalid_code();
		if ( 'authorization_code' !== $payload['grant_type'] || self::CLIENT_ID !== $payload['client_id'] || self::REDIRECT_URI !== $payload['redirect_uri'] ) return self::invalid_code();
		$optional_scopes = self::scopes_from_code( $payload['code'] );
		if ( false === $optional_scopes ) return self::invalid_code();
		$incremental_scopes = array_values( array_intersect( $optional_scopes, array( 'health_connect:write', 'health:write' ) ) );
		$incremental = ! empty( $incremental_scopes );
		$challenge = self::challenge_for_verifier( $payload['code_verifier'] );
		if ( is_wp_error( $challenge ) ) return self::invalid_code();
		global $wpdb;
		$table = Database::table( 'health_connect_auth_codes' );
		$code_hash = hash( 'sha256', $payload['code'] );
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = Database::read( 'get_row', $wpdb->prepare( 'SELECT owner_id FROM %i WHERE code_hash = %s AND client_id = %s AND redirect_uri = %s AND code_challenge = %s AND expires_at_utc > %s AND consumed_at_utc IS NULL', $table, $code_hash, self::CLIENT_ID, self::REDIRECT_URI, $challenge, $now ) );
		if ( ! $row ) return self::invalid_code();
		if ( $incremental && ( ! is_string( $existing_token ) || App_API_Tokens::owner_for_token( $existing_token, 'read' ) !== (int) $row->owner_id ) ) return self::invalid_code();
		$consumed = Database::write( 'query', $wpdb->prepare( 'UPDATE %i SET consumed_at_utc = %s WHERE code_hash = %s AND owner_id = %d AND client_id = %s AND redirect_uri = %s AND code_challenge = %s AND expires_at_utc > %s AND consumed_at_utc IS NULL', $table, $now, $code_hash, (int) $row->owner_id, self::CLIENT_ID, self::REDIRECT_URI, $challenge, $now ) );
		if ( 1 !== (int) $consumed ) return self::invalid_code();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
		if ( $incremental ) {
			$granted = App_API_Tokens::grant_scope( (int) $row->owner_id, $existing_token, $incremental_scopes[0] );
			if ( is_wp_error( $granted ) ) return $granted;
			$token = $existing_token;
			$scopes = App_API_Tokens::scopes_for_owner( (int) $row->owner_id );
		} else {
			$token = App_API_Tokens::issue_for_authorized_owner( (int) $row->owner_id, $optional_scopes );
			if ( is_wp_error( $token ) ) return $token;
			$scopes = array_merge( App_API_Tokens::DEFAULT_SCOPES, $optional_scopes );
		}
		Database::write( 'delete', $table, array( 'code_hash' => $code_hash ) );
		return array( 'access_token' => $token, 'token_type' => 'Bearer', 'scope' => implode( ' ', $scopes ) );
	}

	private static function code_signature( $secret, $flags ) {
		return rtrim( strtr( base64_encode( hash_hmac( 'sha256', 'swimlog-app-api-v1|' . $flags . '|' . $secret, wp_salt( 'auth' ), true ) ), '+/', '-_' ), '=' );
	}

	/** Optional consent scopes are signed into the opaque code so the existing code table needs no schema change. */
	private static function scopes_from_code( $code ) {
		if ( ! is_string( $code ) || 1 !== preg_match( '/^slapia_([A-Za-z0-9_-]{43})_(-|h|l|hl|w|m)_([A-Za-z0-9_-]{43})$/D', $code, $matches ) ) return false;
		if ( ! hash_equals( self::code_signature( $matches[1], $matches[2] ), $matches[3] ) ) return false;
		$scopes = array();
		if ( false !== strpos( $matches[2], 'h' ) ) $scopes[] = 'health:read';
		if ( false !== strpos( $matches[2], 'l' ) ) $scopes[] = 'location:read';
		if ( 'w' === $matches[2] ) $scopes[] = 'health_connect:write';
		if ( 'm' === $matches[2] ) $scopes[] = 'health:write';
		return $scopes;
	}

	private static function invalid_code() {
		return new \WP_Error( 'swimlog_app_api_authorization', __( 'The app API authorization code is invalid, expired, or already used.', 'chriss-swim-training-progress-evaluation' ), array( 'status' => 401 ) );
	}

	private static function redirect_to_app( $parameters ) {
		$query = http_build_query( $parameters, '', '&', PHP_QUERY_RFC3986 );
		$callback = self::REDIRECT_URI . '?' . $query;
		$title = isset( $parameters['error'] ) ? __( 'Authorization cancelled', 'chriss-swim-training-progress-evaluation' ) : __( 'Authorization complete', 'chriss-swim-training-progress-evaluation' );
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		status_header( 200 );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $title ); ?></title></head>
		<body><main>
			<h1><?php echo esc_html( $title ); ?></h1>
			<p><?php esc_html_e( 'Return to Swim Log Android to continue. If the app does not open automatically, use the button below.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<p><a href="<?php echo esc_attr( $callback ); ?>"><?php esc_html_e( 'Return to Swim Log Android', 'chriss-swim-training-progress-evaluation' ); ?></a></p>
		</main><script>window.location.replace(<?php echo wp_json_encode( $callback ); ?>);</script></body></html>
		<?php
		exit;
	}
}
