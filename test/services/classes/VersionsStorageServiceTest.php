<?php
/**
 * Our test for debug storage services.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Mocks;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/class-mocked-service-test-case.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';

/**
 * Test for Debug Storage Service
 */
final class VersionsStorageServiceTest extends Mocked_Service_Test_Case {

    /**
     * Our store for the mock of `get_option`.
     *
     * @var Mock
     */
    private static $mock_get_option;

    /**
     * Our store for the mock of `delete_option`.
     *
     * @var Mock
     */
    private static $mock_delete_option;

    /**
     * Our store for the mock of `update_option`.
     *
     * @var Mocks\Mock_Update_Option
     */
    private static $mock_update_option;

    /**
     * Mock for `wp_upload_dir`.
     *
     * @var Mocks\Mock_Wp_Upload_Dir
     */
    private static $mock_wp_upload_dir;

    /**
     * Mock for `wp_mkdir_p`.
     *
     * @var Mocks\Mock_Wp_Mkdir_P
     */
    private static $mock_wp_mkdir_p;

    /**
     * Mock for `wp_json_encode`.
     *
     * @var Mocks\Mock_Wp_Json_Encode
     */
    private static $mock_wp_json_encode;


    /**
     * Absolute path to the temporary uploads directory.
     *
     * @var string
     */
    private static string $temp_dir;

    /**
     * Initial test setup.
     *
     * @return  void
     */
    public static function setUpBeforeClass(): void {
        self::$temp_dir = sys_get_temp_dir() . '/force-refresh-versions-test-' . uniqid();
        mkdir( self::$temp_dir, 0755, true );

        self::$mock_get_option     = new Mocks\Mock_Get_Option( __NAMESPACE__ );
        self::$mock_delete_option  = new Mocks\Mock_Delete_Option( __NAMESPACE__ );
        self::$mock_update_option  = new Mocks\Mock_Update_Option( __NAMESPACE__ );
        self::$mock_wp_upload_dir  = new Mocks\Mock_Wp_Upload_Dir( __NAMESPACE__ );
        self::$mock_wp_mkdir_p     = new Mocks\Mock_Wp_Mkdir_P( __NAMESPACE__ );
        self::$mock_wp_json_encode = new Mocks\Mock_Wp_Json_Encode( __NAMESPACE__ );

        self::$mock_wp_upload_dir->set_return_value(
            array(
                'basedir' => self::$temp_dir,
                'baseurl' => 'http://example.com/wp-content/uploads',
            )
        );
    }

    /**
     * Reset the get_option mock and clean the version file before each test.
     *
     * @return void
     */
    public function setUp(): void {
        // Default to static file polling disabled so existing tests are unaffected.
        self::$mock_get_option->set_return_value( false );
        self::$mock_get_option->clear_option_map();
        self::$mock_update_option->set_implementation( null );
        self::$mock_update_option->set_return_value( true );

        $file = self::$temp_dir . '/force-refresh/version.json';

        if ( is_dir( dirname( $file ) ) ) {
            chmod( dirname( $file ), 0755 );
        }

        if ( file_exists( $file ) ) {
            unlink( $file );
        }
    }

    /**
     * Test teardown.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void {
        self::disable_mocks(
            array(
                self::$mock_get_option,
                self::$mock_delete_option,
                self::$mock_update_option,
                self::$mock_wp_upload_dir,
                self::$mock_wp_mkdir_p,
                self::$mock_wp_json_encode,
            )
        );

        self::remove_temp_dir( self::$temp_dir );
    }

    /**
     * Recursively remove a directory and all its contents.
     *
     * @param string $path The directory to remove.
     *
     * @return void
     */
    private static function remove_temp_dir( string $path ): void {
        if ( ! is_dir( $path ) ) {
            return;
        }

        $entries = array_diff( scandir( $path ), array( '.', '..' ) );

        foreach ( $entries as $entry ) {
            $full_path = $path . '/' . $entry;
            is_dir( $full_path ) ? self::remove_temp_dir( $full_path ) : unlink( $full_path );
        }

        rmdir( $path );
    }

    /**
     * Return the path to the expected version file in the temp dir.
     *
     * @return string
     */
    private function get_version_file_path(): string {
        return self::$temp_dir . '/force-refresh/version.json';
    }

    /**
     * Write the version file, bypassing the service.
     *
     * @param array $data The data to write.
     *
     * @return void
     */
    private function write_version_file( array $data ): void {
        $dir = dirname( $this->get_version_file_path() );
        if ( ! is_dir( $dir ) ) {
            mkdir( $dir, 0755, true );
        }
        file_put_contents( $this->get_version_file_path(), json_encode( $data ) );
    }

    /**
     * Read the version file, bypassing the service.
     *
     * @return array
     */
    private function read_version_file(): array {
        return json_decode( file_get_contents( $this->get_version_file_path() ), true );
    }

    /**
     * Start with these options, and make update_option change what get_option returns.
     *
     * @param array $options The saved options.
     *
     * @return void
     */
    private function keep_saved_options( array $options ): void {
        foreach ( $options as $name => $value ) {
            self::$mock_get_option->set_option_value( $name, $value );
        }
        self::$mock_update_option->set_implementation(
            function ( string $name, $value ) {
                self::$mock_get_option->set_option_value( $name, $value );
                return true;
            }
        );
    }

    /**
     * When the site version isn't set.
     */
    public function testReturnsZeroIfSiteVersionIsNotSet() {
        self::$mock_get_option->set_return_value( null );
        $site_version = Versions_Storage_Service::get_site_version();
        $this->assertEquals( '0', $site_version );
    }

    /**
     * When the site version is set.
     */
    public function testReturnsSiteVersionIfSiteVersionIsSet() {
        $site_version = '1984';
        self::$mock_get_option->set_return_value( $site_version );
        $result = Versions_Storage_Service::get_site_version();
        $this->assertEquals( $site_version, $result );
    }

    /**
     * Updating the site version.
     */
    public function testSetSiteVersion() {
        $site_version_new = '1984';

        $this->assertTrue( Versions_Storage_Service::set_site_version( $site_version_new ) );

        $this->assert_last_mock_call_equals( self::$mock_update_option, array( 'force_refresh_current_site_version', $site_version_new ) );
    }

    /**
     * A site version that could not be saved keeps the old version, so no page reloads.
     */
    public function testSetSiteVersionThatFailsToSaveKeepsTheOldVersion(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'oldversion' );
        self::$mock_update_option->set_return_value( false );
        $deletes_before = self::$mock_delete_option->get_invocation_count();

        $this->assertFalse( Versions_Storage_Service::set_site_version( 'newversion' ) );
        $this->assertSame( $deletes_before, self::$mock_delete_option->get_invocation_count() );
        $this->assertFileDoesNotExist( $this->get_version_file_path() );
    }

    /**
     * WordPress' update_option returns false for an unchanged value, which is still saved.
     */
    public function testSetSiteVersionSucceedsWhenTheVersionIsAlreadyStored(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'sameversion' );
        self::$mock_update_option->set_return_value( false );

        $this->assertTrue( Versions_Storage_Service::set_site_version( 'sameversion' ) );
    }

    /**
     * Another request may have just saved the same version, so the cached options are dropped before checking.
     */
    public function testSetSiteVersionChecksTheDatabaseInsteadOfTheCache(): void {
        self::$mock_update_option->set_return_value( false );
        $GLOBALS['wp_cache_delete_calls'] = array();

        Versions_Storage_Service::set_site_version( 'newversion' );

        $this->assertSame(
            array(
                array( 'force_refresh_current_site_version', 'options' ),
                array( 'alloptions', 'options' ),
                array( 'notoptions', 'options' ),
            ),
            $GLOBALS['wp_cache_delete_calls']
        );
    }

    /**
     * A page version that could not be saved isn't written to the version file.
     */
    public function testSetPageVersionThatFailsToSaveReturnsFalse(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array( '42' => 'oldversion' ) );
        self::$mock_update_option->set_return_value( false );

        $this->assertFalse( Versions_Storage_Service::set_page_version( 42, 'newversion' ) );
        $this->assertFileDoesNotExist( $this->get_version_file_path() );
    }

    /**
     * A page version that is already stored counts as saved.
     */
    public function testSetPageVersionSucceedsWhenTheVersionIsAlreadyStored(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array( '42' => 'sameversion' ) );
        self::$mock_update_option->set_return_value( false );

        $this->assertTrue( Versions_Storage_Service::set_page_version( 42, 'sameversion' ) );
    }

    /**
     * Another process can have refreshed another page since the list of pages was cached.
     */
    public function testSetPageVersionReadsTheOtherPagesFromTheDatabase(): void {
        $GLOBALS['wp_cache_delete_calls'] = array();

        Versions_Storage_Service::set_page_version( 42, 'newversion' );

        $this->assertContains( array( 'force_refresh_page_versions', 'options' ), $GLOBALS['wp_cache_delete_calls'] );
        $this->assertContains( array( 'alloptions', 'options' ), $GLOBALS['wp_cache_delete_calls'] );
    }

    /**
     * The update method can have changed since a long-running process cached it.
     */
    public function testPublishVersionsReadsTheUpdateMethodFromTheDatabase(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_use_static_file_polling', '' );
        $GLOBALS['wp_cache_delete_calls'] = array();

        $this->assertTrue( Versions_Storage_Service::publish_versions() );

        $this->assertContains( array( 'force_refresh_use_static_file_polling', 'options' ), $GLOBALS['wp_cache_delete_calls'] );
        $this->assertContains( array( 'alloptions', 'options' ), $GLOBALS['wp_cache_delete_calls'] );
    }

    /**
     * Updating the page version stores it in the single option.
     */
    public function testSetPageVersion() {
        $page_id          = 2007;
        $page_version_new = '1984';

        self::$mock_update_option->resetInvocationIndex();

        Versions_Storage_Service::set_page_version( $page_id, $page_version_new );

        $args = self::$mock_update_option->get_last_invocation_arguments();
        $this->assertSame( 'force_refresh_page_versions', $args[0] );
        $this->assertSame( $page_version_new, $args[1][ (string) $page_id ] );
    }

    /**
     * get_page_version returns the stored version for a page.
     */
    public function testGetPageVersionReturnsStoredVersion(): void {
        self::$mock_get_option->set_option_value(
            'force_refresh_page_versions',
            array( '42' => 'pageversion' )
        );

        $this->assertSame( 'pageversion', Versions_Storage_Service::get_page_version( 42 ) );
    }

    /**
     * get_page_version returns '0' when no version is stored for the page.
     */
    public function testGetPageVersionReturnsZeroWhenNotSet(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array() );

        $this->assertSame( '0', Versions_Storage_Service::get_page_version( 99 ) );
    }

    /**
     * Two page refreshes at the same moment are both kept.
     */
    public function testSetPageVersionKeepsAPageRefreshedMeanwhile(): void {
        $this->keep_saved_options( array( 'force_refresh_page_versions' => array( 7 => 'old' ) ) );
        $GLOBALS['wpdb']->before_option_change = function () {
            $GLOBALS['wpdb']->before_option_change = null;
            self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array( 7 => 'theirs' ) );
        };

        $this->assertTrue( Versions_Storage_Service::set_page_version( 42, 'mine' ) );
        $this->assertSame( 'theirs', Versions_Storage_Service::get_page_version( 7 ) );
        $this->assertSame( 'mine', Versions_Storage_Service::get_page_version( 42 ) );
    }

    /**
     * Refreshes within the same second get their own versions, in the format versions always had.
     */
    public function testGetNewVersionIsDifferentEachTime() {
        $versions = array();
        for ( $i = 0; $i < 20; $i++ ) {
            $versions[] = Versions_Storage_Service::get_new_version();
        }

        $this->assertSame( $versions, array_unique( $versions ) );
        $this->assertSame( $versions, preg_grep( '/^[0-9a-f]{8}$/', $versions ) );
    }

    // -------------------------------------------------------------------------
    // Static file sync
    // -------------------------------------------------------------------------

    /**
     * Without static file polling, saved versions are available right away and no file is written.
     */
    public function testPublishVersionsWritesNoFileWhenOptionIsOff(): void {
        $this->assertTrue( Versions_Storage_Service::publish_versions() );
        $this->assertFileDoesNotExist( $this->get_version_file_path() );
    }

    /**
     * Publishing writes everything that is saved to the file, so a refresh of the site or a page
     * that couldn't be written earlier isn't lost.
     */
    #[DataProvider( 'provideSaves' )]
    public function testPublishVersionsWritesAllVersions( callable $save, array $expected ): void {
        $this->keep_saved_options(
            array(
                'force_refresh_use_static_file_polling' => '1',
                'force_refresh_current_site_version'    => 'site-saved',
                'force_refresh_page_versions'           => array( 7 => 'page-saved' ),
            )
        );
        $this->write_version_file( array( 'site' => 'outdated' ) );

        $save();

        $this->assertTrue( Versions_Storage_Service::publish_versions() );
        $this->assertSame( $expected, $this->read_version_file() );
    }

    public static function provideSaves(): array {
        return array(
            'site' => array(
                fn () => Versions_Storage_Service::set_site_version( 'new' ),
                array( 'site' => 'new', 'pages' => array( 7 => 'page-saved' ) ),
            ),
            'page' => array(
                fn () => Versions_Storage_Service::set_page_version( 42, 'new' ),
                array( 'site' => 'site-saved', 'pages' => array( 7 => 'page-saved', 42 => 'new' ) ),
            ),
        );
    }

    // -------------------------------------------------------------------------
    // sync_version_file
    // -------------------------------------------------------------------------

    /**
     * sync_version_file writes the current site version to the file.
     */
    public function testSyncVersionFileWritesSiteVersion(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'abc12345' );
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array() );

        Versions_Storage_Service::sync_version_file();

        $this->assertFileExists( $this->get_version_file_path() );
        $content = json_decode( file_get_contents( $this->get_version_file_path() ), true );
        $this->assertSame( 'abc12345', $content['site'] );
    }

    /**
     * sync_version_file includes page versions from the option.
     */
    public function testSyncVersionFileWritesPageVersions(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'siteversion' );
        self::$mock_get_option->set_option_value(
            'force_refresh_page_versions',
            array( '10' => 'pv1', '20' => 'pv2' )
        );

        Versions_Storage_Service::sync_version_file();

        $content = json_decode( file_get_contents( $this->get_version_file_path() ), true );
        $this->assertArrayHasKey( 'pages', $content );
        $this->assertSame( 'pv1', $content['pages']['10'] );
        $this->assertSame( 'pv2', $content['pages']['20'] );
    }

    /**
     * A refresh that is saved by another request while the file is written ends up in it too.
     */
    public function testSyncVersionFileIncludesARefreshSavedMeanwhile(): void {
        $this->keep_saved_options( array( 'force_refresh_current_site_version' => 'mine' ) );
        $rename = new Mocks\Mock_Function(
            __NAMESPACE__,
            'rename',
            function ( string $from, string $to ) {
                self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'theirs' );
                return \rename( $from, $to );
            }
        );

        try {
            $this->assertTrue( Versions_Storage_Service::sync_version_file() );
        } finally {
            $rename->disable();
        }
        $this->assertSame( array( 'site' => 'theirs' ), $this->read_version_file() );
    }

    /**
     * A file that can't be written isn't a success.
     */
    public function testSyncVersionFileReturnsFalseWhenTheFileStaysOutdated(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'new' );
        $this->write_version_file( array( 'site' => 'old' ) );
        chmod( $this->get_version_file_path(), 0444 );
        chmod( dirname( $this->get_version_file_path() ), 0555 );

        $this->assertFalse( Versions_Storage_Service::sync_version_file() );
        $this->assertSame( array( 'site' => 'old' ), $this->read_version_file() );
    }

    /**
     * sync_version_file omits the pages key when no page versions are stored.
     */
    public function testSyncVersionFileOmitsPagesKeyWhenNoPagesExist(): void {
        self::$mock_get_option->set_option_value( 'force_refresh_current_site_version', 'siteversion' );
        self::$mock_get_option->set_option_value( 'force_refresh_page_versions', array() );

        Versions_Storage_Service::sync_version_file();

        $content = json_decode( file_get_contents( $this->get_version_file_path() ), true );
        $this->assertArrayNotHasKey( 'pages', $content );
    }
}
