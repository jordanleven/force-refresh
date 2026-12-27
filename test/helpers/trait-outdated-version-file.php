<?php
/**
 * Helper for tests of a static version file that can't be updated.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Test;

/**
 * Creates an uploads directory with an outdated version file that nobody can write.
 */
trait Outdated_Version_File {

    /**
     * The uploads directory, or null before it's created.
     *
     * @var string|null
     */
    private ?string $outdated_uploads_dir = null;

    /**
     * Create the uploads directory.
     *
     * @return array What `wp_upload_dir` should return.
     */
    private function create_outdated_version_file(): array {
        $this->outdated_uploads_dir = sys_get_temp_dir() . '/' . uniqid( 'force-refresh-outdated-', true );
        $directory                  = $this->outdated_uploads_dir . '/force-refresh';

        mkdir( $directory, 0755, true );
        file_put_contents( $directory . '/version.json', '{"site":"outdated"}' );
        chmod( $directory . '/version.json', 0444 );
        chmod( $directory, 0555 );

        return array(
            'basedir' => $this->outdated_uploads_dir,
            'baseurl' => 'http://example.com/wp-content/uploads',
        );
    }

    /**
     * Remove the uploads directory.
     *
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\After]
    protected function remove_outdated_version_file(): void {
        if ( ! $this->outdated_uploads_dir ) {
            return;
        }

        $directory = $this->outdated_uploads_dir . '/force-refresh';
        chmod( $directory, 0755 );
        array_map( 'unlink', glob( $directory . '/*' ) );
        rmdir( $directory );
        rmdir( $this->outdated_uploads_dir );
        $this->outdated_uploads_dir = null;
    }
}
