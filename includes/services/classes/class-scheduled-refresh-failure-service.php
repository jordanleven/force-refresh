<?php
/**
 * Our class responsible for remembering a scheduled refresh that failed.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Versions_Storage_Service;

/**
 * Class for telling administrators about a scheduled refresh that failed, since nobody sees it happen.
 */
class Scheduled_Refresh_Failure_Service {

    const OPTION_FAILURE = 'force_refresh_failed_scheduled_refresh';

    /**
     * Remember the latest scheduled refresh that failed.
     *
     * @param int       $timestamp When the refresh was first tried.
     * @param \WP_Error $error     Why it failed.
     *
     * @return void
     */
    public static function record( int $timestamp, \WP_Error $error ): void {
        $failure = array(
            'timestamp' => $timestamp,
            'code'      => $error->get_error_code(),
        );

        if ( update_option( self::OPTION_FAILURE, $failure, false ) || get_option( self::OPTION_FAILURE ) === $failure ) {
            return;
        }

        // The database that couldn't save the refresh often can't save this either.
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- There is nowhere else left to report it.
        error_log( sprintf( 'Force Refresh: a scheduled refresh failed, and this could not be shown in the WordPress admin. %s', $error->get_error_message() ) );
    }

    /**
     * Get the latest scheduled refresh that failed, unless it no longer matters.
     *
     * @return array|null When it was first tried and the error code, or null when there is nothing to report.
     */
    public static function get_failure(): ?array {
        $failure = get_option( self::OPTION_FAILURE );

        if ( ! is_array( $failure ) ) {
            return null;
        }

        // A refresh that isn't in the static file was saved, so visitors get it once the file is updated or removed.
        if ( (int) Refresh_Service::get_last_site_refresh() >= $failure['timestamp']
            || ( Version_File_Service::ERROR_NOT_UPDATED === $failure['code'] && Versions_Storage_Service::can_browsers_get_versions() )
        ) {
            // The file can be outdated again later, which has nothing to do with this refresh.
            self::dismiss( $failure['timestamp'] );
            return null;
        }

        return $failure;
    }

    /**
     * Forget a failure, for every administrator. A later one is kept.
     *
     * @param int $timestamp When the refresh was first tried.
     *
     * @return bool False when it could not be forgotten.
     */
    public static function dismiss( int $timestamp ): bool {
        $failure = get_option( self::OPTION_FAILURE );

        return ! is_array( $failure )
            || $timestamp !== $failure['timestamp']
            || delete_option( self::OPTION_FAILURE );
    }
}
