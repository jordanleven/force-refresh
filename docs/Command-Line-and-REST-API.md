# Command Line and REST API

Refresh your visitors' browsers from a deploy script or a real cron job, with [WP-CLI][wp-cli] or, on hosts without it, the WordPress REST API.

Browsers refresh the next time they check, which is every two minutes unless you changed the refresh interval.

The commands are new in version 4.1.0. The REST requests worked before, but only since version 4.1.0 can you rely on them: a change that breaks the commands or the three requests on this page only comes with a new major version. See [What you can rely on][what-you-can-rely-on].

To refresh from PHP, or to run your own code after a refresh, see [Developer Hooks][developer-hooks].

## WP-CLI

| Command | What it does |
| --- | --- |
| `wp force-refresh site` | Refreshes every page of the site. |
| `wp force-refresh page <id\|url>` | Refreshes a single published page or post. |
| `wp force-refresh schedule <time>` | Schedules a refresh of the whole site. |
| `wp force-refresh status` | Shows the last refresh, the scheduled refreshes and how often browsers check. |

Run `wp help force-refresh <command>` for the details and more examples.

```sh
# Refresh every open page after a deploy.
wp force-refresh site

# Refresh one page, by ID or URL.
wp force-refresh page 42
wp force-refresh page https://example.com/menu/

# Schedule a refresh.
wp force-refresh schedule "2027-01-31 15:00"
wp force-refresh schedule "tomorrow 3am"

# Read the status from a script.
wp force-refresh status --format=json
```

- A command that fails prints the reason and exits with a code other than 0, so a deploy script can stop on it. That includes a refresh that could not be saved, a refresh that browsers can't get because the static file could not be updated, a page that doesn't exist or isn't published, and a time in the past.
- `schedule` reads the time in the site's time zone, unless the time includes its own, such as `2027-01-31T20:00:00Z`. It prints the exact time it understood. Refreshes that are already scheduled are kept.
- A scheduled refresh that fails when it runs, for example because of a database error, is tried again up to three times, five minutes apart. Until then, it stays in the list of scheduled refreshes with the time of the next try. If the last try fails too, the Force Refresh page shows an error, and `status` shows the time as `failed_scheduled_refresh`.
- Scheduled refreshes run on WordPress cron. If your site has little traffic, run `wp cron event run --due-now` from a real cron job so they go out on time.
- Run the commands as the user your web server runs as. If the update method is Static file, a folder created by another user can stop refreshes from the admin page from reaching browsers.
- On a multisite network, add `--url=<site>` to choose the site.

To refresh every day at 3 AM, add this to the server's crontab:

```text
0 3 * * * wp force-refresh site --path=/var/www/html --quiet
```

## REST API

1. In the WordPress admin, open the profile of a user who can use Force Refresh. Administrators can, and so can any role with the `invoke_force_refresh` capability.
2. Under **Application Passwords**, enter a name such as "Deploy" and select **Add Application Password**. WordPress only offers this on sites that use HTTPS.
3. Copy the password. WordPress shows it once. Keep it with your other deploy secrets, and revoke it from the same place if it leaks.

The examples read the login from two environment variables:

```sh
export WP_USER='deploy'
export WP_APP_PASSWORD='xxxx xxxx xxxx xxxx xxxx xxxx'
```

Refresh the whole site:

```sh
curl --fail --user "$WP_USER:$WP_APP_PASSWORD" --request POST \
  https://example.com/wp-json/force-refresh/v1/site-version
```

Refresh a single page or post by its ID:

```sh
curl --fail --user "$WP_USER:$WP_APP_PASSWORD" --request POST \
  --data postId=42 \
  https://example.com/wp-json/force-refresh/v1/page-version
```

Schedule a refresh of the whole site:

```sh
curl --fail --user "$WP_USER:$WP_APP_PASSWORD" --request POST \
  --data-urlencode 'schedule_refresh_timestamp=2027-01-31T15:00:00-05:00' \
  https://example.com/wp-json/force-refresh/v1/schedule-site-version
```

- Include the time zone in the time you schedule. Without one, it is read as UTC, not in the site's time zone.
- A request returns a 403 error when the user doesn't have the `invoke_force_refresh` capability. Force Refresh gives it to administrators once, on the first request after you install or update it. If you take it away from them after that, they only get it back when you deactivate and activate the plugin, or run `wp cap add administrator invoke_force_refresh`. On a multisite network, use the command with `--url=<site>`.
- `--fail` makes `curl` exit with an error when the request fails, such as for a wrong password, a refresh that could not be saved, or a refresh that browsers can't get because the static file could not be updated.
- If the static file could not be updated, the refresh is saved but browsers keep reading the old version. Make the `force-refresh` folder in your uploads folder writable for the web server, then refresh again. Changing the update method to WordPress API only helps pages that are opened after that.
- The page request returns a 400 error when `postId` is missing, isn't a whole number above 0, or isn't the ID of an existing page or post. Unlike the command, it doesn't check that the page is published.
- A page that another plugin shows as a list of posts, such as the WooCommerce shop page, can't be refreshed on its own. The request and the command succeed, but no open page reloads. Refresh the whole site instead.
- On a site with plain permalinks, use `https://example.com/?rest_route=/force-refresh/v1/site-version`.

## What you can rely on

These only change in a way that breaks your scripts with a new major version:

- **Commands:** their names, arguments and options, how they read a page or a time, and whether they exit with 0 or another code.
- **`wp force-refresh status --format=json`:** the names and values in the table below.
- **The three REST requests above:** their addresses, method, parameters and login with an application password, the 201 status when a request is accepted, a status of 400 or higher when it's rejected, and the names and values in the table below.

Minor versions can add commands, options and names, so ignore any you don't know. The wording of messages, the layout of the status table and Force Refresh's other REST endpoints can change at any time.

### Status as JSON

| Name | Value |
| --- | --- |
| `site_version` | The site's current version, as text. It changes with every refresh of the whole site, and is `"0"` before the first one. |
| `last_site_refresh` | When the whole site was last refreshed, or `null`. A refresh that browsers can't get doesn't count. |
| `scheduled_refreshes` | A list of the times that are scheduled, with the next one first. The list is empty when nothing is scheduled. |
| `failed_scheduled_refresh` | When the last scheduled refresh that failed was first tried, or `null`. It's `null` again after the site is refreshed, when visitors get the refresh after all because the static file was updated or removed, or when someone dismisses the error on the Force Refresh page. |
| `last_cron_run` | When WordPress cron last ran, or `null`. |
| `refresh_interval` | How often browsers check for a refresh, in seconds, as a number. |

Times are in ISO 8601 format in the site's time zone, such as `2027-01-31T15:00:00-05:00`.

### REST responses

An accepted request returns JSON with a `message` and a `data` object:

| Request | Names in `data` |
| --- | --- |
| `site-version` | `new_site_version`: the new version, as text.<br>`last_site_refresh`: when the site was refreshed. |
| `page-version` | `new_page_version`: the new version, as text.<br>`page_id`: the ID you sent.<br>`refresh_interval`: how often browsers check, in seconds. |
| `schedule-site-version` | `scheduled_refresh_time`: when the site will refresh.<br>`id`: the ID of the scheduled refresh, as text. |

Times are Unix timestamps in seconds. A rejected request returns JSON with a `message` that says why.

[developer-hooks]: Developer-Hooks.md
[what-you-can-rely-on]: #what-you-can-rely-on
[wp-cli]: https://wp-cli.org
