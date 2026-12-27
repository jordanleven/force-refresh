<?php
/**
 * Our bootstrap file for when PHP unit tests are run.
 *
 * @package ForceRefresh
 */

require_once __DIR__ . '/php-mocks/mocks-autoload.php';
require_once __DIR__ . '/php-mocks/wp-stubs.php';

// PHP remembers which function a call resolves to, so this has to exist before the first call to be mocked later.
( new \phpmock\Mock( 'JordanLeven\\Plugins\\ForceRefresh\\Services', 'rename', fn () => false ) )->define();
