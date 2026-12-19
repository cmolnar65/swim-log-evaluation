<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in Router::dispatch() method scope; these are local view variables.
if (!defined('ABSPATH')) exit;

use SwimLogEvaluation\Frontend\Sharing;
use SwimLogEvaluation\Frontend\PublicWorkout;
require_once __DIR__.'/PublicWorkout.php';
// This route has no identity-derived owner model, management dispatch or public cache.
header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex, noarchive');
if(!in_array($method,array('GET','HEAD'),true)){http_response_code(405);header('Allow: GET, HEAD');exit('Read-only page.');}
foreach(\SwimLogEvaluation\Frontend\Request::query() as$key=>$value){
    if($key==='public_workout')continue;
    // Social platforms append tracking parameters. They are ignored, never rendered.
    if(!preg_match('/^(fbclid|gclid|dclid|msclkid|igsh|igshid|mibextid|utm_[a-z_]+)$/D',$key)||!is_string($value)||strlen($value)>2048){http_response_code(404);exit('Workout not found.');}
}
$public=Sharing::publicWorkout(\SwimLogEvaluation\Frontend\Request::query()['public_workout']);
if(is_wp_error($public)){http_response_code(404);exit('Workout not found.');}
header('Content-Type: text/html; charset=UTF-8');
if($method!=='HEAD')
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Reviewed HTML renderer escapes all dynamic values.
echo PublicWorkout::render($public,Sharing::url($config['app_origin'],$public['id']));
exit;
