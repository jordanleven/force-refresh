<?php
/**
 * Stubs for the WP-CLI classes.
 *
 * @package ForceRefresh
 */

namespace {
    /**
     * Stub for WP_CLI, which keeps what a command printed.
     */
    class WP_CLI {

        /** @var string[] */
        public static array $successes = array();

        /**
         * Print a success message.
         *
         * @param string $message The message.
         */
        public static function success( string $message ): void {
            self::$successes[] = $message;
        }

        /**
         * Print an error message and stop, as WP-CLI does by exiting with code 1.
         *
         * @param string $message The message.
         *
         * @throws \RuntimeException Always.
         */
        public static function error( string $message ): void {
            throw new \RuntimeException( $message );
        }
    }
}

namespace WP_CLI {
    /**
     * Stub for the WP-CLI formatter, which keeps the item it was asked to show.
     */
    class Formatter {

        /** @var array<string, mixed> */
        public static array $item = array();

        /**
         * Constructor.
         *
         * @param array $assoc_args The named arguments of the command.
         * @param array $fields     The fields to show.
         */
        public function __construct( array &$assoc_args, array $fields ) {}

        /**
         * Show one item.
         *
         * @param array $item The item.
         */
        public function display_item( array $item ): void {
            self::$item = $item;
        }
    }
}
