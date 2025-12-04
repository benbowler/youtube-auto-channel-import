<?php
if (!defined('ABSPATH')) {
    exit;
}

class YACI_ChannelResolver
{
    /**
     * Resolve a pasted YouTube channel URL (handle, vanity, /channel/UC..., /user/...)
     * into a channel_id and feed_url.
     *
     * @param string $input_url
     * @return array|\WP_Error ['channel_id' => 'UC...', 'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=...']
     */
    public static function resolve($input_url)
    {
        $url = trim((string)$input_url);

        if ($url === '') {
            return new \WP_Error('yaci_empty_url', esc_html__('Empty URL provided', 'youtube-importer'));
        }

        // Ensure scheme
        if (strpos($url, 'http') !== 0) {
            $url = 'https://' . ltrim($url, '/');
        }

        // Quick extraction from /channel/UC...
        $cid = self::extract_channel_id_from_url_path($url);
        if (!$cid) {
            // Fetch HTML and parse for channelId hints
            $response = self::fetch_channel_page($url);
            if (is_wp_error($response)) {
                return $response;
            }
            $html = wp_remote_retrieve_body($response);
            $cid = self::extract_channel_id_from_html($html);
        }

        if (!$cid) {
            return new \WP_Error('yaci_channel_not_found', esc_html__('Unable to resolve channel ID from the provided URL.', 'youtube-importer'));
        }

        $feed_url = self::build_feed_url($cid);

        return array(
            'channel_id' => $cid,
            'feed_url'   => $feed_url,
        );
    }

    /**
     * Try to extract channel id directly from known URL patterns.
     */
    protected static function extract_channel_id_from_url_path($url)
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['path'])) {
            return null;
        }
        $path = $parts['path'];

        // Pattern: /channel/UCxxxxxxxxxxxxxxxx
        if (preg_match('#/channel/(UC[0-9A-Za-z_-]+)#', $path, $m)) {
            return $m[1];
        }

        // Other patterns (handle/user) need HTML lookup, return null here
        return null;
    }

    /**
     * Fetch the YouTube channel page HTML.
     */
    protected static function fetch_channel_page($url)
    {
        $args = array(
            'timeout' => 15,
            'redirection' => 5,
            'headers' => array(
                'User-Agent' => 'YACI/1.0 (+https://wordpress.org/; YouTube Auto Channel Import)',
            ),
        );
        $response = wp_remote_get($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            /* translators: %d: HTTP response code */
            return new \WP_Error('yaci_http_error', sprintf(esc_html__('Failed to fetch channel page (HTTP %d)', 'youtube-importer'), (int)$code));
        }
        return $response;
    }

    /**
     * Extract a UC... channel id from HTML via multiple strategies.
     */
    protected static function extract_channel_id_from_html($html)
    {
        if (!is_string($html) || $html === '') {
            return null;
        }

        // 1) rel="canonical" href="https://www.youtube.com/channel/UC..."
        if (preg_match('#<link[^>]+rel=["\']canonical["\'][^>]+href=["\']https?://www\.youtube\.com/channel/(UC[0-9A-Za-z_-]+)["\']#i', $html, $m)) {
            return $m[1];
        }

        // 2) JSON data "channelId":"UC..."
        if (preg_match('#"channelId"\s*:\s*"(?P<id>UC[0-9A-Za-z_-]+)"#', $html, $m)) {
            return $m['id'];
        }

        // 3) itemprop="channelId" content="UC..."
        if (preg_match('#itemprop=["\']channelId["\']\s+content=["\'](UC[0-9A-Za-z_-]+)["\']#i', $html, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Build the standard YouTube feed URL for a channel.
     */
    public static function build_feed_url($channel_id)
    {
        return sprintf('https://www.youtube.com/feeds/videos.xml?channel_id=%s', rawurlencode($channel_id));
    }
}