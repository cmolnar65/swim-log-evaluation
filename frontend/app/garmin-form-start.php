<form method="post" action="<?php
if (!defined('ABSPATH')) exit;
 echo esc_url(\SwimLogEvaluation\Frontend\Url::path() . '?action=garmin_write'); ?>" class="settings-form"><input type="hidden" name="operation" value="<?php echo esc_attr($operation); ?>"><input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('standalone_'.$operation)); ?>">
