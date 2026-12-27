<?php
/**
 * Tests for the Refresh_Service class.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Mocks;
use JordanLeven\Plugins\ForceRefresh\Test\Outdated_Version_File;

require_once __DIR__ . '/../../helpers/trait-outdated-version-file.php';
require_once __DIR__ . '/class-mocked-service-test-case.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-counter-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-service.php';

/**
 * Tests for Refresh_Service.
 */
final class RefreshServiceTest extends Mocked_Service_Test_Case {

    use Outdated_Version_File;

    /** @var Mocks\Mock_Get_Option */
    private static $mock_get_option;

    /** @var Mocks\Mock_Update_Option */
    private static $mock_update_option;

    /** @var Mocks\Mock_Current_Time */
    private static $mock_current_time;

    /** @var Mocks\Mock_WP_Hash */
    private static $mock_wp_hash;

    /** @var Mocks\Mock_Wp_Upload_Dir */
    private static $mock_wp_upload_dir;

    /** @var Mocks\Mock_Wp_Mkdir_P */
    private static $mock_wp_mkdir_p;

    /** @var Mocks\Mock_Wp_Json_Encode */
    private static $mock_wp_json_encode;

    /** @var string */
    private static string $temp_dir;

    public static function setUpBeforeClass(): void {
        self::$temp_dir = sys_get_temp_dir() . '/force-refresh-refresh-service-test-' . uniqid();
        mkdir( self::$temp_dir, 0755, true );

        self::$mock_get_option     = new Mocks\Mock_Get_Option( __NAMESPACE__ );
        self::$mock_update_option  = new Mocks\Mock_Update_Option( __NAMESPACE__ );
        self::$mock_current_time   = new Mocks\Mock_Current_Time( __NAMESPACE__ );
        self::$mock_wp_hash        = new Mocks\Mock_WP_Hash( __NAMESPACE__ );
        self::$mock_wp_upload_dir  = new Mocks\Mock_Wp_Upload_Dir( __NAMESPACE__ );
        self::$mock_wp_mkdir_p     = new Mocks\Mock_Wp_Mkdir_P( __NAMESPACE__ );
        self::$mock_wp_json_encode = new Mocks\Mock_Wp_Json_Encode( __NAMESPACE__ );

    }

    public function setUp(): void {
        self::$mock_wp_upload_dir->set_return_value(
            array(
                'basedir' => self::$temp_dir,
                'baseurl' => 'http://example.com/wp-content/uploads',
            )
        );
        self::$mock_get_option->set_return_value( false );
        self::$mock_get_option->clear_option_map();
        self::$mock_update_option->resetInvocationIndex();
        self::$mock_update_option->set_return_value( true );
        \remove_all_filters( 'force_refresh/refreshed' );
    }

    public static function tearDownAfterClass(): void {
        self::disable_mocks(
            array(
                self::$mock_get_option,
                self::$mock_update_option,
                self::$mock_current_time,
                self::$mock_wp_hash,
                self::$mock_wp_upload_dir,
                self::$mock_wp_mkdir_p,
                self::$mock_wp_json_encode,
            )
        );

        self::remove_temp_dir( self::$temp_dir );
    }

    private static function remove_temp_dir( string $path ): void {
        if ( ! is_dir( $path ) ) {
            return;
        }

        foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $entry ) {
            $full = $path . '/' . $entry;
            is_dir( $full ) ? self::remove_temp_dir( $full ) : unlink( $full );
        }

        rmdir( $path );
    }

    /**
     * set_new_site_version returns a non-empty version string.
     */
    public function testSetNewSiteVersionReturnsVersion(): void {
        self::$mock_current_time->set_return_value( '2024-01-01 00:00:00' );
        self::$mock_get_option->set_option_value( 'force_refresh_refresh_count_site', 0 );

        $version = Refresh_Service::update_version_site();

        $this->assertNotEmpty( $version );
    }

    /**
     * set_new_site_version increments the site refresh counter.
     *
     * The counter increment is the last update_option call made by the method.
     */
    public function testSetNewSiteVersionIncrementsCounter(): void {
        self::$mock_current_time->set_return_value( '2024-01-01 00:00:00' );
        self::$mock_get_option->set_option_value( 'force_refresh_refresh_count_site', 3 );

        Refresh_Service::update_version_site();

        $args = self::$mock_update_option->get_last_invocation_arguments();
        $this->assertSame( 'force_refresh_refresh_count_site', $args[0] );
        $this->assertSame( 4, $args[1] );
    }

    /**
     * set_new_page_version returns a non-empty version string.
     */
    public function testSetNewPageVersionReturnsVersion(): void {
        self::$mock_current_time->set_return_value( '2024-01-01 00:00:00' );
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array() );
        self::$mock_get_option->set_option_value( 'force_refresh_refresh_count_page', array() );

        $version = Refresh_Service::update_version_page( 42 );

        $this->assertNotEmpty( $version );
    }

    /**
     * set_new_page_version increments the page refresh counter for the correct page.
     *
     * The counter increment is the last update_option call made by the method.
     */
    public function testSetNewPageVersionIncrementsCounter(): void {
        self::$mock_current_time->set_return_value( '2024-01-01 00:00:00' );
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array() );
        self::$mock_get_option->set_option_value(
            'force_refresh_refresh_count_page',
            array( '42' => 5 )
        );

        Refresh_Service::update_version_page( 42 );

        $args = self::$mock_update_option->get_last_invocation_arguments();
        $this->assertSame( 'force_refresh_refresh_count_page', $args[0] );
        $this->assertSame( 6, $args[1]['42'] );
    }

    /**
     * A site refresh records its Unix time, which doesn't depend on the site's time zone.
     */
    public function testSiteRefreshRecordsItsTime(): void {
        $before = time();
        Refresh_Service::update_version_site();

        // The version is saved first, then the time.
        list( $option, $value ) = self::$mock_update_option->get_invocation_arguments( -1 );
        $this->assertSame( 'force_refresh_last_site_refresh', $option );
        $this->assertGreaterThanOrEqual( $before, $value );
        $this->assertLessThanOrEqual( time(), $value );
    }

    /**
     * A site refresh that could not be saved returns an error, and records no time or count.
     */
    public function testSiteRefreshThatFailsToSaveReturnsAnError(): void {
        self::$mock_update_option->set_return_value( false );
        $calls_before = self::$mock_update_option->get_invocation_count();

        $this->assert_error( 'refresh_not_saved', Refresh_Service::update_version_site() );
        $this->assertSame( $calls_before + 1, self::$mock_update_option->get_invocation_count() );
        $this->assertSame( 'force_refresh_current_site_version', self::$mock_update_option->get_last_invocation_arguments()[0] );
    }

    /**
     * A page refresh that could not be saved returns an error, and isn't counted.
     */
    public function testPageRefreshThatFailsToSaveReturnsAnError(): void {
        self::$mock_update_option->set_return_value( false );
        $calls_before = self::$mock_update_option->get_invocation_count();

        $this->assert_error( 'refresh_not_saved', Refresh_Service::update_version_page( 42 ) );
        $this->assertSame( $calls_before + 1, self::$mock_update_option->get_invocation_count() );
        $this->assertSame( 'force_refresh_page_versions', self::$mock_update_option->get_last_invocation_arguments()[0] );
    }

    /**
     * Record every call to the public action.
     *
     * @return \ArrayObject The arguments of each call.
     */
    private static function record_refreshed_actions(): \ArrayObject {
        $calls = new \ArrayObject();
        \add_filter(
            'force_refresh/refreshed',
            function ( ...$args ) use ( $calls ) {
                $calls[] = $args;
            }
        );
        return $calls;
    }

    /**
     * A site refresh fires the public action once, with where it came from.
     */
    public function testSiteRefreshFiresAction(): void {
        $calls = self::record_refreshed_actions();

        Refresh_Service::update_version_site( Refresh_Service::SOURCE_SCHEDULE );

        $this->assertSame( array( array( 'site', 0, 'schedule' ) ), $calls->getArrayCopy() );
    }

    /**
     * A page refresh fires the public action once, with its post ID.
     */
    public function testPageRefreshFiresAction(): void {
        $calls = self::record_refreshed_actions();

        Refresh_Service::update_version_page( 42, Refresh_Service::SOURCE_BUTTON );

        $this->assertSame( array( array( 'page', 42, 'button' ) ), $calls->getArrayCopy() );
    }

    /**
     * A refresh that could not be saved returns an error and doesn't fire the public action.
     */
    public function testRefreshThatFailsToSaveFiresNoAction(): void {
        $calls = self::record_refreshed_actions();
        self::$mock_update_option->set_return_value( false );

        $this->assert_error( 'refresh_not_saved', Refresh_Service::update_version_site() );
        $this->assert_error( 'refresh_not_saved', Refresh_Service::update_version_page( 42 ) );
        $this->assertCount( 0, $calls );
    }

    /**
     * A refresh that browsers can't get, because their static file stays outdated, returns an error.
     * Only the new version is saved: no time, no count and no action.
     */
    public function testRefreshThatFailsToReachTheStaticFileIsNotRecorded(): void {
        $calls = self::record_refreshed_actions();
        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'new' );
        self::$mock_wp_upload_dir->set_return_value( $this->create_outdated_version_file() );
        $saves_before = self::$mock_update_option->get_invocation_count();

        $this->assert_error( 'static_file_not_updated', Refresh_Service::update_version_site( Refresh_Service::SOURCE_SCHEDULE ) );
        $this->assertSame( 'force_refresh_current_site_version', self::$mock_update_option->get_last_invocation_arguments()[0] );
        $this->assert_error( 'static_file_not_updated', Refresh_Service::update_version_page( 42 ) );
        $this->assertSame( 'force_refresh_page_versions', self::$mock_update_option->get_last_invocation_arguments()[0] );

        $this->assertSame( $saves_before + 2, self::$mock_update_option->get_invocation_count() );
        $this->assertCount( 0, $calls );
    }

    /**
     * Without a static file, browsers use the REST API, so the refresh does reach them.
     */
    public function testRefreshSucceedsWhenThereIsNoStaticFile(): void {
        $calls = self::record_refreshed_actions();
        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        $upload_dir = $this->create_outdated_version_file();
        self::$mock_wp_upload_dir->set_return_value( $upload_dir );
        chmod( $upload_dir['basedir'] . '/force-refresh', 0755 );
        unlink( $upload_dir['basedir'] . '/force-refresh/version.json' );
        chmod( $upload_dir['basedir'] . '/force-refresh', 0555 );

        $this->assertIsString( Refresh_Service::update_version_site() );
        $this->assertCount( 1, $calls );
    }

    /**
     * Assert that a refresh failed for this reason.
     *
     * @param string $code   The expected error code.
     * @param mixed  $result What the refresh returned.
     *
     * @return void
     */
    private function assert_error( string $code, $result ): void {
        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( $code, $result->get_error_code() );
    }

    /**
     * The last site refresh is null until one is recorded.
     */
    public function testLastSiteRefreshIsNullUntilRecorded(): void {
        $this->assertNull( Refresh_Service::get_last_site_refresh() );

        self::$mock_get_option->set_option_value( 'force_refresh_last_site_refresh', '1798314060' );
        $this->assertSame( 1798314060, Refresh_Service::get_last_site_refresh() );
    }
}
