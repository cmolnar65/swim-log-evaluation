<?php
// Run in an isolated WordPress staging site with wp eval. All records are synthetic.
use SwimLogEvaluation\Database;
use SwimLogEvaluation\Swim_Goals;
use SwimLogEvaluation\Frontend\Auth;
use SwimLogEvaluation\Frontend\Goals;
use SwimLogEvaluation\Frontend\Router;
use SwimLogEvaluation\Frontend\Settings;
use SwimLogEvaluation\Frontend\Url;

require_once SWIMLOG_EVALUATION_DIR . 'frontend/app/Auth.php';
require_once SWIMLOG_EVALUATION_DIR . 'frontend/app/Goals.php';
require_once SWIMLOG_EVALUATION_DIR . 'frontend/app/Settings.php';
$old_user = get_current_user_id();
$old_cookie = $_COOKIE[LOGGED_IN_COOKIE] ?? null;
$users = array();
$goal_id = 0;
$checks = 0;
$verify = static function($ok, $message) use (&$checks) {
    ++$checks;
    if (!$ok) throw new RuntimeException($message);
};
$session = static function($id) {
    $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($id, time()+3600, 'logged_in');
    wp_set_current_user($id);
};
try {
    foreach (array('owner','other') as $name) {
        $id = wp_create_user('swimlog_front_' . $name . '_' . wp_generate_password(8, false), wp_generate_password(32));
        $verify(!is_wp_error($id), 'Create synthetic frontend user.');
        $users[$name] = $id;
        $user = new WP_User($id);
        foreach (array('swimlog_view_own_results','swimlog_manage_own_workouts','swimlog_upload_workouts',
            'swimlog_manage_own_events','swimlog_manage_own_locations') as $cap) $user->add_cap($cap);
    }
    $owner = $users['owner']; $other = $users['other'];
    $session($owner);
    $verify(Auth::cookieUser() === $owner && Auth::requireCapability($owner), 'Valid browser session is accepted.');
    $verify(!Auth::requireCapability($other), 'A browser session cannot select another owner.');
    $verify(Router::resolve(Url::path().'goals/', Url::path()) === 'goals', 'Site-relative route resolves.');
    $origin = Url::origin();
    $input = array('nonce'=>wp_create_nonce('standalone_goal_save'), 'goal_type'=>'period_count',
        'title'=>'Synthetic frontend goal', 'course_unit'=>'m', 'target_count'=>'5',
        'start_date'=>'2090-01-01', 'end_date'=>'2090-01-31');
    $verify(is_wp_error(Goals::submit($owner,$input,'https://invalid.example',$origin)), 'Reject a foreign origin.');
    $bad = $input; $bad['user_id'] = (string)$other;
    $verify(is_wp_error(Goals::submit($owner,$bad,$origin,$origin)), 'Reject submitted ownership.');
    $result = Goals::submit($owner,$input,$origin,$origin);
    $verify(!is_wp_error($result), 'Save a private goal through the frontend.');
    $goals = Goals::load($owner);
    $verify(!is_wp_error($goals) && count($goals['goals']) === 1, 'Owner sees the saved goal.');
    $goal_id = (int)$goals['goals'][0]['id'];
    $session($other);
    $verify(Goals::load($other)['goals'] === array(), 'Another swimmer cannot see the goal.');
    $delete = array('goal_id'=>(string)$goal_id, 'nonce'=>wp_create_nonce('standalone_goal_delete'));
    $verify(is_wp_error(Goals::delete($other,$delete,$origin,$origin)), 'Another swimmer cannot delete the goal.');
    $session($owner);
    $verify(false !== Database::write('insert',Database::table('goal_achievements'),array(
        'goal_id'=>$goal_id,'user_id'=>$owner,'period_key'=>'goal','period_start'=>'2090-01-01',
        'period_end'=>'2090-01-31','achievement_date'=>'2090-01-02','created_at_utc'=>gmdate('Y-m-d H:i:s')
    )), 'Seed immutable milestone.');
    $delete['nonce'] = wp_create_nonce('standalone_goal_delete');
    $blocked = Goals::delete($owner,$delete,$origin,$origin);
    $verify(is_wp_error($blocked) && $blocked->get_error_data()['status'] === 409, 'Preserve goal achievement history.');
    $verify((bool)Swim_Goals::get_for_user($goal_id,$owner), 'Protected goal remains.');
    $zones = array('80','100','120','140','160');
    $settings = Settings::preferences($owner);
    $form = array('operation'=>'swimmer_save','nonce'=>wp_create_nonce('standalone_settings_swimmer_save_new'),
        'revision'=>Settings::revision($owner,'swimmer'),'heart_rate_zone_starts'=>$zones);
    foreach ($settings as $key=>$value) {
        if (in_array($key,array('public_results','public_ows_routes','public_routes','rest_api_access'),true)) {
            if ($value === '1') $form[$key] = '1';
        } else $form[$key] = (string)$value;
    }
    $units = Settings::unitPreferences($owner);
    foreach ($units as $key=>$value) {
        if ($key === 'show_secondary') { if ($value) $form[$key] = '1'; }
        else $form[$key] = (string)$value;
    }
    $bad = $form; $bad['heart_rate_zone_starts'] = array('80','100','90','140','160');
    $verify(is_wp_error(Settings::submit($owner,$bad,$origin,$origin)), 'Reject invalid heart-rate zones.');
    $saved = Settings::submit($owner,$form,$origin,$origin);
    $verify(!is_wp_error($saved) && Settings::heartRateStarts($owner) === array_map('intval',$zones), 'Save owner heart-rate zones.');
    $verify(Settings::heartRateStarts($other) === array(), 'Heart-rate zones remain private to their owner.');
    echo "Swim Log frontend integration: $checks checks passed.\n";
} finally {
    if ($goal_id && isset($users['owner'])) Swim_Goals::delete_for_user($goal_id,$users['owner']);
    if ($old_cookie === null) unset($_COOKIE[LOGGED_IN_COOKIE]); else $_COOKIE[LOGGED_IN_COOKIE] = $old_cookie;
    wp_set_current_user($old_user);
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($users as $id) wp_delete_user($id);
}
