<?php
namespace SwimLogEvaluation;
if(!defined('ABSPATH')){exit;}

/** Owner-scoped REST surface: authenticated reads, scoped app preferences, and restricted Health Connect imports. */
final class REST_API {
 const NS='swimlog/v1';

 public static function register(){
  register_rest_route(self::NS,'/health-connect/import-batch',array('methods'=>\WP_REST_Server::CREATABLE,'callback'=>array(__CLASS__,'health_connect_import_batch'),'permission_callback'=>array(__CLASS__,'health_connect_permission')));
  register_rest_route(self::NS,'/health-connect/token',array('methods'=>\WP_REST_Server::CREATABLE,'callback'=>array(__CLASS__,'health_connect_token'),'permission_callback'=>'__return_true'));
  register_rest_route(self::NS,'/app-api/token',array('methods'=>\WP_REST_Server::CREATABLE,'callback'=>array(__CLASS__,'app_api_token'),'permission_callback'=>'__return_true'));
  register_rest_route(self::NS,'/me',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'me'),'permission_callback'=>array(__CLASS__,'permission')));
  register_rest_route(self::NS,'/me/preferences',array('methods'=>'PATCH','callback'=>array(__CLASS__,'update_me_preferences'),'permission_callback'=>array(__CLASS__,'app_api_preferences_permission')));
  register_rest_route(self::NS,'/me/health-connect-access',array('methods'=>'DELETE','callback'=>array(__CLASS__,'revoke_me_health_connect_access'),'permission_callback'=>array(__CLASS__,'app_api_health_connect_revoke_permission')));
  register_rest_route(self::NS,'/me/manual-health-access',array('methods'=>'DELETE','callback'=>array(__CLASS__,'revoke_me_manual_health_access'),'permission_callback'=>array(__CLASS__,'app_api_health_connect_revoke_permission')));
  register_rest_route(self::NS,'/public/workouts',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'public_workouts'),'permission_callback'=>'__return_true','args'=>array('user'=>array('sanitize_callback'=>'absint','required'=>true))));
  register_rest_route(self::NS,'/public/workouts/(?P<id>\d+)',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'public_workout'),'permission_callback'=>'__return_true'));

  register_rest_route(self::NS,'/workouts',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'workouts'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('page'=>array('sanitize_callback'=>'absint'),'per_page'=>array('sanitize_callback'=>'absint'),'workout_type'=>array('sanitize_callback'=>'sanitize_key'),'include_land'=>array('sanitize_callback'=>'rest_sanitize_boolean'),'date_from'=>array('sanitize_callback'=>'sanitize_text_field'),'date_to'=>array('sanitize_callback'=>'sanitize_text_field'))));
  register_rest_route(self::NS,'/health-connect/export-workouts',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'health_connect_export_workouts'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('updated_after'=>array('sanitize_callback'=>'sanitize_text_field','required'=>true),'after_id'=>array('sanitize_callback'=>'absint'),'limit'=>array('sanitize_callback'=>'absint'))));
  register_rest_route(self::NS,'/workouts/(?P<id>\d+)',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'workout'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('id'=>array('sanitize_callback'=>'absint'))));
  register_rest_route(self::NS,'/personal-bests',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'personal_bests'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('course'=>array('sanitize_callback'=>'sanitize_key'),'period'=>array('sanitize_callback'=>'sanitize_key'),'age_group'=>array('sanitize_callback'=>'sanitize_text_field'))));
  register_rest_route(self::NS,'/progression',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'progression'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('distance'=>array('sanitize_callback'=>'absint','required'=>true),'course'=>array('sanitize_callback'=>'sanitize_key','required'=>true),'stroke'=>array('sanitize_callback'=>'sanitize_key'))));
  register_rest_route(self::NS,'/events',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'events'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('limit'=>array('sanitize_callback'=>'absint'))));
  register_rest_route(self::NS,'/analytics/pool',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'pool_analytics'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('course'=>array('sanitize_callback'=>'sanitize_key'),'stroke'=>array('sanitize_callback'=>'sanitize_key'),'months'=>array('sanitize_callback'=>'absint'))));
  register_rest_route(self::NS,'/analytics/training-trends',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'training_trends'),'permission_callback'=>array(__CLASS__,'permission'),'args'=>array('months'=>array('sanitize_callback'=>'absint'))));
  register_rest_route(self::NS,'/calendar',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'calendar'),'permission_callback'=>array(__CLASS__,'calendar_permission'),'args'=>array('user'=>array('sanitize_callback'=>'absint'),'start'=>array('sanitize_callback'=>'sanitize_text_field','required'=>true),'end'=>array('sanitize_callback'=>'sanitize_text_field','required'=>true))));
  register_rest_route(self::NS,'/calendar/measurements',array('methods'=>\WP_REST_Server::READABLE,'callback'=>array(__CLASS__,'calendar_measurements'),'permission_callback'=>array(__CLASS__,'calendar_measurements_permission'),'args'=>array('user'=>array('sanitize_callback'=>'absint'),'start'=>array('sanitize_callback'=>'sanitize_text_field','required'=>true),'end'=>array('sanitize_callback'=>'sanitize_text_field','required'=>true))));
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-resources.php';
  App_API_Resources::register(self::NS);
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-private-data.php';
  App_API_Private_Data::register(self::NS);
 }

 /** Health Connect accepts either the legacy token or the scoped account token. */
 public static function health_connect_permission($request){
  if(!is_ssl())return new \WP_Error('swimlog_hc_https_required',__('Health Connect sync requires HTTPS.','chriss-swim-training-progress-evaluation'),array('status'=>403));
  if(!self::health_connect_owner($request))return new \WP_Error('swimlog_hc_unauthorized',__('A valid Health Connect upload permission is required.','chriss-swim-training-progress-evaluation'),array('status'=>401));
  return true;
 }

 public static function health_connect_import_batch($request){
  $owner=self::health_connect_owner($request);
  if(!$owner)return new \WP_Error('swimlog_hc_unauthorized',__('A valid Health Connect app token is required.','chriss-swim-training-progress-evaluation'),array('status'=>401));
  $body=(string)$request->get_body();
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-health-connect-import.php';
  if(strlen($body)>Health_Connect_Import::MAX_BYTES)return new \WP_Error('swimlog_hc_payload',__('The Health Connect batch is too large.','chriss-swim-training-progress-evaluation'),array('status'=>413));
  $payload=$request->get_json_params();
  if(!is_array($payload))return new \WP_Error('swimlog_hc_payload',__('The Health Connect batch must be a JSON object.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  $result=Health_Connect_Import::receive($owner,$payload);
  if(is_wp_error($result))return $result;
  $response=rest_ensure_response($result);$response->header('Cache-Control','private, no-store');return $response;
 }

 /** Exchange one short-lived browser-authorized PKCE code for the owner's app token. */
 public static function health_connect_token($request){
  nocache_headers();
  if(!is_ssl())return new \WP_Error('swimlog_hc_https_required',__('Health Connect authorization requires HTTPS.','chriss-swim-training-progress-evaluation'),array('status'=>403));
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-health-connect-authorization.php';
  $result=Health_Connect_Authorization::exchange($request->get_json_params());
  if(is_wp_error($result))return $result;
  $response=rest_ensure_response($result);$response->header('Cache-Control','private, no-store');$response->header('Pragma','no-cache');return $response;
 }

 /** Exchange an app API PKCE code for a separate read/preferences bearer token. */
 public static function app_api_token($request){
  nocache_headers();
  if(!is_ssl())return new \WP_Error('swimlog_app_api_https_required',__('App API authorization requires HTTPS.','chriss-swim-training-progress-evaluation'),array('status'=>403));
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-authorization.php';
  $result=App_API_Authorization::exchange($request->get_json_params(),self::app_api_bearer_token($request));
  if(is_wp_error($result))return $result;
  $response=rest_ensure_response($result);$response->header('Cache-Control','private, no-store');$response->header('Pragma','no-cache');return $response;
 }

 private static function app_api_bearer_token($request){
  if(!$request||!method_exists($request,'get_header'))return null;
  $header=trim((string)$request->get_header('authorization'));
  if(!preg_match('/^Bearer\\s+(slapi_.*)$/iD',$header,$match))return null;
  return $match[1];
 }

 private static function app_api_owner($request,$scope){
  $token=self::app_api_bearer_token($request);
  if(null===$token)return null;
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-tokens.php';
  $owner=App_API_Tokens::owner_for_token($token,$scope);
  if(!$owner)return 0;
  wp_set_current_user($owner);
  return $owner;
 }

 private static function health_connect_owner($request){
  $header=trim((string)$request->get_header('authorization'));
  if(preg_match('/^Bearer\s+(slhc_[A-Za-z0-9_-]{40,64})$/iD',$header,$match)){
   require_once SWIMLOG_EVALUATION_DIR.'includes/class-health-connect-tokens.php';
   return Health_Connect_Tokens::owner_for_token($match[1]);
  }
  if(preg_match('/^Bearer\s+(slapi_\d{1,20}_[A-Za-z0-9_-]{43})$/iD',$header,$match)){
   require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-tokens.php';
   return App_API_Tokens::owner_for_token($match[1],'health_connect:write');
  }
  return 0;
 }

 public static function permission($request=null){
  $owner=self::app_api_owner($request,'read');
  if(null!==$owner)return is_int($owner)&&$owner>0;
  if(!is_user_logged_in()||!current_user_can('swimlog_view_own_results'))return false;
  return '1'===(string)get_user_meta(get_current_user_id(),'swimlog_rest_api_access',true);
 }


 /** Scope revocation is available only to the owner's existing general app token. */
 public static function app_api_health_connect_revoke_permission($request){
  $owner=self::app_api_owner($request,'read');
  return is_int($owner)&&$owner>0;
 }

 /** Remove Health Connect upload access without replacing the account token. */
 public static function revoke_me_health_connect_access($request){
  $owner=(int)get_current_user_id();
  if(!$owner)return new \WP_Error('swimlog_app_api_forbidden',__('A valid app API connection is required.','chriss-swim-training-progress-evaluation'),array('status'=>401));
  $payload=$request->get_json_params();
  if(is_array($payload)&&$payload)return new \WP_Error('swimlog_app_api_scope',__('This request does not accept owner or scope fields.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-tokens.php';
  if(!App_API_Tokens::revoke_scope($owner,'health_connect:write'))return new \WP_Error('swimlog_app_api_scope',__('Health Connect upload access could not be revoked.','chriss-swim-training-progress-evaluation'),array('status'=>500));
  $response=rest_ensure_response(array('revoked_scope'=>'health_connect:write','scopes'=>App_API_Tokens::scopes_for_owner($owner)));
  $response->header('Cache-Control','private, no-store');return $response;
 }

 /** Remove manual measurement access without replacing the owner's account token. */
 public static function revoke_me_manual_health_access($request){
  $owner=(int)get_current_user_id();
  if(!$owner)return new \WP_Error('swimlog_app_api_forbidden',__('A valid app API connection is required.','chriss-swim-training-progress-evaluation'),array('status'=>401));
  $payload=$request->get_json_params();
  if(is_array($payload)&&$payload)return new \WP_Error('swimlog_app_api_scope',__('This request does not accept owner or scope fields.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-app-api-tokens.php';
  if(!App_API_Tokens::revoke_scope($owner,'health:write'))return new \WP_Error('swimlog_app_api_scope',__('Manual measurement access could not be revoked.','chriss-swim-training-progress-evaluation'),array('status'=>500));
  $response=rest_ensure_response(array('revoked_scope'=>'health:write','scopes'=>App_API_Tokens::scopes_for_owner($owner)));
  $response->header('Cache-Control','private, no-store');return $response;
 }

 /** Preference writes require a scoped app token; WordPress/Application Password read access cannot write. */
 public static function app_api_preferences_permission($request){
  $owner=self::app_api_owner($request,'preferences:write');
  return is_int($owner)&&$owner>0;
 }

 /** Return account identity and the swimmer's editable presentation preferences. */
 public static function me($request){
  $owner=(int)get_current_user_id();
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-calendar.php';
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-unit-preferences.php';
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-land-activity.php';
  $user=get_userdata($owner);
  $months=(int)get_user_meta($owner,'swimlog_training_volume_months',true);
  if($months<1||$months>24)$months=3;
  $data=array(
   'user'=>array('id'=>$owner,'display_name'=>is_object($user)&&isset($user->display_name)?(string)$user->display_name:''),
   'timezone'=>wp_timezone()->getName(),
   'capabilities'=>array('land_activities'=>Land_Activity::authorized($owner)),
   'preferences'=>array(
    'units'=>Unit_Preferences::get($owner),
    'calendar_first_day'=>Calendar::first_day_for_user($owner),
    'training_volume_months'=>$months,
   ),
  );
  $response=rest_ensure_response($data);$response->header('Cache-Control','private, no-store');return $response;
 }

 /** Update only presentation preferences for the owner authenticated by a scoped app token. */
 public static function update_me_preferences($request){
  $owner=(int)get_current_user_id();$payload=$request->get_json_params();
  if(!is_array($payload))return new \WP_Error('swimlog_app_api_preferences',__('Preferences must be provided as a JSON object.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  $allowed=array('units','calendar_first_day','training_volume_months');
  if(array_diff(array_keys($payload),$allowed))return new \WP_Error('swimlog_app_api_preferences',__('The preference update contains an unsupported field.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  if(!$payload)return new \WP_Error('swimlog_app_api_preferences',__('Provide at least one preference to update.','chriss-swim-training-progress-evaluation'),array('status'=>400));

  $units=null;$calendar_first_day=null;$training_volume_months=null;
  if(array_key_exists('units',$payload)){
   if(!is_array($payload['units']))return new \WP_Error('swimlog_app_api_units',__('Unit preferences must be a JSON object.','chriss-swim-training-progress-evaluation'),array('status'=>400));
   require_once SWIMLOG_EVALUATION_DIR.'includes/class-unit-preferences.php';
   $current=Unit_Preferences::get($owner);$unit_keys=array_keys($current);
   if(array_diff(array_keys($payload['units']),$unit_keys))return new \WP_Error('swimlog_app_api_units',__('The unit update contains an unsupported field.','chriss-swim-training-progress-evaluation'),array('status'=>400));
   $units=Unit_Preferences::sanitize(array_merge($current,$payload['units']));
   if(is_wp_error($units))return new \WP_Error('swimlog_app_api_units',__('Choose valid unit preferences.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  }
  if(array_key_exists('calendar_first_day',$payload)){
   $calendar_first_day=$payload['calendar_first_day'];
   if(!is_string($calendar_first_day)||!in_array($calendar_first_day,array('saturday','sunday','monday'),true))return new \WP_Error('swimlog_app_api_calendar_preference',__('First day of week must be saturday, sunday, or monday.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  }
  if(array_key_exists('training_volume_months',$payload)){
   $raw=$payload['training_volume_months'];
   if(!(is_int($raw)||(is_string($raw)&&1===preg_match('/^[0-9]+$/D',$raw))))return new \WP_Error('swimlog_app_api_training_period',__('Training-volume period must be a whole number from 1 to 24.','chriss-swim-training-progress-evaluation'),array('status'=>400));
   $training_volume_months=(int)$raw;
   if($training_volume_months<1||$training_volume_months>24)return new \WP_Error('swimlog_app_api_training_period',__('Training-volume period must be a whole number from 1 to 24.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  }

  if(null!==$units)Unit_Preferences::save($owner,$units);
  if(null!==$calendar_first_day)update_user_meta($owner,'swimlog_calendar_first_day',$calendar_first_day);
  if(null!==$training_volume_months)update_user_meta($owner,'swimlog_training_volume_months',$training_volume_months);
  return self::me($request);
 }

 /** Internal calendar access is independent of the external REST opt-in. */
 public static function calendar_permission($request){
  $owner=self::app_api_owner($request,'read');
  if(null!==$owner){
   if(!is_int($owner)||$owner<=0)return false;
   $requested=absint($request->get_param('user'));
   return !$requested||$requested===$owner;
  }
  if(!is_user_logged_in())return false;
  $current=absint(get_current_user_id());$requested=absint($request->get_param('user'));$target=$requested?:$current;
  if($target===$current)return current_user_can('swimlog_view_own_results');
  return current_user_can('swimlog_manage_all_users');
 }


 /** Health records require the owner's real login cookie and a REST nonce, not portability opt-in. */
 public static function calendar_measurements_permission($request){
  if(null!==self::app_api_bearer_token($request))return false;
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-calendar-measurements.php';
  $owner=(int)get_current_user_id();
  $requested=absint($request->get_param('user'));
  if(($requested&&$requested!==$owner)||!Calendar_Measurements::authorized($owner))return false;
  return $owner===(int)wp_validate_auth_cookie('','logged_in') && (bool)wp_verify_nonce((string)$request->get_header('X-WP-Nonce'),'wp_rest');
 }

 public static function calendar_measurements($request){
  if(!self::calendar_measurements_permission($request))return new \WP_Error('swimlog_health_calendar_forbidden',__('Private calendar measurements are unavailable.','chriss-swim-training-progress-evaluation'),array('status'=>403));
  $data=Calendar_Measurements::for_user((int)get_current_user_id(),$request->get_param('start'),$request->get_param('end'));
  if(is_wp_error($data))return $data;
  $response=rest_ensure_response($data);
  $response->header('Cache-Control','private, no-store');
  return $response;
 }

 public static function workouts($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-workout.php';
  $uid=get_current_user_id();$page=max(1,(int)$request->get_param('page'));$per=max(1,min(100,(int)($request->get_param('per_page')?:20)));
  $type=$request->get_param('workout_type');
  $include_land=Land_Activity::authorized($uid) && (true === rest_sanitize_boolean($request->get_param('include_land')) || (is_string($type) && Land_Activity::is_land($type)));
  $filters=array('swim_only'=>!$include_land);
  foreach(array('workout_type','date_from','date_to')as$key){$v=$request->get_param($key);if(null!==$v&&''!==$v)$filters[$key]=$v;}
  $result=Workout::query_for_user($uid,$filters,$page,$per);$rows=array();foreach($result['rows']as$w)$rows[]=self::summary($w);
  $response=rest_ensure_response(array('workouts'=>$rows,'page'=>$page,'per_page'=>$per,'total'=>(int)$result['total'],'pages'=>(int)$result['pages']));$response->header('Cache-Control','private, no-store');return $response;
 }

 /** Incremental, owner-only discovery feed for Android -> Health Connect export. */
 public static function health_connect_export_workouts($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-workout.php';
  $uid=(int)get_current_user_id();
  $cursor=(string)$request->get_param('updated_after');
  $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$cursor,new \DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d H:i:s')!==$cursor)return new \WP_Error('swimlog_export_cursor',__('Provide updated_after as a UTC timestamp (YYYY-MM-DD HH:MM:SS).','chriss-swim-training-progress-evaluation'),array('status'=>400));
  $limit=max(1,min(100,(int)($request->get_param('limit')?:100)));
  $db_cursor=$date->setTimezone(\wp_timezone())->format('Y-m-d H:i:s');
  $rows=Workout::changed_for_health_connect_export($uid,$db_cursor,absint($request->get_param('after_id')),$limit);
  $items=array();
  foreach($rows as $row){$item=self::summary($row);$item['updated_at_gmt']=\get_gmt_from_date((string)$row->updated_at,'Y-m-d H:i:s');$item['workout_start_gmt']=\get_gmt_from_date((string)$row->workout_start,'Y-m-d H:i:s');$item['workout_end_gmt']=$row->workout_end?\get_gmt_from_date((string)$row->workout_end,'Y-m-d H:i:s'):null;$items[]=$item;}
  $response=rest_ensure_response(array('workouts'=>$items,'limit'=>$limit));
  $response->header('Cache-Control','private, no-store');
  return $response;
 }

 public static function workout($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-workout.php';
  $uid=get_current_user_id();$id=absint($request->get_param('id'));$w=Workout::get_for_user($id,$uid);if(!$w)return new \WP_Error('swimlog_rest_not_found',__('Workout not found.','chriss-swim-training-progress-evaluation'),array('status'=>404));
  $data=self::summary($w);$data['updated_at_gmt']=\get_gmt_from_date((string)$w->updated_at,'Y-m-d H:i:s');$data['workout_start_gmt']=\get_gmt_from_date((string)$w->workout_start,'Y-m-d H:i:s');$data['workout_end_gmt']=$w->workout_end?\get_gmt_from_date((string)$w->workout_end,'Y-m-d H:i:s'):null;$data['workout_start_offset_seconds']=self::zone_offset_seconds((string)$w->workout_start);$data['workout_end_offset_seconds']=$w->workout_end?self::zone_offset_seconds((string)$w->workout_end):null;$data['laps']=array_map(array(__CLASS__,'lap'),Workout::laps($id,$uid));
  if(Land_Activity::is_land($w->workout_type??'')){$data['performances']=array();}else{
   $data['performances']=array_map(array(__CLASS__,'performance'),Workout::performances($id,$uid));
   if('open_water'===($w->workout_type??'pool'))$data['analytics']=self::safe_analytics(Workout::open_water_analytics($id,$uid));
   else $data['lengths']=array_map(array(__CLASS__,'length'),Workout::lengths($id,$uid));
  }
  // Never serialize routes, raw Health Connect details, notes or import identifiers.
  $response=rest_ensure_response($data);$response->header('Cache-Control','private, no-store');return $response;
 }

 public static function personal_bests($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-records.php';
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-evaluator.php';
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-age-group.php';
  $uid=get_current_user_id();$course=strtolower((string)($request->get_param('course')?:Unit_Preferences::get($uid)['swim_course']));if(!in_array($course,array('m','yd'),true))$course='m';
  $current=Age_Group::for_user($uid);$current_label=$current['label']??null;
  $age_groups=Records::age_groups_with_performances($uid,$course);
  $historical_groups=array_values(array_filter($age_groups,static function($label)use($current_label){return $label!==$current_label;}));
  $requested_period=strtolower((string)($request->get_param('period')??''));
  if(''===$requested_period)$period='lifetime';
  elseif(in_array($requested_period,array('current','lifetime','historical'),true))$period=$requested_period;
  else return new \WP_Error('swimlog_rest_pb_period',__('Period must be current, lifetime, or historical.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  if('current'===$period&&!$current_label)$period='lifetime';
  $requested_group=trim((string)($request->get_param('age_group')??''));$selected_group=null;
  if('historical'===$period){
   if(!$historical_groups){$period=$current_label?'current':'lifetime';}
   else{
    $selected_group=''!==$requested_group?$requested_group:$historical_groups[0];
    if(!in_array($selected_group,$historical_groups,true))return new \WP_Error('swimlog_rest_pb_age_group',__('Choose a historical age group with recorded performances.','chriss-swim-training-progress-evaluation'),array('status'=>400));
   }
  }
  if('current'===$period)$selected_group=$current_label;
  $lifetime=Records::personal_bests($uid,$course);
  if('lifetime'===$period)$map=$lifetime;
  elseif('current'===$period)$map=Records::age_group_personal_bests($uid,$course,$current_label);
  else $map=Records::age_group_personal_bests($uid,$course,$selected_group);
  $rows=array();
  foreach($map as$distance=>$strokes)foreach($strokes as$stroke=>$row){$lifetime_row=$lifetime[$distance][$stroke]??null;$rows[]=array('distance_value'=>(int)$distance,'course_unit'=>$course,'stroke'=>(string)$stroke,'duration_ms'=>(int)$row->duration_ms,'achieved_at'=>$row->achieved_at,'workout_id'=>(int)($row->workout_id??0),'is_lifetime_best'=>null!==$lifetime_row&&(int)$lifetime_row->id===(int)$row->id);}
  $response=rest_ensure_response(array('course_unit'=>$course,'period'=>$period,'current_age_group'=>$current_label,'age_groups'=>$age_groups,'selected_age_group'=>$selected_group,'personal_bests'=>$rows));$response->header('Cache-Control','private, no-store');return $response;
 }

 public static function progression($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-records.php';
  $uid=get_current_user_id();$distance=max(1,absint($request->get_param('distance')));$course=strtolower((string)$request->get_param('course'));$stroke=strtoupper((string)$request->get_param('stroke'));
  if(!in_array($course,array('m','yd'),true))return new \WP_Error('swimlog_rest_course',__('Course must be m or yd.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  if(''!==$stroke&&!in_array($stroke,array('FR','BR','BACK','FLY','MIXED'),true))return new \WP_Error('swimlog_rest_stroke',__('Unsupported stroke.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  $rows=array_map(array(__CLASS__,'performance'),Records::progression($uid,$distance,$course,$stroke));
  $response=rest_ensure_response(array('distance_value'=>$distance,'course_unit'=>$course,'stroke'=>$stroke,'progression'=>$rows));$response->header('Cache-Control','private, no-store');return $response;
 }

 public static function events($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-event.php';
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-workout.php';
  $uid=get_current_user_id();$limit=max(1,min(50,(int)($request->get_param('limit')?:10)));$rows=array();
  foreach(Event::upcoming_for_user($uid,$limit)as$event){$rows[]=array('id'=>(int)$event->id,'event_name'=>(string)$event->event_name,'event_date'=>$event->event_date,'event_time'=>$event->event_time,'location'=>$event->location_name??null,'distance_value'=>(int)$event->distance_value,'course_unit'=>$event->course_unit,'stroke'=>$event->stroke,'readiness'=>self::safe_readiness(Workout::event_readiness($uid,$event,Workout::EVENT_READINESS_LOOKBACK_DAYS)));}
  $response=rest_ensure_response(array('events'=>$rows,'lookback_days'=>Workout::EVENT_READINESS_LOOKBACK_DAYS));$response->header('Cache-Control','private, no-store');return $response;
 }

 public static function calendar($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-calendar.php';
  $current=absint(get_current_user_id());$requested=absint($request->get_param('user'));$uid=$requested?:$current;
  if($uid!==$current&&!current_user_can('swimlog_manage_all_users'))return new \WP_Error('swimlog_calendar_forbidden',__('You cannot view this swimmer calendar.','chriss-swim-training-progress-evaluation'),array('status'=>403));
  $start=trim((string)$request->get_param('start'));$end=trim((string)$request->get_param('end'));
  $range_error=self::calendar_range_error($start,$end);if($range_error)return $range_error;
  $include_land=function_exists('wp_validate_auth_cookie')&&method_exists($request,'get_header')&&Land_Activity::authorized($uid)&&$uid===(int)wp_validate_auth_cookie('','logged_in')&&(bool)wp_verify_nonce((string)$request->get_header('X-WP-Nonce'),'wp_rest');
  if ( ! $include_land && $uid === $current && rest_sanitize_boolean( $request->get_param( 'include_land' ) ) && Land_Activity::authorized( $uid ) ) {
   $include_land = $uid === self::app_api_owner( $request, 'read' );
  }
  $data = Calendar::for_user($uid,$start,$end,$include_land);
  if ( is_array( $data ) ) $data['includes_land'] = $include_land;
  $response = rest_ensure_response( $data );
  if(!is_wp_error($response))$response->header('Cache-Control','private, no-store');
  return $response;
 }

 private static function calendar_range_error($start,$end){
  $tz=wp_timezone();$a=\DateTimeImmutable::createFromFormat('!Y-m-d',$start,$tz);$a_errors=\DateTimeImmutable::getLastErrors();$b=\DateTimeImmutable::createFromFormat('!Y-m-d',$end,$tz);$b_errors=\DateTimeImmutable::getLastErrors();
  if(false===$a||false===$b||(false!==$a_errors&&($a_errors['warning_count']||$a_errors['error_count']))||(false!==$b_errors&&($b_errors['warning_count']||$b_errors['error_count']))||$a->format('Y-m-d')!==$start||$b->format('Y-m-d')!==$end)return new \WP_Error('swimlog_calendar_date',__('Calendar start and end must be valid dates in YYYY-MM-DD format.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  if($b<$a)return new \WP_Error('swimlog_calendar_range',__('Calendar end date cannot be before the start date.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  if((int)$a->diff($b)->format('%a')>366)return new \WP_Error('swimlog_calendar_range_too_large',__('Calendar date range cannot exceed 367 inclusive days.','chriss-swim-training-progress-evaluation'),array('status'=>400));
  return null;
 }

 public static function pool_analytics($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-pool-analytics.php';
  $filters=array();foreach(array('course','stroke','months')as$key){$v=$request->get_param($key);if(null!==$v&&''!==$v)$filters[$key]=$v;}
  $response=rest_ensure_response(Pool_Analytics::for_user(get_current_user_id(),$filters));$response->header('Cache-Control','private, no-store');return $response;
 }

 public static function training_trends($request){
  require_once SWIMLOG_EVALUATION_DIR.'includes/class-training-trends.php';
  $months=max(1,min(Training_Trends::MAX_LOOKBACK_MONTHS,(int)($request->get_param('months')?:Training_Trends::DEFAULT_LOOKBACK_MONTHS)));
  $response=rest_ensure_response(Training_Trends::for_user(get_current_user_id(),$months));$response->header('Cache-Control','private, no-store');return $response;
 }

 private static function zone_offset_seconds($datetime){try{$value=new \DateTimeImmutable($datetime,\wp_timezone());return \wp_timezone()->getOffset($value);}catch(\Exception $error){return null;}}
 private static function summary($w){return array('id'=>(int)$w->id,'workout_type'=>(string)($w->workout_type??'pool'),'source_type'=>(string)($w->source_type??''),'activity_environment'=>$w->activity_environment??null,'workout_start'=>$w->workout_start,'workout_end'=>$w->workout_end,'location'=>($w->location_name??null),'total_distance_m'=>null!==$w->total_distance_m?(float)$w->total_distance_m:null,'original_distance'=>null!==$w->original_distance?(float)$w->original_distance:null,'original_distance_unit'=>$w->original_distance_unit,'elapsed_time_ms'=>null!==$w->elapsed_time_ms?(int)$w->elapsed_time_ms:null,'moving_time_ms'=>null!==$w->moving_time_ms?(int)$w->moving_time_ms:null,'total_calories_kcal'=>null!==($w->total_calories_kcal??null)?(float)$w->total_calories_kcal:null,'pool_length_m'=>null!==$w->pool_length_m?(float)$w->pool_length_m:null,'original_pool_length'=>null!==($w->original_pool_length??null)?(float)$w->original_pool_length:null,'pool_length_unit'=>$w->pool_length_unit,'primary_stroke'=>$w->primary_stroke,'avg_swolf'=>null!==($w->avg_swolf??null)?(float)$w->avg_swolf:null,'equivalent_steps'=>null!==($w->equivalent_steps??null)?(int)$w->equivalent_steps:null,'steps_active_ms'=>null!==($w->steps_active_ms??null)?(int)$w->steps_active_ms:null,'steps_rate'=>null!==($w->steps_rate??null)?(int)$w->steps_rate:null,'steps_method'=>$w->steps_method??null,'steps_version'=>$w->steps_version??null,'average_heart_rate'=>null!==$w->average_heart_rate?(int)$w->average_heart_rate:null,'max_heart_rate'=>null!==$w->max_heart_rate?(int)$w->max_heart_rate:null,'average_cadence'=>null!==$w->average_cadence?(float)$w->average_cadence:null,'max_cadence'=>null!==$w->max_cadence?(float)$w->max_cadence:null,'device_manufacturer'=>$w->device_manufacturer,'device_model'=>$w->device_model);}
 private static function lap($x){return array('sequence_no'=>(int)$x->sequence_no,'start_time'=>$x->start_time,'start_offset_ms'=>null!==($x->start_offset_ms??null)?(int)$x->start_offset_ms:null,'distance_m'=>null!==$x->distance_m?(float)$x->distance_m:null,'elapsed_time_ms'=>null!==$x->elapsed_time_ms?(int)$x->elapsed_time_ms:null,'moving_time_ms'=>null!==$x->moving_time_ms?(int)$x->moving_time_ms:null,'stroke'=>$x->stroke,'source_lap_index'=>null!==($x->source_lap_index??null)?(int)$x->source_lap_index:null);}
 private static function length($x){return array('sequence_no'=>(int)$x->sequence_no,'start_time'=>$x->start_time,'start_offset_ms'=>null!==($x->start_offset_ms??null)?(int)$x->start_offset_ms:null,'distance_m'=>null!==$x->distance_m?(float)$x->distance_m:null,'elapsed_time_ms'=>null!==$x->elapsed_time_ms?(int)$x->elapsed_time_ms:null,'stroke'=>$x->stroke,'stroke_count'=>null!==($x->stroke_count??null)?(int)$x->stroke_count:null,'swolf_score'=>null!==($x->swolf_score??null)?(int)$x->swolf_score:null,'length_type'=>$x->length_type,'source_length_index'=>null!==($x->source_length_index??null)?(int)$x->source_length_index:null);}
 private static function performance($x){return array('workout_id'=>(int)($x->workout_id??0),'course_unit'=>$x->course_unit,'distance_value'=>(int)$x->distance_value,'stroke'=>$x->stroke,'duration_ms'=>(int)$x->duration_ms,'achieved_at'=>$x->achieved_at,'is_personal_best'=>isset($x->is_personal_best)?(bool)$x->is_personal_best:null);}
 private static function safe_analytics($a){return array('elapsed_pace_100m_ms'=>$a['elapsed_pace_100m_ms']??null,'moving_pace_100m_ms'=>$a['moving_pace_100m_ms']??null,'non_moving_time_ms'=>$a['non_moving_time_ms']??null,'active_percent'=>$a['active_percent']??null,'cadence_point_count'=>(int)($a['cadence_point_count']??0),'splits'=>$a['splits']??array());}
 private static function safe_readiness($r){$keys=array('lookback_days','course_unit','stroke','event_distance','days_until_event','workout_count','length_count','distance_native','active_time_ms','last_workout_start','longest_recent_distance','longest_recent_duration_ms','longest_recent_workout_id','event_distance_or_longer','lifetime_pb_duration_ms','lifetime_pb_achieved_at','lifetime_pb_workout_id','recent_performance_count','recent_best_duration_ms','recent_best_achieved_at','recent_best_workout_id','recent_best_pace_100_ms','recent_average_pace_100_ms','latest_duration_ms','latest_achieved_at','latest_pace_100_ms','recent_change_ms','recent_change_percent','recent_best_vs_pb_ms','recent_best_vs_pb_percent','descriptive_only');$out=array();foreach($keys as$key)$out[$key]=$r[$key]??null;return$out;}
 public static function public_workout($request){
  require_once __DIR__.'/class-workout-visibility.php';
  $data=Workout_Visibility::get_public($request->get_param('id'));if(is_wp_error($data))return$data;
  $response=rest_ensure_response($data);$response->header('Cache-Control','no-store, private');return$response;
 }
 public static function public_workouts($request){
  require_once __DIR__.'/class-workout-visibility.php';$filters=array();
  foreach(array('workout_type','date_from','date_to')as$key){$v=$request->get_param($key);if(null!==$v&&''!==$v)$filters[$key]=$v;}
  $data=Workout_Visibility::query_public($request->get_param('user'),$filters,$request->get_param('page')?:1,$request->get_param('per_page')?:20);if(is_wp_error($data))return$data;
  $response=rest_ensure_response($data);$response->header('Cache-Control','no-store, private');return$response;
 }

}
