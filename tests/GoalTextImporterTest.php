<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Goal_Text_Importer;
use SwimLogEvaluation\Swim_Goals;

require_once dirname( __DIR__ ) . '/includes/class-swim-goals.php';
require_once dirname( __DIR__ ) . '/includes/class-goal-text-importer.php';

final class GoalTextImporterTest extends TestCase {
	public function test_example_text_creates_separate_goal_definitions_with_month_and_explicit_dates() {
		$text = "In the month of December 2026:\n" .
			"Swim 1 mile for time in 1 session.\n" .
			"Swim 15K during the month\n" .
			"Swim 20K during the month\n" .
			"Swim 50K between 12/1/2026 and 12/31/2026\n" .
			"Swim 1 hour in a single workout in December\n" .
			"Swim 15 hours between 12/1/2026 and 12/31/2026\n" .
			"Swim 20 hours in the month\n" .
			"Swim 10 hours in the month\n" .
			"Swim 20 workouts in December\n" .
			"Swim 10 workouts in December\n" .
			"Swim 5 workouts between 12/1/2026 and 12/31/2026\n" .
			"Swim 5K in a single workout in December\n" .
			"Swim 3K in a single workout in the month\n" .
			"Swim 2K in a single workout between 12/1/2026 and 12/31/2026\n" .
			"Swim 1K during the month in a single workout";
		$goals = Goal_Text_Importer::parse( $text, 'm' );
		$this->assertIsArray( $goals );
		$this->assertCount( 15, $goals );
		$this->assertSame( Swim_Goals::SINGLE_WORKOUT, $goals[0]['goal_type'] );
		$this->assertEquals( 1609.344, $goals[0]['target_distance'] );
		$this->assertArrayNotHasKey( 'target_duration_ms', $goals[0] );
		$this->assertSame( Swim_Goals::PERIOD, $goals[1]['goal_type'] );
		$this->assertSame( 15000.0, $goals[1]['target_distance'] );
		$this->assertSame( Swim_Goals::SINGLE_DURATION, $goals[4]['goal_type'] );
		$this->assertSame( 3600000, $goals[4]['target_duration_ms'] );
		$this->assertSame( Swim_Goals::PERIOD_DURATION, $goals[5]['goal_type'] );
		$this->assertSame( 54000000, $goals[5]['target_duration_ms'] );
		$this->assertSame( Swim_Goals::PERIOD_COUNT, $goals[8]['goal_type'] );
		$this->assertSame( 20, $goals[8]['target_count'] );
		$this->assertSame( Swim_Goals::SINGLE_WORKOUT, $goals[11]['goal_type'] );
		$this->assertSame( '2026-12-01', $goals[11]['start_date'] );
		$this->assertSame( '2026-12-31', $goals[11]['end_date'] );
		$this->assertSame( '2026-12-01', $goals[14]['start_date'] );
		$this->assertSame( '2026-12-31', $goals[14]['end_date'] );
	}

	public function test_implicit_time_target_and_new_personal_best_language_are_distinct() {
		$timed = Goal_Text_Importer::parse( "In the month of December 2026:\nSwim 1 mile for time in 1 session with a time of 23:40.00", 'm' );
		$this->assertIsArray( $timed );
		$this->assertSame( Swim_Goals::SINGLE_WORKOUT, $timed[0]['goal_type'] );
		$this->assertSame( 1420000, $timed[0]['target_duration_ms'] );
		$pb = Goal_Text_Importer::parse( "In the month of December 2026:\nSwim 1 mile for time in 1 session with creating a new PB", 'm' );
		$this->assertIsArray( $pb );
		$this->assertSame( Swim_Goals::SINGLE_WORKOUT_PB, $pb[0]['goal_type'] );
	}

	public function test_yards_default_and_nonbreaking_space_lines_are_normalized() {
		$goals = Goal_Text_Importer::parse( "In the month of December 2026:\nSwim 1 mile in a single workout\nSwim 1K during the month ", 'yd' );
		$this->assertIsArray( $goals );
		$this->assertSame( 1760.0, $goals[0]['target_distance'] );
		$this->assertEqualsWithDelta( 1093.6133, $goals[1]['target_distance'], 0.001 );
	}

	public function test_malformed_lines_fail_the_whole_preview_instead_of_silently_skipping_goals() {
		$this->assertInstanceOf( \WP_Error::class, Goal_Text_Importer::parse( "In the month of December 2026:\nSwim 5K in the month\nDo something" ) );
		$this->assertInstanceOf( \WP_Error::class, Goal_Text_Importer::parse( "Swim 5K between 12/31/2026 and 12/1/2026" ) );
		$this->assertInstanceOf( \WP_Error::class, Goal_Text_Importer::parse( "In the month of December 2026:\nSwim 1K with a time of 99:99.00 in 1 session" ) );
	}
}
