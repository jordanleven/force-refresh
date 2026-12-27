<?php
/**
 * Our API calls responsible for what an admin's visitor check is compared with.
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
class Api_Handler_Admin_Visitor_Check extends Api_Handler_Admin implements Api_Handler_Admin_Interface {

    /**
     * The path for this endpoint.
     *
     * @var string
     */
    const ENDPOINT_PATH = '/visitor-check';

    /**
     * The version for this endpoint.
     *
     * @var int
     */
    const ENDPOINT_VERSION = 1;

    /**
     * Method for registering the endpoints for this class.
     *
     * Nothing is changed, but this is a POST because a cache that wrongly keeps API answers
     * would otherwise keep this one too, and an old version would be compared with itself.
     *
     * @return void
     */
    public function register_routes(): void {
        self::register_rest_endpoint(
            self::ENDPOINT_PATH,
            self::ENDPOINT_VERSION,
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'get_visitor_check' ),
                'permission_callback' => $this->get_admin_permission_callback(),
            ),
        );
    }

    /**
     * Method for getting the stored version, and the addresses visitors get theirs from.
     *
     * @return \WP_REST_Response
     */
    public function get_visitor_check(): \WP_REST_Response {
        return $this->return_api_response(
            \WP_Http::OK,
            'The stored site version has been successfully retrieved.',
            array(
                'api_endpoint'            => Api_Handler_Client::get_rest_endpoint(),
                'home_url'                => home_url( '/' ),
                'is_static_file_outdated' => Versions_Storage_Service::has_outdated_version_file(),
                'refresh_interval'        => Options_Storage_Service::get_refresh_interval(),
                'stored_version'          => Versions_Storage_Service::get_site_version(),
                'use_static_file_polling' => Options_Storage_Service::get_use_static_file_polling(),
                'version_file_url'        => Version_File_Service::get_public_url(),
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
}
