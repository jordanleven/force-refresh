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
     * Generate a new version, persist it as the site version, record when that
     * happened, increment the site refresh counter, and return the new version.
     *
     * @return string|null The new site version, or null when it could not be saved.
     */
    public static function update_version_site(): ?string {
        $version = self::get_new_version();
        if ( ! Versions_Storage_Service::set_site_version( $version ) ) {
            return null;
        }

        update_option( self::OPTION_LAST_SITE_REFRESH, time() );
        Refresh_Counter_Service::increment_site_refresh_count();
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
     * @param int $page_id The post ID to refresh.
     *
     * @return string|null The new page version, or null when it could not be saved.
     */
    public static function update_version_page( int $page_id ): ?string {
        $version = self::get_new_version();
        if ( ! Versions_Storage_Service::set_page_version( $page_id, $version ) ) {
            return null;
        }

        Refresh_Counter_Service::increment_page_refresh_count( $page_id );
        return $version;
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
