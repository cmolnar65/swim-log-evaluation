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

    /**
     * Group normalized pool lengths at recorded rest rows and compute measured summaries.
     * The source data does not identify prescribed set boundaries; no intervals are inferred
     * beyond the boundaries present in the normalized record.
     */
    public static function swim_intervals( array $lengths, $course_unit = 'm' ) {
        $course_unit = in_array( $course_unit, array( 'm', 'yd' ), true ) ? $course_unit : 'm';
        $groups = array();
        $active_rows = array();
        foreach ( $lengths as $length ) {
            $type = (string) ( $length->length_type ?? 'active' );
            if ( 'active' === $type ) {
                $active_rows[] = $length;
                continue;
            }
            if ( $active_rows ) {
                $groups[] = array( 'kind' => 'interval', 'rows' => $active_rows );
                $active_rows = array();
            }
            $groups[] = array( 'kind' => 'rest' === $type ? 'rest' : 'unknown', 'rows' => array( $length ) );
        }
        if ( $active_rows ) $groups[] = array( 'kind' => 'interval', 'rows' => $active_rows );

        $segments = array();
        $interval_number = 0;
        $cumulative_ms = 0;
        $cumulative_known = true;
        foreach ( $groups as $group ) {
            if ( 'interval' !== $group['kind'] ) {
                $row = $group['rows'][0];
                $elapsed = isset( $row->elapsed_time_ms ) && is_numeric( $row->elapsed_time_ms ) && (float) $row->elapsed_time_ms > 0 ? (int) round( $row->elapsed_time_ms ) : null;
                if ( null === $elapsed ) $cumulative_known = false;
                elseif ( $cumulative_known ) $cumulative_ms += $elapsed;
                $segments[] = array(
                    'kind' => $group['kind'],
                    'elapsed_time_ms' => $elapsed,
                    'cumulative_time_ms' => $cumulative_known ? $cumulative_ms : null,
                );
                continue;
            }

            $interval_number++;
            $rows = array();
            $distance_total = 0.0;
            $distance_complete = true;
            $duration_total = 0;
            $duration_complete = true;
            $strokes = array();
            $best_pace = null;
            foreach ( $group['rows'] as $row ) {
                $distance_m = isset( $row->distance_m ) && is_numeric( $row->distance_m ) && (float) $row->distance_m > 0 ? (float) $row->distance_m : null;
                $distance = null === $distance_m ? null : ( 'yd' === $course_unit ? $distance_m / 0.9144 : $distance_m );
                $elapsed = isset( $row->elapsed_time_ms ) && is_numeric( $row->elapsed_time_ms ) && (float) $row->elapsed_time_ms > 0 ? (int) round( $row->elapsed_time_ms ) : null;
                $stroke_raw = strtoupper( (string) ( $row->stroke ?? '' ) );
                $stroke_map = array( 'FR' => 'FR', 'FREESTYLE' => 'FR', 'MX' => 'MIXED', 'MIXED' => 'MIXED', 'BR' => 'BR', 'BREASTSTROKE' => 'BR', 'FL' => 'FLY', 'BU' => 'FLY', 'FLY' => 'FLY', 'BUTTERFLY' => 'FLY', 'BK' => 'BACK', 'BACK' => 'BACK', 'BACKSTROKE' => 'BACK' );
                $stroke = $stroke_map[ $stroke_raw ] ?? 'UNKNOWN';
                if ( ! in_array( $stroke, $strokes, true ) ) $strokes[] = $stroke;
                $pace = null;
                if ( null !== $elapsed && null !== $distance && $distance > 0 ) {
                    $pace = (int) round( $elapsed * 100 / $distance );
                    $best_pace = null === $best_pace ? $pace : min( $best_pace, $pace );
                }
                if ( null === $elapsed ) $duration_complete = false;
                else $duration_total += $elapsed;
                if ( null !== $distance ) $distance_total += $distance;
                else $distance_complete = false;
                if ( null === $elapsed ) $cumulative_known = false;
                elseif ( $cumulative_known ) $cumulative_ms += $elapsed;
                $rows[] = array(
                    'sequence_no' => isset( $row->sequence_no ) ? (int) $row->sequence_no : count( $rows ) + 1,
                    'stroke' => $stroke,
                    'distance' => $distance,
                    'elapsed_time_ms' => $elapsed,
                    'cumulative_time_ms' => $cumulative_known ? $cumulative_ms : null,
                    'pace_ms_per_100' => $pace,
                    'stroke_count' => isset( $row->stroke_count ) && is_numeric( $row->stroke_count ) ? (int) $row->stroke_count : null,
                    'swolf_score' => isset( $row->swolf_score ) && is_numeric( $row->swolf_score ) ? (int) $row->swolf_score : null,
                );
            }
            $duration = $duration_complete ? $duration_total : null;
            $segments[] = array(
                'kind' => 'interval',
                'number' => $interval_number,
                'rows' => $rows,
                'length_count' => count( $rows ),
                'distance' => $distance_complete ? $distance_total : null,
                'elapsed_time_ms' => $duration,
                'cumulative_time_ms' => $cumulative_known ? $cumulative_ms : null,
                'average_pace_ms_per_100' => null !== $duration && $distance_complete && $distance_total > 0 ? (int) round( $duration * 100 / $distance_total ) : null,
                'best_pace_ms_per_100' => $best_pace,
                'stroke' => 1 === count( $strokes ) ? $strokes[0] : 'MIXED',
                'course_unit' => $course_unit,
            );
        }
        return $segments;
    }

    /** Keep each recorded rest tile at the end of the preceding graphical interval. */
    private static function graphical_segments( array $segments ) {
        $graphical_segments = array();
        foreach ( $segments as $segment ) {
            $last_index = count( $graphical_segments ) - 1;
            if ( 'rest' === $segment['kind'] && $last_index >= 0 && 'interval' === $graphical_segments[ $last_index ]['kind'] ) {
                if ( ! isset( $graphical_segments[ $last_index ]['rest_segments'] ) ) {
                    $graphical_segments[ $last_index ]['rest_segments'] = array();
                }
                $graphical_segments[ $last_index ]['rest_segments'][] = $segment;
                continue;
            }
            $graphical_segments[] = $segment;
        }
        return $graphical_segments;
    }

    /** Render private table and graphical views from normalized pool-length records. */
    public static function render_swim_display( array $lengths, $workout_id, $course_unit = 'm' ) {
        if ( ! $lengths ) return;
        $course_unit = in_array( $course_unit, array( 'm', 'yd' ), true ) ? $course_unit : 'm';
        $segments = self::swim_intervals( $lengths, $course_unit );
        $graphical_segments = self::graphical_segments( $segments );
        $strokes = array(
            'FR' => __( 'Freestyle', 'chriss-swim-training-progress-evaluation' ),
            'MIXED' => __( 'Mixed', 'chriss-swim-training-progress-evaluation' ),
            'BR' => __( 'Breaststroke', 'chriss-swim-training-progress-evaluation' ),
            'FLY' => __( 'Butterfly', 'chriss-swim-training-progress-evaluation' ),
            'BACK' => __( 'Backstroke', 'chriss-swim-training-progress-evaluation' ),
            'UNKNOWN' => __( 'Unknown', 'chriss-swim-training-progress-evaluation' ),
        );
        $base_id = 'swimlog-swim-display-' . absint( $workout_id );
        ?>
        <div class="swimlog-swim-display" data-swimlog-swim-display>
            <div class="swimlog-swim-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Swimming detail format', 'chriss-swim-training-progress-evaluation' ); ?>">
                <button type="button" role="tab" id="<?php echo esc_attr( $base_id . '-table-tab' ); ?>" aria-controls="<?php echo esc_attr( $base_id . '-table-panel' ); ?>" aria-selected="true" tabindex="0"><?php esc_html_e( 'Table', 'chriss-swim-training-progress-evaluation' ); ?></button>
                <button type="button" role="tab" id="<?php echo esc_attr( $base_id . '-graph-tab' ); ?>" aria-controls="<?php echo esc_attr( $base_id . '-graph-panel' ); ?>" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Graphical', 'chriss-swim-training-progress-evaluation' ); ?></button>
            </div>
            <section id="<?php echo esc_attr( $base_id . '-table-panel' ); ?>" class="swimlog-swim-panel" role="tabpanel" aria-labelledby="<?php echo esc_attr( $base_id . '-table-tab' ); ?>" tabindex="0">
                <p class="description"><?php esc_html_e( 'Intervals are grouped only where recorded rest rows separate active lengths. Unrecorded set boundaries are not inferred; missing times and stroke readings remain blank.', 'chriss-swim-training-progress-evaluation' ); ?></p>
                <?php foreach ( $segments as $segment ) : ?>
                    <?php if ( 'interval' !== $segment['kind'] ) : ?>
                        <div class="swimlog-swim-rest-row"><strong><?php echo esc_html( 'rest' === $segment['kind'] ? __( 'Rest', 'chriss-swim-training-progress-evaluation' ) : __( 'Unclassified record', 'chriss-swim-training-progress-evaluation' ) ); ?></strong><span><?php echo null !== $segment['elapsed_time_ms'] ? esc_html( Workout::format_duration( $segment['elapsed_time_ms'] ) ) : '—'; ?></span><span class="swimlog-swim-cumulative"><?php esc_html_e( 'Cumulative', 'chriss-swim-training-progress-evaluation' ); ?>: <?php echo null !== $segment['cumulative_time_ms'] ? esc_html( Workout::format_duration( $segment['cumulative_time_ms'] ) ) : '—'; ?></span></div>
                    <?php else : ?>
                        <details class="swimlog-swim-interval">
                            <summary>
                                <strong><?php echo esc_html( sprintf( /* translators: %d: recorded interval number. */ __( 'Interval %d', 'chriss-swim-training-progress-evaluation' ), $segment['number'] ) ); ?></strong>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Stroke', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo esc_html( $strokes[ $segment['stroke'] ] ?? $strokes['UNKNOWN'] ); ?></span>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Lengths', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo esc_html( number_format_i18n( $segment['length_count'] ) ); ?></span>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Distance', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo null !== $segment['distance'] ? esc_html( number_format_i18n( $segment['distance'], 1 ) . ' ' . $course_unit ) : '—'; ?></span>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Time', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo null !== $segment['elapsed_time_ms'] ? esc_html( Workout::format_duration( $segment['elapsed_time_ms'] ) ) : '—'; ?></span>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Cumulative time', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo null !== $segment['cumulative_time_ms'] ? esc_html( Workout::format_duration( $segment['cumulative_time_ms'] ) ) : '—'; ?></span>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Average pace per 100', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo null !== $segment['average_pace_ms_per_100'] ? esc_html( Workout::format_duration( $segment['average_pace_ms_per_100'] ) . ' / 100 ' . $course_unit ) : '—'; ?></span>
                                <span><span class="swimlog-swim-summary-label"><?php esc_html_e( 'Best pace per 100', 'chriss-swim-training-progress-evaluation' ); ?></span><?php echo null !== $segment['best_pace_ms_per_100'] ? esc_html( Workout::format_duration( $segment['best_pace_ms_per_100'] ) . ' / 100 ' . $course_unit ) : '—'; ?></span>
                            </summary>
                            <div class="swimlog-table-wrap" tabindex="0" role="group">
                                <table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Length', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Stroke', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php echo esc_html( sprintf( /* translators: %s: course unit. */ __( 'Distance (%s)', 'chriss-swim-training-progress-evaluation' ), $course_unit ) ); ?></th><th><?php esc_html_e( 'Time', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'Cumulative time', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php echo esc_html( sprintf( /* translators: %s: course unit. */ __( 'Pace / 100 %s', 'chriss-swim-training-progress-evaluation' ), $course_unit ) ); ?></th><th><?php esc_html_e( 'Strokes', 'chriss-swim-training-progress-evaluation' ); ?></th><th><?php esc_html_e( 'SWOLF', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead><tbody>
                                    <?php foreach ( $segment['rows'] as $row ) : ?>
                                        <tr><td><?php echo esc_html( $row['sequence_no'] ); ?></td><td><?php echo esc_html( $strokes[ $row['stroke'] ] ?? $strokes['UNKNOWN'] ); ?></td><td><?php echo null !== $row['distance'] ? esc_html( number_format_i18n( $row['distance'], 1 ) ) : '—'; ?></td><td><?php echo null !== $row['elapsed_time_ms'] ? esc_html( Workout::format_duration( $row['elapsed_time_ms'] ) ) : '—'; ?></td><td><?php echo null !== $row['cumulative_time_ms'] ? esc_html( Workout::format_duration( $row['cumulative_time_ms'] ) ) : '—'; ?></td><td><?php echo null !== $row['pace_ms_per_100'] ? esc_html( Workout::format_duration( $row['pace_ms_per_100'] ) ) : '—'; ?></td><td><?php echo null !== $row['stroke_count'] ? esc_html( $row['stroke_count'] ) : '—'; ?></td><td><?php echo null !== $row['swolf_score'] ? esc_html( $row['swolf_score'] ) : '—'; ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody></table>
                            </div>
                        </details>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section>
            <section id="<?php echo esc_attr( $base_id . '-graph-panel' ); ?>" class="swimlog-swim-panel" role="tabpanel" aria-labelledby="<?php echo esc_attr( $base_id . '-graph-tab' ); ?>" tabindex="0" hidden>
                <p class="description"><?php esc_html_e( 'Each tile represents one recorded active length. Stroke colors identify the recorded stroke; gray tiles are recorded rests. Missing values are shown as unavailable.', 'chriss-swim-training-progress-evaluation' ); ?></p>
                <div class="swimlog-swim-graphics">
                    <?php foreach ( $graphical_segments as $segment ) : ?>
                        <?php if ( 'rest' === $segment['kind'] ) : ?>
                            <ol class="swimlog-swim-tiles"><li class="swimlog-swim-tile is-rest"><span class="swimlog-swim-tile-stroke"><?php esc_html_e( 'Rest', 'chriss-swim-training-progress-evaluation' ); ?></span><span class="swimlog-swim-tile-detail"><?php echo null !== $segment['elapsed_time_ms'] ? esc_html( Workout::format_duration( $segment['elapsed_time_ms'] ) ) : '—'; ?></span></li></ol>
                        <?php elseif ( 'interval' !== $segment['kind'] ) : ?>
                            <div class="swimlog-swim-tile is-unknown"><span class="swimlog-swim-tile-stroke"><?php esc_html_e( 'Unclassified', 'chriss-swim-training-progress-evaluation' ); ?></span><span class="swimlog-swim-tile-detail"><?php echo null !== $segment['elapsed_time_ms'] ? esc_html( Workout::format_duration( $segment['elapsed_time_ms'] ) ) : '—'; ?></span></div>
                        <?php else : ?>
                            <section class="swimlog-swim-graphic-interval" aria-labelledby="<?php echo esc_attr( $base_id . '-interval-' . $segment['number'] ); ?>">
                                <h3 id="<?php echo esc_attr( $base_id . '-interval-' . $segment['number'] ); ?>">
                                    <?php echo esc_html( sprintf( /* translators: %d: recorded interval number. */ __( 'Interval %d', 'chriss-swim-training-progress-evaluation' ), $segment['number'] ) ); ?>
                                    <span><?php echo null !== $segment['distance'] ? esc_html( number_format_i18n( $segment['distance'], 1 ) . ' ' . $course_unit ) : '—'; ?></span>
                                    <span><?php echo null !== $segment['elapsed_time_ms'] ? esc_html( Workout::format_duration( $segment['elapsed_time_ms'] ) ) : '—'; ?></span>
                                </h3>
                                <ol class="swimlog-swim-tiles">
                                    <?php foreach ( $segment['rows'] as $row ) : ?>
                                        <li class="swimlog-swim-tile is-<?php echo esc_attr( strtolower( $row['stroke'] ) ); ?>">
                                            <span class="swimlog-swim-tile-stroke"><?php echo esc_html( $strokes[ $row['stroke'] ] ?? $strokes['UNKNOWN'] ); ?></span>
                                            <span class="swimlog-swim-tile-detail"><span class="swimlog-swim-length-number"><?php echo esc_html( $row['sequence_no'] ); ?></span><span><?php echo null !== $row['distance'] ? esc_html( number_format_i18n( $row['distance'], 1 ) . ' ' . $course_unit ) : '—'; ?></span><span><?php echo null !== $row['elapsed_time_ms'] ? esc_html( Workout::format_duration( $row['elapsed_time_ms'] ) ) : '—'; ?></span></span>
                                        </li>
                                    <?php endforeach; ?>
                                    <?php foreach ( $segment['rest_segments'] ?? array() as $rest_segment ) : ?>
                                        <li class="swimlog-swim-tile is-rest">
                                            <span class="swimlog-swim-tile-stroke"><?php esc_html_e( 'Rest', 'chriss-swim-training-progress-evaluation' ); ?></span>
                                            <span class="swimlog-swim-tile-detail"><?php echo null !== $rest_segment['elapsed_time_ms'] ? esc_html( Workout::format_duration( $rest_segment['elapsed_time_ms'] ) ) : '—'; ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            </section>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
        <?php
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
