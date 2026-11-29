=== Planned Outage for Block Themes ===

Contributors: areziaal
Tags: maintenance, maintenance mode, block theme, coming soon
Requires at least: 6.7
Tested up to: 7.2
Stable tag: 2.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Simple maintenance mode for block themes. Shows a maintenance template to logged-out visitors.

== Description ==

Planned Outage for Block Themes is a lightweight plugin that enables maintenance mode for WordPress block themes. When enabled, logged-out visitors see your maintenance template while logged-in users can browse the site normally.

**Features:**

* Works out of the box: ships a default Maintenance template you can customize in the Site Editor
* Uses native block theme templates; a theme's own `templates/maintenance.html` takes priority
* Schedule outage windows with a start and end time; maintenance turns on and off automatically
* Every URL answers with a 503 and Retry-After header (no redirects), as search engines recommend
* Pre-launch mode for sites that aren't live yet, which also closes the REST API, feeds and sitemaps to logged-out visitors
* Optional search engine access, with crawlers verified by reverse DNS so a faked user agent can't get in
* Bypass link to let non-logged-in users preview the site during maintenance
* Logged-in users always see the real site
* Admin bar indicator and a warning when maintenance runs for days
* Cache plugin detection with automatic cache purging
* Abilities API support (WordPress 6.9+) so AI agents and automation can check, enable, disable and schedule maintenance

**Requirements:**

* WordPress 6.7 or higher
* A block theme (like Twenty Twenty-Five)

== Installation ==

1. Upload the plugin folder to your /wp-content/plugins/ folder.
2. Go to the **Plugins** page and activate the plugin.
3. Optionally customize the Maintenance template (Settings > Planned Outage > Customize in Site Editor).
4. Go to **Settings > Planned Outage** and enable or schedule maintenance.

== Frequently Asked Questions ==

= Do I need to create a maintenance template? =

No. The plugin registers a simple default Maintenance template. To change it, use the **Customize in Site Editor** button on the settings page. Themes can also ship their own `templates/maintenance.html`, which takes priority over the plugin default, and a version customized in the Site Editor takes priority over both.

= How does scheduling work? =

Set a start and end date/time under Settings > Planned Outage and choose **Scheduled** mode. Times are entered in your site's timezone. Maintenance turns on when the window begins and off when it ends. The window is checked on every request, so the switch is exact and doesn't rely on WP-Cron. During the window, the Retry-After header counts down to the end time.

= Does the maintenance template show during WordPress core, plugin, or theme updates? =

No, and this is a WordPress limitation rather than a plugin bug. During a real update WordPress creates a `.maintenance` file and ends the request very early in its boot process, before any plugin code loads, and shows its built-in "Briefly unavailable for scheduled maintenance" screen. No plugin can render a block template at that point. These windows are short (WordPress considers maintenance over after 10 minutes) and only happen during actual updates. If you want a custom page for those moments, WordPress supports a hand-made `wp-content/maintenance.php` drop-in, which is independent of this plugin.

= Who can see the site when maintenance mode is enabled? =

All logged-in users can browse the site normally. Only logged-out visitors see the maintenance template. You can also let verified search engine crawlers through, or generate a bypass link for people who aren't logged in.

= What is the Expected Duration setting? =

This sets the Retry-After HTTP header, which tells search engines how long to wait before checking your site again. Options range from 30 minutes to 1 day. Select "Pre-Launch (indefinite)" for sites that aren't live yet. This turns off duration tracking and warnings, and closes the REST API, feeds and sitemaps to logged-out visitors so unpublished content can't be read through them.

= What is the Bypass Link? =

When enabled, the plugin generates a secret URL you can share with anyone who needs to view the site during maintenance without logging in. Opening it sets a 12-hour cookie and removes the secret from the address bar. You can regenerate the link at any time to invalidate the previous one.

= Should I enable Search Engine Access? =

For short maintenance periods (under 2 hours), the default settings are fine. For longer maintenance (over 2 hours), consider enabling search engine access. For maintenance lasting more than a day, always enable it to prevent pages from being removed from search indexes. Google, Bing, Apple, Yandex and Baidu crawlers are verified with a reverse DNS lookup. Sites behind a proxy or CDN can supply the real visitor IP with the `pobt_client_ip` filter.

= What status code is returned? =

Every front-end URL returns a 503 (Service Unavailable) status with a Retry-After header, which tells search engines the site is temporarily unavailable. Visitors aren't redirected to the homepage.

= Will this work with caching plugins? =

The plugin detects popular full-page cache plugins (Surge, WP Super Cache, W3 Total Cache, WP Fastest Cache, LiteSpeed Cache, WP Rocket, SiteGround Optimizer, Breeze, Hummingbird, WP Engine and Kinsta) and purges them whenever maintenance settings change. Developers can purge other caches by hooking `pobt_flush_caches`.

Server-level caches (Nginx FastCGI cache, Varnish, Cloudflare, etc.) cannot always be detected or purged by the plugin. If maintenance mode doesn't seem to work and you use server-level caching, purge that cache manually.

= What happens when I deactivate or delete the plugin? =

Deactivating takes the site out of maintenance but keeps your settings for next time. Deleting the plugin removes all of its `pobt_` options.

== Changelog ==

= 2.0.0 =
* Added a default Maintenance template, so the plugin works as soon as it's activated
* Added a new React settings screen with inline validation
* Added pre-launch lockdown of the REST API, feeds and sitemaps for logged-out visitors
* Added reverse DNS verification for search engine crawlers
* Added Abilities API support (WordPress 6.9+)
* Added support for more cache plugins and a pobt_flush_caches action
* Changed: every URL now returns the 503 maintenance page instead of redirecting to the homepage
* Changed: the bypass link removes its secret from the URL after setting the cookie
* Changed: deactivating keeps your settings and only turns maintenance off
* Changed: requires WordPress 6.7 and PHP 7.4
* Fixed sites upgraded from 1.3.x silently leaving maintenance mode until the settings page was opened
* Fixed duration tracking resetting every time settings were saved
* Fixed settings changed via WP-CLI not purging caches or updating the bypass link


= 1.4.0 =
* Added scheduled outage windows with start and end date/time, entered in the site timezone
* Added automatic activation/deactivation at window boundaries, evaluated on every request (no WP-Cron dependency)
* Added dynamic Retry-After header during scheduled windows, reflecting the time remaining
* Added schedule status to the settings page and admin bar (upcoming, active until, past window)
* Added best-effort cache flushing at scheduled window boundaries via WP-Cron
* Changed plugin structure: split single file into a bootstrap plus includes/ classes
* Changed all admin strings to be translatable
* Fixed readme requirements (WordPress 6.6, PHP 7.3) to match the plugin header

= 1.3.0 =
* Added uninstall hook that removes all plugin options when the plugin is deleted
* Changed minimum PHP version from 7.0 to 7.3 and minimum WordPress version from 6.3 to 6.6
* Changed homepage detection to use is_front_page() and is_home() conditionals
* Changed template canvas path to use the WPINC constant

= 1.2.1 =
* Fixed maintenance template not rendering when a static front page is set in Settings > Reading

= 1.2.0 =
* Added cache plugin detection with admin warning when maintenance mode is active
* Added automatic cache flushing when plugin settings are saved
* Added support for detecting Surge, WP Super Cache, W3 Total Cache, WP Fastest Cache, LiteSpeed Cache, and WP Rocket
* Added fallback cache detection via advanced-cache.php dropin and wp-content/cache/ directory
* Added no-cache headers on all bypass responses to prevent reverse proxy cache poisoning
* Fixed bypass link, logged-in user, and bot responses poisoning server-level caches

= 1.1.0 =
* Added bypass link feature for sharing preview access with non-logged-in users
* Added pre-launch mode (indefinite duration) that disables time tracking and admin warnings
* Bypass link sets a 12-hour cookie for seamless navigation
* Regenerate bypass link to invalidate previous links

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 2.0.0 =
Requires WordPress 6.7 and PHP 7.4. Maintenance now returns a 503 on every URL instead of redirecting to the homepage, and the settings screen has been rebuilt.
