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

    private function invoke_private( $name ) {
        $method = new ReflectionMethod( Sync::class, $name );
        $method->setAccessible( true );
        return $method->invoke( null );
    }
}
