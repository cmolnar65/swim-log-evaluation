<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Owner-only printable report of private health measurements and workout heart rates. */
final class Admin_Health_Summary {
	/** Return the default inclusive thirty-day range ending on the site date. */
	public static function default_range( $today ) {
		$date = self::parse_date( $today );
		if ( ! $date ) return array( 'start' => '', 'end' => '' );
		return array( 'start' => $date->modify( '-29 days' )->format( 'Y-m-d' ), 'end' => $date->format( 'Y-m-d' ) );
	}

	/** Validate a user-selected range, with at most 366 inclusive days. */
	public static function valid_range( $start, $end ) {
		$a = self::parse_date( $start );
		$b = self::parse_date( $end );
		if ( ! $a || ! $b || $b < $a || $a->diff( $b )->days > 365 ) return false;
		return array( 'start' => $a->format( 'Y-m-d' ), 'end' => $b->format( 'Y-m-d' ) );
	}

	private static function parse_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) return false;
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );
		return $date && $date->format( 'Y-m-d' ) === $value ? $date : false;
	}

	private static function number( $value, $decimals = 1 ) {
		return is_numeric( $value ) && is_finite( (float) $value ) ? number_format_i18n( (float) $value, $decimals ) : '';
	}

	private static function time_label( $entry ) {
		$time = $entry['source_local_time'] ?? '';
		if ( is_string( $time ) && preg_match( '/^\d{4}-\d{2}-\d{2}T(\d{2}:\d{2})/', $time, $match ) ) return $match[1];
		$time = $entry['time_utc'] ?? '';
		if ( is_string( $time ) && preg_match( '/^\d{4}-\d{2}-\d{2}T(\d{2}:\d{2})/', $time, $match ) ) return $match[1] . ' UTC';
		$time = $entry['workout_start'] ?? '';
		if ( is_string( $time ) && preg_match( '/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/', $time, $match ) ) return $match[1];
		return '';
	}

	private static function source_label( $entry ) {
		$source = isset( $entry['source'] ) && is_string( $entry['source'] ) ? $entry['source'] : '';
		$time = self::time_label( $entry );
		$parts = array_filter( array( $source, $time ) );
		return $parts ? ' (' . implode( ', ', $parts ) . ')' : '';
	}

	private static function add_value( &$rows, $date, $column, $value ) {
		if ( isset( $rows[ $date ] ) && is_string( $value ) && '' !== $value ) $rows[ $date ][ $column ][] = $value;
	}

	/** Escape each display item while preserving the requested line breaks. */
	public static function format_cell_values( $values ) {
		$values = array_values( array_filter( (array) $values, static function ( $value ) { return is_string( $value ) && '' !== $value; } ) );
		return $values ? implode( '<br>', array_map( 'esc_html', $values ) ) : '—';
	}

	/** Summarize Garmin's daily resting readings across the selected report range. */
	public static function resting_heart_rate_summary( $rows ) {
		$values = array();
		foreach ( (array) $rows as $row ) {
			foreach ( (array) ( $row['resting_heart_rate_values'] ?? array() ) as $value ) {
				if ( is_numeric( $value ) && is_finite( (float) $value ) && (float) $value > 0 && (float) $value <= 255 ) $values[] = (float) $value;
			}
		}
		if ( ! $values ) return array();
		return array( 'maximum' => max( $values ), 'minimum' => min( $values ), 'average' => array_sum( $values ) / count( $values ) );
	}

	/**
	 * Group stored health readings and workout average heart rates into dated rows.
	 * Multiple same-day readings stay individually identifiable by source and time.
	 */
	public static function build_daily_rows( $measurement_data, $workouts, $start, $end, $weight_preferences = array() ) {
		$range = self::valid_range( $start, $end );
		if ( ! $range ) return array();
		$rows = array();
		$date = self::parse_date( $range['start'] );
		$last = self::parse_date( $range['end'] );
		while ( $date <= $last ) {
			$key = $date->format( 'Y-m-d' );
			$rows[ $key ] = array( 'date' => $key, 'blood_pressure' => array(), 'weight' => array(), 'spo2' => array(), 'heart_rate' => array(), 'resting_heart_rate_values' => array() );
			$date = $date->modify( '+1 day' );
		}

		foreach ( (array) ( $measurement_data['days'] ?? array() ) as $day ) {
			$day_date = isset( $day['date'] ) && is_string( $day['date'] ) ? $day['date'] : '';
			if ( ! isset( $rows[ $day_date ] ) ) continue;
			$entries = array_merge( (array) ( $day['readings'] ?? array() ), (array) ( $day['aggregates'] ?? array() ) );
			foreach ( $entries as $entry ) {
				if ( ! is_array( $entry ) ) continue;
				$values = (array) ( $entry['values'] ?? array() );
				$category = $entry['category'] ?? '';
				$suffix = self::source_label( $entry );
				if ( 'blood_pressure' === $category && isset( $values['systolic']['value'], $values['diastolic']['value'] ) ) {
					$value = self::number( $values['systolic']['value'], 0 ) . '/' . self::number( $values['diastolic']['value'], 0 ) . ' mmHg' . $suffix;
					self::add_value( $rows, $day_date, 'blood_pressure', $value );
				}
				if ( in_array( $category, array( 'weight', 'body_composition' ), true ) && isset( $values['weight']['value'] ) ) {
					$kg = (float) $values['weight']['value'];
					$primary = 'lb' === ( $weight_preferences['weight'] ?? 'kg' ) ? 'lb' : 'kg';
					$amount = 'lb' === $primary ? $kg * 2.2046226218 : $kg;
					$value = self::number( $amount ) . ' ' . $primary;
					if ( ! empty( $weight_preferences['show_secondary'] ) ) {
						$secondary = 'lb' === $primary ? 'kg' : 'lb';
						$secondary_amount = 'lb' === $secondary ? $kg * 2.2046226218 : $kg;
						$value .= ' (' . self::number( $secondary_amount ) . ' ' . $secondary . ')';
					}
					self::add_value( $rows, $day_date, 'weight', $value . $suffix );
				}
				if ( 'spo2' === $category ) {
					foreach ( array( 'spo2', 'average' ) as $key ) {
						if ( isset( $values[ $key ]['value'] ) ) {
							$label = 'average' === $key ? __( 'Average', 'chriss-swim-training-progress-evaluation' ) . ' ' : '';
							self::add_value( $rows, $day_date, 'spo2', $label . self::number( $values[ $key ]['value'] ) . '%' . $suffix );
						}
					}
				}
			}
			foreach ( (array) ( $day['reports'] ?? array() ) as $report ) {
				if ( ! is_array( $report ) ) continue;
				$values = (array) ( $report['values'] ?? array() );
				if ( 'heart_rate' === ( $report['category'] ?? '' ) && isset( $values['resting']['value'] ) && is_numeric( $values['resting']['value'] ) ) {
					$resting = (float) $values['resting']['value'];
					if ( $resting > 0 && $resting <= 255 ) {
						$source = isset( $report['source'] ) && is_string( $report['source'] ) ? $report['source'] : __( 'Garmin', 'chriss-swim-training-progress-evaluation' );
						self::add_value( $rows, $day_date, 'heart_rate', __( 'Resting', 'chriss-swim-training-progress-evaluation' ) . ': ' . self::number( $resting, 0 ) . ' bpm (' . $source . ')' );
						$rows[ $day_date ]['resting_heart_rate_values'][] = $resting;
					}
				}
				if ( 'spo2' !== ( $report['category'] ?? '' ) ) continue;
				if ( isset( $values['average']['value'] ) ) {
					$label = __( 'Average', 'chriss-swim-training-progress-evaluation' ) . ' ';
					self::add_value( $rows, $day_date, 'spo2', $label . self::number( $values['average']['value'] ) . '% (' . ( $report['source'] ?? __( 'Provider', 'chriss-swim-training-progress-evaluation' ) ) . ' summary)' );
				}
			}
		}

		$type_labels = array( 'pool' => __( 'Pool swim', 'chriss-swim-training-progress-evaluation' ), 'open_water' => __( 'Open-water swim', 'chriss-swim-training-progress-evaluation' ), 'running' => __( 'Running', 'chriss-swim-training-progress-evaluation' ), 'walking' => __( 'Walking', 'chriss-swim-training-progress-evaluation' ), 'cycling' => __( 'Cycling', 'chriss-swim-training-progress-evaluation' ), 'hiking' => __( 'Hiking', 'chriss-swim-training-progress-evaluation' ), 'indoor_rowing' => __( 'Indoor rowing', 'chriss-swim-training-progress-evaluation' ) );
		foreach ( (array) $workouts as $workout ) {
			$workout = (array) $workout;
			$workout_date = isset( $workout['workout_start'] ) && is_string( $workout['workout_start'] ) ? substr( $workout['workout_start'], 0, 10 ) : '';
			$heart_rate = $workout['average_heart_rate'] ?? null;
			if ( ! isset( $rows[ $workout_date ] ) || ! is_numeric( $heart_rate ) || (int) $heart_rate < 1 ) continue;
			$type = $workout['workout_type'] ?? '';
			$label = $type_labels[ $type ] ?? __( 'Workout', 'chriss-swim-training-progress-evaluation' );
			$time = self::time_label( $workout );
			$suffix = $time ? ' (' . $time . ')' : '';
			self::add_value( $rows, $workout_date, 'heart_rate', __( 'Workout average', 'chriss-swim-training-progress-evaluation' ) . ': ' . self::number( $heart_rate, 0 ) . ' bpm · ' . $label . $suffix );
		}
		return array_values( $rows );
	}

	public static function page() {
		if ( ! current_user_can( 'swimlog_view_own_results' ) || ! current_user_can( 'swimlog_manage_own_workouts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view your private health summary.', 'chriss-swim-training-progress-evaluation' ) );
		}
		$user_id = (int) get_current_user_id();
		$today = wp_date( 'Y-m-d', null, wp_timezone() );
		$range = self::default_range( $today );
		$error = '';
		$rows = array();
		if ( isset( $_GET['swimlog_health_summary_submit'] ) ) {
			check_admin_referer( 'swimlog_health_summary_filter' );
			$start = isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : '';
			$end = isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : '';
			$selected = self::valid_range( $start, $end );
			if ( ! $selected ) {
				$error = __( 'Choose valid dates no more than 366 days apart, with the start date before or equal to the end date.', 'chriss-swim-training-progress-evaluation' );
			} else {
				$range = $selected;
			}
		}
		if ( '' === $error ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-database.php';
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-calendar-measurements.php';
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-unit-preferences.php';
			$measurements = Calendar_Measurements::for_user( $user_id, $range['start'], $range['end'], 365 );
			if ( is_wp_error( $measurements ) ) {
				$error = $measurements->get_error_message();
			} else {
				$start_at = $range['start'] . ' 00:00:00';
				$end_at = ( new \DateTimeImmutable( $range['end'], wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' ) . ' 00:00:00';
				$workouts = Workout::range_for_user( $user_id, $start_at, $end_at, true );
				$rows = self::build_daily_rows( $measurements, $workouts, $range['start'], $range['end'], Unit_Preferences::get( $user_id ) );
			}
		}
		$user = wp_get_current_user();
		?>
		<div class="wrap swimlog-admin swimlog-health-summary">
			<div class="swimlog-health-summary-controls">
				<h1><?php esc_html_e( 'Health Summary', 'chriss-swim-training-progress-evaluation' ); ?></h1>
				<p><?php esc_html_e( 'Private measurements, Garmin daily resting heart rates and recorded workout average heart rates for sharing with your health care provider. Each reading is shown individually with its source and time when available.', 'chriss-swim-training-progress-evaluation' ); ?></p>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="swimlog-health-summary">
					<input type="hidden" name="swimlog_health_summary_submit" value="1">
					<?php wp_nonce_field( 'swimlog_health_summary_filter', '_wpnonce', false ); ?>
					<label><?php esc_html_e( 'Start date', 'chriss-swim-training-progress-evaluation' ); ?> <input type="date" name="start_date" value="<?php echo esc_attr( $range['start'] ); ?>" required></label>
					<label><?php esc_html_e( 'End date', 'chriss-swim-training-progress-evaluation' ); ?> <input type="date" name="end_date" value="<?php echo esc_attr( $range['end'] ); ?>" required></label>
					<?php submit_button( __( 'Update report', 'chriss-swim-training-progress-evaluation' ), 'secondary', '', false ); ?>
					<button type="button" class="button button-primary" onclick="window.print();"><?php esc_html_e( 'Print / Save as PDF', 'chriss-swim-training-progress-evaluation' ); ?></button>
				</form>
			</div>
			<?php if ( '' !== $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
			<?php if ( '' === $error ) : ?>
				<div class="swimlog-health-summary-report">
					<h2><?php echo esc_html( $user->display_name ); ?> — <?php echo esc_html( $range['start'] . ' to ' . $range['end'] ); ?></h2>
					<?php
					$resting_summary = self::resting_heart_rate_summary( $rows );
					$resting_summary_values = array();
					if ( $resting_summary ) {
						$resting_summary_values = array(
							sprintf( /* translators: %s: heart rate in beats per minute. */ __( 'Maximum resting: %s bpm', 'chriss-swim-training-progress-evaluation' ), number_format_i18n( $resting_summary['maximum'], 0 ) ),
							sprintf( /* translators: %s: heart rate in beats per minute. */ __( 'Minimum resting: %s bpm', 'chriss-swim-training-progress-evaluation' ), number_format_i18n( $resting_summary['minimum'], 0 ) ),
							sprintf( /* translators: %s: heart rate in beats per minute. */ __( 'Average resting: %s bpm', 'chriss-swim-training-progress-evaluation' ), number_format_i18n( $resting_summary['average'], 1 ) ),
						);
					}
					?>
					<table class="widefat striped">
						<thead><tr><th scope="col"><?php esc_html_e( 'Date', 'chriss-swim-training-progress-evaluation' ); ?></th><th scope="col"><?php esc_html_e( 'Blood Pressure', 'chriss-swim-training-progress-evaluation' ); ?></th><th scope="col"><?php esc_html_e( 'Weight', 'chriss-swim-training-progress-evaluation' ); ?></th><th scope="col"><?php esc_html_e( 'Pulse Oximetry (SpO₂)', 'chriss-swim-training-progress-evaluation' ); ?></th><th scope="col"><?php esc_html_e( 'Heart Rate', 'chriss-swim-training-progress-evaluation' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( $row['date'] ); ?></th>
									<td><?php echo wp_kses( self::format_cell_values( $row['blood_pressure'] ), array( 'br' => array() ) ); ?></td>
									<td><?php echo wp_kses( self::format_cell_values( $row['weight'] ), array( 'br' => array() ) ); ?></td>
									<td><?php echo wp_kses( self::format_cell_values( $row['spo2'] ), array( 'br' => array() ) ); ?></td>
									<td><?php echo wp_kses( self::format_cell_values( $row['heart_rate'] ), array( 'br' => array() ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
						<?php if ( $resting_summary_values ) : ?>
							<tfoot><tr><th scope="row"><?php esc_html_e( 'Range resting HR', 'chriss-swim-training-progress-evaluation' ); ?></th><td colspan="3"></td><td><?php echo wp_kses( self::format_cell_values( $resting_summary_values ), array( 'br' => array() ) ); ?></td></tr></tfoot>
						<?php endif; ?>
					</table>
					<p><?php esc_html_e( 'Resting heart rate is Garmin Connect’s daily resting value. The range maximum, minimum and average use those daily resting values only. Workout average heart rates are shown separately and are not resting measurements.', 'chriss-swim-training-progress-evaluation' ); ?></p>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: report generation date. */ __( 'Generated %s.', 'chriss-swim-training-progress-evaluation' ), wp_date( 'Y-m-d H:i', null, wp_timezone() ) ) ); ?></p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
