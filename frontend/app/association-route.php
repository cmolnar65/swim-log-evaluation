<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in Router::dispatch() method scope; these are local view variables.
if (!defined('ABSPATH')) exit;

if($method!=='POST'){header('Allow: POST');http_response_code(405);exit('POST required.');}
if(!$owner){http_response_code(401);exit('Sign in again before changing an association.');}
if(($action==='plan_delete')!==((\SwimLogEvaluation\Frontend\Request::form()['operation']??null)==='delete')){http_response_code(400);exit('Choose a valid operation.');}
require_once __DIR__.'/WorkoutAssociations.php';
$out=\SwimLogEvaluation\Frontend\WorkoutAssociations::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
if(is_wp_error($out)){http_response_code((int)($out->get_error_data()['status']??400));exit(esc_html($out->get_error_message()));}
header('Location: '.$config['app_origin'].$out['url'],true,303);exit;
