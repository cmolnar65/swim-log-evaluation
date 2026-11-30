<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Derived pool performance and efficiency analytics.
 *
 * Analytics are calculated from normalized active lengths. Missing timing or
 * stroke-count data stays missing; this class never manufactures source data.
 */
final class Pool_Analytics {
	const DEFAULT_LOOKBACK_MONTHS = 6;
	const MAX_LOOKBACK_MONTHS = 24;
	const STROKES = array( 'FR', 'BR', 'BACK', 'FLY', 'MIXED', 'UNKNOWN' );

	public static function for_user( $user_id, $filters = array() ) {
		global $wpdb;
		$user_id = absint( $user_id );
		$course = sanitize_key( $filters['course'] ?? 'm' );
		if ( ! in_array( $course, array( 'm', 'yd' ), true ) ) $course = 'm';
		$stroke = strtoupper( sanitize_key( $filters['stroke'] ?? '' ) );
		if ( ! in_array( $stroke, self::STROKES, true ) ) $stroke = '';
		$months = max( 1, min( self::MAX_LOOKBACK_MONTHS, (int) ( $filters['months'] ?? self::DEFAULT_LOOKBACK_MONTHS ) ) );

		$timezone = wp_timezone();
		$end = new \DateTimeImmutable( 'now', $timezone );
		$start = $end->modify( '-' . $months . ' months' );
		$workouts = Database::table( 'workouts' );
		$lengths = Database::table( 'lengths' );

		if ( '' !== $stroke ) {
			$rows = Database::read( 'get_results', 
				$wpdb->prepare(
					"SELECT w.id workout_id,w.workout_start,w.pool_length_unit,w.original_pool_length,w.pool_length_m,
						n.sequence_no,n.distance_m,n.elapsed_time_ms,n.stroke,n.stroke_count,n.length_type
					FROM %i w
					INNER JOIN %i n ON n.workout_id=w.id
					WHERE w.user_id=%d
						AND w.workout_type='pool'
						AND w.pool_length_unit=%s
						AND w.workout_start >= %s
						AND w.workout_start <= %s
						AND n.length_type='active'
						AND n.distance_m>0
						AND n.stroke=%s
						AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b))
					ORDER BY w.workout_start ASC,w.id ASC,n.sequence_no ASC",$workouts, $lengths, 
					$user_id,
					$course,
					$start->format( 'Y-m-d H:i:s' ),
					$end->format( 'Y-m-d H:i:s' ),
					$stroke, Database::table( 'workout_reconciliations' ), 'linked'
				)
			);
		} else {
			$rows = Database::read( 'get_results', 
				$wpdb->prepare(
					"SELECT w.id workout_id,w.workout_start,w.pool_length_unit,w.original_pool_length,w.pool_length_m,
						n.sequence_no,n.distance_m,n.elapsed_time_ms,n.stroke,n.stroke_count,n.length_type
					FROM %i w
					INNER JOIN %i n ON n.workout_id=w.id
					WHERE w.user_id=%d
						AND w.workout_type='pool'
						AND w.pool_length_unit=%s
						AND w.workout_start >= %s
						AND w.workout_start <= %s
						AND n.length_type='active'
						AND n.distance_m>0
						AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b))
					ORDER BY w.workout_start ASC,w.id ASC,n.sequence_no ASC",$workouts, $lengths, 
					$user_id,
					$course,
					$start->format( 'Y-m-d H:i:s' ),
					$end->format( 'Y-m-d H:i:s' ), Database::table( 'workout_reconciliations' ), 'linked'
				)
			);
		}

		return array(
			'filters' => array(
				'course' => $course,
				'stroke' => $stroke,
				'months' => $months,
				'start' => $start->format( 'Y-m-d H:i:s' ),
				'end' => $end->format( 'Y-m-d H:i:s' ),
			),
			'groups' => self::aggregate_rows( $rows ),
			'repeat_trends' => self::aggregate_repetition_rows( $rows, array( 'start' => $start->format( 'Y-m-d H:i:s' ), 'end' => $end->format( 'Y-m-d H:i:s' ) ) ),
			'source_row_count' => count( $rows ),
		);
	}

	/**
	 * Summarize like-for-like repeat lengths and adjacent-month changes.
	 *
	 * A repetition is an active length with an owner workout, measured course,
	 * measured pool length, positive measured length distance, and one known
	 * stroke. Pace metrics additionally require positive recorded timing and at
	 * least two comparable timed lengths in the same workout.
	 */
	public static function aggregate_repetition_rows( $rows, $window = array() ) {
		$groups = array();
		$excluded = array(
			'inactive_length' => 0,
			'missing_workout' => 0,
			'invalid_course' => 0,
			'missing_pool_length' => 0,
			'missing_stroke' => 0,
			'unknown_stroke' => 0,
			'mixed_stroke' => 0,
			'invalid_repeat_distance' => 0,
			'missing_month' => 0,
			'untimed_repetition' => 0,
			'missing_stroke_count' => 0,
			'single_timed_repeat_workout' => 0,
		);
		$start = trim( (string) ( $window['start'] ?? '' ) );
		$end = trim( (string) ( $window['end'] ?? '' ) );
		$utc = new \DateTimeZone( 'UTC' );

		foreach ( (array) $rows as $row ) {
			if ( 'active' !== (string) ( $row->length_type ?? 'active' ) ) { $excluded['inactive_length']++; continue; }
			$workout_id = absint( $row->workout_id ?? 0 );
			if ( ! $workout_id ) { $excluded['missing_workout']++; continue; }
			$course = (string) ( $row->pool_length_unit ?? '' );
			if ( ! in_array( $course, array( 'm', 'yd' ), true ) ) { $excluded['invalid_course']++; continue; }
			$pool_native = (float) ( $row->original_pool_length ?? 0 );
			if ( $pool_native <= 0 ) {
				$pool_m = (float) ( $row->pool_length_m ?? 0 );
				$pool_native = 'yd' === $course ? $pool_m / 0.9144 : $pool_m;
			}
			if ( $pool_native <= 0 ) { $excluded['missing_pool_length']++; continue; }
			$stroke = strtoupper( trim( (string) ( $row->stroke ?? '' ) ) );
			if ( '' === $stroke ) { $excluded['missing_stroke']++; continue; }
			if ( 'UNKNOWN' === $stroke ) { $excluded['unknown_stroke']++; continue; }
			if ( 'MIXED' === $stroke ) { $excluded['mixed_stroke']++; continue; }
			if ( ! in_array( $stroke, array( 'FR', 'BR', 'BACK', 'FLY' ), true ) ) { $excluded['unknown_stroke']++; continue; }
			$distance_m = (float) ( $row->distance_m ?? 0 );
			if ( $distance_m <= 0 ) { $excluded['invalid_repeat_distance']++; continue; }
			$repeat_distance = 'yd' === $course ? $distance_m / 0.9144 : $distance_m;
			$pool_native = round( $pool_native, 3 );
			$repeat_distance = round( $repeat_distance, 3 );
			$month = substr( (string) ( $row->workout_start ?? '' ), 0, 7 );
			if ( ! preg_match( '/^\\d{4}-(?:0[1-9]|1[0-2])$/D', $month ) ) { $excluded['missing_month']++; continue; }

			$month_date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01', $utc );
			$month_start = $month_date ? $month_date->format( 'Y-m-d 00:00:00' ) : '';
			$next_month_start = $month_date ? $month_date->modify( '+1 month' )->format( 'Y-m-d 00:00:00' ) : '';
			$month_end_date = $month_date ? new \DateTimeImmutable( $next_month_start, $utc ) : null;
			$month_end = $month_end_date ? $month_end_date->modify( '-1 second' )->format( 'Y-m-d H:i:s' ) : '';
			$full_month = '' === $start || '' === $end || ( $month_start >= $start && $month_end <= $end );

			$key = $course . '|' . number_format( $pool_native, 3, '.', '' ) . '|' . number_format( $repeat_distance, 3, '.', '' ) . '|' . $stroke;
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array( 'course_unit' => $course, 'pool_length' => $pool_native, 'repeat_distance' => $repeat_distance, 'stroke' => $stroke, 'months' => array() );
			}
			if ( ! isset( $groups[ $key ]['months'][ $month ] ) ) {
				$groups[ $key ]['months'][ $month ] = array( 'full_month' => $full_month, 'workouts' => array() );
			}
			if ( ! isset( $groups[ $key ]['months'][ $month ]['workouts'][ $workout_id ] ) ) {
				$groups[ $key ]['months'][ $month ]['workouts'][ $workout_id ] = array(
					'timed_repetitions' => 0, 'pace_sum' => 0.0, 'pace_sum_squares' => 0.0,
					'elapsed_ms' => 0, 'timed_distance' => 0.0,
					'stroke_count_sum' => 0.0, 'stroke_count_samples' => 0,
				);
			}
			$bucket =& $groups[ $key ]['months'][ $month ]['workouts'][ $workout_id ];
			$elapsed = null !== ( $row->elapsed_time_ms ?? null ) ? (int) $row->elapsed_time_ms : 0;
			if ( $elapsed > 0 ) {
				$pace = $elapsed / ( $repeat_distance / 100 );
				$bucket['timed_repetitions']++;
				$bucket['pace_sum'] += $pace;
				$bucket['pace_sum_squares'] += $pace * $pace;
				$bucket['elapsed_ms'] += $elapsed;
				$bucket['timed_distance'] += $repeat_distance;
			} else {
				$excluded['untimed_repetition']++;
			}
			$count = $row->stroke_count ?? null;
			if ( null !== $count && '' !== $count && is_numeric( $count ) && (float) $count >= 0 ) {
				$bucket['stroke_count_sum'] += (float) $count;
				$bucket['stroke_count_samples']++;
			} else {
				$excluded['missing_stroke_count']++;
			}
			unset( $bucket );
		}

		$out = array();
		foreach ( $groups as $group ) {
			ksort( $group['months'] );
			$months = array();
			foreach ( $group['months'] as $month => $month_data ) {
				$repeat_workouts = 0;
				$timed_repetitions = 0;
				$elapsed_ms = 0;
				$timed_distance = 0.0;
				$workout_cv_sum = 0.0;
				$workout_cv_count = 0;
				$stroke_sum = 0.0;
				$stroke_samples = 0;
				$stroke_workouts = 0;
				foreach ( $month_data['workouts'] as $workout ) {
					if ( $workout['stroke_count_samples'] > 0 ) {
						$stroke_sum += $workout['stroke_count_sum'];
						$stroke_samples += $workout['stroke_count_samples'];
						$stroke_workouts++;
					}
					if ( $workout['timed_repetitions'] < 2 ) {
						if ( 1 === $workout['timed_repetitions'] ) $excluded['single_timed_repeat_workout']++;
						continue;
					}
					$repeat_workouts++;
					$timed_repetitions += $workout['timed_repetitions'];
					$elapsed_ms += $workout['elapsed_ms'];
					$timed_distance += $workout['timed_distance'];
					$mean_pace = $workout['pace_sum'] / $workout['timed_repetitions'];
					$variance = max( 0.0, ( $workout['pace_sum_squares'] / $workout['timed_repetitions'] ) - ( $mean_pace * $mean_pace ) );
					if ( $mean_pace > 0 ) {
						$workout_cv_sum += ( sqrt( $variance ) / $mean_pace ) * 100;
						$workout_cv_count++;
					}
				}
				$months[ $month ] = array(
					'month' => $month,
					'full_month' => $month_data['full_month'],
					'repeat_workout_count' => $repeat_workouts,
					'timed_repetition_count' => $timed_repetitions,
					'avg_pace_100_ms' => $timed_distance > 0 ? (int) round( $elapsed_ms / ( $timed_distance / 100 ) ) : null,
					'avg_workout_pace_cv' => $workout_cv_count ? $workout_cv_sum / $workout_cv_count : null,
					'stroke_count_workout_count' => $stroke_workouts,
					'stroke_count_samples' => $stroke_samples,
					'avg_stroke_count' => $stroke_samples ? $stroke_sum / $stroke_samples : null,
				);
			}

			foreach ( $months as $month => &$current ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01', $utc );
				$previous_month = $date ? $date->modify( '-1 month' )->format( 'Y-m' ) : '';
				$previous = $months[ $previous_month ] ?? null;
				$current['previous_month'] = null;
				$current['pace_change_ms'] = null;
				$current['pace_change_percent'] = null;
				$current['pace_cv_change_percentage_points'] = null;
				$current['stroke_count_change'] = null;
				if ( $previous && $current['full_month'] && $previous['full_month'] ) {
					$current['previous_month'] = $previous_month;
					if ( null !== $current['avg_pace_100_ms'] && null !== $previous['avg_pace_100_ms'] && $previous['avg_pace_100_ms'] > 0 ) {
						$current['pace_change_ms'] = $current['avg_pace_100_ms'] - $previous['avg_pace_100_ms'];
						$current['pace_change_percent'] = ( $current['pace_change_ms'] / $previous['avg_pace_100_ms'] ) * 100;
					}
					if ( null !== $current['avg_workout_pace_cv'] && null !== $previous['avg_workout_pace_cv'] ) $current['pace_cv_change_percentage_points'] = $current['avg_workout_pace_cv'] - $previous['avg_workout_pace_cv'];
					if ( null !== $current['avg_stroke_count'] && null !== $previous['avg_stroke_count'] ) $current['stroke_count_change'] = $current['avg_stroke_count'] - $previous['avg_stroke_count'];
				}
				$current['full_month'] = (bool) $current['full_month'];
				$out[] = array_merge(
					array( 'course_unit' => $group['course_unit'], 'pool_length' => $group['pool_length'], 'repeat_distance' => $group['repeat_distance'], 'stroke' => $group['stroke'] ),
					$current
				);
			}
			unset( $current );
		}
		usort( $out, static function ( $a, $b ) {
			return strcmp( $a['month'], $b['month'] )
				?: strcmp( $a['course_unit'], $b['course_unit'] )
				?: ( $a['pool_length'] <=> $b['pool_length'] )
				?: ( $a['repeat_distance'] <=> $b['repeat_distance'] )
				?: strcmp( $a['stroke'], $b['stroke'] );
		} );
		return array( 'rows' => $out, 'excluded' => $excluded );
	}

	/**
	 * Aggregate normalized active-length rows.
	 *
	 * Kept public so the metric rules can be regression-tested without a
	 * WordPress database fixture.
	 */
	public static function aggregate_rows( $rows ) {
		$groups = array();
		foreach ( (array) $rows as $row ) {
			if ( 'active' !== (string) ( $row->length_type ?? 'active' ) ) continue;
			$course = (string) ( $row->pool_length_unit ?? '' );
			if ( ! in_array( $course, array( 'm', 'yd' ), true ) ) continue;
			$distance_m = (float) ( $row->distance_m ?? 0 );
			if ( $distance_m <= 0 ) continue;

			$native_distance = 'yd' === $course ? $distance_m / 0.9144 : $distance_m;
			$pool_native = (float) ( $row->original_pool_length ?? 0 );
			if ( $pool_native <= 0 ) {
				$pool_m = (float) ( $row->pool_length_m ?? 0 );
				$pool_native = 'yd' === $course ? $pool_m / 0.9144 : $pool_m;
			}
			if ( $pool_native <= 0 ) $pool_native = $native_distance;
			$pool_native = round( $pool_native, 3 );
			$stroke = strtoupper( trim( (string) ( $row->stroke ?? '' ) ) );
			if ( ! in_array( $stroke, self::STROKES, true ) ) $stroke = 'UNKNOWN';

			$key = $course . '|' . number_format( $pool_native, 3, '.', '' ) . '|' . $stroke;
			if ( ! isset( $groups[ $key ] ) ) $groups[ $key ] = self::new_bucket( $course, $pool_native, $stroke );
			self::add_row( $groups[ $key ], $row, $native_distance );

			$month = substr( (string) ( $row->workout_start ?? '' ), 0, 7 );
			if ( preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
				if ( ! isset( $groups[ $key ]['months'][ $month ] ) ) $groups[ $key ]['months'][ $month ] = self::new_bucket( $course, $pool_native, $stroke );
				self::add_row( $groups[ $key ]['months'][ $month ], $row, $native_distance );
			}
		}

		$out = array();
		foreach ( $groups as $group ) {
			$months = array();
			ksort( $group['months'] );
			foreach ( $group['months'] as $month => $bucket ) {
				$final = self::finalize_bucket( $bucket );
				$final['month'] = $month;
				$months[] = $final;
			}
			$group['months'] = array();
			$final = self::finalize_bucket( $group );
			$final['months'] = $months;
			$out[] = $final;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$course = strcmp( $a['course_unit'], $b['course_unit'] );
				if ( 0 !== $course ) return $course;
				if ( $a['pool_length'] !== $b['pool_length'] ) return $a['pool_length'] <=> $b['pool_length'];
				return strcmp( $a['stroke'], $b['stroke'] );
			}
		);
		return $out;
	}

	private static function new_bucket( $course, $pool_length, $stroke ) {
		return array(
			'course_unit' => $course,
			'pool_length' => (float) $pool_length,
			'stroke' => $stroke,
			'active_lengths' => 0,
			'distance_native' => 0.0,
			'timed_lengths' => 0,
			'timed_distance_native' => 0.0,
			'total_elapsed_ms' => 0,
			'best_pace_100_ms' => null,
			'pace_sum' => 0.0,
			'pace_sum_squares' => 0.0,
			'pace_samples' => 0,
			'stroke_count_sum' => 0.0,
			'stroke_count_lengths' => 0,
			'normalized_stroke_sum' => 0.0,
			'swolf_sum' => 0.0,
			'swolf_lengths' => 0,
			'workouts' => array(),
			'months' => array(),
		);
	}

	private static function add_row( &$bucket, $row, $native_distance ) {
		$bucket['active_lengths']++;
		$bucket['distance_native'] += $native_distance;
		$workout_id = absint( $row->workout_id ?? 0 );
		if ( $workout_id ) $bucket['workouts'][ $workout_id ] = true;

		$elapsed = null !== ( $row->elapsed_time_ms ?? null ) ? (int) $row->elapsed_time_ms : 0;
		$pace = null;
		if ( $elapsed > 0 && $native_distance > 0 ) {
			$pace = $elapsed / ( $native_distance / 100 );
			$bucket['timed_lengths']++;
			$bucket['timed_distance_native'] += $native_distance;
			$bucket['total_elapsed_ms'] += $elapsed;
			$bucket['pace_sum'] += $pace;
			$bucket['pace_sum_squares'] += $pace * $pace;
			$bucket['pace_samples']++;
			if ( null === $bucket['best_pace_100_ms'] || $pace < $bucket['best_pace_100_ms'] ) $bucket['best_pace_100_ms'] = $pace;
		}

		$stroke_count = $row->stroke_count ?? null;
		if ( null !== $stroke_count && '' !== $stroke_count && is_numeric( $stroke_count ) && (float) $stroke_count >= 0 ) {
			$stroke_count = (float) $stroke_count;
			$bucket['stroke_count_sum'] += $stroke_count;
			$bucket['stroke_count_lengths']++;
			if ( $native_distance > 0 ) $bucket['normalized_stroke_sum'] += $stroke_count / ( $native_distance / 25 );
			if ( null !== $pace && $elapsed > 0 ) {
				$bucket['swolf_sum'] += ( $elapsed / 1000 ) + $stroke_count;
				$bucket['swolf_lengths']++;
			}
		}
	}

	private static function finalize_bucket( $bucket ) {
		$pace_mean = $bucket['pace_samples'] ? $bucket['pace_sum'] / $bucket['pace_samples'] : null;
		$variance = null;
		if ( $bucket['pace_samples'] >= 2 && $pace_mean > 0 ) {
			$variance = max( 0.0, ( $bucket['pace_sum_squares'] / $bucket['pace_samples'] ) - ( $pace_mean * $pace_mean ) );
		}
		return array(
			'course_unit' => $bucket['course_unit'],
			'pool_length' => $bucket['pool_length'],
			'stroke' => $bucket['stroke'],
			'workout_count' => count( $bucket['workouts'] ),
			'active_lengths' => $bucket['active_lengths'],
			'distance_native' => round( $bucket['distance_native'], 3 ),
			'timed_lengths' => $bucket['timed_lengths'],
			'avg_pace_100_ms' => $bucket['timed_distance_native'] > 0 ? (int) round( $bucket['total_elapsed_ms'] / ( $bucket['timed_distance_native'] / 100 ) ) : null,
			'best_pace_100_ms' => null !== $bucket['best_pace_100_ms'] ? (int) round( $bucket['best_pace_100_ms'] ) : null,
			'pace_consistency_cv' => null !== $variance ? ( sqrt( $variance ) / $pace_mean ) * 100 : null,
			'stroke_count_lengths' => $bucket['stroke_count_lengths'],
			'stroke_count_coverage_percent' => $bucket['active_lengths'] ? ( $bucket['stroke_count_lengths'] / $bucket['active_lengths'] ) * 100 : 0.0,
			'avg_stroke_count' => $bucket['stroke_count_lengths'] ? $bucket['stroke_count_sum'] / $bucket['stroke_count_lengths'] : null,
			'normalized_strokes_per_25' => $bucket['stroke_count_lengths'] ? $bucket['normalized_stroke_sum'] / $bucket['stroke_count_lengths'] : null,
			'swolf_lengths' => $bucket['swolf_lengths'],
			'avg_swolf' => $bucket['swolf_lengths'] ? $bucket['swolf_sum'] / $bucket['swolf_lengths'] : null,
			'metric_metadata' => array(
				'avg_pace_100_ms' => array( 'unit' => 'ms/100 native units', 'provenance' => 'derived', 'source' => 'recorded active-length timing and distance' ),
				'best_pace_100_ms' => array( 'unit' => 'ms/100 native units', 'provenance' => 'derived', 'source' => 'fastest recorded active-length pace' ),
				'pace_consistency_cv' => array( 'unit' => 'percent', 'provenance' => 'derived', 'source' => 'population coefficient of variation of recorded active-length pace' ),
				'avg_stroke_count' => array( 'unit' => 'strokes/recorded length', 'provenance' => 'derived', 'source' => 'recorded per-length stroke counts only' ),
				'normalized_strokes_per_25' => array( 'unit' => 'strokes/25 native units', 'provenance' => 'derived', 'source' => 'recorded stroke count normalized by recorded length distance' ),
				'avg_swolf' => array( 'unit' => 'seconds plus strokes', 'provenance' => 'derived', 'source' => 'recorded elapsed seconds plus recorded stroke count on the same active length' ),
			),
		);
	}
}

