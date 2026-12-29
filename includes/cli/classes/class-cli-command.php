<?php
/**
 * Our WP-CLI command responsible for requesting, scheduling and reporting refreshes.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Cli;

use JordanLeven\Plugins\ForceRefresh\Api\Api_Handler_Admin_Schedule_Refresh_Site;
use JordanLeven\Plugins\ForceRefresh\Services\Options_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Scheduled_Refresh_Failure_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Versions_Storage_Service;

/**
 * Refreshes the browsers of visitors currently viewing your site.
 */
class Cli_Command {

    /**
     * The time format for people, such as 2027-01-31 15:00:00 EST.
     *
     * @var string
     */
    const TIME_FORMAT = 'Y-m-d H:i:s T';

    /**
     * Refreshes every page of the site.
     *
     * ## EXAMPLES
     *
     *     # Refresh every open page after a deploy.
     *     $ wp force-refresh site
     *     Success: You've successfully requested all browsers to refresh.
     *
     *     # Refresh one site of a multisite network.
     *     $ wp force-refresh site --url=https://example.com/shop
     *     Success: You've successfully requested all browsers to refresh.
     *
     * @return void
     */
    public function site(): void {
        self::request_refresh();

        \WP_CLI::success( 'You\'ve successfully requested all browsers to refresh.' );
    }

    /**
     * Refreshes a single published page or post.
     *
     * ## OPTIONS
     *
     * <id|url>
     * : The ID or the full URL of the page or post.
     *
     * ## EXAMPLES
     *
     *     # Refresh a page by its ID.
     *     $ wp force-refresh page 42
     *     Success: You've successfully requested all browsers to refresh https://example.com/menu/
     *
     *     # Refresh a page by its URL.
     *     $ wp force-refresh page https://example.com/menu/
     *     Success: You've successfully requested all browsers to refresh https://example.com/menu/
     *
     * @param array $args The positional arguments.
     *
     * @return void
     */
    public function page( array $args ): void {
        $page_id = self::get_page_id( $args[0] );

        self::request_refresh( $page_id );

        \WP_CLI::success(
            sprintf( 'You\'ve successfully requested all browsers to refresh %s', get_permalink( $page_id ) )
        );
    }

    /**
     * Schedules a refresh of the whole site.
     *
     * Refreshes that are already scheduled are kept, as they are on the Force Refresh admin page.
     * Put quotes around a time that contains spaces.
     *
     * ## OPTIONS
     *
     * <time>
     * : When to refresh, in the site's time zone unless the time includes its own.
     *
     * ## EXAMPLES
     *
     *     # Schedule a refresh for a date and time.
     *     $ wp force-refresh schedule "2027-01-31 15:00"
     *     Success: You've successfully scheduled a site refresh for 2027-01-31 15:00:00 EST (America/New_York).
     *
     *     # Schedule a refresh for early tomorrow morning.
     *     $ wp force-refresh schedule "tomorrow 3am"
     *     Success: You've successfully scheduled a site refresh for 2027-01-16 03:00:00 EST (America/New_York).
     *
     *     # Schedule a refresh with a time in UTC.
     *     $ wp force-refresh schedule 2027-01-31T20:00:00Z
     *     Success: You've successfully scheduled a site refresh for 2027-01-31 15:00:00 EST (America/New_York).
     *
     * @param array $args The positional arguments.
     *
     * @return void
     */
    public function schedule( array $args ): void {
        $timestamp = self::get_timestamp( $args[0] );
        $time      = sprintf( '%s (%s)', wp_date( self::TIME_FORMAT, $timestamp ), wp_timezone_string() );
        $scheduled = Api_Handler_Admin_Schedule_Refresh_Site::schedule_refresh( $timestamp );

        if ( is_wp_error( $scheduled ) ) {
            \WP_CLI::error(
                sprintf( '%s "%s" was read as %s.', $scheduled->get_error_message(), $args[0], $time )
            );
        }

        \WP_CLI::success( sprintf( 'You\'ve successfully scheduled a site refresh for %s.', $time ) );
    }

    /**
     * Shows the last refresh, the scheduled refreshes and how often browsers check for one.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : How to show the status.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     # Show the status.
     *     $ wp force-refresh status
     *     +--------------------------+-------------------------+
     *     | Field                    | Value                   |
     *     +--------------------------+-------------------------+
     *     | site_version             | 1d2f0a6b                |
     *     | last_site_refresh        | 2027-01-15 09:30:00 EST |
     *     | scheduled_refreshes      | 2027-01-31 15:00:00 EST |
     *     | failed_scheduled_refresh | None                    |
     *     | last_cron_run            | 2027-01-15 09:41:12 EST |
     *     | refresh_interval         | 120                     |
     *     +--------------------------+-------------------------+
     *
     *     # Get the status for a script.
     *     $ wp force-refresh status --format=json
     *     {"site_version":"1d2f0a6b","last_site_refresh":"2027-01-15T09:30:00-05:00","scheduled_refreshes":["2027-01-31T15:00:00-05:00"],"failed_scheduled_refresh":null,"last_cron_run":"2027-01-15T09:41:12-05:00","refresh_interval":120}
     *
     * @param array $args       The positional arguments.
     * @param array $assoc_args The named arguments.
     *
     * @return void
     */
    public function status( array $args, array $assoc_args ): void {
        $is_table    = 'json' !== $assoc_args['format'];
        $time_format = $is_table ? self::TIME_FORMAT : 'c';
        $format_time = fn ( ?int $timestamp ) => $timestamp ? wp_date( $time_format, $timestamp ) : null;

        // The admin page lists the latest first. Here the next one to run is first.
        $scheduled_timestamps = array_reverse(
            array_column( Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes(), 'timestamp' )
        );

        $failure = Scheduled_Refresh_Failure_Service::get_failure();

        $status = array(
            'site_version'             => Versions_Storage_Service::get_site_version(),
            'last_site_refresh'        => $format_time( Refresh_Service::get_last_site_refresh() ),
            'scheduled_refreshes'      => array_map( $format_time, $scheduled_timestamps ),
            'failed_scheduled_refresh' => $format_time( $failure['timestamp'] ?? null ),
            'last_cron_run'            => $format_time( Api_Handler_Admin_Schedule_Refresh_Site::get_last_cron_run() ),
            'refresh_interval'         => Options_Storage_Service::get_refresh_interval(),
        );

        if ( $is_table ) {
            $status['last_site_refresh']        = $status['last_site_refresh'] ?? 'Never';
            $status['last_cron_run']            = $status['last_cron_run'] ?? 'Never';
            $status['failed_scheduled_refresh'] = $status['failed_scheduled_refresh'] ?? 'None';
            $status['scheduled_refreshes']      = implode( ', ', $status['scheduled_refreshes'] );
            $status['scheduled_refreshes']      = '' === $status['scheduled_refreshes'] ? 'None' : $status['scheduled_refreshes'];
        }

        $formatter = new \WP_CLI\Formatter( $assoc_args, array_keys( $status ) );
        $formatter->display_item( $status );
    }

    /**
     * Refresh the site or a page, and stop with an error when browsers won't see the refresh.
     *
     * Every refresh requested from the command line goes through here.
     *
     * @param int|null $page_id The post ID to refresh, or null for the whole site.
     *
     * @return void
     */
    private static function request_refresh( ?int $page_id = null ): void {
        $version = null === $page_id
            ? Refresh_Service::update_version_site( Refresh_Service::SOURCE_CLI )
            : Refresh_Service::update_version_page( $page_id, Refresh_Service::SOURCE_CLI );

        if ( ! is_wp_error( $version ) ) {
            return;
        }

        // The command line user may not be able to write the file when the web server can.
        \WP_CLI::error(
            Version_File_Service::ERROR_NOT_UPDATED === $version->get_error_code()
                ? 'The static file could not be updated, so browsers won\'t refresh. Run this command as a user that can write to the uploads directory.'
                : $version->get_error_message()
        );
    }

    /**
     * Get the ID of a page browsers can have open, or stop with an error.
     *
     * @param string $id_or_url The post ID or URL.
     *
     * @return int The post ID.
     */
    private static function get_page_id( string $id_or_url ): int {
        $page_id = ctype_digit( $id_or_url ) ? (int) $id_or_url : self::get_page_id_from_url( $id_or_url );
        $page    = $page_id ? get_post( $page_id ) : null;

        if ( ! $page ) {
            \WP_CLI::error( sprintf( 'No page was found for "%s".', $id_or_url ) );
        }

        if ( ! is_post_type_viewable( $page->post_type )
            || in_array( $page->post_type, WP_FORCE_REFRESH_EXCLUDE_FROM_POST_TYPES, true )
        ) {
            \WP_CLI::error(
                sprintf( '"%s" can\'t be refreshed because its post type is "%s".', $id_or_url, $page->post_type )
            );
        }

        if ( ! is_post_publicly_viewable( $page ) ) {
            \WP_CLI::error(
                sprintf( '"%s" isn\'t published. Its status is "%s".', $id_or_url, get_post_status( $page ) )
            );
        }

        return $page->ID;
    }

    /**
     * Get the ID of the page or post at a URL.
     *
     * @param string $url The URL.
     *
     * @return int The post ID, or 0 when there is none.
     */
    private static function get_page_id_from_url( string $url ): int {
        // WordPress doesn't find the page that lists the latest posts, unless it's a page like any other.
        add_filter( 'pre_option_page_for_posts', '__return_zero' );
        $page_id = url_to_postid( $url );
        remove_filter( 'pre_option_page_for_posts', '__return_zero' );

        return $page_id;
    }

    /**
     * Read a time in the site's time zone, or stop with an error.
     *
     * @param string $time The time to read.
     *
     * @return int The Unix timestamp.
     */
    private static function get_timestamp( string $time ): int {
        try {
            $date = new \DateTimeImmutable( $time, wp_timezone() );
        } catch ( \Exception $exception ) {
            $date = null;
        }

        // PHP moves a date that doesn't exist, such as February 30, to another day with a warning.
        $problems = \DateTimeImmutable::getLastErrors();

        // PHP reads an empty time as now.
        if ( ! $date || '' === trim( $time ) || ( $problems && $problems['warning_count'] ) ) {
            \WP_CLI::error( sprintf( '"%s" isn\'t a valid time. Try a time like "2027-01-31 15:00".', $time ) );
        }

        return $date->getTimestamp();
    }
}
