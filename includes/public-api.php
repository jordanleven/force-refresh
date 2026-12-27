<?php
/**
 * The public functions for other plugins, themes and scripts.
 *
 * These are in the global namespace and are public API, so changing them is a breaking change.
 * They're documented in docs/Developer-Hooks.md.
 *
 * @package ForceRefresh
 */

use JordanLeven\Plugins\ForceRefresh\Services\Refresh_Service;

/**
 * Refresh the whole site for everyone currently viewing it.
 *
 * This doesn't check what the current user is allowed to do. When a visitor's request can reach
 * your code, check that first.
 *
 * @since 4.1.0
 *
 * @return bool False when the refresh could not be saved or browsers can't get it, otherwise true.
 */
function force_refresh_site(): bool {
    return ! is_wp_error( Refresh_Service::update_version_site( Refresh_Service::SOURCE_API ) );
}

/**
 * Refresh a single page or post for everyone currently viewing it.
 *
 * This doesn't check what the current user is allowed to do. When a visitor's request can reach
 * your code, check that first.
 *
 * @since 4.1.0
 *
 * @param int $post_id The ID of the page or post, of any post type.
 *
 * @return bool False when the refresh could not be saved or browsers can't get it, when there is no
 *              post with that ID, or when it's the page that lists the latest posts. Otherwise true.
 */
function force_refresh_page( $post_id ): bool {
    // WordPress uses the current post for an empty ID, so check that there is one.
    if ( ! is_numeric( $post_id ) || (int) $post_id < 1 || ! get_post( (int) $post_id ) ) {
        return false;
    }

    // On this page, browsers check for refreshes of the first post in the list instead.
    if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === (int) $post_id ) {
        return false;
    }

    return ! is_wp_error( Refresh_Service::update_version_page( (int) $post_id, Refresh_Service::SOURCE_API ) );
}
