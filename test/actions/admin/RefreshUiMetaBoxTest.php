<?php
/**
 * Tests for inc-refresh-ui-meta-box.php.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh;

use PHPUnit\Framework\TestCase;

if ( ! defined( 'WP_FORCE_REFRESH_EXCLUDE_FROM_POST_TYPES' ) ) {
    define( 'WP_FORCE_REFRESH_EXCLUDE_FROM_POST_TYPES', array( 'attachment' ) );
}

require_once __DIR__ . '/../../../includes/actions/admin/inc-refresh-ui-meta-box.php';

/**
 * Tests for the post types without a Force Refresh box.
 */
final class RefreshUiMetaBoxTest extends TestCase {

    /**
     * Remove the filters added by a test.
     *
     * @return void
     */
    public function tearDown(): void {
        \remove_all_filters( 'force_refresh/excluded_post_types' );
    }

    /**
     * Only attachments are excluded by default.
     */
    public function testExcludesAttachmentsByDefault(): void {
        $this->assertSame( array( 'attachment' ), get_excluded_post_types() );
    }

    /**
     * Other code can exclude more post types.
     */
    public function testExcludedPostTypesCanBeFiltered(): void {
        \add_filter( 'force_refresh/excluded_post_types', fn ( $post_types ) => array_merge( $post_types, array( 'product' ) ) );

        $this->assertSame( array( 'attachment', 'product' ), get_excluded_post_types() );
    }

    /**
     * A filter that doesn't return an array is ignored.
     */
    public function testInvalidExcludedPostTypesAreIgnored(): void {
        \add_filter( 'force_refresh/excluded_post_types', fn () => null );

        $this->assertSame( array( 'attachment' ), get_excluded_post_types() );
    }
}
