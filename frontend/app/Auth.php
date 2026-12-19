<?php
namespace SwimLogEvaluation\Frontend;

defined('ABSPATH') || exit;

/** Private views require a valid WordPress browser session and the swimmer capability. */
final class Auth {
    public static function cookieUser($cookie = '') {
        $parsed = wp_parse_auth_cookie($cookie, 'logged_in');
        if (!$parsed || (int) $parsed['expiration'] <= time()) return 0;
        return (int) wp_validate_auth_cookie($cookie, 'logged_in');
    }

    public static function requireCapability($owner) {
        return $owner > 0 && (int) $owner === (int) get_current_user_id()
            && current_user_can('swimlog_view_own_results');
    }

    public static function headers() {
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
    }
}
