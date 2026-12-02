<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Private swim goals evaluated against the swimmer's recorded history. */
final class Swim_Goals {
	const SINGLE = 'single_performance';
	const PERIOD = 'period_distance';
	const SINGLE_WORKOUT = 'single_workout_distance';
	const MONTHLY_DISTANCE = 'monthly_distance';
	const WEEKLY_FREQUENCY = 'weekly_frequency';
	const PB_IMPROVEMENT = 'pb_improvement';
	const PERIOD_DURATION = 'period_duration';
	const SINGLE_DURATION = 'single_duration';
	const PERIOD_COUNT = 'period_count';
	const SINGLE_WORKOUT_PB = 'single_workout_pb';
	const YARDS_TO_METERS = 0.9144;

	public static function create( $user_id, $input ) {
		$user_id = absint( $user_id );
		if ( ! $user_id || ! get_user_by( 'id', $user_id ) ) return new \WP_Error( 'swimlog_goal_user', __( 'Select a valid swimmer.', 'chriss-swim-training-progress-evaluation' ) );
		$goal = self::normalize_input( $input );
		if ( is_wp_error( $goal ) ) return $goal;
		if ( self::PB_IMPROVEMENT === $goal['goal_type'] ) {
			$baseline = self::current_personal_best( $user_id, $goal['target_distance_value'], $goal['course_unit'], $goal['stroke'] );
			if ( ! $baseline ) return new \WP_Error( 'swimlog_goal_baseline', __( 'A recorded personal best is required for this exact distance, course and stroke.', 'chriss-swim-training-progress-evaluation' ) );
			if ( $goal['target_improvement_ms'] >= (int) $baseline->duration_ms ) return new \WP_Error( 'swimlog_goal_improvement', __( 'The requested improvement must be less than the current personal-best time.', 'chriss-swim-training-progress-evaluation' ) );
			$goal['baseline_performance_id'] = (int) $baseline->id;
			$goal['baseline_duration_ms'] = (int) $baseline->duration_ms;
		}
		if ( self::SINGLE_WORKOUT_PB === $goal['goal_type'] ) $goal['baseline_duration_ms'] = self::current_workout_personal_best( $user_id, $goal['target_distance_m'] );
		global $wpdb;
		$now = current_time( 'mysql' );
		$data = array_merge( $goal, array( 'user_id' => $user_id, 'created_at' => $now, 'updated_at' => $now ) );
		if ( false === Database::write( 'insert', Database::table( 'goals' ), $data ) ) return new \WP_Error( 'swimlog_goal_save', __( 'The goal could not be saved.', 'chriss-swim-training-progress-evaluation' ) );
		return self::get_for_user( (int) $wpdb->insert_id, $user_id );
	}

	/** Update an unachieved goal without changing its owner or rewriting immutable milestone history. */
	public static function update_for_user( $goal_id, $user_id, $input ) {
		global $wpdb;
		$goal_id = absint( $goal_id );
		$user_id = absint( $user_id );
		$row = Database::read( 'get_row', $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', Database::table( 'goals' ), $goal_id, $user_id ) );
		if ( ! $row ) return new \WP_Error( 'swimlog_goal_not_found', __( 'Goal not found.', 'chriss-swim-training-progress-evaluation' ) );
		// Materialize any newly reached milestone before deciding whether this goal can be edited.
		self::with_progress( $row );
		$history = (int) Database::read( 'get_var', $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE goal_id = %d AND user_id = %d', Database::table( 'goal_achievements' ), $goal_id, $user_id ) );
		if ( $history > 0 ) return new \WP_Error( 'swimlog_goal_history_immutable', __( 'A goal with achievement history cannot be edited; its milestone history is preserved.', 'chriss-swim-training-progress-evaluation' ) );
		$goal = self::normalize_input( $input );
		if ( is_wp_error( $goal ) ) return $goal;

		if ( self::PB_IMPROVEMENT === $goal['goal_type'] ) {
			$same_baseline = self::PB_IMPROVEMENT === $row->goal_type && (int) $row->target_distance_value === (int) $goal['target_distance_value'] && (string) $row->course_unit === (string) $goal['course_unit'] && (string) $row->stroke === (string) $goal['stroke'];
			if ( $same_baseline ) {
				$goal['baseline_performance_id'] = null === $row->baseline_performance_id ? null : (int) $row->baseline_performance_id;
				$goal['baseline_duration_ms'] = null === $row->baseline_duration_ms ? null : (int) $row->baseline_duration_ms;
			} else {
				$baseline = self::current_personal_best( $user_id, $goal['target_distance_value'], $goal['course_unit'], $goal['stroke'] );
				if ( ! $baseline ) return new \WP_Error( 'swimlog_goal_baseline', __( 'A recorded personal best is required for this exact distance, course and stroke.', 'chriss-swim-training-progress-evaluation' ) );
				if ( $goal['target_improvement_ms'] >= (int) $baseline->duration_ms ) return new \WP_Error( 'swimlog_goal_improvement', __( 'The requested improvement must be less than the current personal-best time.', 'chriss-swim-training-progress-evaluation' ) );
				$goal['baseline_performance_id'] = (int) $baseline->id;
				$goal['baseline_duration_ms'] = (int) $baseline->duration_ms;
			}
		} elseif ( self::SINGLE_WORKOUT_PB === $goal['goal_type'] ) {
			$same_target = self::SINGLE_WORKOUT_PB === $row->goal_type && (float) $row->target_distance_m === (float) $goal['target_distance_m'];
			$goal['baseline_duration_ms'] = $same_target ? ( $row->baseline_duration_ms ? (int) $row->baseline_duration_ms : null ) : self::current_workout_personal_best( $user_id, $goal['target_distance_m'] );
		}
		$goal['updated_at'] = current_time( 'mysql' );
		$result = Database::write( 'update', Database::table( 'goals' ), $goal, array( 'id' => $goal_id, 'user_id' => $user_id ) );
		if ( false === $result ) return new \WP_Error( 'swimlog_goal_update', __( 'The goal could not be updated.', 'chriss-swim-training-progress-evaluation' ) );
		return self::get_for_user( $goal_id, $user_id );
	}

	public static function delete_for_user( $goal_id, $user_id ) {
		$goal_id = absint( $goal_id );
		$user_id = absint( $user_id );
		if ( ! $goal_id || ! $user_id ) return false;
		if ( false === Database::write( 'query', 'START TRANSACTION' ) ) return false;
		$history_deleted = Database::write( 'delete', Database::table( 'goal_achievements' ), array( 'goal_id' => $goal_id, 'user_id' => $user_id ) );
		$goal_deleted = Database::write( 'delete', Database::table( 'goals' ), array( 'id' => $goal_id, 'user_id' => $user_id ) );
		if ( 1 !== $goal_deleted || false === $history_deleted ) {
			Database::write( 'query', 'ROLLBACK' );
			return false;
		}
		return false === Database::write( 'query', 'COMMIT' ) ? false : true;
	}

	public static function get_for_user( $goal_id, $user_id ) {
		global $wpdb;
		$row = Database::read( 'get_row', $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', Database::table( 'goals' ), absint( $goal_id ), absint( $user_id ) ) );
		return $row ? self::with_progress( $row ) : null;
	}

	public static function list_for_user( $user_id ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY start_date DESC, id DESC LIMIT 200', Database::table( 'goals' ), absint( $user_id ) ) );
		return array_map( array( __CLASS__, 'with_progress' ), (array) $rows );
	}

	/** Return only private markers whose requested boundary falls in this calendar range. */
	public static function calendar_markers( $user_id, $start, $end ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare(
			"SELECT * FROM %i WHERE user_id = %d AND ((goal_type IN (%s,%s) AND end_date BETWEEN %s AND %s) OR (goal_type IN (%s,%s,%s,%s,%s,%s,%s,%s) AND (start_date BETWEEN %s AND %s OR end_date BETWEEN %s AND %s))) ORDER BY start_date ASC, id ASC",
			Database::table( 'goals' ), absint( $user_id ), self::SINGLE, self::PB_IMPROVEMENT, $start, $end,
			self::PERIOD, self::SINGLE_WORKOUT, self::MONTHLY_DISTANCE, self::WEEKLY_FREQUENCY, self::PERIOD_DURATION, self::SINGLE_DURATION, self::PERIOD_COUNT, self::SINGLE_WORKOUT_PB, $start, $end, $start, $end
		) );
		$markers = array();
		foreach ( (array) $rows as $row ) {
			$goal = self::with_progress( $row );
			if ( in_array( $goal['goal_type'], array( self::SINGLE, self::PB_IMPROVEMENT ), true ) ) {
				$markers[] = self::calendar_row( $goal, $goal['end_date'], 'goal_due' );
				continue;
			}
			if ( $goal['end_date'] === $goal['start_date'] ) {
				$markers[] = self::calendar_row( $goal, $goal['start_date'], 'goal_start_end' );
			} else {
				$markers[] = self::calendar_row( $goal, $goal['start_date'], 'goal_start' );
				$markers[] = self::calendar_row( $goal, $goal['end_date'], 'goal_end' );
			}
		}
		return $markers;
	}

	public static function normalize_input( $input ) {
		$input = is_array( $input ) ? $input : array();
		$type = isset( $input['goal_type'] ) ? sanitize_key( $input['goal_type'] ) : '';
		if ( self::PERIOD === $type && ! empty( $input['single_workout'] ) ) $type = self::SINGLE_WORKOUT;
		$unit = isset( $input['course_unit'] ) ? sanitize_key( $input['course_unit'] ) : '';
		$types = array( self::SINGLE, self::PERIOD, self::SINGLE_WORKOUT, self::MONTHLY_DISTANCE, self::WEEKLY_FREQUENCY, self::PB_IMPROVEMENT, self::PERIOD_DURATION, self::SINGLE_DURATION, self::PERIOD_COUNT, self::SINGLE_WORKOUT_PB );
		if ( ! in_array( $type, $types, true ) ) return new \WP_Error( 'swimlog_goal_type', __( 'Select a supported goal type.', 'chriss-swim-training-progress-evaluation' ) );
		if ( in_array( $type, array( self::WEEKLY_FREQUENCY, self::PERIOD_DURATION, self::SINGLE_DURATION, self::PERIOD_COUNT ), true ) ) $unit = 'm';
		if ( ! in_array( $unit, array( 'm', 'yd' ), true ) ) return new \WP_Error( 'swimlog_goal_course', __( 'Select meters or yards.', 'chriss-swim-training-progress-evaluation' ) );

		$today = wp_date( 'Y-m-d', null, wp_timezone() );
		if ( self::MONTHLY_DISTANCE === $type ) {
			$start_month = self::valid_month( $input['start_month'] ?? '' );
			$end_month = self::valid_month( $input['end_month'] ?? '' );
			if ( ! $start_month || ! $end_month || $end_month < $start_month ) return new \WP_Error( 'swimlog_goal_months', __( 'Choose a valid first and last month for the recurring goal.', 'chriss-swim-training-progress-evaluation' ) );
			$month_count = ( ( (int) substr( $end_month, 0, 4 ) - (int) substr( $start_month, 0, 4 ) ) * 12 ) + ( (int) substr( $end_month, 5, 2 ) - (int) substr( $start_month, 5, 2 ) ) + 1;
			if ( $month_count > 120 ) return new \WP_Error( 'swimlog_goal_months', __( 'A recurring monthly goal can cover at most 120 months.', 'chriss-swim-training-progress-evaluation' ) );
			$start = $start_month . '-01';
			$month_end = new \DateTimeImmutable( $end_month . '-01', wp_timezone() );
			$end = $month_end->modify( 'last day of this month' )->format( 'Y-m-d' );
		} else {
			$start = in_array( $type, array( self::SINGLE, self::PB_IMPROVEMENT ), true ) ? $today : self::valid_date( $input['start_date'] ?? '' );
			$end = self::valid_date( $input['end_date'] ?? '' );
			if ( ! $start || ! $end || $end < $start ) return new \WP_Error( 'swimlog_goal_dates', __( 'Enter a valid date range with the end on or after the start.', 'chriss-swim-training-progress-evaluation' ) );
			if ( self::SINGLE === $type || self::PB_IMPROVEMENT === $type ) {
				if ( $end < $start ) return new \WP_Error( 'swimlog_goal_dates', __( 'Choose a due date that is today or later.', 'chriss-swim-training-progress-evaluation' ) );
			}
			if ( self::WEEKLY_FREQUENCY === $type ) {
				$start_date = new \DateTimeImmutable( $start, wp_timezone() );
				$end_date = new \DateTimeImmutable( $end, wp_timezone() );
				if ( '1' !== $start_date->format( 'N' ) || '7' !== $end_date->format( 'N' ) ) return new \WP_Error( 'swimlog_goal_week_boundaries', __( 'Frequency goals must start on a Monday and end on a Sunday.', 'chriss-swim-training-progress-evaluation' ) );
				if ( (int) $start_date->diff( $end_date )->days > 3650 ) return new \WP_Error( 'swimlog_goal_weeks', __( 'A frequency goal can cover at most ten years.', 'chriss-swim-training-progress-evaluation' ) );
			}
		}

		$title = isset( $input['title'] ) && is_scalar( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		$base = array(
			'goal_type' => $type,
			'title' => function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 191 ) : substr( $title, 0, 191 ),
			'course_unit' => $unit,
			'target_distance_m' => null,
			'target_distance_value' => null,
			'target_pace_ms' => null,
			'frequency_per_week' => null,
			'target_duration_ms' => null,
			'target_count' => null,
			'baseline_performance_id' => null,
			'baseline_duration_ms' => null,
			'target_improvement_ms' => null,
			'stroke' => '',
			'start_date' => $start,
			'end_date' => $end,
		);

		if ( self::SINGLE === $type ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-evaluator.php';
			$distance = absint( $input['target_distance_value'] ?? 0 );
			$pace = absint( $input['target_pace_ms'] ?? 0 );
			if ( ! in_array( $distance, Evaluator::DISTANCES, true ) || ! $pace ) return new \WP_Error( 'swimlog_goal_performance', __( 'Enter a supported swim distance and positive target pace.', 'chriss-swim-training-progress-evaluation' ) );
			$base['target_distance_value'] = $distance;
			$base['target_pace_ms'] = $pace;
			if ( '' === $base['title'] ) {
				/* translators: 1: swim distance, 2: course unit. */
				$base['title'] = sprintf( __( '%1$d %2$s pace goal', 'chriss-swim-training-progress-evaluation' ), $distance, $unit );
			}
		} elseif ( self::PERIOD === $type || self::SINGLE_WORKOUT === $type || self::MONTHLY_DISTANCE === $type || self::SINGLE_WORKOUT_PB === $type ) {
			$distance = isset( $input['target_distance'] ) && is_numeric( $input['target_distance'] ) ? (float) $input['target_distance'] : 0.0;
			if ( ! is_finite( $distance ) || $distance <= 0 || $distance > 100000000 ) return new \WP_Error( 'swimlog_goal_volume', __( 'Enter a positive distance for the date-range goal.', 'chriss-swim-training-progress-evaluation' ) );
			$base['target_distance_m'] = round( 'yd' === $unit ? $distance * self::YARDS_TO_METERS : $distance, 3 );
			if ( in_array( $type, array( self::SINGLE_WORKOUT, self::SINGLE_WORKOUT_PB ), true ) && isset( $input['target_duration_ms'] ) && '' !== $input['target_duration_ms'] ) {
				$duration = is_numeric( $input['target_duration_ms'] ) ? (int) $input['target_duration_ms'] : 0;
				if ( $duration < 1 || $duration > 86400000 ) return new \WP_Error( 'swimlog_goal_duration', __( 'Enter a workout time target greater than zero and no longer than 24 hours.', 'chriss-swim-training-progress-evaluation' ) );
				$base['target_duration_ms'] = $duration;
			}
			if ( '' === $base['title'] ) {
				if ( self::SINGLE_WORKOUT === $type ) {
					/* translators: 1: target distance, 2: course unit. */
					$title_format = __( '%1$s %2$s single-workout goal', 'chriss-swim-training-progress-evaluation' );
				} elseif ( self::MONTHLY_DISTANCE === $type ) {
					/* translators: 1: target distance, 2: course unit. */
					$title_format = __( '%1$s %2$s per month', 'chriss-swim-training-progress-evaluation' );
				} else {
					/* translators: 1: target distance, 2: course unit. */
					$title_format = __( '%1$s %2$s swim distance goal', 'chriss-swim-training-progress-evaluation' );
				}
				$base['title'] = sprintf( $title_format, self::format_native( $distance ), $unit );
			}
		} elseif ( in_array( $type, array( self::PERIOD_DURATION, self::SINGLE_DURATION ), true ) ) {
			$duration = isset( $input['target_duration_ms'] ) && is_numeric( $input['target_duration_ms'] ) ? (int) $input['target_duration_ms'] : 0;
			if ( $duration < 1 || $duration > 31536000000 ) return new \WP_Error( 'swimlog_goal_duration', __( 'Enter a positive swim duration of no more than 8,760 hours.', 'chriss-swim-training-progress-evaluation' ) );
			$base['target_duration_ms'] = $duration;
			if ( '' === $base['title'] ) $base['title'] = __( 'Swim duration goal', 'chriss-swim-training-progress-evaluation' );
		} elseif ( self::PERIOD_COUNT === $type ) {
			$count = absint( $input['target_count'] ?? 0 );
			if ( $count < 1 || $count > 10000 ) return new \WP_Error( 'swimlog_goal_count', __( 'Enter a workout count from 1 to 10,000.', 'chriss-swim-training-progress-evaluation' ) );
			$base['target_count'] = $count;
			if ( '' === $base['title'] ) $base['title'] = sprintf( /* translators: %d: total swim workout target. */ __( '%d swim workouts', 'chriss-swim-training-progress-evaluation' ), $count );
		} elseif ( self::WEEKLY_FREQUENCY === $type ) {
			$frequency = absint( $input['frequency_per_week'] ?? 0 );
			if ( $frequency < 1 || $frequency > 14 ) return new \WP_Error( 'swimlog_goal_frequency', __( 'Choose between 1 and 14 swim sessions per week.', 'chriss-swim-training-progress-evaluation' ) );
			$base['frequency_per_week'] = $frequency;
			if ( '' === $base['title'] ) $base['title'] = sprintf( /* translators: %d: weekly swim session target. */ __( '%d swims per week', 'chriss-swim-training-progress-evaluation' ), $frequency );
		} elseif ( self::PB_IMPROVEMENT === $type ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-evaluator.php';
			$distance = absint( $input['target_distance_value'] ?? 0 );
			$stroke = strtoupper( sanitize_key( $input['stroke'] ?? '' ) );
			$allowed_strokes = array( 'FR', 'BR', 'BACK', 'FLY', 'MIXED' );
			$seconds = isset( $input['target_improvement_seconds'] ) && is_numeric( $input['target_improvement_seconds'] ) ? (float) $input['target_improvement_seconds'] : 0.0;
			if ( ! in_array( $distance, Evaluator::DISTANCES, true ) || ! in_array( $stroke, $allowed_strokes, true ) || ! is_finite( $seconds ) || $seconds <= 0 || $seconds > 3600 ) return new \WP_Error( 'swimlog_goal_improvement', __( 'Choose a supported distance and stroke and a positive personal-best improvement in seconds.', 'chriss-swim-training-progress-evaluation' ) );
			$improvement = (int) round( $seconds * 1000 );
			if ( $improvement < 10 ) return new \WP_Error( 'swimlog_goal_improvement', __( 'The improvement target must be at least one hundredth of a second.', 'chriss-swim-training-progress-evaluation' ) );
			$base['target_distance_value'] = $distance;
			$base['stroke'] = $stroke;
			$base['target_improvement_ms'] = $improvement;
			if ( '' === $base['title'] ) $base['title'] = sprintf( /* translators: 1: swim distance, 2: course, 3: stroke. */ __( '%1$d %2$s %3$s PB improvement', 'chriss-swim-training-progress-evaluation' ), $distance, $unit, $stroke );
		}
		return $base;
	}

	public static function with_progress( $row ) {
		$goal = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		$goal['id'] = absint( $goal['id'] ?? 0 );
		$goal['user_id'] = absint( $goal['user_id'] ?? 0 );
		$goal['target_distance_m'] = null === ( $goal['target_distance_m'] ?? null ) ? null : (float) $goal['target_distance_m'];
		$goal['target_distance_value'] = null === ( $goal['target_distance_value'] ?? null ) ? null : absint( $goal['target_distance_value'] );
		$goal['target_pace_ms'] = null === ( $goal['target_pace_ms'] ?? null ) ? null : absint( $goal['target_pace_ms'] );
		$goal['frequency_per_week'] = null === ( $goal['frequency_per_week'] ?? null ) ? null : absint( $goal['frequency_per_week'] );
		$goal['target_duration_ms'] = null === ( $goal['target_duration_ms'] ?? null ) ? null : absint( $goal['target_duration_ms'] );
		$goal['target_count'] = null === ( $goal['target_count'] ?? null ) ? null : absint( $goal['target_count'] );
		$goal['baseline_performance_id'] = null === ( $goal['baseline_performance_id'] ?? null ) ? null : absint( $goal['baseline_performance_id'] );
		$goal['baseline_duration_ms'] = null === ( $goal['baseline_duration_ms'] ?? null ) ? null : absint( $goal['baseline_duration_ms'] );
		$goal['target_improvement_ms'] = null === ( $goal['target_improvement_ms'] ?? null ) ? null : absint( $goal['target_improvement_ms'] );

		if ( self::SINGLE === $goal['goal_type'] ) $progress = self::performance_progress( $goal );
		elseif ( self::MONTHLY_DISTANCE === $goal['goal_type'] ) $progress = self::monthly_distance_progress( $goal );
		elseif ( self::WEEKLY_FREQUENCY === $goal['goal_type'] ) $progress = self::weekly_frequency_progress( $goal );
		elseif ( self::PB_IMPROVEMENT === $goal['goal_type'] ) $progress = self::personal_best_progress( $goal );
		elseif ( self::SINGLE_WORKOUT_PB === $goal['goal_type'] ) $progress = self::workout_personal_best_progress( $goal );
		elseif ( in_array( $goal['goal_type'], array( self::PERIOD_DURATION, self::SINGLE_DURATION, self::PERIOD_COUNT ), true ) ) $progress = self::duration_or_count_progress( $goal );
		else $progress = self::distance_progress( $goal );

		if ( in_array( $goal['goal_type'], array( self::SINGLE, self::PERIOD, self::SINGLE_WORKOUT ), true ) ) {
			if ( 'achieved' === $progress['status'] && ! self::achievement_for( $goal, 'legacy' ) ) self::record_legacy_achievement( $goal, $progress );
			$achievement = self::achievement_for( $goal, 'legacy' );
			if ( $achievement ) {
				$progress['completion_date'] = $achievement->achievement_date;
				$progress['status'] = 'achieved';
				if ( self::SINGLE !== $goal['goal_type'] ) {
					$progress['progress_meters'] = (float) $goal['target_distance_m'];
					$progress['progress_percent'] = 100.0;
				}
			}
		}
		if ( in_array( $goal['goal_type'], array( self::PERIOD_DURATION, self::SINGLE_DURATION, self::PERIOD_COUNT, self::SINGLE_WORKOUT_PB ), true ) ) {
			$achievement = self::achievement_for( $goal, 'goal' );
			if ( 'achieved' === $progress['status'] && ! $achievement ) {
				$value = self::PERIOD_COUNT === $goal['goal_type'] ? (float) $goal['target_count'] : ( self::SINGLE_WORKOUT_PB === $goal['goal_type'] ? null : (float) $goal['target_duration_ms'] );
				self::record_achievement( $goal, 'goal', $goal['start_date'], $goal['end_date'], $progress['completion_date'], $value, $progress['result_duration_ms'] ?? null, null, $progress['completion_workout_id'] ?? null );
				$achievement = self::achievement_for( $goal, 'goal' );
			}
			if ( $achievement ) {
				$progress['completion_date'] = $achievement->achievement_date;
				$progress['status'] = 'achieved';
				$progress['completion_workout_id'] = $achievement->workout_id ? (int) $achievement->workout_id : null;
				$progress['result_duration_ms'] = null === $achievement->result_duration_ms ? ( $progress['result_duration_ms'] ?? null ) : (int) $achievement->result_duration_ms;
				if ( self::PERIOD_COUNT === $goal['goal_type'] ) $progress['progress_count'] = (int) $goal['target_count'];
				elseif ( self::SINGLE_WORKOUT_PB !== $goal['goal_type'] ) $progress['progress_duration_ms'] = (int) $goal['target_duration_ms'];
				$progress['progress_percent'] = 100.0;
			}
		}
		if ( in_array( $goal['goal_type'], array( self::SINGLE_WORKOUT, self::SINGLE_DURATION, self::SINGLE_WORKOUT_PB ), true ) && 'in_progress' === $progress['status'] ) {
			$progress['status'] = 'not_started';
		}
		return array_merge( $goal, $progress );
	}

	/** Snapshot achieved legacy goals once during the 2.1 migration; existing goal rows are untouched. */
	public static function migrate_legacy_achievements() {
		global $wpdb;
		$last_id = 0;
		$types = array( self::SINGLE, self::PERIOD, self::SINGLE_WORKOUT );
		do {
			$rows = Database::read( 'get_results', $wpdb->prepare(
				' SELECT * FROM %i WHERE id > %d AND goal_type IN (%s,%s,%s) ORDER BY id ASC LIMIT 100',
				Database::table( 'goals' ), $last_id, $types[0], $types[1], $types[2]
			) );
			foreach ( (array) $rows as $row ) {
				$goal = get_object_vars( $row );
				$last_id = (int) $goal['id'];
				if ( self::achievement_for( $goal, 'legacy' ) ) continue;
				$progress = self::SINGLE === $goal['goal_type'] ? self::performance_progress( $goal ) : self::distance_progress( $goal );
				if ( 'achieved' === $progress['status'] && ! self::record_legacy_achievement( $goal, $progress ) ) return false;
			}
		} while ( count( (array) $rows ) === 100 );
		return true;
	}

	private static function record_legacy_achievement( $goal, $progress ) {
		$result_duration = null;
		$performance_id = null;
		$workout_id = null;
		if ( self::SINGLE === $goal['goal_type'] && ! empty( $progress['completion_date'] ) ) {
			global $wpdb;
			$row = Database::read( 'get_row', $wpdb->prepare(
				' SELECT id,workout_id,duration_ms FROM %i WHERE user_id = %d AND distance_value = %d AND course_unit = %s AND achieved_at >= %s AND achieved_at < %s AND duration_ms * 100 <= %d * %d ORDER BY achieved_at ASC,id ASC LIMIT 1',
				Database::table( 'performances' ), (int) $goal['user_id'], (int) $goal['target_distance_value'], $goal['course_unit'], $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', (int) $goal['target_pace_ms'], (int) $goal['target_distance_value']
			) );
			if ( $row ) { $result_duration = (int) $row->duration_ms; $performance_id = (int) $row->id; $workout_id = (int) $row->workout_id; }
		}
		if ( self::SINGLE_WORKOUT === $goal['goal_type'] && ! empty( $progress['completion_workout_id'] ) ) {
			global $wpdb;
			$row = Database::read( 'get_row', $wpdb->prepare(
				'SELECT id,elapsed_time_ms FROM %i WHERE id = %d AND user_id = %d AND workout_type IN (%s,%s)',
				Database::table( 'workouts' ), (int) $progress['completion_workout_id'], (int) $goal['user_id'], 'pool', 'open_water'
			) );
			if ( $row ) { $result_duration = null === $row->elapsed_time_ms ? null : (int) $row->elapsed_time_ms; $workout_id = (int) $row->id; }
		}
		$value = self::SINGLE === $goal['goal_type'] ? null : (float) $goal['target_distance_m'];
		return self::record_achievement( $goal, 'legacy', (string) $goal['start_date'], (string) $goal['end_date'], (string) $progress['completion_date'], $value, $result_duration, $performance_id, $workout_id );
	}

	private static function record_achievement( $goal, $period_key, $period_start, $period_end, $achievement_date, $value = null, $duration = null, $performance_id = null, $workout_id = null ) {
		if ( empty( $goal['id'] ) || empty( $goal['user_id'] ) || ! self::valid_date( $achievement_date ) ) return false;
		$data = array(
			'goal_id' => (int) $goal['id'], 'user_id' => (int) $goal['user_id'], 'period_key' => (string) $period_key,
			'period_start' => (string) $period_start, 'period_end' => (string) $period_end, 'achievement_date' => (string) $achievement_date,
			'achieved_value' => null === $value ? null : (float) $value,
			'result_duration_ms' => null === $duration ? null : (int) $duration,
			'performance_id' => null === $performance_id ? null : (int) $performance_id,
			'workout_id' => null === $workout_id ? null : (int) $workout_id,
			'created_at_utc' => gmdate( 'Y-m-d H:i:s' ),
		);
		// Existing milestones are immutable; avoid issuing a duplicate-key write on every progress refresh.
		if ( self::achievement_for( $goal, $period_key ) ) return true;
		$inserted = Database::write( 'insert', Database::table( 'goal_achievements' ), $data );
		if ( false !== $inserted ) return true;
		return (bool) self::achievement_for( $goal, $period_key );
	}

	private static function achievement_for( $goal, $period_key ) {
		global $wpdb;
		if ( empty( $goal['id'] ) || empty( $goal['user_id'] ) ) return null;
		$achievement = Database::read( 'get_row', $wpdb->prepare(
			' SELECT * FROM %i WHERE user_id = %d AND goal_id = %d AND period_key = %s',
			Database::table( 'goal_achievements' ), (int) $goal['user_id'], (int) $goal['id'], (string) $period_key
		) );
        // Keep milestone rows intact, but do not let a snapshot tied to a
        // now-nonpreferred workout override the recalculated progress.
        if ( $achievement && ! empty( $achievement->workout_id ) && Workout_Reconciliation::is_non_preferred_workout( $goal['user_id'], $achievement->workout_id ) ) return null;
        return $achievement;
	}

	private static function achievements_for_goal( $goal ) {
		global $wpdb;
		return Database::read( 'get_results', $wpdb->prepare(
			' SELECT * FROM %i WHERE user_id = %d AND goal_id = %d ORDER BY period_start ASC,period_key ASC',
			Database::table( 'goal_achievements' ), (int) $goal['user_id'], (int) $goal['id']
		) );
	}


	private static function performance_progress( $goal ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare(
			'SELECT p.duration_ms,p.achieved_at FROM %i p INNER JOIN %i w ON w.id = p.workout_id AND w.user_id = p.user_id WHERE p.user_id = %d AND p.distance_value = %d AND p.course_unit = %s AND p.achieved_at >= %s AND p.achieved_at < %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY p.duration_ms ASC,p.achieved_at ASC',
			Database::table( 'performances' ), Database::table( 'workouts' ), $goal['user_id'], $goal['target_distance_value'], $goal['course_unit'], $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$best = null;
		$completion_date = null;
		$target_duration_distance = (int) $goal['target_pace_ms'] * (int) $goal['target_distance_value'];
		foreach ( (array) $rows as $row ) {
			$duration = (int) $row->duration_ms;
			$achieved_at = (string) $row->achieved_at;
			$pace = (int) round( $duration * 100 / max( 1, (int) $goal['target_distance_value'] ) );
			if ( null === $best || $duration < $best['duration_ms'] ) $best = array( 'duration_ms' => $duration, 'pace_ms' => $pace, 'achieved_at' => $achieved_at );
			if ( $duration * 100 <= $target_duration_distance ) {
				$date = substr( $achieved_at, 0, 10 );
				if ( null === $completion_date || $date < $completion_date ) $completion_date = $date;
			}
		}
		return array(
			'best_pace_ms' => null === $best ? null : $best['pace_ms'],
			'achieved_at' => null === $best ? null : $best['achieved_at'],
			'completion_date' => $completion_date,
			'progress_meters' => null,
			'progress_percent' => null,
			'status' => self::status( $goal, null !== $completion_date ),
		);
	}

	private static function distance_progress( $goal ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare(
			"SELECT w.id,w.workout_start,w.total_distance_m,w.elapsed_time_ms FROM %i w WHERE w.user_id = %d AND w.workout_type IN ('pool','open_water') AND w.total_distance_m IS NOT NULL AND w.workout_start >= %s AND w.workout_start < %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY w.workout_start ASC,w.id ASC",
			Database::table( 'workouts' ), $goal['user_id'], $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$target = max( 0.001, (float) $goal['target_distance_m'] );
		$single_workout = self::SINGLE_WORKOUT === $goal['goal_type'];
		$meters = 0.0;
		$completion_date = null;
		$completion_workout_id = null;
		$result_duration_ms = null;
		foreach ( (array) $rows as $row ) {
			$distance = (float) $row->total_distance_m;
			if ( ! is_finite( $distance ) || $distance <= 0 ) continue;
			if ( $single_workout ) {
				$time_qualifies = empty( $goal['target_duration_ms'] ) || ( (int) $row->elapsed_time_ms > 0 && (int) $row->elapsed_time_ms <= (int) $goal['target_duration_ms'] );
				if ( $distance >= $target && $time_qualifies ) {
					$meters = $target;
					$completion_date = substr( (string) $row->workout_start, 0, 10 );
					$completion_workout_id = (int) $row->id;
					$result_duration_ms = null === $row->elapsed_time_ms ? null : (int) $row->elapsed_time_ms;
					break;
				}
				continue;
			}
			$meters += $distance;
			if ( $meters >= $target ) {
				$meters = $target;
				$completion_date = substr( (string) $row->workout_start, 0, 10 );
				break;
			}
		}
		return array(
			'progress_meters' => $meters,
			'progress_percent' => min( 100.0, round( 100 * $meters / $target, 1 ) ),
			'best_pace_ms' => null,
			'achieved_at' => null,
			'completion_date' => $completion_date,
			'completion_workout_id' => $completion_workout_id,
			'result_duration_ms' => $result_duration_ms,
			'status' => self::status( $goal, null !== $completion_date ),
		);
	}

	/** Track one date-range duration/count target without counting linked duplicate records twice. */
	private static function duration_or_count_progress( $goal ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare(
			"SELECT w.id,w.workout_start,w.elapsed_time_ms FROM %i w WHERE w.user_id=%d AND w.workout_type IN ('pool','open_water') AND w.workout_start >= %s AND w.workout_start < %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY w.workout_start ASC,w.id ASC",
			Database::table( 'workouts' ), (int) $goal['user_id'], $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$is_count = self::PERIOD_COUNT === $goal['goal_type'];
		$target = $is_count ? max( 1, (int) $goal['target_count'] ) : max( 1, (int) $goal['target_duration_ms'] );
		$value = 0;
		$completion = null;
		$completion_workout_id = null;
		$result_duration_ms = null;
		foreach ( (array) $rows as $row ) {
			$duration = (int) ( $row->elapsed_time_ms ?? 0 );
			if ( self::SINGLE_DURATION === $goal['goal_type'] ) {
				if ( $duration >= $target ) { $value = $target; $completion = substr( (string) $row->workout_start, 0, 10 ); $completion_workout_id = (int) $row->id; $result_duration_ms = $duration; break; }
			} elseif ( $is_count ) {
				$value++;
				if ( $value >= $target ) { $value = $target; $completion = substr( (string) $row->workout_start, 0, 10 ); $completion_workout_id = (int) $row->id; break; }
			} elseif ( $duration > 0 ) {
				$value += $duration;
				if ( $value >= $target ) { $value = $target; $completion = substr( (string) $row->workout_start, 0, 10 ); $completion_workout_id = (int) $row->id; break; }
			}
		}
		return array(
			'progress_meters' => null, 'progress_count' => $is_count ? $value : null,
			'progress_duration_ms' => $is_count ? null : $value,
			'progress_percent' => min( 100.0, round( 100 * $value / $target, 1 ) ),
			'best_pace_ms' => null, 'achieved_at' => null, 'completion_date' => $completion,
			'completion_workout_id' => $completion_workout_id, 'result_duration_ms' => $result_duration_ms,
			'status' => self::status( $goal, null !== $completion ),
		);
	}

	/** A personal-best goal compares the same measured whole-workout distance. */
	private static function workout_personal_best_progress( $goal ) {
		global $wpdb;
		$target = (float) $goal['target_distance_m'];
		$tolerance = max( 1.0, $target * 0.001 );
		$rows = Database::read( 'get_results', $wpdb->prepare(
			"SELECT w.id,w.workout_start,w.elapsed_time_ms FROM %i w WHERE w.user_id=%d AND w.workout_type IN ('pool','open_water') AND w.total_distance_m BETWEEN %f AND %f AND w.elapsed_time_ms>0 AND w.workout_start >= %s AND w.workout_start < %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY w.workout_start ASC,w.id ASC",
			Database::table( 'workouts' ), (int) $goal['user_id'], $target - $tolerance, $target + $tolerance, $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$baseline = (int) ( $goal['baseline_duration_ms'] ?? 0 );
		$current = null;
		$completion = null;
		$completion_workout_id = null;
		foreach ( (array) $rows as $row ) {
			$duration = (int) $row->elapsed_time_ms;
			if ( null === $current || $duration < $current ) $current = $duration;
			$time_qualifies = empty( $goal['target_duration_ms'] ) || $duration <= (int) $goal['target_duration_ms'];
			if ( ( $baseline <= 0 || $duration < $baseline ) && $time_qualifies && null === $completion ) {
				$completion = substr( (string) $row->workout_start, 0, 10 );
				$completion_workout_id = (int) $row->id;
			}
		}
		return array(
			'progress_meters' => null, 'progress_percent' => null !== $completion ? 100.0 : 0.0,
			'best_pace_ms' => null, 'achieved_at' => null, 'completion_date' => $completion,
			'completion_workout_id' => $completion_workout_id, 'result_duration_ms' => $current,
			'current_best_duration_ms' => $current, 'baseline_duration_ms' => $baseline ?: null,
			'status' => self::status( $goal, null !== $completion ),
		);
	}

	private static function current_workout_personal_best( $user_id, $distance_m ) {
		global $wpdb;
		$distance_m = (float) $distance_m;
		$tolerance = max( 1.0, $distance_m * 0.001 );
		return Database::read( 'get_var', $wpdb->prepare(
			"SELECT MIN(w.elapsed_time_ms) FROM %i w WHERE w.user_id=%d AND w.workout_type IN ('pool','open_water') AND w.total_distance_m BETWEEN %f AND %f AND w.elapsed_time_ms>0 AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b))",
			Database::table( 'workouts' ), absint( $user_id ), $distance_m - $tolerance, $distance_m + $tolerance, Database::table( 'workout_reconciliations' ), 'linked'
		) ) ?: null;
	}

	private static function monthly_distance_progress( $goal ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare(
			"SELECT w.id,w.workout_start,w.total_distance_m FROM %i w WHERE w.user_id = %d AND w.workout_type IN ('pool','open_water') AND w.total_distance_m IS NOT NULL AND w.workout_start >= %s AND w.workout_start < %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY w.workout_start ASC,w.id ASC",
			Database::table( 'workouts' ), $goal['user_id'], $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$by_month = array();
		foreach ( (array) $rows as $row ) {
			$distance = (float) $row->total_distance_m;
			if ( ! is_finite( $distance ) || $distance <= 0 ) continue;
			$key = substr( (string) $row->workout_start, 0, 7 );
			$by_month[ $key ][] = $row;
		}
		$target = max( 0.001, (float) $goal['target_distance_m'] );
		$cursor = new \DateTimeImmutable( substr( $goal['start_date'], 0, 7 ) . '-01', wp_timezone() );
		$last = new \DateTimeImmutable( substr( $goal['end_date'], 0, 7 ) . '-01', wp_timezone() );
		$periods = array();
		while ( $cursor <= $last ) {
			$key = $cursor->format( 'Y-m' );
			$period_start = $cursor->format( 'Y-m-01' );
			$period_end = $cursor->modify( 'last day of this month' )->format( 'Y-m-d' );
			$meters = 0.0;
			$completion = null;
			$workout_id = null;
			foreach ( $by_month[ $key ] ?? array() as $row ) {
				$meters += (float) $row->total_distance_m;
				if ( $meters >= $target ) {
					$meters = $target;
					$completion = substr( (string) $row->workout_start, 0, 10 );
					$workout_id = (int) $row->id;
					break;
				}
			}
			if ( null !== $completion ) self::record_achievement( $goal, $key, $period_start, $period_end, $completion, $meters, null, null, $workout_id );
			$achievement = self::achievement_for( $goal, $key );
			$achieved = (bool) $achievement || null !== $completion;
			if ( $achieved ) { $meters = $target; $completion = $achievement->achievement_date; }
			$period_goal = $goal; $period_goal['start_date'] = $period_start; $period_goal['end_date'] = $period_end;
			$periods[] = array(
				'key' => $key, 'label' => $cursor->format( 'F Y' ), 'start_date' => $period_start, 'end_date' => $period_end,
				'progress_meters' => min( $target, $meters ), 'progress_percent' => min( 100.0, round( 100 * $meters / $target, 1 ) ),
				'completion_date' => $completion, 'status' => self::status( $period_goal, $achieved ),
			);
			$cursor = $cursor->modify( '+1 month' );
		}
		$today = wp_date( 'Y-m-d', null, wp_timezone() );
		$current = null;
		foreach ( $periods as $period ) if ( $today >= $period['start_date'] && $today <= $period['end_date'] ) { $current = $period; break; }
		if ( null === $current ) $current = $today < $goal['start_date'] ? reset( $periods ) : end( $periods );
		$achieved_count = count( array_filter( $periods, static function ( $period ) { return 'achieved' === $period['status']; } ) );
		$all_achieved = $periods && $achieved_count === count( $periods );
		return array(
			'progress_meters' => $current ? $current['progress_meters'] : 0.0,
			'progress_percent' => $current ? $current['progress_percent'] : 0.0,
			'best_pace_ms' => null, 'achieved_at' => null,
			'completion_date' => $current['completion_date'] ?? null,
			'status' => $all_achieved ? 'achieved' : self::status( $goal, false ),
			'periods' => $periods, 'period_count' => count( $periods ), 'achievement_count' => $achieved_count,
			'current_period' => $current ? $current['key'] : '',
		);
	}

	private static function weekly_frequency_progress( $goal ) {
		global $wpdb;
		$rows = Database::read( 'get_results', $wpdb->prepare(
			"SELECT w.id,w.workout_start FROM %i w WHERE w.user_id = %d AND w.workout_type IN ('pool','open_water') AND w.workout_start >= %s AND w.workout_start < %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY w.workout_start ASC,w.id ASC",
			Database::table( 'workouts' ), $goal['user_id'], $goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$by_date = array();
		foreach ( (array) $rows as $row ) $by_date[ substr( (string) $row->workout_start, 0, 10 ) ][] = $row;
		$frequency = max( 1, (int) $goal['frequency_per_week'] );
		$cursor = new \DateTimeImmutable( $goal['start_date'], wp_timezone() );
		$last = new \DateTimeImmutable( $goal['end_date'], wp_timezone() );
		$periods = array();
		while ( $cursor <= $last ) {
			$period_start = $cursor->format( 'Y-m-d' );
			$period_end = $cursor->modify( '+6 days' )->format( 'Y-m-d' );
			$key = $period_start;
			$count = 0;
			$completion = null;
			$workout_id = null;
			$day = $cursor;
			for ( $offset = 0; $offset < 7; $offset++ ) {
				$date = $day->format( 'Y-m-d' );
				foreach ( $by_date[ $date ] ?? array() as $row ) {
					$count++;
					if ( $count === $frequency ) { $completion = $date; $workout_id = (int) $row->id; }
				}
				$day = $day->modify( '+1 day' );
			}
			if ( null !== $completion ) self::record_achievement( $goal, $key, $period_start, $period_end, $completion, (float) $frequency, null, null, $workout_id );
			$achievement = self::achievement_for( $goal, $key );
			$achieved = (bool) $achievement;
			if ( $achieved ) $completion = $achievement->achievement_date;
			$period_goal = $goal; $period_goal['start_date'] = $period_start; $period_goal['end_date'] = $period_end;
			$periods[] = array(
				'key' => $key, 'label' => $period_start . ' – ' . $period_end, 'start_date' => $period_start, 'end_date' => $period_end,
				'session_count' => $achieved ? $frequency : $count, 'target_sessions' => $frequency,
				'progress_percent' => min( 100.0, round( 100 * min( $frequency, $count ) / $frequency, 1 ) ),
				'completion_date' => $completion, 'status' => self::status( $period_goal, $achieved ),
			);
			$cursor = $cursor->modify( '+7 days' );
		}
		$today = wp_date( 'Y-m-d', null, wp_timezone() );
		$current = null;
		foreach ( $periods as $period ) if ( $today >= $period['start_date'] && $today <= $period['end_date'] ) { $current = $period; break; }
		if ( null === $current ) $current = $today < $goal['start_date'] ? reset( $periods ) : end( $periods );
		$achieved_count = count( array_filter( $periods, static function ( $period ) { return 'achieved' === $period['status']; } ) );
		$all_achieved = $periods && $achieved_count === count( $periods );
		return array(
			'progress_meters' => null, 'progress_percent' => $periods ? round( 100 * $achieved_count / count( $periods ), 1 ) : 0.0,
			'best_pace_ms' => null, 'achieved_at' => null,
			'completion_date' => $current['completion_date'] ?? null,
			'status' => $all_achieved ? 'achieved' : self::status( $goal, false ),
			'periods' => $periods, 'period_count' => count( $periods ), 'achievement_count' => $achieved_count,
			'current_period' => $current ? $current['key'] : '', 'current_session_count' => $current['session_count'] ?? 0,
			'current_target_sessions' => $frequency,
		);
	}

	private static function personal_best_progress( $goal ) {
		global $wpdb;
		$baseline = (int) ( $goal['baseline_duration_ms'] ?? 0 );
		$target = (int) ( $goal['target_improvement_ms'] ?? 0 );
		if ( $baseline <= 0 || $target <= 0 ) return array( 'best_pace_ms' => null, 'baseline_duration_ms' => $baseline, 'target_improvement_ms' => $target, 'current_best_duration_ms' => null, 'current_improvement_ms' => 0, 'progress_meters' => null, 'progress_percent' => 0.0, 'completion_date' => null, 'status' => self::status( $goal, false ) );
		$rows = Database::read( 'get_results', $wpdb->prepare(
			' SELECT p.id,p.workout_id,p.duration_ms,p.achieved_at FROM %i p INNER JOIN %i w ON w.id = p.workout_id AND w.user_id = p.user_id WHERE p.user_id = %d AND p.distance_value = %d AND p.course_unit = %s AND p.stroke = %s AND p.achieved_at >= %s AND p.achieved_at < %s AND p.achieved_at >= %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY p.achieved_at ASC,p.id ASC',
			Database::table( 'performances' ), Database::table( 'workouts' ), $goal['user_id'], $goal['target_distance_value'], $goal['course_unit'], $goal['stroke'],
			$goal['start_date'] . ' 00:00:00', self::next_day( $goal['end_date'] ) . ' 00:00:00', (string) $goal['created_at'], Database::table( 'workout_reconciliations' ), 'linked'
		) );
		$best = null;
		$qualifier = null;
		$threshold = $baseline - $target;
		foreach ( (array) $rows as $row ) {
			$duration = (int) $row->duration_ms;
			if ( null === $best || $duration < $best['duration_ms'] ) $best = array( 'id' => (int) $row->id, 'workout_id' => (int) $row->workout_id, 'duration_ms' => $duration, 'achieved_at' => (string) $row->achieved_at );
			if ( null === $qualifier && $duration <= $threshold ) $qualifier = array( 'id' => (int) $row->id, 'workout_id' => (int) $row->workout_id, 'duration_ms' => $duration, 'achieved_at' => (string) $row->achieved_at );
		}
		$achievement = self::achievement_for( $goal, 'once' );
		if ( null === $achievement && $qualifier ) {
			self::record_achievement( $goal, 'once', $goal['start_date'], $goal['end_date'], substr( $qualifier['achieved_at'], 0, 10 ), (float) ( $baseline - $qualifier['duration_ms'] ), $qualifier['duration_ms'], $qualifier['id'], $qualifier['workout_id'] );
			$achievement = self::achievement_for( $goal, 'once' );
		}
		$current_duration = null === $best ? null : $best['duration_ms'];
		$improvement = null === $current_duration ? 0 : max( 0, $baseline - $current_duration );
		$completed = $achievement || $qualifier;
		if ( $achievement ) $improvement = max( $target, (int) round( (float) $achievement->achieved_value ) );
		return array(
			'baseline_duration_ms' => $baseline, 'target_improvement_ms' => $target,
			'current_best_duration_ms' => $current_duration, 'current_improvement_ms' => $improvement,
			'best_pace_ms' => $current_duration, 'progress_meters' => null,
			'progress_percent' => $completed ? 100.0 : min( 100.0, round( 100 * $improvement / $target, 1 ) ),
			'completion_date' => $achievement ? $achievement->achievement_date : ( $qualifier ? substr( $qualifier['achieved_at'], 0, 10 ) : null ),
			'result_duration_ms' => $achievement ? $achievement->result_duration_ms : ( $qualifier ? $qualifier['duration_ms'] : null ),
			'status' => self::status( $goal, (bool) $completed ),
		);
	}

	private static function current_personal_best( $user_id, $distance, $course, $stroke ) {
		global $wpdb;
		return Database::read( 'get_row', $wpdb->prepare(
			' SELECT p.id,p.workout_id,p.duration_ms,p.achieved_at FROM %i p INNER JOIN %i w ON w.id=p.workout_id AND w.user_id=p.user_id WHERE p.user_id = %d AND p.distance_value = %d AND p.course_unit = %s AND p.stroke = %s AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.owner_id=w.user_id AND r.status=%s AND r.preferred_workout_id IS NOT NULL AND r.preferred_workout_id<>w.id AND (w.id=r.workout_id_a OR w.id=r.workout_id_b)) ORDER BY p.duration_ms ASC,p.achieved_at ASC,p.id ASC LIMIT 1',
			Database::table( 'performances' ), Database::table( 'workouts' ), absint( $user_id ), absint( $distance ), $course, $stroke, Database::table( 'workout_reconciliations' ), 'linked'
		) );
	}


	private static function status( $goal, $achieved ) {
		if ( $achieved ) return 'achieved';
		$today = wp_date( 'Y-m-d', null, wp_timezone() );
		if ( $today < $goal['start_date'] ) return 'upcoming';
		if ( $today > $goal['end_date'] ) return 'missed';
		return 'in_progress';
	}

	private static function calendar_row( $goal, $date, $marker ) {
		return array(
			'id' => $goal['id'], 'goal_type' => $goal['goal_type'], 'title' => $goal['title'], 'date' => $date,
			'marker' => $marker, 'course_unit' => $goal['course_unit'], 'target_distance_m' => $goal['target_distance_m'],
			'target_distance_value' => $goal['target_distance_value'], 'target_pace_ms' => $goal['target_pace_ms'],
			'stroke' => $goal['stroke'], 'start_date' => $goal['start_date'], 'end_date' => $goal['end_date'],
			'frequency_per_week' => $goal['frequency_per_week'] ?? null, 'target_improvement_ms' => $goal['target_improvement_ms'] ?? null,
			'target_duration_ms' => $goal['target_duration_ms'] ?? null, 'target_count' => $goal['target_count'] ?? null,
			'baseline_duration_ms' => $goal['baseline_duration_ms'] ?? null, 'current_session_count' => $goal['current_session_count'] ?? null,
			'current_target_sessions' => $goal['current_target_sessions'] ?? null, 'period_count' => $goal['period_count'] ?? null,
			'achievement_count' => $goal['achievement_count'] ?? null,
			'progress_meters' => $goal['progress_meters'], 'progress_percent' => $goal['progress_percent'],
			'best_pace_ms' => $goal['best_pace_ms'], 'completion_date' => $goal['completion_date'] ?? null,
			'single_workout' => in_array( $goal['goal_type'], array( self::SINGLE_WORKOUT, self::SINGLE_DURATION, self::SINGLE_WORKOUT_PB ), true ), 'status' => $goal['status'],
		);
	}

	private static function valid_month( $value ) {
		if ( ! is_scalar( $value ) ) return false;
		$value = trim( (string) $value );
		$month = \DateTimeImmutable::createFromFormat( '!Y-m', $value, wp_timezone() );
		$errors = \DateTimeImmutable::getLastErrors();
		if ( false === $month || ( false !== $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) || $month->format( 'Y-m' ) !== $value ) return false;
		return $value;
	}

	private static function valid_date( $value ) {
		if ( ! is_scalar( $value ) ) return false;
		$value = trim( (string) $value );
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		$errors = \DateTimeImmutable::getLastErrors();
		if ( false === $date || ( false !== $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d' ) !== $value ) return false;
		return $value;
	}

	private static function next_day( $date ) {
		return ( new \DateTimeImmutable( $date, wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' );
	}

	private static function format_native( $value ) {
		return rtrim( rtrim( number_format( (float) $value, 3, '.', '' ), '0' ), '.' );
	}
}

