<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-land-activity.php';
require_once __DIR__ . '/class-database.php';

/** Store a private, manually entered non-swim activity in normalized workout history. */
final class Manual_Land_Activity {
	/** Validate and normalize browser values before any database write. */
	public static function validate_input( $input ) {
		if ( ! is_array( $input ) ) return new \WP_Error( 'swimlog_manual_land_input', __( 'Enter valid activity details.', 'chriss-swim-training-progress-evaluation' ) );
		$type = sanitize_key( (string) ( $input['activity'] ?? '' ) );
		if ( ! isset( Land_Activity::labels()[ $type ] ) ) return new \WP_Error( 'swimlog_manual_land_type', __( 'Choose a supported activity type.', 'chriss-swim-training-progress-evaluation' ) );
		$start = trim( (string) ( $input['start'] ?? '' ) );
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $start, wp_timezone() );
		$errors = \DateTimeImmutable::getLastErrors();
		if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d\TH:i' ) !== $start ) return new \WP_Error( 'swimlog_manual_land_start', __( 'Enter a valid activity date and time.', 'chriss-swim-training-progress-evaluation' ) );
		$unit = sanitize_key( (string) ( $input['distance_unit'] ?? 'm' ) );
		if ( ! in_array( $unit, array( 'm', 'km', 'mi' ), true ) ) return new \WP_Error( 'swimlog_manual_land_unit', __( 'Choose meters, kilometers or miles.', 'chriss-swim-training-progress-evaluation' ) );
		$distance_input = trim( (string) ( $input['distance'] ?? '' ) );
		$distance = null;
		if ( '' !== $distance_input ) {
			if ( ! is_numeric( $distance_input ) || ! is_finite( (float) $distance_input ) || (float) $distance_input < 0 || (float) $distance_input > 1000000 ) return new \WP_Error( 'swimlog_manual_land_distance', __( 'Enter a valid non-negative distance.', 'chriss-swim-training-progress-evaluation' ) );
			$factor = 'mi' === $unit ? 1609.344 : ( 'km' === $unit ? 1000 : 1 );
			$distance = (float) $distance_input * $factor;
		}
		$duration_input = trim( (string) ( $input['duration_minutes'] ?? '' ) );
		$duration = null;
		if ( '' !== $duration_input ) {
			if ( ! is_numeric( $duration_input ) || ! is_finite( (float) $duration_input ) || (float) $duration_input < 0 || (float) $duration_input > 1000000 ) return new \WP_Error( 'swimlog_manual_land_duration', __( 'Enter a valid non-negative duration.', 'chriss-swim-training-progress-evaluation' ) );
			$duration = (int) round( (float) $duration_input * 60000 );
		}
		$environment = 'hiking' === $type ? 'outdoor' : ( 'indoor_rowing' === $type ? 'indoor' : null );
		return array(
			'workout_type' => $type,
			'activity_environment' => $environment,
			'workout_start' => $date->format( 'Y-m-d H:i:s' ),
			'total_distance_m' => $distance,
			'original_distance' => $distance,
			'original_distance_unit' => null === $distance ? null : 'm',
			'elapsed_time_ms' => $duration,
			'moving_time_ms' => null,
		);
	}

	/** Create an owner-only manual activity. */
	public static function save( $owner, $input ) {
		$owner = absint( $owner );
		if ( ! Land_Activity::authorized( $owner ) ) return new \WP_Error( 'swimlog_manual_land_owner', __( 'Only the owner can add an activity.', 'chriss-swim-training-progress-evaluation' ) );
		$row = self::validate_input( $input );
		if ( is_wp_error( $row ) ) return $row;
		global $wpdb;
		$now = current_time( 'mysql' );
		$row['user_id'] = $owner;
		$row['source_type'] = 'manual';
		$row['created_at'] = $now;
		$row['updated_at'] = $now;
		if ( false === Database::write( 'insert', Database::table( 'workouts' ), $row ) ) return new \WP_Error( 'swimlog_manual_land_save', __( 'The activity could not be saved. Please try again.', 'chriss-swim-training-progress-evaluation' ) );
		$id = (int) $wpdb->insert_id;
        require_once __DIR__ . '/class-workout-visibility.php';
        if ( ! Workout_Visibility::created( $id, $owner ) ) {
            Database::write( 'delete', Database::table( 'workouts' ), array( 'id' => $id, 'user_id' => $owner ) );
            return new \WP_Error( 'swimlog_manual_land_save', __( 'The activity could not be saved. Please try again.', 'chriss-swim-training-progress-evaluation' ) );
        }
        return $id;
	}
}
