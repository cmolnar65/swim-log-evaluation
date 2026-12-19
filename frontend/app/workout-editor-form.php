<form method="post" action="<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included in Router::dispatch() method scope; these are local view variables.
if (!defined('ABSPATH')) exit;
 echo esc_url(\SwimLogEvaluation\Frontend\Url::path().'?action=workout_write&workout_id='.(int)$editorItem['workout']->id); ?>" class="settings-form workout-edit-form" <?php if($operation==='metadata')echo 'enctype="multipart/form-data"'; ?>>
<?php foreach(array('workout_id'=>(string)$editorItem['workout']->id,'operation'=>$operation,'nonce'=>wp_create_nonce('standalone_workout_'.$operation.'_'.$editorItem['workout']->id),'revision'=>$editorItem['revision'])as$key=>$value): ?><input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>"><?php endforeach; ?>
