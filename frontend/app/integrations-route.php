<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in Router::dispatch() method scope; these are local view variables.
if (!defined('ABSPATH')) exit;

use SwimLogEvaluation\Frontend\Integrations as I;
require_once __DIR__.'/Integrations.php';
if(!$owner){http_response_code(401);exit('Sign in to manage integrations.');}
$screen='integrations';$returnUrl=\SwimLogEvaluation\Frontend\Url::path().'?screen=integrations';$integrationOutcome=null;$integrationError=null;$integrationView=null;
if($action==='integrations_write'){
    if($method!=='POST'){http_response_code(405);header('Allow: POST');exit('POST required.');}
    $integrationOutcome=I::submit($owner,\SwimLogEvaluation\Frontend\Request::form(),\SwimLogEvaluation\Frontend\Request::origin(),$config['app_origin']);
    if(is_wp_error($integrationOutcome)){$integrationError=$integrationOutcome;$integrationOutcome=null;http_response_code((int)($integrationError->get_error_data()['status']??422));}
    elseif(isset($integrationOutcome['redirect'])){header('Location: '.$integrationOutcome['redirect'],true,303);exit;}
}
$integrationView=I::view($owner);
if(is_wp_error($integrationView)){http_response_code((int)($integrationView->get_error_data()['status']??403));exit(esc_html($integrationView->get_error_message()));}
$signedIn=true;
require __DIR__.'/home.php';
exit;
