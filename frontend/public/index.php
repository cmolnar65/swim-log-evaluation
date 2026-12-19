<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in Router::dispatch() method scope; these are local view variables.
if (!defined('ABSPATH')) exit;

use SwimLogEvaluation\Frontend\Auth;
use SwimLogEvaluation\Frontend\Url;
defined('ABSPATH') || exit;
require_once dirname(__DIR__).'/app/Auth.php';
try {
    $config = array('app_origin' => Url::origin(), 'wordpress_origin' => Url::origin());
    Auth::headers();
    $method = \SwimLogEvaluation\Frontend\Request::method();
    $action = \SwimLogEvaluation\Frontend\Request::query()['action'] ?? '';
    if (!is_string($action)) { http_response_code(400); exit('Invalid request.'); }
    if (isset(\SwimLogEvaluation\Frontend\Request::query()['public_workout'])) require dirname(__DIR__).'/app/public-workout-route.php';
    $owner = Auth::cookieUser();
    wp_set_current_user($owner); // Only a validated WordPress browser session may manage private data.
    if ($owner && !Auth::requireCapability($owner)) { http_response_code(403); exit('Your account does not have Swim Log access.'); }
    if (!$owner && ($action !== '' || isset(\SwimLogEvaluation\Frontend\Request::query()['screen']) || array_diff(array_keys(\SwimLogEvaluation\Frontend\Request::query()), array('signed_out', 'login_error')))) {
        if (!in_array($method, array('GET', 'HEAD'), true) || $action !== '') { http_response_code(401); exit('Sign in again to continue.'); }
        wp_safe_redirect(wp_login_url(Url::path() . '?' . http_build_query(\SwimLogEvaluation\Frontend\Request::query())), 303);
        exit;
    }
    if ($action === 'integrations_write' || ((\SwimLogEvaluation\Frontend\Request::query()['screen'] ?? null) === 'integrations')) require dirname(__DIR__).'/app/integrations-route.php';
    if ($action === 'logout') {
        if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
        if (!$owner || \SwimLogEvaluation\Frontend\Request::origin() !== $config['app_origin'] || !wp_verify_nonce(is_string(\SwimLogEvaluation\Frontend\Request::form()['nonce'] ?? null) ? \SwimLogEvaluation\Frontend\Request::form()['nonce'] : '', 'swimlog_standalone_logout')) { http_response_code(403); exit('Logout request expired.'); }
        wp_logout();
        header('Location: ' . $config['app_origin'] . \SwimLogEvaluation\Frontend\Url::path().'?signed_out=1', true, 303); exit;
    }
    if(in_array($action,array('association_unlink','plan_delete'),true))require dirname(__DIR__).'/app/association-route.php';
    if(in_array($action,array('goal_save','goal_delete','goal_text_preview','goal_text_import'),true)) {
        if($method!=='POST'){http_response_code(405);header('Allow: POST');exit('POST required.');}
        if(!$owner){http_response_code(401);exit('Sign in again before changing a goal.');}
        require_once dirname(__DIR__).'/app/Goals.php';
        $input=\SwimLogEvaluation\Frontend\Request::form();
        if($action==='goal_save')$result=\SwimLogEvaluation\Frontend\Goals::submit($owner,$input,\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        elseif($action==='goal_delete')$result=\SwimLogEvaluation\Frontend\Goals::delete($owner,$input,\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        elseif($action==='goal_text_import')$result=\SwimLogEvaluation\Frontend\Goals::importText($owner,$input,\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        else $result=\SwimLogEvaluation\Frontend\Goals::previewText($owner,$input,\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        if(is_wp_error($result)){
            if($action!=='goal_text_preview'){http_response_code((int)($result->get_error_data()['status']??400));exit(esc_html($result->get_error_message()));}
            $goalError=$result->get_error_message();$goalText=(string)($input['goal_text']??'');$goalPreview=null;\SwimLogEvaluation\Frontend\Request::setScreen('goals');
        } elseif($action==='goal_text_preview') {$goalPreview=$result;$goalText=(string)($input['goal_text']??'');\SwimLogEvaluation\Frontend\Request::setScreen('goals');}
        else {header('Location: '.$config['app_origin'].$result['url'],true,303);exit;}
    }
    if($action==='duplicate_review') {
        if($method!=='POST'){http_response_code(405);header('Allow: POST');exit('POST required.');}
        if(!$owner){http_response_code(401);exit('Sign in again before reviewing duplicate workouts.');}
        require_once dirname(__DIR__).'/app/WorkoutReconciliation.php';
        $result=\SwimLogEvaluation\Frontend\WorkoutReconciliation::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        if(is_wp_error($result)){http_response_code((int)($result->get_error_data()['status']??400));exit(esc_html($result->get_error_message()));}
        $page=max(1,(int)(\SwimLogEvaluation\Frontend\Request::form()['page']??1));
        header('Location: '.$config['app_origin'].\SwimLogEvaluation\Frontend\Url::path().'?screen=duplicates&page='.$page.'&reviewed='.rawurlencode((string)($result['status']??'updated')),true,303);exit;
    }
    if(in_array($action,array('workout_write','workout_photo','workout_public_link'),true)||isset(\SwimLogEvaluation\Frontend\Request::query()['edit_workout']))require dirname(__DIR__).'/app/workout-editor-route.php';
    if (in_array($action,array('settings_write','garmin_write'),true)||in_array(\SwimLogEvaluation\Frontend\Request::query()['screen']??null,array('swimmer','locations','garmin_setup','garmin_activities','garmin_measurements','garmin_history'),true)) require dirname(__DIR__).'/app/configuration-route.php';
    if(in_array($action,array('pdf_upload','pdf_import'),true)||(\SwimLogEvaluation\Frontend\Request::query()['screen']??null)==='training_pdf')require dirname(__DIR__).'/app/training-pdf-route.php';
    if (in_array($action,array('manual_save','manual_update','workout_upload'),true)||in_array(\SwimLogEvaluation\Frontend\Request::query()['screen']??null,array('manual','import'),true)) require dirname(__DIR__).'/app/entry-route.php';
    if (in_array($action,array('structured_write','structured_download'),true)||(\SwimLogEvaluation\Frontend\Request::query()['screen']??null)==='structures') require dirname(__DIR__).'/app/structured-route.php';
    if ($action === 'event_save') {
        if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
        if (!$owner) { http_response_code(401); exit('Sign in again before saving an event.'); }
        require_once dirname(__DIR__).'/app/EventWorkflow.php';
        $out=\SwimLogEvaluation\Frontend\EventWorkflow::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        if (is_wp_error($out)) { http_response_code((int)($out->get_error_data()['status']??400)); exit(esc_html($out->get_error_message())); }
        if (isset($out['id'])) { header('Location: '.$config['app_origin'].$out['url'],true,303); exit; }
        $eventForm=$out['form'];http_response_code((int)($eventForm['error']->get_error_data()['status']??422));
    }
    if ($action === 'event_detail') {
        if (!in_array($method,array('GET','HEAD'),true)) { header('Allow: GET, HEAD'); wp_send_json(array('error'=>'Read-only endpoint.'),405); }
        if (!$owner) wp_send_json(array('error'=>'Sign in to view event details.'),401);
        if (!Auth::requireCapability($owner)||!wp_verify_nonce(\SwimLogEvaluation\Frontend\Request::nonceHeader(),'swimlog_event_detail')) wp_send_json(array('error'=>'Event access denied. Refresh the calendar.'),403);
        require_once dirname(__DIR__).'/app/EventWorkflow.php';
        $detail=\SwimLogEvaluation\Frontend\EventWorkflow::detail($owner,\SwimLogEvaluation\Frontend\Request::query()['id']??null);
        if (is_wp_error($detail)) wp_send_json(array('error'=>$detail->get_error_message()),(int)($detail->get_error_data()['status']??400));
        wp_send_json(array('html'=>\SwimLogEvaluation\Frontend\EventWorkflow::render($detail)),200);
    }
    if ($action === 'plan_match') {
        if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
        if (!$owner) { http_response_code(401); exit('Sign in again before matching a workout.'); }
        require_once dirname(__DIR__).'/app/PlanMatch.php';
        $out=\SwimLogEvaluation\Frontend\PlanMatch::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        if (is_wp_error($out)) { http_response_code((int)($out->get_error_data()['status']??400)); exit(esc_html($out->get_error_message())); }
        if (isset($out['id'])) { header('Location: '.$config['app_origin'].$out['url'],true,303); exit; }
        $planMatchForm=$out['form'];
        http_response_code((int)($planMatchForm['error']->get_error_data()['status']??422));
    }
    if ($action === 'plan_drag_context') {
        if (!in_array($method,array('GET','HEAD'),true)) { header('Allow: GET, HEAD'); wp_send_json(array('error'=>'Read-only endpoint.'),405); }
        if (!$owner) wp_send_json(array('error'=>'Sign in again before moving a plan.'),401);
        if (!Auth::requireCapability($owner)||!current_user_can('swimlog_manage_own_workouts')||!wp_verify_nonce(\SwimLogEvaluation\Frontend\Request::nonceHeader(),'swimlog_plan_drag')) wp_send_json(array('error'=>'Refresh the calendar before moving a plan.'),403);
        require_once dirname(__DIR__).'/app/PlanActions.php';
        $form=\SwimLogEvaluation\Frontend\PlanActions::open($owner,\SwimLogEvaluation\Frontend\Request::query()['id']??null,'move',\SwimLogEvaluation\Frontend\Request::query());
        if (is_wp_error($form)) wp_send_json(array('error'=>$form->get_error_message()),(int)($form->get_error_data()['status']??400));
        wp_send_json(array('plan_id'=>$form['id'],'operation'=>'move','nonce'=>wp_create_nonce('swimlog_plan_move_'.$form['id']),'revision'=>$form['revision'],'date'=>$form['context']['date'],'view'=>$form['context']['view']),200);
    }
    if ($action === 'plan_transfer') {
        if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
        if (!$owner) { http_response_code(401); exit('Sign in again before moving or copying a plan.'); }
        require_once dirname(__DIR__).'/app/PlanActions.php';
        $out=\SwimLogEvaluation\Frontend\PlanActions::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        if (is_wp_error($out)) { http_response_code((int)($out->get_error_data()['status']??400)); exit(esc_html($out->get_error_message())); }
        if (isset($out['id'])) { header('Location: '.$config['app_origin'].$out['url'],true,303); exit; }
        $planActionForm=$out['form'];
        http_response_code((int)($planActionForm['error']->get_error_data()['status']??422));
    }
    if ($action === 'plan_save') {
        if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
        if (!$owner) { http_response_code(401); exit('Sign in again before saving a planned workout.'); }
        require_once dirname(__DIR__).'/app/PlanEditor.php';
        $out=\SwimLogEvaluation\Frontend\PlanEditor::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
        if (is_wp_error($out)) { http_response_code((int)($out->get_error_data()['status']??400)); exit(esc_html($out->get_error_message())); }
        if (isset($out['id'])) { header('Location: '.$config['app_origin'].$out['url'],true,303); exit; }
        $planForm=$out['form'];
        http_response_code((int)($planForm['error']->get_error_data()['status']??422));
    }
    if ($action === 'planned_detail') {
        if (!in_array($method,array('GET','HEAD'),true)) { header('Allow: GET, HEAD'); wp_send_json(array('error'=>'Read-only endpoint.'),405); }
        if (!$owner) wp_send_json(array('error'=>'Sign in to view planned workout details.'),401);
        if (!Auth::requireCapability($owner) || !wp_verify_nonce(\SwimLogEvaluation\Frontend\Request::nonceHeader(),'swimlog_planned_detail')) wp_send_json(array('error'=>'Planned workout access denied. Refresh the calendar and try again.'),403);
        require_once dirname(__DIR__).'/app/PlannedDetails.php';
        $detail=\SwimLogEvaluation\Frontend\PlannedDetails::load($owner,\SwimLogEvaluation\Frontend\Request::query()['id']??null);
        if (is_wp_error($detail)) wp_send_json(array('error'=>$detail->get_error_message()),(int)($detail->get_error_data()['status']??400));
        wp_send_json(array('html'=>\SwimLogEvaluation\Frontend\PlannedDetails::render($detail)),200);
    }
    if ($action === 'workout_detail') {
        if (!in_array($method,array('GET','HEAD'),true)) { header('Allow: GET, HEAD'); wp_send_json(array('error'=>'Read-only endpoint.'),405); }
        if (!$owner) wp_send_json(array('error'=>'Sign in to view workout details.'),401);
        if (!Auth::requireCapability($owner) || !wp_verify_nonce(\SwimLogEvaluation\Frontend\Request::nonceHeader(),'swimlog_workout_detail')) wp_send_json(array('error'=>'Workout access denied. Refresh the calendar and try again.'),403);
        require_once dirname(__DIR__).'/app/WorkoutDetails.php';
        $detail=\SwimLogEvaluation\Frontend\WorkoutDetails::load($owner,\SwimLogEvaluation\Frontend\Request::query()['id']??null);
        if (is_wp_error($detail)) wp_send_json(array('error'=>$detail->get_error_message()),(int)($detail->get_error_data()['status']??400));
        wp_send_json(array('html'=>\SwimLogEvaluation\Frontend\WorkoutDetails::render($detail)),200);
    }
    if ($action !== 'goal_text_preview' && !isset($eventForm) && !isset($planForm) && !isset($planActionForm) && !isset($planMatchForm) && ($action !== '' || !in_array($method, array('GET', 'HEAD'), true))) { http_response_code(404); exit('Not found.'); }
    if ($owner && !Auth::requireCapability($owner)) { http_response_code(403); exit('Your account does not have Swim Log access.'); }
    $signedIn = $owner > 0 && (isset($eventForm)||isset($planForm)||isset($planActionForm)||isset($planMatchForm)||!isset(\SwimLogEvaluation\Frontend\Request::query()['login_error']));
    if ($signedIn) {
        $screen=(isset($eventForm)||isset($planForm)||isset($planActionForm)||isset($planMatchForm))?'calendar':(\SwimLogEvaluation\Frontend\Request::query()['screen']??'calendar');
        if (!is_string($screen)||!in_array($screen,array('calendar','log','events','bests','volume','trends','pool','readiness','compare','compare_bests','pace','repeats','efficiency','plan_evaluation','balance','goals','sync_health','duplicates'),true)) { http_response_code(400); exit('Unknown screen.'); }
        $intents=array('plan','workout','edit_plan','plan_action','match_plan','event','edit_event','event_result');$intentCount=0;
        foreach($intents as$key)if(isset(\SwimLogEvaluation\Frontend\Request::query()[$key]))++$intentCount;
        if($intentCount>1) { http_response_code(400); exit('Choose one calendar action.'); }
        if(!in_array($screen,array('calendar','events'),true)&&(isset(\SwimLogEvaluation\Frontend\Request::query()['event'])||isset(\SwimLogEvaluation\Frontend\Request::query()['edit_event'])||isset(\SwimLogEvaluation\Frontend\Request::query()['event_result']))) { http_response_code(400); exit('Choose the calendar to view events.'); }
        require_once dirname(__DIR__).'/app/CalendarView.php';
        if (isset($eventForm)) {
            $returnUrl=$eventForm['context']['url'];
        } elseif($screen==='sync_health') {
            require_once dirname(__DIR__).'/app/SyncHealth.php';$syncHealth=\SwimLogEvaluation\Frontend\SyncHealth::load($owner);
            if(is_wp_error($syncHealth)){http_response_code((int)($syncHealth->get_error_data()['status']??403));exit(esc_html($syncHealth->get_error_message()));}
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=sync_health';
        } elseif($screen==='duplicates') {
            require_once dirname(__DIR__).'/app/WorkoutReconciliation.php';
            $duplicateReview=\SwimLogEvaluation\Frontend\WorkoutReconciliation::load($owner,\SwimLogEvaluation\Frontend\Request::query()['page']??1);
            if(is_wp_error($duplicateReview)){http_response_code((int)($duplicateReview->get_error_data()['status']??400));$duplicateError=$duplicateReview->get_error_message();$duplicateReview=array('pairs'=>array(),'page'=>1,'pages'=>1,'total_workouts'=>0);}
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=duplicates&page='.(int)$duplicateReview['page'];
        } elseif (isset($planMatchForm)) {
            $returnUrl=$planMatchForm['context']['url'];
        } elseif (isset($planActionForm)) {
            $returnUrl=$planActionForm['context']['url'];
        } elseif (isset($planForm)) {
            $returnUrl=$planForm['context']['url'];
        } elseif($screen==='balance'){
            require_once dirname(__DIR__).'/app/TrainingBalance.php';$balance=\SwimLogEvaluation\Frontend\TrainingBalance::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($balance))http_response_code((int)($balance->get_error_data()['status']??400));$returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=balance';
        } elseif($screen==='efficiency'){
            require_once dirname(__DIR__).'/app/EfficiencyTrends.php';$efficiency=\SwimLogEvaluation\Frontend\EfficiencyTrends::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($efficiency))http_response_code((int)($efficiency->get_error_data()['status']??400));$returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=efficiency';
        } elseif($screen==='plan_evaluation'){
            require_once dirname(__DIR__).'/app/PlanEvaluation.php';$planEvaluation=\SwimLogEvaluation\Frontend\PlanEvaluation::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($planEvaluation))http_response_code((int)($planEvaluation->get_error_data()['status']??400));$returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=plan_evaluation';
        } elseif(in_array($screen,array('pace','repeats'),true)){
            require_once dirname(__DIR__).'/app/SwimSessionAnalysis.php';
            $sessionAnalysis=\SwimLogEvaluation\Frontend\SwimSessionAnalysis::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($sessionAnalysis))http_response_code((int)($sessionAnalysis->get_error_data()['status']??400));
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen='.$screen;
        } elseif($screen==='compare_bests'){
            require_once dirname(__DIR__).'/app/PersonalBestComparison.php';
            $pbComparison=\SwimLogEvaluation\Frontend\PersonalBestComparison::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($pbComparison))http_response_code((int)($pbComparison->get_error_data()['status']??400));
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=compare_bests';
        } elseif($screen==='compare') {
            require_once dirname(__DIR__).'/app/SwimComparison.php';
            $comparison=\SwimLogEvaluation\Frontend\SwimComparison::load($owner,\SwimLogEvaluation\Frontend\Request::query()['compare']??null);
            if(is_wp_error($comparison))http_response_code((int)($comparison->get_error_data()['status']??400));
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=log';
        } elseif($screen==='readiness') {
            require_once dirname(__DIR__).'/app/SwimEvaluation.php';
            $evaluation=\SwimLogEvaluation\Frontend\SwimEvaluation::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($evaluation))http_response_code((int)($evaluation->get_error_data()['status']??400));
            $returnUrl=is_wp_error($evaluation)?\SwimLogEvaluation\Frontend\Url::path().'?screen=readiness':\SwimLogEvaluation\Frontend\SwimEvaluation::url($evaluation);
        } elseif(in_array($screen,array('trends','pool'),true)) {
            require_once dirname(__DIR__).'/app/AnalyticsReports.php';
            $analyticsReport=\SwimLogEvaluation\Frontend\AnalyticsReports::load($owner,$screen,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($analyticsReport))http_response_code((int)($analyticsReport->get_error_data()['status']??400));
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen='.$screen;
        } elseif ($screen==='volume') {
            require_once dirname(__DIR__).'/app/TrainingVolume.php';
            $volume=\SwimLogEvaluation\Frontend\TrainingVolume::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($volume))http_response_code((int)($volume->get_error_data()['status']??400));
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=volume';
        } elseif ($screen==='bests') {
            require_once dirname(__DIR__).'/app/PersonalBests.php';
            $bests=\SwimLogEvaluation\Frontend\PersonalBests::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            if(is_wp_error($bests))http_response_code((int)($bests->get_error_data()['status']??400));
            $returnUrl=is_wp_error($bests)?\SwimLogEvaluation\Frontend\Url::path().'?screen=bests':\SwimLogEvaluation\Frontend\PersonalBests::url($bests);
        } elseif ($screen==='log') {
            require_once dirname(__DIR__).'/app/WorkoutLog.php';
            $log=\SwimLogEvaluation\Frontend\WorkoutLog::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            $returnUrl=is_wp_error($log)?\SwimLogEvaluation\Frontend\Url::path().'?screen=log':\SwimLogEvaluation\Frontend\WorkoutLog::url($log['filters'],$log['page']);
        } elseif ($screen==='events') {
            require_once dirname(__DIR__).'/app/EventList.php';
            $eventList=\SwimLogEvaluation\Frontend\EventList::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=events';
        } elseif ($screen==='goals') {
            require_once dirname(__DIR__).'/app/Goals.php';
            $goals=\SwimLogEvaluation\Frontend\Goals::load($owner);
            if(is_wp_error($goals)){http_response_code((int)($goals->get_error_data()['status']??400));$goalError=$goals->get_error_message();$goals=array('goals'=>array(),'default_unit'=>'m');}
            $returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=goals';
        } else {
            $calendar=\SwimLogEvaluation\Frontend\CalendarView::load($owner,\SwimLogEvaluation\Frontend\Request::query());
            $returnUrl=is_wp_error($calendar)?Url::path():\SwimLogEvaluation\Frontend\CalendarView::url($calendar['date'],$calendar['view']);
        }
        if(isset(\SwimLogEvaluation\Frontend\Request::query()['day'])) {
            if($screen!=='calendar'||$intentCount) { http_response_code(400); exit('Choose one day.'); }
            $dayCalendar=\SwimLogEvaluation\Frontend\CalendarView::load($owner,array('date'=>\SwimLogEvaluation\Frontend\Request::query()['day'],'view'=>'week'));
            if(is_wp_error($dayCalendar)) { http_response_code(400); exit(esc_html($dayCalendar->get_error_message())); }
            if(is_wp_error($calendar)) { http_response_code(400); exit(esc_html($calendar->get_error_message())); }
            $calendar['measurement_error']=$dayCalendar['measurement_error']??null;$calendar['days']=array(\SwimLogEvaluation\Frontend\Request::query()['day']=>$dayCalendar['days'][\SwimLogEvaluation\Frontend\Request::query()['day']]);$calendar['weeks']=array();
        }
        if ((isset(\SwimLogEvaluation\Frontend\Request::query()['edit_event'])||isset(\SwimLogEvaluation\Frontend\Request::query()['event_result']))&&!isset($eventForm)) {
            require_once dirname(__DIR__).'/app/EventWorkflow.php';
            $operation=isset(\SwimLogEvaluation\Frontend\Request::query()['event_result'])?'result':'edit';
            $eventForm=\SwimLogEvaluation\Frontend\EventWorkflow::open($owner,\SwimLogEvaluation\Frontend\Request::query()['event_result']??\SwimLogEvaluation\Frontend\Request::query()['edit_event'],$operation,\SwimLogEvaluation\Frontend\Request::query());
            if (is_wp_error($eventForm)) { http_response_code((int)($eventForm->get_error_data()['status']??400)); exit(esc_html($eventForm->get_error_message())); }
        }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['event'])) {
            require_once dirname(__DIR__).'/app/EventWorkflow.php';$eventDetail=\SwimLogEvaluation\Frontend\EventWorkflow::detail($owner,\SwimLogEvaluation\Frontend\Request::query()['event']);
            if (is_wp_error($eventDetail)) http_response_code((int)($eventDetail->get_error_data()['status']??400));
        }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['match_plan']) && !isset($planMatchForm)) {
            if ($screen!=='calendar'||isset(\SwimLogEvaluation\Frontend\Request::query()['plan'])||isset(\SwimLogEvaluation\Frontend\Request::query()['workout'])||isset(\SwimLogEvaluation\Frontend\Request::query()['edit_plan'])||isset(\SwimLogEvaluation\Frontend\Request::query()['plan_action'])) { http_response_code(400); exit('Choose one planned workout action.'); }
            require_once dirname(__DIR__).'/app/PlanMatch.php';
            $planMatchForm=\SwimLogEvaluation\Frontend\PlanMatch::open($owner,\SwimLogEvaluation\Frontend\Request::query()['match_plan'],\SwimLogEvaluation\Frontend\Request::query());
            if (is_wp_error($planMatchForm)) { http_response_code((int)($planMatchForm->get_error_data()['status']??400)); exit(esc_html($planMatchForm->get_error_message())); }
        }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['plan_action']) && !isset($planActionForm)) {
            if ($screen!=='calendar'||isset(\SwimLogEvaluation\Frontend\Request::query()['plan'])||isset(\SwimLogEvaluation\Frontend\Request::query()['workout'])||isset(\SwimLogEvaluation\Frontend\Request::query()['edit_plan'])) { http_response_code(400); exit('Choose one planned workout action.'); }
            require_once dirname(__DIR__).'/app/PlanActions.php';
            $planActionForm=\SwimLogEvaluation\Frontend\PlanActions::open($owner,\SwimLogEvaluation\Frontend\Request::query()['source_plan']??null,\SwimLogEvaluation\Frontend\Request::query()['plan_action'],\SwimLogEvaluation\Frontend\Request::query());
            if (is_wp_error($planActionForm)) { http_response_code((int)($planActionForm->get_error_data()['status']??400)); exit(esc_html($planActionForm->get_error_message())); }
        }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['edit_plan']) && !isset($planForm)) {
            if ($screen!=='calendar'||isset(\SwimLogEvaluation\Frontend\Request::query()['plan'])||isset(\SwimLogEvaluation\Frontend\Request::query()['workout'])) { http_response_code(400); exit('Choose one planned workout.'); }
            require_once dirname(__DIR__).'/app/PlanEditor.php';
            $planForm=\SwimLogEvaluation\Frontend\PlanEditor::open($owner,\SwimLogEvaluation\Frontend\Request::query()['edit_plan'],\SwimLogEvaluation\Frontend\Request::query());
            if (is_wp_error($planForm)) { http_response_code((int)($planForm->get_error_data()['status']??400)); exit(esc_html($planForm->get_error_message())); }
        }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['plan'],\SwimLogEvaluation\Frontend\Request::query()['workout'])) { http_response_code(400); exit('Choose one workout.'); }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['plan'])) {
            require_once dirname(__DIR__).'/app/PlannedDetails.php';
            $plannedDetail=\SwimLogEvaluation\Frontend\PlannedDetails::load($owner,\SwimLogEvaluation\Frontend\Request::query()['plan']);
            if (is_wp_error($plannedDetail)) http_response_code((int)($plannedDetail->get_error_data()['status']??400));
        }
        if (isset(\SwimLogEvaluation\Frontend\Request::query()['workout'])) {
            require_once dirname(__DIR__).'/app/WorkoutDetails.php';
            $workoutDetail=\SwimLogEvaluation\Frontend\WorkoutDetails::load($owner,\SwimLogEvaluation\Frontend\Request::query()['workout']);
            if (is_wp_error($workoutDetail)) http_response_code((int)($workoutDetail->get_error_data()['status']??400));
        }
    }
    require dirname(__DIR__) . '/app/home.php';
} catch (Throwable $error) {
    http_response_code(503);
    header('Cache-Control: no-store');
    // Never log exception text containing cookie, grant or credentials.
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log only the exception type and source location, never request data.
    error_log('Swim Log frontend: '.get_class($error).' at '.basename($error->getFile()).':'.$error->getLine().'.');
    echo 'Swim Log is unavailable or the login request expired. Return to the home page and try again.';
}
