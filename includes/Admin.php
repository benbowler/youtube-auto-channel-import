<?php
if (!defined('ABSPATH')) {
    exit;
}

class YACI_Admin
{
    private static $instance = null;

    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_notices', [$this, 'maybe_admin_notices']);

        // Form handlers
        add_action('admin_post_yaci_add_channel', [$this, 'handle_add_channel']);
        add_action('admin_post_yaci_update_channel', [$this, 'handle_update_channel']);
        add_action('admin_post_yaci_remove_channel', [$this, 'handle_remove_channel']);
        add_action('admin_post_yaci_save_settings', [$this, 'handle_save_settings']);
    }

    public function register_menu()
    {
        add_options_page(
            __('YouTube Auto Channel Import', 'youtube-auto-channel-import'),
            __('YouTube Auto Channel Import', 'youtube-auto-channel-import'),
            'manage_options',
            'yaci_settings',
            [$this, 'render_settings_page']
        );
    }

    public function render_settings_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have permission to access this page.', 'youtube-auto-channel-import'));
        }

        $opts = yaci_get_options();
        $channels = isset($opts['channels']) && is_array($opts['channels']) ? $opts['channels'] : [];
        $default_author_id = isset($opts['default_author_id']) ? (int)$opts['default_author_id'] : 0;
        $strip_hashtags = !empty($opts['strip_hashtags']);

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('YouTube Auto Channel Import', 'youtube-auto-channel-import'); ?></h1>

            <?php $this->render_status_box(); ?>
            <?php $this->render_manual_run_box(); ?>

            <h2><?php esc_html_e('Add Channel', 'youtube-auto-channel-import'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('yaci_add_channel'); ?>
                <input type="hidden" name="action" value="yaci_add_channel" />
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row">
                            <label for="yaci_channel_id"><?php esc_html_e('Channel ID', 'youtube-auto-channel-import'); ?></label>
                        </th>
                        <td>
                            <input type="text" class="regular-text" id="yaci_channel_id" name="channel_id" placeholder="UCxxxxxxxxxxxxxxxxxxxxxx" required pattern="^UC[0-9A-Za-z_-]+$" />
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: 1: URL to YouTube account advanced page */
                                    esc_html__('Find your Channel ID at %s. Paste the ID starting with "UC".', 'youtube-auto-channel-import'),
                                    '<a href="' . esc_url('https://www.youtube.com/account_advanced') . '" target="_blank" rel="noopener noreferrer">youtube.com/account_advanced</a>'
                                );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="yaci_add_category"><?php esc_html_e('Assign Category (optional)', 'youtube-auto-channel-import'); ?></label>
                        </th>
                        <td>
                            <?php $this->render_category_dropdown('add_category_id', 0, ['id' => 'yaci_add_category']); ?>
                            <p class="description"><?php esc_html_e('You can change per-channel category anytime below.', 'youtube-auto-channel-import'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="yaci_import_from"><?php esc_html_e('Import From (optional)', 'youtube-auto-channel-import'); ?></label>
                        </th>
                        <td>
                            <input type="date" id="yaci_import_from" name="import_from" />
                            <p class="description"><?php esc_html_e('Only import videos published on or after this date. If left empty, defaults to the date you add this channel.', 'youtube-auto-channel-import'); ?></p>
                        </td>
                    </tr>
                    </tbody>
                </table>
                <?php submit_button(__('Add Channel', 'youtube-auto-channel-import')); ?>
            </form>

            <hr/>

            <h2><?php esc_html_e('Channels', 'youtube-auto-channel-import'); ?></h2>
            <?php if (empty($channels)) : ?>
                <p><?php esc_html_e('No channels added yet.', 'youtube-auto-channel-import'); ?></p>
            <?php else: ?>
                <table class="widefat striped">
                    <thead>
                    <tr>
                        <th><?php esc_html_e('Channel URL', 'youtube-auto-channel-import'); ?></th>
                        <th><?php esc_html_e('Channel ID', 'youtube-auto-channel-import'); ?></th>
                        <th><?php esc_html_e('Feed URL', 'youtube-auto-channel-import'); ?></th>
                        <th><?php esc_html_e('Imported', 'youtube-auto-channel-import'); ?></th>
                        <th><?php esc_html_e('Added At', 'youtube-auto-channel-import'); ?></th>
                        <th><?php esc_html_e('Category / Import From', 'youtube-auto-channel-import'); ?></th>
                        <th><?php esc_html_e('Actions', 'youtube-auto-channel-import'); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($channels as $ch): ?>
                        <?php
                        $input_url = isset($ch['input_url']) ? $ch['input_url'] : '';
                        $channel_id = isset($ch['channel_id']) ? $ch['channel_id'] : '';
                        $feed_url = isset($ch['feed_url']) ? $ch['feed_url'] : '';
                        $added_at = isset($ch['added_at']) ? $ch['added_at'] : 0;
                        $category_id = isset($ch['category_id']) ? (int)$ch['category_id'] : 0;

                        // Import from: default to added_at for backward compatibility
                        $import_from_ts = isset($ch['import_from']) ? (int)$ch['import_from'] : (is_numeric($added_at) ? (int)$added_at : (int) strtotime($added_at));
                        $added_str = $added_at ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), is_numeric($added_at) ? (int)$added_at : strtotime($added_at)) : '-';
                        $import_from_value = $import_from_ts ? date_i18n('Y-m-d', $import_from_ts) : '';
                        ?>
                        <tr>
                            <td>
                                <?php if ($input_url): ?>
                                    <a href="<?php echo esc_url($input_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($input_url); ?></a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><code><?php echo esc_html($channel_id ?: '-'); ?></code></td>
                            <td>
                                <?php if ($feed_url): ?>
                                    <a href="<?php echo esc_url($feed_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($feed_url); ?></a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( number_format_i18n( (int) $this->get_import_count_for_channel($channel_id) ) ); ?></td>
                            <td><?php echo esc_html($added_str); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                                    <?php wp_nonce_field('yaci_update_channel'); ?>
                                    <input type="hidden" name="action" value="yaci_update_channel" />
                                    <input type="hidden" name="channel_id" value="<?php echo esc_attr($channel_id); ?>" />

                                    <div>
                                        <label style="display:block; font-weight:600; margin-bottom:2px;"><?php esc_html_e('Category', 'youtube-auto-channel-import'); ?></label>
                                        <?php $this->render_category_dropdown('category_id', $category_id); ?>
                                    </div>

                                    <div>
                                        <label for="yaci_import_from_<?php echo esc_attr($channel_id); ?>" style="display:block; font-weight:600; margin-bottom:2px;"><?php esc_html_e('Import From', 'youtube-auto-channel-import'); ?></label>
                                        <input type="date" id="yaci_import_from_<?php echo esc_attr($channel_id); ?>" name="import_from" value="<?php echo esc_attr($import_from_value); ?>" />
                                    </div>

                                    <?php submit_button(__('Update', 'youtube-auto-channel-import'), 'secondary', 'submit', false); ?>
                                </form>
                            </td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('<?php echo esc_js(__('Remove this channel?', 'youtube-auto-channel-import')); ?>');">
                                    <?php wp_nonce_field('yaci_remove_channel'); ?>
                                    <input type="hidden" name="action" value="yaci_remove_channel" />
                                    <input type="hidden" name="channel_id" value="<?php echo esc_attr($channel_id); ?>" />
                                    <?php submit_button(__('Remove', 'youtube-auto-channel-import'), 'delete', 'submit', false); ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <hr/>

            <h2><?php esc_html_e('Global Settings', 'youtube-auto-channel-import'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('yaci_save_settings'); ?>
                <input type="hidden" name="action" value="yaci_save_settings" />
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row">
                            <label for="yaci_default_author"><?php esc_html_e('Default Author', 'youtube-auto-channel-import'); ?></label>
                        </th>
                        <td>
                            <?php $this->render_author_dropdown('default_author_id', $default_author_id, ['id' => 'yaci_default_author']); ?>
                            <p class="description"><?php esc_html_e('If set to "Current user (default)", the importer will attribute posts to the user running the import.', 'youtube-auto-channel-import'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="yaci_strip_hashtags"><?php esc_html_e('Strip hashtags to post tags', 'youtube-auto-channel-import'); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" id="yaci_strip_hashtags" name="strip_hashtags" value="1" <?php checked($strip_hashtags, true); ?> />
                                <?php esc_html_e('Remove #hashtags from titles and save them as post tags', 'youtube-auto-channel-import'); ?>
                            </label>
                        </td>
                    </tr>
                    </tbody>
                </table>
                <?php submit_button(__('Save Settings', 'youtube-auto-channel-import')); ?>
            </form>
        </div>
        <?php
    }

    private function render_manual_run_box()
    {
        ?>
        <div class="notice inline notice-info" style="padding: 12px; margin-top:10px; margin-bottom:20px;">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex; gap:12px; align-items:center;">
                <?php wp_nonce_field('yaci_run_import'); ?>
                <input type="hidden" name="action" value="yaci_run_import_now" />
                <strong><?php esc_html_e('Manual Import', 'youtube-auto-channel-import'); ?></strong>
                <span><?php esc_html_e('Run the importer immediately (otherwise runs hourly via WP-Cron).', 'youtube-auto-channel-import'); ?></span>
                <?php submit_button(__('Run Now', 'youtube-auto-channel-import'), 'primary', 'submit', false); ?>
            </form>
        </div>
        <?php
    }

    private function render_status_box()
    {
        $opts = yaci_get_options();
        $last = isset($opts['last_run']) ? $opts['last_run'] : null;

        if (!$last || !is_array($last) || empty($last['at'])) {
            echo '<div class="notice inline notice-warning" style="padding:12px;margin:10px 0 20px;"><p>' . esc_html__('No import runs recorded yet.', 'youtube-auto-channel-import') . '</p></div>';
            return;
        }

        $ts    = isset($last['at']) ? (int) $last['at'] : time();
        $ok    = !empty($last['ok']);
        $count = isset($last['count']) ? (int) $last['count'] : 0;
        $error = isset($last['error']) ? (string) $last['error'] : '';
        $when  = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts);

        if ($ok) {
            $msg_count = sprintf(_n('%d post imported.', '%d posts imported.', $count, 'youtube-auto-channel-import'), $count);
            $msg = sprintf(
                /* translators: 1: datetime, 2: count sentence */
                __('Last run succeeded at %1$s. %2$s', 'youtube-auto-channel-import'),
                $when,
                $msg_count
            );
            echo '<div class="notice inline notice-success" style="padding:12px;margin:10px 0 20px;"><p>' . esc_html($msg) . '</p></div>';
        } else {
            $msg = sprintf(__('Last run failed at %s.', 'youtube-auto-channel-import'), $when);
            $err = $error !== '' ? ' ' . sprintf(__('Error: %s', 'youtube-auto-channel-import'), $error) : '';
            echo '<div class="notice inline notice-error" style="padding:12px;margin:10px 0 20px;"><p>' . esc_html($msg . $err) . '</p></div>';
        }
    }

    public function maybe_admin_notices()
    {
        if (!isset($_GET['page']) || $_GET['page'] !== 'yaci_settings') {
            return;
        }

        $this->maybe_notice('yaci_added', __('Channel added.', 'youtube-auto-channel-import'));
        $this->maybe_notice('yaci_exists', __('Channel already exists.', 'youtube-auto-channel-import'));
        $this->maybe_notice('yaci_removed', __('Channel removed.', 'youtube-auto-channel-import'));
        $this->maybe_notice('yaci_updated', __('Channel updated.', 'youtube-auto-channel-import'));
        $this->maybe_notice('yaci_saved', __('Settings saved.', 'youtube-auto-channel-import'));

        if (isset($_GET['yaci_import']) && $_GET['yaci_import'] === 'done') {
            $count = isset($_GET['count']) ? intval($_GET['count']) : 0;
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                esc_html(sprintf(_n('%d post imported.', '%d posts imported.', $count, 'youtube-auto-channel-import'), $count))
            );
        }

        if (isset($_GET['yaci_err'])) {
            $msg = sanitize_text_field(wp_unslash($_GET['yaci_err']));
            printf('<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html($msg));
        }
    }

    private function maybe_notice($param, $message)
    {
        if (isset($_GET[$param])) {
            printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html($message));
        }
    }

    public function handle_add_channel()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions.', 'youtube-auto-channel-import'));
        }
        check_admin_referer('yaci_add_channel');

        $channel_id = isset($_POST['channel_id']) ? sanitize_text_field(wp_unslash($_POST['channel_id'])) : '';
        $category_id = isset($_POST['add_category_id']) ? absint($_POST['add_category_id']) : 0;
        $import_from_raw = isset($_POST['import_from']) ? sanitize_text_field(wp_unslash($_POST['import_from'])) : '';

        if ($channel_id === '' || !preg_match('/^UC[0-9A-Za-z_-]+$/', $channel_id)) {
            $this->redirect_settings(['yaci_err' => rawurlencode(__('Please provide a valid Channel ID starting with "UC".', 'youtube-auto-channel-import'))]);
        }

        // Compute feed URL directly from channel id; also store a canonical channel URL for display
        $feed_url = YACI_ChannelResolver::build_feed_url($channel_id);
        $input_url = 'https://www.youtube.com/channel/' . $channel_id;

        $opts = yaci_get_options();
        $channels = isset($opts['channels']) && is_array($opts['channels']) ? $opts['channels'] : [];

        // Check duplicates by channel_id
        foreach ($channels as $ch) {
            if (isset($ch['channel_id']) && $ch['channel_id'] === $channel_id) {
                $this->redirect_settings(['yaci_exists' => 1]);
            }
        }

        $now = time();
        $import_from_ts = $this->parse_date_to_ts($import_from_raw);
        if (!$import_from_ts) {
            // default behavior: only import new videos after add time
            $import_from_ts = $now;
        }

        $channels[] = [
            'input_url'   => $input_url,
            'channel_id'  => $channel_id,
            'feed_url'    => $feed_url,
            'added_at'    => $now,
            'category_id' => $category_id,
            'import_from' => $import_from_ts,
        ];

        $opts['channels'] = $channels;
        yaci_update_options($opts);

        $this->redirect_settings(['yaci_added' => 1]);
    }

    public function handle_update_channel()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions.', 'youtube-auto-channel-import'));
        }
        check_admin_referer('yaci_update_channel');

        $channel_id = isset($_POST['channel_id']) ? sanitize_text_field(wp_unslash($_POST['channel_id'])) : '';
        $category_id = isset($_POST['category_id']) ? absint($_POST['category_id']) : 0;
        $import_from_raw = isset($_POST['import_from']) ? sanitize_text_field(wp_unslash($_POST['import_from'])) : '';

        if ($channel_id === '') {
            $this->redirect_settings(['yaci_err' => rawurlencode(__('Missing channel ID.', 'youtube-auto-channel-import'))]);
        }

        $opts = yaci_get_options();
        $channels = isset($opts['channels']) && is_array($opts['channels']) ? $opts['channels'] : [];
        $updated = false;

        $import_from_ts = $this->parse_date_to_ts($import_from_raw);

        foreach ($channels as $i => $ch) {
            if (isset($ch['channel_id']) && $ch['channel_id'] === $channel_id) {
                $channels[$i]['category_id'] = $category_id;
                if ($import_from_ts) {
                    $channels[$i]['import_from'] = $import_from_ts;
                } elseif (!isset($channels[$i]['import_from'])) {
                    // Keep backward compatibility default if not set
                    $channels[$i]['import_from'] = isset($ch['added_at']) ? (int)$ch['added_at'] : time();
                }
                $updated = true;
                break;
            }
        }

        if ($updated) {
            $opts['channels'] = $channels;
            yaci_update_options($opts);
            $this->redirect_settings(['yaci_updated' => 1]);
        } else {
            $this->redirect_settings(['yaci_err' => rawurlencode(__('Channel not found.', 'youtube-auto-channel-import'))]);
        }
    }

    public function handle_remove_channel()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions.', 'youtube-auto-channel-import'));
        }
        check_admin_referer('yaci_remove_channel');

        $channel_id = isset($_POST['channel_id']) ? sanitize_text_field(wp_unslash($_POST['channel_id'])) : '';

        if ($channel_id === '') {
            $this->redirect_settings(['yaci_err' => rawurlencode(__('Missing channel ID.', 'youtube-auto-channel-import'))]);
        }

        $opts = yaci_get_options();
        $channels = isset($opts['channels']) && is_array($opts['channels']) ? $opts['channels'] : [];
        $new = [];
        $removed = false;

        foreach ($channels as $ch) {
            if (isset($ch['channel_id']) && $ch['channel_id'] === $channel_id) {
                $removed = true;
                continue;
            }
            $new[] = $ch;
        }

        if ($removed) {
            $opts['channels'] = $new;
            yaci_update_options($opts);
            $this->redirect_settings(['yaci_removed' => 1]);
        } else {
            $this->redirect_settings(['yaci_err' => rawurlencode(__('Channel not found.', 'youtube-auto-channel-import'))]);
        }
    }

    public function handle_save_settings()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions.', 'youtube-auto-channel-import'));
        }
        check_admin_referer('yaci_save_settings');

        $default_author_id = isset($_POST['default_author_id']) ? absint($_POST['default_author_id']) : 0;
        $strip_hashtags = !empty($_POST['strip_hashtags']) ? true : false;

        $opts = yaci_get_options();
        $opts['default_author_id'] = $default_author_id;
        $opts['strip_hashtags'] = $strip_hashtags;

        yaci_update_options($opts);

        $this->redirect_settings(['yaci_saved' => 1]);
    }

    private function render_category_dropdown($name, $selected = 0, $attrs = [])
    {
        $attr_html = '';
        foreach ($attrs as $k => $v) {
            $attr_html .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
        }

        $args = [
            'show_option_none' => __('— None —', 'youtube-auto-channel-import'),
            'option_none_value' => '0',
            'hide_empty' => false,
            'hierarchical' => true,
            'name' => $name,
            'orderby' => 'name',
            'selected' => $selected,
            'echo' => 0,
            'id' => isset($attrs['id']) ? $attrs['id'] : '',
        ];
        $dropdown = wp_dropdown_categories($args);
        // Inject additional attributes if provided
        if (!empty($attr_html)) {
            $dropdown = preg_replace('#<select#', '<select' . $attr_html, $dropdown, 1);
        }
        echo $dropdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    private function render_author_dropdown($name, $selected = 0, $attrs = [])
    {
        $users = get_users([
            'fields' => ['ID', 'display_name'],
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 999,
        ]);

        $attr_html = '';
        foreach ($attrs as $k => $v) {
            $attr_html .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
        }

        echo '<select name="' . esc_attr($name) . '"' . $attr_html . '>';
        echo '<option value="0"' . selected($selected, 0, false) . '>' . esc_html__('Current user (default)', 'youtube-auto-channel-import') . '</option>';
        foreach ($users as $u) {
            $id = (int)$u->ID;
            $label = $u->display_name . ' (#' . $id . ')';
            echo '<option value="' . esc_attr($id) . '"' . selected($selected, $id, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    private function get_import_count_for_channel($channel_id)
    {
        $channel_id = trim((string)$channel_id);
        if ($channel_id === '') {
            return 0;
        }
        $q = new WP_Query(array(
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'meta_key'            => '_yaci_channel_id',
            'meta_value'          => $channel_id,
            'fields'              => 'ids',
            'posts_per_page'      => 1,
            'no_found_rows'       => false,
            'ignore_sticky_posts' => true,
        ));
        return isset($q->found_posts) ? (int) $q->found_posts : 0;
    }

    private function redirect_settings(array $params = [])
    {
        $url = add_query_arg(array_merge(['page' => 'yaci_settings'], $params), admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }

    /**
     * Parse a yyyy-mm-dd date string into a timestamp at 00:00:00 local time.
     *
     * @param string $date
     * @return int|null
     */
    private function parse_date_to_ts($date)
    {
        $date = trim((string)$date);
        if ($date === '') {
            return null;
        }
        // Normalize to midnight local time
        $ts = strtotime($date . ' 00:00:00');
        if ($ts === false) {
            return null;
        }
        return (int)$ts;
    }
}