<?php
/**
 * Tests for the Cli_Command class.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Cli;

use JordanLeven\Plugins\ForceRefresh\Mocks\Mock_Function;
use JordanLeven\Plugins\ForceRefresh\Test\Outdated_Version_File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'WP_FORCE_REFRESH_EXCLUDE_FROM_POST_TYPES' ) ) {
    define( 'WP_FORCE_REFRESH_EXCLUDE_FROM_POST_TYPES', array( 'attachment' ) );
}

require_once __DIR__ . '/../../helpers/trait-outdated-version-file.php';
require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler.php';
require_once __DIR__ . '/../../../includes/api/interfaces/interface-api-handler-admin.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin.php';
require_once __DIR__ . '/../../../includes/api/classes/class-api-handler-admin-schedule-refresh-site.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-counter-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-scheduled-refresh-failure-service.php';
require_once __DIR__ . '/../../../includes/cli/classes/class-cli-command.php';

/**
 * Tests for the WP-CLI commands, with options kept in memory.
 */
final class CliCommandTest extends TestCase {

    use Outdated_Version_File;

    const NAMESPACE_API      = 'JordanLeven\\Plugins\\ForceRefresh\\Api';
    const NAMESPACE_SERVICES = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    /** @var Mock_Function[] */
    private static array $mocks = array();

    /** @var array<string, mixed> */
    private static array $options = array();

    /** @var array<int, array{0: int, 1: string, 2: array}> */
    private static array $scheduled = array();

    private static bool $is_storage_writable = true;

    private static string $uploads_dir = '';

    public static function setUpBeforeClass(): void {
        $get_option = fn ( string $name, $fallback = false ) => self::$options[ $name ] ?? $fallback;
        $set_option = function ( string $name, $value ) {
            if ( self::$is_storage_writable ) {
                self::$options[ $name ] = $value;
            }
            return self::$is_storage_writable;
        };
        $delete_option = function ( string $name ) {
            if ( self::$is_storage_writable ) {
                unset( self::$options[ $name ] );
            }
            return self::$is_storage_writable;
        };

        $posts = array(
            7  => array( 'page', 'publish' ),
            8  => array( 'page', 'draft' ),
            9  => array( 'attachment', 'publish' ),
            10 => array( 'nav_menu_item', 'publish' ),
        );

        $implementations = array(
            self::NAMESPACE_SERVICES => array(
                'add_option'    => $set_option,
                'delete_option' => $delete_option,
                'get_option'    => $get_option,
                'update_option' => $set_option,
                'wp_json_encode' => fn ( $data ) => json_encode( $data ),
                'wp_mkdir_p'    => fn () => false,
                'wp_upload_dir' => fn () => array( 'basedir' => self::$uploads_dir ),
            ),
            self::NAMESPACE_API      => array(
                'get_option'               => $get_option,
                'wp_generate_uuid4'        => fn () => 'test-uuid',
                'wp_schedule_single_event' => function ( ...$event ) {
                    if ( self::$is_storage_writable ) {
                        self::$scheduled[] = $event;
                    }
                    return self::$is_storage_writable;
                },
            ),
            __NAMESPACE__            => array(
                'get_option'                => $get_option,
                'get_permalink'             => fn ( int $id ) => "https://example.com/page-{$id}/",
                'get_post'                  => fn ( int $id ) => isset( $posts[ $id ] )
                    ? (object) array(
                        'ID'        => $id,
                        'post_type' => $posts[ $id ][0],
                    )
                    : null,
                'get_post_status'           => fn ( $post ) => $posts[ $post->ID ][1],
                'is_post_publicly_viewable' => fn ( $post ) => 'publish' === $posts[ $post->ID ][1],
                'is_post_type_viewable'     => fn ( string $type ) => 'nav_menu_item' !== $type,
                // Like WordPress, this doesn't find the page that lists the latest posts.
                'url_to_postid'             => fn ( string $url ) => 'https://example.com/page-7/' === $url
                    && '7' !== \apply_filters( 'pre_option_page_for_posts', self::$options['page_for_posts'] ?? false ) ? 7 : 0,
                'wp_date'                   => fn ( string $format, int $timestamp ) =>
                    ( new \DateTimeImmutable( "@{$timestamp}" ) )->setTimezone( new \DateTimeZone( 'America/New_York' ) )->format( $format ),
                'wp_timezone'               => fn () => new \DateTimeZone( 'America/New_York' ),
                'wp_timezone_string'        => fn () => 'America/New_York',
            ),
        );

        foreach ( $implementations as $namespace => $functions ) {
            foreach ( $functions as $name => $implementation ) {
                self::$mocks[] = new Mock_Function( $namespace, $name, $implementation );
            }
        }
    }

    public static function tearDownAfterClass(): void {
        foreach ( self::$mocks as $mock ) {
            $mock->disable();
        }
        self::$mocks = array();
    }

    protected function setUp(): void {
        self::$options             = array();
        self::$scheduled           = array();
        self::$is_storage_writable = true;
        self::$uploads_dir         = sys_get_temp_dir() . '/' . uniqid( 'force-refresh-cli-', true );
        \WP_CLI::$successes        = array();
        \WP_CLI\Formatter::$item   = array();
    }

    protected function tearDown(): void {
        $this->remove_outdated_version_file();

        if ( is_dir( self::$uploads_dir ) ) {
            array_map( 'unlink', glob( self::$uploads_dir . '/force-refresh/*' ) );
            rmdir( self::$uploads_dir . '/force-refresh' );
            rmdir( self::$uploads_dir );
        }
    }

    /**
     * The site gets a new version, and the refresh is recorded.
     */
    public function testSiteRefreshesTheSite(): void {
        ( new Cli_Command() )->site();

        $this->assertMatchesRegularExpression( '/^[0-9a-f]{8}$/', self::$options['force_refresh_current_site_version'] );
        $this->assertArrayHasKey( 'force_refresh_last_site_refresh', self::$options );
        $this->assertSame( array( 'You\'ve successfully requested all browsers to refresh.' ), \WP_CLI::$successes );
    }

    /**
     * A page can be given by ID or by URL.
     */
    #[DataProvider( 'providePublishedPages' )]
    public function testPageRefreshesAPublishedPage( string $id_or_url ): void {
        ( new Cli_Command() )->page( array( $id_or_url ) );

        $this->assertSame( array( 7 ), array_keys( self::$options['force_refresh_page_versions'] ) );
        $this->assertSame(
            array( 'You\'ve successfully requested all browsers to refresh https://example.com/page-7/' ),
            \WP_CLI::$successes
        );
    }

    public static function providePublishedPages(): array {
        return array(
            'ID'  => array( '7' ),
            'URL' => array( 'https://example.com/page-7/' ),
        );
    }

    /**
     * The public refreshed action says that the refresh came from the command line.
     */
    public function testRefreshesNameTheCommandLineAsSource(): void {
        $actions = array();
        \add_filter(
            'force_refresh/refreshed',
            function ( ...$args ) use ( &$actions ) {
                $actions[] = $args;
            }
        );

        ( new Cli_Command() )->site();
        ( new Cli_Command() )->page( array( '7' ) );

        \remove_all_filters( 'force_refresh/refreshed' );
        $this->assertSame( array( array( 'site', 0, 'cli' ), array( 'page', 7, 'cli' ) ), $actions );
    }

    /**
     * Code that runs after a refresh can request another one, which isn't a failure.
     */
    public function testANewerRefreshDuringTheActionSucceeds(): void {
        \add_filter(
            'force_refresh/refreshed',
            function () {
                self::$options['force_refresh_current_site_version'] = 'newer123';
            }
        );

        ( new Cli_Command() )->site();

        \remove_all_filters( 'force_refresh/refreshed' );
        $this->assertCount( 1, \WP_CLI::$successes );
    }

    /**
     * A newer refresh also succeeds with a static file, as long as the file has the latest version.
     */
    #[DataProvider( 'provideRefreshCommands' )]
    public function testANewerRefreshInTheStaticFileSucceeds( string $command, array $args ): void {
        self::$options['force_refresh_use_static_file_polling'] = true;
        mkdir( self::$uploads_dir . '/force-refresh', 0755, true );
        \add_filter(
            'force_refresh/refreshed',
            function () {
                self::$options['force_refresh_current_site_version'] = 'newer123';
                self::$options['force_refresh_page_versions']        = array( '7' => 'newer123' );
                file_put_contents(
                    self::$uploads_dir . '/force-refresh/version.json',
                    '{"site":"newer123","pages":{"7":"newer123"}}'
                );
            }
        );

        try {
            ( new Cli_Command() )->$command( $args );
        } finally {
            \remove_all_filters( 'force_refresh/refreshed' );
        }
        $this->assertCount( 1, \WP_CLI::$successes );
    }

    /**
     * Pages that browsers can't have open are errors, and nothing is saved.
     */
    #[DataProvider( 'provideRejectedPages' )]
    public function testPageRejectsOtherPages( string $id_or_url, string $message ): void {
        $this->assert_command_fails( fn () => ( new Cli_Command() )->page( array( $id_or_url ) ), $message );
        $this->assertSame( array(), self::$options );
    }

    public static function provideRejectedPages(): array {
        return array(
            'unknown ID'  => array( '999', 'No page was found for "999".' ),
            'unknown URL' => array( 'https://example.com/nope/', 'No page was found for "https://example.com/nope/".' ),
            'empty'       => array( '', 'No page was found for "".' ),
            'draft'       => array( '8', '"8" isn\'t published. Its status is "draft".' ),
            'attachment'  => array( '9', '"9" can\'t be refreshed because its post type is "attachment".' ),
            'menu item'   => array( '10', '"10" can\'t be refreshed because its post type is "nav_menu_item".' ),
        );
    }

    /**
     * The page that lists the latest posts can be refreshed like any other.
     */
    #[DataProvider( 'providePublishedPages' )]
    public function testPageRefreshesThePostsPage( string $id_or_url ): void {
        self::$options = array(
            'show_on_front'  => 'page',
            'page_for_posts' => '7',
        );

        ( new Cli_Command() )->page( array( $id_or_url ) );

        $this->assertSame( array( 7 ), array_keys( self::$options['force_refresh_page_versions'] ) );
        $this->assertSame( '7', \apply_filters( 'pre_option_page_for_posts', '7' ), 'The setting is only ignored while finding the page.' );
    }

    /**
     * A refresh that WordPress didn't save is an error.
     */
    #[DataProvider( 'provideRefreshCommands' )]
    public function testARefreshThatWasNotSavedFails( string $command, array $args ): void {
        self::$is_storage_writable = false;

        $this->assert_command_fails(
            fn () => ( new Cli_Command() )->$command( $args ),
            'The refresh could not be saved, so browsers won\'t refresh. Please try again.'
        );
    }

    /**
     * A refresh that didn't reach the static file is an error, because browsers keep reading that file.
     */
    #[DataProvider( 'provideRefreshCommands' )]
    public function testARefreshMissingFromTheStaticFileFails( string $command, array $args ): void {
        self::$options['force_refresh_use_static_file_polling'] = true;

        self::$uploads_dir = $this->create_outdated_version_file()['basedir'];

        $this->assert_command_fails(
            fn () => ( new Cli_Command() )->$command( $args ),
            'The static file could not be updated, so browsers won\'t refresh. Run this command as a user that can write to the uploads directory.'
        );
    }

    /**
     * A refresh that reached the static file succeeds.
     */
    #[DataProvider( 'provideRefreshCommands' )]
    public function testARefreshInTheStaticFileSucceeds( string $command, array $args ): void {
        self::$options['force_refresh_use_static_file_polling'] = true;
        mkdir( self::$uploads_dir . '/force-refresh', 0777, true );

        ( new Cli_Command() )->$command( $args );

        $this->assertCount( 1, \WP_CLI::$successes );
    }

    public static function provideRefreshCommands(): array {
        return array(
            'site' => array( 'site', array() ),
            'page' => array( 'page', array( '7' ) ),
        );
    }

    /**
     * Times are read in the site's time zone, unless they include their own.
     */
    #[DataProvider( 'provideTimes' )]
    public function testScheduleReadsTimesInTheSiteTimeZone( string $time ): void {
        $next_year = (int) gmdate( 'Y' ) + 1;

        ( new Cli_Command() )->schedule( array( $next_year . $time ) );

        $this->assertSame(
            array( array( gmmktime( 20, 0, 0, 1, 31, $next_year ), 'force_refresh_scheduled_site_refresh', array( 'test-uuid' ) ) ),
            self::$scheduled
        );
        $this->assertSame(
            array( "You've successfully scheduled a site refresh for {$next_year}-01-31 15:00:00 EST (America/New_York)." ),
            \WP_CLI::$successes
        );
    }

    /**
     * The test adds next year to these times, so that they're always in the future.
     */
    public static function provideTimes(): array {
        return array(
            'site time zone' => array( '-01-31 15:00' ),
            'UTC'            => array( '-01-31T20:00:00Z' ),
        );
    }

    /**
     * Times that can't be used are errors, and nothing is scheduled.
     */
    #[DataProvider( 'provideRejectedTimes' )]
    public function testScheduleRejectsOtherTimes( string $time, string $message ): void {
        $this->assert_command_fails( fn () => ( new Cli_Command() )->schedule( array( $time ) ), $message );
        $this->assertSame( array(), self::$scheduled );
    }

    public static function provideRejectedTimes(): array {
        $invalid = '"%s" isn\'t a valid time. Try a time like "2027-01-31 15:00".';

        return array(
            'past'             => array(
                '2007-06-29 18:00',
                'Scheduled time must be in the future. "2007-06-29 18:00" was read as 2007-06-29 18:00:00 EDT (America/New_York).',
            ),
            'not a time'       => array( 'soonish', sprintf( $invalid, 'soonish' ) ),
            'empty'            => array( '', sprintf( $invalid, '' ) ),
            'nonexistent date' => array( '2099-02-30 15:00', sprintf( $invalid, '2099-02-30 15:00' ) ),
        );
    }

    /**
     * A schedule that WordPress didn't save is an error.
     */
    public function testScheduleFailsWhenNotSaved(): void {
        self::$is_storage_writable = false;

        $date = ( (int) gmdate( 'Y' ) + 1 ) . '-01-31';

        $this->assert_command_fails(
            fn () => ( new Cli_Command() )->schedule( array( "{$date} 15:00" ) ),
            "Failed to schedule refresh. \"{$date} 15:00\" was read as {$date} 15:00:00 EST (America/New_York)."
        );
    }

    /**
     * The table has readable times, with the next scheduled refresh first.
     */
    public function testStatusTable(): void {
        $this->set_status_options();

        ( new Cli_Command() )->status( array(), array( 'format' => 'table' ) );

        $this->assertSame(
            array(
                'site_version'        => 'abcdef12',
                'last_site_refresh'   => '2027-01-15 09:30:00 EST',
                'scheduled_refreshes' => '2027-01-31 15:00:00 EST, 2027-07-01 15:00:00 EDT',
                'failed_scheduled_refresh' => '2027-01-15 09:35:00 EST',
                'last_cron_run'       => '2027-01-15 09:41:12 EST',
                'refresh_interval'    => 120,
            ),
            \WP_CLI\Formatter::$item
        );
    }

    /**
     * JSON has times and lists that scripts can read.
     */
    public function testStatusJson(): void {
        $this->set_status_options();

        ( new Cli_Command() )->status( array(), array( 'format' => 'json' ) );

        $this->assertSame(
            array(
                'site_version'        => 'abcdef12',
                'last_site_refresh'   => '2027-01-15T09:30:00-05:00',
                'scheduled_refreshes' => array( '2027-01-31T15:00:00-05:00', '2027-07-01T15:00:00-04:00' ),
                'failed_scheduled_refresh' => '2027-01-15T09:35:00-05:00',
                'last_cron_run'       => '2027-01-15T09:41:12-05:00',
                'refresh_interval'    => 120,
            ),
            \WP_CLI\Formatter::$item
        );
    }

    /**
     * A site that has never been refreshed has a status too.
     */
    public function testStatusOfANewSite(): void {
        ( new Cli_Command() )->status( array(), array( 'format' => 'table' ) );

        $this->assertSame(
            array(
                'site_version'        => '0',
                'last_site_refresh'   => 'Never',
                'scheduled_refreshes' => 'None',
                'failed_scheduled_refresh' => 'None',
                'last_cron_run'       => 'Never',
                'refresh_interval'    => 120,
            ),
            \WP_CLI\Formatter::$item
        );
    }

    private function set_status_options(): void {
        self::$options = array(
            'force_refresh_current_site_version' => 'abcdef12',
            'force_refresh_last_site_refresh'    => gmmktime( 14, 30, 0, 1, 15, 2027 ),
            'force_refresh_failed_scheduled_refresh' => array(
                'timestamp' => gmmktime( 14, 35, 0, 1, 15, 2027 ),
                'code'      => 'refresh_not_saved',
            ),
            'force_refresh_last_cron_run'        => gmmktime( 14, 41, 12, 1, 15, 2027 ),
            'cron'                               => array(
                gmmktime( 20, 0, 0, 1, 31, 2027 ) => array(
                    'force_refresh_scheduled_site_refresh' => array( 'a' => array( 'args' => array( 'first' ) ) ),
                ),
                gmmktime( 19, 0, 0, 7, 1, 2027 )  => array(
                    'force_refresh_scheduled_site_refresh' => array( 'b' => array( 'args' => array( 'second' ) ) ),
                ),
                'version'                         => 2,
            ),
        );
    }

    private function assert_command_fails( callable $command, string $message ): void {
        try {
            $command();
        } catch ( \RuntimeException $error ) {
            $this->assertSame( $message, $error->getMessage() );
            $this->assertSame( array(), \WP_CLI::$successes );
            return;
        }

        $this->fail( 'The command did not fail.' );
    }
}
