<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\IHealth_Background_Sync as Sync;

require_once dirname( __DIR__ ) . '/includes/class-ihealth-background-sync.php';

final class IHealthBackgroundSyncTest extends TestCase {
    public function test_sync_is_opt_in_and_has_only_private_measurement_categories() {
        $this->assertSame( array( 'weight', 'blood_pressure' ), $this->invoke_private( 'allowed_categories' ) );
        $this->assertSame( array( 'status' => 'pending', 'pages' => 0, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'duplicates' => 0, 'possible_duplicates' => 0, 'conflicts' => 0, 'invalid' => 0, 'error' => '' ), $this->invoke_private( 'empty_result' ) );
        $this->assertSame( array( 'enabled' => false, 'categories' => array() ), Sync::settings( 42 ) );
    }

    public function test_worker_stores_only_safe_error_classes() {
        $safe_error = new ReflectionMethod( Sync::class, 'safe_error' );
        $safe_error->setAccessible( true );
        $this->assertSame( 'rate_limited', $safe_error->invoke( null, new WP_Error( 'swimlog_ihealth_api_rate_limited', 'private provider response' ) ) );
        $this->assertSame( 'authorization', $safe_error->invoke( null, new WP_Error( 'swimlog_ihealth_reauthorize', 'private token detail' ) ) );
        $this->assertSame( 'storage', $safe_error->invoke( null, new WP_Error( 'swimlog_health_storage', 'private measurement detail' ) ) );
        $this->assertSame( 'import_failed', $safe_error->invoke( null, new WP_Error( 'unknown', 'private payload detail' ) ) );
    }

    public function test_finished_sync_persists_completed_partial_and_success_times_separately() {
        global $swimlog_test_user_meta;
        $previous = $swimlog_test_user_meta;
        try {
            $swimlog_test_user_meta = array( 42 => array( Sync::LAST_SUCCESS => '2026-01-01 12:00:00' ) );
            $record = new ReflectionMethod( Sync::class, 'record_finished_scan' );
            $record->setAccessible( true );
            $partial_at = '2026-02-01 12:00:00';
            $record->invoke( null, 42, array( 'status' => 'complete_with_errors', 'finished_utc' => $partial_at ) );
            $this->assertSame( $partial_at, get_user_meta( 42, Sync::LAST_COMPLETED, true ) );
            $this->assertSame( $partial_at, get_user_meta( 42, Sync::LAST_PARTIAL, true ) );
            $this->assertSame( '2026-01-01 12:00:00', get_user_meta( 42, Sync::LAST_SUCCESS, true ) );

            $complete_at = '2026-02-02 12:00:00';
            $record->invoke( null, 42, array( 'status' => 'complete', 'finished_utc' => $complete_at ) );
            $this->assertSame( $complete_at, get_user_meta( 42, Sync::LAST_COMPLETED, true ) );
            $this->assertSame( $partial_at, get_user_meta( 42, Sync::LAST_PARTIAL, true ) );
            $this->assertSame( $complete_at, get_user_meta( 42, Sync::LAST_SUCCESS, true ) );
        } finally {
            $swimlog_test_user_meta = $previous;
        }
    }

    public function test_sync_admin_and_dashboard_expose_scan_timestamps() {
        $admin = file_get_contents( dirname( __DIR__ ) . '/admin/class-admin-ihealth.php' );
        $dashboard = file_get_contents( dirname( __DIR__ ) . '/includes/class-sync-health.php' );
        $this->assertStringContainsString( 'Last completed scan:', $admin );
        $this->assertStringContainsString( 'Last partial scan:', $admin );
        $this->assertStringContainsString( 'Last fully successful scan:', $admin );
        $this->assertStringContainsString( 'LAST_COMPLETED', $dashboard );
        $this->assertStringContainsString( 'LAST_PARTIAL', $dashboard );
    }

    private function invoke_private( $name ) {
        $method = new ReflectionMethod( Sync::class, $name );
        $method->setAccessible( true );
        return $method->invoke( null );
    }
}
