<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once dirname( __DIR__ ) . '/includes/class-sync-health.php';

/** Read-only owner-only view; intentionally excludes administrator swimmer context switching. */
final class Admin_Sync_Health {
    private static function time( $timestamp ) {
        return null === $timestamp ? __( 'No recorded event', 'chriss-swim-training-progress-evaluation' )
            : wp_date( 'Y-m-d H:i:s T', $timestamp );
    }
    private static function destination( $name ) {
        if ( 'Garmin activities' === $name || 'Garmin measurements' === $name ) return admin_url( 'admin.php?page=swimlog-garmin' );
        if ( 'iHealth measurements' === $name ) return admin_url( 'admin.php?page=swimlog-ihealth' );
        return admin_url( 'admin.php?page=swimlog-workouts' );
    }
    private static function status_label( $status ) {
        return array(
            'disabled' => __( 'Disabled', 'chriss-swim-training-progress-evaluation' ),
            'attention' => __( 'Needs attention', 'chriss-swim-training-progress-evaluation' ),
            'running' => __( 'In progress', 'chriss-swim-training-progress-evaluation' ),
            'never_run' => __( 'Not yet recorded', 'chriss-swim-training-progress-evaluation' ),
            'stale' => __( 'Last success is old', 'chriss-swim-training-progress-evaluation' ),
            'healthy' => __( 'Last sync succeeded', 'chriss-swim-training-progress-evaluation' ),
        )[$status] ?? __( 'Status unknown', 'chriss-swim-training-progress-evaluation' );
    }
    public static function render() {
        $owner = (int) get_current_user_id();
        if ( ! Sync_Health::allowed( $owner ) ) wp_die( esc_html__( 'Only the account owner can view synchronization health.', 'chriss-swim-training-progress-evaluation' ) );
        $cards = Sync_Health::for_owner( $owner );
        if ( is_wp_error( $cards ) ) wp_die( esc_html( $cards->get_error_message() ) );
        ?>
        <div class="wrap swimlog-admin swimlog-sync-health">
            <h1><?php esc_html_e( 'Synchronization Health', 'chriss-swim-training-progress-evaluation' ); ?></h1>
            <p><?php esc_html_e( 'Private read-only status from the last saved synchronization records. This page does not contact providers or start synchronization. Check your provider settings to manage connections and schedules.', 'chriss-swim-training-progress-evaluation' ); ?></p>
            <p class="description"><?php esc_html_e( 'WordPress cron may be delayed by site traffic or hosting. An older timestamp is not proof of a disconnected provider. Health Connect is app-initiated, not a WordPress cron job.', 'chriss-swim-training-progress-evaluation' ); ?></p>
            <?php foreach ( $cards as $card ) : ?>
                <section class="card" style="max-width:100%;margin:12px 0;padding:16px">
                    <h2><?php echo esc_html( $card['name'] ); ?></h2>
                    <p><strong><?php echo esc_html( self::status_label( $card['status'] ) ); ?></strong>
                        — <?php echo esc_html( $card['details'] ); ?></p>
                    <table class="widefat striped"><tbody>
                        <tr><th scope="row"><?php esc_html_e( 'Latest attempt', 'chriss-swim-training-progress-evaluation' ); ?></th><td><?php echo esc_html( self::time( $card['last_attempt'] ) ); ?></td></tr>
                        <?php if ( array_key_exists( 'last_completed_scan', $card ) ) : ?><tr><th scope="row"><?php esc_html_e( 'Last completed scan', 'chriss-swim-training-progress-evaluation' ); ?></th><td><?php echo esc_html( self::time( $card['last_completed_scan'] ) ); ?></td></tr><?php endif; ?>
                        <?php if ( array_key_exists( 'last_partial_scan', $card ) ) : ?><tr><th scope="row"><?php esc_html_e( 'Last partial scan', 'chriss-swim-training-progress-evaluation' ); ?></th><td><?php echo esc_html( self::time( $card['last_partial_scan'] ) ); ?></td></tr><?php endif; ?>
                        <tr><th scope="row"><?php esc_html_e( 'Last recorded full success', 'chriss-swim-training-progress-evaluation' ); ?></th><td><?php echo esc_html( self::time( $card['last_success'] ) ); ?></td></tr>
                        <tr><th scope="row"><?php esc_html_e( 'Next scheduled event', 'chriss-swim-training-progress-evaluation' ); ?></th><td><?php echo esc_html( self::time( $card['next_scheduled'] ) ); ?></td></tr>
                    </tbody></table>
                    <?php if ( $card['counts'] ) : ?>
                        <p><strong><?php esc_html_e( 'Last recorded outcome counts:', 'chriss-swim-training-progress-evaluation' ); ?></strong>
                        <?php $parts = array(); foreach ( $card['counts'] as $key => $value ) $parts[] = str_replace( '_', ' ', $key ) . ': ' . (int) $value; echo esc_html( implode( ' · ', $parts ) ); ?></p>
                    <?php endif; ?>
                    <p><a href="<?php echo esc_url( self::destination( $card['name'] ) ); ?>"><?php esc_html_e( 'View connection or workout settings', 'chriss-swim-training-progress-evaluation' ); ?></a></p>
                </section>
            <?php endforeach; ?>
            <p class="description"><?php esc_html_e( 'No provider access tokens, file names, account IDs, individual measurements, GPS positions, or raw errors are displayed. A successful Health Connect batch means that WordPress processed the submitted batch; it does not verify that the phone has supplied all historical data.', 'chriss-swim-training-progress-evaluation' ); ?></p>
        </div>
        <?php
    }
}
