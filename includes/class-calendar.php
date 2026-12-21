<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-land-activity.php';

/**
 * Reusable calendar data service built from existing normalized workout/event data.
 *
 * This class does not persist calendar records and has no presentation-layer
 * dependencies. Ownership remains enforced by the underlying user-scoped
 * Workout and Event services.
 */
final class Calendar {
	/**
	 * Return the swimmer's configured first day of the calendar week.
	 *
	 * Stored as user metadata so the preference remains swimmer-specific without
	 * adding plugin schema. Invalid or unset legacy values safely use Sunday.
	 */
	public static function first_day_for_user( $user_id ) {
		$value = sanitize_key( (string) get_user_meta( absint( $user_id ), 'swimlog_calendar_first_day', true ) );
		return in_array( $value, array( 'saturday', 'sunday', 'monday' ), true ) ? $value : 'sunday';
	}

	/**
	 * Build calendar data for one swimmer and inclusive YYYY-MM-DD boundaries.
	 *
	 * @return array|\WP_Error
	 */
	public static function for_user( $user_id, $start, $end, $include_land = false ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return new \WP_Error(
				'swimlog_calendar_user',
				__( 'A swimmer is required for calendar data.', 'chriss-swim-training-progress-evaluation' )
			);
		}

		$range = self::normalize_range( $start, $end );
		if ( is_wp_error( $range ) ) return $range;

		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';

		$workouts = Workout::range_for_user(
			$user_id,
			$range['start_datetime'],
			$range['end_exclusive_datetime'],
            $include_land
		);
		$events = Event::range_for_user(
			$user_id,
			$range['start'],
			$range['end_exclusive']
		);
		$planned_workouts = Planned_Workout::range_for_user(
			$user_id,
			$range['start'],
			$range['end_exclusive']
		);
		$goal_markers = Swim_Goals::calendar_markers( $user_id, $range['start'], $range['end'] );

		// One owner-scoped query for all personal-best workouts in this range.
		global $wpdb;
		$pb_table = Database::table( 'performances' );
		$workout_ids = array_values( array_filter( array_map( 'absint', wp_list_pluck( (array) $workouts, 'id' ) ) ) );
		$pb_ids = array();
		if ( $workout_ids ) {
			// Current PBs are bounded by the supported distance/course/stroke combinations.
			// Read this owner-indexed set once and intersect in PHP rather than building
			// a variable SQL placeholder list for the displayed calendar range.
			$owner_pb_ids = array_map( 'intval', Database::read( 'get_col', $wpdb->prepare(
				'SELECT DISTINCT workout_id FROM %i WHERE user_id = %d AND is_personal_best = 1',
				$pb_table,
				$user_id
			) ) );
			$pb_ids = array_values( array_intersect( $owner_pb_ids, $workout_ids ) );
		}
		foreach ( (array) $workouts as $workout ) {
			$workout->has_personal_best = in_array( absint( $workout->id ), $pb_ids, true );
		}
		return self::assemble_rows( $range, $workouts, $events, self::first_day_for_user( $user_id ), $planned_workouts, $goal_markers, $user_id );
	}

	/**
	 * Convert already-scoped service rows into the stable calendar data model.
	 *
	 * Kept public so other plugin layers and focused regression tests can reuse
	 * the exact same normalization without performing additional database reads.
	 */
	public static function assemble_rows( $range, $workouts, $events, $first_day = 'sunday', $planned_workouts = array(), $goal_markers = array(), $owner_id = 0 ) {
		$workout_rows = array();
		foreach ( (array) $workouts as $workout ) {
			$workout_rows[] = self::workout_row( $workout );
		}

		$event_rows = array();
		foreach ( (array) $events as $event ) {
			$event_rows[] = self::event_row( $event );
		}

		$workouts_by_id = array();
		foreach ( (array) $workouts as $workout ) $workouts_by_id[ absint( $workout->id ?? 0 ) ] = $workout;
		$planned_rows = array();
		foreach ( (array) $planned_workouts as $planned_workout ) {
			$row = self::planned_workout_row( $planned_workout );
			$matched = ! empty( $row['completed_workout_id'] ) && isset( $workouts_by_id[ $row['completed_workout_id'] ] ) ? $workouts_by_id[ $row['completed_workout_id'] ] : null;
			$row['comparison'] = self::planned_actual_comparison( $planned_workout, $matched );
			$planned_rows[] = $row;
		}

		// A recorded workout is matched only when an owner-scoped planned workout
		// explicitly references it. Do not infer matches from dates or distances.
		$matched_workout_ids = array();
		foreach ( $planned_rows as $planned_row ) {
			if ( ! empty( $planned_row['completed_workout_id'] ) ) {
				$matched_workout_ids[ (int) $planned_row['completed_workout_id'] ] = true;
			}
		}
		foreach ( $workout_rows as &$workout_row ) {
			$workout_row['matched_to_plan'] = in_array( $workout_row['workout_type'], array( 'pool', 'open_water', 'indoor_rowing' ), true ) && isset( $matched_workout_ids[ $workout_row['id'] ] );
		}
		unset( $workout_row );

		$first_day = self::normalize_first_day( $first_day );
		return array(
			'range' => array(
				'start' => $range['start'],
				'end' => $range['end'],
				'timezone' => $range['timezone'],
				'first_day' => $first_day,
			),
			'workouts' => $workout_rows,
			'planned_workouts' => $planned_rows,
			'events' => $event_rows,
			'goals' => array_values( (array) $goal_markers ),
			'weeks' => self::weekly_summaries( $range, $workouts, $first_day, $planned_workouts, $owner_id ),
			'metric_metadata' => self::workout_metric_metadata(),
		);
	}

	/**
	 * Build consecutive week buckets for the requested range.
	 *
	 * Week boundaries honor the swimmer preference. Buckets may begin before or
	 * end after the requested range so month/week presentation can use natural
	 * calendar boundaries; only supplied workouts contribute to totals.
	 */
	public static function weekly_summaries( $range, $workouts, $first_day = 'sunday', $planned_workouts = array(), $owner_id = 0 ) {
        if ( absint( $owner_id ) ) $workouts = Workout_Reconciliation::filter_non_preferred_rows( $owner_id, $workouts );
		$timezone = new \DateTimeZone( (string) $range['timezone'] );
		$first_day = self::normalize_first_day( $first_day );
		$range_start = self::parse_date( $range['start'], $timezone );
		$range_end = self::parse_date( $range['end'], $timezone );
		if ( ! $range_start || ! $range_end || $range_end < $range_start ) return array();

		$week_start = self::week_start_for_date( $range_start, $first_day );
		$last_week_start = self::week_start_for_date( $range_end, $first_day );
		$buckets = array();
		for ( $cursor = $week_start; $cursor <= $last_week_start; $cursor = $cursor->modify( '+7 days' ) ) {
			$key = $cursor->format( 'Y-m-d' );
			$buckets[ $key ] = array(
				'start' => $key,
				'end' => $cursor->modify( '+6 days' )->format( 'Y-m-d' ),
				'rows' => array(),
				'plans' => array(),
			);
		}

		foreach ( (array) $planned_workouts as $plan ) {
			$date = self::parse_date( (string) ( $plan->planned_date ?? '' ), $timezone );
			if ( ! $date ) continue;
			$key = self::week_start_for_date( $date, $first_day )->format( 'Y-m-d' );
			if ( isset( $buckets[ $key ] ) ) $buckets[ $key ]['plans'][] = $plan;
		}

		foreach ( (array) $workouts as $workout ) {
			$start = trim( (string) ( $workout->workout_start ?? '' ) );
			if ( '' === $start ) continue;
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $start, $timezone );
			if ( false === $date ) continue;
			$key = self::week_start_for_date( $date, $first_day )->format( 'Y-m-d' );
			if ( isset( $buckets[ $key ] ) ) $buckets[ $key ]['rows'][] = $workout;
		}

		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-training-trends.php';
		$weeks = array();
		foreach ( $buckets as $bucket ) {
			$summary = Training_Trends::summarize_workouts( $bucket['rows'] );
            $land = Land_Activity::distances( $bucket['rows'] );
			$planned_count = 0; $planned_distance = 0.0; $planned_duration = 0; $completed_planned_count = 0;
			foreach ( $bucket['plans'] as $plan ) {
				if ( 'cancelled' === (string) $plan->status ) continue;
				$planned_count++; if ( null !== $plan->planned_distance_m ) $planned_distance += (float) $plan->planned_distance_m; if ( null !== $plan->planned_duration_ms ) $planned_duration += (int) $plan->planned_duration_ms; if ( 'completed' === (string) $plan->status && ! empty( $plan->completed_workout_id ) ) $completed_planned_count++;
			}
			$weeks[] = array(
				'start' => $bucket['start'],
				'end' => $bucket['end'],
				'workout_count' => $summary['workout_count'],
				'distance_m' => $summary['distance_m'],
                'running_distance_m' => $land['running'], 'walking_distance_m' => $land['walking'], 'cycling_distance_m' => $land['cycling'] , 'hiking_distance_m' => $land['hiking'], 'indoor_rowing_distance_m' => $land['indoor_rowing'],
                'running_count' => $land['running_count'], 'walking_count' => $land['walking_count'], 'cycling_count' => $land['cycling_count'] , 'hiking_count' => $land['hiking_count'], 'indoor_rowing_count' => $land['indoor_rowing_count'],
                'running_distance_samples' => $land['running_known'], 'walking_distance_samples' => $land['walking_known'], 'cycling_distance_samples' => $land['cycling_known'] , 'hiking_distance_samples' => $land['hiking_known'], 'indoor_rowing_distance_samples' => $land['indoor_rowing_known'],
				'active_time_ms' => $summary['active_time_ms'],
				'pool_distance_m' => $summary['pool_distance_m'],
				'open_water_distance_m' => $summary['open_water_distance_m'],
				'pool_workouts' => $summary['pool_workouts'],
				'open_water_workouts' => $summary['open_water_workouts'],
				'planned_workout_count' => $planned_count,
				'planned_distance_m' => $planned_distance,
				'planned_duration_ms' => $planned_duration,
				'completed_planned_workout_count' => $completed_planned_count,
			);
		}
		return $weeks;
	}

	private static function planned_actual_comparison( $plan, $workout ) {
		if ( ! $workout || ! in_array( $workout->workout_type ?? 'pool', array( 'pool', 'open_water', 'indoor_rowing' ), true ) || ( $workout->workout_type ?? 'pool' ) !== ( $plan->workout_type ?? 'pool' ) ) return null;
		$actual_distance = null !== ( $workout->total_distance_m ?? null ) ? (float) $workout->total_distance_m : null;
		$planned_distance = null !== ( $plan->planned_distance_m ?? null ) ? (float) $plan->planned_distance_m : null;
		$actual_moving_duration = null !== ( $workout->moving_time_ms ?? null ) && (int) $workout->moving_time_ms > 0 ? (int) $workout->moving_time_ms : null;
		$actual_elapsed_duration = null !== ( $workout->elapsed_time_ms ?? null ) ? (int) $workout->elapsed_time_ms : null;
		$actual_duration_basis = null !== $actual_moving_duration ? 'moving_time' : ( null !== $actual_elapsed_duration ? 'elapsed_time' : null );
		$actual_duration = 'moving_time' === $actual_duration_basis ? $actual_moving_duration : $actual_elapsed_duration;
		$planned_duration = null !== ( $plan->planned_duration_ms ?? null ) ? (int) $plan->planned_duration_ms : null;
		$distance_difference = null !== $planned_distance && null !== $actual_distance ? $actual_distance - $planned_distance : null;
		$duration_difference = null !== $planned_duration && null !== $actual_duration ? $actual_duration - $planned_duration : null;
		$scheduled_start_difference = null;
		$planned_time = trim( (string) ( $plan->planned_start_time ?? '' ) );
		if ( preg_match( '/^\\d{2}:\\d{2}$/D', $planned_time ) ) $planned_time .= ':00';
		$planned_start = trim( (string) ( $plan->planned_date ?? '' ) . ' ' . $planned_time );
		$actual_start = trim( (string) ( $workout->workout_start ?? '' ) );
		if ( '' !== $planned_time && '' !== $actual_start ) {
			$timezone = wp_timezone();
			$planned_start_date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $planned_start, $timezone );
			$planned_errors = \DateTimeImmutable::getLastErrors();
			$actual_start_date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $actual_start, $timezone );
			$actual_errors = \DateTimeImmutable::getLastErrors();
			$planned_valid = false !== $planned_start_date && ( false === $planned_errors || ( 0 === $planned_errors['warning_count'] && 0 === $planned_errors['error_count'] ) ) && $planned_start_date->format( 'Y-m-d H:i:s' ) === $planned_start;
			$actual_valid = false !== $actual_start_date && ( false === $actual_errors || ( 0 === $actual_errors['warning_count'] && 0 === $actual_errors['error_count'] ) ) && $actual_start_date->format( 'Y-m-d H:i:s' ) === $actual_start;
			if ( $planned_valid && $actual_valid ) $scheduled_start_difference = $actual_start_date->getTimestamp() - $planned_start_date->getTimestamp();
		}
		$planned_pool_length = null !== ( $plan->pool_length_m ?? null ) ? (float) $plan->pool_length_m : null;
		$actual_pool_length = null !== ( $workout->pool_length_m ?? null ) ? (float) $workout->pool_length_m : null;
		$planned_course = '' !== (string) ( $plan->pool_course ?? '' ) ? (string) $plan->pool_course : null;
		$actual_course = '' !== (string) ( $workout->pool_length_unit ?? '' ) ? (string) $workout->pool_length_unit : null;
		$planned_stroke = '' !== (string) ( $plan->primary_stroke ?? '' ) ? strtoupper( (string) $plan->primary_stroke ) : null;
		$actual_stroke = '' !== (string) ( $workout->primary_stroke ?? '' ) ? strtoupper( (string) $workout->primary_stroke ) : null;
		return array(
			'actual_workout_id' => absint( $workout->id ?? 0 ),
			'planned_distance_m' => $planned_distance, 'actual_distance_m' => $actual_distance,
			'distance_difference_m' => $distance_difference,
			'distance_difference_percent' => null !== $distance_difference && $planned_distance > 0 ? ( $distance_difference / $planned_distance ) * 100 : null,
			'planned_duration_ms' => $planned_duration, 'actual_duration_ms' => $actual_duration,
			'actual_duration_basis' => $actual_duration_basis,
			'duration_difference_ms' => $duration_difference,
			'duration_difference_percent' => null !== $duration_difference && $planned_duration > 0 ? ( $duration_difference / $planned_duration ) * 100 : null,
			'scheduled_start_difference_seconds' => $scheduled_start_difference,
			'planned_pool_length_m' => $planned_pool_length, 'actual_pool_length_m' => $actual_pool_length,
			'pool_length_difference_m' => null !== $planned_pool_length && null !== $actual_pool_length ? $actual_pool_length - $planned_pool_length : null,
			'planned_pool_course' => $planned_course, 'actual_pool_course' => $actual_course,
			'pool_course_matches' => null !== $planned_course && null !== $actual_course ? strtolower( $planned_course ) === strtolower( $actual_course ) : null,
			'planned_primary_stroke' => $planned_stroke, 'actual_primary_stroke' => $actual_stroke,
			'primary_stroke_matches' => null !== $planned_stroke && null !== $actual_stroke ? $planned_stroke === $actual_stroke : null,
		);
	}

	private static function workout_metric_metadata() {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-training-trends.php';
		return Training_Trends::workout_metric_metadata();
	}

	private static function normalize_first_day( $first_day ) {
		$first_day = sanitize_key( (string) $first_day );
		return in_array( $first_day, array( 'saturday', 'sunday', 'monday' ), true ) ? $first_day : 'sunday';
	}

	private static function week_start_for_date( $date, $first_day ) {
		$target = array( 'sunday' => 0, 'monday' => 1, 'saturday' => 6 )[ $first_day ];
		$current = (int) $date->format( 'w' );
		$days_back = ( $current - $target + 7 ) % 7;
		return $date->modify( '-' . $days_back . ' days' )->setTime( 0, 0, 0 );
	}

	private static function normalize_range( $start, $end ) {
		$timezone = wp_timezone();
		$start_date = self::parse_date( $start, $timezone );
		$end_date = self::parse_date( $end, $timezone );
		if ( ! $start_date || ! $end_date ) {
			return new \WP_Error(
				'swimlog_calendar_date',
				__( 'Calendar start and end must be valid dates in YYYY-MM-DD format.', 'chriss-swim-training-progress-evaluation' )
			);
		}
		if ( $end_date < $start_date ) {
			return new \WP_Error(
				'swimlog_calendar_range',
				__( 'Calendar end date cannot be before the start date.', 'chriss-swim-training-progress-evaluation' )
			);
		}
		$end_exclusive = $end_date->modify( '+1 day' );
		return array(
			'start' => $start_date->format( 'Y-m-d' ),
			'end' => $end_date->format( 'Y-m-d' ),
			'end_exclusive' => $end_exclusive->format( 'Y-m-d' ),
			'start_datetime' => $start_date->format( 'Y-m-d 00:00:00' ),
			'end_exclusive_datetime' => $end_exclusive->format( 'Y-m-d 00:00:00' ),
			'timezone' => $timezone->getName(),
		);
	}

	private static function parse_date( $value, $timezone ) {
		$value = trim( (string) $value );
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timezone );
		$errors = \DateTimeImmutable::getLastErrors();
		if ( false === $date ) return false;
		if ( false !== $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) return false;
		return $date->format( 'Y-m-d' ) === $value ? $date : false;
	}

	private static function workout_row( $workout ) {
		return array(
			'id' => absint( $workout->id ?? 0 ),
			'kind' => 'workout',
			'has_personal_best' => 'pool' === ( $workout->workout_type ?? 'pool' ) && ! empty( $workout->has_personal_best ),
			'workout_type' => (string) ( $workout->workout_type ?? 'pool' ),
            'activity_environment' => $workout->activity_environment ?? null,
			'workout_start' => (string) ( $workout->workout_start ?? '' ),
			'workout_end' => null !== ( $workout->workout_end ?? null ) ? (string) $workout->workout_end : null,
			'location' => null !== ( $workout->location_name ?? null ) ? (string) $workout->location_name : null,
			'total_distance_m' => null !== ( $workout->total_distance_m ?? null ) ? (float) $workout->total_distance_m : null,
			'original_distance' => null !== ( $workout->original_distance ?? null ) ? (float) $workout->original_distance : null,
			'original_distance_unit' => null !== ( $workout->original_distance_unit ?? null ) ? (string) $workout->original_distance_unit : null,
			'elapsed_time_ms' => null !== ( $workout->elapsed_time_ms ?? null ) ? (int) $workout->elapsed_time_ms : null,
			'moving_time_ms' => null !== ( $workout->moving_time_ms ?? null ) ? (int) $workout->moving_time_ms : null,
			'pool_length_m' => null !== ( $workout->pool_length_m ?? null ) ? (float) $workout->pool_length_m : null,
			'original_pool_length' => null !== ( $workout->original_pool_length ?? null ) ? (float) $workout->original_pool_length : null,
			'pool_length_unit' => null !== ( $workout->pool_length_unit ?? null ) ? (string) $workout->pool_length_unit : null,
			'primary_stroke' => null !== ( $workout->primary_stroke ?? null ) ? (string) $workout->primary_stroke : null,
		);
	}

	private static function planned_workout_row( $plan ) {
		return array(
			'id' => absint( $plan->id ?? 0 ),
			'kind' => 'planned_workout',
			'planned_date' => (string) ( $plan->planned_date ?? '' ),
			'planned_start_time' => null !== ( $plan->planned_start_time ?? null ) ? (string) $plan->planned_start_time : null,
			'title' => (string) ( $plan->title ?? '' ),
			'workout_type' => in_array( $plan->workout_type ?? '', array( 'pool', 'open_water', 'indoor_rowing' ), true ) ? (string) $plan->workout_type : 'pool',
			'planned_distance_m' => null !== ( $plan->planned_distance_m ?? null ) ? (float) $plan->planned_distance_m : null,
			'planned_duration_ms' => null !== ( $plan->planned_duration_ms ?? null ) ? (int) $plan->planned_duration_ms : null,
			'pool_length_m' => null !== ( $plan->pool_length_m ?? null ) ? (float) $plan->pool_length_m : null,
			'pool_course' => null !== ( $plan->pool_course ?? null ) ? (string) $plan->pool_course : null,
			'primary_stroke' => null !== ( $plan->primary_stroke ?? null ) ? (string) $plan->primary_stroke : null,
			'workout_instructions' => (string) ( $plan->workout_instructions ?? '' ),
			'status' => (string) ( $plan->status ?? 'planned' ),
			'completed_workout_id' => null !== ( $plan->completed_workout_id ?? null ) ? absint( $plan->completed_workout_id ) : null,
		);
	}

	private static function event_row( $event ) {
		return array(
			'id' => absint( $event->id ?? 0 ),
			'kind' => 'event',
			'event_name' => (string) ( $event->event_name ?? '' ),
			'event_date' => (string) ( $event->event_date ?? '' ),
			'event_time' => null !== ( $event->event_time ?? null ) ? (string) $event->event_time : null,
			'location' => null !== ( $event->location_name ?? null ) ? (string) $event->location_name : null,
			'distance_value' => null !== ( $event->distance_value ?? null ) ? (int) $event->distance_value : null,
			'course_unit' => null !== ( $event->course_unit ?? null ) ? (string) $event->course_unit : null,
			'stroke' => null !== ( $event->stroke ?? null ) ? (string) $event->stroke : null,
		);
	}
}

