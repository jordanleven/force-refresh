<?php
/**
 * Tests for the public functions in public-api.php.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use JordanLeven\Plugins\ForceRefresh\Mocks;
use JordanLeven\Plugins\ForceRefresh\Test\Outdated_Version_File;

require_once __DIR__ . '/../../helpers/trait-outdated-version-file.php';
require_once __DIR__ . '/../../../includes/services/classes/class-version-file-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-options-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-atomic-option-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-versions-storage-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-counter-service.php';
require_once __DIR__ . '/../../../includes/services/classes/class-refresh-service.php';
require_once __DIR__ . '/../../../includes/public-api.php';

/**
 * Tests for force_refresh_site and force_refresh_page.
 */
final class PublicApiTest extends TestCase {

    use Outdated_Version_File;

    /**
     * Services namespace constant.
     */
    const SERVICES_NAMESPACE = 'JordanLeven\\Plugins\\ForceRefresh\\Services';

    /**
     * The mocked option functions, by name.
     *
     * @var Mocks\Mock_Function[]
     */
    private array $mocks;

    /**
     * The arguments of each call to the public action.
     *
     * @var array
     */
    private array $actions = array();

    /**
     * Test setup: saving works and post 42 exists.
     *
     * @return void
     */
    public function setUp(): void {
        $this->mocks = array(
            'get_option'    => new Mocks\Mock_Get_Option( self::SERVICES_NAMESPACE ),
            'update_option' => new Mocks\Mock_Update_Option( self::SERVICES_NAMESPACE ),
            'current_time'  => new Mocks\Mock_Current_Time( self::SERVICES_NAMESPACE ),
            'wp_upload_dir' => new Mocks\Mock_Wp_Upload_Dir( self::SERVICES_NAMESPACE ),
        );
        $this->mocks['get_option']->set_return_value( false );
        $this->mocks['update_option']->set_return_value( true );
        $this->mocks['current_time']->set_return_value( '2024-01-01 00:00:00' );

        $GLOBALS['wp_stub_post_ids'] = array( 42 );
        \add_filter(
            'force_refresh/refreshed',
            function ( ...$args ) {
                $this->actions[] = $args;
            }
        );
    }

    /**
     * Test teardown.
     *
     * @return void
     */
    public function tearDown(): void {
        foreach ( $this->mocks as $mock ) {
            $mock->disable();
        }
        unset( $GLOBALS['wp_stub_post_ids'], $GLOBALS['wp_stub_options'] );
        \remove_all_filters( 'force_refresh/refreshed' );
    }

    /**
     * Test that a site refresh is saved and named as coming from code.
     */
    public function testRefreshSite(): void {
        $this->assertTrue( \force_refresh_site() );
        $this->assertSame( array( array( 'site', 0, 'api' ) ), $this->actions );
    }

    /**
     * Test that a page refresh is saved, including for an ID that is a string.
     */
    public function testRefreshPage(): void {
        $this->assertTrue( \force_refresh_page( 42 ) );
        $this->assertTrue( \force_refresh_page( '42' ) );
        $this->assertSame( array_fill( 0, 2, array( 'page', 42, 'api' ) ), $this->actions );
    }

    /**
     * Test that the Posts page can't be refreshed, since browsers there check for the first post in
     * the list. The setting is ignored while the homepage shows the latest posts.
     */
    public function testRefreshPageRejectsThePostsPage(): void {
        $GLOBALS['wp_stub_options'] = array(
            'show_on_front'  => 'page',
            'page_for_posts' => '42',
        );
        $this->assertFalse( \force_refresh_page( 42 ) );
        $this->assertSame( array(), $this->actions );

        $GLOBALS['wp_stub_options']['show_on_front'] = 'posts';
        $this->assertTrue( \force_refresh_page( 42 ) );
    }

    /**
     * Test that both functions return false when saving fails.
     */
    public function testReturnFalseWhenNotSaved(): void {
        $this->mocks['update_option']->set_return_value( false );

        $this->assertFalse( \force_refresh_site() );
        $this->assertFalse( \force_refresh_page( 42 ) );
        $this->assertSame( array(), $this->actions );
    }

    /**
     * Test that both functions return false when browsers keep reading an outdated static file.
     */
    public function testReturnFalseWhenTheStaticFileIsOutdated(): void {
        $this->mocks['get_option']->set_option_value( 'force_refresh_use_static_file_polling', '1' );
        $this->mocks['get_option']->set_option_value( 'force_refresh_current_site_version', 'new' );
        $this->mocks['wp_upload_dir']->set_return_value( $this->create_outdated_version_file() );

        $this->assertFalse( \force_refresh_site() );
        $this->assertFalse( \force_refresh_page( 42 ) );
        $this->assertSame( array(), $this->actions );
    }

    /**
     * IDs that aren't an existing post.
     *
     * @return array
     */
    public static function invalid_post_ids(): array {
        return array(
            'no such post' => array( 43 ),
            'zero'         => array( 0 ),
            'negative'     => array( -42 ),
            'null'         => array( null ),
            'false'        => array( false ),
            'text'         => array( 'home' ),
            'array'        => array( array( 42 ) ),
            'object'       => array( (object) array( 'ID' => 42 ) ),
        );
    }

    /**
     * Test that an invalid ID returns false and saves nothing.
     *
     * @param mixed $post_id The invalid ID.
     */
    #[DataProvider( 'invalid_post_ids' )]
    public function testRefreshPageWithInvalidId( $post_id ): void {
        $this->assertFalse( \force_refresh_page( $post_id ) );
        $this->assertSame( 0, $this->mocks['update_option']->get_invocation_count() );
        $this->assertSame( array(), $this->actions );
    }
}
