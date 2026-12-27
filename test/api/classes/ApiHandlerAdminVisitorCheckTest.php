<?php
/**
 * Tests for the Api_Handler_Admin_Visitor_Check class.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use PHPUnit\Framework\TestCase;
use JordanLeven\Plugins\ForceRefresh\Mocks;

require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler.php';
require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler-admin.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-client.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin-visitor-check.php';

/**
 * Tests for Api_Handler_Admin_Visitor_Check.
 */
final class ApiHandlerAdminVisitorCheckTest extends TestCase {

    const SERVICES_NAMESPACE = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    /** @var array<string, Mocks\Mock_Function> */
    private static array $mocks = array();

    /** @var array<string, mixed> */
    private static array $options = array();

    public static function setUpBeforeClass(): void {
        self::$mocks = array(
            'get_option'          => new Mocks\Mock_Function(
                self::SERVICES_NAMESPACE,
                'get_option',
                fn ( $name, $fallback = false ) => self::$options[ $name ] ?? $fallback
            ),
            'update_option'       => new Mocks\Mock_Function( self::SERVICES_NAMESPACE, 'update_option' ),
            'add_option'          => new Mocks\Mock_Function( self::SERVICES_NAMESPACE, 'add_option' ),
            'delete_option'       => new Mocks\Mock_Function( self::SERVICES_NAMESPACE, 'delete_option' ),
            'wp_upload_dir'       => new Mocks\Mock_Wp_Upload_Dir( self::SERVICES_NAMESPACE ),
            'home_url'            => new Mocks\Mock_Function( __NAMESPACE__, 'home_url', fn ( $path ) => 'https://example.com' . $path ),
            'register_rest_route' => new Mocks\Mock_Register_Rest_Route( __NAMESPACE__ ),
            'get_current_blog_id' => new Mocks\Mock_Get_Current_Blog_Id( __NAMESPACE__ ),
            'get_rest_url'        => new Mocks\Mock_Function(
                __NAMESPACE__,
                'get_rest_url',
                fn ( $blog_id, $path ) => 'https://example.com/wp-json/' . $path
            ),
            'current_user_can'    => new Mocks\Mock_Current_User_Can( __NAMESPACE__ ),
        );
        self::$mocks['wp_upload_dir']->set_return_value( array( 'baseurl' => 'https://example.com/uploads' ) );
        self::$mocks['get_current_blog_id']->set_return_value( 1 );
    }

    public static function tearDownAfterClass(): void {
        foreach ( self::$mocks as $mock ) {
            $mock->disable();
        }
        self::$mocks = array();
    }

    protected function setUp(): void {
        self::$options = array( 'force_refresh_current_site_version' => 'abcd1234' );
    }

    /**
     * The route is an admin-only POST, which caches don't keep.
     */
    public function testRegistersAnAdminOnlyRoute(): void {
        ( new Api_Handler_Admin_Visitor_Check() )->register_routes();
        list( $namespace, $route, $args ) = self::$mocks['register_rest_route']->get_last_invocation_arguments();

        $this->assertSame( 'force-refresh/v1', $namespace );
        $this->assertSame( '/visitor-check', $route );
        $this->assertSame( \WP_REST_Server::CREATABLE, $args['methods'] );

        self::$mocks['current_user_can']->set_return_value( false );
        $this->assertFalse( call_user_func( $args['permission_callback'] ) );
    }

    /**
     * The answer has what the check needs, and nothing is saved.
     */
    public function testReturnsTheStoredVersionWithoutSavingAnything(): void {
        $response = ( new Api_Handler_Admin_Visitor_Check() )->get_visitor_check();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame(
            array(
                'api_endpoint'            => 'https://example.com/wp-json/force-refresh/v1/current-version',
                'home_url'                => 'https://example.com/',
                'refresh_interval'        => 120,
                'stored_version'          => 'abcd1234',
                'use_static_file_polling' => false,
                'version_file_url'        => 'https://example.com/uploads/force-refresh/version.json',
            ),
            $response->get_data()['data']
        );
        foreach ( array( 'add_option', 'update_option', 'delete_option' ) as $name ) {
            $this->assertSame( 0, self::$mocks[ $name ]->get_invocation_count() );
        }
    }

    /**
     * The answer says when the update method is the static file.
     */
    public function testReturnsWhetherTheStaticFileIsInUse(): void {
        self::$options['force_refresh_use_static_file_polling'] = true;
        $response = ( new Api_Handler_Admin_Visitor_Check() )->get_visitor_check();

        $this->assertTrue( $response->get_data()['data']['use_static_file_polling'] );
    }
}
