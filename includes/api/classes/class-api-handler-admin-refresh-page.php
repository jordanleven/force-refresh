<?php
/**
 * Our API calls responsible for handling requests from admins requesting a refresh for the page.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use JordanLeven\Plugins\ForceRefresh\Api\Api_Handler_Admin;
use JordanLeven\Plugins\ForceRefresh\Api\Interfaces\Api_Handler_Admin_Interface;
use JordanLeven\Plugins\ForceRefresh\Services\Options_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Service;

/**
 * Main class controller.
 */
class Api_Handler_Admin_Refresh_Page extends Api_Handler_Admin implements Api_Handler_Admin_Interface {

    /**
     * The path for this endpoint.
     *
     * @var string
     */
    const ENDPOINT_PATH = '/page-version';

    /**
     * The version for this endpoint.
     *
     * @var int
     */
    const ENDPOINT_VERSION = 1;

    /**
     * The error code for a request without the ID of an existing post.
     *
     * @var string
     */
    const ERROR_INVALID_POST_ID = 'invalid_post_id';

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
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'refresh_page' ),
                'permission_callback' => $this->get_admin_permission_callback(),
            ),
        );
    }

    /**
     * Method for refreshing the page version.
     *
     * @param \WP_REST_Request $request The request object.
     *
     * @return \WP_REST_Response
     */
    public function refresh_page( \WP_REST_Request $request ): \WP_REST_Response {
        $page_id       = $request->get_param( 'postId' );
        $error_message = $this->get_page_id_error( $page_id );

        if ( $error_message ) {
            return $this->return_api_response(
                \WP_Http::BAD_REQUEST,
                $error_message,
                array( 'code' => self::ERROR_INVALID_POST_ID )
            );
        }

        $page_version = Refresh_Service::update_version_page( (int) $page_id, Refresh_Service::SOURCE_BUTTON );

        if ( is_wp_error( $page_version ) ) {
            return $this->return_api_response(
                \WP_Http::INTERNAL_SERVER_ERROR,
                $page_version->get_error_message(),
                array( 'code' => $page_version->get_error_code() )
            );
        }

        return $this->return_api_response(
            \WP_Http::CREATED,
            'You\'ve successfully requested all browsers to refresh this page.',
            array(
                'new_page_version' => $page_version,
                'page_id'          => $page_id,
                'refresh_interval' => Options_Storage_Service::get_refresh_interval(),
            )
        );
    }

    /**
     * Method for checking the post ID in a request.
     *
     * @param mixed $page_id The ID in the request. IDs in form data are text.
     *
     * @return string|null What is wrong with the ID, or null when the post exists.
     */
    private function get_page_id_error( $page_id ): ?string {
        if ( null === $page_id || '' === $page_id ) {
            return 'The postId is missing. Send the ID of the page or post to refresh.';
        }

        // The loose comparison finds fractions, since both sides are numbers.
        // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
        if ( ! is_numeric( $page_id ) || (int) $page_id != $page_id || (int) $page_id < 1 ) {
            return 'The postId isn\'t valid. Send the ID of the page or post as a whole number, such as 42.';
        }

        if ( ! get_post( (int) $page_id ) ) {
            return sprintf( 'No page or post has the ID %d.', $page_id );
        }

        return null;
    }

    /**
     * Method for getting the endpoint for this service.
     *
     * @return  string  The service endpoint.
     */
    public static function get_rest_endpoint(): string {
        return self::get_formatted_rest_endpoint( self::ENDPOINT_PATH, self::ENDPOINT_VERSION );
    }
}
