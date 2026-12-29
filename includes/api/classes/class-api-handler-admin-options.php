<?php
/**
 * Our API calls responsible for handling requests from admins requesting a refresh for the site.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use JordanLeven\Plugins\ForceRefresh\Api\Api_Handler_Admin;
use JordanLeven\Plugins\ForceRefresh\Api\Interfaces\Api_Handler_Admin_Interface;
use JordanLeven\Plugins\ForceRefresh\Services\Options_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Versions_Storage_Service;

/**
 * Main class controller.
 */
class Api_Handler_Admin_Options extends Api_Handler_Admin implements Api_Handler_Admin_Interface {

    /**
     * The path for this endpoint.
     *
     * @var string
     */
    const ENDPOINT_PATH = '/options';

    /**
     * The version for this endpoint.
     *
     * @var int
     */
    const ENDPOINT_VERSION = 1;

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
                'methods'             => \WP_REST_Server::EDITABLE,
                'callback'            => array( $this, 'save_options' ),
                'permission_callback' => $this->get_admin_permission_callback(),
            ),
        );
    }

    /**
     * Method for saving options
     *
     * @param \WP_REST_Request $request The WP ReST request.
     *
     * @return \WP_REST_Response
     */
    public function save_options( \WP_REST_Request $request ): \WP_REST_Response {
        $show_refresh_in_admin_bar = $request->get_param( 'show_refresh_in_admin_bar' ) ?? null;
        $refresh_interval          = $request->get_param( 'refresh_interval' ) ?? null;
        $use_static_file_polling   = $request->get_param( 'use_static_file_polling' ) ?? null;

        // Turning on the static file only makes sense when it can be written, so check that first.
        if ( $use_static_file_polling
            && ! Options_Storage_Service::get_use_static_file_polling()
            && ! Versions_Storage_Service::sync_version_file()
        ) {
            return $this->return_api_response(
                \WP_Http::INTERNAL_SERVER_ERROR,
                'The options were not saved because the static file could not be written. Make the uploads folder, and the force-refresh folder in it, writable for the web server.',
                array( 'code' => Version_File_Service::ERROR_NOT_UPDATED )
            );
        }

        if ( null !== $show_refresh_in_admin_bar ) {
            Options_Storage_Service::set_option_show_in_admin_bar( $show_refresh_in_admin_bar );
        }

        if ( null !== $refresh_interval ) {
            Options_Storage_Service::set_option_refresh_interval( $refresh_interval );
        }

        if ( null !== $use_static_file_polling
            && ! Options_Storage_Service::set_use_static_file_polling( (bool) $use_static_file_polling )
        ) {
            return $this->return_api_response(
                \WP_Http::CREATED,
                'The options were saved, but the old static file could not be removed. Pages that are already open keep reading it, so they miss refreshes until they are reloaded. Make the force-refresh folder in the uploads folder writable for the web server, then save the options again.',
                array( 'code' => Version_File_Service::ERROR_NOT_REMOVED )
            );
        }

        // Only now do refreshes update the file, so this adds one that was saved since the check above.
        if ( $use_static_file_polling
            && ! Versions_Storage_Service::sync_version_file()
            && Version_File_Service::may_be_in_use()
        ) {
            return $this->return_api_response(
                \WP_Http::CREATED,
                'The options were saved, but browsers won\'t get refreshes because the static file could not be updated. Make the force-refresh folder in the uploads folder writable for the web server.',
                array( 'code' => Version_File_Service::ERROR_NOT_UPDATED )
            );
        }

        return $this->return_api_response(
            \WP_Http::CREATED,
            'You\'ve successfully updated options.',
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
}
