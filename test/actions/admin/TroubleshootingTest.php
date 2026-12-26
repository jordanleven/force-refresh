<?php
/**
 * Tests for inc-troubleshooting.php.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh;

use JordanLeven\Plugins\ForceRefresh\Mocks\Mock_Function;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'WP_FORCE_REFRESH_REPOSITORY_SLUG' ) ) {
    define( 'WP_FORCE_REFRESH_REPOSITORY_SLUG', 'force-refresh' );
}

require_once __DIR__ . '/../../../includes/actions/admin/inc-troubleshooting.php';

/**
 * Tests for looking up the latest plugin version, with transients that expire on a clock the tests move.
 */
final class TroubleshootingTest extends TestCase {

    /** @var Mock_Function[] */
    private static array $mocks = array();

    /** @var array<string, array{value: mixed, expires: int}> */
    private static array $transients = array();

    private static int $now = 0;

    private static int $request_count = 0;

    /** @var mixed */
    private static $api_answer;

    public static function setUpBeforeClass(): void {
        $implementations = array(
            'get_transient' => function ( string $key ) {
                $saved = self::$transients[ $key ] ?? null;
                return $saved && self::$now < $saved['expires'] ? $saved['value'] : false;
            },
            'set_transient' => function ( string $key, $value, int $ttl ) {
                self::$transients[ $key ] = array(
                    'value'   => $value,
                    'expires' => self::$now + $ttl,
                );
                return true;
            },
            'plugins_api'   => function () {
                ++self::$request_count;
                return self::$api_answer;
            },
            'is_wp_error'   => fn ( $value ) => $value instanceof \WP_Error,
        );

        foreach ( $implementations as $name => $implementation ) {
            self::$mocks[] = new Mock_Function( __NAMESPACE__, $name, $implementation );
        }
    }

    public static function tearDownAfterClass(): void {
        foreach ( self::$mocks as $mock ) {
            $mock->disable();
        }
        self::$mocks = array();
    }

    protected function setUp(): void {
        self::$transients    = array();
        self::$now           = 0;
        self::$request_count = 0;
        self::$api_answer    = (object) array( 'version' => '4.0.0' );
    }

    /**
     * A good answer is remembered for 12 hours, then looked up again.
     */
    public function testRemembersAGoodAnswerForTwelveHours(): void {
        $this->assertSame( '4.0.0', get_latest_plugin_version() );

        self::$api_answer = (object) array( 'version' => '4.0.1' );
        self::$now        = 12 * HOUR_IN_SECONDS - 1;
        $this->assertSame( '4.0.0', get_latest_plugin_version() );
        $this->assertSame( 1, self::$request_count );

        self::$now = 12 * HOUR_IN_SECONDS;
        $this->assertSame( '4.0.1', get_latest_plugin_version() );
        $this->assertSame( 2, self::$request_count );
    }

    /**
     * A failure is remembered for 15 minutes, then looked up again.
     *
     * @param mixed $failure The answer from WordPress.org.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider( 'provideFailures' )]
    public function testRemembersAFailureForFifteenMinutes( $failure ): void {
        self::$api_answer = $failure;
        $this->assertNull( get_latest_plugin_version() );

        self::$api_answer = (object) array( 'version' => '4.0.0' );
        self::$now        = 15 * MINUTE_IN_SECONDS - 1;
        $this->assertNull( get_latest_plugin_version() );
        $this->assertSame( 1, self::$request_count );

        self::$now = 15 * MINUTE_IN_SECONDS;
        $this->assertSame( '4.0.0', get_latest_plugin_version() );
        $this->assertSame( 2, self::$request_count );
    }

    /**
     * Answers without a usable version.
     */
    public static function provideFailures(): array {
        return array(
            'error'      => array( new \WP_Error() ),
            'no version' => array( (object) array() ),
        );
    }
}
