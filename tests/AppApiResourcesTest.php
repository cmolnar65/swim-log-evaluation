<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\App_API_Resources;
use SwimLogEvaluation\App_API_Tokens;

require_once dirname( __DIR__ ) . '/includes/class-app-api-tokens.php';
require_once dirname( __DIR__ ) . '/includes/class-app-api-resources.php';

final class AppApiResourcesTestRequest {
	private $authorization;
	private $files;
	private $json;
	public function __construct( $authorization, $files = array(), $json = array() ) { $this->authorization = $authorization; $this->files = $files; $this->json = $json; }
	public function get_header( $name ) { return 'authorization' === strtolower( $name ) ? $this->authorization : ''; }
	public function get_file_params() { return $this->files; }
	public function get_json_params() { return $this->json; }
}

final class AppApiResourcesTest extends TestCase {
	private $previous;

	protected function setUp(): void {
		global $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta;
		$this->previous = array(
			'user' => $swimlog_test_current_user_id ?? null,
			'caps' => $swimlog_test_capabilities ?? null,
			'logged_in' => $swimlog_test_logged_in ?? null,
			'meta' => $swimlog_test_user_meta ?? null,
		);
		$swimlog_test_current_user_id = 42;
		$swimlog_test_capabilities = array( 'swimlog_view_own_results' => true, 'swimlog_manage_own_workouts' => true );
		$swimlog_test_logged_in = true;
		$swimlog_test_user_meta = array( 42 => array( 'swimlog_rest_api_access' => '1' ) );
	}

	protected function tearDown(): void {
		global $swimlog_test_current_user_id, $swimlog_test_capabilities, $swimlog_test_logged_in, $swimlog_test_user_meta;
		$swimlog_test_current_user_id = $this->previous['user'];
		$swimlog_test_capabilities = $this->previous['caps'];
		$swimlog_test_logged_in = $this->previous['logged_in'];
		$swimlog_test_user_meta = $this->previous['meta'];
	}
	public function test_core_resource_routes_are_registered_and_documented() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-app-api-resources.php' );
		$doc = file_get_contents( dirname( __DIR__ ) . '/REST-API.md' );
		$routes = array(
			'/workouts',
			'/workouts/import',
			'/workouts/{id}',
			'/workouts/{id}/manual-document',
			'/locations',
			'/goals',
			'/goals/{id}',
			'/goals/{id}/achievements',
			'/planned-workouts',
			'/planned-workouts/{id}',
			'/planned-workouts/duplicate-week',
			'/planned-workouts/{id}/move',
			'/planned-workouts/{id}/duplicate',
			'/planned-workouts/{id}/recurrence',
			'/planned-workouts/{id}/status',
			'/planned-workouts/{id}/completion-candidates',
			'/planned-workouts/{id}/completed-workout',
			'/planned-workouts/{id}/structure',
			'/structured-workouts',
			'/structured-workouts/{id}',
			'/structured-workouts/{id}/lifecycle',
			'/event-records',
			'/event-records/{id}',
			'/event-records/{id}/result',
		);
		foreach ( $routes as $route ) $this->assertStringContainsString( $route, $doc, 'Missing API documentation for ' . $route );
		$this->assertStringContainsString( 'App_API_Resources::register(self::NS)', file_get_contents( dirname( __DIR__ ) . '/includes/class-rest-api.php' ) );
		$this->assertStringContainsString( 'goals:write', $source );
		$this->assertStringContainsString( 'planning:write', $source );
		$this->assertStringContainsString( 'events:write', $source );
		$this->assertStringContainsString( 'workouts:write', $source );
		$this->assertStringContainsString( "'callback' => array( __CLASS__, 'create_location' )", $source );
		$this->assertStringContainsString( "'permission_callback' => array( __CLASS__, 'workouts_write_permission' )", $source );
		$this->assertStringContainsString( 'coordinates or private notes', $source );
		$locations_start = strpos( $source, 'public static function locations' );
		$locations_end = strpos( $source, 'public static function update_workout', $locations_start );
		$locations_projection = substr( $source, $locations_start, $locations_end - $locations_start );
		$this->assertStringNotContainsString( '$row->latitude', $locations_projection );
		$this->assertStringNotContainsString( '$row->longitude', $locations_projection );
		$this->assertStringNotContainsString( '$row->notes', $locations_projection );
	}

	public function test_location_creation_reuses_owner_scoped_location_service_and_rejects_private_fields() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-app-api-resources.php' );
		$doc = file_get_contents( dirname( __DIR__ ) . '/REST-API.md' );
		$this->assertStringContainsString( 'Location::save( self::owner(), $payload )', $source );
		$this->assertStringContainsString( "array( 'name', 'pool_length', 'pool_unit' )", $source );
		$this->assertStringContainsString( '`POST /locations` requires `workouts:write`', $doc );

		$missing_name = App_API_Resources::create_location( new AppApiResourcesTestRequest( '', array(), array( 'pool_length' => 25, 'pool_unit' => 'm' ) ) );
		$this->assertTrue( is_wp_error( $missing_name ) );
		$this->assertSame( 'swimlog_api_payload_fields', $missing_name->get_error_code() );

		$private_fields = App_API_Resources::create_location( new AppApiResourcesTestRequest( '', array(), array( 'name' => 'Synthetic pool', 'latitude' => 12.5, 'longitude' => 20.5 ) ) );
		$this->assertTrue( is_wp_error( $private_fields ) );
		$this->assertSame( 'swimlog_api_payload_fields', $private_fields->get_error_code() );
	}

	public function test_workout_file_import_requires_one_nonempty_file_and_caps_request_size() {
		$missing = App_API_Resources::import_workout_file( new AppApiResourcesTestRequest( '', array() ) );
		$this->assertTrue( is_wp_error( $missing ) );
		$this->assertSame( 'swimlog_api_upload_file', $missing->get_error_code() );

		$extra = App_API_Resources::import_workout_file( new AppApiResourcesTestRequest( '', array( 'file' => array(), 'unexpected' => array() ) ) );
		$this->assertTrue( is_wp_error( $extra ) );
		$this->assertSame( 'swimlog_api_upload_file', $extra->get_error_code() );

		$oversized = App_API_Resources::import_workout_file( new AppApiResourcesTestRequest( '', array(
			'file' => array( 'error' => UPLOAD_ERR_OK, 'tmp_name' => '/not-opened-by-size-check', 'name' => 'session.fit', 'size' => 10485761 ),
		) ) );
		$this->assertTrue( is_wp_error( $oversized ) );
		$this->assertSame( 413, $oversized->get_error_data()['status'] );
	}

	public function test_workout_file_import_uses_write_scope_and_existing_importer() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-app-api-resources.php' );
		$doc = file_get_contents( dirname( __DIR__ ) . '/REST-API.md' );
		$this->assertStringContainsString( "'/workouts/import'", $source );
		$this->assertStringContainsString( "'callback' => array( __CLASS__, 'import_workout_file' )", $source );
		$this->assertStringContainsString( "'permission_callback' => array( __CLASS__, 'workouts_write_permission' )", $source );
		$this->assertStringContainsString( '$owner = self::owner();', $source );
		$this->assertStringContainsString( 'Importer::import_upload( $owner, $file )', $source );
		$this->assertStringContainsString( "'swimlog_duplicate', 'swimlog_external_duplicate'", $source );
		$this->assertStringContainsString( "'swimlog_import_busy', 'swimlog_import_failed'", $source );
		$this->assertStringContainsString( 'Retry the same file.', $source );
		$this->assertStringContainsString( 'multipart/form-data', $doc );
		foreach ( array( '.fit', '.csv', '.gpx', '.tcx', '.zip', '.gz' ) as $extension ) $this->assertStringContainsString( $extension, $doc );
		$this->assertStringContainsString( 'with `status: duplicate`', $doc );
		$this->assertStringContainsString( 'with `status: review_required`', $doc );
	}

	public function test_resource_write_permission_sets_only_the_token_owner_and_requires_its_scope() {
		global $swimlog_test_current_user_id, $swimlog_test_user_meta;
		$token = App_API_Tokens::issue_for_authorized_owner( 42 );
		$request = new AppApiResourcesTestRequest( 'Bearer ' . $token );
		$this->assertTrue( App_API_Resources::workouts_write_permission( $request ) );
		$this->assertSame( 42, $swimlog_test_current_user_id );
		$this->assertFalse( App_API_Resources::events_write_permission( new AppApiResourcesTestRequest( 'Bearer ' . str_replace( 'slapi_42_', 'slapi_43_', $token ) ) ) );
		$stored = $swimlog_test_user_meta[42][App_API_Tokens::META_KEY];
		$stored['scopes'] = array( 'read' );
		$swimlog_test_user_meta[42][App_API_Tokens::META_KEY] = $stored;
		$this->assertFalse( App_API_Resources::workouts_write_permission( $request ) );
	}

	public function test_write_permissions_are_owner_bound_and_scope_specific() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-app-api-resources.php' );
		$this->assertStringContainsString( 'App_API_Tokens::owner_for_token( $match[1], $scope )', $source );
		$this->assertStringContainsString( 'wp_set_current_user( $owner )', $source );
		$this->assertStringContainsString( "self::scope_permission( \$request, self::WORKOUTS_SCOPE )", $source );
		$this->assertStringContainsString( "self::scope_permission( \$request, self::GOALS_SCOPE )", $source );
		$this->assertStringContainsString( "self::scope_permission( \$request, self::PLANNING_SCOPE )", $source );
		$this->assertStringContainsString( "self::scope_permission( \$request, self::EVENTS_SCOPE )", $source );
		$this->assertStringNotContainsString( "'user' =>", $source );
	}

	public function test_goal_api_refuses_to_delete_achievement_history() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-app-api-resources.php' );
		$this->assertStringContainsString( 'goal_history_exists( $id, $owner )', $source );
		$this->assertStringContainsString( 'swimlog_goal_history_immutable', $source );
		$this->assertStringContainsString( 'milestone history is preserved', $source );
		$this->assertStringContainsString( 'WHERE goal_id = %d AND user_id = %d', $source );
		$this->assertStringContainsString( "history is preserved.', 'chriss-swim-training-progress-evaluation' ), 409 )", $source );
	}

	public function test_goal_api_accepts_structured_duration_count_and_single_workout_targets() {
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-app-api-resources.php' );
		$doc = file_get_contents( dirname( __DIR__ ) . '/REST-API.md' );
		$create_start = strpos( $source, 'public static function create_goal' );
		$create_end = strpos( $source, 'public static function delete_goal', $create_start );
		$create_goal = substr( $source, $create_start, $create_end - $create_start );
		foreach ( array( 'target_distance', 'target_duration_ms', 'target_count', 'target_improvement_seconds' ) as $field ) {
			$this->assertStringContainsString( "'" . $field . "'", $create_goal );
		}
		foreach ( array( 'period_duration', 'single_duration', 'period_count', 'single_workout_distance', 'single_workout_pb' ) as $type ) {
			$this->assertStringContainsString( '`' . $type . '`', $doc );
		}
		foreach ( array( 'target_distance', 'target_duration_ms', 'target_count' ) as $field ) {
			$this->assertStringContainsString( '`' . $field . '`', $doc );
		}
		$this->assertStringContainsString( 'owner-scoped `goals:write` token', $doc );
	}
}


