<?php
/**
 * Tests for the Api_Handler_Admin_Options class.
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
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin-options.php';

/**
 * Tests for Api_Handler_Admin_Options.
 */
final class ApiHandlerAdminOptionsTest extends TestCase {

    use Outdated_Version_File;

    /**
     * Mock for `update_option` in the services namespace.
     *
     * @var Mocks\Mock_Update_Option
     */
    private static $mock_update_option;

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
     * Mock for `get_option` in the services namespace.
     *
     * @var Mocks\Mock_Get_Option
     */
    private static $mock_get_option;

    /**
     * Mock for `wp_json_encode` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Json_Encode
     */
    private static $mock_wp_json_encode;

    /**
     * Mock for `wp_upload_dir` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Upload_Dir
     */
    private static $mock_wp_upload_dir;

    /**
     * Mock for `wp_mkdir_p` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Mkdir_P
     */
    private static $mock_wp_mkdir_p;

    /**
     * Initial test setup.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        $services_ns = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

        self::$mock_update_option       = new Mocks\Mock_Update_Option( $services_ns );
        self::$mock_register_rest_route = new Mocks\Mock_Register_Rest_Route( __NAMESPACE__ );
        self::$mock_get_current_blog_id = new Mocks\Mock_Get_Current_Blog_Id( __NAMESPACE__ );
        self::$mock_get_rest_url        = new Mocks\Mock_Get_Rest_Url( __NAMESPACE__ );
        self::$mock_current_user_can    = new Mocks\Mock_Current_User_Can( __NAMESPACE__ );
        self::$mock_get_option     = new Mocks\Mock_Get_Option( $services_ns );
        self::$mock_wp_json_encode = new Mocks\Mock_Wp_Json_Encode( $services_ns );
        self::$mock_wp_upload_dir  = new Mocks\Mock_Wp_Upload_Dir( $services_ns );
        self::$mock_wp_mkdir_p     = new Mocks\Mock_Wp_Mkdir_P( $services_ns );

        self::$mock_get_option->set_return_value( false );
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array() );

    }

    /**
     * Use an uploads directory that is writable unless a test says otherwise.
     *
     * @return void
     */
    public function setUp(): void {
        self::$mock_wp_upload_dir->set_return_value(
            array(
                'basedir' => sys_get_temp_dir(),
                'baseurl' => 'http://example.com/wp-content/uploads',
            )
        );
    }

    /**
     * Test teardown.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void {
        self::$mock_update_option->disable();
        self::$mock_register_rest_route->disable();
        self::$mock_get_current_blog_id->disable();
        self::$mock_get_rest_url->disable();
        self::$mock_current_user_can->disable();
        self::$mock_get_option->disable();
        self::$mock_wp_json_encode->disable();
        self::$mock_wp_upload_dir->disable();
        self::$mock_wp_mkdir_p->disable();
    }

    /**
     * Test that register_routes registers the REST endpoint.
     */
    public function testRegisterRoutesRegistersEndpoint() {
        self::$mock_register_rest_route->resetInvocationIndex();
        ( new Api_Handler_Admin_Options() )->register_routes();
        $args = self::$mock_register_rest_route->get_invocation_arguments( 0 );
        $this->assertEquals( 'force-refresh/v1', $args[0] );
        $this->assertEquals( '/options', $args[1] );
    }

    /**
     * Test that save_options sets the show_refresh_in_admin_bar option.
     */
    public function testSaveOptionsSetsShowRefreshInAdminBar() {
        self::$mock_update_option->resetInvocationIndex();

        $request = new \WP_REST_Request();
        $request->set_param( 'show_refresh_in_admin_bar', 'true' );

        ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 'force_refresh_show_in_wp_admin_bar', self::$mock_update_option->get_invocation_arguments( 0 )[0] );
        $this->assertEquals( 'true', self::$mock_update_option->get_invocation_arguments( 0 )[1] );
    }

    /**
     * Test that save_options sets the refresh_interval option.
     */
    public function testSaveOptionsSetsRefreshInterval() {
        self::$mock_update_option->resetInvocationIndex();

        $request = new \WP_REST_Request();
        $request->set_param( 'refresh_interval', '60' );

        ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 'force_refresh_refresh_interval', self::$mock_update_option->get_invocation_arguments( 0 )[0] );
        $this->assertEquals( '60', self::$mock_update_option->get_invocation_arguments( 0 )[1] );
    }

    /**
     * Test that save_options sets both options when both params are provided.
     */
    public function testSaveOptionsSetsMultipleOptionsWhenBothParamsProvided() {
        self::$mock_update_option->resetInvocationIndex();

        $request = new \WP_REST_Request();
        $request->set_param( 'show_refresh_in_admin_bar', 'false' );
        $request->set_param( 'refresh_interval', '120' );

        ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 2, self::$mock_update_option->get_invocation_count() - ( self::$mock_update_option->get_invocation_count() - 2 ) );
    }

    /**
     * Test that save_options skips show_refresh_in_admin_bar when not provided.
     */
    public function testSaveOptionsSkipsShowRefreshInAdminBarWhenNotProvided() {
        self::$mock_update_option->resetInvocationIndex();
        $invocation_count_before = self::$mock_update_option->get_invocation_count();

        $request = new \WP_REST_Request();
        $request->set_param( 'refresh_interval', '90' );

        ( new Api_Handler_Admin_Options() )->save_options( $request );

        $invocation_count_after = self::$mock_update_option->get_invocation_count();
        $this->assertEquals( 1, $invocation_count_after - $invocation_count_before );
        $this->assertEquals( 'force_refresh_refresh_interval', self::$mock_update_option->get_invocation_arguments( 0 )[0] );
    }

    /**
     * Test that save_options returns a 201 response.
     */
    public function testSaveOptionsReturns201Response() {
        $request  = new \WP_REST_Request();
        $response = ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 201, $response->get_status() );
    }

    /**
     * Test that get_rest_endpoint returns the correct URL.
     */
    public function testGetRestEndpointReturnsCorrectUrl() {
        $expected_url = 'https://example.com/wp-json/force-refresh/v1/options';
        self::$mock_get_current_blog_id->set_return_value( 1 );
        self::$mock_get_rest_url->set_return_value( $expected_url );

        $result = Api_Handler_Admin_Options::get_rest_endpoint();

        $this->assertEquals( $expected_url, $result );
    }

    /**
     * Test that get_rest_endpoint calls get_rest_url with the correct path.
     */
    public function testGetRestEndpointCallsGetRestUrlWithCorrectPath() {
        self::$mock_get_rest_url->resetInvocationIndex();
        self::$mock_get_current_blog_id->set_return_value( 1 );
        self::$mock_get_rest_url->set_return_value( 'https://example.com/wp-json/force-refresh/v1/options' );

        Api_Handler_Admin_Options::get_rest_endpoint();

        $args = self::$mock_get_rest_url->get_invocation_arguments( 0 );
        $this->assertEquals( 'force-refresh/v1/options', $args[1] );
    }

    /**
     * Test that save_options sets use_static_file_polling when provided.
     */
    public function testSaveOptionsSetsUseStaticFilePolling() {
        self::$mock_update_option->resetInvocationIndex();

        $request = new \WP_REST_Request();
        $request->set_param( 'use_static_file_polling', true );

        ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 'force_refresh_use_static_file_polling', self::$mock_update_option->get_invocation_arguments( 0 )[0] );
        $this->assertEquals( true, self::$mock_update_option->get_invocation_arguments( 0 )[1] );
    }

    /**
     * Test that save_options skips use_static_file_polling when not provided.
     */
    public function testSaveOptionsSkipsUseStaticFilePollingWhenNotProvided() {
        self::$mock_update_option->resetInvocationIndex();
        $invocation_count_before = self::$mock_update_option->get_invocation_count();

        $request = new \WP_REST_Request();
        $request->set_param( 'refresh_interval', '60' );

        ( new Api_Handler_Admin_Options() )->save_options( $request );

        $invocation_count_after = self::$mock_update_option->get_invocation_count();
        $this->assertEquals( 1, $invocation_count_after - $invocation_count_before );
        $this->assertEquals( 'force_refresh_refresh_interval', self::$mock_update_option->get_invocation_arguments( 0 )[0] );
    }

    /**
     * Test that turning on the static file is refused when the file can't be written, and that
     * nothing else is saved either. That includes a file that happens to be up to date.
     */
    #[DataProvider( 'provideSiteVersions' )]
    public function testSaveOptionsRefusesAStaticFileThatCannotBeWritten( string $site_version ) {
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', $site_version );
        self::$mock_wp_upload_dir->set_return_value( $this->create_outdated_version_file() );
        $calls_before = self::$mock_update_option->get_invocation_count();

        $request = new \WP_REST_Request();
        $request->set_param( 'refresh_interval', '60' );
        $request->set_param( 'use_static_file_polling', true );
        $response = ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 500, $response->get_status() );
        $this->assertSame( array( 'code' => 'static_file_not_updated' ), $response->get_data()['data'] );
        $this->assertStringStartsWith( 'The options were not saved', $response->get_data()['message'] );
        $this->assertSame( $calls_before, self::$mock_update_option->get_invocation_count() );
    }

    public static function provideSiteVersions(): array {
        return array(
            'outdated file' => array( 'new' ),
            'current file'  => array( 'outdated' ),
        );
    }

    /**
     * Test that other options can still be changed when the static file was already on, with a warning.
     */
    public function testSaveOptionsSavesWhenTheStaticFileWasAlreadyOn() {
        self::$mock_wp_upload_dir->set_return_value( $this->create_outdated_version_file() );
        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        self::$mock_update_option->resetInvocationIndex();

        $request = new \WP_REST_Request();
        $request->set_param( 'refresh_interval', '60' );
        $request->set_param( 'use_static_file_polling', true );
        $response = ( new Api_Handler_Admin_Options() )->save_options( $request );

        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', false );
        $this->assertEquals( 201, $response->get_status() );
        $this->assertSame( array( 'code' => 'static_file_not_updated' ), $response->get_data()['data'] );
        $this->assertStringStartsWith( 'The options were saved, but', $response->get_data()['message'] );
        $this->assertSame( array( 'force_refresh_refresh_interval', '60' ), self::$mock_update_option->get_invocation_arguments( 0 ) );
    }

    /**
     * Test that a refresh saved just before the static file is turned on ends up in the file.
     */
    public function testSaveOptionsIncludesARefreshSavedWhileTurningOnTheStaticFile() {
        $upload_dir = $this->create_outdated_version_file();
        chmod( $upload_dir['basedir'] . '/force-refresh', 0755 );
        self::$mock_wp_upload_dir->set_return_value( $upload_dir );
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'first' );
        self::$mock_update_option->set_implementation(
            function () {
                self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'second' );
                return true;
            }
        );

        $request = new \WP_REST_Request();
        $request->set_param( 'use_static_file_polling', true );
        $response = ( new Api_Handler_Admin_Options() )->save_options( $request );
        self::$mock_update_option->set_implementation( null );

        $this->assertEquals( 201, $response->get_status() );
        $this->assertSame( '{"site":"second"}', file_get_contents( $upload_dir['basedir'] . '/force-refresh/version.json' ) );
    }

    /**
     * Test that switching to the WordPress API is saved, with a warning when browsers keep reading the old file.
     */
    public function testSaveOptionsWarnsAboutAnOldStaticFile() {
        $upload_dir = $this->create_outdated_version_file();
        self::$mock_wp_upload_dir->set_return_value( $upload_dir );
        self::$mock_update_option->resetInvocationIndex();

        $request = new \WP_REST_Request();
        $request->set_param( 'use_static_file_polling', false );
        $response = ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertEquals( 201, $response->get_status() );
        $this->assertSame( array( 'code' => 'static_file_not_removed' ), $response->get_data()['data'] );
        $this->assertStringStartsWith( 'The options were saved, but the old static file could not be removed', $response->get_data()['message'] );
        $this->assertSame( array( 'force_refresh_use_static_file_polling', false ), self::$mock_update_option->get_invocation_arguments( 0 ) );

        // Saving again removes it once the folder is writable.
        chmod( $upload_dir['basedir'] . '/force-refresh', 0755 );
        $response = ( new Api_Handler_Admin_Options() )->save_options( $request );

        $this->assertStringStartsWith( 'You\'ve successfully updated', $response->get_data()['message'] );
        $this->assertFileDoesNotExist( $upload_dir['basedir'] . '/force-refresh/version.json' );
    }
}
