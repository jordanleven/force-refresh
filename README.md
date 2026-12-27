![banner](/assets/banner.png)

# Force Refresh

![CI](https://github.com/jordanleven/force-refresh/workflows/CI/badge.svg)\
**Contributors:** [jordanleven](https://profiles.wordpress.org/jordanleven)\
**Tags:** refresh, reload, live reload, page refresh, scheduled\
**Requires PHP:** 7.4\
**Requires at least:** 5.9\
**Tested up to:** 7.2\
**License:** GPLv2 or later

Force Refresh lets you request page refreshes for visitors viewing your site, whether you want to refresh the whole site or a single page.

## Description

Force Refresh gives you a fast, reliable way to request or schedule browser refreshes for visitors currently viewing your site. It's ideal for single-page applications, live feeds, and any experience where fresh content matters.

## Features

- Request a browser refresh with a single click, using the client-side refresh interval you've configured.
- Schedule any number of site refreshes in advance.
- Refresh individual pages or posts when you need a more targeted update.
- Choose refresh intervals from 30 seconds up to four hours.
- Extend refresh permissions to any role with the "Invoke Force Refresh" capability.
- Refresh from a deploy script or cron job with WP-CLI or the REST API.
- Works with both parent and child themes.
- Connect your own code with [PHP functions, actions and filters](https://github.com/jordanleven/force-refresh/blob/master/docs/Developer-Hooks.md).

## Feature Requests and Bug Reports

- Report bugs through the [Support tab](https://wordpress.org/support/plugin/force-refresh).
- Share feature requests on [GitHub](https://github.com/jordanleven/force-refresh/issues). Force Refresh is open source, and pull requests are welcome.

## Installation

Upload Force Refresh to your site and activate it. When you're ready to request a refresh, go to "Tools", select "Force Refresh", and click "Force Refresh Site".

## Command Line and REST API

With [WP-CLI](https://wp-cli.org), run these commands from a deploy script or cron job:

- `wp force-refresh site` refreshes the whole site.
- `wp force-refresh page <id|url>` refreshes a single page or post.
- `wp force-refresh schedule <time>` schedules a refresh of the whole site.
- `wp force-refresh status` shows the last refresh and what's scheduled.

If your host doesn't have WP-CLI, use the WordPress REST API with an application password. [Read the guide on GitHub](https://github.com/jordanleven/force-refresh/blob/master/docs/Command-Line-and-REST-API.md) for examples of both.

## Screenshots

1. Under Tools, open Force Refresh to refresh your site right away and see what's scheduled.
2. Use "Schedule" to pick a date and time for a refresh: no need to be at your desk when it goes out.
3. Add Force Refresh to the WordPress admin bar to refresh your site from anywhere in the dashboard.
4. On the Settings tab, choose how often visitors' browsers check for a refresh. Pick a popular interval or set a custom one.
5. To refresh a single page or post, find the "Force Refresh" section in its editor.
6. Want to see what changed? Open "Release Notes" from the Settings tab to browse every version of Force Refresh.
7. If you're having trouble, open "Troubleshooting" from the Settings tab to check your site's details and turn on Debug Mode, which logs extra information to the browser console.
