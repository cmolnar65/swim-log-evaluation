<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native dynamic Block Editor integration. */
final class Blocks {
	public static function register() {
		wp_register_script(
			'swimlog-block-latest-workouts',
			SWIMLOG_EVALUATION_URL . 'blocks/latest-workouts/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/latest-workouts',
			array( 'render_callback' => array( __CLASS__, 'render_latest_workouts' ) )
		);

		wp_register_script(
			'swimlog-block-personal-bests',
			SWIMLOG_EVALUATION_URL . 'blocks/personal-bests/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/personal-bests',
			array( 'render_callback' => array( __CLASS__, 'render_personal_bests' ) )
		);

		wp_register_script(
			'swimlog-block-upcoming-events',
			SWIMLOG_EVALUATION_URL . 'blocks/upcoming-events/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/upcoming-events',
			array( 'render_callback' => array( __CLASS__, 'render_upcoming_events' ) )
		);

		wp_register_script(
			'swimlog-block-workout',
			SWIMLOG_EVALUATION_URL . 'blocks/workout/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/workout',
			array( 'render_callback' => array( __CLASS__, 'render_workout' ) )
		);

		wp_register_script(
			'swimlog-block-training-log',
			SWIMLOG_EVALUATION_URL . 'blocks/training-log/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/training-log',
			array( 'render_callback' => array( __CLASS__, 'render_training_log' ) )
		);

		wp_register_script(
			'swimlog-block-progress',
			SWIMLOG_EVALUATION_URL . 'blocks/progress/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/progress',
			array( 'render_callback' => array( __CLASS__, 'render_progress' ) )
		);

		$calendar_scripts = array(
			array( 'swimlog-calendar-core', 'calendar-core.js', array() ),
			array( 'swimlog-calendar-health', 'calendar-health.js', array( 'swimlog-calendar-core' ) ),
			array( 'swimlog-calendar-day', 'calendar-day.js', array( 'swimlog-calendar-health' ) ),
			array( 'swimlog-calendar-render', 'calendar-render.js', array( 'swimlog-calendar-day' ) ),
			array( 'swimlog-calendar-details', 'calendar-details.js', array( 'swimlog-calendar-render' ) ),
			array( 'swimlog-calendar-navigation', 'calendar-navigation.js', array( 'swimlog-calendar-details' ) ),
			array( 'swimlog-calendar-view', 'view.js', array( 'swimlog-calendar-navigation' ) ),
		);
		foreach ( $calendar_scripts as $calendar_script ) {
			$calendar_path = SWIMLOG_EVALUATION_DIR . 'blocks/calendar/' . $calendar_script[1];
			wp_register_script(
				$calendar_script[0],
				SWIMLOG_EVALUATION_URL . 'blocks/calendar/' . $calendar_script[1],
				$calendar_script[2],
				is_file( $calendar_path ) ? SWIMLOG_EVALUATION_VERSION . '.' . filemtime( $calendar_path ) : SWIMLOG_EVALUATION_VERSION,
				true
			);
		}

		wp_register_script(
			'swimlog-block-calendar',
			SWIMLOG_EVALUATION_URL . 'blocks/calendar/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			SWIMLOG_EVALUATION_VERSION,
			true
		);

		register_block_type(
			SWIMLOG_EVALUATION_DIR . 'blocks/calendar',
			array( 'render_callback' => array( __CLASS__, 'render_calendar' ) )
		);
	}

	public static function render_latest_workouts( $attributes ) {
		return Shortcodes::render_latest(
			array(
				'user'  => isset( $attributes['user'] ) ? absint( $attributes['user'] ) : '',
				'count' => isset( $attributes['count'] ) ? absint( $attributes['count'] ) : '',
				'title' => self::title_attribute( $attributes ),
			)
		);
	}

	public static function render_personal_bests( $attributes ) {
		$best = isset( $attributes['best'] ) ? strtoupper( sanitize_key( $attributes['best'] ) ) : 'LB';
		$ag = '';
		if ( 'AG' === $best ) {
			$age_group_mode = isset( $attributes['ageGroupMode'] ) ? sanitize_key( $attributes['ageGroupMode'] ) : 'post-date';
			if ( 'current' === $age_group_mode ) {
				$ag = 'current';
			} elseif ( 'custom' === $age_group_mode ) {
				$ag = sanitize_text_field( isset( $attributes['ageGroup'] ) ? $attributes['ageGroup'] : '' );
			}
		}

		return Shortcodes::render_bests(
			array(
				'user'     => isset( $attributes['user'] ) ? absint( $attributes['user'] ) : '',
				'course'   => isset( $attributes['course'] ) ? sanitize_key( $attributes['course'] ) : '',
				'stroke'   => isset( $attributes['stroke'] ) ? strtoupper( sanitize_key( $attributes['stroke'] ) ) : '',
				'distance' => isset( $attributes['distance'] ) ? absint( $attributes['distance'] ) : '',
				'best'     => $best,
				'ag'       => $ag,
				'title'    => self::title_attribute( $attributes ),
			)
		);
	}

	public static function render_upcoming_events( $attributes ) {
		return Shortcodes::render_events(
			array(
				'user'  => isset( $attributes['user'] ) ? absint( $attributes['user'] ) : '',
				'count' => isset( $attributes['count'] ) ? absint( $attributes['count'] ) : '',
				'title' => self::title_attribute( $attributes ),
			)
		);
	}

	public static function render_workout( $attributes ) {
		return Shortcodes::render_workout(
			array(
				'id'    => isset( $attributes['workoutId'] ) ? absint( $attributes['workoutId'] ) : 0,
				'title' => self::title_attribute( $attributes ),
			)
		);
	}

	public static function render_training_log( $attributes ) {
		$mode = isset( $attributes['mode'] ) ? sanitize_key( $attributes['mode'] ) : 'monthly';
		$atts = array(
			'user'  => isset( $attributes['user'] ) ? absint( $attributes['user'] ) : '',
			'title' => self::title_attribute( $attributes ),
		);
		if ( 'annual' === $mode ) {
			$atts['year'] = isset( $attributes['year'] ) ? absint( $attributes['year'] ) : 0;
		} else {
			if ( ! empty( $attributes['month'] ) ) {
				$atts['month'] = absint( $attributes['month'] );
			}
			if ( ! empty( $attributes['year'] ) ) {
				$atts['year'] = absint( $attributes['year'] );
			}
		}
		return Shortcodes::render_log( $atts );
	}

	public static function render_progress( $attributes ) {
		return Shortcodes::render_progress(
			array(
				'user'     => isset( $attributes['user'] ) ? absint( $attributes['user'] ) : '',
				'course'   => isset( $attributes['course'] ) ? sanitize_key( $attributes['course'] ) : '',
				'stroke'   => isset( $attributes['stroke'] ) ? strtoupper( sanitize_key( $attributes['stroke'] ) ) : '',
				'distance' => isset( $attributes['distance'] ) ? absint( $attributes['distance'] ) : 0,
				'title'    => self::title_attribute( $attributes ),
			)
		);
	}

	/** Authenticated per-race result access; notes never enter public calendar payloads. */
	public static function calendar_event_result_action() {
		if ( ! is_user_logged_in() ) wp_send_json_error( array( 'message' => __( 'Authentication required.', 'chriss-swim-training-progress-evaluation' ) ), 401 );
		check_ajax_referer( 'swimlog_calendar_event_result', 'nonce' );
		$current = absint( get_current_user_id() );
		$requested = isset( $_POST['user'] ) ? absint( wp_unslash( $_POST['user'] ) ) : 0;
		$user_id = $requested ? $requested : $current;
		$allowed = $user_id === $current && current_user_can( 'swimlog_manage_own_workouts' );
		if ( ! $allowed ) wp_send_json_error( array( 'message' => __( 'You cannot manage these event results.', 'chriss-swim-training-progress-evaluation' ) ), 403 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$event = Event::get_for_user( $id, $user_id );
		if ( ! $event ) wp_send_json_error( array( 'message' => __( 'Event not found.', 'chriss-swim-training-progress-evaluation' ) ), 404 );
		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'read';
		if ( 'save' === $operation ) {
			$time = isset( $_POST['result_time'] ) ? sanitize_text_field( wp_unslash( $_POST['result_time'] ) ) : '';
			$place = isset( $_POST['placement'] ) ? sanitize_text_field( wp_unslash( $_POST['placement'] ) ) : '';
			$notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
			$result = Event::save_result( $id, $user_id, $time, $place, $notes );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			$event = Event::get_for_user( $id, $user_id );
		} elseif ( 'read' !== $operation ) wp_send_json_error( array( 'message' => __( 'Unsupported event action.', 'chriss-swim-training-progress-evaluation' ) ), 400 );
		$ms = null !== $event->result_time_ms ? (int) $event->result_time_ms : null;
		$formatted = '';
		if ( null !== $ms ) {
			$seconds = (int) floor( $ms / 1000 );
			$formatted = sprintf( '%02d:%02d', (int) floor( $seconds / 60 ), $seconds % 60 ) . '.' . sprintf( '%03d', $ms % 1000 );
		}
		wp_send_json_success( array( 'id' => $id, 'result_time' => $formatted, 'placement' => null !== $event->placement ? (int) $event->placement : null, 'notes' => (string) ( $event->notes ?? '' ) ) );
	}

	public static function calendar_plan_action() {
		if ( ! is_user_logged_in() ) wp_send_json_error( array( 'message' => __( 'Authentication required.', 'chriss-swim-training-progress-evaluation' ) ), 401 );
		check_ajax_referer( 'swimlog_calendar_plan', 'nonce' );
		$current = absint( get_current_user_id() );
		$requested = isset( $_POST['user'] ) ? absint( wp_unslash( $_POST['user'] ) ) : 0;
		$user_id = $requested ? $requested : $current;
		$allowed = $user_id === $current && current_user_can( 'swimlog_manage_own_workouts' );
		if ( ! $allowed ) wp_send_json_error( array( 'message' => __( 'You cannot manage this swimmer calendar.', 'chriss-swim-training-progress-evaluation' ) ), 403 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$action = isset( $_POST['plan_action'] ) ? sanitize_key( wp_unslash( $_POST['plan_action'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( 'candidates' === $action ) {
			$result = Planned_Workout::completion_candidates( $id, $user_id );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			wp_send_json_success( array( 'candidates' => $result ) );
		} elseif ( 'associate' === $action ) {
			$workout_id = isset( $_POST['workout_id'] ) ? absint( wp_unslash( $_POST['workout_id'] ) ) : 0;
			$result = Planned_Workout::associate_completed_workout( $id, $user_id, $workout_id );
		} elseif ( 'unlink' === $action ) {
			$result = Planned_Workout::clear_completed_workout( $id, $user_id );
		} elseif ( 'save' === $action ) {
			$existing = $id ? Planned_Workout::get_for_user( $id, $user_id ) : null;
			$data = array();
			foreach ( array( 'planned_date', 'planned_start_time', 'title', 'workout_type', 'planned_distance_m', 'planned_duration_ms', 'pool_length_m', 'pool_course', 'primary_stroke', 'workout_instructions' ) as $key ) {
				$data[ $key ] = isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
			}
			// Calendar deliberately does not receive private notes; preserve them on edit.
			$data['notes'] = $existing ? $existing->notes : '';
			$result = Planned_Workout::save( $user_id, $data, $id );
		} elseif ( 'move' === $action ) {
			$date = isset( $_POST['planned_date'] ) ? sanitize_text_field( wp_unslash( $_POST['planned_date'] ) ) : '';
			$result = Planned_Workout::move( $id, $user_id, $date );
		} elseif ( 'duplicate' === $action ) {
			$date = isset( $_POST['planned_date'] ) ? sanitize_text_field( wp_unslash( $_POST['planned_date'] ) ) : null;
			$result = Planned_Workout::duplicate( $id, $user_id, $date );
		} elseif ( 'duplicate_week' === $action ) {
			$source_start = isset( $_POST['source_start'] ) ? sanitize_text_field( wp_unslash( $_POST['source_start'] ) ) : '';
			$target_start = isset( $_POST['target_start'] ) ? sanitize_text_field( wp_unslash( $_POST['target_start'] ) ) : '';
			$result = Planned_Workout::duplicate_week( $user_id, $source_start, $target_start );
		} elseif ( 'recur' === $action ) {
			$weekdays = isset( $_POST['weekdays'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_POST['weekdays'] ) ) ) : array();
			$end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
			$result = Planned_Workout::recur( $id, $user_id, $weekdays, $end_date );
		} elseif ( 'skip' === $action ) $result = Planned_Workout::set_status( $id, $user_id, 'skipped' );
		elseif ( 'cancel' === $action ) $result = Planned_Workout::set_status( $id, $user_id, 'cancelled' );
		elseif ( 'restore' === $action ) $result = Planned_Workout::set_status( $id, $user_id, 'planned' );
		elseif ( 'delete' === $action ) $result = Planned_Workout::delete( $id, $user_id );
		else $result = new \WP_Error( 'swimlog_calendar_plan_action', __( 'Select a valid planned-workout action.', 'chriss-swim-training-progress-evaluation' ) );
		if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		wp_send_json_success( array( 'id' => is_int( $result ) ? $result : $id ) );
	}

	public static function render_calendar( $attributes ) {
		$user_id = self::calendar_owner( $attributes );
		return self::render_calendar_for_user( $user_id, $attributes );
	}

	/** Render the shared calendar for an explicitly authorized swimmer host such as wp-admin. */
	public static function render_calendar_for_user( $user_id, $attributes = array() ) {
		if ( ! self::calendar_allowed( $user_id ) ) {
			return '<div class="swimlog-calendar swimlog-calendar-unavailable">' . esc_html__( 'Calendar unavailable.', 'chriss-swim-training-progress-evaluation' ) . '</div>';
		}

		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-calendar.php';
		$timezone = wp_timezone();
		$year = isset( $attributes['year'] ) ? absint( $attributes['year'] ) : 0;
		$month = isset( $attributes['month'] ) ? absint( $attributes['month'] ) : 0;
		if ( $year < 1970 || $year > 9999 || $month < 1 || $month > 12 ) {
			$year = (int) wp_date( 'Y', null, $timezone );
			$month = (int) wp_date( 'n', null, $timezone );
		}
		$first = new \DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), $timezone );
		$last = $first->modify( 'last day of this month' );
		$include_land = Land_Activity::authorized( $user_id );
        if ( $include_land ) Land_Activity::no_cache();
		$first_day = Calendar::first_day_for_user( $user_id );
		$target = array( 'sunday' => 0, 'monday' => 1, 'saturday' => 6 )[ $first_day ];
		$grid_start = $first->modify( '-' . ( ( (int) $first->format( 'w' ) - $target + 7 ) % 7 ) . ' days' );
		$days_forward = ( $target + 6 - (int) $last->format( 'w' ) + 7 ) % 7;
		$grid_end = $last->modify( '+' . $days_forward . ' days' );
		$data = Calendar::for_user( $user_id, $grid_start->format( 'Y-m-d' ), $grid_end->format( 'Y-m-d' ), $include_land );
		if ( is_wp_error( $data ) ) {
			return '<div class="swimlog-calendar swimlog-calendar-unavailable">' . esc_html__( 'Calendar unavailable.', 'chriss-swim-training-progress-evaluation' ) . '</div>';
		}
		return self::calendar_month_html( $data, $first, $user_id );
	}

	private static function calendar_owner( $attributes ) {
		if ( ! empty( $attributes['user'] ) ) return absint( $attributes['user'] );
		$post = get_post();
		return ( $post && $post->post_author ) ? (int) $post->post_author : 0;
	}

	private static function calendar_allowed( $user_id ) {
		if ( ! $user_id || ! is_user_logged_in() ) return false;
		if ( get_current_user_id() === $user_id && current_user_can( 'swimlog_view_own_results' ) ) return true;
		return current_user_can( 'swimlog_manage_all_users' );
	}

	private static function calendar_month_html( $data, $month, $user_id ) {
		$first_day = $data['range']['first_day'];
		$labels = array(
			'sunday' => array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ),
			'monday' => array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ),
			'saturday' => array( 'Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri' ),
		);
		$target = array( 'sunday' => 0, 'monday' => 1, 'saturday' => 6 )[ $first_day ];
		$days_back = ( (int) $month->format( 'w' ) - $target + 7 ) % 7;
		$grid_start = $month->modify( '-' . $days_back . ' days' );
		$grid_end = $month->modify( 'last day of this month' );
		$days_forward = ( $target + 6 - (int) $grid_end->format( 'w' ) + 7 ) % 7;
		$grid_end = $grid_end->modify( '+' . $days_forward . ' days' );
		$items = array();
		foreach ( $data['workouts'] as $workout ) {
			$date = substr( $workout['workout_start'], 0, 10 );
			$items[ $date ][] = self::calendar_workout_html( $workout, $user_id );
		}
		foreach ( $data['planned_workouts'] as $planned_workout ) {
			$items[ $planned_workout['planned_date'] ][] = self::calendar_planned_workout_html( $planned_workout, $user_id );
		}
		foreach ( $data['events'] as $event ) {
			$items[ $event['event_date'] ][] = self::calendar_event_html( $event );
		}
		foreach ( $data['goals'] ?? array() as $goal ) {
			$items[ $goal['date'] ][] = self::calendar_goal_html( $goal );
		}
		wp_enqueue_style( 'swimlog-calendar' );
		wp_enqueue_script( 'swimlog-calendar-view' );
		$rest_url = rest_url( 'swimlog/v1/calendar' );
        $workout_detail_url = admin_url( 'admin.php?page=swimlog-workouts&workout_id=' );
        $goals_url = admin_url( 'admin.php?page=swimlog-goals' );
        if ( function_exists( 'is_admin' ) && is_admin() && class_exists( __NAMESPACE__ . '\\Admin_UI' ) ) {
            $workout_detail_url = Admin_UI::url( array( 'page' => 'swimlog-workouts' ), $user_id ) . '&workout_id=';
            $goals_url = Admin_UI::url( array( 'page' => 'swimlog-goals' ), $user_id );
        }
		$health_enabled = (int) get_current_user_id() === (int) $user_id && current_user_can( 'swimlog_manage_own_workouts' );
		$unit_preferences = Unit_Preferences::get( $user_id );
		$html = '<section class="swimlog-calendar" data-health-enabled="' . ( $health_enabled ? '1' : '0' ) . '" data-unit-preferences="' . esc_attr( wp_json_encode( $unit_preferences ) ) . '" data-swimlog-calendar="1" data-rest-url="' . esc_url( $rest_url ) . '" data-user="' . esc_attr( $user_id ) . '" data-year="' . esc_attr( $month->format( 'Y' ) ) . '" data-month="' . esc_attr( $month->format( 'n' ) ) . '" data-first-day="' . esc_attr( $first_day ) . '" data-site-today="' . esc_attr( wp_date( 'Y-m-d', null, wp_timezone() ) ) . '" data-workout-detail-url="' . esc_url( $workout_detail_url ) . '" data-goals-url="' . esc_url( $goals_url ) . '" aria-label="' . esc_attr__( 'Swim Training Calendar', 'chriss-swim-training-progress-evaluation' ) . '">';
		$html .= '<div class="swimlog-calendar-toolbar">';
		$html .= '<div class="swimlog-calendar-nav" aria-label="' . esc_attr__( 'Calendar navigation', 'chriss-swim-training-progress-evaluation' ) . '"><button type="button" class="swimlog-calendar-button" data-calendar-action="previous">' . esc_html__( 'Previous', 'chriss-swim-training-progress-evaluation' ) . '</button><button type="button" class="swimlog-calendar-button" data-calendar-action="today">' . esc_html__( 'Today', 'chriss-swim-training-progress-evaluation' ) . '</button><button type="button" class="swimlog-calendar-button" data-calendar-action="next">' . esc_html__( 'Next', 'chriss-swim-training-progress-evaluation' ) . '</button></div>';
		$html .= '<div class="swimlog-calendar-view-switch" aria-label="' . esc_attr__( 'Calendar view', 'chriss-swim-training-progress-evaluation' ) . '"><button type="button" class="swimlog-calendar-button is-active" data-calendar-view="month" aria-pressed="true">' . esc_html__( 'Month', 'chriss-swim-training-progress-evaluation' ) . '</button><button type="button" class="swimlog-calendar-button" data-calendar-view="week" aria-pressed="false">' . esc_html__( 'Week', 'chriss-swim-training-progress-evaluation' ) . '</button></div>';
		$html .= '<div class="swimlog-calendar-jump"><label>' . esc_html__( 'Go to date', 'chriss-swim-training-progress-evaluation' ) . ' <input type="date" data-calendar-go-date></label><button type="button" class="swimlog-calendar-button" data-calendar-go>' . esc_html__( 'Go', 'chriss-swim-training-progress-evaluation' ) . '</button></div>';
		$html .= '</div><h2 class="swimlog-calendar-title" id="swimlog-calendar-title-' . esc_attr( $user_id ) . '" tabindex="-1">' . esc_html( wp_date( 'F Y', $month->getTimestamp(), $month->getTimezone() ) ) . '</h2>';
		$html .= '<div class="swimlog-calendar-status" role="status" aria-live="polite"></div>';
		$html .= '<div class="swimlog-calendar-grid" role="grid" aria-labelledby="swimlog-calendar-title-' . esc_attr( $user_id ) . '">';
		foreach ( $labels[ $first_day ] as $label ) $html .= '<div class="swimlog-calendar-weekday" role="columnheader">' . esc_html( $label ) . '</div>';
		$day_count = 0;
		$week_index = 0;
		for ( $date = $grid_start; $date <= $grid_end; $date = $date->modify( '+1 day' ) ) {
			$key = $date->format( 'Y-m-d' );$outside = $date->format( 'm' ) !== $month->format( 'm' );
			$html .= '<div class="swimlog-calendar-day' . ( $outside ? ' is-outside-month' : '' ) . '" role="gridcell" data-date="' . esc_attr( $key ) . '"><button type="button" class="swimlog-calendar-date swimlog-calendar-day-toggle" data-calendar-day="' . esc_attr( $key ) . '" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr( sprintf( /* translators: %s: full calendar date. */ __( 'Open day details for %s', 'chriss-swim-training-progress-evaluation' ), wp_date( 'l, F j, Y', $date->getTimestamp(), $date->getTimezone() ) ) ) . '">' . esc_html( $date->format( 'j' ) ) . '</button>';
			if ( $key >= wp_date( 'Y-m-d', null, wp_timezone() ) ) $html .= '<button type="button" class="swimlog-calendar-plan-date" data-calendar-plan-date="' . esc_attr( $key ) . '">' . esc_html__( 'Plan workout', 'chriss-swim-training-progress-evaluation' ) . '</button>';
			if ( ! empty( $items[ $key ] ) ) $html .= implode( '', $items[ $key ] );
			$html .= '</div>';
			$day_count++;
			if ( 0 === $day_count % 7 ) {
				if ( isset( $data['weeks'][ $week_index ] ) ) $html .= self::calendar_week_summary_html( $data['weeks'][ $week_index ] );
				$week_index++;
			}
		}
		$html .= '</div><div class="swimlog-calendar-agenda" data-calendar-agenda="1" aria-label="' . esc_attr__( 'Calendar agenda', 'chriss-swim-training-progress-evaluation' ) . '"></div><div class="swimlog-calendar-detail" data-calendar-detail="1" hidden role="region" aria-label="' . esc_attr__( 'Workout details', 'chriss-swim-training-progress-evaluation' ) . '"></div></section>';
		return $html;
	}

	/** Render the activity totals beneath a calendar week, matching the standalone calendar. */
	private static function calendar_week_summary_html( $week ) {
		$start = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $week['start'], wp_timezone() );
		if ( ! $start ) return '';
		$swimming = number_format_i18n( (float) $week['distance_m'], ( (float) $week['distance_m'] === floor( (float) $week['distance_m'] ) ) ? 0 : 1 ) . ' m';
		/* translators: %s: date on which this calendar week starts. */
		$week_label = sprintf( __( 'Week of %s', 'chriss-swim-training-progress-evaluation' ), wp_date( 'M j', $start->getTimestamp(), $start->getTimezone() ) );
		/* translators: 1: weekly swimming distance; 2: number of swim sessions. */
		$swimming_label = sprintf( __( 'Swimming: %1$s · %2$s sessions', 'chriss-swim-training-progress-evaluation' ), $swimming, number_format_i18n( (int) $week['workout_count'] ) );
		$html = '<div class="swimlog-calendar-week-summary"><strong>' . esc_html( $week_label ) . '</strong><span>' . esc_html( $swimming_label ) . '</span>';
		foreach ( array( 'running' => __( 'Running', 'chriss-swim-training-progress-evaluation' ), 'walking' => __( 'Walking', 'chriss-swim-training-progress-evaluation' ), 'cycling' => __( 'Cycling', 'chriss-swim-training-progress-evaluation' ), 'hiking' => __( 'Hiking', 'chriss-swim-training-progress-evaluation' ), 'indoor_rowing' => __( 'Indoor Rowing', 'chriss-swim-training-progress-evaluation' ) ) as $sport => $label ) {
			$count = (int) ( $week[ $sport . '_count' ] ?? 0 );
			if ( ! $count ) continue;
			$known = (int) ( $week[ $sport . '_distance_samples' ] ?? 0 );
			$distance = $known ? number_format_i18n( (float) $week[ $sport . '_distance_m' ], ( (float) $week[ $sport . '_distance_m' ] === floor( (float) $week[ $sport . '_distance_m' ] ) ) ? 0 : 1 ) . ' m' : __( 'Distance unavailable', 'chriss-swim-training-progress-evaluation' );
			$html .= '<span>' . esc_html( $label . ': ' . $distance ) . '</span>';
		}
		return $html . '</div>';
	}

	private static function calendar_distance_text( $meters, $type, $course, $owner ) {
		if ( null === $meters ) return '';
		if ( Land_Activity::is_land( $type ) ) return Unit_Preferences::distance( $meters, $type, $owner );
		$unit = 'pool' === $type && 'yd' === $course ? 'yd' : 'm';
		$value = 'yd' === $unit ? (float) $meters / 0.9144 : (float) $meters;
		return number_format_i18n( $value, 0 ) . ' ' . $unit;
	}

	private static function calendar_workout_html( $workout, $owner ) {
		$labels = Land_Activity::labels();
        $type = $labels[$workout['workout_type']] ?? ( 'open_water' === $workout['workout_type'] ? __( 'Open Water', 'chriss-swim-training-progress-evaluation' ) : __( 'Pool Swim', 'chriss-swim-training-progress-evaluation' ) );
        if ( 'running' === $workout['workout_type'] ) $type = '🏃 ' . $type;
        if ( 'walking' === $workout['workout_type'] ) $type = '🚶 ' . $type;
        if ( 'cycling' === $workout['workout_type'] ) $type = '🚴 ' . $type;
        if ( 'hiking' === $workout['workout_type'] ) $type = '🥾 ' . $type;
        if ( 'indoor_rowing' === $workout['workout_type'] ) $type = '🚣 ' . $type;
		$parts = array( esc_html( $type ) );
		if ( null !== $workout['total_distance_m'] ) $parts[] = esc_html( self::calendar_distance_text( $workout['total_distance_m'], $workout['workout_type'], $workout['pool_length_unit'], $owner ) );
		$active = (int) ( $workout['moving_time_ms'] ?: $workout['elapsed_time_ms'] );
		if ( $active > 0 ) $parts[] = esc_html( self::calendar_duration( $active ) );
		$detail = wp_json_encode( array(
			'id' => (int) $workout['id'],
			'has_personal_best' => ! empty( $workout['has_personal_best'] ),
			'workout_type' => $workout['workout_type'],
            'activity_environment' => $workout['activity_environment'] ?? null,
			'workout_start' => $workout['workout_start'],
			'location' => $workout['location'],
			'total_distance_m' => $workout['total_distance_m'],
			'elapsed_time_ms' => $workout['elapsed_time_ms'],
			'moving_time_ms' => $workout['moving_time_ms'],
			'pool_length_m' => $workout['pool_length_m'],
			'original_pool_length' => $workout['original_pool_length'],
			'pool_length_unit' => $workout['pool_length_unit'],
			'primary_stroke' => $workout['primary_stroke'],
		) );
		return '<button type="button" class="swimlog-calendar-item swimlog-calendar-workout' . ( ! empty( $workout['matched_to_plan'] ) ? ' is-matched-to-plan' : '' ) . '" data-calendar-workout="' . esc_attr( $detail ) . '" aria-expanded="false" aria-controls="swimlog-calendar-detail-' . esc_attr( $workout['id'] ) . '"><span class="swimlog-calendar-kind">' . esc_html__( 'Recorded', 'chriss-swim-training-progress-evaluation' ) . '</span>' . ( ! empty( $workout['has_personal_best'] ) ? '<span class="swimlog-calendar-personal-best" aria-label="Personal best" title="Personal best">★</span>' : '' ) . implode( '<span aria-hidden="true"> · </span>', $parts ) . '</button>';
	}

	private static function calendar_planned_workout_html( $plan, $owner ) {
		$title = '' !== trim( $plan['title'] ) ? $plan['title'] : __( 'Planned Workout', 'chriss-swim-training-progress-evaluation' );
		$parts = array( '<strong>' . esc_html( $title ) . '</strong>' );
		if ( null !== $plan['planned_distance_m'] ) $parts[] = esc_html( self::calendar_distance_text( $plan['planned_distance_m'], $plan['workout_type'], $plan['pool_course'], $owner ) );
		if ( null !== $plan['planned_duration_ms'] && $plan['planned_duration_ms'] > 0 ) $parts[] = esc_html( self::calendar_duration( $plan['planned_duration_ms'] ) );
		$detail = wp_json_encode( $plan );
		return '<button type="button" class="swimlog-calendar-item swimlog-calendar-planned-workout status-' . esc_attr( $plan['status'] ) . '" data-calendar-planned-workout="' . esc_attr( $detail ) . '" aria-expanded="false" aria-controls="swimlog-calendar-detail-plan-' . esc_attr( $plan['id'] ) . '"><span class="swimlog-calendar-kind">' . esc_html__( 'Planned', 'chriss-swim-training-progress-evaluation' ) . '</span>' . implode( '<span aria-hidden="true"> · </span>', $parts ) . '</button>';
	}

	private static function calendar_event_html( $event ) {
		$name = '' !== trim( $event['event_name'] ) ? $event['event_name'] : __( 'Swim Event', 'chriss-swim-training-progress-evaluation' );
		return '<button type="button" class="swimlog-calendar-item swimlog-calendar-event" data-calendar-event="' . esc_attr( wp_json_encode( $event ) ) . '" aria-expanded="false" aria-controls="swimlog-calendar-detail-event-' . esc_attr( $event['id'] ) . '"><span class="swimlog-calendar-kind">' . esc_html__( 'Event', 'chriss-swim-training-progress-evaluation' ) . '</span><strong>' . esc_html( $name ) . '</strong></button>';
	}

	private static function calendar_goal_html( $goal ) {
		$marker = 'goal_due' === $goal['marker'] ? __( 'Due', 'chriss-swim-training-progress-evaluation' ) : ( 'goal_start' === $goal['marker'] ? __( 'Starts', 'chriss-swim-training-progress-evaluation' ) : ( 'goal_start_end' === $goal['marker'] ? __( 'Starts and ends', 'chriss-swim-training-progress-evaluation' ) : __( 'Ends', 'chriss-swim-training-progress-evaluation' ) ) );
		$detail = wp_json_encode( $goal );
		return '<button type="button" class="swimlog-calendar-item swimlog-calendar-goal status-' . esc_attr( $goal['status'] ) . '" data-calendar-goal="' . esc_attr( $detail ) . '" aria-expanded="false" aria-controls="swimlog-calendar-detail-goal-' . esc_attr( $goal['id'] . '-' . $goal['marker'] ) . '"><span class="swimlog-calendar-kind">' . esc_html__( 'Goal', 'chriss-swim-training-progress-evaluation' ) . ' · ' . esc_html( $marker ) . '</span><strong>' . esc_html( $goal['title'] ) . '</strong></button>';
	}

	private static function calendar_duration( $milliseconds ) {
		$minutes = (int) floor( $milliseconds / 60000 );
		$hours = (int) floor( $minutes / 60 );$minutes %= 60;
		return $hours > 0 ? sprintf( '%dh %02dm', $hours, $minutes ) : sprintf( '%dm', $minutes );
	}

	private static function title_attribute( $attributes ) {
		$mode = isset( $attributes['titleMode'] ) ? sanitize_key( $attributes['titleMode'] ) : 'default';
		if ( 'hidden' === $mode ) {
			return 'no';
		}
		if ( 'custom' === $mode ) {
			return sanitize_text_field( isset( $attributes['customTitle'] ) ? $attributes['customTitle'] : '' );
		}
		return 'yes';
	}
}


