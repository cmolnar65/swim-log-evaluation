<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Shared private overview presentation for swimming and land workout details. */
final class Admin_Workout_Detail_Presentation {
    /** Return a sport-specific cadence label for stored cadence metrics. */
    public static function cadence_label( $workout_type ) {
        $labels = array(
            'running'      => __( 'Step cadence', 'chriss-swim-training-progress-evaluation' ),
            'walking'      => __( 'Step cadence', 'chriss-swim-training-progress-evaluation' ),
            'hiking'       => __( 'Step cadence', 'chriss-swim-training-progress-evaluation' ),
            'cycling'      => __( 'Cycling cadence', 'chriss-swim-training-progress-evaluation' ),
            'indoor_rowing'=> __( 'Stroke rate', 'chriss-swim-training-progress-evaluation' ),
        );
        return $labels[ (string) $workout_type ] ?? __( 'Cadence', 'chriss-swim-training-progress-evaluation' );
    }

    /** Unit associated with the cadence field for each activity type. */
    public static function cadence_unit( $workout_type ) {
        if ( 'cycling' === $workout_type ) return 'rpm';
        if ( 'indoor_rowing' === $workout_type ) return __( 'strokes/min', 'chriss-swim-training-progress-evaluation' );
        return __( 'steps/min', 'chriss-swim-training-progress-evaluation' );
    }

    /** Render safely escaped fields in the shared responsive overview grid. */
    public static function render_fields( array $fields ) {
        if ( ! $fields ) return;
        ?>
        <dl class="swimlog-workout-overview">
            <?php foreach ( $fields as $label => $value ) : ?>
            <div>
                <dt><?php echo esc_html( (string) $label ); ?></dt>
                <dd><?php echo esc_html( is_scalar( $value ) ? (string) $value : '' ); ?></dd>
            </div>
            <?php endforeach; ?>
        </dl>
        <?php
    }
}
