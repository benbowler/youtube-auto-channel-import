# MODEL_CONTEXT: YouTube Auto Channel Import

Summary
- WordPress plugin that auto-imports new YouTube videos as posts without API keys.
- Admin adds one or more channel URLs; plugin resolves channel_id and feeds.
- Hourly cron imports only videos newer than the channel’s added_at to avoid bulk backfill; persistent dedupe via post meta.
- Optional setting to strip hashtags from titles and add them as post tags.

Repository layout
- [youtube-auto-channel-import.php](youtube-auto-channel-import.php): bootstrap, constants, options, cron registration, include wiring.
- [includes/Admin.php](includes/Admin.php): settings UI, channel add/update/remove, global options, manual run.
- [includes/ChannelResolver.php](includes/ChannelResolver.php): resolves pasted YouTube URLs to channel_id and feed URL.
- [includes/Importer.php](includes/Importer.php): cron/manual importer, feed parsing, post creation, media sideload.
- [uninstall.php](uninstall.php): option cleanup and cron unscheduling on uninstall.

Core types and entry points
- [YACI_Importer()](includes/Importer.php:6)
  - [YACI_Importer.run_scheduled_import()](includes/Importer.php:21)
  - [YACI_Importer.run_manual_import()](includes/Importer.php:29)
  - [YACI_Importer.import_all_channels()](includes/Importer.php:50)
  - [YACI_Importer.import_channel()](includes/Importer.php:71)
  - [YACI_Importer.normalize_timestamp()](includes/Importer.php:205)
  - [YACI_Importer.extract_video_id()](includes/Importer.php:221)
  - [YACI_Importer.video_already_imported()](includes/Importer.php:249)
  - [YACI_Importer.compose_post_content()](includes/Importer.php:263)
  - [YACI_Importer.strip_hashtags_and_collect_tags()](includes/Importer.php:271)
  - [YACI_Importer.determine_author_id()](includes/Importer.php:298)
  - [YACI_Importer.maybe_set_featured_image()](includes/Importer.php:322)
- [YACI_Admin()](includes/Admin.php:6)
  - [YACI_Admin.register_menu()](includes/Admin.php:30)
  - [YACI_Admin.render_settings_page()](includes/Admin.php:41)
  - [YACI_Admin.maybe_admin_notices()](includes/Admin.php:205)
  - [YACI_Admin.handle_add_channel()](includes/Admin.php:238)
  - [YACI_Admin.handle_update_channel()](includes/Admin.php:286)
  - [YACI_Admin.handle_remove_channel()](includes/Admin.php:321)
  - [YACI_Admin.handle_save_settings()](includes/Admin.php:356)
- [YACI_ChannelResolver()](includes/ChannelResolver.php:6)
  - [YACI_ChannelResolver.resolve()](includes/ChannelResolver.php:15)
  - [YACI_ChannelResolver.extract_channel_id_from_url_path()](includes/ChannelResolver.php:55)
  - [YACI_ChannelResolver.fetch_channel_page()](includes/ChannelResolver.php:75)
  - [YACI_ChannelResolver.extract_channel_id_from_html()](includes/ChannelResolver.php:98)
  - [YACI_ChannelResolver.build_feed_url()](includes/ChannelResolver.php:125)

Bootstrap and lifecycle
- Constants and helpers are defined in [youtube-auto-channel-import.php](youtube-auto-channel-import.php:16).
- Default/options helpers: [yaci_default_options()](youtube-auto-channel-import.php:24), [yaci_get_options()](youtube-auto-channel-import.php:32), [yaci_update_options()](youtube-auto-channel-import.php:52).
- Cron scheduling: [yaci_schedule_cron()](youtube-auto-channel-import.php:60) registers hourly hook "yaci_cron_import"; cleared by [yaci_clear_cron()](youtube-auto-channel-import.php:68).
- Activation schedules cron and seeds options (sets default_author_id to activating user if available): see [youtube-auto-channel-import.php](youtube-auto-channel-import.php:76).
- Deactivation clears scheduled events: see [youtube-auto-channel-import.php](youtube-auto-channel-import.php:89).
- Plugin bootstraps on plugins_loaded, wiring includes and hooks (cron and manual import): see [youtube-auto-channel-import.php](youtube-auto-channel-import.php:93).
- Uninstall removes the options and unschedules the cron hook: [uninstall.php](uninstall.php:1).

Scheduling and triggers
- WP-Cron action hook: "yaci_cron_import" → [YACI_Importer.run_scheduled_import()](includes/Importer.php:21).
- Manual run via admin-post "yaci_run_import_now": registered in [youtube-auto-channel-import.php](youtube-auto-channel-import.php:108) and handled by [YACI_Importer.run_manual_import()](includes/Importer.php:29). Nonce "yaci_run_import".

Data model
- Options stored under key "yaci_options":
  - channels: array of objects with fields:
    - input_url (string) original pasted URL
    - channel_id (string) the UC… id
    - feed_url (string) https://www.youtube.com/feeds/videos.xml?channel_id=…
    - added_at (int) UNIX timestamp when channel was added (used to avoid bulk backfill)
    - category_id (int) WP category ID to assign posts from this channel
  - default_author_id (int) author to attribute imported posts to; 0 means “current user”
  - strip_hashtags (bool) when true, hashtags are removed from title and added as post tags
- Post meta: "_yaci_video_id" stores the YouTube video id for dedupe across runs.

Import pipeline (high level)
1) Gather config: [YACI_Importer.import_all_channels()](includes/Importer.php:50) pulls channels from options.
2) For each channel, fetch feed: [YACI_Importer.import_channel()](includes/Importer.php:71) GETs feed_url with WP HTTP API.
3) Parse XML, iterate entries, normalize published timestamps: [YACI_Importer.normalize_timestamp()](includes/Importer.php:205).
4) Newness gate: only entries with published_ts > channel.added_at are considered.
5) Extract video_id using yt:videoId or v= from link: [YACI_Importer.extract_video_id()](includes/Importer.php:221).
6) Dedupe: skip if any post exists with meta "_yaci_video_id" = video_id: [YACI_Importer.video_already_imported()](includes/Importer.php:249).
7) Build post:
   - Title: original or cleaned via [YACI_Importer.strip_hashtags_and_collect_tags()](includes/Importer.php:271) if strip_hashtags=true.
   - Content: watch URL on first line to leverage WP auto-embed, followed by description paragraphs via [YACI_Importer.compose_post_content()](includes/Importer.php:263).
   - Author: resolved by [YACI_Importer.determine_author_id()](includes/Importer.php:298).
   - Category: channel.category_id if non-zero.
   - Tags: hashtags stripped are applied as post tags.
   - Featured image: sideload thumbnail and assign via [YACI_Importer.maybe_set_featured_image()](includes/Importer.php:322).
8) Persist video id meta "_yaci_video_id" to prevent future duplicates.

Channel resolution (no API key)
- Accepts @handle, /channel/UC…, /user/… and other vanity URLs.
- Fast-path: extract UC… directly from /channel/ paths: [YACI_ChannelResolver.extract_channel_id_from_url_path()](includes/ChannelResolver.php:55).
- Otherwise fetch HTML and extract via:
  - rel=canonical link with /channel/UC…: [YACI_ChannelResolver.extract_channel_id_from_html()](includes/ChannelResolver.php:98).
  - JSON occurrences of "channelId": [YACI_ChannelResolver.extract_channel_id_from_html()](includes/ChannelResolver.php:98).
  - itemprop="channelId" content attribute: [YACI_ChannelResolver.extract_channel_id_from_html()](includes/ChannelResolver.php:98).
- Feed URL builder: [YACI_ChannelResolver.build_feed_url()](includes/ChannelResolver.php:125).

Admin UI
- Settings page registered under Settings → “YouTube Auto Channel Import”: [YACI_Admin.register_menu()](includes/Admin.php:30), [YACI_Admin.render_settings_page()](includes/Admin.php:41).
- Add Channel form:
  - Fields: Channel URL, optional Category (per-channel).
  - Handler: [YACI_Admin.handle_add_channel()](includes/Admin.php:238) resolves the channel and records added_at=time().
  - Prevents duplicates by channel_id.
- Channels table:
  - Shows input_url, channel_id, feed_url, added_at, per-channel category select.
  - Update channel category: [YACI_Admin.handle_update_channel()](includes/Admin.php:286).
  - Remove channel: [YACI_Admin.handle_remove_channel()](includes/Admin.php:321).
- Global settings:
  - Default Author selector (0 = current user).
  - “Strip hashtags to post tags” checkbox.
  - Saver: [YACI_Admin.handle_save_settings()](includes/Admin.php:356).
- Manual Run:
  - Notice box posts to admin-post yaci_run_import_now with nonce: [YACI_Admin.render_manual_run_box()](includes/Admin.php:190).
  - Handler imports and redirects back with “posts imported” notice: [YACI_Importer.run_manual_import()](includes/Importer.php:29).
- All actions require manage_options; handlers use nonces and safe redirects.

Content and embeds
- Posts place the watch URL as the first line so WordPress oEmbed renders the playable video automatically.
- Description is sanitized to text and wrapped with wpautop to preserve paragraphs: [YACI_Importer.compose_post_content()](includes/Importer.php:263).

Featured images
- Thumbnail source: media:thumbnail in feed; fallback to https://i.ytimg.com/vi/{videoId}/hqdefault.jpg.
- Sideloaded via media_sideload_image; ensures required admin includes when running in cron: [YACI_Importer.maybe_set_featured_image()](includes/Importer.php:322).

Duplicate prevention strategy
- Time gate: ignore entries with published <= channel.added_at on initial and subsequent runs.
- Permanent dedupe: skip if any post has meta "_yaci_video_id" equal to the entry’s video id: [YACI_Importer.video_already_imported()](includes/Importer.php:249).

Keys and identifiers
- Option key: "yaci_options"
- Cron hook: "yaci_cron_import"
- Post meta for dedupe: "_yaci_video_id"
- Text domain: "youtube-auto-channel-import"

Security notes
- Capability checks: manage_options on all admin-post handlers and settings page.
- Nonces:
  - Add channel: "yaci_add_channel"
  - Update channel: "yaci_update_channel"
  - Remove channel: "yaci_remove_channel"
  - Save settings: "yaci_save_settings"
  - Manual run: "yaci_run_import"
- Redirects use wp_safe_redirect; inputs sanitized/escaped.

Uninstall behavior
- Removes the "yaci_options" option and clears the scheduled "yaci_cron_import" hook: [uninstall.php](uninstall.php:1).
- Does not delete posts or attachments created by imports.

Known limitations and considerations
- Channel resolution scrapes YouTube HTML; subject to markup changes.
- Uses public RSS feed; if feeds are throttled/unavailable, imports will pause.
- WP-Cron requires site traffic to trigger; on low-traffic sites, consider a real system cron hitting wp-cron.php.
- Intelephense “undefined function” warnings are expected outside a WP runtime; they are resolved inside WordPress.

Extensibility ideas
- Per-channel author override and post status (e.g., draft).
- Support custom post type and taxonomy mappings.
- Backfill option to import N most recent videos on add (opt-in).
- Advanced duplicate detection via canonical watch URL in post_content.
- Multisite-aware settings storage.

Testing checklist (manual)
- Add a channel by handle (e.g., https://www.youtube.com/@SomeHandle); verify channel_id resolved and feed URL shown.
- Assign a category at add time; update it via the Channels table.
- Enable “Strip hashtags to post tags”; add an entry with hashtags in its title; confirm tags applied and title cleaned.
- Run Manual Import; verify only videos newer than added_at are imported; no duplicates on repeated runs.
- Confirm posts embed and play; featured images attached; author assignment follows settings.

Quick reference links
- Bootstrap/options/cron: [youtube-auto-channel-import.php](youtube-auto-channel-import.php)
- Importer core: [includes/Importer.php](includes/Importer.php)
- Admin UI and handlers: [includes/Admin.php](includes/Admin.php)
- Channel resolution: [includes/ChannelResolver.php](includes/ChannelResolver.php)
- Uninstall: [uninstall.php](uninstall.php)

Notes for future assistants
- The importer relies on the public videos.xml feed and minimal scraping only to resolve channel_id; no YouTube API quotas apply.
- If you add new settings, extend the "yaci_options" array via yaci_get_options/yaci_update_options helpers and surface them in [YACI_Admin.render_settings_page()](includes/Admin.php:41).
- If you add new media handling, ensure required admin includes are loaded in cron contexts as in [YACI_Importer.maybe_set_featured_image()](includes/Importer.php:322).
- To add new triggers, register additional cron schedules or admin-post actions in [youtube-auto-channel-import.php](youtube-auto-channel-import.php:93) and delegate to [YACI_Importer()](includes/Importer.php:6) or new classes as appropriate.