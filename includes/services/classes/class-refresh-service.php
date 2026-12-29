<?php
/**
 * Our class responsible for coordinating site and page refreshes.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Counter_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;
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

    const ERROR_NOT_SAVED = 'refresh_not_saved';

    /**
     * Generate a new version, persist it as the site version, record when that
     * happened, increment the site refresh counter, and return the new version.
     *
     * Only a refresh that browsers can get is recorded and counted.
     *
     * @param string      $source  What requested the refresh, one of the SOURCE_* constants.
     * @param string|null $version The version to use, for a refresh that is tried more than once.
     *
     * @return string|\WP_Error The new site version, or why browsers can't get it.
     */
    public static function update_version_site( string $source = self::SOURCE_API, ?string $version = null ) {
        $version = $version ?? self::get_new_version();
        $error   = self::get_error( Versions_Storage_Service::set_site_version( $version ) );
        if ( $error ) {
            return $error;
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
     * Only a refresh that browsers can get is counted.
     *
     * @param int    $page_id The post ID to refresh.
     * @param string $source  What requested the refresh, one of the SOURCE_* constants.
     *
     * @return string|\WP_Error The new page version, or why browsers can't get it.
     */
    public static function update_version_page( int $page_id, string $source = self::SOURCE_API ) {
        $version = self::get_new_version();
        $error   = self::get_error( Versions_Storage_Service::set_page_version( $page_id, $version ) );
        if ( $error ) {
            return $error;
        }

        Refresh_Counter_Service::increment_page_refresh_count( $page_id );

        self::do_refreshed_action( 'page', $page_id, $source );
        return $version;
    }

    /**
     * Make a new version available to browsers, and get what went wrong.
     *
     * Every refresh goes through here, so each way to request one can report the same errors.
     *
     * @param bool $is_saved Whether the new version was saved.
     *
     * @return \WP_Error|null Null when browsers can get the new version.
     */
    private static function get_error( bool $is_saved ): ?\WP_Error {
        if ( ! $is_saved ) {
            return new \WP_Error(
                self::ERROR_NOT_SAVED,
                'The refresh could not be saved, so browsers won\'t refresh. Please try again.'
            );
        }

        if ( ! Versions_Storage_Service::publish_versions() ) {
            return new \WP_Error(
                Version_File_Service::ERROR_NOT_UPDATED,
                'The refresh was saved, but browsers won\'t get it because the static file could not be updated. Make the force-refresh folder in the uploads folder writable for the web server, then refresh again.'
            );
        }

        return null;
    }

    /**
     * Tell other code about a refresh that browsers can get.
     *
     * @param string $scope   Either 'site' or 'page'.
     * @param int    $post_id The refreshed post ID, or 0 for the whole site.
     * @param string $source  What requested the refresh.
     *
     * @return void
     */
    private static function do_refreshed_action( string $scope, int $post_id, string $source ): void {
        /**
         * Fires once after each refresh of the site or a page, when browsers can get it.
         *
         * It doesn't fire when the refresh could not be saved, or when the static file that browsers
         * read could not be updated.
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
