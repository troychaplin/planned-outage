<img src="assets/banner-772x250.png" alt="Planned Outage for Block Themes plugin banner" style="width: 100%; height: auto;">

# Planned Outage for Block Themes

Simple maintenance mode for block themes. Shows a maintenance template to logged-out visitors while allowing logged-in users to browse normally.

## Requirements

- WordPress 6.7+
- PHP 7.3+
- A block theme

## Installation

1. Upload the plugin files to `/wp-content/plugins/planned-outage`
2. Activate the plugin through the Plugins screen in WordPress

## Usage

1. Go to **Settings > Planned Outage**
2. Optionally customize the Maintenance template with **Customize in Site Editor**
3. Choose a mode and save

### Maintenance template

The plugin registers a default `planned-outage//maintenance` template. It is overridden, in order of priority, by:

1. A customized copy saved in the Site Editor
2. A `templates/maintenance.html` file in the active theme
3. The plugin default

### Options

- **Maintenance mode**: Disabled, Enabled (on now) or Scheduled (on during a window)
- **Outage window**: start and end date/time in the site timezone, for Scheduled mode
- **Expected duration**: the Retry-After header value for Enabled mode (30 minutes to 1 day), or Pre-Launch for sites that aren't live yet. In Scheduled mode the header counts down to the end time automatically.
- **Let search engines crawl the site**: verified crawlers see the live site
- **Bypass link**: a secret URL that lets non-logged-in users browse the site

### What visitors get

- Logged-out visitors see the maintenance template with a `503` and `Retry-After` on **every URL**. There are no redirects.
- Logged-in users, people with a valid bypass cookie and verified crawlers (if enabled) see the real site. These responses send no-cache headers.
- In **pre-launch** mode, anonymous REST API requests and feeds return `503`, and core sitemaps are disabled.

### SEO recommendations

- **Under 2 hours:** default settings are fine
- **2-24 hours:** consider enabling search engine access
- **Over 1 day:** always enable search engine access to prevent pages being dropped from search indexes

### Crawler verification

When search engine access is on, Google, Bing, Apple, Yandex and Baidu crawlers are verified with a forward-confirmed reverse DNS lookup. The hostname must belong to the crawler's published domain and must resolve back to the requesting IP. Results are cached per IP for 24 hours. Behind a proxy or CDN, return the real client IP via the `pobt_client_ip` filter.

### Scheduled outage windows

Times are entered in the site timezone and stored as UTC. The window is checked on every request, so activation and deactivation are exact and never depend on WP-Cron. Cron is used only for best-effort cache purging at the window boundaries.

### WordPress core updates

The maintenance template cannot be shown during real WordPress core/plugin/theme updates. WordPress creates a `.maintenance` file and ends those requests before any plugin code loads, showing its built-in maintenance screen instead. Those windows last at most 10 minutes.

### Cache compatibility

Detected and purged automatically whenever maintenance settings change: Surge, WP Super Cache, W3 Total Cache, WP Fastest Cache, LiteSpeed Cache, WP Rocket, SiteGround Optimizer, Breeze, Hummingbird, WP Engine and Kinsta. There is also a fallback that detects an `advanced-cache.php` drop-in or a populated `wp-content/cache/` directory.

Server-level caches (Nginx FastCGI cache, Varnish, Cloudflare, etc.) may need purging manually, or via the `pobt_flush_caches` action.

### Hooks

| Hook | Type | Purpose |
|---|---|---|
| `pobt_flush_caches` | action | Fires after known caches are purged; purge your own here |
| `pobt_cache_plugins` | filter | Add or change cache integrations |
| `pobt_search_engine_bots` | filter | User-agent token => allowed rDNS hostname suffixes |
| `pobt_client_ip` | filter | Client IP used for crawler verification |
| `pobt_prelaunch_rest_allowed_routes` | filter | REST route prefixes that stay public in pre-launch |
| `pobt_duration_warning_days` | filter | Days before the long-maintenance admin warning (default 3) |

### REST API and abilities

- `GET|POST /wp-json/planned-outage/v1/settings`, `POST /bypass/regenerate`, `POST /tracking/reset` (all require `manage_options`)
- On WordPress 6.9+, abilities in the `planned-outage` category: `get-status`, `enable`, `disable`, `schedule`, `clear-schedule`

## Development

### Prerequisites

- Docker Desktop (for wp-env)
- Node.js
- Composer

### Setup

```bash
npm install
composer install
```

### Local Environment

This plugin uses [@wordpress/env](https://github.com/WordPress/gutenberg/tree/HEAD/packages/env#readme) for local development.

```bash
# Start WordPress
npx wp-env start

# Stop WordPress
npx wp-env stop
```

Local site: http://localhost:8888
Username: `admin`
Password: `password`

### Building the settings screen

```bash
npm run build   # production build into build/
npm run start   # watch mode
```

### Linting

```bash
npm run lint       # PHP (phpcs) + JS
npm run lint:css
composer format    # auto-fix PHP
```

### Tests

PHPUnit runs inside wp-env:

```bash
npx wp-env start
npm run test:php
```

If ports 8888/8889 are taken by another wp-env project, start this one with `WP_ENV_PORT=8890 WP_ENV_TESTS_PORT=8891 npx wp-env start`.

### Release zip

```bash
npm run plugin-zip
```
