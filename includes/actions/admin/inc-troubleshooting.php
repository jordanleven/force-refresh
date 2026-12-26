<?php
/**
 * Functions to help troubleshoot installations of Force Refresh.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh;

if ( ! function_exists( 'plugins_api' ) ) {
    require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
}

const TRANSIENT_LATEST_PLUGIN_VERSION      = 'force_refresh_latest_plugin_version';
const LATEST_PLUGIN_VERSION_TTL            = 12 * HOUR_IN_SECONDS;
const LATEST_PLUGIN_VERSION_TTL_ON_FAILURE = 15 * MINUTE_IN_SECONDS;

/**
 * Function to get the latest version of Force Refresh from the WordPress repository.
 *
 * The page waits for this request, so both answers and failures are remembered.
 *
 * @return  mixed Either null (if unable to get the version) or a string.
 */
function get_latest_plugin_version() {
    // Kept in an array, so a remembered failure (null) differs from no transient (false).
    $remembered = get_transient( TRANSIENT_LATEST_PLUGIN_VERSION );

    if ( is_array( $remembered ) && array_key_exists( 'version', $remembered ) ) {
        return $remembered['version'];
    }

    $version = fetch_latest_plugin_version();

    set_transient(
        TRANSIENT_LATEST_PLUGIN_VERSION,
        array( 'version' => $version ),
        null === $version ? LATEST_PLUGIN_VERSION_TTL_ON_FAILURE : LATEST_PLUGIN_VERSION_TTL
    );

    return $version;
}

/**
 * Function to ask the WordPress repository for the latest version of Force Refresh.
 *
 * @return  mixed Either null (if unable to get the version) or a string.
 */
function fetch_latest_plugin_version() {
    $args = array(
        'slug'   => WP_FORCE_REFRESH_REPOSITORY_SLUG,
        'fields' => array( 'version' => true ),
    );

    $call_api = plugins_api( 'plugin_information', $args );

    if ( ! is_wp_error( $call_api ) && ! empty( $call_api->version ) ) {
        return $call_api->version;
    }

    return null;
}
