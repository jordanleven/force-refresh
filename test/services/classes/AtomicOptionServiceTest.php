<?php
/**
 * Tests for the Atomic_Option_Service class.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Mocks;

require_once __DIR__ . '/class-mocked-service-test-case.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';

/**
 * Tests for Atomic_Option_Service, with the stored options kept in memory.
 */
final class AtomicOptionServiceTest extends Mocked_Service_Test_Case {

    /** @var Mocks\Mock_Function[] */
    private array $mocks;

    /** @var array<string, mixed> */
    private array $options = array();

    private bool $is_storage_writable = true;

    protected function setUp(): void {
        $this->mocks = array(
            new Mocks\Mock_Function( __NAMESPACE__, 'get_option', fn ( string $name ) => $this->options[ $name ] ?? false ),
            new Mocks\Mock_Function(
                __NAMESPACE__,
                'update_option',
                function ( string $name, $value ) {
                    if ( $this->is_storage_writable ) {
                        $this->options[ $name ] = $value;
                    }
                    return $this->is_storage_writable;
                }
            ),
        );
    }

    protected function tearDown(): void {
        $GLOBALS['wpdb']->before_option_change = null;
        self::disable_mocks( $this->mocks );
    }

    /**
     * Add an item to the list in the option, as a page refresh does.
     */
    private static function add_mine(): bool {
        return Atomic_Option_Service::update( 'list', fn ( $items ) => array_merge( $items ?? array(), array( 'mine' ) ) );
    }

    /**
     * A change by another request between reading and saving is kept, for an option that exists and a new one.
     */
    public function testUpdateKeepsAChangeSavedMeanwhile(): void {
        foreach ( array( array( 'list' => array( 'old' ) ), array() ) as $options ) {
            $this->options = $options;
            $expected      = array_merge( $options['list'] ?? array(), array( 'theirs', 'mine' ) );

            $GLOBALS['wpdb']->before_option_change = function () {
                $GLOBALS['wpdb']->before_option_change = null;
                $this->options['list'][]               = 'theirs';
            };

            $this->assertTrue( self::add_mine() );
            $this->assertSame( $expected, $this->options['list'] );
        }
    }

    /**
     * An option that another request changes every time isn't overwritten.
     */
    public function testUpdateFailsWhenOthersAreAlwaysFirst(): void {
        $attempts = 0;

        $GLOBALS['wpdb']->before_option_change = function () use ( &$attempts ) {
            $this->options['list'] = array( ++$attempts );
        };

        $this->assertFalse( self::add_mine() );
        $this->assertSame( Atomic_Option_Service::MAX_ATTEMPTS, $attempts );
        $this->assertSame( array( $attempts ), $this->options['list'] );
    }

    /**
     * A database error is only tried again a few times.
     */
    public function testUpdateFailsOnADatabaseError(): void {
        $this->is_storage_writable = false;
        $attempts                  = 0;

        $GLOBALS['wpdb']->before_option_change = function () use ( &$attempts ) {
            ++$attempts;
        };

        $this->assertFalse( self::add_mine() );
        $this->assertSame( Atomic_Option_Service::MAX_ERRORS, $attempts );
    }

    /**
     * A value that is already stored counts as saved, although the database would report no change.
     */
    public function testUpdateSucceedsWhenNothingChanges(): void {
        $this->options['list'] = array( 'same' );

        $this->assertTrue( Atomic_Option_Service::update( 'list', fn ( $items ) => $items ) );
    }

    /**
     * WordPress reads the new value afterwards, also with a persistent object cache.
     */
    public function testUpdateClearsTheCache(): void {
        $GLOBALS['wp_cache_delete_calls'] = array();

        self::add_mine();

        $this->assertSame(
            array( array( 'list', 'options' ), array( 'alloptions', 'options' ), array( 'notoptions', 'options' ) ),
            $GLOBALS['wp_cache_delete_calls']
        );
    }

    /**
     * An old copy that another request put in a persistent object cache is removed.
     */
    public function testUpdateRemovesAnOldCopyFromTheObjectCache(): void {
        $GLOBALS['wp_stub_object_cache'] = array(
            array( 'list' => serialize( array( 'old' ) ) ),
            array( 'list' => serialize( array( 'mine' ) ) ),
            array(),
        );
        $GLOBALS['wp_cache_delete_calls'] = array();

        try {
            self::add_mine();
            $this->assertCount( 1, $GLOBALS['wp_stub_object_cache'] );
        } finally {
            unset( $GLOBALS['wp_stub_object_cache'] );
        }

        $this->assertCount( 2, array_keys( $GLOBALS['wp_cache_delete_calls'], array( 'alloptions', 'options' ), true ) );
    }
}
