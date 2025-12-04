=== YouTube Auto Channel Import ===
Contributors: benbowler
Donate link: https://benbowler.com.com/
Tags: youtube, videos, import, auto publish, rss, embed, channel
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Automatically import new YouTube videos from specified channel IDs and publish them as posts with responsive embeds.

== Description ==
YouTube Auto Channel Import automatically imports new videos from one or more YouTube channels and publishes them as WordPress posts — **no YouTube API key required** as it uses the public channel RSS feeds.

Key capabilities:
- Add channels by Channel ID (UC…)
- Per-channel “Import From” date to selectively backfill history
- Hourly WP‑Cron import job (with manual “Run Now”)
- Post mapping:
  - Title -> post_title
  - Description -> post content
  - Thumbnail -> featured image (sideloaded)
  - Video -> responsive, mobile-friendly iframe embed (supports landscape/portrait)
- Hashtag processing: optionally strip #hashtags from titles and add them as post tags
- Per-channel category assignment
- Author selection (default to current user)
- Duplicate protection via saved video ID
- Admin status:
  - Last run success/fail with timestamp and count
  - Per-channel total imported

No YouTube API usage:
- The plugin uses YouTube’s public channel feed (videos.xml) and does not require API keys or quotas.

Privacy:
- The plugin fetches public RSS/Atom feed data from youtube.com for channels you specify. No personal data is collected by the plugin.

== Installation ==
This section describes how to install the plugin and get it working.

1. Upload the plugin folder to /wp-content/plugins/ or install the ZIP via Plugins → Add New → Upload Plugin.
2. Activate the plugin through the “Plugins” menu in WordPress.
3. Go to Settings → “YouTube Auto Channel Import”.
4. Add your YouTube Channel ID (starts with “UC…”) — you can find it at https://www.youtube.com/account_advanced
5. Optionally choose a category for that channel and an “Import From” date to import from that date onwards.
6. Optionally enable “Strip hashtags to post tags”.
7. Click “Run Now” to import immediately, or wait for the hourly schedule.

== Frequently Asked Questions ==
= Do I need a YouTube API key? =
No. The plugin uses the public channel feed (videos.xml) and does not require API keys.

= Where do I find my Channel ID? =
Go to https://www.youtube.com/account_advanced while logged into your YouTube account. Copy the Channel ID that starts with “UC…”.

= Will it import all historical videos? =
By default, only videos published after you add the channel are imported. If you want some history, set the per‑channel “Import From” date and the importer will bring in videos published on/after that date.

= How are duplicates prevented? =
Each imported post stores a hidden _yaci_video_id meta. If a post already exists for a video, it is skipped.

= How is the video embedded? =
Posts include a responsive iframe embed using the video’s ID. The wrapper adapts well for common landscape and portrait formats.

= Can I change which author posts are assigned to? =
Yes. Choose a default author in the settings. By default, it uses the current user.

= Can I run the importer manually? =
Yes, there’s a “Run Now” button on the settings page. Otherwise it runs hourly via WP‑Cron.

== Screenshots ==
1. Settings page with channels list, per‑channel category and Import From date
2. Manual Run and status area showing last run success/failure
3. Example imported post with responsive video embed and featured image

== Changelog ==
= 1.0.2 =
- Improved thumbnail quality: now imports maxresdefault (1280×720) instead of hqdefault (480×360)
- Added intelligent fallback to lower resolutions if max resolution unavailable

= 1.0.1 =
- Changed video embed from custom iframe to native WordPress YouTube Embed block
- Improved Gutenberg editor compatibility for imported posts
- Description text now uses proper paragraph blocks

= 1.0.0 =
- Initial release
- Channel ID input with direct feed resolution
- Per‑channel “Import From” date to selectively import history
- Hourly cron import + manual run
- Map title/description/thumbnail + responsive embed
- Optional strip hashtags to post tags
- Per‑channel category; author selection
- Dedupe on video ID
- Admin status: last run and per‑channel import counts

== Upgrade Notice ==
= 1.0.2 =
Featured images now use higher resolution YouTube thumbnails (1280×720).

= 1.0.1 =
Video embeds now use native WordPress YouTube Embed blocks for better editor compatibility.

= 1.0.0 =
Initial release.