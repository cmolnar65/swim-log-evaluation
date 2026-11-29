<?php
namespace SwimLogEvaluation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once dirname( __DIR__ ) . '/includes/class-workout-reconciliation.php';

/** Explicit owner-only review screen; no automatic merge/delete/suppression. */
final class Admin_Workout_Reconciliation {
    private static function value( $workout, $field ) {
        return $workout->$field ?? null;
    }

    private static function metrics( $workout, $quality ) {
        $distance = self::value( $workout, 'total_distance_m' );
        $elapsed = self::value( $workout, 'elapsed_time_ms' );
        $items = array(
            __( 'Distance', 'chriss-swim-training-progress-evaluation' ) => null === $distance ? '—' : number_format_i18n( (float) $distance, 1 ) . ' m',
            __( 'Elapsed', 'chriss-swim-training-progress-evaluation' ) => null === $elapsed ? '—' : Workout::format_duration( $elapsed ),
            __( 'Average HR', 'chriss-swim-training-progress-evaluation' ) => null === self::value( $workout, 'average_heart_rate' ) ? '—' : (string) self::value( $workout, 'average_heart_rate' ),
            __( 'Laps', 'chriss-swim-training-progress-evaluation' ) => (string) (int) ( $quality['laps'] ?? 0 ),
            __( 'Lengths', 'chriss-swim-training-progress-evaluation' ) => (string) (int) ( $quality['lengths'] ?? 0 ),
            __( 'GPS points', 'chriss-swim-training-progress-evaluation' ) => (string) (int) ( $quality['gps_points'] ?? 0 ),
            __( 'Heart-rate samples', 'chriss-swim-training-progress-evaluation' ) => (string) (int) ( $quality['heart_rate_samples'] ?? 0 ),
        );
        $parts = array();
        foreach ( $items as $label => $value ) $parts[] = esc_html( $label . ': ' . $value );
        return implode( ' · ', $parts );
    }

    private static function source_card( $owner, $workout, $source, $quality ) {
        $url = Admin_UI::url( array( 'page' => 'swimlog-workouts', 'workout_id' => (int) $workout->id ), $owner );
        ?>
        <div class="swimlog-reconcile-source">
            <p><strong><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( '#' . (int) $workout->id ); ?></a>
            — <?php echo esc_html( $source ); ?></strong> ·
            <?php echo esc_html( (string) $workout->workout_start ); ?></p>
            <p><?php echo self::metrics( $workout, $quality ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each label/value escaped in metrics(). ?></p>
        </div>
        <?php
    }

    public static function render( $owner, $error = '' ) {
        if ( ! Workout_Reconciliation::authorized( $owner ) ) {
            wp_die( esc_html__( 'Only the workout owner can review duplicates.', 'chriss-swim-training-progress-evaluation' ) );
        }
        Land_Activity::no_cache();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination selector.
        $page = max( 1, absint( wp_unslash( $_GET['review_page'] ?? 1 ) ) );
        $result = Workout_Reconciliation::candidates( $owner, $page, 20 );
        ?>
        <div class="wrap swimlog-admin">
        <h1><?php esc_html_e( 'Cross-source workout review', 'chriss-swim-training-progress-evaluation' ); ?></h1>
        <?php Admin_UI::workspace_tabs( 'workouts', 'swimlog-workouts' ); ?>
        <p><a href="<?php echo esc_url( Admin_UI::url( array( 'page' => 'swimlog-workouts' ), $owner ) ); ?>"><?php esc_html_e( 'Back to Workouts', 'chriss-swim-training-progress-evaluation' ); ?></a></p>
        <p><?php esc_html_e( 'Possible recordings of the same activity are matched by sport, overlapping time and distance. Missing or conflicting values are flagged, never guessed. Comparing is read-only; no source, detail, or route is changed until you explicitly save a review.', 'chriss-swim-training-progress-evaluation' ); ?></p>
        <p><strong><?php esc_html_e( 'A linked pair keeps both workouts in history and analytics.', 'chriss-swim-training-progress-evaluation' ); ?></strong>
        <?php esc_html_e( 'Choosing a preferred record documents your decision; it does not delete, merge, overwrite, hide, or change public-sharing permissions. This protects source provenance and historical training statistics.', 'chriss-swim-training-progress-evaluation' ); ?></p>
        <?php if ( $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
        <?php if ( is_wp_error( $result ) ) : ?><div class="notice notice-error"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
        <?php elseif ( empty( $result['pairs'] ) ) : ?>
        <p><?php esc_html_e( 'No cross-source candidates were found on this page of workouts.', 'chriss-swim-training-progress-evaluation' ); ?></p>
        <?php else : foreach ( $result['pairs'] as $item ) :
            $a = $item['a']; $b = $item['b']; $low = min( (int) $a->id, (int) $b->id );
            $high = max( (int) $a->id, (int) $b->id ); $decision = $item['decision'];
            $revision = $decision ? (int) $decision->revision : 0;
            $classification = $item['comparison'];
            ?>
            <section class="card" style="max-width:100%;margin:12px 0;padding:12px">
            <h2><?php echo esc_html( ucfirst( str_replace( '_', ' ', $a->workout_type ) ) . ' · ' . ucfirst( $classification['classification'] ) ); ?></h2>
            <p><?php echo esc_html( sprintf( /* translators: 1: seconds between starts 2: percentage overlap */ __( 'Start difference: %1$d seconds; overlap: %2$s', 'chriss-swim-training-progress-evaluation' ), $classification['start_delta_seconds'], null === $classification['overlap_fraction'] ? __( 'unknown', 'chriss-swim-training-progress-evaluation' ) : round( $classification['overlap_fraction'] * 100 ) . '%' ) ); ?></p>
            <?php if ( $classification['missing_distance'] ) : ?><p><?php esc_html_e( 'Missing distance: a match cannot be confirmed from distance alone.', 'chriss-swim-training-progress-evaluation' ); ?></p><?php endif; ?>
            <?php if ( $classification['conflicts'] ) : ?><p><strong><?php esc_html_e( 'Conflicting metrics:', 'chriss-swim-training-progress-evaluation' ); ?></strong> <?php echo esc_html( implode( ', ', $classification['conflicts'] ) ); ?></p><?php endif; ?>
            <?php self::source_card( $owner, $a, $item['source_a'], $item['quality_a'] ); ?>
            <?php self::source_card( $owner, $b, $item['source_b'], $item['quality_b'] ); ?>
            <?php if ( $decision ) : ?>
            <p><strong><?php esc_html_e( 'Reviewed:', 'chriss-swim-training-progress-evaluation' ); ?></strong>
            <?php echo esc_html( 'linked' === $decision->status ? sprintf( /* translators: %d: preferred workout ID */ __( 'Linked; preferred workout #%d', 'chriss-swim-training-progress-evaluation' ), (int) $decision->preferred_workout_id ) : __( 'Not duplicates / dismissed', 'chriss-swim-training-progress-evaluation' ) ); ?></p>
            <?php endif; ?>
            <form method="post">
            <?php wp_nonce_field( 'swimlog_reconcile_' . $low . '_' . $high ); ?>
            <input type="hidden" name="swimlog_workout_action" value="duplicate_review">
            <input type="hidden" name="reconcile_a" value="<?php echo esc_attr( $low ); ?>">
            <input type="hidden" name="reconcile_b" value="<?php echo esc_attr( $high ); ?>">
            <input type="hidden" name="reconcile_revision" value="<?php echo esc_attr( $revision ); ?>">
            <button class="button button-secondary" type="submit" name="reconcile_choice" value="link_a_<?php echo esc_attr( (int) $a->id ); ?>"><?php echo esc_html( sprintf( /* translators: %d: workout ID */ __( 'Link; prefer #%d', 'chriss-swim-training-progress-evaluation' ), (int) $a->id ) ); ?></button>
            <button class="button button-secondary" type="submit" name="reconcile_choice" value="link_b_<?php echo esc_attr( (int) $b->id ); ?>"><?php echo esc_html( sprintf( /* translators: %d: workout ID */ __( 'Link; prefer #%d', 'chriss-swim-training-progress-evaluation' ), (int) $b->id ) ); ?></button>
            <button class="button" type="submit" name="reconcile_choice" value="dismiss"><?php esc_html_e( 'Not duplicates', 'chriss-swim-training-progress-evaluation' ); ?></button>
            <?php if ( $decision ) : ?><button class="button" type="submit" name="reconcile_choice" value="clear"><?php esc_html_e( 'Undo review', 'chriss-swim-training-progress-evaluation' ); ?></button><?php endif; ?>
            </form>
            </section>
        <?php endforeach; endif; ?>
        <?php if ( ! is_wp_error( $result ) && $result['pages'] > 1 ) : ?>
        <p class="tablenav-pages"><?php echo wp_kses_post( paginate_links( array(
            'base' => add_query_arg( 'review_page', '%#%', Admin_UI::url( array( 'page' => 'swimlog-workouts', 'reconcile' => 1 ), $owner ) ),
            'format' => '', 'current' => $page, 'total' => $result['pages'],
        ) ) ); ?></p>
        <?php endif; ?>
        </div>
        <?php
    }
}
