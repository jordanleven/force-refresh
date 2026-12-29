<?php
/**
 * The actions to register and enqueue all of our client-side JavaScript
 * to request site versions.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh;

use JordanLeven\Plugins\ForceRefresh\Api\Api_Handler_Client;
use JordanLeven\Plugins\ForceRefresh\Services\Debug_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Feature_Flag_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Options_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Versions_Storage_Service;

/**
 * Validate a refresh interval that came from a filter.
 *
 * @param mixed $interval       The filtered interval.
 * @param int   $saved_interval The interval to use when the filtered one isn't valid.
 *
 * @return int The refresh interval in seconds.
 */
function get_valid_refresh_interval( $interval, int $saved_interval ): int {
    $is_valid = is_numeric( $interval )
        && $interval >= REFRESH_INTERVAL_CUSTOM_MINIMUM_IN_SECONDS
        && $interval <= REFRESH_INTERVAL_CUSTOM_MAXIMUM_IN_SECONDS;

    return $is_valid ? (int) $interval : $saved_interval;
}

/**
 * Get how often the current page checks for a refresh.
 *
 * @return int The refresh interval in seconds.
 */
function get_client_refresh_interval(): int {
    $saved_interval = Options_Storage_Service::get_refresh_interval();

    /**
     * Filters how often the current page checks for a refresh.
     *
     * Must be a number from 30 to 14400 (four hours). Anything else is ignored.
     *
     * @since 4.1.0
     *
     * @param int $interval The interval in seconds, from the Force Refresh settings.
     */
    $interval = apply_filters( 'force_refresh/refresh_interval', $saved_interval );

    return get_valid_refresh_interval( $interval, $saved_interval );
}

/**
 * Validate the filtered client data, so that a bad filter can't stop pages from refreshing.
 *
 * @param mixed $filtered The filtered data.
 * @param array $data     The data before it was filtered.
 *
 * @return array
 */
function get_valid_client_data( $filtered, array $data ): array {
    if ( ! is_array( $filtered ) || false === wp_json_encode( $filtered ) ) {
        return $data;
    }

    // Put back anything that was removed.
    $filtered += $data;

    if ( ! is_string( $filtered['apiEndpoint'] ) || '' === $filtered['apiEndpoint'] ) {
        $filtered['apiEndpoint'] = $data['apiEndpoint'];
    }

    // Browsers treat an empty array as an ID.
    if ( is_array( $filtered['postId'] ) || ( $filtered['postId'] && ! is_numeric( $filtered['postId'] ) ) ) {
        $filtered['postId'] = $data['postId'];
    }

    $filtered['refreshInterval'] = get_valid_refresh_interval( $filtered['refreshInterval'], $data['refreshInterval'] );

    return $filtered;
}

/**
 * Get the ID of the page or post that the current page checks for refreshes of.
 *
 * @return int|false False when there is none, such as for a search without results.
 */
function get_client_post_id() {
    // On the page that lists the latest posts, the current post is the first one in the list. The
    // homepage can list them without being a page, and then has no queried object.
    $posts_page_id = is_home() ? get_queried_object_id() : 0;

    return $posts_page_id ? $posts_page_id : get_the_ID();
}

/**
 * Build the localized data array passed to the client JS.
 *
 * @return array
 */
function get_client_localized_data(): array {
    $use_static_file_polling = Options_Storage_Service::get_use_static_file_polling();

    $data = array(
        'apiEndpoint'     => Api_Handler_Client::get_rest_endpoint(),
        'postId'          => get_client_post_id(),
        'isDebugActive'   => Debug_Storage_Service::debug_mode_is_active(),
        'refreshInterval' => get_client_refresh_interval(),
        'featureFlags'    => Feature_Flag_Service::get_all(),
        'versionFileUrl'  => $use_static_file_polling ? Version_File_Service::get_public_url() : null,
    );

    /**
     * Filters the data passed to the script that checks for refreshes.
     *
     * This is printed in the HTML of every page, where any visitor can read it. Never add
     * passwords, API keys or personal data.
     *
     * @since 4.1.0
     *
     * @param array $data The data for the current page.
     */
    $filtered = apply_filters( 'force_refresh/client_data', $data );

    return get_valid_client_data( $filtered, $data );
}

/**
 * Build everything printed in the page for the client JS.
 *
 * The client doesn't use the site version. It dates the HTML, so the visitor check can spot an
 * old cached page. It's added after the filter, since a changed value would make an up-to-date
 * page look old.
 *
 * @return array
 */
function get_client_script_data(): array {
    return array_merge(
        get_client_localized_data(),
        array( 'siteVersion' => Versions_Storage_Service::get_site_version() )
    );
}

/**
 * Whether the current page should check for refreshes.
 *
 * @return bool
 */
function should_enqueue_client_script(): bool {
    /**
     * Filters whether the current page loads the script that checks for refreshes.
     *
     * Only false turns it off, so a callback that forgets to return a value doesn't.
     *
     * @since 4.1.0
     *
     * @param bool $should_enqueue Whether to load the script. Default true.
     */
    return false !== apply_filters( 'force_refresh/enqueue_client_script', true );
}

/**
 * Add the script that checks for refreshes to the current page.
 *
 * @return void
 */
function enqueue_client_script(): void {
    if ( ! should_enqueue_client_script() ) {
        return;
    }

    // Include the normal JS.
    add_script( 'force-refresh-js', '/dist/js/force-refresh.js', true );
    // Localize the admin ajax URL. This doesn't sound like the best idea but WP is into
    // it (https://codex.wordpress.org/AJAX_in_Plugins).
    wp_localize_script(
        'force-refresh-js',
        'forceRefreshLocalizedData',
        get_client_script_data()
    );
    // Now that it's registered, enqueue the script.
    wp_enqueue_script( 'force-refresh-js' );
}

// Add the script for normal front-facing pages (non-admin).
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_client_script' );
