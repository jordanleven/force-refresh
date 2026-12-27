<?php
/**
 * Our class responsible for versions storage services.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Services\Options_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;

/**
 * Class for versions storage services.
 */
class Versions_Storage_Service {

    const OPTION_SITE_VERSION = 'force_refresh_current_site_version';

    const OPTION_PAGE_VERSIONS = 'force_refresh_page_versions';

    /**
     * How often to try writing the version file.
     */
    const VERSION_FILE_WRITE_ATTEMPTS = 3;

    /**
     * The legacy post meta key used before page versions were stored as a single option.
     * Retained for use in the migration.
     */
    const OPTION_PAGE_VERSION_LEGACY = 'force_refresh_current_page_version';

    /**
     * Method for setting a site version.
     *
     * @param string $new_version The new site version.
     *
     * @return bool True when the version was saved.
     */
    public static function set_site_version( string $new_version ): bool {
        return self::save_option( self::OPTION_SITE_VERSION, $new_version );
    }

    /**
     * Method to get the current version of the site.
     *
     * @return  string The version of the site
     */
    public static function get_site_version(): string {
        $current_site_version = get_option( self::OPTION_SITE_VERSION );
        return (bool) $current_site_version ? $current_site_version : '0';
    }

    /**
     * Method for setting a page version.
     *
     * @param int    $page_id      The post ID to update.
     * @param string $page_version The new page version.
     *
     * @return bool True when the version was saved.
     */
    public static function set_page_version( int $page_id, string $page_version ): bool {
        // All pages are saved together, so an outdated list would undo another page's refresh.
        self::clear_cached_options( array( self::OPTION_PAGE_VERSIONS ) );

        $versions                      = self::get_all_page_versions();
        $versions[ (string) $page_id ] = $page_version;

        return self::save_option( self::OPTION_PAGE_VERSIONS, $versions );
    }

    /**
     * Return the version for a specific page.
     *
     * @param int $page_id The post ID to look up.
     *
     * @return string The page version, or '0' when not set.
     */
    public static function get_page_version( int $page_id ): string {
        $versions = self::get_all_page_versions();
        $version  = $versions[ (string) $page_id ] ?? null;
        return $version ? $version : '0';
    }

    /**
     * Make the saved versions available to browsers.
     *
     * With static file polling, browsers only see a version once it's in the version file. They use
     * the REST API when there is no usable file, but not when the file is outdated.
     *
     * @return bool False when browsers keep getting an outdated version.
     */
    public static function publish_versions(): bool {
        // An admin may have changed the update method since a long-running process cached it.
        self::clear_cached_options( array( Options_Storage_Service::OPTION_STATIC_FILE_POLLING ) );

        return ! Options_Storage_Service::get_use_static_file_polling()
            || self::sync_version_file()
            || self::is_version_file_current()
            || ! Version_File_Service::may_be_in_use();
    }

    /**
     * Write all saved versions to the version file, and check that they're in it.
     *
     * The file always gets every version, so a refresh that couldn't be written earlier is included
     * the next time. Another refresh can be saved while this one is written, so an outdated file is
     * written again.
     *
     * @return bool True when the file was written and has the versions that are saved now.
     */
    public static function sync_version_file(): bool {
        for ( $attempt = 0; $attempt < self::VERSION_FILE_WRITE_ATTEMPTS; $attempt++ ) {
            $is_written = Version_File_Service::write( self::get_saved_versions() );

            if ( $is_written && self::is_version_file_current() ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the version file has the versions that are saved now.
     *
     * @return bool
     */
    private static function is_version_file_current(): bool {
        return Version_File_Service::read() === self::get_saved_versions();
    }

    /**
     * Whether browsers read a version file on the server that has another site version than the database.
     *
     * This only reads the file. When that isn't possible, it can't be known to be outdated.
     *
     * @return bool
     */
    public static function has_outdated_version_file(): bool {
        if ( ! Options_Storage_Service::get_use_static_file_polling() ) {
            return false;
        }

        $file = Version_File_Service::read();
        return isset( $file['site'] ) && self::get_site_version() !== $file['site'];
    }

    /**
     * Return the versions that are saved in the database, in the format of the version file.
     *
     * @return array
     */
    private static function get_saved_versions(): array {
        // A long-running process, such as an import, may have cached these before another refresh.
        self::clear_cached_options( array( self::OPTION_SITE_VERSION, self::OPTION_PAGE_VERSIONS ) );

        $data          = array( 'site' => self::get_site_version() );
        $page_versions = self::get_all_page_versions();

        if ( ! empty( $page_versions ) ) {
            $data['pages'] = $page_versions;
        }

        return $data;
    }

    /**
     * Make WordPress read options from the database the next time they're used.
     *
     * @param string[] $options The option names.
     *
     * @return void
     */
    private static function clear_cached_options( array $options ): void {
        foreach ( array_merge( $options, array( 'alloptions', 'notoptions' ) ) as $key ) {
            wp_cache_delete( $key, 'options' );
        }
    }

    /**
     * Save an option and check that it was stored.
     *
     * WordPress' update_option also returns false when the value didn't change, for example
     * when another request just saved the same version. The cached options are dropped first,
     * so the check reads the database.
     *
     * @param string       $option The option name.
     * @param string|array $value  The value to save.
     *
     * @return bool True when the value is stored.
     */
    private static function save_option( string $option, $value ): bool {
        if ( update_option( $option, $value ) ) {
            return true;
        }

        self::clear_cached_options( array( $option ) );

        return get_option( $option ) === $value;
    }

    /**
     * Return all per-page versions keyed by post ID string.
     *
     * @return array<string, string>
     */
    private static function get_all_page_versions(): array {
        $versions = get_option( self::OPTION_PAGE_VERSIONS, array() );
        return is_array( $versions ) ? $versions : array();
    }

    /**
     * Method to retrieve a hash that can be used as the version. This function will
     * deliver a unique ID that can be used to identify a unique version of a site, page,
     * or post.
     *
     * @return  string  The unique version ID
     */
    public static function get_new_version(): string {
        $time              = current_time( 'mysql' );
        $site_version_hash = wp_hash( $time );
        // Get the first eight characters (the chance of having a duplicate hash from
        // the first 8 characters is low).
        $site_version = substr( $site_version_hash, 0, 8 );
        return $site_version;
    }
}
