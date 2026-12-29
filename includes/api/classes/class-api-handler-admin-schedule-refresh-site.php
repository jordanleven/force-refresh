<?php
/**
 * Our API calls responsible for handling requests from admins requesting a scheduled refresh.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use JordanLeven\Plugins\ForceRefresh\Api\Api_Handler_Admin;
use JordanLeven\Plugins\ForceRefresh\Api\Interfaces\Api_Handler_Admin_Interface;
use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Scheduled_Refresh_Failure_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Versions_Storage_Service;

/**
 * Main class controller.
 */
class Api_Handler_Admin_Schedule_Refresh_Site extends Api_Handler_Admin implements Api_Handler_Admin_Interface {

    /**
     * The path for this endpoint.
     *
     * @var string
     */
    const ENDPOINT_PATH = '/schedule-site-version';

    /**
     * The version for this endpoint.
     *
     * @var int
     */
    const ENDPOINT_VERSION = 1;

    const ACTION_NAME_SCHEDULE_REFRESH_SITE = 'force_refresh_scheduled_site_refresh';

    const ENDPOINT_PATH_CRON_STATUS = '/cron-status';

    const ENDPOINT_PATH_FAILURE = '/failed-scheduled-refresh';

    /**
     * How often to try a scheduled refresh, including the first time.
     *
     * With the delay below, this outlasts a short database problem, such as a restart. Trying much
     * longer would reload visitors' pages at a time the administrator didn't choose.
     */
    const MAX_TRIES = 4;

    /**
     * How long to wait between tries. Many sites with a real cron job run it every five minutes.
     */
    const RETRY_DELAY_IN_SECONDS = 5 * MINUTE_IN_SECONDS;

    const OPTION_NAME_LAST_CRON_RUN = 'force_refresh_last_cron_run';

    /**
     * Method for registering the endpoints for this class.
     *
     * @return void
     */
    public function register_routes(): void {
        self::register_rest_endpoint(
            self::ENDPOINT_PATH,
            self::ENDPOINT_VERSION,
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_scheduled_refreshes_site' ),
                    'permission_callback' => $this->get_admin_permission_callback(),
                ),
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'schedule_refresh_site' ),
                    'permission_callback' => $this->get_admin_permission_callback(),
                ),
            ),
        );

        self::register_rest_endpoint(
            self::ENDPOINT_PATH_CRON_STATUS,
            self::ENDPOINT_VERSION,
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_cron_status' ),
                'permission_callback' => $this->get_admin_permission_callback(),
            ),
        );

        self::register_rest_endpoint(
            self::ENDPOINT_PATH_FAILURE . '/(?P<timestamp>\d+)',
            self::ENDPOINT_VERSION,
            array(
                'methods'             => \WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'dismiss_failed_scheduled_refresh' ),
                'permission_callback' => $this->get_admin_permission_callback(),
            ),
        );

        // Register DELETE endpoint with ID path parameter.
        self::register_rest_endpoint(
            self::ENDPOINT_PATH . '/(?P<id>[a-f0-9\-]+)',
            self::ENDPOINT_VERSION,
            array(
                array(
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_schedule_refresh_site' ),
                    'permission_callback' => $this->get_admin_permission_callback(),
                    'args'                => array(
                        'id' => array(
                            'description' => 'The unique identifier of the scheduled refresh.',
                            'type'        => 'string',
                            'required'    => true,
                        ),
                    ),
                ),
            ),
        );
    }

    /**
     * Method for registering all of our actions.
     *
     * @return  void
     */
    public function register_actions(): void {
        add_action( 'init', array( $this, 'track_cron_run' ) );
        add_action( self::ACTION_NAME_SCHEDULE_REFRESH_SITE, array( $this, 'executeSiteRefresh' ), 10, 2 );
    }

    /**
     * Record the most recent WordPress cron request timestamp.
     *
     * @return void
     */
    public function track_cron_run(): void {
        if ( ! wp_doing_cron() ) {
            return;
        }

        self::save_last_cron_run( time() );
    }

    /**
     * Method for executing a scheduled site refresh.
     *
     * One that fails is scheduled again, or reported on the Force Refresh page after the last try.
     *
     * @param string $uuid  The UUID for the scheduled refresh.
     * @param array  $retry For another try, what `schedule_next_try` saved about the earlier ones.
     *
     * @return  void
     */
    public function executeSiteRefresh( string $uuid, array $retry = array() ): void {
        $site_version = Versions_Storage_Service::get_site_version();

        if ( $retry ) {
            // Another refresh has reached visitors in the meantime, so they don't have to reload again.
            if ( (int) Refresh_Service::get_last_site_refresh() >= $retry['first_tried'] ) {
                return;
            }

            // One that was saved but isn't recorded can have reached them too, so keep its version.
            if ( $site_version !== $retry['previous_version'] ) {
                $retry['version'] = $site_version;
            }
        } else {
            $retry = array(
                'tries'            => 0,
                'first_tried'      => time(),
                'previous_version' => $site_version,
                // Every try has the same version, because one that seemed to fail can still have reached visitors.
                'version'          => Versions_Storage_Service::get_new_version(),
            );
        }

        $result = Refresh_Service::update_version_site( Refresh_Service::SOURCE_SCHEDULE, $retry['version'] );

        if ( ! is_wp_error( $result ) ) {
            return;
        }

        ++$retry['tries'];
        if ( ! self::is_due( $uuid ) && $retry['tries'] < self::MAX_TRIES && self::schedule_next_try( $uuid, $retry ) ) {
            return;
        }

        Scheduled_Refresh_Failure_Service::record( $retry['first_tried'], $result );
    }

    /**
     * Whether WordPress will run a refresh again itself.
     *
     * It takes an event off the list before running it, but can't when the database saves nothing.
     *
     * @param string $uuid The UUID for the scheduled refresh.
     *
     * @return bool
     */
    private static function is_due( string $uuid ): bool {
        foreach ( self::get_scheduled_refreshes() as $scheduled_refresh ) {
            if ( $uuid === $scheduled_refresh['id'] && $scheduled_refresh['timestamp'] <= time() ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Schedule a refresh that failed again, under the same ID.
     *
     * @param string $uuid  The UUID for the scheduled refresh.
     * @param array  $retry What the next try has to know.
     *
     * @return bool False when it could not be scheduled.
     */
    private static function schedule_next_try( string $uuid, array $retry ): bool {
        return (bool) wp_schedule_single_event(
            time() + self::RETRY_DELAY_IN_SECONDS,
            self::ACTION_NAME_SCHEDULE_REFRESH_SITE,
            array( $uuid, $retry )
        );
    }

    /**
     * Method for getting the timestamp of the last cron execution.
     *
     * @return int|null Unix timestamp of the last run, or null if never run.
     */
    public static function get_last_cron_run(): ?int {
        $value = get_option( self::OPTION_NAME_LAST_CRON_RUN, null );
        return null !== $value ? (int) $value : null;
    }

    /**
     * Persist the latest tracked cron run timestamp.
     *
     * @param int $timestamp The Unix timestamp for the cron run.
     *
     * @return void
     */
    private static function save_last_cron_run( int $timestamp ): void {
        update_option( self::OPTION_NAME_LAST_CRON_RUN, $timestamp );
    }

    /**
     * Method to get all scheduled refreshes from a cron event.
     *
     * @param array $cron_event The cron event.
     * @param int   $timestamp  The Unix timestamp for the event.
     *
     * @return array The scheduled refreshes
     */
    public static function get_scheduled_refreshes_from_cron_event( array $cron_event, int $timestamp ) {
        $scheduled_refreshes = array();
        foreach ( $cron_event as $event_name => $event_data ) {
            if ( self::ACTION_NAME_SCHEDULE_REFRESH_SITE === $event_name ) {
                foreach ( $event_data as $event ) {
                    array_push(
                        $scheduled_refreshes,
                        array(
                            'timestamp' => $timestamp,
                            'id'        => $event['args'][0],
                        )
                    );
                }
            }
        }

        return $scheduled_refreshes;
    }

    /**
     * Method for getting all scheduled refresh.
     *
     * @return mixed The scheduled events.
     */
    public static function get_scheduled_refreshes() {
        $scheduled_refreshes = array();
        $cron                = get_option( 'cron' );

        if ( ! is_array( $cron ) ) {
            return $scheduled_refreshes;
        }

        foreach ( $cron as $timestamp => $cron_event ) {
            if ( ! is_array( $cron_event ) ) {
                continue;
            }

            $scheduled_refreshes = array_merge(
                $scheduled_refreshes,
                self::get_scheduled_refreshes_from_cron_event( $cron_event, (int) $timestamp ),
            );
        }

        return self::sort_scheduled_refreshes_by_timestamp_desc( $scheduled_refreshes );
    }

    /**
     * Sort scheduled refreshes by timestamp in descending order (newest first).
     *
     * @param array $scheduled_refreshes Array of scheduled refresh items.
     *
     * @return array Sorted scheduled refreshes.
     */
    public static function sort_scheduled_refreshes_by_timestamp_desc( array $scheduled_refreshes ): array {
        usort(
            $scheduled_refreshes,
            function ( $a, $b ) {
                return $b['timestamp'] - $a['timestamp'];
            }
        );

        return $scheduled_refreshes;
    }

    /**
     * Method for getting all scheduled refreshes.
     *
     * @return \WP_REST_Response
     */
    public function get_scheduled_refreshes_site(): \WP_REST_Response {
        return $this->return_api_response(
            \WP_Http::OK,
            'Successfully retrieved scheduled refreshes.',
            array(
                'scheduled_refreshes'      => self::get_scheduled_refreshes(),
                'last_site_refresh'        => Refresh_Service::get_last_site_refresh(),
                'failed_scheduled_refresh' => Scheduled_Refresh_Failure_Service::get_failure(),
            )
        );
    }

    /**
     * Method for dismissing the report of a scheduled refresh that failed.
     *
     * @param \WP_REST_Request $request The request object.
     *
     * @return \WP_REST_Response
     */
    public function dismiss_failed_scheduled_refresh( \WP_REST_Request $request ): \WP_REST_Response {
        if ( ! Scheduled_Refresh_Failure_Service::dismiss( (int) $request->get_param( 'timestamp' ) ) ) {
            return $this->return_api_response(
                \WP_Http::INTERNAL_SERVER_ERROR,
                'Failed to dismiss the failed scheduled refresh.'
            );
        }

        return $this->return_api_response(
            \WP_Http::ACCEPTED,
            'You\'ve successfully dismissed the failed scheduled refresh.',
            // Another one can have failed since the page was opened.
            array( 'failed_scheduled_refresh' => Scheduled_Refresh_Failure_Service::get_failure() )
        );
    }

    /**
     * Method for deleting a scheduled refresh.
     *
     * @param \WP_REST_Request $request The request object.
     *
     * @return \WP_REST_Response
     */
    public function delete_schedule_refresh_site( \WP_REST_Request $request ): \WP_REST_Response {
        $id = $request->get_param( 'id' ) ?? null;

        // Validate ID is provided.
        if ( empty( $id ) ) {
            return $this->return_api_response(
                \WP_Http::BAD_REQUEST,
                'Missing schedule ID.',
                array()
            );
        }

        // Check if the scheduled event exists before attempting to delete.
        $cron         = get_option( 'cron' );
        $event_exists = false;
        $event_args   = array( $id );

        if ( is_array( $cron ) ) {
            foreach ( $cron as $cron_event ) {
                if ( ! is_array( $cron_event ) ) {
                    continue;
                }

                if ( isset( $cron_event[ self::ACTION_NAME_SCHEDULE_REFRESH_SITE ] ) ) {
                    foreach ( $cron_event[ self::ACTION_NAME_SCHEDULE_REFRESH_SITE ] as $event ) {
                        if ( isset( $event['args'][0] ) && $event['args'][0] === $id ) {
                            $event_exists = true;
                            // A refresh that is tried again has more arguments than its ID.
                            $event_args = $event['args'];
                            break 2;
                        }
                    }
                }
            }
        }

        // Return 404 if event doesn't exist.
        if ( ! $event_exists ) {
            return $this->return_api_response(
                \WP_Http::NOT_FOUND,
                'Scheduled refresh not found.',
                array( 'id' => $id )
            );
        }

        // Attempt to delete the scheduled hook.
        $deleted = wp_clear_scheduled_hook( self::ACTION_NAME_SCHEDULE_REFRESH_SITE, $event_args );

        // Check if deletion was successful.
        if ( ! $deleted ) {
            return $this->return_api_response(
                \WP_Http::INTERNAL_SERVER_ERROR,
                'Failed to delete scheduled refresh.',
                array( 'id' => $id )
            );
        }

        // Successfully deleted.
        return $this->return_api_response(
            \WP_Http::ACCEPTED,
            'You\'ve successfully deleted a site refresh.',
            array(
                'id' => $id,
            )
        );
    }

    /**
     * Method for scheduling a site refresh.
     *
     * @param \WP_REST_Request $request The request object.
     *
     * @return \WP_REST_Response
     */
    public function schedule_refresh_site( \WP_REST_Request $request ): \WP_REST_Response {
        $scheduled_refresh = $request->get_param( 'schedule_refresh_timestamp' ) ?? null;

        // Validate timestamp is provided.
        if ( empty( $scheduled_refresh ) ) {
            return $this->return_api_response(
                \WP_Http::BAD_REQUEST,
                'Missing required parameter: schedule_refresh_timestamp',
                array()
            );
        }

        // Parse the timestamp.
        $scheduled_refresh_time = strtotime( $scheduled_refresh );

        // Validate timestamp is valid.
        if ( false === $scheduled_refresh_time ) {
            return $this->return_api_response(
                \WP_Http::BAD_REQUEST,
                'Invalid timestamp format.',
                array()
            );
        }

        $scheduled = self::schedule_refresh( $scheduled_refresh_time );

        if ( is_wp_error( $scheduled ) ) {
            return $this->return_api_response(
                $scheduled->get_error_data()['status'],
                $scheduled->get_error_message(),
                array()
            );
        }

        return $this->return_api_response(
            \WP_Http::CREATED,
            'You\'ve successfully scheduled a site refresh.',
            array(
                'scheduled_refresh_time' => $scheduled_refresh_time,
                'id'                     => $scheduled,
            )
        );
    }

    /**
     * Schedule a site refresh, alongside any that are already scheduled.
     *
     * @param int $timestamp The Unix timestamp to refresh at.
     *
     * @return string|\WP_Error The UUID for the scheduled refresh, or an error with an HTTP status.
     */
    public static function schedule_refresh( int $timestamp ) {
        // Validate timestamp is in the future.
        if ( $timestamp <= time() ) {
            return new \WP_Error(
                'force_refresh_schedule_in_past',
                'Scheduled time must be in the future.',
                array( 'status' => \WP_Http::BAD_REQUEST )
            );
        }

        $uuid = wp_generate_uuid4();

        // Attempt to schedule the event.
        $scheduled = wp_schedule_single_event( $timestamp, self::ACTION_NAME_SCHEDULE_REFRESH_SITE, array( $uuid ) );

        // Check if scheduling was successful.
        if ( false === $scheduled ) {
            return new \WP_Error(
                'force_refresh_schedule_failed',
                'Failed to schedule refresh.',
                array( 'status' => \WP_Http::INTERNAL_SERVER_ERROR )
            );
        }

        return $uuid;
    }

    /**
     * Returns the cron status for this site.
     *
     * @return \WP_REST_Response
     */
    public function get_cron_status(): \WP_REST_Response {
        return $this->return_api_response(
            \WP_Http::OK,
            'Successfully retrieved cron status.',
            array(
                'last_cron_run' => self::get_last_cron_run(),
            )
        );
    }

    /**
     * Method for getting the endpoint for this service.
     *
     * @return  string  The service endpoint.
     */
    public static function get_rest_endpoint(): string {
        return self::get_formatted_rest_endpoint( self::ENDPOINT_PATH, self::ENDPOINT_VERSION );
    }

    /**
     * Method for getting the cron status endpoint.
     *
     * @return string The cron status endpoint.
     */
    public static function get_rest_endpoint_cron_status(): string {
        return self::get_formatted_rest_endpoint( self::ENDPOINT_PATH_CRON_STATUS, self::ENDPOINT_VERSION );
    }

    /**
     * Method for getting the endpoint for a scheduled refresh that failed.
     *
     * @return string The endpoint.
     */
    public static function get_rest_endpoint_failure(): string {
        return self::get_formatted_rest_endpoint( self::ENDPOINT_PATH_FAILURE, self::ENDPOINT_VERSION );
    }
}
