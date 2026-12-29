<?php
/**
 * Our class responsible for versions storage services.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

use JordanLeven\Plugins\ForceRefresh\Services\Atomic_Option_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Options_Storage_Service;
use JordanLeven\Plugins\ForceRefresh\Services\Version_File_Service;

/**
 * Class for versions storage services.
 */
class Versions_Storage_Service {

    const OPTION_SITE_VERSION = 'force_refresh_current_site_version';

    const OPTION_PAGE_VERSIONS = 'force_refresh_page_versions';

    /**
     * How often to try writing the version file. Many refreshes at once can each need several.
     */
    const VERSION_FILE_WRITE_ATTEMPTS = 20;

    /**
     * How many of those can fail to write the file at all, which waiting rarely solves.
     */
    const VERSION_FILE_WRITE_FAILURES = 3;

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
        // All pages are saved together, so saving an outdated list would undo another page's refresh.
        return Atomic_Option_Service::update(
            self::OPTION_PAGE_VERSIONS,
            function ( $versions ) use ( $page_id, $page_version ) {
                $versions                      = is_array( $versions ) ? $versions : array();
                $versions[ (string) $page_id ] = $page_version;
                return $versions;
            }
        );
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
        Atomic_Option_Service::clear_cache( array( Options_Storage_Service::OPTION_STATIC_FILE_POLLING ) );

        return ! Options_Storage_Service::get_use_static_file_polling()
            || self::sync_version_file()
            || self::can_browsers_get_versions();
    }

    /**
     * Whether browsers that read the version file get the saved versions, from the file or the REST API.
     *
     * @return bool
     */
    public static function can_browsers_get_versions(): bool {
        return self::is_version_file_current() || ! Version_File_Service::may_be_in_use();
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
        $failures = 0;

        for ( $attempt = 0; $attempt < self::VERSION_FILE_WRITE_ATTEMPTS && $failures < self::VERSION_FILE_WRITE_FAILURES; $attempt++ ) {
            if ( $attempt > 0 ) {
                // Give another refresh the time to finish its own write.
                usleep( random_int( 1000, 10000 ) );
            }

            $is_written = Version_File_Service::write( self::get_saved_versions() );

            if ( $is_written && self::is_version_file_current() ) {
                return true;
            }

            $failures += $is_written ? 0 : 1;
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
        // The cached versions can be from before another refresh, and would then undo it in the file.
        $site_version  = Atomic_Option_Service::get( self::OPTION_SITE_VERSION );
        $page_versions = Atomic_Option_Service::get( self::OPTION_PAGE_VERSIONS );

        $data = array( 'site' => $site_version ? $site_version : '0' );

        if ( is_array( $page_versions ) && ! empty( $page_versions ) ) {
            $data['pages'] = $page_versions;
        }

        return $data;
    }

    /**
     * Save an option and check that it was stored.
     *
     * WordPress' update_option also returns false when the value didn't change, for example
     * when another request just saved the same version. The cached options are dropped first,
     * so the check reads the database.
     *
     * @param string $option The option name.
     * @param string $value  The value to save.
     *
     * @return bool True when the value is stored.
     */
    private static function save_option( string $option, string $value ): bool {
        if ( update_option( $option, $value ) ) {
            return true;
        }

        Atomic_Option_Service::clear_cache( array( $option ) );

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
     * Get a new version for the site, a page or a post.
     *
     * It's random, since a version made from the time is the same for two refreshes at once. A page
     * that loaded between them would then miss the second one.
     *
     * @return string Eight hexadecimal characters.
     */
    public static function get_new_version(): string {
        return bin2hex( random_bytes( 4 ) );
    }
}
