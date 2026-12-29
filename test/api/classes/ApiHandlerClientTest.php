<?php
/**
 * Tests for the Api_Handler_Client class.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use PHPUnit\Framework\TestCase;
use JordanLeven\Plugins\ForceRefresh\Mocks;

require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-client.php';

/**
 * Tests for Api_Handler_Client.
 */
final class ApiHandlerClientTest extends TestCase {

    /**
     * Mock for `get_option`.
     *
     * @var Mocks\Mock_Get_Option
     */
    private static $mock_get_option;

    /**
     * Mock for `get_option` in the services namespace.
     *
     * @var Mocks\Mock_Get_Option
     */
    private static $mock_get_option_services;

    /**
     * Mock for `register_rest_route`.
     *
     * @var Mocks\Mock_Register_Rest_Route
     */
    private static $mock_register_rest_route;

    /**
     * Mock for `get_current_blog_id`.
     *
     * @var Mocks\Mock_Get_Current_Blog_Id
     */
    private static $mock_get_current_blog_id;

    /**
     * Mock for `get_rest_url`.
     *
     * @var Mocks\Mock_Get_Rest_Url
     */
    private static $mock_get_rest_url;

    /**
     * Initial test setup.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        $services_ns = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

        self::$mock_get_option          = new Mocks\Mock_Get_Option( __NAMESPACE__ );
        self::$mock_get_option_services = new Mocks\Mock_Get_Option( $services_ns );
        self::$mock_register_rest_route = new Mocks\Mock_Register_Rest_Route( __NAMESPACE__ );
        self::$mock_get_current_blog_id = new Mocks\Mock_Get_Current_Blog_Id( __NAMESPACE__ );
        self::$mock_get_rest_url        = new Mocks\Mock_Get_Rest_Url( __NAMESPACE__ );

        self::$mock_get_option_services->set_return_value( array() );
    }

    /**
     * Test teardown.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void {
        self::$mock_get_option->disable();
        self::$mock_get_option_services->disable();
        self::$mock_register_rest_route->disable();
        self::$mock_get_current_blog_id->disable();
        self::$mock_get_rest_url->disable();
    }

    /**
     * Test that register_routes registers the REST endpoint.
     */
    public function testRegisterRoutesRegistersEndpoint() {
        self::$mock_register_rest_route->resetInvocationIndex();
        ( new Api_Handler_Client() )->register_routes();
        $args = self::$mock_register_rest_route->get_invocation_arguments( 0 );
        $this->assertEquals( 'force-refresh/v1', $args[0] );
        $this->assertEquals( '/current-version', $args[1] );
    }

    /**
     * Test that get_version returns the current site version when no postId is provided.
     */
    public function testGetVersionReturnsSiteVersionWhenNoPostId() {
        $site_version = 'abc123';
        self::$mock_get_option->set_return_value( $site_version );

        $request  = new \WP_REST_Request();
        $response = ( new Api_Handler_Client() )->get_version( $request );
        $data     = $response->get_data();

        $this->assertEquals( $site_version, $data['data']['currentVersionSite'] );
        $this->assertArrayNotHasKey( 'currentVersionPage', $data['data'] );
    }

    /**
     * Test that get_version returns '0' when no site version is set.
     */
    public function testGetVersionReturnsZeroWhenNoSiteVersionSet() {
        self::$mock_get_option->set_return_value( null );

        $request  = new \WP_REST_Request();
        $response = ( new Api_Handler_Client() )->get_version( $request );
        $data     = $response->get_data();

        $this->assertEquals( '0', $data['data']['currentVersionSite'] );
    }

    /**
     * Test that get_version includes page version when postId is provided.
     */
    public function testGetVersionIncludesPageVersionWhenPostIdProvided() {
        $site_version = 'site-v1';
        $page_version = 'page-v1';
        self::$mock_get_option->set_return_value( $site_version );
        self::$mock_get_option_services->set_option_value(
            'force_refresh_page_versions',
            array( '42' => $page_version )
        );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', 42 );

        $response = ( new Api_Handler_Client() )->get_version( $request );
        $data     = $response->get_data();

        $this->assertEquals( $site_version, $data['data']['currentVersionSite'] );
        $this->assertEquals( $page_version, $data['data']['currentVersionPage'] );
    }

    /**
     * Test that get_version returns '0' for the page version when none is set.
     */
    public function testGetVersionReturnsZeroForPageVersionWhenNotSet() {
        self::$mock_get_option->set_return_value( 'site-v1' );
        self::$mock_get_option_services->set_option_value( 'force_refresh_page_versions', array() );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', 99 );

        $response = ( new Api_Handler_Client() )->get_version( $request );
        $data     = $response->get_data();

        $this->assertEquals( '0', $data['data']['currentVersionPage'] );
    }

    /**
     * Test that get_version returns a 200 response.
     */
    public function testGetVersionReturns200Response() {
        self::$mock_get_option->set_return_value( 'v1' );

        $request  = new \WP_REST_Request();
        $response = ( new Api_Handler_Client() )->get_version( $request );

        $this->assertEquals( 200, $response->get_status() );
    }

    /**
     * Test that get_version tells browsers and caches not to store the answer.
     */
    public function testGetVersionTellsCachesNotToStoreTheAnswer() {
        self::$mock_get_option->set_return_value( 'v1' );

        $headers = ( new Api_Handler_Client() )->get_version( new \WP_REST_Request() )->get_headers();

        $this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
        $this->assertStringContainsString( 'private', $headers['Cache-Control'] );
        $this->assertStringContainsString( '1984', $headers['Expires'] );
    }

    /**
     * Test that get_rest_endpoint calls get_rest_url with the correct path.
     */
    public function testGetRestEndpointCallsGetRestUrlWithCorrectPath() {
        self::$mock_get_rest_url->resetInvocationIndex();
        self::$mock_get_current_blog_id->set_return_value( 1 );
        self::$mock_get_rest_url->set_return_value( 'https://example.com/wp-json/force-refresh/v1/current-version' );

        Api_Handler_Client::get_rest_endpoint();

        $args = self::$mock_get_rest_url->get_invocation_arguments( 0 );
        $this->assertEquals( 'force-refresh/v1/current-version', $args[1] );
    }
}
