<?php
/**
 * Our class responsible for running one-time data migrations on plugin update.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

/**
 * Class for running plugin data migrations.
 */
class Migration_Service {

    const OPTION_MIGRATIONS_RAN = 'force_refresh_migrations_ran';

    /**
     * Run any migrations that have not yet been applied.
     *
     * @return void
     */
    public static function run_pending(): void {
        $ran = get_option( self::OPTION_MIGRATIONS_RAN, array() );

        if ( ! is_array( $ran ) ) {
            $ran = array();
        }

        $ran_before = $ran;

        foreach ( self::get_migrations() as $id => $migration ) {
            if ( ! in_array( $id, $ran, true ) ) {
                // One that couldn't save its data is tried again on the next request.
                if ( $migration() ) {
                    $ran[] = $id;
                }
            }
        }

        if ( $ran !== $ran_before ) {
            update_option( self::OPTION_MIGRATIONS_RAN, $ran );
        }
    }

    /**
     * Return the ordered list of migrations keyed by a unique ID.
     *
     * @return array<string, callable>
     */
    private static function get_migrations(): array {
        return array(
            'consolidate_page_versions_to_option' => array( __CLASS__, 'migrate_page_versions_to_option' ),
        );
    }

    /**
     * Migrate per-page versions from individual post meta entries into a single option.
     *
     * Reads all posts carrying the legacy meta key, writes them into
     * OPTION_PAGE_VERSIONS, then removes the individual meta rows.
     *
     * @return bool False when the versions could not be saved, and the meta rows are kept.
     */
    private static function migrate_page_versions_to_option(): bool {
        global $wpdb;

        $legacy_key = Versions_Storage_Service::OPTION_PAGE_VERSION_LEGACY;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
                $legacy_key
            )
        );

        if ( empty( $rows ) ) {
            return true;
        }

        $versions = array();
        foreach ( $rows as $row ) {
            $versions[ (string) $row->post_id ] = $row->meta_value;
        }

        // Another plugin can refresh a page before this runs, so keep the versions that are already there.
        $is_saved = Atomic_Option_Service::update(
            Versions_Storage_Service::OPTION_PAGE_VERSIONS,
            fn ( $existing ) => ( is_array( $existing ) ? $existing : array() ) + $versions
        );

        if ( ! $is_saved ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $legacy_key ) );

        return true;
    }
}
