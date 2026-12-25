# WatchLogr — Claude Code conventions

## Project overview

WatchLogr (slug and text domain `watchlogr`, namespace `WatchLogr\`) is a companion to QuickPostr. It registers the `watched` composer extension through QuickPostr's extension API (`EXTENSIONS.md` in the QuickPostr repo), proxies TMDB through `watchlogr/v1`, and stores each film or show as a `watchlogr_title` term with season and episode in post meta. Distributed from GitHub with Plugin Update Checker; not on WordPress.org.

Versions: WordPress 6.7 minimum, tested up to 7.2, PHP 8.1 minimum.

## Commands

```bash
npm run build          # JS and block build (required before PHPUnit: the block registers from build/)
composer lint          # phpcs (WPCS)
composer analyse       # PHPStan level 5
npm run lint:js
npm run lint:css
npm run test:unit      # Jest
npm run env:start      # wp-env (Docker)
npm run test:php       # PHPUnit inside wp-env's tests-cli container
```

## Rules

- The TMDB token is a secret. It is read only by `Settings::token()`. Never add it to REST, the Abilities API, a script, page source, an error message or a log line.
- Tests never call TMDB. Every HTTP request goes through the `pre_http_request` mock in `tests/phpunit/TestCase.php`.
- The extension value is only `{ type, id, season?, episode? }`. Everything stored comes from TMDB by ID on the server. `Extension::save()` runs every check before the first write.
- Classes are PSR-4 under `includes/` (`Plugin.php` holds `WatchLogr\Plugin`). `vendor/` is not shipped: nothing outside `tests/` may require `vendor/autoload.php`. `lib/plugin-update-checker/` is committed.
- `@wordpress/*` imports are externals supplied by WordPress; do not add them to `package.json`. No new Composer or npm dependencies.
- Composer integration tests need QuickPostr mapped into wp-env through the git-ignored `.wp-env.override.json`; they are skipped without it.
- Conventional commits. Never add Claude as a co-author.
