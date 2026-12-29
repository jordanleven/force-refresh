<?php
/**
 * Tests for Capability_Service.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Mocks;

require_once __DIR__ . '/class-mocked-service-test-case.php';
require_once __DIR__ . '/../../../includes/services/classes/class-capability-service.php';

/**
 * Tests for Capability_Service.
 */
final class CapabilityServiceTest extends Mocked_Service_Test_Case {

    /**
     * The saved options.
     *
     * @var array
     */
    private array $options = array();

    /**
     * How many options were saved.
     *
     * @var int
     */
    private int $saves = 0;

    /**
     * The administrator role, or null when the site has none.
     *
     * @var object|null
     */
    private ?object $role;

    /**
     * Whether WordPress saves roles in the database.
     *
     * @var bool
     */
    private bool $use_db = true;

    /**
     * Whether saving a role works.
     *
     * @var bool
     */
    private bool $can_save_roles = true;

    /**
     * The mocked functions.
     *
     * @var array
     */
    private array $mocks;

    /**
     * Test setup: a new site with an administrator role.
     *
     * @return void
     */
    public function setUp(): void {
        $this->role = new class() {
            /**
             * The capabilities of the role.
             *
             * @var array
             */
            public array $capabilities = array( 'manage_options' => true );

            /**
             * How many capabilities were added.
             *
             * @var int
             */
            public int $added = 0;

            /**
             * Add a capability, as WP_Role does.
             *
             * @param string $cap The capability.
             */
            public function add_cap( string $cap ): void {
                $this->capabilities[ $cap ] = true;
                ++$this->added;
            }
        };

        // The stubs use manage_options as Force Refresh's capability.
        unset( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );

        $functions = array(
            'get_role'      => fn ( $name ) => 'administrator' === $name ? $this->role : null,
            'wp_roles'      => fn () => (object) array(
                'use_db'   => $this->use_db,
                'role_key' => 'wp_user_roles',
            ),
            'get_option'    => function ( $name, $fallback = false ) {
                if ( 'wp_user_roles' === $name ) {
                    return array( 'administrator' => array( 'capabilities' => $this->can_save_roles ? $this->role->capabilities : array() ) );
                }
                return $this->options[ $name ] ?? $fallback;
            },
            'update_option' => function ( $name, $value ) {
                $this->options[ $name ] = $value;
                ++$this->saves;
                return true;
            },
        );
        foreach ( $functions as $name => $implementation ) {
            $mock = new \phpmock\Mock( __NAMESPACE__, $name, $implementation );
            $mock->enable();
            $this->mocks[] = $mock;
        }
    }

    /**
     * Test teardown.
     *
     * @return void
     */
    public function tearDown(): void {
        self::disable_mocks( $this->mocks );
    }

    /**
     * Administrators of a new site get the capability on the first request.
     */
    public function testGrantsTheCapabilityOnANewSite(): void {
        Capability_Service::grant_once();

        $this->assertTrue( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );
    }

    /**
     * Later requests don't write to the database.
     */
    public function testWritesOnlyOnce(): void {
        Capability_Service::grant_once();
        Capability_Service::grant_once();

        $this->assertSame( 1, $this->role->added );
        $this->assertSame( 1, $this->saves );
    }

    /**
     * A capability that was removed after it was granted stays removed.
     */
    public function testDoesNotGrantARemovedCapabilityAgain(): void {
        Capability_Service::grant_once();
        unset( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );

        Capability_Service::grant_once();

        $this->assertArrayNotHasKey( WP_FORCE_REFRESH_CAPABILITY, $this->role->capabilities );
    }

    /**
     * After an update, a role that already has the capability isn't saved again.
     */
    public function testKeepsAnExistingCapability(): void {
        $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] = true;

        Capability_Service::grant_once();

        $this->assertSame( 0, $this->role->added );
    }

    /**
     * A role that is explicitly denied the capability stays denied.
     */
    public function testKeepsADeniedCapability(): void {
        $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] = false;

        Capability_Service::grant_once();

        $this->assertFalse( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );
    }

    /**
     * Activating the plugin again gives a removed capability back.
     */
    public function testGrantsARemovedCapabilityOnActivation(): void {
        Capability_Service::grant_once();
        unset( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );

        Capability_Service::grant();

        $this->assertTrue( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );
    }

    /**
     * When the role could not be saved, the next request tries again.
     */
    public function testTriesAgainWhenTheRoleWasNotSaved(): void {
        $this->can_save_roles = false;
        Capability_Service::grant_once();
        $this->assertSame( 0, $this->saves );

        $this->can_save_roles = true;
        unset( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );
        Capability_Service::grant_once();

        $this->assertSame( 2, $this->role->added );
        $this->assertSame( 1, $this->saves );
    }

    /**
     * A site without an administrator role isn't marked as done, so a role that is added later works.
     */
    public function testWaitsForAnAdministratorRole(): void {
        $role       = $this->role;
        $this->role = null;
        Capability_Service::grant_once();
        $this->assertSame( 0, $this->saves );

        $this->role = $role;
        Capability_Service::grant_once();
        $this->assertSame( 1, $role->added );
    }

    /**
     * Roles that are defined in code are never saved, so they need the capability on each request.
     */
    public function testGrantsTheCapabilityOnEachRequestWhenRolesAreNotSaved(): void {
        $this->use_db = false;
        Capability_Service::grant_once();

        unset( $this->role->capabilities[ WP_FORCE_REFRESH_CAPABILITY ] );
        Capability_Service::grant_once();

        $this->assertSame( 2, $this->role->added );
        $this->assertSame( 0, $this->saves );
    }
}
