<?php
namespace SwimLogEvaluation\Frontend;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** URLs for the embedded Swim Log interface. */
final class Url {
    public static function path() {
        return (string) wp_parse_url( home_url( '/swimlog/' ), PHP_URL_PATH );
    }

    public static function origin() {
        $parts = wp_parse_url( home_url( '/' ) );
        return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
    }

    public static function structuredAsset( $kind ) {
        if ( ! in_array( $kind, array( 'js', 'css' ), true ) ) return '';
        return SWIMLOG_EVALUATION_URL . 'assets/' . $kind . '/structured-workout-editor.' . $kind;
    }

    public static function asset( $name ) {
        if ( ! is_string( $name ) || ! preg_match( '~^(?:brand/)?[a-z0-9-]+\.(?:css|js|png)$~D', $name ) ) {
            return '';
        }
        return SWIMLOG_EVALUATION_URL . 'frontend/public/assets/' . $name;
    }
}

/** Enqueue only the assets used by the embedded application views. */
final class Assets {
    private static $styles = array();
    private static $scripts = array();

    public static function style( $name ) {
        if ( ! in_array( $name, array( 'app', 'structured' ), true ) ) return;
        $handle = 'swimlog-frontend-' . $name;
        $url = $name === 'app' ? Url::asset( 'app.css' ) : Url::structuredAsset( 'css' );
        wp_enqueue_style( $handle, $url, array(), SWIMLOG_EVALUATION_VERSION );
        self::$styles[ $handle ] = $handle;
    }

    public static function script( $name ) {
        $allowed = array( 'calendar-day.js', 'calendar-drag.js', 'chart-tooltips.js', 'manual-entry.js', 'navigation.js', 'pb-comparison.js', 'public-workout.js', 'sharing.js', 'swim-comparison.js', 'workout-details.js', 'structured' );
        if ( ! in_array( $name, $allowed, true ) ) return;
        $handle = 'swimlog-frontend-' . str_replace( '.js', '', $name );
        $url = $name === 'structured' ? Url::structuredAsset( 'js' ) : Url::asset( $name );
        wp_enqueue_script( $handle, $url, array(), SWIMLOG_EVALUATION_VERSION, true );
        wp_script_add_data( $handle, 'strategy', 'defer' );
        self::$scripts[ $handle ] = $handle;
    }

    public static function printStyles() {
        if ( self::$styles ) wp_print_styles( array_values( self::$styles ) );
    }

    public static function printScripts() {
        if ( self::$scripts ) wp_print_scripts( array_values( self::$scripts ) );
    }
}

/**
 * Request values are unslashed once at the boundary. Each action validates
 * its own fields, owner, capability, and nonce before changing any data.
 */
final class Request {
    public static function query() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only navigation values are validated by the selected screen or action.
        return wp_unslash( $_GET );
    }

    public static function form() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each write handler validates its nonce and fields before use.
        return wp_unslash( $_POST );
    }

    public static function serverValue( $key ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server values are checked against the expected format by each accessor.
        $value = isset( $_SERVER[ $key ] ) ? wp_unslash( $_SERVER[ $key ] ) : '';
        return is_string( $value ) ? $value : '';
    }

    public static function origin() {
        $expected = Url::origin();
        return hash_equals( $expected, self::serverValue( 'HTTP_ORIGIN' ) ) ? $expected : '';
    }

    public static function nonceHeader() {
        $value = self::serverValue( 'HTTP_X_SWIMLOG_NONCE' );
        return preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $value ) ? $value : '';
    }

    public static function method() {
        $method = self::serverValue( 'REQUEST_METHOD' );
        return in_array( $method, array( 'GET', 'HEAD', 'POST' ), true ) ? $method : '';
    }

    public static function contentLength() {
        $length = self::serverValue( 'CONTENT_LENGTH' );
        return ctype_digit( $length ) ? (int) $length : 0;
    }

    public static function files() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Upload handlers validate the owner and action nonce and check each uploaded file.
        return $_FILES;
    }

    public static function setScreen( $screen ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Internal, fixed screen selection.
        $_GET['screen'] = $screen;
    }
}

/** Registers the private application and its explicitly shared workout pages. */
final class Router {
    const RULE = '^swimlog(?:/.*)?$';
    const RULE_VERSION = '1';
    const OPTION = 'swimlog_frontend_rewrite_version';

    public static function register() {
        add_action( 'init', array( __CLASS__, 'rewrite' ) );
        add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush' ) );
        add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
        add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), -100 );
    }

    public static function rewrite() {
        add_rewrite_rule( self::RULE, 'index.php?swimlog_frontend=1', 'top' );
    }

    public static function query_vars( $vars ) {
        $vars[] = 'swimlog_frontend';
        return $vars;
    }

    public static function activate() {
        self::rewrite();
        flush_rewrite_rules( false );
        update_option( self::OPTION, self::RULE_VERSION, false );
    }

    public static function deactivate() {
        global $wp_rewrite;
        if ( isset( $wp_rewrite->extra_rules_top[ self::RULE ] ) ) {
            unset( $wp_rewrite->extra_rules_top[ self::RULE ] );
        }
        delete_option( self::OPTION );
        flush_rewrite_rules( false );
    }

    public static function maybe_flush() {
        if ( self::RULE_VERSION !== (string) get_option( self::OPTION, '' ) ) {
            flush_rewrite_rules( false );
            update_option( self::OPTION, self::RULE_VERSION, false );
        }
    }

    /** The query-based screens remain supported alongside these readable URLs. */
    public static function screens() {
        return array(
            'calendar' => 'calendar', 'workouts' => 'log', 'goals' => 'goals',
            'plans' => 'calendar', 'events' => 'events', 'prescriptions' => 'structures',
            'personal-bests' => 'bests', 'compare-bests' => 'compare_bests',
            'training-volume' => 'volume', 'training-trends' => 'trends',
            'pool-analytics' => 'pool', 'swim-evaluation' => 'readiness',
            'compare' => 'compare', 'pace' => 'pace', 'repeats' => 'repeats',
            'efficiency' => 'efficiency', 'plan-evaluation' => 'plan_evaluation',
            'training-balance' => 'balance', 'settings' => 'swimmer',
            'locations' => 'locations', 'integrations' => 'integrations',
            'sync-health' => 'sync_health', 'duplicates' => 'duplicates',
            'manual' => 'manual', 'import' => 'import', 'training-pdf' => 'training_pdf',
            'garmin-setup' => 'garmin_setup', 'garmin-activities' => 'garmin_activities',
            'garmin-measurements' => 'garmin_measurements', 'garmin-history' => 'garmin_history',
        );
    }

    /** Return null outside the prefix, false for an unknown route, or a screen name. */
    public static function resolve( $path, $base ) {
        $base = rtrim( $base, '/' );
        if ( $path === $base || $path === $base . '/' ) return '';
        if ( 0 !== strpos( $path, $base . '/' ) ) return null;
        $slug = substr( $path, strlen( $base ) + 1 );
        if ( substr( $slug, -1 ) === '/' ) $slug = substr( $slug, 0, -1 );
        $screens = self::screens();
        return isset( $screens[ $slug ] ) ? $screens[ $slug ] : false;
    }

    public static function dispatch() {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $path = wp_parse_url( $uri, PHP_URL_PATH );
        if ( ! is_string( $path ) ) return;
        $screen = self::resolve( $path, Url::path() );
        if ( null === $screen ) return;
        if ( false === $screen ) {
            status_header( 404 );
            nocache_headers();
            exit( 'Swim Log page not found.' );
        }
        // WordPress must recognize HTTPS behind the site's reverse proxy.
        $host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        if ( ! is_ssl() && ! in_array( $host, array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true ) ) {
            status_header( 403 );
            nocache_headers();
            exit( 'HTTPS is required for Swim Log.' );
        }
        if ( $screen !== '' ) {
            if ( isset( Request::query()['screen'] ) && Request::query()['screen'] !== $screen ) {
                status_header( 400 );
                exit( 'Conflicting Swim Log screens.' );
            }
            Request::setScreen( $screen );
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WordPress cache-control constant.
            define( 'DONOTCACHEPAGE', true );
        }
        status_header( 200 );
        require SWIMLOG_EVALUATION_DIR . 'frontend/public/index.php';
        exit;
    }
}
