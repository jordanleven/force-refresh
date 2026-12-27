<?php
/**
 * Our mock for the global `update_option` function.
 *
 * @package ForceRefresh
 */

namespace JordanLeven\Plugins\ForceRefresh\Mocks;

/**
 * Class for the `update_option` Mock.
 */
final class Mock_Update_Option extends Mock_Function implements Mock_Function_Interface {

    /**
     * The name of the function to mock.
     *
     * @var string
     */
    const MOCK_FUNCTION_NAME = 'update_option';

    /**
     * What to do when called, instead of returning the fixed value.
     *
     * @var callable|null
     */
    private $implementation = null;

    /**
     * Class constructor.
     *
     * @param string $mock_namespace The namespace for the function to be mocked.
     */
    public function __construct( string $mock_namespace ) {
        parent::__construct(
            $mock_namespace,
            self::MOCK_FUNCTION_NAME,
            fn ( ...$args ) => $this->implementation ? ( $this->implementation )( ...$args ) : $this->mock_return_value
        );
    }

    /**
     * Set what to do when called.
     *
     * @param callable|null $implementation Null to return the fixed value again.
     *
     * @return void
     */
    public function set_implementation( ?callable $implementation ): void {
        $this->implementation = $implementation;
    }
}
