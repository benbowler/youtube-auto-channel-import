<?php
/**
 * Plugin Name: YouTube Auto Channel Import
 * Plugin URI: https://example.com/
 * Description: Automatically imports new YouTube videos from specified channels and publishes them as posts **without requiring an API key**.
 * Version: 1.0.0
 * Author: YouTube Auto Channel Import
 * Text Domain: youtube-auto-channel-import
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('YACI_VERSION', '1.0.0');
define('YACI_SLUG', 'youtube-auto-channel-import');
define('YACI_OPTION_KEY', 'yaci_options');
define('YACI_CRON_HOOK', 'yaci_cron_import');
define('YACI_PLUGIN_FILE', __FILE__);
define('YACI_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('YACI_PLUGIN_URL', plugin_dir_url(__FILE__));

function yaci_default_options() {
    return array(
        'channels' => array(), // each: input_url, channel_id, feed_url, added_at (UTC ISO8601), category_id
        'default_author_id' => 0, // 0 => fallback to current user at time of import
        'strip_hashtags' => false,
    );
}

function yaci_get_options() {
    $defaults = yaci_default_options();
    $stored = get_option(YACI_OPTION_KEY, array());
    if (!is_array($stored)) {
        $stored = array();
    }
    // Deep merge simple
    $opts = array_merge($defaults, $stored);
    if (!isset($opts['channels']) || !is_array($opts['channels'])) {
        $opts['channels'] = array();
    }
    if (!isset($opts['default_author_id'])) {
        $opts['default_author_id'] = 0;
    }
    if (!isset($opts['strip_hashtags'])) {
        $opts['strip_hashtags'] = false;
    }
    return $opts;
}

function yaci_update_options($options) {
    if (!is_array($options)) {
        return false;
    }
    $opts = array_merge(yaci_default_options(), $options);
    return update_option(YACI_OPTION_KEY, $opts, false);
}

function yaci_schedule_cron() {
    if (!wp_next_scheduled(YACI_CRON_HOOK)) {
        // Stagger start a bit to avoid exact time matches
        $start = time() + 5 * MINUTE_IN_SECONDS;
        wp_schedule_event($start, 'hourly', YACI_CRON_HOOK);
    }
}

function yaci_clear_cron() {
    $timestamp = wp_next_scheduled(YACI_CRON_HOOK);
    if ($timestamp) {
        wp_unschedule_event($timestamp, YACI_CRON_HOOK);
    }
    wp_clear_scheduled_hook(YACI_CRON_HOOK);
}

register_activation_hook(__FILE__, function () {
    // Initialize options if missing
    $existing = get_option(YACI_OPTION_KEY, null);
    if ($existing === null) {
        $opts = yaci_default_options();
        // Best-effort default author to current user on activation
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $opts['default_author_id'] = $uid > 0 ? $uid : 0;
        add_option(YACI_OPTION_KEY, $opts, '', false);
    }
    yaci_schedule_cron();
});

register_deactivation_hook(__FILE__, function () {
    yaci_clear_cron();
});

add_action('plugins_loaded', function () {
    // Load translations if needed
    load_plugin_textdomain('youtube-auto-channel-import', false, dirname(plugin_basename(__FILE__)) . '/languages/');

    // Includes
    require_once YACI_PLUGIN_DIR . 'includes/ChannelResolver.php';
    require_once YACI_PLUGIN_DIR . 'includes/Importer.php';
    require_once YACI_PLUGIN_DIR . 'includes/Admin.php';

    // Bootstrap
    if (class_exists('YACI_Importer')) {
        $importer = YACI_Importer::instance();
        // Hook cron
        add_action(YACI_CRON_HOOK, array($importer, 'run_scheduled_import'));
        // AJAX/manual import hook via admin page action
        add_action('admin_post_yaci_run_import_now', array($importer, 'run_manual_import'));
    }

    if (is_admin() && class_exists('YACI_Admin')) {
        YACI_Admin::instance();
    }
});