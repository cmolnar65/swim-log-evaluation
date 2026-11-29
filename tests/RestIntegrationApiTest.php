<?php
use PHPUnit\Framework\TestCase;
final class RestIntegrationApiTest extends TestCase {
 public function test_plugin_registers_rest_api(){
  $code=file_get_contents(dirname(__DIR__).'/includes/class-plugin.php');
  $this->assertStringContainsString("add_action( 'rest_api_init'",$code);
  $this->assertStringContainsString("REST_API::register();",$code);
 }
 public function test_api_is_read_only_authenticated_and_owner_scoped(){
  $code=file_get_contents(dirname(__DIR__).'/includes/class-rest-api.php');
  $this->assertStringContainsString("const NS='swimlog/v1'",$code);
  $this->assertStringContainsString("'methods'=>\\WP_REST_Server::READABLE",$code);
  $this->assertStringContainsString("!is_user_logged_in()||!current_user_can('swimlog_view_own_results')",$code);
  $this->assertStringContainsString("get_user_meta(get_current_user_id(),'swimlog_rest_api_access',true)",$code);
  $this->assertStringContainsString('get_current_user_id()',$code);
  $this->assertStringContainsString('Workout::get_for_user($id,$uid)',$code);
  $this->assertStringContainsString("'/health-connect/import-batch'",$code);
  $this->assertStringNotContainsString('EDITABLE',$code);
  $this->assertStringNotContainsString('DELETABLE',$code);
 }
 public function test_api_does_not_expose_private_ows_or_source_fields(){
  $code=file_get_contents(dirname(__DIR__).'/includes/class-rest-api.php');
  $this->assertStringNotContainsString('Workout::trackpoints',$code);
  $this->assertStringNotContainsString('Workout::imports',$code);
  $this->assertStringNotContainsString("'latitude'",$code);
  $this->assertStringNotContainsString("'longitude'",$code);
  $this->assertStringNotContainsString("'stored_path'",$code);
  $this->assertStringNotContainsString("'original_filename'",$code);
  $this->assertStringNotContainsString("'notes'",$code);
  $this->assertStringContainsString("'splits'=>\$a['splits']??array()",$code);
  $this->assertStringContainsString("'stroke_count'=>null!==(",$code);
  $this->assertStringContainsString("'source_length_index'=>null!==(",$code);
  $this->assertStringContainsString("'source_lap_index'=>null!==(",$code);
 }
 public function test_swimmer_configuration_has_explicit_default_off_api_permission_and_help(){
  $code=file_get_contents(dirname(__DIR__).'/admin/class-admin-settings.php');
  $this->assertStringContainsString("name=\"rest_api_access\"",$code);
  $this->assertStringContainsString("swimlog_rest_api_access",$code);
  $this->assertStringContainsString("API Help / Documentation",$code);
  $this->assertStringContainsString("page=swimlog-api-help",$code);
  $this->assertStringContainsString("function api_help()",$code);
  $this->assertStringContainsString("Privacy exclusions",$code);
  $this->assertStringContainsString("Application Password",$code);
 }
 public function test_android_api_access_uses_owner_bound_scopes_and_limits_preferences_writes(){
  $code=file_get_contents(dirname(__DIR__).'/includes/class-rest-api.php');
  $tokens=file_get_contents(dirname(__DIR__).'/includes/class-app-api-tokens.php');
  $auth=file_get_contents(dirname(__DIR__).'/includes/class-app-api-authorization.php');
  $this->assertStringContainsString("'/app-api/token'",$code);
  $this->assertStringContainsString("'/me'",$code);
  $this->assertStringContainsString("'/me/preferences'",$code);
  $this->assertStringContainsString("'methods'=>'PATCH'",$code);
  $this->assertStringContainsString("'preferences:write'",$code);
  $this->assertStringContainsString('App_API_Tokens::owner_for_token($token,$scope)',$code);
  $this->assertStringContainsString('swimlog_rest_api_access',$tokens);
  $this->assertStringContainsString("random_bytes(32)",str_replace(' ','',$tokens));
  $this->assertStringContainsString("hash_hmac('sha256'",str_replace(' ', '',$tokens));
  $this->assertStringContainsString("code_challenge_method",$auth);
  $this->assertStringContainsString("check_admin_referer('swimlog_app_api_authorize')",str_replace(' ', '',$auth));
  $this->assertStringContainsString('array_diff(array_keys($payload),$fields)',str_replace(' ', '',$auth));
 }

 public function test_swimmer_configuration_can_revoke_app_api_token_and_rest_opt_out_revokes_it(){
  $settings=file_get_contents(dirname(__DIR__).'/admin/class-admin-settings.php');
  $tokens=file_get_contents(dirname(__DIR__).'/includes/class-app-api-tokens.php');
  $this->assertStringContainsString("swimlog_app_api_action",$settings);
  $this->assertStringContainsString('App_API_Tokens::revoke( $uid )',$settings);
  $this->assertStringContainsString("'1' !== \$rest_api",$settings);
  $this->assertStringContainsString('delete_user_meta( $owner, self::META_KEY )',$tokens);
 }

 public function test_api_caps_pagination(){
  $code=file_get_contents(dirname(__DIR__).'/includes/class-rest-api.php');
  $this->assertStringContainsString('max(1,min(100',$code);
 }
}
