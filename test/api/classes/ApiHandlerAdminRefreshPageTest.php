<?php
/**
 * Tests for the Api_Handler_Admin_Refresh_Page class.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use JordanLeven\Plugins\ForceRefresh\Mocks;
use JordanLeven\Plugins\ForceRefresh\Test\Outdated_Version_File;

require_once __DIR__ . '/../../helpers/trait-outdated-version-file.php';
require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler.php';
require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler-admin.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-counter-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-service.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin-refresh-page.php';

/**
 * Tests for Api_Handler_Admin_Refresh_Page.
 */
final class ApiHandlerAdminRefreshPageTest extends TestCase {

    use Outdated_Version_File;

    /**
     * Services namespace constant.
     */
    const SERVICES_NAMESPACE = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    /**
     * Mock for `status_header`.
     *
     * @var Mocks\Mock_Status_Header
     */
    private static $mock_status_header;

    /**
     * Mock for `wp_json_encode`.
     *
     * @var Mocks\Mock_Wp_Json_Encode
     */
    private static $mock_wp_json_encode;

    /**
     * Mock for `update_option` in the services namespace.
     *
     * @var Mocks\Mock_Update_Option
     */
    private static $mock_update_option_services;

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
     * Mock for `current_user_can`.
     *
     * @var Mocks\Mock_Current_User_Can
     */
    private static $mock_current_user_can;

    /**
     * Mock for `wp_upload_dir` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Upload_Dir
     */
    private static $mock_wp_upload_dir_services;

    /**
     * Mock for `wp_mkdir_p` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Mkdir_P
     */
    private static $mock_wp_mkdir_p_services;

    /**
     * Mock for `wp_json_encode` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Json_Encode
     */
    private static $mock_wp_json_encode_services;

    /**
     * Initial test setup.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        self::$mock_status_header             = new Mocks\Mock_Status_Header( __NAMESPACE__ );
        self::$mock_wp_json_encode            = new Mocks\Mock_Wp_Json_Encode( __NAMESPACE__ );
        self::$mock_update_option_services    = new Mocks\Mock_Update_Option( self::SERVICES_NAMESPACE );
        self::$mock_get_option_services       = new Mocks\Mock_Get_Option( self::SERVICES_NAMESPACE );
        self::$mock_register_rest_route       = new Mocks\Mock_Register_Rest_Route( __NAMESPACE__ );
        self::$mock_get_current_blog_id       = new Mocks\Mock_Get_Current_Blog_Id( __NAMESPACE__ );
        self::$mock_get_rest_url              = new Mocks\Mock_Get_Rest_Url( __NAMESPACE__ );
        self::$mock_current_user_can          = new Mocks\Mock_Current_User_Can( __NAMESPACE__ );
        self::$mock_wp_upload_dir_services    = new Mocks\Mock_Wp_Upload_Dir( self::SERVICES_NAMESPACE );
        self::$mock_wp_mkdir_p_services       = new Mocks\Mock_Wp_Mkdir_P( self::SERVICES_NAMESPACE );
        self::$mock_wp_json_encode_services   = new Mocks\Mock_Wp_Json_Encode( self::SERVICES_NAMESPACE );

        // Static file polling disabled by default so no file I/O occurs in these tests.
        self::$mock_get_option_services->set_return_value( false );
        self::$mock_wp_upload_dir_services->set_return_value(
            array(
                'basedir' => sys_get_temp_dir(),
                'baseurl' => 'http://example.com/wp-content/uploads',
            )
        );
    }

    /**
     * Let saving succeed and the posts exist unless a test says otherwise.
     *
     * @return void
     */
    public function setUp(): void {
        $GLOBALS['wp_stub_post_ids'] = array( 1, 42, 99 );
        self::$mock_get_option_services->clear_option_map();
        self::$mock_update_option_services->set_return_value( true );
    }

    /**
     * Test teardown.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void {
        unset( $GLOBALS['wp_stub_post_ids'] );
        self::$mock_status_header->disable();
        self::$mock_wp_json_encode->disable();
        self::$mock_update_option_services->disable();
        self::$mock_get_option_services->disable();
        self::$mock_register_rest_route->disable();
        self::$mock_get_current_blog_id->disable();
        self::$mock_get_rest_url->disable();
        self::$mock_current_user_can->disable();
        self::$mock_wp_upload_dir_services->disable();
        self::$mock_wp_mkdir_p_services->disable();
        self::$mock_wp_json_encode_services->disable();
    }

    /**
     * Test that register_routes registers the REST endpoint.
     */
    public function testRegisterRoutesRegistersEndpoint() {
        self::$mock_register_rest_route->resetInvocationIndex();
        ( new Api_Handler_Admin_Refresh_Page() )->register_routes();
        $args = self::$mock_register_rest_route->get_invocation_arguments( 0 );
        $this->assertEquals( 'force-refresh/v1', $args[0] );
        $this->assertEquals( '/page-version', $args[1] );
    }

    /**
     * Test that refresh_page saves the page version.
     */
    public function testRefreshPageSavesPageVersion() {
        $post_id = 42;
        self::$mock_update_option_services->resetInvocationIndex();
        self::$mock_get_option_services->set_return_value( 120 );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', $post_id );

        ob_start();
        ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );
        ob_get_clean();

        $args = self::$mock_update_option_services->get_invocation_arguments( 0 );
        $this->assertSame( 'force_refresh_page_versions', $args[0] );
        $this->assertArrayHasKey( (string) $post_id, $args[1] );
    }

    /**
     * Test that refresh_page returns a 201 response.
     */
    public function testRefreshPageReturns201Response() {
        self::$mock_get_option_services->set_return_value( 120 );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', 1 );

        $response = ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );

        $this->assertEquals( 201, $response->get_status() );
    }

    /**
     * Test that refresh_page includes the page_id, new_page_version, and refresh_interval in the response.
     */
    public function testRefreshPageIncludesCorrectDataInResponse() {
        $post_id          = 99;
        $refresh_interval = 60;
        self::$mock_get_option_services->set_return_value( $refresh_interval );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', $post_id );

        $response = ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );
        $data     = $response->get_data();

        $this->assertEquals( $post_id, $data['data']['page_id'] );
        $this->assertMatchesRegularExpression( '/^[0-9a-f]{8}$/', $data['data']['new_page_version'] );
        $this->assertEquals( $refresh_interval, $data['data']['refresh_interval'] );
    }

    /**
     * Test that an ID from a form request, which is always text, works too.
     */
    public function testRefreshPageAcceptsAnIdAsText() {
        $request = new \WP_REST_Request();
        $request->set_param( 'postId', '42' );

        $response = ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );

        $this->assertSame( 201, $response->get_status() );
        $this->assertSame( '42', $response->get_data()['data']['page_id'] );
    }

    /**
     * IDs that can't be refreshed, with the message for each.
     *
     * @return array
     */
    public static function get_invalid_ids(): array {
        $missing = 'The postId is missing. Send the ID of the page or post to refresh.';
        $invalid = 'The postId isn\'t valid. Send the ID of the page or post as a whole number, such as 42.';

        return array(
            'missing'          => array( null, $missing ),
            'empty'            => array( '', $missing ),
            'text'             => array( 'home', $invalid ),
            'number and text'  => array( '42abc', $invalid ),
            'fraction'         => array( '42.5', $invalid ),
            'true'             => array( true, $invalid ),
            'list'             => array( array( 42 ), $invalid ),
            'zero'             => array( 0, $invalid ),
            'zero as text'     => array( '0', $invalid ),
            'negative'         => array( -42, $invalid ),
            'too large'        => array( '1e30', $invalid ),
            'no post'          => array( 7, 'No page or post has the ID 7.' ),
            'no post, as text' => array( '7', 'No page or post has the ID 7.' ),
        );
    }

    /**
     * Test that refresh_page says what is wrong with an ID, and saves nothing.
     *
     * @param mixed  $post_id The ID in the request.
     * @param string $message The expected message.
     */
    #[DataProvider( 'get_invalid_ids' )]
    public function testRefreshPageRejectsAnInvalidId( $post_id, string $message ) {
        $saved = 0;
        self::$mock_update_option_services->set_implementation(
            function () use ( &$saved ) {
                ++$saved;
                return true;
            }
        );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', $post_id );

        try {
            $response = ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );
        } finally {
            self::$mock_update_option_services->set_implementation( null );
        }

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( $message, $response->get_data()['message'] );
        $this->assertSame( array( 'code' => 'invalid_post_id' ), $response->get_data()['data'] );
        $this->assertSame( 0, $saved );
    }

    /**
     * Test that refresh_page returns an error when the new version could not be saved.
     */
    public function testRefreshPageReturnsErrorWhenNotSaved() {
        self::$mock_update_option_services->set_return_value( false );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', 1 );

        $response = ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );

        $this->assertEquals( 500, $response->get_status() );
        $this->assertSame( 'The refresh could not be saved, so browsers won\'t refresh. Please try again.', $response->get_data()['message'] );
        $this->assertSame( array( 'code' => 'refresh_not_saved' ), $response->get_data()['data'] );
    }

    /**
     * Test that refresh_page returns an error when browsers keep reading an outdated static file.
     */
    public function testRefreshPageReturnsErrorWhenTheStaticFileIsOutdated() {
        self::$mock_get_option_services->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        self::$mock_get_option_services->set_option_value( 'force_refresh_current_site_version', 'new' );
        self::$mock_wp_upload_dir_services->set_return_value( $this->create_outdated_version_file() );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', 1 );

        $response = ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );

        $this->assertEquals( 500, $response->get_status() );
        $this->assertStringStartsWith(
            'The refresh was saved, but browsers won\'t get it because the static file could not be updated.',
            $response->get_data()['message']
        );
        $this->assertSame( array( 'code' => 'static_file_not_updated' ), $response->get_data()['data'] );
    }

    /**
     * Test that the public refreshed action names the source.
     */
    public function testRefreshPageNamesTheButtonAsSource() {
        $sources = array();
        \add_filter(
            'force_refresh/refreshed',
            function ( $scope, $post_id, $source ) use ( &$sources ) {
                $sources[] = $source;
            }
        );

        $request = new \WP_REST_Request();
        $request->set_param( 'postId', 1 );
        ( new Api_Handler_Admin_Refresh_Page() )->refresh_page( $request );

        \remove_all_filters( 'force_refresh/refreshed' );
        $this->assertSame( array( 'button' ), $sources );
    }

    /**
     * Test that get_rest_endpoint returns the correct URL.
     */
    public function testGetRestEndpointReturnsCorrectUrl() {
        $expected_url = 'https://example.com/wp-json/force-refresh/v1/page-version';
        self::$mock_get_current_blog_id->set_return_value( 1 );
        self::$mock_get_rest_url->set_return_value( $expected_url );

        $result = Api_Handler_Admin_Refresh_Page::get_rest_endpoint();

        $this->assertEquals( $expected_url, $result );
    }
}
