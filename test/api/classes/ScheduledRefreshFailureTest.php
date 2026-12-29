<?php
/**
 * Tests for scheduled refreshes that fail.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use JordanLeven\Plugins\ForceRefresh\Mocks\Mock_Function;
use JordanLeven\Plugins\ForceRefresh\Services\Scheduled_Refresh_Failure_Service;
use JordanLeven\Plugins\ForceRefresh\Test\Outdated_Version_File;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../helpers/trait-outdated-version-file.php';
require_once __DIR__ . '/../../../includes/autoload.php';

/**
 * Runs scheduled refreshes like WordPress cron does, with options and events kept in memory.
 */
final class ScheduledRefreshFailureTest extends TestCase {

    use Outdated_Version_File;

    const NAMESPACE_SERVICES = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    const HOOK = 'force_refresh_scheduled_site_refresh';

    const OPTION_VERSION = 'force_refresh_current_site_version';

    const OPTION_LAST_REFRESH = 'force_refresh_last_site_refresh';

    const OPTION_FAILURE = 'force_refresh_failed_scheduled_refresh';

    /** @var Mock_Function[] */
    private static array $mocks = array();

    /** @var array<string, mixed> */
    private static array $options = array();

    /** @var string[] The options that can't be saved. */
    private static array $unsaved_options = array();

    /** @var string[] What was written to PHP's error log. */
    private static array $logged = array();

    private static int $now = 0;

    private static array $upload_dir = array();

    public static function setUpBeforeClass(): void {
        $get_option    = fn ( string $name, $fallback = false ) => self::$options[ $name ] ?? $fallback;
        $update_option = function ( string $name, $value ) {
            if ( in_array( $name, self::$unsaved_options, true ) || ( self::$options[ $name ] ?? null ) === $value ) {
                return false;
            }
            self::$options[ $name ] = $value;
            return true;
        };
        $delete_option = function ( string $name ) {
            if ( in_array( $name, self::$unsaved_options, true ) || ! isset( self::$options[ $name ] ) ) {
                return false;
            }
            unset( self::$options[ $name ] );
            return true;
        };
        $schedule      = function ( int $timestamp, string $hook, array $args ) use ( $update_option ) {
            $cron = self::$options['cron'] ?? array();
            $cron[ $timestamp ][ $hook ][ md5( serialize( $args ) ) ] = array( 'args' => $args );
            return $update_option( 'cron', $cron );
        };
        $clear         = function ( string $hook, array $args ) use ( $update_option ) {
            $cron = self::$options['cron'] ?? array();
            foreach ( array_keys( $cron ) as $timestamp ) {
                unset( $cron[ $timestamp ][ $hook ][ md5( serialize( $args ) ) ] );
            }
            return $update_option( 'cron', $cron ) ? 1 : 0;
        };

        $implementations = array(
            self::NAMESPACE_SERVICES => array(
                'delete_option'  => $delete_option,
                'error_log'      => function ( string $message ) {
                    self::$logged[] = $message;
                    return true;
                },
                'get_option'     => $get_option,
                'time'           => fn () => self::$now,
                'update_option'  => $update_option,
                'wp_json_encode' => fn ( $data ) => json_encode( $data ),
                'wp_mkdir_p'     => fn () => false,
                'wp_upload_dir'  => fn () => self::$upload_dir,
            ),
            __NAMESPACE__            => array(
                'get_option'               => $get_option,
                'time'                     => fn () => self::$now,
                'wp_clear_scheduled_hook'  => $clear,
                'wp_schedule_single_event' => $schedule,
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
        self::$now             = 1000000;
        self::$options         = array( self::OPTION_VERSION => 'before' );
        self::$unsaved_options = array();
        self::$logged          = array();
        self::$upload_dir      = array( 'basedir' => sys_get_temp_dir() . '/force-refresh-missing' );
        $this->schedule( 'some-uuid' );
    }

    private function schedule( string $uuid ): void {
        self::$options['cron'][ self::$now ][ self::HOOK ][ md5( serialize( array( $uuid ) ) ) ] = array( 'args' => array( $uuid ) );
    }

    /**
     * Run the events that are due, each taken off the list first like in wp-cron.php.
     *
     * @return int How many there were.
     */
    private function run_cron(): int {
        $due = array_filter( self::$options['cron'], fn ( $timestamp ) => $timestamp <= self::$now, ARRAY_FILTER_USE_KEY );
        $ran = 0;

        foreach ( $due as $timestamp => $hooks ) {
            foreach ( $hooks[ self::HOOK ] as $key => $event ) {
                if ( ! in_array( 'cron', self::$unsaved_options, true ) ) {
                    unset( self::$options['cron'][ $timestamp ][ self::HOOK ][ $key ] );
                }
                ( new Api_Handler_Admin_Schedule_Refresh_Site() )->executeSiteRefresh( ...$event['args'] );
                ++$ran;
            }
        }

        return $ran;
    }

    private function get_scheduled_times(): array {
        return array_column( Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes(), 'timestamp' );
    }

    /**
     * A refresh that WordPress couldn't save stays scheduled under the same ID, and visitors get it later.
     */
    public function testARefreshThatWasNotSavedIsTriedAgain(): void {
        self::$unsaved_options = array( self::OPTION_VERSION );
        $this->run_cron();

        $this->assertSame(
            array( array( 'timestamp' => self::$now + 300, 'id' => 'some-uuid' ) ),
            Api_Handler_Admin_Schedule_Refresh_Site::get_scheduled_refreshes()
        );
        $this->assertNull( Scheduled_Refresh_Failure_Service::get_failure() );

        self::$unsaved_options = array();
        self::$now            += 300;
        $this->run_cron();

        $this->assertMatchesRegularExpression( '/^[0-9a-f]{8}$/', self::$options[ self::OPTION_VERSION ] );
        $this->assertSame( self::$now, self::$options[ self::OPTION_LAST_REFRESH ] );
        $this->assertSame( array(), $this->get_scheduled_times() );
    }

    /**
     * It's tried four times, and then an administrator can see that it failed, and when it was due.
     */
    public function testARefreshThatKeepsFailingStopsAndIsReported(): void {
        $first_tried           = self::$now;
        self::$unsaved_options = array( self::OPTION_VERSION );
        $tries                 = 0;

        for ( $minute = 0; $minute < 120; $minute++ ) {
            $tries     += $this->run_cron();
            self::$now += 60;
        }

        $this->assertSame( 4, $tries );
        $this->assertSame( array(), $this->get_scheduled_times() );
        $this->assertSame(
            array( 'timestamp' => $first_tried, 'code' => 'refresh_not_saved' ),
            Scheduled_Refresh_Failure_Service::get_failure()
        );

        $data = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->get_scheduled_refreshes_site()->get_data()['data'];
        $this->assertSame( $first_tried, $data['failed_scheduled_refresh']['timestamp'] );
    }

    /**
     * When the site was refreshed between two tries, visitors don't have to reload again.
     */
    public function testARefreshInTheMeantimeReplacesTheNextTry(): void {
        self::$unsaved_options = array( self::OPTION_VERSION );
        $this->run_cron();

        self::$unsaved_options                      = array();
        self::$options[ self::OPTION_VERSION ]      = 'button';
        self::$options[ self::OPTION_LAST_REFRESH ] = self::$now + 60;
        self::$now                                 += 300;
        $this->run_cron();

        $this->assertSame( 'button', self::$options[ self::OPTION_VERSION ] );
        $this->assertSame( array(), $this->get_scheduled_times() );
    }

    /**
     * Each try uses the same version, so a try that did reach visitors doesn't make them reload again.
     */
    public function testEveryTryHasTheSameVersion(): void {
        self::$options['force_refresh_use_static_file_polling'] = true;
        self::$upload_dir                                       = $this->create_outdated_version_file();
        $this->run_cron();
        $version = self::$options[ self::OPTION_VERSION ];

        $this->assertNotSame( 'before', $version );
        self::$now += 300;
        $this->run_cron();
        $this->assertSame( $version, self::$options[ self::OPTION_VERSION ] );

        $this->schedule( 'other-uuid' );
        $this->run_cron();
        $this->assertNotSame( $version, self::$options[ self::OPTION_VERSION ] );
    }

    /**
     * A static file that can't be updated is reported too, until it's current or gone.
     */
    public function testAStaticFileThatWasNotUpdatedIsReportedUntilItIsFixed(): void {
        self::$options['force_refresh_use_static_file_polling'] = true;
        self::$upload_dir                                       = $this->create_outdated_version_file();
        for ( $try = 0; $try < 4; $try++ ) {
            $this->run_cron();
            self::$now += 300;
        }

        $this->assertSame( 'static_file_not_updated', Scheduled_Refresh_Failure_Service::get_failure()['code'] );

        $directory = self::$upload_dir['basedir'] . '/force-refresh';
        chmod( $directory . '/version.json', 0644 );
        file_put_contents( $directory . '/version.json', json_encode( array( 'site' => self::$options[ self::OPTION_VERSION ] ) ) );
        $this->assertNull( Scheduled_Refresh_Failure_Service::get_failure() );

        // It doesn't come back when the file is outdated because of something else.
        file_put_contents( $directory . '/version.json', '{"site":"outdated"}' );
        $this->assertNull( Scheduled_Refresh_Failure_Service::get_failure() );
    }

    /**
     * When the next try can't be scheduled, the failure is reported right away.
     */
    public function testARefreshThatCannotBeScheduledAgainIsReported(): void {
        self::$options['cron'] = array();
        self::$unsaved_options = array( self::OPTION_VERSION, 'cron' );
        ( new Api_Handler_Admin_Schedule_Refresh_Site() )->executeSiteRefresh( 'some-uuid' );

        $this->assertSame( self::$now, Scheduled_Refresh_Failure_Service::get_failure()['timestamp'] );
        $this->assertSame( array(), self::$logged );
    }

    /**
     * When the database saves nothing at all, WordPress keeps the event and runs it again itself.
     * Only PHP's error log can have the failure then.
     */
    public function testADatabaseThatSavesNothingKeepsTheEvent(): void {
        self::$unsaved_options = array( self::OPTION_VERSION, 'cron', self::OPTION_FAILURE );
        $this->run_cron();

        $this->assertSame( array( self::$now ), $this->get_scheduled_times() );
        $this->assertCount( 1, self::$logged );
        $this->assertStringContainsString( 'a scheduled refresh failed', self::$logged[0] );

        self::$unsaved_options = array();
        self::$now            += 60;
        $this->run_cron();
        $this->assertSame( self::$now, self::$options[ self::OPTION_LAST_REFRESH ] );
        $this->assertSame( array(), $this->get_scheduled_times() );
    }

    /**
     * The report goes away with the next refresh of the site, or when an administrator dismisses it.
     */
    public function testTheReportGoesAway(): void {
        $failure                               = array( 'timestamp' => self::$now, 'code' => 'refresh_not_saved' );
        self::$options[ self::OPTION_FAILURE ] = $failure;

        self::$options[ self::OPTION_LAST_REFRESH ] = self::$now - 1;
        $this->assertSame( $failure, Scheduled_Refresh_Failure_Service::get_failure() );
        self::$options[ self::OPTION_LAST_REFRESH ] = self::$now + 1;
        $this->assertNull( Scheduled_Refresh_Failure_Service::get_failure() );
        unset( self::$options[ self::OPTION_LAST_REFRESH ] );

        self::$options[ self::OPTION_FAILURE ] = $failure;
        self::$unsaved_options                 = array( self::OPTION_FAILURE );
        $this->assertSame( 500, $this->dismiss( self::$now )->get_status() );

        // A failure from after the page was opened is kept and returned.
        self::$unsaved_options = array();
        $response              = $this->dismiss( self::$now - 60 );
        $this->assertSame( 202, $response->get_status() );
        $this->assertSame( $failure, $response->get_data()['data']['failed_scheduled_refresh'] );

        // Another administrator may have been first, so the second time works too.
        $this->assertNull( $this->dismiss( self::$now )->get_data()['data']['failed_scheduled_refresh'] );
        $this->assertSame( 202, $this->dismiss( self::$now )->get_status() );
    }

    private function dismiss( int $timestamp ): \WP_REST_Response {
        $request = new \WP_REST_Request();
        $request->set_param( 'timestamp', (string) $timestamp );
        return ( new Api_Handler_Admin_Schedule_Refresh_Site() )->dismiss_failed_scheduled_refresh( $request );
    }

    /**
     * A refresh that was saved in the meantime without being recorded keeps its version, since visitors may have it.
     */
    public function testTheNextTryKeepsANewerVersion(): void {
        self::$unsaved_options = array( self::OPTION_VERSION );
        $this->run_cron();

        self::$unsaved_options                 = array();
        self::$options[ self::OPTION_VERSION ] = 'newer';
        self::$now                            += 300;
        $this->run_cron();

        $this->assertSame( 'newer', self::$options[ self::OPTION_VERSION ] );
        $this->assertSame( self::$now, self::$options[ self::OPTION_LAST_REFRESH ] );
    }

    /**
     * Cron tools can run a copy of an event early. Visitors still get the refresh at its own time.
     */
    public function testAnEventThatRunsTwiceRefreshesTwice(): void {
        $handler = new Api_Handler_Admin_Schedule_Refresh_Site();
        $handler->executeSiteRefresh( 'some-uuid' );
        $first = self::$options[ self::OPTION_VERSION ];
        $handler->executeSiteRefresh( 'some-uuid' );

        $this->assertNotSame( $first, self::$options[ self::OPTION_VERSION ] );
    }

    /**
     * A refresh that is waiting for its next try can still be deleted.
     */
    public function testARefreshWaitingForItsNextTryCanBeDeleted(): void {
        self::$unsaved_options = array( self::OPTION_VERSION );
        $this->run_cron();

        $request = new \WP_REST_Request();
        $request->set_param( 'id', 'some-uuid' );
        $response = ( new Api_Handler_Admin_Schedule_Refresh_Site() )->delete_schedule_refresh_site( $request );

        $this->assertSame( 202, $response->get_status() );
        $this->assertSame( array(), $this->get_scheduled_times() );
    }
}
