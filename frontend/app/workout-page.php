<?php
if (!defined('ABSPATH')) exit;
 use SwimLogEvaluation\Frontend\WorkoutDetails as WD; use SwimLogEvaluation\Frontend\CalendarView as CV; ?>
<section class="calendar-panel workout-page"><div class="workout-page-heading"><h2>Workout details</h2><a class="control" href="<?php echo esc_url($returnUrl); ?>">Back to <?php echo $screen==='readiness'?'Swim Evaluation':($screen==='bests'?'Personal Bests':($screen==='log'?'workout log':'calendar')); ?></a></div>
<?php if(is_wp_error($workoutDetail)): ?><p role="alert"><?php echo esc_html($workoutDetail->get_error_message()); ?></p><?php else: 
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Reviewed HTML renderer escapes all dynamic values.
echo WD::render($workoutDetail); endif; ?>
</section>
