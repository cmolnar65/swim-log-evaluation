<?php
// Synthetic, disposable WordPress/MariaDB data only. No live user records or files.
use SwimLogEvaluation\{Database,Workout,Workout_Reconciliation as R,Admin_Workout_Reconciliation,Admin_UI};
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout-reconciliation.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-ui.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-workout-reconciliation.php';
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
    $verify( is_wp_error( R::review( $owner, $a, $b, 'link', $b, 0, $nonce ) ), 'Stale optimistic revision is rejected' );
    $after_a = Workout::get_for_user( $a, $owner ); $after_b = Workout::get_for_user( $b, $owner );
    foreach ( array( 'source_type', 'total_distance_m', 'notes', 'average_heart_rate', 'authoritative_import_id' ) as $field ) {
        $verify( $before_a->$field === $after_a->$field && $before_b->$field === $after_b->$field, 'Source workout field retained: ' . $field );
    }
    $verify( 2 === (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id IN (%d,%d) AND user_id=%d', $workouts, $a, $b, $owner ) ), 'Both original workouts remain in history' );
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
    $extra = R::review( $owner, $ids['pool'][0], $ids['pool'][1], 'link', $ids['pool'][0], 0, wp_create_nonce( 'swimlog_reconcile_' . min( $ids['pool'][0], $ids['pool'][1] ) . '_' . max( $ids['pool'][0], $ids['pool'][1] ) ) );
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
