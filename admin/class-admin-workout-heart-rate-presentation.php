<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-heart-rate-zones.php';

/** Private workout detail presentation for measured heart-rate zone time. */
final class Admin_Workout_Heart_Rate_Presentation {
	public static function render( $workout, $owner ) {
		if ( ! Workout::get_for_user( (int) ( $workout->id ?? 0 ), (int) $owner ) ) wp_die( esc_html__( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ) );
		$starts = Heart_Rate_Zones::get_starts( $owner );
		$samples = Heart_Rate_Zones::samples_for_workout( (int) $workout->id, $owner );
		$analysis = $starts ? Heart_Rate_Zones::analyze( $samples, $starts, $workout->elapsed_time_ms ?? null ) : array();
		$names = array( __( 'Warm Up', 'chriss-swim-training-progress-evaluation' ), __( 'Easy', 'chriss-swim-training-progress-evaluation' ), __( 'Aerobic', 'chriss-swim-training-progress-evaluation' ), __( 'Threshold', 'chriss-swim-training-progress-evaluation' ), __( 'Maximum', 'chriss-swim-training-progress-evaluation' ) );
		?>
		<section class="swimlog-heart-rate-zones" aria-labelledby="swimlog-heart-rate-zones-title-<?php echo esc_attr( (int) $workout->id ); ?>">
			<h2 id="swimlog-heart-rate-zones-title-<?php echo esc_attr( (int) $workout->id ); ?>"><?php esc_html_e( 'Heart-Rate Zones', 'chriss-swim-training-progress-evaluation' ); ?></h2>
			<?php if ( ! $starts ) : ?>
				<p><?php esc_html_e( 'Enter five increasing zone starting BPM values in Swimmer Configuration to see this analysis.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<?php elseif ( ! $samples ) : ?>
				<p><?php esc_html_e( 'No timestamped heart-rate samples are available for this workout. Average and maximum heart rate alone cannot produce time-in-zone values.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<?php else : ?>
				<?php
				$colors = array( 'zone-1', 'zone-2', 'zone-3', 'zone-4', 'zone-5' );
				foreach ( $analysis['zones'] as $index => $zone ) :
					if ( null === $zone['max'] ) {
						/* translators: %d: the starting heart rate for Zone 5, in beats per minute. */
						$range = sprintf( __( '%d+ bpm', 'chriss-swim-training-progress-evaluation' ), $zone['min'] );
					} else {
						/* translators: 1: the lower heart-rate boundary, 2: the upper heart-rate boundary, both in beats per minute. */
						$range = sprintf( __( '%1$d–%2$d bpm', 'chriss-swim-training-progress-evaluation' ), $zone['min'], $zone['max'] );
					}
					$percent = number_format( $zone['percent'], 1, '.', '' );
					?>
					<div class="swimlog-heart-rate-zone-row">
						<div class="swimlog-heart-rate-zone-label"><strong><?php
						/* translators: %d: heart-rate zone number. */
						echo esc_html( sprintf( __( 'Zone %d', 'chriss-swim-training-progress-evaluation' ), $zone['number'] ) );
						?></strong> <span><?php echo esc_html( $range . ' · ' . $names[$index] ); ?></span></div>
						<div class="swimlog-heart-rate-zone-measure"><progress class="<?php echo esc_attr( $colors[$index] ); ?>" max="100" value="<?php echo esc_attr( $percent ); ?>"><?php echo esc_html( $percent . '%' ); ?></progress><span><?php echo esc_html( Workout::format_duration( $zone['duration_ms'] ) ); ?> <?php echo esc_html( $percent ); ?>%</span></div>
					</div>
				<?php endforeach; ?>
				<?php if ( $analysis['below_zone_one_ms'] > 0 ) : ?>
					<div class="swimlog-heart-rate-zone-row">
						<div class="swimlog-heart-rate-zone-label"><strong><?php esc_html_e( 'Below Zone 1', 'chriss-swim-training-progress-evaluation' ); ?></strong> <span><?php
						/* translators: %d: the Zone 1 minimum heart rate, in beats per minute. */
						echo esc_html( sprintf( __( 'Below %d bpm', 'chriss-swim-training-progress-evaluation' ), $starts[0] ) );
						?></span></div>
						<div class="swimlog-heart-rate-zone-measure"><progress class="below-zone" max="100" value="<?php echo esc_attr( number_format( $analysis['below_zone_one_percent'], 1, '.', '' ) ); ?>"><?php echo esc_html( number_format_i18n( $analysis['below_zone_one_percent'], 1 ) . '%' ); ?></progress><span><?php echo esc_html( Workout::format_duration( $analysis['below_zone_one_ms'] ) ); ?> <?php echo esc_html( number_format_i18n( $analysis['below_zone_one_percent'], 1 ) ); ?>%</span></div>
					</div>
				<?php endif; ?>
				<p class="description"><?php
				if ( null !== $analysis['coverage_percent'] ) {
					/* translators: 1: measured heart-rate coverage duration, 2: total workout duration, 3: measured coverage percentage. */
					$coverage_text = sprintf( __( 'Measured coverage: %1$s of the %2$s workout (%3$s). Percentages use measured coverage.', 'chriss-swim-training-progress-evaluation' ), Workout::format_duration( $analysis['coverage_ms'] ), Workout::format_duration( $workout->elapsed_time_ms ), number_format_i18n( $analysis['coverage_percent'], 1 ) . '%' );
				} else {
					/* translators: %s: measured heart-rate coverage duration. */
					$coverage_text = sprintf( __( 'Measured coverage: %s. Percentages use measured coverage.', 'chriss-swim-training-progress-evaluation' ), Workout::format_duration( $analysis['coverage_ms'] ) );
				}
				echo esc_html( $coverage_text );
				?></p>
				<p class="description"><?php esc_html_e( 'Intervals between readings longer than 15 seconds are excluded. Time before the first reading, after the last reading, and in longer gaps is left unmeasured.', 'chriss-swim-training-progress-evaluation' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}
}
