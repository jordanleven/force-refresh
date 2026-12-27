<?php
/**
 * Our class responsible for coordinating site and page refreshes.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Counter_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Versions_Storage_Service;

/**
 * Class for refresh operations.
 */
class Refresh_Service {

    const OPTION_LAST_SITE_REFRESH = 'force_refresh_last_site_refresh';

    /**
     * The sources passed to the `force_refresh/refreshed` action. These are public API.
     */
    const SOURCE_BUTTON   = 'button';
    const SOURCE_SCHEDULE = 'schedule';
    const SOURCE_API      = 'api';
    const SOURCE_CLI      = 'cli';

    /**
     * Generate a new version, persist it as the site version, record when that
     * happened, increment the site refresh counter, and return the new version.
     *
     * @param string $source What requested the refresh, one of the SOURCE_* constants.
     *
     * @return string|null The new site version, or null when it could not be saved.
     */
    public static function update_version_site( string $source = self::SOURCE_API ): ?string {
        $version = self::get_new_version();
        if ( ! Versions_Storage_Service::set_site_version( $version ) ) {
            return null;
        }

        update_option( self::OPTION_LAST_SITE_REFRESH, time() );
        Refresh_Counter_Service::increment_site_refresh_count();

        self::do_refreshed_action( 'site', 0, $source );
        return $version;
    }

    /**
     * Get when the whole site was last refreshed, by an admin or on schedule.
     *
     * @return int|null Unix timestamp, or null when no refresh has been recorded.
     */
    public static function get_last_site_refresh(): ?int {
        $value = get_option( self::OPTION_LAST_SITE_REFRESH, null );
        return $value ? (int) $value : null;
    }

    /**
     * Generate a new version, persist it as the page version, increment the
     * page refresh counter, and return the new version.
     *
     * @param int    $page_id The post ID to refresh.
     * @param string $source  What requested the refresh, one of the SOURCE_* constants.
     *
     * @return string|null The new page version, or null when it could not be saved.
     */
    public static function update_version_page( int $page_id, string $source = self::SOURCE_API ): ?string {
        $version = self::get_new_version();
        if ( ! Versions_Storage_Service::set_page_version( $page_id, $version ) ) {
            return null;
        }

        Refresh_Counter_Service::increment_page_refresh_count( $page_id );

        self::do_refreshed_action( 'page', $page_id, $source );
        return $version;
    }

    /**
     * Tell other code that a refresh was saved.
     *
     * @param string $scope   Either 'site' or 'page'.
     * @param int    $post_id The refreshed post ID, or 0 for the whole site.
     * @param string $source  What requested the refresh.
     *
     * @return void
     */
    private static function do_refreshed_action( string $scope, int $post_id, string $source ): void {
        /**
         * Fires once after each refresh of the site or a page, when it has been saved.
         *
         * @since 4.1.0
         *
         * @param string $scope   What was refreshed: 'site' or 'page'.
         * @param int    $post_id The refreshed post ID, or 0 when the whole site was refreshed.
         * @param string $source  What requested the refresh: 'button', 'schedule', 'api' or 'cli'.
         */
        do_action( 'force_refresh/refreshed', $scope, $post_id, $source );
    }

    /**
     * Generate a new unique version string.
     *
     * @return string
     */
    private static function get_new_version(): string {
        return Versions_Storage_Service::get_new_version();
    }
}
