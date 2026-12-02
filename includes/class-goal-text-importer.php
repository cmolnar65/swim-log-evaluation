<?php
namespace SwimLogEvaluation;

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-swim-goals.php';

/** Parse owner-entered plain text into private swim-goal definitions. */
final class Goal_Text_Importer {
	private static function error( $message ) {
		return new \WP_Error( 'swimlog_goal_text', $message );
	}

	public static function parse( $text, $default_unit = 'm' ) {
		if ( ! is_string( $text ) || ! in_array( $default_unit, array( 'm', 'yd' ), true ) ) return self::error( __( 'Enter goal text and select a valid swim course.', 'chriss-swim-training-progress-evaluation' ) );
		$text = preg_replace( '/[\x{00A0}\x{202F}]/u', ' ', $text );
		$text = trim( (string) $text );
		if ( '' === $text || strlen( $text ) > 20000 ) return self::error( __( 'Paste between 1 and 20,000 characters of goal text.', 'chriss-swim-training-progress-evaluation' ) );
		$lines = preg_split( '/\R/u', $text );
		if ( count( $lines ) > 100 ) return self::error( __( 'Goal text can contain at most 100 lines.', 'chriss-swim-training-progress-evaluation' ) );
		$months = array( 'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12 );
		$context = null;
		$goals = array();
		foreach ( $lines as $index => $raw_line ) {
			$line = trim( preg_replace( '/^\s*[-*]\s*/u', '', (string) $raw_line ) );
			if ( '' === $line ) continue;
			if ( preg_match( '/^in\s+the\s+month\s+of\s+([a-z]+)\s+(\d{4})\s*:?$/i', $line, $heading ) ) {
				$month = $months[ strtolower( $heading[1] ) ] ?? 0;
				/* translators: %d: line number in pasted goal text. */
				if ( ! $month ) return self::error( sprintf( __( 'Line %d names an unsupported month.', 'chriss-swim-training-progress-evaluation' ), $index + 1 ) );
				$context = self::month_range( (int) $heading[2], $month );
				continue;
			}
			$range = self::date_range( $line );
			/* translators: 1: line number in pasted goal text, 2: validation error. */
			if ( is_wp_error( $range ) ) return self::error( sprintf( __( 'Line %1$d: %2$s', 'chriss-swim-training-progress-evaluation' ), $index + 1, $range->get_error_message() ) );
			if ( null === $range && preg_match( '/\b(?:in|during)\s+(?:the\s+)?(?:month\s+of\s+)?([a-z]+)(?:\s+(\d{4}))?\b/i', $line, $named_month ) ) {
				$name = strtolower( $named_month[1] );
				if ( isset( $months[$name] ) ) {
					$year = isset( $named_month[2] ) && '' !== $named_month[2] ? (int) $named_month[2] : ( $context['year'] ?? 0 );
					$range = self::month_range( $year, $months[$name] );
				}
			}
			if ( null === $range ) $range = $context;
			/* translators: %d: line number in pasted goal text. */
			if ( null === $range ) return self::error( sprintf( __( 'Line %d needs a month heading or an explicit date range.', 'chriss-swim-training-progress-evaluation' ), $index + 1 ) );
			$goal = self::parse_goal_line( $line, $default_unit, $range );
			/* translators: 1: line number in pasted goal text, 2: validation error. */
			if ( is_wp_error( $goal ) ) return self::error( sprintf( __( 'Line %1$d: %2$s', 'chriss-swim-training-progress-evaluation' ), $index + 1, $goal->get_error_message() ) );
			$normalized = Swim_Goals::normalize_input( $goal );
			/* translators: 1: line number in pasted goal text, 2: validation error. */
			if ( is_wp_error( $normalized ) ) return self::error( sprintf( __( 'Line %1$d: %2$s', 'chriss-swim-training-progress-evaluation' ), $index + 1, $normalized->get_error_message() ) );
			$goals[] = $goal;
			if ( count( $goals ) > 50 ) return self::error( __( 'One import can create at most 50 goals.', 'chriss-swim-training-progress-evaluation' ) );
		}
		if ( ! $goals ) return self::error( __( 'No goal lines were found in the pasted text.', 'chriss-swim-training-progress-evaluation' ) );
		return $goals;
	}

	private static function month_range( $year, $month ) {
		if ( $year < 1970 || $year > 2200 || $month < 1 || $month > 12 ) return null;
		$start = sprintf( '%04d-%02d-01', $year, $month );
		$last_day = (int) ( new \DateTimeImmutable( $start, wp_timezone() ) )->modify( 'last day of this month' )->format( 'd' );
		return array( 'start_date' => $start, 'end_date' => sprintf( '%04d-%02d-%02d', $year, $month, $last_day ), 'year' => $year );
	}

	private static function date_range( $line ) {
		if ( ! preg_match( '/\bbetween\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\s+and\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\b/i', $line, $match ) ) return null;
		if ( ! checkdate( (int) $match[1], (int) $match[2], (int) $match[3] ) || ! checkdate( (int) $match[4], (int) $match[5], (int) $match[6] ) ) return self::error( __( 'The date range contains an invalid date.', 'chriss-swim-training-progress-evaluation' ) );
		$start = sprintf( '%04d-%02d-%02d', (int) $match[3], (int) $match[1], (int) $match[2] );
		$end = sprintf( '%04d-%02d-%02d', (int) $match[6], (int) $match[4], (int) $match[5] );
		if ( $end < $start ) return self::error( __( 'The date range ends before it starts.', 'chriss-swim-training-progress-evaluation' ) );
		return array( 'start_date' => $start, 'end_date' => $end, 'year' => (int) substr( $start, 0, 4 ) );
	}

	private static function parse_goal_line( $line, $default_unit, $range ) {
		$base = array( 'course_unit' => $default_unit, 'start_date' => $range['start_date'], 'end_date' => $range['end_date'], 'title' => sanitize_text_field( $line ) );
		if ( preg_match( '/\b(\d+(?:\.\d+)?)\s*(hours?|hrs?)\b/i', $line, $duration ) ) {
			$milliseconds = (float) $duration[1] * 3600000;
			if ( $milliseconds <= 0 || $milliseconds > 31536000000 ) return self::error( __( 'Enter a positive swim duration of no more than 8,760 hours.', 'chriss-swim-training-progress-evaluation' ) );
			$base['target_duration_ms'] = (int) round( $milliseconds );
			$base['goal_type'] = self::is_single_workout( $line ) ? Swim_Goals::SINGLE_DURATION : Swim_Goals::PERIOD_DURATION;
			return $base;
		}
		if ( preg_match( '/\b(\d+)\s+(?:swim\s+)?workouts?\b/i', $line, $count ) ) {
			$base['goal_type'] = Swim_Goals::PERIOD_COUNT;
			$base['target_count'] = (int) $count[1];
			return $base;
		}
		if ( ! preg_match( '/\b(\d+(?:\.\d+)?)\s*(kilometers?|kilometres?|km|k|miles?|mi|meters?|metres?|m)\b/i', $line, $distance ) ) return self::error( __( 'Could not find a supported swim distance, duration, or workout-count target.', 'chriss-swim-training-progress-evaluation' ) );
		$value = (float) $distance[1];
		$unit = strtolower( $distance[2] );
		if ( in_array( $unit, array( 'k', 'km', 'kilometer', 'kilometers', 'kilometre', 'kilometres' ), true ) ) {
			$value *= 1000;
			if ( 'yd' === $default_unit ) $value /= Swim_Goals::YARDS_TO_METERS;
		} elseif ( in_array( $unit, array( 'mi', 'mile', 'miles' ), true ) ) {
			$value *= 'yd' === $default_unit ? 1760 : 1609.344;
		} elseif ( 'yd' === $default_unit ) {
			$value /= Swim_Goals::YARDS_TO_METERS;
		}
		if ( ! is_finite( $value ) || $value <= 0 ) return self::error( __( 'Enter a positive swim distance.', 'chriss-swim-training-progress-evaluation' ) );
		$base['target_distance'] = $value;
		$is_single = self::is_single_workout( $line );
		$time = self::explicit_time( $line );
		if ( is_wp_error( $time ) ) return $time;
		$is_pb = (bool) preg_match( '/\b(?:new\s+PB|new\s+personal\s+best|creating\s+a\s+new\s+(?:PB|personal\s+best))\b/i', $line );
		if ( $is_pb ) {
			$base['goal_type'] = Swim_Goals::SINGLE_WORKOUT_PB;
			if ( null !== $time ) $base['target_duration_ms'] = $time;
		} elseif ( $is_single ) {
			$base['goal_type'] = Swim_Goals::SINGLE_WORKOUT;
			if ( null !== $time ) $base['target_duration_ms'] = $time;
		} else {
			$base['goal_type'] = Swim_Goals::PERIOD;
		}
		return $base;
	}

	private static function is_single_workout( $line ) {
		return (bool) preg_match( '/\b(?:single\s+(?:workout|swim|session)|one\s+(?:workout|swim|session)|(?:in|within)\s+one\s+(?:workout|swim|session)|\d+\s+sessions?)\b/i', (string) $line );
	}

	private static function explicit_time( $line ) {
		if ( ! preg_match( '/\btime\s+of\s+(\d{1,3}:\d{2}(?::\d{2})?(?:\.\d{1,2})?)\b/i', $line, $match ) ) return null;
		$parts = explode( ':', $match[1] );
		$seconds = (float) array_pop( $parts );
		$minutes = (int) array_pop( $parts );
		$hours = $parts ? (int) array_pop( $parts ) : 0;
		if ( $seconds >= 60 || ( 3 === count( explode( ':', $match[1] ) ) && $minutes >= 60 ) ) return self::error( __( 'Enter a valid time such as 23:40.00.', 'chriss-swim-training-progress-evaluation' ) );
		return (int) round( ( ( $hours * 3600 ) + ( $minutes * 60 ) + $seconds ) * 1000 );
	}
}
