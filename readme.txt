=== WatchLogr ===
Contributors: philhoyt
Tags: movies, tv, tmdb, watch log, quickpostr
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Log films and TV episodes from the QuickPostr composer with data from TMDB.

== Description ==

WatchLogr adds a "Watched" chip to the QuickPostr composer. Search TMDB, pick a film or a show, optionally a season and an episode, and post.

Each film or show becomes one term in the Watched titles taxonomy. Season and episode are stored as post meta. The poster is saved to your media library once per title and becomes the featured image when the post has none and carries no image, gallery or video of its own.

The Watched block shows the poster, the title, the year and the episode in templates and Query Loops.

The TMDB token stays on your server. The composer talks to a REST proxy on your site, limited to users who can write posts.

This product uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.

= External service =

WatchLogr sends requests from your server to the TMDB API (api.themoviedb.org) and downloads poster images from image.tmdb.org. A request is sent when an author searches for a title or posts a log. It contains the search text or the TMDB ID, and your API token. While an author picks a title, their browser loads poster previews from image.tmdb.org.

TMDB terms of use: https://www.themoviedb.org/api-terms-of-use
TMDB privacy policy: https://www.themoviedb.org/privacy-policy

The TMDB API is free for non-commercial use only.

== Installation ==

1. Upload `watchlogr.zip` under Plugins → Add New → Upload Plugin and activate it.
2. Open Settings → WatchLogr and save your TMDB API Read Access Token.
3. Click Test connection.

== Frequently Asked Questions ==

= Does it work without QuickPostr? =

The taxonomy, the meta and the Watched block load without QuickPostr, so existing logs keep rendering. Logging a new title needs the QuickPostr composer.

= Can I post a watched title with no text? =

Yes, with QuickPostr 0.23.0 or later. Older versions still require text.

= Where is the token stored? =

In the `watchlogr_tmdb_token` option, or in the `WATCHLOGR_TMDB_TOKEN` constant if you define it in wp-config.php. It is never sent to the browser.

= What happens to my logs when I delete the plugin? =

Terms, meta and posters stay. Define `WATCHLOGR_REMOVE_DATA` as true in wp-config.php before deleting the plugin to remove them.

== Changelog ==

= 0.1.1 =
* Add: The Watched chip has a translatable name in QuickPostr's Chip Order setting (QuickPostr 0.24.0 or later).

= 0.1.0 =
* Add: Watched chip in the QuickPostr composer. Search TMDB, pick a film or a show, and optionally a season and an episode.
* Add: Watched titles taxonomy with one term per film or show. Season, episode number and episode name are stored on the post.
* Add: Posters are saved to the media library once per title and used as featured image when the post has no image, gallery or video of its own.
* Add: Generated post titles such as "Watched Severance S1E3", on QuickPostr 0.23.0 or later.
* Add: Watched block for templates and Query Loops, with an optional TMDB credit line.
* Add: Settings page for the TMDB API Read Access Token, with a connection test.
