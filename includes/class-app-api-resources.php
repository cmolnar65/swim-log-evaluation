<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Scoped owner-only mutation routes for app user resources. */
final class App_API_Resources {
	const WORKOUTS_SCOPE = 'workouts:write';
	const GOALS_SCOPE = 'goals:write';
	const PLANNING_SCOPE = 'planning:write';
	const EVENTS_SCOPE = 'events:write';

	public static function register( $namespace ) {
		$read = array( 'SwimLogEvaluation\\REST_API', 'permission' );
		register_rest_route( $namespace, '/me/heart-rate-zones', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'heart_rate_zone_preferences' ), 'permission_callback' => $read ),
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_heart_rate_zone_preferences' ), 'permission_callback' => array( __CLASS__, 'zone_preferences_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/heart-rate-zones', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_heart_rate_zones' ), 'permission_callback' => $read,
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/heart-rate-samples', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_heart_rate_samples' ), 'permission_callback' => $read,
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/regenerate-structure', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'preview_regeneration' ), 'permission_callback' => $read ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apply_regeneration' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/import-reviews', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'pending_uploads' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ),
		) );
		register_rest_route( $namespace, '/workouts/import-reviews/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'pending_upload' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'resolve_upload' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/training-plan-collections', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'training_collections' ), 'permission_callback' => $read,
		) );
		register_rest_route( $namespace, '/training-plan-collections/(?P<id>\d+)/schedule', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'training_collection_workouts' ), 'permission_callback' => $read ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'schedule_training_collection' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/source-history', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_sources' ), 'permission_callback' => array( __CLASS__, 'workout_sources_permission' ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/associations', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_associations' ), 'permission_callback' => $read ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'unlink_workout_association' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/visibility', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'get_workout_visibility' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_workout_visibility' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_workout' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/import', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'import_workout_file' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)', array(
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_workout' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
			array( 'methods' => \WP_REST_Server::DELETABLE, 'callback' => array( __CLASS__, 'delete_workout' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/edit-metadata', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_edit_metadata' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/rebuild', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_rebuild_status' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rebuild_workout' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/manual-document', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'manual_workout_document' ), 'permission_callback' => $read ),
		) );

		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/photos', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_photos' ), 'permission_callback' => $read ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_workout_photo' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/workouts/(?P<id>\d+)/photos/(?P<photo_id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'workout_photo' ), 'permission_callback' => $read ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'remove_workout_photo' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );

		register_rest_route( $namespace, '/locations', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'locations' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_location' ), 'permission_callback' => array( __CLASS__, 'workouts_write_permission' ) ),
		) );

		register_rest_route( $namespace, '/goals', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'goals' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_goal' ), 'permission_callback' => array( __CLASS__, 'goals_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/goals/(?P<id>\d+)', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'goal' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::EDITABLE, 'callback' => array( __CLASS__, 'update_goal' ), 'permission_callback' => array( __CLASS__, 'goals_write_permission' ) ),
			array( 'methods' => \WP_REST_Server::DELETABLE, 'callback' => array( __CLASS__, 'delete_goal' ), 'permission_callback' => array( __CLASS__, 'goals_write_permission' ) ),
		) );

		register_rest_route( $namespace, '/goals/(?P<id>\d+)/achievements', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'goal_achievements' ), 'permission_callback' => $read ),
		) );

		register_rest_route( $namespace, '/planned-workouts', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'planned_workouts' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_planned_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/from-swim/(?P<id>\d+)', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'preview_recorded_plan' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_recorded_plan' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/duplicate-week', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'duplicate_planned_week' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'planned_workout' ), 'permission_callback' => $read ),
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_planned_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
			array( 'methods' => \WP_REST_Server::DELETABLE, 'callback' => array( __CLASS__, 'delete_planned_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/move', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'move_planned_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/duplicate', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'duplicate_planned_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/recurrence', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'recur_planned_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/status', array(
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'set_planned_workout_status' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/completion-candidates', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'planned_completion_candidates' ), 'permission_callback' => $read ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/completed-workout', array(
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'associate_completed_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/planned-workouts/(?P<id>\d+)/structure', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'planned_structure' ), 'permission_callback' => $read ),
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'link_planned_structure' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );

		register_rest_route( $namespace, '/structured-workouts', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'structured_workouts' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_structured_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/structured-workouts/(?P<id>\d+)/export/(?P<format>fit|pdf|txt)', array(
			'methods' => 'GET', 'callback' => array( __CLASS__, 'export_structure' ), 'permission_callback' => $read,
		) );
		foreach ( array( 'preview' => 'preview_training_pdf', 'import' => 'import_training_pdf' ) as $action => $callback ) {
			register_rest_route( $namespace, '/structured-workouts/pdf/' . $action, array(
				'methods' => 'POST', 'callback' => array( __CLASS__, $callback ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ),
			) );
		}
		register_rest_route( $namespace, '/structured-workouts/(?P<id>\d+)', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'structured_workout' ), 'permission_callback' => $read ),
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_structured_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
			array( 'methods' => \WP_REST_Server::DELETABLE, 'callback' => array( __CLASS__, 'delete_structured_workout' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/structured-workouts/(?P<id>\d+)/lifecycle', array(
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'structured_workout_lifecycle' ), 'permission_callback' => array( __CLASS__, 'planning_write_permission' ) ),
		) );

		register_rest_route( $namespace, '/event-records', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'event_records' ), 'permission_callback' => $read ),
			array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( __CLASS__, 'create_event_record' ), 'permission_callback' => array( __CLASS__, 'events_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/event-records/(?P<id>\d+)', array(
			array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( __CLASS__, 'event_record' ), 'permission_callback' => $read ),
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_event_record' ), 'permission_callback' => array( __CLASS__, 'events_write_permission' ) ),
			array( 'methods' => \WP_REST_Server::DELETABLE, 'callback' => array( __CLASS__, 'delete_event_record' ), 'permission_callback' => array( __CLASS__, 'events_write_permission' ) ),
		) );
		register_rest_route( $namespace, '/event-records/(?P<id>\d+)/result', array(
			array( 'methods' => 'PATCH', 'callback' => array( __CLASS__, 'update_event_result' ), 'permission_callback' => array( __CLASS__, 'events_write_permission' ) ),
		) );
	}

	private static function scope_permission( $request, $scope ) {
		$header = trim( (string) $request->get_header( 'authorization' ) );
		if ( ! preg_match( '/^Bearer\s+(slapi_[A-Za-z0-9_-]+)$/iD', $header, $match ) ) return false;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
		$owner = App_API_Tokens::owner_for_token( $match[1], $scope );
		if ( ! $owner ) return false;
		wp_set_current_user( $owner );
		return (int) get_current_user_id() === (int) $owner;
	}

	public static function workouts_write_permission( $request ) { return self::scope_permission( $request, self::WORKOUTS_SCOPE ); }
	public static function goals_write_permission( $request ) { return self::scope_permission( $request, self::GOALS_SCOPE ); }
	public static function planning_write_permission( $request ) { return self::scope_permission( $request, self::PLANNING_SCOPE ); }
	public static function events_write_permission( $request ) { return self::scope_permission( $request, self::EVENTS_SCOPE ); }

	private static function json_payload( $request, $allowed, $required = array() ) {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) ) return self::error( 'swimlog_api_payload', __( 'Provide a JSON object.', 'chriss-swim-training-progress-evaluation' ), 400 );
		if ( array_diff( array_keys( $payload ), $allowed ) || array_diff( $required, array_keys( $payload ) ) ) return self::error( 'swimlog_api_payload_fields', __( 'The request contains unsupported or missing fields.', 'chriss-swim-training-progress-evaluation' ), 400 );
		return $payload;
	}

	private static function error( $code, $message, $status ) {
		return new \WP_Error( $code, $message, array( 'status' => (int) $status ) );
	}

	private static function service_error( $result, $fallback = 400 ) {
		if ( ! is_wp_error( $result ) ) return $result;
		$code = (string) $result->get_error_code();
		$data = $result->get_error_data();
		if ( ! is_array( $data ) ) $data = array();
		if ( ! isset( $data['status'] ) ) {
			if ( false !== strpos( $code, 'not_found' ) || false !== strpos( $code, 'manual_not_found' ) ) $data['status'] = 404;
			elseif ( false !== strpos( $code, 'locked' ) || false !== strpos( $code, 'referenced' ) || false !== strpos( $code, 'history' ) ) $data['status'] = 409;
			elseif ( false !== strpos( $code, 'save' ) || false !== strpos( $code, 'update' ) || false !== strpos( $code, 'delete' ) || false !== strpos( $code, 'transaction' ) ) $data['status'] = 500;
			else $data['status'] = (int) $fallback;
		}
		return new \WP_Error( $code, $result->get_error_message(), $data );
	}

	private static function response( $data, $status = 200 ) {
		$response = rest_ensure_response( $data );
		if ( is_object( $response ) && method_exists( $response, 'header' ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			if ( $status ) $response->set_status( (int) $status );
		}
		return $response;
	}

	private static function owner() { return (int) get_current_user_id(); }

	public static function zone_preferences_write_permission( $request ) {
		return self::scope_permission( $request, 'preferences:write' );
	}

	public static function heart_rate_zone_preferences() {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-heart-rate-zones.php';
		return self::response( array( 'starts' => Heart_Rate_Zones::get_starts( self::owner() ) ) );
	}

	public static function update_heart_rate_zone_preferences( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-heart-rate-zones.php';
		$payload = self::json_payload( $request, array( 'starts' ), array( 'starts' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! is_array( $payload['starts'] ) || array_filter( $payload['starts'], static function ( $value ) { return ! is_int( $value ) && ! is_string( $value ); } ) ) {
			return self::error( 'swimlog_hr_zones', __( 'Provide five ascending BPM values, or an empty list.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		$starts = Heart_Rate_Zones::sanitize_starts( $payload['starts'] );
		if ( is_wp_error( $starts ) ) return self::service_error( $starts );
		Heart_Rate_Zones::save_starts( self::owner(), $starts );
		if ( $starts !== Heart_Rate_Zones::get_starts( self::owner() ) ) {
			return self::error( 'swimlog_hr_zones_save', __( 'Could not save heart-rate zones.', 'chriss-swim-training-progress-evaluation' ), 500 );
		}
		return self::response( array( 'starts' => $starts ) );
	}

	public static function workout_heart_rate_zones( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-heart-rate-zones.php';
		$owner = self::owner();
		$workout = Workout::get_for_user( absint( $request['id'] ), $owner );
		if ( ! $workout ) return self::error( 'swimlog_workout_not_found', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$starts = Heart_Rate_Zones::get_starts( $owner );
		$analysis = $starts ? Heart_Rate_Zones::analyze( Heart_Rate_Zones::samples_for_workout( $workout->id, $owner ), $starts, $workout->elapsed_time_ms ?? null ) : null;
		return self::response( array( 'configured' => ! empty( $starts ), 'analysis' => $analysis ) );
	}

	/** Return the authenticated owner's timestamped workout HR samples for a permitted export target. */
	public static function workout_heart_rate_samples( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-heart-rate-zones.php';
		$owner = self::owner();
		$id = absint( $request['id'] );
		$workout = Workout::get_for_user( $id, $owner );
		if ( ! $workout ) return self::error( 'swimlog_workout_not_found', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$samples = array();
		foreach ( Heart_Rate_Zones::trackpoint_samples_for_workout( $id, $owner ) as $sample ) {
			if ( ! isset( $sample['timestamp'], $sample['bpm'] ) ) continue;
			$samples[] = array( 'time_utc' => gmdate( 'Y-m-d H:i:s', (int) $sample['timestamp'] ), 'beats_per_minute' => (int) $sample['bpm'] );
		}
		return self::response( array( 'workout_id' => $id, 'samples' => $samples ) );
	}

	private static function regeneration_candidate( $id ) {
		foreach ( array( 'planned-workout', 'structured-workout', 'structured-workout-store', 'planned-structure-link', 'structured-workout-parser' ) as $service ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-' . $service . '.php';
		}
		$owner = self::owner();
		$plan = Planned_Workout::get_for_user( $id, $owner );
		$linked = $plan ? Planned_Structure_Link::for_plan( $id, $owner ) : null;
		if ( is_wp_error( $linked ) ) return $linked;
		if ( ! $linked ) return self::error( 'swimlog_structure_not_found', __( 'A linked prescription is required.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$locked = Structured_Workout_Store::is_locked( $linked['id'], $owner );
		if ( is_wp_error( $locked ) ) return $locked;
		if ( $locked ) return self::error( 'swimlog_structure_locked', __( 'This prescription has recorded history and cannot be regenerated.', 'chriss-swim-training-progress-evaluation' ), 409 );
		$unit = in_array( $plan->pool_course, array( 'm', 'yd' ), true ) ? $plan->pool_course : '';
		$parsed = Structured_Workout_Parser::parse( $plan->workout_instructions, $unit );
		if ( is_wp_error( $parsed ) ) return $parsed;
		$hash = hash( 'sha256', wp_json_encode( array( $id, $linked['id'], $linked['title'], $linked['document'], $plan->workout_instructions, $unit ) ) );
		return array( 'linked' => $linked, 'parsed' => $parsed, 'preview_hash' => $hash );
	}

	public static function preview_regeneration( $request ) {
		$result = self::regeneration_candidate( absint( $request['id'] ) );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		return self::response( array(
			'title' => $result['linked']['title'],
			'current_document' => $result['linked']['document'],
			'document' => $result['parsed']['document'],
			'warnings' => $result['parsed']['warnings'] ?? array(),
			'preview_hash' => $result['preview_hash'],
		) );
	}

	public static function apply_regeneration( $request ) {
		$payload = self::json_payload( $request, array( 'preview_hash' ), array( 'preview_hash' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		$result = self::regeneration_candidate( absint( $request['id'] ) );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		if ( ! is_string( $payload['preview_hash'] ) || ! hash_equals( $result['preview_hash'], $payload['preview_hash'] ) ) {
			return self::error( 'swimlog_regeneration_stale', __( 'The plan or prescription changed. Preview it again.', 'chriss-swim-training-progress-evaluation' ), 409 );
		}
		$linked = $result['linked'];
		$saved = Structured_Workout_Store::save( self::owner(), $linked['title'], $result['parsed']['document'], $linked['id'] );
		return is_wp_error( $saved ) ? self::service_error( $saved ) : self::response( array( 'structure_id' => (int) $saved ) );
	}

	private static function upload_review_summary( $row ) {
		return array(
			'id' => (int) $row->id,
			'source' => (string) $row->source_type,
			'existing' => array(
				'id' => (int) $row->workout_id, 'start' => $row->candidate_start, 'type' => $row->candidate_type,
				'distance_m' => $row->candidate_distance_m, 'duration_ms' => $row->candidate_elapsed_ms,
			),
		);
	}

	public static function pending_uploads() {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-importer.php';
		return self::response( array( 'reviews' => array_map( array( __CLASS__, 'upload_review_summary' ), (array) Importer::pending_all_for_user( self::owner() ) ) ) );
	}

	public static function pending_upload( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-importer.php';
		$row = Importer::pending_for_user( absint( $request['id'] ), self::owner() );
		if ( ! $row ) return self::error( 'swimlog_pending_not_found', 'Pending upload not found.', 404 );
		if ( ! $row->stored_path || ! is_readable( $row->stored_path ) ) return self::error( 'swimlog_pending_source', 'The preserved upload is unavailable.', 409 );
		$parsed = Importer::parse_source( $row->source_type, $row->stored_path );
		if ( is_wp_error( $parsed ) ) return self::error( 'swimlog_pending_parse', 'The preserved upload could not be read.', 422 );
		$workout = $parsed['workout'] ?? array();
		$result = self::upload_review_summary( $row );
		$result['incoming'] = array( 'start' => $workout['workout_start'] ?? null, 'type' => $workout['workout_type'] ?? null, 'distance_m' => $workout['total_distance_m'] ?? null, 'duration_ms' => $workout['elapsed_time_ms'] ?? null );
		return self::response( $result );
	}

	public static function resolve_upload( $request ) {
		$payload = self::json_payload( $request, array( 'choice', 'location_id' ), array( 'choice' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! in_array( $payload['choice'], array( 'attach', 'separate' ), true ) ) return self::error( 'swimlog_pending_choice', 'Choose attach or separate.', 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-importer.php';
		$id = absint( $request['id'] );
		$row = Importer::pending_for_user( $id, self::owner() );
		if ( ! $row ) return self::error( 'swimlog_pending_not_found', 'Pending upload not found.', 404 );
		if ( isset( $payload['location_id'] ) && ( ! is_int( $payload['location_id'] ) || $payload['location_id'] < 1 ) ) {
			return self::error( 'swimlog_pending_location', 'Choose a valid location.', 400 );
		}
		$location = $payload['location_id'] ?? Importer::pending_location( self::owner(), $id );
		if ( ! $location && 'attach' === $payload['choice'] ) $location = absint( $row->candidate_location_id );
		$result = Importer::resolve_pending( $id, self::owner(), $payload['choice'], $location );
		if ( is_wp_error( $result ) ) return self::error( 'swimlog_pending_conflict', 'The upload could not be resolved. Refresh the review before trying again.', 409 );
		return self::response( array( 'workout_id' => (int) $result['workout_id'], 'attached' => (bool) $result['attached'] ) );
	}

	public static function training_collections() {
		self::load_training_pdf_services();
		$posts = get_posts( array( 'post_type' => Training_Plan_Collection::post_types(), 'author' => self::owner(), 'post_status' => 'private', 'posts_per_page' => 100 ) );
		return self::response( array( 'collections' => array_map( static function ( $post ) {
			return array( 'id' => (int) $post->ID, 'title' => $post->post_title );
		}, $posts ) ) );
	}

	public static function training_collection_workouts( $request ) {
		self::load_training_pdf_services();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-structure-link.php';
		$id = absint( $request['id'] );
		$owner = self::owner();
		$plan = Training_Plan_Collection::get( $id, $owner );
		if ( is_wp_error( $plan ) ) return self::service_error( $plan, 404 );
		$workouts = Training_Plan_Collection::workouts( $owner, $id );
		if ( is_wp_error( $workouts ) ) return self::service_error( $workouts );
		return self::response( array( 'title' => $plan->post_title, 'workouts' => array_map( static function ( $post ) {
			return array( 'id' => (int) $post->ID, 'title' => $post->post_title, 'scheduled' => (bool) get_post_meta( $post->ID, Planned_Structure_Link::META_KEY, true ) );
		}, $workouts ) ) );
	}

	public static function schedule_training_collection( $request ) {
		$payload = self::json_payload( $request, array( 'assignments' ), array( 'assignments' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		self::load_training_pdf_services();
		foreach ( array( 'planned-workout', 'planned-structure-link', 'training-plan-scheduler' ) as $service ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-' . $service . '.php';
		}
		$result = Training_Plan_Scheduler::schedule( self::owner(), absint( $request['id'] ), $payload['assignments'] );
		return is_wp_error( $result ) ? self::service_error( $result ) : self::response( array( 'planned_ids' => $result ), 201 );
	}

	public static function workout_sources_permission( $request ) {
		return self::scope_permission( $request, 'imports:read' );
	}

	public static function workout_sources( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$owner = self::owner();
		$id = absint( $request['id'] );
		$workout = Workout::get_for_user( $id, $owner );
		if ( ! $workout ) return self::error( 'swimlog_workout_not_found', 'Workout not found.', 404 );
		$authoritative = absint( $workout->authoritative_import_id ?? 0 );
		$sources = array_map( static function ( $row ) use ( $authoritative ) {
			return array( 'type' => (string) $row->source_type, 'status' => (string) $row->import_status,
				'imported_at' => $row->imported_at, 'authoritative' => $authoritative === (int) $row->id );
		}, (array) Workout::imports( $id, $owner ) );
		return self::response( array( 'workout_source' => (string) $workout->source_type, 'sources' => $sources ) );
	}

	private static function recorded_associations( $id ) {
		foreach ( array( 'workout', 'planned-workout', 'structured-workout-store', 'planned-structure-link' ) as $service ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-' . $service . '.php';
		}
		$owner = self::owner();
		if ( ! Workout::get_for_user( $id, $owner ) ) return self::error( 'swimlog_workout_not_found', 'Workout not found.', 404 );
		$plan = Planned_Workout::for_completed_workout( $id, $owner );
		if ( is_wp_error( $plan ) ) return $plan;
		$structure = $plan ? Planned_Structure_Link::for_plan( $plan->id, $owner ) : null;
		if ( is_wp_error( $structure ) ) return $structure;
		return array( 'plan' => $plan, 'structure' => $structure );
	}

	public static function workout_associations( $request ) {
		$links = self::recorded_associations( absint( $request['id'] ) );
		if ( is_wp_error( $links ) ) return self::service_error( $links );
		$plan = $links['plan'];
		$structure = $links['structure'];
		return self::response( array(
			'plan' => $plan ? array( 'id' => (int) $plan->id, 'title' => $plan->title ) : null,
			'structure' => $structure ? array( 'id' => (int) $structure['id'], 'title' => $structure['title'] ) : null,
		) );
	}

	public static function unlink_workout_association( $request ) {
		$payload = self::json_payload( $request, array( 'kind', 'plan_id', 'structure_id' ), array( 'kind', 'plan_id' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! in_array( $payload['kind'], array( 'plan', 'structure' ), true ) || ! is_int( $payload['plan_id'] ) ) {
			return self::error( 'swimlog_association_input', 'Invalid association selection.', 400 );
		}
		$links = self::recorded_associations( absint( $request['id'] ) );
		if ( is_wp_error( $links ) ) return self::service_error( $links );
		$plan = $links['plan'];
		if ( ! $plan || (int) $plan->id !== $payload['plan_id'] ||
			( 'structure' === $payload['kind'] && (int) ( $links['structure']['id'] ?? 0 ) !== ( $payload['structure_id'] ?? -1 ) ) ) {
			return self::error( 'swimlog_association_conflict', 'The association changed. Reload the workout.', 409 );
		}
		$result = 'plan' === $payload['kind'] ? Planned_Workout::clear_completed_workout( $plan->id, self::owner() )
			: Planned_Structure_Link::detach( $plan->id, self::owner() );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		if ( ! $result ) return self::error( 'swimlog_association_update', 'Could not remove the link.', 500 );
		return self::response( array( 'unlinked' => true ) );
	}

	public static function get_workout_visibility( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout-visibility.php';
		$id = absint( $request['id'] );
		$state = Workout_Visibility::get_for_owner( $id );
		if ( is_wp_error( $state ) ) return self::service_error( $state );
		$state['nonce'] = wp_create_nonce( 'swimlog_workout_visibility_' . $id );
		return self::response( $state );
	}

	public static function update_workout_visibility( $request ) {
		$fields = array( 'visibility', 'route_public', 'nonce', 'revision' );
		$payload = self::json_payload( $request, $fields, $fields );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout-visibility.php';
		$state = Workout_Visibility::set_for_owner(
			absint( $request['id'] ),
			array( 'visibility' => $payload['visibility'], 'route_public' => $payload['route_public'] ),
			$payload['nonce'],
			$payload['revision']
		);
		return is_wp_error( $state ) ? self::service_error( $state ) : self::response( $state );
	}

	private static function manual_document_payload( $document ) {
		if ( ! is_array( $document ) || array_diff( array_keys( $document ), array( 'workout', 'segments' ) ) || empty( $document['workout'] ) || ! is_array( $document['workout'] ) ) return false;
		$workout_fields = array( 'workout_start', 'location_id', 'original_distance', 'original_distance_unit', 'elapsed_time_ms', 'original_pool_length', 'pool_length_unit', 'notes' );
		if ( array_diff( array_keys( $document['workout'] ), $workout_fields ) ) return false;
		if ( isset( $document['segments'] ) && is_array( $document['segments'] ) ) {
			$segment_fields = array( 'type', 'stroke', 'repetitions', 'distance_per_rep', 'timing_type', 'rep_times_ms', 'set_time_ms', 'interval_ms', 'rest_time_ms', 'notes' );
			foreach ( $document['segments'] as $segment ) {
				if ( ! is_array( $segment ) || array_diff( array_keys( $segment ), $segment_fields ) ) return false;
			}
		} elseif ( array_key_exists( 'segments', $document ) ) return false;
		return true;
	}

	/** Create a private manually entered pool or supported land workout. */
	public static function create_workout( $request ) {
		$owner = self::owner();
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) ) return self::error( 'swimlog_api_payload', __( 'Provide a JSON object.', 'chriss-swim-training-progress-evaluation' ), 400 );
		if ( array_key_exists( 'activity', $payload ) ) {
			$input = self::json_payload( $request, array( 'activity', 'start', 'distance', 'distance_unit', 'duration_minutes' ), array( 'activity', 'start' ) );
			if ( is_wp_error( $input ) ) return $input;
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-land-activity.php';
			if ( ! Land_Activity::authorized( $owner ) ) return self::error( 'swimlog_api_land_forbidden', __( 'Manual land activities are not enabled for this account.', 'chriss-swim-training-progress-evaluation' ), 403 );
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-manual-land-activity.php';
			$result = Manual_Land_Activity::save( $owner, $input );
			if ( is_wp_error( $result ) ) return self::service_error( $result );
			return self::response( array( 'workout_id' => (int) $result, 'source_type' => 'manual' ), 201 );
		}
		if ( ! self::manual_document_payload( $payload ) ) return self::error( 'swimlog_api_manual_workout', __( 'Provide a valid manual workout document without unsupported fields.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-manual-workout.php';
		$result = Manual_Workout::save( $owner, $payload );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		return self::response( array_merge( $result, array( 'workout_id' => (int) $result['workout_id'] ) ), 201 );
	}

	/** Import one private workout source file through the existing owner-scoped importer. */
	public static function import_workout_file( $request ) {
		$files = $request->get_file_params();
		if ( ! is_array( $files ) || 1 !== count( $files ) || ! isset( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return self::error( 'swimlog_api_upload_file', __( 'Select one workout file to upload.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		$file = $files['file'];
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $file['tmp_name'] ) || empty( $file['name'] ) ) {
			return self::error( 'swimlog_api_upload_file', __( 'The workout file could not be received.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		if ( (int) ( $file['size'] ?? 0 ) <= 0 ) {
			return self::error( 'swimlog_api_upload_file', __( 'The workout file is empty.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-importer.php';
		if ( (int) $file['size'] > Importer::MAX_BYTES ) {
			return self::error( 'swimlog_upload_size', __( 'Workout files may not exceed 10 MB.', 'chriss-swim-training-progress-evaluation' ), 413 );
		}
		$owner = self::owner();
		$result = Importer::import_upload( $owner, $file );
		if ( is_wp_error( $result ) ) {
			$error_code = (string) $result->get_error_code();
			if ( in_array( $error_code, array( 'swimlog_duplicate', 'swimlog_external_duplicate' ), true ) ) {
				$hash = hash_file( 'sha256', (string) $file['tmp_name'] );
				$workout_id = false === $hash ? null : Importer::existing_completed_workout_id( $owner, $hash );
				$data = array( 'status' => 'duplicate' );
				if ( $workout_id ) $data['workout_id'] = (int) $workout_id;
				return self::response( $data );
			}
			if ( in_array( $error_code, array( 'swimlog_import_busy', 'swimlog_import_failed' ), true ) ) {
				return self::error( 'swimlog_import_retry', __( 'The workout import is temporarily unavailable. Retry the same file.', 'chriss-swim-training-progress-evaluation' ), 503 );
			}
			return self::service_error( $result, 400 );
		}
		if ( ! is_array( $result ) ) {
			return self::error( 'swimlog_upload_result', __( 'The workout import could not be confirmed.', 'chriss-swim-training-progress-evaluation' ), 500 );
		}
		if ( ! empty( $result['pending'] ) ) {
			return self::response( array(
				'status' => 'review_required',
				'import_id' => (int) ( $result['import_id'] ?? 0 ),
			), 202 );
		}
		return self::response( array(
			'status' => 'imported',
			'workout_id' => (int) ( $result['workout_id'] ?? 0 ),
			'source' => sanitize_key( $result['source'] ?? '' ),
		), 201 );
	}

	public static function workout_edit_metadata( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$workout = Workout::get_for_user( absint( $request['id'] ), self::owner() );
		if ( ! $workout ) return self::error( 'swimlog_workout_not_found', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$data = array(
			'notes' => (string) ( $workout->notes ?? '' ),
			'location_id' => empty( $workout->location_id ) ? null : (int) $workout->location_id,
		);
		if ( 'indoor_rowing' === $workout->workout_type ) {
			$data['distance_m'] = null === $workout->total_distance_m ? null : (float) $workout->total_distance_m;
		}
		return self::response( $data );
	}

	public static function workout_rebuild_status( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$id = absint( $request['id'] );
		$owner = self::owner();
		if ( ! Workout::get_for_user( $id, $owner ) ) return self::error( 'swimlog_workout_not_found', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-importer.php';
		return self::response( array( 'eligible' => Importer::has_rebuild_sources( $id, $owner ) ) );
	}

	public static function rebuild_workout( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$id = absint( $request['id'] );
		$owner = self::owner();
		if ( ! Workout::get_for_user( $id, $owner ) ) return self::error( 'swimlog_workout_not_found', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-importer.php';
		$result = Importer::rebuild_workout( $id, $owner, true );
		if ( is_wp_error( $result ) ) {
			if ( in_array( $result->get_error_code(), array( 'swimlog_rebuild_source', 'swimlog_source_missing' ), true ) ) {
				return self::error( 'swimlog_rebuild_unavailable', __( 'No usable preserved source is available.', 'chriss-swim-training-progress-evaluation' ), 409 );
			}
			return self::service_error( $result );
		}
		return self::response( $result );
	}

	public static function manual_workout_document( $request ) {
		$id = absint( $request->get_param( 'id' ) );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-manual-workout.php';
		$document = Manual_Workout::get_document( $id, self::owner() );
		if ( is_wp_error( $document ) ) return self::service_error( $document, 404 );
		return self::response( array( 'workout_id' => $id, 'document' => $document ) );
	}

	/** List owned locations needed to select workout and event venues; never expose coordinates or private notes. */
	public static function locations( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-location.php';
		$rows = Location::all_for_user( self::owner() );
		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = array(
				'id' => (int) $row->id,
				'name' => (string) $row->name,
				'pool_length' => null === $row->pool_length ? null : (float) $row->pool_length,
				'pool_unit' => null === $row->pool_unit ? null : (string) $row->pool_unit,
				'pool_length_m' => null === $row->pool_length_m ? null : (float) $row->pool_length_m,
			);
		}
		return self::response( array( 'locations' => $items ) );
	}

	/** Create an owner-only location for workout selection without exposing private coordinates or notes. */
	public static function create_location( $request ) {
		$payload = self::json_payload( $request, array( 'name', 'pool_length', 'pool_unit' ), array( 'name' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-location.php';
		$id = Location::save( self::owner(), $payload );
		if ( is_wp_error( $id ) ) return self::service_error( $id );
		$location = Location::get_for_user( $id, self::owner() );
		if ( ! $location ) return self::error( 'swimlog_location_save', __( 'The location could not be loaded after saving.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'id' => (int) $location->id, 'name' => (string) $location->name, 'pool_length' => null === $location->pool_length ? null : (float) $location->pool_length, 'pool_unit' => null === $location->pool_unit ? null : (string) $location->pool_unit, 'pool_length_m' => null === $location->pool_length_m ? null : (float) $location->pool_length_m ), 201 );
	}

	private const PHOTO_MAX_BYTES = 4194304;

	private static function photo_ids( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$id = absint( $request['id'] );
		$owner = self::owner();
		if ( ! Workout::get_for_user( $id, $owner ) ) {
			return self::error( 'swimlog_photo_workout', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		}
		return array_values( array_filter( Workout::photos( $id, $owner ), static function ( $photo ) use ( $owner ) {
			return $owner === (int) get_post_field( 'post_author', $photo ) && wp_attachment_is_image( $photo );
		} ) );
	}

	public static function workout_photos( $request ) {
		$ids = self::photo_ids( $request );
		return is_wp_error( $ids ) ? $ids : self::response( array( 'photo_ids' => $ids ) );
	}

	public static function workout_photo( $request ) {
		$ids = self::photo_ids( $request );
		if ( is_wp_error( $ids ) ) return $ids;
		$photo = absint( $request['photo_id'] );
		if ( ! in_array( $photo, $ids, true ) ) return self::error( 'swimlog_photo_missing', __( 'Photo not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$path = get_attached_file( $photo, true );
		// Use the WordPress thumbnail when available to bound response size.
		$metadata = wp_get_attachment_metadata( $photo );
		if ( $path && ! empty( $metadata['sizes']['thumbnail']['file'] ) ) {
			$thumbnail = dirname( $path ) . '/' . wp_basename( $metadata['sizes']['thumbnail']['file'] );
			if ( is_readable( $thumbnail ) ) $path = $thumbnail;
		}
		$size = $path && is_readable( $path ) ? filesize( $path ) : false;
		if ( ! $size || $size > self::PHOTO_MAX_BYTES ) return self::error( 'swimlog_photo_unavailable', __( 'Photo preview unavailable.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$bytes = file_get_contents( $path, false, null, 0, self::PHOTO_MAX_BYTES + 1 );
		if ( false === $bytes || strlen( $bytes ) > self::PHOTO_MAX_BYTES ) return self::error( 'swimlog_photo_unavailable', __( 'Photo preview unavailable.', 'chriss-swim-training-progress-evaluation' ), 404 );
		return self::response( array( 'image' => base64_encode( $bytes ) ) );
	}

	public static function save_workout_photo( $request ) {
		$ids = self::photo_ids( $request );
		if ( is_wp_error( $ids ) ) return $ids;
		$payload = self::json_payload( $request, array( 'image', 'replace_id' ), array( 'image' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		$replace = $payload['replace_id'] ?? null;
		$position = null === $replace ? false : array_search( $replace, $ids, true );
		if ( ( null !== $replace && false === $position ) || ( null === $replace && count( $ids ) >= 3 ) ) {
			return self::error( 'swimlog_photo_conflict', __( 'Refresh the photos before changing them.', 'chriss-swim-training-progress-evaluation' ), 409 );
		}
		$encoded = $payload['image'];
		$bytes = is_string( $encoded ) && strlen( $encoded ) <= 4 * (int) ceil( self::PHOTO_MAX_BYTES / 3 ) ? base64_decode( $encoded, true ) : false;
		$image = $bytes && strlen( $bytes ) <= self::PHOTO_MAX_BYTES ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid image input is handled below.
		if ( ! $image || IMAGETYPE_JPEG !== $image[2] || $image[0] > 2048 || $image[1] > 2048 ) {
			return self::error( 'swimlog_photo_invalid', __( 'Upload a JPEG up to 4 MiB and 2048 pixels per side.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$temp = wp_tempnam( 'swimlog-photo.jpg' );
		if ( ! $temp || strlen( $bytes ) !== file_put_contents( $temp, $bytes ) ) {
			if ( $temp ) wp_delete_file( $temp );
			return self::error( 'swimlog_photo_upload', __( 'Could not stage the photo.', 'chriss-swim-training-progress-evaluation' ), 500 );
		}
		$photo = media_handle_sideload( array( 'name' => 'swimlog-' . wp_generate_uuid4() . '.jpg', 'tmp_name' => $temp, 'size' => strlen( $bytes ), 'error' => UPLOAD_ERR_OK ), 0, __( 'Workout photo', 'chriss-swim-training-progress-evaluation' ), array( 'post_author' => self::owner() ) );
		if ( file_exists( $temp ) ) wp_delete_file( $temp );
		if ( is_wp_error( $photo ) ) return self::service_error( $photo );
		$current = self::photo_ids( $request );
		if ( $current !== $ids ) {
			wp_delete_attachment( $photo, true );
			return self::error( 'swimlog_photo_conflict', __( 'Refresh the photos before changing them.', 'chriss-swim-training-progress-evaluation' ), 409 );
		}
		if ( false === $position ) $ids[] = (int) $photo; else $ids[$position] = (int) $photo;
		$result = Workout::set_photos( absint( $request['id'] ), self::owner(), $ids );
		if ( is_wp_error( $result ) || self::photo_ids( $request ) !== $ids ) {
			wp_delete_attachment( $photo, true );
			return self::error( 'swimlog_photo_save', __( 'Could not attach the photo.', 'chriss-swim-training-progress-evaluation' ), 500 );
		}
		return self::response( array( 'photo_ids' => $ids ), 201 );
	}

	public static function remove_workout_photo( $request ) {
		$ids = self::photo_ids( $request );
		if ( is_wp_error( $ids ) ) return $ids;
		$photo = absint( $request['photo_id'] );
		if ( ! in_array( $photo, $ids, true ) ) return self::error( 'swimlog_photo_missing', __( 'Photo not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$ids = array_values( array_diff( $ids, array( $photo ) ) );
		$result = Workout::set_photos( absint( $request['id'] ), self::owner(), $ids );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		if ( self::photo_ids( $request ) !== $ids ) return self::error( 'swimlog_photo_save', __( 'Could not remove the photo.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'photo_ids' => $ids ) );
	}

	public static function update_workout( $request ) {
		$id = absint( $request->get_param( 'id' ) );
		$owner = self::owner();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$workout = Workout::get_for_user( $id, $owner );
		if ( ! $workout ) return self::error( 'swimlog_rest_not_found', __( 'Workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || ! $payload ) return self::error( 'swimlog_api_payload', __( 'Provide a non-empty JSON object.', 'chriss-swim-training-progress-evaluation' ), 400 );
		if ( array_key_exists( 'document', $payload ) ) {
			if ( 1 !== count( $payload ) || 'manual' !== (string) $workout->source_type || 'pool' !== (string) $workout->workout_type || ! self::manual_document_payload( $payload['document'] ) ) return self::error( 'swimlog_api_manual_workout', __( 'Only an owned manual pool workout can be edited with a full workout document.', 'chriss-swim-training-progress-evaluation' ), 400 );
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-manual-workout.php';
			$result = Manual_Workout::save( $owner, $payload['document'], $id );
			if ( is_wp_error( $result ) ) return self::service_error( $result );
			return self::response( array( 'workout_id' => $id, 'updated' => true ) );
		}
		if ( array_key_exists( 'distance_m', $payload ) ) {
			if ( 1 !== count( $payload ) || ( ! is_int( $payload['distance_m'] ) && ! is_float( $payload['distance_m'] ) ) ) {
				return self::error( 'swimlog_api_distance', __( 'Provide a numeric distance_m by itself for an indoor rowing workout.', 'chriss-swim-training-progress-evaluation' ), 400 );
			}
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-rowing-distance.php';
			$result = Rowing_Distance::save( $id, $owner, $payload['distance_m'], 'm' );
			if ( is_wp_error( $result ) ) return self::service_error( $result );
			return self::response( array( 'workout_id' => $id, 'updated' => true ) );
		}
		if ( array_diff( array_keys( $payload ), array( 'location_id', 'notes' ) ) ) return self::error( 'swimlog_api_payload_fields', __( 'Only location_id and notes can be changed without a manual pool document or rowing distance.', 'chriss-swim-training-progress-evaluation' ), 400 );
		$location_id = $workout->location_id ?? 0;
		$notes = $workout->notes ?? '';
		if ( array_key_exists( 'location_id', $payload ) ) {
			if ( null !== $payload['location_id'] && ! is_int( $payload['location_id'] ) && !( is_string( $payload['location_id'] ) && preg_match( '/^\d+$/D', $payload['location_id'] ) ) ) return self::error( 'swimlog_api_location', __( 'location_id must be a whole number.', 'chriss-swim-training-progress-evaluation' ), 400 );
			$location_id = absint( $payload['location_id'] );
		}
		if ( array_key_exists( 'notes', $payload ) ) {
			if ( ! is_string( $payload['notes'] ) ) return self::error( 'swimlog_api_notes', __( 'notes must be a string.', 'chriss-swim-training-progress-evaluation' ), 400 );
			$notes = $payload['notes'];
		}
		$result = Workout::update_metadata( $id, $owner, $location_id, $notes );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		return self::response( array( 'workout_id' => $id, 'updated' => true ) );
	}

	public static function delete_workout( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-workout.php';
		$result = Workout::delete( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( is_wp_error( $result ) ) return self::service_error( $result, 404 );
		return self::response( array( 'deleted' => true, 'workout_id' => absint( $request->get_param( 'id' ) ) ) );
	}

	private static function goal_history_exists( $goal_id, $owner ) {
		global $wpdb;
		$count = Database::read( 'get_var', $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE goal_id = %d AND user_id = %d',
			Database::table( 'goal_achievements' ),
			absint( $goal_id ),
			absint( $owner )
		) );
		return (int) $count > 0;
	}

	public static function goals( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		$rows = Swim_Goals::list_for_user( self::owner() );
		foreach ( $rows as &$row ) unset( $row['user_id'] );
		unset( $row );
		return self::response( array( 'goals' => array_values( $rows ) ) );
	}

	public static function goal( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		$goal = Swim_Goals::get_for_user( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( ! $goal ) return self::error( 'swimlog_goal_not_found', __( 'Goal not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		unset( $goal['user_id'] );
		return self::response( $goal );
	}

	/** Return immutable achievement snapshots for a single owner-scoped goal. */
	public static function goal_achievements( $request ) {
		global $wpdb;
		$goal_id = absint( $request->get_param( 'id' ) );
		$owner = self::owner();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		if ( ! Swim_Goals::get_for_user( $goal_id, $owner ) ) return self::error( 'swimlog_goal_not_found', __( 'Goal not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$rows = Database::read( 'get_results', $wpdb->prepare(
			'SELECT period_key,period_start,period_end,achievement_date,achieved_value,result_duration_ms,performance_id,workout_id FROM %i WHERE goal_id = %d AND user_id = %d ORDER BY period_start ASC,period_key ASC',
			Database::table( 'goal_achievements' ), $goal_id, $owner
		) );
		$achievements = array();
		foreach ( (array) $rows as $row ) {
			$achievements[] = array(
				'period_key' => (string) $row->period_key,
				'period_start' => (string) $row->period_start,
				'period_end' => (string) $row->period_end,
				'achievement_date' => (string) $row->achievement_date,
				'achieved_value' => null === $row->achieved_value ? null : (float) $row->achieved_value,
				'result_duration_ms' => null === $row->result_duration_ms ? null : (int) $row->result_duration_ms,
				'performance_id' => null === $row->performance_id ? null : (int) $row->performance_id,
				'workout_id' => null === $row->workout_id ? null : (int) $row->workout_id,
			);
		}
		return self::response( array( 'goal_id' => $goal_id, 'achievements' => $achievements ) );
	}

	public static function create_goal( $request ) {
		$allowed = array( 'goal_type', 'single_workout', 'title', 'course_unit', 'target_distance', 'target_distance_value', 'target_pace_ms', 'target_duration_ms', 'target_count', 'start_date', 'end_date', 'start_month', 'end_month', 'frequency_per_week', 'target_improvement_seconds', 'target_improvement_ms', 'stroke' );
		$payload = self::json_payload( $request, $allowed, array( 'goal_type' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		/* Preserve the existing app field while mapping volume goals to the service's input name. */
		if ( ! array_key_exists( 'target_distance', $payload ) && array_key_exists( 'target_distance_value', $payload ) && ! in_array( $payload['goal_type'], array( 'single_performance', 'pb_improvement' ), true ) ) {
			$payload['target_distance'] = $payload['target_distance_value'];
		}
		/* The API historically accepted milliseconds; the service takes improvement seconds. */
		if ( ! array_key_exists( 'target_improvement_seconds', $payload ) && isset( $payload['target_improvement_ms'] ) && is_numeric( $payload['target_improvement_ms'] ) ) {
			$payload['target_improvement_seconds'] = (float) $payload['target_improvement_ms'] / 1000;
		}
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		$goal = Swim_Goals::create( self::owner(), $payload );
		if ( is_wp_error( $goal ) ) return self::service_error( $goal );
		unset( $goal['user_id'] );
		return self::response( $goal, 201 );
	}

	public static function update_goal( $request ) {
		$allowed = array( 'goal_type', 'single_workout', 'title', 'course_unit', 'target_distance', 'target_distance_value', 'target_pace_ms', 'target_duration_ms', 'target_count', 'start_date', 'end_date', 'start_month', 'end_month', 'frequency_per_week', 'target_improvement_seconds', 'target_improvement_ms', 'stroke' );
		$payload = self::json_payload( $request, $allowed, array( 'goal_type' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! array_key_exists( 'target_distance', $payload ) && array_key_exists( 'target_distance_value', $payload ) && ! in_array( $payload['goal_type'], array( 'single_performance', 'pb_improvement' ), true ) ) {
			$payload['target_distance'] = $payload['target_distance_value'];
		}
		if ( ! array_key_exists( 'target_improvement_seconds', $payload ) && isset( $payload['target_improvement_ms'] ) && is_numeric( $payload['target_improvement_ms'] ) ) {
			$payload['target_improvement_seconds'] = (float) $payload['target_improvement_ms'] / 1000;
		}
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		$goal = Swim_Goals::update_for_user( absint( $request->get_param( 'id' ) ), self::owner(), $payload );
		if ( is_wp_error( $goal ) ) return self::service_error( $goal );
		unset( $goal['user_id'] );
		return self::response( $goal );
	}

	public static function delete_goal( $request ) {
		$id = absint( $request->get_param( 'id' ) );
		$owner = self::owner();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
		$goal = Swim_Goals::get_for_user( $id, $owner );
		if ( ! $goal ) return self::error( 'swimlog_goal_not_found', __( 'Goal not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		if ( self::goal_history_exists( $id, $owner ) ) return self::error( 'swimlog_goal_history_immutable', __( 'A goal with achievement history cannot be deleted; its milestone history is preserved.', 'chriss-swim-training-progress-evaluation' ), 409 );
		if ( ! Swim_Goals::delete_for_user( $id, $owner ) ) return self::error( 'swimlog_goal_delete', __( 'The goal could not be deleted.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'deleted' => true, 'goal_id' => $id ) );
	}

	private static function planned_fields() {
		return array( 'planned_date', 'planned_start_time', 'title', 'workout_type', 'planned_distance_m', 'planned_duration_ms', 'pool_length_m', 'pool_course', 'primary_stroke', 'workout_instructions', 'notes' );
	}

	private static function planned_projection( $row ) {
		$out = array();
		foreach ( array_merge( array( 'id' ), self::planned_fields(), array( 'status', 'completed_workout_id', 'created_at', 'updated_at' ) ) as $field ) {
			if ( is_object( $row ) && property_exists( $row, $field ) ) $out[ $field ] = $row->$field;
		}
		if ( isset( $out['id'] ) ) $out['id'] = (int) $out['id'];
		if ( isset( $out['completed_workout_id'] ) ) $out['completed_workout_id'] = null === $out['completed_workout_id'] ? null : (int) $out['completed_workout_id'];
		return $out;
	}

	private static function valid_iso_date( $date ) {
		if ( ! is_string( $date ) ) return false;
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		$errors = \DateTimeImmutable::getLastErrors();
		return $parsed && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $parsed->format( 'Y-m-d' ) === $date;
	}

	public static function planned_workouts( $request ) {
		$start = $request->get_param( 'start' );
		$end = $request->get_param( 'end' );
		if ( ! self::valid_iso_date( $start ) || ! self::valid_iso_date( $end ) || $end <= $start ) return self::error( 'swimlog_api_date_range', __( 'Provide a valid start date and exclusive end date in YYYY-MM-DD format.', 'chriss-swim-training-progress-evaluation' ), 400 );
		$days = (int) ( new \DateTimeImmutable( $start, wp_timezone() ) )->diff( new \DateTimeImmutable( $end, wp_timezone() ) )->days;
		if ( $days > 366 ) return self::error( 'swimlog_api_date_range', __( 'A planned-workout query may cover at most 366 days.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$rows = Planned_Workout::range_for_user( self::owner(), $start, $end );
		return self::response( array( 'start' => $start, 'end_exclusive' => $end, 'planned_workouts' => array_map( array( __CLASS__, 'planned_projection' ), (array) $rows ) ) );
	}

	public static function planned_workout( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$row = Planned_Workout::get_for_user( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( ! $row ) return self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		return self::response( self::planned_projection( $row ) );
	}

	public static function create_planned_workout( $request ) {
		$fields = self::planned_fields();
		$payload = self::json_payload( $request, $fields, array( 'planned_date', 'title' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$result = Planned_Workout::save( self::owner(), $payload );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$row = Planned_Workout::get_for_user( (int) $result, self::owner() );
		return $row ? self::response( self::planned_projection( $row ), 201 ) : self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found after saving.', 'chriss-swim-training-progress-evaluation' ), 404 );
	}

	public static function update_planned_workout( $request ) {
		$id = absint( $request->get_param( 'id' ) );
		$payload = self::json_payload( $request, self::planned_fields() );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! $payload ) return self::error( 'swimlog_api_payload', __( 'Provide at least one planned-workout field.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$old = Planned_Workout::get_for_user( $id, self::owner() );
		if ( ! $old ) return self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$merged = array();
		foreach ( self::planned_fields() as $field ) $merged[ $field ] = array_key_exists( $field, $payload ) ? $payload[ $field ] : ( $old->$field ?? null );
		$result = Planned_Workout::save( self::owner(), $merged, $id );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$row = Planned_Workout::get_for_user( $id, self::owner() );
		return $row ? self::response( self::planned_projection( $row ) ) : self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found after saving.', 'chriss-swim-training-progress-evaluation' ), 404 );
	}

	public static function delete_planned_workout( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$result = Planned_Workout::delete( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( is_wp_error( $result ) ) return self::service_error( $result, 404 );
		return self::response( array( 'deleted' => true, 'planned_workout_id' => absint( $request->get_param( 'id' ) ) ) );
	}

	private static function action_payload( $request, $allowed, $required ) {
		return self::json_payload( $request, $allowed, $required );
	}

	public static function move_planned_workout( $request ) {
		$payload = self::action_payload( $request, array( 'date' ), array( 'date' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$result = Planned_Workout::move( absint( $request->get_param( 'id' ) ), self::owner(), $payload['date'] );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$row = Planned_Workout::get_for_user( (int) $result, self::owner() );
		return $row ? self::response( self::planned_projection( $row ) ) : self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found after moving.', 'chriss-swim-training-progress-evaluation' ), 404 );
	}

	public static function duplicate_planned_workout( $request ) {
		$payload = self::action_payload( $request, array( 'planned_date' ), array() );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$date = isset( $payload['planned_date'] ) ? $payload['planned_date'] : null;
		$result = Planned_Workout::duplicate( absint( $request->get_param( 'id' ) ), self::owner(), $date );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$row = Planned_Workout::get_for_user( (int) $result, self::owner() );
		return $row ? self::response( self::planned_projection( $row ), 201 ) : self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found after duplication.', 'chriss-swim-training-progress-evaluation' ), 404 );
	}

	public static function preview_recorded_plan( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-recorded-workout-structure.php';
		$result = Recorded_Workout_Structure::preview( absint( $request['id'] ), self::owner() );
		return is_wp_error( $result ) ? self::service_error( $result ) : self::response( $result );
	}

	public static function create_recorded_plan( $request ) {
		$fields = array( 'source_hash', 'title', 'planned_date' );
		$payload = self::json_payload( $request, $fields, $fields );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! is_string( $payload['source_hash'] ) || ! is_string( $payload['title'] ) || ! self::valid_iso_date( $payload['planned_date'] ) ) {
			return self::error( 'swimlog_api_recorded_plan', __( 'Provide a preview hash, a title, and a valid planned date.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-recorded-workout-structure.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-export.php';
		$result = Recorded_Workout_Structure::confirm( absint( $request['id'] ), self::owner(), $payload['source_hash'], $payload['title'], $payload['planned_date'] );
		return is_wp_error( $result ) ? self::service_error( $result ) : self::response( $result, 201 );
	}

	public static function duplicate_planned_week( $request ) {
		$payload = self::action_payload( $request, array( 'source_start', 'target_start' ), array( 'source_start', 'target_start' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$result = Planned_Workout::duplicate_week( self::owner(), $payload['source_start'], $payload['target_start'] );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$items = array();
		foreach ( (array) $result as $id ) {
			$row = Planned_Workout::get_for_user( (int) $id, self::owner() );
			if ( $row ) $items[] = self::planned_projection( $row );
		}
		return self::response( array( 'planned_workouts' => $items ), 201 );
	}

	public static function recur_planned_workout( $request ) {
		$payload = self::action_payload( $request, array( 'weekdays', 'end_date' ), array( 'weekdays', 'end_date' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! is_array( $payload['weekdays'] ) ) return self::error( 'swimlog_api_recurrence', __( 'weekdays must be an array of weekday numbers.', 'chriss-swim-training-progress-evaluation' ), 400 );
		if ( ! self::valid_iso_date( $payload['end_date'] ) ) return self::error( 'swimlog_api_recurrence', __( 'end_date must be a valid YYYY-MM-DD date.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$source = Planned_Workout::get_for_user( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( ! $source ) return self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$recurrence_days = (int) ( new \DateTimeImmutable( $source->planned_date, wp_timezone() ) )->diff( new \DateTimeImmutable( $payload['end_date'], wp_timezone() ) )->days;
		if ( $recurrence_days > 366 ) return self::error( 'swimlog_api_recurrence_range', __( 'A recurrence may span at most 366 days.', 'chriss-swim-training-progress-evaluation' ), 400 );
		$result = Planned_Workout::recur( absint( $request->get_param( 'id' ) ), self::owner(), $payload['weekdays'], $payload['end_date'] );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$items = array();
		foreach ( (array) $result as $id ) {
			$row = Planned_Workout::get_for_user( (int) $id, self::owner() );
			if ( $row ) $items[] = self::planned_projection( $row );
		}
		return self::response( array( 'planned_workouts' => $items ), 201 );
	}

	public static function set_planned_workout_status( $request ) {
		$payload = self::action_payload( $request, array( 'status' ), array( 'status' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$result = Planned_Workout::set_status( absint( $request->get_param( 'id' ) ), self::owner(), $payload['status'] );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$row = Planned_Workout::get_for_user( absint( $request->get_param( 'id' ) ), self::owner() );
		return $row ? self::response( self::planned_projection( $row ) ) : self::error( 'swimlog_planned_workout_not_found', __( 'Planned workout not found after status change.', 'chriss-swim-training-progress-evaluation' ), 404 );
	}

	public static function planned_completion_candidates( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		$result = Planned_Workout::completion_candidates( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( is_wp_error( $result ) ) return self::service_error( $result, 404 );
		return self::response( array( 'candidates' => (array) $result ) );
	}

	public static function associate_completed_workout( $request ) {
		$payload = self::json_payload( $request, array( 'workout_id' ), array( 'workout_id' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		if ( null === $payload['workout_id'] ) {
			$result = Planned_Workout::clear_completed_workout( absint( $request->get_param( 'id' ) ), self::owner() );
		} else {
			if ( ( ! is_int( $payload['workout_id'] ) && !( is_string( $payload['workout_id'] ) && preg_match( '/^\d+$/D', $payload['workout_id'] ) ) ) || absint( $payload['workout_id'] ) < 1 ) return self::error( 'swimlog_api_workout_id', __( 'workout_id must be a positive whole number or null.', 'chriss-swim-training-progress-evaluation' ), 400 );
			$result = Planned_Workout::associate_completed_workout( absint( $request->get_param( 'id' ) ), self::owner(), absint( $payload['workout_id'] ) );
		}
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		if ( false === $result ) return self::error( 'swimlog_api_planned_workout', __( 'The planned-workout association could not be updated.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'planned_workout_id' => absint( $request->get_param( 'id' ) ), 'workout_id' => empty( $payload['workout_id'] ) ? null : absint( $payload['workout_id'] ) ) );
	}

	public static function planned_structure( $request ) {
		$plan_id = absint( $request->get_param( 'id' ) );
		$owner = self::owner();
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-structure-link.php';
		$structure = Planned_Structure_Link::for_plan( $plan_id, $owner );
		if ( is_wp_error( $structure ) ) return self::service_error( $structure, 404 );
		return self::response( array( 'planned_workout_id' => $plan_id, 'structure' => $structure ) );
	}

	public static function link_planned_structure( $request ) {
		$payload = self::json_payload( $request, array( 'structure_id' ), array( 'structure_id' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-planned-structure-link.php';
		if ( null === $payload['structure_id'] ) {
			$result = Planned_Structure_Link::detach( absint( $request->get_param( 'id' ) ), self::owner() );
		} else {
			if ( ( ! is_int( $payload['structure_id'] ) && !( is_string( $payload['structure_id'] ) && preg_match( '/^\d+$/D', $payload['structure_id'] ) ) ) || absint( $payload['structure_id'] ) < 1 ) return self::error( 'swimlog_api_structure_id', __( 'structure_id must be a positive whole number or null.', 'chriss-swim-training-progress-evaluation' ), 400 );
			$result = Planned_Structure_Link::attach( absint( $request->get_param( 'id' ) ), absint( $payload['structure_id'] ), self::owner() );
		}
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		if ( false === $result ) return self::error( 'swimlog_api_structure_link', __( 'The planned-structure link could not be updated.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'planned_workout_id' => absint( $request->get_param( 'id' ) ), 'structure_id' => empty( $payload['structure_id'] ) ? null : absint( $payload['structure_id'] ) ) );
	}

	private static function structured_projection( $id, $owner ) {
		$item = Structured_Workout_Store::get( $id, $owner );
		if ( is_wp_error( $item ) ) return self::service_error( $item, 404 );
		$hidden = Structured_Workout_Store::is_hidden( $id, $owner );
		$locked = Structured_Workout_Store::is_locked( $id, $owner );
		$history = Structured_Workout_Store::has_history( $id, $owner );
		if ( is_wp_error( $hidden ) ) return self::service_error( $hidden );
		if ( is_wp_error( $locked ) ) return self::service_error( $locked );
		if ( is_wp_error( $history ) ) return self::service_error( $history );
		return array_merge( $item, array( 'hidden' => (bool) $hidden, 'locked' => (bool) $locked, 'has_history' => (bool) $history ) );
	}

	public static function export_structure( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-export.php';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-fit.php';
		$id = absint( $request['id'] );
		$item = Structured_Workout_Store::get( $id, self::owner() );
		if ( is_wp_error( $item ) ) return self::service_error( $item, 404 );
		$format = $request['format'];
		if ( 'fit' === $format ) $bytes = Structured_Workout_FIT::encode( $item['title'], $item['document'] );
		elseif ( 'pdf' === $format ) $bytes = Structured_Workout_Export::pdf( $item['title'], $item['document'] );
		else $bytes = Structured_Workout_Export::text( $item['title'], $item['document'] );
		if ( is_wp_error( $bytes ) ) return self::service_error( $bytes );
		return self::response( array( 'filename' => 'swim-workout-' . $id . '.' . $format, 'content' => base64_encode( $bytes ) ) );
	}

	private static function load_training_pdf_services() {
		foreach ( array( 'structured-workout', 'structured-workout-store', 'training-plan-collection', 'training-plan-pdf', 'training-plan-parser', 'training-plan-review', 'training-plan-bulk-import' ) as $service ) {
			require_once SWIMLOG_EVALUATION_DIR . 'includes/class-' . $service . '.php';
		}
	}

	public static function preview_training_pdf( $request ) {
		self::load_training_pdf_services();
		$files = $request->get_file_params();
		$preview = Training_Plan_PDF::extract( $files['file'] ?? array() );
		if ( is_wp_error( $preview ) ) return self::service_error( $preview );
		$parsed = Training_Plan_Parser::parse( $preview['text'] );
		if ( is_wp_error( $parsed ) ) return self::service_error( $parsed );
		$token = wp_generate_password( 32, false, false );
		$key = 'swimlog_pdf_' . self::owner() . '_' . $token;
		if ( ! set_transient( $key, $preview, DAY_IN_SECONDS ) ) {
			return self::error( 'swimlog_pdf_preview_save', __( 'Could not save the preview.', 'chriss-swim-training-progress-evaluation' ), 500 );
		}
		$workouts = array_map( static function ( $candidate ) {
			$candidate['review'] = Training_Plan_Review::assess( $candidate );
			return $candidate;
		}, $parsed['workouts'] );
		return self::response( array( 'preview_token' => $token, 'workouts' => $workouts ) );
	}

	public static function import_training_pdf( $request ) {
		$fields = array( 'preview_token', 'name', 'selected', 'reviews' );
		$payload = self::json_payload( $request, $fields, $fields );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! is_string( $payload['preview_token'] ) || ! preg_match( '/^[a-zA-Z0-9]{32}$/D', $payload['preview_token'] ) ||
			! is_string( $payload['name'] ) || ! is_array( $payload['selected'] ) || ! is_array( $payload['reviews'] ) ) {
			return self::error( 'swimlog_pdf_input', __( 'Invalid PDF review input.', 'chriss-swim-training-progress-evaluation' ), 400 );
		}
		$key = 'swimlog_pdf_' . self::owner() . '_' . $payload['preview_token'];
		$preview = get_transient( $key );
		if ( ! is_array( $preview ) || empty( $preview['text'] ) ) {
			return self::error( 'swimlog_pdf_expired', __( 'Upload the PDF again to start a new review.', 'chriss-swim-training-progress-evaluation' ), 404 );
		}
		self::load_training_pdf_services();
		$parsed = Training_Plan_Parser::parse( $preview['text'] );
		if ( is_wp_error( $parsed ) ) return self::service_error( $parsed );
		$result = Training_Plan_Bulk_Import::run( self::owner(), $payload['name'], $parsed, $payload['selected'], hash( 'sha256', $preview['text'] ), $payload['reviews'] );
		if ( is_wp_error( $result ) ) return self::service_error( $result, 'swimlog_bulk_duplicate' === $result->get_error_code() ? 409 : 400 );
		delete_transient( $key );
		return self::response( $result, 201 );
	}

	public static function structured_workouts( $request ) {
		$filter = $request->get_param( 'filter' );
		$filter = is_string( $filter ) && in_array( $filter, array( 'active', 'hidden', 'all' ), true ) ? $filter : 'active';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		$posts = Structured_Workout_Store::all( self::owner(), $filter );
		$items = array();
		foreach ( (array) $posts as $post ) {
			$item = self::structured_projection( (int) $post->ID, self::owner() );
			if ( is_wp_error( $item ) ) continue;
			$items[] = $item;
		}
		return self::response( array( 'filter' => $filter, 'structured_workouts' => $items ) );
	}

	public static function structured_workout( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		$item = self::structured_projection( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( is_wp_error( $item ) ) return $item;
		return self::response( $item );
	}

	public static function create_structured_workout( $request ) {
		$payload = self::json_payload( $request, array( 'title', 'document' ), array( 'title', 'document' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		$id = Structured_Workout_Store::save( self::owner(), $payload['title'], $payload['document'] );
		if ( is_wp_error( $id ) ) return self::service_error( $id );
		$item = self::structured_projection( (int) $id, self::owner() );
		if ( is_wp_error( $item ) ) return $item;
		return self::response( $item, 201 );
	}

	public static function update_structured_workout( $request ) {
		$payload = self::json_payload( $request, array( 'title', 'document' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! $payload ) return self::error( 'swimlog_api_payload', __( 'Provide a title or document.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		$id = absint( $request->get_param( 'id' ) );
		$existing = Structured_Workout_Store::get( $id, self::owner() );
		if ( is_wp_error( $existing ) ) return self::service_error( $existing, 404 );
		$title = $payload['title'] ?? $existing['title'];
		$document = $payload['document'] ?? $existing['document'];
		$saved = Structured_Workout_Store::save( self::owner(), $title, $document, $id );
		if ( is_wp_error( $saved ) ) return self::service_error( $saved );
		$item = self::structured_projection( $id, self::owner() );
		if ( is_wp_error( $item ) ) return $item;
		return self::response( $item );
	}

	public static function delete_structured_workout( $request ) {
		return self::structured_lifecycle_action( $request, 'delete' );
	}

	public static function structured_workout_lifecycle( $request ) {
		$payload = self::json_payload( $request, array( 'action' ), array( 'action' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! in_array( $payload['action'], array( 'hide', 'unhide', 'delete' ), true ) ) return self::error( 'swimlog_api_structure_action', __( 'Choose hide, unhide, or delete.', 'chriss-swim-training-progress-evaluation' ), 400 );
		return self::structured_lifecycle_action( $request, $payload['action'] );
	}

	private static function structured_lifecycle_action( $request, $action ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-structured-workout-store.php';
		$id = absint( $request->get_param( 'id' ) );
		$result = Structured_Workout_Store::lifecycle( $id, self::owner(), $action );
		if ( is_wp_error( $result ) ) return self::service_error( $result, 404 );
		if ( false === $result ) return self::error( 'swimlog_api_structure_action', __( 'The structured workout action could not be completed.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'structured_workout_id' => $id, 'action' => $action, 'completed' => true ) );
	}

	private static function event_fields() {
		return array( 'event_name', 'event_date', 'event_time', 'distance_value', 'course_unit', 'stroke', 'location_id', 'notes' );
	}

	private static function event_projection( $row ) {
		return array(
			'id' => (int) $row->id,
			'event_name' => (string) $row->event_name,
			'event_date' => (string) $row->event_date,
			'event_time' => empty( $row->event_time ) ? null : substr( (string) $row->event_time, 0, 5 ),
			'distance_value' => (int) $row->distance_value,
			'course_unit' => (string) $row->course_unit,
			'stroke' => (string) $row->stroke,
			'location_id' => empty( $row->location_id ) ? null : (int) $row->location_id,
			'notes' => (string) ( $row->notes ?? '' ),
			'result_time_ms' => null === ( $row->result_time_ms ?? null ) ? null : (int) $row->result_time_ms,
			'placement' => null === ( $row->placement ?? null ) ? null : (int) $row->placement,
		);
	}

	public static function event_records( $request ) {
		$view = $request->get_param( 'view' );
		$view = is_string( $view ) && in_array( $view, array( 'upcoming', 'past', 'all' ), true ) ? $view : 'upcoming';
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$rows = Event::all_for_user( self::owner(), $view );
		return self::response( array( 'view' => $view, 'events' => array_map( array( __CLASS__, 'event_projection' ), (array) $rows ) ) );
	}

	public static function event_record( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$row = Event::get_for_user( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( ! $row ) return self::error( 'swimlog_event_not_found', __( 'Event not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		return self::response( self::event_projection( $row ) );
	}

	public static function create_event_record( $request ) {
		$payload = self::json_payload( $request, self::event_fields(), array( 'event_name', 'event_date', 'distance_value', 'course_unit', 'stroke' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$id = Event::save( self::owner(), $payload );
		if ( is_wp_error( $id ) ) return self::service_error( $id );
		$row = Event::get_for_user( $id, self::owner() );
		return self::response( self::event_projection( $row ), 201 );
	}

	public static function update_event_record( $request ) {
		$payload = self::json_payload( $request, self::event_fields() );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! $payload ) return self::error( 'swimlog_api_payload', __( 'Provide at least one event field.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$id = absint( $request->get_param( 'id' ) );
		$old = Event::get_for_user( $id, self::owner() );
		if ( ! $old ) return self::error( 'swimlog_event_not_found', __( 'Event not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$merged = array();
		foreach ( self::event_fields() as $field ) $merged[ $field ] = array_key_exists( $field, $payload ) ? $payload[ $field ] : ( $old->$field ?? null );
		if ( ! array_key_exists( 'event_time', $payload ) ) $merged['event_time'] = empty( $old->event_time ) ? '' : substr( (string) $old->event_time, 0, 5 );
		if ( ! array_key_exists( 'notes', $payload ) ) $merged['notes'] = $old->notes ?? '';
		$saved = Event::save( self::owner(), $merged, $id );
		if ( is_wp_error( $saved ) ) return self::service_error( $saved );
		$row = Event::get_for_user( $id, self::owner() );
		return self::response( self::event_projection( $row ) );
	}

	public static function delete_event_record( $request ) {
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$result = Event::delete( absint( $request->get_param( 'id' ) ), self::owner() );
		if ( is_wp_error( $result ) ) return self::service_error( $result, 404 );
		if ( false === $result ) return self::error( 'swimlog_api_event_delete', __( 'The event could not be deleted.', 'chriss-swim-training-progress-evaluation' ), 500 );
		return self::response( array( 'deleted' => true, 'event_id' => absint( $request->get_param( 'id' ) ) ) );
	}

	private static function format_event_time( $milliseconds ) {
		$milliseconds = max( 0, (int) $milliseconds );
		$hours = (int) floor( $milliseconds / 3600000 );
		$minutes = (int) floor( ( $milliseconds % 3600000 ) / 60000 );
		$seconds = (int) floor( ( $milliseconds % 60000 ) / 1000 );
		$millis = $milliseconds % 1000;
		return $hours ? sprintf( '%d:%02d:%02d.%03d', $hours, $minutes, $seconds, $millis ) : sprintf( '%d:%02d.%03d', $minutes, $seconds, $millis );
	}

	public static function update_event_result( $request ) {
		$payload = self::json_payload( $request, array( 'time', 'placement', 'notes' ) );
		if ( is_wp_error( $payload ) ) return $payload;
		if ( ! $payload ) return self::error( 'swimlog_api_payload', __( 'Provide at least one result field.', 'chriss-swim-training-progress-evaluation' ), 400 );
		require_once SWIMLOG_EVALUATION_DIR . 'includes/class-event.php';
		$id = absint( $request->get_param( 'id' ) );
		$old = Event::get_for_user( $id, self::owner() );
		if ( ! $old ) return self::error( 'swimlog_event_not_found', __( 'Event not found.', 'chriss-swim-training-progress-evaluation' ), 404 );
		$time = array_key_exists( 'time', $payload ) ? $payload['time'] : ( null === $old->result_time_ms ? '' : self::format_event_time( $old->result_time_ms ) );
		$placement = array_key_exists( 'placement', $payload ) ? $payload['placement'] : ( null === $old->placement ? '' : (string) $old->placement );
		$notes = array_key_exists( 'notes', $payload ) ? $payload['notes'] : (string) ( $old->notes ?? '' );
		if ( ! is_string( $time ) && null !== $time ) return self::error( 'swimlog_api_event_time', __( 'time must be a string or null.', 'chriss-swim-training-progress-evaluation' ), 400 );
		if ( ! is_string( $placement ) && ! is_int( $placement ) && null !== $placement ) return self::error( 'swimlog_api_event_placement', __( 'placement must be a whole number or null.', 'chriss-swim-training-progress-evaluation' ), 400 );
		if ( ! is_string( $notes ) ) return self::error( 'swimlog_api_event_notes', __( 'notes must be a string.', 'chriss-swim-training-progress-evaluation' ), 400 );
		$result = Event::save_result( $id, self::owner(), null === $time ? '' : $time, null === $placement ? '' : (string) $placement, $notes );
		if ( is_wp_error( $result ) ) return self::service_error( $result );
		$row = Event::get_for_user( $id, self::owner() );
		return self::response( self::event_projection( $row ) );
	}
}

