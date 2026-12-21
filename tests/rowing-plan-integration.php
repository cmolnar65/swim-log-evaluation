<?php
// Synthetic WordPress integration for indoor rowing in both planning interfaces.
use SwimLogEvaluation\Planned_Workout as Plan;
use SwimLogEvaluation\Planned_Structure_Link as Link;
use SwimLogEvaluation\Manual_Land_Activity as Manual;
use SwimLogEvaluation\Workout;
use SwimLogEvaluation\Calendar;
use SwimLogEvaluation\Admin_Planned_Workouts as Admin;
use SwimLogEvaluation\Frontend\PlanEditor;
use SwimLogEvaluation\Frontend\PlannedDetails;
use SwimLogEvaluation\Frontend\PlanMatch;
use SwimLogEvaluation\Frontend\PlanEvaluation;
use SwimLogEvaluation\Frontend\Url;

foreach ( array('planned-workout','structured-workout-store','planned-structure-link','workout','manual-land-activity','calendar') as $file ) {
    require_once SWIMLOG_EVALUATION_DIR . 'includes/class-' . $file . '.php';
}
require_once SWIMLOG_EVALUATION_DIR . 'admin/class-admin-planned-workouts.php';
require_once SWIMLOG_EVALUATION_DIR . 'includes/class-frontend.php';
foreach ( array('Auth','PlanEditor','PlannedDetails','PlanMatch','PlanEvaluation') as $file ) {
    require_once SWIMLOG_EVALUATION_DIR . 'frontend/app/' . $file . '.php';
}
require_once ABSPATH . 'wp-admin/includes/template.php';
$old_user = get_current_user_id();
$old_cookie = $_COOKIE[LOGGED_IN_COOKIE] ?? null;
$old_get = $_GET;
$users = $plans = $workouts = array();
$checks = 0;
$verify = static function($ok,$message) use (&$checks) {
    ++$checks;
    if (!$ok) throw new RuntimeException($message);
};
$session = static function($id) {
    $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($id,time()+3600,'logged_in');
    wp_set_current_user($id);
};
$instructions = <<<'ROWING'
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
$notes = <<<'NOTES'
Beginner endurance and technique workout.
Low to moderate resistance.

Drive: Legs > Body > Arms
Recovery: Arms > Body > Legs
Maintain a 1:2 drive-to-recovery ratio.

SPM = Strokes per minute.
RPE = Perceived exertion on a 1-10 scale.

Record actual distance from rowing machine.
NOTES;
try {
    foreach (array('owner','other') as $label) {
        $id = wp_create_user('swimlog_row_'.$label.'_'.wp_generate_password(8,false),wp_generate_password(32));
        $verify(!is_wp_error($id),'Create synthetic swimmer');
        $users[$label] = (int)$id;
        $user = new WP_User($id);
        $user->add_cap('swimlog_view_own_results');
        $user->add_cap('swimlog_manage_own_workouts');
    }
    $owner = $users['owner']; $other = $users['other']; $session($owner);
    $today = wp_date('Y-m-d',null,wp_timezone());
    $_GET = array('page'=>'swimlog-planned-workouts','new'=>'1');
    ob_start(); Admin::page(); $html = ob_get_clean();
    $verify(false !== strpos($html,'value="indoor_rowing"') && false !== strpos($html,'name="notes"') && false !== strpos($html,'name="workout_instructions"'),'Admin exposes rowing and private notes');
    $admin_input = array('title'=>'Admin rowing','planned_date'=>$today,'workout_type'=>'indoor_rowing',
        'planned_distance'=>'','planned_distance_unit'=>'m','planned_duration'=>'','pool_length_native'=>'',
        'pool_course'=>'','primary_stroke'=>'','workout_instructions'=>$instructions,'notes'=>$notes);
    $normalized = Admin::normalize_form($admin_input);
    $verify(!is_wp_error($normalized),'Normalize admin rowing entry');
    $admin_id = Plan::save($owner,$normalized);
    $verify(!is_wp_error($admin_id),'Save admin rowing entry'); $plans[] = $admin_id;
    $admin_plan = Plan::get_for_user($admin_id,$owner);
    $verify((int)$admin_plan->planned_duration_ms === 1800000 && $admin_plan->notes === $notes,'Admin stores duration and private notes');
    $_GET = array('page'=>'swimlog-planned-workouts','edit'=>(string)$admin_id);
    ob_start(); Admin::page(); $html = ob_get_clean();
    $verify(1 === preg_match('/value="indoor_rowing"\s+selected(?:=|\s|>)/',$html) && false !== strpos($html,'Beginner endurance and technique workout.'),'Admin edit restores rowing and notes');
    $origin = Url::origin();
    $form = PlanEditor::open($owner,'new',array('date'=>$today));
    $verify(!is_wp_error($form),'Open Swim Log plan form');
    ob_start(); require SWIMLOG_EVALUATION_DIR.'frontend/app/plan-form.php'; $html = ob_get_clean();
    $verify(false !== strpos($html,'value="indoor_rowing"') && false !== strpos($html,'name="rowing_notes"'),'Swim Log exposes rowing and private notes');
    $input = $form['values'];
    $input['title']='Swim Log rowing'; $input['planned_date']=$today;
    $input['workout_type']='indoor_rowing'; $input['workout_instructions']=$instructions; $input['rowing_notes']=$notes;
    $input['plan_id']='new'; $input['nonce']=wp_create_nonce('swimlog_plan_save_new');
    $input['revision']=$form['revision']; $input['date']=$today; $input['view']='month';
    $bad = $input; $bad['user_id']=(string)$other;
    $verify(isset(PlanEditor::submit($owner,$bad,$origin,$origin)['form']),'Reject submitted ownership');
    $verify(is_wp_error(PlanEditor::submit($owner,$input,'https://invalid.example',$origin)),'Reject foreign origin');
    $result = PlanEditor::submit($owner,$input,$origin,$origin);
    $verify(isset($result['id']) && !isset($result['form']),'Save Swim Log rowing entry');
    $plan_id=(int)$result['id']; $plans[]=$plan_id;
    $plan=Plan::get_for_user($plan_id,$owner);
    $verify($plan->notes === $notes && (int)$plan->planned_duration_ms === 1800000,'Swim Log stores private notes and calculated duration');
    $detail=PlannedDetails::load($owner,$plan_id);
    $verify(!is_wp_error($detail) && $detail['rowing_notes'] === $notes && $detail['editable'],'Owner can review private rowing notes');
    $edit=PlanEditor::open($owner,$plan_id,array('date'=>$today));
    $verify(!is_wp_error($edit) && $edit['values']['rowing_notes'] === $notes,'Swim Log restores private notes for editing');
    $edit_input=$edit['values'];
    $edit_input['plan_id']=(string)$plan_id; $edit_input['nonce']=wp_create_nonce('swimlog_plan_save_'.$plan_id);
    $edit_input['revision']=$edit['revision']; $edit_input['date']=$today; $edit_input['view']='month';
    $edit_input['rowing_notes']=$notes."\nPrivate edit.";
    $edited=PlanEditor::submit($owner,$edit_input,$origin,$origin);
    $verify(isset($edited['id']) && Plan::get_for_user($plan_id,$owner)->notes === $edit_input['rowing_notes'],'Swim Log saves private note edits');
    $calendar=Calendar::for_user($owner,$today,$today,true);
    $verify(!is_wp_error($calendar) && false === strpos(wp_json_encode($calendar),'Maintain a 1:2'),'Calendar does not expose private notes');
    $link=Link::attach($plan_id,123,$owner);
    $verify(is_wp_error($link) && 'swimlog_link_type' === $link->get_error_code(),'Swimming structures cannot attach to rowing');
    $session($other);
    $verify(is_wp_error(Plan::completion_candidates($plan_id,$owner)),'Another swimmer cannot query rowing candidates');
    $verify(!Plan::get_for_user($plan_id,$other) && is_wp_error(PlanEditor::open($other,$plan_id)) && is_wp_error(PlannedDetails::load($other,$plan_id)),'Other swimmer cannot read the plan or notes');
    $session($owner);
    $workout=Manual::save($owner,array('activity'=>'indoor_rowing','start'=>$today.'T12:00','distance'=>'5','distance_unit'=>'km','duration_minutes'=>'30'));
    $verify(!is_wp_error($workout),'Create recorded rowing workout'); $workouts[]=$workout;
    $candidates=Plan::completion_candidates($plan_id,$owner);
    $verify(!is_wp_error($candidates) && in_array((int)$workout,array_column($candidates,'id'),true),'Rowing is a matching candidate');
    $match=PlanMatch::open($owner,$plan_id,array('date'=>$today));
    $verify(!is_wp_error($match) && in_array((int)$workout,array_column($match['candidates'],'id'),true),'Swim Log offers the owned rowing workout');
    $match_input=array('plan_id'=>(string)$plan_id,'nonce'=>wp_create_nonce('swimlog_plan_match_'.$plan_id),
        'revision'=>$match['revision'],'recorded_choice'=>$match['candidates'][array_search((int)$workout,array_column($match['candidates'],'id'),true)]['choice'],
        'date'=>$today,'view'=>'month','recorded_date'=>$today,'match_page'=>'1');
    $matched=PlanMatch::submit($owner,$match_input,$origin,$origin);
    $verify(isset($matched['id']) && !isset($matched['form']),'Match through Swim Log');
    $evaluation=PlanEvaluation::load($owner,array('evaluation_plan'=>(string)$plan_id));
    $verify(!is_wp_error($evaluation) && $evaluation['actual']['id']===(int)$workout && $evaluation['actual']['distance']===5000.0,'Evaluate rowing distance and elapsed time');
    $verify(is_wp_error(Plan::save($owner,array_merge($normalized,array('workout_type'=>'pool','workout_instructions'=>'Swim')), $plan_id)),'Prevent changing the type of a matched plan');
    echo "Indoor rowing planning integration: $checks checks passed.\n";
} finally {
    foreach ($users as $user_id) {
        $session($user_id);
        foreach ($plans as $id) if (Plan::get_for_user($id,$user_id)) Plan::delete($id,$user_id);
        foreach ($workouts as $id) if (Workout::get_for_user($id,$user_id)) Workout::delete($id,$user_id);
    }
    if (null === $old_cookie) unset($_COOKIE[LOGGED_IN_COOKIE]); else $_COOKIE[LOGGED_IN_COOKIE]=$old_cookie;
    wp_set_current_user($old_user);
    require_once ABSPATH.'wp-admin/includes/user.php';
    foreach ($users as $id) wp_delete_user($id);
    $_GET=$old_get;
}
