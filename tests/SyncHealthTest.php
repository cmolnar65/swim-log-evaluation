<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Sync_Health as Health;
require_once dirname( __DIR__ ) . '/includes/class-sync-health.php';

final class SyncHealthTest extends TestCase {
    public function test_classification_separates_disabled_pending_partial_running_and_stale() {
        $now = strtotime( '2026-11-29 02:00:00 UTC' );
        $this->assertSame( 'disabled', Health::classify( false, 'failed', null, null, $now ) );
        $this->assertSame( 'never_run', Health::classify( true, '', null, null, $now ) );
        $this->assertSame( 'running', Health::classify( true, 'running', null, $now - 5, $now ) );
        foreach ( array( 'failed', 'partial', 'retrying', 'schedule_error', 'complete_with_errors', 'job_error' ) as $status )
            $this->assertSame( 'attention', Health::classify( true, $status, $now - 600, $now - 5, $now ), $status );
        $this->assertSame( 'attention', Health::classify( true, 'complete', null, $now - 5, $now ) );
        $this->assertSame( 'healthy', Health::classify( true, 'complete', $now - 300, $now - 10, $now ) );
        $this->assertSame( 'stale', Health::classify( true, 'complete', $now - 27 * 3600, $now - 100, $now ) );
        $this->assertSame( 'healthy', Health::classify( true, 'complete', $now - 27 * 3600, $now - 100, $now, false ), 'Push records are not judged by hourly cron' );
    }

    public function test_timestamp_parsing_recognizes_wp_local_and_utc_and_rejects_invalid_dates() {
        $local = Health::timestamp( '2026-11-28 10:00:00', true );
        $utc = Health::timestamp( '2026-11-28 17:00:00', false );
        $this->assertSame( $utc, $local );
        $this->assertNull( Health::timestamp( '2026-02-31 10:00:00', true ) );
        $this->assertNull( Health::timestamp( 'secret 2026-02-01', false ) );
        $this->assertNull( Health::timestamp( '', false ) );
    }

    public function test_health_connect_status_contains_only_bounded_counts_and_never_stores_batch_secrets() {
        global $swimlog_test_user_meta;
        $old = $swimlog_test_user_meta;
        try {
            $swimlog_test_user_meta = array();
            Health::record_health_connect( 42, array(
                'workouts' => array(
                    array( 'status' => 'added', 'source_key' => 'SECRET_SOURCE_1' ),
                    array( 'status' => 'duplicate', 'source_key' => 'SECRET_SOURCE_2' ),
                    array( 'status' => 'conflict', 'code' => 'PRIVATE_ERROR' ),
                ),
                'measurements' => array(
                    array( 'status' => 'retry', 'token' => 'PRIVATE_TOKEN' ),
                    array( 'status' => 'rejected', 'details' => 'PRIVATE_HEALTH_DATA' ),
                ),
            ) );
            $partial = get_user_meta( 42, Health::HC_STATE, true );
            $this->assertSame( 'partial', $partial['status'] );
            $this->assertSame( 3, $partial['counts']['workouts'] );
            $this->assertSame( 2, $partial['counts']['measurements'] );
            $this->assertSame( 1, $partial['counts']['added'] );
            $this->assertSame( 1, $partial['counts']['skipped'] );
            $this->assertSame( 1, $partial['counts']['retry'] );
            $this->assertSame( 1, $partial['counts']['rejected'] );
            $this->assertSame( 1, $partial['counts']['conflicts'] );
            $this->assertSame( '', $partial['last_success'] );
            $this->assertStringNotContainsString( 'SECRET_', json_encode( $partial ) );
            $this->assertStringNotContainsString( 'PRIVATE_', json_encode( $partial ) );
            Health::record_health_connect( 42, array( 'workouts' => array( array( 'status' => 'added' ) ), 'measurements' => array() ) );
            $complete = get_user_meta( 42, Health::HC_STATE, true );
            $this->assertSame( 'complete', $complete['status'] );
            $this->assertNotEmpty( $complete['last_success'] );
            $this->assertSame( 1, $complete['counts']['added'] );
            Health::record_health_connect( 42, array( 'workouts' => array( array( 'status' => 'retry' ) ) ) );
            $after = get_user_meta( 42, Health::HC_STATE, true );
            $this->assertSame( 'partial', $after['status'] );
            $this->assertSame( $complete['last_success'], $after['last_success'], 'Partial sync never advances last full success' );
        } finally {
            $swimlog_test_user_meta = $old;
        }
    }

    public function test_owner_gate_denies_selected_other_swimmer_even_to_admin() {
        global $swimlog_test_logged_in, $swimlog_test_current_user_id, $swimlog_test_capabilities;
        $old = array( $swimlog_test_logged_in, $swimlog_test_current_user_id, $swimlog_test_capabilities );
        try {
            $swimlog_test_logged_in = true;
            $swimlog_test_current_user_id = 42;
            $swimlog_test_capabilities = array(
                'swimlog_manage_own_workouts' => true,
                'swimlog_view_own_results' => true,
                'swimlog_manage_all_users' => true,
            );
            $this->assertTrue( Health::allowed( 42 ) );
            $this->assertFalse( Health::allowed( 43 ) );
            $this->assertInstanceOf( WP_Error::class, Health::for_owner( 43 ) );
            $swimlog_test_capabilities['swimlog_view_own_results'] = false;
            $this->assertFalse( Health::allowed( 42 ) );
            $swimlog_test_logged_in = false;
            $this->assertFalse( Health::allowed( 42 ) );
        } finally {
            list( $swimlog_test_logged_in, $swimlog_test_current_user_id, $swimlog_test_capabilities ) = $old;
        }
    }

    public function test_admin_page_has_no_swimmer_selector_and_no_new_public_rest_route() {
        $ui = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-sync-health.php' );
        $this->assertStringContainsString( 'Sync_Health::for_owner( $owner )', $ui );
        $this->assertStringNotContainsString( 'selected_user_id', $ui );
        $this->assertStringNotContainsString( 'access_token', $ui );
        $this->assertStringNotContainsString( 'source_origin', $ui );
        $model = file_get_contents( dirname( __DIR__ ) . '/includes/class-sync-health.php' );
        $this->assertStringNotContainsString( 'register_rest_route', $model );
        $this->assertStringContainsString( "'last_completed_scan'", $model );
        $this->assertStringContainsString( "'last_partial_scan'", $model );
        $this->assertStringContainsString( 'Last completed scan', $ui );
        $this->assertStringContainsString( 'Last partial scan', $ui );
    }
}
