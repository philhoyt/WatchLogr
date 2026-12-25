# WatchLogr

Log the films and TV you watch from the [QuickPostr](https://github.com/philhoyt/QuickPostr) composer. WatchLogr adds a "Watched" chip that searches [TMDB](https://www.themoviedb.org/), then stores the title as a taxonomy term, the season and episode as post meta, and the poster in your media library.

WatchLogr is a working name and may change.

## Requirements

- WordPress 6.7 or later (tested up to 7.2)
- PHP 8.1 or later
- A TMDB account and its **API Read Access Token** (free for non-commercial use)
- QuickPostr 0.21.0 or later for the composer chip. QuickPostr 0.23.0 or later lets you post a watched title with no text; on older versions text is still required.

Without QuickPostr the taxonomy, the meta and the block still load, so existing logs keep rendering.

## Installation

1. Download `watchlogr.zip` from the latest GitHub release and install it under **Plugins → Add New → Upload Plugin**.
2. Activate WatchLogr.
3. Open **Settings → WatchLogr**, paste your TMDB API Read Access Token and save. This is the long token on TMDB's API settings page, not the shorter API key.
4. Click **Test connection**.

To keep the token out of the database, define it in `wp-config.php` instead:

```php
define( 'WATCHLOGR_TMDB_TOKEN', 'your-token' );
```

The settings field is then read-only.

## Usage

### Logging a title

1. In the QuickPostr composer, open the **Watched** chip.
2. Search for a film or a show and pick a result.
3. For a show, optionally pick a season, then an episode. "Whole show" and "Whole season" are valid choices.
4. Post. Text is optional on QuickPostr 0.23.0 or later.

The post gets:

- a term in the **Watched titles** taxonomy (`watchlogr_title`), one per film or show, with an archive at `/watched/{title}-{type}-{tmdb-id}/`;
- post meta `watchlogr_season`, `watchlogr_episode` and `watchlogr_episode_name` when you picked them;
- the poster as featured image, unless the post already has one or carries its own image, gallery or video (a QuickPostr photo post keeps its photo and gets no poster on top);
- a generated title such as "Watched Severance S1E3" or "Watched Star Wars (1977)", unless you typed a title.

The browser sends only the TMDB type and ID, the season and the episode. The server fetches the name, year, poster and episode name from TMDB itself and checks that the season and episode exist. If any check fails the post is still published, but no term, meta or poster is written.

### The Watched block

Add the **Watched** block (`watchlogr/watched`) to a single-post template or inside a Query Loop. It shows the poster, the title linked to its archive, the year, and the season and episode line. It prints nothing for a post that logs no title.

Block settings: show or hide the poster, the poster's image size, and an optional TMDB credit line.

### Filters

| Filter | Default | Purpose |
|---|---|---|
| `watchlogr_set_featured_image` | See above | Whether the poster becomes the featured image of a post. |
| `watchlogr_poster_size` | `w500` | TMDB poster size to save: `w92`, `w154`, `w185`, `w342`, `w500`, `w780` or `original`. |
| `watchlogr_poster_max_bytes` | 5 MB | Largest poster file kept. |
| `watchlogr_tmdb_language` | Site locale | Language TMDB answers in, for example `de-DE`. |
| `watchlogr_rate_limit` | `60` | Proxy requests one user may make per minute. |

### Uninstalling

Deleting the plugin removes the token and cached TMDB responses. Logged titles, their meta and the posters stay, because they are your content. To remove them too, add this to `wp-config.php` before deleting the plugin:

```php
define( 'WATCHLOGR_REMOVE_DATA', true );
```

That deletes the Watched titles terms, the season and episode meta, and the poster files WatchLogr saved. Posts are not deleted.

## TMDB attribution and terms

This product uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.

If your site shows TMDB data or posters you must credit TMDB yourself:

- Show the TMDB logo and the notice above, less prominently than your own logo. The Watched block's **Show TMDB credit** setting prints the notice; a credits or about page is the usual place for the logo.
- The logo is not bundled. Download an approved logo from [TMDB's logos and attribution page](https://www.themoviedb.org/about/logos-attribution) and save it as `assets/tmdb-logo.svg` in the plugin folder to show it on the settings page.
- The TMDB API is free for non-commercial use only. A commercial site needs a written agreement with TMDB.
- TMDB's API terms forbid caching its data for longer than six months and require you to purge TMDB content when you stop using the API. WatchLogr refreshes a title's data and poster when a title older than six months is logged again, and `WATCHLOGR_REMOVE_DATA` purges everything on uninstall. Titles that are never logged again are not refreshed.

## Privacy

WatchLogr stores no personal data. Searches go from your server to TMDB, so TMDB sees your server's IP address and the search text. While an author picks a title, their browser loads small poster previews from TMDB's image servers. Visitors never contact TMDB: posters are served from your media library. Suggested privacy policy text is added under **Settings → Privacy**.

## Development

```bash
composer install
```

```bash
npm install
```

```bash
npm run build
```

Checks:

```bash
composer lint
```

```bash
composer analyse
```

```bash
npm run lint:js
```

```bash
npm run lint:css
```

```bash
npm run test:unit
```

PHPUnit runs inside [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) (Docker):

```bash
npm run env:start
```

```bash
npm run test:php
```

Tests never call TMDB. Every HTTP request is answered by a `pre_http_request` mock in `tests/phpunit/TestCase.php`.

The tests of the composer integration need QuickPostr in the environment and are skipped without it. Map a local checkout in the git-ignored `.wp-env.override.json`, which is also where to change ports:

```json
{
	"port": 8900,
	"testsPort": 8901,
	"mappings": {
		"wp-content/plugins/quickpostr": "../QuickPostr"
	}
}
```

## Releases

Push a version tag to trigger the release workflow, which builds the plugin and attaches `watchlogr.zip` to a GitHub release:

```bash
git tag v0.1.0 && git push origin v0.1.0
```

Installed copies update from GitHub releases through Plugin Update Checker.

## Limitations

- A watch log cannot be edited after posting. The block editor's taxonomy panel can change or remove the title, which clears the season and episode; to change an episode, delete the post and log it again.
- If saving the title fails (TMDB is down, the ID is unknown), the post is still published without it and the author is not told. With no text, that post is an empty status.
- A picked title is lost if the composer page reloads before posting.
- One site-wide TMDB token. No per-user tokens.
- No rewatch flag, watchlist, statistics, or import from Letterboxd or Trakt.
- No multisite-specific handling.
- With a persistent object cache, cached TMDB responses cannot be cleared on uninstall and expire by themselves within a day.

## License

GPL-2.0-or-later.
