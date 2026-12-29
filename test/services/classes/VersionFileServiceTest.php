<?php
/**
 * Tests for Version_File_Service.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Mocks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/class-mocked-service-test-case.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';

/**
 * Test for Version_File_Service.
 */
final class VersionFileServiceTest extends Mocked_Service_Test_Case {

    /**
     * Absolute path to the temporary uploads directory used across all tests.
     *
     * @var string
     */
    private static string $temp_dir;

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
     * Set up shared mocks and a temp uploads directory for the test class.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        self::$temp_dir = sys_get_temp_dir() . '/force-refresh-test-' . uniqid();
        mkdir( self::$temp_dir, 0755, true );

        self::$mock_wp_upload_dir = new Mocks\Mock_Wp_Upload_Dir( __NAMESPACE__ );
        self::$mock_wp_mkdir_p    = new Mocks\Mock_Wp_Mkdir_P( __NAMESPACE__ );
        self::$mock_wp_json_encode = new Mocks\Mock_Wp_Json_Encode( __NAMESPACE__ );

        self::$mock_wp_upload_dir->set_return_value(
            array(
                'basedir' => self::$temp_dir,
                'baseurl' => 'http://example.com/wp-content/uploads',
            )
        );
    }

    /**
     * Remove the version file and its directory before each test so every
     * test starts from a clean slate.
     *
     * @return void
     */
    public function setUp(): void {
        if ( is_dir( self::get_expected_dir_path() ) ) {
            chmod( self::get_expected_dir_path(), 0755 );
        }

        self::remove_directory( self::get_expected_dir_path() );
    }

    /**
     * Disable all mocks and remove the temp directory after the test class.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void {
        self::disable_mocks(
            array(
                self::$mock_wp_upload_dir,
                self::$mock_wp_mkdir_p,
                self::$mock_wp_json_encode,
            )
        );

        self::remove_directory( self::$temp_dir );
    }

    // -------------------------------------------------------------------------
    // read()
    // -------------------------------------------------------------------------

    /**
     * Returns an empty array when the version file does not exist.
     */
    public function testReadReturnsEmptyArrayWhenFileDoesNotExist(): void {
        $result = Version_File_Service::read();

        $this->assertSame( array(), $result );
    }

    /**
     * Returns the decoded JSON content when the file exists.
     */
    public function testReadReturnsDecodedContentWhenFileExists(): void {
        $data = array( 'site' => 'abc12345', 'pages' => array( '42' => 'xyz78901' ) );
        $this->write_file_directly( $data );

        $result = Version_File_Service::read();

        $this->assertSame( $data, $result );
    }

    /**
     * Returns an empty array when the file exists but contains invalid JSON.
     */
    public function testReadReturnsEmptyArrayWhenFileContainsInvalidJson(): void {
        mkdir( self::get_expected_dir_path(), 0755, true );
        file_put_contents( self::get_expected_file_path(), 'not-valid-json' );

        $result = Version_File_Service::read();

        $this->assertSame( array(), $result );
    }

    // -------------------------------------------------------------------------
    // write()
    // -------------------------------------------------------------------------

    /**
     * Creates the uploads directory when it does not exist before writing.
     */
    public function testWriteCreatesDirectoryWhenAbsent(): void {
        $this->assertDirectoryDoesNotExist( self::get_expected_dir_path() );

        Version_File_Service::write( array( 'site' => 'abc12345' ) );

        $this->assertDirectoryExists( self::get_expected_dir_path() );
    }

    /**
     * Persists the correct JSON content to disk.
     */
    public function testWritePersistsCorrectContent(): void {
        $data = array( 'site' => 'abc12345', 'pages' => array() );

        Version_File_Service::write( $data );

        $written = json_decode( file_get_contents( self::get_expected_file_path() ), true );
        $this->assertSame( $data, $written );
    }

    /**
     * Does not fail when the directory already exists.
     */
    public function testWriteSucceedsWhenDirectoryAlreadyExists(): void {
        mkdir( self::get_expected_dir_path(), 0755, true );

        Version_File_Service::write( array( 'site' => 'abc12345' ) );

        $this->assertFileExists( self::get_expected_file_path() );
    }

    /**
     * A file that can't be written itself, such as one from another user, is replaced.
     */
    public function testWriteReplacesAFileThatIsNotWritable(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        chmod( self::get_expected_file_path(), 0444 );
        $old_file = fileinode( self::get_expected_file_path() );

        $this->assertTrue( Version_File_Service::write( array( 'site' => 'new' ) ) );

        clearstatcache();
        $this->assertSame( array( 'site' => 'new' ), Version_File_Service::read() );
        $this->assertNotSame( $old_file, fileinode( self::get_expected_file_path() ) );
        $this->assert_only_the_version_file_is_left();
    }

    /**
     * The file gets the permissions WordPress gives media uploads, so the web server can read it.
     */
    public function testWriteUsesThePermissionsOfUploads(): void {
        mkdir( self::get_expected_dir_path() );
        chmod( self::get_expected_dir_path(), 0775 );

        Version_File_Service::write( array( 'site' => 'abc12345' ) );

        clearstatcache();
        $this->assertSame( 0664, fileperms( self::get_expected_file_path() ) & 0777 );
    }

    /**
     * WordPress choosing FTP doesn't matter, since uploads are written directly.
     */
    public function testWriteDoesNotUseTheGlobalFilesystem(): void {
        $GLOBALS['wp_filesystem'] = new class() extends \WP_Filesystem_Base {};

        try {
            Version_File_Service::write( array( 'site' => 'abc12345' ) );
            $this->assertSame( array( 'site' => 'abc12345' ), Version_File_Service::read() );
            Version_File_Service::delete();
            $this->assertFileDoesNotExist( self::get_expected_file_path() );
        } finally {
            unset( $GLOBALS['wp_filesystem'] );
        }
    }

    /**
     * When the file can't be replaced, it's written in place.
     */
    public function testWriteFallsBackWhenTheFileCannotBeReplaced(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        $rename = new Mocks\Mock_Function( __NAMESPACE__, 'rename', fn () => false );

        try {
            Version_File_Service::write( array( 'site' => 'new' ) );
        } finally {
            $rename->disable();
        }

        $this->assertSame( array( 'site' => 'new' ), Version_File_Service::read() );
        $this->assert_only_the_version_file_is_left();
    }

    /**
     * A file that is writable in a directory that isn't is written in place too.
     */
    public function testWriteFallsBackWhenOnlyTheFileIsWritable(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        chmod( self::get_expected_dir_path(), 0555 );

        Version_File_Service::write( array( 'site' => 'new' ) );

        $this->assertSame( array( 'site' => 'new' ), Version_File_Service::read() );
    }

    /**
     * A full disk doesn't damage the file that browsers read.
     */
    public function testWriteKeepsTheOldFileWhenTheDiskIsFull(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        $GLOBALS['wp_stub_disk_full'] = true;

        try {
            Version_File_Service::write( array( 'site' => 'new' ) );
        } finally {
            unset( $GLOBALS['wp_stub_disk_full'] );
        }

        $this->assertSame( array( 'site' => 'old' ), Version_File_Service::read() );
        $this->assert_only_the_version_file_is_left();
    }

    /**
     * When nothing is writable, the old file stays as it is and PHP doesn't print a warning.
     */
    public function testWriteKeepsTheOldFileWhenNothingIsWritable(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        chmod( self::get_expected_file_path(), 0444 );
        chmod( self::get_expected_dir_path(), 0555 );

        $this->assertFalse( Version_File_Service::write( array( 'site' => 'new' ) ) );

        $this->assertSame( array( 'site' => 'old' ), Version_File_Service::read() );
        $this->assert_only_the_version_file_is_left();
    }

    /**
     * Deletes temporary files that an earlier write left behind, but not one another request may be writing now.
     */
    public function testWriteDeletesStaleTemporaryFiles(): void {
        mkdir( self::get_expected_dir_path(), 0755, true );
        $stale  = self::get_expected_file_path() . '.' . str_repeat( 'a', 32 ) . '.tmp';
        $recent = self::get_expected_file_path() . '.' . str_repeat( 'b', 32 ) . '.tmp';
        $other  = self::get_expected_file_path() . '.backup.tmp';

        foreach ( array( $stale, $recent, $other ) as $file ) {
            file_put_contents( $file, '{}' );
            touch( $file, time() - 2 * MINUTE_IN_SECONDS );
        }
        touch( $recent, time() - 10 );

        $this->assertTrue( Version_File_Service::write( array( 'site' => 'abc12345' ) ) );

        $this->assertFileDoesNotExist( $stale );
        $this->assertFileExists( $recent );
        $this->assertFileExists( $other );
    }

    // -------------------------------------------------------------------------
    // may_be_in_use()
    // -------------------------------------------------------------------------

    /**
     * Browsers use the REST API when there is no file, or when it isn't valid JSON.
     */
    public function testAMissingOrInvalidFileIsNotInUse(): void {
        $this->assertFalse( Version_File_Service::may_be_in_use() );

        $this->write_file_directly( array( 'site' => 'abc12345' ) );
        $this->assertTrue( Version_File_Service::may_be_in_use() );

        file_put_contents( self::get_expected_file_path(), '' );
        $this->assertFalse( Version_File_Service::may_be_in_use() );
    }

    /**
     * Browsers use the REST API when the file holds a value that JavaScript treats as false.
     *
     * @param string $contents The contents of the file.
     */
    #[DataProvider( 'provideFalsyContents' )]
    public function testAFileWithAFalsyValueIsNotInUse( string $contents ): void {
        mkdir( self::get_expected_dir_path(), 0755, true );
        file_put_contents( self::get_expected_file_path(), $contents );

        $this->assertFalse( Version_File_Service::may_be_in_use() );
    }

    /**
     * Values that JavaScript treats as false.
     *
     * @return array<string, array{string}>
     */
    public static function provideFalsyContents(): array {
        return array(
            'zero'         => array( '0' ),
            'false'        => array( 'false' ),
            'empty string' => array( '""' ),
            'null'         => array( 'null' ),
        );
    }

    /**
     * Browsers read a file with any other value, even an empty object, so it's in use.
     */
    public function testAFileWithAnEmptyObjectIsInUse(): void {
        mkdir( self::get_expected_dir_path(), 0755, true );
        file_put_contents( self::get_expected_file_path(), '{}' );

        $this->assertTrue( Version_File_Service::may_be_in_use() );
    }

    /**
     * A file that this user can't see or read may still be read by browsers.
     */
    public function testAFileThatCannotBeSeenMayBeInUse(): void {
        $this->write_file_directly( array( 'site' => 'abc12345' ) );

        chmod( self::get_expected_file_path(), 0000 );
        $this->assertTrue( Version_File_Service::may_be_in_use() );

        chmod( self::get_expected_dir_path(), 0000 );
        clearstatcache();
        $this->assertTrue( Version_File_Service::may_be_in_use() );
    }

    // -------------------------------------------------------------------------
    // delete()
    // -------------------------------------------------------------------------

    /**
     * Removes the version file from disk.
     */
    public function testDeleteRemovesFile(): void {
        $this->write_file_directly( array( 'site' => 'abc12345' ) );
        $this->assertFileExists( self::get_expected_file_path() );

        $this->assertTrue( Version_File_Service::delete() );

        $this->assertFileDoesNotExist( self::get_expected_file_path() );
    }

    /**
     * Does not raise an error when the file does not exist.
     */
    public function testDeleteIsSafeWhenFileDoesNotExist(): void {
        $this->assertFileDoesNotExist( self::get_expected_file_path() );

        // Should not throw.
        $this->assertTrue( Version_File_Service::delete() );

        $this->assertFileDoesNotExist( self::get_expected_file_path() );
    }

    /**
     * A file that can't be deleted but can be written no longer has versions, so browsers use the REST API.
     */
    public function testDeleteEmptiesAFileThatCannotBeDeleted(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        chmod( self::get_expected_dir_path(), 0555 );

        $this->assertTrue( Version_File_Service::delete() );

        $this->assertFileExists( self::get_expected_file_path() );
        $this->assertFalse( Version_File_Service::may_be_in_use() );

        // Turning the static file on again still works.
        $this->assertTrue( Version_File_Service::write( array( 'site' => 'new' ) ) );
        $this->assertSame( array( 'site' => 'new' ), Version_File_Service::read() );
    }

    /**
     * Says so when browsers keep reading the old file.
     */
    public function testDeleteReportsAFileThatStaysInUse(): void {
        $this->write_file_directly( array( 'site' => 'old' ) );
        chmod( self::get_expected_file_path(), 0444 );
        chmod( self::get_expected_dir_path(), 0555 );

        $this->assertFalse( Version_File_Service::delete() );
        $this->assertSame( array( 'site' => 'old' ), Version_File_Service::read() );
    }

    // -------------------------------------------------------------------------
    // get_public_url()
    // -------------------------------------------------------------------------

    /**
     * Returns the correctly formed public URL for the version file.
     */
    public function testGetPublicUrlReturnsCorrectUrl(): void {
        $expected = 'http://example.com/wp-content/uploads/force-refresh/version.json';

        $this->assertSame( $expected, Version_File_Service::get_public_url() );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Assert that no temporary files were left behind.
     *
     * @return void
     */
    private function assert_only_the_version_file_is_left(): void {
        $this->assertSame( array( '.', '..', 'version.json' ), scandir( self::get_expected_dir_path() ) );
    }

    /**
     * Return the expected absolute path for the version directory.
     *
     * @return string
     */
    private static function get_expected_dir_path(): string {
        return self::$temp_dir . '/force-refresh';
    }

    /**
     * Return the expected absolute path for the version file.
     *
     * @return string
     */
    private static function get_expected_file_path(): string {
        return self::get_expected_dir_path() . '/version.json';
    }

    /**
     * Write data directly to the version file, bypassing the service, so
     * individual tests can start with a known file state.
     *
     * @param array $data The data to write.
     *
     * @return void
     */
    private function write_file_directly( array $data ): void {
        $dir = self::get_expected_dir_path();

        if ( ! is_dir( $dir ) ) {
            mkdir( $dir, 0755, true );
        }

        file_put_contents( self::get_expected_file_path(), json_encode( $data ) );
    }

    /**
     * Recursively remove a directory and all its contents.
     *
     * @param string $path The directory to remove.
     *
     * @return void
     */
    private static function remove_directory( string $path ): void {
        if ( ! is_dir( $path ) ) {
            return;
        }

        $entries = array_diff( scandir( $path ), array( '.', '..' ) );

        foreach ( $entries as $entry ) {
            $full_path = $path . '/' . $entry;
            is_dir( $full_path ) ? self::remove_directory( $full_path ) : unlink( $full_path );
        }

        rmdir( $path );
    }
}
