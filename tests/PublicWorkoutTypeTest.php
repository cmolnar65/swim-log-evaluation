<?php
use PHPUnit\Framework\TestCase;
use SwimLogEvaluation\Shortcodes;
require_once __DIR__.'/public-visibility-fixture.php';
final class PublicWorkoutTypeTest extends TestCase {
 private $meta;
 protected function setUp():void{global $swimlog_test_user_meta;$this->meta=$swimlog_test_user_meta;$swimlog_test_user_meta[42]['swimlog_public_results']='1';}
 protected function tearDown():void{global $swimlog_test_user_meta;$swimlog_test_user_meta=$this->meta;}
 public function test_open_water_workout_uses_open_water_fields_not_pool_placeholder(){
  global $wpdb;$wpdb=new PublicVisibilityFixture(array(PublicVisibilityFixture::row('open_water')));
  $html=Shortcodes::workout(array('id'=>501,'title'=>'no'));
  foreach(array('Open Water','Moving time','Average pace / 100 m')as$text)$this->assertStringContainsString($text,$html);
  $this->assertStringNotContainsString('25 m / Freestyle',$html);
 }
 public function test_public_open_water_workout_exposes_whitelist_without_private_sensors_or_route(){
  global $wpdb;$row=PublicVisibilityFixture::row('open_water');$row->average_heart_rate=132;$row->average_cadence=31.5;$row->notes='PRIVATE_NOTE';$wpdb=new PublicVisibilityFixture(array($row));
  $dto=SwimLogEvaluation\Workout_Visibility::get_public(501);foreach(array('notes','average_heart_rate','average_cadence','workout_start')as$key)$this->assertArrayNotHasKey($key,$dto);
  $this->assertNull($dto['route']);foreach($wpdb->queries as$query)$this->assertStringNotContainsString('swimlog_trackpoints',$query);
 }
 public function test_pool_workout_keeps_pool_field(){
  global $wpdb;$wpdb=new PublicVisibilityFixture(array(PublicVisibilityFixture::row('pool')));$html=Shortcodes::workout(array('id'=>501,'title'=>'no'));
  $this->assertStringContainsString('Pool',$html);$this->assertStringContainsString('25 m / Freestyle',$html);$this->assertStringNotContainsString('Moving time',$html);
 }
 public function test_cycling_public_projection_uses_safe_fields_without_route_consent(){
  global $wpdb,$swimlog_test_user_meta;
  $row=PublicVisibilityFixture::row('cycling',12000,'m');$row->notes='PRIVATE_CYCLING_NOTE';$row->average_heart_rate=135;
  $wpdb=new PublicVisibilityFixture(array($row));
  $dto=SwimLogEvaluation\Workout_Visibility::get_public(501);
  $this->assertSame('cycling',$dto['workout_type']);
  $this->assertNull($dto['route']);
  foreach(array('notes','average_heart_rate','workout_start','user_id')as$key)$this->assertArrayNotHasKey($key,$dto);
  $this->assertSame(1,SwimLogEvaluation\Workout_Visibility::query_public(42,array('workout_type'=>'cycling'))['total']);
 }
 public function test_public_lists_counts_and_single_lookup_share_the_existing_type_policy(){
  global $wpdb;
  $types=array('pool','open_water','running','walking','cycling','hiking','indoor_rowing');
  $this->assertSame($types,SwimLogEvaluation\Workout_Visibility::TYPES);
  $expected="FIND_IN_SET(w.workout_type,'".implode(',',$types)."')";

  $wpdb=new PublicVisibilityFixture(array(PublicVisibilityFixture::row('cycling',12000,'m')));
  $this->assertSame('cycling',SwimLogEvaluation\Workout_Visibility::get_public(501)['workout_type']);
  $single_queries=array_values(array_filter($wpdb->queries,function($query){return false!==strpos($query,'FIND_IN_SET(w.workout_type');}));
  $this->assertCount(1,$single_queries);
  $this->assertStringContainsString($expected,$single_queries[0]);

  $wpdb=new PublicVisibilityFixture(array(PublicVisibilityFixture::row('cycling',12000,'m')));
  $result=SwimLogEvaluation\Workout_Visibility::query_public(42);
  $this->assertSame(1,$result['total']);
  $list_queries=array_values(array_filter($wpdb->queries,function($query){return false!==strpos($query,'FIND_IN_SET(w.workout_type');}));
  $this->assertCount(2,$list_queries,'Count and list SQL must both use the canonical public allowlist.');
  foreach($list_queries as$query)$this->assertStringContainsString($expected,$query);
 }
 public function test_public_land_distance_uses_owner_presentation_preferences(){
  global $wpdb,$swimlog_test_user_meta;$swimlog_test_user_meta[42]['swimlog_unit_preferences']=array('swim_course'=>'m','running'=>'mi','walking'=>'mi','cycling'=>'mi','weight'=>'lb','show_secondary'=>true);
  $wpdb=new PublicVisibilityFixture(array(PublicVisibilityFixture::row('running',5000,'m')));$html=Shortcodes::latest(array('user'=>42,'title'=>'no'));
  $this->assertStringContainsString('3.11 mi (5.00 km)',$html);
  $this->assertStringNotContainsString('5000 m',$html);
 }
}
