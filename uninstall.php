<?php
/**
 * Uninstall cleanup for YouTube Auto Channel Import
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Hardcode keys since plugin constants may not be loaded during uninstall
$option_key = 'yaci_options';
$cron_hook  = 'yaci_cron_import';

// Delete plugin options
delete_option($option_key);

// Clear scheduled cron events
if (function_exists('wp_clear_scheduled_hook')) {
    wp_clear_scheduled_hook($cron_hook);
}

// Note: We intentionally do not remove created posts or their _yaci_video_id meta.
// If needed, a separate admin tool could be provided to bulk-remove imported posts.