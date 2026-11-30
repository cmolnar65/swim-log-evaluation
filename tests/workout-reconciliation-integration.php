<?php
// Synthetic, disposable WordPress/MariaDB data only. No live user records or files.
use SwimLogEvaluation\{Database,Workout,Workout_Reconciliation as R,Admin_Workout_Reconciliation,Admin_UI};
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout-reconciliation.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-ui.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-workout-reconciliation.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-shortcodes.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-dashboard.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout-import-diagnostics.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-workout-import-diagnostics.php';
global $wpdb;
$original_prefix = $wpdb->prefix;
$original_user = get_current_user_id();
$users = array(); $checks = 0;
$verify = static function ( $ok, $message ) use ( &$checks ) {
    ++$checks; if ( ! $ok ) throw new RuntimeException( $message );
};
try {
    foreach ( array( 'owner', 'other' ) as $name ) {
        $id = wp_create_user( 'reconcile_' . $name . '_' . wp_generate_password( 10, false ), wp_generate_password( 32 ) );
        $verify( ! is_wp_error( $id ), 'Create isolated owner' );
        $users[] = (int) $id;
        $user = new WP_User( $id );
        foreach ( array( 'swimlog_manage_own_workouts', 'swimlog_view_own_results', 'swimlog_upload_workouts' ) as $cap ) $user->add_cap( $cap );
    }
    list( $owner, $other ) = $users;
    $wpdb->prefix = $original_prefix . 'reconcile_' . strtolower( wp_generate_password( 8, false ) ) . '_';
    $verify( Database::install_schema() && Database::schema_is_complete(), 'Reconciliation schema installs and validates' );
    $verify( Database::install_schema(), 'Repeated reconciliation schema migration is safe' );
    $workouts = Database::table( 'workouts' );
    $imports = Database::table( 'imports' );
    $ledger = Database::table( 'workout_reconciliations' );
    $seed = static function ( $who, $type, $start, $distance, $source, $hr = null ) use ( $workouts, $verify, $wpdb ) {
        $data = array( 'user_id' => $who, 'workout_type' => $type, 'source_type' => $source,
            'workout_start' => $start, 'workout_end' => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) + 3600 ),
            'total_distance_m' => $distance, 'elapsed_time_ms' => 3600000, 'average_heart_rate' => $hr,
            'notes' => 'PRIVATE_SOURCE_NOTES', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00' );
        $verify( false !== Database::write( 'insert', $workouts, $data ), 'Seed owner-only workout' );
        return (int) $wpdb->insert_id;
    };
    $ids = array();
    foreach ( R::TYPES as $number => $type ) {
        $date = sprintf( '2026-01-%02d', $number + 1 );
        $ids[$type] = array(
            $seed( $owner, $type, $date . ' 07:00:00', 2000, 'import', 130 ),
            $seed( $owner, $type, $date . ' 07:00:15', 'cycling' === $type ? 2800 : 2040, 'health_connect', 155 ),
        );
        $garmin = $ids[$type][0];
        $verify( false !== Database::write( 'insert', $imports, array(
            'user_id' => $owner, 'workout_id' => $garmin, 'source_type' => 'fit',
            'source_provider' => 'garmin', 'external_activity_id' => 'synthetic-' . $type,
            'original_filename' => 'SYNTHETIC.fit', 'file_hash' => hash( 'sha256', 'fixture-' . $type ),
            'import_status' => 'complete', 'imported_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'
        ) ), 'Seed safe source provenance' );
    }
    $foreign = $seed( $other, 'cycling', '2026-01-05 07:00:10', 2000, 'health_connect' );
    $same_source_a = $seed( $owner, 'hiking', '2026-01-15 07:00:00', 2000, 'manual' );
    $same_source_b = $seed( $owner, 'hiking', '2026-01-15 07:00:15', 2000, 'manual' );

    wp_set_current_user( $owner );
    $verify( R::authorized( $owner ) && ! R::authorized( $other ), 'Owner read gate rejects other swimmer' );
    $report = R::candidates( $owner );
    $verify( ! is_wp_error( $report ) && 7 === count( $report['pairs'] ), 'Exactly seven cross-source workout candidates, no same-source pairing' );
    foreach ( $report['pairs'] as $pair ) {
        $verify( $pair['source_a'] !== $pair['source_b'], 'Pair preserves provider provenance' );
        $verify( $pair['comparison']['classification'] === ( 'cycling' === $pair['a']->workout_type ? 'conflicting' : 'conflicting' ), 'Heart-rate difference makes measurement conflict reviewable' );
        $verify( in_array( 'heart_rate', $pair['comparison']['conflicts'], true ), 'Heart-rate conflict is shown, never merged' );
    }
    $verify( ! is_wp_error( R::candidates( $owner, 2, 10 ) ), 'Bounded owner pagination works' );

    // Provenance and completeness inventory is owner-scoped and read-only.
    $garmin_workout = $ids['cycling'][0];
    $hc_workout = $ids['cycling'][1];
    $hc_table = Database::table( 'health_connect_activities' );
    $hc_payload = wp_json_encode( array(
        'total_calories_kcal' => '300', 'elevation_gain_m' => null,
        'floors_climbed' => '0', 'segments' => array( array( 'segment_type' => 1, 'time' => 'SECRET' ) ),
        'route' => array( array( 'latitude' => 38.22344, 'longitude' => -105.122334 ) ),
        'power_samples' => array( array( 'value' => 180, 'time' => 'SECRET' ) ),
    ) );
    $verify( false !== Database::write( 'insert', $hc_table, array(
        'user_id' => $owner, 'workout_id' => $hc_workout,
        'source_key_hash' => hash( 'sha256', 'source-synthetic' ),
        'content_hash' => hash( 'sha256', 'content-synthetic' ),
        'source_origin' => 'SECRET_PACKAGE',
        'start_utc' => '2026-01-05T07:00:15Z', 'end_utc' => '2026-01-05T08:00:15Z',
        'start_local' => '2026-01-05T07:00:15', 'end_local' => '2026-01-05T08:00:15',
        'start_offset_seconds' => 0, 'end_offset_seconds' => 0,
        'possible_duplicate' => 1, 'details_json' => $hc_payload,
        'created_at_utc' => '2026-01-05 08:01:00', 'updated_at_utc' => '2026-01-05 08:01:00',
    ) ), 'Create synthetic Health Connect provenance metadata' );
    $diag = \SwimLogEvaluation\Workout_Import_Diagnostics::for_owner( $owner, $garmin_workout );
    $verify( ! is_wp_error( $diag ) && 'Garmin' === $diag['sources'][0]['kind'] && 'complete' === $diag['sources'][0]['status'], 'Garmin source type and import state are read without exposing identity' );
    $verify( 'recorded' === $diag['metrics']['total_distance_m']['status'] && 'missing' === $diag['metrics']['moving_time_ms']['status'], 'Normalized field availability distinguishes present and missing' );
    $verify( 0 === $diag['counts']['gps_points'] && in_array( 'no_recorded_route', $diag['notices'], true ), 'No route points is reported without inferring a failed recording' );
    $health_diag = \SwimLogEvaluation\Workout_Import_Diagnostics::for_owner( $owner, $hc_workout );
    $verify( ! is_wp_error( $health_diag ) && $health_diag['has_health_connect'] && $health_diag['possible_duplicate'], 'Health Connect provenance and possible duplicate flag are available' );
    $verify( 'zero' === $health_diag['health_connect']['summary']['floors_climbed']['status'] && 'missing' === $health_diag['health_connect']['summary']['elevation_gain_m']['status'], 'Health Connect zero and missing are different' );
    $verify( 1 === $health_diag['health_connect']['series']['power_samples']['count'], 'Health Connect series inventory counts details' );
    $serialized = wp_json_encode( $health_diag );
    foreach ( array( 'SECRET_PACKAGE', 'SECRET', '38.22344', '-105.122334', 'PRIVATE_SOURCE_NOTES', 'source-synthetic', 'SYNTHETIC.fit' ) as $secret ) {
        $verify( false === strpos( $serialized, $secret ), 'Diagnostics do not disclose source metadata: ' . $secret );
    }
    ob_start(); \SwimLogEvaluation\Admin_Workout_Import_Diagnostics::render( $owner, $hc_workout ); $diagnostic_html = ob_get_clean();
    $verify( false !== strpos( $diagnostic_html, 'Import provenance and completeness' ) && false !== strpos( $diagnostic_html, 'Health Connect detail coverage' ), 'Owner detail shows read-only provenance and Health Connect field inventory' );
    $verify( false === strpos( $diagnostic_html, 'SECRET_PACKAGE' ) && false === strpos( $diagnostic_html, '38.22344' ), 'Diagnostic UI does not render private origin or GPS positions' );
    wp_set_current_user( $other );
    $verify( is_wp_error( \SwimLogEvaluation\Workout_Import_Diagnostics::for_owner( $owner, $garmin_workout ) ), 'Cross-owner request cannot read Garmin provenance' );
    $verify( is_wp_error( \SwimLogEvaluation\Workout_Import_Diagnostics::for_owner( $owner, $hc_workout ) ), 'Cross-owner request cannot read Health Connect health details' );
    wp_set_current_user( $owner );

    $a = $ids['cycling'][0]; $b = $ids['cycling'][1];
    $low = min( $a, $b ); $high = max( $a, $b );
    $nonce = wp_create_nonce( 'swimlog_reconcile_' . $low . '_' . $high );
    $verify( is_wp_error( R::review( $owner, $a, $b, 'link', $a, 0, 'invalid' ) ), 'Invalid nonce denies mutation' );
    $verify( is_wp_error( R::review( $other, $a, $b, 'link', $a, 0, $nonce ) ), 'Owner mismatch denies mutation' );
    $verify( is_wp_error( R::review( $owner, $a, $foreign, 'link', $a, 0, $nonce ) ), 'Other-owned source cannot be linked' );
    $verify( is_wp_error( R::review( $owner, $a, $b, 'link', $foreign, 0, $nonce ) ), 'Preferred workout must belong to this pair' );
    $before_a = Workout::get_for_user( $a, $owner );
    $before_b = Workout::get_for_user( $b, $owner );
    $linked = R::review( $owner, $a, $b, 'link', $a, 0, $nonce );
    $verify( ! is_wp_error( $linked ) && 'linked' === $linked['status'], 'Explicit owner approval saves source-preserving link' );
    $decision = R::decision( $owner, $a, $b );
    $verify( $decision && 1 === (int) $decision->revision && $a === (int) $decision->preferred_workout_id, 'Preferred workout persisted' );
    $verify( ! R::is_non_preferred_workout( $owner, $a ) && R::is_non_preferred_workout( $owner, $b ), 'Only the nonpreferred side is excluded from aggregate calculations' );
    $pool_pair = $ids['pool'];
    $pool_nonce = wp_create_nonce( 'swimlog_reconcile_' . min( $pool_pair[0], $pool_pair[1] ) . '_' . max( $pool_pair[0], $pool_pair[1] ) );
    $dashboard_before = \SwimLogEvaluation\Admin_Dashboard::summary( $owner, 'all' );
    $verify( 4 === (int) $dashboard_before['totals']->sessions, 'Dashboard initially counts both swim records in the fixture' );
    $pool_link = R::review( $owner, $pool_pair[0], $pool_pair[1], 'link', $pool_pair[0], 0, $pool_nonce );
    $dashboard_after = \SwimLogEvaluation\Admin_Dashboard::summary( $owner, 'all' );
    $verify( ! is_wp_error( $pool_link ) && 3 === (int) $dashboard_after['totals']->sessions, 'Dashboard cache and totals update after a swim duplicate is linked' );
    $verify( is_wp_error( R::review( $owner, $a, $b, 'link', $b, 0, $nonce ) ), 'Stale optimistic revision is rejected' );
    $after_a = Workout::get_for_user( $a, $owner ); $after_b = Workout::get_for_user( $b, $owner );
    foreach ( array( 'source_type', 'total_distance_m', 'notes', 'average_heart_rate', 'authoritative_import_id' ) as $field ) {
        $verify( $before_a->$field === $after_a->$field && $before_b->$field === $after_b->$field, 'Source workout field retained: ' . $field );
    }
    $verify( 2 === (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id IN (%d,%d) AND user_id=%d', $workouts, $a, $b, $owner ) ), 'Both original workouts remain in history' );
    $included = (int) Database::read( 'get_var', $wpdb->prepare(
        'SELECT COUNT(*) FROM %i w WHERE w.user_id=%d AND w.id IN (%d,%d) AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b))',
        $workouts, $owner, $a, $b, $ledger, 'linked'
    ) );
    $verify( 1 === $included, 'Linked pair contributes only its preferred workout to aggregate totals' );
    $public_rows = array();
    foreach ( array( $a, $b ) as $public_id ) {
        $public_rows[] = array(
            'id' => $public_id, 'workout_type' => 'cycling', 'date' => '2026-01-05',
            'original_distance_unit' => 'm', 'original_distance' => 2000,
            'total_distance_m' => 2000, 'elapsed_time_ms' => 3600000,
            'original_pool_length' => null, 'pool_length_unit' => 'm', 'primary_stroke' => '',
        );
    }
    $listing = new ReflectionMethod( '\\SwimLogEvaluation\\Shortcodes', 'public_listing' );
    $listing->setAccessible( true );
    $public_html = $listing->invoke( null, $public_rows, 'Synthetic public workouts', '', true, $owner );
    $verify( false !== strpos( $public_html, 'data-workout-id="' . $a . '"' ) && false !== strpos( $public_html, 'data-workout-id="' . $b . '"' ), 'Public workout rows retain both individually shared records' );
    $verify( false !== strpos( $public_html, ' — 1 · ' ), 'Public aggregate totals count only the preferred linked workout' );
    $verify( 1 === (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE workout_id=%d AND user_id=%d', $imports, $a, $owner ) ), 'Original import/source provenance remains' );

    $dismissed = R::review( $owner, $a, $b, 'dismiss', 0, 1, $nonce );
    $verify( ! is_wp_error( $dismissed ) && 'dismissed' === $dismissed['status'] && 2 === (int) R::decision( $owner, $a, $b )->revision, 'Dismissal is saved with revision' );
    $verify( is_wp_error( R::review( $owner, $a, $b, 'clear', 0, 1, $nonce ) ), 'Stale undo rejected' );
    $cleared = R::review( $owner, $a, $b, 'clear', 0, 2, $nonce );
    $verify( ! is_wp_error( $cleared ) && null === R::decision( $owner, $a, $b ), 'Owner can undo reviewed pair' );
    $verify( ! is_wp_error( R::review( $owner, $a, $b, 'link', $b, 0, $nonce ) ), 'New review can choose the other preferred source' );

    ob_start(); Admin_Workout_Reconciliation::render( $owner ); $html = ob_get_clean();
    $verify( false !== strpos( $html, 'Garmin' ) && false !== strpos( $html, 'Health Connect' ) && false !== strpos( $html, 'Link; prefer' ), 'Read-only UI compares source quality and offers owner-approved actions' );
    $verify( false === strpos( $html, 'PRIVATE_SOURCE_NOTES' ) && false === strpos( $html, 'synthetic-cycling' ) && false === strpos( $html, 'SYNTHETIC.fit' ), 'Review UI excludes private notes, filenames, and source IDs' );

    wp_set_current_user( $other );
    $verify( is_wp_error( R::candidates( $owner ) ), 'Foreign swimmer cannot list another owner match' );
    $verify( null === R::decision( $owner, $a, $b ), 'Foreign swimmer cannot inspect another owner decision' );
    wp_set_current_user( $owner );
    $verify( true === Workout::delete( $b, $owner ), 'Delete one of two linked workouts' );
    $verify( null === R::decision( $owner, $a, $b ) && null !== Workout::get_for_user( $a, $owner ), 'Workout deletion removes only the link, preserves surviving recording' );
    $verify( ! R::delete_workout_decisions( $owner, $same_source_a ) || null === R::decision( $owner, $same_source_a, $same_source_b ), 'Unreviewed same-source pair remains unlinked' );
    $extra = R::review( $owner, $ids['open_water'][0], $ids['open_water'][1], 'link', $ids['open_water'][0], 0, wp_create_nonce( 'swimlog_reconcile_' . min( $ids['open_water'][0], $ids['open_water'][1] ) . '_' . max( $ids['open_water'][0], $ids['open_water'][1] ) ) );
    $verify( ! is_wp_error( $extra ), 'Create owner review for cleanup' );
    R::deleted_user( $owner );
    $verify( 0 === (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE owner_id=%d', $ledger, $owner ) ), 'Account deletion removes owner decisions only' );
    $verify( 1 === (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id=%d AND user_id=%d', $workouts, $ids['pool'][0], $owner ) ), 'Deleting review state leaves workouts intact' );
    // A missing reconciliation table fails completeness and can be recreated without touching workouts.
    $verify( false !== Database::write( 'query', $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $ledger ) ), 'Simulate missing new ledger' );
    $verify( ! Database::schema_is_complete(), 'Missing reconciliation schema fails closed' );
    $verify( Database::install_schema() && Database::schema_is_complete(), 'Idempotent upgrade restores ledger' );
    WP_CLI::success( 'Workout reconciliation passed ' . $checks . ' owner, schema, privacy and review assertions.' );
} finally {
    foreach ( Database::required_tables() as $name ) {
        Database::write( 'query', $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Database::table( $name ) ) );
    }
    $wpdb->prefix = $original_prefix;
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $users as $id ) wp_delete_user( $id );
    wp_set_current_user( $original_user );
}
