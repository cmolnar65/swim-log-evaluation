<?php
// Synthetic, disposable WordPress integration for private Android analytics routes.
use SwimLogEvaluation\App_API_Tokens;
use SwimLogEvaluation\Database;
use SwimLogEvaluation\REST_API;

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-tokens.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-app-api-private-data.php';

$previous = get_current_user_id();
$owners = array();
$workout_ids = array();
$checks = 0;
$verify = static function ( $condition, $message ) use ( &$checks ) {
	++$checks;
	if ( ! $condition ) throw new RuntimeException( $message );
};
$dispatch = static function ( $route, $params, $token ) {
	$request = new WP_REST_Request( 'GET', '/swimlog/v1/' . ltrim( $route, '/' ) );
	$request->set_query_params( $params );
	$request->set_header( 'Authorization', 'Bearer ' . $token );
	return rest_do_request( $request );
};

try {
	$owner = wp_create_user( 'analytics_api_' . wp_generate_password( 8, false ), wp_generate_password( 32 ) );
	$other = wp_create_user( 'analytics_api_other_' . wp_generate_password( 8, false ), wp_generate_password( 32 ) );
	if ( is_wp_error( $owner ) || is_wp_error( $other ) ) throw new RuntimeException( 'Synthetic analytics owner creation failed.' );
	$owners = array( (int) $owner, (int) $other );
	foreach ( $owners as $id ) {
		$user = new WP_User( $id );
		$user->add_cap( 'swimlog_manage_own_workouts' );
		$user->add_cap( 'swimlog_view_own_results' );
		update_user_meta( $id, 'swimlog_rest_api_access', '1' );
	}

	$now = current_time( 'mysql' );
	$owner_token = App_API_Tokens::issue_for_authorized_owner( $owner );
	$other_token = App_API_Tokens::issue_for_authorized_owner( $other );
	$verify( is_string( $owner_token ) && is_string( $other_token ), 'Issue read-scope tokens bound to distinct owners.' );

	$workout_values = array(
		'user_id' => $owner,
		'source_type' => 'manual',
		'workout_type' => 'pool',
		'workout_start' => $now,
		'total_distance_m' => 45.72,
		'original_distance' => 50,
		'original_distance_unit' => 'yd',
		'elapsed_time_ms' => 41000,
		'moving_time_ms' => 41000,
		'original_pool_length' => 25,
		'pool_length_m' => 22.86,
		'pool_length_unit' => 'yd',
		'primary_stroke' => 'FR',
		'created_at' => $now,
		'updated_at' => $now,
	);
	Database::write( 'insert', Database::table( 'workouts' ), $workout_values );
	$workout_id = (int) $GLOBALS['wpdb']->insert_id;
	$workout_ids[] = $workout_id;
	foreach ( array( 20000, 21000 ) as $index => $elapsed ) {
		Database::write( 'insert', Database::table( 'lengths' ), array(
			'workout_id' => $workout_id,
			'sequence_no' => $index + 1,
			'start_time' => $now,
			'distance_m' => 22.86,
			'elapsed_time_ms' => $elapsed,
			'stroke' => 'FR',
			'stroke_count' => 10 + $index,
			'length_type' => 'active',
			'created_at' => $now,
		) );
	}
	Database::write( 'insert', Database::table( 'performances' ), array(
		'user_id' => $owner,
		'workout_id' => $workout_id,
		'distance_value' => 50,
		'course_unit' => 'yd',
		'stroke' => 'FR',
		'duration_ms' => 41000,
		'is_personal_best' => 1,
		'evaluation_version' => 'synthetic-api-test',
		'achieved_at' => $now,
		'created_at' => $now,
	) );
	$tomorrow = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'Y-m-d' );
	Database::write( 'insert', Database::table( 'events' ), array(
		'user_id' => $owner,
		'event_name' => 'Synthetic analytics meet',
		'event_date' => $tomorrow,
		'distance_value' => 50,
		'course_unit' => 'yd',
		'stroke' => 'FR',
		'created_at' => $now,
		'updated_at' => $now,
	) );

	$routes = array(
		'personal-bests' => array( 'course' => 'yd' ),
		'progression' => array( 'distance' => 50, 'course' => 'yd', 'stroke' => 'FR' ),
		'events' => array( 'limit' => 5 ),
		'analytics/pool' => array( 'course' => 'yd', 'stroke' => 'FR', 'months' => 2 ),
		'analytics/training-trends' => array( 'months' => 2 ),
	);
	$results = array();
	foreach ( $routes as $route => $params ) {
		$response = $dispatch( $route, $params, $owner_token );
		$verify( 200 === $response->get_status(), 'Owner read token receives ' . $route . '.' );
		$verify( 'private, no-store' === $response->get_headers()['Cache-Control'], $route . ' is private and uncached.' );
		$results[ $route ] = $response->get_data();
	}

	$verify( 'yd' === $results['personal-bests']['course_unit'] && ! empty( $results['personal-bests']['personal_bests'] ), 'Personal-best API returns the owner’s stored course result.' );
	$verify( 50 === $results['progression']['distance_value'] && 1 === count( $results['progression']['progression'] ), 'Progression API returns the Records service history.' );
	$verify( 'Synthetic analytics meet' === $results['events']['events'][0]['event_name'] && array_key_exists( 'descriptive_only', $results['events']['events'][0]['readiness'] ), 'Upcoming event includes existing descriptive Race Readiness evidence.' );
	$pool = $results['analytics/pool'];
	$verify( 'yd' === $pool['filters']['course'] && 'FR' === $pool['filters']['stroke'] && 2 === $pool['filters']['months'], 'Pool analytics reports effective requested filters.' );
	$verify( 1 === count( $pool['groups'] ) && 'yd' === $pool['groups'][0]['course_unit'] && 'FR' === $pool['groups'][0]['stroke'], 'Pool analytics retains same-course and stroke grouping.' );
	$verify( isset( $pool['repeat_trends']['rows'], $pool['repeat_trends']['excluded']['missing_stroke_count'] ), 'Pool API exposes repeat comparisons and exclusion diagnostics.' );
	$verify( 1 === $results['analytics/training-trends']['current']['workout_count'] && isset( $results['analytics/training-trends']['stroke_volume']['yd']['FR'] ), 'Training trends reuse the recorded owner-scoped service calculations.' );

	$foreign_shapes = array(
		'personal-bests' => 'personal_bests',
		'progression' => 'progression',
		'events' => 'events',
		'analytics/pool' => 'groups',
	);
	foreach ( $foreign_shapes as $route => $key ) {
		$params = $routes[ $route ];
		$params['user'] = $owner;
		$foreign = $dispatch( $route, $params, $other_token );
		$data = $foreign->get_data();
		$verify( 200 === $foreign->get_status() && array() === $data[ $key ], 'The other owner receives no selected swimmer data from ' . $route . '.' );
		$verify( (int) $other === (int) get_current_user_id(), $route . ' remains bound to the app token owner.' );
	}
	$other_trends = $dispatch( 'analytics/training-trends', array( 'months' => 2, 'user' => $owner ), $other_token );
	$verify( 200 === $other_trends->get_status() && 0 === $other_trends->get_data()['current']['workout_count'], 'Training trends cannot be redirected to another swimmer.' );

	$day = wp_date( 'Y-m-d' );
	$health_default = $dispatch( 'app/health-measurements', array( 'start' => $day, 'end' => $day ), $owner_token );
	$route_default = $dispatch( 'workouts/' . $workout_id . '/route', array(), $owner_token );
	$verify( $health_default->get_status() >= 400 && $route_default->get_status() >= 400, 'Default analytics access does not imply health or GPS consent.' );

	$health_token = App_API_Tokens::issue_for_authorized_owner( $owner, array( 'health:read' ) );
	$health_allowed = $dispatch( 'app/health-measurements', array( 'start' => $day, 'end' => $day ), $health_token );
	$health_no_route = $dispatch( 'workouts/' . $workout_id . '/route', array(), $health_token );
	$verify( 200 === $health_allowed->get_status() && $health_no_route->get_status() >= 400, 'Health consent enables measurements without granting GPS access.' );

	$route_token = App_API_Tokens::issue_for_authorized_owner( $owner, array( 'location:read' ) );
	$route_allowed = $dispatch( 'workouts/' . $workout_id . '/route', array(), $route_token );
	$route_no_health = $dispatch( 'app/health-measurements', array( 'start' => $day, 'end' => $day ), $route_token );
	$verify( 200 === $route_allowed->get_status() && $route_no_health->get_status() >= 400, 'GPS consent enables routes without granting health access.' );

	WP_CLI::success( 'Private analytics API passed ' . $checks . ' owner, payload, filter, cache and consent assertions.' );
} finally {
	global $wpdb;
	foreach ( $workout_ids as $id ) {
		Database::write( 'delete', Database::table( 'trackpoints' ), array( 'workout_id' => $id ) );
		Database::write( 'delete', Database::table( 'lengths' ), array( 'workout_id' => $id ) );
		Database::write( 'delete', Database::table( 'performances' ), array( 'workout_id' => $id ) );
		Database::write( 'delete', Database::table( 'events' ), array( 'user_id' => (int) $owners[0] ) );
		Database::write( 'delete', Database::table( 'workouts' ), array( 'id' => $id, 'user_id' => (int) $owners[0] ) );
	}
	wp_set_current_user( $previous );
	if ( $owners ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $owners as $id ) wp_delete_user( $id );
	}
}
