<?php
/**
 * Our class responsible for giving administrators the capability to request refreshes.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

/**
 * Class for granting the Force Refresh capability.
 */
class Capability_Service {

    /**
     * The option that records that administrators were given the capability.
     *
     * @var string
     */
    const OPTION_CAPABILITY_GRANTED = 'force_refresh_capability_granted';

    /**
     * Give administrators the capability, unless they were given it before.
     *
     * A site that takes it away from them afterwards keeps that choice.
     *
     * @return void
     */
    public static function grant_once(): void {
        if ( self::are_roles_saved() && get_option( self::OPTION_CAPABILITY_GRANTED ) ) {
            return;
        }

        self::grant();
    }

    /**
     * Give administrators the capability, also when it was taken away from them before.
     *
     * A role that is explicitly denied the capability stays denied.
     *
     * @return void
     */
    public static function grant(): void {
        $role = get_role( 'administrator' );
        if ( ! $role ) {
            return;
        }

        if ( ! array_key_exists( WP_FORCE_REFRESH_CAPABILITY, $role->capabilities ) ) {
            $role->add_cap( WP_FORCE_REFRESH_CAPABILITY );
        }

        if ( self::are_roles_saved() && self::is_grant_saved() ) {
            update_option( self::OPTION_CAPABILITY_GRANTED, true );
        }
    }

    /**
     * Whether the saved administrator role has a choice about the capability.
     *
     * WordPress doesn't say when a role could not be saved. The next request then tries again.
     *
     * @return bool
     */
    private static function is_grant_saved(): bool {
        $roles = get_option( wp_roles()->role_key );

        return isset( $roles['administrator']['capabilities'][ WP_FORCE_REFRESH_CAPABILITY ] );
    }

    /**
     * Whether WordPress saves changes to roles.
     *
     * It doesn't when a site defines its roles in code, so those need the capability on every request.
     *
     * @return bool
     */
    private static function are_roles_saved(): bool {
        return wp_roles()->use_db;
    }
}
