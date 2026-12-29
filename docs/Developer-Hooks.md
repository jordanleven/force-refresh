# Developer Hooks

Use these PHP functions, actions and filters to connect Force Refresh to your own plugin, theme or deploy script. They're all available since version 4.1.0.

They're public API: a change that breaks them only comes with a new major version. The same goes for the WP-CLI commands and the three REST requests in [Command Line and REST API][cli-and-rest-api]. Everything else in the plugin, including its classes, options and other REST endpoints, can change at any time.

| Name | Type | Use it to |
| --- | --- | --- |
| [`force_refresh_site()`][refresh-site] | Function | Refresh the whole site |
| [`force_refresh_page( $post_id )`][refresh-page] | Function | Refresh one page or post |
| [`force_refresh/refreshed`][refreshed] | Action | Run code after a refresh |
| [`force_refresh/refresh_interval`][refresh-interval] | Filter | Change how often a page checks for a refresh |
| [`force_refresh/excluded_post_types`][excluded-post-types] | Filter | Choose which post types don't get the Force Refresh box |
| [`force_refresh/client_data`][client-data] | Filter | Change the data passed to visitors' browsers |
| [`force_refresh/enqueue_client_script`][enqueue-client-script] | Filter | Turn off refreshes on some pages |

## Functions

Call these on the `plugins_loaded` action or later. If Force Refresh might not be active, check `function_exists( 'force_refresh_site' )` first.

> [!IMPORTANT]
> These functions don't check what the current user is allowed to do, which is normal for a PHP API. If a visitor's request can reach your code, such as from a form, a URL or an AJAX action, check a nonce and a capability first. Force Refresh's own capability is `invoke_force_refresh`.

Browsers don't reload right away. Each open page reloads the next time it checks, which depends on the refresh interval.

When the update method is Static file, browsers read the version from a file in the uploads folder. Run your code as a user who can write to that folder, such as the web server's own user. If the file can't be updated, browsers keep reading the old version. The refresh then fails: the functions return `false` and the `force_refresh/refreshed` action doesn't fire. The new version stays saved, so browsers get it when the file is next updated, for example by another refresh. The action doesn't fire for the earlier refresh then.

If there is no file at all, browsers use the REST API instead, so the refresh does reach them.

### `force_refresh_site()`

Refreshes the whole site for everyone currently viewing it.

- **Parameters:** none
- **Returns:** `bool`. `false` when the refresh could not be saved or browsers can't get it, otherwise `true`.
- **Since:** 4.1.0

```php
// Refresh every open page after the site switches to another theme.
add_action(
    'after_switch_theme',
    function () {
        if ( function_exists( 'force_refresh_site' ) && ! force_refresh_site() ) {
            error_log( 'The site could not be refreshed.' );
        }
    }
);
```

### `force_refresh_page()`

Refreshes a single page or post for everyone currently viewing it.

- **Parameters:**
  - `$post_id` (`int`): The ID of the page or post. Any post type works, including ones without the Force Refresh box.
- **Returns:** `bool`. `false` when the refresh could not be saved or browsers can't get it, or when there is no post with that ID. Otherwise `true`.
- **Since:** 4.1.0

In two cases the function returns `true`, but no open page reloads:

- **A page that another plugin shows as a list of posts,** such as the WooCommerce shop page. Browsers there check for the first post in the list instead, so use `force_refresh_site()`.
- **A revision.** WordPress also runs `save_post` for revisions, so skip those with `wp_is_post_revision()` if you refresh from there.

```php
// Refresh the live scores page when your own plugin saves new scores.
add_action(
    'my_plugin_scores_saved',
    function () {
        $page = get_page_by_path( 'live-scores' );
        if ( $page && function_exists( 'force_refresh_page' ) ) {
            force_refresh_page( $page->ID );
        }
    }
);
```

## Actions

### `force_refresh/refreshed`

Fires once after each refresh, when browsers can get it. It doesn't fire when a refresh is only scheduled, when saving fails, or when the static file that browsers read can't be updated.

- **Parameters:**
  - `$scope` (`string`): What was refreshed, `'site'` or `'page'`.
  - `$post_id` (`int`): The refreshed post ID, or `0` when the whole site was refreshed.
  - `$source` (`string`): What requested the refresh:
    - `'button'`: a Force Refresh button in the WordPress admin, or a REST request to refresh the site or a page.
    - `'schedule'`: a scheduled refresh, when it runs. This includes refreshes scheduled with WP-CLI or the REST API. One that fails is tried again up to three times, and the action only fires for a try that works.
    - `'api'`: `force_refresh_site()` or `force_refresh_page()`.
    - `'cli'`: `wp force-refresh site` or `wp force-refresh page`.
- **Since:** 4.1.0

Later versions can add more sources, so don't assume that these are the only ones.

```php
// Keep a log of every refresh.
add_action(
    'force_refresh/refreshed',
    function ( $scope, $post_id, $source ) {
        $target = 'page' === $scope ? "Post {$post_id}" : 'The site';
        error_log( "{$target} was refreshed ({$source})." );
    },
    10,
    3
);
```

If you refresh something else from this action, check `$scope` and `$source` first. A refresh from here fires the action again, which can otherwise repeat forever.

## Filters

If a filter returns something that can't be used, Force Refresh ignores it and uses the original value.

### `force_refresh/refresh_interval`

Changes how often the current page checks for a refresh. It runs when a page loads, so you can use conditional tags such as `is_front_page()`.

- **Parameters:**
  - `$interval` (`int`): The interval in seconds, from the Force Refresh settings.
- **Return:** `int`, from `30` to `14400` (four hours). Anything else is ignored.
- **Since:** 4.1.0

The Force Refresh admin pages, `wp force-refresh status` and the REST API keep showing the interval from the settings.

```php
// Check every 30 seconds on the live scores page.
add_filter(
    'force_refresh/refresh_interval',
    function ( $interval ) {
        return is_page( 'live-scores' ) ? 30 : $interval;
    }
);
```

### `force_refresh/excluded_post_types`

Changes which post types don't get the Force Refresh box in their editor. Only the box is removed: refreshing the whole site and `force_refresh_page()` still work for these post types. The filter also doesn't change which pages `wp force-refresh page` accepts.

- **Parameters:**
  - `$post_types` (`string[]`): The post type names. Default `array( 'attachment' )`.
- **Return:** `string[]`. Anything other than an array is ignored.
- **Since:** 4.1.0

```php
// Don't show the box for products.
add_filter(
    'force_refresh/excluded_post_types',
    function ( $post_types ) {
        $post_types[] = 'product';
        return $post_types;
    }
);
```

### `force_refresh/client_data`

Changes the data passed to the script that checks for refreshes.

> [!WARNING]
> This data is printed in the HTML of every page, where any visitor can read it. Never add passwords, API keys or personal data. On a site with page caching, one visitor's data can also be served to others.

- **Parameters:**
  - `$data` (`array`): The data for the current page:
    - `apiEndpoint` (`string`): The URL that says which version is current.
    - `postId` (`int|false`): The current post ID. On the page you chose as **Posts page** under **Settings > Reading**, it's the ID of that page. On any other list, such as a category or a homepage that shows your latest posts, it's the ID of the first post.
    - `isDebugActive` (`bool`): Whether Debug Mode is on. Pages then log details to the browser console, but don't reload. Use a real `true` or `false`, since any text turns it on, even `'false'`.
    - `refreshInterval` (`int`): The interval in seconds, after `force_refresh/refresh_interval`.
    - `versionFileUrl` (`string|null`): The URL of the static version file, without a query string, or `null` when the update method is WordPress API.
    - Any other keys are for internal use and can change at any time.
- **Return:** `array`. Anything other than an array is ignored. Keys you remove are put back, and so are the original `apiEndpoint`, `postId` and `refreshInterval` when yours can't be used.
- **Since:** 4.1.0

The Visitor Check on the Troubleshooting page can't follow another address. If you change `apiEndpoint` or `versionFileUrl`, it says that it can't tell what visitors get.

This example only works if the CDN allows requests from your site (the `Access-Control-Allow-Origin` header) and treats each query string as a different file. Otherwise, every check fails there first and then uses the REST API.

```php
// Load the static version file from a CDN.
add_filter(
    'force_refresh/client_data',
    function ( $data ) {
        if ( $data['versionFileUrl'] ) {
            $data['versionFileUrl'] = str_replace( home_url(), 'https://cdn.example.com', $data['versionFileUrl'] );
        }
        return $data;
    }
);
```

### `force_refresh/enqueue_client_script`

Chooses whether the current page loads the script that checks for refreshes. A page without it never reloads, not even when the whole site is refreshed.

- **Parameters:**
  - `$should_enqueue` (`bool`): Whether to load the script. Default `true`.
- **Return:** `bool`. Only `false` turns the script off.
- **Since:** 4.1.0

```php
// Don't interrupt visitors who are checking out.
add_filter(
    'force_refresh/enqueue_client_script',
    function ( $should_enqueue ) {
        return is_page( 'checkout' ) ? false : $should_enqueue;
    }
);
```

[cli-and-rest-api]: Command-Line-and-REST-API.md#what-you-can-rely-on
[client-data]: #force_refreshclient_data
[enqueue-client-script]: #force_refreshenqueue_client_script
[excluded-post-types]: #force_refreshexcluded_post_types
[refresh-interval]: #force_refreshrefresh_interval
[refresh-page]: #force_refresh_page
[refresh-site]: #force_refresh_site
[refreshed]: #force_refreshrefreshed
