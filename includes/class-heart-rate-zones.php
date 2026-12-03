<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Per-swimmer heart-rate zones and measured time-in-zone calculations. */
final class Heart_Rate_Zones {
	const META_KEY = 'swimlog_heart_rate_zone_starts';
	const MAX_SAMPLE_GAP_SECONDS = 15;

	public static function get_starts( $user_id ) {
		$starts = get_user_meta( absint( $user_id ), self::META_KEY, true );
		if ( ! is_array( $starts ) || 5 !== count( $starts ) ) return array();
		$clean = self::sanitize_starts( $starts );
		return is_wp_error( $clean ) ? array() : $clean;
	}

	public static function sanitize_starts( $input ) {
		if ( ! is_array( $input ) ) return new \WP_Error( 'swimlog_hr_zones', __( 'Enter five heart-rate zone starting values in BPM.', 'chriss-swim-training-progress-evaluation' ) );
		$values = array_values( $input );
		$non_empty = array_filter( $values, static function ( $value ) { return '' !== trim( (string) $value ); } );
		if ( ! $non_empty ) return array();
		if ( 5 !== count( $values ) ) return new \WP_Error( 'swimlog_hr_zones', __( 'Enter all five heart-rate zone starting values or leave all five blank.', 'chriss-swim-training-progress-evaluation' ) );
		$starts = array();
		foreach ( $values as $value ) {
			$value = trim( (string) $value );
			if ( ! preg_match( '/^\d{1,3}$/D', $value ) || (int) $value < 30 || (int) $value > 240 ) return new \WP_Error( 'swimlog_hr_zones', __( 'Each zone starting value must be a whole number from 30 to 240 BPM.', 'chriss-swim-training-progress-evaluation' ) );
			$starts[] = (int) $value;
		}
		for ( $index = 1; $index < count( $starts ); $index++ ) {
			if ( $starts[$index] <= $starts[$index - 1] ) return new \WP_Error( 'swimlog_hr_zones', __( 'Zone starting values must increase from Zone 1 through Zone 5.', 'chriss-swim-training-progress-evaluation' ) );
		}
		return $starts;
	}

	public static function save_starts( $user_id, $starts ) {
		$clean = self::sanitize_starts( $starts );
		if ( is_wp_error( $clean ) ) return $clean;
		if ( ! $clean ) return delete_user_meta( absint( $user_id ), self::META_KEY );
		return update_user_meta( absint( $user_id ), self::META_KEY, $clean );
	}

	/** Read one owner's most complete measured HR stream for an owned workout. */
	public static function samples_for_workout( $workout_id, $user_id ) {
		global $wpdb;
		$workout_id = absint( $workout_id );
		$user_id = absint( $user_id );
		$workout = Workout::get_for_user( $workout_id, $user_id );
		if ( ! $workout ) return array();

		$track_rows = Database::read( 'get_results', $wpdb->prepare(
			'SELECT recorded_at,heart_rate FROM %i WHERE workout_id=%d AND heart_rate IS NOT NULL AND recorded_at IS NOT NULL ORDER BY recorded_at ASC,sequence_no ASC',
			Database::table( 'trackpoints' ),
			$workout_id
		) );
		$health_rows = Database::read( 'get_results', $wpdb->prepare(
			'SELECT sample_utc,beats_per_minute FROM %i WHERE user_id=%d AND workout_id=%d ORDER BY sample_utc ASC,id ASC',
			Database::table( 'health_connect_heart_rate_samples' ),
			$user_id,
			$workout_id
		) );

		$track_samples = self::normalize_rows( (array) $track_rows, 'trackpoint', $workout );
		$health_samples = self::normalize_rows( (array) $health_rows, 'health_connect', $workout );
		// A workout can have more than one attached source. Use the denser measured
		// stream rather than double-counting overlapping device readings.
		return count( $health_samples ) > count( $track_samples ) ? $health_samples : $track_samples;
	}

	/** Return only samples stored with this workout's own imported/manual source for Health Connect export. */
	public static function trackpoint_samples_for_workout( $workout_id, $user_id ) {
		global $wpdb;
		$workout_id = absint( $workout_id );
		$user_id = absint( $user_id );
		$workout = Workout::get_for_user( $workout_id, $user_id );
		if ( ! $workout || 'health_connect' === (string) ( $workout->source_type ?? '' ) ) return array();
		$rows = Database::read( 'get_results', $wpdb->prepare(
			'SELECT recorded_at,heart_rate FROM %i WHERE workout_id=%d AND heart_rate IS NOT NULL AND recorded_at IS NOT NULL ORDER BY recorded_at ASC,sequence_no ASC',
			Database::table( 'trackpoints' ),
			$workout_id
		) );
		return self::normalize_rows( (array) $rows, 'trackpoint', $workout );
	}

	private static function normalize_rows( $rows, $source, $workout ) {
		$timezone = 'health_connect' === $source ? new \DateTimeZone( 'UTC' ) : wp_timezone();
		$start = null;
		try {
			if ( ! empty( $workout->workout_start ) ) $start = ( new \DateTimeImmutable( $workout->workout_start, wp_timezone() ) )->getTimestamp();
		} catch ( \Exception $error ) {
			$start = null;
		}
		$duration = (int) ( $workout->elapsed_time_ms ?? 0 );
		$end = $start && $duration > 0 ? $start + (int) ceil( $duration / 1000 ) : null;
		$samples = array();
		foreach ( $rows as $row ) {
			$bpm = (int) ( 'health_connect' === $source ? ( $row->beats_per_minute ?? 0 ) : ( $row->heart_rate ?? 0 ) );
			$time = 'health_connect' === $source ? ( $row->sample_utc ?? '' ) : ( $row->recorded_at ?? '' );
			if ( $bpm < 20 || $bpm > 250 || '' === $time ) continue;
			try {
				$timestamp = ( new \DateTimeImmutable( $time, $timezone ) )->getTimestamp();
			} catch ( \Exception $error ) {
				continue;
			}
			if ( $start && $timestamp < $start ) continue;
			if ( $end && $timestamp > $end ) continue;
			$samples[$timestamp] = array( 'timestamp' => $timestamp, 'bpm' => $bpm );
		}
		ksort( $samples, SORT_NUMERIC );
		return array_values( $samples );
	}

	/** Calculate durations only across nearby measured samples; never fill long gaps. */
	public static function analyze( $samples, $starts, $workout_duration_ms = null ) {
		$clean_starts = self::sanitize_starts( $starts );
		if ( is_wp_error( $clean_starts ) || ! $clean_starts ) return array();
		$zones = array();
		$labels = array( __( 'Warm Up', 'chriss-swim-training-progress-evaluation' ), __( 'Easy', 'chriss-swim-training-progress-evaluation' ), __( 'Aerobic', 'chriss-swim-training-progress-evaluation' ), __( 'Threshold', 'chriss-swim-training-progress-evaluation' ), __( 'Maximum', 'chriss-swim-training-progress-evaluation' ) );
		for ( $index = 0; $index < 5; $index++ ) {
			$zones[] = array( 'number' => $index + 1, 'label' => $labels[$index], 'min' => $clean_starts[$index], 'max' => isset( $clean_starts[$index + 1] ) ? $clean_starts[$index + 1] - 1 : null, 'duration_ms' => 0, 'percent' => 0.0 );
		}
		$valid = array();
		foreach ( (array) $samples as $sample ) {
			if ( ! is_array( $sample ) || ! isset( $sample['timestamp'], $sample['bpm'] ) ) continue;
			$timestamp = (int) $sample['timestamp'];
			$bpm = (int) $sample['bpm'];
			if ( $timestamp <= 0 || $bpm < 20 || $bpm > 250 ) continue;
			$valid[$timestamp] = array( 'timestamp' => $timestamp, 'bpm' => $bpm );
		}
		ksort( $valid, SORT_NUMERIC );
		$valid = array_values( $valid );
		$coverage_ms = 0;
		$below_ms = 0;
		$duration_limit = null !== $workout_duration_ms && (int) $workout_duration_ms > 0 ? (int) $workout_duration_ms : null;
		for ( $index = 0; $index < count( $valid ) - 1; $index++ ) {
			$current = $valid[$index];
			$next = $valid[$index + 1];
			$gap = $next['timestamp'] - $current['timestamp'];
			if ( $gap <= 0 || $gap > self::MAX_SAMPLE_GAP_SECONDS ) continue;
			$interval_ms = $gap * 1000;
			if ( null !== $duration_limit ) {
				$elapsed = ( $current['timestamp'] - $valid[0]['timestamp'] ) * 1000;
				$interval_ms = min( $interval_ms, max( 0, $duration_limit - $elapsed ) );
			}
			if ( $interval_ms <= 0 ) continue;
			$coverage_ms += $interval_ms;
			if ( $current['bpm'] < $clean_starts[0] ) {
				$below_ms += $interval_ms;
				continue;
			}
			for ( $zone_index = 4; $zone_index >= 0; $zone_index-- ) {
				if ( $current['bpm'] >= $clean_starts[$zone_index] ) {
					$zones[$zone_index]['duration_ms'] += $interval_ms;
					break;
				}
			}
		}
		foreach ( $zones as &$zone ) $zone['percent'] = $coverage_ms ? ( $zone['duration_ms'] / $coverage_ms ) * 100 : 0.0;
		unset( $zone );
		return array(
			'zones' => $zones,
			'below_zone_one_ms' => $below_ms,
			'below_zone_one_percent' => $coverage_ms ? ( $below_ms / $coverage_ms ) * 100 : 0.0,
			'coverage_ms' => $coverage_ms,
			'coverage_percent' => $duration_limit ? min( 100.0, ( $coverage_ms / $duration_limit ) * 100 ) : null,
			'unmeasured_ms' => $duration_limit ? max( 0, $duration_limit - $coverage_ms ) : null,
			'sample_count' => count( $valid ),
		);
	}
}
