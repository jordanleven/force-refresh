<?php
/**
 * Our class responsible for reading and writing the static version file.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Services;

/**
 * Class for static version file I/O.
 *
 * The file is in the uploads folder, so it's accessed directly, as WordPress does for media uploads.
 * WP_Filesystem can choose FTP even when that folder is writable, because it checks who owns
 * WordPress itself.
 */
class Version_File_Service {

    const FILE_NAME = 'version.json';
    const DIR_NAME  = 'force-refresh';

    /**
     * The error code when the file could not be updated. The admin scripts check for it.
     */
    const ERROR_NOT_UPDATED = 'static_file_not_updated';

    /**
     * The error code when browsers keep reading a file that is no longer used. The admin scripts check for it.
     */
    const ERROR_NOT_REMOVED = 'static_file_not_removed';

    /**
     * How old a temporary file must be, in seconds, before it's treated as left behind by a write that stopped.
     */
    const STALE_TEMPORARY_FILE_AGE = MINUTE_IN_SECONDS;

    /**
     * Read the current version data from disk.
     *
     * Returns an empty array when the file does not exist, or can't be read,
     * so callers never need to null-check the result.
     *
     * @return array The decoded version data, or [] when there is none.
     */
    public static function read(): array {
        $filesystem = self::get_filesystem();

        if ( ! $filesystem->exists( self::get_file_path() ) ) {
            return array();
        }

        $decoded = json_decode( (string) $filesystem->get_contents( self::get_file_path() ), true );

        return is_array( $decoded ) ? $decoded : array();
    }

    /**
     * Whether browsers may be reading a version file. Without a usable one, they use the REST API.
     *
     * @return bool False only when there certainly is no usable file.
     */
    public static function may_be_in_use(): bool {
        $filesystem = self::get_filesystem();
        $contents   = $filesystem->get_contents( self::get_file_path() );

        if ( false !== $contents ) {
            $decoded = json_decode( $contents );

            // Browsers use the REST API when the file isn't valid JSON, or holds a value JavaScript treats as false.
            return JSON_ERROR_NONE === json_last_error()
                && ! in_array( $decoded, array( null, false, 0, 0.0, '' ), true );
        }

        if ( $filesystem->exists( self::get_file_path() ) ) {
            return true;
        }

        // A file also seems missing when this user isn't allowed to look in its directory.
        $dir = self::get_upload_dir();
        while ( ! $filesystem->is_dir( $dir ) && dirname( $dir ) !== $dir ) {
            $dir = dirname( $dir );
        }

        // On Windows, PHP never calls a directory executable, so this would always be true.
        return 'Windows' !== PHP_OS_FAMILY && ! is_executable( $dir );
    }

    /**
     * Write version data to disk, creating the directory if needed.
     *
     * The data goes to a temporary file that then replaces the version file, so browsers never find
     * it missing or half written. This also replaces a file that belongs to another user, since only
     * the directory has to be writable.
     *
     * @param array $data The version data to persist.
     *
     * @return bool True when the file was written.
     */
    public static function write( array $data ): bool {
        $filesystem = self::get_filesystem();
        $dir        = self::get_upload_dir();

        if ( ! $filesystem->is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        self::delete_stale_temporary_files( $dir );

        $path     = self::get_file_path();
        $contents = wp_json_encode( $data );
        // The permissions WordPress gives media uploads.
        $mode           = fileperms( $dir ) & 0666;
        $temporary_path = sprintf( '%s.%s.tmp', $path, bin2hex( random_bytes( 16 ) ) );

        $is_written = $filesystem->put_contents( $temporary_path, $contents, $mode );

        if ( $is_written && self::replace_file( $temporary_path, $path ) ) {
            return true;
        }

        if ( $filesystem->exists( $temporary_path ) ) {
            $filesystem->delete( $temporary_path );

            // The disk is probably full. Writing in place would empty the file that browsers read.
            if ( ! $is_written ) {
                return false;
            }
        }

        // The file itself can be writable when its directory isn't. Keep its permissions, which only its owner can change.
        return $filesystem->put_contents(
            $path,
            $contents,
            $filesystem->exists( $path ) ? fileperms( $path ) & 0777 : $mode
        );
    }

    /**
     * Delete the version file from disk, or make browsers ignore it.
     *
     * Safe to call when the file does not exist — no error is raised.
     *
     * @return bool False when browsers may keep reading the file.
     */
    public static function delete(): bool {
        $filesystem = self::get_filesystem();
        $path       = self::get_file_path();

        if ( $filesystem->exists( $path ) && ! $filesystem->delete( $path ) ) {
            // The file itself can be writable when its directory isn't. Without versions in it, browsers use the REST API.
            $filesystem->put_contents( $path, 'null', fileperms( $path ) & 0777 );
        }

        return ! self::may_be_in_use();
    }

    /**
     * Return the public URL clients use to fetch the version file.
     *
     * @return string The full public URL.
     */
    public static function get_public_url(): string {
        return wp_upload_dir()['baseurl'] . '/' . self::DIR_NAME . '/' . self::FILE_NAME;
    }

    /**
     * Return the absolute filesystem path to the version file.
     *
     * @return string The absolute path.
     */
    private static function get_file_path(): string {
        return self::get_upload_dir() . '/' . self::FILE_NAME;
    }

    /**
     * Return the absolute filesystem path to the plugin uploads directory.
     *
     * @return string The absolute path.
     */
    private static function get_upload_dir(): string {
        return wp_upload_dir()['basedir'] . '/' . self::DIR_NAME;
    }

    /**
     * Delete temporary files that writes left behind, for example when PHP stopped before replacing the version file.
     *
     * Recent ones are kept, since another request may be writing them now.
     *
     * @param string $dir The directory of the version file.
     *
     * @return void
     */
    private static function delete_stale_temporary_files( string $dir ): void {
        $filesystem = self::get_filesystem();
        $pattern    = '/^' . preg_quote( self::FILE_NAME, '/' ) . '\.[0-9a-f]{32}\.tmp$/';

        $files = glob( $dir . '/' . self::FILE_NAME . '.*.tmp' );

        foreach ( is_array( $files ) ? $files : array() as $file ) {
            $modified = @filemtime( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Another request may have just moved it.

            if ( preg_match( $pattern, basename( $file ) )
                && false !== $modified
                && time() - $modified > self::STALE_TEMPORARY_FILE_AGE ) {
                $filesystem->delete( $file );
            }
        }
    }

    /**
     * Move a file over another one in a single step.
     *
     * @param string $source      The file to move.
     * @param string $destination The file to replace.
     *
     * @return bool True when the file was replaced.
     */
    private static function replace_file( string $source, string $destination ): bool {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem_Direct::move() deletes the destination first, which would leave browsers without a file. A failure is handled by the caller.
        return @rename( $source, $destination );
    }

    /**
     * Return the filesystem that accesses files directly.
     *
     * @return \WP_Filesystem_Direct
     */
    private static function get_filesystem(): \WP_Filesystem_Direct {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

        return new \WP_Filesystem_Direct( true );
    }
}
