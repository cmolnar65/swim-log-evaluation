<?php
// Disposable synthetic FIT/HTTP data only; production imports and owner privacy.
use SwimLogEvaluation\Database;
use SwimLogEvaluation\Importer;
use SwimLogEvaluation\Manual_Land_Activity;
use SwimLogEvaluation\Land_Activity;
use SwimLogEvaluation\Garmin_Personal_API as API;
use SwimLogEvaluation\Garmin_History;
use SwimLogEvaluation\Garmin_History_Jobs as Jobs;
use SwimLogEvaluation\Workout;
use SwimLogEvaluation\Admin_Workouts;
use SwimLogEvaluation\Admin_Land_Activities;
use SwimLogEvaluation\Tests\Land_Fixture;
foreach(array('land-activity','manual-land-activity','importer','fit-importer','csv-importer','location','workout','garmin-personal-api','garmin-history','garmin-history-jobs') as $file)require_once SWIMLOG_EVALUATION_DIR.'includes/class-'.$file.'.php';
require_once SWIMLOG_EVALUATION_DIR.'admin/class-admin-workouts.php';
require_once SWIMLOG_EVALUATION_DIR.'admin/class-admin-land-activities.php';
if(!class_exists(Land_Fixture::class))WP_CLI::error('Synthetic FIT fixture class was not loaded.');
global $wpdb;
$storage=get_option('swimlog_private_storage_dir');$docroot=$_SERVER['DOCUMENT_ROOT']??null;$directory=sys_get_temp_dir().'/swimlog-land-'.wp_generate_uuid4();
$original=get_current_user_id();$users=array();$paths=array();$checks=0;$http=null;$die=null;
$verify=static function($ok,$message)use(&$checks){++$checks;if(!$ok)throw new RuntimeException($message);};
$enable=static function(){return true;};$disable=static function(){return false;};
try{
 $_SERVER['DOCUMENT_ROOT']=ABSPATH;update_option('swimlog_private_storage_dir',$directory);
 foreach(array('owner','other') as $label){$id=wp_create_user('swimlog_land_'.$label.'_'.wp_generate_password(8,false),wp_generate_password(32));$verify(!is_wp_error($id),'Create owner');$users[$label]=(int)$id;$u=new WP_User($id);foreach(array('swimlog_manage_own_workouts','swimlog_upload_workouts','swimlog_view_own_results') as $cap)$u->add_cap($cap);}
 $owner=$users['owner'];wp_set_current_user($owner);
 $path=Land_Fixture::path();$paths[]=$path;
 add_filter('swimlog_land_activity_imports_enabled',$disable);
 $closed=Importer::import_trusted_fit($owner,$path,'run.fit');
 $verify(is_wp_error($closed)&&'swimlog_land_pending'===$closed->get_error_code(),'Production gate refuses land imports before any source persistence');
 remove_filter('swimlog_land_activity_imports_enabled',$disable);
 $run=Importer::import_trusted_fit($owner,$path,'run.fit');
 $verify(!is_wp_error($run)&&!empty($run['workout_id']),'Import outdoor run without OWS location');
 $w=Workout::get_for_user($run['workout_id'],$owner);
 $verify('running'===$w->workout_type&&'outdoor'===$w->activity_environment,'Persist sport and environment');
 $rowing_path=Land_Fixture::path(15,14,false);$paths[]=$rowing_path;
 $rowing_fit=Importer::import_trusted_fit($owner,$rowing_path,'indoor-rowing.fit');
 $verify(!is_wp_error($rowing_fit)&&!empty($rowing_fit['workout_id']),'Import indoor rowing FIT using the Garmin rowing sport and indoor-rowing subtype');
 $rowing_fit_row=Workout::get_for_user($rowing_fit['workout_id'],$owner);
 $verify('indoor_rowing'===$rowing_fit_row->workout_type&&'indoor'===$rowing_fit_row->activity_environment&&5000.0===(float)$rowing_fit_row->total_distance_m,'Persist imported rowing summary and indoor environment');
 $verify(null===$w->avg_swolf&&null===$w->equivalent_steps&&null===$w->pool_length_m,'No swim-only derivations');
 $hike=Manual_Land_Activity::save($owner,array('activity'=>'hiking','start'=>wp_date('Y-m-d\\TH:i'),'distance'=>'2','distance_unit'=>'km','duration_minutes'=>'30'));
 $verify(!is_wp_error($hike),'Manual hiking activity saves');
 $hike_row=Workout::get_for_user($hike,$owner);
 $verify('hiking'===$hike_row->workout_type&&'outdoor'===$hike_row->activity_environment&&2000.0===(float)$hike_row->total_distance_m&&'manual'===$hike_row->source_type,'Manual hiking activity persists normalized values');
 $rowing=Manual_Land_Activity::save($owner,array('activity'=>'indoor_rowing','start'=>wp_date('Y-m-d\\TH:i'),'distance'=>'5000','distance_unit'=>'m','duration_minutes'=>'20'));
 $verify(!is_wp_error($rowing),'Manual indoor rowing activity saves');
 $rowing_row=Workout::get_for_user($rowing,$owner);
 $verify('indoor_rowing'===$rowing_row->workout_type&&'indoor'===$rowing_row->activity_environment,'Manual indoor rowing activity persists');

 $verify(3===count(Workout::trackpoints($w->id,$owner))&&array()===Workout::lengths($w->id,$owner),'Keep GPS without swim lengths');
 $verify(array()===Workout::performances($w->id,$owner),'No swim evaluations');
 $duplicate=Importer::import_trusted_fit($owner,$path,'run.fit');
 $verify(is_wp_error($duplicate)&&'swimlog_duplicate'===$duplicate->get_error_code(),'Exact file skipped');
 $walk_path=Land_Fixture::path(11,27,false);$paths[]=$walk_path;
 $walk=Importer::import_trusted_fit($owner,$walk_path,'walk.fit');
 $verify(!is_wp_error($walk)&&$walk['workout_id']!==$run['workout_id'],'Same-time walk does not merge with run');
 $walk_w=Workout::get_for_user($walk['workout_id'],$owner);
 $verify('indoor'===$walk_w->activity_environment&&null===Workout::trackpoints($walk_w->id,$owner)[0]->latitude,'Indoor no-GPS summary persisted');
 $variant=Land_Fixture::path(1,2,true,1);$paths[]=$variant;
 $pending=Importer::import_trusted_fit($owner,$variant,'run-other-source.fit');
 $verify(!is_wp_error($pending)&&!empty($pending['pending']),'Same-sport probable summary match needs review');
 $resolved=Importer::resolve_pending($pending['import_id'],$owner,'attach');
 $verify(!is_wp_error($resolved)&&$resolved['workout_id']===$run['workout_id']&&0===$resolved['performances'],'Reviewed attachment preserves identity without evaluating');
 $rebuilt=Importer::rebuild_workout($run['workout_id'],$owner);
 $verify(!is_wp_error($rebuilt)&&0===$rebuilt['performances'],'Source rebuild remains evaluation-free');
 $verify(!is_wp_error(API::save_key($owner,'synthetic-land-key')),'Store synthetic credential');
 $archives=array();foreach(array(771=>file_get_contents($path),772=>file_get_contents($walk_path)) as $id=>$bytes){$zpath=tempnam(sys_get_temp_dir(),'swimlog-land-zip-');$paths[]=$zpath;$zip=new ZipArchive();$zip->open($zpath,ZipArchive::CREATE|ZipArchive::OVERWRITE);$zip->addFromString('activity.fit',$bytes);$zip->close();$archives[$id]=file_get_contents($zpath);}
 $http=static function($pre,$args,$url)use($archives){
  if(false!==strpos($url,'download-service/')){$id=(int)basename(parse_url($url,PHP_URL_PATH));return array('response'=>array('code'=>200),'headers'=>array(),'body'=>$archives[$id]??'');}
  if(false!==strpos($url,'personal-api-key/token'))return array('response'=>array('code'=>200),'headers'=>array(),'body'=>'synthetic.land.token');
  if(false!==strpos($url,'search/activities'))return array('response'=>array('code'=>200),'headers'=>array(),'body'=>wp_json_encode(array(array('activityId'=>771,'activityType'=>array('typeKey'=>'running'),'startTimeLocal'=>'2018-01-01T06:00:00'),array('activityId'=>772,'activityType'=>array('typeKey'=>'walking'),'startTimeLocal'=>'2018-01-01T07:00:00'),array('activityId'=>773,'activityType'=>array('typeKey'=>'cycling'),'startTimeLocal'=>'2018-01-01T08:00:00'))));
  return new WP_Error('unexpected_synthetic_http','Unexpected HTTP');
 };
 add_filter('pre_http_request',$http,10,3);
 $list=API::recent_activities($owner,100,'2018-01-01','2018-01-01',array('running','walking','cycling'));
 $verify(is_array($list)&&2===count($list),'Manual discovery accepts exact run/walk type keys and excludes cycling');
 $page=Garmin_History::activity_step($owner,Garmin_History::cursor('2018-01-01','2018-01-01'),array('running','walking'));
 $verify(!is_wp_error($page)&&2===count($page['activities'])&&3===$page['cursor']['offset'],'Historical discovery advances raw count before sport filtering');
 update_user_meta($owner,'swimlog_garmin_land_sync_types',array('running','walking'));
 $sync=API::scheduled_sync($owner);
 $verify(!is_wp_error($sync)&&2===$sync['already']&&0===$sync['failed'],'Opted-in scheduled Garmin import associates existing upload hashes without duplicates');
 $history_import=Garmin_History::import_activity($owner,771,'running');
 $verify(!is_wp_error($history_import)&&'already_associated'===$history_import['status'],'Historical activity import reuses provider duplicate handling');
 $job=Jobs::start('2018-01-01','2018-01-01',array('running','walking'));
 $verify(!is_wp_error($job)&&array('running','walking')===$job['types']&&array()===$job['measurements'],'Persist immutable historical sport selection');
 Jobs::control($job['id'],'cancel');
 $points=Workout::trackpoints($w->id,$owner);
 $svg=Admin_Workouts::activity_route_svg($points);
 $verify(false!==strpos($svg,'Recorded activity GPS route map')&&1===substr_count($svg,'<polyline'),'Share accessible map style');
 $gap=clone $points[1];$gap->latitude=null;$gap->longitude=null;
 $verify(''===Admin_Workouts::activity_route_svg(array($points[0],$gap,$points[2])),'Do not draw a route across invalid GPS gap');
 ob_start();Admin_Land_Activities::render($w,$owner);$html=ob_get_clean();
 $verify(false!==strpos($html,'GPS Route')&&false===strpos($html,'SWOLF')&&false===strpos($html,'Create Post'),'Land detail has map and summary without swim tools or publishing');
 echo 'SWIMLOG_LAND_DETAIL_HTML_BASE64='.base64_encode($html)."\n";
 ob_start();Admin_Land_Activities::render($walk_w,$owner);$indoor=ob_get_clean();
 $verify(false!==strpos($indoor,'No usable GPS route'),'Indoor detail does not invent map');

 // Mixed-activity totals and publication boundaries use the real production services.
 foreach(array('calendar','training-trends','shortcodes','rest-api','planned-workout') as $file)require_once SWIMLOG_EVALUATION_DIR.'includes/class-'.$file.'.php';
 require_once SWIMLOG_EVALUATION_DIR.'admin/class-admin-dashboard.php';
 $pool=array('user_id'=>$owner,'workout_start'=>$w->workout_start,'workout_type'=>'pool','total_distance_m'=>1000,'original_distance'=>1000,'original_distance_unit'=>'m','elapsed_time_ms'=>1800000,'pool_length_m'=>25,'pool_length_unit'=>'m','created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql'));
 $verify(false!==Database::write('insert',Database::table('workouts'),$pool),'Seed mixed-activity swim');$pool_id=(int)$wpdb->insert_id;$pool_w=Workout::get_for_user($pool_id,$owner);
 $all=Workout::query_for_user($owner,array(),1,100);$swim=Workout::query_for_user($owner,array('swim_only'=>true),1,100);
 $verify(6===$all['total']&&1===$swim['total'],'Private workout log includes imported and manually entered land activities; swim query excludes them');
 $verify(1===Workout::query_for_user($owner,array('workout_type'=>'running'))['total']&&1===count(Workout::recent_for_user($owner,20)),'Sport filter and swim-only latest widget');
 $date=substr($w->workout_start,0,10);$year=(int)substr($date,0,4);$month=(int)substr($date,5,2);
 $verify(1===count(Workout::for_month($owner,$year,$month))&&4===count(Workout::for_month($owner,$year,$month,'all')),'Monthly swimming totals remain separate from mixed private log');
 $summary=\SwimLogEvaluation\Training_Trends::summarize_workouts(array($w,$walk_w,$pool_w));
 $verify(1000.0===$summary['distance_m']&&1===$summary['workout_count'],'Trend aggregation counts only swimming distance and sessions');
 $dashboard=\SwimLogEvaluation\Admin_Dashboard::summary($owner,'all');
 $verify(1000.0===(float)$dashboard['totals']->meters&&1===(int)$dashboard['totals']->sessions,'Dashboard swimming total excludes land distance and sessions');
 $calendar=\SwimLogEvaluation\Calendar::for_user($owner,$date,$date,true);$week=null;foreach($calendar['weeks'] as $candidate)if($candidate['workout_count'])$week=$candidate;
 $today=wp_date('Y-m-d');$manual_calendar=\SwimLogEvaluation\Calendar::for_user($owner,$today,$today,true);$manual_week=$manual_calendar['weeks'][0];
 $verify(2000.0===$manual_week['hiking_distance_m']&&1===$manual_week['hiking_count']&&5000.0===$manual_week['indoor_rowing_distance_m']&&1===$manual_week['indoor_rowing_count'],'Weekly calendar totals retain manual hiking and indoor rowing separately');
 $verify(4===count($calendar['workouts'])&&1000.0===$week['distance_m']&&5000.0===$week['running_distance_m']&&5000.0===$week['walking_distance_m'],'Calendar keeps swimming, running and walking distance totals separate');
 $verify(1===count(\SwimLogEvaluation\Calendar::for_user($owner,$date,$date)['workouts']),'Calendar defaults exclude private land activities');
 $log=\SwimLogEvaluation\Shortcodes::render_log(array('user'=>$owner,'year'=>$year,'month'=>$month));
 $verify(false!==strpos($log,'unavailable')&&false===strpos($log,'Running')&&false===strpos($log,'Walking'),'Public embed never previews private owner land history; private calendar/log still include all sports');
 $annual=\SwimLogEvaluation\Shortcodes::render_log(array('user'=>$owner,'year'=>$year));
 $verify(false!==strpos($annual,'unavailable')&&false===strpos($annual,'Running')&&false===strpos($annual,'Walking'),'Annual public embed cannot bypass privacy for owner');
 $verify(false!==strpos(\SwimLogEvaluation\Shortcodes::render_workout(array('id'=>$w->id)),'unavailable'),'Public workout shortcode cannot publish a land route');

 require_once SWIMLOG_EVALUATION_DIR.'includes/class-recorded-workout-structure.php';
 $verify(is_wp_error(\SwimLogEvaluation\Recorded_Workout_Structure::preview($w->id,$owner)),'Running cannot become a swimming prescription');
 $verify(0===\SwimLogEvaluation\Evaluator::evaluate_workout($w->id,$owner)&&array()===Workout::performances($w->id,$owner),'Running never generates swim personal-best evidence');
 $plan_id=\SwimLogEvaluation\Planned_Workout::save($owner,array('title'=>'Synthetic swim plan','planned_date'=>(new DateTimeImmutable('tomorrow',wp_timezone()))->format('Y-m-d'),'workout_type'=>'pool','planned_distance_m'=>1000,'pool_course'=>'m','pool_length_m'=>25,'primary_stroke'=>'FR'));
 $verify(!is_wp_error($plan_id)&&is_wp_error(\SwimLogEvaluation\Planned_Workout::associate_completed_workout($plan_id,$owner,$w->id)),'Swim plan rejects recorded land completion');
 Database::write('delete',Database::table('planned_workouts'),array('user_id'=>$owner));
 $request=new WP_REST_Request('GET');$request->set_param('start',$date);$request->set_param('end',$date);
 $external=\SwimLogEvaluation\REST_API::workouts($request)->get_data();$request->set_param('id',$w->id);
 $verify(1===count($external['workouts'])&&is_wp_error(\SwimLogEvaluation\REST_API::workout($request)),'Existing portability REST routes do not expose private land activities');
 $verify(1===count(\SwimLogEvaluation\REST_API::calendar($request)->get_data()['workouts']),'REST without owner login cookie excludes land calendar');
 $old_cookie=$_COOKIE[LOGGED_IN_COOKIE]??null;$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($owner,time()+3600,'logged_in');$request->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
 try{$private=\SwimLogEvaluation\REST_API::calendar($request);$verify(4===count($private->get_data()['workouts'])&&'private, no-store'===$private->get_headers()['Cache-Control'],'Owner cookie and nonce permit private no-store land calendar');}finally{if(null===$old_cookie)unset($_COOKIE[LOGGED_IN_COOKIE]);else $_COOKIE[LOGGED_IN_COOKIE]=$old_cookie;}
 update_user_meta($owner,'swimlog_public_results','1');update_user_meta($owner,'swimlog_public_ows_routes','1');
 $state=\SwimLogEvaluation\Workout_Visibility::get_for_owner($pool_id);$grant=\SwimLogEvaluation\Workout_Visibility::set_for_owner($pool_id,array('visibility'=>'public','route_public'=>false),wp_create_nonce('swimlog_workout_visibility_'.$pool_id),$state['revision']);$verify(!is_wp_error($grant),'Explicitly share synthetic swim without sharing land history');
 wp_set_current_user(0);$public=\SwimLogEvaluation\Shortcodes::render_log(array('user'=>$owner,'year'=>$year,'month'=>$month));
 $verify(false===strpos($public,'Running')&&false===strpos($public,'Walking')&&false!==strpos($public,'1,000.00 m'),'Public swimming opt-ins never include land distances or routes');
 wp_set_current_user($users['other']);$foreign=new WP_User($users['other']);$foreign->add_cap('swimlog_manage_all_users');
 $verify(null===Workout::get_for_user($w->id,$owner)&&array()===Workout::trackpoints($w->id,$owner)&&1===Workout::query_for_user($owner)['total'],'Manage-all does not grant another owner land activity access');
 $verify(1===count(\SwimLogEvaluation\Calendar::for_user($owner,$date,$date,true)['workouts']),'Foreign calendar request cannot opt into private land data');
 $sync_again=API::scheduled_sync($owner);$verify(!is_wp_error($sync_again)&&get_current_user_id()===$users['other'],'Cron runs in trusted owner context and restores the caller');
 wp_set_current_user($owner);
 $die=static function(){return static function(){throw new RuntimeException('expected owner denial');};};add_filter('wp_die_handler',$die);
 wp_set_current_user($users['other']);$denied=false;
 try{Admin_Land_Activities::render($w,$owner);}catch(RuntimeException $e){$denied='expected owner denial'===$e->getMessage();}
 $verify($denied,'Different owner cannot render land route');
 remove_filter('swimlog_land_activity_imports_enabled',$enable);
 $verify(Land_Activity::enabled()&&array('lap_swimming','open_water_swimming','running','walking','hiking','indoor_rowing')===Land_Activity::garmin_types(),'Production run/walk imports enabled; swim types preserved');
 WP_CLI::success('Running/walking foundation passed '.$checks.' assertions: gated import, owner persistence, sport-safe duplicates, rebuild, discovery/history, map gaps and privacy.');
}finally{
 remove_filter('swimlog_land_activity_imports_enabled',$disable);remove_filter('swimlog_land_activity_imports_enabled',$enable);if($http)remove_filter('pre_http_request',$http,10);if($die)remove_filter('wp_die_handler',$die);
 foreach($users as $id){wp_set_current_user($id);$rows=$wpdb->get_results($wpdb->prepare('SELECT id FROM %i WHERE user_id=%d',Database::table('workouts'),$id));foreach($rows as $row)Workout::delete((int)$row->id,$id);require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($id);}
 foreach($paths as $path)if(is_file($path))unlink($path);if(is_dir($directory)){foreach(glob($directory.'/*') as $file)if(is_file($file))unlink($file);rmdir($directory);}
 update_option('swimlog_private_storage_dir',$storage);if(null===$docroot)unset($_SERVER['DOCUMENT_ROOT']);else $_SERVER['DOCUMENT_ROOT']=$docroot;wp_set_current_user($original);
}
