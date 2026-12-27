<?php
/**
 * Tests for the Api_Handler_Admin_Schedule_Refresh_Site class.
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
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-counter-service.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin-schedule-refresh-site.php';

/**
 * Tests for Api_Handler_Admin_Schedule_Refresh_Site.
 */
final class ApiHandlerAdminScheduleRefreshSiteTest extends TestCase {

    /**
     * Services namespace constant.
     */
    const SERVICES_NAMESPACE = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    /**
     * Mock for `current_time` in the services namespace.
     *
     * @var Mocks\Mock_Current_Time
     */
    private static $mock_current_time;

    /**
     * Mock for `wp_hash` in the services namespace.
     *
     * @var Mocks\Mock_WP_Hash
     */
    private static $mock_wp_hash;

    /**
     * Mock for `get_option` in the API namespace.
     *
     * @var Mocks\Mock_Get_Option
     */
    private static $mock_get_option;

    /**
     * Mock for `wp_schedule_single_event`.
     *
     * @var Mocks\Mock_Wp_Schedule_Single_Event
     */
    private static $mock_wp_schedule_single_event;

    /**
     * Mock for `wp_clear_scheduled_hook`.
     *
     * @var Mocks\Mock_Wp_Clear_Scheduled_Hook
     */
    private static $mock_wp_clear_scheduled_hook;

    /**
     * Mock for `register_rest_route`.
     *
     * @var Mocks\Mock_Register_Rest_Route
     */
    private static $mock_register_rest_route;

    /**
     * Mock for `add_action`.
     *
     * @var Mocks\Mock_Add_Action
     */
    private static $mock_add_action;

    /**
     * Mock for `update_option`.
     *
     * @var Mocks\Mock_Update_Option
     */
    private static $mock_update_option;

    /**
     * Mock for `wp_doing_cron`.
     *
     * @var Mocks\Mock_Wp_Doing_Cron
     */
    private static $mock_wp_doing_cron;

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
     * Mock for `wp_generate_uuid4`.
     *
     * @var Mocks\Mock_Wp_Generate_Uuid4
     */
    private static $mock_wp_generate_uuid4;

    /**
     * Mock for `get_option` in the services namespace.
     *
     * @var Mocks\Mock_Get_Option
     */
    private static $mock_get_option_services;

    /**
     * Mock for `update_option` in the services namespace.
     *
     * @var Mocks\Mock_Update_Option
     */
    private static $mock_update_option_services;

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
     * Initial test setup.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        self::$mock_current_time             = new Mocks\Mock_Current_Time( self::SERVICES_NAMESPACE );
        self::$mock_wp_hash                  = new Mocks\Mock_WP_Hash( self::SERVICES_NAMESPACE );
        self::$mock_get_option               = new Mocks\Mock_Get_Option( __NAMESPACE__ );
        self::$mock_wp_schedule_single_event = new Mocks\Mock_Wp_Schedule_Single_Event( __NAMESPACE__ );
        self::$mock_wp_clear_scheduled_hook  = new Mocks\Mock_Wp_Clear_Scheduled_Hook( __NAMESPACE__ );
        self::$mock_register_rest_route      = new Mocks\Mock_Register_Rest_Route( __NAMESPACE__ );
        self::$mock_add_action               = new Mocks\Mock_Add_Action( __NAMESPACE__ );
        self::$mock_update_option            = new Mocks\Mock_Update_Option( __NAMESPACE__ );
        self::$mock_wp_doing_cron            = new Mocks\Mock_Wp_Doing_Cron( __NAMESPACE__ );
        self::$mock_get_current_blog_id      = new Mocks\Mock_Get_Current_Blog_Id( __NAMESPACE__ );
        self::$mock_get_rest_url             = new Mocks\Mock_Get_Rest_Url( __NAMESPACE__ );
        self::$mock_current_user_can         = new Mocks\Mock_Current_User_Can( __NAMESPACE__ );
        self::$mock_wp_generate_uuid4        = new Mocks\Mock_Wp_Generate_Uuid4( __NAMESPACE__ );
        self::$mock_get_option_services      = new Mocks\Mock_Get_Option( self::SERVICES_NAMESPACE );
        self::$mock_update_option_services   = new Mocks\Mock_Update_Option( self::SERVICES_NAMESPACE );
        self::$mock_wp_upload_dir_services   = new Mocks\Mock_Wp_Upload_Dir( self::SERVICES_NAMESPACE );
        self::$mock_wp_mkdir_p_services      = new Mocks\Mock_Wp_Mkdir_P( self::SERVICES_NAMESPACE );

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
     * Test teardown.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void {
        self::$mock_current_time->disable();
        self::$mock_wp_hash->disable();
        self::$mock_get_option->disable();
        self::$mock_wp_schedule_single_event->disable();
        self::$mock_wp_clear_scheduled_hook->disable();
        self::$mock_register_rest_route->disable();
        self::$mock_add_action->disable();
        self::$mock_update_option->disable();
        self::$mock_wp_doing_cron->disable();
        self::$mock_get_current_blog_id->disable();
        self::$mock_get_rest_url->disable();
        self::$mock_current_user_can->disable();
        self::$mock_wp_generate_uuid4->disable();
        self::$mock_get_option_services->disable();
        self::$mock_update_option_services->disable();
        self::$mock_wp_upload_dir_services->disable();
        self::$mock_wp_mkdir_p_services->disable();
    }

    /**
     * Test that register_routes registers the REST endpoints.
     */
    public function testRegisterRoutesRegistersEndpoints() {
        self::$mock_register_rest_route->resetInvocationIndex();
        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->register_routes();
        $args = self::$mock_register_rest_route->get_invocation_arguments( 0 );
        $this->assertEquals( 'force-refresh/v1', $args[0] );
        $this->assertEquals( '/schedule-site-version', $args[1] );
    }

    /**
     * Test that register_actions registers the action hook.
     */
    public function testRegisterActionsRegistersHook() {
        self::$mock_add_action->resetInvocationIndex();
        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->register_actions();
        $this->assertEquals( 'init', self::$mock_add_action->get_invocation_arguments( 0 )[0] );
        $this->assertEquals( 'force_refresh_scheduled_site_refresh', self::$mock_add_action->get_last_invocation_arguments()[0] );
    }

    /**
     * Test that executeSiteRefresh saves a new site version.
     */
    public function testExecuteSiteRefreshSavesNewSiteVersion() {
        self::$mock_current_time->set_return_value( '2007-06-29 18:00:00' );
        self::$mock_update_option_services->resetInvocationIndex();

        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->executeSiteRefresh( time() );

        $this->assertEquals( 'force_refresh_current_site_version', self::$mock_update_option_services->get_invocation_arguments( 0 )[0] );
    }

    /**
     * Test that the public refreshed action names the source.
     */
    public function testExecuteSiteRefreshNamesTheScheduleAsSource() {
        $sources = array();
        \add_filter(
            'force_refresh/refreshed',
            function ( $scope, $post_id, $source ) use ( &$sources ) {
                $sources[] = $source;
            }
        );

        self::$mock_update_option_services->set_return_value( true );
        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->executeSiteRefresh( 'uuid' );

        \remove_all_filters( 'force_refresh/refreshed' );
        $this->assertSame( array( 'schedule' ), $sources );
    }

    /**
     * Test that track_cron_run saves the latest cron timestamp during cron requests.
     */
    public function testTrackCronRunSavesLatestCronTimestampDuringCronRequests() {
        self::$mock_wp_doing_cron->set_return_value( true );
        self::$mock_update_option->resetInvocationIndex();

        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->track_cron_run();

        $this->assertLastCronRunWasUpdated();
    }

    /**
     * Test that track_cron_run does nothing outside cron requests.
     */
    public function testTrackCronRunSkipsNonCronRequests() {
        self::$mock_wp_doing_cron->set_return_value( false );
        $initial_invocation_count = self::$mock_update_option->get_invocation_count();

        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->track_cron_run();

        $this->assertSame( $initial_invocation_count, self::$mock_update_option->get_invocation_count() );
    }

    /**
     * Assert that the last cron run option was updated with a timestamp.
     *
     * @return void
     */
    private function assertLastCronRunWasUpdated(): void {
        $args = self::$mock_update_option->get_last_invocation_arguments();

        $this->assertEquals( 'force_refresh_last_cron_run', $args[0] );
        $this->assertIsInt( $args[1] );
    }

    /**
     * Test that get_scheduled_refreshes returns an empty array when cron option is not an array.
     */
    public function testGetScheduledRefreshesReturnsEmptyArrayWhenCronIsNotArray() {
        self::$mock_get_option->set_return_value( false );
        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes();
        $this->assertEquals( array(), $result );
    }

    /**
     * Test that get_scheduled_refreshes returns an empty array when cron has no matching events.
     */
    public function testGetScheduledRefreshesReturnsEmptyArrayWhenNoMatchingEvents() {
        self::$mock_get_option->set_return_value(
            array(
                1234567890 => array(
                    'some_other_action' => array( 'args' => array() ),
                ),
            )
        );
        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes();
        $this->assertEquals( array(), $result );
    }

    /**
     * Test that get_scheduled_refreshes returns matching events.
     */
    public function testGetScheduledRefreshesReturnsMatchingEvents() {
        self::$mock_get_option->set_return_value(
            array(
                1234567890 => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( 'test-uuid' ) ),
                    ),
                ),
            )
        );
        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes();
        $this->assertCount( 1, $result );
    }

    /**
     * Test that get_scheduled_refreshes includes the timestamp in each returned event.
     */
    public function testGetScheduledRefreshesIncludesTimestamp() {
        $timestamp = 1234567890;
        self::$mock_get_option->set_return_value(
            array(
                $timestamp => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( 'test-uuid' ) ),
                    ),
                ),
            )
        );
        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes();
        $this->assertEquals( $timestamp, $result[0]['timestamp'] );
    }

    /**
     * Test that get_scheduled_refreshes returns events sorted by latest first.
     */
    public function testGetScheduledRefreshesReturnsSortedBySoonestFirst() {
        self::$mock_get_option->set_return_value(
            array(
                9999999999 => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( 'uuid-far' ) ),
                    ),
                ),
                1000000000 => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'def' => array( 'schedule' => false, 'args' => array( 'uuid-soon' ) ),
                    ),
                ),
            )
        );
        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes();
        $this->assertEquals( 9999999999, $result[0]['timestamp'] );
        $this->assertEquals( 1000000000, $result[1]['timestamp'] );
    }

    /**
     * Test that get_scheduled_refreshes skips non-array cron entries.
     */
    public function testGetScheduledRefreshesSkipsNonArrayCronEntries() {
        self::$mock_get_option->set_return_value(
            array(
                'version'  => 2,
                123456789  => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( 'test-uuid' ) ),
                    ),
                ),
            )
        );
        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes();
        $this->assertCount( 1, $result );
    }

    /**
     * Test that get_scheduled_refreshes_site returns a 200 response with scheduled refreshes.
     */
    public function testGetScheduledRefreshSiteReturns200Response() {
        $timestamp = 1234567890;
        self::$mock_get_option->set_return_value(
            array(
                $timestamp => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( 'test-uuid' ) ),
                    ),
                ),
            )
        );

        $response = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->get_scheduled_refreshes_site();

        $this->assertEquals( 200, $response->get_status() );
    }

    /**
     * Test that schedule_refresh_site schedules a WordPress cron event.
     */
    public function testScheduleRefreshSiteSchedulesEvent() {
        self::$mock_wp_schedule_single_event->resetInvocationIndex();
        self::$mock_wp_generate_uuid4->set_return_value( 'test-uuid-5678' );

        $timestamp          = '2026-12-31 12:00:00';
        $expected_unix_time = strtotime( $timestamp );

        $request = new \WP_REST_Request();
        $request->set_param( 'schedule_refresh_timestamp', $timestamp );

        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->schedule_refresh_site( $request );

        $args = self::$mock_wp_schedule_single_event->get_invocation_arguments( 0 );
        $this->assertEquals( $expected_unix_time, $args[0] );
        $this->assertEquals( 'force_refresh_scheduled_site_refresh', $args[1] );
        $this->assertEquals( array( 'test-uuid-5678' ), $args[2] );
    }

    /**
     * Test that schedule_refresh_site returns a 201 response.
     */
    public function testScheduleRefreshSiteReturns201Response() {
        $request = new \WP_REST_Request();
        $request->set_param( 'schedule_refresh_timestamp', '2026-12-31 12:00:00' );

        $response = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->schedule_refresh_site( $request );

        $this->assertEquals( 201, $response->get_status() );
        $this->assertSame( array( 'scheduled_refresh_time', 'id' ), array_keys( $response->get_data()['data'] ) );
    }

    /**
     * Test that schedule_refresh_site rejects a time in the past without scheduling it.
     */
    public function testScheduleRefreshSiteReturns400ResponseForAPastTime() {
        $initial_invocation_count = self::$mock_wp_schedule_single_event->get_invocation_count();

        $request = new \WP_REST_Request();
        $request->set_param( 'schedule_refresh_timestamp', '2007-06-29 18:00:00' );

        $response = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->schedule_refresh_site( $request );

        $this->assertEquals( 400, $response->get_status() );
        $this->assertEquals( 'Scheduled time must be in the future.', $response->get_data()['message'] );
        $this->assertSame( $initial_invocation_count, self::$mock_wp_schedule_single_event->get_invocation_count() );
    }

    /**
     * Test that schedule_refresh_site returns a 500 response when WordPress can't save the event.
     */
    public function testScheduleRefreshSiteReturns500ResponseWhenNotSaved() {
        self::$mock_wp_schedule_single_event->set_return_value( false );

        $request = new \WP_REST_Request();
        $request->set_param( 'schedule_refresh_timestamp', '+1 day' );

        $response = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->schedule_refresh_site( $request );
        self::$mock_wp_schedule_single_event->set_return_value( null );

        $this->assertEquals( 500, $response->get_status() );
        $this->assertEquals( 'Failed to schedule refresh.', $response->get_data()['message'] );
    }

    /**
     * Test that delete_schedule_refresh_site clears the scheduled hook.
     */
    public function testDeleteScheduleRefreshSiteClearsScheduledHook() {
        self::$mock_wp_clear_scheduled_hook->resetInvocationIndex();

        $uuid = 'test-uuid-1234';
        self::$mock_get_option->set_return_value(
            array(
                9999999999 => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( $uuid ) ),
                    ),
                ),
            )
        );
        self::$mock_wp_clear_scheduled_hook->set_return_value( 1 );

        $request = new \WP_REST_Request();
        $request->set_param( 'id', $uuid );

        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->delete_schedule_refresh_site( $request );

        $args = self::$mock_wp_clear_scheduled_hook->get_invocation_arguments( 0 );
        $this->assertEquals( 'force_refresh_scheduled_site_refresh', $args[0] );
        $this->assertEquals( array( $uuid ), $args[1] );
    }

    /**
     * Test that delete_schedule_refresh_site returns a 202 response.
     */
    public function testDeleteScheduleRefreshSiteReturns202Response() {
        $uuid = 'test-uuid-1234';
        self::$mock_get_option->set_return_value(
            array(
                9999999999 => array(
                    'force_refresh_scheduled_site_refresh' => array(
                        'abc' => array( 'schedule' => false, 'args' => array( $uuid ) ),
                    ),
                ),
            )
        );
        self::$mock_wp_clear_scheduled_hook->set_return_value( 1 );

        $request = new \WP_REST_Request();
        $request->set_param( 'id', $uuid );

        $response = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->delete_schedule_refresh_site( $request );

        $this->assertEquals( 202, $response->get_status() );
    }

    /**
     * Test that get_rest_endpoint returns the correct URL.
     */
    public function testGetRestEndpointReturnsCorrectUrl() {
        $expected_url = 'https://example.com/wp-json/force-refresh/v1/schedule-site-version';
        self::$mock_get_current_blog_id->set_return_value( 1 );
        self::$mock_get_rest_url->set_return_value( $expected_url );

        $result = Api_Handler_Admin_Schedule_Refresh_Site::get_rest_endpoint();

        $this->assertEquals( $expected_url, $result );
    }
}
