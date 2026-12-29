<?php
/**
 * Action responsible for registering the capability to request refreshes to administrators
 * of the site.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh;

use JordanLeven\Plugins\ForceRefresh\Services\Capability_Service;

// Give administrators the Force Refresh capability. Developers can customize which users and roles
// have it. Activation hooks don't run after an update or for each site of a network, so this runs on
// every request. WordPress loads the roles just before this action and normally the current user,
// who gets their capabilities from them, just after it.
add_action( 'setup_theme', array( Capability_Service::class, 'grant_once' ) );

// Activating the plugin again gives administrators the capability back, for example after a site
// reset its roles. On a network, that only covers the main site.
register_activation_hook( get_main_plugin_file(), array( Capability_Service::class, 'grant' ) );
