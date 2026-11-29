<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-ihealth-oauth.php';

/** Opt-in owner-scoped hourly iHealth measurement imports. */
final class IHealth_Background_Sync {
    const HOOK = 'swimlog_ihealth_background_sync';
    const CONTINUE_HOOK = 'swimlog_ihealth_background_sync_continue';
    const PREF = 'swimlog_ihealth_background_sync_v1';
    const GENERATION = 'swimlog_ihealth_background_sync_generation';
    const STATE = 'swimlog_ihealth_background_sync_state';
    const LAST_SUCCESS = 'swimlog_ihealth_background_last_success_utc';
    const LAST_COMPLETED = 'swimlog_ihealth_background_last_completed_utc';
    const LAST_PARTIAL = 'swimlog_ihealth_background_last_partial_utc';
    const MAX_PAGES_PER_CATEGORY = 2;

    private static function allowed_categories() {
        return array( 'weight', 'blood_pressure' );
    }

    public static function register() {
        add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 1 );
        add_action( self::CONTINUE_HOOK, array( __CLASS__, 'run' ), 10, 1 );
        add_action( 'deleted_user', array( __CLASS__, 'deleted_user' ) );
    }

    /** Return only validated owner settings for the current administrator's screen. */
    public static function settings( $owner ) {
        $saved = get_user_meta( (int) $owner, self::PREF, true );
        if ( ! is_array( $saved ) ) $saved = array();
        $raw_categories = is_array( $saved['categories'] ?? null ) ? $saved['categories'] : array();
        $raw_categories = array_filter( $raw_categories, static function ( $category ) { return is_string( $category ); } );
        $categories = array_values( array_intersect( self::allowed_categories(), $raw_categories ) );
        return array( 'enabled' => ! empty( $saved['enabled'] ), 'categories' => $categories );
    }

    /** Persist an explicitly selected, nonce-authorized configuration. */
    public static function configure( $enabled, $categories ) {
        $owner = (int) get_current_user_id();
        if ( ! $owner || ! current_user_can( 'manage_options' ) || ! current_user_can( 'swimlog_manage_own_workouts' ) ) return false;
        if ( ! is_bool( $enabled ) || ! is_array( $categories ) || count( $categories ) > count( self::allowed_categories() ) ) return false;
        foreach ( $categories as $category ) {
            if ( ! is_string( $category ) || ! in_array( $category, self::allowed_categories(), true ) ) return false;
        }
        $categories = array_values( array_intersect( self::allowed_categories(), array_unique( $categories ) ) );
        if ( $enabled && ! $categories ) return false;
        if ( $enabled && ! self::categories_authorized( $owner, $categories ) ) return false;

        update_user_meta( $owner, self::GENERATION, wp_generate_uuid4() );
        delete_user_meta( $owner, self::LAST_SUCCESS );
        self::clear_events( $owner );
        $configuration = array( 'enabled' => $enabled, 'categories' => $categories );
        update_user_meta( $owner, self::PREF, $configuration );
        $state = get_user_meta( $owner, self::STATE, true );
        if ( ! is_array( $state ) ) $state = array();
        $state['status'] = $enabled ? 'scheduled' : 'disabled';
        $state['categories'] = $categories;
        $state['updated_utc'] = gmdate( 'Y-m-d H:i:s' );
        unset( $state['cursor'], $state['window'] );
        update_user_meta( $owner, self::STATE, $state );

        if ( ! $enabled ) return true;
        $scheduled = wp_schedule_event( time() + 300, 'hourly', self::HOOK, array( $owner ), true );
        if ( is_wp_error( $scheduled ) || ! $scheduled ) {
            $configuration['enabled'] = false;
            update_user_meta( $owner, self::PREF, $configuration );
            $state['status'] = 'schedule_error';
            update_user_meta( $owner, self::STATE, $state );
            return false;
        }
        return true;
    }

    private static function categories_authorized( $owner, $categories ) {
        $connection = IHealth_OAuth::connection( (int) $owner );
        $app = IHealth_OAuth::application_view();
        if ( ! is_array( $connection ) || empty( $connection['connected'] ) || empty( $app['configured'] ) ) return false;
        foreach ( $categories as $category ) {
            $api_name = 'weight' === $category ? 'OpenApiWeight' : 'OpenApiBP';
            $has_code = 'weight' === $category ? ! empty( $app['has_sc'] ) && ! empty( $app['has_weight_sv'] ) : ! empty( $app['has_sc'] ) && ! empty( $app['has_blood_pressure_sv'] );
            if ( ! $has_code || ! in_array( $api_name, $connection['api_names'], true ) || ! in_array( $api_name, $app['api_names'], true ) ) return false;
        }
        return true;
    }

    public static function clear_events( $owner ) {
        wp_clear_scheduled_hook( self::HOOK, array( (int) $owner ) );
        wp_clear_scheduled_hook( self::CONTINUE_HOOK, array( (int) $owner ) );
    }

    public static function deleted_user( $owner ) {
        self::clear_events( $owner );
        delete_user_meta( (int) $owner, self::PREF );
        delete_user_meta( (int) $owner, self::GENERATION );
        delete_user_meta( (int) $owner, self::STATE );
        delete_user_meta( (int) $owner, self::LAST_SUCCESS );
    }

    public static function deactivate() {
        wp_unschedule_hook( self::HOOK );
        wp_unschedule_hook( self::CONTINUE_HOOK );
    }

    private static function later( $owner ) {
        $args = array( (int) $owner );
        if ( ! wp_next_scheduled( self::CONTINUE_HOOK, $args ) ) {
            return wp_schedule_single_event( time() + 120, self::CONTINUE_HOOK, $args, true );
        }
        return true;
    }

    private static function fresh_state( $categories, $generation ) {
        $today = wp_date( 'Y-m-d', null, wp_timezone() );
        $end = new \DateTimeImmutable( $today, wp_timezone() );
        $start = $end->modify( '-6 days' )->format( 'Y-m-d' );
        $cursor = array();
        $results = array();
        foreach ( $categories as $category ) {
            $cursor[ $category ] = 1;
            $results[ $category ] = self::empty_result();
        }
        return array(
            'status' => 'running',
            'generation' => $generation,
            'categories' => $categories,
            'window' => array( 'start' => $start, 'end' => $today ),
            'cursor' => $cursor,
            'results' => $results,
            'started_utc' => gmdate( 'Y-m-d H:i:s' ),
            'attempt_utc' => gmdate( 'Y-m-d H:i:s' ),
        );
    }

    private static function empty_result() {
        return array(
            'status' => 'pending',
            'pages' => 0,
            'added' => 0,
            'updated' => 0,
            'skipped' => 0,
            'duplicates' => 0,
            'possible_duplicates' => 0,
            'conflicts' => 0,
            'invalid' => 0,
            'error' => '',
        );
    }

    private static function safe_error( $error ) {
        $code = is_wp_error( $error ) ? strtolower( (string) $error->get_error_code() ) : '';
        if ( false !== strpos( $code, 'rate_limited' ) ) return 'rate_limited';
        if ( false !== strpos( $code, 'reauthorize' ) || false !== strpos( $code, 'authorization' ) || false !== strpos( $code, 'scope' ) ) return 'authorization';
        if ( false !== strpos( $code, 'storage' ) ) return 'storage';
        return 'import_failed';
    }

    private static function import_page( $owner, $category, $start, $end, $page ) {
        if ( 'weight' === $category ) {
            require_once SWIMLOG_EVALUATION_DIR . 'includes/class-ihealth-weight-import.php';
            return IHealth_Weight_Import::import_page( $owner, $start, $end, $page );
        }
        require_once SWIMLOG_EVALUATION_DIR . 'includes/class-ihealth-blood-pressure-import.php';
        return IHealth_Blood_Pressure_Import::import_page( $owner, $start, $end, $page );
    }

    private static function add_counts( &$result, $page ) {
        foreach ( array( 'added', 'updated', 'skipped', 'duplicates', 'possible_duplicates', 'conflicts', 'invalid' ) as $key ) {
            $result[ $key ] += max( 0, (int) ( $page[ $key ] ?? 0 ) );
        }
        ++$result['pages'];
    }

    /**
     * Persist the final timestamps independently so a later full success does not
     * erase when the most recent completed scan had category failures.
     */
    private static function record_finished_scan( $owner, $state ) {
        $status = (string) ( $state['status'] ?? '' );
        $finished = (string) ( $state['finished_utc'] ?? '' );
        if ( ! in_array( $status, array( 'complete', 'complete_with_errors' ), true ) || '' === $finished ) return;
        update_user_meta( $owner, self::LAST_COMPLETED, $finished );
        if ( 'complete_with_errors' === $status ) {
            update_user_meta( $owner, self::LAST_PARTIAL, $finished );
        } else {
            update_user_meta( $owner, self::LAST_SUCCESS, $finished );
        }
    }

    /** Run only from WordPress cron; failures are isolated by selected data category. */
    public static function run( $owner ) {
        if ( ! wp_doing_cron() || ! is_int( $owner ) || $owner < 1 ) return;
        require_once SWIMLOG_EVALUATION_DIR . 'includes/class-database.php';
        $configuration = self::settings( $owner );
        $generation = get_user_meta( $owner, self::GENERATION, true );
        if ( empty( $configuration['enabled'] ) || ! $configuration['categories'] ) {
            self::clear_events( $owner );
            return;
        }
        if ( ! user_can( $owner, 'manage_options' ) || ! user_can( $owner, 'swimlog_manage_own_workouts' ) ) {
            self::deleted_user( $owner );
            return;
        }

        global $wpdb;
        $lock = 'swimlog_ihealth_sync_' . md5( $wpdb->prefix . ':' . $owner );
        $acquired = (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
        if ( 1 !== $acquired ) return;
        $previous = (int) get_current_user_id();
        try {
            wp_set_current_user( $owner );
            $state = get_user_meta( $owner, self::STATE, true );
            $today = wp_date( 'Y-m-d', null, wp_timezone() );
            $expected_start = ( new \DateTimeImmutable( $today, wp_timezone() ) )->modify( '-6 days' )->format( 'Y-m-d' );
            if ( ! is_array( $state ) || 'running' !== ( $state['status'] ?? '' )
                || ! is_array( $state['window'] ?? null ) || $state['window']['start'] !== $expected_start || $state['window']['end'] !== $today
                || ( $state['categories'] ?? array() ) !== $configuration['categories'] || ! hash_equals( (string) $generation, (string) ( $state['generation'] ?? '' ) ) ) {
                $state = self::fresh_state( $configuration['categories'], (string) $generation );
            }
            $state['attempt_utc'] = gmdate( 'Y-m-d H:i:s' );
            $has_more = false;
            foreach ( $configuration['categories'] as $category ) {
                if ( ! isset( $state['results'][ $category ] ) ) $state['results'][ $category ] = self::empty_result();
                if ( 'complete' === $state['results'][ $category ]['status'] || 'failed' === $state['results'][ $category ]['status'] ) continue;
                $page_number = max( 1, (int) ( $state['cursor'][ $category ] ?? 1 ) );
                $page_runs = 0;
                do {
                    try {
                        $page_result = self::import_page( $owner, $category, $state['window']['start'], $state['window']['end'], $page_number );
                    } catch ( \Throwable $exception ) {
                        $page_result = new \WP_Error( 'swimlog_ihealth_sync_exception', 'sync exception' );
                    }
                    if ( is_wp_error( $page_result ) || ! is_array( $page_result ) ) {
                        $state['results'][ $category ]['status'] = 'failed';
                        $state['results'][ $category ]['error'] = self::safe_error( $page_result );
                        $state['cursor'][ $category ] = 0;
                        break;
                    }
                    self::add_counts( $state['results'][ $category ], $page_result );
                    ++$page_runs;
                    if ( empty( $page_result['has_more'] ) ) {
                        $state['results'][ $category ]['status'] = 'complete';
                        $state['cursor'][ $category ] = 0;
                        break;
                    }
                    if ( $page_number >= 20 ) {
                        $state['results'][ $category ]['status'] = 'failed';
                        $state['results'][ $category ]['error'] = 'page_limit';
                        $state['cursor'][ $category ] = 0;
                        break;
                    }
                    ++$page_number;
                    $state['cursor'][ $category ] = $page_number;
                } while ( $page_runs < self::MAX_PAGES_PER_CATEGORY );
                if ( (int) ( $state['cursor'][ $category ] ?? 0 ) > 0 && 'complete' !== $state['results'][ $category ]['status'] && 'failed' !== $state['results'][ $category ]['status'] ) {
                    $state['results'][ $category ]['status'] = 'running';
                }
                if ( 'running' === $state['results'][ $category ]['status'] ) $has_more = true;
            }

            $has_failures = false;
            foreach ( $state['results'] as $result ) {
                if ( 'failed' === ( $result['status'] ?? '' ) ) $has_failures = true;
                if ( 'pending' === ( $result['status'] ?? '' ) || 'running' === ( $result['status'] ?? '' ) ) $has_more = true;
            }
            if ( $has_more ) {
                $state['status'] = 'running';
            } else {
                $state['status'] = $has_failures ? 'complete_with_errors' : 'complete';
                $state['finished_utc'] = gmdate( 'Y-m-d H:i:s' );
                wp_clear_scheduled_hook( self::CONTINUE_HOOK, array( $owner ) );
            }
            // If settings changed during provider requests, discard this stale job state.
            if ( hash_equals( (string) $generation, (string) get_user_meta( $owner, self::GENERATION, true ) ) ) {
                update_user_meta( $owner, self::STATE, $state );
                if ( ! $has_more ) self::record_finished_scan( $owner, $state );
                if ( $has_more ) self::later( $owner );
            }
        } catch ( \Throwable $exception ) {
            // Never put provider data or exception text in user metadata or logs.
            if ( hash_equals( (string) $generation, (string) get_user_meta( $owner, self::GENERATION, true ) ) ) {
                update_user_meta( $owner, self::STATE, array(
                    'status' => 'job_error',
                    'categories' => $configuration['categories'],
                    'attempt_utc' => gmdate( 'Y-m-d H:i:s' ),
                    'error' => 'job_error',
                ) );
            }
        } finally {
            wp_set_current_user( $previous );
            Database::read( 'get_var', $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }
}
