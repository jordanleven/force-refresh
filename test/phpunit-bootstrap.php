<?php
/**
 * Our bootstrap file for when PHP unit tests are run.
 *
 * @package ForceRefresh
 */

require_once __DIR__ . '/php-mocks/mocks-autoload.php';
require_once __DIR__ . '/php-mocks/wp-stubs.php';

// PHP remembers which function a call resolves to, so these have to exist before the first call to be mocked later.
foreach ( array( 'Services\\rename', 'Services\\error_log', 'Services\\time', 'Api\\time' ) as $function ) {
    list( $namespace, $name ) = explode( '\\', $function );
    ( new \phpmock\Mock( 'JordanLeven\\Plugins\\ForceRefresh\\' . $namespace, $name, fn () => false ) )->define();
}
