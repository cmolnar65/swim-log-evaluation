<?php
// Synthetic WordPress integration: goals, normalized swim totals, owner scoping and calendar boundaries.
use SwimLogEvaluation\{Admin_Goals, Database, Swim_Goals};

require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-ui.php';
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-goals.php';

$checks = 0;
$verify = static function ( $condition, $message ) use ( &$checks ) { ++$checks; if ( ! $condition ) throw new RuntimeException( $message ); };
$owner = wp_create_user( 'swimlog_goals_owner_' . wp_generate_password( 8, false ), wp_generate_password( 32 ) );
$other = wp_create_user( 'swimlog_goals_other_' . wp_generate_password( 8, false ), wp_generate_password( 32 ) );
if ( is_wp_error( $owner ) || is_wp_error( $other ) ) throw new RuntimeException( 'Create synthetic goal owners.' );
$owner = (int) $owner; $other = (int) $other;
$old_user = get_current_user_id(); $get = $_GET; $created_workouts = array(); $created_goals = array();
try {
	foreach ( array( $owner, $other ) as $user_id ) ( new WP_User( $user_id ) )->add_cap( 'swimlog_manage_own_workouts' );
	$verify( SWIMLOG_EVALUATION_DB_VERSION === get_option( 'swimlog_db_version' ) && Database::schema_is_complete(), 'Current schema is installed and complete.' );
	$today = wp_date( 'Y-m-d', null, wp_timezone() );
	$past_start = wp_date( 'Y-m-d', time() - ( 5 * DAY_IN_SECONDS ), wp_timezone() );
	$past_middle = wp_date( 'Y-m-d', time() - ( 4 * DAY_IN_SECONDS ), wp_timezone() );
	$crossing_day = wp_date( 'Y-m-d', time() - ( 3 * DAY_IN_SECONDS ), wp_timezone() );
	$past_later = wp_date( 'Y-m-d', time() - ( 2 * DAY_IN_SECONDS ), wp_timezone() );
	$past_end = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS, wp_timezone() );
	$due = wp_date( 'Y-m-d', time() + ( 7 * DAY_IN_SECONDS ), wp_timezone() );
	$now = current_time( 'mysql' );
	$insert_workout = static function ( $type, $date, $distance_m, $duration_ms = null ) use ( $owner, $now, &$created_workouts ) {
		global $wpdb;
		Database::write( 'insert', Database::table( 'workouts' ), array( 'user_id' => $owner, 'workout_type' => $type, 'workout_start' => $date . ' 08:00:00', 'total_distance_m' => $distance_m, 'elapsed_time_ms' => $duration_ms, 'created_at' => $now, 'updated_at' => $now ) );
		$id = (int) $wpdb->insert_id; $created_workouts[] = $id; return $id;
	};
	$insert_workout( 'pool', $past_start, 1000, 7200000 );
	$insert_workout( 'pool', $past_middle, 914.4, 3600000 ); // 1,000 yd, normalized in canonical meters.
	$crossing_workout_id = $insert_workout( 'open_water', $crossing_day, 500, 1800000 );
	$insert_workout( 'running', $past_middle, 5000, 9999999 );
	$insert_workout( 'pool', $past_later, 5000, 5400000 );
	$insert_workout( 'pool', $past_end, 10000, 3600000 );
	$insert_workout( 'pool', $today, 900, 1800000 );
	$period = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::PERIOD, 'course_unit' => 'm', 'target_distance' => '2000', 'start_date' => $past_start, 'end_date' => $past_end, 'title' => 'Synthetic all-swimming period' ) );
	$verify( ! is_wp_error( $period ), 'Create date-range goal.' ); $created_goals[] = $period['id'];
	$verify( abs( $period['progress_meters'] - 2000 ) < 0.001 && 100.0 === $period['progress_percent'] && $crossing_day === $period['completion_date'] && 'achieved' === $period['status'], 'Date-range progress caps at its target on the first crossing day and excludes later in-range swims, land and out-of-range distance.' );
	// Test migration before adding later fixtures within the same date range.
	$legacy_snapshot = Swim_Goals::get_for_user( $period['id'], $owner );
	Database::write( 'delete', Database::table( 'goal_achievements' ), array( 'user_id' => $owner, 'goal_id' => $period['id'], 'period_key' => 'legacy' ) );
	$verify( Swim_Goals::migrate_legacy_achievements(), 'Idempotent legacy achievement migration succeeds.' );
	$restored_snapshot = Database::read( 'get_row', $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND goal_id = %d AND period_key = %s', Database::table( 'goal_achievements' ), $owner, $period['id'], 'legacy' ) );
	$legacy_goal_row = Database::read( 'get_row', $wpdb->prepare( 'SELECT title,updated_at FROM %i WHERE user_id = %d AND id = %d', Database::table( 'goals' ), $owner, $period['id'] ) );
	$verify( $restored_snapshot && $legacy_snapshot['completion_date'] === $restored_snapshot->achievement_date && 'Synthetic all-swimming period' === $legacy_goal_row->title && $legacy_snapshot['updated_at'] === $legacy_goal_row->updated_at, 'Legacy migration snapshots completed history without rewriting its goal record.' );
	$single_workout_goal = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::PERIOD, 'single_workout' => '1', 'course_unit' => 'm', 'target_distance' => '5000', 'start_date' => $past_start, 'end_date' => $past_end, 'title' => 'Synthetic 5K single workout' ) );
	$verify( ! is_wp_error( $single_workout_goal ), 'Create single-workout date-range goal.' ); $created_goals[] = $single_workout_goal['id'];
	$verify( 5000.0 === $single_workout_goal['progress_meters'] && 100.0 === $single_workout_goal['progress_percent'] && $past_later === $single_workout_goal['completion_date'] && 'achieved' === $single_workout_goal['status'], 'Single-workout goal uses the first qualifying swim, caps progress, and ignores the larger later workout.' );
	$timed_distance = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::SINGLE_WORKOUT, 'course_unit' => 'm', 'target_distance' => '5000', 'target_duration_ms' => '5400000', 'start_date' => $past_start, 'end_date' => $past_end, 'title' => 'Synthetic timed distance' ) );
	$verify( ! is_wp_error( $timed_distance ) && $past_later === $timed_distance['completion_date'] && 5400000 === (int) $timed_distance['result_duration_ms'], 'A distance-and-time goal requires one swim to meet both limits and retains its recorded time.' ); $created_goals[] = $timed_distance['id'];
	global $wpdb;
	$timed_history = Database::read( 'get_row', $wpdb->prepare( 'SELECT workout_id,result_duration_ms FROM %i WHERE goal_id = %d AND user_id = %d AND period_key = %s', Database::table( 'goal_achievements' ), $timed_distance['id'], $owner, 'legacy' ) );
	$verify( $timed_history && 5400000 === (int) $timed_history->result_duration_ms && (int) $timed_distance['completion_workout_id'] === (int) $timed_history->workout_id, 'Timed single-workout goals preserve the qualifying workout and elapsed time in immutable achievement history.' );
	$duration_total = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::PERIOD_DURATION, 'course_unit' => 'm', 'target_duration_ms' => '18000000', 'start_date' => $past_start, 'end_date' => $past_end, 'title' => 'Synthetic five hours' ) );
	$verify( ! is_wp_error( $duration_total ) && 18000000 === (int) $duration_total['progress_duration_ms'] && $past_later === $duration_total['completion_date'] && 'achieved' === $duration_total['status'], 'Date-range duration sums elapsed pool and open-water swim time, ignores land activity, and stops at the first target crossing.' ); $created_goals[] = $duration_total['id'];
	$single_duration = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::SINGLE_DURATION, 'course_unit' => 'm', 'target_duration_ms' => '3600000', 'start_date' => $past_start, 'end_date' => $past_end, 'title' => 'Synthetic one hour workout' ) );
	$verify( ! is_wp_error( $single_duration ) && $past_start === $single_duration['completion_date'] && 7200000 === (int) $single_duration['result_duration_ms'], 'Single-workout duration records the qualifying workout time and freezes the first achievement.' ); $created_goals[] = $single_duration['id'];
	$count_goal = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::PERIOD_COUNT, 'course_unit' => 'm', 'target_count' => '3', 'start_date' => $past_start, 'end_date' => $past_end, 'title' => 'Synthetic swim count' ) );
	$verify( ! is_wp_error( $count_goal ) && 3 === (int) $count_goal['progress_count'] && $crossing_day === $count_goal['completion_date'] && 'achieved' === $count_goal['status'], 'Date-range workout count counts pool and open-water swims, excludes land workouts, and records the crossing date.' ); $created_goals[] = $count_goal['id'];
	$single = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::SINGLE, 'course_unit' => 'm', 'target_distance_value' => 1500, 'target_pace_ms' => 120000, 'start_date' => $today, 'end_date' => $due, 'title' => 'Synthetic pace goal' ) );
	$verify( ! is_wp_error( $single ), 'Create one-time pace goal.' ); $created_goals[] = $single['id'];
	$one_day = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::PERIOD, 'course_unit' => 'yd', 'target_distance' => '500', 'start_date' => $past_middle, 'end_date' => $past_middle, 'title' => 'Synthetic one-day goal' ) );
	$verify( ! is_wp_error( $one_day ), 'Create one-day period goal.' ); $created_goals[] = $one_day['id'];
	$performance_workout = $insert_workout( 'pool', $today, 1500, 1700000 );
	Database::write( 'insert', Database::table( 'performances' ), array( 'user_id' => $owner, 'workout_id' => $performance_workout, 'distance_value' => 1500, 'course_unit' => 'm', 'stroke' => 'BR', 'duration_ms' => 1700000, 'evaluation_version' => 'synthetic', 'achieved_at' => $now, 'created_at' => $now ) );
	$single = Swim_Goals::get_for_user( $single['id'], $owner );
	$verify( 'achieved' === $single['status'] && '' === $single['stroke'] && substr( $now, 0, 10 ) === $single['completion_date'], 'Matching exact-course performance at any stroke achieves the one-time goal and reports its completion date.' );
	$monthly_month = '2026-10';
	$monthly_start = $monthly_month . '-01';
	$monthly_end = ( new \DateTimeImmutable( $monthly_start, wp_timezone() ) )->modify( 'last day of this month' )->format( 'Y-m-d' );
	$insert_workout( 'pool', '2026-10-10', 1000, 1800000 );
	$insert_workout( 'pool', '2026-10-15', 914.4, 1800000 ); // 1,000 yd, normalized in canonical meters.
	$monthly_crossing_day = '2026-10-20';
	$insert_workout( 'open_water', $monthly_crossing_day, 500, 1800000 );
	$insert_workout( 'running', '2026-10-21', 5000, 9999999 );
	$monthly = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::MONTHLY_DISTANCE, 'course_unit' => 'm', 'target_distance' => '2000', 'start_month' => $monthly_month, 'end_month' => $monthly_month, 'title' => 'Synthetic monthly recurring' ) );
	$verify( ! is_wp_error( $monthly ), 'Create recurring monthly distance goal.' ); $created_goals[] = $monthly['id'];
	$verify( 1 === $monthly['period_count'] && 1 === $monthly['achievement_count'] && 2000.0 === $monthly['periods'][0]['progress_meters'] && 'achieved' === $monthly['periods'][0]['status'] && $monthly_crossing_day === $monthly['periods'][0]['completion_date'], 'Monthly goal evaluates swims within its configured calendar month, excludes land workouts, and records the first crossing date.' );
	$week_start = ( new \DateTimeImmutable( $today, wp_timezone() ) )->modify( 'monday this week' );
	$week_end = $week_start->modify( '+6 days' );
	$insert_workout( 'pool', $week_start->format( 'Y-m-d' ), 100, 600000 );
	$insert_workout( 'pool', $week_start->modify( '+1 day' )->format( 'Y-m-d' ), 100, 600000 );
	$insert_workout( 'pool', $week_start->modify( '+2 days' )->format( 'Y-m-d' ), 100, 600000 );
	$frequency = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::WEEKLY_FREQUENCY, 'frequency_per_week' => 3, 'start_date' => $week_start->format( 'Y-m-d' ), 'end_date' => $week_end->format( 'Y-m-d' ), 'title' => 'Synthetic three swims each week' ) );
	$verify( ! is_wp_error( $frequency ), 'Create weekly frequency goal.' ); $created_goals[] = $frequency['id'];
	$verify( 1 === $frequency['period_count'] && 1 === $frequency['achievement_count'] && 'achieved' === $frequency['periods'][0]['status'] && 3 === $frequency['periods'][0]['session_count'], 'Weekly frequency goal counts swim workouts once and caps the weekly session display at target.' );
	$pb = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::PB_IMPROVEMENT, 'course_unit' => 'm', 'target_distance_value' => 1500, 'stroke' => 'BR', 'target_improvement_seconds' => '10', 'end_date' => $due, 'title' => 'Synthetic breaststroke improvement' ) );
	$verify( ! is_wp_error( $pb ) && 1700000 === $pb['baseline_duration_ms'], 'PB improvement goal snapshots the matching distance/course/stroke baseline.' ); $created_goals[] = $pb['id'];
	$workout_pb = Swim_Goals::create( $owner, array( 'goal_type' => Swim_Goals::SINGLE_WORKOUT_PB, 'course_unit' => 'm', 'target_distance' => '5000', 'start_date' => $today, 'end_date' => $due, 'title' => 'Synthetic 5K workout PB' ) );
	$verify( ! is_wp_error( $workout_pb ) && 5400000 === (int) $workout_pb['baseline_duration_ms'], 'A workout PB goal snapshots the best existing time for its measured whole-workout distance.' ); $created_goals[] = $workout_pb['id'];
	$workout_pb_record = $insert_workout( 'pool', $today, 5000, 3000000 );
	$workout_pb = Swim_Goals::get_for_user( $workout_pb['id'], $owner );
	$verify( 'achieved' === $workout_pb['status'] && $today === $workout_pb['completion_date'] && $workout_pb_record === $workout_pb['completion_workout_id'] && 3000000 === (int) $workout_pb['current_best_duration_ms'], 'A faster matching workout inside the goal dates creates the personal-best achievement.' );
	$pb_workout = $insert_workout( 'pool', $today, 1500, 1685000 );
	$after_goal = current_time( 'mysql' );
	Database::write( 'insert', Database::table( 'performances' ), array( 'user_id' => $owner, 'workout_id' => $pb_workout, 'distance_value' => 1500, 'course_unit' => 'm', 'stroke' => 'BR', 'duration_ms' => 1685000, 'evaluation_version' => 'synthetic', 'achieved_at' => $after_goal, 'created_at' => $after_goal ) );
	$pb = Swim_Goals::get_for_user( $pb['id'], $owner );
	$verify( 'achieved' === $pb['status'] && 100.0 === $pb['progress_percent'] && substr( $after_goal, 0, 10 ) === $pb['completion_date'] && 15000 === $pb['current_improvement_ms'], 'PB goal completes only when a post-creation performance improves the snapshotted baseline by its target.' );
	$month_start = $monthly_start;
	$month_end = $monthly_end;
	$monthly_markers = Swim_Goals::calendar_markers( $owner, $month_start, $month_end );
	$frequency_markers = Swim_Goals::calendar_markers( $owner, $week_start->format( 'Y-m-d' ), $week_end->format( 'Y-m-d' ) );
	$pb_markers = Swim_Goals::calendar_markers( $owner, $today, $due );
	$verify( ! empty( array_filter( $monthly_markers, static function ( $marker ) use ( $monthly ) { return $marker['id'] === $monthly['id']; } ) ) && ! empty( array_filter( $frequency_markers, static function ( $marker ) use ( $frequency ) { return $marker['id'] === $frequency['id']; } ) ) && ! empty( array_filter( $pb_markers, static function ( $marker ) use ( $pb ) { return $marker['id'] === $pb['id'] && 'goal_due' === $marker['marker']; } ) ), 'Calendar exposes private monthly, weekly and PB goal markers in their date ranges.' );
	Database::write( 'delete', Database::table( 'workouts' ), array( 'user_id' => $owner, 'id' => $crossing_workout_id ) );
	$period_after_correction = Swim_Goals::get_for_user( $period['id'], $owner );
	$monthly_after_correction = Swim_Goals::get_for_user( $monthly['id'], $owner );
	$frequency_after_correction = Swim_Goals::get_for_user( $frequency['id'], $owner );
	$verify( 'achieved' === $period_after_correction['status'] && $crossing_day === $period_after_correction['completion_date'] && 1 === $monthly_after_correction['achievement_count'] && 1 === $frequency_after_correction['achievement_count'], 'Recorded period, monthly and weekly achievements remain immutable after a source workout is deleted.' );
	Database::write( 'delete', Database::table( 'performances' ), array( 'user_id' => $owner, 'workout_id' => $pb_workout ) );
	Database::write( 'delete', Database::table( 'workouts' ), array( 'user_id' => $owner, 'id' => $pb_workout ) );
	$pb_after_correction = Swim_Goals::get_for_user( $pb['id'], $owner );
	$verify( 'achieved' === $pb_after_correction['status'] && substr( $after_goal, 0, 10 ) === $pb_after_correction['completion_date'] && 100.0 === $pb_after_correction['progress_percent'], 'Recorded PB achievement remains immutable after its performance and workout are removed.' );
	$verify( array() === Swim_Goals::list_for_user( $other ), 'Another swimmer cannot list this owner’s goals.' );
	$verify( false === Swim_Goals::delete_for_user( $period['id'], $other ), 'Another swimmer cannot delete this owner’s goal.' );
	$markers = Swim_Goals::calendar_markers( $owner, $past_start, $due );
	$marker_pairs = array(); foreach ( $markers as $marker ) $marker_pairs[] = $marker['id'] . ':' . $marker['marker'];
	$verify( in_array( $period['id'] . ':goal_start', $marker_pairs, true ) && in_array( $period['id'] . ':goal_end', $marker_pairs, true ) && in_array( $single['id'] . ':goal_due', $marker_pairs, true ) && in_array( $one_day['id'] . ':goal_start_end', $marker_pairs, true ) && in_array( $single_workout_goal['id'] . ':goal_start', $marker_pairs, true ) && in_array( $single_workout_goal['id'] . ':goal_end', $marker_pairs, true ), 'Private calendar includes date-range first/last days, one-day range and the one-time due date.' );
	wp_set_current_user( $owner ); $_GET = array( 'page' => 'swimlog-goals' ); ob_start(); Admin_Goals::page(); $page = ob_get_clean();
	$verify( false !== strpos( $page, 'Set Goal' ) && false !== strpos( $page, 'List Goals' ) && false !== strpos( $page, 'Synthetic all-swimming period' ) && false !== strpos( $page, 'Synthetic pace goal' ) && false !== strpos( $page, 'Synthetic 5K single workout' ) && false !== strpos( $page, 'Single Workout' ) && false !== strpos( $page, 'Recurring monthly distance' ) && false !== strpos( $page, 'Weekly swim frequency' ) && false !== strpos( $page, 'Personal-best improvement' ) && false !== strpos( $page, 'Completed ' ), 'Goals page lists private goals, progress and achieved completion dates.' );
	$verify( Swim_Goals::delete_for_user( $period['id'], $owner ) && Swim_Goals::delete_for_user( $single['id'], $owner ) && Swim_Goals::delete_for_user( $one_day['id'], $owner ) && Swim_Goals::delete_for_user( $single_workout_goal['id'], $owner ) && Swim_Goals::delete_for_user( $monthly['id'], $owner ) && Swim_Goals::delete_for_user( $frequency['id'], $owner ) && Swim_Goals::delete_for_user( $pb['id'], $owner ), 'Owner can remove their goals.' );
	$created_goals = array();
	WP_CLI::success( 'Synthetic swim goal storage, progress, ownership and calendar checks passed ' . $checks . ' assertions.' );
} finally {
	wp_set_current_user( $owner );
	foreach ( $created_goals as $goal_id ) Swim_Goals::delete_for_user( $goal_id, $owner );
	foreach ( $created_workouts as $workout_id ) {
		Database::write( 'delete', Database::table( 'performances' ), array( 'user_id' => $owner, 'workout_id' => $workout_id ) );
		Database::write( 'delete', Database::table( 'workouts' ), array( 'user_id' => $owner, 'id' => $workout_id ) );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $owner ); wp_delete_user( $other );
	$_GET = $get; wp_set_current_user( $old_user );
}


