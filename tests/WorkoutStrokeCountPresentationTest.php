<?php
use PHPUnit\Framework\TestCase;

final class WorkoutStrokeCountPresentationTest extends TestCase {
 public function test_workout_detail_shows_length_and_total_strokes_when_available(){
  $admin=file_get_contents(dirname(__DIR__).'/admin/class-admin-workouts.php');
  $this->assertStringContainsString("__( 'Total strokes'", $admin);
  $presentation=file_get_contents(dirname(__DIR__).'/admin/class-admin-workout-detail-presentation.php');
  $this->assertStringContainsString("esc_html_e( 'Strokes'",$presentation);
  $this->assertStringContainsString('$total_strokes=$stroke_count_values?array_sum($stroke_count_values):null',$admin);
  $this->assertStringContainsString("'stroke_count' => isset( \$row->stroke_count )",$presentation);
  $this->assertStringContainsString("null !== \$row['stroke_count']",$presentation);
 }
 public function test_total_strokes_is_hidden_when_no_length_counts_exist(){
  $admin=file_get_contents(dirname(__DIR__).'/admin/class-admin-workouts.php');
  $this->assertStringContainsString( 'if ( null !== $total_strokes )', $admin );
  $this->assertStringContainsString("return isset(\$length->stroke_count)&&null!==\$length->stroke_count?(int)\$length->stroke_count:null",$admin);
 }
}
