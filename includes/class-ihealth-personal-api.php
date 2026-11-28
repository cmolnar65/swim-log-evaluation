<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-ihealth-oauth.php';

/** Server-side, read-only transport for confirmed iHealth Personal API resources. */
final class IHealth_Personal_API {
    const BASE_URL = 'https://api.ihealthlabs.com:8443/openapiv2/user/';
    const RESPONSE_LIMIT = 1048576;

    private static function error( $code, $message, $status = 400 ) {
        return new \WP_Error( 'swimlog_ihealth_api_' . $code, $message, array( 'status' => $status ) );
    }

    /**
     * Fetch one JSON resource for the currently signed-in grant owner.
     * Resource names are restricted to implemented Personal API importers (weight.json and
     * account-verified bp.json). This method never follows provider pagination URLs or exposes
     * data through WordPress routes.
     */
    public static function get_resource( $owner, $api_name, $resource, $params = array() ) {
        $context = IHealth_OAuth::personal_api_context( $owner, $api_name );
        if ( is_wp_error( $context ) ) return $context;

        $resources = array( 'OpenApiWeight' => 'weight.json', 'OpenApiBP' => 'bp.json' );
        if ( ! is_string( $resource ) || ! isset( $resources[ $api_name ] ) || $resources[ $api_name ] !== $resource ) {
            return self::error( 'resource', __( 'The iHealth API resource name is invalid.', 'chriss-swim-training-progress-evaluation' ) );
        }
        if ( ! is_array( $params ) || count( $params ) > 20 ) return self::error( 'parameters', __( 'The iHealth API request parameters are invalid.', 'chriss-swim-training-progress-evaluation' ) );
        foreach ( $params as $name => $value ) {
            if ( ! is_string( $name ) || ! preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $name )
                || in_array( strtolower( $name ), array( 'access_token', 'callback', 'client_id', 'client_secret', 'redirect_uri', 'response_type', 'sc', 'sv' ), true )
                || ! is_scalar( $value ) || strlen( (string) $value ) > 256 ) {
                return self::error( 'parameters', __( 'The iHealth API request parameters are invalid.', 'chriss-swim-training-progress-evaluation' ) );
            }
        }

        $url = self::BASE_URL . rawurlencode( $context['ihealth_user_id'] ) . '/' . $resource . '/';
        $query = $params;
        $query['client_id'] = $context['client_id'];
        $query['client_secret'] = $context['client_secret'];
        $query['access_token'] = $context['access_token'];
        $query['sc'] = $context['sc'];
        $query['sv'] = $context['sv'];
        $url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
        $response = wp_remote_get( $url, array(
            'timeout' => 20,
            'redirection' => 0,
            'limit_response_size' => self::RESPONSE_LIMIT,
            'sslverify' => true,
            'headers' => array( 'Accept' => 'application/json' ),
        ) );
        if ( is_wp_error( $response ) ) {
            return self::error( 'provider_unavailable', __( 'iHealth could not complete the request. Try again later.', 'chriss-swim-training-progress-evaluation' ), 502 );
        }
        $http_status = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $http_status ) {
            if ( in_array( $http_status, array( 429, 503 ), true ) ) {
                return self::error( 'rate_limited', __( 'iHealth is temporarily limiting requests. Wait before retrying.', 'chriss-swim-training-progress-evaluation' ), 503 );
            }
            if ( in_array( $http_status, array( 401, 403 ), true ) ) {
                return self::error( 'authorization', __( 'iHealth rejected this request. Review the blood-pressure authorization and API settings.', 'chriss-swim-training-progress-evaluation' ), 502 );
            }
            return self::error( 'provider_unavailable', __( 'iHealth could not complete the request. Try again later.', 'chriss-swim-training-progress-evaluation' ), 502 );
        }

        $body = wp_remote_retrieve_body( $response );
        if ( ! is_string( $body ) || strlen( $body ) > self::RESPONSE_LIMIT ) return self::error( 'response_size', __( 'The iHealth response exceeded the allowed size.', 'chriss-swim-training-progress-evaluation' ), 502 );
        $data = json_decode( $body, true );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) return self::error( 'response', __( 'iHealth returned an invalid JSON response.', 'chriss-swim-training-progress-evaluation' ), 502 );

        // iHealth may return API errors in a JSON body with HTTP 200. Map only known,
        // non-sensitive error categories; never retain or expose the provider's text.
        $provider_code = is_scalar( $data['ErrorCode'] ?? null ) ? trim( (string) $data['ErrorCode'] ) : '';
        $provider_error = is_scalar( $data['Error'] ?? null ) ? strtolower( trim( (string) $data['Error'] ) ) : '';
        $provider_description = is_scalar( $data['ErrorDescription'] ?? null ) ? trim( (string) $data['ErrorDescription'] ) : '';
        $has_provider_error = ( '' !== $provider_error && '0' !== $provider_error )
            || ( '' !== $provider_code && ! in_array( $provider_code, array( '0', '200' ), true ) )
            || '' !== $provider_description;
        if ( $has_provider_error ) {
            if ( '503' === $provider_code || 'limits_hour_error' === $provider_error ) {
                return self::error( 'rate_limited', __( 'iHealth is temporarily limiting requests. Wait before retrying.', 'chriss-swim-training-progress-evaluation' ), 503 );
            }
            if ( in_array( $provider_code, array( '401', '403' ), true ) ) {
                return self::error( 'authorization', __( 'iHealth rejected this request. Review the blood-pressure authorization and API settings.', 'chriss-swim-training-progress-evaluation' ), 502 );
            }
            return self::error( 'provider_rejected', __( 'iHealth rejected the blood-pressure request. Review the app authorization and try again.', 'chriss-swim-training-progress-evaluation' ), 502 );
        }

        return $data;
    }
}
