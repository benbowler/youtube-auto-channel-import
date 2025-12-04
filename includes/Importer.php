<?php
if (!defined('ABSPATH')) {
    exit;
}

class YACI_Importer
{
    private static $instance = null;

    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Cron callback: import all channels.
     */
    public function run_scheduled_import()
    {
        try {
            $count = $this->import_all_channels();
            $this->update_last_run_status(true, $count);
        } catch (\Throwable $e) {
            $this->update_last_run_status(false, 0, $e->getMessage());
        }
    }

    /**
     * Manual import trigger via admin-post.
     */
    public function run_manual_import()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to run imports.', 'youtube-importer'));
        }
        check_admin_referer('yaci_run_import');

        try {
            $count = $this->import_all_channels();
            $this->update_last_run_status(true, $count);

            $redirect = add_query_arg(array(
                'page' => 'yaci_settings',
                'yaci_import' => 'done',
                'count' => $count,
            ), admin_url('options-general.php'));
            wp_safe_redirect($redirect);
        } catch (\Throwable $e) {
            $this->update_last_run_status(false, 0, $e->getMessage());
            $redirect = add_query_arg(array(
                'page' => 'yaci_settings',
                'yaci_err' => rawurlencode($e->getMessage()),
            ), admin_url('options-general.php'));
            wp_safe_redirect($redirect);
        }
        exit;
    }

    /**
     * Import all configured channels.
     */
    private function import_all_channels()
    {
        $opts = yaci_get_options();
        $channels = isset($opts['channels']) && is_array($opts['channels']) ? $opts['channels'] : array();
        $total_imported = 0;

        foreach ($channels as $i => $channel) {
            $imported = $this->import_channel($channel, $opts);
            $total_imported += $imported;
        }

        return $total_imported;
    }

    /**
     * Persist last run status for admin display.
     *
     * @param bool $ok
     * @param int $count
     * @param string $error
     * @return void
     */
    private function update_last_run_status($ok, $count, $error = '')
    {
        $opts = yaci_get_options();
        $opts['last_run'] = array(
            'at' => time(),
            'ok' => (bool)$ok,
            'count' => (int)$count,
            'error' => (string)$error,
        );
        yaci_update_options($opts);
    }

    /**
     * Import all new videos for a single channel.
     *
     * @param array $channel
     * @param array $opts
     * @return int Number of posts imported
     */
    private function import_channel($channel, $opts)
    {
        $feed_url = isset($channel['feed_url']) ? $channel['feed_url'] : '';
        $added_at = isset($channel['added_at']) ? $channel['added_at'] : 0;
        $import_from = isset($channel['import_from']) ? $channel['import_from'] : 0;
        $category_id = isset($channel['category_id']) ? (int)$channel['category_id'] : 0;
        $channel_id = isset($channel['channel_id']) ? $channel['channel_id'] : '';

        if (empty($feed_url)) {
            return 0;
        }

        // Determine the lower bound for imports: prefer per-channel import_from, fallback to added_at
        $since_source = $import_from ? $import_from : $added_at;
        $since_ts = $this->normalize_timestamp($since_source);

        $response = wp_remote_get($feed_url, array(
            'timeout' => 20,
            'redirection' => 5,
            'headers' => array(
                'User-Agent' => 'YACI/1.0 (+https://wordpress.org/; YouTube Auto Channel Import)',
            ),
        ));

        if (is_wp_error($response)) {
            return 0;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return 0;
        }

        $body = wp_remote_retrieve_body($response);
        if (!is_string($body) || $body === '') {
            return 0;
        }

        $xml = @simplexml_load_string($body);
        if ($xml === false) {
            return 0;
        }

        // Register common namespaces
        $xml->registerXPathNamespace('yt', 'http://www.youtube.com/xml/schemas/2015');
        $xml->registerXPathNamespace('media', 'http://search.yahoo.com/mrss/');

        $entries = isset($xml->entry) ? $xml->entry : array();
        $count = 0;

        foreach ($entries as $entry) {
            $published = (string)$entry->published;
            $published_ts = $this->normalize_timestamp($published);

            // Only import videos on/after import_from (or added_at fallback)
            if ($published_ts !== null && $since_ts !== null && $published_ts < $since_ts) {
                continue;
            }

            $video_id = $this->extract_video_id($entry);
            if (!$video_id) {
                continue;
            }

            // Dedupe via post meta _yaci_video_id
            if ($this->video_already_imported($video_id)) {
                continue;
            }

            $title = (string)$entry->title;

            // Extract media group
            $media = $entry->children('http://search.yahoo.com/mrss/');
            $description = '';
            $thumbnail_url = '';
            $is_portrait = false;
            $thumb_w = 0;
            $thumb_h = 0;
            if (isset($media->group)) {
                if (isset($media->group->description)) {
                    $description = (string)$media->group->description;
                }
                if (isset($media->group->thumbnail)) {
                    // Pick the first thumbnail
                    $tn = $media->group->thumbnail;
                    if (isset($tn[0]['url'])) {
                        $thumbnail_url = (string)$tn[0]['url'];
                    }
                    if (isset($tn[0]['width'])) {
                        $thumb_w = (int)$tn[0]['width'];
                    }
                    if (isset($tn[0]['height'])) {
                        $thumb_h = (int)$tn[0]['height'];
                    }
                }
            }
            if ($thumb_w > 0 && $thumb_h > 0 && $thumb_h > $thumb_w) {
                $is_portrait = true;
            }

            // Always use maxresdefault for best quality (1280x720), ignoring the low-res feed thumbnail
            if ($video_id) {
                $thumbnail_url = sprintf('https://i.ytimg.com/vi/%s/maxresdefault.jpg', rawurlencode($video_id));
            }

            // Build watch URL
            $watch_url = 'https://www.youtube.com/watch?v=' . rawurlencode($video_id);

            // Hashtag handling
            $strip = !empty($opts['strip_hashtags']);
            list($clean_title, $tags) = $this->strip_hashtags_and_collect_tags($title, $strip);

            $author_id = $this->determine_author_id($opts);

            $postarr = array(
                'post_type'     => 'post',
                'post_status'   => 'publish',
                'post_author'   => $author_id,
                'post_title'    => $clean_title,
                'post_content'  => $this->compose_post_content($video_id, $description, $is_portrait),
                'post_date_gmt' => $published_ts ? gmdate('Y-m-d H:i:s', (int) $published_ts) : current_time('mysql', true),
                'post_date'     => $published_ts ? get_date_from_gmt(gmdate('Y-m-d H:i:s', (int) $published_ts), 'Y-m-d H:i:s') : current_time('mysql', false),
            );

            if ($category_id > 0) {
                $postarr['post_category'] = array($category_id);
            }

            $post_id = wp_insert_post($postarr, true);
            if (is_wp_error($post_id) || !$post_id) {
                continue;
            }

            // Set video id meta and channel id meta (for per-channel stats)
            add_post_meta($post_id, '_yaci_video_id', $video_id, true);
            if ($channel_id !== '') {
                add_post_meta($post_id, '_yaci_channel_id', $channel_id, true);
            }

            // Set tags if any
            if ($strip && !empty($tags)) {
                wp_set_post_terms($post_id, $tags, 'post_tag', true);
            }

            // Sideload thumbnail as featured image
            if (!empty($thumbnail_url)) {
                $this->maybe_set_featured_image($post_id, $thumbnail_url, $clean_title);
            }

            $count++;
        }

        return $count;
    }

    private function normalize_timestamp($value)
    {
        if ($value === null) {
            return null;
        }
        if (is_numeric($value)) {
            $v = (int)$value;
            return $v > 0 ? $v : null;
        }
        if (is_string($value) && $value !== '') {
            $ts = strtotime($value);
            return $ts !== false ? $ts : null;
        }
        return null;
    }

    private function extract_video_id($entry)
    {
        // Prefer yt:videoId
        $yt = $entry->children('http://www.youtube.com/xml/schemas/2015');
        if (isset($yt->videoId) && (string)$yt->videoId !== '') {
            return (string)$yt->videoId;
        }

        // Fallback: parse link href
        if (isset($entry->link)) {
            foreach ($entry->link as $lnk) {
                $rel = isset($lnk['rel']) ? (string)$lnk['rel'] : '';
                $href = isset($lnk['href']) ? (string)$lnk['href'] : '';
                if ($href && ($rel === 'alternate' || $rel === '')) {
                    $parts = wp_parse_url($href);
                    if (isset($parts['query'])) {
                        parse_str($parts['query'], $q);
                        if (!empty($q['v'])) {
                            return (string)$q['v'];
                        }
                    }
                }
            }
        }

        return null;
    }

    private function video_already_imported($video_id)
    {
        $existing = get_posts(array(
            'post_type'      => 'post',
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'meta_key'       => '_yaci_video_id',
            'meta_value'     => $video_id,
            'no_found_rows'  => true,
            'meta_compare'   => '=',
        ));
        return !empty($existing);
    }

    private function compose_post_content($video_id, $description, $is_portrait)
    {
        // Build YouTube watch URL for embed block
        $watch_url = 'https://www.youtube.com/watch?v=' . rawurlencode($video_id);

        // Use appropriate aspect ratio class for portrait (Shorts) vs landscape videos
        $aspect_class = $is_portrait ? 'wp-embed-aspect-9-16' : 'wp-embed-aspect-16-9';

        // Build WordPress YouTube Embed block
        $block_attrs = wp_json_encode(array(
            'url'              => $watch_url,
            'type'             => 'video',
            'providerNameSlug' => 'youtube',
            'responsive'       => true,
            'className'        => $aspect_class . ' wp-has-aspect-ratio',
        ));

        $embed_block = '<!-- wp:embed ' . $block_attrs . ' -->' . "\n"
            . '<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube ' . esc_attr($aspect_class) . ' wp-has-aspect-ratio">'
            . '<div class="wp-block-embed__wrapper">' . "\n"
            . esc_url($watch_url) . "\n"
            . '</div></figure>' . "\n"
            . '<!-- /wp:embed -->';

        $content = $embed_block;

        // Add description as paragraph blocks if present
        if (!empty(trim($description))) {
            $paragraphs = preg_split('/\n{2,}/', trim($description));
            foreach ($paragraphs as $para) {
                $para = trim($para);
                if (!empty($para)) {
                    $content .= "\n\n" . '<!-- wp:paragraph -->' . "\n"
                        . '<p>' . esc_html($para) . '</p>' . "\n"
                        . '<!-- /wp:paragraph -->';
                }
            }
        }

        return $content;
    }

    private function strip_hashtags_and_collect_tags($title, $strip)
    {
        $clean = $title;
        $tags = array();

        if (!$strip) {
            return array($clean, $tags);
        }

        // Match hashtags with unicode letters/numbers/underscore/hyphen
        $pattern = '/(^|\s)#([\p{L}\p{N}_-]+)/u';
        if (preg_match_all($pattern, $title, $m)) {
            foreach ($m[2] as $tag) {
                $t = trim($tag);
                if ($t !== '') {
                    $tags[] = $t;
                }
            }
        }
        // Remove the hashtags from title
        $clean = trim(preg_replace($pattern, ' ', $title));
        // Collapse multiple spaces
        $clean = preg_replace('/\s{2,}/', ' ', $clean);

        return array($clean, array_values(array_unique($tags)));
    }

    private function determine_author_id($opts)
    {
        $author = isset($opts['default_author_id']) ? (int)$opts['default_author_id'] : 0;
        if ($author > 0) {
            return $author;
        }
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($uid > 0) {
            return $uid;
        }
        // Fallback: first administrator or user ID 1
        $admins = get_users(array(
            'role' => 'administrator',
            'number' => 1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'fields' => 'ID',
        ));
        if (!empty($admins)) {
            return (int)$admins[0];
        }
        return 1;
    }

    private function maybe_set_featured_image($post_id, $image_url, $title)
    {
        if (has_post_thumbnail($post_id)) {
            return;
        }
        // Ensure media functions are available in cron/frontend contexts
        if (!function_exists('media_sideload_image')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }

        // Try the provided URL first (maxresdefault), then fall back to lower resolutions
        $urls_to_try = array($image_url);

        // If this is a YouTube thumbnail URL, add fallbacks for lower resolutions
        if (preg_match('#https?://i\.ytimg\.com/vi/([^/]+)/maxresdefault\.jpg#', $image_url, $matches)) {
            $video_id = $matches[1];
            $urls_to_try[] = sprintf('https://i.ytimg.com/vi/%s/sddefault.jpg', $video_id);     // 640x480
            $urls_to_try[] = sprintf('https://i.ytimg.com/vi/%s/hqdefault.jpg', $video_id);     // 480x360
        }

        foreach ($urls_to_try as $url) {
            // Check if the thumbnail exists before attempting to sideload
            $response = wp_remote_head($url, array('timeout' => 5));
            if (is_wp_error($response)) {
                continue;
            }
            $code = wp_remote_retrieve_response_code($response);
            if ($code !== 200) {
                continue;
            }

            // Use core helper to sideload and get attachment ID
            $attach_id = media_sideload_image($url, $post_id, $title, 'id');
            if (!is_wp_error($attach_id) && $attach_id) {
                set_post_thumbnail($post_id, (int)$attach_id);
                return;
            }
        }
    }
}