<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Planned_Workout;
use SwimLogEvaluation\Rowing_Plan;

require_once dirname(__DIR__) . '/includes/class-rowing-plan.php';

final class RowingPlanTest extends TestCase {
    private function instructions() {
        return <<<'ROWING'
WARM-UP - 5 MINUTES
2:00 Very easy rowing @ 16-18 SPM, RPE 2
2:00 Easy rowing @ 18-20 SPM, RPE 3
1:00 Build effort @ 20-22 SPM, RPE 4

MAIN SET - 20 MINUTES
5 ROUNDS:
  2:00 Steady rowing @ 20-22 SPM, RPE 4
  1:00 Strong rowing @ 22-24 SPM, RPE 5-6
  1:00 Recovery rowing @ 16-18 SPM, RPE 2-3

COOL-DOWN - 5 MINUTES
2:00 Easy rowing @ 18-20 SPM, RPE 3
2:00 Very easy rowing @ 16-18 SPM, RPE 2
1:00 Relaxed rowing @ 14-16 SPM, RPE 1-2

TOTAL TIME: 30:00
ROWING;
    }

    private function data() {
        return array(
            'title' => 'Beginner rowing',
            'planned_date' => '2090-01-01',
            'workout_type' => 'indoor_rowing',
            'workout_instructions' => $this->instructions(),
            'notes' => <<<'NOTES'
Beginner endurance and technique workout.
Low to moderate resistance.

Drive: Legs > Body > Arms
Recovery: Arms > Body > Legs
Maintain a 1:2 drive-to-recovery ratio.

SPM = Strokes per minute.
RPE = Perceived exertion on a 1-10 scale.

Record actual distance from rowing machine.
NOTES,
        );
    }

    public function test_supplied_workout_preserves_text_notes_and_calculates_duration() {
        $data = $this->data();
        $parsed = Rowing_Plan::parse($data['workout_instructions']);
        $this->assertFalse(is_wp_error($parsed));
        $this->assertSame(1800000, $parsed['duration_ms']);
        $this->assertSame(array(300, 1200, 300), array_column($parsed['sections'], 'seconds'));
        $this->assertSame(5, $parsed['sections'][1]['rounds']);
        $this->assertSame(22, $parsed['sections'][1]['steps'][1]['spm_min']);
        $this->assertSame(24, $parsed['sections'][1]['steps'][1]['spm_max']);
        $this->assertSame(5, $parsed['sections'][1]['steps'][1]['rpe_min']);
        $this->assertSame(6, $parsed['sections'][1]['steps'][1]['rpe_max']);
        $saved = Planned_Workout::validate($data);
        $this->assertFalse(is_wp_error($saved));
        $this->assertSame(1800000, $saved['planned_duration_ms']);
        $this->assertSame($data['workout_instructions'], $saved['workout_instructions']);
        $this->assertSame($data['notes'], $saved['notes']);
        $this->assertNull($saved['planned_distance_m']);
        $this->assertNull($saved['pool_length_m']);
    }

    public function test_notation_accepts_typographic_dashes_and_nonbreaking_spaces() {
        $text = str_replace(array('-', ' '), array('–', "\xC2\xA0"), $this->instructions());
        $result = Rowing_Plan::parse($text);
        $this->assertFalse(is_wp_error($result));
        $this->assertSame(1800000, $result['duration_ms']);
    }

    public function test_inconsistent_or_invalid_notation_is_rejected() {
        $text = $this->instructions();
        foreach (array(
            str_replace('MAIN SET - 20 MINUTES', 'MAIN SET - 19 MINUTES', $text),
            str_replace('TOTAL TIME: 30:00', 'TOTAL TIME: 31:00', $text),
            str_replace('5 ROUNDS:', "1 ROUNDS:\n5 ROUNDS:", $text),
            str_replace('16-18 SPM', '18-16 SPM', $text),
            str_replace('RPE 5-6', 'RPE 6-5', $text),
            str_replace('RPE 5-6', 'RPE 11', $text),
            str_replace('2:00 Very easy', '0:00 Very easy', $text),
            $text . "\nPrivate notes",
        ) as $invalid) {
            $error = Rowing_Plan::parse($invalid);
            $this->assertTrue(is_wp_error($error));
            $this->assertSame('swimlog_rowing_plan', $error->get_error_code());
        }
    }

    public function test_duration_and_swim_only_fields_are_validated() {
        foreach (array(
            array('planned_duration_ms' => 1200000, 'code' => 'swimlog_planned_workout_duration'),
            array('pool_length_m' => 25, 'code' => 'swimlog_planned_workout_pool_fields'),
            array('pool_course' => 'm', 'code' => 'swimlog_planned_workout_pool_fields'),
            array('primary_stroke' => 'fr', 'code' => 'swimlog_planned_workout_stroke'),
        ) as $case) {
            $code = $case['code'];
            unset($case['code']);
            $error = Planned_Workout::validate(array_merge($this->data(), $case));
            $this->assertTrue(is_wp_error($error));
            $this->assertSame($code, $error->get_error_code());
        }
    }

    public function test_free_form_rowing_and_existing_swim_instructions_remain_supported() {
        $data = $this->data();
        $data['workout_instructions'] = "Row comfortably.\nRest as needed.";
        $this->assertNull(Rowing_Plan::parse($data['workout_instructions']));
        $this->assertFalse(is_wp_error(Planned_Workout::validate($data)));
        $data['workout_type'] = 'pool';
        $data['pool_course'] = 'yd';
        $data['pool_length_m'] = 22.86;
        $data['primary_stroke'] = 'FR';
        $data['workout_instructions'] = "WARM-UP - 5 MINUTES\nSwim easy";
        $result = Planned_Workout::validate($data);
        $this->assertFalse(is_wp_error($result));
        $this->assertSame($data['workout_instructions'], $result['workout_instructions']);
    }
}
