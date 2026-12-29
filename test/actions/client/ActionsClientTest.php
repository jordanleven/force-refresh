<?php
/**
 * Tests for actions-client.php.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use JordanLeven\Plugins\ForceRefresh\Mocks;

if ( ! defined( 'WP_FORCE_REFRESH_PLUGIN_DIR' ) ) {
    define( 'WP_FORCE_REFRESH_PLUGIN_DIR', __DIR__ . '/../../../' );
}

require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-client.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-debug-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-feature-flag-service.php';
require_once __DIR__ . '/../../../includes/actions/client/actions-client.php';

/**
 * Tests for get_client_localized_data.
 */
final class ActionsClientTest extends TestCase {

    /**
     * Services namespace constant.
     */
    const SERVICES_NAMESPACE = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    /**
     * API namespace constant.
     */
    const API_NAMESPACE = 'JordanLeven\\Plugins\\ForceRefresh\\Api';

    /**
     * Mock for `get_option` in the services namespace.
     *
     * @var Mocks\Mock_Get_Option
     */
    private static $mock_get_option_services;

    /**
     * Mock for `get_the_ID` in the plugin namespace.
     *
     * @var Mocks\Mock_Function
     */
    private static $mock_get_the_id;

    /**
     * Mock for `is_home` in the plugin namespace.
     *
     * @var Mocks\Mock_Function
     */
    private static $mock_is_home;

    /**
     * Mock for `get_queried_object_id` in the plugin namespace.
     *
     * @var Mocks\Mock_Function
     */
    private static $mock_get_queried_object_id;

    /**
     * Mock for `get_current_blog_id` in the API namespace.
     *
     * @var Mocks\Mock_Get_Current_Blog_Id
     */
    private static $mock_get_current_blog_id;

    /**
     * Mock for `get_rest_url` in the API namespace.
     *
     * @var Mocks\Mock_Get_Rest_Url
     */
    private static $mock_get_rest_url;

    /**
     * Mock for `wp_upload_dir` in the services namespace.
     *
     * @var Mocks\Mock_Wp_Upload_Dir
     */
    private static $mock_wp_upload_dir;

    /**
     * Mock for `current_time` in the services namespace.
     *
     * @var Mocks\Mock_Current_Time
     */
    private static $mock_current_time;

    /**
     * Initial test setup.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        self::$mock_get_option_services = new Mocks\Mock_Get_Option( self::SERVICES_NAMESPACE );
        self::$mock_get_the_id          = new Mocks\Mock_Function( __NAMESPACE__, 'get_the_ID' );
        self::$mock_is_home             = new Mocks\Mock_Function( __NAMESPACE__, 'is_home' );
        self::$mock_get_current_blog_id = new Mocks\Mock_Get_Current_Blog_Id( self::API_NAMESPACE );
        self::$mock_get_rest_url        = new Mocks\Mock_Get_Rest_Url( self::API_NAMESPACE );
        self::$mock_wp_upload_dir       = new Mocks\Mock_Wp_Upload_Dir( self::SERVICES_NAMESPACE );
        self::$mock_current_time        = new Mocks\Mock_Current_Time( self::SERVICES_NAMESPACE );

        self::$mock_get_queried_object_id = new Mocks\Mock_Function( __NAMESPACE__, 'get_queried_object_id' );

        self::$mock_get_the_id->set_return_value( 42 );
        self::$mock_get_current_blog_id->set_return_value( 1 );
        self::$mock_get_rest_url->set_return_value( 'http://example.com/wp-json/force-refresh/v1/current-version' );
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
        self::$mock_get_option_services->disable();
        self::$mock_get_the_id->disable();
        self::$mock_is_home->disable();
        self::$mock_get_queried_object_id->disable();
        self::$mock_get_current_blog_id->disable();
        self::$mock_get_rest_url->disable();
        self::$mock_wp_upload_dir->disable();
        self::$mock_current_time->disable();
    }

    /**
     * Start every test with the default settings and no filters.
     *
     * @return void
     */
    public function setUp(): void {
        self::$mock_get_option_services->set_return_value( false );
        self::$mock_get_option_services->clear_option_map();
        self::$mock_get_option_services->set_option_value( 'force_refresh_refresh_interval', 120 );
        self::$mock_is_home->set_return_value( false );
        self::$mock_get_queried_object_id->set_return_value( 42 );

        foreach ( array( 'refresh_interval', 'client_data', 'enqueue_client_script' ) as $hook ) {
            \remove_all_filters( 'force_refresh/' . $hook );
        }
    }

    /**
     * Test that versionFileUrl is null when static file polling is disabled.
     */
    public function testVersionFileUrlIsNullWhenOptionIsDisabled(): void {
        self::$mock_get_option_services->set_return_value( false );

        $data = get_client_localized_data();

        $this->assertNull( $data['versionFileUrl'] );
    }

    /**
     * Test that versionFileUrl is present and contains the expected path when static file polling is enabled.
     */
    public function testVersionFileUrlIsNonNullWhenOptionIsEnabled(): void {
        self::$mock_get_option_services->set_return_value( true );

        $data = get_client_localized_data();

        $this->assertNotNull( $data['versionFileUrl'] );
        $this->assertStringContainsString( 'version.json', $data['versionFileUrl'] );
    }

    /**
     * Test that a saved interval is left alone when nothing filters it, even one outside the limits.
     */
    public function testSavedIntervalIsUnchangedWithoutFilters(): void {
        self::$mock_get_option_services->set_option_value( 'force_refresh_refresh_interval', 10 );

        $this->assertSame( 10, get_client_localized_data()['refreshInterval'] );
    }

    /**
     * Filtered intervals, and what the page should use when 120 is saved.
     *
     * @return array
     */
    public static function filtered_intervals(): array {
        return array(
            'valid'          => array( 300, 300 ),
            'numeric string' => array( '300', 300 ),
            'minimum'        => array( 30, 30 ),
            'maximum'        => array( 14400, 14400 ),
            'zero'           => array( 0, 120 ),
            'negative'       => array( -60, 120 ),
            'too short'      => array( 29, 120 ),
            'too long'       => array( 14401, 120 ),
            'no return'      => array( null, 120 ),
            'text'           => array( 'often', 120 ),
            'array'          => array( array( 300 ), 120 ),
            'not a number'   => array( NAN, 120 ),
            'infinite'       => array( INF, 120 ),
        );
    }

    /**
     * Test that both filters that can change the interval only accept a valid one.
     *
     * @param mixed $filtered The filtered interval.
     * @param int   $expected The interval the page should use.
     */
    #[DataProvider( 'filtered_intervals' )]
    public function testFilteredIntervalIsValidated( $filtered, int $expected ): void {
        \add_filter( 'force_refresh/refresh_interval', fn () => $filtered );
        $this->assertSame( $expected, get_client_localized_data()['refreshInterval'] );

        \remove_all_filters( 'force_refresh/refresh_interval' );
        \add_filter( 'force_refresh/client_data', fn ( $data ) => array( 'refreshInterval' => $filtered ) + $data );
        $this->assertSame( $expected, get_client_localized_data()['refreshInterval'] );
    }

    /**
     * The conditional tags and queried object of each kind of page, and the ID its browsers should
     * check. The first post in every list is 42.
     *
     * @return array
     */
    public static function page_ids(): array {
        return array(
            'post or page'                  => array( false, 42, 42 ),
            'posts page'                    => array( true, 7, 7 ),
            'homepage with latest posts'    => array( true, 0, 42 ),
            'archive, whose ID is a term'   => array( false, 3, 42 ),
        );
    }

    /**
     * Test that browsers on the posts page check for the page itself, not for the first post in it.
     *
     * @param bool $is_home    Whether the page lists the latest posts.
     * @param int  $queried_id The ID of the queried object.
     * @param int  $expected   The ID browsers should check.
     */
    #[DataProvider( 'page_ids' )]
    public function testPostIdIsThePageThatCanBeRefreshed( bool $is_home, int $queried_id, int $expected ): void {
        self::$mock_is_home->set_return_value( $is_home );
        self::$mock_get_queried_object_id->set_return_value( $queried_id );

        $this->assertSame( $expected, get_client_localized_data()['postId'] );
    }

    /**
     * Test that the client data can be changed and added to.
     */
    public function testClientDataCanBeFiltered(): void {
        $expected = array(
            'versionFileUrl' => 'https://cdn.example.com/version.json',
            'custom'         => 'value',
        ) + get_client_localized_data();
        \add_filter(
            'force_refresh/client_data',
            fn ( $data ) => array_merge(
                $data,
                array(
                    'versionFileUrl' => 'https://cdn.example.com/version.json',
                    'custom'         => 'value',
                )
            )
        );

        $this->assertEquals( $expected, get_client_localized_data() );
    }

    /**
     * Filtered client data that can't be used.
     *
     * @return array
     */
    public static function invalid_client_data(): array {
        return array(
            'no return'        => array( null ),
            'everything gone'  => array( array() ),
            'not encodable'    => array( array( 'custom' => NAN ) ),
            'invalid endpoint' => array( array( 'apiEndpoint' => null ) ),
            'empty endpoint'   => array( array( 'apiEndpoint' => '' ) ),
            'invalid post ID'  => array( array( 'postId' => 'home' ) ),
            'empty list as ID' => array( array( 'postId' => array() ) ),
        );
    }

    /**
     * Test that client data that can't be used is replaced with the original.
     *
     * @param mixed $filtered The filtered data.
     */
    #[DataProvider( 'invalid_client_data' )]
    public function testInvalidClientDataIsIgnored( $filtered ): void {
        $expected = get_client_localized_data();
        \add_filter( 'force_refresh/client_data', fn () => $filtered );

        $this->assertEquals( $expected, get_client_localized_data() );
    }

    /**
     * Test that only false stops the script from loading.
     */
    public function testOnlyFalseStopsTheScript(): void {
        $this->assertTrue( should_enqueue_client_script() );

        \add_filter( 'force_refresh/enqueue_client_script', fn () => null );
        $this->assertTrue( should_enqueue_client_script() );

        \add_filter( 'force_refresh/enqueue_client_script', fn () => false );
        $this->assertFalse( should_enqueue_client_script() );
    }

    /**
     * Test that the page gets the script and its data, unless a filter turns it off.
     */
    public function testScriptIsEnqueuedUnlessTurnedOff(): void {
        $mock_add_script = new Mocks\Mock_Function( __NAMESPACE__, 'add_script' );
        $mock_localize   = new Mocks\Mock_Function( __NAMESPACE__, 'wp_localize_script' );
        $mock_enqueue    = new Mocks\Mock_Function( __NAMESPACE__, 'wp_enqueue_script' );

        enqueue_client_script();
        $this->assertSame( 1, $mock_add_script->get_invocation_count() );
        $this->assertSame( get_client_script_data(), $mock_localize->get_last_invocation_arguments()[2] );
        $this->assertSame( 1, $mock_enqueue->get_invocation_count() );

        \add_filter( 'force_refresh/enqueue_client_script', fn () => false );
        enqueue_client_script();
        $this->assertSame( 1, $mock_add_script->get_invocation_count() );
        $this->assertSame( 1, $mock_enqueue->get_invocation_count() );

        $mock_add_script->disable();
        $mock_localize->disable();
        $mock_enqueue->disable();
    }

    /**
     * Test that the HTML carries the site version, so an old cached page can be recognized.
     */
    public function testSiteVersionIsTheStoredVersion(): void {
        self::$mock_get_option_services->set_return_value( 'abcd1234' );

        $data = get_client_script_data();

        $this->assertSame( 'abcd1234', $data['siteVersion'] );
        $this->assertSame( 42, $data['postId'] );
    }
}
